# Customer and administrator password reset email setup

The storefront recovery form sends a one-time email only when a real SMTP mailbox is configured. SMTP is disabled by default. Do not commit `.env`, mailbox passwords, or reset links.

## Server configuration

Copy `.env.example` to the private server-side `.env` file and set:

```dotenv
APP_URL=https://your-canonical-store-domain.example
APP_ENV=production
MAIL_DRIVER=smtp
MAIL_HOST=your-provider-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-mailbox@example.com
MAIL_PASSWORD=the-mailbox-or-app-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=your-mailbox@example.com
MAIL_FROM_NAME="DT Brand's & Jai Hanuman Tex"
```

Use the SMTP host, port, and encryption mode given by the mailbox provider. The From address must be permitted by that provider. Port 465 normally uses `MAIL_ENCRYPTION=ssl`; port 587 normally uses `MAIL_ENCRYPTION=tls`. Keep `MAIL_DRIVER=disabled` until those values are verified. `APP_URL` must be the canonical HTTPS storefront address in production; reset links do not trust request `Host` headers.

Install locked PHP dependencies on the server as part of deployment:

```sh
composer install --no-dev --prefer-dist --optimize-autoloader
```

The SMTP mailbox must be able to send mail from the host running PHP. This workspace has no production SMTP credentials, so delivery must be checked after the server configuration is completed.

## Recovery behavior and safeguards

- The customer enters the email already registered to their active account. The API gives the same message for a matching and non-matching address.
- Reset secrets contain 256 bits of randomness, expire after 30 minutes, and are stored in `customers.reset_token` as SHA-256 digests. The original value appears only in the email link.
- The token is placed in the URL fragment, which browsers do not send in HTTP requests. The reset page removes the fragment from the address bar immediately, uses a same-origin POST with CSRF protection, and disables caching and referrers.
- Successful redemption updates the password and clears the token in one database statement. A token cannot be redeemed twice.
- A provider send failure clears the just-created token. Responses remain generic so account existence is not disclosed.
- A configured sender does not guarantee inbox delivery; provider acceptance, DNS, spam filtering, and mailbox access still need a production check.
- Customer recovery tokens are stored in `customers.reset_token`; administrator tokens are stored in `users.reset_token`. Both contain SHA-256 digests only and expire after 30 minutes.
- Administrator recovery is available from both admin login screens. It only accepts active accounts with a recognized staff role; the configured `ADMIN_EMAIL` / `ADMIN_PHONE` bootstrap identity is excluded because its password is provisioned from server environment variables at sign-in.
- Admin reset redemption uses a transaction to change the password, consume the token, record the security event, and revoke every active admin session. If session storage is unavailable, the password change rolls back.
- Apply `database/migrations/2026_12_19_000002_add_admin_password_recovery.sql` before enabling admin email recovery on an existing database. Fresh schema files already include the recovery columns.
- SMTP-disabled mode returns an explicit unavailable response; it does not report a link as sent. With a configured sender, matching and non-matching admin email requests receive the same response.
