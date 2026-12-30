<?php

/*
 * 💬📞 เส้นทาง JSON ของแชท/โทรระหว่างออเดอร์ (2026-12-20) — ใช้ร่วมกัน 2 ที่:
 *   - routes/api_v1/order_chat.php  → /api/v1/order-chat/*  (แอป · Sanctum)
 *   - routes/order_chat_web.php     → /order-chat/*         (หน้าเว็บ · session + CSRF)
 *
 * {type} = shop | fresh-market | service · throttle ทุกเส้นมี prefix ของตัวเอง
 * (ความถี่ส่งข้อความ/โทรจริงคุมใน OrderChatService — throttle ตรงนี้เป็นเพดานกันยิงรัว)
 * สายสอบถามร้าน (ยังไม่มีออเดอร์) เริ่มที่ /shop-calls/{shopType}/{shop} แล้วใช้เส้น /calls/{call} ร่วมกัน
 * โพลห้อง 3 วิ + โพลสาย 1.5 วิ ⇒ เพดาน 120/นาที ต่อเส้น
 */

use App\Http\Controllers\OrderChat\OrderChatController;
use App\Http\Controllers\OrderChat\ShopCallController;
use Illuminate\Support\Facades\Route;

Route::controller(OrderChatController::class)->group(function () {
    // ---- สาย (ไม่ผูกกับ {type}) ----
    Route::get('/calls/incoming', 'incoming')->middleware('throttle:60,1,order-chat-incoming')->name('calls.incoming');
    Route::get('/calls/{call}/ice-servers', 'callIceServers')->whereNumber('call')->middleware('throttle:20,1,order-chat-ice')->name('calls.ice-servers');
    Route::get('/calls/{call}', 'showCall')->whereNumber('call')->middleware('throttle:120,1,order-chat-call-poll')->name('calls.show');
    Route::post('/calls/{call}/accept', 'accept')->whereNumber('call')->middleware('throttle:20,1,order-chat-call-act')->name('calls.accept');
    Route::post('/calls/{call}/decline', 'decline')->whereNumber('call')->middleware('throttle:20,1,order-chat-call-act')->name('calls.decline');
    Route::post('/calls/{call}/hangup', 'hangup')->whereNumber('call')->middleware('throttle:30,1,order-chat-call-act')->name('calls.hangup');
    Route::post('/calls/{call}/candidates', 'candidates')->whereNumber('call')->middleware('throttle:90,1,order-chat-call-ice')->name('calls.candidates');
    Route::get('/report-categories', 'reportCategories')->middleware('throttle:30,1,order-chat-read')->name('report-categories');

    // ---- ห้องของออเดอร์ ----
    Route::prefix('{type}/{order}')
        ->where(['type' => 'shop|fresh-market|service', 'order' => '[0-9]+'])
        ->group(function () {
            Route::get('/', 'show')->middleware('throttle:60,1,order-chat-read')->name('show');
            Route::get('/badge', 'badge')->middleware('throttle:60,1,order-chat-badge')->name('badge');
            Route::get('/messages', 'older')->middleware('throttle:60,1,order-chat-read')->name('messages.older');
            Route::get('/poll', 'poll')->middleware('throttle:120,1,order-chat-poll')->name('poll');
            Route::post('/messages', 'send')->middleware('throttle:40,1,order-chat-send')->name('messages.send');
            Route::post('/read', 'read')->middleware('throttle:60,1,order-chat-read-mark')->name('read');
            Route::post('/messages/{message}/report', 'report')->whereNumber('message')->middleware('throttle:10,1,order-chat-report')->name('messages.report');
            Route::get('/ice-servers', 'iceServers')->middleware('throttle:20,1,order-chat-ice')->name('ice-servers');
            Route::post('/calls', 'startCall')->middleware('throttle:10,1,order-chat-call-start')->name('calls.start');
        });
});

// ---- 📞 ลูกค้าโทรสอบถามร้านตอนร้านเปิด (2026-12-30) ----
Route::controller(ShopCallController::class)->prefix('shop-calls')->name('shop-calls.')->group(function () {
    Route::get('/listen', 'listen')->middleware('throttle:60,1,shop-call-listen')->name('listen');
    Route::get('/recent', 'recent')->middleware('throttle:30,1,shop-call-recent')->name('recent');
    Route::post('/calls/{call}/block', 'block')->whereNumber('call')->middleware('throttle:20,1,shop-call-block')->name('block');

    Route::prefix('{shopType}/{shop}')
        ->where(['shopType' => 'fresh-market|store', 'shop' => '[0-9]+'])
        ->group(function () {
            Route::get('/', 'status')->middleware('throttle:60,1,shop-call-status')->name('status');
            Route::get('/ice-servers', 'iceServers')->middleware('throttle:20,1,shop-call-ice')->name('ice-servers');
            Route::post('/calls', 'start')->middleware('throttle:10,1,shop-call-start')->name('start');
        });
});
