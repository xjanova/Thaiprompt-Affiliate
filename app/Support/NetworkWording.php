<?php

namespace App\Support;

/**
 * เปลี่ยนคำว่า MLM ในข้อความที่คนเห็น (2026-12-18)
 *
 * เจ้าของระบบไม่ต้องการให้คำว่า MLM ขึ้นจอที่ไหนเลย — ในโค้ดเปลี่ยนเป็น "สายงาน" (ไทย) / "Network" (อังกฤษ) แล้ว
 * คลาสนี้ใช้ล้างข้อความเก่าที่เก็บอยู่ในฐาน (seeder ไม่รันบนเครื่องจริง + ข้อความที่ระบบเขียนลงแถวตอนทำงาน)
 *
 * ลำดับ: (1) ทั้งค่าตรงกันพอดี → (2) วลีที่รู้จัก (ยาวก่อน) → (3) กฎทั่วไปตามภาษาที่อยู่ติดกัน
 * ไม่แตะรหัสสมาชิก/คีย์ภายใน: แทนเฉพาะ "MLM" ที่ไม่ติดตัวอักษร/ตัวเลข/ขีด/ขีดล่าง
 * (MLMAB12CD34, MLM-DEMO-0001, mlm_commission ไม่ถูกแตะ)
 */
final class NetworkWording
{
    /** ค่าทั้งช่องที่ต้องตรงกันพอดีเท่านั้น (คำสั้น ไม่แทนเป็นส่วนหนึ่งของประโยค) */
    private const WHOLE = [
        'MLM Admin (Root)' => 'Network Admin (Root)',
        'Thai Prompt MLM' => 'Thai Prompt Network',
        'MLM Commission' => 'Network Commission',
        'MLM System' => 'Network System',
        'MLM' => 'ธุรกิจเครือข่าย',    ];

    /** วลีเดิมจาก seeder / ค่าเริ่มต้น / ข้อความที่ระบบเขียนตอนทำงาน → คำใหม่ (เรียงยาวก่อน) */
    private const PHRASES = [
        'Best Affiliate Marketing and MLM platform in Thailand. Build passive income, earn multi-level commissions, transparent tracking system, instant commission payout. Start easily today' => 'Best Affiliate Marketing and Network platform in Thailand. Build passive income, earn network commissions, transparent tracking system, instant commission payout. Start easily today',
        'แพลตฟอร์ม Affiliate Marketing และ MLM ที่ดีที่สุดในไทย สร้างรายได้แบบพาสซีฟ รับค่าคอมมิชชั่นหลายระดับ ระบบติดตามผลชัดเจน จ่ายคอมมิชชั่นทันที เริ่มต้นง่ายๆ วันนี้' => 'แพลตฟอร์ม Affiliate Marketing และสายงานที่ดีที่สุดในไทย สร้างรายได้แบบพาสซีฟ รับค่าคอมมิชชั่นหลายระดับ ระบบติดตามผลชัดเจน จ่ายคอมมิชชั่นทันที เริ่มต้นง่ายๆ วันนี้',
        'ติดต่อเราเพื่อสอบถามข้อมูลเพิ่มเติมเกี่ยวกับระบบ Affiliate Marketing MLM สอบถามเรื่องการสมัครสมาชิก คอมมิชชั่น หรือปัญหาการใช้งาน ทีมงานพร้อมช่วยเหลือตลอด 24/7' => 'ติดต่อเราเพื่อสอบถามข้อมูลเพิ่มเติมเกี่ยวกับระบบ Affiliate Marketing และสายงาน สอบถามเรื่องการสมัครสมาชิก คอมมิชชั่น หรือปัญหาการใช้งาน ทีมงานพร้อมช่วยเหลือตลอด 24/7',
        'สมัครสมาชิก Affiliate Marketing MLM ฟรี! เริ่มต้นสร้างรายได้แบบพาสซีฟ รับค่าคอมมิชชั่นทันทีที่มีคนสมัครผ่านคุณ ไม่มีค่าธรรมเนียม ไม่มีค่าใช้จ่ายแอบแฝง' => 'สมัครสมาชิก Affiliate Marketing และสายงาน ฟรี! เริ่มต้นสร้างรายได้แบบพาสซีฟ รับค่าคอมมิชชั่นทันทีที่มีคนสมัครผ่านคุณ ไม่มีค่าธรรมเนียม ไม่มีค่าใช้จ่ายแอบแฝง',
        'เรียนรู้เกี่ยวกับระบบ Affiliate Marketing MLM ของเรา พันธกิจในการสร้างโอกาสรายได้ให้กับคนไทย ด้วยระบบที่โปร่งใส ยุติธรรม และให้ผลตอบแทนที่ดีที่สุด' => 'เรียนรู้เกี่ยวกับระบบ Affiliate Marketing และสายงานของเรา พันธกิจในการสร้างโอกาสรายได้ให้กับคนไทย ด้วยระบบที่โปร่งใส ยุติธรรม และให้ผลตอบแทนที่ดีที่สุด',
        'affiliate marketing, MLM, network marketing, passive income, รายได้พาสซีฟ, คอมมิชชั่น, การตลาดแบบบอกต่อ, ธุรกิจออนไลน์, สร้างรายได้เสริม' => 'affiliate marketing, สายงาน, network marketing, passive income, รายได้พาสซีฟ, คอมมิชชั่น, การตลาดแบบบอกต่อ, ธุรกิจออนไลน์, สร้างรายได้เสริม',
        'affiliate marketing, MLM, network marketing, passive income, commission, referral marketing, online business, side income' => 'affiliate marketing, network marketing, passive income, commission, referral marketing, online business, side income',
        'ติดตามค่าคอมมิชชั่นและรายได้จากระบบ Affiliate Marketing MLM ดูประวัติการจ่ายเงิน รายได้แต่ละระดับ และสรุปยอดรวม' => 'ติดตามค่าคอมมิชชั่นและรายได้จากระบบ Affiliate Marketing และสายงาน ดูประวัติการจ่ายเงิน รายได้แต่ละระดับ และสรุปยอดรวม',
        'License TP Affiliate Pro แบบ 1 ปี ระบบ MLM ครบครัน พร้อมฟีเจอร์ทั้งหมด และ Support ตลอดอายุการใช้งาน' => 'License TP Affiliate Pro แบบ 1 ปี ระบบสายงานครบครัน พร้อมฟีเจอร์ทั้งหมด และ Support ตลอดอายุการใช้งาน',
        'Join the best Affiliate Marketing MLM system. Build passive income, earn multi-level commissions' => 'Join the best Affiliate Marketing & Network system. Build passive income, earn network commissions',
        'เข้าร่วมระบบ Affiliate Marketing MLM ที่ดีที่สุด สร้างรายได้แบบพาสซีฟ รับค่าคอมมิชชั่นหลายระดับ' => 'เข้าร่วมระบบ Affiliate Marketing และสายงานที่ดีที่สุด สร้างรายได้แบบพาสซีฟ รับค่าคอมมิชชั่นหลายระดับ',
        'ระบบ MLM ที่ครบครันที่สุด รองรับทุกแผนการตลาดเครือข่าย พร้อมฟีเจอร์ที่ปรับแต่งได้ตามต้องการ' => 'ระบบธุรกิจเครือข่ายที่ครบครันที่สุด รองรับทุกแผนการตลาดเครือข่าย พร้อมฟีเจอร์ที่ปรับแต่งได้ตามต้องการ',
        'TP-Affiliate - ระบบ Affiliate Marketing และ MLM ที่ครบครันและทรงพลังที่สุดในประเทศไทย' => 'TP-Affiliate - ระบบ Affiliate Marketing และสายงานที่ครบครันและทรงพลังที่สุดในประเทศไทย',
        'Perfect starter package for new members. Get started with MLM business today!' => 'Perfect starter package for new members. Get started with your network business today!',
        'สมัครสมาชิกฟรี! เริ่มต้นสร้างรายได้แบบพาสซีฟกับระบบ Affiliate Marketing MLM' => 'สมัครสมาชิกฟรี! เริ่มต้นสร้างรายได้แบบพาสซีฟกับระบบ Affiliate Marketing และสายงาน',
        'ระบบ Affiliate Marketing MLM ที่โปร่งใส ยุติธรรม และให้ผลตอบแทนที่ดีที่สุด' => 'ระบบ Affiliate Marketing และสายงานที่โปร่งใส ยุติธรรม และให้ผลตอบแทนที่ดีที่สุด',
        'affiliate, mlm, marketing, commission, ระบบ affiliate, ระบบคอมมิชชั่น' => 'affiliate, สายงาน, marketing, commission, ระบบ affiliate, ระบบคอมมิชชั่น',
        'Affiliate Marketing MLM System - Build Passive Income from Referrals' => 'Affiliate Marketing & Network System - Build Passive Income from Referrals',
        'แพคเกจเริ่มต้นที่เหมาะสำหรับสมาชิกใหม่ เริ่มต้นธุรกิจ MLM ได้ง่ายๆ' => 'แพคเกจเริ่มต้นที่เหมาะสำหรับสมาชิกใหม่ เริ่มต้นธุรกิจเครือข่ายได้ง่ายๆ',
        'ระบบ Multi-level Marketing ส่วนตัว สามารถกำหนดแผนและคอมมิชชั่นเอง' => 'ระบบสายงานส่วนตัว สามารถกำหนดแผนและคอมมิชชั่นเอง',
        'สร้างรายได้แบบพาสซีฟด้วยระบบ Affiliate Marketing MLM ที่ทันสมัย' => 'สร้างรายได้แบบพาสซีฟด้วยระบบ Affiliate Marketing และสายงานที่ทันสมัย',
        'Build passive income with modern Affiliate Marketing MLM system' => 'Build passive income with a modern Affiliate Marketing & Network system',
        'ติดต่อเราเพื่อสอบถามข้อมูลเกี่ยวกับระบบ Affiliate Marketing MLM' => 'ติดต่อเราเพื่อสอบถามข้อมูลเกี่ยวกับระบบ Affiliate Marketing และสายงาน',
        'สมัครสมาชิก, register affiliate, MLM signup, เริ่มต้นธุรกิจ MLM' => 'สมัครสมาชิก, register affiliate, network signup, เริ่มต้นธุรกิจเครือข่าย',
        'ระบบเครือข่ายการตลาดแบบหลายระดับ (MLM) ที่ครบครันและปรับแต่งได้' => 'ระบบธุรกิจเครือข่ายที่ครบครันและปรับแต่งได้',
        'ระบบ Affiliate Marketing MLM - สร้างรายได้แบบพาสซีฟจากการแนะนำ' => 'ระบบ Affiliate Marketing และสายงาน - สร้างรายได้แบบพาสซีฟจากการแนะนำ',
        'เกี่ยวกับเรา, ระบบ MLM, affiliate marketing ไทย, โอกาสธุรกิจ' => 'เกี่ยวกับเรา, ระบบสายงาน, affiliate marketing ไทย, โอกาสธุรกิจ',
        'affiliate network, MLM downline, network team, ลูกข่าย' => 'affiliate network, network downline, network team, ลูกข่าย',
        'Affiliate Marketing MLM System - Build Passive Income' => 'Affiliate Marketing & Network System - Build Passive Income',
        '<p>ระบบเครือข่ายการตลาดแบบหลายระดับ (MLM) ที่ออกแบบมา' => '<p>ระบบธุรกิจเครือข่ายที่ออกแบบมา',
        'เกี่ยวกับเรา - ระบบ Affiliate Marketing MLM อันดับ 1' => 'เกี่ยวกับเรา - ระบบ Affiliate Marketing และสายงาน อันดับ 1',
        'ระบบ Affiliate Marketing MLM - สร้างรายได้แบบพาสซีฟ' => 'ระบบ Affiliate Marketing และสายงาน - สร้างรายได้แบบพาสซีฟ',
        'Default MLM commission plan using global settings' => 'Default network commission plan using global settings',
        'เทมเพลตสวยงามสำหรับแม่ทีม MLM พร้อมฟีเจอร์ครบครัน' => 'เทมเพลตสวยงามสำหรับแม่ทีมสายงาน พร้อมฟีเจอร์ครบครัน',
        'commission, รายได้, passive income, MLM earnings' => 'commission, รายได้, passive income, network earnings',
        'ติดต่อเรา, สอบถามข้อมูล, support, MLM contact' => 'ติดต่อเรา, สอบถามข้อมูล, support, network contact',
        'dashboard, affiliate dashboard, MLM dashboard' => 'dashboard, affiliate dashboard, network dashboard',
        'เกี่ยวกับเรา - ระบบ Affiliate Marketing MLM' => 'เกี่ยวกับเรา - ระบบ Affiliate Marketing และสายงาน',
        'ติดต่อเรา - สอบถามข้อมูลระบบ Affiliate MLM' => 'ติดต่อเรา - สอบถามข้อมูลระบบ Affiliate และสายงาน',
        'กระเป๋าสำหรับเก็บเงินคอมมิชชัน MLM รอจ่าย' => 'กระเป๋าสำหรับเก็บเงินคอมมิชชันสายงานรอจ่าย',
        'ระบบ Affiliate Marketing & MLM ระดับ Pro' => 'ระบบ Affiliate Marketing & สายงาน ระดับ Pro',
        'กระเป๋าเก็บเงินสำหรับจ่าย MLM Commission' => 'กระเป๋าเก็บเงินสำหรับจ่ายคอมมิชชันสายงาน',
        'สมาชิกในเครือข่าย - ระบบ Affiliate MLM' => 'สมาชิกในเครือข่าย - ระบบ Affiliate และสายงาน',
        '<h3>ระบบ MLM ที่สมบูรณ์แบบที่สุด</h3>' => '<h3>ระบบธุรกิจเครือข่ายที่สมบูรณ์แบบที่สุด</h3>',
        'กระจายค่าคอม affiliate เข้าระบบ MLM' => 'กระจายค่าคอม affiliate เข้าระบบสายงาน',
        'เทมเพลต Premium - MLM Affiliate' => 'เทมเพลต Premium - สายงาน Affiliate',
        'ก้าวเข้าสู่ระบบ MLM ที่ดีที่สุด' => 'ก้าวเข้าสู่ระบบสายงานที่ดีที่สุด',
        'ระบบ MLM / เครือข่ายแบบครบวงจร' => 'ระบบธุรกิจเครือข่ายแบบครบวงจร',
        'ระบบ MLM ของเรามีความโดดเด่น:' => 'ระบบสายงานของเรามีความโดดเด่น:',
        'ตั้งค่าการจ่ายคอมมิชชัน MLM' => 'ตั้งค่าการจ่ายคอมมิชชันสายงาน',
        'Default Thaiprompt MLM Plan' => 'Default Thaiprompt network plan',
        'กองทุน MLM มีเงินไม่พอจ่าย' => 'กองทุนสายงานมีเงินไม่พอจ่าย',
        'แผน MLM มาตรฐาน Thaiprompt' => 'แผนสายงานมาตรฐาน Thaiprompt',
        'Enable/Disable MLM System' => 'Enable/Disable Network System',
        'ดูสายงานและโครงสร้าง MLM' => 'ดูผังสายงานและโครงสร้างทีม',
        'Clawback MLM Commission' => 'Clawback คอมมิชชันสายงาน',
        'จัดการผู้สนใจสมัคร MLM' => 'จัดการผู้สนใจสมัครเข้าสายงาน',
        'กองทุน MLM Commission' => 'กองทุนคอมมิชชันสายงาน',
        'เข้าถึง MLM Dashboard' => 'เข้าถึงแดชบอร์ดสายงาน',
        'จัดการแผนการตลาด MLM' => 'จัดการแผนการตลาดสายงาน',
        'ระบบ MLM / เครือข่าย' => 'ระบบธุรกิจเครือข่าย',
        'กองทุนคอมมิชชัน MLM' => 'กองทุนคอมมิชชันสายงาน',
        'หักคืนคอมมิชชัน MLM' => 'หักคืนคอมมิชชันสายงาน',
        'เริ่มต้นธุรกิจ MLM' => 'เริ่มต้นธุรกิจเครือข่าย',
        '📊 MLM & Affiliate' => '📊 สายงาน & Affiliate',
        'จ่ายคอมมิชชัน MLM' => 'จ่ายคอมมิชชันสายงาน',
        'จัดการผู้สนใจ MLM' => 'จัดการผู้สนใจสายงาน',
        'จัดการตั้งค่า MLM' => 'จัดการตั้งค่าสายงาน',
        'จัดการสมาชิก MLM' => 'จัดการสมาชิกสายงาน',
        'เปิด/ปิดระบบ MLM' => 'เปิด/ปิดระบบสายงาน',
        'ระบุชื่อระบบ MLM' => 'ระบุชื่อระบบสายงาน',
        'MLM System Name' => 'Network System Name',
        'แผนการตลาด MLM' => 'แผนการตลาดธุรกิจเครือข่าย',
        'เงินกองทุน MLM' => 'เงินกองทุนสายงาน',
        'คอมมิชชัน MLM' => 'คอมมิชชันสายงาน',
        'จัดการแผน MLM' => 'จัดการแผนสายงาน',
        '📊 MLM System' => '📊 ระบบสายงาน',
        'ดูสายงาน MLM' => 'ดูผังสายงาน',
        'ดูรายงาน MLM' => 'ดูรายงานสายงาน',
        'ชื่อระบบ MLM' => 'ชื่อระบบสายงาน',
        'ตั้งค่า MLM' => 'ตั้งค่าสายงาน',
        'กองทุน MLM' => 'กองทุนสายงาน',
        'ระบบ MLM' => 'ระบบสายงาน',
        'หนี้ MLM' => 'หนี้คอมสายงาน',
        'คอม MLM' => 'คอมสายงาน',
        'ดู MLM' => 'ดูสายงาน',    ];

    private const THAI = '\x{0E00}-\x{0E7F}';

    /** "MLM" ที่ยืนเดี่ยว (ไม่ใช่ส่วนหนึ่งของรหัส/คีย์) */
    private const WORD = '(?<![A-Za-z0-9_\-])MLM(?![A-Za-z0-9_\-])';

    public static function contains(?string $text): bool
    {
        return $text !== null && (
            preg_match('/'.self::WORD.'/u', $text) === 1
            || preg_match('/multi[\s\-]?level\s+marketing/iu', $text) === 1
        );
    }

    public static function clean(?string $text): ?string
    {
        if ($text === null || ! self::contains($text)) {
            return $text;
        }

        $trimmed = trim($text);
        if (isset(self::WHOLE[$trimmed])) {
            return str_replace($trimmed, self::WHOLE[$trimmed], $text);
        }

        $text = strtr($text, self::PHRASES);

        $thai = self::THAI;
        $word = self::WORD;
        $rules = [
            // ชื่อเต็มภาษาอังกฤษ (มีวงเล็บ MLM ต่อท้ายก็เอาออกด้วย)
            '/multi[\s\-]?level\s+marketing(\s*\(MLM\))?/iu' => 'Network Marketing',
            '/Affiliate Marketing\s+'.$word.'/u' => 'Affiliate Marketing และสายงาน',
            '/\(\s*'.$word.'\s*\)/u' => '',
            // อยู่ติดคำไทยข้างหน้า → "ระบบ MLM" = "ระบบสายงาน"
            '/(['.$thai.'])\s*'.$word.'/u' => '$1สายงาน',
            // คำไทยตามหลัง → "MLM ที่..." = "สายงานที่..."
            '/'.$word.'\s*(?=['.$thai.'])/u' => 'สายงาน',
            // ที่เหลือเป็นบริบทอังกฤษ
            '/'.$word.'/u' => 'Network',
        ];
        foreach ($rules as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        // วงเล็บว่างที่เหลือจากการตัด (MLM) ออก → ช่องว่างซ้อน
        return preg_replace('/ {2,}/u', ' ', $text) ?? $text;
    }

    /**
     * ข้อความ JSON (เช่น features / tags) — เดินทุกค่า string แล้ว encode กลับแบบเดียวกับ cast array ของ Laravel
     */
    public static function cleanJson(?string $json): ?string
    {
        if ($json === null || $json === '') {
            return $json;
        }
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return $json;
        }
        $changed = false;
        array_walk_recursive($data, function (&$value) use (&$changed) {
            if (is_string($value) && self::contains($value)) {
                $value = self::clean($value);
                $changed = true;
            }
        });

        return $changed ? json_encode($data) : $json;
    }
}
