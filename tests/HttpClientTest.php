<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Vivace\Cli\Http\HttpException;
use Vivace\Cli\Http\StreamHttpClient;

/**
 * The HTTP client against PHP's built-in web server: the status of the answer decides, after redirects that of the
 * last one, without the network.
 */
final class HttpClientTest extends TestCase
{
    private string $directory;

    private Process $server;

    private string $base;

    protected function setUp(): void
    {
        $this->directory = (string) realpath(sys_get_temp_dir()).'/vivace-http-test-'.bin2hex(random_bytes(6));
        (new Filesystem())->dumpFile($this->directory.'/composer.phar.sha256', "abc  composer.phar\n");
        (new Filesystem())->dumpFile($this->directory.'/router.php', <<<'PHP'
            <?php
            if ('/moved' === $_SERVER['REQUEST_URI']) {
                header('Location: /composer.phar.sha256', true, 302);

                return true;
            }

            return false;
            PHP);

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $port = random_int(20000, 40000);
            $this->server = new Process([\PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $this->directory, $this->directory.'/router.php']);
            $this->server->start();
            for ($i = 0; $i < 50 && $this->server->isRunning(); ++$i) {
                if (false !== @fsockopen('127.0.0.1', $port)) {
                    $this->base = 'http://127.0.0.1:'.$port;

                    return;
                }
                usleep(100_000);
            }
            $this->server->stop();
        }
        self::fail('The built-in web server did not start.');
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        (new Filesystem())->remove($this->directory);
    }

    public function testItReturnsTheBodyOfAnAnswerWith200(): void
    {
        self::assertSame("abc  composer.phar\n", (new StreamHttpClient())->get($this->base.'/composer.phar.sha256'));
    }

    public function testItFollowsARedirect(): void
    {
        self::assertSame("abc  composer.phar\n", (new StreamHttpClient())->get($this->base.'/moved'));
    }

    public function testAnotherStatusIsAnError(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('HTTP status 404');

        (new StreamHttpClient())->get($this->base.'/missing');
    }
}
