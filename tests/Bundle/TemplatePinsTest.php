<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Bundle;

use PHPUnit\Framework\TestCase;

/**
 * Dependabot keeps the pins in .github/workflows/ of the CLI current, but does not look into templates/. A template
 * that pins a reusable workflow or an action therefore pins the same commit as the workflows of the CLI pin for that
 * repository: when Dependabot raises a pin of the CLI, this test fails in its pull request until the templates take
 * the same commit and version.
 */
final class TemplatePinsTest extends TestCase
{
    public function testTheTemplatesPinWhatTheWorkflowsOfTheCliPin(): void
    {
        $root = \dirname(__DIR__, 2);
        $cli = [];
        foreach (self::pins($root.'/.github/workflows') as [, $repository, $pin]) {
            $cli[$repository][$pin] = true;
        }

        $templates = self::pins($root.'/templates');
        self::assertNotEmpty($templates, 'The templates pin no workflow and no action.');

        foreach ($templates as [$file, $repository, $pin]) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{40} # v?\d+(?:\.\d+)*$/', $pin, \sprintf('%s pins %s at "%s": pin a commit, followed by its version as a comment.', $file, $repository, $pin));
            self::assertArrayHasKey($repository, $cli, \sprintf('%s uses %s, which no workflow of the CLI uses, so Dependabot would not keep its pin current.', $file, $repository));
            self::assertCount(1, $cli[$repository], \sprintf('The workflows of the CLI pin %s at different commits: %s.', $repository, implode(', ', array_keys($cli[$repository]))));
            self::assertSame(array_key_first($cli[$repository]), $pin, \sprintf('%s pins %s at another commit than the workflows of the CLI; take their pin into the template.', $file, $repository));
        }
    }

    /**
     * Every "uses:" of the YAML files below $directory with a ref: the repository (owner/name, also for a reusable
     * workflow in it) and the ref with its comment, "<commit> # <version>".
     *
     * @return list<array{string, string, string}> file, repository, pin
     */
    private static function pins(string $directory): array
    {
        $pins = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!\in_array($file->getExtension(), ['yml', 'yaml'], true)) {
                continue;
            }
            preg_match_all('/^[ \t-]*uses:\s*[\'"]?([^\s\'"@]+)@([^\s\'"#]+)[\'"]?[ \t]*(?:#[ \t]*(\S+))?/m', (string) file_get_contents($file->getPathname()), $matches, \PREG_SET_ORDER);
            foreach ($matches as $match) {
                if (str_starts_with($match[1], './') || str_starts_with($match[1], 'docker://')) {
                    continue;
                }
                $repository = implode('/', \array_slice(explode('/', $match[1]), 0, 2));
                $pins[] = [substr($file->getPathname(), \strlen(\dirname(__DIR__, 2)) + 1), $repository, $match[2].(isset($match[3]) ? ' # '.$match[3] : '')];
            }
        }
        usort($pins, static fn (array $a, array $b): int => $a <=> $b);

        return $pins;
    }
}
