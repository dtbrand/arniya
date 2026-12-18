# DT Brand's & Jai Hanuman Tex — Production-Ready B2B & Wholesale E-Commerce

A single-tree PHP / MySQL / Apache deployment that runs the retail storefront,
the wholesale / reseller / retailer portals, the admin console, the WhatsApp
CRM and the Razorpay + Delhivery + BlueDart + TCI webhooks out of one codebase.
Targets Hostinger Business hosting and ships with a one-shot installer.

---

## At a glance

| Concern              | Where it lives                                                |
|----------------------|---------------------------------------------------------------|
| Entry / routing      | `/index.php`, `/.htaccess` (canonical + 301 legacy routes)    |
| Storefront           | `/index.php`, `/shop.php`, `/product.php`, `/wholesale.php`, `/reseller.php`, `/retailer.php` |
| Account & cart       | `/account.php`, `/cart.php`, `/wishlist.php`, `/checkout.php` |
| Admin console        | `/admin/` (all writes guarded by `admin/includes/adminguard.php`) |
| REST API             | `/api/*.php` (admin writes guarded by `api/_guard.php`)       |
| Domain logic         | `/src/` (`ProductCatalog`, `OrderManager`, `CustomerManager`, `Auth`, `PricingCalculator`, `DiscountEngine`, `Database`) |
| Configuration        | `/config/*.php` + `/.env`                                     |
| Schema               | `/database/migrations/*.sql` (applied by `install.php`)       |
| Webhooks             | `/api/webhooks/{razorpay,delhivery,bluedart,tci,whatsapp}.php`|
| Static assets        | `/assets/{css,js,images}`                                     |
| Health checks        | `/api/db_health.php`, `/health.php`                            |

The root storefront is the canonical route tree. `Shared/` contains legacy
and reusable account/cart/checkout partials that are still included by some
pages; treat it as compatibility code and consolidate it only after include
and session behavior has been verified. The repository also contains admin
components, tests, scripts, migrations, and documentation that are not HTTP
routes.

---

## Channels

- **Retail** — public storefront (`/shop.php`, `/product.php`), prices from
  `products.retail_price`.
- **Wholesale** — `/wholesale.php`, prices from `products.wholesale_price`,
  requires a `customers` row with `type='wholesale'` for the credit tier.
- **Reseller** — `/reseller.php`, prices from `products.reseller_price`,
  requires a `customers` row with `type='reseller'`.
- **Retailer** — `/retailer.php`, prices from `products.retail_price` plus
  trade MOQ validation, requires `type='retailer'`.
- **WhatsApp** — `OrderManager::resolveChannel()` returns `'whatsapp'` when
  an order is placed through the WhatsApp hand-off flow without an account.

The price tier is **never** read from the request body — it is decided from
the signed-in session / customer row, so a tampered `channel=wholesale`
cannot buy at bulk rates.

---

## Deploying to Hostinger

### One-time setup

1. Create (or reuse) a Hostinger Business account with PHP 8.2 + MySQL 8.0.
2. Create a dedicated database and least-privilege user for this installation.
3. In Hostinger control panel → **Files → File Manager** (or via FTP), upload
   the unzipped tree to `/public_html/`.
4. Upload the `.env.example` as `.env` and fill in real values. (Do **not**
   commit `.env` — it is in `.gitignore`.)
5. Upload `composer.lock` and run `composer install --no-dev --optimize-autoloader`.

### Run the installer

From the Hostinger terminal (or via SSH):

```bash
cd ~/domains/jaihanumantex.in/public_html
php install.php
```

The installer will:

1. Check the PHP version and required extensions.
2. Apply every `.sql` file under `database/migrations/` in lexicographic order
   (idempotent — re-runs are safe).
3. Seed a minimum-real catalogue (8 categories, an admin user, three coupon
   codes and two banners).
4. Verify that every expected table now exists.
5. Print a deploy-readiness summary.

When the installer finishes, **delete `install.php` from the server** so the
public cannot re-trigger it.

### Final manual steps

- In Hostinger control panel → **Cron Jobs**, add:
  - `*/5 * * * * php /home/u602484543/domains/jaihanumantex.in/public_html/api/db_health.php >/dev/null 2>&1`
- Point `jaihanumantex.in` and `www.jaihanumantex.in` at `/public_html/` in
  Hostinger's **Domains** panel.
- Sign in through the provisioned administrator account. Never ship a default administrator password; create or rotate administrator credentials through the private server secret store.

---

## Local development

```bash
git clone https://github.com/dtbrand/arniya.git
cd arniya
cp .env.example .env
# Edit .env: DB_HOST=127.0.0.1, DB_NAME=dtbrand_dev, DB_USER=YOUR_DB_USER, DB_PASS=YOUR_SECRET
composer install
php install.php
php -S 0.0.0.0:8080 -t .
```

The bundled `.htaccess` makes Apache the assumed web server. For the PHP
built-in server, the canonical routes still resolve, but the 301 redirects
to legacy URLs only fire under Apache `mod_rewrite`.

---

## Security posture

- `admin/includes/adminguard.php` is the single admin-entry guard. It is
  prepended into every `/admin/*.php` automatically by the `if (!headers_sent)`
  include line at the top of each page (server-side via `.htaccess` is also
  supported — see the comment block in that file).
- `api/_guard.php` exposes `dt_api_require_admin()` and is called by every
  write endpoint before touching the database. It fails closed (HTTP 401
  JSON) when the session is anonymous.
- All queries use PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES = false`.
- All money math goes through `src/PricingCalculator.php`, which is the only
  file allowed to round GST and shipping.
- `api/webhooks/razorpay.php` verifies HMAC-SHA256 against
  `RAZORPAY_WEBHOOK_SECRET` and is idempotent on the event id.
- `.htaccess` denies access to `vendor/`, `config/`, `database/`, `src/`,
  `tests/`, `scripts/`, `.env*`, `.git/`, `.github/` and `.uix/`.

---

## Data integrity note

Core catalogue, order, and customer reads are intended to use database records
and some managers return empty results when the database is unavailable.
However, reports and system-management code still contain mock/demo fallback
paths (tracked in `docs/audits/MASTER_MRD_PRD_CODE_AUDIT.md`). Do not treat
those screens as production-truthful until those fallbacks are removed or
visibly isolated from production mode. In particular:

- `src/Database.php` returns `null` from `getConnection()` when MySQL is
  unreachable, and short-circuits subsequent calls via `Database::$attempted`.
- `src/ProductCatalog::getAll()` returns `[]` (not a hardcoded fallback list)
  on a dead connection, so the storefront shows an honest empty grid.
- `src/OrderManager::getAll()` reports an empty order list rather than
  shipping fabricated rows.
- `src/CustomerManager::getAll()` likewise returns `[]` on a dead database.

---

## License

Proprietary — DT Brand's & Jai Hanuman Tex. All rights reserved.
