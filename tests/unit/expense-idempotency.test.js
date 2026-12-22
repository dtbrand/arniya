import assert from 'node:assert/strict';
import { webcrypto } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { TextEncoder } from 'node:util';
import test from 'node:test';

const helperSource = readFileSync(
    new URL('../../admin/reports/assets/js/expense-idempotency.js', import.meta.url),
    'utf8'
);

function createSessionStorage({ blocked = false } = {}) {
    const values = new Map();
    return {
        values,
        getItem(key) {
            if (blocked) throw new Error('storage read blocked');
            return values.get(key) ?? null;
        },
        setItem(key, value) {
            if (blocked) throw new Error('storage write blocked');
            values.set(key, String(value));
        },
        removeItem(key) {
            if (blocked) throw new Error('storage remove blocked');
            values.delete(key);
        },
    };
}

function loadExpenseIdempotency(storage) {
    const window = { crypto: webcrypto, sessionStorage: storage, TextEncoder };
    runInNewContext(helperSource, { window, Uint8Array, JSON, Object, String, Array });
    return window.DTExpenseIdempotency;
}

const expensePayload = (overrides = {}) => ({
    action: 'create',
    amount: '1250.0',
    category: 'rent',
    description: 'Monthly premises rent',
    incurred_on: '2026-12-22',
    vendor: 'Property owner',
    reference_text: 'INV-42',
    ...overrides,
});

test('expense retry key survives a page reload for the same normalized entry', async () => {
    const storage = createSessionStorage();
    const firstPage = loadExpenseIdempotency(storage);
    const firstKey = await firstPage.stableExpenseRequestKey(expensePayload());

    const reloadedPage = loadExpenseIdempotency(storage);
    const retryKey = await reloadedPage.stableExpenseRequestKey(expensePayload({ amount: '1250.00' }));

    assert.match(firstKey, /^[a-f0-9]{32}$/);
    assert.equal(retryKey, firstKey);
});

test('a changed expense receives a fresh key while normalized equivalent fields reuse the saved key', async () => {
    const storage = createSessionStorage();
    const manager = loadExpenseIdempotency(storage);
    const originalKey = await manager.stableExpenseRequestKey(expensePayload());
    const normalizedRetryKey = await manager.stableExpenseRequestKey(
        expensePayload({ category: ' RENT ', vendor: ' Property owner ' })
    );
    const changedExpenseKey = await manager.stableExpenseRequestKey(expensePayload({ amount: '1250.01' }));

    assert.equal(normalizedRetryKey, originalKey);
    assert.notEqual(changedExpenseKey, originalKey);
});

test('reverse request keys are scoped per ledger entry and cleared only after confirmed save', async () => {
    const storage = createSessionStorage();
    const manager = loadExpenseIdempotency(storage);
    const firstPayload = { action: 'reverse', entry_id: '11', reason: 'Duplicate invoice' };
    const secondPayload = { action: 'reverse', entry_id: '12', reason: 'Duplicate invoice' };
    const firstKey = await manager.stableExpenseRequestKey(firstPayload);
    const secondKey = await manager.stableExpenseRequestKey(secondPayload);

    assert.notEqual(secondKey, firstKey);
    manager.clearExpenseRequestKey(firstPayload, 'different-key');
    assert.equal(await manager.stableExpenseRequestKey(firstPayload), firstKey);
    manager.clearExpenseRequestKey(firstPayload, firstKey);
    assert.notEqual(await manager.stableExpenseRequestKey(firstPayload), firstKey);
});

test('expense mutation fails closed when session storage cannot preserve retry identity', async () => {
    const manager = loadExpenseIdempotency(createSessionStorage({ blocked: true }));

    await assert.rejects(manager.stableExpenseRequestKey(expensePayload()), /No expense request was sent/);
});
