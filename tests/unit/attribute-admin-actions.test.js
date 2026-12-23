import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const pageSource = readFileSync(new URL('../../admin/products/attributes/index.php', import.meta.url), 'utf8');
const inlineScript = pageSource.match(/<script>\s*([\s\S]*?)<\/script>/)?.[1];
assert.ok(inlineScript, 'attribute admin page has an inline action controller');
const termsPageSource = readFileSync(new URL('../../admin/products/attributes/values.php', import.meta.url), 'utf8');
const termsInlineScript = termsPageSource
    .match(/<script>\s*([\s\S]*?)<\/script>/)?.[1]
    ?.replace(/<\?=\s*\(int\)\$attr_id\s*\?>/g, '7');
assert.ok(termsInlineScript, 'attribute terms page has an inline action controller');
const variantsPageSource = readFileSync(new URL('../../admin/products/variants/index.php', import.meta.url), 'utf8');
const variantsInlineScript = variantsPageSource.match(/<script>\s*([\s\S]*?)<\/script>/)?.[1];
assert.ok(variantsInlineScript, 'variant admin page has an inline action controller');

function makeAttributePage({
    fetchImpl = () => Promise.resolve({ ok: true, json: async () => ({ success: true }) }),
    selected = [],
} = {}) {
    const fields = new Map([
        ['editAttrId', { value: '7' }],
        ['editAttrName', { value: 'Silk Grade' }],
        ['editAttrSlug', { value: 'silk-grade' }],
        ['editAttrType', { value: 'text' }],
    ]);
    const state = { requests: [], toasts: [], reloads: 0, refreshes: [], timers: [], confirm: null };
    const window = {
        refreshAdminList(section) {
            state.refreshes.push(section);
        },
        location: {
            reload() {
                state.reloads += 1;
            },
        },
        dtAdminFetch(url, options) {
            state.requests.push({ url, options });
            return fetchImpl(url, options, state.requests.length);
        },
        showToast(message, type) {
            state.toasts.push({ message, type });
        },
        setTimeout(callback) {
            state.timers.push(callback);
            return state.timers.length;
        },
        DTProducts: {
            confirmModal(...args) {
                state.confirm = args[2];
            },
        },
    };
    const document = {
        getElementById(id) {
            if (id === 'attrBulkActionSelect') return { value: 'delete' };
            return fields.get(id) || null;
        },
        querySelectorAll(selector) {
            return selector === '.attr-row-check:checked' ? selected : [];
        },
    };
    const context = { window, document, URLSearchParams, Promise, setTimeout: window.setTimeout };
    runInNewContext(inlineScript, context);
    return { state, context };
}

async function flushPromises() {
    await Promise.resolve();
    await Promise.resolve();
    await Promise.resolve();
    await new Promise((resolve) => setImmediate(resolve));
}

test('attribute delete reports rejected API responses without reloading or claiming success', async () => {
    const { context, state } = makeAttributePage({
        fetchImpl: () =>
            Promise.resolve({ ok: false, json: async () => ({ success: false, message: 'Attribute is in use.' }) }),
    });

    context.deleteAttrRow(7);
    assert.equal(typeof state.confirm, 'function');
    state.confirm();
    await flushPromises();

    assert.equal(state.requests.length, 1);
    assert.equal(state.reloads, 0);
    assert.deepEqual(state.toasts, [{ message: 'Attribute is in use.', type: 'error' }]);
});

test('attribute delete is blocked when the styled confirmation controller is unavailable', () => {
    const { context, state } = makeAttributePage();
    context.window.DTProducts = null;

    context.deleteAttrRow(7);

    assert.equal(state.requests.length, 0);
    assert.equal(state.reloads, 0);
    assert.match(state.toasts[0].message, /Secure confirmation is unavailable/);
    assert.equal(state.toasts[0].type, 'error');
});

test('attribute edit keeps the form state and reports malformed API responses', async () => {
    const { context, state } = makeAttributePage({
        fetchImpl: () =>
            Promise.resolve({
                ok: true,
                json: async () => {
                    throw new Error('invalid JSON');
                },
            }),
    });

    context.saveEditedAttribute();
    await flushPromises();

    assert.equal(state.requests.length, 1);
    assert.equal(state.reloads, 0);
    assert.match(state.toasts[0].message, /Update failed/);
    assert.equal(state.toasts[0].type, 'error');
});

test('attribute bulk delete preserves failed rows and reports successful and failed counts', async () => {
    const { context, state } = makeAttributePage({
        selected: [{ value: '7' }, { value: '8' }],
        fetchImpl: (_url, _options, requestNumber) =>
            requestNumber === 1
                ? Promise.resolve({ ok: true, json: async () => ({ success: true }) })
                : Promise.reject(new Error('offline')),
    });

    context.handleAttrBulkAction();
    assert.equal(typeof state.confirm, 'function');
    state.confirm();
    await flushPromises();

    assert.equal(state.requests.length, 2);
    assert.equal(state.reloads, 0);
    assert.deepEqual(state.refreshes, ['attributes']);
    assert.match(state.toasts[0].message, /1 deleted; 1 failed/);
    assert.equal(state.toasts[0].type, 'error');
});

test('attribute term removal is blocked without the styled confirmation controller', () => {
    const state = { requests: 0, toasts: [], reloads: 0 };
    const window = {
        DTProducts: null,
        dtAdminFetch() {
            state.requests += 1;
            return Promise.resolve({ ok: true, json: async () => ({ success: true }) });
        },
        showToast(message, type) {
            state.toasts.push({ message, type });
        },
        location: {
            reload() {
                state.reloads += 1;
            },
        },
    };
    const document = {
        getElementById() {
            return null;
        },
    };
    const context = { window, document, URLSearchParams, Promise };
    runInNewContext(termsInlineScript, context);

    context.removeTerm('Silk', '');

    assert.equal(state.requests, 0);
    assert.equal(state.reloads, 0);
    assert.match(state.toasts[0].message, /Secure confirmation is unavailable/);
    assert.equal(state.toasts[0].type, 'error');
});

test('attribute term network errors are reported without a false success or reload', async () => {
    const state = { requests: 0, toasts: [], reloads: 0 };
    const window = {
        dtAdminFetch() {
            state.requests += 1;
            return Promise.reject(new Error('offline'));
        },
        showToast(message, type) {
            state.toasts.push({ message, type });
        },
        location: {
            reload() {
                state.reloads += 1;
            },
        },
    };
    const document = {
        getElementById() {
            return null;
        },
    };
    const context = { window, document, URLSearchParams, Promise };
    runInNewContext(termsInlineScript, context);

    const result = await context.postTermAction('add_term', 'Silk', '');

    assert.equal(result, false);
    assert.equal(state.requests, 1);
    assert.equal(state.reloads, 0);
    assert.match(state.toasts[0].message, /offline/);
    assert.equal(state.toasts[0].type, 'error');
});

test('variant bulk refresh reloads current data and is labelled accurately', () => {
    const state = { reloads: 0 };
    const window = {
        location: {
            reload() {
                state.reloads += 1;
            },
        },
    };
    const document = {
        getElementById(id) {
            return id === 'variantBulkActionSelect' ? { value: 'refresh' } : null;
        },
        querySelectorAll() {
            return [];
        },
    };
    const context = { window, document };
    runInNewContext(variantsInlineScript, context);

    context.handleVariantBulkAction();

    assert.equal(state.reloads, 1);
    assert.match(variantsPageSource, /<option value="refresh">Reload variant data<\/option>/);
    assert.doesNotMatch(variantsPageSource, /value="sync"|Refresh live stock/);
});
