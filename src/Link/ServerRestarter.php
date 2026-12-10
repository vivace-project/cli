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
 * After a switch, a running PHP process still knows the old paths of the packages in its realpath cache, also
 * without OPcache: it loads a class from the old and the new place and fails with "Cannot redeclare class". A web
 * server of the Symfony CLI for the project is restarted; any other server has to be restarted by hand.
 */
final class ServerRestarter
{
    public const HINT = 'Restart the PHP server of the application (php -S, PHP-FPM, a container): a running PHP process keeps the old paths of the packages in its realpath cache and fails with "Cannot redeclare class".';

    public function __construct(private readonly ProcessRunner $processes)
    {
    }

    /**
     * @return string what happened, or what the user has to do
     */
    public function restart(Project $project): string
    {
        $symfony = $this->processes->find('symfony');
        if (null === $symfony) {
            return self::HINT;
        }

        $directory = '--dir='.$project->directory;
        $status = $this->processes->capture([$symfony, 'server:status', $directory], $project->directory);
        if (!str_contains($status->output, 'Listening on')) {
            return self::HINT;
        }

        $stop = $this->processes->capture([$symfony, 'server:stop', $directory], $project->directory);
        $start = $this->processes->capture([$symfony, 'server:start', '--daemon', $directory], $project->directory);
        if (!$stop->isSuccessful() || !$start->isSuccessful()) {
            return 'The Symfony local web server could not be restarted: '.trim($start->errorOutput.$stop->errorOutput).' '.self::HINT;
        }

        return 'Restarted the Symfony local web server of the project.';
    }
}
