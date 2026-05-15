<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'description' => $this->description,
            'icon'        => $this->icon,
            'color'       => $this->color ?? '#6366f1',
            'is_active'   => (bool) $this->is_active,
            'sort_order'  => $this->sort_order,
            'books_count' => $this->active_books_count ?? $this->books_count ?? 0,
            'created_at'  => $this->created_at?->format('d M Y'),
        ];
    }
}
