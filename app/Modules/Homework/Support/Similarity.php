<?php

namespace App\Modules\Homework\Support;

use App\Support\Digits;

/**
 * تشخیص احتمالیِ شباهت پاسخ‌های متنی (شباهت ژاکارد روی دنباله‌های ۳کلمه‌ای).
 * فقط نشانه برای بررسی معلم است، نه اثبات تقلب.
 */
final class Similarity
{
    private const MIN_WORDS = 8;

    /**
     * @param array<int, string> $texts studentId => متن
     * @return array<int, array{a:int,b:int,score:float}>
     */
    public static function pairs(array $texts, float $threshold = 0.8): array
    {
        $sets = [];
        foreach ($texts as $id => $text) {
            $set = self::shingles((string) $text);
            if ($set) {
                $sets[$id] = $set;
            }
        }

        $ids = array_keys($sets);
        $pairs = [];
        $n = count($ids);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $a = $sets[$ids[$i]];
                $b = $sets[$ids[$j]];
                $inter = count(array_intersect_key($a, $b));
                $union = count($a) + count($b) - $inter;
                $score = $union ? $inter / $union : 0.0;
                if ($score >= $threshold) {
                    $pairs[] = ['a' => $ids[$i], 'b' => $ids[$j], 'score' => round($score, 3)];
                }
            }
        }

        usort($pairs, fn ($x, $y) => $y['score'] <=> $x['score']);

        return array_slice($pairs, 0, 50);
    }

    /** @return array<string,int> */
    private static function shingles(string $text): array
    {
        $text = Digits::toLatin($text) ?? '';
        $text = str_replace(['ي', 'ك', 'ة'], ['ی', 'ک', 'ه'], $text);
        $text = mb_strtolower(preg_replace('/[\p{P}\p{S}\s]+/u', ' ', $text) ?? '');
        $words = array_values(array_filter(explode(' ', trim($text))));

        if (count($words) < self::MIN_WORDS) {
            return [];
        }

        $set = [];
        for ($i = 0; $i + 2 < count($words); $i++) {
            $set[$words[$i].' '.$words[$i + 1].' '.$words[$i + 2]] = 1;
        }

        return $set;
    }
}
