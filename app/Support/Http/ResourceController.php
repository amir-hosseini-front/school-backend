<?php

namespace App\Support\Http;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * کنترلر CRUD عمومی برای منابع ساده (فهرست با جست‌وجو و فیلتر، ایجاد، ویرایش، حذف).
 * خروجی فهرست با ?all=1 بدون صفحه‌بندی است (برای انتخاب‌گرها).
 */
abstract class ResourceController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;

    /** @var string[] ستون‌های جست‌وجوی متنی */
    protected array $searchable = [];

    protected array $with = [];

    /** @var array<string,string> کلید درخواست => ستون (برابری) */
    protected array $filters = [];

    protected string $orderBy = 'id';

    protected string $direction = 'desc';

    abstract protected function rules(Request $request, ?Model $model): array;

    /** قاعدهٔ یکتا بودن در محدودهٔ مدرسه */
    protected function unique(string $table, string $column, ?Model $model): \Illuminate\Validation\Rules\Unique
    {
        return Rule::unique($table, $column)->where('school_id', SchoolContext::id())->ignore($model?->getKey());
    }

    protected function query(Request $request)
    {
        $q = ($this->model)::query()->with($this->with);

        if (($s = trim((string) $request->input('search', ''))) !== '' && $this->searchable) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $s).'%';
            $q->where(function ($w) use ($like) {
                foreach ($this->searchable as $i => $col) {
                    $i === 0 ? $w->where($col, 'like', $like) : $w->orWhere($col, 'like', $like);
                }
            });
        }
        foreach ($this->filters as $key => $col) {
            if ($request->filled($key)) {
                $q->where($col, $request->input($key));
            }
        }

        return $q->orderBy($this->orderBy, $this->direction);
    }

    protected function present(Model $model): mixed
    {
        return $model;
    }

    protected function beforeSave(array &$data, ?Model $model, Request $request): void {}

    protected function afterSave(Model $model, Request $request, bool $created): void {}

    protected function guardDelete(Model $model): void {}

    public function index(Request $request): JsonResponse
    {
        $q = $this->query($request);
        if ($request->boolean('all')) {
            return response()->json(['data' => $q->limit(1000)->get()->map(fn ($m) => $this->present($m))->values()]);
        }
        $page = $q->paginate(min(100, max(5, (int) $request->input('per_page', 20))));
        $page->getCollection()->transform(fn ($m) => $this->present($m));

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json($this->present(($this->model)::with($this->with)->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');
        $data = $request->validate($this->rules($request, null));
        $this->beforeSave($data, null, $request);
        $model = ($this->model)::create($data);
        $this->afterSave($model, $request, true);

        return response()->json($this->present($model->fresh($this->with)), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $model = ($this->model)::findOrFail($id);
        $data = $request->validate($this->rules($request, $model));
        $this->beforeSave($data, $model, $request);
        $model->update($data);
        $this->afterSave($model, $request, false);

        return response()->json($this->present($model->fresh($this->with)));
    }

    public function destroy(int $id): JsonResponse
    {
        $model = ($this->model)::findOrFail($id);
        $this->guardDelete($model);
        $model->delete();

        return response()->json(null, 204);
    }
}
