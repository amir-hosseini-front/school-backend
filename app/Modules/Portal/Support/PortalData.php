<?php

namespace App\Modules\Portal\Support;

use App\Models\User;
use App\Modules\Attendance\Models\AbsenceRequest;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Grades\Models\ReportCard;
use App\Modules\Homework\Models\Homework;
use App\Modules\Homework\Models\HomeworkSubmission;
use App\Modules\OnlineExam\Models\Exam as OnlineExam;
use App\Modules\Portal\Models\Camp;
use App\Modules\Portal\Models\CampConsent;
use App\Modules\Portal\Models\PortalRequest;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** داده‌های تجمیعی پنل دانش‌آموز و والدین (نمرات، حضور، تکالیف، اعلان‌ها و سوابق) */
final class PortalData
{
    /** @param Collection<int, Student> $students */
    public static function studentsPayload(Collection $students): array
    {
        return $students->map(fn (Student $s) => [
            'id' => $s->id,
            'full_name' => $s->full_name,
            'student_code' => $s->student_code,
            'photo_url' => $s->photo_url,
            'classroom' => self::classroomName($s),
            'grade' => $s->grade?->name,
        ])->values()->all();
    }

    public static function classroomName(Student $s): ?string
    {
        return $s->classroom?->name;
    }

    /** خلاصه وضعیت یک دانش‌آموز برای کارت‌های پنل */
    public static function summary(Student $s, ?User $user = null): array
    {
        $att = self::attendanceSummary($s, 30);
        $hw = self::homeworkSummary($s);

        return [
            'attendance_rate' => $att['rate'],
            'absences_month' => $att['absent'],
            'late_month' => $att['late'],
            'pending_homework' => $hw['pending'],
            'overdue_homework' => $hw['overdue'],
            'unread_messages' => self::unreadMessages($user),
            'open_requests' => PortalRequest::where('student_id', $s->id)->where('status', 'pending')->count(),
            'pending_consents' => CampConsent::where('student_id', $s->id)->count() === 0
                ? self::campsFor($s)->where('status', 'published')->count()
                : self::pendingConsents($s),
            'gpa' => self::gpa($s),
        ];
    }

    public static function gpa(Student $s): ?float
    {
        $rows = self::scoreRows($s, 200);
        $sum = 0.0;
        $weights = 0.0;
        foreach ($rows as $r) {
            if ($r->score === null || (float) $r->max_score <= 0) {
                continue;
            }
            $w = max(0.1, (float) $r->weight);
            $sum += ((float) $r->score / (float) $r->max_score) * 20 * $w;
            $weights += $w;
        }

        return $weights > 0 ? round($sum / $weights, 2) : null;
    }

    /** ردیف‌های نمره تأییدشده با نام درس/آزمون */
    public static function scoreRows(Student $s, int $limit = 100): Collection
    {
        return DB::table('exam_scores as sc')
            ->join('exams as e', 'e.id', '=', 'sc.exam_id')
            ->join('subjects as sub', 'sub.id', '=', 'e.subject_id')
            ->leftJoin('terms as t', 't.id', '=', 'e.term_id')
            ->leftJoin('assessment_types as at', 'at.id', '=', 'e.assessment_type_id')
            ->where('sc.student_id', $s->id)
            ->where('e.status', 'approved')
            ->orderByDesc('e.exam_date')
            ->orderByDesc('sc.id')
            ->limit($limit)
            ->select([
                'sc.id', 'sc.score', 'sc.status as score_status', 'sc.note',
                'e.id as exam_id', 'e.title as exam_title', 'e.exam_date', 'e.max_score', 'e.weight', 'e.period',
                'sub.name as subject', 't.title as term', 'at.name as assessment_type',
            ])
            ->get();
    }

    public static function grades(Student $s): array
    {
        $rows = self::scoreRows($s);

        $bySubject = [];
        foreach ($rows as $r) {
            if ($r->score === null || (float) $r->max_score <= 0) {
                continue;
            }
            $key = $r->subject;
            $bySubject[$key] ??= ['subject' => $key, 'total' => 0.0, 'count' => 0];
            $bySubject[$key]['total'] += ((float) $r->score / (float) $r->max_score) * 20;
            $bySubject[$key]['count']++;
        }

        $subjects = array_values(array_map(fn ($x) => [
            'subject' => $x['subject'],
            'average' => round($x['total'] / max(1, $x['count']), 2),
            'count' => $x['count'],
        ], $bySubject));
        usort($subjects, fn ($a, $b) => strcmp($a['subject'], $b['subject']));

        $cards = ReportCard::with('shares')
            ->where('student_id', $s->id)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(fn (ReportCard $c) => [
                'id' => $c->id,
                'kind' => $c->kind,
                'term' => $c->term_id,
                'is_current' => (bool) $c->is_current,
                'issued_at' => $c->issued_at?->toIso8601String(),
                'average' => $c->data['average'] ?? $c->data['gpa'] ?? null,
                'has_public_link' => $c->shares->isNotEmpty(),
            ])->values()->all();

        return [
            'student' => self::studentBrief($s),
            'exams' => $rows->map(fn ($r) => [
                'id' => $r->exam_id,
                'score_id' => $r->id,
                'subject' => $r->subject,
                'title' => $r->exam_title,
                'assessment_type' => $r->assessment_type,
                'term' => $r->term,
                'period' => $r->period,
                'date' => $r->exam_date ? Carbon::parse($r->exam_date)->toDateString() : null,
                'score' => $r->score !== null ? (float) $r->score : null,
                'max_score' => (float) $r->max_score,
                'normalized' => $r->score !== null && (float) $r->max_score > 0 ? round(((float) $r->score / (float) $r->max_score) * 20, 2) : null,
                'status' => $r->score_status,
                'note' => $r->note,
            ])->values()->all(),
            'by_subject' => $subjects,
            'report_cards' => $cards,
            'gpa' => self::gpa($s),
        ];
    }

    public static function attendanceSummary(Student $s, int $days = 30): array
    {
        $from = Carbon::today()->subDays($days - 1);
        $counts = ['present' => 0, 'late' => 0, 'excused' => 0, 'unexcused' => 0];

        $rows = DailyAttendance::where('student_id', $s->id)
            ->where('subject_type', 'student')
            ->whereDate('attendance_date', '>=', $from)
            ->get(['status']);

        foreach ($rows as $r) {
            if (isset($counts[$r->status])) {
                $counts[$r->status]++;
            }
        }

        $total = array_sum($counts);
        $absent = $counts['excused'] + $counts['unexcused'];

        return $counts + [
            'total' => $total,
            'absent' => $absent,
            'rate' => $total > 0 ? round((($counts['present'] + $counts['late']) / $total) * 100, 1) : null,
        ];
    }

    public static function attendance(Student $s, ?string $from = null, ?string $to = null): array
    {
        $from ??= Carbon::today()->subDays(59)->toDateString();
        $to ??= Carbon::today()->toDateString();

        $records = DailyAttendance::where('student_id', $s->id)
            ->where('subject_type', 'student')
            ->whereDate('attendance_date', '>=', $from)
            ->whereDate('attendance_date', '<=', $to)
            ->orderByDesc('attendance_date')
            ->limit(400)
            ->get()
            ->map(fn (DailyAttendance $a) => [
                'date' => $a->attendance_date?->format('Y-m-d'),
                'status' => $a->status,
                'arrival_time' => $a->arrival_time,
                'departure_time' => $a->departure_time,
                'late_minutes' => $a->late_minutes,
                'early_leave' => (bool) $a->early_leave,
                'reason' => $a->reason,
            ])->values()->all();

        $requests = AbsenceRequest::where('student_id', $s->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (AbsenceRequest $r) => [
                'id' => $r->id,
                'from_date' => $r->from_date?->format('Y-m-d'),
                'to_date' => $r->to_date?->format('Y-m-d'),
                'reason' => $r->reason,
                'status' => $r->status,
                'channel' => $r->channel,
                'decision_note' => $r->decision_note,
            ])->values()->all();

        return [
            'student' => self::studentBrief($s),
            'summary' => self::attendanceSummary($s, 30),
            'records' => $records,
            'requests' => $requests,
            'range' => ['from' => $from, 'to' => $to],
        ];
    }

    /** تکالیف و آزمون‌های پیش‌رو و در جریان */
    public static function tasks(Student $s): array
    {
        $classroomIds = $s->classroomIds() ?: [0];

        $homework = Homework::query()
            ->where(function ($w) use ($s, $classroomIds) {
                $w->where(fn ($c) => $c->where('target', 'class')->whereIn('classroom_id', $classroomIds))
                    ->orWhereIn('id', DB::table('homework_students')->where('student_id', $s->id)->select('homework_id'));
            })
            ->whereDate('due_at', '>=', Carbon::today()->subDays(60))
            ->with(['subject:id,name', 'staff:id,first_name,last_name'])
            ->orderBy('due_at')
            ->limit(120)
            ->get();

        $subs = HomeworkSubmission::where('student_id', $s->id)
            ->whereIn('homework_id', $homework->pluck('id'))
            ->get()->keyBy('homework_id');

        $hw = $homework->map(function (Homework $h) use ($subs) {
            $sub = $subs->get($h->id);
            $state = $sub?->status ?? (now()->gt($h->due_at) ? 'overdue' : 'not_done');

            return [
                'id' => $h->id,
                'title' => $h->title,
                'subject' => $h->subject?->name,
                'teacher' => $h->staff?->full_name,
                'due_at' => $h->due_at?->toIso8601String(),
                'state' => $state,
                'score' => $sub?->status === 'reviewed' ? $sub->score : null,
                'max_score' => $h->max_score,
            ];
        })->values()->all();

        $exams = OnlineExam::where('is_published', true)
            ->where('starts_at', '>=', now()->subDay())
            ->where(function ($w) use ($s, $classroomIds) {
                $w->where(fn ($c) => $c->where('target', 'class')->whereIn('classroom_id', $classroomIds))
                    ->orWhereIn('id', DB::table('online_exam_students')->where('student_id', $s->id)->select('exam_id'));
            })
            ->with(['subject:id,name', 'staff:id,first_name,last_name'])
            ->orderBy('starts_at')
            ->limit(50)
            ->get()
            ->map(fn (OnlineExam $e) => [
                'id' => $e->id,
                'title' => $e->title,
                'subject' => $e->subject?->name,
                'teacher' => $e->staff?->full_name,
                'starts_at' => $e->starts_at?->toIso8601String(),
                'ends_at' => $e->ends_at?->toIso8601String(),
                'duration_minutes' => $e->duration_minutes,
                'mode' => $e->mode,
            ])->values()->all();

        return ['student' => self::studentBrief($s), 'homework' => $hw, 'exams' => $exams];
    }

    public static function homeworkSummary(Student $s): array
    {
        $tasks = self::tasks($s);
        $pending = 0;
        $overdue = 0;
        foreach ($tasks['homework'] as $h) {
            if (in_array($h['state'], ['submitted', 'reviewed'], true)) {
                continue;
            }
            if ($h['state'] === 'overdue') {
                $overdue++;
            } elseif (in_array($h['state'], ['not_done', 'needs_revision'], true)) {
                $pending++;
            }
        }

        return ['pending' => $pending, 'overdue' => $overdue];
    }

    /** اردوهای قابل مشاهده برای دانش‌آموز (کلاسی یا مدرسه‌ای) */
    public static function campsFor(Student $s): Collection
    {
        return Camp::whereIn('status', ['published', 'closed'])
            ->where(function ($w) use ($s) {
                $w->whereNull('classroom_id')->orWhere('classroom_id', $s->current_classroom_id);
            })
            ->where(fn ($w) => $w->whereNull('grade_id')->orWhere('grade_id', $s->current_grade_id))
            ->orderByDesc('starts_at')
            ->get();
    }

    public static function pendingConsents(Student $s): int
    {
        return self::campsFor($s)->where('status', 'published')->count() - CampConsent::where('student_id', $s->id)->count();
    }

    public static function unreadMessages(?User $user): int
    {
        if (! $user || ! class_exists(\App\Modules\Comms\Models\Delivery::class)) {
            return 0;
        }

        return \App\Modules\Comms\Models\Delivery::where('user_id', $user->id)
            ->where('channel', 'inapp')
            ->whereNull('read_at')
            ->count();
    }

    public static function studentBrief(Student $s): array
    {
        return [
            'id' => $s->id,
            'full_name' => $s->full_name,
            'student_code' => $s->student_code,
            'photo_url' => $s->photo_url,
            'classroom' => $s->classroom?->name,
            'grade' => $s->grade?->name,
            'mobile' => $s->mobile,
        ];
    }

    /** خط زمانی ارتباطات مدرسه با این خانواده */
    public static function history(User $user, Collection $students): array
    {
        $ids = $students->pluck('id')->all();
        $out = [];

        if (class_exists(\App\Modules\Comms\Models\Delivery::class)) {
            $rows = \App\Modules\Comms\Models\Delivery::where('user_id', $user->id)
                ->orderByDesc('id')->limit(60)->get();
            foreach ($rows as $d) {
                $out[] = [
                    'at' => $d->created_at?->toIso8601String(),
                    'kind' => 'message',
                    'title' => $d->title,
                    'body' => $d->body,
                    'meta' => $d->channel,
                    'status' => $d->read_at ? 'read' : 'unread',
                ];
            }

            $threads = DB::table('comm_threads as t')
                ->join('comm_thread_users as u', 'u.thread_id', '=', 't.id')
                ->where('u.user_id', $user->id)
                ->orderByDesc('t.last_message_at')
                ->limit(30)
                ->select(['t.id', 't.subject', 't.last_message_at'])
                ->get();
            foreach ($threads as $t) {
                $out[] = [
                    'at' => $t->last_message_at ? Carbon::parse($t->last_message_at)->toIso8601String() : null,
                    'kind' => 'thread',
                    'title' => 'گفتگو: '.$t->subject,
                    'body' => null,
                    'meta' => null,
                    'status' => null,
                ];
            }

            $meetings = DB::table('comm_meetings')
                ->whereIn('student_id', $ids ?: [0])
                ->whereIn('status', ['booked', 'done'])
                ->orderByDesc('date')
                ->limit(20)
                ->select(['id', 'date', 'start_time', 'status', 'purpose'])
                ->get();
            foreach ($meetings as $m) {
                $out[] = [
                    'at' => Carbon::parse($m->date.' '.$m->start_time)->toIso8601String(),
                    'kind' => 'meeting',
                    'title' => 'جلسه ملاقات'.($m->purpose ? ': '.$m->purpose : ''),
                    'body' => null,
                    'meta' => $m->status,
                    'status' => $m->status,
                ];
            }
        }

        foreach (PortalRequest::whereIn('student_id', $ids ?: [0])->orderByDesc('id')->limit(40)->get() as $r) {
            $out[] = [
                'at' => $r->created_at?->toIso8601String(),
                'kind' => 'request',
                'title' => 'درخواست: '.$r->subject,
                'body' => $r->decision_note,
                'meta' => $r->type,
                'status' => $r->status,
            ];
        }

        foreach (CampConsent::whereIn('student_id', $ids ?: [0])->orderByDesc('id')->limit(40)->get() as $c) {
            $out[] = [
                'at' => $c->signed_at?->toIso8601String(),
                'kind' => 'consent',
                'title' => 'رضایت‌نامه اردو',
                'body' => $c->note,
                'meta' => $c->signed_name,
                'status' => $c->decision,
            ];
        }

        usort($out, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));

        return array_slice($out, 0, 100);
    }
}
