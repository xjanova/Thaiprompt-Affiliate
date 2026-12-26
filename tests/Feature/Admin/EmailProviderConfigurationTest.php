<?php

namespace Tests\Feature\Admin;

use App\Models\EmailProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAdminAppWorld;
use Tests\TestCase;

/**
 * 📧 แก้ไขผู้ให้บริการอีเมลจากหน้าแอดมินแล้วค่า configuration ต้องถูกบันทึกจริง
 *    (เดิม cast array ซ้อนกับ mutator ที่เข้ารหัส ทำให้ Eloquent มองว่าค่าไม่เปลี่ยนและไม่บันทึก)
 */
class EmailProviderConfigurationTest extends TestCase
{
    use BuildsAdminAppWorld, RefreshDatabase;

    private const CONFIG = [
        'host' => 'smtp.old.test', 'port' => 587, 'username' => 'old-user', 'password' => 'OLD-PASS',
        'encryption' => 'tls', 'from_email' => 'old@example.test', 'from_name' => 'ชื่อเดิม', 'smtp_auth' => true,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAs($this->makeSuperAdmin());
    }

    /** ใส่แถวตรงเข้า DB ด้วยรูปแบบเข้ารหัสที่ใช้อยู่เดิม แทนข้อมูลที่บันทึกไว้ก่อนแก้บั๊ก */
    private function storedProvider(): EmailProvider
    {
        $id = DB::table('email_providers')->insertGetId([
            'name' => 'smtp-main', 'display_name' => 'SMTP หลัก', 'type' => 'smtp',
            'configuration' => Crypt::encryptString(json_encode(self::CONFIG)),
            'is_active' => true, 'is_default' => false, 'priority' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return EmailProvider::findOrFail($id);
    }

    private function rawConfiguration(EmailProvider $provider): string
    {
        return DB::table('email_providers')->where('id', $provider->id)->value('configuration');
    }

    /**
     * ส่งฟอร์มแก้ไขเหมือนหน้าเว็บ: ช่องรหัสผ่านว่างเสมอถ้าไม่ได้พิมพ์ใหม่
     *
     * @param  array<string, mixed>  $configuration
     */
    private function saveForm(EmailProvider $provider, array $configuration): void
    {
        $form = array_diff_key(self::CONFIG, ['smtp_auth' => true]);

        $this->put(route('admin.email.providers.update', $provider), [
            'display_name' => 'SMTP หลัก', 'priority' => 1, 'is_active' => 1,
            'configuration' => array_merge($form, ['password' => ''], $configuration),
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.email.providers'));
    }

    public function test_connection_fields_are_saved_and_blank_password_keeps_the_old_one(): void
    {
        $provider = $this->storedProvider();

        $this->saveForm($provider, ['host' => 'smtp.new.test', 'port' => 465, 'username' => 'new-user']);

        $this->assertEquals(
            array_merge(self::CONFIG, ['host' => 'smtp.new.test', 'port' => 465, 'username' => 'new-user']),
            $provider->fresh()->configuration
        );
        $this->get(route('admin.email.providers.edit', $provider))->assertOk()
            ->assertSee('smtp.new.test')->assertDontSee('OLD-PASS');
    }

    public function test_new_password_replaces_the_old_one_and_stays_encrypted(): void
    {
        $provider = $this->storedProvider();

        $this->saveForm($provider, ['password' => 'NEW-PASS']);

        $this->assertEquals(array_merge(self::CONFIG, ['password' => 'NEW-PASS']), $provider->fresh()->configuration);

        $raw = $this->rawConfiguration($provider);
        $this->assertStringNotContainsString('NEW-PASS', $raw);
        $this->assertStringContainsString('NEW-PASS', Crypt::decryptString($raw));
    }

    public function test_existing_encrypted_rows_stay_readable_and_untouched_by_other_updates(): void
    {
        $provider = $this->storedProvider();
        $raw = $this->rawConfiguration($provider);

        $this->assertSame(self::CONFIG, $provider->configuration);
        $this->assertSame(self::CONFIG, $provider->toArray()['configuration']);

        // งานเบื้องหลังที่อัปเดตตัวนับ/สถานะ ต้องไม่เขียนค่าการเชื่อมต่อใหม่
        $provider->incrementSentCount();
        $provider->updateHealthCheck(true, 'ok');
        $this->assertSame($raw, $this->rawConfiguration($provider));
    }
}
