<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // سرفصل‌های برنامه درسی مصوب (برای هر پایه و درس)
        Schema::create('curriculum_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('title', 200);
            $table->timestamps();

            $table->index(['academic_year_id', 'grade_id', 'subject_id']);
        });

        // جلسه درس
        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            // شناسه تولیدشده در دستگاه برای ثبت آفلاین؛ ارسال مجدد باعث تکرار نمی‌شود
            $table->string('client_uuid', 40)->nullable();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->date('session_date');
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->string('status', 10)->default('held'); // held | not_held
            $table->string('not_held_reason', 255)->nullable();
            $table->string('topic', 255)->nullable();
            $table->text('content')->nullable();
            $table->foreignId('curriculum_item_id')->nullable()->constrained('curriculum_items')->nullOnDelete();
            // فعلاً در رابط استفاده نمی‌شوند؛ برای افزودن بعدی «خلاصه تدریس و صفحات کتاب» و «تمرین‌های کلاس»
            $table->string('book_pages', 100)->nullable();
            $table->text('class_exercises')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'client_uuid']);
            $table->index(['classroom_id', 'session_date']);
            $table->index(['staff_id', 'session_date']);
        });

        // حضور و غیاب و مشارکت هر دانش‌آموز در همان جلسه
        Schema::create('class_session_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('present'); // present | absent | late | excused
            $table->unsignedTinyInteger('participation')->nullable(); // ۱ تا ۵
            $table->string('note', 255)->nullable();
            $table->unique(['session_id', 'student_id']);
        });

        // یادداشت معلم و ثبت مشکل آموزشی/رفتاری
        Schema::create('student_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 12)->default('note'); // note | educational | behavioral
            $table->string('visibility', 8)->default('private'); // private | school
            $table->text('body');
            $table->timestamps();

            $table->index(['student_id', 'author_id']);
        });

        // فعالیت گروهی و پروژه کلاسی
        Schema::create('class_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('type', 10)->default('group'); // group | project | other
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->date('activity_date');
            $table->timestamps();
        });

        Schema::create('class_activity_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('class_activities')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unique(['activity_id', 'student_id']);
        });

        // پیوست (تصویر، فایل، صوت، ویدئو) برای جلسه یا فعالیت؛ روی دیسک خصوصی نگه‌داری می‌شود
        Schema::create('classbook_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('attachable_type', 10); // session | activity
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
        Schema::dropIfExists('classbook_attachments');
        Schema::dropIfExists('class_activity_student');
        Schema::dropIfExists('class_activities');
        Schema::dropIfExists('student_notes');
        Schema::dropIfExists('class_session_attendances');
        Schema::dropIfExists('class_sessions');
        Schema::dropIfExists('curriculum_items');
    }
};
