<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'title'      => $this->title,
            'message'    => $this->message,
            'type'       => $this->type,
            'data'       => $this->data,
            'action_url' => $this->action_url,
            'is_read'    => (bool) $this->is_read,
            'read_at'    => $this->read_at?->format('d M Y H:i'),
            'created_at' => $this->created_at?->diffForHumans(),
        ];
    }
}
