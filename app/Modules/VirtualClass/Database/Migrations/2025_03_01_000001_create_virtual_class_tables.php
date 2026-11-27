<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vc_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('provider', 10)->default('jitsi'); // jitsi | external
            $table->string('external_url', 500)->nullable();
            $table->string('room_key', 40)->unique(); // بخش غیرقابل حدس نام اتاق
            $table->string('status', 10)->default('scheduled'); // scheduled | live | ended | cancelled
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->boolean('allow_recording')->default(false);
            $table->boolean('chat_enabled')->default(true);
            $table->boolean('student_draw')->default(false); // اجازه نوشتن دانش‌آموزان روی تخته
            $table->unsignedSmallInteger('min_minutes')->default(10); // حداقل مدت حضور برای «حاضر» بودن
            $table->unsignedInteger('board_version')->default(0);
            $table->timestamp('reminded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'starts_at']);
            $table->index(['classroom_id', 'starts_at']);
        });

        Schema::create('vc_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('vc_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 8)->default('student'); // teacher | student
            $table->timestamp('first_joined_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedInteger('total_seconds')->default(0);
            $table->unsignedSmallInteger('joins')->default(0);
            $table->unique(['session_id', 'user_id']);
        });

        Schema::create('vc_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('vc_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('chat'); // chat | question
            $table->string('body', 1000);
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['session_id', 'id']);
        });

        // نظرسنجی سریع و آزمون کوتاه (اگر correct_index داشته باشد آزمون است)
        Schema::create('vc_polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('vc_sessions')->cascadeOnDelete();
            $table->string('question', 300);
            $table->json('options');
            $table->unsignedTinyInteger('correct_index')->nullable();
            $table->string('status', 8)->default('open'); // open | closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('vc_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('vc_polls')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('option_index');
            $table->timestamp('created_at')->nullable();
            $table->unique(['poll_id', 'user_id']);
        });

        // تخته سفید: هر ضربه قلم یک ردیف
        Schema::create('vc_strokes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('vc_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->timestamp('created_at')->nullable();
            $table->index(['session_id', 'id']);
        });

        Schema::create('vc_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('vc_sessions')->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('vc_recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('vc_sessions')->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('kind', 6)->default('file'); // file | link
            $table->string('path')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('access', 8)->default('class'); // class (همه دانش‌آموزان کلاس) | absent (فقط غایب‌ها) | teacher
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['vc_recordings', 'vc_files', 'vc_strokes', 'vc_votes', 'vc_polls', 'vc_messages', 'vc_participants', 'vc_sessions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
