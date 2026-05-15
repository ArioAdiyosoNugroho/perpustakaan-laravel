<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadingHistory extends Model
{
    use HasFactory;

    protected $table = 'reading_histories';

    protected $fillable = [
        'user_id',
        'book_id',
        'current_page',
        'total_pages',
        'progress_percent',
        'bookmarked_pages',
        'last_read_at',
        'is_completed',
    ];

    protected $casts = [
        'bookmarked_pages' => 'array',
        'last_read_at'     => 'datetime',
        'is_completed'     => 'boolean',
        'progress_percent' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * Update progress membaca
     */
    public function updateProgress(int $currentPage, int $totalPages): void
    {
        $progress = $totalPages > 0
            ? round(($currentPage / $totalPages) * 100, 2)
            : 0;

        $this->update([
            'current_page'     => $currentPage,
            'total_pages'      => $totalPages,
            'progress_percent' => $progress,
            'last_read_at'     => now(),
            'is_completed'     => $currentPage >= $totalPages,
        ]);
    }

    /**
     * Toggle bookmark halaman
     */
    public function togglePageBookmark(int $page): void
    {
        $bookmarks = $this->bookmarked_pages ?? [];
        if (in_array($page, $bookmarks)) {
            $bookmarks = array_values(array_diff($bookmarks, [$page]));
        } else {
            $bookmarks[] = $page;
            sort($bookmarks);
        }
        $this->update(['bookmarked_pages' => $bookmarks]);
    }
}
