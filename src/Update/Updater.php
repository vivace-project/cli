<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Update;

use Composer\Semver\Comparator;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Vivace\Cli\Composer\Composer;
use Vivace\Cli\Project\Json;
use Vivace\Cli\Project\Project;
use Vivace\Cli\Vivace;

/**
 * Brings the Vivace packages a project requires to their newest releases, the core packages together: they are
 * released in lockstep, so all of them get the constraint of the newest core release (^1.2 for 1.2.0, which also
 * takes a patch release of a single core package, 1.2.1 of the exporter). Every other package gets the constraint
 * of its own newest release. A new major version changes the constraint as well, which "composer update" alone
 * would never do.
 */
final class Updater
{
    public function __construct(private readonly Composer $composer)
    {
    }

    public function plan(Project $project): UpdatePlan
    {
        $composerJson = $project->composerJson();
        $required = [];
        foreach ([['require', false], ['require-dev', true]] as [$key, $dev]) {
            foreach (Json::stringMap($composerJson, $key) as $package => $constraint) {
                if (Vivace::isVivacePackage($package)) {
                    $required[$package] = [$constraint, $dev];
                }
            }
        }
        if ([] === $required) {
            throw new \RuntimeException('composer.json of the project requires no Vivace package.');
        }

        $newestCore = null;
        foreach (array_keys($required) as $package) {
            if (Vivace::isCorePackage($package)) {
                // admin-bundle gets every lockstep release; another core package can have a patch release of its own
                $newestCore = $this->newest('vivace-project/admin-bundle', $project);
                break;
            }
        }

        $updates = [];
        $upToDate = [];
        foreach ($required as $package => [$constraint, $dev]) {
            $newest = Vivace::isCorePackage($package) && null !== $newestCore ? $newestCore : $this->newest($package, $project);
            $installed = $project->installedPackage($package)?->version;
            $update = new PlannedUpdate($package, $installed, $constraint, $newest, self::caret($newest), $dev);

            if (null !== $installed && self::sameVersion($installed, $newest) && self::accepts($constraint, $newest)) {
                $upToDate[] = $update;
            } else {
                $updates[] = $update;
            }
        }

        return new UpdatePlan($updates, $upToDate);
    }

    /**
     * The newest stable release of a package, from the repositories of the project (Packagist).
     */
    private function newest(string $package, Project $project): string
    {
        $result = $this->composer->capture(['show', '--all', '--format=json', '--no-interaction', $package], $project->directory);
        try {
            $data = json_decode($result->output, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        $versions = \is_array($data) && \is_array($data['versions'] ?? null) ? $data['versions'] : [];

        $stable = [];
        foreach ($versions as $version) {
            if (\is_string($version) && 'stable' === VersionParser::parseStability($version)) {
                $stable[] = $version;
            }
        }
        if ([] === $stable) {
            throw new \RuntimeException(\sprintf('Composer found no release of %s: %s', $package, trim($result->errorOutput)));
        }

        usort($stable, static fn (string $a, string $b): int => Comparator::lessThan($a, $b) ? 1 : (Comparator::greaterThan($a, $b) ? -1 : 0));

        return $stable[0];
    }

    /**
     * ^1.2 for 1.2.0 (or v1.2.0): the minor release and everything after it up to the next major one.
     */
    private static function caret(string $version): string
    {
        $parts = explode('.', ltrim($version, 'vV'));

        return '^'.$parts[0].'.'.($parts[1] ?? '0');
    }

    private static function sameVersion(string $a, string $b): bool
    {
        try {
            return Comparator::equalTo($a, $b);
        } catch (\UnexpectedValueException) {
            return false;
        }
    }

    private static function accepts(string $constraint, string $version): bool
    {
        try {
            return Semver::satisfies($version, $constraint);
        } catch (\UnexpectedValueException) {
            return false;
        }
    }
}
