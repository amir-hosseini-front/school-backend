<?php

use App\Modules\VirtualClass\Http\Controllers\RecordingController;
use App\Modules\VirtualClass\Http\Controllers\SessionController;
use App\Modules\VirtualClass\Http\Controllers\ToolsController;
use Illuminate\Support\Facades\Route;

$any = 'permission:vc.manage|vc.teach|vc.join';
$teach = 'permission:vc.manage|vc.teach';

// پخش ضبط با نشانی امضاشده (بدون توکن، چون تگ video هدر Authorization نمی‌فرستد)
Route::get('vc/stream/{id}', [RecordingController::class, 'stream'])->whereNumber('id')->middleware('signed')->name('vc.stream');

Route::middleware('auth:sanctum')->prefix('vc')->group(function () use ($any, $teach) {
    Route::middleware($any)->group(function () {
        Route::get('sessions', [SessionController::class, 'index']);
        Route::get('sessions/{id}', [SessionController::class, 'show'])->whereNumber('id');
        Route::post('sessions/{id}/join', [SessionController::class, 'join'])->whereNumber('id');
        Route::post('sessions/{id}/ping', [SessionController::class, 'ping'])->whereNumber('id')->middleware('throttle:120,1');

        Route::get('sessions/{id}/messages', [ToolsController::class, 'messages'])->whereNumber('id')->middleware('throttle:240,1');
        Route::post('sessions/{id}/messages', [ToolsController::class, 'postMessage'])->whereNumber('id')->middleware('throttle:60,1');
        Route::get('sessions/{id}/polls', [ToolsController::class, 'polls'])->whereNumber('id');
        Route::post('polls/{pollId}/vote', [ToolsController::class, 'vote'])->whereNumber('pollId');
        Route::get('sessions/{id}/board', [ToolsController::class, 'board'])->whereNumber('id')->middleware('throttle:240,1');
        Route::post('sessions/{id}/board/strokes', [ToolsController::class, 'stroke'])->whereNumber('id')->middleware('throttle:240,1');
        Route::get('sessions/{id}/files', [ToolsController::class, 'files'])->whereNumber('id');
        Route::get('files/{fileId}/download', [ToolsController::class, 'downloadFile'])->whereNumber('fileId');

        Route::get('recordings', [RecordingController::class, 'index']);
        Route::post('recordings/{id}/play', [RecordingController::class, 'play'])->whereNumber('id');
    });

    Route::middleware($teach)->group(function () {
        Route::get('meta', [SessionController::class, 'meta']);
        Route::post('sessions', [SessionController::class, 'store']);
        Route::put('sessions/{id}', [SessionController::class, 'update'])->whereNumber('id');
        Route::delete('sessions/{id}', [SessionController::class, 'destroy'])->whereNumber('id');
        Route::post('sessions/{id}/start', [SessionController::class, 'start'])->whereNumber('id');
        Route::post('sessions/{id}/end', [SessionController::class, 'end'])->whereNumber('id');
        Route::post('sessions/{id}/cancel', [SessionController::class, 'cancel'])->whereNumber('id');
        Route::post('sessions/{id}/notify', [SessionController::class, 'notify'])->whereNumber('id');
        Route::get('sessions/{id}/participants', [SessionController::class, 'participants'])->whereNumber('id');

        Route::post('messages/{messageId}/answer', [ToolsController::class, 'answer'])->whereNumber('messageId');
        Route::post('sessions/{id}/polls', [ToolsController::class, 'createPoll'])->whereNumber('id');
        Route::post('polls/{pollId}/close', [ToolsController::class, 'closePoll'])->whereNumber('pollId');
        Route::post('sessions/{id}/board/clear', [ToolsController::class, 'clearBoard'])->whereNumber('id');
        Route::post('sessions/{id}/files', [ToolsController::class, 'uploadFile'])->whereNumber('id');
        Route::delete('files/{fileId}', [ToolsController::class, 'deleteFile'])->whereNumber('fileId');

        Route::post('sessions/{id}/recordings', [RecordingController::class, 'store'])->whereNumber('id');
        Route::put('recordings/{id}', [RecordingController::class, 'update'])->whereNumber('id');
        Route::delete('recordings/{id}', [RecordingController::class, 'destroy'])->whereNumber('id');
    });
});
