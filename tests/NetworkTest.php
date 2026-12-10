<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Composer\ComposerInstaller;
use Vivace\Cli\Http\HttpException;
use Vivace\Cli\Http\StreamHttpClient;

/**
 * The real downloads: getcomposer.org publishes the checksum the installer expects, and an error status is an
 * error. Excluded by default; vendor/bin/phpunit --group network.
 */
#[Group('network')]
final class NetworkTest extends TestCase
{
    public function testTheComposerInstallerVerifiesTheRealDownload(): void
    {
        $target = sys_get_temp_dir().'/vivace-network-test-'.bin2hex(random_bytes(6)).'/composer.phar';

        try {
            (new ComposerInstaller(new StreamHttpClient()))->install($target);

            self::assertStringStartsWith('#!/usr/bin/env php', (string) file_get_contents($target, false, null, 0, 40));
        } finally {
            (new Filesystem())->remove(\dirname($target));
        }
    }

    public function testAMissingFileIsAnError(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('HTTP status 404');

        (new StreamHttpClient())->get('https://getcomposer.org/download/no-such-file');
    }
}
