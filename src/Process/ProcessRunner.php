<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Process;

/**
 * Runs the programs the CLI hands work to (Composer, bin/console, git, the Symfony CLI). Every command goes through
 * this interface, so the tests can record what would run instead of running it.
 */
interface ProcessRunner
{
    /**
     * Runs a program with its output on the terminal, interactive where the terminal allows it.
     *
     * @param list<string>                $command
     * @param array<string, string|false> $environment added to the environment of the CLI; false removes a variable
     *
     * @return int the exit code
     */
    public function run(array $command, ?string $workingDirectory = null, array $environment = []): int;

    /**
     * Runs a program and keeps its output for the caller.
     *
     * @param list<string>                $command
     * @param array<string, string|false> $environment
     */
    public function capture(array $command, ?string $workingDirectory = null, array $environment = []): ProcessResult;

    /**
     * The path of an executable in the PATH, or null.
     */
    public function find(string $name): ?string;
}
