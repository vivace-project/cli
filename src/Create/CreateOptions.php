<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Create;

final class CreateOptions
{
    public function __construct(
        public readonly string $title,
        public readonly bool $theme = true,
        public readonly bool $orm = true,
        public readonly ?string $symfonyVersion = null,
        public readonly string $adminUser = 'admin',
        public readonly bool $sqlite = true,
    ) {
    }
}
