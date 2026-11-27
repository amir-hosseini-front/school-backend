<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // حساب ورود
            $table->string('personnel_code', 30);
            $table->string('qr_token', 40)->unique(); // برای حضور و غیاب با QR (ماژول ۵)
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('father_name', 100)->nullable();
            $table->string('national_id', 10)->nullable();
            $table->string('gender', 10); // male | female
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 100)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('staff_type', 20)->default('teacher'); // teacher | admin | service | other
            $table->string('job_title', 100)->nullable();
            $table->string('employment_type', 20)->default('official'); // official | temporary | contract | hourly
            $table->date('hired_on')->nullable();
            $table->string('status', 20)->default('active'); // active | on_leave | left
            $table->string('specialty', 150)->nullable();      // تخصص
            $table->string('teaching_field', 150)->nullable(); // رشته تدریس
            $table->decimal('weekly_duty_hours', 4, 1)->nullable(); // ساعات موظفی هفتگی
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'personnel_code']);
            $table->unique(['school_id', 'national_id']);
            $table->index(['school_id', 'status']);
        });

        Schema::create('staff_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('level', 20); // diploma | associate | bachelor | master | phd | other
            $table->string('field', 150)->nullable();
            $table->string('institution', 150)->nullable();
            $table->unsignedSmallInteger('graduated_year')->nullable(); // سال شمسی
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('teaching_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->decimal('weekly_hours', 4, 1)->default(1);
            $table->string('kind', 20)->default('regular'); // regular | extracurricular
            $table->timestamps();

            $table->unique(['staff_id', 'academic_year_id', 'classroom_id', 'subject_id', 'kind'], 'teaching_assignment_unique');
        });

        Schema::create('staff_responsibilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('provider', 150)->nullable();
            $table->decimal('hours', 6, 1)->nullable();
            $table->date('completed_on')->nullable();
            $table->string('certificate_no', 60)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // مرخصی، مأموریت و تأخیر با گردش تأیید
        Schema::create('staff_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('type', 20); // annual | sick | unpaid | mission | late | other
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('minutes')->nullable(); // برای تأخیر
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });

        // جانشین معلم غایب
        Schema::create('substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('absent_staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('substitute_staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 50)->nullable(); // مثلاً «زنگ دوم»
            $table->string('reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('substitutions');
        Schema::dropIfExists('staff_leaves');
        Schema::dropIfExists('staff_trainings');
        Schema::dropIfExists('staff_responsibilities');
        Schema::dropIfExists('teaching_assignments');
        Schema::dropIfExists('staff_qualifications');
        Schema::dropIfExists('staff');
    }
};
