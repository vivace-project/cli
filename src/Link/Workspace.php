<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Link;

use Vivace\Cli\Project\Json;
use Vivace\Cli\Vivace;

/**
 * The directory with the checkouts of the Vivace repositories side by side, as the GitHub organization has them: a
 * core package in core/packages/<name> (the monorepo), every other package in <name>.
 */
final class Workspace
{
    public function __construct(public readonly string $directory)
    {
    }

    public function find(string $package): ?Checkout
    {
        $short = Vivace::shortName($package);
        foreach ([$this->directory.'/core/packages/'.$short, $this->directory.'/'.$short] as $directory) {
            if (!is_file($directory.'/composer.json')) {
                continue;
            }
            $composer = Json::read($directory.'/composer.json');
            if ($package !== ($composer['name'] ?? null)) {
                continue;
            }

            // The version is the branch alias of main (1.x-dev), whatever branch is checked out: the constraints of
            // the application and of the other packages (^1.0) accept it, a branch name (dev-fix-something) not.
            $extra = $composer['extra'] ?? [];
            $aliases = \is_array($extra) && \is_array($extra['branch-alias'] ?? null) ? $extra['branch-alias'] : [];
            $version = $aliases['dev-main'] ?? null;
            if (!\is_string($version)) {
                throw new \RuntimeException(\sprintf('%s/composer.json has no branch alias of main (extra.branch-alias.dev-main), so the CLI does not know which version the checkout is.', $directory));
            }

            return new Checkout($package, (string) realpath($directory), $version);
        }

        return null;
    }

    public function get(string $package): Checkout
    {
        return $this->find($package) ?? throw new \RuntimeException(\sprintf('No checkout of %1$s in %2$s (looked for core/packages/%3$s and %3$s).', $package, $this->directory, Vivace::shortName($package)));
    }
}
