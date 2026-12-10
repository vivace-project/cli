<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Config;

/**
 * The environment variables the CLI reads and the directories derived from them. The tests pass their own values,
 * so they never read or write the home directory of the person running them.
 */
final class Environment
{
    /**
     * @param array<string, string> $variables
     */
    public function __construct(private readonly array $variables)
    {
    }

    public static function fromProcess(): self
    {
        $variables = [];
        foreach (getenv() as $name => $value) {
            $variables[$name] = $value;
        }

        return new self($variables);
    }

    public function get(string $name): ?string
    {
        $value = $this->variables[$name] ?? null;

        return null === $value || '' === $value ? null : $value;
    }

    public function home(): string
    {
        return $this->get('HOME') ?? $this->get('USERPROFILE') ?? throw new \RuntimeException('Neither HOME nor USERPROFILE is set: the CLI does not know the home directory.');
    }

    /**
     * Where the CLI remembers settings: $XDG_CONFIG_HOME/vivace, ~/.config/vivace, or %APPDATA%\vivace on Windows.
     */
    public function configDirectory(): string
    {
        if (null !== $directory = $this->get('XDG_CONFIG_HOME')) {
            return $directory.'/vivace';
        }
        if ('\\' === \DIRECTORY_SEPARATOR && null !== $directory = $this->get('APPDATA')) {
            return $directory.'\\vivace';
        }

        return $this->home().'/.config/vivace';
    }

    /**
     * Where the CLI keeps downloads (the managed composer.phar): $XDG_CACHE_HOME/vivace, ~/.cache/vivace, or
     * %LOCALAPPDATA%\vivace on Windows.
     */
    public function cacheDirectory(): string
    {
        if (null !== $directory = $this->get('XDG_CACHE_HOME')) {
            return $directory.'/vivace';
        }
        if ('\\' === \DIRECTORY_SEPARATOR && null !== $directory = $this->get('LOCALAPPDATA')) {
            return $directory.'\\vivace';
        }

        return $this->home().'/.cache/vivace';
    }
}
