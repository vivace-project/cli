<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * The name of Vivace in block letters with a dotted shadow, in the colors of the website: the blocks run from light
 * petrol to petrol, a narrow band of light crosses them diagonally like a reflection on metal, and the shadow is
 * darker, which gives the letters depth. The version is amber. "vivace --version" and the head of "vivace list" show
 * it.
 *
 * The colors are hex colors of Symfony Console: a terminal with true color (COLORTERM=truecolor) shows them as they
 * are, any other one the nearest of its colors, and output without colors (a pipe, --no-ansi) the plain letters.
 */
final class Banner
{
    // figlet's font "DOS Rebel": blocks with a dotted shadow
    private const ART = [
        '              ███                                         ',
        '             ░░░                                          ',
        ' █████ █████ ████  █████ █████  ██████    ██████   ██████ ',
        '░░███ ░░███ ░░███ ░░███ ░░███  ░░░░░███  ███░░███ ███░░███',
        ' ░███  ░███  ░███  ░███  ░███   ███████ ░███ ░░░ ░███████ ',
        ' ░░███ ███   ░███  ░░███ ███   ███░░███ ░███  ███░███░░░  ',
        '  ░░█████    █████  ░░█████   ░░████████░░██████ ░░██████ ',
        '   ░░░░░    ░░░░░    ░░░░░     ░░░░░░░░  ░░░░░░   ░░░░░░  ',
    ];

    private const LIGHT_PETROL = [0x2B, 0xB5, 0x9D];
    private const PETROL = [0x0B, 0x8C, 0x78];
    private const PETROL_TINT = [0xE3, 0xF1, 0xEE];

    /**
     * How much darker the shadow is than the block next to it.
     */
    private const SHADOW = 0.45;

    /**
     * The characters of the blocks; every other one is shadow.
     */
    private const SOLID = ['█', '▀', '▄', '▌', '▐'];

    /**
     * Where the reflection crosses the letters (0 left, 1 right) and how wide it is.
     */
    private const SHINE = 0.58;
    private const SHINE_WIDTH = 0.07;

    private const MUTED = '#9a9aa3';

    public static function render(string $version, string $phpVersion = \PHP_VERSION): string
    {
        $info = [
            3 => \sprintf('<fg=%s;options=bold>Vivace CLI</> <fg=%s;options=bold>%s</>', Style::PETROL, Style::AMBER, OutputFormatter::escape($version)),
            4 => \sprintf('<fg=%s>PHP %s</>', self::MUTED, OutputFormatter::escape($phpVersion)),
            5 => \sprintf('<fg=%s>Built to evolve.</>', self::MUTED),
        ];

        $width = mb_strlen(self::ART[0]);
        $height = \count(self::ART);
        $lines = [];
        foreach (self::ART as $row => $line) {
            $colored = '';
            foreach (mb_str_split($line) as $column => $character) {
                if (' ' === $character) {
                    $colored .= ' ';
                    continue;
                }
                // diagonal: a letter further down is a bit further along, as if the light came from the upper left
                $position = min(1.0, ($column + 2.5 * $row) / ($width + 2.5 * ($height - 1)));
                $shadow = !\in_array($character, self::SOLID, true);
                $colored .= \sprintf('<fg=%s>%s</>', self::color($position, $shadow), OutputFormatter::escape($character));
            }
            $lines[] = rtrim($colored.(isset($info[$row]) ? '   '.$info[$row] : ''));
        }

        return implode("\n", $lines);
    }

    /**
     * The color at a position from 0 to 1: the petrol of the letters, lighter within the reflection, darker in the
     * shadow.
     */
    private static function color(float $position, bool $shadow): string
    {
        $shine = max(0.0, 1.0 - abs($position - self::SHINE) / self::SHINE_WIDTH);
        $channels = [];
        for ($i = 0; $i < 3; ++$i) {
            $petrol = self::LIGHT_PETROL[$i] + (self::PETROL[$i] - self::LIGHT_PETROL[$i]) * $position;
            $channel = $petrol + (self::PETROL_TINT[$i] - $petrol) * $shine;
            $channels[] = (int) round($shadow ? $channel * (1 - self::SHADOW) : $channel);
        }

        return \sprintf('#%02x%02x%02x', ...$channels);
    }
}
