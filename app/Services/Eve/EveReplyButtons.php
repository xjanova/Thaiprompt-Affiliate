<?php

namespace App\Services\Eve;

use App\Http\Controllers\EveAssistantController;

/**
 * 🔘 น้อง Eve พูดถึงได้เฉพาะปุ่มที่ขึ้นใต้คำตอบนั้นจริง
 *
 * เดิม prompt บอกทุกครั้งว่า "ระบบแสดงปุ่มให้แล้ว" ทั้งที่ปุ่มอาจไม่ขึ้น (ยังไม่ล็อกอิน ยังไม่เปิดใช้ หรือยืนอยู่หน้านั้นแล้ว)
 * ผู้เยี่ยมชมจึงถูกบอกให้กด "เปิดร้าน e-commerce" แต่เห็นแค่ "เข้าสู่ระบบ" (เจอจริงบนเว็บ 2026-12-27)
 *
 *   1. describe()  คิดปุ่มก่อนเรียกโมเดล แล้วส่งชื่อปุ่มจริงไปใน prompt
 *   2. reconcile() โมเดลยังเรียกปุ่มที่ไม่มี → แก้ประโยคก่อนถึงลูกค้า
 *   3. signInFirst() ทุกหน้าที่ถามถึงต้องล็อกอิน แต่คำตอบไม่ได้บอก → เติมให้
 */
class EveReplyButtons
{
    /** คำที่บอกว่าปุ่มอยู่ในแชท ไม่ใช่ปุ่มบนหน้าเว็บ */
    private const BELOW = '\s*(?:(?:ที่)?(?:อยู่|ให้กด|ให้)?\s*(?:ด้านล่าง|ข้างล่าง|ใต้(?:ข้อความ|คำตอบ|แชท))(?:นี้)?)';

    private const OPEN = '["“\'‘*]*+';

    /** จบชื่อปุ่ม: ปิดเครื่องหมายคำพูด หรือขึ้นคำใหม่ ("ถอนเงินทั้งหมด" ไม่ใช่ปุ่ม "ถอนเงิน") */
    private const CLOSE = '(?:["”\'’*]++|(?=\s|$|[.,)]|ด้านล่าง|ข้างล่าง|ใต้|ที่อยู่|ให้กด|ได้|เพื่อ|แล้ว|ก่อน|เลย|ค่ะ|นะ|และ|หรือ|ใน|บน|ตรง))';

    /** บอกอยู่แล้วว่าปุ่มอยู่บนหน้าอื่น */
    private const ON_A_PAGE = '\s*(?:ใน|บน|ที่หน้า|ตรง|มุม|จากหน้า)';

    /**
     * ปุ่มที่จะขึ้นใต้คำตอบนี้ ส่งให้โมเดลก่อนตอบ
     *
     * @param  array<int,array<string,mixed>>  $actions  ปุ่มของเรื่องที่ถาม (ไม่รวมปุ่มลัดพื้นฐาน)
     */
    public function describe(array $actions): string
    {
        $labels = array_map(fn (array $a) => '"'.$this->plain((string) $a['label']).'"', $actions);
        if ($labels === []) {
            return '[ใต้คำตอบนี้ไม่มีปุ่มของเรื่องนี้ ห้ามบอกให้กดปุ่มใต้ข้อความ]';
        }

        return '[ปุ่มใต้คำตอบนี้มีแค่ '.implode(', ', $labels).'] ชวนกดได้เฉพาะชื่อเหล่านี้ ปุ่มอื่นต้องบอกว่าอยู่หน้าไหน.';
    }

    /**
     * ผู้เยี่ยมชมถามถึงหน้าสมาชิก แต่คำตอบไม่ได้บอกให้เข้าสู่ระบบก่อน → เติมประโยคเดียวพร้อมทางไปต่อ
     *
     * สั่งใน prompt อย่างเดียวไม่พอ: ลองบนเว็บจริง 2026-12-27 โมเดลไม่พูดถึงการเข้าสู่ระบบเลยทั้ง 3 คำถาม
     * มีหน้าที่เปิดได้เลยอยู่ด้วย (เช่นหน้าแนะนำการเปิดร้าน) = ไม่ต้องเติม เริ่มจากหน้านั้นได้
     *
     * @param  array<int,array<string,mixed>>  $actions  ปุ่มที่ส่งไปแสดงจริง
     * @param  array<int,array<string,mixed>>  $menus  หน้าที่ตรงคำถาม
     */
    public function signInFirst(string $reply, array $actions, array $menus, EveActor $actor): string
    {
        $locked = array_filter($menus, fn (array $m) => $m['login'] && $m['closed'] === null);
        $open = array_filter($menus, fn (array $m) => $m['url'] !== null);
        $loginShown = in_array('เข้าสู่ระบบ', array_map(fn (array $a) => $this->plain((string) $a['label']), $actions), true);
        if (! $actor->isGuest() || $locked === [] || $open !== [] || ! $loginShown || preg_match('/เข้าสู่ระบบ|ล็อกอิน|ล็อคอิน|login/iu', $reply) === 1) {
            return $reply;
        }

        return $reply."\n\n".'ขั้นตอนนี้ต้องเข้าสู่ระบบก่อนค่ะ กดปุ่ม "เข้าสู่ระบบ" ด้านล่าง แล้วถามอีกครั้ง Eve จะพาไปต่อ';
    }

    /**
     * คำตอบชวนกดปุ่มที่ไม่ได้ขึ้นจริง → เปลี่ยนเป็นทางที่ทำได้
     *
     * แตะเฉพาะชื่อหน้าในสมุดแผนที่ ปุ่มบนหน้าเว็บ (เช่น "บันทึก" ด้านล่างฟอร์ม) ไม่ถูกแก้
     *
     * @param  array<int,array<string,mixed>>  $actions  ปุ่มที่ส่งไปแสดงจริง
     * @param  array<int,array<string,mixed>>  $menus  หน้าที่ตรงคำถาม
     */
    public function reconcile(string $reply, array $actions, array $menus, EveActor $actor, ?string $currentRoute = null): string
    {
        if (preg_match('/ปุ่ม|กด|คลิก|แตะ/u', $reply) !== 1) {
            return $reply;
        }

        $shown = array_map(fn (array $a) => $this->squash((string) $a['label']), $actions);
        $loginShown = in_array($this->squash('เข้าสู่ระบบ'), $shown, true);
        $asked = array_column($menus, 'route');
        $flat = $this->squash($reply);

        // ชื่อเดียวกันมีได้หลายหน้า: หน้าที่ตรงคำถามหรือหน้าที่ยืนอยู่ตัดสินก่อน
        $titles = [];
        foreach ((array) config('eve_pages.pages', []) as $route => $page) {
            $key = $this->squash($page['title']);
            if (! str_contains($flat, $key) || in_array($key, $shown, true)) {
                continue;
            }
            $titles[$key] ??= ['title' => $page['title'], 'asked' => false, 'here' => false, 'member' => ($page['tier'] ?? EveActor::TIER_GUEST) !== EveActor::TIER_GUEST];
            $titles[$key]['asked'] = $titles[$key]['asked'] || in_array($route, $asked, true);
            $titles[$key]['here'] = $titles[$key]['here'] || $route === $currentRoute;
        }
        uksort($titles, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        $saidLogin = false;
        foreach ($titles as $t) {
            if ($t['here']) {
                continue;   // ยืนอยู่หน้านี้: ชื่อเดียวกันอาจเป็นปุ่มบนหน้านั้นจริงๆ
            }
            $name = implode('\s*', array_map(fn (string $w) => preg_quote($w, '/'), preg_split('/\s+/u', $t['title']) ?: []));
            $button = '(?:(?:กด|คลิก|แตะ)(?:ที่|เลือก)?\s*|(?<lead>มี|ที่|จาก|ผ่าน)\s*)?ปุ่ม(?:ชื่อ)?\s*'.self::OPEN.$name.self::CLOSE;
            $press = '(?:กด|คลิก|แตะ)(?:ที่|เลือก)?\s*'.self::OPEN.$name.self::CLOSE;
            // ถามถึงหน้านี้และรู้แน่ว่าไม่มีปุ่ม: ไม่ต้องรอคำว่า "ด้านล่าง"
            $below = $t['asked'] ? '(?:'.self::BELOW.'|(?!'.self::ON_A_PAGE.'))' : self::BELOW;

            $fixed = preg_replace_callback(
                '/(?:'.$button.$below.'|'.$press.self::BELOW.')/u',
                function (array $m) use ($t, $actor, $loginShown, $reply, &$saidLogin): string {
                    $at = (int) $m[0][1];
                    $space = preg_match('/^[^\s.,)]/u', substr($reply, $at + strlen($m[0][0]))) === 1 ? ' ' : '';
                    $lead = in_array($m['lead'][0] ?? '', ['ที่', 'จาก', 'ผ่าน'], true) ? ' ' : '';
                    $open = 'เปิดหน้า "'.$t['title'].'"'.$space;
                    if (! $actor->isGuest() || ! $t['member'] || $saidLogin || str_contains(substr($reply, 0, $at), 'เข้าสู่ระบบ')) {
                        return $lead.$open;
                    }
                    $saidLogin = true;

                    return $lead.($loginShown ? 'กดปุ่ม "เข้าสู่ระบบ" ด้านล่างก่อน แล้ว' : 'เข้าสู่ระบบก่อน แล้ว').$open;
                },
                $reply,
                -1,
                $count,
                PREG_OFFSET_CAPTURE
            );
            $reply = is_string($fixed) ? $fixed : $reply;   // UTF-8 เพี้ยน → คงคำตอบเดิม ห้ามหายทั้งก้อน
        }

        return $reply;
    }

    private function plain(string $label): string
    {
        return EveAssistantController::stripEmoji($label);
    }

    private function squash(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $this->plain($text)) ?? $text);
    }
}
