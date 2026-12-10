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
use Vivace\Cli\Link\LocalMode;
use Vivace\Cli\Link\Workspace;
use Vivace\Cli\Project\Project;
use Vivace\Cli\Services;
use Vivace\Cli\Style;

#[AsCommand(name: 'composer', description: 'Runs Composer without memory limit, and keeps the development mode of "dev:link"')]
final class ComposerCommand extends Command
{
    /**
     * Composer commands that change vendor/: after them, the development mode is restored.
     */
    private const CHANGING = ['install', 'i', 'update', 'u', 'upgrade', 'up', 'require', 'r', 'remove', 'rm', 'uninstall', 'reinstall'];

    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('arguments', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'The arguments of Composer')
            ->setHelp(<<<'HELP'
                Runs Composer with the arguments as they are, without the memory limit of PHP:
                <info>vivace composer update</info>, <info>vivace composer require symfony/mailer</info>,
                <info>vivace composer --version</info>. It takes the Composer in the PATH; without one,
                it downloads the latest stable composer.phar once into its cache directory and
                checks it against the SHA-256 that getcomposer.org publishes.

                In a project in the development mode of <info>vivace dev:link</info>, a plain
                <info>composer update</info> installs the released packages again and leaves the
                development mode behind. After a Composer command that changes vendor/ (install,
                update, require, remove, reinstall), this command links the same packages
                again, so the development mode stays.
                HELP);
        // the arguments belong to the other program, they are not options of this command
        $this->ignoreValidationErrors();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');
        $directory = $this->services->workingDirectory;

        $exitCode = $this->services->composer()->run($arguments, $directory);
        if (0 !== $exitCode || !is_file($directory.'/composer.json') || !self::changesVendor($arguments)) {
            return $exitCode;
        }

        $project = new Project((string) realpath($directory));
        $localMode = new LocalMode($project);
        if (!$localMode->isActive() || [] === $localMode->packages()) {
            return $exitCode;
        }

        $io = new Style($input, $output);
        $io->note('The project is in the development mode: linking '.implode(', ', $localMode->packages()).' again.');

        $workspaceDirectory = $localMode->workspace();
        $workspace = null !== $workspaceDirectory && is_dir($workspaceDirectory)
            ? new Workspace($workspaceDirectory)
            : $this->services->workspaces()->resolve(null)[0];

        $linker = $this->services->linker();
        $exitCode = $linker->link($project, $linker->plan($project, $workspace, $localMode->packages()));
        if (0 === $exitCode) {
            $io->writeln($this->services->afterSwitch()->run($project));
        }

        return $exitCode;
    }

    /**
     * @param list<string> $arguments
     */
    private static function changesVendor(array $arguments): bool
    {
        foreach ($arguments as $argument) {
            // Composer working on another directory: the development mode of this one is not concerned
            if ('-d' === $argument || str_starts_with($argument, '--working-dir')) {
                return false;
            }
        }
        foreach ($arguments as $argument) {
            if (!str_starts_with($argument, '-')) {
                return \in_array($argument, self::CHANGING, true);
            }
        }

        return false;
    }
}
