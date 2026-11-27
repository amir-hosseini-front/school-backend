<?php

namespace App\Modules\Portal\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** تنظیمات اعلان کاربر برای یک دسته (درون‌برنامه/پیامک/ایمیل) */
class NotificationPref extends Model
{
    use BelongsToSchool;

    /** دسته‌های قابل تنظیم؛ هم‌نام با دسته‌های ماژول ارتباطات */
    public const CATEGORIES = ['homework', 'exams', 'grades', 'attendance', 'requests', 'camps', 'announcements'];

    protected $table = 'portal_notification_prefs';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['inapp' => 'boolean', 'sms' => 'boolean', 'email' => 'boolean'];
    }
}
