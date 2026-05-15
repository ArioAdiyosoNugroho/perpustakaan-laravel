<?php
// ============================================================
// app/Http/Resources/BookResource.php
// ============================================================

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'title'         => $this->title,
            'slug'          => $this->slug,
            'isbn'          => $this->isbn,
            'barcode'       => $this->barcode,
            'description'   => $this->description,
            'cover_url'     => $this->cover_url,
            'year'          => $this->year,
            'pages'         => $this->pages,
            'language'      => $this->language,

            // Relasi
            'category' => $this->when($this->relationLoaded('category'), fn() => [
                'id'    => $this->category?->id,
                'name'  => $this->category?->name,
                'icon'  => $this->category?->icon,
                'color' => $this->category?->color,
            ]),
            'author' => $this->when($this->relationLoaded('author'), fn() => [
                'id'        => $this->author?->id,
                'name'      => $this->author?->name,
                'photo_url' => $this->author?->photo_url,
            ]),
            'publisher' => $this->when($this->relationLoaded('publisher'), fn() => [
                'id'   => $this->publisher?->id,
                'name' => $this->publisher?->name,
            ]),

            // Stok
            'total_stock'       => $this->total_stock,
            'available_stock'   => $this->available_stock,
            'is_available'      => $this->is_available,
            'loan_duration_days'=> $this->loan_duration_days,

            // Rating & Stats
            'rating_avg'    => round($this->rating_avg, 1),
            'rating_count'  => $this->rating_count,
            'view_count'    => $this->view_count,
            'loan_count'    => $this->loan_count,

            // Ebook
            'has_ebook'   => $this->has_ebook,
            'ebook_url'   => $this->when($this->has_ebook, $this->ebook_url),
            'ebook_type'  => $this->ebook_type,
            'ebook_size'  => $this->ebook_size_formatted,

            // Flags
            'is_featured' => $this->is_featured,
            'is_new'      => $this->is_new,

            // Bookmark (jika sudah di-set dari controller)
            'is_bookmarked' => $this->is_bookmarked ?? false,

            // Reviews (hanya jika dimuat)
            'reviews' => $this->when(
                $this->relationLoaded('reviews'),
                fn() => $this->reviews->map(fn($r) => [
                    'id'         => $r->id,
                    'rating'     => $r->rating,
                    'review'     => $r->review,
                    'created_at' => $r->created_at->diffForHumans(),
                    'user' => [
                        'id'         => $r->user?->id,
                        'name'       => $r->user?->name,
                        'avatar_url' => $r->user?->avatar_url,
                    ],
                ])
            ),

            'created_at' => $this->created_at?->format('d M Y'),
        ];
    }
}
