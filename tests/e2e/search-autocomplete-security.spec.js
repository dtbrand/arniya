import { test, expect } from '@playwright/test';

test('search autocomplete validates product links, image schemes, and hostile text on desktop and mobile', async ({
    page,
}) => {
    const hostileTitle = 'Needle <img src=x onerror="window.__searchXss=1">';
    await page.route('**/api/search.php**', async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({
                success: true,
                data: {
                    total: 1,
                    products: [
                        {
                            id: 7,
                            url: 'javascript:window.__searchXss=1',
                            image: 'javascript:window.__searchXss=1',
                            title: hostileTitle,
                            name: hostileTitle,
                            category: 'Silk',
                            fabric: 'Banarasi',
                            price: 100,
                            old_price: 0,
                            discount_pct: 0,
                            sku: 'XSS-7',
                        },
                    ],
                    categories: [],
                    trending: [],
                },
            }),
        });
    });

    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/shop.php', { waitUntil: 'domcontentloaded' });
    const desktopSearch = page.locator('#dtSearchInput');
    await expect(desktopSearch).toBeVisible();
    await desktopSearch.fill('Needle');

    const desktopResult = page.locator('.dt-sugg-product-item').first();
    await expect(desktopResult).toBeVisible();
    await expect(desktopResult).toHaveAttribute('href', '/product.php?id=7');
    await expect(desktopResult.locator('img')).toHaveCount(1);
    await expect(desktopResult.locator('img')).toHaveAttribute('src', '/assets/images/no-image.svg');
    await expect(desktopResult.locator('.dt-sugg-title')).toContainText(hostileTitle);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.locator('#mobileSearchTriggerBtn').click();
    const mobileSearch = page.locator('#mobileSearchInput');
    await mobileSearch.fill('Needle');

    const mobileResult = page.locator('.mobile-sugg-product-card').first();
    await expect(mobileResult).toBeVisible();
    await expect(mobileResult).toHaveAttribute('href', '/product.php?id=7');
    await expect(mobileResult.locator('img')).toHaveCount(1);
    await expect(mobileResult.locator('img')).toHaveAttribute('src', '/assets/images/no-image.svg');
    await expect(mobileResult.locator('.mobile-sugg-title')).toContainText(hostileTitle);
    expect(await page.evaluate(() => window.__searchXss)).toBeUndefined();
});
