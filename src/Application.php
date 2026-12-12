<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli;

use Symfony\Component\Console\Application as BaseApplication;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Vivace\Cli\Command\BundleInitCommand;
use Vivace\Cli\Command\ChangelogCommand;
use Vivace\Cli\Command\ComposerCommand;
use Vivace\Cli\Command\ConsoleCommand;
use Vivace\Cli\Command\DemoCommand;
use Vivace\Cli\Command\DocsCommand;
use Vivace\Cli\Command\DoctorCommand;
use Vivace\Cli\Command\LinkCommand;
use Vivace\Cli\Command\LinkStatusCommand;
use Vivace\Cli\Command\NewCommand;
use Vivace\Cli\Command\SelfUpdateCommand;
use Vivace\Cli\Command\UnlinkCommand;
use Vivace\Cli\Command\UpdateCommand;
use Vivace\Migrator\Command\MigrateCommand;

final class Application extends BaseApplication
{
    /**
     * Commands that hand their arguments to another program unchanged.
     */
    public const PROXY_COMMANDS = ['composer', 'console'];

    public function __construct(private readonly Services $services)
    {
        parent::__construct('Vivace CLI', $services->version);

        // A command loader works the same in every supported version of symfony/console, and builds only the
        // command that runs.
        $this->setCommandLoader(new FactoryCommandLoader([
            'composer' => fn (): Command => new ComposerCommand($this->services),
            'console' => fn (): Command => new ConsoleCommand($this->services),
            'demo' => fn (): Command => new DemoCommand($this->services),
            'docs' => fn (): Command => new DocsCommand($this->services),
            'doctor' => fn (): Command => new DoctorCommand($this->services),
            // the commands of the development mode in one namespace, so the help lists them together
            'dev:link' => fn (): Command => new LinkCommand($this->services),
            'dev:unlink' => fn (): Command => new UnlinkCommand($this->services),
            'dev:status' => fn (): Command => new LinkStatusCommand($this->services),
            'migrate' => static fn (): Command => new MigrateCommand(),
            'new' => fn (): Command => new NewCommand($this->services),
            'self-update' => fn (): Command => new SelfUpdateCommand($this->services),
            'selfupdate' => fn (): Command => new SelfUpdateCommand($this->services),
            'update' => fn (): Command => new UpdateCommand($this->services),
            // the tools of the maintainers of the Vivace repositories, hidden from "list"
            'bundle:init' => fn (): Command => new BundleInitCommand($this->services),
            'release:changelog' => fn (): Command => new ChangelogCommand($this->services),
        ]));
    }

    /**
     * The name in slanted letters with the version, for --version and the head of "list".
     */
    public function getLongVersion(): string
    {
        return Banner::render($this->getVersion());
    }

    /**
     * The colors of the website for the named styles, on the output and on the error output.
     */
    protected function configureIO(InputInterface $input, OutputInterface $output): void
    {
        parent::configureIO($input, $output);

        Style::configure($output->getFormatter());
        if ($output instanceof ConsoleOutputInterface) {
            Style::configure($output->getErrorOutput()->getFormatter());
        }
    }

    /**
     * The input of a run. After "composer" and "console", every argument belongs to the other program, also
     * --help, --version or -n: a "--" after the command name keeps the application from reading them as its own
     * options, so "vivace composer --version" shows the version of Composer.
     *
     * @param list<string> $argv
     */
    public static function input(array $argv): ArgvInput
    {
        if (\in_array($argv[1] ?? null, self::PROXY_COMMANDS, true) && isset($argv[2]) && '--' !== $argv[2]) {
            array_splice($argv, 2, 0, ['--']);
        }

        return new ArgvInput($argv);
    }
}
