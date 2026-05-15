<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BookLoan extends Model
{
    use HasFactory;

    protected $fillable = [
        'loan_code', 'user_id', 'book_id', 'approved_by',
        'loan_date', 'due_date', 'return_date', 'actual_return_date',
        'status', 'fine_amount', 'fine_paid', 'overdue_days',
        'user_notes', 'admin_notes', 'approved_at', 'rejected_at',
    ];

    protected $casts = [
        'loan_date'          => 'date',
        'due_date'           => 'date',
        'return_date'        => 'date',
        'actual_return_date' => 'date',
        'fine_amount'        => 'float',
        'fine_paid'          => 'boolean',
        'approved_at'        => 'datetime',
        'rejected_at'        => 'datetime',
    ];

    // Denda per hari (Rp)
    const FINE_PER_DAY = 1000;

    // =============================================
    // Boot - Auto generate loan code
    // =============================================

    protected static function booted(): void
    {
        static::creating(function ($loan) {
            if (empty($loan->loan_code)) {
                $date = now()->format('Ymd');
                $count = static::whereDate('created_at', today())->count() + 1;
                $loan->loan_code = 'LOAN-' . $date . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
            }
            if (empty($loan->loan_date)) {
                $loan->loan_date = today();
            }
        });
    }

    // =============================================
    // Relationships
    // =============================================

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // =============================================
    // Scopes
    // =============================================

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', ['approved', 'overdue']);
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'overdue')
                     ->orWhere(function ($q) {
                         $q->where('status', 'approved')
                           ->where('due_date', '<', today());
                     });
    }

    // =============================================
    // Accessors
    // =============================================

    public function getIsOverdueAttribute(): bool
    {
        if (!in_array($this->status, ['approved', 'overdue'])) return false;
        return $this->due_date < today();
    }

    public function getDaysRemainingAttribute(): int
    {
        if ($this->status !== 'approved') return 0;
        return max(0, today()->diffInDays($this->due_date, false));
    }

    public function getOverdueDaysCountAttribute(): int
    {
        if (!$this->is_overdue) return 0;
        return today()->diffInDays($this->due_date);
    }

    public function getCalculatedFineAttribute(): float
    {
        return $this->overdue_days_count * self::FINE_PER_DAY;
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'pending'   => 'Menunggu Persetujuan',
            'approved'  => 'Sedang Dipinjam',
            'rejected'  => 'Ditolak',
            'returned'  => 'Sudah Dikembalikan',
            'overdue'   => 'Terlambat',
            'cancelled' => 'Dibatalkan',
            default     => 'Unknown',
        };
    }

    // =============================================
    // Helpers
    // =============================================

    /**
     * Check and update overdue status
     */
    public function checkAndUpdateOverdue(): void
    {
        if ($this->status === 'approved' && $this->due_date < today()) {
            $overdueDays = today()->diffInDays($this->due_date);
            $this->update([
                'status'       => 'overdue',
                'overdue_days' => $overdueDays,
                'fine_amount'  => $overdueDays * self::FINE_PER_DAY,
            ]);
        }
    }
}
