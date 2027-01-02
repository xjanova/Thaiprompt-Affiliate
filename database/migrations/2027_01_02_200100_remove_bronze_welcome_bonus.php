<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เจ้าของสั่ง 2027-01-02: เอาโบนัส 100 บาทของยศสำริดออก และเลิกเขียนว่ายศตำนานได้เงินอัตโนมัติ · รันซ้ำได้
     */
    public function up(): void
    {
        if (! Schema::hasTable('ranks') || ! Schema::hasTable('rank_bonuses')) {
            return;
        }

        DB::table('rank_bonuses')
            ->whereIn('rank_id', DB::table('ranks')->where('level', 1)->pluck('id'))
            ->where('bonus_type', 'one_time')
            ->where('name', 'Welcome Bonus')
            ->where('amount', 100)
            ->delete();

        // แก้เฉพาะข้อความตั้งต้นเดิม ข้อความที่แอดมินแก้เองแล้วไม่แตะ
        $texts = [
            ['ranks', 'description', 'The ultimate achievement! You are a LEGEND. One-time 1,000,000 THB auto-bonus!', 'The ultimate achievement! You are a LEGEND.'],
            ['ranks', 'description_th', 'ความสำเร็จสูงสุด! คุณคือตำนาน รับโบนัสอัตโนมัติ 1,000,000 บาท ครั้งเดียว!', 'ความสำเร็จสูงสุด! คุณคือตำนาน'],
            ['rank_bonuses', 'description', 'One-time automatic bonus of 1,000,000 THB upon reaching Legend rank', 'One-time bonus upon reaching Legend rank, paid after admin approval'],
            ['rank_bonuses', 'description_th', 'โบนัสอัตโนมัติ 1,000,000 บาท เมื่อเลื่อนสู่ระดับตำนาน (ได้รับครั้งเดียวเท่านั้น)', 'โบนัสเมื่อเลื่อนสู่ระดับตำนาน จ่ายครั้งเดียวหลังแอดมินอนุมัติ'],
        ];
        foreach ($texts as [$table, $column, $old, $new]) {
            DB::table($table)->where($column, $old)->update([$column => $new]);
        }
    }

    /**
     * ไม่คืนโบนัสที่เจ้าของสั่งเอาออก
     */
    public function down(): void
    {
        //
    }
};
