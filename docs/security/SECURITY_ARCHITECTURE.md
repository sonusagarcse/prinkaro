# PrintKaro — Enterprise Security Architecture (Implemented)

**Version:** 2.0 (Post-Hardening)  
**Date:** 2026-12-03

---

## 1. Asymmetric Cryptography & Signed Certificates (`LicenseCryptoService`)
- **Algorithm:** ECDSA P-256 (`prime256v1` / `SECP256R1`) with SHA-256 (`OPENSSL_ALGO_SHA256`), natively supported across PHP 8.2 (`ext-openssl`) and Python 3.12 (`cryptography`).
- **Key Custody:** Private signing keys remain strictly on the backend (`LICENSE_SIGNING_PRIVATE_KEY` env or `storage/app/private/license-keys/*.private.pem` at `0600`). Public verification keys are exposed safely via `GET /api/v1/license/public-keys` and returned in activation/verify/version payloads (`public_keys`).
- **Canonical Encoding:** Recursive alphabetical key-sorted compact JSON (`JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` in PHP; `sort_keys=True, separators=(",", ":")` in Python), verified live cross-runtime (`PHP->Python ECDSA cross-verify: True`).
- **Certificate v2 Payload (15 fields):** `certificate_id`, `license_id`, `license_code`, `shop_id`, `device_id`, `device_uid`, `device_public_key_fingerprint`, `plan_id`, `plan_version`, `issued_at`, `expires_at`, `certificate_expires_at`, `license_status`, `certificate_version` (`2`), `signing_key_id`, signed with `signature`.

---

## 2. Device Identity, Key Protection & Challenge-Response Auth (`DeviceManager` + `DeviceController`)
- **Key Generation:** Windows Agent generates an ECDSA P-256 keypair (`cryptography.hazmat.primitives.asymmetric.ec.SECP256R1`).
- **Protection Modes:**
  - Probes Windows TPM 2.0 Platform Crypto Provider (`Microsoft Platform Crypto Provider` via `ncrypt.dll`).
  - Encrypts `device_key.bin` with **Windows DPAPI** (`CryptProtectData` + entropy `"PrintKaro-Agent-Key-v2"`, `CRYPTPROTECT_UI_FORBIDDEN`) bound to the current Windows user/machine SID, making copied `%LOCALAPPDATA%\PrintKaroAgent` folders unreadable on other PCs (`DeviceKeyCorruptedError`).
  - Also protects `device_token` inside `config.json` via DPAPI (`dpapi:...`).
- **Proof-of-Possession Challenge-Response:**
  - Server issues single-use random 32-byte challenges (`POST /api/v1/device/challenge`, 120s TTL, stored as SHA-256 hash in `device_challenges`).
  - Agent signs `"{challenge_id}|{sha256(challenge)}|{device_uid}|{action}"`.
  - Server atomically marks `consumed_at` once (`WHERE consumed_at IS NULL`) and verifies signature against `license_devices.public_key` (`device/verify-challenge` and headers `X-Device-Challenge` + `X-Device-Signature`).
  - Devices bound with asymmetric PEM public keys require challenge PoP on token rotation (`/device/refresh-token`) and deactivation (`/license/deactivate`).
- **Bearer Tokens:** 256-bit random tokens stored as HMAC-SHA256 keyed with server pepper (`LICENSE_TOKEN_PEPPER`), with 90-day `token_expires_at` and failed-auth rate limiting (20 attempts/5 min -> HTTP `429`) in `AuthenticateDevice`.

---

## 3. Offline Authorization Policy & Clock Rollback Detection
- Every online activation and verification (`/license/activate`, `/transfer-activate`, `/license/verify`) issues a **Signed Offline Authorization Lease** (`lease_id`, `issued_at`, `server_time`, `expires_at`, `license_expires_at`, `offline_grace_hours`, `signing_key_id`, `signature`).
- Lease expiration is capped at `min(now + offline_grace_hours, license.expires_at)`.
- **Clock Rollback Guard:** `LicenseManager.check_clock_rollback()` stores `last_trusted_server_time` paired with `time.monotonic()` and blocks offline printing whenever `datetime.now(UTC)` jumps earlier than expected elapsed bounds (`> 300s` drift).
- **Limitation:** As expected for air-gapped offline operation, a disconnected old device remains authorized until its local signed lease expires; immediate enforcement happens automatically on the first online check (`401/403`).

---

## 4. Concurrency, Transfer State Machine, Plan Versioning & Quotas
- **License Activation:** Wrapped in `DB::transaction()` with `License::lockForUpdate()` and `LicenseDevice::lockForUpdate()`, guaranteeing strictly `max_devices` active bindings under concurrent activations.
- **License Transfer State Machine:** Explicit `ALLOWED_TRANSITIONS` map rejects invalid jumps (e.g., `REJECTED -> TRANSFER_PENDING_ACTIVATION` or `COMPLETED -> APPROVED`). Overdue approved transfers expire via `licenses:security-maintenance` (every 10 minutes), keeping old devices revoked and preserving original license expiry/plan.
- **Plan Versioning & Snapshots:** `AdminDashboardController::updatePlan()` increments `license_plans.version` and preserves existing active/annual licenses' `max_devices`, `max_printers`, `max_storage_mb`, `max_monthly_orders`, and `features_snapshot` unless `apply_to_existing` + mandatory `override_reason` is audited.
- **Atomic Quotas (`PlanQuotaService`):**
  - `reserveStorageBytes()` locks shop license & `storage_reservations` (15-min TTL) before file write, commits actual bytes on success, and releases on failure.
  - `reserveMonthlyOrderSlot()` locks `quota_usage_monthly` (`shop_id`, `Y-m`) inside the order-creation transaction and supports `orders.idempotency_key` (`unique(shop_id, idempotency_key)`).
  - Printer registration locks enabled counts and tracks normalized `device_hardware_key = sha256(name|port)`.

---

## 5. Payments, Tenant Isolation & Windows Agent Execution Guard
- **Webhooks:** `PaymentService::handleWebhook()` runs inside `DB::transaction()` + `PaymentWebhook::lockForUpdate()`, deduplicates by `event_id` with unique constraint fallback, processes both order payments and SaaS `SubscriptionPayment` events, and releases monthly quota slots cleanly on failure/refund.
- **Tenant & Operator Isolation:** Raw Activation Key decryption (`ShopDashboardController`, `ShopLicenseController`) is gated by `Gate::allows('manageStaff', $shop)` (Owner / Super Admin only) and logged to `audit_logs` (`license.key_viewed`). Public portal APIs (`pricing`, `printers`, `calculateOrder`) check `qr_enabled`.
- **Windows Agent Print Execution & Updater:**
  - `PrintAuthorizationError` guard runs before every standard (`PrintEngine.print_document`) and manual duplex (`ManualDuplexEngine.run_first_pass`/`run_second_pass`) print operation.
  - Strictly validates `file_hash` SHA-256 on both standard and duplex PDFs, sanitizes temp paths, prevents missing-printer silent fallback, clears duplex intermediate PDFs after submission, and blocks third-party `X-Device-Token` leakage in `download_file`.
  - `/api/v1/agent/version` returns an ECDSA-signed manifest; `updater.py` rejects unsigned/tampered manifests, downgrades, or missing SHA-256, and `installer.iss` installs per-user (`PrivilegesRequired=lowest`) synced at `v1.1.0`.
