# PrintKaro – Database Schema & ER Diagram

**Database Engine:** MySQL 8.0+ / MariaDB 10.4+ (`utf8mb4_unicode_ci`)

---

## Entity-Relationship Diagram (Mermaid)

```mermaid
erDiagram
    roles ||--o{ role_permissions : has
    permissions ||--o{ role_permissions : assigned_to
    roles ||--o{ users : defines

    users ||--o{ shops : owns
    users ||--o{ shop_staff : assigned
    shops ||--o{ shop_staff : employs
    shops ||--|| shop_settings : configures
    shops ||--o{ customers : serves

    license_plans ||--o{ subscriptions : defines
    shops ||--o{ subscriptions : subscribes
    shops ||--o{ licenses : holds
    license_plans ||--o{ licenses : governs
    licenses ||--o{ license_devices : authorizes
    licenses ||--o{ license_activations : logs
    licenses ||--o{ license_renewals : renews
    licenses ||--o{ license_events : records

    shops ||--o{ print_agents : runs
    license_devices ||--o| print_agents : binds
    print_agents ||--o{ agent_heartbeats : sends
    shops ||--o{ printers : owns
    print_agents ||--o{ printers : manages
    printers ||--|| printer_capabilities : exposes

    shops ||--o{ pricing_rules : defines
    shops ||--o{ services : offers
    shops ||--o{ coupons : issues

    shops ||--o{ documents : stores
    customers ||--o{ documents : uploads
    documents ||--o{ document_pages : contains
    documents ||--o{ document_previews : renders

    shops ||--o{ orders : receives
    customers ||--o{ orders : places
    orders ||--o{ order_items : contains
    order_items ||--|| order_settings : configures
    orders ||--o{ order_status_logs : tracks

    orders ||--o{ payments : paid_via
    payments ||--o{ payment_webhooks : triggers
    payments ||--o{ refunds : refunded_via
    orders ||--o| invoices : generates
    shops ||--o{ transactions : records

    orders ||--o{ print_jobs : creates
    printers ||--o{ print_jobs : executes
    print_agents ||--o{ print_jobs : processes
    print_jobs ||--o{ print_job_logs : logs
```

---

## Table Groups

### 1. CORE
- `users`: id, name, email, phone, password, role_id, current_shop_id, is_active, last_login_at, timestamps
- `roles`: id, name, slug (`super_admin`, `shop_owner`, `shop_manager`, `shop_operator`, `customer`), description, timestamps
- `permissions`: id, name, slug, group, timestamps
- `role_permissions`: id, role_id, permission_id
- `shops`: id, owner_id, name, slug, mobile, email, address, city, district, state, pin_code, gst_number, logo_path, qr_code_token, qr_enabled, qr_scans_count, opening_hours (json), status (`active`, `suspended`, `pending`), timestamps, softDeletes
- `shop_staff`: id, shop_id, user_id, role_id, is_active, permissions_override (json), timestamps
- `shop_settings`: id, shop_id, auto_approve_jobs, auto_print_enabled, max_file_size_mb, retention_hours, minimum_order_amount, currency, tax_percentage, timestamps
- `customers`: id, shop_id, user_id (nullable for guest), name, mobile, email, total_orders, total_spent, timestamps

### 2. LICENSE & SUBSCRIPTION
- `license_plans`: id, name, slug, description, price_monthly, price_quarterly, price_half_yearly, price_annual, max_devices, max_printers, max_storage_mb, max_monthly_orders, features (json), is_active, timestamps
- `subscriptions`: id, shop_id, plan_id, billing_cycle, amount, status, starts_at, ends_at, auto_renew, timestamps
- `licenses`: id, license_code (`PK-2026-00001`), license_key_hash, shop_id, plan_id, subscription_id, type, status (`ACTIVE`, `EXPIRED`, `SUSPENDED`, `REVOKED`, `PENDING_ACTIVATION`), max_devices, max_printers, max_storage_mb, max_monthly_orders, offline_grace_hours, issued_at, expires_at, timestamps
- `license_devices`: id, license_id, shop_id, device_uid, device_name, os_info, token_hash, status (`active`, `revoked`, `deactivated`), last_seen_at, activated_at, timestamps
- `license_activations`: id, license_id, device_id, ip_address, action, details (json), created_at
- `license_renewals`: id, license_id, plan_id, previous_expires_at, new_expires_at, amount, renewed_by, created_at
- `license_events`: id, license_id, event_type, actor_id, metadata (json), created_at

### 3. PRINTER & AGENT
- `print_agents`: id, shop_id, license_device_id, name, version, status (`online`, `offline`), last_heartbeat_at, ip_address, system_info (json), timestamps
- `agent_heartbeats`: id, print_agent_id, cpu_percent, memory_percent, active_jobs_count, printers_snapshot (json), created_at
- `printers`: id, shop_id, print_agent_id, name, driver_name, port_name, is_default, status (`online`, `offline`, `error`, `unknown`), is_enabled, timestamps
- `printer_capabilities`: id, printer_id, supports_color, supports_duplex, supported_paper_sizes (json), max_dpi, raw_capabilities (json), timestamps

### 4. DOCUMENT
- `documents`: id, shop_id, customer_id, original_name, stored_path, mime_type, file_size_bytes, file_hash, page_count, status, expires_at, deleted_at, timestamps
- `document_pages`: id, document_id, page_number, width_pt, height_pt, orientation
- `document_previews`: id, document_id, page_number, preview_path, timestamps
- `document_processing_logs`: id, document_id, step, status, message, created_at

### 5. PRICING
- `pricing_rules`: id, shop_id, printer_id (nullable), paper_size, print_mode (`bw`, `grayscale`, `color`), print_side (`single`, `double`), price_per_side, price_per_sheet, min_pages, is_active, timestamps
- `services`: id, shop_id, name, description, price, charge_type (`fixed`, `per_page`, `per_copy`), is_active, timestamps
- `coupons`: id, shop_id, code, discount_type (`percent`, `fixed`), discount_value, min_order_amount, max_uses, used_count, expires_at, is_active, timestamps
- `discounts`: id, shop_id, name, type, value, conditions (json), is_active, timestamps
- `tax_settings`: id, shop_id (nullable for platform default), name, rate_percent, is_inclusive, is_active, timestamps

### 6. ORDER & PAYMENT
- `orders`: id, order_number, shop_id, customer_id, coupon_id, subtotal, discount_amount, tax_amount, total_amount, currency, status, payment_status, source (`qr_portal`, `manual`), timestamps
- `order_items`: id, order_id, document_id, printer_id, service_id, pages_count, copies, sheets_count, printed_sides_count, unit_price, total_price, timestamps
- `order_settings`: id, order_item_id, paper_size, print_mode, print_side, page_range, orientation, scaling, copies, timestamps
- `order_status_logs`: id, order_id, from_status, to_status, changed_by, note, created_at
- `payments`: id, order_id, shop_id, gateway (`razorpay`), gateway_order_id, gateway_payment_id, amount, currency, status, method, signature_verified, paid_at, timestamps
- `payment_webhooks`: id, gateway, event_id, event_type, payload (json), signature, processed, processed_at, created_at
- `refunds`: id, payment_id, order_id, shop_id, gateway_refund_id, amount, reason, status, initiated_by, processed_at, timestamps
- `invoices`: id, invoice_number, shop_id, order_id, subscription_id, subtotal, tax_amount, total_amount, issued_at, timestamps
- `transactions`: id, shop_id, order_id, payment_id, type (`credit`, `debit`, `refund`), amount, description, balance_after, created_at

### 7. PRINT JOB
- `print_jobs`: id, job_uid, shop_id, order_id, order_item_id, customer_id, document_id, device_id, printer_id, payment_id, status, priority, pages_count, copies, configuration (json), spooler_job_id, attempts, failure_reason, queued_at, started_at, completed_at, timestamps
- `print_job_logs`: id, print_job_id, status, message, metadata (json), created_at

### 8. SYSTEM
- `notifications`: id, user_id, shop_id, type, title, body, data (json), read_at, timestamps
- `activity_logs`: id, user_id, shop_id, action, subject_type, subject_id, properties (json), ip_address, created_at
- `system_settings`: id, key, value, group, is_encrypted, timestamps
- `support_tickets`: id, shop_id, user_id, subject, message, status, priority, timestamps
- `audit_logs`: id, actor_id, actor_role, event, auditable_type, auditable_id, old_values (json), new_values (json), ip_address, user_agent, created_at

### 9. SMART DUPLEX PRINTING
- `duplex_profiles`: id, shop_id, printer_id, duplex_mode (`disabled`, `auto_duplex`, `manual_duplex`), manual_duplex_enabled, paper_orientation (`portrait`, `landscape`), feed_orientation (`face_up`, `face_down`), feed_edge (`top_edge_first`, `bottom_edge_first`), binding_edge (`long_edge`, `short_edge`), even_page_order (`normal`, `reverse`), paper_size, input_tray, reinsertion_instructions, manual_handling_charge, calibration_status (`not_calibrated`, `calibration_pending`, `calibration_successful`, `calibration_failed`), calibration_verified_at, timestamps
- `duplex_jobs`: id, shop_id, print_job_id, printer_id, duplex_mode, total_pages, total_sheets, first_pass_status, second_pass_status, operator_confirmation, confirmed_at, current_stage, timestamps
- `duplex_job_logs`: id, duplex_job_id, pass_number, status, error_message, created_at

### 10. LICENSE TRANSFER & DEVICE MIGRATION
- `license_transfer_requests`: id, uuid, license_id, shop_id, old_device_id, old_device_name_snapshot, old_device_uid_snapshot, requested_device_name, requested_device_metadata (json), transfer_type, reason, additional_notes, supporting_document_path, status, is_emergency, admin_override, requested_at, reviewed_at, reviewed_by, approval_note, rejection_reason, info_request_note, completed_at, new_device_id, new_device_name_snapshot, new_device_uid_snapshot, authorization_token_hash, authorization_expires_at, authorization_used_at, failed_activation_count, last_activation_error, timestamps
