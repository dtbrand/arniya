/**
 * returns.js — Return Authorization, Inspection, Video Evidence & Approval
 * DT Brand's & Jai Hanuman Tex
 */

(function() {
    'use strict';

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[ch]);
    }

    function getLiveReturnRecord(returnId) {
        const row = Array.from(document.querySelectorAll('#rmaTableBody tr[data-id]'))
            .find(candidate => candidate.dataset.id === String(returnId));
        if (!row) return null;
        const recordedAmount = Number(row.dataset.amount || 0);
        return {
            id: row.dataset.id,
            orderId: row.dataset.orderId || 'Not recorded',
            customer: row.dataset.customer || 'Customer',
            contact: row.dataset.contact || '',
            typeLabel: row.dataset.typeLabel || 'Return request',
            product: row.dataset.product || 'Item details not recorded',
            amount: Number.isFinite(recordedAmount) && recordedAmount > 0
                ? recordedAmount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                : 'Not recorded',
            reason: row.dataset.reason || 'Not recorded',
            note: row.dataset.note || 'No notes recorded',
            status: row.dataset.status || 'pending',
            statusLabel: row.dataset.statusLabel || 'Status not recorded',
            carrier: row.dataset.carrier || 'Not assigned',
            awb: row.dataset.awb || 'Not assigned',
            date: row.dataset.date || 'Not recorded',
            rawStatus: row.dataset.rawStatus || 'requested'
        };
    }

    let activeRmaId = null;
    let currentSearchQuery = '';
    let currentTypeFilter = 'all';

    function applyReturnFilters() {
        const rows = document.querySelectorAll('#rmaTableBody tr');
        rows.forEach(row => {
            const rowType = row.dataset.type || '';
            const rowText = (row.textContent || '').toLowerCase();
            const matchesType = currentTypeFilter === 'all' || rowType === currentTypeFilter;
            const matchesSearch = !currentSearchQuery || rowText.includes(currentSearchQuery);
            row.style.display = matchesType && matchesSearch ? '' : 'none';
        });
    }

    window.DT_RETURNS = {
        viewRmaDetails: function(returnId) {
            activeRmaId = String(returnId);
            const data = getLiveReturnRecord(returnId);
            if (!data) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Saved return record was not found.', 'warning');
                return;
            }
            const title = document.getElementById('viewRmaIdText');
            const modalBody = document.getElementById('viewRmaModalBody');
            if (title) title.textContent = `${data.id} • ${data.typeLabel}`;
            let progressHtml = '';
            if (data.rawStatus === 'approved') {
                progressHtml = `<section style="border:1px solid #D4AF37;border-radius:8px;padding:14px;background:#FFFEFA;display:grid;gap:10px;">
                    <strong>Record reverse pickup details</strong>
                    <p role="note" style="margin:0;color:#64748B;font-size:.82rem;">Enter courier and AWB details for a pickup arranged outside this portal. Saving here does not book or notify the courier.</p>
                    <label>Courier partner<input id="rmaCourierInput" maxlength="50" value="${escapeHtml(data.carrier === 'Not assigned' ? '' : data.carrier)}" style="display:block;width:100%;min-height:40px;margin-top:4px;padding:8px;border:1px solid #CBD5E1;border-radius:6px;"></label>
                    <label>Reverse AWB / tracking number<input id="rmaAwbInput" maxlength="50" value="${escapeHtml(data.awb === 'Not assigned' ? '' : data.awb)}" style="display:block;width:100%;min-height:40px;margin-top:4px;padding:8px;border:1px solid #CBD5E1;border-radius:6px;"></label>
                    <button id="rmaProgressAction" type="button" class="dt-btn dt-btn-gold">Save pickup details</button>
                </section>`;
            } else if (data.rawStatus === 'pickup_scheduled') {
                progressHtml = `<section style="border:1px solid #D4AF37;border-radius:8px;padding:14px;background:#FFFEFA;display:grid;gap:10px;"><strong>Pickup details recorded</strong><p role="note" style="margin:0;color:#64748B;font-size:.82rem;">Carrier booking and live tracking are handled outside this portal.</p><button id="rmaProgressAction" type="button" class="dt-btn dt-btn-pale">Record depot receipt</button></section>`;
            } else if (data.rawStatus === 'received') {
                progressHtml = `<section style="border:1px solid #D4AF37;border-radius:8px;padding:14px;background:#FFFEFA;display:grid;gap:10px;">
                    <strong>Depot inspection</strong><label>Inspection result / notes<textarea id="rmaInspectionNotes" minlength="5" maxlength="2000" rows="3" style="display:block;width:100%;margin-top:4px;padding:8px;border:1px solid #CBD5E1;border-radius:6px;resize:vertical;"></textarea></label>
                    <button id="rmaProgressAction" type="button" class="dt-btn dt-btn-gold">Save inspection result</button>
                </section>`;
            }
            if (modalBody) {
                modalBody.innerHTML = `
                    <section style="background:#FAF8F4;border:1px solid #E2DFD7;border-radius:8px;padding:14px;display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                        <div><strong>Customer</strong><div>${escapeHtml(data.customer)}</div><small>${escapeHtml(data.contact || 'Contact not recorded')}</small></div>
                        <div><strong>Order</strong><div><a href="/admin/orders/view.php?id=${encodeURIComponent(data.orderId)}">${escapeHtml(data.orderId)}</a></div><small>${escapeHtml(data.date)}</small></div>
                        <div><strong>Return type / status</strong><div>${escapeHtml(data.typeLabel)} • ${escapeHtml(data.statusLabel)}</div></div>
                        <div><strong>Recorded refund amount</strong><div>${data.amount === 'Not recorded' ? data.amount : '₹' + escapeHtml(data.amount)}</div></div>
                    </section>
                    <section style="background:#FAF5E8;border:1px solid #D4AF37;border-radius:8px;padding:14px;">
                        <strong>Claim details</strong><div>${escapeHtml(data.product)}</div><div style="margin-top:5px">${escapeHtml(data.reason)}</div><p>${escapeHtml(data.note)}</p>
                    </section>
                    <section style="background:#FFFFFF;border:1px solid #E2DFD7;border-radius:8px;padding:14px;">
                        <strong>Saved reverse shipment reference</strong><div>Courier partner: ${escapeHtml(data.carrier)}</div><div>AWB: ${escapeHtml(data.awb)}</div><small style="color:#64748B;">This portal stores the reference; it does not book or track the pickup.</small>
                    </section>
                    <p role="status" style="color:#92400E;background:#FFFBEB;border:1px solid #FDE68A;border-radius:6px;padding:10px;">No photo or video evidence is stored on this return record. Inspection status does not issue a refund or replacement.</p>
                    ${progressHtml}`;
            }
            const canApprove = data.rawStatus === 'requested';
            const canReject = ['requested', 'inspected'].includes(data.rawStatus);
            const approveBtn = document.getElementById('modalApproveBtn');
            const rejectBtn = document.getElementById('modalRejectBtn');
            const whatsappBtn = document.getElementById('modalWhatsAppBtn');
            if (approveBtn) { approveBtn.disabled = !canApprove; approveBtn.onclick = () => this.approveReturn(returnId); }
            if (rejectBtn) { rejectBtn.disabled = !canReject; rejectBtn.onclick = () => this.openRejectModal(returnId); }
            if (whatsappBtn) whatsappBtn.onclick = () => this.shareWhatsApp(returnId);
            const progressBtn = document.getElementById('rmaProgressAction');
            if (progressBtn) progressBtn.onclick = () => {
                if (data.rawStatus === 'approved') this.saveDecision('schedule_pickup', returnId);
                else if (data.rawStatus === 'pickup_scheduled') this.saveDecision('mark_received', returnId);
                else if (data.rawStatus === 'received') this.saveDecision('mark_inspected', returnId, '', document.getElementById('rmaInspectionNotes')?.value || '');
            };
            const modal = document.getElementById('viewRmaModal');
            if (modal) modal.style.display = 'flex';
        },

        closeRmaModal: function() {
            document.getElementById('viewRmaModal').style.display = 'none';
        },

        openRejectModal: function(returnId) {
            activeRmaId = returnId;
            document.getElementById('rejectRmaIdText').textContent = returnId;
            document.getElementById('rejectRmaModal').style.display = 'flex';
        },

        closeRejectModal: function() {
            document.getElementById('rejectRmaModal').style.display = 'none';
        },

        async saveDecision(action, returnId, reason = '', remarks = '') {
            const row = Array.from(document.querySelectorAll('#rmaTableBody tr[data-id]'))
                .find(candidate => candidate.dataset.id === String(returnId));
            const allowedSource = {
                approve: ['requested'], reject: ['requested', 'inspected'], schedule_pickup: ['approved'],
                mark_received: ['pickup_scheduled'], mark_inspected: ['received']
            }[action];
            if (!row || !allowedSource || !allowedSource.includes(row.dataset.rawStatus)) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('This return case is no longer at the required stage. Refresh and review its current status.', 'warning');
                return false;
            }
            const payload = { action, return_id: String(returnId), reason, remarks };
            if (action === 'schedule_pickup') {
                payload.courier_partner = document.getElementById('rmaCourierInput')?.value?.trim() || '';
                payload.awb_number = document.getElementById('rmaAwbInput')?.value?.trim() || '';
                if (!payload.courier_partner || !payload.awb_number) {
                    if (window.DT_ORDERS) window.DT_ORDERS.showToast('Enter the courier partner and reverse AWB number.', 'warning');
                    return false;
                }
            }
            if (action === 'mark_inspected' && remarks.trim().length < 5) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Add at least five characters describing the inspection result.', 'warning');
                return false;
            }
            try {
                const fetcher = window.dtAdminFetch || fetch;
                const response = await fetcher('/api/returns.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Return action could not be saved.');
                window.location.reload();
                return true;
            } catch (error) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast(error.message || 'Could not save return status.', 'danger');
                return false;
            }
        },

        async confirmReject(e) {
            if (e) e.preventDefault();
            const reason = document.getElementById('rejectReasonSelect')?.value || '';
            const remarks = document.getElementById('rejectRemarksText')?.value || '';
            if (!reason || remarks.trim().length < 5) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Select a reason and add an explanation of at least five characters.', 'warning');
                return;
            }
            const saved = await this.saveDecision('reject', activeRmaId, reason, remarks);
            if (!saved) return;
            this.closeRejectModal();
            this.closeRmaModal();
        },

        async approveReturn(returnId) {
            const saved = await this.saveDecision('approve', returnId);
            if (saved) this.closeRmaModal();
        },

        shareWhatsApp: function(returnId, customNote) {
            const data = getLiveReturnRecord(returnId);
            if (!data || !data.contact) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('A customer phone number is not saved for this return; no message was sent.', 'warning');
                return;
            }
            const msgText = customNote || `Namaste ${data.customer},

Regarding return request *${data.id}* for order *${data.orderId}*. Current saved status: *${data.statusLabel}*.

Please contact us if you need help.

DT Brand's & Jai Hanuman Tex`;
            const cleanPhone = data.contact.replace(/[^0-9]/g, '');
            if (cleanPhone.length < 10) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Saved customer phone number is invalid; no message was sent.', 'warning');
                return;
            }
            const targetUrl = `https://api.whatsapp.com/send?phone=${cleanPhone}&text=${encodeURIComponent(msgText)}`;
            window.open(targetUrl, '_blank', 'noopener');
        },

        handleSearch: function(query) {
            currentSearchQuery = typeof query === 'string' ? query.trim().toLowerCase() : '';
            applyReturnFilters();
        },

        filterByType: function(type) {
            const allowedTypes = ['all', 'refund', 'replacement', 'store_credit'];
            currentTypeFilter = typeof type === 'string' && allowedTypes.includes(type) ? type : 'all';
            applyReturnFilters();
        },

        toggleColumnMenu: function(event) {
            if (event) event.stopPropagation();
            const menu = document.getElementById('rmaColumnVisibilityMenu');
            if (!menu) return;
            const isVisible = menu.style.display === 'block';
            menu.style.display = isVisible ? 'none' : 'block';
        },

        toggleColumn: function(colClass, isChecked) {
            const cells = document.querySelectorAll('.' + colClass);
            cells.forEach(c => c.style.display = isChecked ? '' : 'none');
            
            try {
                const hiddenCols = JSON.parse(localStorage.getItem('dt_hidden_rma_cols') || '{}');
                hiddenCols[colClass] = !isChecked;
                localStorage.setItem('dt_hidden_rma_cols', JSON.stringify(hiddenCols));
            } catch {
                // Ignore storage error
            }

            if (window.DT_ORDERS) {
                const cleanName = colClass.replace('col-rma-', '').toUpperCase();
                window.DT_ORDERS.showToast(isChecked ? cleanName + ' column visible' : cleanName + ' column hidden');
            }
        },

        resetAllColumns: function() {
            try {
                localStorage.removeItem('dt_hidden_rma_cols');
            } catch {
                // Ignore storage error
            }

            const checkboxes = document.querySelectorAll('#rmaColumnVisibilityMenu input[type="checkbox"]');
            checkboxes.forEach(cb => {
                cb.checked = true;
                const colClass = cb.dataset.col;
                if (colClass) {
                    const cells = document.querySelectorAll('.' + colClass);
                    cells.forEach(c => c.style.display = '');
                }
            });

            if (window.DT_ORDERS) window.DT_ORDERS.showToast('All RMA columns restored to default view');
        },

        initColumnPreferences: function() {
            try {
                const hiddenCols = JSON.parse(localStorage.getItem('dt_hidden_rma_cols') || '{}');
                Object.keys(hiddenCols).forEach(colClass => {
                    const isHidden = hiddenCols[colClass];
                    if (isHidden) {
                        const cells = document.querySelectorAll('.' + colClass);
                        cells.forEach(c => c.style.display = 'none');
                        const cb = document.querySelector(`#rmaColumnVisibilityMenu input[data-col="${colClass}"]`);
                        if (cb) cb.checked = false;
                    }
                });
            } catch {
                // Ignore storage error
            }
        }
    };

    // Close dropdown on click outside
    document.addEventListener('click', function(e) {
        const menu = document.getElementById('rmaColumnVisibilityMenu');
        const wrap = document.querySelector('.dt-col-dropdown-wrap');
        if (menu && wrap && !wrap.contains(e.target)) {
            menu.style.display = 'none';
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => window.DT_RETURNS.initColumnPreferences());
    } else {
        window.DT_RETURNS.initColumnPreferences();
    }
})();

