<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\LibraryBook;
use App\Modules\Content\Models\LibraryLoan;
use App\Modules\Content\Models\LibraryReservation;
use App\Modules\Content\Support\ContentAccess;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** امانت، تمدید، بازگشت، جریمه و رزرو کتاب */
class LoanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = LibraryLoan::with(['book:id,title,author', 'student:id,first_name,last_name,student_code']);

        $status = (string) $request->query('status', '');
        if ($status === 'overdue') {
            $query->where('status', 'active')->whereDate('due_at', '<', Carbon::today());
        } elseif ($status !== '') {
            $query->where('status', $status);
        }
        if ($request->filled('student_id')) {
            $query->where('student_id', $request->query('student_id'));
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($term) {
                $q->whereHas('book', fn ($b) => $b->where('title', 'like', "%{$term}%"))
                    ->orWhereHas('student', fn ($s) => $s->where('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%"));
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('id')->paginate($perPage));
    }

    public function borrow(Request $request): JsonResponse
    {
        $data = $request->validate([
            'book_id' => ['required', 'integer', Rule::exists('library_books', 'id')],
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')],
            'due_at' => ['nullable', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $book = LibraryBook::findOrFail($data['book_id']);
        abort_unless($book->is_active, 422, 'این کتاب فعال نیست.');
        abort_if($book->copies_available <= 0, 422, 'نسخه‌ای از این کتاب موجود نیست.');

        $existing = LibraryLoan::where('book_id', $book->id)->where('student_id', $data['student_id'])->where('status', 'active')->exists();
        abort_if($existing, 422, 'این دانش‌آموز همین کتاب را در امانت دارد.');

        $loan = DB::transaction(function () use ($book, $data) {
            $loan = new LibraryLoan([
                'book_id' => $book->id,
                'student_id' => $data['student_id'],
                'borrowed_at' => Carbon::today()->toDateString(),
                'due_at' => $data['due_at'] ?? Carbon::today()->addDays((int) config('content.loan_days', 14))->toDateString(),
                'status' => 'active',
                'note' => $data['note'] ?? null,
            ]);
            $loan->created_by = auth()->id();
            $loan->save();

            $book->decrement('copies_available');

            return $loan;
        });

        return response()->json($loan->load(['book:id,title', 'student:id,first_name,last_name']), 201);
    }

    public function renew(int $id): JsonResponse
    {
        $loan = LibraryLoan::with('book')->findOrFail($id);
        abort_unless($loan->status === 'active', 422, 'این امانت فعال نیست.');
        abort_if($loan->renewals >= (int) config('content.max_renewals', 2), 422, 'حداکثر تمدید برای این امانت انجام شده است.');

        $loan->update([
            'due_at' => Carbon::parse($loan->due_at)->addDays((int) config('content.loan_days', 14)),
            'renewals' => $loan->renewals + 1,
        ]);

        return response()->json($loan->fresh(['book:id,title']));
    }

    public function giveBack(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['returned', 'lost'])],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $loan = LibraryLoan::with('book')->findOrFail($id);
        abort_unless($loan->status === 'active', 422, 'این امانت قبلاً بسته شده است.');

        $today = Carbon::today();
        $due = Carbon::parse($loan->due_at);
        $lateDays = $due->lt($today) ? $due->diffInDays($today) : 0;
        $fine = $data['status'] === 'lost' ? 0 : $lateDays * (int) config('content.fine_per_day', 5000);

        DB::transaction(function () use ($loan, $data, $today, $fine) {
            $loan->update([
                'status' => $data['status'] ?? 'returned',
                'returned_at' => $today->toDateString(),
                'fine_amount' => $fine,
                'note' => $data['note'] ?? $loan->note,
            ]);

            if (($data['status'] ?? 'returned') === 'returned') {
                LibraryBook::whereKey($loan->book_id)->increment('copies_available');
            }

            // اولین رزرو در انتظار را آماده اعلام کن
            $reservation = LibraryReservation::where('book_id', $loan->book_id)
                ->where('status', 'waiting')->orderBy('id')->first();
            if ($reservation) {
                $reservation->update(['status' => 'ready', 'notified_at' => now()]);
            }
        });

        return response()->json($loan->fresh(['book:id,title']));
    }

    public function payFine(int $id): JsonResponse
    {
        $loan = LibraryLoan::findOrFail($id);
        abort_if($loan->fine_amount <= 0, 422, 'جریمه‌ای برای این امانت ثبت نشده است.');

        $loan->update(['fine_paid' => true]);

        return response()->json(['id' => $loan->id, 'fine_paid' => true]);
    }

    /** امانت‌ها و رزروهای دانش‌آموز/فرزند */
    public function mine(Request $request): JsonResponse
    {
        $student = ContentAccess::requireStudent($request->query('student_id'));

        $loans = LibraryLoan::with('book:id,title,author')
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (LibraryLoan $l) => $this->loanPayload($l));

        $reservations = LibraryReservation::with('book:id,title')
            ->where('student_id', $student->id)
            ->whereIn('status', ['waiting', 'ready'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (LibraryReservation $r) => [
                'id' => $r->id,
                'book' => ['id' => $r->book?->id, 'title' => $r->book?->title],
                'status' => $r->status,
                'created_at' => $r->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'student' => ['id' => $student->id, 'full_name' => $student->full_name],
            'loans' => $loans,
            'reservations' => $reservations,
            'fine_total' => $loans->where('fine_paid', false)->sum('fine_amount'),
        ]);
    }

    public function reserve(Request $request, int $bookId): JsonResponse
    {
        $data = $request->validate(['student_id' => ['nullable', 'integer']]);
        $student = ContentAccess::requireStudent($data['student_id'] ?? null);
        $book = LibraryBook::findOrFail($bookId);

        abort_if($book->copies_available > 0, 422, 'این کتاب موجود است و نیازی به رزرو ندارد.');

        $exists = LibraryReservation::where('book_id', $book->id)->where('student_id', $student->id)
            ->whereIn('status', ['waiting', 'ready'])->exists();
        abort_if($exists, 422, 'برای این کتاب رزرو فعال دارید.');

        $reservation = LibraryReservation::create([
            'book_id' => $book->id,
            'student_id' => $student->id,
            'status' => 'waiting',
        ]);

        return response()->json($reservation, 201);
    }

    // ---------- رزروها (کارکنان) ----------

    public function reservations(): JsonResponse
    {
        $rows = LibraryReservation::with(['book:id,title', 'student:id,first_name,last_name,student_code'])
            ->orderByDesc('id')->limit(200)->get();

        return response()->json(['data' => $rows]);
    }

    public function setReservation(int $id, Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['ready', 'canceled', 'fulfilled'])]]);
        $reservation = LibraryReservation::findOrFail($id);
        $reservation->update(['status' => $data['status'], 'notified_at' => now()]);

        return response()->json($reservation->fresh());
    }

    // ---------- ابزارها ----------

    private function loanPayload(LibraryLoan $l): array
    {
        $overdueDays = 0;
        if ($l->status === 'active' && $l->due_at && $l->due_at->lt(Carbon::today())) {
            $overdueDays = $l->due_at->diffInDays(Carbon::today());
        }

        return [
            'id' => $l->id,
            'book' => ['id' => $l->book?->id, 'title' => $l->book?->title, 'author' => $l->book?->author],
            'borrowed_at' => $l->borrowed_at?->format('Y-m-d'),
            'due_at' => $l->due_at?->format('Y-m-d'),
            'returned_at' => $l->returned_at?->format('Y-m-d'),
            'status' => $l->status,
            'renewals' => $l->renewals,
            'overdue_days' => $overdueDays,
            'fine_amount' => (float) $l->fine_amount,
            'fine_paid' => (bool) $l->fine_paid,
        ];
    }
}
