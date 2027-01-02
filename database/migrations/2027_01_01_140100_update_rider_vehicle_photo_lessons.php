<?php

use App\Models\ClassroomCourse;
use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const GATE_LESSON = 'ข้อตกลงการรับงาน (อ่านก่อนสอบ)';

    private const SUMMARY_OLD = 'บัตรประชาชน ใบขับขี่ พ.ร.บ. หน้าเล่มทะเบียนหรือป้ายภาษี และรูปหน้าตรง ถ่ายให้ชัดแล้วรอทีมงานตรวจ ปกติ 1-3 วันทำการ';

    private const SUMMARY_NEW = 'ใบขับขี่ รูปรถด้านหน้าและด้านหลัง พ.ร.บ. และหน้าเล่มทะเบียนหรือป้ายภาษี ส่วนบัตรประชาชนใช้จาก eKYC และต้องใช้รถคันที่ลงทะเบียนเท่านั้น';

    private const QUESTION = 'ไรเดอร์ที่ใช้มอเตอร์ไซค์หรือรถยนต์ ต้องอัปโหลดเอกสารใดตอนสมัคร (เลือกได้หลายข้อ)';

    private const CHOICE_OLD = 'บัตรประชาชน';

    private const CHOICE_NEW = 'รูปรถด้านหน้าและด้านหลังที่เห็นป้ายทะเบียน';

    private const EXPLANATION_OLD = 'ใช้บัตรประชาชน ใบขับขี่ พ.ร.บ. หน้าเล่มทะเบียนรถ (หรือป้ายภาษีที่ยังใช้ได้) และรูปหน้าตรง ไม่ต้องใช้สลิปเงินเดือน · จักรยานหรือเดินเท้าไม่ต้องอัปโหลดเอกสาร';

    private const EXPLANATION = 'ใช้ใบขับขี่ รูปรถด้านหน้าและด้านหลัง พ.ร.บ. และหน้าเล่มทะเบียนรถ (หรือป้ายภาษีที่ยังใช้ได้) บัตรประชาชนใช้จาก eKYC ไม่ต้องส่งซ้ำ · จักรยานหรือเดินเท้าไม่ต้องอัปโหลดเอกสาร';

    /**
     * 🎓 (เจ้าของสั่ง 2027-01-01) ห้องเรียนไรเดอร์: รูปรถหน้า/หลัง บัตรประชาชนใช้ของ KYC และใช้รถคันที่ลงทะเบียนเท่านั้น
     *
     * seeder ข้ามหลักสูตรที่ลงเว็บแล้ว จึงต้องแก้ในฐานข้อมูลตรงนี้ · ข้อความที่แอดมินเขียนใหม่ไปแล้วไม่แตะ · รันซ้ำได้
     * ไม่บังคับคนที่สอบผ่านแล้วให้สอบใหม่
     */
    public function up(): void
    {
        if (! Schema::hasTable('classroom_lessons') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        $courseId = DB::table('classroom_courses')->where('seed_key', 'rider-start')->value('id');
        if ($courseId !== null) {
            $this->replaceTexts((int) $courseId, $this->lessons());
            DB::table('classroom_lessons')->where('course_id', $courseId)->where('summary', self::SUMMARY_OLD)
                ->update(['summary' => self::SUMMARY_NEW, 'updated_at' => now()]);
            $this->updateDocumentQuestion((int) $courseId);
        }

        $gate = ClassroomCourse::activeForRole('rider');
        if ($gate === null || ! DB::table('classroom_lessons')->where('course_id', $gate->id)->where('title', self::GATE_LESSON)->exists()) {
            return; // ติดตั้งใหม่ หรือแอดมินเปลี่ยนคอร์สไปแล้ว
        }

        $this->replaceTexts((int) $gate->id, $this->gateLessons());
        foreach ($this->gateQuestions() as $row) {
            if (! DB::table('classroom_questions')->where('course_id', $gate->id)->where('question', $row[0])->exists()) {
                ClassroomCurriculumSeeder::addQuestion($gate, null, $row);
            }
        }
    }

    /**
     * ไม่ย้อนข้อความ (ของเดิมไม่ตรงกับกติกาปัจจุบัน)
     */
    public function down(): void
    {
        //
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $texts
     */
    private function replaceTexts(int $courseId, array $texts): void
    {
        foreach ($texts as [$title, $old, $new]) {
            DB::table('classroom_lessons')->where('course_id', $courseId)->where('title', $title)->get(['id', 'content'])
                ->filter(fn ($lesson) => str_contains((string) $lesson->content, $old) && ! str_contains((string) $lesson->content, $new))
                ->each(fn ($lesson) => DB::table('classroom_lessons')->where('id', $lesson->id)
                    ->update(['content' => str_replace($old, $new, (string) $lesson->content), 'updated_at' => now()]));
        }
    }

    /**
     * ตัวเลือก "บัตรประชาชน" กลายเป็นรูปรถ (ตำแหน่งเดิม คำตอบที่ถูกจึงยังตรง)
     */
    private function updateDocumentQuestion(int $courseId): void
    {
        DB::table('classroom_questions')->where('course_id', $courseId)->where('question', self::QUESTION)
            ->where('explanation', self::EXPLANATION_OLD)->update(['explanation' => self::EXPLANATION, 'updated_at' => now()]);

        $question = DB::table('classroom_questions')->where('course_id', $courseId)->where('question', self::QUESTION)->first(['id', 'choices']);
        $choices = $question ? json_decode((string) $question->choices, true) : null;
        if (! is_array($choices) || ! in_array(self::CHOICE_OLD, $choices, true)) {
            return;
        }

        DB::table('classroom_questions')->where('id', $question->id)->update([
            'choices' => json_encode(array_map(fn ($choice) => $choice === self::CHOICE_OLD ? self::CHOICE_NEW : $choice, $choices), JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string}> [ชื่อบท, ข้อความเดิม, ข้อความใหม่]
     */
    private function lessons(): array
    {
        return [
            ['เอกสารที่ต้องเตรียม และการตรวจใบสมัคร', "- **บัตรประชาชน** ถ่ายด้านหน้าให้เห็นชื่อและเลขบัตรชัดเจน\n- **ใบขับขี่** ที่ยังไม่หมดอายุ และตรงกับประเภทรถ (มอเตอร์ไซค์หรือรถยนต์)\n", "- **ใบขับขี่** ที่ยังไม่หมดอายุ และตรงกับประเภทรถ (มอเตอร์ไซค์หรือรถยนต์)\n- **รูปรถด้านหน้า** ถ่ายคันที่ใช้วิ่งงานให้เห็นทั้งคัน รถยนต์ต้องเห็นป้ายทะเบียนด้วย\n- **รูปรถด้านหลัง** ถ่ายคันเดียวกันให้เห็นทั้งคัน และอ่านป้ายทะเบียนได้ชัด\n"],
            ['เอกสารที่ต้องเตรียม และการตรวจใบสมัคร', "- **รูปหน้าตรง** ไม่สวมหมวก ไม่ใส่แว่นดำ แสงสว่างพอ\n", "\n**บัตรประชาชนและรูปถ่ายคู่กับบัตร** ใช้จากการยืนยันตัวตน (eKYC) **ไม่ต้องส่งซ้ำ** ส่วนรูปหน้าตรงสำหรับโปรไฟล์ไม่บังคับ\n"],
            ['เอกสารที่ต้องเตรียม และการตรวจใบสมัคร', "## รถไม่มีเอกสาร รับงานไม่ได้\n\nรถที่ไม่มี พ.ร.บ. หรือ", "## ใช้รถคันที่ลงทะเบียนเท่านั้น\n\nต้องรับงานด้วยรถคันเดียวกับที่ลงทะเบียนและส่งรูปไว้ ถ้าตรวจพบว่าใช้รถคันอื่น\n\n- **ครั้งแรก** ปิดรับงาน 3 วัน งานที่รับไว้แล้วส่งต่อจนจบได้\n- **ทำอีก** แบนบัญชีไรเดอร์ รับงานไม่ได้อีก\n\nจะเปลี่ยนรถ ให้ส่งคำขอเปลี่ยนรถในหน้าตั้งค่า แล้วรอแอดมินอนุมัติก่อนใช้คันใหม่\n\n## รถไม่มีเอกสารหรือรูปรถ รับงานไม่ได้\n\nรถที่ไม่มีรูปด้านหน้าและด้านหลัง ไม่มี พ.ร.บ. หรือ"],
            ['เอกสารที่ต้องเตรียม และการตรวจใบสมัคร', 'ส่ง พ.ร.บ. ได้ถึง 8 มกราคม 2570', 'ส่ง พ.ร.บ. และรูปรถได้ถึง 8 มกราคม 2570'],
            ['ตั้งค่าไรเดอร์ให้ได้งานที่ใช่', 'ให้แนบ พ.ร.บ. และหน้าเล่มทะเบียน', 'ให้แนบรูปรถด้านหน้าและด้านหลังที่เห็นป้ายทะเบียน พ.ร.บ. และหน้าเล่มทะเบียน'],
            ['ตั้งค่าไรเดอร์ให้ได้งานที่ใช่', '**ระหว่างรอใช้รถคันเดิมรับงานต่อได้** และยกเลิก', '**ระหว่างรอต้องใช้รถคันเดิมรับงาน** ห้ามใช้คันใหม่ก่อนอนุมัติ และยกเลิก'],
            ['ยืนยันตัวตน eKYC ก่อนเปิดรับงาน', "ด้วยบัตรประชาชนและการถ่ายใบหน้าในแอป\n\nทั้งสองอย่าง", "ด้วยบัตรประชาชนและการถ่ายใบหน้าในแอป บัตรส่งที่นี่ที่เดียว ไม่ต้องส่งซ้ำในเอกสารไรเดอร์\n\nทั้งสองอย่าง"],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function gateLessons(): array
    {
        return [
            [self::GATE_LESSON, "- ข้อมูลและเอกสารต้องเป็นของคุณและเป็นความจริง\n\n## 2.", "- ข้อมูลและเอกสารต้องเป็นของคุณและเป็นความจริง\n- มอเตอร์ไซค์และรถยนต์ต้องส่งใบขับขี่ เอกสารรถ และรูปรถด้านหน้ากับด้านหลังที่เห็นป้ายทะเบียน\n- **ใช้รถคันที่ลงทะเบียนไว้เท่านั้น** จะเปลี่ยนรถต้องได้รับอนุมัติก่อน\n\n## 2."],
            [self::GATE_LESSON, "## 6. เมื่อทำผิดข้อตกลง\n\n- แจ้ง", "## 6. เมื่อทำผิดข้อตกลง\n\n- **ใช้รถไม่ตรงกับที่ลงทะเบียน** ตรวจพบครั้งแรกปิดรับงาน 3 วัน ทำอีกแบนบัญชีไรเดอร์\n- แจ้ง"],
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function gateQuestions(): array
    {
        return [
            ['รถที่ลงทะเบียนไว้เสียกลางวัน อยากยืมรถเพื่อนมารับงาน ควรทำอย่างไร', ['ส่งคำขอเปลี่ยนรถ และรออนุมัติก่อนใช้คันใหม่', 'ใช้ไปก่อนแล้วค่อยแจ้งทีมงานตอนเย็น', 'ใช้ได้ถ้ารถเพื่อนเป็นรุ่นเดียวกัน', 'ใช้ได้ถ้าร้านไม่ทักเรื่องทะเบียน'], 0, 'รับงานได้เฉพาะรถคันที่ลงทะเบียนและอนุมัติแล้ว', 'single', self::GATE_LESSON],
            ['ตรวจพบว่าใช้รถไม่ตรงกับที่ลงทะเบียน มีโทษอย่างไร', ['ครั้งแรกปิดรับงาน 3 วัน ทำอีกแบนบัญชีไรเดอร์', 'เตือนด้วยข้อความอย่างเดียวทุกครั้ง', 'หักค่าส่งของงานนั้นครึ่งหนึ่ง', 'ไม่มีโทษถ้าส่งของถึงลูกค้าครบ'], 0, 'ครั้งแรกปิดรับงาน 3 วัน หากทำอีกแบนบัญชีไรเดอร์', 'single', self::GATE_LESSON],
        ];
    }
};
