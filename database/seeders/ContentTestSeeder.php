<?php

namespace Database\Seeders;

use App\Models\School;
use App\Modules\Content\Models\ContentFile;
use App\Modules\Content\Models\ContentItem;
use App\Modules\Content\Models\ContentPath;
use App\Modules\Content\Models\ContentProgress;
use App\Modules\Content\Models\LibraryBook;
use App\Modules\Content\Models\LibraryLoan;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Grade;
use App\Modules\Structure\Models\Subject;
use Illuminate\Database\Seeder;

/**
 * داده نمونه برای ماژول محتوا و کتابخانه (فقط توسعه).
 * اجرا: php artisan db:seed --class=ContentTestSeeder
 * چند بار اجرا شود مشکلی ندارد (idempotent).
 */
class ContentTestSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(['code' => 'demo'], ['name' => 'مدرسه نمونه']);
        $sid = $school->id;

        $grade = Grade::withoutGlobalScopes()->where('school_id', $sid)->first();
        $classroom = Classroom::withoutGlobalScopes()->where('school_id', $sid)->first();
        $subject = Subject::withoutGlobalScopes()->where('school_id', $sid)->first();
        $student = Student::withoutGlobalScopes()->where('school_id', $sid)->where('status', 'active')->first();

        if (! $student) {
            return;
        }

        $doc = ContentItem::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'title' => 'جزوه فصل اول ریاضی'],
            [
                'kind' => 'document',
                'description' => 'خلاصه نکات فصل اول همراه با مثال‌های حل‌شده.',
                'subject_id' => $subject?->id,
                'grade_id' => $grade?->id,
                'classroom_id' => null,
                'is_published' => true,
                'allow_download' => true,
                'tags' => 'ریاضی, فصل اول',
            ],
        );

        if ($doc->wasRecentlyCreated) {
            ContentFile::create([
                'school_id' => $sid,
                'item_id' => $doc->id,
                'url' => 'https://example.com/math-chapter1.pdf',
                'original_name' => 'جزوه فصل اول (لینک نمونه)',
                'sort_order' => 0,
            ]);
        }

        $cards = ContentItem::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'title' => 'فلش‌کارت فرمول‌های ریاضی'],
            [
                'kind' => 'flashcards',
                'description' => 'برای مرور سریع فرمول‌ها',
                'subject_id' => $subject?->id,
                'grade_id' => $grade?->id,
                'is_published' => true,
                'cards' => [
                    ['front' => 'مساحت دایره', 'back' => 'πr²'],
                    ['front' => 'محیط دایره', 'back' => '2πr'],
                    ['front' => 'قضیه فیثاغورس', 'back' => 'a² + b² = c²'],
                ],
            ],
        );

        ContentProgress::withoutGlobalScopes()->firstOrCreate(
            ['item_id' => $doc->id, 'student_id' => $student->id],
            [
                'school_id' => $sid,
                'status' => 'completed',
                'percent' => 100,
                'seconds' => 300,
                'last_viewed_at' => now(),
                'completed_at' => now(),
            ],
        );

        $path = ContentPath::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'title' => 'مسیر یادگیری فصل اول'],
            ['description' => 'جزوه + فلش‌کارت برای مرور', 'grade_id' => $grade?->id, 'is_published' => true],
        );

        if ($path->wasRecentlyCreated) {
            $path->items()->sync([
                $doc->id => ['sort_order' => 0],
                $cards->id => ['sort_order' => 1],
            ]);
        }

        $book1 = LibraryBook::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'title' => 'قصه‌های خوب برای بچه‌های خوب'],
            ['author' => 'مهدی آذریزدی', 'category' => 'story', 'copies_total' => 3, 'copies_available' => 3, 'shelf' => 'A-1'],
        );

        LibraryBook::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'title' => 'دانستنی‌های فضا'],
            ['author' => 'گروه علمی', 'category' => 'science', 'copies_total' => 2, 'copies_available' => 2, 'shelf' => 'B-2'],
        );

        $loanExists = LibraryLoan::withoutGlobalScopes()
            ->where('school_id', $sid)->where('book_id', $book1->id)->where('student_id', $student->id)->exists();

        if (! $loanExists) {
            LibraryLoan::create([
                'school_id' => $sid,
                'book_id' => $book1->id,
                'student_id' => $student->id,
                'borrowed_at' => now()->subDays(3)->toDateString(),
                'due_at' => now()->addDays(11)->toDateString(),
                'status' => 'active',
                'note' => 'داده نمونه',
            ]);
            $book1->decrement('copies_available');
        }
    }
}
