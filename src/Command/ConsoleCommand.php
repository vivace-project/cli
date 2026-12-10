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
use Symfony\Component\Console\Output\OutputInterface;
use Vivace\Cli\Services;

#[AsCommand(name: 'console', description: 'Runs the Symfony Console (bin/console) of the current project')]
final class ConsoleCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('arguments', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'The arguments of bin/console')
            ->setHelp(<<<'HELP'
                Runs bin/console of the Symfony application this directory belongs to, also from a
                subdirectory, with the arguments as they are: <info>vivace console cache:clear</info>,
                <info>vivace console debug:router --help</info>.
                HELP);
        // the arguments belong to the other program, they are not options of this command
        $this->ignoreValidationErrors();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');
        $project = $this->services->projects()->get(console: true);

        return $this->services->processes->run([$this->services->phpBinary, 'bin/console', ...$arguments], $project->directory);
    }
}
