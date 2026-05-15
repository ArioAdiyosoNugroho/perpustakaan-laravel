<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\BookLoanResource;
use App\Models\Book;
use App\Models\BookLoan;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BookLoanController extends ApiController
{
    // =============================================
    // GET /api/loans
    // Riwayat pinjam milik user yang login
    // =============================================
    public function index(Request $request): JsonResponse
    {
        $query = BookLoan::with(['book.category', 'book.author'])
                         ->where('user_id', $request->user()->id)
                         ->latest();

        // Filter status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $loans = $query->paginate(10);

        return $this->success([
            'loans' => BookLoanResource::collection($loans->items()),
            'pagination' => [
                'total'        => $loans->total(),
                'current_page' => $loans->currentPage(),
                'last_page'    => $loans->lastPage(),
            ],
        ]);
    }

    // =============================================
    // GET /api/loans/{id}
    // Detail pinjaman
    // =============================================
    public function show(Request $request, int $id): JsonResponse
    {
        $loan = BookLoan::with(['book.category', 'book.author', 'user', 'approvedBy'])
                        ->find($id);

        if (!$loan) return $this->notFound('Data pinjaman tidak ditemukan.');

        // User hanya bisa lihat pinjaman sendiri
        if (!$request->user()->isAdmin() && $loan->user_id !== $request->user()->id) {
            return $this->forbidden();
        }

        return $this->success(new BookLoanResource($loan));
    }

    // =============================================
    // POST /api/loans
    // User pinjam buku
    // =============================================
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'book_id'    => 'required|exists:books,id',
            'user_notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors());
        }

        $user = $request->user();
        $book = Book::active()->find($request->book_id);

        if (! $book) {
            return $this->notFound('Buku tidak ditemukan atau tidak aktif.');
        }

        // Validasi stok
        if ($book->available_stock <= 0) {
            return $this->error('Maaf, stok buku tidak tersedia saat ini.', 409);
        }

        // Cek apakah sudah ada pinjaman aktif untuk buku ini
        if ($user->hasActiveLoansForBook($book->id)) {
            return $this->error('Anda masih memiliki pinjaman aktif untuk buku ini.', 409);
        }

        // Cek maksimal pinjaman aktif (misal maks 3 buku)
        $activeCount = $user->activeLoans()->count();
        if ($activeCount >= 3) {
            return $this->error('Anda telah mencapai batas maksimal peminjaman (3 buku sekaligus).', 409);
        }

        $loanDate = today();
        $dueDate = $loanDate->copy()->addDays($book->loan_duration_days);

        $loan = BookLoan::create([
            'user_id'    => $user->id,
            'book_id'    => $book->id,
            'loan_date'  => $loanDate,
            'due_date'   => $dueDate,
            'status'     => 'pending',
            'user_notes' => $request->user_notes,
        ]);

        $loan->load(['book.category', 'book.author']);
        return $this->success(new BookLoanResource($loan), 'Permintaan peminjaman berhasil diajukan. Menunggu persetujuan admin.', 201);
    }

    // =============================================
    // POST /api/loans/{id}/return
    // User kembalikan buku
    // =============================================
    public function returnBook(Request $request, int $id): JsonResponse
    {
        $loan = BookLoan::with('book')->find($id);

        if (!$loan) return $this->notFound('Data pinjaman tidak ditemukan.');
        if ($loan->user_id !== $request->user()->id) return $this->forbidden();
        if (!in_array($loan->status, ['approved', 'overdue'])) {
            return $this->error('Status pinjaman tidak dapat dikembalikan.', 409);
        }

        DB::transaction(function () use ($loan) {
            $today = today();
            $overdueDays = 0;
            $fineAmount  = 0;

            if ($today > $loan->due_date) {
                $overdueDays = $today->diffInDays($loan->due_date);
                $fineAmount  = $overdueDays * BookLoan::FINE_PER_DAY;
            }

            $loan->update([
                'status'             => 'returned',
                'return_date'        => $today,
                'actual_return_date' => $today,
                'overdue_days'       => $overdueDays,
                'fine_amount'        => $fineAmount,
            ]);

            $loan->book->incrementStock();
        });

        return $this->success(new BookLoanResource($loan->fresh()), 'Buku berhasil dikembalikan.');
    }

    // =============================================
    // POST /api/loans/{id}/cancel
    // User batalkan permintaan pinjam
    // =============================================
    public function cancel(Request $request, int $id): JsonResponse
    {
        $loan = BookLoan::find($id);

        if (!$loan) return $this->notFound('Data pinjaman tidak ditemukan.');
        if ($loan->user_id !== $request->user()->id) return $this->forbidden();
        if ($loan->status !== 'pending') {
            return $this->error('Hanya pinjaman berstatus pending yang bisa dibatalkan.', 409);
        }

        $loan->update(['status' => 'cancelled']);
        return $this->success(null, 'Permintaan peminjaman dibatalkan.');
    }

    // ==================================================================
    // ADMIN ENDPOINTS
    // ==================================================================

    // =============================================
    // GET /api/admin/loans
    // Admin: lihat semua pinjaman
    // =============================================
    public function adminIndex(Request $request): JsonResponse
    {
        $this->checkAdmin($request);

        $query = BookLoan::with(['book.category', 'book.author', 'user', 'approvedBy'])
                         ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('book_id')) {
            $query->where('book_id', $request->book_id);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('loan_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('loan_date', '<=', $request->date_to);
        }

        $loans = $query->paginate(15);

        return $this->success([
            'loans' => BookLoanResource::collection($loans->items()),
            'summary' => [
                'total_pending'  => BookLoan::pending()->count(),
                'total_active'   => BookLoan::active()->count(),
                'total_overdue'  => BookLoan::overdue()->count(),
            ],
            'pagination' => [
                'total'        => $loans->total(),
                'current_page' => $loans->currentPage(),
                'last_page'    => $loans->lastPage(),
            ],
        ]);
    }

    // =============================================
    // POST /api/admin/loans/{id}/approve
    // Admin: setujui pinjaman
    // =============================================
    public function approve(Request $request, int $id): JsonResponse
    {
        $this->checkAdmin($request);

        $loan = BookLoan::with('book')->find($id);
        if (!$loan) return $this->notFound('Data pinjaman tidak ditemukan.');
        if ($loan->status !== 'pending') {
            return $this->error('Hanya pinjaman berstatus pending yang dapat disetujui.', 409);
        }

        // Cek stok buku
        if ($loan->book->available_stock <= 0) {
            return $this->error('Stok buku tidak tersedia.', 409);
        }

        DB::transaction(function () use ($loan, $request) {
            $loan->book->decrementStock();
            $loan->update([
                'status'      => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'admin_notes' => $request->admin_notes,
            ]);
            Notification::loanApproved($loan);
        });

        return $this->success(new BookLoanResource($loan->fresh()), 'Pinjaman berhasil disetujui.');
    }

    // =============================================
    // POST /api/admin/loans/{id}/reject
    // Admin: tolak pinjaman
    // =============================================
    public function reject(Request $request, int $id): JsonResponse
    {
        $this->checkAdmin($request);

        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $loan = BookLoan::find($id);
        if (!$loan) return $this->notFound('Data pinjaman tidak ditemukan.');
        if ($loan->status !== 'pending') {
            return $this->error('Hanya pinjaman berstatus pending yang dapat ditolak.', 409);
        }

        $loan->update([
            'status'      => 'rejected',
            'admin_notes' => $request->reason,
            'rejected_at' => now(),
        ]);
        Notification::loanRejected($loan, $request->reason);

        return $this->success(null, 'Pinjaman berhasil ditolak.');
    }

    // =============================================
    // POST /api/admin/loans/check-overdue
    // Admin: cek & update semua pinjaman terlambat
    // =============================================
    public function checkOverdue(Request $request): JsonResponse
    {
        $this->checkAdmin($request);

        $overdueLoans = BookLoan::where('status', 'approved')
                                ->where('due_date', '<', today())
                                ->with('book')
                                ->get();

        $count = 0;
        foreach ($overdueLoans as $loan) {
            $loan->checkAndUpdateOverdue();
            Notification::loanOverdue($loan);
            $count++;
        }

        return $this->success(
            ['updated_count' => $count],
            "{$count} pinjaman berhasil diperbarui statusnya menjadi terlambat."
        );
    }

    // =============================================
    // Helper
    // =============================================

    private function checkAdmin(Request $request): void
    {
        if (!$request->user()?->isAdmin()) {
            abort(403, 'Hanya admin yang dapat melakukan aksi ini.');
        }
    }
}
