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
                not change (tests, documentation, tooling), are left out.

                The text of an entry is the subject, its category the first word: Add, Allow, Support
                and Introduce give Added, Deprecate Deprecated, Remove and Drop Removed, Require, Raise
                and Bump Changed, every other word Fixed. A trailer overrides that, once per entry:
                "Changelog: Security", "Changelog: Added: Text of the entry" or "Changelog: none".
                --entries names a JSON file for commits whose messages cannot change any more, by the
                commit or by its Patch-ID trailer: {"<id>": [{"category": "Fixed", "text": "..."}]}, an
                empty list leaves the commit out. Entries given that way count even for a commit that
                changes only documentation.

                The section replaces a section of the same version, so a run before the tag takes the
                commits that came after an earlier run. Without a release before --to, the section
                says that this is the first release.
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

            $changelog = new Changelog($git);
            $packages = $changelog->packages();
            $entries = null === $from ? [] : $changelog->entries($from, $to, $repository, $overrides);
        } catch (GitException|\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $monorepo = !isset($packages['']);
        foreach ($packages as ['directory' => $directory, 'name' => $name]) {
            $file = ('' === $directory ? '' : $directory.'/').'CHANGELOG.md';
            $section = $changelog->section($version, $entries[$directory] ?? [], match (true) {
                null === $from => 'First release.',
                $monorepo => 'No changes in this package; the packages of Vivace Core are released together.',
                default => 'No changes.',
            });

            if (true === $input->getOption('dry-run')) {
                $output->writeln([$file, '', $section]);

                continue;
            }

            $path = $root.'/'.$file;
            $content = is_file($path) ? (string) file_get_contents($path) : self::header($name, $monorepo, $repository);
            file_put_contents($path, $changelog->merge($content, $version, $section));
            $output->writeln(\sprintf('%s: %s, %s', $file, $version, null === $from ? 'the first release' : 'from '.$from));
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
