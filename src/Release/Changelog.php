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
 * the package ships for its users there: its tests, its documentation, its Markdown files and every file .gitattributes
 * keeps out of the Composer package.
 *
 * The text of an entry is the subject, its category the first word of it. A trailer "Changelog:" overrides that, once
 * per entry ("Changelog: Security", "Changelog: Added: Text of the entry", "Changelog: none"), and so do the entries
 * given by the commit or by its Patch-ID trailer, for commits whose messages cannot change any more. Entries given
 * that way count even when the commit changes only documentation.
 */
final class Changelog
{
    public const CATEGORIES = ['Added', 'Changed', 'Deprecated', 'Removed', 'Fixed', 'Security'];

    private const CATEGORY_OF_FIRST_WORD = [
        'add' => 'Added', 'allow' => 'Added', 'support' => 'Added', 'introduce' => 'Added',
        'deprecate' => 'Deprecated',
        'remove' => 'Removed', 'drop' => 'Removed',
        'require' => 'Changed', 'raise' => 'Changed', 'bump' => 'Changed',
    ];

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
     * The entries of the commits between two refs, by the directory of their package.
     *
     * @param array<string, list<array{category: string, text: string}>> $overrides the entries by commit or Patch-ID
     *
     * @return array<string, array<string, list<string>>> directory => category => entries with their commit links
     */
    public function entries(string $from, string $to, string $repositoryUrl, array $overrides = []): array
    {
        $packages = $this->packages();
        $monorepo = !isset($packages['']);
        $entries = [];

        $log = $this->git->runRaw('log', '--reverse', '--no-merges', '--format=%H%x00%B%x1e', $from.'..'.$to);
        foreach (array_filter(explode("\x1e", $log), static fn (string $record): bool => '' !== trim($record)) as $record) {
            [$commit, $message] = explode("\0", ltrim($record), 2) + [1 => ''];
            $subject = trim(strtok($message, "\n") ?: '');
            $components = [''];
            if ($monorepo) {
                if (1 !== preg_match('/^((?:\[[A-Za-z]+\])+)\s+(.+)$/', $subject, $match)) {
                    continue;
                }
                $components = explode('][', trim($match[1], '[]'));
                $subject = $match[2];
            }

            [$lines, $explicit] = $this->lines($commit, $message, $subject, $overrides);
            if ([] === $lines) {
                continue;
            }
            $files = array_values(array_filter(explode("\n", $this->git->run('diff-tree', '--no-commit-id', '--name-only', '-r', $commit))));
            foreach ($components as $component) {
                if (!isset($packages[$component])) {
                    throw new \RuntimeException(\sprintf('%s names "%s", which is no package of packages/.', substr($commit, 0, 7), $component));
                }
                $directory = $packages[$component]['directory'];
                // entries given on purpose count also for a commit of documentation, the files decide for the others
                if (!$explicit && !$this->shipsChanges($directory, $files)) {
                    continue;
                }
                foreach ($lines as [$category, $text]) {
                    $entries[$directory][$category][] = \sprintf('%s ([%s](%s/commit/%s))', rtrim($text, '.'), substr($commit, 0, 7), $repositoryUrl, $commit);
                }
            }
        }

        return $entries;
    }

    /**
     * The section of a version, with its entries in the order of the categories. Without a date: the tag, the release
     * on GitHub and Packagist have it, and a copy here would need a run on the day of the release.
     *
     * @param array<string, list<string>> $entries category => entries
     */
    public function section(string $version, array $entries, string $empty): string
    {
        $section = "## $version\n\n";
        if ([] === $entries) {
            return $section.$empty."\n";
        }
        foreach (self::CATEGORIES as $category) {
            if ([] !== ($entries[$category] ?? [])) {
                $section .= "### $category\n\n".implode('', array_map(static fn (string $line): string => "- $line\n", $entries[$category]))."\n";
            }
        }

        return rtrim($section)."\n";
    }

    /**
     * The changelog with the section of the version: in place of an earlier section of the same version, so a second
     * run before the release writes the same file again, else above the sections of the older versions.
     */
    public function merge(string $content, string $version, string $section): string
    {
        // also a section with a date after the version, as an earlier version of this command wrote it
        $pattern = '/^## '.preg_quote($version, '/').'(?: - [^\n]*)?\n.*?(?=^## |\z)/ms';
        if (1 === preg_match($pattern, $content, $match, \PREG_OFFSET_CAPTURE)) {
            $content = substr($content, 0, $match[0][1]).$section."\n".substr($content, $match[0][1] + \strlen($match[0][0]));
        } elseif (1 === preg_match('/^## /m', $content, $match, \PREG_OFFSET_CAPTURE)) {
            $content = substr($content, 0, $match[0][1]).$section."\n".substr($content, $match[0][1]);
        } else {
            $content = rtrim($content)."\n\n".$section;
        }

        return rtrim($content)."\n";
    }

    /**
     * The category and the text of each entry of a commit, none for a commit left out, and whether they were given
     * on purpose, by the entries or a trailer, rather than taken from the subject.
     *
     * @param array<string, list<array{category: string, text: string}>> $overrides
     *
     * @return array{list<array{string, string}>, bool}
     */
    private function lines(string $commit, string $message, string $subject, array $overrides): array
    {
        $patch = 1 === preg_match('/^Patch-ID:\s*(\S+)\s*$/m', $message, $match) ? $match[1] : null;
        $override = $overrides[$commit] ?? (null !== $patch ? ($overrides[$patch] ?? null) : null);
        if (null !== $override) {
            return [array_map(static fn (array $entry): array => [$entry['category'], $entry['text']], $override), true];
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

            return [$lines, true];
        }

        $word = strtolower(strtok($subject, ' ') ?: '');

        return [[[self::CATEGORY_OF_FIRST_WORD[$word] ?? 'Fixed', $subject]], false];
    }

    /**
     * Whether a commit changes a file of the package that ships to its users.
     *
     * @param list<string> $files the files of the commit, relative to the root
     */
    private function shipsChanges(string $directory, array $files): bool
    {
        $prefix = '' === $directory ? '' : $directory.'/';
        $candidates = [];
        foreach ($files as $file) {
            if ('' !== $prefix && !str_starts_with($file, $prefix)) {
                continue;
            }
            $relative = substr($file, \strlen($prefix));
            // documentation and the Markdown files at the root (README, CHANGELOG, UPGRADE ...) tell, they do not change
            if (str_starts_with($relative, 'doc/') || 1 === preg_match('#^[^/]+\.md$#', $relative)) {
                continue;
            }
            $candidates[] = $file;
        }
        if ([] === $candidates) {
            return false;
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
                return true;
            }
        }

        return false;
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
