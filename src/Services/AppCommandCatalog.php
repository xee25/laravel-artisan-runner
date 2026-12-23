<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Services;

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

// The artisan commands defined in this application's own code, offered to holders of artisan_runner_custom.
class AppCommandCatalog
{
    public function __construct(
        private readonly ConsoleKernel $artisan,
        private readonly ?string $appPath = null,
    ) {
    }

    /**
     * @return list<array{name: string, description: string, arguments: list<array{name: string, required: bool, description: string}>, options: list<array{name: string, value: bool, description: string}>}>
     */
    public function all(): array
    {
        $catalog = [];

        foreach ($this->commands() as $name => $command) {
            $definition = $command->getNativeDefinition();

            $catalog[] = [
                'name' => $name,
                'description' => $command->getDescription(),
                'arguments' => array_values(array_map(fn (InputArgument $argument): array => [
                    'name' => $argument->getName(),
                    'required' => $argument->isRequired(),
                    'description' => $argument->getDescription(),
                ], $definition->getArguments())),
                'options' => array_values(array_map(fn (InputOption $option): array => [
                    'name' => $option->getName(),
                    'value' => $option->acceptValue(),
                    'description' => $option->getDescription(),
                ], $definition->getOptions())),
            ];
        }

        return $catalog;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $options
     *
     * @throws ValidationException
     */
    public function commandLine(string $name, array $arguments, array $options): string
    {
        $command = $this->commands()[$name] ?? throw ValidationException::withMessages([
            'app_command' => 'Choose a command from the list.',
        ]);

        $definition = $command->getNativeDefinition();
        $parameters = $this->argumentParameters($definition->getArguments(), $arguments)
            + $this->optionParameters($definition->getOptions(), $options);

        return trim($name . ' ' . (new ArrayInput($parameters)));
    }

    /**
     * @param array<string, InputArgument> $definitions
     * @param array<string, mixed> $values
     * @return array<string, string|list<string>>
     */
    private function argumentParameters(array $definitions, array $values): array
    {
        $this->rejectUnknown(array_keys($values), array_keys($definitions), 'arguments');
        $parameters = [];

        foreach ($definitions as $name => $argument) {
            $value = trim((string) ($values[$name] ?? ''));

            if ($value === '') {
                if ($argument->isRequired()) {
                    throw ValidationException::withMessages(["arguments.{$name}" => "The {$name} argument is required."]);
                }

                continue;
            }

            $parameters[$name] = $argument->isArray() ? preg_split('/\s+/', $value) : $value;
        }

        return $parameters;
    }

    /**
     * @param array<string, InputOption> $definitions
     * @param array<string, mixed> $values
     * @return array<string, string|list<string>|null>
     */
    private function optionParameters(array $definitions, array $values): array
    {
        $this->rejectUnknown(array_keys($values), array_keys($definitions), 'options');
        $parameters = [];

        foreach ($definitions as $name => $option) {
            $value = trim((string) ($values[$name] ?? ''));

            if ($value === '' || (! $option->acceptValue() && ! in_array($value, ['1', 'on', 'true'], true))) {
                continue;
            }

            $parameters['--' . $name] = match (true) {
                ! $option->acceptValue() => null,
                $option->isArray() => preg_split('/\s+/', $value),
                default => $value,
            };
        }

        return $parameters;
    }

    /**
     * @param list<int|string> $given
     * @param list<string> $known
     */
    private function rejectUnknown(array $given, array $known, string $field): void
    {
        $unknown = array_diff(array_map('strval', $given), $known);

        if ($unknown !== []) {
            throw ValidationException::withMessages([$field => 'Unknown ' . $field . ': ' . implode(', ', $unknown) . '.']);
        }
    }

    /**
     * @return array<string, Command>
     */
    private function commands(): array
    {
        $root = rtrim(str_replace('\\', '/', $this->appPath ?? app_path()), '/') . '/';
        $excluded = (array) config('artisan-runner.excluded_app_commands', []);
        $commands = [];

        foreach ($this->artisan->all() as $name => $command) {
            $file = (new ReflectionClass($command))->getFileName();

            if ($file !== false && str_starts_with(str_replace('\\', '/', $file), $root) && ! in_array($name, $excluded, true)) {
                $commands[$name] = $command;
            }
        }

        ksort($commands);

        return $commands;
    }
}
