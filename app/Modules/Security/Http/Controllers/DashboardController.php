<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Security\Support\Audit;
use App\Modules\Security\Support\Tenant;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $sid = Tenant::id();

        return response()->json(['stats' => Audit::stats($sid), 'checks' => Audit::checks($sid)]);
    }
}
