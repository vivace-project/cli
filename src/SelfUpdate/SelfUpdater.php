<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\SelfUpdate;

use Composer\Semver\Comparator;
use Symfony\Component\Filesystem\Filesystem;
use Vivace\Cli\Http\HttpClient;
use Vivace\Cli\Process\ProcessRunner;
use Vivace\Cli\Vivace;

/**
 * Replaces the running PHAR with the newest release from GitHub. The release publishes the SHA-256 of the PHAR;
 * a download with another checksum is never installed. With the GitHub CLI, the build provenance that the release
 * workflow attests can be verified as well.
 */
final class SelfUpdater
{
    public const PHAR = 'vivace.phar';
    public const CHECKSUM = 'vivace.phar.sha256';

    public function __construct(
        private readonly HttpClient $http,
        private readonly ProcessRunner $processes,
        private readonly string $releasesApi = Vivace::RELEASES_API,
    ) {
    }

    public function latest(): Release
    {
        $data = json_decode($this->http->get($this->releasesApi, ['Accept' => 'application/vnd.github+json']), true);
        if (!\is_array($data) || !\is_string($data['tag_name'] ?? null)) {
            throw new \RuntimeException('GitHub did not describe the latest release of the CLI.');
        }

        $urls = [];
        foreach (\is_array($data['assets'] ?? null) ? $data['assets'] : [] as $asset) {
            if (\is_array($asset) && \is_string($asset['name'] ?? null) && \is_string($asset['browser_download_url'] ?? null)) {
                $urls[$asset['name']] = $asset['browser_download_url'];
            }
        }
        if (!isset($urls[self::PHAR], $urls[self::CHECKSUM])) {
            throw new \RuntimeException(\sprintf('The release %s has no %s with its %s.', $data['tag_name'], self::PHAR, self::CHECKSUM));
        }

        return new Release($data['tag_name'], $urls[self::PHAR], $urls[self::CHECKSUM]);
    }

    public function isNewer(Release $release, string $current): bool
    {
        try {
            return Comparator::greaterThan(ltrim($release->version, 'vV'), ltrim($current, 'vV'));
        } catch (\UnexpectedValueException) {
            // a development build (a commit, "dev") is replaced by any release
            return true;
        }
    }

    /**
     * Downloads the release, checks it and puts it in place of the PHAR at $target in one rename.
     */
    public function install(Release $release, string $target, bool $verifyAttestation = false): void
    {
        $expected = strtolower(trim($this->http->get($release->checksumUrl)));
        if (1 !== preg_match('/^[0-9a-f]{64}/', $expected, $match)) {
            throw new \RuntimeException(\sprintf('%s of the release %s is not a SHA-256 checksum.', self::CHECKSUM, $release->version));
        }

        $phar = $this->http->get($release->pharUrl);
        $actual = hash('sha256', $phar);
        if (!hash_equals($match[0], $actual)) {
            throw new \RuntimeException(\sprintf('The downloaded PHAR has the SHA-256 %s, but the release publishes %s. Nothing was changed.', $actual, $match[0]));
        }

        $filesystem = new Filesystem();
        $temporary = \dirname($target).'/.vivace-'.bin2hex(random_bytes(4)).'.phar';
        $filesystem->dumpFile($temporary, $phar);

        try {
            if ($verifyAttestation) {
                $this->verifyAttestation($temporary);
            }
            $permissions = @fileperms($target);
            $filesystem->chmod($temporary, false === $permissions ? 0o755 : $permissions & 0o777);
            // a rename within one directory: the old PHAR stays complete until the new one replaces it
            $filesystem->rename($temporary, $target, true);
        } finally {
            $filesystem->remove($temporary);
        }
    }

    private function verifyAttestation(string $file): void
    {
        $gh = $this->processes->find('gh');
        if (null === $gh) {
            throw new \RuntimeException('Verifying the build provenance needs the GitHub CLI (gh). Nothing was changed.');
        }

        $result = $this->processes->capture([$gh, 'attestation', 'verify', $file, '--repo', 'vivace-project/cli']);
        if (!$result->isSuccessful()) {
            throw new \RuntimeException("The build provenance of the downloaded PHAR could not be verified. Nothing was changed.\n".trim($result->output."\n".$result->errorOutput));
        }
    }
}
