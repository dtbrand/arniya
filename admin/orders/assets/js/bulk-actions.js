/**
 * bulk-actions.js — Multi-Select Checkboxes & Bulk Operations
 * DT Brand's & Jai Hanuman Tex
 */

function dtBulkOrdersEscapeHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

(function() {
    'use strict';

    window.DT_BULK_ACTIONS = {
        statusUpdateInFlight: false,
        deleteInFlight: false,

        toggleSelectAll: function(masterCheckbox) {
            const rows = document.querySelectorAll('#ordersTableBody tr.dt-order-row');
            rows.forEach(row => {
                if (row.style.display === 'none') return;
                const cb = row.querySelector('.dt-order-check');
                if (!cb) return;
                cb.checked = masterCheckbox.checked;
                row.classList.toggle('selected', cb.checked);
            });
            this.syncMasterCheckbox();
            this.updateBulkBar();
        },

        onRowCheckChange: function(checkbox) {
            const row = checkbox.closest('tr');
            if (row) {
                if (checkbox.checked) row.classList.add('selected');
                else row.classList.remove('selected');
            }

            // Sync master checkbox state
            this.syncMasterCheckbox();
            this.updateBulkBar();
        },

        syncMasterCheckbox: function() {
            const visibleRows = Array.from(document.querySelectorAll('#ordersTableBody tr.dt-order-row'))
                .filter(row => row.style.display !== 'none');
            const checked = visibleRows.filter(row => row.querySelector('.dt-order-check')?.checked).length;
            const masterCb = document.querySelector('.col-check input[type="checkbox"]');
            if (masterCb) {
                masterCb.checked = visibleRows.length > 0 && checked === visibleRows.length;
                masterCb.indeterminate = checked > 0 && checked < visibleRows.length;
            }
        },

        onFilterChanged: function() {
            document.querySelectorAll('#ordersTableBody tr.dt-order-row').forEach(row => {
                if (row.dataset.filterMatch !== 'false') return;
                const checkbox = row.querySelector('.dt-order-check');
                if (checkbox) checkbox.checked = false;
                row.classList.remove('selected');
            });
            this.syncMasterCheckbox();
            this.updateBulkBar();
        },

        updateBulkBar: function() {
            const checked = document.querySelectorAll('.dt-order-check:checked');
            const bulkBar = document.getElementById('ordersBulkBar');
            const countText = document.getElementById('bulkSelectedCount');

            if (checked.length > 0) {
                if (bulkBar) bulkBar.classList.add('active');
                if (countText) countText.textContent = `${checked.length} Order${checked.length > 1 ? 's' : ''} Selected`;
            } else {
                if (bulkBar) bulkBar.classList.remove('active');
            }
        },

        clearSelection: function() {
            const checkboxes = document.querySelectorAll('.dt-order-check, .col-check input[type="checkbox"]');
            checkboxes.forEach(cb => {
                cb.checked = false;
                cb.indeterminate = false;
                const row = cb.closest('tr');
                if (row) row.classList.remove('selected');
            });
            this.updateBulkBar();
        },

        getSelectedOrders: function() {
            const checked = document.querySelectorAll('.dt-order-check:checked');
            const orders = (window.DT_ORDERS && window.DT_ORDERS.orders) ? window.DT_ORDERS.orders : [];
            const result = [];

            checked.forEach(cb => {
                const row = cb.closest('tr');
                if (!row) return;
                const id = row.getAttribute('data-id') || row.querySelector('.dt-order-id-link')?.textContent?.trim();
                const found = orders.find(o => String(o.id) === String(id));
                if (found) result.push(found);
            });

            return result;
        },

        executeBulkStatus: function(newStatus) {
            if (this.statusUpdateInFlight) return;
            const checked = document.querySelectorAll('.dt-order-check:checked');
            if (checked.length === 0) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Please select at least 1 order to update status', 'warning');
                return;
            }

            const ids = [];
            checked.forEach(cb => {
                const row = cb.closest('tr');
                if (row) {
                    const id = row.getAttribute('data-id') || row.querySelector('.dt-order-id-link')?.textContent?.trim();
                    if (id) ids.push(id);
                }
            });

            if (ids.length === 0) return;

            this.statusUpdateInFlight = true;
            const actionButtons = Array.from(document.querySelectorAll('#ordersBulkBar button'));
            actionButtons.forEach(button => { button.disabled = true; });
            const finishRequest = () => {
                this.statusUpdateInFlight = false;
                actionButtons.forEach(button => { button.disabled = false; });
            };
            const dtAdminFetch = window.dtAdminFetch || fetch;
            dtAdminFetch('/api/orders.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'bulk_update_status',
                    order_ids: ids,
                    status: newStatus
                })
            })
            .then(async response => {
                const res = await response.json();
                if (!response.ok && (!res || !res.message)) {
                    throw new Error('The server rejected the bulk status update.');
                }
                return res;
            })
            .then(res => {
                if (res && res.success) {
                    const updatedIds = Array.isArray(res.updated_ids) ? res.updated_ids.map(String) : [];
                    updatedIds.forEach(id => {
                        const row = Array.from(document.querySelectorAll('tr.dt-order-row'))
                            .find(candidate => candidate.getAttribute('data-id') === id);
                        const badge = row?.querySelector('.dt-status-badge');
                        if (badge) {
                            badge.className = `dt-status-badge ${newStatus}`;
                            badge.replaceChildren();
                            const dot = document.createElement('span');
                            dot.className = 'dt-status-dot';
                            const label = document.createElement('span');
                            label.textContent = String(newStatus).replace(/_/g, ' ');
                            badge.append(dot, label);
                        }
                        if (row) row.dataset.status = newStatus;
                        if (window.DT_ORDERS && window.DT_ORDERS.orders) {
                            const target = window.DT_ORDERS.orders.find(o => String(o.id) === id);
                            if (target) target.status = newStatus;
                        }
                    });
                    if (window.DT_ORDERS) {
                        const failedCount = Number(res.failed_count || (Array.isArray(res.failed_ids) ? res.failed_ids.length : 0));
                        const message = res.partial
                            ? `Updated ${res.updated_count} order(s); ${failedCount} could not be updated.`
                            : `Updated ${res.updated_count || updatedIds.length} order(s) to ${newStatus.replace(/_/g, ' ').toUpperCase()} in live database.`;
                        window.DT_ORDERS.showToast(message, res.partial ? 'warning' : 'success');
                    }
                    window.setTimeout(() => window.location.reload(), 600);
                } else {
                    finishRequest();
                    if (window.DT_ORDERS) {
                        window.DT_ORDERS.showToast((res && res.message) ? res.message : 'Failed to update order status on server', 'danger');
                    }
                }
            })
            .catch(err => {
                finishRequest();
                console.error('Bulk update status error:', err);
                if (window.DT_ORDERS) {
                    window.DT_ORDERS.showToast(err?.message || 'Network error while updating order status on server', 'danger');
                }
            });
        },

        executeBulkPrintLabels: function() {
            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Batch labels are unavailable. Open each order to print its saved shipment address sheet.', 'warning');
        },

        executeBulkPrintInvoices: function() {
            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Batch invoices are unavailable. Open each order to print its saved order summary.', 'warning');
        },

        executeBulkPrintPackingSlips: function() {
            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Batch packing slips are unavailable. Open each order to print its saved packing slip.', 'warning');
        },

        executeBulkExport: function() {
            const selectedOrders = this.getSelectedOrders();
            if (selectedOrders.length === 0) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Please select at least 1 order to export', 'warning');
                return;
            }
            const ids = Array.from(document.querySelectorAll('.dt-order-check:checked'))
                .map(checkbox => Number(checkbox.closest('tr')?.dataset.dbId || 0))
                .filter(id => Number.isInteger(id) && id > 0);
            if (!ids.length) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Selected orders could not be resolved for export.', 'warning');
                return;
            }
            fetch('/admin/orders/export.php?download=1&format=csv&ids=' + encodeURIComponent(ids.join(',')), {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'text/csv, application/json' }
            }).then(function(response) {
                var contentType = (response.headers.get('Content-Type') || '').toLowerCase();
                if (!response.ok || contentType.indexOf('text/csv') === -1) {
                    return response.text().then(function(body) {
                        var data = {};
                        try { data = JSON.parse(body); } catch (ignore) {}
                        throw new Error(data.message || data.error || String(body || '').trim().slice(0, 240) || 'The selected order export could not be generated.');
                    });
                }
                return response.blob().then(function(blob) {
                    var disposition = response.headers.get('Content-Disposition') || '';
                    var match = disposition.match(/filename="?([^";]+)"?/i);
                    var link = document.createElement('a');
                    var objectUrl = URL.createObjectURL(blob);
                    link.href = objectUrl;
                    link.download = match ? match[1] : 'dtbrand-selected-orders.csv';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.setTimeout(function() { URL.revokeObjectURL(objectUrl); }, 1000);
                    if (window.DT_ORDERS) window.DT_ORDERS.showToast(`CSV downloaded for ${ids.length} selected orders.`, 'success');
                });
            }).catch(function(error) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast(error.message || 'The selected order export could not be generated.', 'error');
            });
        },

        executeBulkDelete: function() {
            if (this.deleteInFlight) return;
            const selectedOrders = this.getSelectedOrders();
            if (selectedOrders.length === 0) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Please select at least 1 order to delete');
                return;
            }
            if (selectedOrders.length > 100) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Select no more than 100 orders per delete request.', 'warning');
                return;
            }

            const modal = document.getElementById('bulkDeleteOrderModal');
            if (modal) {
                const countEl = document.getElementById('bulkDeleteCountText');
                if (countEl) {
                    countEl.textContent = `${selectedOrders.length} selected order${selectedOrders.length > 1 ? 's' : ''}`;
                }
                modal.style.display = 'flex';
            }
        },

        closeBulkDeleteModal: function() {
            const modal = document.getElementById('bulkDeleteOrderModal');
            if (modal) modal.style.display = 'none';
        },

        confirmBulkDelete: function() {
            if (this.deleteInFlight) return;
            const checkedBoxes = document.querySelectorAll('.dt-order-check:checked');
            if (checkedBoxes.length === 0) {
                this.closeBulkDeleteModal();
                return;
            }

            const ids = [];
            checkedBoxes.forEach(cb => {
                const row = cb.closest('tr');
                if (row) {
                    const id = row.getAttribute('data-id') || row.querySelector('.dt-order-id-link')?.textContent?.trim();
                    if (id && !ids.includes(id)) ids.push(id);
                }
            });

            if (ids.length === 0) {
                this.closeBulkDeleteModal();
                return;
            }
            if (ids.length > 100) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Select no more than 100 orders per delete request.', 'warning');
                return;
            }

            this.deleteInFlight = true;
            const modal = document.getElementById('bulkDeleteOrderModal');
            const submitBtn = modal?.querySelector('.dt-btn[onclick*="confirmBulkDelete"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.6';
                submitBtn.innerHTML = '<span class="dt-spin" style="display:inline-block; width:12px; height:12px; border:2px solid #FFF; border-top-color:transparent; border-radius:50%; animation:dtSpin 0.6s linear infinite;"></span> <span>Purging Records...</span>';
            }

            const dtAdminFetch = window.dtAdminFetch || fetch;

            dtAdminFetch('/api/orders.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'bulk_delete',
                    order_ids: ids
                })
            })
            .then(r => r.json())
            .then(res => {
                this.deleteInFlight = false;
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                    submitBtn.innerHTML = '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg> <span>Permanently Delete Selected</span>';
                }

                if (res && res.success) {
                    const deletedIds = Array.isArray(res.deleted_ids) ? res.deleted_ids.map(String) : [];

                    // 1. Animate and remove all deleted rows from the DOM
                    deletedIds.forEach(id => {
                        const row = Array.from(document.querySelectorAll('tr.dt-order-row'))
                            .find(candidate => candidate.getAttribute('data-id') === id);
                        const rowDbId = row?.getAttribute('data-db-id') || '';
                        const detailsRow = rowDbId ? document.getElementById(`detailsRow_${rowDbId}`) : null;
                        if (row) {
                            row.setAttribute('data-deleted', 'true');
                            row.style.transition = 'all 0.3s ease';
                            row.style.opacity = '0';
                            row.style.transform = 'translateX(20px)';
                            row.style.background = '#FEE2E2';
                            setTimeout(() => {
                                row.remove();
                                if (detailsRow) detailsRow.remove();
                            }, 300);
                        } else if (detailsRow) {
                            detailsRow.remove();
                        }
                    });

                    // 2. Clear bulk selection state and reset bulk bar
                    this.clearSelection();

                    // 3. Synchronize in-memory orders and all page counters in real-time
                    if (window.DT_ORDERS && typeof window.DT_ORDERS.syncCountersAfterDeletion === 'function') {
                        window.DT_ORDERS.syncCountersAfterDeletion(deletedIds);
                    }

                    // 4. Close modal and show feedback toast
                    this.closeBulkDeleteModal();
                    if (window.DT_ORDERS) {
                        const failedCount = Number(res.failed_count || (Array.isArray(res.failed_ids) ? res.failed_ids.length : 0));
                        const message = res.partial
                            ? `Deleted ${deletedIds.length} order(s); ${failedCount} could not be deleted.`
                            : `Permanently deleted ${deletedIds.length} order(s) from the database.`;
                        window.DT_ORDERS.showToast(message, res.partial ? 'warning' : 'success');
                    }
                } else {
                    const msg = (res && res.message) ? res.message : 'Bulk deletion failed.';
                    if (window.DT_ORDERS) {
                        window.DT_ORDERS.showToast(`Bulk Delete Error: ${msg}`, 'error');
                    }
                }
            })
            .catch(err => {
                this.deleteInFlight = false;
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                    submitBtn.innerHTML = '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg> <span>Permanently Delete Selected</span>';
                }
                console.error('Bulk delete error:', err);
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                    submitBtn.innerHTML = '<span>Permanently Delete Selected</span>';
                }
                if (window.DT_ORDERS) {
                    window.DT_ORDERS.showToast(`Network error while performing bulk delete: ${err.message}`, 'error');
                }
            });
        }
    };
})();

