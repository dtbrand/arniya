/**
 * order-filters.js — Advanced Filter Drawer & Date Range Presets
 * DT Brand's & Jai Hanuman Tex
 */

(function() {
    'use strict';

    window.DT_ORDER_FILTERS = {
        openDrawer: function() {
            const drawer = document.getElementById('orderFilterDrawer');
            if (drawer) drawer.classList.add('open');
        },

        closeDrawer: function() {
            const drawer = document.getElementById('orderFilterDrawer');
            if (drawer) drawer.classList.remove('open');
        },

        applyFilters: function() {
            const start = document.getElementById('filterStartDate')?.value || '';
            const end = document.getElementById('filterEndDate')?.value || '';
            if (start && end && start > end) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Start date must be on or before the end date.', 'warning');
                return;
            }
            this.closeDrawer();
            if (window.DT_ORDER_LIST) window.DT_ORDER_LIST.filterTable();
            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Advanced filters applied');
        },

        resetFilters: function() {
            const form = document.getElementById('orderFilterForm');
            if (form) form.reset();
            const search = document.getElementById('orderSearchInput');
            if (search) search.value = '';
            const searchClear = document.getElementById('orderSearchClear');
            if (searchClear) searchClear.classList.remove('visible');
            const status = document.getElementById('statusFilterSelect');
            if (status) status.value = 'all';
            const payment = document.getElementById('paymentFilterSelect');
            if (payment) payment.value = 'all';
            this.closeDrawer();
            if (window.DT_ORDER_LIST) window.DT_ORDER_LIST.filterTable();
            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Filters reset to default');
        },

        setDatePreset: function(preset) {
            const now = new Date();
            let start = new Date();
            let end = new Date();

            if (preset === 'today') {
                // today
            } else if (preset === 'yesterday') {
                start.setDate(now.getDate() - 1);
                end.setDate(now.getDate() - 1);
            } else if (preset === 'last7') {
                start.setDate(now.getDate() - 7);
            } else if (preset === 'last30') {
                start.setDate(now.getDate() - 30);
            }

            const startInput = document.getElementById('filterStartDate');
            const endInput = document.getElementById('filterEndDate');
            const formatLocalDate = date => {
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');
                return `${year}-${month}-${day}`;
            };
            if (startInput) startInput.value = formatLocalDate(start);
            if (endInput) endInput.value = formatLocalDate(end);

            if (window.DT_ORDERS) window.DT_ORDERS.showToast(`Date preset set to: ${preset}`);
        }
    };
})();
