<?php

use App\Http\Controllers\Api\V1\ZoneMapApiController;
use Illuminate\Support\Facades\Route;

// 🗺️ แผนที่เขตผู้จัดการในแอป (2026-12-22) — ใช้ ZoneMapService ตัวเดียวกับหน้าเว็บ /user/zone-map
//    (ไฟล์นี้ถูก require ในกลุ่ม auth:sanctum ของ routes/api.php)
Route::prefix('zone-map')->name('api.v1.zone-map.')->controller(ZoneMapApiController::class)->group(function () {
    Route::get('/', 'data')->middleware('throttle:60,1,api-zone-map-data')->name('data');
    // 📍 ผู้จัดการเขตใกล้คุณ (2026-12-25) — คนที่จองเขตไม่ได้เห็นเฉพาะเขตรอบตัว ร้องเรียนได้ (เพดานเท่าหน้าเว็บ)
    Route::post('/nearby', 'nearby')->middleware('throttle:30,1,api-zone-nearby')->name('nearby');
    Route::post('/complaints', 'complain')->middleware('throttle:5,1,api-zone-complaint')->name('complaints');
    Route::post('/profile', 'saveProfile')->middleware('throttle:20,1,api-zone-map-profile')->name('profile');
    Route::post('/claims', 'claim')->middleware('throttle:30,1,api-zone-map-claim')->name('claim');
    Route::delete('/claims', 'release')->middleware('throttle:30,1,api-zone-map-release')->name('release');
    Route::post('/office', 'saveOffice')->middleware('throttle:20,1,api-zone-map-office')->name('office');
    Route::delete('/office', 'removeOffice')->middleware('throttle:20,1,api-zone-map-office-remove')->name('office.remove');
    Route::get('/chat', 'threads')->middleware('throttle:60,1,api-zone-map-threads')->name('chat.threads');
    Route::get('/chat/{user}', 'messages')->whereNumber('user')->middleware('throttle:90,1,api-zone-map-messages')->name('chat.messages');
    Route::post('/chat/{user}', 'send')->whereNumber('user')->middleware('throttle:30,1,api-zone-map-send')->name('chat.send');
});
