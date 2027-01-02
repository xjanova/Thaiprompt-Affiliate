<?php

namespace App\Services\Eve;

use App\Models\FreshMarketSeller;
use App\Models\MlmMember;
use App\Models\Rider;
use App\Models\VendorStore;
use App\Services\Meeting\MeetingAccess;
use App\Services\MenuService;
use App\Services\ZoneAppointmentService;
use App\Support\DirectPayment;
use App\Support\LeadershipPanel;
use App\Support\ProviderPanel;
use App\Support\UserManual;
use Illuminate\Support\Facades\Route as RouteFacade;
use Throwable;

/**
 * 📍 "ตอนนี้ Eve ยืนอยู่หน้าไหน" + "จะพาลูกค้าไปไหนได้บ้าง"
 *
 * widget ส่งชื่อ route ปัจจุบันมา → ตัวนี้แปลงเป็นคำอธิบายภาษาไทยใส่ prompt
 * จับคู่คำถามกับเมนูทุกหน้าใน config/eve_pages.php และสร้างปุ่มที่ url ถูก resolve ฝั่งเซิร์ฟเวอร์ทั้งหมด
 *
 * 🔒 ห้าม echo url ที่ client ส่งมา — ทุก url สร้างจาก route() ของเราเอง
 *    และเช็ค RouteFacade::has() ก่อนเสมอ (route ถูกลบ/สะกดผิด = ข้าม ไม่ 500)
 */
class EvePageContext
{
    /** จำนวนปุ่มสูงสุดต่อหนึ่งคำตอบ */
    public const MAX_ACTIONS = 4;

    /** ปุ่มส่งต่อให้ทีมงาน */
    public const TICKET_LABEL = 'แจ้งทีมงาน (Ticket)';

    /** ลำดับสิทธิ์ — ใช้เทียบว่า tier ปัจจุบันสูงพอจะเห็นเมนูนั้นไหม */
    private const TIER_RANK = [
        EveActor::TIER_GUEST => 0,
        EveActor::TIER_CUSTOMER => 1,
        EveActor::TIER_SELLER => 1,
        EveActor::TIER_ADMIN => 2,
    ];

    /**
     * หัวข้อที่สมองส่วนอื่นจับได้ → หน้าที่ควรเสนอ (ใช้ตอนข้อความไม่มีชื่อเมนูตรงๆ เช่นพิมพ์แต่รหัสสมาชิก)
     * หน้าไหนเจ้าตัวเปิดไม่ได้จะถูกข้ามเอง จึงใส่ได้ทั้งแบบ "มีแล้ว" และ "ยังไม่มี"
     */
    private const TOPIC_ROUTES = [
        'team' => ['user.mlm.team'],
        'tree' => ['user.mlm.genealogy', 'user.mlm.management'],
        'kyc' => ['user.kyc.index'],
        'withdraw' => ['user.wallet.withdraw'],
        'wallet' => ['user.wallet.index'],
        'commission' => ['user.commissions', 'user.mlm.referral'],
        'order' => ['orders.index', 'taladsod.orders'],
        'rank' => ['user.ranks.dashboard'],
        'ticket' => ['user.tickets.create', 'user.tickets.index'],
        'rider' => ['user.rider.dashboard', 'user.rider.status', 'user.rider.register'],
        'shop' => ['seller.dashboard', 'taladsod.seller.dashboard', 'user.seller-apply.index', 'taladsod.register-seller'],
        'store' => ['seller.dashboard'],
        'sales' => ['seller.analytics.index', 'seller.analytics.products', 'taladsod.seller.earnings'],
        'bot' => ['chatbot.index', 'seller.packages', 'user.seller-apply.index'],
        'zone' => ['user.zone-map.index'],
        'service' => ['user.bookings.index', 'user.services.index'],
        'delivery' => ['orders.index'],
        'training' => ['user.classroom.index'],
    ];

    /** ลูกค้าถามหาเมนู/หน้า ไม่ใช่หาสินค้า */
    private const MENU_QUESTION = '/(เมนู(?!อาหาร|ข้าว|เด็ด|กับข้าว|เส้น|ก๋วยเตี๋ยว|เครื่องดื่ม|กาแฟ|ขนม|ของหวาน|แนะนำของ|ของร้าน|ร้าน|แนะนำ)|หน้าไหน|(อยู่|ดู|เข้า|ไป|ทำ|กด|แก้|เปลี่ยน)(ได้)?(ที่|ตรง)ไหน|พาไป(หน้า|ที่หน้า|เมนู)|เปิดหน้า)/u';

    /** ลูกค้าขอดูภาพรวมว่าระบบทำอะไรได้บ้าง */
    private const OVERVIEW_QUESTION = '/(มีเมนูอะไร|เมนูทั้งหมด|เมนูอะไรบ้าง|ทำอะไรได้(บ้าง)?|มีอะไรให้(ทำ|ใช้)|มีฟีเจอร์อะไร|มีระบบอะไร|ช่วยอะไรได้|แนะนำเมนู(?!อาหาร|ข้าว|เด็ด|กับข้าว|เส้น|ก๋วยเตี๋ยว|เครื่องดื่ม|กาแฟ|ขนม|ของหวาน|แนะนำของ|ของร้าน|ร้าน)|แนะนำการใช้งาน)/u';

    /** @var array<string,bool> ผลเช็คเงื่อนไขของเจ้าตัว (ถาม DB ครั้งเดียวต่อคำขอ) */
    private array $meets = [];

    /** @var array<int,string>|null หน้ารับชำระเงินตรงที่ซ่อนอยู่ (ถาม DB ครั้งเดียวต่อคำขอ) */
    private ?array $hidden = null;

    public function __construct(private readonly MenuService $menus) {}

    /**
     * อธิบายหน้าปัจจุบันเป็นข้อความสั้นๆ ใส่ system prompt
     * (คืนสตริงว่างถ้าไม่รู้จักหน้านั้น → Eve ก็แค่ไม่พูดถึงหน้า)
     */
    public function describe(?string $routeName): string
    {
        $page = $this->lookup($routeName);
        if (! $page) {
            return '';
        }

        $parts = ["[📍 ลูกค้ากำลังอยู่หน้า: {$page['title']}]"];
        if (! empty($page['desc'])) {
            $parts[] = 'หน้านี้คือ: '.$page['desc'];
        }
        if (! empty($page['can'])) {
            $parts[] = 'สิ่งที่ทำได้ที่นี่: '.$page['can'];
        }
        if (! empty($page['closed'])) {
            $parts[] = 'สถานะ: '.$page['closed'];
        }
        $parts[] = 'ถามถึงสิ่งที่ทำที่หน้านี้ไม่ได้ ให้บอกหน้าที่ถูกต้อง';

        return implode("\n", $parts);
    }

    /**
     * ดึงข้อมูลหน้าจากสมุดแผนที่ — เฉพาะชื่อที่อยู่ใน whitelist เท่านั้น
     *
     * @return array<string,mixed>|null
     */
    public function lookup(?string $routeName): ?array
    {
        if (! $routeName) {
            return null;
        }

        $pages = $this->pages();

        return $pages[$routeName] ?? null;
    }

    /**
     * ทุกหน้าในสมุดแผนที่ ยกเว้นคู่มือแบบเก่าที่ปิดอยู่ (UserManual) และรับชำระเงินตรงที่ยังไม่เปิด (DirectPayment)
     *
     * @return array<string,array<string,mixed>>
     */
    private function pages(): array
    {
        $this->hidden ??= DirectPayment::hiddenPages();

        return array_filter(
            array_diff_key((array) config('eve_pages.pages', []), array_flip($this->hidden)),
            fn (string $route) => ! UserManual::hides($route),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * หน้าที่แนะนำได้ตอนนี้ — ร้านทางการยังไม่มีสินค้าจริง = ไม่แนะนำหน้าร้านทางการและหน้าที่ผูกกับมัน
     *
     * @return array<string,array<string,mixed>>
     */
    private function openPages(): array
    {
        $pages = $this->pages();
        if (\App\Models\Product::officialShopOpen()) {
            return $pages;
        }

        return array_filter($pages, fn (string $route) => ! str_starts_with($route, 'official-shop.') && ! in_array($route, [
            'seller.marketing.select-product', 'seller.marketing.promotion-history',
            'seller.marketing.official-products', 'seller.marketing.warnings',
        ], true), ARRAY_FILTER_USE_KEY);
    }

    /** ถามหาเมนู/หน้า (รวมขอดูเมนูทั้งหมด) → ห้ามเอาไปค้นเป็นสินค้า */
    public function isMenuQuestion(string $message): bool
    {
        return preg_match(self::MENU_QUESTION, $message) === 1 || $this->wantsOverview($message);
    }

    public function wantsOverview(string $message): bool
    {
        return preg_match(self::OVERVIEW_QUESTION, $message) === 1;
    }

    /**
     * 🧭 หน้าที่ตรงกับคำถาม เรียงจากตรงที่สุด — เฉพาะหน้าที่คนคนนี้เปิดได้จริง
     *
     * คนที่ยังไม่ล็อกอินจะได้หน้าสมาชิกกลับไปด้วย (login = true) เพื่อบอกได้ว่ามีหน้านี้ แต่ต้องเข้าสู่ระบบก่อน
     *
     * @param  array<int,string>  $topics  หัวข้อที่สมองส่วนอื่นจับได้ (ใช้เมื่อข้อความไม่มีชื่อเมนูตรงๆ)
     * @return array<int,array{route:string,title:string,desc:string,can:string,closed:?string,login:bool,url:?string,hits?:array<int,string>}>
     */
    public function match(EveActor $actor, string $message, array $topics = [], int $limit = 3): array
    {
        $candidates = [];
        foreach ($this->openPages() as $route => $page) {
            $hits = $this->keywordHits($page, $message);
            if ($hits === [] || ! $this->canSee($actor, $page)) {
                continue;
            }

            $score = max(array_map('mb_strlen', $hits)) * 10 + min(count($hits) - 1, 3) * 3;
            // หน้าที่เจาะจงบทบาทของเขา (ร้านค้า/ไรเดอร์/ร้านตลาดไทยพร้อม) มาก่อนหน้าทั่วไปที่คำตรงเท่ากัน
            $score += ($page['tier'] ?? '') === EveActor::TIER_SELLER || ! empty($page['need']) ? 2 : 0;
            $candidates[] = ['route' => $route, 'page' => $page, 'hits' => $hits, 'score' => $score];
        }
        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);

        $picked = [];
        $used = [];
        $rest = $this->squash($message);
        foreach ($candidates as $c) {
            if (count($picked) >= $limit) {
                break;
            }
            // ตัดหน้าที่ติดมาเพราะคำสั้นซ้อนอยู่ในคำยาวที่เลือกไปแล้ว ("ออเดอร์ตลาดไทยพร้อม" ไม่ได้ถามถึงออเดอร์ร้านค้า)
            $still = array_filter($c['hits'], fn (string $k) => in_array($k, $used, true) || str_contains($rest, $k));
            if ($still === []) {
                continue;
            }
            $picked[] = $this->present($actor, $c['route'], $c['page']) + ['hits' => $c['hits']];
            foreach ($c['hits'] as $hit) {
                $used[] = $hit;
                $rest = str_replace($hit, '|', $rest);
            }
        }

        return $picked !== [] ? $picked : $this->matchTopics($actor, $topics, $limit);
    }

    /**
     * บล็อกเมนูใส่ prompt — Eve จะได้เรียกชื่อหน้าถูก ไม่แต่งเมนูขึ้นเอง
     *
     * @param  array<int,array<string,mixed>>  $matches  ผลจาก match()
     */
    public function describeMatches(EveActor $actor, array $matches): string
    {
        if ($matches === []) {
            return '';
        }

        $lines = ['[🧭 เมนูที่ตรงกับคำถามนี้]'];
        foreach ($matches as $m) {
            $path = $this->menuPath($actor, $m['route']);
            $lines[] = '- "'.$m['title'].'": '.$m['desc'].'. ทำได้: '.$m['can']
                .($path !== '' ? '. อยู่ที่เมนู: '.$path : '')
                .($m['closed'] ? '. '.$m['closed'].' ให้บอกลูกค้าตรงๆ' : '')
                .($m['login'] ? '. ต้องเข้าสู่ระบบก่อนถึงจะเปิดได้' : '');
        }
        $lines[] = 'เรียกชื่อหน้าตามนี้เท่านั้น ถ้าไม่มีหน้าไหนตรงจริงให้แนะนำตั๋วช่วยเหลือ.';

        return implode("\n", $lines);
    }

    /**
     * ภาพรวมเมนูทั้งหมดที่คนคนนี้เปิดได้ แยกหมวด (ใส่ prompt เฉพาะตอนขอดูภาพรวม)
     */
    public function overview(EveActor $actor): string
    {
        $groups = [];
        foreach ($this->openPages() as $route => $page) {
            if (($page['link'] ?? true) === false || ! empty($page['closed']) || ! $this->canSee($actor, $page)) {
                continue;
            }
            if ($actor->isGuest() && ($page['tier'] ?? EveActor::TIER_GUEST) !== EveActor::TIER_GUEST) {
                continue;
            }
            $groups[$page['group'] ?? 'อื่นๆ'][] = $page['title'];
        }

        $lines = ['[🗂️ เมนูทั้งหมดที่ลูกค้าคนนี้เปิดได้ แยกตามหมวด]'];
        foreach ($groups as $group => $titles) {
            $lines[] = "- {$group}: ".implode(', ', $titles);
        }
        if ($actor->isGuest()) {
            $lines[] = '- หลังเข้าสู่ระบบจะมี: กระเป๋าเงิน สายงานและคอมมิชชั่น ห้องเรียน ตั๋วช่วยเหลือ สมัครเปิดร้าน และสมัครไรเดอร์';
        }
        $lines[] = 'สรุปเป็นหมวดสั้นๆ ไม่ต้องไล่ทุกชื่อ แล้วถามว่าสนใจหมวดไหน.';

        return implode("\n", $lines);
    }

    /**
     * ปุ่มใต้คำตอบ: เมนูที่ตรงคำถามก่อน → บทเรียน → ปุ่มแจ้งทีมงาน → ถ้าไม่มีอะไรตรงเลยใช้ปุ่มลัดพื้นฐาน
     *
     * @param  array<int,array<string,mixed>>  $matches  ผลจาก match()
     * @param  array{label:string,url:string}|null  $learn  ปุ่มเข้าห้องเรียน (EveClassroomGuide::action)
     * @param  bool  $learnFirst  Eve ไม่รู้คำตอบ → บทเรียนมาก่อนเมนู
     * @param  array<string,string>|null  $offer  ปุ่มพิเศษที่ต้องอยู่หน้าสุด (EveBusinessUpgrade::offer)
     * @return array<int,array<string,string>>
     */
    public function actionsFor(EveActor $actor, array $matches, ?string $currentRoute = null, bool $offerTicket = false, ?array $learn = null, bool $learnFirst = false, ?array $offer = null): array
    {
        $actions = $this->topicActions($actor, $matches, $currentRoute, $offerTicket, $learn, $learnFirst, $offer);
        if (count($actions) === count(array_filter([$offer]))) {
            $actions = [...$actions, ...$this->shortcutsFor($actor, $currentRoute)];
        }

        return array_slice($actions, 0, self::MAX_ACTIONS);
    }

    /**
     * เฉพาะปุ่มของเรื่องที่ถาม (ว่าง = ไม่มีปุ่มตรงเรื่อง) — ใช้บอกโมเดลก่อนตอบด้วยว่าจะมีปุ่มอะไร
     *
     * ปุ่มเข้าสู่ระบบ บทเรียน และแจ้งทีมงาน ถูกพูดถึงในคำตอบเสมอ จึงกันที่ไว้ก่อน ที่เหลือค่อยให้เมนู
     *
     * @return array<int,array<string,string>>
     */
    public function topicActions(EveActor $actor, array $matches, ?string $currentRoute = null, bool $offerTicket = false, ?array $learn = null, bool $learnFirst = false, ?array $offer = null): array
    {
        // 🔑 คนที่ยังไม่ล็อกอินเปิดหน้าสมาชิกไม่ได้ → ให้ปุ่มเข้าสู่ระบบแทนปุ่มที่กดแล้วเด้ง
        $needsLogin = $actor->isGuest() && ($offerTicket || $learn !== null || collect($matches)->contains('login', true));
        $login = $needsLogin && RouteFacade::has('login') ? ['label' => 'เข้าสู่ระบบ', 'url' => route('login')] : null;

        $ticket = null;
        if ($offerTicket) {
            $support = $actor->isGuest()
                ? ['route' => 'contact', 'label' => 'ติดต่อทีมงาน']
                : ['route' => 'user.tickets.create', 'label' => self::TICKET_LABEL];
            $ticket = RouteFacade::has($support['route']) ? ['label' => $support['label'], 'url' => route($support['route'])] : null;
        }

        // หน้าเดียวกับปุ่มที่กันที่ไว้แล้ว → ใช้ชื่อปุ่มนั้นอันเดียว ไม่ให้มีปุ่มซ้ำ
        $used = array_column(array_filter([$login, $learn, $ticket]), 'url');
        $pages = [];
        foreach ($matches as $m) {
            if ($m['url'] !== null && $m['route'] !== $currentRoute && ! in_array($m['url'], $used, true)) {
                $pages[] = ['label' => $m['title'], 'url' => $m['url']];
                $used[] = $m['url'];
            }
        }
        $pages = array_slice($pages, 0, self::MAX_ACTIONS - count(array_filter([$offer, $login, $learn, $ticket])));

        return array_values(array_filter([$offer, $login, ...($learnFirst ? [$learn, ...$pages] : [...$pages, $learn]), $ticket]));
    }

    /**
     * ปุ่มลัดพื้นฐานที่ tier นี้เห็นได้ + route มีอยู่จริง
     *
     * @return array<int,array{label:string,url:string}>
     */
    public function shortcutsFor(EveActor $actor, ?string $currentRoute = null): array
    {
        $rank = self::TIER_RANK[$actor->tier] ?? 0;
        $out = [];

        foreach ((array) config('eve_pages.shortcuts', []) as $item) {
            $needed = self::TIER_RANK[$item['tier'] ?? EveActor::TIER_GUEST] ?? 0;
            if ($rank < $needed) {
                continue;
            }

            // 🔒 หน้าที่ถูก middleware กันตาม role จริงๆ (/seller/* = role:seller)
            //    ระดับ (rank) อย่างเดียวไม่พอ เพราะลูกค้ากับผู้ขายอยู่ระดับเดียวกันแต่คนละสิทธิ์
            //    ถ้าไม่กรองตรงนี้ ลูกค้าจะเห็นปุ่ม "แดชบอร์ดร้าน" แล้วกดโดนเด้งทันที = ปุ่มหลอก
            if (! empty($item['only']) && ! in_array($actor->tier, (array) $item['only'], true)) {
                continue;
            }

            $routeName = $item['route'] ?? '';
            if ($routeName === '' || $routeName === $currentRoute) {
                continue; // ไม่เสนอปุ่มไปหน้าที่ยืนอยู่แล้ว
            }

            $url = $this->urlFor($routeName);
            if ($url === null) {
                continue;
            }

            // 🎯 คะแนนความ "ตรงกับคนคนนี้" — ใช้จัดลำดับก่อนถูกตัดเหลือ 4 ปุ่ม
            //    ⚠️ สำคัญมาก: ผู้เรียกตัดเหลือ MAX_ACTIONS ถ้าปล่อยเรียงตาม config
            //    ปุ่มของ guest (ที่อยู่บนสุด) จะกินครบ 4 ช่องเสมอ → แอดมินไม่เคยเห็นปุ่ม
            //    "หลังบ้าน" และลูกค้าไม่เคยเห็น "กระเป๋าเงิน" เลยสักครั้ง
            $itemTier = $item['tier'] ?? EveActor::TIER_GUEST;
            $priority = self::TIER_RANK[$itemTier] ?? 0;

            // ⚠️ "ตรง tier เป๊ะ" ต้องชนะขาด ห้ามให้โบนัสเล็กๆ ทำให้คะแนนไปเสมอกัน
            //    (เคยตั้งโบนัส only=+1 แล้วปุ่มแอดมิน p=2 เท่ากับปุ่มลูกค้า p=1+1
            //     → เรียงตาม config ปุ่มลูกค้าขึ้นก่อน แอดมินเลยไม่เห็น "หลังบ้าน" อยู่ดี)
            if ($itemTier === $actor->tier) {
                $priority += 10;
            }
            if (! empty($item['only'])) {
                $priority++;   // เจาะจง role = ตรงกว่าปุ่มทั่วไปใน tier เดียวกัน
            }

            $out[] = ['label' => $item['label'], 'url' => $url, '_p' => $priority];
        }

        // เรียงจาก "ตรงกับ role นี้ที่สุด" ลงมา — PHP 8 sort เสถียร ของที่คะแนนเท่ากันจึงคงลำดับใน config
        usort($out, fn ($a, $b) => $b['_p'] <=> $a['_p']);

        return array_map(fn ($x) => ['label' => $x['label'], 'url' => $x['url']], $out);
    }

    /** คนคนนี้มีใบสมัครไรเดอร์แล้วหรือยัง (ทุกสถานะ) — ใช้ตีความคำอย่าง "งาน" "รอบ" "ใบสมัคร" */
    public function isRider(EveActor $actor): bool
    {
        return ! $actor->isGuest() && $this->meets($actor, 'rider');
    }

    /** คนคนนี้มีร้านตลาดไทยพร้อมไหม — เจ้าของร้านตลาดไทยพร้อมยังเป็นสมาชิกทั่วไป (role ไม่ใช่ seller) */
    public function hasFreshShop(EveActor $actor): bool
    {
        return ! $actor->isGuest() && $this->meets($actor, 'fresh_seller');
    }

    /** ข้อความพูดถึงหน้าใดหน้าหนึ่งที่รู้จักไหม (ไม่ดูสิทธิ์ ไม่แตะ DB) — ใช้แยกคำถามเรื่องระบบออกจากคุยทั่วไป */
    public function mentionsPage(string $message): bool
    {
        foreach ($this->pages() as $page) {
            if ($this->keywordHits($page, $message) !== []) {
                return true;
            }
        }

        return false;
    }

    /** ป้ายปุ่มไปหน้าหนึ่งที่รู้จัก (null = เปิดไม่ได้หรือไม่มีหน้านี้) */
    public function actionTo(EveActor $actor, string $route): ?array
    {
        $page = $this->lookup($route);

        return $page && $this->canSee($actor, $page) ? $this->present($actor, $route, $page) : null;
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * @param  array<int,string>  $topics
     * @return array<int,array<string,mixed>>
     */
    private function matchTopics(EveActor $actor, array $topics, int $limit): array
    {
        $out = [];
        foreach ($topics as $topic) {
            foreach (self::TOPIC_ROUTES[$topic] ?? [] as $route) {
                $page = $this->lookup($route);
                if ($page && ! isset($out[$route]) && $this->canSee($actor, $page)) {
                    $out[$route] = $this->present($actor, $route, $page);
                }
            }
        }

        return array_slice(array_values($out), 0, $limit);
    }

    /**
     * @param  array<string,mixed>  $page
     * @return array{route:string,title:string,desc:string,can:string,closed:?string,login:bool,url:?string}
     */
    private function present(EveActor $actor, string $route, array $page): array
    {
        $login = $actor->isGuest() && ($page['tier'] ?? EveActor::TIER_GUEST) !== EveActor::TIER_GUEST;
        $clickable = ! $login && ($page['link'] ?? true) !== false && empty($page['closed']);

        return [
            'route' => $route,
            'title' => $page['title'],
            'desc' => $page['desc'],
            'can' => $page['can'],
            'closed' => $page['closed'] ?? null,
            'login' => $login,
            'url' => $clickable ? $this->urlFor($route) : null,
        ];
    }

    /** ⚠️ route อาจถูกลบ/เปลี่ยนชื่อ หรือต้องการพารามิเตอร์ → คืน null (ปุ่มต้องกดได้ทันทีเท่านั้น) */
    private function urlFor(string $route): ?string
    {
        if (! RouteFacade::has($route)) {
            return null;
        }

        try {
            return route($route);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * คำของหน้านี้ที่ปรากฏในข้อความ
     *
     * ภาษาไทยไม่เว้นวรรค จึงเทียบแบบตัดช่องว่างทิ้ง · คำอังกฤษล้วนต้องตรงทั้งคำ ("live" ห้ามติดมากับ "delivery")
     *
     * @param  array<string,mixed>  $page
     * @return array<int,string>
     */
    private function keywordHits(array $page, string $message): array
    {
        $plain = mb_strtolower($message);
        $squashed = $this->squash($message);

        return array_values(array_filter(
            array_map(fn ($k) => $this->squash((string) $k), array_merge([$page['title']], $page['keywords'] ?? [])),
            fn (string $k) => $k !== '' && (preg_match('/^[a-z0-9]+$/', $k)
                ? preg_match('/(?<![a-z0-9])'.$k.'(?![a-z0-9])/', $plain) === 1
                : str_contains($squashed, $k))
        ));
    }

    private function squash(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $text) ?? $text);
    }

    /**
     * คนคนนี้เปิดหน้านี้ได้ไหม (บทบาท + เงื่อนไขของเจ้าตัว)
     *
     * @param  array<string,mixed>  $page
     */
    private function canSee(EveActor $actor, array $page): bool
    {
        $tier = $page['tier'] ?? EveActor::TIER_GUEST;
        if ($tier === EveActor::TIER_SELLER && ! in_array($actor->tier, [EveActor::TIER_SELLER, EveActor::TIER_ADMIN], true)) {
            return false;
        }

        $need = $page['need'] ?? null;

        return $need === null || $this->meets($actor, $need);
    }

    /**
     * เงื่อนไขของเจ้าตัว — ต้องตรงกับที่หน้านั้นเช็คจริง ไม่งั้นจะได้ปุ่มที่กดแล้วเด้ง
     */
    private function meets(EveActor $actor, string $need): bool
    {
        $user = $actor->user;
        if (! $user || $actor->isGuest()) {
            // ยังไม่ล็อกอิน: พูดถึงได้แค่หน้าที่ "ยังไม่มีก็สมัครได้"
            return in_array($need, ['guest_only', 'rider_apply', 'provider_apply', 'fresh_apply', 'not_seller', 'kyc_open', 'mlm'], true);
        }

        return $this->meets[$user->id.':'.$need] ??= (function () use ($user, $need): bool {
            try {
                return match ($need) {
                    'guest_only' => false,
                    'mlm' => MlmMember::where('user_id', $user->id)->exists(),
                    'kyc_open' => ! $user->isKycVerified() && ! $user->isKycPending(),
                    'zone_issuer' => app(ZoneAppointmentService::class)->canManage($user),
                    'ceo_panel' => LeadershipPanel::isCeo($user),
                    'zone_panel' => LeadershipPanel::canOpenZone($user),
                    'meeting_host' => app(MeetingAccess::class)->canHost($user),
                    'hive' => \App\Support\HiveLink::visibleTo($user),
                    'not_seller' => $user->role !== 'seller',
                    'bot_package' => VendorStore::userHasBotPackage($user),
                    'rider' => $this->riderStatus($user->id) !== null,
                    'rider_ready' => in_array($this->riderStatus($user->id), ['approved', 'suspended'], true),
                    'rider_waiting' => in_array($this->riderStatus($user->id), ['pending', 'rejected', 'inactive'], true),
                    'rider_apply' => in_array($this->riderStatus($user->id), [null, 'rejected', 'inactive'], true),
                    'provider' => ProviderPanel::stage($user) !== ProviderPanel::STAGE_NONE,
                    'provider_ready' => in_array(ProviderPanel::stage($user), [ProviderPanel::STAGE_APPROVED, ProviderPanel::STAGE_SUSPENDED], true),
                    'provider_waiting' => ProviderPanel::stage($user) === ProviderPanel::STAGE_APPLYING,
                    'provider_apply' => ProviderPanel::stage($user) === ProviderPanel::STAGE_NONE
                        || ProviderPanel::providerOf($user)?->verification_status === 'rejected',
                    'fresh_seller' => FreshMarketSeller::where('user_id', $user->id)->exists(),
                    'fresh_apply' => ! FreshMarketSeller::where('user_id', $user->id)->exists(),
                    default => false,
                };
            } catch (Throwable $e) {
                report($e);   // ตารางยังไม่มี/ฐานข้อมูลสะดุด = ไม่เสนอหน้านั้น ดีกว่าให้ปุ่มที่เปิดไม่ได้

                return false;
            }
        })();
    }

    private function riderStatus(int $userId): ?string
    {
        return Rider::where('user_id', $userId)->latest('id')->value('status');
    }

    /**
     * ตำแหน่งของหน้านี้ในเมนูจริง เช่น "กระเป๋าเงิน THB > ถอนเงิน"
     *
     * อ่านจาก MenuService (config/menus.php) → เปลี่ยนชื่อเมนูที่นั่นแล้ว Eve พูดตามเองทันที
     * บอกเฉพาะเมนูที่เขาเห็นแน่ๆ: สมาชิกเห็นเมนูสมาชิก ผู้ขายเห็นเมนูผู้ขาย
     */
    private function menuPath(EveActor $actor, string $route): string
    {
        $role = str_starts_with($route, 'seller.') ? 'seller' : 'user';
        if (! $actor->user || ($role === 'seller') !== ($actor->tier === EveActor::TIER_SELLER)) {
            return '';
        }

        try {
            foreach ($this->menus->getMenuForRole($role, $actor->user) as $menu) {
                foreach ($menu['submenu'] ?? [] as $sub) {
                    if (($sub['route'] ?? null) === $route) {
                        return $this->plainLabel($menu['label'] ?? '').' > '.$this->plainLabel($sub['label'] ?? '');
                    }
                }
                if (($menu['route'] ?? null) === $route) {
                    return $this->plainLabel($menu['label'] ?? '');
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return '';
    }

    /** ชื่อเมนูแบบไม่มีอีโมจิ (น้อง Eve ห้ามใช้อีโมจิในการสนทนา) */
    private function plainLabel(string $label): string
    {
        return trim(preg_replace('/[^\p{Thai}\p{Latin}\p{N}\s\/&().,+\-]/u', '', $label) ?? $label);
    }
}
