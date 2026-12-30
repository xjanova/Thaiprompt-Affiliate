<?php

use App\Http\Controllers\Provider\DashboardController;
use App\Http\Controllers\Provider\RegistrationController;
use App\Http\Controllers\Provider\ServiceBookingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Provider Routes
|--------------------------------------------------------------------------
|
| Routes สำหรับผู้ให้บริการ (Service Providers)
| ลงทะเบียน, จัดการงาน, รับ/ปฏิเสธงาน, อัพเดทสถานะ, tracking
|
*/

Route::middleware(['auth', 'verified'])->prefix('provider')->name('provider.')->group(function () {

    // ===== หน้าบังคับเชื่อมต่อ LINE =====
    // แสดงเมื่อผู้ใช้ยังไม่ได้เชื่อมต่อ LINE
    Route::get('/line-required', function () {
        // ถ้าเชื่อมต่อ LINE แล้วให้ redirect ไปหน้า register
        if (auth()->user()->line_user_id) {
            return redirect()->route('provider.register');
        }

        return view('provider.line-required');
    })->name('line-required');

    // ===== Provider Registration =====
    // ลงทะเบียนเป็นผู้ให้บริการ (บังคับเชื่อมต่อ LINE ก่อน)
    Route::middleware(['provider.line.required'])->group(function () {
        Route::get('/register', [RegistrationController::class, 'showForm'])->name('register');
        Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:6,1,web-provider-register')->name('register.store');
    });
    Route::get('/register/status', [RegistrationController::class, 'status'])->name('register.status');

    // แดชบอร์ด + ส่วนที่อัปเดตเองทุก 30 วินาที
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/live', [DashboardController::class, 'live'])->middleware('throttle:30,1,web-provider-live')->name('live');

    // Profile Management
    Route::get('/profile/edit', [RegistrationController::class, 'editProfile'])->name('profile.edit');
    Route::put('/profile', [RegistrationController::class, 'updateProfile'])->name('profile.update');
    Route::put('/bank-info', [RegistrationController::class, 'updateBankInfo'])->name('bank-info.update');

    // /provider → แดชบอร์ด (หน้านั้นพาคนที่ยังไม่สมัคร/รอตรวจไปหน้าที่ถูกเอง)
    Route::get('/', fn () => redirect()->route('provider.dashboard'));

    // Provider Dashboard & Bookings
    Route::prefix('bookings')->name('bookings.')->group(function () {
        // รายการงานทั้งหมด
        Route::get('/', [ServiceBookingController::class, 'index'])->name('index');

        // งานใหม่ที่รอการตอบกลับ
        Route::get('/pending', [ServiceBookingController::class, 'pending'])->name('pending');

        // รายละเอียดงาน
        Route::get('/{booking}', [ServiceBookingController::class, 'show'])->name('show');

        // Live Tracking - ดูตำแหน่งลูกค้า
        Route::get('/{booking}/track', [ServiceBookingController::class, 'track'])->name('track');

        // รับงาน
        Route::post('/{booking}/accept', [ServiceBookingController::class, 'accept'])->name('accept');

        // ปฏิเสธงาน
        Route::post('/{booking}/reject', [ServiceBookingController::class, 'reject'])->name('reject');

        // เริ่มเดินทาง
        Route::post('/{booking}/start-journey', [ServiceBookingController::class, 'startJourney'])->name('start-journey');

        // เริ่มให้บริการ
        Route::post('/{booking}/start-service', [ServiceBookingController::class, 'startService'])->name('start-service');

        // เสร็จสิ้นบริการ
        Route::post('/{booking}/complete', [ServiceBookingController::class, 'complete'])->name('complete');

        // คืนงานที่รับไว้ (ไปไม่ได้) · ข้อตกลงราคา/เวลา
        Route::post('/{booking}/withdraw', [ServiceBookingController::class, 'withdraw'])->middleware('throttle:10,1,web-provider-withdraw')->name('withdraw');
        Route::post('/{booking}/payment/return', [ServiceBookingController::class, 'returnPayment'])->middleware('throttle:10,1,web-provider-payment')->name('payment.return');
        Route::post('/{booking}/agreement', [ServiceBookingController::class, 'proposeAgreement'])->middleware('throttle:20,1,web-provider-agreement')->name('agreement');
        Route::post('/{booking}/agreement/respond', [ServiceBookingController::class, 'respondAgreement'])->middleware('throttle:20,1,web-provider-agreement')->name('agreement.respond');

        // อัพเดทตำแหน่ง GPS
        Route::post('/{booking}/update-location', [ServiceBookingController::class, 'updateLocation'])->name('update-location');
    });

    // Provider Status Management
    Route::post('/toggle-availability', [ServiceBookingController::class, 'toggleAvailability'])->middleware('throttle:20,1,web-provider-availability')->name('toggle-availability');

    // Provider Earnings
    Route::prefix('earnings')->name('earnings.')->group(function () {
        Route::get('/', [ServiceBookingController::class, 'earnings'])->name('index');
        Route::get('/export', [ServiceBookingController::class, 'exportEarnings'])->name('export');
    });

    // Provider Statistics & Reviews
    Route::prefix('stats')->name('stats.')->group(function () {
        Route::get('/', [ServiceBookingController::class, 'stats'])->name('index');
    });

    // Provider Settings
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [RegistrationController::class, 'settings'])->name('index');
        Route::put('/', [RegistrationController::class, 'updateSettings'])->name('update');
    });
});
