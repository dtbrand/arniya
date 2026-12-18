'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

for (const portal of ['wholesale', 'retailer', 'reseller']) {
    const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', `${portal}.js`), 'utf8');
    const start = source.indexOf('        function getMonthlySalesData(orders) {');
    const end = source.indexOf('\n        window.switchSalesChartStyle = function', start);
    assert(start >= 0 && end > start, `${portal}: chart renderer block exists`);

    const makeNode = () => ({ attrs: {}, setAttribute(key, value) { this.attrs[key] = String(value); } });
    const line = makeNode();
    const area = makeNode();
    const axis = Array.from({ length: 5 }, () => ({ textContent: '' }));
    const nodes = Array.from({ length: 12 }, () => makeNode());
    const tooltip = { textContent: '' };
    const document = {
        getElementById(id) { return ({ svgLinePath: line, svgAreaPath: area, chartTooltipText: tooltip })[id] || null; },
        querySelectorAll(selector) {
            if (selector === '.ws-chart-node') return nodes;
            if (selector === '.ws-chart-y-axis span') return axis;
            return [];
        }
    };
    const now = new Date();
    const context = {
        document,
        window: { b2bAnalyticsOrders: [{ created_at: `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-15`, total: 50000 }] },
        activeOrdersList: [{ created_at: '2020-01-15', total: 900000 }],
        console
    };
    vm.runInNewContext(source.slice(start, end), context);
    context.window.renderRealSalesChart('zigzag');
    assert.equal(axis[0].textContent, '100k', `${portal}: axis scales to the filtered chart values`);
    assert.equal(axis[1].textContent, '75k', `${portal}: quarter-step axis labels match the chart scale`);
    assert.equal(tooltip.textContent, 'Selected range: ₹50,000 • 1 orders', `${portal}: chart tooltip summarizes filtered orders`);
    const currentMonthX = 40 + now.getMonth() * 46;
    assert(line.attrs.d.includes(`${currentMonthX},89`), `${portal}: plotted series excludes the unfiltered 2020 order`);

    context.window.b2bAnalyticsOrders = [];
    context.window.renderRealSalesChart('zigzag');
    assert.equal(axis[0].textContent, '100k', `${portal}: empty ranges reset axis labels`);
    assert.equal(tooltip.textContent, 'No dated order values match the selected range.', `${portal}: empty ranges show an accurate tooltip`);
}
console.log('PASS: 18 B2B sales-chart assertions across wholesale, retailer, reseller');
