<?php

namespace App\Http\Controllers\Api;

use App\Models\Book;
use App\Models\ReadingHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ReadingHistoryController extends ApiController
{
    // GET /api/reading-history
    // Daftar semua buku yang pernah dibaca user
    public function index(Request $request): JsonResponse
    {
        $histories = ReadingHistory::with('book:id,title,slug,cover_image,has_ebook,ebook_type')
                                   ->where('user_id', $request->user()->id)
                                   ->orderBy('last_read_at', 'desc')
                                   ->paginate(10);

        $data = $histories->getCollection()->map(function ($h) {
            return [
                'id'               => $h->id,
                'book'             => [
                    'id'         => $h->book->id,
                    'title'      => $h->book->title,
                    'cover_url'  => $h->book->cover_url,
                    'ebook_type' => $h->book->ebook_type,
                ],
                'current_page'     => $h->current_page,
                'total_pages'      => $h->total_pages,
                'progress_percent' => $h->progress_percent,
                'is_completed'     => $h->is_completed,
                'last_read_at'     => $h->last_read_at?->diffForHumans(),
            ];
        });

        return $this->success([
            'histories'  => $data,
            'pagination' => [
                'total'        => $histories->total(),
                'current_page' => $histories->currentPage(),
                'last_page'    => $histories->lastPage(),
            ],
        ]);
    }

    // GET /api/reading-history/{bookId}
    // Progress baca untuk 1 buku
    public function show(Request $request, int $bookId): JsonResponse
    {
        $history = ReadingHistory::with('book')
                                 ->where('user_id', $request->user()->id)
                                 ->where('book_id', $bookId)
                                 ->first();

        if (!$history) {
            return $this->success(null, 'Belum ada riwayat membaca untuk buku ini.');
        }

        return $this->success([
            'current_page'     => $history->current_page,
            'total_pages'      => $history->total_pages,
            'progress_percent' => $history->progress_percent,
            'bookmarked_pages' => $history->bookmarked_pages ?? [],
            'is_completed'     => $history->is_completed,
            'last_read_at'     => $history->last_read_at,
        ]);
    }

    // POST /api/reading-history/{bookId}/progress
    // Update progress halaman yang sedang dibaca
    public function updateProgress(Request $request, int $bookId): JsonResponse
    {
        $book = Book::where('id', $bookId)->where('has_ebook', true)->first();
        if (!$book) return $this->notFound('Ebook tidak ditemukan.');

        $validator = Validator::make($request->all(), [
            'current_page' => 'required|integer|min:1',
            'total_pages'  => 'required|integer|min:1',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $history = ReadingHistory::firstOrNew([
            'user_id' => $request->user()->id,
            'book_id' => $bookId,
        ]);

        $history->updateProgress($request->current_page, $request->total_pages);

        return $this->success([
            'current_page'     => $history->current_page,
            'progress_percent' => $history->progress_percent,
            'is_completed'     => $history->is_completed,
        ], 'Progress berhasil disimpan.');
    }

    // POST /api/reading-history/{bookId}/bookmark-page
    // Toggle bookmark halaman di ebook
    public function togglePageBookmark(Request $request, int $bookId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'page' => 'required|integer|min:1',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $history = ReadingHistory::where('user_id', $request->user()->id)
                                 ->where('book_id', $bookId)
                                 ->first();

        if (!$history) return $this->notFound('Mulai membaca buku ini terlebih dahulu.');

        $history->togglePageBookmark($request->page);

        $isBookmarked = in_array($request->page, $history->bookmarked_pages ?? []);

        return $this->success([
            'page'             => $request->page,
            'is_bookmarked'    => $isBookmarked,
            'bookmarked_pages' => $history->bookmarked_pages,
        ], $isBookmarked ? 'Halaman ditandai.' : 'Tanda halaman dihapus.');
    }

    // DELETE /api/reading-history/{bookId}
    // Hapus riwayat baca
    public function destroy(Request $request, int $bookId): JsonResponse
    {
        $deleted = ReadingHistory::where('user_id', $request->user()->id)
                                 ->where('book_id', $bookId)
                                 ->delete();

        if (!$deleted) return $this->notFound('Riwayat tidak ditemukan.');
        return $this->success(null, 'Riwayat membaca dihapus.');
    }

    // GET /api/reading-history/currently-reading
    // Buku yang sedang dibaca (belum selesai)
    public function currentlyReading(Request $request): JsonResponse
    {
        $histories = ReadingHistory::with('book:id,title,slug,cover_image,ebook_type,has_ebook')
                                   ->where('user_id', $request->user()->id)
                                   ->where('is_completed', false)
                                   ->whereNotNull('last_read_at')
                                   ->orderBy('last_read_at', 'desc')
                                   ->take(5)
                                   ->get()
                                   ->map(fn($h) => [
                                       'book'             => [
                                           'id'        => $h->book->id,
                                           'title'     => $h->book->title,
                                           'cover_url' => $h->book->cover_url,
                                       ],
                                       'current_page'     => $h->current_page,
                                       'total_pages'      => $h->total_pages,
                                       'progress_percent' => $h->progress_percent,
                                       'last_read_at'     => $h->last_read_at?->diffForHumans(),
                                   ]);

        return $this->success($histories);
    }
}
