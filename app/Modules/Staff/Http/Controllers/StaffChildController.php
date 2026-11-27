<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffQualification;
use App\Modules\Staff\Models\StaffResponsibility;
use App\Modules\Staff\Models\StaffTraining;
use App\Support\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** مدارک تحصیلی، مسئولیت‌ها و آموزش‌های ضمن خدمت یک کارمند */
class StaffChildController extends Controller
{
    private const MAP = [
        'qualifications' => StaffQualification::class,
        'responsibilities' => StaffResponsibility::class,
        'trainings' => StaffTraining::class,
    ];

    public function store(Request $request, int $id, string $relation): JsonResponse
    {
        $staff = Staff::findOrFail($id);
        $data = $request->validate($this->rules($relation));

        $record = $this->model($relation)::create($data + ['staff_id' => $staff->id]);
        AuditLog::note($staff, "{$relation}_added", ['id' => $record->id]);

        return response()->json($staff->{$relation}()->get(), 201);
    }

    public function update(Request $request, int $id, string $relation, int $childId): JsonResponse
    {
        $staff = Staff::findOrFail($id);
        $record = $staff->{$relation}()->where('id', $childId)->firstOrFail();

        $record->update($request->validate($this->rules($relation)));
        AuditLog::note($staff, "{$relation}_updated", ['id' => $record->id]);

        return response()->json($staff->{$relation}()->get());
    }

    public function destroy(int $id, string $relation, int $childId): JsonResponse
    {
        $staff = Staff::findOrFail($id);
        $this->model($relation); // اعتبارسنجی نام رابطه
        $staff->{$relation}()->where('id', $childId)->firstOrFail()->delete();
        AuditLog::note($staff, "{$relation}_deleted", ['id' => $childId]);

        return response()->json(null, 204);
    }

    private function model(string $relation): string
    {
        return self::MAP[$relation] ?? abort(404);
    }

    private function rules(string $relation): array
    {
        $this->model($relation);

        return match ($relation) {
            'qualifications' => [
                'level' => ['required', Rule::in(StaffQualification::LEVELS)],
                'field' => ['nullable', 'string', 'max:150'],
                'institution' => ['nullable', 'string', 'max:150'],
                'graduated_year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ],
            'responsibilities' => [
                'title' => ['required', 'string', 'max:150'],
                'description' => ['nullable', 'string', 'max:2000'],
                'starts_on' => ['nullable', 'date'],
                'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            ],
            'trainings' => [
                'title' => ['required', 'string', 'max:200'],
                'provider' => ['nullable', 'string', 'max:150'],
                'hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
                'completed_on' => ['nullable', 'date'],
                'certificate_no' => ['nullable', 'string', 'max:60'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ],
        };
    }
}
