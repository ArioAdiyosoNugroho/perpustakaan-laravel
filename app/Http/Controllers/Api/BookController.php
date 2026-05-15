<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Models\Bookmark;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class BookController extends ApiController
{
    // =============================================
    // GET /api/books
    // Daftar buku dengan filter & pagination
    // =============================================
    public function index(Request $request): JsonResponse
    {
        $query = Book::with(['category', 'author', 'publisher'])
                     ->active();

        // Filter kategori
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        // Filter penulis
        if ($request->filled('author_id')) {
            $query->where('author_id', $request->author_id);
        }

        // Filter penerbit
        if ($request->filled('publisher_id')) {
            $query->where('publisher_id', $request->publisher_id);
        }

        // Filter tahun
        if ($request->filled('year')) {
            $query->where('year', $request->year);
        }

        // Filter stok tersedia
        if ($request->boolean('available_only')) {
            $query->available();
        }

        // Filter ebook saja
        if ($request->boolean('ebook_only')) {
            $query->where('has_ebook', true);
        }

        // Sort
        switch ($request->get('sort', 'latest')) {
            case 'popular':
                $query->popular();
                break;
            case 'rating':
                $query->topRated();
                break;
            case 'title':
                $query->orderBy('title');
                break;
            case 'year_desc':
                $query->orderBy('year', 'desc');
                break;
            default:
                $query->latest();
                break;
        }

        $perPage = min((int) $request->get('per_page', 12), 50);
        $books = $query->paginate($perPage);

        // Tambahkan info bookmark jika user login
        $userId = $request->user()?->id;
        if ($userId) {
            $bookIds = $books->pluck('id');
            $bookmarkedIds = Bookmark::where('user_id', $userId)
                                     ->whereIn('book_id', $bookIds)
                                     ->pluck('book_id')
                                     ->toArray();

            $books->getCollection()->transform(function ($book) use ($bookmarkedIds) {
                $book->is_bookmarked = in_array($book->id, $bookmarkedIds);
                return $book;
            });
        }

        return $this->success([
            'books' => BookResource::collection($books->items()),
            'pagination' => [
                'total'        => $books->total(),
                'per_page'     => $books->perPage(),
                'current_page' => $books->currentPage(),
                'last_page'    => $books->lastPage(),
                'from'         => $books->firstItem(),
                'to'           => $books->lastItem(),
            ],
        ]);
    }

    // =============================================
    // GET /api/books/{id}
    // Detail buku
    // =============================================
    public function show(Request $request, int $id): JsonResponse
    {
        $book = Book::with(['category', 'author', 'publisher', 'reviews.user'])
                    ->active()
                    ->find($id);

        if (!$book) {
            return $this->notFound('Buku tidak ditemukan.');
        }

        // Increment view count
        $book->increment('view_count');

        // Cek bookmark user
        $isBookmarked = false;
        $activeLoans = null;
        $readingProgress = null;

        if ($user = $request->user()) {
            $isBookmarked = $user->hasBookmarked($book->id);
            $activeLoans = $user->hasActiveLoansForBook($book->id);
            $readingProgress = $user->readingHistories()
                                    ->where('book_id', $book->id)
                                    ->first();
        }

        $data = new BookResource($book);
        return $this->success([
            'book'            => $data,
            'is_bookmarked'   => $isBookmarked,
            'has_active_loan' => $activeLoans,
            'reading_progress'=> $readingProgress ? [
                'current_page'     => $readingProgress->current_page,
                'total_pages'      => $readingProgress->total_pages,
                'progress_percent' => $readingProgress->progress_percent,
                'last_read_at'     => $readingProgress->last_read_at,
                'is_completed'     => $readingProgress->is_completed,
            ] : null,
        ]);
    }

    // =============================================
    // POST /api/books (Admin)
    // Tambah buku baru
    // =============================================
    public function store(Request $request): JsonResponse
    {
        $this->checkAdmin($request);

        $validator = Validator::make($request->all(), [
            'title'         => 'required|string|max:255',
            'description'   => 'nullable|string',
            'isbn'          => 'nullable|string|unique:books,isbn',
            'barcode'       => 'nullable|string|unique:books,barcode',
            'year'          => 'nullable|integer|min:1800|max:' . (date('Y') + 1),
            'pages'         => 'nullable|integer|min:1',
            'language'      => 'nullable|string|max:50',
            'category_id'   => 'required|exists:categories,id',
            'author_id'     => 'required|exists:authors,id',
            'publisher_id'  => 'required|exists:publishers,id',
            'total_stock'   => 'required|integer|min:0',
            'loan_duration_days' => 'nullable|integer|min:1|max:90',
            'is_featured'   => 'boolean',
            'is_active'     => 'boolean',
            'is_new'        => 'boolean',
            'cover_image'   => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'has_ebook'     => 'boolean',
            'ebook_file'    => 'nullable|file|mimes:pdf,epub|max:102400', // 100MB
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $data = $request->except(['cover_image', 'ebook_file']);
        $data['available_stock'] = $request->total_stock;

        // Upload cover
        if ($request->hasFile('cover_image')) {
            $data['cover_image'] = $request->file('cover_image')
                                           ->store('books/covers', 'public');
        }

        // Upload ebook
        if ($request->hasFile('ebook_file')) {
            $file = $request->file('ebook_file');
            $data['ebook_path'] = $file->store('books/ebooks', 'public');
            $data['ebook_type'] = $file->getClientOriginalExtension();
            $data['ebook_size'] = $file->getSize();
            $data['has_ebook']  = true;
        }

        $book = Book::create($data);
        $book->load(['category', 'author', 'publisher']);

        return $this->success(new BookResource($book), 'Buku berhasil ditambahkan.', 201);
    }

    // =============================================
    // PUT /api/books/{id} (Admin)
    // Update buku
    // =============================================
    public function update(Request $request, int $id): JsonResponse
    {
        $this->checkAdmin($request);

        $book = Book::find($id);
        if (!$book) return $this->notFound('Buku tidak ditemukan.');

        $validator = Validator::make($request->all(), [
            'title'         => 'sometimes|string|max:255',
            'description'   => 'nullable|string',
            'isbn'          => 'nullable|string|unique:books,isbn,' . $id,
            'barcode'       => 'nullable|string|unique:books,barcode,' . $id,
            'year'          => 'nullable|integer|min:1800|max:' . (date('Y') + 1),
            'pages'         => 'nullable|integer|min:1',
            'language'      => 'nullable|string|max:50',
            'category_id'   => 'sometimes|exists:categories,id',
            'author_id'     => 'sometimes|exists:authors,id',
            'publisher_id'  => 'sometimes|exists:publishers,id',
            'total_stock'   => 'sometimes|integer|min:0',
            'loan_duration_days' => 'nullable|integer|min:1|max:90',
            'cover_image'   => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'has_ebook'     => 'boolean',
            'ebook_file'    => 'nullable|file|mimes:pdf,epub|max:102400',
            'is_featured'    => 'boolean',
            'is_active'     => 'boolean',
            'is_new'        => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $data = $request->except(['cover_image', 'ebook_file']);

        // Jika total_stock diubah, sesuaikan available_stock
        if ($request->filled('total_stock')) {
            $diff = $request->total_stock - $book->total_stock;
            $data['available_stock'] = max(0, $book->available_stock + $diff);
        }

        // Upload cover baru
        if ($request->hasFile('cover_image')) {
            if ($book->cover_image) Storage::disk('public')->delete($book->cover_image);
            $data['cover_image'] = $request->file('cover_image')->store('books/covers', 'public');
        }

        // Upload ebook baru
        if ($request->hasFile('ebook_file')) {
            if ($book->ebook_path) Storage::disk('public')->delete($book->ebook_path);
            $file = $request->file('ebook_file');
            $data['ebook_path'] = $file->store('books/ebooks', 'public');
            $data['ebook_type'] = $file->getClientOriginalExtension();
            $data['ebook_size'] = $file->getSize();
            $data['has_ebook']  = true;
        }

        $book->update($data);
        $book->load(['category', 'author', 'publisher']);

        return $this->success(new BookResource($book), 'Buku berhasil diperbarui.');
    }

    // =============================================
    // DELETE /api/books/{id} (Admin)
    // =============================================
    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->checkAdmin($request);

        $book = Book::find($id);
        if (!$book) return $this->notFound('Buku tidak ditemukan.');

        // Cek apakah ada pinjaman aktif
        if ($book->activeLoans()->exists()) {
            return $this->error('Buku tidak dapat dihapus karena masih ada pinjaman aktif.', 409);
        }

        if ($book->cover_image) Storage::disk('public')->delete($book->cover_image);
        if ($book->ebook_path) Storage::disk('public')->delete($book->ebook_path);

        $book->delete();
        return $this->success(null, 'Buku berhasil dihapus.');
    }

    // =============================================
    // GET /api/books/popular
    // =============================================
    public function popular(): JsonResponse
    {
        $books = Book::with(['category', 'author'])
                     ->active()
                     ->popular()
                     ->take(10)
                     ->get();

        return $this->success(BookResource::collection($books));
    }

    // =============================================
    // GET /api/books/latest
    // =============================================
    public function latest(): JsonResponse
    {
        $books = Book::with(['category', 'author'])
                     ->active()
                     ->latest()
                     ->take(10)
                     ->get();

        return $this->success(BookResource::collection($books));
    }

    // =============================================
    // GET /api/books/featured
    // =============================================
    public function featured(): JsonResponse
    {
        $books = Book::with(['category', 'author'])
                     ->active()
                     ->featured()
                     ->take(8)
                     ->get();

        return $this->success(BookResource::collection($books));
    }

    // =============================================
    // GET /api/books/recommended
    // Rekomendasi berdasarkan riwayat kategori user
    // =============================================
    public function recommended(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            // Kategori favorit dari riwayat pinjam
            $favCategoryIds = $user->loans()
                                   ->with('book')
                                   ->get()
                                   ->pluck('book.category_id')
                                   ->filter()
                                   ->countBy()
                                   ->sortDesc()
                                   ->keys()
                                   ->take(3);

            if ($favCategoryIds->isNotEmpty()) {
                $books = Book::with(['category', 'author'])
                             ->active()
                             ->whereIn('category_id', $favCategoryIds)
                             ->topRated()
                             ->take(10)
                             ->get();

                if ($books->count() >= 5) {
                    return $this->success(BookResource::collection($books));
                }
            }
        }

        // Fallback: buku rating tertinggi
        $books = Book::with(['category', 'author'])
                     ->active()
                     ->topRated()
                     ->take(10)
                     ->get();

        return $this->success(BookResource::collection($books));
    }

    // =============================================
    // GET /api/books/search?q=keyword
    // =============================================
    public function search(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->get('q', ''));
        if (mb_strlen($keyword) < 2) {
            return $this->error('Kata kunci minimal 2 karakter.', 400);
        }

        $books = Book::with(['category', 'author'])
                     ->active()
                     ->search($keyword)
                     ->paginate(12);

        return $this->success([
            'keyword' => $keyword,
            'books'   => BookResource::collection($books->items()),
            'total'   => $books->total(),
            'pagination' => [
                'current_page' => $books->currentPage(),
                'last_page'    => $books->lastPage(),
            ],
        ]);
    }

    // =============================================
    // GET /api/books/by-barcode/{barcode} (Admin)
    // Scan barcode
    // =============================================
    public function findByBarcode(string $barcode): JsonResponse
    {
        $book = Book::with(['category', 'author', 'publisher'])
                    ->where('barcode', $barcode)
                    ->orWhere('isbn', $barcode)
                    ->first();

        if (!$book) return $this->notFound('Buku dengan barcode tersebut tidak ditemukan.');

        return $this->success(new BookResource($book));
    }

    // =============================================
    // Helper: Cek admin
    // =============================================
    private function checkAdmin(Request $request): void
    {
        if (!$request->user()?->isAdmin()) {
            abort(403, 'Hanya admin yang dapat melakukan aksi ini.');
        }
    }
}
