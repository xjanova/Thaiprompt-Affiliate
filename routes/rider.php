<?php

use App\Http\Controllers\User\IdCardController;
use App\Http\Controllers\User\RiderController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| แผงไรเดอร์ /rider — แยกจากพื้นที่สมาชิก (/user)
|--------------------------------------------------------------------------
| โหลดจาก routes/web.php ใต้ auth + role สมาชิก · prefix rider · ชื่อ route ขึ้นต้น user.rider. (คงชื่อเดิมไว้)
|
| 🏍️ (2026-10-13) owner ตัดสิน: ไรเดอร์รับงานผ่านแอปเท่านั้น — เว็บสมัคร/ดูสถานะ/เอกสาร/รายได้/ตั้งค่า/ปิดรับงานได้
|    เปิดรับงาน (availability=online), /location และปุ่มงานทั้งหมด (/jobs/{job}/*) ยังมี route ไว้แต่ตอบ APP_ONLY
|    (JSON 403 / redirect กลับพร้อม flash error) — หน้า taladsod.rider.active-job พาไปหน้ารายละเอียดงานแทน
*/
Route::controller(RiderController::class)->group(function () {
    // หน้า Dashboard ไรเดอร์
    Route::get('/', 'index')->name('dashboard');
    // แดชบอร์ดถามเองเป็นระยะ: สถานะรับงาน งานใกล้คุณ และรายได้วันนี้ (JSON)
    Route::get('/live', 'live')->middleware('throttle:30,1,web-rider-live')->name('live');

    // สมัครเป็นไรเดอร์ / ส่งใบสมัครใหม่
    Route::get('/register', 'register')->name('register');
    // 🚦 throttle แบบตัวเลขมี prefix ต่อ route (ไม่งั้นทุก route ใช้ตัวนับเดียวกันต่อผู้ใช้ → GPS ส่งถี่แล้วกดปุ่มงานไม่ได้)
    Route::post('/register', 'submitRegistration')->middleware('throttle:6,1,web-rider-register')->name('register.submit');

    // ติดตามสถานะการสมัคร
    Route::get('/status', 'status')->name('status');

    // เอกสาร (private disk — เปิดดูได้เฉพาะเจ้าของผ่าน route นี้)
    Route::get('/documents', 'documents')->name('documents');
    Route::post('/documents', 'uploadDocument')->middleware('throttle:20,1,web-rider-document')->name('documents.upload');
    Route::get('/documents/{type}/file', 'documentFile')
        ->where('type', 'id_card|driver_license|vehicle_registration|vehicle_tax|vehicle_insurance|vehicle_front|vehicle_rear|profile')
        ->name('documents.file');

    // เปิด/ปิดรับงาน, ความยินยอมแชร์ตำแหน่ง, ส่งตำแหน่งจากเบราว์เซอร์
    Route::post('/availability', 'setAvailability')->middleware('throttle:20,1,web-rider-availability')->name('availability');
    Route::post('/consent', 'updateConsent')->middleware('throttle:20,1,web-rider-consent')->name('consent');
    Route::post('/location', 'updateLocation')->middleware('throttle:40,1,web-rider-location')->name('location');
    // 📦 รับงาน "ส่งของด่วน" ของร้าน e-commerce (งานช่าง) — กดครั้งเดียว ไม่ต้องสมัครช่างซ้ำ
    Route::post('/courier', 'courier')->middleware('throttle:20,1,web-rider-courier')->name('courier');

    // งาน
    Route::get('/jobs', 'jobs')->name('jobs');
    Route::get('/jobs/{job}', 'showJob')->whereNumber('job')->name('jobs.show');
    Route::post('/jobs/{job}/accept', 'acceptJob')->whereNumber('job')->middleware('throttle:30,1,web-rider-accept')->name('jobs.accept');
    Route::post('/jobs/{job}/reject', 'rejectJob')->whereNumber('job')->middleware('throttle:30,1,web-rider-reject')->name('jobs.reject');
    Route::post('/jobs/{job}/release', 'releaseJob')->whereNumber('job')->middleware('throttle:10,1,web-rider-release')->name('jobs.release');
    Route::post('/jobs/{job}/status', 'updateJobStatus')->whereNumber('job')->middleware('throttle:30,1,web-rider-status')->name('jobs.status');
    Route::post('/jobs/{job}/deliver', 'deliverJob')->whereNumber('job')->middleware('throttle:20,1,web-rider-deliver')->name('jobs.deliver');
    Route::post('/jobs/{job}/fail', 'failJob')->whereNumber('job')->middleware('throttle:10,1,web-rider-fail')->name('jobs.fail');
    Route::post('/jobs/{job}/gps-lost', 'reportGpsLost')->whereNumber('job')->middleware('throttle:20,1,web-rider-gps-lost')->name('jobs.gps-lost');
    Route::post('/jobs/{job}/gps-off', 'confirmGpsOff')->whereNumber('job')->middleware('throttle:10,1,web-rider-gps-off')->name('jobs.gps-off');

    // รายได้
    Route::get('/earnings', 'earnings')->name('earnings');

    // 🧮 ลองคิดค่าส่งด้วยสูตรและค่าตั้งจริง (ดูอย่างเดียว ไม่แตะงานหรือเงิน)
    Route::get('/fee-simulator', 'feeSimulator')->name('fee-simulator');

    // ตั้งค่า
    Route::get('/settings', 'settings')->name('settings');
    Route::post('/settings', 'updateSettings')->name('settings.update');
    // 🛵 ยกเลิกคำขอเปลี่ยนรถที่รอแอดมินอนุมัติ
    Route::post('/settings/vehicle-request/cancel', 'cancelVehicleRequest')->middleware('throttle:20,1,web-rider-vehicle-request')->name('vehicle-request.cancel');

    // 🛡️ เงินประกันไรเดอร์ (2026-12-17): เลือกยอดหักต่อบิล + เติมเงินประกันเองจากกระเป๋า
    Route::post('/deposit-plan', 'depositPlan')->middleware('throttle:20,1,web-rider-deposit-plan')->name('deposit-plan');
    Route::post('/deposit-topup', 'depositTopUp')->middleware('throttle:10,1,web-rider-deposit-topup')->name('deposit-topup');
});

// 🪪 (2026-12-24) บัตรไรเดอร์ — ดู ดาวน์โหลด พิมพ์ และจัดตำแหน่งรูปของตัวเอง เฉพาะไรเดอร์ที่อนุมัติแล้ว
Route::controller(IdCardController::class)->group(function () {
    Route::get('/card', 'rider')->name('card');
    Route::get('/card/photo', 'riderPhoto')->name('card.photo');
    Route::post('/card/crop', 'riderCrop')->middleware('throttle:60,1,web-rider-card-crop')->name('card.crop');
});
