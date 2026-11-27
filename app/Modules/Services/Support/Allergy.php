<?php

namespace App\Modules\Services\Support;

use Illuminate\Support\Facades\DB;

/** تطبیق حساسیت‌های ثبت‌شدهٔ دانش‌آموز با مواد غذایی */
final class Allergy
{
    /** @return string[] */
    public static function split(?string $text): array
    {
        return array_values(array_filter(array_map(fn ($s) => mb_strtolower(trim($s)), preg_split('/[,،;\n]+/u', (string) $text) ?: [])));
    }

    /** @return string[] مواد متعارض (نام ثبت‌شدهٔ حساسیت) */
    public static function conflicts(int $studentId, ?string $allergens): array
    {
        $items = self::split($allergens);
        if (! $items) {
            return [];
        }
        $mine = DB::table('food_allergies')->where('student_id', $studentId)->pluck('allergen')->all();
        $hit = [];
        foreach ($mine as $a) {
            $needle = mb_strtolower(trim($a));
            foreach ($items as $it) {
                if ($needle !== '' && (str_contains($it, $needle) || str_contains($needle, $it))) {
                    $hit[] = $a;
                    break;
                }
            }
        }

        return $hit;
    }
}
