<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Support\PortalAccess;
use App\Modules\Portal\Support\PortalData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** سوابق ارتباط با مدرسه: پیام‌ها، گفتگوها، جلسات، درخواست‌ها و رضایت‌نامه‌ها در یک خط زمانی */
class HistoryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = PortalAccess::user();
        $students = PortalAccess::accessible();

        if ($request->filled('student_id')) {
            $students = collect([PortalAccess::requireStudent($request->query('student_id'))]);
        }

        $rows = PortalData::history($user, $students);

        if ($kind = $request->query('kind')) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['kind'] === $kind));
        }

        return response()->json([
            'data' => $rows,
            'students' => PortalData::studentsPayload(PortalAccess::accessible()),
        ]);
    }
}
