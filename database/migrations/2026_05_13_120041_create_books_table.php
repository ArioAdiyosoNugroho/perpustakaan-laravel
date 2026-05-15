<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->string('slug', 280)->unique();
            $table->string('isbn', 20)->unique()->nullable();
            $table->string('barcode', 50)->unique()->nullable();
            $table->text('description')->nullable();
            $table->string('cover_image')->nullable();
            $table->year('year')->nullable();
            $table->unsignedInteger('pages')->nullable();
            $table->string('language', 50)->default('Indonesia');

            // Foreign keys
            $table->foreignId('category_id')
                  ->constrained('categories')
                  ->onDelete('restrict');
            $table->foreignId('author_id')
                  ->constrained('authors')
                  ->onDelete('restrict');
            $table->foreignId('publisher_id')
                  ->constrained('publishers')
                  ->onDelete('restrict');

            // Stok
            $table->unsignedInteger('total_stock')->default(1);
            $table->unsignedInteger('available_stock')->default(1);
            $table->unsignedInteger('loan_duration_days')->default(7);

            // Rating & Statistik
            $table->decimal('rating_avg', 3, 2)->default(0.00);
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('loan_count')->default(0);

            // Ebook
            $table->boolean('has_ebook')->default(false);
            $table->string('ebook_path')->nullable();
            $table->enum('ebook_type', ['pdf', 'epub'])->nullable();
            $table->unsignedBigInteger('ebook_size')->nullable(); // bytes

            // Status
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_new')->default(true);

            $table->timestamps();
            $table->softDeletes();

            // Indexes untuk search
            $table->index(['title', 'isbn']);
            $table->index(['category_id', 'is_active']);
            $table->index(['rating_avg', 'view_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
