<?php

namespace Tests\Unit;

use App\Support\Wallet\TopupSlips;
use PHPUnit\Framework\TestCase;

/**
 * 🧾 สลิปหลายใบในบิลเติมเงินใบเดียว — ลำดับ ผลตรวจ เพดานยอดเติม และใบที่ยังไม่มีใครจัดการ
 */
class TopupSlipsTest extends TestCase
{
    /** @param  array<string, array>  $checks  path => ผลตรวจ */
    private function bill(array $checks): array
    {
        $metadata = ['original_amount' => 100];
        foreach ($checks as $path => $check) {
            $metadata = TopupSlips::push($metadata, ['path' => $path, 'sha256' => sha1($path), 'original_name' => $path]);
            if ($check !== []) {
                $metadata = TopupSlips::withCheck($metadata, $path, $check);
            }
        }

        return $metadata;
    }

    public function test_the_latest_slip_stays_in_the_old_place_and_earlier_ones_keep_their_result(): void
    {
        $metadata = $this->bill(['a.jpg' => ['decision' => 'review', 'code' => 'slipok_1007'], 'b.jpg' => []]);

        $this->assertSame('b.jpg', $metadata['slip_path']);
        $this->assertArrayNotHasKey('slip_check', $metadata, 'ผลตรวจของใบเก่าต้องไม่ติดไปกับใบใหม่');
        $this->assertSame(['a.jpg', 'b.jpg'], array_column(TopupSlips::all($metadata), 'path'));
        $this->assertSame([1, 2], array_column(TopupSlips::all($metadata), 'no'));
        $this->assertSame('slipok_1007', TopupSlips::find($metadata, 1)['check']['code']);
        $this->assertTrue(TopupSlips::find($metadata)['latest']);
        $this->assertNull(TopupSlips::find($metadata, 3));
    }

    public function test_a_late_result_is_written_to_the_slip_that_was_checked(): void
    {
        $metadata = TopupSlips::withCheck($this->bill(['a.jpg' => [], 'b.jpg' => []]), 'a.jpg', ['decision' => 'review']);

        $this->assertSame('review', TopupSlips::find($metadata, 1)['check']['decision']);
        $this->assertSame([], TopupSlips::find($metadata, 2)['check']);
    }

    public function test_an_old_bill_with_one_slip_still_works(): void
    {
        $metadata = ['original_amount' => 100, 'slip_path' => 'old.jpg', 'slip_check' => ['decision' => 'review', 'slip_amount' => 150]];

        $this->assertCount(1, TopupSlips::all($metadata));
        $this->assertSame(150.0, TopupSlips::creditCap($metadata, 100));
        $this->assertSame([], TopupSlips::all(null));
        $this->assertSame(100.0, TopupSlips::creditCap(null, 100));
    }

    public function test_the_credit_cap_adds_real_transfers_only(): void
    {
        // โอนสองครั้ง: อ่านยอดไม่ได้หนึ่งใบ (นับเท่ายอดที่แจ้ง) + อ่านได้ 250.41
        $this->assertSame(500.41, TopupSlips::creditCap($this->bill([
            'a.jpg' => ['decision' => 'review'],
            'b.jpg' => ['decision' => 'review', 'slip_amount' => 250.41, 'trans_ref' => 'R2'],
        ]), 250));

        // รูปสองภาพของการโอนครั้งเดียวกัน / ใบที่ใช้ไปแล้ว / ใบที่โอนเข้าบัญชีอื่น ไม่นับเพิ่ม
        $this->assertSame(250.41, TopupSlips::creditCap($this->bill([
            'a.jpg' => ['decision' => 'duplicate', 'slip_amount' => 900],
            'b.jpg' => ['decision' => 'review', 'code' => 'slipok_1014', 'slip_amount' => 900],
            'c.jpg' => ['decision' => 'review', 'slip_amount' => 250.41, 'trans_ref' => 'R1'],
            'd.jpg' => ['decision' => 'review', 'slip_amount' => 250.41, 'trans_ref' => 'R1'],
        ]), 250));
    }

    public function test_other_slips_are_reported_after_the_bill_is_paid(): void
    {
        $two = ['a.jpg' => ['decision' => 'review'], 'b.jpg' => ['decision' => 'approved', 'slip_amount' => 250.41, 'trans_ref' => 'R2']];
        $this->assertSame(['slips' => 1, 'amount' => 0.0], TopupSlips::leftover($this->bill($two)));

        // แอดมินอนุมัติบนเว็บเห็นครบทุกใบแล้ว → ไม่มีของค้าง · บิลใบเดียว → ไม่มีของค้าง
        $this->assertNull(TopupSlips::leftover($this->bill($two) + ['admin_approval' => ['by' => 1]]));
        $this->assertNull(TopupSlips::leftover($this->bill(['a.jpg' => ['decision' => 'review']])));

        // ภาพที่สองของการโอนครั้งเดียวกันไม่ใช่เงินอีกก้อน
        $this->assertNull(TopupSlips::leftover($this->bill([
            'a.jpg' => ['decision' => 'review', 'slip_amount' => 100, 'trans_ref' => 'R1'],
            'b.jpg' => ['decision' => 'approved', 'slip_amount' => 100, 'trans_ref' => 'R1'],
        ])));
    }
}
