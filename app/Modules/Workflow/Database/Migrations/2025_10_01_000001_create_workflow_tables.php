<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // فرآیند تأیید: مراحل به‌ترتیب (هر مرحله: نقش یا کاربر مشخص)
        Schema::create('wf_flows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150);
            $t->json('steps'); // [{title, approver_type: role|user, approver}]
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // فرم سفارشی: فیلدها به‌صورت JSON
        Schema::create('wf_forms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150);
            $t->string('kind', 12)->default('general'); // general | leave
            $t->text('description')->nullable();
            $t->json('fields'); // [{key,label,type,required,options}]
            $t->foreignId('flow_id')->nullable()->constrained('wf_flows')->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('wf_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30)->nullable();
            $t->foreignId('form_id')->constrained('wf_forms')->cascadeOnDelete();
            $t->string('title', 200);
            $t->json('data');
            $t->json('form_snapshot'); // فرم هنگام ثبت (تغییر بعدی فرم روی درخواست‌های قبلی اثر نمی‌گذارد)
            $t->string('status', 12)->default('pending'); // pending | approved | rejected | cancelled
            $t->unsignedTinyInteger('current_seq')->default(1);
            $t->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $t->dateTime('completed_at')->nullable();
            $t->timestamps();

            $t->index(['school_id', 'status']);
        });

        Schema::create('wf_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('submission_id')->constrained('wf_submissions')->cascadeOnDelete();
            $t->unsignedTinyInteger('seq');
            $t->string('title', 150);
            $t->string('approver_type', 6); // role | user
            $t->string('approver_role', 60)->nullable();
            $t->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 10)->default('pending'); // pending | approved | rejected | skipped
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decided_at')->nullable();
            $t->string('note', 500)->nullable();
            $t->string('signature', 64)->nullable();
            $t->timestamps();

            $t->index(['submission_id', 'seq']);
        });

        Schema::create('wf_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 200);
            $t->text('description')->nullable();
            $t->foreignId('assignee_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_date')->nullable();
            $t->string('priority', 8)->default('normal'); // low | normal | high
            $t->string('status', 8)->default('open'); // open | doing | done
            $t->unsignedBigInteger('meeting_id')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->timestamps();

            $t->index(['assignee_id', 'status']);
        });

        Schema::create('wf_meetings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 200);
            $t->dateTime('scheduled_at');
            $t->string('location', 150)->nullable();
            $t->text('agenda')->nullable();
            $t->text('minutes')->nullable();
            $t->string('status', 10)->default('planned'); // planned | held | finalized | cancelled
            $t->foreignId('chair_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('secretary_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('minutes_hash', 64)->nullable();
            $t->dateTime('finalized_at')->nullable();
            $t->timestamps();
        });

        Schema::create('wf_meeting_attendees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('meeting_id')->constrained('wf_meetings')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->boolean('present')->default(false);
            $t->dateTime('signed_at')->nullable();
            $t->string('signature', 64)->nullable();
            $t->timestamps();

            $t->unique(['meeting_id', 'user_id']);
        });

        Schema::create('wf_correspondences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('direction', 3); // in | out
            $t->string('number', 30);
            $t->date('letter_date');
            $t->string('subject', 250);
            $t->string('party', 150)->nullable(); // فرستنده / گیرنده
            $t->text('body')->nullable();
            $t->boolean('is_confidential')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['school_id', 'number']);
        });

        Schema::create('wf_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 250);
            $t->string('number', 40)->nullable();
            $t->string('category', 60)->nullable();
            $t->date('doc_date')->nullable();
            $t->text('content')->nullable();
            $t->boolean('is_confidential')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('wf_permits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('title', 200);
            $t->string('number', 60)->nullable();
            $t->string('issuer', 150)->nullable();
            $t->date('issued_on')->nullable();
            $t->date('expires_on')->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamps();

            $t->index(['school_id', 'expires_on']);
        });

        Schema::create('wf_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('attachable_type', 30); // submission | meeting | correspondence | document | permit | task
            $t->unsignedBigInteger('attachable_id');
            $t->string('name', 200);
            $t->string('path', 255);
            $t->unsignedBigInteger('size')->default(0);
            $t->string('mime', 100)->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['attachable_type', 'attachable_id']);
        });

        // تاریخچهٔ فقط‌افزودنی
        Schema::create('wf_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 40);
            $t->string('subject_type', 30);
            $t->unsignedBigInteger('subject_id');
            $t->string('summary', 300)->nullable();
            $t->dateTime('created_at')->useCurrent();

            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['wf_history', 'wf_attachments', 'wf_permits', 'wf_documents', 'wf_correspondences', 'wf_meeting_attendees', 'wf_meetings', 'wf_tasks', 'wf_steps', 'wf_submissions', 'wf_forms', 'wf_flows'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
