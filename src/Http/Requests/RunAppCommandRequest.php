<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Requests;

use Xee25\ArtisanRunner\ArtisanRunner;
use Illuminate\Foundation\Http\FormRequest;

class RunAppCommandRequest extends FormRequest
{
    public function authorize(ArtisanRunner $runner): bool
    {
        return $runner->canRunAppCommands();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'app_command' => ['required', 'string', 'max:255'],
            'arguments' => ['nullable', 'array'],
            'arguments.*' => ['nullable', 'string', 'max:1000'],
            'options' => ['nullable', 'array'],
            'options.*' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function appCommand(): string
    {
        return (string) $this->validated('app_command');
    }

    /**
     * @return array<string, mixed>
     */
    public function commandArguments(): array
    {
        return (array) ($this->validated('arguments') ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function commandOptions(): array
    {
        return (array) ($this->validated('options') ?? []);
    }
}
