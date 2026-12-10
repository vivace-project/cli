<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Docs;

use Vivace\Cli\Project\Project;
use Vivace\Cli\Vivace;

/**
 * The address of the documentation of a package on docs.vivace-project.org, in the version a project has: the site
 * has every release under its number (/admin-bundle/1.2.0/), the development version as "latest" and the newest
 * release under the package's own address.
 */
final class DocsLocator
{
    /**
     * The packages of the documentation site.
     */
    public const PACKAGES = [
        'admin-bundle',
        'admin-orm-bundle',
        'block-bundle',
        'exporter',
        'form-extensions',
        'twig-extensions',
        'adminlte-theme-bundle',
        'admin-lock-bundle',
        'audit-bundle',
        'feature-flag-bundle',
        'html-min',
        'migrator',
    ];

    public function __construct(private readonly string $baseUrl = Vivace::DOCS_URL)
    {
    }

    public function url(?string $package, ?Project $project): string
    {
        if (null === $package) {
            return $this->baseUrl;
        }

        $short = Vivace::shortName($package);
        if (!\in_array($short, self::PACKAGES, true)) {
            throw new \RuntimeException(\sprintf('docs.vivace-project.org has no documentation of %s. It has: %s.', $package, implode(', ', self::PACKAGES)));
        }

        $installed = $project?->installedPackage(Vivace::packageName($short));
        if (null === $installed) {
            return $this->baseUrl.$short.'/';
        }

        return $this->baseUrl.$short.'/'.($installed->isRelease() ? ltrim($installed->version, 'vV') : 'latest').'/';
    }
}
