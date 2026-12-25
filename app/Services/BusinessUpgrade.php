<?php

namespace App\Services;

use App\Models\MlmMember;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * อัปเกรดเป็นนักธุรกิจด้วยตัวเอง — กติกาเดียวของปุ่มบนแดชบอร์ด หน้าผังผู้บริหาร และน้อง Eve
 *
 * ต่อสายจริงที่ ManagementTreeService::upgradeToBusiness (ทำซ้ำได้ ไม่ต่อสายสองรอบ)
 */
class BusinessUpgrade
{
    public function __construct(
        private readonly ManagementTreeService $tree,
        private readonly ReferralShareService $referrals,
    ) {}

    /**
     * ควรชวนอัปเกรดไหม (null = บัญชีเก่าที่ยังไม่มีแถวสมาชิก ระบบสร้างให้ตอนอัปเกรด)
     */
    public function available(?MlmMember $member): bool
    {
        return $member === null || $member->canUpgradeToBusiness();
    }

    /**
     * อัปเกรดบัญชีของผู้ใช้คนนี้
     *
     * @param  string|null  $code  รหัสนักธุรกิจที่แนะนำ (ไม่ใส่ = ระบบหาจากสายผู้แนะนำให้)
     * @return array{status: 'upgraded'|'already_business', message: string, member: MlmMember}
     *
     * @throws ValidationException ข้อความภาษาไทย ฟิลด์ referral_code
     */
    public function run(User $user, ?string $code = null): array
    {
        $member = MlmMember::where('user_id', $user->id)->first() ?? $this->referrals->enroll($user);

        if ($member && ! $member->isBusiness() && ! $member->canUpgradeToBusiness()) {
            throw ValidationException::withMessages([
                'referral_code' => 'สายงานของบัญชีนี้ถูกระงับอยู่ จึงยังอัปเกรดไม่ได้ กรุณาติดต่อทีมงาน',
            ]);
        }

        return $this->tree->upgradeToBusiness($user, $code);
    }
}
