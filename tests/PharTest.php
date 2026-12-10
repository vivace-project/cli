<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Vivace\Cli\Project\Json;

/**
 * The built PHAR, as the CI and the release workflow test it: VIVACE_PHAR=build/vivace.phar vendor/bin/phpunit
 * --group phar. It must carry everything it needs, the rules of the migrator included.
 */
#[Group('phar')]
final class PharTest extends TestCase
{
    private string $phar;

    private string $directory;

    protected function setUp(): void
    {
        $phar = getenv('VIVACE_PHAR');
        if (!\is_string($phar) || !is_file($phar)) {
            self::markTestSkipped('VIVACE_PHAR does not name a built PHAR.');
        }
        $this->phar = (string) realpath($phar);
        $this->directory = (string) realpath(sys_get_temp_dir()).'/vivace-phar-test-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem())->remove($this->directory);
        }
    }

    public function testItListsItsCommandsAndKnowsItsVersion(): void
    {
        $list = $this->vivace(['list', '--raw']);
        foreach (['composer', 'console', 'doctor', 'dev:link', 'dev:status', 'dev:unlink', 'migrate', 'new', 'self-update'] as $command) {
            self::assertStringContainsString($command, $list);
        }

        $expected = getenv('VIVACE_VERSION');
        self::assertStringContainsString(\is_string($expected) && '' !== $expected ? $expected : 'Vivace CLI', $this->vivace(['--version']));
    }

    public function testTheMigratorRunsWithItsRules(): void
    {
        Json::write($this->directory.'/composer.json', ['require' => ['sonata-project/admin-bundle' => '^4.0']]);
        foreach ([['init', '-q'], ['add', '-A'], ['-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '-q', '-m', 'Initial']] as $arguments) {
            (new Process(['git', ...$arguments], $this->directory))->mustRun();
        }

        $report = $this->vivace(['migrate', '--target='.$this->directory, '--dry-run']);

        self::assertStringContainsString('sonata-project/admin-bundle ^4.0 => vivace-project/admin-bundle ^1.0', $report);
    }

    public function testItReadsAProject(): void
    {
        Json::write($this->directory.'/composer.json', ['name' => 'acme/app']);
        Json::write($this->directory.'/vendor/composer/installed.json', ['packages' => [['name' => 'vivace-project/html-min', 'version' => 'v1.0.0', 'version_normalized' => '1.0.0.0']]]);

        self::assertStringContainsString('vivace-project/html-min', $this->vivace(['dev:status']));
    }

    /**
     * @param list<string> $arguments
     */
    private function vivace(array $arguments): string
    {
        $process = new Process([\PHP_BINARY, $this->phar, ...$arguments, '--no-interaction'], $this->directory, ['COLUMNS' => '200']);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());

        return $process->getOutput();
    }
}
