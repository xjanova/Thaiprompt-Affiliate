<?php

namespace App\Services\Gifts;

use App\Exceptions\GiftException;
use App\Models\GiftItem;
use App\Models\GiftSend;
use App\Models\User;
use App\Models\UserCosmetic;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🏅 ของแต่งเกียรติยศ: มอบ (จาก GiftService) · ตู้ของแต่ง · สวม/ถอด · แสดงผลข้างชื่อ · หมดอายุ · เพิกถอน
 *
 * รูปแบบที่หน้าเว็บ/แอปใช้ (ต่อผู้ใช้ 1 คน — null = ไม่ได้สวมอะไร):
 *   cosmetics: { name_color: Item|null, badges: Item[], frame: Item|null }
 *   Item = { id, code, kind, name_th, emoji, colors: string[], effect, given_by, expires_at }
 *
 * แคชต่อผู้ใช้ (หมดอายุก่อนของชิ้นแรกที่จะหมดอายุ) + กรองของหมดอายุทุกครั้งที่อ่าน → ของหมดอายุไม่โผล่แม้แคชยังไม่หมด
 * สวม/ถอด/ได้ของใหม่/เพิกถอน/หมดอายุ → ล้างแคชของคนนั้นทันที
 */
class CosmeticService
{
    private const CACHE_PREFIX = 'gift-cosmetics:v1:';

    private const CACHE_MAX_SECONDS = 600;

    /**
     * ของที่สวมอยู่ในคำขอนี้ (กันอ่านแคชซ้ำในรายการยาว) — [userId => [หมดอายุ (unix), payload]]
     *
     * @var array<int, array{0: int, 1: array<string, mixed>|null}>
     */
    private static array $memo = [];

    public function __construct(private readonly GiftSettings $settings) {}

    // =====================================================================
    // แสดงผล
    // =====================================================================

    /**
     * ของที่ผู้ใช้สวมอยู่ (null = ไม่ได้สวมอะไร / ระบบปิด)
     *
     * @return array{name_color: array<string, mixed>|null, badges: array<int, array<string, mixed>>, frame: array<string, mixed>|null}|null
     */
    public function forUser(?int $userId): ?array
    {
        if (! $userId) {
            return null;
        }

        return $this->forUsers([$userId])[$userId] ?? null;
    }

    /**
     * ของที่สวมอยู่ของหลายคนพร้อมกัน (รายการคอมเมนต์/ไรเดอร์) — อ่านแคชครั้งเดียว ที่ขาดดึงฐานข้อมูล query เดียว
     *
     * @param  iterable<int|string|null>  $userIds
     * @return array<int, array<string, mixed>|null>
     */
    public function forUsers(iterable $userIds): array
    {
        $ids = [];
        foreach ($userIds as $id) {
            if ((int) $id > 0) {
                $ids[(int) $id] = true;
            }
        }
        $ids = array_keys($ids);
        if ($ids === []) {
            return [];
        }

        $now = time();
        $out = [];
        $missing = [];
        foreach ($ids as $id) {
            if (isset(self::$memo[$id]) && self::$memo[$id][0] > $now) {
                $out[$id] = $this->dropExpired(self::$memo[$id][1]);
            } else {
                $missing[] = $id;
            }
        }

        if ($missing !== []) {
            try {
                $cached = Cache::many(array_map(fn ($id) => self::CACHE_PREFIX.$id, $missing));
            } catch (\Throwable) {
                $cached = [];
            }

            $toLoad = [];
            foreach ($missing as $id) {
                $hit = $cached[self::CACHE_PREFIX.$id] ?? null;
                if (is_array($hit) && array_key_exists('payload', $hit)) {
                    $out[$id] = $this->dropExpired($hit['payload']);
                    self::$memo[$id] = [$now + 30, $hit['payload']];
                } else {
                    $toLoad[] = $id;
                }
            }

            if ($toLoad !== []) {
                foreach ($this->loadEquipped($toLoad) as $id => $payload) {
                    $out[$id] = $payload;
                }
            }
        }

        return $out;
    }

    /**
     * ล้างแคชของผู้ใช้ (หลังสวม/ถอด/ได้ของ/เพิกถอน)
     */
    public function forget(int $userId): void
    {
        unset(self::$memo[$userId]);
        try {
            Cache::forget(self::CACHE_PREFIX.$userId);
        } catch (\Throwable $e) {
            Log::warning('Cosmetic cache forget failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ล้าง memo ในหน่วยความจำ (ใช้ในเทสต์/worker ที่อยู่ยาว)
     */
    public static function flushMemo(): void
    {
        self::$memo = [];
    }

    // =====================================================================
    // มอบของ (เรียกจาก GiftService ภายใน DB transaction เดียวกับการตัดเงิน)
    // =====================================================================

    /**
     * ใส่ของแต่งเข้าตู้ผู้รับ + สวมให้ทันทีถ้าช่องนั้นยังว่าง
     */
    public function grant(GiftSend $send, GiftItem $item, User $recipient, User $giver): UserCosmetic
    {
        if ((int) $recipient->id === (int) $giver->id) {
            // ชั้นที่สอง — GiftService ปฏิเสธก่อนถึงตรงนี้แล้ว
            throw GiftException::make(GiftException::SELF_PURCHASE, 'ของแต่งเกียรติยศซื้อให้ตัวเองไม่ได้ ต้องมอบให้คนอื่นเท่านั้น', 422);
        }

        // ส่งซ้ำ (คีย์เดิม) → ของชิ้นเดิม
        if ($existing = UserCosmetic::where('gift_send_id', $send->id)->first()) {
            return $existing;
        }

        $style = CosmeticStyles::sanitize((string) $item->kind, (array) ($item->style ?? []));
        $cosmetic = UserCosmetic::create([
            'user_id' => $recipient->id,
            'gift_item_id' => $item->id,
            'gift_send_id' => $send->id,
            'giver_user_id' => $giver->id,
            'kind' => (string) $item->kind,
            'snapshot' => [
                'code' => (string) $item->code,
                'name_th' => (string) $item->name_th,
                'emoji' => (string) $item->emoji,
                'colors' => $style['colors'],
                'effect' => $style['effect'],
            ],
            'expires_at' => $item->duration_days ? now()->addDays((int) $item->duration_days) : null,
            'is_equipped' => false,
        ]);

        // ช่องยังว่าง → สวมให้เลย (ผู้รับเห็นเกียรติทันทีโดยไม่ต้องกดเอง)
        $equipped = UserCosmetic::where('user_id', $recipient->id)->where('kind', $cosmetic->kind)
            ->where('is_equipped', true)->usable()->lockForUpdate()->count();
        $slots = $cosmetic->kind === GiftItem::KIND_BADGE ? $this->settings->maxBadges() : 1;
        if ($equipped < $slots) {
            $cosmetic->forceFill(['is_equipped' => true, 'equipped_at' => now()])->save();
        }

        return $cosmetic;
    }

    // =====================================================================
    // ตู้ของแต่ง (เจ้าของ)
    // =====================================================================

    /**
     * ของทั้งหมดในตู้ (ใช้ได้ก่อน แล้วหมดอายุ/ถูกเพิกถอน) + จำนวนช่อง
     *
     * @return array{items: array<int, array<string, mixed>>, equipped: array<string, mixed>|null, limits: array{max_badges: int}}
     */
    public function inventory(User $user): array
    {
        $rows = UserCosmetic::with('giver:id,name')
            ->where('user_id', $user->id)
            ->orderByDesc('is_equipped')
            ->latest('id')
            ->limit(300)
            ->get();

        $items = $rows->map(fn (UserCosmetic $c) => $this->presentOwned($c))
            ->sortBy(fn (array $row) => [$row['usable'] ? 0 : 1, $row['equipped'] ? 0 : 1])
            ->values()
            ->all();

        return [
            'items' => $items,
            'equipped' => $this->forUser((int) $user->id),
            'limits' => ['max_badges' => $this->settings->maxBadges()],
        ];
    }

    /**
     * สวมของ 1 ชิ้น — สีชื่อ/กรอบ: แทนชิ้นเดิม · ป้าย: สวมได้ไม่เกิน max_badges (เต็มแล้วต้องถอดก่อน)
     *
     * @throws GiftException
     */
    public function equip(User $user, int $cosmeticId): UserCosmetic
    {
        $cosmetic = DB::transaction(function () use ($user, $cosmeticId) {
            $cosmetic = UserCosmetic::whereKey($cosmeticId)->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $cosmetic) {
                throw GiftException::make(GiftException::NOT_FOUND, 'ไม่พบของแต่งชิ้นนี้ในตู้ของคุณ', 404);
            }
            if ($cosmetic->isRevoked()) {
                throw GiftException::make(GiftException::NOT_ELIGIBLE, 'ของแต่งชิ้นนี้ถูกเพิกถอนแล้ว', 422);
            }
            if ($cosmetic->isExpired()) {
                throw GiftException::make(GiftException::COSMETIC_EXPIRED, 'ของแต่งชิ้นนี้หมดอายุแล้ว', 422);
            }
            if ($cosmetic->is_equipped) {
                return $cosmetic;
            }

            // ล็อกของชนิดเดียวกันทั้งหมดของคนนี้ (กดสวมสองชิ้นพร้อมกันไม่เกินช่อง)
            $same = UserCosmetic::where('user_id', $user->id)->where('kind', $cosmetic->kind)
                ->where('is_equipped', true)->lockForUpdate()->get();

            if ($cosmetic->kind === GiftItem::KIND_BADGE) {
                $active = $same->filter(fn (UserCosmetic $c) => $c->isUsable());
                // ของหมดอายุ/ถูกเพิกถอนที่ยังค้างสถานะสวม → ถอดทิ้ง ไม่กินช่อง
                $same->reject(fn (UserCosmetic $c) => $c->isUsable())
                    ->each(fn (UserCosmetic $c) => $c->forceFill(['is_equipped' => false])->save());
                if ($active->count() >= $this->settings->maxBadges()) {
                    throw GiftException::make(GiftException::LIMIT_EXCEEDED, 'สวมป้ายได้พร้อมกันสูงสุด '.$this->settings->maxBadges().' อัน กรุณาถอดป้ายเดิมก่อน', 422);
                }
            } else {
                $same->each(fn (UserCosmetic $c) => $c->forceFill(['is_equipped' => false])->save());
            }

            $cosmetic->forceFill(['is_equipped' => true, 'equipped_at' => now()])->save();

            return $cosmetic;
        });

        $this->forget((int) $user->id);

        return $cosmetic;
    }

    /**
     * ถอดของ (ถอดได้ทุกเมื่อ แม้หมดอายุแล้ว)
     *
     * @throws GiftException
     */
    public function unequip(User $user, int $cosmeticId): UserCosmetic
    {
        $cosmetic = UserCosmetic::whereKey($cosmeticId)->where('user_id', $user->id)->first();
        if (! $cosmetic) {
            throw GiftException::make(GiftException::NOT_FOUND, 'ไม่พบของแต่งชิ้นนี้ในตู้ของคุณ', 404);
        }

        if ($cosmetic->is_equipped) {
            $cosmetic->forceFill(['is_equipped' => false])->save();
            $this->forget((int) $user->id);
        }

        return $cosmetic;
    }

    // =====================================================================
    // แอดมิน / ตั้งเวลา
    // =====================================================================

    /**
     * เพิกถอนของ (แอดมิน) — ถอดออก + ไม่แสดงอีก (เงินที่จ่ายไปแล้วไม่คืนอัตโนมัติ)
     */
    public function revoke(UserCosmetic $cosmetic, User $admin, ?string $reason = null): void
    {
        $cosmetic->forceFill([
            'is_equipped' => false,
            'revoked_at' => now(),
            'revoked_by' => $admin->id,
            'revoke_reason' => $reason !== null ? mb_substr(trim(strip_tags($reason)), 0, 255) : null,
        ])->save();

        $this->forget((int) $cosmetic->user_id);

        Log::info('Cosmetic revoked', ['cosmetic_id' => $cosmetic->id, 'user_id' => $cosmetic->user_id, 'admin_id' => $admin->id]);
    }

    /**
     * ถอดของที่หมดอายุแล้วแต่ยังค้างสถานะสวม (ตั้งเวลาไว้ใน routes/console.php)
     *
     * การแสดงผลกรองของหมดอายุเองอยู่แล้ว — ตรงนี้แค่เก็บกวาดสถานะ + ล้างแคช
     *
     * @return int จำนวนชิ้นที่ถอด
     */
    public function expireDue(int $limit = 500): int
    {
        $rows = UserCosmetic::where('is_equipped', true)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get(['id', 'user_id']);

        if ($rows->isEmpty()) {
            return 0;
        }

        UserCosmetic::whereIn('id', $rows->pluck('id'))->update(['is_equipped' => false]);
        foreach ($rows->pluck('user_id')->unique() as $userId) {
            $this->forget((int) $userId);
        }

        return $rows->count();
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * โหลดของที่สวมอยู่จากฐานข้อมูล แล้วเก็บแคชต่อคน
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array<string, mixed>|null>
     */
    private function loadEquipped(array $userIds): array
    {
        $out = array_fill_keys($userIds, null);

        try {
            $rows = UserCosmetic::with('giver:id,name')
                ->whereIn('user_id', $userIds)
                ->where('is_equipped', true)
                ->usable()
                ->orderBy('equipped_at')
                ->orderBy('id')
                ->get()
                ->groupBy(fn (UserCosmetic $c) => (int) $c->user_id);
        } catch (\Throwable $e) {
            // ตารางยังไม่ migrate / ฐานข้อมูลสะดุด → ไม่แสดงของแต่ง (หน้าหลักต้องเปิดได้)
            Log::warning('Cosmetic load failed', ['error' => $e->getMessage()]);

            return $out;
        }

        $maxBadges = $this->settings->maxBadges();
        $now = time();

        foreach ($userIds as $userId) {
            $group = $rows->get($userId);
            $payload = null;
            $soonest = null;

            if ($group && $group->isNotEmpty()) {
                $payload = ['name_color' => null, 'badges' => [], 'frame' => null];
                foreach ($group as $c) {
                    $item = $this->presentPublic($c);
                    if ($c->kind === GiftItem::KIND_BADGE) {
                        if (count($payload['badges']) < $maxBadges) {
                            $payload['badges'][] = $item;
                        }
                    } elseif (in_array($c->kind, [GiftItem::KIND_NAME_COLOR, GiftItem::KIND_FRAME], true)) {
                        $payload[$c->kind] = $item; // สวมทีหลังชนะ (เรียง equipped_at)
                    }
                    if ($c->expires_at !== null) {
                        $soonest = min($soonest ?? PHP_INT_MAX, $c->expires_at->getTimestamp());
                    }
                }
            }

            $ttl = self::CACHE_MAX_SECONDS;
            if ($soonest !== null) {
                $ttl = max(5, min($ttl, $soonest - $now));
            }

            try {
                Cache::put(self::CACHE_PREFIX.$userId, ['payload' => $payload], $ttl);
            } catch (\Throwable) {
                // แคชล่มไม่เป็นไร — อ่านฐานข้อมูลรอบหน้า
            }
            self::$memo[$userId] = [$now + min(30, $ttl), $payload];
            $out[$userId] = $payload;
        }

        return $out;
    }

    /**
     * ตัดของที่หมดอายุระหว่างอยู่ในแคชออก (ไม่เหลืออะไร = null)
     *
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private function dropExpired(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $now = now()->getTimestamp();
        $alive = function (?array $item) use ($now): bool {
            if (! $item) {
                return false;
            }
            $at = $item['expires_at'] ?? null;

            return $at === null || strtotime((string) $at) > $now;
        };

        $out = [
            'name_color' => $alive($payload['name_color'] ?? null) ? $payload['name_color'] : null,
            'badges' => array_values(array_filter((array) ($payload['badges'] ?? []), $alive)),
            'frame' => $alive($payload['frame'] ?? null) ? $payload['frame'] : null,
        ];

        return $out['name_color'] === null && $out['badges'] === [] && $out['frame'] === null ? null : $out;
    }

    /**
     * ข้อมูลสาธารณะของ 1 ชิ้น (แสดงข้างชื่อคนอื่นได้)
     *
     * @return array<string, mixed>
     */
    private function presentPublic(UserCosmetic $c): array
    {
        $snap = (array) $c->snapshot;
        $style = CosmeticStyles::sanitize((string) $c->kind, $snap);

        return [
            'id' => (int) $c->id,
            'code' => (string) ($snap['code'] ?? ''),
            'kind' => (string) $c->kind,
            'name_th' => (string) ($snap['name_th'] ?? ''),
            'emoji' => (string) ($snap['emoji'] ?? '✨'),
            'colors' => $style['colors'],
            'effect' => $style['effect'],
            // ของขวัญ = เกียรติ → บอกว่าได้จากใคร (ชื่อสั้น ไม่มีข้อมูลติดต่อ)
            'given_by' => self::shortName($c->giver?->name),
            'expires_at' => $c->expires_at?->toIso8601String(),
        ];
    }

    /**
     * ข้อมูลในตู้ของเจ้าของ
     *
     * @return array<string, mixed>
     */
    private function presentOwned(UserCosmetic $c): array
    {
        return $this->presentPublic($c) + [
            'kind_label' => GiftItem::KIND_LABELS[$c->kind] ?? 'ของแต่ง',
            'given_at' => $c->created_at?->toIso8601String(),
            'permanent' => $c->expires_at === null,
            'expired' => $c->isExpired(),
            'revoked' => $c->isRevoked(),
            'usable' => $c->isUsable(),
            'equipped' => (bool) $c->is_equipped && $c->isUsable(),
        ];
    }

    private static function shortName(?string $name): string
    {
        $name = trim((string) $name);

        return $name !== '' ? mb_substr($name, 0, 30) : 'ผู้ใช้';
    }
}
