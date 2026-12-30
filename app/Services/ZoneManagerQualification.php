<?php

namespace App\Services;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\Setting;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerCandidate;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ✅ คุณสมบัติของผู้จัดการเขต (เจ้าของสั่ง 2026-12-30)
 *
 * 0. กดเข้ารับการสอบเป็นผู้จัดการเขต (ZoneManagerCandidate) — ไม่กดไม่บันทึกผล
 * 1. เรียนจบทุกบทของหลักสูตรที่ต้องรู้
 * 2. สอบผ่านทุกหลักสูตรที่ต้องรู้ → ได้สิทธิ์จองเขต
 * 3. จองเขตแรกแล้วเริ่มจับเวลา: บิลที่สั่งภายในเวลา ในอำเภอที่จองไว้ และแบ่งปันผลแล้ว ต้องครบจำนวน
 *
 * บังคับตอนเพิ่มผู้จัดการเขตคนใหม่ (หน้าแบ่ง GP) และตอนออกหนังสือแต่งตั้ง
 * คนที่อยู่ในรายชื่ออยู่แล้วไม่หลุด และหนังสือที่ออกไปแล้วไม่ถูกแตะ
 */
class ZoneManagerQualification
{
    public const KEY_ENABLED = 'zone_map.qualification_enabled';

    public const KEY_COURSE_IDS = 'zone_map.qualification_course_ids';

    public const KEY_MIN_BILLS = 'zone_map.qualification_min_bills';

    public const KEY_TRIAL_DAYS = 'zone_map.qualification_trial_days';

    public const DEFAULT_MIN_BILLS = 10;

    /** เวลาทำผลงาน (วัน) นับจากวันที่จองเขตแรกหลังสอบผ่าน */
    public const DEFAULT_TRIAL_DAYS = 60;

    /** ยังไม่กดเข้ารับการสอบ */
    public const NOT_APPLIED = 'not_applied';

    /** กำลังเรียน/สอบ — ยังจองเขตไม่ได้ */
    public const STUDYING = 'studying';

    /** สอบผ่านครบ จองเขตได้ — ยังไม่เริ่มจับเวลา */
    public const BOOKING = 'booking';

    /** กำลังทำผลงานในเวลา */
    public const TRIAL = 'trial';

    /** หมดเวลา บิลไม่ครบ */
    public const EXPIRED = 'expired';

    /** ครบทุกข้อ รอทีมงานอนุมัติ */
    public const PASSED = 'passed';

    /**
     * หลักสูตรที่ต้องรู้เมื่อแอดมินยังไม่เคยเลือกเอง (seed_key):
     * ภาพรวมธุรกิจและที่มาของเงิน · ระบบพาร์ทเนอร์ · งานนักธุรกิจและผู้จัดการเขต · กติการ้านค้า · จริยธรรม · แก้ปัญหาหน้างาน
     */
    public const DEFAULT_COURSES = ['path-heart', 'partner-basics', 'business-pro', 'seller-rules', 'ethics-pro', 'system-pro'];

    public static function enabled(): bool
    {
        return filter_var(Setting::get(self::KEY_ENABLED, true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function minBills(): int
    {
        return max(0, (int) Setting::get(self::KEY_MIN_BILLS, self::DEFAULT_MIN_BILLS));
    }

    public static function trialDays(): int
    {
        return max(1, (int) Setting::get(self::KEY_TRIAL_DAYS, self::DEFAULT_TRIAL_DAYS));
    }

    /**
     * กดเข้ารับการสอบเป็นผู้จัดการเขต (กดซ้ำได้ ไม่เริ่มใหม่)
     */
    public function apply(int $userId): ZoneManagerCandidate
    {
        $candidate = ZoneManagerCandidate::query()->createOrFirst(['user_id' => $userId], ['applied_at' => now(), 'round' => 1]);
        // เคยสอบผ่านครบและถือเขตอยู่แล้ว → เริ่มจับเวลาเลย
        $this->startTrialIfReady($userId);

        return $candidate->refresh();
    }

    /**
     * เริ่มจับเวลาทำผลงาน เมื่อสอบผ่านครบและมีเขตแล้ว (เริ่มไปแล้วไม่เริ่มซ้ำ)
     *
     * เรียกหลังจองเขต · หลังจบหลักสูตร · ตอนเปิดหน้าคุณสมบัติ
     */
    public function startTrialIfReady(int $userId): void
    {
        if (! self::enabled()
            || ! ZoneManagerCandidate::query()->where('user_id', $userId)->whereNull('trial_started_at')->exists()
            || ! ZoneClaim::query()->where('user_id', $userId)->exists()
            || $this->for($userId)['status'] !== self::BOOKING) {
            return;
        }

        // whereNull ซ้ำ: สองคำขอพร้อมกันไม่ทำให้เวลาเลื่อน
        ZoneManagerCandidate::query()->where('user_id', $userId)->whereNull('trial_started_at')
            ->update(['trial_started_at' => now(), 'trial_ends_at' => now()->addDays(self::trialDays())]);
    }

    /**
     * เริ่มทำผลงานรอบใหม่หลังหมดเวลา — บิลรอบก่อนไม่นับ
     *
     * @return bool false = ยังไม่หมดเวลา หรือครบแล้ว
     */
    public function restart(int $userId): bool
    {
        if ($this->for($userId)['status'] !== self::EXPIRED) {
            return false;
        }

        $restarted = ZoneManagerCandidate::query()->where('user_id', $userId)->where('trial_ends_at', '<', now())
            ->update(['trial_started_at' => null, 'trial_ends_at' => null, 'round' => DB::raw('round + 1')]) === 1;
        $this->startTrialIfReady($userId);

        return $restarted;
    }

    /**
     * ผู้สมัครคนนี้มีสิทธิ์จองเขตแล้วหรือยัง (สอบผ่านครบ และรอบทำผลงานยังไม่หมดเวลา)
     */
    public function mayBook(int $userId): bool
    {
        return $this->isCandidate($userId)
            && in_array($this->for($userId)['status'], [self::BOOKING, self::TRIAL, self::PASSED], true);
    }

    public function isCandidate(int $userId): bool
    {
        return ZoneManagerCandidate::query()->where('user_id', $userId)->exists();
    }

    /**
     * ทำไมยังจองเขตไม่ได้ (ใช้กับคนที่ mayBook = false)
     */
    public function bookingDeniedText(int $userId): string
    {
        return match ($this->for($userId)['status']) {
            self::NOT_APPLIED => 'ยังจองเขตไม่ได้ กดเข้ารับการสอบเป็นผู้จัดการเขตก่อน สอบผ่านครบแล้วจึงจองได้',
            self::EXPIRED => 'หมดเวลาทำผลงานรอบนี้แล้ว จองเขตเพิ่มไม่ได้ กดเริ่มรอบใหม่ที่หน้าคุณสมบัติผู้จัดการเขต',
            default => 'ยังจองเขตไม่ได้ ต้องเรียนจบและสอบผ่านให้ครบทุกหลักสูตรก่อน ดูว่าขาดอะไรที่หน้าคุณสมบัติผู้จัดการเขต',
        };
    }

    /**
     * หลักสูตรที่เลือกเป็นเกณฑ์ได้: เปิดอยู่ มีบทเรียน และมีข้อสอบท้ายหลักสูตร
     *
     * @return Collection<int, ClassroomCourse>
     */
    public function selectableCourses(): Collection
    {
        return ClassroomCourse::query()->active()
            ->whereHas('lessons', fn ($q) => $q->where('is_active', true))
            ->whereHas('examQuestions', fn ($q) => $q->where('is_active', true))
            ->ordered()->get();
    }

    /**
     * หลักสูตรที่ต้องผ่านตอนนี้ — หลักสูตรที่ถูกปิดหรือสอบไม่ได้แล้วไม่นับ (ไม่งั้นไม่มีใครผ่านได้)
     *
     * @return Collection<int, ClassroomCourse>
     */
    public function requiredCourses(): Collection
    {
        $ids = Setting::get(self::KEY_COURSE_IDS);
        $courses = $this->selectableCourses();

        if (is_array($ids)) {
            return $courses->whereIn('id', array_map('intval', $ids))->values();
        }

        return $courses->whereIn('seed_key', self::DEFAULT_COURSES)
            ->sortBy(fn (ClassroomCourse $c) => array_search($c->seed_key, self::DEFAULT_COURSES, true))->values();
    }

    /**
     * ผลตรวจของคนเดียว
     *
     * @return array{passed: bool, status: string, started_at: ?\Illuminate\Support\Carbon, ends_at: ?\Illuminate\Support\Carbon, round: int, courses: list<array{id: int, title: string, learned: bool, examined: bool}>, learned: int, examined: int, bills: int, min_bills: int, missing: list<string>}
     */
    public function for(int $userId): array
    {
        return $this->evaluate([$userId])[$userId];
    }

    /**
     * ผลตรวจหลายคนในครั้งเดียว (จำนวน query คงที่ ไม่ขึ้นกับจำนวนคน)
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{passed: bool, status: string, started_at: ?\Illuminate\Support\Carbon, ends_at: ?\Illuminate\Support\Carbon, round: int, courses: list<array{id: int, title: string, learned: bool, examined: bool}>, learned: int, examined: int, bills: int, min_bills: int, missing: list<string>}>
     */
    public function evaluate(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $courses = $this->requiredCourses();
        $learned = $this->learned($userIds, $courses->modelKeys());
        $examined = $this->examined($userIds, $courses->modelKeys());
        $bills = $this->billCounts($userIds);
        $candidates = ZoneManagerCandidate::query()->whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $minBills = self::minBills();

        $out = [];
        foreach ($userIds as $userId) {
            $rows = $courses->map(fn (ClassroomCourse $c) => [
                'id' => (int) $c->id,
                'title' => (string) $c->title,
                'learned' => isset($learned[$userId.':'.$c->id]),
                'examined' => isset($examined[$userId.':'.$c->id]),
            ])->values()->all();

            $unlearned = array_column(array_filter($rows, fn (array $r) => ! $r['learned']), 'title');
            $unexamined = array_column(array_filter($rows, fn (array $r) => ! $r['examined']), 'title');
            $count = $bills[$userId] ?? 0;

            $candidate = $candidates->get($userId);
            $status = match (true) {
                $candidate === null => self::NOT_APPLIED,
                $unlearned !== [] || $unexamined !== [] => self::STUDYING,
                $count >= $minBills => self::PASSED,
                $candidate->trial_started_at === null => self::BOOKING,
                $candidate->trial_ends_at->isPast() => self::EXPIRED,
                default => self::TRIAL,
            };

            $missing = [];
            if ($candidate === null) {
                $missing[] = 'ยังไม่ได้กดเข้ารับการสอบเป็นผู้จัดการเขต';
            }
            if ($unlearned !== []) {
                $missing[] = 'ยังเรียนไม่จบ '.count($unlearned).' หลักสูตร ('.implode(', ', $unlearned).')';
            }
            if ($unexamined !== []) {
                $missing[] = 'ยังสอบไม่ผ่าน '.count($unexamined).' หลักสูตร ('.implode(', ', $unexamined).')';
            }
            if ($count < $minBills) {
                $missing[] = 'บิลที่แบ่งปันผลแล้วในเขต '.number_format($count).' จาก '.number_format($minBills).' บิล'.($status === self::EXPIRED ? ' (หมดเวลาแล้ว)' : '');
            }

            $out[$userId] = [
                'passed' => $status === self::PASSED,
                'status' => $status,
                'ends_at' => $candidate?->trial_ends_at,
                'started_at' => $candidate?->trial_started_at,
                'round' => $candidate?->round ?? 1,
                'courses' => $rows,
                'learned' => count($rows) - count($unlearned),
                'examined' => count($rows) - count($unexamined),
                'bills' => $count,
                'min_bills' => $minBills,
                'missing' => $missing,
            ];
        }

        return $out;
    }

    /**
     * เรียนจบทุกบทที่เปิดอยู่ หรือเคยจบหลักสูตรแล้ว (แอดมินเพิ่มบทใหม่ทีหลังไม่ทำให้คนเก่ากลายเป็นไม่จบ)
     *
     * @param  array<int, int>  $userIds
     * @param  array<int, int>  $courseIds
     * @return array<string, true> "user:course" => true
     */
    private function learned(array $userIds, array $courseIds): array
    {
        $out = [];
        foreach (ClassroomEnrollment::query()->whereIn('user_id', $userIds)->whereIn('course_id', $courseIds)
            ->whereNotNull('completed_at')->get(['user_id', 'course_id']) as $row) {
            $out[$row->user_id.':'.$row->course_id] = true;
        }

        $courseOf = ClassroomLesson::query()->whereIn('course_id', $courseIds)->where('is_active', true)->pluck('course_id', 'id');
        $total = $courseOf->countBy();
        $done = [];
        foreach (ClassroomLessonProgress::query()->whereIn('user_id', $userIds)->whereIn('lesson_id', $courseOf->keys())
            ->whereNotNull('completed_at')->distinct()->get(['user_id', 'lesson_id']) as $row) {
            $key = $row->user_id.':'.$courseOf[$row->lesson_id];
            $done[$key] = ($done[$key] ?? 0) + 1;
            if ($done[$key] >= $total[$courseOf[$row->lesson_id]]) {
                $out[$key] = true;
            }
        }

        return $out;
    }

    /**
     * เคยสอบท้ายหลักสูตรผ่าน
     *
     * @param  array<int, int>  $userIds
     * @param  array<int, int>  $courseIds
     * @return array<string, true> "user:course" => true
     */
    private function examined(array $userIds, array $courseIds): array
    {
        $out = [];
        foreach (ClassroomAttempt::query()->whereIn('user_id', $userIds)->whereIn('course_id', $courseIds)
            ->where('passed', true)->whereNotNull('submitted_at')->distinct()->get(['user_id', 'course_id']) as $row) {
            $out[$row->user_id.':'.$row->course_id] = true;
        }

        return $out;
    }

    /**
     * จำนวนบิลที่แบ่งปันผลแล้ว ในอำเภอที่แต่ละคนจองอยู่ และสั่งภายในช่วงทำผลงาน (ยังไม่เริ่มจับเวลา = 0)
     *
     * - ดูเวลาที่สั่งซื้อ: บิลที่สั่งทันเวลาแต่แบ่งปันผลทีหลัง (ต้องรอพ้นช่วงคืนสินค้า) ยังนับให้
     * - ใช้แถวหัวของการแบ่งเงิน (ตัวเดียวกับ KeymanZoneReport) — บิลที่คืนเงินแล้วไม่นับ
     * - นับได้ก่อนได้รับอนุมัติ: แถวหัวจำอำเภอไว้เสมอ แม้ตอนนั้นส่วนแบ่งเข้ากระเป๋ากลาง
     * - ออเดอร์ที่ไรเดอร์ส่งมี 2 แถว (GP + ค่าเที่ยว) เลขออเดอร์เดียวกัน = 1 บิล
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int> user_id => จำนวนบิล
     */
    public function billCounts(array $userIds): array
    {
        $bills = $this->bills($userIds, 'gp_split_orders', 'orders', 'order_id')->selectRaw('c.user_id, o.order_number as bill')
            ->union($this->bills($userIds, 'fresh_market_gp_split_orders', 'fresh_market_orders', 'fresh_market_order_id')->selectRaw('c.user_id, o.order_number as bill'));

        // ค่าเที่ยว ค่าหิ้ว งานบริการ: เลขบิลจำไว้ในแถวจ่ายเงิน · วันที่สั่งอยู่ที่ตารางงานของแต่ละแบบ
        foreach (['trip' => 'rider_jobs', 'errand' => 'brand_errands', 'service' => 'escrow_payments'] as $type => $table) {
            $bills->union(
                $this->bills($userIds, 'rider_fee_splits', $table, 'source_id')
                    ->where('g.source_type', $type)
                    ->join('rider_fee_split_payouts as p', fn ($j) => $j->on('p.source_id', '=', 'g.source_id')->on('p.source_type', '=', 'g.source_type'))
                    ->selectRaw('c.user_id, p.order_number as bill')
            );
        }

        return DB::query()->fromSub($bills, 'b')->groupBy('user_id')
            ->selectRaw('user_id, COUNT(DISTINCT bill) as n')->pluck('n', 'user_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * การจองของคนกลุ่มนี้ × บิลที่แบ่งเงินแล้วในอำเภอนั้น
     *
     * @param  array<int, int>  $userIds
     */
    private function bills(array $userIds, string $header, string $source, string $key): Builder
    {
        return DB::table((new ZoneClaim)->getTable().' as c')
            ->join((new ZoneManagerCandidate)->getTable().' as k', 'k.user_id', '=', 'c.user_id')
            ->join($header.' as g', 'g.zone_amp_code', '=', 'c.amp_code')
            ->join($source.' as o', 'o.id', '=', 'g.'.$key)
            ->whereIn('c.user_id', $userIds)
            ->whereNotNull('g.zone_amount')
            ->whereNull('g.zone_reversed_at')
            ->whereColumn('o.created_at', '>=', 'c.created_at')
            ->whereColumn('o.created_at', '>=', 'k.trial_started_at')
            ->whereColumn('o.created_at', '<=', 'k.trial_ends_at');
    }
}
