<?php

namespace App\Services\FreshMarketBot;

use App\Models\Setting;
use App\Services\DeliveryFeeCalculator;
use App\Services\Pricing\NewShopGpFree;
use App\Services\Pricing\PricingEngine;
use App\Services\WithdrawalService;
use Illuminate\Support\Facades\Log;

/**
 * 📖 ความรู้เรื่องธุรกิจไทยพร้อมของพี่ตลาด
 *
 * ทุกตัวเลขอ่านจากค่าตั้งจริงของระบบตอนตอบ (WithdrawalService / PricingEngine / DeliveryFeeCalculator / Setting)
 * แอดมินแก้ค่าเมื่อไหร่ คำตอบเปลี่ยนตามเอง — ห้ามพิมพ์ตัวเลขเงินหรือเปอร์เซ็นต์ลงในไฟล์นี้
 *
 * ใช้ 2 ทาง: เป็นข้อเท็จจริงใน prompt ของ AI และเป็นคำตอบตรง ๆ ตอน AI ปิด/ล่ม/แต่งตัวเลขเอง
 */
class MarketKnowledge
{
    /** ใช้ประโยคเดียวกันทุกที่ที่พูดเรื่องรายได้ */
    public const NO_PROMISE = 'รายได้มาจากการซื้อขายจริงเท่านั้น ผมไม่การันตีตัวเลขรายได้ครับ';

    /**
     * คำตอบของหัวข้อ (null = ไม่มีคำตอบสำเร็จรูปของหัวข้อนี้)
     *
     * @param  array<string, bool>  $status  จาก MarketLinkGuide::statusFor()
     */
    public function answer(string $topic, array $status = []): ?string
    {
        try {
            return match ($topic) {
                'withdraw' => $this->withdraw(),
                'topup' => "💰 เติมเงินเข้า Wallet ได้จากหน้าเติมเงินครับ เลือกยอดแล้วทำตามขั้นตอนบนหน้าจอ\nเติมแล้วใช้จ่ายค่าของในตลาดไทยพร้อมและในเว็บได้เลยครับ",
                'kyc' => "🪪 ยืนยันตัวตน (KYC) ใช้ตอนถอนเงินออกจาก Wallet ทำครั้งเดียวครับ\nซื้อของและเปิดร้านตลาดไทยพร้อมได้เลยโดยไม่ต้องยืนยันตัวตน\nส่วนไรเดอร์และร้าน e-commerce ต้องยืนยันตัวตนตอนสมัครครับ",
                'online_store' => $this->onlineStore(),
                'fees' => $this->fees(),
                'rider' => $this->rider($status),
                'referral' => $this->referral(),
                'refund' => "↩️ ยกเลิกหรือมีปัญหากับออเดอร์ตลาดไทยพร้อม\n• ร้านยังไม่รับออเดอร์ หรือเกินเวลาที่กำหนด: กดยกเลิกในหน้าออเดอร์ได้เลย จ่ายแล้วระบบคืนเงินเข้า Wallet ครับ\n• ของไม่ครบ ของเสีย หรือไม่ได้ของ: อย่าเพิ่งกดยืนยันรับของ เก็บรูปไว้ แล้วแจ้งทีมงานพร้อมเลขออเดอร์ครับ",
                'grow' => "📈 เคล็ดลับขายดีในตลาดไทยพร้อมครับ\n1. รูปจริง แสงสว่าง เห็นของชัด ถ่ายใกล้ ๆ\n2. ตั้งชื่อเมนูที่คนพิมพ์ค้น เช่น \"ส้มตำไทย\" ไม่ใช่ชื่อเล่นของร้าน\n3. ตั้งราคาจากต้นทุนวัตถุดิบ + แก๊ส ถุง ค่าแรง + กำไร แล้วเทียบกับร้านใกล้เคียง\n4. บอกปริมาณและตัวเลือกให้ชัด ลูกค้าไม่ต้องถามซ้ำ\n5. เปิดร้านตรงเวลาทุกวัน รับออเดอร์ไว ของหมดให้ปิดเมนู\n6. ชวนลูกค้าประจำกดติดตามร้าน จะได้รู้ตอนร้านเปิดครับ",
                'sell' => $this->sell($status),
                'delivery' => $this->delivery(),
                'order_status' => "📦 พิมพ์ \"ออเดอร์\" หรือพิมพ์เลขออเดอร์ (ขึ้นต้นด้วย TSD) ผมเปิดสถานะให้ดูได้เลยครับ\nออเดอร์สินค้าในเว็บดูที่หน้าคำสั่งซื้อในเว็บครับ",
                'payment' => "💳 ตลาดไทยพร้อมจ่ายผ่าน Wallet ก่อนสั่งครับ ให้ไรเดอร์ส่งไม่มีเก็บเงินปลายทาง\nถ้าไปรับเองและสั่งผ่านหน้าเว็บ จ่ายเงินสดที่ร้านได้เฉพาะร้านที่เปิดรับเงินสด\nระบบถือเงินไว้ให้จนกว่าจะได้รับของ ถ้ายอดไม่พอเติมเงินเข้า Wallet ก่อนครับ",
                'promo' => "🎁 โปรโมชันและส่วนลดที่ใช้ได้จริงดูได้บนหน้าตลาดไทยพร้อมและตอนชำระเงินครับ ผมไม่มีรายการโปรล่าสุดในแชทนี้\nร้านเปิดใหม่มีสิทธิ์เรื่องค่า GP ด้วยครับ: ".$this->freshOffer(),
                'app' => "📲 แอปไทยพร้อมสำหรับ Android โหลดได้จากหน้าดาวน์โหลดครับ\nในแอปซื้อของตลาดไทยพร้อม ดูสินค้าในเว็บ คุยกับน้องอีฟ และรับงานไรเดอร์ได้ครับ",
                'eve' => "👩 น้องอีฟเป็นผู้ช่วยหาสินค้าในเว็บไทยพร้อมครับ (เสื้อผ้า ของใช้ ไอที ฯลฯ)\nเปิดหน้าเว็บแล้วกดปุ่มน้องอีฟมุมขวาล่าง หรือคุยในแอปได้เลย ส่วนของในตลาดไทยพร้อมถามผมได้ครับ",
                'income' => $this->income(),
                'account' => $this->account($status),
                'buy' => "🛒 ซื้อของในตลาดไทยพร้อม\n1. พิมพ์ชื่อของที่อยากได้ เช่น \"หาส้มตำ\" หรือกดปุ่มซื้อของแล้วส่งตำแหน่ง\n2. กดสั่งซื้อบนการ์ดสินค้า บอกจำนวน เลือกรับเองหรือให้ไรเดอร์ส่ง\n3. ตรวจยอดแล้วยืนยัน จ่ายผ่าน Wallet ครับ",
                'contact' => "📞 เรื่องที่ต้องให้คนจริงดูแล (เงิน ออเดอร์มีปัญหา บัญชี) แจ้งทีมงานได้ที่หน้าติดต่อครับ\nแนบเลขออเดอร์หรือรูปไปด้วยจะช่วยให้ตรวจได้เร็วขึ้น และอย่าส่งรหัสผ่านหรือ OTP ให้ใครครับ",
                'about' => $this->about(),
                default => null,
            };
        } catch (\Throwable $e) {
            // อ่านค่าตั้งไม่ได้ → ไม่ตอบตัวเลขเดา ปล่อยให้ผู้เรียกใช้ทางอื่น
            Log::warning('MarketKnowledge: สร้างคำตอบไม่สำเร็จ', ['topic' => $topic, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * ข้อเท็จจริงของหัวข้อที่ถาม สำหรับใส่ใน prompt ของ AI
     *
     * @param  array<int, string>  $topics
     * @param  array<string, bool>  $status
     */
    public function factsForPrompt(array $topics, array $status = [], int $max = 4): string
    {
        $facts = [];
        foreach (array_slice($topics, 0, $max) as $topic) {
            if ($answer = $this->answer($topic, $status)) {
                $facts[] = $answer;
            }
        }

        return implode("\n\n", $facts);
    }

    /**
     * ตัวเลขเงินและเปอร์เซ็นต์ในคำตอบ AI ต้องมีอยู่ในข้อมูลที่ให้ไปหรือในข้อความของลูกค้า
     *
     * @return bool false = AI แต่งตัวเลขเอง ห้ามส่งให้ลูกค้า
     */
    public static function moneyIsGrounded(string $reply, string $source): bool
    {
        $known = [];
        preg_match_all('/\d[\d,]*(?:\.\d+)?/u', $source, $m);
        foreach ($m[0] as $number) {
            $known[self::number($number)] = true;
        }

        preg_match_all('/(?:฿|THB\s*)\s*(\d[\d,]*(?:\.\d+)?)|(\d[\d,]*(?:\.\d+)?)(?:\s*(?:-|–|ถึง)\s*(\d[\d,]*(?:\.\d+)?))?\s*(?:บาท|฿|%|เปอร์เซ็น|พันบาท|หมื่นบาท|แสนบาท|(?:พัน|หมื่น|แสน|ล้าน))/iu', $reply, $m, PREG_SET_ORDER);
        foreach ($m as $match) {
            foreach (array_filter(array_slice($match, 1), static fn ($n): bool => $n !== '') as $number) {
                // 0 = "ไม่มีค่าใช้จ่าย" ไม่นับเป็นตัวเลขแต่ง เฉพาะเมื่อข้อมูลพูดถึงของฟรี
                if (! isset($known[self::number($number)]) && ! (self::number($number) === '0' && str_contains($source, 'ฟรี'))) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function number(string $raw): string
    {
        $value = str_replace(',', '', $raw);

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : (ltrim($value, '0') ?: '0');
    }

    private function withdraw(): string
    {
        $policy = app(WithdrawalService::class)->policyTexts();

        return implode("\n", array_filter([
            '🏦 ถอนเงินจาก Wallet เข้าบัญชีธนาคาร',
            "• ถอนได้ครั้งละ {$policy['min']} ถึง {$policy['max']}",
            '• '.$policy['fee'],
            ! empty($policy['tax']) ? '• '.$policy['tax'] : null,
            '• '.$policy['schedule'],
            '• ต้องยืนยันตัวตน (KYC) และมีอีเมลจริงในบัญชีก่อนถอนครับ',
        ]));
    }

    private function fees(): string
    {
        return "💼 ค่า GP ของร้าน\n• ร้านตลาดไทยพร้อม: ".$this->freshOffer()
            ."\n• ร้าน e-commerce: ".app(PricingEngine::class)->newStoreOfferText()
            ."\n".NewShopGpFree::MARKUP_NOTE."ครับ\nสมัครและเปิดร้านฟรี ส่วนค่าธรรมเนียมถอนเงินดูได้ที่หน้าถอนเงินครับ";
    }

    private function sell(array $status): string
    {
        if (! empty($status['shop'])) {
            return "🏪 ร้านของคุณจัดการได้จากหน้าจัดการร้านครับ (เปิด-ปิดร้าน แก้ราคา ดูออเดอร์)\nเคล็ดลับให้ขายดี: ใช้รูปจริงแสงสว่าง ตั้งชื่อเมนูที่คนค้น บอกปริมาณให้ชัด เปิดร้านตรงเวลา และรับออเดอร์ไวครับ\nพิมพ์ \"ลงขาย\" เพื่อเพิ่มสินค้าในแชทนี้ได้เลย";
        }

        return "🏪 เปิดร้านในตลาดไทยพร้อมฟรีครับ รถเข็น ตลาดนัด ร้านเล็กก็ขายได้ ไม่ต้องยืนยันตัวตนก่อน\n1. สมัครร้าน ใส่ชื่อร้าน เบอร์โทร ปักหมุด\n2. ลงเมนู ถ่ายรูป ตั้งราคา\n3. กดเปิดร้าน แล้วรอรับออเดอร์\nค่า GP: ".$this->freshOffer()."\nพิมพ์ \"ลงขาย\" เพื่อเริ่มในแชทนี้ได้เลยครับ";
    }

    private function onlineStore(): string
    {
        return "🏬 ร้าน e-commerce ในเว็บเหมาะกับสินค้าทั่วไปที่ส่งพัสดุได้ครับ ต้องยืนยันตัวตนและรอทีมงานตรวจ\nค่า GP: ".app(PricingEngine::class)->newStoreOfferText()
            ."\nถ้าขายของสดหรืออาหาร เปิดร้านตลาดไทยพร้อมจะเหมาะกว่าครับ";
    }

    private function rider(array $status): string
    {
        $share = $this->plain(app(DeliveryFeeCalculator::class)->floatSetting('rider.rider_share_percent'));
        $income = "ไรเดอร์ได้ {$share}% ของค่าส่งแต่ละงาน ส่งสำเร็จเงินเข้า Wallet ครับ";

        if (! empty($status['rider'])) {
            return "🏍️ คุณมีบัญชีไรเดอร์แล้ว ดูผลตรวจเอกสารได้จากหน้าสถานะครับ\nการรับงานทำในแอปไทยพร้อมเท่านั้น\n{$income}";
        }

        return "🏍️ สมัครไรเดอร์ฟรีครับ เลือกเวลาทำงานเองได้\n{$income}\nเตรียม: อายุ 18 ปีขึ้นไป และบัตรประชาชนไว้ยืนยันตัวตน ถ้าใช้มอเตอร์ไซค์หรือรถยนต์ต้องมีใบขับขี่ ทะเบียนรถ และรูปถ่ายด้วย ส่วนจักรยานหรือเดินเท้าไม่ต้องอัปโหลดเอกสาร\nอนุมัติแล้ว รับงานในแอปไทยพร้อมครับ";
    }

    private function referral(): string
    {
        $lines = ['🤝 สมาชิกทุกคนมีลิงก์แนะนำของตัวเองครับ สมัครฟรี ไม่ต้องซื้อสต็อก'];
        $lines[] = 'เมื่อเพื่อนที่คุณชวนซื้อของจริงและเข้าเงื่อนไข ระบบบันทึกค่าแนะนำให้ ดูยอดจริงได้ที่หน้าค่าแนะนำ';

        // ค่าชวนเพื่อนของตลาดไทยพร้อมแอดมินเปิด-ปิดได้ — ปิดอยู่ห้ามพูดว่ามี
        $fee = (float) Setting::get('fresh_market.referral_fee_amount', 0);
        if ($fee > 0) {
            $lines[] = 'ตลาดไทยพร้อมมีค่าชวนเพื่อน '.$this->plain($fee).' บาท เมื่อเพื่อนสั่งของสำเร็จครั้งแรก';
        }

        $lines[] = 'ผู้แนะนำของคุณคือคนที่ชวนตั้งแต่วันสมัคร ไปกดลิงก์คนอื่นทีหลังก็ไม่เปลี่ยน';
        $lines[] = self::NO_PROMISE;

        return implode("\n", $lines);
    }

    private function income(): string
    {
        return "💡 สร้างรายได้กับไทยพร้อมได้หลายทางครับ\n• เปิดร้านตลาดไทยพร้อม ขายของสด อาหาร ขนม\n• เปิดร้าน e-commerce ขายสินค้าทั่วไป\n• ขับส่งของเป็นไรเดอร์\n• แชร์ลิงก์แนะนำเพื่อน\nถ้ามีของขายหรือทำอาหารเป็น แนะนำเริ่มจากร้านตลาดไทยพร้อมครับ ค่า GP: ".$this->freshOffer()."\n".self::NO_PROMISE;
    }

    private function delivery(): string
    {
        $calc = app(DeliveryFeeCalculator::class);
        $first = $this->plain($calc->floatSetting('rider.free_km'));
        $min = $this->plain(max($calc->floatSetting('rider.min_fee'), $calc->floatSetting('rider.base_fee')));
        $perKm = $this->plain($calc->floatSetting('rider.per_km_fee'));
        $max = $this->plain($calc->floatSetting('rider.max_distance_km'));

        return "🚚 เลือกรับเองที่ร้าน (ไม่มีค่าส่ง) หรือให้ไรเดอร์ส่งถ้าพื้นที่นั้นมีบริการครับ\nค่าส่งเริ่มต้น {$min} บาท"
            .($first !== '0' ? " รวม {$first} กม. แรก" : '')." กม. ถัดไป {$perKm} บาท ส่งได้ไกลสุด {$max} กม.\nยอดจริงเห็นก่อนกดยืนยันทุกครั้ง บางช่วงเวลาอาจมีค่าส่งเพิ่ม และบางร้านออกค่าส่งให้ครับ";
    }

    private function account(array $status): string
    {
        return empty($status['member'])
            ? "📝 สมัครสมาชิกฟรีครับ กดลิงก์แล้วสมัครหรือเข้าด้วยบัญชี LINE ได้เลย\nสมัครแล้วซื้อของ เปิดร้าน และมีลิงก์แนะนำเพื่อนของตัวเองครับ"
            : "👤 บัญชีของคุณผูกกับ LINE นี้แล้วครับ เข้าเว็บด้วยปุ่มเข้าสู่ระบบผ่าน LINE ได้เลย\nแก้ชื่อ เบอร์ หรืออีเมลที่หน้าโปรไฟล์ ถ้าเข้าไม่ได้แจ้งทีมงานได้ครับ";
    }

    private function about(): string
    {
        return "ผมพี่ตลาด ผู้ช่วย AI ของไทยพร้อมครับ 🌿 ไทยพร้อมรวมหลายบริการไว้ที่เดียว\n• ตลาดไทยพร้อม: ของสดและอาหารจากร้านใกล้บ้าน\n• สินค้าในเว็บ: ถามน้องอีฟได้\n• เปิดร้าน ขับไรเดอร์ แนะนำเพื่อน\n• กระเป๋าเงิน (Wallet) เติม จ่าย ถอน\nอยากรู้เรื่องไหนถามผมได้เลยครับ";
    }

    private function freshOffer(): string
    {
        return app(PricingEngine::class)->newFreshShopOfferText();
    }

    private function plain(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ','), '0'), '.');
    }
}
