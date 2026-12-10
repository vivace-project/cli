<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Command;

use Vivace\Cli\Process\ProcessResult;
use Vivace\Cli\Project\Json;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Tests\Support\Fixtures;

final class LinkCommandTest extends CliTestCase
{
    private string $workspace;

    private string $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = $this->directory.'/workspace';
        Fixtures::checkout($this->workspace, 'vivace-project/audit-bundle');
        Fixtures::checkout($this->workspace, 'vivace-project/admin-bundle', core: true);
        $this->project = $this->directory.'/projects/app';
        Fixtures::gitInit($this->project);
        Fixtures::project($this->project, ['vivace-project/admin-bundle' => 'v1.0.0', 'vivace-project/audit-bundle' => 'v1.0.0', 'vivace-project/html-min' => 'v1.0.0'], console: true);
    }

    public function testItLinksTheCheckoutsWithoutTouchingComposerJsonAndTheLocks(): void
    {
        $composerJson = (string) file_get_contents($this->project.'/composer.json');
        $composerLock = (string) file_get_contents($this->project.'/composer.lock');

        $tester = $this->runCommand(['command' => 'dev:link', 'packages' => ['audit-bundle', 'vivace-project/admin-bundle'], '--workspace' => $this->workspace], $this->project);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame($composerJson, file_get_contents($this->project.'/composer.json'));
        self::assertSame($composerLock, file_get_contents($this->project.'/composer.lock'));
        self::assertSame($composerLock, file_get_contents($this->project.'/composer.local.lock'));
        self::assertSame("{}\n", file_get_contents($this->project.'/symfony.local.lock'));

        $local = Json::read($this->project.'/composer.local.json');
        // relative paths, so the link also works where the workspace is mounted at the same relative place
        self::assertSame([
            ['type' => 'path', 'url' => '../../workspace/audit-bundle', 'options' => ['symlink' => true, 'versions' => ['vivace-project/audit-bundle' => '1.x-dev']]],
            ['type' => 'path', 'url' => '../../workspace/core/packages/admin-bundle', 'options' => ['symlink' => true, 'versions' => ['vivace-project/admin-bundle' => '1.x-dev']]],
        ], $local['repositories']);
        self::assertSame('dev', $local['minimum-stability']);
        self::assertTrue($local['prefer-stable']);
        self::assertSame(['vivace' => ['link' => ['workspace' => $this->workspace, 'packages' => ['vivace-project/audit-bundle', 'vivace-project/admin-bundle']]]], $local['extra']);

        $composer = $this->processes->callsOf('composer');
        self::assertCount(1, $composer);
        self::assertSame(['composer', 'update', 'vivace-project/audit-bundle', 'vivace-project/admin-bundle'], $composer[0]['command']);
        self::assertSame('composer.local.json', $composer[0]['environment']['COMPOSER']);

        self::assertStringContainsString("/composer.local.json\n/composer.local.lock\n/symfony.local.lock\n", (string) file_get_contents($this->project.'/.git/info/exclude'));
        self::assertStringContainsString('Linked vivace-project/audit-bundle, vivace-project/admin-bundle.', self::display($tester));
    }

    /**
     * Without the symlinks, public/bundles/ would keep a copy of the moment of the switch, and a new build in the
     * checkout would never reach the application.
     */
    public function testItInstallsTheAssetsAsRelativeSymlinksAndHintsAtTheServer(): void
    {
        $tester = $this->runCommand(['command' => 'dev:link', 'packages' => ['audit-bundle'], '--workspace' => $this->workspace], $this->project);

        self::assertContains('php bin/console assets:install public --symlink --relative --no-interaction', $this->processes->commands());
        self::assertStringContainsString('Installed the public files of the bundles as relative symlinks.', self::display($tester));
        self::assertStringContainsString('Cannot redeclare class', self::display($tester));
    }

    public function testARunningSymfonyServerIsRestarted(): void
    {
        $this->processes->executables['symfony'] = 'symfony';
        $this->processes->on(static fn (array $command): ?ProcessResult => 'symfony' === $command[0] && 'server:status' === $command[1]
            ? new ProcessResult(0, 'Local Web Server Listening on https://127.0.0.1:8000')
            : null);

        $tester = $this->runCommand(['command' => 'dev:link', 'packages' => ['audit-bundle'], '--workspace' => $this->workspace], $this->project);

        $symfony = array_map(static fn (array $call): string => $call['command'][1], $this->processes->callsOf('symfony'));
        self::assertSame(['server:status', 'server:stop', 'server:start'], $symfony);
        self::assertStringContainsString('Restarted the Symfony local web server', self::display($tester));
    }

    public function testItRemembersTheWorkspaceAndLinksEveryPackageItHas(): void
    {
        $this->runCommand(['command' => 'dev:link', 'packages' => ['audit-bundle'], '--workspace' => $this->workspace], $this->project);
        $this->processes->calls = [];

        $tester = $this->runCommand(['command' => 'dev:link'], $this->project);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(['composer', 'update', 'vivace-project/admin-bundle', 'vivace-project/audit-bundle'], $this->processes->callsOf('composer')[0]['command']);
        self::assertStringContainsString('from their releases: vivace-project/html-min', self::display($tester));
        self::assertSame(['workspace' => $this->workspace], Json::read($this->directory.'/home/.config/vivace/config.json'));
    }

    public function testComposerOptionsArePassedOn(): void
    {
        $this->runCommand(['command' => 'dev:link', 'packages' => ['audit-bundle'], '--workspace' => $this->workspace, '-W' => true, '--composer-option' => ['--ignore-platform-reqs']], $this->project);

        self::assertSame(['composer', 'update', 'vivace-project/audit-bundle', '--with-all-dependencies', '--ignore-platform-reqs'], $this->processes->callsOf('composer')[0]['command']);
    }

    public function testNamedRepositoriesOfComposerJsonStayNamed(): void
    {
        $composer = Json::read($this->project.'/composer.json');
        $composer['repositories'] = ['packagist.org' => false, 'private' => ['type' => 'composer', 'url' => 'https://packages.example.com']];
        Json::write($this->project.'/composer.json', $composer);

        $this->runCommand(['command' => 'dev:link', 'packages' => ['audit-bundle'], '--workspace' => $this->workspace], $this->project);

        $repositories = Json::read($this->project.'/composer.local.json')['repositories'];
        self::assertIsArray($repositories);
        self::assertSame(['vivace-link-0', 'packagist.org', 'private'], array_keys($repositories));
    }

    public function testAPackageTheProjectDoesNotHaveIsRefused(): void
    {
        $tester = $this->runCommand(['command' => 'dev:link', 'packages' => ['feature-flag-bundle'], '--workspace' => $this->workspace], $this->project);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('vivace-project/feature-flag-bundle is not a package of the project', self::display($tester));
        self::assertFileDoesNotExist($this->project.'/composer.local.json');
    }

    public function testAPackageWithoutACheckoutIsRefused(): void
    {
        $tester = $this->runCommand(['command' => 'dev:link', 'packages' => ['html-min'], '--workspace' => $this->workspace], $this->project);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('No checkout of vivace-project/html-min', self::display($tester));
    }

    public function testWithoutAWorkspaceItSaysHowToNameOne(): void
    {
        $tester = $this->runCommand(['command' => 'dev:link', 'packages' => ['audit-bundle']], $this->project);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('--workspace', self::display($tester));
    }

    public function testAFailingComposerKeepsTheFilesForALook(): void
    {
        $this->processes->on(static fn (array $command): ?ProcessResult => 'composer' === $command[0] ? new ProcessResult(2) : null);

        $tester = $this->runCommand(['command' => 'dev:link', 'packages' => ['audit-bundle'], '--workspace' => $this->workspace], $this->project);

        self::assertSame(2, $tester->getStatusCode());
        self::assertFileExists($this->project.'/composer.local.json');
        self::assertNotContains('php bin/console assets:install public --symlink --relative --no-interaction', $this->processes->commands());
    }
}
