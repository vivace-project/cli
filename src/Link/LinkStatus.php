<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Link;

use Vivace\Cli\Process\ProcessRunner;
use Vivace\Cli\Project\Project;

/**
 * Where each Vivace package of a project comes from: a release, or a checkout and its branch.
 */
final class LinkStatus
{
    public function __construct(private readonly ProcessRunner $processes)
    {
    }

    /**
     * @return list<array{package: string, version: string, source: string, linked: bool}>
     */
    public function packages(Project $project): array
    {
        $rows = [];
        foreach ($project->installedVivacePackages() as $package) {
            $source = 'release';
            if ($package->linked) {
                $target = (string) realpath($project->vendorDirectory().'/'.$package->name);
                $branch = trim($this->processes->capture(['git', '-C', $target, 'branch', '--show-current'], $target)->output);
                $source = $target.('' !== $branch ? ' ('.$branch.')' : '');
            }
            $rows[] = ['package' => $package->name, 'version' => $package->version, 'source' => $source, 'linked' => $package->linked];
        }

        return $rows;
    }

    /**
     * A development mode that is not what vendor/ has: files left over after a plain "composer install", or symlinks
     * without the files.
     */
    public function inconsistency(Project $project): ?string
    {
        $localMode = new LocalMode($project);
        $linked = array_filter($project->installedVivacePackages(), static fn ($package): bool => $package->linked);

        if ($localMode->isActive() && [] === $linked) {
            return 'composer.local.json exists, but no Vivace package is linked: Composer ran without the development mode since. Run "vivace dev:link" again or "vivace dev:unlink".';
        }
        if (!$localMode->isActive() && [] !== $linked) {
            return 'Vivace packages are linked, but composer.local.json is missing. Run "vivace dev:unlink" to install composer.lock again.';
        }

        return null;
    }
}
