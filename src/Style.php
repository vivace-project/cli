<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli;

use Symfony\Component\Console\Formatter\OutputFormatterInterface;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The output in the colors of vivace-project.org: petrol for what went well and for names, amber for headings,
 * notes and warnings, red only for errors. Symfony's blocks name their colors themselves, so the blocks that have
 * one of the website are written here again.
 */
final class Style extends SymfonyStyle
{
    public const PETROL = '#2bb59d';
    public const AMBER = '#f2c46d';
    public const INK = '#16171d';

    /**
     * The named styles of a formatter (<info>, <comment>, <question>), which every command uses, also the migrator.
     */
    public static function configure(OutputFormatterInterface $formatter): void
    {
        $formatter->setStyle('info', new OutputFormatterStyle(self::PETROL));
        $formatter->setStyle('comment', new OutputFormatterStyle(self::AMBER));
        $formatter->setStyle('question', new OutputFormatterStyle(self::INK, self::PETROL));
    }

    /**
     * @param string|list<string> $message
     */
    public function success(string|array $message): void
    {
        $this->block($message, 'OK', 'fg='.self::INK.';bg='.self::PETROL, ' ', true);
    }

    /**
     * @param string|list<string> $message
     */
    public function warning(string|array $message): void
    {
        $this->block($message, 'WARNING', 'fg='.self::INK.';bg='.self::AMBER, ' ', true);
    }

    /**
     * @param string|list<string> $message
     */
    public function note(string|array $message): void
    {
        $this->block($message, 'NOTE', 'fg='.self::AMBER, ' ! ');
    }

    /**
     * @param string|list<string> $message
     */
    public function caution(string|array $message): void
    {
        $this->block($message, 'CAUTION', 'fg=white;bg=red', ' ! ', true);
    }
}
