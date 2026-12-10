<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Command;

use Vivace\Cli\Composer\ComposerInstaller;
use Vivace\Cli\Process\ProcessResult;
use Vivace\Cli\Project\Json;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Tests\Support\Fixtures;

final class ComposerCommandTest extends CliTestCase
{
    public function testItRunsComposerWithoutMemoryLimitAndPassesTheExitCodeOn(): void
    {
        $this->processes->on(static fn (array $command): ?ProcessResult => 'composer' === $command[0] ? new ProcessResult(3) : null);

        $tester = $this->runCommand(['command' => 'composer', 'arguments' => ['show', '--tree']]);

        self::assertSame(3, $tester->getStatusCode());
        self::assertSame(['composer show --tree'], $this->processes->commands());
        self::assertSame('-1', $this->processes->calls[0]['environment']['COMPOSER_MEMORY_LIMIT']);
        self::assertSame($this->directory, $this->processes->calls[0]['directory']);
    }

    public function testAPhpComposerRunsWithThePhpOfTheCliAndNoMemoryLimit(): void
    {
        $composer = $this->directory.'/composer';
        file_put_contents($composer, "#!/usr/bin/env php\n<?php\n");
        $this->processes->executables['composer'] = $composer;

        $this->runCommand(['command' => 'composer', 'arguments' => ['install']]);

        self::assertSame(['php -d memory_limit=-1 '.$composer.' install'], $this->processes->commands());
    }

    public function testWithoutComposerItDownloadsTheLatestStableComposerPharAndChecksIt(): void
    {
        $this->processes->executables = [];
        $this->http->responses = [
            ComposerInstaller::CHECKSUM_URL => hash('sha256', 'the phar')."\n",
            ComposerInstaller::PHAR_URL => 'the phar',
        ];

        $tester = $this->runCommand(['command' => 'composer', 'arguments' => ['--version']]);

        $managed = $this->directory.'/home/.cache/vivace/composer.phar';
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame('the phar', file_get_contents($managed));
        self::assertSame(['php -d memory_limit=-1 '.$managed.' --version'], $this->processes->commands());
    }

    public function testADownloadWithAnotherChecksumIsNeverInstalled(): void
    {
        $this->processes->executables = [];
        $this->http->responses = [
            ComposerInstaller::CHECKSUM_URL => str_repeat('a', 64),
            ComposerInstaller::PHAR_URL => 'a tampered phar',
        ];

        $tester = $this->runCommand(['command' => 'composer', 'arguments' => ['--version']]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('It was not installed', self::display($tester));
        self::assertFileDoesNotExist($this->directory.'/home/.cache/vivace/composer.phar');
        self::assertSame([], $this->processes->commands());
    }

    /**
     * A plain update in the development mode installs the releases again; the command links the same packages again.
     */
    public function testAfterAChangeOfVendorTheLocalModeIsRestored(): void
    {
        $workspace = $this->directory.'/workspace';
        $checkout = Fixtures::checkout($workspace, 'vivace-project/audit-bundle');
        $project = $this->directory.'/app';
        Fixtures::project($project, ['vivace-project/audit-bundle' => 'v1.0.0'], console: true);
        Json::write($project.'/composer.local.json', ['extra' => ['vivace' => ['link' => ['workspace' => $workspace, 'packages' => ['vivace-project/audit-bundle']]]]]);

        $tester = $this->runCommand(['command' => 'composer', 'arguments' => ['update']], $project);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $composer = $this->processes->callsOf('composer');
        self::assertCount(2, $composer);
        self::assertSame(['composer', 'update'], $composer[0]['command']);
        self::assertArrayNotHasKey('COMPOSER', $composer[0]['environment']);
        self::assertSame(['composer', 'update', 'vivace-project/audit-bundle'], $composer[1]['command']);
        self::assertSame('composer.local.json', $composer[1]['environment']['COMPOSER']);
        self::assertStringContainsString('linking vivace-project/audit-bundle again', self::display($tester));

        $local = Json::read($project.'/composer.local.json');
        self::assertSame([['type' => 'path', 'url' => '../workspace/audit-bundle', 'options' => ['symlink' => true, 'versions' => ['vivace-project/audit-bundle' => '1.x-dev']]]], $local['repositories']);
        self::assertSame((string) realpath($checkout), realpath($workspace.'/audit-bundle'));
    }

    public function testAReadingCommandLeavesTheLocalModeAlone(): void
    {
        $project = $this->directory.'/app';
        Fixtures::project($project, ['vivace-project/audit-bundle' => 'v1.0.0']);
        Json::write($project.'/composer.local.json', ['extra' => ['vivace' => ['link' => ['workspace' => $this->directory, 'packages' => ['vivace-project/audit-bundle']]]]]);

        $this->runCommand(['command' => 'composer', 'arguments' => ['show', 'vivace-project/audit-bundle']], $project);
        $this->runCommand(['command' => 'composer', 'arguments' => ['--working-dir=../other', 'update']], $project);

        self::assertSame(['composer show vivace-project/audit-bundle', 'composer --working-dir=../other update'], $this->processes->commands());
    }
}
