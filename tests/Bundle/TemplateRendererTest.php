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
use Vivace\Cli\Bundle\BundleException;
use Vivace\Cli\Bundle\TemplateRenderer;

final class TemplateRendererTest extends TestCase
{
    public function testPlaceholdersAreReplaced(): void
    {
        self::assertSame(
            "vivace-project/theme-bundle 1.x vivace-project/theme-bundle\n",
            TemplateRenderer::render("vivace-project/{{ package }} {{release_line}} vivace-project/{{  package  }}\n", ['package' => 'theme-bundle', 'release_line' => '1.x'], 'test'),
        );
    }

    public function testGitHubExpressionsStayUntouched(): void
    {
        $template = "token: \${{ github.token }}\ngroup: ci-\${{ github.ref }}\nname: {{ package }}\n";

        self::assertSame("token: \${{ github.token }}\ngroup: ci-\${{ github.ref }}\nname: theme-bundle\n", TemplateRenderer::render($template, ['package' => 'theme-bundle'], 'test'));
    }

    public function testValuesAreNotRenderedAgain(): void
    {
        self::assertSame("{{ year }}\n", TemplateRenderer::render("{{ description }}\n", ['description' => '{{ year }}', 'year' => '2026'], 'test'));
    }

    public function testLineEndingsAreNormalized(): void
    {
        self::assertSame("a\ntheme-bundle\n", TemplateRenderer::render("a\r\n{{ package }}\r\n", ['package' => 'theme-bundle'], 'test'));
    }

    public function testAnUnknownPlaceholderFails(): void
    {
        $this->expectException(BundleException::class);
        $this->expectExceptionMessage('Template "templates/bundle/README.md" contains the unknown placeholder "{{ packge }}". Known placeholders: package.');

        TemplateRenderer::render("{{ packge }}\n", ['package' => 'theme-bundle'], 'templates/bundle/README.md');
    }
}
