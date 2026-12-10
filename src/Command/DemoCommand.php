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
use Symfony\Component\Filesystem\Path;
use Vivace\Cli\Demo\DemoInstaller;
use Vivace\Cli\Services;
use Vivace\Cli\Style;

#[AsCommand(name: 'demo', description: 'Sets up the Vivace demo application and starts it')]
final class DemoCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('directory', InputArgument::OPTIONAL, 'Where to put the demo', 'vivace-demo')
            ->addOption('no-serve', null, InputOption::VALUE_NONE, 'Set it up, but do not start it')
            ->addOption('serve-only', null, InputOption::VALUE_NONE, 'Start a demo set up before')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'The port of the web server', '8000')
            ->setHelp(<<<'HELP'
                Clones vivace-project/demo, installs its packages, loads its data (the fictive
                supplier for the building trade) and starts it: with the Symfony CLI if it is
                installed, else with PHP's built-in web server. Stop it with Ctrl+C, start it
                again with <info>vivace demo --serve-only</info>. Log in as anna (or marco, sophie,
                petra, lukas) with the password "demo". It needs PHP 8.4 and git.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);
        $argument = $input->getArgument('directory');
        $directory = Path::makeAbsolute(\is_string($argument) ? $argument : 'vivace-demo', $this->services->workingDirectory);
        $port = $input->getOption('port');
        if (!\is_string($port) || 1 !== preg_match('/^\d{2,5}$/', $port)) {
            $io->error('--port needs a port number.');

            return Command::INVALID;
        }

        $installer = new DemoInstaller($this->services->composer(), $this->services->processes, $this->services->phpBinary);
        if (true !== $input->getOption('serve-only')) {
            $installer->install($directory, static function (string $step) use ($io): void {
                $io->section($step);
            });
            $io->success('The demo is ready in '.$directory.'.');
        } elseif (!is_file($directory.'/bin/console')) {
            $io->error($directory.' has no demo. Run "vivace demo" without --serve-only first.');

            return Command::FAILURE;
        }

        if (true === $input->getOption('no-serve')) {
            return Command::SUCCESS;
        }

        $io->writeln(\sprintf('Open <info>http://127.0.0.1:%s/</info> and log in as <info>anna</info> with the password <info>demo</info>. Ctrl+C stops the server.', $port));

        return $installer->serve($directory, (int) $port);
    }
}
