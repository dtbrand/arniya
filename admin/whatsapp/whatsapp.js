/**
 * whatsapp.js — DT Brand's & Jai Hanuman Tex WhatsApp CRM Master JavaScript Engine
 * Zero raw browser popups (confirm/alert), Real-time Phone Sync, Broadcast Queueing
 */

(function() {
    'use strict';

    const DTWhatsApp = {
        masterNumber: '917046363528',

        // ── Safe Toast Display ──
        showToast: function(message, type) {
            if (typeof window.showToast === 'function') {
                window.showToast(message, type || 'info');
                return;
            }
            let container = document.getElementById('dtToastContainer');
            if (!container) {
                container = document.createElement('div');
                container.id = 'dtToastContainer';
                container.style.cssText = 'position:fixed; bottom:20px; right:20px; z-index:99999; display:flex; flex-direction:column; gap:8px;';
                document.body.appendChild(container);
            }
            const toast = document.createElement('div');
            toast.style.cssText = 'background:#111827; color:#FFFFFF; padding:10px 16px; border-radius:8px; font-size:13px; font-weight:600; box-shadow:0 4px 14px rgba(0,0,0,0.25); border-left:4px solid #15803D; animation:fadeIn 0.2s ease;';
            toast.textContent = message;
            container.appendChild(toast);
            setTimeout(() => {
                toast.style.opacity = '0';
                toast.style.transition = 'opacity 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 3500);
        },

        // ── Custom Styled Confirmation Modal (Zero Raw Dialog Mandate) ──
        confirmAction: function(title, message, onConfirm) {
            let backdrop = document.getElementById('waConfirmModal');
            if (!backdrop) {
                backdrop = document.createElement('div');
                backdrop.id = 'waConfirmModal';
                backdrop.className = 'wa-modal-backdrop';
                backdrop.innerHTML = `
                    <div class="wa-modal-card">
                        <div class="wa-modal-head">
                            <h4 id="waModalTitle" style="margin:0; font-size:14px; font-weight:800; color:#111827;"></h4>
                            <button type="button" onclick="DTWhatsApp.closeModal()" style="background:none; border:none; cursor:pointer; font-size:18px; color:#64748B;">&times;</button>
                        </div>
                        <div class="wa-modal-body" id="waModalMessage"></div>
                        <div class="wa-modal-footer">
                            <button type="button" class="wa-btn-pale" onclick="DTWhatsApp.closeModal()">Cancel</button>
                            <button type="button" class="wa-btn-gold" id="waModalConfirmBtn">Confirm</button>
                        </div>
                    </div>
                `;
                document.body.appendChild(backdrop);
            }

            document.getElementById('waModalTitle').textContent = title;
            document.getElementById('waModalMessage').textContent = message;

            const confirmBtn = document.getElementById('waModalConfirmBtn');
            const newConfirmBtn = confirmBtn.cloneNode(true);
            confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);

            newConfirmBtn.addEventListener('click', function() {
                DTWhatsApp.closeModal();
                if (typeof onConfirm === 'function') {
                    onConfirm();
                }
            });

            backdrop.classList.add('active');
        },

        closeModal: function() {
            const backdrop = document.getElementById('waConfirmModal');
            if (backdrop) {
                backdrop.classList.remove('active');
            }
        },

        // ── Synchronize Live Phone Mockup Preview ──
        syncMockup: function(inputElementId, targetMockupId) {
            const input = document.getElementById(inputElementId);
            const target = document.getElementById(targetMockupId);
            if (input && target) {
                target.textContent = input.value || 'Namaste! Type your message...';
            }
        },

        // ── Apply Pre-Approved Meta Template to Inputs ──
        applyTemplate: function(selectId, contentId, nameId, mockupId) {
            const sel = document.getElementById(selectId);
            if (!sel) return;
            const opt = sel.options[sel.selectedIndex];
            if (!opt) return;

            const content = opt.getAttribute('data-content') || '';
            const custName = (nameId && document.getElementById(nameId)) ? (document.getElementById(nameId).value || 'Valued Partner') : 'Valued Partner';

            const rendered = content
                .replace(/\{\{customer_name\}\}/g, custName)
                .replace(/\{\{merchant_name\}\}/g, custName)
                .replace(/\{\{order_no\}\}/g, 'DT-88921')
                .replace(/\{\{amount\}\}/g, '4,890')
                .replace(/\{\{item_count\}\}/g, '2')
                .replace(/\{\{bale_qty\}\}/g, '25')
                .replace(/\{\{courier\}\}/g, 'Delhivery Express')
                .replace(/\{\{tracking_no\}\}/g, 'DL8891234')
                .replace(/\{\{tracking_url\}\}/g, 'https://jaihanumantex.in/track');

            const contentElem = document.getElementById(contentId);
            if (contentElem) {
                contentElem.value = rendered;
            }
            if (mockupId) {
                this.syncMockup(contentId, mockupId);
            }
        },

        // ── Launch Broadcast Campaign with Queue Animation ──
        launchBroadcast: function(audienceSelectId, messageInputId, progressBarId) {
            const audienceElem = document.getElementById(audienceSelectId);
            const msgElem = document.getElementById(messageInputId);
            const audience = audienceElem ? audienceElem.value : 'all';
            const message = msgElem ? msgElem.value.trim() : '';

            this.confirmAction(
                'Confirm WhatsApp Broadcast Launch',
                `Attempt to submit this WhatsApp campaign to the selected [${audience.toUpperCase()}] audience? Sending remains unavailable until the Cloud API is configured.`,
                function() {
                    DTWhatsApp.executeBroadcast(audience, message, progressBarId);
                }
            );
        },

        executeBroadcast: function(audience, message, progressBarId) {
            const progress = document.getElementById(progressBarId);
            if (progress) {
                progress.style.width = '25%';
            }

            DTWhatsApp.showToast('Checking WhatsApp dispatch configuration…', 'info');

            const params = new URLSearchParams();
            params.append('action', 'broadcast');
            params.append('audience', audience);
            params.append('message', message);

            window.dtAdminFetch('/api/whatsapp.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params.toString()
            })
            .then(res => res.json())
            .then(data => {
                if (progress) {
                    progress.style.width = '100%';
                    setTimeout(() => { progress.style.width = '0%'; }, 2000);
                }

                if (data.success) {
                    DTWhatsApp.showToast(data.message || 'The server accepted the request.', 'info');
                } else {
                    DTWhatsApp.showToast(data.error || 'Failed to dispatch broadcast.', 'error');
                }
            })
            .catch(_err => {
                if (progress) progress.style.width = '100%';
                DTWhatsApp.showToast('Broadcast was not sent. The server could not be reached.', 'error');
            });
        },

        // ── Ping Meta WhatsApp Cloud API Gateway ──
        pingGateway: function(latencyBadgeId, buttonElem) {
            if (buttonElem) buttonElem.disabled = true;
            const badge = document.getElementById(latencyBadgeId);
            if (badge) {
                badge.textContent = 'Not configured';
                badge.style.color = '#B45309';
            }
            DTWhatsApp.showToast('WhatsApp provider health checks are unavailable until a real health client is configured.', 'info');
        },

        // ── Update Lead Status ──
        updateLeadStatus: function(leadId, newStatus, btnElem) {
            const params = new URLSearchParams();
            params.append('action', 'update_lead_status');
            params.append('lead_id', leadId);
            params.append('status', newStatus);

            window.dtAdminFetch('/api/whatsapp.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params.toString()
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const savedStatus = typeof data.status === 'string' ? data.status : newStatus;
                    const row = btnElem ? btnElem.closest('.lead-row') : null;
                    if (row) {
                        row.setAttribute('data-status', savedStatus);
                        row.setAttribute('data-pending', savedStatus === 'pending' ? '1' : '0');
                        const statusBadge = row.querySelector('.lead-status-badge');
                        if (statusBadge) {
                            statusBadge.textContent = savedStatus.charAt(0).toUpperCase() + savedStatus.slice(1).replace(/_/g, ' ');
                            statusBadge.className = 'adm-badge lead-status-badge ' + (savedStatus === 'active' ? 'success' : (savedStatus === 'pending' ? 'gold' : 'info'));
                        }
                    }
                    if (btnElem) {
                        btnElem.remove();
                    }
                    const pendingCount = document.querySelectorAll('.lead-row[data-pending="1"]').length;
                    const pendingBadge = document.getElementById('leadPendingApprovalBadge');
                    if (pendingBadge) {
                        pendingBadge.textContent = pendingCount + ' Pending Approval Shown';
                        pendingBadge.hidden = pendingCount === 0;
                    }
                    if (typeof window.filterLeads === 'function') window.filterLeads();
                    DTWhatsApp.showToast(`Lead #${leadId} marked as ${savedStatus.toUpperCase()}`, 'success');
                } else {
                    DTWhatsApp.showToast(data.message || 'Lead status was not updated.', 'error');
                }
            })
            .catch(() => {
                DTWhatsApp.showToast(`Lead #${leadId} was not updated because the server could not be reached.`, 'error');
            });
        }
    };

    window.DTWhatsApp = DTWhatsApp;

    document.addEventListener('DOMContentLoaded', function() {
        // Auto-initialize mockup sync if elements exist
        const defaultMsgInput = document.getElementById('waContent') || document.getElementById('dtWaMsg');
        const defaultMockup = document.getElementById('mockWaBody') || document.getElementById('waPhoneBody');
        if (defaultMsgInput && defaultMockup) {
            defaultMsgInput.addEventListener('input', function() {
                DTWhatsApp.syncMockup(defaultMsgInput.id, defaultMockup.id);
            });
        }
    });
})();
