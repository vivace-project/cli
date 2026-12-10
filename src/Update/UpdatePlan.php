<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Update;

final class UpdatePlan
{
    /**
     * @param list<PlannedUpdate> $updates  packages to require anew
     * @param list<PlannedUpdate> $upToDate packages at the newest release already
     */
    public function __construct(
        public readonly array $updates,
        public readonly array $upToDate,
    ) {
    }

    /**
     * The Composer commands: one "require" for the requirements and one for the development requirements, each
     * with --with-all-dependencies, so the packages the Vivace packages require move along.
     *
     * @return list<list<string>>
     */
    public function commands(): array
    {
        $commands = [];
        foreach ([false, true] as $dev) {
            $requirements = [];
            foreach ($this->updates as $update) {
                if ($update->dev === $dev) {
                    $requirements[] = $update->requirement();
                }
            }
            if ([] !== $requirements) {
                $commands[] = ['require', ...($dev ? ['--dev'] : []), ...$requirements, '--with-all-dependencies'];
            }
        }

        return $commands;
    }
}
