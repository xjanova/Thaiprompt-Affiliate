<?php

use App\Http\Controllers\Api\Admin\Refunds\OrderRefundsController;
use App\Models\OrderRefund;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Mobile API — คืนเงิน (Refunds) 💸
|--------------------------------------------------------------------------
|
| ถูก require จากภายในกลุ่ม ['auth:sanctum', 'admin.api'] ของ routes/admin_api.php (prefix /api/admin)
| สัญญา JSON: docs/ADMIN_APP_API.md หัวข้อ "Refunds" — เงินขยับผ่าน service ตัวเดียวกับหน้าเว็บเท่านั้น
|
*/

Route::prefix('refunds')->name('api.admin.refunds.')->group(function () {
    // คิวคำขอคืนเงิน (ผู้ซื้อยื่น / ร้านขอหลังปล่อยเงิน)
    Route::get('/requests', [OrderRefundsController::class, 'requests'])->name('requests.index');
    Route::get('/requests/{id}', [OrderRefundsController::class, 'showRequest'])->whereNumber('id')->name('requests.show');
    Route::get('/requests/{id}/photo', [OrderRefundsController::class, 'photo'])->whereNumber('id')->name('requests.photo');
    Route::post('/requests/{id}/approve', [OrderRefundsController::class, 'approve'])->whereNumber('id')->name('requests.approve');
    Route::post('/requests/{id}/reject', [OrderRefundsController::class, 'reject'])->whereNumber('id')->name('requests.reject');

    // คืนเงินตรงจากออเดอร์ (บางรายการ / ทั้งหมด / หลังเสร็จ)
    Route::get('/orders/{channel}/{orderId}', [OrderRefundsController::class, 'preview'])
        ->whereIn('channel', OrderRefund::CHANNELS)->whereNumber('orderId')->name('orders.preview');
    Route::post('/orders/{channel}/{orderId}', [OrderRefundsController::class, 'refund'])
        ->whereIn('channel', OrderRefund::CHANNELS)->whereNumber('orderId')->name('orders.refund');

    // วิธีคืน manual (เช่น จ่ายด้วยเหรียญ) → แอดมินโอนเองแล้วบันทึกเลขอ้างอิง
    Route::post('/{refundId}/mark-paid', [OrderRefundsController::class, 'markPaid'])->whereNumber('refundId')->name('mark-paid');
});
