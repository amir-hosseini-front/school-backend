<?php

namespace App\Modules\OnlineExam\Support;

use App\Modules\OnlineExam\Models\ExamQuestion;
use App\Support\Digits;
use Illuminate\Validation\ValidationException;

/**
 * انواع سؤال: اعتبارسنجی محتوا، نمای دانش‌آموز (بدون پاسخ صحیح) و تصحیح خودکار.
 *
 * ساختار data هر نوع:
 *  mcq         {options: string[2..6], correct: int}
 *  true_false  {correct: bool}
 *  fill_blank  {blanks: string[][]}   متن سؤال با «___» (سه زیرخط یا بیشتر) جای خالی را نشان می‌دهد
 *  matching    {pairs: [{left, right}]}
 *  essay       {guide: ?string}       راهنمای تصحیح برای معلم
 *
 * ساختار پاسخ دانش‌آموز:
 *  mcq: int | true_false: bool | fill_blank: string[] | matching: {شاخص چپ: شاخص راست} | essay: string
 */
final class QuestionTypes
{
    public const TYPES = ['mcq', 'true_false', 'fill_blank', 'matching', 'essay'];

    public const LABELS = [
        'mcq' => 'چهارگزینه‌ای',
        'true_false' => 'درست/غلط',
        'fill_blank' => 'جای‌خالی',
        'matching' => 'وصل‌کردنی',
        'essay' => 'تشریحی',
    ];

    public static function blankCount(string $text): int
    {
        return preg_match_all('/_{3,}/u', $text);
    }

    /** اعتبارسنجی و پاک‌سازی data. @throws ValidationException */
    public static function validateData(string $type, string $text, mixed $data): array
    {
        $data = is_array($data) ? $data : [];

        switch ($type) {
            case 'mcq':
                $options = array_values(array_filter(array_map(fn ($o) => trim((string) $o), (array) ($data['options'] ?? [])), fn ($o) => $o !== ''));
                if (count($options) < 2 || count($options) > 6) {
                    self::fail('data.options', 'سؤال چندگزینه‌ای باید ۲ تا ۶ گزینه داشته باشد.');
                }
                $correct = $data['correct'] ?? null;
                if (! is_numeric($correct) || (int) $correct < 0 || (int) $correct >= count($options)) {
                    self::fail('data.correct', 'گزینه صحیح را مشخص کنید.');
                }

                return ['options' => $options, 'correct' => (int) $correct];

            case 'true_false':
                if (! array_key_exists('correct', $data) || ! is_bool(filter_var($data['correct'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE))) {
                    self::fail('data.correct', 'پاسخ صحیح (درست یا غلط) را مشخص کنید.');
                }

                return ['correct' => filter_var($data['correct'], FILTER_VALIDATE_BOOLEAN)];

            case 'fill_blank':
                $n = self::blankCount($text);
                if ($n < 1) {
                    self::fail('text', 'متن سؤال باید دست‌کم یک جای خالی (___) داشته باشد.');
                }
                $blanks = [];
                foreach (array_values((array) ($data['blanks'] ?? [])) as $accepted) {
                    $list = array_values(array_unique(array_filter(array_map(fn ($a) => trim((string) $a), (array) $accepted), fn ($a) => $a !== '')));
                    $blanks[] = $list;
                }
                if (count($blanks) !== $n || in_array([], $blanks, true)) {
                    self::fail('data.blanks', "برای هر یک از {$n} جای خالی دست‌کم یک پاسخ صحیح وارد کنید.");
                }

                return ['blanks' => $blanks];

            case 'matching':
                $pairs = [];
                foreach ((array) ($data['pairs'] ?? []) as $p) {
                    $l = trim((string) ($p['left'] ?? ''));
                    $r = trim((string) ($p['right'] ?? ''));
                    if ($l !== '' && $r !== '') {
                        $pairs[] = ['left' => $l, 'right' => $r];
                    }
                }
                if (count($pairs) < 2 || count($pairs) > 8) {
                    self::fail('data.pairs', 'سؤال وصل‌کردنی باید ۲ تا ۸ جفت کامل داشته باشد.');
                }

                return ['pairs' => $pairs];

            case 'essay':
                $guide = trim((string) ($data['guide'] ?? ''));

                return ['guide' => $guide !== '' ? mb_substr($guide, 0, 5000) : null];
        }

        self::fail('type', 'نوع سؤال نامعتبر است.');
    }

    // ------------------------------------------------------------------ نمای دانش‌آموز

    /** ترتیب تصادفی گزینه‌ها / ستون راست برای یک سؤال */
    public static function layoutFor(ExamQuestion $q, bool $shuffleOptions): ?array
    {
        if ($q->type === 'mcq') {
            $idx = array_keys($q->data['options']);
            if ($shuffleOptions) {
                shuffle($idx);
            }

            return $idx;
        }
        if ($q->type === 'matching') {
            $idx = array_keys($q->data['pairs']);
            shuffle($idx); // ستون راست همیشه به‌هم‌ریخته است

            return $idx;
        }

        return null;
    }

    /** سؤال بدون هیچ سرنخی از پاسخ صحیح */
    public static function publicView(ExamQuestion $q, ?array $order): array
    {
        $view = [
            'id' => $q->id,
            'type' => $q->type,
            'text' => $q->text,
            'points' => $q->points,
            'has_media' => ! empty($q->media_path),
            'media_mime' => $q->media_mime,
        ];

        switch ($q->type) {
            case 'mcq':
                $order ??= array_keys($q->data['options']);
                $view['options'] = array_map(fn ($i) => ['i' => $i, 'text' => $q->data['options'][$i]], $order);
                break;
            case 'fill_blank':
                $view['blank_count'] = count($q->data['blanks']);
                break;
            case 'matching':
                $order ??= array_keys($q->data['pairs']);
                $view['lefts'] = array_map(fn ($i, $p) => ['i' => $i, 'text' => $p['left']], array_keys($q->data['pairs']), $q->data['pairs']);
                $view['rights'] = array_map(fn ($i) => ['i' => $i, 'text' => $q->data['pairs'][$i]['right']], $order);
                break;
        }

        return $view;
    }

    /** پاسخ صحیح برای نمایش پس از انتشار نتیجه */
    public static function correctAnswer(ExamQuestion $q): mixed
    {
        return match ($q->type) {
            'mcq' => ['index' => $q->data['correct'], 'text' => $q->data['options'][$q->data['correct']] ?? null],
            'true_false' => $q->data['correct'],
            'fill_blank' => $q->data['blanks'],
            'matching' => $q->data['pairs'],
            default => null,
        };
    }

    // ------------------------------------------------------------------ پاسخ و تصحیح

    /** پیش‌نویس پاسخ را به ساختار امن و کوچک تبدیل می‌کند (ورودی کاربر قابل اعتماد نیست) */
    public static function cleanResponse(ExamQuestion $q, mixed $r): mixed
    {
        switch ($q->type) {
            case 'mcq':
                return (is_numeric($r) && isset($q->data['options'][(int) $r])) ? (int) $r : null;
            case 'true_false':
                return is_bool($r) ? $r : (in_array($r, ['true', 'false', 1, 0, '1', '0'], true) ? filter_var($r, FILTER_VALIDATE_BOOLEAN) : null);
            case 'fill_blank':
                $out = [];
                for ($i = 0, $n = count($q->data['blanks']); $i < $n; $i++) {
                    $out[] = is_array($r) && isset($r[$i]) && is_scalar($r[$i]) ? mb_substr(trim((string) $r[$i]), 0, 300) : '';
                }

                return $out;
            case 'matching':
                $out = [];
                $max = count($q->data['pairs']);
                foreach ((array) $r as $l => $right) {
                    if (is_numeric($l) && is_numeric($right) && (int) $l >= 0 && (int) $l < $max && (int) $right >= 0 && (int) $right < $max) {
                        $out[(int) $l] = (int) $right;
                    }
                }

                return $out;
            case 'essay':
                return is_scalar($r) ? mb_substr(trim((string) $r), 0, 20000) : '';
        }

        return null;
    }

    public static function isBlank(ExamQuestion $q, mixed $r): bool
    {
        return match ($q->type) {
            'mcq', 'true_false' => $r === null,
            'fill_blank' => ! array_filter((array) $r, fn ($x) => $x !== ''),
            'matching' => empty($r),
            'essay' => trim((string) $r) === '',
            default => true,
        };
    }

    /**
     * تصحیح یک پاسخ (پاسخ باید با cleanResponse پاک‌سازی شده باشد).
     * @return array{score:?float, correct:?bool, blank:bool, manual:bool}
     */
    public static function grade(ExamQuestion $q, mixed $r, float $negativeRatio): array
    {
        $blank = self::isBlank($q, $r);
        $points = (float) $q->points;

        if ($q->type === 'essay') {
            // پاسخ خالی صفر می‌گیرد و نیازی به تصحیح ندارد
            return $blank
                ? ['score' => 0.0, 'correct' => false, 'blank' => true, 'manual' => false]
                : ['score' => null, 'correct' => null, 'blank' => false, 'manual' => true];
        }

        if ($blank) {
            return ['score' => 0.0, 'correct' => false, 'blank' => true, 'manual' => false];
        }

        switch ($q->type) {
            case 'mcq':
            case 'true_false':
                $ok = $r === $q->data['correct'];
                $score = $ok ? $points : (0.0 - round($points * $negativeRatio, 2));

                return ['score' => $score, 'correct' => $ok, 'blank' => false, 'manual' => false];

            case 'fill_blank':
                $right = 0;
                foreach ($q->data['blanks'] as $i => $accepted) {
                    $given = self::norm((string) ($r[$i] ?? ''));
                    if ($given !== '' && in_array($given, array_map([self::class, 'norm'], $accepted), true)) {
                        $right++;
                    }
                }
                $total = count($q->data['blanks']);

                return ['score' => round($points * $right / $total, 2), 'correct' => $right === $total, 'blank' => false, 'manual' => false];

            case 'matching':
                $right = 0;
                foreach ($q->data['pairs'] as $i => $_) {
                    if (isset($r[$i]) && (int) $r[$i] === $i) {
                        $right++;
                    }
                }
                $total = count($q->data['pairs']);

                return ['score' => round($points * $right / $total, 2), 'correct' => $right === $total, 'blank' => false, 'manual' => false];
        }

        return ['score' => 0.0, 'correct' => false, 'blank' => $blank, 'manual' => false];
    }

    /** یکسان‌سازی متن برای مقایسه پاسخ جای‌خالی (ارقام، ی/ک عربی، فاصله، حروف بزرگ) */
    public static function norm(string $s): string
    {
        $s = Digits::toLatin($s) ?? '';
        $s = strtr($s, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه', 'ؤ' => 'و', 'أ' => 'ا', 'إ' => 'ا']);
        $s = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{0640}\x{064B}-\x{065F}]/u', '', $s); // نیم‌فاصله و علائم جهت، کشیده، اعراب
        $s = preg_replace('/[\.\,\;\:\!\?،؛؟]+/u', '', $s);
        $s = preg_replace('/\s+/u', ' ', $s);

        return mb_strtolower(trim($s));
    }

    private static function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => [$message]]);
    }
}
