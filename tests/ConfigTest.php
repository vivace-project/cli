<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Tests;

use Vivace\Cli\Config\Environment;
use Vivace\Cli\Config\Settings;
use Vivace\Cli\Link\WorkspaceResolver;
use Vivace\Cli\Project\Json;
use Vivace\Cli\Tests\Support\CliTestCase;
use Vivace\Cli\Tests\Support\Fixtures;

final class ConfigTest extends CliTestCase
{
    public function testTheDirectoriesFollowXdgAndTheHomeDirectory(): void
    {
        $home = new Environment(['HOME' => '/home/anna']);
        self::assertSame('/home/anna/.config/vivace', $home->configDirectory());
        self::assertSame('/home/anna/.cache/vivace', $home->cacheDirectory());

        $xdg = new Environment(['HOME' => '/home/anna', 'XDG_CONFIG_HOME' => '/xdg/config', 'XDG_CACHE_HOME' => '/xdg/cache']);
        self::assertSame('/xdg/config/vivace', $xdg->configDirectory());
        self::assertSame('/xdg/cache/vivace', $xdg->cacheDirectory());

        self::assertNull((new Environment(['EMPTY' => '']))->get('EMPTY'));
    }

    public function testSettingsAreRemembered(): void
    {
        $settings = new Settings($this->directory.'/config/config.json');
        self::assertNull($settings->get('workspace'));

        $settings->set('workspace', '/projects/vivace');

        self::assertSame('/projects/vivace', (new Settings($this->directory.'/config/config.json'))->get('workspace'));
    }

    public function testTheWorkspaceComesFromTheEnvironmentBeforeTheSetting(): void
    {
        $settings = new Settings($this->directory.'/config.json');
        $settings->set(WorkspaceResolver::SETTING, $this->directory);
        mkdir($this->directory.'/other');

        [$fromSetting] = (new WorkspaceResolver(new Environment([]), $settings, $this->directory))->resolve(null);
        [$fromEnvironment] = (new WorkspaceResolver(new Environment(['VIVACE_WORKSPACE' => 'other']), $settings, $this->directory))->resolve(null);

        self::assertSame($this->directory, $fromSetting->directory);
        self::assertSame($this->directory.'/other', $fromEnvironment->directory);
    }

    public function testAMissingWorkspaceIsAnError(): void
    {
        $this->expectExceptionMessage('The workspace /does/not/exist does not exist.');

        (new WorkspaceResolver(new Environment([]), new Settings($this->directory.'/config.json'), $this->directory))->resolve('/does/not/exist');
    }

    /**
     * composer.local.json is written from composer.json as objects: an empty object stays {}, which Composer
     * requires for "require-dev" or "psr-4".
     */
    public function testTheLocalComposerFileKeepsEmptyObjects(): void
    {
        $workspace = $this->directory.'/workspace';
        Fixtures::checkout($workspace, 'vivace-project/audit-bundle');
        Fixtures::project($this->directory.'/app', ['vivace-project/audit-bundle' => 'v1.0.0'], composer: ['require-dev' => (object) [], 'autoload' => ['psr-4' => (object) []]]);

        $this->runCommand(['command' => 'dev:link', '--workspace' => $workspace], $this->directory.'/app');

        $content = (string) file_get_contents($this->directory.'/app/composer.local.json');
        self::assertStringContainsString('"require-dev": {}', $content);
        self::assertStringContainsString('"psr-4": {}', $content);
        self::assertSame('acme/app', Json::read($this->directory.'/app/composer.local.json')['name']);
    }
}
