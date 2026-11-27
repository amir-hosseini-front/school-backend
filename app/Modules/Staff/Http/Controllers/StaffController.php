<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Models\User;
use App\Modules\Staff\Models\Staff;
use App\Support\Audit\AuditLog;
use App\Support\Digits;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StaffController extends CrudController
{
    /** نقش‌هایی که از اینجا می‌شود به کارمند داد (جلوگیری از ارتقای دسترسی) */
    private const ACCOUNT_ROLES = ['teacher', 'counselor', 'accountant'];

    protected array $searchable = ['first_name', 'last_name', 'personnel_code', 'national_id', 'mobile', 'job_title'];
    protected array $filterable = ['staff_type', 'status', 'employment_type', 'gender'];

    protected function model(): string
    {
        return Staff::class;
    }

    protected function beforeValidation(Request $request): void
    {
        $request->merge(Digits::normalize($request->all(), ['national_id', 'mobile', 'phone', 'personnel_code']));
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $term = Digits::toLatin($term);

        $query->where(function (Builder $w) use ($term) {
            foreach ($this->searchable as $column) {
                $w->orWhere($column, 'like', "%{$term}%");
            }
            $w->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$term}%"]);
        });
    }

    protected function rules(?Model $record = null): array
    {
        $school = SchoolContext::id();

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'father_name' => ['nullable', 'string', 'max:100'],
            'national_id' => [
                'nullable', 'digits:10',
                Rule::unique('staff', 'national_id')->where('school_id', $school)->ignore($record?->id),
            ],
            'personnel_code' => [
                $record ? 'required' : 'nullable', 'string', 'max:30',
                Rule::unique('staff', 'personnel_code')->where('school_id', $school)->ignore($record?->id),
            ],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'mobile' => ['nullable', 'regex:/^09\d{9}$/'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'staff_type' => ['required', Rule::in(Staff::TYPES)],
            'job_title' => ['nullable', 'string', 'max:100'],
            'employment_type' => ['required', Rule::in(Staff::EMPLOYMENT)],
            'hired_on' => ['nullable', 'date'],
            'status' => ['required', Rule::in(Staff::STATUSES)],
            'specialty' => ['nullable', 'string', 'max:150'],
            'teaching_field' => ['nullable', 'string', 'max:150'],
            'weekly_duty_hours' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function show(int $id): JsonResponse
    {
        $staff = Staff::with([
            'qualifications', 'responsibilities', 'trainings',
            'assignments.academicYear', 'assignments.classroom', 'assignments.subject',
            'leaves',
        ])->findOrFail($id);

        $staff->setAttribute('account', $this->accountPayload($staff));

        return response()->json($staff);
    }

    public function photo(Request $request, int $id): JsonResponse
    {
        $staff = Staff::findOrFail($id);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        if ($staff->photo_path) {
            Storage::disk('public')->delete($staff->photo_path);
        }

        $path = $request->file('photo')->store("staff/{$staff->school_id}", 'public');
        $staff->update(['photo_path' => $path]);
        AuditLog::note($staff, 'photo_changed');

        return response()->json($staff->fresh());
    }

    public function history(int $id): JsonResponse
    {
        $staff = Staff::findOrFail($id);

        $logs = AuditLog::where('auditable_type', Staff::class)
            ->where('auditable_id', $staff->id)
            ->with('user:id,name')
            ->latest('id')
            ->limit(200)
            ->get();

        return response()->json(['data' => $logs]);
    }

    // ---------- حساب کاربری ----------

    public function createAccount(Request $request, int $id): JsonResponse
    {
        $staff = Staff::findOrFail($id);
        abort_if($staff->user_id, 422, 'برای این کارمند قبلاً حساب کاربری ساخته شده است.');

        $request->merge(Digits::normalize($request->all(), ['mobile']));
        $data = $request->validate([
            'mobile' => ['required', 'regex:/^09\d{9}$/', 'unique:users,mobile'],
            'email' => ['nullable', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'role' => ['required', Rule::in(self::ACCOUNT_ROLES)],
        ]);

        DB::transaction(function () use ($staff, $data) {
            $user = User::create([
                'school_id' => $staff->school_id,
                'name' => $staff->full_name,
                'mobile' => $data['mobile'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'],
                'is_active' => true,
            ]);
            $user->assignRole($data['role']);
            $staff->update(['user_id' => $user->id]);
        });

        AuditLog::note($staff, 'account_created', ['role' => $data['role']]);

        return response()->json($this->accountPayload($staff->fresh('user')), 201);
    }

    public function updateAccount(Request $request, int $id): JsonResponse
    {
        $staff = Staff::with('user')->findOrFail($id);
        abort_unless($staff->user, 404, 'حساب کاربری وجود ندارد.');

        $data = $request->validate([
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $user = $staff->user;
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        if (array_key_exists('is_active', $data)) {
            $user->is_active = $data['is_active'];
        }
        $user->save();

        // با تغییر رمز یا غیرفعال‌سازی، نشست‌های فعلی بسته می‌شود
        if (! empty($data['password']) || ($data['is_active'] ?? true) === false) {
            $user->tokens()->delete();
        }

        AuditLog::note($staff, 'account_updated', ['password_changed' => ! empty($data['password']), 'is_active' => $user->is_active]);

        return response()->json($this->accountPayload($staff->fresh('user')));
    }

    private function accountPayload(Staff $staff): ?array
    {
        $user = $staff->user;

        return $user ? [
            'id' => $user->id,
            'mobile' => $user->mobile,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'roles' => $user->getRoleNames()->values(),
        ] : null;
    }
}
