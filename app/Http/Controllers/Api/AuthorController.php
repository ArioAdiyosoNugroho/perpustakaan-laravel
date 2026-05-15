<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\AuthorResource;
use App\Http\Resources\BookResource;
use App\Models\Author;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class AuthorController extends ApiController
{
    // GET /api/authors
    public function index(Request $request): JsonResponse
    {
        $authors = Author::withCount('books')
                         ->when($request->filled('q'), fn($q) =>
                             $q->where('name', 'like', '%' . $request->q . '%')
                         )
                         ->orderBy('name')
                         ->paginate(20);

        return $this->success([
            'authors' => AuthorResource::collection($authors->getCollection()),
            'pagination' => [
                'total'        => $authors->total(),
                'current_page' => $authors->currentPage(),
                'last_page'    => $authors->lastPage(),
            ],
        ]);
    }

    // GET /api/authors/{id}
    public function show(int $id): JsonResponse
    {
        $author = Author::withCount('books')->find($id);
        if (!$author) return $this->notFound('Penulis tidak ditemukan.');

        return $this->success(new AuthorResource($author));
    }

    // GET /api/authors/{id}/books
    public function books(Request $request, int $id): JsonResponse
    {
        $author = Author::find($id);
        if (!$author) return $this->notFound('Penulis tidak ditemukan.');

        $books = $author->books()
                        ->with(['category', 'publisher'])
                        ->where('is_active', true)
                        ->latest()
                        ->paginate(12);

        return $this->success([
            'author' => [
                'id'   => $author->id,
                'name' => $author->name,
            ],
            'books'      => BookResource::collection($books->items()),
            'pagination' => [
                'total'        => $books->total(),
                'current_page' => $books->currentPage(),
                'last_page'    => $books->lastPage(),
            ],
        ]);
    }

    // POST /api/authors (Admin)
    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:150',
            'bio'         => 'nullable|string',
            'nationality' => 'nullable|string|max:100',
            'email'       => 'nullable|email',
            'website'     => 'nullable|url',
            'photo'       => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $data = $request->only(['name', 'bio', 'nationality', 'email', 'website']);

        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('authors', 'public');
        }

        $author = Author::create($data);
        return $this->success(new AuthorResource($author), 'Penulis berhasil ditambahkan.', 201);
    }

    // PUT /api/authors/{id} (Admin)
    public function update(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $author = Author::find($id);
        if (!$author) return $this->notFound('Penulis tidak ditemukan.');

        $validator = Validator::make($request->all(), [
            'name'        => 'sometimes|string|max:150',
            'bio'         => 'nullable|string',
            'nationality' => 'nullable|string|max:100',
            'email'       => 'nullable|email',
            'website'     => 'nullable|url',
            'photo'       => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $data = $request->only(['name', 'bio', 'nationality', 'email', 'website']);

        if ($request->hasFile('photo')) {
            if ($author->photo) Storage::disk('public')->delete($author->photo);
            $data['photo'] = $request->file('photo')->store('authors', 'public');
        }

        $author->update($data);
        return $this->success(new AuthorResource($author->fresh()), 'Penulis berhasil diperbarui.');
    }

    // DELETE /api/authors/{id} (Admin)
    public function destroy(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $author = Author::find($id);
        if (!$author) return $this->notFound('Penulis tidak ditemukan.');

        if ($author->books()->exists()) {
            return $this->error('Penulis tidak dapat dihapus karena masih memiliki buku.', 409);
        }

        if ($author->photo) Storage::disk('public')->delete($author->photo);
        $author->delete();
        return $this->success(null, 'Penulis berhasil dihapus.');
    }
}
