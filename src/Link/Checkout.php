<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Link;

/**
 * The working tree of a Vivace package in the workspace and the version it is linked as.
 */
final class Checkout
{
    public function __construct(
        public readonly string $package,
        public readonly string $directory,
        public readonly string $version,
    ) {
    }
}
