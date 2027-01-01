<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Stable Inertia/API contract for contextual media payloads. */
class ContextualMediaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'title' => $this->resource['title'] ?? null,
            'tmdb_id' => $this->resource['tmdb_id'] ?? null,
            'type' => $this->resource['type'] ?? null,
            'availability' => $this->resource['availability'] ?? [],
            'request' => $this->resource['request'] ?? null,
            'history' => $this->resource['history'] ?? null,
            'actions' => $this->resource['actions'] ?? [],
        ];
    }
}
