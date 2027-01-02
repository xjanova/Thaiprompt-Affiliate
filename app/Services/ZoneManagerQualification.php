<?php

namespace App\Services;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\FreshMarketOrder;
use App\Models\Setting;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneManagerCandidate;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ✅ คุณสมบัติของผู้จัดการเขต (เจ้าของสั่ง 2026-12-30)
 *
 * 0. กดเข้ารับการสอบเป็นผู้จัดการเขต (ZoneManagerCandidate) — ไม่กดไม่บันทึกผล
 * 1. เรียนจบทุกบทของหลักสูตรที่ต้องรู้
 * 2. สอบผ่านทุกหลักสูตรที่ต้องรู้ → ได้สิทธิ์จองเขต
 * 3. บิลในอำเภอที่จองไว้ ลูกค้าจ่ายสำเร็จแล้ว ต้องครบจำนวน — นับทันทีตั้งแต่จองอำเภอนั้น ไม่รอสมัครหรือสอบผ่าน (เจ้าของสั่ง 2027-01-02)
 * 4. ต้องครบก่อนวันกำหนด (deadline) ไม่ทัน = ระบบปล่อยเขตคืนเอง (ZoneMapService::releaseOverdue)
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

    /** ต้องผ่านก่อนวันนี้ (Y-m-d, เริ่มวัน 00:00) — ค่าว่าง = ไม่มีวันกำหนด ใช้จำนวนวันต่อคน */
    public const KEY_DEADLINE = 'zone_map.qualification_deadline';

    /** เจ้าของสั่ง 2026-12-30: ต้องผ่านก่อนวันที่ 18 มกราคม 2570 */
    public const DEFAULT_DEADLINE = '2027-01-18';

    /** ส่งข้อความเตือนผู้ถือเขตก่อนหมดเวลา — ปิดไว้จนกว่าเจ้าของจะอนุมัติข้อความ */
    public const KEY_REMINDERS = 'zone_map.qualification_reminders';

    /** เวลาทำผลงาน (วัน) นับจากวันที่จองเขตแรกหลังสอบผ่าน — ใช้เมื่อไม่มีวันกำหนด หรือพ้นวันกำหนดแล้ว */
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

    public static function remindersOn(): bool
    {
        return self::enabled() && filter_var(Setting::get(self::KEY_REMINDERS, false), FILTER_VALIDATE_BOOLEAN);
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
     * วันกำหนดที่ตั้งไว้ (อาจผ่านไปแล้ว) · null = ไม่มีวันกำหนด
     */
    public static function deadline(): ?Carbon
    {
        $date = (string) Setting::get(self::KEY_DEADLINE, self::DEFAULT_DEADLINE);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? Carbon::parse($date)->startOfDay() : null;
    }

    /**
     * วันกำหนดที่ยังมาไม่ถึง · null = ไม่มี หรือพ้นไปแล้ว
     */
    public static function upcomingDeadline(): ?Carbon
    {
        $deadline = self::deadline();

        return $deadline?->isFuture() ? $deadline : null;
    }

    /**
     * เวลาทำผลงานเป็นข้อความ เช่น "ก่อนวันที่ 18 มกราคม พ.ศ. 2570" หรือ "ภายใน 60 วัน นับจากวันที่จองเขตแรกหลังสอบผ่าน"
     */
    public static function periodText(): string
    {
        $deadline = self::upcomingDeadline();

        return $deadline ? 'ก่อนวันที่ '.ZoneManagerAppointment::thaiDate($deadline)
            : 'ภายใน '.number_format(self::trialDays()).' วัน นับจากวันที่จองเขตแรกหลังสอบผ่าน';
    }

    /**
     * เวลาหมดรอบของคนที่เริ่มจับเวลาตอน $start
     */
    private static function trialEnd(Carbon $start): Carbon
    {
        return self::upcomingDeadline()?->subSecond() ?? $start->copy()->addDays(self::trialDays());
    }

    /**
     * แอดมินเปลี่ยนวันกำหนด → รอบที่จับเวลาอยู่ใช้วันใหม่ด้วย (รอบที่หมดเวลาไปแล้วไม่แตะ)
     */
    public function applyDeadlineToRunningTrials(): void
    {
        foreach (ZoneManagerCandidate::query()->whereNotNull('trial_started_at')->where('trial_ends_at', '>', now())->get() as $candidate) {
            $end = self::trialEnd($candidate->trial_started_at);
            // ยกเลิกวันกำหนดแล้วจำนวนวันของคนนี้หมดไปก่อน → คงวันเดิม ไม่ตัดเวลาทันที
            if ($end->isFuture()) {
                $candidate->update(['trial_ends_at' => $end]);
            }
        }
    }

    /**
     * จำไว้ว่าใครครบทุกข้อแล้ว — ระหว่างรออนุมัติ ถ้าเกณฑ์เข้มขึ้น เขตยังไม่ถูกปล่อย (คืนเงินจนบิลต่ำกว่าเกณฑ์ตอนที่ผ่าน = ไม่คุ้มครองแล้ว)
     */
    public function markPassed(): void
    {
        if (! self::enabled()) {
            return;
        }

        ZoneManagerCandidate::query()->whereNotNull('trial_started_at')->whereNull('passed_at')
            ->chunkById(200, function ($candidates) {
                $passed = array_keys(array_filter($this->evaluate($candidates->pluck('user_id')->all()), fn (array $c) => $c['passed']));
                ZoneManagerCandidate::query()->whereIn('user_id', $passed)->whereNull('passed_at')->update(['passed_at' => now(), 'passed_bills' => self::minBills()]);
            });
    }

    /**
     * ในกลุ่มคนที่ยังไม่ได้รับอนุมัตินี้ ใครหมดเวลาแล้วยังไม่ผ่าน
     *
     * เริ่มจับเวลาแล้ว = ดูวันหมดเวลาของรอบ · ยังไม่เริ่ม (ไม่ได้กดเข้าสอบ / สอบไม่ครบ) = ดูวันกำหนด
     *
     * @param  array<int, int>  $userIds
     * @return array<int, Carbon> user_id => ปล่อยเฉพาะเขตที่จองก่อนเวลานี้
     */
    public function overdue(array $userIds): array
    {
        if (! self::enabled() || $userIds === []) {
            return [];
        }

        return array_map(
            fn (array $row) => $row['cutoff'],
            $this->unqualified($userIds, fn (Carbon $cutoff) => $cutoff->lte(now()))
        );
    }

    /**
     * ในกลุ่มคนที่ยังไม่ได้รับอนุมัตินี้ ใครยังไม่ผ่านแต่ยังมีเวลาเหลือ (ใช้เตือนก่อนปล่อยเขต)
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{cutoff: Carbon, check: array<string, mixed>}>
     */
    public function upcoming(array $userIds): array
    {
        return self::enabled() && $userIds !== [] ? $this->unqualified($userIds, fn (Carbon $cutoff) => $cutoff->isFuture()) : [];
    }

    /**
     * คนที่ยังไม่ผ่าน พร้อมเวลาที่เขตจะถูกปล่อย — การเตือนกับการปล่อยเขตใช้เงื่อนไขเดียวกันที่นี่
     *
     * @param  array<int, int>  $userIds
     * @param  \Closure(Carbon): bool  $when
     * @return array<int, array{cutoff: Carbon, check: array<string, mixed>}>
     */
    private function unqualified(array $userIds, \Closure $when): array
    {
        $deadline = self::deadline();
        $candidates = ZoneManagerCandidate::query()->whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $cutoffs = [];
        foreach ($userIds as $userId) {
            $candidate = $candidates->get($userId);
            $cutoff = $candidate?->trial_started_at !== null ? $candidate->trial_ends_at : $deadline;
            if ($cutoff !== null && $when($cutoff)) {
                $cutoffs[$userId] = $cutoff;
            }
        }

        $out = [];
        foreach ($this->evaluate(array_keys($cutoffs)) as $userId => $check) {
            $candidate = $candidates->get($userId);
            $passedBefore = $candidate?->passed_at !== null && $check['bills'] >= (int) $candidate->passed_bills;
            if (! $check['passed'] && ! $passedBefore) {
                $out[$userId] = ['cutoff' => $cutoffs[$userId], 'check' => $check];
            }
        }

        return $out;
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
            || ! ZoneManagerCandidate::query()->where('user_id', $userId)->whereNull('trial_started_at')->exists()) {
            return;
        }

        // เขตที่ค้างมาจากก่อนวันกำหนดถูกปล่อยก่อน ไม่ใช่ได้เวลาเพิ่ม
        app(ZoneMapService::class)->releaseOverdue([$userId]);
        if (! ZoneClaim::query()->where('user_id', $userId)->exists() || ! in_array($this->for($userId)['status'], [self::BOOKING, self::PASSED], true)) {
            return;
        }

        // PASSED = บิลครบก่อนสอบผ่าน ต้องมีรอบด้วย markPassed จึงคุ้มครองระหว่างรออนุมัติ
        // whereNull ซ้ำ: สองคำขอพร้อมกันไม่ทำให้เวลาเลื่อน
        ZoneManagerCandidate::query()->where('user_id', $userId)->whereNull('trial_started_at')
            ->update(['trial_started_at' => now(), 'trial_ends_at' => self::trialEnd(now())]);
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

        // เขตของรอบที่ไม่ผ่านถูกปล่อยก่อนเสมอ (กดเริ่มใหม่ก่อนงานรายชั่วโมงทำงานก็ไม่ได้เก็บเขตไว้)
        app(ZoneMapService::class)->releaseOverdue([$userId]);

        $restarted = ZoneManagerCandidate::query()->where('user_id', $userId)->where('trial_ends_at', '<', now())
            ->update(['trial_started_at' => null, 'trial_ends_at' => null, 'passed_at' => null, 'passed_bills' => null, 'round' => DB::raw('round + 1')]) === 1;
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
                $missing[] = 'บิลที่ลูกค้าจ่ายแล้วในเขต '.number_format($count).' จาก '.number_format($minBills).' บิล'.($status === self::EXPIRED ? ' (หมดเวลาแล้ว)' : '');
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
     * จำนวนบิลที่ลูกค้าจ่ายสำเร็จ ในอำเภอที่แต่ละคนจองอยู่ สั่งหลังจองอำเภอนั้นและก่อนหมดเวลา (ไม่ต้องรอสมัครหรือสอบผ่าน)
     *
     * - เจ้าของสั่ง 2026-12-30: บิลสำเร็จ = ลูกค้าจ่ายสำเร็จ ไม่ต้องรอพ้นช่วงคืนสินค้า (เงินปันผลยังแบ่งตามรอบเดิม)
     *   ออเดอร์จำอำเภอของร้านไว้ตั้งแต่ตอนสั่ง จึงนับได้แม้ร้านยังไม่เสีย GP · ยกเลิกหรือคืนเงินแล้วไม่นับ
     * - ค่าเที่ยว ค่าหิ้ว งานบริการ และร้านเคลื่อนที่ รู้อำเภอจริงตอนแบ่งเงิน จึงนับจากแถวหัวด้วย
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

        $bills->union($this->paidOrders($userIds, 'orders', 'status', ['paid'], ['cancelled', 'refunded']))
            ->union($this->paidOrders($userIds, 'fresh_market_orders', 'order_status', ['paid', 'released'], [FreshMarketOrder::STATUS_CANCELLED, FreshMarketOrder::STATUS_DELIVERY_FAILED]));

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
     * การจองของคนกลุ่มนี้ × ออเดอร์ที่ลูกค้าจ่ายสำเร็จของร้านในอำเภอนั้น
     *
     * @param  array<int, int>  $userIds
     * @param  array<int, string>  $paid  payment_status ที่ถือว่าจ่ายแล้ว
     * @param  array<int, string>  $dead  สถานะออเดอร์ที่ไม่นับ
     */
    private function paidOrders(array $userIds, string $table, string $statusColumn, array $paid, array $dead): Builder
    {
        return $this->inTrial(DB::table((new ZoneClaim)->getTable().' as c')
            ->leftJoin((new ZoneManagerCandidate)->getTable().' as k', 'k.user_id', '=', 'c.user_id')
            ->join($table.' as o', 'o.zone_amp_code', '=', 'c.amp_code')
            ->whereIn('c.user_id', $userIds)
            ->whereIn('o.payment_status', $paid)
            ->whereNotIn('o.'.$statusColumn, $dead)
            ->whereNull('o.deleted_at'))
            ->selectRaw('c.user_id, o.order_number as bill');
    }

    /**
     * สั่งหลังจองอำเภอนั้น และก่อนหมดเวลาของรอบ (ยังไม่เริ่มรอบ = ยังไม่มีวันหมดเวลา)
     *
     * รอบใหม่ไม่นับบิลรอบก่อนเอง: เขตของรอบที่ไม่ผ่านถูกปล่อย ต้องจองใหม่
     */
    private function inTrial(Builder $query): Builder
    {
        return $query->whereColumn('o.created_at', '>=', 'c.created_at')
            ->where(fn ($q) => $q->whereNull('k.trial_ends_at')->orWhereColumn('o.created_at', '<=', 'k.trial_ends_at'));
    }

    /**
     * การจองของคนกลุ่มนี้ × บิลที่แบ่งเงินแล้วในอำเภอนั้น
     *
     * @param  array<int, int>  $userIds
     */
    private function bills(array $userIds, string $header, string $source, string $key): Builder
    {
        return $this->inTrial(DB::table((new ZoneClaim)->getTable().' as c')
            ->leftJoin((new ZoneManagerCandidate)->getTable().' as k', 'k.user_id', '=', 'c.user_id')
            ->join($header.' as g', 'g.zone_amp_code', '=', 'c.amp_code')
            ->join($source.' as o', 'o.id', '=', 'g.'.$key)
            ->whereIn('c.user_id', $userIds)
            ->whereNotNull('g.zone_amount')
            ->whereNull('g.zone_reversed_at'));
    }
}
