<?php

namespace App\Services;

use App\Models\FreshMarketGpSplitPayout;
use App\Models\FreshMarketOrder;
use App\Models\GpSplitPayout;
use App\Models\MlmMember;
use App\Models\Order;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Support\TransactionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * แบ่งค่า GP ของออเดอร์ที่ส่งสำเร็จ (เจ้าของสั่ง 2026-12-16)
 *
 * GP คือเงินที่ร้านจ่าย (ซ่อนอยู่ในราคาสินค้า ลูกค้าไม่เห็น) — ตอนแบ่งเงินออเดอร์ GP ทั้งก้อนเข้ากระเป๋า fee
 * เมื่อออเดอร์ส่งสำเร็จ (ลูกค้ารับของ / ไรเดอร์สแกนปิดงาน → orders.status = delivered|completed) แบ่ง GP เป็น:
 *  - แพลตฟอร์ม 20% → อยู่ในกระเป๋า fee ต่อ
 *  - CEO 10% → กระเป๋าเงินของผู้ใช้ที่ตั้งไว้ (gp_split.ceo_user_id)
 *  - คีย์แมน/ผู้จัดการเขต 20% → ทั้งก้อนให้ผู้ดูแลเขตของร้านที่เกิดออเดอร์คนเดียว (เจ้าของสั่ง 2026-12-23 — OrderZoneService)
 *    ต้องอยู่ในรายชื่อที่แอดมินอนุมัติ และดูแลเขตนั้นอยู่ ณ วันที่สั่งซื้อ · เดิมหารเท่ากันทุกคนโดยไม่ดูเขต
 *  - ค่าบริหารสายงาน 50% → ผังผู้บริหาร (เฉพาะสมาชิกนักธุรกิจ ไม่เกิน 20 ชั้น — ManagementTreeService)
 *    สัดส่วนต่อชั้นตั้งที่ gp_split.management_levels (หารด้วยผลรวม → ทุกชั้นมีคน = จ่ายครบก้อน 50%
 *    แยกจากผังบริโภคที่คิดจาก PV)
 * เงินที่ไม่มีผู้รับ (ไม่ได้ตั้ง CEO, เขตไม่มีผู้ดูแล, ชั้นไม่มีคน) → คืนแพลตฟอร์มโดยย้ายไปกระเป๋ากลาง (gp_central)
 *
 * ⏳ จังหวะแบ่ง (เจ้าของตัดสิน 2026-12-19 ข้อ 1): แบ่งหลังพ้นระยะคืนสินค้า "เหมือนเงินร้าน"
 *    = เงื่อนไขเดียวกับ SellerPayoutService::isOrderReleasable (ส่งถึง + ครบวันพักเงิน / ส่งมอบด้วยไรเดอร์สำเร็จ /
 *    รับที่ร้านแล้ว / COD ของไรเดอร์นำส่งเงินแล้ว) — ยังอยู่ในระยะคืนสินค้า = ยังไม่แบ่ง ให้ cron gp:split-pending ตามแบ่งทีหลัง
 *    ผลคือคืนสินค้าในระยะนี้ไม่ต้องตามดึง GP คืนจากผู้รับ (คนได้ GP ได้ช้าลงเท่าวันพักเงินร้าน)
 *
 * กันจ่ายเกิน: คิดเป็นสตางค์ (จำนวนเต็ม) ทุกส่วนปัดลง เศษตกแพลตฟอร์ม → ผลรวมทุกก้อน = GP พอดีเสมอ
 * กันจ่ายซ้ำ: lock แถวออเดอร์ + มีแถว gp_split_payouts ของออเดอร์แล้ว = ข้าม
 *    + (2026-12-18) แถวหัว gp_split_orders (order_id unique) ใส่ก่อนแบ่งใน transaction เดียวกัน — ชน = แบ่งไปแล้ว
 * cron ตามเก็บ (processPending): ออเดอร์ที่แบ่งล้มบันทึกใน gp_split_attempts แล้วหน่วงการลองใหม่ ไม่ให้ค้างหัวคิว
 */
class GpSplitService
{
    public const KEY_ENABLED = 'gp_split.enabled';

    public const KEY_PLATFORM_PERCENT = 'gp_split.platform_percent';

    public const KEY_CEO_PERCENT = 'gp_split.ceo_percent';

    public const KEY_CEO_USER_ID = 'gp_split.ceo_user_id';

    public const KEY_KEYMEN_PERCENT = 'gp_split.keymen_percent';

    public const KEY_KEYMEN_USER_IDS = 'gp_split.keymen_user_ids';

    public const KEY_MANAGEMENT_PERCENT = 'gp_split.management_percent';

    public const KEY_MANAGEMENT_LEVELS = 'gp_split.management_levels';

    public const DEFAULT_PLATFORM_PERCENT = 20.0;

    public const DEFAULT_CEO_PERCENT = 10.0;

    public const DEFAULT_KEYMEN_PERCENT = 20.0;

    public const DEFAULT_MANAGEMENT_PERCENT = 50.0;

    /** ผังบริหารสายงานลึกได้ไม่เกิน 20 ชั้น */
    public const MAX_LEVELS = 20;

    /**
     * สัดส่วนต่อชั้นค่าเริ่มต้น 20 ชั้น (เจ้าของสั่ง 2026-12-17 "ปรับผังผู้บริหาร ลึก 20 ชั้น")
     *
     * รวมกัน = 100 จึงอ่านตรง ๆ ได้ว่าเป็น "% ของก้อนค่าบริหารสายงาน" · ชั้นละ % ของ GP = ค่านี้ × 50%
     * ชั้น 1 = 16 · 2 = 11 · 3 = 8 · 4 = 7 · 5 = 6 · 6–7 = 5 · 8–10 = 4 · 11–20 = 3
     * ไม่จ่ายเกิน: ระบบหารด้วยผลรวมเสมอ ทั้ง 20 ชั้นมีคน = จ่ายครบก้อนพอดี · ชั้นที่ไม่มีคน → กระเป๋ากลาง
     */
    public const DEFAULT_MANAGEMENT_WEIGHTS = [16, 11, 8, 7, 6, 5, 5, 4, 4, 4, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3];

    /** ตารางชั้นเก่า 5 ชั้น (5/3/2/1/1) ที่ migration แรกตั้งไว้ — ใช้ตรวจว่ายังไม่มีใครแก้เองก่อนอัปเป็น 20 ชั้น */
    public const LEGACY_MANAGEMENT_WEIGHTS = [5, 3, 2, 1, 1];

    public const CENTRAL_WALLET_SLUG = 'gp_central';

    /** cron แบ่งออเดอร์ล้มครบกี่ครั้งแล้วเริ่มหน่วง (หน่วง = จำนวนครั้ง × 1 ชั่วโมง) */
    public const ATTEMPT_BACKOFF_AFTER = 5;

    /** sub_type ของรายการในกระเป๋าแพลตฟอร์ม */
    public const SUB_PAYOUT = 'gp_split_payout';

    public const SUB_TO_CENTRAL = 'gp_split_to_central';

    public const SUB_CENTRAL_IN = 'gp_split_unallocated';

    public const SUB_CLAWBACK = 'gp_split_clawback';

    /**
     * 🥬 (เจ้าของตัดสิน 2026-12-19 ข้อ 3) แบ่ง GP ตลาดไทยพร้อมเฉพาะออเดอร์ที่ปิดตั้งแต่วันที่นี้ (migration ตั้งให้ตอนเปิดใช้)
     *    ไม่ย้อนจ่ายออเดอร์เก่าก่อนเปิดใช้ · ไม่มีค่าตั้ง = ไม่แบ่ง GP ตลาดไทยพร้อม
     */
    public const KEY_FRESH_MARKET_SINCE = 'gp_split.fresh_market_since';

    /** sub_type GP ตลาดไทยพร้อม / แคชแบ็ค / ค่าแนะนำเพื่อน (ค่าเดียวกับ FreshMarketService::PLATFORM_*) */
    private const FRESH_GP = 'fresh_market_gp';

    private const FRESH_CASHBACK = 'fresh_market_cashback';

    private const FRESH_REFERRAL = 'fresh_market_referral';

    public function __construct(
        private readonly WalletService $wallets,
        private readonly ManagementTreeService $tree,
        private readonly ?SellerPayoutService $payouts = null,
        private readonly ?OrderZoneService $zones = null,
    ) {}

    /**
     * ตัวหาเขตของออเดอร์และผู้ดูแลเขต (กองคีย์แมน)
     */
    private function zones(): OrderZoneService
    {
        return $this->zones ?? app(OrderZoneService::class);
    }

    /**
     * ตัวตัดสินว่าพ้นระยะคืนสินค้าแล้วหรือยัง (กติกาเดียวกับการปล่อยเงินร้าน)
     */
    private function payouts(): SellerPayoutService
    {
        return $this->payouts ?? app(SellerPayoutService::class);
    }

    // =====================================================================
    // ค่าตั้ง
    // =====================================================================

    /**
     * ค่าตั้งปัจจุบันที่ทำความสะอาดแล้ว
     *
     * @return array{enabled: bool, platform_percent: float, ceo_percent: float, ceo_user_id: ?int, keymen_percent: float, keymen_user_ids: array<int, int>, management_percent: float, management_levels: array<int, array{level: int, percentage: float}>}
     */
    public function config(): array
    {
        $ceo = Setting::get(self::KEY_CEO_USER_ID);

        return [
            'enabled' => filter_var(Setting::get(self::KEY_ENABLED, true), FILTER_VALIDATE_BOOLEAN),
            'platform_percent' => $this->pct(Setting::get(self::KEY_PLATFORM_PERCENT, self::DEFAULT_PLATFORM_PERCENT)),
            'ceo_percent' => $this->pct(Setting::get(self::KEY_CEO_PERCENT, self::DEFAULT_CEO_PERCENT)),
            'ceo_user_id' => is_numeric($ceo) && (int) $ceo > 0 ? (int) $ceo : null,
            'keymen_percent' => $this->pct(Setting::get(self::KEY_KEYMEN_PERCENT, self::DEFAULT_KEYMEN_PERCENT)),
            'keymen_user_ids' => self::normalizeUserIds(Setting::get(self::KEY_KEYMEN_USER_IDS, [])),
            'management_percent' => $this->pct(Setting::get(self::KEY_MANAGEMENT_PERCENT, self::DEFAULT_MANAGEMENT_PERCENT)),
            // ยังไม่เคยตั้ง → ใช้ค่าเริ่มต้น 20 ชั้น (ตั้งเป็นตารางว่างเอง = ทั้งก้อนเข้ากระเป๋ากลาง)
            'management_levels' => self::normalizeLevels(Setting::get(self::KEY_MANAGEMENT_LEVELS, self::defaultLevels())),
        ];
    }

    /**
     * ตรวจค่าตั้ง — คืนรายการข้อความผิดพลาดภาษาไทย (ว่าง = ใช้ได้)
     *
     * @param  array<string, mixed>  $c  รูปแบบเดียวกับ config()
     * @return array<int, string>
     */
    public static function validateConfig(array $c): array
    {
        $errors = [];
        $sum = round((float) $c['platform_percent'] + (float) $c['ceo_percent'] + (float) $c['keymen_percent'] + (float) $c['management_percent'], 4);
        if (abs($sum - 100.0) > 0.0001) {
            $errors[] = 'ส่วนแบ่ง แพลตฟอร์ม + CEO + คีย์แมน + ค่าบริหารสายงาน ต้องรวมกันได้ 100% (ตอนนี้ '.self::fmt($sum).'%)';
        }

        $levels = (array) $c['management_levels'];
        if (count($levels) > self::MAX_LEVELS) {
            $errors[] = 'ผังบริหารสายงานตั้งได้ไม่เกิน '.self::MAX_LEVELS.' ชั้น';
        }
        // % ต่อชั้นเป็นสัดส่วน (ระบบหารด้วยผลรวมเอง) จึงไม่จ่ายเกินก้อนไม่ว่ารวมเท่าไร
        if ($levels !== [] && array_sum(array_column($levels, 'percentage')) <= 0) {
            $errors[] = 'ผังบริหารสายงานต้องมีอย่างน้อย 1 ชั้นที่มากกว่า 0';
        }

        return $errors;
    }

    /**
     * ทำความสะอาดรายการ user id (ตัดซ้ำ/ค่าผิด)
     *
     * @return array<int, int>
     */
    public static function normalizeUserIds(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : preg_split('/[\s,]+/', $raw);
        }

        $ids = [];
        foreach ((array) $raw as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    /**
     * ตารางชั้นค่าเริ่มต้น 20 ชั้นในรูป [{level, percentage}]
     *
     * @return array<int, array{level: int, percentage: float}>
     */
    public static function defaultLevels(): array
    {
        return self::weightsToLevels(self::DEFAULT_MANAGEMENT_WEIGHTS);
    }

    /**
     * แปลงรายการสัดส่วน [w1, w2, …] เป็น [{level, percentage}]
     *
     * @param  array<int, int|float>  $weights
     * @return array<int, array{level: int, percentage: float}>
     */
    public static function weightsToLevels(array $weights): array
    {
        $out = [];
        foreach (array_values($weights) as $i => $w) {
            $out[] = ['level' => $i + 1, 'percentage' => (float) $w];
        }

        return $out;
    }

    /**
     * ทำความสะอาดตาราง % ต่อชั้น: เรียงชั้น 1..N ต่อเนื่อง ไม่เกิน 20 ชั้น ค่าติดลบ = 0
     *
     * @return array<int, array{level: int, percentage: float}>
     */
    public static function normalizeLevels(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        $byLevel = [];
        foreach ((array) $raw as $i => $row) {
            if (is_array($row)) {
                $level = isset($row['level']) && is_numeric($row['level']) ? (int) $row['level'] : ((int) $i + 1);
                $pct = $row['percentage'] ?? 0;
            } else {
                $level = (int) $i + 1;
                $pct = $row;
            }
            if ($level < 1 || $level > self::MAX_LEVELS) {
                continue;
            }
            $byLevel[$level] = round(max(0.0, min(100.0, is_numeric($pct) ? (float) $pct : 0.0)), 4);
        }

        ksort($byLevel);
        $out = [];
        foreach ($byLevel as $level => $pct) {
            $out[] = ['level' => $level, 'percentage' => $pct];
        }

        return $out;
    }

    // =====================================================================
    // แบ่งเงิน
    // =====================================================================

    /**
     * แบ่ง GP ของออเดอร์ (idempotent) — เรียกได้ซ้ำ/พร้อมกัน แบ่งครั้งเดียว
     *
     * @return array{order_id: int, status: string, gp?: float, shares?: array<int, array<string, mixed>>}
     */
    public function splitOrder(Order $order): array
    {
        $result = ['order_id' => (int) $order->id, 'status' => 'skipped'];

        $config = $this->config();
        if (! $config['enabled']) {
            return $result + ['reason' => 'disabled'];
        }

        return DB::transaction(function () use ($order, $config, $result) {
            /** @var Order|null $locked */
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked) {
                return $result + ['reason' => 'order_missing'];
            }
            // ⏳ ข้อ 1 (2026-12-19): ยังอยู่ในระยะคืนสินค้า (เงินร้านยังไม่ปล่อย) → ยังไม่แบ่ง ไม่บันทึกอะไร ให้ cron ตามแบ่งทีหลัง
            // 📦 (2026-12-22) ใช้เงื่อนไขเดียวกับเงินร้านล้วน ๆ: พัสดุที่ร้านไม่เคยกด "ส่งถึง" และสินค้าดิจิทัล ร้านได้เงินไปแล้ว
            //    แต่เดิมตรงนี้บังคับสถานะ delivered/completed → ส่วนแบ่ง GP ของออเดอร์พวกนี้ไม่เคยถูกแบ่งเลย
            if ($locked->payment_status !== 'paid' || ! $this->payouts()->isOrderReleasable($locked)) {
                $delivered = $locked->payment_status === 'paid' && in_array($locked->status, SellerPayoutService::DELIVERED_STATUSES, true);

                return $result + ['reason' => $delivered ? 'in_return_window' : 'not_completed'];
            }
            // แถวออเดอร์ถูกล็อกแล้ว → การแบ่งออเดอร์เดียวกันเข้าคิวที่ล็อกนี้ · ไม่ล็อกแถวแบ่ง GP ตรงนี้
            //    (ไม่เจอแถว = InnoDB ล็อกช่องว่างท้าย index → สองออเดอร์ใหม่พร้อมกัน insert ชนกันเป็น deadlock)
            if (GpSplitPayout::where('order_id', $locked->id)->exists()) {
                return $result + ['reason' => 'already_split'];
            }

            $gp = $this->collectedGp((int) $locked->id);
            if ($gp <= 0) {
                // ยังไม่ได้แบ่งเงินออเดอร์ (ไม่มี GP เข้ากระเป๋า) หรือ GP 0% (เดือนฟรีของร้านใหม่/แคมเปญ/ร้านทางการ) — ไม่บันทึก ให้ลองใหม่ได้
                return $result + ['reason' => 'no_gp'];
            }

            $errors = self::validateConfig($config);
            if ($errors !== []) {
                Log::warning('GpSplit: invalid config, order not split', ['order_id' => $locked->id, 'errors' => $errors]);

                return $result + ['reason' => 'invalid_config', 'errors' => $errors];
            }

            // กันซ้ำระดับฐานข้อมูล: แถวหัวของออเดอร์ (order_id unique) — ใส่ไม่ได้ = มีคนแบ่งไปแล้ว
            //    (unique ของ gp_split_payouts มี user_id ที่เป็น NULL ในแถวแพลตฟอร์ม/กระเป๋ากลาง จึงกันซ้ำไม่ได้เอง)
            //    insertOrIgnore ไม่โยน error → transaction ไม่พัง · ล้มทีหลัง = rollback แถวหัวไปด้วย
            $zone = $this->zones()->forOrder($locked, $config['keymen_user_ids']);
            $plan = $this->plan($locked, $gp, $config, $zone);
            if (DB::table('gp_split_orders')->insertOrIgnore(['order_id' => (int) $locked->id, 'created_at' => now()] + $this->zoneLedger($gp, $config, $zone, $plan)) === 0) {
                return $result + ['reason' => 'already_split'];
            }

            $this->execute($locked, $gp, $plan);

            Log::info('GpSplit: order split', ['order_id' => $locked->id, 'gp' => $gp]);

            return ['order_id' => (int) $locked->id, 'status' => 'split', 'gp' => $gp, 'shares' => $plan];
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * แผนการแบ่ง (ยังไม่ย้ายเงิน) — คิดเป็นสตางค์ ปัดลง เศษตกแพลตฟอร์ม
     *
     * @param  array<string, mixed>  $config
     * @param  array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}|null  $zone  null = หาเขตจากออเดอร์ให้
     * @return array<int, array{role: string, level: int, user_id: ?int, mlm_member_id: ?int, percentage: float, amount: float, status: string, note: ?string}>
     */
    public function plan(Order $order, float $gp, array $config, ?array $zone = null): array
    {
        return $this->planForBuyer(
            $order->user_id ? (int) $order->user_id : null,
            $gp,
            $config,
            $zone ?? $this->zones()->forOrder($order, $config['keymen_user_ids'])
        );
    }

    /**
     * ส่วนแบ่งเป็นสตางค์ ปัดลง
     */
    private static function shareCents(float $percent, int $cents): int
    {
        return (int) floor($cents * $percent / 100 + 1e-9);
    }

    /**
     * ก้อนคีย์แมนของออเดอร์นี้ จำไว้กับอำเภอที่แถวหัว — ใช้รวมยอดรายอำเภอ (KeymanZoneReport)
     *
     * แถวกระเป๋ากลางรวมหลายก้อนไว้ด้วยกัน จึงแยกจากแถวจ่ายเงินไม่ได้ว่ากองคีย์แมนของอำเภอไหนเข้ากระเป๋ากลางเท่าไร
     *
     * @param  array<string, mixed>  $config
     * @param  array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}  $zone
     * @param  array<int, array<string, mixed>>  $plan
     * @return array{zone_amp_code: ?string, zone_user_id: ?int, zone_gp: float, zone_amount: float}
     */
    private function zoneLedger(float $gp, array $config, array $zone, array $plan): array
    {
        $paid = collect($plan)->firstWhere('role', GpSplitPayout::ROLE_KEYMAN);

        return [
            'zone_amp_code' => $zone['amp_code'],
            'zone_user_id' => $paid['user_id'] ?? null,
            'zone_gp' => $gp,
            'zone_amount' => self::shareCents((float) $config['keymen_percent'], (int) round($gp * 100)) / 100,
        ];
    }

    /**
     * แผนการแบ่งตามผู้ซื้อ (สายงาน) และเขตของร้าน (กองคีย์แมน) — ใช้ร่วมกันระหว่างออเดอร์ร้านค้าและออเดอร์ตลาดไทยพร้อม
     *
     * @param  array<string, mixed>  $config
     * @param  array{amp_code: ?string, label: ?string, user_id: ?int, problem: ?string}  $zone  จาก OrderZoneService
     * @return array<int, array{role: string, level: int, user_id: ?int, mlm_member_id: ?int, percentage: float, amount: float, status: string, note: ?string}>
     */
    public function planForBuyer(?int $buyerUserId, float $gp, array $config, array $zone): array
    {
        $cents = (int) round($gp * 100);
        $share = self::shareCents(...);

        $ceoCents = $share($config['ceo_percent'], $cents);
        $keymenCents = $share($config['keymen_percent'], $cents);
        $mgmtCents = $share($config['management_percent'], $cents);
        $platformCents = $cents - $ceoCents - $keymenCents - $mgmtCents;

        $rows = [];
        $central = 0;
        $centralNotes = [];

        // CEO
        $ceo = $config['ceo_user_id'] !== null ? User::find($config['ceo_user_id']) : null;
        if ($ceoCents > 0) {
            if ($ceo && $this->canReceive((int) $ceo->id)) {
                $rows[] = $this->row(GpSplitPayout::ROLE_CEO, 0, (int) $ceo->id, null, $config['ceo_percent'], $ceoCents);
            } else {
                $central += $ceoCents;
                $centralNotes[] = $ceo ? 'บัญชี/กระเป๋า CEO ถูกระงับ' : 'ยังไม่ได้ตั้ง CEO';
            }
        }

        // คีย์แมน/ผู้จัดการเขต — ทั้งก้อนให้ผู้ดูแลเขตของร้านที่เกิดออเดอร์ (เจ้าของสั่ง 2026-12-23)
        // ไม่มีผู้ดูแล / ยังไม่อนุมัติ / ไม่รู้เขตของร้าน → กระเป๋ากลาง ไม่ยกให้คีย์แมนเขตอื่น
        if ($keymenCents > 0) {
            if ($zone['user_id'] !== null && $this->canReceive($zone['user_id'])) {
                $rows[] = $this->row(GpSplitPayout::ROLE_KEYMAN, 0, $zone['user_id'], null, $config['keymen_percent'], $keymenCents, GpSplitPayout::STATUS_PAID, $zone['label']);
            } else {
                $central += $keymenCents;
                $centralNotes[] = $zone['problem'] ?? 'บัญชี/กระเป๋าผู้ดูแลเขตถูกระงับ ('.$zone['label'].')';
            }
        }

        // ค่าบริหารสายงาน — ไล่ผังผู้บริหาร (เฉพาะนักธุรกิจ) เหนือผู้ซื้อขึ้นไปตามชั้นที่ตั้งไว้
        if ($mgmtCents > 0) {
            $paidMgmt = 0;
            $member = $buyerUserId ? MlmMember::where('user_id', $buyerUserId)->first() : null;
            // 🧭 (2026-12-17 เจ้าของสั่ง แยกผังผู้บริโภค/ผังผู้บริหาร) ชั้นที่ N = นักธุรกิจคนที่ N เหนือผู้ซื้อ
            //    ผู้ซื้อเป็นนักธุรกิจ → ชั้น 1 = แม่ในผังผู้บริหาร · ผู้ซื้อเป็นผู้บริโภค → ชั้น 1 = นักธุรกิจคนแรก
            //    บนสายผู้แนะนำจริง แล้วไล่ต่อตามแม่ในผังผู้บริหาร · ผู้บริโภคไม่นับชั้น (ManagementTreeService::uplineChain)
            // นับตามเลขชั้น ไม่ใช่ลำดับในตาราง (Fix 2026-12-16: ตารางที่ข้ามชั้น [1, 3] → ชั้น 3 = คนที่ 3)
            // กันจ่ายซ้ำคนเดิม: สายวน → uplineChain หยุดที่จุดวน (ชั้นที่เหลือไม่มีคน เงินเข้ากระเป๋ากลาง)
            //    และผู้ใช้คนเดียวรับได้ชั้นเดียวต่อออเดอร์ (กันสมาชิกสองแถวที่เป็นผู้ใช้คนเดียวกัน / ผู้ซื้อเอง)
            $chain = $member ? $this->tree->uplineChain($member, self::MAX_LEVELS) : [];
            $paidUsers = $buyerUserId ? [$buyerUserId => true] : [];
            // % ต่อชั้นคือ "สัดส่วน" ของก้อนค่าบริหารสายงาน (หารด้วยผลรวม) → ทุกชั้นมีคน = จ่ายครบก้อน
            // เข้ากระเป๋ากลางเฉพาะชั้นที่ไม่มีคน + เศษสตางค์ (เจ้าของสั่ง ข้อ 3)
            $weightSum = array_sum(array_column($config['management_levels'], 'percentage'));

            foreach ($config['management_levels'] as $levelRow) {
                $level = (int) $levelRow['level'];
                $upline = $chain[$level] ?? null;
                if ($upline && isset($paidUsers[(int) $upline->user_id])) {
                    $upline = null; // ผู้ใช้คนนี้ได้ไปแล้วในออเดอร์นี้ (หรือเป็นผู้ซื้อเอง) → ส่วนนี้เข้ากระเป๋ากลาง
                }

                $levelCents = $weightSum > 0
                    ? (int) floor($mgmtCents * (float) $levelRow['percentage'] / $weightSum + 1e-9)
                    : 0;
                if ($levelCents <= 0) {
                    continue;
                }

                if ($upline && $upline->status === 'active' && $upline->user_id && $this->canReceive((int) $upline->user_id)) {
                    $rows[] = $this->row(GpSplitPayout::ROLE_MANAGEMENT, $level, (int) $upline->user_id, (int) $upline->id, (float) $levelRow['percentage'], $levelCents);
                    $paidMgmt += $levelCents;
                    $paidUsers[(int) $upline->user_id] = true;
                }
            }

            $mgmtLeft = $mgmtCents - $paidMgmt;
            if ($mgmtLeft > 0) {
                $central += $mgmtLeft;
                $centralNotes[] = 'ค่าบริหารสายงานที่ไม่มีผู้รับ';
            }
        }

        array_unshift($rows, $this->row(GpSplitPayout::ROLE_PLATFORM, 0, null, null, $config['platform_percent'], $platformCents, GpSplitPayout::STATUS_RETAINED));
        if ($central > 0) {
            $rows[] = $this->row(GpSplitPayout::ROLE_CENTRAL, 0, null, null, 0.0, $central, GpSplitPayout::STATUS_CENTRAL, implode(' · ', $centralNotes));
        }

        return $rows;
    }

    /**
     * ผู้รับเงินได้จริงไหม — ผู้ใช้ยังอยู่ (ไม่ถูกลบ) และกระเป๋าไม่ถูกระงับ
     *
     * 🐛 Fix 2026-12-16: เดิมเช็คแค่ว่ามี user → ผู้รับที่ถูกลบ/กระเป๋าถูกระงับทำ deposit ล้ม
     * ทั้งออเดอร์ rollback แล้ว cron ลองซ้ำทุก 10 นาทีไม่จบ (ทั้งผังบริหารของสายนั้นไม่ได้เงินเลย)
     * ล็อกชั่วคราว (locked_until) ไม่นับ — เดี๋ยวก็ปลด รอ cron แบ่งรอบถัดไป
     * 🐛 Fix 2026-12-18: ผู้ใช้ที่ถูกระงับบัญชี (users.blocked_at — User::isSuspended()) ไม่รับเงิน → ส่วนนั้นเข้ากระเป๋ากลาง
     */
    private function canReceive(int $userId): bool
    {
        if (! User::whereKey($userId)->whereNull('blocked_at')->exists()) {
            return false;
        }

        $walletStatus = Wallet::personal()->where('user_id', $userId)->value('status');

        return $walletStatus === null || $walletStatus === 'active';
    }

    /**
     * ย้ายเงินตามแผน + บันทึกแถว (อยู่ใน transaction ของ splitOrder)
     *
     * @param  array<int, array<string, mixed>>  $plan
     */
    private function execute(Order $order, float $gp, array $plan): void
    {
        $this->executeShares('Order', Order::class, (int) $order->id, (string) $order->order_number, 'ออเดอร์', $gp, $plan,
            fn (array $attrs) => GpSplitPayout::create(['order_id' => $order->id] + $attrs));
    }

    /**
     * ย้ายเงินตามแผน + บันทึกแถวผ่าน $saveRow — ใช้ร่วมกันระหว่างออเดอร์ร้านค้าและตลาดไทยพร้อม
     *
     * @param  string  $platformSource  source_type ของรายการกระเป๋าแพลตฟอร์ม
     * @param  string  $walletSource  reference_type ของรายการกระเป๋าผู้รับ
     * @param  array<int, array<string, mixed>>  $plan
     * @param  callable(array<string, mixed>): mixed  $saveRow
     */
    private function executeShares(string $platformSource, string $walletSource, int $sourceId, string $orderNumber, string $orderLabel, float $gp, array $plan, callable $saveRow): void
    {
        $fee = PlatformWallet::getFeeWallet();
        $meta = ['order_number' => $orderNumber, 'gp_amount' => $gp];

        foreach ($plan as $share) {
            $amount = (float) $share['amount'];
            $walletTxId = null;

            if ($share['status'] === GpSplitPayout::STATUS_PAID && $amount > 0) {
                $user = User::find($share['user_id']);
                $fee->deductFunds($amount, self::SUB_PAYOUT, $platformSource, $sourceId, $meta + ['role' => $share['role'], 'level' => $share['level'], 'user_id' => $share['user_id']]);

                $wallet = $this->wallets->getOrCreateWallet($user);
                $tx = $this->wallets->deposit(
                    $wallet,
                    $amount,
                    $this->walletDescription($share, $orderNumber, $orderLabel),
                    $walletSource,
                    $sourceId,
                    $meta + ['gp_split_role' => $share['role'], 'level' => $share['level']],
                    'commission'
                );
                $walletTxId = $tx->id;

                // มีหนี้ค้าง → หักจากเงินที่เพิ่งเข้า (เหมือนคอม MLM)
                try {
                    (new DebtCollectionService)->collectFromWalletIncome((int) $user->id, $amount, $walletSource, $sourceId, 'ส่วนแบ่ง GP '.$orderLabel.' #'.$orderNumber);
                } catch (\Throwable $e) {
                    // ชนล็อก (deadlock) = MySQL ย้อนทั้ง transaction แล้ว → ห้ามไปต่อ ให้เริ่มใหม่ทั้งก้อน
                    TransactionGuard::rethrowIfAborted($e);

                    Log::warning('GpSplit: debt collection failed', ['source' => $walletSource, 'order_id' => $sourceId, 'user_id' => $user->id, 'error' => $e->getMessage()]);
                }
            } elseif ($share['status'] === GpSplitPayout::STATUS_CENTRAL && $amount > 0) {
                $fee->deductFunds($amount, self::SUB_TO_CENTRAL, $platformSource, $sourceId, $meta);
                self::centralWallet()->addFunds($amount, self::SUB_CENTRAL_IN, $platformSource, $sourceId, $meta + ['note' => $share['note']]);
            }

            $saveRow([
                'role' => $share['role'],
                'level' => $share['level'],
                'user_id' => $share['user_id'],
                'mlm_member_id' => $share['mlm_member_id'],
                'percentage' => $share['percentage'],
                'gp_amount' => $gp,
                'amount' => $amount,
                'status' => $share['status'],
                'note' => $share['note'] !== null ? mb_substr($share['note'], 0, 255) : null,
                'wallet_transaction_id' => $walletTxId,
            ]);
        }
    }

    /**
     * ดึงส่วนแบ่ง GP คืนเมื่อออเดอร์ถูกคืนเงิน (เรียกจาก RefundService ก่อนย้อนกระเป๋า fee)
     *
     * เงินผู้รับ → หักจากกระเป๋า (ไม่พอ = หนี้) แล้วคืนเข้ากระเป๋า fee · กระเป๋ากลาง → ย้ายกลับกระเป๋า fee
     * หลังจากนั้น RefundService ย้อน order_fee ทั้งก้อนออกจากกระเป๋า fee ตามปกติ
     *
     * @param  callable(int $userId, float $amount, GpSplitPayout $row): float  $recover  หักเงินผู้ใช้ คืนยอดที่หักได้จริง
     *                                                                                    🐛 Fix 2026-12-18: กระเป๋ากลางมีไม่พอดึงคืน → บันทึกยอดที่ขาด (central_shortfall) ในรายงานและหมายเหตุของแถว
     *                                                                                    ไม่ให้แถวขึ้น "ดึงคืนแล้ว" เงียบๆ ทั้งที่ดึงได้ไม่ครบ
     * @return array{recovered: float, central_returned: float, central_shortfall: float, rows: int}
     */
    public function reverseOrder(Order $order, callable $recover): array
    {
        $report = ['recovered' => 0.0, 'central_returned' => 0.0, 'central_shortfall' => 0.0, 'rows' => 0];
        $rows = GpSplitPayout::where('order_id', $order->id)
            ->whereIn('status', [GpSplitPayout::STATUS_PAID, GpSplitPayout::STATUS_CENTRAL])
            ->lockForUpdate()
            ->get();

        if ($rows->isEmpty()) {
            return $report;
        }

        $fee = PlatformWallet::getFeeWallet();
        $meta = ['order_number' => $order->order_number];

        foreach ($rows as $row) {
            $amount = round((float) $row->amount, 2);
            $note = $row->note;

            if ($row->status === GpSplitPayout::STATUS_CENTRAL && $amount > 0) {
                $central = self::centralWallet();
                $take = round(max(0.0, min($amount, (float) $central->fresh()->balance)), 2);
                if ($take > 0) {
                    $central->deductFunds($take, self::SUB_CLAWBACK, 'Order', (int) $order->id, $meta);
                    $fee->addFunds($take, self::SUB_CLAWBACK, 'Order', (int) $order->id, $meta + ['from' => 'central']);
                    $report['central_returned'] += $take;
                }
                $short = round($amount - $take, 2);
                if ($short > 0) {
                    $report['central_shortfall'] += $short;
                    $msg = 'ดึงคืนจากกระเป๋ากลางขาด ฿'.number_format($short, 2);
                    // ข้อความขาดใส่ไว้หน้าสุด กันถูกตัดทิ้งเมื่อหมายเหตุเดิมยาว (คอลัมน์ 255 ตัว)
                    $note = mb_substr($note ? $msg.' · '.$note : $msg, 0, 255);
                    Log::warning('GpSplit: central wallet short on reversal', ['order_id' => $order->id, 'payout_id' => $row->id, 'shortfall' => $short]);
                }
            } elseif ($row->status === GpSplitPayout::STATUS_PAID && $amount > 0 && $row->user_id) {
                $got = round(max(0.0, (float) $recover((int) $row->user_id, $amount, $row)), 2);
                if ($got > 0) {
                    $fee->addFunds($got, self::SUB_CLAWBACK, 'Order', (int) $order->id, $meta + ['from_user_id' => $row->user_id, 'role' => $row->role]);
                    $report['recovered'] += $got;
                }
            }

            $row->update(['status' => GpSplitPayout::STATUS_REVERSED, 'reversed_at' => now(), 'note' => $note]);
            $report['rows']++;
        }

        // แถวแพลตฟอร์ม (retained) → ปิดเป็น reversed ด้วย (เงินออกไปพร้อม order_fee ตอน RefundService ย้อน)
        GpSplitPayout::where('order_id', $order->id)
            ->where('status', GpSplitPayout::STATUS_RETAINED)
            ->update(['status' => GpSplitPayout::STATUS_REVERSED, 'reversed_at' => now()]);
        DB::table('gp_split_orders')->where('order_id', $order->id)->update(['zone_reversed_at' => now()]);

        $report['recovered'] = round($report['recovered'], 2);
        $report['central_returned'] = round($report['central_returned'], 2);
        $report['central_shortfall'] = round($report['central_shortfall'], 2);

        return $report;
    }

    /**
     * ออเดอร์ที่ส่งสำเร็จแต่ยังไม่ได้แบ่ง GP (ให้ cron ตามเก็บ)
     *
     * 🐛 Fix 2026-12-18 (cron ค้าง): เดิมเรียง source_id ASC limit 100 ไม่จำว่าออเดอร์ไหนล้ม
     *    → ออเดอร์ที่ล้มซ้ำ ๆ กินหัวคิวทุกรอบ ออเดอร์ใหม่ไม่ได้แบ่ง
     *  - เอาเฉพาะรายการ order_fee ที่สำเร็จ (status completed) และยอด > 0
     *  - ล้ม → บันทึก gp_split_attempts (จำนวนครั้ง/ข้อผิดพลาดล่าสุด) · ล้มครบ ATTEMPT_BACKOFF_AFTER ครั้ง
     *    → หน่วง (จำนวนครั้ง × 1 ชั่วโมง) ก่อนลองใหม่
     *  - เรียงคนที่ล้มน้อยก่อน แล้วค่อยตาม source_id · แบ่งสำเร็จ/แบ่งไปแล้ว → ลบแถวที่ล้มออก
     *
     * 📦 (2026-12-22) $days นับจากเหตุการณ์ล่าสุดของออเดอร์ (จ่ายเงิน / ส่งพัสดุ / ส่งถึง) ไม่ใช่วันจ่ายเงินอย่างเดียว
     *    เดิมพัสดุที่ถึงช้ากว่า 60 วันหลังจ่ายเงิน หลุดช่วงค้นหาไปถาวร
     *    และยาวกว่าเวลาปล่อยเงินที่แอดมินตั้งเสมอ (ตั้งปล่อยพัสดุ 60 วัน + พักเงิน 7 วัน = เงินปล่อยวันที่ 67)
     *
     * @return int จำนวนออเดอร์ที่แบ่งสำเร็จ
     */
    public function processPending(int $limit = 100, int $days = 60): int
    {
        $done = 0;
        $holding = $this->payouts()->holdingDays();
        $autoRelease = $holding + $this->payouts()->shippedAutoReleaseDays();
        $deliveredBefore = now()->subDays($holding);
        $shippedBefore = now()->subDays($autoRelease);
        $since = now()->subDays(max($days, $autoRelease + 30));

        $orderIds = PlatformTransaction::query()
            ->leftJoin('gp_split_attempts', 'gp_split_attempts.order_id', '=', 'platform_transactions.source_id')
            ->where('platform_transactions.source_type', 'Order')
            ->where('platform_transactions.sub_type', 'order_fee')
            ->where('platform_transactions.type', 'income')
            ->where('platform_transactions.status', 'completed')
            ->where('platform_transactions.amount', '>', 0)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('gp_split_payouts')->whereColumn('gp_split_payouts.order_id', 'platform_transactions.source_id');
            })
            // กรองออเดอร์ที่ส่งสำเร็จ + ชำระแล้วก่อน limit — ไม่ให้ออเดอร์ที่ยังไม่ส่ง/คืนเงินแล้ว กินโควตาทุกรอบ
            // ⏳ ข้อ 1 (2026-12-19): และพ้นระยะคืนสินค้าแล้ว (ส่งถึงเกินวันพักเงินร้าน) หรือเป็นออเดอร์ที่ปล่อยเงินร้านได้ทันที
            //    (ส่งมอบด้วยไรเดอร์ / รับที่ร้าน) — ออเดอร์ที่ยังอยู่ในระยะคืนสินค้าไม่กินโควตารอบนี้ · ตัดสินจริงใน splitOrder
            // 📦 (2026-12-22) รวมพัสดุที่ส่งแล้วเกินกำหนดปล่อยเงินอัตโนมัติ และสินค้าดิจิทัลล้วน (กลุ่มเดียวกับ SellerPayoutService::eligibleQuery)
            ->whereExists(function ($q) use ($deliveredBefore, $shippedBefore, $since) {
                $q->select(DB::raw(1))->from('orders')
                    ->whereColumn('orders.id', 'platform_transactions.source_id')
                    ->where('orders.payment_status', 'paid')
                    ->where(function ($w) use ($since) {
                        $w->where('platform_transactions.created_at', '>=', $since)
                            ->orWhere('orders.shipped_at', '>=', $since)
                            ->orWhere('orders.delivered_at', '>=', $since);
                    })
                    ->where(function ($w) use ($deliveredBefore, $shippedBefore) {
                        $w->where(function ($d) use ($deliveredBefore) {
                            $d->whereIn('orders.status', SellerPayoutService::DELIVERED_STATUSES)
                                ->where(function ($x) use ($deliveredBefore) {
                                    $x->whereRaw('COALESCE(orders.delivered_at, orders.updated_at) <= ?', [$deliveredBefore])
                                        ->orWhere('orders.settlement_deferred', true)
                                        ->orWhere(function ($p) {
                                            $p->where('orders.delivery_method', Order::DELIVERY_PICKUP)
                                                ->whereNotNull('orders.store_picked_up_at');
                                        });
                                });
                        })->orWhere(function ($s) use ($shippedBefore) {
                            $s->where('orders.status', 'shipped')->where('orders.shipped_at', '<=', $shippedBefore);
                        })->orWhere(function ($v) use ($deliveredBefore) {
                            $v->whereIn('orders.status', ['paid', 'processing'])
                                ->where('orders.paid_at', '<=', $deliveredBefore)
                                ->whereNotExists(function ($p) {
                                    $p->select(DB::raw(1))->from('order_items')
                                        ->join('products', 'products.id', '=', 'order_items.product_id')
                                        ->whereColumn('order_items.order_id', 'orders.id')
                                        ->where('products.is_virtual', false);
                                });
                        });
                    });
            })
            // ออเดอร์ที่อยู่ในช่วงหน่วง → ข้ามรอบนี้
            ->where(function ($q) {
                $q->whereNull('gp_split_attempts.next_attempt_at')
                    ->orWhere('gp_split_attempts.next_attempt_at', '<=', now());
            })
            ->selectRaw('platform_transactions.source_id as pending_order_id, MAX(COALESCE(gp_split_attempts.attempts, 0)) as tries')
            ->groupBy('platform_transactions.source_id')
            ->orderBy('tries')
            ->orderBy('platform_transactions.source_id')
            ->limit($limit)
            ->pluck('pending_order_id');

        foreach (Order::whereIn('id', $orderIds)->orderBy('id')->get() as $order) {
            try {
                $res = $this->splitOrder($order);
                if (($res['status'] ?? '') === 'split') {
                    $done++;
                }
                if (($res['status'] ?? '') === 'split' || ($res['reason'] ?? '') === 'already_split') {
                    DB::table('gp_split_attempts')->where('order_id', $order->id)->delete();
                }
            } catch (\Throwable $e) {
                Log::error('GpSplit: pending split failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                $this->recordFailedAttempt((int) $order->id, $e);
            }
        }

        return $done;
    }

    /**
     * บันทึกการแบ่งที่ล้ม (gp_split_attempts) + ตั้งเวลาลองใหม่เมื่อล้มครบ ATTEMPT_BACKOFF_AFTER ครั้ง
     */
    private function recordFailedAttempt(int $orderId, \Throwable $e): void
    {
        try {
            $existing = DB::table('gp_split_attempts')->where('order_id', $orderId)->first(['id', 'attempts']);
            $attempts = (int) ($existing->attempts ?? 0) + 1;
            $now = now();
            $values = [
                'attempts' => $attempts,
                'last_error' => mb_substr(get_class($e).': '.$e->getMessage(), 0, 2000),
                'last_attempt_at' => $now,
                'next_attempt_at' => $attempts >= self::ATTEMPT_BACKOFF_AFTER ? $now->copy()->addHours($attempts) : null,
                'updated_at' => $now,
            ];

            if ($existing) {
                DB::table('gp_split_attempts')->where('id', $existing->id)->update($values);
            } else {
                DB::table('gp_split_attempts')->insertOrIgnore($values + ['order_id' => $orderId, 'created_at' => $now]);
            }
        } catch (\Throwable $inner) {
            Log::error('GpSplit: could not record failed attempt', ['order_id' => $orderId, 'error' => $inner->getMessage()]);
        }
    }

    /**
     * ออเดอร์ที่ cron แบ่งไม่สำเร็จ (ยังค้างอยู่) ล่าสุดก่อน — แสดงบนหน้าแอดมิน
     *
     * @return \Illuminate\Support\Collection<int, object{order_id: int, order_number: ?string, attempts: int, last_error: ?string, last_attempt_at: ?string, next_attempt_at: ?string}>
     */
    public function stuckOrders(int $limit = 20): \Illuminate\Support\Collection
    {
        return DB::table('gp_split_attempts')
            ->leftJoin('orders', 'orders.id', '=', 'gp_split_attempts.order_id')
            ->where('gp_split_attempts.attempts', '>', 0)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('gp_split_orders')->whereColumn('gp_split_orders.order_id', 'gp_split_attempts.order_id');
            })
            ->orderByDesc('gp_split_attempts.last_attempt_at')
            ->limit($limit)
            ->get([
                'gp_split_attempts.order_id',
                'orders.order_number',
                'gp_split_attempts.attempts',
                'gp_split_attempts.last_error',
                'gp_split_attempts.last_attempt_at',
                'gp_split_attempts.next_attempt_at',
            ]);
    }

    /**
     * GP ของออเดอร์ที่อยู่ในกระเป๋า fee (รายการ order_fee ที่สำเร็จ)
     */
    public function collectedGp(int $orderId): float
    {
        return round((float) PlatformTransaction::query()
            ->where('source_type', 'Order')
            ->where('source_id', $orderId)
            ->where('sub_type', 'order_fee')
            ->where('type', 'income')
            ->where('status', 'completed')
            ->sum('amount'), 2);
    }

    // =====================================================================
    // ตลาดไทยพร้อม (เจ้าของตัดสิน 2026-12-19 ข้อ 3)
    // =====================================================================

    /**
     * แบ่ง GP ของออเดอร์ตลาดไทยพร้อมที่ปิดแล้ว (idempotent) — สัดส่วน/ผู้รับเหมือนออเดอร์ร้านค้า
     *
     * แบ่งเฉพาะ GP ที่เหลือหลังจ่ายแคชแบ็คผู้ซื้อและค่าแนะนำเพื่อน (เจ้าของเลือก 1ก)
     * ออเดอร์ตลาดไทยพร้อมที่ปิดแล้วคืนเงินไม่ได้ (เงินออกจาก escrow แล้ว) จึงไม่ต้องดึงคืน
     * GP 0% (เดือนฟรีของร้านใหม่/แคมเปญ) → ไม่มีอะไรแบ่ง
     *
     * @return array{order_id: int, status: string, gp?: float, shares?: array<int, array<string, mixed>>, reason?: string}
     */
    public function splitFreshMarketOrder(FreshMarketOrder $order): array
    {
        $result = ['order_id' => (int) $order->id, 'status' => 'skipped'];

        $config = $this->config();
        if (! $config['enabled']) {
            return $result + ['reason' => 'disabled'];
        }

        $since = self::freshMarketSince();
        if ($since === null) {
            return $result + ['reason' => 'not_started'];
        }

        return DB::transaction(function () use ($order, $config, $result, $since) {
            /** @var FreshMarketOrder|null $locked */
            $locked = FreshMarketOrder::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked) {
                return $result + ['reason' => 'order_missing'];
            }
            if ($locked->order_status !== FreshMarketOrder::STATUS_COMPLETED || $locked->payment_status !== 'paid') {
                return $result + ['reason' => 'not_completed'];
            }
            // ออเดอร์ที่ปิดก่อนเปิดใช้ → ไม่ย้อนจ่าย
            if ($locked->completed_at === null || $locked->completed_at->lt($since)) {
                return $result + ['reason' => 'before_start'];
            }
            if (FreshMarketGpSplitPayout::where('fresh_market_order_id', $locked->id)->exists()) {
                return $result + ['reason' => 'already_split'];
            }

            $gp = $this->splittableFreshGp((int) $locked->id);
            if ($gp <= 0) {
                return $result + ['reason' => 'no_gp'];
            }

            $errors = self::validateConfig($config);
            if ($errors !== []) {
                Log::warning('GpSplit: invalid config, fresh market order not split', ['fresh_market_order_id' => $locked->id, 'errors' => $errors]);

                return $result + ['reason' => 'invalid_config', 'errors' => $errors];
            }

            // กันซ้ำระดับฐานข้อมูล (เหมือน gp_split_orders)
            $zone = $this->zones()->forFreshMarketOrder($locked, $config['keymen_user_ids']);
            $plan = $this->planForBuyer($locked->buyer_id ? (int) $locked->buyer_id : null, $gp, $config, $zone);
            if (DB::table('fresh_market_gp_split_orders')->insertOrIgnore(['fresh_market_order_id' => (int) $locked->id, 'created_at' => now()] + $this->zoneLedger($gp, $config, $zone, $plan)) === 0) {
                return $result + ['reason' => 'already_split'];
            }

            $this->executeShares(
                FreshMarketOrder::class,
                FreshMarketOrder::class,
                (int) $locked->id,
                (string) $locked->order_number,
                'ออเดอร์ตลาดไทยพร้อม',
                $gp,
                $plan,
                fn (array $attrs) => FreshMarketGpSplitPayout::create(['fresh_market_order_id' => $locked->id] + $attrs)
            );

            Log::info('GpSplit: fresh market order split', ['fresh_market_order_id' => $locked->id, 'gp' => $gp]);

            return ['order_id' => (int) $locked->id, 'status' => 'split', 'gp' => $gp, 'shares' => $plan];
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * GP ตลาดไทยพร้อมที่เหลือให้แบ่ง = GP ที่เข้ากระเป๋า fee − แคชแบ็คผู้ซื้อ − ค่าแนะนำเพื่อน (ของออเดอร์นี้)
     */
    public function splittableFreshGp(int $orderId): float
    {
        $sum = fn (string $subType, string $type) => (float) PlatformTransaction::query()
            ->where('source_type', FreshMarketOrder::class)
            ->where('source_id', $orderId)
            ->where('sub_type', $subType)
            ->where('type', $type)
            ->where('status', 'completed')
            ->sum('amount');

        $left = $sum(self::FRESH_GP, 'income') - $sum(self::FRESH_CASHBACK, 'expense') - $sum(self::FRESH_REFERRAL, 'expense');

        return round(max(0.0, $left), 2);
    }

    /**
     * ออเดอร์ตลาดไทยพร้อมที่ปิดแล้วแต่ยังไม่ได้แบ่ง GP (ให้ cron ตามเก็บ ถ้าการแบ่งตอนปิดออเดอร์ล้ม)
     *
     * @return int จำนวนออเดอร์ที่แบ่งสำเร็จ
     */
    public function processPendingFreshMarket(int $limit = 100): int
    {
        $since = self::freshMarketSince();
        if ($since === null || ! $this->config()['enabled']) {
            return 0;
        }

        $done = 0;
        $orders = FreshMarketOrder::query()
            ->where('order_status', FreshMarketOrder::STATUS_COMPLETED)
            ->where('payment_status', 'paid')
            ->where('completed_at', '>=', $since)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('fresh_market_gp_split_orders')
                    ->whereColumn('fresh_market_gp_split_orders.fresh_market_order_id', 'fresh_market_orders.id');
            })
            // มี GP เข้ากระเป๋า fee จริง (ช่วง GP 0% ไม่ต้องไล่ทุกออเดอร์)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('platform_transactions')
                    ->where('platform_transactions.source_type', FreshMarketOrder::class)
                    ->whereColumn('platform_transactions.source_id', 'fresh_market_orders.id')
                    ->where('platform_transactions.sub_type', self::FRESH_GP)
                    ->where('platform_transactions.type', 'income')
                    ->where('platform_transactions.status', 'completed')
                    ->where('platform_transactions.amount', '>', 0);
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($orders as $order) {
            try {
                if (($this->splitFreshMarketOrder($order)['status'] ?? '') === 'split') {
                    $done++;
                }
            } catch (\Throwable $e) {
                Log::error('GpSplit: pending fresh market split failed', ['fresh_market_order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /**
     * วันเริ่มแบ่ง GP ตลาดไทยพร้อม (null = ยังไม่เปิดใช้)
     */
    public static function freshMarketSince(): ?\Illuminate\Support\Carbon
    {
        $raw = Setting::get(self::KEY_FRESH_MARKET_SINCE);
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * กระเป๋ากลาง — เงิน GP ที่ไม่มีผู้รับ (เป็นของแพลตฟอร์ม แยกยอดไว้ให้เห็น)
     */
    public static function centralWallet(): PlatformWallet
    {
        return PlatformWallet::firstOrCreate(
            ['slug' => self::CENTRAL_WALLET_SLUG],
            [
                'name' => 'กระเป๋ากลาง (GP ไม่มีผู้รับ)',
                'type' => PlatformWallet::TYPE_RESERVE,
                'description' => 'ส่วนแบ่ง GP ที่ไม่มีผู้รับ เช่น ชั้นในผังบริหารสายงานที่ไม่มีคน — เป็นของแพลตฟอร์ม',
            ]
        );
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * @return array{role: string, level: int, user_id: ?int, mlm_member_id: ?int, percentage: float, amount: float, status: string, note: ?string}
     */
    private function row(string $role, int $level, ?int $userId, ?int $memberId, float $pct, int $cents, string $status = GpSplitPayout::STATUS_PAID, ?string $note = null): array
    {
        return [
            'role' => $role,
            'level' => $level,
            'user_id' => $userId,
            'mlm_member_id' => $memberId,
            'percentage' => round($pct, 4),
            'amount' => round($cents / 100, 2),
            'status' => $status,
            'note' => $note,
        ];
    }

    private function walletDescription(array $share, string $orderNumber, string $orderLabel = 'ออเดอร์'): string
    {
        $label = match ($share['role']) {
            GpSplitPayout::ROLE_CEO => 'ส่วนแบ่ง GP (CEO)',
            GpSplitPayout::ROLE_KEYMAN => 'ส่วนแบ่ง GP ผู้ดูแลเขต'.($share['note'] ? ' '.$share['note'] : ''),
            GpSplitPayout::ROLE_MANAGEMENT => 'ค่าบริหารสายงาน ชั้น '.$share['level'],
            default => 'ส่วนแบ่ง GP',
        };

        return $label.' '.$orderLabel.' #'.$orderNumber;
    }

    private function pct(mixed $value): float
    {
        $n = is_numeric($value) ? (float) $value : 0.0;

        return round(max(0.0, min(100.0, $n)), 4);
    }

    private static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0';
    }
}
