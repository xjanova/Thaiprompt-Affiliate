<?php

namespace Tests\Feature\FreshMarket;

use App\Models\AiApiKey;
use App\Models\FreshMarketCategory;
use App\Models\FreshMarketConversation;
use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Models\FreshMarketSetting;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletSetting;
use App\Services\FreshMarketBot\MaleVoice;
use App\Services\FreshMarketBot\MarketIntent;
use App\Services\FreshMarketBot\MarketKnowledge;
use App\Services\FreshMarketBot\MarketLinkGuide;
use App\Services\FreshMarketBot\MarketTopics;
use App\Services\FreshMarketChannelManager;
use App\Services\FreshMarketLineService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * 🧔 พี่ตลาดใน LINE (เจ้าของสั่ง 2026-12-24)
 *
 * "ตอบเป็นผู้ชาย ตอบได้ทุกอย่างในธุรกิจ ส่งลิงก์ถูกหน้า ค้นหาสินค้าได้เหมือนน้องอีฟแต่เฉพาะตลาดไทยพร้อม
 *  สินค้าในเว็บต้องมอบให้น้องอีฟ แนะนำไปหน้าเว็บหรือในแอป"
 */
class PhiTaladBotTest extends TestCase
{
    use RefreshDatabase;

    private const LINE_ID = 'Ubbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Cache::flush();
        URL::forceRootUrl('https://market.test');
        URL::forceScheme('https');
        $this->settings();
    }

    private function settings(array $overrides = []): void
    {
        FreshMarketSetting::query()->delete();
        FreshMarketSetting::clearCache();
        $settings = FreshMarketSetting::create(array_merge([
            'brand_name' => 'ตลาดไทยพร้อมทดสอบ',
            'ai_provider' => 'groq',
            'ai_model' => 'llama-3.3-70b-versatile',
            'platform_fee_percentage' => 10,
            'fee_mode' => 'percentage',
            'ai_enabled_in_idle' => true,
        ], $overrides));
        $settings->setLineCredentials(null, 'test-token');
        FreshMarketSetting::clearCache();
    }

    private function fakeAi(?string ...$answers): void
    {
        AiApiKey::create([
            'name' => 'เทส groq', 'provider' => 'groq', 'api_key' => 'test-groq-key', 'is_active' => true,
            'priority' => 50, 'purpose' => 'chat', 'last_test_passed_at' => now(),
        ]);
        $sequence = Http::sequence();
        foreach ($answers as $answer) {
            $sequence->push(['choices' => [['message' => ['content' => $answer]]], 'usage' => ['total_tokens' => 9]]);
        }
        Http::fake(['api.groq.com/*' => $sequence, '*' => Http::response()]);
    }

    private function aiText(string $text): string
    {
        return (string) json_encode(['text' => $text, 'buttons' => ['🔙 กลับเมนู']], JSON_UNESCAPED_UNICODE);
    }

    private function shop(string $name, bool $open = true, array $overrides = []): FreshMarketSeller
    {
        $shop = FreshMarketSeller::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'shop_name' => $name,
            'phone' => '0812345678',
            'address' => 'ตลาดทดสอบ',
            'latitude' => 13.75,
            'longitude' => 100.5,
            'is_active' => true,
            'is_suspended' => false,
            'is_verified' => true,
            'subscription_type' => 'free',
        ], $overrides));
        $shop->forceFill(['is_open' => $open])->save();

        return $shop;
    }

    private function listing(FreshMarketSeller $shop, string $title, float $price = 40, array $overrides = []): FreshMarketListing
    {
        $category = FreshMarketCategory::firstOrCreate(['slug' => 'food'], ['name' => 'อาหารปรุงสำเร็จ', 'is_active' => true]);

        return FreshMarketListing::create(array_merge([
            'seller_id' => $shop->id, 'category_id' => $category->id, 'title' => $title, 'price' => $price, 'unit' => 'จาน',
            'quantity_available' => 10, 'is_available' => true, 'status' => 'active', 'latitude' => 13.75, 'longitude' => 100.5,
        ], $overrides));
    }

    private function talk(?User $user = null, array $overrides = []): FreshMarketConversation
    {
        return FreshMarketConversation::create(array_merge([
            'line_user_id' => self::LINE_ID, 'user_id' => $user?->id, 'role' => 'buyer',
            'conversation_state' => FreshMarketConversation::STATE_IDLE, 'state_updated_at' => now(),
        ], $overrides));
    }

    private function say(string $message, array $extra = []): array
    {
        return (new FreshMarketChannelManager)->processMessage(self::LINE_ID, $message, $extra);
    }

    // ── แยกเจตนา ─────────────────────────────────────

    public function test_messages_are_sorted_to_the_right_helper(): void
    {
        $intent = app(MarketIntent::class);
        $cases = [
            MarketIntent::SEARCH => [
                'หาส้มตำ' => 'ส้มตำ', 'มีผักบุ้งขายไหม' => 'ผักบุ้ง', 'ข้าวกล้อง' => 'ข้าวกล้อง', 'หมูกระทะ' => 'หมูกระทะ', 'มะพร้าวน้ำหอม' => 'มะพร้าวน้ำหอม',
                'หาปลาทู 2 ตัว' => 'ปลาทู', 'ส้มตำ 2 จาน' => 'ส้มตำ', 'มีส้มตำส่งถึงบ้านไหม' => 'ส้มตำ', 'แซลมอนราคาเท่าไหร่คะ' => 'แซลมอน',
                'มีจิ้งหรีดทอดไหม' => 'จิ้งหรีดทอด', 'หาของสดใกล้บ้าน' => null, 'มีอะไรขายบ้าง' => null, 'หิวข้าว' => null,
            ],
            MarketIntent::ONLINE => [
                'หาหูฟังบลูทูธ' => 'หูฟังบลูทูธ', 'มีเสื้อยืดไหม' => 'เสื้อยืด', 'ขายเคสไอโฟนไหม' => 'เคสไอโฟน', 'อาหารแมว' => 'อาหารแมว',
                'เครื่องปั่นผลไม้' => 'เครื่องปั่นผลไม้', 'น้ำหอม' => 'น้ำหอม', 'หม้อทอดไร้น้ำมัน' => 'หม้อทอดไร้น้ำมัน', 'ขอน้องอีฟหาเสื้อให้หน่อย' => 'เสื้อ', 'ซื้อเสื้อในตลาดไทยพร้อมได้ไหม' => 'เสื้อ',
            ],
            MarketIntent::QUESTION => array_fill_keys([
                'ส่งถึงบ้านไหมคะ', 'ถอนเงินยังไง', 'ค่า GP เท่าไหร่', 'อยากเปิดร้านขายผัก', 'ขายส้มตำอยู่ อยากลงขาย', 'วิธีทำส้มตำ', 'กระเป๋าเงินอยู่ตรงไหน',
                'หมู่บ้านผมส่งได้ไหม', 'ขอเบอร์โทรศัพท์แอดมิน', 'ไม่เอาส้มตำ', 'พรุ่งนี้ฝนตกไหม', 'น้องอีฟคือใคร', 'คะแนนสะสมคืออะไร',
            ], null),
            MarketIntent::GREETING => array_fill_keys(['สวัสดีครับ', 'ดีจ้า', 'hello'], null),
            MarketIntent::EMPTY => array_fill_keys(['', '   ', '😀😀', '...', '5555', '?'], null),
        ];

        foreach ($cases as $kind => $messages) {
            foreach ($messages as $message => $query) {
                $got = $intent->classify((string) $message);
                $this->assertSame($kind, $got['kind'], "ข้อความ: {$message}");
                if (in_array($kind, [MarketIntent::SEARCH, MarketIntent::ONLINE], true)) {
                    $this->assertSame($query, $got['query'], "คำค้นของ: {$message}");
                }
            }
        }
    }

    // ── ค้นหาในตลาดไทยพร้อม ────────────────────────────────

    public function test_search_shows_real_open_market_items_with_price_shop_and_link(): void
    {
        Http::fake();
        $shop = $this->shop('เฮือนตำ');
        $item = $this->listing($shop, 'ส้มตำไทย', 45.5, ['main_image_url' => '/storage/fresh-market/tam.jpg']);
        $this->listing($shop, 'ส้มโอขาวน้ำผึ้ง', 80);
        $this->listing($this->shop('ร้านถูกระงับ', true, ['is_suspended' => true]), 'ส้มตำลับ');
        $this->listing($shop, 'ส้มตำหมดแล้ว', 40, ['quantity_available' => 0, 'track_stock' => true]);
        $this->talk();

        $tables = [];
        DB::listen(function ($q) use (&$tables): void {
            preg_match_all('/(?:from|join) `(\w+)`/', $q->sql, $m);
            $tables = array_merge($tables, $m[1]);
        });
        $reply = $this->say('หาส้มตำ');

        $this->assertCount(1, $reply['flex']['contents']);
        $this->assertStringContainsString('ส้มตำไทย ฿45.50/จาน ร้านเฮือนตำ', $reply['plain_text']);
        $this->assertStringContainsString(route('taladsod.listing', $item->slug), $reply['plain_text']);
        $card = json_encode($reply['flex'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('action=order&listing_id='.$item->id, $card);
        $this->assertStringContainsString('https://market.test/storage/fresh-market/tam.jpg', $card);
        $this->assertStringNotContainsString(' กม.', $card, 'ยังไม่รู้ตำแหน่งลูกค้า ห้ามแสดงระยะทาง');
        // พี่ตลาดห้ามแตะสินค้าในเว็บ และค้นของไม่ต้องใช้ AI
        $this->assertNotContains('products', $tables);
        Http::assertNothingSent();
    }

    public function test_looking_for_oranges_does_not_return_papaya_salad(): void
    {
        Http::fake();
        $shop = $this->shop('ร้านผลไม้');
        $this->listing($shop, 'ส้มตำไทย');
        $this->talk();

        $this->assertStringContainsString('ยังไม่มี "ส้ม"', $this->say('หาส้ม')['text']);

        $this->listing($shop, 'ส้มสายน้ำผึ้ง', 60);
        $reply = $this->say('หาส้ม');
        $this->assertCount(1, $reply['flex']['contents']);
        $this->assertStringContainsString('ส้มสายน้ำผึ้ง', $reply['plain_text']);
    }

    public function test_closed_shop_is_told_honestly_and_has_no_order_button(): void
    {
        Http::fake();
        $this->listing($this->shop('เฮือนตำ', false), 'ส้มตำไทย');
        $this->talk();

        $reply = $this->say('มีส้มตำไหม');

        $this->assertStringContainsString('ร้านปิดอยู่', $reply['text']);
        $this->assertStringNotContainsString('action=order', (string) json_encode($reply['flex']));
    }

    public function test_nothing_found_says_so_and_offers_other_ways(): void
    {
        Http::fake();
        $this->listing($this->shop('เฮือนตำ'), 'ส้มตำไทย');
        $this->talk();

        // ของสดที่ไม่มี → ไม่โยนไปน้องอีฟ · ของที่ไม่รู้จัก → บอกทางน้องอีฟด้วย
        $durian = $this->say('มีทุเรียนไหม');
        $this->assertStringContainsString('ยังไม่มี "ทุเรียน"', $durian['text']);
        $this->assertStringContainsString(route('taladsod.home'), $durian['text']);
        $this->assertStringNotContainsString('/storefront', $durian['text']);
        $this->assertArrayNotHasKey('flex', $durian);

        $this->assertStringContainsString('/storefront', $this->say('มีจิ้งหรีดทอดไหม')['text']);
        // อักขระพิเศษของ SQL ต้องไม่กลายเป็น "ตรงทุกอย่าง"
        $this->assertArrayNotHasKey('flex', $this->say('หา %%%'));
        $this->assertArrayNotHasKey('flex', $this->say('หา ส้_ตำ'));
    }

    public function test_budget_is_respected(): void
    {
        Http::fake();
        $shop = $this->shop('เฮือนตำ');
        $this->listing($shop, 'ส้มตำไทย', 40);
        $this->listing($shop, 'ส้มตำปูม้า', 150);
        $this->talk();

        $this->assertStringNotContainsString('ปูม้า', $this->say('หาส้มตำไม่เกิน 50 บาท')['plain_text']);
        $this->assertStringContainsString('ถูกสุดตอนนี้ ฿40', $this->say('หาส้มตำไม่เกิน 20 บาท')['text']);
    }

    public function test_shop_name_alone_finds_that_shop(): void
    {
        Http::fake();
        $this->listing($this->shop('ครัวลุงดำ'), 'ผัดกะเพรา');
        $this->talk();

        $this->assertStringContainsString('ผัดกะเพรา', $this->say('ครัวลุงดำ')['plain_text']);
    }

    public function test_item_searched_before_sharing_location_is_searched_again_nearby(): void
    {
        Http::fake();
        $shop = $this->shop('เฮือนตำ');
        $this->listing($shop, 'ส้มตำไทย');
        $this->listing($shop, 'คอหมูย่าง');
        $this->talk();

        $first = $this->say('หาส้มตำ');
        $this->assertTrue($first['quick_replies'][0]['location']);

        $near = (new FreshMarketChannelManager)->processLocation(self::LINE_ID, 13.76, 100.5);
        $this->assertStringContainsString('ส้มตำไทย', $near['plain_text']);
        $this->assertStringNotContainsString('คอหมูย่าง', $near['plain_text']);
        $this->assertStringContainsString('ห่าง 1.1 กม.', $near['plain_text']);
    }

    public function test_pressing_buy_again_forgets_the_earlier_item(): void
    {
        Http::fake();
        $shop = $this->shop('เฮือนตำ');
        $this->listing($shop, 'ส้มตำไทย');
        $this->listing($shop, 'คอหมูย่าง');
        $this->talk();

        $this->say('หาส้มตำ');
        $this->say('ซื้อของ');
        $near = (new FreshMarketChannelManager)->processLocation(self::LINE_ID, 13.76, 100.5);

        $this->assertCount(2, $near['flex']['contents']);
    }

    public function test_question_during_search_is_answered_not_searched(): void
    {
        Http::fake();
        $this->settings(['ai_enabled_in_idle' => false]);
        $this->talk(null, ['conversation_state' => FreshMarketConversation::STATE_SEARCH_LOCATION]);

        $this->assertStringContainsString('ไม่มีเก็บเงินปลายทาง', $this->say('จ่ายปลายทางได้ไหม')['text']);
        $this->assertStringContainsString('ส่งตำแหน่ง', $this->say('😀')['text']);
    }

    public function test_message_after_an_old_search_is_answered_right_away(): void
    {
        Http::fake();
        $this->listing($this->shop('เฮือนตำ'), 'ส้มตำไทย');
        $this->talk(null, ['conversation_state' => FreshMarketConversation::STATE_SEARCH_BROWSING, 'state_updated_at' => now()->subHours(3)]);

        $this->assertStringContainsString('ส้มตำไทย', $this->say('หาส้มตำ')['plain_text']);
    }

    public function test_card_never_carries_an_image_line_would_reject(): void
    {
        $this->assertNull(FreshMarketLineService::flexImageUrl('/images/taladsod/krapao-hero.webp'));
        $this->assertNull(FreshMarketLineService::flexImageUrl(null));
        $this->assertNull(FreshMarketLineService::flexImageUrl('http://example.com/a.jpg'));
        $this->assertSame('https://market.test/storage/a.png', FreshMarketLineService::flexImageUrl('/storage/a.png'));
        $this->assertSame('https://market.test/storage/%E0%B8%95%E0%B8%B3.jpg', FreshMarketLineService::flexImageUrl('/storage/ตำ.jpg'));
    }

    // ── ส่งต่อน้องอีฟ ─────────────────────────────────

    public function test_web_products_are_handed_to_eve_with_real_links(): void
    {
        Http::fake();
        $this->listing($this->shop('เฮือนตำ'), 'ส้มตำไทย');
        $this->talk();

        foreach (['หาหูฟังบลูทูธ' => 'หูฟังบลูทูธ', 'มีเสื้อยืดไหมคะ' => 'เสื้อยืด', 'หาส้มตำในเว็บ' => 'ส้มตำ'] as $message => $query) {
            $reply = $this->say($message);
            $this->assertStringContainsString('น้องอีฟ', $reply['text']);
            $this->assertStringContainsString(route('storefront.index', ['q' => $query]), $reply['text']);
            $this->assertStringContainsString(route('app.download'), $reply['text']);
            $this->assertArrayNotHasKey('flex', $reply);
        }
        Http::assertNothingSent();
    }

    /** ของที่คลังคำนึกว่าเป็นสินค้าเว็บ แต่ร้านตลาดไทยพร้อมลงขายจริง → พี่ตลาดค้นให้ */
    public function test_word_from_the_web_list_that_a_market_shop_really_sells_is_searched(): void
    {
        Http::fake();
        $this->listing($this->shop('แม่ทำเอง'), 'สบู่ขมิ้นทำมือ', 35);
        $this->talk();

        $this->assertStringContainsString('สบู่ขมิ้นทำมือ', $this->say('มีสบู่ไหม')['plain_text']);
    }

    // ── ลิงก์ ─────────────────────────────────────────

    public function test_every_link_opens_a_real_page(): void
    {
        $this->withoutVite();
        Http::fake();
        $guide = app(MarketLinkGuide::class);
        $all = ['member' => true, 'shop' => true, 'store' => true, 'rider' => true];

        $keys = $guide->keys();
        $this->assertGreaterThan(25, count($keys));
        foreach ($keys as $key) {
            foreach ([$all, []] as $status) {
                $links = $guide->resolve([$key], $status);
                $this->assertCount(1, $links, "ลิงก์ {$key} หา route ไม่เจอ");
                $link = reset($links);
                $response = $this->get($link['url']);
                $this->assertLessThan(400, $response->getStatusCode(), "{$key} → {$link['url']}");
                if ($link['login']) {
                    $response->assertRedirect();
                }
            }
        }

        foreach (MarketTopics::keys() as $topic) {
            $this->assertNotEmpty($guide->resolve(MarketTopics::links([$topic])), "หัวข้อ {$topic} ไม่มีลิงก์");
        }
    }

    public function test_links_follow_who_is_asking(): void
    {
        $guide = app(MarketLinkGuide::class);
        $member = User::factory()->create();
        $owner = User::find($this->shop('เฮือนตำ')->user_id);

        $new = $guide->statusFor($member);
        $this->assertSame(['shop_register'], array_keys($guide->resolve(['shop_dashboard'], $new)));
        $this->assertSame(['dashboard'], array_keys($guide->resolve(['register'], $new)));

        $shop = $guide->statusFor($owner);
        $this->assertSame(['shop_dashboard'], array_keys($guide->resolve(['shop_register'], $shop)));
        $this->assertSame(['rider_register'], array_keys($guide->resolve(['rider_status'], $shop)));

        $this->assertSame(['register'], array_keys($guide->resolve(['register'], $guide->statusFor(null))));
        $this->assertStringContainsString('เข้าสู่ระบบก่อน', $guide->render(['wallet'], $guide->statusFor(null)));
    }

    public function test_urls_written_by_ai_are_removed_and_only_catalog_links_are_sent(): void
    {
        $this->fakeAi($this->aiText("ถอนได้ที่ https://fake-bank.com/withdraw ค่ะ หรือ [กดที่นี่](https://evil.co/x) หรือ thaiprompt.shop/pay\n[LINK:wallet_withdraw] [LINK:no_such_page]"));
        $this->talk(User::factory()->create());

        $text = $this->say('ถอนเงินยังไง')['text'];

        $this->assertStringNotContainsString('fake-bank', $text);
        $this->assertStringNotContainsString('evil.co', $text);
        $this->assertStringNotContainsString('thaiprompt.shop', $text);
        $this->assertStringNotContainsString('[LINK', $text);
        $this->assertStringContainsString(route('user.wallet.withdraw'), $text);
    }

    // ── คำตอบเรื่องธุรกิจ ─────────────────────────────

    public function test_ai_prompt_is_male_and_carries_real_facts_for_the_question(): void
    {
        $this->fakeAi($this->aiText('ได้ครับ'));
        $conversation = $this->talk(User::factory()->create());
        $conversation->addMessage('assistant', 'สวัสดีค่ะ ดิฉันช่วยได้ค่ะ');

        $this->say('ถอนเงินยังไง');

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), 'api.groq.com')) {
                return false;
            }
            $messages = $request->data()['messages'];
            $system = $messages[0]['content'];
            $history = collect($messages)->where('role', 'assistant')->pluck('content')->implode('');

            return str_contains($system, 'ห้ามใช้คำพูดของผู้หญิง')
                && str_contains($system, 'วันที่ 15 และ 30 ของทุกเดือน')
                && str_contains($system, '- wallet_withdraw:')
                && $history === 'สวัสดีครับ ผมช่วยได้ครับ';
        });
    }

    public function test_made_up_money_is_replaced_by_the_systems_own_answer(): void
    {
        $this->fakeAi(
            $this->aiText('ค่า GP 25% ครับ รายได้ขั้นต่ำวันละ 1,500 บาท'),
            $this->aiText('ราคาทองวันนี้ 41,000 บาทครับ'),
            $this->aiText('ต้นทุน 30 บาทตามที่บอก ลองตั้งให้มีกำไรพอค่าแรงครับ'),
        );
        $this->talk(User::factory()->create());

        $fees = $this->say('ค่า GP เท่าไหร่');
        $this->assertStringNotContainsString('25%', $fees['text']);
        $this->assertStringContainsString('ฟรีค่า GP เดือนแรก', $fees['text']);

        $gold = $this->say('ทองวันนี้เป็นยังไง')['text'];
        $this->assertStringNotContainsString('41,000', $gold);
        $this->assertStringContainsString('ไม่มีข้อมูลที่ยืนยันได้', $gold);

        // ตัวเลขที่ลูกค้าพูดเอง ใช้ได้
        $this->assertStringContainsString('30 บาท', $this->say('ต้นทุน 30 บาท ควรตั้งราคายังไง')['text']);
    }

    public function test_ai_can_ask_the_system_to_search_or_hand_over(): void
    {
        $this->fakeAi($this->aiText('เดี๋ยวหาให้ครับ [FIND:ส้มตำ]'), $this->aiText('[EVE:โคมไฟ]'), $this->aiText('ลองเปิดพัดลมครับ [FIND:]'));
        $this->listing($this->shop('เฮือนตำ'), 'ส้มตำไทย');
        $this->talk();

        $this->assertStringContainsString('ส้มตำไทย', $this->say('อะไรแซ่บๆ ดับร้อนยังไงดี')['plain_text']);
        $this->assertStringContainsString('น้องอีฟ', $this->say('ห้องมืดทำยังไงดี')['text']);
        $this->assertStringNotContainsString('[FIND', $this->say('อากาศร้อนทำยังไงดี')['text']);
    }

    public function test_business_questions_are_answered_from_real_settings_when_ai_is_down(): void
    {
        // ไม่มีคีย์ AI เลย
        Http::fake();
        Setting::set('fresh_market.referral_fee_amount', '0', 'float', 'fresh_market');
        $this->talk(User::factory()->create());

        foreach ([
            'ถอนเงินยังไง' => ['ขั้นต่ำ' => 'วันที่ 15 และ 30', 'url' => route('user.wallet.withdraw')],
            'สมัครไรเดอร์ยังไง' => ['x' => 'ของค่าส่ง', 'url' => route('user.rider.register')],
            'อยากเปิดร้านขายผัก' => ['x' => 'จากนั้น 10%', 'url' => route('taladsod.register-seller')],
            'ชวนเพื่อนได้เงินไหม' => ['x' => 'ไม่การันตี', 'url' => route('user.mlm.referral')],
            'จ่ายปลายทางได้ไหม' => ['x' => 'ไม่มีเก็บเงินปลายทาง', 'url' => route('user.wallet.topup')],
            'ขายของยังไงให้ขายดี' => ['x' => 'ตั้งราคาจากต้นทุน', 'url' => route('taladsod.home').'/start/seller'],
            'ของไม่ครบทำไง' => ['x' => 'อย่าเพิ่งกดยืนยันรับของ', 'url' => route('contact')],
        ] as $question => $expected) {
            $text = $this->say($question)['text'];
            foreach ($expected as $needle) {
                $this->assertStringContainsString($needle, $text, $question);
            }
        }

        // เปิดหักภาษีตอนถอนเมื่อไหร่ พี่ตลาดบอกตามข้อความเดียวกับหน้าถอนเงิน
        foreach (['tax_enabled' => ['1', 'boolean'], 'tax_percentage' => ['3', 'number']] as $key => [$value, $type]) {
            WalletSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'label' => $key, 'group' => 'withdrawal', 'is_active' => true]);
        }
        Cache::flush();
        $tax = (string) app(WithdrawalService::class)->policyTexts()['tax'];
        $this->assertNotSame('', $tax);
        $this->assertStringContainsString($tax, $this->say('ถอนเงินโดนหักภาษีไหม')['text']);

        // ค่าชวนเพื่อนตลาดไทยพร้อมปิดอยู่ → ไม่พูดถึง · เปิดเมื่อไหร่ถึงบอกตามจริง
        $knowledge = app(MarketKnowledge::class);
        $this->assertStringNotContainsString('ค่าชวนเพื่อน', (string) $knowledge->answer('referral'));
        Setting::set('fresh_market.referral_fee_amount', '15', 'float', 'fresh_market');
        $this->assertStringContainsString('ค่าชวนเพื่อน 15 บาท', (string) $knowledge->answer('referral'));
    }

    public function test_every_topic_answer_is_male_and_never_mentions_the_removed_software_sales(): void
    {
        foreach ([[], ['member' => true, 'shop' => true, 'store' => true, 'rider' => true]] as $status) {
            foreach (MarketTopics::keys() as $topic) {
                $answer = (string) app(MarketKnowledge::class)->answer($topic, $status);
                $this->assertStringContainsString('ครับ', $answer, $topic);
                $this->assertFalse(MaleVoice::hasFemaleVoice($answer), $topic);
                $this->assertDoesNotMatchRegularExpression('/ซอฟต์แวร์|ไลเซนส์/u', $answer, $topic);
            }
        }
    }

    // ── เสียงผู้ชาย + ส่งแบบ reply ─────────────────────

    public function test_admin_texts_stored_in_female_voice_come_out_male(): void
    {
        Http::fake();
        $this->settings(['greeting_message_template' => 'สวัสดีค่ะ{name} ดิฉันพี่ตลาดค่ะ', 'menu_button_labels' => ['chat_ai' => 'ถามเลยค่ะ']]);
        $this->talk();

        $menu = $this->say('เมนู');
        $this->assertSame('สวัสดีครับ ผมพี่ตลาดครับ', $menu['text']);
        $this->assertSame('ถามเลยครับ', $menu['quick_replies'][3]['label']);
    }

    public function test_odd_messages_and_ai_answers_go_out_by_free_reply_only(): void
    {
        $this->fakeAi($this->aiText('ลองใส่น้ำปลาดีนะคะ ดิฉันชอบมากค่ะ'));
        $this->listing($this->shop('เฮือนตำ'), 'ส้มตำไทย');
        $this->talk();

        $sent = ['', '   ', '😀', '???', str_repeat('ก', 3000), "\u{200B}", '<script>alert(1)</script>', 'แกงจืดทำยังไง', 'หาส้มตำ', 'หาหูฟัง', 'ถอนเงินยังไง'];
        foreach ($sent as $message) {
            $reply = $this->say($message, ['reply_token' => 'token']);
            $this->assertNotSame('', trim($reply['text']), "เงียบกับข้อความ: {$message}");
            $this->assertFalse(MaleVoice::hasFemaleVoice($reply['text']), $reply['text']);
        }

        $this->assertCount(count($sent), Http::recorded(fn (Request $r) => str_contains($r->url(), '/message/reply')));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/message/push') || str_contains($r->url(), '/message/multicast'));
    }

    public function test_rejected_product_card_still_gives_the_customer_the_list(): void
    {
        $item = $this->listing($this->shop('เฮือนตำ'), 'ส้มตำไทย');
        Http::fake([
            'api.line.me/v2/bot/message/reply' => Http::sequence()->push(['message' => 'invalid'], 400)->push([], 200),
            '*' => Http::response(),
        ]);
        $this->talk();

        $this->say('หาส้มตำ', ['reply_token' => 'token']);

        $second = Http::recorded(fn (Request $r) => str_contains($r->url(), '/message/reply'))->values()[1][0]->data();
        $this->assertStringContainsString(route('taladsod.listing', $item->slug), $second['messages'][0]['text']);
    }

    public function test_migration_turns_free_answers_on_and_makes_the_stored_welcome_male(): void
    {
        $this->settings(['ai_enabled_in_idle' => false, 'welcome_message' => 'สวัสดีค่ะ! ใกล้บ้านค่ะ คะน้าสดนะคะ']);

        (require database_path('migrations/2026_12_24_110000_make_phi_talad_bot_answer_freely.php'))->up();

        $row = DB::table('fresh_market_settings')->first();
        $this->assertSame(1, (int) $row->ai_enabled_in_idle);
        $this->assertSame('สวัสดีครับ! ใกล้บ้านครับ คะน้าสดนะครับ', $row->welcome_message);
    }
}
