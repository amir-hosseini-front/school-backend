<?php

use App\Modules\Homework\Http\Controllers\FileController;
use App\Modules\Homework\Http\Controllers\HomeworkController;
use App\Modules\Homework\Http\Controllers\ReportController;
use App\Modules\Homework\Http\Controllers\StudentHomeworkController;
use Illuminate\Support\Facades\Route;

$view = 'permission:homework.view|homework.record|homework.manage';
$record = 'permission:homework.record|homework.manage';
$submit = 'permission:homework.submit';

Route::middleware('auth:sanctum')->prefix('homework')->group(function () use ($view, $record, $submit) {
    // --- پنل دانش‌آموز ---
    Route::middleware($submit)->prefix('my')->group(function () {
        Route::get('/', [StudentHomeworkController::class, 'index']);
        Route::get('{id}', [StudentHomeworkController::class, 'show'])->whereNumber('id');
        Route::post('{id}/submit', [StudentHomeworkController::class, 'submit'])->whereNumber('id');
        Route::post('{id}/files', [FileController::class, 'storeForSubmission'])->whereNumber('id');
    });

    // --- معلم / مدیر ---
    Route::get('meta', [HomeworkController::class, 'meta'])->middleware($view);
    Route::get('classrooms/{classroomId}/students', [HomeworkController::class, 'roster'])->whereNumber('classroomId')->middleware($view);
    Route::get('reports/completion', [ReportController::class, 'completion'])->middleware($view);
    Route::get('submissions/{id}/files', [HomeworkController::class, 'submissionFiles'])->whereNumber('id')->middleware($view);

    Route::get('/', [HomeworkController::class, 'index'])->middleware($view);
    Route::get('{id}', [HomeworkController::class, 'show'])->whereNumber('id')->middleware($view);
    Route::get('{id}/similarity', [HomeworkController::class, 'similarity'])->whereNumber('id')->middleware($view);

    Route::middleware($record)->group(function () {
        Route::post('/', [HomeworkController::class, 'store']);
        Route::put('{id}', [HomeworkController::class, 'update'])->whereNumber('id');
        Route::delete('{id}', [HomeworkController::class, 'destroy'])->whereNumber('id');
        Route::post('{id}/extensions', [HomeworkController::class, 'extend'])->whereNumber('id');
        Route::post('{id}/files', [FileController::class, 'storeForHomework'])->whereNumber('id');
        Route::put('submissions/{id}', [HomeworkController::class, 'grade'])->whereNumber('id');
    });

    // دانلود/حذف فایل: دسترسی در کنترلر بر اساس مالک فایل بررسی می‌شود
    Route::get('files/{id}/download', [FileController::class, 'download'])->whereNumber('id');
    Route::delete('files/{id}', [FileController::class, 'destroy'])->whereNumber('id');
});
