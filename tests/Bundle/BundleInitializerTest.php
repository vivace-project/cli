<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Bundle;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Bundle\BundleException;
use Vivace\Cli\Bundle\BundleInitializer;
use Vivace\Cli\Bundle\BundleSpec;

/**
 * Works on the real templates in templates/bundle/, unless a test needs a broken template.
 */
final class BundleInitializerTest extends TestCase
{
    /**
     * The description of Vivace in the README of a bundle, as in the concept of Vivace.
     */
    private const VIVACE = 'a lean, independent open-source ecosystem for Symfony, built from selected Sonata components and maintained for the long term';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = (string) realpath(sys_get_temp_dir()).'/vivace-cli-bundle-'.bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testItWritesTheRepositoryFiles(): void
    {
        $statuses = (new BundleInitializer())->initialize($this->target(), $this->spec());

        self::assertSame([
            '.editorconfig',
            '.gitattributes',
            '.github/ISSUE_TEMPLATE/bug_report.yml',
            '.github/ISSUE_TEMPLATE/config.yml',
            '.github/ISSUE_TEMPLATE/feature_request.yml',
            '.github/PULL_REQUEST_TEMPLATE.md',
            '.github/SECURITY.md',
            '.github/dependabot.yml',
            '.github/workflows/ci.yml',
            '.gitignore',
            '.php-cs-fixer.dist.php',
            'CONTRIBUTING.md',
            'LICENSE',
            'README.md',
            'composer.json',
            'phpstan.dist.neon',
            'phpunit.xml.dist',
        ], array_keys($statuses));
        self::assertSame([BundleInitializer::CREATED], array_values(array_unique($statuses)));

        self::assertStringContainsString("\nCopyright (c) 2026 Byteworks GmbH\n", $this->read('LICENSE'));
        self::assertStringStartsWith("# vivace-project/theme-bundle\n\nThemes for the Vivace admin.\n", $this->read('README.md'));
        self::assertStringContainsString('Vivace\ThemeBundle\VivaceThemeBundle::class', $this->read('README.md'));
        self::assertStringContainsString('https://github.com/vivace-project/theme-bundle/security/advisories/new', $this->read('.github/SECURITY.md'));
        self::assertStringContainsString("| Version | Supported |\n|---|---|\n| 1.x | yes |\n", $this->read('.github/SECURITY.md'));
        self::assertStringContainsString('${{ github.ref }}', $this->read('.github/workflows/ci.yml'));
        self::assertStringContainsString("/.* export-ignore\n", $this->read('.gitattributes'));
        self::assertStringContainsString("/vendor/\n", $this->read('.gitignore'));

        $composer = $this->composer();
        self::assertSame('vivace-project/theme-bundle', $composer['name'] ?? null);
        self::assertSame('Themes for the Vivace admin', $composer['description'] ?? null);
        self::assertSame(['psr-4' => ['Vivace\ThemeBundle\\' => 'src/']], $composer['autoload'] ?? null);
        self::assertSame(['psr-4' => ['Vivace\ThemeBundle\Tests\\' => 'tests/']], $composer['autoload-dev'] ?? null);
        self::assertSame(['branch-alias' => ['dev-main' => '1.x-dev']], $composer['extra'] ?? null);

        foreach (array_keys($statuses) as $path) {
            self::assertDoesNotMatchRegularExpression('/(?<!\$)\{\{/', $this->read($path), $path.' contains a placeholder after rendering.');
        }
    }

    /**
     * A bundle before 1.0, as messenger-insight-bundle 0.9: the branch alias and the supported versions name the
     * minor version.
     */
    public function testAReleaseLineBefore1Point0(): void
    {
        (new BundleInitializer())->initialize($this->target(), BundleSpec::create('theme-bundle', null, 'Themes for the Vivace admin', '2026', '0.9.x'));

        self::assertSame(['branch-alias' => ['dev-main' => '0.9.x-dev']], $this->composer()['extra'] ?? null);
        self::assertStringContainsString("|---|---|\n| 0.9.x | yes |\n", $this->read('.github/SECURITY.md'));
    }

    /**
     * Bundles outside the core contain only new code: no code and no copyright notice from Sonata. The one mention
     * allowed is the description of Vivace in the README, which names where it comes from.
     */
    public function testTheTemplatesContainNothingFromSonata(): void
    {
        $templates = \dirname(__DIR__, 2).'/templates/bundle';
        foreach ((new BundleInitializer())->files() as $template) {
            $content = str_replace(self::VIVACE, '', (string) file_get_contents($templates.'/'.$template));
            self::assertStringNotContainsStringIgnoringCase('sonata', $content, $template);
            self::assertStringNotContainsStringIgnoringCase('rabaix', $content, $template);
        }
    }

    /**
     * git would read a .gitattributes or .gitignore in templates/ as rules for the CLI's own repository: the
     * export-ignore rules of the template would take the dot files out of the Composer package of the CLI.
     */
    public function testTheTemplatesHaveNoFileGitReads(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2).'/templates', \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            self::assertNotContains($file->getFilename(), ['.gitattributes', '.gitignore'], $file->getPathname());
        }

        self::assertSame('gitattributes', (new BundleInitializer())->files()['.gitattributes']);
        self::assertSame('gitignore', (new BundleInitializer())->files()['.gitignore']);
    }

    public function testASecondRunChangesNothing(): void
    {
        (new BundleInitializer())->initialize($this->target(), $this->spec());

        $statuses = (new BundleInitializer())->initialize($this->target(), $this->spec());

        self::assertSame([BundleInitializer::UNCHANGED], array_values(array_unique($statuses)));
    }

    public function testDifferentFilesAreKeptWithoutForce(): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->target().'/LICENSE', "Own license\n");
        $filesystem->dumpFile($this->target().'/.github/SECURITY.md', "Own policy\n");

        try {
            (new BundleInitializer())->initialize($this->target(), $this->spec());
            self::fail('Existing files with different content must stop the run.');
        } catch (BundleException $exception) {
            self::assertStringContainsString('.github/SECURITY.md, LICENSE with different content; nothing was written. Use --force', $exception->getMessage());
        }
        self::assertSame("Own license\n", $this->read('LICENSE'));
        self::assertFileDoesNotExist($this->target().'/README.md');
    }

    public function testForceOverwritesOnlyTheFilesOfTheTemplates(): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->target().'/LICENSE', "Own license\n");
        $filesystem->dumpFile($this->target().'/src/VivaceThemeBundle.php', "<?php\n");

        $statuses = (new BundleInitializer())->initialize($this->target(), $this->spec(), true);

        self::assertSame(BundleInitializer::OVERWRITTEN, $statuses['LICENSE']);
        self::assertSame(BundleInitializer::CREATED, $statuses['README.md']);
        self::assertStringContainsString('Byteworks GmbH', $this->read('LICENSE'));
        self::assertSame("<?php\n", $this->read('src/VivaceThemeBundle.php'));
    }

    public function testTheTargetMustBeADirectory(): void
    {
        file_put_contents($this->target(), "a file\n");

        $this->expectException(BundleException::class);
        $this->expectExceptionMessage('is not a directory');

        (new BundleInitializer())->initialize($this->target(), $this->spec());
    }

    public function testABrokenTemplateWritesNothing(): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->directory.'/templates/LICENSE', "Copyright (c) {{ year }} Byteworks GmbH\n");
        $filesystem->dumpFile($this->directory.'/templates/README.md', "# vivace-project/{{ packge }}\n");

        try {
            (new BundleInitializer($this->directory.'/templates'))->initialize($this->target(), $this->spec());
            self::fail('An unknown placeholder must stop the run.');
        } catch (BundleException $exception) {
            self::assertStringContainsString('Template "templates/bundle/README.md" contains the unknown placeholder "{{ packge }}"', $exception->getMessage());
        }
        self::assertDirectoryDoesNotExist($this->target());

        $filesystem->dumpFile($this->directory.'/templates/README.md', "# vivace-project/{{ package }}\n");
        $filesystem->dumpFile($this->directory.'/templates/composer.json', "{\"name\": \"vivace-project/{{ package }}\",}\n");

        $this->expectException(BundleException::class);
        $this->expectExceptionMessage('templates/bundle/composer.json is no valid JSON after rendering');

        (new BundleInitializer($this->directory.'/templates'))->initialize($this->target(), $this->spec());
    }

    private function spec(): BundleSpec
    {
        return BundleSpec::create('theme-bundle', null, 'Themes for the Vivace admin', '2026');
    }

    private function target(): string
    {
        return $this->directory.'/theme-bundle';
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($this->target().'/'.$path);
    }

    /**
     * @return array<mixed>
     */
    private function composer(): array
    {
        $composer = json_decode($this->read('composer.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);

        return $composer;
    }
}
