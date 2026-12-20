/**
 * bulk-actions.js — Real Database Bulk Product Batch Actions
 * DT Brand's & Jai Hanuman Tex
 */
(function() {
    'use strict';

    window.executeBulkAction = function(action) {
        const checked = document.querySelectorAll('.dt-prod-row-check:checked');
        if (checked.length === 0) {
            if (typeof window.showToast === 'function') {
                window.showToast('Please select at least one product.', 'warning');
            } else {
                console.warn('Please select at least one product.');
            }
            return;
        }

        const ids = Array.from(checked).map(cb => parseInt(cb.value || cb.dataset.id)).filter(id => !isNaN(id) && id > 0);
        if (ids.length === 0) {
            if (typeof window.showToast === 'function') {
                window.showToast('No valid product IDs selected.', 'warning');
            } else {
                console.warn('No valid product IDs selected.');
            }
            return;
        }

        const doExecute = function() {
            let payload = { action: 'bulk_delete', ids: ids };

            if (action === 'Activate') {
                payload = { action: 'bulk_update_status', ids: ids, status: 'in_stock' };
            } else if (action === 'Deactivate') {
                payload = { action: 'bulk_update_status', ids: ids, status: 'draft' };
            } else if (action === 'Delete') {
                payload = { action: 'bulk_delete', ids: ids };
            }

            window.dtAdminFetch('/api/products.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
        .then(async response => {
            const data = await response.json().catch(() => null);
            if (!response.ok || !data || data.success !== true) {
                throw new Error(data?.message || 'The bulk action was not confirmed.');
            }
            return data;
        })
        .then(res => {
            if (Number.isInteger(res.affected_count) && res.affected_count === ids.length) {
                if (typeof window.showToast === 'function') {
                    window.showToast(`Successfully executed "${action}" on ${res.affected_count} products!`);
                }

                if (action === 'Delete') {
                    ids.forEach(id => {
                        const row = document.querySelector(`tr[data-product-id="${id}"]`) || document.querySelector(`.dt-prod-row-check[value="${id}"]`)?.closest('tr');
                        if (row) {
                            row.style.transition = 'all 0.3s ease';
                            row.style.opacity = '0';
                            row.style.transform = 'scale(0.95)';
                            setTimeout(() => row.remove(), 300);
                        }
                    });
                } else if (action === 'Activate' || action === 'Deactivate') {
                    location.reload();
                }

                document.querySelectorAll('.dt-prod-row-check').forEach(cb => cb.checked = false);
                const master = document.getElementById('dtSelectAllHeader');
                if (master) master.checked = false;
                const bulkStrip = document.getElementById('dtBulkActionStrip');
                if (bulkStrip) bulkStrip.classList.remove('open');
            } else if (Number.isInteger(res.affected_count) && res.affected_count > 0) {
                if (typeof window.showToast === 'function') {
                    window.showToast(`Updated ${res.affected_count} of ${ids.length} products. Refreshing to reconcile the list.`, 'error');
                }
                setTimeout(() => window.location.reload(), 800);
            } else {
                if (typeof window.showToast === 'function') {
                    window.showToast('Action failed: ' + ((res && res.message) || 'The server did not confirm the selected products.'), 'error');
                } else {
                    console.error('Action failed: ' + ((res && res.message) || 'The server did not confirm the selected products.'));
                }
            }
        })
        .catch(err => {
            if (typeof window.showToast === 'function') {
                window.showToast(`Action failed: ${(err && err.message) || 'The server could not be reached.'}`, 'error');
            } else {
                console.error(`Action failed: ${(err && err.message) || 'The server could not be reached.'}`);
            }
        });
        };

        if (window.DTProducts && typeof window.DTProducts.confirmModal === 'function') {
            window.DTProducts.confirmModal(
                `Bulk ${action}`,
                `Are you sure you want to perform "${action}" on ${ids.length} selected products?`,
                doExecute,
                action === 'Delete' ? 'Delete Permanently' : 'Confirm',
                action === 'Delete'
            );
        } else {
            doExecute();
        }
    };

    window.exportCurrentTable = function(_filename) {
        const rows = document.querySelectorAll('#dtProductTableBody tr');
        if (rows.length === 0) {
            if (typeof window.showToast === 'function') {
                window.showToast('No data to export.', 'warning');
            } else {
                console.warn('No data to export.');
            }
            return;
        }
        const ids = Array.from(rows)
            .filter(row => row.style.display !== 'none')
            .map(row => Number(row.dataset.productId || 0))
            .filter(id => Number.isInteger(id) && id > 0);
        if (!ids.length) {
            if (typeof window.showToast === 'function') window.showToast('No visible products to export.', 'warning');
            return;
        }
        fetch('/api/products/export.php?scope=selected&ids=' + encodeURIComponent(ids.join(',')), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'text/csv, application/json' }
        }).then(function(response) {
            var contentType = (response.headers.get('Content-Type') || '').toLowerCase();
            if (!response.ok || contentType.indexOf('text/csv') === -1) {
                return response.json().catch(function() { return {}; }).then(function(data) {
                    throw new Error(data.message || data.error || 'The selected product export could not be generated.');
                });
            }
            return response.blob().then(function(blob) {
                var disposition = response.headers.get('Content-Disposition') || '';
                var match = disposition.match(/filename="?([^";]+)"?/i);
                var link = document.createElement('a');
                var objectUrl = URL.createObjectURL(blob);
                link.href = objectUrl;
                link.download = match ? match[1] : 'dtbrand-selected-products.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(function() { URL.revokeObjectURL(objectUrl); }, 1000);
                if (typeof window.showToast === 'function') window.showToast('Selected product CSV downloaded.');
            });
        }).catch(function(error) {
            if (typeof window.showToast === 'function') window.showToast(error.message || 'The selected product export could not be generated.');
        });
    };
})();

