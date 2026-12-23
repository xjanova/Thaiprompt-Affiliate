<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\EarningsLedger;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Slogan;
use App\Models\VendorStore;
use App\Models\WalletSetting;
use App\Models\WithdrawalRequest;
use App\Services\AccountEmailChangeService;
use App\Services\ImageUploadService;
use App\Services\SellerPayoutService;
use App\Services\Shop\SellerOrderService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class DashboardController extends Controller
{
    /**
     * แสดง Dashboard หลักของ Seller
     *
     * หมายเหตุ: Route นี้ถูกป้องกันด้วย middleware kyc.verified และ has.vendor.store
     * ดังนั้น user จะมี store ที่ active แน่นอนเมื่อเข้ามาถึงตรงนี้
     */
    public function index()
    {
        $user = Auth::user();
        $sellerId = $user->id;

        // ดึง vendor store ที่มีอยู่ (middleware รับประกันว่าจะมี) — ร้านปัจจุบันตัวเดียวกับ EnsureHasVendorStore
        $store = VendorStore::currentFor($sellerId);

        // ถ้าไม่มี store (ไม่ควรเกิดขึ้นเพราะมี middleware) ให้ redirect ไป onboarding
        if (! $store) {
            return redirect()->route('seller.onboarding.index')
                ->with('info', 'กรุณาตั้งค่าร้านค้าของคุณก่อน');
        }

        // Get package information
        $package = $store->package;

        // จำนวนออเดอร์ (นับออเดอร์ไม่ซ้ำ — เดิมนับจำนวนบรรทัดสินค้า ออเดอร์ 3 สินค้าจึงขึ้นเป็น 3 ออเดอร์)
        $orderCount = fn (?array $statuses = null): int => (int) OrderItem::where('seller_id', $sellerId)
            ->when($statuses !== null, fn ($q) => $q->whereIn('status', $statuses))
            ->distinct()
            ->count('order_id');
        $totalSales = $orderCount();
        $pendingSales = $orderCount(['pending', 'processing']);
        $completedSales = $orderCount(['completed']);

        // Revenue statistics
        $totalRevenue = OrderItem::where('seller_id', $sellerId)
            ->whereHas('order', function ($q) {
                $q->where('payment_status', 'paid');
            })
            ->sum('seller_earning');

        // Today's revenue
        $todayRevenue = OrderItem::where('seller_id', $sellerId)
            ->whereHas('order', function ($q) {
                $q->where('payment_status', 'paid')
                    ->whereDate('created_at', today());
            })
            ->sum('seller_earning');

        // Previous month revenue for growth calculation
        $currentMonthRevenue = OrderItem::where('seller_id', $sellerId)
            ->whereHas('order', function ($q) {
                $q->where('payment_status', 'paid')
                    ->whereMonth('created_at', now()->month)
                    ->whereYear('created_at', now()->year);
            })
            ->sum('seller_earning');

        $previousMonthRevenue = OrderItem::where('seller_id', $sellerId)
            ->whereHas('order', function ($q) {
                $q->where('payment_status', 'paid')
                    // subMonthNoOverflow: วันที่ 29-31 ใช้ subMonth() แล้วล้นกลับมาเดือนเดิม (31 ธ.ค. → 1 ธ.ค.)
                    //    ทำให้ "เดือนก่อน" = เดือนนี้ และ % การเติบโตเป็น 0 เสมอ
                    ->whereMonth('created_at', now()->subMonthNoOverflow()->month)
                    ->whereYear('created_at', now()->subMonthNoOverflow()->year);
            })
            ->sum('seller_earning');

        $salesGrowth = 0;
        if ($previousMonthRevenue > 0) {
            $salesGrowth = (($currentMonthRevenue - $previousMonthRevenue) / $previousMonthRevenue) * 100;
        }

        // Monthly revenue for the last 12 months
        $monthlyRevenue = collect();
        for ($i = 11; $i >= 0; $i--) {
            // เริ่มจากวันที่ 1 ก่อนถอยเดือน — วันที่ 29-31 ถอยตรงๆ แล้วเดือนซ้ำ/ข้าม (เช่น ก.พ. หายจากกราฟ)
            $date = now()->startOfMonth()->subMonths($i);
            $revenue = OrderItem::where('seller_id', $sellerId)
                ->whereHas('order', function ($q) use ($date) {
                    $q->where('payment_status', 'paid')
                        ->whereMonth('created_at', $date->month)
                        ->whereYear('created_at', $date->year);
                })
                ->sum('seller_earning');

            $monthlyRevenue->push([
                'month' => $date->format('M Y'),
                'total' => $revenue,
            ]);
        }

        // Product stats
        $totalProducts = Product::where('seller_id', $sellerId)->whereNull('parent_product_id')->count();
        $activeProducts = Product::where('seller_id', $sellerId)->whereNull('parent_product_id')->where('is_active', true)->count();
        $outOfStockProducts = Product::where('seller_id', $sellerId)->whereNull('parent_product_id')->outOfStock()->count();
        $lowStockProducts = Product::where('seller_id', $sellerId)->whereNull('parent_product_id')->lowStock()->count();

        // 📈 (2026-12-20 · ดีไซน์ v5) รายได้รายวัน 30 วันล่าสุด — ให้ปุ่ม 7 วัน / 30 วัน บนกราฟ
        //    คิวรีเดียว group ตามวันที่ของออเดอร์ (เงื่อนไขเดียวกับกราฟรายเดือน: ออเดอร์ชำระแล้ว + seller_earning)
        $dailyRevenue = $this->dailyRevenue($sellerId, 30);

        // ✅ (2026-12-20 · ดีไซน์ v5) "สิ่งที่ต้องทำวันนี้" — นับของที่ร้านต้องลงมือ แต่ละตัวพังเองได้ไม่ล้มทั้งหน้า
        $todo = $this->todoCounts($sellerId, $store, (int) $lowStockProducts + (int) $outOfStockProducts);

        // Recent orders
        $recentOrders = Order::with(['items' => function ($q) use ($sellerId) {
            $q->where('seller_id', $sellerId);
        }, 'user'])
            ->whereHas('items', function ($q) use ($sellerId) {
                $q->where('seller_id', $sellerId);
            })
            ->latest()
            ->take(6)
            ->get();

        // Top selling products (โหลดรูปมาด้วย — เดิมหน้าเรียก images ทีละสินค้า = N+1)
        $topProducts = Product::with('images')
            ->where('seller_id', $sellerId)
            ->orderBy('sales_count', 'desc')
            ->take(5)
            ->get();

        // 🎁 ยอดทิป/ของขวัญที่ร้านได้รับ (ทุกประเภท เหมือนการ์ดเดิม) — แสดงยอดรวมย่อในคอลัมน์ขวา
        $giftTotals = ['count' => 0, 'amount' => 0.0];
        try {
            $giftTotals = app(\App\Services\Gifts\GiftService::class)->receivedTotals((int) $sellerId);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Seller dashboard: gift totals failed', ['user_id' => $sellerId, 'error' => $e->getMessage()]);
        }

        // ผู้เยี่ยมชมร้าน 30 วันล่าสุด (นับผู้เยี่ยมชมไม่ซ้ำจาก vendor_store_visits — เดิมเป็นเลขสุ่ม audit SELLER-23)
        $totalVisitors = 0;
        if ($store) {
            try {
                $totalVisitors = (int) \App\Models\VendorStoreVisit::where('store_id', $store->id)
                    ->where('visited_at', '>=', now()->subDays(30))
                    ->distinct()
                    ->count('visitor_id');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Seller dashboard: visitor count failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);
            }
        }
        $conversionRate = $totalSales > 0 ? ($completedSales / $totalSales) * 100 : 0;

        // ดึงคำขวัญสำหรับ Seller Dashboard (สุ่ม 5 คำ)
        $slogans = Slogan::getForSellerDashboard(5);

        return view('seller.dashboard', compact(
            'user',
            'store',
            'package',
            'totalSales',
            'pendingSales',
            'completedSales',
            'totalRevenue',
            'todayRevenue',
            'monthlyRevenue',
            'salesGrowth',
            'totalProducts',
            'activeProducts',
            'outOfStockProducts',
            'lowStockProducts',
            'recentOrders',
            'topProducts',
            'totalVisitors',
            'conversionRate',
            'slogans',
            'dailyRevenue',
            'todo',
            'giftTotals'
        ));
    }

    /**
     * รายได้รายวันย้อนหลัง N วัน (รวมวันนี้) — วันที่ไม่มียอดเติม 0 ให้ครบทุกวัน
     *
     * @param  int  $sellerId  ผู้ขาย
     * @param  int  $days  จำนวนวันย้อนหลัง
     * @return array<int, array{date: string, total: float}> เรียงจากเก่าไปใหม่ date = Y-m-d
     */
    private function dailyRevenue(int $sellerId, int $days): array
    {
        $from = today()->subDays($days - 1);

        $rows = [];
        try {
            $rows = OrderItem::query()
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('order_items.seller_id', $sellerId)
                ->where('orders.payment_status', 'paid')
                ->where('orders.created_at', '>=', $from)
                ->selectRaw('DATE(orders.created_at) as d, SUM(order_items.seller_earning) as total')
                ->groupBy('d')
                ->pluck('total', 'd')
                ->all();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Seller dashboard: daily revenue failed', ['seller_id' => $sellerId, 'error' => $e->getMessage()]);
        }

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->copy()->addDays($i)->toDateString();
            $out[] = ['date' => $d, 'total' => round((float) ($rows[$d] ?? 0), 2)];
        }

        return $out;
    }

    /**
     * ตัวเลข "สิ่งที่ต้องทำวันนี้" ของร้าน
     *
     * - ship: ออเดอร์ที่ต้องส่งแต่ยังไม่มีเลขพัสดุ (เงื่อนไขเดียวกับหน้า "รอจัดส่ง" รวมเก็บเงินปลายทาง)
     * - stock: สินค้าใกล้หมด + หมดสต็อก
     * - reviews: รีวิวร้านที่มีข้อความแต่ร้านยังไม่ตอบ
     * - chats: บทสนทนาในออเดอร์ที่มีข้อความลูกค้ายังไม่อ่าน
     *
     * @return array{ship: int, stock: int, reviews: int, chats: int}
     */
    private function todoCounts(int $sellerId, VendorStore $store, int $stockAlerts): array
    {
        $count = function (string $key, callable $fn): int {
            try {
                return (int) $fn();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Seller dashboard: todo {$key} failed", ['error' => $e->getMessage()]);

                return 0;
            }
        };

        $sellerOrders = fn () => Order::whereHas('items', fn ($q) => $q->where('seller_id', $sellerId));

        return [
            'ship' => $count('ship', fn () => $sellerOrders()
                ->where(fn ($q) => $q->where('payment_status', 'paid')
                    ->orWhere(fn ($cod) => $cod->where('payment_method', \App\Support\Shop\PaymentMethod::COD)->where('payment_status', 'pending')))
                ->whereIn('status', ['pending', 'paid', 'processing'])
                ->whereNull('tracking_number')
                ->count()),
            'stock' => $stockAlerts,
            'reviews' => $count('reviews', fn () => \App\Models\StoreRating::where('store_id', $store->id)
                ->approved()
                ->whereNull('seller_response')
                ->withComment()
                ->count()),
            // นับเฉพาะข้อความ "จากลูกค้า" ที่ร้านยังไม่อ่าน — ธง has_unread_messages รวมข้อความของร้านที่ลูกค้ายังไม่อ่านด้วย
            'chats' => $count('chats', fn () => SellerOrderService::whereCustomerUnread($sellerOrders())->count()),
        ];
    }

    /**
     * Display seller analytics
     * Note: This method is deprecated. Use AnalyticsController::index instead.
     * Redirects to the proper analytics route.
     */
    public function analytics(Request $request)
    {
        // Redirect to the proper analytics controller
        return redirect()->route('seller.analytics.index', $request->all());
    }

    /**
     * Display seller marketing
     */
    public function marketing()
    {
        $user = Auth::user();

        return view('seller.marketing', compact('user'));
    }

    /**
     * Display seller profile
     */
    public function profile()
    {
        $user = Auth::user();

        return view('seller.profile', compact('user'));
    }

    /**
     * อัพเดทโปรไฟล์ผู้ขาย
     *
     * รองรับการอัพโหลด avatar และข้อมูลส่วนตัว
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateProfile(Request $request, ImageUploadService $imageUploadService)
    {
        $user = Auth::user();

        // 🔒 (2026-10-29) เดิมหน้านี้เปลี่ยนอีเมลได้ทันทีโดยไม่ยืนยันตัวตน = อีกทางยึดบัญชีด้วย session ที่ขโมยมา
        //    การเปลี่ยนอีเมลทำได้ที่หน้าโปรไฟล์สมาชิกที่เดียว (AccountEmailChangeService)
        if (app(AccountEmailChangeService::class)->isChange($user, $request->input('email'))) {
            return back()->withInput($request->except(['current_password', 'new_password', 'new_password_confirmation']))
                ->withErrors(['email' => 'เปลี่ยนอีเมลได้ที่หน้าโปรไฟล์สมาชิก (ต้องยืนยันตัวตนก่อน) ข้อมูลยังไม่ถูกบันทึก']);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // อีเมลเปลี่ยนที่นี่ไม่ได้แล้ว (ด้านบน) — ไม่ต้องตรวจโดเมนสงวนกับอีเมลเดิมที่ระบบตั้งให้
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'phone' => ['nullable', 'string', 'max:20'],
            'profile_picture' => ['nullable', 'image', 'mimes:jpeg,png,gif,webp', 'max:5120'], // 5MB max
            'current_password' => ['nullable', 'string'],
            'new_password' => ['nullable', 'string', Password::min(8)->mixedCase()->numbers(), 'confirmed'],
        ]);

        // Handle profile picture upload
        if ($request->hasFile('profile_picture')) {
            // ลบรูปเดิมถ้ามี
            // 🔒 แก้ 2026-12-18: ลบเฉพาะไฟล์ในโฟลเดอร์ avatars/ — ค่าเก่าที่ชี้ไปไฟล์อื่นต้องไม่ถูกลบ
            if ($user->profile_picture) {
                $imageUploadService->deleteAvatar($user->profile_picture);
            }

            // อัพโหลดรูปใหม่ (แปลงเป็น WebP อัตโนมัติ)
            $validated['profile_picture'] = $imageUploadService->uploadImage(
                $request->file('profile_picture'),
                'avatars',
                800,
                800,
                90
            );
        }

        // Handle password change
        if ($request->filled('current_password') && $request->filled('new_password')) {
            if (! Hash::check($request->current_password, $user->password)) {
                return back()->with('error', 'รหัสผ่านปัจจุบันไม่ถูกต้อง');
            }

            if (Hash::check($request->new_password, $user->password)) {
                return back()->with('error', 'รหัสผ่านใหม่ต้องไม่เหมือนกับรหัสผ่านเดิม');
            }

            $validated['password'] = Hash::make($request->new_password);
        }

        // Remove password fields from validated array (อีเมลคงค่าเดิมตรงตัว)
        unset($validated['current_password'], $validated['new_password'], $validated['email']);

        $user->update($validated);

        return redirect()->route('seller.profile')->with('success', 'อัพเดทโปรไฟล์สำเร็จ');
    }

    /**
     * รายได้จากการขาย / ค่าแนะนำ (เดิมหน้า "คอมมิชชั่น" เป็น placeholder ว่าง — audit SELLER-23)
     *
     * อ่านจาก EarningsLedger จริง: รายได้จากการขายของร้าน (seller_sale) และค่าแนะนำที่ผู้ขายได้รับ
     * (mlm_commission / affiliate_commission / referral_bonus) พร้อมยอดรอโอน/โอนแล้ว
     * ?type=sale|referral|all (ค่าเริ่มต้น sale)
     */
    public function commissions(Request $request)
    {
        $user = Auth::user();
        $sellerId = (int) $user->id;

        $referralTypes = [
            EarningsLedger::TYPE_MLM_COMMISSION,
            EarningsLedger::TYPE_AFFILIATE_COMMISSION,
            EarningsLedger::TYPE_REFERRAL_BONUS,
        ];
        $type = in_array($request->query('type'), ['sale', 'referral', 'all'], true) ? $request->query('type') : 'sale';

        $query = EarningsLedger::where('user_id', $sellerId)->latest('id');
        if ($type === 'sale') {
            $query->where('earning_type', EarningsLedger::TYPE_SELLER_SALE);
        } elseif ($type === 'referral') {
            $query->whereIn('earning_type', $referralTypes);
        } else {
            $query->whereIn('earning_type', array_merge([EarningsLedger::TYPE_SELLER_SALE], $referralTypes));
        }
        $earnings = $query->paginate(20)->withQueryString();

        // สรุปรายได้จากการขาย (รอโอน/โอนแล้ว + ระยะพักเงิน) — ตัวเดียวกับหน้ากระเป๋าเงิน
        $earningsSummary = app(SellerPayoutService::class)->summaryForSeller($sellerId);

        // สรุปค่าแนะนำ
        $referralBase = EarningsLedger::where('user_id', $sellerId)->whereIn('earning_type', $referralTypes);
        $referralSummary = [
            'pending_amount' => round((float) (clone $referralBase)
                ->whereIn('status', [EarningsLedger::STATUS_PENDING, EarningsLedger::STATUS_AVAILABLE, EarningsLedger::STATUS_PROCESSING])
                ->sum('net_amount'), 2),
            'paid_amount' => round((float) (clone $referralBase)->where('status', EarningsLedger::STATUS_PAID)->sum('net_amount'), 2),
            'count' => (int) (clone $referralBase)->count(),
        ];

        // ตัวแปรเดิม (คงไว้ให้ view/โค้ดเก่าที่อาจอ้างถึง)
        $commissions = $earnings->items();
        $pendingCommissions = round($earningsSummary['pending_amount'] + $referralSummary['pending_amount'], 2);
        $paidCommissions = round($earningsSummary['paid_amount'] + $referralSummary['paid_amount'], 2);
        $totalCommissions = round($pendingCommissions + $paidCommissions, 2);

        return view('seller.commissions', compact(
            'user',
            'type',
            'earnings',
            'earningsSummary',
            'referralSummary',
            'commissions',
            'totalCommissions',
            'pendingCommissions',
            'paidCommissions'
        ));
    }

    /**
     * Display sales reports
     */
    public function salesReport()
    {
        $user = Auth::user();
        $sellerId = $user->id;

        // เงื่อนไขเดียวใช้ทั้งรายการและยอดรวม
        $base = OrderItem::where('seller_id', $sellerId)
            ->whereHas('order', function ($q) {
                $q->where('payment_status', 'paid');
            });

        $salesData = (clone $base)
            ->with('order', 'product')
            ->latest()
            ->paginate(20);

        // ยอดรวมของทุกหน้า (เดิมบวกเฉพาะ 20 แถวในหน้านั้น — เปลี่ยนหน้าแล้วยอดรวมเปลี่ยน)
        $totals = (clone $base)
            ->selectRaw("COUNT(*) as line_count, COALESCE(SUM(seller_earning), 0) as earning_total, COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) as completed_count")
            ->toBase()
            ->first();
        $lineCount = (int) ($totals->line_count ?? 0);
        $salesTotals = [
            'line_count' => $lineCount,
            'earning_total' => round((float) ($totals->earning_total ?? 0), 2),
            'average' => $lineCount > 0 ? round((float) $totals->earning_total / $lineCount, 2) : 0.0,
            'completed_count' => (int) ($totals->completed_count ?? 0),
        ];

        return view('seller.reports.sales', compact('user', 'salesData', 'salesTotals'));
    }

    /**
     * แสดงหน้ากระเป๋าเงินของร้านค้า
     *
     * นอกจากยอดในกระเป๋า แสดงรายได้จากการขายที่ "รอโอน" (EarningsLedger) ด้วย —
     * รายได้เข้ากระเป๋าอัตโนมัติหลังลูกค้าได้รับของ + ครบระยะพักเงิน (SellerPayoutService)
     */
    public function walletIndex()
    {
        $user = Auth::user();
        $walletService = app(WalletService::class);

        // ดึงข้อมูลกระเป๋าเงิน
        $wallet = $walletService->getOrCreateWallet($user);
        $balance = $wallet->balance;

        // ดึงธุรกรรมล่าสุด
        $transactions = $wallet->transactions()
            ->latest()
            ->take(10)
            ->get();

        // ดึงคำขอถอนเงินที่ยังไม่จบ (รวม "อนุมัติแล้วรอโอน" — เงินออกจากกระเป๋าไปแล้ว ชุดสถานะเดียวกับ API แอป)
        $pendingWithdrawals = WithdrawalRequest::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved', 'processing'])
            ->sum('amount');

        // รายได้จากการขาย (รอโอน / โอนแล้ว)
        $earningsSummary = app(SellerPayoutService::class)->summaryForSeller((int) $user->id);
        $recentEarnings = EarningsLedger::where('user_id', $user->id)
            ->where('earning_type', EarningsLedger::TYPE_SELLER_SALE)
            ->latest('id')
            ->take(10)
            ->get();

        return view('seller.wallet.index', compact(
            'user',
            'balance',
            'transactions',
            'pendingWithdrawals',
            'earningsSummary',
            'recentEarnings'
        ));
    }

    /**
     * แสดงหน้าถอนเงินของร้านค้า
     */
    public function walletWithdraw()
    {
        $user = Auth::user();
        $walletService = app(WalletService::class);

        // ดึงข้อมูลกระเป๋าเงิน
        $wallet = $walletService->getOrCreateWallet($user);
        $balance = $wallet->balance;

        // ดึงช่องทางรับเงินของผู้ใช้
        $paymentMethods = $user->paymentMethods()->active()->get();

        // ดึงคำขอถอนเงินล่าสุด
        $recentWithdrawals = WithdrawalRequest::where('user_id', $user->id)
            ->latest()
            ->take(5)
            ->get();

        // ค่าธรรมเนียมและขั้นต่ำในการถอน (ค่าเดียวกับที่ WithdrawalService ใช้ตรวจจริง)
        $withdrawalSettings = [
            'min_amount' => (float) WalletSetting::get('withdrawal_min_amount', 0),
            'max_amount' => (float) WalletSetting::get('withdrawal_max_amount', 999999999),
            'fee_type' => (string) WalletSetting::get('withdrawal_fee_type', 'percentage'),
            'fee_amount' => (float) WalletSetting::get('withdrawal_fee_amount', 0),
            // ข้อความกติกาค่าธรรมเนียม/ภาษี (ตัวเลขจริงต่อยอดถอนมาจาก withdrawPreview ที่เดียว)
            'fee_text' => $this->withdrawFeeText(),
            'tax_text' => $this->withdrawTaxText(),
            'requires_pin' => $wallet->hasPIN(),
            'kyc_verified' => $user->isKycVerified(),
            // 🏦 (2026-12-21) เปิดอยู่ = ถอนได้เฉพาะบัญชีที่แอดมินยืนยันหน้าสมุดบัญชีแล้ว (ตรวจจริงใน WithdrawalService)
            'require_verified_bank' => \App\Services\PayoutAccountVerificationService::requiredForWithdrawal(),
        ];

        // 🧾 มียอดค้างชำระ → บอกก่อนกรอกฟอร์ม (null = ไม่มี) ข้อความเดียวกับหน้าถอนเงินของสมาชิก
        $debtMessage = \App\Services\DebtCollectionService::withdrawalBlockedMessage((int) $user->id);

        return view('seller.wallet.withdraw', compact(
            'user',
            'wallet',
            'balance',
            'paymentMethods',
            'recentWithdrawals',
            'withdrawalSettings',
            'debtMessage'
        ));
    }

    /**
     * ค่าธรรมเนียม ภาษี และยอดที่จะได้รับจริงของยอดถอนที่กรอก (JSON) — GET /seller/wallet/withdraw/preview?amount=
     *
     * ใช้สูตรเดียวกับ WithdrawalService ตอนสร้างคำขอจริง (WalletSetting) หน้าเว็บไม่คิดเลขเอง
     */
    public function withdrawPreview(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01|max:99999999|decimal:0,2',
        ], $this->withdrawAmountMessages());

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first('amount')], 422);
        }

        $amount = round((float) $request->input('amount'), 2);

        return response()->json(['success' => true, 'data' => $this->withdrawBreakdown($amount)]);
    }

    /**
     * ยอดถอน → ค่าธรรมเนียม/ภาษี/ยอดโอนจริง + เหตุผลที่ยังถอนไม่ได้
     *
     * @return array{amount: float, fee: float, tax: float, net_amount: float, can_submit: bool, errors: array<int, string>}
     */
    private function withdrawBreakdown(float $amount): array
    {
        $fee = round((float) WalletSetting::calculateWithdrawalFee($amount), 2);
        $tax = round((float) WalletSetting::calculateWithdrawalTax($amount), 2);
        $net = round($amount - $fee - $tax, 2);

        $errors = WalletSetting::validateWithdrawalAmount($amount);
        if ($net <= 0) {
            $errors[] = 'ยอดถอนน้อยเกินไป หลังหักค่าธรรมเนียมและภาษีแล้วไม่เหลือยอดโอน';
        }

        $wallet = app(WalletService::class)->getOrCreateWallet(Auth::user());
        if ($amount > round((float) $wallet->balance, 2)) {
            $errors[] = 'ยอดเงินในกระเป๋าไม่เพียงพอ';
        }

        // มียอดค้างชำระ = ถอนไม่ได้ทุกยอด → ขึ้นเป็นเหตุผลแรก
        if ($debtMessage = \App\Services\DebtCollectionService::withdrawalBlockedMessage((int) Auth::id())) {
            array_unshift($errors, $debtMessage);
        }

        return [
            'amount' => $amount,
            'fee' => $fee,
            'tax' => $tax,
            'net_amount' => $net,
            'can_submit' => $errors === [],
            'errors' => array_values($errors),
        ];
    }

    /** กติกาค่าธรรมเนียมถอนเงินเป็นข้อความสั้น */
    private function withdrawFeeText(): string
    {
        $number = fn ($value): string => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
        $amount = (float) WalletSetting::get('withdrawal_fee_amount', 0);
        $min = (float) WalletSetting::get('withdrawal_fee_min', 0);
        $max = (float) WalletSetting::get('withdrawal_fee_max', 999999);

        if ($amount <= 0 && $min <= 0) {
            return 'ไม่มีค่าธรรมเนียมการถอน';
        }

        if ((string) WalletSetting::get('withdrawal_fee_type', 'percentage') !== 'percentage') {
            return 'ค่าธรรมเนียม '.$number(max($min, min($max, $amount))).' บาทต่อครั้ง';
        }

        return 'ค่าธรรมเนียม '.$number($amount).'% ของยอดถอน'
            .($min > 0 ? ' ขั้นต่ำ '.$number($min).' บาท' : '')
            .($max > 0 && $max < 999999 ? ' สูงสุด '.$number($max).' บาท' : '');
    }

    /** กติกาภาษีหัก ณ ที่จ่ายของการถอน (null = ไม่หัก) */
    private function withdrawTaxText(): ?string
    {
        $percent = (float) WalletSetting::get('tax_percentage', 0);
        if (! (bool) WalletSetting::get('tax_enabled', false) || $percent <= 0) {
            return null;
        }

        $number = fn ($value): string => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
        $threshold = (float) WalletSetting::get('tax_threshold', 0);

        return 'หักภาษี '.$number($percent).'% '.($threshold > 0 ? 'เมื่อถอนตั้งแต่ '.$number($threshold).' บาทขึ้นไป' : 'ของยอดถอน');
    }

    /** @return array<string, string> */
    private function withdrawAmountMessages(): array
    {
        return [
            'amount.required' => 'กรุณาระบุจำนวนเงิน',
            'amount.numeric' => 'จำนวนเงินต้องเป็นตัวเลข',
            'amount.min' => 'จำนวนเงินต้องมากกว่า 0',
            'amount.max' => 'จำนวนเงินสูงเกินไป',
            'amount.decimal' => 'จำนวนเงินมีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
        ];
    }

    /**
     * ส่งคำขอถอนเงินของร้านค้า
     *
     * 🐛 (2026-09-25) audit SELLER-02: เดิมเรียก WalletService::debit() ซึ่งไม่มีอยู่จริง → 500 ทุกครั้ง
     *    และเช็คยอดนอก lock → กดซ้ำถอนเกินได้ ตอนนี้ใช้ WithdrawalService ตัวเดียวกับสมาชิก
     *    (ตรวจ KYC, ขั้นต่ำ/สูงสุด, ค่าธรรมเนียม, PIN, lock กระเป๋าตอนหักเงิน, แจ้งแอดมิน)
     */
    public function submitWithdrawal(Request $request)
    {
        $user = Auth::user();
        $wallet = app(WalletService::class)->getOrCreateWallet($user);

        $request->validate([
            'amount' => 'required|numeric|min:1|max:99999999|decimal:0,2',
            'payment_method_id' => [
                'required',
                \Illuminate\Validation\Rule::exists('payment_methods', 'id')
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'user_note' => 'nullable|string|max:500',
            'pin' => $wallet->hasPIN() ? 'required|string|max:20' : 'nullable|string|max:20',
        ], $this->withdrawAmountMessages() + [
            'payment_method_id.required' => 'กรุณาเลือกช่องทางรับเงิน',
            'payment_method_id.exists' => 'ไม่พบช่องทางรับเงินที่เลือก',
            'pin.required' => 'กรุณากรอก PIN กระเป๋าเงิน',
        ]);

        // 🔐 PIN และโทเคนตรวจบอทห้ามถูกเก็บลง session ตอนส่งไม่ผ่าน
        $keepInput = $request->except(['pin', 'cf-turnstile-response']);

        $amount = round((float) $request->input('amount'), 2);

        // กันกดส่งซ้ำ: คำขอเดียวกันภายใน 10 วินาที
        $lock = \Illuminate\Support\Facades\Cache::lock('seller-withdraw:'.$user->id, 10);
        if (! $lock->get()) {
            return back()->withErrors(['amount' => 'กำลังส่งคำขอถอนเงินก่อนหน้า กรุณารอสักครู่'])->withInput($keepInput);
        }

        try {
            $withdrawal = app(WithdrawalService::class)->createWithdrawalRequest(
                $user,
                $amount,
                (int) $request->input('payment_method_id'),
                $request->input('user_note'),
                $request->input('pin')
            );

            $withdrawal->update([
                'metadata' => array_merge($withdrawal->metadata ?? [], [
                    'source' => 'seller_dashboard',
                    'store_id' => VendorStore::currentQuery($user)->value('id'),
                ]),
            ]);

            return redirect()
                ->route('seller.wallet.withdrawals')
                ->with('success', 'ส่งคำขอถอนเงินสำเร็จ รหัสคำขอ '.$withdrawal->request_id.' กรุณารอการอนุมัติ');
        } catch (\Throwable $e) {
            return back()->withErrors(['amount' => $this->withdrawErrorMessage($e)])->withInput($keepInput);
        } finally {
            $lock->release();
        }
    }

    /**
     * แสดงประวัติการถอนเงิน
     */
    public function withdrawals()
    {
        $user = Auth::user();

        $withdrawals = WithdrawalRequest::where('user_id', $user->id)
            ->with('paymentMethod')
            ->latest()
            ->paginate(15);

        return view('seller.wallet.withdrawals', compact('user', 'withdrawals'));
    }

    /**
     * ยกเลิกคำขอถอนเงิน
     */
    public function cancelWithdrawal($id)
    {
        $user = Auth::user();

        $withdrawal = WithdrawalRequest::where('user_id', $user->id)
            ->where('id', $id)
            ->firstOrFail();

        try {
            // WithdrawalService lock แถวคำขอ + ตรวจสถานะซ้ำ → กดยกเลิกซ้ำคืนเงินครั้งเดียว
            app(WithdrawalService::class)->cancelWithdrawal($withdrawal, $user);

            return redirect()
                ->route('seller.wallet.withdrawals')
                ->with('success', 'ยกเลิกคำขอถอนเงินสำเร็จ เงินคืนเข้ากระเป๋าแล้ว');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Seller cancel withdrawal failed', [
                'withdrawal_id' => $withdrawal->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors(['error' => 'ยกเลิกคำขอถอนเงินไม่ได้ คำขออาจถูกดำเนินการไปแล้ว']);
        }
    }

    /**
     * แปลงข้อผิดพลาดการถอนเงินเป็นข้อความไทยที่ปลอดภัย (ไม่ส่งข้อความระบบดิบให้ผู้ใช้)
     */
    private function withdrawErrorMessage(\Throwable $e): string
    {
        $message = $e->getMessage();

        // ข้อความจาก WithdrawalService/WalletSetting เป็นภาษาไทยที่ตั้งใจแสดงผู้ใช้อยู่แล้ว
        if (preg_match('/\p{Thai}/u', $message) && ! str_contains($message, 'SQLSTATE')) {
            return $message;
        }

        \Illuminate\Support\Facades\Log::error('Seller withdrawal failed', ['error' => $message]);

        return match ($message) {
            'Insufficient balance' => 'ยอดเงินในกระเป๋าไม่เพียงพอ',
            'Invalid PIN' => 'PIN ไม่ถูกต้อง กรุณาลองใหม่',
            'Wallet is not active' => 'กระเป๋าเงินของคุณถูกระงับชั่วคราว กรุณาติดต่อผู้ดูแล',
            default => 'ส่งคำขอถอนเงินไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
        };
    }

    /**
     * Display seller settings
     */
    public function settings()
    {
        $user = Auth::user();
        $store = VendorStore::currentFor($user);

        return view('seller.settings', compact('user', 'store'));
    }
}
