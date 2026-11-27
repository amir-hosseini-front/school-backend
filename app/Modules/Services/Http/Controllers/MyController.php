<?php

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Services\Models\Assignment;
use App\Modules\Services\Models\BuffetItem;
use App\Modules\Services\Models\BuffetOrder;
use App\Modules\Portal\Models\Camp;
use App\Modules\Portal\Models\CampConsent;
use App\Modules\Services\Models\CampParticipant;
use App\Modules\Services\Models\ClassEnrollment;
use App\Modules\Services\Models\FoodAllergy;
use App\Modules\Services\Models\FoodMenu;
use App\Modules\Services\Models\FoodOrder;
use App\Modules\Services\Models\ServiceClass;
use App\Modules\Services\Models\TransportLog;
use App\Modules\Services\Support\Allergy;
use App\Modules\Services\Support\ServicesAccess as Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** پنل ولی/دانش‌آموز: سرویس، غذا، حساسیت، بوفه، کلاس‌ها و اردوها */
class MyController extends Controller
{
    private function ids(): array
    {
        $ids = Access::ownStudents()->pluck('id')->all();
        abort_if(! $ids, 403, 'حساب شما به پروندهٔ دانش‌آموزی متصل نیست.');

        return $ids;
    }

    private function kids(): array
    {
        return Access::ownStudents()->map(fn ($s) => ['id' => $s->id, 'name' => $s->full_name])->values()->all();
    }

    public function transport(): JsonResponse
    {
        $ids = $this->ids();
        $rows = Assignment::with(['route.vehicle.driver', 'route.stops', 'stop'])->whereIn('student_id', $ids)->where('status', 'active')->get()->map(function ($a) {
            return [
                'student_id' => $a->student_id, 'route' => $a->route?->name, 'stop' => $a->stop?->name, 'morning_time' => $a->route?->morning_time, 'afternoon_time' => $a->route?->afternoon_time,
                'vehicle' => $a->route?->vehicle ? ['plate' => $a->route->vehicle->plate, 'model' => $a->route->vehicle->model] : null,
                'driver' => $a->route?->vehicle?->driver ? ['name' => $a->route->vehicle->driver->name, 'mobile' => $a->route->vehicle->driver->mobile] : null,
                'today' => TransportLog::where('student_id', $a->student_id)->where('log_date', now()->toDateString())->get(['direction', 'event', 'logged_at']),
            ];
        });

        return response()->json(['students' => $this->kids(), 'data' => $rows]);
    }

    public function food(Request $request): JsonResponse
    {
        $ids = $this->ids();
        $from = $request->input('from', now()->toDateString());
        $to = $request->input('to', now()->addDays(14)->toDateString());
        $menus = FoodMenu::where('is_active', true)->whereBetween('menu_date', [$from, $to])->orderBy('menu_date')->get();
        $orders = FoodOrder::whereIn('student_id', $ids)->whereIn('menu_id', $menus->pluck('id'))->where('status', '!=', 'cancelled')->get()->groupBy('menu_id');

        $data = $menus->map(fn ($m) => $m->toArray() + [
            'orders' => ($orders[$m->id] ?? collect())->map(fn ($o) => ['id' => $o->id, 'student_id' => $o->student_id, 'qty' => $o->qty, 'status' => $o->status, 'is_paid' => $o->is_paid])->values(),
            'conflicts' => collect($ids)->mapWithKeys(fn ($sid) => [$sid => Allergy::conflicts($sid, $m->allergens)])->filter()->all(),
            'open' => ! $m->order_deadline || now()->lte($m->order_deadline),
        ]);

        return response()->json(['students' => $this->kids(), 'data' => $data]);
    }

    public function placeFood(Request $request): JsonResponse
    {
        $d = $request->validate(['menu_id' => ['required', 'integer'], 'student_id' => ['required', 'integer'], 'qty' => ['nullable', 'integer', 'min:1', 'max:3']]);
        $student = Access::requireOwn($d['student_id']);

        return response()->json(FoodOrderController::place($d['menu_id'], $student->id, $d['qty'] ?? 1, $request->user()->id, true), 201);
    }

    public function cancelFood(int $id): JsonResponse
    {
        $o = FoodOrder::with('menu')->findOrFail($id);
        Access::requireOwn($o->student_id);
        abort_if($o->status === 'delivered', 422, 'این سفارش تحویل داده شده است.');
        abort_if($o->menu?->order_deadline && now()->gt($o->menu->order_deadline), 422, 'مهلت لغو سفارش گذشته است.');
        $o->update(['status' => 'cancelled']);

        return response()->json(null, 204);
    }

    public function allergies(): JsonResponse
    {
        $rows = FoodAllergy::whereIn('student_id', $this->ids())->orderBy('student_id')->get();

        return response()->json(['students' => $this->kids(), 'data' => $rows]);
    }

    public function storeAllergy(Request $request): JsonResponse
    {
        $d = $request->validate(['student_id' => ['required', 'integer'], 'allergen' => ['required', 'string', 'max:100'], 'severity' => ['required', 'in:mild,moderate,severe'], 'note' => ['nullable', 'string', 'max:300']]);
        $s = Access::requireOwn($d['student_id']);
        $a = FoodAllergy::updateOrCreate(['student_id' => $s->id, 'allergen' => $d['allergen']], ['severity' => $d['severity'], 'note' => $d['note'] ?? null, 'created_by' => $request->user()->id]);

        return response()->json($a, 201);
    }

    public function destroyAllergy(int $id): JsonResponse
    {
        $a = FoodAllergy::findOrFail($id);
        Access::requireOwn($a->student_id);
        $a->delete();

        return response()->json(null, 204);
    }

    public function buffet(): JsonResponse
    {
        $ids = $this->ids();

        return response()->json([
            'students' => $this->kids(), 'items' => BuffetItem::where('is_active', true)->where('stock', '>', 0)->orderBy('name')->get(['id', 'name', 'price', 'stock', 'allergens']),
            'orders' => BuffetOrder::with('item:id,name')->whereIn('student_id', $ids)->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function placeBuffet(Request $request): JsonResponse
    {
        $d = $request->validate(['item_id' => ['required', 'integer'], 'student_id' => ['required', 'integer'], 'qty' => ['nullable', 'integer', 'min:1', 'max:10']]);
        $s = Access::requireOwn($d['student_id']);

        return response()->json(BuffetController::place($d['item_id'], $s->id, $d['qty'] ?? 1, $request->user()->id), 201);
    }

    public function classes(): JsonResponse
    {
        $ids = $this->ids();
        $mine = ClassEnrollment::whereIn('student_id', $ids)->where('status', '!=', 'cancelled')->get();
        $classes = ServiceClass::with('teacher:id,first_name,last_name')->where('is_active', true)->orderBy('title')->get()->map(fn ($c) => $c->toArray() + [
            'enrolled' => ClassEnrollment::where('class_id', $c->id)->where('status', 'enrolled')->count(),
            'mine' => $mine->where('class_id', $c->id)->map(fn ($e) => ['id' => $e->id, 'student_id' => $e->student_id, 'status' => $e->status])->values(),
        ]);

        return response()->json(['students' => $this->kids(), 'data' => $classes]);
    }

    public function enroll(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['student_id' => ['required', 'integer']]);

        return response()->json(ClassController::enroll($id, Access::requireOwn($d['student_id'])->id), 201);
    }

    public function leaveClass(int $enrollmentId): JsonResponse
    {
        $e = ClassEnrollment::findOrFail($enrollmentId);
        Access::requireOwn($e->student_id);
        ClassController::cancel($e);

        return response()->json(null, 204);
    }

    public function camps(): JsonResponse
    {
        $ids = $this->ids();
        $mine = CampParticipant::whereIn('student_id', $ids)->where('status', '!=', 'cancelled')->get();
        $consents = CampConsent::whereIn('student_id', $ids)->get();
        $camps = Camp::where('status', 'published')->where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at')->get()->map(fn ($c) => $c->toArray() + [
            'registered' => CampParticipant::where('camp_id', $c->id)->where('status', 'registered')->count(),
            'mine' => $mine->where('camp_id', $c->id)->map(fn ($p) => ['id' => $p->id, 'student_id' => $p->student_id, 'status' => $p->status])->values(),
            'consents' => $consents->where('camp_id', $c->id)->map(fn ($k) => ['student_id' => $k->student_id, 'decision' => $k->decision])->values(),
        ]);

        return response()->json(['students' => $this->kids(), 'data' => $camps]);
    }

    public function registerCamp(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['student_id' => ['required', 'integer']]);
        $s = Access::requireOwn($d['student_id']);

        return response()->json(CampController::register($id, $s->id, true), 201);
    }

    public function cancelCamp(int $participantId): JsonResponse
    {
        $p = CampParticipant::findOrFail($participantId);
        Access::requireOwn($p->student_id);
        CampController::cancel($p);

        return response()->json(null, 204);
    }
}
