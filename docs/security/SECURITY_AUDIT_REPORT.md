# PrintKaro — Phase 1 Security Audit Report

**Audit Scope:** Full Laravel 12 Backend (`app/`, `routes/`, `config/`, `database/migrations/`, `tests/`) and Python 3.12 Windows Print Agent (`python-agent/`).  
**Baseline Test Health (Pre-Hardening):**  
- Backend PHPUnit: **50 passed (391 assertions)**  
- Windows Agent Pytest: **21 passed**

---

## 1. Executive Summary

PrintKaro has a strong functional foundation across multi-tenant shop operations, Razorpay Route separation, smart printer routing, manual duplex printing, and license transfer workflows. Several core transfer & job-locking paths (`AgentController::acceptJob`, `LicenseTransferService::approveRequest`, `PaymentService::markPaymentSuccessful`) already apply `DB::transaction` and `lockForUpdate()` properly.

However, the Phase 1 security audit confirmed **4 Critical**, **7 High**, **4 Medium**, and **1 Low** findings that prevent enterprise production sign-off without remediation:

1. **Cryptographic Trust Boundary Breakdown (`PK-SEC-001`, `PK-SEC-002`, `PK-SEC-003`)**:
   - Certificates are signed symmetrically via `HMAC-SHA256(..., APP_KEY)` only on transfer activations (`LicenseTransferService::signDeviceCertificate`, L711-721) and never cryptographically verified on the Windows Agent (`python-agent/license_manager.py`).
   - `device_manager.py` creates a SHA-256 hash (`SHA256("PK-DEV-PUB:" + private_seed)`) stored plaintext in `device_key.json` rather than an asymmetric keypair bound to TPM/DPAPI with server challenge-response verification.
   - Offline grace (`offline_grace_until`) is stored as unsigned plaintext JSON in `config.json` and compared naively to local wall-clock time (`datetime.now(UTC)`).
2. **Self-Updater Integrity & Escalation Risk (`PK-SEC-004`)**:
   - `updater.py` has no cryptographic manifest signature or Authenticode check, skips SHA-256 checks if empty, runs a batch file in user-writable `%LOCALAPPDATA%` with a TOCTOU window, and collides with `Program Files` permissions from `installer.iss`.
3. **Database Concurrency & Plan Entitlement Erosion (`PK-SEC-005`, `PK-SEC-006`, `PK-SEC-007`, `PK-SEC-013`, `PK-SEC-014`)**:
   - Initial device activation reads `License` without `lockForUpdate()` (`LicenseService::activateDevice`, L132-178).
   - Storage (`PlanQuotaService::assertCanStoreBytes`) and monthly order quotas (`PlanQuotaService::assertCanCreateOrder`) lack atomic reservation / row-locked monthly quota tracking under concurrent traffic.
   - `AdminDashboardController::updatePlan` mutates limits on all active existing licenses instead of versioning plans and preserving purchased entitlement snapshots.
4. **Windows Print Execution, Transport & Access Hardening (`PK-SEC-008`, `PK-SEC-009`, `PK-SEC-010`, `PK-SEC-011`, `PK-SEC-012`)**:
   - Unsanitized `doc_name` creates path traversal into `temp_dir`, manual duplex skips SHA-256 verification and retains uncleaned temp PDFs, `download_file` forwards `X-Device-Token` blindly, HTTP is allowed on remote URLs, and raw decrypted Activation Keys are exposed on every `/shop/dashboard` & `/shop/license` render even to read-only operators without reveal audit logging.

---

## 2. Cryptographic Environment Assessment (Verified Runtime Capabilities)

- **PHP 8.2 Runtime (`ext-openssl` loaded, `ext-sodium` disabled in XAMPP default):**
  - OpenSSL ECDSA P-256 (`prime256v1` / `SHA256`) key generation, signing (`openssl_sign`), and verification (`openssl_verify`) verified operational when OpenSSL config path fallback (`C:/xampp/php/extras/ssl/openssl.cnf` on Windows / system default on Linux) is handled explicitly.
- **Python 3.12 Agent Environment (`cryptography` 51.0.0 + Windows `ctypes` `crypt32.dll` / `ncrypt.dll`):**
  - Supports standard ECDSA P-256 (`SECP256R1` + `SHA-256`) PEM/DER keys compatible directly with PHP `ext-openssl`, Windows CNG TPM hardware key storage (`Microsoft Platform Crypto Provider`) when available, and Windows DPAPI (`CryptProtectData` / `CryptUnprotectData`) encrypted key wrapping fallback.

*(Refer to `docs/security/VULNERABILITY_REGISTER.md` for line-level evidence and `docs/security/IMPLEMENTATION_PLAN.md` for phased remediation.)*
