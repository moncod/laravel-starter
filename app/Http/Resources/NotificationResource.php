<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'type' => $this->resource->data['type'] ?? 'general',
            'title' => $this->resource->data['title'] ?? '',
            'body' => $this->resource->data['body'] ?? '',
            'data' => $this->resource->data['data'] ?? (object) [],
            'is_read' => $this->resource->read_at !== null,
            'read_at' => $this->resource->read_at?->toISOString(),
            'created_at' => $this->resource->created_at?->toISOString(),
        ];
    }
}
