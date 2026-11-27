<?php

use App\Modules\Classbook\Http\Controllers\ActivityController;
use App\Modules\Classbook\Http\Controllers\AttachmentController;
use App\Modules\Classbook\Http\Controllers\ContextController;
use App\Modules\Classbook\Http\Controllers\CurriculumController;
use App\Modules\Classbook\Http\Controllers\NoteController;
use App\Modules\Classbook\Http\Controllers\ReportController;
use App\Modules\Classbook\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

$view = 'permission:classbook.view|classbook.record|classbook.manage';
$record = 'permission:classbook.record|classbook.manage';
$manage = 'permission:classbook.manage';

Route::middleware('auth:sanctum')->prefix('classbook')->group(function () use ($view, $record, $manage) {
    // زمینه کاربر و فهرست دانش‌آموزان کلاس
    Route::get('me', [ContextController::class, 'me'])->middleware($view);
    Route::get('classrooms/{classroomId}/students', [ContextController::class, 'roster'])->whereNumber('classroomId')->middleware($view);

    // جلسات
    Route::get('sessions', [SessionController::class, 'index'])->middleware($view);
    Route::get('sessions/{id}', [SessionController::class, 'show'])->whereNumber('id')->middleware($view);
    Route::middleware($record)->group(function () {
        Route::post('sessions', [SessionController::class, 'store']);
        Route::put('sessions/{id}', [SessionController::class, 'update'])->whereNumber('id');
        Route::delete('sessions/{id}', [SessionController::class, 'destroy'])->whereNumber('id');
    });

    // یادداشت دانش‌آموز
    Route::get('students/{studentId}/notes', [NoteController::class, 'index'])->whereNumber('studentId')->middleware($view);
    Route::middleware($record)->group(function () {
        Route::post('students/{studentId}/notes', [NoteController::class, 'store'])->whereNumber('studentId');
        Route::delete('students/{studentId}/notes/{noteId}', [NoteController::class, 'destroy'])->whereNumber('studentId')->whereNumber('noteId');
    });

    // فعالیت‌های گروهی و پروژه‌ها
    Route::get('activities', [ActivityController::class, 'index'])->middleware($view);
    Route::middleware($record)->group(function () {
        Route::post('activities', [ActivityController::class, 'store']);
        Route::put('activities/{id}', [ActivityController::class, 'update'])->whereNumber('id');
        Route::delete('activities/{id}', [ActivityController::class, 'destroy'])->whereNumber('id');
    });

    // پیوست‌ها
    Route::get('attachments', [AttachmentController::class, 'index'])->middleware($view);
    Route::get('attachments/{id}/download', [AttachmentController::class, 'download'])->whereNumber('id')->middleware($view);
    Route::middleware($record)->group(function () {
        Route::post('attachments', [AttachmentController::class, 'store']);
        Route::delete('attachments/{id}', [AttachmentController::class, 'destroy'])->whereNumber('id');
    });

    // برنامه درسی مصوب
    Route::get('curriculum', [CurriculumController::class, 'index'])->middleware($view);
    Route::middleware($manage)->group(function () {
        Route::post('curriculum', [CurriculumController::class, 'store']);
        Route::put('curriculum/{id}', [CurriculumController::class, 'update'])->whereNumber('id');
        Route::delete('curriculum/{id}', [CurriculumController::class, 'destroy'])->whereNumber('id');
    });

    // گزارش‌ها
    Route::get('reports/sessions', [ReportController::class, 'sessions'])->middleware($view);
    Route::get('reports/progress', [ReportController::class, 'progress'])->middleware($view);
});
