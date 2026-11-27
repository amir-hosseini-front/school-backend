<?php

use App\Modules\Workflow\Http\Controllers\AttachmentController;
use App\Modules\Workflow\Http\Controllers\CorrespondenceController;
use App\Modules\Workflow\Http\Controllers\DocumentController;
use App\Modules\Workflow\Http\Controllers\FlowController;
use App\Modules\Workflow\Http\Controllers\FormController;
use App\Modules\Workflow\Http\Controllers\MeetingController;
use App\Modules\Workflow\Http\Controllers\MiscController;
use App\Modules\Workflow\Http\Controllers\PermitController;
use App\Modules\Workflow\Http\Controllers\SubmissionController;
use App\Modules\Workflow\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('workflow')->group(function () {
    // ---- هر کاربر دارای مجوز استفاده ----
    Route::middleware('permission:workflow.use|workflow.view|workflow.manage')->group(function () {
        Route::get('home', [MiscController::class, 'home']);
        Route::get('people', [MiscController::class, 'people']);
        Route::get('search', [MiscController::class, 'search'])->middleware('throttle:60,1');

        Route::get('forms/available', [FormController::class, 'available']);
        Route::get('submissions', [SubmissionController::class, 'index']);
        Route::get('submissions/counts', [SubmissionController::class, 'counts']);
        Route::post('submissions', [SubmissionController::class, 'store']);
        Route::get('submissions/{id}', [SubmissionController::class, 'show'])->whereNumber('id');
        Route::post('submissions/{id}/steps/{stepId}/decision', [SubmissionController::class, 'decide'])->whereNumber('id')->whereNumber('stepId');
        Route::post('submissions/{id}/cancel', [SubmissionController::class, 'cancel'])->whereNumber('id');

        Route::get('tasks', [TaskController::class, 'index']);
        Route::post('tasks', [TaskController::class, 'store']);
        Route::put('tasks/{id}', [TaskController::class, 'update'])->whereNumber('id');
        Route::delete('tasks/{id}', [TaskController::class, 'destroy'])->whereNumber('id');

        Route::get('meetings', [MeetingController::class, 'index']);
        Route::post('meetings', [MeetingController::class, 'store']);
        Route::get('meetings/{id}', [MeetingController::class, 'show'])->whereNumber('id');
        Route::put('meetings/{id}', [MeetingController::class, 'update'])->whereNumber('id');
        Route::delete('meetings/{id}', [MeetingController::class, 'destroy'])->whereNumber('id');
        Route::put('meetings/{id}/attendance', [MeetingController::class, 'attendance'])->whereNumber('id');
        Route::post('meetings/{id}/resolutions', [MeetingController::class, 'addResolution'])->whereNumber('id');
        Route::post('meetings/{id}/finalize', [MeetingController::class, 'finalize'])->whereNumber('id');
        Route::post('meetings/{id}/sign', [MeetingController::class, 'sign'])->whereNumber('id');

        Route::get('attachments', [AttachmentController::class, 'index']);
        Route::post('attachments', [AttachmentController::class, 'store']);
        Route::get('attachments/{id}/download', [AttachmentController::class, 'download'])->whereNumber('id');
        Route::delete('attachments/{id}', [AttachmentController::class, 'destroy'])->whereNumber('id');
    });

    // ---- مشاهده: نامه‌ها، اسناد، مجوزها، تاریخچه، طراحی فرم ----
    Route::middleware('permission:workflow.view|workflow.manage')->group(function () {
        Route::get('letters', [CorrespondenceController::class, 'index']);
        Route::get('documents', [DocumentController::class, 'index']);
        Route::get('permits', [PermitController::class, 'index']);
        Route::get('history', [MiscController::class, 'history']);
        Route::get('forms', [FormController::class, 'index']);
        Route::get('flows', [FlowController::class, 'index']);
    });

    // ---- مدیریت ----
    Route::middleware('permission:workflow.manage')->group(function () {
        Route::post('forms', [FormController::class, 'store']);
        Route::put('forms/{id}', [FormController::class, 'update'])->whereNumber('id');
        Route::delete('forms/{id}', [FormController::class, 'destroy'])->whereNumber('id');
        Route::post('flows', [FlowController::class, 'store']);
        Route::put('flows/{id}', [FlowController::class, 'update'])->whereNumber('id');
        Route::delete('flows/{id}', [FlowController::class, 'destroy'])->whereNumber('id');

        Route::post('letters', [CorrespondenceController::class, 'store']);
        Route::put('letters/{id}', [CorrespondenceController::class, 'update'])->whereNumber('id');
        Route::delete('letters/{id}', [CorrespondenceController::class, 'destroy'])->whereNumber('id');
        Route::post('documents', [DocumentController::class, 'store']);
        Route::put('documents/{id}', [DocumentController::class, 'update'])->whereNumber('id');
        Route::delete('documents/{id}', [DocumentController::class, 'destroy'])->whereNumber('id');
        Route::post('permits', [PermitController::class, 'store']);
        Route::put('permits/{id}', [PermitController::class, 'update'])->whereNumber('id');
        Route::delete('permits/{id}', [PermitController::class, 'destroy'])->whereNumber('id');
    });
});
