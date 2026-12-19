/**
 * customer-view.js — 360° Customer Profile Tab Controller & Quick Tools
 * DT Brand's & Jai Hanuman Tex — Luxury Master Design System
 */

(function () {
    'use strict';

    function toast(message, kind) {
        if (typeof window.showToast === 'function') { window.showToast(message, kind); }
        else { console.warn(message); }
    }

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function formatINR(value) {
        var amount = Number(value);
        return Number.isFinite(amount)
            ? new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount)
            : '0.00';
    }

    function creditReceiptStorageKey(customerId) {
        return 'dtCustomerCreditReceiptPending:' + String(customerId);
    }

    function readPendingCreditReceipt(customerId) {
        try {
            var raw = window.localStorage.getItem(creditReceiptStorageKey(customerId));
            var pending = raw ? JSON.parse(raw) : null;
            return pending && typeof pending.id === 'string' && typeof pending.payload === 'string' ? pending : null;
        } catch {
            return null;
        }
    }

    function clearPendingCreditReceipt(customerId, receiptId) {
        try {
            var key = creditReceiptStorageKey(customerId);
            var current = readPendingCreditReceipt(customerId);
            if (!receiptId || (current && current.id === receiptId)) window.localStorage.removeItem(key);
        } catch {
            // Keep the retry key intact when browser storage is temporarily unavailable.
        }
    }

    function newCreditReceiptId() {
        if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') return '';
        var bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        var hex = Array.from(bytes, function (byte) { return byte.toString(16).padStart(2, '0'); }).join('');
        return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    function setCreditReceiptMessage(message, isError) {
        var target = document.getElementById('dtCreditReceiptMessage');
        if (!target) return;
        target.textContent = String(message || '');
        target.style.color = isError ? '#B91C1C' : '#15803D';
    }

    function loadCreditReceiptHistory(customerId) {
        var history = document.getElementById('dtCreditReceiptHistory');
        if (!history) return Promise.resolve(null);
        history.textContent = 'Loading saved receipt history…';
        var params = new URLSearchParams({ action: 'credit_receipts', id: String(customerId) });
        return window.dtAdminFetch('/api/customers.php?' + params.toString(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().catch(function () { return null; }).then(function (data) {
                if (!response.ok || !data || data.success !== true || !Array.isArray(data.receipts)) {
                    history.textContent = data && data.message ? data.message : 'Receipt history could not be confirmed.';
                    return null;
                }

                history.replaceChildren();
                var heading = document.createElement('strong');
                heading.textContent = 'Recent saved receipts';
                heading.style.cssText = 'display:block; margin-bottom:6px; color:#181512;';
                history.appendChild(heading);
                if (data.receipts.length === 0) {
                    var empty = document.createElement('span');
                    empty.textContent = 'No receipt records are saved for this customer.';
                    history.appendChild(empty);
                    return data;
                }

                data.receipts.slice(0, 20).forEach(function (receipt) {
                    var card = document.createElement('div');
                    card.style.cssText = 'border:1px solid #EAE5D9; border-radius:7px; background:#FFFEFC; padding:7px 8px; margin-top:5px;';
                    var top = document.createElement('div');
                    top.style.cssText = 'display:flex; justify-content:space-between; gap:8px; font-weight:800; color:#181512;';
                    var amount = document.createElement('span');
                    amount.textContent = '₹' + formatINR(receipt.amount);
                    var method = document.createElement('span');
                    method.textContent = String(receipt.payment_method || '').replace(/_/g, ' ');
                    top.append(amount, method);
                    card.appendChild(top);

                    var balance = document.createElement('div');
                    balance.style.cssText = 'margin-top:3px; color:#645D54;';
                    balance.textContent = 'Balance: ₹' + formatINR(receipt.balance_before) + ' → ₹' + formatINR(receipt.balance_after)
                        + (receipt.created_at ? ' · ' + String(receipt.created_at) : '');
                    card.appendChild(balance);

                    if (receipt.reference) {
                        var reference = document.createElement('div');
                        reference.style.cssText = 'margin-top:3px; color:#645D54; overflow-wrap:anywhere;';
                        reference.textContent = 'Reference: ' + String(receipt.reference);
                        card.appendChild(reference);
                    }
                    if (receipt.note) {
                        var note = document.createElement('div');
                        note.style.cssText = 'margin-top:3px; color:#645D54; overflow-wrap:anywhere;';
                        note.textContent = 'Note: ' + String(receipt.note);
                        card.appendChild(note);
                    }
                    history.appendChild(card);
                });
                if (data.receipts.length > 20) {
                    var more = document.createElement('div');
                    more.textContent = 'Showing 20 of ' + data.receipts.length + ' saved receipts.';
                    more.style.cssText = 'margin-top:5px; color:#78716C;';
                    history.appendChild(more);
                }
                return data;
            });
        }).catch(function () {
            history.textContent = 'Receipt history could not be confirmed. Check the connection and retry.';
            return null;
        });
    }

    function balanceAdjustmentStorageKey(customerId) {
        return 'dtCustomerBalanceAdjustmentPending:' + String(customerId);
    }

    function balanceAdjustmentPayloadFingerprint(payload) {
        var first = 2166136261;
        var second = 2246822519;
        for (var index = 0; index < payload.length; index += 1) {
            var code = payload.charCodeAt(index);
            first = Math.imul(first ^ code, 16777619);
            second = Math.imul(second ^ (code + index), 3266489917);
        }
        return (first >>> 0).toString(16).padStart(8, '0') + (second >>> 0).toString(16).padStart(8, '0');
    }

    function readPendingBalanceAdjustment(customerId) {
        try {
            var raw = window.localStorage.getItem(balanceAdjustmentStorageKey(customerId));
            var pending = raw ? JSON.parse(raw) : null;
            return pending && typeof pending.id === 'string' && typeof pending.payload === 'string' ? pending : null;
        } catch {
            return null;
        }
    }

    function clearPendingBalanceAdjustment(customerId, adjustmentId) {
        try {
            var key = balanceAdjustmentStorageKey(customerId);
            var current = readPendingBalanceAdjustment(customerId);
            if (!adjustmentId || (current && current.id === adjustmentId)) window.localStorage.removeItem(key);
        } catch {
            // Keep the retry key when browser storage is unavailable.
        }
    }

    function newBalanceAdjustmentId() {
        if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') return '';
        var bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        var hex = Array.from(bytes, function (byte) { return byte.toString(16).padStart(2, '0'); }).join('');
        return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    function setBalanceAdjustmentMessage(message, isError) {
        var target = document.getElementById('dtBalanceAdjustmentMessage');
        if (!target) return;
        target.textContent = String(message || '');
        target.style.color = isError ? '#B91C1C' : '#15803D';
    }

    function loadBalanceAdjustmentHistory(customerId, adjustmentId) {
        var history = document.getElementById('dtBalanceAdjustmentHistory');
        if (!history) return Promise.resolve(null);
        if (!adjustmentId) history.textContent = 'Loading saved adjustments…';
        var query = { action: 'balance_adjustments', id: String(customerId) };
        if (adjustmentId) query.adjustment_id = adjustmentId;
        var params = new URLSearchParams(query);
        return window.dtAdminFetch('/api/customers.php?' + params.toString(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().catch(function () { return null; }).then(function (data) {
                if (!response.ok || !data || data.success !== true || !Array.isArray(data.adjustments)) {
                    history.textContent = data && data.message ? data.message : 'Balance adjustment history could not be confirmed.';
                    return null;
                }

                if (adjustmentId) return data;
                history.replaceChildren();
                var heading = document.createElement('strong');
                heading.textContent = 'Recent saved adjustments';
                heading.style.cssText = 'display:block; margin-bottom:6px; color:#181512;';
                history.appendChild(heading);
                if (data.adjustments.length === 0) {
                    var empty = document.createElement('span');
                    empty.textContent = 'No balance adjustment records are saved for this customer.';
                    history.appendChild(empty);
                    return data;
                }

                data.adjustments.slice(0, 20).forEach(function (adjustment) {
                    var card = document.createElement('div');
                    card.style.cssText = 'border:1px solid #EAE5D9; border-radius:7px; background:#FFFEFC; padding:7px 8px; margin-top:5px;';
                    var top = document.createElement('div');
                    top.style.cssText = 'display:flex; justify-content:space-between; gap:8px; font-weight:800; color:#181512;';
                    var amount = document.createElement('span');
                    var numericAmount = Number(adjustment.adjustment_amount || 0);
                    amount.textContent = 'Adjustment: ₹' + (numericAmount > 0 ? '+' : '') + formatINR(numericAmount);
                    var date = document.createElement('span');
                    date.textContent = String(adjustment.created_at || '');
                    top.append(amount, date);
                    card.appendChild(top);

                    var balance = document.createElement('div');
                    balance.style.cssText = 'margin-top:3px; color:#645D54;';
                    balance.textContent = 'Balance: ₹' + formatINR(adjustment.balance_before) + ' → ₹' + formatINR(adjustment.balance_after);
                    card.appendChild(balance);
                    var reason = document.createElement('div');
                    reason.style.cssText = 'margin-top:3px; color:#645D54; overflow-wrap:anywhere;';
                    reason.textContent = 'Reason: ' + String(adjustment.reason || '');
                    card.appendChild(reason);
                    if (adjustment.reference) {
                        var reference = document.createElement('div');
                        reference.style.cssText = 'margin-top:3px; color:#645D54; overflow-wrap:anywhere;';
                        reference.textContent = 'Reference: ' + String(adjustment.reference);
                        card.appendChild(reference);
                    }
                    history.appendChild(card);
                });
                if (data.adjustments.length > 20) {
                    var more = document.createElement('div');
                    more.textContent = 'Showing 20 of ' + data.adjustments.length + ' saved adjustments.';
                    more.style.cssText = 'margin-top:5px; color:#78716C;';
                    history.appendChild(more);
                }
                return data;
            });
        }).catch(function () {
            history.textContent = 'Balance adjustment history could not be confirmed. Check the connection and retry.';
            return null;
        });
    }

    function recordCustomerBalanceAdjustment(event) {
        if (event) event.preventDefault();
        var form = event && event.target;
        if (!form || form.id !== 'dtBalanceAdjustmentForm') return;
        var customerId = parseInt(form.getAttribute('data-customer-id') || '0', 10) || 0;
        var amount = String(document.getElementById('dtBalanceAdjustmentAmount')?.value || '').trim();
        var reason = String(document.getElementById('dtBalanceAdjustmentReason')?.value || '').trim();
        var reference = String(document.getElementById('dtBalanceAdjustmentReference')?.value || '').trim();
        var amountInput = document.getElementById('dtBalanceAdjustmentAmount');
        var reasonInput = document.getElementById('dtBalanceAdjustmentReason');
        // Persist a local comparison fingerprint, not the customer's accounting
        // reason/reference text. The server remains authoritative for idempotency.
        var payloadKey = balanceAdjustmentPayloadFingerprint(JSON.stringify({
            adjustment_amount: amount,
            adjustment_reason: reason,
            adjustment_reference: reference
        }));
        if (!customerId || !/^-?\d{1,10}(?:\.\d{1,2})?$/.test(amount) || Number(amount) === 0 || reason.length < 10) {
            setBalanceAdjustmentMessage('Enter a non-zero signed amount and a reason of at least 10 characters.', true);
            return;
        }
        if (!amountInput || !reasonInput || !amountInput.reportValidity() || !reasonInput.reportValidity()) return;

        var pending = readPendingBalanceAdjustment(customerId);
        if (pending && pending.payload !== payloadKey) {
            if (!pending.allowChanged) {
                setBalanceAdjustmentMessage('An earlier adjustment attempt is awaiting confirmation. Check its saved status before changing details.', true);
                var pendingCheck = document.getElementById('dtBalanceAdjustmentCheckPending');
                if (pendingCheck) pendingCheck.hidden = false;
                return;
            }
            pending.payload = payloadKey;
            pending.allowChanged = false;
            try { window.localStorage.setItem(balanceAdjustmentStorageKey(customerId), JSON.stringify(pending)); } catch {
                setBalanceAdjustmentMessage('The browser could not save the adjustment retry key. No request was sent.', true);
                return;
            }
        }
        if (!pending) {
            var adjustmentId = newBalanceAdjustmentId();
            if (!adjustmentId) {
                setBalanceAdjustmentMessage('Secure adjustment IDs are unavailable in this browser. No request was sent.', true);
                return;
            }
            pending = { id: adjustmentId, payload: payloadKey, allowChanged: false };
            try { window.localStorage.setItem(balanceAdjustmentStorageKey(customerId), JSON.stringify(pending)); } catch {
                setBalanceAdjustmentMessage('The browser could not save a retry key. No request was sent.', true);
                return;
            }
        }

        var submit = form.querySelector('button[type="submit"]');
        var checkButton = document.getElementById('dtBalanceAdjustmentCheckPending');
        if (submit) submit.disabled = true;
        if (checkButton) checkButton.hidden = true;
        setBalanceAdjustmentMessage('Saving the adjustment, balance, and audit record…', false);
        var requestBody = new URLSearchParams({
            action: 'adjust_balance',
            id: String(customerId),
            adjustment_id: pending.id,
            adjustment_amount: amount,
            adjustment_reason: reason,
            adjustment_reference: reference
        });
        window.dtAdminFetch('/api/customers.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: requestBody.toString()
        }).then(function (response) {
            return response.json().catch(function () { return null; }).then(function (data) {
                if (!response.ok || !data || data.success !== true) {
                    setBalanceAdjustmentMessage(data && data.message ? data.message : 'The adjustment could not be confirmed. Check the saved attempt before retrying.', true);
                    if (checkButton) checkButton.hidden = false;
                    return;
                }
                clearPendingBalanceAdjustment(customerId, pending.id);
                setBalanceAdjustmentMessage(data.message || 'Adjustment saved.', false);
                if (data.outstanding_balance !== undefined) updateCustomerOutstandingBalance(data.outstanding_balance);
                form.reset();
                loadBalanceAdjustmentHistory(customerId);
            });
        }).catch(function () {
            setBalanceAdjustmentMessage('Connection lost before the adjustment result was confirmed. Check the saved attempt before creating another adjustment.', true);
            if (checkButton) checkButton.hidden = false;
        }).finally(function () {
            if (submit) submit.disabled = false;
        });
    }

    function checkPendingBalanceAdjustment() {
        var panel = document.getElementById('dtBalanceAdjustmentPanel');
        if (!panel) return;
        var customerId = parseInt(panel.dataset.customerId || '0', 10) || 0;
        var pending = readPendingBalanceAdjustment(customerId);
        var button = document.getElementById('dtBalanceAdjustmentCheckPending');
        if (!pending || !customerId || !button) return;
        button.disabled = true;
        setBalanceAdjustmentMessage('Checking the saved adjustment ledger…', false);
        loadBalanceAdjustmentHistory(customerId, pending.id).then(function (data) {
            if (!data || !Array.isArray(data.adjustments)) {
                setBalanceAdjustmentMessage('Adjustment history is unavailable. The retry key was kept.', true);
                return;
            }
            var saved = data.adjustments.find(function (adjustment) { return adjustment.adjustment_id === pending.id; });
            if (saved) {
                clearPendingBalanceAdjustment(customerId, pending.id);
                updateCustomerOutstandingBalance(saved.balance_after);
                setBalanceAdjustmentMessage('The pending adjustment is saved. The current balance has been refreshed.', false);
                loadBalanceAdjustmentHistory(customerId);
                return;
            }
            pending.allowChanged = true;
            try { window.localStorage.setItem(balanceAdjustmentStorageKey(customerId), JSON.stringify(pending)); } catch {
                setBalanceAdjustmentMessage('The browser could not save the retry state. Check the history again before retrying.', true);
                return;
            }
            setBalanceAdjustmentMessage('No saved row matches yet. Retry the same adjustment; the server will prevent a duplicate if a delayed save completes.', false);
            button.hidden = true;
        }).finally(function () {
            button.disabled = false;
        });
    }

    function updateCustomerOutstandingBalance(balance) {
        var formatted = formatINR(balance);
        var profileValue = document.getElementById('dtCustOutstandingValue');
        var summaryValue = document.getElementById('dtCustSummaryOutstandingValue');
        if (profileValue) profileValue.textContent = formatted;
        if (summaryValue) summaryValue.textContent = formatted;
        var panel = document.getElementById('dtCreditReceiptPanel');
        var form = document.getElementById('dtCreditReceiptForm');
        var amountInput = document.getElementById('dtCreditReceiptAmount');
        if (panel) panel.dataset.outstanding = Number(balance).toFixed(2);
        if (amountInput) amountInput.max = Number(balance).toFixed(2);
        var noOutstanding = document.getElementById('dtCreditReceiptNoOutstanding');
        if (Number(balance) <= 0) {
            if (form) form.hidden = true;
            if (noOutstanding) noOutstanding.hidden = false;
        } else {
            if (form) form.hidden = false;
            if (noOutstanding) noOutstanding.hidden = true;
        }
    }

    function recordCustomerCreditReceipt(event) {
        if (event) event.preventDefault();
        var form = event && event.target;
        if (!form || form.id !== 'dtCreditReceiptForm') return;
        var customerId = parseInt(form.getAttribute('data-customer-id') || '0', 10) || 0;
        var amount = String(document.getElementById('dtCreditReceiptAmount')?.value || '').trim();
        var paymentMethod = String(document.getElementById('dtCreditReceiptMethod')?.value || '').trim();
        var reference = String(document.getElementById('dtCreditReceiptReference')?.value || '').trim();
        var receiptNote = String(document.getElementById('dtCreditReceiptNote')?.value || '').trim();
        var payloadKey = JSON.stringify({ amount: amount, payment_method: paymentMethod, reference: reference, receipt_note: receiptNote });
        var amountInput = document.getElementById('dtCreditReceiptAmount');
        var outstanding = Number(document.getElementById('dtCreditReceiptPanel')?.dataset.outstanding || 0);

        if (!customerId || !/^\d{1,10}(?:\.\d{1,2})?$/.test(amount) || Number(amount) <= 0 || Number(amount) > outstanding) {
            setCreditReceiptMessage('Enter a positive receipt amount up to the current outstanding balance.', true);
            return;
        }
        if (!amountInput || !amountInput.reportValidity()) return;

        var pending = readPendingCreditReceipt(customerId);
        if (pending && pending.payload !== payloadKey) {
            if (!pending.allowChanged) {
                setCreditReceiptMessage('An earlier receipt attempt is still awaiting confirmation. Check its saved status before changing details.', true);
                var pendingCheckButton = document.getElementById('dtCreditReceiptCheckPending');
                if (pendingCheckButton) pendingCheckButton.hidden = false;
                return;
            }
            // Reuse the same id even after an ambiguous network result. The API
            // either records this exact retry once or returns an ID conflict if
            // the earlier payload already committed.
            pending.payload = payloadKey;
            pending.allowChanged = false;
            try { window.localStorage.setItem(creditReceiptStorageKey(customerId), JSON.stringify(pending)); } catch {
                setCreditReceiptMessage('The browser could not save this receipt retry. No new request was sent.', true);
                return;
            }
        }
        if (!pending) {
            var receiptId = newCreditReceiptId();
            if (!receiptId) {
                setCreditReceiptMessage('Secure receipt IDs are not available in this browser. No receipt was sent.', true);
                return;
            }
            pending = { id: receiptId, payload: payloadKey, allowChanged: false };
            try {
                window.localStorage.setItem(creditReceiptStorageKey(customerId), JSON.stringify(pending));
            } catch {
                setCreditReceiptMessage('The browser could not save a retry key. No receipt was sent.', true);
                return;
            }
        }

        var submit = form.querySelector('button[type="submit"]');
        var checkButton = document.getElementById('dtCreditReceiptCheckPending');
        if (submit) submit.disabled = true;
        if (checkButton) checkButton.hidden = true;
        setCreditReceiptMessage('Saving the receipt and balance change…', false);

        var requestBody = new URLSearchParams({
            action: 'record_credit_receipt',
            id: String(customerId),
            receipt_id: pending.id,
            amount: amount,
            payment_method: paymentMethod,
            reference: reference,
            receipt_note: receiptNote
        });
        window.dtAdminFetch('/api/customers.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: requestBody.toString()
        }).then(function (response) {
            return response.json().catch(function () { return null; }).then(function (data) {
                if (!response.ok || !data || data.success !== true) {
                    setCreditReceiptMessage(data && data.message ? data.message : 'The receipt could not be confirmed. Retry the same details or check the saved attempt.', true);
                    if (checkButton) checkButton.hidden = false;
                    return;
                }
                clearPendingCreditReceipt(customerId, pending.id);
                setCreditReceiptMessage(data.message || 'Receipt saved.', false);
                if (data.outstanding_balance !== undefined) updateCustomerOutstandingBalance(data.outstanding_balance);
                form.reset();
                loadCreditReceiptHistory(customerId);
            });
        }).catch(function () {
            setCreditReceiptMessage('Connection lost before the receipt result was confirmed. Retry the same details or check the saved attempt before creating another receipt.', true);
            if (checkButton) checkButton.hidden = false;
        }).finally(function () {
            if (submit) submit.disabled = false;
        });
    }

    function checkPendingCreditReceipt() {
        var panel = document.getElementById('dtCreditReceiptPanel');
        if (!panel) return;
        var customerId = parseInt(panel.dataset.customerId || '0', 10) || 0;
        var pending = readPendingCreditReceipt(customerId);
        var button = document.getElementById('dtCreditReceiptCheckPending');
        if (!pending || !customerId || !button) return;
        button.disabled = true;
        setCreditReceiptMessage('Checking the saved receipt ledger…', false);
        loadCreditReceiptHistory(customerId).then(function (data) {
            if (!data || !Array.isArray(data.receipts)) {
                setCreditReceiptMessage('Receipt history is unavailable. The pending retry key was kept.', true);
                return;
            }
            var saved = data.receipts.find(function (receipt) { return receipt.receipt_id === pending.id; });
            if (saved) {
                clearPendingCreditReceipt(customerId, pending.id);
                setCreditReceiptMessage('The pending receipt is saved. Reloading the current balance.', false);
                window.setTimeout(function () { window.location.reload(); }, 500);
                return;
            }
            pending.allowChanged = true;
            try { window.localStorage.setItem(creditReceiptStorageKey(customerId), JSON.stringify(pending)); } catch {
                setCreditReceiptMessage('The browser could not save the retry confirmation state. Refresh the history before retrying.', true);
                return;
            }
            setCreditReceiptMessage('No saved row matches yet. Retry using the same receipt ID; if a delayed save completes, the server will prevent a duplicate. You may correct details and retry with this same ID.', false);
            button.hidden = true;
        }).finally(function () {
            button.disabled = false;
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var receiptPanel = document.getElementById('dtCreditReceiptPanel');
        if (receiptPanel) {
            var customerId = parseInt(receiptPanel.dataset.customerId || '0', 10) || 0;
            var form = document.getElementById('dtCreditReceiptForm');
            if (form) form.addEventListener('submit', recordCustomerCreditReceipt);
            var pending = readPendingCreditReceipt(customerId);
            var checkButton = document.getElementById('dtCreditReceiptCheckPending');
            if (pending && checkButton) checkButton.hidden = false;
            if (checkButton) checkButton.addEventListener('click', checkPendingCreditReceipt);
            loadCreditReceiptHistory(customerId);
        }

        var adjustmentPanel = document.getElementById('dtBalanceAdjustmentPanel');
        if (adjustmentPanel) {
            var adjustmentCustomerId = parseInt(adjustmentPanel.dataset.customerId || '0', 10) || 0;
            var adjustmentForm = document.getElementById('dtBalanceAdjustmentForm');
            if (adjustmentForm) adjustmentForm.addEventListener('submit', recordCustomerBalanceAdjustment);
            var pendingAdjustment = readPendingBalanceAdjustment(adjustmentCustomerId);
            var adjustmentCheckButton = document.getElementById('dtBalanceAdjustmentCheckPending');
            if (pendingAdjustment && adjustmentCheckButton) adjustmentCheckButton.hidden = false;
            if (adjustmentCheckButton) adjustmentCheckButton.addEventListener('click', checkPendingBalanceAdjustment);
            loadBalanceAdjustmentHistory(adjustmentCustomerId);
        }
    });

    window.switchCustomerTab = function (tabName, btnElement) {
        document.querySelectorAll('.dt-cust-tab-btn').forEach(b => b.classList.remove('active'));
        if (btnElement) btnElement.classList.add('active');

        document.querySelectorAll('.dt-cust-tab-pane').forEach(p => p.style.display = 'none');
        const activePane = document.getElementById('dtCustTabPane-' + tabName);
        if (activePane) {
            activePane.style.display = 'block';
        }
    };

    /* Saves the note to customer_notes via /api/customer_notes.php.
       This used to prepend a card to the DOM and toast "Internal Note Saved!"
       without contacting the server at all — there was no notes table and no
       endpoint, so every memo was lost on the next page load while the admin
       had been told it was stored. The card is only rendered after the server
       confirms the insert. */
    window.addCustomerQuickNote = function (e) {
        if (e) e.preventDefault();

        const form = e && e.target && e.target.closest ? e.target.closest('form') : null;
        const textarea = document.getElementById('dtCustNewNoteText');
        const importantChk = document.getElementById('dtCustNoteImportantChk');
        const isImportant = !!(importantChk && importantChk.checked);
        const noteText = textarea ? textarea.value.trim() : '';

        if (!noteText) {
            toast('Please enter a note description.', 'danger');
            return;
        }

        // The id comes from the form's data attribute, which view.php filled
        // from the resolved customer, with the query string as a fallback.
        let customerId = form ? parseInt(form.getAttribute('data-customer-id'), 10) : 0;
        if (!customerId) {
            const fromUrl = new URLSearchParams(window.location.search).get('id') || '';
            customerId = parseInt(String(fromUrl).replace(/[^0-9]/g, ''), 10) || 0;
        }
        if (!customerId) {
            toast('Cannot tell which customer this note belongs to.', 'danger');
            return;
        }

        const submitBtn = form ? form.querySelector('button[type="submit"]') : null;
        if (submitBtn) { submitBtn.disabled = true; }

        window.dtAdminFetch('/api/customer_notes.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({
                customer_id: customerId,
                note_text: noteText,
                is_important: isImportant ? 1 : 0
            })
        })
            .then(r => r.json().catch(() => ({ success: false, message: 'The server did not return a valid response.' })))
            .then(data => {
                if (!data || data.success !== true) {
                    toast('' + ((data && data.message) || 'The note could not be saved.'), 'danger');
                    return;
                }

                const stream = document.getElementById('dtCustNotesStream');
                if (stream) {
                    const emptyMsg = document.getElementById('dtCustNotesEmpty');
                    if (emptyMsg) emptyMsg.remove();

                    const saved = data.note || {};
                    const noteCard = document.createElement('div');
                    noteCard.className = 'dt-cust-note-card ' + (isImportant ? 'important' : '');
                    noteCard.innerHTML =
                        '<div class="dt-cust-note-head">' +
                            '<span>' + esc(saved.author_name || 'Admin') + ' • Just now</span>' +
                            (isImportant
                                ? '<span class="dt-status-pill suspended" style="font-size:0.6rem; padding:1px 5px; display:inline-flex; align-items:center; gap:4px;"><svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg><span>Important</span></span>'
                                : '<span style="font-size:0.65rem; color:#78716C;">General Note</span>') +
                        '</div>' +
                        // esc() matters here: the note text is typed by staff but
                        // rendered straight back into the admin's own page.
                        '<div class="dt-cust-note-body">' + esc(noteText).replace(/\n/g, '<br>') + '</div>';
                    stream.prepend(noteCard);
                }

                if (textarea) textarea.value = '';
                if (importantChk) importantChk.checked = false;
                toast('Note saved.');
            })
            .catch(() => toast('Could not reach the server, so the note was not saved.', 'danger'))
            .finally(() => { if (submitBtn) submitBtn.disabled = false; });
    };

    /* Opens a WhatsApp support draft for manual ownership guidance. Customers
       can request a one-time email reset from sign in when SMTP is configured. */
    window.sendCustomerResetLink = function (customerId, phone, name) {
        let digits = String(phone || '').replace(/\D+/g, '');
        if (digits.length === 10) { digits = '91' + digits; }
        if (!digits) {
            toast('This customer has no phone number on file.', 'danger');
            return;
        }
        const msg = 'Namaste ' + (name || 'ji') + ', this is DT Brand\'s & Jai Hanuman Tex. '
            + 'To reset your account password, please reply here and our team will help you set a new one.';
        window.open('https://wa.me/' + digits + '?text=' + encodeURIComponent(msg), '_blank');
        toast('WhatsApp opened — send the message to start the reset.');
    };

    /* Kept for older markup without claiming the request was sent. */
    window.triggerPasswordResetEmail = function () {
        toast('Ask the customer to request an email reset from sign in when secure email delivery is configured.', 'danger');
    };

    /* ── Customer Address Book Admin Controller ── */
    window.openAdminAddAddressModal = function (customerId) {
        var modal = document.getElementById('dtAdminAddressModal');
        if (!modal) return;
        var el = function (id) { return document.getElementById(id); };

        var title = el('dtAdminAddressModalTitle');
        if (title) {
            title.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.3"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg> <span>+ Add Customer Address</span>';
        }

        if (el('dtAdminAddrId')) el('dtAdminAddrId').value = '';
        if (el('dtAdminAddrCustId')) el('dtAdminAddrCustId').value = customerId || '';
        if (el('dtAdminAddrType')) el('dtAdminAddrType').value = 'shipping';
        if (el('dtAdminAddrRecipient')) el('dtAdminAddrRecipient').value = '';
        if (el('dtAdminAddrPhone')) el('dtAdminAddrPhone').value = '';
        if (el('dtAdminAddrGst')) el('dtAdminAddrGst').value = '';
        if (el('dtAdminAddrLine1')) el('dtAdminAddrLine1').value = '';
        if (el('dtAdminAddrLine2')) el('dtAdminAddrLine2').value = '';
        if (el('dtAdminAddrCity')) el('dtAdminAddrCity').value = '';
        if (el('dtAdminAddrState')) el('dtAdminAddrState').value = '';
        if (el('dtAdminAddrPin')) el('dtAdminAddrPin').value = '';
        if (el('dtAdminAddrDefault')) el('dtAdminAddrDefault').checked = false;

        modal.style.display = 'flex';
    };

    window.openAdminEditAddressModal = function (addr) {
        if (typeof addr === 'string') {
            try { addr = JSON.parse(addr); } catch { return; }
        } else if (addr && typeof addr.getAttribute === 'function') {
            try { addr = JSON.parse(addr.getAttribute('data-addr') || '{}'); } catch { return; }
        }
        var modal = document.getElementById('dtAdminAddressModal');
        if (!modal || !addr) return;
        var el = function (id) { return document.getElementById(id); };

        var title = el('dtAdminAddressModalTitle');
        if (title) {
            title.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.3"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg> <span>Edit Customer Address</span>';
        }

        if (el('dtAdminAddrId')) el('dtAdminAddrId').value = addr.id || '';
        if (el('dtAdminAddrCustId')) el('dtAdminAddrCustId').value = addr.customer_id || '';
        if (el('dtAdminAddrType')) el('dtAdminAddrType').value = addr.address_type || 'shipping';
        if (el('dtAdminAddrRecipient')) el('dtAdminAddrRecipient').value = addr.recipient_name || '';
        if (el('dtAdminAddrPhone')) el('dtAdminAddrPhone').value = addr.phone || '';
        if (el('dtAdminAddrGst')) el('dtAdminAddrGst').value = addr.gstin || '';
        if (el('dtAdminAddrLine1')) el('dtAdminAddrLine1').value = addr.address_line1 || '';
        if (el('dtAdminAddrLine2')) el('dtAdminAddrLine2').value = addr.address_line2 || '';
        if (el('dtAdminAddrCity')) el('dtAdminAddrCity').value = addr.city || '';
        if (el('dtAdminAddrState')) {
            var stateSelect = el('dtAdminAddrState');
            var savedState = String(addr.state || '').trim();
            var stateMatch = Array.prototype.find.call(stateSelect.options, function (option) {
                var aliases = String(option.getAttribute('data-aliases') || '').split('|').map(function (alias) { return alias.toUpperCase(); });
                return option.value.toLowerCase() === savedState.toLowerCase() || aliases.indexOf(savedState.toUpperCase()) !== -1;
            });
            if (stateMatch) {
                stateSelect.value = stateMatch.value;
            } else if (savedState) {
                var legacyOption = document.createElement('option');
                legacyOption.value = savedState;
                legacyOption.textContent = savedState + ' (saved value)';
                stateSelect.appendChild(legacyOption);
                stateSelect.value = savedState;
            } else {
                stateSelect.value = '';
            }
        }
        if (el('dtAdminAddrPin')) el('dtAdminAddrPin').value = addr.pincode || '';
        if (el('dtAdminAddrDefault')) el('dtAdminAddrDefault').checked = !!addr.is_default;

        modal.style.display = 'flex';
    };

    window.closeAdminAddressModal = function () {
        var modal = document.getElementById('dtAdminAddressModal');
        if (modal) modal.style.display = 'none';
    };

    window.handleAdminAddrTypeChange = function (type) {
        var defaultChk = document.getElementById('dtAdminAddrDefault');
        if (type === 'billing' && defaultChk) {
            defaultChk.checked = true;
        }
    };

    window.handleAdminSaveAddress = function (e) {
        if (e && typeof e.preventDefault === 'function') e.preventDefault();
        var el = function (id) { return document.getElementById(id); };

        var addrId = parseInt(el('dtAdminAddrId') ? el('dtAdminAddrId').value : '0', 10) || 0;
        var customerId = parseInt(el('dtAdminAddrCustId') ? el('dtAdminAddrCustId').value : '0', 10) || 0;
        var type = el('dtAdminAddrType') ? el('dtAdminAddrType').value : 'shipping';
        var recipient = el('dtAdminAddrRecipient') ? el('dtAdminAddrRecipient').value.trim() : '';
        var phone = el('dtAdminAddrPhone') ? el('dtAdminAddrPhone').value.trim() : '';
        var gstin = el('dtAdminAddrGst') ? el('dtAdminAddrGst').value.trim().toUpperCase() : '';
        var addr1 = el('dtAdminAddrLine1') ? el('dtAdminAddrLine1').value.trim() : '';
        var addr2 = el('dtAdminAddrLine2') ? el('dtAdminAddrLine2').value.trim() : '';
        var city = el('dtAdminAddrCity') ? el('dtAdminAddrCity').value.trim() : '';
        var state = el('dtAdminAddrState') ? el('dtAdminAddrState').value : 'Gujarat';
        var pin = el('dtAdminAddrPin') ? el('dtAdminAddrPin').value.trim() : '';
        var isDefault = el('dtAdminAddrDefault') && el('dtAdminAddrDefault').checked ? 1 : 0;

        if (!customerId) {
            toast('Invalid customer ID.', 'danger');
            return false;
        }
        if (!addr1 || !city || !state || !/^\d{6}$/.test(pin)) {
            toast('Enter address line 1, city, state, and a valid 6-digit PIN code.', 'danger');
            return false;
        }

        var saveBtn = document.getElementById('dtAdminAddrSaveBtn');
        var oldBtnHtml = saveBtn ? saveBtn.innerHTML : '';
        if (saveBtn) {
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.5" style="animation: dtSpin 1s linear infinite;"><circle cx="12" cy="12" r="10" stroke-opacity="0.25" stroke="currentColor"></circle><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor"></path></svg> <span>Saving...</span>';
        }

        window.dtAdminFetch('/api/customer_addresses.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({
                action: 'save',
                id: addrId,
                is_new: addrId <= 0 ? 1 : 0,
                customer_id: customerId,
                address_type: type,
                recipient_name: recipient,
                phone: phone,
                gstin: gstin,
                address_line1: addr1,
                address_line2: addr2,
                city: city,
                state: state,
                pincode: pin,
                is_default: isDefault
            })
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = oldBtnHtml;
                }
                if (!res || !res.success) {
                    toast(res && res.message ? res.message : 'Failed to save address.', 'danger');
                    return;
                }
                toast(res.message || 'Address saved successfully!', 'success');
                window.closeAdminAddressModal();
                setTimeout(function () { window.location.reload(); }, 600);
            })
            .catch(function () {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = oldBtnHtml;
                }
                toast('Server connection failed while saving address.', 'danger');
            });

        return false;
    };

    window.setCustomerDefaultShipping = function (addrId, customerId) {
        if (!addrId || !customerId) return;
        window.dtAdminFetch('/api/customer_addresses.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({
                action: 'set_default_shipping',
                id: addrId,
                customer_id: customerId
            })
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) {
                    toast(res && res.message ? res.message : 'Could not set default shipping.', 'danger');
                    return;
                }
                toast('Default shipping address updated successfully!', 'success');
                setTimeout(function () { window.location.reload(); }, 600);
            })
            .catch(function () {
                toast('Could not connect to server.', 'danger');
            });
    };

    window.setCustomerDefaultBilling = function (addrId, customerId) {
        if (!addrId || !customerId) return;
        window.dtAdminFetch('/api/customer_addresses.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({
                action: 'set_default_billing',
                id: addrId,
                customer_id: customerId
            })
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) {
                    toast(res && res.message ? res.message : 'Could not update billing address.', 'danger');
                    return;
                }
                toast('Registered GST Billing Address updated successfully!', 'success');
                setTimeout(function () { window.location.reload(); }, 600);
            })
            .catch(function () {
                toast('Could not connect to server.', 'danger');
            });
    };

    window.deleteCustomerAddress = function (addrId, customerId) {
        if (!addrId || !customerId) return;
        window.dtRunConfirmedAdminAction('Are you sure you want to remove this saved address?', function () {
            window.dtAdminFetch('/api/customer_addresses.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    action: 'delete',
                    id: addrId,
                    customer_id: customerId
                })
            })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res || !res.success) {
                        toast(res && res.message ? res.message : 'Could not delete address.', 'danger');
                        return;
                    }
                    toast('Address removed successfully.', 'success');
                    var card = document.getElementById('dtAdminAddrCard-' + addrId);
                    if (card) {
                        card.style.opacity = '0';
                        card.style.transform = 'scale(0.9)';
                        setTimeout(function () { card.remove(); }, 300);
                    } else {
                        setTimeout(function () { window.location.reload(); }, 600);
                    }
                })
                .catch(function () {
                    toast('Could not connect to server.', 'danger');
                });
        });
    };

    // Auto switch tab from URL hash or query param if present
    document.addEventListener('DOMContentLoaded', function () {
        var hash = (window.location.hash || '').replace('#', '');
        var urlTab = new URLSearchParams(window.location.search).get('tab') || hash;
        if (urlTab) {
            var targetBtn = document.querySelector('.dt-cust-tab-btn[onclick*="\'' + urlTab + '\'"]');
            if (targetBtn) {
                window.switchCustomerTab(urlTab, targetBtn);
            }
        }
    });

})();
