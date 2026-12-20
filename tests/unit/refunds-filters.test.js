import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const refundsScript = readFileSync(new URL('../../admin/orders/assets/js/refunds.js', import.meta.url), 'utf8');
const refundsPage = readFileSync(new URL('../../admin/orders/refunds.php', import.meta.url), 'utf8');

function buildRefundsUi() {
    const rows = [
        { method: 'direct_upi', label: 'Order 1 direct upi', status: 'pending', followupGroup: 'gateway' },
        { method: 'Razorpay', label: 'Order 2 razorpay', status: 'pending', followupGroup: 'gateway' },
        { method: 'cashfree_pg', label: 'Order 3 cashfree', status: 'pending', followupGroup: 'gateway' },
        { method: '', label: 'Order 4 not recorded', status: 'unavailable', followupGroup: 'other' },
    ].map((record) => ({
        dataset: { method: record.method },
        textContent: record.label,
        style: { display: '' },
        getAttribute(name) {
            return (
                {
                    'data-method': record.method,
                    'data-status': record.status,
                    'data-followup-group': record.followupGroup,
                }[name] || ''
            );
        },
    }));
    const document = {
        readyState: 'complete',
        addEventListener() {},
        querySelectorAll(selector) {
            return selector === '#refundTableBody tr' ? rows : [];
        },
    };
    const window = {};
    runInNewContext(refundsScript, { window, document });
    return { rows, filters: window.DT_REFUNDS };
}

test('refund filters match normalized saved payment methods and gateway aliases', () => {
    const { rows, filters } = buildRefundsUi();

    filters.filterByMethod('upi');
    assert.deepEqual(
        rows.map((row) => row.style.display),
        ['', 'none', 'none', 'none']
    );

    filters.filterByMethod('razorpay');
    assert.deepEqual(
        rows.map((row) => row.style.display),
        ['none', '', 'none', 'none']
    );

    filters.filterByMethod('cashfree');
    assert.deepEqual(
        rows.map((row) => row.style.display),
        ['none', 'none', '', 'none']
    );

    filters.filterByMethod('not_recorded');
    assert.deepEqual(
        rows.map((row) => row.style.display),
        ['none', 'none', 'none', '']
    );
});

test('refund picker names original order method and covers saved checkout methods', () => {
    assert.match(refundsPage, /All Payment Methods/);
    assert.match(refundsPage, /Order Payment Method/);
    assert.match(refundsPage, /data-method-label=/);
    assert.match(refundsScript, /row\.dataset\.methodLabel/);
    for (const method of [
        'upi',
        'razorpay',
        'cashfree',
        'bank_transfer',
        'wallet',
        'credit',
        'cod',
        'whatsapp',
        'not_recorded',
    ]) {
        assert.match(refundsPage, new RegExp(`<option value="${method}">`));
    }
    assert.doesNotMatch(refundsPage, /All Payout Methods|Payout Gateway/);
});
