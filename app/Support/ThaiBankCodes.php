<?php

namespace App\Support;

/**
 * 🏦 รหัสธนาคารไทย 3 หลัก (มาตรฐาน ธปท./ITMX) — ใช้กับ API โอนเงินระหว่างธนาคาร
 *
 * บัญชีรับเงินของผู้ใช้เก็บชื่อธนาคารเป็นข้อความ (เลือกจากรายการในหน้า "บัญชีรับเงิน")
 * และบางแถวมี bank_code เป็นตัวย่อ (KBANK, SCB …) จากแอป — resolve() แปลงทุกแบบเป็นรหัส 3 หลัก
 */
final class ThaiBankCodes
{
    /** ตัวย่อ => รหัส 3 หลัก */
    public const CODES = [
        'BBL' => '002',
        'KBANK' => '004',
        'KTB' => '006',
        'TTB' => '011',
        'SCB' => '014',
        'CITI' => '017',
        'SMBC' => '018',
        'SCBT' => '020',
        'CIMB' => '022',
        'UOB' => '024',
        'BAY' => '025',
        'GSB' => '030',
        'HSBC' => '031',
        'GHB' => '033',
        'BAAC' => '034',
        'MHCB' => '039',
        'IBANK' => '066',
        'TISCO' => '067',
        'KKP' => '069',
        'ICBC' => '070',
        'TCD' => '071',
        'LHB' => '073',
    ];

    /**
     * รายชื่อธนาคารให้เลือกตอนเพิ่ม "บัญชีรับเงิน" (ตัวย่อ => ชื่อที่บันทึกลงบัญชี)
     * 💰 (2026-12-23) แหล่งเดียวของเว็บ (หน้าบัญชีรับเงิน) และแอป (API wallet/withdraw/info → banks)
     */
    public const PAYOUT_BANKS = [
        'BBL' => 'ธนาคารกรุงเทพ',
        'KBANK' => 'ธนาคารกสิกรไทย',
        'SCB' => 'ธนาคารไทยพาณิชย์',
        'KTB' => 'ธนาคารกรุงไทย',
        'BAY' => 'ธนาคารกรุงศรีอยุธยา',
        'TTB' => 'ธนาคารทหารไทยธนชาต',
        'GSB' => 'ธนาคารออมสิน',
        'GHB' => 'ธนาคารอาคารสงเคราะห์',
        'BAAC' => 'ธนาคารเพื่อการเกษตรและสหกรณ์การเกษตร',
        'KKP' => 'ธนาคารเกียรตินาคินภัทร',
        'CIMB' => 'ธนาคารซีไอเอ็มบีไทย',
        'TISCO' => 'ธนาคารทิสโก้',
        'UOB' => 'ธนาคารยูโอบี',
        'LHB' => 'ธนาคารแลนด์ แอนด์ เฮ้าส์',
        'ICBC' => 'ธนาคารไอซีบีซี (ไทย)',
    ];

    /** คำในชื่อธนาคาร (ตัวเล็ก ไม่มีช่องว่าง) => ตัวย่อ — เรียงจากเจาะจงไปกว้าง */
    private const NAME_HINTS = [
        'ทหารไทยธนชาต' => 'TTB',
        'ทีเอ็มบีธนชาต' => 'TTB',
        'ธนชาต' => 'TTB',
        'ทหารไทย' => 'TTB',
        'ttb' => 'TTB',
        'tmb' => 'TTB',
        'ไทยพาณิชย์' => 'SCB',
        'siamcommercial' => 'SCB',
        'กสิกร' => 'KBANK',
        'kasikorn' => 'KBANK',
        'กรุงไทย' => 'KTB',
        'krungthai' => 'KTB',
        'กรุงศรี' => 'BAY',
        'krungsri' => 'BAY',
        'ayudhya' => 'BAY',
        'กรุงเทพ' => 'BBL',
        'bangkokbank' => 'BBL',
        'ออมสิน' => 'GSB',
        'governmentsavings' => 'GSB',
        'อาคารสงเคราะห์' => 'GHB',
        'housingbank' => 'GHB',
        'เพื่อการเกษตร' => 'BAAC',
        'ธ.ก.ส' => 'BAAC',
        'ธกส' => 'BAAC',
        'เกียรตินาคิน' => 'KKP',
        'kiatnakin' => 'KKP',
        'ซีไอเอ็มบี' => 'CIMB',
        'ทิสโก้' => 'TISCO',
        'ยูโอบี' => 'UOB',
        'แลนด์แอนด์เฮ้าส์' => 'LHB',
        'แลนด์แอนด์เฮาส์' => 'LHB',
        'landandhouse' => 'LHB',
        'lhbank' => 'LHB',
        'ไอซีบีซี' => 'ICBC',
        'อิสลาม' => 'IBANK',
        'islamic' => 'IBANK',
        'ไทยเครดิต' => 'TCD',
        'thaicredit' => 'TCD',
        'ซิตี้แบงก์' => 'CITI',
        'citibank' => 'CITI',
        'สแตนดาร์ดชาร์เตอร์ด' => 'SCBT',
        'standardchartered' => 'SCBT',
        'เอชเอสบีซี' => 'HSBC',
        'มิซูโฮ' => 'MHCB',
        'mizuho' => 'MHCB',
        'ซูมิโตโม' => 'SMBC',
        'sumitomo' => 'SMBC',
    ];

    /**
     * หารหัส 3 หลักจาก bank_code (3 หลักหรือตัวย่อ) แล้วค่อยจากชื่อธนาคาร
     *
     * @return string|null null = ระบุธนาคารไม่ได้ (โอนอัตโนมัติไม่ได้ ต้องโอนเอง)
     */
    public static function resolve(?string $bankCode, ?string $bankName): ?string
    {
        $code = strtoupper(trim((string) $bankCode));
        if ($code !== '') {
            if (preg_match('/^\d{3}$/', $code) && in_array($code, self::CODES, true)) {
                return $code;
            }
            if (isset(self::CODES[$code])) {
                return self::CODES[$code];
            }
            if ($code === 'LH' || $code === 'LHBANK') {
                return self::CODES['LHB'];
            }
        }

        $name = mb_strtolower(preg_replace('/[\s\-\(\)\.]+/u', '', (string) $bankName) ?? '');
        if ($name === '') {
            return null;
        }

        foreach (self::NAME_HINTS as $hint => $abbr) {
            $needle = mb_strtolower(str_replace(['.', ' '], '', $hint));
            if ($needle !== '' && str_contains($name, $needle)) {
                return self::CODES[$abbr];
            }
        }

        // ตัวย่อตรงตัว เช่น "SCB", "KBANK"
        $upper = strtoupper($name);

        return self::CODES[$upper] ?? null;
    }
}
