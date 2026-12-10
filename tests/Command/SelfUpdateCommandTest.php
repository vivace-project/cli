<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests\Command;

use Vivace\Cli\Process\ProcessResult;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Vivace;

final class SelfUpdateCommandTest extends CliTestCase
{
    private string $phar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->phar = $this->directory.'/bin/vivace';
        mkdir($this->directory.'/bin');
        file_put_contents($this->phar, 'release 1.0.0');
        chmod($this->phar, 0o750);
    }

    public function testItReplacesThePharWithTheNewestRelease(): void
    {
        $this->release('v1.1.0', 'release 1.1.0', hash('sha256', 'release 1.1.0'));

        $tester = $this->runCommand(['command' => 'self-update'], pharPath: $this->phar, version: 'v1.0.0');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame('release 1.1.0', file_get_contents($this->phar));
        self::assertSame(0o750, fileperms($this->phar) & 0o777, 'the permissions stay');
        self::assertStringContainsString('Updated from v1.0.0 to v1.1.0', self::display($tester));
        self::assertSame([$this->phar], glob($this->directory.'/bin/{,.}*vivace*', \GLOB_BRACE), 'no temporary file is left');
    }

    public function testAPharWithAnotherChecksumIsNeverInstalled(): void
    {
        $this->release('v1.1.0', 'a tampered release', hash('sha256', 'release 1.1.0'));

        $tester = $this->runCommand(['command' => 'self-update'], pharPath: $this->phar, version: 'v1.0.0');

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Nothing was changed', self::display($tester));
        self::assertSame('release 1.0.0', file_get_contents($this->phar));
    }

    public function testTheAttestationIsVerifiedWithTheGitHubCli(): void
    {
        $this->release('v1.1.0', 'release 1.1.0', hash('sha256', 'release 1.1.0'));
        $this->processes->executables['gh'] = 'gh';
        $this->processes->on(static fn (array $command): ?ProcessResult => 'gh' === $command[0] ? new ProcessResult(1, '', 'no attestation found') : null);

        $tester = $this->runCommand(['command' => 'self-update', '--verify-attestation' => true], pharPath: $this->phar, version: 'v1.0.0');

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('no attestation found', self::display($tester));
        self::assertSame('release 1.0.0', file_get_contents($this->phar));
        self::assertSame(['gh', 'attestation', 'verify'], \array_slice($this->processes->calls[0]['command'], 0, 3));
        self::assertSame(['--repo', 'vivace-project/cli'], \array_slice($this->processes->calls[0]['command'], 4));
    }

    public function testCheckOnlyTells(): void
    {
        $this->release('v1.1.0', 'release 1.1.0', hash('sha256', 'release 1.1.0'));

        $tester = $this->runCommand(['command' => 'self-update', '--check' => true], pharPath: $this->phar, version: 'v1.0.0');

        self::assertStringContainsString('Release v1.1.0 is available, you have v1.0.0', self::display($tester));
        self::assertSame('release 1.0.0', file_get_contents($this->phar));
    }

    public function testTheNewestReleaseStays(): void
    {
        $this->release('v1.0.0', 'release 1.0.0', hash('sha256', 'release 1.0.0'));

        $tester = $this->runCommand(['command' => 'self-update'], pharPath: $this->phar, version: 'v1.0.0');

        self::assertStringContainsString('You have the newest release', self::display($tester));
        self::assertCount(1, $this->http->requested);
    }

    public function testInstalledWithComposerItPointsToComposer(): void
    {
        $tester = $this->runCommand(['command' => 'self-update']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('composer global update vivace-project/cli', self::display($tester));
        self::assertSame([], $this->http->requested);
    }

    private function release(string $tag, string $phar, string $checksum): void
    {
        $this->http->responses = [
            Vivace::RELEASES_API => (string) json_encode(['tag_name' => $tag, 'assets' => [
                ['name' => 'vivace.phar', 'browser_download_url' => 'https://github.com/download/vivace.phar'],
                ['name' => 'vivace.phar.sha256', 'browser_download_url' => 'https://github.com/download/vivace.phar.sha256'],
            ]]),
            'https://github.com/download/vivace.phar' => $phar,
            'https://github.com/download/vivace.phar.sha256' => $checksum.'  vivace.phar',
        ];
    }
}
