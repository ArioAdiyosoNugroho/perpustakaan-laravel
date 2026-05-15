<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\PublisherResource;
use App\Http\Resources\BookResource;
use App\Models\Publisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PublisherController extends ApiController
{
    // GET /api/publishers
    public function index(Request $request): JsonResponse
    {
        $publishers = Publisher::withCount('books')
                               ->when($request->filled('q'), fn($q) =>
                                   $q->where('name', 'like', '%' . $request->q . '%')
                               )
                               ->orderBy('name')
                               ->paginate(20);

        return $this->success([
            'publishers' => PublisherResource::collection($publishers->getCollection()),
            'pagination' => [
                'total'        => $publishers->total(),
                'current_page' => $publishers->currentPage(),
                'last_page'    => $publishers->lastPage(),
            ],
        ]);
    }

    // GET /api/publishers/{id}
    public function show(int $id): JsonResponse
    {
        $publisher = Publisher::withCount('books')->find($id);
        if (!$publisher) return $this->notFound('Penerbit tidak ditemukan.');

        return $this->success(new PublisherResource($publisher));
    }

    // GET /api/publishers/{id}/books
    public function books(int $id): JsonResponse
    {
        $publisher = Publisher::find($id);
        if (!$publisher) return $this->notFound('Penerbit tidak ditemukan.');

        $books = $publisher->books()
                           ->with(['category', 'author'])
                           ->where('is_active', true)
                           ->latest()
                           ->paginate(12);

        return $this->success([
            'publisher'  => ['id' => $publisher->id, 'name' => $publisher->name],
            'books'      => BookResource::collection($books->items()),
            'pagination' => [
                'total'        => $books->total(),
                'current_page' => $books->currentPage(),
                'last_page'    => $books->lastPage(),
            ],
        ]);
    }

    // POST /api/publishers (Admin)
    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $validator = Validator::make($request->all(), [
            'name'    => 'required|string|max:150|unique:publishers,name',
            'address' => 'nullable|string',
            'phone'   => 'nullable|string|max:20',
            'email'   => 'nullable|email',
            'website' => 'nullable|url',
            'city'    => 'nullable|string|max:100',
            'logo'    => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $data = $request->only(['name', 'address', 'phone', 'email', 'website', 'city']);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('publishers', 'public');
        }

        $publisher = Publisher::create($data);
        return $this->success(new PublisherResource($publisher), 'Penerbit berhasil ditambahkan.', 201);
    }

    // PUT /api/publishers/{id} (Admin)
    public function update(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $publisher = Publisher::find($id);
        if (!$publisher) return $this->notFound('Penerbit tidak ditemukan.');

        $validator = Validator::make($request->all(), [
            'name'    => 'sometimes|string|max:150|unique:publishers,name,' . $id,
            'address' => 'nullable|string',
            'phone'   => 'nullable|string|max:20',
            'email'   => 'nullable|email',
            'website' => 'nullable|url',
            'city'    => 'nullable|string|max:100',
            'logo'    => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $data = $request->only(['name', 'address', 'phone', 'email', 'website', 'city']);

        if ($request->hasFile('logo')) {
            if ($publisher->logo) Storage::disk('public')->delete($publisher->logo);
            $data['logo'] = $request->file('logo')->store('publishers', 'public');
        }

        $publisher->update($data);
        return $this->success(new PublisherResource($publisher->fresh()), 'Penerbit berhasil diperbarui.');
    }

    // DELETE /api/publishers/{id} (Admin)
    public function destroy(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $publisher = Publisher::find($id);
        if (!$publisher) return $this->notFound('Penerbit tidak ditemukan.');

        if ($publisher->books()->exists()) {
            return $this->error('Penerbit tidak dapat dihapus karena masih memiliki buku.', 409);
        }

        if ($publisher->logo) Storage::disk('public')->delete($publisher->logo);
        $publisher->delete();
        return $this->success(null, 'Penerbit berhasil dihapus.');
    }
}
