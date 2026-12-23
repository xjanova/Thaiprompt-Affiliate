<?php

use App\Models\FreshMarketListing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 🪪 (2026-12-23 เจ้าของสั่ง) ร้านตลาดสดไม่ต้องยืนยันตัวตน (eKYC) ก่อนขาย — เปิดขายร้านที่ค้างรอเจ้าของยืนยันตัวตนอยู่
     *
     * เปิดเฉพาะร้านที่ค้างเพราะด่าน eKYC เดิมจริง: ยังไม่ยืนยันร้าน + เจ้าของยังไม่ผ่านยืนยันตัวตน + เปิดอนุมัติร้านอัตโนมัติอยู่
     * ปิดอนุมัติอัตโนมัติ = ร้านรอแอดมินกดยืนยัน ไม่แตะ · ร้านที่ถูกระงับ/ปิดใช้งานยังมองไม่เห็นเหมือนเดิม
     *
     * รันซ้ำได้: ร้านที่เปิดแล้วไม่เข้าเงื่อนไขอีก
     */
    public function up(): void
    {
        if (! Schema::hasTable('fresh_market_sellers') || ! Schema::hasColumn('fresh_market_sellers', 'is_verified')) {
            return;
        }

        if (! FreshMarketListing::autoApproveSellers()) {
            return;
        }

        $ids = DB::table('fresh_market_sellers as s')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.is_verified', false)
            ->whereNull('s.deleted_at')
            ->where(fn ($q) => $q->whereNull('u.kyc_status')->orWhere('u.kyc_status', '!=', 'approved'))
            ->pluck('s.id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table('fresh_market_sellers')->whereIn('id', $ids)->update(['is_verified' => true, 'updated_at' => now()]);

        Log::info('FreshMarket: เปิดขายร้านที่ค้างรอยืนยันตัวตน (เลิกบังคับ eKYC ร้านตลาดสด)', ['seller_ids' => $ids->all()]);
    }

    /**
     * ไม่ย้อน — แยกไม่ออกว่าร้านไหนเปิดเพราะ migration นี้หรือแอดมินยืนยันเอง และร้านอาจมีออเดอร์แล้ว
     */
    public function down(): void
    {
        //
    }
};
