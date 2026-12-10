<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Link;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Vivace\Cli\Composer\Composer;
use Vivace\Cli\Project\Json;
use Vivace\Cli\Project\Project;

/**
 * Switches Vivace packages of a project to the checkouts in the workspace and back.
 *
 * The development mode is a copy of composer.json with one path repository per linked package in front of Packagist. A
 * path repository is canonical, so Composer takes the package only from there, symlinked into vendor/, and changes
 * in the checkout are live at once. Only the linked packages are updated; the others stay as composer.lock has them.
 */
final class Linker
{
    public function __construct(
        private readonly Composer $composer,
        private readonly GitExclude $gitExclude,
    ) {
    }

    /**
     * Which checkouts link() would use: the named packages, or every Vivace package of the project that the
     * workspace has a checkout of.
     *
     * @param list<string> $packages full package names
     */
    public function plan(Project $project, Workspace $workspace, array $packages): LinkPlan
    {
        $locked = $project->lockedVivacePackages();
        if ([] === $locked) {
            throw new \RuntimeException('composer.lock of the project names no Vivace package.');
        }

        $checkouts = [];
        $skipped = [];
        if ([] === $packages) {
            foreach ($locked as $package) {
                $checkout = $workspace->find($package);
                if (null === $checkout) {
                    $skipped[] = $package;
                } else {
                    $checkouts[] = $checkout;
                }
            }
            if ([] === $checkouts) {
                throw new \RuntimeException(\sprintf('The workspace %s has no checkout of a Vivace package of the project.', $workspace->directory));
            }
        } else {
            foreach (array_values(array_unique($packages)) as $package) {
                if (!\in_array($package, $locked, true)) {
                    throw new \RuntimeException(\sprintf('%s is not a package of the project: composer.lock does not name it.', $package));
                }
                $checkouts[] = $workspace->get($package);
            }
        }

        return new LinkPlan($workspace, $checkouts, $skipped);
    }

    /**
     * @param list<string> $composerOptions passed on to "composer update", for example --with-all-dependencies
     *
     * @return int the exit code of Composer
     */
    public function link(Project $project, LinkPlan $plan, array $composerOptions = []): int
    {
        $this->writeComposerFile($project, $plan);

        // the locks of the development mode start as copies of the real ones, so Composer changes only what it
        // updates
        $filesystem = new Filesystem();
        $filesystem->copy($project->path('composer.lock'), $project->path('composer.local.lock'), true);
        if (is_file($project->path('symfony.lock'))) {
            $filesystem->copy($project->path('symfony.lock'), $project->path('symfony.local.lock'), true);
        }
        $this->gitExclude->add($project->directory, LocalMode::FILES);

        return $this->composer->run(['update', ...$plan->packages(), ...$composerOptions], $project->directory, ['COMPOSER' => LocalMode::COMPOSER_FILE]);
    }

    /**
     * Removes the files of the development mode and installs composer.lock again, which replaces the symlinks with the
     * released packages.
     */
    public function unlink(Project $project): int
    {
        (new LocalMode($project))->remove();

        return $this->composer->run(['install'], $project->directory, ['COMPOSER' => false]);
    }

    private function writeComposerFile(Project $project, LinkPlan $plan): void
    {
        $base = (string) realpath($project->directory);
        $repositories = [];
        foreach ($plan->checkouts as $checkout) {
            $repositories[] = (object) [
                'type' => 'path',
                // relative: the link also works where the workspace is mounted at the same relative place (a container)
                'url' => Path::makeRelative($checkout->directory, $base),
                'options' => (object) [
                    'symlink' => true,
                    'versions' => (object) [$checkout->package => $checkout->version],
                ],
            ];
        }

        $composer = Json::readObject($project->path('composer.json'));
        $composer->repositories = self::prepend($repositories, $composer->repositories ?? []);
        // the root accepts the development versions; the other packages stay as composer.lock has them
        $composer->{'minimum-stability'} = 'dev';
        $composer->{'prefer-stable'} = true;

        $extra = $composer->extra ?? new \stdClass();
        if (!$extra instanceof \stdClass) {
            $extra = new \stdClass();
        }
        $vivace = isset($extra->vivace) && $extra->vivace instanceof \stdClass ? $extra->vivace : new \stdClass();
        // what "vivace composer" needs to link the same packages again after it changed composer.json
        $vivace->link = (object) ['workspace' => $plan->workspace->directory, 'packages' => $plan->packages()];
        $extra->vivace = $vivace;
        $composer->extra = $extra;

        Json::write($project->path(LocalMode::COMPOSER_FILE), $composer);
    }

    /**
     * The path repositories in front of those of composer.json, which lists its repositories or names them.
     *
     * @param list<object> $repositories
     *
     * @return list<mixed>|\stdClass
     */
    private static function prepend(array $repositories, mixed $existing): array|\stdClass
    {
        if (\is_array($existing)) {
            return [...$repositories, ...array_values($existing)];
        }

        $named = new \stdClass();
        foreach ($repositories as $index => $repository) {
            $named->{'vivace-link-'.$index} = $repository;
        }
        if ($existing instanceof \stdClass) {
            foreach (get_object_vars($existing) as $name => $repository) {
                $named->{$name} = $repository;
            }
        }

        return $named;
    }
}
