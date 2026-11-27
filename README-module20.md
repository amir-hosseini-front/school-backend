# ماژول ۲۰ — امنیت، نقش‌ها و مدیریت دسترسی (بک‌اند)

## نصب
1. محتوای پوشهٔ `backend/` را روی پروژهٔ لاراول کپی کنید (فایل‌های مشترک `config/modules.php`، `routes/console.php`، `README.md` جایگزین می‌شوند).
2. `php artisan migrate`
3. `php artisan db:seed --class=PermissionSeeder` (مجوزهای `security.*`)
4. `php artisan event:clear` و `php artisan config:clear`
5. cron سرور: `* * * * * php artisan schedule:run` (پشتیبان خودکار، پاک‌سازی، ضربان)
6. در «امنیت ← نمای کلی» مورد «لایهٔ امنیتی فعال است» باید سبز باشد.

## اصلاح باگ ماژول ۱۹
سه مدل `ReportKpi`، `ReportSchedule`، `ReportRun` در بستهٔ ماژول ۱۹ به‌جای خط جدید، متن لفظی `\n` داشتند (خطای نحوی PHP). نسخهٔ اصلاح‌شده در این بسته است.

## نکات مهم
- کد روی PHP اجرا نشده است (محیط ساخت PHP نداشت)؛ پیش از تولید روی نسخهٔ آزمایشی اجرا کنید.
- با پروژهٔ واقعی (Laravel 12، Sanctum 4، spatie v6، نقش super-admin، ورود با `login`/`password`) تطبیق داده شده است.
- لایهٔ امنیتی با شنوندهٔ `app/Listeners/Security/BootSecurity` فعال می‌شود؛ اگر کشف خودکار رویداد خاموش است، در `AppServiceProvider::boot` بنویسید:
  `Event::listen(\Illuminate\Routing\Events\RouteMatched::class, \App\Listeners\Security\BootSecurity::class);`
- محدودیت کلاس/درس/پایه خودکار اعمال می‌شود: روی مدل‌های `config/security.php → scoped_models` (دانش‌آموز، جلسهٔ دفتر کلاسی، حضور و غیاب روزانه، تکلیف، آزمون نمره‌ای و آنلاین، برنامه هفتگی، کلاس آنلاین) یک Global Scope برای همان کاربر اضافه می‌شود و پارامترهای `classroom_id`/`subject_id`/`grade_id` خارج از محدوده ۴۰۳ می‌گیرند. مدل دیگری را در همان فایل اضافه کنید.
- پرونده‌های محرمانه فقط روی مسیرهای `config/security.php → confidential_routes` (پیش‌فرض: پرونده پزشکی) کنترل می‌شوند؛ مسیر مشاوره/انضباط را همان‌جا اضافه کنید.
- پشتیبان با `APP_KEY` رمز می‌شود؛ بدون آن بازیابی ممکن نیست. بازیابی: `php artisan security:restore {id}`.

## فراموشی رمز و نسخه‌های قبلی رکوردها
- **فراموشی رمز:** `POST security/recovery/request|reset` (بدون ورود). کد شش‌رقمی ۱۰ دقیقه‌ای در صف `notification_outbox` (کانال sms، topic `recovery`) ثبت می‌شود؛ ارسال واقعی پیامک با ماژول پیام‌رسانی (Comms) است که صف را خالی می‌کند. اگر کاربر دومرحله‌ای دارد، کد برنامه هم لازم است. فقط برای کاربران مدرسه‌ای دارای موبایل (مدیر کل سامانه با مدیر دیگر بازنشانی می‌شود). در محیط local کد در `storage/logs` نوشته می‌شود. خاموش/روشن: «تنظیمات ← سیاست‌ها ← بخش سراسری».
- **نسخه‌های قبلی:** بر پایهٔ `audit_logs` برای دانش‌آموز، کارمند و ولی (مدل‌ها در `config/security.php → versioned_models`). بازگردانی یک ویرایش، بازیابی رکورد حذف‌شده (بدون وابستگی‌های زنجیره‌ایِ پاک‌شده) و ثبت خودکار خود بازگردانی. مجوز جدید: `security.versions` (دوباره PermissionSeeder را اجرا کنید).
- فایل `login.component.ts` فرانت جایگزین شده (فقط لینک «رمز عبور را فراموش کرده‌اید؟» اضافه شده).
