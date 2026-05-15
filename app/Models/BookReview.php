<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// ==================================================
// BookReview
// ==================================================
class BookReview extends Model
{
    use HasFactory;

    protected $table = 'book_reviews';

    protected $fillable = [
        'user_id',
        'book_id',
        'rating',
        'review',
        'is_approved',
    ];

    protected $casts = [
        'is_approved' => 'boolean',
        'rating'      => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    protected static function booted(): void
    {
        // Update rating buku setelah review dibuat/dihapus
        static::created(fn($review) => $review->book->updateRating());
        static::deleted(fn($review) => $review->book->updateRating());
        static::updated(fn($review) => $review->book->updateRating());
    }
}
