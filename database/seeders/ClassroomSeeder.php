<?php

namespace Database\Seeders;

use App\Models\ClassroomCourse;
use App\Models\ClassroomQuestion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * 🎓 ห้องเรียน — คอร์สตั้งต้น 4 บทบาท (ผู้ขาย / ไรเดอร์ / ผู้ซื้อ / พาร์ทเนอร์ 2026-12-20) + คลังข้อสอบเริ่มต้น
 *
 * - ไม่ใส่บทเรียน (แอดมินวางลิงก์ YouTube เองในหลังบ้าน /admin/classroom)
 * - idempotent: คอร์สที่มีอยู่แล้วไม่ทับค่าที่แอดมินแก้ · คลังข้อสอบเติมเฉพาะคอร์สที่ยังไม่มีข้อสอบเลย
 *   (แอดมินลบข้อไหนไป รันซ้ำก็ไม่ฟื้นกลับมา)
 * - ข้อสอบเขียนจากกติกาตลาดที่เจ้าของตัดสินแล้ว (2026-10-13) · 4 ตัวเลือก ถูก 1 ข้อ + คำอธิบายสั้น
 *   ตำแหน่งคำตอบที่ถูกในคลังไม่สำคัญ — ตอนสอบระบบสลับตัวเลือกให้ทุกครั้ง
 */
class ClassroomSeeder extends Seeder
{
    /** รุ่นกติกาเริ่มต้น */
    public const RULES_VERSION = '2026-10';

    /** คอร์สผู้ขายเปลี่ยนเป็นกติกาที่ระบบใช้จริงของร้านทั้งสองแบบ (2026-12-27) */
    public const SELLER_RULES_VERSION = '2026-12';

    public function run(): void
    {
        if (! Schema::hasTable('classroom_courses') || ! Schema::hasTable('classroom_questions')) {
            $this->command?->warn('ยังไม่มีตาราง classroom_* — ข้าม (รัน migrate ก่อน)');

            return;
        }

        $this->command?->info('🎓 กำลัง seed ห้องเรียน (คอร์ส 4 บทบาท + คลังข้อสอบ)...');

        foreach (self::courses() as $role => $course) {
            $model = ClassroomCourse::query()->where('role', $role)->orderBy('id')->first();
            if ($model === null) {
                $model = ClassroomCourse::create(array_merge(['rules_version' => self::RULES_VERSION], $course['attributes'], [
                    'role' => $role,
                    'is_active' => true,
                ], Schema::hasColumn('classroom_courses', 'audience') ? ['audience' => $role] : []));
                $this->command?->info('  ✅ สร้างคอร์ส'.ClassroomCourse::ROLE_LABELS[$role]);
            }

            if (ClassroomQuestion::query()->where('course_id', $model->id)->exists()) {
                $this->command?->info('  ⏭️  คลังข้อสอบ'.ClassroomCourse::ROLE_LABELS[$role].'มีอยู่แล้ว ข้าม');

                continue;
            }

            $hasTopic = Schema::hasColumn('classroom_questions', 'topic');
            foreach ($course['questions'] as $row) {
                [$question, $choices, $correct, $explanation] = $row;
                ClassroomQuestion::create([
                    'course_id' => $model->id,
                    'question' => $question,
                    'choices' => $choices,
                    'correct_index' => $correct,
                    'explanation' => $explanation,
                    'is_active' => true,
                ] + ($hasTopic && isset($row[5]) ? ['topic' => $row[5]] : []));
            }
            $this->command?->info('  ✅ เพิ่มข้อสอบ'.ClassroomCourse::ROLE_LABELS[$role].' '.count($course['questions']).' ข้อ');
        }

        $this->command?->info('✅ Seed ห้องเรียนสำเร็จ!');
    }

    /**
     * ค่าตั้งต้นของคอร์ส + คลังข้อสอบต่อบทบาท
     *
     * @return array<string, array{attributes: array<string, mixed>, questions: array<int, array{0: string, 1: array<int, string>, 2: int, 3: string}>}>
     */
    public static function courses(): array
    {
        return [
            ClassroomCourse::ROLE_SELLER => [
                'attributes' => [
                    'title' => 'ห้องเรียนผู้ขาย: เปิดร้านบน Thai Prompt อย่างมืออาชีพ',
                    'description' => 'จรรยาบรรณผู้ขายและข้อตกลงที่ต้องรู้ อ่าน 2 บทแล้วสอบ 10 ข้อ ผ่านแล้วเปิดร้านได้ ใช้ร่วมกันทั้งร้าน e-commerce และร้านตลาดไทยพร้อม เรื่องอื่นเรียนเพิ่มได้ในหลักสูตรเสริม',
                    'rules_version' => self::SELLER_RULES_VERSION,
                    'question_count' => 10,
                    'pass_score' => 8,
                    'points_reward' => 10,
                    'retry_cooldown_seconds' => 60,
                    'sort_order' => 1,
                ],
                'questions' => self::gate(ClassroomCourse::ROLE_SELLER)['questions'],
            ],
            ClassroomCourse::ROLE_RIDER => [
                'attributes' => [
                    'title' => 'ห้องเรียนไรเดอร์: รับงานและส่งของให้ถึงมืออย่างปลอดภัย',
                    'description' => 'จรรยาบรรณไรเดอร์และข้อตกลงการรับงาน อ่าน 2 บทแล้วสอบ 10 ข้อ ผ่านแล้วเปิดรับงานได้ เรื่องอื่นเรียนเพิ่มได้ในหลักสูตรเสริม',
                    'question_count' => 10,
                    'pass_score' => 8,
                    'points_reward' => 10,
                    'retry_cooldown_seconds' => 60,
                    'sort_order' => 2,
                ],
                'questions' => self::gate(ClassroomCourse::ROLE_RIDER)['questions'],
            ],
            ClassroomCourse::ROLE_BUYER => [
                'attributes' => [
                    'title' => 'ห้องเรียนผู้ซื้อ: สั่งของปลอดภัย ได้ของชัวร์',
                    'description' => 'รู้สิทธิ์ของผู้ซื้อ การยกเลิก การรับของด้วย QR และการพักเงินจนกว่าจะได้รับของ ดูวิดีโอให้ครบแล้วสอบผ่าน รับป้าย "ผ่านการอบรมผู้ซื้อ" และคะแนนความประพฤติ +5',
                    'question_count' => 5,
                    'pass_score' => 4,
                    'points_reward' => 5,
                    'retry_cooldown_seconds' => 60,
                    'sort_order' => 3,
                ],
                'questions' => self::buyerQuestions(),
            ],
            // (2026-12-20) พาร์ทเนอร์ — เนื้อหาอยู่ใน data/ClassroomPartnerTraining.php
            ClassroomCourse::ROLE_PARTNER => self::partnerCourse(),
        ];
    }

    /**
     * คอร์สอบรมพาร์ทเนอร์ + คลังข้อสอบ 20 ข้อ (เขียนจากโค้ดระบบเครือข่ายจริง ไม่ใส่อัตราค่าคอม/ไม่สัญญารายได้)
     *
     * @return array{attributes: array<string, mixed>, questions: array<int, array{0: string, 1: array<int, string>, 2: int, 3: string}>}
     */
    private static function partnerCourse(): array
    {
        /** @var array{attributes: array<string, mixed>, questions: array<int, array{0: string, 1: array<int, string>, 2: int, 3: string}>} $data */
        $data = require __DIR__.'/data/ClassroomPartnerTraining.php';

        return $data;
    }

    /**
     * คอร์สบังคับของผู้ขาย/ไรเดอร์: 2 บท (จรรยาบรรณ + ข้อตกลง) และคลังข้อสอบ
     *
     * @return array{module: array<string, mixed>, questions: array<int, array<int, mixed>>}
     */
    public static function gate(string $role): array
    {
        return (require __DIR__.'/data/ClassroomGateCourses.php')[$role];
    }

    /**
     * คลังข้อสอบผู้ซื้อ 10 ข้อ
     *
     * @return array<int, array{0: string, 1: array<int, string>, 2: int, 3: string}>
     */
    private static function buyerQuestions(): array
    {
        return [
            ['เรื่องใดต้องยืนยันตัวตน (eKYC) ก่อน', ['ถอนเงินออกจากกระเป๋า', 'สั่งของในแอป', 'สั่งของบนเว็บ', 'ดูร้านใกล้บ้าน'], 0, 'สั่งของได้เลย ไม่ต้องยืนยันตัวตน ต้องยืนยันเฉพาะตอนถอนเงินออกจากกระเป๋า'],
            ['สั่งของผ่านช่องทางไหนได้บ้าง', ['แอปเท่านั้น', 'แอป เว็บ และ LINE', 'เว็บเท่านั้น', 'โทรสั่งเท่านั้น'], 1, 'สั่งได้ทั้งแอป เว็บ และ LINE'],
            ['ยกเลิกออเดอร์ได้ฟรีเมื่อไร', ['ระหว่างที่ร้านยังไม่กดรับออเดอร์', 'หลังไรเดอร์รับของแล้ว', 'หลังได้รับของแล้ว', 'ยกเลิกไม่ได้เลย'], 0, 'ร้านยังไม่รับออเดอร์ ยกเลิกได้ฟรี'],
            ['เมื่อไรเดอร์มาส่งของ ผู้ซื้อต้องทำอะไร', ['สแกน QR ของไรเดอร์เพื่อยืนยันว่าได้รับของ', 'จ่ายเงินสดเพิ่มให้ไรเดอร์', 'ถ่ายรูปไรเดอร์ส่งแอดมิน', 'ไม่ต้องทำอะไร'], 0, 'สแกน QR ของไรเดอร์ = ยืนยันว่าได้รับของแล้ว'],
            ['ถ้ากล้องสแกน QR ไม่ได้ ผู้ซื้อทำอย่างไร', ['ปฏิเสธรับของ', 'กรอกรหัส 6 หลักแทน', 'ให้ไรเดอร์กดเอง', 'โทรหาร้าน'], 1, 'ใช้รหัส 6 หลักแทนการสแกนได้'],
            ['ถ้าร้านเตรียมของนานเกิน 45 นาที ผู้ซื้อทำอะไรได้', ['ยกเลิกได้และได้เงินคืนเต็ม', 'ต้องรอต่อไปเท่านั้น', 'ยกเลิกได้แต่เสียค่าปรับ', 'ต้องไปรับของที่ร้านเอง'], 0, 'เกิน 45 นาที ยกเลิกได้พร้อมรับเงินคืนเต็ม'],
            ['ถ้ายังไม่มีไรเดอร์รับงานภายใน 30 นาที ผู้ซื้อทำอะไรได้', ['ยกเลิกออเดอร์ได้', 'ต้องรอจนครบ 2 ชั่วโมง', 'ต้องเรียกไรเดอร์เอง', 'ต้องจ่ายค่าส่งเพิ่ม'], 0, 'ไม่มีไรเดอร์ครบ 30 นาที ผู้ซื้อยกเลิกได้'],
            ['ผู้ซื้อที่ร้องเรียนเท็จจะเป็นอย่างไร', ['ได้เงินคืนสองเท่า', 'ไม่มีผลอะไร', 'เสียคะแนน', 'ได้ส่วนลดครั้งหน้า'], 2, 'ร้องเรียนเท็จทำให้เสียคะแนน'],
            ['เงินที่ผู้ซื้อจ่ายไป อยู่ที่ไหนจนกว่าจะได้รับของ', ['ระบบพักไว้จนส่งมอบของสำเร็จ', 'เข้าร้านทันที', 'เข้าไรเดอร์ทันที', 'หายไปเลย'], 0, 'ระบบพักเงินไว้ จนกว่าของจะถึงมือผู้ซื้อ'],
            ['ถ้าไม่ออกไปรับของ และไรเดอร์ถ่ายรูปรอครบตามกติกาแล้ว จะเกิดอะไรขึ้น', ['เงินคืนผู้ซื้ออัตโนมัติ', 'เงินปลดให้อัตโนมัติใน 24 ชั่วโมง ถ้าไม่ร้องเรียน', 'ไรเดอร์ต้องกลับมาส่งใหม่ฟรี', 'ไม่มีอะไรเกิดขึ้น'], 1, 'ไรเดอร์ทำตามขั้นตอนครบแล้ว เงินปลดอัตโนมัติใน 24 ชั่วโมง เว้นแต่ผู้ซื้อร้องเรียน'],
        ];
    }
}
