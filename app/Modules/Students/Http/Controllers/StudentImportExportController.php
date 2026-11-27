<?php

namespace App\Modules\Students\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Grade;
use App\Modules\Students\Models\Student;
use App\Support\Digits;
use App\Support\Jalali;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ورود گروهی از CSV و خروجی CSV.
 * (فایل Excel را در اکسل با «Save As → CSV UTF-8» ذخیره کنید.)
 */
class StudentImportExportController extends Controller
{
    private const COLUMNS = [
        'first_name', 'last_name', 'father_name', 'national_id', 'student_code', 'file_number',
        'gender', 'birth_date', 'mobile', 'phone', 'address', 'field_of_study',
        'status', 'grade', 'classroom', 'enrolled_on',
    ];

    private const MAX_ROWS = 2000;

    private const GENDERS = [
        'male' => 'male', 'm' => 'male', 'پسر' => 'male', 'مرد' => 'male',
        'female' => 'female', 'f' => 'female', 'دختر' => 'female', 'زن' => 'female',
    ];

    private const STATUSES = [
        'active' => 'active', 'فعال' => 'active',
        'transferred' => 'transferred', 'انتقال‌یافته' => 'transferred', 'انتقالی' => 'transferred',
        'graduated' => 'graduated', 'فارغ‌التحصیل' => 'graduated',
        'dropped' => 'dropped', 'ترک تحصیل' => 'dropped',
    ];

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS);
            fputcsv($out, ['علی', 'رضایی', 'محمد', '0012345678', '', '', 'male', '1390/05/12', '09121234567', '', 'تهران', '', 'active', 'پایه هفتم', '701', '1404/07/01']);
            fclose($out);
        }, 'students-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = Student::query()->with(['grade:id,name', 'classroom:id,name']);

        if ($term = trim((string) $request->query('search', ''))) {
            $term = Digits::toLatin($term);
            $query->where(function ($w) use ($term) {
                foreach (['first_name', 'last_name', 'student_code', 'national_id', 'mobile', 'file_number'] as $c) {
                    $w->orWhere($c, 'like', "%{$term}%");
                }
                $w->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$term}%"]);
            });
        }
        foreach (['status', 'gender', 'current_grade_id', 'current_classroom_id'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS);

            $query->chunkById(500, function ($students) use ($out) {
                foreach ($students as $s) {
                    fputcsv($out, array_map([$this, 'safeCell'], [
                        $s->first_name, $s->last_name, $s->father_name, $s->national_id, $s->student_code, $s->file_number,
                        $s->gender, $s->birth_date?->format('Y-m-d'), $s->mobile, $s->phone, $s->address, $s->field_of_study,
                        $s->status, $s->grade?->name, $s->classroom?->name, $s->enrolled_on?->format('Y-m-d'),
                    ]));
                }
            });

            fclose($out);
        }, 'students.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request): JsonResponse
    {
        $school = SchoolContext::id();
        abort_unless($school, 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $header = fgetcsv($handle, 0, $delimiter) ?: [];
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);

        foreach (['first_name', 'last_name', 'gender'] as $required) {
            if (! in_array($required, $header, true)) {
                fclose($handle);
                abort(422, "ستون «{$required}» در فایل پیدا نشد. از فایل نمونه استفاده کنید.");
            }
        }

        $grades = Grade::pluck('id', 'name');
        $classrooms = Classroom::get(['id', 'name', 'grade_id'])->groupBy('name');

        $created = 0;
        $failed = [];
        $line = 1;

        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if ($line - 1 > self::MAX_ROWS) {
                $failed[] = ['line' => $line, 'errors' => ['حداکثر '.self::MAX_ROWS.' ردیف در هر بار ورود پذیرفته می‌شود.']];
                break;
            }
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }

            $row = [];
            foreach ($header as $i => $key) {
                $row[$key] = isset($cells[$i]) ? trim((string) $cells[$i]) : null;
            }

            [$data, $errors] = $this->mapRow($row, $grades, $classrooms, $school);

            if ($errors) {
                $failed[] = ['line' => $line, 'errors' => $errors];
                continue;
            }

            try {
                Student::create($data);
                $created++;
            } catch (\Throwable $e) {
                $failed[] = ['line' => $line, 'errors' => ['ثبت این ردیف انجام نشد.']];
            }
        }

        fclose($handle);

        return response()->json(['created' => $created, 'failed' => $failed]);
    }

    /** @return array{0: array, 1: string[]} */
    private function mapRow(array $row, $grades, $classrooms, int $school): array
    {
        $errors = [];
        $get = fn (string $k) => ($row[$k] ?? '') === '' ? null : $row[$k];

        $gender = self::GENDERS[mb_strtolower((string) $get('gender'))] ?? null;
        $status = $get('status') === null ? 'active' : (self::STATUSES[mb_strtolower((string) $get('status'))] ?? null);

        $birth = Jalali::parseToIso($get('birth_date'));
        $enrolled = Jalali::parseToIso($get('enrolled_on'));
        if ($birth === false) $errors[] = 'تاریخ تولد معتبر نیست.';
        if ($enrolled === false) $errors[] = 'تاریخ ثبت‌نام معتبر نیست.';
        if (! $gender) $errors[] = 'جنسیت معتبر نیست (male/female یا پسر/دختر).';
        if (! $status) $errors[] = 'وضعیت معتبر نیست.';

        $gradeId = null;
        if ($name = $get('grade')) {
            $gradeId = $grades[$name] ?? null;
            if (! $gradeId) $errors[] = "پایه «{$name}» پیدا نشد.";
        }

        $classroomId = null;
        if ($name = $get('classroom')) {
            $matches = $classrooms[$name] ?? collect();
            $classroom = $gradeId ? $matches->firstWhere('grade_id', $gradeId) : $matches->first();
            if (! $classroom) {
                $errors[] = "کلاس «{$name}» پیدا نشد.";
            } else {
                $classroomId = $classroom->id;
                $gradeId ??= $classroom->grade_id;
            }
        }

        $data = [
            'first_name' => $get('first_name'),
            'last_name' => $get('last_name'),
            'father_name' => $get('father_name'),
            'national_id' => Digits::toLatin($get('national_id')),
            'student_code' => Digits::toLatin($get('student_code')),
            'file_number' => Digits::toLatin($get('file_number')),
            'gender' => $gender,
            'birth_date' => $birth ?: null,
            'mobile' => Digits::toLatin($get('mobile')),
            'phone' => Digits::toLatin($get('phone')),
            'address' => $get('address'),
            'field_of_study' => $get('field_of_study'),
            'status' => $status,
            'current_grade_id' => $gradeId,
            'current_classroom_id' => $classroomId,
            'enrolled_on' => $enrolled ?: null,
        ];

        $validator = Validator::make($data, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'father_name' => ['nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'digits:10', Rule::unique('students', 'national_id')->where('school_id', $school)],
            'student_code' => ['nullable', 'string', 'max:30', Rule::unique('students', 'student_code')->where('school_id', $school)],
            'mobile' => ['nullable', 'regex:/^09\d{9}$/'],
        ], [], ['first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'national_id' => 'کد ملی', 'student_code' => 'کد دانش‌آموزی', 'mobile' => 'موبایل']);

        if ($validator->fails()) {
            $errors = array_merge($errors, $validator->errors()->all());
        }

        return [$data, $errors];
    }

    /** جلوگیری از اجرای فرمول در اکسل (CSV injection) */
    private function safeCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
