<?php

namespace App\Services\Gifts;

use App\Models\GiftItem;
use App\Models\GiftSend;
use App\Models\Rank;
use App\Models\StoreTrophy;
use App\Models\StoreTrophyAchievement;
use App\Models\User;
use App\Models\VendorStore;

/**
 * 🗄️ ข้อมูลหน้า "ตู้ของขวัญ / ของแต่ง" (เว็บ) — รวมของเกียรติยศทุกอย่างของเจ้าของตู้ไว้ที่เดียว
 *
 * อ่านอย่างเดียว: การสวม/ถอดอยู่ที่ CosmeticService · การให้โทรฟีอยู่ที่ PremiumStoreService
 */
class GiftCabinet
{
    public function __construct(
        private readonly CosmeticService $cosmetics,
        private readonly GiftService $gifts,
        private readonly GiftSettings $settings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $inventory = $this->cosmetics->inventory($user);

        return [
            'inventory' => $inventory,
            'collectibles' => $this->collectibles($inventory['items']),
            'ranks' => $this->ranks($user),
            'trophies' => $this->trophies($user),
            'received' => $this->received($user),
        ];
    }

    /**
     * ของแต่งที่เปิดให้มอบกันอยู่ตอนนี้ และเจ้าของตู้ยังไม่มีชิ้นที่ใช้ได้
     *
     * @param  array<int, array<string, mixed>>  $owned
     * @return array<int, array<string, mixed>>
     */
    private function collectibles(array $owned): array
    {
        if (! $this->settings->enabled()) {
            return [];
        }

        $have = collect($owned)->where('usable', true)->pluck('code')->all();

        return GiftItem::active()->cosmetics()->whereNotIn('code', $have)->get()
            // ราคาไม่ส่งไปหน้านี้ — ซื้อให้ตัวเองไม่ได้ หน้านี้ไม่ใช่หน้าขาย
            ->map(fn (GiftItem $item) => collect($this->gifts->presentCosmeticItem($item))->except('price_thb')->all())
            ->values()
            ->all();
    }

    /**
     * เหรียญยศทุกระดับ + ระดับปัจจุบัน (ยังไม่มียศ = level 0)
     *
     * @return array{items: \Illuminate\Support\Collection<int, Rank>, level: int, current: Rank|null}
     */
    private function ranks(User $user): array
    {
        $current = $user->currentRank;

        return [
            'items' => Rank::active()->byLevel()->get(),
            'level' => (int) ($current?->level ?? 0),
            'current' => $current,
        ];
    }

    /**
     * โทรฟีของร้าน (null = ยังไม่มีร้าน) — ที่ได้แล้วขึ้นก่อน
     *
     * @return array{items: \Illuminate\Support\Collection<int, StoreTrophy>, earned: \Illuminate\Support\Collection<int, StoreTrophyAchievement>}|null
     */
    private function trophies(User $user): ?array
    {
        $store = VendorStore::currentFor((int) $user->id);
        if (! $store) {
            return null;
        }

        $earned = StoreTrophyAchievement::where('store_id', $store->id)->get()->keyBy('trophy_id');

        return [
            'items' => StoreTrophy::active()->orderBy('display_order')->orderBy('id')->get()
                ->sortBy(fn (StoreTrophy $t) => $earned->has($t->id) ? 0 : 1)
                ->values(),
            'earned' => $earned,
        ];
    }

    /**
     * ของขวัญ/ทิปที่ได้รับล่าสุด
     *
     * @return array{totals: array{count: int, amount: float}, items: array<int, array<string, mixed>>}
     */
    private function received(User $user): array
    {
        $id = (int) $user->id;

        return [
            'totals' => $this->gifts->receivedTotals($id),
            'items' => GiftSend::receivedBy($id)->with(['sender:id,name', 'recipient:id,name'])
                ->latest('id')->limit(6)->get()
                ->map(fn (GiftSend $send) => $this->gifts->present($send, $id))
                ->all(),
        ];
    }
}
