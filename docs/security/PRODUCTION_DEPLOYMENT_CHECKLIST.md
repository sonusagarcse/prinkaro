# PrintKaro — Production Security Deployment Checklist

---

## 1. Pre-Deployment Backup
1. Take a full snapshot backup of the MySQL 8 production database (`mysqldump --single-transaction`).
2. Back up `.env` and `storage/app/private/`.

## 2. Environment Variables (`.env`)
Generate a dedicated ECDSA P-256 signing keypair for production (or let `LicenseCryptoService` initialize into `storage/app/private/license-keys/` with `0600` permissions) and set:
```env
LICENSE_SIGNING_KEY_ID=pk-ecdsa-v1
LICENSE_SIGNING_PRIVATE_KEY="base64:<BASE64_OF_PEM_PRIVATE_KEY>"
LICENSE_SIGNING_PUBLIC_KEY="base64:<BASE64_OF_PEM_PUBLIC_KEY>"

LICENSE_TOKEN_PEPPER="<64_HEX_RANDOM_PEPPER>"
LICENSE_ENCRYPTION_KEY="base64:<32_BYTE_BASE64_KEY>"

LICENSE_CHALLENGE_TTL=120
DEVICE_TOKEN_TTL_DAYS=90
LICENSE_CERT_TTL_DAYS=30
LICENSE_OFFLINE_GRACE_HOURS=48
LICENSE_REQUIRE_HTTPS_API=true
MIN_SUPPORTED_AGENT_VERSION=1.0.0
```
Never commit private keys or `.env` into version control.

## 3. Database Migration Steps
Inspect pending migrations first:
```bash
php artisan migrate:status
```
Run additive hardening migration during maintenance window:
```bash
php artisan migrate --force
php artisan optimize:clear
```

## 4. Scheduler / Cron Verification
Ensure Laravel Scheduler runs every minute (`* * * * * php artisan schedule:run`), executing:
- `printkaro:cleanup-documents` (hourly)
- `printkaro:recover-stale-jobs` (every 5 minutes)
- `printkaro:sync-agent-release` (hourly)
- `licenses:security-maintenance` (every 10 minutes — expires overdue transfer tokens, reclaims stale storage reservations, prunes old challenges)

## 5. Windows Print Agent Build, Signing & Rollout
1. From clean Windows build environment:
   ```powershell
   python -m pip install -r python-agent/requirements.txt
   python -m pytest python-agent/tests -v
   python python-agent/build.py
   ```
2. **Code Sign** `python-agent/dist/PrintKaro-Agent.exe` with Authenticode EV/OV certificate (`signtool sign /fd SHA256 /tr http://timestamp.digicert.com /td SHA256 ...`) before compiling `python-agent/installer.iss` (`PrintKaro-Agent-Setup.exe`).
3. Publish release to GitHub Releases or upload `PrintKaro-Agent.exe` and trigger **Admin -> Settings -> Sync Agent Release** so `/api/v1/agent/version` publishes a fresh signed manifest with verified SHA-256.

## 6. Post-Deployment Verification & Rollback
- Verify `GET /api/v1/license/public-keys` returns only public keys (no `PRIVATE KEY`).
- Verify `GET /api/v1/agent/version` returns `manifest.signature`.
- Verify HTTPS redirect / TLS enforcement (`LICENSE_REQUIRE_HTTPS_API=true`).
- **Rollback:** All new tables/columns added by `2026_12_03_700001_add_enterprise_security_hardening_tables` are strictly additive. Should rollback be required, restore the pre-deployment binary tag and optionally run `php artisan migrate:rollback --step=1` (after confirming zero dependency).
