/**
 * order-list.js — Table Search, Multi-Filter, Sorting & Column Visibility
 * DT Brand's & Jai Hanuman Tex
 */

(function() {
    'use strict';

    window.DT_ORDER_LIST = {
        pageSize: 25,
        currentPage: 1,
        filteredRows: [],

        filterTable: function() {
            const query = (document.getElementById('orderSearchInput')?.value || '').toLowerCase().trim();
            const statusFilter = (document.getElementById('statusFilterSelect')?.value || '').toLowerCase();
            const paymentFilter = (document.getElementById('paymentFilterSelect')?.value || '').toLowerCase();
            const segmentFilter = (document.getElementById('advancedCustomerSegment')?.value || 'all').toLowerCase();
            const methodFilter = (document.getElementById('advancedPaymentMethod')?.value || 'all').toLowerCase();
            const courierFilter = (document.getElementById('advancedCourier')?.value || 'all').toLowerCase();
            const startDate = document.getElementById('filterStartDate')?.value || '';
            const endDate = document.getElementById('filterEndDate')?.value || '';
            const rows = document.querySelectorAll('#ordersTableBody tr.dt-order-row');
            const sourceAvailable = document.getElementById('ordersTableBody')?.dataset.sourceAvailable !== 'false';

            if (!sourceAvailable) {
                this.filteredRows = [];
                this.currentPage = 1;
                const countDisplay = document.getElementById('ordersCountDisplay');
                if (countDisplay) countDisplay.textContent = 'Order data unavailable';
                const emptyState = document.getElementById('ordersEmptyState');
                if (emptyState) emptyState.style.display = 'block';
                this.updatePaginationControls(0);
                return;
            }

            const matchingRows = [];

            rows.forEach(row => {
                if (row.dataset.deleted === 'true') {
                    row.dataset.filterMatch = 'false';
                    return;
                }
                const orderId = (row.dataset.id || '').toLowerCase();
                const customerId = (row.dataset.customerId || '').trim();
                const customer = (row.dataset.customer || '').toLowerCase();
                const phone = (row.dataset.phone || '').toLowerCase();
                const sku = (row.dataset.sku || '').toLowerCase();
                const tracking = (row.dataset.tracking || '').toLowerCase();
                const itemSummary = (row.querySelector('.col-items')?.textContent || '').toLowerCase();
                const status = (row.dataset.status || '').toLowerCase();
                const payment = (row.dataset.payment || '').toLowerCase();
                const channel = (row.dataset.channel || '').toLowerCase();
                const method = (row.dataset.method || '').toLowerCase();
                const courier = (row.dataset.courier || '').toLowerCase();
                const orderDate = row.dataset.orderDate || '';

                const customerIdQuery = /^customer #([1-9]\d*)$/i.exec(query);
                const matchesQuery =
                    !query ||
                    (customerIdQuery
                        ? customerId === customerIdQuery[1]
                        : orderId.includes(query) ||
                          customerId === query ||
                          customer.includes(query) ||
                          phone.includes(query) ||
                          sku.includes(query) ||
                          tracking.includes(query) ||
                          itemSummary.includes(query));
                const matchesStatus = !statusFilter || statusFilter === 'all' || status === statusFilter;
                const matchesPayment = !paymentFilter || paymentFilter === 'all' || payment === paymentFilter
                    || (paymentFilter === 'refunded' && payment === 'partially_refunded');
                const matchesSegment = segmentFilter === 'all'
                    || (segmentFilter === 'b2b' && channel === 'wholesale')
                    || (segmentFilter === 'b2c' && channel === 'retail')
                    || channel === segmentFilter;
                const methodNeedles = {
                    bank: ['bank', 'neft', 'rtgs', 'imps'],
                    gateway: ['razorpay', 'cashfree', 'gateway'],
                    credit: ['credit', 'ledger'],
                    wallet: ['wallet'],
                    upi: ['upi', 'gpay', 'phonepe', 'paytm'],
                    cod: ['cod', 'cash_on_delivery', 'cash on delivery'],
                    whatsapp: ['whatsapp']
                };
                const methodNeedle = methodNeedles[methodFilter] || [];
                const matchesMethod = methodFilter === 'all' || methodNeedle.some(token => method.includes(token));
                const courierNeedle = courierFilter === 'bluedart' ? ['bluedart', 'blue dart'] : [courierFilter];
                const matchesCourier = courierFilter === 'all' || courierNeedle.some(token => courier.includes(token));
                const matchesDate = (!startDate || (orderDate !== '' && orderDate >= startDate))
                    && (!endDate || (orderDate !== '' && orderDate <= endDate));

                if (matchesQuery && matchesStatus && matchesPayment && matchesSegment && matchesMethod && matchesCourier && matchesDate) {
                    row.dataset.filterMatch = 'true';
                    matchingRows.push(row);
                } else {
                    row.dataset.filterMatch = 'false';
                }
            });

            this.filteredRows = matchingRows;
            this.currentPage = 1;
            this.renderCurrentPage();

            if (window.DT_BULK_ACTIONS && typeof window.DT_BULK_ACTIONS.onFilterChanged === 'function') {
                window.DT_BULK_ACTIONS.onFilterChanged();
            }
        },

        renderCurrentPage: function() {
            const total = this.filteredRows.length;
            const totalPages = Math.max(1, Math.ceil(total / this.pageSize));
            this.currentPage = Math.max(1, Math.min(this.currentPage, totalPages));
            const firstIndex = (this.currentPage - 1) * this.pageSize;
            const lastIndex = Math.min(firstIndex + this.pageSize, total);
            const pageRows = new Set(this.filteredRows.slice(firstIndex, lastIndex));

            document.querySelectorAll('#ordersTableBody tr.dt-order-row').forEach(row => {
                const isOnPage = pageRows.has(row);
                row.style.display = isOnPage ? '' : 'none';
                if (!isOnPage) {
                    const detailsRow = document.getElementById('detailsRow_' + (row.dataset.dbId || ''));
                    if (detailsRow) detailsRow.style.display = 'none';
                    const expandButton = row.querySelector('.dt-expand-btn');
                    if (expandButton) {
                        expandButton.style.transform = 'rotate(0deg)';
                        expandButton.style.color = '#64748B';
                    }
                }
            });

            const countDisplay = document.getElementById('ordersCountDisplay');
            if (countDisplay) {
                const firstVisible = total > 0 ? firstIndex + 1 : 0;
                countDisplay.textContent = 'Showing ' + firstVisible + '–' + lastIndex + ' of ' + total + ' Orders';
            }

            const emptyState = document.getElementById('ordersEmptyState');
            if (emptyState) {
                emptyState.style.display = total === 0 ? 'block' : 'none';
            }

            this.updatePaginationControls(totalPages);
            if (window.DT_BULK_ACTIONS && typeof window.DT_BULK_ACTIONS.syncMasterCheckbox === 'function') {
                window.DT_BULK_ACTIONS.syncMasterCheckbox();
            }
        },

        updatePaginationControls: function(totalPages) {
            const controls = document.getElementById('ordersPaginationControls');
            if (!controls) return;
            const pageCount = Math.max(1, totalPages);
            const buttons = controls.querySelectorAll('[data-page-action]');
            buttons.forEach(button => {
                const action = button.dataset.pageAction;
                button.disabled = action === 'first' || action === 'previous'
                    ? this.currentPage <= 1
                    : this.currentPage >= pageCount;
            });
            const currentLabel = document.getElementById('ordersCurrentPage');
            if (currentLabel) currentLabel.textContent = 'Page ' + this.currentPage + ' of ' + pageCount;
        },

        goToPage: function(requestedPage) {
            const page = Number(requestedPage);
            if (!Number.isInteger(page)) return;
            this.currentPage = page;
            this.renderCurrentPage();
        },

        handlePaginationClick: function(event) {
            const button = event.target.closest('[data-page-action]');
            if (!button || button.disabled) return;
            const totalPages = Math.max(1, Math.ceil(this.filteredRows.length / this.pageSize));
            const action = button.dataset.pageAction;
            const page = action === 'first' ? 1
                : action === 'previous' ? this.currentPage - 1
                : action === 'next' ? this.currentPage + 1
                : action === 'last' ? totalPages
                : this.currentPage;
            this.goToPage(page);
        },

        selectStatusPill: function(statusKey, element, event) {
            if (event && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
                event.preventDefault();
            } else {
                return;
            }

            // Update active pill styling
            document.querySelectorAll('.dt-flow-pill').forEach(pill => pill.classList.remove('active'));
            if (element) {
                element.classList.add('active');
                element.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
            }

            // Sync with status dropdown filter
            const filterType = element?.dataset.filterType || 'fulfillment';
            const select = document.getElementById(filterType === 'payment' ? 'paymentFilterSelect' : 'statusFilterSelect');
            if (select) {
                select.value = statusKey;
            }
            if (filterType === 'payment') {
                const statusSelect = document.getElementById('statusFilterSelect');
                if (statusSelect) statusSelect.value = 'all';
            } else {
                const paymentSelect = document.getElementById('paymentFilterSelect');
                if (paymentSelect) paymentSelect.value = 'all';
            }

            // Filter table instantly in real-time
            this.filterTable();

            // Update URL in browser history silently
            const targetUrl = element ? element.getAttribute('href') : '/admin/orders/index.php';
            if (window.history && window.history.pushState) {
                window.history.pushState({ status: statusKey }, '', targetUrl);
            }

            // Toast notification feedback
            if (window.DT_ORDERS) {
                const count = element?.querySelector('.dt-flow-count')?.textContent || '';
                const label = element?.querySelector('.dt-flow-label')?.textContent || statusKey;
                window.DT_ORDERS.showToast(`Filtered: ${label} (${count} orders)`);
            }
        },

        scrollStatusFlow: function(direction) {
            const scrollContainer = document.querySelector('.dt-status-flow-scroll');
            if (!scrollContainer) return;
            const scrollAmount = 240 * direction;
            scrollContainer.scrollBy({ left: scrollAmount, behavior: 'smooth' });
        },

        clearSearch: function() {
            const input = document.getElementById('orderSearchInput');
            if (input) {
                input.value = '';
                input.focus();
            }
            const clearBtn = document.getElementById('orderSearchClear');
            if (clearBtn) clearBtn.classList.remove('visible');
            this.filterTable();
        },

        toggleColumnMenu: function(event) {
            if (event) event.stopPropagation();
            const menu = document.getElementById('columnVisibilityMenu');
            if (!menu) return;
            const isVisible = menu.style.display === 'block';
            menu.style.display = isVisible ? 'none' : 'block';
        },

        toggleColumn: function(colClass, isChecked) {
            const cells = document.querySelectorAll('.' + colClass);
            cells.forEach(c => c.style.display = isChecked ? '' : 'none');
            
            // Save state in localStorage
            try {
                const hiddenCols = JSON.parse(localStorage.getItem('dt_hidden_order_cols') || '{}');
                hiddenCols[colClass] = !isChecked;
                localStorage.setItem('dt_hidden_order_cols', JSON.stringify(hiddenCols));
            } catch {
                // Column visibility remains usable when browser storage is blocked.
            }

            if (window.DT_ORDERS) {
                const cleanName = colClass.replace('col-', '').toUpperCase();
                window.DT_ORDERS.showToast(isChecked ? cleanName + ' column visible' : cleanName + ' column hidden');
            }
        },

        resetAllColumns: function() {
            try {
                localStorage.removeItem('dt_hidden_order_cols');
            } catch {
                // Resetting the visible columns does not depend on storage access.
            }

            const checkboxes = document.querySelectorAll('#columnVisibilityMenu input[type="checkbox"]');
            checkboxes.forEach(cb => {
                cb.checked = true;
                const colClass = cb.dataset.col;
                if (colClass) {
                    const cells = document.querySelectorAll('.' + colClass);
                    cells.forEach(c => c.style.display = '');
                }
            });

            if (window.DT_ORDERS) window.DT_ORDERS.showToast('All columns restored to default view');
        },

        initColumnPreferences: function() {
            try {
                const hiddenCols = JSON.parse(localStorage.getItem('dt_hidden_order_cols') || '{}');
                Object.keys(hiddenCols).forEach(colClass => {
                    const isHidden = hiddenCols[colClass];
                    if (isHidden) {
                        const cells = document.querySelectorAll('.' + colClass);
                        cells.forEach(c => c.style.display = 'none');
                        const cb = document.querySelector(`#columnVisibilityMenu input[data-col="${colClass}"]`);
                        if (cb) cb.checked = false;
                    }
                });
            } catch {
                // Treat saved column preferences as optional browser state.
            }
        }
    };

    // Close menu when clicking outside
    document.addEventListener('click', function(e) {
        const menu = document.getElementById('columnVisibilityMenu');
        const wrap = document.querySelector('.dt-col-dropdown-wrap');
        if (menu && wrap && !wrap.contains(e.target)) {
            menu.style.display = 'none';
        }
    });

    const initializeOrderList = function() {
        const searchInput = document.getElementById('orderSearchInput');
        const clearSearchButton = document.getElementById('orderSearchClear');
        if (clearSearchButton) clearSearchButton.classList.toggle('visible', Boolean(searchInput?.value));
        window.DT_ORDER_LIST.initColumnPreferences();
        window.DT_ORDER_LIST.filterTable();
        const paginationControls = document.getElementById('ordersPaginationControls');
        if (paginationControls) {
            paginationControls.addEventListener('click', event => window.DT_ORDER_LIST.handlePaginationClick(event));
        }
    };

    // Auto-init on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeOrderList);
    } else {
        initializeOrderList();
    }
})();
