<?php

use App\Http\Controllers\Pos\PosApiController;
use App\Http\Controllers\Pos\PosCashierController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| POS Routes
|--------------------------------------------------------------------------
| Routes for POS Cashier Interface, Customer Display, and PWA API
*/

// POS Cashier Interface (requires authentication)
Route::middleware(['auth'])->group(function () {
    // Main cashier interface
    Route::get('/cashier', [PosCashierController::class, 'index'])->name('cashier');

    // Session Management
    Route::get('/session/open', [PosCashierController::class, 'openSession'])->name('session.open');
    Route::post('/session/open', [PosCashierController::class, 'openSession'])->name('session.open.post');
    Route::get('/session/{session}/close', [PosCashierController::class, 'closeSession'])->name('session.close');
    Route::post('/session/{session}/close', [PosCashierController::class, 'closeSession'])->name('session.close.post');
    Route::get('/session/{session}/report', [PosCashierController::class, 'sessionReport'])->name('session.report');
    // ใส่เงินเข้า / หยิบเงินออกจากลิ้นชักระหว่างกะ
    Route::post('/session/{session}/cash', [PosCashierController::class, 'moveCash'])->name('session.cash');

    // Product Search & Management
    Route::get('/products/search', [PosCashierController::class, 'searchProducts'])->name('products.search');
    Route::get('/products/{product}', [PosCashierController::class, 'getProduct'])->name('products.get');

    // Checkout
    Route::post('/checkout', [PosCashierController::class, 'checkout'])->name('checkout');

    // Receipt
    Route::get('/receipt/{transaction}', [PosCashierController::class, 'receipt'])->name('receipt');

    // คืนเงินทั้งบิล / ยกเลิกบิล (เจ้าของร้าน หรือพนักงานที่มีสิทธิ์คืนเงิน)
    Route::post('/transactions/{transaction}/refund', [PosCashierController::class, 'refund'])->name('transactions.refund');
});

// Customer Display (public, no auth required)
Route::get('/customer-display', [PosCashierController::class, 'customerDisplay'])->name('customer-display');

// Customer Display API endpoints (public, no auth required)
Route::prefix('api/display')->name('api.display.')->group(function () {
    // ดึงรายการโฆษณาสำหรับ device
    Route::get('/advertisements', [PosCashierController::class, 'getAdvertisements'])->name('advertisements');

    // อัพเดทสถิติการแสดงโฆษณา
    Route::post('/advertisements/{advertisement}/view', [PosCashierController::class, 'recordAdView'])->name('advertisements.view');

    // ดึงการตั้งค่าสำหรับ device
    Route::get('/settings', [PosCashierController::class, 'getDisplaySettings'])->name('settings');

    // Heartbeat - อัพเดทสถานะออนไลน์ของ device
    Route::post('/heartbeat', [PosCashierController::class, 'displayHeartbeat'])->name('heartbeat');
});

// Cashier to Display sync endpoints (requires authentication)
Route::middleware(['auth'])->prefix('api/display')->name('api.display.')->group(function () {
    // อัพเดทตะกร้าสินค้าไปยัง Customer Display
    Route::post('/cart/update', [PosCashierController::class, 'updateCart'])->name('cart.update');

    // ล้างหน้าจอ Customer Display
    Route::post('/clear', [PosCashierController::class, 'clearDisplay'])->name('clear');
});

/*
|--------------------------------------------------------------------------
| POS API Routes (ข้อมูลอ่านอย่างเดียว + ลูกค้าหน้าร้าน + ลงเวลา)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->prefix('api')->name('api.')->group(function () {

    // ============================================
    // Products API
    // ============================================
    Route::prefix('products')->name('products.')->group(function () {
        // ดึงสินค้าทั้งหมดสำหรับ offline cache
        Route::get('/all', [PosApiController::class, 'getAllProducts'])->name('all');

        // ดึงสินค้าที่อัพเดทตั้งแต่ timestamp ที่กำหนด
        Route::get('/updated', [PosApiController::class, 'getUpdatedProducts'])->name('updated');

        // ค้นหาสินค้า
        Route::get('/search', [PosApiController::class, 'searchProducts'])->name('search');

        // ดึงสินค้าเดี่ยว
        Route::get('/{id}', [PosApiController::class, 'getProduct'])->name('show');
    });

    // ============================================
    // Categories API
    // ============================================
    Route::prefix('categories')->name('categories.')->group(function () {
        // ดึงหมวดหมู่ทั้งหมด
        Route::get('/all', [PosApiController::class, 'getAllCategories'])->name('all');

        // ดึงหมวดหมู่ที่อัพเดท
        Route::get('/updated', [PosApiController::class, 'getUpdatedCategories'])->name('updated');
    });

    // ============================================
    // Customers API
    // ============================================
    Route::prefix('customers')->name('customers.')->group(function () {
        // ดึงลูกค้าทั้งหมด
        Route::get('/all', [PosApiController::class, 'getAllCustomers'])->name('all');

        // ดึงลูกค้าที่อัพเดท
        Route::get('/updated', [PosApiController::class, 'getUpdatedCustomers'])->name('updated');

        // ค้นหาลูกค้า
        Route::get('/search', [PosApiController::class, 'searchCustomers'])->name('search');

        // สร้างลูกค้าใหม่
        Route::post('/', [PosApiController::class, 'createCustomer'])->name('store');
    });

    // ============================================
    // Settings API
    // ============================================
    Route::get('/settings', [PosApiController::class, 'getSettings'])->name('settings');

    // ============================================
    // Transactions API (ขาย/ซิงก์ออฟไลน์ถูกถอด 2026-12-23 — บันทึกการขายผ่าน pos.checkout ทางเดียว)
    // ============================================
    Route::prefix('transactions')->name('transactions.')->group(function () {
        // ดึงรายการขายล่าสุด
        Route::get('/recent', [PosApiController::class, 'getRecentTransactions'])->name('recent');
    });

    // ============================================
    // Staff API
    // ============================================
    // ลงเวลาเข้า-ออกงานด้วย PIN ของพนักงาน
    Route::post('/staff/clock', [PosCashierController::class, 'clockStaff'])->name('staff.clock');

    // ============================================
    // Reports API
    // ============================================
    Route::prefix('reports')->name('reports.')->group(function () {
        // สรุปยอดขายวันนี้
        Route::get('/today', [PosApiController::class, 'getTodaySummary'])->name('today');
    });
});

/*
|--------------------------------------------------------------------------
| หน้า POS ออฟไลน์เดิม (ถอด 2026-12-23)
|--------------------------------------------------------------------------
| หน้าเหล่านี้ไม่เคยทำงาน (สคริปต์โหลดไม่ขึ้น, ซิงก์แล้ว 500, รายงานเป็นตัวเลขตัวอย่าง)
| คงชื่อ route ไว้ให้ลิงก์/ไอคอนที่เคยบันทึกไว้พาไปหน้าที่ใช้ได้จริง
*/
Route::middleware(['auth'])->group(function () {
    Route::get('/app', fn () => redirect()->route('seller.pos.terminal'))->name('app');
    Route::get('/offline', fn () => redirect()->route('seller.pos.terminal'))->name('offline');
    Route::get('/reports', fn () => redirect()->route('seller.pos.analytics'))->name('reports');
    Route::get('/reports/today', fn () => redirect()->route('seller.pos.analytics'));
    Route::get('/inventory', fn () => redirect()->route('seller.products.index'))->name('inventory');
});
