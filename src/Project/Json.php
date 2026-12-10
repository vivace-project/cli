<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Project;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Reading and writing the JSON files of a project. composer.json is read as arrays for the checks and as objects
 * where it is written again, so an empty object stays {} and does not become [].
 */
final class Json
{
    /**
     * @return array<string, mixed>
     */
    public static function read(string $file): array
    {
        $data = self::decode($file, true);
        if (!\is_array($data)) {
            throw new \RuntimeException(\sprintf('%s is not a JSON object.', $file));
        }

        $result = [];
        foreach ($data as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    public static function readObject(string $file): \stdClass
    {
        $data = self::decode($file, false);
        if (!$data instanceof \stdClass) {
            throw new \RuntimeException(\sprintf('%s is not a JSON object.', $file));
        }

        return $data;
    }

    /**
     * Writes in Composer's own format: four spaces, unescaped slashes and unicode, a final newline.
     */
    public static function write(string $file, mixed $data): void
    {
        (new Filesystem())->dumpFile($file, json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n");
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<string, string>
     */
    public static function stringMap(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        $result = [];
        if (\is_array($value)) {
            foreach ($value as $name => $item) {
                if (\is_string($item)) {
                    $result[(string) $name] = $item;
                }
            }
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<array<string, mixed>>
     */
    public static function objectList(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        $result = [];
        if (\is_array($value)) {
            foreach ($value as $item) {
                if (\is_array($item)) {
                    $entry = [];
                    foreach ($item as $name => $field) {
                        $entry[(string) $name] = $field;
                    }
                    $result[] = $entry;
                }
            }
        }

        return $result;
    }

    private static function decode(string $file, bool $associative): mixed
    {
        if (!is_file($file)) {
            throw new \RuntimeException(\sprintf('%s does not exist.', $file));
        }

        try {
            return json_decode((string) file_get_contents($file), $associative, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException(\sprintf('%s is not valid JSON: %s', $file, $exception->getMessage()), 0, $exception);
        }
    }
}
