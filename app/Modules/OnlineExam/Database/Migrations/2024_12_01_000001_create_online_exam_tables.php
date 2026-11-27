<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---- بانک سؤال ----
        Schema::create('qb_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->string('chapter', 120)->nullable();
            $table->string('topic', 120)->nullable();
            $table->string('type', 16); // mcq | true_false | fill_blank | matching | essay
            $table->text('text');
            $table->json('data'); // محتوای وابسته به نوع سؤال (گزینه‌ها، پاسخ صحیح، جفت‌ها، ...)
            $table->text('explanation')->nullable(); // توضیح آموزشی پاسخ
            $table->decimal('default_points', 5, 2)->default(1);
            $table->string('difficulty', 8)->default('medium'); // easy | medium | hard (برچسب معلم)
            $table->string('media_path')->nullable();
            $table->string('media_mime', 100)->nullable();
            $table->string('media_name', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'subject_id', 'grade_id']);
        });

        // ---- آزمون ----
        Schema::create('online_exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('mode', 8)->default('timed'); // timed (زمان‌دار) | practice (تمرینی)
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);
            $table->decimal('negative_ratio', 4, 2)->default(0); // کسری از بارم که برای پاسخ غلط کم می‌شود
            $table->string('show_result', 12)->default('immediate'); // immediate | after_review
            $table->boolean('show_answers')->default(false); // نمایش پاسخ صحیح و توضیح پس از انتشار نتیجه
            $table->unsignedTinyInteger('max_attempts')->nullable(); // null = نامحدود (تمرینی)
            $table->boolean('track_activity')->default(true); // ثبت خروج از صفحه/کپی (بدون دوربین و میکروفون)
            $table->string('target', 8)->default('class'); // class | students
            $table->boolean('is_published')->default(false);
            $table->decimal('total_points', 7, 2)->default(0);
            $table->timestamps();

            $table->index(['classroom_id', 'starts_at']);
        });

        Schema::create('online_exam_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('online_exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unique(['exam_id', 'student_id']);
        });

        // سؤال‌های آزمون: نسخه‌برداری (snapshot) از بانک تا ویرایش بانک آزمون‌های برگزارشده را تغییر ندهد
        Schema::create('online_exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('online_exams')->cascadeOnDelete();
            $table->foreignId('question_id')->nullable()->constrained('qb_questions')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('type', 16);
            $table->text('text');
            $table->json('data');
            $table->text('explanation')->nullable();
            $table->decimal('points', 5, 2)->default(1);
            $table->string('media_path')->nullable();
            $table->string('media_mime', 100)->nullable();
            $table->string('media_name', 200)->nullable();
        });

        Schema::create('online_exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('online_exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_no')->default(1);
            $table->string('status', 12)->default('in_progress'); // in_progress | submitted | graded
            $table->timestamp('started_at')->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('auto_submitted')->default(false); // به‌دلیل پایان زمان خودکار ثبت شد
            $table->json('layout')->nullable(); // ترتیب تصادفی سؤال‌ها و گزینه‌ها برای این دانش‌آموز
            $table->json('answers')->nullable(); // پیش‌نویس پاسخ‌ها (ذخیره خودکار)
            $table->json('activity')->nullable(); // شمارنده رویدادهای مشکوک
            $table->decimal('score', 7, 2)->nullable();
            $table->decimal('total_points', 7, 2)->nullable();
            $table->unsignedSmallInteger('pending_manual')->default(0); // تعداد سؤال تشریحی بدون تصحیح
            $table->boolean('result_released')->default(false);
            $table->text('feedback')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['exam_id', 'student_id', 'attempt_no']);
            $table->index(['status', 'deadline_at']);
        });

        Schema::create('online_exam_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('online_exam_attempts')->cascadeOnDelete();
            $table->foreignId('exam_question_id')->constrained('online_exam_questions')->cascadeOnDelete();
            $table->unsignedBigInteger('question_id')->nullable()->index(); // برای آمار بانک سؤال
            $table->json('response')->nullable();
            $table->boolean('is_blank')->default(false);
            $table->boolean('is_correct')->nullable(); // null = هنوز تصحیح نشده
            $table->decimal('score', 6, 2)->nullable();
            $table->boolean('needs_manual')->default(false);
            $table->text('feedback')->nullable();
            $table->unique(['attempt_id', 'exam_question_id']);
        });
    }

    public function down(): void
    {
        foreach (['online_exam_answers', 'online_exam_attempts', 'online_exam_questions', 'online_exam_students', 'online_exams', 'qb_questions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
