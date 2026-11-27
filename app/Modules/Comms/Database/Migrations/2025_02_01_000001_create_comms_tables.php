<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // صف اعلان‌ها: زمان مجاز ارسال (ساعات سکوت) و ایمیل گیرنده
        Schema::table('notification_outbox', function (Blueprint $table) {
            $table->timestamp('available_at')->nullable()->after('status'); // درگاه ارسال نباید قبل از این زمان بفرستد
            $table->string('recipient_email', 150)->nullable()->after('recipient_mobile');
        });

        Schema::create('comm_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete()->unique();
            $table->string('quiet_start', 5)->default('21:00'); // ساعت مجاز ارسال: پیامک/ایمیل در این بازه به تعویق می‌افتد
            $table->string('quiet_end', 5)->default('07:30');
            $table->boolean('urgent_bypass')->default(true); // اعلان فوری از محدودیت ساعت معاف است
            $table->boolean('allow_parent_message')->default(true);
            $table->boolean('allow_student_message')->default(false);
            $table->boolean('sms_enabled')->default(true);
            $table->boolean('email_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('comm_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category', 16)->default('general');
            $table->string('title', 200);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('comm_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16)->default('message'); // message | announcement | circular
            $table->string('category', 16)->default('general'); // general | attendance | grades | homework | schedule | exam | fee | urgent | other
            $table->string('title', 200);
            $table->text('body');
            $table->json('audience');
            $table->json('channels');
            $table->timestamp('scheduled_at')->nullable();
            $table->string('status', 12)->default('draft'); // draft | scheduled | sent | cancelled
            $table->timestamp('sent_at')->nullable();
            $table->boolean('requires_ack')->default(false);
            $table->unsignedInteger('recipients_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'status', 'scheduled_at']);
        });

        Schema::create('comm_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('broadcast_id')->constrained('comm_broadcasts')->cascadeOnDelete();
            $table->string('recipient_type', 10); // student | guardian | staff
            $table->unsignedBigInteger('recipient_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient_name')->nullable();
            $table->string('channel', 8); // inapp | sms | email
            $table->string('status', 10)->default('pending'); // pending | sent | failed | skipped
            $table->unsignedBigInteger('outbox_id')->nullable();
            $table->string('title', 200)->nullable();
            $table->text('body')->nullable();
            $table->string('note', 150)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'channel', 'created_at']);
            $table->index('broadcast_id');
        });

        // گفتگوی خصوصی
        Schema::create('comm_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 200);
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete(); // موضوع گفتگو درباره کدام دانش‌آموز است
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
        });
        Schema::create('comm_thread_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('comm_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('last_read_at')->nullable();
            $table->unique(['thread_id', 'user_id']);
        });
        Schema::create('comm_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('comm_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['thread_id', 'id']);
        });

        // تیکت و پیگیری درخواست
        Schema::create('comm_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 200);
            $table->string('category', 16)->default('other'); // academic | financial | attendance | technical | other
            $table->string('priority', 8)->default('normal'); // low | normal | high
            $table->string('status', 12)->default('open'); // open | in_progress | answered | closed
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });
        Schema::create('comm_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('comm_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false); // یادداشت داخلی کارکنان؛ برای ولی نمایش داده نمی‌شود
            $table->timestamps();
        });

        // نظرسنجی
        Schema::create('comm_surveys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->json('audience');
            $table->json('questions'); // [{id, type: rating|choice|yesno|text, text, options?: []}]
            $table->boolean('anonymous')->default(false);
            $table->string('status', 8)->default('draft'); // draft | open | closed
            $table->timestamp('closes_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('comm_survey_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained('comm_surveys')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['survey_id', 'user_id']);
        });
        Schema::create('comm_survey_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained('comm_surveys')->cascadeOnDelete();
            $table->string('respondent_key', 64); // هش کاربر؛ برای جلوگیری از پاسخ تکراری (در نظرسنجی ناشناس هویت ذخیره نمی‌شود)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('answers');
            $table->timestamps();
            $table->unique(['survey_id', 'respondent_key']);
        });

        // جلسات ملاقات والدین و معلم + صورت‌جلسه
        Schema::create('comm_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->date('date');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->string('mode', 10)->default('in_person'); // in_person | online
            $table->string('location', 200)->nullable(); // مکان یا لینک
            $table->string('status', 10)->default('open'); // open | booked | done | cancelled
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 300)->nullable();
            $table->text('minutes')->nullable(); // صورت‌جلسه
            $table->text('decisions')->nullable(); // تصمیم‌ها و اقدام‌های بعدی
            $table->timestamp('booked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'date']);
            $table->index(['staff_id', 'date']);
        });
    }

    public function down(): void
    {
        foreach (['comm_meetings', 'comm_survey_responses', 'comm_survey_targets', 'comm_surveys', 'comm_ticket_messages', 'comm_tickets',
            'comm_messages', 'comm_thread_users', 'comm_threads', 'comm_deliveries', 'comm_broadcasts', 'comm_templates', 'comm_settings'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('notification_outbox', function (Blueprint $table) {
            $table->dropColumn(['available_at', 'recipient_email']);
        });
    }
};
