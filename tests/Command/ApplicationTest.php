<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Command;

use Symfony\Component\Console\Output\BufferedOutput;
use Vivace\Cli\Application;
use Vivace\Cli\Tests\Support\CliTestCase;

final class ApplicationTest extends CliTestCase
{
    public function testItHasEveryCommand(): void
    {
        $tester = $this->runCommand(['command' => 'list', '--raw' => true]);

        $commands = array_map(static fn (string $line): string => strtok($line, ' ') ?: '', explode("\n", trim($tester->getDisplay())));
        foreach (['composer', 'console', 'demo', 'docs', 'doctor', 'dev:link', 'dev:unlink', 'dev:status', 'migrate', 'new', 'self-update', 'update', 'completion'] as $command) {
            self::assertContains($command, $commands);
        }
    }

    public function testTheVersionShowsTheNameInLettersOfColor(): void
    {
        $tester = $this->runCommand(['--version' => true]);

        $lines = explode("\n", $tester->getDisplay());
        self::assertSame(rtrim('░░███ ░░███ ░░███ ░░███ ░░███  ░░░░░███  ███░░███ ███░░███').'   Vivace CLI 1.0.0', rtrim($lines[3]));
        self::assertStringEndsWith('PHP '.\PHP_VERSION, $lines[4]);

        $banner = \Vivace\Cli\Banner::render('v1.2.0', '8.4.1');
        self::assertMatchesRegularExpression('#<fg=\#[0-9a-f]{6}>█</>#', $banner, 'every block has a color of its own');
        self::assertStringContainsString('<fg=#f2c46d;options=bold>v1.2.0</>', $banner);
    }

    /**
     * "vivace composer --version" is the version of Composer, not of the CLI: everything after a proxy command
     * belongs to the other program.
     */
    public function testTheArgumentsOfAProxyCommandAreNotItsOptions(): void
    {
        self::assertSame(['vivace', 'composer', '--', '--version'], self::tokens(Application::input(['vivace', 'composer', '--version'])));
        self::assertSame(['vivace', 'console', '--', 'cache:clear', '-n'], self::tokens(Application::input(['vivace', 'console', 'cache:clear', '-n'])));
        self::assertSame(['vivace', 'composer', '--', 'update'], self::tokens(Application::input(['vivace', 'composer', '--', 'update'])));
        self::assertSame(['vivace', 'dev:link', '--help'], self::tokens(Application::input(['vivace', 'dev:link', '--help'])));
        self::assertSame(['vivace', 'composer'], self::tokens(Application::input(['vivace', 'composer'])));
    }

    public function testComposerGetsTheOptionsTheApplicationWouldTakeForItself(): void
    {
        $application = new Application($this->services());
        $application->setAutoExit(false);

        $exitCode = $application->run(Application::input(['vivace', 'composer', '--version', '-n']), new BufferedOutput());

        self::assertSame(0, $exitCode);
        self::assertSame(['composer --version -n'], $this->processes->commands());
    }

    /**
     * @return list<string>
     */
    private static function tokens(\Symfony\Component\Console\Input\ArgvInput $input): array
    {
        $tokens = (new \ReflectionProperty($input, 'tokens'))->getValue($input);
        self::assertIsArray($tokens);

        return ['vivace', ...array_values(array_map(static fn (mixed $token): string => \is_string($token) ? $token : '', $tokens))];
    }
}
