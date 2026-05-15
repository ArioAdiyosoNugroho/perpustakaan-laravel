<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\BookResource;
use App\Http\Resources\UserResource;
use App\Models\BookLoan;
use App\Models\ReadingHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRule;

class ProfileController extends ApiController
{
    // GET /api/profile
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        // Statistik lengkap user
        $stats = [
            'total_loans'     => $user->loans()->count(),
            'active_loans'    => $user->activeLoans()->count(),
            'returned_loans'  => $user->loans()->where('status', 'returned')->count(),
            'overdue_loans'   => $user->loans()->where('status', 'overdue')->count(),
            'total_bookmarks' => $user->bookmarks()->count(),
            'total_reviews'   => $user->reviews()->count(),
            'books_read'      => ReadingHistory::where('user_id', $user->id)->where('is_completed', true)->count(),
            'total_fines'     => $user->loans()->sum('fine_amount'),
            'unpaid_fines'    => $user->loans()->where('fine_paid', false)->sum('fine_amount'),
        ];

        return $this->success([
            'user'  => new UserResource($user),
            'stats' => $stats,
        ]);
    }

    // PUT /api/profile
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'name'    => 'sometimes|string|max:255',
            'phone'   => 'nullable|string|max:20',
            'address' => 'nullable|string',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $user->update($request->only(['name', 'phone', 'address']));

        return $this->success(new UserResource($user->fresh()), 'Profil berhasil diperbarui.');
    }

    // POST /api/profile/avatar
    public function uploadAvatar(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'avatar' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $user = $request->user();

        // Hapus avatar lama jika bukan dari Google
        if ($user->avatar && !str_starts_with($user->avatar, 'http')) {
            Storage::disk('public')->delete($user->avatar);
        }

        $path = $request->file('avatar')->store('avatars', 'public');
        $user->update(['avatar' => $path]);

        return $this->success([
            'avatar_url' => $user->fresh()->avatar_url,
        ], 'Avatar berhasil diperbarui.');
    }

    // POST /api/profile/change-password
    public function changePassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password'         => ['required', 'confirmed', PasswordRule::min(8)],
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return $this->error('Password saat ini tidak sesuai.', 422);
        }

        $user->update(['password' => Hash::make($request->password)]);

        // Revoke semua token kecuali yang aktif
        $currentToken = $request->user()->currentAccessToken();

        if ($currentToken) {
            $user->tokens()->where('id', '!=', $currentToken->id)->delete();
        } else {
            $user->tokens()->delete();
        }

        return $this->success(null, 'Password berhasil diubah.');
    }

    // GET /api/profile/loans
    // Riwayat pinjam milik user
    public function loanHistory(Request $request): JsonResponse
    {
        $user = $request->user();

        $loans = $user->loans()
                      ->with('book:id,title,cover_image,slug')
                      ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
                      ->latest()
                      ->paginate(10);

        return $this->success([
            'loans' => $loans->getCollection()->map(fn($l) => [
                'id'           => $l->id,
                'loan_code'    => $l->loan_code,
                'status'       => $l->status,
                'status_label' => $l->status_label,
                'loan_date'    => $l->loan_date?->format('d M Y'),
                'due_date'     => $l->due_date?->format('d M Y'),
                'return_date'  => $l->actual_return_date?->format('d M Y'),
                'overdue_days' => $l->overdue_days,
                'fine_amount'  => $l->fine_amount,
                'fine_paid'    => $l->fine_paid,
                'is_overdue'   => $l->is_overdue,
                'book' => [
                    'id'        => $l->book->id,
                    'title'     => $l->book->title,
                    'cover_url' => $l->book->cover_url,
                ],
            ]),
            'pagination' => [
                'total'        => $loans->total(),
                'current_page' => $loans->currentPage(),
                'last_page'    => $loans->lastPage(),
            ],
        ]);
    }

    // GET /api/profile/bookmarks
    public function bookmarks(Request $request): JsonResponse
    {
        $bookmarks = $request->user()
                             ->bookmarks()
                             ->with('book:id,title,cover_image,slug,rating_avg,available_stock')
                             ->latest()
                             ->paginate(12);

        $books = $bookmarks->getCollection()->map(fn($b) => $b->book)->filter();

        return $this->success([
            'books' => BookResource::collection($books),
            'pagination' => [
                'total'        => $bookmarks->total(),
                'current_page' => $bookmarks->currentPage(),
                'last_page'    => $bookmarks->lastPage(),
            ],
        ]);
    }

    // GET /api/profile/reading-history
    public function readingHistory(Request $request): JsonResponse
    {
        $histories = ReadingHistory::with('book:id,title,cover_image,slug,ebook_type')
                                   ->where('user_id', $request->user()->id)
                                   ->orderBy('last_read_at', 'desc')
                                   ->paginate(10);

        return $this->success([
            'histories' => $histories->getCollection()->map(fn($h) => [
                'book' => [
                    'id'        => $h->book->id,
                    'title'     => $h->book->title,
                    'cover_url' => $h->book->cover_url,
                ],
                'progress_percent' => $h->progress_percent,
                'current_page'     => $h->current_page,
                'total_pages'      => $h->total_pages,
                'is_completed'     => $h->is_completed,
                'last_read_at'     => $h->last_read_at?->diffForHumans(),
            ]),
            'pagination' => [
                'total'        => $histories->total(),
                'current_page' => $histories->currentPage(),
                'last_page'    => $histories->lastPage(),
            ],
        ]);
    }

    // DELETE /api/profile/account
    // Hapus akun sendiri
    public function deleteAccount(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $user = $request->user();

        if (!Hash::check($request->password, $user->password)) {
            return $this->error('Password tidak sesuai.', 422);
        }

        if ($user->activeLoans()->exists()) {
            return $this->error('Akun tidak dapat dihapus karena masih ada buku yang dipinjam.', 409);
        }

        $user->tokens()->delete();
        if ($user->avatar && !str_starts_with($user->avatar, 'http')) {
            Storage::disk('public')->delete($user->avatar);
        }
        $user->delete();

        return $this->success(null, 'Akun berhasil dihapus.');
    }
}
