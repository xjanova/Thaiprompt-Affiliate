<?php

/**
 * เติมข้อมูลสมมติให้ทุกหน้าจอของคู่มือมีเนื้อหา (ต่อจาก seed-demo.php และ seed-demo-lessons.php)
 *
 * ⚠️ ใช้กับฐานข้อมูลทดลองบนเครื่องเท่านั้น (APP_ENV=local และชื่อฐานมีคำว่า demo) — คน เบอร์ บัญชี และยอดเงินทั้งหมดสมมติขึ้น
 *
 *   php scripts/classroom-guides/seed-demo-guides.php --base=http://127.0.0.1:8790 --ids=/path/ids.json
 *   แล้วรัน node scripts/classroom-guides/capture-topics.cjs all --base=... --ids=/path/ids.json
 *
 * รันซ้ำได้ (หาแถวเดิมก่อนเขียนทับทุกตาราง) และเขียนเลขรายการของทุกหน้าลง ids.json ให้สคริปต์ถ่ายภาพ
 */

use App\Models\User;
use App\Models\VendorStore;
use App\Services\WalletService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $arg, $m)) {
        $opts[$m[1]] = $m[2];
    }
}
$base = rtrim($opts['base'] ?? (string) config('app.url'), '/');
$idsPath = $opts['ids'] ?? sys_get_temp_dir().'/classroom-guide-ids.json';

if (! app()->environment('local') || ! str_contains(strtolower((string) DB::getDatabaseName()), 'demo')) {
    fwrite(STDERR, "ปฏิเสธ: ใช้ได้เฉพาะ APP_ENV=local และฐานข้อมูลที่ชื่อมีคำว่า demo\n");
    exit(1);
}

$ids = is_file($idsPath) ? (array) json_decode((string) file_get_contents($idsPath), true) : [];
$columns = [];

/**
 * เขียน 1 แถว: เจอแถวเดิมตาม $key = แก้ทับ ไม่เจอ = เพิ่ม · คอลัมน์บังคับที่ไม่ได้ใส่ เติมค่าตามชนิดให้เอง
 * คอลัมน์ที่ตารางไม่มี (schema ต่างรุ่น) ถูกตัดทิ้ง · ตารางไหนพัง บอกชื่อแล้วทำตารางถัดไปต่อ
 */
$put = function (string $table, array $key, array $row = []) use (&$columns): int {
    try {
        $columns[$table] ??= collect(Schema::getColumns($table))->keyBy('name');
        $cols = $columns[$table];
        $data = $key + $row;
        foreach ($cols as $name => $c) {
            if (array_key_exists($name, $data) || $c['nullable'] || $c['default'] !== null || $c['auto_increment']) {
                continue;
            }
            $data[$name] = match (true) {
                $c['type_name'] === 'enum' => trim(explode(',', substr($c['type'], 5, -1))[0], "'"),
                in_array($c['type_name'], ['json', 'longtext'], true) => '[]',
                in_array($c['type_name'], ['date', 'datetime', 'timestamp'], true) => now(),
                $c['type_name'] === 'time' => '09:00:00',
                in_array($c['type_name'], ['varchar', 'char', 'text'], true) => 'demo-'.substr(md5($table.$name.json_encode($key)), 0, 12),
                default => 0,
            };
        }
        $data += ['created_at' => now(), 'updated_at' => now()];
        $data = array_intersect_key($data, $cols->all());
        $data = array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, $data);
        $found = DB::table($table)->where(array_intersect_key($key, $cols->all()))->first();
        if ($found) {
            DB::table($table)->where('id', $found->id)->update($data);

            return (int) $found->id;
        }

        return (int) DB::table($table)->insertGetId($data);
    } catch (Throwable $e) {
        echo "ข้าม {$table}: ".Str::limit($e->getMessage(), 220)."\n";

        return 0;
    }
};

$by = fn (string $email): User => User::query()->where('email', $email)->firstOrFail();
$seller = $by('seller-demo@example.test');
$partner = $by('partner-demo@example.com');
$riderUser = $by('rider-demo@example.test');
$market = $by('market-demo@example.test');
$admin = $by('admin-demo@example.test');
$b = User::query()->where('email', 'like', 'buyer%-demo@example.test')->orderBy('id')->get();
$store = VendorStore::query()->where('user_id', $seller->id)->firstOrFail();
$products = DB::table('products')->where('seller_id', $seller->id)->orderBy('id')->get();
$riderId = (int) DB::table('riders')->where('user_id', $riderUser->id)->value('id');
$shopId = (int) DB::table('fresh_market_sellers')->where('user_id', $market->id)->value('id');
$wallets = app(WalletService::class);

// คนสมัครไรเดอร์ที่ยังรอผล (หน้าสถานะใบสมัคร)
$applicant = User::query()->where('email', 'newrider-demo@example.test')->first() ?? new User;
$applicant->forceFill(['name' => 'เอก รอผล', 'email' => 'newrider-demo@example.test', 'password' => Hash::make('demo-pass-1234'), 'email_verified_at' => now(),
    'role' => 'user', 'phone' => '0800000000', 'kyc_status' => 'approved', 'kyc_verified_at' => now()->subDays(3)])->save();
$put('riders', ['user_id' => $applicant->id], ['full_name' => 'เอก รอผล', 'phone' => '0800000000', 'status' => 'pending', 'rider_type' => 'delivery',
    'vehicle_type' => 'motorcycle', 'vehicle_plate' => '2ขค 0000', 'vehicle_engine_type' => 'injection', 'vehicle_engine_cc' => 110,
    'vehicle_fuel_type' => 'gasohol_95', 'province' => 'กรุงเทพมหานคร', 'pdpa_consent_at' => now()]);

// 🎓 ทุกบัญชีเคยเข้าห้องเรียนแล้ว — ไม่งั้นน้อง Eve พาเข้าห้องเรียนครั้งแรกทับหน้าที่จะถ่าย
foreach (User::query()->where('email', 'like', '%-demo@example.%')->pluck('id') as $demoId) {
    $put('classroom_starts', ['user_id' => $demoId], ['entered_at' => now()]);
}

// 🏪 แพ็กเกจร้านที่ใช้บอทได้ + สถิติร้าน
$premium = (int) DB::table('vendor_packages')->where('package_slug', 'premium')->value('id');
$store->forceFill(['package_id' => $premium, 'subscription_status' => 'active', 'subscription_started_at' => now()->subDays(12), 'subscription_expires_at' => now()->addDays(18),
    'rating_average' => 4.7, 'store_rating_count' => 3, 'rating_count' => 3, 'followers_count' => 4, 'service_rating_average' => 4.7, 'shipping_rating_average' => 4.3, 'communication_rating_average' => 5])->save();
$put('vendor_subscriptions', ['store_id' => $store->id, 'package_id' => $premium, 'payment_status' => 'paid'], ['subscription_type' => 'monthly', 'amount' => 2999, 'started_at' => now()->subDays(12), 'expires_at' => now()->addDays(18), 'paid_at' => now()->subDays(12), 'status' => 'active', 'payment_method' => 'wallet']);
$ids['subscription'] = $put('vendor_subscriptions', ['store_id' => $store->id, 'package_id' => (int) DB::table('vendor_packages')->where('package_slug', 'basic')->value('id'), 'payment_status' => 'pending'],
    ['subscription_type' => 'monthly', 'amount' => 999, 'status' => 'pending']);
$ids['store_slug'] = $store->store_slug;
$ids['store'] = $store->id;
$ids['product_slug'] = $products[0]->slug;
$ids['product'] = $products[0]->id;

// 🎟️ คูปอง
$ids['coupon'] = $put('coupons', ['code' => 'KRUA20'], ['store_id' => $store->id, 'user_id' => $seller->id, 'name' => 'ลด 20 บาท เมื่อซื้อครบ 150', 'description' => 'ใช้ได้กับทุกเมนูของร้าน', 'discount_type' => 'fixed', 'discount_value' => 20,
    'min_purchase' => 150, 'usage_limit' => 50, 'used_count' => 7, 'starts_at' => now()->subDays(3), 'expires_at' => now()->addDays(20), 'is_active' => true, 'is_public' => true]);
$put('coupons', ['code' => 'SHIPFREE'], ['store_id' => $store->id, 'user_id' => $seller->id, 'name' => 'ส่งฟรีวันศุกร์', 'discount_type' => 'free_shipping', 'discount_value' => 0, 'min_purchase' => 200, 'usage_limit' => 30, 'used_count' => 30,
    'starts_at' => now()->subDays(30), 'expires_at' => now()->subDays(2), 'is_active' => false, 'is_public' => true]);

// ⭐ รีวิวร้านและสินค้า
$orders = DB::table('orders')->pluck('id', 'order_number');
foreach ([[0, 5, 'อาหารยังร้อนตอนมาถึง แพ็กดีมาก', 'ขอบคุณมากค่ะ แวะมาอุดหนุนอีกนะคะ'], [1, 5, 'รสชาติเหมือนกินที่ร้าน', null], [3, 4, 'อร่อย แต่รอนานหน่อยช่วงเที่ยง', null]] as $i => [$n, $stars, $text, $reply]) {
    $r = $put('store_ratings', ['store_id' => $store->id, 'user_id' => $b[$n]->id], ['order_id' => $orders->values()[$i] ?? null, 'rating' => $stars, 'service_rating' => 5, 'shipping_rating' => $stars, 'communication_rating' => 5,
        'comment' => $text, 'is_verified_purchase' => true, 'is_approved' => true, 'seller_response' => $reply, 'seller_responded_at' => $reply ? now()->subDay() : null, 'created_at' => now()->subDays($i + 1)]);
    $ids['rating'] = $i === 2 ? $r : ($ids['rating'] ?? $r);
    $put('product_reviews', ['product_id' => $products[$i]->id, 'user_id' => $b[$n]->id], ['rating' => $stars, 'title' => 'ถูกใจ', 'comment' => $text, 'is_verified_purchase' => true, 'is_approved' => true]);
}
foreach ($b as $u) {
    $put('store_followers', ['store_id' => $store->id, 'user_id' => $u->id]);
    $put('fresh_market_shop_followers', ['seller_id' => $shopId, 'user_id' => $u->id], ['notify' => 1]);
}

// 👥 พนักงานร้าน
$dep = $put('departments', ['store_id' => $store->id, 'code' => 'DEMO-KIT'], ['name' => 'ครัว', 'description' => 'ปรุงอาหารและแพ็กกล่อง', 'is_active' => true]);
$dep2 = $put('departments', ['store_id' => $store->id, 'code' => 'DEMO-FRONT'], ['name' => 'หน้าร้าน', 'description' => 'รับออเดอร์และคิดเงิน', 'is_active' => true]);
$pos1 = $put('positions', ['store_id' => $store->id, 'code' => 'DEMO-COOK'], ['title' => 'แม่ครัว', 'department_id' => $dep, 'level' => 'staff', 'min_salary' => 12000, 'max_salary' => 15000, 'is_active' => true]);
$pos2 = $put('positions', ['store_id' => $store->id, 'code' => 'DEMO-CASH'], ['title' => 'แคชเชียร์', 'department_id' => $dep2, 'level' => 'staff', 'min_salary' => 11000, 'max_salary' => 13000, 'is_active' => true]);
$ids['employee'] = $put('employees', ['store_id' => $store->id, 'employee_id' => 'EMP-DEMO-1'], ['department_id' => $dep, 'position_id' => $pos1, 'first_name' => 'สมใจ', 'last_name' => 'ใจดี', 'first_name_th' => 'สมใจ', 'last_name_th' => 'ใจดี', 'nickname' => 'ใจ',
    'mobile_phone' => '0800000000', 'work_email' => 'staff1@example.test', 'hire_date' => now()->subMonths(7)->toDateString(), 'employment_type' => 'full_time', 'employment_status' => 'active', 'basic_salary' => 13000, 'work_start_time' => '08:00', 'work_end_time' => '17:00']);
$put('employees', ['store_id' => $store->id, 'employee_id' => 'EMP-DEMO-2'], ['department_id' => $dep2, 'position_id' => $pos2, 'first_name' => 'มานพ', 'last_name' => 'ขยัน', 'first_name_th' => 'มานพ', 'last_name_th' => 'ขยัน', 'mobile_phone' => '0800000000',
    'hire_date' => now()->subMonths(1)->toDateString(), 'employment_type' => 'part_time', 'employment_status' => 'probation', 'basic_salary' => 11000]);
$put('work_shifts', ['store_id' => $store->id, 'code' => 'DEMO-AM'], ['name' => 'กะเช้า', 'start_time' => '08:00', 'end_time' => '14:00', 'break_duration_minutes' => 30, 'color' => '#f59e0b', 'is_active' => true]);
$put('work_shifts', ['store_id' => $store->id, 'code' => 'DEMO-PM'], ['name' => 'กะบ่าย', 'start_time' => '14:00', 'end_time' => '21:00', 'break_duration_minutes' => 30, 'color' => '#2563eb', 'is_active' => true]);

// 🧾 POS: เครื่อง กะ บิล หมวด โฆษณา ฉลาก
$dev = $put('pos_devices', ['device_code' => 'POS-DEMO-1'], ['store_id' => $store->id, 'device_name' => 'แท็บเล็ตหน้าร้าน', 'device_type' => 'tablet', 'license_key' => 'DEMO-0000-0000-0001', 'subscription_status' => 'active', 'subscription_starts_at' => now()->subDays(10),
    'subscription_ends_at' => now()->addDays(20), 'is_active' => true, 'is_online' => true, 'last_online_at' => now(), 'total_transactions' => 3, 'total_sales' => 345, 'last_transaction_at' => now()->subMinutes(20)]);
$ses = $put('pos_sessions', ['session_code' => 'SES-DEMO-1'], ['pos_device_id' => $dev, 'user_id' => $seller->id, 'opened_at' => now()->subHours(4), 'status' => 'open', 'opening_cash' => 500, 'total_transactions' => 3, 'total_sales' => 345, 'total_cash_sales' => 235, 'total_other_sales' => 110]);
$put('pos_sessions', ['session_code' => 'SES-DEMO-0'], ['pos_device_id' => $dev, 'user_id' => $seller->id, 'opened_at' => now()->subDay()->subHours(8), 'closed_at' => now()->subDay(), 'status' => 'closed', 'opening_cash' => 500, 'closing_cash' => 1280, 'expected_cash' => 1280, 'cash_difference' => 0, 'total_transactions' => 9, 'total_sales' => 990, 'total_cash_sales' => 780, 'total_other_sales' => 210]);
foreach ([['cash', 125, 'completed', 200], ['qr', 110, 'completed', 110], ['cash', 110, 'completed', 120]] as $i => [$method, $total, $state, $paid]) {
    $bill = $put('pos_transactions', ['transaction_code' => 'BILL-DEMO-'.($i + 1)], ['pos_device_id' => $dev, 'pos_session_id' => $ses, 'store_id' => $store->id, 'user_id' => $seller->id, 'receipt_number' => 'R-DEMO-000'.($i + 1), 'transaction_date' => now()->subMinutes(20 + $i * 45),
        'subtotal' => $total, 'total_amount' => $total, 'payment_method' => $method, 'amount_paid' => $paid, 'change_amount' => $paid - $total, 'payment_status' => 'completed', 'status' => $state, 'total_items' => 1, 'total_quantity' => 2]);
    $p = $products[$i];
    $put('pos_transaction_items', ['pos_transaction_id' => $bill, 'product_id' => $p->id], ['product_name' => $p->name, 'product_sku' => $p->sku, 'unit_price' => $total / 2, 'original_price' => $total / 2, 'quantity' => 2, 'subtotal' => $total, 'total' => $total]);
    $ids['bill'] = $bill;
}
foreach ([['ข้าวจานเดียว', 'rice', '#f97316'], ['เครื่องดื่ม', 'drink', '#0ea5e9']] as $i => [$name, $slug, $color]) {
    $cat = $put('pos_categories', ['store_id' => $store->id, 'slug' => 'demo-'.$slug], ['name' => $name, 'color' => $color, 'order' => $i, 'is_active' => true, 'show_in_pos' => true]);
    if ($i === 0) {
        foreach ($products->take(4) as $n => $p) {
            $put('pos_category_product', ['pos_category_id' => $cat, 'product_id' => $p->id], ['order' => $n]);
        }
    }
}
$put('pos_advertisements', ['store_id' => $store->id, 'title' => 'เซตกลางวัน 59 บาท'], ['type' => 'image', 'image_url' => "$base/images/taladsod/krapao-pork.webp", 'description' => 'แสดงบนจอฝั่งลูกค้า', 'duration_seconds' => 8, 'is_active' => true, 'view_count' => 42]);
$key = $put('pos_api_keys', ['key' => 'demo-key-hidden'], ['shop_id' => $store->id, 'name' => 'เครื่องหน้าร้าน', 'key_prefix' => 'pos_demo', 'max_terminals' => 3, 'is_active' => true, 'created_by' => $seller->id, 'last_used_at' => now()]);
$ids['pos_terminal'] = $put('pos_terminals', ['device_id' => 'DEMO-PC-1'], ['api_key_id' => $key, 'shop_id' => $store->id, 'product_key' => 'DEMO-KEY-1', 'device_name' => 'คอมหน้าร้าน', 'terminal_name' => 'เคาน์เตอร์ 1', 'platform' => 'windows', 'app_version' => '1.4.0', 'is_active' => true, 'status' => 'active', 'is_verified' => true, 'registered_at' => now()->subDays(8), 'last_seen_at' => now(), 'last_sync_at' => now()]);
$ids['label'] = $put('pos_label_prints', ['print_session_id' => 'DEMO-PRINT-1'], ['user_id' => $seller->id, 'print_type' => 'product_label', 'products' => $products->take(2)->map(fn ($p) => ['id' => $p->id, 'product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'price' => (float) $p->price, 'quantity' => 6])->values()->all(),
    'total_labels' => 12, 'sheets_count' => 1, 'paper_size' => 'A4', 'status' => 'completed', 'printed_at' => now()->subHour()]);
$put('pos_settings', ['store_id' => $store->id], ['store_display_name' => 'ครัวคุณแม่', 'receipt_header' => 'ครัวคุณแม่ (ร้านตัวอย่าง)', 'receipt_footer' => 'ขอบคุณที่อุดหนุน']);
$ids['pos_device'] = $dev;
$ids['pos_session'] = $ses;
$ids['pos_key'] = $key;

// 🧾 ใบกำกับภาษี รับชำระเงินตรง ออเดอร์ที่ต้องชี้แจง Official Shop ไลฟ์
$ids['tax_invoice'] = $put('tax_invoice_requests', ['request_number' => 'TIR-DEMO-1'], ['seller_id' => $seller->id, 'store_id' => $store->id, 'period_from' => now()->subMonth()->startOfMonth()->toDateString(), 'period_to' => now()->subMonth()->endOfMonth()->toDateString(), 'record_count' => 6,
    'sale_total' => 128.4, 'base_total' => 120, 'vat_total' => 8.4, 'tax_id' => '0000000000000', 'taxpayer_name' => 'ร้านครัวคุณแม่ (ตัวอย่าง)', 'taxpayer_address' => '99 ถนนสีลม บางรัก กรุงเทพฯ 10500', 'branch' => 'สำนักงานใหญ่', 'status' => 'pending']);
$put('sms_checker_devices', ['device_id' => 'DEMO-PHONE-1'], ['device_name' => 'มือถือร้าน', 'status' => 'active', 'platform' => 'android', 'app_version' => '2.1', 'store_id' => $store->id, 'user_id' => $seller->id, 'last_active_at' => now()]);
$put('sms_gateway_bank_accounts', ['store_id' => $store->id, 'account_number' => '000-0-00000-0'], ['bank_code' => 'KBANK', 'bank_name' => 'ธนาคารตัวอย่าง', 'account_name' => 'ร้านครัวคุณแม่', 'is_active' => true, 'is_primary' => true]);
$case = ['reason_code' => null, 'status' => 'open', 'was_paid' => true, 'opened_at' => now()->subHours(3)];
$put('shop_order_cases', ['order_no' => 'DEMO-1001'], ['source_type' => 'order', 'source_id' => $orders['DEMO-1001'], 'seller_user_id' => $seller->id, 'vendor_store_id' => $store->id, 'buyer_id' => $b[0]->id, 'kind' => 'not_accepted', 'amount' => 110, 'waited_minutes' => 42] + $case);
$put('shop_order_cases', ['order_no' => 'FM-DEMO-101'], ['source_type' => 'fresh_market_order', 'source_id' => (int) DB::table('fresh_market_orders')->where('order_number', 'FM-DEMO-101')->value('id'), 'seller_user_id' => $market->id, 'fresh_market_seller_id' => $shopId, 'buyer_id' => $b[0]->id, 'kind' => 'not_accepted', 'amount' => 110, 'waited_minutes' => 35] + $case);
$osp = $put('official_shop_products', ['product_id' => $products[0]->id], ['store_id' => $store->id, 'selection_type' => 'best_seller', 'ai_score' => 82, 'is_active' => true, 'selected_at' => now()->subDays(6), 'expires_at' => now()->addDays(24)]);
$put('official_shop_warnings', ['official_shop_product_id' => $osp], ['product_id' => $products[0]->id, 'store_id' => $store->id, 'status' => 'pending', 'current_score' => 68, 'required_score' => 75, 'warning_message' => 'คะแนนสินค้าต่ำกว่าเกณฑ์ เพิ่มรูปและคำอธิบายให้ครบ', 'warned_at' => now()->subDay(), 'deadline_at' => now()->addDays(6)]);
$ids['live'] = $put('live_sessions', ['store_id' => $store->id, 'title' => 'เมนูใหม่ประจำสัปดาห์'], ['user_id' => $seller->id, 'description' => 'ทำให้ดูสด ๆ พร้อมราคาพิเศษในไลฟ์', 'status' => 'scheduled', 'scheduled_at' => now()->addHours(3), 'comments_enabled' => true]);
$put('live_session_products', ['live_session_id' => $ids['live'], 'product_id' => $products[0]->id], ['live_price' => 49, 'quota' => 20]);

// 💬 แชทกับลูกค้า
foreach (['customer' => [$b[0]->id, 'ขอเผ็ดน้อยได้ไหมคะ'], 'seller' => [$seller->id, 'ได้ค่ะ จดไว้ให้แล้วค่ะ']] as $type => [$uid, $text]) {
    $put('order_messages', ['order_id' => $orders['DEMO-1001'], 'sender_id' => $uid], ['sender_type' => $type, 'message' => $text, 'is_read' => $type === 'seller']);
}

// 🔔 แจ้งเตือน
foreach ([$seller, $b[0], $partner, $riderUser] as $u) {
    foreach ([['order', 'ออเดอร์อัปเดตแล้ว', 'ร้านรับออเดอร์และกำลังเตรียมของ'], ['wallet', 'เงินเข้ากระเป๋า', 'เติมเงิน 500 บาทสำเร็จ'], ['system', 'อัปเดตระบบ', 'ห้องเรียนมีคู่มือใหม่ให้อ่าน']] as $i => [$type, $title, $text]) {
        $put('notifications', ['user_id' => $u->id, 'title' => $title], ['type' => $type, 'message' => $text, 'is_sent' => true, 'is_read' => $i === 2, 'notifiable_type' => User::class, 'notifiable_id' => $u->id, 'created_at' => now()->subHours($i * 5)]);
        $put('user_notifications', ['user_id' => $u->id, 'title' => $title], ['body' => $text, 'type' => $type, 'is_read' => $i === 2, 'created_at' => now()->subHours($i * 5)]);
    }
}

// 🎫 ตั๋วช่วยเหลือ
$tcat = (int) DB::table('ticket_categories')->value('id');
$ids['ticket'] = $put('tickets', ['ticket_number' => 'TK-DEMO-1'], ['user_id' => $b[0]->id, 'category_id' => $tcat, 'priority' => 'medium', 'status' => 'in_progress', 'subject' => 'โอนเติมเงินแล้วยอดยังไม่เข้า', 'description' => 'โอนเมื่อเช้า 10:15 น. จำนวน 500 บาท แนบสลิปไว้แล้ว', 'last_reply_at' => now()->subHour(), 'first_response_at' => now()->subHours(2), 'created_at' => now()->subHours(5)]);
$put('ticket_replies', ['ticket_id' => $ids['ticket'], 'user_id' => $admin->id], ['message' => 'ได้รับเรื่องแล้ว กำลังตรวจสลิปกับบัญชีธนาคาร จะแจ้งผลในตั๋วนี้', 'created_at' => now()->subHours(2)]);
$put('ticket_replies', ['ticket_id' => $ids['ticket'], 'user_id' => $b[0]->id], ['message' => 'ขอบคุณค่ะ รอผลได้ค่ะ', 'created_at' => now()->subHour()]);
$put('tickets', ['ticket_number' => 'TK-DEMO-2'], ['user_id' => $b[0]->id, 'category_id' => $tcat, 'priority' => 'low', 'status' => 'resolved', 'subject' => 'เปลี่ยนเบอร์โทรในโปรไฟล์', 'description' => 'ต้องการเปลี่ยนเบอร์', 'resolved_at' => now()->subDays(3), 'created_at' => now()->subDays(4)]);

// 🧰 บริการและการจอง
$cat = DB::table('service_categories')->where('slug', 'computer-it')->first() ?? DB::table('service_categories')->first();
$ids['service_category'] = $cat->slug;
$ids['service_category_id'] = $cat->id;
$prov = $put('service_providers', ['user_id' => $b[1]->id], ['owner_id' => $b[1]->id, 'name' => 'ช่างอาร์ม ซ่อมคอม (ตัวอย่าง)', 'display_name' => 'ช่างอาร์ม', 'phone' => '0800000000', 'bio' => 'ซ่อมคอมและมือถือถึงบ้าน', 'rating' => 4.8, 'total_reviews' => 5, 'total_bookings' => 9, 'status' => 'available', 'is_verified' => true, 'verification_status' => 'approved', 'is_active' => true, 'service_all_areas' => true, 'current_latitude' => 13.7310, 'current_longitude' => 100.5240, 'last_location_update' => now()]);
foreach (['ล้างเครื่องและลงโปรแกรม', 'เปลี่ยนจอมือถือ'] as $i => $name) {
    $sid = $put('services', ['slug' => 'demo-service-'.($i + 1)], ['category_id' => $cat->id, 'owner_id' => $b[1]->id, 'name' => $name, 'description' => 'ช่างไปถึงบ้าน ตรวจอาการก่อนแล้วแจ้งราคา ไม่ซ่อมไม่คิดค่าอะไหล่', 'short_description' => 'ช่างไปถึงบ้าน', 'base_price' => 450 + 350 * $i, 'duration_minutes' => 90, 'is_active' => true, 'average_rating' => 4.8, 'booking_count' => 9, 'min_booking_hours' => 2]);
    $ids['service'] ??= $sid;
}
$put('service_provider_categories', ['provider_id' => $prov, 'category_id' => $cat->id]);
foreach ([['BK-DEMO-1', 'provider_on_way', 2, 'paid'], ['BK-DEMO-2', 'completed', -72, 'paid']] as $i => [$no, $state, $h, $pay]) {
    $bk = $put('service_bookings', ['booking_number' => $no], ['user_id' => $b[0]->id, 'service_id' => $ids['service'], 'category_id' => $cat->id, 'provider_id' => $prov, 'scheduled_at' => now()->addHours($h), 'service_duration_minutes' => 90, 'base_price' => 450, 'subtotal' => 450, 'total_amount' => 450, 'payment_method' => 'wallet', 'payment_status' => $pay,
        'status' => $state, 'customer_notes' => 'คอมเปิดไม่ติด', 'provider_accepted_at' => now()->subHour(), 'confirmed_at' => now()->subHour(), 'completed_at' => $state === 'completed' ? now()->subDays(3) : null, 'metadata' => ['address' => '99 ถนนพระราม 4 เขตบางรัก กรุงเทพฯ'], 'created_at' => now()->addHours($h)->subDay()]);
    $put('service_booking_locations', ['booking_id' => $bk], ['address' => '99 ถนนพระราม 4 เขตบางรัก', 'address_line' => '99 ถนนพระราม 4 เขตบางรัก', 'latitude' => 13.7391, 'longitude' => 100.5310, 'province' => 'กรุงเทพมหานคร', 'district' => 'บางรัก']);
    $put('service_booking_tracking', ['booking_id' => $bk, 'provider_id' => $prov], ['status' => $state, 'latitude' => 13.7320, 'longitude' => 100.5260, 'distance_to_customer_km' => 1.2, 'estimated_arrival_minutes' => 8]);
    $i === 0 ? $ids['booking'] = $bk : $ids['booking_done'] = $bk;
}
$ids['service_review'] = $put('service_reviews', ['booking_id' => $ids['booking_done']], ['user_id' => $b[0]->id, 'provider_id' => $prov, 'service_id' => $ids['service'], 'rating' => 5, 'comment' => 'มาตรงเวลา อธิบายอาการเครื่องเข้าใจง่าย', 'quality_rating' => 5, 'punctuality_rating' => 5, 'friendliness_rating' => 5, 'is_verified' => true, 'is_visible' => true, 'created_at' => now()->subHours(3)]);
$put('customer_favorite_riders', ['user_id' => $b[0]->id, 'rider_id' => $riderId]);
$put('store_favorite_riders', ['store_user_id' => $seller->id, 'rider_id' => $riderId]);
$put('store_favorite_riders', ['store_user_id' => $market->id, 'rider_id' => $riderId]);
$put('video_coins', ['user_id' => $b[0]->id], ['balance' => 320, 'lifetime_earned' => 420, 'lifetime_exchanged' => 100, 'last_earned_at' => now()]);
$put('video_coin_transactions', ['user_id' => $b[0]->id, 'type' => 'earned_video'], ['amount' => 20, 'balance_before' => 300, 'balance_after' => 320, 'description' => 'ดูคลิปจบ']);

// 💳 NFC หนี้ เติมเงิน 50 ทวิ
$w = $wallets->getOrCreateWallet($b[0]);
$ids['nfc'] = $put('nfc_cards', ['card_number' => '9000000000000001'], ['card_name' => 'การ์ดของฉัน', 'user_id' => $b[0]->id, 'wallet_id' => $w->id, 'card_type' => 'standard', 'status' => 'active', 'is_paired' => true, 'is_enabled' => true, 'daily_spending_limit' => 500, 'monthly_spending_limit' => 5000, 'transaction_limit' => 300, 'paired_at' => now()->subDays(9), 'activated_at' => now()->subDays(9), 'expires_at' => now()->addYears(3), 'last_used_at' => now()->subDay()]);
$put('nfc_transactions', ['transaction_id' => 'NFC-DEMO-1'], ['nfc_card_id' => $ids['nfc'], 'user_id' => $b[0]->id, 'type' => 'payment', 'amount' => 55, 'balance_before' => 365, 'balance_after' => 310, 'status' => 'completed', 'description' => 'จ่ายหน้าร้าน ครัวคุณแม่', 'completed_at' => now()->subDay()]);
$put('wallet_debts', ['user_id' => $partner->id, 'source_type' => 'manual', 'source_id' => 1], ['original_amount' => 60, 'deducted_amount' => 25, 'remaining_amount' => 35, 'reason' => 'ส่วนแบ่งจากออเดอร์ที่คืนเงินลูกค้า', 'status' => 'active']);
$top = $put('wallet_transactions', ['transaction_id' => 'TOPUP-DEMO-1'], ['wallet_id' => $w->id, 'user_id' => $b[0]->id, 'type' => 'deposit', 'amount' => 300, 'balance_before' => 310, 'balance_after' => 610, 'currency' => 'THB', 'description' => 'เติมเงินเข้ากระเป๋า', 'status' => 'pending', 'metadata' => ['topup' => true]]);
$ids['topup'] = 'TOPUP-DEMO-1';
$ids['topup_id'] = $top;
$put('withholding_certificates', ['source_type' => 'withdrawal', 'source_id' => 1], ['user_id' => $partner->id, 'status' => 'issued', 'certificate_number' => '2569/000001', 'payee_kind' => 'individual', 'paid_on' => now()->subDays(15)->toDateString(), 'lines' => [['label' => 'ค่านายหน้า', 'type' => '40(2)', 'income' => 150, 'tax' => 4.5, 'rate' => 3]], 'income_total' => 150, 'tax_total' => 4.5, 'payee_name' => $partner->name, 'issued_at' => now()->subDays(15)]);

// 🎁 ของขวัญ บล็อก ที่อยู่
$put('gift_sends', ['idempotency_key' => 'demo-gift-1'], ['sender_user_id' => $b[1]->id, 'recipient_user_id' => $b[0]->id, 'recipient_role' => 'buyer', 'gift_item_id' => (int) DB::table('gift_items')->where('code', 'bd_star')->value('id'), 'quantity' => 1, 'unit_price' => 29, 'amount_total' => 29, 'recipient_amount' => 0, 'context_type' => 'order', 'context_id' => 1, 'message' => 'ขอบคุณนะ', 'status' => 'completed']);
foreach (['user_gift_items', 'user_cosmetics', 'gift_inventories'] as $t) {
    if (Schema::hasTable($t)) {
        $put($t, ['user_id' => $b[0]->id, 'gift_item_id' => (int) DB::table('gift_items')->where('code', 'bd_star')->value('id')], ['expires_at' => now()->addDays(20), 'is_active' => true]);
    }
}
$put('party_blocks', ['blocker_user_id' => $b[0]->id, 'blocked_user_id' => $b[2]->id], ['blocker_role' => 'buyer', 'blocked_role' => 'buyer', 'reason' => 'ส่งข้อความรบกวน']);
$put('party_reports', ['reporter_user_id' => $b[0]->id, 'target_user_id' => $b[2]->id], ['reporter_role' => 'buyer', 'target_role' => 'buyer', 'category' => 'harassment', 'detail' => 'ส่งข้อความรบกวนซ้ำ ๆ', 'source_type' => 'order_chat', 'status' => 'pending']);
$ids['address'] = (int) DB::table('shipping_addresses')->where('user_id', $b[0]->id)->value('id');
$ids['order'] = $orders['DEMO-1001'];
$ids['order_done'] = $orders['DEMO-0999'];
$ids['order_done_item'] = (int) DB::table('order_items')->where('order_id', $ids['order_done'])->value('id');
$unpaid = App\Models\Order::query()->where('order_number', 'DEMO-1006')->first();
if (! $unpaid) {
    $src = App\Models\Order::query()->where('order_number', 'DEMO-1001')->with('items')->first();
    $unpaid = $src->replicate();
    $unpaid->forceFill(['order_number' => 'DEMO-1006', 'status' => 'pending', 'payment_status' => 'pending', 'payment_method' => 'bank_transfer', 'paid_at' => null])->save();
    foreach ($src->items as $item) {
        $item->replicate()->forceFill(['order_id' => $unpaid->id])->save();
    }
}
$unpaid->forceFill(['created_at' => now(), 'updated_at' => now()])->save();
$ids['order_unpaid'] = $unpaid->id;

// 🛒 ตลาดไทยพร้อม: ตะกร้า ฝากซื้อ ติดตาม
$listing = DB::table('fresh_market_listings')->where('seller_id', $shopId)->orderBy('id')->first();
$ids['listing'] = $listing->id;
$ids['listing_slug'] = $listing->slug ?? $listing->id;
$ids['fresh_shop'] = $shopId;
foreach (DB::table('fresh_market_orders')->where('seller_id', $shopId)->get() as $o) {
    $ids['fm_'.$o->order_status] = $o->id;
}
foreach (['fresh_market_carts', 'fresh_market_cart_items', 'fresh_market_shopping_carts'] as $t) {
    if (Schema::hasTable($t)) {
        $put($t, ['user_id' => $b[0]->id, 'listing_id' => $listing->id], ['quantity' => 2, 'seller_id' => $shopId]);
    }
}
$brand = DB::table('shop_brands')->where('slug', 'punthai')->first();
$branch = DB::table('shop_brand_branches')->where('shop_brand_id', $brand->id)->where('is_active', 1)->orderByRaw('ABS(latitude-13.7391)+ABS(longitude-100.5310)')->first();
$ids['brand'] = $brand->slug;
$ids['branch'] = $branch->id;
$ids['errand'] = $put('brand_errands', ['order_number' => 'ER-DEMO-1'], ['buyer_id' => $b[0]->id, 'shop_brand_id' => $brand->id, 'shop_brand_branch_id' => $branch->id, 'status' => 'searching', 'items' => [['name' => 'อเมริกาโน่เย็น', 'qty' => 2, 'quantity' => 2, 'price' => 60]], 'buyer_note' => 'หวานน้อย', 'delivery_address' => '99 ถนนพระราม 4 เขตบางรัก', 'delivery_latitude' => 13.7391, 'delivery_longitude' => 100.5310,
    'budget_amount' => 150, 'trip_km' => 2.1, 'trip_fee' => 32, 'delivery_fee' => 32, 'service_fee' => 20, 'paid_amount' => 202, 'payment_status' => 'paid', 'escrow_status' => 'held']);

// 📈 การตลาดและทีม
$mlm = fn (int $user): int => (int) DB::table('mlm_members')->where('user_id', $user)->value('id');
$ids['member_code'] = (string) DB::table('mlm_members')->where('user_id', $partner->id)->value('member_code');
$ids['prospect'] = $put('mlm_prospects', ['referral_token' => 'demo-invite-1'], ['sponsor_mlm_member_id' => $mlm($partner->id), 'sponsor_user_id' => $partner->id, 'line_display_name' => 'คุณนก (ตัวอย่าง)', 'invitation_url' => 'https://main.thaiprompt.online/invite/demo', 'status' => 'in_progress', 'clicked_at' => now()->subHours(6), 'visit_count' => 3, 'last_visited_at' => now()->subHour(), 'locked_until' => now()->addDays(3), 'is_locked' => true, 'conversation_progress_percent' => 40, 'conversation_total_steps' => 5, 'conversation_completed_steps' => 2, 'notes' => 'สนใจเปิดร้านขนม']);
foreach (['เว็บร้านของฉัน' => 'https://main.thaiprompt.online/store/krua-khun-mae-demo', 'เมนูกลางวัน' => 'https://main.thaiprompt.online/shop/demo-kp-pork'] as $title => $url) {
    $q = $put('qr_barcodes', ['user_id' => $partner->id, 'title' => $title], ['type' => 'url', 'format' => 'qr', 'content' => $url, 'settings' => ['size' => 300], 'scan_count' => 12, 'last_scanned_at' => now()->subHours(2), 'is_active' => true]);
    $ids['qr'] ??= $q;
    foreach ([1, 2, 3] as $n) {
        $put('qr_barcode_scans', ['qr_barcode_id' => $q, 'ip_address' => '192.0.2.'.$n], ['device_type' => 'mobile', 'browser' => 'Chrome', 'os' => 'Android', 'country' => 'TH', 'city' => 'Bangkok', 'scanned_at' => now()->subHours($n * 7)]);
    }
}
$put('recruit_customizations', ['user_id' => $partner->id], ['custom_name' => 'ดาว แนะนำดี', 'custom_pitch' => 'ชวนเปิดร้านและใช้บริการในย่านของเรา', 'is_active' => true, 'total_views' => 18, 'total_leads' => 2]);
foreach ([1, 2, 3, 4] as $n) {
    $put('recruit_page_visits', ['team_leader_id' => $partner->id, 'visitor_identifier' => 'demo-visitor-'.$n], ['device_type' => $n % 2 ? 'mobile' : 'desktop', 'browser' => 'Chrome', 'os' => 'Android', 'visited_at' => now()->subDays($n), 'time_spent' => 40 + $n * 10, 'clicked_register_button' => $n === 1, 'is_unique_visit' => true]);
}
$kids = DB::table('mlm_members')->where('unilevel_sponsor_id', $mlm($partner->id))->orderBy('id')->pluck('id');
$ids['transfer'] = $put('mlm_team_transfer_requests', ['user_id' => $partner->id], ['mlm_member_id' => $mlm($partner->id), 'old_unilevel_sponsor_id' => $kids[0], 'new_unilevel_sponsor_id' => $kids[1], 'status' => 'pending', 'reason' => 'ย้ายไปอยู่ทีมในพื้นที่เดียวกัน', 'transfer_fee' => 0]);
foreach (['followed', 'converted'] as $i => $state) {
    $put('fortune_referrals', ['referral_token' => 'demo-fortune-'.$i], ['referrer_user_id' => $partner->id, 'referrer_mlm_member_id' => $mlm($partner->id), 'referred_user_id' => $b[$i + 1]->id, 'status' => $state, 'followed_at' => now()->subDays(4 - $i), 'converted_at' => $state === 'converted' ? now()->subDays(2) : null]);
}

// 🤖 บอทแชท
$aiProvider = $put('ai_providers', ['name' => 'demo'], ['display_name' => 'ผู้ให้บริการ AI (ตัวอย่าง)', 'is_active' => true]);
$aiModel = $put('ai_models', ['provider_id' => $aiProvider, 'model_identifier' => 'demo-model'], ['display_name' => 'รุ่นมาตรฐาน', 'is_active' => true]);
$ids['bot'] = $put('ai_bot_profiles', ['name' => 'demo-shop-bot'], ['display_name' => 'น้องครัว ตอบลูกค้า', 'description' => 'ตอบเวลาเปิดร้าน เมนู และวิธีสั่ง', 'provider_id' => $aiProvider, 'model_id' => $aiModel, 'owner_id' => $seller->id, 'system_prompt' => 'ตอบลูกค้าร้านครัวคุณแม่ด้วยภาษาสุภาพ สั้น ตรงคำถาม', 'is_active' => true, 'is_public' => true, 'is_rentable' => true, 'rental_price_per_month' => 199, 'rental_price_per_message' => 0.5]);
$other = $put('ai_bot_profiles', ['name' => 'demo-booking-bot'], ['display_name' => 'บอทรับจองคิว', 'description' => 'ช่วยรับจองคิวและเตือนลูกค้า', 'provider_id' => $aiProvider, 'model_id' => $aiModel, 'owner_id' => $partner->id, 'system_prompt' => 'รับจองคิว', 'is_active' => true, 'is_public' => true, 'is_rentable' => true, 'rental_price_per_month' => 149]);
$ids['bot_market'] = $other;
$ids['rental'] = $put('ai_bot_rentals', ['bot_profile_id' => $other, 'renter_id' => $seller->id], ['rental_type' => 'monthly', 'price' => 149, 'commission_rate' => 20, 'start_date' => now()->subDays(8), 'end_date' => now()->addDays(22), 'auto_renew' => true, 'total_messages' => 86, 'total_amount' => 149, 'status' => 'active', 'next_billing_date' => now()->addDays(22)]);
$mine = $put('ai_bot_rentals', ['bot_profile_id' => $ids['bot'], 'renter_id' => $partner->id], ['rental_type' => 'monthly', 'price' => 199, 'commission_rate' => 20, 'start_date' => now()->subDays(5), 'end_date' => now()->addDays(25), 'auto_renew' => true, 'total_messages' => 40, 'total_amount' => 199, 'status' => 'active', 'next_billing_date' => now()->addDays(25)]);
foreach ([[$ids['rental'], $seller->id, 149], [$mine, $partner->id, 199]] as [$rent, $uid, $amount]) {
    $put('ai_rental_transactions', ['rental_id' => $rent], ['user_id' => $uid, 'type' => 'subscription', 'amount' => $amount, 'platform_commission' => $amount * 0.2, 'owner_earning' => $amount * 0.8, 'status' => 'completed', 'payment_method' => 'wallet', 'description' => 'ค่าเช่าบอทรายเดือน']);
}
$put('chatbot_keyword_responses', ['bot_profile_id' => $ids['bot'], 'response_text' => 'ร้านเปิดทุกวัน 08:00 ถึง 20:00 น.'], ['keywords' => ['เปิดกี่โมง', 'เวลาเปิด'], 'match_type' => 'partial', 'priority' => 10, 'usage_count' => 23, 'is_active' => true]);
$put('chatbot_keyword_responses', ['bot_profile_id' => $ids['bot'], 'response_text' => 'ส่งฟรีเมื่อสั่งครบ 200 บาท'], ['keywords' => ['ค่าส่ง', 'ส่งฟรี'], 'match_type' => 'partial', 'priority' => 5, 'usage_count' => 11, 'is_active' => true]);
$put('chatbot_platform_integrations', ['bot_profile_id' => $ids['bot'], 'platform_type' => 'line'], ['platform_name' => 'LINE ร้านครัวคุณแม่', 'is_active' => true, 'is_verified' => true, 'total_messages_received' => 34, 'total_messages_sent' => 34, 'last_message_at' => now()->subHour()]);
$put('chatbot_auto_content_posts', ['bot_profile_id' => $ids['bot'], 'topic' => 'เมนูแนะนำวันจันทร์'], ['content_prompt' => 'ชวนลองเมนูใหม่', 'generated_content' => 'วันนี้มีกะเพรากุ้งสด สั่งได้ถึงสองทุ่ม', 'scheduled_at' => now()->addDay(), 'frequency' => 'weekly', 'target_platforms' => ['line'], 'status' => 'scheduled']);

// 🎓 ห้องเรียน: กำลังเรียน เรียนจบ สอบผ่าน
$course = DB::table('classroom_courses')->where('is_active', 1)->whereExists(fn ($q) => $q->from('classroom_questions')->whereColumn('course_id', 'classroom_courses.id'))->orderBy('id')->get();
$ids['course'] = $course[0]->id;
$ids['lesson'] = (int) DB::table('classroom_lessons')->where('course_id', $course[0]->id)->orderBy('id')->value('id');
$put('classroom_enrollments', ['user_id' => $b[0]->id, 'course_id' => $course[0]->id], ['enrolled_at' => now()->subDays(3), 'completed_at' => now()->subDay(), 'last_activity_at' => now()->subDay()]);
$put('classroom_enrollments', ['user_id' => $b[0]->id, 'course_id' => $course[1]->id], ['enrolled_at' => now()->subDay(), 'last_activity_at' => now()]);
foreach (DB::table('classroom_lessons')->where('course_id', $course[0]->id)->pluck('id') as $lid) {
    $put('classroom_lesson_progress', ['user_id' => $b[0]->id, 'lesson_id' => $lid], ['course_id' => $course[0]->id, 'completed_at' => now()->subDay()]);
}
$q = DB::table('classroom_questions')->where('course_id', $course[0]->id)->limit(5)->pluck('id')->all();
$attempt = $put('classroom_attempts', ['user_id' => $b[0]->id, 'course_id' => $course[0]->id, 'passed' => 1], ['question_ids' => $q, 'answers' => [], 'score' => 5, 'total' => 5, 'pass_score' => 4, 'started_at' => now()->subDay()->subMinutes(9), 'submitted_at' => now()->subDay(), 'expires_at' => now()->subDay()->addMinutes(20)]);
$ids['attempt_done'] = $attempt;
$put('classroom_certificates', ['user_id' => $b[0]->id, 'course_id' => $course[0]->id], ['code' => 'TPDEMO0001', 'recipient_name' => $b[0]->name, 'course_title' => $course[0]->title, 'attempt_id' => $attempt, 'score' => 5, 'total' => 5, 'issued_at' => now()->subDay()]);
foreach (DB::table('classroom_badges')->orderBy('id')->limit(3)->pluck('id') as $bid) {
    $put('classroom_user_badges', ['user_id' => $b[0]->id, 'badge_id' => $bid], ['awarded_at' => now()->subDay()]);
}

// เติมเงินที่รอจ่าย · รีวิวบริการแก้ได้ · กะของ POS บนเว็บ · ร้านแพ็กเกจองค์กร (รับชำระเงินตรง)
// มือถือ SMS Checker ของแพลตฟอร์มฟังธนาคารของบัญชีบริษัทอยู่ → หน้าบิลบอกว่าเงินเข้าเอง ไม่ต้องแนบสลิป
$put('sms_checker_devices', ['device_id' => 'DEMO-PHONE-1'], ['device_name' => 'มือถือรับเงินแพลตฟอร์ม', 'status' => 'active', 'platform' => 'android', 'app_version' => '2.1', 'store_id' => null, 'user_id' => null, 'last_active_at' => now()]);
$put('sms_payment_notifications', ['nonce' => 'demo-platform-phone'], ['bank' => (string) DB::table('payment_bank_accounts')->where('account_number', '000-0-00000-0')->value('bank_code'), 'type' => 'credit', 'amount' => 7.77, 'sms_timestamp' => now()->subHour(), 'device_id' => 'DEMO-PHONE-1', 'status' => 'pending']);
$put('payment_transactions', ['transaction_id' => 'TOPUP-DEMO-1'], ['user_id' => $b[0]->id, 'type' => 'wallet_topup', 'amount' => 300.37, 'net_amount' => 300.37, 'currency' => 'THB', 'payment_method' => 'bank_transfer', 'status' => 'pending', 'expires_at' => now()->addDays(2), 'metadata' => ['original_amount' => 300], 'description' => 'เติมเงินเข้ากระเป๋า']);
DB::table('service_bookings')->where('id', $ids['booking_done'])->update(['rating' => 5, 'review' => 'มาตรงเวลา อธิบายอาการเครื่องเข้าใจง่าย', 'rated_at' => now()->subHours(3)]);
$web = App\Models\PosDevice::query()->firstOrCreate(['store_id' => $store->id, 'device_type' => 'web', 'device_name' => 'Web POS - '.$seller->name], ['is_active' => true, 'is_online' => true, 'subscription_status' => 'active']);
app(App\Services\Pos\PosShiftService::class)->open($web, $seller, 500);
$put('pos_devices', ['device_code' => 'POS-DEMO-2'], ['store_id' => $store->id, 'device_name' => 'เครื่องสำรอง', 'device_type' => 'tablet', 'license_key' => 'DEMO-0000-0000-0002', 'subscription_status' => 'active', 'is_active' => true]);
// ร้านนี้ใช้ถ่ายบทรับชำระเงินตรง ถ่ายได้เฉพาะตอนที่แพ็กเกจองค์กรเปิดสิทธิ์ allow_direct_payment (ปิดอยู่ = ถูกพากลับแดชบอร์ดร้าน และบทนั้นซ่อนอยู่)
$big = User::query()->where('email', 'bigshop-demo@example.test')->first() ?? new User;
$big->forceFill(['name' => 'ร้านใหญ่ ตัวอย่าง', 'email' => 'bigshop-demo@example.test', 'password' => Hash::make('demo-pass-1234'), 'email_verified_at' => now(), 'role' => 'seller', 'phone' => '0800000000', 'kyc_status' => 'approved', 'kyc_verified_at' => now()->subDays(9)])->save();
$bigStore = VendorStore::query()->where('user_id', $big->id)->first() ?? $store->replicate();
$bigStore->forceFill(['user_id' => $big->id, 'store_name' => 'ร้านใหญ่ใจดี (ร้านตัวอย่าง)', 'store_slug' => 'big-shop-demo', 'package_id' => (int) DB::table('vendor_packages')->where('package_slug', 'enterprise')->value('id')])->save();
$put('sms_checker_devices', ['device_id' => 'DEMO-PHONE-2'], ['device_name' => 'มือถือรับเงินร้าน', 'status' => 'active', 'platform' => 'android', 'app_version' => '2.1', 'store_id' => $bigStore->id, 'user_id' => $big->id, 'last_active_at' => now()]);
$put('sms_gateway_bank_accounts', ['store_id' => $bigStore->id, 'account_number' => '000-0-00000-1'], ['bank_code' => 'KBANK', 'bank_name' => 'ธนาคารตัวอย่าง', 'account_name' => 'ร้านใหญ่ใจดี', 'is_active' => true, 'is_primary' => true]);

// ลิงก์ติดตามไรเดอร์ และกระดานทำเนียบ
$job = App\Models\RiderJob::query()->find($ids['job'] ?? 0) ?? App\Models\RiderJob::query()->where('status', 'delivering')->first();
$job?->forceFill(['tracking_token' => $job->tracking_token ?: Str::random(40)])->save();
$ids['track'] = $job?->tracking_token;
$ids['board'] = array_key_first(App\Services\HallOfFame\HallOfFameService::boards());

// 📊 หน้าที่ต้องมีข้อมูลย้อนหลังหรือค่าตั้งของระบบ (ค่าตั้งชุดเดียวกับที่ใช้จริงบนเว็บ ณ 2026-12-28)
foreach (['mlm_enabled' => ['1', 'boolean'], 'unilevel_enabled' => ['1', 'boolean'], 'commission_per_pv' => ['1', 'decimal'], 'max_commission_percentage' => ['50.00', 'decimal'],
    'volume_retention_enabled' => ['1', 'boolean'], 'volume_retention_monthly_pv' => ['100', 'decimal'], 'volume_retention_grace_days' => ['7', 'integer'],
    'unilevel_levels' => [json_encode(array_map(fn ($l, $p) => ['level' => $l, 'percentage' => $p], [1, 2, 3, 4, 5], [5, 3, 2, 1, 1])), 'json']] as $name => [$value, $type]) {
    $put('mlm_global_settings', ['key' => $name], ['value' => $value, 'type' => $type, 'input_type' => 'text', 'group' => 'general', 'description' => $name]);
}
App\Models\FortuneTellingSetting::getSettings()->forceFill(['fortune_flat_plan_enabled' => true, 'fortune_flat_min_bill' => 99])->save();
DB::table('coin_exchange_rates')->delete();
foreach ([[100, 10, 0.10, 1], [500, 55, 0.11, 3], [1000, 120, 0.12, 5]] as [$coins, $money, $rate, $level]) {
    $put('coin_exchange_rates', ['coins_amount' => $coins], ['money_amount' => $money, 'rate' => $rate, 'min_level' => $level, 'min_coins' => $coins, 'is_active' => true]);
}
DB::table('products')->where('seller_id', $seller->id)->update(['is_public_approved' => true, 'public_approved_at' => now(), 'pv_value' => 4]);
(new Database\Seeders\StoreTrophySeeder)->setContainer(app())->setCommand(new class extends Illuminate\Console\Command
{
    public function info($string, $verbosity = null) {}
})->run();

$put('mlm_team_transfer_requests', ['user_id' => $b[0]->id, 'reason' => 'ย้ายไปอยู่กับเพื่อนในพื้นที่เดียวกัน'], ['mlm_member_id' => $kids[0], 'old_unilevel_sponsor_id' => $mlm($partner->id), 'new_unilevel_sponsor_id' => $kids[1], 'status' => 'pending', 'transfer_fee' => 0]);
foreach ([['demo-visitor-1', 'locked', 2], ['demo-visitor-2', 'converted', 9], ['demo-visitor-3', 'expired', 40]] as [$who, $state, $days]) {
    $put('lead_locks', ['visitor_identifier' => $who, 'team_leader_id' => $partner->id], ['ip_address' => '192.0.2.10', 'locked_at' => now()->subDays($days), 'expires_at' => now()->subDays($days)->addDays(30),
        'status' => $state, 'converted_at' => $state === 'converted' ? now()->subDays($days - 1) : null, 'mlm_member_id' => $state === 'converted' ? $kids[0] : null, 'source_url' => 'https://main.thaiprompt.online/join/demo']);
}
foreach ([[$partner, 3, 860], [$b[0], 1, 240], [$b[1], 2, 410], [$b[2], 1, 180], [$b[3], 1, 95]] as [$u, $rank, $points]) {
    $u->forceFill(['current_rank_id' => $rank, 'rank_points' => $points, 'rank_updated_at' => now()->subDays(6)])->save();
}
foreach ([[1, 1, 20, 99, 'paid'], [2, 2, 2, 99, 'paid'], [1, 1, 20, 99, 'pending']] as $i => [$from, $level, $amount, $price, $state]) {
    $put('fortune_commissions', ['user_id' => $partner->id, 'notes' => 'demo-fc-'.$i], ['from_user_id' => $b[$from]->id, 'fortune_reading_id' => 900 + $i, 'level' => $level, 'commission_type' => 'fixed', 'commission_rate' => $amount, 'amount' => $amount, 'reading_price' => $price,
        'status' => $state, 'paid_at' => $state === 'paid' ? now()->subDays($i + 1) : null, 'created_at' => now()->subHours(5 + $i * 9)]);
}

// กระเป๋าร้านค้า บัญชีรับเงิน และประวัติถอน
$shopWallet = $wallets->getOrCreateShopWallet($seller);
$shopWallet->forceFill(['balance' => 2480])->save();
foreach ([['SHOPW-DEMO-1', 'commission', 640, 1840, 2480, 'รายได้จากออเดอร์ที่ส่งสำเร็จ', 1], ['SHOPW-DEMO-2', 'withdrawal', 500, 2340, 1840, 'ถอนเข้าบัญชีธนาคาร', 6], ['SHOPW-DEMO-3', 'commission', 920, 1420, 2340, 'รายได้จากออเดอร์ที่ส่งสำเร็จ', 9]] as [$no, $type, $amount, $before, $after, $text, $days]) {
    $put('wallet_transactions', ['transaction_id' => $no], ['wallet_id' => $shopWallet->id, 'user_id' => $seller->id, 'type' => $type, 'amount' => $amount, 'balance_before' => $before, 'balance_after' => $after, 'currency' => 'THB', 'description' => $text, 'status' => 'completed', 'completed_at' => now()->subDays($days), 'created_at' => now()->subDays($days)]);
}
$bank = $put('payment_methods', ['user_id' => $seller->id, 'account_number' => '0000000000'], ['type' => 'bank_transfer', 'name' => 'บัญชีร้าน', 'is_default' => true, 'is_active' => true, 'account_name' => 'แม่ครัว ตัวอย่าง', 'bank_name' => 'ธนาคารกสิกรไทย', 'bank_code' => 'KBANK', 'is_verified' => true, 'verified_at' => now()->subDays(20), 'verification_status' => 'approved']);
foreach ([['WD-DEMO-1', 500, 'completed', 6], ['WD-DEMO-2', 800, 'pending', 0]] as [$no, $amount, $state, $days]) {
    $put('withdrawal_requests', ['request_id' => $no], ['user_id' => $seller->id, 'wallet_id' => $shopWallet->id, 'amount' => $amount, 'fee' => 0, 'tax' => 0, 'net_amount' => $amount, 'currency' => 'THB', 'status' => $state, 'payment_method_id' => $bank, 'payment_type' => 'bank_transfer',
        'payment_details' => ['bank_name' => 'ธนาคารกสิกรไทย', 'account_name' => 'แม่ครัว ตัวอย่าง', 'account_number' => '0000000000'], 'payout_date' => now()->subDays($days)->addDays(3)->toDateString(), 'transfer_completed_at' => $state === 'completed' ? now()->subDays($days - 2) : null, 'created_at' => now()->subDays($days)]);
}
// ยอดรายได้ใช้สูตรจริงของระบบ ตัวเลขในภาพสอนจะตรงกับยอดออเดอร์
foreach ([['paid', 'DEMO-OLD-2', -9], ['available', 'DEMO-OLD-1', -1], ['pending', 'DEMO-1001', null]] as $i => [$state, $no, $days]) {
    $pay = app(App\Services\OrderDistributionService::class)->sellerPayoutFor(App\Models\Order::findOrFail($orders[$no]), $seller->id);
    $put('earnings_ledger', ['user_id' => $seller->id, 'source_type' => 'Order', 'source_id' => $orders[$no]], ['earning_type' => 'seller_sale', 'gross_amount' => $pay['items_gross'], 'platform_fee' => $pay['platform_fee'], 'vat_amount' => $pay['vat_amount'], 'mlm_commission' => $pay['referral_amount'], 'net_amount' => $pay['net_payout'],
        'status' => $state, 'available_at' => $days === null ? null : now()->addDays($days + 2), 'paid_at' => $state === 'paid' ? now()->subDays(7) : null, 'description' => 'ขายสินค้า ออเดอร์ '.$no, 'created_at' => now()->subDays(3 + $i)]);
}
foreach ([[0, 'active', 4, 10, 64, 9], [1, 'expired', 30, -16, 120, 14]] as [$i, $state, $from, $to, $views, $sales]) {
    $put('new_product_promotions', ['product_id' => $products[$i]->id, 'store_id' => $store->id], ['requested_by' => $seller->id, 'status' => $state, 'starts_at' => now()->subDays($from), 'ends_at' => now()->addDays($to), 'views_during_promo' => $views, 'sales_during_promo' => $sales]);
}

// สถิติร้าน 60 วัน และลูกค้าเก่าย้อนหลัง 4 เดือน (หน้าวิเคราะห์ คาดการณ์ และกลุ่มลูกค้าตามเดือน)
for ($d = 1; $d <= 60; $d++) {
    $n = 3 + ($d * 7 % 5);
    $sale = $n * 88;
    $visit = 40 + ($d * 13 % 31);
    $put('vendor_analytics', ['store_id' => $store->id, 'date' => now()->subDays($d)->toDateString()], ['page_views' => $visit * 3, 'unique_visitors' => $visit, 'bounce_rate' => 34 + $d % 9, 'avg_session_duration' => 95 + $d % 40, 'orders_count' => $n, 'total_sales' => $sale, 'avg_order_value' => 88,
        'products_viewed' => $visit * 2, 'products_added_to_cart' => $n + 4, 'conversion_rate' => round($n / $visit * 100, 2), 'cart_abandonment_rate' => round(4 / ($n + 4) * 100, 2), 'gross_revenue' => $sale, 'net_revenue' => $sale]);
}
$done = App\Models\Order::query()->where('order_number', 'DEMO-0999')->with('items')->first();
$copy = function (App\Models\Order $src, string $no, array $attrs, array $itemAttrs = []) {
    if (App\Models\Order::query()->where('order_number', $no)->exists()) {
        return;
    }
    $o = $src->replicate();
    $o->forceFill(['order_number' => $no] + $attrs)->save();
    foreach ($src->items as $item) {
        $item->replicate()->forceFill(['order_id' => $o->id, 'created_at' => $attrs['created_at'] ?? now()] + $itemAttrs)->save();
    }
};
foreach ([[0, 4], [1, 4], [2, 4], [0, 3], [1, 3], [3, 3], [0, 2], [2, 2], [3, 2], [1, 1], [3, 1], [0, 1]] as $i => [$who, $months]) {
    $at = now()->subMonthsNoOverflow($months)->startOfMonth()->addDays(3 + $i);
    $copy($done, 'DEMO-OLD-'.($i + 1), ['user_id' => $b[$who]->id, 'created_at' => $at, 'updated_at' => $at, 'paid_at' => $at, 'delivered_at' => $at]);
}
$parcel = App\Models\Order::query()->where('order_number', 'DEMO-1005')->with('items')->first();
if ($parcel) {
    $copy($parcel, 'DEMO-1007', ['status' => 'shipped', 'shipped_at' => now()->subHours(20), 'tracking_number' => 'TH0000000000X', 'created_at' => now()->subDays(2)], ['status' => 'shipped']);
}

// 📞 ลูกค้าโทรสอบถามร้าน: ไม่ได้รับ 1 สาย คุยแล้ว 2 สาย ต่อร้าน
$callShops = [[App\Models\ShopInquiry::SHOP_STORE, $store->id, $seller->id], [App\Models\ShopInquiry::SHOP_FRESH_MARKET, $ids['fresh_shop'], App\Models\FreshMarketSeller::query()->whereKey($ids['fresh_shop'])->value('user_id')]];
foreach ($callShops as [$shopType, $shopId, $ownerId]) {
    foreach ([[2, 'ended', 41, 1500], [1, 'ended', 96, 95], [0, 'missed', 0, 12]] as [$who, $state, $seconds, $minutes]) {
        $inquiry = App\Models\ShopInquiry::query()->firstOrCreate(['shop_type' => $shopType, 'shop_id' => $shopId, 'buyer_user_id' => $b[$who]->id], ['last_called_at' => now()->subMinutes($minutes)]);
        $room = App\Models\OrderConversation::query()->firstOrCreate(['order_type' => App\Models\OrderConversation::TYPE_INQUIRY, 'order_id' => $inquiry->id]);
        if (App\Models\OrderCall::query()->where('conversation_id', $room->id)->doesntExist()) {
            $at = now()->subMinutes($minutes);
            App\Models\OrderCall::query()->forceCreate(['conversation_id' => $room->id, 'caller_user_id' => $b[$who]->id, 'caller_role' => 'buyer', 'callee_user_id' => $ownerId, 'callee_role' => 'store', 'status' => $state,
                'ring_expires_at' => $at->copy()->addSeconds(45), 'accepted_at' => $seconds ? $at : null, 'ended_at' => $at->copy()->addSeconds($seconds ?: 45), 'duration_seconds' => $seconds, 'created_at' => $at]);
        }
    }
}

Cache::flush();
// หน้าเว็บร้านเปิดอยู่ = ปุ่ม "โทรหาร้าน" ในภาพกดได้ (ของจริงหน้าเว็บร้านต่ออายุเองทุก 8 วินาที)
config(['order_chat.shop_calls.web_seconds' => 6 * 3600]);
foreach ($callShops as [, , $ownerId]) {
    app(App\Services\OrderChat\ShopCallReach::class)->markWebOpen((int) $ownerId);
}
file_put_contents($idsPath, json_encode($ids, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "เติมข้อมูลตัวอย่างสำหรับคู่มือเสร็จ\n";
