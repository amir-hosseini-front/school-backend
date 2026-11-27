<?php

namespace Database\Seeders;

use App\Models\School;
use App\Models\User;
use App\Modules\Homework\Models\Homework;
use App\Modules\OnlineExam\Models\Exam;
use App\Modules\OnlineExam\Models\ExamQuestion;
use App\Modules\OnlineExam\Models\Question;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Classbook\Models\StudentNote;
use App\Modules\Comms\Models\Broadcast;
use App\Modules\Grades\Models\StudentReward;
use App\Modules\Comms\Models\Survey;
use App\Modules\Comms\Models\Template;
use App\Modules\Comms\Support\Dispatcher;
use App\Modules\Students\Models\Guardian;
use App\Modules\Timetable\Models\Event;
use App\Modules\VirtualClass\Models\Participant;
use App\Modules\VirtualClass\Models\Recording;
use App\Modules\VirtualClass\Models\Session as VcSession;
use App\Modules\Timetable\Models\Holiday;
use App\Modules\Timetable\Models\Period;
use App\Modules\Timetable\Models\Slot;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Grade;
use App\Modules\Structure\Models\Stage;
use App\Modules\Structure\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * داده تست برای پنل دانش‌آموز و ماژول تکالیف (فقط توسعه).
 *
 * دانش‌آموز تست:  نام کاربری  student1   رمز  Student@1234
 * معلم تست:       موبایل      09120000003  رمز  password
 *
 * چند بار اجرا شود مشکلی ندارد (idempotent).
 * اجرا:  php artisan db:seed --class=StudentTestSeeder
 */
class StudentTestSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(['code' => 'demo'], ['name' => 'مدرسه نمونه']);
        $sid = $school->id;

        // ---- ساختار مدرسه ----
        $year = AcademicYear::withoutGlobalScopes()->where('school_id', $sid)->where('is_current', true)->first()
            ?? AcademicYear::forceCreate([
                'school_id' => $sid, 'title' => '1405-1406',
                'starts_on' => '2026-09-23', 'ends_on' => '2027-06-21', 'is_current' => true,
            ]);

        $stage = Stage::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'name' => 'متوسطه اول'], ['sort_order' => 1]
        );
        $grade = Grade::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'stage_id' => $stage->id, 'name' => 'هفتم'], ['sort_order' => 1]
        );
        $classroom = Classroom::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'academic_year_id' => $year->id, 'grade_id' => $grade->id, 'name' => 'هفتم الف'],
            ['capacity' => 30, 'type' => 'main', 'is_active' => true]
        );
        $subject = Subject::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'code' => 'MATH7'], ['name' => 'ریاضی', 'credits' => 4]
        );

        // ---- معلم تست ----
        $teacherUser = User::firstOrCreate(
            ['mobile' => '09120000003'],
            ['name' => 'معلم تست', 'password' => 'password', 'school_id' => $sid, 'is_active' => true]
        );
        $teacherUser->syncRoles(['teacher']);

        $staff = Staff::withoutGlobalScopes()->where('school_id', $sid)->where('user_id', $teacherUser->id)->first()
            ?? Staff::forceCreate([
                'school_id' => $sid, 'user_id' => $teacherUser->id, 'personnel_code' => 'T-0001',
                'qr_token' => (string) Str::uuid(), 'first_name' => 'معلم', 'last_name' => 'تست',
                'gender' => 'male', 'staff_type' => 'teacher', 'employment_type' => 'official',
                'status' => 'active', 'teaching_field' => 'ریاضی',
            ]);

        TeachingAssignment::withoutGlobalScopes()->firstOrCreate([
            'school_id' => $sid, 'staff_id' => $staff->id, 'academic_year_id' => $year->id,
            'classroom_id' => $classroom->id, 'subject_id' => $subject->id, 'kind' => 'regular',
        ], ['weekly_hours' => 4]);

        // ---- دانش‌آموز تست + حساب ورود ----
        $studentUser = User::firstOrCreate(
            ['username' => 'student1'],
            ['name' => 'دانش‌آموز تست', 'password' => 'Student@1234', 'school_id' => $sid, 'is_active' => true]
        );
        $studentUser->syncRoles(['student']);

        $student = Student::withoutGlobalScopes()->where('school_id', $sid)->where('user_id', $studentUser->id)->first();
        if (! $student) {
            $student = new Student();
            $student->forceFill([
                'school_id' => $sid,
                'user_id' => $studentUser->id,
                'student_code' => Student::nextCode($sid),
                'first_name' => 'دانش‌آموز',
                'last_name' => 'تست',
                'gender' => 'male',
                'status' => 'active',
                'current_grade_id' => $grade->id,
                'current_classroom_id' => $classroom->id,
                'enrolled_on' => now()->toDateString(),
            ])->save();
        }

        // ---- تکالیف نمونه ----
        if (! Homework::withoutGlobalScopes()->where('school_id', $sid)->where('title', 'تمرین صفحه ۴۵ ریاضی')->exists()) {
            $base = [
                'school_id' => $sid, 'academic_year_id' => $year->id, 'classroom_id' => $classroom->id,
                'subject_id' => $subject->id, 'staff_id' => $staff->id, 'assigned_on' => now()->toDateString(),
                'allow_resubmit' => true, 'target' => 'class', 'remind_hours' => 24, 'recurrence' => 'none',
            ];

            Homework::forceCreate($base + [
                'title' => 'تمرین صفحه ۴۵ ریاضی', 'description' => 'مسائل ۱ تا ۵ را حل کنید و پاسخ را ارسال کنید.',
                'kind' => 'regular', 'due_at' => now()->addDays(3)->setTime(18, 0), 'max_score' => 20,
            ]);

            $quiz = Homework::forceCreate($base + [
                'title' => 'کوییز چندگزینه‌ای: اعداد صحیح', 'description' => 'به همه سؤال‌ها پاسخ دهید.',
                'kind' => 'quiz', 'due_at' => now()->addDays(5)->setTime(20, 0), 'max_score' => 3,
            ]);

            $questions = [
                ['حاصل (-3) + 5 کدام است؟', ['2', '-2', '8', '-8'], 0],
                ['حاصل (-4) × (-2) کدام است؟', ['-8', '8', '-6', '6'], 1],
                ['کدام عدد از بقیه کوچک‌تر است؟', ['-1', '0', '-7', '3'], 2],
            ];
            foreach ($questions as $i => [$text, $options, $correct]) {
                DB::table('homework_questions')->insert([
                    'homework_id' => $quiz->id, 'sort_order' => $i + 1, 'text' => $text,
                    'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
                    'correct_index' => $correct, 'points' => 1,
                ]);
            }
        }

        $this->seedExams($sid, $year->id, $classroom->id, $subject->id, $grade->id, $staff->id, $teacherUser->id);
        $this->seedTimetable($sid, $year->id, $classroom->id, $subject->id, $staff->id);
        $this->seedComms($sid, $classroom->id, $student, $teacherUser->id);
        $this->seedPortal($sid, $yearId = $year->id, $classroom->id, $grade->id, $student, $staff->id, $teacherUser->id);
        $this->seedVirtualClass($sid, $classroom->id, $subject->id, $staff->id, $student, $studentUser->id, $teacherUser->id);
    }

    /** بانک سؤال نمونه + یک آزمون زمان‌دار و یک آزمون تمرینی (ماژول ۸) */
    private function seedExams(int $sid, int $yearId, int $classroomId, int $subjectId, int $gradeId, int $staffId, int $userId): void
    {
        if (Exam::withoutGlobalScopes()->where('school_id', $sid)->where('title', 'آزمون نمونه: اعداد صحیح')->exists()) {
            return;
        }

        $base = ['school_id' => $sid, 'subject_id' => $subjectId, 'grade_id' => $gradeId, 'chapter' => 'فصل ۱: اعداد صحیح', 'created_by' => $userId];
        $defs = [
            ['mcq', 'topic' => 'جمع و تفریق', 'text' => 'حاصل (-3) + 5 کدام است؟', 'data' => ['options' => ['2', '-2', '8', '-8'], 'correct' => 0], 'explanation' => 'جمع یک عدد منفی و یک عدد مثبت بزرگ‌تر، مثبت می‌شود: 5 - 3 = 2', 'difficulty' => 'easy'],
            ['mcq', 'topic' => 'ضرب', 'text' => 'حاصل (-4) × (-2) کدام است؟', 'data' => ['options' => ['-8', '8', '-6', '6'], 'correct' => 1], 'explanation' => 'ضرب دو عدد منفی، مثبت است.', 'difficulty' => 'easy'],
            ['mcq', 'topic' => 'مقایسه', 'text' => 'کدام عدد از بقیه کوچک‌تر است؟', 'data' => ['options' => ['-1', '0', '-7', '3'], 'correct' => 2], 'explanation' => 'بین اعداد منفی، عددی که قدر مطلق بزرگ‌تری دارد کوچک‌تر است.', 'difficulty' => 'medium'],
            ['true_false', 'topic' => 'ضرب', 'text' => 'حاصل ضرب یک عدد منفی در یک عدد مثبت، همیشه منفی است (به‌جز صفر).', 'data' => ['correct' => true], 'explanation' => 'علامت حاصل‌ضرب دو عدد با علامت مخالف، منفی است.', 'difficulty' => 'easy'],
            ['fill_blank', 'topic' => 'جمع و تفریق', 'text' => 'قرینه عدد 9 برابر ___ است و حاصل (-6) + 6 برابر ___ است.', 'data' => ['blanks' => [['-9', 'منفی 9', 'منفی نه'], ['0', 'صفر']]], 'explanation' => 'قرینه عدد، عددی با همان قدر مطلق و علامت مخالف است.', 'difficulty' => 'medium'],
            ['matching', 'topic' => 'ضرب', 'text' => 'هر عبارت را به حاصل آن وصل کنید.', 'data' => ['pairs' => [['left' => '(-2) × 3', 'right' => '-6'], ['left' => '(-2) × (-3)', 'right' => '6'], ['left' => '(-2) + 3', 'right' => '1'], ['left' => '(-2) - 3', 'right' => '-5']]], 'explanation' => null, 'difficulty' => 'medium'],
            ['essay', 'topic' => 'کاربرد', 'text' => 'دمای هوای شهری صبح -4 درجه بود و تا ظهر 9 درجه بالا رفت. دمای ظهر چقدر است؟ راه‌حل را بنویسید.', 'data' => ['guide' => 'پاسخ صحیح: 5 درجه. نمره کامل برای نوشتن عبارت (-4) + 9 و نتیجه درست.'], 'explanation' => '(-4) + 9 = 5', 'difficulty' => 'hard'],
        ];

        $bank = [];
        foreach ($defs as $def) {
            [$type] = $def;
            $bank[] = Question::forceCreate($base + [
                'type' => $type, 'topic' => $def['topic'], 'text' => $def['text'], 'data' => $def['data'],
                'explanation' => $def['explanation'], 'difficulty' => $def['difficulty'], 'default_points' => $type === 'essay' ? 4 : 2,
            ]);
        }

        $make = function (string $title, array $attrs) use ($sid, $yearId, $classroomId, $subjectId, $staffId, $bank) {
            $exam = new Exam();
            $exam->forceFill([
                'school_id' => $sid, 'academic_year_id' => $yearId, 'classroom_id' => $classroomId, 'subject_id' => $subjectId,
                'staff_id' => $staffId, 'title' => $title, 'target' => 'class', 'is_published' => true,
            ] + $attrs)->save();

            foreach ($bank as $i => $q) {
                $eq = new ExamQuestion(['sort_order' => $i, 'type' => $q->type, 'text' => $q->text, 'data' => $q->data, 'explanation' => $q->explanation, 'points' => $q->default_points]);
                $eq->exam_id = $exam->id;
                $eq->question_id = $q->id;
                $eq->save();
            }
            $exam->forceFill(['total_points' => $exam->questions()->sum('points')])->save();
        };

        // آزمون زمان‌دار: از امروز صبح تا هفته بعد؛ ۲۰ دقیقه؛ نمره منفی ۱/۳؛ تصادفی‌سازی؛ نتیجه پس از تأیید معلم
        $make('آزمون نمونه: اعداد صحیح', [
            'mode' => 'timed', 'starts_at' => now()->startOfDay(), 'ends_at' => now()->addDays(7)->setTime(23, 59),
            'duration_minutes' => 20, 'shuffle_questions' => true, 'shuffle_options' => true, 'negative_ratio' => 0.33,
            'show_result' => 'after_review', 'show_answers' => true, 'max_attempts' => 1, 'track_activity' => true,
        ]);

        // آزمون تمرینی: بدون زمان‌بندی، چندبار، نتیجه و پاسخ صحیح فوری
        $make('تمرین آزاد: اعداد صحیح', [
            'mode' => 'practice', 'starts_at' => null, 'ends_at' => null, 'duration_minutes' => null,
            'shuffle_questions' => true, 'shuffle_options' => true, 'negative_ratio' => 0,
            'show_result' => 'immediate', 'show_answers' => true, 'max_attempts' => null, 'track_activity' => false,
        ]);
    }

    /** برنامه هفتگی نمونه، یک امتحان، جلسه اولیا و یک تعطیلی (ماژول ۹) */
    private function seedTimetable(int $sid, int $yearId, int $classroomId, int $mathId, int $staffId): void
    {
        if (Period::withoutGlobalScopes()->where('school_id', $sid)->exists()) {
            return;
        }

        $science = Subject::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'code' => 'SCI7'], ['name' => 'علوم', 'credits' => 3]);
        TeachingAssignment::withoutGlobalScopes()->firstOrCreate([
            'school_id' => $sid, 'staff_id' => $staffId, 'academic_year_id' => $yearId,
            'classroom_id' => $classroomId, 'subject_id' => $science->id, 'kind' => 'regular',
        ], ['weekly_hours' => 2]);

        $defs = [
            ['زنگ اول', 'lesson', '08:00', '08:45'], ['تفریح', 'break', '08:45', '09:00'],
            ['زنگ دوم', 'lesson', '09:00', '09:45'], ['زنگ سوم', 'lesson', '09:55', '10:40'],
            ['ناهار و نماز', 'break', '10:40', '11:10'], ['زنگ چهارم', 'lesson', '11:10', '11:55'],
        ];
        $p = [];
        foreach ($defs as $i => [$name, $kind, $from, $to]) {
            $p[$i] = Period::forceCreate(['school_id' => $sid, 'name' => $name, 'kind' => $kind, 'start_time' => $from, 'end_time' => $to, 'sort_order' => (int) str_replace(':', '', $from)]);
        }

        // شنبه=0، یکشنبه=1، دوشنبه=2، سه‌شنبه=3، چهارشنبه=4 ؛ ریاضی ۴ ساعت، علوم ۲ ساعت
        $plan = [[0, 0, $mathId], [2, 0, $mathId], [4, 2, $mathId], [3, 3, $mathId], [1, 0, $science->id], [3, 2, $science->id]];
        foreach ($plan as [$day, $periodIdx, $subjectId]) {
            Slot::forceCreate([
                'school_id' => $sid, 'academic_year_id' => $yearId, 'classroom_id' => $classroomId, 'day' => $day,
                'period_id' => $p[$periodIdx]->id, 'subject_id' => $subjectId, 'staff_id' => $staffId,
                'room' => 'کلاس ۱۰۱', 'kind' => 'regular',
            ]);
        }

        Event::forceCreate(['school_id' => $sid, 'type' => 'exam', 'title' => 'امتحان میان‌ترم ریاضی', 'date' => now()->addDays(3)->toDateString(),
            'start_time' => '09:00', 'end_time' => '10:00', 'classroom_id' => $classroomId, 'subject_id' => $mathId, 'staff_id' => $staffId, 'room' => 'کلاس ۱۰۱', 'repeat' => 'none']);
        Event::forceCreate(['school_id' => $sid, 'type' => 'parent_meeting', 'title' => 'جلسه اولیا و مربیان', 'date' => now()->addDays(6)->toDateString(),
            'start_time' => '16:00', 'end_time' => '17:30', 'room' => 'سالن اجتماعات', 'repeat' => 'none']);
        Holiday::forceCreate(['school_id' => $sid, 'date_from' => now()->addDays(9)->toDateString(), 'date_to' => now()->addDays(9)->toDateString(), 'title' => 'تعطیلی نمونه', 'kind' => 'school']);
    }

    /** ولی تست با حساب کاربری، قالب‌های پیام، یک اطلاعیه نیازمند تأیید و یک نظرسنجی (ماژول ۱۰) */
    private function seedComms(int $sid, int $classroomId, Student $student, int $teacherUserId): void
    {
        if (Template::withoutGlobalScopes()->where('school_id', $sid)->exists()) {
            return;
        }

        $guardianUser = User::firstOrCreate(
            ['username' => 'guardian1'],
            ['name' => 'ولی تست', 'password' => 'Guardian@1234', 'school_id' => $sid, 'is_active' => true]
        );
        $guardianUser->syncRoles(['guardian']);

        $guardian = new Guardian();
        $guardian->forceFill(['school_id' => $sid, 'user_id' => $guardianUser->id, 'first_name' => 'ولی', 'last_name' => 'تست', 'mobile' => '09120000009'])->save();
        $student->guardians()->attach($guardian->id, ['relation' => 'father', 'is_primary' => true, 'receive_sms' => true, 'can_view_grades' => true, 'can_view_attendance' => true, 'can_pay' => true]);

        $templates = [
            ['غیبت دانش‌آموز', 'attendance', 'اطلاع از غیبت', '{recipient_name} گرامی، {student_name} امروز ({date}) در مدرسه {school} غایب بود. لطفاً دلیل غیبت را اطلاع دهید.'],
            ['یادآوری تکلیف', 'homework', 'یادآوری تکلیف', 'سلام، تکلیف {student_name} هنوز تحویل داده نشده است. لطفاً پیگیری فرمایید.'],
            ['دعوت به جلسه اولیا', 'general', 'دعوت به جلسه', '{recipient_name} گرامی، از شما برای شرکت در جلسه اولیا و مربیان دعوت می‌شود.'],
            ['سررسید شهریه', 'fee', 'یادآوری شهریه', '{recipient_name} گرامی، سررسید پرداخت شهریه {student_name} نزدیک است.'],
        ];
        foreach ($templates as [$name, $cat, $title, $body]) {
            Template::forceCreate(['school_id' => $sid, 'name' => $name, 'category' => $cat, 'title' => $title, 'body' => $body]);
        }

        $b = new Broadcast();
        $b->forceFill([
            'school_id' => $sid, 'kind' => 'announcement', 'category' => 'general', 'title' => 'اطلاعیه شروع سال تحصیلی',
            'body' => '{recipient_name} گرامی، سال تحصیلی جدید در مدرسه {school} آغاز شد. لطفاً دریافت این اطلاعیه را تأیید کنید.',
            'audience' => ['type' => 'classroom', 'classroom_id' => $classroomId, 'who' => ['students', 'guardians']],
            'channels' => ['inapp', 'sms'], 'requires_ack' => true, 'status' => 'draft', 'created_by' => $teacherUserId,
        ])->save();
        Dispatcher::send($b);

        $survey = new Survey();
        $survey->forceFill([
            'school_id' => $sid, 'title' => 'نظرسنجی رضایت از برنامه آموزشی', 'description' => 'نظر شما به بهبود کیفیت آموزش کمک می‌کند.',
            'audience' => ['type' => 'classroom', 'classroom_id' => $classroomId, 'who' => ['students', 'guardians']],
            'anonymous' => true, 'status' => 'draft', 'created_by' => $teacherUserId,
            'questions' => [
                ['id' => 'q1', 'type' => 'rating', 'text' => 'از کیفیت تدریس چقدر راضی هستید؟', 'options' => [], 'required' => true],
                ['id' => 'q2', 'type' => 'choice', 'text' => 'کدام بخش نیاز به بهبود بیشتری دارد؟', 'options' => ['تکالیف', 'برنامه کلاسی', 'ارتباط با اولیا', 'امکانات مدرسه'], 'required' => false],
                ['id' => 'q3', 'type' => 'text', 'text' => 'پیشنهاد شما چیست؟', 'options' => [], 'required' => false],
            ],
        ])->save();
        $targets = collect(\App\Modules\Comms\Support\Audience::resolve($sid, $survey->audience))->pluck('user_id')->filter()->unique();
        foreach ($targets as $uid) {
            \Illuminate\Support\Facades\DB::table('comm_survey_targets')->insertOrIgnore(['survey_id' => $survey->id, 'user_id' => $uid]);
        }
        $survey->forceFill(['status' => 'open'])->save();
    }

    /** داده نمونه پنل: امتیاز و تقدیرنامه، گزارش معلم برای والدین، حضور و غیاب اخیر و یک کلاس فوق‌برنامه (ماژول ۱۱) */
    private function seedPortal(int $sid, int $yearId, int $classroomId, int $gradeId, Student $student, int $staffId, int $teacherUserId): void
    {
        if (StudentReward::withoutGlobalScopes()->where('school_id', $sid)->where('student_id', $student->id)->exists()) {
            return;
        }

        StudentReward::forceCreate(['school_id' => $sid, 'student_id' => $student->id, 'kind' => 'praise', 'title' => 'تقدیرنامه: مشارکت فعال در کلاس', 'points' => 0, 'reward_date' => now()->subDays(6)->toDateString(), 'given_by' => $teacherUserId]);
        StudentReward::forceCreate(['school_id' => $sid, 'student_id' => $student->id, 'kind' => 'point', 'title' => 'امتیاز حل مسئله', 'points' => 5, 'reward_date' => now()->subDays(3)->toDateString(), 'given_by' => $teacherUserId]);

        StudentNote::forceCreate(['school_id' => $sid, 'student_id' => $student->id, 'author_id' => $teacherUserId, 'category' => 'educational', 'visibility' => 'parent',
            'body' => 'در این هفته در حل تمرین‌ها پیشرفت خوبی داشت. پیشنهاد می‌شود مرور فصل اعداد صحیح ادامه یابد.']);

        // پنج روز اخیر (روزهای پنجشنبه و جمعه رد می‌شوند)
        $made = 0;
        for ($i = 1; $made < 5 && $i < 15; $i++) {
            $d = now()->subDays($i);
            if (in_array($d->dayOfWeek, [4, 5], true)) {
                continue;
            }
            $row = ['school_id' => $sid, 'subject_type' => 'student', 'student_id' => $student->id, 'classroom_id' => $classroomId, 'attendance_date' => $d->toDateString(), 'status' => 'present'];
            if ($made === 1) {
                $row = array_merge($row, ['status' => 'late', 'arrival_time' => '08:20', 'late_minutes' => 20]);
            } elseif ($made === 3) {
                $row = array_merge($row, ['status' => 'unexcused', 'reason' => 'بدون اطلاع قبلی']);
            }
            DailyAttendance::forceCreate($row);
            $made++;
        }

        $club = Classroom::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'academic_year_id' => $yearId, 'name' => 'کلاس رباتیک'],
            ['grade_id' => $gradeId, 'capacity' => 10, 'type' => 'extracurricular', 'is_active' => true]
        );
        $period = Period::withoutGlobalScopes()->where('school_id', $sid)->where('name', 'زنگ سوم')->first();
        if ($period && ! Slot::withoutGlobalScopes()->where('classroom_id', $club->id)->exists()) {
            Slot::forceCreate(['school_id' => $sid, 'academic_year_id' => $yearId, 'classroom_id' => $club->id, 'day' => 4, 'period_id' => $period->id,
                'subject_id' => Subject::withoutGlobalScopes()->where('school_id', $sid)->value('id'), 'staff_id' => $staffId, 'room' => 'کارگاه', 'kind' => 'extracurricular']);
        }
    }

    /** یک جلسه آینده، یک جلسه برگزارشده با حضور دانش‌آموز و ضبط (لینک) (ماژول ۱۲) */
    private function seedVirtualClass(int $sid, int $classroomId, int $subjectId, int $staffId, Student $student, int $studentUserId, int $teacherUserId): void
    {
        if (VcSession::withoutGlobalScopes()->where('school_id', $sid)->exists()) {
            return;
        }

        $base = ['school_id' => $sid, 'classroom_id' => $classroomId, 'subject_id' => $subjectId, 'staff_id' => $staffId, 'provider' => 'jitsi',
            'allow_recording' => true, 'chat_enabled' => true, 'min_minutes' => 10, 'created_by' => $teacherUserId];

        VcSession::forceCreate($base + ['title' => 'جلسه زنده ریاضی: اعداد صحیح', 'description' => 'مرور فصل اول و حل تمرین.', 'room_key' => strtolower(\Illuminate\Support\Str::random(24)),
            'starts_at' => now()->addDay()->setTime(17, 0), 'ends_at' => now()->addDay()->setTime(18, 0), 'status' => 'scheduled']);

        $past = VcSession::forceCreate($base + ['title' => 'جلسه گذشته: معرفی درس', 'room_key' => strtolower(\Illuminate\Support\Str::random(24)),
            'starts_at' => now()->subDay()->setTime(17, 0), 'ends_at' => now()->subDay()->setTime(18, 0), 'status' => 'ended',
            'started_at' => now()->subDay()->setTime(17, 0), 'ended_at' => now()->subDay()->setTime(18, 0)]);

        Participant::forceCreate(['session_id' => $past->id, 'user_id' => $studentUserId, 'student_id' => $student->id, 'role' => 'student',
            'first_joined_at' => now()->subDay()->setTime(17, 2), 'last_seen_at' => now()->subDay()->setTime(17, 40), 'total_seconds' => 2280, 'joins' => 1]);

        Recording::forceCreate(['school_id' => $sid, 'session_id' => $past->id, 'title' => 'ضبط جلسه معرفی درس', 'kind' => 'link',
            'url' => 'https://example.com/recording-sample', 'access' => 'class', 'created_by' => $teacherUserId]);
    }
}
