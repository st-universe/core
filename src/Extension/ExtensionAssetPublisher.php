<?php

declare(strict_types=1);

namespace Stu\Extension;

use RuntimeException;

final class ExtensionAssetPublisher
{
    private readonly string $directory;
    private readonly string $inventory;

    public function __construct(string $root)
    {
        $this->directory = $root . '/src/Public/static/extensions';
        $this->inventory = $root . '/var/extensions/.published-assets.json';
    }

    /** @return list<string> */
    public function publish(ExtensionRegistry $registry): array
    {
        $previous = is_file($this->inventory)
            ? json_decode((string) file_get_contents($this->inventory), true, 512, JSON_THROW_ON_ERROR)
            : [];
        $published = [];
        foreach ($registry->all() as $id => $extension) {
            foreach ($extension['assets'] ?? [] as $name => $relativePath) {
                $destination = $this->path($id, $name);
                $published[$id . '/' . $name] = $this->publishAsset($extension['directory'], $relativePath, $destination);
            }
        }

        foreach (array_diff_key($previous, $published) as $path => $hash) {
            $file = $this->path(...explode('/', $path, 2));
            if (is_file($file) && hash_file('sha256', $file) === $hash && !unlink($file)) {
                throw new RuntimeException('Cannot remove obsolete extension asset');
            }
        }
        $this->ensureDirectory(dirname($this->inventory));
        if (file_put_contents($this->inventory, json_encode($published, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException('Cannot save published extension assets');
        }
        return array_keys($published);
    }

    private function publishAsset(string $directory, string $relativePath, string $destination): string
    {
        $source = realpath($directory . '/' . $relativePath);
        if ($source === false || !str_starts_with($source, $directory . '/') || !is_file($source)) {
            throw new RuntimeException('Invalid extension asset source');
        }
        $this->ensureDirectory(dirname($destination));
        $hash = hash_file('sha256', $source);
        if ($hash === false) {
            throw new RuntimeException('Cannot hash extension asset');
        }
        if (is_file($destination) && hash_file('sha256', $destination) === $hash) {
            return $hash;
        }
        $temp = $destination . '.' . bin2hex(random_bytes(8));
        try {
            if (!copy($source, $temp) || !rename($temp, $destination)) {
                throw new RuntimeException('Cannot publish extension asset');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
        return $hash;
    }

    private function path(string $id, string $name): string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $id) || basename($name) !== $name || in_array($name, ['', '.', '..'], true)) {
            throw new RuntimeException('Invalid extension asset name');
        }
        $directory = $this->directory . '/' . $id;
        $path = $directory . '/' . $name;
        if (is_link($directory) || is_link($path)) {
            throw new RuntimeException('Invalid extension asset destination');
        }
        return $path;
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !mkdir($directory, 0o755, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create extension asset directory');
        }
    }
}
