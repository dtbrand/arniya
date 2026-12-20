import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = fs.readFileSync(new URL('../../admin/products/products.js', import.meta.url), 'utf8');

function createHarness(fetchImpl) {
    const row = { removed: false, style: {}, remove() { this.removed = true; } };
    const toasts = [];
    const requests = [];
    let reloadCount = 0;
    let timerId = 0;
    const context = {
        Headers,
        setTimeout(callback) { timerId += 1; callback(); return timerId; },
        console: { error() {} },
        document: {
            addEventListener() {},
            getElementById(id) { return id === 'row-prod-9' ? row : null; },
        },
        fetch(url, options) {
            requests.push({ url, options });
            return fetchImpl(url, options);
        },
        window: {
            DT_ADMIN_CSRF_TOKEN: 'test-token',
            location: { reload() { reloadCount += 1; } },
            showToast(message, type) { toasts.push({ message, type }); },
        },
    };
    vm.runInNewContext(source, context);
    context.window.DTProducts.confirmModal = (_title, _message, onConfirm) => onConfirm();
    return {
        products: context.window.DTProducts,
        row,
        requests,
        toasts,
        getReloadCount: () => reloadCount,
    };
}

const response = (ok, data) => ({ ok, json: async () => data });
const flushPromises = () => new Promise(resolve => setImmediate(resolve));

test('failed product deletion keeps the product row visible', async () => {
    const harness = createHarness(async () => response(false, { success: true }));
    harness.products.trashProduct('row-prod-9', 'Silk Saree');
    await flushPromises();

    assert.equal(harness.row.removed, false);
    assert.equal(harness.toasts.at(-1).type, 'error');
    assert.match(harness.toasts.at(-1).message, /not deleted/i);
});

test('failed product duplication does not report success or reload the page', async () => {
    const harness = createHarness(async () => response(true, { success: false, message: 'Duplicate rejected.' }));
    harness.products.duplicateProduct('row-prod-9');
    await flushPromises();

    assert.equal(harness.getReloadCount(), 0);
    assert.equal(harness.toasts.at(-1).type, 'error');
    assert.match(harness.toasts.at(-1).message, /Duplicate rejected/);
});

test('bulk delete transport failure preserves the selected list without reloading', async () => {
    const harness = createHarness(async () => { throw new Error('Connection lost.'); });
    harness.products.bulkDelete(['9']);
    await flushPromises();

    assert.equal(harness.getReloadCount(), 0);
    assert.equal(harness.toasts.at(-1).type, 'error');
    assert.match(harness.toasts.at(-1).message, /Connection lost/);
});
