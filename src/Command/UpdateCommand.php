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
use Vivace\Cli\Link\LocalMode;
use Vivace\Cli\Services;
use Vivace\Cli\Style;
use Vivace\Cli\Update\PlannedUpdate;
use Vivace\Cli\Update\Updater;

#[AsCommand(name: 'update', description: 'Brings all Vivace packages of the project together to their newest releases')]
final class UpdateCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would change')
            ->setHelp(<<<'HELP'
                Requires the Vivace packages of composer.json anew at their newest releases, with
                <info>composer require ... --with-all-dependencies</info>: the six core packages
                together at the newest core release (they are released in lockstep), every other
                Vivace package at its own newest release. The constraints become ^<major>.<minor>
                of that release, so a new major version is taken as well; read its upgrade notes.

                Composer refuses a release that does not fit the PHP or the Symfony of the project
                and says why. Not in the development mode of <info>vivace dev:link</info>: run dev:unlink first.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);
        $project = $this->services->projects()->get();
        if ((new LocalMode($project))->isActive()) {
            $io->error('The project is in the development mode of "vivace dev:link". Run "vivace dev:unlink" first.');

            return Command::FAILURE;
        }

        $plan = (new Updater($this->services->composer()))->plan($project);

        $rows = array_map(static fn (PlannedUpdate $update): array => [
            $update->package.($update->dev ? ' (dev)' : ''),
            $update->installed ?? 'not installed',
            $update->currentConstraint,
            $update->newest,
            $update->constraint,
        ], [...$plan->updates, ...$plan->upToDate]);
        $io->table(['Package', 'Installed', 'Constraint', 'Newest', 'New constraint'], $rows);

        if ([] === $plan->updates) {
            $io->success('Every Vivace package is at its newest release.');

            return Command::SUCCESS;
        }

        foreach ($plan->commands() as $command) {
            $io->writeln('  composer '.implode(' ', $command));
        }
        $io->newLine();
        if (true === $input->getOption('dry-run')) {
            $io->note('Dry run: nothing changed.');

            return Command::SUCCESS;
        }

        foreach ($plan->commands() as $command) {
            $exitCode = $this->services->composer()->run($command, $project->directory);
            if (0 !== $exitCode) {
                $io->error('Composer did not take the new releases; its output above says why.');

                return $exitCode;
            }
        }
        $io->success('The Vivace packages are at their newest releases.');

        return Command::SUCCESS;
    }
}
