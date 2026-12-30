<?php

/**
 * สร้างร้านตัวอย่างสำหรับถ่ายภาพหน้าจอคู่มือห้องเรียน (resources/classroom-guides/*.json)
 *
 * ⚠️ ใช้กับฐานข้อมูลทดลองบนเครื่องเท่านั้น — สคริปต์จะไม่ทำงานถ้า APP_ENV ไม่ใช่ local
 *    หรือชื่อฐานข้อมูลไม่มีคำว่า "demo" (กันพลาดไปเขียนทับ prod)
 *
 * วิธีใช้:
 *   php scripts/classroom-guides/seed-demo.php --base=http://127.0.0.1:8790 --ids=/path/ids.json
 *   แล้วรัน node scripts/classroom-guides/capture.cjs seller-shop --base=... --ids=/path/ids.json
 *
 * สร้าง: แอดมิน (admin-demo@), ร้าน "ครัวคุณแม่" (seller-demo@), ผู้ใช้ยังไม่เปิดร้าน (newshop-demo@),
 *       ลูกค้า 4 คน, คนส่งของ (courier-demo@), สินค้า 5 รายการ และออเดอร์ 5 สถานะ (ใหม่/ยืนยันแล้ว/ส่งของด่วนมีคนส่งรับแล้ว/รับที่ร้าน/ส่งแล้ว)
 * รหัสผ่านทุกบัญชี: demo-pass-1234 — รันซ้ำได้ (ลบออเดอร์ DEMO-* เก่าก่อนสร้างใหม่)
 */

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Models\RiderJob;
use App\Models\ServiceArea;
use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Models\Setting;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\ServiceBookingService;
use App\Services\Shop\ExpressDeliveryService;
use App\Services\Shop\SellerOrderService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// อ่านอาร์กิวเมนต์ --base= และ --ids=
$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $arg, $m)) {
        $opts[$m[1]] = $m[2];
    }
}
$base = rtrim($opts['base'] ?? (string) config('app.url'), '/');
$idsPath = $opts['ids'] ?? sys_get_temp_dir().'/classroom-guide-ids.json';

// ด่านกันพลาด: local + ฐานชื่อมี demo เท่านั้น
if (! app()->environment('local') || ! str_contains(strtolower((string) DB::getDatabaseName()), 'demo')) {
    fwrite(STDERR, "ปฏิเสธ: ใช้ได้เฉพาะ APP_ENV=local และฐานข้อมูลที่ชื่อมีคำว่า demo\n");
    exit(1);
}

/** สร้าง/อัปเดตผู้ใช้ตัวอย่าง */
function demoUser(string $email, string $name, bool $kyc, string $role = 'user'): User
{
    $u = User::query()->where('email', $email)->first() ?? new User;
    $u->forceFill([
        'name' => $name,
        'email' => $email,
        'password' => Hash::make('demo-pass-1234'),
        'email_verified_at' => now(),
        'role' => $role,
        'phone' => '0812345678',
    ]);
    if ($kyc) {
        $u->forceFill(['kyc_status' => 'approved', 'kyc_verified_at' => now()->subDays(3)]);
    }
    $u->save();

    return $u->fresh();
}

/** สร้างออเดอร์ตัวอย่าง (จ่ายด้วยกระเป๋าเงินแล้ว) */
function demoOrder(string $no, array $buyer, array $lines, array $over): Order
{
    [$b, $addr] = $buyer;
    $sub = 0;
    foreach ($lines as [$p, $q]) {
        $sub += $p->price * $q;
    }
    $fee = 0; // ส่งของด่วนและรับที่ร้านไม่มีค่าส่งในบิล
    $order = new Order;
    $order->forceFill(array_merge([
        'order_number' => $no,
        'user_id' => $b->id,
        'status' => 'paid',
        'payment_status' => 'paid',
        'payment_method' => 'wallet',
        'delivery_method' => 'express',
        'subtotal' => $sub,
        'shipping_fee' => $fee,
        'discount_amount' => 0,
        'total_amount' => $sub + $fee,
        'paid_at' => now()->subMinutes(4),
        'shipping_address_id' => $addr->id,
        'shipping_address_snapshot' => $addr->toSnapshot(),
        'created_at' => now()->subMinutes(5),
    ], $over));
    // ตัดคีย์ที่ตาราง orders ไม่มี (schema ต่างเวอร์ชัน)
    foreach (array_keys($order->getAttributes()) as $k) {
        if (! Schema::hasColumn('orders', $k)) {
            unset($order->$k);
        }
    }
    $order->save();
    foreach ($lines as [$p, $q, $st]) {
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $p->id, 'seller_id' => $p->seller_id,
            'product_name' => $p->name, 'product_sku' => $p->sku, 'unit_price' => $p->price,
            'quantity' => $q, 'subtotal' => $p->price * $q, 'total' => $p->price * $q,
            'commission_rate' => 0, 'commission_amount' => 0, 'seller_earning' => $p->price * $q,
            'status' => $st ?? 'pending',
        ]);
    }

    return $order->fresh(['items']);
}

Setting::set('pricing.default_gp_rate', '0.1', 'float', 'pricing');
Setting::set('pricing.gp_free', '0', 'boolean', 'pricing');
Setting::set('rider.enabled', '1', 'boolean', 'rider');

// แอดมินหลัก (ถ้าไม่มี ระบบจะพาไปหน้า /setup)
$adm = demoUser('admin-demo@example.test', 'แอดมินตัวอย่าง', true, 'super_admin');
if (Schema::hasColumn('users', 'is_super_admin')) {
    $adm->forceFill(['is_super_admin' => true])->save();
}
$seller = demoUser('seller-demo@example.test', 'สมศรี ใจดี', true, 'seller');
demoUser('newshop-demo@example.test', 'มานพ เปิดร้านใหม่', false);

$store = VendorStore::query()->where('user_id', $seller->id)->first() ?? new VendorStore;
$store->forceFill([
    'user_id' => $seller->id,
    'store_name' => 'ครัวคุณแม่ (ร้านตัวอย่าง)',
    'store_slug' => 'krua-khun-mae-demo',
    'store_description' => 'อาหารตามสั่ง ผัดกะเพรา ข้าวไข่เจียว ทำสดทุกจาน',
    'store_phone' => '0812345678',
    'store_email' => 'seller-demo@example.test',
    'store_address' => '88 ถนนสีลม แขวงสุริยวงศ์ เขตบางรัก กรุงเทพฯ 10500',
    'status' => 'active',
    'is_active' => true,
    'subscription_status' => 'active',
    'pickup_latitude' => 13.7291,
    'pickup_longitude' => 100.5210,
    'rider_delivery_enabled' => true,
])->save();
if (Schema::hasColumn('vendor_stores', 'store_pickup_enabled')) {
    $store->forceFill(['store_pickup_enabled' => true])->save();
}

$cat = ProductCategory::query()->firstOrCreate(
    ['slug' => 'demo-made-to-order'],
    ['name' => 'อาหารตามสั่ง', 'is_active' => true, 'sort_order' => 0]
);

$menu = [
    ['กะเพราหมูสับไข่ดาว', 'DEMO-KP-PORK', 60, 'krapao-pork.webp', 30],
    ['กะเพราไก่ไข่ดาว', 'DEMO-KP-CHICK', 55, 'krapao-chicken.webp', 25],
    ['กะเพรากุ้ง', 'DEMO-KP-SHRIMP', 80, 'krapao-shrimp.webp', 12],
    ['กะเพราปลาหมึก', 'DEMO-KP-SQUID', 80, 'krapao-squid.webp', 0],
    ['ไข่ดาวเพิ่ม', 'DEMO-EGG', 10, 'fried-egg.webp', 50],
];
$products = [];
foreach ($menu as [$name, $sku, $price, $img, $stock]) {
    $url = "$base/images/taladsod/$img";
    $p = Product::query()->where('sku', $sku)->first() ?? new Product;
    $p->forceFill([
        'seller_id' => $seller->id,
        'store_id' => $store->id,
        'category_id' => $cat->id,
        'name' => $name,
        'slug' => strtolower($sku),
        'sku' => $sku,
        'description' => $name.' ทำสดใหม่ทุกจาน',
        'price' => $price,
        'stock_quantity' => $stock,
        'track_inventory' => true,
        'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock',
        'shipping_method' => 'free',
        'is_active' => true,
        'is_hidden' => false,
        'is_blocked' => false,
        'published_at' => now()->subDays(2),
        'main_image_url' => $url,
    ])->save();
    ProductImage::query()->where('product_id', $p->id)->delete();
    ProductImage::create([
        'product_id' => $p->id, 'image_url' => $url, 'thumbnail_url' => $url,
        'sort_order' => 0, 'is_primary' => true, 'alt_text' => $name,
    ]);
    $products[$sku] = $p->fresh();
}

// 📦 คนส่งของ 1 คน ดูแลพื้นที่รอบร้าน (ไม่มีคนส่ง = หน้าชำระเงินเลือกส่งของด่วนไม่ได้)
Artisan::call('db:seed', ['--class' => 'ServiceCategorySeeder', '--force' => true]);
$trade = ServiceCategory::query()->where('slug', ExpressDeliveryService::TRADE)->firstOrFail();
$courierUser = demoUser('courier-demo@example.test', 'ก้อง ส่งไว', true);
app(WalletService::class)->getOrCreateWallet($courierUser);
$area = ServiceArea::query()->firstOrCreate(['name' => 'สีลม (ตัวอย่าง)'], [
    'owner_id' => $courierUser->id, 'province' => 'กรุงเทพมหานคร',
    'center_latitude' => 13.7291, 'center_longitude' => 100.5210, 'radius_km' => 10, 'is_active' => true,
]);
$courier = ServiceProvider::query()->firstOrNew(['user_id' => $courierUser->id]);
$courier->forceFill([
    'owner_id' => $courierUser->id, 'name' => 'ก้อง ส่งไว', 'display_name' => 'ก้อง ส่งไว', 'phone' => '0811111111',
    'status' => 'available', 'verification_status' => 'approved', 'is_active' => true,
])->save();
$courier->categories()->syncWithoutDetaching([$trade->id]);
$courier->areas()->syncWithoutDetaching([$area->id]);
Cache::flush();

$buyers = [];
foreach ([
    ['buyer1-demo@example.test', 'วิชัย หิวข้าว'],
    ['buyer2-demo@example.test', 'นภา รักกะเพรา'],
    ['buyer3-demo@example.test', 'ปกรณ์ มารับเอง'],
    ['buyer4-demo@example.test', 'อรทัย สั่งประจำ'],
] as [$email, $name]) {
    $b = demoUser($email, $name, true);
    app(WalletService::class)->getOrCreateWallet($b)->forceFill(['balance' => 1000, 'status' => 'active'])->save();
    $addr = ShippingAddress::query()->firstOrCreate(['user_id' => $b->id], [
        'recipient_name' => $name, 'phone_number' => '0899999999', 'address_line_1' => '99 ถนนพระราม 4',
        'sub_district' => 'สุริยวงศ์', 'district' => 'บางรัก', 'province' => 'กรุงเทพมหานคร', 'postal_code' => '10500',
        'country' => 'Thailand', 'latitude' => 13.7391, 'longitude' => 100.5310, 'is_default' => true,
    ]);
    $buyers[] = [$b, $addr];
}

// ลบออเดอร์ตัวอย่างเก่า (รันซ้ำได้)
$old = Order::withTrashed()->where('order_number', 'like', 'DEMO-%')->pluck('id');
ServiceBooking::withTrashed()->whereIn('order_id', $old)->forceDelete();
RiderJob::query()->where('source_type', Order::class)->whereIn('source_id', $old)->delete();
OrderItem::query()->whereIn('order_id', $old)->delete();
Order::withTrashed()->whereIn('id', $old)->forceDelete();

$P = $products;
$new = demoOrder('DEMO-1001', $buyers[0], [[$P['DEMO-KP-PORK'], 2, 'pending'], [$P['DEMO-EGG'], 1, 'pending']], []);
$ready = demoOrder('DEMO-1002', $buyers[1], [[$P['DEMO-KP-CHICK'], 1, 'pending']], ['created_at' => now()->subMinutes(15)]);
$riding = demoOrder('DEMO-1003', $buyers[3], [[$P['DEMO-KP-SHRIMP'], 1, 'pending']], ['created_at' => now()->subMinutes(25)]);
$pickup = demoOrder('DEMO-1004', $buyers[2], [[$P['DEMO-KP-PORK'], 1, 'pending']], ['delivery_method' => 'pickup']);
$done = demoOrder('DEMO-0999', $buyers[3], [[$P['DEMO-KP-CHICK'], 3, 'delivered']], [
    'status' => 'delivered', 'delivered_at' => now()->subDay(), 'created_at' => now()->subDay(),
]);

// เดินออเดอร์ผ่าน service จริง ให้สถานะตรงกับที่ร้านเห็นจริง
$svc = app(SellerOrderService::class);
foreach ([[$ready, ['confirm']], [$riding, ['confirm', 'pickup_ready']], [$pickup, ['confirm']]] as [$o, $acts]) {
    foreach ($acts as $a) {
        try {
            $svc->perform($o->fresh(), $seller, $a);
            echo "{$o->order_number} {$a} ok\n";
        } catch (Throwable $e) {
            echo "{$o->order_number} {$a} FAIL ".$e->getMessage()."\n";
        }
    }
}

// ผู้ซื้อเรียกคนส่งของ แล้วคนส่งกดรับงาน (ทางเดียวกับหน้าคำสั่งซื้อจริง)
app(ExpressDeliveryService::class)->call($riding->fresh(), $buyers[3][0], ['weight' => 'k5', 'vehicle' => 'motorcycle']);
app(ServiceBookingService::class)->acceptBooking(ServiceBooking::query()->where('order_id', $riding->id)->latest('id')->firstOrFail());

// ยอดกระเป๋าร้าน (ให้หน้ากระเป๋า/ถอนเงินมีตัวเลข)
app(WalletService::class)->getOrCreateWallet($seller)->forceFill(['balance' => 2450.50, 'status' => 'active'])->save();

$ids = ['new' => $new->id, 'ready' => $ready->id, 'riding' => $riding->id, 'pickup' => $pickup->id, 'done' => $done->id];
file_put_contents($idsPath, json_encode($ids));
echo 'ids → '.$idsPath.' '.json_encode($ids)."\n";
