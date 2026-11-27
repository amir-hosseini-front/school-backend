<?php

namespace App\Modules\Platform\Support\Importers;

use App\Modules\Timetable\Models\Holiday;
use App\Support\Jalali;
use Illuminate\Support\Facades\DB;

/** ورود گروهی تعطیلات (به‌ویژه تعطیلات قمری که هر سال تغییر می‌کند) */
final class HolidayImporter implements Importer
{
    private const KINDS = ['official' => 'official', 'رسمی' => 'official', 'school' => 'school', 'مدرسه' => 'school', 'اختصاصی مدرسه' => 'school'];

    public function label(): string
    {
        return 'تعطیلات و مناسبت‌های تقویم';
    }

    public function permission(): string
    {
        return 'timetable.manage';
    }

    public function columns(): array
    {
        return ['date_from', 'date_to', 'title', 'kind'];
    }

    public function required(): array
    {
        return ['date_from', 'title'];
    }

    public function example(): array
    {
        return ['1405/04/08', '1405/04/09', 'تاسوعا و عاشورا', 'رسمی'];
    }

    public function notes(): array
    {
        return [
            'date_to خالی = تعطیلی یک‌روزه. تاریخ‌ها شمسی (1405/04/08) یا میلادی.',
            'نوع: رسمی یا مدرسه (خالی = رسمی). تعطیلات اختصاصی یک کلاس را از صفحهٔ تعطیلات ثبت کنید.',
            'تعطیلات ثابت شمسی در صفحهٔ «تعطیلات» با یک دکمه اضافه می‌شود؛ این‌جا برای مناسبت‌های قمری و تعطیلی‌های خاص است. موارد تکراری نادیده گرفته می‌شود.',
        ];
    }

    public function parse(array $row, array &$context): array
    {
        $errors = [];
        $from = Jalali::parseToIso($row['date_from'] ?? null);
        $to = ($row['date_to'] ?? null) === null ? $from : Jalali::parseToIso($row['date_to']);
        $kind = ($row['kind'] ?? null) === null ? 'official' : (self::KINDS[mb_strtolower((string) $row['kind'])] ?? null);
        $title = trim((string) ($row['title'] ?? ''));

        if (! $from) { $errors[] = 'تاریخ شروع معتبر نیست.'; }
        if ($to === false || ($from && $to && $to < $from)) { $errors[] = 'تاریخ پایان معتبر نیست یا قبل از شروع است.'; }
        if ($title === '' || mb_strlen($title) > 150) { $errors[] = 'عنوان لازم است (حداکثر ۱۵۰ نویسه).'; }
        if (! $kind) { $errors[] = 'نوع باید «رسمی» یا «مدرسه» باشد.'; }
        if ($errors) {
            return [null, $errors];
        }

        $key = $from.'|'.$to.'|'.$title;
        if (isset($context['seen'][$key])) {
            return [null, ['این تعطیلی در فایل تکراری است.']];
        }
        $context['seen'][$key] = true;
        if (Holiday::where('date_from', $from)->where('date_to', $to)->where('title', $title)->exists()) {
            return [null, ['از قبل ثبت شده است.']];
        }

        return [['date_from' => $from, 'date_to' => $to, 'title' => $title, 'kind' => $kind, 'classroom_id' => null], []];
    }

    public function store(array $data): void
    {
        DB::transaction(fn () => (new Holiday($data))->save());
    }

    public function summary(array $data): array
    {
        return ['از' => $data['date_from'], 'تا' => $data['date_to'], 'عنوان' => $data['title'], 'نوع' => $data['kind'] === 'official' ? 'رسمی' : 'مدرسه'];
    }
}
