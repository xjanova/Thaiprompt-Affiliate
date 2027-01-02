<?php

namespace App\Services;

use App\Models\BrandErrand;
use App\Models\ClassroomAttempt;
use App\Models\ClassroomCourse;
use App\Models\ClassroomEnrollment;
use App\Models\ClassroomLesson;
use App\Models\ClassroomLessonProgress;
use App\Models\FreshMarketOrder;
use App\Models\Order;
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
 * 3. บิลในอำเภอที่จองไว้ ที่ไรเดอร์ส่งเสร็จแล้ว ต้องครบจำนวน — นับทันทีตั้งแต่จองอำเภอนั้น ไม่รอสมัครหรือสอบผ่าน (เจ้าของสั่ง 2027-01-02)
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
     * เงื่อนไขการนับบิลแบบสั้น ใช้ในข้อความแจ้งเตือน — ต้องตรงกับ billCounts()
     */
    public static function billRuleText(): string
    {
        return 'บิลที่นับ คือ ลูกค้าสั่งของจากร้านในอำเภอที่คุณจอง แล้วไรเดอร์ของไทยพร้อมนำไปส่งถึงมือลูกค้า'
            .' ถ้าไม่มีไรเดอร์ไปส่ง จะไม่นับ แม้ลูกค้าจ่ายเงินและได้ของแล้ว เช่น ลูกค้ามารับเอง ส่งพัสดุ ส่งของด่วน หรืองานบริการ'
            .' บิลต้องสั่งหลังจากคุณจองอำเภอนั้น และไม่ถูกยกเลิกหรือคืนเงิน นับตามอำเภอของร้าน ไม่ใช่ตามสายงาน';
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
                $missing[] = 'บิลที่ไรเดอร์ส่งเสร็จในเขต '.number_format($count).' จาก '.number_format($minBills).' บิล'.($status === self::EXPIRED ? ' (หมดเวลาแล้ว)' : '');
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
     * จำนวนบิลที่ไรเดอร์ส่งเสร็จแล้ว ในอำเภอที่แต่ละคนจองอยู่ สั่งหลังจองอำเภอนั้นและก่อนหมดเวลา (ไม่ต้องรอสมัครหรือสอบผ่าน)
     *
     * - เจ้าของสั่ง 2027-01-02: นับเฉพาะงานที่ไรเดอร์ส่งสำเร็จ — ลูกค้ามารับเอง ส่งพัสดุ ส่งของด่วนโดยช่าง และงานบริการ ไม่นับ
     * - 1 ออเดอร์ = 1 บิล แม้เรียกไรเดอร์ใหม่หลายงาน · ยกเลิกหรือคืนเงินแล้วไม่นับ
     * - 1 บิลอยู่อำเภอเดียว: อำเภอที่ใช้แบ่งค่าเที่ยว (ร้านเคลื่อนที่ = จุดที่ไรเดอร์รับของจริง)
     *   ยังไม่ได้แบ่ง = อำเภอของร้านที่จำไว้ตอนสั่ง · งานฝากซื้อและงานที่ไม่มีออเดอร์รู้อำเภอตอนแบ่งค่าเที่ยว
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int> user_id => จำนวนบิล
     */
    public function billCounts(array $userIds): array
    {
        $since = ZoneClaim::query()->whereIn('user_id', $userIds)->min('created_at');
        if ($since === null) {
            return [];
        }

        return DB::table((new ZoneClaim)->getTable().' as c')
            ->leftJoin((new ZoneManagerCandidate)->getTable().' as k', 'k.user_id', '=', 'c.user_id')
            ->joinSub($this->riderDeliveries((string) $since), 'o', 'o.amp_code', '=', 'c.amp_code')
            ->whereIn('c.user_id', $userIds)
            ->whereColumn('o.ordered_at', '>=', 'c.created_at')
            // ยังไม่เริ่มรอบ = ยังไม่มีวันหมดเวลา · รอบใหม่ไม่นับบิลรอบก่อนเอง: เขตของรอบที่ไม่ผ่านถูกปล่อย ต้องจองใหม่
            ->where(fn ($q) => $q->whereNull('k.trial_ends_at')->orWhereColumn('o.ordered_at', '<=', 'k.trial_ends_at'))
            ->groupBy('c.user_id')
            ->selectRaw('c.user_id, COUNT(DISTINCT o.bill) as n')->pluck('n', 'user_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * งานที่ไรเดอร์ส่งสำเร็จ พร้อมอำเภอและเวลาที่ลูกค้าสั่ง (งานสร้างหลังออเดอร์เสมอ จึงกรองด้วยวันจองเขตแรกได้)
     */
    private function riderDeliveries(string $since): Builder
    {
        return DB::table('rider_jobs as j')
            ->leftJoin('rider_fee_splits as g', fn ($q) => $q->on('g.source_id', '=', 'j.id')->where('g.source_type', 'trip'))
            ->leftJoin('orders as so', fn ($q) => $q->on('so.id', '=', 'j.source_id')->where('j.source_type', (new Order)->getMorphClass()))
            ->leftJoin('fresh_market_orders as fo', fn ($q) => $q->on('fo.id', '=', 'j.source_id')->where('j.source_type', (new FreshMarketOrder)->getMorphClass()))
            ->leftJoin('brand_errands as be', fn ($q) => $q->on('be.id', '=', 'j.source_id')->where('j.source_type', (new BrandErrand)->getMorphClass()))
            ->where('j.status', 'completed')
            ->whereNull('j.deleted_at')
            ->where('j.created_at', '>=', $since)
            ->whereNull('g.zone_reversed_at')
            ->where(fn ($q) => $q->whereNull('so.id')->orWhere(fn ($o) => $o->whereNull('so.deleted_at')
                ->where('so.payment_status', 'paid')->whereIn('so.status', ['delivered', 'completed'])))
            ->where(fn ($q) => $q->whereNull('fo.id')->orWhere(fn ($o) => $o->whereNull('fo.deleted_at')
                ->whereIn('fo.payment_status', ['paid', 'released'])
                ->whereIn('fo.order_status', [FreshMarketOrder::STATUS_DELIVERED, FreshMarketOrder::STATUS_COMPLETED])))
            ->where(fn ($q) => $q->whereNull('be.id')->orWhere('be.payment_status', '!=', 'refunded'))
            ->selectRaw("COALESCE(g.zone_amp_code, so.zone_amp_code, fo.zone_amp_code) as amp_code,
                COALESCE(so.created_at, fo.created_at, be.created_at, j.created_at) as ordered_at,
                COALESCE(CONCAT(j.source_type, '#', j.source_id), CONCAT('job#', j.id)) as bill");
    }
}
