<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AgentReleaseSyncService
{
    /**
     * Check GitHub Releases API for the latest PrintKaro-Agent.exe and sync it to local server storage.
     *
     * @return array{updated: bool, version: string, message: string}
     */
    public function syncFromGitHub(bool $force = false, ?string $customDestPath = null): array
    {
        $repo = trim((string) SystemSetting::getValue('github_agent_repo', 'sonusagarcse/prinkaro'));
        if ($repo === '' || !str_contains($repo, '/')) {
            throw new RuntimeException('Invalid GitHub repository format. Expected owner/repo.');
        }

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
        $destPath = $customDestPath ?? base_path('python-agent/dist/PrintKaro-Agent.exe');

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

        if (!$exeAsset || empty($exeAsset['browser_download_url'])) {
            throw new RuntimeException("No .exe asset found in GitHub release v{$tag}.");
        }

        $dir = dirname($destPath);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create directory: {$dir}");
        }

        $tmpPath = $destPath . '.tmp';
        $dl = Http::timeout(180)
            ->withOptions(['sink' => $tmpPath, 'allow_redirects' => true])
            ->withHeaders(['User-Agent' => 'PrintKaro-Server-Updater'])
            ->get($exeAsset['browser_download_url']);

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
            'message' => "Synced PrintKaro-Agent.exe v{$tag} to server.",
        ];
    }
}
