<?php

namespace App\Models;

use App\Services\WalletService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class VideoReferralReward extends Model
{
    use HasFactory;

    protected $fillable = [
        'referrer_id',
        'referred_id',
        'reward_type',
        'coins_amount',
        'exp_amount',
        'money_amount',
        'percentage',
        'milestone_value',
        'claimed',
        'claimed_at',
        'reference_type',
        'reference_id',
    ];

    protected $casts = [
        'coins_amount' => 'decimal:2',
        'exp_amount' => 'integer',
        'money_amount' => 'decimal:2',
        'percentage' => 'decimal:2',
        'milestone_value' => 'integer',
        'claimed' => 'boolean',
        'claimed_at' => 'datetime',
    ];

    /**
     * Get the referrer (user who invited)
     */
    public function referrer()
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    /**
     * Get the referred user (who was invited)
     */
    public function referred()
    {
        return $this->belongsTo(User::class, 'referred_id');
    }

    /**
     * รับรางวัลชวนเพื่อน (transaction เดียว + ล็อกแถว — รับซ้ำไม่ได้)
     *
     * 🐛 แก้ 2026-12-22: เดิมตั้ง claimed ก่อนแล้วสร้างรายการกระเป๋าด้วยประเภท 'credit' ที่ไม่มีใน enum
     *    → รางวัลขึ้นว่ารับแล้วแต่เงินไม่เข้า
     */
    public function claim()
    {
        return DB::transaction(function () {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();
            if (! $locked || $locked->claimed) {
                return null;
            }

            $locked->claimed = true;
            $locked->claimed_at = now();
            $locked->save();

            $rewards = [];

            // เหรียญ
            if ($locked->coins_amount > 0) {
                VideoCoin::firstOrCreate(['user_id' => $locked->referrer_id]);
                VideoCoin::where('user_id', $locked->referrer_id)->lockForUpdate()->first()->addCoins(
                    $locked->coins_amount,
                    'earned_referral',
                    'VideoReferralReward',
                    $locked->id,
                    "Referral reward: {$locked->reward_type}"
                );
                $rewards['coins'] = $locked->coins_amount;
            }

            // ค่าประสบการณ์
            if ($locked->exp_amount > 0) {
                UserVideoLevel::where('user_id', $locked->referrer_id)->first()?->addExp($locked->exp_amount);
                $rewards['exp'] = $locked->exp_amount;
            }

            // เงินเข้ากระเป๋า
            if ($locked->money_amount > 0) {
                $wallets = app(WalletService::class);
                $wallets->deposit(
                    $wallets->getOrCreateWallet($locked->referrer),
                    (float) $locked->money_amount,
                    'รางวัลชวนเพื่อนดูวิดีโอ',
                    'VideoReferralReward',
                    (int) $locked->id,
                    ['reward_type' => $locked->reward_type],
                    'bonus',
                    true
                );
                $rewards['money'] = $locked->money_amount;
            }

            $this->setRawAttributes($locked->getAttributes(), true);

            return $rewards;
        });
    }

    /**
     * Auto-claim all unclaimed rewards for a user
     */
    public static function autoClaimForUser($userId)
    {
        $unclaimedRewards = static::where('referrer_id', $userId)
            ->where('claimed', false)
            ->get();

        $totalRewards = [
            'coins' => 0,
            'exp' => 0,
            'money' => 0,
        ];

        foreach ($unclaimedRewards as $reward) {
            $claimed = $reward->claim();
            if ($claimed) {
                $totalRewards['coins'] += $claimed['coins'] ?? 0;
                $totalRewards['exp'] += $claimed['exp'] ?? 0;
                $totalRewards['money'] += $claimed['money'] ?? 0;
            }
        }

        return $totalRewards;
    }

    /**
     * Scope for unclaimed rewards
     */
    public function scopeUnclaimed($query)
    {
        return $query->where('claimed', false);
    }

    /**
     * Scope for rewards by type
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('reward_type', $type);
    }
}
