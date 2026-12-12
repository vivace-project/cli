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

/**
 * The repository files of a bundle outside the core, a tool of the maintainers that "list" does not show.
 */
final class BundleInitCommandTest extends CliTestCase
{
    private const VALUES = [
        '--package' => 'theme-bundle',
        '--description' => 'Themes for the Vivace admin',
        '--year' => '2026',
    ];

    public function testTheHelpDescribesTheCommand(): void
    {
        $tester = $this->runCommand(['command' => 'help', 'command_name' => 'bundle:init']);

        self::assertSame(0, $tester->getStatusCode());
        $display = self::display($tester);
        foreach (['--target', '--package', '--namespace', '--description', '--year', '--release-line', '--force'] as $option) {
            self::assertStringContainsString($option, $display);
        }
        self::assertStringContainsString('vivace bundle:init --target=../theme-bundle --package=theme-bundle --year=2026', $display);
        self::assertStringContainsString('0.9.x', $display);
    }

    public function testItIsHiddenFromTheList(): void
    {
        $tester = $this->runCommand(['command' => 'list', '--raw' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringNotContainsString('bundle:init', $tester->getDisplay());
    }

    public function testItWritesTheFilesAndASecondRunChangesNothing(): void
    {
        $workingDirectory = $this->directory.'/workspace/cli';
        (new Filesystem())->mkdir($workingDirectory);

        // a relative target is relative to the working directory
        $tester = $this->runCommand(['command' => 'bundle:init', '--target' => '../theme-bundle'] + self::VALUES, $workingDirectory);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $target = $this->directory.'/workspace/theme-bundle';
        self::assertStringContainsString('vivace-project/theme-bundle in '.$target.': 17 created, 0 overwritten, 0 unchanged.', self::display($tester));
        self::assertStringContainsString('Next: the bundle class Vivace\ThemeBundle\VivaceThemeBundle in src/', self::display($tester));
        self::assertMatchesRegularExpression('/^ +\.github\/workflows\/ci\.yml +created +$/m', $tester->getDisplay());
        self::assertFileExists($target.'/.gitattributes');
        self::assertFileExists($target.'/.github/SECURITY.md');
        self::assertStringContainsString('"dev-main": "1.x-dev"', (string) file_get_contents($target.'/composer.json'));
        // an old time of modification, which a file written again would lose
        foreach (array_keys($this->snapshot($target)) as $path) {
            touch($target.'/'.$path, 1000000000);
        }
        $files = $this->snapshot($target);

        $tester = $this->runCommand(['command' => 'bundle:init', '--target' => '../theme-bundle'] + self::VALUES, $workingDirectory);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString(': 0 created, 0 overwritten, 17 unchanged.', self::display($tester));
        self::assertSame($files, $this->snapshot($target));
    }

    public function testFilesWithDifferentContentNeedForce(): void
    {
        $target = $this->directory.'/theme-bundle';
        $filesystem = new Filesystem();
        $filesystem->dumpFile($target.'/LICENSE', "Own license\n");
        $filesystem->dumpFile($target.'/src/VivaceThemeBundle.php', "<?php\n");

        $tester = $this->runCommand(['command' => 'bundle:init', '--target' => $target, '--release-line' => '0.9.x'] + self::VALUES);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('already contains LICENSE with different content; nothing was written. Use --force to overwrite these files.', self::display($tester));
        self::assertSame("Own license\n", file_get_contents($target.'/LICENSE'));
        self::assertFileDoesNotExist($target.'/README.md');

        $tester = $this->runCommand(['command' => 'bundle:init', '--target' => $target, '--release-line' => '0.9.x', '--force' => true] + self::VALUES);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString(': 16 created, 1 overwritten, 0 unchanged.', self::display($tester));
        self::assertStringContainsString('Copyright (c) 2026 Byteworks GmbH', (string) file_get_contents($target.'/LICENSE'));
        self::assertStringContainsString('"dev-main": "0.9.x-dev"', (string) file_get_contents($target.'/composer.json'));
        self::assertStringContainsString('| 0.9.x | yes |', (string) file_get_contents($target.'/.github/SECURITY.md'));
        self::assertSame("<?php\n", file_get_contents($target.'/src/VivaceThemeBundle.php'));
    }

    public function testMissingOrInvalidValuesWriteNothing(): void
    {
        $tester = $this->runCommand(['command' => 'bundle:init', '--package' => 'theme-bundle']);

        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('Missing options: --target, --description, --year.', self::display($tester));

        $tester = $this->runCommand(['command' => 'bundle:init', '--target' => 'theme-bundle', '--release-line' => '0.9'] + self::VALUES);

        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('Invalid release line "0.9"', self::display($tester));
        self::assertDirectoryDoesNotExist($this->directory.'/theme-bundle');
    }

    /**
     * @return array<string, string> path => time of modification and content of every file below $directory
     */
    private function snapshot(string $directory): array
    {
        clearstatcache();
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            $files[substr($file->getPathname(), \strlen($directory) + 1)] = $file->getMTime().' '.file_get_contents($file->getPathname());
        }
        ksort($files);

        return $files;
    }
}
