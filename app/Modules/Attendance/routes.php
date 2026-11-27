<?php

use App\Modules\Attendance\Http\Controllers\AbsenceRequestController;
use App\Modules\Attendance\Http\Controllers\AttachmentController;
use App\Modules\Attendance\Http\Controllers\ExtracurricularController;
use App\Modules\Attendance\Http\Controllers\HistoryController;
use App\Modules\Attendance\Http\Controllers\NotificationController;
use App\Modules\Attendance\Http\Controllers\ReportController;
use App\Modules\Attendance\Http\Controllers\StaffSheetController;
use App\Modules\Attendance\Http\Controllers\StudentSheetController;
use Illuminate\Support\Facades\Route;

$view = 'permission:attendance.view|attendance.record|attendance.manage';
$record = 'permission:attendance.record|attendance.manage';
$manage = 'permission:attendance.manage';

Route::middleware('auth:sanctum')->prefix('attendance')->group(function () use ($view, $record, $manage) {
    // دانش‌آموزان: برگه روزانه
    Route::get('students/classrooms', [StudentSheetController::class, 'classrooms'])->middleware($view);
    Route::get('students/sheet', [StudentSheetController::class, 'show'])->middleware($view);
    Route::put('students/sheet', [StudentSheetController::class, 'save'])->middleware($record);
    Route::get('students/{id}/history', [HistoryController::class, 'student'])->whereNumber('id')->middleware($view);

    // کارکنان (مدیریت)
    Route::get('staff/sheet', [StaffSheetController::class, 'show'])->middleware($manage);
    Route::put('staff/sheet', [StaffSheetController::class, 'save'])->middleware($manage);

    // درخواست موجه‌سازی غیبت
    Route::get('requests', [AbsenceRequestController::class, 'index'])->middleware($view);
    Route::post('requests', [AbsenceRequestController::class, 'store'])->middleware($record);
    Route::delete('requests/{id}', [AbsenceRequestController::class, 'destroy'])->whereNumber('id')->middleware($record);

    // مدارک
    Route::get('attachments', [AttachmentController::class, 'index'])->middleware($view);
    Route::get('attachments/{id}/download', [AttachmentController::class, 'download'])->whereNumber('id')->middleware($view);
    Route::post('attachments', [AttachmentController::class, 'store'])->middleware($record);
    Route::delete('attachments/{id}', [AttachmentController::class, 'destroy'])->whereNumber('id')->middleware($record);

    // گزارش‌ها و هشدارها
    Route::get('reports/students', [ReportController::class, 'students'])->middleware($view);
    Route::get('reports/classes', [ReportController::class, 'classes'])->middleware($view);
    Route::get('reports/periods', [ReportController::class, 'periods'])->middleware($view);
    Route::get('reports/staff', [ReportController::class, 'staff'])->middleware($manage);
    Route::get('alerts', [ReportController::class, 'alerts'])->middleware($view);

    // کلاس‌های فوق‌برنامه و عضویت
    Route::middleware($manage)->group(function () {
        Route::get('extracurricular', [ExtracurricularController::class, 'index']);
        Route::get('extracurricular/{classroomId}/members', [ExtracurricularController::class, 'members'])->whereNumber('classroomId');
        Route::put('extracurricular/{classroomId}/members', [ExtracurricularController::class, 'sync'])->whereNumber('classroomId');

        // اعلان‌های صف‌شده برای والدین
        Route::get('notifications', [NotificationController::class, 'index']);
    });
});
