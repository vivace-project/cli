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
use Vivace\Cli\Doctor\CheckResult;
use Vivace\Cli\Doctor\Doctor;
use Vivace\Cli\Doctor\Status;
use Vivace\Cli\Link\LinkStatus;
use Vivace\Cli\Process\ProcessResult;
use Vivace\Cli\Project\Json;
use Vivace\Cli\Project\Project;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Tests\Support\Fixtures;
use Vivace\Cli\Vivace;

final class DoctorCommandTest extends CliTestCase
{
    public function testAHealthyProjectPasses(): void
    {
        $this->healthyProject();
        $this->processes->on(static fn (array $command): ?ProcessResult => \in_array('audit', $command, true) ? new ProcessResult(0, '{"advisories": [], "abandoned": []}') : null);

        $tester = $this->runCommand(['command' => 'doctor']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $display = self::display($tester);
        foreach (['PHP and extensions', 'Vivace Core in lockstep', 'Vivace packages fit together', 'Assets', 'Development mode', 'Sonata', 'Vulnerabilities'] as $check) {
            self::assertStringContainsString('[OK] '.$check, $display);
        }
        self::assertStringContainsString('6 core packages at v1.0.0', $display);
        self::assertContains('composer audit --locked --format=json --no-interaction', $this->processes->commands());
    }

    public function testCorePackagesOutOfLockstepFail(): void
    {
        $this->healthyProject(['vivace-project/exporter' => 'v1.1.0']);

        $tester = $this->runCommand(['command' => 'doctor', '--no-audit' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('[FAIL] Vivace Core in lockstep', self::display($tester));
        self::assertStringContainsString('vivace-project/exporter v1.1.0', self::display($tester));
        self::assertNotContains('composer audit --locked --format=json --no-interaction', $this->processes->commands());
    }

    public function testMissingAssetsFail(): void
    {
        $this->healthyProject();
        (new Filesystem())->remove($this->directory.'/public/bundles/vivaceadmin');

        $tester = $this->runCommand(['command' => 'doctor', '--no-audit' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('[FAIL] Assets', self::display($tester));
        self::assertStringContainsString('vivace-project/admin-bundle: public/bundles/vivaceadmin', self::display($tester));
    }

    public function testSonataPackagesThatCannotRunNextToVivaceFail(): void
    {
        $this->healthyProject();
        $lock = Json::read($this->directory.'/composer.lock');
        $lock['packages'] = [...Json::objectList($lock, 'packages'),
            ['name' => 'sonata-project/user-bundle', 'version' => '5.0.0', 'require' => ['sonata-project/admin-bundle' => '^4.0']],
            ['name' => 'sonata-project/block-bundle', 'version' => '5.0.0'],
        ];
        Json::write($this->directory.'/composer.lock', $lock);

        $tester = $this->runCommand(['command' => 'doctor', '--no-audit' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('sonata-project/user-bundle requires sonata-project/admin-bundle and cannot run next to Vivace', self::display($tester));
        self::assertStringContainsString('sonata-project/block-bundle is installed; Vivace replaces it', self::display($tester));
    }

    public function testAdvisoriesOfVivacePackagesFailThoseOfOthersWarn(): void
    {
        $this->healthyProject();
        $this->processes->on(static fn (array $command): ?ProcessResult => \in_array('audit', $command, true) ? new ProcessResult(1, (string) json_encode(['advisories' => [
            'vivace-project/admin-bundle' => [['title' => 'XSS in a label', 'link' => 'https://example.com/advisory']],
        ]])) : null);

        $tester = $this->runCommand(['command' => 'doctor']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('vivace-project/admin-bundle: XSS in a label (https://example.com/advisory)', self::display($tester));

        $this->processes = new \Vivace\Cli\Tests\Support\FakeProcessRunner();
        $this->processes->on(static fn (array $command): ?ProcessResult => \in_array('audit', $command, true) ? new ProcessResult(1, (string) json_encode(['advisories' => ['twig/twig' => [['title' => 'x'], ['title' => 'y']]]])) : null);
        $tester = $this->runCommand(['command' => 'doctor']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('[WARN] Vulnerabilities: No advisory for a Vivace package, but 2 for other packages', self::display($tester));
    }

    public function testAnAuditWithoutNetworkWarns(): void
    {
        $this->healthyProject();
        $this->processes->on(static fn (array $command): ?ProcessResult => \in_array('audit', $command, true) ? new ProcessResult(100, '', 'The "https://packagist.org/api/security-advisories/" file could not be downloaded') : null);

        $tester = $this->runCommand(['command' => 'doctor']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('[WARN] Vulnerabilities: composer audit could not run', self::display($tester));
    }

    public function testThePlatformAndTheRequirementsBetweenThePackages(): void
    {
        Fixtures::project($this->directory, ['vivace-project/admin-bundle' => 'v1.0.0', 'vivace-project/adminlte-theme-bundle' => 'v1.0.0'], [
            'vivace-project/adminlte-theme-bundle' => ['php' => '>=8.4', 'ext-intl' => '*', 'vivace-project/admin-bundle' => '^2.0'],
        ]);
        $doctor = new Doctor($this->services()->composer(), new LinkStatus($this->processes), '8.2.10', static fn (string $extension): bool => 'intl' !== $extension);

        $results = [];
        foreach ($doctor->check(new Project($this->directory), false) as $result) {
            $results[$result->title] = $result;
        }

        self::assertSame(Status::Failure, $results['PHP and extensions']->status);
        self::assertSame(['vivace-project/adminlte-theme-bundle requires PHP >=8.4', 'vivace-project/adminlte-theme-bundle requires the PHP extension intl'], $results['PHP and extensions']->details);
        self::assertSame(Status::Failure, $results['Vivace packages fit together']->status);
        self::assertSame(['vivace-project/adminlte-theme-bundle requires vivace-project/admin-bundle ^2.0, installed is v1.0.0'], $results['Vivace packages fit together']->details);
    }

    public function testALinkedPackageInTheCoreIsNamedNotCountedAgainstTheLockstep(): void
    {
        $checkout = Fixtures::checkout($this->directory.'/workspace', 'vivace-project/admin-bundle', core: true);
        Fixtures::project($this->directory.'/app', ['vivace-project/admin-bundle' => '1.x-dev', 'vivace-project/exporter' => 'v1.0.0'], linked: ['vivace-project/admin-bundle' => $checkout]);
        $doctor = new Doctor($this->services()->composer(), new LinkStatus($this->processes));

        $results = array_filter($doctor->check(new Project($this->directory.'/app'), false), static fn (CheckResult $result): bool => 'Vivace Core in lockstep' === $result->title);

        $result = array_values($results)[0];
        self::assertSame(Status::Pass, $result->status);
        self::assertStringContainsString('Linked to checkouts: vivace-project/admin-bundle', $result->summary);
    }

    /**
     * @param array<string, string> $versions
     */
    private function healthyProject(array $versions = []): void
    {
        $packages = [];
        foreach (Vivace::CORE_PACKAGES as $package) {
            $packages[$package] = $versions[$package] ?? 'v1.0.0';
        }
        Fixtures::project($this->directory, $packages, [
            'vivace-project/admin-bundle' => ['php' => '^8.2', 'vivace-project/block-bundle' => '^1.0'],
        ], console: true);
        Fixtures::bundle($this->directory.'/vendor/vivace-project/admin-bundle', 'VivaceAdminBundle');
        (new Filesystem())->mkdir($this->directory.'/public/bundles/vivaceadmin');
    }
}
