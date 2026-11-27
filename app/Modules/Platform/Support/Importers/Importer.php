<?php

namespace App\Modules\Platform\Support\Importers;

interface Importer
{
    public function label(): string;

    public function permission(): string;

    /** @return string[] */
    public function columns(): array;

    /** @return string[] ستون‌های اجباری فایل */
    public function required(): array;

    public function example(): array;

    /** @return string[] توضیح کوتاه برای کاربر */
    public function notes(): array;

    /**
     * یک ردیف را بررسی می‌کند.
     *
     * @return array{0: ?array, 1: string[]} [داده‌ٔ آمادهٔ ثبت یا null، خطاها]
     */
    public function parse(array $row, array &$context): array;

    public function store(array $data): void;

    /** @return array<string,mixed> نمایش خلاصهٔ ردیف در پیش‌نمایش */
    public function summary(array $data): array;
}
