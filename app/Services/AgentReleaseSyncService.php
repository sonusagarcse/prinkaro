<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class AgentReleaseSyncService
{
    private const ALLOWED_DOWNLOAD_HOSTS = [
        'github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
    ];

    /**
     * Resolve the local Windows agent executable path (prefers EazyPrynt-Agent.exe, falls back to legacy PrintKaro-Agent.exe).
     */
    public static function resolveBinaryPath(): string
    {
        $primary = base_path('python-agent/dist/EazyPrynt-Agent.exe');
        if (file_exists($primary)) {
            return $primary;
        }
        $legacy = base_path('python-agent/dist/PrintKaro-Agent.exe');
        return file_exists($legacy) ? $legacy : $primary;
    }

    /**
     * Resolve the local PyInstaller --onedir bundle directory used for changed-files delta updates.
     */
    public static function resolveOnedirDir(): string
    {
        return base_path('python-agent/dist/EazyPrynt-Agent');
    }

    /**
     * Resolve the onedir delta manifest JSON path if present.
     */
    public static function resolveOnedirManifestPath(): string
    {
        return self::resolveOnedirDir() . DIRECTORY_SEPARATOR . 'onedir-manifest.json';
    }

    /**
     * Load and validate the onedir manifest JSON from disk. Returns null if not uploaded yet.
     *
     * @return array{version: string, total_files: int, total_bytes: int, files: array<int, array{path: string, size: int, sha256: string}>, sha256: string, raw_path: string}|null
     */
    public static function loadOnedirManifest(): ?array
    {
        $manifestPath = self::resolveOnedirManifestPath();
        if (!is_file($manifestPath)) {
            return null;
        }

        $raw = @file_get_contents($manifestPath);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['version']) || !isset($decoded['files']) || !is_array($decoded['files'])) {
            return null;
        }

        return [
            'version' => ltrim((string) $decoded['version'], 'vV'),
            'total_files' => (int) ($decoded['total_files'] ?? count($decoded['files'])),
            'total_bytes' => (int) ($decoded['total_bytes'] ?? 0),
            'files' => $decoded['files'],
            'sha256' => hash('sha256', $raw),
            'raw_path' => $manifestPath,
        ];
    }

    /**
     * Check GitHub Releases API for the latest EazyPrynt-Agent.exe and sync it to local server storage.
     *
     * @return array{updated: bool, version: string, message: string}
     */
    public function syncFromGitHub(bool $force = false, ?string $customDestPath = null, ?string $customOnedirDir = null): array
    {
        $repo = trim((string) SystemSetting::getValue('github_agent_repo', 'sonusagarcse/prinkaro'));
        if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo)) {
            throw new RuntimeException('Invalid GitHub repository format. Expected owner/repo.');
        }

        return Cache::lock('agent_release_sync_' . md5($customDestPath ?: 'default'), 60)->block(10, function () use ($repo, $force, $customDestPath, $customOnedirDir): array {
            $resp = Http::timeout(15)
                ->withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'PrintKaro-Server-Updater',
                ])
                ->get("https://api.github.com/repos/{$repo}/releases/latest");

            if (!$resp->successful()) {
                throw new RuntimeException("GitHub Releases API returned HTTP {$resp->status()}.");
            }

            $release = $resp->json();
            $tag = ltrim((string) ($release['tag_name'] ?? ''), 'vV');
            if ($tag === '') {
                throw new RuntimeException('Latest GitHub release is missing tag_name.');
            }

            $current = (string) SystemSetting::getValue('agent_latest_version', '1.0.0');
            $destPath = $customDestPath ?? base_path('python-agent/dist/EazyPrynt-Agent.exe');
            $onedirTarget = $customOnedirDir ?? self::resolveOnedirDir();

            if (!$force && file_exists($destPath) && version_compare($tag, $current, '<=')) {
                return [
                    'updated' => false,
                    'version' => $current,
                    'delta_synced' => false,
                    'message' => "Server already has latest version v{$current}.",
                ];
            }

            $assets = $release['assets'] ?? [];
            $exeAsset = null;
            $onedirZipAsset = null;
            foreach ($assets as $asset) {
                $name = strtolower((string) ($asset['name'] ?? ''));
                if ($exeAsset === null && str_ends_with($name, '.exe')) {
                    $exeAsset = $asset;
                } elseif ($onedirZipAsset === null && str_ends_with($name, '.zip') && str_contains($name, 'onedir')) {
                    $onedirZipAsset = $asset;
                }
            }

            $downloadUrl = (string) ($exeAsset['browser_download_url'] ?? '');
            $parsedUrl = parse_url($downloadUrl);
            $host = strtolower((string) ($parsedUrl['host'] ?? ''));
            if (
                !$exeAsset
                || $downloadUrl === ''
                || strtolower((string) ($parsedUrl['scheme'] ?? '')) !== 'https'
                || !in_array($host, self::ALLOWED_DOWNLOAD_HOSTS, true)
            ) {
                throw new RuntimeException("No valid GitHub HTTPS .exe asset found in release v{$tag}.");
            }

            $dir = dirname($destPath);
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException("Unable to create directory: {$dir}");
            }

            $tmpPath = $destPath . '.' . Str::random(8) . '.tmp';
            $dl = Http::timeout(180)
                ->withOptions(['sink' => $tmpPath, 'allow_redirects' => ['max' => 3, 'protocols' => ['https']]])
                ->withHeaders(['User-Agent' => 'PrintKaro-Server-Updater'])
                ->get($downloadUrl);

            if (!$dl->successful() || !file_exists($tmpPath) || filesize($tmpPath) < 1024) {
                @unlink($tmpPath);
                throw new RuntimeException("Failed to download .exe asset from GitHub release v{$tag}.");
            }

            rename($tmpPath, $destPath);

            $deltaSynced = false;
            if ($onedirZipAsset !== null) {
                $zipUrl = (string) ($onedirZipAsset['browser_download_url'] ?? '');
                $zipParsed = parse_url($zipUrl);
                $zipHost = strtolower((string) ($zipParsed['host'] ?? ''));
                if (
                    $zipUrl !== ''
                    && strtolower((string) ($zipParsed['scheme'] ?? '')) === 'https'
                    && in_array($zipHost, self::ALLOWED_DOWNLOAD_HOSTS, true)
                ) {
                    $deltaSynced = $this->downloadAndExtractOnedirZip($zipUrl, $onedirTarget);
                }
            }

            SystemSetting::setValue('agent_latest_version', $tag, 'agent', false);
            SystemSetting::setValue('agent_last_synced_at', now()->toIso8601String(), 'agent', false);

            AuditLog::record('admin.agent_release_synced', auth()->user(), null, ['version' => $current], [
                'version' => $tag,
                'repo' => $repo,
                'size_bytes' => filesize($destPath),
                'delta_synced' => $deltaSynced,
            ]);

            $deltaNote = $deltaSynced ? ' + delta onedir bundle extracted.' : '.';
            return [
                'updated' => true,
                'version' => $tag,
                'delta_synced' => $deltaSynced,
                'message' => "Synced EazyPrynt-Agent v{$tag} to server{$deltaNote}",
            ];
        });
    }

    /**
     * Download a release *-onedir.zip bundle and safely extract it into the delta bundle folder.
     */
    private function downloadAndExtractOnedirZip(string $zipUrl, string $targetDir): bool
    {
        if (!class_exists(\ZipArchive::class)) {
            return false;
        }

        $parent = dirname($targetDir);
        if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
            return false;
        }

        $suffix = Str::random(8);
        $tmpZip = $parent . DIRECTORY_SEPARATOR . ".onedir-{$suffix}.zip.tmp";
        $stageDir = $parent . DIRECTORY_SEPARATOR . ".onedir-stage-{$suffix}";
        $backupDir = $parent . DIRECTORY_SEPARATOR . ".onedir-old-{$suffix}";

        try {
            $dl = Http::timeout(240)
                ->withOptions(['sink' => $tmpZip, 'allow_redirects' => ['max' => 3, 'protocols' => ['https']]])
                ->withHeaders(['User-Agent' => 'PrintKaro-Server-Updater'])
                ->get($zipUrl);

            if (!$dl->successful() || !is_file($tmpZip) || filesize($tmpZip) < 128) {
                return false;
            }

            $zip = new \ZipArchive();
            if ($zip->open($tmpZip) !== true) {
                return false;
            }

            if (!mkdir($stageDir, 0755, true) && !is_dir($stageDir)) {
                $zip->close();
                return false;
            }

            $stageReal = realpath($stageDir);
            if ($stageReal === false) {
                $zip->close();
                return false;
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (
                    $entryName === ''
                    || str_starts_with($entryName, '/')
                    || str_contains($entryName, '..')
                    || str_contains($entryName, ':')
                    || str_contains($entryName, "\0")
                ) {
                    $zip->close();
                    $this->removeDirectoryRecursive($stageDir);
                    return false;
                }
                if (str_ends_with($entryName, '/')) {
                    $dirPath = $stageReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, rtrim($entryName, '/'));
                    if (!is_dir($dirPath)) {
                        @mkdir($dirPath, 0755, true);
                    }
                    continue;
                }

                $destFile = $stageReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $entryName);
                $destParent = dirname($destFile);
                if (!is_dir($destParent) && !mkdir($destParent, 0755, true) && !is_dir($destParent)) {
                    $zip->close();
                    $this->removeDirectoryRecursive($stageDir);
                    return false;
                }

                $stream = $zip->getStream($zip->getNameIndex($i));
                if ($stream === false) {
                    $zip->close();
                    $this->removeDirectoryRecursive($stageDir);
                    return false;
                }
                $out = @fopen($destFile, 'wb');
                if ($out === false) {
                    fclose($stream);
                    $zip->close();
                    $this->removeDirectoryRecursive($stageDir);
                    return false;
                }
                stream_copy_to_stream($stream, $out);
                fclose($out);
                fclose($stream);
            }
            $zip->close();

            // Only swap live delta dir if extracted bundle contains a valid onedir-manifest.json
            $manifestFile = $stageReal . DIRECTORY_SEPARATOR . 'onedir-manifest.json';
            if (!is_file($manifestFile)) {
                $this->removeDirectoryRecursive($stageDir);
                return false;
            }
            $decoded = json_decode((string) file_get_contents($manifestFile), true);
            if (!is_array($decoded) || empty($decoded['version']) || empty($decoded['files']) || !is_array($decoded['files'])) {
                $this->removeDirectoryRecursive($stageDir);
                return false;
            }

            if (is_dir($targetDir)) {
                @rename($targetDir, $backupDir);
            }
            if (!@rename($stageDir, $targetDir)) {
                if (is_dir($backupDir)) {
                    @rename($backupDir, $targetDir);
                }
                $this->removeDirectoryRecursive($stageDir);
                return false;
            }
            if (is_dir($backupDir)) {
                $this->removeDirectoryRecursive($backupDir);
            }

            return true;
        } catch (\Throwable) {
            $this->removeDirectoryRecursive($stageDir);
            return false;
        } finally {
            @unlink($tmpZip);
        }
    }

    private function removeDirectoryRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
