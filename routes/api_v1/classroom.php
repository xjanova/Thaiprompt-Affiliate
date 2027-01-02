<?php

/*
 * 🎓 ห้องเรียน (2026-10-13) — อบรมผู้ขาย / ไรเดอร์ / ผู้ซื้อ (ไม่บังคับ) → ป้าย "ผ่านการอบรม"
 *
 * ถูก require จาก routes/api.php ภายในกลุ่ม prefix v1 + auth:sanctum
 * ชื่อ route ขึ้นต้นด้วย api.v1.classroom. · throttle ทุกเส้นมี prefix ของตัวเอง
 * heartbeat ส่งทุก 10 วิ (6 ครั้ง/นาที) → เผื่อ 2 บทเปิดพร้อมกัน + หยุด/เล่นต่อ = 30 ครั้ง/นาที
 */

use App\Http\Controllers\Api\V1\ClassroomApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('classroom')->name('api.v1.classroom.')->controller(ClassroomApiController::class)->group(function () {
    // 🎒 (2026-12-28) เข้าห้องเรียนเศรษฐีครั้งแรก
    Route::get('/start', 'start')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('start.show');

    Route::post('/start', 'markStarted')
        ->middleware('throttle:20,1,api-classroom-start')
        ->name('start.store');

    Route::get('/courses', 'courses')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('courses.index');

    Route::get('/courses/{id}', 'course')
        ->whereNumber('id')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('courses.show');

    Route::post('/lessons/{id}/progress', 'progress')
        ->whereNumber('id')
        ->middleware('throttle:30,1,api-classroom-progress')
        ->name('lessons.progress');

    Route::post('/courses/{id}/quiz/start', 'startQuiz')
        ->whereNumber('id')
        ->middleware('throttle:10,1,api-classroom-quiz-start')
        ->name('quiz.start');

    // 📖 (2026-12-19) คู่มือทีละขั้นจากหน้าจอจริง (อ่านอย่างเดียว ไม่ผูกการสอบ)
    Route::get('/guides', 'guides')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('guides.index');

    Route::get('/guides/{slug}', 'guide')
        ->where('slug', '[a-z0-9-]+')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('guides.show');

    // ชั้นเรียน: ระดับ → กลุ่มอาชีพ → หลักสูตร (หน้าเว็บกับแอปใช้ข้อมูลชุดเดียวกัน)
    Route::get('/shelves', 'shelves')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('shelves');

    // 📚 (2026-12-20) หลักสูตรครบชุด: แคตตาล็อก / ลงทะเบียน / บทความ / แบบฝึกหัด / ตรา / ใบประกาศ
    Route::get('/catalog', 'catalog')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('catalog');

    Route::get('/my', 'my')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('my');

    Route::post('/courses/{id}/enroll', 'enroll')
        ->whereNumber('id')
        ->middleware('throttle:20,1,api-classroom-enroll')
        ->name('courses.enroll');

    Route::get('/lessons/{id}', 'lesson')
        ->whereNumber('id')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('lessons.show');

    Route::post('/lessons/{id}/complete', 'completeLesson')
        ->whereNumber('id')
        ->middleware('throttle:20,1,api-classroom-complete')
        ->name('lessons.complete');

    Route::post('/lessons/{id}/exercise', 'exercise')
        ->whereNumber('id')
        ->middleware('throttle:20,1,api-classroom-exercise')
        ->name('lessons.exercise');

    Route::get('/achievements', 'achievements')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('achievements');

    Route::get('/certificates', 'certificates')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('certificates.index');

    Route::get('/certificates/{code}', 'certificate')
        ->where('code', '[A-Za-z0-9-]{4,20}')
        ->middleware('throttle:60,1,api-classroom-read')
        ->name('certificates.show');

    // ✍️ (2027-01-01) ผู้เรียนตั้งชื่อบนใบประกาศเอง
    Route::post('/certificate-name', 'certificateName')
        ->middleware('throttle:10,1,api-classroom-certificate-name')
        ->name('certificate-name');

    Route::post('/attempts/{id}/submit', 'submit')
        ->whereNumber('id')
        ->middleware('throttle:10,1,api-classroom-quiz-submit')
        ->name('attempts.submit');
});
