<?php

use App\Modules\Timetable\Http\Controllers\ChangeController;
use App\Modules\Timetable\Http\Controllers\EventController;
use App\Modules\Timetable\Http\Controllers\HolidayController;
use App\Modules\Timetable\Http\Controllers\PeriodController;
use App\Modules\Timetable\Http\Controllers\ScheduleController;
use App\Modules\Timetable\Http\Controllers\StudyController;
use Illuminate\Support\Facades\Route;

$view = 'permission:timetable.view|timetable.manage';
$any = 'permission:timetable.view|timetable.manage|timetable.own';
$manage = 'permission:timetable.manage';

Route::middleware('auth:sanctum')->prefix('timetable')->group(function () use ($view, $any, $manage) {
    // ---------- برنامه شخصی (دانش‌آموز / معلم) ----------
    Route::get('my', [ScheduleController::class, 'my'])->middleware('permission:timetable.own|timetable.view|timetable.manage');

    // ---------- برنامه مطالعه فردی (دانش‌آموز) ----------
    Route::middleware('permission:timetable.study')->prefix('study')->group(function () {
        Route::get('suggestions', [StudyController::class, 'suggestions']);
        Route::get('/', [StudyController::class, 'index']);
        Route::post('/', [StudyController::class, 'store']);
        Route::put('{id}', [StudyController::class, 'update'])->whereNumber('id');
        Route::delete('{id}', [StudyController::class, 'destroy'])->whereNumber('id');
    });

    // ---------- مشاهده (مدیر و معلم) ----------
    Route::middleware($view)->group(function () {
        Route::get('meta', [ScheduleController::class, 'meta']);
        Route::get('view', [ScheduleController::class, 'view']);
        Route::get('classrooms/{id}', [ScheduleController::class, 'classroom'])->whereNumber('id');
        Route::get('staff/{id}', [ScheduleController::class, 'staff'])->whereNumber('id');
        Route::get('changes', [ChangeController::class, 'index']);
        Route::get('events', [EventController::class, 'index']);
    });

    Route::get('periods', [PeriodController::class, 'index'])->middleware($any);
    Route::get('holidays', [HolidayController::class, 'index'])->middleware($any);

    // ---------- ویرایش (مدیر / معاون) ----------
    Route::middleware($manage)->group(function () {
        Route::post('periods', [PeriodController::class, 'store']);
        Route::put('periods/{id}', [PeriodController::class, 'update'])->whereNumber('id');
        Route::delete('periods/{id}', [PeriodController::class, 'destroy'])->whereNumber('id');

        Route::post('slots', [ScheduleController::class, 'storeSlot']);
        Route::put('slots/{id}', [ScheduleController::class, 'updateSlot'])->whereNumber('id');
        Route::delete('slots/{id}', [ScheduleController::class, 'destroySlot'])->whereNumber('id');
        Route::post('classrooms/{id}/copy', [ScheduleController::class, 'copyClassroom'])->whereNumber('id');

        Route::post('changes', [ChangeController::class, 'store']);
        Route::put('changes/{id}', [ChangeController::class, 'update'])->whereNumber('id');
        Route::delete('changes/{id}', [ChangeController::class, 'destroy'])->whereNumber('id');

        Route::post('holidays', [HolidayController::class, 'store']);
        Route::post('holidays/bulk', [HolidayController::class, 'bulk']);
        Route::delete('holidays/{id}', [HolidayController::class, 'destroy'])->whereNumber('id');

        Route::post('events', [EventController::class, 'store']);
        Route::put('events/{id}', [EventController::class, 'update'])->whereNumber('id');
        Route::delete('events/{id}', [EventController::class, 'destroy'])->whereNumber('id');
    });
});
