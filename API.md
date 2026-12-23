# API Reference — DT Brand's & Jai Hanuman Tex

All endpoints live under `/api/` and primarily speak JSON. The current tree has
81 PHP files under `/api/`; nested routers and helper files are included in
that count, so this is not a count of independently callable routes. Every write endpoint is
guarded. Public catalogue reads are limited to published products with role-masked pricing;
private customer and operational reads require the appropriate session, owner, role, or admin guard.

## Conventions

- **Content type:** `application/json` responses (`api/cors.php` sets CORS + JSON headers).
- **Auth (admin):** `api/_guard.php` exposes `dt_api_require_admin()`; it fails
  **closed** with HTTP 401 JSON when the session is anonymous.
- **Auth (customer):** `api/auth/` issues and verifies sessions; rate limiting
  applies per action (see below).
- **Idempotency:** payment capture and order creation paths are idempotent
  (order number / event id dedup). Manual product and variant stock mutations
  require a 64-character hexadecimal `idempotency_key`; replays cannot apply a
  second stock delta.
- **Money:** amounts are INR; storage normalisation happens through `src/Money.php`.

## Endpoint Map

### Storefront reads & writes

| Endpoint                                                    | Methods                                                     | Guard                                                                                               | Purpose                                                                                                                                                                                                                                                     |
| ----------------------------------------------------------- | ----------------------------------------------------------- | --------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `api/products.php`                                          | GET, POST, PUT, DELETE                                      | Public shopper reads; admin reads require `products.view`; writes require granular admin permission | Product CRUD and role-priced listing/filtering. List GET defaults to `limit=50`, clamps to 1–100, accepts `offset` (0–1,000,000), and returns `count`, `total_count`, `limit`, `offset`, and `has_more`.                                                    |
| `api/search.php`                                            | GET                                                         | Public; admin-enriched reads require `products.view`                                                | Catalogue search                                                                                                                                                                                                                                            |
| `api/cart.php`                                              | GET, POST                                                   | Customer/session                                                                                    | Cart validation, live stock check, coupon application                                                                                                                                                                                                       |
| `api/wishlist.php`                                          | GET, POST                                                   | Customer/session; admin account reads require `customers.view` and writes require `customers.edit`  | Wishlist toggle & listing                                                                                                                                                                                                                                   |
| `api/coupons.php`                                           | GET, POST                                                   | Admin writes                                                                                        | Coupon CRUD + usage ledger                                                                                                                                                                                                                                  |
| `api/orders.php`                                            | GET, POST                                                   | Session/owner/admin; guest tracking is rate-limited and returns shipment fields only                | Order creation (transactional), listing, secure order tracking                                                                                                                                                                                              |
| `api/auth.php` + `api/auth/`                                | POST for changes; GET for reads                             | Rate-limited auth; customer session + CSRF for preference writes                                    | register / login / logout / forgot / reset / OTP; authenticated customer WhatsApp marketing preference read/update                                                                                                                                          |
| `api/payment/create_order.php`, `api/payment/verify.php`    | POST                                                        | CSRF + order owner/guest session; admin payment actions require `payments.approve`                  | Current payment initialization and verification; matches provider amount and currency to the saved payment intent before committing captures and inventory updates                                                                                          |
| `api/payments/upi_status.php`                               | GET                                                         | Order owner/guest session; admin reads require `payments.view`                                      | Read-only payment-status polling                                                                                                                                                                                                                            |
| `api/payments.php`                                          | GET; legacy writes return 410                               | Public, configured checkout methods by `channel`                                                    | Lists active gateways supported by checkout with safe public config; unsupported wallet/bank-transfer entries and hardcoded account details are omitted. Invalid channels return 400. Legacy `create_order`, `verify_signature`, and `cod_init` return 410. |
| `api/shipping.php`                                          | GET, POST                                                   | Mixed                                                                                               | Zones, rates, pincode serviceability                                                                                                                                                                                                                        |
| `api/reviews.php`                                           | GET, POST                                                   | Moderated                                                                                           | Verified-buyer reviews                                                                                                                                                                                                                                      |
| `api/content.php`                                           | GET                                                         | Public                                                                                              | CMS hydration (banners, sliders, collections)                                                                                                                                                                                                               |
| `api/settings.php`                                          | GET, POST                                                   | Admin                                                                                               | Runtime settings                                                                                                                                                                                                                                            |
| `api/whatsapp.php`                                          | GET reads; link generation accepts GET or POST; POST writes | Public info/link generation; admin RBAC for CRM data and template/status writes, with CSRF on POST  | WhatsApp contact links, opt-in-only promotional audiences, templates/leads, and CRM management. Provider dispatch and gateway health are explicitly unavailable until configured (503); no message is reported as sent.                                     |
| `api/pricing.php`                                           | GET                                                         | Tiered                                                                                              | Tier-aware price matrix                                                                                                                                                                                                                                     |
| `api/wholesale.php`, `api/reseller.php`, `api/retailer.php` | GET, POST                                                   | Role-gated                                                                                          | Channel portals' data                                                                                                                                                                                                                                       |
| `api/customers.php`                                         | GET, POST, PUT, DELETE                                      | Admin                                                                                               | Customer CRM CRUD                                                                                                                                                                                                                                           |
| `api/customer_addresses.php`, `api/customer_notes.php`      | GET, POST                                                   | Admin/owner                                                                                         | Address book, CRM notes                                                                                                                                                                                                                                     |
| `api/upload.php`                                            | POST                                                        | Admin                                                                                               | Media uploads (extension + MIME validated)                                                                                                                                                                                                                  |
| `api/download_product_media.php`                            | GET                                                         | Public products; trade-only products require an eligible role                                       | Product media download; ZIP packaging is limited to public image paths or pinned public HTTPS media                                                                                                                                                         |

### Admin operations (all `dt_api_require_admin()`)

| Endpoint                                                     | Purpose                                                                                                                                                                                                                                                                                                                                                                            |
| ------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `api/admin_security.php`                                     | Roles, permissions, active sessions                                                                                                                                                                                                                                                                                                                                                |
| `api/audit.php`                                              | GET: audit query/export; POST: custom event append or retention purge (CSRF protected; custom append and purge are Super Admin only)                                                                                                                                                                                                                                               |
| `api/db_audit.php`                                           | Retired legacy schema seeder; returns HTTP 410                                                                                                                                                                                                                                                                                                                                     |
| `api/reports.php`                                            | Analytics + CSV export studio                                                                                                                                                                                                                                                                                                                                                      |
| `api/notifications.php`                                      | Multi-channel notification queue, DLQ retry                                                                                                                                                                                                                                                                                                                                        |
| `api/integrations.php`                                       | GET: integration reads and safe diagnostics; POST: connection-test request, toggle, or masked config save (CSRF protected)                                                                                                                                                                                                                                                         |
| `api/payment/admin_save.php`                                 | POST only; gateway configuration requires Integrations permission and CSRF                                                                                                                                                                                                                                                                                                         |
| `api/payment/test_webhook.php`                               | POST only; retired simulation route returns 501 and never creates payment records                                                                                                                                                                                                                                                                                                  |
| `api/system/backup.php`                                      | GET: list/download verified snapshots; POST: create/verify snapshots (CSRF protected, Super Admin only); download/verify require a canonical snapshot basename                                                                                                                                                                                                                     |
| `api/backup_download.php`                                    | GET only; verified SQL snapshot download for Super Admin                                                                                                                                                                                                                                                                                                                           |
| `api/system.php` / `api/db_optimize.php` / `api/db_sync.php` | System changes and database operations are Super Admin/CSRF gated; feature, cron, and maintenance toggles require explicit boolean/0/1 state; System Governance text inputs and GET filters reject malformed shapes before dispatch; dangerous system actions require password re-authentication, limited to five checks per admin/IP in 15 minutes; database sync remains retired |
| `api/developer.php`                                          | Webhook queue, HMAC test tool, event replay                                                                                                                                                                                                                                                                                                                                        |
| `api/users.php`                                              | Compatibility route for admin account management; mutations use the shared security manager for validation, audit events, last-Super-Admin protection, and session revocation                                                                                                                                                                                                      |
| `api/attributes.php`, `api/brands.php`, `api/categories.php` | Catalogue metadata CRUD; admin attribute reads require `products.view`, mutations use granular product permissions                                                                                                                                                                                                                                                                 |
| `api/variants.php`                                           | Variant CRUD and stock/price updates; stock-changing create, save, matrix, and bulk actions require a 64-character hexadecimal `idempotency_key`. Existing saves that omit `stock_qty` preserve the saved variant quantity.                                                                                                                                                        |
| `api/seed_demo_catalog.php`                                  | Retired; returns HTTP 410 and does not seed production data                                                                                                                                                                                                                                                                                                                        |

### Health & webhooks

| Endpoint                                                         | Guard                                                              | Purpose                                                                                                                |
| ---------------------------------------------------------------- | ------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------- |
| `api/health.php`, `api/db_health.php`                            | Admin; DB health is read-only                                      | Liveness + schema diagnostics                                                                                          |
| `api/webhooks/razorpay.php`                                      | HMAC-SHA256 vs `RAZORPAY_WEBHOOK_SECRET`, idempotent on event id   | Payment capture → stock decrement                                                                                      |
| `api/webhooks/cashfree.php`, `api/payments/cashfree_webhook.php` | Raw-body HMAC-SHA256/Base64 signature; timestamp and replay ledger | Matching capture settles once; mismatched or additional captures are recorded for reconciliation without stock changes |
| `api/webhooks/delhivery.php`, `bluedart.php`, `tci.php`          | Signature/secret verify                                            | Courier status ingest                                                                                                  |
| `api/webhooks/whatsapp.php`                                      | Meta signature verify                                              | WhatsApp status ingest                                                                                                 |

## Rate Limits (`api/auth/index.php`)

| Action            | Attempts | Window     |
| ----------------- | -------- | ---------- |
| `login`           | 5        | 15 minutes |
| `admin_login`     | 5        | 15 minutes |
| `register`        | 3        | 60 minutes |
| `forgot_password` | 2        | 60 minutes |
| `reset_password`  | 3        | 60 minutes |

The router calls the global `\RateLimiter` class explicitly. Keep this aligned
with `src/RateLimiter.php`, which intentionally has no namespace.

## Response Envelope

```json
{
  "status": "success",
  "message": "Order ORD-2026-000123 created.",
  "data": { "order_number": "ORD-2026-000123", "whatsapp_url": "https://wa.me/..." }
}
```

Errors use `status: "error"` with an appropriate HTTP code (400 validation,
401 unauthenticated, 403 forbidden, 404 missing, 409 conflict, 500 server,
501 not implemented, 502 invalid upstream response, 503 unavailable or retryable
provider failure). Payment verification uses 409 for order/payment conflicts,
502 when a provider returns an invalid success payload, and 503 when provider
credentials or a transient provider request prevent verification. Endpoints
that genuinely cannot complete log to the issues file and return **501**.

## Example: Create an Order

```bash
curl -X POST https://jaihanumantex.in/api/orders.php \
  -H "Content-Type: application/json" \
  -b "PHPSESSID=<session>" \
  -d '{
    "action": "create",
    "customer_name": "Aarav Sharma",
    "customer_phone": "9876543210",
    "items": [ { "sku": "SAR-SLK-001", "qty": 2 } ],
    "payment_method": "upi"
  }'
```

The server resolves prices from the session tier (**never** from the payload),
validates stock, writes `orders` + `order_items` inside a transaction, and
returns the order number plus the WhatsApp receipt URL.
