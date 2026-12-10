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
use Vivace\Cli\Process\ProcessRunner;

/**
 * Keeps the files of the development mode out of git status through .git/info/exclude: it is local to the clone,
 * so the .gitignore of the application does not change.
 */
final class GitExclude
{
    public function __construct(private readonly ProcessRunner $processes)
    {
    }

    /**
     * @param list<string> $files relative to the directory
     */
    public function add(string $directory, array $files): void
    {
        $path = $this->processes->capture(['git', 'rev-parse', '--git-path', 'info/exclude'], $directory);
        if (!$path->isSuccessful() || '' === trim($path->output)) {
            return;
        }
        // the patterns start at the root of the repository, which may lie above the project
        $prefix = trim($this->processes->capture(['git', 'rev-parse', '--show-prefix'], $directory)->output);

        $file = Path::makeAbsolute(trim($path->output), $directory);
        $lines = is_file($file) ? (file($file, \FILE_IGNORE_NEW_LINES) ?: []) : [];
        $missing = array_values(array_diff(array_map(static fn (string $name): string => '/'.$prefix.$name, $files), $lines));
        if ([] === $missing) {
            return;
        }

        $content = is_file($file) ? (string) file_get_contents($file) : '';
        if ('' !== $content && !str_ends_with($content, "\n")) {
            $content .= "\n";
        }
        (new Filesystem())->dumpFile($file, $content.implode("\n", $missing)."\n");
    }
}
