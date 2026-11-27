<?php

use App\Modules\Services\Http\Controllers\AllergyController;
use App\Modules\Services\Http\Controllers\AssignmentController;
use App\Modules\Services\Http\Controllers\BuffetController;
use App\Modules\Services\Http\Controllers\CampController;
use App\Modules\Services\Http\Controllers\ClassController;
use App\Modules\Services\Http\Controllers\DriverController;
use App\Modules\Services\Http\Controllers\FoodMenuController;
use App\Modules\Services\Http\Controllers\FoodOrderController;
use App\Modules\Services\Http\Controllers\MyController;
use App\Modules\Services\Http\Controllers\OverviewController;
use App\Modules\Services\Http\Controllers\RouteController;
use App\Modules\Services\Http\Controllers\TransportController;
use App\Modules\Services\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('services')->group(function () {
    // ---- پنل ولی/دانش‌آموز ----
    Route::middleware('permission:services.own')->prefix('my')->group(function () {
        Route::get('transport', [MyController::class, 'transport']);
        Route::get('food', [MyController::class, 'food']);
        Route::post('food/orders', [MyController::class, 'placeFood']);
        Route::delete('food/orders/{id}', [MyController::class, 'cancelFood'])->whereNumber('id');
        Route::get('allergies', [MyController::class, 'allergies']);
        Route::post('allergies', [MyController::class, 'storeAllergy']);
        Route::delete('allergies/{id}', [MyController::class, 'destroyAllergy'])->whereNumber('id');
        Route::get('buffet', [MyController::class, 'buffet']);
        Route::post('buffet/orders', [MyController::class, 'placeBuffet']);
        Route::get('classes', [MyController::class, 'classes']);
        Route::post('classes/{id}/enroll', [MyController::class, 'enroll'])->whereNumber('id');
        Route::delete('class-enrollments/{id}', [MyController::class, 'leaveClass'])->whereNumber('id');
        Route::get('camps', [MyController::class, 'camps']);
        Route::post('camps/{id}/register', [MyController::class, 'registerCamp'])->whereNumber('id');
        Route::delete('camp-participants/{id}', [MyController::class, 'cancelCamp'])->whereNumber('id');
    });

    // ---- مشاهده ----
    Route::middleware('permission:services.view|services.manage|services.transport')->group(function () {
        Route::get('overview', OverviewController::class);
        Route::get('vehicles', [VehicleController::class, 'index']);
        Route::get('drivers', [DriverController::class, 'index']);
        Route::get('routes', [RouteController::class, 'index']);
        Route::get('assignments', [AssignmentController::class, 'index']);
        Route::get('food/menus', [FoodMenuController::class, 'index']);
        Route::get('food/orders', [FoodOrderController::class, 'index']);
        Route::get('buffet/items', [BuffetController::class, 'index']);
        Route::get('buffet/orders', [BuffetController::class, 'orders']);
        Route::get('camps', [CampController::class, 'index']);
        Route::get('camps/{id}/participants', [CampController::class, 'participants'])->whereNumber('id');
        Route::get('classes', [ClassController::class, 'index']);
        Route::get('classes/{id}/enrollments', [ClassController::class, 'enrollments'])->whereNumber('id');
    });

    // ---- سرویس: روزانه ----
    Route::middleware('permission:services.transport|services.manage')->group(function () {
        Route::get('transport/roster', [TransportController::class, 'roster']);
        Route::post('transport/logs', [TransportController::class, 'log']);
    });

    // ---- حساسیت‌های غذایی ----
    Route::middleware('permission:services.allergies')->group(function () {
        Route::get('allergies', [AllergyController::class, 'index']);
        Route::post('allergies', [AllergyController::class, 'store']);
        Route::put('allergies/{id}', [AllergyController::class, 'update'])->whereNumber('id');
        Route::delete('allergies/{id}', [AllergyController::class, 'destroy'])->whereNumber('id');
    });

    // ---- مدیریت ----
    Route::middleware('permission:services.manage')->group(function () {
        Route::post('vehicles', [VehicleController::class, 'store']);
        Route::put('vehicles/{id}', [VehicleController::class, 'update'])->whereNumber('id');
        Route::delete('vehicles/{id}', [VehicleController::class, 'destroy'])->whereNumber('id');
        Route::post('drivers', [DriverController::class, 'store']);
        Route::put('drivers/{id}', [DriverController::class, 'update'])->whereNumber('id');
        Route::delete('drivers/{id}', [DriverController::class, 'destroy'])->whereNumber('id');
        Route::post('routes', [RouteController::class, 'store']);
        Route::put('routes/{id}', [RouteController::class, 'update'])->whereNumber('id');
        Route::delete('routes/{id}', [RouteController::class, 'destroy'])->whereNumber('id');
        Route::post('routes/{id}/stops', [RouteController::class, 'storeStop'])->whereNumber('id');
        Route::put('stops/{stopId}', [RouteController::class, 'updateStop'])->whereNumber('stopId');
        Route::delete('stops/{stopId}', [RouteController::class, 'destroyStop'])->whereNumber('stopId');
        Route::post('assignments', [AssignmentController::class, 'store']);
        Route::post('assignments/{id}/end', [AssignmentController::class, 'end'])->whereNumber('id');
        Route::delete('assignments/{id}', [AssignmentController::class, 'destroy'])->whereNumber('id');

        Route::post('food/menus', [FoodMenuController::class, 'store']);
        Route::put('food/menus/{id}', [FoodMenuController::class, 'update'])->whereNumber('id');
        Route::delete('food/menus/{id}', [FoodMenuController::class, 'destroy'])->whereNumber('id');
        Route::post('food/orders', [FoodOrderController::class, 'store']);
        Route::put('food/orders/{id}', [FoodOrderController::class, 'update'])->whereNumber('id');
        Route::delete('food/orders/{id}', [FoodOrderController::class, 'destroy'])->whereNumber('id');

        Route::post('buffet/items', [BuffetController::class, 'store']);
        Route::put('buffet/items/{id}', [BuffetController::class, 'update'])->whereNumber('id');
        Route::delete('buffet/items/{id}', [BuffetController::class, 'destroy'])->whereNumber('id');
        Route::post('buffet/orders', [BuffetController::class, 'storeOrder']);
        Route::put('buffet/orders/{id}', [BuffetController::class, 'updateOrder'])->whereNumber('id');

        Route::post('camps/{id}/participants', [CampController::class, 'addParticipant'])->whereNumber('id');
        Route::delete('camp-participants/{participantId}', [CampController::class, 'removeParticipant'])->whereNumber('participantId');
        Route::put('camps/{id}/attendance', [CampController::class, 'attendance'])->whereNumber('id');

        Route::post('classes', [ClassController::class, 'store']);
        Route::put('classes/{id}', [ClassController::class, 'update'])->whereNumber('id');
        Route::delete('classes/{id}', [ClassController::class, 'destroy'])->whereNumber('id');
        Route::post('classes/{id}/enrollments', [ClassController::class, 'addEnrollment'])->whereNumber('id');
        Route::put('class-enrollments/{enrollmentId}', [ClassController::class, 'updateEnrollment'])->whereNumber('enrollmentId');
    });
});
