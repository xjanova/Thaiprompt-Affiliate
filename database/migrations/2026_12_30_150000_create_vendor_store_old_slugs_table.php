<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ที่อยู่หน้าร้านเดิม (slug) — ร้านแก้ชื่อแล้วได้ slug ใหม่ แต่ QR และลิงก์ที่แจกไปแล้วยังถือของเก่า
     * เก็บไว้เพื่อพาคนที่สแกนไปที่อยู่ปัจจุบัน และกันร้านอื่นหยิบชื่อเดิมไปใช้
     */
    public function up(): void
    {
        if (! Schema::hasTable('vendor_store_old_slugs')) {
            Schema::create('vendor_store_old_slugs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vendor_store_id')->constrained('vendor_stores')->cascadeOnDelete();
                $table->string('slug')->unique('vendor_store_old_slugs_slug_unq');
                $table->timestamps();
            });
        }

        $this->recoverFromSavedCodes();
    }

    /**
     * ลบตารางที่อยู่หน้าร้านเดิม
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_store_old_slugs');
    }

    /**
     * ร้านที่แก้ชื่อไปก่อนมีตารางนี้: QR หน้าร้านที่เก็บในคลังยังถือลิงก์ /store/{ชื่อเดิม} คู่กับเลขร้าน
     * เป็นหลักฐานเดียวที่กู้ชื่อเดิมกลับมาได้ (รวมอันที่ลบจากคลังแล้ว เพราะอาจพิมพ์ไปแล้ว)
     */
    private function recoverFromSavedCodes(): void
    {
        if (! Schema::hasColumn('qr_barcodes', 'source_type')) {
            return;
        }

        DB::table('qr_barcodes')->where('source_type', 'store')->whereNotNull('source_id')
            ->select(['id', 'source_id', 'content'])
            ->chunkById(500, function ($codes) {
                foreach ($codes as $code) {
                    if (preg_match('~/store/([^/?#]+)$~', (string) $code->content, $match) !== 1) {
                        continue;
                    }

                    $slug = rawurldecode($match[1]);
                    // ชื่อนี้ยังมีร้านใช้อยู่ = ลิงก์ยังเปิดได้ตามปกติ
                    if (DB::table('vendor_stores')->where('store_slug', $slug)->exists()
                        || ! DB::table('vendor_stores')->where('id', $code->source_id)->exists()) {
                        continue;
                    }

                    DB::table('vendor_store_old_slugs')->insertOrIgnore([
                        'vendor_store_id' => $code->source_id,
                        'slug' => $slug,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }
};
