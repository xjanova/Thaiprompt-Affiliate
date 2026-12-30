<?php

namespace App\Services\Marketplace;

use App\Models\FortuneProductOffer;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceSetting;
use App\Support\LazadaGiveaway;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * MuProductPicker — เลือกสินค้า "คู่หนึ่ง" (ราคาต่ำ + ราคาสูง) ให้บอทแม่หมอเสนอลูกค้า
 *
 * ทำไมต้องเสนอ 2 ชิ้น: ให้ลูกค้าได้ "เลือก" ไม่ใช่ "รับหรือไม่รับ"
 * คนที่ไม่พร้อมจ่าย 890 อาจหยิบ 92 ไป — ถ้าเสนอชิ้นเดียวจะเสียลูกค้ากลุ่มนั้นทั้งหมด
 *
 * ลำดับการเลือกกลุ่มของ (บริบทก่อน สุ่มทีหลัง):
 *   1. ลูกค้าคุยเรื่องปีชง            → ของแก้ชง (pichong)
 *   2. รู้ปีเกิดลูกค้า                → เครื่องรางประจำปีนักษัตร (zodiac)
 *   3. หัวข้อที่ถาม เงิน/ค้าขาย       → ปี่เซี้ยะ (pixiu)
 *      ความรัก                       → เครื่องรางมงคล (charm)
 *      ป้องกันภัย/คุณไสย              → เครื่องรางมงคล (charm)
 *      บ้าน/ฮวงจุ้ย                   → พีระมิดคริสตัล (pyramid)
 *   4. ไพ่ที่เปิดได้                  → Tower/Devil → charm · Pentacles → pixiu
 *   5. ตกทุกข้อ                      → สุ่มถ่วงน้ำหนักด้วย "ค่าคอมเป็นบาท"
 *
 * 🚨 ข้อ 5 ถ่วงด้วย **บาท ไม่ใช่ %** โดยตั้งใจ
 *    ปี่เซี้ยะ 129฿ @17% = ได้ 22฿ · ปี่เซี้ยะ 39฿ @17% = ได้ 6.6฿
 *    เปอร์เซ็นต์เท่ากันเป๊ะ แต่รายได้ต่างกัน 3 เท่า
 */
class MuProductPicker
{
    /** ไม่ส่งของชิ้นเดิมให้คนเดิมซ้ำภายในกี่วัน */
    private const DEDUPE_DAYS = 30;

    /** ดึงผู้เข้ารอบมากี่ชิ้นก่อนคัดเหลือ 2 */
    private const CANDIDATE_LIMIT = 60;

    /**
     * เก็บผู้เข้ารอบที่คะแนนความตรง ≥ กี่ส่วนของคะแนนสูงสุด (เส้นสายซื้อของเท่านั้น)
     *
     * 0.4 = ยอมให้ของที่ตรงน้อยกว่าตัวท็อปพอสมควรยังอยู่ (จะได้มีตัวเลือกถูก/แพงให้เลือก)
     * แต่ตัดของที่แมตช์แค่คำพ้องห่างๆ หรือแมตช์แค่ในคำอธิบายทิ้ง
     */
    private const RELEVANCE_FLOOR_RATIO = 0.4;

    /** จัดอันดับแล้วเก็บไว้กี่ชิ้นก่อนแบ่งถูก/แพง */
    private const RELEVANCE_KEEP = 20;

    /** พูลต้องมีอย่างน้อยกี่ชิ้นถึงจะเสนอเป็น "คู่" ให้ลูกค้าเลือกได้ */
    private const MIN_POOL_FOR_PAIR = 2;

    /** เปิด/ปิดใบที่ 3 (ของทั่วไปนอกสายมู) */
    private const SETTING_INCLUDE_GENERAL = 'fortune_mu_offer_include_general';

    /**
     * ตัวลดความแรงของการถ่วงน้ำหนักค่าคอมในใบที่ 3 (0 = สุ่มเท่ากันหมด, 1 = ถ่วงเต็มแบบเดิม)
     *
     * 📊 วัดจากพูลจริงบน prod 687 ชิ้น (2026-08-23) — ตัวถ่วงเต็มทำให้ของแพงกินโอกาสไปหมด
     *
     *   ช่วงราคา     สัดส่วนชิ้นจริง   โอกาสถูกเลือก (เต็ม)   โอกาสถูกเลือก (0.5)
     *   ฿25-100        23.0%              3.8%                  10.2%
     *   ฿101-300       34.2%             19.5%                  28.0%
     *   ฿701-990       10.9%             30.0%                  19.8%
     *
     * ⇒ ของ 11% ที่แพงที่สุดกินโอกาสไป 30% ส่วนของถูกครึ่งพูลแทบไม่ได้ออกเลย
     *   = อาการ "บอทวนของไม่กี่อย่าง" เดิม ย้ายมาเกิดซ้ำในพูลของทั่วไป
     *   และคนที่เพิ่งจ่าย 99 ได้ใบที่ 3 เป็นของ ฿543 โดยเฉลี่ย แพงกว่าใบสายมูทั้งสองใบ
     *
     * 0.5 (รากที่สอง) ลดการกระจุกลงครึ่งหนึ่ง แต่ยังเอียงไปทางของที่ได้ค่าคอมดี
     * ค่าคอมเฉลี่ยต่อการ์ดลดจาก ฿59.7 → ฿43.2 (ยังสูงกว่าสุ่มเท่ากันที่ ฿27.1 อยู่ 60%)
     */
    private const SETTING_GENERAL_WEIGHT_EXPONENT = 'fortune_mu_offer_general_weight_exponent';

    /** ค่าตั้งต้นของตัวลดข้างบน */
    private const DEFAULT_GENERAL_WEIGHT_EXPONENT = 0.5;

    /**
     * ข้อความแตะกี่กลุ่มพร้อมกันถึงถือว่า "ครอบจักรวาล" แล้วทิ้งสัญญาณหัวข้อ
     *
     * 1-2 กลุ่ม = ลูกค้าพูดถึงเรื่องนั้นจริง ("เรื่องเงินกับความรัก") เชื่อได้
     * ≥3 กลุ่ม = ข้อความตั้งต้นของระบบที่ไล่ชื่อทุกด้านของชีวิต ไม่ได้บอกอะไรเลย
     */
    private const TOPIC_AMBIGUITY_LIMIT = 3;

    /**
     * แผนที่ "หัวข้อที่ลูกค้าคุย" → กลุ่มของที่ควรเสนอ
     *
     * ⚠️ ลำดับใน array มีความหมาย — ตัวแรกที่ตรงชนะ
     *    'ชง' ต้องมาก่อน 'เงิน' เพราะ "ปีชงเรื่องเงิน" ควรได้ของแก้ชง ไม่ใช่ปี่เซี้ยะ
     *
     * @var array<string,array{0:string,1:string}> regex => [กลุ่ม, เหตุผลไว้ debug]
     */
    private const TOPIC_MAP = [
        // 🚨 "ชง" ต้องจับแบบคำเดี่ยว ไม่ใช่ "ปีชง" ติดกัน —
        //    คนจริงพิมพ์ "ปีนี้ชงไหม" / "ชงปีนี้" / "ผมชงรึเปล่า" ซึ่งไม่มีคำว่า "ปีชง" เลย
        //    (ทดสอบบนพร็อด 2026-08-22: "ปีนี้ชงเรื่องเงิน" เคยตกไปกลุ่มปี่เซี้ยะเพราะไปโดนคำว่า "เงิน")
        //    lookahead กันคำพ้อง "ชง" ที่แปลว่าเตรียมเครื่องดื่ม/ยา
        '/(ชง(?!\s*(?:กาแฟ|ชา|นม|ยา|เครื่องดื่ม|โอวัลติน|ไมโล|น้ำ))|ไท้ส่วยเอี๊ยะ|สะเดาะเคราะห์|ตัดกรรม|เคราะห์ร้าย)/u' => ['pichong', 'ปีชง'],
        '/(คุณไสย|มนต์ดำ|ของเข้าตัว|โดนของ|ผีเข้า|สิ่งไม่ดี|ป้องกันภัย|คุ้มครอง|แคล้วคลาด)/u' => ['charm', 'ป้องกันภัย'],
        '/(การเงิน|เรื่องเงิน|เงินทอง|ค้าขาย|ธุรกิจ|การงาน|ทำมาหากิน|โชคลาภ|ร่ำรวย|หนี้สิน|รายได้)/u' => ['pixiu', 'การเงิน'],
        '/(ความรัก|เนื้อคู่|คู่ครอง|แฟน|คนรัก|เสน่ห์|มัดใจ|ครอบครัว)/u' => ['charm', 'ความรัก'],
        '/(ฮวงจุ้ย|บ้าน|ที่อยู่|ห้องนอน|ออฟฟิศ|ร้านค้า|พลังงานบ้าน)/u' => ['pyramid', 'ฮวงจุ้ย'],
        '/(สุขภาพ|เจ็บป่วย|โรค|ร่างกาย|หมอ|โรงพยาบาล)/u' => ['charm', 'สุขภาพ'],
    ];

    /**
     * ไพ่ที่เปิดได้ → กลุ่มของ (ใช้เมื่อไม่มีสัญญาณจากหัวข้อ)
     *
     * @var array<string,array{0:string,1:string}>
     */
    private const CARD_MAP = [
        '/(tower|หอคอย|devil|ปีศาจ|death|ความตาย|ten of swords)/iu' => ['charm', 'ไพ่เตือนภัย'],
        '/(pentacle|เพนตาเคิล|เหรียญ|coin|wheel of fortune|กงล้อ)/iu' => ['pixiu', 'ไพ่การเงิน'],
        '/(cup|ถ้วย|lovers|คู่รัก)/iu' => ['charm', 'ไพ่ความรัก'],
        '/(star|ดารา|ดวงดาว|sun|พระอาทิตย์|temperance)/iu' => ['pyramid', 'ไพ่พลังงาน'],
    ];

    public function __construct(private ProductQueryParser $parser) {}

    /**
     * เลือกสินค้าคู่หนึ่งให้เสนอ
     *
     * @param  MuPickContext  $ctx  บริบทของลูกค้า + เกณฑ์คัด
     * @return array{items:array<int,array{product:MarketplaceProduct,slot:string}>,group:?string,reason:string}
     *
     * @example
     * $result = $picker->pick(MuPickContext::proactive('facebook', $psid)->withTopic('เรื่องเงิน'));
     * // items: [['product' => …, 'slot' => 'low'], ['product' => …, 'slot' => 'high']]
     */
    public function pick(MuPickContext $ctx): array
    {
        [$group, $reason] = $this->resolveGroup($ctx);

        // ลองกลุ่มที่บริบทชี้ก่อน — ไม่พอค่อยเปิดกว้างเป็นสายมูทุกกลุ่ม
        //
        // 🎲 randomSample ต้องเปิดกับใบ 1-2 ด้วย ไม่ใช่แค่ใบที่ 3
        //   เดิมเปิดเฉพาะใบที่ 3 แล้วเขียนคำเตือนไว้เองว่า "pixiu = 48 ชิ้นแล้ว พอเกิน 60 จะเจอกับดักเดียวกัน"
        //   ตรวจ 2026-08-23 (รอบถัดมา): **pixiu = 52 ชิ้น** และพูลสายมูรวม 117 ชิ้น
        //   ⇒ ตอนบริบทไม่ชี้กลุ่ม (group=null) พูลรวมเกิน 60 ไปแล้ว = โดนตัดอยู่ทุกวันนี้
        //   ⇒ ของสายมูที่ค่าคอมไม่ติดท็อป 60 ไม่มีวันถูกส่งเลยแม้แต่ครั้งเดียว
        //   (เรียงค่าคอม DESC + limit = **ตัดขาด** ไม่ใช่ถ่วงน้ำหนัก — weightedPick ไม่เคยเห็นของที่ถูกตัด)
        // 🔎 (2026-08-27) ลูกค้าถามหาของเอง = ห้ามสุ่ม ห้ามเรียงตามค่าคอม — ต้องเรียงตาม "ตรงกับที่เขาถาม"
        //
        // 🚨 บั๊กที่เจอตอนวัดจริงบนพร็อด: `score()` มีอยู่ใน ProductQueryParser (น้อง Eve ใช้อยู่)
        //    แต่ตัวเลือกนี้ **ไม่เคยเรียกเลย** — `applyKeywordFilter()` แค่ *กรอง* ด้วย OR ของทุกคำ
        //    (คำลูกค้า + คำพ้อง × ทั้ง name และ brand) แล้วปล่อยให้ weightedPick เลือกตาม **ค่าคอม**
        //    ⇒ ความตรงเรื่องไม่เคยมีน้ำหนักในการตัดสินเลยสักนิด
        //
        //    ผลจริงก่อนแก้:
        //      "อยากได้สร้อยหยก"                → ไทเกอร์อาย ฿79 + ไหมทอง ฿46,000 (ไม่มีคำว่าหยกสักชิ้น)
        //      "อยากได้สร้อยข้อมือหินมงคล ≤500" → **GPS สมาร์ทวอทช์ ฿322** (แมตช์คำว่า "ข้อมือ")
        //    ทั้งที่ในคลังมีสร้อยหยกจริง 8 ชิ้น ฿142–990 รออยู่
        //
        //    ⇒ ส่งของมั่วแย่กว่าไม่ส่ง: ลูกค้าเห็นแล้วรู้ทันทีว่าบอทไม่ได้ฟัง
        $searching = $ctx->searchQuery !== null && $ctx->searchQuery !== '';

        $pool = $this->candidates($ctx, $group, randomSample: ! $searching);

        if ($searching) {
            $pool = $this->rankByRelevance($pool, (string) $ctx->searchQuery);

            if ($pool->isEmpty()) {
                return ['items' => [], 'group' => $group, 'reason' => $reason.' (ไม่มีของที่ตรงกับคำค้น)'];
            }
        }

        // 🪜 (2026-08-23) บันไดผ่อนเกณฑ์ — "ความตรงเรื่อง" สำคัญกว่า "เปอร์เซ็นต์ค่าคอม"
        //
        //   ราก (วัดจากพร็อด 2026-08-23): ที่เกณฑ์ ≥9% กลุ่ม **pichong = 0 ชิ้น · pyramid = 0 ชิ้น**
        //   ⇒ ลูกค้าพูดเรื่องปีชง → resolveGroup คืน 'pichong' ถูกต้อง → พูลว่าง
        //     → ขยายทุกกลุ่ม → ได้ปี่เซี้ยะมั่วที่ไม่เกี่ยวกับชงเลย
        //   ⇒ การแก้ตัวจับคำว่า "ชง" ก่อนหน้านี้ ไม่มีผลใดๆ เพราะปลายทางไม่มีของ
        //     (บั๊กลูกโซ่: ตัวจับถูก แต่พูลว่าง = อาการเหมือนตัวจับพัง)
        //
        //   ลำดับที่ถูกต้องสำหรับบอทดูดวง — ของแก้ชงจริงที่ 6% ดีกว่าปี่เซี้ยะมั่วที่ 9%:
        //     1. กลุ่มที่บริบทชี้ + เกณฑ์ปกติ
        //     2. กลุ่มเดิม + เกณฑ์ผ่อน      ← รักษาความตรงเรื่องไว้ก่อน
        //     3. ทุกกลุ่ม + เกณฑ์ปกติ
        //     4. ทุกกลุ่ม + เกณฑ์ผ่อน
        if ($ctx->requireMu && $pool->count() < self::MIN_POOL_FOR_PAIR) {
            foreach ($this->fallbackLadder($ctx, $group) as [$tryCtx, $tryGroup, $note]) {
                // สุ่มตัวอย่างเหมือนขั้นแรก — ไม่งั้นทุกขั้นของบันไดจะคืนหัวตารางค่าคอมชุดเดิมตลอด
                $alt = $this->candidates($tryCtx, $tryGroup, randomSample: true);
                if ($alt->count() > $pool->count()) {
                    $pool = $alt;
                    $group = $tryGroup;
                    $reason .= ' → '.$note;
                }
                if ($pool->count() >= self::MIN_POOL_FOR_PAIR) {
                    break;
                }
            }
        }

        if ($pool->isEmpty()) {
            return ['items' => [], 'group' => $group, 'reason' => $reason.' (ไม่มีของที่ผ่านเกณฑ์)'];
        }

        $items = $this->splitLowHigh($pool);

        // 🆕 (2026-08-23) ใบที่ 3 — ของทั่วไปนอกสายมู
        //   ของสายมูมี ~90 ชิ้น ของทั่วไปมี 738 ชิ้นในช่วงราคาเดียวกัน
        //   ถ้าเสนอแต่สายมู ลูกค้าเห็นของวนซ้ำไม่กี่อย่าง (เจ้าของแจ้งเอง)
        //   ⚠️ ไม่ไปแตะใบ 1-2 — สองใบแรกยังเป็นของสายมูที่ตรงกับดวงเหมือนเดิม
        //     ใบนี้ **ต่อท้าย** เพื่อเพิ่มความหลากหลาย ไม่ใช่แทนที่
        if ($ctx->requireMu) {
            $extra = $this->pickGeneral($ctx, $items);
            if ($extra !== null) {
                $items[] = ['product' => $extra, 'slot' => FortuneProductOffer::SLOT_EXTRA];
            }
        }

        return [
            'items' => $items,
            'group' => $group,
            'reason' => $reason,
        ];
    }

    /**
     * เลือกของทั่วไป 1 ชิ้น (ไม่ใช่สายมู) มาเป็นใบที่ 3
     *
     * ใช้เกณฑ์ผ่อน + ไม่บังคับสายมู แล้วสุ่มถ่วงน้ำหนักเหมือนใบอื่น
     * ปิดได้ที่ setting `fortune_mu_offer_include_general`
     *
     * @param  array<int,array{product:MarketplaceProduct,slot:string}>  $already  ใบที่เลือกไปแล้ว (กันซ้ำ)
     */
    private function pickGeneral(MuPickContext $ctx, array $already): ?MarketplaceProduct
    {
        if (! filter_var(MarketplaceSetting::get(self::SETTING_INCLUDE_GENERAL, true), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $pool = $this->candidates($ctx->relaxed()->withoutMuRequirement(), null, randomSample: true)
            // ตัดของสายมูออก — ใบ 1-2 ครอบไว้แล้ว ใบนี้มีไว้เพิ่มความหลากหลาย
            ->filter(fn (MarketplaceProduct $p) => $p->mu_group === null);

        if ($pool->isEmpty()) {
            return null;
        }

        $usedIds = array_map(fn ($i) => $i['product']->id, $already);
        $pool = $pool->reject(fn (MarketplaceProduct $p) => in_array($p->id, $usedIds, true));

        if ($pool->isEmpty()) {
            return null;
        }

        // ⚖️ ใบนี้ไม่มีการแบ่งครึ่งราคาต่ำ/สูงแบบใบ 1-2 คุมไว้
        //    ⇒ ถ้าถ่วงค่าคอมเต็มแรง ของแพงสุดของพูลจะออกแทบทุกครั้ง (ดูตัวเลขที่ const)
        //    จึงลดความแรงของการถ่วงเฉพาะใบนี้ ไม่ไปแตะใบ 1-2 ที่เจ้าของพอใจอยู่แล้ว
        $exponent = MarketplaceSetting::get(
            self::SETTING_GENERAL_WEIGHT_EXPONENT,
            self::DEFAULT_GENERAL_WEIGHT_EXPONENT
        );

        return $this->weightedPick($pool, $this->normalizeExponent($exponent));
    }

    /**
     * บีบค่า exponent ให้อยู่ในช่วง 0-1 เสมอ
     *
     * ⚠️ ค่านี้มาจากตาราง settings ที่แก้ด้วยมือได้ — ใส่ 5 มาแล้วของแพงจะกินหมดยิ่งกว่าเดิม
     *    ใส่ค่าติดลบแล้ว pow() จะกลับด้าน (ของถูกชนะขาด) ทั้งสองทางคือพังเงียบ
     *    ใส่ค่าที่ไม่ใช่ตัวเลข (ช่องว่าง/ข้อความ) ต้องกลับไปใช้ค่าตั้งต้น ไม่ใช่กลายเป็น 0
     */
    private function normalizeExponent(mixed $raw): float
    {
        if (! is_numeric($raw)) {
            return self::DEFAULT_GENERAL_WEIGHT_EXPONENT;
        }

        return max(0.0, min(1.0, (float) $raw));
    }

    /**
     * ขั้นบันไดที่จะลองไล่ลง เมื่อพูลของกลุ่มที่บริบทชี้ไม่พอ
     *
     * @return array<int,array{0:MuPickContext,1:?string,2:string}>
     */
    private function fallbackLadder(MuPickContext $ctx, ?string $group): array
    {
        $relaxed = $ctx->relaxed();
        $ladder = [];

        // ขั้น 2 — กลุ่มเดิม เกณฑ์ผ่อน (มีความหมายเฉพาะตอนเกณฑ์ผ่อนต่ำกว่าจริง)
        if ($group !== null && $relaxed->minCommission < $ctx->minCommission) {
            $ladder[] = [$relaxed, $group, 'ผ่อนค่าคอมในกลุ่มเดิม'];
        }

        // ขั้น 3 — ทุกกลุ่ม เกณฑ์ปกติ
        if ($group !== null) {
            $ladder[] = [$ctx, null, 'ขยายทุกกลุ่ม'];
        }

        // ขั้น 4 — ทุกกลุ่ม เกณฑ์ผ่อน
        if ($relaxed->minCommission < $ctx->minCommission) {
            $ladder[] = [$relaxed, null, 'ขยายทุกกลุ่ม + ผ่อนค่าคอม'];
        }

        // ขั้น 5 — เลิกบังคับว่าต้องเป็นของสายมู (ทางออกสุดท้าย)
        //
        // 🚨 (2026-08-23) ทำไมต้องมี: ของสายมูมีในคลังแค่ ~90 ชิ้น ส่วนของหมวดทั่วไปมีหลายพัน
        //   ถ้าไม่มีขั้นนี้ บอทจะวนอยู่ในของสายมูกลุ่มเดิมตลอดกาล ต่อให้นำเข้าของใหม่เข้ามาเท่าไหร่
        //   (เจ้าของแจ้ง: "ยังวนๆ อยู่ไม่กี่อย่าง")
        //   และตรงกับที่เจ้าของสั่งไว้ว่า "ใช้สินค้าทุกอย่างที่นำเข้า"
        //
        // ⚠️ ต้องเป็น **ขั้นสุดท้าย** เสมอ — ของสายมูที่ตรงเรื่องยังต้องชนะของทั่วไปก่อน
        //   ลูกค้าคุยเรื่องปีชงแล้วได้ของแก้ชง ย่อมดีกว่าได้อุปกรณ์รถยนต์ที่ค่าคอมสูงกว่า
        if ($ctx->requireMu) {
            $ladder[] = [$relaxed->withoutMuRequirement(), null, 'เปิดของทั่วไปทั้งคลัง'];
        }

        return $ladder;
    }

    /**
     * ตัดสินว่าควรเสนอของกลุ่มไหน
     *
     * @return array{0:?string,1:string} [กลุ่ม (null = ทุกกลุ่ม), เหตุผล]
     */
    private function resolveGroup(MuPickContext $ctx): array
    {
        // 0. ผู้เรียกระบุมาเอง (เช่น ลูกค้าถามหาปี่เซี้ยะตรงๆ)
        if ($ctx->forcedGroup !== null) {
            return [$ctx->forcedGroup, 'ระบุกลุ่มมาโดยตรง'];
        }

        $haystack = trim($ctx->topicText);

        // 1-3. หัวข้อที่ลูกค้าคุย
        if ($haystack !== '') {
            $hits = [];
            foreach (self::TOPIC_MAP as $pattern => [$group, $why]) {
                if (preg_match($pattern, $haystack)) {
                    $hits[] = [$group, $why];
                }
            }

            // 🚨 (2026-08-23) ข้อความที่แตะหลายเรื่องพร้อมกัน = คำขอแบบครอบจักรวาล ไม่ใช่ความกังวลเฉพาะเรื่อง
            //
            //   ราก: `fortune_readings.questions` ของเส้นพื้นดวง **ไม่ใช่คำพูดลูกค้า** แต่เป็นข้อความ
            //   ตั้งต้นของระบบ: "ขอดูพื้นดวงโดยรวม… ทั้งนิสัยพื้นฐาน ความรัก การงาน การเงิน สุขภาพ
            //   โชคลาภ และสิ่งที่ควรระวัง" ⇒ ก้อนเดียวโดน 3 กลุ่มรวด
            //   ถ้าหยิบตัวแรกที่เจอ ลูกค้า **ทุกคน** จะได้กลุ่มเดียวกันเป๊ะทุกครั้ง
            //   = แย่กว่าสุ่ม เพราะมันไปทับการสุ่มถ่วงน้ำหนักที่อย่างน้อยยังให้ความหลากหลาย
            //   และดู "เหมือนเลือกให้ตรงคน" ทั้งที่ไม่ได้ดูอะไรเลย
            //
            //   ⇒ โดน 1-2 กลุ่ม = ลูกค้าพูดถึงเรื่องนั้นจริง เชื่อได้
            //     โดน ≥3 กลุ่ม = ข้อความครอบจักรวาล ทิ้งสัญญาณนี้ไปใช้ตัวอื่นแทน
            if (count($hits) > 0 && count($hits) < self::TOPIC_AMBIGUITY_LIMIT) {
                [$group, $why] = $hits[0];

                return [$group, "หัวข้อ: {$why}"];
            }
        }

        // 4. ไพ่ที่เปิดได้
        if ($ctx->cardsText !== '') {
            foreach (self::CARD_MAP as $pattern => [$group, $why]) {
                if (preg_match($pattern, $ctx->cardsText)) {
                    return [$group, $why];
                }
            }
        }

        // 2'. รู้ปีเกิด → เครื่องรางประจำปีนักษัตร (ตรงตัวลูกค้าที่สุด แต่ทั่วไปกว่าหัวข้อ)
        if ($ctx->birthYear !== null) {
            return ['zodiac', 'ปีเกิด '.$ctx->birthYear];
        }

        // 5. ไม่มีสัญญาณอะไรเลย
        return [null, 'สุ่มตามค่าคอม'];
    }

    /**
     * ดึงผู้เข้ารอบตามเกณฑ์
     *
     * @return Collection<int,MarketplaceProduct>
     */
    /**
     * @param  bool  $randomSample  true = สุ่มตัวอย่างจากพูลทั้งหมด แทนการเอาเฉพาะหัวตารางค่าคอม
     */
    private function candidates(MuPickContext $ctx, ?string $group, bool $randomSample = false): Collection
    {
        try {
            // 🛒 offerable() ไม่ใช่ approved() — owner สั่ง 2026-08-23:
            //    "ใช้สินค้าทุกอย่างที่นำเข้า แม้ยังไม่ได้อนุมัติเข้า thaiprompt"
            //    ด่านอนุมัติคุมแค่การขึ้นหน้าร้าน ไม่คุมลิงก์ที่ส่งในแชท
            //    (ถ้าใช้ approved() ของใหม่จากท่อนำเข้าจะติดคิวคนอนุมัติก่อนเสมอ = ท่อเดินแต่บอทไม่มีของเพิ่ม)
            $q = MarketplaceProduct::query()
                ->offerable()
                ->sendableInChat();

            // ของสายมูเท่านั้น (บอทเสนอเอง) หรือของอะไรก็ได้ (ลูกค้าถามเอง)
            //
            // 🚨 ตอนลูกค้าถามเอง ห้ามกรองด้วย mu_group ที่ "เดา" มาจากหัวข้อ
            //    ลูกค้าพิมพ์ "หาหม้อทอดไร้น้ำมันให้หน่อย" แล้วบังเอิญมีคำว่า "บ้าน" อยู่ในบทสนทนา
            //    ⇒ เดาเป็นกลุ่ม pyramid ⇒ กรองเหลือแต่พีระมิดคริสตัล ⇒ คืนศูนย์ทั้งที่ของมีเพียบ
            //    กรองได้เฉพาะตอนผู้เรียก **ระบุกลุ่มมาเอง** (เช่น ลูกค้าถามหาปี่เซี้ยะตรงๆ) เท่านั้น
            if ($ctx->requireMu) {
                $q->mu($group);
            } elseif ($ctx->forcedGroup !== null) {
                $q->where('mu_group', $ctx->forcedGroup);
            }

            if ($ctx->minCommission > 0) {
                $q->where('commission_rate', '>=', $ctx->minCommission);
            }
            if ($ctx->minPrice > 0) {
                $q->where('price', '>=', $ctx->minPrice);
            }
            if ($ctx->maxPrice > 0) {
                $q->where('price', '<=', $ctx->maxPrice);
            }

            // กันส่งของชิ้นเดิมซ้ำ
            $seen = FortuneProductOffer::recentProductIds($ctx->platform, $ctx->platformUserId, self::DEDUPE_DAYS);
            if (! empty($seen)) {
                $q->whereNotIn('id', $seen);
            }

            // คำค้นจากลูกค้า (เฉพาะเส้น customer_ask)
            if ($ctx->searchQuery !== null && $ctx->searchQuery !== '') {
                $this->applyKeywordFilter($q, $ctx->searchQuery);
            }

            // 🎲 (2026-08-23) สุ่มตัวอย่าง — ใช้กับใบที่ 3 ที่มีหน้าที่ "เพิ่มความหลากหลาย"
            //
            // 🚨 ทำไมต้องมี: เรียงค่าคอม DESC + limit 60 = **ตัดพูลทิ้งก่อน weightedPick จะได้เห็น**
            //    ของทั่วไปที่ผ่านเกณฑ์มี 558 ชิ้น แต่มีแค่ 60 ชิ้นหัวตารางที่มีสิทธิ์ถูกเลือกตลอดกาล
            //    วัดจริงบน prod: สุ่ม 8 รอบ ได้ ฿402-986 ทั้ง 8 รอบ ทั้งที่ 58% ของพูลราคาต่ำกว่า ฿300
            //    ⇒ ต่อให้ลดความแรงการถ่วงน้ำหนักแล้ว ก็ไม่ช่วย เพราะของถูกไม่เคยผ่านเข้ามาถึงตัวสุ่มเลย
            //    = อาการ "บอทวนของไม่กี่อย่าง" ตัวจริง
            //
            // ⚠️ ห้ามเปิดให้ใบ 1-2 (สายมู) — สองใบนั้นต้อง "ตรงเรื่องกับดวง" มาก่อนความหลากหลาย
            //    และพูลรายกลุ่มยังไม่ถึง 60 ชิ้น จึงยังไม่โดนตัด (pixiu 48 · charm 25 · zodiac 16)
            //    📌 วันไหนกลุ่มไหนโตเกิน 60 ชิ้น จะเจอกับดักเดียวกันทันที ให้กลับมาคิดใหม่ตรงนี้
            if ($randomSample) {
                return $this->firstBuyable($q->inRandomOrder());
            }

            // เรียงตาม "ค่าคอมเป็นบาท" ให้ของที่ทำเงินได้จริงเข้ารอบก่อน
            return $this->firstBuyable($q->orderByRaw('COALESCE(NULLIF(commission_amount, 0), price * commission_rate / 100) DESC'));
        } catch (\Throwable $e) {
            Log::warning('MuProductPicker: ดึงผู้เข้ารอบล้มเหลว (ไม่กระทบ flow หลัก)', [
                'group' => $group,
                'error' => $e->getMessage(),
            ]);

            return collect();
        }
    }

    /**
     * ผู้เข้ารอบชุดแรกตามลำดับที่เรียงไว้ ไม่นับหน้าของแถมที่ซื้อไม่ได้
     *
     * ต้องตัดก่อนจำกัดจำนวน: ของแถมตั้งราคา 99,999 ค่าคอมเป็นบาทจึงสูงสุดของตาราง ถ้าตัดทีหลังจะเบียดของจริงออกจาก 60 ชิ้นแรก
     *
     * @param  Builder<MarketplaceProduct>  $q  เรียงลำดับมาแล้ว
     * @return Collection<int,MarketplaceProduct>
     */
    private function firstBuyable(Builder $q): Collection
    {
        $ids = $q->pluck('name', 'id')
            ->reject(fn (?string $name) => LazadaGiveaway::matches($name))
            ->keys()
            ->take(self::CANDIDATE_LIMIT);
        $rows = MarketplaceProduct::whereIn('id', $ids)->get()->keyBy('id');

        return $ids->map(fn (int $id) => $rows->get($id))->filter()->values();
    }

    /**
     * กรองด้วยคำค้นของลูกค้า + คำพ้อง
     *
     * 🔤 ต้องขยายคำพ้องเสมอ — ของสายมูกว่าครึ่งชื่ออังกฤษล้วน
     *    ("Pixiu Tiger's Eye Stone", "Nobel - Pi Xiu Bracelet", "Jadeite Zodiac")
     *    ลูกค้าพิมพ์ "ปี่เซี้ยะ" แล้ว LIKE ตรงๆ ไม่โดนสักตัว
     *
     * @param  \Illuminate\Database\Eloquent\Builder<MarketplaceProduct>  $q
     */
    /**
     * 🎯 จัดอันดับผู้เข้ารอบตาม "ตรงกับคำที่ลูกค้าพิมพ์แค่ไหน" แล้วตัดของที่ไม่ตรงทิ้ง
     *
     * ⚠️ ใช้เกณฑ์ **สัมพัทธ์** (เทียบกับคะแนนสูงสุดในพูล) ไม่ใช่เลขตายตัว —
     *    ภาษาไทยไม่เว้นวรรค คำค้นมักมาเป็นก้อนเดียว ("สร้อยข้อมือหินมงคล")
     *    คะแนนดิบจึงต่ำได้ตามธรรมชาติ ถ้าตั้งเพดานตายตัวจะตัดทิ้งหมดทั้งที่ของตรงอยู่
     *
     * 🚫 คะแนนสูงสุด = 0 (ไม่มีชิ้นไหนมีคำของลูกค้าอยู่ในชื่อหรือยี่ห้อเลย) ⇒ คืนว่าง
     *    ปล่อยให้ผู้เรียกไปบอกลูกค้าตรงๆ ว่าไม่มี ดีกว่ายัดของไม่เกี่ยวให้
     *
     * @param  Collection<int,MarketplaceProduct>  $pool
     * @return Collection<int,MarketplaceProduct>
     */
    private function rankByRelevance(Collection $pool, string $query): Collection
    {
        if ($pool->isEmpty()) {
            return $pool;
        }

        $primary = $this->parser->tokenize($query);
        if ($primary->isEmpty()) {
            return $pool;
        }

        $synonyms = $this->parser->expandSynonyms($query, $primary);

        // ⚠️ เก็บคะแนนใน map แยก **ห้ามยัดเป็น attribute ของโมเดล** —
        //    `_relevance` ไม่ใช่คอลัมน์จริง ถ้าใครเผลอ ->save() ทีหลังจะระเบิด Unknown column
        $scores = [];
        foreach ($pool as $p) {
            $scores[$p->id] = $this->parser->score(
                (string) $p->name,
                (string) ($p->brand ?? ''),
                (string) ($p->description ?? ''),
                $query,
                $primary,
                $synonyms
            );
        }

        $best = empty($scores) ? 0.0 : (float) max($scores);

        // ไม่มีอะไรแตะชื่อ/ยี่ห้อเลย = ค้นไม่เจอจริง ไม่ใช่ "เจอแบบห่างๆ"
        if ($best <= 0.0) {
            return $pool->take(0);
        }

        $floor = max(1.0, $best * self::RELEVANCE_FLOOR_RATIO);

        return $pool
            ->filter(fn (MarketplaceProduct $p) => ($scores[$p->id] ?? 0.0) >= $floor)
            ->sortByDesc(fn (MarketplaceProduct $p) => $scores[$p->id] ?? 0.0)
            ->take(self::RELEVANCE_KEEP)
            ->values();
    }

    private function applyKeywordFilter($q, string $query): void
    {
        $primary = $this->parser->tokenize($query);
        if ($primary->isEmpty()) {
            return;
        }

        $terms = $primary->map(fn ($t) => mb_strtolower($t))
            ->merge($this->parser->expandSynonyms($query, $primary))
            ->unique()
            ->values();

        $q->where(function ($w) use ($terms) {
            foreach ($terms as $t) {
                // 🔒 escape ไวลด์การ์ด — ลูกค้าพิมพ์ "%" ต้องหมายถึงตัวอักษรนั้นจริงๆ
                //    ไม่งั้น "%%" = ตรงกับสินค้าทุกชิ้น (ผลลัพธ์มั่วไม่เกี่ยวกับที่ขอ)
                $t = addcslashes($t, '%_\\');
                $w->orWhere('name', 'like', "%{$t}%")
                    ->orWhere('brand', 'like', "%{$t}%");
            }
        });
    }

    /**
     * แบ่งผู้เข้ารอบเป็น "ตัวเลือกราคาต่ำ" กับ "ตัวเลือกราคาสูง"
     *
     * วิธี: เรียงตามราคา → ผ่าครึ่ง → แต่ละครึ่งเลือกตัวที่ได้ค่าคอมเป็นบาทสูงสุด
     * ⇒ ลูกค้าได้เลือกจริง และเราได้เงินสูงสุดในแต่ละช่วงราคา
     *
     * @param  Collection<int,MarketplaceProduct>  $pool
     * @return array<int,array{product:MarketplaceProduct,slot:string}>
     */
    private function splitLowHigh(Collection $pool): array
    {
        $sorted = $pool->sortBy(fn (MarketplaceProduct $p) => (float) $p->price)->values();

        if ($sorted->count() === 1) {
            return [['product' => $sorted->first(), 'slot' => FortuneProductOffer::SLOT_LOW]];
        }

        $half = (int) floor($sorted->count() / 2);
        $lowHalf = $sorted->slice(0, max(1, $half));
        $highHalf = $sorted->slice($half);

        $low = $this->weightedPick($lowHalf);
        $high = $this->weightedPick($highHalf);

        // ราคาเท่ากันหรือกลับด้าน = ไม่ได้ให้ "ทางเลือก" จริง → ส่งชิ้นเดียวพอ
        if ($low === null || $high === null || $low->id === $high->id
            || (float) $high->price <= (float) $low->price) {
            $single = $high ?? $low;

            return $single !== null
                ? [['product' => $single, 'slot' => FortuneProductOffer::SLOT_LOW]]
                : [];
        }

        return [
            ['product' => $low, 'slot' => FortuneProductOffer::SLOT_LOW],
            ['product' => $high, 'slot' => FortuneProductOffer::SLOT_HIGH],
        ];
    }

    /**
     * สุ่มเลือก 1 ชิ้นจากกอง โดยถ่วงน้ำหนักด้วย "ค่าคอมเป็นบาท"
     *
     * 🚨 (2026-08-23) เดิมเป็น `bestEarner()` = หยิบตัวค่าคอมสูงสุดแบบตายตัว
     *    ผลจริงบนพร็อด: ลูกค้า 12 คนแรกได้สินค้า **ชุดเดียวกันเป๊ะทั้งหมด**
     *    ใช้ไปแค่ 2 ชิ้นจากพูล 20 — อีก 18 ชิ้นไม่เคยถูกส่งเลยสักครั้ง
     *    (ตัวกันส่งซ้ำเป็นแบบ "รายคน 30 วัน" ⇒ คนใหม่ทุกคนเจอตัวเดิมเสมอ)
     *    ⇒ ดูเป็นหุ่นยนต์ · ของ 1,859฿ ชิ้นเดียวไปหาทุกคนรวมถึงคนที่ไม่มีกำลังซื้อ
     *
     *    ถ่วงน้ำหนักแทน: ของค่าคอมสูงยังโผล่บ่อยกว่า แต่ทั้งพูลมีโอกาสได้ออก
     *
     * @param  Collection<int,MarketplaceProduct>  $items
     */
    /**
     * @param  float  $exponent  ความแรงของการถ่วงน้ำหนักค่าคอม (1 = เต็ม, 0.5 = รากที่สอง, 0 = สุ่มเท่ากัน)
     */
    private function weightedPick(Collection $items, float $exponent = 1.0): ?MarketplaceProduct
    {
        $items = $items->values();

        if ($items->isEmpty()) {
            return null;
        }
        if ($items->count() === 1) {
            return $items->first();
        }

        // ขั้นต่ำ 1.0 — ของที่คำนวณค่าคอมได้ 0 ต้องยังมีโอกาสออก ไม่ใช่ถูกตัดขาด
        // pow(1.0, x) = 1.0 เสมอ ⇒ พื้นขั้นต่ำไม่เพี้ยนไม่ว่า exponent เป็นเท่าไหร่
        $weights = $items
            ->map(fn (MarketplaceProduct $p) => pow(max(1.0, $this->expectedEarning($p)), $exponent))
            ->all();
        $total = array_sum($weights);

        if ($total <= 0) {
            return $items->first();
        }

        // คูณ 100 แล้วใช้จำนวนเต็ม — mt_rand รับ int เท่านั้น และค่าคอมมีทศนิยม
        $roll = mt_rand(1, max(1, (int) round($total * 100))) / 100;

        $acc = 0.0;
        foreach ($weights as $i => $w) {
            $acc += $w;
            if ($roll <= $acc) {
                return $items[$i];
            }
        }

        // ตกขอบจากปัดเศษ — คืนตัวสุดท้าย (ห้ามคืน null ทั้งที่กองไม่ว่าง)
        return $items->last();
    }

    /**
     * ค่าคอมที่คาดว่าจะได้ต่อ 1 ชิ้น (บาท)
     *
     * ⚠️ `commission_amount` จากฟีดว่าง/เป็น 0 ได้ ⇒ ต้องคำนวณสำรองจากราคา×เปอร์เซ็นต์
     *    ไม่งั้นของที่ฟีดไม่ได้ส่งยอดมาจะถูกจัดว่า "ทำเงินไม่ได้" แล้วจมท้ายตลอด
     */
    public function expectedEarning(MarketplaceProduct $p): float
    {
        $amount = (float) ($p->commission_amount ?? 0);
        if ($amount > 0) {
            return $amount;
        }

        return (float) $p->price * (float) ($p->commission_rate ?? 0) / 100;
    }
}
