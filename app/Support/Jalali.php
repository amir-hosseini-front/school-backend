<?php

namespace App\Support;

use Carbon\Carbon;

final class Jalali
{
    /** @return array{0:int,1:int,2:int} [سال، ماه، روز] میلادی */
    public static function toGregorian(int $jy, int $jm, int $jd): array
    {
        $gy = $jy <= 979 ? 621 : 1600;
        $jy -= $jy <= 979 ? 0 : 979;
        $days = 365 * $jy + intdiv($jy, 33) * 8 + intdiv(($jy % 33) + 3, 4) + 78 + $jd
            + ($jm < 7 ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);

        $gy += 400 * intdiv($days, 146097);
        $days %= 146097;

        if ($days > 36524) {
            $gy += 100 * intdiv(--$days, 36524);
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }

        $gy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $gy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        $gd = $days + 1;
        $months = [0, 31, (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        for ($gm = 0; $gm < 13; $gm++) {
            if ($gd <= $months[$gm]) {
                break;
            }
            $gd -= $months[$gm];
        }

        return [$gy, $gm, $gd];
    }

    /**
     * تاریخ متنی (شمسی مثل 1385/07/01 یا میلادی مثل 2006-09-23) را به ISO میلادی تبدیل می‌کند.
     * رشته خالی → null ، نامعتبر → false
     */
    public static function parseToIso(?string $value): string|null|false
    {
        $value = trim((string) Digits::toLatin($value));
        if ($value === '') {
            return null;
        }

        if (! preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $value, $m)) {
            return false;
        }

        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if ($mo < 1 || $mo > 12 || $d < 1 || $d > 31) {
            return false;
        }

        if ($y < 1700) {
            [$y, $mo, $d] = self::toGregorian($y, $mo, $d);
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : false;
    }

    /**
     * بازه یک ماه شمسی به تاریخ میلادی.
     * @return array{0: Carbon, 1: Carbon, 2: int} [شروع، پایان، تعداد روز]
     */
    public static function monthRange(int $jy, int $jm): array
    {
        [$sy, $sm, $sd] = self::toGregorian($jy, $jm, 1);
        [$ey, $em, $ed] = self::toGregorian($jm === 12 ? $jy + 1 : $jy, $jm === 12 ? 1 : $jm + 1, 1);

        $start = Carbon::create($sy, $sm, $sd)->startOfDay();
        $end = Carbon::create($ey, $em, $ed)->startOfDay()->subDay();

        return [$start, $end, (int) $start->diffInDays($end) + 1];
    }

    /** @return array{0:int,1:int,2:int} [سال، ماه، روز] شمسی */
    public static function fromGregorian(int $gy, int $gm, int $gd): array
    {
        $gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $jy = $gy <= 1600 ? 0 : 979;
        $gy -= $gy <= 1600 ? 621 : 1600;
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 365 * $gy + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) - 80 + $gd + $gdm[$gm - 1];
        $jy += 33 * intdiv($days, 12053);
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        $jm = $days < 186 ? 1 + intdiv($days, 31) : 7 + intdiv($days - 186, 30);
        $jd = 1 + ($days < 186 ? $days % 31 : ($days - 186) % 30);

        return [$jy, $jm, $jd];
    }

    /** نمایش تاریخ میلادی به‌صورت شمسی (۱۴۰۵/۰۸/۱۰) */
    public static function format(Carbon $date): string
    {
        [$y, $m, $d] = self::fromGregorian($date->year, $date->month, $date->day);

        return sprintf('%04d/%02d/%02d', $y, $m, $d);
    }
}
