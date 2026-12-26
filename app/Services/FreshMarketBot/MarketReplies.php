<?php

namespace App\Services\FreshMarketBot;

use App\Models\FreshMarketListing;
use App\Services\FreshMarketLineService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * 💬 ประกอบคำตอบของพี่ตลาดที่ไม่ต้องใช้ AI: ผลค้นหาตลาดไทยพร้อม · ส่งต่อน้องอีฟ · คำตอบตามหัวข้อ
 *
 * รูปแบบที่คืนตรงกับ FreshMarketChannelManager::sendReply():
 *   text       ข้อความที่ส่ง
 *   plain_text ฉบับเต็มไม่พึ่งการ์ด (ใช้เมื่อ LINE ปฏิเสธการ์ด)
 *   log_text   ฉบับที่เก็บลงประวัติแชท (AI อ่านต่อ)
 */
class MarketReplies
{
    /** การ์ดสินค้าต่อคำตอบ (LINE จำกัดขนาด Flex 50KB) */
    public const CARDS = 5;

    public function __construct(
        private readonly MarketProductFinder $finder,
        private readonly MarketLinkGuide $links,
        private readonly MarketKnowledge $knowledge,
        private readonly FreshMarketLineService $line,
    ) {}

    /**
     * ผลค้นหาของในตลาดไทยพร้อม
     *
     * @param  array{query: ?string, budget: ?float, tokens: array<int, string>}  $intent
     * @param  array{lat: float, lng: float}|null  $near
     * @return array{reply: array<string, mixed>, listing_ids: array<int, int>}
     */
    public function products(array $intent, ?array $near = null): array
    {
        $query = $intent['query'] ?? null;
        $budget = $intent['budget'] ?? null;
        $found = $this->finder->find($query, $budget, $intent['tokens'] ?? [], $near);

        if ($found['match'] === MarketProductFinder::NONE) {
            return ['reply' => $this->notFound($query, $near, (bool) ($intent['known'] ?? false)), 'listing_ids' => []];
        }

        $name = $query !== null ? '"'.$query.'"' : 'ของในตลาดไทยพร้อม';
        $notes = [];
        if ($found['match'] === MarketProductFinder::CLOSE) {
            $notes[] = "ยังไม่มี {$name} ตรง ๆ ครับ แต่มีที่ใกล้เคียง";
        }
        if ($found['over_budget']) {
            $notes[] = 'ในงบ '.FreshMarketLineService::baht($budget).' ยังไม่มีครับ ถูกสุดตอนนี้ '.FreshMarketLineService::baht($found['cheapest']);
        }

        // เปิดอยู่ = มีปุ่มสั่งซื้อ · ปิดหมด = บอกตรง ๆ ให้เปิดดูได้ แต่ยังสั่งไม่ได้
        $isOpen = $found['open']->isNotEmpty();
        $rows = $isOpen ? $found['open'] : $found['closed'];
        $shown = $rows->take(self::CARDS);

        $head = match (true) {
            ! $isOpen => "🔎 {$name} มีร้านขายครับ แต่ตอนนี้ร้านปิดอยู่ ยังสั่งไม่ได้",
            $query === null => "🔎 ร้านที่เปิดขายอยู่ตอนนี้ มี {$rows->count()} รายการครับ",
            $notes !== [] => "🔎 เจอ {$rows->count()} รายการครับ",
            default => "🔎 เจอ {$name} {$rows->count()} รายการครับ",
        };
        $tail = $isOpen
            ? 'กด "สั่งซื้อ" บนการ์ดได้เลยครับ'
            : 'กด "ดูเพิ่ม" เพื่อเปิดหน้าสินค้า แล้วกดติดตามร้านไว้ รับแจ้งเตือนตอนร้านเปิดได้ครับ';

        $more = $rows->count() > self::CARDS ? "\n\nดูทั้งหมด:\n".$this->marketSearchUrl($query) : '';
        $intro = implode("\n", array_filter([...$notes, $head]));
        $list = $this->plainList($shown, $isOpen);

        return [
            'reply' => [
                'text' => $intro."\n\n".$tail.$more,
                'plain_text' => $intro."\n\n".$list.$more,
                'log_text' => $intro."\n".$this->plainList($shown, $isOpen, false),
                'flex' => $this->line->buildListingsCarousel($shown->map(fn (FreshMarketListing $l): array => $this->card($l, $isOpen))->all()),
                'flex_alt_text' => Str::limit("ตลาดไทยพร้อม: {$name} {$rows->count()} รายการ", 380),
                'quick_replies' => $this->searchButtons($near),
            ],
            'listing_ids' => $isOpen ? $shown->pluck('id')->map(fn ($id): int => (int) $id)->all() : [],
        ];
    }

    /**
     * สินค้าในเว็บ → ส่งต่อน้องอีฟ (ไม่ค้น ไม่แสดงสินค้าเอง)
     */
    public function handToEve(?string $query): array
    {
        $about = $query !== null ? '"'.$query.'" ' : '';
        $web = route('storefront.index', $query !== null ? ['q' => $query] : []);
        $lines = [
            $query !== null
                ? "🛍️ {$about}เป็นสินค้าในเว็บ ผมดูแลเฉพาะของในตลาดไทยพร้อมครับ เรื่องนี้ให้น้องอีฟช่วยหาจะตรงกว่า"
                : '🛍️ สินค้าในเว็บน้องอีฟเป็นคนดูแลครับ ส่วนผมดูแลของในตลาดไทยพร้อม',
            "🌐 หาในเว็บ แล้วกดปุ่มน้องอีฟมุมขวาล่างให้ช่วยเลือก\n{$web}",
        ];
        if (Route::has('app.download')) {
            $lines[] = "📲 หรือค้นและคุยกับน้องอีฟในแอปไทยพร้อม\n".route('app.download');
        }

        return [
            'text' => implode("\n\n", $lines),
            'log_text' => ($query !== null ? $about.'เป็นสินค้าในเว็บ' : 'สินค้าในเว็บน้องอีฟดูแล').' แนะนำให้ถามน้องอีฟในหน้าเว็บหรือในแอปครับ',
            'quick_replies' => [
                ['label' => '🥬 หาของในตลาดไทยพร้อม', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
                self::backToMenu(),
            ],
        ];
    }

    /**
     * คำตอบจากข้อมูลจริงของระบบตามหัวข้อ (null = ไม่มีหัวข้อที่ตอบได้)
     *
     * @param  array<int, string>  $topics
     * @param  array<string, bool>  $status
     */
    public function topic(array $topics, array $status): ?array
    {
        foreach ($topics as $topic) {
            $answer = $this->knowledge->answer($topic, $status);
            if ($answer === null) {
                continue;
            }

            $links = $this->links->render(MarketTopics::links([$topic]), $status);

            return [
                'text' => $answer.($links !== '' ? "\n\n".$links : ''),
                'log_text' => $answer,
                'quick_replies' => $this->topicButtons($topic, $status),
            ];
        }

        return null;
    }

    /**
     * ไม่พบของที่หา → บอกตรง ๆ + ทางไปต่อ (ห้ามเอาของอื่นมาแทนเงียบ ๆ)
     *
     * @param  bool  $isFresh  รู้แน่ว่าเป็นของสด/อาหาร → ไม่ต้องชวนไปหาน้องอีฟ
     */
    private function notFound(?string $query, ?array $near, bool $isFresh = false): array
    {
        if ($query === null) {
            $text = 'ตอนนี้ยังไม่มีสินค้าเปิดขายในตลาดไทยพร้อมครับ 😅 ลองเข้ามาดูใหม่ภายหลัง หรือดูร้านทั้งหมดได้ที่นี่';

            return [
                'text' => $text."\n".route('taladsod.home'),
                'log_text' => $text,
                'quick_replies' => $this->searchButtons($near),
            ];
        }

        $text = "🔎 ตอนนี้ในตลาดไทยพร้อมยังไม่มี \"{$query}\" ครับ";

        return [
            'text' => $text."\n\nลองแบบนี้ได้ครับ\n• พิมพ์ชื่อสั้นลงหรือชื่ออื่น เช่น \"ผลไม้\" \"ส้มตำ\"\n• ดูร้านและของทั้งหมดในตลาดไทยพร้อม\n".route('taladsod.home')
                .($isFresh ? '' : "\n• ถ้าเป็นสินค้าทั่วไปในเว็บ ให้น้องอีฟช่วยหาได้ที่นี่\n".route('storefront.index', ['q' => $query])),
            'log_text' => $text,
            'quick_replies' => $this->searchButtons($near),
        ];
    }

    private function card(FreshMarketListing $listing, bool $canOrder): array
    {
        return [
            'id' => $listing->id,
            'slug' => $listing->slug,
            'title' => $listing->title,
            'price' => $listing->price,
            'unit' => $listing->unit,
            'image' => $listing->primary_image,
            'distance' => $listing->bot_distance !== null ? number_format((float) $listing->bot_distance, 1) : null,
            'shop_name' => $listing->seller?->shop_name ?? 'ร้านค้า',
            'can_order' => $canOrder,
        ];
    }

    private function plainList(Collection $rows, bool $isOpen, bool $withLinks = true): string
    {
        return $rows->values()->map(function (FreshMarketListing $l, int $i) use ($isOpen, $withLinks): string {
            $line = ($i + 1).'. '.$l->title.' '.FreshMarketLineService::baht($l->price).'/'.($l->unit ?: 'ชิ้น')
                .' ร้าน'.($l->seller?->shop_name ?? 'ค้า')
                .($l->bot_distance !== null ? ' ห่าง '.number_format((float) $l->bot_distance, 1).' กม.' : '')
                .($isOpen ? '' : ' (ร้านปิดอยู่)');

            return $withLinks ? $line."\n".route('taladsod.listing', $l->slug) : $line;
        })->implode("\n");
    }

    private function searchButtons(?array $near): array
    {
        return array_values(array_filter([
            // ปุ่มส่งตำแหน่งของ LINE — ยังไม่รู้ตำแหน่งเท่านั้น
            $near === null ? ['label' => '📍 หาใกล้ฉัน', 'location' => true] : null,
            ['label' => '🥬 เปิดขายตอนนี้', 'text' => 'มีอะไรขายบ้าง'],
            self::backToMenu(),
        ]));
    }

    private function topicButtons(string $topic, array $status): array
    {
        $extra = match ($topic) {
            'sell', 'grow', 'fees', 'income' => ['label' => '🏷️ ลงขาย', 'postback' => 'action=menu&choice=sell', 'display_text' => 'ลงขาย'],
            'rider' => ['label' => '🏍️ ไรเดอร์', 'postback' => 'action=menu&choice=rider', 'display_text' => 'สมัครไรเดอร์'],
            'order_status', 'refund' => ['label' => '📦 เช็คสถานะ', 'postback' => 'action=track_order', 'display_text' => 'สถานะ'],
            default => ['label' => '🛒 ซื้อของ', 'postback' => 'action=menu&choice=buy', 'display_text' => 'อยากซื้อ'],
        };

        return [$extra, self::backToMenu()];
    }

    private function marketSearchUrl(?string $query): string
    {
        return route('taladsod.search', $query !== null ? ['q' => $query] : []);
    }

    private static function backToMenu(): array
    {
        return ['label' => '🔙 กลับเมนู', 'postback' => 'action=menu&choice=back_to_menu', 'display_text' => 'กลับเมนู'];
    }
}
