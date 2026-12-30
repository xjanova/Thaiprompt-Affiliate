<?php

namespace Tests\Feature;

use App\Models\NFCCard;
use App\Models\TarotCelticPositionMeaning;
use App\Models\User;
use Database\Seeders\TarotCelticPositionMeaningsSeeder;
use Database\Seeders\TarotSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * ค่าที่ seeder และโมเดลเขียน ต้องใส่ลงคอลัมน์จริงได้
 *
 * เดิม db:seed บนฐานข้อมูลใหม่ล้มด้วย "Data truncated" สองจุด:
 * emotional_tone ของคำทำนาย Celtic Cross และสถานะ suspended ของบัตร NFC
 */
class SeederColumnValuesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function every_celtic_cross_meaning_file_seeds(): void
    {
        $this->seed(TarotSystemSeeder::class);
        $this->seed(TarotCelticPositionMeaningsSeeder::class);

        $files = File::glob(database_path('data/tarot/celtic-cross/*.json'));

        // ไพ่ละ 100 คำทำนาย (10 ตำแหน่ง × 2 ทิศ × 5 หมวด)
        $this->assertSame(count($files) * 100, TarotCelticPositionMeaning::count());

        // เก็บโทนตามที่ไฟล์เขียนไว้ ไม่บีบให้เหลือชุดค่าเดิม
        $this->assertTrue(TarotCelticPositionMeaning::where('emotional_tone', 'challenging')->exists());
        $this->assertTrue(TarotCelticPositionMeaning::where('emotional_tone', 'หวังและกลัว')->exists());
    }

    #[Test]
    public function every_nfc_card_status_can_be_saved(): void
    {
        $card = NFCCard::forceCreate([
            'card_number' => '5899000000000001',
            'user_id' => User::factory()->create()->id,
            'encrypted_data' => 'enc',
            'encryption_key_hash' => 'hash',
            'card_signature' => 'sig',
        ]);

        $statuses = array_filter(
            (new ReflectionClass(NFCCard::class))->getConstants(),
            fn (string $name): bool => str_starts_with($name, 'STATUS_'),
            ARRAY_FILTER_USE_KEY
        );

        foreach ($statuses as $status) {
            $card->update(['status' => $status]);

            $this->assertSame($status, $card->fresh()->status);
        }

        $this->assertTrue($card->suspend('บัตรหาย'));
        $this->assertSame('พักการใช้งาน', $card->fresh()->status_label);
        $this->assertFalse($card->fresh()->isActive());

        // หน้าแอดมินต้องแสดงคำไทย ไม่ใช่ค่าดิบจากฐานข้อมูล
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_super_admin' => true])->save();

        foreach (['admin.nfc-cards.index' => [], 'admin.nfc-cards.edit' => [$card]] as $route => $parameters) {
            $this->actingAs($admin)->get(route($route, $parameters))
                ->assertOk()
                ->assertSee('พักการใช้งาน')
                ->assertDontSee('>suspended<', false);
        }
    }
}
