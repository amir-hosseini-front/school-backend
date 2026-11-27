<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // جلسات معلمان
        Schema::create('teacher_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->date('date');
            $table->string('start_time', 5)->nullable(); // 14:30
            $table->string('location', 150)->nullable();
            $table->text('agenda')->nullable();   // دستور جلسه
            $table->text('minutes')->nullable();  // صورت‌جلسه
            $table->string('status', 10)->default('planned'); // planned | held | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'date']);
        });

        Schema::create('teacher_meeting_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('teacher_meetings')->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->boolean('attended')->default(false);
            $table->unique(['meeting_id', 'staff_id']);
        });

        // ارزیابی عملکرد
        Schema::create('staff_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->date('evaluated_on');
            $table->json('scores');                              // معیار => نمره ۱ تا ۵
            $table->decimal('overall_score', 3, 2);              // میانگین
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->timestamps();

            $table->index(['staff_id', 'evaluated_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_evaluations');
        Schema::dropIfExists('teacher_meeting_staff');
        Schema::dropIfExists('teacher_meetings');
    }
};
