<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Support;

use Vivace\Cli\Http\HttpClient;
use Vivace\Cli\Http\HttpException;

final class FakeHttpClient implements HttpClient
{
    /**
     * @var list<string>
     */
    public array $requested = [];

    /**
     * @param array<string, string> $responses by URL
     */
    public function __construct(public array $responses = [])
    {
    }

    public function get(string $url, array $headers = []): string
    {
        $this->requested[] = $url;

        return $this->responses[$url] ?? throw new HttpException('No response for '.$url);
    }
}
