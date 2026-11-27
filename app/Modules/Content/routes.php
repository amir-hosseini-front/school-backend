<?php

use App\Modules\Content\Http\Controllers\BookController;
use App\Modules\Content\Http\Controllers\ItemController;
use App\Modules\Content\Http\Controllers\ItemFileController;
use App\Modules\Content\Http\Controllers\LoanController;
use App\Modules\Content\Http\Controllers\PathController;
use App\Modules\Content\Http\Controllers\StudentContentController;
use Illuminate\Support\Facades\Route;

$view = 'permission:content.view|content.manage';
$manage = 'permission:content.manage';
$study = 'permission:content.study|content.manage';
$libraryView = 'permission:library.view|library.manage';
$libraryManage = 'permission:library.manage';

Route::middleware('auth:sanctum')->prefix('content')->group(function () use ($view, $manage, $study, $libraryView, $libraryManage) {
    // ---------- دانش‌آموز و والدین ----------
    Route::middleware($study)->prefix('my')->group(function () {
        Route::get('items', [StudentContentController::class, 'index']);
        Route::get('items/{id}', [StudentContentController::class, 'show'])->whereNumber('id');
        Route::post('items/{id}/progress', [StudentContentController::class, 'progress'])->whereNumber('id');
        Route::get('paths', [StudentContentController::class, 'paths']);
        Route::get('loans', [LoanController::class, 'mine']);
        Route::post('books/{id}/reserve', [LoanController::class, 'reserve'])->whereNumber('id');
    });

    // ---------- کاتالوگ کتاب برای همه کاربران ----------
    Route::middleware($view)->get('books', [BookController::class, 'catalog']);

    // ---------- مدیریت محتوا (معلم/مدیر) ----------
    Route::middleware($manage)->group(function () {
        Route::get('items', [ItemController::class, 'index']);
        Route::post('items', [ItemController::class, 'store']);
        Route::get('items/{id}', [ItemController::class, 'show'])->whereNumber('id');
        Route::put('items/{id}', [ItemController::class, 'update'])->whereNumber('id');
        Route::delete('items/{id}', [ItemController::class, 'destroy'])->whereNumber('id');
        Route::post('items/{id}/publish', [ItemController::class, 'publish'])->whereNumber('id');
        Route::get('items/{id}/progress', [ItemController::class, 'progress'])->whereNumber('id');
        Route::post('items/{id}/files', [ItemFileController::class, 'upload'])->whereNumber('id');
        Route::post('items/{id}/links', [ItemFileController::class, 'addLink'])->whereNumber('id');
        Route::delete('files/{id}', [ItemFileController::class, 'destroy'])->whereNumber('id');

        Route::get('paths', [PathController::class, 'index']);
        Route::post('paths', [PathController::class, 'store']);
        Route::get('paths/{id}', [PathController::class, 'show'])->whereNumber('id');
        Route::put('paths/{id}', [PathController::class, 'update'])->whereNumber('id');
        Route::delete('paths/{id}', [PathController::class, 'destroy'])->whereNumber('id');
        Route::post('paths/{id}/publish', [PathController::class, 'publish'])->whereNumber('id');
    });

    // ---------- کتابخانه ----------
    Route::middleware($libraryView)->group(function () {
        Route::get('loans', [LoanController::class, 'index']);
        Route::get('reservations', [LoanController::class, 'reservations']);
    });

    Route::middleware($libraryManage)->group(function () {
        Route::get('library-books', [BookController::class, 'index']);
        Route::post('library-books', [BookController::class, 'store']);
        Route::put('library-books/{id}', [BookController::class, 'update'])->whereNumber('id');
        Route::delete('library-books/{id}', [BookController::class, 'destroy'])->whereNumber('id');

        Route::post('loans', [LoanController::class, 'borrow']);
        Route::post('loans/{id}/renew', [LoanController::class, 'renew'])->whereNumber('id');
        Route::post('loans/{id}/return', [LoanController::class, 'giveBack'])->whereNumber('id');
        Route::post('loans/{id}/fine-paid', [LoanController::class, 'payFine'])->whereNumber('id');
        Route::post('reservations/{id}', [LoanController::class, 'setReservation'])->whereNumber('id');
    });

    // ---------- دانلود فایل (دسترسی داخل کنترلر بررسی می‌شود) ----------
    Route::get('files/{id}/download', [ItemFileController::class, 'download'])->whereNumber('id');
});
