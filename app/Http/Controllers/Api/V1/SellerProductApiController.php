<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ShopException;
use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Concerns\ChecksProductPhoto;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductSafety\ProductPhotoReviewService;
use App\Services\Seller\ProductLimitGuard;
use App\Services\Seller\ProductVariantService;
use App\Services\Seller\SellerPanelGate;
use App\Services\Seller\SellerProductService;
use App\Services\Shop\ShopPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * จัดการสินค้าของร้านในแอป — กติกาเดียวกับหลังร้านเว็บ /seller/products (SellerProductService)
 *
 * สิทธิ์: ผ่านด่าน SellerPanelGate (ผู้ขาย + KYC + ร้านเปิดอยู่ + มีแพ็กเกจ) และแตะได้เฉพาะสินค้า seller_id = ตัวเอง
 *        (สินค้าของคนอื่น = 404 เหมือนไม่มีอยู่ — กัน IDOR)
 *
 * GET    /seller/products                    รายการ (?filter=all|active|hidden|out_of_stock|low_stock|blocked&search=&page=&per_page=)
 * GET    /seller/products/meta               หมวดหมู่ + GP/VAT + เพดาน
 * POST   /seller/products/quote              คำนวณเงินที่ร้านได้รับ {store_price (หรือ price แบบเดิม = ราคาร้าน), cost?, product_id?}
 *                                            → store_price, online_price, channel_preview (ออนไลน์/รับที่ร้าน/POS)
 * POST   /seller/products                    สร้าง (multipart: ช่องข้อมูล + main_image + images[]) · header Idempotency-Key
 * GET    /seller/products/{id}               รายละเอียด
 * PUT    /seller/products/{id}               แก้ข้อมูล (JSON — รูปใช้ endpoint รูป) · expected_stock_quantity? กันเขียนทับสต็อก (409 STOCK_CHANGED)
 * POST   /seller/products/{id}/active        เปิด/ปิดการขาย {is_active}
 * POST   /seller/products/{id}/stock         ปรับสต็อก {stock_quantity}
 * DELETE /seller/products/{id}               ลบ (soft delete)
 * 📷 รูปหลักไม่ผ่าน AI = 422 + data.can_confirm → ส่งซ้ำพร้อม confirm_photo_review=1 เพื่อใช้รูปนี้และรอแอดมินอนุมัติ
 * POST   /seller/products/{id}/images        เพิ่มรูป (multipart images[])
 * DELETE /seller/products/{id}/images/{img}  ลบรูป (0 = รูปหลัก)
 * POST   /seller/products/{id}/images/main   ตั้งรูปหลัก {image_id}
 * POST   /seller/products/{id}/images/order  เรียงรูปเพิ่มเติม {order: [id...]}
 */
class SellerProductApiController extends Controller
{
    use ChecksProductPhoto, SellerAppResponses;

    /** เวลาที่จำผลการสร้างสินค้าต่อ Idempotency-Key (กันสร้างซ้ำตอนเน็ตหลุดแล้วกดใหม่) */
    private const IDEMPOTENCY_TTL_HOURS = 24;

    /** เวลาล็อกระหว่างสร้าง (ครอบเวลาอัปโหลดรูปหลายรูปบนเน็ตช้า) */
    private const CREATE_LOCK_SECONDS = 120;

    public function __construct(
        private readonly SellerPanelGate $gate,
        private readonly SellerProductService $products,
        private readonly ProductLimitGuard $productLimit,
        private readonly ProductPhotoReviewService $photoReviews,
    ) {}

    public function index(Request $request): JsonResponse
    {
        [$user, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'filter' => 'nullable|string',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ], ['search.max' => 'คำค้นต้องไม่เกิน 100 ตัวอักษร']);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $filter = in_array($data['filter'] ?? 'all', SellerProductService::FILTERS, true) ? ($data['filter'] ?? 'all') : 'all';
        $paginator = $this->products
            ->listQuery($user, $filter, $data['search'] ?? null)
            ->paginate((int) ($data['per_page'] ?? 20));

        return $this->ok([
            'products' => collect($paginator->items())->map(fn (Product $p) => $this->products->present($p))->values(),
            'pagination' => ShopPresenter::pagination($paginator),
            'counts' => $this->products->counts($user),
            'filter' => $filter,
        ], 'ดึงรายการสินค้าสำเร็จ');
    }

    public function meta(Request $request): JsonResponse
    {
        [$user, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        return $this->ok($this->products->formMeta($user), 'ดึงข้อมูลฟอร์มสินค้าสำเร็จ');
    }

    public function quote(Request $request): JsonResponse
    {
        [$user, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        // store_price = ราคาร้าน · แอปรุ่นเก่าส่ง price → ถือเป็นราคาร้าน
        $data = $this->validateOrFail($request, [
            'store_price' => 'nullable|required_without:price|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            'price' => 'nullable|required_without:store_price|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            'cost' => 'nullable|numeric|min:0|max:'.SellerProductService::MAX_PRICE,
            'product_id' => 'nullable|integer|min:1',
        ], [
            'price.required_without' => 'กรุณากรอกราคาร้าน',
            'price.numeric' => 'ราคาขายต้องเป็นตัวเลข',
            'price.min' => 'ราคาขายต้องไม่ติดลบ',
            'price.max' => 'ราคาขายสูงเกินไป',
            'store_price.required_without' => 'กรุณากรอกราคาร้าน',
            'store_price.numeric' => 'ราคาร้านต้องเป็นตัวเลข',
            'store_price.min' => 'ราคาร้านต้องไม่ติดลบ',
            'store_price.max' => 'ราคาร้านสูงเกินไป',
            'cost.numeric' => 'ต้นทุนต้องเป็นตัวเลข',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        // สินค้าของคนอื่น = ถือว่าไม่ได้เลือก (คำนวณแบบสินค้าใหม่ของร้านตัวเอง)
        $product = isset($data['product_id']) ? $this->products->findOwned($user, (int) $data['product_id']) : null;
        $storePrice = $this->products->resolveStorePrice($data);

        try {
            return $this->ok(
                $this->products->quote($user, $storePrice, isset($data['cost']) ? (float) $data['cost'] : null, $product),
                'คำนวณแล้ว'
            );
        } catch (\Throwable $e) {
            Log::error('Seller product quote failed (app)', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return $this->fail('QUOTE_FAILED', 'คำนวณราคาไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        [$user, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $product = $this->products->findOwned($user, $id);
        if (! $product) {
            return $this->notFound();
        }

        return $this->ok($this->products->present($product, true), 'ดึงข้อมูลสินค้าสำเร็จ');
    }

    public function store(Request $request): JsonResponse
    {
        [$user, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, $this->products->rules(), $this->products->messages());
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $variants = $this->parseVariants($data);
        if ($variants instanceof JsonResponse) {
            return $variants;
        }

        // กันสร้างซ้ำ: key เดียวกัน = ผลเดิม (เน็ตหลุดหลังบันทึกแล้วกดใหม่ จะไม่ได้สินค้าซ้อน)
        $key = $this->idempotencyKey($request);
        $cacheKey = $key ? 'seller-product-create:'.$user->id.':'.$key : null;

        if ($cacheKey && ($replayed = $this->replay($user, $cacheKey))) {
            return $replayed;
        }

        $lock = $cacheKey ? Cache::lock($cacheKey.':lock', self::CREATE_LOCK_SECONDS) : null;
        if ($lock && ! $lock->get()) {
            return $this->fail('REQUEST_IN_PROGRESS', 'กำลังบันทึกสินค้านี้อยู่ รอสักครู่นะ', 409);
        }

        try {
            // เช็คซ้ำหลังได้ล็อก (อีกคำขอเพิ่งบันทึกเสร็จระหว่างรอ)
            if ($cacheKey && ($replayed = $this->replay($user, $cacheKey))) {
                return $replayed;
            }

            // 💎 จำนวนสินค้าสูงสุดตามแพ็กเกจร้าน (เช็คหลังกันกดซ้ำ — คำขอเดิมที่บันทึกไปแล้วยังได้ผลเดิม)
            if ($blocked = $this->productLimit->check($user)) {
                return $this->fail('PRODUCT_LIMIT_REACHED', $blocked['message'], 422, [
                    'limit' => $blocked['limit'],
                    'count' => $blocked['count'],
                ]);
            }

            $main = $request->file('main_image');
            $gallery = array_values(array_filter(
                (array) $request->file('images', []),
                fn ($f) => $f instanceof UploadedFile
            ));

            // 🛡️ AI ตรวจรูป/สินค้าผิดกฎหมาย ก่อนบันทึก
            $flag = $this->products->contentDenied((int) $user->id, 'app', $data, SellerProductService::incomingMain($main, $gallery), null, $variants);
            if ($blocked = $this->photoBlocked($request, $flag)) {
                return $blocked;
            }

            $product = DB::transaction(function () use ($user, $data, $main, $gallery, $variants, $flag) {
                $product = $this->products->create($user, $data, $main instanceof UploadedFile ? $main : null, $gallery, $variants);
                $this->photoReviews->settle($product, $flag, (int) $user->id);

                return $product;
            });

            if ($cacheKey) {
                Cache::put($cacheKey, (int) $product->id, now()->addHours(self::IDEMPOTENCY_TTL_HOURS));
            }

            $fresh = $this->products->findOwned($user, (int) $product->id) ?? $product;

            return $this->ok($this->products->present($fresh, true), $this->savedMessage($fresh, 'เพิ่มสินค้าเรียบร้อยแล้ว'), 201);
        } catch (ValidationException $e) {
            return $this->variantFailure($e);
        } catch (\Throwable $e) {
            Log::error('Seller product create failed (app)', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return $this->fail('SERVER_ERROR', 'บันทึกสินค้าไม่สำเร็จ กรุณาตรวจสอบข้อมูลและรูปภาพ แล้วลองใหม่อีกครั้ง', 500);
        } finally {
            $lock?->release();
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        [$user, $product, $denied] = $this->editable($request, $id);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, $this->products->rules($product), $this->products->messages());
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $variants = $this->parseVariants($data);
        if ($variants instanceof JsonResponse) {
            return $variants;
        }

        // 🛡️ (2026-12-23) แอปรุ่น 3.402.0 และเก่ากว่าไม่ได้อ่านตัวเลือกเดิม แล้วส่ง enabled=false ทุกครั้งที่บันทึก
        //    → สี/ขนาดของสินค้าหายทั้งหมด · ปิดตัวเลือกได้เฉพาะเมื่อส่ง remove_variants=true (ผู้ขายกดยืนยันแล้ว)
        //    null = ไม่แตะตัวเลือก: service บันทึกช่องอื่น ไม่เขียนสต็อกหลัก แล้วรวมสต็อกจากตัวเลือกให้ใหม่
        $optionsKept = false;
        if (is_array($variants) && ! $variants['enabled'] && ! $request->boolean('remove_variants')) {
            $variants = null;
            $optionsKept = $product->hasVariantOptions();
        }

        // 🛡️ AI ตรวจเฉพาะเมื่อชื่อ/รายละเอียด/ตัวเลือกเปลี่ยน
        $flag = $this->products->contentDenied((int) $user->id, 'app', $data, null, $product, $variants);
        if ($blocked = $this->photoBlocked($request, $flag)) {
            return $blocked;
        }

        try {
            DB::transaction(function () use ($product, $data, $variants, $flag, $user) {
                $this->products->update($product, $data, $variants);
                $this->photoReviews->settle($product, $flag, (int) $user->id);
            });
        } catch (ValidationException $e) {
            return $this->variantFailure($e);
        } catch (ShopException $e) {
            // 🐛 แก้ 2026-12-18: สต็อกเปลี่ยนระหว่างแก้ไข (ส่ง expected_stock_quantity มา) → 409 STOCK_CHANGED รูปเดียวกับ endpoint ปรับสต็อก
            return $this->fail($e->errorCode, $e->getMessage(), $e->httpStatus, $e->context);
        } catch (\Throwable $e) {
            Log::error('Seller product update failed (app)', ['user_id' => $user->id, 'product_id' => $product->id, 'error' => $e->getMessage()]);

            return $this->fail('SERVER_ERROR', 'บันทึกการแก้ไขสินค้าไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }

        return $this->ok(
            $this->presentFresh($user, $product),
            $this->savedMessage($product, $optionsKept ? 'บันทึกสินค้าเรียบร้อยแล้ว ตัวเลือกสินค้าเดิมยังอยู่ครบ' : 'บันทึกสินค้าเรียบร้อยแล้ว')
        );
    }

    public function setActive(Request $request, int $id): JsonResponse
    {
        [$user, $denied] = $this->seller($request);
        if ($denied) {
            return $denied;
        }

        $product = $this->products->findOwned($user, $id);
        if (! $product) {
            return $this->notFound();
        }
        // สินค้าที่ทีมงานระงับ → เปิด/ปิดเองไม่ได้ (สินค้ามีตัวเลือกย่อยยังเปิด/ปิดได้ ไม่กระทบตัวเลือก)
        if ($product->is_blocked) {
            $reason = $this->products->readOnlyReason($product);

            return $this->fail('PRODUCT_BLOCKED', $reason['message'] ?? 'สินค้านี้ถูกระงับโดยทีมงาน', 423);
        }

        $data = $this->validateOrFail($request, ['is_active' => 'required|boolean'], $this->products->messages());
        if ($data instanceof JsonResponse) {
            return $data;
        }

        if ($data['is_active'] && $product->photoHeld()) {
            return $this->fail('PHOTO_REVIEW_REQUIRED', (string) $product->photoReviewMessage(), 423);
        }

        $this->products->setActive($product, (bool) $data['is_active']);

        return $this->ok(
            $this->presentFresh($user, $product),
            $data['is_active'] ? 'เปิดขายสินค้าแล้ว' : 'ปิดการขายสินค้าแล้ว'
        );
    }

    public function updateStock(Request $request, int $id): JsonResponse
    {
        [$user, $product, $denied] = $this->editable($request, $id);
        if ($denied) {
            return $denied;
        }

        // expected_stock_quantity (ไม่บังคับ) = สต็อกที่ผู้ขายเห็นก่อนแก้ → เปลี่ยนไปแล้วตอบ 409 STOCK_CHANGED ไม่เขียนทับ
        $data = $this->validateOrFail($request, [
            'stock_quantity' => 'required|integer|min:0|max:1000000',
            'expected_stock_quantity' => 'nullable|integer',
        ], $this->products->messages());
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $expected = isset($data['expected_stock_quantity']) ? (int) $data['expected_stock_quantity'] : null;
        // สินค้ามีตัวเลือก: สต็อกรวมคำนวณจากตัวเลือก แก้รายตัวเลือกในหน้าแก้ไขสินค้า
        if ($product->hasVariantOptions()) {
            return $this->fail('HAS_VARIANTS', 'สินค้านี้มีตัวเลือก กรุณาแก้สต็อกของแต่ละตัวเลือกในหน้าแก้ไขสินค้า', 422);
        }

        $result = $this->products->setStock($product, (int) $data['stock_quantity'], $expected);

        if (! $result['ok']) {
            return $this->fail($result['code'], $result['message'], 409, [
                'stock_quantity' => $result['current'],
            ]);
        }

        return $this->ok($this->presentFresh($user, $product), 'อัปเดตสต็อกเรียบร้อยแล้ว');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        [$user, $product, $denied] = $this->editable($request, $id);
        if ($denied) {
            return $denied;
        }

        $this->products->delete($product);

        return $this->ok(['id' => (int) $product->id], 'ลบสินค้าเรียบร้อยแล้ว');
    }

    public function addImages(Request $request, int $id): JsonResponse
    {
        [$user, $product, $denied] = $this->editable($request, $id);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, $this->products->imageRules(), $this->products->messages());
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $files = array_values(array_filter((array) $request->file('images', []), fn ($f) => $f instanceof UploadedFile));

        // 🛡️ AI ตรวจเฉพาะเมื่อรูปใหม่จะขึ้นเป็นรูปหลัก
        $newMain = SellerProductService::incomingMain(null, $files, $product);
        $flag = $newMain ? $this->products->contentDenied((int) $user->id, 'app', [], $newMain, $product) : null;
        if ($blocked = $this->photoBlocked($request, $flag)) {
            return $blocked;
        }

        try {
            $result = $this->changeMain($product, $flag, $newMain !== null, fn () => $this->products->addImages($product, $files));
        } catch (ValidationException $e) {
            return $this->fail('VALIDATION_ERROR', $e->getMessage(), 422, [], $e->errors());
        } catch (\Throwable $e) {
            Log::error('Seller product add images failed (app)', ['product_id' => $product->id, 'error' => $e->getMessage()]);

            return $this->fail('UPLOAD_FAILED', 'อัปโหลดรูปไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }

        if (! $result['ok']) {
            return $this->fail($result['code'], $result['message'], 422);
        }

        return $this->ok($this->presentFresh($user, $product), $this->savedMessage($product, 'อัปโหลดรูปสินค้าแล้ว'));
    }

    public function deleteImage(Request $request, int $id, int $imageId): JsonResponse
    {
        [$user, $product, $denied] = $this->editable($request, $id);
        if ($denied) {
            return $denied;
        }

        // ลบรูปหลัก = รูปถัดไปขึ้นมาแทน จึงต้องผ่านการตรวจเหมือนกัน
        $newMain = $imageId === 0 ? $this->products->galleryPath($product) : null;
        $flag = $newMain ? $this->products->contentDenied((int) $user->id, 'app', [], $newMain, $product) : null;
        if ($blocked = $this->photoBlocked($request, $flag)) {
            return $blocked;
        }

        $result = $this->changeMain($product, $flag, $newMain !== null, fn () => $this->products->deleteImage($product, $imageId));
        if (! $result['ok']) {
            return $this->fail($result['code'], $result['message'], $result['status']);
        }

        return $this->ok($this->presentFresh($user, $product), $this->savedMessage($product, 'ลบรูปแล้ว'));
    }

    public function setMainImage(Request $request, int $id): JsonResponse
    {
        [$user, $product, $denied] = $this->editable($request, $id);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, ['image_id' => 'required|integer|min:1'], $this->products->messages());
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $newMain = $this->products->galleryPath($product, (int) $data['image_id']);
        $flag = $newMain ? $this->products->contentDenied((int) $user->id, 'app', [], $newMain, $product) : null;
        if ($blocked = $this->photoBlocked($request, $flag)) {
            return $blocked;
        }

        $result = $this->changeMain($product, $flag, $newMain !== null, fn () => $this->products->setMainImage($product, (int) $data['image_id']));
        if (! $result['ok']) {
            return $this->fail($result['code'], $result['message'], $result['status']);
        }

        return $this->ok($this->presentFresh($user, $product), $this->savedMessage($product, 'ตั้งรูปหลักแล้ว'));
    }

    public function reorderImages(Request $request, int $id): JsonResponse
    {
        [$user, $product, $denied] = $this->editable($request, $id);
        if ($denied) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'order' => 'required|array|max:'.SellerProductService::MAX_GALLERY_IMAGES,
            'order.*' => 'integer|min:1',
        ], $this->products->messages());
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $result = $this->products->reorderImages($product, $data['order']);
        if (! $result['ok']) {
            return $this->fail($result['code'], $result['message'], $result['status']);
        }

        return $this->ok($this->presentFresh($user, $product), 'เรียงรูปใหม่แล้ว');
    }

    // =====================================================
    // ตัวช่วย
    // =====================================================

    /**
     * ยังบันทึกไม่ได้เพราะด่าน AI — can_confirm = ส่งซ้ำพร้อม confirm_photo_review=1 ได้ (รอแอดมินอนุมัติรูป)
     *
     * @param  array<string, mixed>|null  $flag
     */
    private function photoBlocked(Request $request, ?array $flag): ?JsonResponse
    {
        if ($flag === null || ($flag['can_confirm'] && $this->photoConfirmed($request))) {
            return null;
        }

        return $this->fail($flag['code'], $flag['message'], $flag['status'], [
            'can_confirm' => $flag['can_confirm'],
            'photo_issue' => $flag['photo_issue'],
        ]);
    }

    /**
     * เปลี่ยนรูปหลักพร้อมตั้งสถานะรออนุมัติใน transaction เดียวกัน
     *
     * @param  array<string, mixed>|null  $flag
     * @param  callable(): array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private function changeMain(Product $product, ?array $flag, bool $mainChanges, callable $change): array
    {
        return DB::transaction(function () use ($product, $flag, $mainChanges, $change) {
            $result = $change();
            if ($result['ok'] && $mainChanges) {
                $this->photoReviews->settle($product, $flag, (int) auth()->id());
            }

            return $result;
        });
    }

    private function savedMessage(Product $product, string $message): string
    {
        return $product->photoHeld() ? $message.' · '.$product->photoReviewMessage() : $message;
    }

    /**
     * @return array{0: ?User, 1: ?JsonResponse}
     */
    private function seller(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $gate = $this->gate->check($user);

        return $gate['ok'] ? [$user, null] : [null, $this->denied($gate)];
    }

    /**
     * สินค้าของผู้เรียกที่แก้จากแอปได้ (ระงับ/มีตัวเลือกย่อย = 423 พร้อมเหตุผล)
     *
     * @return array{0: ?User, 1: ?Product, 2: ?JsonResponse}
     */
    /**
     * ตัวเลือกสินค้า (variants_json) — ไม่ส่งคีย์ = null (ไม่แตะตัวเลือกเดิม)
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|JsonResponse|null
     */
    private function parseVariants(array $data): array|JsonResponse|null
    {
        if (! array_key_exists('variants_json', $data)) {
            return null;
        }

        try {
            $default = (float) ($data['store_price'] ?? $data['price'] ?? 0);

            return app(ProductVariantService::class)->parsePayload($data['variants_json'], $default > 0 ? $default : 1.0);
        } catch (ValidationException $e) {
            return $this->variantFailure($e);
        }
    }

    private function variantFailure(ValidationException $e): JsonResponse
    {
        $errors = $e->errors();
        $first = (string) (collect($errors)->flatten()->first() ?? 'ข้อมูลตัวเลือกสินค้าไม่ถูกต้อง');

        return $this->fail('VALIDATION_ERROR', $first, 422, [], $errors);
    }

    private function editable(Request $request, int $id): array
    {
        [$user, $denied] = $this->seller($request);
        if ($denied) {
            return [null, null, $denied];
        }

        $product = $this->products->findOwned($user, $id);
        if (! $product) {
            return [null, null, $this->notFound()];
        }

        $readOnly = $this->products->readOnlyReason($product);
        if ($readOnly) {
            return [null, null, $this->fail($readOnly['code'], $readOnly['message'], 423, [
                'web_edit_path' => '/seller/products/'.$product->id.'/edit',
            ])];
        }

        return [$user, $product, null];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentFresh(User $user, Product $product): array
    {
        $fresh = $this->products->findOwned($user, (int) $product->id) ?? $product->fresh(['images', 'category:id,name']);

        return $this->products->present($fresh, true);
    }

    /**
     * Idempotency-Key จาก header (รับเฉพาะตัวอักษร/ตัวเลข/ขีด ยาวไม่เกิน 100)
     */
    private function idempotencyKey(Request $request): ?string
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));

        return $key !== '' && preg_match('/^[A-Za-z0-9\-_]{8,100}$/', $key) ? $key : null;
    }

    /**
     * สินค้าที่เคยสร้างด้วย key นี้ (ยังเป็นของผู้ใช้และยังไม่ถูกลบ) → ตอบผลเดิม
     */
    private function replay(User $user, string $cacheKey): ?JsonResponse
    {
        $existingId = Cache::get($cacheKey);
        if (! $existingId) {
            return null;
        }

        $existing = $this->products->findOwned($user, (int) $existingId);

        return $existing
            ? $this->ok($this->products->present($existing, true), 'เพิ่มสินค้าเรียบร้อยแล้ว', 200, ['replayed' => true])
            : null;
    }

    private function notFound(): JsonResponse
    {
        return $this->fail('PRODUCT_NOT_FOUND', 'ไม่พบสินค้านี้ หรือคุณไม่มีสิทธิ์แก้ไข', 404);
    }
}
