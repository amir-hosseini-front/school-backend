<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // انواع رویداد رفتاری: تشویق، تذکر، تخلف، یادداشت
        Schema::create('behavior_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('kind', 10)->default('warning'); // praise | warning | violation | note
            $table->unsignedTinyInteger('severity')->default(1); // 1..5
            $table->integer('points')->default(0); // مثبت برای تشویق، منفی برای تخلف
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        // ثبت رویداد رفتاری برای دانش‌آموز
        Schema::create('behavior_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('type_id')->nullable()->constrained('behavior_types')->nullOnDelete();
            $table->string('kind', 10)->default('warning'); // snapshot نوع
            $table->date('occurred_on');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->integer('points')->default(0);
            $table->boolean('visible_to_guardian')->default(true);
            $table->boolean('is_confidential')->default(false); // گزارش محرمانه: فقط مشاور/مدیر
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'student_id', 'occurred_on']);
            $table->index(['school_id', 'kind']);
        });

        // پرونده پیگیری مشاوره
        Schema::create('counseling_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('counselor_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('title', 200);
            $table->text('reason')->nullable();
            $table->string('status', 12)->default('open'); // open | monitoring | closed
            $table->date('opened_on');
            $table->date('closed_on')->nullable();
            $table->text('summary')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'status']);
            $table->index(['student_id', 'status']);
        });

        // جلسات مشاوره (محرمانه)
        Schema::create('counseling_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('counseling_cases')->cascadeOnDelete();
            $table->foreignId('counselor_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('session_at');
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('notes')->nullable(); // یادداشت محرمانه
            $table->text('result')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->timestamps();

            $table->index(['case_id', 'session_at']);
        });

        // ارجاع دانش‌آموز به مشاور یا مسئول مربوطه
        Schema::create('counseling_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->nullable()->constrained('counseling_cases')->nullOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('to_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('reason', 500);
            $table->string('status', 10)->default('pending'); // pending | accepted | done | canceled
            $table->dateTime('referred_at');
            $table->dateTime('accepted_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });

        // برنامه اصلاح رفتار
        Schema::create('behavior_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->nullable()->constrained('counseling_cases')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->date('start_on');
            $table->date('end_on')->nullable();
            $table->string('status', 10)->default('active'); // active | completed | canceled
            $table->boolean('visible_to_guardian')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'status']);
        });

        // هدف‌های فردی برنامه
        Schema::create('behavior_plan_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('behavior_plans')->cascadeOnDelete();
            $table->string('title', 200);
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('status', 12)->default('pending'); // pending | in_progress | achieved | canceled
            $table->date('due_on')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();

            $table->index('plan_id');
        });

        // اقدامات حمایتی و آموزشی
        Schema::create('support_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->nullable()->constrained('counseling_cases')->nullOnDelete();
            $table->string('kind', 16)->default('educational'); // educational | financial | psychological | other
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->date('performed_on');
            $table->text('result')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'performed_on']);
        });

        // ارتباط کنترل‌شده با والدین (ثبت تماس/پیام و اطلاع‌رسانی)
        Schema::create('guardian_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('channel', 12)->default('phone'); // phone | message | meeting
            $table->text('summary');
            $table->dateTime('contacted_at');
            $table->boolean('guardian_notified')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'contacted_at']);
        });
    }

    public function down(): void
    {
        foreach (['guardian_contacts', 'support_actions', 'behavior_plan_goals', 'behavior_plans',
            'counseling_referrals', 'counseling_sessions', 'counseling_cases', 'behavior_records', 'behavior_types'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
