# PrintKaro — Security Hardening Test Results

**Execution Timestamp:** 2026-12-03  
**Backend Database:** MySQL (`printkaro_test`) via PHPUnit 11 (`RefreshDatabase`)  
**Windows Agent Runner:** Python 3.12.10 + pytest 9.2.0 (`python-agent/.venv`)

---

## 1. Laravel Backend Suite (`php artisan test`)
- **Command:** `php artisan test`
- **Outcome:** **PASS — 57 passed (450 assertions) in 14.51s**
- Suites executed & passing:
  - `EnterpriseSecurityHardeningTest` (7 tests):
    1. Asymmetric ECDSA P-256 certificate signing, tamper rejection, key rotation ID check, offline lease generation, active-UID key swap rejection, zero private-key leakage.
    2. Single-use challenge issuance, wrong-key signature rejection, challenge replay rejection, ECDSA Proof-of-Possession token rotation, old challenge block.
    3. Plan versioning (`license_plans.version` increment) preserving existing annual/active customer entitlements while issuing v2 limits to new purchases.
    4. Atomic storage byte reservations (`reserveStorageBytes` / `releaseStorageReservation`), atomic monthly order quota slots (`reserveMonthlyOrderSlot`), and `idempotency_key` replay safety.
    5. Operator restriction (`shop_operator` cannot decrypt raw license key; `shop_owner` access records `license.key_viewed` audit log).
    6. Transfer state machine illegal-transition rejection, `licenses:security-maintenance` expiration of overdue transfers, and ECDSA-signed agent update manifest verification.
    7. SaaS subscription payment webhook verification (`SubscriptionPayment`), license issuance separation, and atomic duplicate webhook idempotency.
  - `LicenseManagementTest` (4 tests), `LicenseTransferTest` (9 tests), `AgentApiTest` (1 test), `AuthAndRbacTest` (5 tests), `AdminModulesAndCmsTest` (5 tests), `AutomatedPrintingReliabilityTest` (2 tests), `CustomerPortalAndPricingTest` (3 tests), `MerchantRouteAndSettlementTest` (2 tests), `MultiTenantShopTest` (3 tests), `PaymentAndWebhookTest` (2 tests), `SecurityAndFailureRecoveryTest` (3 tests), `ShopDashboardOperationsTest` (1 test), `SmartDuplexPrintingTest` (4 tests), `SmartPrinterRoutingTest` (4 tests), `ExampleTest` (2 tests).

---

## 2. Windows Print Agent Suite (`pytest`)
- **Command:** `python-agent\.venv\Scripts\pytest.exe python-agent\tests -v`
- **Outcome:** **PASS — 23 passed in 0.78s**
- Covered security tests:
  - `test_device_key_protection_dpapi_persistence_and_corruption_detection`: ECDSA P-256 key generation, DPAPI-protected storage (`device_key.bin`, zero plaintext JSON), persistence across config reloads, ECDSA challenge signing, and `DeviceKeyCorruptedError` detection on tampered container.
  - `test_signed_certificate_offline_lease_and_clock_rollback`: Local ECDSA signature verification of certificates and offline leases, tamper detection, monotonic clock rollback detection, and server `403` immediate revocation.
  - `test_centralized_print_authorization_guard_and_strict_printer`: Guard blocks both direct `PrintEngine` calls and `ManualDuplexEngine` pass extraction when unauthorized; missing target printer fails instead of silently routing to default.
  - `test_path_sanitization_and_token_origin_protection`: Blocks path traversal on document names (`../../...`), restricts `X-Device-Token` strictly to matching server origin, enforces `https://` for remote URLs.
  - `test_signed_update_manifest_and_downgrade_protection`: Verifies server-signed manifest signature + streaming SHA-256 and blocks downgrades.
  - Plus all PDF validation, page range, duplicate job store, and manual duplex geometry tests.

---

## 3. Cross-Runtime Cryptography Verification
- **Command:** PHP `LicenseCryptoService::signCanonical()` -> Python `crypto_utils.verify_server_signature()`
- **Outcome:** **`PHP->Python ECDSA cross-verify: True`** (exit code `0`)

---

## 4. Known Operational / Environment Scope Notes
- Existing dev database migrations (`2026_12_03_700001_add_enterprise_security_hardening_tables`) were executed cleanly against isolated test DB `printkaro_test` via `RefreshDatabase`; production/local dev DB migration requires running `php artisan migrate --force` per Deployment Checklist.
- Packaged `.exe` (`PrintKaro-Agent.exe`) rebuild + Windows Authenticode code-signing with an OV/EV certificate were not executed here because no commercial code-signing certificate `.pfx` exists in the repo (`verify_windows_authenticode` helper is ready for CI/CD release pipelines).
- Load testing at 500–1,000 simulated shops was not run via external JMeter/k6 load generator in this session; query indexes and atomic locks were verified structurally and functionally.
