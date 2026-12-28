<?php

namespace App\Services\Eve;

use App\Models\ClassroomCourse;
use App\Models\User;
use App\Services\Classroom\TrainingGate;
use App\Services\Eve\Concerns\FormatsForPrompt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * 🎓 กฎ "ร้านใหม่ / ไรเดอร์ใหม่ต้องสอบผ่านคอร์สก่อน" ในคำพูดของน้อง Eve
 *
 * อ่านจาก TrainingGate (ด่านจริง) ทุกครั้ง ไม่เขียนชื่อคอร์ส จำนวนข้อ หรือเกณฑ์ผ่านตายตัว
 * → แอดมินแก้คอร์ส ปิดคอร์ส หรือปิดด่าน น้อง Eve พูดตามเองภายใน 1 นาที (รวมบทสอนที่มีคีย์ training)
 */
class EveTrainingRule
{
    use FormatsForPrompt;

    public const ROLES = [ClassroomCourse::ROLE_SELLER, ClassroomCourse::ROLE_RIDER];

    /** บทสอนที่พูดถึงทั้งสองบทบาท */
    public const ANY = 'any';

    private const CACHE_SECONDS = 60;

    private const ABOUT_RIDER = '/(ไรเดอร์|(?<![a-z])rider|วิ่งงาน|วิ่งส่ง|รับงาน|ขับส่ง|คนส่ง)/iu';

    private const ABOUT_SELLER = '/(ร้าน|ผู้ขาย|คนขาย|แม่ค้า|พ่อค้า|ขายของ|ลงขาย|(อยาก|จะ|เริ่ม)ขาย|(?<![a-z])seller)/iu';

    /** ถามว่าจะเริ่มเปิดร้านหรือเป็นไรเดอร์ยังไง (ถามแค่ค่าใช้จ่าย ไม่ต้องพูดเรื่องสอบ) */
    private const STARTING = '/^(?!.*(เสียตัง|เสียเงิน|ค่าใช้จ่าย|ค่าธรรมเนียม|กี่บาท|เท่าไ|ฟรี|(?<![a-z])gp(?![a-z]))).*(เปิดร้าน|(สมัคร|ลงทะเบียน).{0,12}(ร้าน|ขาย|ไรเดอร์|(?<![a-z])rider)|(อยาก|เริ่ม|วิธี|จะ)(มี|เปิด|ลง)?(ร้าน|ขาย|วิ่งงาน|รับงาน)|เป็นไรเดอร์)/iu';

    public function __construct(private readonly TrainingGate $gate) {}

    /**
     * กฎที่ใช้อยู่ตอนนี้ของบทบาทนี้ (null = ไม่บังคับสอบ)
     *
     * @return array{course_id: int, title: string, lessons: int, questions: int, pass: int, minutes: int, cooldown: int}|null
     */
    public function rule(string $role): ?array
    {
        return Cache::remember('eve:training-rule:'.$role, self::CACHE_SECONDS, function () use ($role): array {
            $rule = $this->gate->rule($role);

            return [$rule === null ? null : ['title' => $this->safeText($rule['title'], 120)] + $rule];   // null ก็ต้องจำได้ จึงห่อเป็น array
        })[0];
    }

    /** มีกฎบังคับอยู่ไหม — อ่านไม่ได้ถือว่าไม่มี (บทสอนใช้ข้อความเดิม หน้าเว็บต้องไม่พัง) */
    public function active(string $role): bool
    {
        try {
            foreach ($role === self::ANY ? self::ROLES : [$role] as $one) {
                if ($this->rule($one) !== null) {
                    return true;
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return false;
    }

    /**
     * ข้อความนี้ถามเรื่องสอบของบทบาทไหน — ไม่บอกชัด = ทั้งสอง
     *
     * @param  array<int, string>  $topics  หัวข้อที่ EveIntentResolver อ่านไว้
     * @return array<int, string>
     */
    public function rolesIn(string $message, array $topics = []): array
    {
        $roles = [];
        if (in_array('shop', $topics, true) || in_array('store', $topics, true) || preg_match(self::ABOUT_SELLER, $message) === 1) {
            $roles[] = ClassroomCourse::ROLE_SELLER;
        }
        if (in_array('rider', $topics, true) || preg_match(self::ABOUT_RIDER, $message) === 1) {
            $roles[] = ClassroomCourse::ROLE_RIDER;
        }

        return $roles ?: self::ROLES;
    }

    /**
     * บรรทัดเดียวแนบกับความรู้เรื่องสมัครร้าน/ไรเดอร์ (ไม่บังคับ = ไม่ต้องพูดถึง)
     *
     * @return array<int, string>
     */
    public function shortLines(string $role): array
    {
        $rule = $this->rule($role);
        if ($rule === null) {
            return [];
        }

        return [$this->who($role).'ต้องเรียนและสอบผ่านคอร์ส "'.$rule['title'].'" ในห้องเรียนก่อน จึงจะ'.$this->goal($role)
            .'ได้ ต้องบอกขั้นนี้ทุกครั้งที่อธิบายวิธีสมัคร (เรียนฟรี คนที่เริ่มงานอยู่ก่อนแล้วไม่ต้องสอบ)'];
    }

    /**
     * กติกาสอบแบบเต็ม ใช้ตอนถามเรื่องสอบโดยตรง
     *
     * @param  array<int, string>  $roles
     * @return array<int, string>
     */
    public function detailLines(array $roles): array
    {
        $lines = [];
        $rules = [];
        foreach ($roles as $role) {
            $rule = $this->rule($role);
            if ($rule === null) {
                $lines[] = $this->who($role).': ตอนนี้ไม่บังคับสอบก่อน'.$this->goal($role).' (ถ้าบทเรียนไหนเขียนว่าบังคับ ให้ยึดบรรทัดนี้)';

                continue;
            }
            $rules[] = $rule;
            $lines[] = $this->who($role).': ต้องสอบผ่านคอร์ส "'.$rule['title'].'" ('.$rule['lessons'].' บท ข้อสอบ '.$rule['questions'].' ข้อ ต้องถูกอย่างน้อย '.$rule['pass'].' ข้อ) '
                .($role === ClassroomCourse::ROLE_RIDER
                    ? 'ก่อนเปิดรับงาน · สมัคร ส่งเอกสาร และยืนยันตัวตนไปพร้อมกันได้ ไม่ต้องรอสอบ'
                    : 'ร้าน e-commerce ส่งคำขอได้ก่อน แต่ยังไม่อนุมัติจนกว่าจะสอบผ่าน · ร้านตลาดไทยพร้อมสมัครและลงเมนูได้ก่อน แต่กดเปิดร้านไม่ได้จนกว่าจะสอบผ่าน');
        }
        if ($rules === []) {
            return $lines;
        }

        $minutes = $rules[0]['minutes'];
        $wait = max(array_column($rules, 'cooldown'));
        $lines[] = 'วิธีสอบ: เข้าสู่ระบบ เปิดหน้าห้องเรียนเศรษฐี เลือกคอร์สนั้น เรียนให้ครบทุกบท แล้วปุ่มสอบจึงกดได้ มีเวลาทำ '.$minutes.' นาที เรียนฟรี ทำได้ทั้งเว็บและแอป';
        $lines[] = 'สอบไม่ผ่านหรือหมดเวลา: ทบทวนแล้วสอบใหม่ได้ ไม่จำกัดจำนวนครั้ง'.($wait > 0 ? ' เว้นระหว่างครั้ง '.$this->duration($wait).' ไม่ผ่านซ้ำจะเว้นนานขึ้น' : '');
        $lines[] = 'ไม่ต้องสอบ: ร้านและไรเดอร์ที่เริ่มงานอยู่ก่อนมีกฎนี้ และคนที่เคยสอบผ่านคอร์สนั้นแล้ว · คอร์สอื่นในห้องเรียนไม่บังคับ';

        return $lines;
    }

    /**
     * คอร์สบังคับที่คนคนนี้ควรไปเรียน (null = ไม่บังคับ สอบผ่านแล้ว หรือได้รับยกเว้น)
     *
     * @return array{course_id: int, title: string, url: string, goal: string}|null
     */
    public function courseFor(?User $user, string $role): ?array
    {
        $rule = $this->rule($role);
        if ($rule === null || ! $this->gate->appliesTo($user, $role)) {
            return null;
        }

        return ['course_id' => $rule['course_id'], 'title' => $rule['title'], 'url' => route('user.classroom.course', $rule['course_id']), 'goal' => $this->goal($role)];
    }

    /**
     * อธิบายวิธีเริ่มงานแล้วลืมบอกว่าต้องสอบก่อน → เติมให้หนึ่งประโยค
     *
     * สั่งใน prompt แล้วโมเดลยังลืมได้: เว็บจริง 2026-12-27 ถามที่กดเปิดร้านตลาดไทยพร้อม ได้คำตอบว่าไม่ต้องรออนุมัติ โดยไม่พูดเรื่องสอบ
     * คนที่สอบผ่านแล้วหรือได้รับยกเว้น ไม่ต้องได้ยินเรื่องนี้ (courseFor คืน null)
     */
    public function mention(string $reply, string $message, EveIntent $intent, ?User $user): string
    {
        if (! $intent->is(EveIntent::HOWTO, EveIntent::MENU) || preg_match(self::STARTING, $message) !== 1
            || preg_match('/(?<!ตรวจ|ทด)สอบ(?!ถาม)/u', $reply) === 1) {
            return $reply;
        }

        try {
            foreach ($this->rolesIn($message, $intent->topics) as $role) {
                if ($course = $this->courseFor($user, $role)) {
                    $reply .= "\n\n".($role === ClassroomCourse::ROLE_RIDER ? 'ไรเดอร์ใหม่' : 'ร้านใหม่')
                        .'ต้องเรียนและสอบผ่านคอร์ส "'.$course['title'].'" ในห้องเรียนก่อน จึงจะ'.$course['goal'].'ได้ค่ะ';
                }
            }
        } catch (Throwable $e) {
            report($e);   // อ่านกฎไม่ได้ ต้องไม่ทำให้คำตอบหาย
        }

        return $reply;
    }

    /**
     * สถานะการสอบของเจ้าตัว (ว่าง = ไม่ติดเรื่องสอบ)
     *
     * @return array<int, string>
     */
    public function progressLines(User $user, string $role): array
    {
        $course = $this->gate->requirementFor($user, $role);
        if ($course === null) {
            return [];
        }

        $line = 'คอร์สที่ต้องสอบผ่านก่อน'.$this->goal($role).': "'.$this->safeText($course['title'], 120).'" เรียนแล้ว '.$course['completed_lessons'].' จาก '.$course['lesson_count'].' บท';
        $line .= $course['quiz_unlocked'] ? ' เรียนครบแล้ว เข้าสอบได้' : ' ต้องเรียนให้ครบก่อนจึงสอบได้';
        if ($last = $course['last_attempt']) {
            $line .= ' · สอบครั้งล่าสุดได้ '.$last['score'].' จาก '.$last['total'].' ข้อ ยังไม่ผ่าน';
        }
        if ($course['retry_available_at'] !== null) {
            $line .= ' · สอบใหม่ได้หลัง '.Carbon::parse($course['retry_available_at'])->timezone(config('app.timezone'))->format('H:i').' น.';
        }

        return [$line];
    }

    /**
     * ตอบคนที่ถามผลสอบของตัวเอง: ติดอยู่ที่บทบาทไหน หรือสอบผ่านแล้ว
     *
     * @return array<int, string>
     */
    public function statusLines(User $user): array
    {
        $pending = $this->gate->pendingRoles($user);
        $lines = [];
        foreach (self::ROLES as $role) {
            if (in_array($role, $pending, true)) {
                $lines = [...$lines, ...$this->progressLines($user, $role)];
            } elseif ($this->gate->certified($user, $role)) {
                $lines[] = 'คอร์ส'.ClassroomCourse::ROLE_LABELS[$role].'ที่บังคับ: ลูกค้าสอบผ่านแล้ว';
            }
        }

        return $lines ?: ['การสอบก่อนเริ่มงาน: ลูกค้าไม่มีร้านหรือใบสมัครไรเดอร์ที่ค้างสอบอยู่'];
    }

    private function who(string $role): string
    {
        return $role === ClassroomCourse::ROLE_RIDER ? 'ไรเดอร์ใหม่' : 'ร้านใหม่ทั้งสองแบบ';
    }

    private function goal(string $role): string
    {
        return $role === ClassroomCourse::ROLE_RIDER ? 'เปิดรับงาน' : 'เปิดร้าน';
    }

    private function duration(int $seconds): string
    {
        return $seconds < 60 ? $seconds.' วินาที' : (int) ceil($seconds / 60).' นาที';
    }
}
