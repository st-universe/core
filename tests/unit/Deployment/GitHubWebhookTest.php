<?php

declare(strict_types=1);

namespace Stu\Deployment;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GitHubWebhookTest extends TestCase
{
    private string $root;
    private string $secret;
    private GitHubWebhook $hook;

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/stu-push-' . bin2hex(random_bytes(8));
        $this->secret = bin2hex(random_bytes(32));
        mkdir($this->root, 0o700);
        mkdir($this->root . '/queue');
        mkdir($this->root . '/seen');
        $sites = [];
        foreach (['one' => 'preview', 'two' => 'stable'] as $name => $branch) {
            $sites[$name] = [
                'config' => $this->root . '/' . $name . '.json',
                'core' => ['repository' => 'example/app', 'branch' => $branch],
                'assets' => ['repository' => 'example/images', 'branch' => 'main']
            ];
            $settings = [
                'addon' => ['enabled' => true, 'deployment' => [
                    'repository' => 'git@work-alias:example/Addon.git', 'branch' => 'main'
                ]],
                'extra' => ['enabled' => $name === 'one', 'deployment' => [
                    'repository' => 'https://github.com/example/extra.git', 'branch' => 'preview'
                ]],
                'local' => ['enabled' => true, 'path' => '../local']
            ];
            file_put_contents($sites[$name]['config'], json_encode(['extensions' => $settings], JSON_THROW_ON_ERROR));
        }
        $this->hook = new GitHubWebhook($this->root, $this->secret, $sites);
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->root . '/one.json');
        unlink($this->root . '/two.json');
        foreach (['seen', 'queue'] as $directory) {
            foreach (glob($this->root . '/' . $directory . '/*') as $file) {
                unlink($file);
            }
            rmdir($this->root . '/' . $directory);
        }
        rmdir($this->root);
    }

    public static function routes(): iterable
    {
        yield 'preview branch' => ['example/app', 'heads/preview', ['one-core']];
        yield 'stable branch' => ['example/app', 'heads/stable', ['two-core']];
        yield 'assets' => ['example/images', 'heads/main', ['one-assets', 'two-assets']];
        yield 'assets branch' => ['example/images', 'heads/preview', []];
        yield 'shared extension' => ['example/addon', 'heads/main', ['one-extensions', 'two-extensions']];
        yield 'disabled on second site' => ['example/extra', 'heads/preview', ['one-extensions']];
        yield 'unknown branch' => ['example/addon', 'heads/stable', []];
        yield 'tag' => ['example/addon', 'tags/main', []];
        yield 'composer dependency' => ['example/library', 'heads/stable', []];
        yield 'other owner' => ['other/app', 'heads/stable', []];
        yield 'feature' => ['example/app', 'heads/feature/dev', []];
    }

    #[DataProvider('routes')]
    public function testRoutesOnlyConfiguredBranches(string $repo, string $ref, array $expected): void
    {
        $body = json_encode(['repository' => ['full_name' => $repo], 'ref' => 'refs/' . $ref], JSON_THROW_ON_ERROR);
        self::assertSame($expected ? 202 : 204, $this->send($body));
        self::assertSame($expected, $this->queued());
    }

    public function testRejectsTamperingAndSkipsPingDeletionsAndInvalidRequests(): void
    {
        $body = '{"ref":"refs/heads/preview","repository":{"full_name":"example/app"}}';
        self::assertSame(403, $this->hook->receive($body, '', 'push', '1'));
        self::assertSame(403, $this->hook->receive($body, $this->signature($body . ' '), 'push', '1'));
        self::assertSame(200, $this->send('{}', '1', 'ping'));
        self::assertSame(400, $this->send('{'));
        self::assertSame(400, $this->send('{}'));
        self::assertSame(204, $this->send($body, '1', 'issues'));
        self::assertSame(204, $this->send('{"deleted":true,' . substr($body, 1)));
        self::assertSame(400, $this->send($body, '../../test'));
        self::assertSame([], $this->queued());
    }

    public function testCoalescesRapidEventsAndDeduplicatesRedeliveries(): void
    {
        $body = '{"ref":"refs/heads/preview","repository":{"full_name":"example/app"}}';
        self::assertSame(202, $this->send($body, 'first'));
        self::assertSame(202, $this->send($body, 'second'));
        self::assertSame(['one-core'], $this->queued());
        unlink($this->root . '/queue/one-core');
        self::assertSame(204, $this->send($body, 'first'));
        self::assertSame([], $this->queued());
        self::assertSame(202, $this->send($body, 'third'));
        self::assertSame(['one-core'], $this->queued());
    }

    public function testFailedQueueWriteDoesNotBlockRedelivery(): void
    {
        $body = '{"ref":"refs/heads/preview","repository":{"full_name":"example/app"}}';
        rmdir($this->root . '/queue');
        try {
            $this->send($body);
            self::fail('A failed queue write must not be acknowledged');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot queue deployment', $error->getMessage());
        } finally {
            mkdir($this->root . '/queue');
        }
        self::assertSame(202, $this->send($body));
        self::assertSame(['one-core'], $this->queued());
    }

    private function send(string $body, string $delivery = 'delivery-1', string $event = 'push'): int
    {
        return $this->hook->receive($body, $this->signature($body), $event, $delivery);
    }

    private function signature(string $body): string
    {
        return 'sha256=' . hash_hmac('sha256', $body, $this->secret);
    }

    private function queued(): array
    {
        return array_map('basename', glob($this->root . '/queue/*'));
    }
}
