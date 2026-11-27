<?php

use App\Modules\Comms\Http\Controllers\BroadcastController;
use App\Modules\Comms\Http\Controllers\InboxController;
use App\Modules\Comms\Http\Controllers\MeetingController;
use App\Modules\Comms\Http\Controllers\SettingsController;
use App\Modules\Comms\Http\Controllers\SurveyController;
use App\Modules\Comms\Http\Controllers\ThreadController;
use App\Modules\Comms\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

$inbox = 'permission:comms.inbox|comms.manage';
$send = 'permission:comms.send|comms.manage';
$manage = 'permission:comms.manage';
$ticket = 'permission:comms.ticket|comms.manage';

Route::middleware('auth:sanctum')->prefix('comms')->group(function () use ($inbox, $send, $manage, $ticket) {
    // ---------- صندوق پیام (همه کاربران) ----------
    Route::middleware($inbox)->group(function () {
        Route::get('summary', [InboxController::class, 'summary']);
        Route::get('inbox', [InboxController::class, 'index']);
        Route::post('inbox/{id}/read', [InboxController::class, 'read'])->whereNumber('id');
        Route::post('inbox/{id}/ack', [InboxController::class, 'ack'])->whereNumber('id');

        Route::get('contacts', [ThreadController::class, 'contacts']);
        Route::get('threads', [ThreadController::class, 'index']);
        Route::post('threads', [ThreadController::class, 'store']);
        Route::get('threads/{id}', [ThreadController::class, 'show'])->whereNumber('id');
        Route::post('threads/{id}/messages', [ThreadController::class, 'reply'])->whereNumber('id');

        Route::get('surveys/my', [SurveyController::class, 'my']);
        Route::get('surveys/{id}', [SurveyController::class, 'show'])->whereNumber('id');
        Route::post('surveys/{id}/respond', [SurveyController::class, 'respond'])->whereNumber('id');

        Route::get('meetings', [MeetingController::class, 'index']);
        Route::post('meetings/{id}/book', [MeetingController::class, 'book'])->whereNumber('id');
        Route::post('meetings/{id}/cancel', [MeetingController::class, 'cancel'])->whereNumber('id');
    });

    // ---------- تیکت ----------
    Route::middleware($ticket)->prefix('tickets')->group(function () {
        Route::get('/', [TicketController::class, 'index']);
        Route::post('/', [TicketController::class, 'store']);
        Route::get('{id}', [TicketController::class, 'show'])->whereNumber('id');
        Route::post('{id}/messages', [TicketController::class, 'reply'])->whereNumber('id');
        Route::put('{id}', [TicketController::class, 'update'])->whereNumber('id');
    });

    // ---------- ارسال پیام و اطلاعیه (معلم و مدیر) ----------
    Route::middleware($send)->group(function () {
        Route::get('meta', [BroadcastController::class, 'meta']);
        Route::get('classrooms/{id}/students', [BroadcastController::class, 'roster'])->whereNumber('id');
        Route::post('audience/preview', [BroadcastController::class, 'preview']);
        Route::get('broadcasts', [BroadcastController::class, 'index']);
        Route::post('broadcasts', [BroadcastController::class, 'store']);
        Route::get('broadcasts/{id}', [BroadcastController::class, 'show'])->whereNumber('id');
        Route::post('broadcasts/{id}/send', [BroadcastController::class, 'sendNow'])->whereNumber('id');
        Route::post('broadcasts/{id}/cancel', [BroadcastController::class, 'cancel'])->whereNumber('id');
        Route::get('templates', [SettingsController::class, 'templates']);
        Route::get('settings', [SettingsController::class, 'show']);

        Route::post('meetings/slots', [MeetingController::class, 'storeSlots']);
        Route::post('meetings/{id}/minutes', [MeetingController::class, 'minutes'])->whereNumber('id');
        Route::delete('meetings/{id}', [MeetingController::class, 'destroy'])->whereNumber('id');
    });

    // ---------- مدیریت (مدیر / معاون) ----------
    Route::middleware($manage)->group(function () {
        Route::put('settings', [SettingsController::class, 'update']);
        Route::post('templates', [SettingsController::class, 'storeTemplate']);
        Route::put('templates/{id}', [SettingsController::class, 'updateTemplate'])->whereNumber('id');
        Route::delete('templates/{id}', [SettingsController::class, 'destroyTemplate'])->whereNumber('id');

        Route::get('surveys', [SurveyController::class, 'index']);
        Route::post('surveys', [SurveyController::class, 'store']);
        Route::put('surveys/{id}', [SurveyController::class, 'update'])->whereNumber('id');
        Route::delete('surveys/{id}', [SurveyController::class, 'destroy'])->whereNumber('id');
        Route::post('surveys/{id}/open', [SurveyController::class, 'open'])->whereNumber('id');
        Route::post('surveys/{id}/close', [SurveyController::class, 'close'])->whereNumber('id');
        Route::get('surveys/{id}/results', [SurveyController::class, 'results'])->whereNumber('id');
    });
});
