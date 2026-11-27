<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // تعرفه شهریه: بر اساس پایه یا کلاس (خالی = کل مدرسه)
        Schema::create('fee_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('installment_count')->default(4);
            $table->date('first_due_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'is_active']);
        });

        // اقلام تعرفه: شهریه، ثبت‌نام، خدمات جانبی
        Schema::create('fee_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('fee_plans')->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('kind', 16)->default('tuition'); // tuition | registration | service | other
            $table->decimal('amount', 12, 0)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('plan_id');
        });

        // شهریه هر دانش‌آموز (نمونه‌سازی‌شده از تعرفه)
        Schema::create('student_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('fee_plans')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->decimal('total_amount', 12, 0)->default(0);
            $table->decimal('discount_amount', 12, 0)->default(0);
            $table->string('discount_reason', 300)->nullable();
            $table->string('status', 10)->default('open'); // open | canceled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'plan_id']);
            $table->index(['school_id', 'status']);
        });

        // اقساط شهریه
        Schema::create('fee_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_fee_id')->constrained('student_fees')->cascadeOnDelete();
            $table->unsignedTinyInteger('seq')->default(1);
            $table->string('title', 100);
            $table->decimal('amount', 12, 0)->default(0);
            $table->date('due_date')->nullable();
            $table->timestamps();

            $table->index(['student_fee_id', 'due_date']);
        });

        // پرداخت‌ها (نقدی، کارت‌خوان، آنلاین)
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_fee_id')->nullable()->constrained('student_fees')->nullOnDelete();
            $table->decimal('amount', 12, 0);
            $table->string('method', 10)->default('cash'); // cash | pos | online | other
            $table->string('reference', 100)->nullable(); // شماره پیگیری/تراکنش
            $table->string('receipt_no', 30);
            $table->dateTime('paid_at');
            $table->string('status', 10)->default('completed'); // completed | refunded
            $table->dateTime('refunded_at')->nullable();
            $table->string('refund_note', 300)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'receipt_no']);
            $table->index(['school_id', 'paid_at']);
            $table->index(['student_id', 'status']);
        });

        // تخصیص پرداخت به اقساط (به ترتیب سررسید)
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('installment_id')->constrained('fee_installments')->cascadeOnDelete();
            $table->decimal('amount', 12, 0);
            $table->timestamps();

            $table->index('installment_id');
        });

        // هزینه‌های مدرسه (برای گزارش درآمد/هزینه)
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('category', 20)->default('other'); // rent | salary | maintenance | supplies | transport | other
            $table->decimal('amount', 12, 0);
            $table->date('spent_on');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        foreach (['expenses', 'payment_allocations', 'payments', 'fee_installments', 'student_fees', 'fee_plan_items', 'fee_plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
