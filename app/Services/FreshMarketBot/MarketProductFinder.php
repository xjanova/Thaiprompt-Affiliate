<?php

namespace App\Services\FreshMarketBot;

use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use Illuminate\Support\Collection;

/**
 * 🔎 ค้นสินค้าให้พี่ตลาด — เฉพาะตาราง fresh_market_listings เท่านั้น (ไม่แตะสินค้าในเว็บของน้องอีฟ)
 *
 * แสดงเฉพาะของที่ร้านลงขายจริง มีของ และร้านผ่านการตรวจ · แยกร้านที่เปิดอยู่ (สั่งได้) กับร้านที่ปิด (ดูได้อย่างเดียว)
 */
class MarketProductFinder
{
    /** ชื่อ/หมวด/ร้านตรงกับที่ขอ */
    public const EXACT = 'exact';

    /** ใกล้เคียง (ตรงบางคำ หรือพูดถึงในรายละเอียด) */
    public const CLOSE = 'close';

    public const NONE = 'none';

    private const FETCH_LIMIT = 300;

    /**
     * @param  array<int, string>  $tokens  คำสินค้าที่ตัวแยกเจตนาจับได้ (ว่าง = ใช้คำค้นทั้งก้อน)
     * @param  array{lat: float, lng: float}|null  $near  ตำแหน่งลูกค้า (มี = คิดระยะทางและเรียงใกล้ก่อน)
     * @return array{match: string, open: Collection, closed: Collection, over_budget: bool, cheapest: ?float}
     */
    public function find(?string $query, ?float $budget = null, array $tokens = [], ?array $near = null): array
    {
        $rows = $this->load($query, $tokens);

        if ($query !== null) {
            $rows = $rows->map(function (FreshMarketListing $listing) use ($query, $tokens): FreshMarketListing {
                [$score, $exact] = $this->score($listing, $query, $tokens);
                $listing->setAttribute('bot_score', $score);
                $listing->setAttribute('bot_exact', $exact);

                return $listing;
            })->filter(fn (FreshMarketListing $l): bool => $l->bot_score > 0);

            // มีตัวที่ตรงจริง → ตัดพวกใกล้เคียงทิ้ง
            $exactRows = $rows->filter(fn (FreshMarketListing $l): bool => (bool) $l->bot_exact);
            $match = $exactRows->isNotEmpty() ? self::EXACT : ($rows->isNotEmpty() ? self::CLOSE : self::NONE);
            $rows = $exactRows->isNotEmpty() ? $exactRows : $rows;
        } else {
            $match = $rows->isNotEmpty() ? self::EXACT : self::NONE;
        }

        $cheapest = null;
        $overBudget = false;
        if ($budget !== null && $rows->isNotEmpty()) {
            $within = $rows->filter(fn (FreshMarketListing $l): bool => (float) $l->price <= $budget);
            if ($within->isEmpty()) {
                $overBudget = true;
                $cheapest = (float) $rows->min('price');
            } else {
                $rows = $within;
            }
        }

        $rows = $rows->each(fn (FreshMarketListing $l) => $l->setAttribute('bot_distance', $this->distance($l, $near)));

        [$open, $closed] = $rows->partition(fn (FreshMarketListing $l): bool => (bool) $l->seller?->acceptsOrders());

        return [
            'match' => $match,
            'open' => $this->sort($open, $query !== null),
            'closed' => $this->sort($closed, $query !== null),
            'over_budget' => $overBudget,
            'cheapest' => $cheapest,
        ];
    }

    /**
     * ข้อความสั้น ๆ ตรงกับชื่อสินค้าหรือชื่อร้านในตลาดไทยพร้อมจริงไหม ("เฮือนตำยำแซ่บ")
     */
    public function knows(string $text): bool
    {
        $text = trim($text);
        if (mb_strlen($text) < 3) {
            return false;
        }

        $like = $this->like($text);

        return FreshMarketListing::visibleToBuyers()->inStock()
            ->where(fn ($q) => $q->where('title', 'like', $like)
                ->orWhereHas('seller', fn ($s) => $s->where('shop_name', 'like', $like)))
            ->exists();
    }

    /**
     * @param  array<int, string>  $tokens
     */
    private function load(?string $query, array $tokens): Collection
    {
        $rows = FreshMarketListing::visibleToBuyers()
            ->inStock()
            ->with(['seller:'.FreshMarketSeller::SUMMARY_COLUMNS, 'category:id,name']);

        if ($query !== null) {
            $terms = array_unique(array_merge([$query], $this->tokensOf($query, $tokens), $this->synonymsOf($query, $tokens)));
            $rows->where(function ($q) use ($terms): void {
                foreach (array_slice($terms, 0, 15) as $term) {
                    $like = $this->like($term);
                    $q->orWhere('title', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like))
                        ->orWhereHas('seller', fn ($s) => $s->where('shop_name', 'like', $like));
                }
            });
        }

        return $rows->orderByDesc('order_count')->orderByDesc('id')->limit(self::FETCH_LIMIT)->get();
    }

    /**
     * คะแนนความตรง + ตรงจริงไหม (ทุกคำอยู่ในชื่อ/หมวด หรือชื่อร้านตรง)
     *
     * @param  array<int, string>  $tokens
     * @return array{0: int, 1: bool}
     */
    private function score(FreshMarketListing $listing, string $query, array $tokens): array
    {
        $squash = static fn (?string $s): string => mb_strtolower((string) preg_replace('/\s+/u', '', (string) $s));
        $title = $squash($listing->title);
        $category = $squash($listing->category?->name);
        $shop = $squash($listing->seller?->shop_name);
        $detail = $squash($listing->description);

        if ($this->has($title, $squash($query))) {
            return [100, true];
        }
        if (mb_strlen($squash($query)) >= 3 && $this->has($shop, $squash($query))) {
            return [80, true];
        }

        $score = 0;
        $hit = 0;
        $words = $this->tokensOf($query, $tokens);
        foreach ($words as $word) {
            $same = array_merge([$word], $this->synonymsOf($word, [$word]));
            $inTitle = false;
            $inCategory = false;
            foreach ($same as $form) {
                $inTitle = $inTitle || $this->has($title, $squash($form));
                $inCategory = $inCategory || $this->has($category, $squash($form));
            }

            if ($inTitle || $inCategory) {
                $score += $inTitle ? 40 : 25;
                $hit++;
            } elseif ($this->has($detail, $squash($word))) {
                $score += 8;
            }
        }

        return [$score, $words !== [] && $hit === count($words)];
    }

    /** มีคำนี้ในข้อความ โดยไม่ใช่แค่ส่วนหนึ่งของคำอื่นที่เป็นคนละของ ("ส้ม" ใน "ส้มตำ") */
    private function has(string $text, string $word): bool
    {
        if ($text === '' || $word === '') {
            return false;
        }

        foreach ((array) config('fresh_market_bot.match_traps.'.$word, []) as $trap) {
            $text = str_replace(mb_strtolower((string) $trap), ' ', $text);
        }

        return preg_match('/'.preg_quote($word, '/').'(?![\x{0E31}\x{0E34}-\x{0E3A}\x{0E47}-\x{0E4E}])/u', $text) === 1;
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function tokensOf(string $query, array $tokens): array
    {
        $words = $tokens !== [] ? $tokens : (preg_split('/\s+/u', $query) ?: []);

        return array_values(array_unique(array_filter(
            array_map(static fn ($w): string => mb_strtolower(trim((string) $w)), $words),
            static fn (string $w): bool => mb_strlen($w) >= 2
        )));
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function synonymsOf(string $query, array $tokens): array
    {
        $words = array_merge([mb_strtolower($query)], $this->tokensOf($query, $tokens));
        $out = [];
        foreach ((array) config('fresh_market_bot.fresh_synonyms', []) as $group) {
            $group = array_map('mb_strtolower', (array) $group);
            // คำแรกของกลุ่ม = คำที่คนค้น · คำอื่นขยายกลับเฉพาะคำแรก (หา "ลาบ" ต้องไม่ได้ "ส้มตำ")
            if (in_array($group[0] ?? '', $words, true)) {
                $out = array_merge($out, array_slice($group, 1));
            } elseif (array_intersect(array_slice($group, 1), $words) !== [] && count($group) === 2) {
                $out[] = $group[0];
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * ระยะทางเส้นตรงถึงร้าน (กม.) — null เมื่อไม่รู้ตำแหน่งลูกค้าหรือร้าน (ห้ามแสดง 0 กม. หลอก)
     */
    private function distance(FreshMarketListing $listing, ?array $near): ?float
    {
        $shop = $listing->displayCoordinates();
        if ($near === null || $shop['latitude'] === null || $shop['longitude'] === null) {
            return null;
        }

        $dLat = deg2rad($shop['latitude'] - $near['lat']);
        $dLng = deg2rad($shop['longitude'] - $near['lng']);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($near['lat'])) * cos(deg2rad($shop['latitude'])) * sin($dLng / 2) ** 2;

        return round(6371 * 2 * asin(min(1.0, sqrt($a))), 1);
    }

    private function sort(Collection $rows, bool $byScore): Collection
    {
        return $rows->sortBy([
            ...($byScore ? [fn ($a, $b) => $b->bot_score <=> $a->bot_score] : []),
            fn ($a, $b) => ($a->bot_distance ?? PHP_INT_MAX) <=> ($b->bot_distance ?? PHP_INT_MAX),
            fn ($a, $b) => (int) $b->order_count <=> (int) $a->order_count,
            fn ($a, $b) => (float) $a->price <=> (float) $b->price,
        ])->values();
    }

    private function like(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }
}
