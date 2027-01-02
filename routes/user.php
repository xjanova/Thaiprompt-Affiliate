<?php

use App\Http\Controllers\EmailPreferenceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\User\CryptoExchangeController;
use App\Http\Controllers\User\CryptoWalletController;
use App\Http\Controllers\User\DashboardController;
use App\Http\Controllers\User\KycController;
use App\Http\Controllers\User\MarketplaceController;
use App\Http\Controllers\User\NFCCardController;
use App\Http\Controllers\User\RankController;
use App\Http\Controllers\User\SettingsController;
use App\Http\Controllers\User\TicketController;
use App\Http\Controllers\User\TwoFactorController;
use App\Http\Controllers\User\WalletController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| User Routes
|--------------------------------------------------------------------------
*/

// Redirect root /user to /user/home (หน้าหลักแบบ App-Like)
Route::get('/', function () {
    return redirect()->route('user.home');
});

// หน้าบังคับเชื่อมต่อ LINE (สำหรับ middleware require.line.uid)
// ⚠️ ต้องไม่ติด middleware require.line.uid เอง (อยู่ใน exceptRoutes)
Route::get('/line-required', function () {
    // ถ้ามี LINE UID แล้ว redirect กลับไปหน้าเดิม
    if (auth()->user()?->line_user_id) {
        $redirect = session()->pull('line_redirect_after', route('user.dashboard'));

        return redirect($redirect)->with('success', '✅ เชื่อมต่อ LINE เรียบร้อยแล้ว!');
    }

    return view('user.line-required');
})->name('line-required');

// ============================================
// 🔒 Routes ที่ต้องมี LINE UID เพื่อยืนยันตัวตน
// ============================================
// หน้าหลักแบบ App-Like Interface (Hub Navigation)
// ⚠️ ใช้ soft mode เพื่อไม่บังคับ 100% แต่จะแสดง warning
Route::get('/home', [DashboardController::class, 'home'])
    ->middleware('require.line.uid:soft')
    ->name('home');

// หน้า Dashboard แบบเดิม (Stats, Charts, Activities)
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/profile', [DashboardController::class, 'profile'])->name('profile');
Route::put('/profile', [DashboardController::class, 'updateProfile'])
    ->middleware('two-factor:profile_change')
    ->name('profile.update');
// 🔒 (2026-10-29) เปลี่ยนอีเมลต้องยืนยันตัวตน — ส่งรหัส 6 หลัก (อีเมลเดิมหรืออีเมลใหม่ตามชนิดบัญชี) + ส่งลิงก์ยืนยันซ้ำ
Route::post('/profile/email/send-code', [DashboardController::class, 'sendEmailChangeCode'])
    ->middleware('throttle:5,10,profile-email-code')
    ->name('profile.email.send-code');
Route::post('/profile/email/resend-verification', [DashboardController::class, 'resendEmailVerification'])
    ->middleware('throttle:3,10,profile-email-verify')
    ->name('profile.email.resend-verification');
Route::post('/profile/update-password', [DashboardController::class, 'updatePassword'])
    ->middleware(['turnstile:password_change', 'two-factor:password_change'])
    ->name('profile.update-password');
Route::get('/commissions', [DashboardController::class, 'commissions'])->name('commissions');

// User Settings
Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
Route::delete('/settings/sessions/{sessionId}', [SettingsController::class, 'deleteSession'])->name('settings.sessions.delete');
Route::delete('/settings/sessions', [SettingsController::class, 'deleteOtherSessions'])->name('settings.sessions.delete-others');

// คู่มือสมาชิกแบบเก่าถูกลบแล้ว — ลิงก์เก่าพาไปห้องเรียน
Route::redirect('/user-guide', '/user/classroom')->name('user-guide.index');

// MLM Prospects (ผู้มุ่งหวัง)
Route::prefix('prospects')->name('prospects.')->group(function () {
    Route::get('/', [\App\Http\Controllers\User\MlmProspectController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\User\MlmProspectController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\User\MlmProspectController::class, 'store'])->name('store');
    Route::get('/{id}', [\App\Http\Controllers\User\MlmProspectController::class, 'show'])->name('show');
    Route::delete('/{id}', [\App\Http\Controllers\User\MlmProspectController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/renew', [\App\Http\Controllers\User\MlmProspectController::class, 'renew'])->name('renew');
    Route::post('/{id}/resend', [\App\Http\Controllers\User\MlmProspectController::class, 'resend'])->name('resend');
});

// 👑 แผง CEO (2027-01-01) — ภาพรวม ทีมผู้จัดการเขต ผังองค์กร งาน ประกาศ
Route::prefix('ceo')->name('ceo.')->middleware('leadership:ceo')->controller(\App\Http\Controllers\Leadership\CeoController::class)->group(function () {
    Route::get('/', 'dashboard')->name('dashboard');
    Route::get('/team', 'team')->name('team');
    Route::get('/team/{user}', 'member')->whereNumber('user')->name('team.show');
    Route::get('/org', 'org')->name('org');
    Route::get('/org/nodes', 'orgNodes')->middleware('throttle:120,1,ceo-org')->name('org.nodes');
    Route::get('/tasks', 'tasks')->name('tasks');
    Route::post('/tasks', 'storeTask')->middleware('throttle:20,1,ceo-task')->name('tasks.store');
    Route::post('/tasks/{task}', 'updateTask')->whereNumber('task')->middleware('throttle:60,1,ceo-task-update')->name('tasks.update');
    Route::get('/announcements', 'announcements')->name('announcements');
    Route::post('/announcements', 'storeAnnouncement')->middleware('throttle:10,1,ceo-announce')->name('announcements.store');
    Route::delete('/announcements/{announcement}', 'destroyAnnouncement')->whereNumber('announcement')->middleware('throttle:30,1,ceo-announce-del')->name('announcements.destroy');
    Route::post('/meetings/{room}/invite', 'inviteTeam')->middleware('throttle:10,1,ceo-invite')->name('meetings.invite');
});

// 🏢 แผงผู้จัดการเขต (2027-01-01) — เขต ร้าน งาน ประกาศ ของตัวเอง
Route::prefix('zone-office')->name('zone-office.')->middleware('leadership:zone')->controller(\App\Http\Controllers\Leadership\ZoneOfficeController::class)->group(function () {
    Route::get('/', 'dashboard')->name('dashboard');
    Route::get('/zones', 'zones')->name('zones');
    Route::get('/shops', 'shops')->name('shops');
    Route::get('/tasks', 'tasks')->name('tasks');
    Route::post('/tasks/{task}', 'updateTask')->whereNumber('task')->middleware('throttle:60,1,zone-task')->name('tasks.update');
    Route::get('/announcements', 'announcements')->name('announcements');
});

// 🗺️ แผนที่เขตผู้จัดการสายงาน (2026-12-17) — จองอำเภอ ปักหมุดออฟฟิศ แชทหากัน
Route::prefix('zone-map')->name('zone-map.')->controller(\App\Http\Controllers\User\ZoneMapController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/data', 'data')->name('data');
    Route::get('/qualification', 'qualification')->name('qualification');
    Route::post('/qualification/apply', 'applyForManager')->middleware('throttle:10,1,zone-qualification')->name('qualification.apply');
    Route::post('/qualification/restart', 'restartTrial')->middleware('throttle:10,1,zone-qualification')->name('qualification.restart');
    Route::get('/suggest', 'suggest')->middleware('throttle:30,1,zone-suggest')->name('suggest');
    Route::post('/profile', 'saveProfile')->middleware('throttle:20,1')->name('profile');
    Route::post('/claims', 'claim')->middleware('throttle:30,1')->name('claim');
    Route::delete('/claims', 'release')->middleware('throttle:30,1')->name('release');
    Route::post('/office', 'saveOffice')->middleware('throttle:20,1')->name('office');
    Route::delete('/office', 'removeOffice')->middleware('throttle:20,1')->name('office.remove');
    Route::get('/chat', 'threads')->name('chat.threads');
    Route::get('/chat/{user}', 'messages')->whereNumber('user')->name('chat.messages');
    Route::post('/chat/{user}', 'send')->whereNumber('user')->middleware('throttle:30,1')->name('chat.send');
});

// 📍 ผู้จัดการเขตใกล้คุณ (2026-12-25) — ผู้ใช้ทั่วไปเห็นเฉพาะเขตรอบตัว ร้องเรียนได้
Route::prefix('zone-map')->name('zone-map.')->controller(\App\Http\Controllers\User\ZoneNearbyController::class)->group(function () {
    Route::post('/nearby', 'find')->middleware('throttle:30,1,zone-nearby')->name('nearby');
    Route::post('/complaints', 'complain')->middleware('throttle:5,1,zone-complaint')->name('complaints');
});

// 📋 รายงานเขต (2026-12-25) — เฉพาะ CEO และซูเปอร์แอดมิน (เช็คใน controller)
Route::prefix('zone-map/report')->name('zone-map.report.')->controller(\App\Http\Controllers\User\ZoneReportController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/print', 'print')->middleware('throttle:60,1,zone-report-print')->name('print');
    Route::get('/csv', 'csv')->middleware('throttle:20,1,zone-report-csv')->name('csv');
});

// 🛡️ ซูเปอร์แอดมินจอง/ยกเลิกเขตแทนสมาชิก (2026-12-23) — เช็คสิทธิ์ใน controller
Route::prefix('zone-map/admin')->name('zone-map.admin.')->controller(\App\Http\Controllers\User\ZoneMapAdminController::class)->group(function () {
    Route::get('/members', 'members')->middleware('throttle:60,1,zone-admin-members')->name('members');
    Route::post('/claims', 'claim')->middleware('throttle:30,1,zone-admin-claim')->name('claim');
    Route::delete('/claims', 'release')->middleware('throttle:30,1,zone-admin-release')->name('release');
});

// 📜 หนังสือแต่งตั้งผู้จัดการเขต + ใบประกาศ (2026-12-18) — เฉพาะ CEO และซูเปอร์แอดมิน (เช็คใน controller)
Route::prefix('zone-appointments')->name('zone-appointments.')->controller(\App\Http\Controllers\User\ZoneAppointmentController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/prefill/{user}', 'prefill')->whereNumber('user')->name('prefill');
    Route::post('/signer', 'saveSigner')->middleware('throttle:20,1')->name('signer');
    Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
    Route::post('/{appointment}/revoke', 'revoke')->whereNumber('appointment')->middleware('throttle:20,1')->name('revoke');
    Route::get('/{appointment}/letter', 'printLetter')->whereNumber('appointment')->name('letter');
    Route::get('/{appointment}/certificate', 'printCertificate')->whereNumber('appointment')->name('certificate');
});

// KYC Verification
Route::prefix('kyc')->name('kyc.')->group(function () {
    Route::get('/', [KycController::class, 'index'])->name('index');
    Route::get('/create', [KycController::class, 'create'])->name('create');
    Route::post('/', [KycController::class, 'store'])->name('store');
    Route::get('/{kycVerification}', [KycController::class, 'show'])->name('show');
    // 🔒 (2026-10-29) รูปบัตร/รูปคู่บัตรของตัวเอง — เดิมเปิดตรงจาก /storage/… ได้ทุกคน · ตอนนี้เจ้าของเท่านั้น (คนอื่น = 404)
    Route::get('/{kycVerification}/image/{kind}', [KycController::class, 'image'])
        ->whereIn('kind', array_keys(\App\Services\Kyc\KycDocumentStorage::KINDS))
        ->middleware('throttle:120,1,user-kyc-image')
        ->name('image');
});

// 🏪 (2026-09-25) สมัครเปิดร้านค้า (SELLER-07) — ยื่นคำขอ → แอดมินอนุมัติที่ admin.seller-applications.*
Route::prefix('seller-apply')->name('seller-apply.')->group(function () {
    Route::get('/', [\App\Http\Controllers\User\SellerApplicationController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\User\SellerApplicationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('store');
    Route::post('/accept-terms', [\App\Http\Controllers\User\SellerApplicationController::class, 'acceptTerms'])
        ->middleware('throttle:10,1')
        ->name('accept-terms');
});

// Wallet Management (User) - รองรับทั้ง LINE และ Facebook user
// 'require.line.uid:soft' = แสดง warning ให้ link LINE แต่ไม่บล็อก
// (FB users ที่ login ผ่าน OAuth สามารถเข้าได้ — KYC จะถูกเช็คตอน withdraw)
Route::prefix('wallet')->name('wallet.')->middleware('require.line.uid:soft')->group(function () {
    Route::get('/', [WalletController::class, 'index'])->name('index');

    // Topup Routes (ระบบเติมเงินแยกจากตะกร้าสินค้า)
    Route::get('/topup', [WalletController::class, 'topup'])->name('topup');
    Route::post('/topup/process', [WalletController::class, 'processTopup'])->name('topup.process');
    Route::get('/topup/{transactionId}/payment', [WalletController::class, 'topupPayment'])->name('topup.payment');
    Route::post('/topup/{transactionId}/payment', [WalletController::class, 'processTopupPayment'])->name('topup.payment.process');
    Route::get('/topup/{transactionId}/status', [WalletController::class, 'topupStatus'])->name('topup.status');
    Route::get('/topup/{transactionId}/check', [WalletController::class, 'checkTopupStatus'])->name('topup.check');

    // Deposit Routes
    Route::get('/deposit', [WalletController::class, 'deposit'])->name('deposit');
    Route::post('/deposit/promptpay', [WalletController::class, 'depositPromptPay'])->name('deposit.promptpay');
    Route::post('/deposit/bank-transfer', [WalletController::class, 'depositBankTransfer'])->name('deposit.bank-transfer');
    // โอนธนาคารแบบยอดเฉพาะ (มีเศษสตางค์) → SMS จับคู่บิลเอง · สลิปเป็นทางสำรองบนบิลใบเดิม
    Route::post('/deposit/bank-transfer/bill', [WalletController::class, 'depositBankBill'])->middleware('throttle:20,1,wallet-bank-bill')->name('deposit.bank-bill');
    Route::post('/topup/{transactionId}/slip', [WalletController::class, 'attachTopupSlip'])->middleware('throttle:10,1,wallet-topup-slip')->name('topup.slip');
    // QR พร้อมเพย์ของบัญชีรับโอนบริษัท ตามยอดที่ลูกค้าพิมพ์ (หน้าฝากเงินแบบโอนธนาคาร)
    Route::get('/deposit/bank-qr', [WalletController::class, 'depositBankQr'])->middleware('throttle:30,1')->name('deposit.bank-qr');
    Route::post('/deposit/stripe', [WalletController::class, 'depositStripe'])->name('deposit.stripe');
    Route::post('/deposit/paypal', [WalletController::class, 'depositPayPal'])->name('deposit.paypal');
    Route::get('/deposit/verify/{reference}', [WalletController::class, 'verifyDeposit'])->name('deposit.verify');

    // Withdrawal Routes
    Route::get('/withdraw', [WalletController::class, 'withdraw'])->name('withdraw');
    // ค่าธรรมเนียม/ภาษี/ยอดโอนจริงของยอดที่กรอก (JSON) — หน้าเว็บไม่คิดเลขเอง
    Route::get('/withdraw/preview', [WalletController::class, 'withdrawPreview'])->middleware('throttle:60,1,user-withdraw-preview')->name('withdraw.preview');
    Route::post('/withdraw', [WalletController::class, 'submitWithdrawal'])
        ->middleware(['turnstile:withdrawal_request', 'two-factor:withdrawal'])
        ->name('withdraw.submit');
    Route::get('/withdrawals', [WalletController::class, 'withdrawals'])->name('withdrawals');
    Route::delete('/withdrawal/{id}/cancel', [WalletController::class, 'cancelWithdrawal'])->name('withdrawal.cancel');

    // 🧾 (2026-12-27) หนังสือรับรอง 50 ทวิ ของผู้รับเงิน
    Route::prefix('tax-certificates')->name('tax-certificates.')->controller(\App\Http\Controllers\User\TaxCertificateController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/profile', 'saveProfile')->middleware('throttle:10,1,user-tax-profile')->name('profile');
        Route::get('/year/{year}', 'year')->where('year', '20[0-9]{2}')->name('year');
        Route::get('/{certificate}', 'show')->whereNumber('certificate')->name('show');
    });

    // ย้ายเงินจากกระเป๋าร้าน/ไรเดอร์เข้ากระเป๋าส่วนตัว (มีค่าธรรมเนียมเท่าถอนเงินสด)
    Route::get('/move/preview', [WalletController::class, 'movePreview'])->middleware('throttle:60,1,user-wallet-move-preview')->name('move.preview');
    Route::post('/move', [WalletController::class, 'moveToPersonal'])->middleware('throttle:10,1,user-wallet-move')->name('move');

    // Transfer Routes
    Route::get('/transfer', [WalletController::class, 'transfer'])->name('transfer');
    Route::post('/transfer', [WalletController::class, 'submitTransfer'])
        ->middleware(['two-factor:transfer', 'throttle:10,1']) // จำกัดความถี่ กันเดา PIN/ยิงซ้ำ (หน้า QR จำกัด 5/นาที)
        ->name('transfer.submit');

    // QR Code Transfer Routes (พร้อมระบบป้องกัน)
    Route::get('/qr-code', [WalletController::class, 'qrCode'])->name('qr-code');
    Route::get('/qr-transfer', [WalletController::class, 'qrTransfer'])->name('qr-transfer');
    Route::post('/qr-transfer/process', [WalletController::class, 'processQrTransfer'])
        ->middleware(['two-factor:transfer', 'idempotency', 'throttle:5,1']) // ป้องกัน double transfer + rate limit 5 ครั้ง/นาที
        ->name('qr-transfer.process');
    Route::post('/qr-transfer/lookup', [WalletController::class, 'getWalletFromQr'])
        ->middleware('throttle:30,1') // rate limit lookup
        ->name('qr-transfer.lookup');
    Route::post('/qr-transfer/calculate-fee', [WalletController::class, 'calculateQrFee'])
        ->middleware('throttle:60,1') // rate limit fee calculation
        ->name('qr-transfer.calculate-fee');

    // Transaction Routes
    Route::get('/transactions', [WalletController::class, 'transactions'])->name('transactions');

    // Debt Routes — หนี้ค้างชำระ
    Route::get('/debts', [WalletController::class, 'debts'])->name('debts');

    // AJAX: ดึงยอดคงเหลือสำหรับ topbar (lightweight)
    Route::get('/balance-ajax', [WalletController::class, 'getBalanceAjax'])->name('balance-ajax');

    // Payment Methods Routes
    Route::get('/payment-methods', [WalletController::class, 'paymentMethods'])->name('payment-methods');
    Route::post('/payment-method', [WalletController::class, 'storePaymentMethod'])
        ->middleware('two-factor:payment_method_change')
        ->name('payment-method.store');
    Route::post('/payment-method/{id}/set-default', [WalletController::class, 'setDefaultPaymentMethod'])
        ->middleware('two-factor:payment_method_change')
        ->name('payment-method.set-default');
    // บัญชีนี้รับเงินจากกระเป๋าไหน (ส่วนตัว/ร้านค้า/ไรเดอร์)
    Route::post('/payment-method/{id}/wallets', [WalletController::class, 'updatePaymentMethodWallets'])
        ->whereNumber('id')
        ->middleware(['two-factor:payment_method_change', 'throttle:20,1'])
        ->name('payment-method.wallets');
    Route::delete('/payment-method/{id}', [WalletController::class, 'deletePaymentMethod'])
        ->middleware('two-factor:payment_method_change')
        ->name('payment-method.delete');
    // 🏦 (2026-12-21) รูปหน้าสมุดบัญชี — ส่งให้แอดมินยืนยันบัญชีก่อนถอน · เปิดดูได้เฉพาะเจ้าของ
    Route::post('/payment-method/{id}/proof', [WalletController::class, 'uploadPaymentMethodProof'])
        ->whereNumber('id')
        ->middleware('throttle:10,1')
        ->name('payment-method.proof');
    Route::get('/payment-method/{id}/proof', [WalletController::class, 'paymentMethodProof'])
        ->whereNumber('id')
        ->middleware('throttle:60,1')
        ->name('payment-method.proof.show');
});

// NFC Card Management (User) - Tap to Pay
Route::prefix('nfc')->name('nfc.')->group(function () {
    // Dashboard - รายการการ์ดทั้งหมด
    Route::get('/', [NFCCardController::class, 'index'])->name('index');

    // รายละเอียดการ์ด
    Route::get('/{card}', [NFCCardController::class, 'show'])->name('show');

    // เปิด/ปิดการใช้งาน
    Route::post('/{card}/enable', [NFCCardController::class, 'enable'])->name('enable');
    Route::post('/{card}/disable', [NFCCardController::class, 'disable'])->name('disable');

    // ตั้งค่าวงเงิน
    Route::put('/{card}/limits', [NFCCardController::class, 'updateLimits'])
        ->middleware('two-factor:nfc_limits')
        ->name('limits.update');

    // ผูกกับ Wallet
    Route::post('/{card}/link-wallet', [NFCCardController::class, 'linkWallet'])
        ->middleware('two-factor:nfc_wallet')
        ->name('wallet.link');
    Route::post('/{card}/unlink-wallet', [NFCCardController::class, 'unlinkWallet'])
        ->middleware('two-factor:nfc_wallet')
        ->name('wallet.unlink');

    // เติมเงินจาก Wallet
    Route::post('/{card}/topup', [NFCCardController::class, 'topUpFromWallet'])
        ->middleware('two-factor:nfc_topup')
        ->name('topup');

    // ตั้งค่า Auto Top-up
    Route::put('/{card}/auto-topup', [NFCCardController::class, 'configureAutoTopUp'])
        ->middleware('two-factor:nfc_auto_topup')
        ->name('auto-topup.configure');

    // ประวัติการทำธุรกรรม
    Route::get('/{card}/transactions', [NFCCardController::class, 'transactions'])->name('transactions');
});

// Crypto Wallet Management (User)
Route::prefix('crypto-wallet')->name('crypto-wallet.')->group(function () {
    // Dashboard (no wallet required - shows create wallet option)
    Route::get('/', [CryptoWalletController::class, 'index'])->name('index');

    // Wallet Management (no wallet required - for creating first wallet)
    Route::get('/wallets', [CryptoWalletController::class, 'wallets'])->name('wallets');
    Route::get('/wallet-management', [CryptoWalletController::class, 'walletManagement'])->name('wallet-management');
    Route::post('/create-wallet', [CryptoWalletController::class, 'createWallet'])->name('create-wallet');
    Route::post('/connect-wallet', [CryptoWalletController::class, 'connectWallet'])->name('connect-wallet');

    // ลบ/ตั้งกระเป๋าหลัก — อยู่นอก crypto.wallet.exists เพราะ middleware นั้นส่งคนที่ "ยังไม่มีกระเป๋าหลัก"
    // ไปหน้า /wallets ให้ตั้งกระเป๋าหลัก ถ้าปุ่มตั้งเองโดนกันด้วย middleware เดียวกันจะวนไม่จบ
    // (controller ตรวจความเป็นเจ้าของด้วย $user->cryptoWallets()->findOrFail() อยู่แล้ว)
    Route::delete('/wallet/{id}', [CryptoWalletController::class, 'deleteWallet'])->name('wallet.delete');
    Route::post('/wallet/{id}/set-default', [CryptoWalletController::class, 'setDefaultWallet'])->name('wallet.set-default');

    // Routes requiring crypto wallet to exist
    Route::middleware(['crypto.wallet.exists'])->group(function () {

        // Premium Trading & Portfolio (wallet must exist)
        Route::get('/trading', [CryptoWalletController::class, 'tradingDashboard'])->name('trading');
        Route::get('/portfolio', [CryptoWalletController::class, 'portfolio'])->name('portfolio');

        // Deposit Routes (wallet must exist)
        Route::get('/deposit', [CryptoWalletController::class, 'deposit'])->name('deposit');
        Route::get('/deposit/{currency}', [CryptoWalletController::class, 'depositCurrency'])->name('deposit.currency');
        Route::get('/deposit-address/{currency}', [CryptoWalletController::class, 'getDepositAddress'])->name('deposit.address');

        // Transaction Routes (wallet must exist)
        Route::get('/transactions', [CryptoWalletController::class, 'transactions'])->name('transactions');
        Route::get('/transaction/{id}', [CryptoWalletController::class, 'transactionDetail'])->name('transaction.detail');

        // Routes requiring active wallet status
        Route::middleware(['crypto.wallet.active'])->group(function () {
            // Withdrawal Routes (wallet must be active)
            Route::get('/withdraw', [CryptoWalletController::class, 'withdraw'])->name('withdraw');
            Route::post('/withdraw', [CryptoWalletController::class, 'submitWithdrawal'])
                ->middleware(['turnstile:crypto_withdrawal', 'two-factor:withdrawal'])
                ->name('withdraw.submit');
            Route::get('/withdrawals', [CryptoWalletController::class, 'withdrawals'])->name('withdrawals');
            Route::delete('/withdrawal/{id}/cancel', [CryptoWalletController::class, 'cancelWithdrawal'])->name('withdrawal.cancel');

            // Exchange Routes (wallet must be active)
            Route::get('/exchange', [CryptoExchangeController::class, 'index'])->name('exchange');
            Route::post('/exchange/preview', [CryptoExchangeController::class, 'preview'])->name('exchange.preview');
            Route::post('/exchange/buy', [CryptoExchangeController::class, 'buyCrypto'])->name('exchange.buy');
            Route::post('/exchange/sell', [CryptoExchangeController::class, 'sellCrypto'])->name('exchange.sell');
            Route::get('/exchange/history', [CryptoExchangeController::class, 'history'])->name('exchange.history');
        });
    });

    // Price & Market Data (no wallet required - public data)
    Route::get('/prices', [CryptoWalletController::class, 'getPrices'])->name('prices');
    Route::get('/price/{currency}', [CryptoWalletController::class, 'getPrice'])->name('price');
});

// TPIX Native Blockchain Wallet (User)
Route::prefix('tpix')->name('tpix.')->group(function () {
    // Wallet Dashboard
    Route::get('/wallet', [\App\Http\Controllers\TPIXWalletController::class, 'index'])->name('wallet');

    // Deposit
    Route::get('/deposit', [\App\Http\Controllers\TPIXWalletController::class, 'deposit'])->name('deposit');

    // Withdrawal
    Route::get('/withdrawal', [\App\Http\Controllers\TPIXWalletController::class, 'withdrawal'])->name('withdrawal');
    Route::post('/withdrawal', [\App\Http\Controllers\TPIXWalletController::class, 'processWithdrawal'])
        ->middleware(['turnstile:tpix_withdrawal', 'two-factor:withdrawal'])
        ->name('withdrawal.process');

    // Transactions
    Route::get('/transactions', [\App\Http\Controllers\TPIXWalletController::class, 'transactions'])->name('transactions');
    Route::get('/transactions/{id}', [\App\Http\Controllers\TPIXWalletController::class, 'transactionDetails'])->name('transactions.details');

    // Send TPIX (P2P transfer)
    Route::get('/send', [\App\Http\Controllers\TPIXWalletController::class, 'send'])->name('send');
    Route::post('/send', [\App\Http\Controllers\TPIXWalletController::class, 'processSend'])
        ->middleware(['two-factor:transfer', 'throttle:10,1,tpix-send']) // จำกัดความถี่ กันไล่เดาอีเมลสมาชิก/ยิงซ้ำ
        ->name('send.process');
});

// TPIX Token Marketplace & Management (User)
// /{id} รับเฉพาะตัวเลข — เดิม /{id} ประกาศก่อน /create จน GET /user/tokens/create ตกไปหา show('create') แล้ว 404
// ลบ route ที่ชี้ method ที่ไม่มีอยู่จริงและไม่มีหน้าไหนลิงก์ถึง: show-transfer, buy, sell, referrals, referrals.use, referrals.verify
Route::prefix('tokens')->name('tokens.')->group(function () {
    // Token Marketplace
    Route::get('/', [\App\Http\Controllers\User\TokenController::class, 'index'])->name('index');

    // Tutorial (สอนการสร้างเหรียญลูก)
    Route::get('/tutorial', [\App\Http\Controllers\User\TokenController::class, 'tutorial'])->name('tutorial');

    // Create Token
    Route::get('/create', [\App\Http\Controllers\User\TokenController::class, 'create'])->name('create');
    Route::post('/create', [\App\Http\Controllers\User\TokenController::class, 'store'])->name('store');

    Route::get('/{id}', [\App\Http\Controllers\User\TokenController::class, 'show'])->whereNumber('id')->name('show');

    // Deploy Token
    Route::post('/{id}/deploy', [\App\Http\Controllers\User\TokenController::class, 'deploy'])->whereNumber('id')->name('deploy');

    // Token Transfer
    Route::post('/{id}/transfer', [\App\Http\Controllers\User\TokenController::class, 'transfer'])
        ->whereNumber('id')
        ->middleware('two-factor:transfer')
        ->name('transfer');

    // ประวัติธุรกรรมของเหรียญ (ลิงก์จากอีเมล TokenTransferReceivedNotification) → ส่วนธุรกรรมในหน้ารายละเอียด
    Route::get('/{id}/transactions', [\App\Http\Controllers\User\TokenController::class, 'transactions'])->whereNumber('id')->name('transactions');
});

// TPIX DEX (Decentralized Exchange)
Route::prefix('dex')->name('dex.')->group(function () {
    // Swap
    Route::get('/swap', [\App\Http\Controllers\User\DEXController::class, 'swap'])->name('swap');

    // Liquidity Pools
    Route::get('/pools', [\App\Http\Controllers\User\DEXController::class, 'pools'])->name('pools');
    Route::get('/add-liquidity', [\App\Http\Controllers\User\DEXController::class, 'addLiquidity'])->name('add-liquidity');
    Route::get('/remove-liquidity/{positionId}', [\App\Http\Controllers\User\DEXController::class, 'removeLiquidity'])->name('remove-liquidity');

    // My DEX Activity
    Route::get('/my-positions', [\App\Http\Controllers\User\DEXController::class, 'myPositions'])->name('my-positions');
    Route::get('/swap-history', [\App\Http\Controllers\User\DEXController::class, 'swapHistory'])->name('swap-history');

    // ทำรายการจากหน้าเว็บ (session + CSRF) — ใช้ตัวควบคุมเดียวกับ API
    // เดิมหน้าเรียก /api/v1/tpix/dex/* ตรงๆ แต่กลุ่ม api ไม่มี session → สมาชิกที่ล็อกอินเว็บโดน 401 ทุกครั้ง
    Route::post('/quote', [\App\Http\Controllers\Api\V1\DEXApiController::class, 'quote'])
        ->middleware('throttle:60,1')
        ->name('quote');
    Route::post('/swap', [\App\Http\Controllers\Api\V1\DEXApiController::class, 'swap'])
        ->middleware('tpix.rate.limit:trade')
        ->name('swap.execute');
    Route::post('/liquidity/add', [\App\Http\Controllers\Api\V1\DEXApiController::class, 'addLiquidity'])
        ->middleware('tpix.rate.limit:trade')
        ->name('liquidity.add');
    Route::post('/liquidity/remove', [\App\Http\Controllers\Api\V1\DEXApiController::class, 'removeLiquidity'])
        ->middleware('tpix.rate.limit:trade')
        ->name('liquidity.remove');
});

// TPIX Staking
Route::prefix('staking')->name('staking.')->group(function () {
    // Staking Pools
    Route::get('/', [\App\Http\Controllers\User\StakingController::class, 'index'])->name('index');
    Route::get('/pools/{poolId}', [\App\Http\Controllers\User\StakingController::class, 'show'])->name('show');

    // Stake Actions
    Route::get('/stake/{poolId}', [\App\Http\Controllers\User\StakingController::class, 'stakeForm'])->name('stake-form');

    // My Staking
    Route::get('/history', [\App\Http\Controllers\User\StakingController::class, 'history'])->name('history');

    // ทำรายการจากหน้าเว็บ (session + CSRF) — ใช้ตัวควบคุมเดียวกับ API /api/v1/tpix/staking/*
    Route::post('/stake', [\App\Http\Controllers\Api\V1\StakingApiController::class, 'stake'])
        ->middleware('tpix.rate.limit:trade')
        ->name('stake');
    Route::post('/unstake', [\App\Http\Controllers\Api\V1\StakingApiController::class, 'unstake'])
        ->middleware('tpix.rate.limit:trade')
        ->name('unstake');
    Route::post('/claim', [\App\Http\Controllers\Api\V1\StakingApiController::class, 'claim'])
        ->middleware('tpix.rate.limit:trade')
        ->name('claim');
});

// Notifications
Route::prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/unread', [NotificationController::class, 'unread'])->name('unread');
    Route::get('/immediate', [NotificationController::class, 'immediate'])->name('immediate');
    Route::post('/{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
    Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
    Route::post('/{id}/archive', [NotificationController::class, 'archive'])->name('archive');
    Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('destroy');

    // Bulk operations
    Route::post('/bulk-delete', [NotificationController::class, 'bulkDelete'])->name('bulk-delete');
    Route::post('/bulk-mark-as-read', [NotificationController::class, 'bulkMarkAsRead'])->name('bulk-mark-as-read');
    Route::delete('/delete-all-read', [NotificationController::class, 'deleteAllRead'])->name('delete-all-read');
});

// Rank & Leaderboard
Route::prefix('ranks')->name('ranks.')->group(function () {
    Route::get('/dashboard', [RankController::class, 'dashboard'])->name('dashboard');
    Route::get('/progress', [RankController::class, 'progress'])->name('progress');
    Route::get('/leaderboard', [RankController::class, 'leaderboard'])->name('leaderboard');
    Route::get('/widget-data', [RankController::class, 'widgetData'])->name('widget-data');
    Route::post('/request-promotion', [RankController::class, 'requestPromotion'])->name('request-promotion');
    Route::get('/id-card', [\App\Http\Controllers\User\IdCardController::class, 'member'])->name('id-card');
    Route::get('/id-card/photo', [\App\Http\Controllers\User\IdCardController::class, 'memberPhoto'])->name('id-card.photo');
    Route::post('/id-card/crop', [\App\Http\Controllers\User\IdCardController::class, 'memberCrop'])->middleware('throttle:60,1,web-id-card-crop')->name('id-card.crop');
});

// 🏆 ทำเนียบคนเก่ง — 50 อันดับแรกของแต่ละด้าน
Route::prefix('hall-of-fame')->name('hall-of-fame.')->group(function () {
    Route::get('/', [\App\Http\Controllers\User\HallOfFameController::class, 'index'])->name('index');
    Route::get('/{board}', [\App\Http\Controllers\User\HallOfFameController::class, 'show'])->name('show');
});

// Email Preferences
Route::prefix('email')->name('email.')->group(function () {
    Route::get('/preferences', [EmailPreferenceController::class, 'index'])->name('preferences');
    Route::put('/preferences', [EmailPreferenceController::class, 'update'])->name('preferences.update');
    Route::post('/preferences/disable-all', [EmailPreferenceController::class, 'disableAll'])->name('preferences.disable-all');
    Route::post('/preferences/enable-all', [EmailPreferenceController::class, 'enableAll'])->name('preferences.enable-all');
});

// 💼 บัตรแนะนำตัวอิเล็กทรอนิกส์ (นามบัตร + QR ต่อสายงาน) — ทำงานกับบัตรของตัวเองเท่านั้น
Route::prefix('business-card')->name('business-card.')->controller(\App\Http\Controllers\User\BusinessCardController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('/', 'update')->middleware('throttle:60,1')->name('update');
    Route::get('/photo', 'photo')->middleware('throttle:60,1')->name('photo');
    Route::post('/photo', 'uploadPhoto')->middleware('throttle:20,1')->name('photo.store');
    Route::delete('/photo', 'removePhoto')->middleware('throttle:20,1')->name('photo.destroy');
    Route::post('/preview', 'preview')->middleware('throttle:30,1')->name('preview');
    Route::post('/reset-link', 'resetLink')->middleware('throttle:10,1')->name('reset-link');
});

// MLM System (User)
Route::prefix('mlm')->name('mlm.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\User\MlmDashboardController::class, 'index'])->name('dashboard');
    Route::get('/genealogy', [\App\Http\Controllers\User\MlmDashboardController::class, 'genealogy'])->name('genealogy');
    Route::get('/commissions', [\App\Http\Controllers\User\MlmDashboardController::class, 'commissions'])->name('commissions');
    Route::get('/referral', [\App\Http\Controllers\User\MlmDashboardController::class, 'referral'])->name('referral');
    Route::get('/team', [\App\Http\Controllers\User\MlmDashboardController::class, 'team'])->name('team');

    // ผังผู้บริหาร (นักธุรกิจ — ค่าบริหารสายงานจาก GP 20 ชั้น) แยกจากผังผู้บริโภค (PV)
    Route::get('/management', [\App\Http\Controllers\User\MlmManagementController::class, 'index'])->name('management');
    Route::get('/management/level', [\App\Http\Controllers\User\MlmManagementController::class, 'level'])
        ->middleware('throttle:60,1')->name('management.level');
    Route::get('/management/search', [\App\Http\Controllers\User\MlmManagementController::class, 'search'])
        ->middleware('throttle:60,1')->name('management.search');
    Route::post('/management/upgrade', [\App\Http\Controllers\User\MlmManagementController::class, 'upgrade'])
        ->middleware('throttle:10,1')->name('management.upgrade');

    // API สำหรับดึงข้อมูลผังสายงาน (Binary/Unilevel Tree Data)
    Route::get('/genealogy-data', [\App\Http\Controllers\User\MlmDashboardController::class, 'genealogyData'])->name('genealogy-data');

    // หน้าแสดงตำแหน่ง Binary Tree
    Route::get('/binary-position', [\App\Http\Controllers\User\MlmDashboardController::class, 'binaryPositionPage'])->name('binary-position');

    // ผังผู้บริโภค (PV) — ข้อมูลคอลัมน์ไล่ชั้น / ค้นหา (อ่านอย่างเดียว เฉพาะสายของผู้ใช้ที่ล็อกอิน)
    Route::get('/consumer-tree/children', [\App\Http\Controllers\User\MemberTreeController::class, 'consumerChildren'])
        ->middleware('throttle:60,1')->name('consumer.children');
    Route::get('/consumer-tree/search', [\App\Http\Controllers\User\MemberTreeController::class, 'consumerSearch'])
        ->middleware('throttle:60,1')->name('consumer.search');
    // หน้าทีมของฉัน — เส้นทางสายงานของสมาชิกหนึ่งคนในสองผัง
    Route::get('/team/path/{code}', [\App\Http\Controllers\User\MemberTreeController::class, 'teamPath'])
        ->middleware('throttle:60,1')->where('code', '[A-Za-z0-9_-]{1,40}')->name('team.path');

    // API สำหรับ MLM Settings (Read-only)
    Route::get('/settings', [\App\Http\Controllers\User\MlmDashboardController::class, 'getSettings'])->name('settings');

    // API สำหรับ Commission Preview Calculator
    // ใช้ logic เดียวกับ Admin Calculator เพื่อความถูกต้อง
    Route::post('/preview-calculation', [\App\Http\Controllers\User\MlmDashboardController::class, 'previewCalculation'])->name('preview-calculation');

    // หน้าจำลองรายได้ทุกบทบาท และหน้าจำลองปันผลสายงาน — อัตราอ่านจากค่าตั้งจริง (IncomePlanRates)
    Route::get('/income-simulator', [\App\Http\Controllers\User\IncomePlanController::class, 'income'])->name('income-simulator');
    Route::get('/dividend-simulator', [\App\Http\Controllers\User\IncomePlanController::class, 'dividend'])->name('dividend-simulator');
    Route::get('/plan-team', [\App\Http\Controllers\User\IncomePlanController::class, 'team'])
        ->middleware('throttle:20,1')->name('plan-team');

    // หน้าจำลองแบบเดิม (คิดจากแผนที่เลิกใช้แล้ว) รวมเข้าหน้าจำลองรายได้หน้าเดียว — ลิงก์เก่าพาไปหน้าใหม่
    Route::redirect('/scenario-simulator', '/user/mlm/income-simulator');
    Route::redirect('/income-comparison', '/user/mlm/income-simulator');
});

// ===== Fortune Referral Commission (คอมมิชชั่นดูดวง) =====
Route::prefix('fortune-referral')->name('fortune-referral.')->group(function () {
    Route::get('/commissions', [\App\Http\Controllers\User\FortuneReferralDashboardController::class, 'commissions'])
        ->name('commissions');
    Route::get('/recruit', [\App\Http\Controllers\User\FortuneReferralDashboardController::class, 'recruit'])
        ->name('recruit');
    Route::get('/tree', [\App\Http\Controllers\User\FortuneReferralDashboardController::class, 'tree'])
        ->name('tree');
    Route::get('/tree-data', [\App\Http\Controllers\User\FortuneReferralDashboardController::class, 'getTreeData'])
        ->name('tree-data');
});

// หนังสือ "เส้นทางเศรษฐี" เลิกใช้แล้ว (เจ้าของสั่ง 2026-12-25) — ลิงก์เก่าที่เคยแชร์ไว้พาไปห้องเรียนแทน
Route::redirect('/wealth-guide', '/user/classroom');
Route::redirect('/wealth-guide-pro', '/user/classroom');

// Marketplace Affiliate System (User)
Route::prefix('marketplace')->name('marketplace.')->group(function () {
    Route::get('/products', [MarketplaceController::class, 'products'])->name('products');
});

// Product & Store Interactions (User)
Route::prefix('interactions')->name('interactions.')->group(function () {
    // รายการโปรด (Wishlist)

    // Product Interactions
    Route::post('/products/{product}/like', [\App\Http\Controllers\User\ProductInteractionController::class, 'toggleLike'])->name('products.like');
    Route::post('/products/{product}/favorite', [\App\Http\Controllers\User\ProductInteractionController::class, 'toggleFavorite'])->name('products.favorite');
    Route::put('/products/{product}/favorite', [\App\Http\Controllers\User\ProductInteractionController::class, 'updateFavorite'])->name('products.favorite.update');
    Route::get('/products/{product}/status', [\App\Http\Controllers\User\ProductInteractionController::class, 'getProductStatus'])->name('products.status');

    // Store Interactions
    Route::post('/stores/{store}/follow', [\App\Http\Controllers\User\ProductInteractionController::class, 'toggleFollow'])->name('stores.follow');
    Route::put('/stores/{store}/follow-settings', [\App\Http\Controllers\User\ProductInteractionController::class, 'updateFollowSettings'])->name('stores.follow.settings');
    Route::get('/stores/{store}/status', [\App\Http\Controllers\User\ProductInteractionController::class, 'getStoreStatus'])->name('stores.status');
});

// Two-Factor Authentication Management
Route::prefix('two-factor')->name('two-factor.')->group(function () {
    Route::get('/setup', [TwoFactorController::class, 'setup'])->name('setup');
    Route::post('/enable', [TwoFactorController::class, 'enable'])->middleware('throttle:10,1,2fa-manage')->name('enable');
    Route::post('/disable', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1,2fa-manage')->name('disable');
    Route::get('/verify', [TwoFactorController::class, 'verify'])->name('verify');
    // 🔒 (2026-10-29) เดิมไม่จำกัด: ขอ OTP วนได้ไม่จบ (ค่า SMS + โควต้า LINE push 300/เดือน) — ตัวนับใน OtpVerification ไม่เคยเกิน 1 เพราะลบแถวเก่าทุกครั้ง
    Route::post('/send-code', [TwoFactorController::class, 'sendCode'])->middleware(['throttle:3,1,2fa-send', 'throttle:10,60,2fa-send-hour'])->name('send-code');
    // 🔒 เดาได้ 5 ครั้ง/นาที (ใช้ถังเดียวกับรหัสกู้คืน) — เดิมเดารหัส 6 หลักได้ไม่จำกัด
    Route::post('/verify-code', [TwoFactorController::class, 'verifyCode'])->middleware('throttle:5,1,2fa-verify')->name('verify-code');
    Route::post('/verify-recovery-code', [TwoFactorController::class, 'verifyRecoveryCode'])->middleware('throttle:5,1,2fa-verify')->name('verify-recovery-code');
    Route::get('/recovery-codes', [TwoFactorController::class, 'showRecoveryCodes'])->name('recovery-codes');
    Route::post('/regenerate-recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->middleware('throttle:10,1,2fa-manage')->name('regenerate-recovery-codes');
    Route::delete('/trusted-devices/{fingerprint}', [TwoFactorController::class, 'removeTrustedDevice'])->name('remove-trusted-device');
    Route::delete('/trusted-devices', [TwoFactorController::class, 'removeAllTrustedDevices'])->name('remove-all-trusted-devices');

    // Google Authenticator routes
    Route::get('/generate-authenticator', [TwoFactorController::class, 'generateAuthenticatorSetup'])->middleware('throttle:10,1,2fa-setup')->name('generate-authenticator');
    Route::post('/verify-authenticator-setup', [TwoFactorController::class, 'verifyAuthenticatorSetup'])->middleware('throttle:10,1,2fa-setup')->name('verify-authenticator-setup');
});

// Redirect old user shop to main frontend shop
Route::get('shop', function () {
    return redirect('/shop');
});
Route::get('shop/{slug}', function ($slug) {
    return redirect('/shop/'.$slug);
});

// Ticket Support System (User)
Route::prefix('tickets')->name('tickets.')->group(function () {
    Route::get('/', [TicketController::class, 'index'])->name('index');
    Route::get('/create', [TicketController::class, 'create'])->name('create');
    // 🎫 (2026-10-06) ตั๋วใหม่ 1 ใบ = แจ้งเตือน + push ถึงทีมงานสูงสุด 50 คน → จำกัด 5 ใบ/10 นาทีต่อบัญชี (ถังแยกชื่อ ticket-store)
    Route::post('/', [TicketController::class, 'store'])->middleware('throttle:5,10,ticket-store')->name('store');
    Route::get('/{ticket}', [TicketController::class, 'show'])->name('show');
    // 🎫 (2026-10-29) ตอบกลับ 1 ครั้ง = แจ้งเตือนทีมงาน → จำกัด 10 ครั้ง/นาที
    Route::post('/{ticket}/reply', [TicketController::class, 'reply'])->middleware('throttle:10,1,ticket-reply')->name('reply');
    Route::post('/{ticket}/close', [TicketController::class, 'close'])->name('close');
});

// Recruit Page Management (User - เครื่องมือการตลาด)
Route::prefix('marketing')->name('marketing.')->group(function () {
    Route::prefix('recruit')->name('recruit.')->group(function () {
        Route::get('/', [\App\Http\Controllers\User\RecruitPageController::class, 'index'])->name('index');
        Route::put('/update', [\App\Http\Controllers\User\RecruitPageController::class, 'update'])->name('update');
        Route::get('/leads', [\App\Http\Controllers\User\RecruitPageController::class, 'leads'])->name('leads');
        Route::get('/analytics', [\App\Http\Controllers\User\RecruitPageController::class, 'analytics'])->name('analytics');
    });

    // คลังเอกสารและคลิป (2026-12-23) — ทุกไฟล์ตรวจสิทธิ์ใหม่ตอนโหลด
    Route::controller(\App\Http\Controllers\User\MarketingLibraryController::class)->prefix('library')->name('library.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{material}/cover', 'cover')->whereNumber('material')->middleware('throttle:240,1,marketing-cover')->name('cover');
        Route::get('/{material}/{key}', 'file')->whereNumber('material')->where('key', '[a-z0-9]{12}')->middleware('throttle:60,1,marketing-file')->name('file');
    });
});

// Team Transfer System (User - MLM)
Route::prefix('team-transfer')->name('team-transfer.')->group(function () {
    Route::get('/', [\App\Http\Controllers\User\TeamTransferController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\User\TeamTransferController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\User\TeamTransferController::class, 'store'])->name('store');
    Route::get('/{teamTransfer}', [\App\Http\Controllers\User\TeamTransferController::class, 'show'])->name('show');
    Route::post('/{teamTransfer}/pay', [\App\Http\Controllers\User\TeamTransferController::class, 'pay'])->name('pay');
    Route::post('/{teamTransfer}/cancel', [\App\Http\Controllers\User\TeamTransferController::class, 'cancel'])->name('cancel');

    // Approval routes (สำหรับแม่ทีมเก่า)
    Route::get('/approvals/list', [\App\Http\Controllers\User\TeamTransferController::class, 'approvals'])->name('approvals');
    Route::post('/{teamTransfer}/approve', [\App\Http\Controllers\User\TeamTransferController::class, 'approve'])->name('approve');
    Route::post('/{teamTransfer}/reject', [\App\Http\Controllers\User\TeamTransferController::class, 'reject'])->name('reject');
});

// ============================================
// Service Booking System Routes (User/Customer)
// ============================================

// Browse Services
Route::prefix('services')->name('services.')->group(function () {
    Route::get('/', [\App\Http\Controllers\User\ServiceBookingController::class, 'index'])->name('index');
    Route::get('/category/{category}', [\App\Http\Controllers\User\ServiceBookingController::class, 'category'])->name('category');
    // เรียกบริการตามอาชีพ (ค่าธรรมเนียมต่อบิล ค่างานตกลงกันเอง)
    Route::get('/category/{category}/hours', [\App\Http\Controllers\User\ServiceBookingController::class, 'callHours'])->middleware('throttle:60,1,web-service-hours')->name('call-hours');
    Route::post('/category/{category}/call', [\App\Http\Controllers\User\ServiceBookingController::class, 'storeCall'])->middleware('throttle:20,1,web-service-call')->name('call');
    Route::get('/{service}', [\App\Http\Controllers\User\ServiceBookingController::class, 'show'])->name('show');
    Route::get('/{service}/book', [\App\Http\Controllers\User\ServiceBookingController::class, 'book'])->name('book');
    Route::post('/{service}/book', [\App\Http\Controllers\User\ServiceBookingController::class, 'storeBooking'])->name('store-booking');
    Route::post('/calculate-price', [\App\Http\Controllers\User\ServiceBookingController::class, 'calculatePrice'])->name('calculate-price');
});

// My Bookings
Route::prefix('bookings')->name('bookings.')->group(function () {
    Route::get('/', [\App\Http\Controllers\User\ServiceBookingController::class, 'myBookings'])->name('index');
    Route::get('/{booking}', [\App\Http\Controllers\User\ServiceBookingController::class, 'showBooking'])->name('show');
    Route::get('/{booking}/track', [\App\Http\Controllers\User\ServiceBookingController::class, 'trackBooking'])->name('track');
    // ลูกค้าแชร์ตำแหน่งตัวเองจากหน้าติดตาม (หน้าส่งทุก ~30 วินาทีระหว่างเปิดแชร์)
    Route::post('/{booking}/location', [\App\Http\Controllers\User\ServiceBookingController::class, 'shareLocation'])->middleware('throttle:20,1')->name('location');
    Route::post('/{booking}/cancel', [\App\Http\Controllers\User\ServiceBookingController::class, 'cancelBooking'])->name('cancel');
    // ข้อตกลงราคา/เวลาหลังคุยกัน
    Route::post('/{booking}/agreement', [\App\Http\Controllers\User\ServiceBookingController::class, 'proposeAgreement'])->middleware('throttle:20,1,web-booking-agreement')->name('agreement');
    Route::post('/{booking}/agreement/respond', [\App\Http\Controllers\User\ServiceBookingController::class, 'respondAgreement'])->middleware('throttle:20,1,web-booking-agreement')->name('agreement.respond');
    // ค่างานที่จ่ายผ่านแพลตฟอร์ม (ทางเลือก)
    Route::post('/{booking}/payment', [\App\Http\Controllers\User\ServiceBookingController::class, 'payJob'])->middleware('throttle:10,1,web-booking-payment')->name('payment');
    Route::post('/{booking}/payment/confirm', [\App\Http\Controllers\User\ServiceBookingController::class, 'confirmJob'])->middleware('throttle:10,1,web-booking-payment')->name('payment.confirm');
    Route::post('/{booking}/payment/report', [\App\Http\Controllers\User\ServiceBookingController::class, 'reportJob'])->middleware('throttle:10,1,web-booking-payment')->name('payment.report');
});

// Service Reviews (User's reviews)
Route::prefix('service-reviews')->name('service-reviews.')->group(function () {
    Route::get('/', [\App\Http\Controllers\User\ServiceBookingController::class, 'myReviews'])->name('index');
    Route::post('/{booking}', [\App\Http\Controllers\User\ServiceBookingController::class, 'storeReview'])->name('store');
    Route::get('/{review}/edit', [\App\Http\Controllers\User\ServiceBookingController::class, 'editReview'])->name('edit');
    Route::put('/{review}', [\App\Http\Controllers\User\ServiceBookingController::class, 'updateReview'])->name('update');
    Route::delete('/{review}', [\App\Http\Controllers\User\ServiceBookingController::class, 'deleteReview'])->name('destroy');
});

// ============================================
// Video Coins Routes (ระบบ Video Coins)
// ============================================
Route::prefix('video-coins')->name('video-coins.')->group(function () {
    // หน้าหลัก - แสดงยอด coins และสถิติ
    Route::get('/', [\App\Http\Controllers\User\VideoCoinController::class, 'index'])->name('index');

    // AJAX: ดึงยอด coins สำหรับ topbar
    Route::get('/balance-ajax', [\App\Http\Controllers\User\VideoCoinController::class, 'getBalanceAjax'])->name('balance-ajax');

    // ประวัติธุรกรรม
    Route::get('/transactions', [\App\Http\Controllers\User\VideoCoinController::class, 'transactions'])->name('transactions');

    // แลก coins เป็นเงิน
    Route::get('/exchange', [\App\Http\Controllers\User\VideoCoinController::class, 'exchange'])->name('exchange');
    Route::post('/exchange', [\App\Http\Controllers\User\VideoCoinController::class, 'submitExchange'])->name('exchange.submit');
});

// ============================================
// 🚩 (2026-12-19) บล็อก / รายงาน ข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์) — JSON ของคอมโพเนนต์ <x-moderation.party-actions>
// ============================================
Route::prefix('moderation')->name('moderation.')->group(function () {
    Route::get('/', [\App\Http\Controllers\User\ModerationController::class, 'index'])->name('index');

    Route::controller(\App\Http\Controllers\Moderation\PartyActionController::class)->group(function () {
        Route::get('/categories/{role}', 'categories')->where('role', 'buyer|store|rider|provider')->name('categories');
        Route::get('/reputation/{role}/{userId}', 'reputation')->where('role', 'buyer|store|rider|provider')->whereNumber('userId')->name('reputation');
        Route::get('/parties/{source}/{id}', 'parties')->where('source', 'shop|fresh-market|rider-job|service')->whereNumber('id')->name('parties');
        Route::get('/reports', 'myReports')->name('reports.index');
        Route::post('/reports', 'storeReport')->middleware('throttle:10,1,web-moderation-report')->name('reports.store');
        Route::get('/blocks', 'myBlocks')->name('blocks.index');
        Route::post('/blocks', 'storeBlock')->middleware('throttle:30,1,web-moderation-block')->name('blocks.store');
        Route::delete('/blocks', 'destroyBlock')->middleware('throttle:30,1,web-moderation-unblock')->name('blocks.destroy');
    });
});

// ============================================
// ไรเดอร์ย้ายไปแผงของตัวเองที่ /rider แล้ว (routes/rider.php · ชื่อ route เดิม user.rider.*)
// ลิงก์เก่า /user/rider/* จากแอป ข้อความแชท และบุ๊กมาร์ก พาไปหน้าเดียวกันในแผงใหม่ (307 = ฟอร์มที่เปิดค้างไว้ยังส่งได้)
// ============================================
Route::any('/rider/{path?}', function (\Illuminate\Http\Request $request, string $path = '') {
    $query = $request->getQueryString();

    return redirect()->to(url('/rider'.($path !== '' ? '/'.$path : '')).($query ? '?'.$query : ''), $request->isMethodSafe() ? 302 : 307);
})->where('path', '.*')->name('rider-moved');

// ========================================
// STORE RATING - ให้คะแนนร้านค้า
// ========================================
Route::prefix('store-rating')->name('store-rating.')->group(function () {
    // ให้คะแนนร้านค้า
    Route::post('/{store}', [\App\Http\Controllers\User\StoreRatingController::class, 'store'])->middleware('throttle:20,1,web-store-rating')->name('store');

    // ลบคะแนน
    Route::delete('/{rating}', [\App\Http\Controllers\User\StoreRatingController::class, 'destroy'])->name('destroy');

    // กด helpful
    Route::post('/{rating}/helpful', [\App\Http\Controllers\User\StoreRatingController::class, 'markHelpful'])->name('helpful');
});

// ========================================
// 🎓 ห้องเรียน (2026-10-13) — อบรมผู้ขาย/ไรเดอร์/ผู้ซื้อ → ป้าย "ผ่านการอบรม" (user.classroom.*)
// ========================================
require __DIR__.'/user_classroom.php';

// ============================================
// 💛 (2026-12-20) ไรเดอร์คนโปรดของลูกค้า + ตัวเลือกล็อกไรเดอร์ตอนสั่ง (JSON ของหน้าเว็บ — รูปแบบเดียวกับแอป)
// ============================================
Route::prefix('favorite-riders')->name('favorite-riders.')->controller(\App\Http\Controllers\Rider\CustomerFavoriteRiderController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/data', 'list')->middleware('throttle:60,1,web-favorite-riders-data')->name('data');
    Route::get('/lock-options', 'lockOptions')->middleware('throttle:60,1,web-favorite-riders-lock')->name('lock-options');
    Route::post('/{riderId}', 'toggle')->whereNumber('riderId')->middleware('throttle:30,1,web-favorite-riders-toggle')->name('toggle');
});
