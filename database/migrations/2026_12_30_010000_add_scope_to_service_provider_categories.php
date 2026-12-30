<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ขอบเขตงานที่ผู้รับงานเขียนเองต่อประเภทงาน: {does: ทำอะไรได้, not: ไม่รับอะไร} · null = ยังไม่ได้บอก
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_provider_categories', 'scope')) {
            Schema::table('service_provider_categories', function (Blueprint $table) {
                $table->json('scope')->nullable()->comment('ขอบเขตงานที่ลูกค้าเห็นก่อนเรียก {does, not}');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('service_provider_categories', 'scope')) {
            Schema::table('service_provider_categories', fn (Blueprint $table) => $table->dropColumn('scope'));
        }
    }
};
