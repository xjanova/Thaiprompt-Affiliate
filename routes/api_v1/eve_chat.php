<?php

use App\Http\Controllers\Api\V1\EveChatApiController;
use App\Http\Middleware\EveAppRequest;
use Illuminate\Support\Facades\Route;

// 🌸 คุยกับน้อง Eve ในแอป (2026-12-26) — ใช้ EveAssistantController ตัวเดียวกับเว็บ เพดานเท่ากัน
//    public (ผู้เยี่ยมชมคุยได้เหมือนเว็บ) · มี token = รู้ว่าเป็นใครและจำบทสนทนาให้
Route::prefix('eve')->name('api.v1.eve.')->middleware(EveAppRequest::class)->controller(EveChatApiController::class)->group(function () {
    Route::get('/status', 'status')->middleware('throttle:60,1,api-eve-status')->name('status');
    Route::post('/chat', 'chat')->middleware('throttle:30,1,api-eve-chat')->name('chat');
    Route::post('/photo', 'photo')->middleware('throttle:8,1,api-eve-photo')->name('photo');
    Route::post('/voice', 'voice')->middleware('throttle:15,1,api-eve-voice')->name('voice');
    Route::get('/memory', 'memory')->middleware('throttle:30,1,api-eve-memory')->name('memory');
    Route::delete('/memory', 'forgetMemory')->middleware('throttle:10,1,api-eve-forget')->name('memory.forget');
    // 🚩 รายงานคำตอบที่ไม่เหมาะสม (Google Play บังคับให้มีในแอปที่มี AI ตอบ)
    Route::post('/report', 'report')->middleware('throttle:5,1,api-eve-report')->name('report');
});
