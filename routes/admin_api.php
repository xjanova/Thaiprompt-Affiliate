<?php

use App\Http\Controllers\Api\Admin\Ai\AiBotsController;
use App\Http\Controllers\Api\Admin\Ai\AiDashboardController;
use App\Http\Controllers\Api\Admin\Ai\AiPlaygroundController;
use App\Http\Controllers\Api\Admin\Ai\AiProvidersController;
use App\Http\Controllers\Api\Admin\AnalyticsController;
use App\Http\Controllers\Api\Admin\AppReleaseController;
use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\ChatController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\DevicesController;
use App\Http\Controllers\Api\Admin\EveController;
use App\Http\Controllers\Api\Admin\Finance\PaymentReconController;
use App\Http\Controllers\Api\Admin\Finance\WalletController;
use App\Http\Controllers\Api\Admin\Finance\WalletHubController;
use App\Http\Controllers\Api\Admin\Finance\WithdrawalController;
use App\Http\Controllers\Api\Admin\Fortune\ActiveReadingsController;
use App\Http\Controllers\Api\Admin\Fortune\AiPoolController;
use App\Http\Controllers\Api\Admin\Fortune\FortuneBillsController;
use App\Http\Controllers\Api\Admin\Fortune\FortuneDashboardController;
use App\Http\Controllers\Api\Admin\Fortune\FortuneReadingsController;
use App\Http\Controllers\Api\Admin\Fortune\FortuneServicesController;
use App\Http\Controllers\Api\Admin\Fortune\TakeoverInboxController;
use App\Http\Controllers\Api\Admin\LiveOps\LiveOpsController;
use App\Http\Controllers\Api\Admin\Marketplace\MarketplaceDashboardController;
use App\Http\Controllers\Api\Admin\Marketplace\MarketplaceOrdersController;
use App\Http\Controllers\Api\Admin\MemberAccessController;
use App\Http\Controllers\Api\Admin\ModerationController;
use App\Http\Controllers\Api\Admin\OpsSummaryController;
use App\Http\Controllers\Api\Admin\PairingController;
use App\Http\Controllers\Api\Admin\RanksController;
use App\Http\Controllers\Api\Admin\UsersController;
use App\Http\Controllers\Api\Admin\WorkAlertsController;
use App\Services\AdminApp\Release\AdminAppReleaseStore;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Mobile API Routes
|--------------------------------------------------------------------------
|
| Routes สำหรับ Thaiprompt Admin Mobile App (Flutter)
| Mounted ภายใต้ /api/admin/*
|
| Authentication: Laravel Sanctum + AdminApiMiddleware
| Token abilities: ['admin'] (ออกจาก /api/admin/login หรือ /api/admin/pair/claim)
|
| Convention:
| - JSON envelope: { success: bool, data: any, message?: string, errors?: object }
| - HTTP status: 200/201 success, 401 unauth, 403 forbidden, 422 validation, 500 server
| - Pagination: Laravel default { data, current_page, last_page, per_page, total, links }
|
*/

// ────────────────────────────────────────────────────────────
// Public endpoints (ไม่ต้อง login) — สำหรับ login flow
// ────────────────────────────────────────────────────────────
Route::prefix('auth')->name('api.admin.auth.')->group(function () {

    // Login ด้วย email + password (จะคืน { requires_2fa, challenge_token } ถ้าเปิด 2FA)
    Route::post('/login', [AuthController::class, 'login'])->name('login');

    // ยืนยัน 2FA จาก challenge_token → ได้ admin Sanctum token จริง
    Route::post('/verify-2fa', [AuthController::class, 'verifyTwoFactor'])->name('verify-2fa');

    // App ส่ง pair_code (จาก QR ที่สแกน) → ได้ admin token
    Route::post('/pair/claim', [PairingController::class, 'claim'])->name('pair.claim');

    // App polling สถานะ pair_code (เผื่อต้องรอ admin กดยืนยันที่ web)
    Route::get('/pair/status', [PairingController::class, 'status'])->name('pair.status');
});

// ────────────────────────────────────────────────────────────
// 📲 รับแอปแอดมินรุ่นใหม่จาก GitHub Actions — ยืนยันตัวด้วยใบรับรอง OIDC ของ GitHub (ไม่ใช่ token แอดมิน)
// ────────────────────────────────────────────────────────────
Route::prefix('app/releases/{build}')->where(['build' => '[1-9][0-9]{0,5}'])->middleware('throttle:30,1,admin-app-release')->name('api.admin.app.releases.')->group(function () {
    Route::post('/files/{abi}', [AppReleaseController::class, 'fetch'])->whereIn('abi', AdminAppReleaseStore::ABIS)->name('fetch');
    Route::post('/publish', [AppReleaseController::class, 'publish'])->name('publish');
});

// ────────────────────────────────────────────────────────────
// Authenticated endpoints (ต้อง admin token)
// ────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'admin.api', 'admin.counts'])->group(function () {

    // ── Auth/Profile ──
    Route::prefix('auth')->name('api.admin.auth.')->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');

        // สร้าง pair_code (เฉพาะ admin ที่ login web อยู่ → POST จาก admin web เพื่อสร้าง QR)
        Route::post('/pair/init', [PairingController::class, 'init'])->name('pair.init');
        Route::post('/pair/cancel', [PairingController::class, 'cancel'])->name('pair.cancel');
    });

    // ── 📲 รุ่นล่าสุดของแอปแอดมิน (แอปเช็กอัปเดตเอง — แทน GitHub Releases ที่ repo เป็นส่วนตัว) ──
    Route::get('app/update', [AppReleaseController::class, 'latest'])->name('api.admin.app.update');

    // ── หน้าแรกแอปแอดมิน: งานที่ต้องทำตอนนี้ + สุขภาพระบบ + รายได้วันนี้ (docs/ADMIN_APP_API.md) ──
    Route::get('ops/summary', [OpsSummaryController::class, 'index'])->name('api.admin.ops.summary');

    // ── 🛰️ ศูนย์ปฏิบัติการสด (Warroom /live + แอปแอดมิน) — อ่านอย่างเดียว (docs/ADMIN_APP_API.md หัวข้อ 11) ──
    Route::prefix('live-ops')->name('api.admin.live-ops.')->group(function () {
        Route::get('/snapshot', [LiveOpsController::class, 'snapshot'])->name('snapshot');
        Route::get('/jobs/{job}', [LiveOpsController::class, 'job'])->whereNumber('job')->name('jobs.show');
        Route::get('/riders/{rider}', [LiveOpsController::class, 'rider'])->whereNumber('rider')->name('riders.show');
    });

    // ── 🔔 (v3) ลงทะเบียน/ถอน FCM token ของเครื่องแอดมิน (แจ้งเตือนคิวงานจาก admin-app:push-alerts) ──
    Route::post('devices/push-token', [DevicesController::class, 'storePushToken'])->name('api.admin.devices.push-token.store');
    Route::delete('devices/push-token', [DevicesController::class, 'destroyPushToken'])->name('api.admin.devices.push-token.destroy');

    // ── 🚨 เสียงเตือนงานด่วน: งานที่กำลังเตือน · กดจัดการ = หยุดทุกเครื่อง · ทดสอบเสียงผ่าน FCM จริง ──
    Route::get('ops/tasks', [WorkAlertsController::class, 'tasks'])->name('api.admin.ops.tasks');
    Route::get('ops/alerts', [WorkAlertsController::class, 'index'])->name('api.admin.ops.alerts.index');
    Route::post('ops/alerts/{type}/claim', [WorkAlertsController::class, 'claim'])
        ->where('type', '[a-z_]+')->name('api.admin.ops.alerts.claim');
    Route::post('devices/test-alarm', [WorkAlertsController::class, 'testAlarm'])
        ->middleware('throttle:6,1,admin-app-test-alarm')->name('api.admin.devices.test-alarm');

    // ── Dashboard ──
    Route::prefix('dashboard')->name('api.admin.dashboard.')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('index');
        Route::get('/sparkline', [DashboardController::class, 'sparkline'])->name('sparkline');
    });

    // ── Finance: Wallets ──
    Route::prefix('finance/wallets')->name('api.admin.finance.wallets.')->group(function () {
        Route::get('/', [WalletController::class, 'index'])->name('index');
        Route::get('/system-stats', [WalletController::class, 'systemStats'])->name('system-stats');
        Route::get('/transactions', [WalletController::class, 'transactions'])->name('transactions');
        // 👛 ศูนย์รวมกระเป๋า (ต้องมาก่อน /{wallet})
        Route::get('/directory', [WalletHubController::class, 'index'])->name('directory');
        Route::get('/members/{user}', [WalletHubController::class, 'member'])->whereNumber('user')->name('member');
        Route::get('/adjustments', [WalletHubController::class, 'adjustments'])->name('adjustments');
        Route::get('/logs', [WalletHubController::class, 'logs'])->name('logs');
        Route::get('/{wallet}', [WalletController::class, 'show'])->name('show');
        Route::post('/{wallet}/adjust', [WalletController::class, 'adjustBalance'])->name('adjust');
        Route::post('/{wallet}/lock', [WalletController::class, 'lock'])->name('lock');
        Route::post('/{wallet}/unlock', [WalletController::class, 'unlock'])->name('unlock');
        Route::post('/{wallet}/suspend', [WalletController::class, 'suspend'])->name('suspend');
        Route::post('/{wallet}/unsuspend', [WalletController::class, 'unsuspend'])->name('unsuspend');
    });

    // ── Finance: Withdrawals ──
    Route::prefix('finance/withdrawals')->name('api.admin.finance.withdrawals.')->group(function () {
        Route::get('/', [WithdrawalController::class, 'index'])->name('index');
        Route::get('/pending', [WithdrawalController::class, 'pending'])->name('pending');
        Route::get('/{withdrawal}', [WithdrawalController::class, 'show'])->name('show');
        Route::post('/{withdrawal}/approve', [WithdrawalController::class, 'approve'])->name('approve');
        Route::post('/{withdrawal}/reject', [WithdrawalController::class, 'reject'])->name('reject');
        Route::post('/{withdrawal}/complete', [WithdrawalController::class, 'complete'])->name('complete');
        Route::post('/batch-approve', [WithdrawalController::class, 'batchApprove'])->name('batch-approve');
    });

    // ── AI: Dashboard ──
    Route::prefix('ai/dashboard')->name('api.admin.ai.dashboard.')->group(function () {
        Route::get('/', [AiDashboardController::class, 'index'])->name('index');
        Route::get('/timeseries', [AiDashboardController::class, 'timeseries'])->name('timeseries');
    });

    // ── AI: Per-provider Usage (Warroom /usage) ──
    Route::get('ai/usage/per-provider', [AiDashboardController::class, 'perProviderUsage'])
        ->name('api.admin.ai.usage.per-provider');

    // ── Fortune: Worker queue monitor (Warroom /workers) ──
    Route::get('fortune/workers/queue', [FortuneDashboardController::class, 'workersQueue'])
        ->name('api.admin.fortune.workers.queue');

    // ── Fortune: Behavioral triage (Warroom dashboard triage queue) ──
    Route::get('fortune/triage/behavior', [FortuneDashboardController::class, 'triageBehavior'])
        ->name('api.admin.fortune.triage.behavior');

    // ── AI: Providers ──
    Route::prefix('ai/providers')->name('api.admin.ai.providers.')->group(function () {
        Route::get('/', [AiProvidersController::class, 'index'])->name('index');
        Route::get('/{provider}', [AiProvidersController::class, 'show'])->name('show');
        Route::post('/{provider}/toggle', [AiProvidersController::class, 'toggle'])->name('toggle');
        Route::post('/{provider}/test-connection', [AiProvidersController::class, 'testConnection'])->name('test-connection');
    });

    // ── AI: Bots ──
    Route::prefix('ai/bots')->name('api.admin.ai.bots.')->group(function () {
        Route::get('/', [AiBotsController::class, 'index'])->name('index');
        Route::get('/{bot}', [AiBotsController::class, 'show'])->name('show');
        Route::post('/{bot}/toggle', [AiBotsController::class, 'toggle'])->name('toggle');
        Route::post('/{bot}/test', [AiBotsController::class, 'test'])->name('test');
    });

    // ── AI Playground (Warroom /predict) ──
    Route::prefix('ai/playground')->name('api.admin.ai.playground.')->group(function () {
        Route::get('/providers', [AiPlaygroundController::class, 'providers'])->name('providers');
        Route::post('/run', [AiPlaygroundController::class, 'run'])->name('run');
    });

    // ── Payment Reconciliation (Warroom /payment) ──
    Route::prefix('payment')->name('api.admin.payment.')->group(function () {
        Route::get('/sms/inbox', [PaymentReconController::class, 'inbox'])->name('sms.inbox');
        Route::get('/recon/stats', [PaymentReconController::class, 'stats'])->name('recon.stats');
        Route::post('/sms/{sms}/match', [PaymentReconController::class, 'match'])->name('sms.match');
        Route::post('/sms/{sms}/reject', [PaymentReconController::class, 'reject'])->name('sms.reject');
    });

    // ── Chat (Warroom /chat takeover compose) ──
    Route::prefix('chat')->name('api.admin.chat.')->group(function () {
        Route::post('/send', [ChatController::class, 'send'])->name('send');
        Route::post('/suggest', [ChatController::class, 'suggest'])->name('suggest');
        // 🎮 (2026-06-04) Bot ⇄ admin takeover toggle for the warroom /chat header.
        Route::post('/takeover', [ChatController::class, 'takeover'])->name('takeover');
        Route::post('/resume', [ChatController::class, 'resume'])->name('resume');
        // ⏱ (2026-10-06) ต่อเวลาเทคโอเวอร์ (บวกจากเวลาสิ้นสุดเดิม) — แอปแอดมิน
        Route::post('/extend', [ChatController::class, 'extend'])->name('extend');
        Route::get('/takeover-status', [ChatController::class, 'takeoverStatus'])->name('takeover-status');
    });

    // ── Eve (Warroom AI assistant — operator-facing) ──
    Route::prefix('eve')->name('api.admin.eve.')->group(function () {
        Route::post('/chat', [EveController::class, 'chat'])->name('chat');
        // Aggregated mission-control signals Eve reasons over.
        Route::get('/signals', [EveController::class, 'signals'])->name('signals');
        // 🧠 (2026-06-12) Eve's long-term memory (RAG-lite) — lessons from daily ops.
        Route::get('/memories', [EveController::class, 'memories'])->name('memories.index');
        Route::post('/memories', [EveController::class, 'storeMemory'])->name('memories.store');
        Route::delete('/memories/{memory}', [EveController::class, 'deleteMemory'])->name('memories.delete');
    });

    // ── Moderation (Warroom /moderation + /chat ban badge) ──
    Route::prefix('moderation')->name('api.admin.moderation.')->group(function () {
        Route::get('/suspects', [ModerationController::class, 'suspects'])->name('suspects');
        Route::get('/banned', [ModerationController::class, 'banned'])->name('banned');
        // 🪪 (2026-05-24) Single-user ban-status lookup powering the /chat
        //   header badge. Cheap (one cache hit) — safe to poll per active
        //   thread switch.
        Route::get('/ban-status', [ModerationController::class, 'banStatus'])->name('ban-status');
        Route::post('/ban', [ModerationController::class, 'ban'])->name('ban');
        Route::post('/unban/{ban}', [ModerationController::class, 'unban'])->name('unban');
        Route::get('/rules', [ModerationController::class, 'rules'])->name('rules');
        Route::put('/rules', [ModerationController::class, 'updateRules'])->name('rules.update');
    });

    // ── Fortune (ดูดวง) ──
    Route::prefix('fortune')->name('api.admin.fortune.')->group(function () {
        Route::get('/dashboard', [FortuneDashboardController::class, 'index'])->name('dashboard');

        // บัญชีรับเงินที่บอทใช้อยู่จริง — Warroom ดึงไปแสดง/สร้าง QR แทนการ
        // hardcode เลขพร้อมเพย์ไว้ในโค้ด (ตั้งค่าที่เดียว = บอท/เว็บ/warroom ชี้บัญชีเดียวกันเสมอ)
        Route::get('/payout-account', [FortuneDashboardController::class, 'payoutAccount'])
            ->name('payout-account');

        // 🧾 (2026-10-06) บิลดูดวงแบบกองสถานะ — อ่านอย่างเดียว ปุ่มจัดการใช้ readings/{id}/* เดิม
        Route::get('/bills', [FortuneBillsController::class, 'index'])->name('bills.index');
        Route::get('/bills/stats', [FortuneBillsController::class, 'stats'])->name('bills.stats');
        Route::get('/bills/{reading}/slip', [FortuneBillsController::class, 'slip'])
            ->whereNumber('reading')->name('bills.slip');

        // 🔮 บิลจ่ายแล้วที่กำลังใช้บริการ + ธงค้าง
        Route::get('/active-readings', [ActiveReadingsController::class, 'index'])->name('active-readings');

        // 🤖 คลังคีย์ AI ของบอท (ทางเขียน: super admin / manage_api_keys)
        Route::get('/ai-pool', [AiPoolController::class, 'index'])->name('ai-pool.index');
        Route::post('/ai-pool/mode', [AiPoolController::class, 'mode'])->name('ai-pool.mode');
        Route::post('/ai-pool/keys/{key}/toggle', [AiPoolController::class, 'toggle'])
            ->whereNumber('key')->name('ai-pool.keys.toggle');
        Route::post('/ai-pool/keys/{key}/test', [AiPoolController::class, 'test'])
            ->whereNumber('key')->name('ai-pool.keys.test');

        // 🛍️ บริการ/แพคเกจดูดวง (อ่านอย่างเดียว)
        Route::get('/services', [FortuneServicesController::class, 'index'])->name('services.index');

        Route::prefix('readings')->name('readings.')->group(function () {
            Route::get('/', [FortuneReadingsController::class, 'index'])->name('index');
            Route::get('/stats', [FortuneReadingsController::class, 'stats'])->name('stats');
            Route::get('/{reading}', [FortuneReadingsController::class, 'show'])->name('show');
            // Conversation history (initial Q+A from row + admin replies from fortune_admin_qa)
            Route::get('/{reading}/transcript', [FortuneReadingsController::class, 'transcript'])->name('transcript');
            // Admin actions on a reading (used by warroom /bills page)
            Route::post('/{reading}/mark-paid', [FortuneReadingsController::class, 'markPaid'])->name('mark-paid');
            Route::post('/{reading}/refund', [FortuneReadingsController::class, 'refund'])->name('refund');
            Route::post('/{reading}/cancel', [FortuneReadingsController::class, 'cancel'])->name('cancel');
            // 🛟 (v3) ทำนายซ้ำบิลจ่ายแล้วที่ค้าง — เซิร์ฟเวอร์เลือกวิธีกู้เอง (docs/ADMIN_APP_API.md หัวข้อ v3)
            Route::post('/{reading}/retry', [FortuneReadingsController::class, 'retry'])
                ->whereNumber('reading')->name('retry');
        });
    });

    // ── กล่องแชท / เทคโอเวอร์ (อ่านอย่างเดียว — การกระทำใช้ chat/*) ──
    Route::prefix('takeover')->name('api.admin.takeover.')->group(function () {
        Route::get('/conversations', [TakeoverInboxController::class, 'conversations'])->name('conversations');
        Route::get('/stats', [TakeoverInboxController::class, 'stats'])->name('stats');
        Route::get('/{reading}/messages', [TakeoverInboxController::class, 'messages'])
            ->whereNumber('reading')->name('messages');
    });

    // ── Users + MLM ──
    Route::prefix('users')->name('api.admin.users.')->group(function () {
        Route::get('/', [UsersController::class, 'index'])->name('index');
        Route::get('/stats', [UsersController::class, 'stats'])->name('stats');
        // Live presence — must come BEFORE /{user} to avoid matching "admins" as a user id.
        Route::get('/admins/online', [UsersController::class, 'adminsOnline'])->name('admins.online');
        // 👥 รายชื่อตามประเภทจริง (ต้องมาก่อน /{user}) + บทบาทและสิทธิ์รายคน (แก้ได้เฉพาะ super admin)
        Route::get('/directory', [MemberAccessController::class, 'index'])->name('directory');
        Route::get('/{user}/access', [MemberAccessController::class, 'access'])->whereNumber('user')->name('access');
        Route::put('/{user}/access/role', [MemberAccessController::class, 'updateRole'])->whereNumber('user')->middleware('throttle:30,1,admin-access')->name('access.role');
        Route::put('/{user}/access/permissions', [MemberAccessController::class, 'updatePermissions'])->whereNumber('user')->middleware('throttle:30,1,admin-access')->name('access.permissions');
        Route::get('/{user}', [UsersController::class, 'show'])->name('show');
        Route::get('/{user}/readings', [UsersController::class, 'readings'])->name('readings');
    });

    // ── 🛡️ บทบาทและสิทธิ์ที่มีผลจริง ──
    Route::prefix('roles')->name('api.admin.roles.')->group(function () {
        Route::get('/', [MemberAccessController::class, 'roles'])->name('index');
        Route::put('/{role}/permissions', [MemberAccessController::class, 'updateRolePermissions'])->whereNumber('role')->middleware('throttle:30,1,admin-access')->name('permissions');
    });

    Route::prefix('ranks')->name('api.admin.ranks.')->group(function () {
        Route::get('/', [RanksController::class, 'index'])->name('index');
    });

    // ── Marketplace ──
    Route::prefix('marketplace')->name('api.admin.marketplace.')->group(function () {
        Route::get('/dashboard', [MarketplaceDashboardController::class, 'index'])->name('dashboard');
        Route::get('/orders', [MarketplaceOrdersController::class, 'index'])->name('orders.index');
    });

    // ── Analytics ──
    Route::prefix('analytics')->name('api.admin.analytics.')->group(function () {
        Route::get('/overview', [AnalyticsController::class, 'overview'])->name('overview');
    });
    require __DIR__.'/admin_api_approvals.php'; // คิวอนุมัติ (approvals/*) + users/{id}/suspend|unsuspend|reset-wallet-pin
    require __DIR__.'/admin_api_money.php'; // 💰 สลิปเติมเงิน / บัญชีรับเงิน / VAT ร้าน / ถอนรายได้บอท (finance/*)
    require __DIR__.'/admin_api_refunds.php'; // 💸 คืนเงินบางส่วน/ทั้งหมด + คิวคำขอคืนเงิน (refunds/*)
});
