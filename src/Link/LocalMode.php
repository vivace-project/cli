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
use Vivace\Cli\Project\Json;
use Vivace\Cli\Project\Project;

/**
 * The files of the development mode of a project. composer.json, composer.lock and symfony.lock stay untouched:
 * Composer works on copies (it reads composer.local.json through the variable COMPOSER and writes composer.local.lock
 * next to it), and Symfony Flex derives symfony.local.lock from the name of the Composer file.
 */
final class LocalMode
{
    public const COMPOSER_FILE = 'composer.local.json';
    public const FILES = ['composer.local.json', 'composer.local.lock', 'symfony.local.lock'];

    public function __construct(private readonly Project $project)
    {
    }

    public function isActive(): bool
    {
        return is_file($this->project->path(self::COMPOSER_FILE));
    }

    /**
     * The packages the development mode links, as "dev:link" wrote them into composer.local.json.
     *
     * @return list<string>
     */
    public function packages(): array
    {
        $link = $this->linkData();
        $packages = \is_array($link['packages'] ?? null) ? $link['packages'] : [];

        return array_values(array_filter($packages, 'is_string'));
    }

    public function workspace(): ?string
    {
        $workspace = $this->linkData()['workspace'] ?? null;

        return \is_string($workspace) ? $workspace : null;
    }

    /**
     * Whether files of the development mode are there, also without composer.local.json.
     */
    public function hasFiles(): bool
    {
        foreach (self::FILES as $file) {
            if (is_file($this->project->path($file))) {
                return true;
            }
        }

        return false;
    }

    public function remove(): void
    {
        $filesystem = new Filesystem();
        foreach (self::FILES as $file) {
            $filesystem->remove($this->project->path($file));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function linkData(): array
    {
        if (!$this->isActive()) {
            return [];
        }

        $extra = Json::read($this->project->path(self::COMPOSER_FILE))['extra'] ?? [];
        $vivace = \is_array($extra) ? ($extra['vivace'] ?? []) : [];
        $link = \is_array($vivace) ? ($vivace['link'] ?? []) : [];

        $result = [];
        if (\is_array($link)) {
            foreach ($link as $key => $value) {
                $result[(string) $key] = $value;
            }
        }

        return $result;
    }
}
