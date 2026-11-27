<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homeworks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('series_id', 36)->nullable()->index(); // تکالیف تکرارشونده یک سری
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('kind', 8)->default('regular'); // regular | quiz (چندگزینه‌ای با تصحیح خودکار)
            $table->date('assigned_on');
            $table->dateTime('due_at');
            $table->decimal('max_score', 6, 2)->nullable();
            $table->boolean('allow_resubmit')->default(true);
            $table->string('target', 8)->default('class'); // class | students (گروه یا دانش‌آموز مشخص)
            $table->unsignedSmallInteger('remind_hours')->default(24); // یادآوری پیش از سررسید؛ ۰ = خاموش
            $table->string('recurrence', 8)->default('none'); // none | daily | weekly
            $table->timestamps();

            $table->index(['classroom_id', 'due_at']);
        });

        Schema::create('homework_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('homework_id')->constrained('homeworks')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unique(['homework_id', 'student_id']);
        });

        Schema::create('homework_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('homework_id')->constrained('homeworks')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->text('text');
            $table->json('options');
            $table->unsignedTinyInteger('correct_index');
            $table->decimal('points', 5, 2)->default(1);
        });

        Schema::create('homework_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('homework_id')->constrained('homeworks')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('not_done'); // not_done | submitted | reviewed | needs_revision
            $table->text('answer_text')->nullable();
            $table->json('answers')->nullable(); 
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('is_late')->default(false);
            $table->decimal('score', 6, 2)->nullable();
            $table->decimal('auto_score', 6, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->dateTime('extension_until')->nullable(); // تمدید مهلت برای همین دانش‌آموز
            $table->timestamps();

            $table->unique(['homework_id', 'student_id']);
            $table->index('student_id');
        });

        // پیوست‌ها: روی خود تکلیف (معلم) یا روی پاسخ دانش‌آموز؛ دیسک خصوصی
        Schema::create('homework_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('owner_type', 10); // homework | submission
            $table->unsignedBigInteger('owner_id');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['owner_type', 'owner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('homework_files');
        Schema::dropIfExists('homework_submissions');
        Schema::dropIfExists('homework_questions');
        Schema::dropIfExists('homework_students');
        Schema::dropIfExists('homeworks');
    }
};
