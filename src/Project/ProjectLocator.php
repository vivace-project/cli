<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Project;

/**
 * Finds the project a command works on: the nearest directory with a composer.json, from the working directory up,
 * so the commands also work in a subdirectory of the project, as the Symfony CLI does.
 */
final class ProjectLocator
{
    public function __construct(private readonly string $workingDirectory)
    {
    }

    /**
     * @param bool $console whether the project must be a Symfony application with bin/console
     */
    public function find(bool $console = false): ?Project
    {
        $directory = realpath($this->workingDirectory);
        while (false !== $directory) {
            if (is_file($directory.'/composer.json') && (!$console || is_file($directory.'/bin/console'))) {
                return new Project($directory);
            }
            $parent = \dirname($directory);
            if ($parent === $directory) {
                break;
            }
            $directory = $parent;
        }

        return null;
    }

    public function get(bool $console = false): Project
    {
        return $this->find($console) ?? throw new \RuntimeException($console ? 'No Symfony application here: neither this directory nor one above it has composer.json and bin/console.' : 'No Composer project here: neither this directory nor one above it has a composer.json.');
    }
}
