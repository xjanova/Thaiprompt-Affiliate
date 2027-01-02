<?php

// 🩹 (2026-05-08) ลบ — class ไม่มีใน codebase ทำให้ artisan route:list crash
//   ส่งผลให้ webhook line/fortune 500 (Laravel boot fail) → LINE ดูดวงไม่ได้
// use App\Http\Controllers\Admin\AdvancedAnalyticsController;
// use App\Http\Controllers\Admin\AdvancedNLPController;
use App\Http\Controllers\Admin\AiApiKeyController;
use App\Http\Controllers\Admin\AiBotController;
use App\Http\Controllers\Admin\AiGenAdminController;
use App\Http\Controllers\Admin\AiMonitoringController;
use App\Http\Controllers\Admin\AiProviderManagementController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AntiAbuseController;
use App\Http\Controllers\Admin\CacheSettingsController;
use App\Http\Controllers\Admin\CashbackSettingController;
use App\Http\Controllers\Admin\CloudflareController;
use App\Http\Controllers\Admin\CryptoManagementController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DebtController;
use App\Http\Controllers\Admin\Dev\DevReleaseController;
use App\Http\Controllers\Admin\ECommerceController;
use App\Http\Controllers\Admin\EmailController;
use App\Http\Controllers\Admin\FacebookOAuthController;
use App\Http\Controllers\Admin\FeaturedStoreController;
use App\Http\Controllers\Admin\FloatingToolsController;
use App\Http\Controllers\Admin\FortuneAdminQAController;
use App\Http\Controllers\Admin\FortuneAstrologyController;
use App\Http\Controllers\Admin\FortuneBanController;
use App\Http\Controllers\Admin\FortuneBannerController;
use App\Http\Controllers\Admin\FortuneBillingController;
use App\Http\Controllers\Admin\FortuneBillsController;
use App\Http\Controllers\Admin\FortuneCategoriesController;
use App\Http\Controllers\Admin\FortuneCelticCrossController;
use App\Http\Controllers\Admin\FortuneChannelController;
use App\Http\Controllers\Admin\FortuneCommentLinkBlockController;
use App\Http\Controllers\Admin\FortuneCommissionController;
use App\Http\Controllers\Admin\FortuneConsentController;
use App\Http\Controllers\Admin\FortuneDebugToolsController;
use App\Http\Controllers\Admin\FortuneHoroscopeController;
use App\Http\Controllers\Admin\FortuneInviteMessageController;
use App\Http\Controllers\Admin\FortuneKnowledgeController;
use App\Http\Controllers\Admin\FortuneMarketingController;
use App\Http\Controllers\Admin\FortuneMysticController;
use App\Http\Controllers\Admin\FortunePersonasController;
use App\Http\Controllers\Admin\FortuneReadingsController;
use App\Http\Controllers\Admin\FortuneResponseTemplatesController;
use App\Http\Controllers\Admin\FortuneRichMenuDeployController;
use App\Http\Controllers\Admin\FortuneRichMenuEditorController;
use App\Http\Controllers\Admin\FortuneSavedQuestionsController;
use App\Http\Controllers\Admin\FortuneSettingsController;
use App\Http\Controllers\Admin\FortuneSlipLogController;
use App\Http\Controllers\Admin\FortuneTakeoverController;
use App\Http\Controllers\Admin\FortuneUserCreditController;
use App\Http\Controllers\Admin\FortuneUsersController;
use App\Http\Controllers\Admin\FortuneVoiceController;
use App\Http\Controllers\Admin\FortuneVoiceDiagnosticController;
use App\Http\Controllers\Admin\FortuneVoicePresetController;
use App\Http\Controllers\Admin\FortuneVoiceStorageController;
use App\Http\Controllers\Admin\FortuneWebFunnelController;
use App\Http\Controllers\Admin\FreshMarketController;
use App\Http\Controllers\Admin\GoogleOAuthController;
use App\Http\Controllers\Admin\GpsMonitoringController;
use App\Http\Controllers\Admin\HDWalletManagementController;
use App\Http\Controllers\Admin\HeaderSettingsController;
use App\Http\Controllers\Admin\HoroscopeAnalyticsController;
use App\Http\Controllers\Admin\HoroscopeDailyPredictionController;
use App\Http\Controllers\Admin\HoroscopeDreamManagementController;
use App\Http\Controllers\Admin\HoroscopePublicSettingsController;
use App\Http\Controllers\Admin\HotelBookingManagementController;
use App\Http\Controllers\Admin\HotelFacilityController;
use App\Http\Controllers\Admin\HotelManagementController;
use App\Http\Controllers\Admin\HotelOwnerController;
use App\Http\Controllers\Admin\HotelReviewManagementController;
use App\Http\Controllers\Admin\HotelSpecialOfferController;
use App\Http\Controllers\Admin\IconController;
use App\Http\Controllers\Admin\IdCardController;
use App\Http\Controllers\Admin\KeywordActivityLogController;
use App\Http\Controllers\Admin\KnowledgeBaseController;
use App\Http\Controllers\Admin\KycController;
use App\Http\Controllers\Admin\LazadaImportController;
use App\Http\Controllers\Admin\LineBotAiController;
use App\Http\Controllers\Admin\LineBotKeywordAnalyticsController;
use App\Http\Controllers\Admin\LineBotKeywordController;
use App\Http\Controllers\Admin\LineBroadcastController;
use App\Http\Controllers\Admin\LineConnectionsController;
use App\Http\Controllers\Admin\LineMessageAnalyticsController;
use App\Http\Controllers\Admin\LineOaController;
use App\Http\Controllers\Admin\LineRecruitmentController;
use App\Http\Controllers\Admin\LineRichMenuController;
use App\Http\Controllers\Admin\MarketplaceAccountController;
use App\Http\Controllers\Admin\MarketplaceCommissionController;
use App\Http\Controllers\Admin\MarketplaceOrderController;
use App\Http\Controllers\Admin\MarketplaceProductController;
use App\Http\Controllers\Admin\MlmCommissionController;
use App\Http\Controllers\Admin\MlmGlobalSettingController;
use App\Http\Controllers\Admin\MlmMemberController;
use App\Http\Controllers\Admin\MlmPlanController;
use App\Http\Controllers\Admin\MlmProductPvController;
use App\Http\Controllers\Admin\MlmProspectController;
use App\Http\Controllers\Admin\MlmReportController;
use App\Http\Controllers\Admin\MobileAppController;
use App\Http\Controllers\Admin\MobilePairController;
use App\Http\Controllers\Admin\NFCCardController;
use App\Http\Controllers\Admin\NFCReaderController;
use App\Http\Controllers\Admin\NFCTransactionController;
use App\Http\Controllers\Admin\NotificationManagementController;
use App\Http\Controllers\Admin\NotificationTemplateController;
use App\Http\Controllers\Admin\OfficialShopAdminController;
use App\Http\Controllers\Admin\OfficialShopSelectionController;
use App\Http\Controllers\Admin\OtpSettingsController;
use App\Http\Controllers\Admin\PageViewAnalyticsController;
use App\Http\Controllers\Admin\PaymentBankAccountController;
use App\Http\Controllers\Admin\PaymentGatewayController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\PlatformRevenueController;
use App\Http\Controllers\Admin\RankBonusPayoutController;
use App\Http\Controllers\Admin\RankController;
use App\Http\Controllers\Admin\RecruitTemplateController;
use App\Http\Controllers\Admin\RiderController;
use App\Http\Controllers\Admin\RiderJobController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\RoomTypeManagementController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SeoController;
use App\Http\Controllers\Admin\ServiceBookingController;
use App\Http\Controllers\Admin\ServiceCategoryController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\ServiceProviderController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SiteSettingsController;
use App\Http\Controllers\Admin\SloganController;
use App\Http\Controllers\Admin\SmsCheckerAdminController;
use App\Http\Controllers\Admin\StorefrontSettingsController;
use App\Http\Controllers\Admin\TarotManagementController;
use App\Http\Controllers\Admin\TeamTransferController;
use App\Http\Controllers\Admin\ThaipromptRichMenuController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\TokenManagementController;
use App\Http\Controllers\Admin\TPIXController;
use App\Http\Controllers\Admin\TpixDeploymentController;
use App\Http\Controllers\Admin\TwoFactorSettingsController;
use App\Http\Controllers\Admin\UnifiedReportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserGuideController;
use App\Http\Controllers\Admin\VendorStoreController;
use App\Http\Controllers\Admin\VideoRewardAdminController;
use App\Http\Controllers\Admin\WalletController;
use App\Http\Controllers\Admin\WalletSettingsController;
use App\Http\Controllers\Admin\WithdrawalController;
use App\Http\Controllers\NotificationController;
use App\Http\Middleware\DevMode;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/

// Redirect /admin to /admin/dashboard
// ⚠️ ปลายทางของ Route::redirect เป็น path จาก root ไม่ต่อ prefix 'admin' ให้
//    เดิมเขียน '/dashboard' → เด้งไป /dashboard ที่ไม่มีจริง = 404 หลังล็อกอิน
//    (แอดมินเปิด /admin → ไปล็อกอิน → intended() พากลับ /admin → /dashboard 404)
Route::redirect('/', '/admin/dashboard');

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

// ─────────────────────────────────────────────────────────────
// Admin Mobile App Pairing (QR-based device pairing)
// ─────────────────────────────────────────────────────────────
Route::prefix('mobile-pair')->name('mobile-pair.')->group(function () {
    Route::get('/', [MobilePairController::class, 'index'])->name('index');
    Route::post('/init', [MobilePairController::class, 'init'])->name('init');
    Route::get('/status', [MobilePairController::class, 'status'])->name('status');
    Route::post('/cancel', [MobilePairController::class, 'cancel'])->name('cancel');
    // เครื่องที่จับคู่แล้ว (ทุกแอดมิน) + ถอดเครื่อง (ของตัวเอง / super admin ถอดได้ทุกเครื่อง)
    Route::get('/devices', [MobilePairController::class, 'devices'])->name('devices');
    Route::post('/devices/{tokenId}/revoke', [MobilePairController::class, 'revokeDevice'])
        ->whereNumber('tokenId')->name('devices.revoke');
});

// System Analytics
Route::prefix('analytics')->name('analytics.')->group(function () {
    Route::get('/', [AnalyticsController::class, 'index'])->name('index');
    Route::get('/realtime', [AnalyticsController::class, 'realtime'])->name('realtime');
    Route::get('/historical', [AnalyticsController::class, 'historical'])->name('historical');
    Route::get('/performance', [AnalyticsController::class, 'performance'])->name('performance');
    Route::get('/database', [AnalyticsController::class, 'database'])->name('database');
    Route::get('/cache', [AnalyticsController::class, 'cache'])->name('cache');
    Route::get('/traffic', [AnalyticsController::class, 'traffic'])->name('traffic');
    Route::get('/business', [AnalyticsController::class, 'business'])->name('business');
    Route::get('/security', [AnalyticsController::class, 'security'])->name('security');
    Route::get('/capacity', [AnalyticsController::class, 'capacity'])->name('capacity');
    Route::get('/export', [AnalyticsController::class, 'export'])->name('export');
    Route::post('/collect', [AnalyticsController::class, 'collect'])->name('collect');

    // Page Views Analytics - สถิติการเข้าชมหน้าเว็บ
    Route::prefix('page-views')->name('page-views.')->group(function () {
        Route::get('/', [PageViewAnalyticsController::class, 'index'])->name('index');
        Route::get('/realtime', [PageViewAnalyticsController::class, 'realtime'])->name('realtime');
        Route::get('/realtime-data', [PageViewAnalyticsController::class, 'realtimeData'])->name('realtime-data');
        Route::get('/pages', [PageViewAnalyticsController::class, 'pages'])->name('pages');
        Route::get('/sources', [PageViewAnalyticsController::class, 'sources'])->name('sources');
        Route::get('/devices', [PageViewAnalyticsController::class, 'devices'])->name('devices');
        Route::get('/export', [PageViewAnalyticsController::class, 'export'])->name('export');
        Route::get('/chart-data', [PageViewAnalyticsController::class, 'chartData'])->name('chart-data');
    });
});

// Unified Reports Center - ศูนย์รายงานรวม
Route::prefix('unified-reports')->name('unified-reports.')->group(function () {
    Route::get('/', [UnifiedReportController::class, 'index'])->name('index');

    // รายงานภาพรวมผู้บริหาร (Executive Summary)
    Route::get('/executive', [UnifiedReportController::class, 'executive'])->name('executive');

    // Business Intelligence Dashboard
    Route::get('/business-intelligence', [UnifiedReportController::class, 'businessIntelligence'])->name('business-intelligence');

    // รายงานแต่ละระบบ
    Route::get('/mlm', [UnifiedReportController::class, 'mlm'])->name('mlm');
    Route::get('/ecommerce', [UnifiedReportController::class, 'ecommerce'])->name('ecommerce');
    Route::get('/finance', [UnifiedReportController::class, 'finance'])->name('finance');
    Route::get('/ai-bot', [UnifiedReportController::class, 'aiBot'])->name('ai_bot');
    Route::get('/hotel', [UnifiedReportController::class, 'hotel'])->name('hotel');
    Route::get('/pos', [UnifiedReportController::class, 'pos'])->name('pos');
    Route::get('/crypto', [UnifiedReportController::class, 'crypto'])->name('crypto');
    Route::get('/hrm', [UnifiedReportController::class, 'hrm'])->name('hrm');
    Route::get('/learning', [UnifiedReportController::class, 'learning'])->name('learning');

    // API สำหรับแนวโน้มและการเปรียบเทียบ
    Route::get('/trends', [UnifiedReportController::class, 'trends'])->name('trends');
    Route::get('/compare', [UnifiedReportController::class, 'compare'])->name('compare');

    // Export รายงาน
    Route::get('/export/{type?}', [UnifiedReportController::class, 'export'])->name('export');
    Route::get('/export-csv/{type?}', [UnifiedReportController::class, 'exportCsv'])->name('export-csv');
});

// CSRF Token Refresh (for long-running forms)
Route::get('/csrf-token', function () {
    return response()->json(['token' => csrf_token()]);
})->name('csrf-token');

// User Management
// ทางลัดในเมนู (ต้องมาก่อน resource กันชนกับ users/{user})
Route::get('users/staff', [UserController::class, 'staff'])->name('users.staff');
Route::get('users/review', [UserController::class, 'review'])->name('users.review');
Route::resource('users', UserController::class);
Route::get('users/{user}/permissions', [UserController::class, 'permissions'])->name('users.permissions');
Route::put('users/{user}/permissions', [UserController::class, 'updatePermissions'])->name('users.permissions.update');
Route::get('users/{user}/dashboard', [UserController::class, 'viewDashboard'])->name('users.dashboard');
Route::post('users/{user}/generate-member-number', [UserController::class, 'generateMemberNumber'])->name('users.generate-member-number');
// 🔒 (2026-09-25) ระงับ/ยกเลิกระงับบัญชี (users.blocked_at) — ใช้แทนการลบเมื่อต้องการหยุดการใช้งาน
Route::post('users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
Route::post('users/{user}/unsuspend', [UserController::class, 'unsuspend'])->name('users.unsuspend');

// 🏪 (2026-09-25) คำขอเปิดร้านค้าจากสมาชิกทั่วไป (SELLER-07) — อนุมัติแล้วผู้ใช้กลายเป็น seller
Route::prefix('seller-applications')->name('seller-applications.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\SellerApplicationController::class, 'index'])->name('index');
    // โหมดอนุมัติ: อัตโนมัติ / รอแอดมิน (ต้องมาก่อน /{store}/... กันชนกับ route ที่มีพารามิเตอร์)
    Route::post('/settings', [\App\Http\Controllers\Admin\SellerApplicationController::class, 'updateSettings'])->name('settings');
    Route::post('/{store}/approve', [\App\Http\Controllers\Admin\SellerApplicationController::class, 'approve'])->name('approve');
    Route::post('/{store}/reject', [\App\Http\Controllers\Admin\SellerApplicationController::class, 'reject'])->name('reject');
});

// Role Management
Route::resource('roles', RoleController::class);
Route::get('roles/{role}/permissions', [RoleController::class, 'permissions'])->name('roles.permissions');
Route::put('roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->name('roles.permissions.update');

// KYC Verification Management
Route::prefix('kyc')->name('kyc.')->group(function () {
    Route::get('/', [KycController::class, 'index'])->name('index');
    // 🪪 (2026-12-25) สวิตช์เปิดปิดการยืนยันตัวตนด้วย AI ในแอป
    Route::put('/ekyc-switch', [KycController::class, 'updateEkyc'])->middleware('throttle:20,1,admin-kyc-ekyc-switch')->name('ekyc-switch');
    Route::get('/{kycVerification}', [KycController::class, 'show'])->name('show');
    // 🪪 (2026-10-04) AI eKYC: รูปบัตร/ใบหน้า (ถอดรหัส · บันทึกการเปิดดู PDPA) + ขอให้ถ่ายใหม่
    // 🔒 (2026-10-29) + id_card/selfie = รูปของคำขอแบบเดิม (อัปโหลดเอง) ที่ย้ายออกจาก public disk แล้ว
    Route::get('/{kycVerification}/image/{kind}', [KycController::class, 'image'])
        ->whereIn('kind', ['card', 'card_face', 'best_frame', 'id_card', 'selfie'])
        ->middleware('throttle:120,1,admin-kyc-image')
        ->name('image');
    Route::post('/{kycVerification}/request-retake', [KycController::class, 'requestRetake'])->name('request-retake');
    Route::post('/{kycVerification}/approve', [KycController::class, 'approve'])->name('approve');
    Route::post('/{kycVerification}/reject', [KycController::class, 'reject'])->name('reject');
    Route::delete('/{kycVerification}', [KycController::class, 'destroy'])->name('destroy');
});

// Settings
Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
Route::post('settings/branding', [SettingsController::class, 'updateBranding'])->name('settings.branding');

// Profile (V3)
Route::get('profile', [SettingsController::class, 'profile'])->name('profile.index');
Route::post('profile/update', [SettingsController::class, 'updateProfile'])->name('profile.update');
Route::post('profile/change-password', [SettingsController::class, 'changePassword'])->name('profile.change-password');

// User Guide (V3)
Route::get('user-guide', [UserGuideController::class, 'index'])->name('user-guide.index');

// Cache Settings (V3) - ระบบจัดการแคช
Route::prefix('cache')->name('cache.')->group(function () {
    Route::get('/', [CacheSettingsController::class, 'index'])->name('index');
    Route::get('/status', [CacheSettingsController::class, 'getDriversStatus'])->name('status');
    Route::get('/stats', [CacheSettingsController::class, 'getStats'])->name('stats');
    Route::post('/test', [CacheSettingsController::class, 'testConnection'])->name('test');
    Route::post('/clear', [CacheSettingsController::class, 'clearCache'])->name('clear');
    Route::post('/clear-specific', [CacheSettingsController::class, 'clearSpecific'])->name('clear-specific');
    Route::post('/change-driver', [CacheSettingsController::class, 'changeDriver'])->name('change-driver');
    Route::post('/optimize', [CacheSettingsController::class, 'optimize'])->name('optimize');
    Route::get('/installation-guide', [CacheSettingsController::class, 'getInstallationGuide'])->name('installation-guide');
    Route::get('/guide', [CacheSettingsController::class, 'getInstallationGuide'])->name('guide'); // Alias สำหรับ installation-guide
});

// Site Settings (โลโก้, Favicon, ชื่อเว็บไซต์, SEO, Social Media)
Route::prefix('site-settings')->name('site-settings.')->group(function () {
    Route::get('/', [SiteSettingsController::class, 'index'])->name('index');
    Route::put('/', [SiteSettingsController::class, 'update'])->name('update');
    Route::delete('/logo', [SiteSettingsController::class, 'deleteLogo'])->name('logo.delete');
});

// Header Settings
Route::prefix('header-settings')->name('header-settings.')->group(function () {
    Route::get('/', [HeaderSettingsController::class, 'index'])->name('index');
    Route::put('/', [HeaderSettingsController::class, 'update'])->name('update');
});

// Security Management
Route::prefix('security')->name('security.')->group(function () {
    Route::get('/', [SecurityController::class, 'index'])->name('index');
    Route::get('/analytics', [SecurityController::class, 'analytics'])->name('analytics');
    Route::get('/analytics/data', [SecurityController::class, 'getAnalyticsData'])->name('analytics.data');
    Route::put('/turnstile', [SecurityController::class, 'updateTurnstile'])->name('turnstile.update');
    Route::put('/rate-limiting', [SecurityController::class, 'updateRateLimiting'])->name('rate-limiting.update');
    Route::put('/auto-ban', [SecurityController::class, 'updateAutoBan'])->name('auto-ban.update');
    Route::post('/ip/block', [SecurityController::class, 'blockIp'])->name('ip.block');
    Route::delete('/ip/{id}', [SecurityController::class, 'unblockIp'])->name('ip.unblock');
    Route::get('/export/logs', [SecurityController::class, 'exportLogs'])->name('export.logs');
    Route::get('/export/analytics', [SecurityController::class, 'exportAnalytics'])->name('export.analytics');

    // Threat Intelligence
    Route::get('/threat-intelligence', [SecurityController::class, 'threatIntelligence'])->name('threat-intelligence');
    Route::post('/threat-intelligence/update', [SecurityController::class, 'updateThreatIntelligence'])->name('threat-intelligence.update');
    Route::get('/threat-intelligence/progress', [SecurityController::class, 'getThreatUpdateProgress'])->name('threat-intelligence.progress');
    Route::post('/threat-intelligence/check', [SecurityController::class, 'checkIpThreat'])->name('threat-intelligence.check');
    Route::put('/threat-intelligence/settings', [SecurityController::class, 'updateThreatSettings'])->name('threat-intelligence.settings');
});

// SEO Management
// ⚠️ ต้องประกาศ route ย่อยก่อน resource มิฉะนั้น /seo/settings และ /seo/analysis
// จะถูก match กับ /seo/{seo} (show) แล้ว model-bind คำว่า "settings" เป็น SeoMeta -> 404
Route::get('seo/settings', [SeoController::class, 'settings'])->name('seo.settings');
Route::put('seo/settings', [SeoController::class, 'updateSettings'])->name('seo.settings.update');
Route::get('seo/analysis', [SeoController::class, 'analysis'])->name('seo.analysis');
Route::resource('seo', SeoController::class)->except(['show']); // ไม่มี show() ใน controller

// Wallet Management
Route::prefix('wallet')->name('wallet.')->group(function () {
    // Admin's own wallet
    Route::get('/', [WalletController::class, 'index'])->name('index');
    Route::get('/transactions', [WalletController::class, 'transactions'])->name('transactions');
    Route::get('/logs', [WalletController::class, 'logs'])->name('logs');
    Route::get('/settings', [WalletController::class, 'settings'])->name('settings');
    Route::post('/set-pin', [WalletController::class, 'setPin'])->name('set-pin');
    Route::post('/deposit', [WalletController::class, 'deposit'])->name('deposit');
    Route::post('/transfer', [WalletController::class, 'transfer'])->name('transfer');
    Route::post('/lock', [WalletController::class, 'lock'])->name('lock');
    Route::post('/unlock', [WalletController::class, 'unlock'])->name('unlock');

    // Manage all wallets (Admin only)
    Route::get('/all', [WalletController::class, 'allWallets'])->name('all');
    Route::get('/all-transactions', [WalletController::class, 'allTransactions'])->name('all-transactions');
    Route::get('/all-logs', [WalletController::class, 'allLogs'])->name('all-logs');
    Route::get('/wallets-dropdown', [WalletController::class, 'getWalletsDropdown'])->name('wallets-dropdown');
    Route::get('/export-transactions', [WalletController::class, 'exportTransactions'])->name('export-transactions');
    Route::post('/admin-transfer', [WalletController::class, 'adminTransfer'])->name('admin-transfer');
    // ประวัติการปรับยอดโดยแอดมิน (audit trail) — ต้องอยู่ก่อน /{id}/show
    Route::get('/adjustments', [WalletController::class, 'adjustments'])->name('adjustments');
    // ทุกเรื่องเงินของสมาชิกหนึ่งคน (รวมบัญชีที่ลบแล้ว)
    Route::get('/member/{userId}', [WalletController::class, 'member'])->whereNumber('userId')->name('member');
    Route::get('/{id}/show', [WalletController::class, 'showWallet'])->name('show');
    Route::post('/{id}/adjust-balance', [WalletController::class, 'adjustBalance'])->name('adjust-balance');
    Route::post('/{id}/refund', [WalletController::class, 'refund'])->name('refund');
    Route::post('/{id}/rollback-transaction', [WalletController::class, 'rollbackTransaction'])->name('rollback-transaction');
    Route::post('/{id}/lock', [WalletController::class, 'lockUserWallet'])->name('lock-user');
    Route::post('/{id}/unlock', [WalletController::class, 'unlockUserWallet'])->name('unlock-user');
    Route::post('/{id}/suspend', [WalletController::class, 'suspendUserWallet'])->name('suspend-user');
    Route::post('/{id}/unsuspend', [WalletController::class, 'unsuspendUserWallet'])->name('unsuspend-user');
    Route::post('/{id}/reset-pin', [WalletController::class, 'resetUserPin'])->name('reset-pin');
});

// Withdrawal Management (Admin)
Route::prefix('withdrawals')->name('withdrawals.')->group(function () {
    Route::get('/', [WithdrawalController::class, 'index'])->name('index');
    Route::get('/pending', [WithdrawalController::class, 'pending'])->name('pending');
    Route::get('/{withdrawal}', [WithdrawalController::class, 'show'])->name('show');
    Route::post('/{withdrawal}/approve', [WithdrawalController::class, 'approve'])->name('approve');
    Route::post('/{withdrawal}/reject', [WithdrawalController::class, 'reject'])->name('reject');
    Route::post('/{withdrawal}/complete', [WithdrawalController::class, 'complete'])->name('complete');
    Route::post('/batch-approve', [WithdrawalController::class, 'batchApprove'])->name('batch-approve');
    // 🏦 (2026-12-21) โอนผ่าน SCB API
    Route::post('/{withdrawal}/bank-payout', [WithdrawalController::class, 'bankPayout'])
        ->whereNumber('withdrawal')
        ->middleware('throttle:20,1')
        ->name('bank-payout');
    Route::post('/{withdrawal}/bank-payout/{payout}/reconcile', [WithdrawalController::class, 'bankPayoutReconcile'])
        ->whereNumber(['withdrawal', 'payout'])
        ->middleware('throttle:30,1')
        ->name('bank-payout.reconcile');
    Route::post('/{withdrawal}/bank-payout/{payout}/resolve', [WithdrawalController::class, 'bankPayoutResolve'])
        ->whereNumber(['withdrawal', 'payout'])
        ->name('bank-payout.resolve');
});

// 🏦 (2027-01-02) โอนเงินถอนเป็นรอบด้วยไฟล์ SCB Business Anywhere (สิทธิ์ approve_withdrawals ตรวจใน controller)
Route::prefix('withdrawal-batches')->name('withdrawal-batches.')->controller(\App\Http\Controllers\Admin\WithdrawalPayoutBatchController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
    Route::get('/extension', 'extension')->name('extension');
    Route::get('/{batch}', 'show')->whereNumber('batch')->name('show');
    // POST เพราะการดาวน์โหลดเปลี่ยนสถานะรอบ (หลังจากนี้ยกเลิกทั้งรอบไม่ได้)
    Route::post('/{batch}/download', 'download')->whereNumber('batch')->middleware('throttle:30,1')->name('download');
    Route::post('/{batch}/results', 'results')->whereNumber('batch')->name('results');
    Route::post('/{batch}/cancel', 'cancel')->whereNumber('batch')->name('cancel');
});

// 💸 (2026-12-25) คำขอถอนรายได้ของเจ้าของบอท — โอนแล้ว/ยกเลิก (สิทธิ์ approve_withdrawals ตรวจใน controller)
Route::prefix('owner-payouts')->name('owner-payouts.')->controller(\App\Http\Controllers\Admin\OwnerPayoutController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/{payout}/paid', 'paid')->whereNumber('payout')->name('paid');
    Route::post('/{payout}/cancel', 'cancel')->whereNumber('payout')->name('cancel');
});

// 🏦 (2026-12-21) ตั้งค่าโอนเงินถอนผ่าน SCB API (สิทธิ์ manage_payment_gateways)
Route::prefix('bank-payout')->name('bank-payout.')->controller(\App\Http\Controllers\Admin\BankPayoutSettingsController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'update')->name('update');
    Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
});

// 🧾 สลิปเติมเงินรอตรวจ (2026-12-21) — บิลโอนธนาคาร + แนบสลิป ที่ SlipOK ตัดสินเองไม่ได้
Route::prefix('wallet-topup-slips')->name('wallet-topup-slips.')->controller(\App\Http\Controllers\Admin\WalletTopupSlipController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{id}/slip/{no?}', 'slip')->whereNumber('id')->whereNumber('no')->name('slip');
    Route::post('/{id}/approve', 'approve')->whereNumber('id')->name('approve');
    Route::post('/{id}/reject', 'reject')->whereNumber('id')->name('reject');
    Route::post('/{id}/recheck', 'recheck')->whereNumber('id')->middleware('throttle:20,1')->name('recheck');
    Route::post('/{id}/resolve-overpay', 'resolveOverpay')->whereNumber('id')->name('resolve-overpay');
});

// 🏦 (2026-12-21) คิวยืนยันบัญชีรับเงิน — ตรวจรูปหน้าสมุดบัญชีก่อนให้ถอนเงิน (สิทธิ์ approve_withdrawals)
Route::prefix('payout-accounts')->name('payout-accounts.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\PayoutAccountVerificationController::class, 'index'])->name('index');
    Route::get('/{paymentMethod}/proof', [\App\Http\Controllers\Admin\PayoutAccountVerificationController::class, 'proof'])
        ->whereNumber('paymentMethod')
        ->middleware('throttle:120,1,admin-payout-proof')
        ->name('proof');
    Route::post('/{paymentMethod}/verify', [\App\Http\Controllers\Admin\PayoutAccountVerificationController::class, 'verify'])
        ->whereNumber('paymentMethod')
        ->name('verify');
    Route::post('/{paymentMethod}/reject', [\App\Http\Controllers\Admin\PayoutAccountVerificationController::class, 'reject'])
        ->whereNumber('paymentMethod')
        ->name('reject');
});

// 🧾 (2026-12-25) คำขอจดทะเบียน VAT ของร้าน — เทียบทะเบียนกรมสรรพากรก่อนอนุมัติ (สิทธิ์ approve_withdrawals)
Route::prefix('store-vat-requests')->name('store-vat-requests.')->controller(\App\Http\Controllers\Admin\StoreVatRequestController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{vatRequest}/document', 'document')->whereNumber('vatRequest')->middleware('throttle:120,1,admin-vat-document')->name('document');
    Route::post('/{vatRequest}/approve', 'approve')->whereNumber('vatRequest')->name('approve');
    Route::post('/{vatRequest}/reject', 'reject')->whereNumber('vatRequest')->name('reject');
});

// Wallet Settings Management
Route::prefix('wallet-settings')->name('wallet-settings.')->group(function () {
    Route::get('/', [WalletSettingsController::class, 'index'])->name('index');
    Route::put('/{key}', [WalletSettingsController::class, 'update'])->name('update');
    Route::post('/bulk-update', [WalletSettingsController::class, 'bulkUpdate'])->name('bulk-update');
    Route::post('/{id}/toggle', [WalletSettingsController::class, 'toggle'])->name('toggle');
    Route::post('/calculate-fee', [WalletSettingsController::class, 'calculateFee'])->name('calculate-fee');
    Route::post('/reset-defaults', [WalletSettingsController::class, 'resetToDefaults'])->name('reset-defaults');
});

// Cashback Management (in wallet section)
Route::prefix('cashback')->name('cashback.')->group(function () {
    Route::get('/', [CashbackSettingController::class, 'index'])->name('index');
    Route::get('/create', [CashbackSettingController::class, 'create'])->name('create');
    Route::post('/', [CashbackSettingController::class, 'store'])->name('store');
    Route::get('/{cashback}/edit', [CashbackSettingController::class, 'edit'])->name('edit');
    Route::put('/{cashback}', [CashbackSettingController::class, 'update'])->name('update');
    Route::delete('/{cashback}', [CashbackSettingController::class, 'destroy'])->name('destroy');
    Route::post('/{cashback}/toggle-active', [CashbackSettingController::class, 'toggleActive'])->name('toggle-active');
    Route::get('/statistics', [CashbackSettingController::class, 'statistics'])->name('statistics');
});

// Payment Gateway Management
Route::prefix('payment-gateways')->name('payment-gateways.')->group(function () {
    Route::get('/', [PaymentGatewayController::class, 'index'])->name('index');
    Route::get('/{paymentGateway}/edit', [PaymentGatewayController::class, 'edit'])->name('edit');
    Route::put('/{paymentGateway}', [PaymentGatewayController::class, 'update'])->name('update');
    Route::delete('/{paymentGateway}/secret', [PaymentGatewayController::class, 'destroySecret'])->name('secret.destroy');
    Route::post('/{paymentGateway}/toggle', [PaymentGatewayController::class, 'toggle'])->name('toggle');
    Route::post('/{paymentGateway}/test', [PaymentGatewayController::class, 'testConnection'])->name('test');
    Route::post('/update-order', [PaymentGatewayController::class, 'updateOrder'])->name('update-order');
});

// SMS Payment Checker Management (ระบบตรวจสอบ SMS สำหรับชำระเงิน)
Route::prefix('smschecker')->name('smschecker.')->group(function () {
    Route::get('/', [SmsCheckerAdminController::class, 'index'])->name('index');
    Route::get('/settings', [SmsCheckerAdminController::class, 'settings'])->name('settings');
    Route::post('/settings', [SmsCheckerAdminController::class, 'updateSettings'])->name('settings-update');
    Route::post('/settings/fcm', [SmsCheckerAdminController::class, 'updateFcmSettings'])->name('settings-fcm');
    Route::post('/settings/fcm-test', [SmsCheckerAdminController::class, 'testFcm'])->name('settings-fcm-test');
    Route::post('/settings/download-url', [SmsCheckerAdminController::class, 'updateDownloadUrl'])->name('settings-download-url');
    Route::get('/devices', [SmsCheckerAdminController::class, 'devices'])->name('devices');
    Route::get('/devices/create', [SmsCheckerAdminController::class, 'createDevice'])->name('device-create');
    Route::post('/devices', [SmsCheckerAdminController::class, 'storeDevice'])->name('device-store');
    Route::get('/devices/{device}', [SmsCheckerAdminController::class, 'showDevice'])->name('device-show');
    Route::post('/devices/{device}/toggle-status', [SmsCheckerAdminController::class, 'toggleDeviceStatus'])->name('device-toggle');
    Route::post('/devices/{device}/regenerate-keys', [SmsCheckerAdminController::class, 'regenerateKeys'])->name('device-regenerate');
    Route::post('/devices/{device}/clear-fcm-token', [SmsCheckerAdminController::class, 'clearFcmToken'])->name('device-clear-fcm');
    Route::delete('/devices/{device}', [SmsCheckerAdminController::class, 'destroyDevice'])->name('device-destroy');
    Route::get('/devices/{device}/qr', [SmsCheckerAdminController::class, 'qrCode'])->name('device-qr');
    Route::get('/devices/{device}/qr.json', [SmsCheckerAdminController::class, 'qrCodeJson'])->name('device-qr-json');
    Route::get('/notifications', [SmsCheckerAdminController::class, 'notifications'])->name('notifications');
    Route::get('/pending-orders', [SmsCheckerAdminController::class, 'pendingOrders'])->name('pending-orders');
    Route::post('/orders/{order}/confirm', [SmsCheckerAdminController::class, 'confirmPayment'])->name('order-confirm');
    Route::post('/orders/{order}/reject', [SmsCheckerAdminController::class, 'rejectPayment'])->name('order-reject');
    if (config('app.debug')) {
        Route::get('/debug-fortune', [SmsCheckerAdminController::class, 'debugFortuneSmsChecker'])->name('debug-fortune');
    }
    Route::post('/transactions/{transaction}/retry-complete', [SmsCheckerAdminController::class, 'retryCompleteTransaction'])->name('retry-complete');
});

// Payment Bank Accounts Management (จัดการบัญชีธนาคารรับชำระเงิน)
Route::prefix('payment-bank-accounts')->name('payment-bank-accounts.')->group(function () {
    Route::get('/', [PaymentBankAccountController::class, 'index'])->name('index');
    Route::get('/create', [PaymentBankAccountController::class, 'create'])->name('create');
    Route::post('/', [PaymentBankAccountController::class, 'store'])->name('store');
    Route::get('/{account}/edit', [PaymentBankAccountController::class, 'edit'])->name('edit');
    Route::put('/{account}', [PaymentBankAccountController::class, 'update'])->name('update');
    Route::delete('/{account}', [PaymentBankAccountController::class, 'destroy'])->name('destroy');
    Route::post('/{account}/toggle', [PaymentBankAccountController::class, 'toggle'])->name('toggle');
    Route::post('/{account}/set-default', [PaymentBankAccountController::class, 'setDefault'])->name('set-default');
});

// NFC Card Management
Route::prefix('nfc-cards')->name('nfc-cards.')->group(function () {
    Route::get('/', [NFCCardController::class, 'index'])->name('index');
    Route::get('/create', [NFCCardController::class, 'create'])->name('create');
    Route::post('/', [NFCCardController::class, 'store'])->name('store');
    Route::post('/read', [NFCCardController::class, 'read'])->name('read');
    Route::get('/export', [NFCCardController::class, 'export'])->name('export');
    Route::get('/templates', [NFCCardController::class, 'getTemplates'])->name('templates');
    Route::post('/build-template-records', [NFCCardController::class, 'buildTemplateRecords'])->name('build-template-records');

    // 🆕 V3: NFC Writer - เขียนข้อมูลประเภทต่างๆ ลงบัตร NFC (ต้องอยู่ก่อน {nfcCard})
    Route::get('/writer', [NFCCardController::class, 'nfcWriter'])->name('writer');
    Route::post('/save-nfc-write-log', [NFCCardController::class, 'saveNfcWriteLog'])->name('save-nfc-write-log');
    Route::post('/generate-anti-counterfeit', [NFCCardController::class, 'generateAntiCounterfeitCode'])->name('generate-anti-counterfeit');
    Route::post('/verify-anti-counterfeit', [NFCCardController::class, 'verifyAntiCounterfeitCode'])->name('verify-anti-counterfeit');

    // Routes ที่มี {nfcCard} parameter ต้องอยู่หลังสุด
    Route::get('/{nfcCard}', [NFCCardController::class, 'show'])->name('show');
    Route::get('/{nfcCard}/edit', [NFCCardController::class, 'edit'])->name('edit');
    Route::put('/{nfcCard}', [NFCCardController::class, 'update'])->name('update');
    Route::delete('/{nfcCard}', [NFCCardController::class, 'destroy'])->name('destroy');
    Route::get('/{nfcCard}/pair', [NFCCardController::class, 'pairForm'])->name('pair-form');
    Route::get('/{nfcCard}/pair-and-write', [NFCCardController::class, 'pairAndWrite'])->name('pair-and-write');
    Route::post('/{nfcCard}/pair', [NFCCardController::class, 'pair'])->name('pair');
    Route::post('/{nfcCard}/unpair', [NFCCardController::class, 'unpair'])->name('unpair');
    Route::post('/{nfcCard}/activate', [NFCCardController::class, 'activate'])->name('activate');
    Route::post('/{nfcCard}/deactivate', [NFCCardController::class, 'deactivate'])->name('deactivate');
    Route::post('/{nfcCard}/block', [NFCCardController::class, 'block'])->name('block');
    Route::post('/{nfcCard}/unblock', [NFCCardController::class, 'unblock'])->name('unblock');
    Route::get('/{nfcCard}/topup', [NFCCardController::class, 'topUpForm'])->name('topup-form');
    Route::post('/{nfcCard}/topup', [NFCCardController::class, 'topUp'])->name('topup');

    // 🆕 V2: Enhanced NFC Features
    Route::post('/{nfcCard}/suspend', [NFCCardController::class, 'suspend'])->name('suspend');
    Route::put('/{nfcCard}/spending-limits', [NFCCardController::class, 'updateSpendingLimits'])->name('spending-limits.update');
    Route::post('/{nfcCard}/link-wallet', [NFCCardController::class, 'linkWallet'])->name('link-wallet');
    Route::post('/{nfcCard}/unlink-wallet', [NFCCardController::class, 'unlinkWallet'])->name('unlink-wallet');
    Route::put('/{nfcCard}/auto-topup', [NFCCardController::class, 'configureAutoTopUp'])->name('auto-topup.configure');
    Route::post('/{nfcCard}/enable-tpix', [NFCCardController::class, 'enableTPIX'])->name('enable-tpix');
    Route::post('/{nfcCard}/disable-tpix', [NFCCardController::class, 'disableTPIX'])->name('disable-tpix');
    Route::post('/{nfcCard}/save-nfc-uid', [NFCCardController::class, 'saveNFCUID'])->name('save-nfc-uid');

    // 🆕 V3: NFC Card Lock/Unlock System (Admin Only)
    Route::post('/{nfcCard}/lock', [NFCCardController::class, 'lockCard'])->name('lock');
    Route::post('/{nfcCard}/unlock', [NFCCardController::class, 'unlockCard'])->name('unlock');

    // 🆕 V3: NFC Card Info
    Route::post('/{nfcCard}/save-card-info', [NFCCardController::class, 'saveCardInfo'])->name('save-card-info');
});

// 🆕 NFC System Dashboard & Analytics
Route::prefix('nfc')->name('nfc.')->group(function () {
    Route::get('/dashboard', [NFCCardController::class, 'dashboard'])->name('dashboard');
    // รวมกับหน้า nfc-transactions แล้ว คงลิงก์เดิมไว้ให้เด้งไปหน้าใหม่พร้อมตัวกรอง
    Route::get('/transactions', fn (\Illuminate\Http\Request $request) => redirect()->route('admin.nfc-transactions.index', $request->query()))->name('transactions');
});

// NFC Reader Management
Route::prefix('nfc-readers')->name('nfc-readers.')->group(function () {
    Route::get('/', [NFCReaderController::class, 'index'])->name('index');
    Route::get('/create', [NFCReaderController::class, 'create'])->name('create');
    Route::post('/', [NFCReaderController::class, 'store'])->name('store');
    Route::get('/{nfcReader}', [NFCReaderController::class, 'show'])->name('show');
    Route::get('/{nfcReader}/edit', [NFCReaderController::class, 'edit'])->name('edit');
    Route::put('/{nfcReader}', [NFCReaderController::class, 'update'])->name('update');
    Route::delete('/{nfcReader}', [NFCReaderController::class, 'destroy'])->name('destroy');
    Route::post('/{nfcReader}/activate', [NFCReaderController::class, 'activate'])->name('activate');
    Route::post('/{nfcReader}/deactivate', [NFCReaderController::class, 'deactivate'])->name('deactivate');
    Route::post('/{nfcReader}/maintenance', [NFCReaderController::class, 'maintenance'])->name('maintenance');
    Route::post('/{nfcReader}/heartbeat', [NFCReaderController::class, 'heartbeat'])->name('heartbeat');
    Route::get('/{nfcReader}/status', [NFCReaderController::class, 'status'])->name('status');
});

// NFC Transaction Management
Route::prefix('nfc-transactions')->name('nfc-transactions.')->group(function () {
    Route::get('/', [NFCTransactionController::class, 'index'])->name('index');
    Route::get('/export', [NFCTransactionController::class, 'export'])->name('export');
    Route::get('/statistics/chart', [NFCTransactionController::class, 'statistics'])->name('statistics');
    Route::get('/feed/realtime', [NFCTransactionController::class, 'feed'])->name('feed');
    // ต้องอยู่หลังสุด ไม่งั้นบัง /export
    Route::get('/{nfcTransaction}', [NFCTransactionController::class, 'show'])->name('show');
});

// Language Settings
Route::prefix('settings')->name('settings.')->group(function () {

    // OCR Settings
    Route::get('ocr', [SettingsController::class, 'ocr'])->name('ocr');
    Route::post('ocr', [SettingsController::class, 'updateOcr'])->name('ocr.update');
    Route::post('ocr/test', [SettingsController::class, 'testOcrConnection'])->name('ocr.test');
    Route::get('ocr/setup-guide', [SettingsController::class, 'setupGuide'])->name('ocr.setup-guide');

    // Google Maps Settings
    Route::get('google-maps', [SettingsController::class, 'googleMaps'])->name('google-maps');
    Route::post('google-maps', [SettingsController::class, 'updateGoogleMaps'])->name('google-maps.update');
    Route::post('google-maps/test', [SettingsController::class, 'testGoogleMapsConnection'])->name('google-maps.test');
    Route::post('google-maps/capabilities', [SettingsController::class, 'checkGoogleMapsCapabilities'])->name('google-maps.capabilities');
    Route::post('google-maps/calculate-distance', [SettingsController::class, 'calculateDistance'])->name('google-maps.calculate-distance');
    Route::get('google-maps/guide', [SettingsController::class, 'googleMapsGuide'])->name('google-maps.guide');
});

// Notification Bell API (for notification bell component)
Route::prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/unread', [NotificationController::class, 'unread'])->name('unread');
    Route::get('/immediate', [NotificationController::class, 'immediate'])->name('immediate');
    Route::post('/{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
    Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
    Route::post('/{id}/archive', [NotificationController::class, 'archive'])->name('archive');
    Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('delete');
    Route::post('/bulk-delete', [NotificationController::class, 'bulkDelete'])->name('bulk-delete');
    Route::post('/bulk-mark-as-read', [NotificationController::class, 'bulkMarkAsRead'])->name('bulk-mark-as-read');
});

// Notification Management (Admin Panel)
Route::prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationManagementController::class, 'index'])->name('index');
    Route::get('/statistics', [NotificationManagementController::class, 'statistics'])->name('statistics');
    Route::get('/create', [NotificationManagementController::class, 'create'])->name('create');
    Route::post('/', [NotificationManagementController::class, 'store'])->name('store');
    Route::get('/{notification}', [NotificationManagementController::class, 'show'])->name('show');
    Route::delete('/{notification}', [NotificationManagementController::class, 'destroy'])->name('destroy');
    Route::post('/bulk-delete', [NotificationManagementController::class, 'bulkDelete'])->name('bulk-delete');
});

// Notification Templates
Route::prefix('notification-templates')->name('notification-templates.')->group(function () {
    Route::get('/', [NotificationTemplateController::class, 'index'])->name('index');
    Route::get('/create', [NotificationTemplateController::class, 'create'])->name('create');
    Route::post('/', [NotificationTemplateController::class, 'store'])->name('store');
    Route::get('/{template}', [NotificationTemplateController::class, 'show'])->name('show');
    Route::get('/{template}/edit', [NotificationTemplateController::class, 'edit'])->name('edit');
    Route::put('/{template}', [NotificationTemplateController::class, 'update'])->name('update');
    Route::delete('/{template}', [NotificationTemplateController::class, 'destroy'])->name('destroy');
    Route::post('/{template}/toggle', [NotificationTemplateController::class, 'toggleStatus'])->name('toggle');
    Route::get('/{template}/data', [NotificationTemplateController::class, 'getTemplate'])->name('data');
});

// Rank Management
Route::prefix('ranks')->name('ranks.')->group(function () {
    Route::get('/', [RankController::class, 'index'])->name('index');
    Route::get('/create', [RankController::class, 'create'])->name('create');
    Route::post('/', [RankController::class, 'store'])->name('store');
    Route::get('/{rank}/edit', [RankController::class, 'edit'])->name('edit');
    Route::put('/{rank}', [RankController::class, 'update'])->name('update');
    Route::delete('/{rank}', [RankController::class, 'destroy'])->name('destroy');

    // Promotions Management
    Route::get('/promotions', [RankController::class, 'promotions'])->name('promotions.index');
    Route::post('/promotions/{promotion}/approve', [RankController::class, 'approvePromotion'])->name('promotions.approve');
    Route::post('/promotions/{promotion}/reject', [RankController::class, 'rejectPromotion'])->name('promotions.reject');

    // โบนัสยศรออนุมัติ + กองโบนัสยศ
    Route::get('/bonus-payouts', [RankBonusPayoutController::class, 'index'])->name('bonus-payouts.index');
    Route::post('/bonus-payouts/fund', [RankBonusPayoutController::class, 'moveFund'])->name('bonus-payouts.fund');
    Route::post('/bonus-payouts/{payout}/approve', [RankBonusPayoutController::class, 'approve'])->name('bonus-payouts.approve');
    Route::post('/bonus-payouts/{payout}/reject', [RankBonusPayoutController::class, 'reject'])->name('bonus-payouts.reject');

    // Avatar Frames Management
    Route::get('/avatar-frames', [RankController::class, 'avatarFrames'])->name('avatar-frames');
    Route::post('/{rank}/upload-frame', [RankController::class, 'uploadAvatarFrame'])->name('upload-frame');
    Route::delete('/{rank}/delete-frame', [RankController::class, 'deleteAvatarFrame'])->name('delete-frame');
    Route::post('/{rank}/update-animation', [RankController::class, 'updateFrameAnimation'])->name('update-animation');

    // Rank Settings (Requirements & Bonuses Management)
    Route::get('/{rank}/settings', [RankController::class, 'settings'])->name('settings');
    Route::post('/{rank}/privileges', [RankController::class, 'updatePrivileges'])->name('update-privileges');

    // Requirements Management
    Route::post('/{rank}/requirements', [RankController::class, 'storeRequirement'])->name('requirements.store');
    Route::put('/requirements/{requirement}', [RankController::class, 'updateRequirement'])->name('requirements.update');
    Route::delete('/requirements/{requirement}', [RankController::class, 'deleteRequirement'])->name('requirements.destroy');

    // Bonuses Management
    Route::post('/{rank}/bonuses', [RankController::class, 'storeBonus'])->name('bonuses.store');
    Route::put('/bonuses/{bonus}', [RankController::class, 'updateBonus'])->name('bonuses.update');
    Route::delete('/bonuses/{bonus}', [RankController::class, 'deleteBonus'])->name('bonuses.destroy');
});

// บัตรสมาชิกและบัตรไรเดอร์ — แอดมินเลือก/ปรับแบบ ผู้ใช้เปลี่ยนไม่ได้
Route::prefix('id-card')->name('id-card.')->controller(IdCardController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/designer', 'designer')->name('designer');
    Route::post('/save', 'save')->name('save');
    Route::post('/reset', 'reset')->name('reset');
    Route::post('/upload-background', 'uploadBackground')->name('upload-background');
    Route::get('/user/{user}', 'viewUserCard')->name('view-user');
    Route::get('/user/{user}/photo', 'userPhoto')->name('user-photo');
    Route::post('/user/{user}/reissue', 'reissue')->name('reissue');
});

// Email Management (Email Delivery System)
Route::prefix('email')->name('email.')->group(function () {
    // Dashboard
    Route::get('/', [EmailController::class, 'index'])->name('index');
    Route::get('/statistics', [EmailController::class, 'statistics'])->name('statistics');

    // Email Logs
    Route::get('/logs', [EmailController::class, 'logs'])->name('logs');
    Route::get('/logs/{log}', [EmailController::class, 'showLog'])->name('logs.show');

    // Email Providers — แก้ได้เฉพาะ Super Admin
    Route::get('/providers', [EmailController::class, 'providers'])->name('providers');
    Route::get('/providers/create', [EmailController::class, 'createProvider'])->middleware('can:manage-login-security')->name('providers.create');
    Route::post('/providers', [EmailController::class, 'storeProvider'])->middleware('can:manage-login-security')->name('providers.store');
    Route::get('/providers/{provider}/edit', [EmailController::class, 'editProvider'])->middleware('can:manage-login-security')->name('providers.edit');
    Route::put('/providers/{provider}', [EmailController::class, 'updateProvider'])->middleware('can:manage-login-security')->name('providers.update');
    Route::delete('/providers/{provider}', [EmailController::class, 'destroyProvider'])->middleware('can:manage-login-security')->name('providers.destroy');
    Route::post('/providers/{provider}/test', [EmailController::class, 'testProvider'])->name('providers.test');
    Route::post('/providers/{provider}/set-default', [EmailController::class, 'setDefaultProvider'])->middleware('can:manage-login-security')->name('providers.set-default');

    // Email Templates
    Route::get('/templates', [EmailController::class, 'templates'])->name('templates.index');
    Route::get('/templates/create', [EmailController::class, 'createTemplate'])->name('templates.create');
    Route::post('/templates', [EmailController::class, 'storeTemplate'])->name('templates.store');
    Route::get('/templates/{template}/edit', [EmailController::class, 'editTemplate'])->name('templates.edit');
    Route::put('/templates/{template}', [EmailController::class, 'updateTemplate'])->name('templates.update');
    Route::delete('/templates/{template}', [EmailController::class, 'destroyTemplate'])->name('templates.destroy');
    Route::get('/templates/{template}/preview', [EmailController::class, 'previewTemplate'])->name('templates.preview');

    // Send Test Email
    Route::post('/test', [EmailController::class, 'sendTest'])->name('test');
});

// Authentication Providers (login methods configuration)
Route::prefix('auth')->name('auth.')->group(function () {
    // Facebook OAuth Login Settings (DB-backed config)
    Route::prefix('facebook-oauth')->name('facebook-oauth.')->group(function () {
        Route::get('/', [FacebookOAuthController::class, 'index'])->name('index');
        Route::put('/', [FacebookOAuthController::class, 'update'])->middleware('can:manage-login-security')->name('update');
        Route::post('/test', [FacebookOAuthController::class, 'test'])->name('test');
    });

    // Google OAuth Login Settings (DB-backed · client secret เข้ารหัส) — ใช้ทั้งเว็บและแอป
    Route::prefix('google-oauth')->name('google-oauth.')->group(function () {
        Route::get('/', [GoogleOAuthController::class, 'index'])->name('index');
        Route::put('/', [GoogleOAuthController::class, 'update'])->middleware('can:manage-login-security')->name('update');
        Route::post('/test', [GoogleOAuthController::class, 'test'])->name('test');
    });
});

// LINE OA Management
Route::prefix('line-oa')->name('line-oa.')->group(function () {
    Route::get('/', [LineOaController::class, 'index'])->name('index');
    Route::put('/update', [LineOaController::class, 'update'])->name('update');
    Route::post('/test-message', [LineOaController::class, 'testMessage'])->name('test-message');
    Route::post('/test-connection', [LineOaController::class, 'testConnection'])->name('test-connection');
    Route::get('/line-users', [LineOaController::class, 'getLineUsers'])->name('line-users');
    Route::get('/logs', [LineOaController::class, 'logs'])->name('logs');

    // Analytics Dashboard (Legacy) → ถูกลบแล้ว ใช้ LINE Message Analytics แทน
});

// LINE Message Analytics (Phase 2 - New Smart Analytics)
Route::prefix('line-analytics')->name('line-analytics.')->group(function () {
    // API Endpoints
    Route::prefix('api')->name('api.')->group(function () {
        Route::get('/overview', [LineMessageAnalyticsController::class, 'apiOverview'])->name('overview');
        Route::get('/trending', [LineMessageAnalyticsController::class, 'apiTrending'])->name('trending');
        Route::get('/errors', [LineMessageAnalyticsController::class, 'apiErrors'])->name('errors');
        Route::get('/recovery', [LineMessageAnalyticsController::class, 'apiRecovery'])->name('recovery');
        Route::get('/message-types', [LineMessageAnalyticsController::class, 'apiMessageTypes'])->name('message-types');
        Route::get('/user-engagement', [LineMessageAnalyticsController::class, 'apiUserEngagement'])->name('user-engagement');
    });

    // Utilities
    Route::post('/clear-cache', [LineMessageAnalyticsController::class, 'clearCache'])->name('clear-cache');
});

// LINE Bot AI Management
Route::prefix('line-bot')->name('line-bot.')->group(function () {
    // AI Settings
    Route::prefix('ai')->name('ai.')->group(function () {
        Route::get('/', [LineBotAiController::class, 'index'])->name('index');
        Route::get('/create', [LineBotAiController::class, 'create'])->name('create');
        Route::post('/', [LineBotAiController::class, 'store'])->name('store');
        // ลบ edit/update - ใช้ line-recruitment/settings แทน
        Route::delete('/{id}', [LineBotAiController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/test', [LineBotAiController::class, 'test'])->name('test');

        // Conversations & Analytics
        Route::get('/conversations', [LineBotAiController::class, 'conversations'])->name('conversations');
        Route::get('/conversations/{id}', [LineBotAiController::class, 'conversationDetail'])->name('conversations.detail');
        Route::get('/analytics', [LineBotAiController::class, 'analytics'])->name('analytics');

        // Knowledge Base
        Route::get('/{aiSettingId}/knowledge', [LineBotAiController::class, 'knowledgeIndex'])->name('knowledge.index');
        Route::post('/{aiSettingId}/knowledge', [LineBotAiController::class, 'knowledgeStore'])->name('knowledge.store');
        Route::post('/{aiSettingId}/knowledge/{knowledgeId}/sync', [LineBotAiController::class, 'knowledgeSync'])->name('knowledge.sync');
        Route::delete('/{aiSettingId}/knowledge/{knowledgeId}', [LineBotAiController::class, 'knowledgeDestroy'])->name('knowledge.destroy');
    });

    // Rich Menus
    Route::prefix('rich-menu')->name('rich-menu.')->group(function () {
        Route::get('/', [LineRichMenuController::class, 'index'])->name('index');
        Route::get('/create', [LineRichMenuController::class, 'create'])->name('create');
        Route::post('/', [LineRichMenuController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [LineRichMenuController::class, 'edit'])->name('edit');
        Route::put('/{id}', [LineRichMenuController::class, 'update'])->name('update');
        Route::delete('/{id}', [LineRichMenuController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/set-default', [LineRichMenuController::class, 'setDefault'])->name('set-default');

        // Thaiprompt OA Rich Menu Editor
        Route::get('/thaiprompt', [ThaipromptRichMenuController::class, 'editor'])->name('thaiprompt');
        Route::get('/thaiprompt/config', [ThaipromptRichMenuController::class, 'loadConfig'])->name('thaiprompt.config');
        Route::post('/thaiprompt/deploy', [ThaipromptRichMenuController::class, 'deploy'])->name('thaiprompt.deploy');
        Route::post('/thaiprompt/upload-image', [ThaipromptRichMenuController::class, 'uploadImage'])->name('thaiprompt.upload-image');
    });

    // Broadcast
    Route::prefix('broadcast')->name('broadcast.')->group(function () {
        Route::get('/', [LineBroadcastController::class, 'index'])->name('index');
        Route::get('/create', [LineBroadcastController::class, 'create'])->name('create');
        Route::post('/', [LineBroadcastController::class, 'store'])->name('store');
        Route::get('/{id}', [LineBroadcastController::class, 'show'])->name('show');
        Route::post('/{id}/send', [LineBroadcastController::class, 'send'])->name('send');
        Route::post('/{id}/retry', [LineBroadcastController::class, 'retry'])->name('retry');
        Route::delete('/{id}', [LineBroadcastController::class, 'destroy'])->name('destroy');
    });

    // Hybrid Bot Keywords Management
    Route::prefix('keywords')->name('keywords.')->group(function () {
        Route::get('/', [LineBotKeywordController::class, 'index'])->name('index');
        Route::get('/create', [LineBotKeywordController::class, 'create'])->name('create');
        Route::post('/', [LineBotKeywordController::class, 'store'])->name('store');
        Route::get('/{keyword}/edit', [LineBotKeywordController::class, 'edit'])->name('edit');
        Route::put('/{keyword}', [LineBotKeywordController::class, 'update'])->name('update');
        Route::delete('/{keyword}', [LineBotKeywordController::class, 'destroy'])->name('destroy');
        Route::post('/test', [LineBotKeywordController::class, 'test'])->name('test');

        // Analytics & Advanced Features
        Route::get('/analytics/dashboard', [LineBotKeywordAnalyticsController::class, 'index'])->name('analytics');
        Route::get('/analytics/export', [LineBotKeywordAnalyticsController::class, 'export'])->name('export');
        Route::post('/analytics/import', [LineBotKeywordAnalyticsController::class, 'import'])->name('import');
        Route::post('/{keyword}/clone', [LineBotKeywordAnalyticsController::class, 'clone'])->name('clone');
        Route::post('/analytics/bulk-update-status', [LineBotKeywordAnalyticsController::class, 'bulkUpdateStatus'])->name('bulk-update-status');
        Route::post('/analytics/bulk-delete', [LineBotKeywordAnalyticsController::class, 'bulkDelete'])->name('bulk-delete');

        // Activity Logs & Monitoring
        Route::prefix('activity')->name('activity.')->group(function () {
            Route::get('/', [KeywordActivityLogController::class, 'index'])->name('index');
            Route::get('/export', [KeywordActivityLogController::class, 'export'])->name('export');
            Route::get('/daily-chart', [KeywordActivityLogController::class, 'getDailyActivityChart'])->name('daily-chart');
            Route::get('/keyword-stats', [KeywordActivityLogController::class, 'getKeywordStats'])->name('keyword-stats');
            Route::get('/user-history', [KeywordActivityLogController::class, 'getUserHistory'])->name('user-history');
            Route::post('/clear-old-logs', [KeywordActivityLogController::class, 'clearOldLogs'])->name('clear-old-logs');
        });

        // 🩹 (2026-05-08) Advanced NLP + Advanced Analytics — ลบทั้งบล็อก
        //   เหตุผล: AdvancedNLPController + AdvancedAnalyticsController ไม่มีใน codebase
        //   ทำให้ route:list throw "Class does not exist" → autoload fail → LINE webhook 500
        // === START ลบทิ้ง ===
        // Route::prefix('advanced-nlp')->name('advanced-nlp.')->group(function () {
        //     Route::get('/conversations', [AdvancedNLPController::class, 'conversations'])->name('conversations');
        //     Route::get('/api/conversation-analytics/{userId}', [AdvancedNLPController::class, 'conversationAnalytics'])->name('conversation-analytics');
        //     Route::get('/api/similar-messages', [AdvancedNLPController::class, 'similarMessages'])->name('similar-messages');
        // });
        //
        // Route::prefix('advanced-analytics')->name('advanced-analytics.')->group(function () {
        //     Route::get('/', [AdvancedAnalyticsController::class, 'dashboard'])->name('dashboard');
        //     Route::get('/predictions', [AdvancedAnalyticsController::class, 'predictions'])->name('predictions');
        //     Route::get('/anomalies', [AdvancedAnalyticsController::class, 'anomalies'])->name('anomalies');
        //     Route::get('/forecasts', [AdvancedAnalyticsController::class, 'forecasts'])->name('forecasts');
        //     Route::get('/insights', [AdvancedAnalyticsController::class, 'insights'])->name('insights');
        //     Route::get('/api/forecast-data', [AdvancedAnalyticsController::class, 'forecastData'])->name('forecast-data');
        //     Route::get('/api/anomaly-data', [AdvancedAnalyticsController::class, 'anomalyData'])->name('anomaly-data');
        //     Route::get('/api/prediction-data', [AdvancedAnalyticsController::class, 'predictionData'])->name('prediction-data');
        // });
        // === END ลบทิ้ง ===
    });
});

// LINE Connections Management (ผู้ใช้ที่เชื่อมต่อ LINE)
Route::prefix('line-connections')->name('line-connections.')->group(function () {
    Route::get('/', [LineConnectionsController::class, 'index'])->name('index');
    Route::get('/export', [LineConnectionsController::class, 'export'])->name('export');
    Route::get('/{user}', [LineConnectionsController::class, 'show'])->name('show');
    Route::post('/{user}/disconnect', [LineConnectionsController::class, 'disconnect'])->name('disconnect');
    Route::post('/bulk-disconnect', [LineConnectionsController::class, 'bulkDisconnect'])->name('bulk-disconnect');
});

// LINE Recruitment Management (AI-Powered Recruitment System)
Route::prefix('line-recruitment')->name('line-recruitment.')->group(function () {
    // Dashboard
    Route::get('/', [LineRecruitmentController::class, 'index'])->name('index');

    // Settings Management
    Route::get('/settings', [LineRecruitmentController::class, 'settings'])->name('settings');
    Route::put('/settings/{id}', [LineRecruitmentController::class, 'updateSettings'])->name('settings.update');

    // Conversations Management
    Route::get('/conversations', [LineRecruitmentController::class, 'conversations'])->name('conversations');
    Route::get('/conversations/{id}', [LineRecruitmentController::class, 'conversationDetail'])->name('conversations.show');
    Route::delete('/conversations/{id}', [LineRecruitmentController::class, 'deleteConversation'])->name('conversations.delete');
    Route::get('/export-conversations', [LineRecruitmentController::class, 'exportConversations'])->name('conversations.export');

    // Topic Boundaries Management
    Route::get('/{aiSettingId}/topic-boundaries', [LineRecruitmentController::class, 'topicBoundaries'])->name('topic-boundaries');
    Route::post('/{aiSettingId}/topic-boundaries', [LineRecruitmentController::class, 'storeTopicBoundary'])->name('topic-boundaries.store');
    Route::put('/{aiSettingId}/topic-boundaries/{topicId}', [LineRecruitmentController::class, 'updateTopicBoundary'])->name('topic-boundaries.update');
    Route::delete('/{aiSettingId}/topic-boundaries/{topicId}', [LineRecruitmentController::class, 'deleteTopicBoundary'])->name('topic-boundaries.delete');

    // Knowledge Base Management
    Route::get('/{aiSettingId}/knowledge-base', [LineRecruitmentController::class, 'knowledgeBase'])->name('knowledge-base');
    Route::post('/{aiSettingId}/knowledge-base', [LineRecruitmentController::class, 'storeKnowledgeBase'])->name('knowledge-base.store');
    Route::put('/{aiSettingId}/knowledge-base/{knowledgeId}', [LineRecruitmentController::class, 'updateKnowledgeBase'])->name('knowledge-base.update');
    Route::delete('/{aiSettingId}/knowledge-base/{knowledgeId}', [LineRecruitmentController::class, 'deleteKnowledgeBase'])->name('knowledge-base.delete');

    // AI Testing
    Route::post('/test-ai/{id}', [LineRecruitmentController::class, 'testAi'])->name('test-ai');
    Route::post('/test-topic-filter/{id}', [LineRecruitmentController::class, 'testTopicFilter'])->name('test-topic-filter');
});

// MLM Prospects Management
Route::prefix('mlm-prospects')->name('mlm-prospects.')->group(function () {
    Route::get('/', [MlmProspectController::class, 'index'])->name('index');
    Route::get('/{id}', [MlmProspectController::class, 'show'])->name('show');
    Route::post('/expire-old', [MlmProspectController::class, 'expireOld'])->name('expire-old');
});

// OTP Settings Management
Route::prefix('otp')->name('otp.')->group(function () {
    Route::get('/settings', [OtpSettingsController::class, 'index'])->name('settings');
    Route::put('/settings', [OtpSettingsController::class, 'update'])->middleware('can:manage-login-security')->name('settings.update');
    Route::post('/test', [OtpSettingsController::class, 'test'])->name('test');
});

// Two-Factor Authentication Settings
Route::prefix('two-factor')->name('two-factor.')->group(function () {
    Route::get('/settings', [TwoFactorSettingsController::class, 'index'])->name('settings');
    Route::post('/settings', [TwoFactorSettingsController::class, 'update'])->middleware('can:manage-login-security')->name('settings.update');
});

// AI Provider Management
Route::prefix('ai-providers')->name('ai-providers.')->group(function () {
    Route::get('/', [AiProviderManagementController::class, 'index'])->name('index');
    Route::post('/{id}/toggle', [AiProviderManagementController::class, 'toggleProvider'])->name('toggle');
    Route::match(['post', 'put'], '/{id}/config', [AiProviderManagementController::class, 'updateConfig'])->name('config');
    Route::post('/{id}/test', [AiProviderManagementController::class, 'testConnection'])->name('test');
    Route::post('/{id}/test-chat', [AiProviderManagementController::class, 'testChat'])->name('test-chat');
    Route::get('/{id}/models', [AiProviderManagementController::class, 'getProviderModels'])->name('models');
    Route::post('/models/{id}/toggle', [AiProviderManagementController::class, 'toggleModel'])->name('models.toggle');
});

// AI Monitoring & Analytics
Route::prefix('ai-monitoring')->name('ai-monitoring.')->group(function () {
    Route::get('/', [AiMonitoringController::class, 'index'])->name('index');
    Route::get('/realtime', [AiMonitoringController::class, 'getRealtimeMetrics'])->name('realtime');
    Route::get('/system', [AiMonitoringController::class, 'getSystemMetrics'])->name('system');
    Route::get('/requests', [AiMonitoringController::class, 'getRequestMetrics'])->name('requests');
    Route::get('/conversations', [AiMonitoringController::class, 'getConversationMetrics'])->name('conversations');
    Route::get('/models', [AiMonitoringController::class, 'getModelMetrics'])->name('models');
    Route::get('/providers', [AiMonitoringController::class, 'getProviderMetrics'])->name('providers');
    Route::get('/timeseries', [AiMonitoringController::class, 'getTimeSeriesData'])->name('timeseries');
    Route::post('/record', [AiMonitoringController::class, 'recordMetrics'])->name('record');
    Route::get('/dashboard-summary', [AiMonitoringController::class, 'getDashboardSummary'])->name('dashboard-summary');
});

// AI Bot Management (CRUD for Bot Profiles)
Route::prefix('ai-bots')->name('ai-bots.')->group(function () {
    Route::get('/', [AiBotController::class, 'index'])->name('index');
    Route::get('/create', [AiBotController::class, 'create'])->name('create');
    Route::post('/', [AiBotController::class, 'store'])->name('store');
    Route::get('/{id}', [AiBotController::class, 'show'])->name('show');
    Route::get('/{id}/edit', [AiBotController::class, 'edit'])->name('edit');
    Route::put('/{id}', [AiBotController::class, 'update'])->name('update');
    Route::delete('/{id}', [AiBotController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/toggle', [AiBotController::class, 'toggle'])->name('toggle');
    Route::post('/{id}/test', [AiBotController::class, 'test'])->name('test');
    Route::post('/{id}/duplicate', [AiBotController::class, 'duplicate'])->name('duplicate');
    Route::get('/providers/{providerId}/models', [AiBotController::class, 'getModelsByProvider'])->name('providers.models');
});

// Knowledge Base Management (RAG System)
Route::prefix('ai-bots/{botId}/knowledge-bases')->name('knowledge-bases.')->group(function () {
    Route::get('/', [KnowledgeBaseController::class, 'index'])->name('index');
    Route::get('/create', [KnowledgeBaseController::class, 'create'])->name('create');
    Route::post('/', [KnowledgeBaseController::class, 'store'])->name('store');
    Route::get('/{id}', [KnowledgeBaseController::class, 'show'])->name('show');
    Route::delete('/{id}', [KnowledgeBaseController::class, 'destroy'])->name('destroy');
    Route::post('/test-search', [KnowledgeBaseController::class, 'testSearch'])->name('test-search');
});

// ═══════════════════════════════════════════════════════════════════════
// Official Shop Management (ร้านของระบบ - Premium V3)
// สินค้าที่สร้างจากที่นี่จะมี seller_id = null เพื่อแสดงใน Official Shop
// ═══════════════════════════════════════════════════════════════════════
Route::prefix('official-shop')->name('official-shop.')->group(function () {
    // Dashboard
    Route::get('/', [OfficialShopAdminController::class, 'dashboard'])->name('dashboard');

    // Products Management
    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [OfficialShopAdminController::class, 'index'])->name('index');
        Route::get('/create', [OfficialShopAdminController::class, 'create'])->name('create');
        Route::post('/', [OfficialShopAdminController::class, 'store'])->name('store');
        Route::get('/{product}', [OfficialShopAdminController::class, 'show'])->name('show');
        Route::get('/{product}/edit', [OfficialShopAdminController::class, 'edit'])->name('edit');
        Route::put('/{product}', [OfficialShopAdminController::class, 'update'])->name('update');
        Route::delete('/{product}', [OfficialShopAdminController::class, 'destroy'])->name('destroy');

        // Quick Actions
        Route::post('/{product}/toggle-active', [OfficialShopAdminController::class, 'toggleActive'])->name('toggle-active');
        Route::post('/{product}/toggle-featured', [OfficialShopAdminController::class, 'toggleFeatured'])->name('toggle-featured');
    });

    // Import existing products to Official Shop
    Route::post('/import', [OfficialShopAdminController::class, 'importToOfficial'])->name('import');

    // ═══════════════════════════════════════════════════════════════════════
    // AI Selection - คัดเลือกสินค้าจากร้านค้าต่างๆ เข้า Official Shop
    // ═══════════════════════════════════════════════════════════════════════
    Route::prefix('selection')->name('selection.')->group(function () {
        // Dashboard
        Route::get('/', [OfficialShopSelectionController::class, 'index'])->name('index');

        // AI Selection
        Route::post('/run', [OfficialShopSelectionController::class, 'runSelection'])->name('run');

        // Warnings
        Route::get('/warnings', [OfficialShopSelectionController::class, 'warnings'])->name('warnings');
        Route::post('/warnings/process', [OfficialShopSelectionController::class, 'processWarnings'])->name('warnings.process');

        // Remove product
        Route::delete('/products/{entry}', [OfficialShopSelectionController::class, 'removeProduct'])->name('products.remove');

        // Add product manually
        Route::post('/products/{product}/add', [OfficialShopSelectionController::class, 'addProductManually'])->name('products.add');

        // Preview score
        Route::get('/products/{product}/preview-score', [OfficialShopSelectionController::class, 'previewScore'])->name('products.preview-score');

        // Settings
        Route::get('/settings', [OfficialShopSelectionController::class, 'settings'])->name('settings');
        Route::put('/settings', [OfficialShopSelectionController::class, 'updateSettings'])->name('settings.update');

        // New Product Promotions
        Route::get('/new-promotions', [OfficialShopSelectionController::class, 'newProductPromotions'])->name('new-promotions');
        Route::delete('/new-promotions/{promotion}', [OfficialShopSelectionController::class, 'cancelPromotion'])->name('new-promotions.cancel');

        // Best Sellers
        Route::get('/best-sellers', [OfficialShopSelectionController::class, 'bestSellers'])->name('best-sellers');
        Route::post('/best-sellers/calculate', [OfficialShopSelectionController::class, 'calculateBestSellers'])->name('best-sellers.calculate');
    });
});

// E-Commerce Management
Route::prefix('ecommerce')->name('ecommerce.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [ECommerceController::class, 'dashboard'])->name('dashboard');

    // Products Management
    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [ECommerceController::class, 'products'])->name('index');
        Route::get('/blocked', [ECommerceController::class, 'blockedProducts'])->name('blocked');
        Route::post('/', [ECommerceController::class, 'storeProduct'])->name('store');
        Route::get('/{product}', [ECommerceController::class, 'showProduct'])->name('show');
        Route::get('/{product}/edit', [ECommerceController::class, 'editProduct'])->name('edit');
        Route::put('/{product}', [ECommerceController::class, 'updateProduct'])->name('update');
        Route::delete('/{product}', [ECommerceController::class, 'deleteProduct'])->name('delete');
        // Block/Unblock สินค้า
        Route::post('/{product}/block', [ECommerceController::class, 'blockProduct'])->name('block');
        Route::post('/{product}/unblock', [ECommerceController::class, 'unblockProduct'])->name('unblock');
    });

    // นำเข้าสินค้าจาก Lazada (แอดมินวางลิงก์เลือกเอง → preview → นำเข้า)
    Route::prefix('lazada-import')->name('lazada-import.')->group(function () {
        Route::get('/', [LazadaImportController::class, 'form'])->name('form');
        Route::post('/preview', [LazadaImportController::class, 'preview'])->name('preview');
        Route::post('/import', [LazadaImportController::class, 'import'])->name('import');
    });

    // Orders Management
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/', [ECommerceController::class, 'orders'])->name('index');
        Route::get('/unread-messages', [ECommerceController::class, 'ordersWithUnreadMessages'])->name('unread-messages');
        Route::get('/{order}', [ECommerceController::class, 'showOrder'])->name('show');
        Route::post('/{order}/status', [ECommerceController::class, 'updateOrderStatus'])->name('status.update');
        Route::post('/{order}/payment-status', [ECommerceController::class, 'updatePaymentStatus'])->name('payment-status.update');
        // Order Tracking
        Route::get('/{order}/tracking', [ECommerceController::class, 'orderTracking'])->name('tracking');
        Route::post('/{order}/tracking', [ECommerceController::class, 'updateOrderTracking'])->name('tracking.update');
        Route::post('/{order}/tracking/history', [ECommerceController::class, 'addTrackingHistory'])->name('tracking.history');
        // Order Messages
        Route::get('/{order}/messages', [ECommerceController::class, 'getOrderMessages'])->name('messages');
        Route::post('/{order}/messages', [ECommerceController::class, 'sendOrderMessage'])->name('messages.send');
        Route::post('/{order}/messages/read', [ECommerceController::class, 'markOrderMessagesRead'])->name('messages.read');
    });

    // Categories Management
    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', [ECommerceController::class, 'categories'])->name('index');
        Route::post('/', [ECommerceController::class, 'storeCategory'])->name('store');
        Route::put('/{category}', [ECommerceController::class, 'updateCategory'])->name('update');
        Route::delete('/{category}', [ECommerceController::class, 'deleteCategory'])->name('delete');
    });

    // 📷 (2026-12-27) รูปหลักที่ AI ไม่ให้ผ่านแต่ร้านยืนยันใช้ — รออนุมัติก่อนขึ้นขาย
    Route::prefix('photo-reviews')->name('photo-reviews.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\ProductPhotoReviewController::class, 'index'])->name('index');
        Route::post('/{review}/approve', [\App\Http\Controllers\Admin\ProductPhotoReviewController::class, 'approve'])->name('approve');
        Route::post('/{review}/reject', [\App\Http\Controllers\Admin\ProductPhotoReviewController::class, 'reject'])->name('reject');
    });

    // Reviews Management
    Route::prefix('reviews')->name('reviews.')->group(function () {
        Route::get('/', [ECommerceController::class, 'reviews'])->name('index');
        Route::post('/{review}/status', [ECommerceController::class, 'updateReviewStatus'])->name('status.update');
        Route::delete('/{review}', [ECommerceController::class, 'deleteReview'])->name('delete');
    });

    // Reports
    Route::get('/reports', [ECommerceController::class, 'reports'])->name('reports');
});

// Storefront Management (Banner, Settings)
Route::prefix('storefront')->name('storefront.')->group(function () {
    // Storefront Settings Index
    Route::get('/', [StorefrontSettingsController::class, 'index'])->name('index');

    // Theme Settings
    Route::put('/theme', [StorefrontSettingsController::class, 'updateTheme'])->name('update-theme');

    // Layout Settings
    Route::put('/layout', [StorefrontSettingsController::class, 'updateLayout'])->name('update-layout');

    // สินค้าแนะนำหน้าแรก: ดูการทำงานและปรับน้ำหนัก
    Route::prefix('home-rank')->name('home-rank.')->controller(\App\Http\Controllers\Admin\HomeRankController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
        Route::post('/refresh', 'refresh')->name('refresh');
    });

    // Banners Management
    Route::prefix('banners')->name('banners.')->group(function () {
        Route::get('/', [StorefrontSettingsController::class, 'banners'])->name('index');
        Route::get('/create', [StorefrontSettingsController::class, 'createBanner'])->name('create');
        Route::post('/', [StorefrontSettingsController::class, 'storeBanner'])->name('store');
        Route::get('/{banner}/edit', [StorefrontSettingsController::class, 'editBanner'])->name('edit');
        Route::put('/{banner}', [StorefrontSettingsController::class, 'updateBanner'])->name('update');
        Route::delete('/{banner}', [StorefrontSettingsController::class, 'destroyBanner'])->name('destroy');
        Route::post('/reorder', [StorefrontSettingsController::class, 'reorderBanners'])->name('reorder');
        Route::post('/{banner}/toggle', [StorefrontSettingsController::class, 'toggleBannerStatus'])->name('toggle');
    });

    // Vendor Stores Management (Admin จัดการร้านค้าทั้งหมด)
    Route::prefix('vendor-stores')->name('vendor-stores.')->group(function () {
        Route::get('/', [VendorStoreController::class, 'index'])->name('index');
        Route::get('/{store}', [VendorStoreController::class, 'show'])->name('show');
        Route::get('/{store}/edit', [VendorStoreController::class, 'edit'])->name('edit');
        Route::put('/{store}', [VendorStoreController::class, 'update'])->name('update');
        Route::post('/{store}/toggle-status', [VendorStoreController::class, 'toggleStatus'])->name('toggle-status');
        Route::post('/{store}/toggle-featured', [VendorStoreController::class, 'toggleFeatured'])->name('toggle-featured');
        // ⛔ (2026-09-25) ระงับ/เปิดร้านพร้อมเหตุผล (เจ้าของร้านได้รับแจ้งเตือน)
        Route::post('/{store}/suspend', [VendorStoreController::class, 'suspend'])->name('suspend');
        Route::post('/{store}/unsuspend', [VendorStoreController::class, 'unsuspend'])->name('unsuspend');
        Route::delete('/{store}', [VendorStoreController::class, 'destroy'])->name('destroy');
    });
});

// Featured Stores Management (Homepage)
Route::prefix('featured-stores')->name('featured-stores.')->group(function () {
    Route::get('/', [FeaturedStoreController::class, 'index'])->name('index');
    Route::post('/{store}/add', [FeaturedStoreController::class, 'addToFeatured'])->name('add');
    Route::delete('/{store}/remove', [FeaturedStoreController::class, 'removeFromFeatured'])->name('remove');
    Route::put('/update-order', [FeaturedStoreController::class, 'updateOrder'])->name('update-order');
});

// MLM System Management
Route::prefix('mlm')->name('mlm.')->group(function () {
    // MLM Plans - ระบบใช้แผนคอมมิชชัน Global บังคับทั้งระบบ
    // (2026-12-18) index พาไปหน้าตั้งค่า MLM — หน้าเดิมบรรยาย Binary/10 ระดับ/Placement 4 แบบ ซึ่งไม่ตรงระบบแล้ว · คงชื่อ route ไว้ให้ลิงก์เก่าใช้ได้
    Route::prefix('plans')->name('plans.')->group(function () {
        Route::get('/', [MlmPlanController::class, 'index'])->name('index');
        // Note: ปิดการใช้งาน create, store, edit, update, destroy เพราะใช้แผน Global
    });

    // MLM Members
    Route::prefix('members')->name('members.')->group(function () {
        Route::get('/', [MlmMemberController::class, 'index'])->name('index');
        Route::get('/create', [MlmMemberController::class, 'create'])->name('create');
        Route::post('/', [MlmMemberController::class, 'store'])->name('store');
        Route::get('/{member}', [MlmMemberController::class, 'show'])->name('show');
        Route::post('/{member}/status', [MlmMemberController::class, 'updateStatus'])->name('status');
        Route::post('/{member}/toggle-qualification', [MlmMemberController::class, 'toggleQualification'])->name('toggle-qualification');
        // ประเภทสมาชิก (ผู้บริโภค/นักธุรกิจ) + แม่ในผังผู้บริหาร
        Route::post('/{member}/management', [MlmMemberController::class, 'updateManagement'])->name('management');
        Route::get('/{member}/genealogy', [MlmMemberController::class, 'genealogy'])->name('genealogy');
        Route::get('/{member}/tree-data', [MlmMemberController::class, 'getTreeData'])->name('tree-data');
        Route::get('/{member}/bloodline-data', [MlmMemberController::class, 'getBloodlineData'])->name('bloodline-data');
        Route::get('/{member}/statistics', [MlmMemberController::class, 'statistics'])->name('statistics');
    });

    // MLM Commissions
    Route::prefix('commissions')->name('commissions.')->group(function () {
        Route::get('/', [MlmCommissionController::class, 'index'])->name('index');
        Route::get('/{commission}', [MlmCommissionController::class, 'show'])->name('show');
        Route::post('/approve', [MlmCommissionController::class, 'approve'])->name('approve');
        Route::post('/approve-all', [MlmCommissionController::class, 'approveAll'])->name('approve-all');
        Route::post('/{commission}/reject', [MlmCommissionController::class, 'reject'])->name('reject');
        Route::post('/pay', [MlmCommissionController::class, 'pay'])->name('pay');
        Route::post('/pay-all', [MlmCommissionController::class, 'payAll'])->name('pay-all');
        Route::post('/bulk-action', [MlmCommissionController::class, 'bulkAction'])->name('bulk-action');
    });

    // Product PV Management
    Route::prefix('product-pv')->name('product-pv.')->group(function () {
        Route::get('/', [MlmProductPvController::class, 'index'])->name('index');
        Route::get('/create', [MlmProductPvController::class, 'create'])->name('create');
        Route::post('/', [MlmProductPvController::class, 'store'])->name('store');
        Route::get('/{productPv}/edit', [MlmProductPvController::class, 'edit'])->name('edit');
        Route::put('/{productPv}', [MlmProductPvController::class, 'update'])->name('update');
        Route::delete('/{productPv}', [MlmProductPvController::class, 'destroy'])->name('destroy');
    });

    // MLM Reports & Analytics
    // (2026-12-18) index พาไปแดชบอร์ด — หน้าศูนย์รายงานเดิมเป็นตัวเลขปลอมฝังในโค้ด · เอา JSON รายงาน 7 ตัวที่ไม่มีหน้าไหนเรียกออก
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [MlmReportController::class, 'index'])->name('index');
        Route::get('/dashboard', [MlmReportController::class, 'dashboard'])->name('dashboard');
        // ตัวดูผังผู้บริหารทั้งระบบ (JSON) — แดชบอร์ด + หน้าผังผู้บริหาร
        Route::get('/management-tree', [MlmReportController::class, 'managementTree'])->name('management-tree');
        Route::get('/management-search', [MlmReportController::class, 'managementSearch'])->name('management-search');
        Route::get('/export-members', [MlmReportController::class, 'exportMembers'])->name('export-members');
        // 👑 (2026-12-18) ผังผู้บริหารแบบเดียวกับหน้าสมาชิก — เลือกดูผังของนักธุรกิจคนไหนก็ได้
        Route::get('/management', [\App\Http\Controllers\Admin\MlmManagementTreeController::class, 'index'])->name('management');
        Route::get('/management/{member}/level', [\App\Http\Controllers\Admin\MlmManagementTreeController::class, 'level'])
            ->whereNumber('member')->middleware('throttle:120,1')->name('management.level');
        Route::get('/management/{member}/search', [\App\Http\Controllers\Admin\MlmManagementTreeController::class, 'search'])
            ->whereNumber('member')->middleware('throttle:120,1')->name('management.search');
        Route::get('/export-commissions', [MlmReportController::class, 'exportCommissions'])->name('export-commissions');
    });

    // MLM Global Settings (Premium Edition)
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [MlmGlobalSettingController::class, 'index'])->name('index');
        Route::post('/preview-calculation', [MlmGlobalSettingController::class, 'previewCalculation'])->name('preview-calculation');
        Route::get('/get', [MlmGlobalSettingController::class, 'getSettings'])->name('get');
        Route::post('/update-placement', [MlmGlobalSettingController::class, 'updatePlacement'])->name('update-placement');
        // ปุ่มจัดเรียงผัง Unilevel ใหม่ถูกถอดออก — การจัดเรียงใหม่ไม่ตรงกับการวางตำแหน่งตอนสมัคร (ReferralShareService)
    });

    // MLM Genealogy Viewer (ผังผู้บริโภค PV)
    Route::get('/genealogy', [MlmPlanController::class, 'genealogy'])->name('genealogy.index');
    Route::get('/genealogy/workflow', [MlmPlanController::class, 'genealogyWorkflow'])->name('genealogy.workflow');

    // ผังผู้บริหาร (นักธุรกิจ · ค่าบริหารสายงานจาก GP) — ?member={id} เปิดที่สายของคนนั้น
    Route::get('/genealogy/management', [MlmReportController::class, 'managementPage'])->name('genealogy.management');

    // MLM Bloodline Viewer (ผังสายเลือด - แสดงเส้นทางจาก root ถึงสมาชิก)
    Route::get('/genealogy/bloodline', [MlmPlanController::class, 'bloodline'])->name('genealogy.bloodline');
    Route::get('/genealogy/bloodline/workflow', [MlmPlanController::class, 'bloodlineWorkflow'])->name('genealogy.bloodline.workflow');

    // (2026-12-18) เอาหน้า "ตัวอย่าง Placement" ออก — เป็นกลยุทธ์วาง Binary ทั้งหมด ไม่ตรงระบบที่ใช้อยู่

    // เครื่องคิดเลขคอม PV — อัตราต่อชั้น/เพดานจากค่าตั้งจริง
    Route::get('/calculator', [MlmGlobalSettingController::class, 'calculator'])->name('calculator');
});

// Icon Management
Route::prefix('icons')->name('icons.')->group(function () {
    Route::get('/', [IconController::class, 'index'])->name('index');
    Route::post('/upload', [IconController::class, 'upload'])->name('upload');
    Route::delete('/', [IconController::class, 'destroy'])->name('destroy');
    Route::get('/list', [IconController::class, 'list'])->name('list');
});

// Hotel Management
Route::prefix('hotels')->name('hotels.')->group(function () {
    // Hotel Management - Basic Routes
    Route::get('/', [HotelManagementController::class, 'index'])->name('index');
    Route::get('/create', [HotelManagementController::class, 'create'])->name('create');
    Route::post('/', [HotelManagementController::class, 'store'])->name('store');

    // Facilities Management
    Route::prefix('facilities')->name('facilities.')->group(function () {
        Route::get('/', [HotelFacilityController::class, 'index'])->name('index');
        Route::post('/', [HotelFacilityController::class, 'store'])->name('store');
        Route::put('/{id}', [HotelFacilityController::class, 'update'])->name('update');
        Route::delete('/{id}', [HotelFacilityController::class, 'destroy'])->name('destroy');
        Route::post('/reorder', [HotelFacilityController::class, 'reorder'])->name('reorder');
    });

    // Booking Management
    Route::prefix('bookings')->name('bookings.')->group(function () {
        Route::get('/', [HotelBookingManagementController::class, 'index'])->name('index');
        Route::get('/create', [HotelBookingManagementController::class, 'create'])->name('create');
        Route::post('/', [HotelBookingManagementController::class, 'store'])->name('store');
        Route::get('/calendar', [HotelBookingManagementController::class, 'calendar'])->name('calendar');
        Route::get('/analytics', [HotelBookingManagementController::class, 'analytics'])->name('analytics');
        Route::get('/export', [HotelBookingManagementController::class, 'export'])->name('export');
        Route::get('/{id}', [HotelBookingManagementController::class, 'show'])->name('show');
        Route::post('/{id}/update-status', [HotelBookingManagementController::class, 'updateStatus'])->name('update-status');
        Route::post('/{id}/cancel', [HotelBookingManagementController::class, 'cancel'])->name('cancel');
    });

    // Review Management
    Route::prefix('reviews')->name('reviews.')->group(function () {
        Route::get('/', [HotelReviewManagementController::class, 'index'])->name('index');
        Route::get('/{id}', [HotelReviewManagementController::class, 'show'])->name('show');
        Route::post('/{id}/approve', [HotelReviewManagementController::class, 'approve'])->name('approve');
        Route::post('/{id}/reject', [HotelReviewManagementController::class, 'reject'])->name('reject');
        Route::post('/{id}/toggle-featured', [HotelReviewManagementController::class, 'toggleFeatured'])->name('toggle-featured');
        Route::post('/{id}/respond', [HotelReviewManagementController::class, 'respond'])->name('respond');
        Route::delete('/{id}', [HotelReviewManagementController::class, 'destroy'])->name('destroy');
    });

    // Special Offers Management
    Route::prefix('special-offers')->name('special-offers.')->group(function () {
        Route::get('/', [HotelSpecialOfferController::class, 'index'])->name('index');
        Route::get('/create', [HotelSpecialOfferController::class, 'create'])->name('create');
        Route::post('/', [HotelSpecialOfferController::class, 'store'])->name('store');
        Route::get('/{id}', [HotelSpecialOfferController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [HotelSpecialOfferController::class, 'edit'])->name('edit');
        Route::put('/{id}', [HotelSpecialOfferController::class, 'update'])->name('update');
        Route::delete('/{id}', [HotelSpecialOfferController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/toggle-status', [HotelSpecialOfferController::class, 'toggleStatus'])->name('toggle-status');
        Route::post('/{id}/toggle-featured', [HotelSpecialOfferController::class, 'toggleFeatured'])->name('toggle-featured');
    });

    // Hotel Management - Individual Hotel Routes (must come after specific prefixes)
    Route::get('/{id}', [HotelManagementController::class, 'show'])->name('show');
    Route::get('/{id}/edit', [HotelManagementController::class, 'edit'])->name('edit');
    Route::put('/{id}', [HotelManagementController::class, 'update'])->name('update');
    Route::delete('/{id}', [HotelManagementController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/toggle-status', [HotelManagementController::class, 'toggleStatus'])->name('toggle-status');
    Route::post('/{id}/toggle-featured', [HotelManagementController::class, 'toggleFeatured'])->name('toggle-featured');

    // Room Type Management
    Route::prefix('{hotelId}/rooms')->name('rooms.')->group(function () {
        Route::get('/', [RoomTypeManagementController::class, 'index'])->name('index');
        Route::get('/create', [RoomTypeManagementController::class, 'create'])->name('create');
        Route::post('/', [RoomTypeManagementController::class, 'store'])->name('store');
        Route::get('/{roomTypeId}', [RoomTypeManagementController::class, 'show'])->name('show');
        Route::get('/{roomTypeId}/edit', [RoomTypeManagementController::class, 'edit'])->name('edit');
        Route::put('/{roomTypeId}', [RoomTypeManagementController::class, 'update'])->name('update');
        Route::delete('/{roomTypeId}', [RoomTypeManagementController::class, 'destroy'])->name('destroy');
        Route::get('/{roomTypeId}/availability', [RoomTypeManagementController::class, 'availability'])->name('availability');
        Route::post('/{roomTypeId}/availability', [RoomTypeManagementController::class, 'updateAvailability'])->name('availability.update');
    });
});

// Floating Tools Management
Route::prefix('floating-tools')->name('floating-tools.')->group(function () {
    Route::get('/', [FloatingToolsController::class, 'index'])->name('index');
    Route::post('/', [FloatingToolsController::class, 'update'])->name('update');
});

// Developer Release Manager (IP-locked, Developer Only)
Route::prefix('dev/releases')->middleware(DevMode::class)->name('dev.releases.')->group(function () {
    Route::get('/', [DevReleaseController::class, 'index'])->name('index');
    Route::post('/create', [DevReleaseController::class, 'create'])->name('create');
    Route::post('/{tag}/publish', [DevReleaseController::class, 'publish'])->name('publish');
    Route::delete('/{tag}/delete', [DevReleaseController::class, 'delete'])->name('delete');
    Route::get('/refresh', [DevReleaseController::class, 'refresh'])->name('refresh');
    Route::get('/realtime', [DevReleaseController::class, 'realtimeInfo'])->name('realtime');
});

// Ticket Support System
Route::prefix('tickets')->name('tickets.')->group(function () {
    // Dashboard & Analytics
    Route::get('/', [TicketController::class, 'index'])->name('index');
    Route::get('/analytics', [TicketController::class, 'analytics'])->name('analytics');
    Route::get('/ratings', [TicketController::class, 'ratings'])->name('ratings');

    // Settings (must be before /{ticket})
    Route::get('/settings', [TicketController::class, 'settings'])->name('settings');
    Route::put('/settings', [TicketController::class, 'updateSettings'])->name('settings.update');

    // Categories Management (must be before /{ticket})
    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', [TicketController::class, 'categories'])->name('index');
        Route::post('/', [TicketController::class, 'storeCategory'])->name('store');
        Route::put('/{id}', [TicketController::class, 'updateCategoryData'])->name('update');
        Route::delete('/{id}', [TicketController::class, 'destroyCategory'])->name('destroy');
    });

    // Canned Responses Management (must be before /{ticket})
    Route::prefix('canned-responses')->name('canned-responses.')->group(function () {
        Route::get('/', [TicketController::class, 'cannedResponses'])->name('index');
        Route::post('/', [TicketController::class, 'storeCannedResponse'])->name('store');
        Route::put('/{id}', [TicketController::class, 'updateCannedResponse'])->name('update');
        Route::delete('/{id}', [TicketController::class, 'destroyCannedResponse'])->name('destroy');
    });

    // SLA Policies Management (must be before /{ticket})
    Route::prefix('sla-policies')->name('sla-policies.')->group(function () {
        Route::get('/', [TicketController::class, 'slaPolicies'])->name('index');
        Route::post('/', [TicketController::class, 'storeSlaPolicy'])->name('store');
        Route::put('/{id}', [TicketController::class, 'updateSlaPolicy'])->name('update');
        Route::delete('/{id}', [TicketController::class, 'destroySlaPolicy'])->name('destroy');
    });

    // Assignment Rules Management (must be before /{ticket})
    Route::prefix('assignment-rules')->name('assignment-rules.')->group(function () {
        Route::get('/', [TicketController::class, 'assignmentRules'])->name('index');
        Route::post('/', [TicketController::class, 'storeAssignmentRule'])->name('store');
        Route::put('/{id}', [TicketController::class, 'updateAssignmentRule'])->name('update');
        Route::delete('/{id}', [TicketController::class, 'destroyAssignmentRule'])->name('destroy');
        Route::post('/{id}/toggle', [TicketController::class, 'toggleAssignmentRule'])->name('toggle');
    });

    // Knowledge Base Articles Management (must be before /{ticket})
    Route::prefix('kb-articles')->name('kb-articles.')->group(function () {
        Route::get('/', [TicketController::class, 'kbArticles'])->name('index');
        Route::get('/create', [TicketController::class, 'createKbArticle'])->name('create');
        Route::post('/', [TicketController::class, 'storeKbArticle'])->name('store');
        Route::get('/{id}/edit', [TicketController::class, 'editKbArticle'])->name('edit');
        Route::put('/{id}', [TicketController::class, 'updateKbArticle'])->name('update');
        Route::delete('/{id}', [TicketController::class, 'destroyKbArticle'])->name('destroy');
        Route::post('/{id}/toggle', [TicketController::class, 'toggleKbArticle'])->name('toggle');
    });

    // Ticket Operations (MUST BE LAST - dynamic routes catch everything)
    Route::get('/{ticket}', [TicketController::class, 'show'])->name('show');
    Route::post('/{ticket}/reply', [TicketController::class, 'reply'])->name('reply');
    Route::post('/{ticket}/assign', [TicketController::class, 'assign'])->name('assign');
    Route::put('/{ticket}/status', [TicketController::class, 'updateStatus'])->name('update-status');
    Route::put('/{ticket}/priority', [TicketController::class, 'updatePriority'])->name('update-priority');
    Route::put('/{ticket}/category', [TicketController::class, 'updateCategory'])->name('update-category');
    Route::post('/{ticket}/merge', [TicketController::class, 'merge'])->name('merge');
    Route::post('/{ticket}/link', [TicketController::class, 'link'])->name('link');
    Route::delete('/{ticket}', [TicketController::class, 'destroy'])->name('destroy');
});

// Tarot Reading Management
Route::prefix('tarot')->name('tarot.')->group(function () {
    // Dashboard
    Route::get('/', [TarotManagementController::class, 'index'])->name('index');
    Route::get('/analytics', [TarotManagementController::class, 'analytics'])->name('analytics');

    // Tarot Cards Management
    Route::prefix('cards')->name('cards.')->group(function () {
        Route::get('/', [TarotManagementController::class, 'cardsIndex'])->name('index');
        Route::get('/create', [TarotManagementController::class, 'cardsCreate'])->name('create');
        Route::post('/', [TarotManagementController::class, 'cardsStore'])->name('store');
        Route::get('/{id}/edit', [TarotManagementController::class, 'cardsEdit'])->name('edit');
        Route::put('/{id}', [TarotManagementController::class, 'cardsUpdate'])->name('update');
        Route::delete('/{id}', [TarotManagementController::class, 'cardsDestroy'])->name('destroy');
        // AJAX upload endpoint
        Route::post('/{id}/upload-image', [TarotManagementController::class, 'cardsUploadImage'])->name('upload-image');
    });

    // Categories Management
    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', [TarotManagementController::class, 'categoriesIndex'])->name('index');
        Route::get('/create', [TarotManagementController::class, 'categoriesCreate'])->name('create');
        Route::post('/', [TarotManagementController::class, 'categoriesStore'])->name('store');
        Route::get('/{id}/edit', [TarotManagementController::class, 'categoriesEdit'])->name('edit');
        Route::put('/{id}', [TarotManagementController::class, 'categoriesUpdate'])->name('update');
        Route::delete('/{id}', [TarotManagementController::class, 'categoriesDestroy'])->name('destroy');
    });

    // Card Back Images Management
    Route::prefix('card-backs')->name('card-backs.')->group(function () {
        Route::get('/', [TarotManagementController::class, 'cardBacksIndex'])->name('index');
        Route::post('/', [TarotManagementController::class, 'cardBacksStore'])->name('store');
        Route::post('/{id}/set-default', [TarotManagementController::class, 'cardBacksSetDefault'])->name('set-default');
        Route::delete('/{id}', [TarotManagementController::class, 'cardBacksDestroy'])->name('destroy');
    });

    // Spread Types Management
    Route::prefix('spread-types')->name('spread-types.')->group(function () {
        Route::get('/', [TarotManagementController::class, 'spreadTypesIndex'])->name('index');
    });

    // Interpretations Management - จัดการคำทำนายตามหมวดหมู่
    Route::prefix('interpretations')->name('interpretations.')->group(function () {
        Route::get('/', [TarotManagementController::class, 'interpretationsIndex'])->name('index');
        Route::get('/{id}/edit', [TarotManagementController::class, 'interpretationsEdit'])->name('edit');
        Route::put('/{id}', [TarotManagementController::class, 'interpretationsUpdate'])->name('update');
        Route::post('/{id}/copy-defaults', [TarotManagementController::class, 'interpretationsCopyDefaults'])->name('copy-defaults');
        Route::post('/copy-all-defaults', [TarotManagementController::class, 'interpretationsCopyAllDefaults'])->name('copy-all-defaults');
    });

    // Readings Management
    Route::prefix('readings')->name('readings.')->group(function () {
        Route::get('/', [TarotManagementController::class, 'readingsIndex'])->name('index');
        Route::get('/{id}', [TarotManagementController::class, 'readingsShow'])->name('show');
        Route::delete('/{id}', [TarotManagementController::class, 'readingsDestroy'])->name('destroy');
    });

    // Settings
    Route::get('/settings', [TarotManagementController::class, 'settings'])->name('settings');
    Route::put('/settings', [TarotManagementController::class, 'settingsUpdate'])->name('settings.update');
});

// Cryptocurrency Payment Gateway Management
Route::prefix('crypto')->name('crypto.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [CryptoManagementController::class, 'dashboard'])->name('dashboard');

    // Withdrawal Management - Direct route for backward compatibility
    Route::get('/withdrawals', [CryptoManagementController::class, 'withdrawals'])->name('withdrawals');

    // Withdrawal actions
    Route::post('/withdrawals/{id}/approve', [CryptoManagementController::class, 'approveWithdrawal'])->name('withdrawals.approve');
    Route::post('/withdrawals/{id}/reject', [CryptoManagementController::class, 'rejectWithdrawal'])->name('withdrawals.reject');
    Route::post('/withdrawals/{id}/resolve', [CryptoManagementController::class, 'resolveSendReview'])->whereNumber('id')->name('withdrawals.resolve');

    // Transaction Monitor
    Route::get('/transactions', [CryptoManagementController::class, 'transactions'])->name('transactions');

    // Wallet Management
    Route::get('/wallets', [CryptoManagementController::class, 'wallets'])->name('wallets');

    // Currency Management - Direct route for backward compatibility
    Route::get('/currencies', [CryptoManagementController::class, 'currencies'])->name('currencies');
    Route::put('/currencies/{id}', [CryptoManagementController::class, 'updateCurrency'])->name('currencies.update');

    // Manual Operations
    Route::post('/scan-deposits', [CryptoManagementController::class, 'scanDeposits'])->name('scan-deposits');
    Route::post('/process-withdrawals', [CryptoManagementController::class, 'processWithdrawals'])->name('process-withdrawals');

    // System Settings - Direct route for backward compatibility
    Route::get('/settings', [CryptoManagementController::class, 'settings'])->name('settings');
    Route::post('/settings', [CryptoManagementController::class, 'updateSettings'])->name('settings.update');

    // HD Wallet Management (Hierarchical Deterministic Wallets)
    Route::prefix('hd-wallets')->name('hd-wallets.')->group(function () {
        // Overview
        Route::get('/', [HDWalletManagementController::class, 'index'])->name('index');
        Route::get('/export', [HDWalletManagementController::class, 'export'])->name('export');

        // Master Wallets
        Route::get('/master', [HDWalletManagementController::class, 'masterWallets'])->name('master');
        Route::get('/master/{masterWalletId}/children', [HDWalletManagementController::class, 'childWallets'])->name('master.children');

        // User Wallets
        Route::get('/user/{userId}', [HDWalletManagementController::class, 'userWallets'])->name('user');

        // Wallet Details
        Route::get('/{id}', [HDWalletManagementController::class, 'show'])->name('show');

        // Wallet Actions
        Route::post('/{id}/lock', [HDWalletManagementController::class, 'lockWallet'])->name('lock');
        Route::post('/{id}/unlock', [HDWalletManagementController::class, 'unlockWallet'])->name('unlock');
        Route::post('/{id}/suspend', [HDWalletManagementController::class, 'suspendWallet'])->name('suspend');
        Route::post('/{id}/reactivate', [HDWalletManagementController::class, 'reactivateWallet'])->name('reactivate');
    });
});

// TPIX Native Blockchain Management
Route::prefix('tpix')->name('tpix.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [TPIXController::class, 'dashboard'])->name('dashboard');

    // Network Status
    Route::get('/network-status', [TPIXController::class, 'networkStatus'])->name('network-status');

    // Wallets
    Route::get('/wallets', [TPIXController::class, 'wallets'])->name('wallets');

    // Transactions
    Route::get('/transactions', [TPIXController::class, 'transactions'])->name('transactions');
    Route::get('/transactions/{id}', [TPIXController::class, 'transactionDetails'])->name('transactions.details');

    // 🪙 (2026-10-31) คิวถอน TPIX — แอดมินโอนเหรียญเองแล้วบันทึก tx hash หรือปฏิเสธพร้อมคืนยอด
    Route::prefix('withdrawals')->name('withdrawals.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\TpixWithdrawalAdminController::class, 'index'])->name('index');
        Route::post('/{id}/confirm', [\App\Http\Controllers\Admin\TpixWithdrawalAdminController::class, 'confirm'])->whereNumber('id')->name('confirm');
        Route::post('/{id}/reject', [\App\Http\Controllers\Admin\TpixWithdrawalAdminController::class, 'reject'])->whereNumber('id')->name('reject');
    });

    // Settings
    Route::get('/settings', [TPIXController::class, 'settings'])->name('settings');
    Route::put('/settings', [TPIXController::class, 'updateSettings'])->name('update-settings');

    // API endpoint for checking blockchain connection
    Route::get('/check-connection', [TPIXController::class, 'checkConnection'])->name('check-connection');
});

// 🪙 (2026-10-13) รับชำระด้วยเหรียญ TPIX (เชน 4289) — ตั้งค่า + รายการชำระ + ตรวจซ้ำบนเชน
Route::prefix('tpix-pay')->name('tpix-pay.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\TpixPayAdminController::class, 'index'])->name('index');
    // 📊 (2026-10-16) รายงาน + กราฟ + ส่งออก CSV
    Route::get('/reports', [\App\Http\Controllers\Admin\TpixPayAdminController::class, 'reports'])->name('reports');
    Route::get('/export', [\App\Http\Controllers\Admin\TpixPayAdminController::class, 'export'])->middleware('throttle:10,1,admin-tpix-export')->name('export');
    Route::post('/settings', [\App\Http\Controllers\Admin\TpixPayAdminController::class, 'update'])->name('update');
    Route::post('/{id}/recheck', [\App\Http\Controllers\Admin\TpixPayAdminController::class, 'recheck'])->whereNumber('id')->middleware('throttle:30,1,admin-tpix-recheck')->name('recheck');
    Route::post('/{id}/approve', [\App\Http\Controllers\Admin\TpixPayAdminController::class, 'approve'])->whereNumber('id')->middleware('throttle:30,1,admin-tpix-approve')->name('approve');
});

// TPIX Token Management
Route::prefix('tokens')->name('tokens.')->group(function () {
    // Token List & Overview
    Route::get('/', [TokenManagementController::class, 'index'])->name('index');
    // นำเข้าจาก CoinMarketCap (ต้องอยู่ก่อน /{id})
    Route::get('/import-cmc', [TokenManagementController::class, 'showImportCMC'])->name('import-cmc');
    Route::post('/import-cmc', [TokenManagementController::class, 'importFromCMC'])->name('import-cmc.store');
    Route::get('/{id}', [TokenManagementController::class, 'show'])->name('show');

    // Token Approval & Verification
    Route::post('/{id}/approve', [TokenManagementController::class, 'approve'])->name('approve');
    Route::post('/{id}/reject', [TokenManagementController::class, 'reject'])->name('reject');
    Route::post('/{id}/verify', [TokenManagementController::class, 'verify'])->name('verify');
    Route::post('/{id}/feature', [TokenManagementController::class, 'feature'])->name('feature');
    Route::post('/{id}/unfeature', [TokenManagementController::class, 'unfeature'])->name('unfeature');

    // Coin Control Operations
    Route::post('/{id}/mint', [TokenManagementController::class, 'mint'])->name('mint');
    Route::post('/{id}/burn', [TokenManagementController::class, 'burn'])->name('burn');
    Route::post('/{id}/freeze-address', [TokenManagementController::class, 'freezeAddress'])->name('freeze-address');
    Route::post('/{id}/unfreeze-address', [TokenManagementController::class, 'unfreezeAddress'])->name('unfreeze-address');
    Route::post('/{id}/pause', [TokenManagementController::class, 'pause'])->name('pause');
    Route::post('/{id}/unpause', [TokenManagementController::class, 'unpause'])->name('unpause');

    // CoinMarketCap Integration
    Route::post('/{id}/sync-cmc', [TokenManagementController::class, 'syncWithCMC'])->name('sync-cmc');
    Route::post('/{id}/link-cmc', [TokenManagementController::class, 'linkCMC'])->name('link-cmc');

    // Token Settings
    Route::get('/{id}/edit', [TokenManagementController::class, 'edit'])->name('edit');
    Route::put('/{id}', [TokenManagementController::class, 'update'])->name('update');
});

// =====================================================
// Mobile App Management (Standalone App - 3 อย่างเท่านั้น)
// Admin ควบคุมได้: Push Notifications, Banner โฆษณา, Device Analytics
// =====================================================
Route::prefix('mobile-app')->name('mobile-app.')->group(function () {
    // Dashboard รวม
    Route::get('/', [MobileAppController::class, 'index'])->name('index');

    // 1. Push Notifications
    Route::prefix('push')->name('push.')->group(function () {
        Route::get('/', [MobileAppController::class, 'pushIndex'])->name('index');
        Route::get('/create', [MobileAppController::class, 'pushCreate'])->name('create');
        Route::post('/', [MobileAppController::class, 'pushStore'])->name('store');
        Route::get('/{push}', [MobileAppController::class, 'pushShow'])->name('show');
    });

    // 2. Banner โฆษณา
    // 🖼️ (2026-09-26) หน้าดู/สร้าง/แก้ย้ายไป "แบนเนอร์แคมเปญแอป" (admin.app-banners.*, ธีม V4) — ตารางเดียวกัน
    //    ชื่อ route เดิมคงไว้ให้ลิงก์เก่าใช้ได้ แต่ redirect ไปหน้าใหม่
    Route::prefix('banners')->name('banners.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'legacyIndex'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'legacyCreate'])->name('create');
        Route::post('/', [MobileAppController::class, 'bannersStore'])->name('store');
        Route::get('/{banner}/edit', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'legacyEdit'])->name('edit');
        Route::put('/{banner}', [MobileAppController::class, 'bannersUpdate'])->name('update');
        Route::delete('/{banner}', [MobileAppController::class, 'bannersDestroy'])->name('destroy');
        Route::post('/{banner}/toggle', [MobileAppController::class, 'bannersToggle'])->name('toggle');
        Route::post('/reorder', [MobileAppController::class, 'bannersReorder'])->name('reorder');
    });

    // 3. Device Analytics
    Route::prefix('analytics')->name('analytics.')->group(function () {
        Route::get('/', [MobileAppController::class, 'analytics'])->name('index');
        Route::get('/export', [MobileAppController::class, 'exportAnalytics'])->name('export');
    });
});

// =====================================================
// 🖼️ (2026-09-26) แบนเนอร์แคมเปญแอป (ตาราง mobile_banners) — หน้า V4 + พรีวิวกรอบมือถือ
//    แอปอ่านผ่าน GET /api/v1/banners?placement=home|taladsod|rider|merchant
// =====================================================
Route::prefix('app-banners')->name('app-banners.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'store'])->name('store');
    Route::post('/reorder', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'reorder'])->name('reorder');
    Route::get('/{banner}/edit', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'edit'])->whereNumber('banner')->name('edit');
    Route::put('/{banner}', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'update'])->whereNumber('banner')->name('update');
    Route::delete('/{banner}', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'destroy'])->whereNumber('banner')->name('destroy');
    Route::post('/{banner}/toggle', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'toggle'])->whereNumber('banner')->name('toggle');
    Route::post('/{banner}/move', [\App\Http\Controllers\Admin\AppCampaignBannerController::class, 'move'])->whereNumber('banner')->name('move');
});

// =====================================================
// 💰 (2026-09-26) ส่วนแบ่งรายได้ & GP — แคมเปญฟรีค่า GP / GP มาตรฐาน / ส่วนแบ่งไรเดอร์ / VAT / ค่าแนะนำ
//    ทุกการแก้บันทึกประวัติ (accounting_activity_logs) · ตัวจำลองใช้ PricingEngine ตัวจริง
// =====================================================
// 🧾 (2026-12-19) คำขอใบกำกับภาษีของร้านที่จด VAT — VAT ที่แพลตฟอร์มชำระแทนร้าน
Route::prefix('tax-invoices')->name('tax-invoices.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\TaxInvoiceRequestController::class, 'index'])->name('index');
    Route::get('/{taxInvoice}', [\App\Http\Controllers\Admin\TaxInvoiceRequestController::class, 'show'])->name('show');
    Route::post('/{taxInvoice}/issue', [\App\Http\Controllers\Admin\TaxInvoiceRequestController::class, 'issue'])->name('issue');
    Route::post('/{taxInvoice}/reject', [\App\Http\Controllers\Admin\TaxInvoiceRequestController::class, 'reject'])->name('reject');
});

// 🧾 (2026-12-27) หนังสือรับรอง 50 ทวิ + ไฟล์ ภ.ง.ด.3/53 (สิทธิ์ approve_withdrawals ตรวจใน controller)
Route::prefix('withholding-certificates')->name('withholding-certificates.')->controller(\App\Http\Controllers\Admin\WithholdingCertificateController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/payer', 'savePayer')->name('payer');
    Route::get('/export/{kind}', 'export')->whereIn('kind', ['individual', 'company'])->middleware('throttle:20,1')->name('export');
    Route::get('/{certificate}', 'show')->whereNumber('certificate')->name('show');
    Route::post('/{certificate}/reissue', 'reissue')->whereNumber('certificate')->name('reissue');
});

Route::prefix('pricing')->name('pricing.')->group(function () {
    Route::get('/settings', [\App\Http\Controllers\Admin\PricingSettingsController::class, 'index'])->name('settings');
    Route::post('/settings', [\App\Http\Controllers\Admin\PricingSettingsController::class, 'update'])->name('settings.update');
    Route::post('/simulate', [\App\Http\Controllers\Admin\PricingSettingsController::class, 'simulate'])
        ->middleware('throttle:120,1,admin-pricing-simulate')
        ->name('simulate');

    // (2026-12-16) แบ่งค่า GP: แพลตฟอร์ม / CEO / ฝ่ายบริหาร / ผังบริหารสายงาน + กระเป๋ากลาง
    Route::get('/gp-split', [\App\Http\Controllers\Admin\GpSplitSettingsController::class, 'index'])->name('gp-split');
    Route::post('/gp-split', [\App\Http\Controllers\Admin\GpSplitSettingsController::class, 'update'])->name('gp-split.update');
    // (2026-12-23) ย้าย/ปล่อยเขตที่คนยังไม่ได้รับอนุมัติถืออยู่
    Route::post('/gp-split/zones', [\App\Http\Controllers\Admin\GpSplitSettingsController::class, 'reassignZones'])
        ->middleware('throttle:60,1,admin-gp-split-zones')
        ->name('gp-split.zones');
    // (2026-12-30) เกณฑ์คุณสมบัติผู้จัดการเขต
    Route::post('/gp-split/zone-rules', [\App\Http\Controllers\Admin\GpSplitSettingsController::class, 'saveZoneRules'])
        ->middleware('throttle:30,1,admin-gp-split-zone-rules')
        ->name('gp-split.zone-rules');
    // (2026-12-18) ประวัติส่วนแบ่ง GP ทั้งหมด — กรอง/แบ่งหน้า · ?export=csv = ส่งออก CSV
    Route::get('/gp-split/payouts', [\App\Http\Controllers\Admin\GpSplitSettingsController::class, 'payouts'])->name('gp-split.payouts');
    // (2026-12-23) กองคีย์แมนรายอำเภอ — ออเดอร์ในเขต GP และใครได้ รวมกันเท่ากองพอดี
    Route::get('/gp-split/zone-totals', [\App\Http\Controllers\Admin\GpSplitSettingsController::class, 'zoneTotals'])->name('gp-split.zone-totals');
    // (2026-12-18) ช่องค้นหาผู้ใช้สำหรับเลือก CEO / ฝ่ายบริหาร (ชื่อ/อีเมล/เบอร์/รหัสสมาชิก/ไอดี) — JSON สูงสุด 10 คน
    Route::get('/gp-split/users', [\App\Http\Controllers\Admin\GpSplitSettingsController::class, 'searchUsers'])
        ->middleware('throttle:120,1,admin-gp-split-users')
        ->name('gp-split.users');
});

// =====================================================
// 🎥 (2026-12-16) ไลฟ์สดขายของ — สวิตช์เปิด/ปิด, Cloudflare Stream, ขีดจำกัด, ค่าบริการส่งต่อ, สั่งจบไลฟ์
// =====================================================
Route::prefix('live')->name('live.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\LiveAdminController::class, 'index'])->name('index');
    Route::post('/settings', [\App\Http\Controllers\Admin\LiveAdminController::class, 'update'])->name('update');
    Route::post('/{session}/end', [\App\Http\Controllers\Admin\LiveAdminController::class, 'end'])->whereNumber('session')->name('end');
});

// =====================================================
// 🎁 ทิป & สติ๊กเกอร์ของขวัญ (2026-12-19) — ค่าตั้ง · แคตตาล็อก · สมุดบัญชีการส่ง
// =====================================================
Route::prefix('gifts')->name('gifts.')->controller(\App\Http\Controllers\Admin\GiftAdminController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/settings', 'updateSettings')->name('settings.update');
    Route::post('/items', 'storeItem')->name('items.store');
    Route::put('/items/{item}', 'updateItem')->whereNumber('item')->name('items.update');
    Route::delete('/items/{item}', 'destroyItem')->whereNumber('item')->name('items.destroy');
    // 🏅 ของแต่งเกียรติยศ (2026-12-20) — แคตตาล็อก · ใครมีอะไร · เพิกถอน (ลบ/ปิดขายใช้ items.destroy เดิม)
    Route::get('/cosmetics', 'cosmetics')->name('cosmetics.index');
    Route::post('/cosmetics', 'storeCosmetic')->name('cosmetics.store');
    Route::put('/cosmetics/{item}', 'updateCosmetic')->whereNumber('item')->name('cosmetics.update');
    Route::post('/cosmetics/owned/{cosmetic}/revoke', 'revokeCosmetic')->whereNumber('cosmetic')->name('cosmetics.revoke');
});

// =====================================================
// Deprecated: App Management (เก่า - ไม่ใช้แล้ว)
// แอพเป็น Standalone - การตั้งค่าอยู่ในแอพโดยตรง
// =====================================================
// Route::prefix('app-management')->name('app-management.')->group(function () { ... });

// Video Reward System Admin
Route::prefix('video-rewards')->name('video-rewards.')->group(function () {
    // Dashboard & Statistics
    Route::get('/dashboard', [VideoRewardAdminController::class, 'dashboard'])->name('dashboard');

    // Coin Exchange Management
    Route::get('/exchange-requests', [VideoRewardAdminController::class, 'exchangeRequests'])->name('exchange.requests');
    Route::post('/exchange-requests/{requestId}/approve', [VideoRewardAdminController::class, 'approveExchange'])->name('exchange.approve');
    Route::post('/exchange-requests/{requestId}/reject', [VideoRewardAdminController::class, 'rejectExchange'])->name('exchange.reject');

    // Channel Management
    Route::get('/channels', [VideoRewardAdminController::class, 'channels'])->name('channels.index');
    Route::post('/channels', [VideoRewardAdminController::class, 'storeChannel'])->name('channels.store');
    Route::put('/channels/{channelId}', [VideoRewardAdminController::class, 'updateChannel'])->name('channels.update');

    // Video Management
    Route::get('/videos', [VideoRewardAdminController::class, 'videos'])->name('videos.index');
    Route::post('/videos', [VideoRewardAdminController::class, 'storeVideo'])->name('videos.store');
    Route::put('/videos/{videoId}', [VideoRewardAdminController::class, 'updateVideo'])->name('videos.update');

    // Quest Management
    Route::get('/quests', [VideoRewardAdminController::class, 'quests'])->name('quests.index');
    Route::post('/quests', [VideoRewardAdminController::class, 'storeQuest'])->name('quests.store');
    Route::put('/quests/{questId}', [VideoRewardAdminController::class, 'updateQuest'])->name('quests.update');

    // Exchange Rate Management
    Route::get('/exchange-rates', [VideoRewardAdminController::class, 'exchangeRates'])->name('exchange-rates.index');
    Route::put('/exchange-rates/{rateId}', [VideoRewardAdminController::class, 'updateExchangeRate'])->name('exchange-rates.update');
});

// Hotel Owner Management (Super Admin)
Route::prefix('hotel-owners')->name('hotel-owners.')->group(function () {
    // Web routes (return views)
    Route::get('/', [HotelOwnerController::class, 'index'])->name('index');
    Route::get('/create', [HotelOwnerController::class, 'create'])->name('create');
    Route::post('/', [HotelOwnerController::class, 'store'])->name('store');
    Route::get('/{id}', [HotelOwnerController::class, 'show'])->name('show');
    Route::get('/{id}/edit', [HotelOwnerController::class, 'edit'])->name('edit');
    Route::put('/{id}', [HotelOwnerController::class, 'update'])->name('update');
    Route::delete('/{id}', [HotelOwnerController::class, 'destroy'])->name('destroy');

    // API routes (return JSON for AJAX)
    Route::post('/{id}/block', [HotelOwnerController::class, 'block'])->name('block');
    Route::post('/{id}/unblock', [HotelOwnerController::class, 'unblock'])->name('unblock');
    Route::post('/{id}/assign-hotel', [HotelOwnerController::class, 'assignHotel'])->name('assign-hotel');
    Route::delete('/{id}/unassign-hotel', [HotelOwnerController::class, 'unassignHotel'])->name('unassign-hotel');
    Route::get('/api/statistics', [HotelOwnerController::class, 'statistics'])->name('api.statistics');
});

// ========================================
// SMART SLIDER PRO SYSTEM
// ========================================

// ========================================
// AI GEN - IMAGE & VIDEO GENERATION SYSTEM
// ========================================

Route::prefix('ai-gen')->name('ai-gen.')->group(function () {
    // Dashboard

    // Providers Management
    Route::get('/providers', [AiGenAdminController::class, 'providers'])->name('providers.index');
    Route::post('/providers', [AiGenAdminController::class, 'createProvider'])->name('providers.store');
    Route::put('/providers/{providerId}', [AiGenAdminController::class, 'updateProvider'])->name('providers.update');
    Route::post('/providers/{providerId}/config', [AiGenAdminController::class, 'updateProviderConfig'])->name('providers.config');
    Route::post('/providers/{providerId}/test', [AiGenAdminController::class, 'testProvider'])->name('providers.test');
    Route::delete('/providers/{providerId}', [AiGenAdminController::class, 'deleteProvider'])->name('providers.destroy');

    // Packages Management

    // Quotas Management

    // Usage Logs & Analytics

    // Generations Gallery

    // Subscriptions

    // Settings (Wallet, Pricing, General)
    Route::get('/settings', [AiGenAdminController::class, 'settings'])->name('settings');
    Route::post('/settings', [AiGenAdminController::class, 'saveSettings'])->name('settings.save');

    // Promotions Management

    // Storage Management (จัดการพื้นที่เก็บภาพ)
    Route::get('/storage/info', [AiGenAdminController::class, 'storageInfo'])->name('storage.info');
    Route::post('/storage/cleanup', [AiGenAdminController::class, 'storageCleanup'])->name('storage.cleanup');
});

// Recruit Template Management Routes
Route::prefix('recruit-templates')->name('recruit-templates.')->group(function () {
    Route::get('/', [RecruitTemplateController::class, 'index'])->name('index');
    Route::get('/create', [RecruitTemplateController::class, 'create'])->name('create');
    Route::post('/', [RecruitTemplateController::class, 'store'])->name('store');
    Route::get('/{recruitTemplate}', [RecruitTemplateController::class, 'show'])->name('show');
    Route::get('/{recruitTemplate}/edit', [RecruitTemplateController::class, 'edit'])->name('edit');
    Route::put('/{recruitTemplate}', [RecruitTemplateController::class, 'update'])->name('update');
    Route::delete('/{recruitTemplate}', [RecruitTemplateController::class, 'destroy'])->name('destroy');
    Route::post('/{recruitTemplate}/set-default', [RecruitTemplateController::class, 'setDefault'])->name('set-default');
    Route::post('/{recruitTemplate}/toggle-active', [RecruitTemplateController::class, 'toggleActive'])->name('toggle-active');
    Route::get('/{recruitTemplate}/preview', [RecruitTemplateController::class, 'preview'])->name('preview');
});

// คลังสื่อการตลาด: เอกสารให้สมาชิกโหลด + คลิปช่องไทยพร้อม (2026-12-23)
Route::controller(\App\Http\Controllers\Admin\MarketingLibraryController::class)->prefix('marketing-library')->name('marketing-library.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->middleware('throttle:30,1,marketing-library-save')->name('store');
    Route::get('/{material}/edit', 'edit')->whereNumber('material')->name('edit');
    Route::put('/{material}', 'update')->whereNumber('material')->middleware('throttle:30,1,marketing-library-save')->name('update');
    Route::post('/{material}/toggle', 'toggle')->whereNumber('material')->name('toggle');
    Route::delete('/{material}', 'destroy')->whereNumber('material')->name('destroy');
});

// =====================================
// TPIX Native Coin Deployment Wizard
// =====================================
Route::prefix('tpix/deployment')->name('tpix.deployment.')->group(function () {
    // Index & Management
    Route::get('/', [TpixDeploymentController::class, 'index'])->name('index');
    Route::get('/create', [TpixDeploymentController::class, 'create'])->name('create');
    Route::post('/', [TpixDeploymentController::class, 'store'])->name('store');

    // Tutorial Route - คู่มือการ Deploy TPIX สู่ Blockchain จริง
    Route::get('/tutorial', [TpixDeploymentController::class, 'tutorial'])->name('tutorial');

    // Wizard Routes (แยกตาม slug)
    Route::prefix('{slug}')->group(function () {
        // Main Wizard (Redirect to current step)
        Route::get('/', [TpixDeploymentController::class, 'wizard'])->name('wizard');

        // Step 1: Prerequisites Check
        Route::get('/step-1', [TpixDeploymentController::class, 'step1'])->name('step1');
        Route::post('/step-1', [TpixDeploymentController::class, 'saveStep1'])->name('step1.save');

        // Step 2: Token Configuration
        Route::get('/step-2', [TpixDeploymentController::class, 'step2'])->name('step2');
        Route::post('/step-2', [TpixDeploymentController::class, 'saveStep2'])->name('step2.save');

        // Step 3: Tokenomics
        Route::get('/step-3', [TpixDeploymentController::class, 'step3'])->name('step3');
        Route::post('/step-3', [TpixDeploymentController::class, 'saveStep3'])->name('step3.save');

        // Step 4: Smart Contract
        Route::get('/step-4', [TpixDeploymentController::class, 'step4'])->name('step4');
        Route::post('/step-4', [TpixDeploymentController::class, 'saveStep4'])->name('step4.save');

        // Payment Confirmation & Processing
        Route::get('/payment', [TpixDeploymentController::class, 'showPaymentConfirmation'])->name('payment');
        Route::post('/payment', [TpixDeploymentController::class, 'processPayment'])->name('payment.process');
        Route::post('/payment/verify', [TpixDeploymentController::class, 'verifyPayment'])->name('payment.verify');
        Route::post('/payment/refund', [TpixDeploymentController::class, 'refundPayment'])->name('payment.refund');

        // Step 5: Deploy & Verify
        Route::get('/step-5', [TpixDeploymentController::class, 'step5'])->name('step5');
        Route::post('/step-5/deploy', [TpixDeploymentController::class, 'deployContract'])->name('step5.deploy');
        Route::post('/step-5/verify', [TpixDeploymentController::class, 'verifyContract'])->name('step5.verify');

        // Step 6: DEX Integration
        Route::get('/step-6', [TpixDeploymentController::class, 'step6'])->name('step6');
        Route::post('/step-6/create-pool', [TpixDeploymentController::class, 'createLiquidityPool'])->name('step6.create-pool');
        Route::post('/step-6/enable-trading', [TpixDeploymentController::class, 'enableTrading'])->name('step6.enable-trading');

        // Step 7: Listing & Marketing
        Route::get('/step-7', [TpixDeploymentController::class, 'step7'])->name('step7');
        Route::post('/step-7/submit-cmc', [TpixDeploymentController::class, 'submitToCMC'])->name('step7.submit-cmc');
        Route::post('/step-7/submit-coingecko', [TpixDeploymentController::class, 'submitToCoinGecko'])->name('step7.submit-coingecko');
        Route::post('/step-7/complete', [TpixDeploymentController::class, 'complete'])->name('step7.complete');

        // Delete Configuration
        Route::delete('/', [TpixDeploymentController::class, 'destroy'])->name('destroy');
    });

    // API Routes
    Route::prefix('api')->name('api.')->group(function () {
        Route::get('/check-prerequisites', [TpixDeploymentController::class, 'checkPrerequisitesApi'])
            ->name('check-prerequisites');
    });
});

// Team Transfer Management (Admin - MLM)
Route::prefix('team-transfer')->name('team-transfer.')->group(function () {
    Route::get('/', [TeamTransferController::class, 'index'])->name('index');
    Route::get('/statistics', [TeamTransferController::class, 'statistics'])->name('statistics');
    Route::get('/export', [TeamTransferController::class, 'export'])->name('export');

    // ย้ายทีมโดยตรง (Admin Direct Transfer) - รองรับทั้ง Unilevel และ Binary
    Route::get('/direct', [TeamTransferController::class, 'directTransferForm'])->name('direct');
    Route::post('/direct', [TeamTransferController::class, 'directTransferProcess'])->name('direct.process');
    Route::get('/direct/search-members', [TeamTransferController::class, 'searchMembersApi'])->name('direct.search-members');
    Route::get('/direct/binary-positions/{member}', [TeamTransferController::class, 'getBinaryPositionsApi'])->name('direct.binary-positions');

    Route::get('/{teamTransfer}', [TeamTransferController::class, 'show'])->name('show');
    Route::get('/{teamTransfer}/edit', [TeamTransferController::class, 'edit'])->name('edit');
    Route::post('/{teamTransfer}/process', [TeamTransferController::class, 'process'])->name('process');
    Route::delete('/{teamTransfer}', [TeamTransferController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/restore', [TeamTransferController::class, 'restore'])->name('restore');
    Route::get('/member/{memberId}/history', [TeamTransferController::class, 'history'])->name('history');
});

// ============================================
// Service Booking System Routes
// ============================================

// Service Categories Management
Route::resource('service-categories', ServiceCategoryController::class);
Route::post('service-categories/{serviceCategory}/toggle-active', [ServiceCategoryController::class, 'toggleActive'])
    ->name('service-categories.toggle-active');
Route::post('service-categories/{serviceCategory}/toggle-featured', [ServiceCategoryController::class, 'toggleFeatured'])
    ->name('service-categories.toggle-featured');
Route::post('service-categories/reorder', [ServiceCategoryController::class, 'reorder'])
    ->name('service-categories.reorder');

// Services Management
Route::resource('services', ServiceController::class);
Route::post('services/{service}/toggle-active', [ServiceController::class, 'toggleActive'])
    ->name('services.toggle-active');
Route::post('services/{service}/toggle-featured', [ServiceController::class, 'toggleFeatured'])
    ->name('services.toggle-featured');
Route::post('services/{service}/calculate-price', [ServiceController::class, 'calculatePrice'])
    ->name('services.calculate-price');
// Block/Unblock บริการ
Route::post('services/{service}/block', [ServiceController::class, 'blockService'])
    ->name('services.block');
Route::post('services/{service}/unblock', [ServiceController::class, 'unblockService'])
    ->name('services.unblock');

// Service Bookings Management
Route::prefix('service-bookings')->name('service-bookings.')->group(function () {
    Route::get('/', [ServiceBookingController::class, 'index'])->name('index');
    Route::get('/analytics', [ServiceBookingController::class, 'analytics'])->name('analytics');
    Route::get('/available-providers', [ServiceBookingController::class, 'availableProviders'])->name('available-providers');
    Route::get('/export', [ServiceBookingController::class, 'export'])->name('export');
    Route::get('/{serviceBooking}', [ServiceBookingController::class, 'show'])->name('show');
    Route::post('/{serviceBooking}/assign-provider', [ServiceBookingController::class, 'assignProvider'])->name('assign-provider');
    Route::post('/{serviceBooking}/cancel', [ServiceBookingController::class, 'cancel'])->name('cancel');
    Route::post('/{serviceBooking}/update-status', [ServiceBookingController::class, 'updateStatus'])->name('update-status');
});

// ============================================
// 🚩 (2026-12-19) รายงาน / บล็อก / แบน ข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์)
// ============================================
Route::prefix('moderation')->name('moderation.')->controller(\App\Http\Controllers\Admin\PartyModerationController::class)->group(function () {
    Route::get('/reports', 'reports')->name('reports.index');
    Route::get('/reports/{report}', 'showReport')->whereNumber('report')->name('reports.show');
    Route::post('/reports/{report}/resolve', 'resolve')->whereNumber('report')->name('reports.resolve');
    Route::get('/bans', 'bans')->name('bans.index');
    Route::post('/bans', 'ban')->name('bans.store');
    Route::post('/bans/lift', 'unban')->name('bans.lift');
    Route::get('/blocks', 'blocks')->name('blocks.index');
    Route::delete('/blocks/{block}', 'destroyBlock')->whereNumber('block')->name('blocks.destroy');
    Route::get('/parties/{role}/{user}', 'party')->where('role', 'buyer|store|rider|provider')->whereNumber('user')->name('party');
});

// ⚖️ (2026-12-23) ร้านปฏิเสธ/ไม่รับออเดอร์ที่จ่ายเงินแล้ว: ตรวจเหตุผล · ตักเตือน · ลดดาวร้าน · ยกเลิกผล
Route::prefix('shop-order-cases')->name('shop-order-cases.')->controller(\App\Http\Controllers\Admin\ShopOrderCaseController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{case}', 'show')->whereNumber('case')->name('show');
    Route::post('/{case}/decide', 'decide')->whereNumber('case')->middleware('throttle:60,1,shop-case-decide')->name('decide');
    Route::post('/{case}/void', 'void')->whereNumber('case')->middleware('throttle:60,1,shop-case-decide')->name('void');
});

// ============================================
// Anti-Abuse Protection System 🛡️
// ============================================
Route::prefix('anti-abuse')->name('anti-abuse.')->group(function () {
    // Dashboard
    Route::get('/', [AntiAbuseController::class, 'dashboard'])->name('dashboard');

    // Disputes Management
    Route::get('/disputes', [AntiAbuseController::class, 'disputes'])->name('disputes');
    Route::get('/disputes/{dispute}', [AntiAbuseController::class, 'showDispute'])->name('disputes.show');
    Route::post('/disputes/{dispute}/status', [AntiAbuseController::class, 'updateDisputeStatus'])->name('disputes.status');
    Route::post('/disputes/{dispute}/resolve', [AntiAbuseController::class, 'resolveDispute'])->name('disputes.resolve');

    // Trust Scores Management
    Route::get('/trust-scores', [AntiAbuseController::class, 'trustScores'])->name('trust-scores');
    Route::get('/trust-scores/{trustScore}', [AntiAbuseController::class, 'showTrustScore'])->name('trust-scores.show');
    Route::post('/trust-scores/{trustScore}/adjust', [AntiAbuseController::class, 'adjustTrustScore'])->name('trust-scores.adjust');
    Route::post('/trust-scores/{trustScore}/suspend', [AntiAbuseController::class, 'suspendUser'])->name('trust-scores.suspend');
    Route::post('/trust-scores/{trustScore}/ban', [AntiAbuseController::class, 'banUser'])->name('trust-scores.ban');
    Route::post('/trust-scores/{trustScore}/unban', [AntiAbuseController::class, 'unbanUser'])->name('trust-scores.unban');

    // Penalties Management
    Route::get('/penalties', [AntiAbuseController::class, 'penalties'])->name('penalties');
    Route::post('/penalties/{penalty}/charge', [AntiAbuseController::class, 'chargePenalty'])->name('penalties.charge');
    Route::post('/penalties/{penalty}/waive', [AntiAbuseController::class, 'waivePenalty'])->name('penalties.waive');

    // Blocks Management
    Route::get('/blocks', [AntiAbuseController::class, 'blocks'])->name('blocks');
    Route::delete('/blocks/{block}', [AntiAbuseController::class, 'removeBlock'])->name('blocks.remove');

    // Location History
    Route::get('/location-history', [AntiAbuseController::class, 'locationHistory'])->name('location-history');
});

// ============================================
// GPS Monitoring Center 📡
// ============================================
Route::prefix('gps-monitoring')->name('gps-monitoring.')->group(function () {
    // Dashboard หลัก
    Route::get('/', [GpsMonitoringController::class, 'index'])->name('index');

    // API สำหรับดึงข้อมูล GPS
    Route::get('/data', [GpsMonitoringController::class, 'getData'])->name('data');

    // ดูประวัติ GPS ของ booking
    Route::get('/booking/{booking}/history', [GpsMonitoringController::class, 'getBookingHistory'])->name('booking.history');

    // Playback การเดินทาง
    Route::get('/booking/{booking}/playback', [GpsMonitoringController::class, 'playback'])->name('booking.playback');
});

// ============================================
// Rider Management System 🏍️
// ============================================
Route::prefix('riders')->name('riders.')->group(function () {
    // รายการไรเดอร์
    Route::get('/', [RiderController::class, 'index'])->name('index');

    // ไรเดอร์รอตรวจสอบ
    Route::get('/pending', [RiderController::class, 'pending'])->name('pending');

    // แผนที่ GPS ไรเดอร์ทั้งหมด
    Route::get('/map', [RiderController::class, 'map'])->name('map');

    // API: ดึงข้อมูล GPS ของไรเดอร์ทั้งหมด
    Route::get('/gps-data', [RiderController::class, 'getGpsData'])->name('gps-data');

    // API: จอติดตามการกระจายงานสด (งานรอไรเดอร์ + ไรเดอร์ออนไลน์) — JSON
    Route::get('/dispatch-monitor', [RiderController::class, 'dispatchMonitor'])->name('dispatch-monitor');

    // หน้าจอมอนิเตอร์สด (แผนที่งานรอไรเดอร์ + ไรเดอร์ออนไลน์ รีเฟรชทุก 15 วินาทีจาก JSON ด้านบน)
    Route::get('/monitor', [RiderController::class, 'monitor'])->name('monitor');

    // ตั้งค่าระบบไรเดอร์ (Setting rider.*)
    Route::get('/settings', [RiderController::class, 'settings'])->name('settings');
    Route::post('/settings', [RiderController::class, 'updateSettings'])->name('settings.update');

    // รายละเอียดไรเดอร์
    Route::get('/{rider}', [RiderController::class, 'show'])->name('show');

    // 🔐 เปิดไฟล์เอกสารไรเดอร์จาก private disk (แอดมินเท่านั้น)
    Route::get('/{rider}/document/{type}', [RiderController::class, 'document'])
        ->where('type', 'id_card|driver_license|vehicle_registration|vehicle_tax|vehicle_insurance|vehicle_front|vehicle_rear|profile')
        ->name('document');

    // ตรวจเอกสารที่ไรเดอร์เปลี่ยนหลังอนุมัติแล้ว
    Route::post('/{rider}/documents-reviewed', [RiderController::class, 'markDocumentsReviewed'])->name('documents-reviewed');

    // 🛵 คำขอเปลี่ยนรถของไรเดอร์ที่อนุมัติแล้ว: ดูรูปที่แนบ / อนุมัติ / ไม่อนุมัติ
    Route::get('/vehicle-requests/{vehicleRequest}/document/{type}', [RiderController::class, 'vehicleRequestDocument'])
        ->where('type', 'driver_license|vehicle_registration|vehicle_tax|vehicle_insurance|vehicle_front|vehicle_rear')
        ->name('vehicle-request.document');
    Route::post('/vehicle-requests/{vehicleRequest}/approve', [RiderController::class, 'approveVehicleRequest'])->name('vehicle-request.approve');
    Route::post('/vehicle-requests/{vehicleRequest}/reject', [RiderController::class, 'rejectVehicleRequest'])->name('vehicle-request.reject');

    // 🚫 ใช้รถไม่ตรงกับที่ลงทะเบียน: บันทึก (ปิดรับงาน 3 วัน / แบน) และยกเลิกรายการที่บันทึกผิด
    Route::post('/{rider}/vehicle-violations', [RiderController::class, 'recordVehicleViolation'])->name('vehicle-violations.store');
    Route::post('/vehicle-violations/{violation}/cancel', [RiderController::class, 'cancelVehicleViolation'])->name('vehicle-violations.cancel');

    // 🛡️ เงินประกันไรเดอร์: บันทึกเงินก้อนที่รับนอกระบบ / คืนเงินประกันตอนเลิก
    Route::post('/{rider}/deposit/record', [RiderController::class, 'recordDeposit'])->name('deposit.record');
    Route::post('/{rider}/deposit/refund', [RiderController::class, 'refundDeposit'])->name('deposit.refund');

    // อนุมัติไรเดอร์
    Route::post('/{rider}/approve', [RiderController::class, 'approve'])->name('approve');

    // ปฏิเสธไรเดอร์
    Route::post('/{rider}/reject', [RiderController::class, 'reject'])->name('reject');

    // ระงับไรเดอร์
    Route::post('/{rider}/suspend', [RiderController::class, 'suspend'])->name('suspend');

    // สลับสถานะ Active
    Route::post('/{rider}/toggle-active', [RiderController::class, 'toggleActive'])->name('toggle-active');

    // ดูตำแหน่ง GPS และประวัติ
    Route::get('/{rider}/locations', [RiderController::class, 'locations'])->name('locations');

    // API: ดึงตำแหน่ง GPS ล่าสุด
    Route::get('/{rider}/latest-location', [RiderController::class, 'getLatestLocation'])->name('latest-location');

    // Playback ประวัติตำแหน่ง
    Route::get('/{rider}/playback', [RiderController::class, 'locationPlayback'])->name('playback');

    // API: ดึงประวัติตำแหน่ง
    Route::get('/{rider}/location-history', [RiderController::class, 'getLocationHistory'])->name('location-history');
});

// ============================================
// Rider Jobs Management 📦
// ============================================
Route::prefix('rider-jobs')->name('rider-jobs.')->group(function () {
    // รายการงานทั้งหมด
    Route::get('/', [RiderJobController::class, 'index'])->name('index');

    // สถิติงาน (ต้องอยู่ก่อน {job} เพื่อหลีกเลี่ยง route conflict)
    Route::get('/statistics', [RiderJobController::class, 'statistics'])->name('statistics');

    // รายละเอียดงาน
    Route::get('/{job}', [RiderJobController::class, 'show'])->name('show');

    // ยกเลิกงาน
    Route::post('/{job}/cancel', [RiderJobController::class, 'cancel'])->name('cancel');

    // เปลี่ยนไรเดอร์
    Route::post('/{job}/reassign', [RiderJobController::class, 'reassign'])->name('reassign');

    // สร้างงานใหม่ให้ออเดอร์ของงานที่ยกเลิก/ส่งไม่สำเร็จ
    Route::post('/{job}/redispatch', [RiderJobController::class, 'redispatch'])->name('redispatch');

    // 📦 ยืนยันรับของแทน (มือถือร้านเสีย / ไรเดอร์สแกน QR ที่ร้านไม่ได้)
    Route::post('/{job}/force-pickup', [RiderJobController::class, 'forcePickup'])->name('force-pickup');

    // 🛵 ไรเดอร์รอบ 2: ตัดสินการส่งมอบ (ร้องเรียน / วางของรอปลดเงิน) + รูปทางสำรอง (private disk)
    // 🛡️ (2026-12-27) ตัดสินค่าวิ่งครึ่งหนึ่งของงานส่งไม่สำเร็จ
    Route::post('/{job}/failure/{decision}', [RiderJobController::class, 'failureDecision'])
        ->whereIn('decision', ['charge', 'platform', 'reject'])->name('failure-decision');
    Route::post('/{job}/handover/release', [RiderJobController::class, 'handoverRelease'])->name('handover.release');
    Route::post('/{job}/handover/refund', [RiderJobController::class, 'handoverRefund'])->name('handover.refund');
    Route::get('/{job}/handover/photo/{kind}', [RiderJobController::class, 'handoverPhoto'])
        ->whereIn('kind', ['arrival', 'waited'])
        ->name('handover.photo');
});

// 🛍️ ฝากซื้อจากสาขาแบรนด์ (2026-12-22)
Route::prefix('brand-errands')->name('brand-errands.')->controller(\App\Http\Controllers\Admin\BrandErrandController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/brands/{brand}', 'toggleBrand')->whereNumber('brand')->name('brand');
    Route::post('/brands/{brand}/menu', 'updateMenu')->whereNumber('brand')->name('brand-menu');
    Route::get('/{errand}/evidence', 'evidence')->name('evidence');
    Route::post('/{errand}/cancel', 'cancel')->name('cancel');
    Route::post('/{errand}/resolve', 'resolve')->name('resolve');
});

// Service Providers Management (Admin)
Route::prefix('service-providers')->name('service-providers.')->group(function () {
    Route::get('/', [ServiceProviderController::class, 'index'])->name('index');
    Route::get('/create', [ServiceProviderController::class, 'create'])->name('create');
    Route::post('/', [ServiceProviderController::class, 'store'])->name('store');
    Route::get('/{serviceProvider}', [ServiceProviderController::class, 'show'])->name('show');
    Route::get('/{serviceProvider}/edit', [ServiceProviderController::class, 'edit'])->name('edit');
    Route::put('/{serviceProvider}', [ServiceProviderController::class, 'update'])->name('update');
    Route::delete('/{serviceProvider}', [ServiceProviderController::class, 'destroy'])->name('destroy');
    Route::post('/{serviceProvider}/verify', [ServiceProviderController::class, 'verify'])->name('verify');
    Route::post('/{serviceProvider}/reject', [ServiceProviderController::class, 'reject'])->name('reject');
    Route::post('/{serviceProvider}/toggle-active', [ServiceProviderController::class, 'toggleActive'])->name('toggle-active');
});

/*
|--------------------------------------------------------------------------
| Platform Revenue Routes - ระบบรายได้ Platform
|--------------------------------------------------------------------------
|
| เส้นทางสำหรับจัดการ:
| - Dashboard รายได้ Platform
| - Platform Wallets (Fee, VAT, MLM Pool)
| - Payout Requests และ Settings
| - Wallet Debts (หนี้/ติดลบ)
| - Earnings Ledger
|
*/

Route::prefix('platform-revenue')->name('platform-revenue.')->group(function () {

    // Dashboard หลัก
    Route::get('/', [PlatformRevenueController::class, 'index'])
        ->name('index');

    // API Stats (real-time)
    Route::get('/api/stats', [PlatformRevenueController::class, 'apiStats'])
        ->name('api.stats');

    // Transactions
    Route::get('/transactions', [PlatformRevenueController::class, 'transactions'])
        ->name('transactions');

    // Reports
    Route::get('/reports', [PlatformRevenueController::class, 'reports'])
        ->name('reports');
    Route::get('/reports/export', [PlatformRevenueController::class, 'exportReport'])
        ->name('reports.export');

    // Wallets
    Route::get('/wallets', [PlatformRevenueController::class, 'wallets'])
        ->name('wallets.index');
    Route::get('/wallets/{wallet}', [PlatformRevenueController::class, 'showWallet'])
        ->name('wallets.show');

    // Payout settings — holding_days ของผู้ขายที่ SellerPayoutService อ่านจริง
    // (หน้าจอ payout_requests ถอดออกแล้ว 2026-11-06 ไม่มีอะไรสร้างแถวในตารางนั้น
    //  คำขอถอนเงินของจริงอยู่ที่ /admin/withdrawals)
    Route::prefix('payouts')->name('payouts.')->group(function () {
        Route::get('/settings', [PayoutController::class, 'settings'])
            ->name('settings');
        Route::put('/settings/{setting}', [PayoutController::class, 'updateSetting'])
            ->name('settings.update');
    });

    // Earnings
    Route::prefix('earnings')->name('earnings.')->group(function () {
        Route::get('/', [PayoutController::class, 'earnings'])
            ->name('index');
        // (ถอด earnings.show 2026-11-06 — ไม่เคยมี view admin.platform-revenue.earnings.show
        //  เปิดแล้ว 500 ทุกครั้ง และไม่มีหน้าไหนลิงก์มา)
    });

    // Debts
    Route::prefix('debts')->name('debts.')->group(function () {
        Route::get('/', [DebtController::class, 'index'])
            ->name('index');
        Route::get('/create', [DebtController::class, 'create'])
            ->name('create');
        Route::post('/', [DebtController::class, 'store'])
            ->name('store');
        Route::get('/export', [DebtController::class, 'export'])
            ->name('export');
        Route::post('/batch-collect', [DebtController::class, 'batchCollect'])
            ->name('batch-collect');
        Route::get('/api/stats', [DebtController::class, 'apiStats'])
            ->name('api.stats');
        Route::get('/api/search-users', [DebtController::class, 'searchUsers'])
            ->name('api.search-users');
        Route::get('/user/{user}', [DebtController::class, 'userDebts'])
            ->name('user');
        Route::get('/{debt}', [DebtController::class, 'show'])
            ->name('show');
        Route::post('/{debt}/waive', [DebtController::class, 'waive'])
            ->name('waive');
        Route::delete('/{debt}', [DebtController::class, 'cancel'])
            ->name('cancel');
    });

});

// =========================================
// ต่อจาก platform-revenue group (สำหรับ sub-modules ที่ต้องอยู่ใน namespace platform-revenue)
// =========================================
Route::prefix('platform-revenue')->name('platform-revenue.')->group(function () {});

/*
|--------------------------------------------------------------------------
| Marketplace Affiliate Routes - ระบบ Affiliate จาก Marketplace
|--------------------------------------------------------------------------
|
| เส้นทางสำหรับจัดการ:
| - บัญชี Marketplace (Lazada, Shopee, TikTok Shop)
| - สินค้าที่ Sync มาจาก Platform
| - ออเดอร์และคอมมิชชั่น
| - การเชื่อมต่อ API และ Sync ข้อมูล
|
*/

Route::prefix('marketplace')->name('marketplace.')->group(function () {

    // =========================================
    // Marketplace Accounts - บัญชี Marketplace
    // =========================================
    Route::prefix('accounts')->name('accounts.')->group(function () {
        Route::get('/', [MarketplaceAccountController::class, 'index'])
            ->name('index');
        Route::get('/create', [MarketplaceAccountController::class, 'create'])
            ->name('create');
        Route::post('/', [MarketplaceAccountController::class, 'store'])
            ->name('store');
        Route::get('/{account}', [MarketplaceAccountController::class, 'show'])
            ->name('show');
        Route::get('/{account}/edit', [MarketplaceAccountController::class, 'edit'])
            ->name('edit');
        Route::put('/{account}', [MarketplaceAccountController::class, 'update'])
            ->name('update');
        Route::delete('/{account}', [MarketplaceAccountController::class, 'destroy'])
            ->name('destroy');

        // API Actions
        Route::post('/{account}/test-connection', [MarketplaceAccountController::class, 'testConnection'])
            ->name('test-connection');
        Route::post('/{account}/sync-products', [MarketplaceAccountController::class, 'syncProducts'])
            ->name('sync-products');
        Route::post('/{account}/sync-orders', [MarketplaceAccountController::class, 'syncOrders'])
            ->name('sync-orders');
        Route::post('/{account}/sync-all', [MarketplaceAccountController::class, 'syncAll'])
            ->name('sync-all');
    });

    // =========================================
    // Marketplace Products - สินค้าจาก Marketplace
    // =========================================
    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [MarketplaceProductController::class, 'index'])
            ->name('index');
        Route::get('/{product}', [MarketplaceProductController::class, 'show'])
            ->name('show');
        Route::put('/{product}', [MarketplaceProductController::class, 'update'])
            ->name('update');
        Route::delete('/{product}', [MarketplaceProductController::class, 'destroy'])
            ->name('destroy');

        // Bulk Actions
        Route::post('/bulk-action', [MarketplaceProductController::class, 'bulkAction'])
            ->name('bulk-action');
    });

    // =========================================
    // Marketplace Orders - ออเดอร์จาก Marketplace
    // =========================================
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/', [MarketplaceOrderController::class, 'index'])
            ->name('index');
        Route::get('/{order}', [MarketplaceOrderController::class, 'show'])
            ->name('show');
        Route::put('/{order}/status', [MarketplaceOrderController::class, 'updateStatus'])
            ->name('update-status');
        Route::delete('/{order}', [MarketplaceOrderController::class, 'destroy'])
            ->name('destroy');

        // Commission Actions
        Route::post('/{order}/calculate-commission', [MarketplaceOrderController::class, 'calculateCommission'])
            ->name('calculate-commission');
    });

    // =========================================
    // Marketplace Commissions - คอมมิชชั่น
    // =========================================
    Route::prefix('commissions')->name('commissions.')->group(function () {
        Route::get('/', [MarketplaceCommissionController::class, 'index'])
            ->name('index');
        Route::get('/{commission}', [MarketplaceCommissionController::class, 'show'])
            ->name('show');
        Route::delete('/{commission}', [MarketplaceCommissionController::class, 'destroy'])
            ->name('destroy');

        // Approval Actions
        Route::post('/{commission}/approve', [MarketplaceCommissionController::class, 'approve'])
            ->name('approve');
        Route::post('/{commission}/pay', [MarketplaceCommissionController::class, 'pay'])
            ->name('pay');
        Route::post('/{commission}/reject', [MarketplaceCommissionController::class, 'reject'])
            ->name('reject');

        // Bulk Actions
        Route::post('/bulk-approve', [MarketplaceCommissionController::class, 'bulkApprove'])
            ->name('bulk-approve');
        Route::post('/bulk-pay', [MarketplaceCommissionController::class, 'bulkPay'])
            ->name('bulk-pay');
    });
});

// ========================================
// LAZADA HUB — ศูนย์เชื่อมต่อ Lazada (Hybrid: affiliate + ขายเองบวกกำไร)
// ต่อยอดตาราง marketplace_* เดิม (reuse model/service) — เมนูแยกเฉพาะ Lazada
// ========================================
Route::prefix('lazada-hub')->name('lazada-hub.')->group(function () {
    // แดชบอร์ดภาพรวม
    Route::get('/', [\App\Http\Controllers\Admin\LazadaHub\DashboardController::class, 'index'])
        ->name('dashboard');

    // การเชื่อมต่อ (กรอก/ทดสอบ API credential)
    Route::prefix('connections')->name('connections.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'index'])->name('index');
        // OAuth callback (Lazada เด้งกลับมาที่นี่) — ต้องมาก่อน {account} กันชนกับ wildcard
        Route::get('/callback', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'callback'])->name('callback');
        Route::get('/create', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'store'])->name('store');
        Route::get('/{account}/edit', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'edit'])->name('edit');
        Route::put('/{account}', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'update'])->name('update');
        Route::delete('/{account}', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'destroy'])->name('destroy');
        Route::post('/{account}/test', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'test'])->name('test');
        // เริ่ม OAuth (พาไปหน้าอนุญาต Lazada)
        Route::get('/{account}/connect', [\App\Http\Controllers\Admin\LazadaHub\ConnectionController::class, 'connect'])->name('connect');
    });

    // แคตตาล็อกสินค้า (ต้นทุน/markup/ราคาเรา/กำไร + นำเข้า scrape + แก้ราคา/โหมด)
    Route::prefix('catalog')->name('catalog.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\LazadaHub\CatalogController::class, 'index'])->name('index');
        Route::get('/import', [\App\Http\Controllers\Admin\LazadaHub\CatalogController::class, 'importForm'])->name('import');
        Route::post('/import/preview', [\App\Http\Controllers\Admin\LazadaHub\CatalogController::class, 'importPreview'])->name('import-preview');
        Route::post('/import', [\App\Http\Controllers\Admin\LazadaHub\CatalogController::class, 'importStore'])->name('import-store');
        Route::put('/{product}', [\App\Http\Controllers\Admin\LazadaHub\CatalogController::class, 'update'])->name('update');
        Route::post('/{product}/sync-price', [\App\Http\Controllers\Admin\LazadaHub\CatalogController::class, 'syncPrice'])->name('sync-price');
        Route::delete('/{product}', [\App\Http\Controllers\Admin\LazadaHub\CatalogController::class, 'destroy'])->name('destroy');
    });

    // นำเข้าอัตโนมัติ (คิว URL ค่อยๆ ดึง) + คำขอจากลูกค้า (Eve wishes)
    Route::prefix('auto-import')->name('auto-import.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\LazadaHub\AutoImportController::class, 'index'])->name('index');
        Route::post('/enqueue', [\App\Http\Controllers\Admin\LazadaHub\AutoImportController::class, 'enqueue'])->name('enqueue');
        Route::post('/toggle', [\App\Http\Controllers\Admin\LazadaHub\AutoImportController::class, 'toggle'])->name('toggle');
        Route::post('/clear', [\App\Http\Controllers\Admin\LazadaHub\AutoImportController::class, 'clearFinished'])->name('clear');
        Route::post('/{item}/retry', [\App\Http\Controllers\Admin\LazadaHub\AutoImportController::class, 'retry'])->name('retry');
        Route::delete('/{item}', [\App\Http\Controllers\Admin\LazadaHub\AutoImportController::class, 'destroy'])->name('destroy');
    });
    Route::post('/wishes/{wish}/status', [\App\Http\Controllers\Admin\LazadaHub\AutoImportController::class, 'wishStatus'])->name('wishes.status');

    // ⚡ Flash Deals — เกณฑ์คัด "ของที่ Lazada ลดราคาจริง" ขึ้นแถบหน้าแรก
    //    ห้ามใส่ route แบบ GET ที่ทำให้เกิดการเขียน (scan/clear ต้องเป็น POST เสมอ)
    Route::prefix('flash-deals')->name('flash-deals.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\LazadaHub\FlashDealsController::class, 'index'])->name('index');
        Route::put('/', [\App\Http\Controllers\Admin\LazadaHub\FlashDealsController::class, 'update'])->name('update');
        Route::post('/scan', [\App\Http\Controllers\Admin\LazadaHub\FlashDealsController::class, 'scan'])->name('scan');
        Route::post('/clear', [\App\Http\Controllers\Admin\LazadaHub\FlashDealsController::class, 'clear'])->name('clear');
    });

    // 📦 สินค้าลิงก์ยังมีของที่ Lazada ไหม — ซ่อน/คืนอัตโนมัติ
    Route::prefix('link-stock')->name('link-stock.')->controller(\App\Http\Controllers\Admin\LazadaHub\LinkStockController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
        Route::post('/{product}/keep', 'keep')->name('keep')->whereNumber('product');
    });

    // 🛒 แม่หมอเสนอสินค้า — เปิด/ปิดรายจุดยิง + หน่วงเวลาก่อนส่ง (นาที)
    Route::prefix('mu-offer')->name('mu-offer.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\LazadaHub\MuOfferController::class, 'index'])->name('index');
        Route::put('/', [\App\Http\Controllers\Admin\LazadaHub\MuOfferController::class, 'update'])->name('update');
    });

    // 🔎 หาสินค้าเข้าร้านทางการ (ส่วนขยาย Chrome) + คิวสั่งซื้อที่ต้นทาง
    Route::prefix('sourcing')->name('sourcing.')->controller(\App\Http\Controllers\Admin\LazadaHub\SourcingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/settings', 'updateSettings')->name('settings');
        Route::post('/import', 'import')->name('import');
        Route::post('/run', 'run')->name('run');
        Route::get('/extension', 'extension')->name('extension');
        Route::post('/workers', 'storeWorker')->name('workers.store');
        Route::delete('/workers/{worker}', 'destroyWorker')->name('workers.destroy');
        Route::get('/keywords', 'keywords')->name('keywords');
        Route::post('/keywords', 'storeKeyword')->name('keywords.store');
        Route::put('/keywords/{keyword}/toggle', 'toggleKeyword')->name('keywords.toggle');
        Route::delete('/keywords/{keyword}', 'destroyKeyword')->name('keywords.destroy');
        Route::get('/purchases', 'purchases')->name('purchases');
        Route::put('/buying', 'updateBuying')->name('buying');
        Route::put('/purchases/{purchase}', 'updatePurchase')->name('purchases.update');
    });

    // อนาไลติกสายเงิน affiliate (อ่านอย่างเดียว — ไม่แตะเงิน ไม่อนุมัติอะไร)
    // กรวยการแปลง · KPI · สาเหตุที่ยังไม่อนุมัติ · สุขภาพการ sync · บันทึกการคลิก
    Route::prefix('analytics')->name('analytics.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\LazadaHub\AnalyticsController::class, 'index'])->name('index');
        Route::get('/clicks', [\App\Http\Controllers\Admin\LazadaHub\AnalyticsController::class, 'clicks'])->name('clicks');
    });

    // คิว "ของที่ลูกค้าอยากได้" (หน้าเฉพาะ — จัดกลุ่มคำซ้ำ + ส่งออก CSV)
    // ⚠️ ชื่อ route ห้ามชน wishes.status ของเดิม (AutoImportController — อัปเดตทีละรายการ)
    Route::prefix('wishes')->name('wishes.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\LazadaHub\ProductWishController::class, 'index'])->name('index');
        Route::post('/update-status', [\App\Http\Controllers\Admin\LazadaHub\ProductWishController::class, 'updateStatus'])->name('update');
        Route::get('/export', [\App\Http\Controllers\Admin\LazadaHub\ProductWishController::class, 'export'])->name('export');
    });
});

// ========================================
// 🤖 ตั้งค่าน้อง Eve (ผู้ช่วย AI หน้าเว็บ)
// ========================================
Route::prefix('eve')->name('eve.')->group(function () {
    Route::get('/settings', [\App\Http\Controllers\Admin\EveSettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [\App\Http\Controllers\Admin\EveSettingsController::class, 'update'])->name('settings.update');
    // ทดสอบคุยจริงก่อนบันทึก — throttle กันแอดมินกดรัวเผาคีย์
    Route::post('/settings/test', [\App\Http\Controllers\Admin\EveSettingsController::class, 'test'])
        ->middleware('throttle:15,1')->name('settings.test');
});

// ========================================
// CLOUDFLARE MANAGEMENT SYSTEM
// ========================================

Route::prefix('cloudflare')->name('cloudflare.')->group(function () {
    // Dashboard
    Route::get('/', [CloudflareController::class, 'index'])->name('index');

    // Cache Management
    Route::get('/cache', [CloudflareController::class, 'cache'])->name('cache');
    Route::post('/purge-all', [CloudflareController::class, 'purgeAll'])->name('purge-all');
    Route::post('/purge-urls', [CloudflareController::class, 'purgeUrls'])->name('purge-urls');
    Route::post('/purge-prefixes', [CloudflareController::class, 'purgePrefixes'])->name('purge-prefixes');

    // DNS Management
    Route::get('/dns', [CloudflareController::class, 'dns'])->name('dns');
    Route::post('/dns', [CloudflareController::class, 'createDns'])->name('dns.create');
    Route::put('/dns/{recordId}', [CloudflareController::class, 'updateDns'])->name('dns.update');
    Route::delete('/dns/{recordId}', [CloudflareController::class, 'deleteDns'])->name('dns.delete');

    // Security
    Route::get('/security', [CloudflareController::class, 'security'])->name('security');
    Route::post('/security-level', [CloudflareController::class, 'setSecurityLevel'])->name('set-security-level');
    Route::post('/enable-under-attack', [CloudflareController::class, 'enableUnderAttack'])->name('enable-under-attack');
    Route::post('/disable-under-attack', [CloudflareController::class, 'disableUnderAttack'])->name('disable-under-attack');

    // Development Mode
    Route::post('/toggle-dev-mode', [CloudflareController::class, 'toggleDevelopmentMode'])->name('toggle-dev-mode');

    // Analytics
    Route::get('/analytics', [CloudflareController::class, 'analytics'])->name('analytics');
    Route::get('/analytics/data', [CloudflareController::class, 'getAnalytics'])->name('analytics.data');

    // Page Rules
    Route::get('/page-rules', [CloudflareController::class, 'pageRules'])->name('page-rules');

    // Zone Info
    Route::get('/zones', [CloudflareController::class, 'getZones'])->name('zones');
    Route::get('/zone-info', [CloudflareController::class, 'getZoneInfo'])->name('zone-info');

    // Settings
    Route::get('/settings', [CloudflareController::class, 'settings'])->name('settings');
    Route::post('/settings', [CloudflareController::class, 'saveSettings'])->name('settings.save');

    // One-Click Optimization
    Route::get('/optimization', [CloudflareController::class, 'optimization'])->name('optimization');
    Route::get('/optimization/status', [CloudflareController::class, 'getOptimizationStatus'])->name('optimization.status');
    Route::post('/optimization/run', [CloudflareController::class, 'runOptimization'])->name('optimization.run');
    Route::get('/all-settings', [CloudflareController::class, 'getAllSettings'])->name('all-settings');

    // Test Connection
    Route::get('/test-connection', [CloudflareController::class, 'testConnection'])->name('test-connection');

    // Auto Under Attack Mode
    Route::get('/auto-under-attack', [CloudflareController::class, 'autoUnderAttack'])->name('auto-under-attack');
    Route::post('/auto-under-attack/settings', [CloudflareController::class, 'saveAutoUnderAttackSettings'])->name('auto-under-attack.settings');
    Route::get('/auto-under-attack/status', [CloudflareController::class, 'getAutoUnderAttackStatus'])->name('auto-under-attack.status');
    Route::post('/auto-under-attack/toggle', [CloudflareController::class, 'toggleUnderAttackMode'])->name('auto-under-attack.toggle');
    Route::get('/auto-under-attack/test', [CloudflareController::class, 'testAutoUnderAttack'])->name('auto-under-attack.test');
});

// ============================================
// Slogan Management Routes (จัดการคำขวัญ)
// ============================================
Route::prefix('slogans')->name('slogans.')->group(function () {
    // CRUD Routes
    Route::get('/', [SloganController::class, 'index'])->name('index');
    Route::get('/create', [SloganController::class, 'create'])->name('create');
    Route::post('/', [SloganController::class, 'store'])->name('store');
    Route::get('/{slogan}/edit', [SloganController::class, 'edit'])->name('edit');
    Route::put('/{slogan}', [SloganController::class, 'update'])->name('update');
    Route::delete('/{slogan}', [SloganController::class, 'destroy'])->name('destroy');

    // API Routes
    Route::post('/{slogan}/toggle-active', [SloganController::class, 'toggleActive'])->name('toggle-active');
    Route::get('/api/random', [SloganController::class, 'random'])->name('random');
});

/*
|--------------------------------------------------------------------------
| Fortune Telling Routes (ระบบดูดวง Multi-Channel)
|--------------------------------------------------------------------------
| จัดการระบบดูดวงผ่าน Facebook Messenger และ LINE Official Account
*/

Route::prefix('fortune')->name('fortune.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [FortuneSettingsController::class, 'dashboard'])->name('dashboard');

    // Astrology Settings (โหราศาสตร์)
    Route::get('/astrology', [FortuneAstrologyController::class, 'index'])->name('astrology.index');
    Route::put('/astrology', [FortuneAstrologyController::class, 'update'])->name('astrology.update');
    Route::post('/astrology/preview-chart', [FortuneAstrologyController::class, 'previewChart'])->name('astrology.preview-chart');
    Route::post('/astrology/test-calculation', [FortuneAstrologyController::class, 'testCalculation'])->name('astrology.test-calculation');
    Route::get('/astrology/test-png-chart', [FortuneAstrologyController::class, 'testPngChart'])->name('astrology.test-png-chart');

    // Rich Menu Deploy (แม่หมอจันทรา)
    Route::get('/rich-menu', [FortuneRichMenuDeployController::class, 'index'])->name('rich-menu.index');
    Route::post('/rich-menu/preview', [FortuneRichMenuDeployController::class, 'preview'])->name('rich-menu.preview');
    Route::post('/rich-menu/deploy', [FortuneRichMenuDeployController::class, 'deploy'])->name('rich-menu.deploy');
    Route::post('/rich-menu/re-set-default', [FortuneRichMenuDeployController::class, 'reSetDefault'])->name('rich-menu.re-set-default');
    Route::get('/rich-menu/check-line-status', [FortuneRichMenuDeployController::class, 'checkLineStatus'])->name('rich-menu.check-line-status');

    // Rich Menu Editor (แก้ไข Rich Menu ผ่าน Admin UI)
    Route::get('/rich-menu/editor', [FortuneRichMenuEditorController::class, 'index'])->name('rich-menu.editor');
    Route::get('/rich-menu/editor/config', [FortuneRichMenuEditorController::class, 'loadConfig'])->name('rich-menu.editor.config');
    Route::post('/rich-menu/editor/config', [FortuneRichMenuEditorController::class, 'saveConfig'])->name('rich-menu.editor.save-config');
    Route::post('/rich-menu/editor/preview', [FortuneRichMenuEditorController::class, 'preview'])->name('rich-menu.editor.preview');
    Route::post('/rich-menu/editor/upload', [FortuneRichMenuEditorController::class, 'uploadImage'])->name('rich-menu.editor.upload');
    Route::post('/rich-menu/editor/deploy', [FortuneRichMenuEditorController::class, 'deploy'])->name('rich-menu.editor.deploy');

    // การตั้งค่า
    Route::get('/settings', [FortuneSettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings', [FortuneSettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/test-ai', [FortuneSettingsController::class, 'testAI'])->name('settings.test-ai');
    Route::post('/settings/test-slipok', [FortuneSettingsController::class, 'testSlipOk'])->name('settings.test-slipok');
    Route::post('/settings/test-kbank', [FortuneSettingsController::class, 'testKBank'])->name('settings.test-kbank');
    Route::get('/settings/diagnose', [FortuneSettingsController::class, 'diagnose'])->name('settings.diagnose');
    Route::post('/settings/run-migrations', [FortuneSettingsController::class, 'runMigrations'])->name('settings.run-migrations');
    if (config('app.debug')) {
        Route::get('/settings/debug-engagement', [FortuneSettingsController::class, 'debugEngagement'])->middleware('can:view-system-log')->name('settings.debug-engagement');
    }

    // Affiliate Commission Preview (AJAX)
    Route::get('/settings/fortune-commission-preview', [FortuneSettingsController::class, 'fortuneCommissionPreview'])->name('settings.fortune-commission-preview');

    // บัญชีธนาคารเฉพาะระบบดูดวง (AJAX)
    Route::post('/settings/bank-accounts', [FortuneSettingsController::class, 'storeBankAccount'])->name('settings.bank-accounts.store');
    Route::put('/settings/bank-accounts/{account}', [FortuneSettingsController::class, 'updateBankAccount'])->name('settings.bank-accounts.update');
    Route::delete('/settings/bank-accounts/{account}', [FortuneSettingsController::class, 'deleteBankAccount'])->name('settings.bank-accounts.delete');

    // 🎨 (2026-05-17) Payment Banner Admin — composite QR + ลายธนาคาร (anti-FB-detection)
    Route::get('/payment-banner', [FortuneSettingsController::class, 'paymentBanner'])->name('payment-banner.index');
    Route::post('/payment-banner', [FortuneSettingsController::class, 'updatePaymentBanner'])->name('payment-banner.update');
    Route::post('/payment-banner/preview', [FortuneSettingsController::class, 'previewBanner'])->name('payment-banner.preview');
    Route::post('/payment-banner/reset', [FortuneSettingsController::class, 'resetBanner'])->name('payment-banner.reset');
    Route::get('/payment-banner/download-template', [FortuneSettingsController::class, 'downloadBannerTemplate'])->name('payment-banner.download');

    // 🎙️ (2026-05-08) Voice Presets — Library, Import, Test, Apply
    Route::prefix('voice-presets')->name('voice-presets.')->group(function () {
        Route::get('/', [FortuneVoicePresetController::class, 'index'])->name('index');
        Route::post('/', [FortuneVoicePresetController::class, 'store'])->name('store');
        Route::put('/{preset}', [FortuneVoicePresetController::class, 'update'])->name('update');
        Route::delete('/{preset}', [FortuneVoicePresetController::class, 'destroy'])->name('destroy');
        Route::post('/{preset}/apply', [FortuneVoicePresetController::class, 'apply'])->name('apply');
        Route::post('/{preset}/test', [FortuneVoicePresetController::class, 'test'])->name('test');
        Route::post('/import', [FortuneVoicePresetController::class, 'import'])->name('import');
        Route::post('/seed-thai', [FortuneVoicePresetController::class, 'seedThai'])->name('seed-thai');
    });

    // 🌥️ (2026-05-18) Voice Cloud Storage — config + test + migrate
    Route::prefix('voice-storage')->name('voice-storage.')->group(function () {
        Route::post('/save', [FortuneVoiceStorageController::class, 'save'])->name('save');
        Route::post('/test', [FortuneVoiceStorageController::class, 'test'])->name('test');
        Route::post('/fix-symlink', [FortuneVoiceStorageController::class, 'fixSymlink'])->name('fix-symlink');
        Route::post('/migrate', [FortuneVoiceStorageController::class, 'migrate'])->name('migrate');
        Route::get('/stats', [FortuneVoiceStorageController::class, 'stats'])->name('stats');
    });

    // 🎧 (2026-06-21) Voice Management — หน้ารวมจัดการเสียงทั้งหมด (ตั้งค่า TTS + คลังเสียงระบบ)
    Route::get('/voice', [FortuneVoiceController::class, 'index'])->name('voice.index');
    Route::put('/voice/settings', [FortuneVoiceController::class, 'updateSettings'])->name('voice.settings.update');
    Route::put('/voice/clips/{clip}', [FortuneVoiceController::class, 'updateClip'])->name('voice.clips.update');
    Route::post('/voice/clips/{clip}/generate', [FortuneVoiceController::class, 'generateClip'])->name('voice.clips.generate');
    Route::post('/voice/clips/{clip}/upload', [FortuneVoiceController::class, 'uploadClipAudio'])->name('voice.clips.upload');
    Route::delete('/voice/clips/{clip}/audio', [FortuneVoiceController::class, 'deleteClipAudio'])->name('voice.clips.delete-audio');
    // 🎚️ เลือกว่าจะใช้เสียงสล็อตไหน (tts | upload)
    Route::post('/voice/clips/{clip}/active-source', [FortuneVoiceController::class, 'setActiveClipSource'])->name('voice.clips.active-source');
    Route::post('/voice/preview', [FortuneVoiceController::class, 'previewText'])->name('voice.preview');
    // 🔄 รีเฟรชรายชื่อเสียง MiniMax (ล้าง cache ดึงใหม่ — ใช้หลังสร้างเสียงใหม่ที่เว็บ MiniMax)
    Route::post('/voice/refresh-minimax-voices', [FortuneVoiceController::class, 'refreshMinimaxVoices'])->name('voice.refresh-minimax-voices');

    // 🩺 Voice Diagnostic — (2026-06-21) รวมเข้าหน้า "จัดการเสียง" แล้ว → redirect หน้าเดิมไป voice
    //   คง route AJAX test/regenerate ไว้ (หน้า voice ที่รวมแล้วเรียกใช้)
    Route::get('/voice-diagnostic', fn () => redirect()->route('admin.fortune.voice.index'))->name('voice-diagnostic');
    Route::post('/voice-diagnostic/test/{provider}', [FortuneVoiceDiagnosticController::class, 'testProvider'])->name('voice-diagnostic.test');
    Route::post('/voice-diagnostic/regenerate/{reading}', [FortuneVoiceDiagnosticController::class, 'regenerateReading'])->name('voice-diagnostic.regenerate');

    // 🎭 (2026-11-03) เสียงพากย์ตัวละคร แม่หมอจันทรา/น้องบุษบา (ElevenLabs V3 ผ่าน X-DREAMER)
    Route::prefix('character-voices')->name('character-voices.')->group(function () {
        $cv = \App\Http\Controllers\Admin\FortuneCharacterVoiceController::class;
        Route::get('/', [$cv, 'index'])->name('index');
        Route::put('/settings', [$cv, 'updateSettings'])->name('settings.update');
        Route::put('/tuning', [$cv, 'updateTuning'])->name('tuning.update');
        // ลองฟังค่าจูนก่อนบันทึก — สั่งงานที่เสียเครดิตเหมือนเสียงตัวอย่าง จำกัดความถี่เท่ากัน
        Route::post('/tuning/preview', [$cv, 'previewTuning'])->middleware('throttle:30,1')->name('tuning.preview');
        // 🔁 (2026-12-26) เพิ่มบัญชีเข้าพูล — แก้/ปิด/ลบรายบัญชีใช้เส้นทาง ai-api-keys ชุดเดียวกับหน้าคีย์ AI
        Route::post('/keys', [$cv, 'storeKey'])->middleware('throttle:20,1')->name('keys.store');
        Route::post('/refresh-voices', [$cv, 'refreshVoices'])->name('refresh-voices');
        // สร้างเสียงตัวอย่างสั่งงานที่เสียเครดิต — จำกัดความถี่กันกดรัว
        Route::post('/sample', [$cv, 'sample'])->middleware('throttle:30,1')->name('sample');
        Route::get('/clips/{clip}', [$cv, 'clipStatus'])->name('clips.show');
        Route::post('/select', [$cv, 'select'])->name('select');

        // 🎭 (2026-11-04) ตัวละคร (เพิ่มสำหรับห้องใหม่ได้) + คลังบทพูด/สร้างเสียง + ตารางคลิปทั้งหมด
        $vl = \App\Http\Controllers\Admin\FortuneVoiceLibraryController::class;
        Route::get('/characters', [$vl, 'characters'])->name('characters');
        Route::post('/characters', [$vl, 'storeCharacter'])->name('characters.store');
        Route::put('/characters/{character}', [$vl, 'updateCharacter'])->name('characters.update');
        Route::delete('/characters/{character}', [$vl, 'destroyCharacter'])->name('characters.destroy');
        Route::get('/library', [$vl, 'library'])->name('library');
        Route::post('/library/lines', [$vl, 'storeLine'])->name('library.lines.store');
        Route::put('/library/lines/{line}', [$vl, 'updateLine'])->name('library.lines.update');
        Route::delete('/library/lines/{line}', [$vl, 'destroyLine'])->name('library.lines.destroy');
        // สร้างเสียงสั่งงานที่เสียเครดิต — หน้าเว็บยิงทีละบรรทัด ("สร้างทั้งหมด" = วนทีละตัว)
        Route::post('/library/lines/{line}/generate', [$vl, 'generateLine'])->middleware('throttle:60,1')->name('library.lines.generate');
        Route::get('/all-clips', [$vl, 'clips'])->name('clips.index');
        Route::delete('/all-clips', [$vl, 'destroyClips'])->name('clips.destroy');

        // 🎬 (2026-11-04) เสียงอ่านคำทำนายฟรี (Google Cloud → gTTS) — กุญแจ/เพดานเดือน/เสียงต่อห้อง
        $fv = \App\Http\Controllers\Admin\FortuneFreeVoiceController::class;
        Route::put('/google', [$fv, 'update'])->name('google.update');
        Route::delete('/google/key', [$fv, 'deleteKey'])->name('google.key.delete');
        Route::post('/google/test', [$fv, 'test'])->middleware('throttle:20,1')->name('google.test');
        Route::post('/google/sample', [$fv, 'sample'])->middleware('throttle:20,1')->name('google.sample');
    });

    // AI Playground - ทดสอบสนทนากับ AI
    Route::get('/playground', [FortuneSettingsController::class, 'playground'])->name('playground');
    Route::post('/playground/chat', [FortuneSettingsController::class, 'playgroundChat'])->name('playground.chat');
    // 🧪 (2026-05-02) ทดสอบสร้างคำทำนายเชิงลึกด้วย prompt จริง (เพื่อเลือก provider/priority)
    Route::post('/playground/test-deep', [FortuneSettingsController::class, 'testDeepPrediction'])->name('playground.test-deep');
    // 🌟 (2026-05-08) ทดสอบ Sensitive AI Mode — verify locked key + provider จริง
    Route::post('/playground/test-sensitive', [FortuneSettingsController::class, 'testSensitive'])->name('playground.test-sensitive');

    // ช่องทางรับข้อความ (Facebook, LINE, etc.)
    Route::get('/channels', [FortuneChannelController::class, 'index'])->name('channels.index');
    Route::put('/channels', [FortuneChannelController::class, 'update'])->name('channels.update');
    Route::post('/channels/test-line', [FortuneChannelController::class, 'testLine'])->name('channels.test-line');
    Route::post('/channels/test-facebook', [FortuneChannelController::class, 'testFacebook'])->name('channels.test-facebook');
    // ✈️ (2026-09-13) Telegram Bot — token เจ้าของกรอกเอง · ทดสอบ · ตั้ง webhook
    Route::put('/channels/telegram', [FortuneChannelController::class, 'updateTelegram'])->name('channels.telegram.update');
    Route::post('/channels/telegram/test', [FortuneChannelController::class, 'testTelegram'])->name('channels.telegram.test');
    Route::post('/channels/telegram/webhook', [FortuneChannelController::class, 'setupTelegramWebhook'])->name('channels.telegram.webhook');
    // 🔔 (2026-09-19) บอทแจ้งเตือนแอดมิน — คนละตัวกับบอทแม่หมอข้างบน
    Route::put('/channels/telegram-alert', [FortuneChannelController::class, 'updateTelegramAlert'])->name('channels.telegram-alert.update');
    Route::post('/channels/setup-facebook-messenger', [FortuneChannelController::class, 'setupFacebookMessenger'])->name('channels.setup-facebook-messenger');
    Route::get('/channels/facebook-messenger-profile', [FortuneChannelController::class, 'getFacebookMessengerProfile'])->name('channels.facebook-messenger-profile');
    Route::get('/channels/stats', [FortuneChannelController::class, 'statsApi'])->name('channels.stats');
    Route::get('/channels/facebook-page-management', [FortuneChannelController::class, 'facebookPageManagement'])->name('channels.facebook-page-management');

    // 🏬 (2026-08-10) สาขา / เพจแม่หมอ — ระบบหลายเพจ
    //    ไม่มี destroy โดยตั้งใจ: บิล/ลูกค้าหลายพันแถวอ้าง fortune_page_id อยู่
    //    ลบสาขา = รายงานย้อนหลังกลายเป็น "ไม่ระบุสาขา" ทั้งก้อน → ใช้ปิดสาขาแทน
    Route::get('/pages', [\App\Http\Controllers\Admin\FortunePagesController::class, 'index'])->name('pages.index');
    // 🔑 โหมดง่าย — เชื่อมบัญชีครั้งเดียว แล้วเพิ่มเพจใหม่ด้วย "ไอดีเพจ" อย่างเดียว
    Route::post('/pages/connect', [\App\Http\Controllers\Admin\FortunePagesController::class, 'connectUserToken'])->name('pages.connect');
    // 🔗 เชื่อมเพจด้วยปุ่มเดียว — พาไปหน้าอนุญาตของ Facebook (ขากลับเข้าที่ /auth/facebook/callback)
    Route::get('/pages/connect/facebook', [\App\Http\Controllers\Admin\FortunePagesController::class, 'connectViaOAuth'])->name('pages.connect-oauth');
    Route::post('/pages/discover', [\App\Http\Controllers\Admin\FortunePagesController::class, 'discover'])->name('pages.discover');
    Route::post('/pages/quick-add', [\App\Http\Controllers\Admin\FortunePagesController::class, 'quickAdd'])->name('pages.quick-add');
    Route::get('/pages/create', [\App\Http\Controllers\Admin\FortunePagesController::class, 'create'])->name('pages.create');
    Route::post('/pages', [\App\Http\Controllers\Admin\FortunePagesController::class, 'store'])->name('pages.store');
    Route::get('/pages/{fortunePage}/edit', [\App\Http\Controllers\Admin\FortunePagesController::class, 'edit'])->name('pages.edit');
    Route::put('/pages/{fortunePage}', [\App\Http\Controllers\Admin\FortunePagesController::class, 'update'])->name('pages.update');
    Route::patch('/pages/{fortunePage}/toggle', [\App\Http\Controllers\Admin\FortunePagesController::class, 'toggle'])->name('pages.toggle');
    Route::post('/pages/{fortunePage}/test', [\App\Http\Controllers\Admin\FortunePagesController::class, 'test'])->name('pages.test');
    // 📡 (2026-08-15) ปุ่มซ่อม "ต่อสายเว็บฮุก" — ปกติสวิตช์เปิด/ปิดต่อสายให้เองแล้ว
    //    ปุ่มนี้ไว้ใช้กับสาขาที่เพิ่มไว้ก่อนมีระบบนี้ หรือตอนต่อสายพลาดเพราะ Graph ล่ม
    Route::post('/pages/{fortunePage}/subscribe', [\App\Http\Controllers\Admin\FortunePagesController::class, 'subscribe'])->name('pages.subscribe');

    // 🔁 (2026-11-07) รีโพสจากเพจหลักลงเพจสาขา — เปิด/ปิด ตั้งค่า ดูแผน ประวัติ (รายสาขา)
    Route::get('/reposts', [\App\Http\Controllers\Admin\FortuneRepostController::class, 'index'])->name('reposts.index');
    Route::put('/reposts/{fortunePage}', [\App\Http\Controllers\Admin\FortuneRepostController::class, 'update'])->name('reposts.update');
    Route::patch('/reposts/{fortunePage}/toggle', [\App\Http\Controllers\Admin\FortuneRepostController::class, 'toggle'])->name('reposts.toggle');
    Route::get('/reposts/{fortunePage}/preview', [\App\Http\Controllers\Admin\FortuneRepostController::class, 'preview'])->name('reposts.preview');
    Route::post('/reposts/{fortunePage}/run', [\App\Http\Controllers\Admin\FortuneRepostController::class, 'runNow'])->name('reposts.run');
    Route::delete('/reposts/history/{repost}', [\App\Http\Controllers\Admin\FortuneRepostController::class, 'cancel'])->name('reposts.cancel');

    // Cloudflare Workers AI (สำหรับเจนภาพดวงประจำวัน)
    Route::put('/channels/cloudflare-ai', [FortuneChannelController::class, 'updateCloudflareAi'])->name('channels.cloudflare-ai.update');
    Route::post('/channels/test-cloudflare-ai', [FortuneChannelController::class, 'testCloudflareAi'])->name('channels.test-cloudflare-ai');

    // หมวดหมู่
    Route::resource('categories', FortuneCategoriesController::class)->except('show');

    // ประวัติการทำนาย
    Route::get('/readings/export/csv', [FortuneReadingsController::class, 'export'])->name('readings.export');
    // ↪️ (2026-08-07) ยุบเข้าศูนย์รวมบิล — คงชื่อ route ไว้ (dashboard/settings/show back-link เรียกอยู่)
    //    แปลง reading_type → package ให้ด้วย ลิงก์เก่าที่กรองไว้จะยังกรองถูกตัว
    Route::get('/readings', function () {
        $q = request()->query();
        $map = ['deep' => 'deep', 'celtic_cross' => 'celtic', 'free_card' => 'free_card', 'basic' => 'basic'];
        if (! empty($q['reading_type']) && isset($map[$q['reading_type']])) {
            $q['package'] = $map[$q['reading_type']];
            unset($q['reading_type']);
        }

        return redirect()->route('admin.fortune.bills.index', $q);
    })->name('readings.index');
    Route::get('/readings/{reading}', [FortuneReadingsController::class, 'show'])->name('readings.show');
    Route::get('/readings/{reading}/edit', [FortuneReadingsController::class, 'edit'])->name('readings.edit');
    Route::put('/readings/{reading}', [FortuneReadingsController::class, 'update'])->name('readings.update');
    Route::get('/readings/{reading}/status', [FortuneReadingsController::class, 'status'])->name('readings.status');
    Route::delete('/readings/{reading}', [FortuneReadingsController::class, 'destroy'])->name('readings.destroy');
    Route::post('/readings/{reading}/retry-deep', [FortuneReadingsController::class, 'retryDeepReading'])->name('readings.retry-deep');
    Route::post('/readings/{reading}/resend-deep', [FortuneReadingsController::class, 'resendDeepReading'])->name('readings.resend-deep');
    Route::post('/readings/{reading}/recover-pay-first', [FortuneReadingsController::class, 'recoverPayFirstReading'])->name('readings.recover-pay-first');
    // 🤖 (2026-09-02) แอดมินถามแทนลูกค้า เลน Deep 39 (คู่แฝด celtic-cross.ask-ai)
    Route::post('/readings/{reading}/ask-ai', [FortuneReadingsController::class, 'adminAskAi'])->name('readings.ask-ai');

    // 🖼️ แบนเนอร์ DM
    Route::prefix('banners')->name('banners.')->group(function () {
        Route::get('/', [FortuneBannerController::class, 'index'])->name('index');
        Route::get('/create', [FortuneBannerController::class, 'create'])->name('create');
        Route::post('/', [FortuneBannerController::class, 'store'])->name('store');
        Route::get('/{banner}/edit', [FortuneBannerController::class, 'edit'])->name('edit');
        Route::put('/{banner}', [FortuneBannerController::class, 'update'])->name('update');
        Route::delete('/{banner}', [FortuneBannerController::class, 'destroy'])->name('destroy');
        Route::post('/{banner}/toggle', [FortuneBannerController::class, 'toggle'])->name('toggle');
        Route::post('/reorder', [FortuneBannerController::class, 'reorder'])->name('reorder');
        Route::post('/settings', [FortuneBannerController::class, 'saveSettings'])->name('settings');

        // 🃏 (2026-08-26) การ์ดทางเข้า — เปลี่ยนรูป + พิมพ์คำบนการ์ดทีละใบ
        //   {card} คือ card_key (entry-free / entry-vip / day-0..6) ตรวจกับทะเบียนในคอนโทรลเลอร์
        Route::post('/cards/{card}', [FortuneBannerController::class, 'saveCard'])->name('cards.save');
        Route::delete('/cards/{card}/image', [FortuneBannerController::class, 'resetCardImage'])->name('cards.reset-image');
    });

    // 📜 (2026-06-06) กติกาก่อนจองคิว (Consent Gate) — รูป + คำเตือน + เตือนตอนยกเลิก
    Route::prefix('consent')->name('consent.')->group(function () {
        Route::get('/', [FortuneConsentController::class, 'index'])->name('index');
        Route::post('/settings', [FortuneConsentController::class, 'saveSettings'])->name('settings');
        Route::get('/create', [FortuneConsentController::class, 'create'])->name('create');
        Route::post('/', [FortuneConsentController::class, 'store'])->name('store');
        Route::get('/{consent}/edit', [FortuneConsentController::class, 'edit'])->name('edit');
        Route::put('/{consent}', [FortuneConsentController::class, 'update'])->name('update');
        Route::delete('/{consent}', [FortuneConsentController::class, 'destroy'])->name('destroy');
        Route::post('/{consent}/toggle', [FortuneConsentController::class, 'toggle'])->name('toggle');
        Route::post('/reorder', [FortuneConsentController::class, 'reorder'])->name('reorder');
    });

    // 💬 ข้อความชวนดูดวง (สุ่ม) — ส่งแทนรูปเมื่อลูกค้าได้รูปในสัปดาห์นี้แล้ว
    Route::prefix('invite-messages')->name('invite-messages.')->group(function () {
        Route::get('/', [FortuneInviteMessageController::class, 'index'])->name('index');
        Route::post('/', [FortuneInviteMessageController::class, 'store'])->name('store');
        Route::put('/{inviteMessage}', [FortuneInviteMessageController::class, 'update'])->name('update');
        Route::delete('/{inviteMessage}', [FortuneInviteMessageController::class, 'destroy'])->name('destroy');
        Route::post('/{inviteMessage}/toggle', [FortuneInviteMessageController::class, 'toggle'])->name('toggle');
        Route::post('/reorder', [FortuneInviteMessageController::class, 'reorder'])->name('reorder');
        Route::post('/settings', [FortuneInviteMessageController::class, 'saveSettings'])->name('settings');
        // 🌍 (2026-06-07) ตัวกรองกลุ่มเป้าหมาย DM กลับ (สัญชาติ + อายุ) + เปิด/ปิดหมวด
        Route::post('/audience-filters', [FortuneInviteMessageController::class, 'saveAudienceFilters'])->name('audience-filters');
        Route::post('/categories', [FortuneInviteMessageController::class, 'saveCategories'])->name('categories');
    });

    // 📚 RAG Admin Q&A — เก็บ + ใช้คำตอบของแอดมินเป็น few-shot
    Route::prefix('admin-qa')->name('admin-qa.')->group(function () {
        Route::get('/', [FortuneAdminQAController::class, 'index'])->name('index');
        Route::get('/{qa}/edit', [FortuneAdminQAController::class, 'edit'])->name('edit');
        Route::put('/{qa}', [FortuneAdminQAController::class, 'update'])->name('update');
        Route::post('/{qa}/toggle', [FortuneAdminQAController::class, 'toggleActive'])->name('toggle');
        Route::post('/{qa}/reembed', [FortuneAdminQAController::class, 'reembed'])->name('reembed');
        Route::delete('/{qa}', [FortuneAdminQAController::class, 'destroy'])->name('destroy');
        Route::post('/settings', [FortuneAdminQAController::class, 'updateSettings'])->name('settings');
    });

    // 🧠 (2026-06-01) คลังความรู้แม่หมอ (RAG) — สุขภาพ/ฮวงจุ้ย/เจ้าที่/องค์เทพ/ไสยศาสตร์
    Route::prefix('knowledge')->name('knowledge.')->group(function () {
        Route::get('/', [FortuneKnowledgeController::class, 'index'])->name('index');
        Route::get('/create', [FortuneKnowledgeController::class, 'create'])->name('create');
        Route::post('/', [FortuneKnowledgeController::class, 'store'])->name('store');
        Route::get('/{knowledge}/edit', [FortuneKnowledgeController::class, 'edit'])->name('edit');
        Route::put('/{knowledge}', [FortuneKnowledgeController::class, 'update'])->name('update');
        Route::delete('/{knowledge}', [FortuneKnowledgeController::class, 'destroy'])->name('destroy');
        Route::post('/{knowledge}/toggle', [FortuneKnowledgeController::class, 'toggle'])->name('toggle');
    });

    // ระบบเทคโอเวอร์ (Takeover Control) — แม่หมอ/แอดมินคุยแทน AI
    Route::prefix('takeover')->name('takeover.')->group(function () {
        Route::get('/', [FortuneTakeoverController::class, 'index'])->name('index');
        Route::get('/{reading}', [FortuneTakeoverController::class, 'show'])->name('show');
        Route::get('/{reading}/status', [FortuneTakeoverController::class, 'status'])->name('status');
        Route::post('/{reading}/takeover', [FortuneTakeoverController::class, 'takeover'])->name('takeover');
        Route::post('/{reading}/resume', [FortuneTakeoverController::class, 'resume'])->name('resume');
        Route::post('/{reading}/extend', [FortuneTakeoverController::class, 'extend'])->name('extend');
        Route::post('/{reading}/send-message', [FortuneTakeoverController::class, 'sendMessage'])->name('send-message');
        // 🚫 (2026-05-23) แบน user จากหน้า takeover — กดที่ชื่อคนกำลังแชท แบนได้แม้ยังไม่สร้างบิล
        Route::post('/{reading}/ban', [FortuneTakeoverController::class, 'ban'])->name('ban');
    });

    // 🚫 (2026-05-22) ระบบคุก (Ban/Jail) — ห้ามบอทคุยกับ user ที่ไม่เหมาะสม
    Route::prefix('bans')->name('bans.')->group(function () {
        Route::get('/', [FortuneBanController::class, 'index'])->name('index');
        Route::post('/', [FortuneBanController::class, 'store'])->name('store');
        Route::delete('/{ban}', [FortuneBanController::class, 'destroy'])->name('destroy');
    });

    // 🔗 (2026-08-09) คอมเมนต์แปะลิงก์ → บอทบล็อกคนโพสต์ทันที + แอดมินไปลบคอมเมนต์เอง
    //   บอทซ่อนคอมเมนต์เองไม่ได้ (pages_manage_engagement ติด App Review)
    //   หน้านี้รวม permalink ให้กดไปลบ + ปุ่มปลดบล็อกเมื่อบล็อกพลาดคนจริง
    Route::prefix('comment-link-blocks')->name('comment-link-blocks.')->group(function () {
        Route::get('/', [FortuneCommentLinkBlockController::class, 'index'])->name('index');
        Route::post('/mark-all-read', [FortuneCommentLinkBlockController::class, 'markAllRead'])->name('mark-all-read');
        // 📩 แจ้งเตือนแอดมินทาง Messenger (ฟรี ไม่กินโควต้าแบบ LINE)
        Route::post('/notify/save', [FortuneCommentLinkBlockController::class, 'saveNotify'])->name('notify.save');
        Route::post('/notify/bind-code', [FortuneCommentLinkBlockController::class, 'bindCode'])->name('notify.bind-code');
        Route::post('/notify/test', [FortuneCommentLinkBlockController::class, 'testNotify'])->name('notify.test');
        Route::post('/{block}/unblock', [FortuneCommentLinkBlockController::class, 'unblock'])->name('unblock');
        Route::post('/{block}/mark-deleted', [FortuneCommentLinkBlockController::class, 'markDeleted'])->name('mark-deleted');
        Route::post('/{block}/mark-read', [FortuneCommentLinkBlockController::class, 'markRead'])->name('mark-read');
    });

    // คำถามที่ AI ตอบไม่ได้ — รอแอดมินตอบกลับ
    Route::prefix('saved-questions')->name('saved-questions.')->group(function () {
        Route::get('/', [FortuneSavedQuestionsController::class, 'index'])->name('index');
        Route::post('/{question}/reply', [FortuneSavedQuestionsController::class, 'reply'])->name('reply');
        Route::post('/{question}/resend', [FortuneSavedQuestionsController::class, 'resend'])->name('resend');
        Route::delete('/{question}', [FortuneSavedQuestionsController::class, 'destroy'])->name('destroy');
    });

    // จัดการผู้ใช้ดูดวง + ส่งข้อความ
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [FortuneUsersController::class, 'index'])->name('index');
        Route::get('/{platform}/{userId}', [FortuneUsersController::class, 'show'])->name('show');
        Route::post('/send-message', [FortuneUsersController::class, 'sendMessage'])->name('send-message');
        Route::post('/broadcast', [FortuneUsersController::class, 'broadcastMessage'])->name('broadcast');
        Route::post('/quick-add-credits', [FortuneUsersController::class, 'quickAddCredits'])->name('quick-add-credits');
        // 🔒 (2026-05-04) Reset pay-later eligibility — admin override
        Route::post('/{platform}/{userId}/reset-pay-later', [FortuneUsersController::class, 'resetPayLaterEligibility'])->name('reset-pay-later');
    });

    // 👤 (2026-05-14) บุคลิกลูกค้า (Persona Memory) — RPG Character Sheet
    Route::prefix('personas')->name('personas.')->group(function () {
        Route::get('/', [FortunePersonasController::class, 'index'])->name('index');
        Route::get('/{id}', [FortunePersonasController::class, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/export', [FortunePersonasController::class, 'exportMarkdown'])->whereNumber('id')->name('export');
    });

    // เทมเพลตตอบกลับ
    Route::resource('response-templates', FortuneResponseTemplatesController::class)->except('show');
    Route::post('/response-templates/{response_template}/set-default', [FortuneResponseTemplatesController::class, 'setDefault'])
        ->name('response-templates.set-default');
    Route::post('/response-templates-preview', [FortuneResponseTemplatesController::class, 'preview'])
        ->name('response-templates.preview');

    // 🧾 (2026-08-07) ศูนย์รวมบิลดูดวง — ยุบ billing + readings + celtic-cross list มาที่เดียว
    //   เจ้าของ: "มันคือการจัดการบิลดูดวงทั้งคู่ แค่คนละแพคเกจ แยกกันแล้วมันงง"
    //   ⚠️ หน้านี้ "อ่านอย่างเดียว" — ปุ่มจัดการทุกตัวยิงไป endpoint เดิม (billing.* / celtic-cross.*)
    //      ของเดิมจึงไม่ถูกแตะเลย และยังเข้าใช้ URL เดิมได้ตามปกติ
    Route::prefix('bills')->name('bills.')->group(function () {
        Route::get('/', [FortuneBillsController::class, 'index'])->name('index');
        Route::get('/export', [FortuneBillsController::class, 'export'])->name('export');
    });

    // จัดการบิลดูดวง
    Route::prefix('billing')->name('billing.')->group(function () {
        // ↪️ (2026-08-07) ยุบเข้าศูนย์รวมบิล — คง **ชื่อ route** ไว้เพราะมีที่เรียกใช้ 12+ จุด
        //    (config/menus.php, dashboard, settings, floating-bills, sidebar) ถ้าลบชื่อจะพังหมด
        //    status key ตรงกันอยู่แล้ว: paid / pending / floating / free
        Route::get('/', fn () => redirect()->route('admin.fortune.bills.index', request()->query()))->name('index');
        Route::get('/floating-bills', [FortuneBillingController::class, 'floatingBills'])->name('floating-bills');
        Route::get('/search-users', [FortuneBillingController::class, 'searchUsers'])->name('search-users');
        Route::post('/{reading}/assign', [FortuneBillingController::class, 'assignToUser'])->name('assign');
        Route::post('/{reading}/manual-confirm', [FortuneBillingController::class, 'manualConfirm'])->name('manual-confirm');
        Route::post('/{reading}/void', [FortuneBillingController::class, 'void'])->name('void');
        Route::post('/{reading}/retry-fortune', [FortuneBillingController::class, 'retryFortune'])->name('retry-fortune');
        Route::get('/export-revenue', [FortuneBillingController::class, 'exportRevenue'])->name('export-revenue');
        Route::get('/stats', [FortuneBillingController::class, 'statsApi'])->name('stats');

        // 💳 (2026-05-09) Stripe payment management
        Route::post('/{reading}/stripe-refund', [FortuneBillingController::class, 'stripeRefund'])->name('stripe-refund');
        Route::post('/{reading}/stripe-expire', [FortuneBillingController::class, 'stripeExpire'])->name('stripe-expire');
        Route::post('/{reading}/stripe-resync', [FortuneBillingController::class, 'stripeResync'])->name('stripe-resync');
    });

    // คอมมิชชั่นดูดวง (Fortune Commission Management)
    Route::prefix('commissions')->name('commissions.')->group(function () {
        Route::get('/', [FortuneCommissionController::class, 'index'])->name('index');
        Route::get('/manage', [FortuneCommissionController::class, 'manage'])->name('manage');
        Route::get('/export', [FortuneCommissionController::class, 'exportCsv'])->name('export');
        Route::get('/{commission}', [FortuneCommissionController::class, 'show'])->name('show');
        Route::post('/approve', [FortuneCommissionController::class, 'approve'])->name('approve');
        Route::post('/{commission}/reject', [FortuneCommissionController::class, 'reject'])->name('reject');
        Route::post('/{commission}/adjust', [FortuneCommissionController::class, 'adjustAmount'])->name('adjust');
        Route::post('/pay', [FortuneCommissionController::class, 'payOut'])->name('pay');
        Route::post('/settings', [FortuneCommissionController::class, 'updateSettings'])->name('update-settings');
        Route::post('/create-manual', [FortuneCommissionController::class, 'createManual'])->name('create-manual');
    });

    // ผังสายงานดูดวง (Fortune Referral Tree)
    Route::prefix('referral-tree')->name('referral-tree.')->group(function () {
        Route::get('/', [FortuneCommissionController::class, 'referralTree'])->name('index');
        Route::get('/{member}/tree-data', [FortuneCommissionController::class, 'getReferralTreeData'])->name('tree-data');
    });

    // จัดการเครดิตดูดวงฟรีรายคน
    Route::prefix('credits')->name('credits.')->group(function () {
        Route::get('/', [FortuneUserCreditController::class, 'index'])->name('index');
        Route::post('/add-credits', [FortuneUserCreditController::class, 'addCredits'])->name('add-credits');
        Route::post('/{credit}/reset-daily', [FortuneUserCreditController::class, 'resetDaily'])->name('reset-daily');
        Route::post('/{credit}/set-unlimited', [FortuneUserCreditController::class, 'setUnlimited'])->name('set-unlimited');
        Route::post('/{credit}/reset-all', [FortuneUserCreditController::class, 'resetAll'])->name('reset-all');
        Route::delete('/{credit}', [FortuneUserCreditController::class, 'destroy'])->name('destroy');
    });

    // การตลาดอัตโนมัติ (AI Marketing Campaigns)
    Route::prefix('marketing')->name('marketing.')->group(function () {
        Route::get('/', [FortuneMarketingController::class, 'index'])->name('index');
        Route::get('/create', [FortuneMarketingController::class, 'create'])->name('create');
        Route::post('/', [FortuneMarketingController::class, 'store'])->name('store');
        Route::get('/{campaign}/edit', [FortuneMarketingController::class, 'edit'])->name('edit');
        Route::put('/{campaign}', [FortuneMarketingController::class, 'update'])->name('update');
        Route::delete('/{campaign}', [FortuneMarketingController::class, 'destroy'])->name('destroy');
        Route::post('/{campaign}/generate-message', [FortuneMarketingController::class, 'generateMessage'])->name('generate-message');
        Route::post('/{campaign}/activate', [FortuneMarketingController::class, 'activate'])->name('activate');
        Route::post('/{campaign}/pause', [FortuneMarketingController::class, 'pause'])->name('pause');
        Route::post('/{campaign}/cancel', [FortuneMarketingController::class, 'cancel'])->name('cancel');
        Route::post('/{campaign}/send-now', [FortuneMarketingController::class, 'sendNow'])->name('send-now');
        Route::post('/preview', [FortuneMarketingController::class, 'preview'])->name('preview');
    });

    // ดวงรายวันอัตโนมัติ (Daily Horoscope Auto-Posting)
    Route::prefix('horoscope')->name('horoscope.')->group(function () {
        Route::get('/', [FortuneHoroscopeController::class, 'index'])->name('index');
        Route::get('/create', [FortuneHoroscopeController::class, 'create'])->name('create');
        Route::post('/', [FortuneHoroscopeController::class, 'store'])->name('store');
        Route::get('/{campaign}/edit', [FortuneHoroscopeController::class, 'edit'])->name('edit');
        Route::put('/{campaign}', [FortuneHoroscopeController::class, 'update'])->name('update');
        Route::delete('/{campaign}', [FortuneHoroscopeController::class, 'destroy'])->name('destroy');
        Route::post('/{campaign}/activate', [FortuneHoroscopeController::class, 'activate'])->name('activate');
        Route::post('/{campaign}/pause', [FortuneHoroscopeController::class, 'pause'])->name('pause');
        Route::post('/{campaign}/generate-now', [FortuneHoroscopeController::class, 'generateNow'])->name('generate-now');
        Route::post('/{campaign}/publish-now', [FortuneHoroscopeController::class, 'publishNow'])->name('publish-now');
        Route::get('/{campaign}/content-history', [FortuneHoroscopeController::class, 'contentHistory'])->name('content-history');
        Route::get('/{campaign}/post-history', [FortuneHoroscopeController::class, 'postHistory'])->name('post-history');
        Route::get('/{campaign}/preview/{date?}', [FortuneHoroscopeController::class, 'previewContent'])->where('date', '\d{4}-\d{2}-\d{2}')->name('preview');
    });

    // ========================================
    // SLIP VERIFICATION LOGS — ประวัติการตรวจสลิป (SlipOK) audit
    // ========================================
    Route::get('slip-logs', [FortuneSlipLogController::class, 'index'])->name('slip-logs.index');

    // 📈 (2026-11-14) ยอดเข้าห้องแม่หมอ — แชทเพจ FB → เว็บจันทรา ทีละขั้น (อ่านอย่างเดียว)
    Route::get('web-funnel', [FortuneWebFunnelController::class, 'index'])->name('web-funnel.index');
    // 🖼️ (2026-06-03) สตรีมรูปสลิปที่ส่งไปตรวจ (auth admin เท่านั้น — PDPA) เพื่อ debug no_qr
    Route::get('slip-logs/{log}/image', [FortuneSlipLogController::class, 'image'])->name('slip-logs.image');

    // ========================================
    // 🪪 (2026-06-09) SLIPOK ACCOUNT POOL — หมุนหลายบัญชี SlipOK กัน quota ตัน
    // ========================================
    Route::prefix('slipok-accounts')->name('slipok-accounts.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\FortuneSlipOkAccountController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Admin\FortuneSlipOkAccountController::class, 'store'])->name('store');
        Route::put('/mode', [\App\Http\Controllers\Admin\FortuneSlipOkAccountController::class, 'updateMode'])->name('update-mode');
        Route::put('/{account}', [\App\Http\Controllers\Admin\FortuneSlipOkAccountController::class, 'update'])->name('update');
        Route::delete('/{account}', [\App\Http\Controllers\Admin\FortuneSlipOkAccountController::class, 'destroy'])->name('destroy');
        Route::post('/{account}/toggle', [\App\Http\Controllers\Admin\FortuneSlipOkAccountController::class, 'toggle'])->name('toggle');
        Route::post('/{account}/test', [\App\Http\Controllers\Admin\FortuneSlipOkAccountController::class, 'test'])->name('test');
    });

    // ========================================
    // CELTIC CROSS TAROT — โหมดดูดวงไพ่ยิปซีเต็มสำรับ 99฿
    // ========================================
    Route::prefix('celtic-cross')->name('celtic-cross.')->group(function () {
        Route::get('/', [FortuneCelticCrossController::class, 'index'])->name('index');
        Route::put('/settings', [FortuneCelticCrossController::class, 'updateSettings'])->name('settings.update');
        Route::get('/readings/{reading}', [FortuneCelticCrossController::class, 'showReading'])->name('show');
        // 🔄 (2026-05-04) Reset reading — admin force ให้ลูกค้าเปิดไพ่ใหม่ (route ขาดหาย ทำให้ show page crash)
        Route::post('/readings/{reading}/reset', [FortuneCelticCrossController::class, 'resetReading'])->name('reset');
        // 🔄 (2026-05-16) Restore active chat — เปิด Pro Session กลับให้ลูกค้าคุยต่อตามเวลาที่เหลือ
        Route::post('/readings/{reading}/restore', [FortuneCelticCrossController::class, 'restoreActiveChat'])->name('restore');
        // ⏰ (2026-05-22) Extend Pro Session — admin มอบเวลาคุยกับแม่หมอเพิ่ม (add หรือ reset)
        Route::post('/readings/{reading}/extend', [FortuneCelticCrossController::class, 'extendProSession'])->name('extend');
        // 🗑️ (2026-05-04) Cancel reading — ลบบิลที่ขัดกัน (pending payment ค้าง) — ปลอดภัยถ้ายังไม่จ่าย
        Route::post('/readings/{reading}/cancel', [FortuneCelticCrossController::class, 'cancelReading'])->name('cancel');
        // 🚀 (2026-05-08) Force Approve — โอนยอดไม่ตรง → admin มาร์คจ่ายแล้ว + push เริ่มเปิดไพ่ (ใช้แทนเปิด SMS app มือถือ)
        Route::post('/readings/{reading}/force-approve', [FortuneCelticCrossController::class, 'forceApprove'])->name('force-approve');
        // ⛔ (2026-06-08) Void Approval — ยกเลิกการอนุมัติบิลที่กดผิด/ลูกค้าไม่ได้จ่าย (reverse confirmPayment + UPA/SMS/commission)
        Route::post('/readings/{reading}/void-approval', [FortuneCelticCrossController::class, 'voidApproval'])->name('void-approval');
        // 🤖 (2026-05-17 Phase 2) Admin Ask AI — AJAX sync endpoint (return JSON, ไม่ใช่ redirect)
        Route::post('/readings/{reading}/ask-ai', [FortuneCelticCrossController::class, 'adminAskAi'])->name('ask-ai');
        // 🚨 (2026-05-05) Emergency Recovery — กู้บิลด่วน (ใส่เลขบิล / auto-scan)
        Route::get('/emergency-recover', [FortuneCelticCrossController::class, 'emergencyRecover'])->name('emergency-recover');
        Route::post('/emergency-recover', [FortuneCelticCrossController::class, 'emergencyRecoverAction'])->name('emergency-recover.action');
    });

    // ========================================
    // 🐛 DEBUG TOOLS — admin self-service debugging (tail log + AI sync test)
    // ========================================
    Route::prefix('debug-tools')->name('debug-tools.')->group(function () {
        Route::get('/', [FortuneDebugToolsController::class, 'index'])->name('index');
        Route::get('/logs', [FortuneDebugToolsController::class, 'tailLog'])->middleware('can:view-system-log')->name('logs');
        Route::post('/test-ai', [FortuneDebugToolsController::class, 'testAi'])->name('test-ai');
        // 🔀 (2026-07-03) สลับแพ็กเกจบิล 39 (Deep) ↔ 99 (Celtic) — แอดมินแก้เคสลูกค้าเปิดผิดแพ็กเกจ
        Route::get('/bill-info', [FortuneDebugToolsController::class, 'billInfo'])->name('bill-info');
        Route::post('/switch-package', [FortuneDebugToolsController::class, 'switchPackage'])->name('switch-package');
    });

    // ========================================
    // MYSTIC CONTENT — โพสคอนเทนต์สายมูอัตโนมัติ (Facebook Page)
    // ========================================
    Route::prefix('mystic')->name('mystic.')->group(function () {
        Route::get('/', [FortuneMysticController::class, 'index'])->name('index');
        Route::put('/settings', [FortuneMysticController::class, 'updateSettings'])->name('settings.update');
        Route::put('/topics/{topic}', [FortuneMysticController::class, 'updateTopic'])->name('topics.update');
        Route::post('/publish-now', [FortuneMysticController::class, 'publishNow'])->name('publish-now');
        Route::get('/posts/{post}', [FortuneMysticController::class, 'showPost'])->name('posts.show');
    });

    // ========================================
    // CONTENT CAMPAIGNS — โพสคอนเทนต์อัตโนมัติหลายแคมเปญ (2026-07-10)
    // generalize จากระบบสายมู: แต่ละแคมเปญคนละแนว คนละเวลา อิสระจากกัน
    // ========================================
    Route::prefix('content-campaigns')->name('content-campaigns.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\ContentCampaignController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Admin\ContentCampaignController::class, 'store'])->name('store');
        Route::post('/disable-all', [\App\Http\Controllers\Admin\ContentCampaignController::class, 'disableAll'])->name('disable-all');
        Route::get('/posts/{post}', [\App\Http\Controllers\Admin\ContentCampaignController::class, 'showPost'])->name('posts.show');
        Route::put('/{campaign}', [\App\Http\Controllers\Admin\ContentCampaignController::class, 'update'])->name('update');
        Route::post('/{campaign}/toggle', [\App\Http\Controllers\Admin\ContentCampaignController::class, 'toggle'])->name('toggle');
        Route::delete('/{campaign}', [\App\Http\Controllers\Admin\ContentCampaignController::class, 'destroy'])->name('destroy');
        Route::post('/{campaign}/publish-now', [\App\Http\Controllers\Admin\ContentCampaignController::class, 'publishNow'])->name('publish-now');
    });

    // ========================================
    // HOROSCOPE PUBLIC — จัดการระบบดูดวงสาธารณะ (frontend)
    // ========================================
    Route::prefix('horoscope-public')->name('horoscope-public.')->group(function () {
        // ตั้งค่าทั่วไป
        Route::get('/settings', [HoroscopePublicSettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [HoroscopePublicSettingsController::class, 'update'])->name('settings.update');

        // ดวงรายวัน 7+1 วันเกิด — ดูรายการ / สั่งสร้างซ้ำมือ / ลบใบที่พัง
        //
        // 🗑️ (2026-09-09) ถอดหน้า "จัดการ 12 ราศี" ออกจาก prefix นี้
        //    ตาราง horoscope_zodiac_signs บน prod = 0 แถว (ไม่เคยรัน
        //    HoroscopeZodiacSignSeeder) ⇒ ตลอดอายุระบบไม่เคยมี prediction
        //    ชนิด zodiac สักใบ · หน้าเลยว่างเปล่ามาตลอด
        //    เหลือไว้เฉพาะเลนวันเกิดที่วิ่งจริง (cron 00:01 วันละ 8 ใบ)
        Route::prefix('daily')->name('daily.')->group(function () {
            Route::get('/', [HoroscopeDailyPredictionController::class, 'index'])->name('index');
            Route::post('/generate', [HoroscopeDailyPredictionController::class, 'generate'])->name('generate');
            Route::delete('/{prediction}', [HoroscopeDailyPredictionController::class, 'destroy'])->name('destroy');
        });

        // จัดการพจนานุกรมฝัน
        Route::prefix('dream')->name('dream.')->group(function () {
            // หมวดหมู่
            Route::get('/categories', [HoroscopeDreamManagementController::class, 'categories'])->name('categories');
            Route::get('/categories/create', [HoroscopeDreamManagementController::class, 'createCategory'])->name('categories.create');
            Route::post('/categories', [HoroscopeDreamManagementController::class, 'storeCategory'])->name('categories.store');
            Route::get('/categories/{category}/edit', [HoroscopeDreamManagementController::class, 'editCategory'])->name('categories.edit');
            Route::put('/categories/{category}', [HoroscopeDreamManagementController::class, 'updateCategory'])->name('categories.update');
            Route::delete('/categories/{category}', [HoroscopeDreamManagementController::class, 'destroyCategory'])->name('categories.destroy');

            // พจนานุกรม (สัญลักษณ์ฝัน)
            Route::get('/', [HoroscopeDreamManagementController::class, 'index'])->name('index');
            Route::get('/create', [HoroscopeDreamManagementController::class, 'create'])->name('create');
            Route::post('/', [HoroscopeDreamManagementController::class, 'store'])->name('store');
            Route::get('/{symbol}/edit', [HoroscopeDreamManagementController::class, 'edit'])->name('edit');
            Route::put('/{symbol}', [HoroscopeDreamManagementController::class, 'update'])->name('update');
            Route::delete('/{symbol}', [HoroscopeDreamManagementController::class, 'destroy'])->name('destroy');

            // ผลทำนายฝัน
            Route::get('/readings', [HoroscopeDreamManagementController::class, 'readings'])->name('readings');
            Route::get('/readings/{reading}', [HoroscopeDreamManagementController::class, 'showReading'])->name('readings.show');
            Route::delete('/readings/{reading}', [HoroscopeDreamManagementController::class, 'destroyReading'])->name('readings.destroy');
        });

        // Analytics
        Route::get('/analytics', [HoroscopeAnalyticsController::class, 'index'])->name('analytics');
        Route::get('/analytics/data', [HoroscopeAnalyticsController::class, 'getData'])->name('analytics.data');
    });
});

// ========================================
// AI API KEYS MANAGEMENT
// ========================================
Route::prefix('ai-api-keys')->name('ai-api-keys.')->group(function () {
    // Dashboard
    Route::get('/', [AiApiKeyController::class, 'index'])->name('index');
    Route::get('/stats', [AiApiKeyController::class, 'stats'])->name('stats');
    Route::get('/logs', [AiApiKeyController::class, 'logs'])->name('logs');
    // 🆕 (2026-05-13) AI Usage Dashboard — กราฟเส้น token usage ย้อนหลัง
    Route::get('/usage-dashboard', [AiApiKeyController::class, 'usageDashboard'])->name('usage-dashboard');
    Route::get('/usage-dashboard/data', [AiApiKeyController::class, 'usageDashboardData'])->name('usage-dashboard.data');

    // Provider specific
    Route::get('/provider/{provider}', [AiApiKeyController::class, 'provider'])->name('provider');
    Route::get('/provider/{provider}/stats', [AiApiKeyController::class, 'stats'])->name('provider.stats');
    Route::put('/provider/{provider}/settings', [AiApiKeyController::class, 'updateSettings'])->name('provider.settings');

    // CRUD
    Route::get('/create/{provider?}', [AiApiKeyController::class, 'create'])->name('create');
    Route::post('/', [AiApiKeyController::class, 'store'])->name('store');
    Route::get('/{id}/edit', [AiApiKeyController::class, 'edit'])->name('edit');
    Route::put('/{id}', [AiApiKeyController::class, 'update'])->name('update');
    Route::delete('/{id}', [AiApiKeyController::class, 'destroy'])->name('destroy');

    // Actions
    Route::post('/{id}/toggle', [AiApiKeyController::class, 'toggle'])->name('toggle');
    Route::post('/{id}/reset-errors', [AiApiKeyController::class, 'resetErrors'])->name('reset-errors');
    Route::post('/{id}/test', [AiApiKeyController::class, 'test'])->name('test');
    Route::post('/{id}/credits', [AiApiKeyController::class, 'credits'])->name('credits');
    // 🔴 (2026-05-01) Clear critical state — admin ตรวจสอบแล้วและยืนยันให้ key กลับมาใช้
    Route::post('/{id}/clear-critical', [AiApiKeyController::class, 'clearCritical'])->name('clear-critical');

    // 🩺 (2026-05-07) Manual recheck — admin ลอง probe ทันที (ข้าม backoff)
    Route::post('/{id}/recheck-now', [AiApiKeyController::class, 'recheckNow'])->name('recheck-now');

    // Logs for specific key
    Route::get('/{id}/logs', [AiApiKeyController::class, 'logs'])->name('key.logs');
});

// ============================================
// ตลาดไทยพร้อม (Fresh Market) 🏪
// ============================================
Route::prefix('fresh-market')->name('fresh-market.')->group(function () {
    // แดชบอร์ด
    Route::get('/', [FreshMarketController::class, 'dashboard'])->name('dashboard');

    // ตั้งค่า
    Route::get('/settings', [FreshMarketController::class, 'settings'])->name('settings');
    Route::put('/settings', [FreshMarketController::class, 'updateSettings'])->name('settings.update');

    // หมวดหมู่
    Route::get('/categories', [FreshMarketController::class, 'categories'])->name('categories');
    Route::post('/categories', [FreshMarketController::class, 'storeCategory'])->name('categories.store');
    Route::put('/categories/{category}', [FreshMarketController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories/{category}', [FreshMarketController::class, 'destroyCategory'])->name('categories.destroy');
    Route::patch('/categories/{category}/toggle', [FreshMarketController::class, 'toggleCategory'])->name('categories.toggle');
    Route::post('/categories/reorder', [FreshMarketController::class, 'reorderCategories'])->name('categories.reorder');

    // ผู้ขาย
    Route::get('/sellers', [FreshMarketController::class, 'sellers'])->name('sellers');
    Route::get('/sellers/{seller}', [FreshMarketController::class, 'showSeller'])->name('sellers.show');
    Route::post('/sellers/{seller}/verify', [FreshMarketController::class, 'verifySeller'])->name('sellers.verify');
    Route::post('/sellers/{seller}/suspend', [FreshMarketController::class, 'suspendSeller'])->name('sellers.suspend');
    Route::post('/sellers/{seller}/activate', [FreshMarketController::class, 'activateSeller'])->name('sellers.activate');
    // 🎁 (2026-12-23) เปลี่ยนวันสิ้นสุด "ร้านใหม่ฟรีค่า GP เดือนแรก" ของร้านเดียว (บันทึกประวัติ + ต้องใส่เหตุผล)
    Route::post('/sellers/{seller}/gp-free', [FreshMarketController::class, 'updateSellerGpFree'])
        ->middleware('throttle:30,1,admin-fm-gp-free')
        ->name('sellers.gp-free');
    // 📣 (2026-12-26) ให้ร้านขึ้นก่อน: โฆษณา / แอดมินเลือก (มีวันเริ่ม-สิ้นสุด + บันทึกประวัติ)
    Route::post('/sellers/{seller}/promo', [FreshMarketController::class, 'updateSellerPromo'])
        ->middleware('throttle:30,1,admin-fm-promo')
        ->name('sellers.promo');

    // สินค้า
    Route::get('/listings', [FreshMarketController::class, 'listings'])->name('listings');
    Route::get('/listings/{listing}', [FreshMarketController::class, 'showListing'])->name('listings.show');
    Route::post('/listings/{listing}/approve', [FreshMarketController::class, 'approveListing'])->name('listings.approve');
    Route::post('/listings/{listing}/suspend', [FreshMarketController::class, 'suspendListing'])->name('listings.suspend');

    // ออเดอร์
    Route::get('/orders', [FreshMarketController::class, 'orders'])->name('orders');
    Route::get('/orders/{order}', [FreshMarketController::class, 'showOrder'])->name('orders.show');
    Route::post('/orders/{order}/cancel', [FreshMarketController::class, 'cancelOrder'])->name('orders.cancel');
    Route::post('/orders/{order}/complete', [FreshMarketController::class, 'completeOrder'])->name('orders.complete');
    Route::post('/orders/{order}/redispatch', [FreshMarketController::class, 'redispatchRider'])->name('orders.redispatch');

    // คอมมิชชั่น & แคชแบ็ค
    Route::get('/commissions', [FreshMarketController::class, 'commissions'])->name('commissions');

    // ทดสอบ LINE Bot
    Route::get('/test-line', [FreshMarketController::class, 'testLine'])->name('test-line');
    Route::post('/test-line', [FreshMarketController::class, 'sendTestLine'])->name('test-line.send');
    Route::post('/verify-line', [FreshMarketController::class, 'verifyLineConnection'])->name('verify-line');
});

// ========================================
// 🎓 ห้องเรียน (2026-10-13) — คอร์ส/บทเรียน/คลังข้อสอบ/สถิติ (admin.classroom.*)
// ========================================
require __DIR__.'/admin_classroom.php';

// ========================================
// 📘 (2026-11-11) โพสต์เฟซบุ๊กส่วนตัว — เตรียมบทความ+ภาพวันละ 4 โพสต์ เจ้าของกดโพสต์เอง (admin.personal-posts.*)
// ========================================
Route::prefix('personal-posts')->name('personal-posts.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\PersonalPostController::class, 'index'])->name('index');
    Route::get('/status', [\App\Http\Controllers\Admin\PersonalPostController::class, 'status'])->name('status');
    Route::post('/settings', [\App\Http\Controllers\Admin\PersonalPostController::class, 'saveSettings'])->name('settings');
    Route::post('/prepare', [\App\Http\Controllers\Admin\PersonalPostController::class, 'prepare'])->name('prepare');
    Route::post('/{draft}/regenerate', [\App\Http\Controllers\Admin\PersonalPostController::class, 'regenerate'])->name('regenerate');
    Route::post('/{draft}/caption', [\App\Http\Controllers\Admin\PersonalPostController::class, 'updateCaption'])->name('caption');
    Route::post('/{draft}/posted', [\App\Http\Controllers\Admin\PersonalPostController::class, 'markPosted'])->name('posted');
    Route::post('/{draft}/skip', [\App\Http\Controllers\Admin\PersonalPostController::class, 'skip'])->name('skip');
    Route::get('/{draft}/image', [\App\Http\Controllers\Admin\PersonalPostController::class, 'downloadImage'])->name('image');
});

// 💸 คืนเงินบางส่วน (ตลาดสด + ร้านค้า) — 2026-10-10
require __DIR__.'/admin_refunds.php';
