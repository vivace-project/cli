<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Link;

final class LinkPlan
{
    /**
     * @param list<Checkout> $checkouts
     * @param list<string>   $skipped   Vivace packages of the project without a checkout in the workspace
     */
    public function __construct(
        public readonly Workspace $workspace,
        public readonly array $checkouts,
        public readonly array $skipped,
    ) {
    }

    /**
     * @return list<string>
     */
    public function packages(): array
    {
        return array_map(static fn (Checkout $checkout): string => $checkout->package, $this->checkouts);
    }
}
