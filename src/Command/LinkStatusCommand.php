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
use Symfony\Component\Console\Output\OutputInterface;
use Vivace\Cli\Project\BundleAssets;
use Vivace\Cli\Services;
use Vivace\Cli\Style;

#[AsCommand(name: 'dev:status', description: 'Shows where each Vivace package of the project comes from')]
final class LinkStatusCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);
        $project = $this->services->projects()->get();
        $status = $this->services->linkStatus();

        $rows = $status->packages($project);
        if ([] === $rows) {
            $io->warning('No Vivace package is installed (vendor/composer/installed.json).');

            return Command::SUCCESS;
        }

        $io->table(['Package', 'Version', 'Source'], array_map(static fn (array $row): array => [
            $row['package'],
            $row['version'],
            $row['linked'] ? '<info>'.$row['source'].'</info>' : $row['source'],
        ], $rows));

        if (null !== $problem = $status->inconsistency($project)) {
            $io->warning($problem);
        }
        $stale = BundleAssets::stale($project);
        if ([] !== $stale) {
            $io->warning([...$stale, 'Run "vivace console assets:install public --symlink --relative".']);
        }

        return Command::SUCCESS;
    }
}
