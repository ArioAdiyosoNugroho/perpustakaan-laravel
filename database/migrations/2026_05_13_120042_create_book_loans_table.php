<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_loans', function (Blueprint $table) {
            $table->id();
            $table->string('loan_code', 20)->unique();  // e.g. LOAN-20240101-001
            $table->foreignId('user_id')
                  ->constrained('users')
                  ->onDelete('cascade');
            $table->foreignId('book_id')
                  ->constrained('books')
                  ->onDelete('restrict');
            $table->foreignId('approved_by')
                  ->nullable()
                  ->constrained('users')
                  ->onDelete('set null');

            $table->date('loan_date');
            $table->date('due_date');
            $table->date('return_date')->nullable();
            $table->date('actual_return_date')->nullable();

            $table->enum('status', [
                'pending',     // menunggu persetujuan admin
                'approved',    // disetujui, buku dipinjam
                'rejected',    // ditolak admin
                'returned',    // sudah dikembalikan
                'overdue',     // terlambat
                'cancelled'    // dibatalkan user
            ])->default('pending');

            $table->decimal('fine_amount', 10, 2)->default(0); // denda keterlambatan
            $table->boolean('fine_paid')->default(false);
            $table->integer('overdue_days')->default(0);

            $table->text('user_notes')->nullable();     // catatan dari user
            $table->text('admin_notes')->nullable();    // catatan dari admin
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();

            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['book_id', 'status']);
            $table->index(['due_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_loans');
    }
};
