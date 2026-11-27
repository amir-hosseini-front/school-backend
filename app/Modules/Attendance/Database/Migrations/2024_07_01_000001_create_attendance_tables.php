<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // حضور و غیاب روزانه دانش‌آموزان و کارکنان (یک رکورد در هر روز برای هر نفر)
        Schema::create('daily_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 10); // student | staff
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->cascadeOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete(); // کلاس دانش‌آموز در آن روز
            $table->date('attendance_date');
            $table->string('status', 10)->default('present'); // present | late | excused | unexcused
            $table->string('arrival_time', 5)->nullable();
            $table->string('departure_time', 5)->nullable();
            $table->unsignedSmallInteger('late_minutes')->nullable();
            $table->boolean('early_leave')->default(false); // خروج زودهنگام
            $table->string('reason', 500)->nullable();
            $table->string('source', 10)->default('manual'); // manual | qr | device (برای ورود با QR/کارت در آینده)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'attendance_date']);
            $table->unique(['staff_id', 'attendance_date']);
            $table->index(['school_id', 'attendance_date']);
            $table->index(['classroom_id', 'attendance_date']);
        });

        // درخواست موجه‌کردن غیبت (ثبت توسط مدرسه از طرف والدین؛ بعداً از پنل والدین)
        Schema::create('absence_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->text('reason');
            $table->string('channel', 15)->default('school'); // school | parent_portal | phone
            // ستون‌های زیر برای «تأیید/رد توسط مسئول» در نسخه‌های بعد آماده‌اند (فعلاً رابطی ندارند)
            $table->string('status', 10)->default('pending'); // pending | approved | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'from_date']);
        });

        // مدارک پیوست رکورد حضور و غیاب یا درخواست موجه‌سازی (دیسک خصوصی)
        Schema::create('attendance_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('attachable_type', 10); // record | request
            $table->unsignedBigInteger('attachable_id');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_attachments');
        Schema::dropIfExists('absence_requests');
        Schema::dropIfExists('daily_attendances');
    }
};
