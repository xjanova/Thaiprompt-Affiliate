<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Models\StoreLayoutSetting;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Seller\SellerPanelGate;
use App\Support\Shop\StorefrontTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * ปรับแต่งหน้าร้านในแอป (Store Builder ฉบับมือถือ) — ข้อมูลชุดเดียวกับหน้าเว็บ /seller/store/layout
 *
 * สิทธิ์: ผ่านด่าน SellerPanelGate และแก้ได้เฉพาะหน้าร้านของตัวเอง (ไม่มี id ใน URL)
 *
 * GET /api/v1/seller/storefront  เทมเพลตที่เลือก + เทมเพลตทั้งหมด + ลำดับ/การแสดงส่วน + ค่าข้อความหลัก
 * PUT /api/v1/seller/storefront  แก้เฉพาะช่องที่ส่งมา (template, sections_order, sections_visibility, สี, หัวข้อ, โปรโมชัน)
 *
 * รูปแบนเนอร์สไลด์/รูปปก/CSS ยังแก้บนเว็บ (ลิงก์ web_builder_url) — แอปเน้นเลือกเทมเพลตและจัดส่วน
 */
class SellerStorefrontApiController extends Controller
{
    use SellerAppResponses;

    public function __construct(private readonly SellerPanelGate $gate) {}

    public function show(Request $request): JsonResponse
    {
        [, $store, $denied] = $this->ownStore($request);
        if ($denied) {
            return $denied;
        }

        return $this->ok($this->present($store), 'ดึงข้อมูลหน้าร้านสำเร็จ');
    }

    public function update(Request $request): JsonResponse
    {
        [, $store, $denied] = $this->ownStore($request);
        if ($denied) {
            return $denied;
        }

        $hex = 'regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/';
        $data = $this->validateOrFail($request, [
            'template' => ['sometimes', 'string', Rule::in(StorefrontTemplates::keys())],
            'sections_order' => ['sometimes', 'array', 'max:20'],
            'sections_order.*' => ['string', Rule::in(StorefrontTemplates::defaultOrder())],
            'sections_visibility' => ['sometimes', 'array'],
            'sections_visibility.*' => ['boolean'],
            'primary_color' => ['sometimes', 'nullable', 'string', $hex],
            'secondary_color' => ['sometimes', 'nullable', 'string', $hex],
            'accent_color' => ['sometimes', 'nullable', 'string', $hex],
            'featured_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'featured_products_count' => ['sometimes', 'integer', 'min:4', 'max:24'],
            'categories_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'promotion_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'promotion_link' => ['sometimes', 'nullable', 'string', 'max:500'],
            'show_store_description' => ['sometimes', 'boolean'],
            'show_store_stats' => ['sometimes', 'boolean'],
        ], [
            'template.in' => 'ไม่พบเทมเพลตที่เลือก',
            'sections_order.*.in' => 'มีส่วนของหน้าร้านที่ไม่รู้จัก',
            'primary_color.regex' => 'รหัสสีไม่ถูกต้อง (เช่น #d4a84b)',
            'secondary_color.regex' => 'รหัสสีไม่ถูกต้อง (เช่น #d4a84b)',
            'accent_color.regex' => 'รหัสสีไม่ถูกต้อง (เช่น #d4a84b)',
            'featured_products_count.*' => 'จำนวนสินค้าแนะนำต้องอยู่ระหว่าง 4–24 ชิ้น',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            DB::transaction(function () use ($store, $data) {
                $layout = StoreLayoutSetting::getOrCreateForUser((int) $store->user_id);

                // เปลี่ยนเทมเพลตก่อน (ตั้งสีของเทมเพลต) แล้วค่อยทับด้วยสีที่ส่งมาเอง (ถ้ามี)
                if (isset($data['template'])) {
                    $layout->applyPreset($data['template']);
                }

                $update = array_intersect_key($data, array_flip([
                    'primary_color', 'secondary_color', 'accent_color', 'featured_title', 'featured_products_count',
                    'categories_title', 'promotion_text', 'promotion_link', 'show_store_description', 'show_store_stats',
                ]));
                if (array_key_exists('sections_order', $data)) {
                    $update['sections_order'] = StorefrontTemplates::normalizeOrder($data['sections_order']);
                }
                if (array_key_exists('sections_visibility', $data)) {
                    // ส่วนที่แอปไม่ได้ส่งมา (เช่น footer ที่แอปไม่แสดง) คงค่าเดิมไว้
                    $current = StorefrontTemplates::normalizeVisibility($layout->sections_visibility);
                    $update['sections_visibility'] = StorefrontTemplates::normalizeVisibility(array_merge($current, $data['sections_visibility']));
                }
                foreach (['primary_color', 'secondary_color', 'accent_color'] as $color) {
                    if (array_key_exists($color, $update) && $update[$color] === null) {
                        unset($update[$color]);
                    }
                }

                if ($update !== []) {
                    $layout->update($update);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Seller storefront update failed (app)', ['store_id' => $store->id, 'error' => $e->getMessage()]);

            return $this->fail('SERVER_ERROR', 'บันทึกหน้าร้านไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }

        return $this->ok($this->present($store), 'บันทึกหน้าร้านแล้ว');
    }

    /**
     * ข้อมูลหน้าร้านสำหรับหน้าปรับแต่งในแอป
     *
     * @return array<string, mixed>
     */
    private function present(VendorStore $store): array
    {
        $layout = StoreLayoutSetting::getOrCreateForUser((int) $store->user_id);
        $order = StorefrontTemplates::normalizeOrder($layout->sections_order);
        $visibility = StorefrontTemplates::normalizeVisibility($layout->sections_visibility);
        $defs = StorefrontTemplates::sections();
        $template = StorefrontTemplates::resolve($layout->layout_style);

        return [
            'store_id' => (int) $store->id,
            'template' => $template,
            'templates' => array_values(array_map(fn (array $t) => [
                'key' => $t['key'],
                'name' => $t['name'],
                'name_th' => $t['name_th'],
                'tagline' => $t['tagline'],
                'description' => $t['description'],
                'dark' => (bool) $t['dark'],
                'palette' => $t['palette'],
                'colors' => $t['colors'],
                'preview' => StorefrontTemplates::previewUrl($t['key']),
            ], StorefrontTemplates::all())),
            'sections' => array_map(fn (string $key) => [
                'key' => $key,
                'label' => $defs[$key]['label'],
                'hint' => $defs[$key]['hint'],
                'app' => (bool) $defs[$key]['app'],
                'visible' => (bool) ($visibility[$key] ?? true),
            ], $order),
            'settings' => [
                'primary_color' => $layout->primary_color,
                'secondary_color' => $layout->secondary_color,
                'accent_color' => $layout->accent_color,
                'featured_title' => $layout->featured_title,
                'featured_products_count' => (int) ($layout->featured_products_count ?: 8),
                'categories_title' => $layout->categories_title,
                'promotion_text' => $layout->promotion_text,
                'promotion_link' => $layout->promotion_link,
                'show_store_description' => (bool) $layout->show_store_description,
                'show_store_stats' => (bool) $layout->show_store_stats,
                'slides_count' => count(array_filter(is_array($layout->slider_images) ? $layout->slider_images : [], fn ($s) => is_array($s) && ! empty($s['image']))),
            ],
            'web_builder_url' => route('seller.store.layout.index'),
            'web_store_url' => $store->store_slug ? route('store.show', $store->store_slug) : null,
        ];
    }

    /**
     * ร้านของผู้เรียก (ต้องผ่านด่านผู้ขายและมีร้าน)
     *
     * @return array{0: ?User, 1: ?VendorStore, 2: ?JsonResponse}
     */
    private function ownStore(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $gate = $this->gate->check($user, requireStore: true);

        if (! $gate['ok']) {
            return [null, null, $this->denied($gate)];
        }

        return [$user, $gate['store'], null];
    }
}
