<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Requests;

use Xee25\ArtisanRunner\ArtisanRunner;
use Illuminate\Foundation\Http\FormRequest;

class ShowArtisanRunnerRequest extends FormRequest
{
    public function authorize(ArtisanRunner $runner): bool
    {
        return $runner->canRun();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'run' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function runId(): ?int
    {
        $run = $this->validated('run');

        return $run === null ? null : (int) $run;
    }
}
