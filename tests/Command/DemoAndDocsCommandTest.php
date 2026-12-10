<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Command;

use PHPUnit\Framework\Attributes\RequiresPhp;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Docs\BrowserOpener;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Tests\Support\Fixtures;

final class DemoAndDocsCommandTest extends CliTestCase
{
    #[RequiresPhp('>= 8.4')]
    public function testTheDemoIsClonedInstalledLoadedAndServed(): void
    {
        $tester = $this->runCommand(['command' => 'demo', 'directory' => 'try', '--port' => '8123']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $demo = $this->directory.'/try';
        self::assertSame([
            'git clone https://github.com/vivace-project/demo.git '.$demo,
            'composer install --no-interaction',
            'php bin/console app:demo:reset --no-interaction',
            'php -S 127.0.0.1:8123 -t public',
        ], $this->processes->commands());
        self::assertSame($demo, $this->processes->calls[3]['directory']);
        self::assertStringContainsString('log in as anna with the password demo', self::display($tester));
    }

    public function testTheDemoRunsInTheSymfonyServerIfThereIsOne(): void
    {
        (new Filesystem())->dumpFile($this->directory.'/vivace-demo/bin/console', '<?php');
        $this->processes->executables['symfony'] = 'symfony';

        $tester = $this->runCommand(['command' => 'demo', '--serve-only' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(['symfony serve --port=8000 --dir='.$this->directory.'/vivace-demo'], $this->processes->commands());
    }

    public function testServeOnlyNeedsADemo(): void
    {
        $tester = $this->runCommand(['command' => 'demo', '--serve-only' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame([], $this->processes->commands());
    }

    #[RequiresPhp('>= 8.4')]
    public function testNoServeOnlySetsItUp(): void
    {
        $this->runCommand(['command' => 'demo', '--no-serve' => true]);

        self::assertCount(3, $this->processes->calls);
    }

    public function testTheDocsOfTheInstalledVersion(): void
    {
        Fixtures::project($this->directory, ['vivace-project/admin-bundle' => 'v1.2.0', 'vivace-project/audit-bundle' => '1.x-dev']);

        self::assertSame('https://docs.vivace-project.org/admin-bundle/1.2.0/', trim($this->runCommand(['command' => 'docs', 'package' => 'admin-bundle', '--print' => true])->getDisplay()));
        self::assertSame('https://docs.vivace-project.org/audit-bundle/latest/', trim($this->runCommand(['command' => 'docs', 'package' => 'vivace-project/audit-bundle', '--print' => true])->getDisplay()));
        self::assertSame('https://docs.vivace-project.org/html-min/', trim($this->runCommand(['command' => 'docs', 'package' => 'html-min', '--print' => true])->getDisplay()));
        self::assertSame('https://docs.vivace-project.org/', trim($this->runCommand(['command' => 'docs', '--print' => true])->getDisplay()));
        self::assertSame([], $this->processes->calls);
    }

    public function testAnUnknownPackageHasNoDocs(): void
    {
        $tester = $this->runCommand(['command' => 'docs', 'package' => 'sonata-bundle', '--print' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('has no documentation of sonata-bundle', self::display($tester));
    }

    public function testTheBrowserOfTheSystemOpensTheDocs(): void
    {
        self::assertTrue((new BrowserOpener($this->processes, 'Darwin'))->open('https://docs.vivace-project.org/'));
        self::assertFalse((new BrowserOpener($this->processes, 'Linux'))->open('https://docs.vivace-project.org/'), 'no xdg-open');
        $this->processes->executables['xdg-open'] = 'xdg-open';
        self::assertTrue((new BrowserOpener($this->processes, 'Linux'))->open('https://docs.vivace-project.org/'));
        self::assertTrue((new BrowserOpener($this->processes, 'Windows'))->open('https://docs.vivace-project.org/'));

        self::assertSame([
            'open https://docs.vivace-project.org/',
            'xdg-open https://docs.vivace-project.org/',
            'cmd /c start  https://docs.vivace-project.org/',
        ], $this->processes->commands());
    }
}
