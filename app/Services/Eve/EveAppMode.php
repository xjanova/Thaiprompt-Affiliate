<?php

namespace App\Services\Eve;

use App\Http\Controllers\EveAssistantController;
use App\Services\Eve\Product\EveProductAccess;
use App\Services\Payment\CompanyBankAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Throwable;

/**
 * 📱 น้อง Eve ตอนคุยในแอปมือถือ — สมองชุดเดียวกับเว็บ ต่างแค่กติกาของร้านค้าแอป
 *
 *   - สายงาน คอมมิชชั่น แรงค์ คริปโต อัปเกรดเป็นนักธุรกิจ: แอปไม่มีเรื่องเหล่านี้ → บอกสั้นๆ แล้วพาไปเว็บไซต์
 *   - ซื้อแพ็กเกจหรือของดิจิทัล: ไม่ชวน ไม่มีปุ่ม (Google Play ห้ามพาไปจ่ายนอกแอป)
 *   - ปุ่มที่ส่งให้แอปมีชื่อ route ติดไป แอปจะได้เปิดจอของตัวเองแทนหน้าเว็บ
 *
 * เปิดโหมดนี้จาก middleware ของ API แอปเท่านั้น (EveAppRequest) ไม่รับจากข้อมูลที่ไคลเอนต์ส่งมา
 */
class EveAppMode
{
    public const FLAG = 'eve_app';

    /** หัวข้อของ EveIntentResolver ที่แอปไม่แสดง */
    public const HIDDEN_TOPICS = ['team', 'tree', 'commission', 'rank'];

    /** หัวข้อที่แอปไม่มี แม้จะไม่ใช่หัวข้อของตัวอ่านเจตนา */
    private const HIDDEN_ASK = '/(คริปโต|(?<![a-z])crypto|บิ[ตท]คอย|bitcoin|(?<![a-z])tpix|สเต[กค]กิ้ง|staking|(?<![a-z])dex(?![a-z])|เทรดเหรียญ|ขุดเหรียญ|แผนธุรกิจ|แผนรายได้|(?<![a-z])mlm)/iu';

    /** ชวนเพื่อนและผังสมาชิก แอปมีจอของตัวเอง */
    private const INVITE = '/(ชวน(?!ซื้อ|ขาย)|แนะนำเพื่อน|(?:รหัส|ลิงก์|ลิ้งก์|ลิ้ง)\s?(?:ผู้)?แนะนำ|ผังสมาชิก)/u';

    /** ถามวิธีเติมเงิน (ถามว่าเติมแล้วเงินไม่เข้า = ให้คุยต่อตามปกติ) */
    private const TOPUP = '/(เติม\s?เงิน|ฝาก\s?เงิน|เติมกระเป๋า|เงินเข้ากระเป๋า|(?<![a-z])top\s?-?up(?![a-z]))/iu';

    /** แอปรุ่นแรกที่เติมเงินด้วยโอนธนาคารในแอปได้ (3.406.0) */
    private const BANK_TOPUP_BUILD = 63;

    private const TOPUP_PROBLEM = '/(ไม่เข้า|ไม่ขึ้น|ไม่ได้รับ|หาย|ผิด|ซ้ำ|สลิป|ประวัติ|สถานะ|ยกเลิก|แล้ว(?!ใช้|จ่าย|ซื้อ))/u';

    /** คำที่ต้องไม่ปรากฏบนจอแชทของแอป (คำตอบของโมเดล + ความจำที่คุยไว้บนเว็บ) */
    private const HIDDEN_WORDS = '/(คอมมิ[ชส]ชั?่?น|ค่าคอม|ดาว(?:น์)?ไลน์|อั[พป]ไลน์|สายงาน|ลูกทีม|แม่ทีม|เลื่อนขั้น|แรง[คก]์|โบนัสทีม|จับคู่ทีม|คริปโต|(?<![a-z])tpix|staking|นักธุรกิจ)/iu';

    /** หน้าเว็บที่แอปไม่ทำปุ่มไปหา */
    private const HIDDEN_ROUTES = [
        'user.mlm.', 'user.commissions', 'user.ranks.', 'user.team-transfer.', 'user.prospects.', 'user.marketing.', 'user.marketplace.',
        'user.fortune-referral.', 'user.crypto-wallet.', 'user.tokens.', 'user.dex.', 'user.staking.', 'user.tpix.', 'tpix-pay.', 'user.video-coins.',
        'user.business-card.', 'chatbot.marketplace.', 'marketplace.', 'my-rentals.', 'owner-dashboard.', 'seller.packages', 'seller.commissions', 'official-shop.',
    ];

    public function __construct(
        private readonly EveBusinessUpgrade $business,
        private readonly EveProductHelper $products,
        private readonly CompanyBankAccount $company,
    ) {}

    public static function on(?Request $request = null): bool
    {
        return ($request ?? request())->attributes->get(self::FLAG) === true;
    }

    /**
     * ตอบเรื่องที่แอปไม่มีให้จบตั้งแต่ก่อนเรียกโมเดล (null = คุยต่อตามปกติ)
     *
     * @return array<string, mixed>|null
     */
    public function handle(EveActor $actor, string $message): ?array
    {
        if ($actor->isAdmin()) {
            return null;
        }
        if (EveProductAccess::enabled() && $this->products->wantsToStart($message)) {
            return $this->listing($actor);
        }

        if ($this->business->intent($message) !== null || preg_match(self::HIDDEN_ASK, $message) === 1) {
            return $this->onWebsite($actor);
        }

        if ($this->topupOnWebOnly() && preg_match(self::TOPUP, $message) === 1 && preg_match(self::TOPUP_PROBLEM, $message) !== 1) {
            return $this->topupOnWebsite($actor);
        }

        return preg_match(self::INVITE, $message) === 1 && ! $this->mentionsHidden($message) ? $this->invite($actor) : null;
    }

    /** ถามเฉพาะเรื่องที่แอปไม่แสดง (มีเรื่องอื่นปนอยู่ = ตอบเรื่องอื่นต่อได้ เช่น "สรุปบัญชีให้หน่อย") */
    public function onlyHidden(EveIntent $intent): bool
    {
        return $intent->topics !== [] && array_diff($intent->topics, self::HIDDEN_TOPICS) === [];
    }

    /** ข้อความมีเรื่องที่แอปต้องไม่แสดงหรือไม่ */
    public function mentionsHidden(string $text): bool
    {
        return preg_match(self::HIDDEN_WORDS, $text) === 1;
    }

    /** @return array<string, mixed> */
    public function onWebsite(EveActor $actor): array
    {
        return $actor->isGuest()
            ? $this->answer('เรื่องนี้ดูในแอปไม่ได้ค่ะ ดูรายละเอียดได้ที่เว็บไซต์หลังเข้าสู่ระบบนะคะ ส่วนเรื่องสั่งซื้อ ตลาดไทยพร้อม กระเป๋าเงิน และการใช้งานแอป ถาม Eve ได้เลยค่ะ', [$this->button('เข้าสู่ระบบ', 'login')], 'calm')
            : $this->answer('เรื่องนี้ดูในแอปไม่ได้ค่ะ เปิดดูที่เว็บไซต์ด้วยบัญชีเดียวกันได้เลย กดปุ่มด้านล่างแล้วไม่ต้องเข้าสู่ระบบซ้ำค่ะ', [$this->button('จัดการบนเว็บไซต์', 'user.dashboard')], 'calm');
    }

    /** กติกาเพิ่มในคำสั่งของโมเดล (ชนะเนื้อหาส่วนอื่นที่เขียนไว้สำหรับเว็บ) */
    public function rules(): string
    {
        return '[ตอนนี้เขาคุยอยู่ในแอปมือถือ ไม่ใช่เว็บ กติกานี้มาก่อนข้อความอื่น] '
            .'เรียกว่า "แอป" ไม่ใช่ "เว็บ". เมนูล่างของแอปคือ หน้าหลัก ร้านค้า ออเดอร์ กระเป๋าเงิน และบัญชีของฉัน. ห้ามบอกตำแหน่งเมนูแบบเว็บ (เมนูซ้าย แถบบน) บอกแค่ชื่อหน้าแล้วให้กดปุ่มใต้ข้อความ. '
            .'ห้ามพูดเรื่องสายงาน คอมมิชชั่น แรงค์ รายได้จากการชวนคน คริปโต หรือการลงทุน ถูกถามให้บอกว่าดูได้ที่เว็บไซต์. '
            .'ห้ามชวนซื้อหรือบอกวิธีซื้อแพ็กเกจ สมาชิกแบบเสียเงิน หรือของดิจิทัล.'
            .($this->topupOnWebOnly() ? ' ตอนนี้เติมเงินด้วยพร้อมเพย์หรือ QR ปิดอยู่ ห้ามสอนขั้นตอนนั้น ให้บอกว่าเติมด้วยการโอนธนาคารที่หน้าฝากเงินบนเว็บไซต์.' : '')
            .($this->topupByBankInApp() ? ' ตอนนี้เติมเงินด้วยพร้อมเพย์หรือ QR ปิดอยู่ ห้ามสอนขั้นตอนนั้น ให้สอนเติมด้วยการโอนผ่านธนาคารที่หน้าเติมเงินในแอป.' : '');
    }

    /** แอปรุ่นเก่ารับแค่พร้อมเพย์ — พร้อมเพย์ปิดแต่โอนธนาคารเปิด = เติมได้ที่เว็บไซต์ทางเดียว */
    private function topupOnWebOnly(): bool
    {
        return $this->bankOnly() && ! $this->appTakesBankTopup();
    }

    private function topupByBankInApp(): bool
    {
        return $this->bankOnly() && $this->appTakesBankTopup();
    }

    private function bankOnly(): bool
    {
        return ! $this->company->topupMethodEnabled('promptpay') && $this->company->topupMethodEnabled('bank_transfer');
    }

    private function appTakesBankTopup(): bool
    {
        return (int) request()->header('X-App-Build', '0') >= self::BANK_TOPUP_BUILD;
    }

    /**
     * ปุ่มสำหรับแอป: ตัดหน้าที่แอปไม่พาไป แล้วแนบชื่อ route กับค่าในลิงก์ให้แอปจับคู่กับจอของตัวเอง
     *
     * @param  array<int, array<string, mixed>>  $actions
     * @return array<int, array<string, mixed>>
     */
    public function actions(array $actions): array
    {
        $out = [];
        foreach ($actions as $action) {
            if (isset($action['say']) || isset($action['app'])) {
                $out[] = $action;

                continue;
            }
            if (($action['web'] ?? false) === true) {
                // ไม่ส่งชื่อ route = แอปเปิดหน้าเว็บ ไม่จับคู่กับจอของตัวเอง
                $out[] = ['label' => $action['label'], 'url' => $action['url']];

                continue;
            }
            [$name, $params] = $this->routeOf((string) ($action['url'] ?? ''));
            if ($name === null || $this->isHiddenRoute($name)) {
                continue;
            }
            $out[] = ['label' => EveAssistantController::stripEmoji((string) $action['label']), 'url' => $action['url'], 'route' => $name, 'params' => (object) $params];
        }

        return $out;
    }

    public function isHiddenRoute(string $name): bool
    {
        foreach (self::HIDDEN_ROUTES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{0: ?string, 1: array<string, string>} */
    private function routeOf(string $url): array
    {
        try {
            // ลิงก์ทั้งหมดสร้างจาก route() ของเราเอง — จับคู่ไม่ได้ = ไม่ใช่หน้าของเรา ไม่ทำปุ่ม
            $route = RouteFacade::getRoutes()->match(Request::create($url));

            return [$route->getName(), array_map(strval(...), array_filter($route->parameters(), is_scalar(...)))];
        } catch (Throwable) {
            return [null, []];
        }
    }

    /** @return array<string, mixed> */
    private function invite(EveActor $actor): array
    {
        return $actor->isGuest()
            ? $this->answer('ชวนเพื่อนได้หลังเข้าสู่ระบบค่ะ แล้วจะมีรหัส QR และลิงก์ของคุณให้ส่งต่อ', [$this->button('เข้าสู่ระบบ', 'login')])
            : $this->answer('ชวนเพื่อนในแอปได้เลยค่ะ กด ชวนเพื่อน จะมีรหัส QR และลิงก์ของคุณให้ส่งต่อ ส่วน ผังสมาชิก ใช้ดูคนที่คุณชวนมา', [
                ['label' => 'ชวนเพื่อน', 'app' => '/referral'],
                ['label' => 'ผังสมาชิก', 'app' => '/member-tree'],
            ]);
    }

    /** @return array<string, mixed> */
    private function topupOnWebsite(EveActor $actor): array
    {
        if ($actor->isGuest()) {
            return $this->answer('ตอนนี้เติมเงินด้วยการโอนธนาคารบนเว็บไซต์ค่ะ เข้าสู่ระบบก่อน แล้วถาม Eve อีกครั้ง จะมีปุ่มพาไปหน้าฝากเงินให้', [$this->button('เข้าสู่ระบบ', 'login')]);
        }
        $deposit = $this->button('เปิดหน้าฝากเงิน', 'user.wallet.deposit');

        return $this->answer(
            "ตอนนี้เติมเงินด้วยการโอนธนาคารบนเว็บไซต์ค่ะ พร้อมเพย์ยังปิดอยู่\n\n"
            ."1. กดปุ่ม เปิดหน้าฝากเงิน ด้านล่าง ไม่ต้องเข้าสู่ระบบซ้ำ\n"
            ."2. เลือกโอนผ่านธนาคาร กรอกยอด แล้วกด ดูยอดที่ต้องโอน\n"
            ."3. โอนเข้าบัญชีที่แสดงให้ตรงทุกสตางค์ แล้วแนบสลิปในหน้านั้น\n\n"
            .'ระบบตรวจสลิปแล้วเงินเข้ากระเป๋าค่ะ ถ้าโอนยอดไม่ตรง ไม่ต้องโอนใหม่ แนบสลิปใบที่โอนไปแล้วได้เลย',
            [$deposit === null ? null : $deposit + ['web' => true]],
        );
    }

    /** @return array<string, mixed> */
    private function listing(EveActor $actor): array
    {
        if ($actor->isGuest()) {
            return $this->answer('ลงขายสินค้าต้องเข้าสู่ระบบด้วยบัญชีของร้านก่อนค่ะ', [$this->button('เข้าสู่ระบบ', 'login')], 'calm');
        }

        return $this->answer('ในแอปเพิ่มสินค้าเองได้เลยค่ะ เลือกร้านที่จะลงขายจากปุ่มด้านล่าง ถ่ายรูป ใส่ชื่อกับราคา แล้วกดบันทึก', [
            ['label' => 'ร้านตลาดไทยพร้อม', 'app' => '/merchant/taladsod'],
            ['label' => 'ร้าน e-commerce', 'app' => '/merchant'],
        ]);
    }

    /** @return array<string, mixed> */
    private function answer(string $reply, array $actions, string $mood = 'happy'): array
    {
        return ['reply' => $reply, 'mood' => $mood, 'actions' => array_values(array_filter($actions))];
    }

    /** @return array{label: string, url: string}|null */
    private function button(string $label, string $route): ?array
    {
        return RouteFacade::has($route) ? ['label' => $label, 'url' => route($route)] : null;
    }
}
