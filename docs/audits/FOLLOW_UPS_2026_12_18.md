# Project Audit Follow-ups — December 18, 2026

## 334. Align sales analytics with canonical order-item totals

- Product performance and category reports summed `order_items.subtotal`, although the canonical production schema and order writer persist `order_items.total_price`. The product detail dossier also counted line items without checking the parent order's payment and cancellation or return state.
- Sales analytics now sum `total_price` and include only paid, completed, or credit orders that are not cancelled, return-initiated, returned, or refunded in either order status field. Product detail sales totals use the same rules.
- Validation: Reports & Analytics suite (264/264), product-list controls (8/8), full PHPUnit suite (148 tests, 931 assertions), changed-file PHP lint, and `git diff --check` passed. GitHub candidate quality, security, desktop/mobile E2E, and release workflows passed for commit `2fec383`. No production order data was changed.

## 335. Preserve legacy order-item totals during schema upgrades

- A legacy schema stores order-item amounts in `subtotal`; a later schema migration adds `total_price` with a zero default but did not copy existing amounts. Reports using the canonical column could therefore show zero for old line items after an upgrade.
- Added an idempotent forward migration that copies `subtotal` only when both columns exist and canonical `total_price` is zero, preserving non-zero canonical amounts. A MySQL CI regression exercises legacy and canonical schema variants, preservation, idempotency, and the no-op path. The no-op uses a prepared `SET` so it produces no stray result set.
- Validation: migration runner safety (38/38), full PHPUnit (148 tests, 935 assertions), PHP lint, and `git diff --check` passed. The isolated MySQL regression, PHP/API checks, desktop/mobile Playwright suite, and artifact job passed on GitHub. The migration was not run against production; no order data was changed.

## 336. Exclude orders cancelled in either status from stock-out history

- The inventory stock-out page filtered cancelled orders using only `fulfillment_status`, even though cancellation can be recorded in `order_status` independently. A cancelled order could remain in recent stock-out history when the two fields diverged.
- The log now excludes an order when either saved status is cancelled, using case-insensitive comparisons. Pending orders remain visible because order creation reserves stock before payment capture.
- Validation: inventory ledger suite (44/44), full PHPUnit (148 tests, 935 assertions), PHP lint, and `git diff --check` passed. No inventory or order data was changed.

## 337. Cloudflare static configuration does not deploy the PHP application

- The latest `wrangler.toml` points static asset hosting at `public/`, whose entrypoints are PHP files that include the application. This config does not supply a PHP runtime or MySQL connection. The Cloudflare account has no Pages project for this app; its `arniya` Worker script has no deployments, and `arniya.dt-brands.workers.dev` returns HTTP 404. The account also has no `jaihanumantex.in` zone, so the production hostname is not available for a custom-domain binding there.
- The existing public site `https://jaihanumantex.in/` responds HTTP 200. No Cloudflare deployment, DNS update, or origin change was made. A valid Cloudflare path needs either a Cloudflare-managed zone with an origin route to the existing PHP host, or a deliberate application replatform. Static asset configuration alone must not be reported as a live deployment.
- Validation: read-only Cloudflare API checks for Pages projects, Worker deployments, and zones; public HEAD checks for the Worker URL (404) and current site (200). No production data or DNS was changed.

## 338. Validate search autocomplete destinations and image schemes

- Desktop and mobile search escaped API fields for HTML, but still used the escaped product URL as an `href`. Escaping alone does not block a `javascript:` destination. Malformed API response arrays could also throw during rendering.
- Both autocomplete renderers now construct product links from positive numeric product IDs, accept only HTTP(S) image URLs without embedded credentials, use the no-image fallback for other schemes, and normalize/filter response arrays before rendering. A desktop/mobile Playwright regression supplies hostile link, image, and title fields.
- Validation: API/security suite (303/303), PHP lint, Prettier, ESLint, and GitHub isolated-MySQL desktop/mobile Playwright, changed-file frontend, PHP/API, dependency, CodeQL, Trivy, OpenSSF, and deployable-artifact checks passed on `dbb0409`. The Android local Playwright binary cannot launch on this platform; CI executed the browser checks successfully. No production data was changed.

## 339. Show connector probe status as unknown until measured

- The integrations dashboard rendered zero “Successful connector probes” even though connector health probes are not implemented. That number suggested a measured failure count instead of unavailable evidence.
- The stats API now returns `null` for unmeasured live connectivity, and the dashboard renders an em dash with an explicit unavailable-probe label. A regression assertion covers both the service value and UI rendering.
- Validation: integrations admin suite (151/151), PHP lint for the changed source, page, and test files, Prettier for the audit note, and `git diff --check` passed. The dashboard now matches the null semantics already used for probe latency and webhook health.

## 340. Persist privacy-bounded system health history

- The system health admin page showed only its current request snapshot and explicitly reported that history was not implemented. Added a migration-backed history table and a 20-row admin history view, with best-effort 90-day retention.
- Stored snapshots are allowlisted to pillar names, status labels, and measured latency. Runtime values, error text, server details, request metadata, IP addresses, and credentials are not persisted. Demo mode and missing/unavailable schema are reported distinctly in the page.
- Validation: focused history and migration tests (8 tests, 245 assertions), full PHPUnit suite at the time (152 tests, 962 assertions), PHP lint for all changed PHP files, and `git diff --check` passed. The candidate quality workflow (PHP/API, isolated-MySQL desktop/mobile E2E, and production artifact), dependency audit, and OpenSSF passed on `6ac9fc4`. CodeQL and Trivy scan-result uploads, plus Release Please, were blocked by GitHub installation API rate limits, including security workflow retries. PHPStan reported 31 findings in other repository files and none in the changed health manager or admin page. The migration has not been applied to production.

## 341. Add an accessible latency sparkline to health history

- The health-history table persisted real snapshots but did not include the sparkline called for by the system-health design. Added a server-rendered SVG trend for measured database latency, ordered chronologically, with minimum/maximum labels and descriptive accessibility text. Missing or invalid measurements create visible gaps; the chart appears only after two real measurements.
- The trend builder validates numeric latency values and emits SVG path coordinates from numbers only. Snapshot timestamps remain text data and are escaped when rendered in point tooltips.
- Validation: focused health-history/trend tests (7 tests, 39 assertions), full PHPUnit suite (155 tests, 979 assertions), PHP lint, targeted PHPStan for the trend class and health page, and `git diff --check` passed. GitHub candidate quality (PHP/API, isolated-MySQL desktop/mobile E2E, and production artifact), dependency audit, and OpenSSF passed on `84c8284`; CodeQL and Trivy upload plus Release Please were blocked by GitHub installation API rate limits. No production data was changed.

## 342. Make wallet request review states and settlement impacts explicit

- The wallet review page showed “0 Pending” when persistent storage was missing or its query failed. Its refresh path also treated malformed request data as an empty queue, and native confirmation did not summarize who or what amount would be credited or debited.
- The page now distinguishes a confirmed empty queue from unavailable/query-error states, rejects malformed API records without replacing the current list, and shows an accessible review dialog with the request, customer, amount, and the different top-up/payout effects before settlement. Settlement remains admin-permission and CSRF protected, blocks duplicate submissions, and reports a saved decision separately if the follow-up refresh fails.
- Validation: wallet admin UI regression tests (3 tests, 20 assertions), full PHPUnit suite (158 tests, 999 assertions), wallet request and settlement tests (10/10), B2B API security suite, payment admin suite (157/157), admin security suite (1,272/1,272), PHP lint, and `git diff --check` passed. Repository-wide ESLint still reports 36 existing errors in unrelated files; no payment or production data was changed.

## 343. Align product and category report labels with canonical item totals

- Product and category analytics sum the canonical `order_items.total_price` field, but their pages, export catalog, and CSV headings still called the amounts “subtotals.” That conflicted with the earlier schema correction and could confuse users comparing reports to the database.
- Updated product/category page descriptions, table columns, share labels, export descriptions, and CSV headers to say “recorded order item total.”
- Validation: Reports & Analytics regression suite (266/266), full PHPUnit suite (158 tests, 999 assertions), PHP lint for changed PHP files, targeted Prettier check, and `git diff --check` passed. No order records were changed.

## 344. Paginate the B2B wallet review queue without hiding older requests

- The admin wallet queue and its API stopped at the first 200 requests without showing that older pending requests were omitted. Added stable 50-request pages, exact matching totals, accessible Previous/Next controls, and a visible range/count. The API keeps the payments-view permission check, validates the page input, binds integer SQL limits, and clamps out-of-range pages to the last page.
- Added SQLite coverage for two-page ordering, excluded transaction/customer rows, empty queues, invalid input, and out-of-range pages. The pagination bar also explicitly honors the hidden state when its CSS layout rule is active.
- Validation: full PHPUnit suite (163 tests, 1,026 assertions), B2B API security suite, wallet request and settlement suites (10/10), payment admin suite (157/157), PHP lint for changed PHP files, inline JavaScript syntax check, and `git diff --check` passed. No wallet or production data was changed.

## 345. Fail closed on B2B deletion and repair reseller quick-order MOQ handling

- Reseller CRM, address-book, and follow-up deletion could call their APIs without confirmation if the styled dialog helper was unavailable. Reseller, retailer, and wholesale address deletion plus reseller CRM/reminder deletion now stop with a clear error instead. The reseller quick-order reset also referenced an undefined product and duplicated quantity variables; reset now restores quantity to one, while product selection applies the saved minimum order quantity and raises an undersized quantity.
- Added source regressions for missing-confirmation behavior and MOQ reset/selection. Cleaned existing lint errors in the edited reseller/retailer/wholesale scripts so changed-file lint can run.
- Validation: focused portal regressions (2 tests, 17 assertions), full PHPUnit suite (165 tests, 1,043 assertions), comprehensive application suite (386/386), B2B API security suite, ESLint (0 errors; existing warnings remain), Node syntax checks for all three portal scripts, PHP lint, and `git diff --check` passed. No customer, order, or production data was changed.

## 346. Require styled confirmation for admin account and session changes

- Staff status changes, permanent account deletion, and single/all-other session revocation used native browser confirmations. These high-impact actions now use the shared styled confirmation dialog and stop with an error if it is unavailable. The shared sender prevents duplicate in-flight submissions and requires both an HTTP success response and `success: true` before showing success or reloading.
- Added regressions for the confirmation provider, fail-closed behavior, action list, response checks, and provider loading order on the account/session pages.
- Validation: focused confirmation regressions (2 tests, 19 assertions), full PHPUnit (167 tests, 1,062 assertions), Admin Security suite (1,272/1,272), Admin Comprehensive suite (181/181), B2B API security suite, ESLint (0 errors; existing warnings remain), Node syntax check, PHP lint, and `git diff --check` passed. No staff account or session was changed by the tests.

## 347. Replace remaining native confirmations across admin marketing and customer actions

- Coupon, banner, collection, announcement, share-template, hero-slide, category, product, customer status, customer KYC, customer address, and bulk customer actions still invoked the browser's plain `confirm()` dialog. Replaced those calls with one shared accessible styled confirmation provider. Form submissions stop when the provider is unavailable and are resubmitted only after an explicit approval; the two legacy catalog pages load the provider directly.
- Added regressions for all migrated action files, provider fail-closed behavior, submit gating, and provider load order. No customer, catalog, marketing, or production data was changed.
- Validation: focused confirmation regressions (5 tests, 52 assertions), full PHPUnit (170 tests, 1,095 assertions), Admin Security suite, Admin Comprehensive suite (181/181), B2B API security suite, changed-file ESLint, PHP lint, inline JavaScript syntax, Node syntax, repository scan showing zero native confirmation calls in admin PHP/JavaScript, and `git diff --check` passed. No customer, catalog, marketing, or production data was changed.

## 348. Remove fabricated infrastructure status from the shared admin footer

- The footer displayed a green Hostinger synchronization status, a fixed database version, and 14 active CRM WebSocket sessions without measuring any of them. The WhatsApp mobile dock also showed a permanent green live dot.
- Replaced the claims with a direct link to the measured System Health Monitor and removed the unmeasured live indicator. The monitor runs its checks when opened.
- Added regression coverage for the footer claims, health link, and removed live indicator. Validation: focused footer regression (2 tests, 8 assertions), full PHPUnit (172 tests, 1,103 assertions), Admin Comprehensive suite (181/181), PHP lint, Prettier for the audit log, and `git diff --check` passed. No hosting, database, or CRM state was changed.

## 349. Make cron schedule edits explicit and report manual-run results

- Added a Super Admin-only schedule editor with validated cron expressions and visible save/failure feedback. Failed toggles restore their prior state, and manual runs refresh the displayed schedule/run status.
- Added schedule regression coverage and kept cron execution protected by the existing lock behavior. Validation: full PHPUnit (173 tests, 1,109 assertions), API security (303/303), Admin Comprehensive (181/181), cron schedule/lock checks, ESLint (0 errors), changed-file formatting, and the CI workflow checks passed. No production cron job was run.

## 350. Align store settings editors with RBAC and correct the trade shipping label

- The settings API enforces `system:manage_settings`, but shared settings pages used a Super Admin-only UI check, while the dashboard enabled Admin saves based on role alone. The forms and dashboard now use the same permission decision as the API; explicitly granted staff roles are honored, and default Admin stays read-only until granted that permission. The API no longer adds a conflicting hardcoded role gate. Its existing field allowlist, CSRF validation, and persistent-storage checks remain in place.
- Renamed the trade shipping setting to state that it applies to both wholesale and retailer accounts, matching `CartManager` behavior.
- Validation: settings regression (23/23), dashboard regression (130/130), Admin Security (1,274/1,274), full PHPUnit (173 tests, 1,109 assertions), PHP lint for all changed PHP files, and `git diff --check` passed. No production settings or shipping data were changed.

## 351. Separate CMS publishing permissions from business settings writes

- Contact and About editors now show editable state only when persistent storage is available and the signed-in administrator has both Marketing edit and publish grants. Their save API separates CMS keys from business settings, rejects mixed payloads, requires the matching field-specific grants, and still enforces CSRF and persistent storage. SQLite-compatible settings schema/upsert handling supports the isolated API regression harness without changing the MySQL production path.
- Successful saves now record audit fields using `AuditManager`'s associative event shape, including the correct `cms` or `store` area. This prevents array-to-string warnings from corrupting the JSON response and keeps the audit record useful.
- Added API coverage for a successful CMS save, default Admin denial of store settings, system-only denial of CMS edits, missing publish grant denial, and mixed payload rejection without writes. No production CMS or business settings were changed.
- Validation: API security suite (304/304), marketing admin suite (139/139), settings schema suite (23/23), Admin Security suite (1,274/1,274), full PHPUnit (173 tests, 1,109 assertions), PHP lint for all changed PHP files, and `git diff --check` passed.

## 352. Apply the trade KYC gate to the primary auth session endpoint

- `/api/auth/index.php` refreshed customer sessions through the shared active-customer resolver, which requires verified KYC for wholesale, retailer, and reseller accounts. `/api/auth.php?action=session` used a separate active-status-only query, so the primary storefront endpoint could still report an active but unverified trade account as authenticated.
- Added a shared saved-row eligibility check and applied it to both the resolver and the primary session refresh. Pending, missing, inactive, or unverified trade records clear the customer session; verified trade records remain accessible. Admin session reporting remains available independently.
- Added API regression coverage for all three trade roles through both auth routes, plus a verified wholesale control case. No customer account or production session was changed.
- Validation: API security suite (305/305), B2B API authorization suite (all checks passed), auth phone identity suite (7 checks), auth/CSRF/IDOR suite (22/22), full PHPUnit (173 tests, 1,109 assertions), PHP lint for changed files, and `git diff --check` passed.

## 353. Keep notification demo data isolated from database outages

- Notification readers and simulated provider actions used the legacy mock-mode flag as authorization to return sample records. A missing or failed production database therefore could appear as successful demo data, and provider test actions could return invented latency.
- Added an explicit demo-state check and applied it to notification templates, logs, providers, metrics, retries, dispatch, and provider health. Template lookup no longer falls back to sample rows during an outage. Notification APIs report explicit demo state separately from connection status and provider checks return HTTP 503 when unavailable.
- Admin notification pages now show demo-only controls only for explicit fixtures. Template create/edit/delete controls require persistent storage, and the push page labels an unreadable log as unavailable instead of an empty saved queue.
- Validation: notification admin suite (91/91), API security suite (305/305), full PHPUnit (173 tests, 1,109 assertions), PHP lint for every changed PHP file, and `git diff --check` passed. No production messages, provider calls, or database records were changed.

## 354. Keep integration demo data isolated from database outages

- Integration readers and request logs previously fell back to sample gateways whenever a PDO connection was absent. An unavailable live database could therefore appear to contain seeded payment, shipping, and messaging providers, and fabricated request history.
- Added an explicit demo-mode gate to `IntegrationManager`. An unavailable store now returns no sample rows/logs, marks reads as unavailable, and does not accept synthetic log writes. Integration detail, stats, list, and log APIs return storage-unavailable responses when appropriate; detail distinguishes a true missing record from a failed read. Admin integration pages now show outage and demo states separately.
- Added regression checks for explicit demo fixtures, unavailable storage, and the integration admin outage banners. No provider credentials, gateway calls, or production integration records were changed.
- Validation: integration admin suite (164/164), full PHPUnit (173 tests, 1,109 assertions), API security (305/305), Admin Comprehensive (181/181), auth/CSRF/IDOR (22/22), B2B API authorization, comprehensive application suite (386/386), PHP lint across all 2,204 PHP files (zero errors), and `git diff --check` passed. Tests used isolated fixtures; no gateway calls or production records were changed.

## 355. Keep WhatsApp CRM examples separate from outages and unverified provider claims

- WhatsApp lead and broadcast pages used the legacy mock-mode flag to show sample leads and audience counts. A failed production database connection could therefore appear to be demo data. The CRM hub also showed zero counts after an unavailable read, and the template/log view used fixed “Approved” and placeholder provider-reference values.
- Sample rows now require explicit demo mode. Customer counts come from one confirmed CRM read; unavailable/query-error states are shown separately, and broadcast link generation requires saved audience rows. The template/log page uses notification storage read status, labels Meta approval as unverified, and shows no provider reference when none was recorded.
- Validation: WhatsApp CRM suite (36/36), WhatsApp API suite (10/10), Notifications Admin (91/91), API security (305/305), Admin Comprehensive (181/181), full PHPUnit (173 tests, 1,109 assertions), comprehensive app suite (386/386), PHP lint for every changed PHP file, and `git diff --check` passed. Test fixtures were isolated; no customer records or messages were changed.

## 356. Keep system health history outages distinct from demo mode

- Health-history read and write states used `Database::isMockMode()` to decide whether to display the demo message. The database layer also enables mock mode after a failed real connection, so an actual outage could be mislabeled as an intentional demo fixture.
- History read/write state now uses the explicit demo-mode predicate. Added a regression that forces a refused loopback DB connection and verifies mock mode is true while history remains unavailable, alongside the existing explicit-demo case.
- Validation: health-history PHPUnit suite (5 tests, 29 assertions), full PHPUnit (174 tests, 1,116 assertions), Admin Comprehensive (181/181), comprehensive app suite (386/386), PHP lint for changed files, and `git diff --check` passed. The regression used a refused local port and changed no persistent health history.

## 357. Keep coupon marketing data and metrics truthful during database outages

- Coupon studio, expired-code, usage-ledger, audit, and marketing-hub readers used the legacy mock flag to authorize seeded examples. They now show sample records only in explicit demo mode; an unavailable database shows a clear error, unavailable totals, and no misleading empty-state message. Coupon mutations are disabled in demo/offline UI states while the existing server-side live-storage guards remain authoritative.
- The marketing hub claimed 100% broadcast delivery and 6.4x ROI without delivery tracking or campaign attribution. Those metrics now report `N/A` with the missing tracking source explained. Coupon redemption totals and rows now read either supported persisted counter alias (`used_count` or `times_used`).
- The discount engine's built-in sample coupon fallback now requires explicit demo state. Added outage regression coverage confirming legacy mock mode alone does not enable demo discounts or coupon samples.
- Validation: coupon/discount suite (51/51), full PHPUnit (174 tests, 1,116 assertions), Admin Comprehensive (181/181), marketing admin (139/139), Admin Security (1,274/1,274), comprehensive app suite (386/386), PHP lint for all changed PHP files, and `git diff --check` passed. All database writes in these checks used isolated test fixtures.

## 358. Align the Discount Rules page with checkout behavior

- The page called itself a configuration panel and labeled three hardcoded volume incentives as actively enforced. Code tracing confirmed checkout applies role-specific product prices, enforces wholesale single-piece MCQ multiples and full-set role eligibility, and validates saved coupon records. `PricingCalculator::calculateTieredVolumeDiscount()` is not called by cart or order checkout.
- Replaced the false volume-discount claims with a read-only checkout rules view. It documents the enforced MCQ, role pricing, full-set access, and saved coupon checks, and clearly states that configurable quantity tiers are not connected. No price, discount, product, or customer records were changed.
- Added regression assertions tying the admin copy to the actual cart/order paths and preventing the page from claiming an active tier engine.
- Validation: coupon/discount suite (54/54), pricing suite (77/77), cart/checkout stock-safety suite (38/38), marketing admin (139/139), Admin Comprehensive (181/181), full PHPUnit (174 tests, 1,116 assertions), comprehensive app suite (386/386), PHP lint for changed files, and `git diff --check` passed.

## 359. Distinguish saved marketing content from demo and failed reads

- Added per-resource read states for banners, homepage sections, collections, curated product lists, announcements, SEO, share templates, and social channels. Marketing admin pages now explain demo, unavailable, and query/schema-error states; empty lists are described as empty only after a successful database read. Mutation controls are disabled when the displayed data is demo or unreadable, while POST requests still fail closed if persistent storage is absent.
- SEO editor fields no longer prefill unsaved default metadata. Collection route counts now use saved slugs instead of a fixed “100% SEO Indexed” claim, and empty lists and the announcement preview no longer imply unverified saved content.
- Validation: marketing admin suite (154/154), including connected-empty and schema-error reads; full PHPUnit (174 tests, 1,116 assertions); Admin Comprehensive (181/181); comprehensive app suite (386/386); PHP lint for all changed files; and `git diff --check` passed. Reads used isolated test fixtures; no production content records were changed.

## 360. Keep return claim amounts unknown until a value is saved

- Return requests are created with `refund_amount = 0` until an amount is recorded. The RMA dashboard previously summed these defaults and presented ₹0 as a known claim valuation. It now counts only saved positive amounts, displays `N/A` when no amount is recorded, and keeps saved case counts visible separately.
- Recorded amounts use the inline rupee SVG. The per-case table still says “Not recorded” without a saved amount, and the payout note continues to distinguish a saved case amount from a verified payment-ledger payout.
- Validation: customer RMA tracking (11 assertions), API security (305/305), full PHPUnit (174 tests, 1,116 assertions), Admin Comprehensive (181/181), comprehensive app suite (386/386), PHP lint for changed files, and `git diff --check` passed. No return, order, or payment records were changed.

## 361. Keep shipment history compatible with legacy status columns

- The tracking API selected only new_status, while supported older installations store the same transition in to_status. The query exception was swallowed, so AWB lookup showed a current status but silently returned no timeline.
- Added a focused PDO history reader that accepts either column name, returns events oldest-to-newest, and reports whether history storage was readable. The tracking response now includes status_history_available so an empty ledger is distinguishable from an unavailable one.
- Added SQLite regression coverage for current and legacy schemas, chronological order, a readable empty history, and a missing history table. CI now runs both the shipping admin suite and this compatibility test.
- Validation: shipping admin suite (113 assertions), tracking history compatibility (4 scenarios), order status progression, full workspace PHP lint (2,206 files), PHPUnit (174 tests, 1,116 assertions), comprehensive app suite (386/386), and git diff --check passed. No order or shipment records were changed.

## 362. Protect variant-assigned inventory from product-level reductions

- Inventory tools expose a product-level / unassigned balance alongside per-variant stock. A product-level decrease previously changed the aggregate without checking the stock assigned to variants, so aggregate stock could fall below the combined variant quantity and leave an impossible inventory state.
- ProductCatalog now checks the saved variant total under the product transaction lock and rejects product-level reductions that would undercut it. Variant quantities remain unchanged for a product-level correction. The picker now shows the derived unassigned quantity and explains any legacy mismatch.
- Added regression coverage for blocked over-reduction, a valid correction down to the variant total, matching ledger values, and the three inventory forms showing the product total. CI now runs the inventory ledger suite with shipping tests.
- Validation: inventory ledger suite (47/47), cart/checkout stock safety (38/38), PHPUnit (174 tests, 1,116 assertions), Admin Comprehensive (181/181), comprehensive app suite (386/386), full workspace PHP lint (2,206 files), JavaScript syntax, and git diff --check passed. Test writes used isolated SQLite fixtures; no saved product stock was changed.

## 363. Apply the variant stock floor to direct product edits

- The inventory adjustment endpoint now protects the product aggregate, but the product editor also writes products.stock_qty directly. That route could still lower the total below variant balances.
- ProductCatalog update now validates explicit aggregate stock edits against either the persisted variant sum or the submitted replacement variant quantities before writing. Invalid edits leave both the product and variants unchanged. The editor copy now identifies product stock as an aggregate and states the lower bound.
- Added PHPUnit regression coverage for undercutting existing variants, rejecting an edit whose submitted variant total is higher than the aggregate, and accepting a matching aggregate plus variant edit.
- Validation: ProductCatalog tests (27 tests, 185 assertions), full PHPUnit (175 tests, 1,124 assertions), inventory ledger (47/47), Admin Comprehensive (181/181), comprehensive app suite (386/386), full workspace PHP lint (2,206 files), and git diff --check passed. Tests used isolated SQLite fixtures; no saved product stock was changed.

## 364. Keep product, variant, and bulk stock writes consistent

- Product creation could save an aggregate stock total below the submitted variants' combined quantities. Creation now checks that floor before inserting anything, using the same variant-row rules as the editor.
- Product duplication now reads and locks the source product within a transaction, rejects existing aggregate/variant mismatches, and copies the product row, gallery, and variants atomically. Any copy failure rolls back the new data; database details are logged server-side and the response stays generic.
- Absolute stock replacement was still available through the bulk product API and manager, bypassing per-product variant validation and movement history. Both layers now reject it; the API returns HTTP 400 with the inventory adjustment workflow, while non-stock bulk edits continue to work.
- Added regression coverage for rejected creation, legacy mismatch rejection, a successful reconciled duplicate, rollback on gallery-copy failure, manager-level bulk stock rejection, safe bulk edit behavior, and the API guard.
- Validation: ProductCatalog PHPUnit (31 tests, 209 assertions), full PHPUnit (179 tests, 1,148 assertions), inventory ledger (47/47), API security (305/305), Admin Comprehensive (181/181), comprehensive app suite (386/386), workspace PHP syntax lint (2,206 files, 0 errors), and `git diff --check` passed. All database mutations ran against isolated SQLite fixtures; production catalog and stock were not changed.

## 365. Use active variants consistently for full-set orders

- Full-set checkout counted and decremented every saved variant row, including archived rows, while the storefront sells active variants only. Cancellation repeated the same all-row count, so it could reject a valid set reservation or restore the wrong aggregate quantity.
- Checkout price/quantity resolution, full-set stock decrement, and unpaid cancellation restoration now share the active-variant filter when the schema has a status column. Legacy schemas without that optional column keep their existing behavior.
- OrderManager's schema-column cache is now keyed by the PDO connection with weak references, so schema checks from one database cannot leak into another connection's fixture or runtime connection.
- Added an end-to-end SQLite regression with two active variants and one archived variant. It verifies the full-set order reserves only active balances and cancellation restores the matching product total, variant quantities, and ledger movement.
- Validation: OrderManager PHPUnit (19 tests, 120 assertions), full PHPUnit (180 tests, 1,155 assertions), inventory ledger (47/47), API security (305/305), Admin Comprehensive (181/181), comprehensive app suite (386/386), workspace PHP syntax lint (2,206 files, 0 errors), and `git diff --check` passed. All order and stock writes used isolated SQLite fixtures.

## 366. Freeze reserved full-set membership and recheck checkout snapshots

- A pending unpaid full-set order reserves one unit from each active variant, while its saved line item names the product rather than each reserved variant. Removing, adding, renaming, or archiving an option before cancellation could therefore restore stock to a different set. Product editing, variant matrix generation, direct variant save, and variant deletion now preserve the active color/size membership until every matching reservation is cancelled or otherwise non-cancellable. Stock and price edits that retain the same option set remain available.
- Checkout now compares its pre-priced full-set options to the active option set after it locks product stock. If an admin edit wins the race, checkout rolls its order and stock work back and asks for a refresh. Variant deletion now locks the parent product before the variant, matching the other writers and avoiding lock-order inversions. ProductCatalog's schema cache uses weak PDO keys so a released connection's schema facts cannot attach to a later connection.
- Added isolated SQLite coverage for allowed stock/price edits, blocked removal/deletion, cancellation unlocking, authoritative order status selection, and direct API save/matrix/delete responses with no partial writes.
- Validation: ProductCatalog + OrderManager PHPUnit (52 tests, 348 assertions), full PHPUnit (182 tests, 1,174 assertions), API security (306/306), inventory ledger (47/47), Admin Comprehensive (181/181), comprehensive app suite (386/386), syntax lint for 637 tracked PHP files (0 errors), and `git diff --check` passed. All writes used isolated SQLite fixtures; no production catalog or stock was changed.

## 367. Preserve reserved products until unpaid stock can be released

- The variant-set guard still had a product-level bypass: permanently deleting a product with an unpaid reserved order could remove the product and its variants before cancellation, making inventory restoration fail. Single product deletion now locks the product row and rejects deletion while any cancellable unpaid order reserves stock. Bulk deletion locks existing products in stable ID order, checks every reservation, and rolls back the whole batch if any selected product is blocked.
- Product delete APIs now return HTTP 409 with a clear reservation reason instead of reporting a successful zero-row bulk delete. The legacy admin delete page also reports why a reserved product remains.
- Added SQLite coverage for single deletion, atomic mixed-product bulk deletion, successful deletes after cancellation, and API conflict responses with no partial writes.
- Validation: ProductCatalog PHPUnit (33 tests, 233 assertions), full PHPUnit (183 tests, 1,184 assertions), API security (307/307), inventory ledger (47/47), Admin Comprehensive (181/181), comprehensive app suite (386/386), syntax lint for 637 tracked PHP files (0 errors), and `git diff --check` passed. All deletion checks used isolated SQLite fixtures; no production catalog or orders were changed.

## 368. Report product status updates only for saved rows

- `ProductCatalog::updateStatus()` returned success whenever PDO executed the `UPDATE`, even if a stale product ID matched no row. Admin status controls could therefore report a successful change after a product had already been removed.
- The manager now confirms row existence when a driver reports zero changed rows. Missing products return failure, while retrying the current status remains idempotently successful across PDO drivers.
- Added a SQLite regression for missing product IDs, an existing product, and an identical-status retry.
- Validation: ProductCatalog PHPUnit (34 tests, 237 assertions), PHP syntax checks for the implementation and test, and `git diff --check` passed.

## 369. Fail closed when review moderation cannot update a saved review

- `ReviewManager::moderateReview()` used `rowCount() > 0 || true`, so it returned success and wrote an audit event even when the review ID did not exist. If a persistent database write failed, it could also fall through and report success after mutating the in-memory demo review instead.
- Moderation now confirms the review exists when the driver reports zero changed rows, writes its audit event only for an existing row, and returns failure on persistent database errors without using mock data as a fallback.
- Added SQLite regressions for missing IDs, database write failures, and repeat moderation of an existing review.
- Validation: ReviewManager PHPUnit (3 tests), full PHPUnit, reviews admin suite, API security suite, and PHP syntax checks passed.

## 370. Make review replies and deletion reflect persistent writes

- Review replies returned success without checking whether any review matched, and a failed database write could be followed by a successful update to an in-memory demo review. Review deletion logged an audit event before confirming deletion, returned success for missing IDs and database failures, and also fell through to mock data.
- Reply writes now confirm row existence when PDO reports zero changed rows and stop on persistent storage errors. Review deletion requires an affected row, fails on database errors, and returns failure for missing mock rows. The three review mutations now save their audit entries in the same transaction/savepoint as the data change, so an unavailable audit ledger rolls the mutation back.
- Persistent audit writes no longer create schema at request time or fall back to process-local mock logs. The existing database migration owns that table; runtime inserts fail closed if the ledger is unavailable.
- Added isolated SQLite coverage for missing review IDs, rejected writes, successful idempotent replies, successful delete, repeated delete, and rollback when any mutation's audit insert fails.
- Validation: ReviewManager PHPUnit (10 tests), full PHPUnit, reviews admin suite, API security suite, and PHP syntax checks passed.

## 371. Keep wishlist success and session state aligned with storage

- Registered-customer wishlist add, remove, toggle, and clear operations could return success after a database error. Toggle treated a failed lookup as “not present” and attempted an add. The API also ignored clear failures, always returned top-level success, and changed session state before confirming persistent writes.
- Persistent wishlist mutations now fail closed when storage is unavailable or a statement fails. Toggle compares the selected variant as well as the product, and duplicate adds are idempotent. Guest wishlist changes remain session-based.
- The API now returns a failure response for failed writes and only syncs session items after a successful operation. Added SQLite manager regressions and an API test proving failed clear leaves the saved row intact.
- Validation: WishlistManager PHPUnit (7 tests, 24 assertions), API security suite (308/308), plus PHP syntax and `git diff --check` passed.

## 372. Distinguish account wishlist read failures from empty lists

- Registered wishlist reads previously returned a successful empty or session-merged result when the wishlist table could not be read. Customers could mistake a database outage or missing migration for a genuinely empty saved list.
- WishlistManager now reports whether a read came from the database, guest session, or failed storage. Account reads stop on unavailable storage or query errors, and the API returns HTTP 503 with a generic message instead of a false successful item list. Guest session reads remain session-based.
- Added manager tests for query failure, unavailable storage, and guest source status, plus an API regression proving a missing persistent table is not reported as an empty account wishlist.
- Validation: WishlistManager PHPUnit (10 tests, 30 assertions), API security suite (309/309), PHP syntax checks, and `git diff --check` passed. Test reads used isolated SQLite fixtures; no customer wishlist data was changed.

## 373. Keep account wishlist UI aligned with confirmed server state

- Account hydration only replaced local storage when the server returned at least one item, so stale guest/device items survived a valid empty account wishlist. Wishlist POST responses were also accepted without checking HTTP status or `success`, leaving failed account changes displayed as saved.
- Account hydration now treats an empty array as authoritative. Add, remove, move-to-bag, and clear requests use an ordered request queue, check the server result, reconcile uncertain responses with a fresh read, restore the last confirmed snapshot on failure, and show visible feedback. Guest device lists remain locally usable when server sync is unavailable.
- Added desktop/mobile browser regressions for stale-item cleanup on an empty account list and rollback/feedback after a failed account write.
- Validation: Cart/checkout/wishlist safety suite (38/38), ESLint (0 errors; 5 pre-existing warnings in the shared sync file), JavaScript syntax checks, PHP lint for the wishlist page/component, and `git diff --check` passed. Local Playwright cannot launch on Android (`Unsupported platform: android`); GitHub run `50437389070` passed desktop/mobile Playwright, PHP/API, frontend quality, dependency/security, and deployable-artifact checks. No account or guest wishlist data was changed.

## 374. Persist guest wishlist items before switching to account data

- The account wishlist reader combined PHP-session guest IDs with database rows without saving the guest items. This made device/session-only favorites look like durable account records and meant the frontend could not reliably replace an empty account list.
- Account reads now use database rows only. Before a signed-in customer's account request, the API imports valid guest session items into the customer's wishlist using idempotent writes, then clears the session only after import succeeds. Missing storage keeps the session intact and returns a storage error; deleted catalogue items are skipped. Admin views never import an administrator's session into a viewed customer's account. Successful customer wishlist writes no longer recreate redundant session copies.
- Added manager coverage for strict account reads, successful/retry-safe import, unavailable table failure, and an API regression proving guest IDs become saved database rows before the account read response.
- Validation: WishlistManager PHPUnit (13 tests, 38 assertions), API security suite (311/311), full PHPUnit (207 tests, 1,256 assertions), PHP syntax checks, and `git diff --check` passed. API coverage also proves administrator session favorites are never imported into another customer's account. All writes used isolated SQLite fixtures; production customer data was not changed. GitHub CI for this commit is pending.

## 375. Preserve guest favorites when product validation is unavailable

- Guest-to-account wishlist import previously inferred that a product was deleted from `ProductCatalog::getById()` returning null. That helper can also collapse a database read failure to null, which could silently discard a still-valid guest favorite while the import appeared successful.
- The importer now performs a bound product-row lookup before each import. It skips an ID only after a successful query confirms the product is absent; a failed lookup returns `storage_error`, allowing the API to retain the guest session for retry. Added a regression that removes the products table and confirms the import fails closed.
- Validation: full PHPUnit (208 tests, 1,258 assertions), API security suite (311/311), PHPStan on WishlistManager and wishlist API, PHP syntax checks, and `git diff --check` passed. All database failure coverage used isolated SQLite fixtures; no customer data was changed.

## 376. Consume password-reset tokens atomically and report only confirmed writes

- Reset redemption first selected a live token, then updated the customer by ID in a separate statement. A concurrent request could reuse the same token during that gap, and the method returned success without checking whether the credential update actually matched a row.
- Password change and token clearing now happen in one conditional `UPDATE` requiring the same unexpired token; success is returned only when exactly one row was changed. This makes successful tokens single-use at the database write boundary and leaves invalid/expired tokens untouched.
- Added isolated SQLite regressions for successful redemption, replay rejection, expired-token rejection, and a rejected password write that preserves the old hash and token.
- Validation: Auth PHPUnit (23 tests, 106 assertions), full PHPUnit (210 tests, 1,269 assertions), API security suite (311/311), comprehensive application suite (386/386), PHPStan on Auth and its unit tests, PHP syntax checks, and `git diff --check` passed. No customer credentials or production records were accessed.

## 377. Remove fabricated password-recovery success from login screens

- The admin login recovery modal ran a client-side timer and claimed an OTP was sent even though no admin recovery endpoint/provider existed. The customer account screen promised an authenticated reset link, then opened a WhatsApp draft and announced the request as sent before the customer had sent it.
- Both admin login entry points now disclose that automatic admin recovery is not configured and direct staff to an existing authorized super administrator or hosting account owner. The customer pane accurately describes manual WhatsApp ownership verification, sends no email/phone value in the chat URL, handles popup blocking, and confirms only that a draft opened; no reset is claimed.
- Added an API/security regression covering both admin entry points and the customer recovery copy/behavior. Validation: API security suite (312/312), comprehensive application suite (386/386), PHP syntax checks for all changed PHP files, and `git diff --check` passed. No recovery message was sent and no account data was accessed.

## 378. Fail closed on order deletion, shipping rate edits, and coupon audit failures

- Order deletion returned `true` when no persistent database was available, and both single and bulk API routes could surface that as a successful destructive action. The manager now returns failure without storage; the API routes return HTTP 503 before mutation when storage is unavailable or in demo mode. The comprehensive suite's prior mock-mode expectation was corrected to enforce this contract.
- Shipping rate inputs are in a form, but the Save button sits outside it, so browser `required` checks did not run. The handler now validates the form and each configured numeric value before sending; empty values are no longer converted to zero. The API already rejected missing and blank amounts; regressions now lock that behavior in.
- Coupon deletion previously removed the coupon before calling an audit logger that silently swallowed write failures. Delete and audit now run in one transaction, with a row-count check and rollback/HTTP 503 if the audit cannot be confirmed. SQLite API tests cover both rollback on audit rejection and a successful audited deletion.
- Validation: PHPUnit (222 tests, 1,364 assertions), comprehensive suite (387/387), API security suite (315/315), shipping suite (113/113), order progression suite, PHP lint (2,213 files, 0 syntax errors), targeted PHPStan (no errors), and `git diff --check` passed. All write regressions used isolated SQLite fixtures; no production data was changed.

## 379. Reconcile successful payment attempts, confirm wallet updates, and allow clearing product metadata

- Payment reconciliation inspected only the newest gateway attempt, so a later failed retry hid an earlier matching capture; it also relied only on an order-note marker to flag multiple captures. It now chooses the newest captured ledger row, counts and reports failed attempts, and flags multiple captured rows for manual review.
- B2B wallet settlement could complete a payout ledger row after a database trigger ignored the wallet balance update. Settlement now checks the wallet write affected exactly one row whenever balances must change; otherwise the transaction rolls back and stays pending. A top-up rejection that needs no wallet mutation still cancels normally.
- Product edit forms omitted blank optional metadata, making it impossible to clear a previously saved fabric, weave, description, badge, occasion, and related fields. Edit requests now send deliberate empty values; create requests and missing form elements remain omitted. The manager regression proves explicit blanks clear values while absent keys preserve them.
- Validation: PHPUnit (223 tests, 1,368 assertions), comprehensive suite (387/387), payment admin suite (159/159), wallet settlement suite (6/6), API security suite (316/316), targeted PHPStan (no errors), product-form JavaScript syntax check, PHP lint for changed files, and `git diff --check` passed. All write failure cases used isolated SQLite fixtures; no production balances or product data were modified.

## 380. Revoke customer sessions after password changes and resets

- Customer password change and reset updated the stored credential but left older customer sessions accepted. Customer sessions now store a SHA-256 fingerprint of the password hash; `Auth::getCurrentUser()`, the active-customer API guard, and the strict customer guard compare it against the live customer row. A password change also logs out its current session. Sessions issued before this control are asked to sign in again.
- Added two-session regression coverage for reset and change flows plus an API-guard regression. Missing customer storage, missing fingerprint, missing account row, and changed password hashes fail closed; the stored password hash is never returned in the refreshed customer object.
- Validation: Auth and OrderManager PHPUnit focus (56 tests, 318 assertions), API security suite (316/316), full PHPUnit (228 tests, 1,388 assertions), comprehensive app suite (387/387), targeted PHPStan (no errors), full PHP syntax lint (2,213 files, 0 errors), and `git diff --check` passed. Session fixtures and reset writes used isolated SQLite only.

## 381. Audit checkout inventory reservations in the movement ledger

- Normal checkout decremented aggregate and variant inventory and tagged the order as already reserved, but only payment-time decrements wrote `order_deduction` rows. Payment-time reconciliation correctly skipped reserved stock, leaving ordinary paid orders without a deduction entry.
- Checkout now records an `order_deduction` movement with the product aggregate before/after quantities, SKU, optional variant ID, and order reference in the same order transaction. A missing or rejected ledger insert rolls back the order and stock change. Payment capture sees the reservation marker and does not duplicate the movement; unpaid cancellation still records the matching restock movement.
- Added full-set and single-item checkout coverage, payment retry coverage, and a trigger-based failure case proving stock and order writes roll back when ledger storage rejects the entry.
- Validation: OrderManager PHPUnit (24 tests, 154 assertions), full PHPUnit (228 tests, 1,388 assertions), inventory ledger suite (47/47), payment admin suite (159/159), comprehensive app suite (387/387), PHPStan (no errors), PHP syntax lint (2,213 files, 0 errors), and `git diff --check` passed. All stock cases used isolated SQLite fixtures.

## 382. Save homepage section order atomically from the legacy admin form

- The linked legacy Marketing → Homepage form updated rows one at a time without a transaction. If a later update failed, earlier display-order changes remained even though the page showed a failure.
- The form now rejects malformed or oversized order maps, and `ContentManager::reorderHomepageSections()` requires the complete current section set, locks the saved rows where supported, confirms changed row counts, and commits the full map together. Existing transactions use a savepoint, and all failures roll back the entire reorder.
- Added regression coverage for partial stale maps, a trigger rejecting the second update after the first succeeds, and a successful complete save. Mock-mode reorders follow the same complete-map contract.
- Validation: content and marketing suite (157/157), full PHPUnit (228 tests, 1,388 assertions), comprehensive app suite (387/387), API security suite (316/316), PHPStan (no errors), PHP syntax lint (2,213 files, 0 errors), and `git diff --check` passed. Reorder writes used isolated SQLite fixtures.

## 383. Confirm B2B wallet withdrawal reservations before ledger commit

- Withdrawal submission previously wrote its pending payout transaction even when a trigger or rejected database write left `wallets.pending_payout` unchanged.
- The reservation now requires exactly one updated wallet row inside the same transaction. Failure rolls back and returns an error without adding a payout ledger row.
- Added an isolated SQLite trigger regression proving a suppressed wallet update does not claim success or create a pending request. Validation: wallet request suite (6/6) passed.

## 384. Enforce trade-credit terms and record debt with the order

- Admin trade-credit orders previously bypassed the customer's available credit and did not change `outstanding_balance`.
- Credit now requires an authenticated administrator, matching credit payment fields, a saved customer on the matching wholesale/retailer channel, and active saved account terms. The limit check and outstanding balance increment happen atomically with order, stock, and ledger writes; idempotent retries do not add debt a second time.
- Added SQLite coverage for over-limit rejection with no order or stock mutation, successful debt booking, and no duplicate exposure on retry. Validation: OrderManager PHPUnit (25 tests, 165 assertions) passed.

## 385. Reconcile legacy and cancelled shipment status fields

- Tracking reported `Unknown` when legacy records had a blank `fulfillment_status` and a populated `order_status`. Return creation could also accept an order marked delivered in one status column and cancelled in the other.
- Tracking now falls back to `order_status` and displays cancellation when either field records it. Return creation rejects cancellation from either field before opening a return row.
- Added endpoint regressions for legacy delivered tracking, cancellation visibility, and the rejected return insert. Validation: API security suite (317/317) passed.

## 386. Bind signed carrier callbacks to the saved shipment carrier

- The three signed carrier webhook handlers looked up orders by AWB and could overwrite another provider's order if that provider submitted a matching AWB.
- Carrier webhook status updates now verify the saved carrier identity against the sending provider under the existing order transaction and reject unknown, conflicting, or mismatched carrier data. Display-name variants such as `Blue Dart` and `BlueDart Express` normalize to one provider identity.
- Added isolated order-status coverage proving a cross-provider callback leaves shipment state unchanged while the assigned provider can advance it. Validation: order-status progression and shipping suites passed (113/113 shipping checks).

## 387. Persist notification template channel edits

- Template upserts updated title and content but omitted `channel`, so the admin form reported success while retaining the previous delivery channel.
- Both MySQL and SQLite upserts now update the channel. An isolated SQLite regression updates a saved template from WhatsApp to email and reads back the new channel.
- Validation: notifications admin suite (94/94) passed.

## 388. Keep database exception paths out of order API responses

- Order creation returned `db_error` containing raw exception text, file paths, and line numbers; checkout passed that field to the client.
- Detailed failures remain in server logs. API responses now return a safe message and omit the internal exception field; known application validation failures retain their actionable message.
- Added a credit-limit regression asserting the API result has a useful controlled message and no `db_error` field.
- Batch validation: full PHPUnit (229 tests, 1,399 assertions), comprehensive application suite (387/387), API security suite (317/317), shipping suite (113/113), notifications suite (94/94), wallet request suite (6/6), OrderManager suite (25 tests, 165 assertions), status progression suite, PHPStan (no errors), PHP lint (2,213 files, 0 errors), and `git diff --check` passed. All reproductions used isolated SQLite fixtures; no production database or customer records were touched.

## 389. Complete customer credit, inventory edit, and PHPStan follow-up controls

- Customer edit now preserves the saved `retailer` type, exposes credit limit and commission with two-decimal precision, and routes changes through the existing audited admin API. A new append-only receipt table records unique customer-account receipts; its admin-only, CSRF-protected API applies the balance reduction, receipt row, and audit event atomically, rejects overpayment and conflicting retries, and reports that receipts are not allocated to individual invoices. The customer dossier shows receipt entry and recent history. Customer deletion now protects receipt history, payment reconciliation reports the saved account balance separately from gateway totals, and credit cancellation/completed return reverses the receivable transactionally. GitHub CI on PHP 8.2 caught that raw SQLite `BEGIN IMMEDIATE` did not share PDO's tracked commit state; the endpoint now uses PDO-managed transactions and the balance update's conditional write guard to reject stale concurrent receipts.
- Product edits preserve omitted variant pricing and selling type. Edit forms submit stock snapshots for product and variant quantities; writes compare them under the product transaction and return HTTP 409 when stock changed after page load, avoiding stale admin forms restoring quantities sold or received since then.
- Follow-up analysis also found URL validators with invalid PCRE character classes; control characters and backslashes are now rejected using valid checks. SEO collection context is initialized before query gating, standalone order components have safe input defaults, payment export filters have initialized defaults, and the remaining PHPStan findings were fixed without changing their successful query paths.
- Validation: PHPUnit (235 tests, 1,445 assertions), comprehensive suite (387/387), API security suite (322/322), customer management (86/86), product catalog (40 tests, 259 assertions), order manager (26 tests, 189 assertions), payment admin (161/161), content/marketing (157/157), inventory ledger (47/47), customer RMA (11/11), order-status assertions, full PHPStan (0 errors), PHP syntax lint (2,213 files, 0 errors), repository JavaScript lint with no errors, SQLite receipt-migration smoke, and `git diff --check` passed. Composer validation could not run because the local Composer PHAR fails its SHA-512 signature check; the composer manifest and lock both parse as JSON. No production database, customer record, receipt, or inventory was modified.

## 390. Fail closed on missing admin-session records and report the saved GST rate

- Admin authentication previously recreated an `admin_sessions` row when a session ID had no registry record. A stale PHP admin session could therefore authenticate again after its registry row was removed. Validation now denies a missing record and never self-registers. Scheduled PHP session-ID rotation carries its previous ID in server-side session state; validation may move only the matching active registry row to the new ID, then clears that marker. A missing, revoked, expired, role-mismatched, or otherwise unregistered record remains denied.
- The regression suite now exercises actual 30-minute PHP session rotation, active-row migration, missing-row denial without recreation, fresh login registration, and the existing explicit revocation cases. It is wired into the PHP CI job so this boundary is checked on pushes and pull requests. API and WhatsApp subprocess fixtures now persist an active registry row when simulating a logged-in administrator, matching the production login contract.
- WhatsApp order notices previously hardcoded `GST 5% included` even though the store's GST rate is configurable. Pricing snapshots now include the applied GST rate, new-order notices use that rate, and reused-order notices prefer the rate stored on the order. Rate formatting handles whole, fractional, and zero values and falls back safely for invalid direct inputs.
- Validation: PHPUnit (236 tests, 1,450 assertions), comprehensive application suite (387/387), API security suite (322/322), admin session registry suite (44 assertions), WhatsApp suites (36/36 and 10/10), full PHPStan (0 errors using a 512 MB CLI limit), full PHP syntax scan (2,213 files, 0 errors), and `git diff --check` passed. Session and database regressions used isolated SQLite; no live admin sessions, customer balances, or production orders were accessed.

## 391. Include every public route in both production package builders

- The deploy ZIP and deploy-folder builders omitted live root-level route targets and public web metadata, including administrator/customer password-reset pages, the CMS and collection renderers, tracking, the sitemap generator, `manifest.json`, and `robots.txt`. Deploying these packages could leave links broken even though the local tree was complete.
- Both builders now include the root pages used by the site's rewrite rules and the `.user.ini` runtime settings file. New manifest tests check required route files; CI runs both checks for every candidate commit.
- Validation: deploy ZIP/folder manifest checks (6/6 each) passed. A generated deploy ZIP contained all eleven required pages/metadata files, passed `unzip -t`, and excluded `.env`, `vendor/`, and `node_modules/`. The artifact contained 2,318 files (19.04 MB). No production files were uploaded.

## 392. Serialize the storefront product catalogue once

- The shop page assigned the same complete role-filtered product list to `window.allProducts` and then encoded the full list again to overwrite `window.shopProductsData`. The initial bootstrap already aliases `shopProductsData` to `allProducts`; the second JSON payload was redundant transfer and parse work.
- Removed the second serialization and added a PHPUnit regression that protects the single bootstrap and shared alias.
- Validation: ProductCatalog PHPUnit suite (41 tests, 262 assertions), PHP syntax checks for both changed PHP files, and `git diff --check` passed.

## 393. Bound unfiltered product API reads at the database

- The default product API listing loaded every public product, media row, variant, and review summary before applying `LIMIT` and `OFFSET`. The unfiltered `recommended` path now counts public rows in SQL, fetches only the requested ID-ordered product page, and hydrates side tables only for those page IDs. Guest/customer/reseller full-set visibility and role price masking remain enforced for each result. Filtered, price-sorted, and category-merchandised requests retain the existing resolver until SQL parity is covered.
- Added catalog and endpoint regressions for page boundaries, total counts, draft/full-set visibility, role price masking, and returned product variants. Missing product-table schemas continue to produce the existing empty response.
- Validation: ProductCatalog PHPUnit (42 tests, 272 assertions), API security suite (323/323), full PHPUnit (238 tests, 1,463 assertions), comprehensive suite (387/387), targeted PHPStan (0 errors), changed-file PHP lint, and `git diff --check` passed.

## 394. Keep quick-view and product details grounded in saved catalog data

- Quick View and the full product-details modal now resolve products only by saved ID or SKU. Missing products close the modal and show an unavailable message; caller-supplied object fields and duplicate product names can no longer manufacture or select catalog data.
- Removed generated unrelated product photos and made absent size, colour, fabric, description, and stock fields display neutral unknown states. Removed unsupported default claims about silk, authenticity, delivery speed, and exchange terms.
- Missing or invalid prices now display “Price on request”; Quick View disables add-to-bag and buy-now actions until a positive saved price exists, and its WhatsApp request no longer invents a zero price. Valid prices keep the existing role-filtered amount.
- Added PHP source regressions plus Playwright coverage for missing-product fail-closed behavior and price/attribute unknown states in both modals.
- Validation: PHPUnit (238 tests, 1,463 assertions), comprehensive application suite (387/387), API security suite (325/325), changed PHP syntax checks, E2E JavaScript syntax, and `git diff --check` passed. Browser execution is delegated to the GitHub candidate workflow after push; no live store or production database was used.

## 395. Keep runtime sessions and rate-limit state out of release packages

- Both the Hostinger deployment ZIP builder and the CI production package builder traversed `storage/`, which could package local PHP sessions and hashed rate-limit state. They now explicitly exclude `storage/sessions` and `storage/rate-limits`; the deployment-folder builder already omits the storage tree and creates only empty runtime log directories.
- Added regressions for both ZIP builders. Built and inspected both archive types locally: deploy ZIP (760 entries) and production package (769 entries) passed `unzip -t`; neither included `.env`, vendor/dependency folders, storage sessions, or rate-limit state. Required deployment routes and metadata were present in the Hostinger ZIP.
- No customer session was opened or modified and no live server was contacted.

## 396. Reconcile verified duplicate gateway captures without double-decrementing stock

- Payment verification returned success for every already-paid order before checking Razorpay or Cashfree with the provider. A second real capture could therefore miss the payment ledger and refund-review marker. Cashfree also looked up the newest saved attempt even when the callback named a different provider order ID.
- Already-paid orders now continue only through server-verified Razorpay/Cashfree flows; direct UPI references are rejected after settlement. Duplicate verification matches the exact saved gateway attempt amount and INR currency, and Cashfree resolves the specific provider order ID. Capture persistence and order reconciliation run atomically. Additional payment IDs are preserved in separate captured ledger rows, the original order payment reference stays intact, stock is not decremented again, and the refund-review marker is idempotent. API responses identify `duplicate_capture` and `refund_review_required`; no automatic refund is claimed or initiated.
- Added isolated SQLite regressions for paid-only duplicate verification, amount/order ID mismatch, distinct extra captures, replay handling, ledger preservation, refund marker idempotency, and unchanged stock. Updated payment API source assertions for the provider-verification path.
- Validation: PaymentManager PHPUnit (20 tests, 121 assertions), payment admin suite (162/162), full PHPUnit (240 tests, 1,485 assertions), comprehensive application suite (387/387), API security suite (325/325), PHP syntax lint (2,213 files, 0 errors), PHPStan and `git diff --check` passed. Provider/network and order data were not touched; only isolated SQLite fixtures were used.

## 397. Report product bulk-action failures and confirmed row counts honestly

- The product bulk API returned `success: true` even when `ProductCatalog::bulkUpdate()` failed or matched no products. The admin JavaScript also displayed “processed” as a success toast for network and invalid-response failures, and it announced the requested selection size instead of the server-confirmed count.
- Zero-row bulk writes now return HTTP 409 with a stable error. `ProductCatalog::bulkUpdate()` checks matching records when a database reports no changed rows, so an idempotent update to an existing product still succeeds while stale IDs fail. The admin action now requires a positive integer `affected_count` and shows an error toast on rejected responses or transport failures.
- Added isolated SQLite coverage for unchanged existing products, missing product IDs, and a database trigger rejecting the update, plus client/API regressions for success counts and failure messaging.
- Validation: ProductCatalog PHPUnit (42 tests, 277 assertions), API security suite (326/326), full PHPUnit (240 tests, 1,490 assertions), comprehensive application suite (387/387), PHPStan (no errors), changed PHP syntax checks, JavaScript ESLint (no warnings), and `git diff --check` passed. Test writes used disposable SQLite fixtures.

## 398. Persist signed WhatsApp inbound messages in a read-only admin inbox

- The WhatsApp Cloud API webhook previously stored only the raw callback, so inbound conversations were not searchable in the admin CRM. Added an idempotent message projection with sender name, message type/text, provider timestamp, and UTC receive time. Raw event storage and message projection now commit together; storage failures return an error so Meta can retry. Provider message IDs use case-sensitive ASCII uniqueness, and retries cannot duplicate a message.
- Added a customers-permission-protected, GET-only inbox API with bounded conversation/thread pages and provider-timestamp ordering, including stable tie-breaks for delayed callbacks. Added a responsive admin inbox, search, older-page controls, safe text-only rendering, and a user-initiated WhatsApp handoff. The inbox clearly states that Cloud API replies are not configured; no sample conversations are fabricated.
- Added an idempotent migration and fresh-schema definition, navigation links, unit tests for parsing/deduplication/failure behavior, API authorization/pagination/order regressions, and WhatsApp suite coverage.
- Validation: full PHPUnit (246 tests, 1,524 assertions), comprehensive suite (387/387), API security suite (328/328), WhatsApp suite (40/40) and API suite (10/10), PHP syntax lint (2,217 files, 0 errors), targeted PHPStan (0 errors), JavaScript ESLint, CSS Stylelint, Prettier, and `git diff --check` passed. Tests used isolated SQLite fixtures; no live WhatsApp account, production data, or hosting server was contacted.

## 399. Close settings re-auth bypass, customer phone mismatch, and carrier RTO rejection

- Generic system settings writes now use exact section allowlists, reject unknown fields and mismatched sections, and keep `maintenance_mode` out of settings saves. The maintenance page can still save its message, ETA, and IP allowlist; enabling or disabling maintenance remains on the password re-authenticated action. API and service-level regressions cover the bypass.
- Customer profile updates now validate phone identity with the same Indian mobile normalizer as customer creation. Supported display formats persist as the canonical 10-digit value; invalid values return HTTP 400 at the API and cannot overwrite the existing identity.
- A return-to-sender callback from the saved carrier can now move a dispatched, shipped, or out-for-delivery order to `returned`. Admin/customer transitions still require `return_initiated`, and cross-carrier callbacks remain rejected.
- Validation: API/security suite (329/329), full PHPUnit (250 tests, 1,541 assertions), comprehensive suite (387/387), shipping admin suite (113/113), customer management suite (86/86), order status progression checks, PHP syntax lint (2,219 files, 0 errors), targeted PHPStan (0 errors using a 512 MB cap), and `git diff --check` passed. Tests used isolated SQLite fixtures; no production settings, customer records, or orders were modified.

## 400. Reconcile refund ledger states and report inventory and admin-session read failures accurately

- Refund reconciliation previously classified fully and partially refunded orders as pending/unpaid. It now totals processed refund ledger rows, identifies a matching full refund or a valid partial refund, and flags missing refund rows, amount mismatches, or order/ledger status mismatches. The admin reconciliation table styles confirmed refunds and refund exceptions distinctly. Regressions cover full and partial refunds, missing rows, mismatched totals, and stale order status.
- Stock movement inference now happens before any write. Audit/reconciliation/physical-count reasons remain `adjustment`; reason-inferred inward or outward movements with a contradictory signed quantity fail before changing stock or the ledger, and the API returns HTTP 400. Other unspecified movements infer direction from the quantity sign.
- Admin roster reads now distinguish a confirmed zero active sessions from an unreadable session-count query. An unreadable count is returned as `null` with a separate `admin_session_counts` status, exposed through both admin APIs and rendered as “Unavailable” in both admin user pages. Security overview telemetry is not marked live when per-account session counts cannot be confirmed.
- Validation: full PHPUnit (255 tests, 1,562 assertions), comprehensive application suite (181/181), API security suite (330/330), admin security suite (1,277/1,277), payment admin suite (169/169), inventory ledger suite (49/49), admin session-count PHPUnit (5 tests, 21 assertions), PHPStan (0 errors with a 512 MB cap), PHP syntax lint (2,220 files, 0 errors), and `git diff --check` passed. All data-changing cases used isolated SQLite fixtures; no production payments, inventory, sessions, or customer data were modified.

## 401. Enforce persisted admin identity, terminal cancellation, and honest product/refund results

- The shared `Auth::isAdminLoggedIn()` helper previously trusted PHP-session claims alone. It now validates the user and active `admin_sessions` registry row, fails closed when that evidence is revoked or unavailable, and clears stale admin claims. This protects the checkout page's privileged catalog selection and price fields. Auth regressions cover active, revoked, and logout behavior.
- Order state updates now check both saved fulfillment/order status columns before accepting an identical retry or a new transition. If either says `cancelled`, forward status callbacks are rejected and neither column nor status history changes.
- Product edits with no effective fields now verify that the product row exists before returning a no-op success. Both no-op and normal missing-product edits expose `product_not_found` and HTTP 404; an unavailable existence query returns a safe 503 instead of success.
- Refund reconciliation now preserves duplicate-capture and late-capture refund review flags even when a processed refund row also exists, so a matching refund cannot hide a possible excess or late payment.
- Updated the legacy comprehensive runner's admin-auth assertion to require persisted session proof instead of trusting a PHP-session claim in mock mode. The exact GitHub comprehensive command now passes locally.
- Validation: full PHPUnit (257 tests, 1,574 assertions), comprehensive application suite (181/181) and GitHub comprehensive runner (387/387), API security suite (331/331), admin security suite (1,277/1,277), admin session revocation suite (44 assertions), Auth PHPUnit (33 tests, 169 assertions), ProductCatalog PHPUnit (43 tests, 284 assertions), payment admin suite (171/171), order status progression suite, PHPStan (0 errors with a 512 MB cap), PHP syntax lint (2,220 files, 0 errors; all changed PHP files also linted after edits), and `git diff --check` passed. Regressions used isolated SQLite fixtures; no production accounts, orders, products, or payments were changed.

## 402. Keep customer credit balances ledger-controlled and prioritize carrier return statuses

- Generic customer profile updates accepted `outstanding_balance`, allowing an admin profile save to change receivables without a credit-receipt ledger row. `CustomerManager::update()` now rejects the field, and `api/customers.php` returns HTTP 400 with `balance_requires_ledger` before any profile write. The dedicated payment receipt action remains the recorded customer-payment path; profile audit snapshots still include the saved balance.
- Delhivery, BlueDart, and TCI previously checked generic delivery/transit wording before RTO/return wording. A carrier update such as `RTO Delivered` could therefore mark an order customer-delivered. A shared carrier-status mapper now classifies return-to-origin phrases first while preserving ordinary delivered statuses and BlueDart status codes.
- Added isolated manager/API regressions proving the balance remains unchanged and provider mapping regressions covering `RTO Delivered`, `Return Delivered`, `RTO In Transit`, and ordinary delivered/code statuses. The comprehensive runner now lints the new mapper class.
- Recommended follow-up: provide a separate permissioned, reason-required, append-only accounting-adjustment action for correcting historical balances; the profile editor intentionally cannot make those corrections.
- Validation: full PHPUnit (259 tests, 1,590 assertions), customer management suite (87 passed), API security suite (332/332), comprehensive runner (388/388), carrier-status PHPUnit (2 tests, 16 assertions), shipping/admin/tracking and inventory ledger suites, deploy ZIP/folder manifest suites (7 and 6 checks), full PHP syntax lint (2,222 files, 0 errors), PHPStan (0 errors with a 512 MB cap), and `git diff --check` passed. All customer-balance regressions used isolated SQLite fixtures; no live customer, shipping-provider, or order data was changed.

## 403. Require inventory movement evidence, recheck coupon quotas at redemption, and scope notification reads

- Product variant stock edits now fail atomically if the inventory ledger schema is missing/incomplete or the movement row cannot be written. The regression confirms the product title, aggregate stock, and variant stock all roll back together.
- Coupon redemption now locks the coupon record and rechecks global and per-customer usage limits in the same transaction as counter and usage-ledger updates. Customer identity is required when a per-customer cap is configured; failed usage-ledger reads no longer allow the discount to pass validation. Checkout fixtures now provide the guest phone required for their configured per-customer limit.
- Notification `mark_read` now requires one positive notification ID, returns 404 for an unknown row, and changes only the selected record; an omitted ID can no longer mark every recipient's unread records as read.
- Validation: full PHPUnit (262 tests, 1,610 assertions), comprehensive suite (388/388), API security suite (333/333), notification admin suite (94/94), inventory ledger suite (49/49), discount PHPUnit (15 tests, 53 assertions), coupon suite (54/54), PHP syntax lint (2,222 files, 0 errors), PHPStan (0 errors with a 512 MB cap), deployment ZIP/folder/package safety checks (7/7, 6/6, 8/8), and `git diff --check` passed. Regressions used isolated SQLite fixtures; no production products, inventory, notifications, coupons, or orders were changed.

## 404. Reconcile late captures against both order states and require durable return audits

- Payment finalization now treats an order as cancelled when any saved `fulfillment_status`, `order_status`, or legacy `status` field is `cancelled`. A late provider capture is recorded for refund review and does not reserve stock even when the two order-state columns disagree.
- Customer return creation and admin RMA transitions now persist their audit event inside the same database transaction as the return write. AuditManager has an explicit persistent-write mode that cannot fall back to in-memory logs; it is initialized before these transactions because MySQL table setup can perform implicit commits. Regressions cover both failed-audit rollback and successful durable logging.
- The reference SQL files and database guide previously looked like complete, current install schemas although they omit later migration-owned modules and the guide's migration count was stale. Their headers now identify them as non-standalone baselines; the guide points to the ordered migration directory as the complete install path.
- Validation: full PHPUnit (262 tests, 1,610 assertions), comprehensive suite (388/388), API security suite (335/335), payment admin suite (172/172), audit admin suite (116/116), customer RMA suite (11/11), migration runner safety (42 checks), coupon suite (54/54), PHP syntax lint (2,222 files, 0 errors), PHPStan (0 errors with a 512 MB cap), and `git diff --check` passed. Tests use isolated SQLite fixtures; no live payments, return records, or database were changed.

## 405. Make coupon edits auditable and payment/role states fail closed

- Role permission changes now write their `security_events` row inside the same transaction as the permission matrix. If the audit write fails, the grant changes roll back and the API returns HTTP 503 instead of reporting success.
- Pending payments now distinguish a successful empty live queue from demo mode, an unavailable database, and a failed query. The “All payments verified” message and pending count appear only after a successful live read.
- Coupon deactivation now persists `inactive`, while expiry and quota exhaustion remain distinct in the expired-code view. A manually inactive coupon can be reactivated without silently adding quota or extending dates; exhausted or past-end coupons still require the explicit extension action.
- Coupon creation and editing now expose and persist the per-customer redemption limit. Its default is zero (unlimited) in the API, both admin forms, fresh schema, and an upgrade migration that changes only the DB default while preserving existing limits. Coupon Studio now supports editing the full rule set; create, edit, delete, and reactivate controls are disabled when the current role lacks the matching permission.
- Coupon create, edit, and extend operations now persist audit records atomically with the coupon change. An audit failure rolls back the coupon write; the existing delete path remains transactional. Duplicate-code handling now returns HTTP 409 only for an actual unique-code conflict, not for unrelated SQLite constraint failures.
- Active coupon lists now omit exhausted quotas and normalize retail/guest and wholesale/wholesaler channel aliases consistently.
- Validation: full PHPUnit (262 tests, 1,625 assertions), admin comprehensive suite (181/181), API security suite (343/343), admin security suite (1,279/1,279), payment admin suite (173/173), coupon/discount suite (63/63), admin route audit (zero missing links, API references, files, or responsive signals), PHP lint for all changed PHP files, inline JavaScript syntax checks for the three changed admin pages, and `git diff --check` passed. Database changes were verified with isolated SQLite fixtures; the production migration was not applied and no live coupon, permission, or payment data was changed.

## 406. Expose every supported export range and keep GST verification administrator-controlled

- Export Studio accepted `yesterday` and `last_month` in its request validation, but omitted both from the range selector. Added both choices and a regression that compares the complete rendered option set with the backend allowlist.
- The primary customer profile API forwarded arbitrary request fields to `Auth::updateProfile()`, allowing a signed-in customer with CSRF to set `gst_verified`. It now rejects that privileged field, passes only an explicit customer-editable allowlist, and returns a client error when a profile save fails.
- Profile writes no longer accept `gst_verified` as a writable value. When a customer changes their GSTIN, the previous verification is cleared atomically; resubmitting the same GSTIN retains the existing state. An administrator's audited trade KYC approval sets the GST flag only when a valid GSTIN is present, and withdrawing/rejecting that KYC clears it. The audit records the previous and saved verification state.
- Validation: full PHPUnit (262 tests, 1,632 assertions), report admin suite (267/267), API security suite (346/346), including a customer forgery attempt, ordinary profile-save control, and admin KYC approval path; PHP syntax checks for all changed PHP files; and `git diff --check` passed. Tests used isolated SQLite fixtures; no live customer or tax records were changed.

## 407. Keep the P&L export alias on its matching report page

- Export Studio accepts `pnl` as a supported direct-export type, while its page catalog intentionally presents P&L under the `revenue` report. A page request with `type=pnl` therefore passed validation but silently selected Sales. Page views now map the P&L alias to Revenue; direct P&L exports keep their existing type and download behavior.
- Added a regression that checks the alias resolves to the Revenue & P&L catalog entry.
- Validation: report admin suite, PHP syntax lint for the changed PHP files, and `git diff --check` passed. No report data was changed.

## 408. Require amount-matched reconciliation before marking refunds settled

- The refund queue previously treated any `refunded` transaction row as proof that a `refunded` or `partially_refunded` order was settled. A small refund could therefore enable a customer statement/share action and disappear from follow-up even when most of the order amount remained unpaid. It also omitted a saved refund transaction when its order still said `paid`.
- Added a parameterized order-number filter to the shared reconciliation engine and wired the refund queue to use its canonical result. Only `refunded_recorded` counts as settled; partial refunds show the remaining follow-up amount, while amount mismatches and review flags remain pending. Statement and WhatsApp actions stay disabled unless the full amount reconciles without review flags. Reconciliation lookup failures fail closed and display an unknown-evidence notice.
- Corrected the queue's KPI and descriptive text to report saved ledger reconciliation and follow-up values, not payout processing or unverified gateway/credit balances.
- Refund rows now include orders with a saved refund transaction even when the order status disagrees, and that mismatch remains visible in the follow-up count.
- Added isolated SQLite regressions for filtered reconciliation and strengthened refund-page checks for full, partial, mismatched, and unavailable evidence. The P&L alias regression was corrected to match the report catalog source.
- Validation: PHPUnit (262 tests, 1,632 assertions), comprehensive application suite (388/388), API security suite (346/346), payment admin suite (176/176), report admin suite (268/268), full PHP syntax lint (2,223 files, 0 errors), and `git diff --check` passed. Reconciliation changes used isolated SQLite fixtures; no production order or payment data was changed.

## 409. Report partial review moderation and preserve failed rows in the queue

- Bulk review moderation returned only a count, so the API always claimed success and the browser removed every selected row even when one or more moderation writes failed.
- The manager now returns requested, updated, and failed review IDs. The API validates a bounded list of positive IDs and reports complete, partial, and zero-update outcomes accurately. The pending queue removes only IDs confirmed updated by the server; failed rows remain selected and visible for retry.
- Added regressions for mixed valid/missing review IDs and the client/API response contract.
- Validation: review admin suite (88/88 assertions), API security suite (346/346), PHP syntax lint for changed files, and `git diff --check` passed. No live review records were changed.

## 410. Import the namespaced permission manager in Coupon Studio

- Coupon Studio loaded `DTBrand\AdminSecurityManager.php` but used `AdminSecurityManager` without importing its namespace. That left the three create/edit/delete permission checks resolving to a nonexistent global class and could fatal before the admin page rendered.
- Added the correct `DTBrand\AdminSecurityManager` import and a regression in the coupon admin suite.
- Validation: coupon and discounts suite (64/64), PHPStan (0 errors), changed-file PHP syntax checks, and `git diff --check` passed.

## 411. Exclude the report helper from direct admin page smoke checks

- The admin page fatal-check script treated `admin/reports/report-filters.php` as a standalone page, although it only defines shared report-filter functions. This produced a false `EMPTY OUTPUT` failure despite all real admin pages rendering.
- Added the helper to the smoke check's include-only list and added a report regression to keep that classification explicit.
- Validation: report admin suite (269/269), admin page smoke test (167 pages, 0 failures), changed-file PHP syntax checks, and `git diff --check` passed.

## 412. Commit B2B wallet settlements only with a durable audit event

- Admin wallet approval/rejection previously committed its balance and transaction updates before attempting audit logging. The audit was best effort, so an audit-storage outage could leave a successful financial change without a durable actor and before/after record.
- The settlement helper now requires an audit writer and calls it before commit. The API initializes AuditManager before the transaction (its schema setup may execute implicit-commit DDL), requests a persistent audit insert, and returns HTTP 503 when that insert cannot be confirmed. Failed audit writes roll back the balance and leave the request pending. Audit records include the decision, transaction/customer identifiers, amount, admin identity, and old/new balances and payout reservations.
- Added runtime rollback coverage, settlement event assertions, and an API/helper regression that checks the persistent audit occurs before commit. Legacy admin session identity fields are also recognized when constructing the audit actor.
- Validation: full PHPUnit (263 tests, 1,639 assertions), comprehensive suite (388/388), B2B wallet settlement (8/8), B2B wallet request (6/6), wallet admin UI PHPUnit (5 tests, 42 assertions), PHPStan (0 errors), full PHP syntax lint (2,223 files, 0 errors), and `git diff --check` passed. Database tests used isolated SQLite fixtures; no production wallet or payment records were changed.

## 413. Require an admin audit record for manual UPI verification

- Manual UPI verification saved a captured UTR and reconciled order payment/inventory without recording which administrator approved the proof. An audit outage could still allow the order to become paid without its actor record.
- The API now initializes persistent audit storage before payment writes, records the admin identity and before/after payment and fulfillment state, and commits the paid-order/inventory updates only after the success audit is saved. If that audit fails, order and stock changes roll back while the captured UTR remains in the payment ledger for review/retry. If inventory reconciliation fails, the captured evidence remains and a durable warning event is written separately.
- Added end-to-end isolated SQLite API tests for successful approval, audit-insert failure rollback, and inventory-ledger failure with preserved evidence and warning audit.
- Validation: payment admin suite (179/179), API security suite (349/349), PHP syntax lint for changed files, and `git diff --check` passed. The endpoint tests used isolated SQLite databases; no production orders, UTRs, or inventory were modified.

## 414. Route the pending-payment button through audited UPI verification

- The pending-payment admin page had a second direct database approval handler, bypassing the persistent audit and transactional safeguards added to the canonical UPI API.
- Removed the page's duplicate payment writes. The approval button now submits the selected transaction, saved UTR, order number, and CSRF token to `api/payments/upi_verify.php`; the page shows accessible in-place progress/error/success feedback and reloads only after a committed success. The API validates the selected row's gateway, pending state, UTR, and amount, and uses a conditional status update to reject a stale or concurrently settled selection.
- Added an end-to-end queue-selected approval test, a stale-selection rejection test, malformed-ID validation, and a payment-admin regression that ensures the page delegates rather than writing payment state itself.
- Validation: payment admin suite (179/179), API security suite (351/351), changed-file PHP syntax lint, and `git diff --check` passed. API flow tests used isolated SQLite fixtures; no production payment records were changed.

## 415. Match already-paid UPI retries to the captured transaction

- Manual UPI verification returned success as soon as it saw a paid order, before checking whether the submitted queue row, UTR, gateway, or amount matched the payment that actually paid that order. A stale pending row could therefore be reported as approved even though it was not captured.
- The idempotent response now requires the exact selected transaction (or exact UTR for legacy callers) to belong to this Direct UPI order, be captured, and match the saved order amount. A pending, unrelated, or mismatched row returns HTTP 409 without changing order, transaction, or stock data.
- Added isolated API regressions for rejecting a pending UPI row on a paid order and preserving successful idempotence for the matching captured transaction.
- Validation: API security suite (353/353), payment admin suite (179/179), PHPStan (0 errors), changed-file PHP syntax lint, and `git diff --check` passed. Tests used isolated SQLite fixtures; no production payment records were changed.

## 416. Hide UPI approval for paid or invalid-order queue rows

- The pending-payment page listed pending transaction rows without reading their order state. A row could still show an approval button after its order was paid, its order was missing, or the order's saved payment method no longer matched UPI.
- The queue now joins each pending transaction to its order. It shows a specific review/block message for paid, missing, non-pending, or non-UPI orders and renders the approval form only for an existing unpaid Direct UPI order with a valid 12-digit UTR. The API remains the final authority and rechecks these conditions on submission.
- Added an admin regression that verifies the order join and that each blocking state is checked before the approval button.
- Validation: payment admin suite (180/180), PHPStan (0 errors), PHP syntax lint, admin page smoke check (167 pages, 0 fatals), and `git diff --check` passed.

## 417. Paginate the full pending-payment queue

- The queue limited reads to the newest 50 transactions with no page navigation, so older pending payment attempts were invisible and the badge counted only the loaded slice. Its empty-state copy also implied all payments were verified based only on an empty transaction queue.
- The page now reads the total count, binds a bounded page limit and offset, clamps invalid/out-of-range page requests, shows previous/next navigation and the visible row range, and reports only that no pending transaction rows were found. If the queue changes between the count and row reads, it asks the admin to refresh instead of showing an empty-result claim.
- Added a SQLite regression with 53 pending rows proving page two returns the remaining three rows, keeps descending order, and joins order status for approval guards.
- Validation: payment admin suite (182/182), PHPStan (0 errors), PHP syntax lint, admin page smoke check (167 pages, 0 fatals), Prettier audit-log check, and `git diff --check` passed.

## 418. Make the Orders dashboard pagination controls functional

- The Orders table displayed every loaded row but showed a five-control pagination bar with every button disabled. Its count therefore described the full loaded table rather than a page, and users could not move through long order lists.
- Added 25-row client-side pagination after all existing search/status/payment/advanced filters. First/Previous/Next/Last controls and the visible row range now reflect the filtered result set. Changing pages collapses off-page detail rows and preserves selected matching orders for bulk actions; changing filters resets to page one and clears only selections that no longer match. Pagination controls follow the pale-gold button style and meet a 36px minimum height.
- Added order lifecycle regressions for wired controls and bulk-selection behavior, plus a runtime JavaScript check with 53 rows covering the last page, filtered pages, and selection retained across navigation.
- Validation: order status progression suite, JavaScript runtime check, `node --check` for changed scripts, PHP lint, PHPStan (0 errors), admin page smoke check (167 pages, 0 fatals), and `git diff --check` passed.

## 419. Include configured COD fees in the manual-order preview

- The manual order form calculated its estimate from item subtotal, GST, and shipping only. The server adds the active COD handling fee when the installed orders schema has `payment_fee`, so COD orders could show a lower preview than the saved total.
- Centralized the COD fee lookup in `OrderManager::getConfiguredOrderPaymentFee()` and reused it both for order persistence and the create-order page. The preview now shows the fee and includes it in the estimate only for COD; inactive COD and legacy schemas without `payment_fee` keep the fee at zero.
- Added SQLite coverage for active COD configuration, non-COD methods, inactive COD, and a legacy orders schema without the fee column.
- Validation: payment admin suite (186/186), API security suite (353/353), PHPStan (0 errors), PHP syntax lint, manual-order JavaScript parse, admin page smoke check (167 pages, 0 fatals), and `git diff --check` passed.

## 420. Enable variant selection in manual order creation

- The manual order form sent product and quantity only, while the shared order engine requires a valid active variant for variant-enabled single-piece products. Admins therefore could not create orders for products with color/size variants.
- Added a per-line color/size selector populated with the active variant ID, SKU, and stock. Variant-enabled lines require a selection, include its ID and dimensions in the request, and check both aggregate product stock and selected-variant stock. Zero-stock variants are disabled; full-set lines keep their existing all-variants behavior.
- Added payment-admin regression assertions for the variant payload, required selection, and stock checks.
- Validation: payment admin suite (188/188), API security suite (353/353), OrderManager PHPUnit (27 tests, 194 assertions), ProductCatalog PHPUnit (44 tests, 296 assertions), PHPStan (0 errors), changed-file PHP lint, manual-order inline JavaScript parse, admin page smoke check (167 pages, 0 fatals), and `git diff --check` passed. Runtime order storage remains guarded by the existing server-side variant ownership and conditional stock reservation checks.

## 421. Add permissioned, audited customer balance corrections

- The customer profile editor correctly prohibited direct outstanding-balance edits, but staff had no safe way to fix a documented historical posting error.
- Added a separate `customers.adjust_balance` permission for the standard Admin role; managers and support retain no grant by default. The profile now offers a reason-required signed INR adjustment with an optional supporting reference, append-only ledger history, retry identity, and live balance refresh. Browser retry state stores only a comparison fingerprint rather than the accounting reason/reference. The API locks the customer row before checking retry identity, preventing concurrent duplicate adjustments; it also prevents negative balances and amount overflow, rejects conflicting retries, and commits the balance, ledger row, and durable audit event together.
- Added an ordered ledger/permission migration and updated both schema references. No production migration was applied.
- Validation: API security suite (356/356), admin security suite (1,282/1,282), customer management suite (89/89), migration runner safety (48 checks), full PHPUnit (263 tests, 1,647 assertions), PHPStan (0 errors), full PHP syntax lint (2,223 files, 0 errors), admin page smoke check (167 pages, 0 fatals), JavaScript syntax check, and `git diff --check` passed. Endpoint behavior used isolated SQLite fixtures; production balances were not changed.

## 422. Make PHP-CS-Fixer configuration tolerate absent folders

- The checked-in formatter configuration passed `Frontend` and `Shared` to `Finder::in()` even though neither directory exists in this repository, so PHP-CS-Fixer crashed before running.
- The configuration now filters its intended source directories to those present on disk. The formatter can load and execute; scoped analysis still reports existing formatting differences across legacy PHP files, which remain recorded as repository style debt.
- Validation: PHP lint for the config and a PHP-CS-Fixer CLI smoke run passed; `git diff --check` passed.

## 423. Remove the dead supplier-price import path

- The product text importer advertised a Price field and attempted to write it to `pFormCost`, but the product form had no such control and no `dtSuggestFromCost` implementation. Supplier price text was therefore silently ignored while the importer claimed to support it.
- Removed the missing-field mapping and price example. The importer now states that supplier price/cost text is not imported and asks staff to enter reviewed selling prices in the real pricing controls.
- Validation: product importer regression, API security suite (357/357), PHPStan (0 errors), PHP syntax lint, JavaScript syntax check, admin page smoke check (167 pages, 0 fatals), and `git diff --check` passed.

## 424. Record optional stock-receipt costs without fabricating inventory valuation

- The stock-in flow could record quantity and supplier text, but had no cost field. The inventory cards called wholesale selling-price exposure “valuation,” which could be mistaken for acquisition value or accounting profit.
- Added an optional, validated INR unit-cost field and invoice/receipt reference to manual inward entries. Cost is written to the same append-only inventory movement row and stock/variant updates remain atomic. The stock journal and CSV include recorded costs; unknown and historical costs remain blank. A rerunnable migration and matching schema snapshot add the nullable ledger column. A cost entry fails closed without the migration, preserving both stock and ledger state.
- Aligned reference validation to the ledger’s 100-character column, and relabeled inventory KPIs and CSV outputs as wholesale-price estimates. P&L remains unavailable until receipt-cost coverage, cost-flow policy, and operating-expense records are complete.
- Validation: inventory ledger unit suite (52/52), API security suite (358/358), reports admin suite (269/269), comprehensive suite (388/388), PHPUnit (263 tests / 1,651 assertions), PHPStan (0 errors at 512 MB), PHP syntax scan (2,223 files / 0 syntax errors, plus the new migration integration test), Prettier, inline JavaScript syntax, and `git diff --check`. A MySQL CI regression now verifies the migration is recorded and can rerun twice without changing existing inventory rows.

## 425. Add an audited operating-expense ledger and keep inventory cost claims bounded

- The revenue report had no place to record operating expenses, so its live statement could not show saved expense entries. Added an append-only INR ledger with dated categories, vendor and invoice/payment references, bounded filters, formula-safe CSV export, request idempotency, and linked full reversals. Reversals are posted on the current India date; a unique link and foreign key prevent duplicate reversals and deletion of the source entry.
- Added `reports:manage_expenses`; only the standard Admin and Super Admin can manage this ledger by default. The API enforces that permission and CSRF on writes. Expense rows and their required persistent audit event commit together; an audit-storage failure rolls back the expense. Revenue reports can show saved app-ledger expense totals and row counts, while gross profit and net profit remain unavailable until sale quantities have a documented cost-flow match.
- The audit also found stale inventory report wording that could imply recorded receipt costs already produced a current-stock valuation. The inventory page, navigation, and CSV now distinguish receipt unit costs from current stock cost value and listed-price estimates. The live report does not convert receipt costs into a stock valuation without opening-stock and movement reconciliation.
- Added a rerunnable MySQL candidate migration check for the ledger, self-reference constraint, permission catalog, and Admin grant. No production database was migrated in this work.
- Validation: operating-expense ledger suite (18/18), API security suite (359/359, including the authorized create path), reports suite (270/270), Admin security suite (1,292/1,292), comprehensive suite (388/388), PHPUnit (263 tests / 1,655 assertions), PHPStan (0 errors), admin page smoke test (168 pages / 0 failures), changed-file PHP lint, inline JavaScript syntax, Prettier workflow check, and `git diff --check`. MySQL migration idempotency runs in candidate CI after push.

## 426. Expose every supported Revenue & P&L date range

- Revenue & P&L accepted `yesterday`, `last_month`, and `ytd` in the report/export path, but the visible date controls exposed only five of the eight supported ranges. Added all three missing options and marked each selected option consistently with the current filter.
- The shared report pill group now wraps within its available width, and each range button has a 36px minimum height for mobile touch use.
- Added a regression that compares the page controls to the backend allowlist exactly and checks the responsive wrapping/touch-target rules.
- Validation: reports suite (272/272), PHP lint for changed PHP files, and `git diff --check` passed. No report data was changed.

## 427. Commit shipping mutations only when their audit records persist

- Shipping rate, geographic-zone, and delivery-exception mutations previously returned success when `shipping_audit_logs` insert failed. They now write the mutation and required audit event inside one transaction, roll back on audit failure, and return HTTP 503 with a clear no-change result.
- The rates endpoint no longer creates `shipping_zones` through runtime DDL, which could implicitly commit before the audit transaction. It requires the migration-owned zone and audit tables to be present. Table checks support MySQL and isolated SQLite verification.
- Access to an internal address sheet now also fails closed when its audit event cannot be recorded, so sensitive order address data is not returned without an access record.
- Added isolated SQLite endpoint regressions for failed-audit rollback and successful mutation/audit pairing across all three shipping settings and exception writes.
- Validation: API security suite (361/361), shipping admin suite (113/113), reports suite (272/272), comprehensive application suite (388/388), PHPUnit (263 tests / 1,655 assertions), PHPStan (0 errors at 512 MB), changed-file PHP lint, and `git diff --check` passed. No production shipping records were changed.

## 428. Align report date controls across all report pages

- The eight backend-supported date ranges were available in Revenue & P&L but absent from the other report pages. Added the full allowlist to the dashboard, Sales, Orders, Payments, and Shipping controls, and added a parity regression that checks every page against its PHP range allowlist.
- Moved wrapping rules to a small dedicated stylesheet so the controls remain inside narrow screens without reformatting the large legacy report stylesheet. The controls wrap and provide a minimum 38px touch target.
- Validation: Reports & Analytics suite (277/277), PHP lint for changed PHP, Prettier for the dedicated stylesheet, and `git diff --check`. No report data was changed.

## 429. Preserve shipping-zone active state on edits

- Editing a shipping zone previously sent `is_active: 1` unconditionally, silently enabling inactive rate rows. The zone list now displays state, the edit form loads the saved state, and the API request carries the administrator's selected active/inactive value.
- Added endpoint coverage proving an edit keeps an inactive zone inactive and that activating it requires the explicit active choice. Zone writes and audit records remain atomic.
- Validation: Shipping Admin suite (114/114), API/security suite (364/364), PHP lint, and `git diff --check`. No production shipping-zone records were changed.

## 430. Recover captured manual-UPI reconciliation safely

- A manually verified UPI transaction could be durably captured while order or stock reconciliation failed. Because the ordinary queue hid captured rows and normal approval rejected them, staff had no safe retry path. The queue now surfaces only matching captured Direct UPI rows tied to an unpaid UPI order and labels their transaction state.
- Added an explicit reconciliation retry operation. It requires the saved transaction ID, exact order/UTR/paise amount, INR currency, and the saved manual-verification provenance note; it does not recapture or duplicate the transaction. Normal approval still accepts only pending/authorized rows. Final success also verifies the order's gateway and payment reference match this UTR.
- Added recovery success and negative-case regressions for wrong operation, status, UTR, amount, currency, or provenance. Validation: Payment Admin suite (188/188), API/security suite (364/364), PHPStan (0 errors), comprehensive suite (388/388), full PHPUnit (263 tests / 1,655 assertions), PHP lint, and Prettier for the new report stylesheet. No payment, stock, or production records were changed.

## 431. Show feature-flag read failures separately from an empty registry

- The System feature-flag page converted a failed SELECT into an empty array and showed zero enabled/disabled flags, making a schema or query failure look like a confirmed empty registry. The service now returns an explicit `database`, `query_error`, `demo`, or `unavailable` read status while keeping the legacy list method available.
- The admin page shows registry counts only after a successful read and has distinct empty, query-failure, demo, and unavailable messages. The JSON API includes the same `read_status`, so clients can tell a successful empty result from a failed read.
- Added service tests for confirmed empty, populated, and failed reads, plus an endpoint regression for a malformed registry schema. Validation: feature-flag tests (3/3, 12 assertions), API/security suite (365/365), full PHPUnit (266 tests / 1,667 assertions), comprehensive suite (388/388), PHPStan (0 errors), PHP lint, and `git diff --check`. No production registry rows were changed.

## 432. Expose cron-registry read failures across System views

- The cron service returned an empty list on SQL failure. The scheduler page then showed zero registered/enabled jobs, while the System health panel could report “No registered jobs.” Added a structured cron read result and made the page, API, and queue health pillar carry its `database`, `query_error`, `demo`, or `unavailable` state.
- Counts now appear only after a confirmed registry read. Empty, failed, demo, and unavailable states have separate copy; the System API includes `read_status` for cron-list responses.
- Added SQLite service tests for empty, populated, malformed, and failed registries, plus an API regression against a mismatched schema. Validation: cron read tests (3/3, 15 assertions), API/security suite (366/366), cron-lock safety, full PHPUnit (269 tests / 1,682 assertions), comprehensive suite (388/388), PHPStan (0 errors), PHP lint, and `git diff --check`. No cron jobs were changed or executed in production.

## 433. Preserve migration-ledger read state across the System suite

- The legacy migration history reader converted `_migrations` query errors into an empty list. The migration API and System dashboard could therefore show zero applied migrations when the ledger query had actually failed. Added a structured history read result with `database`, `query_error`, `demo`, and `unavailable` states while keeping the list-only method for existing callers.
- The migration API now returns `read_status`. The System dashboard only displays migration counts after a successful ledger read, and both the dashboard and migration governance page distinguish query failure, demo mode, database outage, and a confirmed ledger result. Migration governance remains read-only.
- Added SQLite regressions for empty, malformed, and populated ledgers, migration governance state, and the API response for a mismatched ledger schema.
- Validation: System read-state tests (9/9, 44 assertions across cron, flags, and migrations), API/security suite (367/367), full PHPUnit (272 tests / 1,699 assertions), comprehensive suite (388/388), PHPStan (0 errors), changed-file PHP lint, and `git diff --check`. No migration SQL was run and no production ledger rows were changed.

## 434. Show structured log read failures alongside fallback data

- The System log reader silently swallowed structured-table query errors. If the local PHP error log was readable, the page and API looked like a complete successful read even though database log records had been skipped. The reader now reports `database`, `query_error`, `partial`, `fallback`, `demo`, or `unavailable` state and identifies the structured-table result separately.
- The SQL now selects the columns the viewer needs explicitly, so an incompatible `system_logs` schema fails as a read error rather than passing an empty query and producing incomplete rows. The admin page warns when results are partial or only from the local PHP error log; the API preserves the same status metadata.
- Added service and endpoint regressions for confirmed empty logs and malformed structured schemas. Validation: System read-state tests (11/11, 53 assertions across cron, flags, migrations, and logs), API/security suite (368/368), full PHPUnit (274 tests / 1,708 assertions), comprehensive suite (388/388), PHPStan (0 errors), 168 admin page smoke checks, changed-file PHP lint, Prettier, and `git diff --check`. No production log records were changed.

## 435. Expose System settings query failures and block unsafe edits

- `getSettings()` returned blank defaults after a `settings` query failure, leaving API clients unable to tell an empty configuration from a broken read. Added a structured settings read result with `database`, `query_error`, `demo`, and `unavailable` states; the System API now includes `read_status` while preserving the existing settings response shape.
- Settings updates now require a successful read of the current values before writing. If the current configuration cannot be read, the save returns a failure and writes zero settings so its audit comparison cannot be based on incomplete old values.
- Added service regressions for empty, populated, and malformed settings tables, plus an API schema-error regression. Validation: System read-state tests (14/14, 64 assertions across cron, flags, migrations, logs, and settings), API/security suite (369/369), full PHPUnit (277 tests / 1,719 assertions), comprehensive suite (388/388), PHPStan (0 errors), 168 admin page smoke checks, changed-file PHP lint, Prettier, and `git diff --check`. No production settings were changed.

## 436. Count only files in Storage directory metrics

- The Storage page incremented its “File Count” for every recursive entry, including directories, and added directory metadata sizes to the displayed byte total. It now skips non-files and validates each file size before counting it. Scan errors continue to show unavailable metrics rather than partial totals.
- Added a regression confirming the page filters entries before both the count and size calculations. Validation: storage metrics test (1/1, 6 assertions), full PHPUnit (278 tests / 1,725 assertions), comprehensive suite (388/388), PHPStan (0 errors), 168 admin page smoke checks, PHP lint, Prettier, and `git diff --check`. No stored files were changed.

## 437. Purge and measure nested application cache files safely

- Application cache purge previously scanned only the top-level cache directory, so nested files survived while the action reported success. Cache inventory counts also included top-level directories but measured only direct file sizes. The shared cache scan now recurses through regular files for both metrics and purge, and the Cache page shows recursive file count and size.
- Purge first completes a full inventory and rejects symlinks or incomplete scans before deleting anything. It removes nested regular files, leaves the directory structure in place, and reports partial failures accurately if a file cannot be removed after preflight. Updated the action description to match its actual cache directory scope.
- Added isolated filesystem regressions for nested metrics, nested deletion, and refusing a nested symlink before any file is removed. Validation: cache tests (4/4, 16 assertions), existing cache-root symlink safety check, full PHPUnit (282 tests / 1,741 assertions), API/security suite (369/369), comprehensive suite (388/388), PHPStan (0 errors), 168 admin page smoke checks, PHP lint, Prettier, and `git diff --check`. The repository cache directory was absent during verification; no project cache files were removed.

## 438. Report backup archive read state accurately

- The backup manager rejected a symlinked backup directory, but the admin page followed that link when checking availability. This made the UI report a healthy empty archive and zero storage even though the backup manager would refuse to read it. The System API also used database connectivity as its backup-list availability flag, mixing two separate states.
- Added an explicit backup read result (`ok`, `unsafe_path`, `unavailable`, or `unreadable`). The backup page now reports the actual archive condition, while the API returns `read_status` and `database_available` separately.
- Added isolated directory and symlink regressions and API/page contract checks. Validation: backup read-state tests (3/3, 8 assertions), backup safety suite (16/16), API/security suite (369/369), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,749 assertions), PHPStan (0 errors at 512 MB), changed-file PHP lint, and `git diff --check`.

## 439. Hide backup actions from roles the API rejects

- The backup page rendered create, download, and delete actions to regular Admin accounts, but the API requires a Super Admin for each operation. Those controls always failed for the visible role.
- The page now shows backup management controls only to a Super Admin and labels the read-only state for regular Admins. File listing remains visible under the existing page permission.
- Added a page/API permission-alignment regression. Validation: backup read-state tests (3/3, 10 assertions), backup safety suite (16/16), API/security suite (369/369), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,751 assertions), PHPStan (0 errors at 512 MB), changed-file PHP lint, and `git diff --check`.

## 440. Expose unavailable backup storage in the dedicated API

- The dedicated backup-list endpoint returned a successful empty list when its archive folder was missing, unreadable, or blocked as a symlink. This gave API clients no way to distinguish a healthy empty store from a failed storage read.
- Reused the SystemManager read-state result in the dedicated endpoint and added `available` plus `read_status`, while preserving its verified-only snapshot list and existing response fields.
- Added endpoint-response and backup safety regressions. Validation: backup read-state tests (3/3, 12 assertions), backup safety suite (17/17), API/security suite (369/369), full PHPUnit (285 tests / 1,753 assertions), PHPStan (0 errors at 512 MB), changed-file PHP lint, and `git diff --check`.

## 441. Match the announcement preview to top-bar placement

- The “Live Storefront Top-Bar Simulator” used the first active announcement even when that record targeted the cart drawer or checkout. The table also said “Active Marquee List” while showing inactive rows.
- The preview now selects only active top-bar announcements and gives a placement-specific empty message. The table label now accurately covers both active and inactive records.
- Added a Marketing regression for placement selection and the table label. Validation: Marketing Section 29 suite (158/158), full PHPUnit (285 tests / 1,753 assertions), changed-file PHP lint, and `git diff --check`.

## 442. Report stale Marketing content deletes as failures

- Curated collections, announcements, share templates, and social channels reported deletion success when the requested row did not exist. SQL `execute()` can succeed while deleting zero rows, and mock deletion also returned true after repeated deletes.
- Each delete path now checks that exactly one saved row existed and was removed. Mock mode checks that the requested ID is present before removal.
- Added repeated-delete regressions for all four resources and an isolated SQLite fixture covering the database branches. Validation: Marketing Section 29 suite (163/163), full PHPUnit (285 tests / 1,753 assertions), PHPStan (0 errors at 512 MB), changed-file PHP lint, and `git diff --check`.

## 443. Reject stale Marketing content updates

- Share-template and social-channel update methods returned success when the requested ID did not exist. Empty updates could also claim success without confirming the row.
- Both database paths now confirm the target record before accepting an update or no-op. Missing IDs fail in database and mock mode. Share-template timestamps now use portable `CURRENT_TIMESTAMP` syntax.
- Added existing-row and stale-ID regressions with an isolated SQLite fixture. Validation: Marketing Section 29 suite (166/166), full PHPUnit (285 tests / 1,753 assertions), PHPStan (0 errors at 512 MB), changed-file PHP lint, and `git diff --check`.

## 444. Verify homepage section IDs before update success

- `updateHomepageSection()` returned success after an SQL update matched no row, including when the caller submitted an empty update. The mock path already checked its saved ID, so database and mock behavior differed.
- Database updates now check for the section before accepting a mutation or no-op. The update timestamp uses `CURRENT_TIMESTAMP` for database portability.
- Extended the isolated SQLite regression to cover existing and missing homepage section IDs. Validation: Marketing Section 29 suite (166/166), full PHPUnit (285 tests / 1,753 assertions), PHPStan (0 errors at 512 MB), changed-file PHP lint, and `git diff --check`.

## 445. Prevent homepage section creation from overwriting an existing key

- The Add Section action used the section-key upsert path and returned the constant ID `1`. Reusing an existing key silently replaced the saved section while the admin page reported a successful create.
- Homepage creation now performs an insert-only write, rejects an existing section key, and returns the actual inserted database ID. Mock storage follows the same uniqueness rule and assigns the next available ID. The form error now directs staff to check for a duplicate key and reload.
- Added mock and SQLite regressions proving duplicate attempts leave existing titles untouched and database creates return the actual ID. Validation: Marketing Section 29 suite (169/169), full PHPUnit (285 tests / 1,753 assertions), PHPStan (477 files, 0 errors), comprehensive suite (388/388), changed-file PHP lint, and `git diff --check`.

## 446. Update cache-purge security assertions for recursive scanning

- The admin-security suite still asserted the former flat-file cache purge implementation. Recursive cache scanning now rejects links through iterator link checks and verifies file containment with a canonical path prefix, so that source-shape assertion failed despite the current purge protections.
- Updated the legacy assertion to check the recursive implementation’s actual link and containment guards. The dedicated cache behavior tests confirm root and nested symlink rejection and nested-file handling.
- Validation: Admin Security suite (1,292/1,292), API Security suite (369/369), SystemCachePurge PHPUnit suite (4/4, 16 assertions), comprehensive admin suite (181/181), page smoke check (168 pages, 0 fatals), and `git diff --check`.

## 447. Reject stale and malformed homepage section toggles

- The `toggle_section` API cast any submitted ID to an integer and used truthiness for visibility. It could report success when a stale ID matched no row, and malformed values could be silently converted into a visibility change.
- The endpoint now validates bounded integer IDs and explicit boolean visibility values. It locks the saved row in a transaction on MySQL, returns 404 when the row is missing, checks write execution, and uses portable `CURRENT_TIMESTAMP` syntax.
- Added isolated SQLite endpoint checks for a valid update, a stale ID, malformed ID, and invalid visibility value. Validation: API Security suite (370/370), PHPStan (477 files, 0 errors), changed-file PHP lint, and `git diff --check`.

## 448. Reject malformed and stale banner mutations

- Banner toggle and delete actions cast submitted IDs directly to integers, which could convert malformed input into a different target ID. They also read and wrote without locking the selected row, and toggle timestamps used MySQL-only syntax.
- Both actions now accept only bounded positive integer IDs, lock existing records in a transaction on MySQL, return 404 for stale IDs, check write outcomes, and use portable `CURRENT_TIMESTAMP` syntax. The isolated SQLite endpoint regression covers valid toggle/delete operations, malformed and oversized IDs, and missing records.
- Validation: API Security suite (371/371), PHPStan (477 files, 0 errors), changed-file PHP lint, and `git diff --check`.

## 449. Enforce the integer limit on homepage section ID strings

- The homepage section toggle accepted numeric string IDs with up to ten digits but applied the database integer limit only to native integer inputs. A string above the supported ID range could therefore pass validation.
- Numeric strings now pass through integer validation and the same 2,147,483,647 upper bound as native integers. Added an oversized-string regression alongside the banner mutation checks.
- Validation: API Security suite (371/371), PHPStan (477 files, 0 errors), changed-file PHP lint, and `git diff --check`.

## 450. Homepage layout controls are not connected to the public renderer

- The admin CMS reads `homepage_sections` and saves section order and visibility through `api/content.php`. The public `index.php` renders fixed hero, category, product, collection, review, and video sections but never reads `homepage_sections`; changing the saved layout therefore does not change what customers see. The older section keys and types also do not define a reliable one-to-one mapping to every current public block.
- The mismatch is documented for a follow-up renderer change. A safe implementation needs an explicit allowlist from saved section keys to existing storefront blocks, including supported visibility and order behavior; arbitrary `section_type` or custom HTML must not become executable storefront content. No public content or section rows were changed during this audit.
- Validation: source trace across `admin/cms/homepage.php`, `api/content.php`, `src/ContentManager.php`, `index.php`, and the marketing migration. This is a confirmed wiring gap, not a runtime outage.

## 451. Connect allowlisted homepage layout records to public sections

- Added an explicit eight-template allowlist for the existing hero, category, featured product, deals, collection, recommended product, review, and video blocks. The public homepage now reads saved visibility, order, title, and subtitle values; unknown keys/types remain non-executable and are marked as having no storefront template in admin. The marketing section form only offers supported templates, and section create/edit values are bounded before persistence.
- Added an idempotent migration that registers the existing public templates without overwriting saved rows. The CMS layout controls now operate on rendered templates, the direct marketing page enforces create/edit/publish roles on POST, and the API rejects visibility toggles for unrendered rows. The migration was not applied to production in this workspace.
- Validation: Marketing Section 29 suite (172/172), API Security suite (371/371), migration runner safety (49/49), PHPStan (478 files, 0 errors), changed-file PHP lint, and `git diff --check`.

## 452. Disable Developer Console controls for unavailable HTTP probes

- The Developer overview, API registry, and API availability matrix exposed clickable Ping controls, but `DeveloperManager::pingEndpoint()` deliberately makes no HTTP request and returns unavailable. The overview also called the page a live health check and described request telemetry as real time even though no telemetry writer is connected.
- Replaced the three active probe actions with disabled, labeled unavailable controls; removed the dead client-side ping helper; renamed the page and registry state labels to separate inventory from live health. The safe API action continues to return unavailable rather than simulated results.
- Validation: Developer admin suite (49/49), API Security suite (371/371), PHPStan (0 errors), changed-file PHP lint, JavaScript syntax check, Prettier, and `git diff --check`.

## 453. Disable Developer Console queue actions until a processor exists

- The queue page exposed Run All, Run Now, and Retry controls even though `DeveloperManager` returns unavailable for every execution and retry request. Queue records could be listed, but no processor or retry handler was configured.
- Disabled the execution and retry controls, removed the unused client handlers, and clarified that counts describe saved records rather than operational readiness or worker activity. The API continues to fail closed and records no simulated job result.
- Validation: Developer admin suite, API Security suite, PHPStan, changed-file PHP lint, JavaScript syntax/format checks, and `git diff --check`.

## 454. Label the API Registry as documentation and cURL examples

- The Developer overview and API Registry called the page an interactive playground/live tester, but its available actions only show endpoint specifications and copy cURL commands; it does not issue test requests.
- Renamed the page affordances to API Registry and cURL Examples, and state that live request testing is unavailable. No network request behavior was added.
- Validation: Developer admin suite, PHPStan, changed-file PHP lint, and `git diff --check`.

## 455. Mark Developer API key records as non-authenticating

- Diagnostics offered API key creation and revocation even though both service methods fail closed; the create modal also described a plaintext token as successfully generated. The API does not authenticate these registry records.
- Removed the unreachable mutation dialogs and handlers, disabled create/revoke controls, labeled stored rows as registry-only state, and added a persistent notice that listed records do not authorize requests. Demo rows are identified as sample data.
- Validation: Developer admin suite, API Security suite, PHPStan, changed-file PHP lint, and `git diff --check`.

## 456. Separate API key registry demo and database read states

- `getApiKeys()` treated every mock-mode state as demo data, including a missing or failed database connection, and converted query exceptions into an empty list. The API then returned success and the admin page could mistake an outage for an empty registry.
- Added explicit `database`, `demo`, `unavailable`, and `query_error` read states. Only explicit demo mode returns sample rows; API and admin views now expose failures separately from a confirmed empty database result.
- Validation: Developer admin suite, API Security suite, PHPStan, changed-file PHP lint, and `git diff --check`.

## 457. Separate webhook and queue outages from demo and empty states

- Webhook and queue readers used mock-mode fallback rows when the database was missing, and API/UI readers could report an empty result as if the database query succeeded. The Developer overview also rendered a zero webhook count during a read failure, while the API registry still described live probes and showed fabricated uptime in its sample response.
- Webhook and queue records now return samples only in explicit demo mode and expose `database`, `demo`, `unavailable`, or `query_error` read states. API read failures return errors; admin counts and empty states show unavailable instead of zero. Queue totals use a database aggregate instead of silently counting only the newest 1,000 records. Telemetry now leaves the unmeasured lifetime webhook total null and names its capped result count `recent_webhooks_returned`. Updated the endpoint specification and HMAC helper description to match the implemented read-only capabilities and unavailable live metrics.
- Validation: Developer admin suite (65/65), API Security suite (371/371), full PHPUnit (285 tests / 1,757 assertions), comprehensive admin suite (181/181), PHPStan (0 errors), changed-file PHP lint, and `git diff --check` passed.

## 458. Match the Custom HMAC option to the Developer API

- The webhook HMAC tool offered a Custom provider with the standard raw-body hex digest and `X-Signature` header, but the API gateway allowlist rejected `custom` with HTTP 400.
- Added `custom` to the API allowlist and covered both its expected signature/header and continued rejection of unknown gateway values through unit and API-security tests.
- Validation: Developer admin suite (68/68), API Security suite (371/371), PHPStan (0 errors), changed-file PHP lint, and `git diff --check` passed.

## 459. Validate Developer Console page filters before database access

- The queue page passed raw `$_GET['status']` into a string-typed service method, so array-shaped query input could cause a TypeError. Webhook page filters also reached database code without scalar and allowlist checks.
- Queue status now accepts only the five supported values. Webhook status and direction use explicit allowlists, and gateway values must match the API's bounded slug format. Invalid or array-shaped values safely fall back to `all` before reads.
- Validation: Developer admin suite (69/69), PHPStan (0 errors), changed-file PHP lint, and `git diff --check` passed.

## 460. Report actual Developer Console migration ledger state

- The Developer Console used a file-only migration status with zero verified records, while its row normalization defaulted migrations to executed and supplied the fabricated timestamp `Canonical Live`. The page also hardcoded an up-to-date claim, a database engine/version, the current time for missing execution dates, and an MD5 placeholder as a checksum. This could make unapplied migrations appear deployed.
- Developer migration status now comes from `SystemManager::getMigrationGovernance()`. Applied, pending, and orphaned counts are reported only after a successful database ledger read; demo, missing, or failed reads keep statuses and totals unknown. The migration API exposes the ledger read state, and the page labels checked-in file SHA-256 separately from recorded execution history. The misleading system-page button label was corrected to match the linked read-only governance page.
- Added SQLite manager and API regressions for an applied migration, pending files, and a ledger query failure. Validation: Developer admin suite (74/74), API Security suite (371/371), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,757 assertions), PHPStan (478 files, 0 errors), changed-file PHP lint, and `git diff --check` passed.

## 461. Select the requested order from the shipping dashboard tracking link

- The Shipping dashboard's Saved Status action linked to `tracking.php?order_id=…&awb=…`, but the tracking hub ignored both query parameters and always selected the newest order on page load. Staff could land on a different order's status dossier after clicking a specific row.
- Added bounded query selection that prioritizes an ID belonging to the loaded order set, falls back to a matching saved AWB or order number, and shows an explicit no-match state for invalid or stale selectors. Directly opening the tracking hub without selectors keeps its existing latest-order default.
- Added unit coverage for ID priority, case-insensitive AWB lookup, order-number lookup, stale and malformed selectors, and default behavior. Validation: Shipping admin suite (115/115), tracking selector/history suite (10 scenarios), full PHPUnit (285 tests / 1,757 assertions), PHPStan (478 files, 0 errors), changed-file PHP lint, inline JavaScript syntax check, and `git diff --check` passed.

## 462. Validate and audit WhatsApp Lead Pipeline status updates

- The status endpoint cast `lead_id` to an integer before validating its type, so array-shaped identifiers could be coerced to a different customer ID. It also cast status arrays to strings and treated a missing status as `active`. After updating a customer's status, it ignored audit-log failures and still returned success. Successful approvals also left the table badge, filters, and pending count stale.
- The endpoint now requires a bounded positive integer/string ID and an explicit supported status. The status update and persistent before/after audit record share one transaction; a stale ID returns 404, while an audit failure rolls back and returns unavailable. The Lead Pipeline now separates trade-tier and account-status filters, includes the missing retailer tier, reports when more than 100 records exist, and refreshes the row badge/filter state and shown pending count after approval.
- Added API regressions for malformed and oversized values, successful persisted updates and audit records, stale IDs, audit rollback, and result truncation. Added executable client-side filter tests for mixed tier/status selections and empty results. Validation: WhatsApp API suite (12/12), WhatsApp CRM suite (42/42), API Security suite (374/374), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,757 assertions), PHPStan (0 errors), JavaScript unit tests (8/8), changed-file PHP lint, targeted ESLint, JavaScript syntax check, and `git diff --check` passed. PHP CS Fixer reports style differences across the six touched PHP files; no auto-format was applied to avoid unrelated churn.

## 463. Add an audited WhatsApp template editor

- The WhatsApp template endpoint accepted array-shaped fields through string casts, ignored persistent audit failures after saving, and returned the template key as a made-up Meta reference when no Meta ID was recorded. The Templates page had no create/edit controls, so staff could not manage the saved templates from the admin module.
- Added a notifications-edit-permission-gated create/edit form with safe field binding, explicit local active state, and a refresh after a confirmed save. The API now validates scalar types, UTF-8, and field limits; generates a per-template key when creating; preserves explicit Meta IDs and local active/inactive state; and commits the template with a durable audit entry. Audit records keep a content hash rather than a copy of the message body, and an audit failure rolls the template change back.
- Added regressions for malformed fields, create/edit state, generated keys, RBAC, exact Meta references, and audit rollback. Validation: WhatsApp CRM suite (44/44), WhatsApp API suite (12/12), API Security suite (378/378), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,757 assertions), PHPStan (0 errors), JavaScript unit tests (11/11), changed-file PHP lint, inline JavaScript syntax check, targeted ESLint (0 errors; two pre-existing inline-handler warnings), and `git diff --check` passed.

## 464. Add permission-gated, audited WhatsApp template deletion

- The saved WhatsApp template cards supported create and edit, while `NotificationManager` already had a delete primitive. The admin page and WhatsApp API did not expose a delete action, leaving template CRUD incomplete.
- Added a styled confirmation and Delete button only for admins with `notifications/delete` access when templates were confirmed to come from the database. The API requires POST and CSRF, validates a positive 32-bit template ID, selects and deletes only the `whatsapp` channel, and returns 404 for stale IDs. A persistent audit entry with a SHA-256 content summary commits in the same transaction; audit failure rolls the deletion back. The UI reloads after confirmed success and restores the action on failure.
- Added regressions for method and CSRF enforcement, malformed/stale IDs, channel isolation, permission checks, persisted audit, audit rollback, and browser request/error behavior. Validation: WhatsApp CRM suite (45/45), WhatsApp API suite (12/12), API Security suite (381/381), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,757 assertions), PHPStan (0 errors), JavaScript unit tests (13/13), changed-file PHP lint, JavaScript syntax check, and `git diff --check` passed.

## 465. Bind the WhatsApp composer to saved templates without synthetic recipient data

- The Templates page showed a fixed customer name, a phone number, and sample order totals before a saved template was selected. Its disabled dispatch button still had an active form handler that could POST those preview fields, and the generic template helper replaced order variables with invented sample values. The API correctly rejected dispatch, but the composer could expose sample recipient details in an unnecessary request and make the preview look like a real order.
- Removed the fixed name/phone/order data and the dispatch form handler. The composer now initializes from the first saved local template, reports a clear empty/unavailable state, labels local active status and unverified Meta state, and keeps order variables visible until real order context is available. The optional preview name remains client-side; no recipient phone is collected. Template API test wording now describes local saved records instead of claiming Meta pre-approval.
- Added browser-unit coverage for initial template binding, empty state, preserved placeholders, organization-name substitution, and absence of synthetic recipient/order data or dispatch submission. Validation: WhatsApp CRM suite (47/47), WhatsApp API suite (12/12), API Security suite (381/381), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,757 assertions), PHPStan (0 errors), JavaScript unit tests (16/16), changed-file PHP lint, JavaScript syntax and ESLint, Prettier, and `git diff --check` passed.

## 466. Keep older WhatsApp conversations searchable while paging

- Inbox search filtered only the currently loaded conversation page. When a search query was entered, the UI hid the Load older button, so older conversations could never be searched from that state. The search label also did not disclose its loaded-page scope.
- Kept older-page loading available during searches, labeled the field as a search of loaded conversations, and show matching, loaded, and total counts. When there are no current matches but more pages remain, the empty state directs staff to load older conversations before treating the search as complete.
- Added an executable client-side regression that searches for a conversation on the next page, loads that page without clearing the query, and verifies the count and final no-more-pages state. Validation: WhatsApp CRM suite (47/47), WhatsApp API suite (12/12), API Security suite (381/381), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,757 assertions), PHPStan (0 errors), JavaScript unit tests (17/17), inbox PHP lint, JavaScript syntax and ESLint, Prettier, and `git diff --check` passed.

## 467. Keep WhatsApp conversation paging stable as new inbound activity arrives

- Conversation paging used `OFFSET` against a list ordered by the latest inbound message. A new sender arriving between page requests shifts every later offset, which can repeat the last conversation or skip an older one while staff search loaded pages.
- Added a validated timestamp/message-ID cursor to the conversation API and fetch one lookahead row to report `has_more` accurately. The inbox now carries the server-issued cursor between pages while preserving offset support for older callers. Cursor filtering uses the same latest-message ordering as the conversation list.
- Added API coverage that inserts a newer conversation between page reads and confirms the cursor page still returns the next older conversation, plus malformed-cursor rejection. Updated inbox browser-unit coverage to verify cursor requests. Validation: WhatsApp API suite (12/12), API Security suite (381/381), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,757 assertions), PHPStan (0 errors), JavaScript unit tests (17/17), changed-file PHP lint, JavaScript syntax/ESLint, Prettier, and `git diff --check` passed.

## 468. Keep notification test forms open after failed dispatch

- The notification hub, channel consoles, and template test dialog closed or reloaded after every `sendTest()` promise, including API failures and network errors. The shared dispatcher correctly returned `success: false` and showed an error, but the follow-up page action then erased the message and the entered form values.
- Added a shared success gate and applied it to the WhatsApp, email, SMS, push, notification hub, and template test forms. Failure responses now leave the current form and modal in place; only a confirmed `success: true` runs the existing close/reload action.
- Added executable unit coverage for false, missing, string-valued, and successful result states, plus coverage that all six test-dispatch handlers use the gate. Validation: Notification Admin suite (94/94), comprehensive admin suite (181/181), full PHPUnit (285 tests / 1,757 assertions), PHPStan (0 errors), JavaScript unit tests (19/19), changed-page PHP lint, JavaScript syntax, ESLint, and `git diff --check` passed.

## 469. Make duplicate Product Reviews routes CSRF-safe and failure-aware

- The newer `/admin/products/reviews/` pages posted directly to the protected Reviews API without the shared CSRF helper. Their forms reloaded after failed saves, and moderation treated any parseable response as success. Database read helpers also collapsed SQL errors into empty arrays, allowing the dashboard and pending queue to claim there were no reviews during a storage failure.
- Routed mutations through `dtAdminFetch`, require both a successful HTTP response and an explicit JSON `success: true`, and keep failed review/reply forms open. Bulk approve/reject now use the API's bounded batch endpoint and retain failed rows; bulk delete reports partial results and fails closed if confirmation UI is unavailable. Pending moderation returns its request promise and removes a row only after confirmed success. Review list and count reads now use checked PDO statements so unavailable/query-error states remain distinct from a confirmed empty result.
- Added route-contract and executable browser-side regressions for CSRF request routing, response validation, preserved editor state, failed moderation behavior, and row removal after success. Validation: Reviews Admin suite (92/92), Admin Security suite (1,294/1,294), full PHPUnit (285 tests / 1,757 assertions), JavaScript unit tests (22/22), PHPStan (0 errors), changed-page and test PHP lint, and `git diff --check` passed.

## 470. Keep Product Catalog bulk actions aligned with persisted state

- Product delete error handlers removed rows or reloaded after transport failures, and the bulk editor closed on failed writes. Featured bulk removal launched one request per product and reloaded whether requests succeeded or failed. Best Sellers and New Arrivals offered a Remove action that cleared `is_featured`, which did not remove products from their sales/date-derived lists. The catalog bulk editor used hardcoded brand names without sending a brand field, and its visible stock labels did not match API-supported values.
- Product delete, duplicate, bulk delete, and bulk edit now require successful HTTP plus JSON confirmations before reporting or reflecting completion; failed writes keep the affected row or editor visible. Featured removal uses one bounded persisted bulk update and checks the affected count. Computed sales/date hubs now expose export instead of the misleading removal action. Bulk brand edit uses active brand IDs and validates them in `ProductCatalog::bulkUpdate`; stock status fields now send the supported enum values.
- Added coverage for active/inactive/malformed bulk brand IDs, catalog status/brand wiring, computed-list action semantics, and browser-side delete/duplicate/bulk-delete failures. Validation: ProductCatalog bulk tests (2/2 targeted; full PHPUnit 286 tests / 1,763 assertions), Product List Controls (12/12), Admin Security (1,294/1,294), API Security (381/381), JavaScript unit tests (25/25), PHPStan with 512 MB CLI limit (0 errors), changed-file PHP lint, and `git diff --check` passed.

## 471. Make Attribute and Variant admin actions truthful on failure

- Attribute create, edit, delete, and term actions did not consistently validate both HTTP status and an explicit JSON `success: true`. Delete/edit network or JSON failures could trigger a reload, and delete handlers could dereference a missing response body. Bulk delete reloaded after partial failure without identifying which records failed. If the styled confirmation modal was unavailable, single and bulk destructive actions ran immediately. Attribute list query failures also appeared as a confirmed empty list. The variant toolbar called a page reload “Refresh live stock,” which overstated what the action does.
- Centralized Attribute API response validation, kept forms and failed rows visible on errors, reported partial bulk outcomes with the first API reason, and blocked destructive actions when the styled confirmation controller is unavailable. Attribute storage failures now show an unavailable state instead of a no-attributes state. Renamed the variant toolbar action to “Reload variant data” to match its behavior.
- Added executable regressions for rejected/malformed/network responses, confirmation fallback, partial bulk outcomes, and the variant reload action. Validation: Attribute admin regressions (7/7), JavaScript unit tests (32/32), Admin Security (1,294/1,294), API Security (381/381), comprehensive admin suite (181/181), PHPUnit (286 tests / 1,763 assertions), PHPStan (478 files / 0 errors), changed-page PHP lint, ESLint, Prettier, and `git diff --check` passed.

## 472. Keep incomplete catalog reads out of inventory views and exports

- `ProductCatalog::getAll(true)` can return an empty or partial list when its shared `Database::query()` calls fail. Inventory overview and low-stock pages treated that as a real empty catalogue; stock receipt, dispatch, and reconciliation forms rendered empty selectors without explaining the read failure; stock CSV export checked only the product count and could omit variant records when variant storage could not be read.
- Added one inventory catalog reader that compares mapped products with a direct product count and verifies mapped active variant rows against the live variant table. Overview/watchlist and stock forms now distinguish a verified empty catalogue from unavailable or incomplete data; inward/outward/reconciliation submits are disabled until live data is complete. Stock CSV exports return HTTP 503 without creating a file when either product or variant data cannot be verified. Legacy variant schemas without a status column remain supported.
- Added SQLite coverage for complete, missing-variant-table, legacy-schema, and unavailable-connection states. Validation: Inventory Ledger suite (57/57), PHPUnit (286 tests / 1,763 assertions), comprehensive admin suite (181/181), PHPStan (479 files / 0 errors), changed-page PHP lint, and `git diff --check` passed.

## 473. Reject ambiguous product CSV import headers

- Product CSV import mapped each normalized header to its last occurrence and selected the first supported alias for a catalog field. Duplicate columns or combinations such as `title` plus `product_title` could therefore silently discard one column and import values from the other without telling staff.
- Added a shared header parser that strips the export BOM, rejects duplicate headers after case/whitespace normalization, and rejects multiple aliases for the same product field before database access. Added focused PHPUnit cases and an API wiring regression.
- Validation: Product CSV header tests (3/3), API Security suite (382/382), full PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), PHPStan (480 files / 0 errors), changed-file PHP lint, and `git diff --check` passed.

## 474. Paginate the complete payment transaction ledger

- The main Payments page showed only the newest 100 transactions, without pagination or a total filtered count. Older transactions were reachable through CSV export but hidden from the interactive audit table. Gateway, status, search, and page query values also lacked scalar/allowlist checks.
- Added a filtered transaction count, bounded 100-row pages, range and page labels, and Previous/Next links that preserve active filters. Added the Bank Transfer / NEFT gateway filter. Malformed filters are cleared with a visible notice, and search input is limited to 200 characters. Export remains complete across all filtered rows and is disabled while ledger storage is unavailable.
- Validation: Payment Admin suite (190/190), full PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), PHPStan (480 files / 0 errors), changed-page PHP lint, and `git diff --check` passed.

## 475. Keep unavailable default-address data out of customer exports

- Customer Export Studio disclosed failed order-history reads, but the separate default-address query silently converted failures into blank pincodes. The Pincode option remained selectable, and direct CSV downloads always included that unverified column while the audit record claimed a fixed 20-field export.
- Added an explicit address read state and visible notice. The Pincode checkbox is disabled when address storage is unavailable, bulk field toggles leave disabled fields unchecked, and direct CSV output omits Pincode while recording its actual field count. Type selectors now reject malformed/non-allowlisted values; malformed preset scopes safely fall back to All Customers. Updated the customer suite to use the shared SQLite compatibility helper and remove the PHP 8.5 deprecation.
- Validation: Customer Management suite (92/92), full PHPUnit (289 tests / 1,769 assertions), PHPStan (480 files / 0 errors), changed-file PHP lint, and `git diff --check` passed.

## 476. Reject malformed order export query arrays cleanly

- Order CSV selection and direct format downloads cast query values without first requiring scalar strings. Requests such as `ids[]=42` could emit an array-to-string warning, and `format[]=csv` could raise a PHP type error instead of returning the export endpoint's controlled client error.
- Order export now rejects non-string IDs and formats with HTTP 400 before parsing or invoking string functions. Updated an Admin Security regression that still expected the previous inventory export's inline count check after the shared verified-catalog reader replaced it.
- Validation: Admin Security suite (1,295/1,295), full PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), PHPStan (480 files / 0 errors), changed-file PHP lint, and `git diff --check` passed.

## 477. Guard order document IDs and return-tab filters

- Order detail, invoice, packing-slip, shipping-label, and account-ledger pages passed `id` directly to `trim()`. Array-shaped query values such as `id[]=123` could raise a PHP type error rather than a controlled client response. The returns partial also cast an array-shaped `tab[]` value to a string.
- All five document pages now return HTTP 400 for non-string IDs before reading order data. The returns partial maps malformed tab values to the All Returns view. Added regression coverage across each route and the partial.
- Validation: Admin Security suite (1,296/1,296), full PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), PHPStan (0 errors), lint for all changed PHP files, and `git diff --check` passed.

## 478. Prevent customer account ledgers from showing another account or invented terms

- The full-page customer ledger silently fell back to the latest order when its requested order was absent or invalid. Its account-history query used customer ID, phone, and name as OR conditions, which could mix distinct accounts. If history reading failed, it displayed one order as a complete ledger. The customer summary also used example phone, GSTIN, tier, and credit-limit values instead of saved profile data.
- The ledger now requires an explicitly selected existing order, matches account history by customer ID or one exact fallback identity, and returns HTTP 503 instead of generating a partial statement when history cannot be confirmed. Customer contact, GSTIN, tier, credit limit, and fallback address come from saved customer/order records and show “Not recorded” when absent. Escaped the dynamic document title and removed the now-unreachable empty-ledger branch.
- Validation: Admin Security suite (1,297/1,297), full PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), PHPStan (0 errors), changed-file PHP lint, and `git diff --check` passed.

## 479. Route order-detail ledger actions to the complete server report

- The order-detail page intercepted “View Ledger” and opened a client-side modal that calculated lifetime totals from orders already present in the browser. The detail page does not load the full order list, so the modal could display empty or incomplete account totals beside the complete server ledger.
- The “View Ledger” link now opens the validated server-backed ledger directly, and the unused modal is no longer rendered on the order-detail page. Printing and spreadsheet export remain available from the complete report.
- Validation: Admin Security suite (1,298/1,298), ledger JavaScript suite (2/2), full PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), PHPStan (0 errors), changed-file PHP lint, and `git diff --check` passed.

## 480. Avoid ambiguous customer-name matching in account ledgers

- The account ledger still grouped historical orders by exact customer name when neither customer ID nor phone was recorded. Exact names are not unique identifiers and could combine separate businesses' balances.
- The ledger now uses the saved customer ID when present, exact saved phone when available, and otherwise only the explicitly selected order. Added a regression that rejects customer-name history queries.
- Validation: Admin Security suite (1,298/1,298), full PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), PHPStan (0 errors), changed-file PHP lint, and `git diff --check` passed.

## 481. Preserve combined search and return-type filters

- The RMA screen applied search and return-type filters independently. Each handler reset row visibility without considering the other active filter, so using both controls could display rows outside the selected type or erase valid search results.
- Added shared filter state and a single row-visibility pass so type and text filters compose regardless of interaction order. Invalid type values fall back to All Types, and malformed search values clear safely. Added executable regression tests for filter composition and malformed inputs.
- Validation: JavaScript unit tests (34/34), customer RMA suite (11/11), Admin Security suite (1,298/1,298), API Security suite (382/382), comprehensive admin suite (181/181), changed-page PHP lint, ESLint, and `git diff --check` passed.

## 482. Align refund filters and labels with saved order methods

- Refund filtering compared display strings such as “UPI” and “Razorpay” against raw saved methods such as `direct_upi` and `razorpay`, so common selections returned no rows. The queue called this field a payout method/gateway even though it reads `orders.payment_method`, and omitted Cashfree and other supported checkout methods.
- Added normalized allowlisted filter groups for UPI, Razorpay, Cashfree, bank transfer, wallet, credit, COD, WhatsApp, and unrecorded methods. The table and detail modal now identify the value as the original order payment method; refund payout details remain accurately described as unrecorded. Added regression tests for aliases, case, blank values, and picker coverage.
- Validation: JavaScript unit tests (36/36), Payment Admin suite (190/190), changed-page PHP lint, ESLint, and `git diff --check` passed.

## 483. Align Orders filters with saved channels and payment methods

- The Orders advanced filter labelled “Credit / Debit Card” searched the saved order payment method for `credit`, so it returned B2B credit orders. Online card/gateway orders are stored under gateway methods such as Razorpay and Cashfree. WhatsApp is also a supported saved order channel but had no segment option.
- Replaced the card filter with an Online Gateway group matching Razorpay/Cashfree, added explicit B2B credit, wallet, COD, and WhatsApp payment choices, and added the WhatsApp order segment. Added executable tests that verify gateway orders exclude credit-ledger orders and WhatsApp orders appear under both relevant filters. Clarified optional browser-storage catch blocks so the touched Orders list passes ESLint cleanly.
- Validation: JavaScript unit tests (39/39), Order status progression suite, comprehensive admin suite (181/181), changed-component PHP lint, ESLint, new-test Prettier check, and `git diff --check` passed.

## 484. Resolve numeric order references without database-ID collisions

- Order lookup combined numeric database IDs, business order numbers, and tracking identifiers in unordered `OR` queries. A numeric order number could therefore open, update, or delete a different order whose database primary key had the same value. Status writes also repeated an `id OR order_number` selector after resolving an order.
- Added deterministic lookup priority: business order number first, numeric database-ID fallback second, and tracking identifiers afterward; carrier callbacks prefer their AWB when the expected carrier is supplied. Status writes now target only the locked row's primary key. Updated order detail, address-edit, and shipping-label lookups plus internal admin links to prefer the saved order number, while the detail page accepts an explicit `db_id` for database-key links. Added a collision regression proving details/status resolve the numeric business number and deletion preserves the unrelated row.
- Validation: Order status progression suite, focused OrderManager PHPUnit (27/27, 194 assertions), JavaScript unit tests (39/39), comprehensive admin suite (181/181), system comprehensive suite (388/388), changed PHP lint, full ESLint (0 errors, 333 warnings), Prettier checks for the audit and Orders regression test, and `git diff --check` passed. Prettier reports style differences in the two touched Orders JS modules.

## 485. Keep order-note and shipping-document actions on the saved order reference

- Internal order notes checked the numeric database ID before the order number, so a numeric business reference could save notes against another row. The shipping summary also built address-sheet and packing-slip links from `db_id`, although those document routes now resolve business references first.
- Order-note lookup now checks the exact order number before a bounded database-ID fallback. Shipping-summary actions pass the saved order reference, and the Orders regression suite verifies the lookup order and link identifier.
- Validation: Order status progression suite, API Security suite (382/382), comprehensive admin suite (181/181), changed PHP lint, and `git diff --check` passed.

## 486. Use the order-detail route parameter in payment and coupon ledgers

- Payment transaction details and coupon usage rows linked to `/admin/orders/view.php?order_number=...`, but the order detail page accepts `id` or `db_id`. Both “View Order” actions therefore opened the missing-order state.
- Changed both links to pass the saved order number through `id` and added a regression assertion that rejects the unsupported `order_number` query parameter in these admin views.
- Validation: Order status progression suite, Payment Admin suite (190/190), Marketing Admin suite (172/172), changed PHP lint, and `git diff --check` passed.

## 487. Encode refund order references for links and preserve their raw value in scripts

- The Refunds table used an HTML-escaped order number as a query-string value and also passed that display-escaped version into JavaScript. HTML escaping protects markup but does not percent-encode query delimiters, and the JavaScript argument could show entity text for unusual legacy references.
- The order link now URL-encodes the raw saved reference, the visible text remains HTML-escaped, and the JavaScript payload receives the raw value through script-safe JSON encoding.
- Validation: Payment Admin suite (190/190), changed PHP lint, and `git diff --check` passed.

## 488. Make the customer dossier's full order stream filter work

- The Customer Dossier passed a customer ID in the Orders page's `search` query value, but the search input ignored URL values and client-side order rows did not include customer IDs. The action therefore opened the unfiltered order stream.
- The Orders search now safely pre-fills from the query string and applies the initial value on load. Order rows expose their saved customer ID, and a `Customer #ID` search matches only that exact customer even if another order reference contains those digits. The clear-search control appears for a pre-filled query.
- Validation: JavaScript unit suite (40/40), Customer Management suite (92/92), Order status progression suite, PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), changed-file PHP lint, targeted ESLint, and `git diff --check` passed.

## 489. Reject malformed and unsupported notification/review page filters

- Notification template/log and review list/audit pages passed raw query values into `trim()`, integer casts, or manager filters. Array-shaped query values such as `search[]=x` could raise PHP errors or warnings, while unsupported filter values were still forwarded to the data layer.
- The affected pages now accept scalar search fields with explicit length bounds, validate IDs and ratings, and restrict channel/category/status/tab filters to options supported by each screen. Invalid inputs safely fall back to the unfiltered view.
- Validation: Notifications Admin suite (96/96), Reviews Admin suite (95/95), PHPUnit (289 tests / 1,769 assertions), comprehensive admin suite (181/181), PHP syntax checks for changed pages and test files, and `git diff --check` passed.

## 490. Validate inventory export and report role query values

- The Inventory Export page called `trim()` on the raw `type` query value, and the customer/role report pages passed raw role values into report logic. Array-shaped type or role queries could raise PHP errors, and unsupported strings could leave the UI in an invalid filter state.
- Inventory export now accepts only `stock` or `ledger`. Customer and role reports validate scalar role choices and fall back to All when a value is malformed or unsupported.
- Validation: Inventory Ledger suite (58/58), Reports Admin suite (278/278), PHP syntax checks for changed pages and tests, and `git diff --check` passed.

## 491. Validate failed-payment and webhook filters

- Failed-payment and webhook pages cast URL query values to strings before filtering saved ledger rows. Array-shaped queries generated PHP warnings, while unsupported gateways/statuses could remain selected even though the filter UI offered different values.
- Both pages now accept scalar searches capped at 200 characters and allowlist their gateway/status filters. Malformed or unsupported values are cleared and shown in a visible notice.
- Validation: Payment Admin suite (192/192), PHP syntax checks for changed pages and tests, and `git diff --check` passed.

## 492. Normalize central audit filters and export only the selected normalized values

- Central, commerce, catalog, and security audit pages cast query values directly or allowed unsupported dropdown values. Arrays could trigger PHP warnings, impossible dates could reach the manager, and pagination links retained malformed parameters. CSV export also copied the raw browser query even after the page had cleared invalid filters.
- Added shared audit query readers for scalar bounded text, allowlisted values, real ISO calendar dates, and positive page numbers. Invalid values now clear with a visible notice; inverted date ranges clear together. Pagination links and CSV export are built from normalized filters. Audit pages validate the requested page against the result count before asking the manager for a later page.
- Validation: Audit suite (135/135), Admin Security suite (1,308/1,308), syntax checks for all changed PHP files, and `git diff --check` passed.

## 493. Expose every saved login outcome in user audit filters

- User security-event and login-audit screens accepted query arrays and unknown filter values. Login search had no length bound, and persisted `rate_limited` attempts were absent from the status selector.
- Added scalar-safe, bounded normalizers and server-side category, severity, and status allowlists. Added the saved rate-limited outcome to the login filter and verified that the manager can retrieve it. Existing count-based page clamping remains in place.
- Validation: Admin Security suite (1,308/1,308), syntax checks for both pages and the regression suite, and `git diff --check` passed.

## 494. Paginate complete catalog and security audit histories

- Catalog and security audit pages fetched only the latest 500 events and then filtered them in memory. Older matching entries were hidden once newer unrelated events exceeded that cap. Neither page had navigation to reach all matching records, and storage failures appeared as empty histories.
- Moved catalog and security-domain filtering into `AuditManager::getLogs()`, use the full matching total and 25-row pages, added Previous/Next navigation, and show a distinct unavailable state. The security and catalog filters now preserve their selection as users navigate.
- Validation: Audit suite (135/135), Admin Security suite (1,308/1,308), syntax checks for all changed PHP files, and `git diff --check` passed.

## 495. Reject malformed role selectors in the permissions matrix

- The role-permission page cast `role` directly to a string. A request such as `role[]=admin` could emit an array-to-string warning, while an unsupported role silently displayed the Admin matrix.
- Role selection now accepts only bounded scalar slugs present in the loaded role list. Invalid values fall back safely to Admin and show a visible notice. Added executable regression checks for array, unsupported, and valid role values.
- Validation: Admin Security suite (1,312/1,312), syntax checks for the permissions page and test, and `git diff --check` passed.

## 496. Validate audit detail record identifiers

- The forensic detail page converted the raw `id` query value directly to an integer. Array-shaped IDs could emit an integer-conversion warning, and malformed scalar IDs were indistinguishable from a normal missing record.
- Added a positive bounded record-ID reader, a visible invalid-ID notice, and regression coverage for array-shaped and valid IDs.
- Validation: Audit suite (139/139), PHP syntax checks, and `git diff --check` passed.

## 497. Harden payment detail and price history query filters

- Payment detail looked up transaction IDs and order references after raw integer/string casts. Price history passed raw filters and page values to its manager, accepted unsupported tier/type values, and built export URLs from the unnormalized browser query. Its shared pagination links also discarded the active filters.
- Payment details now use bounded scalar lookup readers. Price history validates search, tier, type, page, and export inputs, checks the page count before loading a requested later page, and builds CSV URLs from normalized values. Pagination now preserves safe filters, and demo/unavailable history is labelled clearly.
- Validation: Payment Admin suite (193/193), price history suite (53/53), PHP syntax checks for changed files, and `git diff --check` passed.

## 498. Reject malformed catalogue IDs and query flags

- Product, category, brand, attribute, variant, and subcategory screens coerced query IDs directly. Array-shaped IDs could warn or collapse to an unintended record, and legacy attribute/variant routes could silently open record 1 when their ID was absent. Catalogue preview, merchandising, collection state, and export tabs also accepted raw query values.
- Added a shared scalar-safe admin input reader and applied it across product/catalogue detail routes and embedded components. Missing or malformed legacy IDs no longer select record 1, and boolean/tab query flags now require exact scalar values.
- Validation: content/marketing suite (201/201), comprehensive admin suite (181/181), API Security suite (382/382), changed PHP syntax checks, and `git diff --check` passed.

## 499. Validate admin API pagination, enums, and custom audit fields

- Admin-security and pricing APIs converted pagination and IDs without useful range checks and passed unsupported enum values toward manager filters. Audit pagination and detail IDs were only shape-checked, custom audit writes accepted arbitrary field shapes, and payment method lookup coerced array-shaped channels.
- Added bounded numeric validation and allowlists to the affected APIs. Custom audit text now has schema-aligned limits, snapshots must be arrays, JSON object values are recursively normalized without losing nested data, and payment channels require a supported scalar value.
- Validation: Admin Security suite (1,314/1,314), Audit suite (143/143), Payment Admin suite (195/195), price history suite (55/55), API Security suite (382/382), changed PHP syntax checks, and `git diff --check` passed.

## 500. Reject malformed marketing write fields before CRUD

- Banner and curation pages validated some IDs but still cast other submitted fields directly. Array-shaped titles, URLs, placements, statuses, actions, or display-order values could trigger warnings or be coerced before a write.
- Both pages now require scalar POST fields before reading form values or invoking CRUD operations and display an invalid-form error for malformed submissions.
- Validation: content/marketing suite (201/201), PHP syntax checks for both pages and the suite, and `git diff --check` passed.

## 501. Bound integration log and product report filters

- Integration log filters passed raw gateway/status values into a typed manager method, so array-shaped queries could fail at runtime. Product report `limit` used only a lower bound and could request an unbounded SQL result size.
- Integration logs now accept only gateway and status options present in their controls, validate the result limit, and show a visible fallback notice. Product reports restrict their limit to 25, 50, or 100 and safely use 50 for malformed or unsupported values.
- Validation: Integrations suite (166/166), Reports suite (280/280), changed PHP syntax checks, and `git diff --check` passed.

## 502. Reject malformed customer and legacy delete IDs

- Customer dossier routes removed all non-digits before lookup, so unrelated text such as `abc42` could resolve customer 42 and array-shaped IDs could warn. Legacy category and product delete pages cast submitted IDs before mutation, allowing malformed values to target an unintended record.
- Added a strict customer reference parser that accepts canonical positive IDs and exact `CUST-<id>` references only. Dossier/detail/edit routes and all six embedded customer panes use it, and category/product deletes reject malformed IDs before calling SQL or ProductCatalog.
- Validation: Customer Management suite (99/99), Admin Security suite (1,316/1,316), changed PHP syntax checks, and `git diff --check` passed.

## 503. Validate marketing slider, template, and collection form shapes

- Slider, share-template, and collection forms cast IDs and passed submitted text/numeric values into CRUD logic without checking their shapes. Array-valued actions or fields could warn, and invalid IDs could target the wrong record after coercion.
- These pages now reject non-scalar POST fields before reading or mutating data, use positive IDs, allowlist actions/statuses/channels, and validate slider display order between 0 and 99. Invalid forms show a visible message.
- Validation: content/marketing suite (204/204), PHP syntax checks for the three pages and suite, and `git diff --check` passed.

## 504. Reject malformed admin login credentials and CSRF tokens

- Both the primary admin login route and its legacy alias passed raw email/password values to `trim()` and passed a raw CSRF value to a `?string` validator. Array-shaped input could therefore throw before the normal login failure path.
- Both routes now verify the CSRF value is null or a string before validation, and require scalar email/password values before trimming. Malformed credentials receive the same generic error as invalid credentials.
- Validation: Admin Security suite (1,320/1,320), PHP syntax checks for both login routes and the suite, and `git diff --check` passed.

## 505. Validate coupon and homepage CMS form shapes

- Coupon and homepage CMS writes passed raw submitted fields into `trim()`, numeric casts, and CRUD methods. The homepage's saved order map is intentionally nested, so it needed explicit per-entry validation while preserving the valid reorder form.
- Coupon writes now validate scalar fields, action names, and delete IDs before database operations. Homepage writes validate scalar fields, supported actions/visibility values, section IDs/templates/order, while accepting only a valid `order[...]` map for reorder requests.
- Validation: content/marketing suite (206/206), PHP syntax checks for both pages and suite, and `git diff --check` passed.

## 506. Reject malformed legacy category and product create forms

- Legacy category and product forms still read submitted fields directly. Array-shaped names, descriptions, images, or product attributes could reach `trim()` or the catalog manager after the delete IDs had already been hardened.
- Both forms now reject non-scalar POST values before reading action fields or calling CRUD, and display an error while preserving the existing scalar-only form submissions.
- Validation: Admin Security suite (1,320/1,320), PHP syntax checks for both pages and suite, and `git diff --check` passed.

## 507. Validate announcement and SEO write forms

- Announcement and SEO forms cast or trimmed raw action and field values before persistence. Malformed arrays could fail request handling, and announcement status/placement values were not restricted to visible form choices.
- Announcement writes now validate scalar fields, action, status, placement, and positive IDs. SEO writes validate scalar fields and the supported save action. Both pages display a clear error for invalid requests.
- Validation: content/marketing suite (208/208), PHP syntax checks for both pages and suite, and `git diff --check` passed.

## 508. Reject unsupported report and coupon API filters

- Reports accepted unsupported status/channel/role values after checking only their shape. An unknown order status could make the manager omit its status predicate and return every order status. Coupon list filters also accepted unsupported values and returned a misleading empty result.
- Added per-action report filter allowlists and supported coupon status/channel allowlists. Blank coupon filters continue to mean “all”; matching is normalized case-insensitively before querying.
- Validation: API Security suite (384/384), PHP syntax checks for both APIs and suite, and `git diff --check` passed.

## 509. Add migration-backed customer dossier notes

- The customer notes API queried, inserted, and deleted `customer_notes`, but no migration or canonical SQL snapshot defined the table. Customer note operations therefore failed on databases installed from the current migration ledger.
- Added an idempotent customer-notes migration and aligned both canonical SQL snapshots with the API's seven columns. A single `(customer_id, is_important, created_at, id)` index supports the dossier list ordering, and the customer foreign key cascades note cleanup when `CustomerManager` removes an eligible customer.
- Added a candidate-only MySQL integration check for migration-ledger recording, schema columns/index/FK, repeated migration execution, API-shaped insert/read/delete, and customer cascade cleanup. Wired it into Candidate Quality with an explicit `CANDIDATE_MYSQL=1` guard.
- Validation: Migration Runner Safety suite (52/52), Customer Management suite (99/99), changed PHP syntax checks, and `git diff --check` passed. The disposable-MySQL integration check was added to CI but not run locally because no explicitly marked `APP_ENV=testing` candidate database is configured; its guard blocks before connecting.

## 510. Block new payment intents while a capture awaits reconciliation

- Razorpay and Cashfree webhooks save verified capture evidence before inventory reconciliation. If reconciliation fails, the payment remains captured while the order can still show `pending`; payment initialization previously checked only the order state and could create a second payable gateway order.
- Payment initialization now checks the saved transaction ledger after confirming order ownership and pending state. Any captured transaction blocks a new intent across all gateways with `409 payment_reconciliation_required`. If the ledger cannot be checked, initialization fails closed with `503 payment_history_unavailable`.
- Added an endpoint regression that seeds captured Razorpay and Cashfree transactions on pending orders and verifies cross-gateway retries are rejected without adding another ledger row.
- Validation: API Security suite (385/385), PaymentManager suite (20 tests / 121 assertions), Payment Admin suite (195/195), PHP syntax checks for changed files, and `git diff --check` passed.

## 511. Make operating-expense regression fixtures use the business timezone

- Candidate CI runs PHP in UTC, while reversals are dated in the store's `Asia/Kolkata` timezone. Around local midnight, the expense fixtures used UTC's date and their reversal used the next Indian business date, so the same-day report assertion counted only part of the ledger.
- The regression fixture now derives its date from `Asia/Kolkata`, matching the production reversal rule and removing the UTC/IST boundary flake.
- Validation: Operating Expense Ledger suite (18/18), PHP syntax checks for the changed test, and `git diff --check` passed.

## 512. Keep native browser dialogs out of admin JavaScript

- Admin JavaScript currently uses the styled confirmation wrapper, but CI did not prevent a future direct `alert()` or `confirm()` call from reintroducing browser-native dialogs.
- Added a Candidate Quality gate that scans nested admin JavaScript for direct native dialog calls while allowing namespaced wrappers such as `_confirm()`. The check uses standard `grep` so it runs on GitHub-hosted runners without extra packages.
- Validation: no direct native dialog calls were found in admin JavaScript; five guard-pattern cases passed, including bare and namespaced native calls plus the `_confirm()` wrapper, and `git diff --check` passed.

## 513. Remove unsupported EBITDA claims from the revenue report

- The revenue report labeled net retained profit as EBITDA, although the report does not capture depreciation or amortization and its demo expense rows are illustrative. That label overstated what the displayed calculation represented.
- Removed EBITDA from the revenue KPI and statement row; the existing CSV already used the more accurate “NET RETAINED PROFIT” label.
- Validation: Reports Admin suite 281/281, including an assertion that the page contains no EBITDA claim; changed-file PHP syntax checks and `git diff --check` pass.

## 514. Label saved order totals without claiming cash collection

- The revenue query sums every order not marked cancelled, so its total can include unpaid and refunded orders. The page and CSV previously called that value billed revenue, which implied invoice or payment status the query does not verify.
- Renamed the figure to recorded order value and disclosed that cash collection and refund reconciliation are not represented; the report continues to keep profit unavailable without matched purchase costs.
- Validation: the Reports Admin suite checks the page and CSV wording; changed-file PHP syntax checks and `git diff --check` pass.

## 515. Surface purchase-receipt cost coverage without implying COGS

- Inward stock rows can save an optional unit receipt cost, but operators had no inventory overview showing how many received units had a cost entry or how many remained uncosted.
- Added a read-only summary for positive inward movements with costed/uncosted unit counts, movement counts, recorded receipt amount, and unit-weighted coverage. It explicitly states that receipt totals are not current-stock valuation or sales COGS. Missing schema/query data displays unavailable rather than zero.
- Validation: Inventory Ledger suite 63/63, including SQLite costed/uncosted totals, exclusion of order deductions and negative movements, readable-empty vs unavailable states, and query-error handling; full PHP lint passed 2,244/2,244, and final changed-file lint plus `git diff --check` pass. No inventory rows were changed.

## 516. Make inward stock receipt retries idempotent

- The stock-in page disabled its button while a request was pending, but a lost response followed by a retry could still increment product and variant stock twice and add duplicate receipt-cost evidence.
- Inward receipt submissions now carry a session-persisted random key, and the form fails closed if browser storage cannot preserve it across retries. The API requires a well-formed key; `ProductCatalog::adjustStock()` stores its hash and a request fingerprint in the same transaction as stock and ledger changes. Matching retries return the original result without another adjustment; changed payloads return 409, and missing migration storage fails closed with 503. Existing rows remain untouched.
- Added a metadata-guarded migration and isolated MySQL CI check for both columns, the unique key, reruns, and unchanged movement history.
- Validation: Inventory Ledger suite 67/67, API Security suite 385/385, full PHP lint 2,245/2,245, inline JavaScript syntax check, and `git diff --check` pass. No production inventory rows or databases were changed.

## 517. Make manual stock dispatches and reconciliations retry-safe

- The inward-stock endpoint already required a persisted request key, but manual outward dispatch, physical reconciliation, inventory overview quick-adjust, and the legacy product quick-adjust caller could still apply the same stock mutation twice after a lost response.
- Every manual `adjust_stock` API call now requires a valid 64-character request key. Dispatch, reconciliation, overview, and product-list callers keep that key across uncertain retries and rotate it after a confirmed success or an explicit key/payload conflict. The API also rejects a blank reason for explicit physical-count reconciliation; the adjustment form no longer supplies a hidden default reason. Stock movement replay and missing-schema messages now describe all movement types.
- Added regression coverage for missing outward keys, blank reconciliation reasons, caller wiring, and duplicate outward/reconciliation requests producing only one ledger entry and stock change.
- Validation: Inventory Ledger suite 70/70, API Security suite 385/385, PHP syntax checks for changed files, `node --check admin/products/products.js`, and `git diff --check` pass. No production inventory rows or databases were changed.

## 518. Make variant API stock writes retry-safe and preserve omitted stock

- Variant creation, matrix generation, single saves, and bulk updates call `ProductCatalog::adjustStock()` directly. The API previously passed no idempotency key; blank-SKU creation and matrix rows could also use random identifiers, allowing a retry to create another stocked variant. A single variant edit with no `stock_qty` field silently treated the omission as a request for ten units.
- Variant stock-changing actions now require a 64-character retry key and derive one ledger key per affected variant. Generated SKUs are deterministic and stay within the schema's 50-character limit. Existing variant edits preserve their current stock when the request omits `stock_qty`; the default initial stock of 10 remains for new variants and generated matrices, and requests that can apply it require a retry key. Missing idempotency columns return HTTP 503 and roll back the enclosing variant transaction.
- Added regression coverage for key requirements and malformed keys, stable variant SKU identity, omitted-stock preservation, and fail-closed behavior when the ledger migration is absent.
- Validation: API Security suite 388/388, Inventory Ledger suite 72/72, Admin Security suite 1,320/1,320, changed-file PHP syntax checks, and `git diff --check` pass. No production inventory rows or databases were changed.

## 519. Verify Cashfree captures against the actual payment amount

- The Cashfree webhook trusted `data.order.order_amount` before `data.payment.payment_amount`. Cashfree's documented webhook examples include a successful payment where the order amount is 2 and the individual payment amount is 1; accepting the order amount could settle the full order and decrement stock for a partial capture.
- Successful payment callbacks now verify and record the amount and currency from the signed payment object. Failed payment attempts retain their actual payment details while their provider order is checked against the saved full order amount. Order-only callbacks can use the order amount, while a present but incomplete payment object fails closed. Added regression coverage for partial amounts, missing payment values, order-only fallback, and endpoint wiring. Updated the API reference to describe the actual webhook checks.
- Validation: Payment Admin suite, PaymentManager PHPUnit, changed-file PHP syntax checks, Prettier for `API.md`, and `git diff --check` passed. Tests used local fixtures and provider-shaped sample data; no live payment or production order was accessed.

## 520. Restrict FTPS uploads to tracked, in-project files

- The dry-run FTPS helper walked every file under its selected deploy directories. Untracked local files could enter the upload manifest, and `Path.is_file()` followed symlinks, allowing a link from a deploy directory to expose an external secret or artifact.
- Manifest discovery now requires Git-tracked paths, rejects symlinked/non-regular files, and verifies each resolved file remains inside the repository. Added a regression test for tracked files, untracked files, and symlinked external secrets, and wired it into Candidate Quality.
- Validation: deployment manifest safety test, Python syntax compilation, deployment dry run, changed workflow formatting, and `git diff --check` passed. No FTPS connection or production upload was attempted; FTPS credentials remain unconfigured.

## 521. Preserve and reconcile signed partial Cashfree captures

- Signature helpers and static source checks did not prove the Cashfree endpoint's HTTP response, event ledger, order transition, transaction recording, and replay behavior worked together. Partial captures were rejected without preserving the signed provider's real captured funds, and Cashfree kept retrying the non-200 response.
- The endpoint now verifies the provider order against a saved full-order attempt, records signed capture amount/currency as captured evidence, and only marks an order paid or adjusts stock when settlement is safe. A mismatched capture or additional capture from this or another gateway stays pending, is visible to payment reconciliation, and receives HTTP 200 after durable recording so Cashfree stops retrying. The saved-order check can still find the original full-order attempt after partial capture rows are added. Storage failures remain retryable with HTTP 503.
- Added an isolated loopback PHP HTTP fixture with temporary SQLite storage. It sends signed partial, follow-up, cross-gateway, and full capture payloads through the real route and replays the full event. It asserts partial evidence is retained and reconciled, earlier captures prevent automatic settlement, a clean full capture settles once, and replay cannot add another capture. Candidate Quality runs it with SQLite explicitly enabled.
- Validation: Cashfree webhook integration suite (6/6), Payment Admin suite (198/198), API Security suite (388/388), full PHPUnit (289 tests / 1,783 assertions), PHP syntax checks, Prettier, and `git diff --check` passed. No provider credentials, live payment, production database, or customer data were used.

## 522. Verify Cashfree event recovery after transient settlement failure

- The endpoint is expected to roll back a capture transaction when order settlement fails, mark the webhook event failed, and allow Cashfree to retry the same signed event. Existing tests covered replay after success but did not exercise recovery after a durable processing failure.
- Extended the isolated HTTP/SQLite regression to reject one order-payment update with a temporary trigger. It verifies the first delivery returns retryable HTTP 503 with no saved capture or paid order, the webhook event is marked failed, and the same signed event succeeds after the simulated fault is removed. It confirms one captured row and a processed event after retry.
- Validation: Cashfree webhook integration suite (8/8), PHP syntax check, and `git diff --check` passed. The transient failure is confined to a disposable SQLite fixture; no live payment or production row was accessed.

## 523. Preserve expense idempotency keys across page reloads

- Expense create/reversal retries reused their key only while the current page remained open. If the server committed a ledger row but its response was lost and the administrator refreshed, the next submission generated a new key and could append the same financial entry again.
- Expense requests now store a random retry key plus a SHA-256 fingerprint in tab-scoped session storage. Matching normalized payloads reuse the key after reload; changed payloads receive a new key; confirmed saves clear the saved request state. If secure fingerprinting or session storage is unavailable, the page sends no mutation.
- Added JavaScript unit coverage for reload recovery, normalized payload matching, changed-payload rotation, per-entry reversal keys, confirmed-save cleanup, and storage failure. Updated the admin security assertion for the persistent helper.
- Validation: expense idempotency JavaScript suite (4/4), operating-expense ledger suite, admin security suite, full JavaScript unit suite, PHP syntax, and `git diff --check` passed. Tests use in-memory session storage and local database fixtures only.

## 524. Store receipt suppliers as structured inventory evidence

- Stock-in already collected a supplier/consignor name, but only copied it into free-text reason text. Inventory ledger reports and CSV exports could not reliably group receipts by supplier.
- Added an optional `receipt_supplier` column to inward inventory movements, the stock-in API, ledger display, and CSV export. Supplier identity participates in the receipt retry fingerprint, is limited to 120 characters, and is accepted only for inward movements. The migration is rerunnable and fails closed before changing stock when the column is missing. Historical reason text is not parsed or backfilled.
- Receipt unit costs and supplier names remain receipt-level evidence. This change does not calculate current inventory valuation, COGS, or profit.
- Validation: Inventory Ledger suite, API Security suite, PHP syntax checks, migration regression wiring, and `git diff --check` pass. Local checks use fixtures; no production inventory rows or database were changed.

## 525. Include structured suppliers in inventory ledger search

- Inventory search covered SKU, reason, reference, and product title. A receipt written directly through the API could have a structured supplier value without repeating that name in its reason, making it invisible to supplier searches.
- Ledger rows and pagination counts now search `receipt_supplier` when the column exists, and the search label names supplier. Older schemas continue using the existing search fields until the supplier migration is applied.
- Validation: Inventory Ledger suite (77/77), including structured supplier search/count and legacy-schema fallback, PHP syntax, and `git diff --check` pass.

## 526. Make database backups consistent and prove restore in candidate CI

- Snapshot creation streamed separate tables without a shared database read view, so concurrent order or inventory writes could produce a backup assembled from different committed moments. CI checked only the backup file's header/schema/footer and did not restore a saved snapshot.
- Snapshot creation now refuses database views and non-InnoDB tables, then streams through one read-only `REPEATABLE READ` transaction. Failed output rolls the read transaction back and removes the partial file.
- Added a candidate-only MySQL round-trip: create a real snapshot, verify its hash, change a fixture value, restore the snapshot, and assert the saved value returns. The check requires the explicit testing environment and candidate/test database suffix.
- Validation: backup safety suite (19/19), changed-file PHP syntax, workflow formatting, and `git diff --check` pass. The MySQL round-trip runs in GitHub Candidate Quality; no production database was used.

## 527. Refuse database snapshots that would omit programmable objects

- The SQL snapshot serializes tables and rows but does not serialize triggers, stored routines, or scheduled events. Without a guard, a backup could pass its table-level integrity check while silently losing database behavior on restore.
- Snapshot creation now checks the current schema's visible trigger, routine, and event metadata and refuses to publish a snapshot when any such object exists. Candidate MySQL integration coverage creates each object type and confirms backup creation fails closed before removing the fixtures and performing the restore round-trip.
- Validation: backup safety suite, candidate-only MySQL integration, changed-file PHP syntax, workflow formatting, and `git diff --check`. Production database objects were not inspected or modified.

## 528. Require database grants that expose all snapshot object metadata

- MySQL filters trigger and routine metadata according to the current account's object privileges. An account could therefore see zero metadata rows while missing objects owned by other definers.
- Snapshot creation now inspects the account's direct grants and requires schema/global `TRIGGER` and `EVENT` privileges plus a schema/global grant that exposes routines before trusting object counts. Accounts that cannot prove this visibility get an actionable failure before table enumeration or file creation. Candidate CI verifies a restricted read-only user is refused, while its fully privileged application account still detects root-created unsupported objects and completes restore verification.
- Validation: backup safety unit and candidate-only MySQL integration; no production grants or database objects were accessed or changed.

## 529. Remove fake credentials from developer cURL examples

- The developer API registry generated Bearer-token snippets for admin/session endpoints even though API-key authentication and key lifecycle are unavailable. Those snippets could not authenticate and made the disabled API-key feature appear usable.
- cURL generation is now limited to public GET endpoints without session or CSRF requirements. Other rows show a disabled cURL action, and the API returns an explicit unavailable response instead of a fake token placeholder.
- Validation: Developer & API Admin suite, changed-file PHP syntax, Prettier, and `git diff --check`; no API key was created or used.

## 530. Make public GET cURL examples executable

- The shipping registry listed `calculate` as its default action, while the real route accepts `check_pincode` and requires a pincode. Its generated public GET example omitted both query values and returned HTTP 400.
- Public GET snippets now include required parameters only when the registry supplies safe scalar examples. Shipping metadata matches the route's `check_pincode` default and sample pincode; endpoints with required parameters but no usable example are ineligible for a generated snippet.
- Validation: Developer & API Admin suite (79/79), changed-file PHP syntax, Prettier, and `git diff --check`; no live shipping request or production data was used.

## 531. Reject trailing data in Cashfree HMAC timestamps

- The HMAC sandbox checked Cashfree timestamps with a `$`-anchored numeric pattern. PHP permits `$` to match just before a final newline, so an API caller could submit a timestamp with trailing newline data and receive a malformed generated header.
- The sandbox now requires the numeric timestamp to end at the actual end of input. Added a regression that sends a timestamp with a trailing newline and requires a validation error.
- Validation: Developer & API Admin suite (80/80), Shipping Admin suite (115/115), changed-file PHP syntax, Prettier, and `git diff --check`; no webhook or provider request was sent.

## 532. Verify Cashfree API payment currency against the saved intent

- The client-return verification path fetched Cashfree payment details and checked the amount, but ignored the provider's `payment_currency` and passed a hardcoded `INR` value into the capture commit. A non-INR provider response could therefore be recorded as an INR capture if its numeric amount matched.
- Cashfree API verification now reads the currency from the saved intent, requires the provider response currency to match it, and passes the verified currency through capture reconciliation. Missing, malformed, whitespace-padded, or different currencies fail closed. Added helper regressions for valid INR, USD, missing, and malformed values.
- Validation: PaymentManager PHPUnit (20 tests/134 assertions), Payment Admin suite (198/198), PHP syntax for changed files, Prettier, and `git diff --check`; provider calls used no live credentials.

## 533. Scan all Cashfree attempts for the saved successful payment

- Cashfree's order-payment lookup returns transaction attempts for the order. Client-return verification stopped at the first `SUCCESS` row even if its amount or currency did not match the saved intent, so a later successful attempt matching the exact saved amount and currency could be missed.
- Verification now scans successful attempts and accepts only one with the saved amount and currency; a supplied payment ID remains pinned to that exact attempt. Failed attempts, partial captures, malformed money values, and currency mismatches cannot satisfy the full payment intent.
- Validation: PaymentManager PHPUnit (20 tests/142 assertions), full PHPUnit (289 tests/1,802 assertions), Payment Admin suite (198/198), Cashfree webhook integration (8/8), changed-file PHP syntax, Prettier, and `git diff --check`; no live provider or production data was used.

## 534. Return retryable statuses for payment-provider verification failures

- Razorpay and Cashfree lookup failures were mapped to HTTP 409/400 even for missing server credentials, network timeouts, provider throttling, and provider 5xx responses. Callers could treat a temporary provider outage as a permanent payment conflict.
- Payment verification now returns HTTP 503 for unavailable credentials and retryable transport/provider errors, HTTP 502 for malformed upstream success responses, and HTTP 409 for a payment/order conflict. The response body stays generic and does not expose provider payloads.
- Validation: PaymentManager PHPUnit (21 tests/150 assertions), full PHPUnit (290 tests/1,810 assertions), Payment Admin suite (198/198), API Security suite (388/388), Cashfree webhook integration (8/8), changed-file PHP syntax, Prettier, and `git diff --check`; no live provider request was made.

## 535. Distinguish dashboard query failures from empty order data

- Dashboard query helpers returned zero or an empty array after a failed read without exposing the read state. This let failed order, sales-series, and fulfillment queries look like a genuinely empty database; the order list payload also considered the database connection alone sufficient to claim order data was available.
- Scalar and row-set helpers now track successful, unavailable, and failed reads. The overview warns when a dashboard source is unavailable, order totals and pipeline counts render `N/A` on failed reads, sales analytics label their source unavailable, and all order-preview empty states distinguish a successful empty result from a failed query. The browser order table receives availability from its actual order-list read.
- Updated the comprehensive admin suite's cURL example check to use the canonical public health endpoint key and assert that the generated public GET command contains no credential header.
- Validation: dashboard regression (134/134), comprehensive admin suite (181/181), full PHPUnit (290 tests/1,810 assertions), full workspace PHP lint (2,247 files, 0 syntax errors), changed-file PHP syntax checks, Prettier, and `git diff --check`. All checks used local fixtures; no production database was accessed or modified.

## 536. Do not show zero refund follow-up totals when reconciliation is unavailable

- The refunds page correctly marked settlement evidence unknown when the payment ledger or reconciliation query failed, but pending, gateway, and credit follow-up totals and filter counts still printed zero. Those values were incomplete because they depended on the missing evidence.
- Follow-up amounts, case counts, and pending/gateway filter counts now display an em dash until order data, the payment ledger, and reconciliation are all available. Confirmed empty data still renders zero when all three reads succeed.
- Validation: Payment Admin suite (199/199), changed-file PHP syntax, and `git diff --check`. No live payment, refund, or production data was accessed.

## 537. Distinguish an unavailable customer list from a confirmed empty directory

- The customer page already received the customer read status, but only serialized the rows to JavaScript. When the customer query failed and returned an empty array, the browser rendered the normal “No Customers Yet” state and suggested adding a customer.
- The page now passes its read status to the directory renderer. A failed read displays “Customer Data Unavailable” with a reload action; a confirmed empty directory retains the add-customer action.
- Validation: Customer Management suite (100/100), changed-file PHP syntax, and `git diff --check`. No customer records were modified.

## 538. Preserve verified gateway captures when order settlement fails

- Razorpay and Cashfree payment verification previously committed the provider capture in the same transaction as order payment and stock settlement. Inventory or audit failure could roll back the verified capture row after the gateway had already charged the customer. Cashfree webhooks had the same encompassing transaction.
- Verified capture evidence now commits first; order payment, inventory decrement, and inventory-ledger writing remain a separate atomic settlement. Cashfree webhook retries reuse the one durable capture row. The verification API returns HTTP 202 with an explicit reconciliation state when capture is saved but settlement fails, and checkout does not show order success or clear the cart in that state.
- Validation: PaymentManager PHPUnit (22 tests/164 assertions), Cashfree webhook integration (8/8, including failed settlement then same-event retry), Payment Admin suite (200/200), changed-file PHP syntax, and `git diff --check`. Provider requests and production payment data were not used.

## 539. Rate-limit public retailer KYC status lookups

- The public retailer KYC status endpoint accepted unlimited valid phone lookups, allowing callers to enumerate whether a phone had a verified or pending trade account. It now limits requests to 30 per client IP and 5 per normalized phone in a 15-minute window. The existing fail-closed limiter returns 503 if its counter storage cannot be checked.
- Added an endpoint regression covering five allowed checks and a sixth `429 rate_limited` response. The test uses isolated synthetic IP and phone keys so repeated local suite runs do not inherit prior counters.
- Validation: API Security suite (406/406), changed-file PHP syntax, and `git diff --check`; no live customer records were queried or modified.

## 540. Rate-limit public retailer KYC applications

- The public retailer KYC submission endpoint had CSRF protection and input validation but no request throttling. Valid submissions now use the shared fail-closed limiter with 30 requests per client IP and 5 per normalized phone in a 15-minute window. Input validation runs before consuming a rate-limit slot.
- Added a regression that verifies five requests reach the unavailable-storage response and the sixth is rejected with `429 rate_limited`; existing canonical-phone save and KYC status checks remain covered.
- Validation: API Security suite (406/406), changed-file PHP syntax, and `git diff --check`; all KYC API test data was synthetic.

## 541. Derive retailer verification only from KYC approval

- The public KYC status response treated any active customer account as KYC verified. An active retail account whose retailer application was pending could therefore receive contradictory `kyc_status: pending` and `is_verified: true` values.
- `is_verified` now becomes true only for the explicit `kyc_status: verified` state. Added a regression for an active account with pending KYC.
- Validation: API Security suite (406/406), changed-file PHP syntax, and `git diff --check`; only synthetic customer data was used.

## 542. Keep retailer contact and shop names in their own fields

- Retailer KYC submission appended the shop name to the contact's `name` and left `business_name` unchanged for existing customers. The endpoint now saves the contact name and optional shop name separately for both new and existing records; omitting a shop name preserves the saved business name.
- Added synthetic API regressions for new-account insertion and existing-account update, including persisted contact name, business name, and pending KYC status.
- Validation: API Security suite (407/407), changed-file PHP syntax, and `git diff --check`; no production customer data was used.

## 543. Include active retail KYC applications in the admin review queue

- The admin pending queue only selected pending accounts of trade types. Existing active `retail` customers whose KYC application was pending were therefore hidden from review.
- The queue now includes retail, retailer, wholesale, and reseller records when either account activation or KYC review is pending. Updated the queue description and added a regression for the widened filter.
- Validation: API Security suite (407/407), Customer Management suite (100/100), changed-file PHP syntax, and `git diff --check`; no production customer data was used.

## 544. Save retailer GST business names without overwriting contact names

- The GST Profile form sent its company name through the personal `name` field, so saving a tax profile could overwrite the account contact while leaving the registered business name stale.
- The API now writes that value to `business_name`. The retailer page syncs its cached company/business-name fields from the saved API response. Added persistence and client-state regressions.
- Validation: API Security suite (409/409), changed-file PHP syntax, `node --check` for the retailer script, and `git diff --check`; synthetic account data only.

## 545. Re-review changed trade identities and enforce KYC on portal pages

- GST profile saves previously dropped PAN when the UI omitted it and left trade KYC verified after a business name, GSTIN, or PAN change. Tax profile updates now preserve omitted PAN values, reject removing the last GSTIN/PAN identity, and atomically move changed trade identity to pending review; unchanged identity stays verified and unchanged GST retains its admin verification flag. The SQL evaluates the old identifiers for the KYC decision before writing replacement values, matching MySQL's left-to-right single-table assignment behavior.
- Wholesale, retailer, and reseller pages now load through `Auth::getVerifiedCurrentUser()`, which rejects inactive or unverified trade sessions before rendering server-side account data. Legacy `wholesaler` role values are treated as business accounts for KYC enforcement. The GST UI reflects the review state and avoids claiming live tax verification.
- Validation: API Security suite (411/411), Auth PHPUnit (33 tests/174 assertions), changed-file PHP syntax, `node --check` for the retailer script, and `git diff --check`; all account data was synthetic.

## 546. Preserve trade tax identity across profile and tax saves

- Contact-only profile updates in the retailer, wholesale, reseller, and shared account APIs supplied empty GSTIN/PAN defaults even when the request omitted those fields. That could erase saved tax identifiers and trigger an unnecessary KYC reset. These endpoints now update GSTIN/PAN only when explicitly supplied.
- The wholesale tax form wrote its registered business name into the personal contact field. Retailer, wholesale, and reseller tax saves now share one server-side handler that preserves omitted PAN/GSTIN values, validates submitted GSTIN/PAN and business-name length, refuses removal of the last valid trade identifier, re-reviews changed business identity, and returns saved account data without claiming government GST verification.
- Wholesale and reseller browser state now refreshes from the canonical API response, including saved GSTIN, PAN, KYC, and GST verification state.
- Validation: API Security suite (414/414), changed-file PHP syntax, `node --check` for wholesale and reseller scripts, and `git diff --check`; all account records were synthetic.

## 547. Reopen KYC after administrator edits to trade identity

- The audited customer edit path could change a verified trade account's business name, GSTIN, or PAN while keeping its previous verified KYC and active status. Replacing GSTIN also left the previous administrator GST verification flag attached to the new number.
- Customer updates now validate submitted GSTIN/PAN, prevent removing the final valid trade identifier, and move changed trade identities to pending KYC with pending account status. Changing GSTIN clears its administrator verification flag; changing only the business name or PAN retains verification of the unchanged GSTIN. The customer API's existing transaction and audit write still wrap the update.
- Validation: API Security suite (415/415), CustomerManager PHPUnit (27 tests/140 assertions), changed-file PHP syntax, and `git diff --check`; all customer rows were synthetic.

## 548. Show the KYC consequence in the admin customer editor

- The admin customer editor ignored the API's save message and always showed a generic success toast. Staff could change a verified trade identity and miss that KYC had returned to pending and GST verification was cleared.
- CustomerManager now returns a specific success message for trade identity changes. The editor shows that message for both profile-only saves and saves that also submit a staff memo, so the review consequence remains visible.
- Validation: API Security suite (415/415), CustomerManager PHPUnit (27 tests/140 assertions), changed-file PHP syntax, and `git diff --check`; all customer rows were synthetic.
