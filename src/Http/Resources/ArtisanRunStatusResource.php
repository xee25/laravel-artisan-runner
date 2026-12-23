<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{id: int, status: string, completed: bool, exit_code: ?int, steps?: list<array{position: int, seeder_class: string, status: string, exit_code: ?int, duration_ms: int}>} $resource
 */
class ArtisanRunStatusResource extends JsonResource
{
    /**
     * @return array{id: int, status: string, completed: bool, exit_code: ?int, steps: array<int, mixed>}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'status' => $this->resource['status'],
            'completed' => $this->resource['completed'],
            'exit_code' => $this->resource['exit_code'],
            'steps' => ArtisanRunStepResource::collection($this->resource['steps'] ?? [])->resolve(),
        ];
    }
}
