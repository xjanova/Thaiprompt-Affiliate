<?php

namespace App\Support\Wallet;

use App\Models\FreshMarketSeller;
use App\Models\PaymentTransaction;
use App\Models\Rider;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use Illuminate\Support\Facades\Log;

/**
 * เติมเงินเข้ากระเป๋าไหน — เงินย้ายเข้ากระเป๋าร้าน/ไรเดอร์ภายหลังไม่ได้ จึงต้องเลือกใบตั้งแต่ตอนเติม
 *
 * เก็บที่ payment_transactions.metadata.wallet_type (ไม่มีค่า = กระเป๋าส่วนตัว ตามบิลเก่าและแอปรุ่นเดิม)
 */
final class TopupWallet
{
    /**
     * กระเป๋าที่ผู้ใช้เติมได้: ส่วนตัวเสมอ · ร้านตลาดไทยพร้อม/ร้าน e-commerce เมื่อมีร้านแบบนั้น · ไรเดอร์เมื่อสมัครไรเดอร์แล้ว
     *
     * @return array<string, string> ชนิด => ชื่อ
     */
    public static function options(User $user): array
    {
        $types = [Wallet::TYPE_PERSONAL];

        if ($user->marketWallet()->exists() || FreshMarketSeller::where('user_id', $user->id)->exists()) {
            $types[] = Wallet::TYPE_MARKET;
        }
        if ($user->shopWallet()->exists() || VendorStore::where('user_id', $user->id)->exists()) {
            $types[] = Wallet::TYPE_SHOP;
        }
        if ($user->riderWallet()->exists() || Rider::where('user_id', $user->id)->exists()) {
            $types[] = Wallet::TYPE_RIDER;
        }

        return array_combine($types, array_map(fn (string $type) => Wallet::typeLabel($type), $types));
    }

    /**
     * กระเป๋าที่ขอเติม — ใบที่ผู้ใช้ไม่มีสิทธิ์ใช้ = กระเป๋าส่วนตัว
     */
    public static function resolve(User $user, mixed $wanted): string
    {
        $type = Wallet::normalizeType($wanted);

        return $type === Wallet::TYPE_PERSONAL || isset(self::options($user)[$type]) ? $type : Wallet::TYPE_PERSONAL;
    }

    /**
     * กระเป๋าปลายทางของบิลเติมเงิน
     */
    public static function of(PaymentTransaction $bill): string
    {
        $type = data_get($bill->metadata, 'wallet_type');
        if ($type !== null && ! in_array($type, Wallet::TYPES, true)) {
            Log::warning('TopupWallet: unknown wallet type on bill', ['transaction_id' => $bill->id]);
        }

        return Wallet::normalizeType($type);
    }
}
