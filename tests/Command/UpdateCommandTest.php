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

final class UpdateCommandTest extends CliTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Fixtures::project($this->directory, [
            'vivace-project/admin-bundle' => 'v1.0.0',
            'vivace-project/admin-orm-bundle' => 'v1.0.0',
            'vivace-project/audit-bundle' => 'v1.0.0',
            'vivace-project/html-min' => 'v1.1.0',
        ]);
        $composer = Json::read($this->directory.'/composer.json');
        $composer['require-dev'] = ['vivace-project/migrator' => '^1.0'];
        Json::write($this->directory.'/composer.json', $composer);

        // the releases on Packagist
        $versions = [
            'vivace-project/admin-bundle' => ['2.x-dev', 'v2.0.0', 'v1.1.0', 'v2.1.0-RC1', 'v1.0.0', 'dev-main'],
            'vivace-project/audit-bundle' => ['v1.0.1', 'v1.0.0'],
            'vivace-project/html-min' => ['v1.1.0', 'v1.0.0'],
            'vivace-project/migrator' => ['v1.1.2', 'v1.0.0'],
        ];
        $this->processes->on(static function (array $command) use ($versions): ?ProcessResult {
            if ('show' !== ($command[1] ?? null)) {
                return null;
            }
            $package = (string) end($command);

            return new ProcessResult(0, (string) json_encode(['name' => $package, 'versions' => $versions[$package] ?? []]));
        });
    }

    public function testItRequiresTheNewestReleasesWithTheCoreInLockstep(): void
    {
        $tester = $this->runCommand(['command' => 'update']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $require = array_values(array_filter($this->processes->callsOf('composer'), static fn (array $call): bool => 'require' === $call['command'][1]));
        self::assertSame([
            ['composer', 'require', 'vivace-project/admin-bundle:^2.0', 'vivace-project/admin-orm-bundle:^2.0', 'vivace-project/audit-bundle:^1.0', '--with-all-dependencies'],
            ['composer', 'require', '--dev', 'vivace-project/migrator:^1.1', '--with-all-dependencies'],
        ], array_map(static fn (array $call): array => $call['command'], $require));
        // html-min is at its newest release already
        self::assertMatchesRegularExpression('#vivace-project/html-min v1\.1\.0 \^1\.0 v1\.1\.0 \^1\.1#', self::display($tester));
    }

    public function testADryRunChangesNothing(): void
    {
        $tester = $this->runCommand(['command' => 'update', '--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('composer require vivace-project/admin-bundle:^2.0', self::display($tester));
        self::assertSame([], array_filter($this->processes->callsOf('composer'), static fn (array $call): bool => 'require' === $call['command'][1]));
    }

    public function testNotInTheLocalMode(): void
    {
        file_put_contents($this->directory.'/composer.local.json', "{}\n");

        $tester = $this->runCommand(['command' => 'update']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Run "vivace dev:unlink" first', self::display($tester));
    }
}
