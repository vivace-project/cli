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
 * Replaces {{ name }} placeholders literally, without a template engine. Every placeholder in a template must be
 * known, so a typo fails instead of ending up in a repository. GitHub Actions expressions (${{ ... }}) are not
 * placeholders and stay untouched. Values are inserted in one pass and never rendered again.
 */
final class TemplateRenderer
{
    private const PLACEHOLDER = '/(?<!\$)\{\{\s*([^{}\s]+)\s*\}\}/';

    /**
     * @param array<string, string> $values placeholder name => value
     * @param string                $name   template name for error messages
     */
    public static function render(string $template, array $values, string $name): string
    {
        $rendered = preg_replace_callback(
            self::PLACEHOLDER,
            static function (array $match) use ($values, $name): string {
                if (!\array_key_exists($match[1], $values)) {
                    throw new BundleException(\sprintf('Template "%s" contains the unknown placeholder "{{ %s }}". Known placeholders: %s.', $name, $match[1], [] === $values ? 'none' : implode(', ', array_keys($values))));
                }

                return $values[$match[1]];
            },
            str_replace("\r\n", "\n", $template),
        );

        if (null === $rendered) {
            throw new BundleException(\sprintf('Rendering template "%s" failed: %s', $name, preg_last_error_msg()));
        }

        return $rendered;
    }
}
