<?php

namespace App\Services;

use App\Models\AccountingActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneClaimPeriod;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneManagerCandidate;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\Moderation\PartyBlockService;
use App\Services\Moderation\PartyCatalog;
use App\Support\SafeLog;
use App\Support\TransactionGuard;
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

    /** ถูกปลดเขตหรือยกเลิกเองแล้ว คนเดิมจองอำเภอเดิมซ้ำไม่ได้กี่ชั่วโมง (เจ้าของสั่ง 2027-01-02) — คนอื่นจองได้ทันที */
    public const REBOOK_HOURS = 24;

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
     * เจ้าของสั่ง 2026-12-23: ทั้งสองรายชื่อได้ส่วนแบ่งกองคีย์แมน เฉพาะออเดอร์ในเขตของตัวเอง (OrderZoneService)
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
     * ปิด = เฉพาะคนที่อนุมัติแล้ว (คีย์แมน GP + ผู้จัดการเขต — approvedIds) · หนังสือแต่งตั้งยังออกได้เฉพาะผู้จัดการเขตเสมอ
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
     * ไอดีคนที่แอดมินอนุมัติให้ดูแลเขตและรับส่วนแบ่งกองคีย์แมน = คีย์แมน GP + ผู้จัดการเขต (เจ้าของสั่ง 2026-12-23)
     *
     * แหล่งเดียวของคำว่า "อนุมัติแล้ว": สิทธิ์จองเขต · การยึดเขตค้าง · แผนที่ · การแบ่ง GP (OrderZoneService)
     * (หนังสือแต่งตั้งใช้เฉพาะรายชื่อผู้จัดการเขต — isKeyman)
     *
     * @param  array<int, int>|null  $gpKeymen  รายชื่อคีย์แมน GP ที่ผู้เรียกมีอยู่แล้ว (null = อ่านจากค่าตั้ง)
     * @return array<int, int>
     */
    public function approvedIds(?array $gpKeymen = null): array
    {
        $gpKeymen ??= GpSplitService::normalizeUserIds(Setting::get(GpSplitService::KEY_KEYMEN_USER_IDS, []));

        return array_values(array_unique(array_merge($gpKeymen, $this->keymanIds())));
    }

    /**
     * ผู้ใช้คนนี้ได้รับอนุมัติให้ดูแลเขตแล้วหรือไม่ (คีย์แมน GP หรือผู้จัดการเขต)
     *
     * @param  array<int, int>|null  $gpKeymen
     */
    public function isApproved(User|int $user, ?array $gpKeymen = null): bool
    {
        $id = $user instanceof User ? (int) $user->id : $user;

        return $id > 0 && in_array($id, $this->approvedIds($gpKeymen), true);
    }

    /**
     * คนที่การจองแสดงบนแผนที่และห้ามจองทับ ตอนไม่ได้เปิดให้ทุกคน = อนุมัติแล้ว + ผู้สมัครผู้จัดการเขต
     * (ไม่เกี่ยวกับเงิน — ส่วนแบ่งดูจาก approvedIds เท่านั้น)
     *
     * @return array<int, int>
     */
    public function holderIds(): array
    {
        $candidates = ZoneManagerQualification::enabled()
            ? ZoneManagerCandidate::query()->pluck('user_id')->map(fn ($id) => (int) $id)->all()
            : [];

        return array_values(array_unique(array_merge($this->approvedIds(), $candidates)));
    }

    /**
     * ผู้ใช้คนนี้จองเขตใหม่ได้หรือไม่
     *
     * อนุมัติแล้ว = ได้ · ใช้เกณฑ์คุณสมบัติอยู่ = ต้องกดเข้ารับการสอบและสอบผ่านครบ (เจ้าของสั่ง 2026-12-30)
     * ปิดเกณฑ์ = ตามสวิตช์เปิดให้ทุกคน
     */
    public function canClaim(User|int $user): bool
    {
        $id = $user instanceof User ? (int) $user->id : $user;
        if ($id <= 0) {
            return false;
        }

        return $this->isApproved($id)
            || (ZoneManagerQualification::enabled() ? app(ZoneManagerQualification::class)->mayBook($id) : $this->openToAll());
    }

    /**
     * ผู้ใช้คนนี้ใช้แผนที่แบบผู้จัดการเขต (ลงชื่อ/ปักหมุดออฟฟิศ/ยกเลิกเขต) ได้หรือไม่
     *
     * = จองได้ หรือถือเขตอยู่แล้ว (จองไว้ก่อนมีเกณฑ์ / หมดเวลาทำผลงาน) — กลุ่มหลังดูแลของเดิมได้แต่จองเพิ่มไม่ได้
     */
    public function canManage(User|int $user): bool
    {
        $id = $user instanceof User ? (int) $user->id : $user;
        if ($this->canClaim($id)) {
            return true;
        }

        return $id > 0 && ZoneManagerQualification::enabled()
            && ($this->openToAll() || app(ZoneManagerQualification::class)->isCandidate($id))
            && ZoneClaim::query()->where('user_id', $id)->exists();
    }

    /**
     * ข้อความตอบคนที่จองเขตไม่ได้ (เว็บและแอปใช้ข้อความเดียวกัน)
     */
    public function claimDeniedText(User $user): string
    {
        return ZoneManagerQualification::enabled()
            ? app(ZoneManagerQualification::class)->bookingDeniedText((int) $user->id)
            : 'เฉพาะผู้ที่บริษัทกำหนดเป็นผู้จัดการเขตเท่านั้นที่สมัครและจองเขตได้ — แชทติดต่อผู้จัดการเขตได้เลย';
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
            $raw = @file_get_contents($this->indexFile());
            $this->index = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        }

        return $this->index;
    }

    /**
     * ดัชนีอำเภอสำหรับโค้ดจ่ายเงิน — อ่านไฟล์ไม่ได้ = โยน error ให้ลองใหม่ทีหลัง
     * (ถ้าคืนดัชนีว่าง ทุกออเดอร์จะกลายเป็น "ไม่รู้เขต" แล้วเงินกองคีย์แมนไหลเข้ากระเป๋ากลางเงียบ ๆ)
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public function amphoeIndexOrFail(): array
    {
        $index = $this->amphoeIndex();
        if ($index === []) {
            $this->index = null;

            throw new \RuntimeException('อ่านดัชนีอำเภอไม่ได้ (resources/data/zone-map/amphoe-index.json)');
        }

        return $index;
    }

    /**
     * ที่อยู่ไฟล์ดัชนีอำเภอ
     */
    protected function indexFile(): string
    {
        return resource_path('data/zone-map/amphoe-index.json');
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
        // แสดงเฉพาะเขต/โปรไฟล์ของคนที่อนุมัติอยู่ตอนนี้ (ถูกถอดจากรายชื่อ = หายจากแผนที่ ข้อมูลยังอยู่)
        // เปิดให้ทุกคน → แสดงของทุกคน
        $open = $this->openToAll();
        $keymen = $this->holderIds();
        $isKeyman = $this->canManage($me);

        $claims = $this->visibleClaims($open, $keymen);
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
            'rebook_hours' => self::REBOOK_HOURS,
            'palette' => self::PALETTE,
        ];
    }

    /**
     * การจองที่แสดงบนแผนที่ตอนนี้ (อำเภอที่ไม่อยู่ในนี้ = ว่าง จองได้)
     *
     * @param  bool|null  $open  เปิดให้ทุกคนจองอยู่ไหม (null = อ่านจากค่าตั้ง)
     * @param  array<int, int>|null  $approved  คนที่อนุมัติแล้ว (null = อ่านจากค่าตั้ง)
     * @return \Illuminate\Support\Collection<int, ZoneClaim>
     */
    public function visibleClaims(?bool $open = null, ?array $approved = null): \Illuminate\Support\Collection
    {
        $open ??= $this->openToAll();
        $approved ??= $open ? [] : $this->holderIds();

        return ! $open && $approved === []
            ? collect()
            : ZoneClaim::query()->when(! $open, fn ($q) => $q->whereIn('user_id', $approved))->get(['user_id', 'amp_code']);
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
     * cooling = อำเภอที่คนนี้เพิ่งยกเลิกหรือถูกปลด ยังจองซ้ำไม่ได้ (ซูเปอร์แอดมินจองให้ = ไม่ติดเวลารอ ใช้แก้กรณีปลดผิด)
     *
     * @param  array<int, string>  $codes
     * @return array{claimed: array<int, string>, taken: array<int, string>, limited: array<int, string>, cooling: array<int, string>}
     */
    public function claim(User $user, array $codes, bool $byAdmin = false): array
    {
        $index = $this->amphoeIndex();
        $codes = array_values(array_unique(array_filter($codes, fn ($c) => is_string($c) && isset($index[$c]))));

        // ด่านสุดท้าย: อนุมัติแล้ว / สอบผ่านครบ / เปิดให้ทุกคน (ผู้เรียกควรเช็คก่อนแล้ว)
        if (! $this->canClaim($user)) {
            return ['claimed' => [], 'taken' => [], 'limited' => $codes, 'cooling' => []];
        }

        return DB::transaction(function () use ($user, $codes, $index, $byAdmin) {
            // เรียงคิวคำสั่งของคนเดียวกัน (กดซ้ำ / เปิดหลายแท็บ) — โปรไฟล์ต้องมีก่อนจองเสมอ
            ZoneManagerProfile::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $mineBefore = ZoneClaim::query()->where('user_id', $user->id)->pluck('amp_code')->all();
            $room = max(0, self::MAX_CLAIMS_PER_USER - count($mineBefore));
            $wanted = array_values(array_diff($codes, $mineBefore));
            $cooling = $byAdmin || $wanted === [] ? [] : array_values(array_intersect($wanted, array_map('strval', array_keys($this->coolingAreas((int) $user->id)))));
            $wanted = array_values(array_diff($wanted, $cooling));
            $limited = array_slice($wanted, $room);
            $wanted = array_slice($wanted, 0, $room);

            if ($wanted !== [] && ! $this->openToAll()) {
                // อำเภอที่ค้างอยู่กับคนที่ไม่ได้รับอนุมัติแล้ว (จองไว้ก่อนจำกัดสิทธิ์ / ถูกถอดจากทั้งสองรายชื่อ)
                // ไม่แสดงบนแผนที่ → ปล่อยให้คนที่จองตอนนี้ได้ไป แทนที่จะขึ้นว่า "มีผู้จองแล้ว" ทั้งที่ดูว่างอยู่
                // เปิดให้ทุกคนอยู่ → ทุกการจองแสดงบนแผนที่ ห้ามยึดของใคร (แอดมินย้ายให้เองที่หน้าแบ่ง GP — reassign)
                $stale = ZoneClaim::query()->whereIn('amp_code', $wanted)
                    ->whereNotIn('user_id', $this->holderIds())
                    ->lockForUpdate()->get();
                if ($stale->isNotEmpty()) {
                    $this->closePeriods($stale, null, true);
                    ZoneClaim::query()->whereKey($stale->modelKeys())->delete();
                }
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
            $claimed = array_values(array_intersect($wanted, $mineNow));

            $this->openPeriods((int) $user->id, $claimed, now());

            // ผู้สมัครที่สอบผ่านครบแล้ว: จองเขตแรก = เริ่มจับเวลาทำผลงาน
            if ($claimed !== []) {
                app(ZoneManagerQualification::class)->startTrialIfReady((int) $user->id);
            }

            return [
                'claimed' => $claimed,
                'taken' => array_values(array_diff($wanted, $mineNow)),
                'limited' => $limited,
                'cooling' => $cooling,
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
            $claims = ZoneClaim::query()->where('user_id', $user->id)->whereIn('amp_code', $codes)->lockForUpdate()->get();
            if ($claims->isEmpty()) {
                return [];
            }

            // ยกเลิกเองก็ติดเวลารอ ไม่งั้นยกเลิกแล้วจองใหม่ทันทีเพื่อหนีวันกำหนดได้
            $this->closePeriods($claims, null, true);
            ZoneClaim::query()->whereKey($claims->modelKeys())->delete();

            return $claims->pluck('amp_code')->all();
        });
    }

    /**
     * ปล่อยเขตคืนจากคนที่ผ่านเกณฑ์ผู้จัดการเขตไม่ทันกำหนด (เจ้าของสั่ง 2026-12-30)
     *
     * คนที่อนุมัติแล้วและคนที่ครบทุกข้อแล้วไม่ถูกแตะ · หมุดออฟฟิศเอาออกด้วยเมื่อไม่เหลือเขต
     *
     * @param  array<int, int>|null  $userIds  null = ทุกคนที่ถือเขต
     * @return array<int, array<int, string>> user_id => รหัสอำเภอที่ปล่อย (dry-run = ที่จะปล่อย)
     */
    public function releaseOverdue(?array $userIds = null, bool $dryRun = false): array
    {
        if (! ZoneManagerQualification::enabled()) {
            return [];
        }

        $holders = ZoneClaim::query()->whereNotIn('user_id', $this->approvedIds())
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds))
            ->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        $released = [];
        foreach (app(ZoneManagerQualification::class)->overdue($holders) as $userId => $cutoff) {
            $codes = DB::transaction(function () use ($userId, $cutoff, $dryRun) {
                $claims = ZoneClaim::query()->where('user_id', $userId)
                    ->where(fn ($q) => $q->whereNull('created_at')->orWhere('created_at', '<=', $cutoff))
                    ->lockForUpdate()->get();
                if ($dryRun || $claims->isEmpty()) {
                    return $claims->pluck('amp_code')->all();
                }

                $this->closePeriods($claims, null, true);
                ZoneClaim::query()->whereKey($claims->modelKeys())->delete();
                if (! ZoneClaim::query()->where('user_id', $userId)->exists()) {
                    ZoneManagerProfile::query()->where('user_id', $userId)->update(['office_lat' => null, 'office_lng' => null]);
                }

                return $claims->pluck('amp_code')->all();
            });
            if ($codes === []) {
                continue;
            }

            $released[$userId] = $codes;
            if (! $dryRun) {
                Log::info('ZoneMap: released overdue zones', ['user_id' => $userId, 'amp_codes' => $codes]);
                $this->notifyOwner($userId, '🗺️ เขตของคุณถูกปล่อยคืนแล้ว', 'หมดเวลาแล้วยังไม่ผ่านเกณฑ์ผู้จัดการเขต ระบบจึงปล่อย '.$this->amphoeSummary($codes)
                    .' ให้คนอื่นจองได้ '.$this->rebookNote().' ผลเรียนและผลสอบของคุณยังอยู่ ถ้ายังอยากเป็นผู้จัดการเขต เริ่มใหม่ได้ที่หน้าคุณสมบัติผู้จัดการเขต', 'user.zone-map.qualification', 'ดูคุณสมบัติ');
            }
        }

        return $released;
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
     * @return array{claimed: array<int, string>, taken: array<int, string>, limited: array<int, string>, cooling: array<int, string>}
     */
    public function claimFor(User $actor, User $target, array $codes, ?string $ip = null): array
    {
        // ด่านสุดท้าย (controller เช็คและตอบข้อความให้แล้ว)
        if (! $actor->isSuperAdmin() || ! $this->canClaim($target)) {
            return ['claimed' => [], 'taken' => [], 'limited' => [], 'cooling' => []];
        }

        $result = DB::transaction(function () use ($target, $codes) {
            $profile = ZoneManagerProfile::query()->firstOrCreate(['user_id' => $target->id], [
                'display_name' => mb_substr(trim(strip_tags((string) $target->name)) ?: 'สมาชิก', 0, 80),
                'color' => self::defaultColor($target->id),
            ]);

            $result = $this->claim($target, $codes, true);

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
            $match = ZoneClaim::query()->whereIn('amp_code', $codes)->lockForUpdate()->get(['id', 'user_id', 'amp_code', 'created_at'])
                ->filter(fn (ZoneClaim $c) => (int) $owners[$c->amp_code] === (int) $c->user_id);
            // ปิดช่วงดูแลเขตด้วย ไม่งั้นคนที่ถูกยกเลิกยังได้ส่วนแบ่งกองคีย์แมนของออเดอร์ใหม่ในเขตนั้น
            $this->closePeriods($match, null, true);
            ZoneClaim::query()->whereIn('id', $match->pluck('id')->all())->delete();

            return $match->values();
        });

        foreach ($rows->groupBy('user_id') as $ownerId => $mine) {
            $list = $mine->pluck('amp_code')->all();
            $where = $this->amphoeSummary($list);
            $name = User::query()->whereKey($ownerId)->value('name') ?: 'สมาชิก #'.$ownerId;
            $this->recordAdminAction($actor, (int) $ownerId, 'zone.claims_released', 'ยกเลิกการจองเขตของ '.$name.': '.$where, ['old_values' => ['amp_codes' => $list]], $ip);
            $this->notifyClaimChange($actor, (int) $ownerId, '🗺️ การจองเขตของคุณถูกยกเลิก', 'ผู้ดูแลระบบยกเลิกการจอง '.$where.' '.$this->rebookNote());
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
        if ($ownerId !== (int) $actor->id) {
            $this->notifyOwner($ownerId, $title, $body);
        }
    }

    /**
     * แจ้งเจ้าของเขต (กระดิ่งเว็บ + แอป · ไม่ใช้ LINE push) — แจ้งไม่ได้ต้องไม่ทำให้งานหลักล้ม
     */
    private function notifyOwner(int $ownerId, string $title, string $body, string $route = 'user.zone-map.index', string $button = 'เปิดแผนที่เขต'): void
    {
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
                route($route),
                $button,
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
     * อำเภอที่คนนี้เพิ่งยกเลิกหรือถูกปลด และยังจองซ้ำไม่ได้
     *
     * @return array<int|string, \Illuminate\Support\Carbon> amp_code => จองได้อีกครั้งหลังเวลานี้
     */
    public function coolingAreas(int $userId): array
    {
        return ZoneClaimPeriod::query()->where('user_id', $userId)->where('rebook_after', '>', now())
            ->orderBy('rebook_after')->get(['amp_code', 'rebook_after'])
            ->mapWithKeys(fn (ZoneClaimPeriod $p) => [$p->amp_code => $p->rebook_after])->all();
    }

    /**
     * ข้อความบอกว่าอำเภอที่เพิ่งถูกปลดจองได้อีกเมื่อไร (เว็บและแอปใช้ข้อความเดียวกัน)
     *
     * @param  array<int, string>  $codes  ค่า cooling จาก claim()
     */
    public function coolingText(int $userId, array $codes): string
    {
        $until = collect($this->coolingAreas($userId))->only($codes)->max() ?? now();

        return $this->amphoeSummary($codes).' เพิ่งถูกปล่อยคืนจากคุณ จองได้อีกครั้งหลัง'.self::timeText($until);
    }

    /**
     * ปักหมุดออฟฟิศกลับในอำเภอที่เพิ่งถูกปลดไม่ได้ · null = ปักได้ (แก้รายละเอียดของหมุดเดิมที่ตำแหน่งเดิมได้เสมอ)
     */
    public function officeDeniedText(ZoneManagerProfile $profile, float $lat, float $lng): ?string
    {
        $cooling = $this->coolingAreas((int) $profile->user_id);
        $moved = ! $profile->hasOffice() || abs((float) $profile->office_lat - $lat) > 0.000001 || abs((float) $profile->office_lng - $lng) > 0.000001;
        if ($cooling === [] || ! $moved) {
            return null;
        }

        $code = app(ThaiAmphoeLocator::class)->fromPoint($lat, $lng);
        // แอดมินจองคืนให้แล้ว = ถือเขตนี้อยู่ ปักได้
        if ($code === null || ! isset($cooling[$code]) || ZoneClaim::query()->where('user_id', $profile->user_id)->where('amp_code', $code)->exists()) {
            return null;
        }

        return 'ปักหมุดออฟฟิศใน '.$this->amphoeSummary([$code]).' ยังไม่ได้ เขตนี้เพิ่งถูกปล่อยคืนจากคุณ ปักได้อีกครั้งหลัง'.self::timeText($cooling[$code]);
    }

    /**
     * ต่อท้ายข้อความหลังยกเลิกหรือปลดเขต: คนเดิมจองซ้ำได้เมื่อไร
     */
    public function rebookNote(): string
    {
        return 'คุณจองอำเภอเดิมได้อีกครั้งหลัง'.self::timeText(now()->addHours(self::REBOOK_HOURS));
    }

    private static function timeText(\DateTimeInterface $at): string
    {
        return 'วันที่ '.ZoneManagerAppointment::thaiDate($at).' เวลา '.$at->format('H:i').' น.';
    }

    /**
     * ปิดช่วงดูแลเขตของการจองที่กำลังจะถูกลบ (เรียกก่อนลบ ใน transaction เดียวกัน)
     *
     * การจองที่ไม่มีช่วงเปิดอยู่ (จองก่อนมีตารางนี้/ถูกใส่ตรง) → บันทึกช่วงย้อนหลังจากวันที่จองให้ ไม่ให้ประวัติหาย
     *
     * @param  \Illuminate\Support\Collection<int, ZoneClaim>  $claims
     * @param  bool  $released  เขตหลุดจากคนนี้จริง (ยกเลิกเอง/ระบบ/แอดมิน) → จำไอดีไว้ จองอำเภอนี้ซ้ำไม่ได้ REBOOK_HOURS ชั่วโมง · false = แค่เปลี่ยนช่วงนับ ยังถือเขตอยู่
     */
    private function closePeriods(\Illuminate\Support\Collection $claims, ?\DateTimeInterface $now = null, bool $released = false): void
    {
        $now ??= now();
        $rebookAfter = $released ? \Illuminate\Support\Carbon::instance($now)->copy()->addHours(self::REBOOK_HOURS) : null;
        foreach ($claims as $claim) {
            $closed = ZoneClaimPeriod::query()
                ->where('amp_code', $claim->amp_code)
                ->where('user_id', $claim->user_id)
                ->whereNull('ended_at')
                ->update(['ended_at' => $now, 'rebook_after' => $rebookAfter, 'updated_at' => $now]);

            if ($closed === 0) {
                ZoneClaimPeriod::create([
                    'amp_code' => $claim->amp_code,
                    'user_id' => $claim->user_id,
                    'started_at' => $claim->created_at ?? $now,
                    'ended_at' => $now,
                    'rebook_after' => $rebookAfter,
                ]);
            }
        }
    }

    /**
     * เริ่มนับช่วงที่ดูแลเขต — ส่วนแบ่งกองคีย์แมนดูว่าใครดูแล ณ วันที่สั่งซื้อ (responsibleAt)
     *
     * @param  array<int, string>  $codes
     */
    private function openPeriods(int $userId, array $codes, \DateTimeInterface $now): void
    {
        if ($codes === []) {
            return;
        }

        ZoneClaimPeriod::query()->insert(array_map(fn ($c) => [
            'amp_code' => $c,
            'user_id' => $userId,
            'started_at' => $now,
            'ended_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $codes));
    }

    /**
     * รายชื่อที่อนุมัติเปลี่ยน → เวลาดูแลเขตเริ่มนับจากวันที่ได้รับอนุมัติ (เรียกใน transaction ที่บันทึกรายชื่อ)
     *
     * เจ้าของสั่ง 2026-12-23: คนที่จองเขตไว้เฉย ๆ ไม่มีสิทธิ์ในกองคีย์แมน ต้องถูกตั้งเป็นคีย์แมนก่อน
     *  - เพิ่งได้รับอนุมัติ: ช่วงที่จองค้างไว้เริ่มนับใหม่ตั้งแต่ตอนนี้ → ออเดอร์ก่อนวันอนุมัติเข้ากระเป๋ากลาง
     *  - ถูกถอดจากรายชื่อ: ปิดช่วงที่ได้รับอนุมัติไว้ แล้วเปิดช่วงใหม่ของการจองที่ค้างอยู่
     *    → ได้รับอนุมัติอีกครั้งเมื่อไร ออเดอร์ในช่วงแรกยังเป็นของคนเดิม ส่วนช่วงที่ถูกถอดไม่นับ
     *
     * @param  array<int, int>  $before  ไอดีที่อนุมัติก่อนบันทึก (คีย์แมน GP + ผู้จัดการเขต)
     * @param  array<int, int>  $after  ไอดีที่อนุมัติหลังบันทึก
     */
    public function approvalChanged(array $before, array $after): void
    {
        $this->keymen = null;
        $now = now();
        $approved = array_values(array_diff($after, $before));
        $changed = array_merge($approved, array_values(array_diff($before, $after)));
        if ($changed === []) {
            return;
        }

        foreach (ZoneClaim::query()->whereIn('user_id', $changed)->orderBy('id')->lockForUpdate()->get()->groupBy('user_id') as $userId => $claims) {
            $codes = $claims->pluck('amp_code')->all();

            if (in_array((int) $userId, $approved, true)) {
                // ลบช่วงที่ค้างตอนยังไม่อนุมัติ แล้วเริ่มใหม่ (รวมการจองเก่าที่ไม่มีช่วงบันทึกไว้)
                ZoneClaimPeriod::query()->where('user_id', $userId)->whereIn('amp_code', $codes)->whereNull('ended_at')->delete();
            } else {
                $this->closePeriods($claims, $now);
            }
            $this->openPeriods((int) $userId, $codes, $now);
        }
    }

    /**
     * เขตที่คนยังไม่ได้รับอนุมัติจองไว้ แยกตามคนที่ถือ (มากสุดก่อน)
     *
     * เปิดให้ทุกคนจองได้ → คนที่ไม่อยู่ในรายชื่อจองไว้ได้ แต่ส่วนแบ่งกองคีย์แมนของเขตนั้นเข้ากระเป๋ากลาง
     * และคนที่อนุมัติแล้วจองทับไม่ได้ — ไม่ยึดให้อัตโนมัติ แอดมินเป็นคนตัดสิน (reassign)
     *
     * @return array<int, array{user_id: int, name: string, count: int, areas: array<int, array{code: string, label: string}>}>
     */
    public function unapprovedHoldings(): array
    {
        $claims = ZoneClaim::query()->whereNotIn('user_id', $this->approvedIds())->orderBy('amp_code')->get(['user_id', 'amp_code']);
        if ($claims->isEmpty()) {
            return [];
        }

        $index = $this->amphoeIndex();
        $ids = $claims->pluck('user_id')->unique()->all();
        $profiles = ZoneManagerProfile::query()->whereIn('user_id', $ids)->pluck('display_name', 'user_id');
        $names = User::query()->whereIn('id', $ids)->pluck('name', 'id');

        return $claims->groupBy('user_id')->map(fn ($rows, $userId) => [
            'user_id' => (int) $userId,
            'name' => (string) ($names[$userId] ?? $profiles[$userId] ?? 'สมาชิก'),
            'count' => $rows->count(),
            'areas' => $rows->map(fn (ZoneClaim $c) => [
                'code' => (string) $c->amp_code,
                'label' => isset($index[$c->amp_code]) ? $index[$c->amp_code][0].' · '.$index[$c->amp_code][2] : 'เขต '.$c->amp_code,
            ])->values()->all(),
        ])->sortByDesc('count')->values()->all();
    }

    /**
     * แอดมินย้ายเขตจากคนที่ยังไม่ได้รับอนุมัติให้คนที่อนุมัติแล้ว หรือปล่อยเขตให้ว่าง
     *
     * - ปิดช่วงดูแลของคนเดิมและเปิดช่วงของคนใหม่ ณ เวลาเดียวกัน ใน transaction เดียว — ออเดอร์ก่อนหน้านี้ยังเป็นของช่วงเดิม
     * - กดซ้ำ/สองแอดมินกดพร้อมกัน: คนที่สองไม่เจอเขตที่คนเดิมถืออยู่แล้ว → คืนรายการว่าง ไม่เปิดช่วงซ้ำ
     * - ไม่ใช้เพดาน MAX_CLAIMS_PER_USER (เพดานกันสมาชิกจองกวาดเอง — ตรงนี้แอดมินตั้งใจมอบให้)
     *
     * @param  array<int, string>  $codes  รหัสอำเภอที่เลือก
     * @param  User|null  $to  null = ปล่อยเขต
     * @return array<int, string> รหัสอำเภอที่ย้าย/ปล่อยได้จริง
     *
     * @throws \InvalidArgumentException คนเดิมได้รับอนุมัติแล้ว หรือคนใหม่ยังไม่ได้รับอนุมัติ
     */
    public function reassign(int $fromUserId, array $codes, ?User $to): array
    {
        $codes = array_values(array_unique(array_filter($codes, 'is_string')));
        if ($codes === []) {
            return [];
        }
        if ($this->isApproved($fromUserId)) {
            throw new \InvalidArgumentException('ผู้ถือเขตคนนี้ได้รับอนุมัติแล้ว ย้ายหรือปล่อยเขตแทนไม่ได้');
        }
        if ($to && ! $this->isApproved($to)) {
            throw new \InvalidArgumentException('ผู้รับเขตต้องอยู่ในรายชื่อคีย์แมนหรือผู้จัดการเขต');
        }

        return DB::transaction(function () use ($fromUserId, $codes, $to) {
            if ($to) {
                // แผนที่แสดงเจ้าของเขตจากโปรไฟล์ → คนที่ยังไม่เคยลงชื่อได้โปรไฟล์ตั้งต้น (แก้เองได้ทีหลัง)
                ZoneManagerProfile::query()->insertOrIgnore([
                    'user_id' => $to->id,
                    'display_name' => mb_substr(trim((string) $to->name) ?: 'ผู้จัดการเขต', 0, 80),
                    'color' => self::defaultColor((int) $to->id),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                // เรียงคิวกับการจองของผู้รับเอง (ล็อกตัวเดียวกับ claim)
                ZoneManagerProfile::query()->where('user_id', $to->id)->lockForUpdate()->first();
            }

            $claims = ZoneClaim::query()->where('user_id', $fromUserId)->whereIn('amp_code', $codes)->orderBy('id')->lockForUpdate()->get();
            if ($claims->isEmpty()) {
                return [];
            }

            $now = now();
            $this->closePeriods($claims, $now, true);

            if ($to) {
                // created_at = วันที่คนนี้เริ่มถือเขต
                ZoneClaim::query()->whereKey($claims->modelKeys())->update(['user_id' => $to->id, 'created_at' => $now, 'updated_at' => $now]);
                $this->openPeriods((int) $to->id, $claims->pluck('amp_code')->all(), $now);
            } else {
                ZoneClaim::query()->whereKey($claims->modelKeys())->delete();
            }

            return $claims->pluck('amp_code')->all();
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * ใครดูแลอำเภอนี้อยู่ ณ เวลานั้น (null = ไม่มีคนดูแลตอนนั้น)
     *
     * ใช้กับส่วนแบ่ง GP กองคีย์แมน: เงินแบ่งหลังสั่งซื้อหลายวัน คนที่มาจองเขตทีหลังต้องไม่ได้เงินของออเดอร์ก่อนหน้า
     * ยังไม่ดูว่าแอดมินอนุมัติแล้วหรือยัง — ผู้เรียกเช็คเอง (OrderZoneService)
     */
    public function responsibleAt(string $ampCode, \DateTimeInterface $at): ?int
    {
        $userId = ZoneClaimPeriod::query()
            ->where('amp_code', $ampCode)
            ->where('started_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $at))
            ->orderByDesc('started_at')->orderByDesc('id')
            ->value('user_id');

        // อำเภอที่ไม่มีประวัติเลย → ใช้การจองปัจจุบัน ถ้าจองไว้ก่อนสั่งซื้อ
        if ($userId === null && ! ZoneClaimPeriod::query()->where('amp_code', $ampCode)->exists()) {
            $userId = ZoneClaim::query()->where('amp_code', $ampCode)->where('created_at', '<=', $at)->value('user_id');
        }

        return $userId !== null ? (int) $userId : null;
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

        // ฝ่ายใดฝ่ายหนึ่งบล็อกไว้ = คุยกันไม่ได้ (ไม่บอกว่าใครบล็อก)
        if (app(PartyBlockService::class)->isBlockedEitherWay((int) $me->id, PartyCatalog::ROLE_BUYER, $otherId, PartyCatalog::ROLE_BUYER)) {
            return 'ส่งข้อความหาคนนี้ไม่ได้';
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
            Log::warning('ZoneMap: notify new chat message failed', ['message_id' => $message->id, 'error' => SafeLog::withoutUserData($e)]);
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

        // ผู้จัดการเขต (คนที่อนุมัติแล้ว) ใช้ชื่อ/รูปบนแผนที่ · คนทั่วไปที่ทักมาใช้ชื่อ/รูปบัญชี
        $ids = $this->openToAll() ? array_keys($rows) : array_values(array_intersect(array_keys($rows), $this->holderIds()));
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
