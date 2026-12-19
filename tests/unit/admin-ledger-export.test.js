import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const orderViewScript = readFileSync(new URL('../../admin/orders/assets/js/order-view.js', import.meta.url), 'utf8');

function exportLedger(order) {
    const downloads = [];
    const toasts = [];
    const blobs = [];
    const nodes = new Map([
        ['ledgerCustomerName', { textContent: 'Ledger Customer' }],
        ['ledgerPhoneText', { textContent: '9876543210' }],
        ['ledgerEmailText', { textContent: 'customer@example.test' }],
        ['ledgerLifetimeBusiness', { textContent: '1,000.00' }],
        ['ledgerTotalSettled', { textContent: '500.00' }],
        ['ledgerOutstandingBalance', { textContent: '500.00' }],
        ['customerLedgerTableBody', { querySelectorAll: () => [] }],
    ]);
    const document = {
        getElementById(id) {
            return nodes.get(id) || null;
        },
        createElement(tagName) {
            assert.equal(tagName, 'a');
            return {
                href: '',
                download: '',
                click() {
                    downloads.push({ href: this.href, filename: this.download });
                },
            };
        },
        body: {
            appendChild() {},
            removeChild() {},
        },
    };
    const window = {
        location: { search: '?id=order-42' },
        currentOrder: null,
        DT_ORDERS: {
            orders: order ? [order] : [],
            showToast(message) {
                toasts.push(message);
            },
        },
    };
    class TestBlob {
        constructor(parts, options) {
            this.parts = parts;
            this.type = options.type;
            blobs.push(this);
        }
    }
    const URL = {
        createObjectURL(blob) {
            assert.equal(blob, blobs[0]);
            return 'blob:test-ledger';
        },
        revokeObjectURL() {},
    };

    runInNewContext(orderViewScript, { window, document, Blob: TestBlob, URL, URLSearchParams, Date });
    window.DT_ORDER_VIEW.exportLedgerCSV();
    return { downloads, toasts, blobs };
}

test('customer ledger export downloads with the saved account tier', () => {
    const result = exportLedger({ id: 'order-42', customer_type: 'wholesale' });
    assert.equal(result.downloads.length, 1);
    assert.match(result.downloads[0].filename, /^DT_Brands_Ledger_Ledger_Customer_.*\.xls$/);
    assert.match(result.blobs[0].parts.join(''), /<td class="value-cell" colspan="3">wholesale<\/td>/);
    assert.deepEqual(result.toasts, ['Customer ledger exported successfully as formatted Excel statement']);
});

test('customer ledger export completes with a truthful fallback when account tier is missing', () => {
    const result = exportLedger(null);
    assert.equal(result.downloads.length, 1);
    assert.match(result.blobs[0].parts.join(''), /<td class="value-cell" colspan="3">Not recorded<\/td>/);
    assert.equal(result.toasts.length, 1);
});
