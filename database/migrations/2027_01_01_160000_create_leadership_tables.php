<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * แผง CEO และแผงผู้จัดการเขต (เจ้าของสั่ง 2027-01-01): งานที่มอบหมาย ประกาศ และการอ่านประกาศ
 * + ดัชนีออเดอร์รายอำเภอ ให้นับบิลของเขตได้โดยไม่ไล่ทั้งตาราง
 */
return new class extends Migration
{
    use SafeMigration;

    public function up(): void
    {
        if (! Schema::hasTable('leadership_tasks')) {
            Schema::create('leadership_tasks', function (Blueprint $table) {
                $table->id();
                $table->uuid('batch'); // มอบงานครั้งเดียวให้หลายคน = เลขเดียวกัน (กดส่งซ้ำไม่สร้างงานซ้ำ)
                $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
                $table->foreignId('assigned_to')->constrained('users')->onDelete('cascade');
                $table->string('title', 150);
                $table->text('details')->nullable();
                $table->boolean('urgent')->default(false);
                $table->date('due_date')->nullable();
                $table->string('status', 12)->default('todo'); // todo · doing · done · cancelled
                $table->text('report')->nullable(); // รายงานผลจากผู้รับงาน
                $table->timestamp('done_at')->nullable();
                $table->timestamps();

                $table->unique(['batch', 'assigned_to'], 'leadership_tasks_batch_user');
                $table->index(['assigned_to', 'status', 'due_date'], 'leadership_tasks_user_idx');
                $table->index(['status', 'due_date'], 'leadership_tasks_status_idx');
            });
        }

        if (! Schema::hasTable('leadership_announcements')) {
            Schema::create('leadership_announcements', function (Blueprint $table) {
                $table->id();
                $table->uuid('batch')->unique();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('title', 150);
                $table->text('body');
                $table->string('audience', 12)->default('approved'); // approved = อนุมัติแล้ว · all = รวมคนที่ถือเขตรออนุมัติ
                $table->boolean('pinned')->default(false);
                $table->timestamps();

                $table->index(['audience', 'id'], 'leadership_ann_audience_idx');
            });
        }

        if (! Schema::hasTable('leadership_announcement_reads')) {
            Schema::create('leadership_announcement_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('announcement_id')->constrained('leadership_announcements')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->timestamp('read_at');

                $table->unique(['announcement_id', 'user_id'], 'leadership_ann_reads_unique');
            });
        }

        $this->safeAddIndex('orders', ['zone_amp_code', 'created_at'], 'orders_zone_created_idx');
        $this->safeAddIndex('fresh_market_orders', ['zone_amp_code', 'created_at'], 'fm_orders_zone_created_idx');
    }

    public function down(): void
    {
        $this->safeDropIndex('fresh_market_orders', 'fm_orders_zone_created_idx');
        $this->safeDropIndex('orders', 'orders_zone_created_idx');
        Schema::dropIfExists('leadership_announcement_reads');
        Schema::dropIfExists('leadership_announcements');
        Schema::dropIfExists('leadership_tasks');
    }
};
