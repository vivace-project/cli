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
use Vivace\Cli\Doctor\Doctor;
use Vivace\Cli\Doctor\Status;
use Vivace\Cli\Services;
use Vivace\Cli\Style;

#[AsCommand(name: 'doctor', description: 'Checks the project for problems with its Vivace packages')]
final class DoctorCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('no-audit', null, InputOption::VALUE_NONE, 'Skip "composer audit", which needs the network')
            ->setHelp(<<<'HELP'
                Checks the project this directory belongs to:

                  * PHP and the extensions the installed Vivace packages require
                  * the core packages in lockstep (one version for all six)
                  * the Vivace packages, the theme among them, accept each other's versions
                  * the public files of the bundles are installed (public/bundles/)
                  * a development mode of <info>vivace dev:link</info> that does not match vendor/
                  * Sonata packages that cannot run next to Vivace (composer.lock)
                  * published vulnerabilities of the installed packages (composer audit)

                Exit code 0 when nothing failed (warnings included), 1 otherwise.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);
        $project = $this->services->projects()->get();
        $doctor = new Doctor($this->services->composer(), $this->services->linkStatus());

        $io->title('Vivace doctor: '.$project->directory);
        $failed = false;
        foreach ($doctor->check($project, true !== $input->getOption('no-audit')) as $result) {
            [$label, $style] = match ($result->status) {
                Status::Pass => ['OK', 'info'],
                Status::Warning => ['WARN', 'comment'],
                Status::Failure => ['FAIL', 'error'],
            };
            $failed = $failed || Status::Failure === $result->status;

            $io->writeln(\sprintf('<%1$s>[%2$s]</%1$s> <options=bold>%3$s</>: %4$s', $style, $label, $result->title, $result->summary));
            foreach ($result->details as $detail) {
                $io->writeln('       - '.$detail);
            }
        }
        $io->newLine();

        if ($failed) {
            $io->error('Some checks failed.');

            return Command::FAILURE;
        }
        $io->success('No check failed.');

        return Command::SUCCESS;
    }
}
