<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🏅 ของแต่งเกียรติยศ (สีชื่อ · ป้ายข้างชื่อ · กรอบรูป) + PIN ยืนยันการส่งของขวัญ (2026-12-20)
 *
 * - gift_items.kind/style/duration_days  ใช้แคตตาล็อกเดียวกับสติ๊กเกอร์ (sticker|name_color|badge|frame)
 *                                         ราคา/การตัดเงิน/เพดาน/idempotency ใช้เส้นทางเดียวกับ GiftService
 * - user_cosmetics                        ตู้ของแต่งของผู้รับ (ได้จากใคร · หมดอายุเมื่อไร · สวมอยู่ไหม · ถูกเพิกถอนไหม)
 *                                         gift_send_id ไม่ซ้ำ = การส่ง 1 ครั้งให้ของได้ชิ้นเดียว (กดซ้ำไม่ได้ของซ้ำ)
 * - settings กลุ่ม gifts                  ส่วนแบ่งผู้รับของแต่ง · จำนวนป้ายที่สวมได้ · PIN (เปิด/ยอดขั้นต่ำที่ต้องใส่)
 *
 * ⚠️ เพิ่มคอลัมน์ในตารางเดิม → ห้าม hasTable()+return (เช็คทีละคอลัมน์)
 */
return new class extends Migration
{
    /** ค่าตั้งเริ่มต้น (คีย์ => [ค่า, ชนิด]) — ต้องตรงกับ GiftSettings::DEFAULTS */
    private const SETTINGS = [
        'gifts.cosmetic_recipient_percent' => ['0', 'float'],
        'gifts.max_badges' => ['2', 'integer'],
        'gifts.pin_required' => ['1', 'boolean'],
        'gifts.pin_min_amount' => ['0', 'float'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('gift_items')) {
            Schema::table('gift_items', function (Blueprint $table) {
                if (! Schema::hasColumn('gift_items', 'kind')) {
                    // sticker = สติ๊กเกอร์เดิม · name_color/badge/frame = ของแต่งเกียรติยศ (ซื้อให้คนอื่นเท่านั้น)
                    $table->string('kind', 20)->default('sticker')->after('code');
                }
                if (! Schema::hasColumn('gift_items', 'style')) {
                    // {colors: ['#RRGGBB', …], effect: shimmer|glow|pulse|spin|bounce|none} — ตรวจรูปแบบที่ CosmeticStyles
                    $table->json('style')->nullable()->after('animation');
                }
                if (! Schema::hasColumn('gift_items', 'duration_days')) {
                    // null = ถาวร · ตัวเลข = ใช้ได้กี่วันนับจากวันที่ได้รับ
                    $table->unsignedSmallInteger('duration_days')->nullable()->after('style');
                }
            });

            if (! $this->hasIndex('gift_items', 'gift_items_kind_active_idx')) {
                Schema::table('gift_items', function (Blueprint $table) {
                    $table->index(['kind', 'is_active', 'sort_order'], 'gift_items_kind_active_idx');
                });
            }

            // ของแต่งชุดเริ่มต้น (prod รัน migrate อย่างเดียว) — ใส่เฉพาะ code ที่ยังไม่มี
            if (class_exists(\Database\Seeders\GiftItemSeeder::class)) {
                \Database\Seeders\GiftItemSeeder::seedCosmetics();
            }
        }

        if (! Schema::hasTable('user_cosmetics')) {
            Schema::create('user_cosmetics', function (Blueprint $table) {
                $table->id();
                // เจ้าของ = ผู้รับของขวัญ
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('gift_item_id')->nullable()->constrained('gift_items')->nullOnDelete();
                // การส่ง 1 ครั้ง = ของ 1 ชิ้น (unique กันให้ของซ้ำเมื่อคำขอซ้ำ)
                $table->unsignedBigInteger('gift_send_id')->nullable()->unique('user_cosmetics_send_unique');
                $table->foreignId('giver_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('kind', 20); // name_color|badge|frame
                // ภาพรวมตอนได้รับ (ชื่อ/อีโมจิ/สี/เอฟเฟกต์) — แอดมินแก้แคตตาล็อกภายหลัง ของที่ได้ไปแล้วไม่เพี้ยน
                $table->json('snapshot');
                $table->timestamp('expires_at')->nullable(); // null = ถาวร
                $table->boolean('is_equipped')->default(false);
                $table->timestamp('equipped_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->string('revoke_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['user_id', 'is_equipped'], 'user_cosmetics_equipped_idx');
                $table->index(['user_id', 'kind'], 'user_cosmetics_kind_idx');
                $table->index(['is_equipped', 'expires_at'], 'user_cosmetics_expiry_idx');
            });
        }

        if (Schema::hasTable('settings')) {
            foreach (self::SETTINGS as $key => [$value, $type]) {
                // ไม่ทับค่าที่แอดมินตั้งไว้แล้ว
                if (DB::table('settings')->where('key', $key)->exists()) {
                    continue;
                }

                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $value,
                    'type' => $type,
                    'group' => 'gifts',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_cosmetics');

        if (Schema::hasTable('gift_items')) {
            // ของแต่งไม่มีความหมายเมื่อไม่มีคอลัมน์ kind — ลบเฉพาะที่ยังไม่มีประวัติการส่ง
            if (Schema::hasColumn('gift_items', 'kind') && Schema::hasTable('gift_sends')) {
                DB::table('gift_items')->where('kind', '!=', 'sticker')
                    ->whereNotIn('id', DB::table('gift_sends')->whereNotNull('gift_item_id')->select('gift_item_id'))
                    ->delete();
            }

            if ($this->hasIndex('gift_items', 'gift_items_kind_active_idx')) {
                Schema::table('gift_items', fn (Blueprint $table) => $table->dropIndex('gift_items_kind_active_idx'));
            }

            Schema::table('gift_items', function (Blueprint $table) {
                foreach (['duration_days', 'style', 'kind'] as $column) {
                    if (Schema::hasColumn('gift_items', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        try {
            return collect(Schema::getIndexes($table))->contains(fn ($i) => ($i['name'] ?? '') === $index);
        } catch (\Throwable) {
            return false;
        }
    }
};
