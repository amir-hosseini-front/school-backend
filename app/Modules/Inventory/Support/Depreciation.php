<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Models\Asset;
use Illuminate\Support\Carbon;

/** استهلاک خط مستقیم: (بهای خرید − ارزش اسقاط) ÷ عمر مفید، به‌صورت روزشمار */
final class Depreciation
{
    /** @return array{annual: float, accumulated: float, book_value: float, age_years: float} */
    public static function of(Asset $a, ?Carbon $at = null): array
    {
        $cost = (float) $a->purchase_cost;
        $life = (int) $a->useful_life_years;
        if (! $a->purchase_date || $life <= 0 || $cost <= 0) {
            return ['annual' => 0.0, 'accumulated' => 0.0, 'book_value' => $cost, 'age_years' => 0.0];
        }
        $at ??= Carbon::today();
        $ageYears = max(0.0, $a->purchase_date->diffInDays($at, false) / 365.25);
        $depreciable = max(0.0, $cost - (float) $a->salvage_value);
        $annual = $depreciable / $life;
        $acc = min($depreciable, $annual * $ageYears);

        return ['annual' => round($annual), 'accumulated' => round($acc), 'book_value' => round($cost - $acc), 'age_years' => round($ageYears, 1)];
    }
}
