<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ==========================================
        // Book Reviews & Ratings
        // ==========================================
        Schema::create('book_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('book_id')->constrained('books')->onDelete('cascade');
            $table->unsignedTinyInteger('rating');  // 1-5
            $table->text('review')->nullable();
            $table->boolean('is_approved')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'book_id']); // 1 review per user per buku
        });

        // ==========================================
        // Bookmarks / Favorites
        // ==========================================
        Schema::create('bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('book_id')->constrained('books')->onDelete('cascade');
            $table->timestamps();
            $table->unique(['user_id', 'book_id']);
        });

        // ==========================================
        // Reading History (Ebook)
        // ==========================================
        Schema::create('reading_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('book_id')->constrained('books')->onDelete('cascade');
            $table->unsignedInteger('current_page')->default(1);
            $table->unsignedInteger('total_pages')->default(0);
            $table->decimal('progress_percent', 5, 2)->default(0.00);
            $table->json('bookmarked_pages')->nullable(); // array halaman yang dibookmark
            $table->timestamp('last_read_at')->nullable();
            $table->boolean('is_completed')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'book_id']);
        });

        // ==========================================
        // Notifications
        // ==========================================
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('title', 200);
            $table->text('message');
            $table->enum('type', [
                'loan_approved',
                'loan_rejected',
                'loan_due',         // jatuh tempo besok
                'loan_overdue',     // sudah terlambat
                'loan_returned',
                'book_available',   // buku yang ditunggu tersedia
                'announcement',     // pengumuman umum
                'new_book',         // buku baru ditambahkan
                'fine_reminder'     // reminder denda
            ])->default('announcement');
            $table->json('data')->nullable();       // data tambahan (book_id, loan_id, dll)
            $table->string('action_url')->nullable(); // deep link flutter
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'is_read']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('reading_histories');
        Schema::dropIfExists('bookmarks');
        Schema::dropIfExists('book_reviews');
    }
};
