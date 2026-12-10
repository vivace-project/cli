<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Doctor;

final class CheckResult
{
    /**
     * @param list<string> $details
     */
    public function __construct(
        public readonly string $title,
        public readonly Status $status,
        public readonly string $summary,
        public readonly array $details = [],
    ) {
    }
}
