<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Seller\Concerns\ResolvesSellerStore;
use App\Models\PosCategory;
use App\Models\PosSetting;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\User;
use App\Rules\NotReservedEmailDomain;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * POS API Controller
 *
 * ข้อมูลของร้านสำหรับหน้าขายหน้าร้าน (สินค้า หมวด ลูกค้า ค่าตั้ง สรุปยอด) — ทุก query ผูกกับร้านของผู้เรียก
 * การซิงก์ขายออฟไลน์/สต็อก/อุปกรณ์ถูกถอด 2026-12-23: ใช้ไม่ได้จริง และการขายต้องผ่าน PosCashierController::checkout ทางเดียว
 *
 * @version 1.0.0
 */
class PosApiController extends Controller
{
    use ResolvesSellerStore;

    /**
     * เช็กว่า API ยังทำงานอยู่ (public — แอป MAUI ใช้ตรวจการเชื่อมต่อ)
     */
    public function health(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'timestamp' => now()->toISOString(),
        ]);
    }

    /**
     * ร้านที่ผู้เรียก API มีสิทธิ์ดู — ผู้ขายเห็นได้แค่ร้านตัวเอง ส่วนแอดมินเลือกร้านผ่าน store_id ได้
     * (ผู้ขายที่ไม่มีร้านได้ 0 เพื่อให้ผลลัพธ์ว่าง ไม่ใช่ข้อมูลทุกร้าน)
     */
    private function scopedStoreId(Request $request): ?int
    {
        if ($request->user()->hasRole(['admin', 'super_admin'])) {
            return $request->integer('store_id') ?: null;
        }

        return $this->currentStore($request)?->id ?? 0;
    }

    /**
     * สินค้าที่ผู้เรียก API มีสิทธิ์แตะ — ผู้ขายได้เฉพาะสินค้าของร้านตัวเอง (products.store_id)
     * แอดมินไม่จำกัดร้าน (หรือจำกัดตาม store_id ที่ส่งมา) ตามกติกาของ scopedStoreId()
     *
     * 🐛 แก้ 2026-12-18: เดิม getProduct / บันทึกการเคลื่อนไหวสต็อก ใช้ Product::find() ตรง ๆ
     *    → ผู้ขายร้าน A ดูข้อมูลและเพิ่ม/ลดสต็อกสินค้าของร้าน B ได้ (IDOR ข้ามร้าน)
     */
    private function scopedProducts(Request $request): Builder
    {
        $storeId = $this->scopedStoreId($request);

        return Product::query()->when($storeId !== null, fn ($q) => $q->where('store_id', $storeId));
    }

    /**
     * รายการขาย POS ที่ผู้เรียก API มีสิทธิ์ดู — ผู้ขายได้เฉพาะร้านตัวเอง (กติกาเดียวกับ scopedStoreId())
     *
     * 🔒 แก้ 2026-12-23: เดิมสรุปยอดวันนี้และรายการขายล่าสุดไม่กรองร้าน
     *    → ผู้ขายทุกคนเห็นยอดขาย ชื่อ และเบอร์ลูกค้าของทุกร้าน
     */
    private function scopedTransactions(Request $request): Builder
    {
        $storeId = $this->scopedStoreId($request);

        return PosTransaction::query()->when($storeId !== null, fn ($q) => $q->where('store_id', $storeId));
    }

    /**
     * ส่งรูปในคีย์ image และ image_url ที่ PWA อ่านอยู่ (ตาราง products เก็บไว้ที่ main_image_url)
     */
    private function withImageKeys(Collection $products): Collection
    {
        return $products->each(function ($product) {
            $product->image = $product->main_image_url;
            $product->image_url = $product->main_image_url;
        });
    }

    /**
     * ลูกค้าของร้าน = คนที่เคยซื้อกับร้านนี้ ทั้งออนไลน์และหน้าร้าน
     * ห้ามคืนผู้ใช้ทั้งระบบ เพราะผู้ขายจะเห็นชื่อ อีเมล และเบอร์ของคนที่ไม่ใช่ลูกค้าตัวเอง
     */
    private function storeCustomers(?int $storeId): Builder
    {
        $inStore = function ($q) use ($storeId) {
            if ($storeId !== null) {
                $q->where('store_id', $storeId);
            }
        };

        return User::query()->where(function ($q) use ($inStore) {
            $q->whereHas('orders', $inStore)->orWhereHas('posTransactions', $inStore);
        });
    }

    // ============================================
    // PRODUCTS
    // ============================================

    /**
     * ดึงสินค้าทั้งหมดสำหรับ offline cache
     */
    public function getAllProducts(Request $request): JsonResponse
    {
        try {
            $storeId = $this->scopedStoreId($request);

            $query = Product::query()
                ->where('is_active', true)
                ->where('is_blocked', false)
                ->sellableRows()
                ->select([
                    'id',
                    'name',
                    'sku',
                    'barcode',
                    'price',
                    'compare_at_price',
                    'cost_price',
                    'stock_quantity',
                    'track_inventory',
                    'low_stock_threshold',
                    'vat_percentage',
                    'category_id',
                    'main_image_url',
                    'is_active',
                    'updated_at',
                ]);

            // กรองตามร้านค้า
            if ($storeId !== null) {
                $query->where('store_id', $storeId);
            }

            $products = $this->withImageKeys($query->get());

            return response()->json([
                'success' => true,
                'data' => $products,
                'count' => $products->count(),
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            Log::error('POS API: Failed to get products', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลสินค้าได้',
            ], 500);
        }
    }

    /**
     * ดึงสินค้าที่อัพเดทตั้งแต่ timestamp ที่กำหนด
     */
    public function getUpdatedProducts(Request $request): JsonResponse
    {
        try {
            $since = $request->input('since');
            $storeId = $this->scopedStoreId($request);

            if (! $since) {
                return $this->getAllProducts($request);
            }

            $query = Product::query()
                // ปิดขายสินค้าหลัก = ตัวเลือก (สี/ขนาด) เลิกขายด้วย แม้แถวตัวเลือกไม่ได้ถูกแก้
                ->where(fn ($q) => $q->where('updated_at', '>=', $since)
                    ->orWhereHas('parentProduct', fn ($parent) => $parent->withTrashed()->where('updated_at', '>=', $since)))
                ->with(['parentProduct' => fn ($parent) => $parent->select(['id', 'is_active'])])
                ->select([
                    'id',
                    'name',
                    'sku',
                    'barcode',
                    'price',
                    'compare_at_price',
                    'cost_price',
                    'stock_quantity',
                    'track_inventory',
                    'low_stock_threshold',
                    'vat_percentage',
                    'category_id',
                    'main_image_url',
                    'is_active',
                    'is_blocked',
                    'updated_at',
                    'deleted_at',
                    'parent_product_id',
                    'variant_options',
                ])
                ->withTrashed(); // รวม soft deleted เพื่อ sync การลบ

            if ($storeId !== null) {
                $query->where('store_id', $storeId);
            }

            $products = $this->withImageKeys($query->get());
            // สินค้าที่มีตัวเลือก (สี/ขนาด) ขายที่ตัวเลือก — บอกเครื่องที่เก็บรายการไว้ให้เลิกขายแถวหลัก
            $products->each(function (Product $product) {
                // สินค้าหลักถูกปิดขายหรือลบ → ตัวเลือกขายไม่ได้ด้วย
                if ($product->hasVariantOptions() || ($product->isVariant() && ! $product->parentProduct?->is_active)) {
                    $product->is_active = false;
                }
                $product->makeHidden(['parent_product_id', 'variant_options', 'parentProduct']);
            });

            return response()->json([
                'success' => true,
                'data' => $products,
                'count' => $products->count(),
                'since' => $since,
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            Log::error('POS API: Failed to get updated products', [
                'error' => $e->getMessage(),
                'since' => $since ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลสินค้าที่อัพเดทได้',
            ], 500);
        }
    }

    /**
     * ดึงสินค้าเดี่ยวตาม ID
     */
    public function getProduct(Request $request, int $id): JsonResponse
    {
        try {
            // 🐛 แก้ 2026-12-18: จำกัดเฉพาะสินค้าของร้านผู้เรียก (สินค้าร้านอื่นตอบ 404 เหมือนไม่มีอยู่)
            $product = $this->scopedProducts($request)->find($id);

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบสินค้า',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $product,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลสินค้าได้',
            ], 500);
        }
    }

    /**
     * ค้นหาสินค้า
     */
    public function searchProducts(Request $request): JsonResponse
    {
        try {
            $query = $request->input('q', '');
            $categoryId = $request->input('category_id');
            $storeId = $this->scopedStoreId($request);
            $limit = $request->input('limit', 50);

            $productsQuery = Product::query()
                ->where('is_active', true)
                ->where('is_blocked', false)
                ->sellableRows();

            // ค้นหาตาม query
            if ($query) {
                $productsQuery->posSearch((string) $query);
            }

            // กรองตาม category
            if ($categoryId) {
                $productsQuery->where('category_id', $categoryId);
            }

            // กรองตามร้านค้า
            if ($storeId !== null) {
                $productsQuery->where('store_id', $storeId);
            }

            $products = $productsQuery->limit($limit)->get();

            return response()->json([
                'success' => true,
                'data' => $products,
                'count' => $products->count(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถค้นหาสินค้าได้',
            ], 500);
        }
    }

    // ============================================
    // CATEGORIES
    // ============================================

    /**
     * ดึงหมวดหมู่ทั้งหมด
     */
    public function getAllCategories(Request $request): JsonResponse
    {
        try {
            $storeId = $this->scopedStoreId($request);

            $query = PosCategory::query()
                ->where('is_active', true)
                ->orderBy('order')
                ->orderBy('name');

            if ($storeId !== null) {
                $query->where('store_id', $storeId);
            }

            $categories = $query->get();

            return response()->json([
                'success' => true,
                'data' => $categories,
                'count' => $categories->count(),
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลหมวดหมู่ได้',
            ], 500);
        }
    }

    /**
     * ดึงหมวดหมู่ที่อัพเดท
     */
    public function getUpdatedCategories(Request $request): JsonResponse
    {
        try {
            $since = $request->input('since');

            if (! $since) {
                return $this->getAllCategories($request);
            }

            $storeId = $this->scopedStoreId($request);

            $query = PosCategory::query()->where('updated_at', '>=', $since);

            if ($storeId !== null) {
                $query->where('store_id', $storeId);
            }

            $categories = $query->get();

            return response()->json([
                'success' => true,
                'data' => $categories,
                'count' => $categories->count(),
                'since' => $since,
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลหมวดหมู่ได้',
            ], 500);
        }
    }

    // ============================================
    // CUSTOMERS
    // ============================================

    /**
     * ดึงลูกค้าทั้งหมด
     */
    public function getAllCustomers(Request $request): JsonResponse
    {
        try {
            // ดึงลูกค้าที่เกี่ยวข้องกับร้านค้า
            $customers = $this->storeCustomers($this->scopedStoreId($request))
                ->select(['id', 'name', 'email', 'phone', 'updated_at'])
                ->limit(1000)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $customers,
                'count' => $customers->count(),
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลลูกค้าได้',
            ], 500);
        }
    }

    /**
     * ดึงลูกค้าที่อัพเดท
     */
    public function getUpdatedCustomers(Request $request): JsonResponse
    {
        try {
            $since = $request->input('since');

            if (! $since) {
                return $this->getAllCustomers($request);
            }

            $customers = $this->storeCustomers($this->scopedStoreId($request))
                ->where('updated_at', '>=', $since)
                ->select(['id', 'name', 'email', 'phone', 'updated_at'])
                ->get();

            return response()->json([
                'success' => true,
                'data' => $customers,
                'count' => $customers->count(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูลลูกค้าได้',
            ], 500);
        }
    }

    /**
     * ค้นหาลูกค้า
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        try {
            $query = $request->input('q', '');
            $limit = $request->input('limit', 20);

            $customers = $this->storeCustomers($this->scopedStoreId($request))
                ->where(function ($q) use ($query) {
                    $q->where('name', 'like', "%{$query}%")
                        ->orWhere('phone', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%");
                })
                ->select(['id', 'name', 'email', 'phone'])
                ->limit($limit)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $customers,
                'count' => $customers->count(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถค้นหาลูกค้าได้',
            ], 500);
        }
    }

    /**
     * สร้างลูกค้าใหม่
     */
    public function createCustomer(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'phone' => 'nullable|string|max:20',
                // ต้องไม่ชนบัญชีเดิม (เดิมไม่เช็ค → ชน unique ได้ 500) และห้ามโดเมนสงวนของระบบ
                'email' => ['nullable', 'email', 'max:255', 'unique:users,email', new NotReservedEmailDomain],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'ข้อมูลไม่ถูกต้อง',
                    'errors' => $validator->errors(),
                ], 422);
            }

            // สร้างลูกค้าใหม่
            // 🔧 (2026-09-21) users.email เป็น NOT NULL (+ MySQL strict) → ลูกค้าหน้าร้านที่ไม่ให้อีเมล
            //   เดิมได้ 500 ทุกครั้ง · ใส่อีเมลแทนที่สุ่มให้เดาไม่ได้ ในโดเมนสงวนที่ผู้ใช้จองเองไม่ได้
            //   (NotReservedEmailDomain กันทั้ง thaiprompt.local และ subdomain) — แยก subdomain pos.
            //   ไว้ ไม่ปนกับบัญชีสังเคราะห์ของบอท (@thaiprompt.local ที่งาน PDPA/หมุนรหัสผ่านบอทจับ)
            // (member_code เดิมถูกตัดทิ้งเงียบ ๆ — ไม่มีทั้งใน fillable และในตาราง users)
            $customer = User::create([
                'name' => $request->input('name'),
                'phone' => $request->input('phone'),
                'email' => $request->filled('email')
                    ? $request->input('email')
                    : self::walkInEmail(),
                'password' => bcrypt(str()->random(16)),
            ]);

            return response()->json([
                'success' => true,
                'data' => $customer,
                'message' => 'สร้างลูกค้าสำเร็จ',
            ], 201);

        } catch (\Exception $e) {
            Log::error('POS createCustomer failed', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถสร้างลูกค้าได้',
            ], 500);
        }
    }

    /** อีเมลแทนของลูกค้าหน้าร้านที่ไม่ให้อีเมล — ส่งเมลไม่ถึงโดยตั้งใจ และผู้ใช้สมัครซ้อนไม่ได้ */
    public const WALK_IN_EMAIL_DOMAIN = 'pos.thaiprompt.local';

    private static function walkInEmail(): string
    {
        return 'walkin_'.Str::lower(Str::random(20)).'@'.self::WALK_IN_EMAIL_DOMAIN;
    }

    // ============================================
    // SETTINGS
    // ============================================

    /**
     * ดึงการตั้งค่า POS
     */
    public function getSettings(Request $request): JsonResponse
    {
        try {
            $deviceId = $request->input('device_id');
            $storeId = $this->scopedStoreId($request);

            // ดึงการตั้งค่าจาก PosSetting หรือค่าเริ่มต้น
            $settings = PosSetting::where('store_id', $storeId)
                ->first();

            // ค่าเริ่มต้น
            $defaultSettings = [
                'tax_enabled' => true,
                'tax_percentage' => 7,
                'tax_inclusive' => true,
                'service_charge_enabled' => false,
                'service_charge_percentage' => 10,
                'receipt_header' => '',
                'receipt_footer' => 'ขอบคุณที่ใช้บริการ',
                'allow_negative_stock' => false,
                'require_customer' => false,
                'payment_methods' => [
                    'cash' => true,
                    'card' => true,
                    'qr' => true,
                    'wallet' => true,
                ],
                'currency' => 'THB',
                'currency_symbol' => '฿',
                'decimal_places' => 2,
            ];

            if ($settings) {
                $data = array_merge($defaultSettings, $settings->toArray());
            } else {
                $data = $defaultSettings;
            }

            return response()->json([
                'success' => true,
                'data' => $data,
                'timestamp' => now()->toISOString(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงการตั้งค่าได้',
            ], 500);
        }
    }

    // ============================================
    // REPORTS
    // ============================================

    /**
     * ดึงสรุปยอดขายวันนี้
     */
    public function getTodaySummary(Request $request): JsonResponse
    {
        try {
            $deviceId = $request->integer('device_id');
            $sessionId = $request->integer('session_id');

            $query = $this->scopedTransactions($request)
                ->whereDate('created_at', today())
                ->where('status', 'completed');

            if ($deviceId) {
                $query->where('pos_device_id', $deviceId);
            }

            if ($sessionId) {
                $query->where('pos_session_id', $sessionId);
            }

            $transactions = $query->get();

            $summary = [
                'total_transactions' => $transactions->count(),
                'total_sales' => $transactions->sum('total_amount'),
                'total_discount' => $transactions->sum('discount_amount'),
                'total_tax' => $transactions->sum('tax_amount'),
                'average_transaction' => $transactions->count() > 0
                    ? $transactions->sum('total_amount') / $transactions->count()
                    : 0,
                'payment_breakdown' => $transactions->groupBy('payment_method')
                    ->map(function ($group, $method) {
                        return [
                            'method' => $method,
                            'count' => $group->count(),
                            'total' => $group->sum('total_amount'),
                        ];
                    })->values(),
                'date' => today()->format('Y-m-d'),
            ];

            return response()->json([
                'success' => true,
                'data' => $summary,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงสรุปยอดขายได้',
            ], 500);
        }
    }

    /**
     * ดึงรายการขายล่าสุด
     */
    public function getRecentTransactions(Request $request): JsonResponse
    {
        try {
            $deviceId = $request->integer('device_id');
            $limit = min(100, max(1, $request->integer('limit', 20)));

            $query = $this->scopedTransactions($request)
                ->with('items')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($limit);

            if ($deviceId) {
                $query->where('pos_device_id', $deviceId);
            }

            // ข้อมูลติดต่อลูกค้าไม่จำเป็นต่อรายการขายล่าสุด (ดูได้จากใบเสร็จของร้านเอง)
            $transactions = $query->get()
                ->makeHidden(['customer_phone', 'customer_email', 'customer_address']);

            return response()->json([
                'success' => true,
                'data' => $transactions,
                'count' => $transactions->count(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงรายการขายได้',
            ], 500);
        }
    }
}
