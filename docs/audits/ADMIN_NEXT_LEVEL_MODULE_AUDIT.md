# Admin Console — Next-Level Module Audit and Upgrade Plan

**Reviewed:** 13 December 2026<br>
**Scope:** Admin navigation, page families, API/domain wiring indicators, security/operations requirements. Static review only; no browser was launched and no production data was touched.

## Executive result

The admin tree is broad: 25 top-level folders, 333 PHP files, and 188 unique literal `/admin...` destinations in the shared sidebar after this pass. A filesystem check found **no missing static sidebar destinations**. This proves the links point to files/directories, not that every action on every screen works end to end. The route taxonomy also overlaps (Products vs Catalogue, Marketing vs CMS, Products reviews vs Reviews, Settings vs System), so the next level should improve clarity and operational trust before adding more pages.

### Fixed in the current audit

- Fixed admin customer creation so “Direct Customer” stores the DB-supported `retail` type. `customer` remains an application/session alias and is normalized at the service/API boundary.
- Fixed the auth router’s global rate-limiter class reference.
- Fixed customer test schema gaps for business and KYC fields and removed the fake pincode default from customer details.
- Added CLI-only enforcement for the master test script and `.htaccess` blocks for reset/install/spec endpoints.
- Made the deployment utility dry-run-first and FTPS-only; retired unsafe remote schema/probe tools and legacy plaintext FTP scripts.
- Removed hardcoded DB/admin authentication fallbacks, retired production demo seeding and destructive DB audit endpoints, made DB health read-only, and stopped backup tooling from claiming an offline schema stub is a successful backup.
- Confined report demo metrics to explicitly enabled CLI tests. Production P&L profit, purchase costs, and product/inventory cost margins now show N/A until real cost/expense ledgers exist; no wholesale price is presented as acquisition cost.
- Aligned the customer inactive route with its actual suspended-status filter and export scope; kept purchase dormancy as a separate orders-derived cohort, and made active/suspended list pages disclose customer-read failures.
- Removed fabricated bulk order label/invoice/packing-slip output and selected-row sample fallback data; order-level print controls now state that they produce an internal address sheet without carrier barcode/QC claims.
- The admin RMA queue distinguishes a confirmed empty result from unavailable storage and suppresses zero-like counts and queue controls when the data read fails.
- Updated stale README/API route documentation. Verified PHP lint and existing standalone test runs in the companion master audit.
- Added previously hidden order lifecycle pages to the sidebar (packed, out for delivery, cancelled, failed, returned, refunded) and removed static fabricated order/return/refund badge numbers. Offline or failed sidebar count queries now show zero/unknown-safe counts instead of sample customer totals.

## Module-by-module inventory, missing work, and next-level recommendation

“Present” below means a route/page family exists in source and sidebar; the action itself still requires role-by-role runtime verification.

| Module | Current options/pages visible in navigation | Missing / risk to address | Next-level recommendation |
| --- | --- | --- | --- |
| Dashboard | Overview | Metrics can be incomplete or mock-backed; no operational source/last-updated cues | Truthful KPIs with source query, date range, refresh timestamp, alerts and drill-through; zero state vs DB failure clearly distinct |
| WhatsApp CRM | Chat, broadcast, leads, templates, gateway | Queue delivery/retry and provider health must reflect real provider events; consent/opt-out controls | Contact consent ledger, approved-template status, audience preview/count, send-rate caps, dry-run, retry/DLQ, per-message delivery audit |
| Products | List, add, categories, subcategories, brands, attributes, variants, media, featured, best sellers, new arrivals, reviews, imports, exports | Product taxonomy and catalogue taxonomy overlap; import/export needs row-level validation and permission boundaries | Product lifecycle draft/review/publish/archive; bulk preview + rollback; SKU/variant matrix validation; media processing status; import error report |
| Catalogue | Overview, hierarchy, categories, subcategories, collections, featured, banners, navigation, merchandising, SEO | Duplicated category/collection/featured functions across Products and Marketing | Pick one canonical owner per entity; preview/publish scheduling; hierarchy integrity checks; SEO preview/canonical/redirect checks |
| Orders | All, create, pending, processing, shipped, delivered, returns, refunds, export | Sidebar lacks direct cancelled/failed/packed filters present in pages; status action legality and duplicate effects need proof | Role-gated state machine; fulfilment work queue; timeline with actor/reason; idempotent bulk actions; refund/return approval and reconciliation |
| Pricing | Overview, wholesale, reseller, retail, discounts, history | Price precedence, effective dates, role visibility and historical audit need consistent explanation | Versioned price rules with preview across roles/MOQs, start/end time, impact sample, approval and rollback |
| Reviews | All, pending, approved, rejected, audit | Duplicate Reviews path under Products; moderation policy and product association need runtime check | Canonical moderation queue, verified-buyer evidence, reason codes, appeal/history, spam controls |
| Customers | All, wholesalers, resellers, retailers, pending, active, inactive, new, segments, tags, analytics, export | Customer DB enum mismatch fixed; KYC privacy, exports, ownership and status transition audit need verification | Single CRM profile with KYC checklist, consent, notes, order/return/payment ledger, duplicate detection and scoped export |
| Inventory | Overview, stock-in, stock-out, adjustment, low stock, ledger, export | Concurrent stock mutation/oversell and variant-level consistency need test evidence | Variant-level ledger, reason/reference required, purchase order intake, reservations, reorder points, reconciliation and approval for adjustments |
| Shipping | Shipments, zones, rates, methods, tracking, labels, exceptions, audit | Carrier credentials/webhooks not live-verified; exception closure and label void paths need verification | Serviceability simulator, carrier sandbox health, retry inbox, SLA aging, label void/reprint audit, landed-cost preview |
| Payments | All, failed, Razorpay, reconciliation, pending, successful, refunds, webhooks, audit, payment settings | Live gateway/signature/refund flows not tested; UPI/manual payment proof workflow may need clearer status | Unified transaction timeline, gateway/order amount matching, replay-safe webhook inbox, settlement reconciliation, refund approval and export |
| Marketing | Overview, sliders, banners, homepage, collections, curation, announcements, SEO, share templates, social, coupons, discount rules, usage, expired, audit, campaigns | CMS and Catalogue duplicate ownership; coupon race/eligibility and scheduled content require tests | Campaign calendar, audience/discount preview, coupon simulation, scheduling, A/B metadata, usage caps and immutable audit |
| CMS | Homepage, about, contact | Limited visible page inventory; drafts/publish/version/preview controls unclear | Content versioning, preview link, schedule/publish, rollback and link/image validation |
| Media | Library, upload, gallery | Upload security, image dimensions/variants, orphan cleanup and public/private access need verification | MIME + size limits, safe filename, virus scan hook, derivatives, alt text, usage map, orphan report and deletion guard |
| Notifications | Overview, templates, email, SMS, push, logs, failed, providers | Provider status and “sent” semantics can be confused; retry safety and consent need proof | Provider health probes, template rendering preview, idempotent retries, DLQ, suppression/opt-out list and delivery receipts |
| Reports | Overview, sales, orders, revenue, GST, products, categories, inventory, customers, roles, payments, shipping, coupons, returns, export | Demo fixtures now run only in explicitly enabled CLI tests; P&L and cost-based margins are unavailable until actual cost ledgers exist; query failure can still resemble an empty result | Add source/query timestamp, reconciliation totals, export parity, and explicit empty vs query-error states; implement audited purchase-cost and expense ledgers |
| Users / security | Admins, roles, permissions, sessions, login audit, security events, activity logs | UI must match API enforcement; privileged actions, session revoke and permission changes need two-person/audit policy; security log export authenticates before output, staff mutations require CSRF, wildcard CORS was removed, admin guard errors now fail closed, and session/security-log actions are Super Admin-only, staff role writes are checked against the canonical role list, login sessions are registered and validated on requests, role changes and logout revoke active sessions, guards reject revoked or inactive sessions, and account API errors no longer return raw database exceptions | Deny-by-default permission matrix; least privilege; permission preview; MFA/step-up auth for sensitive changes; session revocation; immutable audit |
| Audit | Overview, security, products, orders | Audit coverage may be inconsistent; logs must not leak secrets/PII; offline fallback must not appear as persistent event history | Append-only events, actor/target/before-after/reason/correlation id, redact secrets, searchable retention/export controls; unavailable storage is disclosed and seeded sample events are opt-in test fixtures |
| Integrations | Overview, payment, shipping, messaging, webhooks, diagnostics, logs | Provider credentials and actual health not verified; diagnostics should not leak secrets | Secret vault references only, masked values, test-vs-live labels, sandbox check, signed webhook replay tool with scrubbed fixtures |
| Settings | General, company, payment, shipping, overview | Overlap with system/payment configuration; configuration ownership and audit unclear | Categorize business settings vs credentials vs infrastructure; validation, change preview, audit, rollback, protected secret fields |
| System | Overview, health, settings hub, environment, database, migrations, cache, storage, logs, cron, maintenance, feature flags, backups | Mock success values were removed; database and table availability is visible; System writes require Super Admin and CSRF; sensitive settings reads require Super Admin; backup download is admin-authenticated and structurally checked; database optimization now targets eligible tables and reports driver-specific results; metadata labels no longer claim estimates are exact or imply zero free space means “clean”; cron registry is distinguished from execution; feature flags are identified as registry-only unless consumed by runtime code; health checks use the documented PHP threshold, no longer report fabricated probe times, and show unknown for unverified HTTP status; log viewer filters, timestamps, bounded tail reads, and secret masking were corrected; a CLI cron runner now selects due jobs, uses per-job locks and audit records, and executes only the implemented snapshot handler; cron schedule saving shares the runner validator and persists the next due time; other due jobs are explicitly skipped; the CLI monitor reads persisted registry state instead of printing fabricated runs; a follow-up migration clears unverified seeded success counters; duplicate unwired mail/payment forms were replaced with links to their live modules | Configure and verify the CLI scheduler on hosting; implement remaining cron handlers; wire feature flags to real consumers before enabling toggles; verify backup hashes and perform a restore drill; add external gateway probes; implement persistent health history; run production migration reconciliation (local admin view now compares checked-in SQL files with ledger rows and labels pending/orphaned/unknown states; production ledger still requires verification) |
| Developer | Overview, API registry/health, webhooks, queue, routes, migrations, diagnostics, components | Powerful tools need strict role and environment boundaries; routes/health inventory may be stale | Read-only by default; redacted payloads; replay only in sandbox or explicit approval; queue retry with idempotency; route inventory generated from source |
| Components | Component library | Internal UI route may be exposed to all staff; samples can drift from production styles | Restrict to design/admin roles; document components; automated accessibility/contrast checks |
| Login | Admin login and recovery | Recovery behavior, MFA and rate limit route-level operation need testing | MFA, session/device list, password reset audit, generic recovery response, rate-limit monitoring |
| Includes/assets | Shared admin layout, JS, CSS | Shared scripts can create hidden cross-module coupling and duplicate handlers | Versioned assets, CSP nonces/hashes, module-specific JS boundaries, common design-system tokens |

## Admin-wide requirements for every option and button

1. **Authorization:** route and API permission checked server-side for every read/write/export; hidden navigation is not access control.
2. **State:** buttons have loading/disabled/success/error states, prevent double-submit, and remain usable by keyboard/screen reader.
3. **Destructive actions:** preview impact, explain scope, require reason for critical actions, enforce permission/step-up, write audit event, offer safe undo where possible.
4. **Forms:** validate on server, preserve safe input on error, show field-level messages, enforce CSRF and ownership, never trust submitted price/role/stock/payment status.
5. **Lists:** reliable search/filter/sort/pagination, stable selection across pages, empty/loading/error states, scoped export and query persistence.
6. **Dialogs/popovers:** focus management, Escape behavior, focus return, mobile fit, no browser-native alert/confirm, unsaved-change handling.
7. **Data integrity:** all success toasts follow a committed DB/provider result; no mock success; distinguish offline, empty, queued, delivered, failed, and unknown.
8. **Design:** responsive at 360/768/1280px, approved styled buttons, inline SVG icons, rupee vector for prices, contrast and reduced-motion compliance.
9. **Auditability:** who did what, to which record, when, from which request, with before/after snapshot and reason where appropriate; redact secrets.
10. **Operations:** every high-impact option has documented owner, rollback path, monitoring signal and support runbook.

## Missing admin capabilities recommended for the next release

- A first-class **approvals inbox** for refunds, KYC, price changes, inventory corrections, campaigns and privileged settings.
- **Global command/search** for orders, products, customers and admin routes, with permissions applied to results.
- **Saved views** and role-specific home dashboards; no fake metrics when a data source is unavailable.
- **Bulk action preview** with affected-record count, CSV of rejected rows, and idempotent execution.
- **Audit correlation** across order → payment → webhook → inventory → shipping → notification.
- **Operational alert center** for failed payments, stuck webhook queue, low stock, shipment exceptions and failing scheduled tasks.
- **Feature rollout controls** with environment labels, percent/cohort targeting, expiry and audit history.
- **Backup restore verification** and migration dry-run/diff; backups should have tested restore evidence, not merely a successful file write.
- **Access review**: periodic admin list, dormant account detection, last login, MFA state and least-privilege review.
- **Truthful health status** that separates healthy, degraded, unavailable, stale and simulated states.

## Recommended prioritization

### P0 — trust, security, money

1. Build purchase-cost and operating-expense ledgers with auditability, then connect them to P&L and margin reports. Until then production report/system pages distinguish unavailable data from true zero; demo fixtures are confined to explicitly enabled CLI tests.
2. Verify admin route/API permission matrix and CSRF coverage by role.
3. Rotate exposed credentials, verify secret store usage and restrict high-impact system actions.
4. Validate payment/refund/webhook reconciliation and stock atomicity in provider sandbox.

### P1 — workflow and correctness

1. Consolidate duplicate Product/Catalogue and Marketing/CMS ownership.
2. Build approvals and auditable state transitions for order, KYC, inventory and refund workflows.
3. Add route-level tests for each admin menu destination, API action, and permission role.
4. Add import/export preview and repeat-safe bulk operations.

### P2 — operator efficiency

1. Global search, saved filters, command palette and cross-module timeline.
2. Exception queues, alerts, scheduled reports and operational runbooks.
3. Accessibility/responsive audit for each screen family and common component library.

## Verification status and limits

- Static sidebar analysis found 188 unique destinations and no missing local target. This was not a browser click-through.
- Admin folder counts and navigation were inspected; no claim is made that all 333 PHP files or all buttons are fully wired.
- The prior local checks in `MASTER_MRD_PRD_CODE_AUDIT.md` cover syntax and repository test scripts. Vendor-based PHPUnit/PHPStan and front-end package checks remain unavailable because dependencies are not installed.
- On 13 December 2026, all 581 PHP files passed lint and every standalone `tests/test_*.php` script passed, including the cron schedule and next-run calculation suite; the cron history cleanup migration passed SQLite fixture assertions; API security tests passed with authenticated export, CSRF, CORS and role-denial assertions; the admin-role suite and persistent session-revocation suite also passed. The runner was only checked for its unavailable-database guard and was not run against production data.
- Browser preview, production hosting, payment providers, carrier APIs, and live database were not accessed.
