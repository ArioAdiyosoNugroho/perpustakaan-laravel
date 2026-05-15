<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AdminUserController extends ApiController
{
    // GET /api/admin/users
    public function index(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $query = User::withCount(['loans', 'activeLoans'])
                     ->when($request->filled('q'), function ($q) use ($request) {
                         $q->where(function ($subQuery) use ($request) {
                             $subQuery->where('name', 'like', '%' . $request->q . '%')
                                      ->orWhere('email', 'like', '%' . $request->q . '%');
                         });
                     })
                     ->when($request->filled('role'), fn($q) => $q->where('role', $request->role))
                     ->when($request->filled('is_active'), fn($q) => $q->where('is_active', $request->boolean('is_active')))
                     ->latest();

        $users = $query->paginate(15);

        return $this->success([
            'users' => $users->getCollection()->map(fn($u) => [
                'id'           => $u->id,
                'name'         => $u->name,
                'email'        => $u->email,
                'role'         => $u->role,
                'avatar_url'   => $u->avatar_url,
                'is_active'    => $u->is_active,
                'phone'        => $u->phone,
                'total_loans'  => $u->loans_count,
                'active_loans' => $u->active_loans_count,
                'created_at'   => $u->created_at->format('d M Y'),
                'last_login_at'=> $u->last_login_at?->diffForHumans(),
            ]),
            'pagination' => [
                'total'        => $users->total(),
                'current_page' => $users->currentPage(),
                'last_page'    => $users->lastPage(),
            ],
        ]);
    }

    // GET /api/admin/users/{id}
    public function show(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $user = User::withCount(['loans', 'bookmarks', 'reviews'])->find($id);
        if (!$user) return $this->notFound('User tidak ditemukan.');

        return $this->success([
            'user'  => new UserResource($user),
            'stats' => [
                'total_loans'     => $user->loans_count,
                'active_loans'    => $user->activeLoans()->count(),
                'total_bookmarks' => $user->bookmarks_count,
                'total_reviews'   => $user->reviews_count,
                'total_fines'     => $user->loans()->sum('fine_amount'),
                'unpaid_fines'    => $user->loans()->where('fine_paid', false)->sum('fine_amount'),
            ],
        ]);
    }

    // POST /api/admin/users
    // Admin buat akun baru (termasuk admin baru)
    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $validator = Validator::make($request->all(), [
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'password' => ['required', PasswordRule::min(8)],
            'role'     => 'required|in:user,admin',
            'phone'    => 'nullable|string|max:20',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $user = User::create([
            'name'              => $request->name,
            'email'             => $request->email,
            'password'          => Hash::make($request->password),
            'role'              => $request->role,
            'phone'             => $request->phone,
            'email_verified_at' => now(),
        ]);

        return $this->success(new UserResource($user), 'User berhasil dibuat.', 201);
    }

    // PUT /api/admin/users/{id}
    public function update(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $user = User::find($id);
        if (!$user) return $this->notFound('User tidak ditemukan.');

        $validator = Validator::make($request->all(), [
            'name'      => 'sometimes|string|max:255',
            'email'     => 'sometimes|email|unique:users,email,' . $id,
            'role'      => 'sometimes|in:user,admin',
            'is_active' => 'sometimes|boolean',
            'phone'     => 'nullable|string|max:20',
            'address'   => 'nullable|string',
            'password'  => ['sometimes', PasswordRule::min(8)],
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $data = $request->only(['name', 'email', 'role', 'is_active', 'phone', 'address']);
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        // Jika dinonaktifkan, logout semua sesi
        if ($request->has('is_active') && !$request->boolean('is_active')) {
            $user->tokens()->delete();
        }

        return $this->success(new UserResource($user->fresh()), 'User berhasil diperbarui.');
    }

    // POST /api/admin/users/{id}/toggle-active
    // Toggle aktif/nonaktif user
    public function toggleActive(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $user = User::find($id);
        if (!$user) return $this->notFound('User tidak ditemukan.');

        if ($user->id === $request->user()->id) {
            return $this->error('Anda tidak dapat menonaktifkan akun sendiri.', 409);
        }

        $user->update(['is_active' => !$user->is_active]);

        if (!$user->is_active) {
            $user->tokens()->delete();
        }

        $status = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';
        return $this->success(['is_active' => $user->is_active], "User berhasil {$status}.");
    }

    // DELETE /api/admin/users/{id}
    public function destroy(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $user = User::find($id);
        if (!$user) return $this->notFound('User tidak ditemukan.');
        if ($user->id === $request->user()->id) {
            return $this->error('Anda tidak dapat menghapus akun sendiri.', 409);
        }
        if ($user->activeLoans()->exists()) {
            return $this->error('User masih memiliki pinjaman aktif.', 409);
        }

        $user->tokens()->delete();
        $user->delete();
        return $this->success(null, 'User berhasil dihapus.');
    }
}
