<?php

/*
 * ห้องประชุมไทยพร้อม (2026-12-30) — ถูก require จาก routes/web.php (มี middleware 'web' แล้ว)
 *   /meeting            ห้องของฉัน + สร้างห้อง (ผู้ดูแลระบบสูงสุด CEO ผู้จัดการเขต)
 *   /meeting/{code}     ลิงก์เชิญ = หน้าห้อง (สมาชิกที่ล็อกอินแล้ว)
 */

use App\Http\Controllers\Meeting\MeetingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('meeting')->name('meeting.')->controller(MeetingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:20,1,meeting-create')->name('store');

    Route::prefix('{room}')->where(['room' => '[a-z0-9]{6,16}'])->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/join', 'join')->middleware('throttle:60,1,meeting-join')->name('join');
        Route::post('/hand', 'hand')->middleware('throttle:30,1,meeting-hand')->name('hand');
        Route::get('/slides', 'slides')->name('slides');

        Route::middleware('throttle:240,1,meeting-host')->group(function () {
            Route::get('/waiting', 'waiting')->name('waiting');
            Route::post('/update', 'update')->name('update');
            Route::post('/record', 'record')->name('record');
            Route::post('/admit', 'admit')->name('admit');
            Route::post('/mute-all', 'muteAll')->name('mute-all');
            Route::post('/person/{participant}', 'person')->whereNumber('participant')->name('person');
            Route::post('/slides', 'uploadSlides')->name('slides.upload');
            Route::post('/end', 'end')->name('end');
        });
    });
});
