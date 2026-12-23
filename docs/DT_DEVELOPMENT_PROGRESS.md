# ARNIYA Development Progress

**Updated:** 2026-12-23 (Asia/Kolkata)  
**Branch:** `main`  
**Starting revision for this pass:** `b346e01620444e5da888f13e71c6c3d2ba49288a`

This is the working progress record for the V8 project audit supplied on 2026-12-23. The supplied mirror describes a repository snapshot from 2026-12-18, so its findings are treated as leads and rechecked against the current source before being called open or fixed.

## Completed in this pass

| Area                      | Change                                                                                                                                                                                                                                            | Evidence                                                                            |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| WhatsApp link generation  | Bounded link type, UTF-8 text fields, and INR amount input; order links require a valid order number. Decimal amounts keep paise instead of rounding to whole rupees.                                                                             | `api/whatsapp.php`; regression `Sec55.3b2`                                          |
| Admin permissions         | `archive products` and `restore product` now resolve to dedicated RBAC actions instead of falling through to `edit`; delete intent still takes precedence.                                                                                        | `api/_guard.php`; regression `Sec55.3a2e`                                           |
| Return workflow           | `schedule_pickup` now uses an intent that maps to the `orders.approve` grant, matching the other guarded return lifecycle transitions.                                                                                                            | `api/returns.php`; regression `Sec55.3a3`                                           |
| Variant inventory         | Variant create, save, matrix generation, and bulk updates that change stock now also require the separate `inventory.adjust_stock` grant. Catalog edit access alone cannot change inventory counts.                                               | `api/variants.php`; regression `Sec61.3e`                                           |
| Customer notes            | Read, create, and delete intents now map to separate customer grants; `customers.edit` no longer authorizes DELETE on private internal notes.                                                                                                     | `api/customer_notes.php`; regression `Sec55.4r26a`                                  |
| Expense export RBAC       | Expense-ledger CSV export now requires both `reports.manage_expenses` and the dedicated `reports.export` grant; managers without export access cannot retrieve ledger rows.                                                                       | `api/expenses.php`; regression `Sec55.1c`                                           |
| Expense export UI         | The filtered-CSV button is shown only when the signed-in role has `reports.export`; ledger access remains separately gated by `reports.manage_expenses`.                                                                                          | `admin/reports/expenses.php`; regression in `tests/test_unit_admin_security.php`    |
| Revenue export RBAC       | P&L CSV/Excel downloads now require `reports.export` at the page guard; view-only report roles cannot download the financial statement.                                                                                                           | `admin/includes/adminguard.php`; regression in `tests/test_unit_admin_security.php` |
| API contract docs         | OpenAPI now describes expense list/export/write actions, all customer read/write methods and actions, CSRF rules, and actual backup list/download/create/verify methods and selector names.                                                       | `docs/openapi.yaml`; contract regression `Sec55.1d`                                 |
| API security              | Coverage checks return lifecycle intents and denies unauthorized variant-stock and customer-note mutations before they reach storage.                                                                                                             | `tests/test_unit_api_security_headers_uploads.php`                                  |
| Payment intent safety     | Order-row serialization guards all payment methods; captured, authorized, duplicate, cross-gateway, and amount-mismatched attempts fail closed. Provider reservations persist before network calls.                                               | `api/payment/create_order.php`; regressions `Sec61.9a`, `Sec61.9c`, `Sec61.9d`      |
| Provider recovery         | Cashfree retries reuse the saved provider order ID and deterministic idempotency key. Razorpay recovery checks the canonical order or receipt and refuses to create a second ambiguous attempt.                                                   | `src/PaymentManager.php`; `PaymentManagerTest`                                      |
| Quality checks            | API security 426/426 (including expense RBAC and OpenAPI contract); admin security 1,325/1,325; PHPUnit 317 tests / 2,026 assertions; PHP lint 691/691.                                                                                           | Commands run on this working tree with PHP 8.5.13                                   |
| Candidate MySQL lock test | The two-connection InnoDB check, isolated browser/mobile E2E, dependency gate, and deployable-artifact verification passed in candidate workflow run 1047. Local execution skips because this Termux environment has no disposable MySQL service. | [Candidate quality run](https://github.com/dtbrand/arniya/actions/runs/51372070477) |

Earlier commits already on `main` include trade KYC/role enforcement and coupon preview identity binding (`ca06476b`, `cef5e6d1`, `5c5d2568`). Their existence is recorded from Git history; this pass did not re-run every earlier test group.

## Current audit observations

- The current `.github/workflows/ci.yml` already has a candidate E2E job using an isolated MySQL service and local checkout URL. The V8 mirror's older claim that the workflow targets the public site is stale for this branch. Candidate workflow 1047 passed on the current feature revision, including the isolated InnoDB payment lock and browser/mobile E2E jobs.
- WhatsApp outbound dispatch and provider health remain explicitly unavailable. APIs return a failure and state that no message was sent; this is an integration dependency, not a verified live connector.
- Hostinger deployment is blocked because the required FTP target and confirmation variables are not configured in this environment. No production upload was attempted.
- The system `composer` executable fails Phar signature verification in this Termux environment. Project-installed `vendor/bin/phpunit` and `vendor/bin/phpstan` ran successfully; this is an environment tooling issue, not a project Composer validation result.
- The system PHPStan default memory limit (128 MB) was insufficient for the two-file analysis; rerunning with `--memory-limit=512M` completed without findings.

## Next work queue

| Priority | Work                                                                                  | State / required evidence                                                                                                                    |
| -------- | ------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| P0       | Continue endpoint/action-to-RBAC and owner-scope audit for every API route and alias. | Open; compare actual dispatch branches, HTTP methods, CSRF, permission module/action, service, and DB owner keys.                            |
| P0       | Checkout/payment duplicate-attempt and callback concurrency review.                   | Local regressions and candidate MySQL/E2E checks pass. Provider sandbox is unavailable, so external gateway behavior remains unverified.     |
| P1       | Build generated API/DB mapping artifacts and reconcile OpenAPI with real routes.      | Partial; customer, expense, and backup route contracts were reconciled; remaining routes still need a complete inventory and contract check. |
| P1       | Provider-backed messaging/email and carrier integrations.                             | Blocked on approved provider accounts, secrets, callbacks, and sandbox access; keep live actions disabled until verified.                    |
| P1       | Candidate browser E2E and full CI run review.                                         | Not run locally in this pass; current CI uses a disposable MySQL candidate.                                                                  |
| P1       | Hostinger deployment and HTTP verification.                                           | Blocked on deployment target variables and a complete release candidate.                                                                     |

## Release evidence policy

Do not mark a route, button, database operation, provider, migration, browser flow, or deployment as complete from source inspection alone. Record the exact command or environment, result, revision, and any missing external dependency. Production deployment remains separate from local tests and must use the reviewed, allowlisted deployment manifest.
