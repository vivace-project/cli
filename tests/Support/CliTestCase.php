<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Support;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Application;
use Vivace\Cli\Config\Environment;
use Vivace\Cli\Services;

/**
 * A temporary directory per test (with a home directory of its own, so the settings of the person running the tests
 * stay untouched) and the application with fake processes and HTTP.
 */
abstract class CliTestCase extends TestCase
{
    protected string $directory;

    protected FakeProcessRunner $processes;

    protected FakeHttpClient $http;

    protected function setUp(): void
    {
        $this->directory = (string) realpath(sys_get_temp_dir()).'/vivace-cli-test-'.bin2hex(random_bytes(6));
        (new Filesystem())->mkdir([$this->directory.'/home']);
        $this->processes = new FakeProcessRunner();
        $this->http = new FakeHttpClient();
        // a wide terminal: the messages of the commands stay on one line
        putenv('COLUMNS=400');
    }

    protected function tearDown(): void
    {
        putenv('COLUMNS');
        (new Filesystem())->remove($this->directory);
    }

    protected function services(?string $workingDirectory = null, ?string $pharPath = null, string $version = '1.0.0'): Services
    {
        return new Services(
            $workingDirectory ?? $this->directory,
            new Environment(['HOME' => $this->directory.'/home', 'PATH' => (string) getenv('PATH')]),
            $this->processes,
            $this->http,
            'php',
            $version,
            $pharPath,
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function runCommand(array $input, ?string $workingDirectory = null, ?string $pharPath = null, string $version = '1.0.0'): ApplicationTester
    {
        $application = new Application($this->services($workingDirectory, $pharPath, $version));
        $application->setAutoExit(false);
        $application->setCatchExceptions(true);
        $tester = new ApplicationTester($application);
        $tester->run($input, ['decorated' => false, 'interactive' => false]);

        return $tester;
    }

    /**
     * The output of the tester on one line, so a message the terminal width wrapped can be found.
     */
    protected static function display(ApplicationTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
