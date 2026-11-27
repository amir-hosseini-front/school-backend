#!/usr/bin/env bash
# به‌روزرسانی امن بک‌اند — روی سرور، از ریشهٔ پروژهٔ لاراول اجرا کنید:  bash deploy/update.sh
# ترتیب: کد جدید → وابستگی‌ها → «php artisan app:update» (پشتیبان رمزشده، حالت تعمیر، migrate، مجوزها، کش، بازگشت)
set -euo pipefail

if [ ! -f artisan ]; then echo "این اسکریپت را از ریشهٔ پروژهٔ لاراول اجرا کنید." >&2; exit 1; fi

echo "== ۱) دریافت کد جدید =="
if [ -d .git ]; then git pull --ff-only; else echo "(پروژه git ندارد؛ فایل‌های جدید را قبلاً کپی کرده‌اید؟)"; fi

echo "== ۲) وابستگی‌ها =="
composer install --no-dev --optimize-autoloader --no-interaction

echo "== ۳) به‌روزرسانی داده و کش (با پشتیبان خودکار) =="
php artisan app:update --rollback

echo "== ۴) بهینه‌سازی =="
php artisan config:cache && php artisan route:cache && php artisan view:cache || true
php artisan event:cache || true

echo "انجام شد. صفحهٔ «امنیت ← سلامت و خطاها» را نگاه کنید."
