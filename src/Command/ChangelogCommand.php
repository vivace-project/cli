<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Vivace\Cli\Release\Changelog;
use Vivace\Cli\Services;
use Vivace\Cli\Style;
use Vivace\Migrator\Git\Git;
use Vivace\Migrator\Git\GitException;

/**
 * A tool of the maintainers of the Vivace repositories, not of the applications that use Vivace: hidden from "list".
 */
#[AsCommand(name: 'release:changelog', description: 'Writes the section of a release into the changelogs of a Vivace repository', hidden: true)]
final class ChangelogCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('version', InputArgument::REQUIRED, 'The version of the release, for example 1.2.0')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'The previous release (default: the newest tag v* before --to)')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'The last commit of the release', 'HEAD')
            ->addOption('entries', null, InputOption::VALUE_REQUIRED, 'A JSON file with the entries of commits whose messages cannot change any more')
            ->addOption('repository', null, InputOption::VALUE_REQUIRED, 'The address of the repository for the links to the commits (default: from the remote origin)')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Write the section anew from the commits, without what was changed in it by hand')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the sections instead of writing them')
            // the attribute hides it as well; set again for the versions of symfony/console that read only this
            ->setHidden(true)
            ->setHelp(<<<'HELP'
                Writes the section of a release into the changelogs of the Vivace repository this
                directory belongs to, from its commits since the previous release:

                  <info>vivace release:changelog 1.2.0 --dry-run</info>
                  <info>vivace release:changelog 1.2.0</info>

                In the monorepo of the core, every commit names its packages in the subject
                ("[AdminBundle] Keep the filters after a batch action"), and each package gets the
                entries in its packages/<package>/CHANGELOG.md. A repository of one package has one
                CHANGELOG.md. Commits without a package, and packages whose shipped files a commit does
                not change (tests, tooling, the Markdown files at the root such as the README), are
                left out.

                The categories, in this order: Added, Changed, Deprecated, Removed, Fixed, Security and
                Documentation. The text of an entry is the subject, its category the first word: Add,
                Allow, Support, Introduce and Implement give Added, Deprecate Deprecated, Remove and
                Drop Removed, Require, Raise and Bump Changed, Fix Fixed. A commit that changes only
                the documentation of its package (doc/) gives Documentation. Every other entry is Fixed
                by default: a guess, which the run lists, so the review before the tag knows what to
                check. A trailer overrides the subject, once per entry: "Changelog: Security",
                "Changelog: Added: Text of the entry" or "Changelog: none". --entries names a JSON file
                for commits whose messages cannot change any more, by the commit or by its Patch-ID
                trailer: {"<id>": [{"category": "Fixed", "text": "..."}]}, an empty list leaves the
                commit out. Entries given that way, or by a trailer, count even for a commit that
                changes only documentation, in the category they name.

                A squash commit of a pull request on GitHub, "Title (#12)" with the commits of the pull
                request as lines "* Subject" in its body, each followed by the body of that commit,
                gives an entry per commit, with the category of its subject or of a trailer in its
                body. The title is no entry; in the monorepo it names the packages of the commits that
                name none. "(#12)" at the end of a subject becomes a link to the pull request next to
                the commit: "Text ([#12](.../pull/12), [1a2b3c4](.../commit/...))".

                The changelog decides in the end: the section is a proposal. Edit it by hand (rewrite,
                move or remove entries, add lines of your own) and commit it. The section remembers in a
                Markdown comment the commit it was written up to, and a later run, for example right
                before the tag, only adds the entries of the commits after it: what was changed by hand
                stays. --force writes the section anew from the commits. Without a release before --to,
                the section says that this is the first release, and a later run only moves its mark.

                A section without entries says "No changes.". In a repository of one package the run
                warns about it, as a release without changes there is probably a mistake. In the
                monorepo it says instead that the packages of Vivace Core are released together.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);
        $version = $input->getArgument('version');
        if (!\is_string($version) || 1 !== preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            $io->error(\sprintf('"%s" is no version like 1.2.0.', \is_string($version) ? $version : ''));

            return Command::INVALID;
        }

        try {
            $root = (new Git($this->services->workingDirectory))->run('rev-parse', '--show-toplevel');
            $git = new Git($root);
            $to = self::option($input, 'to') ?? 'HEAD';
            // the newest release before --to, not --to itself when it is the tag of the release written again;
            // none for the first release
            $from = self::option($input, 'from')
                ?? ($git->succeeds('describe', '--tags', '--abbrev=0', '--match', 'v[0-9]*', $to.'^')
                    ? $git->run('describe', '--tags', '--abbrev=0', '--match', 'v[0-9]*', $to.'^')
                    : null);
            $repository = self::option($input, 'repository') ?? self::repository($git);
            $overrides = self::overrides(self::option($input, 'entries'));

            $commit = $git->run('rev-parse', $to.'^{commit}');

            $changelog = new Changelog($git);
            $packages = $changelog->packages();
            $monorepo = !isset($packages['']);
            // the entries of a range of commits, once for all packages
            $ranges = [];
            $entries = static function (string $since) use (&$ranges, $changelog, $commit, $repository, $overrides): array {
                return $ranges[$since] ??= $changelog->entries($since, $commit, $repository, $overrides);
            };

            // every changelog first, so an error writes none of them
            $files = [];
            foreach ($packages as ['directory' => $directory, 'name' => $name]) {
                $file = ('' === $directory ? '' : $directory.'/').'CHANGELOG.md';
                $path = $root.'/'.$file;
                $content = is_file($path) ? (string) file_get_contents($path) : self::header($name, $monorepo, $repository);
                $existing = $changelog->existing($content, $version);

                if (null === $existing || true === $input->getOption('force')) {
                    $new = null === $from ? [] : ($entries($from)[$directory] ?? []);
                    $section = $changelog->section($version, $new, match (true) {
                        null === $from => 'First release.',
                        $monorepo => Changelog::PLACEHOLDERS[1],
                        default => Changelog::PLACEHOLDERS[0],
                    }, $commit);
                    $note = null === $from ? 'the first release' : 'from '.$from;
                } else {
                    $since = $changelog->marker($existing);
                    if (null === $since) {
                        throw new \RuntimeException(\sprintf('%s has a section %s without the mark of this command: edit it by hand, or write it anew with --force.', $file, $version));
                    }
                    if (!$git->succeeds('merge-base', '--is-ancestor', $since, $commit)) {
                        throw new \RuntimeException(\sprintf('The section %s of %s was written up to %s, which is not part of %s: write it anew with --force.', $version, $file, substr($since, 0, 7), $to));
                    }
                    // the first release takes no entries, the commits before its tag change nothing released
                    $new = null === $from ? [] : ($entries($since)[$directory] ?? []);
                    $section = $changelog->extend($existing, $new, $commit);
                    $note = match (true) {
                        null === $from => 'the first release',
                        [] === $new => 'nothing new since '.substr($since, 0, 7),
                        default => \sprintf('%d new %s since %s', \count($new), 1 === \count($new) ? 'entry' : 'entries', substr($since, 0, 7)),
                    };
                }
                $files[] = [
                    'file' => $file,
                    'path' => $path,
                    'content' => $changelog->merge($content, $version, $section),
                    'section' => $section,
                    'note' => $note,
                    'entries' => $new,
                    // a release of one package without changes is probably a mistake, unlike a package of the core
                    'empty' => !$monorepo && null !== $from && $changelog->saysNoChanges($section),
                ];
            }
        } catch (GitException|\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        foreach ($files as ['file' => $file, 'path' => $path, 'content' => $content, 'section' => $section, 'note' => $note, 'entries' => $new, 'empty' => $empty]) {
            if (true === $input->getOption('dry-run')) {
                $output->writeln([$file, '', OutputFormatter::escape($section)]);
            } else {
                file_put_contents($path, $content);
                $output->writeln(\sprintf('%s: %s, %s', $file, $version, $note));
            }

            // the review before the tag checks these first
            $guessed = array_values(array_filter($new, static fn (array $entry): bool => $entry['guessed']));
            if ([] !== $guessed) {
                $output->writeln(\sprintf('  <comment>%d of %d %s %s a guessed category, Fixed by default (no trailer, no --entries, no known first word):</comment>', \count($guessed), \count($new), 1 === \count($new) ? 'entry' : 'entries', 1 === \count($guessed) ? 'has' : 'have'));
                foreach ($guessed as $entry) {
                    $output->writeln(\sprintf('  - %s (%s)', OutputFormatter::escape($entry['text']), substr($entry['commit'], 0, 7)));
                }
            }
            if ($empty) {
                $io->warning(\sprintf('The section %s of %s has no entries ("%s"): a release without changes is probably a mistake.', $version, $file, Changelog::PLACEHOLDERS[0]));
            }
        }

        return Command::SUCCESS;
    }

    private static function option(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return \is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * The address of the remote origin on GitHub, for the links to the commits.
     */
    private static function repository(Git $git): string
    {
        $url = $git->succeeds('remote', 'get-url', 'origin') ? $git->run('remote', 'get-url', 'origin') : '';
        if (1 !== preg_match('#github\.com[:/]([^/]+/[^/]+?)(?:\.git)?/?$#', $url, $match)) {
            throw new \RuntimeException('The remote origin is no repository on GitHub; name the address of the repository with --repository.');
        }

        return 'https://github.com/'.$match[1];
    }

    /**
     * @return array<string, list<array{category: string, text: string}>>
     */
    private static function overrides(?string $file): array
    {
        if (null === $file) {
            return [];
        }
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!\is_array($data)) {
            throw new \RuntimeException(\sprintf('%s is no JSON object.', $file));
        }

        $overrides = [];
        foreach ($data as $id => $entries) {
            $list = [];
            foreach (\is_array($entries) ? $entries : [null] as $entry) {
                if (!\is_array($entry) || !\in_array($entry['category'] ?? null, Changelog::CATEGORIES, true) || !\is_string($entry['text'] ?? null)) {
                    throw new \RuntimeException(\sprintf('%s: every entry of "%s" needs a category (%s) and a text.', $file, $id, implode(', ', Changelog::CATEGORIES)));
                }
                $list[] = ['category' => (string) $entry['category'], 'text' => $entry['text']];
            }
            $overrides[(string) $id] = $list;
        }

        return $overrides;
    }

    private static function header(string $name, bool $monorepo, string $repository): string
    {
        return $monorepo
            ? "# Changelog\n\nThe changes of `$name` by release. The packages of Vivace Core are developed in\n[".preg_replace('#^https?://github\.com/#', '', $repository)."]($repository) and released together.\n"
            : "# Changelog\n\nThe changes of `$name` by release.\n";
    }
}
