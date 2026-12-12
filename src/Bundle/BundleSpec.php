<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Bundle;

/**
 * The values bundle:init fills into the templates in templates/bundle/, validated so that every rendered file stays
 * valid (composer.json, the PSR-4 namespace, the branch alias). The templates use them as placeholders:
 *
 *   {{ package }}       theme-bundle: the name below vivace-project/
 *   {{ namespace }}     ThemeBundle: the namespace segment after Vivace\
 *   {{ description }}   one line without final period, for README.md and composer.json
 *   {{ year }}          2026: the copyright year in LICENSE
 *   {{ release_line }}  1.x, or 0.9.x before 1.0: the supported versions in SECURITY.md and the branch alias of main
 */
final class BundleSpec
{
    public const DEFAULT_RELEASE_LINE = '1.x';

    private function __construct(
        public readonly string $package,
        public readonly string $namespace,
        public readonly string $description,
        public readonly string $year,
        public readonly string $releaseLine,
    ) {
    }

    /**
     * @param string      $package     name below vivace-project/, for example theme-bundle
     * @param string|null $namespace   segment after Vivace\; null derives it from $package
     * @param string      $description one line without final period
     * @param string      $year        copyright year in LICENSE
     * @param string      $releaseLine supported release line, for example 1.x, or 0.9.x before 1.0
     */
    public static function create(string $package, ?string $namespace, string $description, string $year, string $releaseLine = self::DEFAULT_RELEASE_LINE): self
    {
        if (1 !== preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $package)) {
            throw new BundleException(\sprintf('Invalid package name "%s": use lowercase words separated by hyphens, for example theme-bundle.', $package));
        }

        $derived = null === $namespace;
        $namespace ??= self::namespaceFor($package);
        if (1 !== preg_match('/^[A-Z][A-Za-z0-9]*$/', $namespace)) {
            if ($derived) {
                throw new BundleException(\sprintf('The namespace "%s" derived from "%s" is not a valid PHP namespace segment; pass one with --namespace.', $namespace, $package));
            }

            throw new BundleException(\sprintf('Invalid namespace "%s": use one segment in StudlyCase without the Vivace\ prefix, for example ThemeBundle.', $namespace));
        }

        if ('' === $description || trim($description) !== $description) {
            throw new BundleException('The description must not be empty or start or end with whitespace.');
        }
        if (str_ends_with($description, '.')) {
            throw new BundleException(\sprintf('Write the description "%s" without final period; README.md adds it and composer.json uses none.', $description));
        }
        if (1 === preg_match('/["\\\\\r\n]/', $description)) {
            throw new BundleException(\sprintf('The description "%s" must be one line without quotes or backslashes, because it is written into composer.json.', $description));
        }

        if (1 !== preg_match('/^20\d\d$/', $year)) {
            throw new BundleException(\sprintf('Invalid copyright year "%s": use four digits, for example 2026.', $year));
        }
        // the branch alias of main is the release line with -dev, which Composer accepts as 1.x-dev and as 0.9.x-dev
        if (1 !== preg_match('/^\d+(?:\.\d+)?\.x$/', $releaseLine)) {
            throw new BundleException(\sprintf('Invalid release line "%s": use the major version followed by .x, for example 1.x, or before 1.0 the minor version as well, for example 0.9.x.', $releaseLine));
        }

        return new self($package, $namespace, $description, $year, $releaseLine);
    }

    /**
     * theme-bundle becomes ThemeBundle.
     */
    public static function namespaceFor(string $package): string
    {
        return implode('', array_map(ucfirst(...), explode('-', $package)));
    }

    /**
     * @return array<string, string> placeholder name => value
     */
    public function values(): array
    {
        return [
            'package' => $this->package,
            'namespace' => $this->namespace,
            'description' => $this->description,
            'year' => $this->year,
            'release_line' => $this->releaseLine,
        ];
    }
}
