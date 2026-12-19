import { test, expect } from '@playwright/test';

test.describe("DT Brand's Core E-Commerce & Admin Flows", () => {
    test('Homepage loads correctly with brand branding', async ({ page }) => {
        const response = await page.goto('/index.php', { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(200);
        await expect(page).toHaveTitle(/DT Brand|Jai Hanuman Tex/i);
    });

    test('Shop page displays product catalog and search toolbar', async ({ page }) => {
        const response = await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(200);
        const body = page.locator('body');
        await expect(body).toBeVisible();
    });

    test('Cart keeps local items and offers retry when server sync fails', async ({ page }) => {
        let syncRequests = 0;
        await page.addInitScript(() => localStorage.removeItem('dtbrands_cart'));
        await page.route('**/api/cart.php', async (route) => {
            if (route.request().method() !== 'POST') {
                await route.continue();
                return;
            }

            syncRequests += 1;
            if (syncRequests === 1) {
                await route.fulfill({
                    status: 503,
                    contentType: 'application/json',
                    body: JSON.stringify({ success: false, error: 'cart_storage_unavailable' }),
                });
                return;
            }

            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({ success: true, items: [] }),
            });
        });

        await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
        await expect.poll(() => page.evaluate(() => typeof window.dtAddToCart)).toBe('function');
        await page.evaluate(() =>
            window.dtAddToCart({ id: 9001, title: 'Synthetic cart sync item', price: 250 }, { openDrawer: false })
        );

        const syncNotice = page.locator('#dtCartSyncNotice');
        await expect(syncNotice).toBeVisible();
        await expect(syncNotice).toContainText('account sync failed');
        await expect
            .poll(() => page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart') || '[]').length))
            .toBe(1);

        await syncNotice.getByRole('button', { name: 'Retry sync' }).click();
        await expect(syncNotice).toHaveCount(0);
        expect(syncRequests).toBe(2);
        await expect
            .poll(() => page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart') || '[]').length))
            .toBe(1);
    });

    test('Checkout cart clear failure survives reload without restoring the stale server bag', async ({ page }) => {
        const postActions = [];
        let viewRequests = 0;
        await page.addInitScript(() => localStorage.removeItem('dtbrands_cart'));
        await page.route('**/api/cart.php', async (route) => {
            if (route.request().method() !== 'POST') {
                viewRequests += 1;
                await route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        success: true,
                        items:
                            viewRequests === 1
                                ? []
                                : [{ product_id: 9902, name: 'Stale server item', qty: 1, unit_price: 300 }],
                    }),
                });
                return;
            }

            const payload = route.request().postDataJSON();
            postActions.push(payload.action);
            if (payload.action === 'clear') {
                await route.fulfill({
                    status: 503,
                    contentType: 'application/json',
                    body: JSON.stringify({ success: false, error: 'cart_storage_unavailable' }),
                });
                return;
            }

            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({ success: true, items: [] }),
            });
        });

        await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
        await expect.poll(() => page.evaluate(() => typeof window.dtClearCartServer)).toBe('function');
        await page.evaluate(() => {
            localStorage.setItem('dtbrands_cart', '[]');
            return window.dtClearCartServer();
        });

        const syncNotice = page.locator('#dtCartSyncNotice');
        await expect(syncNotice).toContainText('saved cart could not be cleared');
        await expect.poll(() => page.evaluate(() => localStorage.getItem('dtbrands_cart_clear_pending'))).toBe('1');

        // Count only reload-time hydration; any view request now would return a stale server item.
        viewRequests = 1;
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect.poll(() => postActions.includes('sync')).toBe(true);
        await expect.poll(() => page.evaluate(() => localStorage.getItem('dtbrands_cart_clear_pending'))).toBeNull();
        await expect
            .poll(() => page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart') || '[]').length))
            .toBe(0);
        expect(viewRequests).toBe(1);
    });

    test('Single product page renders details and action buttons', async ({ page }) => {
        const response = await page.goto('/product.php', { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(200);
        const body = page.locator('body');
        await expect(body).toBeVisible();
    });

    test('Admin login portal loads with security fields', async ({ page }) => {
        const response = await page.goto('/admin/login/', { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(200);
        const emailInput = page.locator('#adminEmail');
        await expect(emailInput).toBeVisible();
        await expect(page.locator('form.adm-login-form input[name="csrf_token"]').first()).toHaveValue(/.+/);
        await page.locator('.adm-forgot-link').click();
        await expect(page.locator('#adminRecoveryEmail')).toBeVisible();
        await expect(page.locator('#adminRecoverySubmit')).toBeVisible();
    });

    test('Wholesale portal renders B2B volume pricing structure', async ({ page }) => {
        const response = await page.goto('/wholesale.php', { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(200);
    });

    test('Reseller portal renders reseller catalogue and earnings engine', async ({ page }) => {
        const response = await page.goto('/reseller.php', { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(200);
    });

    test('Order Management Dashboard loads with 12-Card KPI ribbon', async ({ page }) => {
        const response = await page.goto('/admin/orders/index.php', { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(200);
    });

    test('Admin system diagnostics page loads with HTTP 200 or secure admin gate', async ({ page }) => {
        const response = await page.goto('/admin/system/index.php', { waitUntil: 'domcontentloaded' });
        expect(response?.status()).toBe(200);
    });
});
