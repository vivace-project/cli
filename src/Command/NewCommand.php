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
use Vivace\Cli\Create\CreateOptions;
use Vivace\Cli\Create\ProjectCreator;
use Vivace\Cli\Services;
use Vivace\Cli\Style;

#[AsCommand(name: 'new', description: 'Creates a Symfony project with the Vivace admin, ready to log in')]
final class NewCommand extends Command
{
    public function __construct(private readonly Services $services)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('directory', InputArgument::REQUIRED, 'The directory of the new project; it must not exist or be empty')
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'The title of the admin (default: from the name of the directory)')
            ->addOption('no-theme', null, InputOption::VALUE_NONE, 'Without the AdminLTE 4 theme: the admin\'s own layout (AdminLTE 2, Bootstrap 3); needed below PHP 8.4')
            ->addOption('no-orm', null, InputOption::VALUE_NONE, 'Without the Doctrine ORM and its admin integration, for a storage of your own')
            ->addOption('symfony', null, InputOption::VALUE_REQUIRED, 'The version of Symfony, for example 7.4.* (default: the newest one this PHP can run)')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'The name of the admin user', 'admin')
            ->addOption('no-sqlite', null, InputOption::VALUE_NONE, 'Keep the database of the Doctrine recipe (.env) instead of a SQLite file')
            ->setHelp(<<<'HELP'
                Creates a Symfony project (symfony/skeleton) with the Vivace admin, as its
                installation guide describes it:

                  * vivace-project/admin-bundle with the bundles it needs in config/bundles.php
                  * vivace-project/admin-orm-bundle and the Doctrine ORM (symfony/orm-pack)
                  * vivace-project/adminlte-theme-bundle, the AdminLTE 4 theme (PHP 8.4)
                  * config/packages/vivace_admin.yaml with the role security handler
                  * config/routes/vivace_admin.yaml below /admin
                  * a firewall with a login page at /admin/login and one user with the role
                    ROLE_SUPER_ADMIN, its password hash in .env.local (not committed)
                  * a SQLite database in var/ through .env.local

                It ends with assets:install and checks the container and the routes. Start the
                server (symfony serve, or php -S 127.0.0.1:8000 -t public) and log in at
                /admin/login with the name and the password it prints. Then create your first
                admin: https://docs.vivace-project.org/admin-bundle/stable/getting_started/creating_an_admin.html
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new Style($input, $output);

        $argument = $input->getArgument('directory');
        $directory = Path::makeAbsolute(\is_string($argument) ? $argument : '', $this->services->workingDirectory);
        $title = $input->getOption('title');
        $symfony = $input->getOption('symfony');
        $user = $input->getOption('user');
        if (!\is_string($user) || 1 !== preg_match('/^[A-Za-z0-9_.@-]+$/', $user)) {
            $io->error('The user name may contain letters, digits and _ . @ - only.');

            return Command::INVALID;
        }

        $options = new CreateOptions(
            \is_string($title) && '' !== $title ? $title : ucwords(str_replace(['-', '_', '.'], ' ', basename($directory))),
            true !== $input->getOption('no-theme'),
            true !== $input->getOption('no-orm'),
            \is_string($symfony) && '' !== $symfony ? $symfony : null,
            $user,
            true !== $input->getOption('no-sqlite') && \extension_loaded('pdo_sqlite'),
        );

        $creator = new ProjectCreator($this->services->composer(), $this->services->processes, $this->services->phpBinary);
        $password = $creator->create($directory, $options, static function (string $step) use ($io): void {
            $io->section($step);
        });

        $io->success(\sprintf('The project %s is ready.', $directory));
        $io->writeln([
            '  <info>cd '.Path::makeRelative($directory, $this->services->workingDirectory).'</info>',
            '  <info>symfony serve</info>   (or php -S 127.0.0.1:8000 -t public)',
            '',
            '  Log in at /admin/login as <info>'.$user.'</info> with the password <info>'.$password.'</info>',
            '  (only its hash is stored, in .env.local: note the password now).',
            '',
            '  Next: create your first admin, https://docs.vivace-project.org/admin-bundle/stable/getting_started/creating_an_admin.html',
        ]);
        if ($options->orm && !$options->sqlite) {
            $io->note('The database is the one of DATABASE_URL in .env; set it in .env.local.');
        }

        return Command::SUCCESS;
    }
}
