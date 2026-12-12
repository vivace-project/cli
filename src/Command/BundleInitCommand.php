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
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Path;
use Vivace\Cli\Bundle\BundleException;
use Vivace\Cli\Bundle\BundleInitializer;
use Vivace\Cli\Bundle\BundleSpec;
use Vivace\Cli\Services;
use Vivace\Cli\Style;

/**
 * A tool of the maintainers of the Vivace repositories, not of the applications that use Vivace: hidden from "list".
 */
#[AsCommand(name: 'bundle:init', description: 'Writes the repository files of a Vivace bundle outside the core (LICENSE, README, CI, ...)', hidden: true)]
final class BundleInitCommand extends Command
{
    private const REQUIRED = ['target', 'package', 'description', 'year'];

    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('target', null, InputOption::VALUE_REQUIRED, 'Repository directory of the bundle, created if missing')
            ->addOption('package', null, InputOption::VALUE_REQUIRED, 'Name below vivace-project/, for example theme-bundle')
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Namespace segment after Vivace\ (default: derived from --package, theme-bundle becomes ThemeBundle)')
            ->addOption('description', null, InputOption::VALUE_REQUIRED, 'One line without final period, for README.md and composer.json')
            ->addOption('year', null, InputOption::VALUE_REQUIRED, 'Copyright year in LICENSE')
            ->addOption('release-line', null, InputOption::VALUE_REQUIRED, 'Supported release line for SECURITY.md and the branch alias, for example 1.x, or 0.9.x before 1.0', BundleSpec::DEFAULT_RELEASE_LINE)
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite template files that exist with different content')
            // the attribute hides it as well; set again for the versions of symfony/console that read only this
            ->setHidden(true)
            ->setHelp(<<<'HELP'
                Writes the repository files of a Vivace bundle that is not one of the core
                packages (admin-lock-bundle, audit-bundle, messenger-insight-bundle, ...) from the
                templates of the CLI: LICENSE (MIT, Byteworks GmbH), README.md, CONTRIBUTING.md,
                .github/ (security policy, issue and pull request templates, CI workflow,
                Dependabot), composer.json, phpunit.xml.dist, phpstan.dist.neon,
                .php-cs-fixer.dist.php (enforces the Vivace header), .gitattributes, .gitignore
                and .editorconfig. Such a bundle contains only new code: no code and no copyright
                notice from Sonata (the one exception is adminlte-theme-bundle, whose LICENSE
                names the parts derived from the core).

                  <info>vivace bundle:init --target=../theme-bundle --package=theme-bundle --year=2026 \
                      --description="Themes for the Vivace admin"</info>

                --namespace defaults to the package name in StudlyCase: theme-bundle becomes
                ThemeBundle, with the bundle class Vivace\ThemeBundle\VivaceThemeBundle.
                --release-line names the supported versions in SECURITY.md and, with -dev, the
                branch alias of main: 1.x by default, a line before 1.0 such as 0.9.x.

                Every template is rendered before anything is written. A file that exists with
                different content stops the run unless --force is given; with --force only the
                files of the templates are overwritten, everything else in the target stays.
                Files with the same content are reported as unchanged, so a second run with the
                same values changes nothing.

                Afterwards, enable private vulnerability reporting for the repository on GitHub,
                otherwise the link of its security policy leads nowhere.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);

        $missing = array_filter(self::REQUIRED, static fn (string $option): bool => null === self::option($input, $option));
        if ([] !== $missing) {
            $io->error('Missing options: '.implode(', ', array_map(static fn (string $option): string => '--'.$option, $missing)).'.');

            return Command::INVALID;
        }

        try {
            $spec = BundleSpec::create(
                (string) self::option($input, 'package'),
                self::option($input, 'namespace'),
                (string) self::option($input, 'description'),
                (string) self::option($input, 'year'),
                self::option($input, 'release-line') ?? BundleSpec::DEFAULT_RELEASE_LINE,
            );
        } catch (BundleException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        $target = Path::makeAbsolute((string) self::option($input, 'target'), $this->services->workingDirectory);
        try {
            $statuses = (new BundleInitializer())->initialize($target, $spec, true === $input->getOption('force'));
        } catch (BundleException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->table(['File', 'Status'], array_map(
            static fn (string $path, string $status): array => [$path, $status],
            array_keys($statuses),
            array_values($statuses),
        ));
        $counts = array_count_values($statuses);
        $io->success(\sprintf(
            'vivace-project/%s in %s: %d created, %d overwritten, %d unchanged.',
            $spec->package,
            $target,
            $counts[BundleInitializer::CREATED] ?? 0,
            $counts[BundleInitializer::OVERWRITTEN] ?? 0,
            $counts[BundleInitializer::UNCHANGED] ?? 0,
        ));
        $io->text([
            \sprintf('Next: the bundle class Vivace\%1$s\Vivace%1$s in src/, tests in tests/,', $spec->namespace),
            'the dependencies in composer.json (core packages as ^1.0) and, on GitHub,',
            'private vulnerability reporting for the repository.',
        ]);

        return Command::SUCCESS;
    }

    private static function option(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
