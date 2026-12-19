<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\StoreLayoutSetting;
use App\Models\VendorStore;
use App\Services\Shop\StorefrontService;
use App\Support\Shop\StorefrontTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Store Layout Controller
 *
 * จัดการการตั้งค่า Layout ของร้านค้าผู้เช่า (Seller Store)
 * รองรับ: สี, แบนเนอร์, สไลด์, sections, และ custom styles
 *
 * @author TP-Affiliate
 */
class StoreLayoutController extends Controller
{
    /**
     * แสดงหน้า Layout Editor
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $user = auth()->user();
        $store = VendorStore::currentFor($user);

        if (! $store) {
            return redirect()->route('seller.store.settings')
                ->with('error', 'กรุณาตั้งค่าร้านค้าก่อนปรับแต่ง Layout');
        }

        // ดึงหรือสร้าง layout settings
        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);

        // ข้อมูลสำหรับ Store Builder V5 — เทมเพลต 3 แบบ + รายการส่วนของหน้าร้าน (ชุดเดียวกับแอป)
        $templates = collect(StorefrontTemplates::all())
            ->map(fn (array $t) => $t + ['preview' => StorefrontTemplates::previewUrl($t['key'])])
            ->all();
        $sectionDefs = StorefrontTemplates::sections();
        $sectionsOrder = StorefrontTemplates::normalizeOrder($layoutSettings->sections_order);
        $sectionsVisibility = StorefrontTemplates::normalizeVisibility($layoutSettings->sections_visibility);
        $templateKey = StorefrontTemplates::resolve($layoutSettings->layout_style);

        return view('seller.store.layout-editor', compact(
            'store',
            'layoutSettings',
            'templates',
            'sectionDefs',
            'sectionsOrder',
            'sectionsVisibility',
            'templateKey'
        ));
    }

    /**
     * บันทึกการตั้งค่า Layout ทั่วไป (Colors, Header, Footer)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveGeneral(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            // Theme Colors
            'primary_color' => 'nullable|string|regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/',
            'secondary_color' => 'nullable|string|regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/',
            'accent_color' => 'nullable|string|regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/',
            'text_color' => 'nullable|string|regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/',
            'background_color' => 'nullable|string|regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/',
            'header_bg_color' => 'nullable|string|regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/',
            'footer_bg_color' => 'nullable|string|regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/',
            // Header Section
            'header_style' => 'nullable|string|in:gradient,solid,image,transparent',
            'header_height' => 'nullable|integer|min:200|max:480',
            'show_store_logo' => 'nullable|boolean',
            'show_store_name' => 'nullable|boolean',
            'show_store_description' => 'nullable|boolean',
            'show_store_stats' => 'nullable|boolean',
            // Layout Style
            // เทมเพลต V5: royal_night | fresh_cream | gallery_minimal
            'layout_style' => ['nullable', 'string', Rule::in(StorefrontTemplates::keys())],
            'product_card_style' => 'nullable|string|in:default,minimal,detailed',
            'products_per_row' => 'nullable|integer|min:2|max:6',
            'sidebar_position' => 'nullable|string|in:left,right,none',
            'show_sidebar' => 'nullable|boolean',
            // Footer
            'show_footer' => 'nullable|boolean',
            'footer_content' => 'nullable|string|max:5000',
            'show_contact_info' => 'nullable|boolean',
            'show_social_links' => 'nullable|boolean',
            // ลบรูปปกหัวร้าน (ไฟล์ที่ร้านนี้อัปโหลดเองจะถูกลบจากดิสก์ด้วย)
            'clear_header_image' => 'nullable|boolean',
        ]);

        $clearHeader = (bool) ($validated['clear_header_image'] ?? false);
        unset($validated['clear_header_image']);

        // แปลง checkboxes เป็น boolean
        $booleanFields = [
            'show_store_logo', 'show_store_name', 'show_store_description',
            'show_store_stats', 'show_sidebar', 'show_footer',
            'show_contact_info', 'show_social_links',
        ];

        foreach ($booleanFields as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = (bool) $validated[$field];
            }
        }

        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
        if ($clearHeader) {
            $this->deleteOwnUpload($layoutSettings->header_image, (int) $user->id, 'headers');
            $validated['header_image'] = null;
        }
        $layoutSettings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกการตั้งค่าทั่วไปสำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * บันทึกการตั้งค่า Slider
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveSlider(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'slider_enabled' => 'nullable|boolean',
            'slider_autoplay_speed' => 'nullable|integer|min:1000|max:10000',
            'slider_show_arrows' => 'nullable|boolean',
            'slider_show_dots' => 'nullable|boolean',
            'slider_effect' => 'nullable|string|in:slide,fade,cube',
            'slider_images' => 'nullable|array|max:8',
            'slider_images.*.image' => 'nullable|string',
            'slider_images.*.link' => 'nullable|string',
            'slider_images.*.title' => 'nullable|string|max:255',
            'slider_images.*.subtitle' => 'nullable|string|max:500',
        ]);

        // แปลง checkboxes เป็น boolean
        $booleanFields = ['slider_enabled', 'slider_show_arrows', 'slider_show_dots'];
        foreach ($booleanFields as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = (bool) $validated[$field];
            }
        }

        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);

        // 🐛 แก้ 2026-12-18: เดิมรับ path รูปสไลด์เป็นข้อความอะไรก็ได้ แล้ว reset() ไปลบไฟล์ตาม path นั้น
        //   (ใส่ path รูปของร้านอื่นได้) → รับเฉพาะ รูปที่ร้านนี้อัปโหลดเอง / URL เต็ม / ค่าเดิมที่บันทึกไว้แล้ว
        $storedImages = collect(is_array($layoutSettings->slider_images) ? $layoutSettings->slider_images : [])
            ->map(fn ($slide) => is_array($slide) ? ($slide['image'] ?? null) : null)
            ->filter()
            ->all();

        foreach (($validated['slider_images'] ?? []) as $index => $slide) {
            $image = is_array($slide) ? ($slide['image'] ?? null) : null;

            if ($image === null || $image === ''
                || Str::startsWith($image, ['http://', 'https://'])
                || $this->isOwnLayoutUpload($image, (int) $user->id, 'sliders')
                || in_array($image, $storedImages, true)) {
                continue;
            }

            $message = 'รูปภาพสไลด์ไม่ถูกต้อง กรุณาอัพโหลดรูปใหม่';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => ['slider_images.'.$index.'.image' => [$message]],
            ], 422);
        }

        $layoutSettings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกการตั้งค่า Slider สำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * อัพโหลดรูปภาพ Slider
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadSliderImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:4096',
        ]);

        $user = auth()->user();

        try {
            $imagePath = $this->convertAndSaveAsWebP(
                $request->file('image'),
                'stores/sliders/'.$user->id,
                1920,
                800
            );

            return response()->json([
                'success' => true,
                'message' => 'อัพโหลดรูปภาพสำเร็จ',
                'path' => $imagePath,
                'url' => Storage::url($imagePath),
            ]);
        } catch (\Exception $e) {
            // 🐛 แก้ 2026-12-18: ไม่ส่งข้อความ exception ดิบให้ผู้ใช้ (หลุด path/รายละเอียดระบบ) — เก็บลง log แทน
            \Log::error('Store layout image upload failed: '.$e->getMessage(), ['user_id' => $user->id]);

            return response()->json([
                'success' => false,
                'message' => 'อัพโหลดรูปภาพไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }
    }

    /**
     * ลบรูปภาพ Slider
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteSliderImage(Request $request)
    {
        $request->validate([
            'path' => 'required|string',
        ]);

        $user = auth()->user();
        $path = $request->input('path');

        // ตรวจสอบว่าเป็นรูปของ user นี้
        // 🐛 แก้ 2026-12-18: เดิมใช้ str_contains → "stores/sliders/5/../../products/x.webp" และ
        //   ผู้ใช้ 5 กับโฟลเดอร์ "stores/sliders/51/" ผ่านได้ (ลบไฟล์ของคนอื่น) → ต้องขึ้นต้นด้วยโฟลเดอร์ของตัวเองเท่านั้น
        if (! $this->isOwnLayoutUpload($path, (int) $user->id, 'sliders')) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถลบรูปภาพนี้ได้',
            ], 403);
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        return response()->json([
            'success' => true,
            'message' => 'ลบรูปภาพสำเร็จ',
        ]);
    }

    /**
     * อัพโหลดรูปภาพ Header
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadHeaderImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:4096',
        ]);

        $user = auth()->user();

        try {
            // ลบรูปเก่า (ถ้ามี)
            $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
            if ($this->isOwnLayoutUpload($layoutSettings->header_image, (int) $user->id, 'headers')
                && Storage::disk('public')->exists($layoutSettings->header_image)) {
                Storage::disk('public')->delete($layoutSettings->header_image);
            }

            $imagePath = $this->convertAndSaveAsWebP(
                $request->file('image'),
                'stores/headers/'.$user->id,
                1920,
                600
            );

            // อัพเดท layout settings
            $layoutSettings->update(['header_image' => $imagePath]);

            return response()->json([
                'success' => true,
                'message' => 'อัพโหลดรูปภาพ Header สำเร็จ',
                'path' => $imagePath,
                'url' => Storage::url($imagePath),
            ]);
        } catch (\Exception $e) {
            // 🐛 แก้ 2026-12-18: ไม่ส่งข้อความ exception ดิบให้ผู้ใช้ (หลุด path/รายละเอียดระบบ) — เก็บลง log แทน
            \Log::error('Store layout image upload failed: '.$e->getMessage(), ['user_id' => $user->id]);

            return response()->json([
                'success' => false,
                'message' => 'อัพโหลดรูปภาพไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }
    }

    /**
     * บันทึกการตั้งค่า Featured Products
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveFeatured(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'show_featured_products' => 'nullable|boolean',
            'featured_title' => 'nullable|string|max:255',
            'featured_products_count' => 'nullable|integer|min:4|max:24',
        ]);

        if (isset($validated['show_featured_products'])) {
            $validated['show_featured_products'] = (bool) $validated['show_featured_products'];
        }

        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
        $layoutSettings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกการตั้งค่าสินค้าแนะนำสำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * บันทึกการตั้งค่า Categories Section
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveCategories(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'show_categories' => 'nullable|boolean',
            'categories_title' => 'nullable|string|max:255',
            'categories_style' => 'nullable|string|in:grid,list,carousel',
        ]);

        if (isset($validated['show_categories'])) {
            $validated['show_categories'] = (bool) $validated['show_categories'];
        }

        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
        $layoutSettings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกการตั้งค่าหมวดหมู่สำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * บันทึกการตั้งค่า Promotion Banner
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function savePromotion(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'show_promotion_banner' => 'nullable|boolean',
            'promotion_link' => 'nullable|string|max:500',
            'promotion_text' => 'nullable|string|max:255',
            'clear_promotion_image' => 'nullable|boolean',
        ]);

        $clearPromotion = (bool) ($validated['clear_promotion_image'] ?? false);
        unset($validated['clear_promotion_image']);

        if (isset($validated['show_promotion_banner'])) {
            $validated['show_promotion_banner'] = (bool) $validated['show_promotion_banner'];
        }

        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
        if ($clearPromotion) {
            $this->deleteOwnUpload($layoutSettings->promotion_image, (int) $user->id, 'promotions');
            $validated['promotion_image'] = null;
        }
        $layoutSettings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกการตั้งค่าโปรโมชั่นสำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * อัพโหลดรูปภาพ Promotion
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function uploadPromotionImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:4096',
        ]);

        $user = auth()->user();

        try {
            // ลบรูปเก่า (ถ้ามี)
            $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
            if ($this->isOwnLayoutUpload($layoutSettings->promotion_image, (int) $user->id, 'promotions')
                && Storage::disk('public')->exists($layoutSettings->promotion_image)) {
                Storage::disk('public')->delete($layoutSettings->promotion_image);
            }

            $imagePath = $this->convertAndSaveAsWebP(
                $request->file('image'),
                'stores/promotions/'.$user->id,
                1920,
                400
            );

            // อัพเดท layout settings
            $layoutSettings->update(['promotion_image' => $imagePath]);

            return response()->json([
                'success' => true,
                'message' => 'อัพโหลดรูปภาพโปรโมชั่นสำเร็จ',
                'path' => $imagePath,
                'url' => Storage::url($imagePath),
            ]);
        } catch (\Exception $e) {
            // 🐛 แก้ 2026-12-18: ไม่ส่งข้อความ exception ดิบให้ผู้ใช้ (หลุด path/รายละเอียดระบบ) — เก็บลง log แทน
            \Log::error('Store layout image upload failed: '.$e->getMessage(), ['user_id' => $user->id]);

            return response()->json([
                'success' => false,
                'message' => 'อัพโหลดรูปภาพไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }
    }

    /**
     * บันทึกการตั้งค่า Social Links
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveSocialLinks(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'social_links' => 'nullable|array',
            'social_links.facebook' => 'nullable|url|max:255',
            'social_links.line' => 'nullable|string|max:255',
            'social_links.instagram' => 'nullable|url|max:255',
            'social_links.twitter' => 'nullable|url|max:255',
            'social_links.tiktok' => 'nullable|url|max:255',
            'social_links.youtube' => 'nullable|url|max:255',
        ]);

        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
        $layoutSettings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึก Social Links สำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * บันทึกการตั้งค่า SEO
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveSeo(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'meta_keywords' => 'nullable|string|max:500',
        ]);

        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
        $layoutSettings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกการตั้งค่า SEO สำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * บันทึกการตั้งค่า Custom CSS/JS
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveCustomCode(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'custom_css' => 'nullable|string|max:10000',
            'custom_js' => 'nullable|string|max:10000',
        ]);

        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
        $layoutSettings->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'บันทึก Custom Code สำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * บันทึกลำดับ Sections
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveSectionsOrder(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'sections_order' => 'nullable|array|max:20',
            'sections_order.*' => ['string', Rule::in(StorefrontTemplates::defaultOrder())],
            'sections_visibility' => 'nullable|array',
            'sections_visibility.*' => 'boolean',
        ]);

        // เก็บเฉพาะคีย์ส่วนที่รู้จัก ไม่ซ้ำ และครบทุกส่วน (กันค่าแปลกปลอมเข้าไปอยู่ใน JSON)
        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);
        $update = [];
        if ($request->has('sections_order')) {
            $update['sections_order'] = StorefrontTemplates::normalizeOrder($validated['sections_order'] ?? []);
        }
        if ($request->has('sections_visibility')) {
            $update['sections_visibility'] = StorefrontTemplates::normalizeVisibility($validated['sections_visibility'] ?? []);
        }
        $layoutSettings->update($update);

        return response()->json([
            'success' => true,
            'message' => 'บันทึกลำดับ Sections สำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * เผยแพร่ Layout
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function publish()
    {
        $user = auth()->user();
        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);

        $layoutSettings->publish();

        return response()->json([
            'success' => true,
            'message' => 'เผยแพร่ Layout ร้านค้าสำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * ยกเลิกการเผยแพร่ Layout
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function unpublish()
    {
        $user = auth()->user();
        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);

        $layoutSettings->unpublish();

        return response()->json([
            'success' => true,
            'message' => 'ยกเลิกการเผยแพร่ Layout สำเร็จ',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * รีเซ็ต Layout กลับเป็นค่าเริ่มต้น
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function reset()
    {
        $user = auth()->user();
        $layoutSettings = StoreLayoutSetting::where('user_id', $user->id)->first();

        if ($layoutSettings) {
            // ลบรูปภาพทั้งหมด
            // 🐛 แก้ 2026-12-18: ลบเฉพาะไฟล์ในโฟลเดอร์ที่ร้านนี้อัปโหลดเอง — path ที่เก็บไว้อาจเป็นของคนอื่น/ค่าเก่า
            if ($this->isOwnLayoutUpload($layoutSettings->header_image, (int) $user->id, 'headers')
                && Storage::disk('public')->exists($layoutSettings->header_image)) {
                Storage::disk('public')->delete($layoutSettings->header_image);
            }
            if ($this->isOwnLayoutUpload($layoutSettings->promotion_image, (int) $user->id, 'promotions')
                && Storage::disk('public')->exists($layoutSettings->promotion_image)) {
                Storage::disk('public')->delete($layoutSettings->promotion_image);
            }
            // ลบรูป slider
            if (is_array($layoutSettings->slider_images)) {
                foreach ($layoutSettings->slider_images as $slide) {
                    $image = is_array($slide) ? ($slide['image'] ?? null) : null;

                    if ($this->isOwnLayoutUpload($image, (int) $user->id, 'sliders')
                        && Storage::disk('public')->exists($image)) {
                        Storage::disk('public')->delete($image);
                    }
                }
            }

            // ลบ layout settings
            $layoutSettings->delete();
        }

        // สร้างใหม่ด้วยค่าเริ่มต้น
        $newSettings = StoreLayoutSetting::getOrCreateForUser($user->id);

        return response()->json([
            'success' => true,
            'message' => 'รีเซ็ต Layout เป็นค่าเริ่มต้นสำเร็จ',
            'data' => $newSettings,
        ]);
    }

    /**
     * ใช้เทมเพลต Layout ที่เลือก
     *
     * จะเขียนทับเฉพาะค่าสี, header style, product card, layout settings
     * แต่ไม่เขียนทับ: รูปภาพ, ข้อความ, social links, SEO, custom code
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function applyTemplate(Request $request)
    {
        $request->validate([
            'template' => ['required', 'string', Rule::in(StorefrontTemplates::keys())],
        ]);

        $user = auth()->user();
        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);

        $success = $layoutSettings->applyPreset($request->template);

        if (! $success) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบเทมเพลตที่เลือก',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'ใช้เทมเพลต "'.StorefrontTemplates::get($request->template)['name'].'" แล้ว',
            'data' => $layoutSettings->fresh(),
        ]);
    }

    /**
     * ดึงข้อมูล Preview (สำหรับ iframe preview)
     *
     * @return \Illuminate\View\View
     */
    public function preview(Request $request)
    {
        $user = auth()->user();
        $store = VendorStore::currentFor($user);
        $layoutSettings = StoreLayoutSetting::getOrCreateForUser($user->id);

        // ข้อมูลจริงของร้าน (ร้านที่ยังไม่มีสินค้า → หน้า view ใช้สินค้าตัวอย่างแทน)
        $data = ['products' => null, 'categories' => collect(), 'featuredProducts' => collect(), 'stats' => [],
            'coupons' => [], 'reviews' => null, 'contact' => null];
        if ($store) {
            $storefront = app(StorefrontService::class);
            $raw = $storefront->reviews($store);
            $data = [
                'products' => $storefront->listing($store, $request),
                'categories' => $storefront->categories($store),
                'featuredProducts' => $storefront->featured($store, $layoutSettings),
                'stats' => $storefront->stats($store),
                'coupons' => $storefront->coupons($store)->map(fn ($c) => $storefront->couponCard($c))->all(),
                'reviews' => ['stats' => $raw['stats'], 'items' => $raw['items']->map(fn ($r) => $storefront->reviewCard($r))->all()],
                'contact' => $storefront->contactLink($store, $layoutSettings),
            ];
        }

        return view('seller.store.layout-preview', array_merge($data, [
            'store' => $store,
            'layoutSettings' => $layoutSettings,
            // ?embed=1 = เปิดในกรอบตัวอย่างของ Store Builder (ไม่มีแถบโหมดตัวอย่าง/ส่วนหัวเว็บ)
            'embedded' => $request->boolean('embed'),
        ]));
    }

    /**
     * ลบไฟล์รูปที่ร้านนี้อัปโหลดเอง (path ของคนอื่น/ค่าเก่าจะไม่ถูกแตะ)
     *
     * @param  mixed  $path  path ในดิสก์ public
     * @param  int  $userId  เจ้าของร้าน
     * @param  string  $folder  sliders | headers | promotions
     */
    private function deleteOwnUpload(mixed $path, int $userId, string $folder): void
    {
        if ($this->isOwnLayoutUpload($path, $userId, $folder) && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * path นี้เป็นไฟล์ที่ผู้ขายคนนี้อัปโหลดเองผ่านหน้า Layout หรือไม่
     *
     * ต้องขึ้นต้นด้วยโฟลเดอร์ที่ upload*Image() เขียนจริง (stores/{folder}/{userId}/) เท่านั้น
     * ห้ามมี ".." / backslash / ขึ้นต้นด้วย "/" — กันการไต่ออกไปลบไฟล์ของร้านอื่น
     *
     * @param  mixed  $path  path ในดิสก์ public (จาก request หรือค่าที่บันทึกไว้)
     * @param  int  $userId  เจ้าของร้าน
     * @param  string  $folder  sliders | headers | promotions
     */
    private function isOwnLayoutUpload(mixed $path, int $userId, string $folder): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        if (str_contains($path, '..') || str_contains($path, '\\') || str_contains($path, "\0") || str_starts_with($path, '/')) {
            return false;
        }

        return Str::startsWith($path, 'stores/'.$folder.'/'.$userId.'/');
    }

    /**
     * แปลงและบันทึกรูปภาพเป็นรูปแบบ WebP
     *
     * @param  \Illuminate\Http\UploadedFile  $file  ไฟล์รูปภาพที่อัปโหลด
     * @param  string  $directory  โฟลเดอร์ที่จะบันทึก
     * @param  int  $maxWidth  ความกว้างสูงสุด
     * @param  int  $maxHeight  ความสูงสูงสุด
     * @return string เส้นทางไฟล์ที่บันทึก
     */
    private function convertAndSaveAsWebP($file, $directory, $maxWidth = 1920, $maxHeight = 1080)
    {
        try {
            // สร้างชื่อไฟล์ unique
            $filename = Str::random(40).'.webp';
            $fullPath = $directory.'/'.$filename;

            // สร้าง ImageManager ด้วย GD driver (Intervention Image v3)
            $manager = new ImageManager(new Driver);

            // โหลดรูปภาพโดยใช้ Intervention Image v3 API
            $image = $manager->read($file->getPathname());

            // ปรับขนาดรูปภาพโดยรักษาสัดส่วน (ไม่ขยายถ้าเล็กกว่า)
            if ($image->width() > $maxWidth || $image->height() > $maxHeight) {
                $image->scaleDown(width: $maxWidth, height: $maxHeight);
            }

            // เข้ารหัสเป็น WebP ที่คุณภาพ 85
            $encodedImage = $image->toWebp(quality: 85);

            // บันทึกลง storage
            Storage::disk('public')->put($fullPath, (string) $encodedImage);

            return $fullPath;
        } catch (\Exception $e) {
            // Fallback: ถ้าแปลง WebP ไม่สำเร็จ ให้บันทึกไฟล์ต้นฉบับ
            \Log::error('WebP conversion failed: '.$e->getMessage());

            // บันทึกไฟล์ต้นฉบับโดยไม่แปลง
            $originalPath = $file->store($directory, 'public');

            return $originalPath;
        }
    }
}
