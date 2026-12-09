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
     * Check GitHub Releases API for the latest EazyPrynt-Agent.exe and sync it to local server storage.
     *
     * @return array{updated: bool, version: string, message: string}
     */
    public function syncFromGitHub(bool $force = false, ?string $customDestPath = null): array
    {
        $repo = trim((string) SystemSetting::getValue('github_agent_repo', 'sonusagarcse/prinkaro'));
        if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo)) {
            throw new RuntimeException('Invalid GitHub repository format. Expected owner/repo.');
        }

        return Cache::lock('agent_release_sync_' . md5($customDestPath ?: 'default'), 60)->block(10, function () use ($repo, $force, $customDestPath): array {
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

            if (!$force && file_exists($destPath) && version_compare($tag, $current, '<=')) {
                return [
                    'updated' => false,
                    'version' => $current,
                    'message' => "Server already has latest version v{$current}.",
                ];
            }

            $assets = $release['assets'] ?? [];
            $exeAsset = null;
            foreach ($assets as $asset) {
                $name = strtolower((string) ($asset['name'] ?? ''));
                if (str_ends_with($name, '.exe')) {
                    $exeAsset = $asset;
                    break;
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
            SystemSetting::setValue('agent_latest_version', $tag, 'agent', false);
            SystemSetting::setValue('agent_last_synced_at', now()->toIso8601String(), 'agent', false);

            AuditLog::record('admin.agent_release_synced', auth()->user(), null, ['version' => $current], [
                'version' => $tag,
                'repo' => $repo,
                'size_bytes' => filesize($destPath),
            ]);

            return [
                'updated' => true,
                'version' => $tag,
                'message' => "Synced EazyPrynt-Agent.exe v{$tag} to server.",
            ];
        });
    }
}
