<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Requests;

use Xee25\ArtisanRunner\Enums\ArtisanRunnerCommand;
use Xee25\ArtisanRunner\Rules\ExistingMigrationFile;
use Xee25\ArtisanRunner\Rules\ExistingSeederClass;
use Illuminate\Foundation\Http\FormRequest;
use Xee25\ArtisanRunner\ArtisanRunner;
use Xee25\ArtisanRunner\Support\Paths;
use Illuminate\Validation\Rule;

class RunArtisanCommandRequest extends FormRequest
{
    private const MAX_SEEDERS = 20;

    public function authorize(ArtisanRunner $runner): bool
    {
        return $runner->canRun();
    }

    /**
     * Names pasted from elsewhere arrive in several shapes: a migration may carry its .php, a
     * seeder may be the full class name from `db:seed --class="..."`, with quotes, a leading
     * backslash, or as a path. Reduce both to the form the rules expect.
     */
    protected function prepareForValidation(): void
    {
        $migration = $this->input('migration');
        $seeders = $this->input('seeder_classes');

        if (is_string($migration)) {
            $this->merge(['migration' => preg_replace('/\.php$/', '', trim($migration))]);
        }

        if (is_array($seeders)) {
            $this->merge(['seeder_classes' => array_map(fn ($seeder) => is_string($seeder) ? $this->seederName($seeder) : $seeder, $seeders)]);
        }
    }

    private function seederName(string $seeder): string
    {
        $name = str_replace('/', '\\', trim($seeder, " \t\n\r\0\x0B\"'"));
        $name = preg_replace('/\.php$/', '', ltrim($name, '\\'));

        return preg_replace('/^'.preg_quote(Paths::seederNamespace(), '/').'/', '', $name);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'command' => ['required', 'string', Rule::enum(ArtisanRunnerCommand::class)->only(ArtisanRunnerCommand::available())],
            'seeder_classes' => ['required_if:command,seed', 'prohibited_unless:command,seed', 'array', 'list', 'max:'.self::MAX_SEEDERS],
            'seeder_classes.*' => ['string', 'distinct', 'max:160', new ExistingSeederClass()],
            'migration' => ['required_if:command,migrate-one', 'prohibited_unless:command,migrate-one', 'string', new ExistingMigrationFile()],
            'config' => ['required_if:command,config-show', 'prohibited_unless:command,config-show', 'string', Rule::in(ArtisanRunnerCommand::ConfigShow->argumentOptions())],
            'columns' => ['nullable', 'integer', 'between:40,400'],
        ];
    }

    /** Width, in characters, of the output panel the page measured; null runs at the server default. */
    public function columns(): ?int
    {
        $columns = (int) $this->validated('columns');

        // An empty field (the page could not measure) arrives as '' and means "no width".
        return $columns > 0 ? $columns : null;
    }

    public function commandKey(): ArtisanRunnerCommand
    {
        return ArtisanRunnerCommand::from($this->validated('command'));
    }

    /** @return list<string> the seeders to run, in the order they were ticked */
    public function seeders(): array
    {
        return array_values((array) $this->validated('seeder_classes', []));
    }

    /** The seeder classes, migration name or config file, whichever the chosen command takes. */
    public function argument(): ?string
    {
        $field = $this->commandKey()->argumentField();
        $value = $field === null ? null : $this->validated($field);

        return is_array($value) ? implode(ArtisanRunnerCommand::SEEDER_SEPARATOR, $value) : $value;
    }
}
