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
        $this->commit(['packages/foo-bundle/doc/index.rst' => "Foo\n===\n", 'packages/foo-bundle/tests/IndexTest.php' => "<?php\n"], '[FooBundle] Document the widget');
        $this->commit(['packages/foo-bundle/src/Size.php' => "<?php\n", 'packages/foo-bundle/doc/size.rst' => "Size\n====\n"], '[FooBundle] Add a size to the widget');
        $this->commit(['packages/foo-bundle/README.md' => "# Foo\n"], '[FooBundle] Explain the widget in the README');
        $this->commit(['.github/workflows/ci.yml' => "on: push\n"], 'Run the checks on push');

        $tester = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0'], $this->directory.'/repo/packages/foo-bundle');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $foo = (string) file_get_contents($this->directory.'/repo/packages/foo-bundle/CHANGELOG.md');
        self::assertStringStartsWith("# Changelog\n\nThe changes of `vivace-project/foo-bundle` by release. The packages of Vivace Core are developed in\n[vivace-project/core](https://github.com/vivace-project/core) and released together.\n\n## 1.1.0\n\n### Added\n\n- Add a widget to the dashboard ([", $foo);
        self::assertMatchesRegularExpression('~### Fixed\n\n- Fix the title of the widget \(\[[0-9a-f]{7}\]\(https://github\.com/vivace-project/core/commit/[0-9a-f]{40}\)\)\n- Keep the order of the rows~', $foo);
        self::assertStringNotContainsString('Repair a test', $foo);
        self::assertStringNotContainsString('Run the checks', $foo);
        self::assertStringNotContainsString('in the README', $foo, 'the Markdown files at the root of a package tell, they do not change');
        // the documentation of the package alone is an entry of its own category, the last one; with code, the code decides
        self::assertMatchesRegularExpression('~\n### Documentation\n\n- Document the widget \(\[[0-9a-f]{7}\]\([^)]+\)\)\n\n<!-- release:changelog [0-9a-f]{40} -->\n~', $foo);
        self::assertMatchesRegularExpression('~### Added\n\n- Add a widget to the dashboard \([^\n]+\n- Add a size to the widget \(~', $foo);

        $bar = (string) file_get_contents($this->directory.'/repo/packages/bar/CHANGELOG.md');
        self::assertStringContainsString("### Deprecated\n\n- Deprecate the old option ([", $bar);
        self::assertStringContainsString("### Fixed\n\n- Keep the order of the rows ([", $bar);
        self::assertStringNotContainsString('### Documentation', $bar);

        // in the core, a package without changes is no mistake: the packages are released together
        self::assertStringContainsString("## 1.1.0\n\nNo changes in this package; the packages of Vivace Core are released together.\n", (string) file_get_contents($this->directory.'/repo/packages/baz/CHANGELOG.md'));
        self::assertStringNotContainsString('WARNING', $tester->getDisplay());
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
        $this->commit(['packages/foo-bundle/src/G.php' => "<?php\n"], "[FooBundle] Describe the options in the reference\n\nChangelog: Documentation");
        $glossary = $this->commit(['packages/foo-bundle/src/H.php' => "<?php\n"], '[FooBundle] Name the terms');
        $entries = $this->directory.'/entries.json';
        file_put_contents($entries, (string) json_encode([
            $byCommit => [['category' => 'Changed', 'text' => 'The widget loads once per page']],
            'foo-01-cache' => [['category' => 'Fixed', 'text' => 'Stale widgets after a deploy']],
            'foo-02-rename' => [],
            $docs => [['category' => 'Added', 'text' => 'Documentation on docs.vivace-project.org']],
            $glossary => [['category' => 'Documentation', 'text' => 'A glossary of the terms']],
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
        // given on purpose, the category of a commit of documentation is the one given; without, the files decide
        self::assertStringContainsString('- Documentation of the widget ([', $display);
        self::assertStringContainsString('- Documentation on docs.vivace-project.org ([', $display);
        self::assertMatchesRegularExpression('~### Documentation\n\n- Document something else \([^\n]+\n- Describe the options in the reference \([^\n]+\n- A glossary of the terms \([^\n]+\n\n<!-- release:changelog ~', $display);
        self::assertFileDoesNotExist($this->directory.'/repo/packages/foo-bundle/CHANGELOG.md', 'a dry run writes nothing');
    }

    /**
     * A squash commit of GitHub, with the commits of the pull request in its body as the setting COMMIT_MESSAGES writes
     * them, gives an entry per commit; the number of a pull request at the end of a subject becomes a link.
     */
    public function testASquashCommitGivesAnEntryPerCommitAndLinksThePullRequest(): void
    {
        $this->repository(['composer.json' => "{\"name\": \"vivace-project/qux\"}\n", 'src/Qux.php' => "<?php\n"]);
        $this->git->run('tag', 'v1.0.0');
        $squash = $this->commit(['src/Gate.php' => "<?php\n", 'src/Route.php' => "<?php\n"], <<<'MESSAGE'
            Feature/command admin route gates (#1)

            * Gate console commands and admins, add json_env and debug:feature-flags

            A feature that was off left its console commands and its admins usable:
            the attributes gated HTTP controllers only.

            * Add route resolvers and the gate of the routes before the firewall

            The routes of other packages cannot name the features of a project. A
            resolver adds conditions to routes by a rule of the project, for example:

            * every route of a module
            * every route below a path

            * Rename an internal method

            Changelog: none

            * Escape the names of the features in the profiler

            Changelog: Security

            ---------

            Co-authored-by: Someone <someone@example.com>
            MESSAGE);
        $single = $this->commit(['src/Card.php' => "<?php\n"], "Fill the mosaic card with a picture of any shape (#5)\n\nThe wrapper now takes the height of the card.");
        $plain = $this->commit(['src/Sidebar.php' => "<?php\n"], 'Keep the sidebar open');

        $tester = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', '--repository' => 'https://github.com/vivace-project/qux', '--dry-run' => true], $this->directory.'/repo');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $link = static fn (string $commit, ?int $pullRequest = null): string => (null === $pullRequest ? '' : \sprintf('[#%d](https://github.com/vivace-project/qux/pull/%1$d), ', $pullRequest))
            .\sprintf('[%s](https://github.com/vivace-project/qux/commit/%s)', substr($commit, 0, 7), $commit);
        self::assertStringContainsString(<<<SECTION
            CHANGELOG.md

            ## 1.1.0

            ### Added

            - Add route resolvers and the gate of the routes before the firewall ({$link($squash, 1)})

            ### Fixed

            - Gate console commands and admins, add json_env and debug:feature-flags ({$link($squash, 1)})
            - Fill the mosaic card with a picture of any shape ({$link($single, 5)})
            - Keep the sidebar open ({$link($plain)})

            ### Security

            - Escape the names of the features in the profiler ({$link($squash, 1)})

            <!-- release:changelog $plain -->
            SECTION, $tester->getDisplay());
        self::assertStringNotContainsString('Feature/command', $tester->getDisplay(), 'the title of the pull request is no entry');
        self::assertStringNotContainsString('Rename an internal method', $tester->getDisplay());
        self::assertStringNotContainsString('every route of a module', $tester->getDisplay(), 'a list in the body of a commit is no commit');
    }

    /**
     * In the monorepo, a commit of a squash commit names its packages, or has those of the squash commit.
     */
    public function testTheCommitsOfASquashCommitInTheMonorepoHaveTheirPackages(): void
    {
        $this->monorepo();
        $this->commit(['packages/foo-bundle/src/W.php' => "<?php\n", 'packages/bar/src/O.php' => "<?php\n"], "[FooBundle] Widgets in any order (#3)\n\n* Keep the order of the widgets\n\n* [Bar] Add an option for the order\n\nThe option is off by default.");
        $this->commit(['packages/foo-bundle/src/S.php' => "<?php\n", '.github/workflows/ci.yml' => "on: push\n"], "Feature/sort (#4)\n\n* [FooBundle] Sort the widgets by name\n\n* Run the checks on push");

        $tester = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0'], $this->directory.'/repo');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $foo = (string) file_get_contents($this->directory.'/repo/packages/foo-bundle/CHANGELOG.md');
        self::assertMatchesRegularExpression('~### Fixed\n\n- Keep the order of the widgets \(\[\#3\]\(https://github\.com/vivace-project/core/pull/3\), \[[0-9a-f]{7}\]\(https://github\.com/vivace-project/core/commit/[0-9a-f]{40}\)\)\n- Sort the widgets by name \(\[\#4\]\(https://github\.com/vivace-project/core/pull/4\), ~', $foo);
        self::assertStringNotContainsString('Add an option for the order', $foo);
        self::assertStringNotContainsString('Widgets in any order', $foo);
        self::assertStringContainsString("### Added\n\n- Add an option for the order ([#3](https://github.com/vivace-project/core/pull/3), [", (string) file_get_contents($this->directory.'/repo/packages/bar/CHANGELOG.md'));
        self::assertStringNotContainsString('Run the checks', $foo.file_get_contents($this->directory.'/repo/packages/bar/CHANGELOG.md'));
    }

    /**
     * The entries that are Fixed only by default, because neither a trailer, nor --entries, nor the first word gives
     * a category, are listed for the review before the tag, by a run and by a dry run.
     */
    public function testTheRunListsTheEntriesWithAGuessedCategory(): void
    {
        $this->repository(['composer.json' => "{\"name\": \"vivace-project/qux\"}\n", 'src/Qux.php' => "<?php\n"]);
        $this->git->run('tag', 'v1.0.0');
        $keep = $this->commit(['src/A.php' => "<?php\n"], 'Keep the sidebar state after a reload');
        $this->commit(['src/B.php' => "<?php\n"], 'Fix the title of the widget');
        $this->commit(['src/C.php' => "<?php\n"], 'Implement the export of the widgets');
        $this->commit(['src/D.php' => "<?php\n"], "Escape the title of the widget\n\nChangelog: Security");
        $show = $this->commit(['src/E.php' => "<?php\n"], 'Show the <select> of the widget');
        $doc = $this->commit(['doc/widget.rst' => "Widget\n======\n"], 'Describe the widget');
        $run = fn (bool $dryRun = false) => $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', '--repository' => 'https://github.com/vivace-project/qux', '--dry-run' => $dryRun], $this->directory.'/repo');
        $report = \sprintf("  2 of 6 entries have a guessed category, Fixed by default (no trailer, no --entries, no known first word):\n  - Keep the sidebar state after a reload (%s)\n  - Show the <select> of the widget (%s)\n", substr($keep, 0, 7), substr($show, 0, 7));

        $dry = $run(true);
        self::assertSame(0, $dry->getStatusCode(), $dry->getDisplay());
        self::assertStringContainsString(" -->\n\n".$report, $dry->getDisplay());
        self::assertStringContainsString("### Added\n\n- Implement the export of the widgets ([", $dry->getDisplay());
        self::assertStringContainsString("### Fixed\n\n- Keep the sidebar state after a reload ([", $dry->getDisplay());
        self::assertStringContainsString('- Show the <select> of the widget ([', $dry->getDisplay());
        self::assertStringContainsString("### Documentation\n\n- Describe the widget ([", $dry->getDisplay());

        $tester = $run();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString("CHANGELOG.md: 1.1.0, from v1.0.0\n".$report, $tester->getDisplay());

        // a later run lists the guesses among its new entries
        $this->commit(['src/F.php' => "<?php\n"], 'Add a title to the widget');
        $later = $this->commit(['src/G.php' => "<?php\n"], 'Only load the widget once');
        $again = $run();
        self::assertStringContainsString(\sprintf("CHANGELOG.md: 1.1.0, 2 new entries since %s\n  1 of 2 entries has a guessed category, Fixed by default (no trailer, no --entries, no known first word):\n  - Only load the widget once (%s)\n", substr($doc, 0, 7), substr($later, 0, 7)), $again->getDisplay());
    }

    /**
     * A section without entries in a repository of one package is probably a mistake: the run warns, also a dry run,
     * until there are entries or a text of its own.
     */
    public function testARepositoryOfOnePackageWarnsAboutASectionWithoutEntries(): void
    {
        $this->repository(['composer.json' => "{\"name\": \"vivace-project/qux\"}\n", '.gitattributes' => "/tests export-ignore\n", 'src/Qux.php' => "<?php\n"]);
        $this->git->run('tag', 'v1.0.0');
        $this->commit(['README.md' => "# Qux\n", 'tests/QuxTest.php' => "<?php\n"], 'Explain the options');
        $run = fn (bool $dryRun = false) => $this->runCommand(['command' => 'release:changelog', 'version' => '1.0.1', '--repository' => 'https://github.com/vivace-project/qux', '--dry-run' => $dryRun], $this->directory.'/repo');
        $warning = '[WARNING] The section 1.0.1 of CHANGELOG.md has no entries ("No changes."): a release without changes is probably a mistake.';

        $dry = $run(true);
        self::assertSame(0, $dry->getStatusCode(), $dry->getDisplay());
        self::assertStringContainsString($warning, self::display($dry));
        $tester = $run();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($warning, self::display($tester));
        self::assertStringContainsString("## 1.0.1\n\nNo changes.\n\n<!-- release:changelog ", (string) file_get_contents($this->directory.'/repo/CHANGELOG.md'));
        self::assertStringContainsString($warning, self::display($run()), 'still nothing');

        // a text of its own instead
        $file = $this->directory.'/repo/CHANGELOG.md';
        file_put_contents($file, str_replace("\nNo changes.\n", "\nThe documentation of the options only.\n", (string) file_get_contents($file)));
        self::assertStringNotContainsString('WARNING', $run()->getDisplay());
    }

    /**
     * A section of an earlier version of this command, without a mark, is written anew only with --force; then a
     * second run finds nothing new and leaves the file as it is.
     */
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
        file_put_contents($this->directory.'/repo/CHANGELOG.md', str_replace('## 1.0.0', "## 1.0.1 - 2026-12-11\n\n### Fixed\n\n- An entry of an earlier run\n\n## 1.0.0", (string) file_get_contents($this->directory.'/repo/CHANGELOG.md')));

        $run = fn (bool $force = false) => $this->runCommand(['command' => 'release:changelog', 'version' => '1.0.1', '--repository' => 'https://github.com/vivace-project/baz-bundle', '--force' => $force], $this->directory.'/repo');
        $unmarked = $run();
        self::assertSame(1, $unmarked->getStatusCode());
        self::assertStringContainsString('CHANGELOG.md has a section 1.0.1 without the mark of this command: edit it by hand, or write it anew with --force.', self::display($unmarked));

        $forced = $run(true);
        self::assertSame(0, $forced->getStatusCode(), $forced->getDisplay());
        $first = (string) file_get_contents($this->directory.'/repo/CHANGELOG.md');
        $again = $run();
        self::assertSame(0, $again->getStatusCode(), $again->getDisplay());
        self::assertStringContainsString('CHANGELOG.md: 1.0.1, nothing new since', $again->getDisplay());

        self::assertSame($first, file_get_contents($this->directory.'/repo/CHANGELOG.md'));
        self::assertMatchesRegularExpression('~^# Changelog\n\nThe changes of `vivace-project/baz-bundle` by release\.\n\n## 1\.0\.1\n\n### Fixed\n\n- Keep the sidebar state after a reload \(\[[0-9a-f]{7}\]\(https://github\.com/vivace-project/baz-bundle/commit/[0-9a-f]{40}\)\)\n\n<!-- release:changelog [0-9a-f]{40} -->\n\n## 1\.0\.0\n\nFirst release\.\n$~', $first);
    }

    /**
     * The changelog decides: a later run keeps what was changed in the section by hand and only adds the commits after
     * its mark, after the entries of their category or in a category of its own.
     */
    public function testWhatWasChangedByHandStaysAndALaterRunAddsTheNewCommits(): void
    {
        $this->repository(['composer.json' => "{\"name\": \"vivace-project/qux\"}\n", 'src/Qux.php' => "<?php\n"]);
        $this->git->run('tag', 'v1.0.0');
        $this->commit(['README.md' => "# Qux\n"], 'Explain the options');
        $repository = ['--repository' => 'https://github.com/vivace-project/qux'];
        $file = $this->directory.'/repo/CHANGELOG.md';

        // nothing to tell yet
        self::assertSame(0, $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', ...$repository], $this->directory.'/repo')->getStatusCode());
        self::assertStringContainsString("## 1.1.0\n\nNo changes.\n\n<!-- release:changelog ", (string) file_get_contents($file));

        // the first entries replace that
        $this->commit(['src/Qux.php' => "<?php // fixed\n"], 'Keep the order of the options');
        $this->commit(['src/Cache.php' => "<?php\n"], 'Cache the options');
        $this->commit(['src/Old.php' => "<?php\n"], 'Deprecate the old option');
        self::assertSame(0, $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', ...$repository], $this->directory.'/repo')->getStatusCode());
        $content = (string) file_get_contents($file);
        self::assertStringNotContainsString('No changes.', $content);

        // edited by hand: an entry rewritten, one moved, one removed, a line of its own
        $content = (string) preg_replace('/^- Keep the order of the options /m', '- Options keep the order they are configured in ', $content);
        $content = (string) preg_replace('/^- Cache the options .*\n/m', '', $content);
        $content = str_replace("### Deprecated\n\n", "### Deprecated\n\n- The `legacy` option, use `options` instead\n", $content);
        file_put_contents($file, $content);

        $this->commit(['src/Fix.php' => "<?php\n"], 'Accept an empty list of options');
        $this->commit(['src/New.php' => "<?php\n"], 'Add an option for the separator');
        $tester = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', ...$repository], $this->directory.'/repo');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('CHANGELOG.md: 1.1.0, 2 new entries since', $tester->getDisplay());
        $result = (string) file_get_contents($file);
        self::assertMatchesRegularExpression('~## 1\.1\.0\n\n### Added\n\n- Add an option for the separator \(\[[0-9a-f]{7}\]\([^)]+\)\)\n\n### Deprecated\n\n- The `legacy` option, use `options` instead\n- Deprecate the old option \(\[[0-9a-f]{7}\]\([^)]+\)\)\n\n### Fixed\n\n- Options keep the order they are configured in \(\[[0-9a-f]{7}\]\([^)]+\)\)\n- Accept an empty list of options \(\[[0-9a-f]{7}\]\([^)]+\)\)\n\n<!-- release:changelog ([0-9a-f]{40}) -->\n$~', $result);
        self::assertStringNotContainsString('Cache the options', $result, 'a removed entry stays removed');
        self::assertSame(1, substr_count($result, '<!-- release:changelog '));

        // the categories that are new to the section in their order: Documentation last, Security before it
        $run = fn () => $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', ...$repository], $this->directory.'/repo');
        $this->commit(['doc/options.rst' => "Options\n=======\n"], 'Describe the separator');
        $tester = $run();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->commit(['src/Escape.php' => "<?php\n"], "Escape the separator\n\nChangelog: Security");
        $tester = $run();
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $result = (string) file_get_contents($file);
        self::assertMatchesRegularExpression('~- Accept an empty list of options \(\[[0-9a-f]{7}\]\([^)]+\)\)\n\n### Security\n\n- Escape the separator \(\[[0-9a-f]{7}\]\([^)]+\)\)\n\n### Documentation\n\n- Describe the separator \(\[[0-9a-f]{7}\]\([^)]+\)\)\n\n<!-- release:changelog ([0-9a-f]{40}) -->\n$~', $result);
        self::assertStringContainsString('- Options keep the order they are configured in (', $result);

        // --force writes the section anew from the commits, without what was changed by hand
        $forced = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', '--force' => true, ...$repository], $this->directory.'/repo');
        self::assertSame(0, $forced->getStatusCode(), $forced->getDisplay());
        self::assertStringContainsString('CHANGELOG.md: 1.1.0, from v1.0.0', $forced->getDisplay());
        $result = (string) file_get_contents($file);
        self::assertStringContainsString('- Keep the order of the options (', $result);
        self::assertStringContainsString('- Cache the options (', $result);
        self::assertStringNotContainsString('Options keep the order', $result);
        self::assertStringNotContainsString('`legacy`', $result);
    }

    /**
     * A section written up to a commit that is not part of --to any more, after a rebase for example, is no base for
     * new entries: the run stops, --force writes it anew.
     */
    public function testASectionWrittenUpToACommitOutsideTheReleaseStopsTheRun(): void
    {
        $this->repository(['composer.json' => "{\"name\": \"vivace-project/qux\"}\n", 'src/Qux.php' => "<?php\n"]);
        $this->git->run('tag', 'v1.0.0');
        $gone = $this->commit(['src/A.php' => "<?php\n"], 'Keep the order of the options');
        $run = fn (bool $force = false) => $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0', '--repository' => 'https://github.com/vivace-project/qux', '--force' => $force], $this->directory.'/repo');
        self::assertSame(0, $run()->getStatusCode());

        // the changelog is not committed yet, so it stays
        $this->git->run('reset', '--quiet', '--hard', 'v1.0.0');
        $this->commit(['src/B.php' => "<?php\n"], 'Keep the options sorted');

        $tester = $run();
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString(\sprintf('The section 1.1.0 of CHANGELOG.md was written up to %s, which is not part of HEAD: write it anew with --force.', substr($gone, 0, 7)), self::display($tester));

        self::assertSame(0, $run(true)->getStatusCode());
        $content = (string) file_get_contents($this->directory.'/repo/CHANGELOG.md');
        self::assertStringContainsString('- Keep the options sorted (', $content);
        self::assertStringNotContainsString('Keep the order of the options', $content);
    }

    /**
     * The first release stays "First release." on a later run before its tag: the commits before it change nothing
     * that was released. The run only moves the mark.
     */
    public function testALaterRunOfTheFirstReleaseOnlyMovesTheMark(): void
    {
        $this->repository(['composer.json' => "{\"name\": \"vivace-project/qux\"}\n", 'src/Qux.php' => "<?php\n"]);
        $run = fn () => $this->runCommand(['command' => 'release:changelog', 'version' => '1.0.0', '--repository' => 'https://github.com/vivace-project/qux'], $this->directory.'/repo');
        self::assertSame(0, $run()->getStatusCode());
        $head = $this->commit(['src/A.php' => "<?php\n"], 'Keep the order of the options');

        $tester = $run();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('CHANGELOG.md: 1.0.0, the first release', $tester->getDisplay());
        self::assertStringEndsWith("## 1.0.0\n\nFirst release.\n\n<!-- release:changelog $head -->\n", (string) file_get_contents($this->directory.'/repo/CHANGELOG.md'));
        self::assertStringNotContainsString('WARNING', $tester->getDisplay());
    }

    /**
     * In the monorepo, the first entries of a package replace the text of a package without changes.
     */
    public function testTheFirstEntriesOfAPackageOfTheMonorepoReplaceItsPlaceholder(): void
    {
        $this->monorepo();
        $this->commit(['packages/foo-bundle/src/A.php' => "<?php\n"], '[FooBundle] Keep the order of the widgets');
        self::assertSame(0, $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0'], $this->directory.'/repo')->getStatusCode());
        $baz = $this->directory.'/repo/packages/baz/CHANGELOG.md';
        self::assertStringContainsString("## 1.1.0\n\nNo changes in this package; the packages of Vivace Core are released together.\n\n<!-- release:changelog ", (string) file_get_contents($baz));

        $this->commit(['packages/baz/doc/index.rst' => "Baz\n===\n"], '[Baz] Start the documentation');
        $tester = $this->runCommand(['command' => 'release:changelog', 'version' => '1.1.0'], $this->directory.'/repo');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('packages/baz/CHANGELOG.md: 1.1.0, 1 new entry since', $tester->getDisplay());
        self::assertStringContainsString('packages/foo-bundle/CHANGELOG.md: 1.1.0, nothing new since', $tester->getDisplay());
        self::assertMatchesRegularExpression('~## 1\.1\.0\n\n### Documentation\n\n- Start the documentation \(\[[0-9a-f]{7}\]\([^)]+\)\)\n\n<!-- release:changelog [0-9a-f]{40} -->\n$~', (string) file_get_contents($baz));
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

        self::assertMatchesRegularExpression('~^# Changelog\n\nThe changes of `vivace-project/qux` by release\.\n\n## 1\.0\.1\n\n### Fixed\n\n- Keep the order of the options \(\[[0-9a-f]{7}\]\(https://github\.com/vivace-project/qux/commit/[0-9a-f]{40}\)\)\n\n<!-- release:changelog [0-9a-f]{40} -->\n\n## 1\.0\.0\n\nFirst release\.\n\n<!-- release:changelog [0-9a-f]{40} -->\n$~', (string) file_get_contents($this->directory.'/repo/CHANGELOG.md'));
    }

    public function testItIsHiddenFromTheListButHasItsHelp(): void
    {
        self::assertStringNotContainsString('release:changelog', $this->runCommand(['command' => 'list'])->getDisplay());
        $help = self::display($this->runCommand(['command' => 'help', 'command_name' => 'release:changelog']));
        self::assertStringContainsString('vivace release:changelog 1.2.0 --dry-run', $help);
        self::assertStringContainsString('Added, Changed, Deprecated, Removed, Fixed, Security and Documentation', $help);
        self::assertStringContainsString('A squash commit of a pull request on GitHub', $help);
        self::assertStringContainsString('Every other entry is Fixed by default: a guess, which the run lists', $help);
        self::assertStringContainsString('In a repository of one package the run warns about it', $help);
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
