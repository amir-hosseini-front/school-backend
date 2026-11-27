<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // صف اعلان‌ها (پیامک/درون‌برنامه). ارسال واقعی توسط ماژول پیام‌رسانی انجام می‌شود.
        Schema::create('notification_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10)->default('sms'); // sms | inapp
            $table->string('recipient_type', 20); // guardian | staff | student
            $table->unsignedBigInteger('recipient_id')->nullable();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_mobile', 20)->nullable();
            $table->string('subject', 150)->nullable();
            $table->text('body');
            $table->string('status', 10)->default('pending'); // pending | sent | failed
            $table->string('topic', 40)->nullable(); // مثلاً attendance
            $table->string('dedupe_key', 120)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'dedupe_key']);
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_outbox');
    }
};
