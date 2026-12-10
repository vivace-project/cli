<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Doctor;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Vivace\Cli\Composer\Composer;
use Vivace\Cli\Link\LinkStatus;
use Vivace\Cli\Project\BundleAssets;
use Vivace\Cli\Project\InstalledPackage;
use Vivace\Cli\Project\Json;
use Vivace\Cli\Project\Project;
use Vivace\Cli\Vivace;

/**
 * Checks a project for the problems that are easy to miss with Vivace: a PHP or an extension the packages need,
 * core packages that are not in lockstep, packages that do not fit together, assets that were never installed, a
 * development mode left behind, Sonata packages that cannot run next to Vivace and published vulnerabilities.
 */
final class Doctor
{
    /**
     * @param \Closure(string): bool $extensionLoaded
     */
    public function __construct(
        private readonly Composer $composer,
        private readonly LinkStatus $linkStatus,
        private readonly string $phpVersion = \PHP_MAJOR_VERSION.'.'.\PHP_MINOR_VERSION.'.'.\PHP_RELEASE_VERSION,
        private readonly ?\Closure $extensionLoaded = null,
    ) {
    }

    /**
     * @return list<CheckResult>
     */
    public function check(Project $project, bool $audit = true): array
    {
        $packages = $project->installedVivacePackages();
        $results = [];

        if ([] === $packages) {
            $results[] = new CheckResult('Vivace packages', Status::Failure, 'No Vivace package is installed (vendor/composer/installed.json). Run "composer install".');
        } else {
            $results[] = $this->platform($packages);
            $results[] = $this->lockstep($packages);
            $results[] = $this->compatibility($packages);
            if ($project->hasConsole()) {
                $results[] = $this->assets($project, $packages);
            }
            $results[] = $this->localMode($project);
        }
        $results[] = $this->sonata($project);
        if ($audit && null !== $project->composerLock()) {
            $results[] = $this->audit($project);
        }

        return $results;
    }

    /**
     * @param list<InstalledPackage> $packages
     */
    private function platform(array $packages): CheckResult
    {
        $problems = [];
        foreach ($packages as $package) {
            foreach ($package->requires as $requirement => $constraint) {
                if ('php' === $requirement && !self::satisfies($this->phpVersion, $constraint)) {
                    $problems[] = \sprintf('%s requires PHP %s', $package->name, $constraint);
                }
                if (str_starts_with($requirement, 'ext-') && !$this->extensionLoaded(substr($requirement, 4))) {
                    $problems[] = \sprintf('%s requires the PHP extension %s', $package->name, substr($requirement, 4));
                }
            }
        }

        // the PHP of the web server can be another one than the PHP that runs this command
        $which = \sprintf('PHP %s, the PHP that runs this command', $this->phpVersion);

        return [] === $problems
            ? new CheckResult('PHP and extensions', Status::Pass, $which.', has what the Vivace packages require.')
            : new CheckResult('PHP and extensions', Status::Failure, $which.', misses what the Vivace packages require.', $problems);
    }

    /**
     * @param list<InstalledPackage> $packages
     */
    private function lockstep(array $packages): CheckResult
    {
        $versions = [];
        $linked = [];
        foreach ($packages as $package) {
            if (!Vivace::isCorePackage($package->name)) {
                continue;
            }
            if ($package->linked) {
                $linked[] = $package->name;
            } else {
                $versions[$package->name] = $package->version;
            }
        }

        if ([] === $versions && [] === $linked) {
            return new CheckResult('Vivace Core in lockstep', Status::Pass, 'No core package is installed.');
        }

        $details = [];
        foreach ($versions as $name => $version) {
            $details[] = $name.' '.$version;
        }
        $note = [] === $linked ? '' : ' Linked to checkouts: '.implode(', ', $linked).'.';

        if (\count(array_unique(array_map(static fn (string $version): string => ltrim($version, 'v'), $versions))) > 1) {
            return new CheckResult('Vivace Core in lockstep', Status::Failure, 'The core packages have different versions; they are released together and belong together. Run "vivace update".'.$note, $details);
        }

        return new CheckResult('Vivace Core in lockstep', Status::Pass, \sprintf('%d core packages at %s.', \count($versions), [] === $versions ? 'their checkouts' : reset($versions)).$note);
    }

    /**
     * The requirements of the Vivace packages on each other, the theme's on the core among them. Composer checks
     * them on every install; a link to a checkout or a manual change can still break them.
     *
     * @param list<InstalledPackage> $packages
     */
    private function compatibility(array $packages): CheckResult
    {
        $installed = [];
        foreach ($packages as $package) {
            $installed[$package->name] = $package;
        }

        $problems = [];
        foreach ($packages as $package) {
            foreach ($package->requires as $requirement => $constraint) {
                $required = $installed[$requirement] ?? null;
                if (null !== $required && !self::satisfies($required->version, $constraint, $required->normalizedVersion)) {
                    $problems[] = \sprintf('%s requires %s %s, installed is %s', $package->name, $requirement, $constraint, $required->version);
                }
            }
        }

        if ([] !== $problems) {
            return new CheckResult('Vivace packages fit together', Status::Failure, 'Some Vivace packages require other versions of each other.', $problems);
        }

        $theme = $installed[Vivace::THEME_PACKAGE] ?? null;

        return new CheckResult('Vivace packages fit together', Status::Pass, null === $theme
            ? 'Every Vivace package accepts the versions of the others.'
            : \sprintf('Every Vivace package accepts the versions of the others, the theme (%s) those of the core.', $theme->version));
    }

    /**
     * The public files of the bundles below public/bundles/, and for a linked package symlinks to its checkout.
     *
     * @param list<InstalledPackage> $packages
     */
    private function assets(Project $project, array $packages): CheckResult
    {
        $public = $project->publicDirectory();
        $missing = [];
        $count = 0;
        foreach ($packages as $package) {
            foreach (BundleAssets::names($package->installPath) as $name) {
                ++$count;
                if (!is_dir($public.'/bundles/'.$name)) {
                    $missing[] = \sprintf('%s: %s/bundles/%s', $package->name, basename($public), $name);
                }
            }
        }

        if ([] !== $missing) {
            return new CheckResult('Assets', Status::Failure, 'The public files of some bundles are not installed (or point to a removed directory). Run "vivace console assets:install --symlink --relative".', $missing);
        }
        $stale = BundleAssets::stale($project);
        if ([] !== $stale) {
            return new CheckResult('Assets', Status::Warning, 'The public files of linked packages do not follow their checkouts. Run "vivace console assets:install --symlink --relative".', $stale);
        }

        return new CheckResult('Assets', Status::Pass, \sprintf('The public files of %d Vivace bundle(s) are installed.', $count));
    }

    private function localMode(Project $project): CheckResult
    {
        $problem = $this->linkStatus->inconsistency($project);
        if (null !== $problem) {
            return new CheckResult('Development mode', Status::Warning, $problem);
        }

        $linked = array_values(array_filter($project->installedVivacePackages(), static fn (InstalledPackage $package): bool => $package->linked));

        return [] === $linked
            ? new CheckResult('Development mode', Status::Pass, 'Every Vivace package comes from its release.')
            : new CheckResult('Development mode', Status::Warning, 'Linked to checkouts (vivace dev:link); "vivace dev:unlink" switches back to the releases.', array_map(static fn (InstalledPackage $package): string => $package->name, $linked));
    }

    private function sonata(Project $project): CheckResult
    {
        $lock = $project->composerLock();
        if (null === $lock) {
            return new CheckResult('Sonata', Status::Warning, 'The project has no composer.lock, so it cannot be checked for Sonata packages.');
        }

        $problems = [];
        foreach ([...Json::objectList($lock, 'packages'), ...Json::objectList($lock, 'packages-dev')] as $package) {
            $name = \is_string($package['name'] ?? null) ? $package['name'] : '';
            if (\in_array($name, Vivace::SONATA_CORE_PACKAGES, true)) {
                $problems[] = $name.' is installed; Vivace replaces it. "vivace migrate" moves the application.';
                continue;
            }
            $requires = array_intersect(array_keys(Json::stringMap($package, 'require')), Vivace::SONATA_CORE_PACKAGES);
            if ([] !== $requires) {
                $problems[] = \sprintf('%s requires %s and cannot run next to Vivace', $name, implode(', ', $requires));
            }
        }

        return [] === $problems
            ? new CheckResult('Sonata', Status::Pass, 'No Sonata core package and nothing that requires one.')
            : new CheckResult('Sonata', Status::Failure, 'Sonata packages that cannot run next to Vivace are installed.', $problems);
    }

    private function audit(Project $project): CheckResult
    {
        $result = $this->composer->capture(['audit', '--locked', '--format=json', '--no-interaction'], $project->directory);
        // composer audit leaves with a non-zero code when it finds something; its JSON tells what
        try {
            $report = json_decode($result->output, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $report = null;
        }
        if (!\is_array($report)) {
            return new CheckResult('Vulnerabilities', Status::Warning, 'composer audit could not run (it needs the network): '.trim($result->errorOutput));
        }

        $vivace = [];
        $others = 0;
        $advisories = \is_array($report['advisories'] ?? null) ? $report['advisories'] : [];
        foreach ($advisories as $package => $list) {
            $list = \is_array($list) ? $list : [];
            if (!Vivace::isVivacePackage((string) $package)) {
                $others += \count($list);
                continue;
            }
            foreach ($list as $advisory) {
                $title = \is_array($advisory) && \is_string($advisory['title'] ?? null) ? $advisory['title'] : 'advisory';
                $link = \is_array($advisory) && \is_string($advisory['link'] ?? null) ? ' ('.$advisory['link'].')' : '';
                $vivace[] = $package.': '.$title.$link;
            }
        }

        if ([] !== $vivace) {
            return new CheckResult('Vulnerabilities', Status::Failure, 'Vivace packages with published vulnerabilities are installed. Run "vivace update".', $vivace);
        }
        if ($others > 0) {
            return new CheckResult('Vulnerabilities', Status::Warning, \sprintf('No advisory for a Vivace package, but %d for other packages: see "vivace composer audit".', $others));
        }

        return new CheckResult('Vulnerabilities', Status::Pass, 'composer audit knows no vulnerability of the installed packages.');
    }

    private function extensionLoaded(string $extension): bool
    {
        return null !== $this->extensionLoaded ? ($this->extensionLoaded)($extension) : \extension_loaded($extension);
    }

    private static function satisfies(string $version, string $constraint, ?string $normalized = null): bool
    {
        try {
            return Semver::satisfies($version, $constraint);
        } catch (\UnexpectedValueException) {
            // a version Composer's parser does not take as it is (dev-main as 1.x-dev): try its normalized form
            if (null === $normalized || '' === $normalized) {
                return false;
            }
            try {
                return (new VersionParser())->parseConstraints($constraint)->matches((new VersionParser())->parseConstraints($normalized));
            } catch (\UnexpectedValueException) {
                return false;
            }
        }
    }
}
