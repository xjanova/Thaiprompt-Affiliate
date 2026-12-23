<?php

namespace App\Services;

use App\Models\MlmMember;
use App\Models\User;
use App\Support\FortuneBackOfficeAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * รหัสแนะนำ + ลิงก์สมัครที่แอปเอาไปแชร์/ทำ QR (2026-11-11)
 *
 * รหัสแนะนำจริงของระบบคือ mlm_members.member_code — หน้าสมัครเว็บ/LINE อ่าน ?ref= เป็น member_code
 * เดิม API แอปส่ง users.referral_code (ว่างเกือบทุกบัญชี) → หน้า "ชวนเพื่อน" โหลดไม่ขึ้น / QR ใช้ไม่ได้
 * ทุกจุดในแอปต้องใช้คลาสนี้ชุดเดียว
 */
class ReferralShareService
{
    /**
     * คำนำหน้ารหัสเก่า ("MLM" + hex 8 ตัว) — ตั้งแต่ 2026-12-19 รหัสใหม่ขึ้นต้น "TP" (MlmMember::NEW_MEMBER_CODE_PREFIX)
     * แสดงเต็มได้เลย ไม่ต้องตัด · ค่าคงที่นี้ใช้กับรหัสเก่าเท่านั้น (ตัดตอนแสดง/เติมกลับตอนรับรหัส)
     * แอปบน Google Play ห้ามขึ้นคำนี้ (2026-12-18) ⇒ รหัสที่ส่งให้แอปตัดคำนำหน้าออก (displayCode)
     * และทุกช่องทางที่รับรหัสแนะนำ รับรหัสแบบตัดแล้วได้ด้วย (memberFromCode / LineRegistrationSession / fullMemberCode)
     */
    public const MEMBER_CODE_PREFIX = 'MLM';

    public function __construct(private readonly FortuneAffiliateService $affiliate) {}

    /**
     * รหัสแบบที่แอปแสดง/แชร์ — MLM3FA9C21B → 3FA9C21B · รหัสแบบอื่น (TP…, ADMIN-0001, รหัสเก่า) ส่งตามเดิม
     */
    public static function displayCode(?string $code): ?string
    {
        if ($code === null || ! str_starts_with($code, self::MEMBER_CODE_PREFIX) || strlen($code) <= strlen(self::MEMBER_CODE_PREFIX)) {
            return $code;
        }

        return substr($code, strlen(self::MEMBER_CODE_PREFIX));
    }

    /**
     * รหัสที่ผู้ใช้กรอก/ส่งมา → member_code จริง สำหรับจุดที่ค้น member_code แบบตรงตัว
     * (ย้ายทีม, ป้ายผู้แนะนำหน้า /register, ผังในแอป, ต่อสายจันทรา)
     *
     * ตรงตัวก่อนเสมอ (รหัสเดิมทุกตัวได้ผลเหมือนเดิม) → ไม่ตรง แต่เติม "MLM" แล้วตรง = รหัสแบบสั้นที่แอปแสดง ⇒ เติมกลับ
     * ไม่ตรงทั้งคู่ = คืนรหัสที่ส่งมา (ตัดช่องว่างหัวท้าย) ผู้เรียกตอบ "ไม่พบรหัส" ตามเดิม
     */
    public static function fullMemberCode(?string $code): string
    {
        $code = trim((string) $code);
        if ($code === '' || MlmMember::where('member_code', $code)->exists()) {
            return $code;
        }

        $full = self::MEMBER_CODE_PREFIX.strtoupper($code);

        return MlmMember::where('member_code', $full)->exists() ? $full : $code;
    }

    /**
     * รหัสที่แชร์ได้ของ user (ไม่สร้างสมาชิกใหม่) — สำหรับ payload โปรไฟล์/ล็อกอินของแอป (แบบตัดคำนำหน้า)
     */
    public function codeFor(User $user): ?string
    {
        $code = MlmMember::where('user_id', $user->id)->value('member_code');

        return self::displayCode($code ?: ($user->referral_code ?: null));
    }

    /**
     * ลิงก์สมัครที่ผูกผู้แนะนำ — ชุดเดียวกับเว็บ (MlmDashboardController::referralUrlFor)
     */
    public function linkFor(?string $code): ?string
    {
        if (! $code) {
            return null;
        }

        foreach (['line.registration.register', 'register'] as $name) {
            if (Route::has($name)) {
                return route($name, ['ref' => $code]);
            }
        }

        return url('/register?ref='.urlencode($code));
    }

    /**
     * QR ของลิงก์ชวนแบบ SVG วาดในเซิร์ฟเวอร์ (BaconQrCode) — ไม่ส่งลิงก์ของสมาชิกไปให้เว็บภายนอกวาด
     * ใช้ในหน้ารายละเอียดสมาชิกของแอดมิน (2026-12-18) · สร้างไม่ได้คืน null ให้หน้าแสดงแค่ลิงก์
     */
    public static function qrSvg(string $text, int $size = 240): ?string
    {
        try {
            $renderer = new \BaconQrCode\Renderer\ImageRenderer(
                new \BaconQrCode\Renderer\RendererStyle\RendererStyle($size, 1),
                new \BaconQrCode\Renderer\Image\SvgImageBackEnd
            );
            $svg = (new \BaconQrCode\Writer($renderer))->writeString($text);

            // ตัดบรรทัดหัว XML declaration ออกเพื่อฝังในหน้า HTML ได้ตรง ๆ
            return trim(preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg));
        } catch (\Throwable $e) {
            Log::warning('ReferralShareService::qrSvg failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * รหัสสำหรับหน้า "ชวนเพื่อน" — ถ้ายังไม่เป็นสมาชิกสายงาน (เช่น สมัครด้วยอีเมลในแอป) ต่อสายให้ตอนนี้
     * ใต้ผู้แนะนำเดิม (users.sponsor_id) หรือผู้แนะนำเริ่มต้น · บัญชีทีมงานไม่ต่อสายให้อัตโนมัติ
     */
    public function ensureCodeFor(User $user): ?string
    {
        $code = MlmMember::where('user_id', $user->id)->value('member_code');
        if ($code) {
            return self::displayCode($code);
        }

        if (! FortuneBackOfficeAccount::is($user)) {
            $member = $this->enroll($user);
            if ($member?->member_code) {
                return self::displayCode($member->member_code);
            }
        }

        return self::displayCode($user->referral_code ?: null);
    }

    /**
     * หาสมาชิกผู้แนะนำจากรหัสที่ผู้ใช้กรอก — รับทั้ง member_code (ของจริง) และ users.referral_code (รหัสเก่า)
     */
    public function sponsorFromCode(?string $code): ?MlmMember
    {
        $member = $this->memberFromCode($code);

        // 2026-12-16: รหัสของสมาชิกที่ถูกระงับใช้สมัครไม่ได้ทุกช่องทาง (เจ้าของสั่ง)
        return $member && $member->canSponsorNewMembers() ? $member : null;
    }

    /**
     * รหัสนี้เป็นของสมาชิกที่ถูกระงับ หรือบัญชีที่ถูกบล็อก/ลบไปแล้ว — ใช้แยกข้อความ "ใช้ไม่ได้แล้ว" ออกจาก "ไม่พบรหัส" ในฟอร์มที่กรอกเอง
     */
    public function isBlockedCode(?string $code): bool
    {
        $member = $this->memberFromCode($code);
        if ($member !== null) {
            return ! $member->canSponsorNewMembers();
        }

        // รหัสเก่าของบัญชีที่ยังไม่เป็นสมาชิกสายงาน — ถูกบล็อกแล้วก็ใช้ชวนไม่ได้เหมือนกัน (2026-12-23)
        $code = trim((string) $code);

        return $code !== '' && User::where('referral_code', $code)->whereNotNull('blocked_at')->exists();
    }

    /**
     * ผลตรวจรหัสที่ผู้ใช้พิมพ์เอง (ฟอร์มแอปอีเมล + ช่องรหัสใต้ปุ่ม LINE / Facebook / Google ในแอป)
     * กติกาเดียวกับฟอร์มสมัครด้วยอีเมลในแอป — 'ok' | 'blocked' (สมาชิกถูกระงับ) | 'not_found'
     * (2026-12-16) แยกเป็นเมธอดเดียวให้ฟอร์มสมัครกับ /api/v1/referral-codes/check ตอบตรงกันเสมอ
     */
    public function typedCodeStatus(?string $code): string
    {
        if ($this->isBlockedCode($code)) {
            return 'blocked';
        }

        return $this->sponsorUserIdFromCode($code) !== null ? 'ok' : 'not_found';
    }

    /**
     * user id ของผู้ชวนจากรหัส (บันทึกที่ users.sponsor_id) — รวมรหัสเก่าของบัญชีที่ยังไม่เป็นสมาชิกสายงาน
     * รหัสของสมาชิกที่ถูกระงับคืน null
     */
    public function sponsorUserIdFromCode(?string $code): ?int
    {
        $sponsor = $this->sponsorFromCode($code);
        if ($sponsor) {
            return (int) $sponsor->user_id;
        }

        if ($this->isBlockedCode($code)) {
            return null;
        }

        $code = trim((string) $code);
        $userId = $code === '' ? null : User::where('referral_code', $code)->value('id');

        return $userId ? (int) $userId : null;
    }

    /**
     * สมาชิกเจ้าของรหัส (member_code / users.referral_code รหัสเก่า / รหัสแบบตัด "MLM" ที่แอปแสดง) ไม่สนสถานะ
     *
     * ลำดับ: ตรงตัวก่อนเสมอ (รหัสเดิมทุกตัวได้ผลเหมือนเดิม) → ค่อยลองเติมคำนำหน้า
     *
     * (2026-12-23) รหัสของบัญชีเงาจันทราที่รวมเข้าบัญชีจริงแล้ว → คืนสมาชิกของบัญชีจริง (คนเดียวกัน)
     * กติกาเดียวกับ JuntraAffiliateService::pickSponsor — ไม่งั้นคนที่สมัครจากลิงก์เก่าไปอยู่ใต้ตำแหน่งที่ปิดแล้ว
     */
    private function memberFromCode(?string $code): ?MlmMember
    {
        $member = $this->rawMemberFromCode($code);
        if (! $member || $member->status === 'active') {
            return $member;
        }

        $mergedInto = Juntra\JuntraAffiliateService::mergedIntoUserId((int) $member->user_id);

        return $mergedInto !== null
            ? (MlmMember::where('user_id', $mergedInto)->first() ?? $member)
            : $member;
    }

    private function rawMemberFromCode(?string $code): ?MlmMember
    {
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }

        $member = MlmMember::where('member_code', $code)->first();
        if ($member) {
            return $member;
        }

        $userId = User::where('referral_code', $code)->value('id');
        $member = $userId ? MlmMember::where('user_id', $userId)->first() : null;
        if ($member) {
            return $member;
        }

        return MlmMember::where('member_code', self::MEMBER_CODE_PREFIX.strtoupper($code))->first();
    }

    /**
     * ต่อสาย user ใต้ผู้แนะนำ (idempotent — มีอยู่แล้วคืนตัวเดิม ไม่ re-parent)
     * ล็อกต่อ user กันกดซ้ำ/เปิดสองเครื่องพร้อมกันแล้วได้สมาชิกสองแถว
     */
    public function enroll(User $user, ?MlmMember $sponsor = null): ?MlmMember
    {
        try {
            return Cache::lock('mlm-enroll:'.$user->id, 15)->block(10, function () use ($user, $sponsor) {
                $existing = MlmMember::where('user_id', $user->id)->first();
                if ($existing) {
                    return $existing;
                }

                $sponsor ??= $this->defaultSponsorFor($user);
                if (! $sponsor || (int) $sponsor->user_id === (int) $user->id) {
                    return null;
                }

                return $this->affiliate->enrollUserUnderSponsor($user, $sponsor);
            });
        } catch (\Throwable $e) {
            Log::warning('ReferralShare: ต่อสายสมาชิกไม่สำเร็จ', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * ผู้แนะนำตั้งต้นของทุกช่องทางสมัคร (เว็บ/LINE/แอป/Google/Facebook)
     * คนที่ชวนมา (users.sponsor_id) → ค่าตั้งค่า default_sponsor_member_code → สมาชิกของ Super Admin
     */
    public function defaultSponsor(?User $user = null): ?MlmMember
    {
        return $this->defaultSponsorFor($user);
    }

    private function defaultSponsorFor(?User $user): ?MlmMember
    {
        if ($user?->sponsor_id) {
            $member = MlmMember::where('user_id', $user->sponsor_id)->first();
            if ($member && $member->canSponsorNewMembers()) {
                return $member;
            }
        }

        // ค่าตั้งค่า default_sponsor_member_code → Super Admin (ตัวเดียวกับ LINE OA / Facebook)
        return $this->affiliate->signupDefaultSponsor();
    }
}
