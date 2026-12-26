<?php

namespace Tests\Feature\Privacy;

use App\Models\MlmMember;
use App\Models\PosDevice;
use App\Models\PosSession;
use App\Models\PosTransaction;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Shop\Concerns\BuildsShopFixtures;
use Tests\TestCase;

/**
 * ตรวจระบบ 2026-12-23: ข้อมูลส่วนตัว/ข้อมูลร้านต้องไม่หลุดข้ามคนข้ามร้าน และแอปรุ่นเก่าต้องลบตัวเลือกสินค้าไม่ได้
 *
 *   1. /api/v1/dashboard/referrals เคยส่งแถว users ของคนที่ถูกชวนทั้งแถว (เบอร์ ที่อยู่ เลขบัญชี)
 *   2. /pos/api/transactions/recent และ /pos/api/reports/today เคยรวมข้อมูลทุกร้าน
 *   3. PUT /api/v1/seller/products/{id} จากแอป 3.402.0 ส่ง {"enabled":false} มาเสมอ → ตัวเลือกหายหมด
 */
class ReferralAndPosDataLeakTest extends TestCase
{
    use BuildsShopFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $this->withoutVite();
        Cache::flush();
        Http::fake();
        Queue::fake();
        Notification::fake();
    }

    public function test_referral_list_never_returns_private_data_of_the_invited_member(): void
    {
        [$inviter, $invitedMember, $invited] = $this->inviterWithOneInvitedMember();
        Sanctum::actingAs($inviter);

        $response = $this->getJson('/api/v1/dashboard/referrals')->assertOk();

        $row = $response->json('data.referrals.0');
        $this->assertSame(['id', 'user_id', 'member_code', 'status', 'joined_at', 'user'], array_keys($row));
        $this->assertSame(['id', 'name', 'avatar'], array_keys($row['user']));
        $this->assertSame($invitedMember->id, $row['id']);
        $this->assertSame($invited->name, $row['user']['name']);

        foreach (['0899998888', 'บ้านเลขที่ 77', '1234567890', 'invited.person@example.com'] as $private) {
            $this->assertStringNotContainsString($private, json_encode($response->json(), JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_team_list_in_the_app_masks_the_email(): void
    {
        [$inviter, , $invited] = $this->inviterWithOneInvitedMember();
        Sanctum::actingAs($inviter);

        $response = $this->getJson('/api/v1/mobile/affiliate/referrals')->assertOk();

        $row = collect($response->json('data.referrals'))->firstWhere('id', $invited->id);
        $this->assertNotNull($row, 'คนที่ถูกชวนต้องอยู่ในรายชื่อ');
        $this->assertStringNotContainsString('invited.person@example.com', json_encode($response->json()));
        $this->assertStringStartsWith('in*', (string) $row['email']);
        $this->assertStringEndsWith('@example.com', (string) $row['email']);
    }

    /** ผู้ชวนที่ยังไม่มีแถวสมาชิก MLM ใช้รายชื่ออีกทางหนึ่ง → ต้องปิดบังอีเมลเหมือนกัน */
    public function test_team_list_of_a_user_without_a_member_row_masks_the_email(): void
    {
        $inviter = User::factory()->create();
        MlmMember::where('user_id', $inviter->id)->delete();
        $invited = User::factory()->create(['email' => 'invited.person@example.com']);
        $invited->forceFill(['sponsor_id' => $inviter->id])->save();
        Sanctum::actingAs($inviter->fresh());

        $response = $this->getJson('/api/v1/mobile/affiliate/referrals')->assertOk();

        $this->assertCount(1, $response->json('data.referrals'));
        $this->assertStringNotContainsString('invited.person@example.com', json_encode($response->json()));
        $this->assertStringEndsWith('@example.com', (string) $response->json('data.referrals.0.email'));
    }

    public function test_pos_reports_show_only_the_sellers_own_store(): void
    {
        [$sellerA, $storeA] = $this->makeSellerWithStore();
        [$sellerB, $storeB] = $this->makeSellerWithStore();
        [$deviceA] = $this->posSale($storeA, $sellerA, 120, 'ลูกค้าร้านเอ', '0811111111');
        $this->posSale($storeB, $sellerB, 900, 'ลูกค้าร้านบี', '0822222222');

        $recent = $this->actingAs($sellerA)->getJson('/pos/api/transactions/recent?limit=100000')->assertOk();
        $this->assertSame(1, $recent->json('count'));
        $this->assertSame($storeA->id, (int) $recent->json('data.0.store_id'));
        $this->assertStringNotContainsString('ลูกค้าร้านบี', json_encode($recent->json(), JSON_UNESCAPED_UNICODE));
        $this->assertArrayNotHasKey('customer_phone', $recent->json('data.0'));

        $this->actingAs($sellerA)->getJson('/pos/api/reports/today')->assertOk()
            ->assertJsonPath('data.total_transactions', 1)
            ->assertJsonPath('data.total_sales', 120);

        // ตัวกรองเครื่อง: เดิมอ้างคอลัมน์ที่ไม่มีจริง → 500
        $this->actingAs($sellerA)->getJson('/pos/api/reports/today?device_id='.$deviceA->id)->assertOk()
            ->assertJsonPath('data.total_transactions', 1);
        $this->actingAs($sellerA)->getJson('/pos/api/transactions/recent?device_id='.$deviceA->id)->assertOk()
            ->assertJsonPath('count', 1);

        // ผู้ขายที่ยังไม่มีร้าน = ผลลัพธ์ว่าง ไม่ใช่ข้อมูลทุกร้าน
        $noStore = User::factory()->create();
        $noStore->forceFill(['role' => 'seller'])->save();
        $this->actingAs($noStore)->getJson('/pos/api/transactions/recent')->assertOk()->assertJsonPath('count', 0);
    }

    public function test_old_app_saving_a_product_keeps_its_options(): void
    {
        $this->setGpRate(10);
        [$seller] = $this->makeSellerWithStore();
        $seller->forceFill(['kyc_status' => 'approved'])->save();
        $category = $this->makeCategory();
        Sanctum::actingAs($seller->fresh());

        $id = (int) $this->postJson('/api/v1/seller/products', [
            'name' => 'เสื้อยืด',
            'category_id' => $category->id,
            'price' => 200,
            'stock_quantity' => 0,
            'shipping_method' => 'store_default',
            'variants_json' => json_encode([
                'enabled' => true,
                'options' => [['name' => 'สี', 'values' => ['แดง', 'น้ำเงิน']]],
                'rows' => [
                    ['values' => ['แดง'], 'price' => 200, 'stock' => 2, 'active' => true],
                    ['values' => ['น้ำเงิน'], 'price' => 220, 'stock' => 4, 'active' => true],
                ],
            ]),
        ])->assertCreated()->json('data.id');

        // แอปเก่า: แก้แค่รายละเอียด แต่ส่ง enabled=false พร้อมสต็อกรวมที่หน้าจอแสดง
        $payload = [
            'name' => 'เสื้อยืด',
            'category_id' => $category->id,
            'price' => 200,
            'description' => 'ผ้านุ่ม ใส่สบาย',
            'stock_quantity' => 6,
            'variants_json' => '{"enabled":false}',
        ];
        $this->putJson("/api/v1/seller/products/{$id}", $payload)->assertOk()
            ->assertJsonPath('data.options.enabled', true)
            ->assertJsonPath('data.stock_quantity', 6);

        $this->assertSame('ผ้านุ่ม ใส่สบาย', Product::findOrFail($id)->description);
        $stock = Product::where('parent_product_id', $id)->pluck('stock_quantity', 'variant_label');
        $this->assertCount(2, $stock, 'ตัวเลือกต้องอยู่ครบ');
        $this->assertSame(2, (int) $stock['แดง']);
        $this->assertSame(4, (int) $stock['น้ำเงิน']);

        // ยืนยันชัดเจนว่าต้องการลบตัวเลือก → ลบได้ตามเดิม
        $this->putJson("/api/v1/seller/products/{$id}", $payload + ['remove_variants' => true])->assertOk();
        $this->assertSame(0, Product::where('parent_product_id', $id)->count());
    }

    /**
     * @return array{0: User, 1: MlmMember, 2: User}
     */
    private function inviterWithOneInvitedMember(): array
    {
        $inviter = User::factory()->create();
        $invited = User::factory()->create(['email' => 'invited.person@example.com']);
        $invited->forceFill([
            'phone' => '0899998888', 'address' => 'บ้านเลขที่ 77', 'bank_account' => '1234567890',
        ])->save();

        $planId = \App\Models\MlmPlan::query()->value('id') ?? \App\Models\MlmPlan::create([
            'name' => 'แผนทดสอบ', 'slug' => 'plan-'.Str::lower(Str::random(6)), 'is_active' => true,
        ])->id;
        $root = MlmMember::create(['user_id' => $inviter->id, 'mlm_plan_id' => $planId, 'member_code' => 'LEAK'.Str::upper(Str::random(6)), 'status' => 'active', 'joined_at' => now()]);
        $child = MlmMember::create(['user_id' => $invited->id, 'mlm_plan_id' => $planId, 'member_code' => 'LEAK'.Str::upper(Str::random(6)), 'status' => 'active', 'joined_at' => now()]);
        $child->forceFill(['unilevel_sponsor_id' => $root->id, 'original_sponsor_id' => $root->id])->save();

        return [$inviter->fresh(), $child->fresh(), $invited->fresh()];
    }

    /**
     * @return array{0: PosDevice, 1: PosTransaction}
     */
    private function posSale(VendorStore $store, User $seller, float $total, string $customer, string $phone): array
    {
        $device = PosDevice::create([
            'store_id' => $store->id, 'device_name' => 'เครื่องหน้าร้าน', 'device_type' => 'web',
            'subscription_status' => 'active', 'is_active' => true, 'is_online' => true,
        ]);
        $session = PosSession::create([
            'pos_device_id' => $device->id, 'user_id' => $seller->id, 'status' => 'open',
            'opened_at' => now()->subHour(), 'opening_cash' => 500,
        ]);
        $sale = PosTransaction::create([
            'transaction_number' => 'T'.Str::upper(Str::random(10)), 'receipt_number' => 'R'.Str::upper(Str::random(10)),
            'pos_session_id' => $session->id, 'pos_device_id' => $device->id, 'store_id' => $store->id, 'user_id' => $seller->id,
            'type' => 'sale', 'status' => 'completed', 'subtotal' => $total, 'discount_amount' => 0, 'tax_amount' => 0,
            'total_amount' => $total, 'payment_method' => 'cash', 'amount_paid' => $total, 'change_amount' => 0,
            'customer_name' => $customer, 'customer_phone' => $phone,
        ]);

        return [$device, $sale];
    }
}
