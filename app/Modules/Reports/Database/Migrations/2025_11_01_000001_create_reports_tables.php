<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // شاخص‌های عملکرد اختصاصی مدرسه (KPI)
        Schema::create('report_kpis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('description', 300)->nullable();
            $table->string('metric', 40); // کلید شاخص در Metrics
            $table->string('comparator', 3)->default('gte'); // gte (بیشتر بهتر) | lte (کمتر بهتر)
            $table->decimal('target', 14, 2); // هدف
            $table->decimal('warn_threshold', 14, 2)->nullable(); // آستانهٔ هشدار (بین هدف و بد)
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        // گزارش‌های زمان‌بندی‌شده
        Schema::create('report_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('report_key', 40);
            $table->json('filters')->nullable();
            $table->string('frequency', 8); // daily | weekly | monthly
            $table->unsignedTinyInteger('weekday')->nullable(); // 1 (دوشنبه) تا 7 (یکشنبه) مطابق ISO
            $table->unsignedTinyInteger('month_day')->nullable(); // ۱ تا ۳۱ (میلادی)
            $table->unsignedTinyInteger('send_hour')->default(7);
            $table->json('recipient_user_ids'); // مدیر/مسئولان گیرنده
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_run_at')->nullable();
            $table->string('last_status', 10)->nullable(); // ok | failed
            $table->string('last_error', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'is_active']);
        });

        // نتیجهٔ هر اجرای زمان‌بندی‌شده (فایل CSV روی دیسک خصوصی)
        Schema::create('report_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('report_schedules')->nullOnDelete();
            $table->string('report_key', 40);
            $table->string('title', 200);
            $table->json('filters')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->json('summary')->nullable();
            $table->string('path')->nullable();
            $table->json('recipient_user_ids')->nullable();
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamps();

            $table->index(['school_id', 'generated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_runs');
        Schema::dropIfExists('report_schedules');
        Schema::dropIfExists('report_kpis');
    }
};
