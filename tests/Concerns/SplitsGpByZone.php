<?php

namespace Tests\Concerns;

use App\Models\GpSplitPayout;
use App\Models\Order;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorStore;
use App\Models\Wallet;
use App\Services\GpSplitService;
use App\Services\ZoneMapService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ตัวช่วยเทสต์แบ่ง GP ตามเขต: ค่าตั้งแบ่ง GP · รายชื่อที่อนุมัติ · ร้าน/ออเดอร์ที่พร้อมแบ่ง · ผลการแบ่ง
 */
trait SplitsGpByZone
{
    /** สัดส่วน 20/10/20/50 ไม่มี CEO และยังไม่อนุมัติใคร */
    protected function setUpZoneSplit(): void
    {
        Cache::flush();
        $this->withoutVite();

        foreach ([
            GpSplitService::KEY_ENABLED => ['1', 'boolean'],
            GpSplitService::KEY_PLATFORM_PERCENT => ['20', 'float'],
            GpSplitService::KEY_CEO_PERCENT => ['10', 'float'],
            GpSplitService::KEY_KEYMEN_PERCENT => ['20', 'float'],
            GpSplitService::KEY_MANAGEMENT_PERCENT => ['50', 'float'],
            GpSplitService::KEY_CEO_USER_ID => ['', 'string'],
            GpSplitService::KEY_KEYMEN_USER_IDS => ['[]', 'json'],
            GpSplitService::KEY_MANAGEMENT_LEVELS => [json_encode(GpSplitService::defaultLevels()), 'json'],
        ] as $key => [$value, $type]) {
            Setting::set($key, $value, $type, 'gp_split');
        }
        $this->approveManagers([]);
    }

    protected function approveKeymen(array $ids): void
    {
        Setting::set(GpSplitService::KEY_KEYMEN_USER_IDS, json_encode($ids), 'json', 'gp_split');
    }

    protected function approveManagers(array $ids): void
    {
        Setting::set(ZoneMapService::KEY_MANAGER_USER_IDS, json_encode($ids), 'json', 'zone_map');
    }

    protected function store(array $overrides = []): VendorStore
    {
        return VendorStore::create($overrides + [
            'user_id' => User::factory()->create()->id,
            'store_name' => 'ร้านทดสอบเขต '.Str::random(4),
            'store_city' => 'สารภี',
            'store_state' => 'เชียงใหม่',
            'is_active' => true,
            'status' => 'active',
        ]);
    }

    /** ออเดอร์ส่งสำเร็จพ้นระยะคืนสินค้าแล้ว + GP เข้ากระเป๋า fee */
    protected function paidOrder(?VendorStore $store, float $gp = 100.0, ?Carbon $orderedAt = null): Order
    {
        $order = Order::withoutEvents(fn () => Order::create([
            'user_id' => User::factory()->create()->id,
            'store_id' => $store?->id,
            'order_number' => 'KZ-'.Str::upper(Str::random(8)),
            'status' => 'completed',
            'payment_method' => 'wallet',
            'payment_status' => 'paid',
            'paid_at' => now()->subDays(31),
            'delivered_at' => now()->subDays(30),
            'subtotal' => 1000,
            'shipping_fee' => 0,
            'total_amount' => 1000,
        ]));
        DB::table('orders')->where('id', $order->id)->update(['created_at' => $orderedAt ?? now()->subDays(31)]);
        PlatformWallet::getFeeWallet()->addFunds($gp, 'order_fee', 'Order', (int) $order->id);

        return $order->fresh();
    }

    protected function rider(): Rider
    {
        $user = User::factory()->create();

        return Rider::withoutEvents(fn () => Rider::create([
            'user_id' => $user->id, 'rider_code' => 'KZ'.Str::upper(Str::random(8)), 'full_name' => 'ไรเดอร์ทดสอบ', 'phone' => '0812345678',
            'id_card_number' => (string) random_int(1000000000000, 9999999999999), 'date_of_birth' => '1990-01-01', 'gender' => 'male',
            'address' => 'ทดสอบ', 'district' => 'หาดใหญ่', 'province' => 'สงขลา', 'postal_code' => '90110',
            'vehicle_type' => 'motorcycle', 'status' => 'approved',
        ]));
    }

    protected function balance(User $user): float
    {
        return round((float) Wallet::where('user_id', $user->id)->value('balance'), 2);
    }

    /** @return array{keyman: array<int, float>, central: float, note: string} */
    protected function split(Order $order): array
    {
        $result = app(GpSplitService::class)->splitOrder($order);
        $this->assertSame('split', $result['status'], json_encode($result, JSON_UNESCAPED_UNICODE));

        $rows = GpSplitPayout::where('order_id', $order->id)->get();
        $this->assertSame((int) round($result['gp'] * 100), (int) round($rows->sum(fn ($r) => (float) $r->amount) * 100), 'ผลรวมทุกก้อนต้องเท่ากับ GP');
        $central = $rows->firstWhere('role', GpSplitPayout::ROLE_CENTRAL);

        return [
            'keyman' => $rows->where('role', GpSplitPayout::ROLE_KEYMAN)->mapWithKeys(fn ($r) => [(int) $r->user_id => (float) $r->amount])->all(),
            'central' => (float) ($central->amount ?? 0),
            'note' => (string) ($central->note ?? ''),
        ];
    }

    protected function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'super_admin', 'is_super_admin' => true])->save();

        return $admin->fresh();
    }
}
