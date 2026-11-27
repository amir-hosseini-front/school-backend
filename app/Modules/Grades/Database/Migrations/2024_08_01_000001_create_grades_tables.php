<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // انواع ارزشیابی: شفاهی، کتبی، عملی، مستمر، پایانی
        Schema::create('assessment_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('kind', 12)->default('written'); // oral | written | practical | continuous | final | other
            $table->decimal('default_weight', 5, 2)->default(1); // ضریب پیش‌فرض
            $table->string('period', 8)->default('midterm'); // midterm | final
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // معیار ارزشیابی هر مقطع (stage_id خالی = پیش‌فرض مدرسه)
        Schema::create('grading_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 12)->default('numeric'); // numeric | descriptive | qualitative
            $table->decimal('min_score', 6, 2)->default(0);
            $table->decimal('max_score', 6, 2)->default(20);
            $table->decimal('pass_mark', 6, 2)->default(10); // حد نصاب قبولی
            $table->unsignedTinyInteger('decimals')->default(2);
            $table->timestamps();

            $table->unique(['school_id', 'stage_id']);
        });

        // سطوح توصیفی/کیفی و معادل عددی آن‌ها برای محاسبه (مثلاً «عالی» = ۴)
        Schema::create('grading_scheme_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheme_id')->constrained('grading_schemes')->cascadeOnDelete();
            $table->string('label', 60);
            $table->decimal('value', 6, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        // قوانین ارتقا، قبولی و فارغ‌التحصیلی هر مقطع
        Schema::create('promotion_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained()->cascadeOnDelete();
            $table->decimal('min_year_average', 6, 2)->default(10);
            $table->unsignedTinyInteger('max_failed_subjects')->default(0);
            $table->decimal('min_attendance_percent', 5, 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'stage_id']);
        });

        // آزمون / ارزشیابی یک درس در یک کلاس و ترم
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_type_id')->constrained('assessment_types')->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('title', 200);
            $table->date('exam_date')->nullable();
            $table->decimal('max_score', 6, 2)->default(20);
            $table->decimal('weight', 5, 2)->default(1);
            $table->string('period', 8)->default('midterm'); // midterm | final
            $table->string('status', 10)->default('draft'); // draft | submitted | approved | returned
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('return_note', 500)->nullable();
            $table->timestamps();

            $table->index(['classroom_id', 'subject_id', 'term_id']);
            $table->index(['school_id', 'status']);
        });

        Schema::create('exam_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->decimal('score', 6, 2)->nullable();
            $table->foreignId('level_id')->nullable()->constrained('grading_scheme_levels')->nullOnDelete();
            // scored | absent_excused | absent_unexcused | exempt
            $table->string('status', 16)->default('scored');
            $table->string('makeup_status', 8)->default('none'); // none | pending | done
            $table->string('note', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['exam_id', 'student_id']);
            $table->index('student_id');
        });

        // تاریخچه اصلاح نمره (با دلیل)
        Schema::create('score_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_score', 6, 2)->nullable();
            $table->decimal('new_score', 6, 2)->nullable();
            $table->string('old_status', 16)->nullable();
            $table->string('new_status', 16)->nullable();
            $table->string('reason', 500);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['exam_id', 'student_id']);
        });

        Schema::create('student_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8)->default('praise'); // praise | point
            $table->string('title', 200);
            $table->integer('points')->default(0);
            $table->date('reward_date');
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'reward_date']);
        });

        // کارنامه صادرشده (نسخه ثابت داده) و آرشیو
        Schema::create('report_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8); // midterm | final
            $table->unsignedSmallInteger('version')->default(1);
            $table->boolean('is_current')->default(true);
            $table->json('data');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'academic_year_id']);
        });

        // لینک اشتراک‌گذاری امن کارنامه (توکن تصادفی، انقضا، قابل ابطال)
        Schema::create('report_card_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_card_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // اعتراض به نمره
        Schema::create('grade_objections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->text('reason');
            $table->string('status', 10)->default('pending'); // pending | accepted | rejected
            $table->text('response')->nullable();
            $table->decimal('new_score', 6, 2)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_objections');
        Schema::dropIfExists('report_card_shares');
        Schema::dropIfExists('report_cards');
        Schema::dropIfExists('student_rewards');
        Schema::dropIfExists('score_changes');
        Schema::dropIfExists('exam_scores');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('promotion_rules');
        Schema::dropIfExists('grading_scheme_levels');
        Schema::dropIfExists('grading_schemes');
        Schema::dropIfExists('assessment_types');
    }
};
