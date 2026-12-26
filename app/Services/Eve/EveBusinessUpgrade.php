<?php

namespace App\Services\Eve;

use App\Models\MlmMember;
use App\Services\BusinessUpgrade;
use App\Services\ReferralShareService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * น้อง Eve อัปเกรดบัญชีเป็นนักธุรกิจให้ เมื่อเจ้าของบัญชีบอกว่าต้องการ (เจ้าของระบบสั่ง 2026-12-25)
 *
 * 🔒 กฎ:
 *   - ทำกับบัญชีที่ล็อกอินอยู่เท่านั้น (Auth) ชื่อหรือรหัสคนอื่นในข้อความไม่มีผลว่าทำกับใคร
 *   - ตัดสินจากข้อความที่ผู้ใช้พิมพ์เท่านั้น คำตอบของ AI สั่งอัปเกรดไม่ได้
 *   - บอกชัด = ทำเลย · ถามหรือพูดกำกวม = ถามยืนยันพร้อมปุ่ม · ถามข้อมูล/ปฏิเสธ = ปล่อยให้ AI ตอบ
 *   - คำตอบเขียนจากเซิร์ฟเวอร์ทั้งหมด จึงไม่มีทางบอกว่าอัปเกรดแล้วทั้งที่ยังไม่ได้ทำ
 */
class EveBusinessUpgrade
{
    /** ข้อความที่ปุ่มในแชทส่งแทนผู้ใช้ */
    public const SAY = 'อัปเกรดเป็นนักธุรกิจให้หน่อย';

    /** ประโยคถามยืนยัน — ผู้ใช้ตอบ "ตกลง" ต่อจากประโยคนี้ = ยืนยันแล้ว */
    public const ASK_LINE = 'ให้ Eve อัปเกรดบัญชีนี้เป็นนักธุรกิจเลยไหมคะ';

    private const UNDER_CODE = ' โดยต่อสายใต้รหัส ';

    /** ตอบ "ตกลง" ช้ากว่านี้ (วินาที) ไม่นับว่าตอบคำถามเดิม */
    private const CONFIRM_SECONDS = 1800;

    private const MAX_LENGTH = 160;

    private const WORD = '(?:นักธุ(?:ระ|ร)?\s?กิ[จด]|บิสิเนส|(?<![a-z])business(?!\s?card)(?![a-z]))';

    private const UPGRADE = '(?:อั[ปพบฟ]\s?เก(?:รด|รท|ลด|ด)|(?<![a-z])upgrade(?![a-z]))';

    /** คำที่แทรกระหว่าง "อยาก/ขอ/อัปเกรด" กับ "นักธุรกิจ" ได้โดยความหมายไม่เปลี่ยน */
    private const FILLER = '(?:\s|จะ|ให้|ฉัน|ดิฉัน|ผม|หนู|เรา|พี่|ตัวเอง|บัญชี|ไอดี|id|รหัส|นี้|ของ|สมาชิก|ประเภท|แบบ|ระดับ|สาย|จาก|ผู้บริโภค|หน่อย|ช่วย|ได้|เปลี่ยน|ปรับ|เลื่อน|ขั้น|อยาก|ขอ|สมัคร|ตั้ง|เป็น|ไป|สู่|ขึ้น|มา|เข้า|ร่วม|ที|'.self::UPGRADE.')*+';

    /** ท้ายประโยคที่เป็นแค่คำสุภาพ/คำเร่ง (มีเรื่องอื่นต่อท้าย = ถามยืนยันก่อน) */
    private const POLITE = '(?:[\s.,!~]|ๆ|ครับผม|ครับ|คับ|คร้าบ|ค้าบ|ค่ะ|คะ|ค่า|จ้า|จ้ะ|จ๊ะ|นะ|น้า|หน่อย|ให้|เลย|ทันที|ที|ด้วย|เดี๋ยวนี้|ตอนนี้|วันนี้|ดิฉัน|ฉัน|ผม|หนู|เรา|พี่|บัญชี|ไอดี|นี้|ได้(?:ไหม|มั้ย|มั๊ย|ไม๊|ป่ะ|ปะ|หรือเปล่า|รึเปล่า)|น้อง|eve|อีฟ|ช่วย|ขอบคุณ|'.self::UPGRADE.')*+';

    /** ถามข้อมูล/เล่าเรื่องที่เกิดแล้ว/สมมติ → AI ตอบ */
    private const INFO = '/((?:อยาก|ขอ|ต้องการ)(?:จะ)?(?:รู้|ถาม|ทราบ|ดู|เห็น|เจอ|คุย|ปรึกษา|ข้อมูล|รายละเอียด)|คืออะไร|คือใคร|ทำไม|ต่าง(?:กัน|จาก)|เท่าไ|เท่าไร|กี่|ใคร|หรือยัง|รึยัง|ดี(?:ไหม|มั้ย|ยังไง|อย่างไร|กว่า)|อะไร|สิทธิ|ข้อดี|ข้อเสีย|เงื่อนไข|ถ้า|หาก|สมมติ|เมื่อ(?:วาน|ก่อน|ไ)|เพิ่ง|'.self::WORD.'\s?(?:ไป)?(?:เรียบร้อย)?แล้ว)/iu';

    private const NEGATIVE = '/(ไม่(?:ได้)?(?:อยาก|เอา|ต้องการ|สนใจ|ขอ|อั[ปพ]|เป็น|สมัคร|ต้อง|พร้อม|ใช่)|อย่า|เลิก|ออกจาก|กลับเป็นผู้บริโภค)/u';

    /** ถามวิธี/ถามว่าทำได้ไหม/ยังไม่ตัดสินใจ → ถามยืนยันพร้อมปุ่ม */
    private const UNSURE = '/(ยังไง|อย่างไร|ไหม|มั้ย|มั๊ย|ไม๊|หรือเปล่า|รึเปล่า|หรือไม่|ไหน|\?|สนใจ|อาจ|คิด|วันหลัง|พรุ่งนี้|ค่อย|ไว้)/u';

    /** "ช่วย...ให้หน่อยได้ไหม" = ขอให้ทำ ไม่ใช่ถามว่าทำได้หรือเปล่า */
    private const POLITE_REQUEST = '/(?:ช่วย|ขอ|ให้|หน่อย).{0,60}ได้(?:ไหม|มั้ย|มั๊ย|ไม๊|ป่ะ|ปะ|หรือเปล่า|รึเปล่า)/u';

    private const OTHER_PERSON = '/(เพื่อน|แฟน|สามี|ภรรยา|เมีย|ลูกทีม|ลูกค้า|ลูกชาย|ลูกสาว|พี่สาว|พี่ชาย|น้องสาว|น้องชาย|คนอื่น|ให้\s?(?:เขา|เค้า|แม่|พ่อ|คุณ))/u';

    /** อัปเกรดเรื่องอื่นของระบบ ไม่ใช่ประเภทสมาชิก */
    private const OTHER_UPGRADE = '/(แพ็?[กค]เก[จต]|ร้าน|แอป|บอท|แรง[กค]์|ระดับ|ตำแหน่ง|rank|เวอร์ชัน|ธนาคาร|พรีเมียม|premium|vip|นามบัตร)/iu';

    private const CONFIRM = '/^(?:ใช่|โอเค|ok|okay|ตกลง|ได้เลย|เอาเลย|เอา|จัดเลย|จัดไป|ยืนยัน|ทำเลย|ทำให้เลย|สมัครเลย|'.self::UPGRADE.')'.self::POLITE.'$/iu';

    public function __construct(private readonly BusinessUpgrade $upgrade) {}

    /**
     * จัดการเองถ้าเป็นเรื่องอัปเกรด · null = ไม่ใช่เรื่องนี้ ให้ Eve ตอบตามปกติ
     *
     * @param  callable():array<int,array<string,mixed>>  $history  บทสนทนาล่าสุดฝั่งเซิร์ฟเวอร์ (อ่านเฉพาะตอนผู้ใช้ตอบสั้นๆ อย่าง "ตกลง")
     * @return array{reply:string,mood:string,actions:array<int,array<string,string>>,upgraded:bool}|null
     */
    public function handle(EveActor $actor, string $message, callable $history): ?array
    {
        if ($actor->isAdmin()) {
            return null;
        }

        [$text, $code, $codeIsTarget] = $this->splitCode($message);
        $intent = $this->intent($text);
        if ($intent === null && ! $actor->isGuest()) {
            [$intent, $code] = $this->confirmIntent($message, $history);
        }
        if ($intent === null) {
            return null;
        }

        if ($actor->isGuest()) {
            return $this->answer(
                'อัปเกรดเป็นนักธุรกิจได้ค่ะ แต่ต้องเข้าสู่ระบบก่อน เพื่อให้ Eve รู้ว่าเป็นบัญชีของคุณ เข้าแล้วพิมพ์บอก Eve อีกครั้งได้เลย ถ้ายังไม่มีบัญชี เลือกเป็นนักธุรกิจได้ตั้งแต่ตอนสมัครค่ะ',
                [$this->link('เข้าสู่ระบบ', 'login'), $this->link('สมัครสมาชิก', 'register')]
            );
        }

        try {
            $member = MlmMember::where('user_id', $actor->user->id)->first();
            if ($member?->isBusiness()) {
                return $this->alreadyBusiness();
            }

            // พิมพ์รหัสของตัวเองมาเพื่อบอกว่าบัญชีไหน = ไม่ใช่รหัสผู้แนะนำ · "อัปเกรดรหัส X" ที่ไม่ใช่ของตัวเอง = พูดถึงคนอื่น
            if ($code !== null && $this->isOwnCode($code, $actor, $member)) {
                $code = null;
            } elseif ($code !== null && $codeIsTarget) {
                $intent = 'other';
            }

            return match ($intent) {
                'do' => $this->upgrade($actor, $code),
                'code' => $this->answer(
                    'พิมพ์รหัสของนักธุรกิจที่แนะนำมาด้วยได้เลยค่ะ เช่น "อัปเกรดเป็นนักธุรกิจ รหัส MLM1234" ถ้าไม่มีรหัส Eve ต่อสายใต้นักธุรกิจที่แนะนำคุณให้เอง',
                    [$this->say('อัปเกรดโดยไม่ใส่รหัส'), $this->link('ผังผู้บริหาร', 'user.mlm.management')]
                ),
                'other' => $this->answer(
                    'Eve อัปเกรดให้ได้เฉพาะบัญชีที่กำลังเข้าสู่ระบบอยู่ค่ะ ถ้าเป็นของคนอื่น ให้เจ้าของบัญชีเข้าสู่ระบบแล้วบอก Eve ได้เลย'."\n\n".'ถ้าหมายถึงบัญชีนี้ กดปุ่มด้านล่างได้ค่ะ',
                    [$this->say('อัปเกรดบัญชีนี้')]
                ),
                default => $this->answer(
                    "อัปเกรดได้เลยค่ะ ไม่มีค่าใช้จ่าย ทีมและยอดเดิมอยู่ครบ\nอัปเกรดแล้วเปลี่ยนกลับเองไม่ได้ ต้องแจ้งทีมงาน\n\n".self::ASK_LINE.($code !== null ? self::UNDER_CODE.$code : '').' กดปุ่มด้านล่าง หรือพิมพ์ว่า ตกลง',
                    [$this->say('อัปเกรดเลย', $code), $this->link('ผังผู้บริหาร', 'user.mlm.management')]
                ),
            };
        } catch (Throwable $e) {
            Log::warning('Eve: อัปเกรดนักธุรกิจไม่สำเร็จ', ['user_id' => $actor->user->id, 'error' => $e->getMessage()]);

            return $this->answer(
                'ขออภัยค่ะ ตอนนี้อัปเกรดให้ไม่สำเร็จ บัญชียังเป็นแบบเดิม ลองใหม่อีกครั้ง หรือกดแจ้งทีมงานได้เลยค่ะ',
                [$this->say('ลองอีกครั้ง'), $this->link(EvePageContext::TICKET_LABEL, 'user.tickets.create')],
                'concerned'
            );
        }
    }

    /**
     * ปุ่ม "อัปเกรดเป็นนักธุรกิจ" ใต้คำตอบของ AI เมื่อคุยเรื่องนักธุรกิจและยังอัปเกรดได้
     *
     * @return array{label:string,say:string}|null
     */
    public function offer(EveActor $actor, string $message): ?array
    {
        if ($actor->isGuest() || $actor->isAdmin()
            || preg_match('/'.self::WORD.'|ผังผู้บริหาร|ค่าบริหาร/iu', $message) !== 1
            || preg_match(self::NEGATIVE, $this->withoutNotYet($message)) === 1) {
            return null;
        }

        try {
            $member = MlmMember::where('user_id', $actor->user->id)->first();

            return $this->upgrade->available($member) ? $this->say('อัปเกรดเป็นนักธุรกิจ') : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * ผู้ใช้ต้องการอะไร: do = ทำเลย · ask = ถามยืนยัน · other = พูดถึงคนอื่น · code = จะใส่รหัสแต่ไม่ได้พิมพ์มา · null = ไม่ใช่เรื่องนี้
     */
    public function intent(string $message): ?string
    {
        $t = $this->withoutNotYet(trim(preg_replace('/\s+/u', ' ', mb_strtolower($message)) ?? ''));
        $named = preg_match('/'.self::WORD.'/iu', $t) === 1;

        if (preg_match(self::NEGATIVE, $t) === 1 || preg_match(self::INFO, $t) === 1) {
            return null;
        }

        if (! $named) {
            // "อัปเกรดไอดีให้หน่อย" ไม่ได้บอกว่าเป็นอะไร → ถามก่อน
            return preg_match('/'.self::UPGRADE.'/iu', $t) === 1
                && preg_match('/(ไอดี|(?<![a-z])id(?![a-z])|บัญชี|สมาชิก)/u', $t) === 1
                && preg_match(self::OTHER_UPGRADE, $t) !== 1 ? 'ask' : null;
        }

        $request = preg_match('/(?:อยาก|ขอ|ต้องการ|สมัคร|เปลี่ยน|ปรับ|เลื่อน|ช่วย|พร้อม|ทำให้|ตั้ง|'.self::UPGRADE.')'.self::FILLER.self::WORD.'(.*)$/iu', $t, $m) === 1;
        if (! $request) {
            return preg_match('/(?:สนใจ'.self::FILLER.self::WORD.'|'.self::WORD.'.{0,20}'.self::UPGRADE.')/iu', $t) === 1 ? 'ask' : null;
        }

        return match (true) {
            preg_match(self::OTHER_PERSON, $t) === 1 => 'other',
            preg_match('/(รหัส\s?(?:คน|ผู้)?แนะนำ|(?:ต่อ|อยู่)\s?ใต้|โค้ด)/u', $t) === 1 => 'code',
            mb_strlen($t) > self::MAX_LENGTH,
            preg_match('/^'.self::POLITE.'$/iu', $m[1]) !== 1,
            preg_match(self::UNSURE, $t) === 1 && preg_match(self::POLITE_REQUEST, $t) !== 1 => 'ask',
            default => 'do',
        };
    }

    /**
     * ตอบสั้นๆ ("ตกลง") ต่อจากที่ Eve เพิ่งถามเรื่องอัปเกรด
     *
     * @param  callable():array<int,array<string,mixed>>  $history
     * @return array{0:string|null,1:string|null} [ความต้องการ, รหัสผู้แนะนำที่คุยค้างไว้]
     */
    private function confirmIntent(string $text, callable $history): array
    {
        if (preg_match(self::CONFIRM, trim(mb_strtolower($text))) !== 1) {
            return [null, null];
        }

        $turns = $history();
        $last = end($turns) ?: [];
        $reply = (string) ($last['content'] ?? '');
        if (($last['role'] ?? '') !== 'assistant' || now()->getTimestamp() - (int) ($last['ts'] ?? 0) > self::CONFIRM_SECONDS) {
            return [null, null];
        }
        if (str_contains($reply, self::ASK_LINE)) {
            $code = preg_match('/'.preg_quote(trim(self::UNDER_CODE), '/').'\s([a-z0-9_-]{3,32})/iu', $reply, $m) === 1 ? $m[1] : null;

            return ['do', $code];
        }

        // AI ชวนคุยเรื่องอัปเกรดเอง → ถามให้ชัดก่อนทำ
        $offered = preg_match('/'.self::WORD.'/iu', $reply) === 1 && preg_match('/'.self::UPGRADE.'/iu', $reply) === 1;

        return [$offered ? 'ask' : null, null];
    }

    /** รหัสที่พิมพ์มาเป็นของเจ้าของบัญชีเอง (แบบเต็ม แบบสั้นไม่มี MLM หรือรหัสแนะนำเก่า) */
    private function isOwnCode(string $code, EveActor $actor, ?MlmMember $member): bool
    {
        $code = strtoupper($code);
        $own = array_filter([strtoupper((string) $member?->member_code), strtoupper((string) $actor->user->referral_code)]);

        return in_array($code, $own, true) || in_array(ReferralShareService::MEMBER_CODE_PREFIX.$code, $own, true);
    }

    private function upgrade(EveActor $actor, ?string $code): array
    {
        try {
            $result = $this->upgrade->run($actor->user, $code);
        } catch (ValidationException $e) {
            $why = (string) collect($e->errors())->flatten()->first();

            return $code !== null
                ? $this->answer(
                    $why."\n\nบัญชียังไม่ได้อัปเกรดค่ะ พิมพ์รหัสใหม่อีกครั้ง หรือให้ Eve อัปเกรดโดยไม่ใส่รหัสก็ได้",
                    [$this->say('อัปเกรดโดยไม่ใส่รหัส'), $this->link('ผังผู้บริหาร', 'user.mlm.management')],
                    'concerned'
                )
                : $this->answer($why, [$this->link(EvePageContext::TICKET_LABEL, 'user.tickets.create')], 'concerned');
        }

        if ($result['status'] !== 'upgraded') {
            return $this->alreadyBusiness();
        }

        $sponsor = $result['member']->management_sponsor_id
            ? MlmMember::whereKey($result['member']->management_sponsor_id)->value('member_code')
            : null;

        return ['upgraded' => true] + $this->answer(
            'อัปเกรดเรียบร้อยค่ะ บัญชีนี้เป็นนักธุรกิจแล้ว'.($sponsor ? " อยู่ในผังผู้บริหารใต้รหัส {$sponsor}" : ' และเข้าผังผู้บริหารแล้ว')
                ."\n\nผังผู้บริโภค ทีม และยอดเดิมอยู่ครบเหมือนเดิม",
            [$this->link('ดูผังผู้บริหาร', 'user.mlm.management'), $this->link('ลิงก์ชวนเพื่อน', 'user.mlm.referral')]
        );
    }

    private function alreadyBusiness(): array
    {
        // upgraded = true ให้หน้าที่เปิดค้างไว้ซ่อนการ์ดอัปเกรดด้วย
        return ['upgraded' => true] + $this->answer(
            'บัญชีนี้เป็นนักธุรกิจอยู่แล้วค่ะ ไม่ต้องอัปเกรดอีก',
            [$this->link('ดูผังผู้บริหาร', 'user.mlm.management')]
        );
    }

    /**
     * แยกรหัสออกจากข้อความ ("...นักธุรกิจ รหัส MLM4F75" → ข้อความที่เหลือ + รหัส)
     *
     * @return array{0:string,1:string|null,2:bool} ตัวที่สาม = รหัสบอกว่าจะอัปเกรดใคร ("อัปเกรดรหัส X เป็นนักธุรกิจ") ไม่ใช่รหัสผู้แนะนำ
     */
    private function splitCode(string $message): array
    {
        $patterns = [
            '/(?:(?:ใช้|ใส่|ต่อ|อยู่|ด้วย|มี|โดย)\s?)*(?:รหัส|โค้ด|code|ใต้)(?:\s|:|เป็น|คือ|รหัส|ของ|คน|ผู้|แนะนำ)*([a-z0-9][a-z0-9_-]{2,31})(?![a-z0-9])/iu',
            // รหัสสมาชิกในระบบขึ้นต้น MLM หรือ TP และมีตัวเลขเสมอ
            '/(?<![a-z0-9])((?:mlm|tp)(?=[a-z]*\d)[a-z0-9]{4,20})(?![a-z0-9])/iu',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message, $m) === 1) {
                $target = preg_match('/'.preg_quote($m[1], '/').'.*'.self::WORD.'/iu', $message) === 1
                    && preg_match('/(แนะนำ|ใต้|ชวน|อั[ปพ]ไลน์|แม่ทีม)/u', $message) !== 1;

                return [trim(str_replace($m[0], ' ', $message)), $m[1], $target];
            }
        }

        return [$message, null, false];
    }

    /** "ยังไม่ได้เป็นนักธุรกิจ อัปเกรดให้หน่อย" และ "ไม่มีรหัสผู้แนะนำ" ไม่ใช่การปฏิเสธ */
    private function withoutNotYet(string $text): string
    {
        return preg_replace('/ยังไม่(?:ได้)?เป็น|(?:โดย)?ไม่(?:ต้อง|มี|ได้)?\s?(?:ใส่|ใช้|กรอก|มี)?\s?(?:รหัส|โค้ด)(?:ผู้|คน)?(?:แนะนำ)?/u', '', $text) ?? $text;
    }

    /**
     * @param  array<int,array<string,string>|null>  $actions
     */
    private function answer(string $reply, array $actions, string $mood = 'happy'): array
    {
        return ['reply' => $reply, 'mood' => $mood, 'actions' => array_values(array_filter($actions)), 'upgraded' => false];
    }

    /** ปุ่มที่ส่งข้อความแทนผู้ใช้ */
    private function say(string $label, ?string $code = null): array
    {
        return ['label' => $label, 'say' => self::SAY.($code !== null ? ' รหัส '.$code : '')];
    }

    /** ปุ่มพาไปหน้า — ลิงก์สร้างจากชื่อ route ฝั่งเซิร์ฟเวอร์ */
    private function link(string $label, string $route): ?array
    {
        return Route::has($route) ? ['label' => $label, 'url' => route($route)] : null;
    }
}
