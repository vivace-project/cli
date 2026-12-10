<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Composer;

use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Http\HttpClient;

/**
 * Downloads the latest stable composer.phar for a system without Composer and checks it against the SHA-256 that
 * getcomposer.org publishes next to it, so a broken download is never run.
 */
final class ComposerInstaller
{
    public const PHAR_URL = 'https://getcomposer.org/download/latest-stable/composer.phar';
    public const CHECKSUM_URL = 'https://getcomposer.org/download/latest-stable/composer.phar.sha256';

    public function __construct(private readonly HttpClient $http)
    {
    }

    public function install(string $target): void
    {
        $expected = strtolower(trim($this->http->get(self::CHECKSUM_URL)));
        if (1 !== preg_match('/^[0-9a-f]{64}/', $expected, $match)) {
            throw new \RuntimeException(\sprintf('%s did not return a SHA-256 checksum.', self::CHECKSUM_URL));
        }

        $phar = $this->http->get(self::PHAR_URL);
        $actual = hash('sha256', $phar);
        if (!hash_equals($match[0], $actual)) {
            throw new \RuntimeException(\sprintf('The downloaded composer.phar has the SHA-256 %s, but getcomposer.org publishes %s. It was not installed.', $actual, $match[0]));
        }

        // a temporary file next to the target and a rename: a run that stops halfway never leaves half a phar
        $filesystem = new Filesystem();
        $filesystem->mkdir(\dirname($target));
        $temporary = $target.'.'.bin2hex(random_bytes(4)).'.tmp';
        $filesystem->dumpFile($temporary, $phar);
        $filesystem->chmod($temporary, 0o755);
        $filesystem->rename($temporary, $target, true);
    }
}
