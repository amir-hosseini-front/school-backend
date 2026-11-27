<?php

namespace App\Modules\Grades\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Grades\Support\GradeCalculator;
use App\Modules\Grades\Support\GradesAccess;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Modules\Structure\Models\Term;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    /** روند پیشرفت یک دانش‌آموز: معدل هر ترم، نمره دروس و مقایسه با خودش */
    public function studentProgress(int $id): JsonResponse
    {
        $student = Student::with('grade:id,stage_id')->findOrFail($id);
        abort_unless(GradesAccess::canAccessStudent($student), 403, 'این دانش‌آموز عضو کلاس‌های شما نیست.');

        $scheme = GradeCalculator::scheme($student->grade?->stage_id);
        $school = SchoolContext::id();

        $termIds = DB::table('exam_scores as s')->join('exams as e', 'e.id', '=', 's.exam_id')
            ->when($school, fn ($q) => $q->where('e.school_id', $school))
            ->where('s.student_id', $student->id)->where('e.status', 'approved')
            ->distinct()->pluck('e.term_id');

        $terms = Term::with('academicYear:id,title')->whereIn('id', $termIds)->orderBy('starts_on')->get();

        $series = [];
        $subjectTable = [];
        $yearIds = [];
        foreach ($terms as $term) {
            $res = GradeCalculator::termAverage(GradeCalculator::termRows([$student->id], $term->id)->get($student->id), $scheme);
            $series[] = [
                'term_id' => $term->id,
                'label' => ($term->academicYear?->title ?? '').' — '.$term->title,
                'average' => $res['average'],
            ];
            foreach ($res['finals'] as $subjectId => $final) {
                $subjectTable[$subjectId][$term->id] = $final;
            }
            $yearIds[$term->academic_year_id] = $term->academicYear?->title;
        }

        $names = Subject::whereIn('id', array_keys($subjectTable))->pluck('name', 'id');
        $subjects = collect($subjectTable)->map(fn ($byTerm, $sid) => ['subject_id' => $sid, 'name' => $names[$sid] ?? '—', 'finals' => $byTerm])->sortBy('name')->values();

        $years = [];
        foreach ($yearIds as $yid => $title) {
            $years[] = ['year_id' => $yid, 'title' => $title, 'average' => GradeCalculator::yearAverage($student->id, (int) $yid, $scheme)['average']];
        }
        $overall = $years ? round(collect($years)->pluck('average')->filter(fn ($v) => $v !== null)->avg() ?? 0, $scheme['decimals']) : null;

        $values = array_values(array_filter(array_column($series, 'average'), fn ($v) => $v !== null));
        $n = count($values);

        return response()->json([
            'scheme' => ['max' => $scheme['max'], 'pass' => $scheme['pass'], 'type' => $scheme['type']],
            'series' => $series,
            'subjects' => $subjects,
            'terms' => $terms->map(fn ($t) => ['id' => $t->id, 'title' => $t->title])->values(),
            'years' => $years,
            'overall_average' => $overall,
            'compare' => [
                'current' => $n ? $values[$n - 1] : null,
                'previous' => $n > 1 ? $values[$n - 2] : null,
                'change' => $n > 1 ? round($values[$n - 1] - $values[$n - 2], $scheme['decimals']) : null,
            ],
        ]);
    }

    /** میانگین کلاس، توزیع نمرات و رتبه‌ها برای یک ترم (و در صورت انتخاب، یک درس) */
    public function classStats(Request $request): JsonResponse
    {
        $school = SchoolContext::id();
        $d = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'term_id' => ['required', Rule::exists('terms', 'id')->where('school_id', $school)],
            'subject_id' => ['nullable', 'integer'],
        ]);
        abort_unless(GradesAccess::teaches((int) $d['classroom_id']), 403, 'این کلاس به شما تخصیص داده نشده است.');

        $classroom = Classroom::with('grade:id,stage_id')->findOrFail($d['classroom_id']);
        $scheme = GradeCalculator::scheme($classroom->grade?->stage_id);

        $students = Student::inClassroom($classroom->id)->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'student_code']);
        $rows = GradeCalculator::termRows($students->pluck('id')->map(fn ($v) => (int) $v)->all(), (int) $d['term_id']);

        $values = [];
        foreach ($students as $s) {
            $bySubject = $rows->get($s->id);
            if (! empty($d['subject_id'])) {
                $r = $bySubject?->get((int) $d['subject_id']);
                $values[$s->id] = $r ? GradeCalculator::subjectFinal($r, $scheme)['final'] : null;
            } else {
                $values[$s->id] = GradeCalculator::termAverage($bySubject, $scheme)['average'];
            }
        }

        $present = array_values(array_filter($values, fn ($v) => $v !== null));
        $ranks = GradeCalculator::ranks($values);

        // توزیع در ۵ بازه مساوی از سقف نمره
        $buckets = array_fill(0, 5, 0);
        $max = (float) $scheme['max'] ?: 1;
        foreach ($present as $v) {
            $buckets[min(4, (int) floor($v / $max * 5))]++;
        }

        return response()->json([
            'scheme' => ['max' => $scheme['max'], 'pass' => $scheme['pass']],
            'count' => count($present),
            'average' => $present ? round(array_sum($present) / count($present), $scheme['decimals']) : null,
            'highest' => $present ? max($present) : null,
            'lowest' => $present ? min($present) : null,
            'pass_rate' => $present ? round(count(array_filter($present, fn ($v) => $v >= $scheme['pass'] - 1e-9)) / count($present) * 100, 1) : null,
            'distribution' => $buckets,
            'students' => $students->map(fn ($s) => [
                'student_id' => $s->id,
                'name' => $s->full_name,
                'code' => $s->student_code,
                'value' => $values[$s->id],
                'rank' => $ranks[$s->id] ?? null,
            ])->sortBy(fn ($r) => $r['rank'] ?? 9999)->values(),
        ]);
    }

    /** افت تحصیلی (کاهش نسبت به ترم قبل یا پایین‌تر از حد نصاب) و آزمون‌های جبرانی در انتظار */
    public function alerts(Request $request): JsonResponse
    {
        $school = SchoolContext::id();
        $d = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'drop_percent' => ['nullable', 'numeric', 'min:1', 'max:100'],
        ]);
        abort_unless(GradesAccess::teaches((int) $d['classroom_id']), 403, 'این کلاس به شما تخصیص داده نشده است.');
        $dropPercent = (float) ($d['drop_percent'] ?? 10);

        $classroom = Classroom::with('grade:id,stage_id')->findOrFail($d['classroom_id']);
        $scheme = GradeCalculator::scheme($classroom->grade?->stage_id);
        $students = Student::inClassroom($classroom->id)->where('status', 'active')->get(['id', 'first_name', 'last_name', 'student_code']);

        $decline = [];
        foreach ($students as $s) {
            $termIds = DB::table('exam_scores as e1')->join('exams as e', 'e.id', '=', 'e1.exam_id')
                ->where('e1.student_id', $s->id)->where('e.status', 'approved')->distinct()->pluck('e.term_id');
            $terms = Term::whereIn('id', $termIds)->orderBy('starts_on')->get(['id', 'title']);

            $avgs = [];
            foreach ($terms as $t) {
                $a = GradeCalculator::termAverage(GradeCalculator::termRows([$s->id], $t->id)->get($s->id), $scheme)['average'];
                if ($a !== null) {
                    $avgs[] = ['term' => $t->title, 'average' => $a];
                }
            }
            if (! $avgs) {
                continue;
            }

            $cur = end($avgs);
            $prev = count($avgs) > 1 ? $avgs[count($avgs) - 2] : null;
            $drop = $prev ? ($prev['average'] - $cur['average']) / ($scheme['max'] ?: 1) * 100 : 0;
            $below = $cur['average'] < $scheme['pass'] - 1e-9;

            if ($drop >= $dropPercent || $below) {
                $decline[] = [
                    'student_id' => $s->id,
                    'name' => $s->full_name,
                    'code' => $s->student_code,
                    'current' => $cur['average'],
                    'previous' => $prev['average'] ?? null,
                    'drop_percent' => round(max(0, $drop), 1),
                    'below_pass' => $below,
                ];
            }
        }

        $makeups = DB::table('exam_scores as s')->join('exams as e', 'e.id', '=', 's.exam_id')
            ->where('e.school_id', $school)->where('e.classroom_id', $classroom->id)
            ->where('s.status', 'absent_excused')->where('s.makeup_status', 'pending')
            ->get(['s.student_id', 'e.id as exam_id', 'e.title', 'e.exam_date']);
        $names = $students->keyBy('id');

        return response()->json([
            'decline' => collect($decline)->sortByDesc('drop_percent')->values(),
            'makeups' => $makeups->map(fn ($m) => [
                'student_id' => $m->student_id,
                'name' => $names[$m->student_id]->full_name ?? '#'.$m->student_id,
                'exam_id' => $m->exam_id,
                'title' => $m->title,
                'exam_date' => $m->exam_date,
            ])->values(),
        ]);
    }
}
