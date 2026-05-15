<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'bio'         => $this->bio,
            'photo_url'   => $this->photo_url,
            'nationality' => $this->nationality,
            'email'       => $this->email,
            'website'     => $this->website,
            'books_count' => $this->books_count ?? 0,
            'created_at'  => $this->created_at?->format('d M Y'),
        ];
    }
}
