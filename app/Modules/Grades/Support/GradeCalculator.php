<?php

namespace App\Modules\Grades\Support;

use App\Modules\Grades\Models\GradingScheme;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Modules\Structure\Models\Term;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * محاسبه نمره درس، معدل ترم/سال/کل.
 *
 * نمره درس (در یک ترم) = میانگین وزنی (نمره ÷ حداکثر نمره آزمون) × وزن آزمون، ضرب‌شده در سقف معیار.
 *  - فقط آزمون‌های «تأییدشده» حساب می‌شوند.
 *  - غیبت غیرموجه = صفر؛ غیبت موجه = حساب نمی‌شود تا آزمون جبرانی برگزار شود (درس «ناقص» است)؛ معاف = حساب نمی‌شود.
 * معدل = میانگین نمره درس‌ها با وزن «تعداد واحد» درس (اگر خالی بود ۱).
 */
final class GradeCalculator
{
    private static array $schemes = [];

    /** معیار نمره‌دهی مقطع (یا پیش‌فرض مدرسه، یا ۰ تا ۲۰ با قبولی ۱۰) */
    public static function scheme(?int $stageId): array
    {
        $key = (SchoolContext::id() ?? 0).':'.($stageId ?? 0);
        if (isset(self::$schemes[$key])) {
            return self::$schemes[$key];
        }

        $scheme = ($stageId ? GradingScheme::with('levels')->where('stage_id', $stageId)->first() : null)
            ?? GradingScheme::with('levels')->whereNull('stage_id')->first();

        return self::$schemes[$key] = $scheme ? [
            'id' => $scheme->id,
            'name' => $scheme->name,
            'type' => $scheme->type,
            'min' => $scheme->min_score,
            'max' => $scheme->max_score,
            'pass' => $scheme->pass_mark,
            'decimals' => $scheme->decimals,
            'levels' => $scheme->levels->map(fn ($l) => ['id' => $l->id, 'label' => $l->label, 'value' => $l->value])->values()->all(),
        ] : ['id' => null, 'name' => 'پیش‌فرض', 'type' => 'numeric', 'min' => 0.0, 'max' => 20.0, 'pass' => 10.0, 'decimals' => 2, 'levels' => []];
    }

    public static function stageIdOfClassroom(?int $classroomId): ?int
    {
        if (! $classroomId) {
            return null;
        }

        return Classroom::with('grade:id,stage_id')->find($classroomId)?->grade?->stage_id;
    }

    /** برچسب سطح توصیفی برای یک مقدار عددی */
    public static function levelLabel(?float $value, array $scheme): ?string
    {
        if ($value === null || $scheme['type'] === 'numeric' || ! $scheme['levels']) {
            return null;
        }

        $levels = collect($scheme['levels'])->sortByDesc('value')->values();
        foreach ($levels as $level) {
            if ($value >= $level['value'] - 1e-9) {
                return $level['label'];
            }
        }

        return $levels->last()['label'];
    }

    /**
     * همه ردیف‌های نمره تأییدشده چند دانش‌آموز در یک ترم (با یک کوئری).
     * @param int[] $studentIds
     * @return Collection<int, Collection<int, Collection>> studentId => subjectId => rows
     */
    public static function termRows(array $studentIds, int $termId): Collection
    {
        if (! $studentIds) {
            return collect();
        }

        $school = SchoolContext::id();

        $rows = DB::table('exam_scores as s')
            ->join('exams as e', 'e.id', '=', 's.exam_id')
            ->when($school, fn ($q) => $q->where('e.school_id', $school))
            ->where('e.term_id', $termId)
            ->where('e.status', 'approved')
            ->whereIn('s.student_id', $studentIds)
            ->get([
                's.student_id', 's.score', 's.status', 's.makeup_status',
                'e.id as exam_id', 'e.subject_id', 'e.title', 'e.max_score', 'e.weight', 'e.period', 'e.exam_date',
            ]);

        return $rows->groupBy('student_id')->map(fn ($g) => $g->groupBy('subject_id'));
    }

    /** نمره یک درس از ردیف‌های همان درس */
    public static function subjectFinal(Collection $rows, array $scheme, string $period = 'all'): array
    {
        $sum = 0.0;
        $weights = 0.0;
        $pending = 0;
        $items = [];

        foreach ($rows as $r) {
            if ($period === 'midterm' && $r->period !== 'midterm') {
                continue;
            }

            $max = (float) $r->max_score ?: 1.0;
            $weight = (float) $r->weight;
            $ratio = null;

            if ($r->status === 'scored' && $r->score !== null) {
                $ratio = (float) $r->score / $max;
            } elseif ($r->status === 'absent_unexcused') {
                $ratio = 0.0;
            } elseif ($r->status === 'absent_excused') {
                $pending++;
            }

            if ($ratio !== null) {
                $sum += $ratio * $weight;
                $weights += $weight;
            }

            $items[] = [
                'exam_id' => $r->exam_id,
                'title' => $r->title,
                'score' => $r->score !== null ? (float) $r->score : null,
                'max' => $max,
                'weight' => $weight,
                'status' => $r->status,
                'makeup_status' => $r->makeup_status,
                'period' => $r->period,
            ];
        }

        return [
            'final' => $weights > 0 ? round($sum / $weights * $scheme['max'], $scheme['decimals']) : null,
            'items' => $items,
            'pending' => $pending,
            'complete' => $pending === 0,
        ];
    }

    /**
     * میانگین وزنی نمره درس‌ها با وزن تعداد واحد.
     * @param array<int, float|null> $finals subjectId => نمره
     * @param array<int, float> $credits subjectId => واحد
     */
    public static function average(array $finals, array $credits, int $decimals = 2): ?float
    {
        $sum = 0.0;
        $weights = 0.0;
        foreach ($finals as $subjectId => $final) {
            if ($final === null) {
                continue;
            }
            $w = (float) ($credits[$subjectId] ?? 1) ?: 1.0;
            $sum += $final * $w;
            $weights += $w;
        }

        return $weights > 0 ? round($sum / $weights, $decimals) : null;
    }

    /** @return array<int, float> subjectId => واحد (حداقل ۱) */
    public static function credits(array $subjectIds): array
    {
        return Subject::whereIn('id', $subjectIds)->get(['id', 'credits'])
            ->mapWithKeys(fn ($s) => [(int) $s->id => (float) ($s->credits ?: 1)])->all();
    }

    /** معدل ترم یک دانش‌آموز از ردیف‌های همان دانش‌آموز (subjectId => rows) */
    public static function termAverage(?Collection $bySubject, array $scheme, string $period = 'all'): array
    {
        if (! $bySubject || $bySubject->isEmpty()) {
            return ['average' => null, 'finals' => []];
        }

        $finals = [];
        foreach ($bySubject as $subjectId => $rows) {
            $finals[(int) $subjectId] = self::subjectFinal($rows, $scheme, $period)['final'];
        }

        return ['average' => self::average($finals, self::credits(array_keys($finals)), $scheme['decimals']), 'finals' => $finals];
    }

    /** معدل یک سال تحصیلی: میانگین نمره هر درس در ترم‌ها، سپس وزن واحد */
    public static function yearAverage(int $studentId, int $yearId, array $scheme): array
    {
        $perSubject = [];
        foreach (Term::where('academic_year_id', $yearId)->pluck('id') as $termId) {
            $bySubject = self::termRows([$studentId], (int) $termId)->get($studentId);
            foreach ($bySubject ?? [] as $subjectId => $rows) {
                $final = self::subjectFinal($rows, $scheme)['final'];
                if ($final !== null) {
                    $perSubject[(int) $subjectId][] = $final;
                }
            }
        }

        $finals = array_map(fn ($a) => round(array_sum($a) / count($a), $scheme['decimals']), $perSubject);

        return ['average' => self::average($finals, self::credits(array_keys($finals)), $scheme['decimals']), 'subjects' => $finals];
    }

    /** رتبه هر دانش‌آموز بر اساس مقدار (بیشتر = رتبه بهتر؛ مساوی‌ها رتبه یکسان) */
    public static function ranks(array $valuesByStudent): array
    {
        $ranks = [];
        foreach ($valuesByStudent as $id => $value) {
            if ($value === null) {
                continue;
            }
            $ranks[$id] = 1 + count(array_filter($valuesByStudent, fn ($v) => $v !== null && $v > $value + 1e-9));
        }

        return $ranks;
    }
}
