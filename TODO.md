# PrintKaro – Master TODO Checklist

## Phase 1: Project Foundation
- [x] Inspect workspace & verify PHP, Composer, MySQL, Python, Node
- [x] Start MySQL/MariaDB and create `printkaro` & `printkaro_test` databases
- [x] Initialize Laravel 12 application & configure `.env` + `phpunit.xml`
- [x] Install Laravel Sanctum for API authentication
- [x] Create `PROJECT_STATUS.md`, `DEVELOPMENT_LOG.md`, `TODO.md`, `DATABASE_SCHEMA.md`, `API_DOCUMENTATION.md`
- [x] Create core auth & RBAC migrations (`roles`, `permissions`, `role_permissions`, `users` updates)
- [x] Create `Role`, `Permission`, `User` models & relationships
- [x] Create `RoleSeeder` & `AdminUserSeeder` (Super Admin, Shop Owner, Shop Manager, Shop Operator, Customer)
- [x] Build RBAC middleware (`CheckRole`, `CheckPermission`)
- [x] Build web & API authentication (Login, Register, Logout, Sanctum tokens)
- [x] Build base responsive Bootstrap 5 layout & public landing page
- [x] Write & run Phase 1 automated tests (Auth, Registration, RBAC, API Auth)

## Phase 2: Multi-Tenant System
- [x] Create migrations & models for `shops`, `shop_staff`, `shop_settings`, `customers`
- [x] Implement strict tenant isolation middleware & policies (`ShopPolicy`, `EnsureShopTenant`)
- [x] Build Shop Registration & Onboarding flow
- [x] Build Shop Owner Dashboard & Shop Profile Management
- [x] Build Staff Management (Add, Edit, Disable, Assign Roles)
- [x] Write & run Phase 2 automated tests (Tenant isolation, Staff permissions)

## Phase 3: License & Device Management System
- [x] Create migrations & models for `license_plans`, `subscriptions`, `licenses`, `license_devices`, `license_activations`, `license_renewals`, `license_events`
- [x] Build `LicenseService` (cryptographic keys, hashed secrets, device limits, offline grace period)
- [x] Build License & Device API endpoints (`/api/v1/license/*`, `/api/v1/device/*`)
- [x] Build Super Admin License & Plan Management UI
- [x] Write & run Phase 3 automated tests

## Phase 4: Customer Mobile Portal & Pricing Engine
- [x] Create migrations & models for `documents`, `document_pages`, `document_previews`, `document_processing_logs`, `pricing_rules`, `services`, `coupons`, `discounts`, `tax_settings`
- [x] Build Shop QR Code generator (SVG/Poster, scan analytics, enable/disable)
- [x] Build secure private document upload, validation, PDF page counting & signed preview
- [x] Build `PricingService` (backend authoritative calculation, B&W/Color, Duplex sheets vs sides, taxes, coupons)
- [x] Build mobile-first Customer Portal UI
- [x] Write & run Phase 4 automated tests

## Phase 5: Payment Gateway (Razorpay)
- [x] Create migrations & models for `orders`, `order_items`, `order_settings`, `order_status_logs`, `payments`, `payment_webhooks`, `refunds`, `invoices`, `transactions`
- [x] Build `PaymentService` (Razorpay order creation, signature verification, webhook idempotency, refunds)
- [x] Build Payment & Receipt UI + Order Tracking
- [x] Write & run Phase 5 automated tests (mocked Razorpay, duplicate webhooks)

## Phase 6: Python Windows Print Agent
- [x] Initialize `python-agent/` structure (`main.py`, `config.py`, `api_client.py`, `license_manager.py`, `device_manager.py`, `printer_manager.py`, `print_engine.py`, `pdf_processor.py`, `job_queue.py`, `logger.py`, `ui/`)
- [x] Implement PySide6 desktop UI + System Tray + Auto-start option
- [x] Implement pywin32 printer detection & Windows Print Spooler integration
- [x] Implement PyMuPDF validation & printing pipeline with error recovery
- [x] Write Python pytest suite & PyInstaller `build.py`

## Phase 7: Print Management & Live Queue
- [x] Create migrations & models for `printers`, `printer_capabilities`, `print_agents`, `agent_heartbeats`, `print_jobs`, `print_job_logs`
- [x] Build Print Agent API endpoints & paid-only job dispatch
- [x] Build Shop Live Print Queue, Manual Print, & Printer Management UI
- [x] Write & run Phase 7/8 automated tests

## Phase 8: SaaS Super Admin Management & Reports
- [x] Build Super Admin Dashboard, Shop Management, Plans, System Settings, Audit Logs
- [x] Build Shop Reports (CSV export, Chart.js analytics)
- [x] Build In-App Notification System

## Phase 9: Security Hardening & Full Test Suite
- [x] Audit CSRF, XSS, SQLi, rate limiting, private storage, signed URLs, retention cleanup job
- [x] Run complete Laravel + Python test suites

## Phase 10: Production Deployment & Documentation
- [x] Create `docs/` (`architecture.md`, `database.md`, `api.md`, `installation.md`, `deployment.md`, `user-guide.md`)
- [x] Provide Nginx, PHP-FPM, Supervisor Queue, Cron Scheduler, SSL, Backup instructions
