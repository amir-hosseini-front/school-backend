<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Models\Staff;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Students\Models\Student;
use App\Support\Digits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** جست‌وجوی سراسری (دانش‌آموز، کارمند/معلم، کلاس) بر پایهٔ مجوزهای کاربر؛ محدودیت کلاس/درس هم خودکار اعمال می‌شود. */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = Digits::toLatin(trim((string) $request->input('q', '')));
        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }
        $user = $request->user();
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
        $groups = [];

        if ($user->can('students.view')) {
            $rows = Student::query()->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('student_code', 'like', $like)
                ->orWhere('national_id', 'like', $like)->orWhere('mobile', 'like', $like)->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]))
                ->orderBy('last_name')->limit(6)->get(['id', 'first_name', 'last_name', 'student_code']);
            $groups[] = ['key' => 'students', 'label' => 'دانش‌آموزان', 'items' => $rows->map(fn ($r) => ['title' => trim($r->first_name.' '.$r->last_name), 'sub' => $r->student_code, 'link' => '/students/'.$r->id])->values()];
        }
        if ($user->can('staff.view')) {
            $rows = Staff::query()->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('personnel_code', 'like', $like)
                ->orWhere('mobile', 'like', $like)->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]))
                ->orderBy('last_name')->limit(6)->get(['id', 'first_name', 'last_name', 'job_title']);
            $groups[] = ['key' => 'staff', 'label' => 'معلمان و کارکنان', 'items' => $rows->map(fn ($r) => ['title' => trim($r->first_name.' '.$r->last_name), 'sub' => $r->job_title, 'link' => '/staff/'.$r->id])->values()];
        }
        if ($user->can('structure.view')) {
            $rows = Classroom::query()->where('name', 'like', $like)->orderBy('name')->limit(6)->get(['id', 'name']);
            $groups[] = ['key' => 'classrooms', 'label' => 'کلاس‌ها', 'items' => $rows->map(fn ($r) => ['title' => $r->name, 'sub' => null, 'link' => '/structure/classrooms'])->values()];
        }

        return response()->json(['groups' => array_values(array_filter($groups, fn ($g) => count($g['items'])))]);
    }
}
