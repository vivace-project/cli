<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Bundle;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Writes the repository files of a Vivace bundle outside the core from the templates in templates/bundle/
 * (bundle:init). Every template is rendered first, so an error writes nothing. A file that exists with different
 * content is only replaced with $force; files that are not part of the templates are never touched, and a second run
 * with the same values changes nothing.
 */
final class BundleInitializer
{
    public const CREATED = 'created';
    public const OVERWRITTEN = 'overwritten';
    public const UNCHANGED = 'unchanged';

    /**
     * git reads a .gitattributes and a .gitignore in every directory of the CLI's repository: the export-ignore rules
     * of the template would keep the dot files of the templates out of the package "composer global require"
     * installs. The templates name these two files without the dot; the bundle gets them with it.
     */
    public const RENAMED = [
        'gitattributes' => '.gitattributes',
        'gitignore' => '.gitignore',
    ];

    private readonly string $templates;

    /**
     * @param string|null $templates the directory of the templates; null for templates/bundle/ of the CLI, which
     *                               is found the same way in a checkout, in the Composer package and in the PHAR
     */
    public function __construct(?string $templates = null)
    {
        $this->templates = $templates ?? \dirname(__DIR__, 2).'/templates/bundle';
    }

    /**
     * @return array<string, string> path relative to $target => CREATED, OVERWRITTEN or UNCHANGED, sorted by path
     */
    public function initialize(string $target, BundleSpec $spec, bool $force = false): array
    {
        if (file_exists($target) && !is_dir($target)) {
            throw new BundleException(\sprintf('The target "%s" is not a directory.', $target));
        }

        $rendered = $this->render($spec);

        $statuses = [];
        $conflicts = [];
        foreach ($rendered as $path => $content) {
            $file = $target.'/'.$path;
            if (is_dir($file)) {
                throw new BundleException(\sprintf('"%s" is a directory in %s, but the templates write a file there.', $path, $target));
            }
            if (!file_exists($file)) {
                $statuses[$path] = self::CREATED;
            } elseif (file_get_contents($file) === $content) {
                $statuses[$path] = self::UNCHANGED;
            } else {
                $statuses[$path] = self::OVERWRITTEN;
                $conflicts[] = $path;
            }
        }

        if (!$force && [] !== $conflicts) {
            throw new BundleException(\sprintf('%s already contains %s with different content; nothing was written. Use --force to overwrite these files.', $target, implode(', ', $conflicts)));
        }

        $filesystem = new Filesystem();
        foreach ($rendered as $path => $content) {
            if (self::UNCHANGED !== $statuses[$path]) {
                $filesystem->dumpFile($target.'/'.$path, $content);
            }
        }

        return $statuses;
    }

    /**
     * @return array<string, string> path of the file in the bundle => path of its template, relative to the
     *                               directory of the templates; sorted by the path in the bundle
     */
    public function files(): array
    {
        if (!is_dir($this->templates)) {
            throw new BundleException(\sprintf('The directory of the templates "%s" does not exist.', $this->templates));
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->templates, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS));
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $template = substr(str_replace('\\', '/', $file->getPathname()), \strlen(rtrim(str_replace('\\', '/', $this->templates), '/')) + 1);
            $files[self::RENAMED[$template] ?? $template] = $template;
        }
        if ([] === $files) {
            throw new BundleException(\sprintf('The directory of the templates "%s" is empty.', $this->templates));
        }
        ksort($files, \SORT_STRING);

        return $files;
    }

    /**
     * @return array<string, string> path => rendered content, sorted by path
     */
    private function render(BundleSpec $spec): array
    {
        $rendered = [];
        foreach ($this->files() as $path => $template) {
            $content = file_get_contents($this->templates.'/'.$template);
            if (false === $content) {
                throw new BundleException(\sprintf('The template "templates/bundle/%s" cannot be read.', $template));
            }
            $rendered[$path] = TemplateRenderer::render($content, $spec->values(), 'templates/bundle/'.$template);
        }

        try {
            json_decode($rendered['composer.json'] ?? '{}', flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new BundleException('templates/bundle/composer.json is no valid JSON after rendering: '.$exception->getMessage(), previous: $exception);
        }

        return $rendered;
    }
}
