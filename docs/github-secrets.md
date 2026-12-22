# GitHub Secrets Architecture & Governance

## 1. Hostinger FTPS Deployment Environment

- `FTP_HOST`: Production FTP server IP/Hostname (`[REDACTED_HOST]`)
- `FTP_PORT`: FTPS port; optional, defaults to `21`
- `FTP_USER`: Production FTP user (`[REDACTED_FTP_USER]`)
- `FTP_PASS`: Production FTP password
- `FTP_REMOTE_DIR`: Absolute, non-root directory for the one selected site
- `APP_URL`: Canonical HTTPS site URL
- `DEPLOY_CONFIRM_URL`: Must exactly match `APP_URL` before an upload can start
- `FTP_SITE_NAME`: Optional display label for the selected target

The deployment helper reads these exact variable names from its process
environment. GitHub repository secrets are not automatically available to a
local shell; configure them in a protected deployment environment before using
the script. Run the helper without `--apply` first and inspect its manifest.

## 2. Production Application Environment

- `DB_HOST`: MySQL host endpoint
- `DB_PORT`: MySQL port
- `DB_NAME`: Production database name
- `DB_USER`: Production database username
- `DB_PASS`: Production database password

The application also accepts the `DB_DATABASE`, `DB_USERNAME`, and
`DB_PASSWORD` aliases. Keep these values in the production server's secret
store or protected environment configuration.

## 3. Secret Safety Mandates

- NEVER commit secrets or credentials directly into code or configuration files.
- Never paste credential values into source files, chat, or issue comments.
- Mask all secret outputs in CI/CD logs.
- Rotate sensitive secrets every 90 days.
