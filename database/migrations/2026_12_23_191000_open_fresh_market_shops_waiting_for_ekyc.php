<?php

use App\Models\FreshMarketListing;
use App\Models\FreshMarketSeller;
use App\Services\FreshMarketOrderNotifier;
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
     * ร้านที่เจ้าของไม่เคยกดเปิดร้านเลย (opened_at ว่าง) → ตั้งสวิตช์หน้าร้านเป็น "ปิด" แล้วแจ้งให้กดเปิดเอง
     * เพราะแถวเดิมมีค่าเริ่มต้นเป็นเปิด ถ้าปล่อยไว้ ลูกค้าจะสั่งและจ่ายเงินได้ทันทีโดยที่เจ้าของยังไม่รู้ว่าร้านขายได้แล้ว
     * ร้านที่เจ้าของเคยกดเปิดเอง → เปิดค้างไว้ตามที่ตั้ง
     *
     * รันซ้ำได้: ร้านที่เปิดแล้วไม่เข้าเงื่อนไขอีก (ไม่ปิดร้านซ้ำ ไม่แจ้งซ้ำ)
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
        DB::table('fresh_market_sellers')->whereIn('id', $ids)->whereNull('opened_at')->update(['is_open' => false, 'closes_at' => null]);

        Log::info('FreshMarket: เปิดขายร้านที่ค้างรอยืนยันตัวตน (เลิกบังคับ eKYC ร้านตลาดสด)', ['seller_ids' => $ids->all()]);

        $this->tellOwners($ids->all());
    }

    /**
     * แจ้งเตือนในแอป (ไม่ใช่ LINE push) — ส่งไม่ออกไม่ทำให้การอัปเดตล้ม
     *
     * @param  array<int, int>  $ids
     */
    private function tellOwners(array $ids): void
    {
        FreshMarketSeller::with('user')
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->where('is_suspended', false)
            ->get()
            ->each(function (FreshMarketSeller $seller) {
                try {
                    app(FreshMarketOrderNotifier::class)->sellerAccountEvent(
                        $seller,
                        'ร้านของคุณเริ่มขายได้แล้ว',
                        'ร้านตลาดสดไม่ต้องยืนยันตัวตนก่อนขายแล้ว (ยืนยันเฉพาะตอนถอนเงิน) '.($seller->is_open
                            ? 'ลูกค้าเห็นร้าน '.$seller->shop_name.' และสั่งซื้อได้แล้ว'
                            : 'ตอนนี้ร้าน '.$seller->shop_name.' ยังปิดอยู่ กด "เปิดร้าน" เมื่อพร้อม ลูกค้าจึงจะสั่งได้')
                    );
                } catch (\Throwable $e) {
                    Log::warning('FreshMarket: แจ้งเจ้าของร้านที่เพิ่งเปิดขายไม่สำเร็จ', ['seller_id' => $seller->id, 'error' => $e->getMessage()]);
                }
            });
    }

    /**
     * ไม่ย้อน — แยกไม่ออกว่าร้านไหนเปิดเพราะ migration นี้หรือแอดมินยืนยันเอง และร้านอาจมีออเดอร์แล้ว
     */
    public function down(): void
    {
        //
    }
};
