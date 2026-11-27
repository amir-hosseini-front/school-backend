<?php

use App\Modules\Reports\Http\Controllers\DashboardController;
use App\Modules\Reports\Http\Controllers\KpiController;
use App\Modules\Reports\Http\Controllers\ReportController;
use App\Modules\Reports\Http\Controllers\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('reports')->group(function () {
    $any = 'permission:reports.view|reports.finance|reports.manage';
    $manage = 'permission:reports.manage';

    Route::middleware($any)->group(function () {
        Route::get('dashboard', DashboardController::class);
        Route::get('catalog', [ReportController::class, 'catalog']);
        Route::get('run', [ReportController::class, 'run']);
        Route::get('export', [ReportController::class, 'export']);
        Route::get('runs', [ScheduleController::class, 'runs']);
        Route::get('runs/{id}/download', [ScheduleController::class, 'download'])->whereNumber('id');
        Route::get('kpis', [KpiController::class, 'index']);
    });

    Route::middleware($manage)->group(function () {
        Route::post('kpis', [KpiController::class, 'store']);
        Route::put('kpis/{id}', [KpiController::class, 'update'])->whereNumber('id');
        Route::delete('kpis/{id}', [KpiController::class, 'destroy'])->whereNumber('id');

        Route::get('schedules', [ScheduleController::class, 'index']);
        Route::post('schedules', [ScheduleController::class, 'store']);
        Route::put('schedules/{id}', [ScheduleController::class, 'update'])->whereNumber('id');
        Route::delete('schedules/{id}', [ScheduleController::class, 'destroy'])->whereNumber('id');
        Route::post('schedules/{id}/run', [ScheduleController::class, 'runNow'])->whereNumber('id');
    });
});
