<?php

namespace App\Services\Eve;

use App\Models\ClassroomCourse;
use App\Models\MlmGlobalSetting;
use App\Models\VendorPackage;
use App\Models\WalletSetting;
use App\Services\ConsumerTreeReadService;
use App\Services\Escrow\EscrowService;
use App\Services\Eve\Concerns\FormatsForPrompt;
use App\Services\GpSplitService;
use App\Services\ManagementTreeService;
use App\Services\Pricing\NewShopGpFree;
use App\Services\Pricing\PricingEngine;
use App\Services\RiderAccountService;
use App\Services\Seller\SellerApplicationService;
use App\Services\SellerPayoutService;
use App\Services\ServiceTrades\JobPayments;
use App\Services\Shop\ExpressDeliveryService;
use App\Services\Wallet\WithdrawalTaxService;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use Throwable;

/**
 * 📖 ความรู้กลางของน้อง Eve: ระบบทำงานอย่างไร (ผัง คอมมิชชั่น ถอนเงิน KYC ไรเดอร์ ร้านค้า ตั๋วช่วยเหลือ)
 *
 * ต่างจาก EveMemberBrain ตรงที่ "ไม่มีข้อมูลของใครเลย" → คนที่ยังไม่ล็อกอินก็ถามได้
 * ตัวเลขทุกตัวอ่านจากค่าที่แอดมินตั้งไว้จริง ห้ามเขียนเลขตายตัวที่ตั้งค่าได้
 *
 * ⚠️ ห้ามสัญญารายได้ ห้ามยกตัวอย่างยอดเงินที่จะได้ และห้ามพูดถึงบัญชีภายในของแพลตฟอร์ม (GpSplitService::config มีไอดีผู้รับเงิน)
 */
class EveKnowledge
{
    use FormatsForPrompt;

    /** คำถามที่ควรส่งต่อให้คนดูแล (แจ้งปัญหา / ขอคุยกับทีมงาน) */
    public const SUPPORT_PATTERN = '/(ทิกเก็ต|ทิคเก็ต|(?<![a-z])ticket|ตั๋ว(?!หนัง|เครื่องบิน|รถ|คอนเสิร์ต)|(ติดต่อ|คุยกับ|เรียก|ขอสาย|ปรึกษา|ถาม).{0,6}(ทีมงาน|แอดมิน|เจ้าหน้าที่|พนักงาน|คนจริง|ซัพพอร์ต)|แจ้ง(ปัญหา|เรื่อง|ทีมงาน|แอดมิน)|ร้องเรียน|เงินหาย|เงิน(ยัง)?ไม่เข้า|ยอด(ยัง)?ไม่เข้า|โดนโกง|ถูกโกง|ใช้(งาน)?ไม่ได้|เข้า(ระบบ|เว็บ|แอป)?ไม่ได้|กดไม่ได้|เปิดไม่ได้|ขึ้น(ว่า)?(error|เออเร่อ|ผิดพลาด)|(?<![a-z])(bug|error)(?![a-z])|บั๊ก|ระบบ(ล่ม|พัง|ค้าง|ผิด|มีปัญหา)|(ยัง)?ไม่ได้รับ(เงิน|ของ|สินค้า|พัสดุ|รหัส|otp))/iu';

    private const COMMISSION_PATTERN = '/(ค่าคอม|คอมมิ|commission|ค่าแนะนำ|ค่าบริหาร|ได้เงินยังไง|ได้เงินจาก|ทำเงิน|หาเงิน|เส้นทางเศรษฐี|หารายได้|สร้างรายได้|รายได้.{0,12}(ยังไง|อย่างไร|จาก)|แผน(รายได้|ธุรกิจ|การตลาด|การจ่าย)|(เริ่ม|ทำ)(ทำ)?งาน(ยังไง|อย่างไร)|เริ่มต้นยังไง|ต้องทำอะไรบ้าง|ชวน(เพื่อน|คน)|แนะนำเพื่อน|ลิงก์(แนะนำ|เชิญ|ชวน)|affiliate|แอฟฟิลิ)/iu';

    private const WITHDRAW_PATTERN = '/(ถอนเงิน|ถอนได้|ถอนไม่|ขอถอน|เบิกเงิน|ถอนขั้นต่ำ|ค่าธรรมเนียม.{0,6}ถอน|ภาษี.{0,10}ถอน|ถอน.{0,10}ภาษี|หัก ?ณ ?ที่จ่าย|รอบ(จ่าย|โอน|ถอน))/u';

    private const KYC_PATTERN = '/(e?-?kyc|เควายซี|ยืนยัน(ตัวตน|บัตร)|ยืนยันตัว|บัตรประชาชน|ส่งบัตร)/iu';

    private const BOT_PATTERN = '/(แชทบอท|บอท ?แชท|แชตบอต|chat ?bot|ai ?bot|บอท ?ai|(ตลาด|เช่า|สร้าง|ตั้งค่า|ระบบ|ใช้)บอท|บอท(ตอบ|ของฉัน))/iu';

    /** วิธีส่งของร้าน e-commerce และส่งของด่วน (ผู้ซื้อเรียกคนส่งเอง) */
    private const DELIVERY_PATTERN = '/(ส่ง(ของ)?ด่วน|(เรียก|หา|จ้าง)คนส่ง|คนส่งของ|ค่าเรียก(คนส่ง)?(?!ช่าง|แม่บ้าน|บริการ)|วิธี(การ)?(จัด)?ส่ง(?!งาน|เอกสาร|บัตร)|(จัด)?ส่งแบบไหน)/u';

    private const ZONE_PATTERN = '/((?:ผู้จัดการ|หัวหน้า|ผู้ดูแล)(?:ประจำ)?(?:เขต|อำเภอ|โซน)|แผนที่เขต|เขต(?:ดูแล|ว่าง|ที่ว่าง|ของฉัน)|(?:จอง|เลือก|ดูแล|สมัคร)(?:ทั้ง)?(?:เขต|อำเภอ|โซน))/u';

    /** ถามเรื่องเงินของการเรียกช่าง/งานบริการ (ค่าเรียก ค่างาน จ่ายแบบไหน) — แค่หาช่างให้หน้าเว็บตอบแทน */
    private const SERVICE_PATTERN = '/(ค่า(งาน|จ้าง|แรง)|ค่า(ธรรมเนียม)?(ใน)?(การ)?เรียก(ช่าง|บริการ|แม่บ้าน)|(จ่าย|โอน|ชำระ|พัก|คืน|หัก|มัดจำ).{0,14}(ช่าง|แม่บ้าน|ผู้ให้บริการ|หมอนวด)|(ช่าง|แม่บ้าน|ผู้ให้บริการ|หมอนวด|งานบริการ).{0,16}(ค่าธรรมเนียม|จ่าย(ยังไง|อย่างไร|ก่อน|เงิน|ผ่าน)|โดนหัก|หัก(กี่|เท่า|เปอร์)|gp|จีพี|ได้เงิน|เงินเข้า))/iu';

    /** ถามเรื่องสอบหรืออบรมก่อนเริ่มงาน (ไม่ใช่ สอบถาม ตรวจสอบ ทดสอบ หรือหาซื้อหนังสือสอบ) */
    public const TRAINING_PATTERN = '/^(?!.*(หนังสือ|ติวเตอร์|แนวข้อสอบ|ก\.?พ\.?(?![ก-๙])|โอเน็ต|มหาลัย|มหาวิทยาลัย|ใบขับขี่.{0,6}สอบ|สอบ.{0,6}ใบขับขี่)).*((?<!ตรวจ|ทด|กระ|ไต่|สืบ)สอบ(?!ถาม|สวน|ปาก|บัญชี|เทียบ)|แบบทดสอบ|(ต้อง|บังคับ).{0,10}(อบรม|(เข้า|เรียน|ผ่าน|จบ|ลง)คอร์ส|เข้าเรียน|(?<!ร้อง|โรง)เรียน(?=ก่อน|ไหม|หรือ|มั้ย|อะไร|คอร์ส|กี่|บท|ให้ครบ|จบ|$))|(คอร์ส|อบรม|(?<!ร้อง|โรง)เรียน).{0,16}(บังคับ|ก่อน(ถึง|จึง|เปิด|รับ|เริ่ม|ขาย|วิ่ง|สมัคร)))/u';

    public function __construct(
        private readonly ConsumerTreeReadService $consumerTree,
        private readonly GpSplitService $gpSplit,
        private readonly WithdrawalTaxService $tax,
        private readonly PricingEngine $pricing,
        private readonly SellerApplicationService $applications,
        private readonly RiderAccountService $riders,
        private readonly EveTrainingRule $training,
        private readonly ExpressDeliveryService $express,
        private readonly SellerPayoutService $payouts,
    ) {}

    /**
     * ข้อความนี้ถามความรู้เรื่องไหนบ้าง
     *
     * @return array<int,string>
     */
    public function detectTopics(string $message): array
    {
        $rules = [
            'tree' => EveMemberBrain::TEAM_PATTERN,
            'commission' => self::COMMISSION_PATTERN,
            'withdraw' => self::WITHDRAW_PATTERN,
            'kyc' => self::KYC_PATTERN,
            'rider' => EveMemberBrain::RIDER_PATTERN,
            'shop' => EveMemberBrain::SHOP_PATTERN,
            'bot' => self::BOT_PATTERN,
            'zone' => self::ZONE_PATTERN,
            'service' => self::SERVICE_PATTERN,
            'delivery' => self::DELIVERY_PATTERN,
            'ticket' => self::SUPPORT_PATTERN,
            'training' => self::TRAINING_PATTERN,
        ];

        $topics = array_keys(array_filter($rules, fn (string $pattern) => preg_match($pattern, $message) === 1));

        // ถามว่าได้เงินจากอะไร ต้องอธิบายผังด้วยเสมอ เพราะคอมมิชชั่นจ่ายตามผัง
        if (in_array('commission', $topics, true) && ! in_array('tree', $topics, true)) {
            $topics[] = 'tree';
        }

        return $topics;
    }

    /**
     * บล็อกความรู้ใส่ prompt (ว่าง = ข้อความไม่ได้ถามเรื่องพวกนี้)
     *
     * @param  array<int,string>|null  $topics  หัวข้อที่ EveIntentResolver อ่านไว้แล้ว (null = จับจากข้อความเอง)
     */
    public function buildBlockFor(string $message, ?array $topics = null): string
    {
        $lines = [];
        $topics ??= $this->detectTopics($message);
        foreach ($topics as $topic) {
            try {
                $lines = array_merge($lines, match ($topic) {
                    'tree' => $this->treeLines(),
                    'commission' => $this->commissionLines(),
                    'withdraw' => $this->withdrawLines(),
                    'kyc' => $this->kycLines(),
                    // ถามเรื่องสอบด้วย = บรรทัดย่อถูกแทนด้วยกติกาเต็มของ training ไม่ส่งซ้ำ
                    'rider' => $this->riderLines(! in_array('training', $topics, true)),
                    'shop' => $this->shopLines(! in_array('training', $topics, true)),
                    'training' => $this->training->detailLines($this->training->rolesIn($message, $topics)),
                    'bot' => $this->botLines(),
                    'zone' => $this->zoneLines(),
                    'service' => $this->serviceLines(),
                    'delivery' => $this->deliveryLines(),
                    'ticket' => $this->ticketLines(),
                    default => [],
                });
            } catch (Throwable $e) {
                report($e);   // เรื่องเดียวอ่านค่าตั้งไม่ได้ ต้องไม่ทำให้เรื่องอื่นหาย
            }
        }

        if ($lines === []) {
            return '';
        }

        return "[📖 ความรู้เรื่องระบบ ใช้อธิบายได้เลย เป็นกติกาจริงตามที่ตั้งไว้ตอนนี้]\n- "
            .implode("\n- ", $lines)
            ."\nอธิบายเท่าที่ถาม ใช้คำง่ายๆ และห้ามสัญญาว่าจะได้รายได้เท่าไร ห้ามยกตัวอย่างยอดเงินที่จะได้.";
    }

    /**
     * @return array<int,string>
     */
    private function treeLines(): array
    {
        $rates = collect($this->consumerTree->rates())
            ->filter(fn ($r) => $r['percentage'] > 0)
            ->map(fn ($r) => "ชั้น {$r['level']} ได้ {$this->num($r['percentage'])}%")
            ->implode(' · ');

        $lines = [
            'สมาชิกมี 2 ผัง แยกกัน คือ ผังผู้บริโภค (PV) ทุกคนมี และผังผู้บริหาร มีเฉพาะนักธุรกิจ',
            'ผังผู้บริโภค: ลึก '.ConsumerTreeReadService::MAX_LEVELS.' ชั้น ได้คอมมิชชั่นจากคะแนน PV ของคนในสาย'
                .($rates !== '' ? ' ('.$rates.' ของ PV)' : ''),
            'PV คือคะแนนที่ติดมากับสินค้าหรือบริการที่ซื้อ แต่ละชิ้นให้ PV ไม่เท่ากัน',
            'ผังผู้บริหาร: ลึก '.ManagementTreeService::MAX_LEVELS.' ชั้น ได้ค่าบริหารสายงานจากส่วนแบ่งค่า GP ค่าเที่ยวไรเดอร์ และค่าหิ้วของออเดอร์ในสาย รวมถึงค่า GP ของงานช่างที่ลูกค้าจ่ายผ่านแพลตฟอร์ม ผังนี้ไม่ต้องรักษายอด',
            'อัปเกรดเป็นนักธุรกิจ: ไม่มีค่าใช้จ่าย ลูกค้าพิมพ์บอกว่า "อัปเกรดเป็นนักธุรกิจ" ระบบทำให้ทันที หรือกดปุ่มอัปเกรดบนแดชบอร์ด หรือใส่รหัสผู้แนะนำเองที่หน้า "ผังผู้บริหาร" (ห้ามบอกว่าอัปเกรดให้แล้ว ถ้าลูกค้ายังไม่ได้พิมพ์ขอ)',
            'เปลี่ยนกลับจากนักธุรกิจเป็นผู้บริโภคเองไม่ได้ ต้องให้ทีมงานทำผ่านตั๋วช่วยเหลือ',
            'ชวนคนเข้าสาย: คัดลอกลิงก์แนะนำหรือ QR ไปให้เพื่อนสมัคร คนที่สมัครผ่านลิงก์จะอยู่ใต้สายของคนชวน',
            'ย้ายทีม/ย้ายสาย: ยื่นคำขอที่หน้าโอนย้ายทีม ย้ายเองทันทีไม่ได้ ต้องผ่านขั้นตอนอนุมัติ',
        ];

        if (MlmGlobalSetting::get('volume_retention_enabled', true)) {
            array_splice($lines, 3, 0, [sprintf(
                'รักษายอด (ใช้กับผังผู้บริโภคเท่านั้น): ต้องมี PV ของตัวเองอย่างน้อย %s PV ต่อเดือน มีช่วงผ่อนผัน %d วันหลังซื้อครั้งล่าสุด ถ้าไม่ถึงจะไม่ได้คอมมิชชั่นจากผังนี้ในช่วงนั้น แต่ไม่เสียสายงาน',
                $this->num(MlmGlobalSetting::get('volume_retention_monthly_pv', 100)),
                (int) MlmGlobalSetting::get('volume_retention_grace_days', 7)
            )]);
        }

        return $lines;
    }

    /**
     * @return array<int,string>
     */
    private function commissionLines(): array
    {
        $gp = $this->gpSplit->config();
        $lines = [
            'ทางได้รายได้ของสมาชิก: คอมมิชชั่นจากผังผู้บริโภค · ค่าบริหารสายงานจากผังผู้บริหาร (เฉพาะนักธุรกิจ) · เปิดร้านขายของ · วิ่งงานไรเดอร์',
            'เริ่มต้น: สมัครสมาชิก แล้วคัดลอกลิงก์แนะนำไปชวนเพื่อน ยืนยันตัวตน (KYC) ไว้ก่อนจะได้ถอนเงินได้ทันที',
            'แชร์ลิงก์สินค้า: ลิงก์สินค้าอย่างเดียวไม่ได้ค่าคอม คนซื้อต้องอยู่ในสายงานของเรา และสินค้านั้นต้องมี PV จึงได้ตามผังผู้บริโภค ให้ชวนเขาสมัครผ่านลิงก์แนะนำก่อน',
            'รายได้เข้ากระเป๋าเงินในระบบ ดูรายการได้ที่หน้าคอมมิชชั่น ออเดอร์ที่ถูกยกเลิกหรือคืนเงินจะไม่ได้คอมมิชชั่น',
        ];

        if ($gp['enabled'] && $gp['management_percent'] > 0) {
            $lines[] = 'ค่าบริหารสายงาน: '.$this->num($gp['management_percent']).'% ของค่า GP ในออเดอร์ แบ่งให้นักธุรกิจตามชั้นในผังผู้บริหาร จ่ายหลังออเดอร์ส่งสำเร็จและพ้นช่วงคืนสินค้าแล้ว';
            $lines[] = 'ค่าเที่ยวไรเดอร์และค่าหิ้วก็แบ่งให้ผังผู้บริหารด้วย: นักธุรกิจทุกชั้นรวมกันได้ '.$this->num(GpSplitService::riderFeePercent((float) $gp['management_percent'])).'% ของค่าเที่ยวหรือค่าหิ้ว จ่ายเมื่องานส่งสำเร็จ (ไรเดอร์ได้ส่วนของตัวเองครบก่อนเสมอ)';
            $lines[] = 'งานช่างและงานบริการที่ลูกค้าจ่ายค่างานผ่านแพลตฟอร์ม: ค่า GP แบ่งด้วยสัดส่วนเดียวกับออเดอร์ร้านค้า จ่ายเมื่อค่างานจ่ายให้ผู้ให้บริการแล้ว ถ้าจ่ายกันเองไม่มีค่า GP จึงไม่มีส่วนแบ่ง';
        }
        $lines[] = 'คอมมิชชั่นและผังสายงานดูดวงย้ายไปดูที่เว็บจันทราแล้ว เข้าจากเมนู "ดูดวง - ปันผล"';

        return $lines;
    }

    /**
     * @return array<int,string>
     */
    private function withdrawLines(): array
    {
        $lines = ['ถอนเงิน: หน้ากระเป๋าเงิน > ถอนเงิน ต้องมีอีเมลในโปรไฟล์ ผ่านการยืนยันตัวตน (KYC) และมีบัญชีรับเงินที่ชื่อตรงกับชื่อที่ยืนยันตัวตนไว้'];

        $min = (float) WalletSetting::get('withdrawal_min_amount', 0);
        $max = (float) WalletSetting::get('withdrawal_max_amount', 0);
        if ($min > 0 || $max > 0) {
            $lines[] = 'ยอดถอนต่อครั้ง: '.implode(' · ', array_filter([
                $min > 0 ? 'ขั้นต่ำ '.$this->baht($min) : '',
                $max > 0 ? 'สูงสุด '.$this->baht($max) : '',
            ]));
        }

        if ($summary = $this->tax->summary()) {
            $lines[] = 'ภาษีตอนถอน: '.$this->safeText($summary, 300);
        }
        $lines[] = 'ค่าธรรมเนียมถอน: '.app(\App\Services\WithdrawalService::class)->feeText();
        $lines[] = 'รอบโอน: '.\App\Support\Wallet\PayoutRound::summary().' ('.\App\Support\Wallet\PayoutRound::CUTOFF_TEXT.') ดูสถานะได้ที่หน้าคำขอถอนเงินของฉัน';
        $lines[] = 'กระเป๋าแยกเป็นใบ: ส่วนตัว ร้านตลาดไทยพร้อม ร้าน e-commerce ไรเดอร์ (เห็นเฉพาะใบที่ใช้) ย้ายเงินจากกระเป๋าร้าน/ไรเดอร์เข้ากระเป๋าส่วนตัวได้ที่หน้ากระเป๋าเงิน เงินเข้าทันที ย้ายกลับไม่ได้ ('.app(\App\Services\Wallet\OwnWalletTransferService::class)->feeText().') · กระเป๋าส่วนตัวโอนให้กระเป๋าส่วนตัวของสมาชิกอื่นได้ · ตั้งบัญชีรับเงินแยกแต่ละใบได้ที่หน้าบัญชีรับเงิน หรือใช้บัญชีเดียวกันทั้งหมด';

        return $lines;
    }

    /**
     * @return array<int,string>
     */
    private function kycLines(): array
    {
        return [
            'KYC คือการยืนยันตัวตน ทุกบัญชีต้องผ่านก่อนถอนเงิน ร้าน e-commerce และไรเดอร์ต้องผ่านก่อนเริ่มงาน ส่วนการซื้อของและเปิดร้านตลาดไทยพร้อมไม่ต้องใช้',
            'วิธีทำ: เข้าหน้ายืนยันตัวตน ถ่ายบัตรประชาชนหรือใบขับขี่ที่ยังไม่หมดอายุ แล้วถ่ายหน้าตัวเองคู่กับบัตร ถ่ายในที่สว่าง เห็นบัตรครบทั้งใบ ไม่มีแสงสะท้อน',
            'ผลตรวจ: ทีมงานตรวจภายใน 1-3 วันทำการ แจ้งผลในการแจ้งเตือน ถ้าไม่ผ่านดูเหตุผลแล้วส่งใหม่ได้',
            'ห้ามให้ลูกค้าส่งรูปบัตรหรือเลขบัตรในแชทนี้ ให้ส่งในหน้ายืนยันตัวตนเท่านั้น',
        ];
    }

    /**
     * @return array<int,string>
     */
    private function riderLines(bool $withTraining = true): array
    {
        return [
            'สมัครไรเดอร์: กรอกใบสมัครที่หน้าสมัครเป็นไรเดอร์ อัปโหลดเอกสาร และผ่านการยืนยันตัวตน (KYC) แล้วรอทีมงานอนุมัติ',
            'เอกสาร: '.$this->riders->documentLabels(array_keys(RiderAccountService::DOCUMENT_TYPES)).' (ที่ต้องใช้จริงขึ้นกับยานพาหนะ)',
            'ยานพาหนะที่สมัครได้: '.implode(' · ', RiderAccountService::VEHICLE_TYPES),
            'การเปิดรับงาน รับงาน และอัปเดตสถานะส่งของ ทำในแอปเท่านั้น หน้าเว็บใช้ดูงาน รายได้ เอกสาร และตั้งค่า',
            'รายได้เข้ากระเป๋าเงินหลังส่งงานสำเร็จ แล้วถอนได้จากหน้ากระเป๋าเงิน',
            'ไรเดอร์ที่อนุมัติแล้วกดเปิดรับงานส่งของด่วนของร้าน e-commerce เพิ่มได้จากหน้าแดชบอร์ดไรเดอร์ งานนี้เป็นงานช่าง ค่าวิ่งตกลงกับผู้ซื้อเองและได้เต็มจำนวน',
            ...($withTraining ? $this->training->shortLines(ClassroomCourse::ROLE_RIDER) : []),
        ];
    }

    /**
     * 📦 การส่งของร้าน e-commerce (ส่งของด่วน = งานช่าง ไม่ใช่ไรเดอร์สูตรส่งอาหาร)
     *
     * @return array<int,string>
     */
    private function deliveryLines(): array
    {
        $fee = $this->num($this->express->callFee());

        return [
            'วิธีส่งของร้าน e-commerce: พัสดุ · ส่งของด่วน · รับที่ร้าน (เห็นเฉพาะวิธีที่ร้านเปิดไว้) ร้าน e-commerce ไม่มีไรเดอร์แบบส่งอาหาร ไรเดอร์ใช้กับร้านตลาดไทยพร้อม',
            "ส่งของด่วน: ตอนสั่งจ่ายแค่ค่าสินค้า ร้านแจ้งว่าของพร้อมแล้ว ผู้ซื้อกดเรียกคนส่งของที่หน้าคำสั่งซื้อ ค่าเรียก {$fee} บาทตัดจากกระเป๋าเงิน ไม่มีคนรับงานคืนเต็มจำนวน ค่าวิ่งตกลงและจ่ายกับคนส่งโดยตรง หรือจะไปรับที่ร้านเองก็ได้",
            'เงินค่าสินค้าของส่งของด่วนเข้าร้านเมื่อผู้ซื้อกดได้รับสินค้าแล้ว ถ้าไม่กด จะเข้าเองเมื่อครบ '.$this->num($this->payouts->expressConfirmHours()).' ชั่วโมงหลังของถึง',
        ];
    }

    /**
     * @return array<int,string>
     */
    private function shopLines(bool $withTraining = true): array
    {
        $exam = $this->training->active(ClassroomCourse::ROLE_SELLER);

        return [
            'เปิดร้านได้ 2 แบบ: ร้าน e-commerce (ส่งพัสดุทั่วประเทศ) สมัครที่หน้าสมัครเปิดร้าน และร้านตลาดไทยพร้อม (อาหารและของสดส่งใกล้บ้าน) สมัครที่หน้าสมัครผู้ขายตลาดไทยพร้อม',
            'ร้าน e-commerce: '.($this->applications->autoApproveEnabled() ? 'ระบบอนุมัติให้อัตโนมัติ' : 'ทีมงานตรวจคำขอก่อนเปิดร้าน')
                .($exam ? 'หลังสอบผ่านคอร์สผู้ขาย' : '')
                .' และเจ้าของร้านต้องผ่าน KYC · ค่า GP: '.$this->safeText($this->pricing->newStoreOfferText(), 200),
            'ร้านตลาดไทยพร้อม: '.($exam ? 'สมัครและลงเมนูได้เลย แต่กดเปิดร้านไม่ได้จนกว่าจะสอบผ่านคอร์สผู้ขาย' : 'ลงขายสินค้าได้เลย')
                .' ไม่ต้องรออนุมัติและไม่ต้องทำ KYC (ต้องทำก่อนถอนเงิน) ลงได้ร้านละไม่เกิน '.\App\Models\FreshMarketSeller::MAX_LISTINGS.' รายการ มากกว่านั้นต้องรอระบบอัปเกรดร้าน · ค่า GP: '.$this->safeText($this->pricing->newFreshShopOfferText(), 200),
            NewShopGpFree::MARKUP_NOTE,
            ...($withTraining ? $this->training->shortLines(ClassroomCourse::ROLE_SELLER) : []),
            ...Product\EveProductAccess::knowledgeLines(),
        ];
    }

    /**
     * @return array<int,string>
     */
    private function botLines(): array
    {
        $packages = VendorPackage::active()->ordered()->where('allow_ai_bot', true)->get()
            ->map(fn (VendorPackage $p) => $this->safeText($p->nameInSentence(), 60))->implode(', ');

        return [
            'ระบบบอทแชทและตลาดบอทเปิดให้เฉพาะร้าน e-commerce ที่ซื้อแพ็กเกจที่มีแชทบอท AI'
                .($packages !== '' ? ' ได้แก่ '.$packages : '')
                .' · คนที่ยังไม่มีแพ็กเกจจะไม่เห็นเมนูนี้ เจ้าของร้านดูและเปลี่ยนแพ็กเกจได้ที่หน้าแพ็กเกจร้านค้า',
        ];
    }

    /**
     * ผู้จัดการเขต — เลือกเขตให้จริงทำใน EveZoneGuide ตรงนี้คือความรู้ไว้อธิบาย
     *
     * @return array<int,string>
     */
    private function zoneLines(): array
    {
        $gp = $this->gpSplit->config();
        $lines = [
            'ผู้จัดการเขต: หนึ่งอำเภอมีผู้ดูแลได้หนึ่งคน หนึ่งคนจองได้สูงสุด '.ZoneMapService::MAX_CLAIMS_PER_USER.' อำเภอ '
                .(ZoneManagerQualification::enabled() ? 'คนที่จองได้คือผู้จัดการเขตที่อนุมัติแล้ว และคนที่กดเข้ารับการสอบแล้วสอบผ่านครบทุกหลักสูตร'
                    : (ZoneMapService::configuredOpenToAll() ? 'ตอนนี้เปิดให้สมาชิกทุกคนจองได้' : 'จองได้เฉพาะคนที่บริษัทกำหนดเป็นผู้จัดการเขต คนอื่นดูผู้จัดการเขตที่ดูแลพื้นที่ใกล้ตัวได้')),
            'หน้าผู้จัดการเขตของสมาชิกทั่วไป: เห็นเขตที่อยู่ตอนนี้กับเขตรอบ ๆ แชทกับผู้จัดการเขต และร้องเรียนเรื่องในพื้นที่ได้ เรื่องร้องเรียนเปิดเป็น Ticket ถึงทีมงาน ถ้าร้องเรียนตัวผู้จัดการเขต คนนั้นจะไม่เห็น',
            'วิธีจอง: เปิดหน้าผู้จัดการเขต ถ้าเห็นปุ่มเปิดแผนที่จองเขตให้กดก่อน แล้วเลือกจังหวัดและอำเภอในช่องเหนือแผนที่ แผนที่จะพาไปเอง แล้วกดจองพื้นที่นี้ · ไม่รู้จะเลือกเขตไหน กดให้น้อง Eve เลือกเขตให้ หรือพิมพ์ในแชทว่า "เลือกเขตว่างให้หน่อย" แล้วกดจองเอง (Eve จองแทนไม่ได้)',
            'หน้าที่: ดูแลร้านและลูกค้าในอำเภอ ชวนร้านกับไรเดอร์ในพื้นที่ และตอบแชทคนที่ทักมาจากแผนที่',
        ];
        if (ZoneManagerQualification::enabled()) {
            $lines[] = 'ขั้นตอนเป็นผู้จัดการเขต: 1) กดเข้ารับการสอบเป็นผู้จัดการเขต ที่หน้าคุณสมบัติผู้จัดการเขต ไม่กดระบบไม่บันทึกผล 2) เรียนจบและสอบผ่านทุกหลักสูตรที่กำหนด แล้วจึงมีสิทธิ์จองเขต 3) ต้องมีบิลที่ไรเดอร์ส่งเสร็จแล้ว (ลูกค้ามารับเอง ส่งพัสดุ ส่งของด่วน และงานบริการ ไม่นับ ยกเลิกหรือคืนเงินก็ไม่นับ) ในเขตที่จองไว้ '.ZoneManagerQualification::periodText()
                .' อย่างน้อย '.$this->num(ZoneManagerQualification::minBills()).' บิล บิลเริ่มนับทันทีตั้งแต่จองอำเภอนั้น คนที่ถือเขตอยู่แล้วไม่ต้องรอสมัครหรือสอบผ่านก่อน 4) ครบแล้วทีมงานเป็นคนอนุมัติ · หมดเวลาแล้วยังไม่ครบ ระบบปล่อยเขตและหมุดออฟฟิศคืนเอง (รวมคนที่จองไว้ก่อนมีเกณฑ์นี้) กดเริ่มรอบใหม่แล้วจองใหม่ได้ แต่คนที่ยกเลิกเขตเองหรือถูกปลดเขต (โดยระบบหรือทีมงาน) จองหรือปักหมุดออฟฟิศในอำเภอเดิมซ้ำไม่ได้ '.ZoneMapService::REBOOK_HOURS.' ชั่วโมง คนอื่นจองได้ทันที · เกจในหน้านั้นบอกว่าผ่านหรือเหลืออะไร';
        }
        if ($gp['enabled'] && $gp['keymen_percent'] > 0) {
            $lines[] = 'ส่วนแบ่งของผู้จัดการเขต: '.$this->num($gp['keymen_percent']).'% ของค่า GP จากออเดอร์ของร้านที่ตั้งอยู่ในอำเภอนั้น ดูจากที่อยู่ร้าน ไม่ใช่ที่อยู่ลูกค้า · นับตั้งแต่วันที่บริษัทอนุมัติเขตเท่านั้น จองไว้เฉยๆ ยังไม่ได้ส่วนแบ่ง และไม่ย้อนให้ออเดอร์ก่อนหน้า';
            $lines[] = 'งานช่างและงานบริการที่ทำในอำเภอนั้น ผู้จัดการเขตได้สัดส่วนเดียวกันจากค่า GP เมื่อลูกค้าจ่ายค่างานผ่านแพลตฟอร์ม';
        }

        return $lines;
    }

    /**
     * เงินของการเรียกช่าง/งานบริการ (เจ้าของสั่ง 2026-12-29) — ตัวเลขอ่านจากค่าที่ระบบใช้จริง
     *
     * @return array<int,string>
     */
    private function serviceLines(): array
    {
        $lines = [
            'ค่าธรรมเนียมเรียกช่างหรืองานบริการ: '.$this->num((float) config('service_trades.fee')).' บาทต่อครั้ง กดเรียกแล้วระบบล็อกไว้ในกระเป๋าก่อน ตัดเมื่อมีคนรับงาน ไม่มีคนรับหรือยกเลิกก่อนมีคนรับ คืนเต็มจำนวน ถ้าลูกค้ายกเลิกหลังมีคนรับงานแล้วไม่คืน',
            'ค่างาน: ลูกค้ากับผู้ให้บริการแชตตกลงราคากันเองหลังมีคนรับงาน แล้วกดยืนยันราคาในหน้าการจอง',
        ];
        if (! JobPayments::enabled()) {
            return [...$lines, 'ตอนนี้ค่างานจ่ายกันโดยตรงระหว่างลูกค้ากับผู้ให้บริการ'];
        }

        $gp = $this->num(EscrowService::gpPercent(EscrowService::SERVICE_JOB));

        return [
            ...$lines,
            'จ่ายค่างานได้ 2 แบบ ลูกค้าเลือกเอง ยอดที่จ่ายเท่ากัน: จ่ายกันเอง ผู้ให้บริการได้เต็มจำนวน แต่ระบบไม่ได้ถือเงินให้จึงคืนให้ไม่ได้ หรือจ่ายผ่านแพลตฟอร์มจากกระเป๋าเงิน ระบบพักเงินไว้ก่อน',
            'จ่ายผ่านแพลตฟอร์ม: เงินถึงผู้ให้บริการเมื่อลูกค้ากดยืนยันว่างานเรียบร้อย หรือครบ '.JobPayments::releaseHours().' ชั่วโมงหลังจบงานโดยไม่มีการแจ้งปัญหา หักค่า GP '.$gp.'% จากส่วนของผู้ให้บริการ ลูกค้าไม่ต้องจ่ายเพิ่ม',
            'ค่างานที่พักไว้: ยกเลิกก่อนเริ่มงาน หรือผู้ให้บริการยกเลิก คืนเต็มจำนวนเข้ากระเป๋า · งานมีปัญหาให้กดแจ้งปัญหาในหน้าการจองก่อนเงินจ่ายออก ระบบพักเงินต่อจนทีมงานตัดสิน',
        ];
    }

    /**
     * @return array<int,string>
     */
    private function ticketLines(): array
    {
        return [
            'ตั๋วช่วยเหลือ (Ticket) คือช่องทางแจ้งเรื่องถึงทีมงาน: เปิดที่หน้าสร้างตั๋วช่วยเหลือ เลือกหมวด ใส่หัวข้อ รายละเอียด และความเร่งด่วน ทีมงานตอบกลับในตั๋วนั้น ดูได้ที่หน้าตั๋วช่วยเหลือ',
            'ให้ลูกค้าเตรียม: เรื่องเงินใส่เลขที่รายการ วันเวลา และจำนวนเงิน · เรื่องออเดอร์ใส่เลขออเดอร์ · เรื่องหน้าเว็บใส่ชื่อหน้าและข้อความที่ขึ้น',
            'ห้ามใส่รหัสผ่าน PIN หรือ OTP ในตั๋ว',
            'น้อง Eve เปิดตั๋วแทนให้ไม่ได้ ลูกค้าต้องกดส่งเอง',
        ];
    }
}
