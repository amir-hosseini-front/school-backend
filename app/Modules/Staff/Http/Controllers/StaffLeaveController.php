<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffLeave;
use App\Support\Audit\AuditLog;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** مرخصی، مأموریت و تأخیر؛ ثبت درخواست و تأیید/رد */
class StaffLeaveController extends CrudController
{
    protected array $filterable = ['staff_id', 'status', 'type'];
    protected array $with = ['staff:id,first_name,last_name,personnel_code'];

    protected function model(): string
    {
        return StaffLeave::class;
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->whereHas('staff', function (Builder $s) use ($term) {
            $s->where('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%")
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$term}%"]);
        });
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'staff_id' => ['required', Rule::exists('staff', 'id')->where('school_id', SchoolContext::id())],
            'type' => ['required', Rule::in(StaffLeave::TYPES)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:600', 'required_if:type,late'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function saved(Model $record, array $data): void
    {
        if ($record->wasRecentlyCreated && ($staff = Staff::find($record->staff_id))) {
            AuditLog::note($staff, 'leave_requested', ['type' => $record->type, 'starts_on' => (string) $record->starts_on?->format('Y-m-d'), 'ends_on' => (string) $record->ends_on?->format('Y-m-d')]);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->assertPending($id);

        return parent::update($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->assertPending($id);

        return parent::destroy($id);
    }

    /** تأیید یا رد درخواست */
    public function decide(Request $request, int $id): JsonResponse
    {
        $leave = StaffLeave::findOrFail($id);
        abort_unless($leave->status === 'pending', 422, 'این درخواست قبلاً بررسی شده است.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $leave->forceFill([
            'status' => $data['decision'],
            'decided_by' => Auth::id(),
            'decided_at' => now(),
            'decision_note' => $data['note'] ?? null,
        ])->save();

        if ($staff = Staff::find($leave->staff_id)) {
            AuditLog::note($staff, 'leave_'.$data['decision'], ['type' => $leave->type, 'leave_id' => $leave->id]);
        }

        return response()->json($leave->load($this->with));
    }

    private function assertPending(int $id): void
    {
        $leave = StaffLeave::findOrFail($id);
        abort_unless($leave->status === 'pending', 422, 'درخواست بررسی‌شده قابل ویرایش یا حذف نیست.');
    }
}
