<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // تنظیمات امنیتی: یک ردیف سراسری (school_id = null) و یک ردیف برای هر مدرسه
        Schema::create('security_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->unique();
            $table->json('data');
            $table->timestamps();
        });

        // وضعیت امنیتی هر کاربر (دو مرحله‌ای، تغییر اجباری رمز)
        Schema::create('security_user_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->text('two_factor_secret')->nullable(); // رمزشده
            $table->text('two_factor_recovery')->nullable(); // رمزشده (فهرست هش کدهای بازیابی)
            $table->dateTime('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->boolean('must_change_password')->default(false);
            $table->dateTime('password_changed_at')->nullable();
            $table->timestamps();
        });

        // نشست‌ها/دستگاه‌های واردشده (هر نشست = یک توکن Sanctum)
        Schema::create('security_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('token_id')->nullable()->unique();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('device_hash', 40)->nullable();
            $table->string('device', 80)->nullable();
            $table->string('browser', 40)->nullable();
            $table->string('platform', 40)->nullable();
            $table->string('two_factor_state', 10)->default('n/a'); // n/a | pending | verified
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable(); // logout | revoked | idle | expired | password
            $table->timestamps();

            $table->index(['user_id', 'ended_at']);
        });

        // سوابق ورود (موفق، ناموفق، قفل، دومرحله‌ای)
        Schema::create('security_login_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('identifier', 120)->nullable();
            $table->string('status', 12); // success | failed | locked | unlock | 2fa_ok | 2fa_failed
            $table->string('reason', 60)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('device', 80)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['identifier', 'created_at']);
            $table->index(['ip', 'created_at']);
            $table->index('created_at');
        });

        // رویدادهای امنیتی و ثبت دسترسی به پرونده‌های محرمانه
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index(); // عامل
            $table->string('event', 50)->index();
            $table->string('severity', 10)->default('info'); // info | warning | critical
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index('created_at');
        });

        // برچسب فارسی و توضیح نقش‌های سفارشی هر مدرسه (خود نقش در جدول roles است)
        Schema::create('security_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('role_id')->unique();
            $table->string('label', 80);
            $table->string('description', 300)->nullable();
            $table->string('based_on', 80)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index('school_id');
        });

        // محدودیت دسترسی به کلاس / درس / پایه
        Schema::create('security_access_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('scope_type', 12); // classroom | subject | grade
            $table->unsignedBigInteger('scope_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'scope_type', 'scope_id']);
            $table->index(['school_id', 'user_id']);
        });

        // متن‌های رضایت و حریم خصوصی
        Schema::create('security_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('audience', 12)->default('all'); // all | guardian | student | staff
            $table->timestamps();

            $table->index('school_id');
        });

        Schema::create('security_consent_acceptances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->index();
            $table->foreignId('consent_id')->constrained('security_consents')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedInteger('version');
            $table->string('ip', 45)->nullable();
            $table->dateTime('accepted_at');

            $table->unique(['consent_id', 'user_id', 'version']);
        });

        // مجوز دسترسی به پرونده‌های محرمانه (برای حالت اجباری)
        Schema::create('security_confidential_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('resource_type', 30);
            $table->unsignedBigInteger('resource_id')->nullable(); // null = همهٔ پرونده‌های این نوع
            $table->string('reason', 300);
            $table->dateTime('expires_at');
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'resource_type']);
        });

        // مجوز موقت مدیر کل سامانه برای ورود به داده‌های یک مدرسه
        Schema::create('security_support_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index(); // مدیر کل
            $table->string('reason', 300);
            $table->dateTime('expires_at');
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'user_id']);
        });

        // فهرست پشتیبان‌ها (خود فایل‌ها روی دیسک خصوصی)
        Schema::create('security_backups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('path', 255);
            $table->string('kind', 12)->default('manual'); // manual | auto | pre_restore
            $table->string('status', 10)->default('ok'); // ok | failed
            $table->unsignedBigInteger('size')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->unsignedSmallInteger('tables_count')->default(0);
            $table->unsignedBigInteger('rows_count')->default(0);
            $table->string('driver', 12)->nullable();
            $table->string('error', 300)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('restored_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        foreach ([
            'security_backups', 'security_support_grants', 'security_confidential_grants', 'security_consent_acceptances',
            'security_consents', 'security_access_scopes', 'security_roles', 'security_events', 'security_login_logs',
            'security_sessions', 'security_user_settings', 'security_settings',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
