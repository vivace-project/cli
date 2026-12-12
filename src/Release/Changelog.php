<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Release;

use Vivace\Migrator\Git\Git;

/**
 * The section of a release in the changelogs of a Vivace repository, from its commits since the previous release.
 *
 * In the monorepo of the core (packages/<package>/composer.json), every commit names its packages in the subject,
 * "[AdminBundle] Keep the filters after a batch action", and each package has a CHANGELOG.md of its own; a commit
 * without a package changes the repository as a whole and is left out. A repository of one package has one
 * CHANGELOG.md, and every commit counts. Either way, a package is left out of a commit that changes none of the files
 * the package ships for its users there: its tests, its Markdown files and every file .gitattributes keeps out of the
 * Composer package. A commit that changes only the documentation of a package (doc/) is an entry of the category
 * Documentation.
 *
 * The text of an entry is the subject, its category the first word of it, Fixed by default. A trailer "Changelog:"
 * overrides that, once per entry ("Changelog: Security", "Changelog: Added: Text of the entry", "Changelog: none"),
 * and so do the entries given by the commit or by its Patch-ID trailer, for commits whose messages cannot change any
 * more. Entries given that way count even when the commit changes only documentation.
 *
 * A squash commit of a pull request on GitHub, "Title (#12)" with the commits of the pull request as "* Subject" in
 * its body, each followed by the body of that commit, gives an entry per commit of the pull request. Every entry of a
 * pull request links to it next to the commit.
 *
 * The changelog itself decides in the end: its sections are a proposal to edit by hand. A section remembers the commit
 * it was written up to in a mark, and a later run only adds the entries of the commits after it, so what was changed
 * by hand stays.
 *
 * @phpstan-type Entry array{category: string, text: string, commit: string, links: string, guessed: bool}
 */
final class Changelog
{
    public const CATEGORIES = ['Added', 'Changed', 'Deprecated', 'Removed', 'Fixed', 'Security', 'Documentation'];

    /**
     * The start of the mark of the commit a section was written up to: a Markdown comment, which GitHub does not show.
     */
    public const MARK = '<!-- release:changelog ';

    /**
     * What a section says without entries, which its first entries replace.
     */
    public const PLACEHOLDERS = ['No changes.', 'No changes in this package; the packages of Vivace Core are released together.'];

    /**
     * The category of a subject by its first word; every other word gives Fixed, a guess the run reports.
     */
    private const CATEGORY_OF_FIRST_WORD = [
        'add' => 'Added', 'allow' => 'Added', 'support' => 'Added', 'introduce' => 'Added', 'implement' => 'Added',
        'deprecate' => 'Deprecated',
        'remove' => 'Removed', 'drop' => 'Removed',
        'require' => 'Changed', 'raise' => 'Changed', 'bump' => 'Changed',
        'fix' => 'Fixed',
    ];

    /**
     * The packages a subject of the monorepo names, "[AdminBundle][BlockBundle] Text".
     */
    private const PACKAGES = '/^((?:\[[A-Za-z]+\])+)\s+(.+)$/';

    public function __construct(private readonly Git $git)
    {
    }

    /**
     * The packages of the repository: in the monorepo by the component its commits name (the namespace of src/
     * without "Vivace\"), in a repository of one package under the key "".
     *
     * @return array<string, array{directory: string, name: string}> the directory relative to the root ("" for the
     *                                                               root itself) and the Composer name
     */
    public function packages(): array
    {
        $root = $this->git->directory();
        $packages = [];
        foreach (glob($root.'/packages/*/composer.json') ?: [] as $file) {
            $composer = self::json($file);
            $autoload = \is_array($composer['autoload'] ?? null) && \is_array($composer['autoload']['psr-4'] ?? null) ? $composer['autoload']['psr-4'] : [];
            foreach ($autoload as $namespace => $path) {
                if (\in_array($path, ['src/', 'src'], true)) {
                    $parts = array_values(array_filter(explode('\\', (string) $namespace)));
                    $packages[$parts[1] ?? $parts[0]] = ['directory' => 'packages/'.basename(\dirname($file)), 'name' => self::name($composer)];
                }
            }
        }
        if ([] !== $packages) {
            ksort($packages);

            return $packages;
        }
        if (!is_file($root.'/composer.json')) {
            throw new \RuntimeException(\sprintf('%s has neither packages/*/composer.json nor a composer.json: no Vivace repository.', $root));
        }

        return ['' => ['directory' => '', 'name' => self::name(self::json($root.'/composer.json'))]];
    }

    /**
     * The entries of the commits between two refs, by the directory of their package, in the order of the commits.
     * Each has its text without the links, its commit, the links to its pull request and its commit, and whether its
     * category is only the default for a subject without a known first word.
     *
     * @param array<string, list<array{category: string, text: string}>> $overrides the entries by commit or Patch-ID
     *
     * @return array<string, list<Entry>> directory => entries
     */
    public function entries(string $from, string $to, string $repositoryUrl, array $overrides = []): array
    {
        $packages = $this->packages();
        $monorepo = !isset($packages['']);
        $entries = [];

        $log = $this->git->runRaw('log', '--reverse', '--no-merges', '--format=%H%x00%B%x1e', $from.'..'.$to);
        foreach (array_filter(explode("\x1e", $log), static fn (string $record): bool => '' !== trim($record)) as $record) {
            [$commit, $message] = explode("\0", ltrim($record), 2) + [1 => ''];
            [$title, $pullRequest] = self::pullRequest(trim(strtok($message, "\n") ?: ''));
            // entries given for the commit stand for all of it, also for a squash commit
            $parts = isset($overrides[$commit]) ? [[$title, $message, $pullRequest]] : self::parts($title, $pullRequest, $message);
            $prefix = $monorepo && 1 === preg_match(self::PACKAGES, $title, $match) ? $match[1] : null;
            $files = null;

            foreach ($parts as [$subject, $text, $number]) {
                $components = [''];
                if ($monorepo) {
                    // a commit of a squash commit without packages of its own has those of the squash commit
                    if (1 !== preg_match(self::PACKAGES, $subject, $match) && (null === $prefix || 1 !== preg_match(self::PACKAGES, $prefix.' '.$subject, $match))) {
                        continue;
                    }
                    $components = explode('][', trim($match[1], '[]'));
                    $subject = $match[2];
                }

                [$lines, $explicit, $guessed] = $this->lines($commit, $text, $subject, $overrides);
                if ([] === $lines) {
                    continue;
                }
                $files ??= array_values(array_filter(explode("\n", $this->git->run('diff-tree', '--no-commit-id', '--name-only', '-r', $commit))));
                $links = (null === $number ? '' : \sprintf('[#%d](%s/pull/%d), ', $number, $repositoryUrl, $number))
                    .\sprintf('[%s](%s/commit/%s)', substr($commit, 0, 7), $repositoryUrl, $commit);
                foreach ($components as $component) {
                    if (!isset($packages[$component])) {
                        throw new \RuntimeException(\sprintf('%s names "%s", which is no package of packages/.', substr($commit, 0, 7), $component));
                    }
                    $directory = $packages[$component]['directory'];
                    // entries given on purpose count also for a commit of documentation; for the others the files
                    // decide, and a commit that changes only the documentation of the package is one of Documentation
                    $changes = $explicit ? null : $this->changes($directory, $files);
                    if (!$explicit && null === $changes) {
                        continue;
                    }
                    $documentation = 'documentation' === $changes;
                    foreach ($lines as [$category, $line]) {
                        $entries[$directory][] = [
                            'category' => $documentation ? 'Documentation' : $category,
                            'text' => rtrim($line, '.'),
                            'commit' => $commit,
                            'links' => $links,
                            'guessed' => $guessed && !$documentation,
                        ];
                    }
                }
            }
        }

        return $entries;
    }

    /**
     * The section of a version, with its entries in the order of the categories, and the mark of the commit it was
     * written up to. Without a date: the tag, the release on GitHub and Packagist have it, and a copy here would need a
     * run on the day of the release.
     *
     * @param list<Entry> $entries
     */
    public function section(string $version, array $entries, string $empty, string $commit): string
    {
        $lines = ["## $version", ''];
        if ([] === $entries) {
            $lines[] = $empty;
        }
        foreach (self::byCategory($entries) as $category => $items) {
            $lines = [...$lines, '', "### $category", '', ...$items];
        }

        return self::finish($lines, $commit);
    }

    /**
     * The section of a version as it stands in a changelog, or null.
     */
    public function existing(string $content, string $version): ?string
    {
        return 1 === preg_match(self::pattern($version), $content, $match) ? $match[0] : null;
    }

    /**
     * The commit a section was written up to, from its mark, or null for a section written by hand.
     */
    public function marker(string $section): ?string
    {
        return 1 === preg_match('/^'.preg_quote(self::MARK, '/').'([0-9a-f]{7,40}) -->$/m', $section, $match) ? $match[1] : null;
    }

    /**
     * Whether a section still says that there are no changes: without entries and without a text of its own.
     */
    public function saysNoChanges(string $section): bool
    {
        return [] !== array_intersect(array_map('trim', explode("\n", $section)), self::PLACEHOLDERS);
    }

    /**
     * A section with the entries of the commits since its mark, after the entries of their category, and the mark of
     * the new commit. What was changed by hand stays: rewritten, moved and removed entries, and lines of its own.
     *
     * @param list<Entry> $entries
     */
    public function extend(string $section, array $entries, string $commit): string
    {
        $lines = array_values(array_filter(explode("\n", rtrim($section)), static fn (string $line): bool => !str_starts_with($line, self::MARK)));
        if ([] === $entries) {
            return self::finish($lines, $commit);
        }

        // a section that said there was nothing to tell gets its first entries
        if ([] === preg_grep('/^### /', $lines)) {
            $lines = array_values(array_filter($lines, static fn (string $line): bool => !\in_array(trim($line), self::PLACEHOLDERS, true)));
        }
        foreach (self::byCategory($entries) as $category => $items) {
            $heading = array_search("### $category", $lines, true);
            if (false !== $heading) {
                // after the last line of the category
                $end = $heading + 1;
                for ($i = $heading + 1, $count = \count($lines); $i < $count && !str_starts_with($lines[$i], '### '); ++$i) {
                    if ('' !== trim($lines[$i])) {
                        $end = $i + 1;
                    }
                }
                array_splice($lines, $end, 0, $items);

                continue;
            }
            // a category of its own, before the first one that follows it in the order of the categories
            $at = \count($lines);
            foreach (\array_slice(self::CATEGORIES, (int) array_search($category, self::CATEGORIES, true) + 1) as $later) {
                if (false !== ($position = array_search("### $later", $lines, true))) {
                    $at = $position;

                    break;
                }
            }
            array_splice($lines, $at, 0, ['', "### $category", '', ...$items, '']);
        }

        return self::finish($lines, $commit);
    }

    /**
     * The changelog with the section of the version: in place of the section of the same version, else above the
     * sections of the older versions.
     */
    public function merge(string $content, string $version, string $section): string
    {
        if (1 === preg_match(self::pattern($version), $content, $match, \PREG_OFFSET_CAPTURE)) {
            $content = substr($content, 0, $match[0][1]).$section."\n".substr($content, $match[0][1] + \strlen($match[0][0]));
        } elseif (1 === preg_match('/^## /m', $content, $match, \PREG_OFFSET_CAPTURE)) {
            $content = substr($content, 0, $match[0][1]).$section."\n".substr($content, $match[0][1]);
        } else {
            $content = rtrim($content)."\n\n".$section;
        }

        return rtrim($content)."\n";
    }

    /**
     * The category and the text of each entry of a commit, or of one commit of a squash commit, none for one left out;
     * whether they were given on purpose, by the entries or a trailer, rather than taken from the subject; and whether
     * the category taken from the subject is only the default, for a first word without a category.
     *
     * @param array<string, list<array{category: string, text: string}>> $overrides
     *
     * @return array{list<array{string, string}>, bool, bool}
     */
    private function lines(string $commit, string $message, string $subject, array $overrides): array
    {
        $patch = 1 === preg_match('/^Patch-ID:\s*(\S+)\s*$/m', $message, $match) ? $match[1] : null;
        $override = $overrides[$commit] ?? (null !== $patch ? ($overrides[$patch] ?? null) : null);
        if (null !== $override) {
            return [array_map(static fn (array $entry): array => [$entry['category'], $entry['text']], $override), true, false];
        }

        if (preg_match_all('/^Changelog:\s*(.+?)\s*$/m', $message, $trailers) > 0) {
            $lines = [];
            foreach ($trailers[1] as $trailer) {
                if ('none' === strtolower($trailer)) {
                    continue;
                }
                $parts = array_map('trim', explode(':', $trailer, 2));
                if (!\in_array($parts[0], self::CATEGORIES, true)) {
                    throw new \RuntimeException(\sprintf('%s: unknown category "%s" in its Changelog trailer, expected one of %s.', substr($commit, 0, 7), $parts[0], implode(', ', self::CATEGORIES)));
                }
                $lines[] = [$parts[0], $parts[1] ?? $subject];
            }

            return [$lines, true, false];
        }

        $category = self::CATEGORY_OF_FIRST_WORD[strtolower(strtok($subject, ' ') ?: '')] ?? null;

        return [[[$category ?? 'Fixed', $subject]], false, null === $category];
    }

    /**
     * What a commit changes in a package: "code" for a file the package ships to its users, "documentation" for its
     * doc/ alone, null for nothing of either (its tests, its tooling, its Markdown files at the root).
     *
     * @param list<string> $files the files of the commit, relative to the root
     *
     * @return 'code'|'documentation'|null
     */
    private function changes(string $directory, array $files): ?string
    {
        $prefix = '' === $directory ? '' : $directory.'/';
        $documentation = false;
        $candidates = [];
        foreach ($files as $file) {
            if ('' !== $prefix && !str_starts_with($file, $prefix)) {
                continue;
            }
            $relative = substr($file, \strlen($prefix));
            if (str_starts_with($relative, 'doc/')) {
                $documentation = true;

                continue;
            }
            // the Markdown files at the root (README, CHANGELOG, UPGRADE ...) tell, they do not change
            if (1 === preg_match('#^[^/]+\.md$#', $relative)) {
                continue;
            }
            $candidates[] = $file;
        }
        if ([] === $candidates) {
            return $documentation ? 'documentation' : null;
        }

        // tests, tooling and the other files .gitattributes keeps out of the Composer package: "/tests export-ignore"
        // marks the directory, which git archive leaves out as a whole, and check-attr reports it for the directory
        // only, not for the files in it, so every directory above a file counts as well
        $paths = [];
        foreach ($candidates as $file) {
            for ($path = $file; '' !== $path && '.' !== $path && \strlen($path) > \strlen($prefix); $path = \dirname($path)) {
                $paths[$path] = true;
            }
        }
        $ignored = [];
        foreach (explode("\n", $this->git->run('check-attr', 'export-ignore', '--', ...array_keys($paths))) as $line) {
            if (str_ends_with($line, ': export-ignore: set')) {
                $ignored[substr($line, 0, -\strlen(': export-ignore: set'))] = true;
            }
        }
        foreach ($candidates as $file) {
            $shipped = true;
            for ($path = $file; '' !== $path && '.' !== $path && \strlen($path) > \strlen($prefix); $path = \dirname($path)) {
                if (isset($ignored[$path])) {
                    $shipped = false;

                    break;
                }
            }
            if ($shipped) {
                return 'code';
            }
        }

        return $documentation ? 'documentation' : null;
    }

    /**
     * A subject without the number of its pull request, which GitHub adds to the subject of a squash commit,
     * "Keep the filters (#12)", and that number, or null.
     *
     * @return array{string, ?int}
     */
    private static function pullRequest(string $subject): array
    {
        return 1 === preg_match('/^(.+?)\s*\(#(\d+)\)$/', $subject, $match) ? [$match[1], (int) $match[2]] : [$subject, null];
    }

    /**
     * The commits in the message of a commit, each with its subject, its message and the number of its pull request.
     * A squash commit of a pull request on GitHub lists them in its body, each as a line "* Subject" in a paragraph
     * of its own, followed by the body of that commit; every other commit is one.
     *
     * @return list<array{string, string, ?int}>
     */
    private static function parts(string $title, ?int $pullRequest, string $message): array
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $message));
        array_shift($lines);
        while ([] !== $lines && '' === trim($lines[0])) {
            array_shift($lines);
        }
        // "* Subject" with a blank line or nothing before and after it: a list in the body of a commit is no commit
        $starts = array_values(array_filter(array_keys($lines), static fn (int $i): bool => str_starts_with($lines[$i], '* ')
            && '' === trim($lines[$i - 1] ?? '')
            && '' === trim($lines[$i + 1] ?? '')));
        if (null === $pullRequest || 0 !== ($starts[0] ?? null)) {
            return [[$title, $message, $pullRequest]];
        }

        $parts = [];
        foreach ($starts as $n => $start) {
            [$subject, $number] = self::pullRequest(trim(substr($lines[$start], 2)));
            $body = \array_slice($lines, $start + 1, ($starts[$n + 1] ?? \count($lines)) - $start - 1);
            $parts[] = [$subject, $subject."\n".implode("\n", $body), $number ?? $pullRequest];
        }

        return $parts;
    }

    /**
     * The lines of the entries by category, in the order of the categories.
     *
     * @param list<Entry> $entries
     *
     * @return array<string, non-empty-list<string>>
     */
    private static function byCategory(array $entries): array
    {
        $lines = [];
        foreach (self::CATEGORIES as $category) {
            foreach ($entries as $entry) {
                if ($category === $entry['category']) {
                    $lines[$category][] = \sprintf('- %s (%s)', $entry['text'], $entry['links']);
                }
            }
        }

        return $lines;
    }

    /**
     * The section of a version up to the next one; also one with a date after the version, as an earlier version of
     * this command wrote it.
     */
    private static function pattern(string $version): string
    {
        return '/^## '.preg_quote($version, '/').'(?: - [^\n]*)?\n.*?(?=^## |\z)/ms';
    }

    /**
     * The lines of a section with one blank line between its parts, and its mark.
     *
     * @param list<string> $lines
     */
    private static function finish(array $lines, string $commit): string
    {
        $text = (string) preg_replace("/\n{3,}/", "\n\n", trim(implode("\n", $lines)));

        return $text."\n\n".self::MARK.$commit." -->\n";
    }

    /**
     * @return array<mixed>
     */
    private static function json(string $file): array
    {
        $data = json_decode((string) file_get_contents($file), true);

        return \is_array($data) ? $data : [];
    }

    /**
     * @param array<mixed> $composer
     */
    private static function name(array $composer): string
    {
        return \is_string($composer['name'] ?? null) ? $composer['name'] : '';
    }
}
