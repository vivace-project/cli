<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Create;

use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Composer\Composer;
use Vivace\Cli\Process\ProcessRunner;

/**
 * Creates a Symfony project with the Vivace admin, the Doctrine ORM integration and the AdminLTE theme, set up as
 * the installation guide of the admin describes it: the bundles, the configuration, the routes, a firewall with a
 * login page and one user. The result shows the empty dashboard after the login.
 */
final class ProjectCreator
{
    /**
     * The bundles of the admin. Symfony Flex registers those with a recipe or a bundle class at the top level of
     * the package, not the bundles of form-extensions, twig-extensions and exporter.
     */
    private const BUNDLES = [
        'Symfony\UX\StimulusBundle\StimulusBundle',
        'Knp\Bundle\MenuBundle\KnpMenuBundle',
        'Vivace\Twig\Bridge\Symfony\VivaceTwigBundle',
        'Vivace\Form\Bridge\Symfony\VivaceFormBundle',
        'Vivace\BlockBundle\VivaceBlockBundle',
        'Vivace\Exporter\Bridge\Symfony\VivaceExporterBundle',
        'Vivace\AdminBundle\VivaceAdminBundle',
    ];

    public function __construct(
        private readonly Composer $composer,
        private readonly ProcessRunner $processes,
        private readonly string $phpBinary,
    ) {
    }

    /**
     * @param \Closure(string): void $progress
     *
     * @return string the password of the admin user
     */
    public function create(string $directory, CreateOptions $options, \Closure $progress): string
    {
        if (file_exists($directory) && (!is_dir($directory) || [] !== array_diff(scandir($directory) ?: [], ['.', '..']))) {
            throw new \RuntimeException(\sprintf('%s exists and is not empty.', $directory));
        }
        if ($options->theme && \PHP_VERSION_ID < 80400) {
            throw new \RuntimeException('The AdminLTE theme needs PHP 8.4. Run with PHP 8.4 or newer, or without the theme (--no-theme).');
        }

        $progress('Creating the Symfony project');
        $parent = \dirname($directory);
        (new Filesystem())->mkdir($parent);
        $this->composer(['create-project', 'symfony/skeleton', basename($directory), ...(null !== $options->symfonyVersion ? [$options->symfonyVersion] : []), '--no-interaction'], $parent);

        // the recipes of the contrib repository (KnpMenuBundle) apply without a question, and the recipes add no
        // Docker files
        $this->composer(['config', '--json', 'extra.symfony.allow-contrib', 'true'], $directory);
        $this->composer(['config', '--json', 'extra.symfony.docker', 'false'], $directory);

        $progress('Installing the Vivace admin');
        $this->composer(['require', ...$this->packages($options), '--no-interaction'], $directory);

        $progress('Configuring the admin, the routes and the login');
        $this->registerBundles($directory, $options);
        $password = $this->writeFiles($directory, $options);

        $progress('Installing the assets and checking the container');
        $this->console($directory, ['cache:clear']);
        $this->console($directory, ['assets:install', '--symlink', '--relative']);
        $this->console($directory, ['lint:container']);
        $this->console($directory, ['debug:router', 'vivace_admin_dashboard']);

        return $password;
    }

    /**
     * @return list<string>
     */
    public function packages(CreateOptions $options): array
    {
        $packages = [
            'symfony/twig-bundle',
            'symfony/security-bundle',
            'symfony/security-csrf',
            'symfony/translation',
            'symfony/asset',
            'vivace-project/admin-bundle',
        ];
        if ($options->orm) {
            $packages[] = 'symfony/orm-pack';
            $packages[] = 'vivace-project/admin-orm-bundle';
        }
        if ($options->theme) {
            $packages[] = 'vivace-project/adminlte-theme-bundle';
        }

        return $packages;
    }

    /**
     * Adds the bundles Flex leaves out to config/bundles.php and writes it again in the format of Flex.
     */
    public function registerBundles(string $directory, CreateOptions $options): void
    {
        $file = $directory.'/config/bundles.php';
        $bundles = is_file($file) ? self::load($file) : [];

        $required = self::BUNDLES;
        if ($options->orm) {
            $required[] = 'Vivace\AdminORMBundle\VivaceAdminORMBundle';
        }
        if ($options->theme) {
            $required[] = 'Vivace\AdminlteThemeBundle\VivaceAdminlteThemeBundle';
        }
        foreach ($required as $bundle) {
            $bundles[$bundle] ??= ['all' => true];
        }

        (new Filesystem())->dumpFile($file, Templates::bundles($bundles));
    }

    /**
     * @return string the password of the admin user
     */
    public function writeFiles(string $directory, CreateOptions $options): string
    {
        $password = self::password();
        $filesystem = new Filesystem();

        $filesystem->dumpFile($directory.'/config/packages/vivace_admin.yaml', Templates::adminConfiguration($options));
        $filesystem->dumpFile($directory.'/config/routes/vivace_admin.yaml', Templates::adminRoutes());
        $filesystem->dumpFile($directory.'/config/packages/security.yaml', Templates::security($options));
        $filesystem->dumpFile($directory.'/src/Controller/AdminLoginController.php', Templates::loginController());
        $filesystem->dumpFile($directory.'/templates/security/login.html.twig', Templates::loginTemplate($options));
        $filesystem->dumpFile($directory.'/templates/admin/user_block.html.twig', Templates::userBlock($options));

        $env = $directory.'/.env';
        $content = is_file($env) ? (string) file_get_contents($env) : '';
        if (!str_contains($content, 'VIVACE_ADMIN_PASSWORD_HASH')) {
            $filesystem->dumpFile($env, rtrim($content, "\n")."\n".Templates::envDefaults());
        }

        // SQLite needs no database server, so the project runs at once; .env keeps the recipe's URL for later
        $databaseUrl = $options->orm && $options->sqlite ? 'sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db' : null;
        $filesystem->dumpFile($directory.'/.env.local', Templates::envLocal(password_hash($password, \PASSWORD_BCRYPT), $databaseUrl));

        return $password;
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private static function load(string $file): array
    {
        $bundles = (static fn (): mixed => require $file)();
        if (!\is_array($bundles)) {
            throw new \RuntimeException(\sprintf('%s does not return an array.', $file));
        }

        $result = [];
        foreach ($bundles as $class => $environments) {
            $result[(string) $class] = [];
            foreach (\is_array($environments) ? $environments : [] as $environment => $enabled) {
                $result[(string) $class][(string) $environment] = (bool) $enabled;
            }
        }

        return $result;
    }

    private static function password(): string
    {
        $characters = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $password = '';
        for ($i = 0; $i < 20; ++$i) {
            $password .= $characters[random_int(0, \strlen($characters) - 1)];
        }

        return $password;
    }

    /**
     * @param list<string> $arguments
     */
    private function composer(array $arguments, string $directory): void
    {
        if (0 !== $this->composer->run($arguments, $directory)) {
            throw new \RuntimeException(\sprintf('"composer %s" failed; its output above says why.', implode(' ', $arguments)));
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function console(string $directory, array $arguments): void
    {
        $result = $this->processes->capture([$this->phpBinary, 'bin/console', ...$arguments, '--no-interaction'], $directory);
        if (!$result->isSuccessful()) {
            throw new \RuntimeException(\sprintf("\"bin/console %s\" failed:\n%s", implode(' ', $arguments), trim($result->output."\n".$result->errorOutput)));
        }
    }
}
