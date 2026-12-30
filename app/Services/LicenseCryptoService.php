<?php

namespace App\Services;

use App\Models\DeviceChallenge;
use App\Models\License;
use App\Models\LicenseDevice;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LicenseCryptoService
{
    private const DEFAULT_WIN_OPENSSL_CNF = 'C:/xampp/php/extras/ssl/openssl.cnf';

    private ?string $cachedPrivatePem = null;

    private ?string $cachedPublicPem = null;

    public function activeSigningKeyId(): string
    {
        return (string) config('license.signing_key_id', 'pk-ecdsa-v1');
    }

    /**
     * Resolve or auto-generate the server-side ECDSA P-256 signing keypair stored outside Git & public webroot.
     */
    protected function ensureServerKeypairLoaded(): void
    {
        if ($this->cachedPrivatePem !== null && $this->cachedPublicPem !== null) {
            return;
        }

        $envPriv = $this->decodeConfiguredPem((string) config('license.signing_private_key', ''));
        $envPubs = $this->configuredPublicKeys();
        $activeKeyId = $this->activeSigningKeyId();

        if ($envPriv !== '' && !empty($envPubs[$activeKeyId])) {
            $this->cachedPrivatePem = $envPriv;
            $this->cachedPublicPem = $envPubs[$activeKeyId];
            return;
        }

        $dir = (string) config('license.key_storage_dir', storage_path('app/private/license-keys'));
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create license key directory: {$dir}");
        }

        $privPath = $dir . DIRECTORY_SEPARATOR . $activeKeyId . '.private.pem';
        $pubPath = $dir . DIRECTORY_SEPARATOR . $activeKeyId . '.public.pem';

        if (!file_exists($privPath) || !file_exists($pubPath)) {
            $opts = [
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => 'prime256v1',
            ];
            $cnf = $this->resolveOpenSslConfigPath();
            if ($cnf !== null) {
                $opts['config'] = $cnf;
            }

            $pkey = openssl_pkey_new($opts);
            if ($pkey === false) {
                throw new RuntimeException('Failed to generate ECDSA P-256 server signing keypair: ' . openssl_error_string());
            }

            $privPem = '';
            $exportOpts = $cnf !== null ? ['config' => $cnf] : [];
            if (!openssl_pkey_export($pkey, $privPem, null, $exportOpts)) {
                throw new RuntimeException('Failed to export ECDSA server private key: ' . openssl_error_string());
            }

            $details = openssl_pkey_get_details($pkey);
            $pubPem = (string) ($details['key'] ?? '');
            if ($pubPem === '') {
                throw new RuntimeException('Failed to extract ECDSA server public key.');
            }

            file_put_contents($privPath, $privPem);
            @chmod($privPath, 0600);
            file_put_contents($pubPath, $pubPem);
            @chmod($pubPath, 0644);
        }

        $this->cachedPrivatePem = (string) file_get_contents($privPath);
        $this->cachedPublicPem = (string) file_get_contents($pubPath);
    }

    protected function resolveOpenSslConfigPath(): ?string
    {
        $env = getenv('OPENSSL_CONF');
        if ($env && file_exists($env)) {
            return $env;
        }
        if (DIRECTORY_SEPARATOR === '\\' && file_exists(self::DEFAULT_WIN_OPENSSL_CNF)) {
            return self::DEFAULT_WIN_OPENSSL_CNF;
        }
        return null;
    }

    private function decodeConfiguredPem(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }
        if (str_contains($trimmed, 'BEGIN ')) {
            return str_replace('\n', "\n", $trimmed);
        }
        $decoded = base64_decode($trimmed, true);
        if ($decoded !== false && str_contains($decoded, 'BEGIN ')) {
            return $decoded;
        }
        return $trimmed;
    }

    /**
     * @return array<string, string>
     */
    public function configuredPublicKeys(): array
    {
        $keys = [];
        foreach ((array) config('license.signing_public_keys', []) as $id => $pem) {
            $decoded = $this->decodeConfiguredPem((string) $pem);
            if ($decoded !== '') {
                $keys[(string) $id] = $decoded;
            }
        }

        $dir = (string) config('license.key_storage_dir', storage_path('app/private/license-keys'));
        if (is_dir($dir)) {
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.public.pem') ?: [] as $file) {
                $id = str_replace('.public.pem', '', basename($file));
                if (!isset($keys[$id])) {
                    $keys[$id] = (string) file_get_contents($file);
                }
            }
        }

        return $keys;
    }

    /**
     * Public-only key registry safe to distribute to desktop agents for signature verification.
     *
     * @return array<string, string>
     */
    public function publicVerificationKeys(): array
    {
        $this->ensureServerKeypairLoaded();
        $keys = $this->configuredPublicKeys();
        $keys[$this->activeSigningKeyId()] = $this->cachedPublicPem;

        return $keys;
    }

    public function canonicalJson(array $payload): string
    {
        $normalized = $this->ksortRecursive($payload);
        return json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function ksortRecursive(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $isAssoc = array_keys($value) !== range(0, count($value) - 1);
        if ($isAssoc) {
            ksort($value);
        }
        foreach ($value as $k => $v) {
            $value[$k] = $this->ksortRecursive($v);
        }
        return $value;
    }

    public function signCanonical(array $payload): string
    {
        $this->ensureServerKeypairLoaded();
        $privKey = openssl_pkey_get_private((string) $this->cachedPrivatePem);
        if ($privKey === false) {
            throw new RuntimeException('Unable to load server ECDSA private key.');
        }

        $canonical = $this->canonicalJson($payload);
        $rawSig = '';
        if (!openssl_sign($canonical, $rawSig, $privKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('ECDSA payload signing failed: ' . openssl_error_string());
        }

        return base64_encode($rawSig);
    }

    public function verifyCanonicalSignature(array $payload, string $signatureB64, ?string $keyId = null): bool
    {
        $keys = $this->publicVerificationKeys();
        $targetKeyId = $keyId ?: (string) ($payload['signing_key_id'] ?? $this->activeSigningKeyId());

        if (!isset($keys[$targetKeyId])) {
            return false;
        }

        $pubKey = openssl_pkey_get_public($keys[$targetKeyId]);
        $sig = base64_decode($signatureB64, true);
        if ($pubKey === false || $sig === false || $sig === '') {
            return false;
        }

        $copy = $payload;
        unset($copy['signature']);
        $canonical = $this->canonicalJson($copy);

        return openssl_verify($canonical, $sig, $pubKey, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Validate and normalize an incoming device PEM EC/RSA public key; returns null if blank, throws on invalid PEM.
     *
     * @return array{pem: ?string, fingerprint: ?string, is_asymmetric: bool}
     */
    public function inspectDevicePublicKey(?string $rawPublicKey): array
    {
        $trimmed = trim((string) $rawPublicKey);
        if ($trimmed === '') {
            return ['pem' => null, 'fingerprint' => null, 'is_asymmetric' => false];
        }

        if (!str_contains($trimmed, 'BEGIN PUBLIC KEY')) {
            // Backward-compatible non-PEM placeholder strings from legacy clients/tests
            return [
                'pem' => $trimmed,
                'fingerprint' => hash('sha256', $trimmed),
                'is_asymmetric' => false,
            ];
        }

        $pub = openssl_pkey_get_public($trimmed);
        if ($pub === false) {
            throw ValidationException::withMessages([
                'device_public_key' => 'Invalid PEM public key supplied for device.',
            ]);
        }

        $details = openssl_pkey_get_details($pub);
        $canonicalPem = trim((string) ($details['key'] ?? $trimmed));

        return [
            'pem' => $canonicalPem,
            'fingerprint' => hash('sha256', $canonicalPem),
            'is_asymmetric' => true,
        ];
    }

    /**
     * Issue an asymmetric ECDSA P-256 signed v2 device license certificate (stored & returned).
     *
     * @return array{certificate: array<string, mixed>, signature: string, signing_key_id: string, certificate_id: string, issued_at: \Illuminate\Support\Carbon, expires_at: \Illuminate\Support\Carbon}
     */
    public function issueSignedCertificate(License $license, LicenseDevice $device): array
    {
        $issuedAt = now()->utc();
        $certMax = $issuedAt->copy()->addDays((int) config('license.certificate_ttl_days', 30));
        $certExpiresAt = ($license->expires_at && $license->expires_at->lt($certMax))
            ? $license->expires_at->copy()->utc()
            : $certMax;

        $certificateId = 'CERT-' . strtoupper(bin2hex(random_bytes(8)));
        $keyId = $this->activeSigningKeyId();
        $fingerprint = $device->public_key_fingerprint
            ?: ($device->public_key ? hash('sha256', trim((string) $device->public_key)) : hash('sha256', 'UNBOUND:' . $device->device_uid));

        $payload = [
            'certificate_id' => $certificateId,
            'license_id' => $license->id,
            'license_code' => $license->license_code,
            'shop_id' => $license->shop_id,
            'device_id' => $device->id,
            'device_uid' => $device->device_uid,
            'device_public_key_fingerprint' => $fingerprint,
            'plan_id' => $license->plan_id,
            'plan_version' => (int) ($license->plan_version ?? 1),
            'issued_at' => $issuedAt->toIso8601String(),
            'expires_at' => $license->expires_at?->copy()->utc()->toIso8601String(),
            'certificate_expires_at' => $certExpiresAt->toIso8601String(),
            'license_status' => $license->status,
            'certificate_version' => 2,
            'signing_key_id' => $keyId,
        ];

        $signature = $this->signCanonical($payload);
        $signedEnvelope = array_merge($payload, ['signature' => $signature]);

        $device->forceFill([
            'public_key_fingerprint' => $fingerprint,
            'certificate_id' => $certificateId,
            'certificate_version' => 2,
            'signing_key_id' => $keyId,
            'certificate_issued_at' => $issuedAt,
            'certificate_expires_at' => $certExpiresAt,
            'certificate_payload' => $signedEnvelope,
            'certificate_signature' => $signature,
        ])->save();

        return [
            'certificate' => $signedEnvelope,
            'signature' => $signature,
            'signing_key_id' => $keyId,
            'certificate_id' => $certificateId,
            'issued_at' => $issuedAt,
            'expires_at' => $certExpiresAt,
        ];
    }

    /**
     * Issue a server-signed offline authorization lease bounded strictly by min(grace, license expiry).
     *
     * @return array<string, mixed>
     */
    public function issueOfflineLease(License $license, LicenseDevice $device): array
    {
        $now = now()->utc();
        $graceHours = max(1, (int) ($license->offline_grace_hours ?: config('license.default_offline_grace_hours', 48)));
        $graceCap = $now->copy()->addHours($graceHours);
        $expiresAt = ($license->expires_at && $license->expires_at->lt($graceCap))
            ? $license->expires_at->copy()->utc()
            : $graceCap;

        $payload = [
            'lease_id' => 'LEASE-' . strtoupper(bin2hex(random_bytes(8))),
            'license_id' => $license->id,
            'license_code' => $license->license_code,
            'shop_id' => $license->shop_id,
            'device_id' => $device->id,
            'device_uid' => $device->device_uid,
            'issued_at' => $now->toIso8601String(),
            'server_time' => $now->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
            'license_expires_at' => $license->expires_at?->copy()->utc()->toIso8601String(),
            'offline_grace_hours' => $graceHours,
            'signing_key_id' => $this->activeSigningKeyId(),
        ];

        $payload['signature'] = $this->signCanonical($payload);

        return $payload;
    }

    /**
     * Sign the agent auto-update manifest so the Windows updater cannot trust unauthenticated or modified URLs/hashes.
     *
     * @return array<string, mixed>
     */
    public function signUpdateManifest(string $version, string $downloadUrl, ?string $sha256, string $minSupportedVersion = '1.0.0'): array
    {
        $payload = [
            'version' => $version,
            'download_url' => $downloadUrl,
            'sha256' => $sha256,
            'min_supported_version' => $minSupportedVersion,
            'issued_at' => now()->utc()->toIso8601String(),
            'signing_key_id' => $this->activeSigningKeyId(),
        ];

        $payload['signature'] = $this->signCanonical($payload);

        return $payload;
    }

    /**
     * Sign the compact onedir delta manifest envelope so --onedir agents only download changed files.
     *
     * @return array<string, mixed>
     */
    public function signDeltaManifest(
        string $version,
        string $manifestUrl,
        string $manifestSha256,
        string $fileBaseUrl,
        int $totalFiles,
        int $totalBytes,
        string $minSupportedVersion = '1.0.0'
    ): array {
        $payload = [
            'version' => $version,
            'manifest_url' => $manifestUrl,
            'manifest_sha256' => $manifestSha256,
            'file_base_url' => $fileBaseUrl,
            'total_files' => $totalFiles,
            'total_bytes' => $totalBytes,
            'min_supported_version' => $minSupportedVersion,
            'issued_at' => now()->utc()->toIso8601String(),
            'signing_key_id' => $this->activeSigningKeyId(),
        ];

        $payload['signature'] = $this->signCanonical($payload);

        return $payload;
    }

    /**
     * Generate a single-use cryptographic challenge bound to a device & action.
     *
     * @return array{challenge_id: string, challenge: string, expires_at: string}
     */
    public function createDeviceChallenge(string $deviceUid, string $action, ?int $licenseDeviceId = null, ?string $ipAddress = null): array
    {
        $ttl = max(30, (int) config('license.challenge_ttl_seconds', 120));
        $challengeId = 'CHL-' . strtoupper(bin2hex(random_bytes(8)));
        $rawChallenge = bin2hex(random_bytes(32));
        $expiresAt = now()->addSeconds($ttl);

        DeviceChallenge::create([
            'challenge_id' => $challengeId,
            'challenge_hash' => hash('sha256', $rawChallenge),
            'device_uid' => $deviceUid,
            'license_device_id' => $licenseDeviceId,
            'action' => $action,
            'ip_address' => $ipAddress,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);

        return [
            'challenge_id' => $challengeId,
            'challenge' => $rawChallenge,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * Consume a single-use challenge and verify the device's asymmetric ECDSA P-256 signature.
     */
    public function verifyAndConsumeDeviceChallenge(
        LicenseDevice $device,
        string $challengeId,
        string $signatureB64,
        ?string $expectedAction = null
    ): void {
        if (empty($device->public_key) || !str_contains((string) $device->public_key, 'BEGIN PUBLIC KEY')) {
            throw ValidationException::withMessages([
                'device_public_key' => 'Device does not have an asymmetric public key registered.',
            ]);
        }

        $challenge = DeviceChallenge::where('challenge_id', $challengeId)->first();
        if (!$challenge) {
            throw ValidationException::withMessages(['challenge' => 'Invalid device challenge.']);
        }

        if ($challenge->device_uid !== $device->device_uid) {
            throw ValidationException::withMessages(['challenge' => 'Challenge does not belong to this device.']);
        }

        if ($expectedAction !== null && $challenge->action !== $expectedAction) {
            throw ValidationException::withMessages(['challenge' => 'Challenge action mismatch.']);
        }

        if ($challenge->consumed_at !== null) {
            throw ValidationException::withMessages(['challenge' => 'Challenge has already been consumed.']);
        }

        if ($challenge->expires_at->isPast()) {
            throw ValidationException::withMessages(['challenge' => 'Challenge has expired.']);
        }

        // Atomic single-use consumption before/alongside verification prevents race replay
        $updated = DeviceChallenge::where('id', $challenge->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        if ($updated !== 1) {
            throw ValidationException::withMessages(['challenge' => 'Challenge replay detected.']);
        }

        $pubKey = openssl_pkey_get_public((string) $device->public_key);
        $rawSig = base64_decode($signatureB64, true);
        if ($pubKey === false || $rawSig === false || $rawSig === '') {
            throw ValidationException::withMessages(['signature' => 'Malformed device signature.']);
        }

        // Agent signs "<challenge_id>|<challenge_hash>|<device_uid>|<action>" using SHA-256
        $message = "{$challenge->challenge_id}|{$challenge->challenge_hash}|{$device->device_uid}|{$challenge->action}";
        $ok = openssl_verify($message, $rawSig, $pubKey, OPENSSL_ALGO_SHA256) === 1;

        if (!$ok) {
            throw ValidationException::withMessages(['signature' => 'Invalid device cryptographic signature.']);
        }
    }

    public function hashSecretWithPepper(string $secret): string
    {
        $pepper = (string) (config('license.pepper') ?: config('app.key'));
        return hash_hmac('sha256', $secret, $pepper);
    }

    public function encryptActivationKey(string $plainKey): string
    {
        $normalized = strtoupper($plainKey);
        $customKey = (string) config('license.encryption_key', '');
        if ($customKey !== '') {
            return 'v2:' . $this->makeDedicatedEncrypter($customKey)->encryptString($normalized);
        }

        return Crypt::encryptString($normalized);
    }

    public function decryptActivationKey(?string $cipher): ?string
    {
        if (empty($cipher)) {
            return null;
        }

        try {
            if (str_starts_with($cipher, 'v2:')) {
                $customKey = (string) config('license.encryption_key', '');
                if ($customKey === '') {
                    return null;
                }
                return $this->makeDedicatedEncrypter($customKey)->decryptString(substr($cipher, 3));
            }

            return Crypt::decryptString($cipher);
        } catch (\Throwable) {
            return null;
        }
    }

    private function makeDedicatedEncrypter(string $configuredKey): Encrypter
    {
        $raw = str_starts_with($configuredKey, 'base64:')
            ? base64_decode(substr($configuredKey, 7), true)
            : $configuredKey;

        $keyBytes = hash('sha256', (string) $raw, true);
        return new Encrypter($keyBytes, 'AES-256-CBC');
    }
}
