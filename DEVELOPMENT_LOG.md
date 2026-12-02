# PrintKaro – Development Log

---

## 2026-11-30 – Session 1: Phase 1 Initialization
- Inspected workspace `c:\xampp\htdocs\print_project` (empty) and verified installed tools:
  - PHP 8.2.12 (`C:\xampp\php\php.exe`) with required extensions (`pdo_mysql`, `gd`, `fileinfo`, `mbstring`, `openssl`, `curl`, `zip`, `bcmath`).
  - Composer 2.9.5, Node v24.13.0, npm 11.6.2, Python 3.12.10, Git 2.53.0.
  - MariaDB 10.4.32 (`C:\xampp\mysql\bin\mysqld.exe`).
- Started MariaDB daemon and created databases `printkaro` and `printkaro_test`.
- Installed Laravel 12.12.2 via Composer (`laravel/framework v12.74.0`).
- Configured `.env` and `phpunit.xml` for MySQL (`printkaro` and `printkaro_test`).
- Installed `laravel/sanctum` (`v4.5.0`) via `php artisan install:api`.
- Created initial documentation files: `PROJECT_STATUS.md`, `DEVELOPMENT_LOG.md`, `TODO.md`, `DATABASE_SCHEMA.md`, `API_DOCUMENTATION.md`.
- Next: Create Phase 1 migrations (`roles`, `permissions`, `role_permissions`, `users` role columns, `system_settings`, `audit_logs`), models, seeders, auth views/controllers, RBAC middleware, and run automated tests.

## 2026-11-30 – Session 2: Complete Phase 01 Architecture & Full Database Migrations
- Created `docs/architecture.md` (end-to-end sequence diagram, multi-tenancy, private storage, and service layer architecture) and `docs/database.md` (dependency-safe migration order & integrity guarantees).
- Created all remaining database migrations covering every table in Section 16:
  - `2026_11_30_100004_create_multi_tenant_core_tables.php` (`shops`, `shop_staff`, `shop_settings`, `customers`, `users.current_shop_id`)
  - `2026_11_30_100005_create_license_and_subscription_tables.php` (`license_plans`, `subscriptions`, `licenses`, `license_devices`, `license_activations`, `license_renewals`, `license_events`)
  - `2026_11_30_100006_create_printer_and_agent_tables.php` (`print_agents`, `agent_heartbeats`, `printers`, `printer_capabilities`)
  - `2026_11_30_100007_create_pricing_and_document_tables.php` (`pricing_rules`, `services`, `coupons`, `discounts`, `tax_settings`, `documents`, `document_pages`, `document_previews`, `document_processing_logs`)
  - `2026_11_30_100008_create_order_and_payment_tables.php` (`orders`, `order_items`, `order_settings`, `order_status_logs`, `payments`, `payment_webhooks`, `refunds`, `invoices`, `transactions`)
  - `2026_11_30_100009_create_print_jobs_and_system_tables.php` (`print_jobs`, `print_job_logs`, `notifications`, `activity_logs`, `support_tickets`)
- Ran `php artisan migrate:fresh --seed` and `php artisan test` — all 13 migrations and 7 tests (35 assertions) passed.

## 2026-11-30 – Session 3: Phase 02 Multi-Tenant System & Shop Registration
- Created multi-tenant models: `Shop`, `ShopStaff`, `ShopSetting`, `Customer`, and updated `User` with `currentShop()`, `ownedShops()`, `staffMemberships()`, `accessibleShops()`, `belongsToShop()`.
- Implemented `EnsureShopTenant` middleware (`tenant` alias in `bootstrap/app.php`) and `ShopPolicy` for strict tenant isolation.
- Built `ShopOnboardingController`, `ShopDashboardController`, `ShopProfileController`, `StaffController`, and `Api\V1\ShopController`.
- Built Blade views: `shop/onboarding.blade.php`, `shop/dashboard.blade.php`, `shop/profile.blade.php`, `shop/staff/index.blade.php`.
- Wrote `tests/Feature/MultiTenantShopTest.php` and ran `php artisan test` — 10 passed (55 assertions).

## 2026-11-30 – Session 4: Phase 03 License & Device Management
- Created models: `LicensePlan`, `Subscription`, `License`, `LicenseDevice`, `LicenseActivation`, `LicenseRenewal`, `LicenseEvent`.
- Created `LicensePlanSeeder` (Starter, Professional, Business plans) and registered in `DatabaseSeeder`.
- Implemented `App\Services\LicenseService` (cryptographic `PKR-*` keys stored as SHA-256 hashes, sequential `PK-YYYY-00001` codes, device limits, token rotation, offline grace period, renewal, suspension/revocation).
- Implemented `AuthenticateDevice` middleware (`device.auth` alias) and API controllers (`LicenseController`, `DeviceController`).
- Built Super Admin License Management (`Admin\LicenseManagementController`, `admin/licenses/index.blade.php`) and Shop License & Device view (`Shop\ShopLicenseController`, `shop/license.blade.php`).
- Wrote `tests/Feature/LicenseManagementTest.php` and ran `php artisan test` — 13 passed (75 assertions).

## 2026-11-30 – Session 5: Phase 04 Customer Mobile Portal, QR & Pricing Engine
- Installed `chillerlan/php-qrcode` (v6.0.1) for SVG QR code generation.
- Created models: `Printer`, `PrinterCapability`, `PricingRule`, `Service`, `Coupon`, `Document`, `DocumentProcessingLog` and added shop relationships in `Shop.php`.
- Implemented `DocumentService` (MIME/extension validation, private `local` storage, SHA-256 hash, PDF page counting, page-range parsing) and `PricingService` (authoritative backend price calculation, double-sided sheet vs side math, printer capability enforcement, coupons, tax, minimum order).
- Built Shop QR Code management (`QrCodeController`, `shop/qr/index.blade.php`, `shop/qr/poster.blade.php`) and Shop Pricing management (`PricingController`, `shop/pricing/index.blade.php`).
- Built Customer Mobile Portal (`CustomerPortalController`, `customer/portal.blade.php`) and `/api/v1` endpoints (`CustomerPortalApiController`) with signed temporary preview URLs.
- Wrote `tests/Feature/CustomerPortalAndPricingTest.php` and ran `php artisan test` — 16 passed (99 assertions).

## 2026-11-30 – Session 6: Phase 05 Razorpay Payment Integration & Webhooks
- Configured `config/services.php`, `.env`, and `.env.example` with `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, and `RAZORPAY_WEBHOOK_SECRET`.
- Created models: `Order`, `OrderItem`, `OrderSetting`, `OrderStatusLog`, `Payment`, `PaymentWebhook`, `Refund`, `Invoice`, `Transaction`, `PrintJob`, `PrintJobLog`.
- Implemented `PaymentService` (Razorpay Orders API, Checkout HMAC-SHA256 verification, Webhook HMAC verification with `payment_webhooks.event_id` idempotency, DB-locked `PrintJob` + `Invoice` + `Transaction` creation, and Razorpay Refunds API).
- Built `OrderAndPaymentController` (`/api/v1/orders`, `/payments/verify`, `/payments/webhook`), `OrderTrackingController` (`/orders/{orderNumber}`), and `PaymentHistoryController` (`/shop/payments`, `/shop/payments/{payment}/refund`).
- Updated `customer/portal.blade.php` with Razorpay Checkout and created `customer/order-tracking.blade.php` and `shop/payments/index.blade.php`.
- Wrote `tests/Feature/PaymentAndWebhookTest.php` and ran `php artisan test` — 18 passed (115 assertions).

## 2026-11-30 – Session 7: Phase 06 Shop Dashboard Operations
- Created `PrintAgent` and `AgentHeartbeat` models and added `orders()`, `printJobs()`, `printAgents()`, `licenses()` relationships to `Shop`.
- Built `OrderAndQueueController` (orders list, live print queue, job retry/cancel, manual print upload & queuing), `PrinterManagementController` (add printer with capabilities, enable/disable, set default, view connected agents), `ReportController` (customers list, Chart.js revenue reports with date filters, CSV export), and upgraded `ShopDashboardController` with live metrics.
- Created Blade views: `shop/dashboard.blade.php`, `shop/orders/index.blade.php`, `shop/queue/index.blade.php`, `shop/manual-print.blade.php`, `shop/printers/index.blade.php`, `shop/customers/index.blade.php`, `shop/reports/index.blade.php`.
- Wrote `tests/Feature/ShopDashboardOperationsTest.php` and ran `php artisan test` — 19 passed (129 assertions).

## 2026-11-30 – Session 8: Phase 07 Python Windows Print Agent & Laravel Agent APIs
- Implemented Laravel Print Agent REST APIs (`AgentController`, `/api/v1/agent/connect`, `/heartbeat`, `/jobs`, `/jobs/{job}/accept`, `/jobs/{job}/download` signed URL, `/jobs/{job}/status`) protected by `device.auth` with atomic `lockForUpdate()` job claiming and `max_printers` enforcement.
- Built complete Python 3.12 Windows Print Agent (`python-agent/`): `config.py`, `logger.py`, `device_manager.py`, `api_client.py`, `license_manager.py`, `printer_manager.py` (pywin32), `pdf_processor.py` (PyMuPDF), `print_engine.py` (Windows GDI Spooler), `job_queue.py` (SQLite duplicate prevention), `agent_worker.py` (QThread), `ui/main_window.py` (PySide6 + System Tray), `main.py`, `build.py` (PyInstaller).
- Created `python-agent/.venv`, installed all dependencies, verified `win32print` detected 7 Windows printers, ran `pytest` (5 passed), and ran `php artisan test` (`AgentApiTest` + all suites: 20 passed, 141 assertions).

## 2026-11-30 – Session 9: Phase 08 Automated Printing Reliability & Spooler Integration
- Hardened `AgentController::jobs()` to strictly dispatch only paid orders (`payment_status = paid`) and respect `shop_settings.auto_print_enabled` (while still allowing `manual` orders).
- Added `Notification` model and automatic in-app failure notifications for shop owners when an agent reports `FAILED`.
- Enhanced `python-agent/print_engine.py` with Windows `DEVMODE` settings (PaperSize, Orientation, Color/Monochrome, Duplex) and Windows Print Spooler error flag verification (`_verify_spooler_submission`).
- Added scheduled Artisan commands `printkaro:cleanup-documents` (hourly) and `printkaro:recover-stale-jobs` (every 5 minutes) in `routes/console.php`.
- Wrote `tests/Feature/AutomatedPrintingReliabilityTest.php`; ran `php artisan test` (22 passed, 151 assertions) and `pytest` (5 passed, 0 warnings).

## 2026-11-30 – Session 10: Phase 09 Security, Super Admin, Testing & Production Docs
- Added `SecurityHeaders` middleware (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `X-XSS-Protection`) globally in `bootstrap/app.php`.
- Built `AdminDashboardController` and Super Admin views (`admin/dashboard.blade.php`, `admin/shops/index.blade.php`, `admin/plans/index.blade.php`, `admin/audit-logs/index.blade.php`, `admin/settings.blade.php`).
- Created `docs/installation.md`, `docs/deployment.md`, `docs/user-guide.md`, and `README.md`.
- Wrote `tests/Feature/SecurityAndFailureRecoveryTest.php`.
- Ran full test suites: `php artisan test` (25 passed, 168 assertions) and `pytest` (5 passed).

## 2026-11-30 – Session 11: Phase 10 Production Launch & EXE Packaging
- Created production VPS deployment configs & scripts under `deploy/`: `nginx/printkaro.conf`, `supervisor/printkaro-worker.conf`, `scripts/deploy.sh`, `scripts/rollback.sh`, `scripts/backup.sh`, `scripts/restore.sh`, `scripts/setup-ssl.sh`.
- Created Inno Setup installer script `python-agent/installer.iss` (`PrintKaro-Agent-Setup.exe` with Desktop/Start Menu shortcuts, Uninstaller, and optional Windows auto-start).
- Built standalone Windows executable `python-agent/dist/PrintKaro-Agent.exe` (133,087,547 bytes) via PyInstaller 6.22.3.
- Ran final verification: `php artisan test` (25 passed, 168 assertions) and `pytest` (5 passed).

## 2026-11-30 – Session 12: Smart Printer Routing, Priority & Load Balancing Module
- Created migration `2026_11_30_200001_create_smart_printer_routing_tables.php` (`printer_routing_settings`, `printer_routing_rules`, `printer_queue_metrics`, `printer_routing_history`, `printer_round_robin_cursors`).
- Created models: `PrinterRoutingSetting`, `PrinterRoutingRule`, `PrinterQueueMetric`, `PrinterRoutingHistory`, `PrinterRoundRobinCursor`.
- Implemented `PrinterQueueMetricService` and `SmartPrinterRoutingService` supporting all 5 modes (`manual`, `priority`, `load_balance`, `round_robin`, `hybrid`), capability filtering, stale agent heartbeat exclusion, atomic `lockForUpdate()` assignment, safe fallback (never duplicating `SUBMITTED_TO_SPOOLER`/`COMPLETED` jobs), and owner notifications.
- Integrated routing into `PaymentService`, `OrderAndQueueController`, and `AgentController`.
- Built `PrinterRoutingController` and Material Design `shop/routing/index.blade.php` with drag-and-drop priority manager, strategy settings, queue monitoring, routing pipeline diagram, analytics, and routing history.
- Wrote `tests/Feature/SmartPrinterRoutingTest.php` and ran `php artisan test` — 29 passed (194 assertions).

## 2026-12-01 – Session 13: Multi-Shop Payment, Razorpay Route, Merchant Onboarding & Settlement Management
- Created migration `2026_11_30_300001_create_merchant_route_and_settlement_tables.php` (`merchant_accounts`, `merchant_onboarding_logs`, `payment_gateway_configs`, `payment_transfers`, `settlements`, `settlement_items`, `subscription_payments`, `platform_revenue`, `financial_audit_logs`, plus integer paise columns on `payments` and `refunds`).
- Created models: `MerchantAccount`, `MerchantOnboardingLog`, `PaymentGatewayConfig`, `PaymentTransfer`, `Settlement`, `SettlementItem`, `SubscriptionPayment`, `PlatformRevenue`, `FinancialAuditLog`.
- Implemented `MerchantOnboardingService` (encrypted PAN/bank storage, masked display, Razorpay Route v2 accounts integration), `RouteTransferAndSettlementService` (integer-paise commission & transfer math, Route transfers, webhook reconciliation with UTR), and `SaasSubscriptionBillingService` (separate SaaS subscription billing into PrintKaro's own merchant account).
- Built Shop (`MerchantOnboardingController`, `SettlementDashboardController`) and Super Admin (`FinancialDashboardController`) UIs and sidebar links.
- Wrote `tests/Feature/MerchantRouteAndSettlementTest.php` and ran `php artisan test` — 31 passed (233 assertions).

## 2026-12-01 – Session 14: Complete Smart Duplex Printing Module (Automatic & Two-Pass Manual Duplex)
- Created migration `2026_11_30_400001_create_smart_duplex_tables.php` (`duplex_profiles`, `duplex_jobs`, `duplex_job_logs`).
- Created models: `DuplexProfile`, `DuplexJob`, `DuplexJobLog`, and added `Printer::duplexProfile()`.
- Implemented `DuplexJobService` (odd/even two-pass tracking, strict `operator_confirmation` enforcement before Pass 2, Pass 1 preservation on Pass 2 failure, `confirmPaperReinserted()`, `retrySecondPass()`).
- Integrated Manual Duplex eligibility & `ensureDuplexJobForPrintJob()` into `SmartPrinterRoutingService`, and added `manual_handling_charge` support in `PricingService`.
- Added Agent Duplex APIs in `AgentController` & `routes/api.php` (`/api/v1/agent/duplex-jobs`, `/status`, `/confirm-reinsertion`).
- Built `Shop\DuplexManagementController` + `shop/duplex/index.blade.php` + sidebar link in `layouts/shop.blade.php` (3 printer categories, profile editor, 4-page calibration PDF generator, operator-verified calibration, pending/failed job management, Pass-2-only retry).
- Updated `CustomerPortalController` and `customer/portal.blade.php` to display Double-Side Printing availability (`Automatic Duplex` / `Manual Duplex` / `Unavailable`) without exposing internal printer settings.
- Implemented `python-agent/duplex_engine.py` (`compute_odd_even_pages`, `extract_pass_pdf`, `generate_calibration_pdf`, `ManualDuplexEngine` using PyMuPDF), added duplex polling/actions to `api_client.py` & `agent_worker.py`, and built the **Manual Duplex** tab in `ui/main_window.py`.
- Wrote `tests/Feature/SmartDuplexPrintingTest.php` and `python-agent/tests/test_duplex_engine.py`; verified with `php artisan test` and `pytest`.

## 2026-12-02 – Session 15: License Transfer Request & Device Migration System
- Created migration `2026_12_02_500001_create_license_transfer_requests_table.php` (`license_transfer_requests` table + `public_key`, `certificate_signature` on `license_devices`).
- Created `LicenseTransferRequest` model and updated `License` (`STATUS_TRANSFER_PENDING_ACTIVATION`) and `LicenseDevice`.
- Implemented `LicenseTransferService` with configurable transfer policies (`cooldown_days`, `max_per_window`, `token_ttl_hours`, `emergency_bypass_limit`, `require_https`), atomic old-device revocation on approval, single-use SHA-256 hashed `PKT-...` transfer tokens, signed device-bound certificates, expiry/plan preservation, admin recovery token reissue, and shop/admin notifications.
- Hardened `LicenseService::activateDevice()` to block arbitrary key reuse during `TRANSFER_PENDING_ACTIVATION` and prevent revoked old devices from re-activating.
- Built Shop Dashboard (`Shop\LicenseTransferController`, `shop/license-transfer.blade.php`) and Admin Dashboard (`Admin\LicenseTransferController`, `admin/licenses/transfers/index.blade.php`, `show.blade.php`).
- Added `POST /api/v1/license/transfer-activate` in `LicenseController` & `routes/api.php`, plus device keypair generation and `PKT-...` transfer activation in Python Agent (`device_manager.py`, `api_client.py`, `license_manager.py`, `ui/main_window.py`).
- Security note: If an old device is offline when revoked, its locally cached certificate remains usable until `offline_grace_until` expires; at its next online verification, the server rejects it immediately.
- Wrote `tests/Feature/LicenseTransferTest.php` (covering all 20 required test cases) and updated `python-agent/tests/test_agent_core.py`.
