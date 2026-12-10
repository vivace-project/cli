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
use Vivace\Cli\SelfUpdate\SelfUpdater;
use Vivace\Cli\Services;
use Vivace\Cli\Style;

#[AsCommand(name: 'self-update', description: 'Replaces the PHAR with the newest release', aliases: ['selfupdate'])]
final class SelfUpdateCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('check', null, InputOption::VALUE_NONE, 'Only tell whether a newer release exists')
            ->addOption('verify-attestation', null, InputOption::VALUE_NONE, 'Also verify the build provenance with the GitHub CLI (gh attestation verify)')
            ->setHelp(<<<'HELP'
                Downloads the newest release of vivace.phar from GitHub, checks it against the
                SHA-256 published with the release and replaces the running PHAR with it. With
                --verify-attestation, the GitHub CLI checks in addition that the PHAR was built
                by the release workflow of vivace-project/cli.

                Installed with Composer (composer global require vivace-project/cli), the CLI is
                updated by Composer: composer global update vivace-project/cli.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);
        $phar = $this->services->pharPath;
        if (null === $phar) {
            $io->error('This CLI does not run as a PHAR. Installed with Composer, update it with Composer: composer global update vivace-project/cli');

            return Command::FAILURE;
        }

        $updater = new SelfUpdater($this->services->http, $this->services->processes);
        $release = $updater->latest();
        if (!$updater->isNewer($release, $this->services->version)) {
            $io->success(\sprintf('You have the newest release (%s).', $this->services->version));

            return Command::SUCCESS;
        }
        if (true === $input->getOption('check')) {
            $io->writeln(\sprintf('Release %s is available, you have %s. Run "vivace self-update".', $release->version, $this->services->version));

            return Command::SUCCESS;
        }

        if (!is_writable($phar) || !is_writable(\dirname($phar))) {
            $io->error(\sprintf('%s cannot be replaced: no permission to write it or its directory.', $phar));

            return Command::FAILURE;
        }

        $message = \sprintf('<info>Updated from %s to %s.</info>', $this->services->version, $release->version);
        $updater->install($release, $phar, true === $input->getOption('verify-attestation'));
        // Nothing more may be loaded from the PHAR now: its file is the new release, at other offsets. The output
        // only uses classes that are loaded already.
        $output->writeln($message);

        return Command::SUCCESS;
    }
}
