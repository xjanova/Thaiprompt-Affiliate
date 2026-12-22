<?php

namespace Tests\Feature;

use App\Models\NFCCard;
use App\Models\NFCTransaction;
use App\Models\User;
use App\Support\AdminErrorText;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ข้อความผิดพลาดในหลังบ้านต้องไม่พา SQL/รายละเอียดระบบขึ้นจอ และบันทึกการเขียนบัตร NFC ต้องสำเร็จ
 */
class AdminErrorTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_our_own_thai_messages_reach_the_screen(): void
    {
        $this->assertSame('ยอดเงินไม่พอ', AdminErrorText::from(new \RuntimeException('ยอดเงินไม่พอ')));
        $this->assertSame('ลบบัตรไม่ได้: บัตรมียอดค้าง', AdminErrorText::from(new \RuntimeException('บัตรมียอดค้าง'), 'ลบบัตรไม่ได้'));

        // SQL ที่มีข้อมูลไทยอยู่ในค่า ก็ยังต้องไม่หลุด
        $sql = new QueryException('mysql', 'select * from users where name = ?', ['สมชาย'], new \PDOException('SQLSTATE[42S02] secret_table'));
        foreach ([$sql, new \RuntimeException('cURL error 7: https://api.example/?key=abc'), new \TypeError('ต้องเป็น int')] as $e) {
            $text = AdminErrorText::from($e, 'ลบบัตรไม่ได้');
            $this->assertStringStartsWith('ลบบัตรไม่ได้ กรุณาลองใหม่', $text);
            $this->assertStringNotContainsString($e->getMessage(), $text);
        }
    }

    public function test_nfc_write_log_is_saved_without_moving_money(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();

        $this->actingAs($admin)->postJson(route('admin.nfc-cards.save-nfc-write-log'), [
            'nfc_uid' => '04:AA:BB:CC',
            'template' => 'url',
            'data' => ['url' => 'https://example.test'],
            'records' => [['recordType' => 'url', 'data' => 'https://example.test']],
        ])->assertOk()->assertJsonPath('success', true);

        $card = NFCCard::where('nfc_uid', '04:AA:BB:CC')->firstOrFail();
        $this->assertSame('pending', $card->status); // แท็กใหม่ยังใช้จ่ายไม่ได้จนกว่าแอดมินเปิด
        $log = NFCTransaction::where('nfc_card_id', $card->id)->firstOrFail();
        $this->assertSame('verification', $log->type);
        $this->assertEquals($log->balance_before, $log->balance_after);
        $this->assertEquals(0, $log->amount);
    }
}
