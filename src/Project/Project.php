<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Project;

use Symfony\Component\Filesystem\Path;
use Vivace\Cli\Vivace;

/**
 * A Composer project: the directory of its composer.json.
 */
final class Project
{
    public function __construct(public readonly string $directory)
    {
    }

    public function path(string $relative): string
    {
        return $this->directory.'/'.$relative;
    }

    /**
     * @return array<string, mixed>
     */
    public function composerJson(): array
    {
        return Json::read($this->path('composer.json'));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function composerLock(): ?array
    {
        return is_file($this->path('composer.lock')) ? Json::read($this->path('composer.lock')) : null;
    }

    public function hasConsole(): bool
    {
        return is_file($this->path('bin/console'));
    }

    public function vendorDirectory(): string
    {
        $config = $this->composerJson()['config'] ?? [];
        $directory = \is_array($config) && \is_string($config['vendor-dir'] ?? null) ? $config['vendor-dir'] : 'vendor';

        return Path::makeAbsolute($directory, $this->directory);
    }

    /**
     * The public directory of a Symfony application: extra.public-dir, as Symfony Flex reads it, else public/.
     */
    public function publicDirectory(): string
    {
        $extra = $this->composerJson()['extra'] ?? [];
        $directory = \is_array($extra) && \is_string($extra['public-dir'] ?? null) ? $extra['public-dir'] : 'public';

        return Path::makeAbsolute($directory, $this->directory);
    }

    /**
     * @return list<InstalledPackage>
     */
    public function installedPackages(): array
    {
        $vendor = $this->vendorDirectory();
        $file = $vendor.'/composer/installed.json';
        if (!is_file($file)) {
            return [];
        }

        $data = Json::read($file);
        // Composer 2 wraps the list in "packages"; Composer 1 wrote the list itself
        $packages = isset($data['packages']) ? Json::objectList($data, 'packages') : Json::objectList(['packages' => array_values($data)], 'packages');

        $result = [];
        foreach ($packages as $package) {
            $name = $package['name'] ?? null;
            if (!\is_string($name)) {
                continue;
            }
            $installPath = \is_string($package['install-path'] ?? null) ? $package['install-path'] : '../'.$name;

            $result[] = new InstalledPackage(
                $name,
                \is_string($package['version'] ?? null) ? $package['version'] : '',
                \is_string($package['version_normalized'] ?? null) ? $package['version_normalized'] : '',
                Path::makeAbsolute($installPath, $vendor.'/composer'),
                Json::stringMap($package, 'require'),
                is_link($vendor.'/'.$name),
            );
        }

        return $result;
    }

    public function installedPackage(string $name): ?InstalledPackage
    {
        foreach ($this->installedPackages() as $package) {
            if ($package->name === $name) {
                return $package;
            }
        }

        return null;
    }

    /**
     * @return list<InstalledPackage>
     */
    public function installedVivacePackages(): array
    {
        return array_values(array_filter($this->installedPackages(), static fn (InstalledPackage $package): bool => Vivace::isVivacePackage($package->name)));
    }

    /**
     * The Vivace packages composer.lock names, in its order.
     *
     * @return list<string>
     */
    public function lockedVivacePackages(): array
    {
        $lock = $this->composerLock() ?? [];
        $names = [];
        foreach ([...Json::objectList($lock, 'packages'), ...Json::objectList($lock, 'packages-dev')] as $package) {
            $name = $package['name'] ?? null;
            if (\is_string($name) && Vivace::isVivacePackage($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
