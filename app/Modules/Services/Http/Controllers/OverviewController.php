<?php

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Services\Models\Assignment;
use App\Modules\Services\Models\BuffetItem;
use App\Modules\Portal\Models\Camp;
use App\Modules\Services\Models\ClassEnrollment;
use App\Modules\Services\Models\Driver;
use App\Modules\Services\Models\FoodMenu;
use App\Modules\Services\Models\FoodOrder;
use App\Modules\Services\Models\ServiceClass;
use App\Modules\Services\Models\TransportRoute;
use App\Modules\Services\Models\Vehicle;
use Illuminate\Http\JsonResponse;

class OverviewController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $soon = now()->addDays(30)->toDateString();
        $today = now()->toDateString();
        $todayMenu = FoodMenu::whereDate('menu_date', $today)->where('is_active', true)->first();

        return response()->json([
            'transport' => ['vehicles' => Vehicle::where('is_active', true)->count(), 'routes' => TransportRoute::where('is_active', true)->count(), 'assigned' => Assignment::where('status', 'active')->count()],
            'food' => ['today_menu' => $todayMenu?->title, 'today_orders' => $todayMenu ? (int) FoodOrder::where('menu_id', $todayMenu->id)->where('status', '!=', 'cancelled')->sum('qty') : 0],
            'buffet' => ['low_stock' => BuffetItem::where('is_active', true)->where('stock', '<=', 5)->get(['id', 'name', 'stock'])],
            'camps' => Camp::where('status', 'published')->whereDate('starts_at', '>=', $today)->orderBy('starts_at')->limit(5)->get(['id', 'title', 'starts_at']),
            'classes' => ['active' => ServiceClass::where('is_active', true)->count(), 'enrolled' => ClassEnrollment::where('status', 'enrolled')->count()],
            'expiring' => [
                'insurance' => Vehicle::where('is_active', true)->whereNotNull('insurance_expires_on')->whereDate('insurance_expires_on', '<=', $soon)->get(['id', 'plate', 'insurance_expires_on']),
                'inspection' => Vehicle::where('is_active', true)->whereNotNull('inspection_expires_on')->whereDate('inspection_expires_on', '<=', $soon)->get(['id', 'plate', 'inspection_expires_on']),
                'license' => Driver::where('is_active', true)->whereNotNull('license_expires_on')->whereDate('license_expires_on', '<=', $soon)->get(['id', 'name', 'license_expires_on']),
            ],
        ]);
    }
}
