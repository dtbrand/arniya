# Customer and administrator authentication review

Local review of arniya at `13c2ff33` plus the working tree changes. The checks
used local PHP, SQLite, disposable MySQL instances and browser fixtures.
No deployed configuration, real accounts or email delivery were verified.

## Controls and evidence

| Area                             | Implementation                                                                                                                                                                           | Verification                                                                                                                               |
| -------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| Customer login and registration  | `src/Auth.php` binds a customer to a password fingerprint only after session ID rotation succeeds. The same helper handles existing and new accounts.                                    | `tests/Unit/AuthTest.php` checks rotation, inactive sessions, trade approval and password changes.                                         |
| Password recovery                | `api/auth.php` and `src/Auth.php` handle recovery, expiration and single use. A customer password change now clears both recovery fields in the same conditional update as the password. | The SQLite regression checks that a rejected change preserves the pending digest and a successful change retires the link.                 |
| Administrator sign-in and logout | `src/Auth.php` rotates the ID and records the session before setting the admin identity. `src/AdminSecurityManager.php` validates persisted sessions.                                    | `tests/test_unit_admin_session_revocation.php` passed 44 assertions. The phone identity fixture covers customer and administrator sign-in. |
| Permissions                      | `admin/includes/adminguard.php` and `api/_guard.php` use the admin security manager to check permissions.                                                                                | `tests/test_unit_admin_security.php` passed 1,325 checks, including source inspections. These do not establish live access for every role. |
| Request validation               | Main and legacy authentication routes use CSRF, method and rate checks.                                                                                                                  | All 18 selected authentication checks in `tests/test_unit_api_security_headers_uploads.php` passed on rerun.                               |

## Local verification

The PHP 8.2 Linux run passed 318 PHPUnit tests with 2,033 assertions and no
skips, 388 comprehensive checks and 55 standalone scripts. These include
430 API checks, 210 payment checks and 19 backup safety checks. The Python
deployment test also passed. The Node suite passed 44 tests and the seeded
desktop and mobile Chromium run passed 78 tests. These totals overlap.

All eight MySQL 8.0 integration scripts passed on a disposable database,
including snapshot creation, hash verification and full restore. The CLI
snapshot check ran separately against fresh and existing snapshots. The
generator now returns to the checker so both paths reach integrity checks.

Use Linux storage for these checks. The Windows host could not create the
required symlink fixtures or represent the same POSIX file modes. Linux CI
sets TMPDIR and treats skipped PHPUnit cases as failures. The payment
regression now checks four local ledger writes and two provider reservation
paths that require a positive transaction ID. Gateway behavior is unchanged.

These results cover local fixtures. They do not verify a live deployment,
production role assignments, real email delivery or payment providers.
