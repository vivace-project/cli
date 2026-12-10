<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Http;

/**
 * HTTP with PHP's own streams: no extension beyond openssl, which Composer needs anyway.
 */
final class StreamHttpClient implements HttpClient
{
    public function __construct(private readonly string $userAgent = 'vivace-cli')
    {
    }

    public function get(string $url, array $headers = []): string
    {
        $lines = ['User-Agent: '.$this->userAgent];
        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $lines),
                'follow_location' => 1,
                'max_redirects' => 5,
                'timeout' => 60,
                'ignore_errors' => true,
            ],
        ]);

        $error = null;
        set_error_handler(static function (int $level, string $message) use (&$error): bool {
            $error = $message;

            return true;
        });
        try {
            $handle = fopen($url, 'r', false, $context);
            // The headers of the responses are in the metadata of the stream, in every PHP version: the variable PHP
            // used to set for them is deprecated since PHP 8.5, already where the code only names it, and the
            // function that replaces it exists only since PHP 8.4.
            $headers = false === $handle ? [] : (stream_get_meta_data($handle)['wrapper_data'] ?? []);
            $body = false === $handle ? false : stream_get_contents($handle);
        } finally {
            if (isset($handle) && \is_resource($handle)) {
                fclose($handle);
            }
            restore_error_handler();
        }

        if (false === $body) {
            throw new HttpException(\sprintf('Could not load %s: %s', $url, $error ?? 'unknown error'));
        }

        $status = self::status(\is_array($headers) ? $headers : []);
        if (200 !== $status) {
            throw new HttpException(\sprintf('Could not load %s: HTTP status %d.', $url, $status));
        }

        return $body;
    }

    /**
     * The status of the last response: after redirects, the headers of every response follow each other.
     *
     * @param array<array-key, mixed> $headers
     */
    private static function status(array $headers): int
    {
        $status = 0;
        foreach ($headers as $header) {
            if (\is_string($header) && 1 === preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $match)) {
                $status = (int) $match[1];
            }
        }

        return $status;
    }
}
