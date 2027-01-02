<?php

namespace App\Services\Analytics;

use App\Http\Controllers\Api\Admin\Fortune\FortuneBillsController;
use App\Models\FortuneCommission;
use App\Models\PlatformWallet;
use App\Models\Wallet;
use App\Models\WalletHold;
use App\Services\GpSplitService;
use App\Services\SellerPayoutService;
use App\Support\Analytics\Period;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * รายได้ของแพลตฟอร์มเอง — นิยามเดียวที่ทุกหน้าใช้ (หน้าผู้บริหาร หน้ารายได้แพลตฟอร์ม และไฟล์ส่งออก)
 *
 * เดิมหน้ารายได้แพลตฟอร์มนับเงินเข้าทุกกระเป๋าระบบ รวมเงินที่พักรอจ่ายผู้ขาย VAT และกองทุนคอมมิชชัน
 * ขาย 1,000 บาท GP 100 บาท จึงขึ้นว่าแพลตฟอร์มมีรายได้ 1,000 บาท
 *
 * ตอนนี้:
 *  - รายได้ = เงินเข้ากระเป๋าที่เป็นของแพลตฟอร์มจริง (OWN_WALLETS) หักส่วนที่คืนลูกค้า + บิลดูดวง + ส่วนแบ่งโรงแรม
 *  - ต้นทุน = ส่วนแบ่ง GP ที่จ่ายให้ทีมงาน โปรโมชันที่แพลตฟอร์มออกให้ ค่าแนะนำดูดวง และค่าใช้จ่ายช่วยเหลือ
 *  - คงเหลือ = รายได้ − ต้นทุน (ยังไม่หักค่าเซิร์ฟเวอร์ ค่าแรง ภาษี และต้นทุนสินค้าของร้านทางการ)
 *  - เงินที่ถือแทนคนอื่นอยู่ใน held() และไม่มีวันถูกนับเป็นรายได้
 *
 * เพิ่มรายได้ประเภทใหม่: ลง sub_type ใน REVENUE ที่เดียว ทุกหน้าได้ตัวเลขใหม่พร้อมกัน
 * เงินที่ยังพักไว้ระหว่างรองานจบต้องอยู่กระเป๋านอก OWN_WALLETS จนกว่าจะเป็นของแพลตฟอร์ม
 */
class PlatformIncome
{
    /** กระเป๋าที่เงินในนั้นเป็นของแพลตฟอร์ม (ย้ายระหว่างกันเองหักล้างกันพอดี) */
    public const OWN_WALLETS = ['fee', GpSplitService::CENTRAL_WALLET_SLUG, 'admin_shop', 'admin_services', PlatformWallet::SLUG_RANK_BONUS];

    public const REVENUE_LABELS = [
        'gp_shop' => 'GP ร้านค้าออนไลน์',
        'gp_fresh' => 'GP ตลาดไทยพร้อม',
        'delivery' => 'ค่าส่งและค่าหิ้วส่วนของแพลตฟอร์ม',
        'fortune' => 'ดูดวง',
        'package' => 'แพ็กเกจร้านค้า',
        'official' => 'ร้านทางการ (ยังไม่หักต้นทุนสินค้า)',
        'service' => 'ค่าเรียกและ GP งานบริการ',
        'hotel' => 'GP โรงแรม',
        'wallet_fee' => 'ค่าธรรมเนียมโอนและถอน',
        'gift' => 'ค่าธรรมเนียมของขวัญ',
        'other' => 'อื่น ๆ',
    ];

    public const COST_LABELS = [
        'gp_split' => 'ส่วนแบ่ง GP ที่จ่ายให้ทีม',
        'promo' => 'Cash Back คูปอง และค่าแนะนำ',
        'fortune_commission' => 'ค่าแนะนำดูดวง',
        'rank_bonus' => 'โบนัสยศ',
        'support' => 'ช่วยออกให้ลูกค้าและไรเดอร์',
        'other' => 'รายจ่ายอื่น ๆ',
    ];

    /** sub_type ในสมุดเงินแพลตฟอร์ม → กลุ่มรายได้ (รายการคืนเงินของกลุ่มเดียวกันหักออกจากกลุ่มนั้น) */
    private const REVENUE = [
        'order_fee' => 'gp_shop', 'shop_gp_refund' => 'gp_shop',
        'fresh_market_gp' => 'gp_fresh', 'fresh_market_gp_debt' => 'gp_fresh', 'fresh_market_gp_refund' => 'gp_fresh',
        'rider_delivery_fee' => 'delivery', 'errand_service_fee' => 'delivery',
        'vendor_subscription' => 'package', 'fresh_market_subscription' => 'package', 'sms_gateway_subscription' => 'package',
        'admin_shop_sale' => 'official', 'shop_official_refund' => 'official',
        'service_call_fee' => 'service', 'service_call_fee_return' => 'service', 'service_job_gp' => 'service',
        'wallet_transfer_fee' => 'wallet_fee', 'withdrawal_fee' => 'wallet_fee',
        'gift_platform_fee' => 'gift',
    ];

    private const COST = [
        'gp_split_payout' => 'gp_split', 'gp_split_clawback' => 'gp_split',
        'cashback_expense' => 'promo', 'order_discount' => 'promo',
        'fresh_market_cashback' => 'promo', 'fresh_market_cashback_clawback' => 'promo',
        'fresh_market_referral' => 'promo', 'fresh_market_referral_clawback' => 'promo',
        'rank_bonus_payout' => 'rank_bonus',
        'rider_tax_subsidy' => 'support', 'rider_failed_half_fee' => 'support', 'rider_failed_half_recovered' => 'support',
        'shop_refund_delivery' => 'support', 'shop_refund_goodwill' => 'support', 'shop_refund_goodwill_return' => 'support',
        'fresh_market_refund_delivery' => 'support', 'fresh_market_refund_goodwill' => 'support', 'fresh_market_refund_goodwill_return' => 'support',
    ];

    /** ย้ายเงินของแพลตฟอร์มระหว่างกระเป๋าตัวเอง ไม่ใช่รายได้หรือรายจ่าย */
    private const INTERNAL = ['gp_split_to_central', 'gp_split_unallocated'];

    /**
     * รายได้ ต้นทุน และคงเหลือของช่วงเวลา
     *
     * @return array{revenue: float, cost: float, net: float, by_revenue: array<string, float>, by_cost: array<string, float>, buckets: array<string, array{revenue: float, cost: float, net: float}>}
     */
    public function totals(Period $period, bool $previous = false): array
    {
        [$from, $to] = $previous ? [$period->previousFrom, $period->previousTo] : [$period->from, $period->to];

        return $this->between($from, $to, fn (string $column) => $period->bucketSql($column), array_keys($period->buckets($previous)));
    }

    /**
     * แบบกำหนดช่วงเอง ใช้กับตารางรายวัน/รายเดือน/รายปี
     *
     * @param  callable(string): string|null  $bucketSql  null = เอายอดรวมก้อนเดียว
     * @param  array<int, string>  $keys  จุดบนกราฟที่ต้องมีครบ (ไม่มียอด = ศูนย์)
     */
    public function between(CarbonInterface $from, CarbonInterface $to, ?callable $bucketSql = null, array $keys = []): array
    {
        $bucketSql ??= fn () => "'all'";
        $revenue = array_fill_keys(array_keys(self::REVENUE_LABELS), 0.0);
        $cost = array_fill_keys(array_keys(self::COST_LABELS), 0.0);
        $buckets = array_fill_keys($keys, ['revenue' => 0.0, 'cost' => 0.0, 'net' => 0.0]);

        $add = function (string $kind, string $group, string $bucket, float $amount) use (&$revenue, &$cost, &$buckets): void {
            if ($kind === 'revenue') {
                $revenue[$group] += $amount;
            } else {
                $cost[$group] += $amount;
            }
            $buckets[$bucket] ??= ['revenue' => 0.0, 'cost' => 0.0, 'net' => 0.0];
            $buckets[$bucket][$kind] += $amount;
            $buckets[$bucket]['net'] += $kind === 'revenue' ? $amount : -$amount;
        };

        $ledger = DB::table('platform_transactions as t')
            ->join('platform_wallets as w', 'w.id', '=', 't.platform_wallet_id')
            ->whereIn('w.slug', self::OWN_WALLETS)
            ->whereIn('t.type', ['income', 'expense'])
            // โปรโมชันที่แพลตฟอร์มออกให้แล้วแต่กระเป๋าไม่พอหัก (_unfunded) เป็นต้นทุนจริง ถึงยังค้างจ่าย
            ->where(fn ($q) => $q->where('t.status', 'completed')
                ->orWhere(fn ($p) => $p->where('t.status', 'pending')->where('t.sub_type', 'like', '%\_unfunded')))
            ->whereBetween('t.created_at', [$from, $to])
            ->selectRaw($bucketSql('t.created_at').' as bucket, w.slug, t.type, t.sub_type, SUM(t.amount) as amount')
            ->groupBy('bucket', 'w.slug', 't.type', 't.sub_type')
            ->get();
        foreach ($ledger as $row) {
            $place = self::classify((string) $row->slug, (string) $row->type, (string) $row->sub_type);
            if ($place !== null) {
                [$kind, $group] = $place;
                $signed = $row->type === 'income' ? (float) $row->amount : -(float) $row->amount;
                $add($kind, $group, (string) $row->bucket, $kind === 'revenue' ? $signed : -$signed);
            }
        }

        // ดูดวงเก็บเงินเข้าบัญชีตรง ไม่ผ่านกระเป๋าระบบ จึงไม่อยู่ในสมุดด้านบน
        $fortune = FortuneBillsController::paidTodayQuery($from, $to)->toBase()
            ->selectRaw($bucketSql('paid_at').' as bucket, SUM(COALESCE(amount_received, amount_paid)) as amount')->groupBy('bucket')->pluck('amount', 'bucket');
        foreach ($fortune as $bucket => $amount) {
            $add('revenue', 'fortune', (string) $bucket, (float) $amount);
        }
        $commissions = FortuneCommission::earned()->whereBetween('created_at', [$from, $to])->toBase()
            ->selectRaw($bucketSql('created_at').' as bucket, SUM(amount) as amount')->groupBy('bucket')->pluck('amount', 'bucket');
        foreach ($commissions as $bucket => $amount) {
            $add('cost', 'fortune_commission', (string) $bucket, (float) $amount);
        }

        // GP โรงแรมเก็บไว้ในใบจอง ยังไม่ลงสมุดกระเป๋า
        $hotel = DB::query()->fromSub(DB::table('hotel_bookings')->whereNull('deleted_at')->where('payment_status', 'paid')->where('status', '!=', 'cancelled')
            ->selectRaw('COALESCE(payment_date, created_at) as at, COALESCE(platform_gp_amount, 0) as gp'), 'h')
            ->whereBetween('at', [$from, $to])
            ->selectRaw($bucketSql('at').' as bucket, SUM(gp) as amount')->groupBy('bucket')->pluck('amount', 'bucket');
        foreach ($hotel as $bucket => $amount) {
            $add('revenue', 'hotel', (string) $bucket, (float) $amount);
        }

        $round = fn (array $values) => array_map(fn ($v) => round($v, 2) + 0.0, $values);
        $total = round(array_sum($revenue), 2);
        $spent = round(array_sum($cost), 2);

        return [
            'revenue' => $total,
            'cost' => $spent,
            'net' => round($total - $spent, 2),
            'by_revenue' => $round($revenue),
            'by_cost' => $round($cost),
            'buckets' => array_map($round, $buckets),
        ];
    }

    /**
     * รายการในสมุดเงินอยู่กลุ่มไหน · null = ย้ายเงินภายใน ไม่นับ
     *
     * @return array{0: 'revenue'|'cost', 1: string}|null
     */
    private static function classify(string $wallet, string $type, string $subType): ?array
    {
        if (in_array($subType, self::INTERNAL, true)) {
            return null;
        }
        // คืนเงินเต็มจำนวน: ย้อนรายได้ของกระเป๋านั้น
        if ($subType === 'refund_reversal') {
            return ['revenue', $wallet === 'admin_shop' ? 'official' : ($wallet === 'admin_services' ? 'service' : 'gp_shop')];
        }

        $base = preg_replace('/(_unfunded|_partial_reversal|_reversal)$/', '', $subType);
        if (isset(self::REVENUE[$base])) {
            return ['revenue', self::REVENUE[$base]];
        }

        return isset(self::COST[$base]) ? ['cost', self::COST[$base]] : [$type === 'income' ? 'revenue' : 'cost', 'other'];
    }

    /**
     * เงินที่แพลตฟอร์มถือไว้แทนคนอื่น ณ ตอนนี้ (ยอดคงเหลือ ไม่ขึ้นกับช่วงเวลา)
     *
     * @return array<int, array{label: string, amount: float}>
     */
    public function held(): array
    {
        $balances = PlatformWallet::query()->pluck('balance', 'slug');
        $rows = [
            'ในกระเป๋าสมาชิก ร้านค้า และไรเดอร์' => (float) Wallet::query()->where('balance', '>', 0)->sum('balance'),
            // หักจากยอดกระเป๋าตั้งแต่ตอนล็อก (ค่าเรียกที่ยังไม่มีคนรับ และค่างานที่รอจบงาน) ยังไม่เป็นของใคร
            'ล็อกไว้ระหว่างรองานบริการ' => (float) WalletHold::where('status', WalletHold::HELD)->sum('amount'),
            'พักรอจ่ายผู้ขาย' => (float) ($balances[SellerPayoutService::ESCROW_WALLET_SLUG] ?? 0),
            'กองทุนคอมมิชชันสายงาน' => (float) ($balances['mlm_pool'] ?? 0),
            'VAT รอนำส่ง' => (float) ($balances['vat'] ?? 0),
            'ภาษีหัก ณ ที่จ่ายรอนำส่ง' => (float) ($balances[PlatformWallet::SLUG_WITHHOLDING_TAX] ?? 0),
            'กองทุนคืนเงิน' => (float) ($balances['refund_pool'] ?? 0),
        ];

        return array_values(array_map(fn ($label, $amount) => ['label' => $label, 'amount' => round($amount, 2)], array_keys($rows), $rows));
    }
}
