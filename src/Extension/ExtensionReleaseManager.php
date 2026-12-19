<?php

declare(strict_types=1);

namespace Stu\Extension;

use Closure;
use RuntimeException;
use Throwable;

final class ExtensionReleaseManager
{
    private ExtensionGitCheckout $git;

    public function __construct(string $root, private Closure $run)
    {
        $this->git = new ExtensionGitCheckout($root, $run);
    }

    public function deploy(string $id, string $base, array $deployment): bool
    {
        $repository = $deployment['repository'];
        $revision = $this->git->resolve($repository, $deployment['branch']);
        $identity = hash('sha256', $repository . "\n" . $revision);
        $current = $this->git->current($base);
        $previous = $current === null ? null : $this->git->head($current);
        if ($previous === $revision && $this->matchesDeployment($base, $identity)) {
            return false;
        }

        $directory = $current ?? $base . '/release-' . bin2hex(random_bytes(8));
        $checkedOut = false;
        try {
            $this->git->fetch($directory, $repository, $revision, $current === null);
            $this->git->checkout($directory, $revision);
            $checkedOut = true;
            $manifest = $this->validateManifest($directory, $id);
            $this->installRealtimeDependenciesIfNeeded($directory, $manifest, $previous);
            $this->writeDeploymentMarker($directory, $identity);
            if ($current === null) {
                $this->activate($base, $directory);
            }

            return true;
        } catch (Throwable $error) {
            if ($previous !== null && $checkedOut) {
                $this->git->checkout($directory, $previous);
            } elseif ($current === null && is_dir($directory)) {
                $this->removeDirectory($directory);
            }
            throw $error;
        }
    }

    private function matchesDeployment(string $base, string $identity): bool
    {
        return trim((string) file_get_contents($base . '/current/.stu-deployment')) === $identity;
    }

    private function activate(string $base, string $directory): void
    {
        if (!symlink(basename($directory), $base . '/current')) {
            throw new RuntimeException('Cannot activate module checkout');
        }
    }

    private function validateManifest(string $directory, string $id): array
    {
        $path = $directory . '/module.php';
        if (!is_file($path) || is_link($path)) {
            throw new RuntimeException('Downloaded repository is not an extracted module');
        }

        $manifest = ExtensionManifestLoader::load($path);
        if (!is_array($manifest) || ($manifest['id'] ?? null) !== $id || ($manifest['apiVersion'] ?? null) !== ExtensionRegistry::API_VERSION) {
            throw new RuntimeException('Downloaded module has an incompatible manifest');
        }

        return $manifest;
    }

    private function installRealtimeDependenciesIfNeeded(string $directory, array $manifest, ?string $previous): void
    {
        if (!isset($manifest['realtime']['entry'])) {
            return;
        }

        $entry = realpath($directory . '/' . $manifest['realtime']['entry']);
        if ($entry === false || !str_starts_with($entry, $directory . '/')) {
            throw new RuntimeException('Invalid module realtime entry');
        }
        $server = dirname($entry);
        if (!is_file($server . '/package-lock.json')) {
            return;
        }
        if ($previous !== null && is_dir($server . '/node_modules')
            && ($this->run)(['git', 'diff', '--name-only', $previous, 'HEAD', '--', 'package.json', 'package-lock.json', '.npmrc'], $server) === '') {
            return;
        }

        $this->installPackages($server);
    }

    private function installPackages(string $server): void
    {
        $modules = $server . '/node_modules';
        $backup = $server . '/.node_modules-' . bin2hex(random_bytes(8));
        if (is_link($modules) || (is_dir($modules) && !rename($modules, $backup))) {
            throw new RuntimeException('Cannot preserve existing module dependencies');
        }
        try {
            ($this->run)(['npm', 'ci', '--omit=dev', '--ignore-scripts', '--no-audit', '--no-fund'], $server);
        } catch (Throwable $error) {
            if (is_dir($modules)) {
                $this->removeDirectory($modules);
            }
            if (is_dir($backup)) {
                rename($backup, $modules);
            }
            throw $error;
        }
        if (is_dir($backup)) {
            $this->removeDirectory($backup);
        }
    }

    private function writeDeploymentMarker(string $directory, string $identity): void
    {
        $marker = $directory . '/.stu-deployment';
        $temp = $marker . '-' . bin2hex(random_bytes(8));
        try {
            if (file_put_contents($temp, $identity . "\n") !== strlen($identity) + 1 || !rename($temp, $marker)) {
                throw new RuntimeException('Cannot save module revision');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }

    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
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
