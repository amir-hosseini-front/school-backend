<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Models\Meeting;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** جلسات معلمان: دستور جلسه، صورت‌جلسه، دعوت‌شدگان و حاضران */
class MeetingController extends CrudController
{
    protected array $searchable = ['title', 'location'];
    protected array $filterable = ['status'];

    protected function model(): string
    {
        return Meeting::class;
    }

    protected function query(): \Illuminate\Database\Eloquent\Builder
    {
        return Meeting::query()->withCount('attendees');
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'date' => ['required', 'date'],
            'start_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'location' => ['nullable', 'string', 'max:150'],
            'agenda' => ['nullable', 'string', 'max:5000'],
            'minutes' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(Meeting::STATUSES)],
        ];
    }

    public function show(int $id): JsonResponse
    {
        $meeting = Meeting::with('attendees:id,first_name,last_name,personnel_code')->findOrFail($id);

        return response()->json($meeting);
    }

    /** تعیین فهرست دعوت‌شدگان و وضعیت حضور */
    public function syncAttendees(Request $request, int $id): JsonResponse
    {
        $meeting = Meeting::findOrFail($id);

        $data = $request->validate([
            'attendees' => ['present', 'array', 'max:500'],
            'attendees.*.staff_id' => ['required', 'integer', Rule::exists('staff', 'id')->where('school_id', SchoolContext::id())],
            'attendees.*.attended' => ['boolean'],
        ]);

        $sync = [];
        foreach ($data['attendees'] as $a) {
            $sync[$a['staff_id']] = ['attended' => (bool) ($a['attended'] ?? false)];
        }

        DB::transaction(fn () => $meeting->attendees()->sync($sync));

        return response()->json($meeting->load('attendees:id,first_name,last_name,personnel_code'));
    }

    protected function saved(Model $record, array $data): void
    {
        if ($record->wasRecentlyCreated && ! $record->created_by) {
            $record->forceFill(['created_by' => auth()->id()])->saveQuietly();
        }
    }
}
