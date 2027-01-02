<?php

/*
 * ห้องประชุมไทยพร้อม (2026-12-30) — ถูก require จาก routes/web.php (มี middleware 'web' แล้ว)
 *   /meeting            ห้องของฉัน + สร้างห้อง (ผู้ดูแลระบบสูงสุด CEO ผู้จัดการเขต)
 *   /meeting/{code}     ลิงก์เชิญ = หน้าห้อง (สมาชิกที่ล็อกอินแล้ว)
 */

use App\Http\Controllers\Meeting\MeetingActivityController;
use App\Http\Controllers\Meeting\MeetingCalendarController;
use App\Http\Controllers\Meeting\MeetingClipController;
use App\Http\Controllers\Meeting\MeetingControlController;
use App\Http\Controllers\Meeting\MeetingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('meeting')->name('meeting.')->controller(MeetingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:20,1,meeting-create')->name('store');
    Route::get('/calendar', [MeetingCalendarController::class, 'calendar'])->name('calendar');
    Route::prefix('control')->middleware('throttle:60,1,meeting-control')->controller(MeetingControlController::class)->group(function () {
        Route::get('/', 'index')->name('control');
        Route::get('/status', 'status')->name('control.status');
        Route::post('/settings', 'settings')->name('control.settings');
        Route::post('/rooms/{room}', 'manage')->name('control.manage');
    });

    Route::prefix('{room}')->where(['room' => '[a-z0-9]{6,16}'])->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/join', 'join')->middleware('throttle:60,1,meeting-join')->name('join');
        Route::post('/connected', 'connected')->middleware('throttle:60,1,meeting-connected')->name('connected');
        Route::post('/hand', 'hand')->middleware('throttle:30,1,meeting-hand')->name('hand');
        Route::post('/vote', [MeetingActivityController::class, 'vote'])->middleware('throttle:40,1,meeting-vote')->name('vote');
        Route::post('/remind', [MeetingActivityController::class, 'remind'])->middleware('throttle:10,1,meeting-remind')->name('remind');
        Route::get('/slides', 'slides')->name('slides');
        Route::get('/attendance', 'attendance')->middleware('throttle:30,1,meeting-attendance')->name('attendance');
        Route::get('/team', [MeetingCalendarController::class, 'teamList'])->middleware('throttle:60,1,meeting-team')->name('team');
        Route::post('/invite', [MeetingCalendarController::class, 'invite'])->middleware('throttle:5,1,meeting-invite')->name('invite');

        Route::middleware('throttle:240,1,meeting-host')->group(function () {
            Route::get('/waiting', 'waiting')->name('waiting');
            Route::post('/quality', 'quality')->name('quality');
            Route::post('/update', 'update')->name('update');
            Route::post('/record', 'record')->name('record');
            Route::post('/admit', 'admit')->name('admit');
            Route::post('/mute-all', 'muteAll')->name('mute-all');
            Route::post('/person/{participant}', 'person')->whereNumber('participant')->name('person');
            Route::post('/slides', 'uploadSlides')->name('slides.upload');
            Route::get('/clips', [MeetingClipController::class, 'index'])->name('clips');
            Route::post('/clip', [MeetingClipController::class, 'command'])->name('clip');
            Route::post('/activity', [MeetingActivityController::class, 'command'])->name('activity');
            Route::post('/end', 'end')->name('end');
        });
    });
});
