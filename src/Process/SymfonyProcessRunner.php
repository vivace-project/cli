<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Process;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class SymfonyProcessRunner implements ProcessRunner
{
    public function run(array $command, ?string $workingDirectory = null, array $environment = []): int
    {
        $process = new Process($command, $workingDirectory, $environment, null, null);

        // On a terminal, the program gets it as it is: Composer asks questions, shows its progress and its colors.
        // Without one (a pipe, CI), its output is passed on as it comes.
        if (\defined('STDOUT') && \defined('STDIN') && stream_isatty(\STDOUT) && stream_isatty(\STDIN) && Process::isTtySupported()) {
            $process->setTty(true);

            return $process->run();
        }

        return $process->run(static function (string $type, string $buffer): void {
            fwrite(Process::ERR === $type ? \STDERR : \STDOUT, $buffer);
        });
    }

    public function capture(array $command, ?string $workingDirectory = null, array $environment = []): ProcessResult
    {
        $process = new Process($command, $workingDirectory, $environment, null, null);
        $process->run();

        return new ProcessResult($process->getExitCode() ?? 1, $process->getOutput(), $process->getErrorOutput());
    }

    public function find(string $name): ?string
    {
        return (new ExecutableFinder())->find($name);
    }
}
