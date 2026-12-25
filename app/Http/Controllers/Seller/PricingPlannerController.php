<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\AccountingActivityLog;
use App\Models\Product;
use App\Models\VendorStore;
use App\Services\Pricing\PricingEngine;
use App\Services\Pricing\StrategyAdvisor;
use App\Services\Seller\SellerProductService;
use App\Services\ShippingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * วางแผนราคา & กลยุทธ์ (แผงผู้ขาย)
 *
 * ทุกตัวเลขมาจาก PricingEngine / StrategyAdvisor ชุดเดียวกับตอนแบ่งเงินจริง
 * (อัตรา GP, VAT ของร้าน, ค่าแนะนำ) — หน้าเว็บห้ามคำนวณสูตรเอง
 *
 *  - GET  seller.pricing.planner  หน้าวางแผนราคา 3 กลยุทธ์ (เจาะตลาด / สมดุล / พรีเมียม)
 *  - POST seller.pricing.quote    คำนวณการแบ่งเงินของราคาเดียว (ฟอร์มสินค้าเรียกแบบ debounce)
 *  - POST seller.pricing.plan     วางแผน 3 กลยุทธ์ + คำแนะนำ/คำเตือนภาษาไทย
 *  - POST seller.pricing.apply    "ใช้ราคานี้กับสินค้า" (เฉพาะสินค้าของตัวเอง + บันทึกประวัติ)
 *
 * อัตรา GP ผู้ขายกำหนดเองไม่ได้ — ระบบอ่านจากแพลตฟอร์ม (แคมเปญ → เดือนฟรีของร้านใหม่ → แพ็กเกจร้าน → ค่ากลาง)
 */
class PricingPlannerController extends Controller
{
    /** ราคาสูงสุดที่ยอมให้ตั้ง/คำนวณ (บาท) กันตัวเลขผิดพลาด */
    public const MAX_PRICE = 10000000;

    /**
     * หน้าวางแผนราคา & กลยุทธ์
     */
    public function index(Request $request)
    {
        $userId = (int) $request->user()->id;
        $store = $this->storeFor($userId);
        $engine = app(PricingEngine::class);
        $advisor = new StrategyAdvisor($engine);

        // รายการสินค้าของร้าน (ใช้เติมค่าอัตโนมัติ) — จำกัดจำนวนกันหน้าโหลดช้า
        $products = Product::where('seller_id', $userId)
            ->orderBy('name')
            ->limit(500)
            // admin_gp_rate ต้องอยู่ในรายการคอลัมน์ ไม่งั้นหน้าแสดงอัตรา GP ผิดสำหรับสินค้าที่แอดมินตั้งอัตราไว้
            ->get(['id', 'name', 'sku', 'price', 'store_price', 'cost_price', 'category_id', 'seller_id', 'store_id', 'is_blocked', 'admin_gp_rate']);

        $product = $request->filled('product_id')
            ? $products->firstWhere('id', (int) $request->input('product_id'))
            : null;

        $gpInfo = $engine->gpRateInfoForProduct($product ?? $this->draftProduct($userId, $store));

        // price = ราคาร้าน (ที่ผู้ขายตั้ง ใช้วางแผน/ใช้ราคา) · online_price = ราคาที่ลูกค้าเห็นออนไลน์ (ราคาร้าน + GP)
        $productOptions = $products->map(fn (Product $p) => [
            'id' => (int) $p->id,
            'name' => (string) $p->name,
            'sku' => (string) ($p->sku ?? ''),
            'price' => $engine->storePriceOf($p),
            'online_price' => round((float) $p->price, 2),
            'cost' => $p->cost_price !== null ? round((float) $p->cost_price, 2) : null,
            'blocked' => (bool) $p->is_blocked,
        ])->values();

        return view('seller.pricing.planner', [
            'store' => $store,
            'product' => $product,
            'productStorePrice' => $product !== null ? $engine->storePriceOf($product) : null,
            'productOptions' => $productOptions,
            'gpInfo' => $gpInfo,
            'gpPromoActive' => PricingEngine::isFreeGpSource($gpInfo['source']),
            'gpState' => $engine->gpStateForStore($store),
            'packages' => $this->safePackages($advisor),
            'formulaSteps' => PricingEngine::formulaStepsTh(),
            'vatNote' => \App\Support\Shop\ShopVatNote::for($engine->shopVatRegistered($store)),
            'mlmEnabled' => $engine->mlmEnabled(),
            'maxPrice' => self::MAX_PRICE,
        ]);
    }

    /**
     * คำนวณจากราคาร้าน (JSON) — ตัวช่วยตั้งราคาในฟอร์มสินค้าเรียกแบบ debounce
     *
     * ฟิลด์: store_price* (หรือ price แบบเดิม = ราคาร้าน), quantity, cost, product_id, shipping_fee,
     *        pv (ใช้เฉพาะฟอร์มสินค้าเมื่อเปิดระบบแนะนำ)
     * ตอบ: การแบ่งเงินช่องทางออนไลน์ (คีย์เดิม — unit_price = ราคาออนไลน์) + store_price, online_price
     *      และ channels = ทุกช่องทาง (ออนไลน์ / รับที่ร้าน / POS): ลูกค้าจ่ายเท่าไร ร้านได้จริงเท่าไร
     */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store_price' => 'nullable|required_without:price|numeric|min:0|max:'.self::MAX_PRICE,
            'price' => 'nullable|required_without:store_price|numeric|min:0|max:'.self::MAX_PRICE,
            'quantity' => 'nullable|integer|min:1|max:9999',
            'cost' => 'nullable|numeric|min:0|max:'.self::MAX_PRICE,
            'product_id' => 'nullable|integer',
            'shipping_fee' => 'nullable|numeric|min:0|max:100000',
            'pv' => 'nullable|numeric|min:0|max:1000000',
            // ฟอร์มสินค้า: ค่าส่งที่กำลังกรอก (ยังไม่บันทึก) → คำนวณ "ราคาหน้าร้าน" ที่ลูกค้าจ่ายรวมค่าส่ง
            'shipping' => 'nullable|array',
            'shipping.method' => 'nullable|in:free,flat_rate,weight_based,store_default',
            'shipping.fee' => 'nullable|numeric|min:0|max:'.ProductController::MAX_SHIPPING_FEE,
            'shipping.additional' => 'nullable|numeric|min:0|max:'.ProductController::MAX_SHIPPING_FEE,
            'shipping.weight_kg' => 'nullable|numeric|min:0|max:99999',
            'shipping.weight_g' => 'nullable|numeric|min:0|max:99999999',
            'shipping.free_min' => 'nullable|numeric|min:0|max:'.self::MAX_PRICE,
        ], $this->messages());

        $userId = (int) $request->user()->id;
        $engine = app(PricingEngine::class);
        $products = app(SellerProductService::class);

        try {
            $product = $this->ownedProduct($userId, $data['product_id'] ?? null);
            $subject = $product ?? $this->draftProduct($userId, $this->storeFor($userId), $data['pv'] ?? null);

            $overrides = [];
            if (isset($data['cost']) && (float) $data['cost'] > 0) {
                $overrides['cost_per_unit'] = (float) $data['cost'];
            } else {
                // ไม่กรอกต้นทุน = ไม่คำนวณกำไร (ไม่ใช้ต้นทุนเดิมของสินค้าแทน กันผู้ขายสับสน)
                $overrides['cost_per_unit'] = null;
            }
            if ($product !== null && isset($data['pv']) && $engine->mlmEnabled()) {
                // ฟอร์มแก้ไขสินค้า: ใช้ PV ที่กำลังพิมพ์ (ยังไม่บันทึก)
                $overrides['pv'] = (float) $data['pv'];
            }

            $priced = $products->storePriceQuote($subject, $products->resolveStorePrice($data), $overrides);

            // จำนวนหลายชิ้น / ค่าส่ง → คำนวณช่องทางออนไลน์ใหม่ด้วยราคาออนไลน์เดียวกัน
            $qty = (int) ($data['quantity'] ?? 1);
            $breakdown = $priced['online'];
            if ($qty > 1 || isset($data['shipping_fee'])) {
                $opts = $engine->channelOptions($engine->optionsForProduct($subject, $overrides), PricingEngine::CHANNEL_ONLINE);
                if (isset($data['shipping_fee'])) {
                    $opts['shipping_fee'] = (float) $data['shipping_fee'];
                }
                $breakdown = $engine->breakdown($priced['online_price'], $qty, $opts);
            }

            $gpInfo = $engine->gpRateInfoForProduct($subject);

            $storefront = isset($data['shipping']) && is_array($data['shipping'])
                ? $this->storefrontPreview($subject, (float) $priced['online_price'], $data['shipping'], (float) $priced['online']->seller_net, $engine)
                : null;

            return response()->json([
                'success' => true,
                'message' => 'คำนวณแล้ว',
                'data' => $breakdown->toArray() + [
                    'store_price' => $priced['store_price'],
                    'online_price' => $priced['online_price'],
                    'channels' => array_values($priced['channels']),
                    // อัตรา VAT ที่รวมอยู่ในราคาออนไลน์แล้ว (ร้านไม่จด VAT = 0 ไม่ต้องแสดงอะไร)
                    'vat_in_price_rate' => $engine->productVatRate($subject),
                    'gp_label_th' => $gpInfo['label_th'],
                    'gp_source' => $gpInfo['source'],
                    'gp_promo_active' => PricingEngine::isFreeGpSource($gpInfo['source']),
                    'storefront' => $storefront,
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->fail('INVALID_INPUT', $e->getMessage(), 422);
        } catch (\Throwable $e) {
            Log::error('Seller pricing quote failed', ['user_id' => $userId, 'error' => $e->getMessage()]);

            return $this->fail('QUOTE_FAILED', 'คำนวณราคาไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }
    }

    /**
     * วางแผนราคา 3 กลยุทธ์ (JSON)
     */
    public function plan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => 'nullable|integer',
            'cost' => 'required|numeric|min:0|max:'.self::MAX_PRICE,
            'target_margin_percent' => 'nullable|numeric|min:0|max:90',
            'competitor_price' => 'nullable|numeric|min:0|max:'.self::MAX_PRICE,
            'monthly_volume' => 'nullable|integer|min:0|max:10000000',
            'fixed_monthly_cost' => 'nullable|numeric|min:0|max:'.self::MAX_PRICE,
            'delivery' => 'nullable|in:none,rider,parcel',
            'delivery_fee' => 'nullable|numeric|min:0|max:100000',
            'avg_distance_km' => 'nullable|numeric|min:0|max:100',
            'current_price' => 'nullable|numeric|min:0|max:'.self::MAX_PRICE,
            'referral_pool' => 'nullable|boolean',
        ], $this->messages());

        $userId = (int) $request->user()->id;
        $engine = app(PricingEngine::class);
        $advisor = new StrategyAdvisor($engine);
        $store = $this->storeFor($userId);

        try {
            $product = $this->ownedProduct($userId, $data['product_id'] ?? null);
            $subject = $product ?? $this->draftProduct($userId, $store);
            $gpInfo = $engine->gpRateInfoForProduct($subject);
            $pvInfo = $product !== null ? $engine->pvInfoForProduct($product) : ['pv' => 0.0, 'commission_per_pv' => null];

            // สวิตช์ "รวมค่าแนะนำ" (ฟีเจอร์เฉพาะเว็บ) — ไม่ส่งมา = ตามค่าระบบ
            $referralPool = array_key_exists('referral_pool', $data) && $data['referral_pool'] !== null
                ? (bool) $data['referral_pool']
                : $engine->mlmEnabled();

            $input = [
                'cost' => (float) $data['cost'],
                'target_margin_percent' => $data['target_margin_percent'] ?? null,
                'competitor_price' => $data['competitor_price'] ?? null,
                'monthly_volume' => $data['monthly_volume'] ?? null,
                'fixed_monthly_cost' => $data['fixed_monthly_cost'] ?? null,
                'delivery' => $data['delivery'] ?? 'none',
                'delivery_fee' => $data['delivery_fee'] ?? null,
                'avg_distance_km' => $data['avg_distance_km'] ?? null,
                // ราคาปัจจุบัน = ราคาร้าน (ทุกตัวเลขในแผนเป็นราคาร้าน — ราคาออนไลน์ = ราคาร้าน + GP)
                'current_price' => $data['current_price'] ?? ($product !== null ? $engine->storePriceOf($product) : null),
                'gp_rate' => (float) $gpInfo['rate'],
                'pv' => (float) $pvInfo['pv'],
                'mlm_enabled' => $referralPool,
                // หัก VAT จากเงินร้านเฉพาะโหมดเดิม (ปิด VAT ผู้ซื้อ) — ตรงกับเงินที่แบ่งจริง (OrderDistributionService)
                'vat_registered' => $engine->sellerVatDeducted($store),
                // ร้านจด VAT → ราคาที่ลูกค้าเห็นรวม VAT แล้ว (เจ้าของสั่ง 2026-12-25)
                'shop_vat_registered' => $engine->storeVatRegistered($store),
                'compare_gp_rates' => $this->safePackages($advisor),
            ];
            if (! empty($pvInfo['commission_per_pv'])) {
                $input['commission_per_pv'] = (float) $pvInfo['commission_per_pv'];
            }
            // ค่า null ไม่ส่งเข้า advisor (ให้ใช้ค่าเริ่มต้นของมันเอง)
            $input = array_filter($input, fn ($v) => $v !== null);

            $plan = $advisor->plan($input);

            $market = null;
            if ($product !== null && $product->category_id) {
                $market = $advisor->marketReferenceForCategory((int) $product->category_id, $userId);
            }

            return response()->json([
                'success' => true,
                'message' => 'วางแผนราคาแล้ว',
                'data' => $plan + [
                    'gp' => $gpInfo,
                    'gp_promo_active' => PricingEngine::isFreeGpSource($gpInfo['source']),
                    'referral_pool_enabled' => $referralPool,
                    'market' => $market,
                    'product' => $product !== null ? [
                        'id' => (int) $product->id,
                        'name' => (string) $product->name,
                        'price' => $engine->storePriceOf($product),
                        'store_price' => $engine->storePriceOf($product),
                        'online_price' => round((float) $product->price, 2),
                    ] : null,
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->fail('INVALID_INPUT', $e->getMessage(), 422);
        } catch (\Throwable $e) {
            Log::error('Seller pricing plan failed', ['user_id' => $userId, 'error' => $e->getMessage()]);

            return $this->fail('PLAN_FAILED', 'วางแผนราคาไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }
    }

    /**
     * "ใช้ราคานี้กับสินค้า" — เปลี่ยนราคาร้านของสินค้าตัวเอง + ซิงก์ราคาออนไลน์ + บันทึกประวัติการเปลี่ยนราคา
     *
     * price (หรือ store_price) = ราคาร้าน → บันทึก store_price แล้ว price = ราคาร้าน + GP ปัจจุบัน (OnlinePriceSync)
     * กดซ้ำได้ปลอดภัย: ราคาร้านเท่าเดิม = ไม่เขียนซ้ำ ไม่บันทึกประวัติซ้ำ
     */
    public function applyPrice(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer',
            'store_price' => 'nullable|required_without:price|numeric|min:1|max:'.self::MAX_PRICE,
            'price' => 'nullable|required_without:store_price|numeric|min:1|max:'.self::MAX_PRICE,
            'strategy' => 'nullable|in:penetration,balanced,premium,custom',
        ], $this->messages() + [
            'product_id.required' => 'กรุณาเลือกสินค้าที่จะใช้ราคานี้',
            'price.min' => 'ราคาต้องไม่ต่ำกว่า 1 บาท',
            'store_price.min' => 'ราคาต้องไม่ต่ำกว่า 1 บาท',
        ]);

        $user = $request->user();
        $products = app(SellerProductService::class);
        $newPrice = $products->resolveStorePrice($data);

        try {
            $result = DB::transaction(function () use ($user, $data, $newPrice, $products) {
                /** @var Product|null $product */
                $product = Product::where('seller_id', $user->id)
                    ->whereKey((int) $data['product_id'])
                    ->lockForUpdate()
                    ->first();

                if ($product === null) {
                    return ['code' => 'PRODUCT_NOT_FOUND', 'status' => 404];
                }
                if ($product->is_blocked) {
                    return ['code' => 'PRODUCT_BLOCKED', 'status' => 409];
                }

                $engine = app(PricingEngine::class);
                $oldPrice = $engine->storePriceOf($product);
                $oldOnline = round((float) $product->price, 2);

                if (abs($oldPrice - $newPrice) < 0.005) {
                    // ราคาร้านเท่าเดิม — ข้อมูลเก่าที่ยังไม่มี store_price เติมให้ แล้วให้ราคาออนไลน์ตรงกับ GP ปัจจุบัน (ไม่บันทึกประวัติ)
                    if (! is_numeric($product->store_price)) {
                        $product->forceFill(['store_price' => $newPrice])->saveQuietly();
                    }
                    $products->syncOnlinePrice($product);

                    return ['code' => 'UNCHANGED', 'status' => 200, 'product' => $product, 'old' => $oldPrice, 'old_online' => $oldOnline];
                }

                $product->store_price = $newPrice;
                $product->save();
                $products->syncOnlinePrice($product);
                $newOnline = round((float) $product->price, 2);

                AccountingActivityLog::create([
                    'user_id' => $user->id,
                    'loggable_type' => Product::class,
                    'loggable_id' => $product->id,
                    'action' => 'product.price_updated_by_planner',
                    'description' => mb_substr('ผู้ขายเปลี่ยนราคาร้านจากหน้าวางแผนราคา '
                        .number_format($oldPrice, 2).' → '.number_format($newPrice, 2).' บาท'
                        .' (ราคาออนไลน์ '.number_format($oldOnline, 2).' → '.number_format($newOnline, 2).' บาท)'
                        .(! empty($data['strategy']) ? ' (กลยุทธ์ '.$data['strategy'].')' : ''), 0, 2000),
                    'old_values' => ['store_price' => $oldPrice, 'price' => $oldOnline],
                    'new_values' => ['store_price' => $newPrice, 'price' => $newOnline, 'strategy' => $data['strategy'] ?? null],
                    'ip_address' => request()->ip(),
                ]);

                return ['code' => 'UPDATED', 'status' => 200, 'product' => $product, 'old' => $oldPrice, 'old_online' => $oldOnline];
            });
        } catch (\Throwable $e) {
            Log::error('Seller pricing apply failed', [
                'user_id' => $user->id,
                'product_id' => $data['product_id'],
                'error' => $e->getMessage(),
            ]);

            return $this->respond($request, false, 'APPLY_FAILED', 'บันทึกราคาไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }

        if ($result['code'] === 'PRODUCT_NOT_FOUND') {
            return $this->respond($request, false, 'PRODUCT_NOT_FOUND', 'ไม่พบสินค้านี้ในร้านของคุณ', 404);
        }
        if ($result['code'] === 'PRODUCT_BLOCKED') {
            return $this->respond($request, false, 'PRODUCT_BLOCKED', 'สินค้านี้ถูกระงับโดยแอดมิน จึงเปลี่ยนราคาไม่ได้', 409);
        }

        Log::info('Seller applied planner price', [
            'user_id' => $user->id,
            'product_id' => $result['product']->id,
            'old_price' => $result['old'],
            'new_price' => $newPrice,
            'strategy' => $data['strategy'] ?? null,
            'changed' => $result['code'] === 'UPDATED',
        ]);

        $online = round((float) $result['product']->price, 2);
        $onlineNote = abs($online - $newPrice) >= 0.005
            ? ' · ราคาออนไลน์ที่ลูกค้าเห็น ฿'.number_format($online, 2).' (รวม GP'.(app(PricingEngine::class)->productVatRate($result['product']) > 0 ? ' และ VAT' : '').' ที่ระบบบวกให้)'
            : '';
        $message = ($result['code'] === 'UPDATED'
            ? 'เปลี่ยนราคาร้าน "'.$result['product']->name.'" เป็น ฿'.number_format($newPrice, 2).' แล้ว'
            : 'สินค้านี้ใช้ราคาร้าน ฿'.number_format($newPrice, 2).' อยู่แล้ว').$onlineNote;

        return $this->respond($request, true, $result['code'], $message, 200, [
            'product_id' => (int) $result['product']->id,
            // price/old_price = ราคาร้าน (คีย์เดิม) · online_price = ราคาที่ลูกค้าเห็นออนไลน์
            'old_price' => (float) $result['old'],
            'price' => $newPrice,
            'store_price' => $newPrice,
            'online_price' => $online,
            'old_online_price' => (float) $result['old_online'],
            'changed' => $result['code'] === 'UPDATED',
        ]);
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    private function storeFor(int $userId): ?VendorStore
    {
        return VendorStore::currentFor($userId);
    }

    /**
     * สินค้าของผู้ขายคนนี้เท่านั้น (สินค้าร้านอื่น = ถือว่าไม่ได้เลือก)
     */
    private function ownedProduct(int $userId, mixed $productId): ?Product
    {
        if ($productId === null || $productId === '' || (int) $productId <= 0) {
            return null;
        }

        return Product::where('seller_id', $userId)->whereKey((int) $productId)->first();
    }

    /**
     * ราคาหน้าร้านที่ลูกค้าเห็น/จ่าย (ราคาออนไลน์ + ค่าส่งพัสดุ · ร้านจด VAT รวม VAT แล้วทั้งคู่) จากค่าส่งที่กำลังกรอกในฟอร์ม — สูตรเดียวกับตะกร้าจริง (ShippingService)
     *
     * ค่าส่งพัสดุที่ลูกค้าจ่ายโอนเข้าร้านเต็มจำนวน (ไม่หัก GP — OrderDistributionService shipping_share)
     *
     * @param  array<string, mixed>  $shipping  method, fee, additional, weight_kg, weight_g, free_min
     * @return array<string, mixed>
     */
    private function storefrontPreview(Product $subject, float $price, array $shipping, float $sellerNet, PricingEngine $engine): array
    {
        $num = fn (string $key) => isset($shipping[$key]) && is_numeric($shipping[$key]) ? round(max(0.0, (float) $shipping[$key]), 3) : null;

        // สำเนาสินค้า (ไม่บันทึก) ใส่ราคาและค่าส่งที่กำลังกรอก
        $draft = (clone $subject)->forceFill([
            'price' => round($price, 2),
            'shipping_method' => $shipping['method'] ?? 'store_default',
            'shipping_fee' => $num('fee') ?? 0,
            'shipping_fee_additional' => $num('additional'),
            'shipping_weight_kg' => $num('weight_kg'),
            'weight' => $num('weight_g'),
            'free_shipping_min_amount' => $num('free_min'),
        ]);

        $shippingService = app(ShippingService::class);
        $preview = $shippingService->sellerPreview($draft);
        $store = $shippingService->storeFor($draft);

        // ร้านจด VAT: ราคาสินค้าและค่าส่งที่ลูกค้าเห็นรวม VAT แล้ว ไม่บวกเพิ่มตอนชำระ — สูตรเดียวกับตอนสั่งซื้อ
        $feeOne = $shippingService->buyerFee($draft, (float) $preview['fee_one']);
        $feeTwo = $shippingService->buyerFee($draft, (float) $preview['fee_two']);

        return ['fee_one' => $feeOne, 'fee_two' => $feeTwo] + $preview + [
            'price' => round($price, 2),
            'vat_in_price_rate' => $engine->productVatRate($draft),
            'buyer_total_one' => round($price + $feeOne, 2),
            'buyer_total_two' => round($price * 2 + $feeTwo, 2),
            'seller_receive_one' => round($sellerNet + $preview['fee_one'], 2),
            'rider_enabled' => (bool) ($store?->rider_delivery_enabled ?? false),
        ];
    }

    /**
     * สินค้าร่าง (ยังไม่บันทึก) ของร้านนี้ — ใช้หาอัตรา GP/VAT ตอนสร้างสินค้าใหม่หรือวางแผนแบบไม่เลือกสินค้า
     */
    private function draftProduct(int $userId, ?VendorStore $store, mixed $pv = null): Product
    {
        return (new Product)->forceFill([
            'seller_id' => $userId,
            'store_id' => $store?->id,
            'pv_value' => is_numeric($pv) ? max(0.0, (float) $pv) : 0,
        ]);
    }

    /**
     * อัตรา GP ตามแพ็กเกจ (อ่านไม่ได้ = ไม่แสดงตารางเทียบ แทนที่จะทำให้หน้าล้ม)
     *
     * @return array<int, array<string, mixed>>
     */
    private function safePackages(StrategyAdvisor $advisor): array
    {
        try {
            return $advisor->packageGpOptions();
        } catch (\Throwable $e) {
            Log::warning('Seller pricing: package GP options unavailable', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'price.required' => 'กรุณากรอกราคาร้าน',
            'price.required_without' => 'กรุณากรอกราคาร้าน',
            'price.numeric' => 'ราคาร้านต้องเป็นตัวเลข',
            'price.max' => 'ราคาร้านสูงเกินไป',
            'store_price.required_without' => 'กรุณากรอกราคาร้าน',
            'store_price.numeric' => 'ราคาร้านต้องเป็นตัวเลข',
            'store_price.max' => 'ราคาร้านสูงเกินไป',
            'cost.required' => 'กรุณากรอกต้นทุนต่อชิ้น (ใส่ 0 ได้ถ้ากรอกราคาคู่แข่ง)',
            'cost.numeric' => 'ต้นทุนต้องเป็นตัวเลข',
            'target_margin_percent.max' => 'เป้ากำไรต้องไม่เกิน 90%',
            'delivery.in' => 'วิธีจัดส่งไม่ถูกต้อง',
            '*.numeric' => 'กรุณากรอกเป็นตัวเลข',
            '*.min' => 'ค่าต้องไม่ติดลบ',
            '*.integer' => 'กรุณากรอกเป็นจำนวนเต็ม',
        ];
    }

    private function fail(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'code' => $code, 'message' => $message, 'data' => null], $status);
    }

    /**
     * ตอบกลับได้ทั้ง AJAX (JSON) และฟอร์มธรรมดา (redirect พร้อม flash)
     */
    private function respond(Request $request, bool $ok, string $code, string $message, int $status, array $data = [])
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $ok, 'code' => $code, 'message' => $message, 'data' => $data ?: null], $status);
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }
}
