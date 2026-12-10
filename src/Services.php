<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli;

use Vivace\Cli\Composer\Composer;
use Vivace\Cli\Composer\ComposerInstaller;
use Vivace\Cli\Composer\ComposerLocator;
use Vivace\Cli\Config\Environment;
use Vivace\Cli\Config\Settings;
use Vivace\Cli\Http\HttpClient;
use Vivace\Cli\Http\StreamHttpClient;
use Vivace\Cli\Link\AfterSwitch;
use Vivace\Cli\Link\GitExclude;
use Vivace\Cli\Link\Linker;
use Vivace\Cli\Link\LinkStatus;
use Vivace\Cli\Link\ServerRestarter;
use Vivace\Cli\Link\WorkspaceResolver;
use Vivace\Cli\Process\ProcessRunner;
use Vivace\Cli\Process\SymfonyProcessRunner;
use Vivace\Cli\Project\ProjectLocator;

/**
 * The few things the commands share, created once per run: the outside world (working directory, environment,
 * processes, HTTP) is passed in, so the tests replace it.
 */
final class Services
{
    private ?Composer $composer = null;

    public function __construct(
        public readonly string $workingDirectory,
        public readonly Environment $environment,
        public readonly ProcessRunner $processes,
        public readonly HttpClient $http,
        public readonly string $phpBinary,
        public readonly string $version,
        public readonly ?string $pharPath = null,
    ) {
    }

    public static function create(string $version): self
    {
        $pharPath = \Phar::running(false);

        return new self(
            (string) getcwd(),
            Environment::fromProcess(),
            new SymfonyProcessRunner(),
            new StreamHttpClient('vivace-cli/'.$version),
            \PHP_BINARY,
            $version,
            '' === $pharPath ? null : $pharPath,
        );
    }

    public function projects(): ProjectLocator
    {
        return new ProjectLocator($this->workingDirectory);
    }

    public function settings(): Settings
    {
        return new Settings($this->environment->configDirectory().'/config.json');
    }

    public function composer(): Composer
    {
        return $this->composer ??= new Composer(
            $this->processes,
            new ComposerLocator($this->processes, new ComposerInstaller($this->http), $this->environment->cacheDirectory(), $this->phpBinary),
        );
    }

    public function linker(): Linker
    {
        return new Linker($this->composer(), new GitExclude($this->processes));
    }

    public function linkStatus(): LinkStatus
    {
        return new LinkStatus($this->processes);
    }

    public function afterSwitch(): AfterSwitch
    {
        return new AfterSwitch($this->processes, new ServerRestarter($this->processes), $this->phpBinary);
    }

    public function workspaces(): WorkspaceResolver
    {
        return new WorkspaceResolver($this->environment, $this->settings(), $this->workingDirectory);
    }
}
