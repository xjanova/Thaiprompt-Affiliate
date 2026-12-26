<?php

namespace Tests\Feature;

use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\ImageUploadService;
use App\Services\Seller\SellerProductService;
use App\Services\Seller\SellerStoreSettingsService;
use App\Services\Wallet\WalletFeeLedger;
use App\Services\WalletService;
use App\Services\WebPService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesKycPhotos;
use Tests\Concerns\MeasuresPeakMemory;
use Tests\TestCase;

/**
 * 🐛 (2026-12-25) รูปใหญ่จากมือถือที่จุดอัปโหลดนอก KYC (โปรไฟล์ · สมุดบัญชี · สลิปถอนเงิน · สินค้า/ร้าน · บัตรแนะนำตัว)
 *    ต้องสำเร็จ หรือได้ข้อความไทยที่บอกวิธีแก้ และของเดิมต้องไม่หาย — ไม่ใช่หน้า 500
 */
class LargePhotoUploadTest extends TestCase
{
    use MakesKycPhotos;
    use MeasuresPeakMemory;
    use RefreshDatabase;

    /** 16 ล้านพิกเซล: โค้ดเดิมใช้เพิ่มราว 185 MB ขึ้นไป · โค้ดใหม่ราว 65-90 MB */
    private const MAX_EXTRA_MEMORY = 150 * 1024 * 1024;

    private const TOO_LARGE = 'ความละเอียดสูงเกินไป';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    private function photo(string $name = 'photo.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->kycPhoto(4624, 3472, 6));
    }

    private function tooLarge(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('huge.png', $this->hugePngHeader());
    }

    private function assertMemoryIsBounded(callable $action, int $max = self::MAX_EXTRA_MEMORY): void
    {
        $this->assertLessThan($max, $this->peakMemoryOf($action));
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function storedSize(string $disk, string $path): array
    {
        $size = getimagesizefromstring((string) Storage::disk($disk)->get($path));

        return [$size[0], $size[1]];
    }

    // ── รูปโปรไฟล์ ──────────────────────────────────────────────

    public function test_app_avatar_accepts_a_large_rotated_photo_and_removes_the_old_file(): void
    {
        Storage::disk('public')->put('avatars/old.webp', 'old');
        $user = User::factory()->create(['role' => 'user', 'profile_picture' => 'avatars/old.webp']);
        Sanctum::actingAs($user);
        $file = $this->photo();

        $this->assertMemoryIsBounded(fn () => $this->postJson('/api/v1/profile/avatar', ['avatar' => $file])->assertOk());

        $path = (string) $user->fresh()->getRawOriginal('profile_picture');
        $this->assertStringStartsWith('avatars/', $path);
        $this->assertSame([601, 800], $this->storedSize('public', $path));
        Storage::disk('public')->assertMissing('avatars/old.webp');
    }

    public function test_app_avatar_refuses_too_many_pixels_and_keeps_the_old_photo(): void
    {
        Storage::disk('public')->put('avatars/old.webp', 'old');
        $user = User::factory()->create(['role' => 'user', 'profile_picture' => 'avatars/old.webp']);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/profile/avatar', ['avatar' => $this->tooLarge()])->assertStatus(422);

        $this->assertStringContainsString(self::TOO_LARGE, $response->json('message'));
        $this->assertSame('avatars/old.webp', $user->fresh()->getRawOriginal('profile_picture'));
        Storage::disk('public')->assertExists('avatars/old.webp');
    }

    // ── สมุดบัญชี ───────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function bankAccountForm(UploadedFile $proof): array
    {
        return [
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'ลูกค้าทดสอบ',
            'account_number' => '1234567890', 'bank_name' => 'ธนาคารกสิกรไทย', 'verification_proof' => $proof,
        ];
    }

    public function test_bank_book_photo_from_a_phone_is_accepted(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $form = $this->bankAccountForm($this->photo());

        $this->assertMemoryIsBounded(fn () => $this->actingAs($user)
            ->post(route('user.wallet.payment-method.store'), $form)
            ->assertSessionHas('success'));

        $method = PaymentMethod::where('user_id', $user->id)->sole();
        [$width, $height] = $this->storedSize('local', $method->verification_proof_path);
        $this->assertGreaterThan($width, $height);
        $this->assertLessThanOrEqual(WebPService::MAX_OUTPUT_PIXELS, $width * $height);
    }

    public function test_bank_book_photo_with_too_many_pixels_is_refused_in_thai_and_nothing_is_saved(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->post(route('user.wallet.payment-method.store'), $this->bankAccountForm($this->tooLarge()))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, self::TOO_LARGE));

        $this->assertSame(0, PaymentMethod::where('user_id', $user->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // ── สลิปโอนเงินถอน (แอดมิน) ─────────────────────────────────

    /**
     * @return array{0: WithdrawalRequest, 1: User}
     */
    private function approvedWithdrawal(): array
    {
        $user = User::factory()->create(['role' => 'user', 'email' => 'slip-member@example.com']);
        $user->forceFill(['kyc_status' => 'approved'])->save();
        app(WalletService::class)->getOrCreateWallet($user)->forceFill(['balance' => 500, 'status' => 'active'])->save();

        $method = $user->paymentMethods()->create([
            'type' => 'bank_transfer', 'name' => 'บัญชีหลัก', 'account_name' => 'ลูกค้าทดสอบ',
            'account_number' => '1234567890', 'bank_name' => 'กสิกรไทย', 'is_active' => true,
        ]);
        $method->forceFill(['is_verified' => true, 'verified_at' => now(), 'verification_status' => 'verified'])->save();

        $admin = User::factory()->create(['role' => 'admin', 'email' => 'slip-admin@example.com']);
        $service = app(WithdrawalService::class);
        $request = $service->createWithdrawalRequest($user->fresh(), 200, $method->id);
        $service->approveWithdrawal(WithdrawalRequest::findOrFail($request->id), $admin);

        return [WithdrawalRequest::findOrFail($request->id), $admin];
    }

    public function test_large_transfer_slip_completes_the_withdrawal(): void
    {
        [$request, $admin] = $this->approvedWithdrawal();
        $slip = $this->photo('slip.jpg');

        $this->assertMemoryIsBounded(fn () => app(WithdrawalService::class)->completeWithdrawal($request, $admin, $slip));

        $request->refresh();
        $this->assertSame('completed', $request->status);
        Storage::disk('public')->assertExists($request->transfer_slip);
    }

    public function test_refused_transfer_slip_leaves_the_withdrawal_approved(): void
    {
        [$request, $admin] = $this->approvedWithdrawal();

        try {
            app(WithdrawalService::class)->completeWithdrawal($request, $admin, $this->tooLarge());
            $this->fail('ต้องปฏิเสธสลิป');
        } catch (ValidationException $e) {
            $this->assertStringContainsString(self::TOO_LARGE, $e->getMessage());
        }

        $fresh = WithdrawalRequest::findOrFail($request->id);
        $this->assertSame('approved', $fresh->status, 'แนบสลิปใหม่แล้วกดยืนยันซ้ำได้');
        $this->assertNull($fresh->transfer_slip);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /**
     * 🐛 (2026-12-25) ดิสก์เต็ม/สิทธิ์โฟลเดอร์ผิด → put() คืน false เงียบๆ — ห้ามปิดคำขอเป็น "โอนแล้ว" โดยไม่มีสลิป
     */
    public function test_slip_that_cannot_be_written_leaves_the_withdrawal_approved(): void
    {
        [$request, $admin] = $this->approvedWithdrawal();
        $this->failWrites();

        try {
            app(WithdrawalService::class)->completeWithdrawal($request, $admin, UploadedFile::fake()->image('slip.jpg', 600, 900));
            $this->fail('ต้องแจ้งว่าเก็บสลิปไม่สำเร็จ');
        } catch (\Exception $e) {
            $this->assertStringContainsString('บันทึกไฟล์รูปไม่สำเร็จ', $e->getMessage());
        }

        $fresh = WithdrawalRequest::findOrFail($request->id);
        $this->assertSame('approved', $fresh->status);
        $this->assertNull($fresh->transfer_slip);
    }

    public function test_slip_file_is_removed_when_completing_fails_after_the_upload(): void
    {
        [$request, $admin] = $this->approvedWithdrawal();
        $this->mock(WalletFeeLedger::class)->shouldReceive('recordWithdrawal')->once()->andThrow(new \RuntimeException('ลงบัญชีไม่สำเร็จ'));

        try {
            app(WithdrawalService::class)->completeWithdrawal($request, $admin, UploadedFile::fake()->image('slip.jpg', 600, 900));
            $this->fail('ต้องส่งข้อผิดพลาดต่อ');
        } catch (\RuntimeException $e) {
            $this->assertSame('ลงบัญชีไม่สำเร็จ', $e->getMessage());
        }

        $this->assertSame('approved', WithdrawalRequest::findOrFail($request->id)->status);
        $this->assertSame([], Storage::disk('public')->allFiles(), 'ไม่มีสลิปกำพร้าค้างบน disk public');
    }

    // ── เขียนไฟล์ไม่ลง ──────────────────────────────────────────

    /** วางไฟล์ทับชื่อโฟลเดอร์ → สร้างโฟลเดอร์ไม่ได้ put() จึงคืน false เหมือนดิสก์มีปัญหา */
    private function blockDirectory(string $directory): void
    {
        Storage::disk('public')->put($directory, 'x');
    }

    /** ดิสก์เต็ม → put() คืน false โดยไม่โยน exception (disk ตั้ง throw=false) */
    private function failWrites(): void
    {
        $disk = \Mockery::mock(Storage::disk('public'));
        $disk->shouldReceive('put')->andReturn(false);
        Storage::set('public', $disk);
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function writeFailures(): array
    {
        return ['เขียนไฟล์ไม่ลง' => [false], 'สร้างโฟลเดอร์ไม่ได้' => [true]];
    }

    #[DataProvider('writeFailures')]
    public function test_upload_that_cannot_be_written_is_an_error_not_a_dead_path(bool $directoryBlocked): void
    {
        if ($directoryBlocked) {
            $this->blockDirectory('products');
            $this->blockDirectory('tarot');
        } else {
            $this->failWrites();
        }
        $file = UploadedFile::fake()->image('photo.jpg', 600, 900);

        foreach (['uploadImage', 'uploadTarotCard'] as $method) {
            try {
                app(ImageUploadService::class)->{$method}($file);
                $this->fail($method.' ต้องแจ้งว่าเก็บไฟล์ไม่สำเร็จ');
            } catch (\Exception $e) {
                $this->assertStringContainsString('บันทึกไฟล์รูปไม่สำเร็จ', $e->getMessage());
                $this->assertStringNotContainsString('directory', $e->getMessage(), 'ห้ามหลุดพาธของเซิร์ฟเวอร์');
            }
        }
    }

    public function test_original_is_kept_when_its_webp_copy_cannot_be_written(): void
    {
        Storage::disk('public')->put('old/photo.jpg', UploadedFile::fake()->image('photo.jpg', 600, 900)->get());
        // มีโฟลเดอร์ชื่อเดียวกับไฟล์ปลายทาง → เขียนทับไม่ได้
        Storage::disk('public')->makeDirectory('old/photo.webp');

        $this->assertNull(app(WebPService::class)->convertExistingImage('old/photo.jpg', deleteOriginal: true));

        Storage::disk('public')->assertExists('old/photo.jpg');
    }

    // ── รูปสินค้า / รูปร้าน (ตัวกลางเดียวกันทุกหน้า) ──────────────

    public function test_product_photo_from_a_phone_is_scaled_without_using_up_memory(): void
    {
        $file = $this->photo();

        $path = '';
        $this->assertMemoryIsBounded(function () use ($file, &$path) {
            $path = app(ImageUploadService::class)->uploadImage($file, 'products', 1200, 1200, 90);
        });

        $this->assertSame([901, 1200], $this->storedSize('public', $path));
    }

    public function test_store_image_with_too_many_pixels_is_refused_instead_of_stored_raw(): void
    {
        $convert = new \ReflectionMethod(SellerStoreSettingsService::class, 'convertAndSaveAsWebP');

        try {
            $convert->invoke(app(SellerStoreSettingsService::class), $this->tooLarge(), 'stores/banners', 1920, 600);
            $this->fail('ต้องปฏิเสธรูป');
        } catch (ValidationException $e) {
            $this->assertStringContainsString(self::TOO_LARGE, $e->getMessage());
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_normal_photo_is_stored_at_its_own_size(): void
    {
        $path = app(ImageUploadService::class)->uploadImage(UploadedFile::fake()->image('small.png', 640, 480), 'products', 1200, 1200, 90);
        $this->assertSame([640, 480], $this->storedSize('public', $path));

        $stored = app(WebPService::class)->convertAndStore(UploadedFile::fake()->image('logo.jpg', 1080, 2400), 'branding', 90);
        $this->assertSame([1080, 2400], $this->storedSize('public', $stored['path']));
    }

    // ── รูปแสดงผลที่เคยเก็บไฟล์ดิบ (รีวิว โรงแรม แบนเนอร์ ฯลฯ) ──

    public function test_display_photo_is_compressed_and_format_follows_where_it_is_shown(): void
    {
        $images = app(ImageUploadService::class);

        $webp = (string) $images->storeCompressed($this->photo(), 'reviews');
        $this->assertStringEndsWith('.webp', $webp);
        $this->assertSame([1201, 1600], $this->storedSize('public', $webp));

        // รูปที่ส่งเข้า LINE ต้องเป็น JPG
        $jpg = (string) $images->storeCompressed($this->photo(), 'fresh-market', format: 'jpg');
        $this->assertStringEndsWith('.jpg', $jpg);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring((string) Storage::disk('public')->get($jpg))[2]);
    }

    public function test_files_that_must_not_be_converted_are_stored_as_they_are(): void
    {
        $images = app(ImageUploadService::class);

        $gif = UploadedFile::fake()->image('move.gif', 300, 300);
        $this->assertSame($gif->get(), Storage::disk('public')->get((string) $images->storeCompressed($gif, 'reviews')));

        $pdf = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\nทดสอบ");
        $this->assertSame($pdf->get(), Storage::disk('public')->get((string) $images->storeCompressed($pdf, 'order-messages/1')));
    }

    // ── ลบรูปเก่า ───────────────────────────────────────────────

    public function test_replaced_product_photo_is_deleted_unless_it_is_still_used(): void
    {
        $service = app(SellerProductService::class);
        Storage::disk('public')->put('products/unused.webp', 'x');
        Storage::disk('public')->put('products/shared.webp', 'x');
        // สินค้าอื่นยังใช้ไฟล์นี้อยู่ (ตัวเลือกสินค้าใช้รูปของสินค้าหลัก)
        $seller = User::factory()->create(['role' => 'seller']);
        $category = ProductCategory::create(['name' => 'หมวดทดสอบ', 'slug' => 'large-photo-test', 'is_active' => true]);
        Product::create([
            'seller_id' => $seller->id, 'category_id' => $category->id, 'name' => 'สินค้าทดสอบ', 'slug' => 'large-photo-product',
            'price' => 100, 'stock_quantity' => 1, 'main_image_url' => 'products/shared.webp',
        ]);

        $service->deleteFileIfUnused('products/unused.webp');
        $service->deleteFileIfUnused('products/shared.webp');

        Storage::disk('public')->assertMissing('products/unused.webp');
        Storage::disk('public')->assertExists('products/shared.webp');
    }

    public function test_replaced_store_logo_is_deleted(): void
    {
        Storage::disk('public')->put('stores/logos/old.webp', 'x');

        app(SellerStoreSettingsService::class)->deleteReplacedImage('storage/stores/logos/old.webp', 'stores/logos');

        Storage::disk('public')->assertMissing('stores/logos/old.webp');
    }

    // ── บัตรแนะนำตัว ────────────────────────────────────────────

    public function test_business_card_photo_is_rotated_after_scaling(): void
    {
        $plan = MlmPlan::first() ?? MlmPlan::create([
            'name' => 'Test Plan', 'name_th' => 'แผนทดสอบ', 'slug' => 'test-plan-'.uniqid(),
            'type' => 'unilevel', 'is_active' => true, 'is_default' => true,
        ]);
        $user = User::factory()->create(['role' => 'user']);
        MlmMember::create([
            'user_id' => $user->id, 'mlm_plan_id' => $plan->id, 'member_code' => 'TMLARGE1',
            'unilevel_level' => 0, 'unilevel_path' => '', 'status' => 'active', 'is_qualified' => true, 'joined_at' => now(),
        ]);
        $file = $this->photo();

        // รูปต้นฉบับ 61 MB · โค้ดเดิมหมุนรูปเต็มอีกผืน = เกิน 122 MB
        $this->assertMemoryIsBounded(fn () => $this->actingAs($user)
            ->postJson(route('user.business-card.photo.store'), ['photo' => $file])
            ->assertOk(), 110 * 1024 * 1024);

        $stored = collect(Storage::disk('local')->allFiles())->first(fn (string $path): bool => str_contains($path, '/uploads/'));
        $this->assertSame([1201, 1600], $this->storedSize('local', (string) $stored));
    }
}
