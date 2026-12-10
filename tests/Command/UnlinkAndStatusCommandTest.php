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
use Vivace\Cli\Process\ProcessResult;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Tests\Support\Fixtures;

final class UnlinkAndStatusCommandTest extends CliTestCase
{
    public function testUnlinkRemovesTheLocalModeAndInstallsComposerLock(): void
    {
        $checkout = Fixtures::checkout($this->directory.'/workspace', 'vivace-project/audit-bundle');
        Fixtures::project($this->directory.'/app', ['vivace-project/audit-bundle' => '1.x-dev'], linked: ['vivace-project/audit-bundle' => $checkout], console: true);
        foreach (['composer.local.json', 'composer.local.lock', 'symfony.local.lock'] as $file) {
            file_put_contents($this->directory.'/app/'.$file, "{}\n");
        }

        $tester = $this->runCommand(['command' => 'dev:unlink'], $this->directory.'/app');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        foreach (['composer.local.json', 'composer.local.lock', 'symfony.local.lock'] as $file) {
            self::assertFileDoesNotExist($this->directory.'/app/'.$file);
        }
        $composer = $this->processes->callsOf('composer');
        self::assertSame(['composer', 'install'], $composer[0]['command']);
        // a COMPOSER of the environment must not lead Composer back to the development mode
        self::assertFalse($composer[0]['environment']['COMPOSER']);
        self::assertContains('php bin/console assets:install public --symlink --relative --no-interaction', $this->processes->commands());
        self::assertDirectoryExists($checkout, 'the checkout stays');
    }

    public function testRemovingOnePackageLinksTheOthersAnew(): void
    {
        $workspace = $this->directory.'/workspace';
        $audit = Fixtures::checkout($workspace, 'vivace-project/audit-bundle');
        $admin = Fixtures::checkout($workspace, 'vivace-project/admin-bundle', core: true);
        Fixtures::project($this->directory.'/app', ['vivace-project/admin-bundle' => '1.x-dev', 'vivace-project/audit-bundle' => '1.x-dev'], linked: ['vivace-project/admin-bundle' => $admin, 'vivace-project/audit-bundle' => $audit]);
        \Vivace\Cli\Project\Json::write($this->directory.'/app/composer.local.json', ['extra' => ['vivace' => ['link' => ['workspace' => $workspace, 'packages' => ['vivace-project/audit-bundle', 'vivace-project/admin-bundle']]]]]);

        $tester = $this->runCommand(['command' => 'dev:unlink', 'packages' => ['audit-bundle']], $this->directory.'/app');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $composer = $this->processes->callsOf('composer');
        self::assertSame(['composer', 'update', 'vivace-project/admin-bundle'], $composer[0]['command']);
        self::assertSame('composer.local.json', $composer[0]['environment']['COMPOSER']);
        self::assertSame(['vivace-project/admin-bundle'], (new \Vivace\Cli\Link\LocalMode(new \Vivace\Cli\Project\Project($this->directory.'/app')))->packages());
        self::assertStringContainsString('vivace-project/audit-bundle back to the release; still linked: vivace-project/admin-bundle', self::display($tester));

        $tester = $this->runCommand(['command' => 'dev:unlink', 'packages' => ['html-min']], $this->directory.'/app');
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('vivace-project/html-min is not linked', self::display($tester));
    }

    public function testUnlinkWithNothingLinkedDoesNothing(): void
    {
        Fixtures::project($this->directory, ['vivace-project/audit-bundle' => 'v1.0.0']);

        $tester = $this->runCommand(['command' => 'dev:unlink']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Nothing is linked', self::display($tester));
        self::assertSame([], $this->processes->commands());
    }

    public function testStatusShowsTheReleasesAndTheCheckoutsWithTheirBranch(): void
    {
        $checkout = Fixtures::checkout($this->directory.'/workspace', 'vivace-project/audit-bundle');
        Fixtures::project($this->directory.'/app', ['vivace-project/admin-bundle' => 'v1.0.0', 'vivace-project/audit-bundle' => '1.x-dev'], linked: ['vivace-project/audit-bundle' => $checkout]);
        file_put_contents($this->directory.'/app/composer.local.json', "{}\n");
        $this->processes->on(static fn (array $command): ?ProcessResult => \in_array('--show-current', $command, true) ? new ProcessResult(0, "fix/entry-tables\n") : null);

        $tester = $this->runCommand(['command' => 'dev:status'], $this->directory.'/app');

        $display = self::display($tester);
        self::assertMatchesRegularExpression('#vivace-project/admin-bundle v1\.0\.0 release#', $display);
        self::assertStringContainsString('vivace-project/audit-bundle 1.x-dev '.realpath($checkout).' (fix/entry-tables)', $display);
        self::assertStringNotContainsString('WARNING', $display);
    }

    public function testStatusWarnsOfALocalModeLeftBehind(): void
    {
        Fixtures::project($this->directory, ['vivace-project/audit-bundle' => 'v1.0.0']);
        file_put_contents($this->directory.'/composer.local.json', "{}\n");

        $tester = $this->runCommand(['command' => 'dev:status']);

        self::assertStringContainsString('composer.local.json exists, but no Vivace package is linked', self::display($tester));
    }

    public function testStatusWarnsOfCopiedAssetsOfALinkedPackage(): void
    {
        $checkout = Fixtures::checkout($this->directory.'/workspace', 'vivace-project/adminlte-theme-bundle');
        Fixtures::bundle($checkout, 'VivaceAdminlteThemeBundle');
        Fixtures::project($this->directory.'/app', ['vivace-project/adminlte-theme-bundle' => '1.x-dev'], linked: ['vivace-project/adminlte-theme-bundle' => $checkout], console: true);
        file_put_contents($this->directory.'/app/composer.local.json', "{}\n");
        (new Filesystem())->mkdir($this->directory.'/app/public/bundles/vivaceadminltetheme');

        $tester = $this->runCommand(['command' => 'dev:status'], $this->directory.'/app');

        self::assertStringContainsString('public/bundles/vivaceadminltetheme is a copy, changes in the checkout do not arrive', self::display($tester));
    }
}
