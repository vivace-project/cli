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
 * A package as vendor/composer/installed.json describes it.
 */
final class InstalledPackage
{
    /**
     * @param array<string, string> $requires
     */
    public function __construct(
        public readonly string $name,
        public readonly string $version,
        public readonly string $normalizedVersion,
        public readonly string $installPath,
        public readonly array $requires,
        public readonly bool $linked,
    ) {
    }

    /**
     * A release, not a branch: 1.2.0, not 1.x-dev or dev-main.
     */
    public function isRelease(): bool
    {
        return !str_contains($this->normalizedVersion, 'dev') && !str_starts_with($this->version, 'dev-');
    }
}
