<?php

use App\Modules\OnlineExam\Http\Controllers\ExamController;
use App\Modules\OnlineExam\Http\Controllers\MediaController;
use App\Modules\OnlineExam\Http\Controllers\QuestionBankController;
use App\Modules\OnlineExam\Http\Controllers\StudentExamController;
use Illuminate\Support\Facades\Route;

$view = 'permission:exams.view|exams.record|exams.manage';
$record = 'permission:exams.record|exams.manage';
$take = 'permission:exams.take';

Route::middleware('auth:sanctum')->group(function () use ($view, $record, $take) {
    // ---------- بانک سؤال ----------
    Route::prefix('question-bank')->group(function () use ($view, $record) {
        Route::get('meta', [QuestionBankController::class, 'meta'])->middleware($view);
        Route::get('/', [QuestionBankController::class, 'index'])->middleware($view);
        Route::get('{id}', [QuestionBankController::class, 'show'])->whereNumber('id')->middleware($view);
        Route::get('{id}/media', [QuestionBankController::class, 'media'])->whereNumber('id')->middleware($view);

        Route::middleware($record)->group(function () {
            Route::post('/', [QuestionBankController::class, 'store']);
            Route::put('{id}', [QuestionBankController::class, 'update'])->whereNumber('id');
            Route::delete('{id}', [QuestionBankController::class, 'destroy'])->whereNumber('id');
            Route::post('{id}/media', [QuestionBankController::class, 'uploadMedia'])->whereNumber('id');
            Route::delete('{id}/media', [QuestionBankController::class, 'deleteMedia'])->whereNumber('id');
        });
    });

    Route::prefix('online-exams')->group(function () use ($view, $record, $take) {
        // ---------- پنل دانش‌آموز ----------
        Route::middleware($take)->prefix('my')->group(function () {
            Route::get('/', [StudentExamController::class, 'index']);
            Route::get('{id}', [StudentExamController::class, 'show'])->whereNumber('id');
            Route::post('{id}/start', [StudentExamController::class, 'start'])->whereNumber('id');
            Route::get('attempts/{attemptId}', [StudentExamController::class, 'attempt'])->whereNumber('attemptId');
            Route::put('attempts/{attemptId}/answers', [StudentExamController::class, 'save'])->whereNumber('attemptId')->middleware('throttle:120,1');
            Route::post('attempts/{attemptId}/submit', [StudentExamController::class, 'submit'])->whereNumber('attemptId');
            Route::get('attempts/{attemptId}/result', [StudentExamController::class, 'result'])->whereNumber('attemptId');
        });

        // فایل سؤال داخل آزمون: دسترسی در کنترلر (معلم یا دانش‌آموز شرکت‌کننده)
        Route::get('media/{id}', [MediaController::class, 'examQuestion'])->whereNumber('id');

        // ---------- معلم / مدیر ----------
        Route::middleware($view)->group(function () {
            Route::get('meta', [ExamController::class, 'meta']);
            Route::get('classrooms/{classroomId}/students', [ExamController::class, 'roster'])->whereNumber('classroomId');
            Route::get('attempts/{attemptId}', [ExamController::class, 'attempt'])->whereNumber('attemptId');
            Route::get('/', [ExamController::class, 'index']);
            Route::get('{id}', [ExamController::class, 'show'])->whereNumber('id');
            Route::get('{id}/attempts', [ExamController::class, 'attempts'])->whereNumber('id');
            Route::get('{id}/analysis', [ExamController::class, 'analysis'])->whereNumber('id');
        });

        Route::middleware($record)->group(function () {
            Route::post('/', [ExamController::class, 'store']);
            Route::put('{id}', [ExamController::class, 'update'])->whereNumber('id');
            Route::delete('{id}', [ExamController::class, 'destroy'])->whereNumber('id');
            Route::post('{id}/duplicate', [ExamController::class, 'duplicate'])->whereNumber('id');
            Route::post('{id}/publish', [ExamController::class, 'publish'])->whereNumber('id');
            Route::post('{id}/release', [ExamController::class, 'release'])->whereNumber('id');
            Route::post('{id}/questions', [ExamController::class, 'addQuestions'])->whereNumber('id');
            Route::post('{id}/questions/random', [ExamController::class, 'randomQuestions'])->whereNumber('id');
            Route::put('{id}/questions', [ExamController::class, 'updateQuestions'])->whereNumber('id');
            Route::delete('{id}/questions/{questionId}', [ExamController::class, 'removeQuestion'])->whereNumber(['id', 'questionId']);
            Route::put('attempts/{attemptId}/grade', [ExamController::class, 'gradeAttempt'])->whereNumber('attemptId');
        });
    });
});
