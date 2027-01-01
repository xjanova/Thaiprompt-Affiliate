<?php

/*
 * 🎓 ห้องเรียนบนเว็บ (2026-10-13) — /user/classroom
 *
 * ถูก require จากท้าย routes/user.php (อยู่ใต้ auth + role สมาชิก, prefix user, ชื่อ user.)
 * ชื่อ route: user.classroom.* · ใช้ service ชุดเดียวกับ API แอป (/api/v1/classroom/*)
 *
 * (2026-12-20) หลักสูตรครบชุด: ลงทะเบียน · บทความ/แบบฝึกหัด · คอร์สของฉัน · ความสำเร็จ (XP/ตรา) · ใบประกาศ
 *   หน้าตรวจสอบใบประกาศสาธารณะอยู่ที่ routes/web.php (classroom.verify — ไม่ต้องล็อกอิน)
 */

use App\Http\Controllers\User\ClassroomController;
use Illuminate\Support\Facades\Route;

Route::prefix('classroom')->name('classroom.')->controller(ClassroomController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/my', 'my')->name('my');
    Route::get('/achievements', 'achievements')->name('achievements');
    Route::get('/certificates', 'certificates')->name('certificates');
    Route::get('/certificates/{code}', 'certificate')->where('code', '[A-Za-z0-9-]{4,20}')->name('certificate');
    Route::post('/certificate-name', 'certificateName')
        ->middleware('throttle:10,1,web-classroom-certificate-name')
        ->name('certificate-name');
    Route::get('/courses/{course}', 'course')->whereNumber('course')->name('course');
    Route::post('/courses/{course}/enroll', 'enroll')
        ->whereNumber('course')
        ->middleware('throttle:20,1,web-classroom-enroll')
        ->name('enroll');
    Route::get('/lessons/{lesson}', 'lesson')->whereNumber('lesson')->name('lesson');
    Route::post('/lessons/{lesson}/progress', 'progress')
        ->whereNumber('lesson')
        ->middleware('throttle:30,1,api-classroom-progress')
        ->name('lesson.progress');
    Route::post('/lessons/{lesson}/complete', 'completeLesson')
        ->whereNumber('lesson')
        ->middleware('throttle:20,1,web-classroom-lesson-complete')
        ->name('lesson.complete');
    Route::post('/lessons/{lesson}/exercise', 'exercise')
        ->whereNumber('lesson')
        ->middleware('throttle:20,1,web-classroom-exercise')
        ->name('lesson.exercise');
    Route::post('/courses/{course}/quiz/start', 'startQuiz')
        ->whereNumber('course')
        ->middleware('throttle:10,1,web-classroom-quiz-start')
        ->name('quiz.start');
    Route::get('/attempts/{attempt}', 'attempt')->whereNumber('attempt')->name('attempt');
    Route::post('/attempts/{attempt}/submit', 'submit')
        ->whereNumber('attempt')
        ->middleware('throttle:10,1,web-classroom-quiz-submit')
        ->name('attempt.submit');
    Route::get('/attempts/{attempt}/result', 'result')->whereNumber('attempt')->name('result');

    // 📖 (2026-12-19) คู่มือใช้งานทีละขั้นจากหน้าจอจริง (resources/classroom-guides/{guide}.json)
    Route::get('/guides/{guide}', 'guide')->where('guide', '[a-z0-9-]+')->name('guide');
});
