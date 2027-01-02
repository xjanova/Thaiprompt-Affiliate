<?php

namespace App\Services\Classroom;

use App\Models\Setting;
use App\Models\Wallet;
use App\Services\Escrow\EscrowService;
use App\Services\IncomePlanRates;
use App\Services\Marketplace\MarketTimeouts;
use App\Services\ProductSafety\ProductContentGuard;
use App\Services\Refunds\RefundPolicy;
use App\Services\SellerPayoutService;
use App\Services\Shop\ExpressDeliveryService;
use App\Services\Shop\ShopOrderCaseService;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use App\Support\Seller\SellerAgreement;
use App\Support\Wallet\PayoutRound;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * 🔄 เติม "ค่าจริงของระบบ" ลงในบทความห้องเรียนก่อนแปลงเป็น HTML
 *
 * บทเรียนเก็บไว้ในฐานข้อมูลเป็นข้อความ ถ้าพิมพ์อัตราลงไปตรง ๆ วันที่แอดมินแก้อัตรา บทเรียนจะสอนผิดทันที
 * จึงเขียนเป็นเครื่องหมายแทน แล้วเติมค่าตอนเปิดอ่าน:
 *
 * - `[[shop.fresh]]`                     → "10%" (อ่านจาก IncomePlanRates ชุดเดียวกับหน้าจำลองรายได้)
 * - `[ข้อความ](page:user.mlm.referral)`   → ลิงก์จริงของหน้านั้น (ต่อท้าย ?role=shop ได้)
 *
 * ⚠️ ลิงก์รับเฉพาะชื่อ route ที่ไม่ต้องใส่พารามิเตอร์ — ไม่มี route นั้นแล้ว = เหลือแค่ข้อความ ไม่มีลิงก์เสีย
 * ⚠️ ค่าทุกตัวผ่าน clean() ก่อนใส่ใน Markdown (ชื่อแพ็กเกจ/ชื่อยศมาจากแอดมิน)
 */
class ClassroomLiveText
{
    /** ข้อความเมื่ออ่านค่าตั้งไม่ได้ — บทเรียนต้องเปิดได้เสมอ */
    private const FALLBACK = 'ตามอัตราล่าสุดในหน้าจำลองรายได้';

    /** @var array<string, string>|null */
    private ?array $values = null;

    public function __construct(private readonly IncomePlanRates $rates) {}

    public function fill(string $markdown): string
    {
        // บทเรียน "ข้อตกลงผู้ขาย" = เนื้อหาเดียวกับหน้าเว็บเสมอ (ใส่ก่อน แล้วเติมตัวเลขพร้อมกันด้านล่าง)
        if (str_contains($markdown, SellerAgreement::TOKEN)) {
            $markdown = str_replace(SellerAgreement::TOKEN, SellerAgreement::markdown(), $markdown);
        }

        if (str_contains($markdown, '](page:')) {
            $markdown = (string) preg_replace_callback(
                '/\[([^\]\n]+)\]\(page:([a-z0-9._-]+)(\?[a-z0-9=&_-]*)?\)/i',
                fn (array $m): string => ($url = $this->pageUrl($m[2])) !== null
                    ? '['.$m[1].']('.$url.($m[3] ?? '').')'
                    : $m[1],
                $markdown
            );
        }

        if (str_contains($markdown, '[[')) {
            $markdown = (string) preg_replace_callback(
                '/\[\[([a-z0-9_.]+)\]\]/',
                fn (array $m): string => $this->values()[$m[1]] ?? self::FALLBACK,
                $markdown
            );
        }

        return $markdown;
    }

    /**
     * เครื่องหมายทั้งหมดที่ใช้ได้ (ให้เทสต์ตรวจว่าหลักสูตรไม่เรียกค่าที่ไม่มี)
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        try {
            $all = $this->rates->all();

            return $this->values = array_merge(
                $this->shop($all['shop']),
                $this->rider($all['rider']),
                $this->pv($all['pv']),
                $this->gp($all['gp']),
                $this->fortune($all['fortune']),
                [
                    'gift.share' => $this->pct($all['gifts']['gift']),
                    'tip.share' => $this->pct($all['gifts']['tip']),
                ],
                $this->service($all['service']),
                $this->withdraw($all['withdraw']),
                $this->shopRules($all['withdraw']),
                ['zone.rules' => $this->zoneRules()],
            );
        } catch (Throwable $e) {
            report($e);

            return $this->values = [];
        }
    }

    /**
     * คุณสมบัติก่อนเป็นผู้จัดการเขต ตามเกณฑ์ที่แอดมินตั้งอยู่
     */
    private function zoneRules(): string
    {
        if (! ZoneManagerQualification::enabled()) {
            return '- ตอนนี้ทีมงานพิจารณาเป็นรายคน';
        }

        $titles = app(ZoneManagerQualification::class)->requiredCourses()->map(fn ($c) => '**'.$this->clean($c->title).'**')->implode(', ');

        return implode("\n", array_filter([
            '- กด **เข้ารับการสอบเป็นผู้จัดการเขต** ในหน้าคุณสมบัติผู้จัดการเขต',
            $titles !== '' ? '- **เรียนจบ** ทุกบทของหลักสูตรเหล่านี้: '.$titles : null,
            $titles !== '' ? '- **สอบผ่าน** ครบทุกหลักสูตรข้างบน แล้วจึงมีสิทธิ์จองเขต' : null,
            '- มี **บิลที่ไรเดอร์ส่งเสร็จแล้ว** ในอำเภอที่คุณจองไว้ อย่างน้อย '.$this->num(ZoneManagerQualification::minBills()).' บิล '.ZoneManagerQualification::periodText().' บิลเริ่มนับทันทีตั้งแต่จองอำเภอนั้น นับตามอำเภอ ไม่ใช่ตามสายงาน ลูกค้ามารับเอง ส่งพัสดุ ส่งของด่วน และงานบริการ ไม่นับ บิลที่ยกเลิกหรือคืนเงินก็ไม่นับ',
            '- ถ้าไม่ครบตามเวลา ระบบ **ปล่อยเขตคืนเอง** ให้คนอื่นจองได้ทันที ไม่ว่ายกเลิกเองหรือถูกปล่อยคืน คนเดิมจองอำเภอเดิมซ้ำไม่ได้ **'.ZoneMapService::REBOOK_HOURS.' ชั่วโมง** ผลเรียนและผลสอบยังอยู่ เริ่มรอบใหม่ได้',
        ]));
    }

    private function pageUrl(string $route): ?string
    {
        if (! Route::has($route)) {
            return null;
        }

        try {
            return route($route);
        } catch (Throwable) {
            return null;   // route ที่ต้องมีพารามิเตอร์ ใช้ในบทเรียนไม่ได้
        }
    }

    /**
     * @param  array<string, mixed>  $shop
     * @return array<string, string>
     */
    private function shop(array $shop): array
    {
        $rates = array_column($shop['packages'], 'rate');
        [$low, $high] = [min($rates), max($rates)];
        $rows = array_map(fn (array $p): string => sprintf(
            '| %s | %s | %s |',
            $this->clean($p['name']),
            $p['price'] > 0 ? $this->num($p['price']).' บาท' : ($p['slug'] === 'enterprise' ? 'ตามข้อตกลง' : 'ฟรี'),
            $this->pct($p['rate'])
        ), $shop['packages']);

        return [
            'shop.free_months' => $this->num($shop['free_months']),
            'shop.fresh' => $this->pct($shop['fresh_rate']),
            'shop.online' => $low === $high ? $this->pct($low) : $this->num($low).'–'.$this->pct($high),
            'shop.online_max' => $this->pct($high),
            'shop.vat' => $this->pct($shop['buyer_vat']),
            'shop.packages' => "| แพ็กเกจ | ค่าแพ็กเกจต่อเดือน | ค่า GP หลังเดือนฟรี |\n| --- | --- | --- |\n".implode("\n", $rows),
            'shop.compare' => $this->shopCompare($this->num($shop['free_months']), $this->pct($shop['fresh_rate']), $this->pct($low), $this->pct($high)),
        ];
    }

    /**
     * เรียกช่าง/งานบริการ: ค่าเรียก และค่างานที่จ่ายผ่านแพลตฟอร์ม
     *
     * @param  array<string, mixed>  $service
     * @return array<string, string>
     */
    private function service(array $service): array
    {
        $share = EscrowService::split(1000, (float) $service['job_gp']);

        return [
            'service.fee' => $this->num($service['call_fee']).' บาท',
            'service.share' => '100%', // บทที่แอดมินเคยแก้เองยังใช้ชื่อนี้ได้: ค่างานจ่ายตรงถึงผู้ให้บริการเต็มจำนวน
            'service.gp' => $this->pct($service['job_gp']),
            'service.release' => $this->num($service['release_hours']).' ชั่วโมง',
            'service.example' => 'ค่างาน 1,000 บาท หักค่า GP '.$this->num($share['gp']).' บาท คุณได้ '.$this->num($share['payee']).' บาท เข้ากระเป๋า',
        ];
    }

    /**
     * กติกาออเดอร์และเงินของร้านทั้งสองแบบ (ข้อตกลงผู้ขาย + คอร์สอบรมผู้ขาย) — อ่านจากบริการที่บังคับใช้จริง
     *
     * @param  array<string, mixed>  $withdraw
     * @return array<string, string>
     */
    private function shopRules(array $withdraw): array
    {
        $payout = app(SellerPayoutService::class);
        $timeouts = app(MarketTimeouts::class);
        $hold = $payout->holdingDays();
        $parcel = $hold > 0
            ? 'เข้าหลังของถึงมือลูกค้า '.$this->num($hold).' วัน'
            : 'เข้าเมื่อของถึงมือลูกค้า';

        return [
            'order.accept_minutes' => $this->num(app(ShopOrderCaseService::class)->notAcceptedMinutes()).' นาที',
            'order.reason_hours' => $this->num(ShopOrderCaseService::REASON_HOURS).' ชั่วโมง',
            'order.no_rider_auto' => $this->num($timeouts->noRiderAutoCancelMinutes()).' นาที',
            'express.fee' => $this->num(app(ExpressDeliveryService::class)->callFee()).' บาท',
            'express.confirm_hours' => $this->num($payout->expressConfirmHours()).' ชั่วโมง',
            'order.refund_days' => $this->num(app(RefundPolicy::class)->buyerRequestDays()).' วัน',
            'shop.release' => implode("\n", [
                '- **ลูกค้ามารับที่ร้าน** เข้าทันทีเมื่อยืนยันรหัสรับของถูกต้อง',
                '- **ส่งของด่วน** เข้าทันทีเมื่อผู้ซื้อยืนยันว่าได้ของ ถ้าไม่กด จะเข้าเมื่อครบ '.$this->num($payout->expressConfirmHours()).' ชั่วโมงหลังของถึง',
                '- **พัสดุ** '.$parcel.' ถ้าลูกค้าไม่กดยืนยันรับของ จะเข้าเมื่อครบ '
                    .$this->num($payout->shippedAutoReleaseDays() + $hold).' วันนับจากวันที่ส่ง',
            ]),
            'shop.payout_days' => PayoutRound::text(Wallet::TYPE_SHOP),
            'shop.tax_vat' => $this->pct($withdraw['tax']['shop']),
            'shop.tax_no_vat' => $this->pct($withdraw['tax']['shop_no_vat']),
            'market.accept_minutes' => $this->num(max(5, (int) Setting::get('fresh_market.pending_expiry_minutes', 30))).' นาที',
            'market.prep_buyer' => $this->num($timeouts->prepBuyerCancelMinutes()).' นาที',
            'market.prep_auto' => $this->num($timeouts->prepAutoCancelMinutes()).' นาที',
            'market.auto_hours' => $this->num(max(1, (int) Setting::get('fresh_market.auto_complete_hours', 24))).' ชั่วโมง',
            'market.tax' => $this->pct($withdraw['tax']['fresh']),
            'shop.prohibited' => '- '.implode("\n- ", ProductContentGuard::prohibitedLabels()),
        ];
    }

    /**
     * ตารางเทียบร้านสองแบบ (เจ้าของสั่ง 2026-12-25) — ใช้ร่วมกันทุกบทเรียน แก้ที่นี่ที่เดียว
     */
    private function shopCompare(string $freeMonths, string $marketRate, string $low, string $high): string
    {
        $free = 'ฟรี '.$freeMonths.' เดือนแรก แล้ว ';

        return implode("\n", [
            '| เรื่อง | ตลาดไทยพร้อม (เดิม "ตลาดสด") | ร้าน e-commerce |',
            '| --- | --- | --- |',
            '| **เหมาะกับ** | อาหาร ของสด รถเข็น ตลาดนัด ร้านใกล้บ้าน | ร้านขายสินค้าออนไลน์เต็มรูปแบบ |',
            '| **การเปิดร้าน** | สมัคร เรียนและสอบผ่าน แล้วเปิดขายได้เลย ไม่ต้องรออนุมัติ | สมัคร เรียนและสอบผ่าน แล้วรออนุมัติ (บางช่วงระบบอนุมัติให้อัตโนมัติ) |',
            '| **ยืนยันตัวตน** | เฉพาะตอนถอนเงิน | ก่อนลงสินค้า และตอนถอนเงิน |',
            '| **จุดเด่น** | กดเปิดปิดร้านรายวัน ร้านเคลื่อนที่บนแผนที่ แจ้งคนที่ติดตามเมื่อเปิดร้าน | POS ไลฟ์สด แต่งหน้าร้าน คูปอง พนักงาน ฉลากบาร์โค้ด ใบกำกับภาษี รายงาน |',
            '| **ค่า GP** | '.$free.$marketRate.' | '.$free.($low === $high ? $low : 'ตามแพ็กเกจ '.$low.' ถึง '.$high).' |',
            '| **ส่งใกล้บ้าน** | ไรเดอร์ คิดค่าส่งตามระยะทาง | ส่งของด่วน ผู้ซื้อเรียกคนส่งเอง |',
        ]);
    }

    /**
     * @param  array<string, float>  $rider
     * @return array<string, string>
     */
    private function rider(array $rider): array
    {
        return [
            'rider.base' => $this->num($rider['base']).' บาท',
            'rider.free_km' => $this->num($rider['free_km']).' กม.',
            'rider.per_km' => $this->num($rider['per_km']).' บาท',
            'rider.share' => $this->pct($rider['share']),
            'rider.max_km' => $this->num($rider['max_km']).' กม.',
        ];
    }

    /**
     * @param  array<string, mixed>  $pv
     * @return array<string, string>
     */
    private function pv(array $pv): array
    {
        $levels = array_values(array_filter($pv['levels'], fn (array $l): bool => $l['percentage'] > 0));
        $own = $pv['own_pv'] > 0;
        $ranks = array_map(fn (array $r): string => sprintf(
            '| %s | %s | %s |',
            $this->clean($r['name']),
            $r['referrals'] > 0 || $r['sales'] > 0
                ? $this->num($r['referrals']).' คน และยอด '.$this->num($r['sales']).' บาท'
                : 'เริ่มต้น',
            '×'.$this->num($r['multiplier'])
        ), $pv['ranks']);

        return [
            'pv.depth' => $this->num(count($levels)).' ชั้น',
            'pv.levels' => "| ชั้นในทีม | ค่าแนะนำจาก PV |\n| --- | --- |\n".implode("\n", array_map(
                fn (array $l): string => '| ชั้น '.$l['level'].' | '.$this->pct($l['percentage']).' |',
                $levels
            )),
            'pv.own' => $own ? $this->num($pv['own_pv']).' PV' : 'ไม่กำหนด',
            'pv.own_rule' => $own
                ? 'มี PV ของตัวเองอย่างน้อย '.$this->num($pv['own_pv']).' PV ในเดือนนั้น (มีช่วงผ่อนผัน '.$this->num($pv['grace_days']).' วันหลังซื้อครั้งล่าสุด)'
                : 'ตอนนี้ระบบไม่ได้กำหนดยอดรักษาสิทธิ์',
            'pv.cap' => $this->pct($pv['cap_percent']),
            'pv.ranks' => $ranks === []
                ? '*ระบบยศยังไม่เปิดใช้*'
                : "| ยศ | เงื่อนไข | ตัวคูณค่าแนะนำ |\n| --- | --- | --- |\n".implode("\n", $ranks),
        ];
    }

    /**
     * @param  array<string, mixed>  $gp
     * @return array<string, string>
     */
    private function gp(array $gp): array
    {
        $share = [];
        foreach ($gp['levels'] as $row) {
            $share[(int) $row['level']] = (float) $row['share'];
        }
        $rows = [];
        foreach ($this->groupLevels($share) as [$from, $to, $value]) {
            $rows[] = '| '.($from === $to ? 'ชั้น '.$from : 'ชั้น '.$from.'–'.$to.' ชั้นละ').' | '.$this->pct($value).' |';
        }

        return [
            'gp.system' => $this->pct($gp['system']),
            'gp.zone' => $this->pct($gp['zone']),
            'gp.team' => $this->pct($gp['team']),
            'gp.depth' => $this->num(count($share) ?: 20).' ชั้น',
            'gp.levels' => $rows === []
                ? '*ยังไม่ได้ตั้งสัดส่วนรายชั้น*'
                : "| ชั้นนักธุรกิจ | สัดส่วนของก้อนสายงาน |\n| --- | --- |\n".implode("\n", $rows),
        ];
    }

    /**
     * รวมชั้นที่ติดกันและได้เท่ากันเป็นแถวเดียว (20 ชั้นเรียงหมดอ่านยาก)
     *
     * @param  array<int, float>  $share
     * @return array<int, array{0: int, 1: int, 2: float}>
     */
    private function groupLevels(array $share): array
    {
        $groups = [];
        foreach ($share as $level => $value) {
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last][1] === $level - 1 && abs($groups[$last][2] - $value) < 0.0001) {
                $groups[$last][1] = $level;

                continue;
            }
            $groups[] = [$level, $level, $value];
        }

        return $groups;
    }

    /**
     * @param  array<string, mixed>  $fortune
     * @return array<string, string>
     */
    private function fortune(array $fortune): array
    {
        return [
            'fortune.level1' => $this->num($fortune['level1']).' บาท',
            'fortune.level2' => $this->num($fortune['level2']).' บาท',
            'fortune.condition' => $this->clean($fortune['condition']) ?: 'ตามเงื่อนไขในหน้าแดชบอร์ดดูดวง',
        ];
    }

    /**
     * @param  array<string, mixed>  $w
     * @return array<string, string>
     */
    private function withdraw(array $w): array
    {
        // เฉพาะกระเป๋าส่วนตัว (ค่าแนะนำและรายได้ทั่วไป) มีค่าธรรมเนียม — ร้านค้า/ไรเดอร์ไม่มี
        $freeBelow = (float) ($w['fee_free_below'] ?? 0);
        $fee = function (float $amount, string $source) use ($w, $freeBelow): float {
            if ($source !== 'general' || $amount < $freeBelow) {
                return 0.0;
            }
            $raw = $w['fee_type'] === 'percentage' ? $amount * $w['fee'] / 100 : $w['fee'];

            return min($w['fee_max'], max($w['fee_min'], $raw));
        };
        $sources = [
            'general' => 'ค่าแนะนำ ค่าบริหาร และรายได้ทั่วไป',
            'fresh' => 'ร้านตลาดไทยพร้อม',
            'rider' => 'งานไรเดอร์',
            'shop' => 'ร้าน e-commerce ที่จด VAT',
            'shop_no_vat' => 'ร้าน e-commerce ที่ไม่ได้จด VAT',
        ];
        $rows = [];
        foreach ($sources as $key => $label) {
            $net = 1000 - $fee(1000.0, $key) - 1000 * $w['tax'][$key] / 100;
            $rows[] = '| '.$label.' | '.$this->pct($w['tax'][$key]).' | '.$this->num($net).' บาท |';
        }

        return [
            'withdraw.min' => $this->num($w['min']).' บาท',
            'withdraw.max' => $this->num($w['max']).' บาท',
            'withdraw.fee' => ($w['fee_type'] === 'percentage'
                ? $this->pct($w['fee']).' (ขั้นต่ำ '.$this->num($w['fee_min']).' บาท สูงสุด '.$this->num($w['fee_max']).' บาท)'
                : $this->num($w['fee']).' บาทต่อรอบ')
                .($freeBelow > 0 ? ' เมื่อถอนตั้งแต่ '.$this->num($freeBelow).' บาทขึ้นไป ต่ำกว่านั้นฟรี' : '')
                .' (คิดเฉพาะกระเป๋าส่วนตัว กระเป๋าร้านค้าและไรเดอร์ไม่มีค่าธรรมเนียม)',
            'withdraw.rounds' => "| กระเป๋า | วันโอนเข้าบัญชี |\n| --- | --- |\n".implode("\n", array_map(
                fn (string $type) => '| '.\App\Models\Wallet::typeLabel($type).' | '.\App\Support\Wallet\PayoutRound::text($type).' |',
                \App\Models\Wallet::TYPES
            )),
            'withdraw.table' => "| เงินมาจาก | ภาษีหัก ณ ที่จ่าย | ถอน 1,000 บาท เข้าบัญชี |\n| --- | --- | --- |\n".implode("\n", $rows),
        ];
    }

    private function pct(float|int $value): string
    {
        return $this->num($value).'%';
    }

    private function num(float|int $value): string
    {
        $value = round((float) $value, 2);

        return $value === floor($value) ? number_format($value) : rtrim(number_format($value, 2), '0');
    }

    /** ตัดอักขระที่มีความหมายใน Markdown ออกจากข้อความที่แอดมินพิมพ์ */
    private function clean(string $text): string
    {
        return trim((string) preg_replace('/[\[\]()<>|*_`#\r\n]+/u', ' ', $text));
    }
}
