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
use Vivace\Cli\Docs\BrowserOpener;
use Vivace\Cli\Docs\DocsLocator;
use Vivace\Cli\Services;

#[AsCommand(name: 'docs', description: 'Opens the documentation of a Vivace package in the version the project has')]
final class DocsCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('package', InputArgument::OPTIONAL, 'The package, for example admin-bundle; without one, the start page')
            ->addOption('print', null, InputOption::VALUE_NONE, 'Only print the address')
            ->setHelp(<<<'HELP'
                Opens docs.vivace-project.org in the browser: the documentation of the package in
                the version the project this directory belongs to has installed, "latest" for a
                development version, and the newest release outside a project.

                  <info>vivace docs admin-bundle</info>
                  <info>vivace docs adminlte-theme-bundle --print</info>
                HELP);
    }

    public function complete(CompletionInput $input, CompletionSuggestions $suggestions): void
    {
        if ($input->mustSuggestArgumentValuesFor('package')) {
            $suggestions->suggestValues(DocsLocator::PACKAGES);
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $package = $input->getArgument('package');
        $url = (new DocsLocator())->url(\is_string($package) ? $package : null, $this->services->projects()->find());

        if (true === $input->getOption('print') || !(new BrowserOpener($this->services->processes))->open($url)) {
            $output->writeln($url);
        }

        return Command::SUCCESS;
    }
}
