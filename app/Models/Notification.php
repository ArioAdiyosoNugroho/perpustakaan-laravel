<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'message',
        'type',
        'data',
        'action_url',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'data'    => 'array',
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function markAsRead(): void
    {
        if (! $this->is_read) {
            $this->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
        }
    }

    public static function sendToUser(
        int $userId,
        string $title,
        string $message,
        string $type = 'announcement',
        array $data = [],
        ?string $actionUrl = null
    ): self {
        return static::create([
            'user_id'    => $userId,
            'title'      => $title,
            'message'    => $message,
            'type'       => $type,
            'data'       => $data,
            'action_url' => $actionUrl,
        ]);
    }

    public static function loanApproved(BookLoan $loan): self
    {
        return static::sendToUser(
            $loan->user_id,
            'Peminjaman Disetujui',
            "Peminjaman buku \"{$loan->book->title}\" telah disetujui. Silakan ambil buku sebelum {$loan->due_date->format('d M Y')}.",
            'loan_approved',
            ['loan_id' => $loan->id, 'book_id' => $loan->book_id],
            "loans/{$loan->id}"
        );
    }

    public static function loanRejected(BookLoan $loan, string $reason = ''): self
    {
        return static::sendToUser(
            $loan->user_id,
            'Peminjaman Ditolak',
            "Peminjaman buku \"{$loan->book->title}\" ditolak." . ($reason ? " Alasan: {$reason}" : ''),
            'loan_rejected',
            ['loan_id' => $loan->id, 'book_id' => $loan->book_id],
        );
    }

    public static function loanDueReminder(BookLoan $loan): self
    {
        return static::sendToUser(
            $loan->user_id,
            'Jatuh Tempo Besok',
            "Buku \"{$loan->book->title}\" harus dikembalikan besok, {$loan->due_date->format('d M Y')}.",
            'loan_due',
            ['loan_id' => $loan->id, 'book_id' => $loan->book_id],
            "loans/{$loan->id}"
        );
    }

    public static function loanOverdue(BookLoan $loan): self
    {
        return static::sendToUser(
            $loan->user_id,
            'Buku Terlambat Dikembalikan',
            "Buku \"{$loan->book->title}\" sudah melewati batas waktu {$loan->overdue_days} hari. Denda: Rp " . number_format($loan->fine_amount, 0, ',', '.'),
            'loan_overdue',
            ['loan_id' => $loan->id, 'book_id' => $loan->book_id, 'fine' => $loan->fine_amount],
            "loans/{$loan->id}"
        );
    }
}
