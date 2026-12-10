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
 * The few downloads of the CLI (Composer, its releases, its checksums). An interface, so the tests need no network.
 */
interface HttpClient
{
    /**
     * @param array<string, string> $headers
     *
     * @throws HttpException when the request fails or the answer is not 200
     */
    public function get(string $url, array $headers = []): string;
}
