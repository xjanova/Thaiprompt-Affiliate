<?php

namespace App\Services\Classroom;

use App\Models\ClassroomAttempt;
use App\Models\ClassroomCourse;
use App\Models\ClassroomQuestion;
use Illuminate\Support\Collection;

/**
 * 🛡️ กติกากันลอกข้อสอบ (เจ้าของสั่ง 2026-12-27)
 *
 * - สุ่มข้อให้ครบทุกหัวข้อ และเลือกข้อที่คนนี้ยังไม่เคยเจอก่อนเสมอ
 * - สอบไม่ผ่านซ้ำต้องพักนานขึ้นเรื่อย ๆ (กันสุ่มเดา) · ค่าอยู่ที่ config/classroom.php
 * - จดสัญญาณที่น่าสงสัยไว้ให้แอดมินดู — ไม่ตัดสิทธิ์ใครเอง เพราะสายเข้า/ใช้ไวไฟเดียวกันเกิดได้ตามปกติ
 */
class ExamIntegrity
{
    /** ออกจากหน้าสอบกี่ครั้งขึ้นไปจึงขึ้นป้ายให้แอดมินดู */
    public const LEAVES_TO_FLAG = 3;

    /** ตอบเร็วกว่ากี่วินาทีต่อข้อ = อ่านโจทย์ไม่ทันแน่ */
    public const FAST_SECONDS_PER_QUESTION = 3;

    public const FLAGS = [
        'left_page' => 'ออกจากหน้าสอบหลายครั้ง',
        'too_fast' => 'ตอบเร็วผิดปกติ',
        'same_network' => 'มีบัญชีอื่นสอบจากเครือข่ายเดียวกันใน 24 ชั่วโมง',
    ];

    /**
     * คนนี้กำลังทำข้อสอบค้างอยู่ไหม — น้อง Eve ใช้หยุดตอบชั่วคราว จะได้ไม่กลายเป็นคนบอกคำตอบ
     */
    public static function isTakingExam(?int $userId): bool
    {
        return $userId !== null && ClassroomAttempt::query()
            ->where('user_id', $userId)
            ->whereNull('submitted_at')
            ->where('expires_at', '>', now())
            ->exists();
    }

    /**
     * เวลาทำข้อสอบ (นาที) ตามจำนวนข้อ — พออ่านและคิด แต่ไม่พอเปิดหาทีละข้อ
     */
    public static function minutesFor(int $questions): int
    {
        $seconds = max(20, (int) config('classroom.exam.seconds_per_question', 75));

        return min(ClassroomAttempt::TTL_MINUTES, max(10, (int) ceil($questions * $seconds / 60)));
    }

    /**
     * ต้องพักกี่วินาทีก่อนสอบใหม่ หลังไม่ผ่านติดกัน $fails ครั้ง (แอดมินตั้ง 0 = ไม่ต้องพัก)
     */
    public static function cooldownSeconds(ClassroomCourse $course, int $fails): int
    {
        $base = max(0, (int) $course->retry_cooldown_seconds);
        if ($base === 0 || $fails < 1) {
            return $base;
        }

        $key = match (true) {
            in_array($course->role, ClassroomCourse::GATE_ROLES, true) => 'gate_retry_minutes',
            $course->isRoleTraining() => 'role_retry_minutes',
            default => 'general_retry_minutes',
        };
        $steps = array_values((array) config('classroom.exam.'.$key, []));
        $minutes = $steps === [] ? 0 : (int) $steps[min($fails, count($steps)) - 1];

        return max($base, $minutes * 60);
    }

    /**
     * เลือกข้อสอบ: กระจายครบทุกหัวข้อ แล้วเติมด้วยข้อที่เจอน้อยที่สุดก่อน
     *
     * @param  Collection<int, ClassroomQuestion>  $pool
     * @param  array<int, int>  $seen  {question_id: จำนวนครั้งที่คนนี้เคยได้}
     * @return Collection<int, ClassroomQuestion>
     */
    public static function pick(Collection $pool, int $count, array $seen = []): Collection
    {
        $groups = $pool->shuffle()
            ->sortBy(fn (ClassroomQuestion $q) => $seen[$q->id] ?? 0)
            ->groupBy(fn (ClassroomQuestion $q) => (string) $q->topic)
            ->shuffle()
            ->map(fn (Collection $g) => $g->values())
            ->values();

        $picked = collect();
        for ($round = 0; $picked->count() < $count && $groups->contains(fn (Collection $g) => $g->has($round)); $round++) {
            foreach ($groups as $group) {
                if ($picked->count() < $count && $group->has($round)) {
                    $picked->push($group[$round]);
                }
            }
        }

        return $picked->shuffle()->values();
    }

    /**
     * สรุปสัญญาณของการส่งครั้งนี้ (เลขที่เครื่องส่งมาเชื่อไม่ได้เต็มร้อย จึงใช้แค่ขึ้นป้าย)
     *
     * @param  array<string, mixed>  $client  {leaves, away_seconds}
     * @return array<string, mixed>
     */
    public static function report(ClassroomAttempt $attempt, array $client, ?string $ip): array
    {
        $seconds = $attempt->started_at ? max(0, now()->getTimestamp() - $attempt->started_at->getTimestamp()) : 0;
        $leaves = min(999, max(0, (int) (is_scalar($client['leaves'] ?? null) ? $client['leaves'] : 0)));
        $away = min($seconds, max(0, (int) (is_scalar($client['away_seconds'] ?? null) ? $client['away_seconds'] : 0)));
        // เก็บเป็นรหัสย่อ ไม่เก็บ IP จริง
        $network = $ip !== null && $ip !== '' ? substr(hash_hmac('sha256', $ip, (string) config('app.key')), 0, 24) : null;

        $flags = [];
        if ($leaves >= self::LEAVES_TO_FLAG) {
            $flags[] = 'left_page';
        }
        if ($seconds < $attempt->total * self::FAST_SECONDS_PER_QUESTION) {
            $flags[] = 'too_fast';
        }
        if ($network !== null && ClassroomAttempt::query()
            ->where('course_id', $attempt->course_id)
            ->where('user_id', '!=', $attempt->user_id)
            ->where('submitted_at', '>=', now()->subDay())
            ->where('integrity->network', $network)
            ->exists()) {
            $flags[] = 'same_network';
        }

        return ['seconds' => $seconds, 'leaves' => $leaves, 'away_seconds' => $away, 'network' => $network, 'flags' => $flags];
    }
}
