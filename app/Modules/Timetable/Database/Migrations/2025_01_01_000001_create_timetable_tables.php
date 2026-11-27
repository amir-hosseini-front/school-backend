<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // زنگ‌ها و زنگ تفریح (یک جدول زمانی برای کل مدرسه)
        Schema::create('timetable_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('kind', 8)->default('lesson'); // lesson | break
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['school_id', 'sort_order']);
        });

        // برنامه هفتگی: هر خانه = کلاس + روز هفته + زنگ
        Schema::create('timetable_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day'); // 0 = شنبه ... 6 = جمعه
            $table->foreignId('period_id')->constrained('timetable_periods')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('room', 60)->nullable(); // مکان برگزاری
            $table->string('online_link', 500)->nullable(); // لینک کلاس آنلاین
            $table->string('kind', 16)->default('regular'); // regular | extracurricular
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['classroom_id', 'day', 'period_id'], 'timetable_class_slot_unique');
            $table->index(['academic_year_id', 'staff_id', 'day', 'period_id'], 'timetable_staff_slot_idx');
        });

        // تغییر اضطراری برای یک تاریخ مشخص (لغو، معلم/درس/مکان/ساعت جایگزین، کلاس اضافه)
        Schema::create('timetable_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('period_id')->constrained('timetable_periods')->cascadeOnDelete();
            $table->foreignId('slot_id')->nullable()->constrained('timetable_slots')->nullOnDelete();
            $table->string('type', 8); // cancel | change | extra
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('room', 60)->nullable();
            $table->string('online_link', 500)->nullable();
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('substitution_id')->nullable(); // رکورد متناظر در «جانشین معلم»
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['date', 'classroom_id', 'period_id'], 'timetable_change_unique');
            $table->index(['school_id', 'date']);
        });

        Schema::create('timetable_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('date_from');
            $table->date('date_to');
            $table->string('title', 150);
            $table->string('kind', 10)->default('official'); // official | school | class
            $table->foreignId('classroom_id')->nullable()->constrained()->cascadeOnDelete(); // فقط برای تعطیلی یک کلاس
            $table->timestamps();

            $table->index(['school_id', 'date_from', 'date_to']);
        });

        // امتحان، جلسه اولیا، فوق‌برنامه، کلاس آنلاین و رویدادهای دیگر
        Schema::create('timetable_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16); // exam | parent_meeting | extracurricular | online_class | other
            $table->string('title', 200);
            $table->date('date');
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->foreignId('classroom_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('room', 60)->nullable();
            $table->string('online_link', 500)->nullable();
            $table->string('repeat', 8)->default('none'); // none | weekly
            $table->date('repeat_until')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'date']);
        });

        // برنامه مطالعه فردی دانش‌آموز
        Schema::create('timetable_study_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->string('note', 500)->nullable();
            $table->string('source', 12)->default('manual'); // manual | homework | exam
            $table->unsignedBigInteger('source_id')->nullable();
            $table->boolean('is_done')->default(false);
            $table->timestamps();

            $table->index(['student_id', 'date']);
        });
    }

    public function down(): void
    {
        foreach (['timetable_study_items', 'timetable_events', 'timetable_holidays', 'timetable_changes', 'timetable_slots', 'timetable_periods'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
