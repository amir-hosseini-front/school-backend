<?php

use App\Modules\Structure\Http\Controllers\AcademicYearController;
use App\Modules\Structure\Http\Controllers\ClassroomController;
use App\Modules\Structure\Http\Controllers\GradeController;
use App\Modules\Structure\Http\Controllers\StageController;
use App\Modules\Structure\Http\Controllers\SubjectController;
use App\Modules\Structure\Http\Controllers\TermController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('structure')->group(function () {
    $resources = [
        'academic-years' => AcademicYearController::class,
        'terms' => TermController::class,
        'stages' => StageController::class,
        'grades' => GradeController::class,
        'classrooms' => ClassroomController::class,
        'subjects' => SubjectController::class,
    ];

    foreach ($resources as $uri => $controller) {
        // مشاهده: structure.view یا structure.manage
        Route::get($uri, [$controller, 'index'])->middleware('permission:structure.view|structure.manage');
        Route::get("$uri/{id}", [$controller, 'show'])->whereNumber('id')->middleware('permission:structure.view|structure.manage');

        // تغییر: structure.manage
        Route::middleware('permission:structure.manage')->group(function () use ($uri, $controller) {
            Route::post($uri, [$controller, 'store']);
            Route::put("$uri/{id}", [$controller, 'update'])->whereNumber('id');
            Route::delete("$uri/{id}", [$controller, 'destroy'])->whereNumber('id');
        });
    }
});
