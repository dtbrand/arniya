# Master Security Audit & Vulnerability Assessment

**Assessment Date:** 2026-09-13 (supersedes 2026-08-23)
**Auditor:** Autonomous verification pass — every row below cites live evidence, not intent.
**Companion:** `docs/audits/2026-09-13-master-audit.md` (full remediation detail)

> **Historical snapshot:** This September 2026 matrix has not been fully revalidated against the current checkout. Do not treat its critical/high labels or PASS rows as current status. Current verified follow-ups are tracked in `docs/audits/MASTER_MRD_PRD_CODE_AUDIT.md`; re-audit the credential, authentication, webhook, and directory-access findings before using this matrix for a release decision.

---

## 1. Vulnerability Matrix

| Attack Vector                         | Evidence-Verified Finding                                                                                                                                                                                                                                                                                                                  | Status                                                     |
| ------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------- |
| **Credential leakage**                | The legacy deployment ZIP is absent from the current tree and all GitHub branch heads; the affected branch histories were rewritten on 2026-12-22. GitHub-owned closed PR refs #13–16 and #19 still make the ZIP fetchable. GitHub reports 0 active secret-scanning alerts; a scoped current-tree scan found no GitHub PAT, Cloudflare token, AWS key, or Stripe secret. Rotate any credentials embedded in the archive and request GitHub Support to purge the remaining PR refs. | **PARTIAL; CREDENTIAL ROTATION AND HOSTED-REF PURGE OUTSTANDING** |
| **Auth-path fatal**                   | Current `api/auth/index.php` loads the global `RateLimiter` class and calls `\RateLimiter::enforce()`; auth route regression coverage exercises the router.                                                                                                                                                                                | **FIX IN CODE; REGRESSION COVERED**                        |
| **SQL Injection (SQLi)**              | PDO prepared statements, `EMULATE_PREPARES=false`; `db_health.php` validates table names against `SHOW TABLES` before interpolation                                                                                                                                                                                                        | **PASS**                                                   |
| **Cross-Site Scripting (XSS)**        | Output escaped in page templates; CSP + security headers suite (Sections 55–61)                                                                                                                                                                                                                                                            | **PASS**                                                   |
| **Cross-Site Request Forgery (CSRF)** | CSRF-bound `dtAdminFetch` across admin writes (commit `e417a92f`)                                                                                                                                                                                                                                                                          | **PASS**                                                   |
| **IDOR / order enumeration**          | `api/orders.php` returns HTTP 401 **before** any DB query when anonymous (commit `27b21b0b`); tenant ownership checks on customer data                                                                                                                                                                                                     | **PASS**                                                   |
| **Brute force**                       | The storefront and REST auth routes both call the global sliding-window limiter before executing authentication actions.                                                                                                                                                                                                                   | **REGRESSION COVERED**                                     |
| **Payment webhook forgery**           | Razorpay HMAC-SHA256 with `hash_equals`, idempotent on event id; webhook replay queue + protection                                                                                                                                                                                                                                         | **PASS**                                                   |
| **Cashfree capture integrity**        | Legacy URL delegates to the canonical signed handler. Local integration suite verifies partial/full capture, reconciliation failure retry, cross-gateway capture, and replay behavior (8/8).                                                                                                                                               | **REGRESSION COVERED**                                     |
| **Path traversal / LFI**              | Includes use `__DIR__` constants; no user input reaches `include`                                                                                                                                                                                                                                                                          | **PASS**                                                   |
| **Upload abuse**                      | Uploads dir blocks execution of `*.php/phtml/phar/cgi/pl/sh`; extension + MIME validation in `api/upload.php`                                                                                                                                                                                                                              | **PASS**                                                   |
| **Internal exposure**                 | Current `.htaccess` deny rule includes `Shared/`, so direct HTTP requests to shared partials are blocked in code; Apache delivery still needs staging verification                                                                                                                                                                         | **FIX IN CODE; STAGING UNVERIFIED**                        |
| **Secret masking in logs**            | `AuditManager` recursive masking (passwords, tokens, keys, CVV → `[REDACTED]`); integrations suite masks credentials                                                                                                                                                                                                                       | **PASS**                                                   |
| **Admin session security**            | `adminguard.php` single entry; roles/permissions matrix + active session controls (Section 34)                                                                                                                                                                                                                                             | **PASS**                                                   |

## 2. Secrets Exposure Inventory (C1 detail)

| Location                                                    | Secret                                  | State             |
| ----------------------------------------------------------- | --------------------------------------- | ----------------- |
| `.env` (working copy)                                       | DB pass                                 | **Not tracked** ✓ |
| `.env.example`                                              | Real DB pass (should be placeholder)    | Tracked ✗         |
| 15 further tracked PHP/MD/PS1 files                         | DB pass                                 | Tracked ✗         |
| `.git/config` origin URL                                    | GitHub PAT                              | Present ✗         |
| `AGENTS.md` / `GEMINI.md`                                   | FTP + DB + UPI credentials in plaintext | Tracked ✗         |
| `DT_Brand_Deployment_20260907_035202.zip` (tracked, 7.9 MB) | 6 files inside contain DB pass          | Tracked ✗         |

**Mandatory sequence:** rotate DB/FTP/PAT → strip hardcodes into `.env` →
remove ZIP from repo → purge history (`git filter-repo`) → enable secret
scanning push protection.

## 3. Defense-in-Depth Posture (verified working)

- Fail-closed guards: `api/_guard.php` (401 JSON), `admin/includes/adminguard.php`.
- Canonical 301s ensure legacy `Frontend/*` URLs land on guarded root pages.
- `payment_transactions` audit: client IP, user-agent, payload, UTR, timestamps.
- Inventory ledger records every stock mutation with actor + reason.
- Price tier never read from request body (server-side session resolution).

## 4. Recommendation Priority

1. **Immediately** rotate all credentials in the C1 inventory; revoke the PAT.
2. Fix the C2 auth-router fatal (one-line namespace fix + regression test).
3. Fix H1 Cashfree `$data` and H3 `.htaccess` Shared deny this week.
4. Maintain weekly CodeQL + Trivy scans (already configured in GitHub Actions).
