<?php

namespace App\Services\Seller;

use App\Models\ClassroomCourse;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Services\Classroom\TrainingGate;
use App\Services\NotificationService;
use App\Support\Seller\SellerAgreement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 🏪 คำขอเปิดร้าน e-commerce (SELLER-07) — ตรรกะเดียวใช้ร่วมกันระหว่างเว็บ (/user/seller-apply) และแอป (/api/v1/seller/application)
 *
 * ขั้นตอน:
 *   1. สมาชิกยื่นคำขอ → สร้าง VendorStore status=pending, is_active=false
 *   2. แอดมินอนุมัติที่ /admin/seller-applications → ร้าน active + ผู้ใช้กลายเป็น role seller
 *   3. ผู้ขายยืนยันตัวตน (KYC) แล้วเริ่มลงสินค้าได้
 *
 * คำขอที่ถูกปฏิเสธ = ร้าน status=closed + suspension_reason เก็บเหตุผล → แก้ไขแล้วยื่นใหม่ได้ (แถวเดิม ไม่สร้างร้านซ้อน)
 */
class SellerApplicationService
{
    /**
     * role ที่สมัครเปิดร้านเองได้ (role อื่นเช่น provider/manager มีพื้นที่ทำงานของตัวเอง
     * การเปลี่ยนเป็น seller จะทำให้เข้าพื้นที่เดิมไม่ได้ → ต้องให้แอดมินจัดการ)
     */
    public const APPLICABLE_ROLES = ['user', 'affiliate'];

    /**
     * role ที่แอดมินอนุมัติเป็น seller ได้ทันที (role อื่นจะเสียพื้นที่ทำงานเดิม ต้องจัดการเองที่หน้าผู้ใช้)
     */
    public const CONVERTIBLE_ROLES = ['user', 'affiliate', 'seller'];

    /** สถานะที่ยื่นคำขอได้ */
    public const SUBMITTABLE_STATES = ['can_apply', 'rejected'];

    /** คีย์ตั้งค่า: เปิด = อนุมัติคำขอเปิดร้านอัตโนมัติทันทีที่ยื่น · ปิด (ค่าเริ่มต้น) = รอแอดมินกดอนุมัติ */
    public const SETTING_AUTO_APPROVE = 'seller.auto_approve_applications';

    /**
     * อนุมัติคำขอเปิดร้านอัตโนมัติอยู่หรือไม่ (ค่าเริ่มต้น: ปิด = รอแอดมิน)
     */
    public function autoApproveEnabled(): bool
    {
        return (bool) Setting::get(self::SETTING_AUTO_APPROVE, false);
    }

    /**
     * ตั้งโหมดอนุมัติคำขอเปิดร้าน (true = อัตโนมัติ, false = รอแอดมิน)
     */
    public function setAutoApprove(bool $enabled): void
    {
        Setting::set(self::SETTING_AUTO_APPROVE, $enabled ? '1' : '0', 'boolean', 'seller');
    }

    /**
     * ร้านล่าสุดของผู้ใช้ (ใช้แสดงสถานะคำขอ)
     */
    public function latestStore(User $user): ?VendorStore
    {
        return VendorStore::currentFor($user);
    }

    /**
     * สถานะของผู้ใช้ต่อการเปิดร้าน
     *
     * @return string can_apply | pending | rejected | approved | seller | role_not_eligible
     */
    public function stateFor(User $user, ?VendorStore $store): string
    {
        if ($user->role === 'seller' || $user->is_super_admin || in_array($user->role, ['admin', 'super_admin'], true)) {
            return 'seller';
        }

        if ($store && $store->status === 'pending') {
            return 'pending';
        }

        if ($store && in_array($store->status, ['active', 'suspended'], true)) {
            return 'approved';
        }

        if (! in_array($user->role, self::APPLICABLE_ROLES, true)) {
            return 'role_not_eligible';
        }

        if ($store && $store->status === 'closed') {
            return 'rejected';
        }

        return 'can_apply';
    }

    /**
     * ข้อความภาษาไทยเมื่อยื่นคำขอไม่ได้ในสถานะนั้น
     */
    public function stateMessage(string $state): string
    {
        return match ($state) {
            'pending' => 'คำขอของคุณกำลังรอทีมงานตรวจสอบ',
            'approved', 'seller' => 'คุณเป็นผู้ขายอยู่แล้ว',
            'role_not_eligible' => 'บัญชีประเภทนี้สมัครเปิดร้านเองไม่ได้ กรุณาติดต่อทีมงาน',
            default => 'ไม่สามารถยื่นคำขอได้ในขณะนี้',
        };
    }

    /**
     * กฎตรวจแบบฟอร์ม (เว็บและแอปใช้ชุดเดียวกัน)
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'store_name' => ['required', 'string', 'min:2', 'max:100'],
            'business_type' => ['required', 'in:individual,company'],
            'store_phone' => ['required', 'string', 'regex:/^0[0-9]{8,9}$/'],
            'store_description' => ['nullable', 'string', 'max:1000'],
            'store_address' => ['required', 'string', 'max:500'],
            'store_city' => ['required', 'string', 'max:100'],
            'store_state' => ['required', 'string', 'max:100'],
            'store_postal_code' => ['required', 'digits:5'],
            'company_name' => ['nullable', 'required_if:business_type,company', 'string', 'max:255'],
            'tax_id' => ['nullable', 'required_if:business_type,company', 'digits:13'],
            'accept_terms' => ['accepted'],
            // ฉบับที่ผู้สมัครเห็นตอนกดยอมรับ (แอปรุ่นเก่าไม่ส่ง = ยังไม่บันทึก ระบบให้กดยอมรับในหน้าสถานะคำขอ)
            'seller_terms_version' => ['nullable', 'string', 'in:'.SellerAgreement::VERSION],
        ];
    }

    /**
     * ข้อความ validation ภาษาไทย
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'store_name.required' => 'กรุณากรอกชื่อร้าน',
            'store_name.min' => 'ชื่อร้านสั้นเกินไป',
            'store_name.max' => 'ชื่อร้านต้องไม่เกิน 100 ตัวอักษร',
            'business_type.required' => 'กรุณาเลือกประเภทผู้ขาย',
            'business_type.in' => 'ประเภทผู้ขายไม่ถูกต้อง',
            'store_phone.required' => 'กรุณากรอกเบอร์โทรร้าน',
            'store_phone.regex' => 'เบอร์โทรต้องเป็นตัวเลข 9-10 หลัก ขึ้นต้นด้วย 0',
            'store_description.max' => 'รายละเอียดร้านต้องไม่เกิน 1,000 ตัวอักษร',
            'store_address.required' => 'กรุณากรอกที่อยู่ร้าน',
            'store_address.max' => 'ที่อยู่ร้านต้องไม่เกิน 500 ตัวอักษร',
            'store_city.required' => 'กรุณากรอกอำเภอ/เขต',
            'store_state.required' => 'กรุณากรอกจังหวัด',
            'store_postal_code.required' => 'กรุณากรอกรหัสไปรษณีย์',
            'store_postal_code.digits' => 'รหัสไปรษณีย์ต้องเป็นตัวเลข 5 หลัก',
            'company_name.required_if' => 'กรุณากรอกชื่อบริษัท',
            'tax_id.required_if' => 'กรุณากรอกเลขประจำตัวผู้เสียภาษี',
            'tax_id.digits' => 'เลขประจำตัวผู้เสียภาษีต้องเป็นตัวเลข 13 หลัก',
            'accept_terms.accepted' => 'กรุณาอ่านและยอมรับข้อตกลงผู้ขาย',
            'seller_terms_version.in' => 'ข้อตกลงผู้ขายมีฉบับใหม่ กรุณาเปิดอ่านและยอมรับอีกครั้ง',
        ];
    }

    /**
     * ยื่นคำขอเปิดร้าน (หรือยื่นใหม่หลังถูกปฏิเสธ) — ล็อกแถวร้านเดิมกันกดส่งซ้ำพร้อมกัน
     *
     * เปิดโหมดอนุมัติอัตโนมัติ หรือผู้ยื่นผ่าน KYC แล้ว → อนุมัติต่อทันทีหลังบันทึกคำขอ (autoApproveIfEligible)
     * ถ้าอนุมัติอัตโนมัติไม่ผ่าน (เช่น บทบาทเปลี่ยนเป็นผู้ขายไม่ได้ / บัญชีถูกระงับ) คำขอยังเป็น pending รอแอดมินตามเดิม
     *
     * @param  array<string, mixed>  $validated  ค่าที่ผ่าน rules() แล้ว
     * @return array{ok: bool, state?: string, store?: VendorStore, resubmitted?: bool, auto_approved?: bool, kyc_approved?: bool}
     *
     * @throws \Throwable เมื่อบันทึกไม่สำเร็จ (ผู้เรียก log + ตอบภาษาไทย)
     */
    public function submit(User $user, array $validated): array
    {
        $result = DB::transaction(function () use ($user, $validated) {
            // ล็อกแถวร้านเดิมของผู้ใช้ กันกดส่งซ้ำ 2 ครั้งพร้อมกันแล้วได้ร้านซ้อน
            $existing = VendorStore::currentQuery($user)->lockForUpdate()->first();
            $state = $this->stateFor($user, $existing);

            if (! in_array($state, self::SUBMITTABLE_STATES, true)) {
                return ['ok' => false, 'state' => $state];
            }

            $isCompany = $validated['business_type'] === 'company';
            $data = [
                'store_name' => trim((string) $validated['store_name']),
                'business_type' => $validated['business_type'],
                'store_phone' => $validated['store_phone'],
                'store_email' => $user->email,
                'store_description' => $validated['store_description'] ?? null,
                'store_address' => $validated['store_address'],
                'store_city' => $validated['store_city'],
                'store_state' => $validated['store_state'],
                'store_postal_code' => $validated['store_postal_code'],
                'company_name' => $isCompany ? ($validated['company_name'] ?? null) : null,
                'tax_id' => $isCompany ? ($validated['tax_id'] ?? null) : null,
                'status' => 'pending',
                'is_active' => false,
                'suspension_reason' => null,
            ];

            if ($existing) {
                $existing->update($data);
                $this->recordTerms($existing, $validated);

                return ['ok' => true, 'store' => $existing->fresh(), 'resubmitted' => true];
            }

            $store = VendorStore::create($data + [
                'user_id' => $user->id,
                'store_slug' => $this->uniqueSlug((string) $validated['store_name'], (int) $user->id),
            ]);

            $this->recordTerms($store, $validated);

            return ['ok' => true, 'store' => $store, 'resubmitted' => false];
        });

        if (! $result['ok']) {
            return $result;
        }

        // ทำนอกทรานแซกชันของการยื่น เพื่อให้คำขอถูกบันทึกก่อนเสมอ แม้อนุมัติล้มก็ไม่หาย
        $approval = $this->autoApproveIfEligible($result['store'], $user);
        $result['auto_approved'] = $approval !== null;
        if ($approval !== null) {
            $result['store'] = $approval['store'];
            $result['kyc_approved'] = $approval['kyc_approved'];
        }

        $this->notifyAdmins($user, $result['store'], $result['auto_approved']);

        return $result;
    }

    /**
     * จดว่ายอมรับข้อตกลงผู้ขายฉบับไหน — เฉพาะเมื่อแบบฟอร์มบอกฉบับมาด้วย (รู้แน่ว่าผู้สมัครเห็นข้อตกลงนี้)
     *
     * @param  array<string, mixed>  $validated
     */
    private function recordTerms(VendorStore $store, array $validated): void
    {
        if (($validated['seller_terms_version'] ?? null) === SellerAgreement::VERSION) {
            SellerAgreement::recordAcceptance($store);
        }
    }

    /**
     * อนุมัติคำขอที่รออยู่ทันที ถ้าเข้าเงื่อนไข: เปิดโหมดอนุมัติอัตโนมัติ หรือเจ้าของร้านผ่าน KYC แล้ว
     *
     * ไม่โยน exception — ไม่เข้าเงื่อนไข / อนุมัติไม่ผ่าน = คำขอยัง pending รอแอดมิน
     *
     * @return array{ok: bool, code: string, message: string, kyc_approved: bool, store: VendorStore}|null null = ไม่ได้อนุมัติ
     */
    public function autoApproveIfEligible(VendorStore $store, User $owner): ?array
    {
        try {
            if (! $store->isPendingApproval()
                || ! ($this->autoApproveEnabled() || app(SellerPanelGate::class)->kycApproved($owner))) {
                return null;
            }

            $approval = $this->approve($store, null);
            if ($approval['ok']) {
                return $approval;
            }

            Log::info('Seller application auto-approve skipped', ['store_id' => $store->id, 'code' => $approval['code']]);
        } catch (\Throwable $e) {
            Log::error('Seller application auto-approve failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * KYC เพิ่งผ่าน → ถ้ามีคำขอเปิดร้านค้างอยู่ให้อนุมัติทันที (เรียกจาก SellerStoreKycObserver หลัง commit)
     *
     * ไม่โยน exception — การอนุมัติร้านล้มต้องไม่กระทบผล KYC
     */
    public function approvePendingStoreAfterKyc(int $userId): void
    {
        try {
            $owner = User::find($userId);
            $store = $owner ? $this->latestStore($owner) : null;
            if (! $store) {
                return;
            }

            $approval = $this->autoApproveIfEligible($store, $owner);
            if ($approval !== null) {
                $this->notifyAdmins($owner, $approval['store'], true);
            }
        } catch (\Throwable $e) {
            Log::error('Seller application approval after KYC failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    // =====================================================
    // ฝั่งแอดมิน — ใช้ร่วมกันระหว่างหลังบ้านเว็บ (Admin\SellerApplicationController) และแอปแอดมิน
    // =====================================================

    /**
     * อนุมัติคำขอเปิดร้าน → ร้าน active + ผู้ใช้เป็น role seller + ใช้แพ็กเกจฟรี (ถ้ามี)
     *
     * ล็อกแถวร้าน + เจ้าของร้าน · คำขอที่ไม่ได้ pending แล้ว = ไม่ทำอะไร (กดซ้ำปลอดภัย)
     *
     * @return array{ok: bool, code: string, message: string, store?: VendorStore}
     *
     * @throws \Throwable เมื่อบันทึกไม่สำเร็จ (ผู้เรียก log + ตอบภาษาไทย)
     */
    public function approve(VendorStore $store, ?User $admin = null): array
    {
        $result = DB::transaction(function () use ($store) {
            /** @var VendorStore|null $locked */
            $locked = VendorStore::whereKey($store->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'pending') {
                return ['ok' => false, 'code' => 'ALREADY_PROCESSED', 'message' => 'คำขอนี้ถูกดำเนินการไปแล้ว'];
            }

            /** @var User|null $owner */
            $owner = User::whereKey($locked->user_id)->lockForUpdate()->first();
            if (! $owner) {
                return ['ok' => false, 'code' => 'OWNER_NOT_FOUND', 'message' => 'ไม่พบบัญชีเจ้าของร้าน (อาจถูกลบไปแล้ว)'];
            }
            if ($owner->isSuspended()) {
                return ['ok' => false, 'code' => 'OWNER_SUSPENDED', 'message' => 'บัญชีเจ้าของร้านถูกระงับอยู่ กรุณายกเลิกการระงับก่อน'];
            }

            $isAdmin = $owner->is_super_admin || in_array($owner->role, ['admin', 'super_admin'], true);
            if (! $isAdmin && ! in_array($owner->role, self::CONVERTIBLE_ROLES, true)) {
                return ['ok' => false, 'code' => 'ROLE_NOT_CONVERTIBLE', 'message' => 'ผู้ใช้มีบทบาท "'.$owner->role.'" อยู่ การเปลี่ยนเป็นผู้ขายต้องทำที่หน้าจัดการผู้ใช้'];
            }

            // 🎓 (2026-12-25) ร้านใหม่ต้องสอบผ่านคอร์สผู้ขายก่อน — ครอบทั้งอนุมัติอัตโนมัติและแอดมินกด
            if (! $isAdmin && app(TrainingGate::class)->blocks($locked, ClassroomCourse::ROLE_SELLER)) {
                return ['ok' => false, 'code' => TrainingGate::CODE, 'message' => 'เจ้าของร้านยังสอบไม่ผ่านคอร์สผู้ขายในห้องเรียน อนุมัติได้หลังสอบผ่าน'];
            }

            $freePackage = VendorPackage::where('package_slug', 'free')->where('is_active', true)->first();

            // 🔒 แอดมินอาจตั้งแพ็กเกจ/ค่าคอมไว้แล้วก่อนอนุมัติ → ห้ามทับ · ใช้ค่าของแพ็กเกจฟรีเฉพาะร้านที่ยังไม่มีแพ็กเกจ
            //    และตั้ง subscription_status = active เฉพาะเมื่อร้านมีแพ็กเกจจริง (ไม่มีแพ็กเกจฟรีในระบบ → คงสถานะเดิม)
            $effectivePackageId = $locked->package_id ?? $freePackage?->id;
            $updates = [
                'status' => 'active',
                'is_active' => true,
                'suspension_reason' => null,
                'package_id' => $effectivePackageId,
            ];
            // ค่าคอมที่ยังเป็นค่าเริ่มต้นของตาราง (10.00) = แอดมินยังไม่ได้แก้ → ใช้ของแพ็กเกจฟรี · ค่าอื่น = แอดมินตั้งเอง คงไว้
            if ($locked->package_id === null && $freePackage && abs((float) $locked->commission_rate - 10.0) < 0.001) {
                $updates['commission_rate'] = $freePackage->commission_rate;
            }
            // 🔒 ร้านจาก onboarding ที่กำลังทดลองใช้แพ็กเกจเสียเงิน → คงสถานะทดลอง/วันหมดอายุไว้
            //    (เดิมตั้ง active ทับ = ได้แพ็กเกจเสียเงินถาวรโดยไม่จ่าย)
            $onTrial = $locked->subscription_status === 'trial' && $locked->trial_ends_at !== null;
            if ($effectivePackageId !== null && ! $onTrial) {
                $updates['subscription_status'] = 'active';
                $updates['subscription_started_at'] = $locked->subscription_started_at ?? now();
            }
            $locked->update($updates);

            // role อยู่ใน $guarded → ตั้งผ่าน forceFill (แอดมินคงบทบาทเดิม)
            if (! $isAdmin && $owner->role !== 'seller') {
                $sellerRoleId = Role::where('name', 'seller')->value('id');
                $owner->forceFill([
                    'role' => 'seller',
                    'role_id' => $sellerRoleId,
                ])->save();
            }

            return ['ok' => true, 'store' => $locked->fresh(), 'owner' => $owner];
        });

        if (! $result['ok']) {
            return $result;
        }

        // 🎁 ร้านใหม่ฟรีค่า GP เดือนแรก: เจ้าของยืนยันตัวตนไว้แล้ว = เริ่มนับวันนี้ · ยังไม่ยืนยัน = เริ่มเมื่อยืนยันผ่าน (User hook)
        //    ให้สิทธิ์ไม่สำเร็จไม่กระทบการอนุมัติ (NewShopGpFree บันทึก log เอง)
        $result['store']->refresh();
        $gpFree = app(\App\Services\Pricing\NewShopGpFree::class);
        $gpFree->grantStore($result['store']);
        $freeUntil = $gpFree->activeUntil($result['store']);

        // 🪪 อนุมัติร้านได้โดยยังไม่ผ่าน KYC (ผู้ขายยืนยันตัวตนทีหลังได้) แต่หลังร้านเว็บ (kyc.verified) และแอป (SellerPanelGate)
        //    บล็อกจนกว่า KYC จะผ่าน → ข้อความถึงผู้ขาย/แอดมินต้องบอกให้ตรงกับสถานะจริง
        $kycApproved = app(SellerPanelGate::class)->kycApproved($result['owner']);

        $this->notifyOwner(
            $result['owner'],
            'อนุมัติเปิดร้าน e-commerce แล้ว 🎉',
            'ร้าน "'.$result['store']->store_name.'" ได้รับการอนุมัติ '
                .($kycApproved ? 'เข้าหลังร้านเพื่อเริ่มลงสินค้าได้เลย' : 'เข้าหลังร้านเพื่อยืนยันตัวตนและเริ่มลงสินค้าได้เลย')
                .($freeUntil !== null ? ' ร้านนี้ฟรีค่า GP ถึงวันที่ '.$freeUntil->format('d/m/Y') : ''),
            ['store_id' => $result['store']->id, 'status' => 'approved'],
            $this->safeRoute('seller.onboarding.index'),
            'ไปหลังร้าน'
        );

        Log::info('Seller application approved', ['store_id' => $result['store']->id, 'admin_id' => $admin?->id]);

        $message = 'อนุมัติร้าน "'.$result['store']->store_name.'" เรียบร้อย';
        if (! $kycApproved) {
            $message .= ' — ⚠️ เจ้าของร้านยังไม่ผ่านการยืนยันตัวตน (KYC) จะเข้าหลังร้าน/ลงสินค้าไม่ได้จนกว่า KYC จะผ่าน';
        }

        return [
            'ok' => true,
            'code' => 'APPROVED',
            'message' => $message,
            'kyc_approved' => $kycApproved,
            'store' => $result['store'],
        ];
    }

    /**
     * ปฏิเสธคำขอเปิดร้าน → ร้าน status=closed + เก็บเหตุผลใน suspension_reason (ผู้สมัครแก้แล้วยื่นใหม่ได้)
     *
     * อัปเดตแบบมีเงื่อนไข status=pending → กดซ้ำ/พร้อมกันปลอดภัย
     *
     * @return array{ok: bool, code: string, message: string}
     */
    public function reject(VendorStore $store, string $reason, ?User $admin = null): array
    {
        $reason = trim($reason);

        $updated = VendorStore::whereKey($store->id)
            ->where('status', 'pending')
            ->update([
                'status' => 'closed',
                'is_active' => false,
                'suspension_reason' => $reason,
                'updated_at' => now(),
            ]);

        if (! $updated) {
            return ['ok' => false, 'code' => 'ALREADY_PROCESSED', 'message' => 'คำขอนี้ถูกดำเนินการไปแล้ว'];
        }

        $owner = User::find($store->user_id);
        if ($owner) {
            $this->notifyOwner(
                $owner,
                'คำขอเปิดร้านยังไม่ผ่านการอนุมัติ',
                'เหตุผล: '.$reason.' — แก้ไขข้อมูลแล้วยื่นใหม่ได้',
                ['store_id' => $store->id, 'status' => 'rejected'],
                $this->safeRoute('user.seller-apply.index'),
                'แก้ไขและยื่นใหม่'
            );
        }

        Log::info('Seller application rejected', ['store_id' => $store->id, 'admin_id' => $admin?->id]);

        return ['ok' => true, 'code' => 'REJECTED', 'message' => 'ปฏิเสธคำขอของร้าน "'.$store->store_name.'" แล้ว'];
    }

    /**
     * คำขอที่รออยู่ผ่านขั้นไหนแล้ว ติดขั้นไหน — แหล่งเดียวของหลังบ้านเว็บ แอปแอดมิน และหน้าผู้สมัคร
     *
     * state: done = ผ่านแล้ว · todo = เจ้าของร้านต้องทำ · wait = รอทีมงาน/รอขั้นก่อนหน้า
     * can_approve = แอดมินกดอนุมัติได้ตอนนี้ (เงื่อนไขเดียวกับ approve()) — ยังไม่ผ่าน KYC ก็กดได้ แต่จะลงสินค้าไม่ได้
     *
     * @return array{steps: array<int, array{key: string, label: string, detail: string, state: string}>, reasons: array<int, string>, can_approve: bool, next: string}|null null = ไม่ใช่คำขอที่รออนุมัติ
     */
    public function pendingProgress(VendorStore $store): ?array
    {
        if ($store->status !== 'pending') {
            return null;
        }

        $steps = [['key' => 'applied', 'label' => 'ส่งคำขอเปิดร้าน', 'detail' => 'ส่งเมื่อ '.($store->updated_at?->format('d/m/Y H:i') ?? '-'), 'state' => 'done']];
        $reasons = [];
        $add = function (string $key, string $label, string $detail, string $state, ?string $reason = null) use (&$steps, &$reasons): void {
            $steps[] = compact('key', 'label', 'detail', 'state');
            if ($reason !== null) {
                $reasons[] = $reason;
            }
        };

        $owner = $store->user;
        if (! $owner || $owner->trashed()) {
            $add('account', 'บัญชีเจ้าของร้าน', 'ไม่พบบัญชี หรือบัญชีถูกลบแล้ว', 'todo', 'ไม่พบบัญชีเจ้าของร้าน');

            return ['steps' => $steps, 'reasons' => $reasons, 'can_approve' => false, 'next' => 'อนุมัติไม่ได้จนกว่าจะมีบัญชีเจ้าของร้าน'];
        }

        $canApprove = true;
        $isAdmin = $owner->is_super_admin || in_array($owner->role, ['admin', 'super_admin'], true);
        if ($owner->isSuspended()) {
            $canApprove = false;
            $add('account', 'บัญชีเจ้าของร้าน', 'บัญชีถูกระงับ ต้องยกเลิกการระงับก่อน', 'wait', 'บัญชีเจ้าของร้านถูกระงับ');
        } elseif (! $isAdmin && ! in_array($owner->role, self::CONVERTIBLE_ROLES, true)) {
            $canApprove = false;
            $add('account', 'บัญชีเจ้าของร้าน', 'บัญชีมีบทบาทอื่นอยู่ ทีมงานต้องเปลี่ยนบทบาทให้ก่อน', 'wait', 'บัญชีมีบทบาทอื่นอยู่');
        }

        // 🪪 ยืนยันตัวตน
        $kycApproved = app(SellerPanelGate::class)->kycApproved($owner);
        if ($kycApproved) {
            $add('kyc', 'ยืนยันตัวตน (KYC)', 'ผ่านแล้ว', 'done');
        } elseif ($owner->isKycPending()) {
            $add('kyc', 'ยืนยันตัวตน (KYC)', 'ส่งเอกสารแล้ว รอตรวจ', 'wait', 'KYC รอตรวจ');
        } elseif ($owner->kyc_status === 'rejected') {
            $add('kyc', 'ยืนยันตัวตน (KYC)', 'เอกสารไม่ผ่าน ต้องส่งใหม่', 'todo', 'KYC ไม่ผ่าน ต้องส่งใหม่');
        } else {
            $add('kyc', 'ยืนยันตัวตน (KYC)', 'ยังไม่ได้ยืนยันตัวตน', 'todo', 'ยังไม่ได้ยืนยันตัวตน (KYC)');
        }

        // 🎓 เรียนและสอบ
        $training = app(TrainingGate::class);
        $mustStudy = ! $isAdmin && $training->blocks($store, ClassroomCourse::ROLE_SELLER);
        $course = $mustStudy ? $training->requirementFor($owner, ClassroomCourse::ROLE_SELLER) : null;
        if ($course !== null) {
            $canApprove = false;
            $lessons = $course['completed_lessons'].' จาก '.$course['lesson_count'].' บท';
            $studied = (bool) $course['quiz_unlocked'];
            $add('lessons', 'เรียนคอร์สผู้ขายให้ครบ', $studied ? 'เรียนครบแล้ว' : 'เรียนแล้ว '.$lessons, $studied ? 'done' : 'todo', $studied ? null : 'ยังเรียนไม่ครบ ('.$lessons.')');

            $last = $course['last_attempt'];
            $score = $last !== null ? 'ครั้งล่าสุดได้ '.$last['score'].' จาก '.$last['total'].' ข้อ' : null;
            $add('exam', 'สอบให้ผ่าน '.$course['pass_score'].' จาก '.$course['question_count'].' ข้อ', $score ?? 'ยังไม่เคยสอบ', $studied ? 'todo' : 'wait',
                $score !== null ? 'สอบยังไม่ผ่าน ('.$score.')' : 'ยังไม่ได้สอบ');
        } else {
            $add('exam', 'เรียนและสอบคอร์สผู้ขาย', $training->certified($owner, ClassroomCourse::ROLE_SELLER) ? 'สอบผ่านแล้ว' : 'ร้านนี้ไม่ต้องสอบ', 'done');
        }

        $auto = $this->autoApproveEnabled() || $kycApproved;
        $next = match (true) {
            $course !== null && $auto => 'สอบผ่านแล้วระบบอนุมัติให้ทันที'.($kycApproved ? '' : ' แต่ต้องผ่าน KYC ก่อนลงสินค้า'),
            $course !== null => 'สอบผ่านและ KYC ผ่านแล้วระบบอนุมัติให้ทันที หรือทีมงานกดอนุมัติหลังสอบผ่าน',
            ! $canApprove => 'ทีมงานต้องแก้เรื่องบัญชีก่อนจึงจะอนุมัติได้',
            ! $kycApproved => 'KYC ผ่านแล้วระบบอนุมัติให้ทันที หรือทีมงานกดอนุมัติได้เลย',
            default => 'ครบทุกขั้นแล้ว รอทีมงานกดอนุมัติ',
        };
        $steps[] = ['key' => 'approval', 'label' => 'ร้านได้รับอนุมัติ', 'detail' => $next, 'state' => 'wait'];

        return ['steps' => $steps, 'reasons' => $reasons ?: ['รอทีมงานกดอนุมัติ'], 'can_approve' => $canApprove, 'next' => $next];
    }

    /**
     * แจ้งผลให้ผู้สมัคร (in-app + push ผ่าน NotificationService) — ล้มไม่เป็นไร
     *
     * @param  array<string, mixed>  $data
     */
    private function notifyOwner(User $owner, string $title, string $message, array $data, ?string $actionUrl, string $actionText): void
    {
        try {
            app(NotificationService::class)->create(
                $owner,
                'seller_application',
                $title,
                $message,
                $data,
                $actionUrl,
                $actionText,
                'high',
                true
            );
        } catch (\Throwable $e) {
            Log::warning('Seller application: notify owner failed', ['user_id' => $owner->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ลิงก์ตามชื่อ route (ไม่พังถ้า route ยังไม่ถูกโหลด เช่นในคิว)
     */
    private function safeRoute(string $name): ?string
    {
        try {
            return route($name);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * slug ร้านที่ไม่ซ้ำ (ชื่อไทยล้วนแปลงเป็น slug ไม่ได้ → ใช้ shop-{user})
     */
    private function uniqueSlug(string $name, int $userId): string
    {
        $base = Str::slug($name) ?: 'shop';
        $base = Str::limit($base, 60, '');

        do {
            $slug = $base.'-'.$userId.'-'.Str::lower(Str::random(4));
        } while (VendorStore::withTrashed()->where('store_slug', $slug)->exists());

        return $slug;
    }

    /**
     * แจ้งแอดมินว่ามีคำขอใหม่ (in-app + push ผ่าน NotificationService) — ล้มไม่เป็นไร
     *
     * @param  bool  $autoApproved  true = ระบบอนุมัติให้แล้ว (แจ้งให้ทราบเฉยๆ ไม่ต้องกดอนุมัติ)
     */
    public function notifyAdmins(User $applicant, VendorStore $store, bool $autoApproved = false): void
    {
        try {
            $admins = User::query()
                ->where(function ($q) {
                    $q->where('is_super_admin', true)->orWhereIn('role', ['admin', 'super_admin']);
                })
                ->whereNull('blocked_at')
                ->limit(20)
                ->get();

            $service = app(NotificationService::class);
            foreach ($admins as $admin) {
                $service->create(
                    $admin,
                    'seller_application',
                    $autoApproved ? 'เปิดร้านค้าใหม่ (อนุมัติอัตโนมัติ)' : 'มีคำขอเปิดร้านค้าใหม่',
                    $autoApproved
                        ? 'ร้าน "'.$store->store_name.'" โดย '.$applicant->name.' เปิดร้านแล้วโดยระบบอนุมัติอัตโนมัติ'
                        : 'ร้าน "'.$store->store_name.'" โดย '.$applicant->name.' รอการอนุมัติ',
                    ['store_id' => $store->id, 'user_id' => $applicant->id, 'auto_approved' => $autoApproved],
                    route('admin.seller-applications.index'),
                    $autoApproved ? 'ดูร้านค้า' : 'ตรวจสอบคำขอ',
                    $autoApproved ? 'normal' : 'high',
                    ! $autoApproved
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Seller application: notify admins failed', ['error' => $e->getMessage()]);
        }
    }
}
