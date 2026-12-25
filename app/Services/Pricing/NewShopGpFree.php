<?php

namespace App\Services\Pricing;

use App\Models\AccountingActivityLog;
use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Seller\SellerPanelGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ร้านเปิดใหม่ฟรีค่า GP เดือนแรก (เจ้าของสั่ง 2026-12-23) — กติกาทั้งหมดอยู่ที่นี่ที่เดียว
 *
 * "เปิดร้านใหม่ทุกร้าน gp 0% 1เดือน หลังจากนั้นปรับตามแพคเกจ ที่ใช้ ตลาดไทยพร้อมล๊อคค่าแพคเกจไว้ที่ 10% ตลอด"
 *
 *  - ให้ครั้งเดียวต่อเจ้าของร้านต่อประเภทร้าน (ร้าน e-commerce 1 เดือน · ร้านตลาดไทยพร้อม 1 เดือน) ปิดแล้วเปิดใหม่ไม่ได้เพิ่ม
 *  - เริ่มนับเมื่อร้าน "ขายได้จริง" เดือนฟรีจึงไม่หมดไปเปล่า ๆ ระหว่างรอตรวจ
 *    ร้าน e-commerce = อนุมัติแล้ว + เจ้าของยืนยันตัวตนแล้ว · ร้านตลาดไทยพร้อม = ยืนยันร้านแล้ว (ไม่ต้องยืนยันตัวตนเจ้าของ)
 *  - หมดตอนสิ้นวัน (23:59:59) ราคาที่เก็บไว้จึงคิดใหม่พร้อมกันรอบเดียวหลังเที่ยงคืน (pricing:sync-online-prices)
 *  - gp_free_until ไม่อยู่ใน $fillable และไม่ถูกล้างทิ้ง: มีค่า = เคยได้สิทธิ์แล้ว
 *
 * ให้สิทธิ์ไม่สำเร็จต้องไม่ทำให้การอนุมัติร้าน/ยืนยันตัวตนล้ม → บันทึก log แล้วแอดมินตั้งวันให้เองได้ที่หน้าร้าน
 */
class NewShopGpFree
{
    public const MONTHS = 1;

    public const COLUMN = 'gp_free_until';

    /** GP บวกเพิ่มบนราคาร้าน ไม่ได้หักจากร้าน (ใช้ประโยคเดียวกันทุกหน้า) */
    public const MARKUP_NOTE = 'ค่า GP บวกเพิ่มบนราคาร้านตอนลูกค้าสั่งออนไลน์ ร้านได้รับเต็มราคาที่ตั้งไว้';

    /** ข้อความเมื่อร้านยังไม่เริ่มนับเดือนฟรี */
    public const PENDING_NOTE = 'ฟรีค่า GP เดือนแรก เริ่มนับเมื่อร้านผ่านการตรวจและพร้อมขาย';

    // =====================================================================
    // อ่านสิทธิ์
    // =====================================================================

    /**
     * สิ้นสุดเดือนฟรีที่เริ่มนับจากเวลานี้ = 1 เดือนปฏิทิน ถึงสิ้นวัน
     *
     * @example เริ่ม 31 ม.ค. → ถึง 28 ก.พ. 23:59:59 (ไม่ล้นไปเดือนถัดไป)
     */
    public static function endFrom(?\DateTimeInterface $from = null): Carbon
    {
        $start = $from !== null ? Carbon::instance($from) : Carbon::now();

        return $start->copy()->addMonthsNoOverflow(self::MONTHS)->endOfDay()->startOfSecond();
    }

    /**
     * ฟรีค่า GP ถึงเมื่อไร — null = ตอนนี้ไม่ได้อยู่ในเดือนฟรี
     */
    public function activeUntil(VendorStore|FreshMarketSeller|null $shop, ?\DateTimeInterface $at = null): ?Carbon
    {
        $until = $this->until($shop);
        if ($until === null) {
            return null;
        }

        $now = $at !== null ? Carbon::instance($at) : Carbon::now();

        // เทียบระดับวินาที (คอลัมน์ไม่เก็บเศษวินาที) → 23:59:59 ของวันสุดท้ายยังฟรี 00:00:00 วันถัดไปหมดสิทธิ์
        return $now->copy()->startOfSecond()->lessThanOrEqualTo($until) ? $until : null;
    }

    /**
     * ค่าที่บันทึกไว้ (รวมที่หมดไปแล้ว) — null = ยังไม่เคยได้เดือนฟรี
     */
    public function until(VendorStore|FreshMarketSeller|null $shop): ?Carbon
    {
        if ($shop === null) {
            return null;
        }

        // ร้านที่โหลดมาแบบเลือกคอลัมน์อาจไม่มีช่องนี้ → อ่านใหม่ ไม่งั้นร้านในเดือนฟรีจะโดนคิด GP เงียบ ๆ
        if (! array_key_exists(self::COLUMN, $shop->getAttributes())) {
            if (! $shop->exists) {
                return null;
            }

            $shop->forceFill([self::COLUMN => $shop->newQueryWithoutScopes()->whereKey($shop->getKey())->value(self::COLUMN)]);
            $shop->syncOriginalAttribute(self::COLUMN);
        }

        $value = $shop->getAttribute(self::COLUMN);

        return $value instanceof \DateTimeInterface ? Carbon::instance($value) : null;
    }

    /**
     * ร้านนี้ยังรอเริ่มนับเดือนฟรีอยู่ไหม (ยังไม่เคยได้ และยังไม่พร้อมขาย)
     */
    public function pending(VendorStore|FreshMarketSeller|null $shop): bool
    {
        if ($shop === null || $this->until($shop) !== null) {
            return false;
        }

        if ($shop instanceof FreshMarketSeller) {
            return ! $shop->is_verified || ! $shop->canOperate();
        }

        if ($this->anotherStoreUsed($shop)) {
            return false;
        }

        $owner = User::find($shop->user_id);

        return $shop->status !== 'active' || ! $shop->is_active
            || ($owner !== null && ! app(SellerPanelGate::class)->ownerMaySell($owner));
    }

    /**
     * เหลืออีกกี่วัน (0 = วันนี้เป็นวันสุดท้าย)
     */
    public static function daysLeft(Carbon $until, ?\DateTimeInterface $at = null): int
    {
        $now = $at !== null ? Carbon::instance($at) : Carbon::now();

        return max(0, (int) $now->copy()->startOfDay()->diffInDays($until->copy()->startOfDay(), false));
    }

    public static function label(Carbon $until): string
    {
        return 'ร้านใหม่ฟรีค่า GP เดือนแรก ถึงวันที่ '.$until->format('d/m/Y');
    }

    // =====================================================================
    // ข้อความกติกา (หน้าที่ผู้อ่านยังไม่มีร้าน)
    // =====================================================================

    /**
     * กติกาของร้าน e-commerce (อีคอมเมิร์ซ)
     *
     * @param  float|null  $packageRate  อัตราของแพ็กเกจที่กำลังแสดง (null = พูดรวม ๆ)
     */
    public static function storeRuleText(?float $packageRate = null): string
    {
        return $packageRate === null
            ? 'ร้านเปิดใหม่ฟรีค่า GP เดือนแรก จากนั้นคิดตามแพ็กเกจที่ใช้'
            : 'ร้านเปิดใหม่ฟรีค่า GP เดือนแรก จากนั้น '.self::rateText($packageRate).'%';
    }

    /**
     * กติกาของร้านตลาดไทยพร้อม (อัตราเดียวทุกร้าน ไม่มีแพ็กเกจ)
     */
    public static function freshRuleText(): string
    {
        return 'ร้านเปิดใหม่ฟรีค่า GP เดือนแรก จากนั้น '.self::rateText(PricingEngine::FRESH_MARKET_GP_RATE).'%';
    }

    /**
     * ตัวเลขอัตราแบบไม่มีศูนย์ท้าย เช่น 10 → "10", 7.5 → "7.5"
     */
    public static function rateText(float $rate): string
    {
        $text = rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }

    // =====================================================================
    // ให้สิทธิ์
    // =====================================================================

    /**
     * ให้เดือนฟรีกับร้าน e-commerce — เรียกได้ทุกครั้งที่ร้านอาจเพิ่งพร้อมขาย (ไม่เข้าเงื่อนไข/เคยได้แล้ว = ไม่ทำอะไร)
     *
     * @return Carbon|null วันสิ้นสุดที่เพิ่งให้ (null = ไม่ได้ให้รอบนี้)
     */
    public function grantStore(VendorStore $store): ?Carbon
    {
        try {
            return DB::transaction(function () use ($store): ?Carbon {
                $ownerId = (int) $store->user_id;
                if ($ownerId <= 0) {
                    return null;
                }

                // ล็อกทุกแถวร้านของเจ้าของ (รวมที่ลบแล้ว) → สองร้านอนุมัติพร้อมกันก็ได้เดือนฟรีแค่ร้านเดียว
                $rows = VendorStore::withTrashed()->where('user_id', $ownerId)->orderBy('id')->lockForUpdate()->get();
                $locked = $rows->firstWhere('id', $store->id);

                if (! $locked || $locked->trashed() || $locked->status !== 'active' || ! $locked->is_active || ! self::countsAsShop($locked)) {
                    return null;
                }

                if ($rows->contains(fn (VendorStore $row) => self::countsAsShop($row) && $row->getAttribute(self::COLUMN) !== null)) {
                    return null;
                }

                $owner = User::find($ownerId);
                if (! $owner || ! app(SellerPanelGate::class)->ownerMaySell($owner)) {
                    return null;
                }

                return $this->stamp($locked, $store);
            });
        } catch (\Throwable $e) {
            Log::error('NewShopGpFree: grant store failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * เจ้าของร้านเพิ่งยืนยันตัวตนผ่าน → เริ่มนับเดือนฟรีของร้านที่อนุมัติไว้ก่อนแล้ว (ร้านล่าสุดก่อน)
     */
    public function grantStoresOf(User $owner): ?Carbon
    {
        try {
            $stores = VendorStore::currentQuery($owner)->where('status', 'active')->where('is_active', true)->get();
        } catch (\Throwable $e) {
            Log::error('NewShopGpFree: read stores failed', ['user_id' => $owner->id, 'error' => $e->getMessage()]);

            return null;
        }

        foreach ($stores as $store) {
            $until = $this->grantStore($store);
            if ($until !== null) {
                return $until;
            }
        }

        return null;
    }

    /**
     * ให้เดือนฟรีกับร้านตลาดไทยพร้อม (หนึ่งแถวต่อผู้ใช้ รวมแถวที่ปิดร้านไปแล้ว → เปิดใหม่ไม่ได้เดือนฟรีรอบสอง)
     *
     * @return Carbon|null วันสิ้นสุดที่เพิ่งให้ (null = ไม่ได้ให้รอบนี้)
     */
    public function grantFreshSeller(FreshMarketSeller $seller): ?Carbon
    {
        try {
            return DB::transaction(function () use ($seller): ?Carbon {
                /** @var FreshMarketSeller|null $locked */
                $locked = FreshMarketSeller::whereKey($seller->id)->lockForUpdate()->first();

                if (! $locked || ! $locked->is_verified || ! $locked->canOperate() || $locked->getAttribute(self::COLUMN) !== null) {
                    return null;
                }

                return $this->stamp($locked, $seller);
            });
        } catch (\Throwable $e) {
            Log::error('NewShopGpFree: grant fresh seller failed', ['seller_id' => $seller->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * กฎตรวจช่อง "ฟรีค่า GP ถึงวันที่" ในหน้าแอดมิน (ร้าน e-commerce/ตลาดไทยพร้อมใช้ชุดเดียวกัน)
     *
     * เมื่อวาน = ให้เดือนฟรีจบทันที · ไกลสุด 1 ปี กันพิมพ์ปีผิดแล้วร้านฟรียาวโดยไม่มีใครรู้
     *
     * @param  bool  $required  true = ฟอร์มที่มีแค่ช่องนี้ · false = ช่องหนึ่งในฟอร์มใหญ่ (ผู้เรียกตรวจเองว่าเปลี่ยนจริงไหม)
     * @return array<string, array<int, string>>
     */
    public static function adminRules(bool $required): array
    {
        $presence = $required ? 'required' : 'nullable';

        return [
            'gp_free_until' => [$presence, 'date_format:Y-m-d', 'after_or_equal:yesterday', 'before_or_equal:+1 year'],
            'gp_free_note' => [$required ? 'required' : 'nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function adminMessages(): array
    {
        return [
            'gp_free_until.required' => 'กรุณาเลือกวันสิ้นสุดฟรีค่า GP',
            'gp_free_until.date_format' => 'วันสิ้นสุดฟรีค่า GP ไม่ถูกต้อง',
            'gp_free_until.after_or_equal' => 'วันสิ้นสุดฟรีค่า GP ย้อนหลังได้ไม่เกิน 1 วัน (เลือกเมื่อวาน = จบทันที)',
            'gp_free_until.before_or_equal' => 'วันสิ้นสุดฟรีค่า GP ต้องไม่เกิน 1 ปีจากวันนี้',
            'gp_free_note.required' => 'กรุณาใส่เหตุผลที่เปลี่ยนวันสิ้นสุดฟรีค่า GP',
            'gp_free_note.max' => 'เหตุผลยาวเกิน 300 ตัวอักษร',
        ];
    }

    /**
     * แอดมินเปลี่ยนวันสิ้นสุด (ยืด/ย่นเดือนฟรีของร้านเดียว) — บันทึกว่าใครเปลี่ยน จากวันไหนเป็นวันไหน เพราะอะไร
     *
     * @return bool true = มีการเปลี่ยน (วันเดิม = ไม่ทำอะไร ไม่บันทึกซ้ำ)
     */
    public function setByAdmin(VendorStore|FreshMarketSeller $shop, \DateTimeInterface $day, User $admin, string $note, ?string $ip = null): bool
    {
        $until = Carbon::instance($day)->copy()->endOfDay()->startOfSecond();

        return DB::transaction(function () use ($shop, $until, $admin, $note, $ip): bool {
            $locked = $shop->newQuery()->whereKey($shop->getKey())->lockForUpdate()->first();
            if (! $locked) {
                return false;
            }

            $old = $this->until($locked);
            if ($old !== null && $old->equalTo($until)) {
                return false;
            }

            $this->stamp($locked, $shop, $until);

            $isStore = $shop instanceof VendorStore;
            AccountingActivityLog::create([
                'user_id' => $admin->id,
                'action' => $isStore ? 'store.gp_free_until_changed' : 'fresh_seller.gp_free_until_changed',
                'description' => mb_substr('แอดมินเปลี่ยนวันสิ้นสุดฟรีค่า GP ของร้าน: '.($old?->format('d/m/Y') ?? 'ยังไม่เคยได้')
                    .' → '.$until->format('d/m/Y').' · เหตุผล: '.$note, 0, 1000),
                'loggable_type' => $shop::class,
                'loggable_id' => $shop->getKey(),
                'old_values' => [self::COLUMN => $old?->toDateTimeString()],
                'new_values' => [self::COLUMN => $until->toDateTimeString(), 'note' => $note],
                'ip_address' => $ip,
            ]);

            return true;
        });
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * เจ้าของคนเดียวกันเคยได้เดือนฟรีจากร้านอื่นแล้วหรือยัง (นับร้านที่ลบไปแล้วด้วย)
     */
    private function anotherStoreUsed(VendorStore $store): bool
    {
        return VendorStore::withTrashed()
            ->where('user_id', $store->user_id)
            ->where('id', '!=', $store->id)
            ->whereNotNull(self::COLUMN)
            ->get(['id', 'store_slug', 'store_type'])
            ->contains(fn (VendorStore $row) => self::countsAsShop($row));
    }

    /**
     * ร้านของแพลตฟอร์มเอง (ร้านทางการ / ร้าน Affiliate) ไม่ใช่ร้านที่ใครมาเปิด — ไม่ใช้และไม่กินสิทธิ์เดือนฟรีของแอดมินที่ผูกไว้
     */
    private static function countsAsShop(VendorStore $store): bool
    {
        return ! $store->isPlatformStore() && ! $store->isAffiliateStore();
    }

    /**
     * เขียนวันสิ้นสุดลงแถวที่ล็อกไว้ (hook ของโมเดลคิดราคาออนไลน์ใหม่ให้หลัง commit) แล้วให้ตัวแปรของผู้เรียกเห็นค่าใหม่ด้วย
     */
    private function stamp(VendorStore|FreshMarketSeller $locked, VendorStore|FreshMarketSeller $caller, ?Carbon $until = null): Carbon
    {
        $until ??= self::endFrom();

        $locked->forceFill([self::COLUMN => $until])->save();

        $caller->forceFill([self::COLUMN => $until]);
        $caller->syncOriginalAttribute(self::COLUMN);

        Log::info('NewShopGpFree: free month set', [
            'shop' => class_basename($locked),
            'shop_id' => $locked->getKey(),
            'until' => $until->toDateTimeString(),
        ]);

        return $until;
    }
}
