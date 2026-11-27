<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // حساب ورود دانش‌آموز (بعداً)
            $table->string('student_code', 30);
            $table->string('file_number', 30)->nullable();
            $table->string('qr_token', 40)->unique();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('father_name', 100)->nullable();
            $table->string('national_id', 10)->nullable();
            $table->string('gender', 10); // male | female
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 100)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('field_of_study', 100)->nullable(); // رشته
            $table->string('status', 20)->default('active'); // active | transferred | graduated | dropped
            $table->foreignId('current_grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->foreignId('current_classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->date('enrolled_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'student_code']);
            $table->unique(['school_id', 'national_id']);
            $table->index(['school_id', 'status']);
        });

        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // حساب ورود ولی (بعداً)
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('national_id', 10)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('job', 100)->nullable();
            $table->string('address', 500)->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'national_id']);
        });

        // اتصال چند ولی به یک دانش‌آموز + سطح دسترسی هر ولی
        Schema::create('guardian_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->string('relation', 20)->default('guardian'); // father | mother | guardian | other
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_emergency')->default(false);
            $table->boolean('can_view_grades')->default(true);
            $table->boolean('can_view_attendance')->default(true);
            $table->boolean('can_pay')->default(false);
            $table->boolean('receive_sms')->default(true);
            $table->timestamps();

            $table->unique(['student_id', 'guardian_id']);
        });

        // سوابق تحصیلی: ثبت‌نام هر سال، انتقالی، تکرار پایه
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('grade_id')->constrained()->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            // enrolled | promoted | repeated | transferred_in | transferred_out | graduated | dropped
            $table->string('status', 20)->default('enrolled');
            $table->string('previous_school')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // درس‌های انتخابی هر سال
        Schema::create('student_subject', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->unique(['student_id', 'subject_id', 'academic_year_id'], 'student_subject_unique');
        });

        // اطلاعات پزشکی ضروری (دسترسی محدود: students.medical)
        Schema::create('student_medical', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('blood_type', 5)->nullable();
            $table->text('allergies')->nullable();
            $table->text('conditions')->nullable();
            $table->text('medications')->nullable();
            $table->text('special_needs')->nullable();       // نیازهای آموزشی ویژه
            $table->text('special_permissions')->nullable(); // مجوزهای خاص
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_medical');
        Schema::dropIfExists('student_subject');
        Schema::dropIfExists('student_enrollments');
        Schema::dropIfExists('guardian_student');
        Schema::dropIfExists('guardians');
        Schema::dropIfExists('students');
    }
};
