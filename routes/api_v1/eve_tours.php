<?php

use Illuminate\Support\Facades\Route;

// 🎓 บทสอนการใช้งานของน้อง Eve (2026-12-20) — ข้อความชุดเดียวกับเว็บ ให้แอปสอนแบบสปอตไลต์ได้
//    public (ไม่ต้องล็อกอิน) เพราะหน้าสมัครสมาชิกในแอปก็ต้องสอนได้ · ไม่มีข้อมูลส่วนตัว
Route::get('/eve/tours', [\App\Http\Controllers\Api\V1\EveTourApiController::class, 'index'])
    ->middleware('throttle:60,1,api-eve-tours')
    ->name('api.v1.eve.tours');
