<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Command;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhp;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Process\ProcessResult;
use Vivace\Cli\Process\SymfonyProcessRunner;
use Vivace\Cli\Tests\Support\CliTestCase;

final class NewCommandTest extends CliTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // "composer create-project" writes the files of symfony/skeleton
        $this->processes->on(static function (array $command, ?string $directory): ?ProcessResult {
            if ('create-project' === ($command[1] ?? null)) {
                $project = $directory.'/'.$command[3];
                (new Filesystem())->dumpFile($project.'/config/bundles.php', "<?php\n\nreturn [\n    Symfony\\Bundle\\FrameworkBundle\\FrameworkBundle::class => ['all' => true],\n    Symfony\\Bundle\\DebugBundle\\DebugBundle::class => ['dev' => true],\n];\n");
                (new Filesystem())->dumpFile($project.'/.env', "APP_ENV=dev\n");
            }

            return null;
        });
    }

    #[RequiresPhp('>= 8.4')]
    public function testItSetsUpTheAdminWithTheThemeTheOrmAndALogin(): void
    {
        $tester = $this->runCommand(['command' => 'new', 'directory' => 'my-shop']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $project = $this->directory.'/my-shop';
        $composer = array_map(static fn (array $call): string => implode(' ', $call['command']), $this->processes->callsOf('composer'));
        self::assertSame([
            'composer create-project symfony/skeleton my-shop --no-interaction',
            'composer config --json extra.symfony.allow-contrib true',
            'composer config --json extra.symfony.docker false',
            'composer require symfony/twig-bundle symfony/security-bundle symfony/security-csrf symfony/translation symfony/asset vivace-project/admin-bundle symfony/orm-pack vivace-project/admin-orm-bundle vivace-project/adminlte-theme-bundle --no-interaction',
        ], $composer);

        $bundles = (string) file_get_contents($project.'/config/bundles.php');
        self::assertStringContainsString("Symfony\\Bundle\\DebugBundle\\DebugBundle::class => ['dev' => true],", $bundles);
        foreach (['VivaceTwigBundle', 'VivaceFormBundle', 'VivaceExporterBundle', 'VivaceAdminBundle', 'VivaceAdminORMBundle', 'VivaceAdminlteThemeBundle', 'KnpMenuBundle', 'StimulusBundle'] as $bundle) {
            self::assertStringContainsString($bundle."::class => ['all' => true],", $bundles);
        }

        self::assertStringContainsString("title: 'My Shop'", (string) file_get_contents($project.'/config/packages/vivace_admin.yaml'));
        self::assertStringContainsString("admin: { password: '%env(VIVACE_ADMIN_PASSWORD_HASH)%', roles: ['ROLE_SUPER_ADMIN'] }", (string) file_get_contents($project.'/config/packages/security.yaml'));
        self::assertStringContainsString('@VivaceAdminlteTheme/security/layout.html.twig', (string) file_get_contents($project.'/templates/security/login.html.twig'));
        self::assertStringContainsString('VIVACE_ADMIN_PASSWORD_HASH=', (string) file_get_contents($project.'/.env'));
        self::assertFileExists($project.'/src/Controller/AdminLoginController.php');
        self::assertFileExists($project.'/config/routes/vivace_admin.yaml');

        // only the hash is stored; the password is printed once
        self::assertSame(1, preg_match("/^VIVACE_ADMIN_PASSWORD_HASH='([^']+)'$/m", (string) file_get_contents($project.'/.env.local'), $hash));
        self::assertSame(1, preg_match('/with the password (\S+)/', self::display($tester), $password));
        self::assertTrue(password_verify($password[1] ?? '', $hash[1] ?? ''));
        if (\extension_loaded('pdo_sqlite')) {
            self::assertStringContainsString('DATABASE_URL="sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db"', (string) file_get_contents($project.'/.env.local'));
        }

        self::assertSame([
            'php bin/console cache:clear --no-interaction',
            'php bin/console assets:install --symlink --relative --no-interaction',
            'php bin/console lint:container --no-interaction',
            'php bin/console debug:router vivace_admin_dashboard --no-interaction',
        ], array_map(static fn (array $call): string => implode(' ', $call['command']), $this->processes->callsOf('php')));
    }

    public function testWithoutThemeAndOrm(): void
    {
        $tester = $this->runCommand(['command' => 'new', 'directory' => 'plain', '--no-theme' => true, '--no-orm' => true, '--user' => 'anna', '--title' => 'Back Office', '--symfony' => '7.4.*']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $composer = array_map(static fn (array $call): string => implode(' ', $call['command']), $this->processes->callsOf('composer'));
        self::assertSame('composer create-project symfony/skeleton plain 7.4.* --no-interaction', $composer[0]);
        self::assertSame('composer require symfony/twig-bundle symfony/security-bundle symfony/security-csrf symfony/translation symfony/asset vivace-project/admin-bundle --no-interaction', $composer[3]);

        $project = $this->directory.'/plain';
        self::assertStringNotContainsString('VivaceAdminORMBundle', (string) file_get_contents($project.'/config/bundles.php'));
        self::assertStringContainsString('@VivaceAdmin/standard_layout.html.twig', (string) file_get_contents($project.'/templates/security/login.html.twig'));
        self::assertStringContainsString('anna: {', (string) file_get_contents($project.'/config/packages/security.yaml'));
        self::assertStringNotContainsString('DATABASE_URL', (string) file_get_contents($project.'/.env.local'));
        self::assertStringContainsString("title: 'Back Office'", (string) file_get_contents($project.'/config/packages/vivace_admin.yaml'));
    }

    public function testAnExistingDirectoryWithFilesIsRefused(): void
    {
        (new Filesystem())->dumpFile($this->directory.'/taken/README.md', 'mine');

        $tester = $this->runCommand(['command' => 'new', 'directory' => 'taken', '--no-theme' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('exists and is not empty', self::display($tester));
        self::assertSame([], $this->processes->calls);
    }

    /**
     * The real thing: symfony/skeleton and the Vivace packages from Packagist, then the container and the login
     * page of the new project.
     */
    #[Group('network')]
    #[RequiresPhp('>= 8.4')]
    public function testANewProjectWorks(): void
    {
        $this->processes = new \Vivace\Cli\Tests\Support\FakeProcessRunner();
        $real = new SymfonyProcessRunner();
        $this->processes->executables = ['composer' => (string) $real->find('composer')];
        $this->processes->on(static fn (array $command, ?string $directory, array $environment): ProcessResult => $real->capture($command, $directory, $environment));

        $tester = $this->runCommand(['command' => 'new', 'directory' => 'real']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $router = $real->capture(['php', 'bin/console', 'debug:router', 'admin_login'], $this->directory.'/real');
        self::assertTrue($router->isSuccessful(), $router->output.$router->errorOutput);
    }
}
