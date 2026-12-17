<?php

/*
 * 🔴 ไลฟ์สดขายของ (2026-12-17)
 *
 * ถูก require จาก routes/api.php ภายในกลุ่ม prefix v1 + auth:sanctum
 * ผู้ขาย: /api/v1/seller/live/* (ผ่าน SellerPanelGate ใน controller) · คนดู: /api/v1/live/*
 * หน้าดูถามสถานะทุก 2–3 วินาที → throttle ของ state เผื่อ 60 ครั้ง/นาที · throttle ทุกเส้นมี prefix ของตัวเอง
 * สั่งซื้อใช้ตะกร้าเดิม (POST /cart/items → POST /cart/checkout) ราคาไลฟ์คิดที่เซิร์ฟเวอร์
 */

use App\Http\Controllers\Api\V1\LiveApiController;
use App\Http\Controllers\Api\V1\SellerLiveApiController;
use Illuminate\Support\Facades\Route;

// ===== ผู้ขาย =====
Route::prefix('seller/live')->name('api.v1.seller.live.')->controller(SellerLiveApiController::class)->group(function () {
    Route::get('/', 'index')->middleware('throttle:60,1,api-seller-live-read')->name('index');
    Route::post('/', 'store')->middleware('throttle:20,1,api-seller-live-write')->name('store');

    // ส่งต่อไปแพลตฟอร์มอื่น (ต้องอยู่ก่อนเส้น /{id})
    Route::get('/restream', 'restream')->middleware('throttle:60,1,api-seller-live-read')->name('restream');
    Route::post('/restream/destinations', 'saveDestination')->middleware('throttle:20,1,api-seller-live-dest')->name('restream.destinations.store');
    Route::put('/restream/destinations/{destinationId}', 'saveDestination')->whereNumber('destinationId')
        ->middleware('throttle:20,1,api-seller-live-dest')->name('restream.destinations.update');
    Route::delete('/restream/destinations/{destinationId}', 'deleteDestination')->whereNumber('destinationId')
        ->middleware('throttle:20,1,api-seller-live-dest')->name('restream.destinations.destroy');
    Route::post('/restream/pass', 'buyPass')->middleware('throttle:5,1,api-seller-live-pass')->name('restream.pass');
    Route::delete('/bans/{userId}', 'unban')->whereNumber('userId')->middleware('throttle:30,1,api-seller-live-moderate')->name('bans.destroy');

    Route::prefix('{id}')->whereNumber('id')->group(function () {
        // หน้าควบคุมถามซ้ำระหว่างไลฟ์ (ทุก ~3 วินาที)
        Route::get('/', 'show')->middleware('throttle:60,1,api-seller-live-show')->name('show');
        Route::put('/', 'update')->middleware('throttle:20,1,api-seller-live-write')->name('update');
        Route::post('/products', 'saveProduct')->middleware('throttle:60,1,api-seller-live-products')->name('products.save');
        Route::delete('/products/{productId}', 'removeProduct')->whereNumber('productId')
            ->middleware('throttle:60,1,api-seller-live-products')->name('products.destroy');
        Route::post('/pin', 'pin')->middleware('throttle:60,1,api-seller-live-pin')->name('pin');
        Route::post('/prepare', 'prepare')->middleware('throttle:10,1,api-seller-live-prepare')->name('prepare');
        Route::post('/start', 'start')->middleware('throttle:10,1,api-seller-live-start')->name('start');
        Route::post('/end', 'end')->middleware('throttle:10,1,api-seller-live-end')->name('end');
        Route::post('/comments/{commentId}/hide', 'hideComment')->whereNumber('commentId')
            ->middleware('throttle:60,1,api-seller-live-moderate')->name('comments.hide');
        Route::post('/bans', 'ban')->middleware('throttle:30,1,api-seller-live-moderate')->name('bans.store');
        Route::post('/outputs', 'addOutput')->middleware('throttle:10,1,api-seller-live-outputs')->name('outputs.store');
        Route::post('/outputs/{outputId}/stop', 'stopOutput')->whereNumber('outputId')
            ->middleware('throttle:20,1,api-seller-live-outputs')->name('outputs.stop');
    });
});

// ===== คนดู =====
Route::prefix('live')->name('api.v1.live.')->controller(LiveApiController::class)->group(function () {
    Route::get('/', 'index')->middleware('throttle:60,1,api-live-list')->name('index');
    Route::post('/stores/{storeId}/notify', 'notify')->whereNumber('storeId')->middleware('throttle:20,1,api-live-notify')->name('notify');

    Route::prefix('{id}')->whereNumber('id')->group(function () {
        Route::get('/', 'show')->middleware('throttle:30,1,api-live-show')->name('show');
        Route::get('/state', 'state')->middleware('throttle:60,1,api-live-state')->name('state');
        // ความถี่คอมเมนต์จริงคุมใน LiveCommentService (ตามค่าที่แอดมินตั้ง) — ตัวนี้เป็นเพดานกันยิงรัว
        Route::post('/comments', 'comment')->middleware('throttle:40,1,api-live-comment')->name('comments.store');
        Route::post('/like', 'like')->middleware('throttle:60,1,api-live-like')->name('like');
    });
});
