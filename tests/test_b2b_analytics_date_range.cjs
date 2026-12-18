'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const files = ['wholesale', 'retailer', 'reseller'];
for (const portal of files) {
    const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', `${portal}.js`), 'utf8');
    const start = source.indexOf('        function getAnalyticsDateBounds(range) {');
    const end = source.indexOf('\n        var WS_ICONS = {', start);
    assert(start >= 0 && end > start, `${portal}: date range helper must be present before analytics config`);
    const context = {};
    vm.runInNewContext(source.slice(start, end) + '\nglobalThis.filterRange = filterAnalyticsOrders;', context);

    const now = new Date();
    const dayStart = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const weekStart = new Date(dayStart);
    weekStart.setDate(weekStart.getDate() - ((weekStart.getDay() + 6) % 7));
    const priorDay = new Date(weekStart);
    priorDay.setDate(priorDay.getDate() - 1);
    const monthStart = new Date(now.getFullYear(), now.getMonth(), 1);
    const priorMonthStart = new Date(now.getFullYear(), now.getMonth() - 1, 1);
    const fiscalYearStart = new Date(now.getFullYear() - (now.getMonth() < 3 ? 1 : 0), 3, 1);
    const toIsoDay = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    const orders = [
        { id: 'week-start', created_at: `${weekStart.getFullYear()}-${String(weekStart.getMonth() + 1).padStart(2, '0')}-${String(weekStart.getDate()).padStart(2, '0')} 09:30:00` },
        { id: 'today', date: `${dayStart.getFullYear()}-${String(dayStart.getMonth() + 1).padStart(2, '0')}-${String(dayStart.getDate()).padStart(2, '0')}` },
        { id: 'prior-day', created_at: toIsoDay(priorDay) },
        { id: 'month-start', date: toIsoDay(monthStart) },
        { id: 'prior-month-start', order_date: toIsoDay(priorMonthStart) },
        { id: 'fiscal-start', created_at: toIsoDay(fiscalYearStart) },
        { id: 'no-date' },
        { id: 'invalid-date', date: 'not-a-date' },
        { id: 'custom-end', created_at: '2024-05-03 23:59:59' },
        { id: 'after-custom-end', created_at: '2024-05-04 00:00:00' },
    ];
    assert.deepEqual(JSON.parse(JSON.stringify(context.filterRange(orders, 'week').map(o => o.id))), ['week-start', 'today'], `${portal}: week preset includes Monday through today only`);
    const todayExpected = weekStart.getTime() === dayStart.getTime() ? ['week-start', 'today'] : ['today'];
    assert.deepEqual(JSON.parse(JSON.stringify(context.filterRange(orders, 'today').map(o => o.id))), todayExpected, `${portal}: today preset returns today's records`);
    const thisMonthIds = context.filterRange(orders, 'month').map(o => o.id);
    assert(thisMonthIds.includes('month-start') && !thisMonthIds.includes('prior-month-start'), `${portal}: current month preset filters by calendar month`);
    assert(context.filterRange(orders, 'last_month').some(o => o.id === 'prior-month-start'), `${portal}: last month preset includes the previous month's first day`);
    assert(context.filterRange(orders, 'year').some(o => o.id === 'fiscal-start'), `${portal}: fiscal year preset starts in April`);
    assert.deepEqual(JSON.parse(JSON.stringify(context.filterRange(orders, { type: 'custom', start: '2024-05-02', end: '2024-05-03' }).map(o => o.id))), ['custom-end'], `${portal}: custom range includes its end date`);
    assert.equal(context.filterRange(orders, { type: 'custom', start: 'bad', end: '2024-05-03' }).length, 0, `${portal}: invalid custom dates return no records`);
}
console.log('PASS: 21 B2B date-range assertions across wholesale, retailer, reseller');
