import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const pageSource = fs.readFileSync(new URL('../../admin/whatsapp/leads.php', import.meta.url), 'utf8');
const inlineScript = pageSource.match(/<script>\s*([\s\S]*?)\s*<\/script>/)?.[1];
assert.ok(inlineScript, 'Lead filter script must be present in the admin page.');

function createLeadRow(name, phone, type, status) {
    const attributes = {
        'data-name': name.toLowerCase(),
        'data-phone': phone,
        'data-type': type,
        'data-status': status,
    };
    return {
        attributes,
        style: {},
        getAttribute(name) {
            return this.attributes[name] ?? null;
        },
    };
}

function createFilterHarness(rows) {
    const controls = {
        leadSearchInput: { value: '' },
        leadTypeFilter: { value: 'all' },
        leadStatusFilter: { value: 'all' },
        leadsNoResults: { style: { display: 'none' } },
    };
    const context = {
        document: {
            getElementById(id) {
                return controls[id] ?? null;
            },
            querySelectorAll(selector) {
                assert.equal(selector, '.lead-row');
                return rows;
            },
        },
    };
    vm.runInNewContext(inlineScript, context);
    return { controls, context };
}

test('retailer tier and pending account filters combine independently', () => {
    const rows = [
        createLeadRow('Retail Boutique', '919100000001', 'retailer', 'pending'),
        createLeadRow('Retail Shop', '919100000002', 'retail', 'pending'),
        createLeadRow('Active Boutique', '919100000003', 'retailer', 'active'),
    ];
    const { controls, context } = createFilterHarness(rows);
    controls.leadTypeFilter.value = 'retailer';
    controls.leadStatusFilter.value = 'pending';

    context.filterLeads();

    assert.deepEqual(
        rows.map((row) => row.style.display),
        ['', 'none', 'none']
    );
    assert.equal(controls.leadsNoResults.style.display, 'none');
});

test('search, trade tier, and account status filters can show an explicit empty result', () => {
    const rows = [
        createLeadRow('Retail Boutique', '919100000001', 'retailer', 'pending'),
        createLeadRow('Wholesale House', '919100000002', 'wholesale', 'active'),
    ];
    const { controls, context } = createFilterHarness(rows);
    controls.leadSearchInput.value = 'retail';
    controls.leadTypeFilter.value = 'retailer';
    controls.leadStatusFilter.value = 'active';

    context.filterLeads();

    assert.deepEqual(
        rows.map((row) => row.style.display),
        ['none', 'none']
    );
    assert.equal(controls.leadsNoResults.style.display, '');
});
