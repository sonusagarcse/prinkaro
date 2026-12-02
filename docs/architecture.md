# PrintKaro – System Architecture

**Product:** PrintKaro – AI-Powered Digital Cyber Cafe & Automated Printing Management Platform
**Tagline:** Scan. Upload. Pay. Print.

---

## 1. High-Level Architecture

PrintKaro consists of three cooperating applications backed by a single multi-tenant Laravel + MySQL cloud platform:

1. **PrintKaro SaaS Web Platform (Laravel 12 + MySQL + Bootstrap 5)**
   - **Super Admin Dashboard:** Platform-wide shop management, license generation/revocation, subscription plans, payments, device monitoring, audit logs, and system settings.
   - **Shop Owner / Staff Dashboard:** Tenant-isolated portal for orders, live print queue, manual printing, pricing rules, staff management, printers, print agents, QR code management, and reports.
2. **PrintKaro Customer Mobile Printing Portal (Mobile-First Web)**
   - Zero-install browser experience opened by scanning a shop's unique QR code (`/shop/{slug}`).
   - Supports guest printing without mandatory registration, document upload, PDF preview/page selection, dynamic backend pricing, Razorpay online payment, and live job status tracking.
3. **PrintKaro Windows Print Agent (Python 3.12 + PySide6 + pywin32 + PyMuPDF)**
   - Installed on the cyber cafe's Windows PC(s).
   - Communicates strictly via **outbound HTTPS** (`POST /api/v1/agent/*`, `/api/v1/license/*`, `/api/v1/device/*`) — no inbound firewall ports or port-forwarding required on the shop PC.
   - Authenticates using revocable device tokens (`X-Device-Token` + `X-Device-UID`) with token rotation and configurable offline grace period (24–72h).

---

## 2. End-to-End Request & Print Flow

```mermaid
sequenceDiagram
    participant C as Customer Mobile
    participant W as Laravel Cloud Platform
    participant R as Razorpay Gateway
    participant A as Python Print Agent (Shop PC)
    participant S as Windows Print Spooler

    C->>W: Scan QR -> GET /shop/{slug}
    C->>W: Upload PDF/Image -> POST /api/v1/documents/upload (Private Storage)
    C->>W: Configure Print -> POST /api/v1/orders/calculate (Server Pricing)
    C->>W: Confirm Order -> POST /api/v1/payments/create
    W->>R: Create Razorpay Order
    C->>R: Complete UPI / Card / NetBanking Payment
    R->>W: POST /api/v1/payments/webhook (HMAC Verified, Idempotent)
    W->>W: Mark Payment PAID & Create PrintJob (QUEUED)
    A->>W: Poll GET /api/v1/agent/jobs (Device Token Auth)
    A->>W: POST /api/v1/agent/jobs/{id}/accept (Get Signed Temp URL)
    A->>W: Download Document -> Validate PDF -> Submit to Spooler
    A->>S: pywin32 / Spooler Print
    A->>W: POST /api/v1/agent/jobs/{id}/status (SUBMITTED_TO_SPOOLER / COMPLETED)
    W-->>C: Live Order & Print Status Update
```

---

## 3. Multi-Tenancy & Security Boundaries

- **Strict Tenant Isolation:** Every shop-scoped table carries `shop_id`. Queries are scoped via `TenantScope` / Laravel Policies, and browser-supplied `shop_id` values are never trusted without verifying user ownership or staff membership (`shop_staff`).
- **Private Document Storage:** Uploaded customer files (PAN, Aadhaar, certificates, etc.) are stored outside `public/` on the `local` private disk. Access is granted only via short-lived signed URLs to authorized shop staff or the assigned Print Agent.
- **Retention & Cleanup:** A scheduled Laravel job deletes expired documents after the shop's configured `retention_hours` and logs deletion metadata in `document_processing_logs` without retaining file contents.
- **Authoritative Server-Side Pricing & Payment:** Prices are always computed by `PricingService` on the backend. Print jobs are created **only** after server-side Razorpay signature/webhook verification with idempotency keys (`payment_webhooks.event_id`).
- **Truthful Print Statuses:** `SUBMITTED_TO_SPOOLER` is distinct from `COMPLETED`. Hardware status falls back to `unknown` when a Windows printer driver does not expose physical telemetry.

---

## 4. Directory & Service Layer Design

- `app/Services/LicenseService.php` – Cryptographic license key generation, hashed secrets, device limits, offline grace tokens.
- `app/Services/PricingService.php` – Paper size, B&W/Color, single/double-sided sheet vs side math, coupons, taxes.
- `app/Services/DocumentService.php` – Private upload, MIME/magic-byte validation, PyMuPDF/PHP page inspection, retention cleanup.
- `app/Services/PaymentService.php` – Razorpay order creation, HMAC verification, webhook idempotency, refunds.
- `app/Services/PrintJobService.php` – Job state machine, agent assignment, retry/cancellation, duplicate prevention.
