<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🎓 (2026-12-20) ขยายห้องเรียนเป็นระบบหลักสูตรครบชุด — ต่อยอดตาราง classroom_* เดิม (ไม่แตะข้อมูลเก่า)
 *
 * ของใหม่:
 *  1) classroom_categories        หมวดหลักสูตร
 *  2) classroom_courses   +คอลัมน์ กลุ่มผู้เรียน (audience) / หมวด / ระดับ / ปก / XP / เปิดใบประกาศ / แนะนำ
 *     role = 'general' = หลักสูตรทั่วไป (มีได้หลายคอร์ส) · seller|rider|buyer|partner = อบรมตามบทบาท
 *     audience แยกหลักสูตรตามกลุ่ม ร้านค้า / ไรเดอร์ / ผู้ซื้อ / พาร์ทเนอร์ / ทุกคน (เจ้าของสั่ง 2026-12-20)
 *  3) classroom_modules           หมวดย่อย (บท) ในคอร์ส — บทเรียนเดิมที่ไม่มีโมดูลยังใช้ได้
 *  4) classroom_lessons   +คอลัมน์ ชนิด video|article|exercise · เนื้อหาบทความ · เวลาอ่านขั้นต่ำ · XP
 *     youtube_id ยังเป็น NOT NULL — บทความ/แบบฝึกหัดเก็บ '' (ไม่ ALTER คอลัมน์เดิมบน prod)
 *  5) classroom_questions +คอลัมน์ lesson_id (null = ข้อสอบท้ายคอร์ส · มีค่า = แบบฝึกหัดท้ายบท)
 *     type single|multiple|true_false · correct_indexes (JSON) สำหรับเลือกได้หลายข้อ
 *  6) classroom_enrollments       การลงทะเบียนเรียน + เรียนจบเมื่อไร
 *  7) classroom_exercise_attempts ทำแบบฝึกหัดท้ายบท (ทำซ้ำได้ไม่จำกัด)
 *  8) classroom_certificates      ใบประกาศต่อคอร์ส มีรหัสตรวจสอบ (1 ใบต่อ ผู้ใช้+คอร์ส)
 *  9) classroom_badges / classroom_user_badges  ตราสัญลักษณ์ + กติกาการได้รับ
 * 10) classroom_xp_events         แต้มประสบการณ์ (XP) ของห้องเรียน — ใช้จัดอันดับ/เลเวล เท่านั้น
 *     ⚠️ XP ไม่ใช่เงิน ไม่แลกเหรียญ/กระเป๋าเงิน (ยังไม่ได้รับคำสั่งเจ้าของ) · unique กันได้ซ้ำ
 *
 * ⚠️ คอลัมน์เวลาทุกตัว nullable (MariaDB บน prod เติม ON UPDATE ให้ TIMESTAMP ตัวแรกที่ไม่ nullable)
 *    ชนิด/กติกาเป็น string ไม่ใช่ enum · ทุกขั้นมี hasTable/hasColumn → รันซ้ำได้
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('classroom_categories')) {
            Schema::create('classroom_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('slug', 120)->unique('classroom_categories_slug_unique');
                $table->string('icon', 16)->nullable()->comment('อีโมจิ');
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }

        if (Schema::hasTable('classroom_courses')) {
            Schema::table('classroom_courses', function (Blueprint $table) {
                if (! Schema::hasColumn('classroom_courses', 'audience')) {
                    $table->string('audience', 16)->default('all')->after('role')->comment('กลุ่มผู้เรียน seller|rider|buyer|partner|all');
                }
                if (! Schema::hasColumn('classroom_courses', 'seed_key')) {
                    $table->string('seed_key', 60)->nullable()->after('audience')->comment('คอร์สตั้งต้นจาก seeder (กันใส่ซ้ำ)');
                    $table->unique('seed_key', 'classroom_courses_seed_key_unique');
                }
                if (! Schema::hasColumn('classroom_courses', 'category_id')) {
                    $table->foreignId('category_id')->nullable()->after('role')
                        ->constrained('classroom_categories', 'id', 'classroom_courses_category_fk')->nullOnDelete();
                }
                if (! Schema::hasColumn('classroom_courses', 'level')) {
                    $table->string('level', 16)->default('beginner')->after('description')->comment('beginner|intermediate|advanced');
                }
                if (! Schema::hasColumn('classroom_courses', 'cover_url')) {
                    $table->string('cover_url', 500)->nullable()->after('level');
                }
                if (! Schema::hasColumn('classroom_courses', 'xp_reward')) {
                    $table->unsignedSmallInteger('xp_reward')->default(50)->after('points_reward')->comment('XP เมื่อเรียนจบคอร์ส');
                }
                if (! Schema::hasColumn('classroom_courses', 'certificate_enabled')) {
                    $table->boolean('certificate_enabled')->default(true)->after('xp_reward');
                }
                if (! Schema::hasColumn('classroom_courses', 'is_featured')) {
                    $table->boolean('is_featured')->default(false)->after('is_active');
                }
            });
        }

        if (! Schema::hasTable('classroom_modules')) {
            Schema::create('classroom_modules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('course_id')->constrained('classroom_courses')->cascadeOnDelete();
                $table->string('title', 200);
                $table->text('description')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();

                $table->index(['course_id', 'sort_order'], 'classroom_modules_course_idx');
            });
        }

        if (Schema::hasTable('classroom_lessons')) {
            Schema::table('classroom_lessons', function (Blueprint $table) {
                if (! Schema::hasColumn('classroom_lessons', 'module_id')) {
                    $table->foreignId('module_id')->nullable()->after('course_id')
                        ->constrained('classroom_modules', 'id', 'classroom_lessons_module_fk')->nullOnDelete();
                }
                if (! Schema::hasColumn('classroom_lessons', 'type')) {
                    $table->string('type', 16)->default('video')->after('title')->comment('video|article|exercise');
                }
                if (! Schema::hasColumn('classroom_lessons', 'summary')) {
                    $table->string('summary', 500)->nullable()->after('type');
                }
                if (! Schema::hasColumn('classroom_lessons', 'content')) {
                    $table->longText('content')->nullable()->after('summary')->comment('เนื้อหาบทความ (Markdown)');
                }
                if (! Schema::hasColumn('classroom_lessons', 'min_read_seconds')) {
                    $table->unsignedInteger('min_read_seconds')->default(0)->after('duration_seconds')->comment('บทความ: เปิดอ่านอย่างน้อยกี่วินาทีจึงกดจบได้');
                }
                if (! Schema::hasColumn('classroom_lessons', 'pass_percent')) {
                    $table->unsignedTinyInteger('pass_percent')->default(60)->after('min_read_seconds')->comment('แบบฝึกหัด: ตอบถูกกี่ % จึงผ่าน');
                }
                if (! Schema::hasColumn('classroom_lessons', 'xp_reward')) {
                    $table->unsignedSmallInteger('xp_reward')->default(10)->after('pass_percent');
                }
            });
        }

        if (Schema::hasTable('classroom_questions')) {
            Schema::table('classroom_questions', function (Blueprint $table) {
                if (! Schema::hasColumn('classroom_questions', 'lesson_id')) {
                    $table->foreignId('lesson_id')->nullable()->after('course_id')
                        ->constrained('classroom_lessons', 'id', 'classroom_questions_lesson_fk')->cascadeOnDelete();
                }
                if (! Schema::hasColumn('classroom_questions', 'type')) {
                    $table->string('type', 16)->default('single')->after('question')->comment('single|multiple|true_false');
                }
                if (! Schema::hasColumn('classroom_questions', 'correct_indexes')) {
                    $table->json('correct_indexes')->nullable()->after('correct_index')->comment('type=multiple: ตำแหน่งที่ถูกทั้งหมด');
                }
            });
        }

        if (! Schema::hasTable('classroom_enrollments')) {
            Schema::create('classroom_enrollments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('course_id')->constrained('classroom_courses')->cascadeOnDelete();
                $table->unsignedBigInteger('last_lesson_id')->nullable()->comment('บทล่าสุดที่เปิด (ไม่ผูก FK — ลบบทได้)');
                $table->dateTime('enrolled_at')->nullable();
                $table->dateTime('last_activity_at')->nullable();
                $table->dateTime('completed_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();

                $table->unique(['user_id', 'course_id'], 'classroom_enroll_user_course_unique');
                $table->index(['course_id', 'completed_at'], 'classroom_enroll_course_done_idx');
            });
        }

        if (! Schema::hasTable('classroom_exercise_attempts')) {
            Schema::create('classroom_exercise_attempts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('lesson_id')->constrained('classroom_lessons')->cascadeOnDelete();
                $table->json('answers')->nullable();
                $table->unsignedSmallInteger('score')->default(0);
                $table->unsignedSmallInteger('total')->default(0);
                $table->boolean('passed')->default(false);
                $table->dateTime('submitted_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();

                $table->index(['user_id', 'lesson_id'], 'classroom_ex_attempt_user_lesson_idx');
            });
        }

        if (! Schema::hasTable('classroom_certificates')) {
            Schema::create('classroom_certificates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('course_id')->nullable()->constrained('classroom_courses')->nullOnDelete();
                $table->string('code', 20)->unique('classroom_certificates_code_unique')->comment('รหัสตรวจสอบใบประกาศ');
                $table->string('recipient_name', 150)->comment('ชื่อผู้รับ ณ วันออกใบ');
                $table->string('course_title', 200)->comment('ชื่อคอร์ส ณ วันออกใบ');
                $table->foreignId('attempt_id')->nullable()->constrained('classroom_attempts')->nullOnDelete();
                $table->unsignedSmallInteger('score')->nullable();
                $table->unsignedSmallInteger('total')->nullable();
                $table->dateTime('issued_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();

                $table->unique(['user_id', 'course_id'], 'classroom_certificates_user_course_unique');
            });
        }

        if (! Schema::hasTable('classroom_badges')) {
            Schema::create('classroom_badges', function (Blueprint $table) {
                $table->id();
                $table->string('key', 60)->unique('classroom_badges_key_unique');
                $table->string('name', 100);
                $table->string('description', 255)->nullable();
                $table->string('icon', 16)->default('🏅')->comment('อีโมจิ');
                $table->string('color', 16)->default('amber')->comment('amber|teal|violet|rose|sky|emerald');
                $table->string('rule', 32)->comment('lessons_completed|courses_completed|course_completed|exercises_passed|perfect_exam|streak_days|xp_total');
                $table->unsignedInteger('threshold')->default(1);
                $table->foreignId('course_id')->nullable()->constrained('classroom_courses')->nullOnDelete(); // ใช้กับ rule=course_completed
                $table->unsignedSmallInteger('xp_reward')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('classroom_user_badges')) {
            Schema::create('classroom_user_badges', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('badge_id')->constrained('classroom_badges')->cascadeOnDelete();
                $table->dateTime('awarded_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();

                $table->unique(['user_id', 'badge_id'], 'classroom_user_badges_unique');
            });
        }

        if (! Schema::hasTable('classroom_xp_events')) {
            Schema::create('classroom_xp_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('source', 24)->comment('lesson|course|badge');
                $table->unsignedBigInteger('source_id');
                $table->integer('xp');
                $table->string('note', 200)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->unique(['user_id', 'source', 'source_id'], 'classroom_xp_once_unique');
                $table->index(['user_id', 'created_at'], 'classroom_xp_user_time_idx');
            });
        }

        $this->seedDefaults();
    }

    /**
     * หมวด + ตราสัญลักษณ์ตั้งต้น (เติมเฉพาะ key/slug ที่ยังไม่มี — ไม่ทับที่แอดมินแก้แล้ว)
     */
    private function seedDefaults(): void
    {
        $now = now();

        if (Schema::hasTable('classroom_categories')) {
            $categories = [
                ['name' => 'อบรมตามบทบาท', 'slug' => 'role-training', 'icon' => '🎓', 'sort_order' => 1],
                ['name' => 'ขายของออนไลน์', 'slug' => 'online-selling', 'icon' => '🛒', 'sort_order' => 2],
                ['name' => 'การตลาดและแอฟฟิลิเอต', 'slug' => 'marketing', 'icon' => '📣', 'sort_order' => 3],
                ['name' => 'ใช้งานแอป Thai Prompt', 'slug' => 'app-howto', 'icon' => '📱', 'sort_order' => 4],
            ];
            foreach ($categories as $row) {
                DB::table('classroom_categories')->insertOrIgnore($row + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (Schema::hasTable('classroom_badges')) {
            $badges = [
                ['key' => 'first-lesson', 'name' => 'ก้าวแรก', 'description' => 'เรียนจบบทเรียนแรก', 'icon' => '🌱', 'color' => 'emerald', 'rule' => 'lessons_completed', 'threshold' => 1, 'xp_reward' => 5, 'sort_order' => 1],
                ['key' => 'ten-lessons', 'name' => 'นักเรียนขยัน', 'description' => 'เรียนจบครบ 10 บท', 'icon' => '📚', 'color' => 'sky', 'rule' => 'lessons_completed', 'threshold' => 10, 'xp_reward' => 20, 'sort_order' => 2],
                ['key' => 'first-exercise', 'name' => 'ลองฝีมือ', 'description' => 'ทำแบบฝึกหัดผ่านครั้งแรก', 'icon' => '✍️', 'color' => 'teal', 'rule' => 'exercises_passed', 'threshold' => 1, 'xp_reward' => 5, 'sort_order' => 3],
                ['key' => 'first-course', 'name' => 'จบหลักสูตรแรก', 'description' => 'เรียนจบหลักสูตรแรก', 'icon' => '🎓', 'color' => 'violet', 'rule' => 'courses_completed', 'threshold' => 1, 'xp_reward' => 20, 'sort_order' => 4],
                ['key' => 'three-courses', 'name' => 'นักสะสมความรู้', 'description' => 'เรียนจบครบ 3 หลักสูตร', 'icon' => '🏆', 'color' => 'amber', 'rule' => 'courses_completed', 'threshold' => 3, 'xp_reward' => 50, 'sort_order' => 5],
                ['key' => 'perfect-exam', 'name' => 'เต็มร้อย', 'description' => 'สอบท้ายหลักสูตรได้คะแนนเต็ม', 'icon' => '💯', 'color' => 'rose', 'rule' => 'perfect_exam', 'threshold' => 1, 'xp_reward' => 30, 'sort_order' => 6],
                ['key' => 'streak-7', 'name' => 'เรียนต่อเนื่อง 7 วัน', 'description' => 'มีความคืบหน้าการเรียน 7 วันติดกัน', 'icon' => '🔥', 'color' => 'rose', 'rule' => 'streak_days', 'threshold' => 7, 'xp_reward' => 30, 'sort_order' => 7],
                ['key' => 'xp-500', 'name' => 'ผู้รู้ 500 XP', 'description' => 'สะสม XP ห้องเรียนครบ 500', 'icon' => '⭐', 'color' => 'amber', 'rule' => 'xp_total', 'threshold' => 500, 'xp_reward' => 0, 'sort_order' => 8],
            ];
            foreach ($badges as $row) {
                DB::table('classroom_badges')->insertOrIgnore($row + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // คอร์สอบรมตามบทบาท → กลุ่มผู้เรียน = บทบาทนั้น
        if (Schema::hasColumn('classroom_courses', 'audience')) {
            foreach (['seller', 'rider', 'buyer', 'partner'] as $role) {
                DB::table('classroom_courses')->where('role', $role)->update(['audience' => $role]);
            }
        }

        // คอร์สอบรมตามบทบาทที่มีอยู่แล้ว → ใส่หมวด "อบรมตามบทบาท" (เฉพาะคอร์สที่ยังไม่มีหมวด)
        if (Schema::hasColumn('classroom_courses', 'category_id')) {
            $roleCategoryId = DB::table('classroom_categories')->where('slug', 'role-training')->value('id');
            if ($roleCategoryId) {
                DB::table('classroom_courses')
                    ->whereIn('role', ['seller', 'rider', 'buyer', 'partner'])
                    ->whereNull('category_id')
                    ->update(['category_id' => $roleCategoryId]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_xp_events');
        Schema::dropIfExists('classroom_user_badges');
        Schema::dropIfExists('classroom_badges');
        Schema::dropIfExists('classroom_certificates');
        Schema::dropIfExists('classroom_exercise_attempts');
        Schema::dropIfExists('classroom_enrollments');

        if (Schema::hasTable('classroom_questions')) {
            Schema::table('classroom_questions', function (Blueprint $table) {
                if (Schema::hasColumn('classroom_questions', 'lesson_id')) {
                    $table->dropForeign('classroom_questions_lesson_fk');
                    $table->dropColumn('lesson_id');
                }
                foreach (['type', 'correct_indexes'] as $col) {
                    if (Schema::hasColumn('classroom_questions', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('classroom_lessons')) {
            Schema::table('classroom_lessons', function (Blueprint $table) {
                if (Schema::hasColumn('classroom_lessons', 'module_id')) {
                    $table->dropForeign('classroom_lessons_module_fk');
                    $table->dropColumn('module_id');
                }
                foreach (['type', 'summary', 'content', 'min_read_seconds', 'pass_percent', 'xp_reward'] as $col) {
                    if (Schema::hasColumn('classroom_lessons', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('classroom_modules');

        if (Schema::hasTable('classroom_courses')) {
            Schema::table('classroom_courses', function (Blueprint $table) {
                if (Schema::hasColumn('classroom_courses', 'category_id')) {
                    $table->dropForeign('classroom_courses_category_fk');
                    $table->dropColumn('category_id');
                }
                if (Schema::hasColumn('classroom_courses', 'seed_key')) {
                    $table->dropUnique('classroom_courses_seed_key_unique');
                }
                foreach (['audience', 'seed_key', 'level', 'cover_url', 'xp_reward', 'certificate_enabled', 'is_featured'] as $col) {
                    if (Schema::hasColumn('classroom_courses', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('classroom_categories');
    }
};
