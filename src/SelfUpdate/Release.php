<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\SelfUpdate;

/**
 * A release of the CLI on GitHub with its two files: the PHAR and its SHA-256.
 */
final class Release
{
    public function __construct(
        public readonly string $version,
        public readonly string $pharUrl,
        public readonly string $checksumUrl,
    ) {
    }
}
