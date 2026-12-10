<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Demo;

use Vivace\Cli\Composer\Composer;
use Vivace\Cli\Process\ProcessRunner;
use Vivace\Cli\Vivace;

/**
 * Sets up the demo application of Vivace: a clone of vivace-project/demo, its packages and its data.
 */
final class DemoInstaller
{
    public function __construct(
        private readonly Composer $composer,
        private readonly ProcessRunner $processes,
        private readonly string $phpBinary,
        private readonly string $repository = Vivace::DEMO_REPOSITORY,
    ) {
    }

    /**
     * @param \Closure(string): void $progress
     */
    public function install(string $directory, \Closure $progress): void
    {
        if (file_exists($directory)) {
            throw new \RuntimeException(\sprintf('%s exists already. Choose another directory, or start the demo there with "vivace demo --serve-only %1$s".', $directory));
        }
        if (\PHP_VERSION_ID < 80400) {
            throw new \RuntimeException('The demo needs PHP 8.4 or newer, this is PHP '.\PHP_VERSION.'.');
        }

        $progress('Cloning '.$this->repository);
        $this->check($this->processes->run(['git', 'clone', $this->repository, $directory]), 'git clone');

        $progress('Installing the packages');
        $this->check($this->composer->run(['install', '--no-interaction'], $directory), 'composer install');

        $progress('Loading the demo data');
        $this->check($this->processes->run([$this->phpBinary, 'bin/console', 'app:demo:reset', '--no-interaction'], $directory), 'bin/console app:demo:reset');
    }

    /**
     * Serves the demo until Ctrl+C: with the Symfony CLI if it is installed, else with PHP's built-in web server.
     */
    public function serve(string $directory, int $port): int
    {
        $symfony = $this->processes->find('symfony');
        if (null !== $symfony) {
            return $this->processes->run([$symfony, 'serve', '--port='.$port, '--dir='.$directory], $directory);
        }

        return $this->processes->run([$this->phpBinary, '-S', '127.0.0.1:'.$port, '-t', 'public'], $directory);
    }

    private function check(int $exitCode, string $step): void
    {
        if (0 !== $exitCode) {
            throw new \RuntimeException(\sprintf('"%s" failed; its output above says why.', $step));
        }
    }
}
