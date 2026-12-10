<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Command;

use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Tests\Support\Fixtures;

final class ConsoleCommandTest extends CliTestCase
{
    public function testItRunsBinConsoleOfTheProjectAlsoFromASubdirectory(): void
    {
        Fixtures::project($this->directory, [], console: true);
        (new Filesystem())->mkdir($this->directory.'/src/Entity');

        $tester = $this->runCommand(['command' => 'console', 'arguments' => ['debug:router', '--show-controllers']], $this->directory.'/src/Entity');

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(['php bin/console debug:router --show-controllers'], $this->processes->commands());
        self::assertSame($this->directory, $this->processes->calls[0]['directory']);
    }

    public function testOutsideASymfonyApplicationItSaysSo(): void
    {
        Fixtures::project($this->directory, []);

        $tester = $this->runCommand(['command' => 'console', 'arguments' => ['about']]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('No Symfony application here', self::display($tester));
        self::assertSame([], $this->processes->commands());
    }
}
