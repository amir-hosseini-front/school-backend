<?php

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Services\Models\ClassEnrollment;
use App\Modules\Services\Models\ServiceClass;
use App\Modules\Services\Support\Fees;
use App\Modules\Structure\Models\Classroom;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** کلاس‌های جانبی (ورزشی، هنری، فوق‌برنامه) */
class ClassController extends ResourceController
{
    protected string $model = ServiceClass::class;

    protected array $searchable = ['title'];

    protected array $with = ['teacher:id,first_name,last_name'];

    protected array $filters = ['kind' => 'kind'];

    protected string $orderBy = 'title';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'title' => ['required', 'string', 'max:150'], 'kind' => ['required', 'in:sports,arts,extra'], 'teacher_id' => ['nullable', 'integer', 'exists:staff,id'], 'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'schedule' => ['nullable', 'string', 'max:200'], 'fee' => ['nullable', 'numeric', 'min:0'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'], 'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function present(Model $m): mixed
    {
        $a = $m->toArray();
        $a['enrolled'] = ClassEnrollment::where('class_id', $m->id)->where('status', 'enrolled')->count();
        $a['waitlist'] = ClassEnrollment::where('class_id', $m->id)->where('status', 'waitlist')->count();

        return $a;
    }

    protected function beforeSave(array &$d, ?Model $m, Request $r): void
    {
        if (! empty($d['classroom_id'])) {
            abort_if(Classroom::findOrFail($d['classroom_id'])->type === 'main', 422, 'کلاس اصلی را نمی‌توان به کلاس جانبی وصل کرد.');
        }
    }

    /** عضویت در فهرست دانش‌آموزان کلاس فوق‌برنامه (برای حضور و غیاب در دفتر کلاسی) */
    private static function roster(?int $classroomId, int $studentId, bool $in): void
    {
        if (! $classroomId) {
            return;
        }
        DB::table('classroom_student')->where('classroom_id', $classroomId)->where('student_id', $studentId)->delete();
        if ($in) {
            DB::table('classroom_student')->insert(['classroom_id' => $classroomId, 'student_id' => $studentId]);
        }
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(ClassEnrollment::where('class_id', $m->id)->where('status', '!=', 'cancelled')->exists(), 409, 'در این کلاس ثبت‌نام وجود دارد؛ آن را غیرفعال کنید.');
    }

    public static function enroll(int $classId, int $studentId, bool $charge = true): ClassEnrollment
    {
        return DB::transaction(function () use ($classId, $studentId, $charge) {
            $c = ServiceClass::lockForUpdate()->findOrFail($classId);
            abort_unless($c->is_active, 422, 'این کلاس فعال نیست.');
            $e = ClassEnrollment::where('class_id', $c->id)->where('student_id', $studentId)->first();
            abort_if($e && $e->status !== 'cancelled', 422, 'این دانش‌آموز قبلاً ثبت‌نام شده است.');
            $full = $c->capacity && ClassEnrollment::where('class_id', $c->id)->where('status', 'enrolled')->count() >= $c->capacity;
            $status = $full ? 'waitlist' : 'enrolled';
            $feeId = (! $full && $charge) ? Fees::charge($studentId, 'کلاس جانبی — '.$c->title, (float) $c->fee) : null;

            self::roster($c->classroom_id, $studentId, $status === 'enrolled');

            return $e ? tap($e)->update(['status' => $status, 'student_fee_id' => $feeId]) : ClassEnrollment::create(['class_id' => $c->id, 'student_id' => $studentId, 'status' => $status, 'student_fee_id' => $feeId]);
        });
    }

    /** لغو و ارتقای نفر اول لیست انتظار (با ثبت هزینه برای او) */
    public static function cancel(ClassEnrollment $e): void
    {
        DB::transaction(function () use ($e) {
            $was = $e->status;
            Fees::cancel($e->student_fee_id);
            $e->update(['status' => 'cancelled', 'student_fee_id' => null]);
            self::roster(ServiceClass::find($e->class_id)?->classroom_id, $e->student_id, false);
            if ($was === 'enrolled') {
                $next = ClassEnrollment::where('class_id', $e->class_id)->where('status', 'waitlist')->orderBy('id')->first();
                if ($next) {
                    $cls = ServiceClass::find($e->class_id);
                    $next->update(['status' => 'enrolled', 'student_fee_id' => Fees::charge($next->student_id, 'کلاس جانبی — '.$cls->title, (float) $cls->fee)]);
                    self::roster($cls->classroom_id, $next->student_id, true);
                }
            }
        });
    }

    public function enrollments(int $id): JsonResponse
    {
        $c = ServiceClass::findOrFail($id);
        $rows = ClassEnrollment::with('student:id,first_name,last_name,student_code')->where('class_id', $c->id)->orderBy('id')->get();

        return response()->json(['class' => $this->present($c), 'data' => $rows]);
    }

    public function addEnrollment(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['student_id' => ['required', 'integer', 'exists:students,id'], 'charge_fee' => ['nullable', 'boolean']]);

        return response()->json(self::enroll($id, $d['student_id'], $request->boolean('charge_fee', true))->load('student:id,first_name,last_name'), 201);
    }

    public function updateEnrollment(Request $request, int $enrollmentId): JsonResponse
    {
        $e = ClassEnrollment::findOrFail($enrollmentId);
        $request->validate(['status' => ['required', 'in:cancelled']]);
        self::cancel($e);

        return response()->json($e->fresh());
    }
}
