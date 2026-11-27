<?php

namespace App\Listeners\Platform;

use App\Modules\Platform\Support\ErrorRecorder;
use Illuminate\Log\Events\MessageLogged;

/** هر پیام لاگ در سطح error یا بالاتر در «سلامت و خطاها» هم ثبت می‌شود. */
class CaptureErrors
{
    private const LEVELS = ['error', 'critical', 'alert', 'emergency'];

    public function handle(MessageLogged $event): void
    {
        if (! in_array($event->level, self::LEVELS, true)) {
            return;
        }

        $ex = $event->context['exception'] ?? null;
        if ($ex instanceof \Throwable) {
            $trace = array_slice(explode("\n", $ex->getTraceAsString()), 0, 8);
            ErrorRecorder::record('backend', $event->level, get_class($ex).': '.$ex->getMessage(), ['where' => basename($ex->getFile()).':'.$ex->getLine(), 'file' => $ex->getFile().':'.$ex->getLine(), 'trace' => $trace]);

            return;
        }
        ErrorRecorder::record('backend', $event->level, (string) $event->message, ['where' => 'log']);
    }
}
