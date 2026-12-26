<?php

use App\Http\Controllers\Api\Admin\Finance\OwnerPayoutsController;
use App\Http\Controllers\Api\Admin\Finance\PayoutAccountsController;
use App\Http\Controllers\Api\Admin\Finance\StoreVatRequestsController;
use App\Http\Controllers\Api\Admin\Finance\TopupSlipsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Mobile API — คิวเงินที่ต้องมีสิทธิ์ approve_withdrawals 💰
|--------------------------------------------------------------------------
|
| ถูก require จากภายในกลุ่ม ['auth:sanctum', 'admin.api', 'admin.counts'] ของ routes/admin_api.php (prefix /api/admin)
| สิทธิ์ตรวจในตัว controller (ReviewsMoney::authorizeMoney) · สัญญา JSON: docs/ADMIN_APP_API.md หัวข้อ 12
|
*/

Route::prefix('finance')->name('api.admin.finance.')->group(function () {
    // 💵 สลิปเติมเงินที่ระบบตัดสินเองไม่ได้
    Route::prefix('topup-slips')->name('topup-slips.')->group(function () {
        Route::get('/', [TopupSlipsController::class, 'index'])->name('index');
        Route::get('/{id}', [TopupSlipsController::class, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/slips/{no}', [TopupSlipsController::class, 'image'])->whereNumber(['id', 'no'])->name('image');
        Route::post('/{id}/approve', [TopupSlipsController::class, 'approve'])->whereNumber('id')->middleware('throttle:60,1,admin-money')->name('approve');
        Route::post('/{id}/reject', [TopupSlipsController::class, 'reject'])->whereNumber('id')->middleware('throttle:60,1,admin-money')->name('reject');
        // เรียก SlipOK จริงทุกครั้ง (มีโควตา)
        Route::post('/{id}/recheck', [TopupSlipsController::class, 'recheck'])->whereNumber('id')->middleware('throttle:10,1,admin-slip-recheck')->name('recheck');
        Route::post('/{id}/resolve-overpay', [TopupSlipsController::class, 'resolveOverpay'])->whereNumber('id')->middleware('throttle:60,1,admin-money')->name('resolve-overpay');
    });

    // 🏦 บัญชีรับเงินรอยืนยัน
    Route::prefix('payout-accounts')->name('payout-accounts.')->group(function () {
        Route::get('/', [PayoutAccountsController::class, 'index'])->name('index');
        Route::get('/{account}/proof', [PayoutAccountsController::class, 'proof'])->whereNumber('account')->name('proof');
        Route::post('/{account}/verify', [PayoutAccountsController::class, 'verify'])->whereNumber('account')->middleware('throttle:60,1,admin-money')->name('verify');
        Route::post('/{account}/reject', [PayoutAccountsController::class, 'reject'])->whereNumber('account')->middleware('throttle:60,1,admin-money')->name('reject');
    });

    // 🧾 ร้านขอสถานะจดทะเบียน VAT
    Route::prefix('vat-requests')->name('vat-requests.')->group(function () {
        Route::get('/', [StoreVatRequestsController::class, 'index'])->name('index');
        Route::get('/{vatRequest}/document', [StoreVatRequestsController::class, 'document'])->whereNumber('vatRequest')->name('document');
        Route::post('/{vatRequest}/approve', [StoreVatRequestsController::class, 'approve'])->whereNumber('vatRequest')->middleware('throttle:60,1,admin-money')->name('approve');
        Route::post('/{vatRequest}/reject', [StoreVatRequestsController::class, 'reject'])->whereNumber('vatRequest')->middleware('throttle:60,1,admin-money')->name('reject');
    });

    // 💸 เจ้าของบอทขอถอนรายได้
    Route::prefix('owner-payouts')->name('owner-payouts.')->group(function () {
        Route::get('/', [OwnerPayoutsController::class, 'index'])->name('index');
        Route::post('/{payout}/paid', [OwnerPayoutsController::class, 'paid'])->whereNumber('payout')->middleware('throttle:60,1,admin-money')->name('paid');
        Route::post('/{payout}/cancel', [OwnerPayoutsController::class, 'cancel'])->whereNumber('payout')->middleware('throttle:60,1,admin-money')->name('cancel');
    });
});
