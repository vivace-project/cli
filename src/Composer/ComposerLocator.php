<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Composer;

use Vivace\Cli\Process\ProcessRunner;

/**
 * Finds the Composer to run: the one in the PATH, else a composer.phar the CLI manages in its cache directory and
 * downloads on first use.
 */
final class ComposerLocator
{
    /**
     * @var list<string>|null
     */
    private ?array $command = null;

    public function __construct(
        private readonly ProcessRunner $processes,
        private readonly ComposerInstaller $installer,
        private readonly string $cacheDirectory,
        private readonly string $phpBinary,
    ) {
    }

    /**
     * The command that starts Composer, without its arguments.
     *
     * @return list<string>
     */
    public function command(): array
    {
        if (null !== $this->command) {
            return $this->command;
        }

        $path = $this->processes->find('composer') ?? $this->processes->find('composer.phar') ?? $this->managed();

        // A PHP file (the phar or a script with a php shebang) runs with this PHP and without a memory limit. A
        // wrapper of another kind (composer.bat on Windows) runs as it is; COMPOSER_MEMORY_LIMIT lifts the limit
        // there, Composer reads it on start.
        return $this->command = self::isPhp($path) ? [$this->phpBinary, '-d', 'memory_limit=-1', $path] : [$path];
    }

    public function managedPath(): string
    {
        return $this->cacheDirectory.'/composer.phar';
    }

    private function managed(): string
    {
        $path = $this->managedPath();
        if (!is_file($path)) {
            $this->installer->install($path);
        }

        return $path;
    }

    private static function isPhp(string $path): bool
    {
        if (str_ends_with(strtolower($path), '.phar')) {
            return true;
        }

        $handle = @fopen($path, 'r');
        if (false === $handle) {
            return false;
        }
        $start = (string) fread($handle, 256);
        fclose($handle);

        $firstLine = strtok($start, "\n");

        return str_starts_with($start, '<?php') || (\is_string($firstLine) && str_starts_with($firstLine, '#!') && str_contains($firstLine, 'php'));
    }
}
