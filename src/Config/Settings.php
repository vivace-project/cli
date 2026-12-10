<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Config;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Settings the CLI remembers between runs, in config.json of its configuration directory. So far only the
 * workspace of "dev:link".
 */
final class Settings
{
    public function __construct(private readonly string $file)
    {
    }

    public function get(string $name): ?string
    {
        $value = $this->read()[$name] ?? null;

        return \is_string($value) ? $value : null;
    }

    public function set(string $name, string $value): void
    {
        $settings = $this->read();
        $settings[$name] = $value;
        ksort($settings);

        (new Filesystem())->dumpFile($this->file, json_encode($settings, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n");
    }

    /**
     * @return array<string, mixed>
     */
    private function read(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($this->file), true);
        if (!\is_array($data)) {
            throw new \RuntimeException(\sprintf('%s is not a JSON object. Fix or delete it.', $this->file));
        }

        $settings = [];
        foreach ($data as $name => $value) {
            $settings[(string) $name] = $value;
        }

        return $settings;
    }
}
