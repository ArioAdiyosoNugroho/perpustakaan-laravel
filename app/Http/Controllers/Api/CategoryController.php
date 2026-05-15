<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\CategoryResource;
use App\Http\Resources\BookResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CategoryController extends ApiController
{
    // GET /api/categories
    public function index(Request $request): JsonResponse
    {
        $categories = Category::withCount('activeBooks')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $this->success(CategoryResource::collection($categories));
    }

    // GET /api/categories/{id}
    public function show(int $id): JsonResponse
    {
        $category = Category::withCount('activeBooks')->find($id);
        if (!$category) return $this->notFound('Kategori tidak ditemukan.');

        return $this->success(new CategoryResource($category));
    }

    // GET /api/categories/{id}/books
    public function books(Request $request, int $id): JsonResponse
    {
        $category = Category::find($id);
        if (!$category) return $this->notFound('Kategori tidak ditemukan.');

        $books = $category->activeBooks()
                          ->with(['author', 'publisher'])
                          ->when($request->get('sort') === 'popular', fn($q) => $q->popular())
                          ->when($request->get('sort') === 'rating', fn($q) => $q->topRated())
                          ->when(!$request->filled('sort'), fn($q) => $q->latest())
                          ->paginate(12);

        return $this->success([
            'category' => new CategoryResource($category),
            'books' => BookResource::collection($books->items()),
            'pagination' => [
                'total'        => $books->total(),
                'current_page' => $books->currentPage(),
                'last_page'    => $books->lastPage(),
            ],
        ]);
    }

    // POST /api/categories (Admin)
    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:100|unique:categories,name',
            'description' => 'nullable|string',
            'icon'        => 'nullable|string|max:50',
            'color'       => 'nullable|string|max:10',
            'sort_order'  => 'nullable|integer|min:0',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $category = Category::create([
            'name'        => $request->name,
            'description' => $request->description,
            'icon'        => $request->icon,
            'color'       => $request->color,
            'sort_order'  => $request->sort_order ?? 0,
        ]);

        return $this->success(new CategoryResource($category), 'Kategori berhasil ditambahkan.', 201);
    }

    // PUT /api/categories/{id} (Admin)
    public function update(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $category = Category::find($id);
        if (!$category) return $this->notFound('Kategori tidak ditemukan.');

        $validator = Validator::make($request->all(), [
            'name'        => 'sometimes|string|max:100|unique:categories,name,' . $id,
            'description' => 'nullable|string',
            'icon'        => 'nullable|string|max:50',
            'color'       => 'nullable|string|max:10',
            'is_active'   => 'boolean',
            'sort_order'  => 'nullable|integer|min:0',
        ]);
        if ($validator->fails()) return $this->validationError($validator->errors());

        $data = $request->only(['name', 'description', 'icon', 'color', 'is_active', 'sort_order']);
        $category->update($data);
        return $this->success(new CategoryResource($category->fresh()), 'Kategori berhasil diperbarui.');
    }

    // DELETE /api/categories/{id} (Admin)
    public function destroy(Request $request, int $id): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $category = Category::find($id);
        if (!$category) return $this->notFound('Kategori tidak ditemukan.');

        if ($category->books()->exists()) {
            return $this->error('Kategori tidak dapat dihapus karena masih memiliki buku.', 409);
        }

        $category->delete();
        return $this->success(null, 'Kategori berhasil dihapus.');
    }
}
