<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Docs;

use Vivace\Cli\Process\ProcessRunner;

/**
 * Opens an address in the browser with the opener of the system: open on macOS, start on Windows, xdg-open on
 * Linux and the BSDs.
 */
final class BrowserOpener
{
    public function __construct(
        private readonly ProcessRunner $processes,
        private readonly string $osFamily = \PHP_OS_FAMILY,
    ) {
    }

    /**
     * @return bool false when the system has no opener or it failed
     */
    public function open(string $url): bool
    {
        $command = match ($this->osFamily) {
            'Darwin' => ['open', $url],
            'Windows' => ['cmd', '/c', 'start', '', $url],
            default => null !== $this->processes->find('xdg-open') ? ['xdg-open', $url] : null,
        };

        return null !== $command && $this->processes->capture($command)->isSuccessful();
    }
}
