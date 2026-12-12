<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Bundle;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vivace\Cli\Bundle\BundleException;
use Vivace\Cli\Bundle\BundleSpec;

final class BundleSpecTest extends TestCase
{
    public function testTheNamespaceIsDerivedFromThePackage(): void
    {
        self::assertSame('MessengerInsightBundle', BundleSpec::create('messenger-insight-bundle', null, 'Insight', '2026')->namespace);
        self::assertSame('Custom', BundleSpec::create('messenger-insight-bundle', 'Custom', 'Insight', '2026')->namespace);

        $this->expectException(BundleException::class);
        $this->expectExceptionMessage('pass one with --namespace');

        BundleSpec::create('2fa-bundle', null, 'Two factors', '2026');
    }

    public function testTheValuesNameEveryPlaceholder(): void
    {
        self::assertSame([
            'package' => 'theme-bundle',
            'namespace' => 'ThemeBundle',
            'description' => 'Themes for the Vivace admin',
            'year' => '2026',
            'release_line' => '1.x',
        ], BundleSpec::create('theme-bundle', null, 'Themes for the Vivace admin', '2026')->values());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function releaseLines(): iterable
    {
        yield 'a major version' => ['1.x'];
        yield 'a later major version' => ['12.x'];
        yield 'all of 0' => ['0.x'];
        yield 'a minor version before 1.0' => ['0.9.x'];
        yield 'a minor version' => ['1.2.x'];
    }

    #[DataProvider('releaseLines')]
    public function testReleaseLinesOfAMajorOrAMinorVersion(string $releaseLine): void
    {
        self::assertSame($releaseLine, BundleSpec::create('theme-bundle', null, 'Themes', '2026', $releaseLine)->releaseLine);
    }

    /**
     * @return iterable<string, array{string, ?string, string, string, string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'package with capitals' => ['Theme-Bundle', null, 'Themes', '2026', '1.x', 'Invalid package name'];
        yield 'package with vendor' => ['vivace-project/theme-bundle', null, 'Themes', '2026', '1.x', 'Invalid package name'];
        yield 'namespace with prefix' => ['theme-bundle', 'Vivace\ThemeBundle', 'Themes', '2026', '1.x', 'Invalid namespace'];
        yield 'empty description' => ['theme-bundle', null, '', '2026', '1.x', 'must not be empty'];
        yield 'description with period' => ['theme-bundle', null, 'Themes.', '2026', '1.x', 'without final period'];
        yield 'description with quotes' => ['theme-bundle', null, 'The "theme"', '2026', '1.x', 'without quotes or backslashes'];
        yield 'description on two lines' => ['theme-bundle', null, "Themes\nfor Vivace", '2026', '1.x', 'one line'];
        yield 'two-digit year' => ['theme-bundle', null, 'Themes', '26', '1.x', 'Invalid copyright year'];
        yield 'version instead of line' => ['theme-bundle', null, 'Themes', '2026', '1.0', 'Invalid release line'];
        yield 'patch version' => ['theme-bundle', null, 'Themes', '2026', '0.9.1', 'Invalid release line'];
        yield 'line of a patch version' => ['theme-bundle', null, 'Themes', '2026', '0.9.1.x', 'Invalid release line'];
        yield 'branch alias' => ['theme-bundle', null, 'Themes', '2026', '0.9.x-dev', 'Invalid release line'];
        yield 'tag prefix' => ['theme-bundle', null, 'Themes', '2026', 'v1.x', 'Invalid release line'];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValuesAreRejected(string $package, ?string $namespace, string $description, string $year, string $releaseLine, string $message): void
    {
        $this->expectException(BundleException::class);
        $this->expectExceptionMessage($message);

        BundleSpec::create($package, $namespace, $description, $year, $releaseLine);
    }
}
