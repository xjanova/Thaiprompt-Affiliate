<?php

/*
 * 🎓 หลังบ้านห้องเรียน (2026-10-13) — /admin/classroom
 *
 * ถูก require จากท้าย routes/admin.php (อยู่ใต้ auth + role:admin,super_admin, prefix admin, ชื่อ admin.)
 * ชื่อ route: admin.classroom.* · เมนูอยู่ที่ config/menus.php (id: classroom)
 *
 * (2026-12-20) ระบบหลักสูตรครบชุด: หลักสูตรทั่วไป · โมดูล · บทเรียน 3 ชนิด · ข้อแบบฝึกหัด · หมวด · ตราสัญลักษณ์ · ผู้เรียน · ใบประกาศ
 */

use App\Http\Controllers\Admin\Classroom\ClassroomBadgeController;
use App\Http\Controllers\Admin\Classroom\ClassroomCategoryController;
use App\Http\Controllers\Admin\Classroom\ClassroomLearnerController;
use App\Http\Controllers\Admin\Classroom\ClassroomModuleController;
use App\Http\Controllers\Admin\ClassroomAdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('classroom')->name('classroom.')->group(function () {
    Route::controller(ClassroomAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');

        // คอร์ส + บทเรียน (สร้าง/ลบได้เฉพาะหลักสูตรทั่วไป)
        Route::get('/courses/create', 'createCourse')->name('courses.create');
        Route::post('/courses', 'storeCourse')->name('courses.store');
        Route::get('/courses/{course}/edit', 'editCourse')->name('courses.edit');
        Route::put('/courses/{course}', 'updateCourse')->name('courses.update');
        Route::delete('/courses/{course}', 'destroyCourse')->name('courses.destroy');
        Route::post('/courses/{course}/lessons', 'storeLesson')->name('lessons.store');
        Route::put('/lessons/{lesson}', 'updateLesson')->name('lessons.update');
        Route::post('/lessons/{lesson}/toggle', 'toggleLesson')->name('lessons.toggle');
        Route::post('/lessons/{lesson}/move', 'moveLesson')->name('lessons.move');
        Route::delete('/lessons/{lesson}', 'destroyLesson')->name('lessons.destroy');

        // คลังข้อสอบ (ข้อสอบท้ายคอร์ส · ?lesson=ID = ข้อแบบฝึกหัดของบทนั้น)
        Route::get('/courses/{course}/questions', 'questions')->name('questions.index');
        Route::get('/courses/{course}/questions/create', 'createQuestion')->name('questions.create');
        Route::post('/courses/{course}/questions', 'storeQuestion')->name('questions.store');
        Route::get('/questions/{question}/edit', 'editQuestion')->name('questions.edit');
        Route::put('/questions/{question}', 'updateQuestion')->name('questions.update');
        Route::post('/questions/{question}/toggle', 'toggleQuestion')->name('questions.toggle');
        Route::delete('/questions/{question}', 'destroyQuestion')->name('questions.destroy');

        // สถิติ
        Route::get('/courses/{course}/stats', 'stats')->name('stats');
    });

    // โมดูล (บท) ในคอร์ส
    Route::controller(ClassroomModuleController::class)->group(function () {
        Route::post('/courses/{course}/modules', 'store')->name('modules.store');
        Route::put('/modules/{module}', 'update')->name('modules.update');
        Route::post('/modules/{module}/move', 'move')->name('modules.move');
        Route::delete('/modules/{module}', 'destroy')->name('modules.destroy');
    });

    // ผู้เรียนรายคอร์ส + ใบประกาศทั้งหมด
    Route::controller(ClassroomLearnerController::class)->group(function () {
        Route::get('/courses/{course}/learners', 'learners')->name('learners');
        Route::get('/certificates', 'certificates')->name('certificates.index');
    });

    // หมวดหลักสูตร
    Route::controller(ClassroomCategoryController::class)->group(function () {
        Route::get('/categories', 'index')->name('categories.index');
        Route::post('/categories', 'store')->name('categories.store');
        Route::put('/categories/{category}', 'update')->name('categories.update');
        Route::delete('/categories/{category}', 'destroy')->name('categories.destroy');
    });

    // ตราสัญลักษณ์
    Route::controller(ClassroomBadgeController::class)->group(function () {
        Route::get('/badges', 'index')->name('badges.index');
        Route::get('/badges/create', 'create')->name('badges.create');
        Route::post('/badges', 'store')->name('badges.store');
        Route::get('/badges/{badge}/edit', 'edit')->name('badges.edit');
        Route::put('/badges/{badge}', 'update')->name('badges.update');
        Route::post('/badges/{badge}/toggle', 'toggle')->name('badges.toggle');
        Route::delete('/badges/{badge}', 'destroy')->name('badges.destroy');
    });
});
