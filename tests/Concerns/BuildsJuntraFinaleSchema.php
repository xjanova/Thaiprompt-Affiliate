<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ตารางของบทสรุปสุดท้าย (Grand Finale) — บิล Celtic ของบอท + คำถาม + คลังไพ่ + ตาราง juntra_finales
 *
 * ต่อจาก BuildsJuntraServerSchema (sqlite :memory: เท่านั้น ห้ามแตะ MySQL ในเครื่อง)
 * คอลัมน์ของ fortune_readings เติมเฉพาะที่ตัวสร้าง prompt บทสรุปอ่านจริง
 */
trait BuildsJuntraFinaleSchema
{
    use BuildsJuntraServerSchema;

    /**
     * ไพ่ 10 ใบที่เทสต์ใช้ — [name_en, name_th] (ชื่ออังกฤษตรงกับคลังของบอท/สำรับที่เว็บนำเข้า)
     *
     * @var array<int,array{0:string,1:string}>
     */
    protected array $finaleDeck = [
        ['The Fool', 'คนโง่'],
        ['The Magician', 'นักมายากล'],
        ['The High Priestess', 'นักบวชหญิง'],
        ['The Empress', 'จักรพรรดินี'],
        ['The Emperor', 'จักรพรรดิ'],
        ['The Lovers', 'คู่รัก'],
        ['The Chariot', 'รถศึก'],
        ['Strength', 'พลัง'],
        ['The Hermit', 'ฤๅษี'],
        ['The Sun', 'พระอาทิตย์'],
    ];

    protected function buildJuntraFinaleSchema(): void
    {
        $this->buildJuntraServerSchema();

        Schema::table('fortune_readings', function (Blueprint $table) {
            $table->unsignedBigInteger('fortune_page_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('facebook_user_id')->nullable();
            $table->string('facebook_user_name')->nullable();
            $table->string('platform')->nullable();
            $table->string('platform_user_id')->nullable();
            $table->text('questions')->nullable();
            $table->text('user_profile')->nullable();
            $table->longText('conversation_state')->nullable();
            $table->longText('deep_response')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('birth_time')->nullable();
            $table->string('birth_time_source')->nullable();
            $table->string('birth_province')->nullable();
            $table->string('birth_province_source')->nullable();
            $table->unsignedInteger('tokens_used')->nullable();
            $table->decimal('amount_paid', 10, 2)->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->string('response_type')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->unsignedInteger('celtic_questions_used')->nullable();
        });

        Schema::create('fortune_celtic_questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('fortune_reading_id');
            $table->unsignedInteger('sequence');
            $table->text('question');
            $table->longText('response')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tarot_cards', function (Blueprint $table) {
            $table->id();
            $table->string('name_en');
            $table->string('name_th')->nullable();
            $table->string('type')->nullable();
            $table->string('suit')->nullable();
            $table->unsignedInteger('number')->nullable();
            $table->text('upright_meaning_th')->nullable();
            $table->text('reversed_meaning_th')->nullable();
            $table->string('image_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // ตารางจริงของงานนี้ — รัน migration ไฟล์จริง
        (require database_path('migrations/2026_11_30_120000_create_juntra_finales_table.php'))->up();

        foreach ($this->finaleDeck as $i => [$en, $th]) {
            DB::table('tarot_cards')->insert([
                'name_en' => $en,
                'name_th' => $th,
                'type' => 'major_arcana',
                'number' => $i,
                'upright_meaning_th' => "ความหมายตั้งตรงของ{$th}",
                'reversed_meaning_th' => "ความหมายกลับหัวของ{$th}",
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
