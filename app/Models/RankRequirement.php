<?php

namespace App\Models;

use App\Services\RankTeamVolumeService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RankRequirement extends Model
{
    use HasFactory;

    protected $fillable = [
        'rank_id',
        'requirement_type',
        'name',
        'name_th',
        'description',
        'description_th',
        'target_value',
        'operator',
        'unit',
        'is_required',
        'weight',
        'is_active',
    ];

    protected $casts = [
        'target_value' => 'decimal:2',
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'weight' => 'integer',
    ];

    /**
     * Get the rank that owns this requirement
     */
    public function rank(): BelongsTo
    {
        return $this->belongsTo(Rank::class);
    }

    /**
     * Get display name based on current locale
     */
    public function getDisplayNameAttribute(): string
    {
        return app()->getLocale() === 'th' && $this->name_th ? $this->thai_label : $this->labelMatchingCalculation((string) $this->name);
    }

    /**
     * ชื่อเงื่อนไขที่แสดงให้สมาชิก/แอดมินอ่าน (ไทยก่อน ไม่มีค่อยใช้ชื่ออังกฤษ)
     */
    public function getThaiLabelAttribute(): string
    {
        return $this->labelMatchingCalculation((string) ($this->name_th ?: $this->name));
    }

    /**
     * (2026-12-23) เงื่อนไขชนิด sales คิดจากคอมมิชชันที่อนุมัติ/จ่ายแล้ว ไม่ใช่ยอดขาย แต่ชื่อที่บันทึกไว้ในฐานข้อมูลเขียนว่า "ยอดขาย"
     * → เปลี่ยนคำตอนแสดงผลให้ตรงกับวิธีคิด (ไม่แก้ข้อมูลเดิม) · นิยาม "ยอดขายส่วนตัว" รอเจ้าของตัดสิน ค่อยเปลี่ยนวิธีคิดแล้วเลิกแปลงคำ
     */
    private function labelMatchingCalculation(string $label): string
    {
        return $this->requirement_type === 'sales'
            ? str_replace(['ยอดขายส่วนตัว', 'ยอดขาย', 'Sales'], ['คอมมิชชันสะสม', 'คอมมิชชันสะสม', 'Earned Commission'], $label)
            : $label;
    }

    /**
     * Get display description based on current locale
     */
    public function getDisplayDescriptionAttribute(): ?string
    {
        $locale = app()->getLocale();

        return $locale === 'th' && $this->description_th ? $this->description_th : $this->description;
    }

    /**
     * Get user's current value for this requirement
     *
     * รองรับ requirement types:
     * - points: คะแนนสะสม
     * - referrals: จำนวนคนแนะนำโดยตรง
     * - sales: คอมมิชชันสะสมที่อนุมัติ/จ่ายแล้ว (ยังไม่ใช่ยอดขาย — ดู labelMatchingCalculation)
     * - active_referrals: จำนวนคนแนะนำที่ active
     * - team_sales: ยอดขายทีม
     * - consecutive_months: จำนวนเดือนต่อเนื่อง
     * - diamond_legs: จำนวนลูกทีมระดับเพชร (Diamond)
     * - crown_legs: จำนวนลูกทีมระดับมงกุฎ (Crown)
     * - royal_legs: จำนวนลูกทีมระดับรอยัล (Royal)
     */
    public function getUserCurrentValue(User $user): float
    {
        $mlmMember = $user->mlmMembers()->first();
        if (! $mlmMember) {
            return 0;
        }

        // คอมมิชชันสะสมที่อนุมัติ/จ่ายแล้ว (ชนิด sales)
        $earnedCommission = $user->mlmCommissions()
            ->whereIn('status', ['approved', 'paid'])
            ->sum('commission_amount');

        return match ($this->requirement_type) {
            'points' => $user->rank_points ?? 0,
            'referrals' => $mlmMember->total_direct_referrals ?? 0,
            'sales' => $earnedCommission,
            'active_referrals' => $this->getActiveReferralsCount($mlmMember),
            // ยอดทีมคำนวณสดจาก PV ลูกทีม 5 ชั้น (total_team_pv ไม่มีใครเขียนแล้ว)
            'team_sales' => app(RankTeamVolumeService::class)->teamPv($mlmMember),
            'consecutive_months' => $this->getConsecutiveMonths($mlmMember),
            'diamond_legs' => $this->getLegsCountByRankName($user, 'Diamond'),
            'crown_legs' => $this->getLegsCountByRankName($user, 'Crown'),
            'royal_legs' => $this->getLegsCountByRankName($user, 'Royal'),
            default => 0,
        };
    }

    /**
     * Check if user meets this requirement
     */
    public function checkUserMeetsRequirement(User $user): bool
    {
        $currentValue = $this->getUserCurrentValue($user);
        $targetValue = (float) $this->target_value;

        return match ($this->operator) {
            '>=' => $currentValue >= $targetValue,
            '>' => $currentValue > $targetValue,
            '=' => $currentValue == $targetValue,
            '<=' => $currentValue <= $targetValue,
            '<' => $currentValue < $targetValue,
            default => false,
        };
    }

    /**
     * Get active referrals count
     */
    private function getActiveReferralsCount(\App\Models\MlmMember $mlmMember): int
    {
        return \App\Models\MlmMember::where('unilevel_sponsor_id', $mlmMember->id)
            ->where('is_qualified', true)
            ->count();
    }

    /**
     * Get consecutive months count
     */
    private function getConsecutiveMonths(\App\Models\MlmMember $mlmMember): int
    {
        // นับจำนวนเดือนเต็มตั้งแต่เข้าร่วม (ยังไม่ได้เช็คความต่อเนื่องจริงรายเดือน)
        // Carbon 3: now()->diffInMonths(อดีต) ได้ค่าติดลบ → ต้องเรียกจากวันเริ่มไปหา now() แล้วปัดลงเป็นจำนวนเต็ม
        $joined = $mlmMember->joined_at ?? $mlmMember->created_at;
        if (! $joined) {
            return 0;
        }

        return max(0, (int) floor(\Illuminate\Support\Carbon::parse($joined)->diffInMonths(now())));
    }

    /**
     * นับจำนวนลูกทีมโดยตรงที่มีระดับตามที่ระบุ (Legs)
     *
     * ใช้สำหรับ requirement เช่น:
     * - diamond_legs: ต้องมีลูกทีมโดยตรงระดับ Diamond กี่คน
     * - crown_legs: ต้องมีลูกทีมโดยตรงระดับ Crown กี่คน
     * - royal_legs: ต้องมีลูกทีมโดยตรงระดับ Royal กี่คน
     *
     * @param  User  $user  ผู้ใช้ที่ต้องการตรวจสอบ
     * @param  string  $rankName  ชื่อระดับที่ต้องการนับ (เช่น 'Diamond', 'Crown', 'Royal')
     * @return int จำนวนลูกทีมที่มีระดับตามที่ระบุ
     */
    private function getLegsCountByRankName(User $user, string $rankName): int
    {
        // หาระดับที่ต้องการ
        $targetRank = \App\Models\Rank::where('name', $rankName)->first();
        if (! $targetRank) {
            return 0;
        }

        // หา MLM Member ของ user
        $mlmMember = $user->mlmMembers()->first();
        if (! $mlmMember) {
            return 0;
        }

        // นับลูกทีมโดยตรงที่มีระดับเท่ากับหรือสูงกว่าระดับเป้าหมาย
        return \App\Models\MlmMember::where('unilevel_sponsor_id', $mlmMember->id)
            ->whereHas('user', function ($query) use ($targetRank) {
                $query->whereHas('currentRank', function ($rankQuery) use ($targetRank) {
                    $rankQuery->where('level', '>=', $targetRank->level);
                });
            })
            ->count();
    }

    /**
     * Get progress percentage for this requirement
     */
    public function getProgressPercentage(User $user): float
    {
        $currentValue = $this->getUserCurrentValue($user);
        $targetValue = (float) $this->target_value;

        if ($targetValue <= 0) {
            return 0;
        }

        $percentage = ($currentValue / $targetValue) * 100;

        return min(100, max(0, $percentage));
    }
}
