import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const orderListScript = readFileSync(new URL('../../admin/orders/assets/js/order-list.js', import.meta.url), 'utf8');
const orderFiltersMarkup = readFileSync(
    new URL('../../admin/orders/components/order-filters.php', import.meta.url),
    'utf8'
);

function filterOrders({ segment = 'all', method = 'all', rows = [] } = {}) {
    const controls = new Map([
        ['orderSearchInput', { value: '' }],
        ['statusFilterSelect', { value: 'all' }],
        ['paymentFilterSelect', { value: 'all' }],
        ['advancedCustomerSegment', { value: segment }],
        ['advancedPaymentMethod', { value: method }],
        ['advancedCourier', { value: 'all' }],
        ['filterStartDate', { value: '' }],
        ['filterEndDate', { value: '' }],
        ['ordersTableBody', { dataset: { sourceAvailable: 'true' } }],
    ]);
    const document = {
        readyState: 'loading',
        addEventListener() {},
        getElementById(id) {
            return controls.get(id) || null;
        },
        querySelectorAll(selector) {
            return selector === '#ordersTableBody tr.dt-order-row' ? rows : [];
        },
    };
    const window = {};
    runInNewContext(orderListScript, { window, document });
    window.DT_ORDER_LIST.renderCurrentPage = () => {};
    window.DT_ORDER_LIST.filterTable();
    return rows.filter((row) => row.dataset.filterMatch === 'true');
}

function makeOrder({ id, method, channel }) {
    return {
        dataset: { id, method, channel, status: 'pending', payment: 'pending', orderDate: '2026-12-20' },
        querySelector() {
            return { textContent: 'Fabric order' };
        },
    };
}

test('online gateway filter matches Razorpay and Cashfree but not B2B credit', () => {
    const razorpay = makeOrder({ id: 'RZP-1', method: 'razorpay', channel: 'retail' });
    const cashfree = makeOrder({ id: 'CF-2', method: 'cashfree', channel: 'retail' });
    const credit = makeOrder({ id: 'CR-3', method: 'credit', channel: 'wholesale' });

    assert.deepEqual(filterOrders({ method: 'gateway', rows: [razorpay, cashfree, credit] }), [razorpay, cashfree]);
    assert.deepEqual(filterOrders({ method: 'credit', rows: [razorpay, cashfree, credit] }), [credit]);
});

test('WhatsApp segment and payment filters include saved WhatsApp orders', () => {
    const whatsappOrder = makeOrder({ id: 'WA-1', method: 'whatsapp', channel: 'whatsapp' });
    const retailOrder = makeOrder({ id: 'RT-2', method: 'razorpay', channel: 'retail' });

    assert.deepEqual(filterOrders({ segment: 'whatsapp', rows: [whatsappOrder, retailOrder] }), [whatsappOrder]);
    assert.deepEqual(filterOrders({ method: 'whatsapp', rows: [whatsappOrder, retailOrder] }), [whatsappOrder]);
});

test('advanced filter options describe stored payment methods and WhatsApp channel', () => {
    assert.match(orderFiltersMarkup, /<option value="whatsapp">WhatsApp Order<\/option>/);
    assert.match(orderFiltersMarkup, /<option value="gateway">Online Gateway \(Razorpay \/ Cashfree\)<\/option>/);
    assert.match(orderFiltersMarkup, /<option value="credit">B2B Credit Ledger<\/option>/);
    assert.doesNotMatch(orderFiltersMarkup, /Credit \/ Debit Card/);
});
