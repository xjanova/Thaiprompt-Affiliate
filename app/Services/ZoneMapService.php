<?php

namespace App\Services;

use App\Models\AccountingActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

    /** @var array<int, int>|null ไอดีคีย์แมน (แคชต่อคำขอ) */
    private ?array $keymen = null;

    /** ค่าตั้ง: ไอดีผู้ใช้ที่เป็นผู้จัดการเขต (แยกจากคีย์แมนที่ได้ส่วนแบ่ง GP — ข้อ 5 เจ้าของตัดสิน 2026-12-19) */
    public const KEY_MANAGER_USER_IDS = 'zone_map.manager_user_ids';

    /**
     * ไอดีผู้ใช้ที่เป็นผู้จัดการเขต — แอดมินกำหนดที่หน้าแบ่ง GP การ์ด "ผู้จัดการเขต" (Setting zone_map.manager_user_ids)
     *
     * เจ้าของสั่ง 2026-12-18: เฉพาะคนที่กำหนดเท่านั้นที่เป็นผู้จัดการเขต (สมัคร/จองพื้นที่/ปักหมุดออฟฟิศ)
     * คนอื่นเห็นแค่รายละเอียดเขต + แชทติดต่อผู้จัดการเขต
     * เจ้าของตัดสิน 2026-12-19 (ข้อ 5): แยกจากรายชื่อคีย์แมน GP (gp_split.keymen_user_ids) — ตั้งเป็นผู้จัดการเขตเพิ่ม
     * ไม่ทำให้คีย์แมนได้ GP น้อยลงอีกต่อไป · ชื่อเมธอดยังเป็น keyman* เพื่อไม่ต้องแก้ผู้เรียกทุกจุด
     *
     * @return array<int, int>
     */
    public function keymanIds(): array
    {
        return $this->keymen ??= self::configuredManagerIds();
    }

    /**
     * รายชื่อผู้จัดการเขตตามค่าตั้ง — ยังไม่เคยตั้ง (ไม่มีแถว) → ใช้รายชื่อคีย์แมนเดิม (คนที่เป็นผู้จัดการเขตอยู่แล้วไม่หลุด)
     * migration 2026_12_19_120000 คัดลอกรายชื่อคีย์แมนตอนนั้นมาตั้งไว้ให้แล้ว หลังจากนั้นสองรายชื่อแยกกันจริง
     *
     * @return array<int, int>
     */
    public static function configuredManagerIds(): array
    {
        $raw = Setting::get(self::KEY_MANAGER_USER_IDS);
        if ($raw === null) {
            $raw = Setting::get(GpSplitService::KEY_KEYMEN_USER_IDS, []);
        }

        return GpSplitService::normalizeUserIds($raw);
    }

    /** ค่าตั้ง: เปิดให้สมาชิกทุกคนสมัคร/จองเขต/ปักหมุดออฟฟิศได้ (เจ้าของสั่ง 2026-12-19 "เปิดให้ทุกคนใช้การจองเขตได้เลยก่อน") */
    public const KEY_OPEN_TO_ALL = 'zone_map.open_to_all';

    /**
     * เปิดให้ทุกคนเป็นผู้จัดการเขต (สมัคร/จอง/ปักหมุด) ได้อยู่หรือไม่ — แอดมินเปิด/ปิดที่หน้าแบ่ง GP การ์ด "ผู้จัดการเขต"
     * ปิด = เฉพาะรายชื่อ zone_map.manager_user_ids (แบบเดิม) · หนังสือแต่งตั้งยังออกได้เฉพาะคนในรายชื่อเสมอ
     */
    public function openToAll(): bool
    {
        // อ่านสดทุกครั้ง (query เดียว) — แอดมินปิดสวิตช์แล้วต้องมีผลทันที แม้ service ตัวเดิมถูกใช้ซ้ำ
        return self::configuredOpenToAll();
    }

    /**
     * อ่านค่าสวิตช์เปิดให้ทุกคน (ไม่มีแถว = ปิด)
     */
    public static function configuredOpenToAll(): bool
    {
        return filter_var(Setting::get(self::KEY_OPEN_TO_ALL, false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * ผู้ใช้คนนี้สมัคร/จองเขต/ปักหมุดออฟฟิศบนแผนที่ได้หรือไม่ (เปิดให้ทุกคน หรืออยู่ในรายชื่อผู้จัดการเขต)
     */
    public function canManage(User|int $user): bool
    {
        $id = $user instanceof User ? (int) $user->id : $user;

        return $id > 0 && ($this->openToAll() || $this->isKeyman($id));
    }

    /**
     * ผู้ใช้คนนี้เป็นผู้จัดการเขตที่แอดมินกำหนดไว้หรือไม่ (รายชื่อ — ใช้กับหนังสือแต่งตั้ง)
     */
    public function isKeyman(User|int $user): bool
    {
        $id = $user instanceof User ? (int) $user->id : $user;

        return $id > 0 && in_array($id, $this->keymanIds(), true);
    }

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
        // แสดงเฉพาะเขต/โปรไฟล์ของคีย์แมนที่กำหนดอยู่ตอนนี้ (ถูกถอดจากคีย์แมน = หายจากแผนที่ ข้อมูลยังอยู่)
        // เปิดให้ทุกคน → แสดงของทุกคน
        $open = $this->openToAll();
        $keymen = $this->keymanIds();
        $isKeyman = $this->canManage($me);

        $claims = ! $open && $keymen === []
            ? collect()
            : ZoneClaim::query()->when(! $open, fn ($q) => $q->whereIn('user_id', $keymen))->get(['user_id', 'amp_code']);
        $countByUser = $claims->countBy('user_id');

        $profiles = ! $open && $keymen === []
            ? collect()
            : ZoneManagerProfile::query()
                ->with('user')
                ->when(! $open, fn ($q) => $q->whereIn('user_id', $keymen))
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
                'keyman' => $isKeyman,
                'profile' => $isKeyman && $profiles->firstWhere('user_id', $me->id) ? true : false,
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

        // ด่านสุดท้าย: จองได้เฉพาะคีย์แมนที่กำหนด หรือตอนเปิดให้ทุกคน (ผู้เรียกควรเช็คก่อนแล้ว)
        if (! $this->canManage($user)) {
            return ['claimed' => [], 'taken' => [], 'limited' => $codes];
        }

        return DB::transaction(function () use ($user, $codes, $index) {
            // เรียงคิวคำสั่งของคนเดียวกัน (กดซ้ำ / เปิดหลายแท็บ) — โปรไฟล์ต้องมีก่อนจองเสมอ
            ZoneManagerProfile::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $mineBefore = ZoneClaim::query()->where('user_id', $user->id)->pluck('amp_code')->all();
            $room = max(0, self::MAX_CLAIMS_PER_USER - count($mineBefore));
            $wanted = array_values(array_diff($codes, $mineBefore));
            $limited = array_slice($wanted, $room);
            $wanted = array_slice($wanted, 0, $room);

            if ($wanted !== [] && ! $this->openToAll()) {
                // อำเภอที่ค้างอยู่กับคนที่ไม่ใช่คีย์แมนแล้ว (จองไว้ก่อนจำกัดสิทธิ์ / ถูกถอดจากคีย์แมน)
                // ไม่แสดงบนแผนที่ → ปล่อยให้คีย์แมนที่จองตอนนี้ได้ไป แทนที่จะขึ้นว่า "มีผู้จองแล้ว" ทั้งที่ดูว่างอยู่
                // เปิดให้ทุกคนอยู่ → ทุกการจองแสดงบนแผนที่ ห้ามยึดของใคร
                ZoneClaim::query()->whereIn('amp_code', $wanted)
                    ->whereNotIn('user_id', $this->keymanIds())
                    ->delete();
            }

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

    // ------------------------------------------------------------------------------------------------
    // ซูเปอร์แอดมินจอง/ยกเลิกแทนสมาชิก (เจ้าของสั่ง 2026-12-23)
    // ------------------------------------------------------------------------------------------------

    /**
     * ซูเปอร์แอดมินจองอำเภอให้สมาชิกคนอื่น — กติกาเดียวกับที่สมาชิกจองเอง (เพดาน / 1 อำเภอ 1 คน)
     *
     * ผู้รับต้องมีสิทธิ์เป็นผู้จัดการเขตอยู่แล้ว (ไม่งั้นการจองจะไม่ขึ้นบนแผนที่และถูกจองทับได้)
     * ยังไม่เคยลงชื่อ → สร้างโปรไฟล์จากชื่อบัญชีให้ เจ้าตัวแก้ชื่อ/รูปเองได้ภายหลัง
     *
     * @param  array<int, string>  $codes
     * @return array{claimed: array<int, string>, taken: array<int, string>, limited: array<int, string>}
     */
    public function claimFor(User $actor, User $target, array $codes, ?string $ip = null): array
    {
        // ด่านสุดท้าย (controller เช็คและตอบข้อความให้แล้ว)
        if (! $actor->isSuperAdmin() || ! $this->canManage($target)) {
            return ['claimed' => [], 'taken' => [], 'limited' => []];
        }

        $result = DB::transaction(function () use ($target, $codes) {
            $profile = ZoneManagerProfile::query()->firstOrCreate(['user_id' => $target->id], [
                'display_name' => mb_substr(trim(strip_tags((string) $target->name)) ?: 'สมาชิก', 0, 80),
                'color' => self::defaultColor($target->id),
            ]);

            $result = $this->claim($target, $codes);

            // จองไม่ได้สักอำเภอ → ไม่ทิ้งโปรไฟล์เปล่าที่เจ้าตัวไม่ได้สมัครเอง
            if ($profile->wasRecentlyCreated && $result['claimed'] === []) {
                $profile->delete();
            }

            return $result;
        });

        if ($result['claimed'] !== []) {
            $where = $this->amphoeSummary($result['claimed']);
            $this->recordAdminAction($actor, $target->id, 'zone.claims_assigned', 'จองเขตให้ '.$target->name.': '.$where, ['new_values' => ['amp_codes' => $result['claimed']]], $ip);
            $this->notifyClaimChange($actor, $target->id, '🗺️ ผู้ดูแลระบบจองเขตให้คุณ', 'คุณได้ดูแล '.$where);
        }

        return $result;
    }

    /**
     * ซูเปอร์แอดมินยกเลิกการจองของสมาชิกคนใดก็ได้
     *
     * ส่งมาเป็นคู่ "อำเภอ => ผู้จองที่แอดมินเห็นตอนกด" — ระหว่างนั้นอำเภอเปลี่ยนมือไปแล้วจะไม่ถูกยกเลิก
     * (กันหน้าจอค้างไปลบการจองของคนที่แอดมินไม่ได้ตั้งใจ)
     *
     * @param  array<int|string, int>  $owners  amp_code => user_id (PHP แปลงคีย์ '1001' เป็น int เอง)
     * @return array{released: array<int, string>, changed: array<int, string>}
     */
    public function releaseByAdmin(User $actor, array $owners, ?string $ip = null): array
    {
        $codes = array_map('strval', array_keys($owners));
        if (! $actor->isSuperAdmin() || $codes === []) {
            return ['released' => [], 'changed' => []];
        }

        $rows = DB::transaction(function () use ($codes, $owners) {
            $match = ZoneClaim::query()->whereIn('amp_code', $codes)->lockForUpdate()->get(['id', 'user_id', 'amp_code'])
                ->filter(fn (ZoneClaim $c) => (int) $owners[$c->amp_code] === (int) $c->user_id);
            ZoneClaim::query()->whereIn('id', $match->pluck('id')->all())->delete();

            return $match->values();
        });

        foreach ($rows->groupBy('user_id') as $ownerId => $mine) {
            $list = $mine->pluck('amp_code')->all();
            $where = $this->amphoeSummary($list);
            $name = User::query()->whereKey($ownerId)->value('name') ?: 'สมาชิก #'.$ownerId;
            $this->recordAdminAction($actor, (int) $ownerId, 'zone.claims_released', 'ยกเลิกการจองเขตของ '.$name.': '.$where, ['old_values' => ['amp_codes' => $list]], $ip);
            $this->notifyClaimChange($actor, (int) $ownerId, '🗺️ การจองเขตของคุณถูกยกเลิก', 'ผู้ดูแลระบบยกเลิกการจอง '.$where);
        }

        $released = $rows->pluck('amp_code')->all();

        return ['released' => $released, 'changed' => array_values(array_diff($codes, $released))];
    }

    /**
     * ค้นหาสมาชิกเพื่อจองเขตให้ (ชื่อ / ชื่อบนแผนที่ / เบอร์ / อีเมล / รหัสแนะนำ / ไอดี)
     * ผู้เรียกต้องตรวจสิทธิ์ซูเปอร์แอดมินก่อน — ผลลัพธ์ปิดบังเบอร์/อีเมลบางส่วนพอให้แยกคนชื่อซ้ำ
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchMembers(string $term, int $limit = 10): array
    {
        $term = trim($term);
        $isId = preg_match('/^\d{1,10}$/', $term) === 1;
        if (mb_strlen($term) < 2 && ! $isId) {
            return [];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $users = User::query()
            ->where(function ($q) use ($term, $like, $isId) {
                $q->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('referral_code', $term)
                    ->orWhereIn('id', ZoneManagerProfile::query()->select('user_id')->where('display_name', 'like', $like));
                if ($isId) {
                    $q->orWhere('id', (int) $term);
                }
            })
            // พิมพ์ไอดีตรงตัว → ขึ้นบนสุด
            ->orderByRaw('id = ? desc', [$isId ? (int) $term : 0])
            ->orderBy('name')
            ->limit($limit)
            ->get();

        $ids = $users->modelKeys();
        $profiles = ZoneManagerProfile::query()->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $counts = ZoneClaim::query()->whereIn('user_id', $ids)->get(['user_id'])->countBy('user_id');

        return $users->map(function (User $u) use ($profiles, $counts) {
            $p = $profiles[$u->id] ?? null;
            $p?->setRelation('user', $u);
            $phone = (string) $u->phone;
            $email = (string) $u->email;
            $hint = array_filter([
                '#'.$u->id,
                strlen($phone) >= 4 ? 'โทร ลงท้าย '.substr($phone, -4) : null,
                str_contains($email, '@') ? mb_substr($email, 0, 2).'***'.strstr($email, '@') : null,
            ]);

            return [
                'id' => $u->id,
                'name' => $p?->display_name ?: ($u->name ?: 'สมาชิก'),
                'hint' => implode(' · ', $hint),
                'photo' => $p?->photoUrl() ?? (string) ($u->profile_picture_url ?? ''),
                'count' => (int) ($counts[$u->id] ?? 0),
                'eligible' => $this->canManage($u),
            ];
        })->values()->all();
    }

    /**
     * ชื่ออำเภอแบบสั้นสำหรับข้อความ เช่น "อ.พระนคร จ.กรุงเทพมหานคร และอีก 4 อำเภอ"
     *
     * @param  array<int, string>  $codes
     */
    public function amphoeSummary(array $codes, int $show = 3): string
    {
        $index = $this->amphoeIndex();
        $names = [];
        foreach (array_slice($codes, 0, $show) as $code) {
            $names[] = isset($index[$code]) ? 'อ.'.$index[$code][0].' จ.'.$index[$code][2] : 'อำเภอ '.$code;
        }
        $more = count($codes) - count($names);

        return implode(', ', $names).($more > 0 ? ' และอีก '.$more.' อำเภอ' : '');
    }

    /**
     * บันทึกว่าแอดมินคนไหนจอง/ยกเลิกแทนใคร (ตาราง accounting_activity_logs ที่มีอยู่ · loggable = เจ้าของเขต)
     *
     * @param  array<string, mixed>  $values  old_values หรือ new_values
     */
    private function recordAdminAction(User $actor, int $ownerId, string $action, string $description, array $values, ?string $ip): void
    {
        try {
            AccountingActivityLog::create([
                'user_id' => $actor->id,
                'loggable_type' => User::class,
                'loggable_id' => $ownerId,
                'action' => $action,
                'description' => $description,
                'ip_address' => $ip,
            ] + $values);
        } catch (\Throwable $e) {
            // การจองสำเร็จไปแล้ว — บันทึกประวัติล้มต้องไม่ทำให้แอดมินเห็นว่าทำไม่สำเร็จ
            Log::warning('ZoneMap: record admin action failed', ['action' => $action, 'owner_id' => $ownerId, 'actor_id' => $actor->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * แจ้งเจ้าของเขตว่าแอดมินจอง/ยกเลิกให้ (กระดิ่งเว็บ + แอป · ไม่ใช้ LINE push)
     */
    private function notifyClaimChange(User $actor, int $ownerId, string $title, string $body): void
    {
        if ($ownerId === (int) $actor->id) {
            return;
        }

        try {
            if (! $owner = User::query()->find($ownerId)) {
                return;
            }
            app(NotificationService::class)->create(
                $owner,
                'zone_claim',
                $title,
                $body,
                [],
                route('user.zone-map.index'),
                'เปิดแผนที่เขต',
                'normal',
                false,
                false,
                '🗺️',
                'purple',
            );
        } catch (\Throwable $e) {
            Log::warning('ZoneMap: notify claim change failed', ['owner_id' => $ownerId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ส่งข้อความหาอีกคนได้หรือไม่
     *
     * - ทุกคนทักผู้จัดการเขตได้ (ผู้รับ = คีย์แมนที่ลงทะเบียนผู้จัดการเขตแล้ว)
     * - คีย์แมนตอบกลับคนที่เคยทักมาหาตัวเองได้ (คนทั่วไปไม่มีโปรไฟล์ผู้จัดการเขต)
     * - คนทั่วไปทักกันเองไม่ได้ (หน้านี้ไม่ใช่ห้องแชทสาธารณะ)
     *
     * @return string|null null = ส่งได้ · ข้อความ = เหตุผลที่ส่งไม่ได้ (ภาษาไทย)
     */
    public function chatDeniedReason(User $me, int $otherId): ?string
    {
        if ($otherId === (int) $me->id) {
            return 'ส่งข้อความหาตัวเองไม่ได้';
        }

        if ($this->canManage($otherId) && ZoneManagerProfile::query()->where('user_id', $otherId)->exists()) {
            return null;
        }

        if ($this->canManage($me) && ZoneMessage::query()->where('sender_id', $otherId)->where('recipient_id', $me->id)->exists()) {
            return null;
        }

        return 'ส่งข้อความได้เฉพาะผู้จัดการเขต';
    }

    /**
     * ชื่อที่ใช้แสดงของผู้ใช้ในแชท (ผู้จัดการเขตใช้ชื่อบนแผนที่ · คนทั่วไปใช้ชื่อบัญชี)
     */
    public function chatName(User $user): string
    {
        $profile = $this->canManage($user) ? ZoneManagerProfile::query()->where('user_id', $user->id)->value('display_name') : null;

        return (string) ($profile ?: $user->name ?: 'สมาชิก');
    }

    /**
     * แจ้งผู้รับว่ามีข้อความใหม่ — กระดิ่งบนเว็บ + กล่องแจ้งเตือนในแอป + push มือถือ
     * (NotificationService ส่งต่อเข้าแอปเอง · ไม่ใช้ LINE push เพราะโควต้า 300/เดือน)
     *
     * ข้อความรัว ๆ จากคนเดิมแจ้งครั้งเดียวต่อ 1 นาที กันมือถือเด้งไม่หยุด
     */
    public function notifyNewMessage(ZoneMessage $message, User $sender, User $recipient): void
    {
        try {
            if (! Cache::add('zone_chat_notify:'.$recipient->id.':'.$sender->id, 1, 60)) {
                return;
            }
        } catch (\Throwable $e) {
            // cache ใช้ไม่ได้ → แจ้งทุกข้อความ ดีกว่าไม่แจ้งเลย
        }

        try {
            app(NotificationService::class)->create(
                $recipient,
                'zone_chat',
                '💬 ข้อความใหม่จาก '.$this->chatName($sender),
                mb_substr($message->body, 0, 120),
                ['sender_id' => $sender->id, 'message_id' => $message->id, 'amp_code' => $message->amp_code],
                route('user.zone-map.index', ['chat' => $sender->id]),
                'เปิดแชท',
                'normal',
                false,
                false,
                '💬',
                'purple',
            );
        } catch (\Throwable $e) {
            // แจ้งเตือนล้มต้องไม่ทำให้ข้อความหาย — ข้อความบันทึกแล้ว ผู้รับยังเห็นตัวเลขยังไม่อ่านในหน้าแชท
            Log::warning('ZoneMap: notify new chat message failed', ['message_id' => $message->id, 'error' => $e->getMessage()]);
        }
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

        // ผู้จัดการเขต (คีย์แมน) ใช้ชื่อ/รูปบนแผนที่ · คนทั่วไปที่ทักมาใช้ชื่อ/รูปบัญชี
        $keymen = $this->keymanIds();
        $ids = $this->openToAll() ? array_keys($rows) : array_values(array_intersect(array_keys($rows), $keymen));
        $profiles = ZoneManagerProfile::query()->with('user')
            ->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $users = User::query()->whereIn('id', array_keys($rows))->get()->keyBy('id');

        return array_values(array_map(function ($r) use ($profiles, $users) {
            $p = $profiles[$r['user_id']] ?? null;
            $u = $users[$r['user_id']] ?? null;
            $r['name'] = $p?->display_name ?? ($u?->name ?: 'สมาชิก');
            $r['photo'] = $p?->photoUrl() ?? (string) ($u?->profile_picture_url ?? '');
            $r['color'] = $p?->color ?: self::defaultColor($r['user_id']);
            // คีย์แมนเห็นว่าใครเป็นผู้จัดการเขต ใครเป็นสมาชิกที่ทักมาติดต่อ
            $r['manager'] = $p !== null;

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
