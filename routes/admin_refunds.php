<?php

use App\Http\Controllers\Admin\OrderRefundController;
use App\Models\OrderRefund;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Web — คืนเงินบางส่วน (ตลาดสด + ร้านค้า) 💸
|--------------------------------------------------------------------------
|
| ถูก require จากท้าย routes/admin.php (อยู่ในกลุ่ม auth + role:admin,super_admin · ชื่อขึ้นต้น admin.)
| ฟอร์ม: resources/views/admin/refunds/partials/order-panel.blade.php
|
*/

Route::prefix('refunds')->name('refunds.')->group(function () {
    Route::post('/orders/{channel}/{orderId}', [OrderRefundController::class, 'store'])
        ->whereIn('channel', OrderRefund::CHANNELS)
        ->whereNumber('orderId')
        ->name('store');
    Route::post('/requests/{id}/approve', [OrderRefundController::class, 'approve'])->whereNumber('id')->name('requests.approve');
    Route::post('/requests/{id}/reject', [OrderRefundController::class, 'reject'])->whereNumber('id')->name('requests.reject');
    Route::get('/requests/{id}/photo', [OrderRefundController::class, 'photo'])->whereNumber('id')->name('requests.photo');
    Route::post('/{refundId}/mark-paid', [OrderRefundController::class, 'markPaid'])->whereNumber('refundId')->name('mark-paid');
});
