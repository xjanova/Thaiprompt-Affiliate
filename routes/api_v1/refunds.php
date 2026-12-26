<?php

use App\Http\Controllers\Api\V1\OrderRefundApiController;
use App\Models\OrderRefund;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 — คืนเงิน (ผู้ซื้อยื่นคำขอ / ร้านคืนเงิน-ตัดสินคำขอ) 💸
|--------------------------------------------------------------------------
|
| ถูก require จากกลุ่ม auth:sanctum ใน routes/api.php (prefix /api/v1)
| ผู้ซื้ออนุมัติคำขอของตัวเองไม่ได้ (ไม่มี endpoint + service ตรวจซ้ำ)
|
*/

Route::prefix('refunds')->name('api.v1.refunds.')->group(function () {
    Route::post('/requests', [OrderRefundApiController::class, 'storeRequest'])
        ->middleware('throttle:10,1,api-refund-request')
        ->name('requests.store');
    Route::get('/requests', [OrderRefundApiController::class, 'myRequests'])->name('requests.index');
    Route::get('/requests/{id}/photo', [OrderRefundApiController::class, 'photo'])->whereNumber('id')->name('requests.photo');
});

Route::prefix('seller/refunds')->name('api.v1.seller.refunds.')->group(function () {
    Route::get('/requests', [OrderRefundApiController::class, 'sellerRequests'])->name('requests.index');
    Route::post('/requests/{id}/approve', [OrderRefundApiController::class, 'sellerApprove'])->whereNumber('id')->name('requests.approve');
    Route::post('/requests/{id}/reject', [OrderRefundApiController::class, 'sellerReject'])->whereNumber('id')->name('requests.reject');
    Route::get('/{channel}/{orderId}', [OrderRefundApiController::class, 'sellerPreview'])
        ->whereIn('channel', OrderRefund::CHANNELS)->whereNumber('orderId')->name('preview');
    Route::post('/{channel}/{orderId}', [OrderRefundApiController::class, 'sellerRefund'])
        ->whereIn('channel', OrderRefund::CHANNELS)->whereNumber('orderId')
        ->middleware('throttle:30,1,api-seller-refund')
        ->name('store');
});
