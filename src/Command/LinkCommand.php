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
use Symfony\Component\Console\Completion\CompletionInput;
use Symfony\Component\Console\Completion\CompletionSuggestions;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Vivace\Cli\Services;
use Vivace\Cli\Style;
use Vivace\Cli\Vivace;

#[AsCommand(name: 'dev:link', description: 'Switches Vivace packages of the project to the checkouts in your workspace')]
final class LinkCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('packages', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'The packages, with or without "vivace-project/"; by default every Vivace package of the project the workspace has')
            ->addOption('workspace', null, InputOption::VALUE_REQUIRED, 'The directory with the checkouts of the Vivace repositories (remembered)')
            ->addOption('with-dependencies', 'w', InputOption::VALUE_NONE, 'Let Composer update the dependencies of the packages too')
            ->addOption('with-all-dependencies', 'W', InputOption::VALUE_NONE, 'Let Composer update all dependencies of the packages, also those the project requires')
            ->addOption('composer-option', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Another option for "composer update", for example --composer-option=--ignore-platform-reqs')
            ->setHelp(<<<'HELP'
                Switches Vivace packages of the project from their releases to your checkouts, to
                try a fix in an application before it is released:

                  <info>vivace dev:link audit-bundle --workspace=~/Projects/vivace</info>
                  <info>vivace dev:link audit-bundle admin-bundle</info>
                  <info>vivace dev:link</info>                   every Vivace package the workspace has
                  <info>vivace dev:status</info>                 where each package comes from, with its branch
                  <info>vivace dev:unlink audit-bundle</info>    this package back to its release
                  <info>vivace dev:unlink</info>                 every package back to composer.lock

                The workspace holds the checkouts side by side, as the GitHub organization has
                them: a core package in core/packages/<name>, every other package in <name>.
                Name it once with --workspace, or set VIVACE_WORKSPACE.

                composer.json, composer.lock and symfony.lock stay untouched. The development mode works
                on copies (composer.local.json, composer.local.lock, symfony.local.lock), which
                .git/info/exclude keeps out of git status: composer.local.json has a path
                repository per package in front of Packagist, and Composer symlinks the checkout
                into vendor/, so a change there is live at once. The checkout is linked as the
                branch alias of its main branch (1.x-dev), whatever branch it is on, so the
                constraints of the project and of the other packages still accept it. Only the
                linked packages are updated.

                In a Symfony application, the public files of the bundles are installed again as
                relative symlinks (assets:install --symlink --relative), so a new build in the
                checkout (npm run build of the theme) reaches the application.

                Restart the PHP server of the application afterwards: a running PHP process keeps
                the old paths in its realpath cache and fails with "Cannot redeclare class". A
                server of the Symfony CLI is restarted for you.
                HELP);
    }

    public function complete(CompletionInput $input, CompletionSuggestions $suggestions): void
    {
        if ($input->mustSuggestArgumentValuesFor('packages')) {
            $project = $this->services->projects()->find();
            if (null !== $project) {
                $suggestions->suggestValues(array_map(Vivace::shortName(...), $project->lockedVivacePackages()));
            }
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);
        $project = $this->services->projects()->get();

        $workspaceOption = $input->getOption('workspace');
        [$workspace, $remembered] = $this->services->workspaces()->resolve(\is_string($workspaceOption) ? $workspaceOption : null);
        if ($remembered) {
            $io->note('Remembered the workspace '.$workspace->directory.'.');
        }

        /** @var list<string> $names */
        $names = $input->getArgument('packages');
        $linker = $this->services->linker();
        $plan = $linker->plan($project, $workspace, array_map(Vivace::packageName(...), $names));

        foreach ($plan->checkouts as $checkout) {
            $io->writeln(\sprintf('  <info>%s</info> from %s as %s', $checkout->package, $checkout->directory, $checkout->version));
        }
        if ([] !== $plan->skipped) {
            $io->writeln('  Without a checkout in the workspace, from their releases: '.implode(', ', $plan->skipped));
        }
        $io->newLine();

        $exitCode = $linker->link($project, $plan, $this->composerOptions($input));
        if (0 !== $exitCode) {
            $io->error('Composer failed. The files of the development mode stay, so you can look at composer.local.json; "vivace dev:unlink" removes them.');

            return $exitCode;
        }

        $io->success('Linked '.implode(', ', $plan->packages()).'.');
        $io->writeln($this->services->afterSwitch()->run($project));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function composerOptions(InputInterface $input): array
    {
        $options = [];
        if (true === $input->getOption('with-dependencies')) {
            $options[] = '--with-dependencies';
        }
        if (true === $input->getOption('with-all-dependencies')) {
            $options[] = '--with-all-dependencies';
        }
        /** @var list<string> $extra */
        $extra = $input->getOption('composer-option');

        return [...$options, ...$extra];
    }
}
