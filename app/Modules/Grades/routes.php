<?php

use App\Modules\Grades\Http\Controllers\AnalyticsController;
use App\Modules\Grades\Http\Controllers\AssessmentTypeController;
use App\Modules\Grades\Http\Controllers\ExamController;
use App\Modules\Grades\Http\Controllers\ObjectionController;
use App\Modules\Grades\Http\Controllers\PromotionRuleController;
use App\Modules\Grades\Http\Controllers\ReportCardController;
use App\Modules\Grades\Http\Controllers\RewardController;
use App\Modules\Grades\Http\Controllers\SchemeController;
use Illuminate\Support\Facades\Route;

$view = 'permission:grades.view|grades.record|grades.approve|grades.manage';
$record = 'permission:grades.record|grades.approve';
$approve = 'permission:grades.approve';
$manage = 'permission:grades.manage';

// مشاهده عمومی کارنامه با لینک امن (بدون ورود)
Route::get('public/report-cards/{token}', [ReportCardController::class, 'publicShow'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->middleware('throttle:30,1');

Route::middleware('auth:sanctum')->prefix('grades')->group(function () use ($view, $record, $approve, $manage) {
    // تنظیمات
    Route::get('assessment-types', [AssessmentTypeController::class, 'index'])->middleware($view);
    Route::get('schemes', [SchemeController::class, 'index'])->middleware($view);
    Route::get('promotion-rules', [PromotionRuleController::class, 'index'])->middleware($view);
    Route::get('template', [SchemeController::class, 'template'])->middleware($view);
    Route::middleware($manage)->group(function () {
        Route::post('assessment-types/defaults', [AssessmentTypeController::class, 'defaults']);
        Route::post('assessment-types', [AssessmentTypeController::class, 'store']);
        Route::put('assessment-types/{id}', [AssessmentTypeController::class, 'update'])->whereNumber('id');
        Route::delete('assessment-types/{id}', [AssessmentTypeController::class, 'destroy'])->whereNumber('id');

        Route::post('schemes', [SchemeController::class, 'store']);
        Route::put('schemes/{id}', [SchemeController::class, 'update'])->whereNumber('id');
        Route::delete('schemes/{id}', [SchemeController::class, 'destroy'])->whereNumber('id');

        Route::post('promotion-rules', [PromotionRuleController::class, 'store']);
        Route::put('promotion-rules/{id}', [PromotionRuleController::class, 'update'])->whereNumber('id');
        Route::delete('promotion-rules/{id}', [PromotionRuleController::class, 'destroy'])->whereNumber('id');

        Route::put('template', [SchemeController::class, 'saveTemplate']);
    });

    // آزمون‌ها و نمره‌ها
    Route::get('exams/meta', [ExamController::class, 'meta'])->middleware($view);
    Route::get('exams', [ExamController::class, 'index'])->middleware($view);
    Route::get('exams/{id}', [ExamController::class, 'show'])->whereNumber('id')->middleware($view);
    Route::middleware($record)->group(function () {
        Route::post('exams', [ExamController::class, 'store']);
        Route::put('exams/{id}', [ExamController::class, 'update'])->whereNumber('id');
        Route::delete('exams/{id}', [ExamController::class, 'destroy'])->whereNumber('id');
        Route::put('exams/{id}/scores', [ExamController::class, 'saveScores'])->whereNumber('id');
        Route::post('exams/{id}/submit', [ExamController::class, 'submit'])->whereNumber('id');
    });
    Route::middleware($approve)->group(function () {
        Route::post('exams/{id}/approve', [ExamController::class, 'approve'])->whereNumber('id');
        Route::post('exams/{id}/return', [ExamController::class, 'returnToTeacher'])->whereNumber('id');
    });

    // تحلیل‌ها
    Route::get('students/{id}/progress', [AnalyticsController::class, 'studentProgress'])->whereNumber('id')->middleware($view);
    Route::get('class-stats', [AnalyticsController::class, 'classStats'])->middleware($view);
    Route::get('alerts', [AnalyticsController::class, 'alerts'])->middleware($view);

    // تشویق و امتیاز
    Route::get('students/{studentId}/rewards', [RewardController::class, 'index'])->whereNumber('studentId')->middleware($view);
    Route::middleware($record)->group(function () {
        Route::post('students/{studentId}/rewards', [RewardController::class, 'store'])->whereNumber('studentId');
        Route::delete('students/{studentId}/rewards/{rewardId}', [RewardController::class, 'destroy'])->whereNumber('studentId')->whereNumber('rewardId');
    });

    // اعتراض به نمره
    Route::get('objections', [ObjectionController::class, 'index'])->middleware($view);
    Route::post('objections', [ObjectionController::class, 'store'])->middleware($record);
    Route::post('objections/{id}/decide', [ObjectionController::class, 'decide'])->whereNumber('id')->middleware($approve);

    // کارنامه
    Route::get('report-cards/preview', [ReportCardController::class, 'preview'])->middleware($view);
    Route::get('report-cards', [ReportCardController::class, 'index'])->middleware($view);
    Route::get('report-cards/{id}', [ReportCardController::class, 'show'])->whereNumber('id')->middleware($view);
    Route::middleware($manage)->group(function () {
        Route::post('report-cards', [ReportCardController::class, 'issue']);
        Route::post('report-cards/issue-class', [ReportCardController::class, 'issueClass']);
        Route::get('report-cards/{id}/shares', [ReportCardController::class, 'shares'])->whereNumber('id');
        Route::post('report-cards/{id}/share', [ReportCardController::class, 'share'])->whereNumber('id');
        Route::delete('report-cards/{id}/shares/{shareId}', [ReportCardController::class, 'revoke'])->whereNumber('id')->whereNumber('shareId');
    });
});
