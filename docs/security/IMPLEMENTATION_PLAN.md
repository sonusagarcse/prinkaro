# PrintKaro — Security Hardening Implementation Plan

**Execution Strategy:** Incremental, backward-compatible hardening preserving all 50 existing PHPUnit tests and 21 pytest tests while closing every Critical and High vulnerability cleanly.

---

## Phase 2 — Cryptography, Device Identity, Challenge-Response & Concurrency (Critical/High)
1. **Asymmetric Server Certificate & Offline Lease Authority (`app/Services/LicenseCryptoService.php`)**
   - Use ECDSA P-256 (`prime256v1` / SHA-256 via `ext-openssl`, works across PHP 8.2 XAMPP & Linux without external extensions) with server-only private key(s), `signing_key_id` rotation registry, public key distribution endpoint/config, and canonical sorted-JSON serialization (`JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`).
   - Issue **v2 Signed License Certificates** (on BOTH `/license/activate` and `/license/transfer-activate`, plus `/license/verify`) containing all 14 required fields (`certificate_id`, `license_id`, `license_code`, `shop_id`, `device_id`, `device_uid`, `device_public_key_fingerprint`, `plan_id`, `plan_version`, `issued_at`, `expires_at`, `certificate_expires_at`, `license_status`, `certificate_version`, `signing_key_id`).
   - Issue **Signed Offline Authorization Leases** (`lease_id`, `license_id`, `device_id`, `device_uid`, `issued_at`, `expires_at`, `license_expires_at`, `server_time`, `offline_grace_hours`, `signing_key_id`, `signature`) capped at `min(now + offline_grace_hours, license.expires_at)`.
2. **Challenge-Response Device Authentication (`device_challenges` table + endpoints)**
   - Add `/api/v1/device/challenge` (`throttle:30,1`) issuing single-use 32-byte cryptographically random challenge with 120s TTL stored as SHA-256 hash bound to `device_uid` + action/nonce.
   - Require valid ECDSA P-256 device signature (proof of possession) on sensitive endpoints (`/device/refresh-token`, `/license/deactivate`, and optional/strict header proof via `X-Device-Challenge` + `X-Device-Signature`), plus rate limiting failed auth attempts on `device.auth` and `license/activate` (`throttle:failed-auth`).
3. **Device Token & License Key Storage Hardening**
   - Pepper token hashes via `hash_hmac('sha256', $plainToken, server_pepper)` while maintaining safe lookup fallback for pre-migration tokens during upgrade transition.
   - Restrict raw Activation Key Eye Reveal in Shop Panel (`shop/dashboard`, `shop/license`) to authorized roles (`manageStaff` / Owner & explicitly granted) with dedicated reveal endpoint + `AuditLog` (`license.key_revealed`) and support dedicated encryption key (`LICENSE_ENC_KEY` fallback to `APP_KEY`) + HMAC pepper for key hashes while preserving full UX & test compatibility.
4. **Activation & Code-Generation Concurrency**
   - Wrap `LicenseService::activateDevice` and `generateLicenseCode` inside `DB::transaction()` with `License::where(...)->lockForUpdate()`, re-checking expiry/status/quotas strictly inside the lock and enforcing unique active binding.
5. **Centralized Windows Agent Print Guard & Crypto Identity (`python-agent/`)**
   - Upgrade `device_manager.py` to generate a real ECDSA P-256 keypair protected by Windows TPM CNG (`Microsoft Platform Crypto Provider` where available, marking `protection_mode = "tpm_cng"`) or Windows DPAPI (`CryptProtectData` on `device_key.bin`, `"dpapi"`; with encrypted/portable fallback only for non-Windows test runs), preventing folder-copy cloning across machines/users.
   - Add embedded server public key registry (`SERVER_PUBLIC_KEYS`) in Python Agent, verifying certificate & offline lease signatures locally (`certificate_verifier.py` / `license_manager.py`), checking monotonic uptime vs last trusted `server_time` to detect clock rollback, and gating EVERY print execution (`print_engine.py`, `agent_worker.py`, `duplex_engine.py`) through a centralized `PrintAuthorizationGuard`.
   - Fix path traversal (`os.path.basename` / safe filename sanitization + `resolve().is_relative_to(temp_dir)`), enforce mandatory SHA-256 verification on standard & manual duplex downloads, clean temporary duplex PDFs, restrict `X-Device-Token` to same origin as `base_url`, enforce strict target printer match & `copies` limit, and optionally enforce HTTPS for non-localhost URLs.

---

## Phase 3 — Transfer State Machine, Recovery & Audit Hardening
- Enforce explicit state machine transition map on `LicenseTransferRequest` + scheduled/artisan command (`licenses:expire-transfers`) & eager check expiring overdue `TRANSFER_PENDING_ACTIVATION` requests cleanly while leaving old devices revoked.
- Restrict `OrderAndQueueController` mutations (`retryJob`, `cancelJob`, `manualPrintStore`) cleanly, scope `CustomerPortalApiController::pricing/printers/calculateOrder` with `qr_enabled`, and record structured correlation IDs across `LicenseEvent` & `AuditLog` without leaking secrets.

---

## Phase 4 — Plan Versioning, Entitlement Snapshots & Atomic Quota Reservations
- Migration adding:
  - `license_plans.version` (default `1`) and `licenses.plan_version` + `licenses.features_snapshot` (preserving purchased entitlements!).
  - `quota_usage_monthly` (`shop_id`, `year_month`, `orders_count`, `bytes_used`, locked atomically) + `storage_reservations` (`uuid`, `shop_id`, `reserved_bytes`, `status`, `expires_at`) for atomic upload reservation (`reserve -> upload -> commit/release`).
- Update `AdminDashboardController::updatePlan()` to increment `license_plans.version` cleanly WITHOUT silently downgrading limits on existing paid/active annual licenses (explicit admin override endpoint/option logged separately).
- Harden `AgentController::connect()` + `PrinterManagementController::store()` with `DB::transaction` + shop lock & normalized physical printer identity `(name + port_name)` checks so concurrent agent reconnects cannot exceed `max_printers`.

---

## Phase 5 — Payment Webhooks, SaaS Billing & Signed Updater Security
- Wrap `PaymentService::handleWebhook` event deduplication inside a transaction/lock + handle SaaS `SubscriptionPayment` captured events cleanly idempotently (`SUB-*` receipt / notes `revenue_stream=printkaro_saas_subscription`) + support `idempotency_key` on order creation.
- Signed Agent Update Manifests: server generates ECDSA-P256 signed update manifest JSON on `/api/v1/agent/version` (`version`, `download_url`, `sha256`, `min_supported_version`, `issued_at`, `signing_key_id`, `signature`), and `python-agent/updater.py` strictly verifies manifest signature + enforces mandatory streaming SHA-256 + rejects downgrade + validates HTTPS/origin + fixes `installer.iss` per-user/safe update path (`PrivilegesRequired=lowest` or non-admin compatible staging) & version sync (`1.1.0`).

---

## Phase 6 & 7 — Comprehensive Test Suite & Production Documentation
- Expand PHPUnit suite covering all 60 required backend security tests + pytest suite covering all Windows Agent security/crypto/clock-rollback/print-guard/updater tests.
- Run full PHPUnit + pytest suites (confirming zero regressions & 100% pass) and generate complete Phase 7 enterprise documentation under `docs/security/`.
