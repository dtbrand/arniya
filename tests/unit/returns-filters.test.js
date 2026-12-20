import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const returnsScript = readFileSync(new URL('../../admin/orders/assets/js/returns.js', import.meta.url), 'utf8');

function buildReturnsUi() {
    const rows = [
        { dataset: { type: 'refund' }, textContent: 'RET-REFUND-1 Asha', style: { display: '' } },
        { dataset: { type: 'replacement' }, textContent: 'RET-REPLACE-2 Asha', style: { display: '' } },
        { dataset: { type: 'store_credit' }, textContent: 'RET-CREDIT-3 Neha', style: { display: '' } },
    ];
    const document = {
        readyState: 'complete',
        addEventListener() {},
        querySelectorAll(selector) {
            return selector === '#rmaTableBody tr' ? rows : [];
        },
    };
    const window = {};
    runInNewContext(returnsScript, { window, document });
    return { rows, filters: window.DT_RETURNS };
}

test('RMA type and search filters compose and retain each other', () => {
    const { rows, filters } = buildReturnsUi();

    filters.filterByType('refund');
    filters.handleSearch('replace');
    assert.deepEqual(rows.map(row => row.style.display), ['none', 'none', 'none']);

    filters.handleSearch('ret-refund');
    assert.deepEqual(rows.map(row => row.style.display), ['', 'none', 'none']);

    filters.filterByType('all');
    assert.deepEqual(rows.map(row => row.style.display), ['', 'none', 'none']);
});

test('RMA filters safely reset malformed filter input', () => {
    const { rows, filters } = buildReturnsUi();
    filters.filterByType(['refund']);
    filters.handleSearch(null);
    assert.deepEqual(rows.map(row => row.style.display), ['', '', '']);
});
