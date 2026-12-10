<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Composer;

use Vivace\Cli\Process\ProcessResult;
use Vivace\Cli\Process\ProcessRunner;

/**
 * Runs Composer without a memory limit: resolving the dependencies of a large application needs more than the
 * default limit of PHP.
 */
final class Composer
{
    public const ENVIRONMENT = ['COMPOSER_MEMORY_LIMIT' => '-1'];

    public function __construct(
        private readonly ProcessRunner $processes,
        private readonly ComposerLocator $locator,
    ) {
    }

    /**
     * @param list<string>                $arguments
     * @param array<string, string|false> $environment
     */
    public function run(array $arguments, string $workingDirectory, array $environment = []): int
    {
        return $this->processes->run([...$this->locator->command(), ...$arguments], $workingDirectory, $environment + self::ENVIRONMENT);
    }

    /**
     * @param list<string>                $arguments
     * @param array<string, string|false> $environment
     */
    public function capture(array $arguments, string $workingDirectory, array $environment = []): ProcessResult
    {
        return $this->processes->capture([...$this->locator->command(), ...$arguments], $workingDirectory, $environment + self::ENVIRONMENT);
    }
}
