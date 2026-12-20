/**
 * order-status.js — Status Transitions, Workflow Validation & Update Modal
 * DT Brand's & Jai Hanuman Tex
 */

(function() {
    'use strict';

    // Use the admin fetch wrapper with CSRF token
    const dtAdminFetch = window.dtAdminFetch || fetch;
    const orderReference = order => String(order && (order.order_number || order.id) || '');

    window.DT_ORDER_STATUS = {
        deleteInFlight: false,
        openStatusModal: function(orderId, currentStatus) {
            const modal = document.getElementById('updateStatusModal');
            if (!modal) return;
            if (modal.dataset.saving === '1') return;

            orderId = orderId || '';
            currentStatus = currentStatus || 'pending';

            const targetId = String(orderId);
            const currentOrder = window.currentOrder && orderReference(window.currentOrder) === targetId
                ? window.currentOrder : null;
            const orders = (window.DT_ORDERS && Array.isArray(window.DT_ORDERS.orders)) ? window.DT_ORDERS.orders : [];
            const order = currentOrder || orders.find(o => orderReference(o) === targetId) || {
                id: orderId,
                status: currentStatus,
                shipping: '',
                tracking: ''
            };

            const orderIdEl = document.getElementById('modalOrderIdText');
            if (orderIdEl) orderIdEl.textContent = orderReference(order);

            const st = order.status || currentStatus;
            const badgeEl = document.getElementById('modalCurrentStatusBadge');
            const badgeTextEl = document.getElementById('modalCurrentStatusBadgeText');
            if (badgeEl) {
                badgeEl.className = `dt-status-badge ${st}`;
            }
            if (badgeTextEl) {
                badgeTextEl.textContent = st.replace(/_/g, ' ').toUpperCase();
            } else if (badgeEl) {
                const dotEl = document.createElement('span');
                dotEl.className = 'dt-status-dot';
                const labelEl = document.createElement('span');
                labelEl.textContent = st.replace(/_/g, ' ').toUpperCase();
                badgeEl.replaceChildren(dotEl, labelEl);
            }

            const newStatusEl = document.getElementById('modalNewStatus');
            if (newStatusEl) newStatusEl.value = st;

            const carrierEl = document.getElementById('modalCarrierSelect');
            const savedCarrier = String(order.shipping || order.carrier || '').trim();
            const hasSavedCarrier = !['', '—', '-', 'not assigned', 'not recorded', 'n/a', 'standard logistics'].includes(savedCarrier.toLowerCase());
            if (carrierEl) carrierEl.value = hasSavedCarrier ? savedCarrier : '';

            const trackingEl = document.getElementById('modalTrackingInput');
            const savedTracking = String(order.tracking || order.tracking_id || '').trim();
            const hasSavedTracking = !['', '—', '-', 'not assigned', 'not recorded', 'n/a'].includes(savedTracking.toLowerCase());
            if (trackingEl) trackingEl.value = hasSavedTracking ? savedTracking : '';

            const reasonEl = document.getElementById('modalStatusReason');
            if (reasonEl) reasonEl.value = '';

            const submitButton = modal.querySelector('button[onclick*="confirmStatusUpdate"]');
            if (submitButton) submitButton.disabled = false;

            modal.style.display = 'flex';
        },

        closeStatusModal: function() {
            const modal = document.getElementById('updateStatusModal');
            if (modal?.dataset.saving === '1') return;
            if (modal) modal.style.display = 'none';
        },

        selectPreset: function(status, reason = '') {
            const newStatusEl = document.getElementById('modalNewStatus');
            if (newStatusEl) newStatusEl.value = status;

            const reasonEl = document.getElementById('modalStatusReason');
            if (reasonEl) reasonEl.value = reason;

            if (window.DT_ORDERS) {
                window.DT_ORDERS.showToast(`Selected preset: ${status.replace(/_/g, ' ').toUpperCase()}`);
            }
        },

        confirmStatusUpdate: async function() {
            const modal = document.getElementById('updateStatusModal');
            const submitButton = modal?.querySelector('button[onclick*="confirmStatusUpdate"]');
            if (!modal || modal.dataset.saving === '1' || submitButton?.disabled) return;
            const orderId = document.getElementById('modalOrderIdText')?.textContent?.trim() || '';
            const newStatus = document.getElementById('modalNewStatus')?.value || '';
            const carrier = document.getElementById('modalCarrierSelect')?.value?.trim() || '';
            const tracking = document.getElementById('modalTrackingInput')?.value?.trim() || '';
            const reason = document.getElementById('modalStatusReason')?.value?.trim() || '';
            const invalidValues = ['', '—', '-', 'not assigned', 'not recorded', 'n/a', 'standard logistics'];
            const validCarrier = !invalidValues.includes(carrier.toLowerCase());
            const validTracking = !invalidValues.includes(tracking.toLowerCase());
            if (!orderId || !newStatus) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Choose a saved order and a fulfillment status.', 'warning');
                return;
            }
            if (['shipped', 'dispatched', 'out_for_delivery'].includes(newStatus) && (!validCarrier || !validTracking)) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Select the actual carrier and enter its issued AWB / tracking number.', 'warning');
                return;
            }

            const buttonLabel = submitButton?.querySelector('span');
            modal.dataset.saving = '1';
            if (submitButton) submitButton.disabled = true;
            if (buttonLabel) buttonLabel.textContent = 'Saving…';
            try {
                const response = await dtAdminFetch('/api/orders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'update_status',
                        order_id: orderId,
                        status: newStatus,
                        tracking_number: tracking,
                        courier_name: carrier,
                        reason
                    })
                });
                const result = await response.json();
                if (!result || !result.success) {
                    delete modal.dataset.saving;
                    if (submitButton) submitButton.disabled = false;
                    if (buttonLabel) buttonLabel.textContent = 'Confirm & Sync Status';
                    if (window.DT_ORDERS) window.DT_ORDERS.showToast(result?.message || 'Order status was not changed.');
                    return;
                }

                const badges = Array.from(document.querySelectorAll('.dt-status-badge')).filter(badge =>
                    badge.id === 'viewPageStatusBadge'
                    || badge.id === `statusBadge_${orderId}`
                    || String(badge.dataset.orderId || '') === orderId
                );
                badges.forEach(badge => {
                    badge.className = `dt-status-badge ${newStatus}`;
                    const label = badge.querySelector('span:last-child');
                    if (label) label.textContent = newStatus.replace(/_/g, ' ');
                });

                const targetOrder = window.currentOrder && orderReference(window.currentOrder) === orderId
                    ? window.currentOrder
                    : ((window.DT_ORDERS?.orders || []).find(order => orderReference(order) === orderId));
                if (targetOrder) {
                    targetOrder.status = newStatus;
                    targetOrder.shipping = carrier || targetOrder.shipping || '';
                    targetOrder.carrier = carrier || targetOrder.carrier || '';
                    targetOrder.tracking = tracking || targetOrder.tracking || targetOrder.tracking_id || '';
                    targetOrder.tracking_id = targetOrder.tracking;
                }

                delete modal.dataset.saving;
                this.closeStatusModal();
                if (window.DT_ORDERS) window.DT_ORDERS.showToast(`Order ${orderId} fulfillment status saved. Payment status was not changed.`);
                // Timeline, counters and filters reload from the confirmed server snapshot.
                window.setTimeout(() => window.location.reload(), 600);
            } catch (error) {
                delete modal.dataset.saving;
                if (submitButton) submitButton.disabled = false;
                if (buttonLabel) buttonLabel.textContent = 'Confirm & Sync Status';
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Network error: order status was not changed.');
            }
        },

        openCancelModal: function(orderId) {
            const modal = document.getElementById('cancelOrderModal');
            if (modal) {
                if (modal.dataset.saving === '1') return;
                document.getElementById('cancelModalOrderIdText').textContent = orderId || '';
                const submitButton = modal.querySelector('button[onclick*="confirmCancelOrder"]');
                if (submitButton) submitButton.disabled = false;
                modal.style.display = 'flex';
            }
        },

        closeCancelModal: function() {
            const modal = document.getElementById('cancelOrderModal');
            if (modal?.dataset.saving === '1') return;
            if (modal) modal.style.display = 'none';
        },

        confirmCancelOrder: async function() {
            const modal = document.getElementById('cancelOrderModal');
            const submitButton = modal?.querySelector('button[onclick*="confirmCancelOrder"]');
            if (!modal || modal.dataset.saving === '1' || submitButton?.disabled) return;
            const orderId = document.getElementById('cancelModalOrderIdText')?.textContent?.trim() || '';
            const reason = document.getElementById('cancelReasonSelect')?.value || 'Customer Request';
            if (!orderId) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Choose a saved order before cancelling.', 'warning');
                return;
            }
            const buttonLabel = submitButton?.querySelector('span');
            modal.dataset.saving = '1';
            if (submitButton) submitButton.disabled = true;
            if (buttonLabel) buttonLabel.textContent = 'Saving…';
            try {
                const response = await dtAdminFetch('/api/orders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'update_status',
                        order_id: orderId,
                        status: 'cancelled',
                        reason
                    })
                });
                const result = await response.json();
                if (!result || !result.success) {
                    delete modal.dataset.saving;
                    if (submitButton) submitButton.disabled = false;
                    if (buttonLabel) buttonLabel.textContent = 'Confirm Cancellation';
                    if (window.DT_ORDERS) window.DT_ORDERS.showToast(result?.message || 'Order cancellation was not saved.');
                    return;
                }
                const badges = Array.from(document.querySelectorAll('.dt-status-badge')).filter(badge =>
                    badge.id === 'viewPageStatusBadge'
                    || badge.id === `statusBadge_${orderId}`
                    || String(badge.dataset.orderId || '') === orderId
                );
                badges.forEach(badge => {
                    badge.className = 'dt-status-badge cancelled';
                    const label = badge.querySelector('span:last-child');
                    if (label) label.textContent = 'Cancelled';
                });
                const targetOrder = window.currentOrder && String(window.currentOrder.id ?? '') === orderId
                    ? window.currentOrder
                    : ((window.DT_ORDERS?.orders || []).find(order => String(order.id ?? order.order_number ?? '') === orderId));
                if (targetOrder) targetOrder.status = 'cancelled';
                delete modal.dataset.saving;
                this.closeCancelModal();
                if (window.DT_ORDERS) window.DT_ORDERS.showToast(`Order ${orderId} cancellation saved.`);
                window.setTimeout(() => window.location.reload(), 600);
            } catch (error) {
                delete modal.dataset.saving;
                if (submitButton) submitButton.disabled = false;
                if (buttonLabel) buttonLabel.textContent = 'Confirm Cancellation';
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Network error: order cancellation was not saved.');
            }
        },

        openDeleteModal: function(orderId) {
            const modal = document.getElementById('deleteOrderModal');
            if (modal && !this.deleteInFlight) {
                orderId = (orderId || '').trim();
                const idTextEl = document.getElementById('deleteModalOrderIdText');
                if (idTextEl) idTextEl.textContent = orderId;
                const warnEl = document.getElementById('deleteModalOrderIdWarning');
                if (warnEl) warnEl.textContent = orderId;
                modal.style.display = 'flex';
            }
        },

        closeDeleteModal: function() {
            const modal = document.getElementById('deleteOrderModal');
            if (modal && !this.deleteInFlight) modal.style.display = 'none';
        },

        confirmDeleteOrder: function() {
            if (this.deleteInFlight) return;
            const orderId = document.getElementById('deleteModalOrderIdText')?.textContent?.trim();
            if (!orderId) return;

            this.deleteInFlight = true;
            const modal = document.getElementById('deleteOrderModal');
            const submitBtn = modal?.querySelector('.dt-btn[onclick*="confirmDeleteOrder"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.6';
                submitBtn.innerHTML = '<span class="dt-spin" style="display:inline-block; width:12px; height:12px; border:2px solid #FFF; border-top-color:transparent; border-radius:50%; animation:dtSpin 0.6s linear infinite;"></span> <span>Deleting...</span>';
            }

            const payload = {
                action: 'delete',
                order_id: orderId
            };

            dtAdminFetch('/api/orders.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(r => r.json())
            .then(res => {
                this.deleteInFlight = false;
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                    submitBtn.innerHTML = '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg> <span>Permanently Delete</span>';
                }

                if (res && res.success) {
                    // 1. Immediately animate and remove the row from DOM
                    const row = Array.from(document.querySelectorAll('tr.dt-order-row'))
                        .find(candidate => candidate.getAttribute('data-id') === String(orderId));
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

                    // 2. Synchronize all counters and status flow pills in real time
                    if (window.DT_ORDERS && typeof window.DT_ORDERS.syncCountersAfterDeletion === 'function') {
                        window.DT_ORDERS.syncCountersAfterDeletion([orderId]);
                    }

                    // 3. Close modal & display luxury feedback toast
                    this.closeDeleteModal();
                    if (window.DT_ORDERS) {
                        window.DT_ORDERS.showToast(`Order ${orderId} permanently deleted.`);
                    }
                } else {
                    const msg = (res && res.message) ? res.message : 'Failed to delete order.';
                    if (window.DT_ORDERS) {
                        window.DT_ORDERS.showToast(`Deletion Error: ${msg}`, 'error');
                    }
                }
            })
            .catch(err => {
                this.deleteInFlight = false;
                console.error('Delete order error:', err);
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                    submitBtn.innerHTML = '<span>Permanently Delete</span>';
                }
                if (window.DT_ORDERS) {
                    window.DT_ORDERS.showToast(`Network error while deleting order: ${err.message}`, 'error');
                }
            });
        }
    };
})();

