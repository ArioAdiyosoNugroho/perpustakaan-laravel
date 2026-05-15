<?php

namespace App\Http\Controllers\Api;

use App\Models\Book;
use App\Models\BookReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BookReviewController extends ApiController
{
    // GET /api/books/{bookId}/reviews
    public function index(Request $request, int $bookId): JsonResponse
    {
        $book = Book::find($bookId);
        if (!$book) return $this->notFound('Buku tidak ditemukan.');

        $reviews = BookReview::with('user:id,name,avatar')
                             ->where('book_id', $bookId)
                             ->where('is_approved', true)
                             ->latest()
                             ->paginate(10);

        // Rating summary
        $ratingDistribution = BookReview::where('book_id', $bookId)
                                        ->where('is_approved', true)
                                        ->selectRaw('rating, COUNT(*) as count')
                                        ->groupBy('rating')
                                        ->pluck('count', 'rating');

        $reviewsData = $reviews->getCollection()->map(function ($review) {
            return [
                'id'         => $review->id,
                'rating'     => $review->rating,
                'review'     => $review->review,
                'created_at' => $review->created_at->diffForHumans(),
                'user' => [
                    'id'         => $review->user->id,
                    'name'       => $review->user->name,
                    'avatar_url' => $review->user->avatar_url,
                ],
            ];
        });

        return $this->success([
            'summary' => [
                'average'      => round($book->rating_avg, 1),
                'total'        => $book->rating_count,
                'distribution' => [
                    5 => $ratingDistribution[5] ?? 0,
                    4 => $ratingDistribution[4] ?? 0,
                    3 => $ratingDistribution[3] ?? 0,
                    2 => $ratingDistribution[2] ?? 0,
                    1 => $ratingDistribution[1] ?? 0,
                ],
            ],
            'reviews' => $reviewsData,
            'pagination' => [
                'total'        => $reviews->total(),
                'current_page' => $reviews->currentPage(),
                'last_page'    => $reviews->lastPage(),
            ],
        ]);
    }

    // POST /api/books/{bookId}/reviews
    public function store(Request $request, int $bookId): JsonResponse
    {
        $book = Book::find($bookId);
        if (!$book) return $this->notFound('Buku tidak ditemukan.');

        $validator = Validator::make($request->all(), [
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $userId = $request->user()->id;

        // Cek apakah user sudah pernah meminjam buku ini
        $hasBorrowed = $request->user()
                               ->loans()
                               ->where('book_id', $bookId)
                               ->where('status', 'returned')
                               ->exists();

        if (!$hasBorrowed && !$request->user()->isAdmin()) {
            return $this->error('Anda hanya dapat memberi ulasan setelah meminjam dan mengembalikan buku ini.', 403);
        }

        // Upsert: update jika sudah ada, buat baru jika belum
        $review = BookReview::updateOrCreate(
            ['user_id' => $userId, 'book_id' => $bookId],
            ['rating' => $request->rating, 'review' => $request->review]
        );

        return $this->success([
            'id'     => $review->id,
            'rating' => $review->rating,
            'review' => $review->review,
        ], $review->wasRecentlyCreated ? 'Ulasan berhasil ditambahkan.' : 'Ulasan berhasil diperbarui.', $review->wasRecentlyCreated ? 201 : 200);
    }

    // PUT /api/books/{bookId}/reviews/{reviewId}
    public function update(Request $request, int $bookId, int $reviewId): JsonResponse
    {
        $review = BookReview::where('id', $reviewId)
                            ->where('book_id', $bookId)
                            ->where('user_id', $request->user()->id)
                            ->first();

        if (!$review) return $this->notFound('Ulasan tidak ditemukan.');

        $validator = Validator::make($request->all(), [
            'rating' => 'sometimes|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $review->update($request->only(['rating', 'review']));
        return $this->success($review, 'Ulasan berhasil diperbarui.');
    }

    // DELETE /api/books/{bookId}/reviews/{reviewId}
    public function destroy(Request $request, int $bookId, int $reviewId): JsonResponse
    {
        $review = BookReview::where('id', $reviewId)->where('book_id', $bookId)->first();
        if (!$review) return $this->notFound('Ulasan tidak ditemukan.');

        // User hanya bisa hapus punya sendiri, admin bisa hapus semua
        if (!$request->user()->isAdmin() && $review->user_id !== $request->user()->id) {
            return $this->forbidden();
        }

        $review->delete();
        return $this->success(null, 'Ulasan berhasil dihapus.');
    }

    // GET /api/users/me/reviews
    // Semua review yang ditulis user yang login
    public function myReviews(Request $request): JsonResponse
    {
        $reviews = BookReview::with('book:id,title,cover_image,slug')
                             ->where('user_id', $request->user()->id)
                             ->latest()
                             ->paginate(10);

        return $this->success([
            'reviews' => $reviews->items(),
            'pagination' => [
                'total'        => $reviews->total(),
                'current_page' => $reviews->currentPage(),
                'last_page'    => $reviews->lastPage(),
            ],
        ]);
    }
}
