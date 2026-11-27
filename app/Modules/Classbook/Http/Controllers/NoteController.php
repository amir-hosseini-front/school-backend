<?php

namespace App\Modules\Classbook\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classbook\Models\ClassSession;
use App\Modules\Classbook\Models\StudentNote;
use App\Modules\Classbook\Support\ClassbookAccess;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * یادداشت معلم درباره دانش‌آموز.
 * خصوصی (private): فقط نویسنده.  مدرسه‌ای (school): نویسنده و مدیران.
 */
class NoteController extends Controller
{
    public function index(int $studentId): JsonResponse
    {
        $student = Student::findOrFail($studentId);
        $this->assertCanAccessStudent($student);

        $notes = StudentNote::where('student_id', $student->id)
            ->where(function (Builder $q) {
                $q->where('author_id', Auth::id());
                if (ClassbookAccess::isManager()) {
                    $q->orWhere('visibility', 'school');
                }
            })
            ->with('author:id,name')
            ->latest('id')
            ->limit(100)
            ->get()
            ->each(fn ($n) => $n->setAttribute('mine', (int) $n->author_id === (int) Auth::id()));

        return response()->json(['data' => $notes]);
    }

    public function store(Request $request, int $studentId): JsonResponse
    {
        $student = Student::findOrFail($studentId);
        $this->assertCanAccessStudent($student);

        $data = $request->validate([
            'category' => ['required', Rule::in(['note', 'educational', 'behavioral'])],
            'visibility' => ['required', Rule::in(['private', 'school'])],
            'body' => ['required', 'string', 'max:5000'],
            'session_id' => ['nullable', Rule::exists('class_sessions', 'id')->where('school_id', SchoolContext::id())],
        ]);

        if (! empty($data['session_id'])) {
            abort_unless(ClassbookAccess::canAccessSession(ClassSession::findOrFail($data['session_id'])), 403);
        }

        $note = new StudentNote($data + ['student_id' => $student->id]);
        $note->author_id = Auth::id();
        $note->save();

        return response()->json($note->load('author:id,name')->setAttribute('mine', true), 201);
    }

    public function destroy(int $studentId, int $noteId): JsonResponse
    {
        $note = StudentNote::where('student_id', $studentId)->where('id', $noteId)->firstOrFail();
        abort_unless((int) $note->author_id === (int) Auth::id(), 403, 'فقط نویسنده یادداشت می‌تواند آن را حذف کند.');
        $note->delete();

        return response()->json(null, 204);
    }

    private function assertCanAccessStudent(Student $student): void
    {
        $allowed = ClassbookAccess::isManager()
            || collect($student->classroomIds())->contains(fn ($id) => ClassbookAccess::teachesClassroom($id));

        abort_unless($allowed, 403, 'این دانش‌آموز عضو کلاس‌های شما نیست.');
    }
}
