<?php

/**
 * เติมข้อมูลตัวอย่างสำหรับถ่ายภาพหน้าจอจริงประกอบบทเรียน (scripts/classroom-guides/lesson-screens.json)
 *
 * ⚠️ รันต่อจาก seed-demo.php บนฐานข้อมูลทดลองเดียวกัน — ไม่ทำงานถ้า APP_ENV ไม่ใช่ local หรือชื่อฐานไม่มีคำว่า "demo"
 *
 *   php scripts/classroom-guides/seed-demo-lessons.php --base=http://127.0.0.1:8790 --ids=/path/ids.json
 *   node scripts/classroom-guides/lesson-shots.cjs --base=http://127.0.0.1:8790 --ids=/path/ids.json
 *
 * สร้าง: ร้านตลาดไทยพร้อม "ครัวป้าแก้ว" (market-demo@), ไรเดอร์ (rider-demo@), นักธุรกิจพร้อมทีม 4 คน (partner-demo@example.com เพราะหน้าถอนเงินไม่รับอีเมลโดเมน .test)
 * ชื่อคน เบอร์ และเลขบัญชีเป็นข้อมูลสมมติทั้งหมด รหัสผ่านทุกบัญชี: demo-pass-1234 — รันซ้ำได้
 */

use App\Models\FreshMarketListing;
use App\Models\FreshMarketOrder;
use App\Models\FreshMarketSeller;
use App\Models\MlmCommission;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$base = 'http://127.0.0.1:8790';
$idsPath = sys_get_temp_dir().'/classroom-guide-ids.json';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--base=')) {
        $base = rtrim(substr($arg, 7), '/');
    }
    if (str_starts_with($arg, '--ids=')) {
        $idsPath = substr($arg, 6);
    }
}

// ด่านกันพลาด: local + ฐานชื่อมี demo เท่านั้น
if (! app()->environment('local') || ! str_contains(strtolower((string) DB::getDatabaseName()), 'demo')) {
    fwrite(STDERR, "ปฏิเสธ: ใช้ได้เฉพาะ APP_ENV=local และฐานข้อมูลที่ชื่อมีคำว่า demo\n");
    exit(1);
}

// ค่าตั้งต้นของระบบ (แผนสายงาน ยศ แพ็กเกจร้าน) — ทุกตัวรันซ้ำได้
foreach (['MlmPlanSeeder', 'MlmGlobalSettingSeeder', 'RankSeeder', 'RankSettingSeeder', 'VendorPackageSeeder', 'VendorPackageFeatureSeeder', 'WalletSettingSeeder', 'MarketingLibrarySeeder', 'PaymentGatewaySeeder'] as $class) {
    Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => $class, '--force' => true]);
}

// ให้หน้าเงินเหมือนระบบจริง: เติมด้วยการโอนแล้วแนบสลิป ไม่มีพร้อมเพย์ · บัญชีเป็นข้อมูลสมมติ
DB::table('settings')->where('key', 'pricing.default_gp_rate')->delete();
DB::table('wallet_settings')->where('key', 'bank_transfer_enabled')->update(['value' => '1']);
DB::table('wallet_settings')->where('key', 'promptpay_enabled')->update(['value' => '0']);
DB::table('payment_bank_accounts')->updateOrInsert(['account_number' => '000-0-00000-0'], [
    'bank_code' => 'KBANK', 'bank_name' => 'ธนาคารตัวอย่าง', 'account_name' => 'บริษัท ตัวอย่าง จำกัด', 'is_active' => true, 'is_default' => true,
    'created_at' => now(), 'updated_at' => now(),
]);
foreach (['เงินและกระเป๋าเงิน', 'ออเดอร์และการจัดส่ง', 'บัญชีและความปลอดภัย'] as $i => $name) {
    DB::table('ticket_categories')->updateOrInsert(['name' => $name], ['sort_order' => $i, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
}
Illuminate\Support\Facades\Cache::flush();

$user = function (string $email, string $name, bool $kyc = true): User {
    $u = User::query()->where('email', $email)->first() ?? new User;
    $u->forceFill([
        'name' => $name, 'email' => $email, 'password' => Hash::make('demo-pass-1234'), 'email_verified_at' => now(),
        'role' => 'user', 'phone' => '0800000000',
    ] + ($kyc ? ['kyc_status' => 'approved', 'kyc_verified_at' => now()->subDays(5)] : []))->save();

    return $u->fresh();
};

/** เก็บเฉพาะคอลัมน์ที่ตารางมีจริง (schema ต่างเวอร์ชัน) */
$only = fn (string $table, array $row): array => array_intersect_key($row, array_flip(Schema::getColumnListing($table)));
$wallets = app(WalletService::class);
$buyers = User::query()->where('email', 'like', 'buyer%-demo@example.test')->orderBy('id')->get();

// 🛒 ร้านตลาดไทยพร้อม
$owner = $user('market-demo@example.test', 'แก้ว ทำกับข้าว');
$shop = FreshMarketSeller::query()->where('user_id', $owner->id)->first() ?? new FreshMarketSeller;
$shop->forceFill($only('fresh_market_sellers', [
    'user_id' => $owner->id, 'shop_name' => 'ครัวป้าแก้ว (ร้านตัวอย่าง)', 'shop_description' => 'กับข้าวทำสดทุกเช้า รับได้ทั้งวัน',
    'phone' => '0800000000', 'address' => 'ตลาดตัวอย่าง ถนนสีลม', 'province' => 'กรุงเทพมหานคร', 'district' => 'บางรัก',
    'latitude' => 13.7295, 'longitude' => 100.5215, 'is_active' => true, 'is_suspended' => false, 'is_verified' => true,
    'subscription_type' => 'free', 'is_open' => true, 'opened_at' => now()->subHours(2), 'closes_at' => now()->addHours(5),
    'rating_average' => 4.8, 'rating_count' => 6,
]))->save();
$owner->forceFill($only('users', ['latitude' => 13.7295, 'longitude' => 100.5215]))->save();

FreshMarketOrder::query()->where('seller_id', $shop->id)->forceDelete();
FreshMarketListing::query()->where('seller_id', $shop->id)->forceDelete();
$category = DB::table('fresh_market_categories')->value('id');
$listings = [];
foreach ([
    ['ข้าวกะเพราหมูสับไข่ดาว', 55, 'krapao-pork.webp', 18], ['ข้าวกะเพราไก่', 50, 'krapao-chicken.webp', 20],
    ['กะเพรากุ้งสด', 75, 'krapao-shrimp.webp', 8], ['ไข่ดาวเพิ่ม', 10, 'fried-egg.webp', 40],
] as [$title, $price, $img, $qty]) {
    $listings[] = FreshMarketListing::create([
        'seller_id' => $shop->id, 'category_id' => $category, 'title' => $title, 'description' => $title.' ทำสดทุกจาน เผ็ดน้อยบอกได้',
        'price' => $price, 'store_price' => $price, 'unit' => 'จาน', 'quantity_available' => $qty, 'track_stock' => true,
        'main_image_url' => "$base/images/taladsod/$img", 'images' => ["$base/images/taladsod/$img"],
        'latitude' => 13.7295, 'longitude' => 100.5215, 'status' => 'active', 'is_available' => true, 'created_via' => 'web',
    ]);
}
foreach ([['pending', 'paid', 6, 0], ['preparing', 'paid', 18, 1], ['ready', 'paid', 32, 2], ['completed', 'paid', 1500, 3]] as $i => [$state, $pay, $min, $b]) {
    $l = $listings[$i];
    $o = new FreshMarketOrder;
    $o->forceFill($only('fresh_market_orders', [
        'order_number' => 'FM-DEMO-'.(101 + $i), 'buyer_id' => $buyers[$b]->id, 'seller_id' => $shop->id, 'listing_id' => $l->id, 'quantity' => 2,
        'unit_price' => $l->price, 'total_amount' => $l->price * 2, 'platform_fee' => 0, 'gp_rate' => 0, 'seller_earning' => $l->price * 2,
        'delivery_type' => $i === 2 ? 'pickup' : 'rider', 'delivery_fee' => $i === 2 ? 0 : 25, 'payment_method' => 'wallet', 'payment_status' => $pay,
        'paid_at' => now()->subMinutes($min), 'order_status' => $state, 'delivery_address' => '99 ถนนพระราม 4 เขตบางรัก กรุงเทพฯ',
        'buyer_latitude' => 13.7391, 'buyer_longitude' => 100.5310, 'completed_at' => $state === 'completed' ? now()->subDay() : null,
        'created_at' => now()->subMinutes($min),
    ]))->save();
}
$wallets->getOrCreateMarketWallet($owner)->forceFill(['balance' => 640])->save();

// 🛵 ไรเดอร์
$ru = $user('rider-demo@example.test', 'ชาติ ส่งไว');
$rider = Rider::query()->where('user_id', $ru->id)->first() ?? new Rider;
$rider->forceFill($only('riders', [
    'user_id' => $ru->id, 'full_name' => 'ชาติ ส่งไว', 'phone' => '0800000000', 'status' => 'approved', 'availability' => 'online',
    'rider_type' => 'delivery', 'vehicle_type' => 'motorcycle', 'vehicle_plate' => '1กข 0000', 'vehicle_brand' => 'Honda Wave125i',
    'vehicle_color' => 'แดง', 'vehicle_engine_type' => 'injection', 'vehicle_engine_cc' => 125, 'vehicle_fuel_type' => 'gasohol_95', 'province' => 'กรุงเทพมหานคร',
    'approved_at' => now()->subDays(20), 'pdpa_consent_at' => now(), 'share_location_consent_at' => now(), 'rating' => 4.9, 'rating_count' => 12,
    'total_jobs' => 14, 'completed_jobs' => 14, 'last_latitude' => 13.7300, 'last_longitude' => 100.5220, 'last_location_update' => now(),
]))->save();
RiderJob::query()->where('title', 'like', '%(ตัวอย่าง)%')->forceDelete();
foreach ([['delivering', 0, 38], ['completed', 3, 35], ['completed', 26, 41], ['completed', 28, 33]] as [$state, $hours, $fee]) {
    $j = new RiderJob;
    $j->forceFill($only('rider_jobs', [
        'rider_id' => $rider->id, 'job_type' => 'shop_delivery', 'title' => 'ส่งอาหาร (ตัวอย่าง)', 'status' => $state,
        'pickup_address' => 'ครัวป้าแก้ว ถนนสีลม', 'pickup_contact_name' => 'ครัวป้าแก้ว', 'pickup_latitude' => 13.7295, 'pickup_longitude' => 100.5215,
        'delivery_address' => '99 ถนนพระราม 4 เขตบางรัก', 'delivery_contact_name' => 'วิชัย', 'delivery_latitude' => 13.7391, 'delivery_longitude' => 100.5310,
        'distance_km' => 2.4, 'total_fee' => $fee + 9, 'rider_earnings' => $fee, 'platform_fee' => 9, 'accepted_at' => now()->subHours($hours)->subMinutes(25),
        'completed_at' => $state === 'completed' ? now()->subHours($hours) : null, 'created_at' => now()->subHours($hours)->subMinutes(30),
    ]))->save();
}
$wallets->getOrCreateRiderWallet($ru)->forceFill(['balance' => 109])->save();

// 📈 นักธุรกิจ + ทีมตัวอย่าง (ยอดเล็ก ไม่ชวนให้คิดว่าเป็นรายได้ที่รับประกัน)
$pu = $user('partner-demo@example.com', 'ดาว แนะนำดี');
$plan = MlmPlan::query()->where('is_active', true)->orderByDesc('is_default')->first() ?? MlmPlan::query()->first();
if ($plan !== null) {
    $member = function (User $u, string $code, ?MlmMember $up, string $type = 'business') use ($plan, $only): MlmMember {
        $m = MlmMember::query()->where('user_id', $u->id)->first() ?? new MlmMember;
        $m->forceFill($only('mlm_members', [
            'user_id' => $u->id, 'mlm_plan_id' => $plan->id, 'member_code' => $code, 'status' => 'active', 'is_qualified' => true, 'member_type' => $type,
            'original_sponsor_id' => $up?->id, 'unilevel_sponsor_id' => $up?->id, 'management_sponsor_id' => $type === 'business' ? $up?->id : null,
            'unilevel_level' => $up ? $up->unilevel_level + 1 : 0, 'joined_at' => now()->subDays(40), 'business_since' => $type === 'business' ? now()->subDays(40) : null,
            'total_direct_referrals' => $up ? 0 : 4, 'total_team_members' => $up ? 0 : 5, 'total_pv' => 120, 'total_team_pv' => $up ? 0 : 480,
        ]))->save();

        return $m->fresh();
    };
    $me = $member($pu, 'MLMDEMO01', null);
    $kids = [];
    foreach (['น้ำ ขายผัก', 'ต้น ร้านกาแฟ', 'มะลิ ทำขนม', 'บอล ส่งของ'] as $i => $name) {
        $kids[] = $member($user('team'.($i + 1).'-demo@example.test', $name), 'MLMDEMO1'.$i, $i === 3 ? $kids[0] : $me, $i < 2 ? 'business' : 'consumer');
    }
    MlmCommission::query()->where('user_id', $pu->id)->delete();
    foreach ([['paid', 12.5, 0, 9], ['paid', 8, 1, 6], ['approved', 6.25, 2, 3], ['pending', 15, 1, 1], ['cancelled', 5, 0, 12]] as [$state, $amount, $from, $days]) {
        $c = new MlmCommission;
        $c->forceFill($only('mlm_commissions', [
            'mlm_member_id' => $me->id, 'mlm_plan_id' => $plan->id, 'user_id' => $pu->id, 'from_member_id' => $kids[$from]->id, 'type' => 'direct_referral', 'level' => 1,
            'pv_amount' => $amount * 4, 'sales_amount' => $amount * 40, 'commission_amount' => $amount, 'status' => $state,
            'approved_at' => $state === 'pending' ? null : now()->subDays($days), 'paid_at' => $state === 'paid' ? now()->subDays($days) : null,
            'created_at' => now()->subDays($days),
        ]))->save();
    }
}

// 💼 กระเป๋าส่วนตัว: ผู้ซื้อคนแรกและนักธุรกิจมีประวัติเงินเข้าออกให้ดู
foreach ([$buyers[0], $pu, $ru, $owner, User::query()->where('email', 'seller-demo@example.test')->first()] as $u) {
    $w = $wallets->getOrCreateWallet($u);
    DB::table('wallet_transactions')->where('transaction_id', 'like', 'DEMO-'.$u->id.'-%')->delete();
    $balance = 0.0;
    foreach ([['deposit', 500, 'เติมเงินด้วยการโอน (แนบสลิป)', 9], ['fee', -145, 'ชำระค่าสินค้า ออเดอร์ DEMO-0999', 6], ['refund', 55, 'คืนเงินออเดอร์ที่ยกเลิก', 5], ['transfer_out', -100, 'โอนให้สมาชิก', 2]] as $i => [$type, $amount, $text, $days]) {
        $t = new WalletTransaction;
        $t->forceFill($only('wallet_transactions', [
            'wallet_id' => $w->id, 'user_id' => $u->id, 'transaction_id' => 'DEMO-'.$u->id.'-'.$i, 'type' => $type, 'amount' => abs($amount),
            'balance_before' => $balance, 'balance_after' => $balance + $amount, 'currency' => 'THB', 'description' => $text, 'status' => 'completed',
            'completed_at' => now()->subDays($days), 'created_at' => now()->subDays($days),
        ]))->save();
        $balance += $amount;
    }
    $w->forceFill(['balance' => $balance, 'status' => 'active', 'pin_hash' => Hash::make('482915')])->save();
}
$seller = User::query()->where('email', 'seller-demo@example.test')->first();
$wallets->getOrCreateShopWallet($seller)->forceFill(['balance' => 2450.50])->save();

// 🏦 บัญชีรับเงินและคำขอถอนของนักธุรกิจ
$method = App\Models\PaymentMethod::query()->where('user_id', $pu->id)->first() ?? new App\Models\PaymentMethod;
$method->forceFill($only('payment_methods', [
    'user_id' => $pu->id, 'type' => 'bank_transfer', 'name' => 'บัญชีรับเงินหลัก', 'account_name' => $pu->name, 'account_number' => '000-0-00000-0',
    'bank_name' => 'ธนาคารตัวอย่าง', 'bank_code' => 'KBANK', 'is_default' => true, 'is_active' => true, 'is_verified' => true, 'verified_at' => now(),
    'verification_status' => 'verified',
]))->save();
DB::table('withdrawal_requests')->where('request_id', 'like', 'DEMO-%')->delete();
foreach ([['pending', 100, 0], ['completed', 150, 15]] as $i => [$state, $amount, $days]) {
    DB::table('withdrawal_requests')->insert($only('withdrawal_requests', [
        'user_id' => $pu->id, 'wallet_id' => $wallets->getOrCreateWallet($pu)->id, 'request_id' => 'DEMO-W'.$i, 'amount' => $amount, 'fee' => 0,
        'tax' => $amount * 0.03, 'net_amount' => $amount * 0.97, 'currency' => 'THB', 'status' => $state, 'payment_method_id' => $method->id,
        'payment_type' => 'bank_transfer', 'payment_details' => json_encode(['bank_name' => 'ธนาคารตัวอย่าง']), 'created_at' => now()->subDays($days), 'updated_at' => now(),
    ]));
}

// 🛒 ตะกร้าของผู้ซื้อ + ออเดอร์แบบพัสดุของร้าน e-commerce
$product = App\Models\Product::query()->where('sku', 'DEMO-KP-PORK')->first();
App\Models\ShoppingCart::query()->updateOrCreate(['user_id' => $buyers[0]->id, 'product_id' => $product->id], ['quantity' => 2]);
$source = App\Models\Order::query()->where('order_number', 'DEMO-1002')->with('items')->first();
$parcel = App\Models\Order::query()->where('order_number', 'DEMO-1005')->first();
if (! $parcel) {
    $parcel = $source->replicate();
    $parcel->forceFill(['order_number' => 'DEMO-1005', 'delivery_method' => 'parcel'])->save();
    foreach ($source->items as $item) {
        $item->replicate()->forceFill(['order_id' => $parcel->id])->save();
    }
}
$job = RiderJob::query()->where('title', 'ส่งอาหาร (ตัวอย่าง)')->where('status', 'delivering')->latest('id')->first();
$ids = is_file($idsPath) ? (array) json_decode((string) file_get_contents($idsPath), true) : [];
file_put_contents($idsPath, json_encode(['parcel' => $parcel->id, 'job' => $job->id] + $ids));

echo "เติมข้อมูลตัวอย่างสำหรับบทเรียนเสร็จ\n";
