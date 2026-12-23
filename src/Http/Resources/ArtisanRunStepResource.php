<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{position: int, seeder_class: string, status: string, exit_code: ?int, duration_ms: int} $resource
 */
class ArtisanRunStepResource extends JsonResource
{
    /**
     * @return array{position: int, seeder_class: string, status: string, exit_code: ?int, duration_ms: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'position' => $this->resource['position'],
            'seeder_class' => $this->resource['seeder_class'],
            'status' => $this->resource['status'],
            'exit_code' => $this->resource['exit_code'],
            'duration_ms' => $this->resource['duration_ms'],
        ];
    }
}
