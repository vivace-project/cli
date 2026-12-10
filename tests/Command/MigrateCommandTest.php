<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Command;

use Vivace\Cli\Project\Json;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Tests\Support\Fixtures;

/**
 * The migrator comes with the CLI, so an application needs no development dependency for the move to Vivace.
 */
final class MigrateCommandTest extends CliTestCase
{
    public function testADryRunReportsTheMigrationOfAnApplication(): void
    {
        $application = $this->directory.'/app';
        Fixtures::gitInit($application);
        Json::write($application.'/composer.json', ['require' => ['sonata-project/admin-bundle' => '^4.0']]);
        file_put_contents($application.'/config.yaml', "sonata_admin:\n    title: Acme\n");
        exec('git -C '.escapeshellarg($application).' add -A && git -C '.escapeshellarg($application).' -c user.name=Test -c user.email=test@example.com commit -q -m Initial 2>&1');

        $tester = $this->runCommand(['command' => 'migrate', '--target' => $application, '--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('2 files changed', $tester->getDisplay());
        self::assertStringContainsString('sonata-project/admin-bundle ^4.0 => vivace-project/admin-bundle ^1.0', $tester->getDisplay());
        self::assertSame("sonata_admin:\n    title: Acme\n", file_get_contents($application.'/config.yaml'), 'a dry run changes nothing');
    }
}
