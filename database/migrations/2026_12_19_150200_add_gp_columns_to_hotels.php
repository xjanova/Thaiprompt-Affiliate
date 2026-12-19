<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * โรงแรม: GP คือส่วนที่บวกบนราคาห้อง ไม่มีค่าบริการแยก — เจ้าของสั่ง 2026-12-19
 *
 * - hotels.gp_rate: อัตรา GP ของโรงแรม (null = อัตรามาตรฐาน pricing.default_gp_rate)
 *   (hotels.commission_rate เดิมคือค่าคอม Affiliate ไม่ใช่ GP)
 * - hotel_bookings: เก็บ GP และเงินที่โรงแรมได้ ณ เวลาจอง
 */
return new class extends Migration
{
    /**
     * เพิ่มคอลัมน์ GP ของโรงแรมและการจอง
     */
    public function up(): void
    {
        if (Schema::hasTable('hotels') && ! Schema::hasColumn('hotels', 'gp_rate')) {
            Schema::table('hotels', function (Blueprint $table) {
                $table->decimal('gp_rate', 5, 2)->nullable()->after('commission_rate')
                    ->comment('อัตรา GP ที่บวกบนราคาห้อง (null = อัตรามาตรฐาน)');
            });
        }

        if (Schema::hasTable('hotel_bookings')) {
            Schema::table('hotel_bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('hotel_bookings', 'platform_gp_rate')) {
                    $table->decimal('platform_gp_rate', 5, 2)->nullable()->after('service_charge');
                }
                if (! Schema::hasColumn('hotel_bookings', 'platform_gp_amount')) {
                    $table->decimal('platform_gp_amount', 10, 2)->nullable()->after('platform_gp_rate');
                }
                if (! Schema::hasColumn('hotel_bookings', 'hotel_net_amount')) {
                    $table->decimal('hotel_net_amount', 10, 2)->nullable()->after('platform_gp_amount')
                        ->comment('เงินที่โรงแรมได้รับ (ราคาห้องหลังส่วนลด ไม่รวม GP และ VAT)');
                }
            });
        }
    }

    /**
     * ลบคอลัมน์ที่เพิ่ม
     */
    public function down(): void
    {
        if (Schema::hasTable('hotels') && Schema::hasColumn('hotels', 'gp_rate')) {
            Schema::table('hotels', fn (Blueprint $table) => $table->dropColumn('gp_rate'));
        }

        foreach (['platform_gp_rate', 'platform_gp_amount', 'hotel_net_amount'] as $column) {
            if (Schema::hasTable('hotel_bookings') && Schema::hasColumn('hotel_bookings', $column)) {
                Schema::table('hotel_bookings', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
