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
use Vivace\Cli\Process\ProcessRunner;
use Vivace\Cli\Project\BundleAssets;
use Vivace\Cli\Project\Project;

/**
 * What a switch between releases and checkouts needs after Composer: the public files of the bundles installed
 * again as relative symlinks, and the PHP server restarted.
 *
 * Without the symlinks, public/bundles/ keeps a copy of the moment of the switch, whatever the project chose with
 * extra.symfony-assets-install, and a new build in the checkout (npm run build of the theme) never reaches the
 * application. After "unlink", the symlinks lead to the releases in vendor/.
 */
final class AfterSwitch
{
    public function __construct(
        private readonly ProcessRunner $processes,
        private readonly ServerRestarter $restarter,
        private readonly string $phpBinary,
    ) {
    }

    /**
     * @return list<string> what happened, warnings included
     */
    public function run(Project $project): array
    {
        $messages = [];
        if ($project->hasConsole()) {
            $public = Path::makeRelative($project->publicDirectory(), $project->directory);
            $result = $this->processes->capture([$this->phpBinary, 'bin/console', 'assets:install', $public, '--symlink', '--relative', '--no-interaction'], $project->directory);
            $messages[] = $result->isSuccessful()
                ? 'Installed the public files of the bundles as relative symlinks.'
                : '<comment>"bin/console assets:install '.$public.' --symlink --relative" failed:</comment> '.trim($result->errorOutput.$result->output);

            foreach (BundleAssets::stale($project) as $problem) {
                $messages[] = '<comment>'.$problem.'.</comment>';
            }
        }
        $messages[] = $this->restarter->restart($project);

        return $messages;
    }
}
