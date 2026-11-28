<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Idempotency-Key ของการสั่งซื้อร้านค้า (ShopCheckoutService)
 *
 * แถวถูกสร้างใน transaction เดียวกับออเดอร์ → มีแถว = มีออเดอร์แน่นอน (rollback ไปด้วยกัน)
 * unique (user_id, key_hash) กันสั่งซ้ำแม้ cache หาย
 *
 * @property int $id
 * @property int $user_id
 * @property string $key_hash sha256 ของ key ที่แอป/เว็บส่งมา
 * @property string $checkout_group กลุ่มออเดอร์ของการสั่งครั้งนั้น (orders.checkout_group)
 * @property string|null $response ผลตอบกลับเดิม (JSON)
 */
class ShopCheckoutIdempotencyKey extends Model
{
    protected $table = 'shop_checkout_idempotency_keys';

    protected $fillable = [
        'user_id',
        'key_hash',
        'checkout_group',
        'response',
    ];

    /**
     * ผู้สั่งซื้อ
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ผลตอบกลับที่บันทึกไว้ (null = ยังไม่มี)
     *
     * @return array<string, mixed>|null
     */
    public function decodedResponse(): ?array
    {
        if ($this->response === null || $this->response === '') {
            return null;
        }

        $decoded = json_decode($this->response, true);

        return is_array($decoded) ? $decoded : null;
    }
}
