<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli;

/**
 * Facts about Vivace the commands share.
 */
final class Vivace
{
    public const VENDOR = 'vivace-project/';

    /**
     * The packages of Vivace Core: developed in one monorepo and released in lockstep, so a project has them all
     * in the same version.
     */
    public const CORE_PACKAGES = [
        'vivace-project/admin-bundle',
        'vivace-project/admin-orm-bundle',
        'vivace-project/block-bundle',
        'vivace-project/exporter',
        'vivace-project/form-extensions',
        'vivace-project/twig-extensions',
    ];

    /**
     * The Sonata packages Vivace Core replaces. A package that requires one of them cannot run next to Vivace.
     */
    public const SONATA_CORE_PACKAGES = [
        'sonata-project/admin-bundle',
        'sonata-project/doctrine-orm-admin-bundle',
        'sonata-project/block-bundle',
        'sonata-project/exporter',
        'sonata-project/form-extensions',
        'sonata-project/twig-extensions',
    ];

    public const THEME_PACKAGE = 'vivace-project/adminlte-theme-bundle';

    public const DEMO_REPOSITORY = 'https://github.com/vivace-project/demo.git';

    public const DOCS_URL = 'https://docs.vivace-project.org/';

    public const RELEASES_API = 'https://api.github.com/repos/vivace-project/cli/releases/latest';

    /**
     * "audit-bundle" and "vivace-project/audit-bundle" name the same package.
     */
    public static function packageName(string $name): string
    {
        return str_contains($name, '/') ? $name : self::VENDOR.$name;
    }

    public static function shortName(string $name): string
    {
        return str_starts_with($name, self::VENDOR) ? substr($name, \strlen(self::VENDOR)) : $name;
    }

    public static function isVivacePackage(string $name): bool
    {
        return str_starts_with($name, self::VENDOR);
    }

    public static function isCorePackage(string $name): bool
    {
        return \in_array($name, self::CORE_PACKAGES, true);
    }
}
