<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // مبالغ همه به «ریال» و به‌صورت عدد صحیح ذخیره می‌شوند.
        Schema::create('payroll_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('pay_type', 10); // monthly | hourly
            $table->unsignedBigInteger('base_salary')->default(0);   // حقوق ماهانه
            $table->unsignedBigInteger('hourly_rate')->default(0);   // نرخ ساعتی (حق‌التدریس)
            $table->unsignedBigInteger('overtime_rate')->nullable(); // نرخ هر ساعت اضافه‌کاری
            $table->decimal('insurance_percent', 5, 2)->default(0);  // سهم بیمه کارمند (درصد)
            $table->decimal('tax_percent', 5, 2)->default(0);        // مالیات (درصد)
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // مزایا و کسورات ثابت ماهانه
        Schema::create('payroll_contract_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('payroll_contracts')->cascadeOnDelete();
            $table->string('type', 10); // allowance | deduction
            $table->string('title', 150);
            $table->unsignedBigInteger('amount');
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('payroll_contracts')->nullOnDelete();
            $table->unsignedSmallInteger('jalali_year');
            $table->unsignedTinyInteger('jalali_month');
            $table->string('status', 10)->default('draft'); // draft | final | paid

            // نسخه ثابت شرایط قرارداد در زمان محاسبه
            $table->string('pay_type', 10);
            $table->unsignedBigInteger('base_salary')->default(0);
            $table->unsignedBigInteger('hourly_rate')->default(0);
            $table->unsignedBigInteger('overtime_rate')->nullable();
            $table->decimal('insurance_percent', 5, 2)->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->unsignedTinyInteger('month_days')->default(30);
            $table->json('items')->nullable();

            // ورودی‌های قابل ویرایش در پیش‌نویس
            $table->decimal('worked_hours', 6, 1)->default(0);
            $table->decimal('overtime_hours', 6, 1)->default(0);
            $table->decimal('unpaid_leave_days', 4, 1)->default(0);
            $table->bigInteger('extra_allowance')->default(0);
            $table->bigInteger('extra_deduction')->default(0);

            // خروجی محاسبه
            $table->bigInteger('base_amount')->default(0);
            $table->bigInteger('allowances_total')->default(0);
            $table->bigInteger('overtime_amount')->default(0);
            $table->bigInteger('unpaid_deduction')->default(0);
            $table->bigInteger('gross')->default(0);
            $table->bigInteger('insurance')->default(0);
            $table->bigInteger('tax')->default(0);
            $table->bigInteger('deductions_total')->default(0);
            $table->bigInteger('net')->default(0);

            $table->text('notes')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['staff_id', 'jalali_year', 'jalali_month']);
            $table->index(['school_id', 'jalali_year', 'jalali_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_contract_items');
        Schema::dropIfExists('payroll_contracts');
    }
};
