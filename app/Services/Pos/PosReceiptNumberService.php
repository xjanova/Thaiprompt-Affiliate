<?php

namespace App\Services\Pos;

use App\Models\PosTransaction;
use Illuminate\Support\Facades\DB;

/**
 * เลขใบเสร็จขายหน้าร้าน — ตัวออกเลขตัวเดียวของทุกหน้าขาย
 *
 * รูปแบบ RCP-{ร้าน}-{ปีเดือนวัน}-{ลำดับ 6 หลัก} นับใหม่ทุกวัน แยกรายร้าน
 *
 * เดิมสองหน้าขายออกเลขคนละรูปแบบ หน้าหนึ่งอ่าน 6 ตัวท้ายของใบล่าสุดมาบวกหนึ่ง
 * พอเจอเลขของอีกหน้าก็ได้เลขที่ใช้ไปแล้ว → บันทึกการขายไม่ได้อีกทั้งวัน
 */
class PosReceiptNumberService
{
    /**
     * ออกเลขถัดไปของร้าน — ล็อกแถวตัวนับไว้จนจบธุรกรรมการขาย สองเครื่องกดพร้อมกันได้เลขต่างกัน
     */
    public function next(?int $storeId): string
    {
        $storeId = (int) $storeId;

        return DB::transaction(function () use ($storeId) {
            $today = today()->toDateString();
            $counter = $this->lockCounter($storeId);

            // วันใหม่ (หรือร้านนี้เพิ่งใช้ตัวนับครั้งแรก) → ต่อจากเลขที่ใช้ไปแล้วของวันนี้
            $last = $counter->counter_date === $today
                ? (int) $counter->last_number
                : $this->highestUsed($storeId, $today);

            $this->save($storeId, $today, $last + 1);

            return $this->format($storeId, $today, $last + 1);
        });
    }

    /**
     * สร้างแถวตัวนับไว้ก่อนเริ่มธุรกรรมขาย (กันสองคำขอแรกของร้านแย่งกันสร้างจนติดล็อกกันเอง)
     */
    public function prepare(?int $storeId): void
    {
        $storeId = (int) $storeId;

        if (DB::table('pos_receipt_counters')->where('store_id', $storeId)->doesntExist()) {
            $this->createCounter($storeId);
        }
    }

    /**
     * ตั้งตัวนับให้ไม่ต่ำกว่าเลขที่ใช้ไปแล้วจริง — เรียกก่อนลองใหม่เมื่อเลขชนกัน
     */
    public function resync(?int $storeId): void
    {
        $storeId = (int) $storeId;

        DB::transaction(function () use ($storeId) {
            $today = today()->toDateString();
            $counter = $this->lockCounter($storeId);
            $last = $counter->counter_date === $today ? (int) $counter->last_number : 0;

            $this->save($storeId, $today, max($last, $this->highestUsed($storeId, $today)));
        });
    }

    private function lockCounter(int $storeId): object
    {
        $find = fn () => DB::table('pos_receipt_counters')->where('store_id', $storeId)->lockForUpdate()->first();

        if ($counter = $find()) {
            return $counter;
        }

        $this->createCounter($storeId);

        return $find();
    }

    private function createCounter(int $storeId): void
    {
        DB::table('pos_receipt_counters')->insertOrIgnore([
            'store_id' => $storeId,
            // วันที่เก่า = ยังไม่เคยออกเลข → next() จะอ่านเลขที่ใช้ไปแล้วของวันนี้ก่อน
            'counter_date' => '2000-01-01',
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function save(int $storeId, string $date, int $number): void
    {
        DB::table('pos_receipt_counters')->where('store_id', $storeId)->update([
            'counter_date' => $date,
            'last_number' => $number,
            'updated_at' => now(),
        ]);
    }

    /**
     * เลขสูงสุดที่ใช้ไปแล้วของร้านในวันนั้น — นับเฉพาะรูปแบบของตัวออกเลขนี้ (รวมบิลที่ถูกลบ เพราะเลขยังติด unique)
     */
    private function highestUsed(int $storeId, string $date): int
    {
        $prefix = $this->prefix($storeId, $date);

        $max = PosTransaction::withTrashed()
            ->where('receipt_number', 'like', $prefix.'%')
            ->selectRaw('MAX(CAST(SUBSTRING(receipt_number, ?) AS UNSIGNED)) as n', [strlen($prefix) + 1])
            ->value('n');

        return (int) $max;
    }

    private function format(int $storeId, string $date, int $number): string
    {
        return $this->prefix($storeId, $date).str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    private function prefix(int $storeId, string $date): string
    {
        return 'RCP-'.$storeId.'-'.str_replace('-', '', $date).'-';
    }
}
