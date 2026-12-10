<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Support;

use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Project\Json;

/**
 * Projects and workspaces as files: composer.json, composer.lock, vendor/composer/installed.json with the package
 * directories, checkouts with their branch alias.
 */
final class Fixtures
{
    /**
     * @param array<string, string>                $packages name => installed version
     * @param array<string, array<string, string>> $requires name => requirements of the package
     * @param array<string, string>                $linked   name => checkout directory (symlinked into vendor/)
     * @param array<string, mixed>                 $composer more of composer.json
     */
    public static function project(string $directory, array $packages, array $requires = [], array $linked = [], array $composer = [], bool $console = false): void
    {
        $filesystem = new Filesystem();
        $require = [];
        foreach ($packages as $name => $version) {
            $require[$name] = '^1.0';
        }
        Json::write($directory.'/composer.json', ['name' => 'acme/app', 'type' => 'project', 'require' => $require] + $composer);

        $locked = [];
        $installed = [];
        foreach ($packages as $name => $version) {
            $locked[] = ['name' => $name, 'version' => $version, 'require' => $requires[$name] ?? (object) []];
            $installed[] = [
                'name' => $name,
                'version' => $version,
                'version_normalized' => self::normalize($version),
                'require' => $requires[$name] ?? (object) [],
                'install-path' => '../'.$name,
            ];
            if (isset($linked[$name])) {
                $filesystem->mkdir(\dirname($directory.'/vendor/'.$name));
                $filesystem->symlink($linked[$name], $directory.'/vendor/'.$name);
            } else {
                $filesystem->mkdir($directory.'/vendor/'.$name);
            }
        }
        Json::write($directory.'/composer.lock', ['packages' => $locked, 'packages-dev' => []]);
        Json::write($directory.'/vendor/composer/installed.json', ['packages' => $installed, 'dev' => true, 'dev-package-names' => []]);
        file_put_contents($directory.'/symfony.lock', "{}\n");

        if ($console) {
            $filesystem->dumpFile($directory.'/bin/console', "<?php\n");
        }
    }

    /**
     * A checkout in the workspace: core packages in core/packages/<name>, the others in <name>.
     */
    public static function checkout(string $workspace, string $name, bool $core = false, string $alias = '1.x-dev'): string
    {
        $short = substr($name, \strlen('vivace-project/'));
        $directory = $workspace.'/'.($core ? 'core/packages/' : '').$short;
        Json::write($directory.'/composer.json', ['name' => $name, 'extra' => ['branch-alias' => ['dev-main' => $alias]]]);

        return $directory;
    }

    /**
     * A bundle with public files in a package directory, as assets:install would find it.
     */
    public static function bundle(string $packageDirectory, string $class): void
    {
        (new Filesystem())->dumpFile($packageDirectory.'/src/'.$class.'.php', "<?php\n");
        (new Filesystem())->mkdir($packageDirectory.'/src/Resources/public');
    }

    public static function gitInit(string $directory): void
    {
        (new Filesystem())->mkdir($directory);
        exec('git -C '.escapeshellarg($directory).' init -q 2>&1');
    }

    private static function normalize(string $version): string
    {
        if (str_ends_with($version, '-dev')) {
            return str_replace('x', '9999999', substr($version, 0, -4)).'.9999999.9999999-dev';
        }

        return ltrim($version, 'v').'.0';
    }
}
