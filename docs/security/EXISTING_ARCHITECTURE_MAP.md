# PrintKaro — Existing Architecture Map (Phase 1 Baseline)

**Audit Date:** 2026-12-03  
**Codebase:** `c:\xampp\htdocs\print_project` (Laravel 12 / PHP 8.2 / MySQL / Blade / Python 3.12 PySide6 Agent)

---

## 1. Execution Flow 1 — License Issuance, Activation & Device Binding

```text
Admin Web UI (Admin\LicenseManagementController::store)
  OR SaaS Payment (SaasSubscriptionBillingService::markSubscriptionPaid)
  -> App\Services\LicenseService::issueLicense()
       1. generatePlainKey()          -> PKR-XXXX-XXXX-XXXX-XXXX
       2. generateLicenseCode()       -> PK-YYYY-NNNNN
       3. Subscription::create()
       4. License::create()           -> license_key_hash (SHA-256), license_key_encrypted (APP_KEY Crypt)
       5. LicenseEvent + AuditLog

Windows Print Agent (python-agent/license_manager.py::activate)
  -> DeviceManager::ensure_device_uid()         -> WIN-<16 hex> stored in config.json
  -> DeviceManager::get_or_create_device_public_key() -> private_seed + SHA256("PK-DEV-PUB:" + seed) in device_key.json
  -> POST /api/v1/license/activate (throttle:15,1)
       -> Api\V1\LicenseController::activate()
       -> LicenseService::activateDevice()
            - Computes sha256(strtoupper($plainKey))
            - Reads License outside transaction lock
            - Checks activeCount < max_devices
            - Generates 32-byte random device_token, stores sha256(token) in license_devices.token_hash
            - Returns device_token + offline_grace_until (no certificate or signed lease returned)
```

---

## 2. Execution Flow 2 — License Verification, Heartbeat & Print Dispatch

```text
Windows Agent Worker (agent_worker.py::run)
  -> LicenseManager::verify_or_offline_grace()
       - POST /api/v1/license/verify (middleware: device.auth [AuthenticateDevice])
            - Looks up LicenseDevice by (X-Device-UID, sha256(X-Device-Token))
            - Checks Device active, License ACTIVE & not expired, Shop not suspended
            - Updates last_seen_at, writes LicenseActivation('verified'), returns limits + offline_grace_until
       - On network/non-401/403 failure: checks datetime.now(UTC) < config.offline_grace_until
  -> POST /api/v1/agent/connect   -> Registers PrintAgent + syncs Printers up to max_printers
  -> POST /api/v1/agent/heartbeat -> Logs AgentHeartbeat + updates printer statuses + queue metrics
  -> GET  /api/v1/agent/jobs      -> Fetches QUEUED jobs where order.payment_status = 'paid'
  -> POST /api/v1/agent/jobs/{job}/accept -> Row-locked DB transaction transitions QUEUED -> ASSIGNED, returns temporarySignedRoute URL
  -> GET  /api/v1/agent/jobs/{job}/download?signature=... -> Streams private disk document
  -> PrintEngine::print_document() / ManualDuplexEngine -> Windows GDI spooler printing
```

---

## 3. Execution Flow 3 — License Transfer & Recovery

```text
Shop Owner (Shop\LicenseTransferController::store)
  -> LicenseTransferService::submitRequest()
       - Checks tenant ownership, not expired/revoked, no active transfer, cooldown window (30d / 1 max) or emergency bypass
       - Stores supporting_document on local disk under transfer-docs/{shop_id}
       - Creates LicenseTransferRequest (PENDING) + notifies Shop Owner & Super Admin

Super Admin (Admin\LicenseTransferController::approve)
  -> LicenseTransferService::approveRequest() [DB::transaction + lockForUpdate on transfer, license, active devices]
       - Revokes active devices (status=revoked, scrambled token_hash, clears certificate_signature)
       - License status -> TRANSFER_PENDING_ACTIVATION (preserves expires_at & plan_id)
       - Generates PKT-<32 hex> hashed in authorization_token_hash with TTL (default 24h)
       - Note: Shop owner can also rotate/generate PKT-... via Shop\LicenseTransferController::generateToken

New Windows PC (POST /api/v1/license/transfer-activate)
  -> LicenseTransferService::activateNewDeviceWithTransfer() [lockForUpdate on transfer & license]
       - Validates single-use unused unexpired token hash
       - Signs legacy certificate_signature = HMAC-SHA256("code|uid|pubkey|expires_at", APP_KEY)
       - Creates new LicenseDevice (active), restores License -> ACTIVE, marks transfer COMPLETED
       - Records failed attempts safely outside rolled-back transaction via catch (ValidationException)
```

---

## 4. Execution Flow 4 — Customer Upload, Payment Webhook & SaaS Billing

```text
Customer Portal API (CustomerPortalApiController + OrderAndPaymentController):
  POST /api/v1/documents/upload -> DocumentService::upload()
    - Validates PDF/JPG/JPEG/PNG ext + MIME + max_file_size_mb
    - PlanQuotaService::assertCanStoreBytes($shop, $size) [unlocked SUM query]
    - Stores on local disk: private/shops/{shop_id}/documents

  POST /api/v1/orders -> OrderAndPaymentController::createOrder()
    -> PaymentService::createOrderAndRazorpayOrder()
         - PlanQuotaService::assertCanCreateOrder($shop) [unlocked monthly COUNT]
         - PricingService::calculate()
         - DB::transaction creates Order, OrderItem, OrderSetting, Payment
         - Optional Razorpay Route transfers array built by RouteTransferAndSettlementService
         - Calls https://api.razorpay.com/v1/orders

  POST /api/v1/payments/verify  -> HMAC-SHA256(order_id|payment_id, key_secret) -> markPaymentSuccessful()
  POST /api/v1/payments/webhook -> HMAC-SHA256(raw_body, webhook_secret) -> PaymentWebhook deduplication -> markPaymentSuccessful() -> PrintJob(QUEUED) -> SmartPrinterRoutingService::routeJob()

SaaS Billing (SaasSubscriptionBillingService):
  - createSubscriptionOrder() -> SubscriptionPayment(pending) -> Razorpay order with revenue_stream=printkaro_saas_subscription
  - markSubscriptionPaid() -> lockForUpdate on SubscriptionPayment -> Subscription + renew/issue License + PlatformRevenue
```

---

## 5. Key Schema & Module Inventory

| Layer | Components Inspected |
| :--- | :--- |
| **Migrations** | 18 migrations across `database/migrations/` covering users, RBAC, shops, licenses (`licenses`, `license_plans`, `subscriptions`, `license_devices`, `license_activations`, `license_renewals`, `license_events`, `license_transfer_requests`), printers/agents, routing, duplex, documents, orders/payments/webhooks, merchant accounts & settlements |
| **Models** | `License`, `LicenseDevice`, `LicensePlan`, `LicenseTransferRequest`, `LicenseActivation`, `LicenseEvent`, `LicenseRenewal`, `Subscription`, `SubscriptionPayment`, `Printer`, `PrintAgent`, `PrintJob`, `DuplexJob`, `Document`, `Order`, `Payment`, `PaymentWebhook`, `MerchantAccount`, `SystemSetting`, `AuditLog` |
| **Middleware** | `AuthenticateDevice` (`device.auth`), `EnsureShopTenant` (`tenant`), `EnsureUserHasRole` (`role`), `EnsureUserHasPermission`, `EnsureUserIsActive` (`active`), `SecurityHeaders` |
| **Services** | `LicenseService`, `LicenseTransferService`, `PlanQuotaService`, `PaymentService`, `DocumentService`, `PricingService`, `SmartPrinterRoutingService`, `DuplexJobService`, `RouteTransferAndSettlementService`, `SaasSubscriptionBillingService`, `AgentReleaseSyncService`, `SiteSettingsService`, `MerchantOnboardingService` |
| **Python Agent** | `config.py`, `device_manager.py`, `license_manager.py`, `api_client.py`, `updater.py`, `agent_worker.py`, `print_engine.py`, `duplex_engine.py`, `pdf_processor.py`, `printer_manager.py`, `job_queue.py`, `ui/main_window.py`, `build.py`, `PrintKaro-Agent.spec`, `installer.iss` |
