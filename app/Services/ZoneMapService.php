<?php

namespace App\Services;

use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use Illuminate\Support\Facades\DB;

/**
 * แผนที่เขตผู้จัดการสายงาน (เจ้าของสั่ง 2026-12-17)
 *
 * - ดัชนีอำเภอ 928 แห่งมาจาก resources/data/zone-map/amphoe-index.json
 *   (สร้างจากชุดเดียวกับ public/data/thailand-zones.topo.json — OpenGISData-Thailand, CC BY 4.0)
 * - 1 อำเภอมีเจ้าของได้คนเดียว: unique(amp_code) ในฐานข้อมูล = สองคนกดพร้อมกันได้คนเดียว
 * - จอง/ยกเลิกของคนเดียวกันเรียงคิวด้วย lock แถวโปรไฟล์ (กดซ้ำ/หลายแท็บไม่ทำให้เกินเพดาน)
 */
class ZoneMapService
{
    /** จองได้ไม่เกินกี่อำเภอต่อคน (กันจองกวาดทั้งประเทศ) */
    public const MAX_CLAIMS_PER_USER = 150;

    /** สีประจำตัวที่เลือกได้ */
    public const PALETTE = [
        '#A855F7', '#3B82F6', '#22C55E', '#F59E0B', '#EC4899', '#06B6D4',
        '#EF4444', '#84CC16', '#6366F1', '#F97316', '#14B8A6', '#E879F9',
    ];

    /** ชื่อภาคภาษาไทย (ตามการแบ่ง 6 ภาคของราชบัณฑิตยสภา) */
    public const REGIONS = [
        'North' => 'ภาคเหนือ',
        'Northeast' => 'ภาคอีสาน',
        'Central' => 'ภาคกลาง',
        'East' => 'ภาคตะวันออก',
        'West' => 'ภาคตะวันตก',
        'South' => 'ภาคใต้',
    ];

    /** @var array<string, array{0: string, 1: string, 2: string, 3: string}>|null */
    private ?array $index = null;

    /**
     * ดัชนีอำเภอ: amp_code => [ชื่ออำเภอ, รหัสจังหวัด, ชื่อจังหวัด, ภาค]
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public function amphoeIndex(): array
    {
        if ($this->index === null) {
            $raw = @file_get_contents(resource_path('data/zone-map/amphoe-index.json'));
            $this->index = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        }

        return $this->index;
    }

    /**
     * จำนวนอำเภอทั้งหมด
     */
    public function totalAmphoes(): int
    {
        return count($this->amphoeIndex());
    }

    /**
     * สีเริ่มต้นของผู้ใช้ (ไม่ได้เลือกเอง)
     */
    public static function defaultColor(int $userId): string
    {
        return self::PALETTE[$userId % count(self::PALETTE)];
    }

    /**
     * ข้อมูลทั้งหมดที่หน้าแผนที่ต้องใช้
     *
     * @return array<string, mixed>
     */
    public function mapPayload(User $me): array
    {
        $claims = ZoneClaim::query()->get(['user_id', 'amp_code']);
        $countByUser = $claims->countBy('user_id');

        $profiles = ZoneManagerProfile::query()
            ->with('user')
            ->where(function ($q) use ($countByUser, $me) {
                $q->whereIn('user_id', $countByUser->keys()->all())
                    ->orWhereNotNull('office_lat')
                    ->orWhere('user_id', $me->id);
            })
            ->get();

        // ชื่อจังหวัดที่แต่ละคนดูแล (เรียงตามจำนวนอำเภอ)
        $index = $this->amphoeIndex();
        $provincesByUser = [];
        foreach ($claims as $c) {
            $pro = $index[$c->amp_code][2] ?? null;
            if ($pro !== null) {
                $provincesByUser[$c->user_id][$pro] = ($provincesByUser[$c->user_id][$pro] ?? 0) + 1;
            }
        }

        $managers = $profiles->map(function (ZoneManagerProfile $p) use ($countByUser, $provincesByUser) {
            $pros = $provincesByUser[$p->user_id] ?? [];
            arsort($pros);

            return $this->managerRow($p, (int) ($countByUser[$p->user_id] ?? 0), array_keys($pros));
        })->sortByDesc('count')->values()->all();

        return [
            'me' => [
                'id' => $me->id,
                'profile' => $profiles->firstWhere('user_id', $me->id) ? true : false,
                'suggested_name' => (string) $me->name,
                'suggested_photo' => (string) ($me->profile_picture_url ?? ''),
                'unread' => $this->unreadCount($me),
            ],
            'managers' => $managers,
            // amp_code => user_id
            'claims' => $claims->pluck('user_id', 'amp_code')->all(),
            'total' => $this->totalAmphoes(),
            'max_claims' => self::MAX_CLAIMS_PER_USER,
            'palette' => self::PALETTE,
        ];
    }

    /**
     * แถวข้อมูลผู้จัดการ 1 คนสำหรับหน้าแผนที่
     *
     * @param  array<int, string>  $provinces
     * @return array<string, mixed>
     */
    public function managerRow(ZoneManagerProfile $p, int $count, array $provinces = []): array
    {
        return [
            'id' => $p->user_id,
            'name' => $p->display_name,
            'photo' => $p->photoUrl(),
            'color' => $p->color ?: self::defaultColor($p->user_id),
            'count' => $count,
            'provinces' => array_slice($provinces, 0, 3),
            'office' => $p->hasOffice() ? [
                'name' => $p->office_name,
                'address' => $p->office_address,
                'hours' => $p->office_hours,
                'lat' => $p->office_lat,
                'lng' => $p->office_lng,
            ] : null,
        ];
    }

    /**
     * จองอำเภอ — คืนรายการที่จองได้ และที่มีคนจองไปแล้ว
     *
     * @param  array<int, string>  $codes
     * @return array{claimed: array<int, string>, taken: array<int, string>, limited: array<int, string>}
     */
    public function claim(User $user, array $codes): array
    {
        $index = $this->amphoeIndex();
        $codes = array_values(array_unique(array_filter($codes, fn ($c) => is_string($c) && isset($index[$c]))));

        return DB::transaction(function () use ($user, $codes, $index) {
            // เรียงคิวคำสั่งของคนเดียวกัน (กดซ้ำ / เปิดหลายแท็บ) — โปรไฟล์ต้องมีก่อนจองเสมอ
            ZoneManagerProfile::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $mineBefore = ZoneClaim::query()->where('user_id', $user->id)->pluck('amp_code')->all();
            $room = max(0, self::MAX_CLAIMS_PER_USER - count($mineBefore));
            $wanted = array_values(array_diff($codes, $mineBefore));
            $limited = array_slice($wanted, $room);
            $wanted = array_slice($wanted, 0, $room);

            if ($wanted !== []) {
                $now = now();
                // insertOrIgnore: อำเภอที่คนอื่นจองไปก่อน (unique amp_code) จะถูกข้าม ไม่ล้มทั้งชุด
                ZoneClaim::query()->insertOrIgnore(array_map(fn ($c) => [
                    'user_id' => $user->id,
                    'amp_code' => $c,
                    'pro_code' => $index[$c][1],
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $wanted));
            }

            $mineNow = ZoneClaim::query()->where('user_id', $user->id)->whereIn('amp_code', $codes)->pluck('amp_code')->all();

            return [
                'claimed' => array_values(array_intersect($wanted, $mineNow)),
                'taken' => array_values(array_diff($wanted, $mineNow)),
                'limited' => $limited,
            ];
        });
    }

    /**
     * ยกเลิกการจอง (เฉพาะของตัวเอง)
     *
     * @param  array<int, string>  $codes
     * @return array<int, string> รหัสที่ยกเลิกได้
     */
    public function release(User $user, array $codes): array
    {
        $codes = array_values(array_unique(array_filter($codes, 'is_string')));
        if ($codes === []) {
            return [];
        }

        return DB::transaction(function () use ($user, $codes) {
            $mine = ZoneClaim::query()->where('user_id', $user->id)->whereIn('amp_code', $codes)->lockForUpdate()->pluck('amp_code')->all();
            ZoneClaim::query()->where('user_id', $user->id)->whereIn('amp_code', $mine)->delete();

            return $mine;
        });
    }

    /**
     * จำนวนข้อความที่ยังไม่อ่าน
     */
    public function unreadCount(User $user): int
    {
        return ZoneMessage::query()->where('recipient_id', $user->id)->whereNull('read_at')->count();
    }

    /**
     * รายการห้องแชท (คนที่เคยคุยด้วย) ใหม่สุดก่อน
     *
     * @return array<int, array<string, mixed>>
     */
    public function threads(User $me): array
    {
        $messages = ZoneMessage::query()
            ->where(fn ($q) => $q->where('sender_id', $me->id)->orWhere('recipient_id', $me->id))
            ->orderByDesc('id')
            ->limit(500)
            ->get(['id', 'sender_id', 'recipient_id', 'body', 'read_at', 'created_at']);

        $rows = [];
        foreach ($messages as $m) {
            $other = $m->sender_id === $me->id ? $m->recipient_id : $m->sender_id;
            if (! isset($rows[$other])) {
                $rows[$other] = [
                    'user_id' => $other,
                    'last' => mb_substr($m->body, 0, 80),
                    'at' => $m->created_at?->toIso8601String(),
                    'unread' => 0,
                ];
            }
            if ($m->recipient_id === $me->id && $m->read_at === null) {
                $rows[$other]['unread']++;
            }
        }

        $profiles = ZoneManagerProfile::query()->with('user')
            ->whereIn('user_id', array_keys($rows))->get()->keyBy('user_id');

        return array_values(array_map(function ($r) use ($profiles) {
            $p = $profiles[$r['user_id']] ?? null;
            $r['name'] = $p?->display_name ?? 'ผู้ใช้';
            $r['photo'] = $p?->photoUrl() ?? '';
            $r['color'] = $p?->color ?: self::defaultColor($r['user_id']);

            return $r;
        }, $rows));
    }

    /**
     * ข้อความระหว่างสองคน (ล่าสุด 100 ข้อความ) + ทำเครื่องหมายว่าอ่านแล้ว
     *
     * @return array<int, array<string, mixed>>
     */
    public function conversation(User $me, int $otherId, int $afterId = 0): array
    {
        $query = ZoneMessage::query()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('sender_id', $me->id)->where('recipient_id', $otherId))
                ->orWhere(fn ($q) => $q->where('sender_id', $otherId)->where('recipient_id', $me->id)))
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->orderByDesc('id')
            ->limit(100);

        $list = $query->get(['id', 'sender_id', 'body', 'amp_code', 'created_at'])->reverse()->values();

        ZoneMessage::query()->where('sender_id', $otherId)->where('recipient_id', $me->id)->whereNull('read_at')
            ->update(['read_at' => now()]);

        $index = $this->amphoeIndex();

        return $list->map(fn (ZoneMessage $m) => [
            'id' => $m->id,
            'mine' => $m->sender_id === $me->id,
            'body' => $m->body,
            'amp' => $m->amp_code && isset($index[$m->amp_code]) ? 'อ.'.$index[$m->amp_code][0].' จ.'.$index[$m->amp_code][2] : null,
            'at' => $m->created_at?->toIso8601String(),
        ])->all();
    }
}
