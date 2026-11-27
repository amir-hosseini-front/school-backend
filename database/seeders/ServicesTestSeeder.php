<?php

namespace Database\Seeders;

use App\Models\School;
use App\Modules\Services\Models\BuffetItem;
use App\Modules\Services\Models\Driver;
use App\Modules\Services\Models\FoodAllergy;
use App\Modules\Services\Models\FoodMenu;
use App\Modules\Services\Models\ServiceClass;
use App\Modules\Services\Models\Stop;
use App\Modules\Services\Models\TransportRoute;
use App\Modules\Services\Models\Vehicle;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Seeder;

/**
 * داده نمونه برای ماژول سرویس و تغذیه (فقط توسعه).
 * اجرا: php artisan db:seed --class=ServicesTestSeeder
 */
class ServicesTestSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(['code' => 'demo'], ['name' => 'مدرسه نمونه']);
        $sid = $school->id;
        $w = fn (string $m) => $m::withoutGlobalScopes();

        $driver = $w(Driver::class)->firstOrCreate(['school_id' => $sid, 'name' => 'آقای رضایی'], ['mobile' => '09121110001', 'license_no' => 'D-1234', 'license_expires_on' => now()->addMonths(10)->toDateString()]);
        $vehicle = $w(Vehicle::class)->firstOrCreate(['school_id' => $sid, 'plate' => '12 ب 345 - 11'], ['model' => 'ون ۱۵ نفره', 'capacity' => 15, 'driver_id' => $driver->id, 'insurance_expires_on' => now()->addDays(20)->toDateString(), 'inspection_expires_on' => now()->addMonths(5)->toDateString()]);
        $route = $w(TransportRoute::class)->firstOrCreate(['school_id' => $sid, 'name' => 'مسیر شمال شهر'], ['vehicle_id' => $vehicle->id, 'fee_amount' => 24000000, 'installments' => 4, 'morning_time' => '06:45', 'afternoon_time' => '13:30']);
        $order = 0;
        foreach (['میدان اول' => '06:45', 'بلوار گلستان' => '06:55', 'خیابان سوم' => '07:05'] as $name => $time) {
            $w(Stop::class)->firstOrCreate(['school_id' => $sid, 'route_id' => $route->id, 'name' => $name], ['pickup_time' => $time, 'sort_order' => ++$order]);
        }

        for ($d = 0; $d < 5; $d++) {
            $w(FoodMenu::class)->firstOrCreate(['school_id' => $sid, 'menu_date' => now()->addDays($d)->toDateString(), 'title' => ['چلوکباب', 'قرمه‌سبزی', 'ماکارونی', 'عدس‌پلو', 'کوکو سبزی'][$d]], [
                'items' => 'برنج، خورش، سالاد', 'allergens' => $d === 2 ? 'گلوتن، تخم‌مرغ' : null, 'price' => 650000, 'capacity' => 200, 'order_deadline' => now()->addDays($d)->setTime(8, 0),
            ]);
        }

        foreach ([['نوشیدنی', 120000, 40, null], ['ساندویچ', 350000, 25, 'گلوتن'], ['شکلات', 90000, 3, 'شیر، آجیل']] as [$n, $p, $stock, $al]) {
            $w(BuffetItem::class)->firstOrCreate(['school_id' => $sid, 'name' => $n], ['price' => $p, 'stock' => $stock, 'allergens' => $al]);
        }

        $w(ServiceClass::class)->firstOrCreate(['school_id' => $sid, 'title' => 'والیبال'], ['kind' => 'sports', 'schedule' => 'یکشنبه‌ها ۱۴ تا ۱۵:۳۰', 'fee' => 6000000, 'capacity' => 20]);
        $w(ServiceClass::class)->firstOrCreate(['school_id' => $sid, 'title' => 'نقاشی'], ['kind' => 'arts', 'schedule' => 'سه‌شنبه‌ها ۱۴ تا ۱۵', 'fee' => 4500000, 'capacity' => 12]);

        $student = $w(Student::class)->where('school_id', $sid)->where('status', 'active')->first();
        if ($student) {
            $w(FoodAllergy::class)->firstOrCreate(['school_id' => $sid, 'student_id' => $student->id, 'allergen' => 'گلوتن'], ['severity' => 'severe', 'note' => 'سلیاک']);
        }
    }
}
