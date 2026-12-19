<?php

declare(strict_types=1);

namespace Stu\Extension;

use Noodlehaus\Config;
use RuntimeException;
use Stu\StuTestCase;

final class ExtensionDeployerTest extends StuTestCase
{
    private string $root;
    private array $commands = [];
    private string $revision;
    private bool $supportsSymlinks;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/stu-extension-test-' . bin2hex(random_bytes(8));
        mkdir($this->root);
        $this->revision = str_repeat('a', 40);
        $target = $this->root . '/symlink-target';
        mkdir($target);
        $this->supportsSymlinks = @symlink(basename($target), $this->root . '/symlink-probe');
        if ($this->supportsSymlinks) {
            unlink($this->root . '/symlink-probe');
        }
        rmdir($target);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testDisabledAndLocalModulesNeverAccessNetwork(): void
    {
        $settings = $this->settings();
        $settings['demo']['enabled'] = false;
        $settings['local'] = ['enabled' => true, 'path' => '../local'];
        $installer = new ExtensionInstaller($this->root, function (): string {
            self::fail('No deployment commands expected');
        });
        $deployer = new ExtensionDeployer($installer);
        self::assertSame(['changed' => false, 'messages' => []], $deployer->deploy($settings));
        self::assertDirectoryDoesNotExist($this->root . '/var');
    }

    public function testAccessFailureSkipsModuleAndThrottlesRetries(): void
    {
        $calls = 0;
        $installer = new ExtensionInstaller($this->root, function () use (&$calls): string {
            $calls++;
            throw new RuntimeException('Access denied');
        });
        $deployer = new ExtensionDeployer($installer);
        $result = $deployer->deploy($this->settings());
        self::assertFalse($result['changed']);
        self::assertTrue($result['failed']);
        self::assertStringContainsString('demo skipped: Access denied', $result['messages'][0]);
        self::assertFileDoesNotExist($this->root . '/var/extensions/demo/current/module.php');
        self::assertSame(['changed' => false, 'messages' => []], $deployer->deploy($this->settings()));
        self::assertSame(1, $calls);
    }

    public function testInstallationLoadsThroughRegistryAndUnchangedRevisionIsNotDownloadedAgain(): void
    {
        $this->requireSymlinkSupport();
        $installer = new ExtensionInstaller($this->root, $this->runCommand(...));
        $deployer = new ExtensionDeployer($installer);
        self::assertTrue($deployer->deploy($this->settings())['changed']);
        self::assertSame('npm', $this->commands[5][0]);
        self::assertContains('--ignore-scripts', $this->commands[5]);
        self::assertContains($this->revision, $this->commands[2]);
        $config = new Config([]);
        $config->set('extensions', $this->settings());
        $registry = new ExtensionRegistry($config, $this->root);
        self::assertSame('demo', $registry->get('demo')['id']);
        self::assertFalse($deployer->deploy($this->settings())['changed']);
        self::assertCount(6, $this->commands);
        self::assertFalse($deployer->deploy($this->settings(), true)['changed']);
        self::assertCount(8, $this->commands);
    }

    public function testFailedUpdateKeepsExistingReleaseAndRemovesIncompleteDownload(): void
    {
        $this->requireSymlinkSupport();
        $installer = new ExtensionInstaller($this->root, $this->runCommand(...));
        $deployer = new ExtensionDeployer($installer);
        self::assertTrue($deployer->deploy($this->settings())['changed']);
        $current = realpath($this->root . '/var/extensions/demo/current');
        $this->revision = str_repeat('b', 40);
        $failing = new ExtensionInstaller($this->root, function (array $command, string $directory): string {
            if ($command[0] === 'npm') {
                throw new RuntimeException('Dependency installation failed');
            }
            return $this->runCommand($command, $directory);
        });
        $failingDeployer = new ExtensionDeployer($failing);
        self::assertFalse($failingDeployer->deploy($this->settings(), true)['changed']);
        clearstatcache(true);
        self::assertSame($current, realpath($this->root . '/var/extensions/demo/current'));
        self::assertCount(1, glob($this->root . '/var/extensions/demo/release-*'));
    }

    public function testChangedRevisionReusesCheckoutAndOptionalRestartUsesArguments(): void
    {
        $this->requireSymlinkSupport();
        $installer = new ExtensionInstaller($this->root, $this->runCommand(...));
        $deployer = new ExtensionDeployer($installer);
        $restarter = new ExtensionRestarter($this->root, $this->runCommand(...));
        self::assertTrue($deployer->deploy($this->settings())['changed']);
        $previous = readlink($this->root . '/var/extensions/demo/current');
        $this->revision = str_repeat('b', 40);
        self::assertTrue($deployer->deploy($this->settings(), true)['changed']);
        self::assertSame($previous, readlink($this->root . '/var/extensions/demo/current'));
        self::assertCount(1, glob($this->root . '/var/extensions/demo/release-*'));
        $fetches = array_filter($this->commands, static fn (array $command): bool => in_array('fetch', $command, true));
        self::assertCount(2, $fetches);
        self::assertContains('--depth=1', reset($fetches));
        self::assertNotContains('--depth=1', end($fetches));
        self::assertContains('--negotiation-tip=HEAD', end($fetches));
        $settings = $this->settings();
        $settings['demo']['deployment']['restartCommand'] = ['systemctl', '--user', 'try-restart', 'demo.service'];
        self::assertSame(['failed' => false, 'messages' => ['[extensions] demo restarted']], $restarter->restart($settings));
        self::assertSame($settings['demo']['deployment']['restartCommand'], $this->commands[array_key_last($this->commands)]);
    }

    public function testLocalCheckoutCannotBeOverwritten(): void
    {
        $settings = $this->settings();
        $settings['demo']['path'] = '../local';
        $installer = new ExtensionInstaller($this->root, $this->runCommand(...));
        $deployer = new ExtensionDeployer($installer);
        self::assertFalse($deployer->deploy($settings)['changed']);
        self::assertSame([], $this->commands);
    }

    public function testConfiguredBranchControlsUpdatesIndependentlyOfCore(): void
    {
        $this->requireSymlinkSupport();
        $installer = new ExtensionInstaller($this->root, $this->runCommand(...));
        $deployer = new ExtensionDeployer($installer);
        $settings = $this->settings();
        self::assertTrue($deployer->deploy($settings)['changed']);
        self::assertSame('refs/heads/dev', $this->commands[0][4]);

        $settings['demo']['deployment']['branch'] = 'master';
        self::assertFalse($deployer->deploy($settings, true)['changed']);
        self::assertSame('refs/heads/master', $this->commands[6][4]);
        self::assertCount(8, $this->commands);

        $this->revision = str_repeat('b', 40);
        self::assertTrue($deployer->deploy($settings, true)['changed']);
        self::assertSame('refs/heads/master', $this->commands[8][4]);
        self::assertContains($this->revision, $this->commands[11]);
    }

    public function testMissingBranchIsNotReplacedWithADefault(): void
    {
        $settings = $this->settings();
        unset($settings['demo']['deployment']['branch']);
        $installer = new ExtensionInstaller($this->root, $this->runCommand(...));
        $deployer = new ExtensionDeployer($installer);
        $result = $deployer->deploy($settings);
        self::assertFalse($result['changed']);
        self::assertStringContainsString('Invalid deployment branch', $result['messages'][0]);
        self::assertSame([], $this->commands);
    }

    public function testRealGitReusesThePreviousShallowCloneAndRollsBackInvalidUpdates(): void
    {
        $this->requireSymlinkSupport();
        $source = $this->root . '/upstream';
        mkdir($source);
        $process = new ExtensionProcess();
        $git = static fn (string ...$arguments): string => $process(
            ['git', '-c', 'core.hooksPath=/dev/null', '-c', 'user.name=STU test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgSign=false', ...$arguments],
            $source
        );
        $git('init', '-b', 'dev');
        $manifest = $source . '/module.php';
        file_put_contents($manifest, '<?php return ["id" => "demo", "apiVersion" => 1, "version" => 1];');
        file_put_contents($source . '/model.glb', random_bytes(1048576));
        file_put_contents($source . '/removed', 'old');
        file_put_contents($source . '/changed', 'old');
        $git('add', '.');
        $git('commit', '-m', 'Initial');
        $remote = $this->settings()['demo']['deployment']['repository'];
        $installer = new ExtensionInstaller($this->root, static function (array $command, string $directory) use ($remote, $source, $process): string {
            $index = array_search($remote, $command, true);
            if ($index !== false) {
                $command[$index] = 'file://' . $source;
            }
            if (in_array('fetch', $command, true)) {
                $pack = in_array('--depth=1', $command, true) ? 'initial.pack' : 'update.pack';
                $command = ['env', 'GIT_TRACE_PACKFILE=' . dirname($source) . '/' . $pack, ...$command];
            }
            return $process($command, $directory);
        });
        $deployer = new ExtensionDeployer($installer);
        $settings = $this->settings();
        $settings['demo']['deployment']['intervalSeconds'] = 300;
        $base = $this->root . '/var/extensions/demo';
        $checkout = $base . '/current';
        self::assertTrue($deployer->deploy($settings)['changed']);
        self::assertFileExists($checkout . '/.git/shallow');
        $target = readlink($checkout);
        touch($checkout . '/model.glb', 1000);
        mkdir($checkout . '/.venv');
        file_put_contents($checkout . '/.venv/local', 'local');
        mkdir($base . '/feedback');
        file_put_contents($base . '/feedback/test', 'saved');

        file_put_contents($manifest, '<?php return ["id" => "demo", "apiVersion" => 1, "version" => 2];');
        file_put_contents($source . '/changed', 'new');
        file_put_contents($source . '/added', 'new');
        unlink($source . '/removed');
        $git('add', '-A');
        $git('commit', '-m', 'Update');
        $valid = $git('rev-parse', 'HEAD');
        self::assertFalse($deployer->deploy($settings)['changed']);
        self::assertTrue($deployer->deploy($settings, true)['changed']);
        self::assertSame($target, readlink($checkout));
        self::assertGreaterThan(1048576, filesize($this->root . '/initial.pack'));
        self::assertGreaterThan(0, filesize($this->root . '/update.pack'));
        self::assertLessThan(8192, filesize($this->root . '/update.pack'));
        self::assertSame(1000, filemtime($checkout . '/model.glb'));
        self::assertSame('new', file_get_contents($checkout . '/changed'));
        self::assertSame('new', file_get_contents($checkout . '/added'));
        self::assertFileDoesNotExist($checkout . '/removed');
        self::assertSame('local', file_get_contents($checkout . '/.venv/local'));
        self::assertSame('saved', file_get_contents($base . '/feedback/test'));
        self::assertSame(2, ExtensionManifestLoader::load($checkout . '/module.php')['version']);
        self::assertCount(1, glob($base . '/release-*'));

        file_put_contents($manifest, '<?php return ["id" => "wrong", "apiVersion" => 1];');
        $git('commit', '-am', 'Invalid manifest');
        $result = $deployer->deploy($settings, true);
        self::assertFalse($result['changed']);
        self::assertStringContainsString('incompatible manifest', $result['messages'][0]);
        self::assertSame($valid, trim(file_get_contents($checkout . '/.git/HEAD')));
        self::assertSame(2, ExtensionManifestLoader::load($checkout . '/module.php')['version']);
        file_put_contents($checkout . '/changed', 'manual');
        $result = $deployer->deploy($settings, true);
        self::assertStringContainsString('local changes', $result['messages'][0]);
        self::assertSame('manual', file_get_contents($checkout . '/changed'));
    }

    public function testForeignCurrentTargetIsNeverUpdated(): void
    {
        $this->requireSymlinkSupport();
        $base = $this->root . '/var/extensions/demo';
        mkdir($base, 0o750, true);
        symlink($this->root, $base . '/current');
        $deployer = new ExtensionDeployer(new ExtensionInstaller($this->root, $this->runCommand(...)));
        $result = $deployer->deploy($this->settings(), true);
        self::assertFalse($result['changed']);
        self::assertStringContainsString('Unexpected managed checkout', $result['messages'][0]);
        self::assertCount(1, $this->commands);
    }

    private function settings(): array
    {
        return ['demo' => ['enabled' => true, 'deployment' => [
            'repository' => 'git@github.com:example/demo.git',
            'branch' => 'dev',
        ]]];
    }

    private function runCommand(array $command, string $directory): string
    {
        $this->commands[] = $command;
        if (($command[1] ?? null) === 'ls-remote') {
            return $this->revision . "\t" . $command[array_key_last($command)];
        }
        if (in_array('init', $command, true)) {
            $release = $command[array_key_last($command)];
            mkdir($release . '/server', 0o750, true);
            mkdir($release . '/.git');
        }
        if (in_array('checkout', $command, true)) {
            $release = $directory;
            file_put_contents($release . '/.git/HEAD', $command[array_key_last($command)]);
            file_put_contents($release . '/module.php', '<?php return ' . var_export([
                'id' => 'demo', 'apiVersion' => 1, 'realtime' => ['entry' => 'server/server.js'],
            ], true) . ';');
            file_put_contents($release . '/server/server.js', '');
            file_put_contents($release . '/server/package-lock.json', '{}');
        }
        if (($command[1] ?? null) === 'rev-parse') {
            return end($command) === 'HEAD' ? file_get_contents($directory . '/.git/HEAD') : $this->revision;
        }
        return '';
    }

    private function requireSymlinkSupport(): void
    {
        if (!$this->supportsSymlinks) {
            self::markTestSkipped('The deployment tests require relative symlink support.');
        }
    }

    public function testExpiredIntervalFetchesNewBranchRevision(): void
    {
        $this->requireSymlinkSupport();
        $installer = new ExtensionInstaller($this->root, $this->runCommand(...));
        $deployer = new ExtensionDeployer($installer);
        self::assertTrue($deployer->deploy($this->settings())['changed']);
        $this->revision = str_repeat('b', 40);
        self::assertFalse($deployer->deploy($this->settings())['changed']);
        file_put_contents($this->root . '/var/extensions/demo/last-check', (string) (time() - 60));
        self::assertTrue($deployer->deploy($this->settings())['changed']);
        self::assertContains($this->revision, $this->commands[9]);
    }

    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $directory . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($directory);
    }
}
