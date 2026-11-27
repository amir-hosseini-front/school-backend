<?php

use App\Modules\Staff\Http\Controllers\MeetingController;
use App\Modules\Staff\Http\Controllers\StaffChildController;
use App\Modules\Staff\Http\Controllers\StaffController;
use App\Modules\Staff\Http\Controllers\StaffEvaluationController;
use App\Modules\Staff\Http\Controllers\StaffLeaveController;
use App\Modules\Staff\Http\Controllers\SubstitutionController;
use App\Modules\Staff\Http\Controllers\TeachingAssignmentController;
use Illuminate\Support\Facades\Route;

$view = 'permission:staff.view|staff.manage';
$manage = 'permission:staff.manage';
$approve = 'permission:staff.leave.approve';
$evaluate = 'permission:staff.evaluate';

Route::middleware('auth:sanctum')->group(function () use ($view, $manage, $approve, $evaluate) {
    // --- کارکنان ---
    Route::prefix('staff')->group(function () use ($view, $manage, $evaluate) {
        Route::get('/', [StaffController::class, 'index'])->middleware($view);
        Route::post('/', [StaffController::class, 'store'])->middleware($manage);

        Route::prefix('{id}')->where(['id' => '[0-9]+'])->group(function () use ($view, $manage, $evaluate) {
            Route::get('/', [StaffController::class, 'show'])->middleware($view);
            Route::get('history', [StaffController::class, 'history'])->middleware($view);

            Route::middleware($evaluate)->group(function () {
                Route::get('evaluations', [StaffEvaluationController::class, 'index']);
                Route::post('evaluations', [StaffEvaluationController::class, 'store']);
                Route::delete('evaluations/{evaluationId}', [StaffEvaluationController::class, 'destroy'])->whereNumber('evaluationId');
            });

            Route::middleware($manage)->group(function () {
                Route::put('/', [StaffController::class, 'update']);
                Route::delete('/', [StaffController::class, 'destroy']);
                Route::post('photo', [StaffController::class, 'photo']);

                Route::post('account', [StaffController::class, 'createAccount']);
                Route::put('account', [StaffController::class, 'updateAccount']);

                Route::post('assignments', [TeachingAssignmentController::class, 'store']);
                Route::delete('assignments/{assignmentId}', [TeachingAssignmentController::class, 'destroy'])->whereNumber('assignmentId');

                // مدارک تحصیلی، مسئولیت‌ها، آموزش‌ها
                Route::post('{relation}', [StaffChildController::class, 'store'])->where('relation', 'qualifications|responsibilities|trainings');
                Route::put('{relation}/{childId}', [StaffChildController::class, 'update'])->where(['relation' => 'qualifications|responsibilities|trainings', 'childId' => '[0-9]+']);
                Route::delete('{relation}/{childId}', [StaffChildController::class, 'destroy'])->where(['relation' => 'qualifications|responsibilities|trainings', 'childId' => '[0-9]+']);
            });
        });
    });

    // --- فهرست کلی تخصیص تدریس ---
    Route::get('teaching-assignments', [TeachingAssignmentController::class, 'index'])->middleware($view);

    // --- مرخصی، مأموریت و تأخیر ---
    Route::prefix('staff-leaves')->group(function () use ($view, $manage, $approve) {
        Route::get('/', [StaffLeaveController::class, 'index'])->middleware($view);
        Route::post('/', [StaffLeaveController::class, 'store'])->middleware($manage);
        Route::put('{id}', [StaffLeaveController::class, 'update'])->whereNumber('id')->middleware($manage);
        Route::delete('{id}', [StaffLeaveController::class, 'destroy'])->whereNumber('id')->middleware($manage);
        Route::post('{id}/decide', [StaffLeaveController::class, 'decide'])->whereNumber('id')->middleware($approve);
    });

    // --- جانشین معلم غایب ---
    Route::prefix('substitutions')->group(function () use ($view, $manage) {
        Route::get('/', [SubstitutionController::class, 'index'])->middleware($view);
        Route::middleware($manage)->group(function () {
            Route::post('/', [SubstitutionController::class, 'store']);
            Route::put('{id}', [SubstitutionController::class, 'update'])->whereNumber('id');
            Route::delete('{id}', [SubstitutionController::class, 'destroy'])->whereNumber('id');
        });
    });
});

Route::middleware('auth:sanctum')->prefix('meetings')->group(function () {
    $view = 'permission:staff.view|staff.manage';
    $manage = 'permission:staff.manage';

    Route::get('/', [MeetingController::class, 'index'])->middleware($view);
    Route::get('{id}', [MeetingController::class, 'show'])->whereNumber('id')->middleware($view);
    Route::middleware($manage)->group(function () {
        Route::post('/', [MeetingController::class, 'store']);
        Route::put('{id}', [MeetingController::class, 'update'])->whereNumber('id');
        Route::delete('{id}', [MeetingController::class, 'destroy'])->whereNumber('id');
        Route::put('{id}/attendees', [MeetingController::class, 'syncAttendees'])->whereNumber('id');
    });
});
