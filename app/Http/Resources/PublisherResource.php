<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublisherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'address'     => $this->address,
            'phone'       => $this->phone,
            'email'       => $this->email,
            'website'     => $this->website,
            'logo_url'    => $this->logo_url,
            'city'        => $this->city,
            'books_count' => $this->books_count ?? 0,
            'created_at'  => $this->created_at?->format('d M Y'),
        ];
    }
}
