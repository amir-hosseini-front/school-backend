<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Notifications\NotificationOutbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** فهرست اعلان‌های حضور و غیاب که برای والدین صف شده‌اند */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = NotificationOutbox::where('topic', 'attendance');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $perPage = min(max((int) $request->query('per_page', 30), 1), 100);

        return response()->json($query->orderByDesc('id')->paginate($perPage));
    }
}
