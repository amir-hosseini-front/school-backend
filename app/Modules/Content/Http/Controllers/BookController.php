<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\LibraryBook;
use App\Modules\Content\Models\LibraryLoan;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** کتابخانه: مدیریت کتاب‌ها (مدیر/کتابدار) و فهرست برای دانش‌آموز */
class BookController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = LibraryBook::query();

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('author', 'like', "%{$term}%")
                    ->orWhere('isbn', 'like', "%{$term}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $page = $query->orderBy('title')->paginate($perPage);

        $page->getCollection()->transform(function (LibraryBook $b) {
            $b->setAttribute('active_loans', LibraryLoan::where('book_id', $b->id)->where('status', 'active')->count());
            $b->setAttribute('overdue_loans', LibraryLoan::where('book_id', $b->id)->where('status', 'active')->whereDate('due_at', '<', now())->count());

            return $b;
        });

        return response()->json($page);
    }

    /** فهرست کتاب‌ها برای دانش‌آموز/ولی (کتاب‌های فعال) */
    public function catalog(Request $request): JsonResponse
    {
        $query = LibraryBook::where('is_active', true);

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', "%{$term}%")->orWhere('author', 'like', "%{$term}%");
            });
        }

        return response()->json([
            'data' => $query->orderBy('title')->limit(200)->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');
        $data = $this->validated($request);
        $data['copies_available'] = $data['copies_total'] ?? 1;

        $book = LibraryBook::create($data);

        return response()->json($book, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $book = LibraryBook::findOrFail($id);
        $data = $this->validated($request);

        $loaned = LibraryLoan::where('book_id', $book->id)->where('status', 'active')->count();
        if (isset($data['copies_total'])) {
            $data['copies_available'] = max(0, (int) $data['copies_total'] - $loaned);
        }

        $book->update($data);

        return response()->json($book->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        $book = LibraryBook::findOrFail($id);
        abort_if(LibraryLoan::where('book_id', $book->id)->where('status', 'active')->exists(), 409, 'این کتاب امانت فعال دارد و حذف نمی‌شود.');

        $book->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'isbn' => ['nullable', 'string', 'max:30'],
            'category' => ['required', Rule::in(LibraryBook::CATEGORIES)],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'publisher' => ['nullable', 'string', 'max:150'],
            'year' => ['nullable', 'integer', 'min:1200', 'max:1500'],
            'copies_total' => ['nullable', 'integer', 'min:1', 'max:999'],
            'shelf' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
