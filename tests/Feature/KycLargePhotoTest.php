<?php

namespace Tests\Feature;

use App\Models\KycVerification;
use App\Models\Setting;
use App\Models\User;
use App\Services\OCR\ThaiIdCardOcrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesKycPhotos;
use Tests\TestCase;

/**
 * 🐛 (2026-12-24) ส่งรูปใหญ่จากมือถือทางเว็บ/แอปต้องสำเร็จ หรือได้ข้อความไทยที่บอกวิธีแก้ — ไม่ใช่หน้า 500
 */
class KycLargePhotoTest extends TestCase
{
    use MakesKycPhotos;
    use RefreshDatabase;

    /** 16 ล้านพิกเซล: โค้ดเดิมใช้เพิ่มราว 192 MB · โค้ดใหม่ราว 100 MB */
    private const MAX_EXTRA_MEMORY = 150 * 1024 * 1024;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        config(['services.google_maps.api_key' => null]);
    }

    private function upload(string $bytes, string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function assertStoredSize(array $expected, string $path): void
    {
        $size = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame($expected, [$size[0], $size[1]]);
        $this->assertSame(IMAGETYPE_WEBP, $size[2]);
    }

    /**
     * หน่วยความจำสูงสุดที่ $action ใช้เพิ่มจากจุดเริ่ม
     */
    private function extraMemory(callable $action): int
    {
        gc_collect_cycles();
        gc_mem_caches();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $action();

        return memory_get_peak_usage() - $before;
    }

    public function test_web_submission_accepts_large_rotated_photos(): void
    {
        Http::fake();
        $user = User::factory()->create(['role' => 'user']);
        $photo = $this->kycPhoto(4624, 3472, 6);
        $files = ['id_card_image' => $this->upload($photo, 'card.jpg'), 'selfie_image' => $this->upload($photo, 'selfie.jpg')];

        $extra = $this->extraMemory(fn () => $this->actingAs($user)->post(route('user.kyc.store'), $files)
            ->assertRedirect(route('user.kyc.index'))
            ->assertSessionHas('success'));

        $this->assertLessThan(self::MAX_EXTRA_MEMORY, $extra);
        $kyc = KycVerification::where('user_id', $user->id)->sole();
        $this->assertStoredSize([1802, 2400], $kyc->id_card_image);
        $this->assertStoredSize([1802, 2400], $kyc->selfie_image);
        $this->assertSame([], Storage::disk('local')->allFiles('kyc-temp'));
    }

    public function test_web_submission_refuses_too_many_pixels_with_thai_message(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->from(route('user.kyc.create'))->post(route('user.kyc.store'), [
            'id_card_image' => $this->upload($this->kycPhoto(900, 560), 'card.jpg'),
            'selfie_image' => $this->upload($this->hugePngHeader(), 'selfie.png'),
        ])->assertRedirect(route('user.kyc.create'))->assertSessionHasErrors('selfie_image');

        $this->assertStringContainsString('ความละเอียดสูงเกินไป', session('errors')->first('selfie_image'));
        $this->assertSame(0, KycVerification::where('user_id', $user->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_app_upload_accepts_large_rotated_photo(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        Sanctum::actingAs($user);
        $file = $this->upload($this->kycPhoto(4624, 3472, 6), 'card.jpg');

        $extra = $this->extraMemory(fn () => $this->postJson('/api/v1/kyc/upload', ['image' => $file, 'type' => 'id_card'])
            ->assertOk()->assertJsonPath('data.hasIdCard', true));

        $this->assertLessThan(self::MAX_EXTRA_MEMORY, $extra);
        $this->assertStoredSize([1201, 1600], KycVerification::where('user_id', $user->id)->sole()->id_card_image);
    }

    public function test_app_upload_refuses_too_many_pixels_with_422(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));

        $response = $this->postJson('/api/v1/kyc/upload', ['image' => $this->upload($this->hugePngHeader(), 'card.png'), 'type' => 'id_card'])
            ->assertStatus(422);

        $this->assertStringContainsString('ความละเอียดสูงเกินไป', $response->json('message'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ocr_skips_image_work_when_not_configured(): void
    {
        Http::fake();
        Storage::disk('local')->put('kyc-temp/card.jpg', $this->kycPhoto(4624, 3472));

        $result = null;
        $extra = $this->extraMemory(function () use (&$result) {
            $result = (new ThaiIdCardOcrService)->extractData('kyc-temp/card.jpg', 'local');
        });

        $this->assertSame('OCR_NOT_CONFIGURED', $result['error_code']);
        $this->assertLessThan(20 * 1024 * 1024, $extra); // เปิดรูปจริงจะใช้เกิน 60 MB
        Http::assertNothingSent();
    }

    public function test_ocr_sends_scaled_down_image_when_configured(): void
    {
        Http::fake(['vision.googleapis.com/*' => Http::response(['responses' => [[]]])]);
        Setting::set('cloud_vision_api_key', 'test-key');
        Storage::disk('local')->put('kyc-temp/card.jpg', $this->kycPhoto(4624, 3472));

        $extra = $this->extraMemory(fn () => (new ThaiIdCardOcrService)->extractData('kyc-temp/card.jpg', 'local'));

        $this->assertLessThan(self::MAX_EXTRA_MEMORY, $extra);
        Http::assertSent(function (ClientRequest $request) {
            $size = getimagesizefromstring(base64_decode($request['requests'][0]['image']['content']));

            return [$size[0], $size[1]] === [2400, 1802];
        });
    }
}
