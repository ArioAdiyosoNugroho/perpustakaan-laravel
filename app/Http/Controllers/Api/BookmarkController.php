<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Models\Bookmark;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BookmarkController extends ApiController
{
    // GET /api/bookmarks
    // Semua bookmark user yang login
    public function index(Request $request): JsonResponse
    {
        $bookmarks = Bookmark::with(['book.category', 'book.author'])
                             ->where('user_id', $request->user()->id)
                             ->latest()
                             ->paginate(12);

        $books = $bookmarks->getCollection()
                           ->map(fn($b) => $b->book)
                           ->filter();

        return $this->success([
            'books' => BookResource::collection($books),
            'pagination' => [
                'total'        => $bookmarks->total(),
                'current_page' => $bookmarks->currentPage(),
                'last_page'    => $bookmarks->lastPage(),
            ],
        ]);
    }

    // POST /api/bookmarks
    // Toggle bookmark (tambah jika belum ada, hapus jika sudah ada)
    public function toggle(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'book_id' => 'required|exists:books,id',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $userId = $request->user()->id;
        $bookId = $request->book_id;

        $existing = Bookmark::where('user_id', $userId)
                            ->where('book_id', $bookId)
                            ->first();

        if ($existing) {
            $existing->delete();
            return $this->success(['is_bookmarked' => false], 'Bookmark dihapus.');
        }

        Bookmark::create(['user_id' => $userId, 'book_id' => $bookId]);
        return $this->success(['is_bookmarked' => true], 'Buku ditambahkan ke bookmark.', 201);
    }

    // DELETE /api/bookmarks/{book_id}
    // Hapus bookmark spesifik
    public function destroy(Request $request, int $bookId): JsonResponse
    {
        $deleted = Bookmark::where('user_id', $request->user()->id)
                           ->where('book_id', $bookId)
                           ->delete();

        if (!$deleted) return $this->notFound('Bookmark tidak ditemukan.');
        return $this->success(null, 'Bookmark berhasil dihapus.');
    }

    // GET /api/bookmarks/check/{book_id}
    // Cek apakah buku sudah di-bookmark
    public function check(Request $request, int $bookId): JsonResponse
    {
        $isBookmarked = Bookmark::where('user_id', $request->user()->id)
                                ->where('book_id', $bookId)
                                ->exists();

        return $this->success(['is_bookmarked' => $isBookmarked]);
    }
}
