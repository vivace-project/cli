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
use Symfony\Component\Console\Output\OutputInterface;
use Vivace\Cli\Link\LocalMode;
use Vivace\Cli\Link\Workspace;
use Vivace\Cli\Project\InstalledPackage;
use Vivace\Cli\Services;
use Vivace\Cli\Style;
use Vivace\Cli\Vivace;

#[AsCommand(name: 'dev:unlink', description: 'Switches linked packages back to their releases, by default all of them')]
final class UnlinkCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('packages', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'The linked packages to switch back; by default all of them')
            ->setHelp(<<<'HELP'
                Switches linked packages back to their releases:

                  <info>vivace dev:unlink audit-bundle</info>    this package; the others stay linked
                  <info>vivace dev:unlink</info>                 every package, the end of the development mode

                Without packages, or when none would stay linked, it removes composer.local.json,
                composer.local.lock and symfony.local.lock and runs <info>composer install</info>, which
                replaces the symlinks in vendor/ with the releases of composer.lock. With packages,
                it links the others anew. Your checkouts stay as they are.
                HELP);
    }

    public function complete(CompletionInput $input, CompletionSuggestions $suggestions): void
    {
        if ($input->mustSuggestArgumentValuesFor('packages')) {
            $project = $this->services->projects()->find();
            if (null !== $project) {
                $suggestions->suggestValues(array_map(Vivace::shortName(...), (new LocalMode($project))->packages()));
            }
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);
        $project = $this->services->projects()->get();
        $localMode = new LocalMode($project);

        $linked = array_filter($project->installedVivacePackages(), static fn (InstalledPackage $package): bool => $package->linked);
        if (!$localMode->hasFiles() && [] === $linked) {
            $io->success('Nothing is linked: the project uses the releases of composer.lock.');

            return Command::SUCCESS;
        }

        /** @var list<string> $names */
        $names = $input->getArgument('packages');
        $remove = array_map(Vivace::packageName(...), $names);
        $remaining = array_values(array_diff($localMode->packages(), $remove));
        $linker = $this->services->linker();

        if ([] !== $remove && [] !== $remaining) {
            foreach ($remove as $package) {
                if (!\in_array($package, $localMode->packages(), true)) {
                    $io->error(\sprintf('%s is not linked. Linked are: %s.', $package, implode(', ', $localMode->packages())));

                    return Command::FAILURE;
                }
            }

            // the development mode anew with the others; Composer installs the removed packages from composer.lock
            // again
            $workspace = $localMode->workspace();
            $workspace = null !== $workspace && is_dir($workspace) ? new Workspace($workspace) : $this->services->workspaces()->resolve(null)[0];
            $exitCode = $linker->link($project, $linker->plan($project, $workspace, $remaining));
            $message = \sprintf('%s back to the release; still linked: %s.', implode(', ', $remove), implode(', ', $remaining));
        } else {
            $exitCode = $linker->unlink($project);
            $message = 'The project uses the releases of composer.lock again.';
        }

        if (0 !== $exitCode) {
            return $exitCode;
        }

        $io->success($message);
        $io->writeln($this->services->afterSwitch()->run($project));

        return Command::SUCCESS;
    }
}
