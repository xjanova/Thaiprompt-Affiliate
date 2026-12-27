<?php

use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Models\ClassroomQuestion;
use Database\Seeders\ClassroomCurriculumSeeder;
use Database\Seeders\ClassroomSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 🎓 คอร์สอบรมผู้ขาย: บทเรียน ข้อสอบ และข้อตกลงต้องพูดเรื่องเดียวกัน (เจ้าของสั่ง 2026-12-27)
 *
 * เดิมข้อสอบ 30 ข้อถามกติกาที่ไม่มีในบทเรียน และหลายข้อเป็นกติกาของร้านตลาดไทยพร้อม (เตรียมของ 45/90 นาที) ที่ร้าน e-commerce ไม่มี
 * คอร์สนี้เป็นด่านสอบของร้านทั้งสองแบบ จึงมีบทแยกของร้านตลาดไทยพร้อม และข้อสอบบอกชื่อแบบร้านเมื่อกติกาต่างกัน
 *
 * - ข้อเก่า "ปิดใช้" ไม่ลบ: ชุดที่กำลังสอบอยู่และประวัติสอบยังเปิดดูได้
 * - ข้อที่แอดมินเพิ่มเอง และบทที่แอดมินเขียนใหม่ ไม่แตะ · รันซ้ำได้
 */
return new class extends Migration
{
    /** คลังข้อสอบชุดเดิมของคอร์สอบรมผู้ขาย (ข้อที่ยังใช้ในชุดใหม่จะไม่ถูกปิด) */
    private const OLD_QUESTIONS = [
        'มีออเดอร์ใหม่เข้ามาที่ร้าน ร้านควรทำอย่างไร',
        'ถ้าร้านเตรียมของนานเกินกี่นาที ผู้ซื้อจึงยกเลิกได้และได้เงินคืนเต็มจำนวน',
        'ถ้าร้านเตรียมของนานถึง 90 นาที ระบบจะทำอย่างไร',
        'เวลาเตรียมของ (45 / 90 นาที) เริ่มนับตั้งแต่เมื่อไร',
        'เมื่อระบบยกเลิกออเดอร์เพราะร้านเตรียมช้าเกิน 90 นาที ร้านเสียอะไร',
        'ถ้ายังไม่มีไรเดอร์รับงานภายใน 30 นาที ใครยกเลิกออเดอร์ได้',
        'ถ้าไม่มีไรเดอร์รับงานครบ 60 นาที จะเกิดอะไรขึ้น',
        'ออเดอร์ที่ระบบยกเลิกเพราะหาไรเดอร์ไม่ได้ 60 นาที ร้านได้รับเงินหรือไม่',
        'เงินค่าสินค้าที่ผู้ซื้อจ่าย จะเข้าร้านเมื่อไร',
        'ร้านจะถอนเงินออกจากระบบได้ ต้องทำอะไรก่อน',
        'ถ้าร้านถูกระงับ เงินของร้านในระบบจะเป็นอย่างไร',
        'ลูกค้ามารับของเองที่ร้าน ร้านต้องทำอะไรก่อนจึงจะได้รับเงิน',
        'ผู้ซื้อยกเลิกออเดอร์ได้ฟรีในช่วงไหน',
        'ทำไมร้านควรกดรับออเดอร์ทันทีเมื่อพร้อมทำ',
        'ถ้าของหมดหรือทำออเดอร์นั้นไม่ได้ ร้านควรทำอย่างไร',
        'ไรเดอร์รับงานและกดสถานะงานส่งของผ่านช่องทางใด',
        'ไรเดอร์ที่ยืนรออยู่หน้าร้าน ระบบถือว่า "GPS หาย" หรือไม่',
        'ผู้ซื้อต้องยืนยันตัวตน (eKYC) ก่อนสั่งของไหม',
        'ผู้ซื้อสั่งของผ่านช่องทางไหนได้บ้าง',
        'การส่งมอบของถึงมือผู้ซื้อ ยืนยันด้วยวิธีใด',
        'ถ้าผู้ซื้อไม่ออกมารับของ ไรเดอร์ต้องทำอย่างไร',
        'กรณีผู้ซื้อไม่ออกมารับและไรเดอร์ถ่ายรูปครบแล้ว เงินจะปลดเมื่อไร',
        'ผู้ซื้อที่ร้องเรียนเท็จจะเป็นอย่างไร',
        'ป้าย "ผ่านการอบรมผู้ขาย" ได้มาอย่างไร',
        'ร้านที่ผ่านการอบรมจะได้คะแนนความประพฤติเพิ่มกี่คะแนน',
        'ร้านต้องผ่านการอบรมก่อนจึงจะเปิดร้านได้หรือไม่',
        'ป้ายยืนยันตัวตน (eKYC) กับป้ายผ่านการอบรม ต่างกันอย่างไร',
        'ถ้าระบบปรับปรุงกติกาใหม่ ป้ายผ่านการอบรมเดิมของร้านจะเป็นอย่างไร',
        'ถ้าคาดว่าเตรียมของไม่ทันภายใน 45 นาที ร้านเสี่ยงเรื่องใด',
        'ทำไมระบบจึงพักเงินไว้จนกว่าจะส่งมอบของสำเร็จ',
    ];

    /** ข้อความในบทเรียนที่ไม่ตรงกับกติกาของร้าน e-commerce */
    private const TEXTS = [
        'ระหว่างที่ร้านยังไม่กดรับออเดอร์ ลูกค้ายกเลิกได้ฟรี และถ้าร้านรับแล้วเตรียมของช้าเกินกำหนด ลูกค้าก็ยกเลิกได้และร้านเสียคะแนน การพักร้าน' => 'ลูกค้ายกเลิกและได้เงินคืนเต็มได้จนกว่าร้านจะส่งของ และถ้าร้านไม่กดรับออเดอร์นานเกินกำหนด ทีมงานจะพิจารณาและอาจลดดาวของร้าน การพักร้าน',
        "- อ่านข้อกำหนดการใช้บริการ แล้วติ๊กยอมรับ\n- กด **ส่งคำขอเปิดร้าน**\n- ทีมงานจะตรวจคำขอและแจ้งผลผ่าน **การแจ้งเตือน**" => "- อ่านข้อตกลงผู้ขายและข้อกำหนดการใช้บริการ แล้วติ๊กยอมรับ\n- กด **ส่งคำขอเปิดร้าน**\n- เรียนและสอบผ่านคอร์สผู้ขาย แล้วร้านจึงได้รับอนุมัติ ผลจะแจ้งผ่าน **การแจ้งเตือน**",
        'ออเดอร์ที่ยังไม่จัดส่งยกเลิกได้จากหน้าออเดอร์ ส่วนการคืนสินค้าหลังจัดส่งให้ติดต่อทีมงานผ่านระบบ **Ticket** เพื่อให้ยอดเงินถูกต้อง' => 'ออเดอร์ที่ยังไม่จัดส่งยกเลิกได้จากหน้าออเดอร์ หลังได้รับของแล้ว ลูกค้ายื่นคำขอคืนเงินได้ภายใน **[[order.refund_days]]** ถ้าเงินยังไม่เข้ากระเป๋าร้าน ร้านคืนเงินเองได้ ถ้าเข้าแล้วทีมงานจะพิจารณาให้',
        '**ทำไมต้องรีบ:** ระหว่างที่ร้านยังไม่กดรับ **ลูกค้ายกเลิกได้ฟรี** ยิ่งปล่อยไว้นาน ร้านยิ่งเสี่ยงเสียออเดอร์' => '**ทำไมต้องรีบ:** ลูกค้า **ยกเลิกได้ฟรีจนกว่าของจะส่งออก** ยิ่งปล่อยไว้นาน ร้านยิ่งเสี่ยงเสียออเดอร์',
        'ห้ามรับออเดอร์ไว้ก่อนแล้วค่อยไปหาของ ถ้าไม่ทันเวลา ลูกค้าจะยกเลิกได้และร้านอาจเสียคะแนน' => 'ห้ามรับออเดอร์ไว้ก่อนแล้วค่อยไปหาของ ลูกค้าต้องรอและยกเลิกได้ตลอดจนกว่าของจะส่งออก',
        '- **ร้านตลาดไทยพร้อม** สมัครแล้วขายได้เลย ยืนยันตัวตนเฉพาะตอนถอนเงิน' => '- **ร้านตลาดไทยพร้อม** สอบผ่านแล้วขายได้เลย ยืนยันตัวตนเฉพาะตอนถอนเงิน',
        'ให้เรียนหลักสูตรของตลาดไทยพร้อมแทน สมัครเร็วกว่าและขายได้เลย' => 'ให้เรียนหลักสูตรของตลาดไทยพร้อมแทน สอบผ่านแล้วขายได้โดยไม่ต้องรออนุมัติ',
        '- ลงของและเปิดร้านขายได้เลย ไม่ต้องรอตรวจเอกสาร' => '- ลงของได้เลย ไม่ต้องรอตรวจเอกสาร เรียนและสอบผ่านคอร์สอบรมผู้ขายแล้วจึงกดเปิดร้านได้',
    ];

    /** บทในหลักสูตร seller-orders-money ที่สอนกติกาของร้านตลาด: ชื่อเดิม => ชื่อใหม่ */
    private const OLD_LESSON = 'กติกาเวลาเตรียมของ 45 และ 90 นาที';

    private const NEW_LESSON = 'ไม่กดรับนานเกินไป จะเกิดอะไรขึ้น';

    /** ข้อในหลักสูตร seller-orders-money ที่ถามกติกาของร้านตลาด: ข้อเดิม => ข้อใหม่ */
    private const SWAPS = [
        'เวลาเตรียมของเริ่มนับตั้งแต่เมื่อไร' => 'ร้านไม่กดรับออเดอร์ที่จ่ายเงินแล้วจนเกินเวลา จะเกิดอะไรขึ้น',
        'ครบ 90 นาทีแล้วร้านยังเตรียมของไม่เสร็จ ระบบทำอย่างไร' => 'ลูกค้ายกเลิกและได้เงินคืนเต็มได้ถึงเมื่อไร',
        'ร้านเตรียมของเกิน 45 นาที (นับจากกดรับ) ผู้ซื้อทำอะไรได้' => 'ร้านกดรับแล้วแต่ยังไม่ได้ส่งของ ผู้ซื้อทำอะไรได้',
    ];

    private const OLD_DESCRIPTION = 'เรียนรู้กติการับออเดอร์ เวลาเตรียมของ การเรียกไรเดอร์ และการรับเงิน ดูวิดีโอให้ครบทุกบทแล้วสอบผ่าน รับป้าย "ผ่านการอบรมผู้ขาย" ข้างป้ายยืนยันตัวตน และคะแนนความประพฤติ +10';

    public function up(): void
    {
        if (! Schema::hasTable('classroom_questions') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        try {
            DB::transaction(function () {
                $this->replaceTexts();
                $this->alignTraining();
                $this->alignOrdersCourse();
            });
        } catch (Throwable $e) {
            // เนื้อหาบทเรียนพังต้องไม่ทำให้ deploy ล้ม — ของเดิมยังอยู่ครบ (ย้อนทั้งชุด)
            Log::error('Align seller course failed (non-blocking)', ['error' => $e->getMessage()]);
        }
    }

    public function down(): void
    {
        // ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับกติกาที่ระบบใช้)
    }

    private function replaceTexts(): void
    {
        foreach (self::TEXTS as $old => $new) {
            ClassroomLesson::query()->where('content', 'like', '%'.addcslashes($old, '%_\\').'%')->get()
                ->each(fn (ClassroomLesson $lesson) => $lesson->update(['content' => str_replace($old, $new, (string) $lesson->content)]));
        }
    }

    private function alignTraining(): void
    {
        $course = ClassroomCourse::activeForRole(ClassroomCourse::ROLE_SELLER);
        // ยังไม่มีบทเรียน = ติดตั้งใหม่ seeder ใส่ให้ครบเอง
        if ($course === null || ! $course->lessons()->exists()) {
            return;
        }

        ClassroomCurriculumSeeder::addGateLessons($course);

        $seed = ClassroomSeeder::courses()[ClassroomCourse::ROLE_SELLER];
        $questions = $seed['questions'];
        $exam = fn () => ClassroomQuestion::query()->where('course_id', $course->id)->whereNull('lesson_id');

        foreach ($questions as $question) {
            if (! $exam()->where('question', $question[0])->exists()) {
                ClassroomCurriculumSeeder::addQuestion($course, null, $question);
            }
        }
        $exam()->whereIn('question', array_diff(self::OLD_QUESTIONS, array_column($questions, 0)))->update(['is_active' => false]);

        $course->rules_version = $seed['attributes']['rules_version'];
        if ($course->description === self::OLD_DESCRIPTION) {
            $course->description = $seed['attributes']['description'];
        }
        $course->save();
    }

    private function alignOrdersCourse(): void
    {
        $course = ClassroomCourse::query()->where('seed_key', 'seller-orders-money')->first();
        $data = collect(ClassroomCurriculumSeeder::curricula())->firstWhere('seed_key', 'seller-orders-money');
        if ($course === null || $data === null) {
            return;
        }

        $lessons = collect($data['modules'])->pluck('lessons')->flatten(1);
        $new = $lessons->firstWhere('title', self::NEW_LESSON);
        $course->lessons()->where('title', self::OLD_LESSON)->where('content', 'like', '%**ครบ 90 นาที** ระบบ%')->get()
            ->each(fn (ClassroomLesson $lesson) => $lesson->update(['title' => $new['title'], 'summary' => $new['summary'], 'content' => $new['content']]));

        $rows = $lessons->pluck('questions')->filter()->flatten(1)->concat($data['exam'])->keyBy(0);
        foreach (self::SWAPS as $old => $text) {
            foreach ($course->questions()->where('question', $old)->where('is_active', true)->get() as $question) {
                if (! $course->questions()->where('question', $text)->exists()) {
                    ClassroomCurriculumSeeder::addQuestion($course, $question->lesson_id ? ClassroomLesson::find($question->lesson_id) : null, $rows[$text]);
                }
                $question->update(['is_active' => false]);
            }
        }
    }
};
