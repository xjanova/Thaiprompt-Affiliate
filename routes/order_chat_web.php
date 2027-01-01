<?php

/*
 * 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (2026-12-20) — ฝั่งเว็บ
 *
 * ถูก require จาก routes/web.php (มี middleware 'web' แล้ว)
 *   /order-chat/call-engine          หน้าเครื่องโทร (ไม่มีข้อมูล · แอปเปิดใน WebView แล้วคุมผ่าน postMessage)
 *   /order-chat/media/{message}      เปิดรูป/เสียงที่เก็บในเครื่อง (ลิงก์ลงชื่อ อายุสั้น — ไม่ต้องล็อกอิน)
 *   /order-chat/{type}/{order}/open  ลิงก์จากการแจ้งเตือน → เด้งไปหน้าออเดอร์ตามบทบาท แล้วเปิดแชท
 *   /order-chat/shop-calls/*         ลูกค้าโทรสอบถามร้านตอนร้านเปิด (2026-12-30)
 *   /order-chat/*                    JSON เดียวกับแอป (session + CSRF)
 *   /admin/order-chat/*              ตั้งค่า + ดูห้องแชทของออเดอร์ (แอดมิน)
 *   /admin/calls/*                   สถิติ สายสด และประวัติการโทร (แอดมิน)
 */

use App\Http\Controllers\Admin\CallAdminController;
use App\Http\Controllers\Admin\CallRecordingAdminController;
use App\Http\Controllers\Admin\OrderChatAdminController;
use App\Http\Controllers\OrderChat\OrderChatPageController;
use App\Http\Controllers\OrderChat\ShopCallController;
use Illuminate\Support\Facades\Route;

Route::prefix('order-chat')->name('order-chat.')->group(function () {
    Route::get('/call-engine', [OrderChatPageController::class, 'callEngine'])->name('call-engine');

    Route::get('/media/{message}', [OrderChatPageController::class, 'media'])
        ->whereNumber('message')
        ->middleware(['signed', 'throttle:120,1,order-chat-media'])
        ->name('media');

    Route::middleware('auth')->group(function () {
        Route::get('/{type}/{order}/open', [OrderChatPageController::class, 'open'])
            ->where(['type' => 'shop|fresh-market|service', 'order' => '[0-9]+'])
            ->name('open');

        // ปุ่ม "โทรหาร้าน" ของคนที่ยังไม่ล็อกอิน → ล็อกอินแล้วกลับไปหน้าร้านเดิม
        Route::get('/shop-calls/{shopType}/{shop}/continue', [ShopCallController::class, 'continueToShop'])
            ->where(['shopType' => 'fresh-market|store', 'shop' => '[0-9]+'])
            ->name('shop-calls.continue');

        require __DIR__.'/order_chat_endpoints.php';
    });
});

Route::middleware(['auth', 'role:admin,super_admin'])->prefix('admin/order-chat')->name('admin.order-chat.')->group(function () {
    Route::get('/settings', [OrderChatAdminController::class, 'settings'])->name('settings');
    Route::post('/settings', [OrderChatAdminController::class, 'saveSettings'])->name('settings.save');
    Route::get('/recordings', [CallRecordingAdminController::class, 'index'])->name('recordings');
    Route::get('/recordings/{recording}/audio', [CallRecordingAdminController::class, 'audio'])->whereNumber('recording')->name('recordings.audio');
    Route::get('/{type}/{order}', [OrderChatAdminController::class, 'thread'])
        ->where(['type' => 'shop|fresh-market|service', 'order' => '[0-9]+'])
        ->name('thread');
});

Route::middleware(['auth', 'role:admin,super_admin'])->prefix('admin/calls')->name('admin.calls.')->controller(CallAdminController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/live', 'live')->middleware('throttle:60,1,admin-calls-live')->name('live');
    Route::get('/history', 'history')->name('history');
    Route::post('/{call}/end', 'end')->whereNumber('call')->middleware('throttle:30,1,admin-calls-end')->name('end');
});
