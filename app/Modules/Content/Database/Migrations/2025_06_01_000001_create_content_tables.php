<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // محتوای آموزشی: جزوه، کتاب، فیلم، صوت، ارائه، لینک و فلش‌کارت
        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16)->default('document'); // document|video|audio|presentation|book|link|flashcards
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete(); // خالی = همه کلاس‌ها
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete(); // معلم سازنده
            $table->boolean('is_published')->default(false);
            $table->boolean('allow_download')->default(true);
            $table->json('cards')->nullable(); // فلش‌کارت: [{front, back}]
            $table->string('tags', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'kind', 'is_published']);
            $table->index(['school_id', 'subject_id']);
            $table->index(['school_id', 'grade_id']);
        });

        // فایل‌های پیوست یا لینک بیرونی هر محتوا
        Schema::create('content_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('content_items')->cascadeOnDelete();
            $table->string('path')->nullable(); // فایل روی دیسک خصوصی
            $table->string('url', 500)->nullable(); // لینک بیرونی (ویدئو/فایل)
            $table->string('original_name', 200)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('item_id');
        });

        // مسیر یادگیری: ترتیب مطالعه چند محتوا
        Schema::create('content_paths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_published')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('content_path_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('path_id')->constrained('content_paths')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('content_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['path_id', 'item_id']);
        });

        // پیشرفت مطالعه هر دانش‌آموز
        Schema::create('content_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('content_items')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('in_progress'); // in_progress | completed
            $table->unsignedTinyInteger('percent')->default(0);
            $table->unsignedInteger('seconds')->default(0);
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['item_id', 'student_id']);
        });

        // کتابخانه فیزیکی
        Schema::create('library_books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('author', 150)->nullable();
            $table->string('isbn', 30)->nullable();
            $table->string('category', 20)->default('other'); // story|science|reference|religion|art|other
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->string('publisher', 150)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedSmallInteger('copies_total')->default(1);
            $table->unsignedSmallInteger('copies_available')->default(1);
            $table->string('shelf', 50)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['school_id', 'category']);
        });

        // امانت کتاب
        Schema::create('library_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('library_books')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('borrowed_at');
            $table->date('due_at');
            $table->date('returned_at')->nullable();
            $table->string('status', 10)->default('active'); // active | returned | lost
            $table->unsignedTinyInteger('renewals')->default(0);
            $table->decimal('fine_amount', 12, 0)->default(0);
            $table->boolean('fine_paid')->default(false);
            $table->string('note', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['book_id', 'status']);
            $table->index(['student_id', 'status']);
        });

        // رزرو کتاب (وقتی نسخه‌ای موجود نیست)
        Schema::create('library_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('library_books')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('waiting'); // waiting | ready | canceled | fulfilled
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index(['book_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['library_reservations', 'library_loans', 'library_books', 'content_progress', 'content_path_items',
            'content_paths', 'content_files', 'content_items'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
