<?php

namespace App\Support\Http;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * کنترلر پایه برای عملیات ساده فهرست/ایجاد/ویرایش/حذف.
 * برای هر منبع فقط model() و rules() را تعریف کنید.
 */
abstract class CrudController extends Controller
{
    /** ستون‌های قابل جست‌وجو با پارامتر ?search= */
    protected array $searchable = ['name'];

    /** فیلترهای ساده با پارامتر ?field=value */
    protected array $filterable = [];

    /** رابطه‌هایی که همراه خروجی بارگذاری شوند */
    protected array $with = [];

    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function rules(?Model $record = null): array;

    /** پس از ذخیره (ایجاد یا ویرایش) */
    protected function saved(Model $record, array $data): void
    {
    }

    /** پیش از اعتبارسنجی (مثلاً تبدیل ارقام فارسی به لاتین) */
    protected function beforeValidation(Request $request): void
    {
    }

    /** ترتیب پیش‌فرض فهرست؛ در کنترلرها می‌توان تغییر داد */
    protected function order(Builder $query, bool $all): Builder
    {
        return $all ? $query->orderBy('id') : $query->orderByDesc('id');
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(function (Builder $w) use ($term) {
            foreach ($this->searchable as $column) {
                $w->orWhere($column, 'like', "%{$term}%");
            }
        });
    }

    protected function query(): Builder
    {
        return ($this->model())::query()->with($this->with);
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->query();

        if ($term = trim((string) $request->query('search', ''))) {
            $this->applySearch($query, $term);
        }

        foreach ($this->filterable as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->query($field));
            }
        }

        // ?all=1 برای پر کردن لیست‌های انتخابی (بدون صفحه‌بندی)
        if ($request->boolean('all')) {
            return response()->json(['data' => $this->order($query, true)->get()]);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return response()->json($this->order($query, false)->paginate($perPage));
    }

    public function show(int $id): JsonResponse
    {
        return response()->json($this->query()->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureSchool();
        $this->beforeValidation($request);

        $data = $request->validate($this->rules());
        $record = ($this->model())::create($data);
        $this->saved($record, $data);

        return response()->json($record->load($this->with), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $record = $this->query()->findOrFail($id);
        $this->beforeValidation($request);

        $data = $request->validate($this->rules($record));
        $record->update($data);
        $this->saved($record, $data);

        return response()->json($record->refresh()->load($this->with));
    }

    public function destroy(int $id): JsonResponse
    {
        $record = $this->query()->findOrFail($id);

        try {
            $record->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'این مورد در بخش‌های دیگر استفاده شده و قابل حذف نیست.',
            ], 409);
        }

        return response()->json(null, 204);
    }

    private function ensureSchool(): void
    {
        if (! SchoolContext::id()) {
            abort(422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        }
    }
}
