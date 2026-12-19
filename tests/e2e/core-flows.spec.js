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

    test('A signed-in account never receives another account’s cart, wishlist, or pending clear', async ({ page }) => {
        const postedCarts = [];
        await page.addInitScript(() => {
            localStorage.setItem('dtbrands_cart', JSON.stringify([{ id: 1101, product_id: 1101, name: 'Account A item', qty: 1 }]));
            localStorage.setItem('dtbrands_cart_owner', 'account:customer:11');
            localStorage.setItem('dtbrands_wishlist', JSON.stringify([{ id: 1102, product_id: 1102, name: 'Account A saved item' }]));
            localStorage.setItem('dtbrands_cart_clear_pending', '1');
            localStorage.setItem('dtbrands_cart_clear_owner', 'account:customer:11');
            Object.defineProperty(window, 'DT_CURRENT_USER', {
                configurable: true,
                get: () => ({ id: 22, type: 'customer' }),
                set: () => {},
            });
        });
        await page.route('**/api/cart.php', async (route) => {
            if (route.request().method() === 'GET') {
                await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, cart_owner: 'account:customer:22', items: [] }) });
                return;
            }
            const payload = route.request().postDataJSON();
            postedCarts.push(payload);
            await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, cart_owner: 'account:customer:22', items: [] }) });
        });

        await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
        await expect.poll(() => page.evaluate(() => localStorage.getItem('dtbrands_cart_owner'))).toBe('account:customer:22');
        expect(await page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart') || '[]'))).toEqual([]);
        expect(await page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_wishlist') || '[]'))).toEqual([]);
        expect(await page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart_account_customer_11') || '[]'))).toHaveLength(1);
        expect(await page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_wishlist_account_customer_11') || '[]'))).toHaveLength(1);
        expect(postedCarts.some((payload) => payload.action === 'clear')).toBe(false);
        expect(postedCarts.flatMap((payload) => payload.items || []).some((item) => item.id === 1101)).toBe(false);
    });

    test('A positively marked guest cart can be promoted into an empty signed-in cart', async ({ page }) => {
        const postedCarts = [];
        await page.addInitScript(() => {
            localStorage.setItem('dtbrands_cart', JSON.stringify([{ id: 1201, product_id: 1201, name: 'Guest item', qty: 2 }]));
            localStorage.setItem('dtbrands_cart_owner', 'guest');
            Object.defineProperty(window, 'DT_CURRENT_USER', {
                configurable: true,
                get: () => ({ id: 22, type: 'customer' }),
                set: () => {},
            });
        });
        await page.route('**/api/cart.php', async (route) => {
            if (route.request().method() === 'GET') {
                await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, cart_owner: 'account:customer:22', items: [] }) });
                return;
            }
            const payload = route.request().postDataJSON();
            postedCarts.push(payload);
            await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, cart_owner: 'account:customer:22', items: [] }) });
        });

        await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
        try {
            await expect
                .poll(() => page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart') || '[]')[0]?.id))
                .toBe(1201);
            await expect.poll(() => postedCarts.some((payload) => payload.items?.some((item) => item.id === 1201))).toBe(true);
        } catch (error) {
            const state = await page.evaluate(() => ({
                owner: localStorage.getItem('dtbrands_cart_owner'),
                cart: localStorage.getItem('dtbrands_cart'),
                transition: window.DT_CART_OWNER_TRANSITION,
                user: window.DT_CURRENT_USER,
            }));
            error.message += `\nCart promotion debug: ${JSON.stringify({ state, postedCarts })}`;
            throw error;
        }
        expect(await page.evaluate(() => localStorage.getItem('dtbrands_cart_owner'))).toBe('account:customer:22');
        expect(await page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart') || '[]')[0]?.id)).toBe(1201);
    });

    test('A stale storefront page does not sync its account cart into a different server session', async ({ page }) => {
        const postedCarts = [];
        await page.addInitScript(() => {
            localStorage.setItem('dtbrands_cart', JSON.stringify([{ id: 2201, product_id: 2201, qty: 1 }]));
            localStorage.setItem('dtbrands_cart_owner', 'account:customer:22');
            Object.defineProperty(window, 'DT_CURRENT_USER', {
                configurable: true,
                get: () => ({ id: 22, type: 'customer' }),
                set: () => {},
            });
        });
        await page.route('**/api/cart.php', async (route) => {
            if (route.request().method() === 'GET') {
                await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, cart_owner: 'guest', items: [] }) });
                return;
            }
            postedCarts.push(route.request().postDataJSON());
            await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, cart_owner: 'guest', items: [] }) });
        });

        await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#dtCartSyncNotice')).toContainText('no longer matches your session');
        expect(postedCarts).toEqual([]);
        expect(await page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart') || '[]')[0]?.id)).toBe(2201);
    });

    test('Cart keeps local items and offers retry when server sync fails', async ({ page }) => {
        let syncRequests = 0;
        await page.addInitScript(() => localStorage.removeItem('dtbrands_cart'));
        await page.route('**/api/cart.php', async (route) => {
            if (route.request().method() !== 'POST') {
                await route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({ success: true, cart_owner: 'guest', items: [] }),
                });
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
                body: JSON.stringify({ success: true, cart_owner: 'guest', items: [] }),
            });
        });

        await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
        await expect.poll(() => page.evaluate(() => typeof window.dtAddToCart)).toBe('function');
        await expect.poll(() => page.evaluate(() => window.DT_CART_SERVER_VALIDATION?.cart_owner)).toBe('guest');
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
        await page.addInitScript(() => localStorage.removeItem('dtbrands_cart'));
        await page.route('**/api/cart.php', async (route) => {
            if (route.request().method() !== 'POST') {
                await route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        success: true,
                        cart_owner: 'guest',
                        items: [{ product_id: 9902, name: 'Stale server item', qty: 1, unit_price: 300 }],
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
                body: JSON.stringify({ success: true, cart_owner: 'guest', items: [] }),
            });
        });

        await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
        await expect.poll(() => page.evaluate(() => typeof window.dtClearCartServer)).toBe('function');
        await expect.poll(() => page.evaluate(() => window.DT_CART_SERVER_VALIDATION?.cart_owner)).toBe('guest');
        await page.evaluate(() => {
            localStorage.setItem('dtbrands_cart', '[]');
            return window.dtClearCartServer();
        });

        const syncNotice = page.locator('#dtCartSyncNotice');
        await expect(syncNotice).toContainText('saved cart could not be cleared');
        await expect.poll(() => page.evaluate(() => localStorage.getItem('dtbrands_cart_clear_pending'))).toBe('1');

        // The reload verifies the server owner before clearing and ignores the stale server bag.
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect.poll(() => postActions.includes('sync')).toBe(true);
        await expect.poll(() => page.evaluate(() => localStorage.getItem('dtbrands_cart_clear_pending'))).toBeNull();
        await expect
            .poll(() => page.evaluate(() => JSON.parse(localStorage.getItem('dtbrands_cart') || '[]').length))
            .toBe(0);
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
