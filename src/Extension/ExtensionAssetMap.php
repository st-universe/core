<?php

declare(strict_types=1);

namespace Stu\Extension;

use RuntimeException;

final class ExtensionAssetMap
{
    /** @var array<string, array{string, string, bool}> */
    private array $images = [];

    /** @var array<string, string> */
    private array $versions = [];

    public function __construct(private ExtensionRegistry $registry)
    {
        foreach ($registry->all() as $id => $extension) {
            foreach ($extension['assetOverrides'] ?? [] as $path => $image) {
                $name = $image['name'];
                if (!isset($extension['assets'][$name]) || !preg_match('~^[a-zA-Z0-9_-]+/[a-zA-Z0-9_.-]+\.(?:png|jpe?g|gif|svg|webp|avif|ico)$~iD', $id . '/' . $name)) {
                    throw new RuntimeException('Invalid extension image override');
                }
                $this->images[$path] = [$id, $name, $image['dynamic'] ?? false];
            }
        }
    }

    /** @return array{string, string}|null */
    public function resolve(string $path): ?array
    {
        if (!isset($this->images[$path])) {
            return null;
        }
        [$id, $name] = $this->images[$path];
        $url = '/static/extensions/' . $id . '/' . $name;
        return [$url, $this->versions[$url] ??= $this->registry->assetVersion($id, $name)];
    }

    public function clientScript(): string
    {
        $urls = [];
        foreach ($this->images as $path => [, , $dynamic]) {
            if ($dynamic) {
                $urls[$path] = $this->resolve($path);
            }
        }
        if ($urls === []) {
            return '';
        }
        return '<script>window.STU_ASSET_OVERRIDES=' . json_encode($urls, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) . ";</script>\n";
    }
}
