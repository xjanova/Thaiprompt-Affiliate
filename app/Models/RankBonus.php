<?php

namespace App\Models;

use App\Services\WalletService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class RankBonus extends Model
{
    use HasFactory;

    protected $fillable = [
        'rank_id',
        'bonus_type',
        'name',
        'name_th',
        'description',
        'description_th',
        'amount',
        'percentage',
        'reward_type',
        'reward_details',
        'conditions',
        'is_active',
        'auto_apply',
        'priority',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'percentage' => 'decimal:2',
        'conditions' => 'array',
        'is_active' => 'boolean',
        'auto_apply' => 'boolean',
        'priority' => 'integer',
    ];

    /**
     * Get the rank that owns this bonus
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
        $locale = app()->getLocale();

        return $locale === 'th' && $this->name_th ? $this->name_th : $this->name;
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
     * Scope for active bonuses
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for auto-apply bonuses
     */
    public function scopeAutoApply($query)
    {
        return $query->where('auto_apply', true);
    }

    /**
     * Scope by bonus type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('bonus_type', $type);
    }

    /**
     * Apply this bonus to a user
     */
    public function applyToUser(User $user): bool
    {
        if (! $this->is_active) {
            return false;
        }

        // Check conditions if any
        if ($this->conditions && ! $this->checkConditions($user)) {
            return false;
        }

        switch ($this->bonus_type) {
            case 'one_time':
                return $this->applyOneTimeBonus($user);
            case 'monthly':
                return $this->applyMonthlyBonus($user);
            case 'commission':
                return $this->applyCommissionBonus($user);
            case 'multiplier':
                return $this->applyMultiplierBonus($user);
            default:
                return false;
        }
    }

    /**
     * Check if user meets conditions
     */
    private function checkConditions(User $user): bool
    {
        if (! $this->conditions) {
            return true;
        }

        // Implement condition checking logic based on your requirements
        // This is a placeholder
        return true;
    }

    /**
     * Apply one-time bonus — จ่ายครั้งเดียวต่อผู้ใช้ต่อโบนัส
     */
    private function applyOneTimeBonus(User $user): bool
    {
        return $this->payBonusToWallet($user, null);
    }

    /**
     * Apply monthly bonus — จ่ายได้เดือนละครั้งต่อผู้ใช้ต่อโบนัส
     * (ยังไม่มีงานตั้งเวลาเรียกทุกเดือน — ตอนนี้จ่ายตอนขึ้นยศ และกันจ่ายซ้ำในเดือนเดียวกัน)
     */
    private function applyMonthlyBonus(User $user): bool
    {
        return $this->payBonusToWallet($user, now()->format('Y-m'));
    }

    /**
     * จ่ายโบนัสยศเข้ากระเป๋าผ่าน WalletService (type = bonus, มี balance_before ครบ)
     *
     * 🐛 แก้ 2026-12-18: เดิมสร้าง WalletTransaction เองด้วย type 'credit' (ไม่มีใน enum) และไม่มี balance_before
     *    → SQL error ทุกครั้ง + ไม่มีการกันจ่ายซ้ำ
     * - กันจ่ายซ้ำด้วย reference_type = RankBonus / reference_id = id โบนัส / user_id
     *   (รายเดือน: ดูเฉพาะรายการในเดือนเดียวกัน)
     * - ล็อกแถวผู้ใช้ในทรานแซกชัน → เรียกพร้อมกันสองครั้งจ่ายได้ครั้งเดียว
     *
     * @param  string|null  $period  'Y-m' สำหรับโบนัสรายเดือน · null = ครั้งเดียวตลอดไป
     * @return bool true = จ่ายแล้วครั้งนี้ · false = ไม่จ่าย (จ่ายไปแล้ว/ยอดเป็น 0)
     */
    private function payBonusToWallet(User $user, ?string $period): bool
    {
        $amount = round((float) $this->amount, 2);
        if ($amount <= 0) {
            return false;
        }

        return DB::transaction(function () use ($user, $amount, $period) {
            User::whereKey($user->id)->lockForUpdate()->first();

            $already = WalletTransaction::where('reference_type', self::class)
                ->where('reference_id', $this->id)
                ->where('user_id', $user->id)
                ->where('type', 'bonus')
                ->when($period !== null, function ($q) use ($period) {
                    $start = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfMonth();
                    $q->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]);
                })
                ->exists();
            if ($already) {
                return false;
            }

            $walletService = app(WalletService::class);
            $wallet = $walletService->getOrCreateWallet($user);

            $walletService->deposit(
                $wallet,
                $amount,
                "โบนัสยศ: {$this->display_name}",
                self::class,
                (int) $this->id,
                array_filter([
                    'rank_bonus_id' => $this->id,
                    'rank_id' => $this->rank_id,
                    'bonus_type' => $this->bonus_type,
                    'period' => $period,
                ], fn ($v) => $v !== null),
                'bonus'
            );

            return true;
        });
    }

    /**
     * Apply commission bonus
     *
     * ถ้ามี amount > 0: จ่ายเงินเข้ากระเป๋าเป็นโบนัสคอมมิชชัน (เหมือน one_time)
     * ถ้ามีเฉพาะ percentage: เป็น passive bonus ที่ใช้ผ่าน Rank.bonus_multiplier
     */
    private function applyCommissionBonus(User $user): bool
    {
        // ถ้ามี amount ให้จ่ายเป็นเงินโบนัสเข้ากระเป๋า
        if ($this->amount > 0) {
            return $this->applyOneTimeBonus($user);
        }

        // percentage-only: เป็น passive bonus (ใช้ผ่าน Rank.bonus_multiplier ในการคำนวณ commission)
        return true;
    }

    /**
     * Apply multiplier bonus
     *
     * Multiplier bonus เป็น passive bonus ที่ทำงานผ่าน Rank.bonus_multiplier
     * ซึ่งจะถูกใช้อัตโนมัติใน MlmUnilevelService และ InvestmentService
     *
     * ถ้ามี amount > 0: จ่ายเงินเข้ากระเป๋าเพิ่มเติมด้วย
     */
    private function applyMultiplierBonus(User $user): bool
    {
        // ถ้ามี amount ให้จ่ายเป็นเงินโบนัสเข้ากระเป๋าด้วย
        if ($this->amount > 0) {
            return $this->applyOneTimeBonus($user);
        }

        // passive: bonus_multiplier จะถูกใช้ใน commission calculations อัตโนมัติ
        return true;
    }
}
