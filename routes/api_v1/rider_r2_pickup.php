<?php

/*
 * 📦 สแกนรับของที่ร้าน (2026-12-17) — ร้านเปิด QR/รหัส 6 หลัก · ไรเดอร์สแกนที่ร้านเพื่อรับของ
 *
 * ถูก require จาก routes/api.php ภายในกลุ่ม prefix v1 + auth:sanctum
 * ชื่อ route ขึ้นต้นด้วย api.v1.
 */

use App\Http\Controllers\Api\V1\PickupScanApiController;
use App\Http\Middleware\EnsureRiderAppBuild;
use Illuminate\Support\Facades\Route;

// ===== ร้าน: {source} = shop | fresh-market — แอปร้านดึงซ้ำทุกไม่กี่วินาทีระหว่างรอไรเดอร์ (QR หมุนเวียน) =====
Route::get('seller/rider-pickup/{source}/{id}', [PickupScanApiController::class, 'sellerShow'])
    ->where(['source' => 'shop|fresh-market', 'id' => '[0-9]+'])
    ->middleware('throttle:120,1,api-pickup-seller-show')
    ->name('api.v1.seller.rider-pickup.show');

// ===== ไรเดอร์ — ต้องมาจากแอปรุ่นที่รองรับ (X-App-Build ≥ rider.min_app_build) =====
// รหัส 6 หลักมีตัวล็อก 5 ครั้ง/10 นาทีของตัวเองอยู่แล้ว — throttle นี้กันยิงถี่ทั้งระบบ
Route::post('rider/jobs/{id}/pickup/scan', [PickupScanApiController::class, 'riderScan'])
    ->where(['id' => '[0-9]+'])
    ->middleware(['throttle:30,1,api-pickup-rider-scan', EnsureRiderAppBuild::class])
    ->name('api.v1.rider.jobs.pickup.scan');

// ===== งานฝากซื้อจากสาขาแบรนด์ (2026-12-22): แจ้งราคา / แจ้งซื้อไม่ได้ =====
Route::post('rider/jobs/{id}/errand/price', [\App\Http\Controllers\Api\V1\RiderErrandApiController::class, 'price'])
    ->where(['id' => '[0-9]+'])
    ->middleware(['throttle:20,1,api-errand-price', EnsureRiderAppBuild::class])
    ->name('api.v1.rider.jobs.errand.price');
Route::post('rider/jobs/{id}/errand/unavailable', [\App\Http\Controllers\Api\V1\RiderErrandApiController::class, 'unavailable'])
    ->where(['id' => '[0-9]+'])
    ->middleware(['throttle:10,1,api-errand-unavailable', EnsureRiderAppBuild::class])
    ->name('api.v1.rider.jobs.errand.unavailable');
