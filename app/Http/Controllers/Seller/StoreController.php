<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\VendorStore;
use App\Services\ImageUploadService;
use App\Services\Seller\SellerStoreSettingsService;
use App\Services\Shop\StoreVatRequestService;
use App\Support\Tax\ThaiTaxId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreController extends Controller
{
    /**
     * แสดงหน้าตั้งค่าร้านค้า
     *
     * หมายเหตุ: Route นี้ถูกป้องกันด้วย middleware kyc.verified และ has.vendor.store
     * ดังนั้น user จะมี store ที่ active แน่นอนเมื่อเข้ามาถึงตรงนี้
     */
    public function settings(StoreVatRequestService $vatRequests)
    {
        $user = auth()->user();
        // 🐛 แก้ 2026-12-18: ใช้ "ร้านปัจจุบัน" (แถวล่าสุด) ตัวเดียวกับด่าน has.vendor.store
        $store = VendorStore::currentFor($user);

        // ถ้าไม่มี store (ไม่ควรเกิดขึ้นเพราะมี middleware) ให้ redirect ไป onboarding
        if (! $store) {
            return redirect()->route('seller.onboarding.index')
                ->with('info', 'กรุณาตั้งค่าร้านค้าของคุณก่อน');
        }

        return view('seller.store.settings', ['store' => $store, 'vatState' => $vatRequests->stateFor($store)]);
    }

    /**
     * ช่อง "เปิด/พักร้าน + ค่าส่ง/ยอดขั้นต่ำ" ใช้กติกาและตัวบันทึกเดียวกับแอป (SellerStoreSettingsService)
     */
    private const SHARED_FIELDS = ['accepting_orders', 'closed_message', 'minimum_order_amount', 'shipping_fee', 'free_shipping_threshold'];

    /**
     * สวิตช์พัก/เปิดรับออเดอร์จากแดชบอร์ด (แก้ช่องเดียว ไม่แตะค่าอื่นของร้าน)
     */
    public function toggleAcceptingOrders(Request $request, SellerStoreSettingsService $settings)
    {
        $data = $request->validate(['accepting_orders' => 'required|boolean'], [
            'accepting_orders.required' => 'กรุณาเลือกว่าจะเปิดหรือพักร้าน',
            'accepting_orders.boolean' => 'ค่าสวิตช์ไม่ถูกต้อง',
        ]);

        $user = $request->user();
        $store = VendorStore::currentQuery($user)->firstOrFail();
        $accepting = (bool) $data['accepting_orders'];
        $settings->update($user, $store, ['accepting_orders' => $accepting], $request->ip());

        return back()->with('success', $accepting ? 'เปิดรับออเดอร์แล้ว' : 'พักร้านแล้ว ลูกค้าสั่งซื้อไม่ได้จนกว่าจะเปิดอีกครั้ง');
    }

    /**
     * บันทึกการตั้งค่าร้าน
     */
    public function update(Request $request, SellerStoreSettingsService $settings)
    {
        $user = auth()->user();
        $store = VendorStore::currentQuery($user)->firstOrFail();

        $validated = $request->validate(array_intersect_key($settings->rules(), array_flip(self::SHARED_FIELDS)) + [
            'store_name' => 'required|string|max:255',
            'store_description' => 'nullable|string',
            'store_email' => 'nullable|email|max:255',
            'store_phone' => 'nullable|string|max:20',
            'store_address' => 'nullable|string',
            'store_city' => 'nullable|string|max:100',
            'store_state' => 'nullable|string|max:100',
            'store_postal_code' => 'nullable|string|max:20',
            'store_country' => 'nullable|string|max:100',
            // 🐛 (2026-09-25) SELLER-19: คอลัมน์เป็น enum('individual','company') — เดิมรับข้อความอิสระแล้ว 500
            'business_type' => 'required|in:individual,company',
            'tax_id' => 'nullable|string|max:50',
            'company_name' => 'nullable|string|max:255',
            'facebook_url' => 'nullable|url|max:255',
            'line_oa_id' => 'nullable|string|max:255',
            'instagram_url' => 'nullable|url|max:255',
            'twitter_url' => 'nullable|url|max:255',
            'tiktok_url' => 'nullable|url|max:255',
            'primary_color' => 'nullable|string|max:7',
            'secondary_color' => 'nullable|string|max:7',
            'store_logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'store_banner' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:4096',
            'banner_position_y' => 'nullable|numeric',
            // 🚚 (2026-12-19) ร้านตั้งค่าส่งตามน้ำหนักเอง: กิโลแรก + กิโลถัดไป (ว่าง = ใช้อัตรามาตรฐานระบบ)
            'weight_first_kg_fee' => 'nullable|numeric|min:0|max:100000',
            'weight_extra_kg_fee' => 'nullable|numeric|min:0|max:100000',
            // 🛵 (2026-12-19) ร้านส่งด้วยไรเดอร์ได้ไม่เกินกี่ กม. (ว่าง = เพดานระบบ)
            'rider_max_distance_km' => 'nullable|numeric|min:0|max:200',
            // 📦 ส่งของด่วน + ไรเดอร์ของเครื่อง POS (สวิตช์เดียวกัน): ต้องปักหมุดจุดรับของก่อนเปิด
            'rider_delivery_enabled' => 'nullable|boolean',
            'pickup_address' => 'nullable|string|max:500',
            'pickup_latitude' => 'nullable|numeric|between:-90,90|required_with:pickup_longitude|required_if:rider_delivery_enabled,1',
            'pickup_longitude' => 'nullable|numeric|between:-180,180|required_with:pickup_latitude|required_if:rider_delivery_enabled,1',
            // 🏪 รับที่ร้าน: ใช้หมุดจุดรับของเดียวกับไรเดอร์ (ตรวจหมุดด้านล่าง)
            'store_pickup_enabled' => 'nullable|boolean',
            // 💵 รับเงินสดตอนลูกค้ามารับเอง (ใช้ได้เมื่อเปิดรับที่ร้าน)
            'pickup_cash_enabled' => 'nullable|boolean',
        ], [
            'business_type.required' => 'กรุณาเลือกประเภทธุรกิจ',
            'business_type.in' => 'ประเภทธุรกิจไม่ถูกต้อง',
            'pickup_latitude.required_if' => 'เปิดส่งของด่วนต้องปักหมุดจุดรับของก่อน',
            'pickup_longitude.required_if' => 'เปิดส่งของด่วนต้องปักหมุดจุดรับของก่อน',
            'pickup_latitude.required_with' => 'กรุณาปักหมุดจุดรับของให้ครบ',
            'pickup_longitude.required_with' => 'กรุณาปักหมุดจุดรับของให้ครบ',
            'pickup_latitude.between' => 'พิกัดจุดรับของไม่ถูกต้อง',
            'pickup_longitude.between' => 'พิกัดจุดรับของไม่ถูกต้อง',
            'weight_first_kg_fee.numeric' => 'ค่าส่งกิโลแรกต้องเป็นตัวเลข',
            'weight_first_kg_fee.min' => 'ค่าส่งกิโลแรกต้องไม่ติดลบ',
            'weight_first_kg_fee.max' => 'ค่าส่งกิโลแรกสูงเกินไป',
            'weight_extra_kg_fee.numeric' => 'ค่าส่งกิโลถัดไปต้องเป็นตัวเลข',
            'weight_extra_kg_fee.min' => 'ค่าส่งกิโลถัดไปต้องไม่ติดลบ',
            'weight_extra_kg_fee.max' => 'ค่าส่งกิโลถัดไปสูงเกินไป',
            'rider_max_distance_km.numeric' => 'ระยะส่งไกลสุดต้องเป็นตัวเลข',
            'rider_max_distance_km.max' => 'ระยะส่งไกลสุดมากเกินไป',
        ] + $settings->messages());

        // แยกช่องที่ใช้ตัวบันทึกเดียวกับแอปออกไป (ว่าง → 0 ในคอลัมน์ NOT NULL, จัดรูปแบบเวลา) — เดิมส่งว่างแล้วหน้า 500
        $shared = array_intersect_key($validated, array_flip(self::SHARED_FIELDS));
        $validated = array_diff_key($validated, $shared);
        $shared += $settings->openingHoursFromForm($request);

        // ค่าส่งที่คิดเงินต้องเริ่มที่ ฿10 + ระยะส่งไกลสุดไม่เกินเพดานระบบ (กติกาเดียวกับแอป)
        $feeErrors = \App\Services\ShippingService::minimumFeeErrors($request->only(['shipping_fee', 'weight_first_kg_fee']), [
            'shipping_fee' => 'ค่าส่งเริ่มต้น',
            'weight_first_kg_fee' => 'ค่าส่งกิโลแรก',
        ]);
        if ($distanceError = \App\Services\Seller\SellerStoreSettingsService::riderMaxDistanceError($request->input('rider_max_distance_km'))) {
            $feeErrors['rider_max_distance_km'] = $distanceError;
        }
        if ($feeErrors !== []) {
            return back()->withInput()->withErrors($feeErrors);
        }
        $validated['rider_max_distance_km'] = is_numeric($request->input('rider_max_distance_km')) && (float) $request->input('rider_max_distance_km') > 0
            ? round((float) $request->input('rider_max_distance_km'), 2)
            : null;

        // ตั้งค่ากิโลถัดไปแต่ไม่ตั้งกิโลแรก = ยังไม่ได้เปิดอัตราของร้าน → ให้กรอกกิโลแรกก่อน
        if (! is_numeric($request->input('weight_first_kg_fee')) && is_numeric($request->input('weight_extra_kg_fee'))) {
            return back()->withInput()->withErrors([
                'weight_first_kg_fee' => 'กรุณากรอกค่าส่งกิโลแรกด้วย (ว่างทั้งสองช่อง = ใช้อัตรามาตรฐานระบบ)',
            ]);
        }

        // สวิตช์: ฟอร์ม V4 ส่ง hidden 0 + checkbox 1 (ไม่ติ๊ก = "0") → ต้องอ่านด้วย boolean() ไม่ใช่ has()
        // (has() จะเป็น true เสมอเพราะมี hidden 0 → ปิดรีวิวไม่ได้) · ไม่ส่งช่องมาเลย = ปิด เหมือนเดิม
        // COD: ไม่มีเก็บเงินปลายทางแล้ว ฟอร์มไม่แสดงสวิตช์นี้ → ไม่แตะค่าเดิมของร้าน
        $validated['enable_reviews'] = $request->boolean('enable_reviews');
        $validated['rider_delivery_enabled'] = $request->boolean('rider_delivery_enabled');
        $validated['pickup_latitude'] = is_numeric($request->input('pickup_latitude')) ? round((float) $request->input('pickup_latitude'), 7) : null;
        $validated['pickup_longitude'] = is_numeric($request->input('pickup_longitude')) ? round((float) $request->input('pickup_longitude'), 7) : null;

        // 🏪 รับที่ร้าน: เปลี่ยนเฉพาะเมื่อฟอร์มส่งช่องนี้มา · เปิด = ต้องมีหมุดจุดรับของ (ลูกค้าต้องรู้ว่าร้านอยู่ไหน)
        if ($request->has('store_pickup_enabled')) {
            $validated['store_pickup_enabled'] = $request->boolean('store_pickup_enabled');
            if ($validated['store_pickup_enabled'] && ($validated['pickup_latitude'] === null || $validated['pickup_longitude'] === null)) {
                return back()->withInput()->withErrors([
                    'store_pickup_enabled' => 'เปิดให้ลูกค้ามารับที่ร้านต้องปักหมุดจุดรับของก่อน',
                ]);
            }
        } else {
            unset($validated['store_pickup_enabled']);
        }
        if ($request->has('pickup_cash_enabled')) {
            $validated['pickup_cash_enabled'] = $request->boolean('pickup_cash_enabled');
        } else {
            unset($validated['pickup_cash_enabled']);
        }

        // 🧾 (2026-12-25) สถานะ VAT เปลี่ยนได้ทางคำขอที่แอดมินอนุมัติเท่านั้น และเลขผู้เสียภาษีของร้านที่ยืนยันแล้วถูกล็อก
        $vatErrors = StoreVatRequestService::sellerEditErrors($store, $request->only(['vat_registered', 'tax_id']));
        if ($vatErrors !== []) {
            return back()->withInput()->withErrors($vatErrors);
        }
        if ($store->vat_registered) {
            unset($validated['tax_id']);
        }

        $oldStoreImages = [];

        // Handle logo upload with WebP conversion
        if ($request->hasFile('store_logo')) {
            $oldStoreImages['stores/logos'] = $store->getRawOriginal('store_logo');
            $logoPath = $this->convertAndSaveAsWebP(
                $request->file('store_logo'),
                'stores/logos',
                400,  // max width
                400   // max height
            );
            $validated['store_logo'] = 'storage/'.$logoPath;
        }

        // Handle banner upload with WebP conversion
        if ($request->hasFile('store_banner')) {
            $oldStoreImages['stores/banners'] = $store->getRawOriginal('store_banner');
            $bannerPath = $this->convertAndSaveAsWebP(
                $request->file('store_banner'),
                'stores/banners',
                1920,  // max width
                600    // max height
            );
            $validated['store_banner'] = 'storage/'.$bannerPath;
        }

        // Update store slug if store name changed
        // 🔗 (2026-09-25) SELLER-18: ชื่อไทยได้ slug ว่าง/ชนร้านอื่น → ตัวสร้าง slug กลางที่ไม่ซ้ำ
        if ($validated['store_name'] !== $store->store_name) {
            $validated['store_slug'] = VendorStore::generateUniqueSlug($validated['store_name'], $store->id);
        }

        DB::transaction(function () use ($store, $validated, $settings, $user, $shared, $request) {
            $store->update($validated);
            $settings->update($user, $store, $shared, $request->ip());
        });

        // 🐛 (2026-12-25) เดิมหาไฟล์เก่าผิดที่ (ค่าในฐานมี "storage/" นำหน้า) รูปเก่าจึงไม่เคยถูกลบ
        foreach ($oldStoreImages as $directory => $old) {
            $settings->deleteReplacedImage($old, $directory);
        }

        // ซิงค์สีกับ StoreLayoutSetting (สร้างอัตโนมัติถ้ายังไม่มี)
        $colorFields = array_filter([
            'primary_color' => $validated['primary_color'] ?? null,
            'secondary_color' => $validated['secondary_color'] ?? null,
        ]);

        if (! empty($colorFields)) {
            $layoutSettings = \App\Models\StoreLayoutSetting::getOrCreateForUser($user->id);
            $layoutSettings->update($colorFields);
        }

        return redirect()->route('seller.store.settings')
            ->with('success', 'ตั้งค่าร้านค้าสำเร็จแล้ว');
    }

    /**
     * แปลงและบันทึกรูปภาพเป็นรูปแบบ WebP
     *
     * แปลงไม่ได้ (ไฟล์แปลก) = เก็บไฟล์เดิม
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
            return app(ImageUploadService::class)->uploadImage($file, $directory, $maxWidth, $maxHeight, 85);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // รูปใหญ่เกินที่เปิดได้ → แจ้งผู้ขาย ไม่เอาไฟล์ดิบขนาดใหญ่ขึ้นหน้าร้าน
            throw $e;
        } catch (\Exception $e) {
            // Fallback: ถ้าแปลง WebP ไม่สำเร็จ ให้บันทึกไฟล์ต้นฉบับ
            \Log::error('WebP conversion failed: '.$e->getMessage());

            // บันทึกไฟล์ต้นฉบับโดยไม่แปลง
            $originalPath = $file->store($directory, 'public');

            return $originalPath;
        }
    }

    /**
     * 🧾 ส่งคำขอยืนยันว่าร้านจดทะเบียน VAT (แอดมินเทียบทะเบียนกรมสรรพากรก่อนมีผล)
     */
    public function requestVat(Request $request, StoreVatRequestService $vatRequests)
    {
        $store = VendorStore::currentFor($request->user());
        abort_unless($store !== null, 404);

        $target = redirect()->to(route('seller.store.settings').'#tax');
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'vat_tax_id' => ['required', 'string', 'max:30', fn ($attribute, $value, $fail) => ThaiTaxId::isValid((string) $value) ?: $fail(ThaiTaxId::INVALID_MESSAGE)],
            'vat_registered_name' => 'required|string|max:255',
            'vat_document' => array_merge(['required'], StoreVatRequestService::DOCUMENT_RULES),
        ], [
            'vat_tax_id.required' => 'กรุณากรอกเลขประจำตัวผู้เสียภาษี 13 หลัก',
            'vat_registered_name.required' => 'กรุณากรอกชื่อผู้ประกอบการตามใบ ภ.พ.20',
            'vat_document.required' => 'กรุณาแนบรูปใบ ภ.พ.20',
            'vat_document.uploaded' => 'อัปโหลดรูปไม่สำเร็จ รูปต้องไม่เกิน 5MB',
            'vat_document.image' => 'ใบ ภ.พ.20 ต้องเป็นไฟล์รูปภาพ',
            'vat_document.mimes' => 'รูปใบ ภ.พ.20 ต้องเป็น JPG, PNG หรือ WebP',
            'vat_document.max' => 'รูปใบ ภ.พ.20 ต้องไม่เกิน 5MB',
        ]);
        if ($validator->fails()) {
            return $target->withErrors($validator)->withInput($request->only(['vat_tax_id', 'vat_registered_name']));
        }

        try {
            $vatRequests->submit($store, $request->user(), (string) $request->input('vat_tax_id'), (string) $request->input('vat_registered_name'), $request->file('vat_document'));
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return $target->withErrors(['vat_tax_id' => 'ส่งคำขอไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'])->withInput($request->only(['vat_tax_id', 'vat_registered_name']));
        } catch (\Exception $e) {
            return $target->withErrors(['vat_tax_id' => $e->getMessage()])->withInput($request->only(['vat_tax_id', 'vat_registered_name']));
        }

        return $target->with('success', 'ส่งคำขอ VAT แล้ว แอดมินจะตรวจกับทะเบียนกรมสรรพากรและแจ้งผลให้ทราบ');
    }
}
