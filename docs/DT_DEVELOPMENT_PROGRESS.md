# ARNIYA Development Progress

**Updated:** 2026-12-23 (Asia/Kolkata)  
**Branch:** `main`  
**Starting revision for this pass:** `ce68f87904004119b49783ae78ecfa94ceb5a260`

This is the working progress record for the V8 project audit supplied on 2026-12-23. The supplied mirror describes a repository snapshot from 2026-12-18, so its findings are treated as leads and rechecked against the current source before being called open or fixed.

## Completed in this pass

| Area                     | Change                                                                                                                                                                                                  | Evidence                                           |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| WhatsApp link generation | Bounded link type, UTF-8 text fields, and INR amount input; order links require a valid order number. Decimal amounts keep paise instead of rounding to whole rupees.                                   | `api/whatsapp.php`; regression `Sec55.3b2`         |
| Admin permissions        | `archive products` and `restore product` now resolve to dedicated RBAC actions instead of falling through to `edit`; delete intent still takes precedence.                                              | `api/_guard.php`; regression `Sec55.3a2e`          |
| API security             | Added malformed type, oversized text, fractional-paise, missing order number, and valid decimal amount cases.                                                                                           | `tests/test_unit_api_security_headers_uploads.php` |
| Quality checks           | Current pass: API security 421/421; PHPUnit 315 tests / 2,002 assertions; PHP lint 690 files / 0 errors; PHPStan on `api/_guard.php`: pass. Previous pass: WhatsApp API 12/12 and WhatsApp suite 49/49. | Commands run on this working tree with PHP 8.5.13  |

Earlier commits already on `main` include trade KYC/role enforcement and coupon preview identity binding (`ca06476b`, `cef5e6d1`, `5c5d2568`). Their existence is recorded from Git history; this pass did not re-run every earlier test group.

## Current audit observations

- The current `.github/workflows/ci.yml` already has a candidate E2E job using an isolated MySQL service and local checkout URL. The V8 mirror's older claim that the workflow targets the public site is stale for this branch. Remote run status was not checked in this pass.
- WhatsApp outbound dispatch and provider health remain explicitly unavailable. APIs return a failure and state that no message was sent; this is an integration dependency, not a verified live connector.
- Hostinger deployment is blocked because the required FTP target and confirmation variables are not configured in this environment. No production upload was attempted.
- The system `composer` executable fails Phar signature verification in this Termux environment. Project-installed `vendor/bin/phpunit` and `vendor/bin/phpstan` ran successfully; this is an environment tooling issue, not a project Composer validation result.

## Next work queue

| Priority | Work                                                                                  | State / required evidence                                                                                                 |
| -------- | ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| P0       | Continue endpoint/action-to-RBAC and owner-scope audit for every API route and alias. | Open; compare actual dispatch branches, HTTP methods, CSRF, permission module/action, service, and DB owner keys.         |
| P0       | Checkout/payment duplicate-attempt and callback concurrency review.                   | Open; require disposable MySQL concurrency evidence and provider sandbox before changing live payment behavior.           |
| P1       | Build generated API/DB mapping artifacts and reconcile OpenAPI with real routes.      | Open; generated inventory must distinguish static hints from runtime proof.                                               |
| P1       | Provider-backed messaging/email and carrier integrations.                             | Blocked on approved provider accounts, secrets, callbacks, and sandbox access; keep live actions disabled until verified. |
| P1       | Candidate browser E2E and full CI run review.                                         | Not run locally in this pass; current CI uses a disposable MySQL candidate.                                               |
| P1       | Hostinger deployment and HTTP verification.                                           | Blocked on deployment target variables and a complete release candidate.                                                  |

## Release evidence policy

Do not mark a route, button, database operation, provider, migration, browser flow, or deployment as complete from source inspection alone. Record the exact command or environment, result, revision, and any missing external dependency. Production deployment remains separate from local tests and must use the reviewed, allowlisted deployment manifest.
