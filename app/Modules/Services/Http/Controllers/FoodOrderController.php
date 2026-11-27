<?php

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Services\Models\FoodMenu;
use App\Modules\Services\Models\FoodOrder;
use App\Modules\Services\Support\Allergy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** سفارش غذا (مدیر برای دانش‌آموز) و تحویل */
class FoodOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = FoodOrder::with(['menu:id,menu_date,title', 'student:id,first_name,last_name,student_code'])->orderByDesc('id');
        foreach (['menu_id', 'student_id', 'status'] as $k) {
            if ($request->filled($k)) {
                $q->where($k, $request->input($k));
            }
        }

        return response()->json($q->paginate(min(200, max(5, (int) $request->input('per_page', 50)))));
    }

    /** ثبت سفارش؛ مشترک با پنل اولیا: $by = null برای ثبت توسط مدیر */
    public static function place(int $menuId, int $studentId, int $qty, ?int $byUser, bool $respectDeadline): FoodOrder
    {
        return DB::transaction(function () use ($menuId, $studentId, $qty, $byUser, $respectDeadline) {
            $menu = FoodMenu::lockForUpdate()->findOrFail($menuId);
            abort_unless($menu->is_active, 422, 'این منو فعال نیست.');
            abort_if($respectDeadline && $menu->order_deadline && now()->gt($menu->order_deadline), 422, 'مهلت سفارش این منو تمام شده است.');
            abort_if(FoodOrder::where('menu_id', $menu->id)->where('student_id', $studentId)->where('status', '!=', 'cancelled')->exists(), 422, 'برای این دانش‌آموز قبلاً سفارش ثبت شده است.');

            $conf = Allergy::conflicts($studentId, $menu->allergens);
            abort_if($conf, 422, 'هشدار حساسیت: این غذا حاوی «'.implode('، ', $conf).'» است و برای این دانش‌آموز ثبت نمی‌شود.');
            if ($menu->capacity) {
                $taken = (int) FoodOrder::where('menu_id', $menu->id)->where('status', '!=', 'cancelled')->sum('qty');
                abort_if($taken + $qty > $menu->capacity, 422, 'ظرفیت این منو پر شده است.');
            }

            return FoodOrder::updateOrCreate(
                ['menu_id' => $menu->id, 'student_id' => $studentId],
                ['qty' => $qty, 'amount' => $menu->price * $qty, 'status' => 'ordered', 'is_paid' => false, 'ordered_by' => $byUser]
            );
        });
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['menu_id' => ['required', 'integer', 'exists:food_menus,id'], 'student_id' => ['required', 'integer', 'exists:students,id'], 'qty' => ['nullable', 'integer', 'min:1', 'max:5']]);

        return response()->json(self::place($d['menu_id'], $d['student_id'], $d['qty'] ?? 1, $request->user()->id, false), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $o = FoodOrder::findOrFail($id);
        $d = $request->validate(['status' => ['nullable', 'in:ordered,delivered,cancelled'], 'is_paid' => ['nullable', 'boolean']]);
        $o->update($d);

        return response()->json($o->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        FoodOrder::findOrFail($id)->delete();

        return response()->json(null, 204);
    }
}
