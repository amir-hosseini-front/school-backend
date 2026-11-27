<?php

namespace App\Modules\Homework\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class HomeworkFile extends Model
{
    use BelongsToSchool;

    protected $fillable = ['owner_type', 'owner_id', 'path', 'original_name', 'mime', 'size'];

    protected $hidden = ['path'];

    /** حذف فایل‌های یک مالک (تکلیف یا پاسخ) از دیسک و دیتابیس */
    public static function purge(string $type, array $ownerIds): void
    {
        $files = static::where('owner_type', $type)->whereIn('owner_id', $ownerIds)->get();
        foreach ($files as $file) {
            Storage::disk('local')->delete($file->path);
            $file->delete();
        }
    }
}
