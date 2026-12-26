<?php

namespace App\Models;

use App\Services\WalletService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CoinExchangeRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'exchange_rate_id',
        'coins_amount',
        'money_amount',
        'exchange_rate',
        'status',
        'admin_note',
        'approved_by',
        'approved_at',
        'completed_at',
        'wallet_transaction_id',
    ];

    protected $casts = [
        'coins_amount' => 'decimal:2',
        'money_amount' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * Get the user
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the exchange rate
     */
    public function exchangeRate()
    {
        return $this->belongsTo(CoinExchangeRate::class, 'exchange_rate_id');
    }

    /**
     * Get the approver
     */
    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get wallet transaction
     */
    public function walletTransaction()
    {
        return $this->belongsTo(WalletTransaction::class);
    }

    /**
     * อนุมัติคำขอแลกเหรียญ + โอนเงินเข้ากระเป๋า (transaction เดียว ทำซ้ำไม่จ่ายซ้ำ)
     *
     * 🐛 แก้ 2026-12-22: เดิมบันทึกสถานะ approved ก่อน แล้วสร้างรายการกระเป๋าด้วยประเภท 'credit' ที่ไม่มีใน enum
     *    → ล้มทุกครั้ง คำขอค้าง approved เหรียญถูกหักไปแล้วแต่เงินไม่เข้า และกดอนุมัติใหม่ไม่ได้
     *    ตอนนี้คำขอที่ค้างจากบั๊กเดิม (approved แต่ยังไม่มีรายการเงิน) กดอนุมัติอีกครั้งเพื่อจ่ายได้
     *
     * @throws \DomainException เมื่อคำขอถูกดำเนินการไปแล้ว
     */
    public function approve($adminId, $note = null)
    {
        return DB::transaction(function () use ($adminId, $note) {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! $locked->canBeApproved()) {
                throw new \DomainException('คำขอนี้ถูกดำเนินการไปแล้ว');
            }

            $wallets = app(WalletService::class);
            $walletTransaction = $wallets->deposit(
                $wallets->getOrCreateWallet($locked->user),
                (float) $locked->money_amount,
                'แลก '.number_format((float) $locked->coins_amount, 2).' เหรียญวิดีโอเป็นเงิน',
                'CoinExchangeRequest',
                (int) $locked->id,
                [
                    'coins' => (float) $locked->coins_amount,
                    'approved_by' => (int) $adminId, // ใครกดจ่าย
                    'first_approved_by' => $locked->approved_by ? (int) $locked->approved_by : null, // คนที่อนุมัติไว้ก่อน (คำขอค้างจากบั๊กเดิม)
                ],
                'bonus',
                true // เหรียญถูกหักไปแล้วตั้งแต่ส่งคำขอ — กระเป๋าถูกล็อกอยู่ก็ต้องได้เงิน
            );

            $locked->fill([
                'status' => 'completed',
                'approved_by' => $adminId,
                'approved_at' => now(),
                'completed_at' => now(),
                'admin_note' => $note,
                'wallet_transaction_id' => $walletTransaction->id,
            ])->save();
            $this->setRawAttributes($locked->getAttributes(), true);

            return $walletTransaction;
        });
    }

    /**
     * อนุมัติได้ไหม: รอตรวจ หรือค้าง approved โดยยังไม่ได้เงิน (บั๊กเดิม)
     */
    public function canBeApproved(): bool
    {
        return $this->status === 'pending'
            || ($this->status === 'approved' && ! $this->wallet_transaction_id && ! $this->hasPaidTransaction());
    }

    /**
     * มีรายการเงินเข้ากระเป๋าของคำขอนี้แล้วหรือยัง — ด่านกันจ่ายซ้ำชั้นที่สอง
     * เผื่อเงินเข้าแล้วแต่คำขอไม่ได้ผูกเลขรายการไว้
     */
    public function hasPaidTransaction(): bool
    {
        return WalletTransaction::whereIn('reference_type', ['CoinExchangeRequest', static::class])
            ->where('reference_id', $this->id)
            ->exists();
    }

    /**
     * ปฏิเสธคำขอ + คืนเหรียญ (transaction เดียว ทำซ้ำไม่คืนซ้ำ)
     *
     * @throws \DomainException เมื่อคำขอถูกดำเนินการไปแล้ว
     */
    public function reject($adminId, $note)
    {
        DB::transaction(function () use ($adminId, $note) {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! $locked->canBeApproved()) {
                throw new \DomainException('คำขอนี้ถูกดำเนินการไปแล้ว');
            }

            $locked->fill([
                'status' => 'rejected',
                'approved_by' => $adminId,
                'approved_at' => now(),
                'admin_note' => $note,
            ])->save();

            // คืน coins — ใช้ refundExchange (ไม่นับเป็นรายได้สะสม และย้อนยอดใช้ไป/แลกไป)
            VideoCoin::where('user_id', $locked->user_id)->lockForUpdate()->first()
                ?->refundExchange($locked->coins_amount, $locked->id);

            $this->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Scope for pending requests
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for approved requests
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope for completed requests
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }
}
