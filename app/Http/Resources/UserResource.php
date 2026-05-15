<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'email'           => $this->email,
            'role'            => $this->role,
            'avatar_url'      => $this->avatar_url,
            'phone'           => $this->phone,
            'address'         => $this->address,
            'email_verified'  => !is_null($this->email_verified_at),
            'is_active'       => $this->is_active,
            'has_google'      => !is_null($this->google_id),
            'last_login_at'   => $this->last_login_at?->diffForHumans(),
            'member_since'    => $this->created_at?->format('d M Y'),

            // Statistik dasar (jika relasi dimuat)
            'active_loans_count'  => $this->when(
                $this->relationLoaded('activeLoans'),
                fn() => $this->activeLoans->count()
            ),
            'unread_notifications' => $this->when(
                $this->relationLoaded('unreadNotifications'),
                fn() => $this->unreadNotifications->count()
            ),
        ];
    }
}
