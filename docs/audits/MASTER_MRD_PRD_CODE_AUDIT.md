# DT Brand’s & Jai Hanuman Tex — Master MRD, PRD, and Code Audit

**Audit date:** 12 December 2026; follow-up entries current through 23 December 2026<br>
**Workspace reviewed:** `arniya` PHP/MySQL commerce project<br>
**Status:** Local source audit completed; production integrations require credential rotation and a controlled staging/live verification window.

## 1. Executive summary

This repository is a broad commerce and CRM application, not only a storefront. It contains retail and B2B portals, a large admin console, payment and shipping integrations, WhatsApp CRM, operational reports, 65 SQL migrations, and 88 API PHP files. The tracked-source inventory as of 23 December 2026 contains 681 PHP files, 98 JavaScript files, 64 CSS files, and 345 PHP files under `admin/` (plus 62 admin JavaScript and 53 admin CSS files).

### Work completed during this audit

- Aligned persisted customer account types with the database enum. Application role `customer` now maps to persisted type `retail`; the admin create form and customer API use the same contract.
- Fixed the authentication sub-router’s rate limiter namespace mismatch. It referenced `DTBrand\RateLimiter` although the class is global; it now calls `\RateLimiter`.
- Expanded SQLite customer test schemas to include business/KYC fields selected by `CustomerManager::getById()` and fixed the admin suite’s address test to resolve a valid customer id.
- Removed the fabricated default pincode from customer profile reads.
- Disabled public HTTP execution of the master specification script and blocked reset/direct-installer/spec scripts in `.htaccess`.
- Replaced legacy remote database probe/schema patch scripts that embedded credentials and performed public HTTP temporary-script operations with disabled safe stubs.
- Made the deployment helper dry-run by default, FTPS-only, environment-secret based, scoped to an explicit target, and confirmation gated.
- Removed a seeded administrator password from README, corrected stale repository/`Shared/` architecture claims, and updated API documentation about the rate limiter.
- Added `.gemini/` to `.gitignore` because local chat attachments may contain secrets or private account screenshots.
- Removed hardcoded database and administrator passwords, fallback production database identities, and legacy owner phone aliases from runtime paths; database connections now use one configured host/database and admin login fails closed when the account database is unavailable.
- Removed fixed password bypasses from dangerous-operation re-authentication and added verification against active `users` hashes.
- Retired legacy database schema seeder/audit and demo-catalog endpoints with HTTP 410 responses. Replaced `api/db_health.php` with an admin-only read-only GET diagnostics endpoint.
- Disabled legacy plaintext FTP deployment scripts. Backups now fail instead of writing a fake structural snapshot when MySQL is unavailable.
- Report sample metrics are confined to explicitly opted-in CLI tests; sample system logs were removed. SystemManager no longer reports mock database health, fake table counts, applied migrations based on source files, successful simulated cron/feature-flag writes, or always-operational payment gateways. System pages display a database-unavailable notice; backups and migration records are marked unverified unless backed by a ledger/probe. Production profit/COGS and product/inventory cost margins now show unavailable because the schema has no actual purchase-cost/expense ledger; billed revenue remains visible.
- Customer CRM exports now require a persistent metadata-only audit event before generating files, prevent duplicate browser submissions, and avoid placing customer identifiers in audit payloads.

### Verification results

- `php scripts/lint-all.php`: **681 project PHP files, 0 syntax errors** after excluding ignored generated build snapshots; the script previously scanned 2,250 files, including 1,569 generated copies under `build/`.
- Standalone suite batch: **25 test scripts completed with no reported failures** (rerun after the latest admin hardening). The reports suite now has 145 passing assertions, including production demo/P&L suppression. This includes assertions around auth/security, API guards, customer management, orders, cart/stock, pricing, payments, shipping, marketing, reports, admin sections, and WhatsApp. These are local test runs; they do not prove third-party production credentials or provider webhooks are operational.
- `tests/test_admin_suite_comprehensive.php`: **160 passed, 0 failed** after fixture and address-id fixes.
- Python syntax compilation passed for the deployment helper and the three disabled remote patch/probe scripts.
- `git diff --check` passed after whitespace cleanup.

### Important limitation

No live production database, payment, shipping carrier, WhatsApp, Cloudflare, FTP, or browser flow was accessed or changed for this audit. `vendor/` and `node_modules/` are absent, so PHPUnit, PHPStan, PHP CS Fixer, and JS package-based checks could not be run. There is no production-safe evidence here for payment capture, stock mutation, real user/admin session behavior, provider callback signatures, or rendered UI behavior on mobile devices.

## 2. MRD — Market Requirements Document

### 2.1 Product purpose

Operate a textile/ethnic fashion commerce business through one platform that serves direct retail shoppers and trade partners, supports sales staff/admin operations, tracks fulfilment and money, and offers assisted ordering via WhatsApp.

### 2.2 Customer and operator segments

| Segment         | Need                                                                    | Product capability                                                              |
| --------------- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| Retail shopper  | Discover products, see retail price, buy small quantities, track orders | Storefront, search, product detail, cart, checkout, account, wishlist, tracking |
| Retailer        | Trade pricing and MOQ rules                                             | Retailer portal, role-gated catalog/pricing, orders                             |
| Wholesaler      | Bulk pricing, business identity/KYC, credit visibility                  | Wholesale portal, CRM type, business fields, orders and ledger                  |
| Reseller        | Reseller pricing, referred customers, commission/wallet information     | Reseller portal and customer CRM helpers                                        |
| Admin/operator  | Maintain catalog, customers, orders, payments, shipping, content        | Admin console and guarded APIs                                                  |
| Finance/support | Reconcile transactions, refund, resolve delivery/customer issues        | Payment/reconciliation, audit, order, notification, and shipping tools          |

### 2.3 Business objectives and measurable outcomes

- Keep catalog, pricing, stock, and checkout data consistent across each sales channel.
- Prevent unauthorized access to trade prices, customer records, admin actions, and payment state changes.
- Make orders traceable from creation to delivery, refund, or return with audit history.
- Reduce manual operations through carrier/payment callbacks and notifications.
- Keep analytics truthful: every displayed business amount must be traceable to persisted production records or visibly labelled demo data.

Suggested launch KPIs: checkout completion rate; payment success and reconciliation rate; stock mismatch rate; order fulfilment SLA; cancellation/refund rate; B2B onboarding/KYC conversion; support response time; API error rate; and percentage of report metrics traceable to source queries.

### 2.4 Market-level constraints

- INR is the transaction currency. GST, shipping, discounts, returns, and gateway fees require one documented rounding policy.
- PII (phone, address, GST/PAN, orders) must be visible only to the account owner or authorized staff.
- External providers can be unavailable; the storefront must fail clearly and never report fake payment success.
- The project’s UI standard requires responsive desktop/tablet/mobile behavior, SVG icons, styled controls, and clear loading/error/empty states.

## 3. PRD — Product Requirements Document

### 3.1 Core modules and expected behavior

| Module                 | User capability                                           | Required acceptance behavior                                                                                        |
| ---------------------- | --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Storefront/home        | Browse campaigns, categories, curated products            | Published content only; links work; responsive and keyboard usable                                                  |
| Catalog/search         | Filter/search products and categories                     | Server-side validation, stable pagination, truthful empty state, no hidden trade-price leakage                      |
| Product detail         | View media, sizes/variants, availability, role price      | Variant selection affects SKU/stock/price correctly; unavailable variants cannot be ordered                         |
| Account/auth           | Register, sign in/out, recover password, address book     | Rate limited, session regenerated, CSRF protected mutations, generic recovery response, ownership checks            |
| Cart/wishlist          | Add/update/remove items, apply coupon, save products      | Revalidate current stock/price/coupon server-side at checkout; idempotent mutations where retried                   |
| Checkout/order         | Select address/shipping/payment and place order           | Transactional order + line snapshot; server-derived price and customer role; duplicate request safe                 |
| Payments               | UPI, Razorpay, Cashfree, COD, WhatsApp handoff            | Provider signature verified; amount/currency/order match; webhook replay safe; payment and stock transaction atomic |
| Inventory              | Adjust stock and view ledger/low stock                    | Every adjustment has actor/reason/reference; concurrent checkout cannot oversell                                    |
| B2B/CRM                | Create, classify, review KYC, manage notes/tags/segments  | DB enum contract shared by UI/API/domain; KYC changes audited; permissions by role                                  |
| Order operations       | Search, status, invoice, packing, shipment, return/refund | Legal state transitions only; actor/time/reason retained; refund reconciliation is explicit                         |
| Shipping               | Configure zones/rates/carriers and track events           | Serviceability and charges deterministic; webhook authenticity and duplicate handling enforced                      |
| Reviews                | Submit and moderate reviews                               | Verified-purchase policy enforced; moderation history retained                                                      |
| CMS/marketing          | Manage banners, collections, coupons, SEO and campaigns   | Publish/expiry validation; coupon limits and usage atomic; public output escaped                                    |
| Notifications/WhatsApp | Templates, leads, messages and delivery updates           | Provider status is explicit; retry/dead-letter behavior observable; no fake “sent” status                           |
| Admin/security         | Manage staff, roles, sessions, audit                      | Deny by default; CSRF on every mutation; permission check server-side on each endpoint                              |
| Reports/system         | Business summaries, health, backups, feature flags        | Production reports never blend mock data; health checks are read-only unless specifically protected                 |

### 3.2 Roles and authorization model

- **Anonymous:** public pages, public product/catalogue reads, sign-in/register, public enquiry handoff.
- **Customer:** own account, addresses, cart, wishlist, orders, reviews; cannot choose their persisted trade role or arbitrary price tier.
- **Retailer / wholesaler / reseller:** customer-owned functions plus their own portal data; authorized pricing is derived from the authenticated account record, never a client-supplied role field.
- **Admin/staff:** only the actions granted by the server-side role/permission matrix. UI hiding is not authorization.
- **Super admin:** security, high-impact settings, credentials, account provisioning, migration/backup controls with explicit audit trail.

### 3.3 API contract requirements

- JSON envelope and HTTP status must agree; validation errors are 400, unauthenticated 401, forbidden 403, missing 404, conflicts 409, provider failures 502/503, and unexpected errors 500.
- Mutating requests require CSRF/session protection where browser-authenticated and idempotency keys for order/payment effects.
- Never accept client amount, user id, role, payment status, stock count, or discount total as authority.
- Validate request schema, maximum lengths, enum values, numeric bounds, content type, and HTTP method.
- Webhooks verify raw-body signatures before parsing trusted events; enforce event idempotency and order/amount/currency correlation.
- CORS allows only configured origins. Do not emit permissive credentialed CORS.

### 3.4 Database requirements

- Migrations are additive/re-runnable where possible, ordered, backed up, and tested on a copy of the current production schema before production.
- Foreign keys, unique keys, indexes, and transaction boundaries protect customer/order/payment/stock data.
- Money uses integer minor units or fixed-precision decimal through a single Money abstraction; never floating point as the authoritative stored amount.
- Schema snapshots, migration history, and runtime code must agree on every selected/inserted column and enum.
- Sensitive data retention and deletion rules must cover addresses, identity fields, payment references, and audit logs.

## 4. Codebase map and module inventory

### 4.1 User-facing route families

- Root storefront: `index.php`, `shop.php`, `product.php`, `cart.php`, `checkout.php`, `wishlist.php`, `account.php`, `track.php`.
- Content and policy: `about-us.php`, `contact.php`, `shipping.php`, `privacy.php`, `terms.php`, `sitemap.php`.
- Trade portals: `wholesale.php`, `retailer.php`, `reseller.php`.
- Admin entry and management: `admin/` (catalogue, CMS, customers, developer, integrations, inventory, marketing, media, notifications, orders, payments, pricing, products, reports, reviews, shipping, system, users, WhatsApp).
- Shared compatibility includes: `Shared/` houses account/cart/checkout and UI partials; this is a second PHP tree and must be treated as legacy/reusable code until call sites are mapped.

### 4.2 Admin module inventory

`admin/` has 345 PHP files, with 62 JavaScript files and 53 CSS files. Top-level modules present: assets, audit, catalogue, CMS, components, customers, dashboard, developer, integrations, inventory, login, marketing, media, notifications, orders, payments, pricing, products, reports, reviews, settings, shipping, system, users, and WhatsApp. Most large areas also have reusable components and module-specific JS/CSS. The existing broad page count makes a page-by-page interactive test matrix a release requirement.

### 4.3 API inventory by domain

81 PHP files are under `api/` (includes helper and index/router files). Domains present: auth, cart, categories, customers, media, notifications, orders, payment/payments, products, reseller, retailer, shipping, system, webhooks, WhatsApp, wholesale, wishlist, plus audit, attributes, brands, coupons, content, developer, integrations, pricing, reports, settings, users, variants, health, DB health/maintenance, and uploads. See `API.md` for the maintained high-level contract; reconcile it whenever a route or auth policy changes.

### 4.4 Domain logic and data

Key services in `src/`: `Auth`, `Database`, `ProductCatalog`, `PricingCalculator`, `Money`, `CartManager`, `CheckoutManager`, `OrderManager`, `PaymentManager`, `InventoryManager`, `CustomerManager`, `DiscountEngine`, `ReviewManager`, `WishlistManager`, `Shipping`-related APIs, `AuditManager`, `ReportManager`, `NotificationManager`, `IntegrationManager`, `AdminSecurityManager`, `DeveloperManager`, and `SystemManager`.

Schema inputs include `database/schema.sql`, `database/arniya_master_production.sql`, `database/seeders.sql`, and **29** ordered migration files. Migrations cover initial/full schema reconciliation, brands/admin, payment/webhooks, product pricing, inventory ledger, coupons/audit, shipping, payment admin, marketing/content, reviews, notifications, integrations, returns/reports, permissions, activity logs, system governance, developer/webhook queue, price history, idempotency, subcategories, B2B KYC/reseller CRM, variant/content sync, and coupon columns.

## 5. Audit findings and changes

### P0 — before any deployment or provider credential reuse

1. **Credential exposure and rotation:** historical project instructions/screenshots included sensitive service credentials and an API token. Documentation was scrubbed and local `.gemini/` attachments are ignored. Treat any credential visible in screenshots or previously committed text as compromised: revoke/rotate it at the provider, check repository history and deployment logs, and store replacements in the host secret store. This audit intentionally does not repeat the values.
2. **Production deployment safety:** legacy helpers had embedded credentials, plaintext FTP behavior, broad file inclusion, and deployment of installer/test artifacts. Plaintext FTP scripts now stop; the remaining helper is dry-run-first FTPS using environment secrets and explicit target confirmation. It has not been run against production.
3. **Remote schema patch utilities:** previous scripts uploaded temporary public PHP probes and ran remote schema operations. These have been disabled. Use reviewed migrations through an authenticated maintenance workflow only.
4. **Reports and system diagnostics:** report demo fixtures are enabled only for CLI tests when `APP_ENV=testing` and `DT_ENABLE_DEMO_REPORTS=true`; web requests never receive them. Profit/COGS and product/inventory cost margins show unavailable until actual cost and expense ledgers exist. SystemManager reads now return empty/unknown when data is unavailable and reject writes without a database; System admin pages show the outage state. Backup hashes plus restore, provider reachability, scheduler execution and audit-log persistence still need live verification.
5. **Legacy schema write endpoints:** database health is read-only and the old audit/seeder endpoints return HTTP 410. Check no external automation still relies on those endpoints.

### P1 — correctness/security release gate

1. **Customer type contract fixed:** `customers.type` migration enum is `retail`, `retailer`, `wholesale`, `reseller`, while a UI/API path accepted `customer`. `CustomerManager` and `api/customers.php` now normalize the app alias `customer` to `retail`; admin create form now persists `retail`. Invalid values fail validation.
2. **Customer detail test fixture fixed:** `CustomerManager::getById()` reads business/KYC columns. SQLite fixtures now include those columns; comprehensive admin test also chooses an existing address owner rather than assuming customer id 1.
3. **Authentication router namespace and route coverage fixed:** `api/auth/index.php` calls the global `RateLimiter`; direct route tests now exercise registration, customer/admin login failures, unauthenticated profile/password updates, forgot/reset validation, logout/admin logout, plus the existing POST/CSRF gates.
4. **Registration approval and guest-record claiming fixed:** wholesale/reseller signups now persist as pending with pending KYC and do not create sessions; retail signup remains active. Re-registering a pending trade account does not log it in, passwordless guest rows cannot be claimed through public registration, and database-unavailable registration fails closed. Signup pages report approval status without caching a logged-in browser profile. Focused PHPUnit execution remains unavailable because this checkout has no installed PHPUnit binary.
5. **Trade KYC approval gate fixed:** the pending queue covers business accounts and exposes an explicit admin KYC review action. Trade accounts created through CRM are held pending; both status activation and role promotion require persisted `kyc_status=verified`. Revoking verification from an active trade account returns it to pending or suspends it on rejection. API writes remain behind customer edit permission and CSRF checks.
6. **Retailer role and signup identity aligned:** the storefront prices retailer accounts through a B2B channel, so retailer signups now enter the same KYC queue as wholesale/reseller accounts. Login and duplicate-registration paths reject active business rows whose KYC is not verified. Both registration forms collect a business name and at least one valid GSTIN/PAN; values are normalized and stored for admin review.
7. **Admin CRM identity parity fixed:** manual customer create/edit now persists business name, GSTIN and PAN; trade records created from CRM remain pending with pending KYC and appear in the same review queue.
8. **Stale API/session KYC access closed:** the shared active-customer API resolver, strict customer guard, and server-rendered session refresh now require verified KYC for business roles. An active status alone can no longer retain B2B pricing or API access after verification is missing or revoked.
9. **KYC review trail made durable:** KYC status and account status before/after values are written to the customer audit history in the same database transaction as the review decision. The decision is refused when audit storage is unavailable or the audit insert cannot be confirmed.
10. **Customer dossier KYC history surfaced:** the customer activity tab displays KYC decisions with reviewer, role, timestamp, and KYC/account status transitions. Entity history lookup now filters by exact entity ID to prevent similarly numbered records from appearing in the wrong dossier.
11. **Central KYC audit discovery improved:** administrators can filter the central audit feed to customer events and jump from a customer audit record to its dossier.
12. **KYC rejection explanation added:** the approval queue captures a bounded reviewer note, requires a reason for rejection, and includes it in the durable audit event and customer timeline.
13. **Account activation decisions audited:** customer status changes now persist before/after state in the same transaction as the status update; the customer activity timeline shows activation, suspension, and return-to-pending events.
14. **Customer exports audited:** direct and browser-generated customer CSV/Excel/PDF exports require a persistent audit event before file generation. Events record the format, audience scope, row count, and field count without copying names, contact details, tax IDs, or customer IDs into the audit payload. The API action requires the `export customers` permission and CSRF validation.
15. **Customer record lifecycle audited:** admin customer creation and deletion now require a durable audit event in the same transaction. Lifecycle audit payloads retain account type/status only, not direct contact or tax identifiers.
16. **Customer profile edits audited safely:** admin profile updates now commit with an audit event containing safe account snapshots and changed-field categories. Names, contact details, business name, GSTIN and PAN values are excluded from audit payloads.
17. **Trade KYC identity prerequisite enforced:** an admin cannot mark a trade account verified without a GSTIN or PAN, and any supplied identifier must pass format validation. The review queue disables the action and links to profile editing when details need correction.
18. **Registered business identity visible in queue:** KYC reviewers can see the applicant's saved business name alongside the contact name and submitted tax identifier.
19. **Customer directory KYC visibility added:** the admin CRM list now carries and displays business name and KYC state for trade accounts, with escaped rendering.
20. **Customer exports include KYC context:** configurable and quick CSV exports now include registered business name and KYC state; PAN remains excluded from export fields.
21. **Report downloads audited:** CSV/Excel report downloads require an authorized request and a confirmed persistent audit entry. The event records report type, format, date range and filter count without storing filter values or report rows; unavailable audit storage blocks the download.
22. **Customer detail read failures surfaced:** targeted customer lookups now expose found, not-found, unavailable, and query-error states. The dossier and shared customer panes show database failures separately from a missing customer; edit redirects retain that distinction.
23. **Customer dossier sub-panels distinguish empty from unavailable:** order-history queries and address lookups now expose storage status, so a failed read no longer claims the customer has no orders or addresses. Address creation controls are hidden while the saved address list cannot be read.
24. **Customer analytics fail closed on partial source data:** the dashboard suppresses computed metrics if either the customer or order read fails, and its order filter retains legacy rows with NULL fulfillment status while excluding explicitly cancelled orders.
25. **Customer address creation no longer fabricates locations:** the CRM form begins with blank locality fields and the address service rejects incomplete new records instead of inserting a placeholder address or default Surat/Gujarat/PIN values. Existing complete address data can still fill omitted fields during an edit.
26. **Admin address saves are atomic and audited:** address creation and updates require an available audit ledger and commit the saved address together with a confirmed customer audit event. Audit entries retain address type/default state and address ID only; address text, phone and tax fields are excluded.
27. **Address defaults and deletion are audited:** setting default shipping/billing and deleting an address now verify customer ownership, run inside a transaction, and require a confirmed audit event before commit. Billing changes also audit the linked customer identity synchronization without recording the identity values.
28. **Address API empty/error states clarified:** address list reads now return 404 for a missing customer and 503 when the database read cannot be confirmed. Successful address writes return `addresses: null` with an explicit status if the post-write list refresh fails, instead of claiming the saved list is empty.
29. **Customer and B2B address APIs share read-state handling:** storefront account and retailer/reseller/wholesale endpoints now expose address-list failures as unavailable, and successful writes distinguish their saved result from a failed follow-up list refresh.
30. **Customer-owned address defaults and deletion are integrity-checked:** self-service writes now verify address ownership, reject invalid types, use the existing `address_type`/`is_default` schema instead of the nonexistent `is_billing_default` column, and run updates/deletions in transactions with post-write checks.
31. **Stale account sessions fixed for B2B portals:** portal PHP entry points now require a live active customer row before rendering account data and clear sessions for missing/inactive accounts. The legacy session endpoint refreshes profile/role data from the database and clears pending, suspended, missing, or unavailable accounts. Verification: active and pending SQLite-backed session endpoint checks behaved as expected.
32. **Trade price and customer access fixed for stale sessions:** product, search, wishlist, media-download APIs, and server-rendered storefront/catalog/cart/checkout pages resolve pricing role from a live active database row. Checkout now refuses an inactive signed-in account instead of silently assigning its order to that customer ID. Order history/details, payment initialization/verification, UPI status, return requests, profile/address routes, auth status responses, and the shared B2B role guard require a verified active customer for account actions. Database outages now clear page-rendered customer sessions and return 503 from the shared guard instead of authorizing from stale session data. Pending, suspended, missing, and unavailable accounts receive customer-level pricing or are denied account-specific access. API security suite: 133/133 passed; B2B authorization suite passed; direct SQLite identity checks passed.
33. **Public test script blocked:** `test_master_spec.php` now returns 404 outside CLI; `.htaccess` also blocks spec/reset/direct-install scripts. Verify the production Apache rewrite configuration applies the root `.htaccess` rules.
34. **README/API docs stale content corrected:** repository clone URL and `Shared/` description corrected; old rate limiter bug text replaced with current implementation detail.
35. **Error concealment needs review:** several domain services catch database exceptions and return empty arrays/null. Add structured internal logging and an operator-visible degraded state so “no records” cannot hide “query failed.”
36. **CORS/CSP and inline scripts:** API responses use a restrictive no-content CSP. Root responses now append a baseline CSP that blocks object/embed content, restricts base URLs to the same origin, and limits framing to the same origin. The baseline leaves script/style directives absent so existing inline assets are unaffected; strict page script policy still needs nonce/hash or external-asset migration. Provider webhook endpoints do not include the shared browser CORS bootstrap; keep their server-to-server signature verification as the access control. Direct HTTP requests into the `Shared/` include tree are denied by the root rewrite guard; PHP filesystem includes continue to work.
37. **Payment/security path review:** source contains Razorpay/Cashfree signature helpers and stock-adjustment logic, but this audit did not execute real provider callback flows. Verify HMAC/base64 canonical input, timestamp/replay policy, currency/amount/order matching, transaction isolation, and repeated-event behavior against official test payloads.

### P2 — maintainability and quality

- Split oversized admin pages into controller/service/view components with shared form validation and permission checks.
- Generate route inventory from router declarations, not file counts; update API.md from that source.
- Consolidate `Shared/` and root storefront include paths after tracing session, auth, and CSRF behavior.
- Add typed request/response DTOs or documented schemas for high-risk APIs; standardize one error envelope.
- Add migration tests for empty schema and a scrubbed production-like schema; check enum/column/index drift in CI.
- Establish formatting, static analysis, JS lint, accessibility checks, dependency audit, and coverage thresholds in CI.
- Enforce explicit “mock mode” only in local/test environments and make production boot fail if mock mode is enabled.

## 6. UI controls, forms, modals, and interaction audit plan

The tracked repository has 98 JS and 64 CSS files; source lint does not prove each button or modal works. Use the following acceptance checklist for every page/control:

1. **Buttons and links:** each control has one clear action, correct destination/API, disabled/loading state, keyboard focus, accessible name, and error/success feedback. No dead `href="#"`, duplicate submit, unhandled promise, or misleading success toast.
2. **Forms:** browser validation is convenience only; server validates all fields. Preserve entered values after recoverable errors; show field-level errors; enforce CSRF and role/ownership on writes.
3. **Modals/drawers/popovers:** open/close, Escape, focus trap/return, scroll locking, click-outside behavior, mobile viewport fit, and unsaved-change messaging.
4. **Tables/filters:** search, sorting, pagination, export, bulk actions, empty/error/loading states, and query-string persistence; verify row selection does not cross pages unexpectedly.
5. **Responsive layout:** test 360px phone, 768px tablet, 1280px desktop; no clipped dialog, overflow-hidden controls, inaccessible horizontal tables, or tap targets below the agreed minimum.
6. **Design system:** Inter/Plus Jakarta Sans fallback, high contrast, gold/emerald/pale-gold button hierarchy, real SVG icons, rupee symbol for all prices, and reduced-motion support.
7. **Security:** verify CSRF/authorization/ownership at the API, output escaping, upload MIME/size/path validation, and rate limits. A hidden button is not a security control.

### Page families to exercise

- Storefront/home, catalogue/search, product variants, quick view, account, address book, cart, coupon, checkout, payment return, order tracking, reviews, wishlist, WhatsApp handoff.
- Admin dashboard; catalogue categories/subcategories/collections/banners/navigation/SEO; product CRUD/attributes/brands/variants/media; customer CRM/KYC/notes/segments/tags; inventory ledger/adjustments; orders/status/returns/refunds/invoices/packing/shipping; payment reconciliation/webhooks; pricing; reviews; CMS/marketing/coupons; notifications; integrations; developer diagnostics; system/settings; staff/permissions; reports; WhatsApp templates/leads/broadcast.

## 7. Database and integration release matrix

| Area               | Required staging evidence                                                                                                             |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------- |
| Install/migrations | Fresh DB migration; repeat migration; upgrade from scrubbed production schema; backup/restore; no public installer after provisioning |
| Auth/roles         | Anonymous/customer/admin/each B2B role; cross-account IDOR attempts; rate limit; password reset; session regeneration                 |
| Catalog/pricing    | Retail/trade price matrix; invalid role tampering; size/color/variant stock; price changes during cart dwell                          |
| Checkout           | Duplicate idempotency key, concurrent last-unit purchase, coupon limits, address/serviceability, tax/shipping rounding                |
| Payments           | Provider sandbox create/return/webhook; wrong signature, wrong amount/currency/order, repeated event, timeout, refund, reconciliation |
| Shipping           | Valid/invalid pincode; label/tracking; bad signature; duplicate/out-of-order webhook; cancellation/return                             |
| Admin              | Every create/edit/delete/bulk/export control, role matrix, CSRF, audit actor/time, empty/error states                                 |
| Data/privacy       | PII access boundary, logs do not leak secrets, upload/download authorization, account retention/deletion process                      |
| UX                 | Mobile/tablet/desktop, keyboard-only, screen reader names, contrast, reduced motion, broken image/font/network states                 |

## 8. Recommended delivery plan

### Phase 0 — credential and deployment containment

- Revoke/rotate exposed provider, hosting, database, and API credentials.
- Review Git history and hosting access logs; remove leaked secrets from history if present, then rotate again after history rewrite.
- Keep production deployment dry-run only until a staging target and rollback backup are verified.
- Confirm installer/reset/spec routes are inaccessible over HTTP.

### Phase 1 — data correctness and core acceptance

- Verify all mock report/system data is visibly isolated from production; test empty DB vs DB failure on each report page.
- Run migrations on a copy of production schema; compare schema snapshot to code queries.
- Add direct API integration tests for auth, payment verification/webhooks, orders, inventory atomicity, ownership, and CSRF.
- Design and implement auditable purchase-cost and operating-expense ledgers before showing production P&L or cost-based margin figures.
- Verify real production role rows and normalize invalid `customers.type` values before applying enum changes.

### Phase 2 — UI and operational completion

- Generate a route-by-route checklist from `admin/` and storefront route sources.
- Exercise all buttons/forms/modals and capture defects by URL, control label, role, viewport, expected/actual.
- Validate accessibility, mobile layout, and degraded provider/database states.
- Test notifications, carrier callbacks, WhatsApp delivery, backups, and restore with provider sandboxes.

### Phase 3 — release and monitoring

- CI gates: PHP lint, PHPUnit, PHPStan, PHP CS Fixer, JS lint, dependency audit, migration smoke tests, security suite.
- Deploy to staging over verified FTPS/SSH with checksums and a rollback artifact; validate health and smoke tests.
- Production release only with approved backup, release manifest, maintenance window, rollback owner, and post-deploy order/payment checks.

## 9. Local changes made and affected paths

- Security/deployment: `.htaccess`, `.gitignore`, `AGENTS.md`, `.agents/rules/deployment_triple_sync.md`, `scripts/deploy_triple_sync.py`, three remote patch/probe scripts, `test_master_spec.php`.
- Contract/docs: `README.md`, `API.md`.
- Role/schema handling: `src/CustomerManager.php`, `src/Auth.php`, `api/customers.php`, `api/customer_addresses.php`, `admin/customers/new.php`, `admin/customers/export.php`, `admin/customers/view.php`, `admin/customers/_require-customer.php`, `admin/customers/components/customer-orders.php`, `admin/customers/components/customer-addresses.php`, `admin/customers/assets/js/customer-view.js`, `admin/customers/analytics.php`, `api/reports.php`.
- Auth routing: `api/auth/index.php`.
- Test fixtures: `tests/Unit/CustomerManagerTest.php`, `tests/test_admin_suite_comprehensive.php`.
- Whitespace-only cleanup: `src/PriceHistoryManager.php`, `src/ReviewManager.php`.

This workspace already had many unrelated modified and untracked files before these audit changes. Review `git status` before creating a commit; do not stage the entire workspace blindly.

For detailed admin navigation options, module-specific gaps, and the next-level admin roadmap, see [ADMIN_NEXT_LEVEL_MODULE_AUDIT.md](ADMIN_NEXT_LEVEL_MODULE_AUDIT.md).

## 10. Audit limits and decisions

- The audit inspected the repository and ran local CLI checks; it did not access production data or perform provider transactions.
- PHPUnit/PHPStan/CS Fixer/JS lint were unavailable because Composer dependencies and `node_modules` are absent. `composer.lock` exists but dependencies have not been installed.
- The 25 PHP scripts are a mixture of smoke, security, static-contract, and mock-mode assertions; their pass status is not equivalent to full end-to-end testing.
- Audit findings left open above are not presented as completed fixes. In particular, mock analytics, real provider validation, full UI interaction, and credential rotation need separate verified work.

## 11. Follow-up — B2B address mutation integrity (2026-12-17)

- Retailer, reseller, and wholesale default-shipping changes and deletes now share the guarded helpers in `api/_b2b_helpers.php`.
- Both routes reject unavailable/mock address storage, verify the target belongs to the selected customer, exclude billing rows from shipping mutations, and only return success after a verified transactional mutation.
- Deletes preserve the customer's last shipping address, require exactly one deleted row, and select a replacement default when needed.
- `Auth::saveAddress()` now keeps the address row, related billing customer fields, and optional warehouse row in one transaction when it owns the transaction. It cooperates with an existing admin audit transaction and returns a generic storage error instead of exposing PDO exception text.
- The audited customer address API now verifies default shipping and billing updates before commit, preserves the last shipping destination independently of billing rows, and promotes/verifies a replacement when deleting the current shipping default.
- Customer address mutations serialize on the owning customer row inside their transaction, preventing concurrent last-address deletes from both passing the same pre-delete count.
- `CustomerManager::create()` now validates any supplied address before writes and commits the account plus requested address together. `CustomerManager::delete()` removes addresses and the customer in one transaction, including when called inside the admin API's audited transaction.
- `CustomerManager::update()` now returns a generic failure message and logs the database exception internally instead of returning raw SQL details to API callers.
- Admin customer account-type and credit-limit updates now require available audit storage, write before/after metadata in the same transaction as the change, and validate finite values against the database column range.
- Customer API reads now return 503 for unavailable/query-failed storage instead of successful empty lists or a false 404; list filters and summary statistics use the same confirmed read snapshot.
- `CustomerManager::getById()` now exposes the nested address-read status, logs address-query failures, and leaves the address type blank when no address exists instead of inventing `work`.
- Customer dossier audit history now exposes read availability; the activity and notes panels no longer claim an empty history or allow note submission when their storage is unavailable.
- Customer note create/delete operations now share an atomic transaction with verified metadata-only audit entries; note content stays out of the audit payload.
- The customer edit screen distinguishes a verified empty address book from an unavailable address store instead of showing a false “no saved address” state.
- Customer KPI cards are suppressed when the customer directory read fails; the page shows the unavailable state without publishing misleading zero counts.
- Customer dossier spend, order count, and AOV now show as unavailable when the order query failed instead of using cached customer aggregates as if the order read succeeded.
- Address schemas now use `VARCHAR(32)` for `address_type` so `billing` and `shipping` are supported on clean installs; a migration upgrades existing enum columns, and runtime schema checks skip redundant `ALTER TABLE` calls once normalized.
- Regression coverage: `Sec55.4r23` in `tests/test_unit_api_security_headers_uploads.php` checks all three route integrations and the shared transaction/ownership/final-address safeguards.
- Regression coverage: the customer management suite checks atomic save boundaries and generic error messages.
- Validation status for this follow-up: local lint, focused suites, and whitespace checks pass; this is not a live database or production verification.

## 12. Follow-up — customer cohort read states and rule parity (2026-12-17)

- Customer Labels & Cohorts and the Segment Builder now distinguish a confirmed empty customer table from an unavailable or failed customer read.
- Dormant counts and filters now require a successful order-history query. Labels hide the dormant count, the segment preset is marked unavailable, and dormancy matching is disabled when order history cannot be confirmed.
- Export Studio now applies the same fail-closed behavior: the dormant option is unavailable after an order-history read failure, preventing a failed query from turning into an all-customer dormant export.
- VIP counts and preset matching now share the rule “tier contains VIP, or lifetime spend is at least ₹25,000” across Labels, Segments, the directory, and Export Studio.
- Trade KPI totals now include wholesale, reseller, and retailer accounts, matching the Segment Builder's Trade preset.
- PHP and browser dormancy calculations now use one server-provided reference time and Unix order timestamps to avoid client clock and timezone differences at the 60-day boundary.
- The legacy `inactive.php` route now clearly identifies its actual suspended-status cohort, uses a matching suspended export scope, and suppresses its list when customer records are unavailable; purchase dormancy stays separate.
- The Active and Suspended customer hubs now hide their tables when the customer directory read fails rather than letting the client render an unavailable result as an empty list.
- Regression coverage: the customer management suite asserts unavailable read behavior, VIP rule parity, dormant export safeguards, and consistent trade-account totals.
- Validation status: PHP lint, JavaScript syntax, whitespace checks, and the focused customer management suite pass (75 assertions); production database and browser interaction remain unverified.

## 13. Follow-up — order document integrity (2026-12-17)

- Removed the bulk print generators that fabricated carrier AWBs, destinations, product/quantity details, tax calculations, GST registration, and QC verification. Bulk document controls are no longer offered; compatibility calls report that batch printing is unavailable.
- Removed the selected-order fallback that synthesized customer, carrier, amount, item, and date fields when a selected row was missing from the saved order snapshot.
- Order-level shipping print controls now identify the output as an internal shipment address sheet and disclose that the page does not generate a carrier label or barcode. The packing document footer no longer claims QC verification.
- Regression coverage checks the bulk toolbar and script for fabricated order-document data and verifies truthful single-order print labeling.
- Validation status: JavaScript syntax, PHP lint, whitespace checks, and the order status/schema suite pass; no real print dialog or production carrier workflow was exercised.

## 14. Follow-up — return queue availability state (2026-12-17)

- The admin RMA page now distinguishes a verified empty returns table from a missing, mock, or failed database read. It hides queue tabs and KPI-derived empty results when storage is unavailable and displays an explicit unavailable state.
- A failed read after partial row processing clears the partial list and counters before rendering, so the page does not present incomplete return totals as complete.
- Regression coverage checks that the page only renders queue controls after a confirmed database read and reports unavailable counts with an em dash.
- Validation status: the API/security suite and PHP lint/whitespace checks pass; the production returns table was not accessed.

## 15. Follow-up — refund ledger evidence and amount labeling (2026-12-17)

- The admin refund queue marks its ledger available only after the query returns a PDO statement and all rows are fetched; any query/fetch failure clears evidence and displays an unavailable state.
- If ledger evidence is unavailable, refunded order statuses are not counted as confirmed pending refunds. Explicit saved refund-required order markers remain reviewable.
- Replaced generated `REF-*` values with the saved order reference. The queue now separates the saved order total from the amount actually present in refunded transaction rows; missing refund amounts display “Not recorded.”
- Removed default Surat and UPI/bank-transfer values where the saved order lacks those fields. Missing customer location, payment method, and order date now remain explicitly unrecorded.
- Disabled statement printing and WhatsApp sharing until a matching refunded transaction and refunded order status are present. Renamed the output as a recorded status statement, not a voucher or tax credit note, and removed an unverified depot/GSTIN from its print template.
- Regression coverage verifies fail-closed ledger availability, real order references, separate amount fields, and evidence-gated statement/share controls.
- Validation status: payment admin suite (144 assertions), API/security suite (151 assertions), PHP lint, JS syntax, and whitespace checks pass. No production refund ledger or gateway settlement was accessed.

## 16. Follow-up — orders dashboard snapshot consistency (2026-12-17)

- The main Orders dashboard now reads the order list once per request. Header totals, KPI cards, status counters, server-rendered rows, and browser-side bulk-action data reuse that same result and its availability state.
- Shared order components reuse the preloaded snapshot on the main dashboard and the existing saved list on status-filtered pages. The table component now initializes browser order state for those filtered pages as well, so bulk actions can resolve selected records consistently.
- Regression coverage checks that the dashboard and shared components use the same snapshot rather than performing independent reads.
- Validation status: order status/schema suite (29 assertions), PHP lint on the affected order pages/components, and whitespace checks pass. Database failure and UI interaction remain covered only by local/mock checks, not a live store.

## 17. Follow-up — filtered order bulk-selection safety (2026-12-17)

- “Select all” now selects only rows visible under the current order filters. Applying a filter also clears any selected rows that become hidden and synchronizes the master checkbox and selected count.
- Bulk selection resolves an order against saved browser data using normalized string IDs, avoiding type-only mismatches between numeric and string order references.
- Successful bulk status updates refresh the page after feedback so status pills, KPIs, and filtered views are rebuilt from server data.
- Regression coverage checks visible-row selection, filter-driven deselection, normalized order lookup, and server-derived refresh after status changes.
- Validation status: order status/schema suite, JavaScript syntax checks, and whitespace checks pass. No destructive live bulk action was performed.

## 18. Follow-up — order advanced filter functionality (2026-12-17)

- Connected the advanced customer segment, payment method, courier, and date controls to saved order-row attributes. Date bounds are validated before applying and missing source dates do not match a bounded date filter.
- Date presets now format local calendar dates rather than converting through UTC, avoiding day shifts around local midnight.
- Reset now clears advanced filters plus toolbar search, fulfillment status, and payment status. Removed duplicate column visibility controls from the filter drawer; the dedicated Columns menu remains the single visibility control.
- Removed “Refunded” from the fulfillment-status selector; refunded is a payment state and remains available in payment filters.
- Regression checks verify the filter fields, validation, reset behavior, and correct refund/payment filter placement.
- Validation status: order status/schema suite, PHP lint, JavaScript syntax checks, and whitespace checks pass. UI interaction and live order data were not exercised.

## 19. Follow-up — order export scope and status accuracy (2026-12-17)

- Order export now falls back to legacy `order_status`/`status` when the newer fulfillment field is missing or blank, and maps the legacy `new` status to pending.
- The shipped scope includes shipped, out-for-delivery, and delivered orders. The return/refund scope includes returned/refunded fulfillment records and refunded/partially-refunded payment states; cancelled orders alone no longer qualify as returns.
- Export scope option counts recalculate against the selected date range, matching the dataset that will be downloaded. Missing/unavailable source data is labeled unavailable rather than as a valid zero count, and date ranges are validated before generation.
- Unsupported direct server-download formats now return HTTP 400 instead of falling through to the HTML export studio.
- Regression coverage verifies legacy status fallback, scope definitions, date-sensitive counts, unavailable-data handling, and format validation.
- Validation status: admin security suite (1,246 assertions), PHP lint, inline export JavaScript syntax check, and whitespace checks pass. No live data export was performed.

## 20. Follow-up — manual order creation integrity (2026-12-17)

- Manual order creation no longer lets the request mark a new order paid/refunded or already dispatched/delivered. The API derives payment state from a supported method (pending for payment methods, credit for explicit trade credit) and starts fulfillment in processing.
- Trade credit is limited to wholesale and retailer channels. Manual creation now validates the channel/method allowlists, live database availability, customer fields, required delivery address, item count, product IDs, integer quantities, and finite bounded shipping charges before calling the order manager.
- GST preview reads the configured store tax rate and is read-only; the server continues to calculate and persist authoritative pricing. The success message shows the server-calculated order total.
- Product previews now use the catalog's effective channel prices. Full-set offer metadata distinguishes an actual set offer from a generic discount, and the form catches unsupported full-set channels, wholesaler lot multiples, and insufficient recorded stock before submission.
- Regression coverage verifies payment/fulfillment hardening, live-storage requirement, product/quantity checks, and pricing preview source fields.
- Validation status: API/security suite (152 assertions), payment admin suite (144 assertions), PHP lint, inline order-creation JavaScript syntax, and whitespace checks pass. No live order was created.

## 21. Follow-up — order detail and document reconciliation (2026-12-17)

- Order detail and the printable order summary now show the saved payment handling fee and saved discount alongside GST, shipping, and the persisted total.
- Full-set quantities are labeled as sets in the detail table, order summary, and packing slip; their recorded unit price is identified per set. Single-piece quantities keep the piece label.
- Order detail now distinguishes a successful empty line-item result from a failed line-item query, instead of treating a database read failure as proof that no items exist.
- Removed fabricated buyer, phone, delivery address, and GSTIN fallbacks from the address card. A separate billing address remains “Not recorded” unless it is actually saved; it no longer silently copies the shipping address.
- Detail status now falls back to legacy order status when the new fulfillment field is blank and normalizes legacy `new` to pending.
- Regression checks cover the new fee/discount rows, full-set labels, unavailable item state, and removal of address/GSTIN samples.
- Validation status: order status/schema suite, payment admin suite (144 assertions), API/security suite (152 assertions), PHP lint on affected files, and `git diff --check` pass. No production order data or print workflow was accessed.

## 22. Follow-up — order address persistence and editor truthfulness (2026-12-17)

- Added order-level billing snapshot fields and a guarded migration for shipping/billing city, state, pincode, billing name, GSTIN, and billing street. The checked-in schema and master schema now agree on those snapshots.
- Checkout already supplied shipping city/state/pincode; `OrderManager` now persists those values when the matching columns exist. Order detail, order summary, and packing documents render structured saved locations.
- The address API now requires admin permission and CSRF, validates phone, pincode, GSTIN shape, and field lengths, confirms the order exists, and updates the complete order snapshot in one transaction. It records a non-PII audit event containing only the order ID and field names.
- The editor no longer changes the page optimistically or claims success for billing data the API did not save. It waits for the saved response; failed requests leave the displayed address untouched. The detail page supplies a complete saved order object to the editor.
- Shipping controls now say “Print Address Sheet,” since the page does not issue a carrier label. An unassigned carrier no longer uses the active/success badge style. Status history now shows before/after states and handles invalid timestamps as unknown.
- Regression coverage checks CSRF, field validation, schema fields, checkout structured address persistence, and confirmed-save UI behavior.
- Validation status: order suite (29 assertions), admin security suite (1,246), payment admin suite (144), API/security suite (152), database/money suite (50), PHP lint, JavaScript syntax, and `git diff --check` pass. The new migration has not been applied to production; live database and browser interaction were not tested.

## 23. Follow-up — shipment address sheet and packing slip accuracy (2026-12-17)

- Rebuilt the internal shipment address sheet around saved order reference, consignee, phone, address, and actual tracking reference. Removed the first-item/whole-order quantity mismatch, default-carrier branding, payment badge, fake size/SKU, and QC placeholder from the address sheet.
- Packing slips now label quantities as order quantities, retain each line's saved piece/set unit, and call QC a status that remains unrecorded until an actual QC workflow exists. Removed the invented gold color swatch and live catalog thumbnail from the historical packing document.
- Changed “Dispatch Date” to “Order Date”; package reference is explicitly unrecorded. A successful empty line-item query and a failed line-item query now show different messages on the packing slip and order summary.
- `OrderManager::getOrderDetails()` now exposes whether the order lookup was available/not found/unavailable and keeps the saved order readable when its line-item query fails. Printable routes return 503 for unavailable reads and 404 only for a confirmed missing order.
- Regression checks cover mixed item-read states, missing-order vs unavailable-order behavior, and accurate labels on the address sheet/packing slip.
- Validation status: order/detail/document suite, API/security suite (152), PHP lint, JavaScript syntax, and `git diff --check` pass. The live database and print dialogs were not accessed.

## 24. Follow-up — fulfillment status transitions and timeline truthfulness (2026-12-17)

- The order timeline now renders placement time from the saved order and transition times from saved status history. Missing or invalid dates remain explicitly unrecorded; payment verification is no longer presented as a fulfillment step, and cancelled orders show the last known fulfillment stage when history contains it.
- Return initiation now requires a delivered order, and the returned state requires a return already in progress. Cancellation is rejected after shipment begins so shipped orders stay in delivery/return handling. Blank newer fulfillment fields fall back to legacy order status.
- Repeating an already-saved status update is idempotent: it does not add duplicate history or repeat status side effects. Placeholder carrier/tracking values cannot overwrite saved shipment evidence. Admin history uses the signed-in administrator name or ID fallback.
- The status dialog now offers the persisted fulfillment stages, resolves the currently opened order, clears stale reasons, requires carrier and issued tracking for shipment stages, displays API failure details, and prevents duplicate submissions while saving. The delivered preset no longer invents a delivery reason.
- Regression coverage includes legacy fallback, return/cancellation prerequisites, idempotent retry and shipment evidence preservation, audit-write rollback, and timeline/UI/API status wiring.
- Validation status: order status/detail/document suite, payment admin suite (144 assertions), admin security suite (1,246), API/security suite (152), database/money suite (50), PHP lint for affected PHP files, JavaScript syntax, and `git diff --check` pass. Local SQLite/mock data only; no live orders or browser workflow were accessed.

## 25. Follow-up — bulk fulfillment update safety (2026-12-17)

- Bulk status requests now reject batches over 100 at both API and service boundaries, and reject malformed or oversized status values before processing.
- Repeated IDs are deduplicated so one selected order is counted once. Invalid IDs remain failures, while valid orders are evaluated independently so the result reports partial success accurately.
- Bulk history rows now attribute changes to the signed-in administrator name or ID fallback, matching single-order updates.
- The bulk status client blocks repeat clicks during a request, disables the bulk action buttons until completion, surfaces server/network errors, and reloads from saved server state after any successful or partial update.
- Regression checks cover duplicate-ID handling, oversized batch rejection with no writes, actor propagation, and client single-flight behavior.
- Validation status: order status/detail/document suite, payment admin suite (144 assertions), admin security suite (1,246), API/security suite (152), database/money suite (50), affected PHP lint, JavaScript syntax, and `git diff --check` pass. Only local SQLite/mock data was used.

## 26. Follow-up — order deletion integrity and eligibility (2026-12-17)

- Order deletion now rolls back the parent delete if an existing line-item or status-history table cannot be cleaned. Only a genuinely missing legacy child table is tolerated; unrelated SQL failures propagate and preserve the order. Numeric IDs are resolved before order numbers to avoid ambiguous matches.
- Paid orders, orders with any recorded payment attempt, and orders with unreleased stock reservations remain in place. Payment records are never silently purged. Eligible orders delete their line items and status history in one transaction.
- Bulk deletion now rejects more than 100 entries, deduplicates repeated IDs, and bounds identifier lengths. Single and bulk API actions retain admin and CSRF requirements. The UI prevents repeat submissions and describes the actual eligibility and partial-result behavior without claiming inventory or payment records are purged.
- Regression coverage verifies atomic rollback after a line-item delete failure, successful child cleanup, payment-attempt and stock-reservation protection, and oversized-batch rejection.
- Validation status: order status/detail/document suite, payment admin suite (144 assertions), admin security suite (1,246), API/security suite (152), database/money suite (50), affected PHP lint, JavaScript syntax, and `git diff --check` pass. SQLite fixtures only; no live order was deleted.

## 27. Follow-up — internal order notes persistence and audit identity (2026-12-17)

- Note writes now require a valid existing order, a structured list of at most 100 notes, text lengths of 1–2,000 characters, unique note IDs, and a 64 KB serialized limit. The order row is locked during read/modify/write. Omitted saved notes are retained unless the request explicitly names them for deletion, so stale tabs do not silently erase another admin's new note.
- New notes get their author, role, and timestamp from the signed-in admin session; clients cannot change saved historical note content by resubmitting an altered array. Unknown tags are normalized to “Order Note.”
- Internal payment and inventory markers embedded in the shared order `notes` field are extracted and retained in a hidden system entry. Staff notes cannot forge those markers, so editing or deleting a human note cannot erase stock reservation or refund-review state.
- The notes UI uses unique DOM IDs while keeping the saved note ID separately, fixing broken deletion for string note IDs. It shows the current admin identity, escapes note data, enforces the same size/count limits, serializes writes, and only removes a note from the page after the server confirms the explicit deletion. Failed new-note saves restore the draft.
- Regression coverage checks bounded writes, server-side actor attribution and marker preservation wiring, safe DOM ID handling, and confirmed persistence behavior.
- Validation status: order status/detail/document suite, payment admin suite (144 assertions), admin security suite (1,246), API/security suite (152), database/money suite (50), affected PHP lint, JavaScript syntax, and `git diff --check` pass. No production notes were read or changed.

## 28. Follow-up — RMA saved logistics and amount display (2026-12-17)

- The return queue now displays the saved customer profile city instead of a fixed “Not recorded” value when one exists.
- The RMA table no longer presents the schema's default courier label as an assigned reverse pickup. Carrier and AWB are shown as assigned only after the return reaches pickup-scheduled/received/inspection stages and both saved values exist.
- A zero/empty `refund_amount` is shown as “Not recorded” in the queue and detail drawer rather than as a confirmed ₹0 refund amount. Recorded positive amounts still use INR formatting; this does not imply provider settlement.
- Regression checks verify the customer-city source, status/evidence-gated carrier display, and unknown-amount label.
- Validation status: API/security suite (152 assertions), order status/detail/document suite, payment admin suite (144), admin security suite (1,246), database/money suite (50), PHP lint, JavaScript syntax, and `git diff --check` pass. RMA data and live payout records were not accessed.

## 29. Follow-up — customer RMA request validation and item-scope clarity (2026-12-17)

- Customer RMA fields now reject non-string JSON values safely. Details are validated server-side at 5–1,500 Unicode characters, and malformed action names do not trigger array-to-string warnings.
- Delivered status now falls back from a blank newer fulfillment field to the legacy order status. Missing orders are checked before status fields are read. Duplicate-claim checks treat a null legacy status as still open.
- The customer form now asks customers with partial issues to list the affected products and quantities in the description because the return record does not yet select individual order lines. The admin view labels its quantity as total order quantity and states that affected lines are not itemized; it no longer claims every order item is being returned.
- Regression coverage checks type/length validation, legacy delivered-state fallback, duplicate-open behavior, and the clarified item scope.
- Validation status: API/security suite (152 assertions), customer RMA tracking suite, order status/detail/document suite, payment admin suite (144), admin security suite (1,246), database/money suite (50), PHP lint, JavaScript syntax, and `git diff --check` pass. No live customer/order data was accessed.

## 30. Follow-up — customer order-history rendering safety (2026-12-17)

- Saved product title, variant, tracking, carrier, and order-reference values are escaped before insertion into customer order-history HTML. Status class names are restricted to safe characters.
- Product image sources now accept same-site relative paths or HTTPS URLs, rejecting script/data and protocol-relative sources. Failed/missing product images use the repository placeholder asset.
- Removed the fabricated saree/lot, quantity, sample image, and courier names when saved line or shipment data is missing. The page now says line-item details or carrier are not recorded.
- Regression coverage verifies escaped fields, constrained image URLs, and removal of fictional order and courier details.
- Validation status: customer RMA/order-history suite, API/security suite (152 assertions), order status/detail/document suite, payment admin suite (144), admin security suite (1,246), database/money suite (50), PHP lint, JavaScript syntax, and `git diff --check` pass. Customer browser rendering was not opened.

## 31. Follow-up — customer order ownership and legacy phone lookup (2026-12-17)

- Phone matching can now retrieve only legacy orders whose `customer_id` is null or zero. Orders attached to a different customer ID cannot be exposed just because their phone happens to match.
- Single-order detail access follows the same rule: a matching phone is a fallback only for unowned legacy orders; customer-ID-owned orders require the same authenticated customer ID.
- The active-customer guard now refreshes the canonical phone from the database, avoiding use of a stale session phone after a customer changes their contact number.
- Regression coverage adds a same-phone/different-customer fixture and verifies it does not appear in that customer's order list, alongside the existing owner/IDOR suite.
- Validation status: customer RMA/order-history suite, IDOR/auth/CSRF suite (19 assertions), API/security suite (152), order status/detail/document suite, payment admin suite (144), admin security suite (1,246), database/money suite (50), PHP lint, inline JavaScript syntax, and `git diff --check` pass. No live customer orders were accessed.

## 32. Follow-up — recommendation API price and visibility parity (2026-12-17)

- The single-product response now applies the caller's role-based effective price and price masking to every recommended product, matching the requested product and catalog-list response.
- Guest/customer/reseller recommendations omit full-set products, which are trade-only under the catalog visibility rules.
- Added a regression check for recommendation filtering, role price resolution, and role price masking.
- Validation status: API/security suite (153 assertions), PHP lint for the API and regression test, and `git diff --check` pass. The API test suite emitted an unrelated existing undefined `$noteLength` warning in its customer-note test; its assertions passed. No live catalog data was read or changed.

## 33. Follow-up — inactive category and brand feed visibility (2026-12-17)

- The public category-name convenience list now uses the same active-only filter as the detailed and raw category feeds. Query flags cannot reveal inactive category names through a side field.
- The public brand-list API now returns active brands only; authenticated admin reads retain inactive rows for management.
- Regression coverage checks the category-name visibility rule and inactive-brand filtering.
- Validation status: API/security suite (154 assertions), PHP lint for both APIs and the regression file, and `git diff --check` pass. The suite still emits the existing undefined `$noteLength` warning in its customer-note test, whose assertion passes. No live catalog records were accessed or changed.

## 34. Follow-up — role-correct catalog price filters and sorting (2026-12-17)

- Product price-range filters now use the effective price for the request role, including role-specific sale prices and full-set pricing. Admin catalog filters use retailer pricing as their default comparison basis.
- Product API price sorting now compares the role-specific `effective_price` returned to the caller instead of always sorting on `retail_price`.
- Added a focused ProductCatalog regression and an API sorting assertion. A local SQLite smoke check verified that an item can correctly be excluded for guests and included for retailers under the same threshold.
- Validation status: API/security suite (155 assertions), pricing suite (69), role-price filter SQLite smoke check, PHP lint for affected code/tests, and `git diff --check` pass. The API suite retains its existing undefined `$noteLength` warning. No live catalog data was read or changed.

## 35. Follow-up — product API bounded pagination (2026-12-17)

- Product list requests now default to 50 items, clamp page size to 1–100, and safely default malformed array/non-numeric inputs instead of allowing an unlimited response.
- Added bounded `offset` support and explicit `total_count`, `limit`, `offset`, and `has_more` metadata; `count` remains the number of products in the current page.
- Regression coverage exercises oversized and malformed requests and validates pagination metadata.
- Validation status: API/security suite (156 assertions), PHP lint for the product endpoint and API test suite, and `git diff --check` pass. No live catalog records were accessed.

## 36. Follow-up — pagination consumer and documentation compatibility (2026-12-17)

- Reviewed product API callers: storefront catalog pages bootstrap from server-rendered ProductCatalog data, while modal clients use single-product ID lookups. Neither relies on the paginated list response, so the new page cap does not truncate those screens.
- Updated the developer API registry, API reference, and OpenAPI contract from the stale `page`/24-item description to `limit`/`offset` with the actual default, bounds, and response metadata.
- Extended the API regression check to keep runtime behavior and all three documentation surfaces aligned.
- Validation status: API/security suite (156 assertions), PHP lint for DeveloperManager and the API test suite, and `git diff --check` pass. The API suite retains its existing undefined `$noteLength` warning. No browser preview or live catalog access was performed.

## 37. Follow-up — search accuracy, visibility, input bounds, and HTML safety (2026-12-17)

- Search category suggestions now use active categories and computed product counts, not inactive rows or stale seeded counts. Empty-query suggestions come only from saved featured products; labels no longer claim those records are trending or handpicked.
- Removed invented search-result prices, ratings, stock quantities, and image/photo claims. Missing values now stay unknown/zero and use the neutral no-image asset.
- Search query and category inputs now reject non-string shapes safely and are length-bounded. Product suggestion limits default to 15 and clamp to 1–30, with `total` and `has_more` metadata.
- Search result HTML now escapes catalog text, attributes, URLs, and reflected query text in both desktop/mobile renderers. The inline footer handler was replaced with a data-attribute and event listener.
- Updated the developer API registry and OpenAPI contract for actual search inputs and response fields.
- Validation status: API/security suite (157 assertions), PHP lint, standalone header JavaScript syntax, extracted `shophader.php` inline JavaScript syntax, and `git diff --check` pass. The suite retains its existing undefined `$noteLength` warning. No browser preview or live catalog data was accessed.

## 38. Follow-up — search rate limiting and stale-response handling (2026-12-17)

- Search now enforces the documented limit of 120 requests per minute per validated remote IP and rejects non-GET requests with HTTP 405.
- Desktop and mobile suggestion clients ignore responses for a query/category that is no longer current, preventing slow earlier results or errors from replacing the latest search.
- Regression checks verify method handling, rate-limit wiring, and stale-response guards.
- Validation status: API/security suite (157 assertions), PHP lint, standalone and extracted inline JavaScript syntax, and `git diff --check` pass. The suite retains its existing undefined `$noteLength` warning. No live endpoint was called.

## 39. Follow-up — review submission security, public-data minimization, and truthful badges (2026-12-17)

- Public review submissions now require a valid session CSRF token, are limited to five per IP per 15 minutes, validate name/title/text/rating bounds, and must reference a saved public product. Trade-only full-set products require an eligible retailer/wholesale account. Admin-created reviews require moderation permission and CSRF.
- The product review form now sends its page CSRF token. Review writes fail with 503 when persistent storage is unavailable; database insert errors propagate instead of being swallowed and reported as success.
- Public review reads are limited to approved rows and an allowlist of display fields, excluding customer email/phone, city, and moderation metadata. Public search filters no longer search the private city field. Stats are admin-only; review reads fail closed instead of returning demo rows when storage is unavailable. Review list pagination is bounded.
- Product pages show verified-buyer and verified-purchase badges only when the saved row is verified. Removed the non-persistent helpful vote and fabricated helpful count.
- Validation status: API/security suite (159 assertions), PHP lint for review API/manager/product page/tests, JavaScript syntax, and `git diff --check` pass. Review unit tests that may touch a configured live database were not run; API regression tests use isolated SQLite fixtures. No live review records were read or changed.

## 40. Follow-up — consistent product review summaries (2026-12-17)

- Product rating count and average, the star histogram, and visible review cards now all use the same source set: approved reviews with ratings from 1 through 5. Malformed approved ratings no longer skew the headline or make the card list disagree with the histogram.
- Removed the unsupported “100% Recommended” statement and broad “verified” labels from product review summaries. The page now reports approved customer reviews and shows a clear empty state until approved, valid ratings exist.
- Review manager public filters and aggregate statistics apply the same valid-rating bound, preventing invalid rows from entering moderation-facing public counts or averages.
- Validation status: API/security suite (160 assertions), PHP lint for affected files, storefront JavaScript syntax, and `git diff --check` pass. The suite prints pre-existing test diagnostics for a missing `secret_credentials` fixture and a refused configured MySQL connection; all assertions pass. No live review records were read or changed.

## 41. Follow-up — coupon validation fails closed without saved coupons (2026-12-17)

- Storefront coupon validation now returns HTTP 503 with a zero discount when coupon storage is unavailable or in demo mode. Demo coupon records can no longer be mistaken for active checkout discounts.
- Existing admin-only demo coupon screens remain explicit demo fixtures; coupon mutations already returned unavailable while storage is offline.
- Validation status: coupon/discount suite (40 assertions), PHP lint for the API and test, isolated endpoint smoke check for `FESTIVE25` in mock mode (503 response and zero discount), and `git diff --check` pass. No live coupon data was read or changed.

## 42. Follow-up — payment-method API matches active checkout support (2026-12-17)

- The legacy public payment-method list now derives its gateway entries from the same safe active configuration used by checkout. Razorpay and Cashfree report disabled when their public key is missing, and COD is filtered out for trade channels.
- Removed hardcoded bank-account details and unsupported wallet/bank-transfer entries that the payment UI or order-creation flow could not reliably fulfill. Invalid channel names return HTTP 400.
- Updated API reference, OpenAPI description, and developer registry to describe the actual GET contract and configured gateway response.
- Validation status: API/security suite (161 assertions), PHP lint for the endpoint, test, and developer registry, and `git diff --check` pass. The suite prints existing fixture/connection diagnostics, but all assertions pass. No live payment configuration or transaction data was read.

## 43. Follow-up — product page delivery and COD claims (2026-12-17)

- The product pincode prompt no longer gives generic 24–48 hour dispatch or 3–5 day delivery estimates without a courier serviceability check. It directs shoppers to confirm timing, charges, and COD for their destination.
- Removed unsupported claims of free delivery, delivery across 19,000+ pincodes, 7-day doorstep exchange, and instantaneous exchange pickup. The WhatsApp product flow now labels COD as a request subject to confirmation and calls its action an order request, not a confirmed order.
- Validation status: shipping/admin suite (107 assertions), PHP lint, storefront JavaScript syntax, and `git diff --check` pass. No carrier or live shipping service was contacted.

## 44. Follow-up — role-safe PDP price payload and WhatsApp order quote (2026-12-17)

- Product page browser data now serializes only the current viewer's effective price for the current product and related catalog cards. It removes other role price fields and filters trade-only full-set products from users who cannot purchase them.
- Variant payloads contain only selection identifiers, stock, and the displayed role price. The WhatsApp request now uses the selected item price and SKU; full-set totals multiply by the number of pieces. The message labels the amount as an estimate and the interaction as an order request pending availability, final total, delivery, and payment confirmation.
- Validation status: API/security suite (162 assertions), shipping/admin suite (107), PHP lint, storefront JavaScript syntax, and `git diff --check` pass. Existing test diagnostics report unavailable local database fixtures/connections; all assertions pass. No live catalog or customer data was accessed.

## 45. Follow-up — wholesale quantity cap preserves MCQ multiples (2026-12-17)

- The product quantity control now caps at the largest whole MCQ multiple not exceeding 500 pieces, so its increment step cannot be broken by the upper bound. When one configured lot is larger than the nominal cap, the control still permits one complete lot rather than producing a fractional lot.
- Added regression coverage for MCQ steps of 3, 128, and 600 and checked the client uses the multiple-aware cap.
- Validation status: API/security suite (163 assertions), JavaScript syntax, test PHP lint, and `git diff --check` pass. The suite prints its existing local DB fixture/connection diagnostics; all assertions pass.

## 46. Follow-up — WhatsApp order phone normalization (2026-12-17)

- The PDP WhatsApp order form now normalizes Indian mobile formats consistently for user-entered and saved numbers. It accepts 10-digit Indian mobiles with supported `+91`, `0091`, or trunk-prefix formatting and rejects invalid prefixes, short numbers, and extra digits instead of silently truncating them.
- The phone field now uses telephone input semantics, numeric keyboard guidance, and a length bound for formatted values.
- Validation status: API/security suite (164 assertions), eight isolated JavaScript phone-normalization cases, PHP lint, storefront JavaScript syntax, and `git diff --check` pass. No customer contact records were accessed.

## 47. Follow-up — authentication throttling on the primary auth API (2026-12-17)

- The primary `/api/auth.php` route now applies the same IP rate limits as `/api/auth/index.php` for customer login, admin login, registration, and password-reset requests. This closes a gap because storefront login/profile clients use the primary route while only the secondary route previously enforced these limits.
- Rate-limit storage failures remain fail-closed through the shared limiter. Added endpoint checks confirming five login attempts are allowed, the sixth is throttled, and password-reset requests are capped at two per hour.
- Validation status: API/security suite (165 assertions), PHP lint, and `git diff --check` pass. The suite prints existing local database fixture/connection diagnostics, but all assertions pass.

## 48. Follow-up — password recovery no longer claims undelivered instructions (2026-12-17)

- The password-reset method previously created a database token and returned “instructions sent,” but no email/SMS delivery implementation exists in the project. It now fails closed with a generic support message and does not create or store an undeliverable reset token.
- Both auth endpoints return HTTP 503 for this unavailable recovery flow and the same response for any non-empty identity, avoiding account enumeration. Empty identity remains a 400 validation error; existing reset tokens can still be consumed through the separate reset action until expiry.
- Added endpoint regression checks proving both routes return the generic unavailable response and do not store a new token.
- Validation status: API/security suite (166 assertions), PHP lint for the auth manager and both routes, and `git diff --check` pass. No live customer account or reset token was accessed.
- Follow-up prerequisite: implement and configure a real trusted email/SMS delivery provider before re-enabling token creation.

## 49. Follow-up — consistent password length and bcrypt input bounds (2026-12-17)

- Registration, password changes, and reset-token redemption now share one password length policy. The six-character minimum counts Unicode characters, and passwords longer than bcrypt's 72-byte input limit are rejected instead of being silently truncated by the hash algorithm.
- Reset password length validation now lives in the auth manager, removing a controller-only byte-count check that could disagree for non-ASCII passwords. Non-scalar registration password input is rejected as empty rather than passed to the hash function.
- Validation status: API/security suite (167 assertions), PHP lint for auth manager/routes/test, and `git diff --check` pass. Isolated checks cover 73-byte inputs and five-character Unicode input; no customer credentials were read or changed.

## 50. Follow-up — unverified phone no longer grants full legacy order history (2026-12-17)

- Customer order history and full order-detail access now require the saved order's `customer_id` to match the authenticated account. Phone-only matching no longer exposes complete records for unowned guest orders, because account signup does not verify ownership of the supplied phone number.
- Legacy phone lookup is now an explicit opt-in for administrative retrieval only. Guest users retain the separate rate-limited order-number-plus-phone tracking path, which returns shipment fields only.
- Validation status: customer RMA/order-history SQLite suite, API/security suite (167 assertions), B2B/order IDOR suite, PHP lint, and `git diff --check` pass. No live orders or customer records were accessed.
- Customer accounts may no longer see older guest orders in “My Orders” until ownership is verified and the order is linked; guest tracking remains available with the order number and phone.

## 51. Follow-up — registration rejects malformed contact data (2026-12-17)

- Customer registration now accepts only scalar form values, requires a name no longer than 150 characters, validates phone formatting and a 10–15 digit count, validates optional email syntax and length, and bounds city/state fields to the database schema. Malformed arrays and invalid contact data fail before database access.
- Added isolated checks for array-valued name, invalid phone, invalid email, and an overlong name.
- Validation status: API/security suite (168 assertions), PHP lint for auth manager and regression tests, and `git diff --check` pass. No customer accounts were created or changed.

## 52. Follow-up — return eligibility policy is not enforceable from current order data (2026-12-17)

- Customer return requests require an order marked delivered, but there is no configured general return window and the orders schema does not persist a delivery timestamp. Therefore the API cannot consistently evaluate how long ago delivery occurred.
- The Terms page describes a 48-hour notice for partners reporting transit damage or manufacturing discrepancies, with continuous unboxing video proof. That scoped partner notice is not a general return cutoff and should not be applied to every customer return reason without an approved policy decision.
- Recommendation: define return eligibility by customer/channel, issue type, and elapsed time; record a trusted delivery timestamp from verified fulfillment updates; then enforce the approved rule in the return API and show the same rule in the customer UI. Preserve an admin exception path with an audit reason if policy allows exceptions.
- No cutoff was hardcoded because doing so could reject valid claims or contradict the published terms. This remains a business-policy/data-model decision rather than a safe code-only fix.

## 53. Follow-up — RMA inspection has no customer-resolution completion action (2026-12-17)

- The admin RMA lifecycle can approve, schedule reverse pickup, record receipt, inspect, or reject. An inspected claim may be rejected, but there is no RMA action that completes an approved refund, replacement, or store-credit resolution.
- The order refund drawer explicitly disables processing because a verified gateway refund and server-side ledger write are not configured. The RMA detail view correctly warns that inspection does not issue a refund or replacement, so staff cannot mistake inspection for settlement; however, the customer’s accepted claim can remain in `inspected` indefinitely with no recorded resolution.
- Recommendation: implement resolution only after the business chooses supported resolution channels. For refunds, require an idempotent server-side payment/refund ledger operation and verify gateway settlement before marking `refunded`; for replacement/store credit, add separate fulfillment/credit ledger records and explicit statuses. Expose the next step and unresolved age in the admin queue.
- No completion status was added because writing `refunded`/`replaced` without verified payout or fulfillment evidence would create false financial and operational records.

## 54. Follow-up — API now blocks duplicate claims after a resolved whole-order return (2026-12-17)

- The customer UI already hid return requests when the latest case was marked refunded or replaced, but the API duplicate guard excluded those statuses and allowed another whole-order claim. This was inconsistent, especially because current RMA records do not identify returned order lines.
- The API now blocks a new claim whenever any non-rejected return case exists for that order. A rejected claim remains retryable. The check runs while the order row is transaction-locked, preserving duplicate protection for concurrent requests.
- Added a regression assertion for resolved-case blocking and the rejected-only retry rule.
- Validation status: API/security suite, customer RMA/order-history suite, PHP lint, and `git diff --check` pass. No live orders were accessed or changed.

## 55. Follow-up — order status endpoint rejects malformed field types (2026-12-17)

- The admin order-status endpoint trimmed request fields before checking their types. An array/object in `status`, `tracking_number`, `courier_name`, or `reason` could raise a runtime error or produce PHP conversion warnings instead of a controlled validation response.
- The endpoint now accepts only string status/reason/tracking/carrier values and a string or integer order ID, rejects empty/oversized IDs and empty statuses with HTTP 400, and normalizes optional blank tracking/carrier fields to null before passing them to the manager.
- Added regression assertions to the order lifecycle suite.
- Validation status: order status progression suite, API/security suite (168 assertions), PHP lint, and `git diff --check` pass. No live order data was accessed.

## 56. Follow-up — order API route selectors reject non-text values (2026-12-17)

- Both GET and POST order routes previously passed the caller-supplied `action` directly to `trim()`. Array-shaped query/body values could trigger a type error before routing and validation.
- GET and POST now return HTTP 400 with a bounded JSON message when `action` is not a string. Added regression assertions for both entry points.
- Validation status: order status progression suite, API/security suite (168 assertions), PHP lint, and `git diff --check` pass.

## 57. Follow-up — guest order tracking compares international phone numbers safely (2026-12-17)

- Guest tracking previously compared only the last 10 digits of every supplied number, although accounts may use international formats. Distinct numbers with different country codes but the same suffix could pass the phone check for a known order number.
- Tracking now normalizes explicit Indian `+91`/`0091` values and domestic 11-digit trunk-prefixed values to 10 digits. Other international numbers retain their full digit sequence and are compared with `hash_equals()`.
- Added regression coverage against global 10-digit truncation.
- Validation status: customer RMA/order-history suite, API/security suite (168 assertions), PHP lint, and `git diff --check` pass. No customer order data was queried.

## 58. Follow-up — review, category, and customer APIs validate action selectors (2026-12-17)

- The review, category, and customer APIs passed request `action` values directly to `trim()` or cast arrays to strings before permission routing. Malformed action arrays could trigger warnings/runtime errors instead of a clear request rejection.
- These endpoints now reject non-string action values with HTTP 400 before selecting a permission or operation. Added regression assertions covering all three APIs.
- Validation status: API/security suite (169 assertions), PHP lint for affected APIs/tests, and `git diff --check` pass.

## 59. Follow-up — remaining action-routed APIs reject non-text selectors (2026-12-17)

- Extended the malformed `action` input review to content, product, customer-address, wishlist, pricing, and system APIs. These endpoints previously coerced values to strings, which can emit array-to-string warnings and continue permission or operation routing with an invalid selector.
- Each endpoint now validates the chosen action before trimming or routing and returns HTTP 400 for non-string values.
- Added regression coverage across the six endpoints.
- Validation status: API/security suite (170 assertions), PHP lint for affected APIs/tests, and `git diff --check` pass.

## 60. Follow-up — audit, reports, staff, developer, and attributes action validation (2026-12-17)

- The audit, admin-security, reports, staff-user, developer-console, and product-attributes APIs also accepted non-string action selectors. Several called `trim()`/`strtolower()` directly, while others let an array fall through to default routing.
- These endpoints now reject malformed action values with HTTP 400 before operation selection. Authentication and CSRF checks remain in place for valid requests.
- Added regression coverage for all six API entry points.
- Validation status: API/security suite (171 assertions), PHP lint for affected APIs/tests, and `git diff --check` pass.

## 61. Follow-up — shared API permission inference safely ignores malformed hints (2026-12-17)

- The shared API guard built permission intent strings by casting GET/POST action, operation, and op values to strings. Array inputs could emit conversion warnings during authorization, including on routes that had not yet reached their own input checks.
- Added a shared string-only hint reader and used it in permission inference and the B2B role guard. Non-string hints contribute no permission escalation signal; route-specific validation remains responsible for returning the request error.
- Added a functional regression test with array-shaped GET and POST hints.
- Validation status: API/security suite (172 assertions), PHP lint for guard/tests, and `git diff --check` pass.

## 62. Follow-up — authentication API validates action and sensitive text fields (2026-12-17)

- The authentication API accepted non-string actions and passed login, recovery, profile, and password fields directly to string functions. Array-shaped login identity/password data could produce runtime conversion errors instead of a bounded client error.
- Actions must now be plain text. Login/admin-login identities and passwords, recovery identifiers, profile fields, and password-change fields are type-checked before use; malformed values return HTTP 400. Registration retains its domain-level field validation.
- Added endpoint-level tests for an array action and an array login identity.
- Validation status: API/security suite (173 assertions), PHP lint for auth API/tests, and `git diff --check` pass.

## 63. Follow-up — integration and notification routes validate action/config inputs (2026-12-17)

- Integration and notification APIs accepted array-shaped action selectors. Integration handlers also passed unvalidated slugs to typed manager methods and silently converted malformed configuration payloads into empty configuration objects.
- Both endpoints now reject non-string actions. Integration slugs must be plain text; configuration accepts an array or valid JSON object data and rejects malformed/scalar payloads instead of silently saving an empty configuration.
- Added endpoint regressions for malformed actions and integration slugs.
- Validation status: API/security suite (175 assertions), PHP lint for affected APIs/tests, and `git diff --check` pass.

## 64. Follow-up — shipping, payment, portal, variant, and coupon action validation (2026-12-17)

- Extended the same request-shape audit to shipping, payment-method, product-variant, retailer, reseller, and coupon APIs. Their action selectors could be arrays/objects, and several decoded JSON scalars were later treated as request maps.
- These endpoints now use array-shaped JSON data only as payload maps and reject non-string action values with HTTP 400 before any selected operation runs.
- Added endpoint regressions for malformed action values across all six routes.
- Validation status: API/security suite (176 assertions), PHP lint for affected APIs/tests, and `git diff --check` pass.

## 65. Follow-up — payment ownership checks preserve international phone identity (2026-12-17)

- Payment-intent creation and payment verification authorized customer ownership using only the last 10 phone digits. That could equate international customers with different country codes when their local-number suffixes matched.
- Added a shared `PhoneNumber::ownershipKey()` normalizer. It treats 10-digit Indian numbers, `+91`/`0091` forms, and the domestic trunk prefix as equivalent, while retaining the full digits for other country codes. Guest order tracking and both payment ownership checks now use the same implementation.
- Added focused phone-normalization tests and API wiring regression coverage.
- Validation status: phone utility suite (6 assertions), API/security suite (177 assertions), PHP lint, and `git diff --check` pass. No payment or customer records were accessed.

## 66. Follow-up — malformed auth fields do not consume login rate limits (2026-12-17)

- Authentication field-shape checks previously ran inside each action handler, after the shared login rate limiter. Repeated malformed login identities could therefore receive rate-limit responses instead of the expected 400 and consume the attempt budget.
- Sensitive text-field validation now runs after method/CSRF checks but before rate-limit accounting. Valid credential attempts remain rate-limited; malformed request shapes do not use those attempts.
- The endpoint regression verifies a malformed login identity returns HTTP 400 and that validation precedes rate-limit enforcement.
- Validation status: API/security suite (177 assertions), PHP lint, and `git diff --check` pass.

## 67. Follow-up — payment endpoints reject malformed checkout and verification fields (2026-12-17)

- Payment order creation, gateway verification, and admin gateway settings previously coerced array/object values to strings or passed scalar JSON payloads into array handlers.
- These endpoints now require array-shaped payloads and plain-text identifiers/signatures, rejecting malformed values with HTTP 400 before order lookup, gateway verification, or configuration persistence. Admin gateway config must be an object/array.
- Added endpoint regressions for payment create, verify, and gateway settings.
- Validation status: API/security suite (178 assertions), payment admin suite (144 assertions), phone normalization suite (6 assertions), PHP lint, and `git diff --check` pass. No payment data was accessed or modified.

## 68. Follow-up — gateway capture ledger and inventory commit atomically (2026-12-17)

- Razorpay and Cashfree verification previously marked `payment_transactions` captured before calling the order-paid/stock adjustment manager. If stock reconciliation failed, the transaction could remain captured while the order stayed unpaid.
- Verification now locks the saved gateway transaction, updates its capture details, marks the order paid, and adjusts inventory inside one database transaction. A failure rolls back the ledger capture and order/stock changes together, leaving the payment attempt available for reconciliation/retry.
- Added a regression assertion that both gateway branches use the shared atomic commit path.
- Validation status: API/security suite (178 assertions), payment admin suite (145 assertions), PHP lint, and `git diff --check` pass. No gateway or customer payment data was accessed.

## 69. Follow-up — privileged API shortcuts require a validated admin session (2026-12-17)

- Payment create/verify, UPI status, search, wishlist, and product-media routes used `Auth::isAdminLoggedIn()`, which only checks a session marker. A stale/revoked admin session could therefore receive privileged behavior in routes that do not invoke the shared admin guard.
- These routes now use `dt_api_is_admin()`, which validates the persisted admin account/session. UPI status also uses the shared country-aware phone key, removing its remaining last-10-digit ownership collision.
- Added regression coverage for the affected routes and verified UPI polling uses the shared phone normalizer.
- Validation status: API/security suite (179 assertions), payment admin suite (145 assertions), phone normalization suite (6 assertions), PHP lint, and `git diff --check` pass.

## 70. Follow-up — UPI status polling validates order-number shape (2026-12-17)

- UPI status polling passed the `order_number` query value directly to `trim()`. Array-shaped values could raise a type error before a controlled client response, and unusually long identifiers were sent to the database lookup.
- The endpoint now requires a plain-text order number, rejects blank or over-100-character values with HTTP 400, and adds regressions for array and oversized inputs.
- Validation status: API/security suite (180 assertions), PHP lint, and `git diff --check` pass.

## 71. Follow-up — product media download validates query parameters (2026-12-17)

- Product media downloads read `mode`, `id`, and `sku` from the query string before validation. Array IDs could be coerced to a different numeric ID, while array modes/SKUs could trigger type conversion failures.
- The endpoint now accepts only the `zip`/`json` modes, non-negative bounded numeric IDs, and text SKUs up to 128 characters. Invalid shapes return HTTP 400 before authorization or product lookup.
- Added endpoint regression coverage for array IDs/modes and oversized SKUs. Validation status: API/security suite (181 assertions), PHP lint, and `git diff --check` pass.

## 72. Follow-up — order detail lookup validates identifier shape (2026-12-17)

- The order details route passed `order_id`/`id`/`order_number` query values directly to `trim()`. An array value could cause a type error before the route returned a controlled response.
- The route now accepts only a string or integer identifier, trims it once, and rejects empty or over-100-character values with HTTP 400 before authentication and lookup.
- Added endpoint regressions for array and oversized identifiers. Validation status: API/security suite (182 assertions), PHP lint, and `git diff --check` pass.

## 73. Follow-up — wishlist IDs reject array coercion (2026-12-17)

- Wishlist product, variant, and customer IDs were cast directly from request data. Array-shaped IDs could trigger conversion warnings or be coerced to an unintended customer identifier before the IDOR check.
- A shared local parser now accepts only non-negative integer values (or bounded digit strings) and returns HTTP 400 for malformed IDs before access checks or wishlist operations.
- Added endpoint regressions for malformed product and customer IDs. Validation status: API/security suite (183 assertions), PHP lint, and `git diff --check` pass.

## 74. Follow-up — customer listing filters validate query shapes and lengths (2026-12-17)

- Customer list and lookup filters previously cast `id` directly and passed `type`/`search` to `trim()`. Array-shaped values could trigger warnings or coercion, and search text had no explicit length bound.
- GET/HEAD query parameters are now checked before permission routing: IDs must be bounded non-negative integers, `type` must be text up to 40 characters, and `search` text up to 120 characters. Invalid values return HTTP 400.
- Added endpoint regressions for array IDs/types and oversized search. Validation status: API/security suite (184 assertions), PHP lint, and `git diff --check` pass.

## 75. Follow-up — public coupon validation rejects malformed checkout fields (2026-12-17)

- Public coupon validation previously trimmed/cast request values directly. Array codes, subtotals, phone/channel fields, or customer IDs could trigger warnings or be coerced into unintended discount inputs.
- The validate action now requires bounded text fields, a finite non-negative subtotal within the supported amount range, and a non-negative integer customer ID before storage checks or discount evaluation. Malformed requests receive HTTP 400.
- Added endpoint regressions for array code, subtotal, and customer ID values. Validation status: API/security suite (185 assertions), PHP lint, and `git diff --check` pass.

## 76. Follow-up — coupon administration validates action-specific fields (2026-12-17)

- Coupon create/update/delete, list, usage, audit, and extend actions trimmed or cast request fields directly. Array input could be converted or cause warnings before the existing business validation.
- Added action-specific field schemas for bounded text, finite numeric amounts, and integer identifiers/limits. Malformed fields now return HTTP 400 before authorization, storage access, or mutation; valid values still pass through the existing coupon policy validation.
- Added regressions for malformed create, update, delete, and list fields. Validation status: API/security suite (186 assertions), coupon/discount suite, PHP lint, and `git diff --check` pass.

## 77. Follow-up — review API validates lookup, filter, and pagination inputs (2026-12-17)

- Review inspect, audit, export, and list routes directly cast numeric query parameters and trim filter strings. Array values could be coerced or generate warnings before permission and data checks.
- GET parameters for review IDs, product IDs, ratings, pagination, status, and search are now shape-checked and bounded before route selection. Invalid values return HTTP 400.
- Added regressions for malformed inspect ID, audit limit, and oversized search. Validation status: API/security suite (187 assertions), PHP lint, and `git diff --check` pass.

## 78. Follow-up — reports API validates filters and bounds product rows (2026-12-17)

- Reports endpoints trimmed range/filter strings and cast the products row limit directly. Array parameters could trigger conversion warnings, and very large limits could request excessive report work.
- Range, format, report type, channel, status, role, and limit inputs are now shape-checked before use. Product report results are capped at 500 rows.
- Added regression coverage for the input-validation and limit-cap wiring. Validation status: API/security suite (188 assertions), reports admin suite, PHP lint, and `git diff --check` pass.

## 79. Follow-up — product catalog filters reject malformed query values (2026-12-17)

- Product catalog role selection cast request values to strings, and the read route cast IDs/prices or trimmed text filters directly. Arrays could be coerced into a role or unintended ID and malformed search/filter values could generate warnings.
- Requested roles and GET catalog filters now require bounded scalar text, non-negative integer IDs, or finite non-negative prices before any catalog lookup. Existing page-size behavior remains capped at 100 and malformed pagination retains its documented defaults.
- Added endpoint regressions for array roles/IDs/prices and oversized search. Validation status: API/security suite, PHP lint, and `git diff --check` pass.

## 80. Follow-up — variant list validates product selectors (2026-12-17)

- The variant list directly cast `product_id` or legacy `id` query parameters to integers. Array values could be coerced into a different selector and trigger warnings.
- Both selector forms now accept only non-negative integers or bounded digit strings and return HTTP 400 for malformed values before database lookup.
- Added endpoint regressions for malformed `product_id` and `id`. Validation status: API/security suite, PHP lint, and `git diff --check` pass.

## 81. Follow-up — notification feed bounds pagination and parses unread filter (2026-12-17)

- The notification feed cast `limit` directly and treated any non-empty `unread_only` value as true, allowing malformed values and unbounded row requests.
- Feed limits now require a non-negative integer and are capped at 100. The unread filter accepts only `0`, `1`, `true`, or `false`; malformed inputs return HTTP 400.
- Added endpoint regressions for malformed limit/filter values and a source assertion for the cap. Validation status: API/security suite, notification admin suite, PHP lint, and `git diff --check` pass.

## 82. Follow-up — integration filters and log pagination are validated (2026-12-17)

- Integration list and log routes passed category/status filters to typed manager methods and cast the log limit directly. Malformed values could cause a 500 or be coerced, and slugs had no maximum length.
- Slugs/categories/statuses now require bounded text; log limits require a non-negative integer and are capped at 500 before retrieval.
- Added endpoint regressions for malformed category, status, and limit values. The integration API smoke checks now explicitly use unauthenticated mode and assert that every protected action returns the expected fail-closed `unauthorized` response when no persisted admin identity exists; manager behavior continues to be tested separately with its isolated fixture. Validation status: API/security suite, integration admin suite, PHP lint, and `git diff --check` pass.

## 83. Follow-up — legacy authentication route validates actions and sensitive fields (2026-12-17)

- `api/auth/index.php` used an unvalidated action in strict dispatch checks and passed login, recovery, password, and profile values directly into typed string operations. Array values could fall through to the default response or cause runtime errors; CSRF arrays could trigger a type error in the guard.
- The legacy route now validates the action and relevant text/CSRF fields, applies the same validation to form and JSON payloads, and dispatches using that normalized payload. Malformed values return HTTP 400 before CSRF handling or rate-limit accounting.
- Added regressions for an array action and array reset token. Validation status: API/security suite, auth/security suite, PHP lint, and `git diff --check` pass.

## 84. Follow-up — audit-log lookup and pagination inputs are validated (2026-12-17)

- The audit API directly cast `page`, `limit`, and record `id`, and forwarded text filters to log search/export methods. Malformed arrays could be coerced or trigger conversion failures before the records were read.
- GET audit IDs and pagination values now require bounded non-negative integers; text filters, correlation IDs, and date fields must be bounded strings. Invalid inputs return HTTP 400 before authorization routing or audit lookup.
- Added regressions for malformed detail ID, logs limit, and oversized search. Validation status: API/security suite, audit admin suite, PHP lint, and `git diff --check` pass.

## 85. Follow-up — pricing history validates lookup and filter inputs (2026-12-17)

- Pricing history and product-history routes cast page, limit, and product ID values directly and cast role/type/search filters to strings. Array parameters could be coerced or generate warnings before the restricted data lookup.
- GET pricing selectors now require bounded non-negative integers; role/type/search values must be bounded strings. Invalid values return HTTP 400 before admin permission evaluation or pricing history reads.
- Added regressions for malformed product ID, limit, and oversized search. Validation status: API/security suite, database/money/price-history suite, PHP lint, and `git diff --check` pass.

## 86. Follow-up — admin security filters require bounded text (2026-12-17)

- Admin security export filters and role-permission lookup cast query values to strings. Array inputs could produce conversion warnings or bypass the intended selector handling.
- `type`, `category`, `severity`, `status`, `search`, and `role` now require bounded plain-text values before export or role lookup. Invalid values return HTTP 400.
- Added regressions for malformed export type/category and role filters. Updated two stale source assertions in the admin security suite to match the current review CSRF coverage and reports action parser. Validation status: API/security suite (195/195), admin security suite (1246/1246), PHP lint, and `git diff --check` pass.

## 87. Follow-up — public content API validates placement and template fields (2026-12-17)

- Content endpoints cast placement, collection slug, route, template key, and share-template variables directly to strings. Array query values could be coerced or emit warnings in public banner, collection, announcement, SEO, and share-template lookups.
- GET content parameters now require bounded plain-text values before dispatch. Invalid values return HTTP 400 before manager reads or template rendering.
- Added regressions for malformed banner placement, collection slug, and oversized share phone input. Validation status: API/security suite, content/marketing admin suite, PHP lint, and `git diff --check` pass.

## 88. Follow-up — catalog search rejects malformed filters before throttling (2026-12-17)

- Search previously converted malformed query/category values into empty filters and silently replaced malformed result limits with the default. An array query could therefore become a broad trending-products request, and invalid attempts still consumed the search rate limit.
- Query/category values are now bounded plain text, limits must be non-negative integers and remain capped at 30, and invalid values receive HTTP 400 before rate-limit accounting.
- Updated endpoint regressions for array query/category/limit values and oversized search text. Validation status: API/security suite, PHP lint, and `git diff --check` pass.

## 89. Follow-up — guest order tracking validates pair inputs before throttling (2026-12-17)

- Guest order tracking previously converted malformed `order_number`/`phone` values to empty strings and applied its rate limit before checking the supported order/phone formats.
- Tracking now requires bounded plain-text values, validates the order-number and phone formats before the rate limiter, and returns HTTP 400 for malformed attempts. Valid lookup behavior and phone ownership comparison remain unchanged.
- Added regressions for array order numbers, oversized phones, invalid order format, and validation-before-throttling. Updated the customer/RMA tracking source assertion to check the shared `PhoneNumber::ownershipKey()` helper instead of an older inline normalizer. Validation status: API/security suite (197/197), customer/RMA tracking suite (8 assertions), phone normalization suite (6 assertions), PHP lint, and `git diff --check` pass.

## 90. Follow-up — customer address API validates IDs and address field shapes (2026-12-17)

- The customer address endpoint cast its action/customer IDs and address text directly. Array values could be coerced into another customer or address ID, or generate PHP conversion warnings before validation.
- Action and ID values now require bounded text/non-negative integers; address and CSRF fields require bounded strings, and `is_default` accepts only boolean forms. Invalid inputs return HTTP 400 before permission checks or address persistence.
- Added endpoint regressions for malformed customer ID, address text, and default flag. Validation status: API/security suite, customer management suite, PHP lint, and `git diff --check` pass.

## 91. Follow-up — cart API validates item lists before persistence (2026-12-17)

- The cart API cast action, role, coupon, product/variant IDs, quantities, and item text directly. For `sync`/`save`, a non-array `items` payload was silently replaced with an empty array and could clear the saved cart.
- Cart actions and fields now require bounded text, item IDs/quantities must be bounded integers, and submitted cart lists must contain at most 100 valid item maps. Malformed requests return HTTP 400 before CSRF-protected persistence or cart mutation.
- Added regressions for array actions/IDs, non-list sync data, and oversized quantities. Validation status: API/security suite, cart/checkout stock-safety suite, PHP lint, and `git diff --check` pass.

## 92. Follow-up — wholesale portal validates action, identity, and contact fields (2026-12-17)

- The wholesale API accepted an untyped action and cast customer/product selectors and contact/profile text directly. Malformed arrays could be coerced to another customer ID or produce warnings during lookup/profile handling.
- Actions now require bounded text; customer, address, product, and transaction IDs require non-negative integers; contact/profile/security fields require bounded plain text before portal dispatch.
- Added regressions for array action, customer ID, and phone. Validation status: API/security suite, wholesale/portal suite, PHP lint, and `git diff --check` pass.

## 93. Follow-up — retailer portal validates customer and address request fields (2026-12-17)

- Retailer portal actions cast customer/address IDs and contact/profile strings directly, including query fields used in admin customer lookups. Array inputs could be coerced to another ID or emit warnings.
- The portal now validates bounded action text, non-negative integer selectors, and bounded text for contact, profile, address, order, and CSRF values before route execution.
- Added regressions for malformed retailer customer IDs and phone fields. Validation status: API/security suite, retailer/portal suite, PHP lint, and `git diff --check` pass.

## 94. Follow-up — reseller portal validates selectors, actions, and contact fields (2026-12-17)

- Reseller dashboard, CRM, address, product, and wallet actions directly cast customer/transaction IDs and contact fields. The action had a type check but no length bound.
- Actions now have a length bound; customer, product, address, lead, and transaction IDs require non-negative integers; contact/profile/order/CSRF fields require bounded plain text before lookup or mutation.
- Added regressions for malformed reseller IDs, phone fields, and oversized action selectors. Validation status: API/security suite, B2B wallet validation/settlement suites, PHP lint, and `git diff --check` pass.

## 95. Follow-up — notification actions validate IDs, text, and retry/pagination data (2026-12-17)

- Notification template, dispatch, retry, log, provider, and in-app actions cast IDs/text directly and accepted malformed log ID lists and pagination values. Arrays could be coerced or trigger warnings before messaging and database operations.
- Notification IDs and pagination now require bounded non-negative integers; action text, recipients, templates, filters, messages, and CSRF tokens require bounded strings. Batch retries accept at most 100 positive log IDs. Invalid payloads receive HTTP 400 before action dispatch.
- Added regressions for malformed IDs, text fields, pagination, and retry lists. Validation status: API/security suite, notifications admin suite, PHP lint, and `git diff --check` pass.

## 96. Follow-up — review mutations validate actions, IDs, text, and batch lists (2026-12-17)

- Review POST actions previously treated unknown actions as public submissions, cast review IDs and reason/reply fields directly, and passed unbounded batch ID arrays into moderation.
- POST actions are now allow-listed; identifiers and text fields must have bounded scalar formats; batch moderation accepts at most 100 positive integer IDs. Malformed payloads return HTTP 400 before authorization, CSRF handling, or review writes.
- Added regressions for malformed IDs, array text/action values, unknown actions, and malformed batch lists. Validation status: API/security suite (204/204), review admin suite (86/86), PHP lint, and `git diff --check` pass.

## 97. Follow-up — wishlist API allow-lists supported actions (2026-12-17)

- Wishlist input IDs were already validated, but arbitrary/oversized action strings silently followed the read path, obscuring invalid client requests and leaving endpoint routing implicit.
- The route now bounds action length, accepts only `view`, `add`, `remove`, `toggle`, and `clear`, and uses strict end-anchored ID parsing. Invalid actions return HTTP 400 before access checks or wishlist operations.
- Added regressions for unknown, oversized, and array actions. Updated the source assertion to recognize the bounded action guard. Validation status: API/security suite (205/205), cart/checkout suite (32/32), PHP lint, and `git diff --check` pass.

## 98. Follow-up — attribute API validates write fields and JSON terms (2026-12-17)

- Attribute create/update/delete and term actions directly trimmed or cast IDs and field values. Malformed arrays could cause PHP type errors, while arbitrary action strings fell through into list behavior.
- The API now limits actions by request method, validates non-negative attribute IDs and bounded text, and requires `values` to be a bounded JSON list before database operations.
- Added regressions for malformed actions, IDs, attribute names, and terms JSON. Updated the source assertion to recognize the bounded action guard. Validation status: API/security suite (206/206), PHP lint, and `git diff --check` pass.

## 99. Follow-up — variant mutations and exports validate bounded payloads (2026-12-17)

- Variant save, matrix generation, bulk update, and CSV export directly cast or mapped request values. Array-shaped values could be coerced or raise errors, matrices could produce unbounded combinations, and bulk writes silently accepted malformed rows.
- Write actions and export selectors now have explicit allow-lists and bounded formats. IDs, amounts, stock, status, matrix lists (maximum 500 combinations), and bulk rows (maximum 500) are checked before authorization or database operations.
- Added regressions for malformed actions/amounts, nested matrix and bulk values, and malformed export selectors. Validation status: API/security suite (207/207), admin security suite (1246/1246), PHP lint, and `git diff --check` pass.

## 100. Follow-up — brand API validates request methods and mutation fields (2026-12-17)

- Brand create/update/delete actions accepted non-string action values, cast IDs and text fields directly, and silently normalized invalid statuses. Unsupported HTTP methods also fell through to the list response.
- The API now allows only GET list and supported POST mutations, validates IDs and bounded text/status fields before authorization, and safely checks uploaded file metadata before processing it.
- Added regressions for malformed actions, IDs, text/status, and unsupported methods. Validation status: API/security suite (209/209), admin security suite (1246/1246), PHP lint, and `git diff --check` pass.

## 101. Follow-up — category API validates CRUD, bulk, and reorder payloads (2026-12-17)

- Category mutations passed request fields into typed catalog methods and bulk/reorder operations with direct casts. Malformed IDs, text, order maps, or bulk arrays could be coerced or cause warnings; unsupported HTTP methods also had no explicit response.
- The route now constrains actions by method and validates IDs, bounded category/media fields, status, display order, bulk deletion lists (maximum 500 IDs), and reorder rows (maximum 500) before permission checks or writes.
- Added regressions for malformed actions/fields/IDs, bulk lists, reorder rows, and unsupported methods. Updated the source assertion to recognize the bounded action guard. Validation status: API/security suite (209/209), admin security suite (1246/1246), PHP lint, and `git diff --check` pass.

## 102. Follow-up — customer API constrains actions and mutation values (2026-12-17)

- The customer API routed actions without a method-specific allow-list and passed profile, status, and financial mutation fields to typed manager logic. Unsupported HTTP methods could fall into a read path; malformed arrays could be coerced or trigger runtime warnings.
- GET/HEAD now default to the `list` read action; supported mutations are allow-listed by method. IDs, profile text, numeric financial values, and read ID parsing are bounded and checked before permission checks or data access.
- Added regressions for malformed/unknown actions, profile and ID values, invalid financial values, and unsupported methods. Updated the source assertion to recognize the bounded action guard. Validation status: API/security suite (210/210), customer management suite (75/75), PHP lint, and `git diff --check` pass.

## 103. Follow-up — product API validates bulk, price, status, and media payloads (2026-12-17)

- Product create/update and bulk actions directly passed price, stock, category, and media values into catalog methods. Malformed arrays could be cast or cause warnings; bulk lists were unbounded. The existing product bulk-action UI also sent `bulk_update_status`, which the API did not implement.
- Product write fields now have bounded scalar/range checks, media lists are capped at 100 entries, and bulk mutations accept up to 500 positive IDs. Unsupported HTTP methods return 405. The `bulk_update_status` action now routes through the existing catalog bulk update path with status validation.
- Added regressions for malformed action/price/ID/media/bulk data, unsupported methods, and the status bulk action. Validation status: API/security suite (211/211), customer management suite (75/75), PHP lint, and `git diff --check` pass.

## 104. Follow-up — order API validates method, actions, and mutation lists (2026-12-17)

- Order POST actions accepted unknown action strings that could fall into order creation, and several query/write paths could cast malformed IDs, item rows, fees, or address fields. Bulk operations bounded list sizes but accepted nested or non-scalar IDs.
- The API now constrains HTTP methods and GET/POST action names, validates query selectors and mutation text, limits bulk order IDs to 100 valid scalar identifiers, validates item rows and quantities, and checks manual shipping fees before checkout/order processing.
- Added regressions for malformed/unknown actions, nested IDs/items, invalid fees, query ranges, and unsupported methods. Kept route-specific tracking/detail error codes intact by leaving those selectors to their existing validators. Validation status: API/security suite (212/212), order status/detail assertions, customer RMA suite (8 assertions), cart/checkout suite (32/32), PHP lint, and `git diff --check` pass.

## 105. Follow-up — payment API bounds gateway and order identifiers (2026-12-17)

- Payment create/verify endpoints rejected array field types but did not bound string lengths or consistently validate order-number/email formats. Verification accepted unknown gateway names until after order lookup.
- Payment fields now have explicit maximum lengths; order numbers must use bounded identifier characters, optional payment emails must validate, and verification gateways are allow-listed before database access.
- Added regressions for oversized order/payment IDs, invalid email, and unknown gateway. Validation status: API/security suite (213/213), payment admin suite (145/145), PHP lint, and `git diff --check` pass.

## 106. Follow-up — shipping API validates logistics request selectors and bounds (2026-12-17)

- Shipping routes cast PIN, AWB, zone text, exception IDs, shipment filters, and pagination values directly. Malformed arrays could be coerced or warn; rates could contain unbounded lists or non-finite amounts; unsupported methods/actions were not consistently rejected.
- The API now allow-lists actions and methods, requires POST for mutations, validates bounded PIN/AWB/order selectors, constrains zone/rate fields and amounts, caps rate rows at 100, validates shipment pagination and exception updates, and checks the carrier probe selector.
- Added regressions for malformed actions, PIN/AWB/zone fields, pagination, exceptions, and unsupported methods. Validation status: API/security suite (214/214), shipping admin/webhook suite (107/107), PHP lint, and `git diff --check` pass.

## 107. Follow-up — carrier webhooks bound signed payload and tracking fields (2026-12-17)

- Delhivery, Blue Dart, and TCI handlers verified signatures and replay IDs but accepted requests without enforcing POST or a payload size bound, and cast signed tracking fields directly to strings.
- Carrier hooks now require POST, cap payloads at 1 MiB and signature headers at 256 bytes, and require bounded scalar AWB/status fields before order updates.
- Added source regression coverage for method, payload, signature, and required tracking field guards. Preserved the existing explicit missing-field branch for observability. Validation status: API/security suite (215/215), shipping admin/webhook suite (107/107), PHP lint, and `git diff --check` pass.

## 108. Follow-up — payment and WhatsApp webhooks bound signed payloads (2026-12-17)

- Razorpay, Cashfree, and WhatsApp webhook handlers trusted raw request sizes and directly consumed signature headers and provider event fields. Malformed nested payment entities or array-shaped identifiers could raise warnings or runtime errors before a clear client response.
- The handlers now require their expected methods, cap request bodies at 1 MiB and signature/timestamp headers, and validate event IDs, status, amount, currency, nested entity shape, and WhatsApp verification challenge fields before business processing.
- Added source regression coverage for method, payload, signature, and event-field guards. Updated the Cashfree source assertion to track the raw event type bound. Validation status: API/security suite (216/216), payment admin suite (145/145), PHP lint, and `git diff --check` pass.

## 109. Follow-up — upload metadata and media deletion selectors are validated (2026-12-17)

- The media upload endpoint indexed PHP upload metadata without checking its shape, returned raw upload error codes, and did not fail closed if MIME inspection or installation of the upload-directory guard failed. It also checked HTTP method after admin authentication.
- Upload requests now reject unsupported methods before authorization, validate scalar upload metadata and nonempty genuine PHP temporary files before MIME inspection, return generic upload/type errors, and fail closed if MIME detection, directory creation, or guard-file installation fails. Existing MIME-derived extensions and size limits remain in place.
- Media deletion now accepts only a bounded plain filename with a gallery-supported media extension, rejects Unix/Windows path separators and symlink-resolved mismatches, and retains legacy media filenames. Added regression checks for method handling, metadata validation, and filename validation. Validation status: API/security suite (219/219), PHP lint for touched PHP files, and `git diff --check` pass.

## 110. Follow-up — product media archive download is explicitly read-only (2026-12-17)

- The product media ZIP/JSON route performed catalog and filesystem work for any HTTP method even though the feature is a read-only download.
- The route now accepts GET only, returns 405 with `Allow: GET` for other methods, and does this before database or archive work. Added a route regression for POST rejection. Existing archive source containment, SSRF restrictions, per-file/total byte bounds, and fail-closed partial-archive handling remain in place. Validation status: API/security suite (220/220), PHP lint for touched PHP files, and `git diff --check` pass.

## 111. Follow-up — media upload UI matches server-supported formats and limits (2026-12-17)

- Both admin media upload pickers used `image/*`, which offered formats such as SVG that the upload API intentionally rejects, and relied on server responses for size and type feedback.
- Pickers now enumerate JPEG, PNG, WebP, GIF, and MP4. Both batch upload screens check MIME and the matching 10 MiB image / 25 MiB video limit before sending; the product cover/gallery pickers also exclude unsupported formats. Added regression coverage for UI/API policy alignment. Validation status: API/security suite (221/221), PHP lint for touched PHP files, and `git diff --check` pass.

## 112. Follow-up — brand logo upload failures are surfaced accurately (2026-12-17)

- Brand logo pickers advertised SVG even though the API allowed only JPEG/PNG/WebP. The upload helper treated malformed, oversized, or failed uploads as “no logo”, allowing a create/update to report success while silently retaining the old logo or saving without the chosen logo. Some form handlers also redirected after failed responses.
- Brand pickers now accept only JPEG, PNG, and WebP, preview handlers enforce the 5 MiB limit, and create/update API actions reject an attempted logo upload that cannot be stored. The API verifies genuine PHP upload temp files, checks directory creation, and uses a full random filename suffix. Brand add/edit handlers now require `success: true` and preserve the form with an error message on failure. Variant image picker is aligned with accepted raster formats. Added regression coverage. Validation status: API/security suite (222/222), PHP lint for touched PHP files, and `git diff --check` pass.

## 113. Follow-up — product variant payloads are validated before syncing rows (2026-12-17)

- Product writes validated media lists but passed nested `variants` directly into `ProductCatalog`. Invalid JSON strings could normalize to an empty list, and malformed nested stock, price, or image values could be coerced or warn. Since update replaces the variant table from that list, a malformed payload could clear valid variants.
- The product API now requires a valid list of at most 500 variant objects, bounds text fields, validates the selling type, requires whole-number non-negative stock within the supported bound, and validates finite non-negative price values before admin authorization and storage. Added regressions for invalid list format, nested image/price values, fractional stock, and oversized lists. Validation status: API/security suite (222/222), PHP lint for touched PHP files, and `git diff --check` pass.

## 114. Follow-up — product image URL validation matches database storage and rendering (2026-12-17)

- Product image API fields allowed 2,048-character URLs while `products.primary_image`, `product_media.image_url`, and `product_variants.image` are VARCHAR(255). `ProductCatalog::storableMedia()` silently discarded longer values and converted unsupported URI schemes into broken local paths; variant hex values accepted malformed CSS colors.
- Product API now enforces the schema's 255-character limit across primary, gallery, and variant images, accepts only safe local paths or HTTP(S) URLs without control characters, credentials, or backslashes, and rejects malformed variant hex colors. Catalog normalization applies the same scheme/control checks. The variant picker now accepts only valid 3- or 6-digit hex colors. Added endpoint and catalog-helper regressions. Validation status: API/security suite (222/222), PHP lint for touched PHP files, and `git diff --check` pass.

## 115. Follow-up — media cleanup protects shared files and reclaims abandoned uploads (2026-12-17)

- The admin media delete route unlinked a file without checking database references, so deleting an image used by a product, variant, category, brand, banner, or site content could break that page. Product editor uploads were also saved before product changes, leaving unreferenced files after media removal, cancelled edits, or failed saves.
- Added `MediaReferenceGuard` to inspect known media columns across catalog, category, content, brand, SEO, and settings tables. Deletion now refuses referenced files with HTTP 409 and fails closed if reference checks cannot run. Product editor tracks uploaded and pre-existing media, requests cleanup after removal/save/page exit, and relies on the server reference check to preserve files still in use. Added SQLite regressions for shared product/category references and unrelated filenames, plus editor cleanup assertions. Validation status: API/security suite (224/224), PHP lint, JavaScript syntax checks, and `git diff --check` pass.

## 116. Follow-up — catalogue category and banner images upload before save (2026-12-17)

- The active catalogue category and banner forms used FileReader previews only. Their save handlers then submitted `data:` preview URLs (or no category image fields), while the API/catalog persisted only bounded URLs, so the UI could appear to accept an image that was never stored.
- Catalogue image pickers now accept the upload API's supported raster formats, enforce its 10 MiB image limit, upload with the admin CSRF helper, and wait for uploads before saving. Category thumbnail/hero URLs are included in category create/update payloads; desktop/mobile banner previews resolve to uploaded URLs before banner persistence. Category and banner API validation now matches the 255-character media columns and rejects unsafe category media URLs. Added a regression covering the upload, wait, persistence, format, and size contract. Validation status: API/security suite (225/225), PHP lint for changed PHP files, JavaScript syntax checks, and `git diff --check` pass.

## 117. Follow-up — category “Featured” controls no longer change status or claim unsaved work (2026-12-17)

- The category table had a “Featured” star wired to the status API, so clicking it could deactivate a category even though the database has no category featured column. The status filter hard-coded counts and every row was marked `data-status="active"`; the separate bulk-action panel only displayed success toasts without calling the API.
- Removed unsupported category-feature controls, derive each row's filter state from its saved status, and removed stale counts. The bulk-action panel now calls the existing authenticated update/delete API paths, supports activation/deactivation/deletion, and surfaces partial failures. Added a regression for the rendered status, removed feature control, and real bulk-action wiring. Validation status: API/security suite (226/226), PHP lint, JavaScript syntax checks, and `git diff --check` pass.

## 118. Follow-up — collection assignments and image URLs follow public/schema constraints (2026-12-17)

- The collection editor advertised published products but its POST handler accepted any existing product ID, so a forged request could attach drafts that would never render on the storefront. Its image URL input and server handler also exceeded the `curated_collections.image_url VARCHAR(255)` schema and accepted malformed HTTP(S) URLs or unsafe local paths. Array-shaped text fields could be coerced into warnings.
- The editor now bounds image URLs to 255 characters and validates local paths and HTTP(S) URLs for safe structure, rejects non-scalar text and malformed/oversized product ID lists, and verifies assignments against the same public product statuses used by the picker. Added a regression for these contracts. Validation status: Content/marketing suite (79/79), PHP lint, and `git diff --check` pass.

## 119. Follow-up — subcategory merchandising uses its actual parent category (2026-12-17)

- The subcategory detail page included the shared category merchandising panel without a parent category ID. The panel therefore fell back to the first category and displayed/saved the wrong category's sort, pin, and visibility preferences.
- The detail page now passes the joined parent category ID and name into the panel; a regression asserts the parent context is set before inclusion. Validation status: Content/marketing suite (80/80), PHP lint, and `git diff --check` pass.

## 120. Follow-up — navigation builder validates saved links and reports edits accurately (2026-12-17)

- The builder could report an item as added after rejecting an overlong label and clearing the input. Drag-and-drop order changes did not refresh the desktop/mobile previews. Menu save accepted malformed item shapes and prefix-only HTTP(S) URLs, and the storefront reader repeated similarly loose URL checks.
- Add/quick-add now preserve invalid input and only report success after insertion; drag reorder refreshes both previews and explains that the operator must save to publish. Menu writes and storefront reads validate bounded text, list/object shapes, local paths, anchors, HTTP(S) hosts, and URL credentials. The builder uses the shared storefront reader for saved data. Added regression coverage. Validation status: API/security suite (227/227), content/marketing suite (80/80), PHP lint, JavaScript syntax check, and `git diff --check` pass.

## 121. Follow-up — SEO canonical and Open Graph settings reach the storefront (2026-12-17)

- The SEO editor copy promised canonical URL and Open Graph management, but it only saved title, description, and keywords. Canonicals were not editable, Open Graph images stayed hard-coded, and collection pages ignored their canonical value. Saving blank text could emit empty `<title>` or description tags.
- Added canonical URL and Open Graph image fields to the editor, persisted them with 255-character/schema-aligned validation, and rendered them on home, shop, and collection pages with safe defaults. Blank saved titles/descriptions now fall back to generated page defaults. Added regression checks. Validation status: API/security suite (228/228), content/marketing suite (80/80), PHP lint for changed PHP files, and `git diff --check` pass.

## 122. Follow-up — banner forms save the chosen placement and status, and reorder is actionable (2026-12-17)

- Banner add/edit handlers read placement and status by fixed select indexes that pointed at mobile-image behavior and device visibility. Consequently placements could fail validation and inactive/scheduled choices could be silently saved as active. The reorder page had a save button but no way to change card order, while the API accepted duplicate, partial, and unknown IDs and updated non-transactionally.
- Forms now use named placement/status/priority fields, stable database placement values, and only supported active/inactive states. Reorder offers accessible move-up/down controls with success/error feedback; the API requires the exact current banner ID set and commits all positions atomically. Banner status/delete actions refresh the active/total summary. Added regression coverage. Validation status: API/security suite (229/229), PHP lint, JavaScript syntax checks, and `git diff --check` pass.

## 123. Follow-up — subcategory forms and product-safe actions use the correct records (2026-12-17)

- Subcategory add/edit pages reused the parent category form, so writes could target categories; edit also showed fixed demo values instead of the requested record. Product counts and valuation were attributed to the parent line, and the reorder screen sent category IDs to the category reorder API.
- Added a dedicated subcategory form and create/update client actions, loads the selected database row for edit, scopes product counts/valuation to the subcategory with a legacy text fallback, and blocks deletion or parent changes while products remain linked. Removed the misleading reorder control and made its route explain that the schema has no subcategory ordering field.
- Added regression assertions for dedicated forms, database-backed edit, linked-product deletion protection, and no category reorder call. Validation status: content/marketing suite (83/83), API/security suite (230/230), PHP lint for all touched PHP files, JavaScript syntax check, and `git diff --check` pass. The API test harness emitted its expected simulated database failure logs while all assertions passed.

## 124. Follow-up — category merchandising rejects duplicate positions and partial rows (2026-12-17)

- Merchandising saves accepted duplicate positions and silently discarded malformed or duplicate product rows, then returned success. This could publish an ambiguous ordering or incomplete preference set without telling the admin.
- The admin now blocks saves when positions collide; the API validates list/object shape, bounded product IDs and positions, unique IDs and positions, and explicit boolean visibility flags before saving. Invalid input now fails with an actionable error rather than a partial success.
- Added a regression assertion for client and server validation. Validation status: content/marketing suite (84/84), API/security suite (230/230), PHP lint, and `git diff --check` pass. The API harness emitted the same expected simulated database failure logs while all assertions passed.

## 125. Follow-up — category form and reorder match persisted schema and IDs (2026-12-17)

- The category editor showed parent, featured, mega-menu, sidebar, and layout controls that the categories table and save API do not persist. The reorder page derived IDs from row position because hierarchy rows lacked the `data-cat-id` it read, and its response handling could display success after an API failure. Editing an invalid/missing ID could also render an enabled form.
- Removed unsupported category controls, made category edit fail closed with an explicit error for invalid/missing/unavailable records, added real category IDs to the hierarchy rows, and made reorder validate the complete current ID set and contiguous unique positions before updating. The page now reports API failures accurately.
- Added regression assertions for schema-aligned controls, ID serialization, complete-set reorder validation, and missing-record protection. Validation status: content/marketing suite (87/87), API/security suite (230/230), PHP lint for touched PHP files, inline JavaScript syntax check, and `git diff --check` pass. The API harness emitted its expected simulated database failure logs while all assertions passed.

## 126. Follow-up — category list and detail metrics show real taxonomy data (2026-12-17)

- The category list rendered a permanent dash for every subcategory count and mislabeled a media status as display style. Product counts used name-word heuristics that could assign one category's count to another, while category detail showed an “Unknown category” dashboard and could count only part of a category's linked products.
- The list now queries real subcategory totals, labels media accurately, and fails visibly on unavailable data. Product totals use exact category IDs or exact saved names without fabricating matches from terms like “saree”. Category detail returns a clear not-found/unavailable state instead of a synthetic record and includes exact legacy name matches in its linked-product count.
- Added regression assertions for saved counts, labels, single-category ID/name attribution, and missing-record state. Validation status: content/marketing suite (90/90), API/security suite (230/230), PHP lint, an in-memory SQLite category-attribution smoke check, and `git diff --check` pass. PHPUnit is not installed in this environment, so the broader `ProductCatalogTest` class could not be run. The API harness emitted its expected simulated database failure logs while all assertions passed.

## 127. Follow-up — catalogue dashboard taxonomy totals come from saved records (2026-12-17)

- The overview flow displayed twice the category count as subcategories and used category count as curated collection count, even when saved records differed. It also described all categories as active and product records as depot stock.
- The overview now uses saved category and subcategory rows, shows active/inactive category counts, uses the real collection total from the database-backed KPI query, and labels product totals as records across statuses. Collection totals display unavailable when storage cannot provide them.
- Added a regression assertion for actual subcategory and collection count sources and removed count-multiplication placeholders. Validation status: content/marketing suite (91/91), PHP lint, and `git diff --check` pass.

## 128. Follow-up — catalogue preview uses saved storefront data and working viewport controls (2026-12-17)

- The dashboard's “Live Storefront Landing Simulator” displayed fixed demo names, images, and prices for every category. Its Desktop/Tablet/Mobile controls were inert, and its storefront link passed a slug through the name-based filter parameter.
- Rebuilt the preview from saved categories and public products, rendering the saved banner, description, live status, customer price, and accurate empty states. Category selection reloads the preview, viewport controls change its width, and the storefront link uses `category_slug`.
- Added a regression assertion for saved data, interactive controls, correct slug routing, and removal of demo products. Validation status: content/marketing suite (92/92), PHP lint, inline JavaScript syntax check, and `git diff --check` pass.

## 129. Follow-up — SEO editors keep the selected record context and describe draft tools accurately (2026-12-17)

- Category/collection SEO selectors silently fell back to the first record when a requested ID no longer existed. Category and subcategory detail pages both embedded the generic panel, causing the subcategory view to edit homepage metadata despite having no dedicated public URL. The “AI” SEO and description buttons used random local templates containing unverified marketing claims.
- SEO selectors now preserve explicit IDs and disable editing with a clear message for missing records; category detail uses its own category SEO context, and subcategory detail explains that its public route is not available. Local neutral templates are labeled as drafts and no longer invent certifications, delivery promises, or sourcing claims.
- Added regression assertions for selection safety, subcategory SEO context, and truthful draft labels. Validation status: content/marketing suite (94/94), PHP lint, JavaScript syntax check, stale-call-site search, and `git diff --check` pass.

## 130. Follow-up — banner preview follows saved fields and draft copy makes no unsupported claims (2026-12-17)

- Banner previews displayed unrelated sample images, products, and prices and did not reflect the edited title, subtitle, or CTA. The “AI Generate Copy” helper randomized claims about certifications, margins, and delivery that were not verified by the banner form.
- Desktop/mobile previews now show the entered copy and selected/uploaded banner images. Replaced the unrelated sample product cards with the actual banner fields, and renamed the local copy helper as a neutral draft generator with no unsupported operational claims.
- Added regression assertions for preview bindings, uploaded image synchronization, removal of demo prices, and accurate draft naming. Validation status: content/marketing suite (96/96), PHP lint, JavaScript syntax check, stale-call-site search, and `git diff --check` pass.

## 131. Follow-up — banner forms require real media and avoid unsaved layout controls (2026-12-17)

- Desktop/mobile aspect ratio and text/device behavior selectors only changed preview CSS; none of those values were persisted or used by storefront rendering. New banners could be saved with the unrelated product demo image, and editing a missing ID silently loaded the first banner. The API also reported success for stale update IDs.
- Removed unsupported layout controls, kept image dimensions as recommendations, require a real desktop upload, and use the desktop image when no separate mobile asset is chosen. Edit now fails closed for invalid/missing/unavailable records, and the API verifies the banner exists before update.
- Added regression assertions for removed controls, image requirement, missing-row protection, and API existence checking. Validation status: content/marketing suite (98/98), API/security suite (230/230), PHP lint, JavaScript syntax check, stale-control search, and `git diff --check` pass. The API harness emitted its expected simulated database failure logs while all assertions passed.

## 132. Follow-up — banner list deletion and status controls report accessible saved actions (2026-12-17)

- The delete endpoint returned success even if the banner row had already disappeared, allowing the list to present a stale delete as completed. Status changes used a clickable `<span>` with no keyboard interaction or pressed state, and the icon-only delete button had no accessible name.
- Delete now checks the requested banner exists and returns 404 when it does not. The status control is a native button with an updated pressed state and accessible label; delete buttons now have descriptive labels and titles.
- Added regression assertions for stale deletion handling and keyboard-accessible controls. Validation status: content/marketing suite (99/99), API/security suite (230/230), PHP lint, and `git diff --check` pass. The API harness emitted its expected simulated database failure logs while all assertions passed.

## 133. Follow-up — saved banner placements render on storefront pages (2026-12-17)

- Admin exposed six banner placements, but only the homepage hero had a storefront consumer. Category header, collection spotlight, checkout offer, WhatsApp catalog promo, and footer ribbon banners could be saved and activated without appearing on their intended pages.
- Added a shared storefront banner renderer with escaped text and attributes, safe internal/HTTPS link handling, responsive desktop/mobile image selection, and styled layouts. Category banners render on filtered shop pages; catalog promos render in the shop; collection banners render on collection pages; checkout offers render in the checkout modal; footer ribbons render before the site footer.
- Added assertions that each non-hero placement is connected to a route and renderer output follows escaping, safe-link, and mobile image rules. Validation status: content/marketing suite (101/101), API/security suite (230/230), PHP lint for all changed PHP files, and `git diff --check` pass. No live database or browser preview was used.

## 134. Follow-up — homepage hero honors mobile assets and URL validation rejects backslashes (2026-12-17)

- Banner admin saved dedicated mobile images, but the homepage hero always rendered the desktop image. The homepage and banner API URL checks also used a malformed backslash character-class regex, so that portion of the validation did not work as intended.
- Homepage hero now uses the saved mobile image via a responsive `<picture>` source with the validated desktop image as fallback. Replaced the malformed checks with explicit control-character and backslash rejection in both homepage and API URL validation.
- Added regression checks for mobile hero output and both validator paths. Validation status: content/marketing suite (102/102), API/security suite (230/230), PHP lint for changed PHP files, validator primitive smoke check, and `git diff --check` pass.

## 135. Follow-up — banner admin ordering matches storefront tie handling (2026-12-17)

- The storefront ordered equal-priority banners by descending ID, while the admin list used ascending ID. Newly created banners commonly share priority 1, so the order shown to administrators could differ from the order customers saw.
- Aligned the admin list's deterministic tie-breaker with `ContentManager`, keeping the displayed order consistent until an explicit reorder assigns unique priorities.
- Added a regression assertion for matching order clauses. Validation status: content/marketing suite (103/103), PHP lint, and `git diff --check` pass.

## 136. Follow-up — legacy marketing promo strips render and count under their normalized placement (2026-12-17)

- The older marketing editor still offered `promo_strip`, which `ContentManager` normalizes to `promo_banner`. No storefront route rendered that placement, and its dashboard KPI only counted the pre-normalized alias, so saved strips appeared neither live nor in the metric.
- Added the normalized promo strip to the homepage below the hero and made the KPI count both the legacy and normalized placement labels.
- Added regression assertions plus a mock-store promo-render smoke check. Validation status: content/marketing suite (104/104), PHP lint, promo placement smoke check, and `git diff --check` pass.

## 137. Follow-up — shared banner deletion reports stale IDs accurately (2026-12-17)

- The legacy marketing form uses `ContentManager::deleteBanner()` directly. That method returned success for any executed SQL delete, including a missing ID, and always returned success when deleting a nonexistent in-memory banner. The newer API had a stale-ID check, but this shared path did not.
- Shared banner deletion now returns false unless exactly one saved row was deleted, and mock mode also reports missing IDs as not found. This keeps the legacy form's success message truthful.
- Added a regression assertion for repeated deletion. Validation status: content/marketing suite (105/105), PHP lint, and `git diff --check` pass.

## 138. Follow-up — ContentManager demo fixtures are limited to non-production environments (2026-12-17)

- When the database was unavailable, ContentManager could return built-in or in-memory demo banners, homepage sections, collections, announcements, SEO, share templates, and social channels. Some connected-database SEO read failures also returned sample metadata, making sample content look live during production outages.
- Mock/demo content now requires `APP_ENV=local`, `development`, or `testing`. In production (and when the environment is unset), unavailable marketing reads return empty results; SEO query failures are logged and no longer fall back to sample metadata. The content marketing suite explicitly opts into `APP_ENV=testing`.
- Added a regression check that production mode suppresses both mock objects and built-in fixtures for all seven content read groups. Validation status: content/marketing suite (106/106), PHP lint, and `git diff --check` pass.

## 139. Follow-up — curated product demos and mock writes are blocked in production mode (2026-12-17)

- Curated-product reads still returned sample IDs 1–3 and could synthesize product cards during a production database outage. ContentManager mutation methods could also return successful IDs/booleans after writing only to request-local mock arrays if called outside the existing page/API guards.
- Curated IDs and synthetic product records now use the local/development/testing gate. All ContentManager mock mutation paths return failure in production or when `APP_ENV` is unset, rather than reporting unsaved content as persisted.
- Expanded regression coverage for curated-product outage reads and representative banner, section, collection, merchandising, announcement, SEO, and social mutations. Validation status: content/marketing suite (107/107), PHP lint, and `git diff --check` pass.

## 140. Follow-up — homepage catalog cards show real prices, stock, discounts, and reviews (2026-12-17)

- The homepage doubled every catalog product to fill a two-row rail and displayed generated AI match percentages, 40% assumed reseller profit, default 50%-style markdowns, and fabricated 4.9-star/84-review counts. It also used the default customer price for every signed-in role and always offered Add to Cart regardless of saved stock.
- Cards now appear once, use `ProductCatalog::getPriceDisplay()` for the current account role, show only saved sale and review data, and link to details when pricing or stock does not permit adding to cart. Category filters now pass saved names through escaped data attributes instead of interpolating database text into inline JavaScript.
- Added regression checks for role-based pricing, saved review data, unique items, and removal of fabricated metrics. Validation status: content/marketing suite (108/108), PHP lint, stale-claim search, and `git diff --check` pass.

## 141. Follow-up — homepage reviews come only from confirmed approved database records (2026-12-17)

- The homepage combined database reviews with hardcoded fictional customer/reseller/wholesale testimonials, displayed an unsupported 50,000-buyer and 4.9/5 aggregate claim, and labeled all approved reviews as verified purchases. A swallowed `Database::query()` error could also look like a successful empty review list.
- Removed static testimonials and unsupported aggregate metrics. The section now appears only after a successful direct PDO read, filters to approved reviews with valid ratings and non-empty text, shows an explicit empty state for a confirmed empty result, and distinguishes verified purchases from other approved reviews.
- Added regression checks for data-backed output, failure-state gating, and removal of the fake claims/testimonials. Validation status: content/marketing suite (109/109), PHP lint, and `git diff --check` pass.

## 142. Follow-up — homepage offers and video rail use saved catalog data (2026-12-17)

- The deals rail used a fixed 30% headline, a fabricated daily countdown, customer-only prices for every account, fallback products with no discount, and invented stock quantities/scarcity labels. It now appears only for genuinely discounted, purchasable, in-stock items; sale labels and prices come from `ProductCatalog` for the current role, and displayed stock is the saved quantity. Removed the unsupported countdown and its JavaScript timer.
- The product-video rail previously filled an empty video feed with ordinary catalog products, labeled them as live/original content, and used customer prices for all roles. It now stays hidden unless products have video media, uses role-resolved prices, and labels the content as product video. Corrected its review-count icon from a view counter to a rating star.
- Added regression checks for truthful offer eligibility/prices/inventory, absence of synthetic countdowns and stock, and actual-media-only video cards. Validation status: content/marketing suite (112/112), PHP lint for changed PHP files, and `git diff --check` pass. No live service or browser preview was used.

## 143. Follow-up — homepage category and support content stays factual and accessible (2026-12-17)

- Category image fallback read `img`, but `ProductCatalog::getCategoriesWithDetails()` returns `image`; saved category images were therefore skipped. It now reads the returned field and uses the neutral no-image asset if no category image exists, rather than showing unrelated product images. Removed unsupported “Verified Mill”, “Direct Surat Wholesale”, and “Exclusive Collection” fallback claims. Category cards are semantic links and can be followed by keyboard and assistive technology.
- Replaced the static “new arrivals 2026”, factory-direct, zero-middlemen, and live-support claims with catalog and wholesale/reseller wording. The video shortcut is shown only when actual video media exists, and the image-based hero no longer displays an audio control. WhatsApp support copy now invites a message without promising live availability; its external link uses `rel="noopener noreferrer"`.
- Added homepage regression assertions for category image source, neutral placeholders, factual hero/support copy, and secure WhatsApp link attributes. Validation status: content/marketing suite (114/114), PHP lint for changed files, JavaScript syntax check, and `git diff --check` pass. No browser preview or live service was used.

## 144. Follow-up — homepage shortcuts target existing content and sort controls work (2026-12-17)

- The Shop shortcut scrolled to a product section that disappears when the catalog is empty, and the Offers shortcut targeted `section-offers` while the actual section is `section-deals`. Shop now links directly to `shop.php`; the Offers shortcut is rendered only when role-eligible discounted, in-stock products exist and links to the real section. Empty category lists no longer leave a blank category rail, and categories with no products visible to the current role are omitted.
- The deal footer sent `sort=discount`, but the shop page ignored query sorting. Added an allowlisted sort query read, synced the sort selector, and made “Newest First” compare saved `created_at` timestamps with ID tie-breaks. ProductCatalog now includes `created_at` in shaped products, and shop cards expose it as escaped data for the client sort. Deal button copy now says “Add to Cart” to match its action.
- Video cards now respond to Enter and Space as well as pointer input. Added regression checks for the shortcut targets, role-visible offers, sort initialization, timestamp data, and keyboard activation. Validation status: content/marketing suite (115/115), pricing suite (69/69), full PHP lint (601 files, 0 errors), JavaScript syntax check, and `git diff --check` pass. No live browser session or deployment was used.

## 145. Follow-up — mobile pages no longer block browser zoom (2026-12-17)

- Twenty pages across the storefront, customer account, checkout, reseller/retailer/wholesale portals, and core admin screens used `maximum-scale=1` with `user-scalable=no`. These directives prevent users from pinching to enlarge text and controls. Replaced them with the standard width and initial-scale viewport, preserving responsive sizing while allowing browser zoom.
- Added regression coverage for the storefront, checkout/account/trade pages, and core admin screens. Validation status: focused content/marketing suite, PHP lint, global scan for remaining zoom-blocking viewport directives, and `git diff --check` pass.

## 146. Follow-up — homepage product-card controls work with keyboard and assistive technology (2026-12-17)

- Desktop Quick View buttons sat inside an `aria-hidden="true"` container but remained keyboard focusable; their hover layer also stayed transparent when reached by keyboard. Removed the conflicting ARIA hiding and added a `:focus-within` state so keyboard focus reveals the action. Mobile and desktop Quick View buttons now have type and product-specific accessible names.
- Broken product image URLs previously fell back to a different product photo. They now use the neutral no-image asset. Added regression assertions for keyboard-visible Quick View, labels, and non-misleading image fallback.
- Validation status: content/marketing suite (117/117), PHP lint for changed files, and `git diff --check` pass.

## 147. Follow-up — shop categories, facets, stock labels, and controls reflect the live catalog (2026-12-17)

- The shop hero showed hardcoded Sarees/Kurtis/Lehengas promotions, fixed discounts/prices, and unrelated product images; its actions filtered arbitrary category names, while the slider assumed exactly three slides and auto-advanced. It now builds up to three slides from categories that have products visible to the current role, uses saved category/product media and real product counts, filters by the selected category, and scrolls to the results. Slide count, navigation dots, and active-slide accessibility state are data-driven; autoplay was removed. Dot and arrow targets were enlarged for touch and keyboard use.
- Static color, size, fabric, and discount facets could advertise values absent from the visible catalog. Facets now come from role-visible product and variant data, all product colors are included in matching, and swatches are keyboard-operable buttons with synchronized `aria-pressed` state. Corrected the availability filter to distinguish “Out of Stock” from “In Stock” instead of labeling all unavailable products “Pre-Order”. Added explicit `type="button"` to shop-page buttons.
- Shop product Quick View previously repeated the homepage’s hidden-but-focusable accessibility issue. It now has a product-specific accessible name and a focus-visible overlay.
- Added regression assertions for catalog-derived hero/facets, stock labels, button types, slider state, and Quick View access. Validation status: content/marketing suite (122/122), full PHP lint (601 files, 0 errors), JavaScript syntax check, and `git diff --check` pass. No browser or live service was used.

## 148. Follow-up — shop price filters cover the current role’s full price range (2026-12-17)

- Shop filters were fixed at ₹500–₹30,000. This excluded lower-priced products from the default results and made products above ₹30,000 impossible to include even when no price filter was selected. Bounds now start at ₹0 and expand to the next ₹100 above the highest purchasable price resolved for the current account role.
- Price range labels, slider values, presets, active-filter badges, clear-filter actions, and reset state now share those page-specific bounds. Presets adapt when the observed price ceiling changes.
- Added regression checks for dynamic PHP bounds and presets, client bootstrap values, active-state comparisons, and reset defaults. Validation status: content/marketing suite (123/123), PHP lint for changed files, JavaScript syntax check, and `git diff --check` pass.

## 149. Follow-up — full-set access notice matches account-role checks (2026-12-17)

- The shop restriction message claimed full-set orders required a “verified” account and instructed all users to sign in as wholesale. The actual shared access rule permits both retailer and wholesale accounts and does not check a verification flag at this boundary. Updated the notice to name the two accepted account types without asserting verification.
- Added a regression assertion comparing the user-facing notice with the role list in `ProductCatalog`. Validation status: content/marketing suite (124/124), PHP lint for changed files, JavaScript syntax check, and `git diff --check` pass.

## 150. Follow-up — product detail availability and review summary use saved state (2026-12-17)

- The product detail trust strip always said “In Stock & Ready to Ship”, even while its purchase panel correctly showed an out-of-stock message. It now displays the catalog availability state with matching accessible icon and styling.
- The top review pill used cached product rating/count fields while the review chart and cards came from approved review rows. The displayed count and average now derive from the same approved-review histogram, so the summary cannot imply unapproved or removed reviews.
- Long review text detection now uses the existing Unicode-safe slicing helper instead of requiring the optional `mbstring` extension. Updated full-set copy to describe the configured piece count without claiming every color-size combination is included.
- Validation status: content/marketing suite (124/124), API/security suite (230/230), PHP lint for product page and security test, and `git diff --check` pass. The API suite printed its existing simulated missing-table/connection diagnostics; those are covered by passing assertions, and no live review records were read.

## 151. Follow-up — wholesale product selection reaches cart validation as a real variant (2026-12-17)

- Wholesale PDP hid the color and size selectors while sending placeholder “All Colors / All Sizes” values. Cart validation requires a real selected variant and its stock, so such line items could not pass validation whenever the product had variants. Wholesale users now get the same catalog-backed selectors as other single-piece shoppers, and selection carries the configured MCQ quantity step. The page now describes MCQ as a minimum multiple for the selected variant instead of claiming a lot automatically contains every combination.
- Variant sizes are only selectable when that color-size row is active and has positive stock. Removed synthetic fallback stock values from the PDP selection payload.
- Added a cart regression assertion for the PDP-to-validation variant handoff. Validation status: cart/checkout/stock suite (33/33), content/marketing suite (124/124), PHP lint for changed PHP files, JavaScript syntax check, and `git diff --check` pass. The cart suite reported its existing in-memory session fallback; all assertions passed. No live catalog was accessed.

## 152. Follow-up — order API validates product-variant ownership before reserving stock (2026-12-17)

- Order creation accepted a variant ID from the request without confirming it belonged to the requested product. The transaction could therefore decrement a different product's variant inventory. It now resolves the submitted variant from that product's live catalog rows, checks active status, color/size consistency, and available variant quantity, then stores its authoritative SKU and identifiers.
- The atomic variant decrement now includes both variant ID and product ID in its predicate as a second ownership check.
- Added a regression assertion for ownership, availability, and scoped stock decrement. Validation status: API/security suite (231/231), cart/checkout/stock suite (33/33), PHP lint, and `git diff --check` pass. The API harness emitted existing simulated missing-table/connection diagnostics and the cart suite used its in-memory session fallback; assertions passed. No live orders or stock were accessed.

## 153. Follow-up — checkout verifies payment availability before reserving inventory (2026-12-17)

- Checkout accepted known payment method names without verifying the gateway was enabled or had the credentials needed to initialize it. A misconfigured method could create an order and reserve inventory before the payment endpoint rejected it. Checkout now checks active gateway state and required UPI, Razorpay, or Cashfree configuration before order creation.
- Cash on Delivery is rejected for trade/reseller roles and its configured minimum/maximum are checked against the final amount including handling fee before inventory reservation. This aligns order creation with the payment-method list and payment initialization rules.
- Added regression coverage for the pre-order checks. Validation status: API/security suite (232/232), cart/checkout/stock suite (33/33), PHP lint, and `git diff --check` pass. The test harness reports its existing simulated database diagnostics and in-memory session fallback; all assertions passed. No gateway credentials or live orders were accessed.

## 154. Follow-up — scheduled cleanup releases expired unpaid order reservations (2026-12-17)

- The registered `order_timeout_cleanup` job was a stub, and the CLI scheduler and admin Run button both treated it as unsupported. Pending orders reserve inventory at creation, so abandoned orders could hold stock indefinitely.
- Implemented a 24-hour pending/unpaid order scan capped at 100 rows per run. It cancels through the existing audited status transition and stock-release path, which checks for captured payment transactions and preserves orders needing payment reconciliation. Cancelled orders are excluded from future scans and cannot be reused by checkout retries; users must start a fresh checkout. Added the job to both CLI and admin manual execution paths and reports cancelled/skipped counts.
- Added regression checks for registration-to-handler wiring and cancelled-order retry behavior. Validation status: cron schedule suite (20 assertions), API/security suite (232/232), PHP lint for changed PHP files, and `git diff --check` pass. The live scheduler and order database were not run.

## 155. Follow-up — cron status reflects implemented handlers and runner evidence (2026-12-17)

- The admin cron screen showed seeded `success` as “OK” even when a job had never run or had no handler, and its setup text still said no runner existed and only backups were implemented. It now distinguishes “No handler”, “Not run”, “Running”, “Failed”, and a recorded success. The setup message lists the actual handlers and says hosting cron invocation is still required.
- The CLI runner and SystemManager now share one executable-job allowlist. When an unsupported job becomes due, the runner records an error and last-run time rather than leaving a seeded success badge untouched. System health reports that the runner script exists while correctly leaving external scheduler invocation unverified.
- Validation status: cron suite (22 assertions), API/security suite (232/232), PHP lint for changed PHP files, stale-claim search, and `git diff --check` pass. Hosting cron configuration was not changed.

## 156. Follow-up — cron health separates unsupported jobs from handler failures (2026-12-17)

- The system health summary counted every scheduled job with an error status as a failed handler, including due jobs that are explicitly unsupported. It now counts failures only for jobs with an implemented handler and reports active unsupported schedules separately.
- Validation status: cron suite (25 assertions), API/security suite (232/232), PHP lint, and `git diff --check` pass. No live system registry was queried or changed.

## 157. Follow-up — cron handler and audit exceptions do not strand execution locks (2026-12-17)

- A thrown exception from a job handler or audit log could bypass normal status recording and lock release, leaving the job marked as running and blocking future attempts. Handler exceptions now become recorded failures; audit-log exceptions are contained, and the file lock is released in a `finally` block.
- Validation status: cron suite (27 assertions), API/security suite (232/232), PHP lint, and `git diff --check` pass. No scheduled job was run against the live database.

## 158. Follow-up — stale checkout cleanup preserves COD orders (2026-12-17)

- COD orders remain payment-pending until delivery, so the timeout cleanup must not treat them as abandoned prepayment checkouts. The stale-order selection now excludes both `cod` and `cash_on_delivery` payment methods; abandoned prepayment methods remain eligible for the existing 24-hour cancellation flow.
- Added a regression assertion for the payment-method exclusion. Validation status: cron suite (28 assertions), PHP lint for the order manager and test, and `git diff --check` pass. No order data was read or changed.

## 159. Follow-up — checkout rejects unsupported and overlong phone numbers (2026-12-17)

- Checkout previously removed all non-digits and kept the last 10 digits. A non-Indian or overlong input could silently become a different phone number for order updates. Checkout now accepts supported Indian 10-digit, `+91`, `0091`, and domestic `0` prefix formats, validates the Indian mobile prefix, and rejects malformed or extra-length values without truncation.
- Extended phone and checkout regression coverage for valid formats, unsupported country codes, malformed prefixes, and overlong values. Validation status: phone normalization suite (15 assertions), cart/checkout/stock suite (36/36), PHP lint for changed PHP files, and `git diff --check` pass. The checkout test used its in-memory session fallback; no live orders or contact records were accessed.

## 160. Follow-up — tracking and checkout retries compare complete normalized phone numbers (2026-12-17)

- The public order tracking page and checkout idempotency retry matcher both compared only the last 10 digits. This could equate an unsupported country-prefixed number with an Indian mobile number. Both paths now use the strict shared Indian mobile normalizer; tracking checks the canonical value with `hash_equals`, and retries reject invalid stored or submitted values instead of accepting a suffix match.
- Added regression coverage for the tracking boundary and retry matcher. Validation status: customer/RMA tracking suite (8 assertions), cart/checkout/stock suite (37 assertions), API/security suite (232/232), PHP lint for changed files, and `git diff --check` pass. The API harness emitted its existing simulated missing-table/connection diagnostics; assertions passed. No live orders were accessed.

## 161. Follow-up — registration and profile saves use strict Indian mobile validation (2026-12-17)

- Registration previously accepted any 10–15 digit phone and preserved its raw format, while profile edits silently kept the last 10 digits and could report success without saving an invalid phone. Registration and profile updates now use the shared Indian mobile normalizer, store the canonical 10-digit form, and return an explicit validation error for unsupported or overlong values.
- Added tests for invalid registration formats and SQLite profile/registration persistence. Validation status: API/security suite (232/232), PHP lint for changed files, and `git diff --check` pass. The PHPUnit executable is unavailable in this environment, so the added SQLite `AuthTest` cases could not be run here; no live customer records were accessed.

## 162. Follow-up — B2B order access rejects phone suffix collisions (2026-12-17)

- The shared B2B order authorization helper compared the last 10 digits for both logged-in phone fallback and guest tracking. It now normalizes supported Indian mobile formats and uses constant-time equality, rejecting foreign country codes, overlong values, and invalid stored numbers.
- Added direct checks for valid trunk-prefix guest tracking, foreign and overlong guest numbers, and equivalent logged-in phone formats. Validation status: customer/RMA/order-history suite (8 assertions), PHP lint, and `git diff --check` pass. No live order records were read.

## 163. Follow-up — B2B customer lookup and reseller profile save normalize phone inputs (2026-12-17)

- Admin phone selectors in wholesale, retailer, and reseller portal APIs used the last 10 digits directly. They now resolve only supported Indian mobile formats before querying. Reseller profile updates also reject foreign and overlong inputs and pass the canonical number into the shared profile save method.
- Added regression coverage for strict normalization across the B2B portal APIs. Validation status: API/security suite (233/233), PHP lint for changed PHP files, and `git diff --check` pass. Admin lookup queries were not run against live customer records.

## 164. Follow-up — customer lookup and order deduplication verify full normalized phones (2026-12-17)

- Customer lookup and admin-created customer duplicate checks previously relied on the last 10 digits. They now accept only supported Indian mobile formats, normalize stored entries before comparing, and store new admin-created customer phones in canonical 10-digit form. Order retry deduplication and legacy guest-order lookup likewise verify canonical equality after using a suffix query to find candidate rows, so shared suffixes cannot select an unrelated international number.
- Added SQLite checks for customer lookup collisions and foreign-number orders, plus source coverage for retry deduplication. Validation status: customer management suite (78 passed, 0 failed), customer/RMA suite (8 assertions), cart/checkout/stock suite (38/38), API/security suite (233/233), PHP lint, and `git diff --check` pass. The SQLite suite emitted existing missing-address-table diagnostics and a PHP 8.5 `sqliteCreateFunction` deprecation notice; assertions passed. No live customer or order data was read.

## 165. Follow-up — coupon per-user limits compare canonical phone numbers (2026-12-17)

- Coupon usage enforcement previously matched stored phone values by their last 10 digits, which could make an unrelated international number consume an Indian customer's per-user limit. The check now queries suffix candidates, then counts only rows whose stored phone normalizes to the same Indian number; customer ID matching remains authoritative. New redemption ledger rows save valid phone values in canonical 10-digit form.
- Added SQLite regressions proving a foreign suffix collision does not block the buyer, while a prior redemption in an equivalent Indian format does. Validation status: coupon/discount suite (42 passed, 0 failed), PHP lint, and `git diff --check` pass. No live coupon usage data was read or changed.

## 166. Follow-up — phone normalization rejects non-phone text and misplaced plus signs (2026-12-17)

- The shared Indian mobile normalizer previously removed every non-digit, which meant arbitrary text containing a valid-looking 10-digit number could normalize successfully. It now allows only digits, standard phone punctuation, whitespace, and one leading plus sign before applying country-prefix and mobile-prefix rules.
- Added regressions for alphabetic input and a misplaced plus sign. Validation status: phone suite (17 assertions), cart/checkout suite (38/38), customer management suite (78/78), customer/RMA suite (8 assertions), coupon suite (42/42), API/security suite (233/233), PHP lint, and `git diff --check` pass. The SQLite fixture emits its existing PHP deprecation and missing-address diagnostics; assertions pass. No live data was accessed.

## 167. Follow-up — authentication compares exact normalized phone identities across stored formats (2026-12-17)

- Registration duplicate checks, customer phone login, admin phone login, and configured admin-phone bootstrap matching used digit suffixes. They now normalize the submitted identity and each stored candidate before accepting a match. Candidate SQL removes standard stored phone punctuation, so formatted values such as `+91 98765 43210` are still discoverable without trusting a suffix collision.
- Added a standalone SQLite auth regression for registration, customer login, malformed phone identity rejection, and admin login where Indian and foreign accounts share the same suffix. Phone normalization suite (19 assertions), auth phone suite (7 checks), API/security suite (233/233), PHP lint, and `git diff --check` pass. No live account records or credentials were used.

## 168. Follow-up — admin order lookup and shipping/B2B phone displays preserve country identity (2026-12-17)

- The admin order-history selector still chose a customer by the last 10 digits; it now searches normalized candidates and confirms the full Indian mobile value. Retailer, wholesale, and reseller profile fields no longer truncate to a suffix. The shipping tracker displays a canonical `+91` number only when the saved value is a valid Indian mobile; otherwise it shows the saved phone as entered.
- Validation status: API/security suite (233/233), content/marketing suite (124/124), shipping admin suite (107/107), PHP lint for changed pages/APIs/tests, and `git diff --check` pass. No live customer or shipment data was accessed.

## 169. Follow-up — align security and developer API tests with current behavior (2026-12-17)

- The admin security suite still expected two read-only catalogue subcategory pages to call the category mutation API. Updated it to verify that the reorder page explains the schema limitation and that neither page invokes the category API. The developer API suite now generates its POST example from the actual POST-only WhatsApp endpoint instead of the GET-only payments endpoint.
- Developer API action tests now run through a dedicated SQLite fixture with a persisted active super-admin and matching CSRF token. This preserves the production session and authorization guards while testing unavailable queue, webhook retry, API key persistence, and endpoint ping behavior.
- Validation status: all 30 `test_unit_*.php` suites pass; the admin security suite reports 1249 passed and 0 failed; the developer admin suite reports 48 passed and 0 failed; changed PHP files lint cleanly and `git diff --check` passes. This uses isolated local SQLite data only; no live customer, order, or admin records were accessed.

## 170. Follow-up — require inventory audit writes to commit with payment captures (2026-12-17)

- Verified payment reconciliation decremented stock and committed the paid order even if insertion of its `inventory_ledger` movement failed, because the insert error was silently swallowed. Ledger persistence now participates in the same database transaction: a write failure aborts reconciliation and rolls back the stock and paid-status updates.
- Added a SQLite trigger regression that forces an inventory-ledger insert failure and verifies the order stays pending and stock remains unchanged. Validation status: payment admin suite (146 passed, 0 failed), inventory ledger suite (35 passed, 0 failed), checkout/stock safety suite (38 passed, 0 failed), all 30 `test_unit_*.php` suites pass, all 603 PHP files lint cleanly, and `git diff --check` passes. Only isolated local test data was used.

## 171. Follow-up — repair comprehensive admin checkout test fixtures (2026-12-17)

- The broader admin workflow suite had stale order fixtures: its product had an active variant but checkout omitted `variant_id`, and its paid-cancellation assertion tried to cancel an order already marked delivered. Updated the fixture to select the active variant and to test paid cancellation at the allowed pre-shipment stage. The order rules remain unchanged.
- Validation status: comprehensive admin workflow suite (180 passed, 0 failed), admin route/API/responsive static audit (0 missing links, API references, responsive signals, or duplicate sidebar options), changed test PHP lint, and `git diff --check` pass. The workflow ran with a local SQLite fixture and an unreachable localhost DB target; no live database was contacted.

## 172. Follow-up — exercise WhatsApp lead listing with its SQLite-backed admin fixture (2026-12-17)

- The WhatsApp test subprocess establishes a real SQLite connection to satisfy persisted admin-session checks. Its lead-list action therefore queries `customers`, but the fixture previously omitted that table and incorrectly expected demo-mode contacts. Added one synthetic customer row to the isolated subprocess fixture so the API's actual database query path is exercised.
- Validation status: WhatsApp suite (32 passed, 0 failed), B2B authorization/IDOR suite (36 checks passed), harness PHP lint, and `git diff --check` pass. Provider sends remain fail-closed and no real contact or message was used.

## 173. Follow-up — make standalone WhatsApp API tests execute every action (2026-12-17)

- `tests/test_whatsapp_api.php` repeatedly included the API script in one PHP process, but the endpoint exits after its first response. Replaced this ineffective pattern with separate calls through the isolated request harness and assertions for support info, generated links, provider fail-closed behavior, templates, and the synthetic lead-list fixture.
- Validation status: integration admin suite (133 passed, 0 failed), B2B authorization/IDOR suite (36 checks passed), spoofed-session guard passes, WhatsApp CRM suite (32 passed, 0 failed), standalone WhatsApp API suite (6 passed, 0 failed), changed PHP lint, and `git diff --check` pass. WhatsApp sends/pings are not performed against a provider.

## 174. Follow-up — make include and admin page smoke checks report real failures (2026-12-17)

- The include-target checker used a source regex and reported strings inside tests/generated PHP as include statements, while also flagging an optional `file_exists()` fallback. Reworked it to inspect PHP include/require tokens, resolve literal and `__DIR__` paths, skip dynamic expressions it cannot prove, and ignore guarded optional fallbacks. The admin page smoke test now skips the standalone `admin/settings/value_helpers.php` include-only helper instead of misclassifying its intentionally empty output as a page failure.
- Validation status: include scan reports 0 broken targets across 603 PHP files; admin page smoke check passes all 166 pages; both scripts lint cleanly and `git diff --check` passes. Page renders used the local CLI runner with an unreachable local database target.

## 175. Follow-up — run standalone class probes without leaving temporary files (2026-12-17)

- `scripts/check-class-loads.php` wrote generated probe files to the system temporary directory and did not remove them. Replaced those files with isolated `PHP_BINARY -r` subprocess probes, preserving the single-include check while avoiding filesystem artifacts.
- Validation status: all seven core classes (`Database`, `ProductCatalog`, `OrderManager`, `CustomerManager`, `Auth`, `DiscountEngine`, `PricingCalculator`) load independently; script PHP lint and `git diff --check` pass. The local DB environment was pointed at an unreachable localhost target.

## 176. Follow-up — run the repository's full mock-mode comprehensive suite (2026-12-17)

- Ran `scripts/comprehensive-test.php` after confirming it explicitly switches its data layer to mock mode for its business-logic scenarios. It completed all 386 assertions, including order, pricing, payment, shared-file, source-file, and script-file checks.
- Validation status: 386 passed, 0 failed in 9 seconds. DB connection variables were directed to an unreachable localhost target; the suite's own tests then used mock mode. No live service or database was contacted.

## 177. Follow-up — detect PHP warnings during admin page smoke rendering (2026-12-17)

- The admin page runner previously treated any non-empty output as success, even when PHP warnings/notices were rendered into that output. It now captures unsuppressed PHP runtime diagnostics and fails the page check when any are emitted.
- Validation status: all 166 admin pages render with no fatal errors or PHP runtime diagnostics; runner lint and `git diff --check` pass. Pages were invoked locally with database access pointed at an unreachable localhost target.

## 178. Follow-up — local HTTP smoke for public pages and health check (2026-12-17)

- Ran the local PHP development server against the storefront, shop, B2B portals, cart, checkout, admin login, and health endpoint with the database pointed at an unreachable localhost target. Nine routes returned HTTP 200 with non-empty pages; the product detail route returned the designed “product not available” response because this isolated run has no product records. No embedded PHP warnings/notices were found.
- The local server was stopped after the smoke pass. Product detail rendering with an existing saved product remains unverified without a seeded product database; no live database or external provider was contacted.

## 179. Follow-up — require TLS certificate and hostname verification in network smoke tools (2026-12-17)

- The production smoke, uptime, and benchmark scripts disabled cURL certificate verification. They now validate the certificate chain and requested hostname, preventing these diagnostic requests from silently accepting intercepted or invalid HTTPS connections.
- Validation status: TLS regression checks pass for all three scripts (3/3), their PHP syntax checks pass, and `git diff --check` passes. The scripts were not run against production or any external host.

## 180. Follow-up — fail closed on partial or publicly readable database backups (2026-12-17)

- The database backup utility caught table/query failures but could still retain and report a partial dump as successful. It now opens snapshots exclusively, restricts the backup directory/file to owner access, checks every file write plus flush/close, removes incomplete dumps, and exits with failure when any step is incomplete.
- Validation status: backup safety regression suite (5 passed, 0 failed), changed PHP syntax checks, and `git diff --check` pass. The backup script was not executed; no database was read and no backup was created.

## 181. Follow-up — make the deploy-folder builder portable and non-destructive (2026-12-17)

- The legacy folder builder used a hard-coded Windows desktop destination, recursively deleted its previous contents, and copied runtime storage/uploads into the deployment tree. It now writes only to a uniquely named folder under the ignored project `build/` directory, refuses existing paths, excludes environment secrets, runtime storage contents, uploads, database files and symlinks, and retains the upload execution guard in the empty runtime folder.
- Validation status: deploy-folder safety checks (5 passed, 0 failed); a local artifact build produced 729 files, with no `.env`, SQLite/database files, or tests, and included both upload and root access guards. The temporary verification artifact was removed; script lint and `git diff --check` pass. No deployment occurred.

## 182. Follow-up — make the deployment ZIP builder portable and verify the package contents (2026-12-17)

- Replaced the fixed Windows desktop output and pre-build deletion with a unique ZIP path under ignored project `build/deploy-zips/`. The builder now requires ZipArchive, refuses collisions, excludes environment/database files and symlinks, and fails with cleanup if file inclusion or archive finalization fails.
- Validation status: ZIP builder regression suite (5 passed, 0 failed); a local ZIP containing 1282 files (18.53 MB source) was opened and checked for absence of `.env`, tests, and local DB files, and presence of root/upload guards and the runtime log marker. PHP lint and `git diff --check` pass. The package remains local and was not uploaded.

## 183. Follow-up — protect the canonical package-artifact output and runtime state (2026-12-17)

- The canonical artifact builder used minute-resolution names with `ZipArchive::OVERWRITE`, so two builds in the same minute could replace an existing artifact. It now uses a unique name and project-confined `dist` directory, excludes symlinks, SQLite/database files, and cron-lock state, and removes a partial archive if adding files or finalizing fails. Required-file fallback also refuses symlinks.
- Validation status: package-artifact safety checks (5 passed, 0 failed), PHP lint, and `git diff --check` pass. The builder was not run and no additional archive was created.

## 184. Follow-up — full regression pass after deployment-tool hardening (2026-12-17)

- Re-ran the complete standalone unit suite after updating backup, deployment-folder, ZIP, and package-artifact tools. The broader mock-mode comprehensive suite also passed.
- Validation status: all 35 `test_unit_*.php` suites pass, all 608 PHP files lint cleanly, comprehensive suite reports 386 passed and 0 failed, and `git diff --check` passes. Database-dependent checks used mock/SQLite fixtures and no live services were contacted.

## 185. Follow-up — prevent duplicate cron runs and harden log rotation (2026-12-17)

- The cron process lock only prevented overlapping executions; a repeated scheduler invocation in the same matching minute could rerun a job after the first completed. Implemented jobs now atomically claim the scheduled minute in `cron_jobs.last_run_at` under the process lock, and unsupported jobs are recorded at most once in that minute. The log rotation utility now rejects web requests, refuses a symlinked log directory, skips symlink files, and reports metadata/deletion failures.
- Validation status: cron schedule/wiring suite (37 assertions), all 35 `test_unit_*.php` suites, changed PHP syntax checks, and `git diff --check` pass. Scheduler and log rotation were not run against the live database or production logs; no deployment occurred.

## 186. Follow-up — preserve session absolute lifetime across ID rotation (2026-12-17)

- Session startup refreshed `_created` every 30 minutes for session-ID rotation and also used that field to check the 12-hour absolute timeout. That made the absolute lifetime slide forward indefinitely. Added a separate `_absolute_created` timestamp that remains unchanged on ID rotation; legacy sessions initialize it from their existing creation marker. Added regressions for an over-age session whose ID was rotated and for preserving the absolute timestamp during normal rotation.
- Validation status: security/auth suite (21 passed, 0 failed), all standalone unit suites, changed PHP lint, and `git diff --check` pass. Validation uses local session fixtures only; no production sessions or services were accessed.

## 187. Follow-up — isolate file-based rate-limit counters (2026-12-17)

- The fallback rate limiter stored identity-derived counter files directly in the shared system temp directory and opened existing paths with `c+`, which follows symlinks. It now defaults to `storage/rate-limits`, creates/restricts that directory to owner access, rejects a linked directory or non-regular counter file, and verifies the opened inode still matches the named file. Counter clearing uses the same safe open path and no longer creates absent files. Added a symlink regression that proves checks fail closed and a target file remains unchanged after check and clear.
- Validation status: security/auth suite (22 passed, 0 failed), all standalone unit suites, changed PHP lint, and `git diff --check` pass. Tests use isolated temporary directories; no production rate-limit state was accessed.

## 188. Follow-up — restrict database snapshot downloads to super-admins (2026-12-17)

- The dedicated backup download route checked general system export permission, while the backup management endpoint correctly limited database snapshots to super-admins. Because a snapshot contains customer records and password hashes, the download route now applies the same explicit role gate and sends private/no-store and `nosniff` headers.
- Validation status: backup safety checks (7 passed, 0 failed), PHP lint for changed files, and `git diff --check` pass. No backup was created or downloaded; no production database was accessed.

## 189. Follow-up — repair managed snapshot verification and protect archive files (2026-12-17)

- Managed snapshot creation used a `.sql.part` temporary filename, while `verifySnapshot()` only accepts names ending in `.sql`; consequently the creator rejected every otherwise complete dump before it could be archived. The temporary name now stays within the strict snapshot filename format and remains distinct from the final name. Managed snapshots require a non-symlink backup directory, restrict it to owner access, create owner-only files, check close errors, and reject symlinked snapshot inputs. Added a real verifier fixture to the backup safety suite.
- Validation status: backup safety suite (11 passed, 0 failed), PHP lint, and `git diff --check` pass. The suite created and removed one synthetic local SQL fixture; no live database was dumped and no production backup was accessed.

## 190. Follow-up — reject symlinked snapshots in list, verify, restore, and delete paths (2026-12-17)

- Snapshot verification had path checks, but the list/restore/delete methods resolved names separately and could follow a symlink or a redirected backup directory. Centralized resolution now accepts only regular direct children of the non-symlink archive directory; list, verify, restore, and delete all use it. The API path helper also refuses symlinked archive roots and snapshot entries. Added a local fixture asserting verify and delete reject a symlink while preserving its real target.
- Validation status: backup safety suite (12 passed, 0 failed), all standalone unit suites, changed PHP lint, and `git diff --check` pass. The symlink test used and removed synthetic local files; restore was not executed.

## 191. Follow-up — clean up temporary product media archives on every failure path (2026-12-17)

- The media ZIP endpoint removed its temporary file on normal exits, but an exception after allocation could bypass cleanup. Temporary ZIP files are now restricted to owner access, product details must be added successfully, and the exception handler closes any open archive and unlinks the temporary file. Existing size caps, HTTPS-only remote fetch, pinned public IP, TLS validation, and no-redirect behavior remain in place.
- Validation status: API security/header suite (233 passed, 0 failed), all standalone unit suites, changed PHP lint, and `git diff --check` pass. No media ZIP was generated and no external media host was contacted.

## 192. Follow-up — merge partial DB environment settings safely (2026-12-17)

- The application and migration runner only read `.env` when no database-name variable was exported. A deployment providing `DB_DATABASE` or `DB_NAME` externally while keeping the remaining credentials in `.env` therefore skipped those credentials. Both loaders now read `.env` and fill only unset or empty values, preserving host-provided settings (including the string `0`).
- Validation status: all 35 standalone unit suites pass; database suite (51 passed, 0 failed), migration safety suite (9 checks), changed PHP lint, and `git diff --check` pass. No DB connection or migration was attempted.

## 193. Follow-up — stop migration runs on unsupported file formats (2026-12-17)

- The migration scanner listed both `.sql` and `.php`, but the executor silently skipped PHP entries and could still report overall success while later schema work was absent. The runner now records any unsupported migration format as an error and halts the ordered migration pass. A SQLite regression confirms a `.php` migration is not executed and later SQL files do not run after it.
- Validation status: migration safety suite (12 checks), changed PHP lint, and `git diff --check` pass. The regression used only an in-memory SQLite database; no production database or migration was touched.

## 194. Follow-up — fail closed when migration history cannot be read (2026-12-17)

- Migration inventory found two `2026_12_14_000001` prefixes and one older filename without a six-digit sequence. The runner orders and records migrations by full filename, and the two same-prefix migrations are independent; renaming them could make an already-applied filename appear new, so historical names remain unchanged. Separately, the runner previously swallowed migration-ledger creation/read errors and could attempt schema changes with an empty applied list. It now stops before any migration when `_migrations` cannot be prepared or read. Added an in-memory SQLite regression with an incompatible ledger schema and verifies no later SQL ran.
- Validation status: migration safety suite (15 checks), all standalone unit suites, changed PHP lint, and `git diff --check` pass. No production database or migration was touched.

## 195. Follow-up — make payment-fee migration safe after the master schema (2026-12-17)

- The optional master schema already defines `orders.payment_fee`, but the corresponding numbered migration added the column unconditionally. Running the documented master-plus-migrations CLI path on a fresh database would therefore stop at a duplicate column. The migration now checks `information_schema` and executes either the `ALTER TABLE` or a harmless `SELECT 1`, keeping its filename/history stable for installations where it has already been applied.
- Validation status: migration safety suite (16 checks), all standalone unit suites, PHP lint, and `git diff --check` pass. MySQL migration SQL was not executed; no live database was contacted.

## 196. Follow-up — preserve duplicate payment event rows during uniqueness migration (2026-12-17)

- The gateway-event uniqueness migration deleted older `payment_transactions` rows when duplicate provider event IDs existed, removing financial audit evidence. It now preserves all transaction rows, writes each former duplicate event ID into the row's notes, clears only the duplicate event reference, and then adds the unique index. The note write is safe to repeat if a later statement fails before the migration ledger is updated.
- Validation status: payment admin suite (147 passed, 0 failed), all standalone unit suites, changed PHP lint, and `git diff --check` pass. The MySQL migration itself was not executed; no live payment ledger was accessed.

## 197. Follow-up — scope carrier health cleanup to seeded demo metadata (2026-12-17)

- The carrier health migration reset `is_active`, `is_configured`, and connection timestamps for every row in `shipping_carriers`. That could erase later administrator-maintained carrier state. The cleanup now targets only rows matching the exact provider code, endpoint, and SLA metadata inserted by the project seed, and only rows without a pre-existing error. Added a regression assertion for the scope conditions.
- Validation status: shipping admin suite (107 passed, 0 failed), all 35 standalone unit suites, changed PHP lint, and `git diff --check` pass. The migration was not run against MySQL; no live carrier configuration was accessed.

## 198. Follow-up — make duplicate UPI conflict annotation retry-safe (2026-12-17)

- The UPI UTR uniqueness migration marks orders whose UTR is reused across different orders. If execution stopped after that update but before duplicate transaction references were cleared, rerunning the SQL appended the review marker again. Added a `NOT LIKE` guard so the audit annotation is idempotent and extended payment-admin migration coverage.
- Validation status: payment admin suite (147 passed, 0 failed), all 35 standalone unit suites, changed PHP lint, and `git diff --check` pass. The MySQL migration was not run; no payment data was accessed.

## 199. Follow-up — preserve merchant coupon settings and real usage counts (2026-12-17)

- The coupon schema upgrade rewrote several named coupon records with hard-coded titles, channels, limits, and fabricated minimum usage counts. Its `ROYAL10`/`FIRST10` upsert also forced existing codes active and reset their expiry. Removed these data rewrites: metadata backfill now fills missing titles and only missing minimums, while defaults use `INSERT IGNORE` so existing merchant-edited codes remain untouched. Added regression assertions for preservation behavior.
- Validation status: coupon/discount suite (44 passed, 0 failed), all 35 standalone unit suites on the final rerun, PHP lint, and `git diff --check` pass. The API security suite had one transient failure during the first full-suite pass; its isolated rerun passed 233/233, and the subsequent complete rerun passed all 35 suites. No database migration was run and no coupon records were accessed.

## 200. Follow-up — keep coupon counters and redemption ledger atomic (2026-12-17)

- Coupon redemption previously incremented usage counters before inserting its audit row, swallowed insertion errors, and returned success. Order creation also ignored a failed redemption result. The method now locks/validates the coupon, updates the counter and inserts the usage row in one transaction (or in the caller's existing transaction); any failure returns false and rolls back owned work. Order creation now aborts so its enclosing transaction rolls back when redemption persistence fails. Added a forced-insert-failure regression proving the count remains unchanged.
- Validation status: coupon/discount suite (46 passed, 0 failed), order-status suite, payment/admin suite (147 passed, 0 failed), all 35 standalone unit suites, changed PHP lint, and `git diff --check` pass. The forced insert failure ran only against an isolated SQLite fixture; no live order or coupon data was accessed.

## 201. Follow-up — remove seeded admin credentials and fabricated security events (2026-12-17)

- The schema-sync migration created four active admin accounts with one shared hard-coded password hash and inserted active-looking admin sessions. A separate admin-security migration populated login and security-event ledgers with fictional activity, polluting operational audit evidence. Removed those account/session and sample audit inserts; the installer remains the secure account-creation path. `DatabaseSeeder` no longer embeds a default password and creates an initial admin only when a valid email and `INITIAL_ADMIN_PASSWORD` of at least 12 characters are configured. Added source-level regression checks.
- Validation status: migration safety suite (19 checks), admin security suite (1,249 passed, 0 failed), all 35 standalone unit suites, PHP lint, and `git diff --check` pass. SQL migrations were not run against a database; no production accounts or audit data were accessed.

## 202. Follow-up — keep fictional verified reviews out of production migrations (2026-12-17)

- The schema-sync migration inserted twelve fabricated reviews, including records marked `verified_buyer = 1` and `approved`, which could be displayed as real customer feedback. Removed the review data inserts while retaining reviews-table schema updates. Added a migration safety assertion that blocks fixture customer names or review inserts from reappearing in this production migration.
- Validation status: migration safety suite (20 checks), review admin suite (86 passed, 0 failed), all 35 standalone unit suites, and `git diff --check` pass. No SQL migration was run against a database; no review data was accessed or changed.

## 203. Follow-up — stop schema migration from overwriting catalog and inventory (2026-12-17)

- The schema-sync migration reassigned categories/fabric on products with fixed IDs, inserted sample products with starting stock, upserted 31 sample variants while resetting their stock/prices, and attached sample product media. Removed these merchant-data writes. Existing color/size lookup rows now use insert-only initialization so customized values/statuses remain intact.
- Validation status: migration safety suite (21 checks), all 35 standalone unit suites, and `git diff --check` pass. No database migration or inventory operation was run.

## 204. Follow-up — preserve custom banner and SEO settings during schema sync (2026-12-17)

- Marketing backfills unconditionally replaced banner images/CTA URLs and homepage SEO titles on existing rows. Changed those statements to fill only blank fields, made empty-string values count as missing for SEO metadata, and removed sample curated collections that could publish unverified product groupings. Added migration source assertions for preservation behavior.
- Validation status: migration safety suite (22 checks), content/marketing admin suite (124 passed, 0 failed), all 35 standalone unit suites, and `git diff --check` pass. No database migration or content write was run.

## 205. Follow-up — preserve return and partial-refund order enum values (2026-12-17)

- The earlier order schema-sync migration narrowed enums that later/current schemas already allow: `return_initiated` for fulfillment and `partially_refunded` for payment. When a master schema is loaded before ordered migrations, these ALTERs could coerce existing values before later migrations re-add them. Updated the migration to retain the full status values and added a regression assertion.
- Validation status: migration safety suite (23 checks), order-status progression suite, all 35 standalone unit suites, and `git diff --check` pass. No MySQL schema alteration was executed.

## 206. Follow-up — keep webhook and queue ledgers free of fictional runtime events (2026-12-17)

- The developer migration inserted fake “delivered” payment, messaging, shipping webhook events and completed/pending background jobs. These rows could be mistaken for real callback and worker activity in admin diagnostics. Removed the sample webhook and queue inserts; the ledgers now begin empty and are populated only by runtime processing. Added migration safety coverage.
- Validation status: migration safety suite (24 checks), developer admin suite (48 passed, 0 failed), all 35 standalone unit suites, and `git diff --check` pass. No webhook or queue ledger was touched in a database.

## 207. Follow-up — disable unwired feature flags and fictional cron history (2026-12-17)

- The governance migration enabled multiple registry flags despite the app only wiring maintenance mode, and registered unsupported jobs as active with invented success counts. Changed all informational flags to disabled insert-only placeholders; cron seeding now includes only the two implemented handlers, disabled with `idle` status and zero runs. Existing admin flag metadata is preserved with `INSERT IGNORE`.
- Validation status: migration safety suite (26 checks), cron schedule suite (37 assertions), all 35 standalone unit suites, and `git diff --check` pass. No governance settings or cron rows were changed in a database.

## 208. Follow-up — keep integrations unconfigured until credentials and probes exist (2026-12-17)

- The integrations migration seeded provider secrets as masking characters, marked payment/logistics/messaging systems active, and recorded fabricated `200 OK` responses, latencies, and health scores. Replaced those rows with insert-only provider registry metadata that is disabled, unconfigured, and has no connection metrics. New table defaults for integrations, logs, and diagnostics now represent unverified states instead of active/successful results.
- Validation status: integration-admin suite (133 passed, 0 failed), migration-safety suite (27 checks), all 35 standalone unit suites, and `git diff --check` pass. No provider credentials or connection state were accessed.

## 209. Follow-up — keep unconfigured card gateways disabled in test mode (2026-12-17)

- Payment gateway schema defaults previously activated new gateways in live mode. The migration also seeded Razorpay and Cashfree as active despite empty credentials. Changed safe defaults to disabled/test mode and seeded these two gateways disabled in test mode with setup-required descriptions. Existing direct UPI/COD flows retain their explicit defaults.
- Validation status: migration safety suite (28 checks), payment admin suite (147 passed, 0 failed), all 35 standalone unit suites, and `git diff --check` pass. No payment gateway configuration was read or changed in a database.

## 210. Follow-up — align cron activation defaults across schema paths (2026-12-17)

- Although seeded jobs are now disabled, new cron rows still defaulted to active in the migration, `database/schema.sql`, and `SystemManager` runtime table creation. Aligned all three definitions to default `is_active` to false and added a parity assertion.
- Validation status: migration safety suite (29 checks), cron suite (37 assertions), all 35 standalone unit suites, `SystemManager` PHP lint, and `git diff --check` pass. No scheduler or database job state was changed.

## 211. Follow-up — keep the audit ledger limited to real application actions (2026-12-17)

- The audit migration inserted fifteen fabricated administrator events, including successful logins, payment captures, inventory changes, exports, and session revocation. Removed the sample rows and updated the migration description so audit history begins empty and is populated by real application operations. Added regression checks against the sample event identifiers.
- Validation status: migration safety suite (30 checks), audit admin suite (116 passed, 0 failed), all 35 standalone unit suites, and `git diff --check` pass. No audit ledger was accessed or changed in a database.

## 212. Follow-up — prevent notification defaults from claiming provider approval or delivery (2026-12-17)

- The notification migration enabled message templates using fabricated Meta/DLT template IDs, seeded notification providers as operational with masked secrets and invented health latency, and defaulted new logs to `sent`. Templates are now inactive drafts without external approval IDs; provider records are disabled/unconfigured with no credentials or health timestamp; new delivery logs default to `queued` with no sent time. Added migration safety assertions.
- Validation status: notification admin suite (65 passed, 0 failed), migration-safety suite (31 checks), all 35 standalone unit suites, and `git diff --check` pass. No messages were sent and no provider credentials were accessed.

## 213. Follow-up — remove unverified shipping prices and SLA defaults (2026-12-17)

- The shipping migration created active zone rows with fixed rates, free-shipping thresholds, geographic coverage, and delivery SLAs that were not backed by a live carrier quote. Removed those sample zones; shipping tables now default to zero pricing, inactive zones, and “Not configured” SLA. Carrier rows contain disabled names and endpoint references without health claims. The runtime-created zone schema now uses the same safe defaults.
- Validation status: shipping admin suite (107 passed, 0 failed), migration safety suite (33 checks), all 35 standalone unit suites, `api/shipping.php` lint, and `git diff --check` pass. No rate calculation or shipping configuration was run.

## 214. Follow-up — keep unverified marketing content unpublished by default (2026-12-17)

- The marketing migration activated sample homepage sections, collections, product lists, announcements, and share templates, while social-channel rows included unverified accounts. Changed marketing activation and marquee defaults to disabled, removed seeded promotional content and unverified social profiles, and retained only the confirmed official WhatsApp contact. Removed default promotional SEO copy from the content schema migration. Added a forward migration that disables the exact unchanged sample announcement, social, and share records and removes only the exact unchanged seeded SEO rows, preserving admin-edited content. Corrected an outdated migration safety assertion to match the actual blank-field backfills and added coverage for both migrations.
- Validation status: marketing admin suite (124 passed, 0 failed), migration safety suite (36 checks), all 35 standalone unit suites, test PHP lint, and `git diff --check` pass. The forward migration is ready for the normal migration runner; it was not executed against a database.

## 215. Follow-up — remove unsupported storefront trust and delivery promises (2026-12-17)

- Shared and product headers advertised certification, fixed dispatch/delivery windows, guaranteed exchanges with doorstep pickup, and complimentary packaging without corresponding verified policy or carrier support. The footer also claimed Silk Mark certification, insured pan-India delivery, mill-direct rates, and listed generic social homepages as brand channels. Replaced these with product-specific information, account pricing, destination-dependent delivery guidance, support instructions, and retained the confirmed WhatsApp contact. Removed unsupported footer certification badges and generic social links. Added dedicated regression coverage.
- Validation status: storefront claim suite (17 checks), PHP lint for all four changed PHP views and the new test, and `git diff --check` pass. No delivery policy or social account configuration was changed.

## 216. Follow-up — derive B2B dashboard values from saved account and ledger data (2026-12-17)

- Wholesale and retailer portals generated VIP tier names and rebate thresholds from order counts, displayed a fixed ₹2.50 lakh target and velocity estimate, and exported credit limits/orders as wallet transactions. Replaced these with the tier saved on the account (or “Not assigned”), an explicit unconfigured target state, recorded order status/tax values, and wallet CSV rows from the actual wallet transaction ledger. Printable account reports no longer imply a tax invoice, audit, configured GST registration, unverified address, or fixed fiscal period. Analytics date labels now use the current week/month/year instead of stale August 2026 examples. Removed the same unused fabricated tier schedules from all B2B portal scripts.
- Validation status: 37 standalone unit suites, B2B recorded-metrics regression suite, PHP lint, JavaScript syntax checks, and `git diff --check` pass. No live database, payment, or deployment operation was run.

## 217. Follow-up — make B2B analytics date controls filter dashboard data (2026-12-17)

- Wholesale and retailer date presets updated the selected-range label but still calculated KPIs and charts from all account orders. Their custom range was also not retained as the active filter. Added shared-equivalent local date-bound and order-filter behavior to all three B2B portals for today, current week, current month, previous month, April-to-March financial year, and inclusive custom ranges. Dashboard metrics and monthly sales chart now use the filtered records; missing/invalid order dates are excluded, and applying a range redraws the chart. Added Node regression checks across all portals.
- Validation status: 37 standalone PHP unit suites, 21 B2B date-range assertions, 20 B2B metrics assertions, PHP lint, JavaScript syntax checks, and `git diff --check` pass. No live database or deployment operation was run.

## 218. Follow-up — show B2B wallet cash, credit, and ledger separately (2026-12-17)

- Wholesale and retailer wallet cards treated account credit plus wallet cash as one available balance, calculated loyalty coins from order spend, promised a fixed coin-to-cash redemption rate, and showed orders as passbook deductions. Changed the UI to show cash wallet balance and unused credit separately, removed the unsupported rewards balance/redemption promise, and render recent transaction rows from the wallet ledger payload only. Wallet CSV and display both use the actual ledger; unavailable ledger state is distinct from an empty ledger. Existing top-up and withdrawal request flows remain connected to their B2B APIs.
- Validation status: 38 standalone PHP unit suites, 26 B2B wallet display checks, 21 B2B date-range assertions, 20 B2B metrics assertions, PHP lint, JavaScript syntax checks, and `git diff --check` pass. No live database or payout request was run.

## 219. Follow-up — align B2B sales chart series, axis, and tooltip (2026-12-17)

- The B2B date filter redrew analytics, but the chart renderer still read the full order list; wholesale/retailer also kept fixed 400k-to-zero y-axis labels. Updated wholesale, retailer, and reseller chart renderers to use the selected-range records, recalculate five axis labels from the plotted values, and show selected-range order totals or an empty-range message. Initial PHP axis labels now derive from the rendered series scale, and stale cycle-specific tooltip text was removed. Added executable chart assertions for filtered data, scale labels, and empty ranges.
- Validation status: 38 standalone PHP unit suites, 18 sales-chart assertions, 21 date-range assertions, 20 B2B metrics assertions, 26 wallet display assertions, PHP lint, JavaScript syntax checks, and `git diff --check` pass. No live database or deployment operation was run.

## 220. Follow-up — use saved catalogue and review data in the main admin dashboard (2026-12-17)

- Removed the main product table's sample category/brand options and browser-side demo fallbacks. The dashboard now sends the complete normalized product list, builds filters from saved product values, paginates the active filtered rows, and shows recorded prices, brand, HSN, variant count, stock and review data without estimated reseller prices or invented variant/rating defaults. Search tolerates missing optional fields; product counts update after local CRUD responses.
- Replaced fixed review totals, pending counts and 4.9 average with database aggregates. Missing ratings render as “Not rated.” Added regression coverage for complete product data, dynamic review aggregates, safe filtering and removed sample values.
- Validation status: 39 standalone PHP unit suites, 12 catalogue dashboard assertions, PHP lint, JavaScript syntax check, and `git diff --check` pass. No live database or deployment operation was run.

## 221. Follow-up — align dashboard review preview with moderation routes (2026-12-17)

- The dashboard review preview contained the latest 20 records while linking to the full moderation hub, but did not state its row limit. Added an explicit preview description. The rejected moderation route includes both rejected and flagged reviews; dashboard aggregates now include a flagged bucket and its navigation total combines the same two statuses. Missing review status no longer defaults to “Approved.”
- Validation status: catalogue and review dashboard regression assertions, all standalone PHP unit suites, PHP lint, JavaScript syntax check, and `git diff --check` pass. No review was moderated and no live database was accessed.

## 222. Follow-up — remove warehouse assumptions from inventory dashboard (2026-12-17)

- Main admin inventory preview attributed all product stock to Surat, displayed reserved quantity as zero and sellable quantity as total stock, although the inventory model stores only product/variant balances and a movement ledger. Removed the unsupported hub/reserved/sellable columns, documented the 15-row preview and linked to the complete inventory module. Stock status and alert badges now use the inventory module's 25-unit watchlist threshold, including zero-stock items in the alert total. The inventory valuation label now specifies retail-price exposure. Product adjustment actions pass a product ID and preselect that product in the adjustment form.
- Replaced the stock gauge's arbitrary 500-unit denominator with positive-stock SKU count divided by total catalogue SKUs, and renamed Surat depot labels to recorded catalogue stock. Added regression coverage for these claims and routes.
- Validation status: all standalone PHP unit suites, catalogue/inventory assertions, PHP lint, JavaScript syntax check, and `git diff --check` pass. No stock was adjusted, and no live database or deployment operation was run.

## 223. Follow-up — show only saved shipment details in the admin overview (2026-12-17)

- The shipping overview fabricated an AWB for orders without one, defaulted missing couriers to Delhivery, showed a fixed 1.2 kg weight and Surat destination, and labeled a WhatsApp action as tracking. It now labels the list as recent fulfillment orders, states the 20-order preview and lack of live carrier data, displays recorded tracking/carrier/destination/status fields with “Not recorded” for missing shipment details, and links each row to its order record. Cancelled orders are excluded from this overview.
- Added regression coverage for saved-only shipment fields, unavailable live tracking, preview limits, and the order-details action.
- Validation status: all standalone PHP unit suites, catalogue/inventory/shipping assertions, PHP lint, JavaScript syntax check, and `git diff --check` pass. No message was sent and no live carrier or database action was run.

## 224. Follow-up — stop treating orders as payment transactions (2026-12-17)

- When `payment_transactions` returned no rows, the dashboard substituted nearly every order, generated random transaction IDs, and displayed missing customer/gateway/status fields as Direct Customer, Instant UPI, and Captured. Removed that fallback. The panel now reads only saved transaction rows, distinguishes an unavailable ledger from a genuinely empty one, displays recorded gateway/UTR or ledger ID, formats amounts using the saved currency, and states that its table is a latest-20 preview. Its description no longer claims commission payouts or unsupported payment channels.
- Added regression coverage for real ledger source, empty/unavailable states, saved currency, and removed transaction fabrication.
- Validation status: all standalone PHP unit suites, dashboard regression assertions, PHP lint, JavaScript syntax check, and `git diff --check` pass. No payment or database operation was initiated.

## 225. Follow-up — clarify marketing features available from the admin overview (2026-12-17)

- The dashboard described flash-sale execution and WhatsApp promo distribution even though campaign dispatch and attribution are unavailable. Renamed the section to Marketing, Coupons & Banners and limited its description to saved coupon codes and homepage banner content while explicitly identifying unavailable campaign functions. The existing coupon and banner links point to their dedicated modules.
- Added regression assertions for these claims and destination routes.
- Validation status: all standalone PHP unit suites, dashboard regression assertions, PHP lint, JavaScript syntax check, and `git diff --check` pass. No campaign, coupon, or banner was created or sent.

## 226. Follow-up — remove static publication claims from the CMS overview (2026-12-17)

- CMS overview rows used fixed timestamps, “Live” states, and a stale About route. Replaced them with accurate links to the homepage, About, and contact editors; the overview now states that publication state and modified timestamps must be checked in those modules.
- Added regression assertions for all editor destinations and absence of sample status/date claims.
- Validation status: all standalone PHP unit suites, dashboard regression assertions, PHP lint, JavaScript syntax check, and `git diff --check` pass. No CMS content was edited or published.

## 227. Follow-up — derive Media Library content and metrics from local assets (2026-12-17)

- Admin media overview showed 480 sample photos and repeated four hard-coded thumbnails while claiming WebP compression and CDN delivery. Replaced this with links to the actual Media Library and upload page and explicitly stated that delivery optimization is not measured. The Media Library now recursively scans supported image/video files under `assets/images`, derives file count, storage, image/video counts and format distribution, marks CDN status unverified, renders each asset once, and uses a file-type tile for video previews.
- Added regression coverage for real directory scanning, removed fixed assets and CDN claims, and duplicate-render prevention.
- Validation status: all standalone PHP unit suites, dashboard/media assertions, PHP lint, JavaScript syntax check, and `git diff --check` pass. No media was uploaded, deleted, or modified.

## 228. Follow-up — clarify the dashboard Notifications overview (2026-12-17)

- The dashboard Notifications panel implied that automated WhatsApp, email, and system triggers could be configured there, although the panel loads no trigger or delivery records. Updated its description to point to saved templates, provider configuration, and recorded logs; the empty state now explains the scope and links directly to both the template editor and Notifications hub.
- Added regression assertions for the disclosure, destinations, and removal of unsupported live-dispatch claims.
- Validation status: all standalone PHP unit suites, dashboard regression assertions, PHP lint, JavaScript syntax check, and `git diff --check` pass. No notification was sent and no provider configuration was changed.

## 229. Follow-up — remove sample staff and login claims from the dashboard (2026-12-17)

- The Admin Users dashboard displayed two hard-coded staff identities, roles, active statuses, and login times. These values were not read from the account or session stores. Replaced the sample rows with an explicit note that this overview does not query staff or login activity and links to the live roster and permission-role pages.
- Added regression assertions for the disclosure, module destinations, and absence of the sample names/timestamps.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (52 assertions), admin security suite (1,249 checks), PHP lint, and `git diff --check` pass. No staff account or role data was changed.

## 230. Follow-up — align the System Health dashboard with measured data (2026-12-17)

- The system overview claimed response-time monitoring and MySQL/InnoDB status without showing a measured health result or confirming the database engine. A failed size metadata query also left a “Live DB” placeholder. Reworded the overview to describe its actual PHP/catalog snapshot, show `N/A` when database size is unknown, and remove the unverified engine/status label. The backup action now reflects the connected-database and Super Admin requirements enforced by its API.
- Added regression checks for the scope disclosure, unknown-size behavior, backup authorization gate, system-tool links, and removed unsupported claims.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (57 assertions), admin security suite, PHP lint, JavaScript syntax check, and `git diff --check` pass. No backup was generated and no system settings were changed.

## 231. Follow-up — remove unverified security and backup guarantees from Store Settings (2026-12-17)

- The Store Settings panel claimed “256-bit Encrypted” and “Hourly Automated Cloud Sync” without verifying TLS configuration or scheduled backup execution. Reworded it to disclose what the panel does not verify and linked to the integrations and backup modules; the heading and description now distinguish store profile editing from provider setup.
- Added dashboard regression checks for the disclosure, actual destinations, and absence of unsupported guarantees.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (61 assertions), PHP lint, and `git diff --check` pass. No credentials, integration records, or backup files were changed.

## 232. Follow-up — clarify the Pricing dashboard scope and exports (2026-12-17)

- Renamed the overview to avoid implying it displays a live tier schedule. Kept the wholesale/retail summary tied to saved product-price pairs, clarified that the dashboard does not load tier rules or tax-slab configuration, and added a direct Pricing Suite link. The export button now says “Export Catalog CSV” because it downloads the product catalog endpoint rather than exporting the dashboard table.
- Added regression assertions for database-derived price summary, scope disclosures, module links, and catalog-export destination.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (66 assertions), PHP lint, JavaScript syntax check, and `git diff --check` pass. No product prices, coupons, or tax settings were changed.

## 233. Follow-up — scope review claims and guard invalid review dates (2026-12-17)

- The Reviews dashboard subtitle claimed photo-review pinning without showing that capability in the dashboard. Reworded it to describe saved feedback and moderation/reply links, and clarified that verified-buyer labels are saved flags rather than independent verification. Invalid non-empty review timestamps could format as the Unix epoch; invalid and missing values now display “Not recorded.”
- Added regression assertions for the scope, preview limit, saved-row ordering, and invalid timestamp handling.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (70 assertions), PHP lint, and `git diff --check` pass. No reviews were created, moderated, or replied to.

## 234. Follow-up — distinguish unavailable inventory from an empty catalog (2026-12-17)

- The Inventory dashboard rendered a zero-unit badge and an empty-catalog message when its database connection was unavailable. It also left stock-in and export actions enabled in that state. The total now displays “Unavailable,” the table gives an unavailable-data state, and those write/export actions are disabled; the genuine empty-catalog message remains for a connected database with no products.
- Added regression checks for unavailable versus empty inventory and disabled actions. The 25-unit low-stock threshold and saved per-product adjustment links remain aligned with the inventory module.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (73 assertions), inventory ledger suite (35 checks), PHP lint, and `git diff --check` pass. No stock was changed or exported.

## 235. Follow-up — distinguish unavailable shipment data from an empty queue (2026-12-17)

- The Shipping dashboard showed “No recent fulfillment orders found” when no database connection was available. Added an explicit unavailable-data row before the genuine empty-result state, whose message now makes clear it reflects a connected database search.
- Added regression coverage for the unavailable-versus-empty distinction. Saved tracking fields, carrier caveats, and the 20-order preview remain as previously audited.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (74 assertions), shipping suite (107 checks), PHP lint, and `git diff --check` pass. No shipment records or tracking data were changed.

## 236. Follow-up — align payment overview actions and wording with its table (2026-12-17)

- The payment overview description could be read as if order payment state was shown beside the ledger rows, but it was not. Clarified that order status is reviewed in Orders, and disabled ledger export when the dashboard could not read the source payment ledger.
- Added regression coverage for the separated payment-state scope and the unavailable-ledger export gate.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (76 assertions), payment suite (147 checks), PHP lint, and `git diff --check` pass. No transaction or payment data was changed or exported.

## 237. Follow-up — align Marketing dashboard labels with coupon records (2026-12-17)

- The Marketing panel labeled its coupon-manager destination “All Campaigns” and showed an “Applicable Category” column that is not part of the dedicated coupon table. Renamed the destination “Coupon Overview” and aligned the placeholder columns with coupon records by showing redemptions and an action column.
- Added regression assertions for the route label and coupon-table fields. Campaign dispatch and attribution remain explicitly unavailable.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (78 assertions), marketing admin suite (124 checks), PHP lint, and `git diff --check` pass. No coupon, banner, or campaign record was changed or dispatched.

## 238. Follow-up — stop the CMS listing page from seeding and publishing content (2026-12-17)

- Opening `/admin/cms/` inserted five hard-coded policy pages into an empty CMS table and used the same seeded records as a fallback when the database could not be read. The page now reads saved rows only, distinguishes unavailable/demo/query-error from a connected empty table, derives counts and latest update from saved status/timestamps, and no longer offers “Publish All Changes” from the overview. Unsupported SEO, indexing, banner, and compliance KPIs were removed.
- Added regression assertions for read-only page load, saved-record metrics, honest empty/unavailable states, and removal of unscoped bulk publishing.
- Validation status: all 39 standalone PHP unit suites, dashboard regression (84 assertions), CMS/content admin suite (124 checks), PHP lint, and `git diff --check` pass. No CMS record was inserted, edited, or published.

## 239. Follow-up — align the Orders dashboard with saved order records (2026-12-17)

- The dashboard preview no longer supplies fake dates, customer names, channels, payment methods, tracking numbers, totals, or line items when those values are missing. It marks database read failures separately from an empty result, shows the 10-order preview limit, uses the saved channel and order-status values in filters, and links each row to its saved order record for item and invoice details. Export is disabled while the database is unavailable.
- Removed the dashboard's fabricated GST invoice modal and automatic-WhatsApp wording. The WhatsApp action now prepares a draft from recorded order data for staff review and is disabled when the saved phone is missing.
- Added regression checks covering saved-row mapping, status/channel filters, unavailable and empty states, disabled export, and order actions. Validation: all 39 standalone PHP unit suites pass; dashboard regression (91 assertions), PHP lint, JavaScript syntax check, and `git diff --check` pass. No order, customer, payment, or shipment record was changed, exported, or messaged.

## 240. Follow-up — describe WhatsApp CRM records and delivery accurately (2026-12-17)

- The dashboard called ordinary customer accounts “WhatsApp Inquiries,” showed their account creation date as inquiry time, treated a pending account as “Pending KYC,” prefixed every saved phone with `+91`, and counted only its eight-row preview as the full contact total. It now labels this section as saved contacts, previews the eight newest phone-bearing customer accounts, shows the total when customer reads succeed, reports query failures separately from an empty list, and uses saved account status and guarded creation dates. The WhatsApp draft action displays the saved number as stored.
- Clarified that a contact row prepares a reviewable direct-message draft and does not represent inbound WhatsApp history. Renamed the broadcast state and composer as unavailable/sample-only; the send control stays disabled because provider dispatch is not configured, and its client status no longer says the campaign is being queued prematurely.
- Added regression coverage for newest-contact ordering, contact count/read state, account fields, honest empty/unavailable states, draft actions, and disabled broadcast. Validation: all 39 standalone PHP unit suites, dashboard regression (98 assertions), PHP lint, JavaScript syntax check, and `git diff --check` pass. No contacts were modified and no WhatsApp messages were sent.

## 241. Follow-up — align the Partners dashboard with trade account and KYC records (2026-12-17)

- The B2B table included retail customers, previewed the oldest customer rows, inferred “Verified” from account activity, substituted default tier/GST labels, and claimed commission management not present in the panel. It now shows up to 25 newest saved wholesale, reseller, and retailer accounts, reports the total and customer-read availability, uses the saved KYC status, marks missing tier/GST values as not recorded, and labels the saved order/spend fields accurately. Search is explicitly limited to this preview, with links to the full customer CRM and review queue.
- The old “Approve KYC” action only attempted to activate an account, used a write call without the shared CSRF helper, and did not submit a KYC decision. Removed that mutation; pending KYC now links to the dedicated document-review queue, while each row opens its saved customer record.
- Added regression checks for account type filtering, newest-row limits, genuine KYC status, empty/unavailable states, preview wording, and safe review routes. Validation: all 39 standalone PHP unit suites, dashboard regression (105 assertions), PHP lint, JavaScript syntax check, and `git diff --check` pass. No customer or KYC record was changed.

## 242. Follow-up — make the dashboard Customer CRM preview honest and searchable (2026-12-17)

- The dashboard called a 15-row slice a complete B2C directory, but its source included all account types and `CustomerManager::getAll()` returned rows in ascending ID order. It now previews the 15 newest saved customer accounts, reports the full saved count, and links to the actual full CRM and customer form. Search text and no-match feedback state that search covers the preview only.
- Database read errors no longer appear as zero customers; connected empty, unavailable, and no-search-match states are distinct. Missing locations show “Location not recorded” instead of an assumed Surat address. Saved order/spend fields are labeled accurately, each row opens its saved customer record, and WhatsApp draft buttons require a saved phone number.
- Added regression checks for newest-row ordering, the preview limit/count, read states, search feedback, missing fields, and action routes. Validation: all 39 standalone PHP unit suites, dashboard regression (111 assertions), admin security suite (1,249 checks), PHP lint, JavaScript syntax check, and `git diff --check` pass. No customer data was changed or messaged.

## 243. Follow-up — replace fabricated dashboard GST figures with recorded order metrics (2026-12-17)

- The Sales & GST panel showed fixed turnover, GST, IGST, CGST/SGST, and HSN/quantity figures that were not sourced from order rows; the displayed HSN tax rows also did not reconcile with the headline totals. Its “Tax Audit CSV” action exported the generic orders file instead of tax records.
- The panel now queries month-to-date non-cancelled orders, shows recorded order count/value and the sum of saved GST amounts, and discloses how many orders have missing GST amounts. Query failures render N/A. It links to the dedicated sales and recorded-order GST reports, removes unsupported HSN and IGST/CGST/SGST claims, and no longer mislabels an order export as a tax audit.
- Added regression checks for the SQL sources, MTD period, missing tax coverage, unavailable state, report links, and removed sample numbers/export. Validation: all 39 standalone PHP unit suites, dashboard regression (118 assertions), PHP lint, JavaScript syntax check, and `git diff --check` pass. No order or tax record was changed or exported.

## 244. Follow-up — remove unverified fallback identity and dispatch details (2026-12-17)

- The Store Profile dashboard form could not be saved: it posted directly to the settings endpoint without the shared CSRF helper, while the endpoint validates CSRF and restricts writes to Admin/Super Admin. It now uses `dtAdminFetch`, checks database read state and role before enabling edits, labels the address as company information, and links to the full company/general settings pages and shipping integrations.
- The settings API mock response and dedicated company, general, and shipping pages supplied plausible but unconfirmed legal name/GSTIN/address, support email, warehouse location, and courier defaults. Those fields now remain blank until saved; prompts identify the missing information. Existing saved values and the confirmed support WhatsApp remain available.
- Added dashboard and settings regression assertions for CSRF use, role/read gating, module links, and blank unverified defaults. Validation: all 39 standalone PHP unit suites pass (including 1,249 admin security checks); dashboard regression (124 assertions), settings schema/CSRF suite (18 checks), PHP lint, and `git diff --check` pass. No saved settings were changed and nothing was deployed.

## 245. Follow-up — secure settings API reads, writes, and CMS saves (2026-12-17)

- Contact and About CMS save calls omitted the CSRF helper, so the settings API rejected their POST requests. Both now use `dtAdminFetch`.
- The generic settings API accepted arbitrary setting keys and returned every key/value in the table. A caller with the settings permission could therefore read or overwrite unrelated operational controls. Reads and writes now use an explicit list of fields backed by store/company/shipping/CMS editors; unknown single-key reads return 404, list responses omit other database keys, invalid/non-scalar or oversized writes are rejected, and multi-field updates commit or roll back together.
- Added regression assertions for the Contact/About token helper, the settings-key allowlist and filtering, and transaction boundaries. Validation: all 39 standalone PHP unit suites pass, including 1,251 admin security checks and 20 settings schema/CSRF checks; PHP lint and `git diff --check` pass. No store settings were modified and nothing was deployed.

## 246. Follow-up — remove unsourced company claims from the About page (2026-12-17)

- The public About page and its editor carried fixed claims about loom capacity, establishment year, monthly output, served pincodes, GSTIN verification, manufacturing guarantees, products, trade terms, and dispatch times. The editor always said “Published Live” and populated the form with those values even without saved content.
- Replaced the public page body with saved About content plus a neutral empty state; optional business facts render only when saved. Removed fabricated factory/GST claims and mill-visit copy. The editor now loads saved values only, identifies unavailable storage versus missing content, disables writes when storage cannot be read, and reports persistence without claiming publication status.
- Added storefront and CMS regression checks for the saved-content behavior and removed claims. Validation: all 39 standalone PHP unit suites pass; content/marketing suite (127 checks), storefront claims suite (19 checks), PHP lint, and `git diff --check` pass. No CMS content was edited and nothing was deployed.

## 247. Follow-up — show only recorded contact details (2026-12-17)

- The Contact editor prefilled a made-up showroom address, support and wholesale emails, business hours, and GSTIN; it also claimed database persistence without checking storage availability. It now leaves unconfirmed fields blank, reads only persistent settings, and disables editing when the database read is unavailable.
- The public Contact page used a fixed Surat map search and cargo-terminal name, presented factory/dispatch roles and instant response as established facts, and routed wholesale calls through the general number. Replaced those with saved address/email/hours, the confirmed general WhatsApp channel, and a clear message-draft flow. The page explains that a visitor must review and send the WhatsApp message; it does not claim a website submission or instant response.
- Added regression coverage for blank contact defaults, storage gating, saved-only address/map destinations, and WhatsApp draft wording. Validation: all 39 standalone PHP unit suites pass; content/marketing suite (129 checks), storefront claims suite (21 checks), PHP lint, and `git diff --check` pass. No contact details were changed and nothing was deployed.

## 248. Follow-up — connect saved shipping rates to checkout (2026-12-17)

- The Shipping Settings page saved a free-shipping threshold and separate retail/trade rates, but checkout read only `config/shipping.php`; saving those fields therefore had no effect. `CartManager` now applies saved threshold/rates to customer, wholesale, and retailer totals, falls back to `config/shipping.php` when values are absent/invalid, and preserves explicit zero values. The settings page now explains that these fields affect checkout while carrier rates remain disconnected; mock defaults no longer pose sample rates as saved values.
- The public Shipping page promised specific dispatch/delivery windows, supported carrier networks, nationwide coverage, live tracking, and 100% insurance/refund outcomes, while the carrier API explicitly reports no live connector and saved-order-only tracking. Replaced the unsupported promises with accurate checkout charge, status, and tracking information.
- Added a seven-check SQLite shipping-configuration test and storefront assertions for unavailable carrier estimates and removed claims. Validation: all 40 standalone PHP unit suites pass; shipping settings (21 checks), storefront claims (22 checks), PHP lint, and `git diff --check` pass. No checkout configuration records or order values were changed.

## 249. Follow-up — make settings editors read-only when storage is unavailable (2026-12-17)

- The shared Company, General, and Shipping settings pages could show active fields or a Save control while the settings database was unreachable; Company and Shipping also lacked an unavailable-storage banner. The shared editor now requires both a Super Admin role and a confirmed persistent settings read, disables input controls otherwise, reports storage read-only state, and prevents the save handler from posting. Company and Shipping now show the database-unavailable message alongside General.
- Added regression coverage for role/storage gating and the page banners. Validation: all 40 standalone PHP unit suites pass, including 22 settings schema/CSRF checks; PHP lint and `git diff --check` pass. No settings values were edited.

## 250. Follow-up — align Terms and Privacy pages with implemented behavior (2026-12-17)

- Terms contained unverified MOQs, 50% advances, Net-15/30 credit, a 48-hour evidence deadline, automatic replacement/store-credit promises, an association affiliation, and a Surat-exclusive jurisdiction clause. Replaced those with the actual account pricing, checkout, payment, shipping, and reviewed-return-request flow; retained `/terms.php#terms-4`, which the account return UI links to. The August 2026 effective date was removed.
- Privacy advertised TLS 1.3/256-bit encryption, daily backups, no third-party data sharing, restricted staff access, and automatic WhatsApp/SMS alerts without evidence. Replaced those with the categories and uses found in the application, current external-service and WhatsApp draft behavior, application-side protections, and a clear statement that no fixed retention period is published. The stale August 2026 date and invented grievance desk were removed.
- Reviewed the official [Digital Personal Data Protection Rules, 2025](https://www.meity.gov.in/static/uploads/2025/11/53450e6e5dc0bfa85ebd78686cadad39.pdf) and [Consumer Protection (E-Commerce) Rules, 2020](https://consumeraffairs.nic.in/sites/default/files/E%20commerce%20rules.pdf); the pages make no blanket legal-compliance claim.
- Added regression checks for the existing return anchor, removed trade/security promises, data categories, and stale dates. Validation: all 40 standalone PHP unit suites pass; storefront policy checks (25 assertions), PHP lint, and `git diff --check` pass. No account or order data was changed.

## 251. Follow-up — make the Settings hub read-only and scope its data (2026-12-17)

- The legacy Settings hub duplicated profile editing with direct SQL writes, while the dashboard and dedicated General/Company/Shipping editors already have their own save paths. Its old GSTIN/address fields were required even when unknown, and it prefetched every key/value in the settings table despite displaying only a few profile values.
- Removed the duplicate write form and routed edits to the dedicated modules. The hub now reads only the store title, legacy site name, GSTIN, WhatsApp number, and support phone it displays; it leaves missing values as “Not recorded” and distinguishes unavailable storage.
- Added regression checks for read-only overview behavior, the scoped query, dedicated editor links, and the absence of unverified contact or dispatch defaults. Validation: all 40 standalone PHP unit suites pass; settings schema/CSRF suite (21 checks), dashboard regression (124 assertions), admin comprehensive suite (180 assertions), PHP lint, and `git diff --check` pass. No saved settings were changed and nothing was deployed.

## 252. Follow-up — protect payment data and connect payment settings to checkout (2026-12-17)

- The checkout QR image URL sent the complete UPI payment URI, including the order reference and amount, to a third-party QR service. Replaced it with local generation using vendored `qrcode-generator` 2.0.4 and its included MIT license ([upstream project](https://github.com/kazuhikoarase/qrcode-generator)). The order-specific QR stays on the device; the UPI QR and app-handoff options now follow their saved flags.
- The WhatsApp order draft used a hard-coded phone, VPA, and payee name while the admin page exposed saved values and a welcome note. Checkout now uses those saved values, includes the UPI link only when both relevant methods are active, and constructs the payment URI with encoded parameters. Checkout recommendation labels and initial selection now follow saved gateway recommendation state; an unverified “0% fee” label was removed.
- Payment settings were shown as editable to roles the save API rejects, and an empty but reachable gateway table was misreported as unavailable. The page now uses matching Integrations permissions, disables editing on storage errors or insufficient access, and explains that a reachable empty table can be initialized by saving a gateway. Removed the no-op COD OTP and optional UTR toggles; the page states the current flow’s actual requirements.
- Added regression coverage for local QR generation, runtime config use, recommendation behavior, role/storage gating, and the empty-table state. Validation: all 40 standalone PHP unit suites pass; payment suite (154 checks), admin security suite (1,252 checks), admin comprehensive suite (180 checks), PHP lint, `node --check`, local QR generation, and `git diff --check` pass. No payment settings or transactions were changed and nothing was deployed.

## 253. Follow-up — unify Integrations storage and fail closed on unreadable records (2026-12-17)

- The seven Integrations admin pages built their own PDO connection by requiring `config/database.php` as though it defined a connection. That file returns a configuration array, so the pages could silently use sample data while the API used the shared `Database` connection. All seven pages now use the same shared connection; integration reads distinguish demo data, a readable empty table, and a failed query. The API returns a storage error for unreadable list/stat data instead of reporting a successful empty result.
- Demo, missing-migration, and empty-category states are now explicit. Configuration toggles and credential editors are read-only unless integration rows can be read from persistent storage. Provider Ping controls are disabled because no provider connector exists; the diagnostic page continues to report that probes are unavailable and no network request was attempted.
- Config writes now verify the stored record/config is readable before updating, reject malformed keys, nested values, and oversized JSON, and preserve masked secrets. An idempotent toggle is reported as successful only after a read confirms the stored row already matches the requested state.
- Added regression coverage for shared DB bootstraps, demo/empty/query-error states, idempotent toggles, safe masked-secret updates, and fail-closed config writes. Validation: all 40 standalone PHP unit suites pass; Integrations suite (150 checks), API security suite (233/233), PHP lint for changed PHP files, Node syntax check, and `git diff --check` pass. No integration credentials or provider requests were sent; no database settings were changed or deployed.

## 254. Follow-up — make Notifications controls and persisted records accurate (2026-12-17)

- Provider configuration masking now recursively redacts nested and differently named credentials. The configuration view safely formats nested values instead of assuming every value is text.
- Email, SMS, and failed-message pages no longer claim an unverified provider, fabricated receipt, audit result, delivery route, or fallback cluster. Live retries are disabled when provider dispatch is unavailable; demo retries are labeled as sample-data changes. Missing provider references are shown as missing.
- Template writes now enforce the database channel enum and field limits, validate variable lists and optional IDs, and reject malformed values before persistence. The editor now exposes the stored `in_app` channel and matches its key/title/content/subject/ID limits.
- Template deletion reports success only when a row was deleted. In-app notification deletion rejects invalid IDs and reports 404 when the record does not exist.
- Added regression checks for nested secret redaction, unsupported template values, stored channel coverage, demo-only retry controls, absent provider receipts, and actual delete outcomes. Validation: all 40 standalone PHP unit suites pass; Notifications suite (77 checks), API security suite (233/233), PHP lint for changed PHP files, and `git diff --check` pass. No provider requests or live database changes were made, and nothing was deployed.

## 255. Follow-up — distinguish Shipping address-sheet read failures from empty orders (2026-12-17)

- The internal shipment address-sheet page silently caught failed order queries and presented them as “No saved orders,” making database failures indistinguishable from a genuinely empty order table. It now distinguishes demo, unavailable storage, query failure, empty results, and an order selector that does not match the latest 50 rows. The print control stays disabled unless an order is selected.
- The page now bounds the order selector input and labels the 50-row scope. Its fallback order number safely handles a missing stored number.
- Added regression checks for each read state and selector boundary. Validation: Shipping suite (109 checks), PHP lint for the changed Shipping files, and `git diff --check` pass. No live order data was changed or printed; nothing was deployed.

## 256. Follow-up — protect Inventory movement direction and ledger read state (2026-12-17)

- Stock adjustment APIs accepted an inward movement with a negative quantity or an outward movement with a positive quantity. Both the API and the core stock manager now reject mismatched direction/type combinations before changing stock or writing the ledger.
- Inventory ledger list/count readers previously converted query failures to empty arrays/zero counts without exposing that state. They now retain read status; the admin page distinguishes a true empty filter result from a query failure or a count/list mismatch.
- Inventory ledger pagination now bounds incoming page values and clamps requests to the last available page, avoiding oversized offsets and misleading blank pages.
- Added regression checks for invalid movement directions, populated reads versus query failures, and bounded/clamped page behavior. Validation: Inventory suite (38 checks), API security suite (233/233), PHP lint for changed files, and `git diff --check` pass. No live stock or ledger data was changed; nothing was deployed.

## 257. Follow-up — prevent Order status false success when storage is offline (2026-12-17)

- `OrderManager::updateStatus()` returned `true` when no persistent database was connected, even though it had not changed an order. Since bulk status updates delegate to this method, they could also report a successful update in demo/offline mode.
- The domain method now fails closed. Single and bulk status API actions return HTTP 503 with explicit “no status changed” messaging when persistent order storage is unavailable.
- Added regression coverage for offline single/bulk updates and their API response contract. Validation: Order status suite passed; API security suite passed (233/233); PHP lint and `git diff --check` passed. No order records were changed and no live database was contacted.

## 258. Follow-up — clarify saved RMA pickup references and refund limits (2026-12-17)

- The RMA workflow collected courier/AWB fields and used “schedule pickup”/“Pickup Scheduled” wording even though the endpoint only stores those references and does not contact a carrier. Admin forms, status labels, API success/audit notes, and customer order history now say that the details are recorded and carrier booking/tracking happen externally.
- The RMA page and its README now state that this module does not book pickups, issue refunds, or dispatch replacements. The refund action remains disabled until a verified server-side payout integration exists; refund settlement messaging still requires a matching ledger record.
- Added regression coverage for customer-facing tracking copy, API messages, the disabled refund action, and module capability claims. Validation: customer RMA suite (10 assertions), Order status suite, API security suite (233/233), PHP lint, JavaScript syntax checks, and `git diff --check` pass. No return, payment, courier, or customer records were changed; nothing was deployed.

## 259. Follow-up — unify admin account mutations and enforce schema limits (2026-12-17)

- The compatibility `api/users.php` route wrote account updates, password hashes, and deletions directly, bypassing `AdminSecurityManager` session revocation and audit behavior. It now delegates create, update, reset, status, and delete actions through the shared manager, keeps CSRF and Super Admin checks, and returns an unavailable response when roster reads fail. Explicit status updates are idempotent and still revoke active sessions on deactivation.
- Admin account names/emails/phones now enforce the `users` schema limits (150/150/20 characters), reject non-text values, and validate email on create and update. New/reset bcrypt passwords are bounded to 8–72 bytes so two values cannot silently hash to the same 72-byte prefix. Both admin account forms communicate and constrain those limits.
- The Security Hub and duplicate staff-roster page now distinguish actual account counts from demo counts and unavailable storage instead of showing a misleading zero/live count.
- Added regression checks for field limits, multibyte names, bcrypt bounds, compatibility-route delegation, and explicit status/session behavior. Validation: Admin Security suite (1,261 passed), session revocation suite (31 assertions), API security suite (233/233), PHP lint, and `git diff --check` pass. Tests used isolated local fixtures; no live user accounts were changed and nothing was deployed.

## 260. Follow-up — prevent Super Admin self-lockout from the Security Hub (2026-12-17)

- The main Security Hub exposed a status toggle for the signed-in Super Admin, and the canonical API allowed that account to deactivate itself when another Super Admin existed. Account editing also allowed a Super Admin to demote its own account. Both cases could invalidate the current session and remove its access unexpectedly.
- The canonical API now rejects self-status changes and self-demotion with HTTP 409, validates account IDs and role/password input types before invoking the manager, and honors legacy session identity keys for self checks. The compatibility API also blocks self-demotion. Both account pages hide the signed-in account's status toggle, lock its role selector, and explain the restriction.
- Added API regression checks for both self-lockout attempts. Validation: Admin Security suite (1,263 passed), session revocation suite (31 assertions), API Security suite (235/235), PHP lint, JavaScript syntax check, and `git diff --check` pass. Tests used isolated sessions/SQLite fixtures; no live account was changed.

## 261. Follow-up — protect session tokens and align session status with timeouts (2026-12-17)

- Session revocation audit events previously stored the raw PHP session token in both the event description and JSON metadata. New revocation events now store a SHA-256 fingerprint only. The session list and API payload omit raw tokens, and the UI revokes a saved session by its database row ID.
- The session page claimed a 24-hour idle timeout, while shared configuration enforces 2 hours idle and 12 hours absolute. The page now matches that policy, and loading the saved session list marks rows idle for over 2 hours as expired. The global revoke operation first expires stale rows so its count describes current active records.
- The revoke endpoint now validates legacy token inputs and accepts bounded saved-record IDs; missing or malformed records no longer reach the database as accidental string casts.
- Added checks for token-free audit events/data, stale-row expiry, row-ID revocation, and malformed API references. Validation: Admin Security suite (1,265 passed), session revocation suite (35 assertions), API Security suite (236/236), PHP lint, JavaScript syntax check, and `git diff --check` pass. Tests used isolated SQLite/session fixtures; no live sessions were changed.

## 262. Follow-up — make role counts and permission-matrix saves truthful (2026-12-17)

- The Roles and Permissions screens displayed zero-like account counts even when counts came from demo data or the database read had failed. They now show role counts only when the role roster query confirms live database data; otherwise the count is explicitly unavailable.
- Role card copy now identifies the displayed scope as the default template and explains that custom saved grants control other roles. Replaced the prior claims about owner credentials and universal separation-of-duties guarantees with the behavior enforced by the permission manager and admin security API.
- Permission-matrix saves now bound JSON input size/depth and module/action entry counts, require an object, reject omitted matrices, validate role slugs, keep Super Admin immutable with HTTP 409, and return HTTP 400 for malformed/unsupported grants. Explicit `{}` remains a valid way to revoke all grants.
- Added API regression checks for malformed, omitted, and oversized matrices, immutable-role saves, unsupported grants, valid saves, and explicit empty saves. Validation: Admin Security suite (1,265 passed), API Security suite (238/238), PHP lint for all changed PHP files, and `git diff --check` pass. Tests used isolated local SQLite fixtures; no live roles or grants were changed.

## 263. Follow-up — enforce granular permissions in the Brands API (2026-12-17)

- Brand create, edit, delete, and logo-upload routes all used the same `products:edit` permission. They now require their matching create, edit, delete, and edit actions; an authenticated admin using the list API must also pass `products:view` before inactive brands are included. Public requests continue to receive active brands only.
- Brand creation used `INSERT ... ON DUPLICATE KEY UPDATE`, so a create-only caller could overwrite an existing brand with a reused slug. Creation now inserts only; a duplicate slug returns HTTP 409 with a safe error message.
- Added checks for action mapping, denied read/delete cases, and duplicate-slug conflict behavior. Validation: API Security suite (241/241), PHP lint for the changed API/test files, and `git diff --check` pass. Role checks used isolated local SQLite/session fixtures; no brand records were changed.

## 264. Follow-up — align coupon API actions with RBAC and HTTP methods (2026-12-17)

- Coupon create, edit/extend, and delete operations previously all used the generic `coupons:edit` guard. They now require the corresponding `create`, `edit`, or `delete` matrix actions.
- The coupon endpoint now restricts storefront validation and admin reads to GET and all writes to POST, with a clear 405 response for method mismatches. Creating an existing coupon code no longer updates it implicitly; duplicate codes return HTTP 409 and must use the explicit update action.
- Coupon inventory, expired-code, and policy-audit admin pages now require the Coupons module grants, matching their backing data and API. The usage ledger remains mapped to Coupons, with CSV access requiring `export`.
- Added regression checks for method restrictions, permission-action mapping, duplicate-code handling, and page-module assignments. Validation: Admin Security suite (1,266/1,266), API Security suite (243/243), PHP lint for changed PHP files, and `git diff --check` pass. Tests used local fixtures; no coupon data was changed.

## 265. Follow-up — protect customer data in WhatsApp CRM routes (2026-12-17)

- WhatsApp audience and leads endpoints returned customer names, phone numbers, lifetime spend, and credit limits under notification permissions. Audience reads now use `customers:view`, lead lists use `customers:view`, and lead status changes use `customers:edit`. The route guard supports an explicit permission-module override for APIs that serve multiple modules.
- The Broadcast and Leads pages now require customer view permission in addition to their WhatsApp section access. The Approve action is hidden unless the account also has customer edit permission. The dedicated audience endpoint now maps directly to the Customers module.
- Added local fixture checks for audience access, denied status changes, API route mapping, and page permissions. Validation: Admin Security suite (1,267/1,267), API Security suite (244/244), PHP lint for changed PHP files, and `git diff --check` pass. No customer records were changed.

## 266. Follow-up — close audit API method and append-permission gaps (2026-12-17)

- The central audit endpoint let GET requests reach the custom `log` mutation after only the audit-read grant, without CSRF. POST requests could also route read actions through the generic audit-write permission. Audit actions now have explicit HTTP-method allowlists: reads/exports use GET; custom append and retention purge use POST.
- Custom audit appends now require Super Admin plus CSRF to prevent staff with a broad system edit grant from forging ledger history. JSON POST bodies are parsed before action dispatch and validated as objects, so their action and CSRF fields follow the same checks as form submissions.
- Updated the API reference with the method and privilege contract. Added regression checks for GET append rejection, POST read rejection, ordinary-admin append denial, and the Super Admin append validation path. Validation: API Security suite (245/245), central Audit suite (116/116), PHP lint for API/tests, and `git diff --check` pass. Tests used isolated local fixtures; no audit records were changed.

## 267. Follow-up — bind Integrations, Store Settings, and Payment actions to HTTP methods (2026-12-18)

- The Integrations endpoint accepted `GET?action=toggle` and `GET?action=save_config`; its top-level guard treated those requests as `integrations:view`, and the handler could reach the write branch without CSRF. Added an action/method allowlist before authorization or database access. Reads and safe diagnostics use GET; connection-test requests, toggles, and config saves use POST and CSRF. POST bodies select their action from the body, and GET/POST action mix-ups return HTTP 405.
- The Store Settings endpoint listed GET, POST, and OPTIONS but allowed other methods to continue into its read path. It now rejects unsupported methods with HTTP 405 before loading storage or checking permissions, while preserving OPTIONS preflight.
- Payment gateway configuration and the retired webhook simulation route did not constrain HTTP methods. Both now accept POST only; the retired simulation still returns HTTP 501 and never writes a transaction.
- Integration toggles no longer assume “enabled” when the state is missing or cast malformed array values to true; the API requires an explicit boolean/0/1 scalar before calling the manager.
- Updated API reference contracts and added regressions for GET integration/payment mutations, POST integration reads, malformed toggle state, and PATCH settings reads. Validation: API Security suite (249/249), Integrations suite (150/150), Settings schema/CSRF suite (21/21), Payment Admin suite (154/154), PHP lint for changed PHP files, and `git diff --check` pass. Tests used local fixtures; no integration, payment, or settings records were changed and no provider probe was sent.

## 268. Follow-up — enforce method/action boundaries for database backups (2026-12-18)

- The backup manager accepted unknown methods/actions by falling through to its snapshot-list response. It now allows only GET list/download and POST create/verify, rejects method/action mismatches before creating the backups directory, and keeps POST mutations behind Super Admin, module permission, and CSRF checks.
- The dedicated sensitive SQL download route accepted POST as well as GET without a CSRF check. It is now GET-only; backup files remain limited to verified canonical snapshots and Super Admin access.
- Updated the API reference and added endpoint regressions for POST downloads, GET creation attempts, and POST list attempts. Validation: API Security suite (250/250), Admin Security suite (1,267/1,267), Backup Safety checks (12/12), PHP lint, and `git diff --check` pass. Backup tests used and removed a local fixture; no business database snapshot was created or downloaded.

## 269. Follow-up — rate-limit password re-authentication for dangerous system operations (2026-12-18)

- Maintenance changes, backup deletion, system-log flush, and database optimization require a Super Admin password, but failed password checks had no throttle. Added a five-check sliding window per authenticated admin and peer IP, capped at 15 minutes; proxy-supplied forwarding headers do not influence the key. Successful verification resets the consecutive-failure budget.
- If the limiter blocks an attempt, the system API now preserves HTTP 429 (or 503 when limiter storage cannot be checked) instead of flattening it to 403. No dangerous operation runs on either response.
- Updated the API reference and added a local SQLite test for five failures, the sixth-attempt block, recovery after a valid password, and response-code propagation across all four operations. Validation: re-auth limiter test (5/5), Admin Security suite (1,268/1,268), comprehensive admin suite (180/180), PHP lint, and `git diff --check` pass. Tests used isolated local state; no system operation was executed against production data.

## 270. Follow-up — validate System Governance toggle states (2026-12-18)

- Feature flag, cron, and maintenance toggle endpoints cast incoming values directly to PHP booleans. That made values such as `"false"` truthy and treated an omitted field as a valid disable request.
- The API now accepts only explicit booleans, `0`/`1`, and their canonical string forms (`false`/`true`, `"0"`/`"1"`). Missing, array, and other malformed values return HTTP 400 before the relevant manager operation or password re-authentication runs.
- Updated the API reference and added endpoint regression checks for missing fields, array values, and malformed scalar values across all three toggles. Validation: API Security suite (251/251), PHP lint, and `git diff --check` pass. Tests use isolated local SQLite/session fixtures; no live system setting or cron record was changed.

## 271. Follow-up — validate System Governance text inputs before dispatch (2026-12-18)

- System Governance converted user-supplied keys, jobs, passwords, files, and options to strings before validating them. Array-shaped inputs could emit PHP warnings and become the literal text `"Array"`; some dangerous actions attempted password re-authentication before checking required text.
- Added scalar-string validation for feature/cron keys, cron jobs and schedules, cache/log options, backup filenames, and dangerous-operation passwords. Required fields now return HTTP 400 when missing or empty, and malformed values are rejected before manager calls or re-authentication. The cache action keeps its existing default of `all` when the option is omitted.
- Updated the API reference and added endpoint regressions for malformed text values and omitted required fields. Validation: API Security suite (252/252), PHP lint, and `git diff --check` pass. Tests use isolated local SQLite/session fixtures; no backup, log, cron, database, or maintenance operation was executed.

## 272. Follow-up — validate System Governance GET filters (2026-12-18)

- System settings and log-tail reads cast query values directly to strings/integers, so array-shaped `section`, `level`, `limit`, or `q` parameters were silently coerced with warnings instead of rejected.
- The API now requires text-shaped section/level/search values and a decimal-integer log limit, while retaining the existing 10–200 bounds and 100-row default. Invalid query fields return HTTP 400 before the read manager is called.
- Added endpoint regression checks for array and non-numeric query values and updated the API reference. Validation: API Security suite (253/253), PHP lint, and `git diff --check` pass. Tests use isolated local SQLite/session fixtures and perform no live writes.

## 273. Follow-up — validate System Logs page filters (2026-12-18)

- The server-rendered System Logs page still cast `level`, `limit`, and `q` query parameters directly, even though the JSON log-tail API now rejects malformed values. Array-shaped filters could emit warnings, and arbitrary level strings silently produced confusing empty results.
- The page now rejects non-text filters, unknown log levels, and non-decimal limits with HTTP 400 before opening log storage. Search text remains bounded to 200 characters and row limits retain the 10–200 range.
- Added a regression contract check for page validation order, allowed log levels, and bounded query types. Validation: API Security suite (254/254), PHP lint, and `git diff --check` pass. No log data was changed.

## 274. Follow-up — encode Cron job codes in inline handlers (2026-12-18)

- The Cron page interpolated database-backed job codes into single-quoted inline JavaScript arguments using HTML escaping alone. HTML entity decoding can restore quote characters before the JavaScript handler is parsed.
- Toggle and manual-run handlers now receive JSON-encoded job-code strings with HTML-sensitive characters hex-escaped, preserving the existing controls while keeping data out of executable string syntax.
- Added a source-contract regression for both handlers. Validation: API Security suite (255/255), PHP lint, and `git diff --check` pass. No cron job was run or updated.

## 275. Follow-up — require canonical backup selectors (2026-12-18)

- Backup download and verification routes cast selector values to strings and applied `basename()`, so array-shaped requests emitted warnings and path-shaped values were silently normalized into valid snapshot names.
- Both the current and compatibility download routes now require scalar strings that already match the canonical `dt_snapshot_*.sql` basename format. Invalid values return HTTP 400 before backup-directory access or verification.
- Added route regressions for array and traversal-shaped selectors and updated the API reference. Validation: API Security suite (256/256), Backup Safety checks, PHP lint, and `git diff --check` pass. No snapshot was created, verified, downloaded, or deleted.

## 276. Follow-up — constrain application cache purge to its real directory (2026-12-18)

- Application cache purge globbed the configured project `cache` path without rejecting a symlinked directory. If that path were replaced with a symlink, a Super Admin cache purge could unlink regular files in the symlink target.
- Purge now refuses a symlink or non-directory cache path, verifies the resolved cache directory is a direct child of the resolved application root, rejects symlink entries, and only unlinks resolved direct-child files.
- Added source-contract and isolated symlink-fixture regressions. Validation: Admin Security suite (1,269/1,269), cache symlink check (1/1), PHP lint, and `git diff --check` pass. No project cache contents were removed.

## 277. Follow-up — keep backup listing read-only (2026-12-18)

- The GET backup-list route created the `backups/` directory as a side effect when no archive directory existed. The snapshot manager already creates storage for POST create, so this write was unnecessary and made list reads mutate the filesystem.
- GET list now returns an empty verified-snapshot list when storage is absent and never creates the directory. Directory creation remains owned by snapshot creation.
- Added a regression check for the GET list response and absence of directory-creation code; the current workspace fixture also verifies the directory stays absent. Validation: API Security suite (257/257), PHP lint, and `git diff --check` pass. No snapshot was created.

## 278. Follow-up — protect PHP error-log clearing from symlinks (2026-12-18)

- The dangerous System Logs purge deleted database log rows and then truncated the project `error_log` path. A symlink at that path would redirect the truncation to its target.
- The manager now verifies the error-log path is a regular direct child of the application root before deleting either log source. Symlinked, missing-resolution, or out-of-root paths fail closed and leave database logs untouched.
- Added a source-contract check and isolated SQLite/symlink fixture that confirms database rows and the linked target remain unchanged. Validation: Admin Security suite (1,270/1,270), error-log symlink check (1/1), PHP lint, and `git diff --check` pass. No live logs were purged.

## 279. Follow-up — secure cron execution lock paths (2026-12-18)

- Cron lock acquisition trusted `storage/cron-locks` and opened per-job lock files without rejecting symbolic links or verifying the inode opened by PHP. A symlinked directory could redirect lock creation and bypass the intended per-job overlap guard.
- Lock acquisition now requires real `storage` and `cron-locks` directories beneath the application root, enforces private directory/file modes, rejects non-regular lock entries, and confirms the opened file matches the path's inode before taking the lock.
- Added source-contract and isolated symlink-directory tests. Validation: Admin Security suite, cron lock symlink check (1/1), PHP lint, and `git diff --check` pass. No cron job was run.

## 280. Follow-up — publish snapshots without overwriting collisions (2026-12-18)

- Snapshot creation wrote to an exclusive partial file, verified it, then used `rename()` to publish. On Unix, `rename()` replaces an existing destination; the exception handler also unlinked the final path even when that invocation had not created it.
- Publication now uses an atomic hard link when supported, with an exclusive-create, hash-verified copy fallback for filesystems that deny hard links. Both methods fail on an existing destination; cleanup no longer unlinks a final path it does not own. Snapshot names also carry 128 bits of random suffix.
- Added fixture tests for successful publication and collision preservation, plus backup-safety source assertions. Validation: Snapshot publication checks (2/2), Backup Safety checks (13/13), PHP lint, and `git diff --check` pass. No real snapshot was created.

## 281. Follow-up — keep snapshot selectors canonical and restore errors safe (2026-12-18)

- Snapshot manager methods normalized caller values with `basename(trim(...))`, so malformed path-shaped selectors could silently target a real archive by basename. They now require the original value to match the manager's canonical filename rule.
- Restore failures returned raw PDO exception details and did not disclose that a SQL dump may have partially applied before failure. Responses now omit driver text and explicitly warn that some changes may already be applied.
- Added isolated fixtures for path-shaped verify/delete/restore selectors and a failing restore that confirms the sanitized warning while recording a partial DDL application in an in-memory SQLite database. Validation: Backup Safety checks (16/16), Snapshot Publication checks (2/2), PHP lint, and `git diff --check` pass. No production database or snapshot was changed.

## 282. Follow-up — reject array-shaped system CSRF values cleanly (2026-12-18)

- The System Governance API and dangerous-operation manager cast CSRF values to strings before validation. An array-shaped `_csrf` value could therefore emit an `Array to string conversion` warning before the expected rejection.
- Both paths now accept only string tokens; malformed values become empty and fail standard CSRF validation. Added API request and direct-manager regressions asserting rejection without conversion warnings.
- Validation: API Security suite (258/258), Admin Security suite (1,271/1,271), dangerous re-auth suite (6/6), Backup Safety checks (16/16), Snapshot Publication checks (2/2), workspace PHP lint (618 files, 0 syntax errors), and `git diff --check` pass. No application data was changed.

## 283. Follow-up — bind Developer API actions to HTTP methods (2026-12-18)

- The Developer API required CSRF on POST but allowed GET/other methods to reach actions that read POST fields and dispatch retries, queue runs, HMAC checks, endpoint pings, or API-key changes. Several handlers are intentionally unavailable today, but method ambiguity could become a write vulnerability as those processors are implemented.
- The endpoint now accepts only GET and POST globally, binds read actions to GET and every operation action to POST, and returns HTTP 405 before manager dispatch when the method does not match. Existing Developer UI callers already use those methods.
- Added subprocess regressions for GET key creation, GET queue execution, POST telemetry, and DELETE dispatch. Validation: API Security suite (259/259), Developer Admin suite (48/48), PHP lint for changed files, and `git diff --check` pass. No queue, webhook, or key operation was run.

## 284. Follow-up — validate Developer API filters and action fields (2026-12-18)

- Several Developer API fields were cast directly from request input. Array-shaped values could emit warnings or be treated as the text `Array`; the cURL snippet action also accepted arbitrary endpoint text.
- Added scalar and length checks for ping, HMAC, webhook, queue, and key-management fields; queue bounds and webhook enums are checked, while ping and cURL targets must resolve to entries in the API registry. Invalid values return HTTP 400 before those manager actions run.
- Added request regressions for malformed gateway/status/direction/key fields and unregistered ping/cURL targets. Validation: API Security suite (260/260), Developer Admin suite (48/48), PHP lint for changed files, and `git diff --check` pass. No queue, webhook, HMAC secret, or key operation was run.

## 285. Follow-up — reject malformed audit-retention purge values (2026-12-18)

- The audit purge endpoint cast `retention_days` directly to an integer. A malformed array produced an integer-conversion warning before reaching the manager's minimum retention check, and numeric prefixes could be silently accepted.
- Purge now accepts only an integer or decimal string from 7 through 3,650 days; invalid values return HTTP 400 before `purgeOldLogs()` is called.
- Added API regressions for array, malformed text, below-minimum, and above-maximum retention values. Validation: API Security suite (261/261), Audit Admin suite (116/116), PHP lint for changed files, and `git diff --check` pass. No audit records were purged.

## 286. Follow-up — validate product export and broadcast audience selectors (2026-12-18)

- Product export and WhatsApp audience routes accepted requests without explicit method checks and string-cast selector values. Array-shaped scopes could emit conversion warnings before rejection.
- Both routes now enforce GET. Product export validates the scope and selected-ID input as plain strings before parsing; WhatsApp audience validates a bounded scalar tier before reading customer contacts.
- Added request regressions for array selectors and method mismatches. Validation: API Security suite (262/262), changed-file PHP lint, and `git diff --check` pass. No product file was exported and no customer contact was read or messaged by these malformed-input checks.

## 287. Follow-up — validate customer-note IDs, content, and importance flags (2026-12-18)

- Customer-note GET/POST/DELETE handlers cast IDs and note content directly. Array-shaped IDs could resolve to integer `1`, array content could become the literal text `Array`, and any nonempty string (including `"false"`) marked a note important.
- The endpoint now allows only GET, POST, and DELETE; requires positive bounded IDs and string note content; parses the importance flag from explicit boolean/0/1 values; and requires JSON-object bodies when the request declares JSON. Validation runs before database access.
- Added request regressions for malformed read/create/delete IDs, array note text, invalid boolean values, and unsupported methods. Validation: API Security suite (263/263), changed-file PHP lint, and `git diff --check` pass. No note or audit record was created or deleted.

## 288. Follow-up — validate manual price-history ledger records (2026-12-18)

- The pricing API cast record fields directly to integer, float, and string before insertion. Array-shaped values could emit conversion warnings, malformed decimal strings could be coerced, and arbitrary field/tier labels could create misleading internal history rows.
- Record requests now require bounded product IDs, canonical product types, a tracked price field with its matching tier, a required bounded decimal price, and an optional reason within the database column limit. JSON bodies must be objects, and CSRF values are accepted only as strings from the body or supported headers.
- Added request regressions covering invalid IDs, type/tier/field mismatches, malformed and out-of-range prices, oversized reasons, and array-shaped CSRF. Validation: API Security suite (264/264), Price History suite (51/51), workspace PHP lint, and `git diff --check` pass. No price-history row was created by invalid-input tests.

## 289. Follow-up — validate B2B wallet amounts and align top-up minimums (2026-12-18)

- Wholesale, retailer, and reseller wallet handlers cast `amount` before type validation, so arrays, scientific-notation strings, excess decimal places, or values beyond the wallet column limit could be coerced with warnings or rounded into a different value. The shared helper now accepts only positive finite INR values up to ₹99,999,999.99 with at most two decimal places; all three APIs reject invalid amounts before account role checks and wallet-ledger writes.
- The wholesale and retailer top-up controls allowed ₹1,000 while the shared wallet ledger enforces ₹5,000. Their client checks and error text now match the input minimum and server rule; reseller already matched.
- Added endpoint regressions for malformed values across all three portals and source checks for the shared UI minimum. Validation: API Security suite (266/266), B2B authorization/IDOR suite passes, changed-file PHP lint, and `git diff --check` pass. No wallet request was created.

## 290. Follow-up — reject malformed CSRF values in the shared API guard (2026-12-18)

- The shared CSRF guard cast payload, POST, and header values to strings before checking them. Array-shaped values could emit conversion warnings, and several callers passed payload CSRF values directly into a typed string parameter.
- The guard now accepts only nonempty string candidates, including an explicitly supplied token, payload aliases, form fields, and supported headers. Invalid shapes reach the normal HTTP 403 response without conversion.
- Added endpoint regressions for malformed CSRF fields in both the returns and customer-notes APIs. Validation: API Security suite (267/267), changed-file PHP lint, and `git diff --check` pass. Both requests were rejected before any return or note mutation.

## 291. Follow-up — bind Admin Security actions to their intended HTTP methods (2026-12-18)

- The Admin Security API required CSRF for POST requests but did not bind actions to methods. In particular, `revoke_all_other_sessions` needs no POST fields, so a Super Admin GET request could reach the session-revocation manager without CSRF.
- Admin Security now recognizes its supported actions and permits reads/exports only over GET and account, permission, or session changes only over POST. Wrong-method calls return HTTP 405 before CSRF checks or action dispatch; unknown and oversized action values are rejected.
- Added regressions for GET session revocation, GET account creation, POST session reads, and missing CSRF on POST revocation. Validation: API Security suite (268/268), Admin Security suite (1,271/1,271), changed-file PHP lint, and `git diff --check` pass. No session was revoked.

## 292. Follow-up — restrict the read-only Reports API to GET (2026-12-18)

- Reports and CSV/Excel export are read-only actions in this API, and the admin UI callers use GET. The endpoint previously accepted POST and other methods; export selection could therefore reach report generation through an unintended method without any CSRF check.
- The route now allows GET only (preflight remains handled by the shared CORS layer) and returns HTTP 405 for POST/PATCH before report authorization or export work.
- Added a regression for POST export and PATCH report requests. Validation: API Security suite (269/269), Reports and Analytics suite (261/261), changed-file PHP lint, and `git diff --check` pass. No report was exported.

## 293. Follow-up — constrain coupon money inputs to the database decimal schema (2026-12-18)

- Coupon create inputs now accept only finite, nonnegative INR values within the `DECIMAL(10,2)` column range (₹99,999,999.99), with no more than two decimal places. Scientific notation, excess precision, and values that exceed the schema are rejected before authorization or database work instead of being coerced or rounded by PHP/MySQL.
- Added request regressions for exponent notation, three decimal places, and a value above the column maximum. Validation: Coupon and Discounts suite (46/46), API Security suite (269/269), changed-file PHP lint, and `git diff --check` pass. No coupon was created.

## 294. Follow-up — align shipping rate inputs with the decimal schema (2026-12-18)

- Shipping zone and rate-matrix writes accepted exponent notation and values with more than two decimal places; the free-shipping threshold also allowed values above its `DECIMAL(10,2)` column maximum. Both write paths now validate finite INR amounts to two decimal places and the schema range before storage. Admin inputs now expose matching limits and cent-level steps.
- Added API regressions for malformed rates and UI checks for input constraints. Validation: API Security suite (269/269), Shipping Admin suite (109/109), Cart and Shipping Settings suite (7/7), changed-file PHP lint, and `git diff --check` pass. No shipping zone or rate was saved.

## 295. Follow-up — bound product and variant prices to `DECIMAL(10,2)` (2026-12-18)

- Product, nested variant, variant CRUD/bulk, and CSV import paths allowed amounts above the `DECIMAL(10,2)` maximum of ₹99,999,999.99; JSON floats could also carry more than two decimal places. These paths now enforce the column range and cent precision before persistence. CSV stock quantities are capped at the application's one-billion-unit bound before casting to the SQL integer field.
- Added regressions for out-of-range and over-precision product/variant values and strengthened CSV validation coverage. Validation: API Security suite (269/269), PHP lint for changed API/test files, and `git diff --check` pass. No product or variant data was written.

## 296. Follow-up — validate order shipping fees to currency precision (2026-12-18)

- Manual order creation accepted JSON floating-point shipping fees with more than two decimal places even though the persisted `shipping_fee` column stores cents. The route now rejects excess precision, exponent notation, and values above its ₹10,00,000 business limit before order processing.
- Added regressions for precision, exponent, and over-limit values. Validation: API Security suite (269/269), changed-file PHP lint, and `git diff --check` pass. No order was created.

## 297. Follow-up — reject sub-paise customer credit and commission values (2026-12-18)

- Customer credit limits, outstanding balances, and commission rates already had upper bounds, but JSON floating-point values with more than two decimal places passed validation. The shared customer financial-field check now rejects excess precision before the audited mutation handler runs.
- Added regressions for fractional-paise credit and commission values. Validation: API Security suite (269/269), changed-file PHP lint, and `git diff --check` pass. No customer record was changed.

## 298. Follow-up — validate COD gateway settings as INR amounts (2026-12-18)

- COD handling fee and order limits were stored in gateway configuration after `is_numeric()` checks that accepted scientific notation and excess decimal places. The settings manager now accepts only bounded nonnegative INR amounts with at most two decimals; existing min/max ordering validation remains in effect. Admin inputs expose the same ₹10,000,000 maximum and cent-level step.
- Added isolated tests for excess precision, exponent notation, values above the limit, and the form input contract. Validation: Payment Admin suite (156/156), API Security suite (269/269), changed-file PHP lint, and `git diff --check` pass. Invalid settings were rejected before save.

## 299. Follow-up — return client errors for invalid gateway settings (2026-12-18)

- The gateway settings endpoint mapped `saveGatewayConfig()` returning `false` to HTTP 500 for both invalid user input and database failures. Gateway field validation is now exposed as a pure manager check and runs before persistence; invalid configurations return HTTP 400 with `invalid_gateway_config`, while storage failures remain server errors.
- Added an endpoint regression for invalid COD precision and retained isolated manager checks. Validation: API Security suite (269/269), Payment Admin suite (156/156), changed-file PHP lint, and `git diff --check` pass. No gateway settings were saved by the invalid-input request.

## 300. Follow-up — secure admin global-search rendering (2026-12-18)

- The shared admin-header search rendered database-backed product, order, and partner values directly into HTML and inline event handlers. The dashboard search escaped most labels but still put user-controlled search text in an inline handler. Both renderers now escape text and attribute values, validate thumbnail URL schemes, normalize numeric display fields, and route clicks/keyboard activation through delegated data attributes.
- Removed the duplicate `escapeHtml()` declaration from the admin dashboard script and made search filtering tolerant of non-string data values.
- Added `Sec55.4s8` coverage for both search templates and delegated actions. Validation: API Security suite (270/270), `node --check admin/assets/js/admin.js`, syntax validation of both inline header scripts, PHP lint for changed PHP files, and `git diff --check` pass. No admin records were modified and no deployment was performed.

## 301. Follow-up — render shared admin toast messages as text (2026-12-18)

- `DTComponents.toast()` interpolated its message into `innerHTML`, allowing any caller that forwarded database or API text to create markup in the admin page. Toast copy now uses `textContent`, toast style names are allowlisted, and the dismiss control is built with a fixed SVG and an event listener.
- Added component-library regression coverage for text-only messages and safe toast type classes. Validation: Component Library suite (43/43), `node --check` for the modified JavaScript, and `git diff --check` pass.

## 302. Follow-up — exercise database-backed gateways in the admin suite

- The comprehensive admin suite's isolated SQLite fixture had no `payment_gateways` table. `PaymentManager::getAllGateways()` logged a missing-table error, fell back to defaults, and the following assertions passed without covering the database-backed path.
- The suite now creates and seeds the gateway table only when its active PDO driver is SQLite and the fixture table is empty. This keeps production databases untouched while validating the same gateway read/config shape used by the admin and checkout flows.
- Added a SQLite-only assertion that the returned gateway name came from the persisted fixture, so a fallback cannot satisfy the test unnoticed. Validation: admin master static audit (397 admin files, 83 API files, no missing route/API/responsive references); corrected comprehensive admin suite (181/181); changed-test PHP lint and `git diff --check` pass. The missing-table warning is gone; no production database was altered.

## 303. Follow-up — escape reseller support ticket content

- The reseller support-ticket card inserted ticket ID, order reference, status, category, user-entered issue text, and date into `innerHTML` without escaping. The ticket array is currently initialized in browser memory and this review did not find server persistence; crafted ticket text could still inject markup into the submitting reseller's page, and the renderer was unsafe for any future/hydrated ticket data.
- The renderer now HTML-escapes every displayed ticket field, URL-encodes and attribute-escapes the WhatsApp follow-up text, and adds `rel="noopener noreferrer"` to the new-tab link. Added `Sec55.4s9` source regression coverage.
- Validation: API Security suite (271/271), `node --check assets/js/reseller.js`, PHP lint for the changed test, and `git diff --check` pass. No ticket was submitted, and no deployment was performed.

## 304. Follow-up — render reseller billing address preview with text nodes

- After a successful billing-address save, reseller address, city, state, PIN, and GSTIN form values were written into the preview with `innerHTML`. Those values are saved through the address API, so markup-shaped input could execute in the current page immediately after save. The other preview initialization paths already use `textContent`; this fix keeps the success path consistent while preserving its line break and bold GSTIN formatting using DOM-created elements.
- Added `Sec55.4s10` coverage for text-node insertion and the absence of an HTML sink in the save handler. Validation: API Security suite (272/272), `node --check assets/js/reseller.js`, PHP lint for the changed test, and `git diff --check` pass. No address was saved and no deployment was performed.

## 305. Follow-up — protect reseller report CSV exports from formulas

- The reseller report download wrapped text in CSV quotes but did not neutralize spreadsheet formulas. Some fields were also concatenated without CSV escaping, and a missing `productName` could throw before download. The export now passes all text and numeric fields through the existing formula-safe CSV cell encoder, supports current order field aliases, quotes headers consistently, and creates a UTF-8 CSV Blob with a BOM instead of a size-limited data URI.
- Added `Sec55.4s11` coverage for formula-safe cells and Blob URL lifecycle. Validation: API Security suite (273/273), a Node runtime check of formula-prefix and quote/newline CSV handling, `node --check assets/js/reseller.js`, PHP lint for the changed test, and `git diff --check` pass. No export was generated from live order data and no deployment was performed.

## 306. Follow-up — make the shared storefront toast text-only

- The global `showToast()` in `assets/js/core.js` inserted its message directly into `innerHTML`. Order/API messages and product names can reach this shared toast, making markup-shaped content executable in storefront pages. It now normalizes messages to strings, uses a text node for the message, and checks icon keywords against the normalized string so non-string inputs do not throw during type detection.
- Added `Sec55.4s12` regression coverage. Validation: API Security suite (274/274), `node --check assets/js/core.js` and `assets/js/reseller.js`, PHP lint for the changed test, and `git diff --check` pass. Other storefront toast copies reviewed in home/shop/single-product scripts already escape or use text-only output.

## 307. Follow-up — preserve checkout order identity on retries

- The checkout form submitted its active order number, but `CheckoutManager` omitted it from the authoritative `OrderManager::createOrder()` payload. That bypassed the exact pending-order reuse guard and left retries dependent on a 15-second phone/amount heuristic, which could create another pending order and stock reservation later.
- `CheckoutManager` now forwards the submitted order number. The orders API rejects non-string, over-50-character, or non-identifier create values before checkout; the limit matches the `orders.order_number` schema column. Added API rejection and retry-handoff regressions.
- Validation: API Security suite (275/275), Cart/Checkout/Stock Safety suite (38/38), PHP lint for changed PHP files, and `git diff --check` pass. Test fixtures used in-memory/offline state; no production order or inventory was changed.

## 308. Follow-up — trace the active cart coupon path

- The prior review mistook `assets/js/modals.js` for the live cart controller. It is not included by storefront pages. The active drawer is implemented in `Shared/cart.php` and has no coupon control; checkout's own coupon field already validates through `/api/coupons.php` and recalculates the order server-side.
- Removed the proposed handoff edits from the active checkout and the unused legacy script. No live coupon defect was confirmed, so no coupon behavior change remains. The earlier retry identity fix (#307) is unchanged.
- Validation after correcting the trace: API Security suite (275/275), Cart/Checkout/Stock Safety suite (38/38), Payment Admin suite (156/156), PHP/JavaScript syntax checks, and `git diff --check` pass. No coupon or order was applied in production.

## 309. Follow-up — escape product data in the active cart drawer

- The storefront uses the inline renderer in `Shared/cart.php`; the older `assets/js/modals.js` is not loaded. The live cart and empty-cart recommendation cards interpolated product titles, variant labels, and image URLs into `innerHTML` without escaping. Recommendation IDs also entered inline handlers without numeric validation.
- Added HTML escaping for rendered text and attributes, restricted image URLs to HTTP(S) without embedded credentials, and require positive safe-integer recommendation IDs before generating add buttons. Cart quantities and sale prices are normalized for display.
- Added `Sec55.4s14` regression coverage. Validation: API Security suite (276/276), Cart/Checkout/Stock Safety suite (38/38), Payment Admin suite (156/156), PHP lint, extracted cart and checkout JavaScript syntax checks, and `git diff --check` pass. No live cart or catalogue data was changed.

## 310. Follow-up — harden quick-view catalogue rendering

- The active quick-view modal inserted catalogue names, badges, sizes, colors, and gallery image URLs into HTML. The product-details modal also inserted raw size and color labels. Product name apostrophes could break the WhatsApp link attribute because `encodeURIComponent()` does not encode apostrophes.
- Added text/attribute escaping, HTTP(S)-only image URL handling without embedded credentials, fixed color-map allowlisting, bounded option/media lists, numeric discount rendering, and HTML escaping after WhatsApp URL encoding. Product-details size/color output now uses escaped labels and safe image assignment.
- Added `Sec55.4s15` regression coverage. Validation: API Security suite (277/277), PHP lint, extracted quick-view JavaScript syntax check, and `git diff --check` pass. No catalogue or customer data was changed.

## 311. Follow-up — constrain shoppable reels media inputs

- The reels renderer escaped product text and URL attributes, but the media kind was copied into a data attribute without an allowlist, and object-shaped media entries could select arbitrary kinds or source schemes before rendering.
- Reels now normalize media types to `video` or `embed`, reject non-HTTP(S) and credential-bearing URLs, and permit embeds only from YouTube, Instagram, or Vimeo hosts. Poster images use the same scheme validation.
- Added `Sec55.4s16` regression coverage. Validation: API Security suite (278/278), PHP lint, extracted reels JavaScript syntax check, and `git diff --check` pass. No reel or catalogue data was changed.

## 312. Follow-up — remove nested wholesale prices from the product page payload

- The product page started its browser bootstrap from the full catalogue product object and removed restricted fields by name. The derived `wholesaler_mcq_variants` array was omitted from that list; its variant rows can include wholesale or other tier prices. No product page script uses this array.
- Added the array to the restricted-field removal before JSON serialization. Existing `variants` and `full_set_variants` continue through the price-free projection used by the page.
- Added `Sec55.4s17` regression coverage. Validation: API Security suite (279/279), `php -l product.php`, `php -l tests/test_unit_api_security_headers_uploads.php`, and `git diff --check` pass. No product or customer data was changed.

## 313. Follow-up — apply product role masks to every variant collection

- The public product API also returns `full_set_variants` and `wholesaler_mcq_variants`. `maskRolePrices()` previously scrubbed only `variants`, leaving tier-specific amounts in the other collections; its generic nested `price` could also differ from the role-resolved product price.
- Extended the central role masker to process all three collections, null each role's restricted variant price fields, and replace each generic nested price with the resolved product price. Admin API reads retain their intended full data.
- Expanded the pricing matrix fixtures with all three collections and checked guest/wholesale masking plus generic-price normalization. Validation: pricing suite (74/74), API Security suite (279/279), PHP lint, and `git diff --check` pass. Tests used local fixtures; no live prices or catalogue rows were changed.

## 314. Follow-up — fail closed on unrecognized product roles

- `maskRolePrices()` previously had no fallback branch for an unknown role string; it could return unmasked prices when called with a typo or a non-canonical role. The admin bypass was separately controlled by the explicit authorization boolean.
- Unknown roles now use guest masking. A role string of `admin` cannot bypass it without the explicit admin authorization flag. Added regression cases for unknown roles, spoofed admin text, and authorized admin retention.
- Validation: pricing suite (77/77), API Security suite (279/279), PHP lint, and `git diff --check` pass. No live catalogue or price data was changed.

## 315. Follow-up — make shop-page bootstrap JSON safe in script context

- The shop page embedded product, category, user, and initial-filter values into inline scripts using plain `json_encode()`. Catalogue-controlled text containing `</script>` could terminate the script element and execute markup.
- Added shared `JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS`, `JSON_HEX_QUOT`, and invalid-UTF-8 substitution flags to every JSON value embedded by `shop.php`, including the card engine payload and banner category handler.
- Added `Sec55.4s18` to cover every inline JSON call and a script-termination payload. Validation: API Security suite (280/280), `php -l shop.php`, `php -l tests/test_unit_api_security_headers_uploads.php`, and `git diff --check` pass. No live catalogue data was changed.

## 316. Follow-up — secure product-header share data embedded in JavaScript

- The single-product header’s share handler serialized product name, SKU, category, fabric, image, video, color, and size values with plain `json_encode()`. Since the header is included on product pages, a catalogue value containing a script closing tag could escape its inline script.
- Added one script-safe JSON flag set and applied it to all 15 values. Updated the existing regression that counted repeated flag constants to check the shared flag definition and each use; added a dedicated header payload assertion.
- Validation: API Security suite (281/281), PHP lint, and `git diff --check` pass. No product data was changed.

## 317. Follow-up — render order status fallback as text

- The status modal's legacy fallback interpolated the saved order status into `innerHTML` when the dedicated label element was absent. Current statuses are constrained by the order workflow, but the fallback still treated database text as markup.
- Rebuilt the fallback badge with DOM elements and `textContent`, preserving the status dot and visible label. Added a regression assertion that rejects the unsafe sink and requires the text-only rendering path.
- Validation: order status progression suite, JavaScript syntax check, PHP lint, and `git diff --check` pass. Tests use local database fixtures; no live order was changed.

## 318. Follow-up — calculate customer ledger settlement from payment state

- The order-detail customer ledger treated `confirmed`, `shipped`, or `delivered` fulfillment as payment settlement even when `payment_status` remained pending. This disagreed with the full ledger page, which recognizes settlement only from a saved `paid` payment status, and could hide money still owed.
- Both modal totals and each order's running balance now share one payment-state helper. Added regression checks that require both paths to use it and prohibit fulfillment statuses from determining payment.
- Validation: order status progression suite, JavaScript syntax check, PHP lint, and `git diff --check` pass. Tests use local database fixtures; no live order or balance was changed.

## 319. Follow-up — render account location fields as text

- The shared signed-in account dashboard built its location display with `innerHTML` and concatenated the customer's saved city, state, and country. These profile fields are user-controlled and could inject markup in the same signed-in session.
- Recreated the map-pin icon with SVG DOM nodes and appended the saved location as a text node. Added `Sec55.4s20` to ensure those values never enter the HTML parser.
- Validation: API Security suite (282/282), `php -l` on the account page and changed test, and `git diff --check` pass. No account profile was changed.

## 320. Follow-up — bind WhatsApp CRM writes to POST and CSRF

- `api/whatsapp.php` called the CSRF guard only for non-GET requests, but did not reject GET for state-changing actions. An authenticated admin could therefore save a message template or change a lead's status with a cross-site GET request.
- Added an explicit HTTP method map for supported WhatsApp reads and writes. Template saves, lead updates, broadcasts, and message-dispatch actions now require POST, after which the existing admin permission and CSRF checks still apply. Malformed action selectors return HTTP 400. The API reference now documents its real mixed access model and disabled provider dispatch.
- Added request regressions for GET template/lead mutations, POST writes without CSRF, malformed action selectors, and public info reads. Link generation remains compatible with existing POST callers. Validation: API Security suite (283/283), WhatsApp API suite (6/6 and 32/32), Admin Security suite (1,271/1,271), Admin Comprehensive suite (181/181), route/module audit (397 admin files, 83 API files; no missing links or responsive signals), `php -l` on the endpoint and changed test, and `git diff --check` pass. No template or lead data was changed.

## 321. Follow-up — align admin inventory controls with sellable variant stock

- Checkout decrements both the product aggregate and the selected variant, while inventory inward/outward/reconciliation actions previously changed only the product row. This could leave a variant out of stock after staff had recorded a receipt. The low-stock watchlist and KPI cards also looked only at aggregate product stock and could hide empty variants.
- Added an ownership-checked, transactional variant adjustment path. A variant movement updates the product aggregate, the variant balance, and the ledger together; the ledger uses the variant SKU and variant before/after quantities. Added shared variant selectors to stock-in, stock-out, and reconciliation forms, with explicit product-level/unassigned stock as a separate choice. Variant products no longer expose ambiguous +10/-10 aggregate quick actions. Low-stock alerts, overview counts, and the stock CSV now expose variant balances; receipt links preselect the flagged variant.
- Added atomicity, overdraw, variant ownership, API identifier, UI selection, and CSV regression coverage. Validation: inventory ledger suite (44/44), API Security suite (285/285), Admin Comprehensive suite (181/181), Admin Security suite (1,271/1,271), route/module audit (399 admin files, 83 API files; no missing links/API references/responsive signals), PHP lint for changed PHP files, JavaScript syntax check, and `git diff --check` pass. Tests use isolated fixtures; no live inventory was changed.

## 322. Follow-up — map COD payments correctly and validate report page filters

- The payment report grouped `cash_on_delivery` under “Other / Not Recorded” because it only matched method names containing `cod`. The payment-method grouping now recognizes both stored COD identifiers, while leaving fees and settlement figures unavailable unless real settlement data exists.
- Report dashboard, sales, orders, revenue, payments, shipping, and export pages now validate scalar filters against allowlists before calling typed report methods. Malformed or unknown page filters fall back to the documented default with a visible notice; direct exports reject invalid filters instead of silently exporting a different range. The reports API retains its strict 400 response for malformed filters.
- Added regressions for stored payment identifiers, malformed page filter shapes, and array-shaped API date filters. Validation: Reports & Analytics suite (264/264), API Security suite (286/286), Payment Admin suite (156/156), Cart/Checkout/Stock Safety suite (38/38), Order Status suite, route/module audit (400 admin files, 83 API files; no missing links/API references/responsive signals), PHP lint for changed PHP files, and `git diff --check` pass. Tests used isolated SQLite records; no live payment or report data was changed.

## 323. Follow-up — keep shipping lookup status and displayed order in sync

- The tracking list filtered cancellation with `COALESCE(fulfillment_status, order_status)`, so an order marked cancelled in one field could remain visible when the other field contained an active value. It now excludes cancellation recorded in either status field and falls back to the order phone when a joined customer phone is blank.
- A tracking search with no match cleared the selected JavaScript object but left the previous order's AWB, customer, destination, carrier link, and status actions visible. It now clears the dossier, removes the selected-row highlight, resets links/progress, and disables status actions until a saved order is selected.
- Added regressions for the dual-status filter and dossier clearing. Validation: Shipping Admin suite (111/111), Order Status suite, extracted tracking JavaScript syntax check, all standalone unit suites (45/45), Admin Comprehensive suite (181/181), Admin Security suite (1,271/1,271), route/module audit (400 admin files, 83 API files; zero missing links/references/responsive signals), PHP lint (620/620), and `git diff --check` pass. No order or shipment was changed.

## 324. Follow-up — preserve product variant identity and stock history

- Product edits previously deleted and recreated every `product_variants` row. That changed option IDs already stored in carts, wishlists, order items, and inventory ledger entries. Variant stock edits could also bypass the inventory ledger or leave the product aggregate stale, and a separate variant API could directly delete or overwrite stock.
- Product edits now reconcile rows in place, send existing IDs from the variant matrix, reject cross-product IDs and duplicate combinations, log variant stock changes, and adjust the parent stock total when it was not intentionally edited. Stock-bearing variants cannot be removed. Rows with saved references are retained as inactive so orders and audit history keep their original IDs; inactive options are excluded from customer-facing variants and MCQ counts.
- The variant API now routes create/edit/bulk/matrix stock changes through the same transactional stock ledger path, preserves stock on matrix regeneration, validates parent ownership, and uses a safe delete/archive operation. Removed stray checks against an undefined `$variantId` that emitted warnings during every product edit.
- Added product regression cases for transactional rollback, stable IDs, stock totals, ledger rows, history archives, and foreign variant IDs. Validation: focused SQLite variant-flow check passed; Inventory Ledger suite (44/44), Admin Security suite (1,271/1,271), API Security suite (286/286), PHP lint for changed PHP files, JavaScript syntax check, and `git diff --check` pass. PHPUnit is not installed in this workspace, so the new PHPUnit class cases could not be executed directly. No production product, order, cart, or inventory rows were changed.

## 325. Follow-up — remove synthetic data from the variant matrix

- The admin variant page fabricated a standard variant for every product when the real variant query returned no rows. It also showed a fixed product count, a fixed low-stock count, derived wholesale prices, invented color/size/fabric values, and a location-specific stock claim without warehouse records.
- The matrix now renders only saved active variants, uses saved variant/product prices, calculates stock totals and the 25-unit low-stock count from those rows, and shows an explicit empty or database-unavailable message. Its stock refresh action reloads real data; its export label now matches the CSV output.
- Validation: PHP lint for the matrix page, Admin Security and Admin Comprehensive suites, API Security suite, and `git diff --check` pass. No catalogue or warehouse records were changed.

## 326. Follow-up — reconcile product attributes and connect brand collections

- Product attribute storage had no `values_json` column in some deployed schemas, while the API and editor needed that field for terms. The editor also sent descriptive type labels that did not match the database enum. Attribute creation could overwrite an existing row on a slug collision, and malformed or duplicate terms could be saved. Added an idempotent schema reconciliation migration, canonical attribute types, strict term validation, unique-slug conflict responses, and truthful mutation feedback in the attribute screens.
- Brand logo upload could report success before its database update was confirmed, and the admin could show a deleted-brand success when the API rejected deletion. Brand SEO fields were also present in the editor flow but absent from older brand tables. Added schema support for brand SEO, persistence and clear-to-empty behavior, verified upload/save/delete responses, and protection against deleting a brand assigned to products.
- Product records previously had a brand selector disconnected from a stable ID path. Wired the editor, API, product catalog, filters, and duplicate flow to `brand_id`; the migration backfills legacy text assignments when names match. Brand shop links now resolve only active brands and filter the caller's already role-limited product list by the saved brand ID. Unknown or unavailable brands return an error state with no fallback to the full catalog. Saved brand SEO metadata and descriptions render on collection pages.
- Added regression coverage for attribute conflicts and terms, optional brand field clearing, assigned-brand deletion, product brand wiring, and the storefront route. Validation: API Security suite (289/289), Admin Security suite (1,272/1,272), Admin Comprehensive suite (181/181), Inventory Ledger suite (44/44), Cart/Checkout/Stock Safety suite (38/38), PHP lint for changed PHP files, JavaScript syntax check, and `git diff --check` pass. The SQL migration was not run against a live database; no production records were changed.

## 327. Follow-up — make category and subcategory operations preserve catalog integrity

- Category rename did not update the category and product labels in one transaction, and could target products through broad text matching without duplicate category names being rejected. Renames now update the linked category and product labels atomically, reject names over the 100-character schema limit and existing name collisions, and roll back if either write fails. Category product-reference checks now bind the ID as an integer; SQLite had treated the untyped expression comparison as text and returned zero, which could have allowed a referenced category to be deleted. A failed reference check now returns HTTP 503 and prevents deletion. Duplicate IDs in bulk delete are normalized before affected/skipped counts are reported.
- Subcategory counts and valuation now use the saved `subcategory_id` first and only use legacy name matching when the ID is null, so an assigned product is not counted twice. Search and parent filters compose and use parent IDs. Edit forms load and save descriptions, preserving existing text when older callers omit it; add forms expose description and status. Duplicate creates return HTTP 409, failed saves/deletes remain on the page with an error, destructive actions do not execute without the confirmation modal, and database read failures render an unavailable state instead of an empty catalog.
- Added SQLite regressions for atomic rename/rollback, duplicate names, product-linked deletion, unavailable reference checks, duplicate bulk IDs, overlong names, and subcategory duplicate/link guards. Validation: API Security suite (292/292), Admin Comprehensive suite (181/181), PHP lint for the changed PHP files, JavaScript syntax check, and `git diff --check` pass. Tests used isolated fixtures; no production category or product records were changed.

## 328. Follow-up — make the media library truthful and fail safe

- The media screen treated an unreadable directory as an empty library, accepted any delete response except explicit `success: false`, and removed the card without refreshing file count or storage totals. It also fell through to an unconfirmed destructive request when the styled confirmation modal was unavailable; clipboard failures were silent.
- The library now reports filesystem scan/stat failures, skips symlinks, sorts by actual modification time (including legacy files), and marks opened media links `noopener noreferrer`. Delete requires the styled confirmation dialog, checks both HTTP status and `success: true`, disables duplicate clicks, and updates counts/size only after server confirmation. Copy URL now has a legacy clipboard fallback and visible failure feedback.
- Added regression assertions for the read, confirmation, response, clipboard, and live-stat paths. Validation: API Security suite (293/293), PHP lint for the media page and test file, and `git diff --check` pass. Tests used local fixtures/source checks; no media files or production records were changed.

## 329. Follow-up — make the general media gallery safe and consistent

- The general media overview displayed zero assets when its recursive scan failed, while the folder gallery could terminate on iterator/stat errors. Both screens now show explicit unavailable states, avoid misleading zero totals, and skip symbolic links while scanning.
- Gallery deletion used the browser's raw `confirm()`, accepted any truthy API success value, and left asset/storage/folder counts stale after removal. It now uses the shared styled confirmation modal, requires HTTP success plus boolean `success: true`, fails closed if the modal or CSRF fetch helper is unavailable, and refreshes KPI and folder counts only after server confirmation. Clipboard fallback reports success only when the browser confirms the copy. The uploader now validates the response URL is same-origin and inside `/assets/images/uploads/` before presenting it as saved.
- Added regressions for scan failures, symlink handling, confirmation, strict responses, live metrics, clipboard results, and upload URL checks. Validation: admin catalogue dashboard regression (130 assertions), admin security suite (1,272/1,272), admin comprehensive suite (181/181), PHP lint for the three media pages and changed test, extracted JavaScript syntax checks, and `git diff --check` pass. No media files or production records were changed.

## 330. Follow-up — connect published CMS pages to public rendering

- The CMS admin could save and mark records published, but saved `cms_pages` rows were not rendered anywhere on the public site, and the admin's view action only linked to an unrelated physical PHP page when its name happened to match the slug. The API also allowed an edit-only role to change a live page back to draft/archive even though the interface hid that control.
- Added `cms-page.php` to load only an exact `published` slug, return 404 for drafts/unknown pages and 503 when storage is unavailable, and render titles/body as escaped plain text with line breaks preserved. The admin now links published rows to this renderer; the sitemap lists only valid published CMS records. The editor labels its content as plain text to match rendering behavior. The API now requires a publish grant for unpublishing a live page as well as publishing one.
- Validation: CMS/marketing suite (133/133), Admin Security suite (1,272/1,272), Admin Comprehensive suite (181/181), API Security suite (296/296), PHP lint, `git diff --check`, and a SQLite renderer smoke test confirming published content is escaped and drafts return 404. Tests used local fixtures; no CMS or production records were changed.

## 331. Follow-up — isolate order admin links opened in new tabs

- Order drawer, invoice/packing/shipping document, and customer ledger actions opened new tabs without `rel="noopener noreferrer"`. Added the relationship to each new-tab link so the destination cannot access the originating admin tab through `window.opener`.
- Added a regression assertion covering all nine new-tab links in the order admin components. Validation: payment admin suite (157/157), order status/document assertions, PHP lint for changed components and test, and `git diff --check` pass. No order data was changed.

## 332. Follow-up — remove a historical credential literal from repository text

- A legacy audit note and migration-runner test repeated a historical default admin password in cleartext. Redacted it in the note and changed the test to detect hard-coded initial-admin password assignments generically. The local `.env` remains ignored by Git; this does not rotate any credential that may still be active.
- Validation: migration runner safety checks (36/36), PHP lint, repository scan confirms no remaining references to that historical literal, and `git diff --check` pass. No credential values were printed or changed by this fix.

## 333. Follow-up — repair social channel persistence and unsafe preview links

- `ContentManager::createSocialChannel()` wrote `channel_key` and `created_at` columns that are absent from the existing `social_channels` table, so real database creates failed even though demo/mock tests could pass. The editor also offered an inactive state on create but the writer always saved active. The writer now uses the persisted `platform` key, maps it to the editor's channel key, persists the selected status, and has a compatible `handle` column migration; updates use portable `CURRENT_TIMESTAMP`.
- Social channel create/update now validate field types, bounds, order/status values, and public HTTP(S) URLs. URL values with script schemes or embedded credentials are rejected, unsafe legacy URLs are suppressed from the returned link, and the admin shows no preview for invalid saved URLs. The delete flow now uses an accessible styled dialog rather than a browser prompt.
- Also added `rel="noopener noreferrer"` to the remaining audited new-tab links and constrained Developer Route Map preview targets to safe local paths.
- Validation: Marketing/CMS suite (139/139), API Security suite (296/296), Payment Admin suite (157/157), Admin Comprehensive suite (181/181), migration runner safety (37/37), PHP lint, `git diff --check`, and a source scan finding zero unisolated `_blank` links. SQLite fixtures exercised create/update/status and unsafe-URL handling. Migration was not run on production; no production content or order records were changed.

## 334. Follow-up — fail closed on B2B deletion and repair reseller quick-order MOQ handling

- Reseller CRM, address-book, and follow-up deletion could reach the API without a confirmation dialog if the shared modal helper was missing. Reseller, retailer, and wholesale address deletion plus reseller CRM/reminder deletion now stop and show an error when confirmation is unavailable.
- The reseller quick-order reset referenced an undefined product and redeclared quantity elements. Reset now clears product pricing and restores quantity one; selecting a product applies its configured minimum order quantity and raises an undersized quantity before profit calculation.
- Added regressions for missing-confirmation behavior and the reset/product-change paths. Validation: full PHPUnit (165 tests, 1,043 assertions), comprehensive application suite (386/386), B2B API security, changed portal ESLint (zero errors; legacy warnings remain), Node syntax checks, PHP lint, and `git diff --check` passed. No customer, order, or production data was changed.

## 335. Follow-up — require styled confirmation for admin account and session changes

- Staff status changes, permanent account deletion, and single/all-other session revocation used raw browser confirmation. These actions now use the shared styled dialog and fail closed if it is unavailable. A shared request sender prevents duplicate in-flight actions and accepts success only when both the HTTP response and API result confirm it.
- Added regressions for the confirmation provider, fail-closed behavior, response handling, action coverage, and script load order. Validation: full PHPUnit (167 tests, 1,062 assertions), Admin Security suite (1,272/1,272), Admin Comprehensive suite (181/181), B2B API security, ESLint (zero errors; existing warnings remain), Node syntax, PHP lint, and `git diff --check` passed. No staff account or session was changed by the tests.

## 336. Follow-up — isolate customer cart and wishlist ownership and recover interrupted DDL

- Storefront cart and wishlist data shared unscoped browser keys across signed-in accounts. Added a synchronous owner bootstrap that archives each account's own data, quarantines unowned legacy data, and promotes a guest cart only when its guest ownership was explicitly recorded. Storefront sync verifies the server session identity before uploading or clearing a cart; mutation endpoints reject stale-owner headers with HTTP 409. Wishlist writes use the same stale-session precondition.
- The admin notification feed and single-item read updates could reach records belonging to other recipients. Reads and updates now include the authenticated admin recipient and exclude customer notifications.
- Product CSV imports now reject SKUs longer than the catalog's 40-character limit before `ProductCatalog` can truncate or change the submitted identifier.
- The customer credit-receipt index was part of a non-idempotent migration. Moved it to a metadata-guarded migration so a retry after successful DDL but before writing the migration ledger can continue safely.
- Added browser-owner and migration-recovery regression coverage. Validation: API Security suite (339/339), migration runner safety (45/45), customer management (87/87), cart/checkout/stock safety (39/39), JavaScript unit tests (6/6), and GitHub desktop/mobile Playwright (78/78) passed. No production account, cart, notification, catalog, or database rows were changed.

## 337. Follow-up — restore order-ledger export and JSON UPI verification

- The customer-ledger Excel export referenced an undeclared `order` variable and stopped before creating a download. It now resolves the saved order from the current page context and renders the saved customer tier, with a truthful “Not recorded” fallback.
- Manual UPI verification checked CSRF against form fields before decoding JSON, rejecting valid JSON clients whose CSRF token was in the request body. It now decodes and merges the request body before CSRF validation, reuses the validated payload, and bounds order number input to the 50-character schema limit.
- Added VM-backed export tests for saved and missing account-tier data, an API security regression for JSON CSRF ordering, and a CI step that runs all JavaScript unit tests.
- Validation: JavaScript unit tests (6/6), API Security suite (339/339), Payment Admin suite (172/172), Admin Master route audit (403 admin files; zero missing links or API references), and GitHub desktop/mobile Playwright (78/78) passed. CodeQL, Trivy, Scorecard, frontend quality, PHP/API, and deployable-artifact workflows passed. No live payment was verified and no production order was changed.

## 338. Follow-up — normalize customer state values across profile and address forms

- New customer creation stored abbreviations such as `GJ` in both the customer profile and its default address, while address editing offered full names such as `Gujarat`. The saved address then reopened with no selected state and failed required-field validation. The profile editor also had only eight state choices.
- Added one shared list of all Indian states and union territories using full names as saved values. New and existing profile forms now use that list, legacy two-letter/GST codes map to the matching state, and address editing preserves unknown historical values instead of silently clearing them.
- Validation: customer-management suite (88/88), shared-option render check (36 choices and `GJ` → Gujarat), PHP lint, focused ESLint, and `git diff --check` passed. Tests used local fixtures; no customer address was changed.

## 339. Follow-up — preserve inactive inventory during product edits

- The product form submits sellable variants only, but the server treated every omitted row as a deletion. An inactive variant with stock or order history therefore blocked unrelated title/metadata saves.
- Variant reconciliation now preserves omitted non-active rows and their stock/history. Product stock reductions also count those preserved units, existing safeguards still reject removal of an active variant with stock, and inactive variants remain hidden from public product data.
- Validation: ProductCatalog suite (44 tests, 296 assertions), full PHPUnit (262 tests, 1,621 assertions), and `git diff --check` passed. The SQLite regression reproduces an inactive stocked row through an unrelated product edit and verifies aggregate-stock protection; no production inventory was changed.

## 340. Follow-up — reserve the canonical Brand Story URL

- CMS accepted `/about-us` even though the storefront route is rendered by the separate About editor. This could create duplicate or misleading public content, a duplicate sitemap entry, and a bulk-publish path that republished a legacy row after it had been archived.
- CMS creation and publishing now reject that reserved slug while legacy records can still be archived. Bulk publish skips it, its query route redirects to `/about-us`, the admin list points to the dedicated page, and the sitemap omits the duplicate entry.
- Validation: API Security suite (340/340), CMS/marketing suite (157/157), Admin Comprehensive suite (181/181), Admin Master route audit (404 admin files; zero missing links/API references), shipping suite (113/113), JavaScript unit tests (6/6), PHP lint, focused ESLint, and full PHPUnit passed. Isolated SQLite tests covered create rejection, legacy archival, and bulk publishing; no live CMS record was changed.

## 341. Follow-up — verify Cashfree captures against actual payment details

- The Cashfree webhook preferred the signed order total over the signed payment amount. Cashfree documents successful payment payloads where an individual payment amount is less than its order amount. This could mark an underpaid order as paid and decrement stock.
- Cashfree success events now verify and record the payment object's amount and currency. Failed attempts retain their payment details while the provider order is matched against the saved full order amount. An order-only event may use the order amount; an incomplete payment object fails closed. Added regression tests and corrected the API reference.
- Validation: Payment Admin suite, PaymentManager PHPUnit, changed-file PHP syntax checks, Prettier for `API.md`, and `git diff --check` pass. Local provider-shaped payloads were used; no live payment or production order was accessed.

## 342. Follow-up — limit FTPS manifests to tracked project files

- The FTPS helper could include untracked files under selected deploy directories and followed file symlinks. A local secret or test artifact could therefore enter the upload manifest.
- Deployment manifests now contain only Git-tracked regular files whose resolved path stays inside the repository. Added a regression test and a CI step for tracked/untracked and symlink cases.
- Validation: deployment manifest safety test, Python syntax compilation, deployment dry run, changed workflow formatting, and `git diff --check` pass. No production upload was attempted because FTPS credentials are not configured.

## 343. Follow-up — preserve and reconcile signed partial Cashfree captures

- The real Cashfree endpoint previously rejected a correlated partial capture without retaining its signed payment evidence and returned HTTP 202, causing provider retries without changing the result.
- The endpoint now records correlated capture evidence and acknowledges it after durable storage. It keeps the order pending and stock unchanged for mismatched amounts/currencies or any additional capture from this or another gateway; payment reconciliation surfaces the unpaid capture for operator review. The saved order check still finds the original full-order attempt after partial rows are added. Storage failures remain retryable.
- Added a loopback endpoint regression with temporary SQLite data for partial and follow-up captures, cross-gateway capture, full capture, payment reconciliation, and replay. Candidate Quality runs the integration suite with SQLite enabled.
- Validation: Cashfree webhook integration suite (6/6), Payment Admin suite (198/198), API Security suite (388/388), full PHPUnit (289 tests / 1,783 assertions), PHP syntax checks, Prettier, and `git diff --check` pass. No live provider or production records were accessed.

## 344. Follow-up — verify Cashfree event recovery after transient settlement failure

- The endpoint rolls back failed capture settlement and marks the webhook event failed so the provider can retry, but prior endpoint coverage only exercised successful replay.
- Added a real HTTP regression that forces one SQLite order-payment update to fail. The first signed delivery returns retryable HTTP 503 without retaining a capture; after removing the fixture fault, the same event is reclaimed and settles exactly once with a processed webhook record.
- Validation: Cashfree webhook integration suite (8/8), PHP syntax check, and `git diff --check` pass. No production records or provider credentials were used.

## 345. Follow-up — preserve expense idempotency keys across page reloads

- The operating-expense form kept its retry key only in page memory. After a successful ledger commit with a lost HTTP response, a refresh generated a new key and could record a duplicate expense or reversal.
- The form now stores only a random idempotency key and SHA-256 payload fingerprint in session storage, so matching retries after reload use the original key. Changed payloads rotate to a new key, successful responses clear the key, and unavailable secure storage fails closed before sending a mutation.
- Added JavaScript regression tests for reload recovery, payload normalization and changes, reversal scoping, cleanup after confirmed success, and unavailable session storage.
- Validation: expense idempotency JavaScript suite (4/4), operating-expense ledger suite, admin security suite, full JavaScript unit suite, PHP syntax, and `git diff --check` pass. No production ledger rows were changed.

## 346. Follow-up — store receipt suppliers as structured inventory evidence

- Stock-in collected supplier/consignor text, but only placed it inside the reason string, preventing dependable supplier-level receipt searches and exports.
- Added an optional supplier field on inward inventory-ledger rows, validated it in the API, included it in retry identity, and exposed it in the admin ledger and CSV. The migration is idempotent and stock changes fail closed if a supplier-bearing receipt reaches a database without the column. Existing free-text history is not transformed.
- The field remains receipt evidence; it does not create an inventory valuation, COGS, or profit calculation.
- Validation: Inventory Ledger and API Security suites, changed-file PHP syntax checks, migration regression wiring, and `git diff --check` pass. Tests use local fixtures; no production rows were changed.

## 347. Follow-up — include structured suppliers in inventory ledger search

- The inventory search covered SKU, reason, reference, and product title. An API receipt with a supplier column value but no supplier text in its reason was therefore not searchable by supplier.
- The ledger and pagination count now search the structured supplier field when available, and the admin label states that supplier is searchable. The query remains compatible with older schemas that have not yet applied the migration.
- Validation: Inventory Ledger suite (77/77), including supplier search/count and legacy-schema fallback, PHP syntax, and `git diff --check` pass.

## 348. Follow-up — make database backups consistent and prove restore in candidate CI

- Snapshot creation streamed tables without a shared database read view, so concurrent writes could be captured at different moments. Existing checks inspected file structure but did not restore a real generated snapshot.
- Backup creation now refuses database views and non-InnoDB tables, and reads all table data within one read-only `REPEATABLE READ` transaction. Failure rolls back and removes the partial archive.
- Added a candidate-only MySQL integration that creates a real snapshot, checks its hash, changes a fixture value, restores the archive, and confirms the saved value returns. The guard requires the explicit testing mode and candidate/test DB name.
- Validation: backup safety suite (19/19), PHP syntax checks, workflow formatting, and `git diff --check` pass. The MySQL round-trip runs in Candidate Quality; production data was not accessed.

## 349. Follow-up — refuse snapshots that omit programmable database objects

- Table-only dumps do not preserve triggers, stored procedures/functions, or scheduled events. A backup could therefore look structurally valid while losing database behavior after restore.
- Snapshot creation now checks for triggers, stored routines, and scheduled events in the current schema and refuses to publish a partial archive when any are visible to the database account. Candidate MySQL integration coverage verifies each refusal path and then removes its temporary object before running the complete restore drill.
- Validation: backup safety suite, candidate-only MySQL integration, PHP syntax, workflow formatting, and `git diff --check`. No production database objects were accessed or changed.

## 350. Follow-up — require complete metadata visibility before snapshot checks

- MySQL object metadata is privilege-filtered, so a low-privilege account could otherwise receive zero trigger or routine rows despite objects existing under another definer.
- Snapshot creation now verifies direct schema/global grants for trigger and event metadata plus routine visibility before it reads tables. Restricted accounts fail with a clear configuration message before any backup file is opened. Candidate coverage checks the denial and confirms a fully privileged account detects objects created by the candidate administrator.
- Validation: backup safety unit and candidate-only MySQL integration. Production grants and database objects were not accessed or changed.

## 351. Follow-up — remove fake authentication from cURL examples

- The developer API registry generated Bearer-token cURL commands for session/admin endpoints, while the page correctly said developer API-key authentication was unavailable. These commands could not authorize requests and implied the registry's sample prefix was a working credential.
- Snippets are now generated only for public GET endpoints with no session or CSRF requirement. Restricted endpoints display a disabled cURL action, and direct snippet API requests return `unavailable` with a clear explanation. No fake bearer token is emitted.
- Validation: Developer & API Admin suite, PHP syntax, Prettier, and `git diff --check`. No API keys were created or used.

## 352. Follow-up — make public GET cURL examples executable

- The shipping registry advertised `calculate` as its action default, but the route accepts `check_pincode` and requires a pincode. The public GET cURL command omitted those values and returned HTTP 400.
- Generated examples now include required parameters only when safe scalar sample defaults are registered. Shipping metadata now matches the route and provides the sample pincode. Required-parameter endpoints without safe examples are not offered a cURL command.
- Validation: Developer & API Admin suite (79/79), changed-file PHP syntax, Prettier, and `git diff --check`. No live shipping request or production data was used.

## 353. Follow-up — reject trailing data in Cashfree HMAC timestamps

- The Developer HMAC sandbox validated Cashfree timestamps with a pattern whose `$` anchor can match before a final newline in PHP. That could produce a header sample containing extra timestamp data.
- Timestamp validation now uses an absolute end anchor. The API regression confirms a trailing newline is rejected as an invalid timestamp.
- Validation: Developer & API Admin suite (80/80), Shipping Admin suite (115/115), changed-file PHP syntax, Prettier, and `git diff --check`; no webhook or provider request was sent.

## 354. Follow-up — verify Cashfree API payment currency against the saved intent

- Client-return verification checked the provider payment amount but ignored its `payment_currency`, then committed the capture using a hardcoded `INR`. That could misrecord a matching-amount capture in a different currency as INR.
- Verification now matches Cashfree's returned payment currency to the persisted intent and threads that verified value through capture reconciliation. Missing, malformed, padded, and different currencies are rejected.
- Validation: PaymentManager PHPUnit (20 tests/134 assertions), Payment Admin suite (198/198), changed-file PHP syntax, Prettier, and `git diff --check`; no live provider requests were made.

## 355. Follow-up — scan Cashfree attempts for the saved successful payment

- Cashfree's order-payment lookup returns transaction attempts for an order. Client-return verification previously stopped at the first `SUCCESS` transaction if its amount or currency differed from the saved intent, even when a later successful attempt matched the saved order.
- Verification now scans the payment list for a successful attempt matching the exact persisted amount and currency. If the client supplies a payment ID, verification stays pinned to that ID; failed, partial, malformed, or mismatched attempts are skipped.
- Validation: PaymentManager PHPUnit (20 tests/142 assertions), full PHPUnit (289 tests/1,802 assertions), Payment Admin suite (198/198), Cashfree webhook integration (8/8), changed-file PHP syntax, Prettier, and `git diff --check`; no live provider requests were made.

## 356. Follow-up — return retryable statuses for payment-provider failures

- Provider lookup failures were returned as HTTP 400/409 even when server credentials were unavailable, the request timed out, or the provider throttled/failed. That confused retryable infrastructure errors with a permanent payment mismatch.
- Razorpay and Cashfree verification now map unavailable credentials and transient provider/transport failures to HTTP 503, malformed upstream success payloads to HTTP 502, and genuine payment/order conflicts to HTTP 409. Error responses do not include raw provider payloads.
- Validation: PaymentManager PHPUnit (21 tests/150 assertions), full PHPUnit (290 tests/1,810 assertions), Payment Admin suite (198/198), API Security suite (388/388), Cashfree webhook integration (8/8), changed-file PHP syntax, Prettier, and `git diff --check`; no live provider requests were made.

## 357. Follow-up — distinguish dashboard query failures from empty data

- Dashboard aggregate and row-set fallbacks could make failed reads look like a genuine zero or empty result. The browser order list also treated a connected database as proof that its order query succeeded.
- The dashboard now tracks per-query read status, shows an incomplete-data alert, renders unavailable order totals/pipeline counts and sales analytics as `N/A`, and only shows empty-order messages after a successful order-list read. The admin cURL suite now tests the canonical public health endpoint and verifies that its example does not invent credentials.
- Validation: dashboard regression (134/134), comprehensive admin suite (181/181), full PHPUnit (290 tests/1,810 assertions), full PHP lint (2,247 files, 0 syntax errors), changed-file PHP syntax checks, Prettier, and `git diff --check`. No production database was accessed or changed.

## 358. Follow-up — hide refund follow-up totals when reconciliation is unavailable

- The refund ledger showed row-level settlement as unavailable when payment evidence could not be read, but pending/gateway/credit follow-up KPIs and counts remained zero. This could suggest there was no follow-up work while the source ledger was unknown.
- Refund follow-up totals and corresponding counts now require successful order, payment-ledger, and reconciliation reads. The UI displays an em dash while any dependency is unavailable and retains zero only for a confirmed empty result.
- Validation: Payment Admin suite (199/199), changed-file PHP syntax, and `git diff --check`. No production refund records were accessed or modified.

## 359. Follow-up — distinguish an unavailable customer directory from an empty one

- The customer list JavaScript received customer rows but not the query read status. A failed database read could therefore look like a verified empty directory and invite the admin to add a duplicate customer.
- The page now serializes the read status and renders an unavailable-data message with reload action on failure. It shows the add-customer action only after a successful empty read.
- Validation: Customer Management suite (100/100), changed-file PHP syntax, and `git diff --check`. No customer records were changed.

## 360. Follow-up — keep captured payment evidence durable through inventory failures

- Gateway verification and Cashfree webhook settlement previously allowed order or inventory errors to roll back a provider-confirmed capture. That could hide a real charge and permit a second payment attempt.
- Razorpay/Cashfree verified captures now commit before a separate atomic order-and-inventory settlement. Cashfree webhook retries keep one capture row; customer verification surfaces pending reconciliation without claiming a completed order, and checkout leaves the cart intact.
- Validation: PaymentManager PHPUnit (22 tests/164 assertions), Cashfree webhook integration (8/8, including transient settlement retry), Payment Admin suite (200/200), changed-file PHP syntax, and `git diff --check`. No provider or production data was used.

## 361. Follow-up — paginate WhatsApp broadcast audience links

- Both WhatsApp audience routes previously stopped after the first 500 contacts without returning the total or a continuation signal. Larger audiences could not be fully reviewed or linked, while the page had no way to distinguish a complete list from a truncated one.
- The standalone and legacy routes now accept a bounded page number and return a deterministic 500-contact page with `total_count`, `page`, `limit`, and `has_more`. The broadcast page loads one page at a time, reports loaded versus total contacts, and allows retrying a failed page. It escapes displayed names and creates `wa.me` links only for validated phone numbers; automated Cloud API dispatch remains unavailable.
- Validation: WhatsApp audience/API suite (12/12), WhatsApp admin suite (48/48), API security suite (394/394), PHP syntax checks, and inline JavaScript syntax check passed. GitHub Candidate Quality, CodeQL, Trivy, Scorecard, and release-management workflows passed for commit `392616c`. Tests used local fixtures; no campaign was sent and no production customer records were changed.

## 362. Follow-up — mask non-string and normalized integration secrets

- Integration config output only masked string values whose key names matched separator-specific spellings. Numeric JSON tokens and camel-case names such as `apiKey`, plus credential and authorization fields, could therefore survive into an admin API response.
- Secret-key checks now normalize separators and case, recognize credential and authorization fields, and mask every non-empty value type while retaining non-secret settings. The integration SQLite test now uses the current PDO SQLite function API when available to avoid a PHP 8.5 deprecation.
- Validation: Integration Admin suite (168/168), API security suite (394/394), changed-file PHP syntax, and `git diff --check` passed. SQLite fixtures used synthetic secrets; no live integration credentials or provider calls were used.

## 363. Follow-up — require explicit WhatsApp marketing consent

- WhatsApp broadcast audiences previously included every active customer with a phone number, with no customer-facing opt-in or durable opt-out record. The account page now lets signed-in active customers explicitly opt in or out; decisions are stored as append-only events, and an absent event means unknown rather than consent.
- Both audience endpoints and the Broadcast Studio counts now include only customers whose latest recorded decision is `opted_in`. Missing consent storage returns an unavailable response, so the system does not silently fall back to a permissive audience. Provider dispatch remains unavailable; the change governs manually generated individual links.
- Validation: API security suite (396/396, including 503 fail-closed checks for both routes without the ledger), WhatsApp audience/API suite (12/12), WhatsApp admin suite (49/49), customer management suite (100/100), migration safety suite (52 checks), admin route/module audit (407 admin files and 88 APIs; no missing links or API references), changed-file PHP lint, account inline JavaScript syntax, and `git diff --check`. Tests used synthetic local fixtures; no campaign, customer data, or provider request was sent.

## 364. Follow-up — label sales analytics as recorded order value

- The Sales & Channel report summed saved non-cancelled order totals but called them “invoiced sales,” “gross sales invoiced,” and “real-time revenue.” The underlying records do not prove an invoice was issued, the payment was collected, or the order was not refunded.
- Updated the page copy and KPI/table headers to say “recorded order value,” clarify that the totals can include unpaid or refunded orders, and use order date/order-value-share terms. Added a regression assertion against the unsupported claims.
- Validation: Reports Admin suite (283/283), API security suite (396/396), changed-file PHP syntax checks, and `git diff --check` passed. Synthetic report fixtures only; no production financial data was accessed or changed.

## 365. Follow-up — use exact inclusive report date windows

- The shared `7d` and `30d` report ranges subtracted seven or thirty dates and then included the current date through end-of-day, so the displayed “Last 7 Days” and “Last 30 Days” filters actually spanned eight and thirty-one calendar dates.
- Start dates now subtract six and twenty-nine dates, respectively. Added a regression assertion that both filters include exactly the advertised number of calendar dates; this also corrects shared order, payment, shipping, and expense report windows.
- Validation: Reports Admin suite, changed-file PHP syntax, and `git diff --check` passed. Tests use the local application timezone and synthetic fixtures; no production data was accessed or changed.

## 366. Follow-up — preserve date ranges in channel CSV exports

- The Sales report’s on-screen data followed the selected date range, but each per-channel CSV link omitted it. The export API defaults an omitted range to `all`, so a filtered report could download all-time data.
- Channel CSV links now carry the active validated range. Added a regression assertion that prevents the selected filter from being dropped.
- Validation: Reports Admin suite, changed-file PHP syntax, and `git diff --check` passed. Synthetic fixtures only; no production report data was exported.

## 367. Follow-up — paginate the failed-notification queue

- The failed-message console showed only the manager's default 100 rows, but used that page length as the queue total. Queues with more than 100 failed records were silently truncated, and the API offered no offset, total, or continuation metadata.
- Added a filtered failed-record count, bounded 100-row admin pages, visible page totals and navigation, and API `total_count`, `offset`, `limit`, and `has_more` fields. Demo batch retry now describes the rows visible on the current page.
- Validation: Notification Admin suite (104/104), Reports Admin suite (285/285), API security suite (397/397), changed-file PHP syntax, and `git diff --check` passed. A 205-row SQLite fixture verifies full coverage across three manager and API pages; no production notification data or providers were touched.

## 368. Follow-up — exclude generated build snapshots from source lint

- The local PHP lint crawler included the ignored `build/` packaging snapshots, scanning 2,250 PHP files instead of the 681 project PHP files. Those snapshots contributed 1,569 duplicate/generated PHP files and made a full local lint take about 151 seconds.
- The linter now excludes the generated `build/` directory. The current source inventory and admin/API counts above were refreshed from tracked files; generated release artifacts remain covered by their dedicated package-safety checks.
- Validation: full PHP lint after the exclusion (681 files, 0 syntax errors), admin route/API/layout audit (407 admin PHP/JS files and 88 APIs; no missing links or responsive signals), and `git diff --check` passed.

## 369. Follow-up — add baseline CSP restrictions to root responses

- API JSON responses already had a restrictive CSP, but root HTML responses had no CSP header. Existing pages use inline scripts, so a blanket `default-src` or `script-src` policy would block current functionality before the nonce migration is ready.
- The root Apache header config now appends `object-src 'none'`, `base-uri 'self'`, and `frame-ancestors 'self'`. These restrictions prevent plugin/object loads, cross-origin base URL injection, and cross-origin framing while preserving the current script/style behavior. The API endpoints continue to define their stricter response policy in `api/cors.php`.
- Validation: API security suite (398/398), full PHP lint (681 files, 0 syntax errors), and `git diff --check` passed. Apache header delivery still requires staging verification; no production server was accessed.

## 370. Follow-up — deny direct HTTP access to shared PHP partials

- The root rewrite guard already denied direct requests to internal source, configuration, test, and documentation directories, but omitted `Shared/`, which contains server-side storefront partials and helper scripts. A direct request could render a partial outside its intended page context.
- Added `Shared` to the same case-insensitive forbidden-directory rule. Filesystem `include` and `include_once` calls are unaffected because Apache rewrite rules only apply to HTTP requests.
- Added API security regression coverage for the deny rule. Validation: API security suite (399/399), full PHP lint (681 files, 0 syntax errors), changed test-file syntax, and `git diff --check` passed. Candidate Quality, MySQL-backed Playwright, and artifact checks passed after the code change; live Apache response behavior still requires staging verification.

## 371. Follow-up — remove the stale deployment archive with embedded literals

- A tracked September deployment ZIP bundled an old `api/db_health.php` containing hard-coded access literals; archived source comments confirmed those literals had been public. The archive was not the supported release path: CI builds fresh release ZIPs under ignored `dist/`.
- Removed the stale archive from the current tree and added a specific ignore rule so it cannot be accidentally recommitted. The source tree remains the deployable project; generated release artifacts continue through the verified package workflow.
- On 2026-12-22, rewrote the affected GitHub branch histories and aligned the local `main` and `fix/v8-release-gates` branches. The current local refs and all GitHub branch heads no longer reach the ZIP. GitHub-owned closed PR refs #13, #14, #15, #16, and #19 still reach it; removing those hosted refs requires GitHub Support. No support request has been sent.
- Validation: deploy ZIP builder suite (7/7), Cashfree webhook integration suite (8/8), `.gitignore` matches the removed archive name, and `git diff --check`. After the history rewrite, Candidate Quality, CodeQL, Trivy, OpenSSF Scorecard, and Release Please completed successfully; the Candidate Quality jobs for PHP/API tests, MySQL-backed Playwright, dependency audit, frontend quality, and deploy artifact all passed. GitHub secret scanning reports 0 active alerts. A scoped scan of the current tree found no GitHub PAT, Cloudflare token, AWS access key, or Stripe secret patterns; the Razorpay-shaped match is confined to a test fixture. Rotate any credentials embedded in the archive. **Historical exposure remains until GitHub purges the closed PR refs and affected credentials are rotated.**
- Auth-router namespace and Cashfree capture findings from the September matrix are fixed in the current code. Cashfree integration tests pass 8/8; broad CI covers authentication routes. Remaining historical rows are marked as requiring revalidation rather than reported as current findings.

## 372. Follow-up — apply saved warehouse origin to the shipment address sheet

- Shipping settings saved the warehouse street, city, state, and PIN, but the printable internal shipment address sheet read only `BUSINESS_ADDRESS` from the environment. Admin edits therefore did not appear on the sheet.
- Added a shared dispatch-origin loader that reads the saved settings, formats the address, includes only a valid six-digit Indian PIN, and falls back to the environment address when no saved origin is available. The label continues to escape all displayed values and remains clearly identified as an internal address sheet, not a carrier label.
- Validation: Shipping Admin suite (119/119), PHP syntax checks, PHPStan on the changed service and pages, PHP CS Fixer on the new service, and `git diff --check` passed. Fixtures used local SQLite data; no production settings or shipment data were read or modified.

## 373. Follow-up — make the preferred courier setting visible without implying a booking

- `default_courier` was editable in Shipping Settings but had no current consumer, while its label claimed it was printed on dispatch notices. This could make an admin setting appear saved and operational when it was not.
- The setting is now described as an optional preference and shown as an escaped suggestion in the order-status dialog. The actual carrier field remains empty until staff enters the carrier that issued the AWB; neither the saved preference nor the dialog books a shipment.
- Validation: Shipping Admin suite (120/120), order status regression suite, PHP syntax checks, PHPStan, and `git diff --check` passed. Tests use local fixtures; no shipment or carrier API was used.

## 374. Follow-up — keep the shipping address-sheet API aligned with saved origin settings

- The printable admin sheet used saved warehouse settings after Section 372, but the `generate_label` API response still returned `BUSINESS_ADDRESS` directly from the environment. Consumers of the JSON endpoint could therefore show a different dispatch origin from the admin page.
- The API now uses the same dispatch-origin loader as the printable page, so saved warehouse fields and the environment fallback resolve identically. Carrier labels and bookings remain unavailable and are not implied by this endpoint.
- Validation: Shipping Admin suite (121/121), PHP syntax checks, PHPStan, and `git diff --check` passed. Tests use local SQLite settings; no production orders or carrier service were accessed.

## 375. Follow-up — render saved legal business details in the order summary

- Company & Legal Profile settings were saved, but the printable order summary hard-coded “GSTIN: Not recorded” and fixed support contact details. Saved legal name, GSTIN, address, and support contacts therefore did not appear on the document.
- Added a shared company-profile loader that prefers saved settings and uses environment values only when the setting row is absent; explicitly cleared fields stay “Not recorded.” The summary now displays escaped legal identity, registered address, GSTIN, and saved support contacts while retaining an explicit “not a tax invoice” label. PAN is not included in the printout. Company Settings now describes this current use without claiming statutory invoice generation.
- Validation: order-status/document regression suite, Shipping Admin suite (121/121), PHP syntax checks, PHPStan, PHP CS Fixer on the new service, and `git diff --check` passed. Tests used local SQLite fixtures only.

## 376. Follow-up — render the saved store identity in the storefront header

- General Store Settings allowed admins to save `store_title` and `store_tagline`, but the storefront header displayed only the DT monogram image and never consumed either value.
- Added a shared brand-settings loader and wired the desktop header to display the saved title and tagline beside the logo. The compact mobile header keeps the logo only, while its accessible label, image alt text, and hover title use the configured identity. Values are HTML-escaped before output and use documented defaults when saved fields are blank or unavailable.
- Validation: settings schema/CSRF suite, PHP syntax checks, PHPStan, and `git diff --check`. Tests use local SQLite settings fixtures; no production settings were accessed or changed.

## 377. Follow-up — apply the configured order prefix to new orders

- General Store Settings exposed an order-number prefix, but `OrderManager` ignored it and generated every new order with a hardcoded `DT-ORD-` prefix.
- New order IDs now read the saved prefix, validate it against a bounded alphanumeric/hyphen/underscore format, and append a random 16-character suffix. The settings API rejects unsafe prefixes, and the editor documents the accepted format. Existing orders and explicitly supplied order numbers are not rewritten.
- Validation: Settings schema/CSRF suite (31/31), OrderManager PHPUnit suite, API security suite (399/399), PHP syntax, PHPStan, and `git diff --check`. Tests use local SQLite fixtures; no production order data was accessed or changed.

## 378. Follow-up — keep the saved brand name consistent across settings and metadata

- The dashboard could prefer a stale legacy `site_name` over the canonical `store_title`; the General Settings editor and storefront header read `store_title`, while homepage, shop, and product social metadata used a hardcoded brand name.
- The settings API now mirrors either accepted brand-name key to both keys and rejects conflicting values. General Settings, the dashboard, the storefront header, and Open Graph site-name fields now resolve the canonical saved title with a legacy `site_name` fallback; rendered metadata remains HTML-escaped.
- Removed redundant nullable product-list fallbacks flagged in the same PHPStan pass so the updated storefront pages analyse cleanly.
- Validation: Settings schema/CSRF suite (35/35), API security regression suite (399/399), OrderManager PHPUnit suite (31/31), PHP syntax checks, PHPStan (0 errors), and `git diff --check`. Tests use local settings fixtures; no production brand profile was read or changed.

## 379. Follow-up — use the saved default WhatsApp number on public contact links

- General Store Settings and the admin dashboard saved `whatsapp_number`, but public Contact, About, Shipping, and footer links read only the separate `contact_whatsapp_hotline` CMS key. The General page also mislabeled `support_phone`, which is used in order summaries, as the public WhatsApp field.
- General Settings now exposes both the order-summary support phone and the default WhatsApp number as separate fields. Public contact links prefer the explicit Contact CMS hotline and fall back to the saved General WhatsApp number; the CMS editor labels that override. A shared resolver produces the display value and `wa.me` target consistently across public pages and the footer.
- Validation: Settings schema/CSRF suite (38/38), API security suite (399/399), PHP syntax checks, PHPStan (0 errors), and `git diff --check`. Tests use local number fixtures; no messages were sent and no live contact settings were accessed.

## 380. Follow-up — use current store identity and support details on the maintenance splash

- The public maintenance splash still read legacy `app_name`, `store_phone`, and `store_whatsapp` values even though General Store Settings saves the canonical `store_title`, `support_phone`, and `whatsapp_number` keys. A configured Contact CMS hotline could also differ from the number shown on the splash.
- Maintenance branding now prefers the canonical saved store title, then legacy names; support phone prefers the current support field with a legacy fallback; and WhatsApp prefers the Contact CMS override, then the current General setting, then the legacy key. WhatsApp links use digits-only targets, rendered text is HTML-escaped, external tabs use `rel="noopener noreferrer"`, and safe defaults remain available.
- Validation: maintenance resolver tests (3 tests, 14 assertions), complete PHPUnit suite (299 tests, 1,862 assertions), SystemManager cache/cron/re-auth/log safety scripts, PHP syntax, PHPStan (0 errors), and `git diff --check`. All test data was local; no live maintenance mode or contact details were changed.

## 381. Follow-up — use saved General support email on public contact surfaces

- General Settings saved `support_email`, and the company-profile reader used it for printable order summaries, but public Contact and footer email links only read the separate `contact_support_email` CMS key. Leaving the CMS field blank therefore ignored the configured General support address.
- Added shared email and WhatsApp resolvers so a valid Contact CMS override wins and the General value remains the fallback. Contact and footer display saved General support email; the CMS editor now shows only actual override values and explains the General default, so saving an unrelated CMS field does not freeze the current fallback into an override. The settings API trims and validates support, contact-support, and wholesale email values before persistence.
- Validation: settings schema/CSRF suite (43/43), API security suite (400/400, including invalid-email writes), CMS/marketing suite (208/208), complete PHPUnit suite (299 tests, 1,862 assertions), PHP syntax checks, PHPStan (0 errors), and `git diff --check`. Fixtures were local; no public email was sent and no live contact setting was changed.

## 382. Follow-up — render and validate the configured maintenance ETA

- The Maintenance Mode editor persisted an ETA and told admins that blank hides a public countdown, but the public maintenance splash never read or rendered that saved value.
- The public page now parses the admin's datetime-local value as Asia/Kolkata time, displays the estimated return, and updates a live days/hours/minutes/seconds countdown. Once the estimate passes it says work is ongoing; blank or malformed legacy values hide the block. API and service writes reject malformed ETA values, and the admin hint states the timezone.
- Validation: maintenance settings resolver tests (4 tests, 21 assertions), API security suite (401/401, including invalid ETA persistence rejection), complete PHPUnit suite (300 tests, 1,869 assertions), PHP syntax, PHPStan (0 errors), and `git diff --check`. No live maintenance mode was enabled or changed.

## 383. Follow-up — enforce Maintenance Mode on public storefront requests

- The maintenance service already had `checkRequestMaintenance()` and a 503 renderer, but no live public entry point called them. The admin toggle therefore saved successfully while the storefront stayed online.
- Added a shared request gate after session startup, wired it into the existing auth bootstrap, and explicitly loaded that bootstrap from the homepage, shop, and collection entry points that do not call `Auth::initSession()`. Public PHP storefront routes now return the maintenance splash with HTTP 503; admin, account recovery, APIs/webhooks, health, install/logout, and sitemap routes remain reachable. Admin sessions, configured IPs, and the secret bypass retain their existing behavior. The splash is no-store and its `Retry-After` uses the saved ETA when it is still in the future.
- The full PHPStan pass also exposed three nearby undefined/over-defensive variable checks in the customer profile and payment API error paths; those are now corrected.
- Validation: PHPUnit (304 tests, 1,903 assertions), API security suite (401/401), PHP syntax (690 files, 0 errors), PHPStan (0 errors), `git diff --check`, and direct local PHP HTTP-server probes (public route 503 with ETA/countdown and ETA-based `Retry-After`; admin/API and secret-bypass routes 200). No live maintenance setting was changed.

## 384. Follow-up — use saved WhatsApp settings in product media details

- The downloadable product details text queried `settings.setting_key/setting_value`, columns absent from the canonical schema (`key_name/value`). It also ignored the General WhatsApp number when the Contact-specific override was blank, so the details could show the hardcoded fallback.
- Added a canonical-schema loader to the shared public contact resolver. Product media downloads now show the Contact override first, then General WhatsApp, then the safe default; the text and JSON metadata share this value.
- Validation: settings/schema suite (46/46), complete PHPUnit suite (304 tests, 1,903 assertions), API security suite (402/402), PHP lint (690 files, 0 syntax errors), PHPStan (0 errors), and `git diff --check`. The resolver test uses the canonical SQLite `key_name/value` schema and confirms both Contact override priority and saved General fallback; no WhatsApp message was sent.

## 385. Follow-up — reject general settings with no runtime behavior

- The System Governance general-settings allowlist accepted `enable_registration`, `enable_reviews`, `enable_wishlist`, `enable_catalogue_mode`, `items_per_page`, and `debug_mode`, but repository-wide consumer tracing found no runtime code that reads these options. An administrator could therefore receive a successful save for a setting that did not change application behavior.
- Removed these six fields from the writable/readable section contract. Existing real profile and contact keys remain available for compatibility, while the separate General Store Settings editor continues to expose only its supported fields. The Settings overview now says currency and timezone are fixed instead of implying timezone can be changed there.
- Added unit and API regressions proving each unsupported key is rejected before persistence and added an assertion for the corrected overview copy.
- Validation: PHPUnit (305 tests, 1,914 assertions), settings/schema suite (47/47), API security suite, PHPStan (0 errors), PHP syntax checks, and `git diff --check`.

## 386. Follow-up — route system settings through their owning modules

- The legacy `api/system.php` settings writer accepted `general`, `mail`, `seo`, `b2b`, `payments`, `security`, and notification keys into the generic `settings` table even though the live editors persist through separate profile, integration, SEO metadata, pricing, payment gateway, and access-control owners. These writes could report success without changing the active configuration.
- Restricted the SystemManager settings contract to maintenance message, ETA, and IP allowlist fields. The legacy action name remains for the live maintenance form; other legacy write sections and section-specific reads now return `invalid_settings_section`. Existing database rows are not deleted, and the dedicated owner APIs and pages remain unchanged.
- Updated settings-shape and API regressions to cover every retired section, rejection before persistence, maintenance read failures, and the maintenance-only section shape.
- Validation: PHPUnit (305 tests, 1,919 assertions), API security suite (404/404), admin regression suite (181/181), settings/schema suite (47/47), PHPStan (0 errors), PHP syntax checks, and `git diff --check`.

## 387. Follow-up — stop claiming that system-log retention is active

- The System Logs page displayed the saved `log_retention_days` value as an active retention policy, but no system-log cleanup job consumed that setting. The generic Security settings writer is now retired, and no supported control configures automatic system-log retention.
- Removed the stale setting read and labeled the log viewer `Automatic retention: off`, with a tooltip that explains logs remain until an administrator flushes them.
- Added a settings/schema regression so the page cannot present the unenforced legacy value as active.
- Validation: settings/schema suite (48/48), API security suite, complete PHPUnit suite, PHPStan, changed-file PHP syntax checks, and `git diff --check`.

## 388. Follow-up — block inert schedules for cron jobs without handlers

- Cron toggle and manual-run paths already rejected jobs without executable handlers, but the schedule editor and `saveCronSchedule()` still accepted their schedule changes. Those saved values could never execute.
- Schedule updates now require an implemented handler in both the SystemManager service and API. The admin page hides the schedule editor for unsupported jobs and labels scheduling unavailable; supported job controls remain available.
- Added unit, API, and cron-surface regressions proving an unsupported job's schedule and next-run values stay unchanged.
- Validation: Cron schedule suite, API security suite, complete PHPUnit suite, admin regression suite, PHPStan, changed-file PHP syntax checks, and `git diff --check`.

## 389. Follow-up — let the protected maintenance setting turn maintenance off

- Maintenance activation accepted either `settings.maintenance_mode = 1` or an enabled legacy `feature_flags` row. The protected toggle changed only the settings row, so an enabled legacy row could keep the public gate active after an administrator selected Off.
- An explicit maintenance settings row now takes priority in both SystemManager and the public request gate; the feature flag is a fallback only when that setting is absent. The protected toggle also synchronizes an existing registry mirror while the effective state remains controlled by the settings row.
- Made the shared settings upsert use the active database driver's conflict syntax, then added service and public-gate regressions for explicit-off precedence, legacy fallback, and stale registry synchronization.
- Validation: PHPUnit, settings/schema suite, API security suite, admin regression suite, PHPStan, changed-file PHP syntax checks, and `git diff --check`.

## 390. Follow-up — refresh the customer phone-lookup read state

- `CustomerManager::getByPhone()` returned `null` for invalid input, missing records, unavailable storage, and SQL errors without updating the shared lookup status. A prior successful lookup could therefore leave `getLookupStatus()` reporting `found` after the current phone lookup failed.
- Phone lookups now set a fresh status on every path: `found`, `not_found`, `unavailable`, or `query_error`. Query exceptions are logged and marked as errors; address status is reset because phone lookup alone does not read the address table.
- Added regressions for found-to-missing, invalid, unavailable, and SQL-error transitions.
- Validation: focused CustomerManager tests, full PHPUnit suite, customer/admin regressions, PHPStan, changed-file PHP syntax checks, and `git diff --check`.

## 391. Follow-up — fail closed for retailer KYC storage and phone values

- Retailer KYC submission skipped persistence when customer storage was unavailable but still returned a successful queued-application response. New customer phone values were also inserted without the canonical Indian mobile normalization used by CustomerManager.
- KYC submission now rejects invalid phone values, persists normalized digits, returns HTTP 503 when storage is unavailable, and stops before writes when the existing-customer lookup fails. KYC status reads use the same normalized, state-aware lookup and no longer convert storage outages into a successful `unverified` response.
- Added endpoint regressions for invalid phones, unavailable storage, lookup errors, canonical saved values, restricted status responses, and saved KYC status reads.
- Validation: retailer KYC endpoint regressions, API security suite, full PHPUnit suite, customer/admin regressions, PHPStan, PHP syntax, and `git diff --check`.

## 392. Follow-up — complete retailer applications for existing retail customers

- Existing retail customers could submit retailer KYC and appear in the admin queue, but the review action changed only KYC/account status. A verified applicant stayed `type=retail` after approval and never received retailer pricing. Changing the role at submission would have granted the wrong access while review was pending.
- Added nullable `customers.requested_trade_type` and an idempotent migration. Retailer applications now preserve the retail role while recording the requested role. KYC verification validates the submitted GSTIN/PAN, and an explicit, audited admin approval atomically promotes the account to retailer and clears the request. Rejection closes the application while keeping the existing retail account active.
- Identity edits through the admin profile, customer self-service, and B2B tax profile now restart KYC review for a pending retailer application. They clear stale GST verification when the GSTIN changes and preserve retail access during review. The admin queue labels retailer applications clearly and offers application rejection without suspending the retail account.
- Added CustomerManager, Auth, API-security, admin, and migration regressions, including a real API test for promotion plus its durable role/status audit.
- Validation: PHPUnit (315 tests, 2,002 assertions), API security suite (417/417), admin regression suite (181/181), customer-management suite (100/100), retailer phone-identity suite (7/7), PHP syntax checks, and `git diff --check`.

## 393. Follow-up — enforce verified trade access in cart pricing

- The cart endpoint independently resolved a customer's role from `type` and `status`, without checking trade KYC. An active retailer or wholesale account with pending KYC could therefore receive trade pricing during cart recalculation, even though catalog and authenticated account guards require verified KYC.
- Cart pricing now uses the shared live-account role resolver, which checks active status, verified KYC, session credential freshness, and database availability. Pending or unverified trade accounts receive customer pricing; a newly approved retailer receives retailer pricing on its next request even when the browser still holds a retail session snapshot. Admin role-preview behavior remains unchanged.
- Added endpoint regressions for pending retailer denial and immediate approved retailer promotion, including the returned cart-owner scope.
- Validation: API security suite (418/418), PHP syntax checks, full PHPUnit suite, PHPStan, and `git diff --check`.

## 394. Follow-up — keep checkout and saved-order pricing on the same KYC role

- CheckoutManager resolved the signed-in customer's role from `type` and `status` only, while OrderManager independently required verified KYC before accepting a trade channel. For an active trade account whose KYC became pending, checkout could return trade-priced cart lines even though the persisted order was recalculated as retail, creating a response/payment amount mismatch.
- Checkout now reads the live `kyc_status` and uses one role resolver for its cart calculation. Trade pricing requires an active customer row and verified KYC; pending retailer applications stay on customer pricing, and verified retailers receive their promoted role from the database even if the browser session still has the old retail type.
- Added role-resolution regressions for pending trade accounts, pending retailer applications, verified retailer promotion, and inactive accounts.
- Validation: PHPUnit (315 tests, 2,002 assertions), API security suite (418/418), cart/checkout suite (40/40), PHPStan on changed production files, PHP syntax checks, and `git diff --check`.

## 395. Follow-up — bind coupon previews to the real shopper

- The public coupon-validation endpoint accepted the caller's requested channel, customer ID, and phone. A shopper could preview a trade-only coupon using a forged channel or use another customer's ID/phone to get past the preview's per-user limit. Checkout still recalculated the saved order, but the coupon UI could claim an ineligible discount was applied or show the wrong identity's limit result.
- Coupon previews now resolve signed-in role, phone, and customer ID from the active database-backed session. Guests are always checked as customer channel and may supply only their checkout phone for the guest redemption-limit lookup. Admin previews retain their authenticated channel selection. The checkout browser no longer sends a role or customer ID to the public validator.
- Added endpoint regressions for forged retail-to-wholesale channel, server-derived wholesale eligibility, and fake identity attempts against a per-user redemption limit.
- Validation: API security suite (419/419), coupon/discount suite (65/65), PHPStan on `api/coupons.php`, PHP syntax checks, and `git diff --check`.
