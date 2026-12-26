<?php

use Database\Migrations\Concerns\SafeMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use SafeMigration;

    /**
     * 💸 คืนเงินบางส่วน (ตลาดสด + ร้านค้า e-commerce) — 2026-10-10
     *
     * ตารางใหม่:
     *  - order_refunds          ทุกครั้งที่คืนเงิน 1 แถว (ยอดต่อรายการ + ทุกขาเงินที่ย้อน + idempotency key)
     *  - order_refund_requests  คำขอคืนเงินจากผู้ซื้อ (เหตุผล + รูป) / ร้านขอคืนหลังปล่อยเงิน → รอร้าน/แอดมินอนุมัติ
     *
     * คอลัมน์ใหม่ (ไม่แตะ enum/สถานะเดิม):
     *  - fresh_market_orders: refund_status (partial|full), refunded_delivery_amount, last_refunded_at
     *  - fresh_market_order_items: refunded_quantity, refunded_amount
     *  - orders: refunded_amount, refund_status, last_refunded_at
     *  - order_items: refunded_quantity, refunded_amount
     *
     * ⚠️ คอลัมน์เวลาทุกตัว nullable — ห้าม timestamp() เปล่า (MariaDB บน prod เติม ON UPDATE ให้)
     */
    public function up(): void
    {
        $this->safeCreateTable('order_refunds', function (Blueprint $table) {
            $table->id();

            // ช่องทาง: fresh_market (fresh_market_orders) | shop (orders) — order_id ชี้ตารางตามช่องทาง (ไม่ทำ FK)
            $table->string('channel', 20);
            $table->unsignedBigInteger('order_id');
            $table->string('order_number', 40)->nullable();
            $table->unsignedBigInteger('buyer_id')->nullable();
            $table->unsignedBigInteger('request_id')->nullable();

            // กันคืนซ้ำเมื่อกดซ้ำ/แอปส่งซ้ำ — key เดียวกันต่อออเดอร์ = คืนรายการเดิม
            $table->string('idempotency_key', 100);

            // before_release = ระบบยังพักเงินอยู่ · seller_cash = COD นัดรับร้านถือเงินสด · after_release = ปล่อยเงินให้ร้านแล้ว
            $table->string('phase', 20);
            $table->boolean('is_full')->default(false);

            // ยอดที่ผู้ซื้อได้คืน
            $table->decimal('items_amount', 12, 2)->default(0);
            $table->decimal('extra_amount', 12, 2)->default(0);
            // ใครออกเงินชดเชย: seller (ร้านกด) | platform (แอดมินกด) · คืนสต็อกไหม (ผู้กดเลือกเอง)
            $table->string('extra_funded_by', 20)->nullable();
            $table->boolean('restocked')->default(false);
            $table->decimal('delivery_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);

            // ขาเงินที่ย้อน (ทุกยอดมีรายการบัญชีรองรับใน ledger)
            $table->decimal('gp_reversed', 12, 2)->default(0);
            $table->decimal('vat_reversed', 12, 2)->default(0);
            $table->decimal('pool_reversed', 12, 2)->default(0);
            $table->decimal('cashback_clawback', 12, 2)->default(0);
            $table->decimal('seller_held_reduced', 12, 2)->default(0);
            $table->decimal('seller_wallet_clawback', 12, 2)->default(0);
            $table->decimal('seller_debt', 12, 2)->default(0);
            $table->decimal('referral_clawback', 12, 2)->default(0);
            // ส่วนแบ่ง GP (CEO/คีย์แมน/20 ชั้น) + ค่าแนะนำที่เรียกคืนตามสัดส่วน
            $table->decimal('share_clawback', 12, 2)->default(0);
            $table->decimal('platform_borne', 12, 2)->default(0);

            // วิธีคืน: wallet (อัตโนมัติ) | manual (แอดมินโอนเอง — เช่น จ่ายด้วยเหรียญ)
            $table->string('refund_method', 20)->default('wallet');
            $table->string('payout_status', 20)->default('completed');
            $table->string('payout_reference', 255)->nullable();
            $table->unsignedBigInteger('payout_marked_by')->nullable();
            $table->timestamp('payout_marked_at')->nullable();

            $table->string('initiated_role', 20);
            $table->unsignedBigInteger('initiated_by')->nullable();
            $table->text('reason')->nullable();

            // รายละเอียดต่อรายการ + รายการบัญชีที่สร้าง
            $table->json('lines')->nullable();
            $table->json('ledger')->nullable();

            $table->timestamps();

            $table->unique(['channel', 'order_id', 'idempotency_key'], 'order_refunds_idem_unique');
            $table->index(['channel', 'order_id'], 'order_refunds_order_idx');
            $table->index('buyer_id', 'order_refunds_buyer_idx');
            $table->index('payout_status', 'order_refunds_payout_idx');
        });

        $this->safeCreateTable('order_refund_requests', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->unsignedBigInteger('order_id');
            $table->string('order_number', 40)->nullable();
            $table->unsignedBigInteger('buyer_id');
            // ผู้ขายที่ต้องตรวจ (ตลาดสด = เจ้าของร้าน · ร้านค้า = ผู้ขายของรายการ ถ้ามีร้านเดียว)
            $table->unsignedBigInteger('seller_user_id')->nullable();

            // ใครยื่น: buyer (ขอคืนเงิน) | seller (ร้านขอคืนหลังปล่อยเงิน → รอแอดมิน)
            $table->string('requested_role', 20)->default('buyer');
            $table->unsignedBigInteger('requested_by')->nullable();

            // pending → (ร้านอนุมัติ/แอดมินอนุมัติ) approved | rejected · escalated = รอแอดมิน · cancelled
            $table->string('status', 20)->default('pending');
            $table->text('reason');
            $table->string('photo_path', 255)->nullable();
            $table->json('requested_lines')->nullable();
            $table->decimal('requested_amount', 12, 2)->nullable();
            $table->boolean('refund_delivery')->default(false);

            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->string('reviewed_role', 20)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->unsignedBigInteger('refund_id')->nullable();

            $table->timestamps();

            $table->index(['channel', 'order_id'], 'order_refund_req_order_idx');
            $table->index('status', 'order_refund_req_status_idx');
            $table->index(['seller_user_id', 'status'], 'order_refund_req_seller_idx');
            $table->index('buyer_id', 'order_refund_req_buyer_idx');
        });

        if (Schema::hasTable('fresh_market_orders')) {
            Schema::table('fresh_market_orders', function (Blueprint $table) {
                $this->safeAddColumn($table, 'fresh_market_orders', 'refund_status', function (Blueprint $t) {
                    $t->string('refund_status', 20)->nullable();
                });
                $this->safeAddColumn($table, 'fresh_market_orders', 'refunded_delivery_amount', function (Blueprint $t) {
                    $t->decimal('refunded_delivery_amount', 10, 2)->default(0);
                });
                $this->safeAddColumn($table, 'fresh_market_orders', 'last_refunded_at', function (Blueprint $t) {
                    $t->timestamp('last_refunded_at')->nullable();
                });
            });
        }

        if (Schema::hasTable('fresh_market_order_items')) {
            Schema::table('fresh_market_order_items', function (Blueprint $table) {
                $this->safeAddColumn($table, 'fresh_market_order_items', 'refunded_quantity', function (Blueprint $t) {
                    $t->unsignedInteger('refunded_quantity')->default(0);
                });
                $this->safeAddColumn($table, 'fresh_market_order_items', 'refunded_amount', function (Blueprint $t) {
                    $t->decimal('refunded_amount', 10, 2)->default(0);
                });
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                $this->safeAddColumn($table, 'orders', 'refunded_amount', function (Blueprint $t) {
                    $t->decimal('refunded_amount', 12, 2)->default(0);
                });
                $this->safeAddColumn($table, 'orders', 'refund_status', function (Blueprint $t) {
                    $t->string('refund_status', 20)->nullable();
                });
                $this->safeAddColumn($table, 'orders', 'last_refunded_at', function (Blueprint $t) {
                    $t->timestamp('last_refunded_at')->nullable();
                });
            });
        }

        if (Schema::hasTable('order_items')) {
            Schema::table('order_items', function (Blueprint $table) {
                $this->safeAddColumn($table, 'order_items', 'refunded_quantity', function (Blueprint $t) {
                    $t->unsignedInteger('refunded_quantity')->default(0);
                });
                $this->safeAddColumn($table, 'order_items', 'refunded_amount', function (Blueprint $t) {
                    $t->decimal('refunded_amount', 12, 2)->default(0);
                });
            });
        }
    }

    /**
     * ถอดตาราง/คอลัมน์ของระบบคืนเงินบางส่วน
     */
    public function down(): void
    {
        $this->safeDropColumn('order_items', ['refunded_quantity', 'refunded_amount']);
        $this->safeDropColumn('orders', ['refunded_amount', 'refund_status', 'last_refunded_at']);
        $this->safeDropColumn('fresh_market_order_items', ['refunded_quantity', 'refunded_amount']);
        $this->safeDropColumn('fresh_market_orders', ['refund_status', 'refunded_delivery_amount', 'last_refunded_at']);
        $this->safeDropTable('order_refund_requests');
        $this->safeDropTable('order_refunds');
    }
};
