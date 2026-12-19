<?php

declare(strict_types=1);

namespace Stu\Extension;

use Closure;
use RuntimeException;

final class ExtensionGitCheckout
{
    private const array GIT = ['git', '-c', 'core.hooksPath=/dev/null'];

    public function __construct(private string $root, private Closure $run) {}

    public function resolve(string $repository, string $branch): string
    {
        $ref = 'refs/heads/' . $branch;
        $remote = ($this->run)(['git', 'ls-remote', '--exit-code', $repository, $ref], $this->root);
        if (!preg_match('/^([a-f0-9]{40})\s+' . preg_quote($ref, '/') . '$/D', trim($remote), $match)) {
            throw new RuntimeException('Could not resolve exact module branch');
        }

        return $match[1];
    }

    public function current(string $base): ?string
    {
        $link = $base . '/current';
        if (!is_link($link)) {
            if (file_exists($link)) {
                throw new RuntimeException('Managed current path must be a symlink');
            }
            return null;
        }

        $target = readlink($link);
        if ($target === false || !preg_match('/^release-[a-f0-9]{16}$/D', $target)) {
            throw new RuntimeException('Unexpected managed checkout path');
        }
        $directory = $base . '/' . $target;
        if (is_link($directory) || is_link($directory . '/.git') || !is_dir($directory . '/.git')
            || !is_file($directory . '/.stu-deployment') || is_link($directory . '/.stu-deployment')) {
            throw new RuntimeException('Invalid managed checkout');
        }

        return $directory;
    }

    public function head(string $directory): string
    {
        $head = ($this->run)(['git', 'rev-parse', '--verify', 'HEAD'], $directory);
        if (!preg_match('/^[a-f0-9]{40}$/D', $head)) {
            throw new RuntimeException('Invalid module HEAD');
        }
        return $head;
    }

    public function fetch(string $directory, string $repository, string $revision, bool $initial): void
    {
        if ($initial) {
            ($this->run)([...self::GIT, 'init', $directory], $this->root);
        } elseif (($this->run)([...self::GIT, 'status', '--porcelain', '--untracked-files=no'], $directory) !== '') {
            throw new RuntimeException('Tracked module files have local changes');
        }

        $options = $initial ? ['--depth=1'] : ['--negotiation-tip=HEAD'];
        ($this->run)([...self::GIT, 'fetch', ...$options, '--no-tags', '--no-recurse-submodules', '--', $repository, $revision], $directory);
        if (($this->run)(['git', 'rev-parse', '--verify', 'FETCH_HEAD'], $directory) !== $revision) {
            throw new RuntimeException('Downloaded revision does not match resolved module branch');
        }
    }

    public function checkout(string $directory, string $revision): void
    {
        ($this->run)([...self::GIT, 'checkout', '--detach', '--no-overwrite-ignore', $revision], $directory);
        clearstatcache(true);
        ExtensionManifestLoader::forget($directory . '/module.php');
    }
}
