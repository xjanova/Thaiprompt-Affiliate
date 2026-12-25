<?php

namespace App\Services\Shop;

use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Eve\EveShopAdvisor;
use App\Services\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ☀️ รายงานเช้าของร้าน — ยอดเมื่อวาน ออเดอร์รอจัดการ และของหมด/ใกล้หมด รวมทุกร้านของเจ้าของเป็นข้อความเดียว
 *
 * ใช้ตัวเลขชุดเดียวกับที่น้อง Eve ตอบในแชท (EveShopAdvisor) ไม่เรียก AI
 * ช่องทาง: กล่องแจ้งเตือนบนเว็บ + แอป ❌ ห้ามเพิ่ม LINE push (โควตา 300 ครั้ง/เดือน)
 *
 * ส่งวันละครั้งต่อคน: จองด้วยการอัปเดต last_sent_on ก่อนส่ง รันซ้ำหรือรันชนกันก็ไม่ส่งซ้ำ
 */
class ShopMorningReport
{
    public const TABLE = 'shop_morning_reports';

    public const TYPE = 'seller_morning_report';

    /** ออเดอร์ค้างเก่ากว่านี้ไม่ใช่เหตุให้เตือนทุกเช้า (ร้านที่เลิกดูแลแล้ว) */
    private const WAITING_DAYS = 14;

    /** แสดงชื่อสินค้าไม่เกินนี้ต่อเรื่อง */
    private const MAX_NAMES = 2;

    /** รายงานหมดความหมายเมื่อผ่านไปไม่กี่วัน */
    private const EXPIRES_DAYS = 3;

    public function __construct(
        private EveShopAdvisor $advisor,
        private NotificationService $notifications,
    ) {}

    public function isEnabled(int $userId): bool
    {
        return (bool) (DB::table(self::TABLE)->where('user_id', $userId)->value('enabled') ?? true);
    }

    public function setEnabled(int $userId, bool $enabled): void
    {
        DB::table(self::TABLE)->insertOrIgnore(['user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table(self::TABLE)->where('user_id', $userId)->update(['enabled' => $enabled, 'updated_at' => now()]);
    }

    /**
     * ส่งรายงานของวันนี้ให้เจ้าของร้านคนนี้
     *
     * @return bool false = ปิดไว้ ส่งไปแล้ว ไม่มีร้านที่เปิดขาย หรือไม่มีอะไรต้องบอก
     */
    public function sendTo(User $user): bool
    {
        $today = today()->toDateString();
        $row = DB::table(self::TABLE)->where('user_id', $user->id)->first();
        if ($user->isSuspended() || ($row && (! $row->enabled || $row->last_sent_on === $today))) {
            return false;
        }

        $report = $this->build($user);
        if ($report === null) {
            return false;
        }

        DB::table(self::TABLE)->insertOrIgnore(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $claimed = DB::table(self::TABLE)
            ->where('user_id', $user->id)
            ->where('enabled', true)
            ->where(fn ($q) => $q->whereNull('last_sent_on')->orWhere('last_sent_on', '<', $today))
            ->update(['last_sent_on' => $today, 'updated_at' => now()]);
        if ($claimed === 0) {
            return false;
        }

        try {
            $notification = $this->notifications->create(
                $user,
                self::TYPE,
                $report['title'],
                $report['message'],
                ['event' => 'morning_report', 'shop_type' => $report['shop_type'], 'report_date' => today()->subDay()->toDateString()],
                route($report['shop_type'] === 'store' ? 'seller.dashboard' : 'taladsod.seller.dashboard'),
                'ดูแดชบอร์ดร้าน'
            );
        } catch (Throwable $e) {
            // ยังไม่ได้ส่ง → คืนสิทธิ์ให้รันซ้ำได้ในวันเดียวกัน
            DB::table(self::TABLE)->where('user_id', $user->id)->update(['last_sent_on' => $row->last_sent_on ?? null]);

            throw $e;
        }

        if ($notification->exists) {
            $notification->update(['expires_at' => now()->addDays(self::EXPIRES_DAYS)]);
        }

        return true;
    }

    /**
     * ข้อความรายงาน (ไม่บันทึก ไม่ส่ง)
     *
     * @return array{title: string, message: string, shop_type: string}|null null = ไม่มีอะไรต้องบอกเช้านี้
     */
    public function build(User $user): ?array
    {
        $shops = $this->shops($user);
        $parts = [];
        $worth = false;
        $total = 0.0;

        foreach ($shops as $type => $shop) {
            $day = $this->advisor->yesterday($user, $shop);
            $waiting = $type === 'store' ? $this->waitingOnline((int) $user->id) : $this->waitingFresh((int) $shop->id);
            $pos = $type === 'store' ? $this->pos((int) $shop->id) : null;
            $posBills = (int) ($pos->bills ?? 0);
            $total += $day['net'] + (float) ($pos->total ?? 0);

            // ของหมดอย่างเดียวเตือนเฉพาะวันจันทร์ ไม่งั้นร้านได้ข้อความเดิมทุกเช้า
            $worth = $worth || $day['orders'] > 0 || $posBills > 0
                || ($waiting->latest !== null && Carbon::parse($waiting->latest)->gte(today()->subDays(self::WAITING_DAYS)))
                || (today()->isMonday() && ($day['out'] !== [] || $day['low'] !== []));

            $text = implode(' · ', array_filter([
                $day['orders'] > 0
                    ? "เมื่อวาน {$day['orders']} ออเดอร์ รายรับ ".$this->baht($day['net']).$this->compare($day['net'], $day['average'])
                    : 'เมื่อวานยังไม่มียอด'.($type === 'store' ? 'ออนไลน์' : 'ขาย'),
                $posBills > 0 ? "ขายหน้าร้าน {$posBills} บิล ".$this->baht((float) $pos->total) : null,
                (int) $waiting->total > 0 ? "ออเดอร์รอจัดการ {$waiting->total} รายการ" : null,
                $day['out'] !== [] ? 'ของหมดแล้ว ควรเติม: '.$this->names($day['out']) : null,
                $day['low'] !== [] ? 'ใกล้หมด: '.$this->names($day['low']) : null,
            ]));
            $parts[] = count($shops) > 1 ? ($type === 'store' ? 'ร้าน e-commerce: ' : 'ร้านตลาดไทยพร้อม: ').$text : $text;
        }

        return ! $worth ? null : [
            'title' => $total > 0 ? 'รายงานเช้า: เมื่อวานร้านขายได้ '.$this->baht($total) : 'รายงานเช้าของร้าน',
            'message' => implode(' | ', $parts),
            'shop_type' => (string) array_key_first($shops),
        ];
    }

    /**
     * ร้านที่เปิดขายอยู่ของคนนี้ (ร้านที่ถูกระงับ รออนุมัติ หรือเป็นร้านของแพลตฟอร์ม ไม่ต้องรายงาน)
     *
     * @return array{store?: VendorStore, fresh?: FreshMarketSeller}
     */
    private function shops(User $user): array
    {
        $store = VendorStore::currentFor($user);
        if ($store && ($store->isBlockedFromSelling() || $store->isPendingApproval() || $store->isPlatformStore() || $store->isAffiliateStore())) {
            $store = null;
        }

        return array_filter([
            'store' => $store,
            'fresh' => FreshMarketSeller::where('user_id', $user->id)->where('is_active', true)->where('is_suspended', false)->first(),
        ]);
    }

    /** @return object{total: int, latest: string|null} */
    private function waitingOnline(int $sellerId): object
    {
        return SellerOrderService::waitingToShip($sellerId)->toBase()
            ->selectRaw('COUNT(*) as total, MAX(orders.created_at) as latest')->first();
    }

    /**
     * ออเดอร์ที่ร้านยังต้องรับ ทำ หรือส่งต่อให้ไรเดอร์ (ออกจากร้านแล้วไม่นับ)
     *
     * @return object{total: int, latest: string|null}
     */
    private function waitingFresh(int $sellerId): object
    {
        return FreshMarketOrder::where('seller_id', $sellerId)
            ->whereIn('order_status', [
                FreshMarketOrder::STATUS_PENDING, FreshMarketOrder::STATUS_ACCEPTED,
                FreshMarketOrder::STATUS_PREPARING, FreshMarketOrder::STATUS_READY,
            ])
            ->toBase()->selectRaw('COUNT(*) as total, MAX(created_at) as latest')->first();
    }

    private function pos(int $storeId): object
    {
        return DB::table('pos_transactions')
            ->where('store_id', $storeId)
            ->whereNull('deleted_at')
            ->where('status', 'completed')
            ->where('transaction_date', '>=', today()->subDay())
            ->where('transaction_date', '<', today())
            ->selectRaw('COUNT(*) as bills, COALESCE(SUM(total_amount), 0) as total')
            ->first();
    }

    /** @param  array<int, string>  $names */
    private function names(array $names): string
    {
        $more = count($names) - self::MAX_NAMES;

        return implode(', ', array_slice($names, 0, self::MAX_NAMES)).($more > 0 ? " และอีก {$more} รายการ" : '');
    }

    /** เทียบกับรายรับเฉลี่ยต่อวันของสัปดาห์ก่อนหน้า (ต่างกันไม่ถึง 10% ถือว่าใกล้เคียง) */
    private function compare(float $net, float $average): string
    {
        return $average <= 0 ? '' : match (true) {
            $net >= $average * 1.1 => ' (สูงกว่าค่าเฉลี่ย วันละ '.$this->baht($average).')',
            $net <= $average * 0.9 => ' (ต่ำกว่าค่าเฉลี่ย วันละ '.$this->baht($average).')',
            default => ' (ใกล้เคียงค่าเฉลี่ย)',
        };
    }

    private function baht(float $amount): string
    {
        return number_format($amount, floor($amount) === $amount ? 0 : 2).' บาท';
    }
}
