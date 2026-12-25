<?php

namespace App\Services\Pricing;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * คำแนะนำการตั้งส่วนแบ่งรายได้ของ "แพลตฟอร์ม" (หน้าแอดมิน ส่วนแบ่งรายได้ & GP)
 *
 * แนวคิดเดียวกับ StrategyAdvisor ของผู้ขาย แต่มองจากฝั่งแพลตฟอร์ม:
 *  - ร้านเปิดใหม่ฟรีค่า GP เดือนแรก → ร้าน e-commerce คิดตามแพ็กเกจ (5–15%) ร้านตลาดไทยพร้อม 10% คงที่ (เจ้าของสั่ง 2026-12-23)
 *  - ไรเดอร์ควรได้ ≥ 80% ของค่าส่งเพื่อดึงไรเดอร์เข้าระบบ
 *  - ค่าแนะนำ (เฉพาะเว็บ) ควรจ่ายจากส่วน GP ของแพลตฟอร์ม ไม่ใช่หักจากราคาผู้ขาย
 *
 * คลาสนี้ไม่แตะเงินจริง — คืนข้อความภาษาไทยให้หน้าแอดมินแสดงเท่านั้น
 */
class PlatformShareAdvisor
{
    /** ช่วงอัตรา GP ของแพ็กเกจร้านที่ขายอยู่ (%) — ในช่วงนี้ถือว่าปกติ ไม่เตือนว่าสูงหรือต่ำ */
    public const PACKAGE_GP_MIN = 5.0;

    public const PACKAGE_GP_MAX = 15.0;

    /** ส่วนแบ่งไรเดอร์ขั้นต่ำที่แนะนำ (% ของค่าส่ง) */
    public const RECOMMENDED_RIDER_SHARE = 80.0;

    /** อัตรา VAT ปัจจุบันของไทย (%) */
    public const THAI_VAT_RATE = 7.0;

    /**
     * ตัวเลขประกอบการแนะนำจากฐานข้อมูล (อ่านไม่ได้ = 0)
     *
     * @return array{completed_orders: int, shop_orders: int, fresh_orders: int, shops: int, fresh_sellers: int, gp_free_shops: int, riders: int}
     */
    public function stats(): array
    {
        $count = function (callable $query): int {
            try {
                return (int) $query();
            } catch (\Throwable $e) {
                Log::warning('PlatformShareAdvisor: stats query failed', ['error' => $e->getMessage()]);

                return 0;
            }
        };

        $shopOrders = $count(fn () => DB::table('orders')->whereNull('deleted_at')->whereIn('status', ['delivered', 'completed'])->count());
        $freshOrders = $count(fn () => DB::table('fresh_market_orders')->whereNull('deleted_at')->where('order_status', 'completed')->count());

        return [
            'completed_orders' => $shopOrders + $freshOrders,
            'shop_orders' => $shopOrders,
            'fresh_orders' => $freshOrders,
            'shops' => $count(fn () => DB::table('vendor_stores')->whereNull('deleted_at')->where('status', 'active')->where('is_active', true)->count()),
            'fresh_sellers' => $count(fn () => DB::table('fresh_market_sellers')->whereNull('deleted_at')->where('is_active', true)->count()),
            // ร้านที่ยังอยู่ในเดือนฟรีค่า GP (ร้าน e-commerce + ตลาดไทยพร้อม)
            'gp_free_shops' => $count(fn () => DB::table('vendor_stores')->whereNull('deleted_at')->where('status', 'active')->where('gp_free_until', '>=', now())->count())
                + $count(fn () => DB::table('fresh_market_sellers')->whereNull('deleted_at')->where('is_active', true)->where('gp_free_until', '>=', now())->count()),
            'riders' => $count(fn () => DB::table('riders')->whereNull('deleted_at')->where('status', 'approved')->count()),
        ];
    }

    /**
     * คำแนะนำจากค่าตั้ง (ค่าที่บันทึกแล้วหรือค่าร่างในฟอร์ม)
     *
     * @param  array{gp_free: bool, gp_free_until: ?string, default_gp_rate: float, min_gp_rate: float, referral_pool_percent: float, vat_rate: float, rider_share_percent: float, mlm_enabled?: bool}  $s
     * @param  array<string, int>  $stats  จาก stats()
     * @return array{items: array<int, array{level: string, icon: string, title: string, message: string}>, promo_active: bool, promo_ends_at: ?string}
     */
    public function advise(array $s, array $stats, ?\DateTimeInterface $at = null): array
    {
        $now = $at !== null ? Carbon::instance($at) : now();
        $items = [];

        $defaultGp = (float) $s['default_gp_rate'];
        $minGp = (float) $s['min_gp_rate'];
        $effectiveDefault = max($defaultGp, $minGp);
        $pool = (float) $s['referral_pool_percent'];
        $share = (float) $s['rider_share_percent'];
        $vat = (float) $s['vat_rate'];
        $mlmEnabled = (bool) ($s['mlm_enabled'] ?? false);

        $promoEnd = $this->parseEnd($s['gp_free_until'] ?? null);
        $promoOn = (bool) $s['gp_free'];
        $promoActive = $promoOn && ($promoEnd === null || $now->lessThanOrEqualTo($promoEnd));

        // ----- กติกาค่า GP ที่ใช้อยู่ (เจ้าของสั่ง 2026-12-23) -----
        $items[] = $this->item('good', 'fa-store', 'ร้านเปิดใหม่ฟรีค่า GP เดือนแรก',
            'จากนั้นร้าน e-commerce คิดตามแพ็กเกจที่ใช้ (ปกติ '.$this->fmt(self::PACKAGE_GP_MIN).'–'.$this->fmt(self::PACKAGE_GP_MAX).'%) ร้านตลาดไทยพร้อม '
            .$this->fmt(PricingEngine::FRESH_MARKET_GP_RATE).'% เท่ากันทุกร้าน — ตอนนี้มีร้าน e-commerce '.number_format((int) ($stats['shops'] ?? 0))
            .' ร้าน ร้านตลาดไทยพร้อม '.number_format((int) ($stats['fresh_sellers'] ?? 0)).' ร้าน อยู่ในเดือนฟรี '.number_format((int) ($stats['gp_free_shops'] ?? 0)).' ร้าน');

        // ----- แคมเปญพิเศษทั้งระบบ -----
        if ($promoActive) {
            $items[] = $this->item('warn', 'fa-gift', 'แคมเปญพิเศษเปิดอยู่: ทุกร้านไม่มีค่า GP',
                'ร้านที่หมดเดือนฟรีแล้วก็ยังไม่ถูกคิดค่า GP ระหว่างนี้แพลตฟอร์มไม่มีรายได้จาก GP'
                .($promoEnd !== null ? ' (ถึง '.$promoEnd->format('d/m/Y').')' : ''));

            if ($promoEnd === null) {
                $items[] = $this->item('info', 'fa-calendar', 'แคมเปญยังไม่มีวันสิ้นสุด',
                    'แคมเปญจะฟรีไปเรื่อย ๆ จนกว่าจะปิดเอง ถ้าต้องการให้จบเองให้ตั้งวันสิ้นสุด แต่ละร้านจะกลับไปใช้อัตราของตัวเองเมื่อพ้นวันนั้น');
            } else {
                $daysLeft = (int) ceil($now->diffInDays($promoEnd, false));
                if ($daysLeft <= 14) {
                    $items[] = $this->item('info', 'fa-hourglass-half', 'แคมเปญใกล้หมดแล้ว',
                        'เหลืออีก '.max(0, $daysLeft).' วัน (ถึง '.$promoEnd->format('d/m/Y').') หลังจากนั้นแต่ละร้านกลับไปใช้อัตราของตัวเอง');
                }
            }
        } elseif ($promoOn && $promoEnd !== null) {
            $items[] = $this->item('info', 'fa-calendar-xmark', 'แคมเปญฟรีค่า GP หมดแล้ว',
                'สิ้นสุดเมื่อ '.$promoEnd->format('d/m/Y').' ตอนนี้แต่ละร้านใช้อัตราของตัวเอง ปิดสวิตช์แคมเปญได้เลย');
        }

        // ----- อัตรามาตรฐาน / ขั้นต่ำ -----
        if ($minGp > self::PACKAGE_GP_MIN) {
            $items[] = $this->item('warn', 'fa-arrow-trend-up', 'อัตราขั้นต่ำสูงกว่าแพ็กเกจที่ขาย',
                'ขั้นต่ำ '.$this->fmt($minGp).'% จะดันอัตราของแพ็กเกจที่ต่ำกว่านี้ขึ้น ร้านที่ซื้อแพ็กเกจไว้จะไม่ได้อัตราที่ประกาศ');
        }
        if ($effectiveDefault > self::PACKAGE_GP_MAX) {
            $items[] = $this->item('warn', 'fa-arrow-trend-up', 'อัตรามาตรฐานสูงกว่าทุกแพ็กเกจ',
                'ร้านที่ไม่มีแพ็กเกจจะเสีย '.$this->fmt($effectiveDefault).'% สูงกว่าแพ็กเกจฟรี ('.$this->fmt(self::PACKAGE_GP_MAX).'%)');
        }

        // ----- ส่วนแบ่งไรเดอร์ -----
        $riders = (int) ($stats['riders'] ?? 0);
        if ($share < self::RECOMMENDED_RIDER_SHARE) {
            $items[] = $this->item('warn', 'fa-motorcycle', 'ส่วนแบ่งไรเดอร์ต่ำเกินไปสำหรับช่วงหาไรเดอร์',
                'ควรให้ไรเดอร์ได้อย่างน้อย '.$this->fmt(self::RECOMMENDED_RIDER_SHARE).'% ของค่าส่ง (ตอนนี้ '.$this->fmt($share).'%, ไรเดอร์ที่อนุมัติแล้ว '.number_format($riders).' คน)');
        } else {
            $items[] = $this->item('good', 'fa-motorcycle', 'ส่วนแบ่งไรเดอร์จูงใจดี',
                'ไรเดอร์ได้ '.$this->fmt($share).'% ของค่าส่ง เงินเข้ากระเป๋าทันทีที่ส่งสำเร็จ (ไรเดอร์ที่อนุมัติแล้ว '.number_format($riders).' คน)');
        }

        // ----- ค่าแนะนำ (เฉพาะเว็บ) -----
        $gpNow = $promoActive ? 0.0 : $effectiveDefault;
        if ($pool > 0) {
            if (! $mlmEnabled) {
                $items[] = $this->item('info', 'fa-people-arrows', 'ระบบแนะนำปิดอยู่',
                    'ตั้งค่าแนะนำไว้ '.$this->fmt($pool).'% แต่ระบบแนะนำ (เว็บ) ยังปิดอยู่ จึงยังไม่หักจากออเดอร์');
            } elseif ($pool > $gpNow) {
                $items[] = $this->item('warn', 'fa-people-arrows', 'ค่าแนะนำเกินส่วน GP ของแพลตฟอร์ม',
                    'ค่าแนะนำควรจ่ายจาก GP ไม่ใช่หักจากราคาผู้ขาย — ตอนนี้หัก '.$this->fmt($pool).'% แต่ GP มีแค่ '.$this->fmt($gpNow).'% ร้านค้าจึงรับภาระส่วนต่าง');
            } else {
                $items[] = $this->item('info', 'fa-people-arrows', 'ค่าแนะนำอยู่ภายใน GP',
                    'ค่าแนะนำ '.$this->fmt($pool).'% ไม่เกิน GP '.$this->fmt($gpNow).'% — ควรจ่ายจากส่วน GP ของแพลตฟอร์ม ไม่ใช่เพิ่มภาระให้ผู้ขาย');
            }
        } else {
            $items[] = $this->item('good', 'fa-people-arrows', 'ไม่หักค่าแนะนำจากร้านค้า',
                'ถ้าเปิดค่าแนะนำในอนาคต ให้กำหนดไม่เกินส่วน GP เพื่อให้ผู้ขายไม่เสียเพิ่ม');
        }

        // ----- VAT -----
        if (abs($vat - self::THAI_VAT_RATE) > 0.001) {
            $items[] = $this->item('warn', 'fa-receipt', 'อัตรา VAT ไม่ตรงกับอัตราปัจจุบัน',
                'อัตรา VAT ของไทยตอนนี้คือ '.$this->fmt(self::THAI_VAT_RATE).'% (ตั้งไว้ '.$this->fmt($vat).'%) — ตรวจสอบประกาศกรมสรรพากรก่อนเปลี่ยน');
        }

        return [
            'items' => $items,
            'promo_active' => $promoActive,
            'promo_ends_at' => $promoEnd?->toIso8601String(),
        ];
    }

    /**
     * วันสิ้นสุดแคมเปญ ("YYYY-MM-DD" = ฟรีถึงสิ้นวันนั้น) — อ่านไม่ออก = null
     */
    public function parseEnd(?string $raw): ?Carbon
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

        try {
            $end = Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? $end->endOfDay() : $end;
    }

    /**
     * @return array{level: string, icon: string, title: string, message: string}
     */
    private function item(string $level, string $icon, string $title, string $message): array
    {
        return ['level' => $level, 'icon' => $icon, 'title' => $title, 'message' => $message];
    }

    private function fmt(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }
}
