<?php

namespace Database\Seeders;

use App\Models\School;
use App\Modules\Inventory\Models\Asset;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockItem;
use Illuminate\Database\Seeder;

/**
 * داده نمونه برای ماژول انبار (فقط توسعه).
 * اجرا: php artisan db:seed --class=InventoryTestSeeder
 */
class InventoryTestSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(['code' => 'demo'], ['name' => 'مدرسه نمونه']);
        $sid = $school->id;

        $lab = Location::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'name' => 'آزمایشگاه کامپیوتر'], ['kind' => 'room']);
        $store = Location::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'name' => 'انبار مرکزی'], ['kind' => 'storage']);

        foreach ([
            ['AST-0001', 'رایانهٔ رومیزی', 'تجهیزات رایانه', $lab->id, 180000000, 5],
            ['AST-0002', 'پروژکتور', 'تجهیزات آموزشی', $lab->id, 95000000, 6],
            ['AST-0003', 'میز و صندلی معلم', 'مبلمان', $store->id, 30000000, 10],
        ] as [$code, $name, $cat, $loc, $cost, $life]) {
            Asset::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'code' => $code], [
                'name' => $name, 'category' => $cat, 'location_id' => $loc, 'purchase_date' => now()->subYears(2)->toDateString(), 'purchase_cost' => $cost,
                'useful_life_years' => $life, 'salvage_value' => $cost * 0.1, 'warranty_expires_on' => now()->addDays(30)->toDateString(), 'status' => 'available',
            ]);
        }
        foreach ([['گچ', 'جعبه', 12, 10, 450000], ['ماژیک وایت‌برد', 'عدد', 4, 20, 350000], ['کاغذ A4', 'بسته', 40, 15, 2800000]] as [$n, $u, $q, $min, $cost]) {
            StockItem::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'name' => $n], ['unit' => $u, 'quantity' => $q, 'min_stock' => $min, 'unit_cost' => $cost, 'location_id' => $store->id]);
        }
    }
}
