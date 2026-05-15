<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Book extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title', 'slug', 'isbn', 'barcode', 'description',
        'cover_image', 'year', 'pages', 'language',
        'category_id', 'author_id', 'publisher_id',
        'total_stock', 'available_stock', 'loan_duration_days',
        'rating_avg', 'rating_count', 'view_count', 'loan_count',
        'has_ebook', 'ebook_path', 'ebook_type', 'ebook_size',
        'is_featured', 'is_active', 'is_new',
    ];

    protected $casts = [
        'has_ebook'       => 'boolean',
        'is_featured'     => 'boolean',
        'is_active'       => 'boolean',
        'is_new'          => 'boolean',
        'rating_avg'      => 'float',
        'ebook_size'      => 'integer',
    ];

    // =============================================
    // Boot - Auto slug & stock check
    // =============================================

    protected static function booted(): void
    {
        static::creating(function ($book) {
            if (empty($book->slug)) {
                $book->slug = Str::slug($book->title) . '-' . Str::random(6);
            }
            // available_stock = total_stock saat pertama dibuat
            if (is_null($book->available_stock)) {
                $book->available_stock = $book->total_stock;
            }
        });
    }

    // =============================================
    // Relationships
    // =============================================

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(BookLoan::class);
    }

    public function activeLoans(): HasMany
    {
        return $this->hasMany(BookLoan::class)
                    ->whereIn('status', ['approved', 'overdue']);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(BookReview::class)->where('is_approved', true);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }

    public function readingHistories(): HasMany
    {
        return $this->hasMany(ReadingHistory::class);
    }

    // =============================================
    // Scopes
    // =============================================

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeAvailable($query)
    {
        return $query->where('available_stock', '>', 0);
    }

    public function scopePopular($query)
    {
        return $query->orderBy('loan_count', 'desc')->orderBy('view_count', 'desc');
    }

    public function scopeLatest($query)
    {
        return $query->orderBy('created_at', 'desc');
    }

    public function scopeTopRated($query)
    {
        return $query->orderBy('rating_avg', 'desc')->where('rating_count', '>=', 1);
    }

    public function scopeSearch($query, string $keyword)
    {
        return $query->where(function ($q) use ($keyword) {
            $q->where('title', 'like', "%{$keyword}%")
              ->orWhere('isbn', 'like', "%{$keyword}%")
              ->orWhere('description', 'like', "%{$keyword}%")
              ->orWhereHas('author', fn($a) => $a->where('name', 'like', "%{$keyword}%"))
              ->orWhereHas('category', fn($c) => $c->where('name', 'like', "%{$keyword}%"));
        });
    }

    // =============================================
    // Accessors
    // =============================================

    public function getCoverUrlAttribute(): string
    {
        if ($this->cover_image && str_starts_with($this->cover_image, 'http')) {
            return $this->cover_image;
        }
        if ($this->cover_image) {
            return asset('storage/' . $this->cover_image);
        }
        return asset('images/no-cover.png');
    }

    public function getEbookUrlAttribute(): ?string
    {
        return $this->ebook_path ? asset('storage/' . $this->ebook_path) : null;
    }

    public function getIsAvailableAttribute(): bool
    {
        return $this->available_stock > 0;
    }

    public function getEbookSizeFormattedAttribute(): ?string
    {
        if (!$this->ebook_size) return null;
        $units = ['B', 'KB', 'MB', 'GB'];
        $size = $this->ebook_size;
        $i = 0;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }
        return round($size, 2) . ' ' . $units[$i];
    }

    // =============================================
    // Helpers
    // =============================================

    /**
     * Kurangi stok saat buku dipinjam
     */
    public function decrementStock(): bool
    {
        if ($this->available_stock <= 0) return false;
        $this->decrement('available_stock');
        $this->increment('loan_count');
        return true;
    }

    /**
     * Tambah stok saat buku dikembalikan
     */
    public function incrementStock(): void
    {
        if ($this->available_stock < $this->total_stock) {
            $this->increment('available_stock');
        }
    }

    /**
     * Update rating dari review baru
     */
    public function updateRating(): void
    {
        $avg = $this->reviews()->avg('rating') ?? 0;
        $count = $this->reviews()->count();
        $this->update([
            'rating_avg'   => round($avg, 2),
            'rating_count' => $count,
        ]);
    }
}
