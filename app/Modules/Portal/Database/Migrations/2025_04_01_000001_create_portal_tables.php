<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // درخواست‌های والدین: گواهی، مرخصی و ملاقات (به‌همراه گردش تأیید مدیر/معاون)
        Schema::create('portal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 12); // certificate | leave | meeting
            $table->string('subject', 200);
            $table->text('body')->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->dateTime('preferred_at')->nullable(); // زمان دلخواه ملاقات
            $table->string('status', 10)->default('pending'); // pending | approved | rejected | canceled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'status']);
            $table->index(['student_id', 'status']);
        });

        // اردوها و بازدیدهای آموزشی
        Schema::create('portal_camps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('location', 200)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->decimal('cost', 12, 0)->default(0);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->date('consent_deadline')->nullable(); // آخرین مهلت تأیید رضایت‌نامه
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete(); // خالی = همه مدرسه
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10)->default('draft'); // draft | published | closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'status', 'starts_at']);
        });

        // رضایت‌نامه الکترونیکی هر دانش‌آموز برای هر اردو
        Schema::create('portal_camp_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('camp_id')->constrained('portal_camps')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('decision', 10); // approved | rejected
            $table->string('signed_name', 150); // نام و نام خانوادگی امضاکننده
            $table->string('note', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('signed_at');
            $table->timestamps();

            $table->unique(['camp_id', 'student_id']);
        });

        // تنظیمات اعلان هر کاربر (به‌تفکیک دسته و کانال)
        Schema::create('portal_notification_prefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('category', 20); // homework | exams | grades | attendance | requests | camps | announcements
            $table->boolean('inapp')->default(true);
            $table->boolean('sms')->default(true);
            $table->boolean('email')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'student_id', 'category'], 'portal_prefs_unique');
        });
    }

    public function down(): void
    {
        foreach (['portal_notification_prefs', 'portal_camp_consents', 'portal_camps', 'portal_requests'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
