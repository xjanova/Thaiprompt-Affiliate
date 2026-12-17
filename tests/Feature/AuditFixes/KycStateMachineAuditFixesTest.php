<?php

namespace Tests\Feature\AuditFixes;

use App\Models\KycVerification;
use App\Models\User;
use App\Services\Kyc\KycDocumentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * audit 2026-12-18: ช่องโหว่ลำดับสถานะ KYC แบบเดิม (อัพโหลดบัตร/รูปคู่บัตร)
 *
 * - แอป: POST /kyc/upload เขียนทับรูปของคำขอที่ "รอตรวจ" ได้ · POST /kyc/confirm ดันผู้ใช้ที่ยืนยันแล้วกลับเป็น pending
 * - หลังบ้าน: ปฏิเสธคำขอค้างใบเดียว ผู้ใช้ที่ยืนยันผ่านแล้ว (ด้วยคำขออื่น) กลายเป็น rejected
 *   และกดตัดสินคำขอที่ถูกตัดสินไปแล้วซ้ำได้ถ้าเปิดหน้าค้างไว้
 */
class KycStateMachineAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        // กันหลุดไปเรียก Google Vision / LINE push จริง
        Http::fake();
    }

    private function member(array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => 'user'], $attributes));
    }

    /**
     * คำขอ KYC แบบเดิมที่มีรูปจริงบน private disk
     */
    private function kycRow(User $owner, string $status, string $prefix = 'a'): KycVerification
    {
        $dir = app(KycDocumentStorage::class)->directoryFor($owner->id);
        Storage::disk('local')->put($dir.'/'.$prefix.'-card.webp', 'CARD-BYTES');
        Storage::disk('local')->put($dir.'/'.$prefix.'-selfie.webp', 'SELFIE-BYTES');

        return KycVerification::create([
            'user_id' => $owner->id,
            'id_card_image' => $dir.'/'.$prefix.'-card.webp',
            'selfie_image' => $dir.'/'.$prefix.'-selfie.webp',
            'status' => $status,
            'submitted_at' => now(),
        ]);
    }

    // ───────────────────────── 4. แอปมือถือ ─────────────────────────

    public function test_mobile_upload_cannot_replace_the_image_of_a_pending_submission(): void
    {
        $user = $this->member(['kyc_status' => 'pending']);
        $pending = $this->kycRow($user, 'pending');
        $originalCard = $pending->id_card_image;
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/kyc/upload', [
            'image' => UploadedFile::fake()->image('swapped.jpg', 900, 560),
            'type' => 'id_card',
        ])->assertStatus(400)->assertJsonPath('success', false);

        $this->assertSame($originalCard, $pending->fresh()->id_card_image, 'รูปของคำขอที่รอตรวจต้องไม่ถูกเปลี่ยน');
        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame(1, KycVerification::where('user_id', $user->id)->count(), 'ต้องไม่สร้างแถวใหม่');
        Storage::disk('local')->assertExists($originalCard);
    }

    public function test_mobile_upload_is_refused_for_an_already_verified_user(): void
    {
        $user = $this->member(['kyc_status' => 'approved', 'kyc_verified_at' => now()]);
        $this->kycRow($user, 'approved');
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/kyc/upload', [
            'image' => UploadedFile::fake()->image('again.jpg', 900, 560),
            'type' => 'selfie',
        ])->assertStatus(400)->assertJsonPath('success', false);

        $this->assertSame(1, KycVerification::where('user_id', $user->id)->count());
        $this->assertSame('approved', $user->fresh()->kyc_status);
    }

    public function test_mobile_confirm_cannot_downgrade_a_verified_user_to_pending(): void
    {
        $user = $this->member(['kyc_status' => 'approved', 'kyc_verified_at' => now()]);
        $this->kycRow($user, 'approved');
        $draft = $this->kycRow($user, 'draft', 'b'); // draft ค้างจากก่อนได้รับอนุมัติ
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/kyc/confirm')
            ->assertStatus(400)
            ->assertJsonPath('success', false);

        $this->assertSame('approved', $user->fresh()->kyc_status, 'ผู้ใช้ที่ยืนยันตัวตนแล้วต้องไม่ถูกลดเป็น pending');
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_mobile_confirm_is_refused_while_another_submission_is_pending(): void
    {
        $user = $this->member(['kyc_status' => 'pending']);
        $this->kycRow($user, 'pending');
        $draft = $this->kycRow($user, 'draft', 'b');
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/kyc/confirm')
            ->assertStatus(400)
            ->assertJsonPath('success', false);

        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertSame(1, KycVerification::where('user_id', $user->id)->where('status', 'pending')->count());
    }

    public function test_mobile_draft_upload_then_confirm_still_works(): void
    {
        $user = $this->member();
        Sanctum::actingAs($user);

        foreach (['id_card', 'selfie'] as $type) {
            $this->postJson('/api/v1/kyc/upload', [
                'image' => UploadedFile::fake()->image($type.'.jpg', 900, 560),
                'type' => $type,
            ])->assertOk()->assertJsonPath('success', true);
        }

        $this->postJson('/api/v1/kyc/confirm')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');

        $this->assertSame(1, KycVerification::where('user_id', $user->id)->count());
        $this->assertSame('pending', KycVerification::where('user_id', $user->id)->firstOrFail()->status);
        $this->assertSame('pending', $user->fresh()->kyc_status);
    }

    // ───────────────────────── 5. หลังบ้าน ─────────────────────────

    public function test_rejecting_a_leftover_pending_row_does_not_unverify_an_approved_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->member(['kyc_status' => 'approved', 'kyc_verified_at' => now()]);
        $approved = $this->kycRow($user, 'approved');
        $pending = $this->kycRow($user, 'pending', 'b');

        $this->actingAs($admin)
            ->post(route('admin.kyc.reject', $pending), ['rejection_reason' => 'ส่งซ้ำหลังอนุมัติแล้ว'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertSame('approved', $approved->fresh()->status);
        $this->assertSame('approved', $user->fresh()->kyc_status, 'ผู้ใช้ที่ยืนยันผ่านด้วยคำขออื่นต้องยังเป็น approved');
        $this->assertNotNull($user->fresh()->kyc_verified_at);
    }

    public function test_rejecting_the_only_submission_still_marks_the_user_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->member(['kyc_status' => 'pending']);
        $pending = $this->kycRow($user, 'pending');

        $this->actingAs($admin)
            ->post(route('admin.kyc.reject', $pending), ['rejection_reason' => 'รูปบัตรไม่ชัด'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertSame('rejected', $user->fresh()->kyc_status);
        $this->assertNull($user->fresh()->kyc_verified_at);
    }

    public function test_deciding_an_already_processed_row_changes_nothing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->member(['kyc_status' => 'approved', 'kyc_verified_at' => now()]);
        $approved = $this->kycRow($user, 'approved');

        $this->actingAs($admin)
            ->post(route('admin.kyc.reject', $approved), ['rejection_reason' => 'กดจากหน้าที่เปิดค้างไว้'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('approved', $approved->fresh()->status);
        $this->assertNull($approved->fresh()->rejection_reason);
        $this->assertSame('approved', $user->fresh()->kyc_status);

        $rejectedUser = $this->member(['kyc_status' => 'rejected']);
        $rejected = $this->kycRow($rejectedUser, 'rejected');

        $this->actingAs($admin)
            ->post(route('admin.kyc.approve', $rejected))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('rejected', $rejected->fresh()->status);
        $this->assertSame('rejected', $rejectedUser->fresh()->kyc_status);
    }

    public function test_approving_a_pending_row_still_verifies_the_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->member(['kyc_status' => 'pending']);
        $pending = $this->kycRow($user, 'pending');

        $this->actingAs($admin)
            ->post(route('admin.kyc.approve', $pending))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $pending->fresh()->status);
        $this->assertSame($admin->id, (int) $pending->fresh()->reviewed_by);
        $this->assertSame('approved', $user->fresh()->kyc_status);
        $this->assertNotNull($user->fresh()->kyc_verified_at);
    }
}
