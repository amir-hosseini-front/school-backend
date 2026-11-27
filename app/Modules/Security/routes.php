<?php

use App\Modules\Security\Http\Controllers\AccessGrantController;
use App\Modules\Security\Http\Controllers\BackupController;
use App\Modules\Security\Http\Controllers\ConsentController;
use App\Modules\Security\Http\Controllers\DashboardController;
use App\Modules\Security\Http\Controllers\LogController;
use App\Modules\Security\Http\Controllers\RecoveryController;
use App\Modules\Security\Http\Controllers\RoleController;
use App\Modules\Security\Http\Controllers\SelfController;
use App\Modules\Security\Http\Controllers\SettingsController;
use App\Modules\Security\Http\Controllers\UserController;
use App\Modules\Security\Http\Controllers\VersionController;
use Illuminate\Support\Facades\Route;

// فراموشی رمز (بدون ورود)
Route::prefix('security/recovery')->middleware('throttle:10,1')->group(function () {
    Route::post('request', [RecoveryController::class, 'request']);
    Route::post('reset', [RecoveryController::class, 'reset']);
});

Route::middleware('auth:sanctum')->prefix('security')->group(function () {
    // ---- امنیت حساب خود کاربر (بدون مجوز ویژه) ----
    Route::get('me', [SelfController::class, 'me']);
    Route::get('health', [SelfController::class, 'health']);
    Route::post('password', [SelfController::class, 'changePassword']);
    Route::get('sessions', [SelfController::class, 'sessions']);
    Route::post('sessions/revoke-others', [SelfController::class, 'revokeOthers']);
    Route::delete('sessions/{id}', [SelfController::class, 'revokeSession'])->whereNumber('id');
    Route::get('login-history', [SelfController::class, 'loginHistory']);
    Route::get('2fa', [SelfController::class, 'twoFactor']);
    Route::post('2fa/setup', [SelfController::class, 'twoFactorSetup']);
    Route::post('2fa/enable', [SelfController::class, 'twoFactorEnable']);
    Route::post('2fa/verify', [SelfController::class, 'twoFactorVerify']);
    Route::post('2fa/disable', [SelfController::class, 'twoFactorDisable']);
    Route::post('2fa/recovery-codes', [SelfController::class, 'recoveryCodes']);
    Route::get('privacy', [SelfController::class, 'privacy']);
    Route::post('privacy/accept', [SelfController::class, 'acceptConsent']);

    // ---- نمای کلی ----
    Route::get('dashboard', DashboardController::class)->middleware('permission:security.view');

    // ---- نقش‌ها و مجوزها ----
    Route::middleware('permission:security.roles')->group(function () {
        Route::get('roles', [RoleController::class, 'index']);
        Route::get('permissions', [RoleController::class, 'permissions']);
        Route::get('roles/{id}', [RoleController::class, 'show'])->whereNumber('id');
        Route::post('roles', [RoleController::class, 'store']);
        Route::put('roles/{id}', [RoleController::class, 'update'])->whereNumber('id');
        Route::delete('roles/{id}', [RoleController::class, 'destroy'])->whereNumber('id');
        Route::post('roles/{id}/reset', [RoleController::class, 'reset'])->whereNumber('id');
        Route::put('users/{id}/roles', [UserController::class, 'updateRoles'])->whereNumber('id');
        Route::get('users/{id}/scopes', [UserController::class, 'scopes'])->whereNumber('id');
        Route::put('users/{id}/scopes', [UserController::class, 'updateScopes'])->whereNumber('id');
    });

    // ---- حساب کاربران ----
    Route::get('users', [UserController::class, 'index'])->middleware('permission:security.roles|security.users');
    Route::middleware('permission:security.users')->group(function () {
        Route::post('users/{id}/unlock', [UserController::class, 'unlock'])->whereNumber('id');
        Route::post('users/{id}/reset-password', [UserController::class, 'resetPassword'])->whereNumber('id');
        Route::post('users/{id}/revoke-sessions', [UserController::class, 'revokeSessions'])->whereNumber('id');
        Route::get('users/{id}/sessions', [UserController::class, 'sessions'])->whereNumber('id');
        Route::post('users/{id}/disable-2fa', [UserController::class, 'disableTwoFactor'])->whereNumber('id');
    });

    // ---- سوابق ----
    Route::middleware('permission:security.logs')->group(function () {
        Route::get('logins', [LogController::class, 'logins']);
        Route::get('events', [LogController::class, 'events']);
        Route::get('activity', [LogController::class, 'activity']);
    });

    // ---- تنظیمات، رضایت‌نامه، مجوز مدیر سامانه ----
    Route::middleware('permission:security.settings')->group(function () {
        Route::get('settings', [SettingsController::class, 'show']);
        Route::put('settings', [SettingsController::class, 'update']);
        Route::get('consents', [ConsentController::class, 'index']);
        Route::post('consents', [ConsentController::class, 'store']);
        Route::put('consents/{id}', [ConsentController::class, 'update'])->whereNumber('id');
        Route::delete('consents/{id}', [ConsentController::class, 'destroy'])->whereNumber('id');
        Route::get('consents/{id}/report', [ConsentController::class, 'report'])->whereNumber('id');
        Route::get('support-grants', [AccessGrantController::class, 'support']);
        Route::post('support-grants', [AccessGrantController::class, 'storeSupport']);
        Route::delete('support-grants/{id}', [AccessGrantController::class, 'revokeSupport'])->whereNumber('id');
    });

    // ---- پرونده‌های محرمانه ----
    Route::middleware('permission:security.confidential')->group(function () {
        Route::get('confidential/grants', [AccessGrantController::class, 'confidential']);
        Route::post('confidential/grants', [AccessGrantController::class, 'storeConfidential']);
        Route::delete('confidential/grants/{id}', [AccessGrantController::class, 'revokeConfidential'])->whereNumber('id');
        Route::get('confidential/log', [AccessGrantController::class, 'confidentialLog']);
    });

    // ---- نسخه‌های قبلی رکوردها ----
    Route::middleware('permission:security.versions')->group(function () {
        Route::get('versions/types', [VersionController::class, 'types']);
        Route::get('versions/search', [VersionController::class, 'search']);
        Route::get('versions/history', [VersionController::class, 'history']);
        Route::post('versions/{logId}/revert', [VersionController::class, 'revert'])->whereNumber('logId');
    });

    // ---- پشتیبان‌گیری ----
    Route::middleware('permission:security.backup')->group(function () {
        Route::get('backups', [BackupController::class, 'index']);
        Route::post('backups', [BackupController::class, 'store']);
        Route::get('backups/{id}/download', [BackupController::class, 'download'])->whereNumber('id');
        Route::delete('backups/{id}', [BackupController::class, 'destroy'])->whereNumber('id');
    });
    Route::post('backups/{id}/restore', [BackupController::class, 'restore'])->whereNumber('id')->middleware('permission:security.restore');
});
