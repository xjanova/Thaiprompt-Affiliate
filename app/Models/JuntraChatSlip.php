<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 🧾 สลิปจากแชทเพจที่พักไว้รอเติมเงินเว็บจันทรา (2026-11-10)
 *
 * 🧾 (2026-11-24) + สถานะ "เก็บสิทธิ์รอลูกค้าเลือก" (held) — ลูกค้าเลือกใช้ที่ไลน์หรือเว็บได้ที่เดียว
 *   held ─(ลูกค้ากดใช้ที่เว็บ)→ parked → credited | review | duplicate | no_user  (ทางเว็บเดิม)
 *   held ─(ลูกค้าส่งรหัสในไลน์)→ used_line                                     (เปิดดวงในไลน์)
 *
 * @property int $id
 * @property string $trans_ref เลขอ้างอิงธนาคาร (unique)
 * @property string $platform facebook / line
 * @property string $platform_user_id PSID / LINE user id ของลูกค้า
 * @property string $amount ยอดในสลิป
 * @property string $status held | parked | used_line | credited | review | duplicate | no_user
 * @property string|null $claim_code รหัสสิทธิ์ที่ลูกค้าส่งในไลน์ (เช่น FB-7K3WX9PM)
 * @property string|null $claimed_via line | web
 * @property string|null $claimed_by LINE user id ที่ใช้สิทธิ์
 * @property \Carbon\Carbon|null $claimed_at
 * @property int|null $claimed_reading_id บิลในไลน์ที่สร้างจากสิทธิ์นี้
 * @property string|null $juntra_user_ref id ผู้ใช้ฝั่งเว็บจันทรา
 * @property string|null $topup_ref เลขบิลเติมเงินฝั่งเว็บจันทรา
 * @property string|null $credited_amount ยอดที่เว็บเติมให้จริง
 */
class JuntraChatSlip extends Model
{
    /** 🧾 (2026-11-24) ตรวจแล้ว เก็บสิทธิ์ไว้ รอลูกค้าเลือกไลน์หรือเว็บ (เว็บมองไม่เห็นแถวนี้) */
    public const HELD = 'held';

    public const PARKED = 'parked';

    /** 🧾 (2026-11-24) ลูกค้าใช้สิทธิ์ในไลน์แล้ว — ใช้ที่เว็บไม่ได้อีก */
    public const USED_LINE = 'used_line';

    public const CREDITED = 'credited';

    public const REVIEW = 'review';

    public const DUPLICATE = 'duplicate';

    public const NO_USER = 'no_user';

    /** ผลที่เว็บจันทรารายงานกลับได้ */
    public const OUTCOMES = [self::CREDITED, self::REVIEW, self::DUPLICATE, self::NO_USER];

    /** ช่องทางที่ลูกค้าเลือกใช้สิทธิ์ */
    public const VIA_LINE = 'line';

    public const VIA_WEB = 'web';

    /**
     * ตัวอักษรของรหัสสิทธิ์ — ตัดตัวที่อ่านสับสน (0/O, 1/I/L) ออก ลูกค้าพิมพ์เองได้ไม่ผิด
     * ⚠️ ไม่มี Q — รหัสอย่าง "FB-2QR3..." จะมีคำว่า "QR" ซึ่งด่านเงินของแชท FB (FB_WEB_ONLY_MONEY_PATTERN)
     *    บล็อกทั้งข้อความ ลูกค้าจะไม่ได้กล่องเลือกเลย (ไม่มี I/L จึงสะกด slip/stripe ไม่ได้อยู่แล้ว)
     * 30 ตัว × 8 หลัก ≈ 6.5 แสนล้านแบบ (เดาไม่ได้ + ไลน์มีด่านจำกัดการลองผิด)
     */
    public const CODE_ALPHABET = 'ABCDEFGHJKMNPRSTUVWXYZ23456789';

    public const CODE_LENGTH = 8;

    public const CODE_PREFIX = 'FB-';

    protected $table = 'juntra_chat_slips';

    protected $fillable = [
        'trans_ref',
        'platform',
        'platform_user_id',
        'amount',
        'sender_name',
        'receiver_account',
        'sending_bank',
        'receiving_bank',
        'trans_timestamp',
        'slip_path',
        'status',
        'claim_code',
        'claimed_via',
        'claimed_by',
        'claimed_at',
        'claimed_reading_id',
        'juntra_user_ref',
        'topup_ref',
        'credited_amount',
        'outcome_note',
        'ping_attempts',
        'resolved_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'credited_amount' => 'decimal:2',
        'ping_attempts' => 'integer',
        'claimed_reading_id' => 'integer',
        'claimed_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    /**
     * ตัวตนของลูกค้าในทะเบียนสลิป (slip_verifications.consumed_by_user_id) ตอนที่ยังพักอยู่
     */
    public static function ownerKey(string $platform, string $platformUserId): string
    {
        return 'chat:'.$platform.':'.$platformUserId;
    }

    public function owner(): string
    {
        return self::ownerKey($this->platform, $this->platform_user_id);
    }

    /**
     * สุ่มรหัสสิทธิ์ใหม่ (ยังไม่เช็คซ้ำ — ผู้เรียกพึ่ง unique index แล้วสุ่มใหม่เมื่อชน)
     *
     * @example JuntraChatSlip::newClaimCode(); // "FB-7K3WX9PM"
     */
    public static function newClaimCode(): string
    {
        $alphabet = self::CODE_ALPHABET;
        $max = strlen($alphabet) - 1;
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return self::CODE_PREFIX.$code;
    }

    /**
     * แปลงรหัสที่ลูกค้าพิมพ์/วางมาให้เป็นรูปมาตรฐาน — รูปผิด = null
     *
     * รับ "fb-7k3wx9pm" / "FB7K3WX9PM" / "FB-7K3WX9PM" → "FB-7K3WX9PM"
     */
    public static function normalizeClaimCode(?string $code): ?string
    {
        $raw = strtoupper(preg_replace('/[\s\-]/', '', (string) $code) ?? '');
        if (! str_starts_with($raw, 'FB')) {
            return null;
        }

        $body = substr($raw, 2);
        if (strlen($body) !== self::CODE_LENGTH || strspn($body, self::CODE_ALPHABET) !== self::CODE_LENGTH) {
            return null;
        }

        return self::CODE_PREFIX.$body;
    }

    /**
     * ข้อมูลที่ส่งให้เว็บจันทรา (รูปแบบเดียวกับผล /slips/verify ที่เว็บใช้อยู่)
     */
    public function toJuntraPayload(): array
    {
        return [
            'trans_ref' => $this->trans_ref,
            'platform' => $this->platform,
            'platform_user_id' => $this->platform_user_id,
            'chat_owner' => $this->owner(),
            'status' => $this->status,
            'ok' => true,
            'error_code' => null,
            'amount' => (float) $this->amount,
            'sender_name' => $this->sender_name,
            'receiver_account' => $this->receiver_account,
            'sending_bank' => $this->sending_bank,
            'receiving_bank' => $this->receiving_bank,
            'trans_timestamp' => $this->trans_timestamp,
            // บอทตรวจสองด่านนี้ผ่านแล้วก่อนพัก (ไม่ผ่าน = ไม่พัก)
            'receiver_matches' => true,
            'slip_age_ok' => true,
            'used' => false,
            'used_source' => null,
            'used_by' => null,
            'topup_ref' => $this->topup_ref,
            'credited_amount' => $this->credited_amount !== null ? (float) $this->credited_amount : null,
            'parked_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * ผลตรวจในรูปเดียวกับ SlipOkService::normalize() — ให้ท่อตัดบิลของบอทใช้ต่อโดยไม่ยิง SlipOK ซ้ำ
     * (ยิงสลิปใบเดิมซ้ำ = SlipOK ตอบ 1012 "ซ้ำ" เพราะ prod เปิด log ไว้)
     */
    public function toVerifyResult(): array
    {
        return [
            'ok' => true,
            'http' => 200,
            'error_code' => null,
            'message' => '',
            'transRef' => $this->trans_ref,
            'amount' => (float) $this->amount,
            'receiver_account' => $this->receiver_account,
            'receiver_name' => null,
            'receiving_bank' => $this->receiving_bank,
            'sending_bank' => $this->sending_bank,
            'sender_name' => $this->sender_name,
            'trans_timestamp' => $this->trans_timestamp,
            'raw' => [
                'source' => 'fb_chat_slip_claim',
                'claim_code' => $this->claim_code,
                'chat_owner' => $this->owner(),
            ],
        ];
    }
}
