<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---------- سرویس مدرسه ----------
        Schema::create('transport_drivers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->string('mobile', 20)->nullable();
            $t->string('national_id', 10)->nullable();
            $t->string('license_no', 40)->nullable();
            $t->date('license_expires_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('notes', 300)->nullable();
            $t->timestamps();
        });

        Schema::create('transport_vehicles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('plate', 30);
            $t->string('model', 80)->nullable();
            $t->string('color', 30)->nullable();
            $t->unsignedSmallInteger('capacity')->default(10);
            $t->foreignId('driver_id')->nullable()->constrained('transport_drivers')->nullOnDelete();
            $t->date('insurance_expires_on')->nullable();
            $t->date('inspection_expires_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('notes', 300)->nullable();
            $t->timestamps();

            $t->unique(['school_id', 'plate']);
        });

        Schema::create('transport_routes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->foreignId('vehicle_id')->nullable()->constrained('transport_vehicles')->nullOnDelete();
            $t->decimal('fee_amount', 12, 0)->default(0); // کل هزینهٔ دورهٔ سرویس (ریال)
            $t->unsignedTinyInteger('installments')->default(1);
            $t->time('morning_time')->nullable();
            $t->time('afternoon_time')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('transport_stops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
            $t->string('name', 150);
            $t->string('address', 300)->nullable();
            $t->time('pickup_time')->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('transport_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
            $t->foreignId('stop_id')->nullable()->constrained('transport_stops')->nullOnDelete();
            $t->date('started_on');
            $t->date('ended_on')->nullable();
            $t->decimal('fee_amount', 12, 0)->default(0);
            $t->unsignedBigInteger('student_fee_id')->nullable(); // شهریهٔ ساخته‌شده در ماژول مالی
            $t->string('status', 10)->default('active'); // active | ended
            $t->timestamps();

            $t->index(['school_id', 'status']);
            $t->index(['route_id', 'status']);
        });

        Schema::create('transport_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('route_id')->constrained('transport_routes')->cascadeOnDelete();
            $t->date('log_date');
            $t->string('direction', 10); // morning | afternoon
            $t->string('event', 10); // board | alight
            $t->dateTime('logged_at');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();

            $t->unique(['student_id', 'log_date', 'direction', 'event']);
        });

        // ---------- تغذیه ----------
        Schema::create('food_menus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->date('menu_date');
            $t->string('title', 150);
            $t->text('items')->nullable(); // مواد غذایی، با ویرگول
            $t->string('allergens', 300)->nullable(); // مواد حساسیت‌زا، با ویرگول
            $t->decimal('price', 12, 0)->default(0);
            $t->unsignedSmallInteger('capacity')->nullable();
            $t->dateTime('order_deadline')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();

            $t->index(['school_id', 'menu_date']);
        });

        Schema::create('food_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('menu_id')->constrained('food_menus')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('qty')->default(1);
            $t->decimal('amount', 12, 0)->default(0);
            $t->string('status', 12)->default('ordered'); // ordered | delivered | cancelled
            $t->boolean('is_paid')->default(false);
            $t->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['menu_id', 'student_id']);
        });

        Schema::create('food_allergies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('allergen', 100);
            $t->string('severity', 10)->default('moderate'); // mild | moderate | severe
            $t->string('note', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['student_id', 'allergen']);
        });

        // ---------- بوفه ----------
        Schema::create('buffet_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('allergens', 300)->nullable();
            $t->decimal('price', 12, 0)->default(0);
            $t->integer('stock')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('buffet_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('buffet_items')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('qty')->default(1);
            $t->decimal('amount', 12, 0)->default(0);
            $t->string('status', 12)->default('ordered'); // ordered | delivered | cancelled
            $t->boolean('is_paid')->default(false);
            $t->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // ---------- اردو و بازدید ----------
        // خود اردو و رضایت‌نامه در ماژول پنل (portal_camps / portal_camp_consents) است؛ اینجا فقط ثبت‌نام و حضور
        Schema::create('camp_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('camp_id')->constrained('portal_camps')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('status', 12)->default('registered'); // registered | waitlist | cancelled
            $t->unsignedBigInteger('student_fee_id')->nullable();
            $t->boolean('attended')->default(false);
            $t->timestamps();

            $t->unique(['camp_id', 'student_id']);
        });

        // ---------- کلاس‌های جانبی ----------
        Schema::create('service_classes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150);
            $t->string('kind', 10)->default('extra'); // sports | arts | extra
            $t->foreignId('teacher_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete(); // کلاس فوق‌برنامه در ساختار؛ عضویت دانش‌آموز به آن هم‌گام می‌شود
            $t->string('schedule', 200)->nullable();
            $t->decimal('fee', 12, 0)->default(0);
            $t->unsignedSmallInteger('capacity')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('class_enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('service_classes')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('status', 12)->default('enrolled'); // enrolled | waitlist | cancelled
            $t->unsignedBigInteger('student_fee_id')->nullable();
            $t->timestamps();

            $t->unique(['class_id', 'student_id']);
        });
    }

    public function down(): void
    {
        foreach (['class_enrollments', 'service_classes', 'camp_participants', 'buffet_orders', 'buffet_items', 'food_allergies', 'food_orders', 'food_menus',
            'transport_logs', 'transport_assignments', 'transport_stops', 'transport_routes', 'transport_vehicles', 'transport_drivers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
