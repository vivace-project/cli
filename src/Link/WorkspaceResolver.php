<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Link;

use Symfony\Component\Filesystem\Path;
use Vivace\Cli\Config\Environment;
use Vivace\Cli\Config\Settings;

/**
 * Which workspace "dev:link" uses: the option --workspace (which it then remembers), VIVACE_WORKSPACE, or the one it
 * remembered.
 */
final class WorkspaceResolver
{
    public const SETTING = 'workspace';

    public function __construct(
        private readonly Environment $environment,
        private readonly Settings $settings,
        private readonly string $workingDirectory,
    ) {
    }

    /**
     * @return array{Workspace, bool} the workspace and whether it was remembered just now
     */
    public function resolve(?string $option): array
    {
        if (null !== $option && '' !== $option) {
            $directory = $this->directory($option);
            $remembered = $this->settings->get(self::SETTING) !== $directory;
            $this->settings->set(self::SETTING, $directory);

            return [new Workspace($directory), $remembered];
        }

        $directory = $this->environment->get('VIVACE_WORKSPACE') ?? $this->settings->get(self::SETTING);
        if (null === $directory) {
            throw new \RuntimeException('The CLI does not know your workspace yet, the directory with the checkouts of the Vivace repositories. Name it once with --workspace (it is remembered) or set VIVACE_WORKSPACE.');
        }

        return [new Workspace($this->directory($directory)), false];
    }

    private function directory(string $path): string
    {
        $directory = realpath(Path::makeAbsolute($path, $this->workingDirectory));
        if (false === $directory || !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('The workspace %s does not exist.', $path));
        }

        return $directory;
    }
}
