<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 🔢 เลขสมาชิกต้องไม่ชนกับบัญชีที่ถูก soft-delete — แก้ 17 ธ.ค. 2026
 *
 * บั๊กเดิม: บัญชีล่าสุดถูกลบ (soft-delete) แต่ยังถือ member_number ไว้
 * generateMemberNumber() มองไม่เห็นแถวนั้น → แจกเลขเดิมซ้ำ
 * → insert ชน users_member_number_unique ทุกครั้ง → สมัครสมาชิกไม่ผ่านทั้งเว็บ
 *
 * @group auth
 */
class MemberNumberSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_member_number_skips_numbers_held_by_soft_deleted_users(): void
    {
        // member_number => null ให้ boot() สร้างเลขเอง เหมือนตอนสมัครจริง (factory ปกติใส่เลข TP ให้)
        $deleted = User::factory()->create(['role' => 'user', 'member_number' => null]);
        $heldNumber = $deleted->member_number;
        $this->assertNotEmpty($heldNumber);

        $deleted->delete();
        $this->assertSoftDeleted('users', ['id' => $deleted->id]);

        // เลขถัดไปต้องไม่ใช่เลขที่บัญชีที่ถูกลบถืออยู่
        $this->assertNotSame($heldNumber, User::generateMemberNumber());

        // และสร้างผู้ใช้ใหม่ได้จริง (เดิมพังด้วย Duplicate entry)
        $fresh = User::factory()->create(['role' => 'user', 'member_number' => null]);
        $this->assertNotSame($heldNumber, $fresh->member_number);
    }
}
