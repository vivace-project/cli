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
use Vivace\Migrator\Git\Git;

/**
 * The changelogs of a release, from the commits of a monorepo like the core and of a repository of one package.
 */
final class ChangelogCommandTest extends CliTestCase
{
    private Git $git;

    public function testTheMonorepoGetsAChangelogPerPackageFromTheSubjects(): void
    {
        $this->monorepo();
        $this->commit(['packages/foo-bundle/src/Widget.php' => "<?php // widget\n"], '[FooBundle] Add a widget to the dashboard');
        $this->commit(['packages/foo-bundle/src/Widget.php' => "<?php // fixed\n"], '[FooBundle] Fix the title of the widget.');
        $this->commit(['packages/bar/src/Option.php' => "<?php // old\n"], '[Bar] Deprecate the old option');
        $this->commit(['packages/foo-bundle/src/Bar.php' => "<?php\n", 'packages/bar/src/Foo.php' => "<?php\n"], '[FooBundle][Bar] Keep the order of the rows');
        $this->commit(['packages/foo-bundle/tests/WidgetTest.php' => "<?php // test\n"], '[FooBundle] Repair a test');
        $this->commit(['packages/foo-bundle/doc/index.rst' => "Foo\n===\n"], '[FooBundle] Document the widget');
        $this->commit(['.github/workflows/ci.yml' => "on: push\n"], 'Run the checks on push');

        $tester = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0'], $this->directory.'/repo/packages/foo-bundle');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $foo = (string) file_get_contents($this->directory.'/repo/packages/foo-bundle/CHANGELOG.md');
        self::assertStringStartsWith("# Changelog\n\nThe changes of `vivace-project/foo-bundle` by release. The packages of Vivace Core are developed in\n[vivace-project/core](https://github.com/vivace-project/core) and released together.\n\n## 1.1.0\n\n### Added\n\n- Add a widget to the dashboard ([", $foo);
        self::assertMatchesRegularExpression('~### Fixed\n\n- Fix the title of the widget \(\[[0-9a-f]{7}\]\(https://github\.com/vivace-project/core/commit/[0-9a-f]{40}\)\)\n- Keep the order of the rows~', $foo);
        self::assertStringNotContainsString('Repair a test', $foo);
        self::assertStringNotContainsString('Document the widget', $foo);
        self::assertStringNotContainsString('Run the checks', $foo);

        $bar = (string) file_get_contents($this->directory.'/repo/packages/bar/CHANGELOG.md');
        self::assertStringContainsString("### Deprecated\n\n- Deprecate the old option ([", $bar);
        self::assertStringContainsString("### Fixed\n\n- Keep the order of the rows ([", $bar);

        self::assertStringContainsString("## 1.1.0\n\nNo changes in this package; the packages of Vivace Core are released together.\n", (string) file_get_contents($this->directory.'/repo/packages/baz/CHANGELOG.md'));
    }

    public function testATrailerOrTheEntriesOverrideTheSubject(): void
    {
        $this->monorepo();
        $this->commit(['packages/foo-bundle/src/A.php' => "<?php\n"], "[FooBundle] Escape the title\n\nThe title came from the request.\n\nChangelog: Security");
        $this->commit(['packages/foo-bundle/src/B.php' => "<?php\n"], "[FooBundle] Rename an internal method\n\nChangelog: none");
        $this->commit(['packages/foo-bundle/src/C.php' => "<?php\n"], "[FooBundle] Make the widget configurable\n\nChangelog: Added: Option widget.size\nChangelog: Deprecated: Option widget.width, use widget.size");
        $byCommit = $this->commit(['packages/foo-bundle/src/D.php' => "<?php\n"], '[FooBundle] Stop the widget from loading twice');
        $this->commit(['packages/foo-bundle/src/E.php' => "<?php\n"], "[FooBundle] Port a patch\n\nPatch-ID: foo-01-cache");
        $this->commit(['packages/foo-bundle/src/F.php' => "<?php\n"], "[FooBundle] Port a patch that only renames\n\nPatch-ID: foo-02-rename");
        $this->commit(['packages/foo-bundle/doc/widget.rst' => "Widget\n======\n"], "[FooBundle] Document the widget\n\nChangelog: Added: Documentation of the widget");
        $docs = $this->commit(['packages/foo-bundle/doc/index.rst' => "Foo\n===\n"], '[FooBundle] Start the documentation');
        $this->commit(['packages/foo-bundle/doc/other.rst' => "Other\n=====\n"], '[FooBundle] Document something else');
        $entries = $this->directory.'/entries.json';
        file_put_contents($entries, (string) json_encode([
            $byCommit => [['category' => 'Changed', 'text' => 'The widget loads once per page']],
            'foo-01-cache' => [['category' => 'Fixed', 'text' => 'Stale widgets after a deploy']],
            'foo-02-rename' => [],
            $docs => [['category' => 'Added', 'text' => 'Documentation on docs.vivace-project.org']],
        ]));

        $tester = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', '--entries' => $entries, '--dry-run' => true], $this->directory.'/repo');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $display = $tester->getDisplay();
        self::assertStringContainsString("### Added\n\n- Option widget.size ([", $display);
        self::assertStringContainsString("### Changed\n\n- The widget loads once per page ([", $display);
        self::assertStringContainsString("### Deprecated\n\n- Option widget.width, use widget.size ([", $display);
        self::assertStringContainsString("### Fixed\n\n- Stale widgets after a deploy ([", $display);
        self::assertStringContainsString("### Security\n\n- Escape the title ([", $display);
        self::assertStringNotContainsString('Rename an internal method', $display);
        self::assertStringNotContainsString('only renames', $display);
        // given on purpose, a commit of documentation counts; without, the files decide
        self::assertStringContainsString('- Documentation of the widget ([', $display);
        self::assertStringContainsString('- Documentation on docs.vivace-project.org ([', $display);
        self::assertStringNotContainsString('Document something else', $display);
        self::assertFileDoesNotExist($this->directory.'/repo/packages/foo-bundle/CHANGELOG.md', 'a dry run writes nothing');
    }

    public function testARepositoryOfOnePackageGetsOneChangelogAndASecondRunWritesTheSameFile(): void
    {
        $this->repository(['composer.json' => "{\"name\": \"vivace-project/baz-bundle\"}\n", '.gitattributes' => "/tests export-ignore\n/bin export-ignore\n", 'src/Baz.php' => "<?php\n"]);
        file_put_contents($this->directory.'/repo/CHANGELOG.md', "# Changelog\n\nThe changes of `vivace-project/baz-bundle` by release.\n\n## 1.0.0\n\nFirst release.\n");
        $this->git->run('add', '--all');
        $this->git->run('commit', '--quiet', '-m', 'Add the changelog');
        $this->git->run('tag', 'v1.0.0');
        $this->commit(['src/Baz.php' => "<?php // fixed\n"], 'Keep the sidebar state after a reload');
        $this->commit(['tests/BazTest.php' => "<?php\n", 'bin/screenshots.mjs' => "// tool\n"], 'Take the screenshots again');
        $this->commit(['README.md' => "# Baz\n"], 'Explain the options in the README');

        // a section of the same version from an earlier run, still with a date, as the first version of the command wrote it
        file_put_contents($this->directory.'/repo/CHANGELOG.md', str_replace('## 1.0.0', "## 1.0.1 - 2026-12-11\n\n### Fixed\n\n- An entry of an earlier run\n\n## 1.0.0", (string) file_get_contents($this->directory.'/repo/CHANGELOG.md')));

        $run = fn () => $this->runCommand(['command' => 'release:changelog', 'version' => '1.0.1', '--repository' => 'https://github.com/vivace-project/baz-bundle'], $this->directory.'/repo');
        $tester = $run();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $first = (string) file_get_contents($this->directory.'/repo/CHANGELOG.md');
        $again = $run();
        self::assertSame(0, $again->getStatusCode(), $again->getDisplay());

        self::assertSame($first, file_get_contents($this->directory.'/repo/CHANGELOG.md'));
        self::assertMatchesRegularExpression("#^\\# Changelog\n\nThe changes of `vivace-project/baz-bundle` by release\\.\n\n\\#\\# 1\\.0\\.1\n\n\\#\\#\\# Fixed\n\n- Keep the sidebar state after a reload \\(\\[[0-9a-f]{7}\\]\\(https://github\\.com/vivace-project/baz-bundle/commit/[0-9a-f]{40}\\)\\)\n\n\\#\\# 1\\.0\\.0\n\nFirst release\\.\n$#", $first);
    }

    /**
     * The changelog of a repository that had none yet, written release by release: the first release says so, and a
     * release whose tag exists takes the commits since the release before it, not since its own tag.
     */
    public function testTheFirstReleaseAndAReleaseThatIsTaggedAlready(): void
    {
        $this->repository(['composer.json' => "{\"name\": \"vivace-project/qux\"}\n", 'src/Qux.php' => "<?php\n"]);
        $this->git->run('tag', 'v1.0.0');
        $this->commit(['src/Qux.php' => "<?php // fixed\n"], 'Keep the order of the options');
        $this->git->run('tag', 'v1.0.1');
        $repository = ['--repository' => 'https://github.com/vivace-project/qux'];

        $first = $this->runCommand(['command' => 'release:changelog', 'version' => '1.0.0', '--to' => 'v1.0.0', ...$repository], $this->directory.'/repo');
        self::assertSame(0, $first->getStatusCode(), $first->getDisplay());
        self::assertStringContainsString('CHANGELOG.md: 1.0.0, the first release', $first->getDisplay());
        $second = $this->runCommand(['command' => 'release:changelog', 'version' => '1.0.1', '--to' => 'v1.0.1', ...$repository], $this->directory.'/repo');
        self::assertSame(0, $second->getStatusCode(), $second->getDisplay());
        self::assertStringContainsString('CHANGELOG.md: 1.0.1, from v1.0.0', $second->getDisplay());

        self::assertMatchesRegularExpression('~^# Changelog\n\nThe changes of `vivace-project/qux` by release\.\n\n## 1\.0\.1\n\n### Fixed\n\n- Keep the order of the options \(\[[0-9a-f]{7}\]\(https://github\.com/vivace-project/qux/commit/[0-9a-f]{40}\)\)\n\n## 1\.0\.0\n\nFirst release\.\n$~', (string) file_get_contents($this->directory.'/repo/CHANGELOG.md'));
    }

    public function testItIsHiddenFromTheListButHasItsHelp(): void
    {
        self::assertStringNotContainsString('release:changelog', $this->runCommand(['command' => 'list'])->getDisplay());
        self::assertStringContainsString('vivace release:changelog 1.2.0 --dry-run', $this->runCommand(['command' => 'help', 'command_name' => 'release:changelog'])->getDisplay());
    }

    public function testAnUnknownPackageAndAWrongVersionStopIt(): void
    {
        $this->monorepo();
        $this->commit(['packages/foo-bundle/src/A.php' => "<?php\n"], '[Qux] Fix a package that does not exist');

        $unknown = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0'], $this->directory.'/repo');
        self::assertSame(1, $unknown->getStatusCode());
        self::assertStringContainsString('names "Qux", which is no package of packages/', self::display($unknown));

        self::assertSame(2, $this->runCommand(['command' => 'release:changelog', 'version' => 'next'], $this->directory.'/repo')->getStatusCode());
    }

    /**
     * A monorepo like the core with three packages and the release v1.0.0, its remote origin on GitHub.
     */
    private function monorepo(): void
    {
        $attributes = "/.* export-ignore\n*.md export-ignore\n/README.md -export-ignore\n/CHANGELOG.md -export-ignore\n/tests export-ignore\n/doc/** -export-ignore\n";
        $files = [];
        foreach (['foo-bundle' => 'FooBundle', 'bar' => 'Bar', 'baz' => 'Baz'] as $directory => $component) {
            $files["packages/$directory/composer.json"] = (string) json_encode(['name' => "vivace-project/$directory", 'autoload' => ['psr-4' => ["Vivace\\$component\\" => 'src/']]]);
            $files["packages/$directory/.gitattributes"] = $attributes;
            $files["packages/$directory/src/.gitkeep"] = '';
        }
        $this->repository($files);
        $this->git->run('remote', 'add', 'origin', 'git@github.com:vivace-project/core.git');
        $this->git->run('tag', 'v1.0.0');
    }

    /**
     * @param array<string, string> $files
     */
    private function repository(array $files): void
    {
        $this->git = (new Git($this->directory.'/repo'))->withEnv([
            'GIT_AUTHOR_NAME' => 'Test', 'GIT_AUTHOR_EMAIL' => 'test@example.com',
            'GIT_COMMITTER_NAME' => 'Test', 'GIT_COMMITTER_EMAIL' => 'test@example.com',
        ]);
        (new Filesystem())->mkdir($this->directory.'/repo');
        $this->git->run('init', '--quiet', '--initial-branch=main');
        $this->commit($files, 'Start the repository');
    }

    /**
     * @param array<string, string> $files
     *
     * @return string the commit
     */
    private function commit(array $files, string $message): string
    {
        foreach ($files as $path => $content) {
            (new Filesystem())->dumpFile($this->directory.'/repo/'.$path, $content);
        }
        $this->git->run('add', '--all');
        $this->git->run('commit', '--quiet', '-m', $message);

        return $this->git->run('rev-parse', 'HEAD');
    }
}
