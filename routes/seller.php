<?php

use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Seller\AnalyticsController;
use App\Http\Controllers\Seller\DashboardController;
use App\Http\Controllers\Seller\OnboardingController;
use App\Http\Controllers\Seller\OrderManagementController;
use App\Http\Controllers\Seller\PackageController;
use App\Http\Controllers\Seller\PricingPlannerController;
use App\Http\Controllers\Seller\ProductController;
use App\Http\Controllers\Seller\SellerPosController;
use App\Http\Controllers\Seller\StaffController;
use App\Http\Controllers\Seller\StoreController;
use App\Http\Controllers\Seller\StoreLayoutController;
use App\Http\Controllers\Seller\SystemMonitoringController;
use App\Http\Controllers\Seller\UserGuideController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Seller Routes
|--------------------------------------------------------------------------
|
| กฎสำหรับ Seller Routes:
| 1. สมาชิกต้องผ่าน KYC ก่อนถึงจะเปิดร้านได้
| 2. ต้องมี store และ package ก่อนถึงจะใช้งานฟีเจอร์อื่นๆ ได้
| 3. Onboarding routes ไม่ต้องใช้ middleware เพราะเป็นหน้าแรกที่ต้องเข้ามา
|
*/

// ========================================
// SELLER ONBOARDING (ไม่ต้อง KYC - เป็นหน้าที่ต้องทำ KYC)
// ขั้นตอนการเริ่มต้นใช้งานสำหรับ Seller ใหม่
// ========================================
Route::prefix('onboarding')->name('onboarding.')->group(function () {
    Route::get('/', [OnboardingController::class, 'index'])->name('index');
    Route::post('/create-store', [OnboardingController::class, 'createStore'])->name('create-store');
    Route::post('/change-package', [OnboardingController::class, 'changePackage'])->name('change-package');
    Route::post('/skip-package', [OnboardingController::class, 'skipPackage'])->name('skip-package');
});

// ========================================
// ROUTES ที่ต้อง KYC และมี STORE แล้ว
// ========================================
Route::middleware(['kyc.verified', 'has.vendor.store'])->group(function () {

    // Redirect root /seller to /seller/dashboard
    Route::get('/', function () {
        return redirect()->route('seller.dashboard');
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ========================================
    // MARKETING - โปรโมทสินค้า, Official Shop
    // ========================================
    Route::prefix('marketing')->name('marketing.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Seller\MarketingController::class, 'index'])->name('index');

        // โปรโมทสินค้าใหม่
        Route::get('/select-product', [\App\Http\Controllers\Seller\MarketingController::class, 'selectProductForPromotion'])->name('select-product');
        Route::post('/promote/{product}', [\App\Http\Controllers\Seller\MarketingController::class, 'requestPromotion'])->name('promote');
        Route::get('/promotion-history', [\App\Http\Controllers\Seller\MarketingController::class, 'promotionHistory'])->name('promotion-history');

        // Official Shop
        Route::get('/official-products', [\App\Http\Controllers\Seller\MarketingController::class, 'officialShopProducts'])->name('official-products');
        Route::get('/warnings', [\App\Http\Controllers\Seller\MarketingController::class, 'warnings'])->name('warnings');

        // Preview AI Score
        Route::get('/preview-score/{product}', [\App\Http\Controllers\Seller\MarketingController::class, 'previewScore'])->name('preview-score');

        // Cooldown Status
        Route::get('/cooldown-status', [\App\Http\Controllers\Seller\MarketingController::class, 'getCooldownStatus'])->name('cooldown-status');

        // Request edit locked product (redirect to ticket)
        Route::post('/request-edit/{product}', [\App\Http\Controllers\Seller\MarketingController::class, 'requestEditLockedProduct'])->name('request-edit');
    });

    // QR Scanner - redirect ไปหน้า QR Scanner สาธารณะ
    Route::get('/qr-scanner', function () {
        return redirect()->route('qr-barcode.scanner');
    })->name('qr-scanner');

    Route::get('/profile', [DashboardController::class, 'profile'])->name('profile');
    Route::put('/profile', [DashboardController::class, 'updateProfile'])->name('profile.update');
    Route::get('/commissions', [DashboardController::class, 'commissions'])->name('commissions');
    Route::get('/settings', [DashboardController::class, 'settings'])->name('settings');

    // คู่มือผู้ขายแบบเก่า — ปิดไว้ก่อน (2026-12-26) ลิงก์เก่าพาไปคู่มือร้านในห้องเรียน
    Route::get('/user-guide', [UserGuideController::class, 'index'])
        ->middleware(\App\Http\Middleware\EnsureUserManualOpen::class)
        ->name('user-guide.index');

    // ========================================
    // ANALYTICS
    // ========================================
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::prefix('analytics')->name('analytics.')->group(function () {
        // Basic Analytics - Note: root route is defined above as 'seller.analytics.index'
        Route::get('/export', [AnalyticsController::class, 'export'])->name('export');
        Route::get('/settings', [AnalyticsController::class, 'settings'])->name('settings');
        Route::put('/settings', [AnalyticsController::class, 'updateSettings'])->name('settings.update');
        Route::post('/cleanup', [AnalyticsController::class, 'cleanup'])->name('cleanup');

        // AI-Powered Analytics
        Route::get('/ai-insights', [AnalyticsController::class, 'aiInsights'])->name('ai-insights');
        Route::get('/segmentation', [AnalyticsController::class, 'customerSegmentation'])->name('segmentation');
        Route::get('/cohort', [AnalyticsController::class, 'cohortAnalysis'])->name('cohort');
        Route::get('/products', [AnalyticsController::class, 'productPerformance'])->name('products');

        // API Endpoints
        Route::get('/api/prediction', [AnalyticsController::class, 'apiRevenuePrediction'])->name('api.prediction');
        Route::get('/api/insights', [AnalyticsController::class, 'apiInsights'])->name('api.insights');

        // System Monitoring (Real-time)
        // 🔒 (2026-09-25) SELLER-24: ข้อมูลเซิร์ฟเวอร์ทั้งระบบ (debug mode, เวอร์ชัน, driver) + ทุก poll
        //    เขียน history → เปิดให้เฉพาะแอดมิน ผู้ขายทั่วไปถูกเด้งกลับแดชบอร์ดร้าน (เมนูผู้ขายเอาออกแล้ว)
        Route::middleware('role:admin,super_admin')->group(function () {
            Route::get('/system-monitoring', [SystemMonitoringController::class, 'index'])->name('system-monitoring');
            Route::get('/system-monitoring/api-metrics', [SystemMonitoringController::class, 'apiMetrics'])->name('system-monitoring.api-metrics');
            Route::get('/system-monitoring/api-info', [SystemMonitoringController::class, 'apiApplicationInfo'])->name('system-monitoring.api-info');
        });
    });

    // ========================================
    // WALLET MANAGEMENT
    // ========================================
    Route::prefix('wallet')->name('wallet.')->group(function () {
        Route::get('/', [DashboardController::class, 'walletIndex'])->name('index');
        Route::get('/withdraw', [DashboardController::class, 'walletWithdraw'])->name('withdraw');
        // ค่าธรรมเนียม/ภาษี/ยอดโอนจริงของยอดที่กรอก (JSON) — หน้าเว็บไม่คิดเลขเอง
        Route::get('/withdraw/preview', [DashboardController::class, 'withdrawPreview'])->middleware('throttle:60,1,seller-withdraw-preview')->name('withdraw.preview');
        // 🔐 ตรวจบอท + 2FA ชุดเดียวกับหน้าถอนเงินของสมาชิก (user.wallet.withdraw.submit)
        Route::post('/withdraw', [DashboardController::class, 'submitWithdrawal'])
            ->middleware(['turnstile:withdrawal_request', 'two-factor:withdrawal'])
            ->name('withdraw.submit');
        Route::get('/withdrawals', [DashboardController::class, 'withdrawals'])->name('withdrawals');
        Route::delete('/withdrawal/{id}/cancel', [DashboardController::class, 'cancelWithdrawal'])->name('withdrawal.cancel');
    });

    // ========================================
    // REPORTS
    // ========================================
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/sales', [DashboardController::class, 'salesReport'])->name('sales');
    });

    // ========================================
    // VENDOR PACKAGES & SUBSCRIPTIONS
    // ========================================
    Route::get('/packages', [PackageController::class, 'index'])->name('packages');
    Route::prefix('packages')->name('packages.')->group(function () {
        Route::post('/{packageId}/subscribe', [PackageController::class, 'subscribe'])->name('subscribe');
        Route::get('/payment/{subscriptionId}', [PackageController::class, 'payment'])->name('payment');
        Route::post('/payment/{subscriptionId}/process', [PackageController::class, 'processPayment'])->name('process-payment');
        Route::post('/cancel', [PackageController::class, 'cancel'])->name('cancel');
    });

    // ========================================
    // STORE TROPHIES & PREMIUM STATUS
    // ========================================
    Route::prefix('achievements')->name('achievements.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Seller\AchievementController::class, 'index'])->name('index');
        Route::get('/trophies', [\App\Http\Controllers\Seller\AchievementController::class, 'trophies'])->name('trophies');
        Route::get('/premium-status', [\App\Http\Controllers\Seller\AchievementController::class, 'premiumStatus'])->name('premium-status');
        Route::post('/trophies/{trophy}/toggle-display', [\App\Http\Controllers\Seller\AchievementController::class, 'toggleTrophyDisplay'])->name('trophies.toggle-display');
    });

    // ========================================
    // STORE COUPONS
    // ========================================
    Route::prefix('coupons')->name('coupons.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Seller\CouponController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Seller\CouponController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Seller\CouponController::class, 'store'])->name('store');
        Route::get('/{coupon}/edit', [\App\Http\Controllers\Seller\CouponController::class, 'edit'])->name('edit');
        Route::put('/{coupon}', [\App\Http\Controllers\Seller\CouponController::class, 'update'])->name('update');
        Route::delete('/{coupon}', [\App\Http\Controllers\Seller\CouponController::class, 'destroy'])->name('destroy');
        Route::post('/{coupon}/toggle-active', [\App\Http\Controllers\Seller\CouponController::class, 'toggleActive'])->name('toggle-active');
    });

    // ========================================
    // LIVE SELLING - ไลฟ์สดขายของ (เว็บ: เตรียมไลฟ์/ดูผล · เริ่มออกอากาศทำจากแอปเท่านั้น)
    // ========================================
    Route::prefix('live')->name('live.')->group(function () {
        $live = \App\Http\Controllers\Seller\LiveController::class;

        Route::get('/', [$live, 'index'])->name('index');
        Route::get('/create', [$live, 'create'])->name('create');
        Route::post('/', [$live, 'store'])->middleware('throttle:20,1')->name('store');

        // ปลายทางส่งต่อ (Facebook / YouTube / TikTok) + แพ็กส่งต่อ — ต้องอยู่ก่อน /{session}
        Route::get('/restream', [$live, 'restream'])->name('restream');
        Route::post('/restream/destinations', [$live, 'saveDestination'])->middleware('throttle:30,1')->name('destinations.store');
        Route::put('/restream/destinations/{destination}', [$live, 'saveDestination'])->whereNumber('destination')->middleware('throttle:30,1')->name('destinations.update');
        Route::delete('/restream/destinations/{destination}', [$live, 'deleteDestination'])->whereNumber('destination')->name('destinations.destroy');
        Route::post('/restream/pass', [$live, 'buyPass'])->middleware('throttle:6,1')->name('pass.buy');

        Route::delete('/bans/{user}', [$live, 'unban'])->whereNumber('user')->name('bans.destroy');

        Route::get('/{session}', [$live, 'show'])->whereNumber('session')->name('show');
        Route::put('/{session}', [$live, 'update'])->whereNumber('session')->name('update');
        Route::post('/{session}/products', [$live, 'saveProduct'])->whereNumber('session')->middleware('throttle:60,1')->name('products.save');
        Route::delete('/{session}/products/{product}', [$live, 'removeProduct'])->whereNumber(['session', 'product'])->name('products.destroy');
        Route::post('/{session}/pin', [$live, 'pin'])->whereNumber('session')->name('pin');
        Route::post('/{session}/end', [$live, 'end'])->whereNumber('session')->name('end');
        Route::post('/{session}/comments/{comment}/hide', [$live, 'hideComment'])->whereNumber(['session', 'comment'])->name('comments.hide');
        Route::post('/{session}/bans', [$live, 'ban'])->whereNumber('session')->name('bans.store');
    });

    // ========================================
    // AI SALES ASSISTANT
    // ========================================
    Route::prefix('ai-assistant')->name('ai-assistant.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Seller\AiAssistantController::class, 'index'])->name('index');
        Route::get('/settings', [\App\Http\Controllers\Seller\AiAssistantController::class, 'settings'])->name('settings');
        Route::put('/settings', [\App\Http\Controllers\Seller\AiAssistantController::class, 'updateSettings'])->name('settings.update');
        Route::get('/conversations', [\App\Http\Controllers\Seller\AiAssistantController::class, 'conversations'])->name('conversations');
        Route::get('/conversations/{conversation}', [\App\Http\Controllers\Seller\AiAssistantController::class, 'showConversation'])->name('conversations.show');
        Route::get('/analytics', [\App\Http\Controllers\Seller\AiAssistantController::class, 'analytics'])->name('analytics');
        Route::post('/test', [\App\Http\Controllers\Seller\AiAssistantController::class, 'testBot'])->name('test');
    });

    // ========================================
    // VENDOR STORE SETTINGS
    // ========================================
    Route::prefix('store')->name('store.')->group(function () {
        Route::get('/settings', [StoreController::class, 'settings'])->name('settings');
        Route::put('/settings', [StoreController::class, 'update'])->name('update');
        // 🧾 คำขอยืนยันว่าจดทะเบียน VAT (แอดมินตรวจก่อนมีผล)
        Route::post('/vat-request', [StoreController::class, 'requestVat'])->middleware('throttle:10,1,seller-vat-request')->name('vat-request');
        // พัก/เปิดรับออเดอร์จากแดชบอร์ด
        Route::post('/accepting-orders', [StoreController::class, 'toggleAcceptingOrders'])->middleware('throttle:30,1,seller-accepting-orders')->name('accepting-orders');

        // ========================================
        // STORE LAYOUT CUSTOMIZATION
        // ปรับแต่ง Layout หน้าร้านค้า
        // ========================================
        Route::prefix('layout')->name('layout.')->group(function () {
            // หน้า Editor หลัก
            Route::get('/', [StoreLayoutController::class, 'index'])->name('index');

            // บันทึกการตั้งค่าแต่ละส่วน (AJAX)
            Route::post('/save-general', [StoreLayoutController::class, 'saveGeneral'])->name('save-general');
            Route::post('/save-slider', [StoreLayoutController::class, 'saveSlider'])->name('save-slider');
            Route::post('/save-featured', [StoreLayoutController::class, 'saveFeatured'])->name('save-featured');
            Route::post('/save-categories', [StoreLayoutController::class, 'saveCategories'])->name('save-categories');
            Route::post('/save-promotion', [StoreLayoutController::class, 'savePromotion'])->name('save-promotion');
            Route::post('/save-social-links', [StoreLayoutController::class, 'saveSocialLinks'])->name('save-social-links');
            Route::post('/save-seo', [StoreLayoutController::class, 'saveSeo'])->name('save-seo');
            Route::post('/save-custom-code', [StoreLayoutController::class, 'saveCustomCode'])->name('save-custom-code');
            Route::post('/save-sections-order', [StoreLayoutController::class, 'saveSectionsOrder'])->name('save-sections-order');

            // อัพโหลดรูปภาพ
            Route::post('/upload-slider-image', [StoreLayoutController::class, 'uploadSliderImage'])->name('upload-slider-image');
            Route::delete('/delete-slider-image', [StoreLayoutController::class, 'deleteSliderImage'])->name('delete-slider-image');
            Route::post('/upload-header-image', [StoreLayoutController::class, 'uploadHeaderImage'])->name('upload-header-image');
            Route::post('/upload-promotion-image', [StoreLayoutController::class, 'uploadPromotionImage'])->name('upload-promotion-image');

            // ใช้เทมเพลต Layout
            Route::post('/apply-template', [StoreLayoutController::class, 'applyTemplate'])->name('apply-template');

            // เผยแพร่/ยกเลิก/รีเซ็ต
            Route::post('/publish', [StoreLayoutController::class, 'publish'])->name('publish');
            Route::post('/unpublish', [StoreLayoutController::class, 'unpublish'])->name('unpublish');
            Route::post('/reset', [StoreLayoutController::class, 'reset'])->name('reset');

            // Preview
            Route::get('/preview', [StoreLayoutController::class, 'preview'])->name('preview');
        });
    });

    // ========================================
    // E-COMMERCE PRODUCT MANAGEMENT
    // ========================================
    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [ProductController::class, 'index'])->name('index');
        // 💎 จำนวนสินค้าสูงสุดตามแพ็กเกจร้าน: บังคับเฉพาะตอนเพิ่มสินค้าใหม่ (สินค้าเดิมไม่ถูกแตะ)
        Route::get('/create', [ProductController::class, 'create'])
            ->middleware(\App\Http\Middleware\EnsureWithinProductLimit::class)->name('create');
        Route::post('/', [ProductController::class, 'store'])
            ->middleware(\App\Http\Middleware\EnsureWithinProductLimit::class)->name('store');
        Route::get('/{id}/edit', [ProductController::class, 'edit'])->name('edit');
        Route::put('/{id}', [ProductController::class, 'update'])->name('update');
        Route::delete('/{id}', [ProductController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/toggle-status', [ProductController::class, 'toggleStatus'])->name('toggle-status');
        Route::put('/{id}/stock', [ProductController::class, 'updateStock'])->name('update-stock');
        Route::delete('/{productId}/images/{imageId}', [ProductController::class, 'deleteImage'])->name('delete-image');
    });

    // ========================================
    // 💡 วางแผนราคา & กลยุทธ์ (2026-09-25 · SELLER-11)
    // ตัวเลขทุกตัวจาก PricingEngine/StrategyAdvisor ชุดเดียวกับตอนแบ่งเงินจริง
    // ========================================
    Route::prefix('pricing')->name('pricing.')->group(function () {
        Route::get('/planner', [PricingPlannerController::class, 'index'])->name('planner');
        Route::post('/quote', [PricingPlannerController::class, 'quote'])->middleware('throttle:120,1')->name('quote');
        Route::post('/plan', [PricingPlannerController::class, 'plan'])->middleware('throttle:60,1')->name('plan');
        Route::post('/apply', [PricingPlannerController::class, 'applyPrice'])->middleware('throttle:30,1')->name('apply');
    });

    // ========================================
    // 🧾 ขอใบกำกับภาษี — VAT ที่แพลตฟอร์มชำระแทนร้าน (2026-12-19 · เฉพาะร้านจด VAT · ขอได้ครั้งเดียวต่อรายการ)
    // ========================================
    Route::prefix('tax-invoices')->name('tax-invoices.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Seller\TaxInvoiceController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Seller\TaxInvoiceController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{taxInvoice}', [\App\Http\Controllers\Seller\TaxInvoiceController::class, 'show'])->name('show');
        Route::post('/{taxInvoice}/cancel', [\App\Http\Controllers\Seller\TaxInvoiceController::class, 'cancel'])->middleware('throttle:10,1')->name('cancel');
    });

    // ========================================
    // E-COMMERCE ORDER MANAGEMENT
    // ========================================
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/', [OrderManagementController::class, 'index'])->name('index');

        // Shipping Status Filters (สำหรับเมนูจัดการการจัดส่ง)
        Route::get('/pending-shipping', [OrderManagementController::class, 'pendingShipping'])->name('pending-shipping');
        Route::get('/shipped', [OrderManagementController::class, 'shipped'])->name('shipped');
        Route::get('/delivered', [OrderManagementController::class, 'delivered'])->name('delivered');

        Route::get('/{id}', [OrderManagementController::class, 'show'])->name('show');
        Route::put('/{orderId}/items/{itemId}/status', [OrderManagementController::class, 'updateItemStatus'])->name('update-item-status');
        Route::post('/{orderId}/tracking', [OrderManagementController::class, 'addTracking'])->name('add-tracking');
        // 🛒 (2026-09-25) ปุ่มร้าน: confirm | request_rider | ship | deliver | cancel (SellerOrderService เดียวกับแอป)
        Route::post('/{orderId}/action', [OrderManagementController::class, 'action'])
            ->whereNumber('orderId')->middleware('throttle:30,1,web-seller-order-action')->name('action');
        // 🛵 (2026-12-19) ร้านเลือกไรเดอร์ตอนเรียก: ว่างใกล้ร้าน + คนโปรด (คะแนนดาว/งาน/ความน่าเชื่อถือ)
        Route::get('/{orderId}/rider-candidates', [\App\Http\Controllers\Seller\StoreRiderController::class, 'candidates'])
            ->whereNumber('orderId')->middleware('throttle:60,1')->name('rider-candidates');
        // 📦 (2026-12-27) ยืนยันเรื่องของคืนหลังไรเดอร์ส่งไม่สำเร็จ
        Route::post('/{orderId}/rider-return', [\App\Http\Controllers\Seller\RiderReturnController::class, 'shop'])
            ->whereNumber('orderId')->middleware('throttle:20,1')->name('rider-return');
        Route::get('/{id}/print', [OrderManagementController::class, 'print'])->name('print');
        // Order Tracking & Chat (V2)
        Route::get('/{orderId}/tracking-manage', [OrderManagementController::class, 'tracking'])->name('tracking');
        Route::post('/{orderId}/tracking/history', [OrderManagementController::class, 'addTrackingHistory'])->name('tracking.history');
        Route::get('/{orderId}/messages', [OrderManagementController::class, 'getMessages'])->name('messages');
        Route::post('/{orderId}/messages', [OrderManagementController::class, 'sendMessage'])->name('messages.send');
        Route::post('/{orderId}/messages/read', [OrderManagementController::class, 'markMessagesRead'])->name('messages.read');
    });

    // ========================================
    // 🛵 ไรเดอร์ของร้าน: คนโปรด + แบน (2026-12-19)
    // ========================================
    Route::prefix('riders')->name('riders.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Seller\StoreRiderController::class, 'index'])->name('index');
        Route::post('/{riderId}/favorite', [\App\Http\Controllers\Seller\StoreRiderController::class, 'favorite'])
            ->whereNumber('riderId')->middleware('throttle:30,1')->name('favorite');
        Route::post('/{riderId}/ban', [\App\Http\Controllers\Seller\StoreRiderController::class, 'ban'])
            ->whereNumber('riderId')->middleware('throttle:20,1')->name('ban');
    });

    // ⚖️ ออเดอร์ที่ต้องชี้แจง: จ่ายแล้วแต่ร้านปฏิเสธ/ไม่กดรับ (2026-12-23)
    Route::prefix('order-cases')->name('order-cases.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Seller\OrderCaseController::class, 'index'])->name('index');
        Route::post('/{caseId}/reason', [\App\Http\Controllers\Seller\OrderCaseController::class, 'reason'])
            ->whereNumber('caseId')->middleware('throttle:20,1,web-shop-case-reason')->name('reason');
    });

    // ========================================
    // CUSTOMER MESSAGES (แชทกับลูกค้า)
    // ========================================
    Route::prefix('messages')->name('messages.')->group(function () {
        Route::get('/', [OrderManagementController::class, 'allMessages'])->name('index');
        Route::get('/unread', [OrderManagementController::class, 'unreadMessages'])->name('unread');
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
        Route::post('/bulk-delete', [NotificationController::class, 'bulkDelete'])->name('bulk-delete');
        Route::post('/bulk-mark-as-read', [NotificationController::class, 'bulkMarkAsRead'])->name('bulk-mark-as-read');
        Route::delete('/delete-all-read', [NotificationController::class, 'deleteAllRead'])->name('delete-all-read');
    });

    // ========================================
    // POS MANAGEMENT
    // ========================================
    Route::prefix('pos')->name('pos.')->group(function () {
        // POS Terminal (Cashier Interface)
        Route::get('/terminal', [SellerPosController::class, 'terminal'])->name('terminal');
        Route::post('/transaction', [SellerPosController::class, 'createTransaction'])->name('create-transaction');
        Route::get('/transaction/{transaction}/receipt', [SellerPosController::class, 'receipt'])->name('receipt');
        Route::get('/search-products', [SellerPosController::class, 'searchProducts'])->name('search-products');

        // Dashboard
        Route::get('/', [SellerPosController::class, 'index'])->name('index');
        Route::get('/analytics', [SellerPosController::class, 'analytics'])->name('analytics');

        // Devices
        Route::get('/devices', [SellerPosController::class, 'devices'])->name('devices');
        Route::get('/devices/{device}', [SellerPosController::class, 'deviceShow'])->name('devices.show');

        // Transactions
        Route::get('/transactions', [SellerPosController::class, 'transactions'])->name('transactions');
        Route::get('/transactions/{transaction}', [SellerPosController::class, 'transactionShow'])->name('transactions.show');

        // Sessions
        Route::get('/sessions', [SellerPosController::class, 'sessions'])->name('sessions');
        Route::get('/sessions/{session}', [SellerPosController::class, 'sessionShow'])->name('sessions.show');

        // Settings
        Route::get('/settings', [SellerPosController::class, 'settings'])->name('settings');
        Route::put('/settings', [SellerPosController::class, 'updateSettings'])->name('settings.update');

        // Categories
        Route::get('/categories', [SellerPosController::class, 'categories'])->name('categories');
        Route::post('/categories', [SellerPosController::class, 'categoryStore'])->name('categories.store');
        Route::put('/categories/{category}', [SellerPosController::class, 'categoryUpdate'])->name('categories.update');
        Route::delete('/categories/{category}', [SellerPosController::class, 'categoryDestroy'])->name('categories.destroy');

        // Advertisements
        Route::get('/advertisements', [SellerPosController::class, 'advertisements'])->name('advertisements');
        Route::post('/advertisements', [SellerPosController::class, 'advertisementStore'])->name('advertisements.store');
        // GAP-10 (2026-09-25): หน้าโฆษณาเรียก update/destroy แต่ไม่มี route → หน้าพังเมื่อมีโฆษณา ≥ 1 รายการ
        Route::put('/advertisements/{advertisement}', [SellerPosController::class, 'advertisementUpdate'])->name('advertisements.update');
        Route::delete('/advertisements/{advertisement}', [SellerPosController::class, 'advertisementDestroy'])->name('advertisements.destroy');

        // POS Terminal Registration (สำหรับ Desktop App)
        Route::get('/terminals', [SellerPosController::class, 'terminals'])->name('terminals');
        Route::post('/api-keys', [SellerPosController::class, 'createApiKey'])->name('api-keys.store');
        Route::get('/api-keys/{apiKey}', [SellerPosController::class, 'showApiKey'])->name('api-keys.show');
        Route::post('/api-keys/{apiKey}/toggle-block', [SellerPosController::class, 'toggleApiKeyBlock'])->name('api-keys.toggle-block');
        Route::delete('/api-keys/{apiKey}', [SellerPosController::class, 'deleteApiKey'])->name('api-keys.destroy');
        Route::get('/terminals/{terminal}', [SellerPosController::class, 'showTerminal'])->name('terminals.show');
        Route::post('/terminals/{terminal}/toggle-status', [SellerPosController::class, 'toggleTerminalStatus'])->name('terminals.toggle-status');
        Route::delete('/terminals/{terminal}', [SellerPosController::class, 'deleteTerminal'])->name('terminals.destroy');

        // Label Printing (Barcode Labels)
        Route::prefix('labels')->name('labels.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Seller\SellerLabelController::class, 'index'])->name('index');
            Route::get('/print-product', [\App\Http\Controllers\Seller\SellerLabelController::class, 'printProductLabels'])->name('print-product');
            Route::get('/print-shipping', [\App\Http\Controllers\Seller\SellerLabelController::class, 'printShippingLabel'])->name('print-shipping');

            // Preview Page (แสดงฉลากสำหรับพิมพ์)
            Route::get('/preview', [\App\Http\Controllers\Seller\SellerLabelController::class, 'showPreview'])->name('preview');

            // Template Management (จัดการ Templates)
            Route::prefix('templates')->name('templates.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Seller\SellerLabelController::class, 'listTemplates'])->name('index');
                Route::get('/create', [\App\Http\Controllers\Seller\SellerLabelController::class, 'createTemplate'])->name('create');
                Route::post('/', [\App\Http\Controllers\Seller\SellerLabelController::class, 'storeTemplate'])->name('store');
                Route::get('/{template}/edit', [\App\Http\Controllers\Seller\SellerLabelController::class, 'editTemplate'])->name('edit');
                Route::get('/{template}/designer', [\App\Http\Controllers\Seller\SellerLabelController::class, 'designerTemplate'])->name('designer');
                Route::put('/{template}', [\App\Http\Controllers\Seller\SellerLabelController::class, 'updateTemplate'])->name('update');
                Route::delete('/{template}', [\App\Http\Controllers\Seller\SellerLabelController::class, 'destroyTemplate'])->name('destroy');
                Route::post('/{template}/duplicate', [\App\Http\Controllers\Seller\SellerLabelController::class, 'duplicateTemplate'])->name('duplicate');
            });

            Route::get('/history', [\App\Http\Controllers\Seller\SellerLabelController::class, 'history'])->name('history');
            Route::get('/{print}', [\App\Http\Controllers\Seller\SellerLabelController::class, 'show'])->name('show');
            Route::delete('/{print}', [\App\Http\Controllers\Seller\SellerLabelController::class, 'destroy'])->name('destroy');

            // API endpoints
            Route::get('/api/products', [\App\Http\Controllers\Seller\SellerLabelController::class, 'getProducts'])->name('api.products');
            Route::get('/api/search-products', [\App\Http\Controllers\Seller\SellerLabelController::class, 'searchProducts'])->name('api.search-products');
            Route::post('/api/preview', [\App\Http\Controllers\Seller\SellerLabelController::class, 'preview'])->name('api.preview');
            Route::post('/api/print', [\App\Http\Controllers\Seller\SellerLabelController::class, 'print'])->name('api.print');
            Route::get('/api/templates', [\App\Http\Controllers\Seller\SellerLabelController::class, 'getTemplates'])->name('api.templates');
            Route::get('/api/paper-sizes', [\App\Http\Controllers\Seller\SellerLabelController::class, 'getPaperSizes'])->name('api.paper-sizes');
        });
    });

    // ========================================
    // STAFF MANAGEMENT (ERP ฟรี)
    // ระบบจัดการพนักงานสำหรับเจ้าของร้าน
    // ========================================
    Route::prefix('staff')->name('staff.')->group(function () {
        // Employees
        Route::get('/', [StaffController::class, 'index'])->name('index');
        Route::get('/create', [StaffController::class, 'create'])->name('create');
        Route::post('/', [StaffController::class, 'store'])->name('store');
        Route::get('/{employee}', [StaffController::class, 'show'])->name('show');
        Route::get('/{employee}/edit', [StaffController::class, 'edit'])->name('edit');
        Route::put('/{employee}', [StaffController::class, 'update'])->name('update');
        Route::delete('/{employee}', [StaffController::class, 'destroy'])->name('destroy');
        // แก้เวลาเข้า-ออกงานที่ลงผิดหรือลืมลง
        Route::put('/{employee}/clock-records/{record}', [StaffController::class, 'updateClockRecord'])->name('clock-records.update');

        // Departments
        Route::get('/manage/departments', [StaffController::class, 'departments'])->name('departments');
        Route::post('/manage/departments', [StaffController::class, 'storeDepartment'])->name('departments.store');
        Route::delete('/manage/departments/{department}', [StaffController::class, 'destroyDepartment'])->name('departments.destroy');

        // Positions
        Route::get('/manage/positions', [StaffController::class, 'positions'])->name('positions');
        Route::post('/manage/positions', [StaffController::class, 'storePosition'])->name('positions.store');
        Route::delete('/manage/positions/{position}', [StaffController::class, 'destroyPosition'])->name('positions.destroy');

        // Work Shifts
        Route::get('/manage/shifts', [StaffController::class, 'shifts'])->name('shifts');
        Route::post('/manage/shifts', [StaffController::class, 'storeShift'])->name('shifts.store');
        Route::delete('/manage/shifts/{shift}', [StaffController::class, 'destroyShift'])->name('shifts.destroy');
    });

    // ========================================
    // STORE RATING - คะแนนร้านค้า (Seller ดูและตอบกลับ)
    // ========================================
    Route::prefix('store-rating')->name('store-rating.')->group(function () {
        // Dashboard คะแนน
        Route::get('/', [\App\Http\Controllers\Seller\StoreRatingController::class, 'index'])->name('index');

        // ดูทั้งหมด
        Route::get('/all', [\App\Http\Controllers\Seller\StoreRatingController::class, 'all'])->name('all');

        // สถิติ
        Route::get('/statistics', [\App\Http\Controllers\Seller\StoreRatingController::class, 'statistics'])->name('statistics');

        // ดูรายละเอียด
        Route::get('/{rating}', [\App\Http\Controllers\Seller\StoreRatingController::class, 'show'])->name('show');

        // ตอบกลับรีวิว
        Route::post('/{rating}/respond', [\App\Http\Controllers\Seller\StoreRatingController::class, 'respond'])->name('respond');
    });

    // ========================================
    // SMS GATEWAY - ระบบ SMS Payment Gateway
    // ========================================
    Route::prefix('sms-gateway')->name('sms-gateway.')->group(function () {
        // หน้าหลัก (สถานะ + pricing)
        Route::get('/', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'index'])->name('index');

        // สมัคร / ทดลองใช้ / ยกเลิก
        Route::post('/subscribe', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'subscribe'])->name('subscribe');
        Route::post('/trial', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'startTrial'])->name('trial');
        Route::post('/cancel', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'cancel'])->name('cancel');

        // จัดการอุปกรณ์
        Route::get('/devices', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'devices'])->name('devices');
        Route::post('/devices/create', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'createDevice'])->name('devices.create');
        Route::delete('/devices/{id}', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'deleteDevice'])->name('devices.delete');

        // จัดการบัญชีธนาคาร
        Route::get('/bank-accounts', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'bankAccounts'])->name('bank-accounts');
        Route::post('/bank-accounts/create', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'createBankAccount'])->name('bank-accounts.create');
        Route::put('/bank-accounts/{id}', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'updateBankAccount'])->name('bank-accounts.update');
        Route::delete('/bank-accounts/{id}', [\App\Http\Controllers\Seller\SmsGatewaySellerController::class, 'deleteBankAccount'])->name('bank-accounts.delete');
    });
});
