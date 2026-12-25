<?php

namespace App\Services\Eve;

use App\Exceptions\EveProductException;
use App\Models\EveProductDraft;
use App\Services\Eve\Product\EveProductAccess;
use App\Services\Eve\Product\EveProductBilling;
use App\Services\Eve\Product\EveProductDesk;
use App\Services\Eve\Product\ProductBriefAi;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * น้อง Eve ช่วยลงสินค้าจากรูปถ่าย — ฝั่งบทสนทนา (เจ้าของสั่ง 2026-12-25)
 *
 *   - ร้านพิมพ์บอกข้อมูลแบบภาษาพูด → จดลงร่าง แล้วถามเฉพาะที่ยังขาด
 *   - พิมพ์ "ตกลง" ไม่ทำให้หักเงิน — ต้องกดปุ่ม OK ในการ์ดเท่านั้น (ดู EveProductMaker)
 *   - คำตอบเขียนจากเซิร์ฟเวอร์ทั้งหมด ไม่ได้ให้ AI เป็นคนบอกยอดเงินหรือสถานะ
 */
class EveProductHelper
{
    /** ข้อความที่ปุ่ม/ทางลัดส่งแทนร้าน */
    public const SAY = 'ช่วยลงสินค้าให้หน่อย';

    private const THING = '(?:สินค้า|เมนู(?:อาหาร)?|ของขาย|รายการ(?:ขาย|สินค้า))';

    private const START = '/(?:(?:ลง|เพิ่ม|ขึ้น|กรอก|สร้าง|โพสต์|โพส|ตั้ง|ใส่)\s*(?:ขาย)?\s*(?:ข้อมูล|รายละเอียด)?\s*'.self::THING.'|ลงขาย(?:ของ)?|(?:ถ่าย)?รูป\s*(?:แล้ว)?\s*ลงขาย)/u';

    /** ขอให้ทำ (ไม่ใช่ถามวิธี) */
    private const REQUEST = '/(?:ช่วย|ให้(?:หน่อย|ที|ด้วย|เลย|ผม|หนู|ฉัน|พี่|เรา)?(?:$|\s|ได้|ค่ะ|คะ|ครับ|นะ)|หน่อย|อยาก|ขอ|จะ|ต้องการ|ใหม่|เลย|ที$|^(?:ลง|เพิ่ม|ขึ้น|กรอก|สร้าง|โพสต์|โพส|ใส่)\s*(?:ขาย)?\s*(?:ข้อมูล)?\s*'.self::THING.'?(?:\s|ค่ะ|ครับ|$))/u';

    /** ถามวิธี/แจ้งปัญหา/เรื่องตะกร้า → ให้ Eve ตอบตามปกติ */
    private const NOT_START = '/(?:ยังไง|อย่างไร|ทำไง|ตรงไหน|ที่ไหน|หน้าไหน|ทำไม|เพราะอะไร|คืออะไร|กี่|เท่าไ|ขั้นตอน|วิธี|พาไป|เปิดหน้า|ไม่ได้|ไม่ขึ้น|ไม่ต้อง|ไม่อยาก|อย่า|แล้ว(?:$|\s|ค่ะ|ครับ)|ตะกร้า|รถเข็น|ลูกค้า|ออเดอร์|คำสั่งซื้อ|สต็?[อ๊]?อก)/u';

    private const QUESTION = '/(?:ยังไง|อย่างไร|อะไร|(?<!ผ้า)(?<!เส้น)ไหม|มั้ย|หรือเปล่า|รึเปล่า|ทำไม|เท่าไ|เมื่อไ|ที่ไหน|\?)/u';

    private const CANCEL = '/^(?:\s|ขอ|น้อง\s*eve|eve)*(?:ยกเลิก|ไม่ลงแล้ว|ไม่เอาแล้ว|เลิกทำ|ไม่ทำแล้ว|หยุด)(?:การ)?(?:ลง)?(?:สินค้า|รายการ|เมนู)?(?:นี้)?(?:\s|ค่ะ|คะ|ครับ|นะ|ก่อน|เลย)*$/iu';

    private const OK = '/^(?:\s|กด)*(?:ok|okay|โอเค|ตกลง|ยืนยัน|ทำเลย|ลงเลย|เอาเลย|จัดเลย|ได้เลย|ถูกต้อง(?:แล้ว)?|ถูกแล้ว|เริ่มเลย)(?:\s|ค่ะ|คะ|ครับ|นะ|เลย|จ้า)*$/iu';

    private const FIELD_NAMES = ['channel' => 'ร้าน', 'name' => 'ชื่อ', 'cost' => 'ต้นทุน', 'profit' => 'กำไร', 'price' => 'ราคาขาย', 'pv' => 'PV', 'category_id' => 'หมวด', 'quantity' => 'จำนวน', 'made_to_order' => 'ทำตามสั่ง', 'unit' => 'หน่วย', 'addons' => 'ตัวเลือกเสริม', 'description' => 'รายละเอียด'];

    public function __construct(
        private readonly EveProductDesk $desk,
        private readonly EveProductAccess $access,
        private readonly ProductBriefAi $ai,
    ) {}

    /**
     * จัดการเองถ้าเป็นเรื่องลงสินค้า · null = ไม่ใช่เรื่องนี้ ให้ Eve ตอบตามปกติ
     *
     * @param  bool  $inCard  ร้านกำลังเปิดการ์ดลงสินค้าอยู่ในแชท
     * @return array{reply: string, mood: string, actions: array<int, array<string, string>>, product_draft: ?array<string, mixed>}|null
     */
    public function handle(EveActor $actor, string $message, bool $inCard): ?array
    {
        if (! EveProductAccess::enabled()) {
            return null;
        }
        $starts = $this->wantsToStart($message);
        if (! $starts && ! $inCard) {
            return null;
        }

        if ($actor->isGuest()) {
            return $starts ? $this->answer(
                'Eve ช่วยลงสินค้าจากรูปถ่ายให้ได้ค่ะ เข้าสู่ระบบด้วยบัญชีของร้านก่อน แล้วพิมพ์บอก Eve อีกครั้งได้เลย',
                [$this->link('เข้าสู่ระบบ', 'login'), $this->link('สมัครสมาชิก', 'register')]
            ) : null;
        }

        try {
            $draft = $this->desk->open($actor->user);
            if ($draft !== null && ($inCard || $starts)) {
                return $this->talk($actor, $draft, $message, $starts);
            }

            return $starts ? $this->begin($actor, $message) : null;
        } catch (EveProductException $e) {
            return $this->answer($e->getMessage(), $this->exceptionActions($e));
        } catch (Throwable $e) {
            Log::error('Eve product: chat failed', ['user_id' => $actor->user->id, 'error' => $e->getMessage()]);

            return $this->answer('ขออภัยค่ะ Eve จดข้อมูลสินค้าไม่สำเร็จ ลองพิมพ์ใหม่อีกครั้งนะคะ ยังไม่มีการหักเงินค่ะ', []);
        }
    }

    public function wantsToStart(string $message): bool
    {
        // "ช่วยลงสินค้าให้หน่อยได้ไหม" = ขอให้ทำ
        $polite = preg_match('/(?:ช่วย|ขอ|ให้|หน่อย).{0,60}ได้(?:ไหม|มั้ย|ป่ะ|ปะ|หรือเปล่า|รึเปล่า)/u', $message) === 1;

        return mb_strlen($message) <= 500
            && preg_match(self::START, $message) === 1
            && preg_match(self::REQUEST, $message) === 1
            && preg_match(self::NOT_START, $message) !== 1
            && ($polite || preg_match('/(?:ไหม|มั้ย|หรือเปล่า|รึเปล่า|\?)/u', $message) !== 1);
    }

    /** เริ่มร่างใหม่ — บอกค่าบริการตั้งแต่ประโยคแรก */
    private function begin(EveActor $actor, string $message): ?array
    {
        $access = $this->access->shopsFor($actor->user);
        if ($access['shops'] === []) {
            // แอดมินที่ไม่มีร้านถามเรื่องงานหลังบ้าน → ให้สมองแอดมินตอบ
            return $actor->isAdmin() ? null : $this->noShop($access['blocked']);
        }

        $draft = $this->desk->start($actor->user);
        $fee = EveProductAccess::fee();
        $intro = 'ได้เลยค่ะ Eve ช่วยคิดราคา แต่งรูป และลงสินค้าให้ '
            .($fee > 0 ? 'ค่าบริการครั้งละ '.EveProductBilling::baht($fee).' หักจากกระเป๋าตอนกด OK หลังทวนข้อมูลแล้วเท่านั้น' : 'ไม่มีค่าบริการค่ะ');

        $result = $this->desk->applyMessage($draft, $message, $this->ai);

        return $this->next($draft->refresh(), $result, $intro);
    }

    private function talk(EveActor $actor, EveProductDraft $draft, string $message, bool $starts): ?array
    {
        if ($draft->status === EveProductDraft::PROCESSING) {
            return preg_match(self::QUESTION, $message) === 1 && ! $starts
                ? null
                : $this->answer('Eve กำลังทำรูปและลงสินค้าให้อยู่ค่ะ ปกติใช้เวลา 1 ถึง 2 นาที เสร็จแล้วจะขึ้นในการ์ดนี้เลย', [], $draft);
        }

        if (preg_match(self::CANCEL, $message)) {
            $this->desk->cancel($draft);

            return $this->answer('ยกเลิกแล้วค่ะ ไม่มีการหักเงิน อยากลงสินค้าเมื่อไหร่บอก Eve ได้เลยนะคะ', [], $draft->refresh());
        }

        $complete = $this->desk->missing($draft) === [];
        if ($complete && preg_match(self::OK, $message)) {
            return $this->answer('ตรวจข้อมูลในการ์ดแล้วกดปุ่ม OK ได้เลยค่ะ Eve หักเงินจากการพิมพ์ในแชทไม่ได้ ต้องกดปุ่มเองเพื่อความปลอดภัย', [], $draft);
        }

        $result = $this->desk->applyMessage($draft, $message, $this->ai);
        if ($result['changed'] === [] && $result['notes'] === []) {
            if ($starts) {
                return $this->next($draft->refresh(), $result, 'มีสินค้าที่ค้างไว้อยู่ค่ะ ทำต่อจากเดิมได้เลย');
            }
            // ถามเรื่องอื่นระหว่างลงสินค้า → Eve ตอบตามปกติ การ์ดยังอยู่
            if (preg_match(self::QUESTION, $message) || $complete) {
                return null;
            }

            return $this->next($draft->refresh(), $result, 'Eve อ่านคำตอบนี้ไม่เข้าใจค่ะ');
        }

        return $this->next($draft->refresh(), $result);
    }

    /** บอกว่าจดอะไรไปแล้ว แล้วถามข้อถัดไป หรือชวนให้ตรวจแล้วกด OK */
    private function next(EveProductDraft $draft, array $result, string $intro = ''): array
    {
        $lines = [$intro];
        $noted = array_intersect_key(self::FIELD_NAMES, array_flip($result['changed']));
        if (! $draft->field('made_to_order')) {
            unset($noted['made_to_order']); // บอกจำนวน = ปิด "ทำตามสั่ง" ให้เอง ไม่ต้องบอกว่าจดเรื่องนี้
        }
        if ($noted !== []) {
            $lines[] = 'จดแล้วค่ะ: '.implode(' · ', $noted);
        }
        array_push($lines, ...$result['notes']);

        $question = $this->desk->question($draft);
        $actions = [];
        if ($question !== null) {
            $lines[] = $question['text'];
            $actions = array_map(fn ($c) => ['label' => $c['label'], 'say' => $c['say']], $question['chips']);
        } elseif ($problems = $this->desk->problems($draft)) {
            array_push($lines, ...$problems);
        } else {
            $fee = EveProductAccess::fee();
            $lines[] = 'ข้อมูลครบแล้วค่ะ Eve ทวนไว้ในการ์ด ตรวจดูก่อน ถ้าถูกต้องกด OK '
                .($fee > 0 ? 'แล้วหัก '.EveProductBilling::baht($fee).' จากกระเป๋า' : 'ได้เลย').' อยากแก้ตรงไหนพิมพ์บอก หรือกดแก้ในการ์ดได้';
        }

        return $this->answer(implode("\n", array_filter($lines)), $actions, $draft);
    }

    /** ยังไม่มีร้าน / ร้านยังไม่พร้อม → บอกทางไปต่อ */
    private function noShop(array $blocked): array
    {
        if ($blocked !== []) {
            $first = reset($blocked);

            return $this->answer($first['message'].' ทำขั้นตอนนี้เสร็จแล้ว Eve ช่วยลงสินค้าให้ได้เลยค่ะ', array_filter([
                $first['url'] ? ['label' => $first['label'], 'url' => $first['url']] : null,
                isset($blocked[EveProductDraft::CHANNEL_FRESH]) ? null : $this->link('เปิดร้านตลาดไทยพร้อม', 'taladsod.register-seller'),
            ]));
        }

        return $this->answer(
            "ต้องมีร้านก่อนถึงจะลงสินค้าได้ค่ะ เลือกแบบที่ตรงกับของที่ขายได้เลย\n- ร้านตลาดไทยพร้อม: ขายอาหารหรือของสด ส่งใกล้บ้าน สมัครได้เลย\n- ร้าน e-commerce: ขายของส่งพัสดุทั่วประเทศ ต้องยืนยันตัวตนก่อน\n\nเปิดร้านเสร็จแล้วกลับมาบอก Eve ว่า ".self::SAY,
            [$this->link('เปิดร้านตลาดไทยพร้อม', 'taladsod.register-seller'), $this->link('เปิดร้าน e-commerce', 'seller.onboarding.index')]
        );
    }

    private function exceptionActions(EveProductException $e): array
    {
        return isset($e->data['url']) ? [['label' => $e->data['url_label'] ?? 'ไปทำขั้นตอนนี้', 'url' => $e->data['url']]] : [];
    }

    private function answer(string $reply, array $actions, ?EveProductDraft $draft = null): array
    {
        return [
            'reply' => $reply,
            'mood' => 'happy',
            'actions' => array_values(array_filter($actions)),
            'product_draft' => $draft !== null ? $this->desk->present($draft) : null,
        ];
    }

    private function link(string $label, string $route): ?array
    {
        return Route::has($route) ? ['label' => $label, 'url' => route($route)] : null;
    }
}
