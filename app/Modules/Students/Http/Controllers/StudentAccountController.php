<?php

namespace App\Modules\Students\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Students\Models\Student;
use App\Support\Audit\AuditLog;
use App\Support\Digits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** حساب ورود دانش‌آموز (نقش student) برای پنل دانش‌آموز؛ ورود با نام کاربری و رمز عبور */
class StudentAccountController extends Controller
{
    public function create(Request $request, int $id): JsonResponse
    {
        $student = Student::findOrFail($id);
        abort_if($student->user_id, 422, 'برای این دانش‌آموز قبلاً حساب کاربری ساخته شده است.');

        $request->merge(Digits::normalize($request->all(), ['username']));
        $data = $request->validate([
            'username' => ['required', 'string', 'min:4', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ], [
            'username.regex' => 'نام کاربری فقط حروف انگلیسی، عدد و . _ - باشد.',
        ]);

        DB::transaction(function () use ($student, $data) {
            $user = User::create([
                'school_id' => $student->school_id,
                'name' => $student->full_name,
                'username' => $data['username'],
                'password' => $data['password'],
                'is_active' => true,
            ]);
            $user->assignRole('student');
            $student->update(['user_id' => $user->id]);
        });

        AuditLog::note($student, 'account_created');

        return response()->json($this->payload($student->fresh('user')), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $student = Student::with('user')->findOrFail($id);
        abort_unless($student->user, 404, 'حساب کاربری وجود ندارد.');

        $data = $request->validate([
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $user = $student->user;
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        if (array_key_exists('is_active', $data)) {
            $user->is_active = $data['is_active'];
        }
        $user->save();

        if (! empty($data['password']) || ($data['is_active'] ?? true) === false) {
            $user->tokens()->delete();
        }

        AuditLog::note($student, 'account_updated', ['password_changed' => ! empty($data['password']), 'is_active' => $user->is_active]);

        return response()->json($this->payload($student->fresh('user')));
    }

    public function show(int $id): JsonResponse
    {
        return response()->json($this->payload(Student::with('user')->findOrFail($id)));
    }

    private function payload(Student $student): ?array
    {
        $user = $student->user;

        return $user ? ['id' => $user->id, 'username' => $user->username, 'is_active' => (bool) $user->is_active] : null;
    }
}
