<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Project;

/**
 * The public files of the bundles of a project, which assets:install puts below public/bundles/ under the name of
 * the bundle in lower case without "bundle" (VivaceAdminBundle in vivaceadmin).
 */
final class BundleAssets
{
    /**
     * The asset directories of the bundles in a package: a bundle class (a file *Bundle.php in the package, in src/
     * or in src/Bridge/Symfony/) with a public/ or Resources/public/ directory next to it.
     *
     * @return list<string>
     */
    public static function names(string $packageDirectory): array
    {
        $names = [];
        $candidates = [...(glob($packageDirectory.'/src/*Bundle.php') ?: []), ...(glob($packageDirectory.'/src/Bridge/Symfony/*Bundle.php') ?: []), ...(glob($packageDirectory.'/*Bundle.php') ?: [])];
        foreach ($candidates as $file) {
            $directory = \dirname($file);
            // a bundle's path is the directory of its class, the package root for an AbstractBundle in src/
            $publicDirectories = [$directory.'/Resources/public', $directory.'/public'];
            if ('src' === basename($directory)) {
                $publicDirectories[] = \dirname($directory).'/public';
            }
            foreach ($publicDirectories as $public) {
                if (is_dir($public)) {
                    $names[] = (string) preg_replace('/bundle$/', '', strtolower(basename($file, '.php')));
                    break;
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The assets of linked packages that do not follow the checkout: a copy taken when they were installed, or a
     * symlink to another place. A change in the checkout (a new build of the theme) would not arrive.
     *
     * @return list<string>
     */
    public static function stale(Project $project): array
    {
        $public = $project->publicDirectory();
        $problems = [];
        foreach ($project->installedVivacePackages() as $package) {
            if (!$package->linked) {
                continue;
            }
            $source = realpath($project->vendorDirectory().'/'.$package->name);
            foreach (self::names($package->installPath) as $name) {
                $path = $public.'/bundles/'.$name;
                if (!file_exists($path)) {
                    continue;
                }
                $relative = basename($public).'/bundles/'.$name;
                if (!is_link($path)) {
                    $problems[] = \sprintf('%s: %s is a copy, changes in the checkout do not arrive', $package->name, $relative);
                } elseif (false !== $source && !str_starts_with(realpath($path).'/', $source.'/')) {
                    $problems[] = \sprintf('%s: %s does not point to the checkout', $package->name, $relative);
                }
            }
        }

        return $problems;
    }
}
