# PrintKaro – Database Architecture & ER Diagram

See also [DATABASE_SCHEMA.md](../DATABASE_SCHEMA.md) for the quick reference table list.

## Complete Migration Order (Dependency-Safe)

1. `0001_01_01_000000_create_users_table` (Laravel core)
2. `2026_11_30_100001_create_roles_and_permissions_tables` (`roles`, `permissions`, `role_permissions`)
3. `2026_11_30_100002_add_role_and_status_to_users_table` (`users` RBAC columns)
4. `2026_11_30_100003_create_system_settings_and_audit_logs_tables` (`system_settings`, `audit_logs`)
5. `2026_11_30_100004_create_multi_tenant_core_tables` (`shops`, `shop_staff`, `shop_settings`, `customers`, `users.current_shop_id`)
6. `2026_11_30_100005_create_license_and_subscription_tables` (`license_plans`, `subscriptions`, `licenses`, `license_devices`, `license_activations`, `license_renewals`, `license_events`)
7. `2026_11_30_100006_create_printer_and_agent_tables` (`print_agents`, `agent_heartbeats`, `printers`, `printer_capabilities`)
8. `2026_11_30_100007_create_pricing_and_document_tables` (`pricing_rules`, `services`, `coupons`, `discounts`, `tax_settings`, `documents`, `document_pages`, `document_previews`, `document_processing_logs`)
9. `2026_11_30_100008_create_order_and_payment_tables` (`orders`, `order_items`, `order_settings`, `order_status_logs`, `payments`, `payment_webhooks`, `refunds`, `invoices`, `transactions`)
10. `2026_11_30_100009_create_print_jobs_and_system_tables` (`print_jobs`, `print_job_logs`, `notifications`, `activity_logs`, `support_tickets`)

## Key Integrity & Indexing Guarantees
- All tenant tables include `shop_id` with foreign key constraints and composite indexes on `(shop_id, status)` / `(shop_id, created_at)` for fast dashboard queries.
- `payment_webhooks.event_id` has a `UNIQUE` index to guarantee idempotent webhook processing.
- `licenses.license_code` and `print_jobs.job_uid` and `orders.order_number` and `invoices.invoice_number` have `UNIQUE` indexes.
- `licenses.license_key_hash` and `license_devices.token_hash` store SHA-256 hashes — raw secret keys/tokens are never persisted in plaintext.
