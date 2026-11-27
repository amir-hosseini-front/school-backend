<?php

use App\Modules\Platform\Http\Controllers\DisplayController;
use App\Modules\Platform\Http\Controllers\HealthController;
use App\Modules\Platform\Http\Controllers\ImportController;
use App\Modules\Platform\Http\Controllers\NotificationController;
use App\Modules\Platform\Http\Controllers\SavedFilterController;
use App\Modules\Platform\Http\Controllers\SearchController;
use App\Modules\Platform\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('platform')->group(function () {
    // ---- برای همهٔ کاربران ----
    Route::get('search', SearchController::class)->middleware('throttle:60,1');
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::get('notifications/unread', [NotificationController::class, 'unread']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');
    Route::delete('notifications/{id}', [NotificationController::class, 'destroy'])->whereNumber('id');
    Route::get('notification-prefs', [NotificationController::class, 'prefs']);
    Route::put('notification-prefs', [NotificationController::class, 'savePrefs']);
    Route::post('client-errors', [HealthController::class, 'clientError'])->middleware('throttle:20,1');

    Route::get('display', DisplayController::class);

    // ---- فیلترهای ذخیره‌شده ----
    Route::get('saved-filters', [SavedFilterController::class, 'index']);
    Route::post('saved-filters', [SavedFilterController::class, 'store']);
    Route::post('saved-filters/{id}/default', [SavedFilterController::class, 'setDefault'])->whereNumber('id');
    Route::delete('saved-filters/{id}', [SavedFilterController::class, 'destroy'])->whereNumber('id');

    // ---- ورود گروهی (مجوز هر نوع داخل کنترلر بررسی می‌شود) ----
    Route::get('import/types', [ImportController::class, 'types']);
    Route::get('import/{type}/template', [ImportController::class, 'template']);
    Route::post('import/{type}', [ImportController::class, 'run']);

    // ---- سلامت و خطاها ----
    Route::middleware('permission:platform.health')->group(function () {
        Route::get('health', [HealthController::class, 'health']);
        Route::get('errors', [HealthController::class, 'errors']);
        Route::delete('errors/{id}', [HealthController::class, 'destroy'])->whereNumber('id');
        Route::delete('errors', [HealthController::class, 'clear']);
    });

    // ---- تنظیمات فایل ----
    Route::middleware('permission:platform.settings')->group(function () {
        Route::get('settings', [SettingsController::class, 'show']);
        Route::put('settings', [SettingsController::class, 'update']);
    });
});
