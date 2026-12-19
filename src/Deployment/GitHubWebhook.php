<?php

declare(strict_types=1);

namespace Stu\Deployment;

use JsonException;
use RuntimeException;

final class GitHubWebhook
{
    public function __construct(
        private readonly string $state,
        private readonly string $secret,
        private readonly array $sites
    ) {}

    public function receive(string $body, string $signature, string $event, string $delivery): int
    {
        if (strlen($this->secret) < 32 || !hash_equals('sha256=' . hash_hmac('sha256', $body, $this->secret), $signature)) {
            return 403;
        }
        if ($event === 'ping') {
            return 200;
        }
        if ($event !== 'push') {
            return 204;
        }
        if (!preg_match('/^[a-zA-Z0-9-]{1,100}$/D', $delivery)) {
            return 400;
        }

        return $this->push($body, $delivery);
    }

    private function push(string $body, string $delivery): int
    {
        try {
            $payload = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return 400;
        }
        $repository = $payload['repository']['full_name'] ?? null;
        $ref = $payload['ref'] ?? null;
        if (!is_string($repository) || !is_string($ref)) {
            return 400;
        }
        if (($payload['deleted'] ?? false) || !str_starts_with($ref, 'refs/heads/')) {
            return 204;
        }

        return $this->enqueue(strtolower($repository), substr($ref, 11), $delivery);
    }

    private function enqueue(string $repository, string $branch, string $delivery): int
    {
        $targets = [];
        foreach ($this->sites as $site => $settings) {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $site)) {
                throw new RuntimeException('Invalid deployment site identifier');
            }
            $type = $this->target($settings, $repository, $branch);
            if ($type !== null) {
                $targets[] = $site . '-' . $type;
            }
        }
        if (!$targets) {
            return 204;
        }

        return $this->dispatch($targets, $delivery);
    }

    private function dispatch(array $targets, string $delivery): int
    {
        $receipt = @fopen($this->state . '/seen/' . hash('sha256', $delivery), 'c+');
        if ($receipt === false) {
            throw new RuntimeException('Cannot open delivery receipt');
        }
        try {
            if (!flock($receipt, LOCK_EX)) {
                throw new RuntimeException('Cannot lock delivery receipt');
            }
            if (fread($receipt, 1) === '1') {
                return 204;
            }
            foreach ($targets as $target) {
                $this->signal($this->state . '/queue/' . $target);
            }
            if (fwrite($receipt, '1') !== 1) {
                throw new RuntimeException('Cannot save delivery receipt');
            }
            return 202;
        } finally {
            fclose($receipt);
        }
    }

    private function target(array $settings, string $repository, string $branch): ?string
    {
        foreach (['core', 'assets'] as $type) {
            $source = $settings[$type] ?? null;
            if ($source !== null && strtolower($source['repository']) === $repository && $source['branch'] === $branch) {
                return $type;
            }
        }
        return $this->hasExtension($settings['config'], $repository, $branch) ? 'extensions' : null;
    }

    private function hasExtension(string $file, string $repository, string $branch): bool
    {
        $settings = file_get_contents($file);
        if ($settings === false) {
            throw new RuntimeException('Cannot read site settings');
        }
        $config = json_decode($settings, true, 512, JSON_THROW_ON_ERROR);
        foreach ($config['extensions'] ?? [] as $extension) {
            if (($extension['enabled'] ?? false) !== true || isset($extension['path'])) {
                continue;
            }
            $deployment = $extension['deployment'] ?? [];
            if (($deployment['branch'] ?? null) === $branch && $this->matches($repository, $deployment['repository'] ?? '')) {
                return true;
            }
        }
        return false;
    }

    private function matches(string $repository, string $remote): bool
    {
        if (!preg_match('~^(?:git@[a-zA-Z0-9.-]+:|https://github\.com/)([\w.-]+/[\w.-]+)$~iD', $remote, $match)) {
            return false;
        }
        return strtolower((string) preg_replace('/\.git$/iD', '', $match[1])) === $repository;
    }

    private function signal(string $path): void
    {
        $file = @fopen($path, 'x');
        if ($file !== false) {
            fclose($file);
        } elseif (!is_file($path)) {
            throw new RuntimeException('Cannot queue deployment');
        }
    }
}
