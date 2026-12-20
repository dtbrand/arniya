/**
 * refunds.js — Refund Calculation Drawer, Search, Filter & Voucher Actions
 * DT Brand's & Jai Hanuman Tex
 */

(function() {
    'use strict';

    const paymentMethodAliases = {
        upi: ['direct_upi', 'upi'],
        razorpay: ['razorpay'],
        cashfree: ['cashfree', 'cashfree_pg'],
        bank_transfer: ['bank_transfer', 'banktransfer', 'imps', 'rtgs'],
        wallet: ['wallet'],
        credit: ['credit', 'b2b_credit', 'credit_ledger', 'ledger'],
        cod: ['cod', 'cash_on_delivery'],
        whatsapp: ['whatsapp', 'whatsapp_order'],
        not_recorded: ['not_recorded']
    };

    const normalizePaymentMethod = value => {
        const normalized = String(value ?? '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        return normalized || 'not_recorded';
    };

    let currentStatusFilter = 'all';
    let currentMethodFilter = 'all';
    let currentSearchQuery = '';

    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, ch => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[ch]);

    function getLiveRefundRecord(refundId) {
        const row = Array.from(document.querySelectorAll('#refundTableBody tr[data-refund-id]'))
            .find(candidate => candidate.dataset.refundId === String(refundId));
        if (!row) return null;
        const amount = Number(row.dataset.amount || 0);
        const refundLedgerAmount = Number(row.dataset.refundLedgerAmount || 0);
        const settled = row.dataset.refundRecorded === 'true';
        return {
            refundId: row.dataset.refundId,
            orderId: row.dataset.orderId || '—',
            customer: row.dataset.customer || 'Customer',
            contact: row.dataset.contact || 'Not recorded',
            location: row.dataset.location || '—',
            paymentMethod: row.dataset.methodLabel || row.dataset.method || 'Not recorded',
            originalAmount: amount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
            refundAmount: settled ? refundLedgerAmount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'Not recorded',
            remainingBalance: 'Not available in order record',
            status: row.dataset.status || 'pending',
            paymentStatus: row.dataset.paymentStatus || 'Not recorded',
            statusText: row.dataset.ledgerAvailable !== 'true' ? 'Refund ledger unavailable; settlement status is unknown' : (settled ? 'Refund ledger recorded' : (row.dataset.refundRequired === 'true' ? 'Refund follow-up required' : 'Partial refund status recorded')),
            date: row.dataset.refundDate || 'Not recorded',
            utr: row.dataset.refundReference || 'Not recorded',
            reason: row.dataset.refundReason || 'No refund note recorded.',
            authorizedBy: 'Not available in order record',
            settled
        };
    }

    window.DT_REFUNDS = {
        viewRefundDetails: function(refundId) {
            const data = getLiveRefundRecord(refundId);
            const modal = document.getElementById('viewRefundModal');
            const titleEl = document.getElementById('viewRefundIdText');
            const bodyEl = document.getElementById('viewRefundModalBody');
            const whatsappBtn = document.getElementById('viewRefundWhatsAppBtn');
            const downloadBtn = document.getElementById('viewRefundDownloadBtn');

            if (!data) {
                this.showRefundToast('Saved refund/order record was not found. No sample record was substituted.', 'warning');
                return;
            }

            if (titleEl) titleEl.textContent = data.refundId;

            if (bodyEl) {
                const badgeClass = data.settled ? 'delivered' : 'pending';
                bodyEl.innerHTML = `
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:8px; padding:12px;">
                            <div style="font-size:10.5px; font-weight:800; color:#8A681F; text-transform:uppercase; margin-bottom:6px;">Beneficiary Customer</div>
                            <div style="font-size:13px; font-weight:800; color:#181512;">${escapeHtml(data.customer)}</div>
                            <div style="font-size:11.5px; color:#475569; margin-top:2px;">Phone: <strong>${escapeHtml(data.contact)}</strong></div>
                            <div style="font-size:11px; color:#64748B; margin-top:1px;">${escapeHtml(data.location)}</div>
                        </div>

                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:8px; padding:12px;">
                            <div style="font-size:10.5px; font-weight:800; color:#8A681F; text-transform:uppercase; margin-bottom:6px;">Refund Ledger &amp; Evidence</div>
                            <div style="display:flex; align-items:center; justify-content:space-between;">
                                <span style="font-size:11.5px; color:#64748B;">Status:</span>
                                <span class="dt-status-badge ${badgeClass}"><span class="dt-status-dot"></span><span>${escapeHtml(data.statusText)}</span></span>
                            </div>
                            <div style="font-size:11.5px; color:#475569; margin-top:4px;">Original payment method: <strong>${escapeHtml(data.paymentMethod)}</strong></div>
                            <div style="font-size:11px; color:#64748B; margin-top:1px;">UTR / Ref: <strong style="color:#181512;">${escapeHtml(data.utr)}</strong></div>
                        </div>
                    </div>

                    <div style="background:#FFFFFF; border:1.5px solid #E2DFD7; border-radius:8px; padding:14px;">
                        <div style="font-size:11px; font-weight:800; color:#181512; text-transform:uppercase; border-bottom:1px solid #E2DFD7; padding-bottom:6px; margin-bottom:10px; display:flex; justify-content:space-between;">
                            <span>Saved Order Amount</span>
                            <span>Order Ref: <a href="/admin/orders/view.php?id=${encodeURIComponent(data.orderId)}" style="color:#8A681F; font-weight:800; text-decoration:underline;">${escapeHtml(data.orderId)}</a></span>
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px; font-size:12px;">
                            <div style="display:flex; justify-content:space-between; color:#475569;">
                                <span>Order total:</span>
                                <strong style="color:#181512;">₹${escapeHtml(data.originalAmount)}</strong>
                            </div>
                            <div style="display:flex; justify-content:space-between; border-top:1px dashed #E2DFD7; padding-top:6px; margin-top:2px; font-weight:800; font-size:13.5px; color:#DC2626;">
                                <span>Refund amount:</span>
                                <span>${escapeHtml(data.refundAmount === 'Not recorded' ? data.refundAmount : '₹' + data.refundAmount)}</span>
                            </div>
                            <div style="display:flex; justify-content:space-between; font-size:11.5px; color:#15803D; font-weight:700; margin-top:2px;">
                                <span>Remaining balance:</span>
                                <span>${escapeHtml(data.remainingBalance)}</span>
                            </div>
                        </div>
                    </div>

                    <div style="background:#FAF5E8; border:1px solid #D4AF37; border-radius:8px; padding:10px 14px; font-size:11.5px;">
                        <div style="color:#8A681F; font-weight:800; margin-bottom:2px;">Order / Refund Notes:</div>
                        <div style="color:#181512;">${escapeHtml(data.reason)}</div>
                        <div style="font-size:10.5px; color:#64748B; margin-top:4px;">Order date: ${escapeHtml(data.date)} • Refund authorizer: <strong>${escapeHtml(data.authorizedBy)}</strong></div>
                    </div>
                `;
            }

            if (whatsappBtn) {
                whatsappBtn.disabled = !data.settled;
                whatsappBtn.title = data.settled ? 'Share saved refunded status' : 'Refund is not recorded as settled';
                whatsappBtn.onclick = function() {
                    if (data.settled) window.DT_REFUNDS.shareWhatsApp(data.refundId, data.refundAmount.replace(/,/g, ''), data.customer);
                };
            }

            if (downloadBtn) {
                downloadBtn.disabled = !data.settled;
                downloadBtn.title = data.settled ? 'Print statement for saved refunded status' : 'Refund is not recorded as settled';
                downloadBtn.onclick = function() {
                    if (data.settled) window.DT_REFUNDS.downloadCreditNotePDF(data.refundId, data.orderId, data.refundAmount.replace(/,/g, ''), data.customer);
                };
            }

            if (modal) modal.style.display = 'flex';
        },

        closeViewRefundModal: function() {
            const modal = document.getElementById('viewRefundModal');
            if (modal) modal.style.display = 'none';
        },

        openRefundDrawer: function(orderId, maxAmount) {
            const drawer = document.getElementById('refundDrawer');
            if (!drawer) return;

            const orderIdEl = document.getElementById('refundOrderIdText');
            if (orderIdEl) orderIdEl.textContent = orderId || '';

            const maxDisplay = document.getElementById('refundMaxAmountDisplay');
            if (maxDisplay) maxDisplay.textContent = '₹' + Number(maxAmount || 0).toLocaleString('en-IN');

            const amountInput = document.getElementById('refundAmountInput');
            if (amountInput) amountInput.value = maxAmount || 0;

            drawer.style.display = 'flex';
        },

        closeRefundDrawer: function() {
            const drawer = document.getElementById('refundDrawer');
            if (drawer) drawer.style.display = 'none';
        },

        showRefundToast: function(msg) {
            if (window.DT_ORDERS && typeof window.DT_ORDERS.showToast === 'function') {
                window.DT_ORDERS.showToast(msg);
                return;
            }
            var el = document.getElementById('dtAdminGlobalToast');
            if (!el) {
                el = document.createElement('div');
                el.id = 'dtAdminGlobalToast';
                el.style.cssText = 'position:fixed; top:24px; right:24px; z-index:9999999; padding:12px 20px; border-radius:8px; font-weight:700; font-size:13px; font-family:"Plus Jakarta Sans", sans-serif; background:#181512; color:#FAF5E8; border:1px solid #D4AF37; box-shadow:0 8px 24px rgba(0,0,0,0.35); transition:all 0.3s ease; display:flex; align-items:center; gap:8px;';
                document.body.appendChild(el);
            }
            el.textContent = msg;
            el.style.opacity = '1';
            el.style.display = 'flex';
            setTimeout(function() {
                el.style.opacity = '0';
                setTimeout(function() { if (el) el.style.display = 'none'; }, 300);
            }, 3200);
        },

        confirmRefund: function() {
            this.showRefundToast('No refund was issued. A verified gateway refund integration and server-side ledger action are not configured.', 'warning');
        },

        handleSearch: function(query) {
            currentSearchQuery = (query || '').toLowerCase().trim();
            this.applyFilters();
        },

        filterByStatus: function(status, btnElement) {
            currentStatusFilter = status || 'all';

            // Update tab pills active state
            document.querySelectorAll('.dt-refund-subnav-pill').forEach(btn => btn.classList.remove('active'));
            if (btnElement) btnElement.classList.add('active');

            this.applyFilters();
        },

        filterByMethod: function(method) {
            const allowedMethods = ['all', ...Object.keys(paymentMethodAliases)];
            currentMethodFilter = typeof method === 'string' && allowedMethods.includes(method) ? method : 'all';
            this.applyFilters();
        },

        applyFilters: function() {
            const rows = document.querySelectorAll('#refundTableBody tr');
            rows.forEach(row => {
                const rowStatus = row.getAttribute('data-status') || '';
                const followupGroup = row.getAttribute('data-followup-group') || '';
                const rowMethod = normalizePaymentMethod(row.getAttribute('data-method'));
                const rowText = row.textContent.toLowerCase();

                const matchesStatus = (currentStatusFilter === 'all') || (rowStatus === currentStatusFilter)
                    || (currentStatusFilter === 'processing' && followupGroup === 'gateway');
                const matchesMethod = currentMethodFilter === 'all'
                    || paymentMethodAliases[currentMethodFilter].includes(rowMethod);
                const matchesSearch = (!currentSearchQuery) || (rowText.includes(currentSearchQuery));

                if (matchesStatus && matchesMethod && matchesSearch) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        },

        approveClaim: function(_refundId, _amount, _customer) {
            this.showRefundToast('Refund status was not changed. Verify and record the payout through an authorized server-side refund workflow.', 'warning');
        },

        shareWhatsApp: function(refundId, _amount, _customer) {
            const record = getLiveRefundRecord(refundId);
            if (!record || !record.settled) {
                this.showRefundToast('WhatsApp settlement advice requires a matching refund ledger record.', 'warning');
                return;
            }
            const text = encodeURIComponent(`DT BRAND'S & JAI HANUMAN TEX — REFUND LEDGER UPDATE\n\nDear ${record.customer},\nOur payment transaction ledger records refund transaction(s) totaling ₹${Number(record.refundAmount.replace(/,/g, '')).toLocaleString('en-IN')} against order ${record.orderId}. Please check with your payment provider; if this amount has not reached you, contact support.\n\nRefund reference: ${record.utr}`);
            window.open(`https://api.whatsapp.com/send?text=${text}`, '_blank');
        },

        downloadCreditNotePDF: function(refundId, orderId, amount, customer) {
            const record = getLiveRefundRecord(refundId);
            if (!record || !record.settled) {
                this.showRefundToast('A refund statement requires a matching refund ledger record.', 'warning');
                return;
            }
            const safeOrderId = escapeHtml(orderId);
            const safeCustomer = escapeHtml(customer);
            const safeAmount = Number(amount).toLocaleString('en-IN');
            const issueDate = new Date().toLocaleDateString('en-IN');
            let iframe = document.getElementById('dt-direct-pdf-iframe');
            if (!iframe) {
                iframe = document.createElement('iframe');
                iframe.id = 'dt-direct-pdf-iframe';
                iframe.style.position = 'fixed';
                iframe.style.right = '0';
                iframe.style.bottom = '0';
                iframe.style.width = '0';
                iframe.style.height = '0';
                iframe.style.border = 'none';
                document.body.appendChild(iframe);
            }

            const doc = iframe.contentWindow.document;
            doc.open();
            doc.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset="utf-8">
                    <title>Refund Status - ${safeOrderId}</title>
                    <style>
                        @page { size: A4; margin: 15mm; }
                        body { font-family: 'Plus Jakarta Sans', Arial, sans-serif; color: #181512; margin: 0; padding: 20px; font-size: 13px; }
                        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #8A681F; padding-bottom: 12px; margin-bottom: 16px; }
                        .logo-text { font-size: 18px; font-weight: 800; color: #181512; }
                        .badge { background: #FAF5E8; border: 1px solid #D4AF37; color: #8A681F; font-weight: 800; padding: 4px 8px; border-radius: 4px; display: inline-block; font-size: 11px; }
                        .box { background: #FAF8F4; border: 1px solid #E2DFD7; padding: 12px; border-radius: 6px; margin-bottom: 14px; }
                        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
                        th, td { border: 1px solid #E2DFD7; padding: 8px 10px; text-align: left; }
                        th { background: #FAF5E8; color: #8A681F; font-weight: 800; }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <div>
                            <div class="logo-text">DT BRAND'S & JAI HANUMAN TEX</div>
                            <div style="font-size:11px; color:#64748B; margin-top:3px;">DT Brand's &amp; Jai Hanuman Tex</div>
                        </div>
                        <div style="text-align:right;">
                            <span class="badge">RECORDED REFUND LEDGER STATEMENT</span>
                            <div style="font-weight:800; margin-top:4px;">Order reference: ${safeOrderId}</div>
                            <div style="font-size:11px; color:#64748B;">Printed: ${issueDate}</div>
                        </div>
                    </div>
                    <div class="box">
                        <strong>Beneficiary:</strong> ${safeCustomer}<br>
                        <strong>Referenced Order:</strong> ${safeOrderId}<br>
                        <strong>Recorded Order Payment Status:</strong> ${escapeHtml(record.paymentStatus)}<br>
                        <strong>Refund reference:</strong> ${escapeHtml(record.utr)}
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th>Recorded Refund Transactions</th>
                                <th>Reason</th>
                                <th style="text-align:right;">Credit Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Refund transaction(s) recorded for order ${safeOrderId}</td>
                                <td>Amount is the sum of refunded payment transaction rows. Contact the payment provider if funds have not arrived.</td>
                                <td style="text-align:right; font-weight:800; color:#15803D;">₹${safeAmount}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div style="margin-top:20px; text-align:right; font-weight:800; font-size:15px; color:#15803D;">
                        Refund transaction total recorded in the payment ledger: ₹${safeAmount}
                    </div>
                    <div style="margin-top:40px; font-size:11px; color:#64748B; border-top:1px solid #E2DFD7; padding-top:8px;">
                        This is a status statement, not a tax credit note or proof of bank settlement. Verify the payment ledger and gateway reference.
                    </div>
                </body>
                </html>
            `);
            doc.close();

            setTimeout(() => {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }, 300);
        },

        toggleColumnMenu: function(event) {
            if (event) event.stopPropagation();
            const menu = document.getElementById('refundColumnVisibilityMenu');
            if (!menu) return;
            const isVisible = menu.style.display === 'block';
            menu.style.display = isVisible ? 'none' : 'block';
        },

        toggleColumn: function(colClass, isChecked) {
            const cells = document.querySelectorAll('.' + colClass);
            cells.forEach(c => c.style.display = isChecked ? '' : 'none');
            
            try {
                const hiddenCols = JSON.parse(localStorage.getItem('dt_hidden_refund_cols') || '{}');
                hiddenCols[colClass] = !isChecked;
                localStorage.setItem('dt_hidden_refund_cols', JSON.stringify(hiddenCols));
            } catch {
                // Ignore storage access error
            }

            if (window.DT_ORDERS) {
                const cleanName = colClass.replace('col-ref-', '').toUpperCase();
                window.DT_ORDERS.showToast(isChecked ? cleanName + ' column visible' : cleanName + ' column hidden');
            }
        },

        resetAllColumns: function() {
            try {
                localStorage.removeItem('dt_hidden_refund_cols');
            } catch {
                // Ignore storage access error
            }

            const checkboxes = document.querySelectorAll('#refundColumnVisibilityMenu input[type="checkbox"]');
            checkboxes.forEach(cb => {
                cb.checked = true;
                const colClass = cb.dataset.col;
                if (colClass) {
                    const cells = document.querySelectorAll('.' + colClass);
                    cells.forEach(c => c.style.display = '');
                }
            });

            if (window.DT_ORDERS) window.DT_ORDERS.showToast('All refund columns restored to default view');
        },

        initColumnPreferences: function() {
            try {
                const hiddenCols = JSON.parse(localStorage.getItem('dt_hidden_refund_cols') || '{}');
                Object.keys(hiddenCols).forEach(colClass => {
                    const isHidden = hiddenCols[colClass];
                    if (isHidden) {
                        const cells = document.querySelectorAll('.' + colClass);
                        cells.forEach(c => c.style.display = 'none');
                        const cb = document.querySelector(`#refundColumnVisibilityMenu input[data-col="${colClass}"]`);
                        if (cb) cb.checked = false;
                    }
                });
            } catch {
                // Ignore storage access error
            }
        }
    };

    // Close column dropdown menu when clicking outside
    document.addEventListener('click', function(e) {
        const menu = document.getElementById('refundColumnVisibilityMenu');
        const wrap = document.querySelector('.dt-col-dropdown-wrap');
        if (menu && wrap && !wrap.contains(e.target)) {
            menu.style.display = 'none';
        }
    });

    // Auto-init on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => window.DT_REFUNDS.initColumnPreferences());
    } else {
        window.DT_REFUNDS.initColumnPreferences();
    }
})();


