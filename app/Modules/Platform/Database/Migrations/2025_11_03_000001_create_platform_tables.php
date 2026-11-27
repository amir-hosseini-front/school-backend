<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // اعلان‌های درون‌برنامه (زنگوله)
        Schema::create('platform_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->index();
            $table->unsignedBigInteger('user_id');
            $table->string('title', 150);
            $table->text('body')->nullable();
            $table->string('link', 255)->nullable();
            $table->string('topic', 40)->nullable();
            $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['user_id', 'read_at']);
            $table->index('created_at');
        });

        // ترجیحات اعلان هر کاربر
        Schema::create('platform_notification_prefs', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->boolean('in_app')->default(true);
            $table->boolean('sms')->default(true);
            $table->boolean('email')->default(false);
            $table->timestamps();
        });

        // خطاهای بک‌اند و فرانت‌اند
        Schema::create('platform_error_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('source', 10)->index(); // backend | frontend
            $table->string('level', 12)->default('error');
            $table->string('fingerprint', 40)->index();
            $table->string('message', 500);
            $table->json('context')->nullable();
            $table->string('url', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedInteger('occurrences')->default(1);
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('last_seen_at')->nullable();

            $table->index('created_at');
        });

        // تنظیمات پلتفرم (آپلود و ...) سراسری و هر مدرسه
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->unique();
            $table->json('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['platform_settings', 'platform_error_logs', 'platform_notification_prefs', 'platform_notifications'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
