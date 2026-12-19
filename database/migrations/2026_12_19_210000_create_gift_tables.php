<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🎁 ระบบทิป + สติ๊กเกอร์ของขวัญ (2026-12-19)
 *
 * ผู้ซื้อกดสติ๊กเกอร์ (หัวใจ ดอกไม้ รถสปอร์ต ปลาวาฬ …) หรือทิปเป็นเงินให้ไรเดอร์/ร้าน
 * และใช้ชุดเดียวกันส่งของขวัญให้ผู้ไลฟ์สด
 *
 * - gift_items   แคตตาล็อกสติ๊กเกอร์ (ราคาคิดจากตารางนี้เสมอ ไม่เชื่อราคาจากเครื่องลูกข่าย)
 * - gift_sends   สมุดบัญชีการส่งทุกครั้ง (idempotency_key ไม่ซ้ำ = กดซ้ำไม่ตัดเงินซ้ำ)
 * - live_comments.gift / gift_send_id  บรรทัดของขวัญในห้องไลฟ์ (คนดูทุกคนเห็นผ่าน polling เดิม)
 * - settings กลุ่ม gifts  ค่าธรรมเนียม / ขั้นต่ำ / เพดานต่อครั้ง-ต่อวัน (แอดมินแก้ได้)
 */
return new class extends Migration
{
    /** ค่าตั้งเริ่มต้น (คีย์ => [ค่า, ชนิด]) — ต้องตรงกับ GiftSettings::DEFAULTS */
    private const SETTINGS = [
        'gifts.enabled' => ['1', 'boolean'],
        'gifts.platform_fee_percent' => ['20', 'float'],
        'gifts.tip_fee_percent' => ['0', 'float'],
        'gifts.tip_min' => ['10', 'float'],
        'gifts.max_per_send' => ['10000', 'float'],
        'gifts.max_per_day' => ['20000', 'float'],
        'gifts.max_quantity' => ['99', 'integer'],
        'gifts.tip_window_days' => ['7', 'integer'],
        'gifts.rate_per_minute' => ['20', 'integer'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('gift_items')) {
            Schema::create('gift_items', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name_th', 100);
                $table->string('emoji', 16);
                // คีย์แอนิเมชัน: heart|flower|coffee|bouquet|sports_car|whale|rocket (ไม่รู้จัก = ระเบิดตามระดับ)
                $table->string('animation', 40)->default('burst');
                $table->decimal('price_thb', 12, 2);
                $table->string('tier', 20)->default('small'); // small|medium|large|legendary
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['is_active', 'sort_order'], 'gift_items_active_sort_idx');
            });
        }

        // ใส่สติ๊กเกอร์ชุดเริ่มต้น (prod รัน migrate อย่างเดียว ไม่รัน seeder) — ใส่เฉพาะ code ที่ยังไม่มี
        if (class_exists(\Database\Seeders\GiftItemSeeder::class)) {
            \Database\Seeders\GiftItemSeeder::seedDefaults();
        }

        if (! Schema::hasTable('gift_sends')) {
            Schema::create('gift_sends', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sender_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('recipient_role', 20); // rider|store|host
                // null = ทิปเป็นเงินเปล่าๆ
                $table->foreignId('gift_item_id')->nullable()->constrained('gift_items')->nullOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 12, 2);
                $table->decimal('amount_total', 12, 2);
                $table->decimal('fee_percent', 5, 2)->default(0);
                $table->decimal('platform_fee', 12, 2)->default(0);
                $table->decimal('recipient_amount', 12, 2);
                $table->string('context_type', 30); // rider_job|order|fresh_market_order|live_session
                $table->unsignedBigInteger('context_id');
                $table->string('message', 140)->nullable();
                $table->string('idempotency_key', 80)->unique();
                $table->string('status', 20)->default('completed');
                $table->unsignedBigInteger('sender_wallet_transaction_id')->nullable();
                $table->unsignedBigInteger('recipient_wallet_transaction_id')->nullable();
                $table->unsignedBigInteger('platform_transaction_id')->nullable();
                // ภาพรวมสติ๊กเกอร์ตอนส่ง (ชื่อ/อีโมจิ/แอนิเมชัน) — แคตตาล็อกเปลี่ยนภายหลังประวัติไม่เพี้ยน
                $table->json('gift_snapshot')->nullable();
                $table->timestamps();

                $table->index(['recipient_user_id', 'created_at'], 'gift_sends_recipient_idx');
                $table->index(['sender_user_id', 'created_at'], 'gift_sends_sender_idx');
                $table->index(['context_type', 'context_id'], 'gift_sends_context_idx');
            });
        }

        if (Schema::hasTable('live_comments')) {
            Schema::table('live_comments', function (Blueprint $table) {
                if (! Schema::hasColumn('live_comments', 'gift_send_id')) {
                    $table->unsignedBigInteger('gift_send_id')->nullable()->after('is_hidden');
                }
                if (! Schema::hasColumn('live_comments', 'gift')) {
                    $table->json('gift')->nullable()->after('gift_send_id');
                }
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
        if (Schema::hasTable('live_comments')) {
            Schema::table('live_comments', function (Blueprint $table) {
                foreach (['gift', 'gift_send_id'] as $column) {
                    if (Schema::hasColumn('live_comments', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('gift_sends');
        Schema::dropIfExists('gift_items');

        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();
        }
    }
};
