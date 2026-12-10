<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Update;

final class PlannedUpdate
{
    public function __construct(
        public readonly string $package,
        public readonly ?string $installed,
        public readonly string $currentConstraint,
        public readonly string $newest,
        public readonly string $constraint,
        public readonly bool $dev,
    ) {
    }

    public function requirement(): string
    {
        return $this->package.':'.$this->constraint;
    }
}
