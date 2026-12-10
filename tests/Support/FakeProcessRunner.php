<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Support;

use Vivace\Cli\Process\ProcessResult;
use Vivace\Cli\Process\ProcessRunner;
use Vivace\Cli\Process\SymfonyProcessRunner;

/**
 * Records the programs the CLI would run. A handler can answer a call (or act, for example create the files a
 * "composer create-project" would); git runs for real, it needs no network and is fast.
 *
 * @phpstan-type Call array{command: list<string>, directory: ?string, environment: array<string, string|false>, captured: bool}
 */
final class FakeProcessRunner implements ProcessRunner
{
    /**
     * @var list<Call>
     */
    public array $calls = [];

    /**
     * @var array<string, string>
     */
    public array $executables = ['composer' => 'composer'];

    /**
     * @var list<\Closure(list<string>, ?string, array<string, string|false>): ?ProcessResult>
     */
    private array $handlers = [];

    /**
     * @param \Closure(list<string>, ?string, array<string, string|false>): ?ProcessResult $handler
     */
    public function on(\Closure $handler): self
    {
        $this->handlers[] = $handler;

        return $this;
    }

    public function run(array $command, ?string $workingDirectory = null, array $environment = []): int
    {
        $this->calls[] = ['command' => $command, 'directory' => $workingDirectory, 'environment' => $environment, 'captured' => false];

        return $this->answer($command, $workingDirectory, $environment)->exitCode;
    }

    public function capture(array $command, ?string $workingDirectory = null, array $environment = []): ProcessResult
    {
        $this->calls[] = ['command' => $command, 'directory' => $workingDirectory, 'environment' => $environment, 'captured' => true];

        return $this->answer($command, $workingDirectory, $environment);
    }

    public function find(string $name): ?string
    {
        return $this->executables[$name] ?? null;
    }

    /**
     * The commands that ran, each joined to a string.
     *
     * @return list<string>
     */
    public function commands(): array
    {
        return array_map(static fn (array $call): string => implode(' ', $call['command']), $this->calls);
    }

    /**
     * @return list<Call>
     */
    public function callsOf(string $program): array
    {
        return array_values(array_filter($this->calls, static fn (array $call): bool => $call['command'][0] === $program));
    }

    /**
     * @param list<string>                $command
     * @param array<string, string|false> $environment
     */
    private function answer(array $command, ?string $workingDirectory, array $environment): ProcessResult
    {
        foreach ($this->handlers as $handler) {
            $result = $handler($command, $workingDirectory, $environment);
            if (null !== $result) {
                return $result;
            }
        }
        if ('git' === $command[0]) {
            return (new SymfonyProcessRunner())->capture($command, $workingDirectory, $environment);
        }

        return new ProcessResult(0);
    }
}
