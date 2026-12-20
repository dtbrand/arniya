/**
 * order-view.js — Single Order Details, Quick View Drawer, Address Copy & Admin Notes
 * DT Brand's & Jai Hanuman Tex
 */

(function() {
    'use strict';

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function escapeExcelHtml(value) {
        const text = String(value == null ? '' : value);
        // eslint-disable-next-line no-control-regex -- Keep spreadsheet formula injection protection for control-prefixed cells.
        const safeText = /^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/.test(text) ? "'" + text : text;
        return escapeHtml(safeText);
    }

    function isPaymentSettled(order) {
        return String(order && order.payment_status != null ? order.payment_status : '').trim().toLowerCase() === 'paid';
    }

    function getOrderReference(order) {
        return String(order && (order.order_number || order.id) || '').trim();
    }

    function findSavedOrder(orderId) {
        const targetId = String(orderId ?? '').trim();
        const currentOrder = window.currentOrder;
        if (currentOrder && typeof currentOrder === 'object'
            && getOrderReference(currentOrder) === targetId) {
            return currentOrder;
        }
        const orders = (window.DT_ORDERS && Array.isArray(window.DT_ORDERS.orders)) ? window.DT_ORDERS.orders : [];
        const listedOrder = orders.find(order => getOrderReference(order) === targetId);
        if (listedOrder) return listedOrder;
        return null;
    }

    function notifyMissingSavedOrder(action) {
        const message = 'Saved order details are unavailable. ' + action + ' was not created.';
        if (window.DT_ORDERS && typeof window.DT_ORDERS.showToast === 'function') {
            window.DT_ORDERS.showToast(message);
        }
    }

    function makeAdminNoteId() {
        const randomPart = Math.random().toString(36).slice(2, 10);
        return `note_${Date.now()}_${randomPart}`;
    }

    function getSavedInvoiceAmounts(order) {
        const total = Number(order.total_amount ?? order.amount ?? 0);
        const gst = order.gst_amount === undefined || order.gst_amount === null || order.gst_amount === ''
            ? null : Number(order.gst_amount);
        const shipping = Number(order.shipping_fee ?? 0);
        const taxable = order.subtotal !== undefined && order.subtotal !== null
            ? Math.max(0, Number(order.subtotal) - Number(order.discount ?? 0))
            : (gst === null ? null : Math.max(0, total - gst - shipping));
        return { total, taxable, gst };
    }

    function formatDocumentAmount(value) {
        return value === null || !Number.isFinite(Number(value))
            ? 'Not recorded'
            : Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    window.DT_ORDER_VIEW = {
        notesMutationInFlight: false,
        notesSaveQueue: Promise.resolve(),
        openDrawer: function(orderId) {
            const drawer = document.getElementById('orderQuickViewDrawer');
            if (!drawer) {
                window.location.href = '/admin/orders/view.php?id=' + encodeURIComponent(orderId);
                return;
            }

            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }
            const orderReference = getOrderReference(order);

            // Populate Drawer fields
            const setTxt = (id, txt) => { const el = document.getElementById(id); if (el) el.textContent = txt; };
            setTxt('drawerOrderId', orderReference);
            setTxt('drawerOrderDate', (order.date || '').replace(' 2026', ' 2026 •'));
            setTxt('drawerCustomerName', order.customer);
            setTxt('drawerCustomerPhone', order.phone);
            setTxt('drawerCustomerEmail', order.email || '—');
            setTxt('drawerCustomerType', order.customer_type || 'Customer');
            setTxt('drawerCarrier', order.shipping || order.carrier || 'Not assigned');
            setTxt('drawerTracking', order.tracking || order.tracking_id || 'Not recorded');
            setTxt('drawerShippingAddress', order.address?.shipping || 'Shipping address not recorded');
            setTxt('drawerItemsCount', order.items_count ?? order.item_count ?? 'Not recorded');
            const amountText = order.amount === null || order.amount === undefined || order.amount === '' || !Number.isFinite(Number(order.amount))
                ? 'Not recorded' : Number(order.amount).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            setTxt('drawerItemsTotal', amountText);
            setTxt('drawerPayMethod', order.payment || order.payment_method || 'Not recorded');
            setTxt('drawerPayRef', order.payment_ref || 'Not recorded');
            setTxt('drawerPayTotal', amountText);

            // Status Badge
            const badge = document.getElementById('drawerStatusBadge');
            const badgeText = document.getElementById('drawerStatusBadgeText');
            if (badge) {
                badge.className = 'dt-status-badge ' + (order.status || 'pending');
            }
            if (badgeText) {
                badgeText.textContent = (order.status || 'pending').replace(/_/g, ' ').toUpperCase();
            }

            // Pay Badge
            const payBadge = document.getElementById('drawerPayStatus');
            if (payBadge) {
                payBadge.className = 'dt-pay-badge ' + (order.payment_status || 'not recorded');
                payBadge.textContent = (order.payment_status || 'not recorded').toUpperCase();
            }

            // Update Fulfillment Stepper
            this.updateStepper(order.status);

            // Links
            const invLink = document.getElementById('drawerInvoiceLink');
            if (invLink) invLink.href = '/admin/orders/invoice.php?id=' + encodeURIComponent(orderReference);

            const viewLink = document.getElementById('drawerViewFullLink');
            if (viewLink) viewLink.href = '/admin/orders/view.php?id=' + encodeURIComponent(orderReference);

            const waLink = document.getElementById('drawerWhatsAppLink');
            if (waLink) {
                const cleanPhone = (order.phone || '').replace(/\D/g, '');
                if (cleanPhone) {
                    waLink.href = 'https://wa.me/' + cleanPhone + '?text=' + encodeURIComponent('Hello ' + (order.customer || 'customer') + ', regarding your DT Brand\'s order #' + orderReference + ':');
                    waLink.removeAttribute('aria-disabled');
                    waLink.removeAttribute('tabindex');
                    waLink.style.pointerEvents = '';
                    waLink.style.opacity = '';
                } else {
                    waLink.href = '#';
                    waLink.setAttribute('aria-disabled', 'true');
                    waLink.setAttribute('tabindex', '-1');
                    waLink.style.pointerEvents = 'none';
                    waLink.style.opacity = '0.55';
                    waLink.title = 'Customer phone number is not recorded';
                }
            }

            const updateBtn = document.getElementById('drawerUpdateStatusBtn');
            if (updateBtn) {
                updateBtn.onclick = function() {
                    if (window.DT_ORDER_STATUS) window.DT_ORDER_STATUS.openStatusModal(orderReference, order.status);
                };
            }

            // Render Items with 100% Vector SVG Fabric Icons
            const itemsList = document.getElementById('drawerItemsList');
            if (itemsList) {
                itemsList.innerHTML = (order.items || []).map(item => `
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; padding:8px 10px; background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <div style="width:34px; height:34px; border-radius:6px; background:#FAF5E8; border:1px solid #D4AF37; display:flex; align-items:center; justify-content:center; color:#8A681F; flex-shrink:0;">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                            </div>
                            <div>
                                <div style="font-weight:800; font-size:11.5px; color:#0F172A; line-height:1.3;">${escapeHtml(item.name)}</div>
                                <div style="font-size:10px; color:#64748B; margin-top:2px;">SKU: <strong style="color:#181512;">${escapeHtml(item.sku)}</strong> • ${escapeHtml(item.variant)} • Qty: <strong>${escapeHtml(item.qty)}</strong></div>
                            </div>
                        </div>
                        <div style="display:flex; align-items:center; gap:2px; font-weight:800; font-size:12px; color:#181512; white-space:nowrap;">
                            <svg class="dt-rupee-svg" viewBox="0 0 24 24" width="10" height="10"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                            <span>${Number(item.price * item.qty).toLocaleString('en-IN')}</span>
                        </div>
                    </div>
                `).join('');
            }

            drawer.style.display = 'flex';
        },

        closeDrawer: function() {
            const drawer = document.getElementById('orderQuickViewDrawer');
            if (drawer) drawer.style.display = 'none';
        },

        updateStepper: function(status) {
            const stepper = document.getElementById('drawerStepper');
            if (!stepper) return;

            const stages = [
                { id: 'placed', label: 'Placed' },
                { id: 'confirmed', label: 'Confirmed' },
                { id: 'packed', label: 'Packed' },
                { id: 'transit', label: 'In Transit' },
                { id: 'delivered', label: 'Delivered' }
            ];

            const statusLevel = {
                'pending': 1,
                'confirmed': 2,
                'processing': 2,
                'packed': 3,
                'shipped': 4,
                'out_for_delivery': 4,
                'delivered': 5,
                'cancelled': -1,
                'returned': -1,
                'refunded': -1,
                'failed': -1
            };

            const level = statusLevel[status] !== undefined ? statusLevel[status] : 1;

            if (level === -1) {
                stepper.innerHTML = `
                    <div style="width:100%; text-align:center; padding:4px 0; color:#DC2626; font-weight:800; font-size:11px; display:flex; align-items:center; justify-content:center; gap:6px;">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                        <span>Lifecycle Status: ${escapeHtml(status.replace(/_/g, ' ').toUpperCase())}</span>
                    </div>
                `;
                return;
            }

            let html = '';
            stages.forEach((stage, idx) => {
                const stageNum = idx + 1;
                const isPassed = stageNum <= level;
                const isCurrent = stageNum === level;

                const color = isCurrent ? '#8A681F' : (isPassed ? '#15803D' : '#94A3B8');
                const dot = isPassed ? '●' : '○';

                html += `<div style="text-align:center; color:${color}; font-weight:800;">${dot} ${stage.label}</div>`;

                if (idx < stages.length - 1) {
                    const lineColor = (stageNum < level) ? '#16A34A' : (stageNum === level ? '#D4AF37' : '#E2E8F0');
                    html += `<div style="flex:1; height:2px; background:${lineColor}; margin:0 4px;"></div>`;
                }
            });

            stepper.innerHTML = html;
        },

        _collectOrderNotes: function() {
            const list = document.getElementById('adminNotesList');
            if (!list) return [];
            return Array.from(list.querySelectorAll('.dt-smart-note-card')).map(card => ({
                id: card.dataset.noteId || card.id,
                author: (card.dataset.author || 'Admin Staff'),
                role: (card.dataset.role || 'Admin Staff'),
                tag: (card.dataset.tag || 'Order Note'),
                time: (card.dataset.time || ''),
                text: (card.querySelector('.dt-note-body-text')?.innerText || '').trim()
            })).filter(n => n.text !== '');
        },

        _persistNotes: function(orderId, notesArr, okMsg, deleteNoteIds = []) {
            const targetId = orderId || (new URLSearchParams(window.location.search)).get('id') || '';
            if (!targetId) return Promise.reject(new Error('The order could not be identified; notes were not saved.'));
            const save = this.notesSaveQueue.catch(() => {}).then(async () => {
                const response = await (window.dtAdminFetch || fetch)('/api/orders.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'save_notes', order_id: targetId, notes: notesArr, delete_note_ids: deleteNoteIds })
                });
                const result = await response.json();
                if (!response.ok || !result || !result.success) {
                    throw new Error(result?.message || 'Could not save notes.');
                }
                return result;
            });
            this.notesSaveQueue = save.catch(() => {});
            return save.then(result => {
                if (window.DT_ORDERS && okMsg) window.DT_ORDERS.showToast(okMsg);
                return result;
            }).catch(error => {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast(error?.message || 'Network error saving order notes.');
                throw error;
            });
        },

        addDrawerNote: function() {
            if (this.notesMutationInFlight) return;
            const input = document.getElementById('drawerQuickNoteInput');
            if (!input || !input.value.trim()) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Please enter dispatch note text');
                return;
            }
            const noteVal = input.value.trim();
            if (Array.from(noteVal).length > 2000) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Notes must be 2,000 characters or fewer.');
                return;
            }
            if (this._collectOrderNotes().length >= 100) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('This order has reached the 100-note limit.');
                return;
            }
            const activeId = (document.getElementById('drawerOrderId')?.textContent || '').replace(/[^A-Za-z0-9_-]/g, '')
                || (new URLSearchParams(window.location.search)).get('id') || '';
            const existing = this._collectOrderNotes();
            existing.unshift({ id: makeAdminNoteId(), author: 'Admin', role: 'Administrator', tag: 'Drawer Note', time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }), text: noteVal });
            this.notesMutationInFlight = true;
            this._persistNotes(activeId, existing, 'Internal order note saved.')
                .then(() => { input.value = ''; })
                .catch(() => {})
                .finally(() => { this.notesMutationInFlight = false; });
        },

        toggleRowDetails: function(orderId, btn) {
            const row = document.getElementById('detailsRow_' + orderId);
            if (!row) return;

            const isHidden = row.style.display === 'none';
            row.style.display = isHidden ? 'table-row' : 'none';
            if (btn) {
                btn.style.transform = isHidden ? 'rotate(90deg)' : 'rotate(0deg)';
                btn.style.color = isHidden ? '#8A681F' : '#64748B';
            }
        },

        selectNoteTag: function(btn, tag) {
            const container = document.getElementById('adminNoteTagChips');
            if (container) {
                container.querySelectorAll('.dt-note-tag-chip').forEach(c => {
                    c.classList.remove('is-active');
                    c.style.background = '#FFFFFF';
                    c.style.color = '#475569';
                    c.style.border = '1px solid #CBD5E1';
                    c.style.fontWeight = '700';
                });
            }
            if (btn) {
                btn.classList.add('is-active');
                btn.style.background = '#8A681F';
                btn.style.color = '#FFFFFF';
                btn.style.border = '1px solid #D4AF37';
                btn.style.fontWeight = '800';
            }
            const tagInput = document.getElementById('adminNoteSelectedTag');
            if (tagInput) tagInput.value = tag;
        },

        insertNoteSnippet: function(text) {
            const input = document.getElementById('newAdminNoteInput');
            if (input) {
                if (input.value.trim().length > 0) {
                    input.value = input.value.trim() + ' ' + text;
                } else {
                    input.value = text;
                }
                input.focus();
            }
        },

        copyNoteText: function(btn) {
            const card = btn.closest('.dt-smart-note-card');
            const textEl = card ? card.querySelector('.dt-note-body-text') : null;
            if (textEl && window.DT_ORDERS) {
                window.DT_ORDERS.copyText(textEl.innerText, 'Note Text');
            }
        },

        deleteNote: function(noteId) {
            if (this.notesMutationInFlight) return;
            const card = document.getElementById(noteId);
            if (card) {
                const nextNotes = this._collectOrderNotes().filter(note => note.id !== (card.dataset.noteId || card.id));
                this.notesMutationInFlight = true;
                this._persistNotes('', nextNotes, 'Note deleted.', [card.dataset.noteId || card.id])
                    .then(() => {
                    card.style.opacity = '0';
                    card.style.transform = 'translateY(-6px)';
                    setTimeout(() => {
                    card.remove();
                    // Update notes count badge
                    const noteList = document.getElementById('adminNotesList');
                    const countBadge = document.getElementById('adminNotesCountBadge');
                    if (noteList && countBadge) {
                        const count = noteList.querySelectorAll('.dt-smart-note-card').length;
                        countBadge.textContent = `${count} Note${count === 1 ? '' : 's'}`;
                    }
                    }, 200);
                }).catch(() => {}).finally(() => { this.notesMutationInFlight = false; });
            }
        },

        addNote: function() {
            if (this.notesMutationInFlight) return;
            const input = document.getElementById('newAdminNoteInput');
            if (!input || !input.value.trim()) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Please enter note text first');
                return;
            }

            const noteText = input.value.trim();
            const noteList = document.getElementById('adminNotesList');
            if (Array.from(noteText).length > 2000) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Notes must be 2,000 characters or fewer.');
                return;
            }
            if (noteList?.querySelectorAll('.dt-smart-note-card').length >= 100) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('This order has reached the 100-note limit.');
                return;
            }
            const tag = document.getElementById('adminNoteSelectedTag')?.value || 'Dispatch Verification';
            if (noteList) {
                const actorName = document.getElementById('adminNoteActorName')?.value || 'Administrator';
                const actorRole = document.getElementById('adminNoteActorRole')?.value || 'Administrator';
                const initials = actorName.trim().split(/\s+/).map(part => part.charAt(0)).join('').slice(0, 2).toUpperCase() || 'AD';
                const now = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                const noteId = makeAdminNoteId();
                const noteEl = document.createElement('div');
                noteEl.className = 'dt-smart-note-card';
                noteEl.id = noteId;
                noteEl.dataset.noteId = noteId;
                noteEl.dataset.author = actorName;
                noteEl.dataset.role = actorRole;
                noteEl.dataset.tag = tag;
                noteEl.dataset.time = now;
                noteEl.style.cssText = 'background:#FAF8F4; border:1px solid #E2DFD7; border-left:3.5px solid #8A681F; border-radius:8px; padding:10px 12px; transition:all 0.15s ease; animation: noteFadeIn 0.25s cubic-bezier(0.16, 1, 0.3, 1);';

                noteEl.innerHTML = `
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:6px; flex-wrap:wrap; gap:6px;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <div style="width:26px; height:26px; border-radius:50%; background:#FAF5E8; border:1px solid #D4AF37; color:#8A681F; font-weight:800; font-size:10px; display:flex; align-items:center; justify-content:center;">
                                ${escapeHtml(initials)}
                            </div>
                            <div>
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <span style="font-weight:800; font-size:12px; color:#181512;">${escapeHtml(actorName)}</span>
                                    <span style="font-size:9.5px; font-weight:700; color:#64748B; background:#FFFFFF; border:1px solid #E2DFD7; padding:1px 5px; border-radius:3px;">${escapeHtml(actorRole)}</span>
                                </div>
                            </div>
                        </div>
                        <div style="display:flex; align-items:center; gap:6px;">
                            <span style="font-size:9.5px; font-weight:800; text-transform:uppercase; padding:2px 7px; border-radius:4px; letter-spacing:0.3px; background:#FAF5E8; color:#8A681F; border:1px solid #D4AF37;">
                                ${escapeHtml(tag)}
                            </span>
                            <span style="color:#64748B; font-size:10.5px; font-weight:600; display:inline-flex; align-items:center; gap:3px;">
                                <svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                <span>${now} • Just Now</span>
                            </span>
                        </div>
                    </div>
                    <div class="dt-note-body-text" style="color:#334155; font-size:12px; line-height:1.45; margin-left:34px; font-weight:500;">
                        ${escapeHtml(noteText).replace(/\n/g, '<br>')}
                    </div>
                    <div style="display:flex; justify-content:flex-end; gap:6px; margin-top:6px;">
                        <button type="button" onclick="window.DT_ORDER_VIEW.copyNoteText(this)" class="dt-note-util-btn" style="background:#FFFFFF; border:1px solid #E2DFD7; border-radius:4px; padding:2px 6px; font-size:10px; font-weight:700; color:#64748B; cursor:pointer; display:inline-flex; align-items:center; gap:3px; transition:all 0.15s ease;" title="Copy Note Text">
                            <svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                            <span>Copy</span>
                        </button>
                        <button type="button" onclick="window.DT_ORDER_VIEW.deleteNote('${noteId}')" class="dt-note-util-btn" style="background:#FFFFFF; border:1px solid #FECACA; border-radius:4px; padding:2px 6px; font-size:10px; font-weight:700; color:#DC2626; cursor:pointer; display:inline-flex; align-items:center; gap:3px; transition:all 0.15s ease;" title="Delete Note">
                            <svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                            <span>Delete</span>
                        </button>
                    </div>
                `;

                noteList.prepend(noteEl);
                // Update count badge
                const countBadge = document.getElementById('adminNotesCountBadge');
                if (countBadge) {
                    const count = noteList.querySelectorAll('.dt-smart-note-card').length;
                    countBadge.textContent = `${count} Note${count === 1 ? '' : 's'}`;
                }

                this.notesMutationInFlight = true;
                this._persistNotes('', this._collectOrderNotes(), 'Internal admin note saved.')
                    .then(() => { input.value = ''; })
                    .catch(() => {
                        noteEl.remove();
                        input.value = noteText;
                    })
                    .finally(() => {
                        this.notesMutationInFlight = false;
                        const count = noteList.querySelectorAll('.dt-smart-note-card').length;
                        const badge = document.getElementById('adminNotesCountBadge');
                        if (badge) badge.textContent = `${count} Note${count === 1 ? '' : 's'}`;
                    });
            }
        },

        copyAddress: function(elementId, label) {
            const el = document.getElementById(elementId);
            if (el && window.DT_ORDERS) {
                window.DT_ORDERS.copyText(el.innerText, label);
            }
        },

        openAddressEditModal: function(orderId) {
            orderId = orderId || (document.getElementById('editAddressOrderId')?.value) || '';
            if (!orderId) { notifyMissingSavedOrder('Address editing'); return; }
            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            const orderIdInput = document.getElementById('editAddressOrderId');
            if (orderIdInput) orderIdInput.value = order.id;

            const orderIdText = document.getElementById('editAddressModalOrderIdText');
            if (orderIdText) orderIdText.textContent = order.id;

            // Fill Shipping inputs
            const shipRecipient = document.getElementById('editShippingRecipient');
            if (shipRecipient) shipRecipient.value = order.customer || '';

            const shipPhone = document.getElementById('editShippingPhone');
            if (shipPhone) shipPhone.value = order.phone || '';

            const shipAddr = (order.address && order.address.shipping) ? order.address.shipping : '';
            const shipLine1 = document.getElementById('editShippingLine1');
            if (shipLine1) shipLine1.value = shipAddr.split(',')[0] || '';

            const shipCity = document.getElementById('editShippingCity');
            if (shipCity) shipCity.value = order.shipping_city || order.city || '';

            const shipState = document.getElementById('editShippingState');
            if (shipState) shipState.value = order.shipping_state || order.state || '';

            const shipPin = document.getElementById('editShippingPincode');
            if (shipPin) {
                const pinMatch = shipAddr.match(/\b\d{6}\b/);
                shipPin.value = order.shipping_pincode || (pinMatch ? pinMatch[0] : (order.pincode || ''));
            }

            // Fill Billing inputs
            const billFirm = document.getElementById('editBillingFirm');
            if (billFirm) billFirm.value = order.billing_name || document.getElementById('billingFirmText')?.textContent.trim() || order.customer || '';

            const billGstin = document.getElementById('editBillingGstin');
            if (billGstin) billGstin.value = order.gstin || '';

            const billAddr = (order.address && order.address.billing) ? order.address.billing : '';
            const billLine1 = document.getElementById('editBillingLine1');
            if (billLine1) billLine1.value = billAddr.split(',')[0] || '';

            const billCity = document.getElementById('editBillingCity');
            if (billCity) billCity.value = order.billing_city || '';

            const billState = document.getElementById('editBillingState');
            if (billState) billState.value = order.billing_state || '';

            const billPin = document.getElementById('editBillingPincode');
            if (billPin) {
                const pinMatch = billAddr.match(/\b\d{6}\b/);
                billPin.value = order.billing_pincode || (pinMatch ? pinMatch[0] : '');
            }

            const sameCheckbox = document.getElementById('sameAsShippingCheckbox');
            if (sameCheckbox) sameCheckbox.checked = false;

            const modal = document.getElementById('orderAddressEditModal');
            if (modal) {
                modal.style.display = 'flex';
                const scrollEl = document.getElementById('orderAddressEditFormScroll');
                if (scrollEl) scrollEl.scrollTop = 0;
            }
        },

        closeAddressEditModal: function() {
            const modal = document.getElementById('orderAddressEditModal');
            if (modal) modal.style.display = 'none';
        },

        copyShippingToBilling: function() {
            const sameCheckbox = document.getElementById('sameAsShippingCheckbox');
            if (!sameCheckbox || !sameCheckbox.checked) return;

            const shipRecipient = document.getElementById('editShippingRecipient')?.value || '';
            const shipLine1 = document.getElementById('editShippingLine1')?.value || '';
            const shipCity = document.getElementById('editShippingCity')?.value || '';
            const shipState = document.getElementById('editShippingState')?.value || '';
            const shipPin = document.getElementById('editShippingPincode')?.value || '';

            const billFirm = document.getElementById('editBillingFirm');
            if (billFirm && shipRecipient) billFirm.value = shipRecipient;

            const billLine1 = document.getElementById('editBillingLine1');
            if (billLine1 && shipLine1) billLine1.value = shipLine1;

            const billCity = document.getElementById('editBillingCity');
            if (billCity && shipCity) billCity.value = shipCity;

            const billState = document.getElementById('editBillingState');
            if (billState && shipState) billState.value = shipState;

            const billPin = document.getElementById('editBillingPincode');
            if (billPin && shipPin) billPin.value = shipPin;
        },

        saveAddressChanges: async function(e) {
            if (e && e.preventDefault) e.preventDefault();

            const orderId = document.getElementById('editAddressOrderId')?.value || '';
            if (!orderId) { notifyMissingSavedOrder('Address update'); return; }
            const value = id => document.getElementById(id)?.value.trim() || '';
            const recipient = value('editShippingRecipient');
            const phone = value('editShippingPhone');
            const shipLine1 = value('editShippingLine1');
            const shipCity = value('editShippingCity');
            const shipState = value('editShippingState');
            const shipPin = value('editShippingPincode');
            const billFirm = value('editBillingFirm');
            const billGstin = value('editBillingGstin').toUpperCase();
            const billLine1 = value('editBillingLine1');
            const billCity = value('editBillingCity');
            const billState = value('editBillingState');
            const billPin = value('editBillingPincode');

            const required = [recipient, phone, shipLine1, shipCity, shipState, shipPin, billFirm, billLine1, billCity, billState, billPin];
            if (required.some(field => !field)) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Complete all required shipping and billing fields.');
                return;
            }
            if (!/^\d{6}$/.test(shipPin) || !/^\d{6}$/.test(billPin)) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Enter valid six-digit shipping and billing pincodes.');
                return;
            }
            if (billGstin && !/^[0-9A-Z]{15}$/.test(billGstin)) {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('GSTIN must contain 15 letters or digits.');
                return;
            }

            const fullShipping = [shipLine1, `${shipCity}, ${shipState} ${shipPin}`].join(', ');
            const fullBilling = [billLine1, `${billCity}, ${billState} ${billPin}`].join(', ');
            try {
                const response = await window.dtAdminFetch('/api/orders.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'update_address',
                        order_id: orderId,
                        customer_name: recipient,
                        customer_phone: phone,
                        shipping_address: shipLine1,
                        shipping_city: shipCity,
                        shipping_state: shipState,
                        shipping_pincode: shipPin,
                        billing_name: billFirm,
                        billing_gstin: billGstin,
                        billing_address: billLine1,
                        billing_city: billCity,
                        billing_state: billState,
                        billing_pincode: billPin
                    })
                });
                const res = await response.json();
                if (!res || !res.success) {
                    if (window.DT_ORDERS) window.DT_ORDERS.showToast((res && res.message) || 'Address changes could not be saved.');
                    return;
                }
            } catch {
                if (window.DT_ORDERS) window.DT_ORDERS.showToast('Network error saving address changes. No page values were changed.');
                return;
            }

            // Reflect edited values only after the server confirms persistence.
            const shipRecEl = document.getElementById('shippingRecipientText');
            if (shipRecEl) shipRecEl.textContent = recipient;
            const shipPhoneEl = document.getElementById('shippingPhoneText');
            if (shipPhoneEl) shipPhoneEl.textContent = `TEL: ${phone}`;
            const shipDispEl = document.getElementById('shippingAddressDisplay');
            if (shipDispEl) shipDispEl.textContent = fullShipping;
            const billFirmEl = document.getElementById('billingFirmText');
            if (billFirmEl) billFirmEl.textContent = billFirm;
            const billGstinEl = document.getElementById('billingGstinText');
            if (billGstinEl) billGstinEl.innerHTML = `GSTIN: <span style="color:#8A681F; font-weight:800; font-family:monospace;">${escapeHtml(billGstin || 'Not recorded')}</span>`;
            const billDispEl = document.getElementById('billingAddressDisplay');
            if (billDispEl) billDispEl.textContent = fullBilling;
            const drawerShipEl = document.getElementById('drawerShippingAddress');
            if (drawerShipEl) drawerShipEl.textContent = fullShipping;

            const targetOrder = findSavedOrder(orderId);
            if (targetOrder) {
                targetOrder.customer = recipient;
                targetOrder.phone = phone;
                targetOrder.gstin = billGstin;
                targetOrder.billing_name = billFirm;
                targetOrder.shipping_city = shipCity;
                targetOrder.shipping_state = shipState;
                targetOrder.shipping_pincode = shipPin;
                targetOrder.billing_city = billCity;
                targetOrder.billing_state = billState;
                targetOrder.billing_pincode = billPin;
                if (!targetOrder.address) targetOrder.address = {};
                targetOrder.address.shipping = fullShipping;
                targetOrder.address.billing = fullBilling;
            }
            this.closeAddressEditModal();
            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Shipping and billing details saved to this order.');
        },

        openLedgerModal: function(name, phone, email) {
            const modal = document.getElementById('customerLedgerModal');
            if (!modal) return;

            const urlParams = new URLSearchParams(window.location.search);
            const currentOrderId = urlParams.get('id') || '';

            // Retrieve all available orders
            const allOrders = (window.DT_ORDERS && window.DT_ORDERS.orders) ? window.DT_ORDERS.orders : (window.SERVER_ORDERS || []);
            const currentOrder = allOrders.find(o => o.id === currentOrderId) || (window.currentOrder || {});

            name = name || currentOrder.customer || 'Direct Wholesale Client';
            phone = phone || currentOrder.phone || '—';
            email = email || currentOrder.email || '—';

            const nameEl = document.getElementById('ledgerCustomerName');
            if (nameEl) nameEl.textContent = name;

            const avatarEl = document.getElementById('ledgerAvatarInitials');
            if (avatarEl) {
                const parts = name.trim().split(/\s+/);
                avatarEl.textContent = (parts.length > 1 ? (parts[0][0] + parts[1][0]) : parts[0].slice(0, 2)).toUpperCase();
            }

            const phoneText = document.getElementById('ledgerPhoneText');
            if (phoneText) phoneText.textContent = phone;

            const emailText = document.getElementById('ledgerEmailText');
            if (emailText) emailText.textContent = email;

            const fullPageLink = document.getElementById('ledgerFullPageLink');
            if (fullPageLink && currentOrderId) {
                fullPageLink.href = '/admin/orders/ledger.php?id=' + encodeURIComponent(currentOrderId);
            }

            const waBtn = document.getElementById('ledgerWhatsAppBtn');
            if (waBtn && phone && phone !== '—') {
                const clean = phone.replace(/\D/g, '');
                waBtn.href = 'https://wa.me/' + clean + '?text=' + encodeURIComponent('Namaste ' + (name || 'Client') + ', sharing your latest DT Brand\'s account ledger statement:');
            }

            // Filter customer orders
            const customerOrders = allOrders.filter(o => {
                if (name && o.customer && o.customer.toLowerCase().trim() === name.toLowerCase().trim()) return true;
                if (phone && phone !== '—' && o.phone && o.phone.replace(/\D/g, '') === phone.replace(/\D/g, '')) return true;
                if (currentOrderId && o.id === currentOrderId) return true;
                return false;
            });

            // Calculate metrics
            let totalBusiness = 0;
            let totalSettled = 0;

            customerOrders.forEach(o => {
                const amt = Number(o.total || o.amount || o.total_amount || 0);
                totalBusiness += amt;
                if (isPaymentSettled(o)) {
                    totalSettled += amt;
                }
            });

            const outstanding = Math.max(0, totalBusiness - totalSettled);

            const formatInr = num => Number(num || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            const lifeEl = document.getElementById('ledgerLifetimeBusiness');
            if (lifeEl) lifeEl.textContent = formatInr(totalBusiness);

            const countEl = document.getElementById('ledgerConsignmentsCount');
            if (countEl) countEl.textContent = `${customerOrders.length} Recorded ${customerOrders.length === 1 ? 'Order' : 'Orders'}`;

            const settledEl = document.getElementById('ledgerTotalSettled');
            if (settledEl) settledEl.textContent = formatInr(totalSettled);

            const settledPctEl = document.getElementById('ledgerSettledPercent');
            if (settledPctEl) {
                const pct = totalBusiness > 0 ? Math.round((totalSettled / totalBusiness) * 100) : 100;
                settledPctEl.textContent = `${pct}% Paid / Settled`;
            }

            const balEl = document.getElementById('ledgerOutstandingBalance');
            if (balEl) balEl.textContent = formatInr(outstanding);

            const balStatusEl = document.getElementById('ledgerBalanceStatus');
            if (balStatusEl) {
                balStatusEl.innerHTML = outstanding === 0 ? 'All Invoices Settled' : `<span style="display:inline-flex; align-items:center;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:2px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>${formatInr(outstanding)} Pending</span>`;
            }

            // Populate table
            const tbody = document.getElementById('customerLedgerTableBody');
            if (tbody) {
                if (customerOrders.length === 0) {
                    tbody.innerHTML = `
                        <tr id="ledgerEmptyRow">
                            <td colspan="7" style="padding:28px 16px; text-align:center; color:#64748B;">No ledger transactions recorded for this customer.</td>
                        </tr>`;
                } else {
                    let runningBalance = 0;
                    tbody.innerHTML = customerOrders.map(o => {
                        const amt = Number(o.total || o.amount || o.total_amount || 0);
                        const isPaid = isPaymentSettled(o);
                        runningBalance += (isPaid ? 0 : amt);
                        const orderDate = o.date || (o.created_at ? new Date(o.created_at).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : '—');
                        const statusBadge = isPaid
                            ? `<span class="dt-pay-badge paid" style="font-size:9.5px; padding:2px 7px;">PAID</span>`
                            : `<span class="dt-status-badge pending" style="font-size:9.5px; padding:2px 7px;">PENDING</span>`;

                        return `
                            <tr style="border-bottom:1px solid #F1EFE9; transition:background 0.15s ease;">
                                <td style="padding:9px 12px; color:#64748B; font-size:11px;">${escapeHtml(orderDate)}</td>
                                <td style="padding:9px 12px;"><a href="/admin/orders/view.php?id=${encodeURIComponent(o.id)}" style="font-weight:800; color:#8A681F; text-decoration:none;">${escapeHtml(o.id)}</a></td>
                                <td style="padding:9px 12px; color:#181512; font-weight:600;">Consignment ${escapeHtml(o.id)} • ${escapeHtml(o.items_summary || (o.items_count ? (o.items_count + ' items') : 'Wholesale Lot'))}</td>
                                <td style="padding:9px 12px; text-align:right; font-weight:800; color:#181512;">${formatInr(amt)}</td>
                                <td style="padding:9px 12px; text-align:right; font-weight:800; color:${isPaid ? '#15803D' : '#94A3B8'};">${isPaid ? formatInr(amt) : '—'}</td>
                                <td style="padding:9px 12px; text-align:right; font-weight:800; color:${runningBalance > 0 ? '#B45309' : '#15803D'};">${formatInr(runningBalance)}</td>
                                <td style="padding:9px 12px; text-align:center;">${statusBadge}</td>
                            </tr>
                        `;
                    }).join('');
                }
            }

            modal.style.display = 'flex';
        },

        closeLedgerModal: function() {
            const modal = document.getElementById('customerLedgerModal');
            if (modal) modal.style.display = 'none';
        },

        printLedger: function() {
            const urlParams = new URLSearchParams(window.location.search);
            const orderId = urlParams.get('id') || '';
            window.open('/admin/orders/ledger.php?id=' + encodeURIComponent(orderId) + '&print=1', '_blank');
        },

        exportLedgerCSV: function() {
            const orderId = new URLSearchParams(window.location.search || '').get('id') || '';
            const order = findSavedOrder(orderId) || {};
            const accountTier = order.customer_type || order.channel || 'Not recorded';
            const name = (document.getElementById('ledgerCustomerName') ? document.getElementById('ledgerCustomerName').textContent.trim() : 'Wholesale Client');
            const safeName = name.replace(/[^a-zA-Z0-9]/g, '_');
            const phone = document.getElementById('ledgerPhoneText') ? document.getElementById('ledgerPhoneText').textContent.trim() : '—';
            const email = document.getElementById('ledgerEmailText') ? document.getElementById('ledgerEmailText').textContent.trim() : '—';
            const lifeBusiness = document.getElementById('ledgerLifetimeBusiness') ? document.getElementById('ledgerLifetimeBusiness').textContent.trim() : '0.00';
            const totalSettled = document.getElementById('ledgerTotalSettled') ? document.getElementById('ledgerTotalSettled').textContent.trim() : '0.00';
            const outstanding = document.getElementById('ledgerOutstandingBalance') ? document.getElementById('ledgerOutstandingBalance').textContent.trim() : '0.00';

            const tbody = document.getElementById('customerLedgerTableBody');
            let tableRowsHtml = '';
            if (tbody) {
                const trs = tbody.querySelectorAll('tr:not(#ledgerEmptyRow)');
                if (trs.length > 0) {
                    trs.forEach(tr => {
                        const tds = tr.querySelectorAll('td');
                        if (tds.length >= 7) {
                            tableRowsHtml += `
  <tr height="22">
    <td class="td-date">${escapeExcelHtml(tds[0].textContent.trim())}</td>
    <td class="td-ref">${escapeExcelHtml(tds[1].textContent.trim())}</td>
    <td class="td-desc">${escapeExcelHtml(tds[2].textContent.trim())}</td>
    <td class="td-num">${escapeExcelHtml(tds[3].textContent.trim())}</td>
    <td class="td-num">${escapeExcelHtml(tds[4].textContent.trim())}</td>
    <td class="td-num">${escapeExcelHtml(tds[5].textContent.trim())}</td>
    <td class="td-status">${escapeExcelHtml(tds[6].textContent.trim())}</td>
  </tr>`;
                        }
                    });
                }
            }

            if (!tableRowsHtml) {
                tableRowsHtml = `
  <tr height="22">
    <td colspan="7" style="text-align:center; padding:12px; color:#64748B;">No ledger records found.</td>
  </tr>`;
            }

            const excelHtml = `
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<!--[if gte mso 9]>
<xml>
 <x:ExcelWorkbook>
  <x:ExcelWorksheets>
   <x:ExcelWorksheet>
    <x:Name>Ledger Statement</x:Name>
    <x:WorksheetOptions>
     <x:DisplayGridlines/>
    </x:WorksheetOptions>
   </x:ExcelWorksheet>
  </x:ExcelWorksheets>
 </x:ExcelWorkbook>
</xml>
<![endif]-->
<style>
  body { font-family: 'Calibri', 'Segoe UI', sans-serif; font-size: 11pt; color: #181512; }
  .title-header { background-color: #8A681F; color: #FFFFFF; font-size: 15pt; font-weight: bold; text-align: center; height: 36px; vertical-align: middle; }
  .sub-header { background-color: #FAF5E8; color: #5A4210; font-size: 10pt; text-align: center; height: 22px; vertical-align: middle; }
  .section-title { background-color: #181512; color: #FFFFFF; font-size: 11pt; font-weight: bold; height: 26px; vertical-align: middle; padding-left: 8px; }
  .label-cell { background-color: #FAF8F4; font-weight: bold; color: #475569; border: 0.5pt solid #D4AF37; }
  .value-cell { background-color: #FFFFFF; color: #181512; border: 0.5pt solid #E2DFD7; }
  .th-cell { background-color: #8A681F; color: #FFFFFF; font-weight: bold; text-align: center; border: 0.5pt solid #5A4210; height: 26px; vertical-align: middle; }
  .td-date { text-align: center; border: 0.5pt solid #E2DFD7; vertical-align: middle; }
  .td-ref { font-weight: bold; color: #8A681F; text-align: center; border: 0.5pt solid #E2DFD7; vertical-align: middle; }
  .td-desc { border: 0.5pt solid #E2DFD7; vertical-align: middle; padding-left: 6px; }
  .td-num { text-align: right; font-weight: bold; border: 0.5pt solid #E2DFD7; vertical-align: middle; padding-right: 6px; }
  .td-status { text-align: center; font-weight: bold; border: 0.5pt solid #E2DFD7; vertical-align: middle; }
  .total-row { background-color: #FAF5E8; font-weight: bold; border-top: 1.5pt solid #8A681F; border-bottom: 2pt double #8A681F; }
</style>
</head>
<body>
<table>
  <tr height="40"><th colspan="7" class="title-header">DT BRAND'S &amp; JAI HANUMAN TEX — B2B FINANCIAL LEDGER STATEMENT</th></tr>
  <tr height="24"><td colspan="7" class="sub-header">GSTIN: Not recorded | Contact details: Not recorded</td></tr>
  <tr><td colspan="7"></td></tr>
  
  <tr height="26"><th colspan="7" class="section-title">CUSTOMER ACCOUNT OVERVIEW</th></tr>
  <tr height="22">
    <td class="label-cell" width="110">Customer Name:</td>
    <td class="value-cell" colspan="2"><b>${escapeExcelHtml(name)}</b></td>
    <td class="label-cell" width="120">Account Tier:</td>
    <td class="value-cell" colspan="3">${escapeExcelHtml(accountTier)}</td>
  </tr>
  <tr height="22">
    <td class="label-cell">GSTIN:</td>
    <td class="value-cell" colspan="2">—</td>
    <td class="label-cell">Credit Limit:</td>
    <td class="value-cell" colspan="3">Standard Wholesale Terms</td>
  </tr>
  <tr height="22">
    <td class="label-cell">Phone / WhatsApp:</td>
    <td class="value-cell" colspan="2">${escapeExcelHtml(phone)}</td>
    <td class="label-cell">Lifetime Business:</td>
    <td class="value-cell" colspan="3"><b>₹ ${escapeExcelHtml(lifeBusiness)}</b></td>
  </tr>
  <tr height="22">
    <td class="label-cell">Email:</td>
    <td class="value-cell" colspan="2">${escapeExcelHtml(email)}</td>
    <td class="label-cell">Current Balance:</td>
    <td class="value-cell" colspan="3" style="color:#15803D;"><b>₹ ${escapeExcelHtml(outstanding)}</b></td>
  </tr>
  <tr><td colspan="7"></td></tr>

  <tr height="28">
    <th class="th-cell" width="110">Date</th>
    <th class="th-cell" width="140">Reference ID</th>
    <th class="th-cell" width="300">Transaction Description</th>
    <th class="th-cell" width="120">Debit (₹)</th>
    <th class="th-cell" width="120">Credit (₹)</th>
    <th class="th-cell" width="120">Balance (₹)</th>
    <th class="th-cell" width="100">Status</th>
  </tr>
  ${tableRowsHtml}
  <tr height="28" class="total-row">
    <td colspan="3" style="text-align:right; font-weight:bold; padding-right:10px; background-color:#FAF5E8; border-top:1.5pt solid #8A681F; border-bottom:2pt double #8A681F;">RECONCILED TOTALS:</td>
    <td class="td-num" style="color:#181512; background-color:#FAF5E8; border-top:1.5pt solid #8A681F; border-bottom:2pt double #8A681F;">₹ ${escapeHtml(lifeBusiness)}</td>
    <td class="td-num" style="color:#15803D; background-color:#FAF5E8; border-top:1.5pt solid #8A681F; border-bottom:2pt double #8A681F;">₹ ${escapeHtml(totalSettled)}</td>
    <td class="td-num" style="color:#15803D; background-color:#FAF5E8; border-top:1.5pt solid #8A681F; border-bottom:2pt double #8A681F;">₹ ${escapeHtml(outstanding)}</td>
    <td class="td-status" style="color:#15803D; background-color:#FAF5E8; border-top:1.5pt solid #8A681F; border-bottom:2pt double #8A681F;">${Number(outstanding) === 0 ? 'ALL CLEAR' : 'PENDING'}</td>
  </tr>
</table>
</body>
</html>
`;

            const blob = new Blob(['\ufeff', excelHtml], { type: 'application/vnd.ms-excel;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `DT_Brands_Ledger_${safeName}_${new Date().toISOString().slice(0,10)}.xls`;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(url);

            if (window.DT_ORDERS) {
                window.DT_ORDERS.showToast('Customer ledger exported successfully as formatted Excel statement');
            }
        },

        openInvoiceModal: function(orderId) {
            const modal = document.getElementById('orderInvoiceModal');
            if (!modal) {
                window.location.href = '/admin/orders/invoice.php?id=' + encodeURIComponent(orderId);
                return;
            }

            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            const fullPageLink = document.getElementById('invoiceModalFullPageLink');
            if (fullPageLink) fullPageLink.href = '/admin/orders/invoice.php?id=' + encodeURIComponent(order.id);

            const orderIdTitle = document.getElementById('invoiceModalOrderId');
            if (orderIdTitle) orderIdTitle.textContent = order.id;

            const invoiceAmounts = getSavedInvoiceAmounts(order);
            const taxable = invoiceAmounts.taxable;
            const gstAmount = invoiceAmounts.gst;
            const grandTotal = invoiceAmounts.total;

            const body = document.getElementById('invoiceModalBody');
            if (body) {
                body.innerHTML = `
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #8A681F; padding-bottom:12px; margin-bottom:14px; padding-right:110px; gap:12px;">
                        <div style="display:flex; align-items:center; gap:12px;">
                            <img src="/assets/images/logo.png" onerror="this.onerror=null; this.src='/assets/images/logo.png';" style="height:48px; width:auto; display:block; object-fit:contain;">
                            <div>
                                <h2 style="margin:0; font-size:16px; font-weight:800; color:#181512; line-height:1.2;">DT BRAND'S &amp; JAI HANUMAN TEX</h2>
                                <p style="margin:3px 0 0 0; font-size:10.5px; color:#64748B; line-height:1.3;">GSTIN: Not recorded</p>
                            </div>
                        </div>
                        <div style="text-align:right; flex-shrink:0;">
                            <span style="font-size:10px; font-weight:800; background:#FEF3C7; color:#705114; border:1px solid #D4AF37; padding:2px 6px; border-radius:4px; display:inline-block;">ORDER SUMMARY • NOT A TAX INVOICE</span>
                            <div style="font-size:12px; font-weight:800; color:#181512; margin-top:3px;">Invoice reference: Not assigned</div>
                            <div style="font-size:10.5px; color:#64748B;">Date: ${escapeHtml(order.date || '—')}</div>
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px;">
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:10px;">
                            <div style="font-size:10px; font-weight:800; color:#8A681F; text-transform:uppercase; margin-bottom:4px;">Billed Customer (Consignee)</div>
                            <div style="font-weight:800; font-size:12.5px; color:#181512;">${escapeHtml(order.customer)}</div>
                            <div style="font-size:11px; color:#475569;">${escapeHtml(order.firm || '')}</div>
                            <div style="font-size:11px; color:#475569;">Phone: ${escapeHtml(order.phone)}</div>
                        </div>
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:10px;">
                            <div style="font-size:10px; font-weight:800; color:#8A681F; text-transform:uppercase; margin-bottom:4px;">Payment &amp; Clearance Details</div>
                            <div style="font-weight:800; font-size:12px; color:#15803D; display:inline-flex; align-items:center; gap:5px;"><span class="dt-pulse-dot" style="display:inline-block; width:6px; height:6px; border-radius:50%; background:#15803D;"></span>Settlement: ${escapeHtml(order.payment_status || 'Unknown (not recorded)')}</div>
                            <div style="font-size:11px; color:#475569;">Mode: ${escapeHtml(order.payment_method || 'Not recorded')}</div>
                        </div>
                    </div>

                    <table style="width:100%; border-collapse:collapse; margin-bottom:14px; font-size:11.5px;">
                        <thead>
                            <tr style="background:#181512; color:#FAF5E8;">
                                <th style="padding:6px 8px; text-align:left;">Item &amp; SKU</th>
                                <th style="padding:6px 8px; text-align:center;">Qty</th>
                                <th style="padding:6px 8px; text-align:right;">Rate (<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>)</th>
                                <th style="padding:6px 8px; text-align:right;">Taxable (<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="border-bottom:1px solid #E2E8F0;">
                                <td style="padding:8px; display:flex; align-items:center; gap:8px;">
                                    <img src="/assets/images/no-image.svg" alt="" style="width:36px; height:36px; border-radius:4px; object-fit:cover; border:1px solid #E2DFD7;">
                                    <div>
                                        <strong>${escapeHtml(order.items_summary || 'Line item details not recorded')}</strong><br>
                                        <small style="color:#64748B;">SKU: ${escapeHtml(order.sku || 'Not recorded')}</small>
                                    </div>
                                </td>
                                <td style="padding:8px; text-align:center; font-weight:800;">Not recorded</td>
                                <td style="padding:8px; text-align:right;"><span style="display:inline-flex; align-items:center; justify-content:flex-end;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>—</span></td>
                                <td style="padding:8px; text-align:right; font-weight:700;"><span style="display:inline-flex; align-items:center; justify-content:flex-end;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>${formatDocumentAmount(taxable)}</span></td>
                            </tr>
                        </tbody>
                    </table>

                    <div style="display:flex; justify-content:flex-end;">
                        <div style="width:240px; background:#FAF5E8; border:1px solid #D4AF37; border-radius:6px; padding:10px; font-size:11.5px;">
                            <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                                <span>Taxable Amount:</span>
                                <strong style="display:inline-flex; align-items:center;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>${formatDocumentAmount(taxable)}</strong>
                            </div>
                            <div style="display:flex; justify-content:space-between; margin-bottom:6px; color:#475569;">
                                <span>GST (saved order amount):</span><span>${formatDocumentAmount(gstAmount)}</span>
                            </div>
                            <div style="display:flex; justify-content:space-between; margin-bottom:6px; color:#475569;">
                                <span>GST rate:</span><span>${order.gst_rate === undefined || order.gst_rate === null ? 'Not recorded' : Number(order.gst_rate) + '%'}</span>
                            </div>
                            <div style="display:flex; justify-content:space-between; border-top:1.5px solid #8A681F; padding-top:6px; font-size:13px; font-weight:800; color:#181512;">
                                <span>Grand Total:</span>
                                <span style="color:#8A681F; display:inline-flex; align-items:center;"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>${formatDocumentAmount(grandTotal)}</span>
                            </div>
                        </div>
                    </div>
                `;
            }

            modal.style.display = 'flex';
        },

        closeInvoiceModal: function() {
            const modal = document.getElementById('orderInvoiceModal');
            if (modal) modal.style.display = 'none';
        },

        openPackingSlipModal: function(orderId) {
            const modal = document.getElementById('orderPackingSlipModal');
            if (!modal) {
                window.location.href = '/admin/orders/packing-slip.php?id=' + encodeURIComponent(orderId);
                return;
            }

            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            const fullPageLink = document.getElementById('packingModalFullPageLink');
            if (fullPageLink) fullPageLink.href = '/admin/orders/packing-slip.php?id=' + encodeURIComponent(order.id);

            const orderIdTitle = document.getElementById('packingModalOrderId');
            if (orderIdTitle) orderIdTitle.textContent = order.id;

            const body = document.getElementById('packingModalBody');
            if (body) {
                body.innerHTML = `
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #8A681F; padding-bottom:12px; margin-bottom:14px; padding-right:110px; gap:12px;">
                        <div>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <h2 style="margin:0; font-size:18px; font-weight:800; color:#181512; letter-spacing:0.02em;">PACKING SLIP</h2>
                                <span style="font-size:9.5px; font-weight:800; background:#FAF5E8; color:#8A681F; border:1px solid #D4AF37; padding:1px 6px; border-radius:3px;">ORDER PACKING LIST</span>
                            </div>
                            <p style="margin:3px 0 0 0; font-size:11px; color:#64748B;">Order details from the saved record</p>
                        </div>
                        <div style="text-align:right; flex-shrink:0;">
                            <div style="font-size:13px; font-weight:800; color:#8A681F;">ORDER #${escapeHtml(order.id)}</div>
                            <div style="font-size:10.5px; color:#64748B;">Manifest box: Not recorded</div>
                            <div style="font-size:10.5px; color:#64748B;">Date: ${escapeHtml(order.date || '—')}</div>
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px;">
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:10px;">
                            <div style="font-size:10px; font-weight:800; color:#8A681F; text-transform:uppercase; margin-bottom:4px;">1. Billed Customer &amp; Firm</div>
                            <div style="font-weight:800; font-size:13px; color:#181512;">${escapeHtml(order.customer)}</div>
                            <div style="font-size:11.5px; color:#475569; margin-top:2px;">${escapeHtml(order.firm || '')}</div>
                            <div style="margin-top:6px;"><span style="font-size:9.5px; color:#64748B; font-weight:700;">Order channel: ${escapeHtml(order.channel || order.customer_type || 'Not recorded')}</span></div>
                        </div>
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:10px;">
                            <div style="font-size:10px; font-weight:800; color:#8A681F; text-transform:uppercase; margin-bottom:4px;">2. Shipping Destination</div>
                            <div style="font-weight:800; font-size:12px; color:#181512;">Consignee: ${escapeHtml(order.customer)}</div>
                            <div style="font-size:11px; color:#475569;">${escapeHtml((order.address && order.address.shipping) ? order.address.shipping : 'Shipping address not recorded')}</div>
                            <div style="font-size:11px; font-weight:700; color:#8A681F; margin-top:3px;">Contact No: ${escapeHtml(order.phone)}</div>
                        </div>
                    </div>

                    <table style="width:100%; border-collapse:collapse; margin-bottom:14px; font-size:11.5px;">
                        <thead>
                            <tr style="background:#181512; color:#FAF5E8;">
                                <th style="padding:6px 8px; text-align:center; width:30px;">#</th>
                                <th style="padding:6px 8px; text-align:left;">Item Details &amp; Color</th>
                                <th style="padding:6px 8px; text-align:center;">Packed Qty</th>
                                <th style="padding:6px 8px; text-align:center;">QC Verification</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="border-bottom:1px solid #E2E8F0;">
                                <td style="padding:8px; text-align:center; font-weight:700;">1</td>
                                <td style="padding:8px; display:flex; align-items:center; gap:8px;">
                                    <img src="/assets/images/no-image.svg" alt="" style="width:36px; height:36px; border-radius:4px; object-fit:cover; border:1px solid #E2DFD7;">
                                    <div>
                                        <strong>${escapeHtml(order.items_summary || 'Line item details not recorded')}</strong><br>
                                        <small style="color:#64748B;">SKU: ${escapeHtml(order.sku || 'Not recorded')}</small>
                                    </div>
                                </td>
                                <td style="padding:8px; text-align:center; font-weight:800; font-size:13px; color:#181512;">Not recorded</td>
                                <td style="padding:8px; text-align:center;"><span style="font-size:10px; font-weight:700; color:#64748B;">Not recorded</span></td>
                            </tr>
                        </tbody>
                    </table>

                    <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; padding:8px 12px; font-size:11px; color:#64748B; display:flex; justify-content:space-between; align-items:center;">
                        <div>Carrier: <strong>${escapeHtml(order.shipping || 'Not recorded')}</strong> (Tracking: ${escapeHtml(order.tracking || 'Not recorded')})</div>
                        <div style="font-weight:700; color:#64748B;">QC status: ${escapeHtml(order.qc_status || 'Not recorded')}</div>
                    </div>
                `;
            }

            modal.style.display = 'flex';
        },

        closePackingSlipModal: function() {
            const modal = document.getElementById('orderPackingSlipModal');
            if (modal) modal.style.display = 'none';
        },

        downloadInvoiceExcel: function(orderId) {
            orderId = orderId || document.getElementById('invoiceModalOrderId')?.textContent || '';
            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            const invoiceAmounts = getSavedInvoiceAmounts(order);
            const taxable = invoiceAmounts.taxable;
            const gstAmount = invoiceAmounts.gst;
            const total = invoiceAmounts.total;

            const excelContent = `
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head><meta charset="utf-8"><!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Order Summary</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head>
<body>
<table border="1">
    <tr><th colspan="5" style="background:#8A681F; color:#FFFFFF; font-size:16px; height:36px; text-align:center;">DT BRAND'S &amp; JAI HANUMAN TEX — ORDER SUMMARY (NOT A TAX INVOICE)</th></tr>
    <tr><td colspan="5" style="text-align:center; font-size:11px; color:#64748B;">GSTIN: Not recorded</td></tr>
    <tr><td><strong>Invoice reference:</strong></td><td colspan="2">Not assigned</td><td><strong>Date:</strong></td><td>${escapeExcelHtml(order.date || 'Not recorded')}</td></tr>
    <tr><td><strong>Customer Name:</strong></td><td colspan="2">${escapeExcelHtml(order.customer)}${order.firm ? ' (' + escapeExcelHtml(order.firm) + ')' : ''}</td><td><strong>Phone:</strong></td><td>${escapeExcelHtml(order.phone)}</td></tr>
    <tr style="background:#181512; color:#FAF5E8;"><th>#</th><th>Item Description &amp; SKU</th><th>Qty</th><th>Unit Rate (INR)</th><th>Taxable Amount (INR)</th></tr>
    <tr><td style="text-align:center;">1</td><td>${escapeExcelHtml(order.items_summary || 'Line item details not recorded')}</td><td style="text-align:center;">${escapeExcelHtml(order.items_count || 'Not recorded')}</td><td style="text-align:right;">${formatDocumentAmount(total)}</td><td style="text-align:right;">${formatDocumentAmount(taxable)}</td></tr>
    <tr><td colspan="4" style="text-align:right; font-weight:bold;">Taxable Subtotal:</td><td style="text-align:right; font-weight:bold;">₹ ${formatDocumentAmount(taxable)}</td></tr>
    <tr><td colspan="4" style="text-align:right;">GST (saved order amount):</td><td style="text-align:right;">${formatDocumentAmount(gstAmount)}</td></tr>
    <tr><td colspan="4" style="text-align:right;">GST rate:</td><td style="text-align:right;">${order.gst_rate === undefined || order.gst_rate === null ? 'Not recorded' : Number(order.gst_rate) + '%'}</td></tr>
    <tr style="background:#FAF5E8;"><td colspan="4" style="text-align:right; font-weight:bold; font-size:14px; color:#8A681F;">GRAND TOTAL (INR):</td><td style="text-align:right; font-weight:bold; font-size:14px; color:#8A681F;">₹ ${formatDocumentAmount(total)}</td></tr>
    <tr><td colspan="5" style="font-size:10px; color:#64748B;">Payment Status: ${escapeExcelHtml(order.payment_status)} via ${escapeExcelHtml(order.payment)} • Order channel: ${escapeExcelHtml(order.channel || order.customer_type || 'Not recorded')}</td></tr>
</table>
</body>
</html>`;

            const blob = new Blob(['\ufeff', excelContent], { type: 'application/vnd.ms-excel;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `DT_Brands_Tax_Invoice_${escapeHtml(order.id)}_${new Date().toISOString().slice(0,10)}.xls`;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(url);

            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Order Summary spreadsheet downloaded.');
        },

        downloadInvoicePDF: function(orderId) {
            orderId = orderId || document.getElementById('invoiceModalOrderId')?.textContent || '';
            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            const invoiceAmounts = getSavedInvoiceAmounts(order);
            const taxable = invoiceAmounts.taxable;
            const gstAmount = invoiceAmounts.gst;
            const total = invoiceAmounts.total;

            // Hidden iframe for direct download without opening new tabs/windows
            let iframe = document.getElementById('dt-direct-pdf-iframe');
            if (iframe) iframe.remove();
            
            iframe = document.createElement('iframe');
            iframe.id = 'dt-direct-pdf-iframe';
            iframe.style.position = 'fixed';
            iframe.style.top = '-9999px';
            iframe.style.left = '-9999px';
            iframe.style.width = '1px';
            iframe.style.height = '1px';
            iframe.style.opacity = '0';
            iframe.style.border = 'none';
            document.body.appendChild(iframe);

            const doc = iframe.contentWindow.document;
            doc.open();
            doc.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Order Summary #${escapeHtml(order.id)} — DT Brand's</title>
                    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
                    <style>
                        @page { size: A4; margin: 15mm; }
                        body { font-family:'Plus Jakarta Sans',sans-serif; margin:0; padding:20px; color:#181512; }
                        table { width:100%; border-collapse:collapse; margin:16px 0; font-size:12px; }
                        th { background:#181512; color:#FAF5E8; padding:8px 10px; text-align:left; }
                        td { padding:8px 10px; border-bottom:1px solid #E2E8F0; }
                    </style>
                </head>
                <body>
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #8A681F; padding-bottom:14px;">
                        <div style="display:flex; align-items:center; gap:12px;">
                            <img src="/assets/images/logo.png" onerror="this.onerror=null; this.src='/assets/images/logo.png';" style="height:48px; width:auto;">
                            <div>
                                <h2 style="margin:0; font-size:18px; font-weight:800;">DT BRAND'S &amp; JAI HANUMAN TEX</h2>
                                <p style="margin:2px 0 0 0; font-size:11px; color:#64748B;">GSTIN: Not recorded</p>
                            </div>
                        </div>
                        <div style="text-align:right;">
                            <span style="font-size:11px; font-weight:800; background:#FEF3C7; color:#705114; border:1px solid #D4AF37; padding:2px 6px; border-radius:4px;">ORDER SUMMARY • NOT A TAX INVOICE</span>
                            <div style="font-size:13px; font-weight:800; color:#181512; margin-top:4px;">Invoice reference: Not assigned</div>
                            <div style="font-size:11px; color:#64748B;">Date: ${escapeHtml(order.date)}</div>
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:16px;">
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px;">
                            <div style="font-size:10px; font-weight:800; color:#8A681F; text-transform:uppercase;">Billed Consignee</div>
                            <div style="font-weight:800; font-size:14px; margin-top:2px;">${escapeHtml(order.customer)}</div>
                            <div style="font-size:12px; color:#475569;">${escapeHtml(order.firm || '')}</div>
                            <div style="font-size:11.5px; color:#475569;">Contact: ${escapeHtml(order.phone)}</div>
                        </div>
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px;">
                            <div style="font-size:10px; font-weight:800; color:#8A681F; text-transform:uppercase; margin-bottom:4px;">Payment &amp; Clearance</div>
                            <div style="font-weight:800; font-size:13px; color:#15803D; margin-top:2px; display:inline-flex; align-items:center; gap:5px;"><span class="dt-pulse-dot" style="display:inline-block; width:6px; height:6px; border-radius:50%; background:#15803D;"></span>Status: ${escapeHtml(order.payment_status)}</div>
                            <div style="font-size:12px; color:#475569;">Mode: ${escapeHtml(order.payment)}</div>
                            <div style="font-size:11.5px; color:#475569;">Payment reference: ${escapeHtml(order.payment_ref || 'Not recorded')}</div>
                        </div>
                    </div>

                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Item &amp; Description</th>
                                <th style="text-align:center;">Qty</th>
                                <th style="text-align:right;">Unit Rate (<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>)</th>
                                <th style="text-align:right;">Taxable Total (<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>1</td>
                                <td><strong>${escapeHtml(order.items_summary || 'Line item details not recorded')}</strong><br><small style="color:#64748B;">SKU: ${escapeHtml(order.sku || 'SKU not recorded')} • ${escapeHtml(order.variant || 'Variant not recorded')}</small></td>
                                <td style="text-align:center; font-weight:800;">${escapeHtml(order.items_count || 'Not recorded')}</td>
                                <td style="text-align:right;"><span style="display:inline-flex; align-items:center; justify-content:flex-end;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>—</span></td>
                                <td style="text-align:right; font-weight:700;"><span style="display:inline-flex; align-items:center; justify-content:flex-end;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>${formatDocumentAmount(taxable)}</span></td>
                            </tr>
                        </tbody>
                    </table>

                    <div style="display:flex; justify-content:flex-end;">
                        <div style="width:260px; background:#FAF5E8; border:1px solid #D4AF37; border-radius:6px; padding:12px; font-size:12px;">
                            <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                                <span>Taxable Amount:</span>
                                <strong style="display:inline-flex; align-items:center;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>${formatDocumentAmount(taxable)}</strong>
                            </div>
                            <div style="display:flex; justify-content:space-between; margin-bottom:6px; color:#475569;">
                                <span>GST (saved order amount):</span><span>${formatDocumentAmount(gstAmount)}</span>
                            </div>
                            <div style="display:flex; justify-content:space-between; margin-bottom:6px; color:#475569;">
                                <span>GST rate:</span><span>${order.gst_rate === undefined || order.gst_rate === null ? 'Not recorded' : Number(order.gst_rate) + '%'}</span>
                            </div>
                            <div style="display:flex; justify-content:space-between; border-top:1.5px solid #8A681F; padding-top:6px; font-size:14px; font-weight:800; color:#181512;">
                                <span>Grand Total:</span>
                                <span style="color:#8A681F; display:inline-flex; align-items:center;"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>${total.toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2})}</span>
                            </div>
                        </div>
                    </div>

                    <div style="margin-top:24px; border-top:1px solid #E2DFD7; padding-top:12px; font-size:10.5px; color:#64748B; display:flex; justify-content:space-between;">
                        <div>Order summary • Seller tax details and invoice reference are not configured here</div>
                    </div>
                </body>
                </html>
            `);
            doc.close();

            setTimeout(() => {
                try {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                } catch (e) {
                    console.error(e);
                }
            }, 250);

            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Order Summary print dialog opened.');
        },

        downloadPackingSlipExcel: function(orderId) {
            orderId = orderId || document.getElementById('packingModalOrderId')?.textContent || '';
            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            const excelContent = `
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head><meta charset="utf-8"><!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Packing Slip</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head>
<body>
<table border="1">
    <tr><th colspan="5" style="background:#8A681F; color:#FFFFFF; font-size:16px; height:36px; text-align:center;">ORDER PACKING SUMMARY</th></tr>
    <tr><td colspan="5" style="text-align:center; font-size:11px; color:#64748B;">Order packing summary • dispatch and QC details are not recorded here</td></tr>
    <tr><td><strong>Order ID:</strong></td><td>${escapeExcelHtml(order.id)}</td><td><strong>Manifest Box:</strong></td><td colspan="2">Not recorded (Date: ${escapeExcelHtml(order.date || 'Not recorded')})</td></tr>
    <tr><td><strong>1. Billed Customer &amp; Firm:</strong></td><td colspan="2">${escapeExcelHtml(order.customer)}${order.firm ? ' (' + escapeExcelHtml(order.firm) + ')' : ''}</td><td><strong>Account Type:</strong></td><td>Order channel: ${escapeExcelHtml(order.channel || order.customer_type || 'Not recorded')}</td></tr>
    <tr><td><strong>2. Shipping Destination (Godown):</strong></td><td colspan="2">${escapeExcelHtml((order.address && order.address.shipping) ? order.address.shipping : 'Shipping address not recorded')}</td><td><strong>Contact Phone:</strong></td><td>${escapeExcelHtml(order.phone)}</td></tr>
    <tr style="background:#181512; color:#FAF5E8;"><th>#</th><th>Item Details &amp; SKU</th><th>Color / Specs</th><th>Packed Qty</th><th>QC Verification</th></tr>
    <tr><td style="text-align:center;">1</td><td>${escapeExcelHtml(order.items_summary || 'Line item details not recorded')}</td><td>Not recorded</td><td style="text-align:center; font-weight:bold;">Not recorded</td><td style="text-align:center;">Not recorded</td></tr>
    <tr><td colspan="3" style="text-align:right; font-weight:bold;">TOTAL PACKED QUANTITY:</td><td colspan="2" style="font-weight:bold; font-size:13px; color:#64748B;">Not recorded</td></tr>
    <tr><td colspan="5" style="font-size:10px; color:#64748B;">Carrier: ${escapeExcelHtml(order.shipping || 'Not assigned')} (Tracking: ${escapeExcelHtml(order.tracking || 'Not recorded')}) • QC status: Not recorded</td></tr>
</table>
</body>
</html>`;

            const blob = new Blob(['\ufeff', excelContent], { type: 'application/vnd.ms-excel;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `DT_Brands_Packing_Slip_${escapeHtml(order.id)}_${new Date().toISOString().slice(0,10)}.xls`;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(url);

            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Warehouse Packing Slip Excel downloaded successfully!');
        },

        downloadPackingSlipPDF: function(orderId) {
            orderId = orderId || document.getElementById('packingModalOrderId')?.textContent || '';
            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            // Hidden iframe for direct download without opening new tabs/windows
            let iframe = document.getElementById('dt-direct-pdf-iframe');
            if (iframe) iframe.remove();
            
            iframe = document.createElement('iframe');
            iframe.id = 'dt-direct-pdf-iframe';
            iframe.style.position = 'fixed';
            iframe.style.top = '-9999px';
            iframe.style.left = '-9999px';
            iframe.style.width = '1px';
            iframe.style.height = '1px';
            iframe.style.opacity = '0';
            iframe.style.border = 'none';
            document.body.appendChild(iframe);

            const doc = iframe.contentWindow.document;
            doc.open();
            doc.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Packing Slip #${escapeHtml(order.id)} — DT Brand's</title>
                    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
                    <style>
                        @page { size: A4; margin: 15mm; }
                        body { font-family:'Plus Jakarta Sans',sans-serif; margin:0; padding:20px; color:#181512; }
                        table { width:100%; border-collapse:collapse; margin:16px 0; font-size:12px; }
                        th { background:#181512; color:#FAF5E8; padding:8px 10px; text-align:left; }
                        td { padding:8px 10px; border-bottom:1px solid #E2E8F0; }
                    </style>
                </head>
                <body>
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #8A681F; padding-bottom:14px;">
                        <div>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <h2 style="margin:0; font-size:18px; font-weight:800;">PACKING SLIP</h2>
                                <span style="font-size:10px; font-weight:800; background:#FAF5E8; color:#8A681F; border:1px solid #D4AF37; padding:2px 6px; border-radius:4px;">ORDER PACKING SUMMARY</span>
                            </div>
                            <p style="margin:3px 0 0 0; font-size:11px; color:#64748B;">Dispatch and QC details are not recorded in this summary</p>
                        </div>
                        <div style="text-align:right;">
                            <div style="font-size:14px; font-weight:800; color:#8A681F;">ORDER #${escapeHtml(order.id)}</div>
                            <div style="font-size:11px; color:#64748B;">Manifest Box: <strong>Not recorded</strong></div>
                            <div style="font-size:11px; color:#64748B;">Date: ${escapeHtml(order.date)}</div>
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:16px;">
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px;">
                            <div style="font-size:10px; font-weight:800; color:#8A681F; text-transform:uppercase;">1. Billed Customer &amp; Firm</div>
                            <div style="font-weight:800; font-size:14px; margin-top:2px;">${escapeHtml(order.customer)}</div>
                            <div style="font-size:12px; color:#475569;">${escapeHtml(order.firm || '')}</div>
                            <div style="margin-top:6px;"><span style="font-size:9.5px; background:#DCFCE7; color:#15803D; border:1px solid #86EFAC; padding:1px 5px; border-radius:3px; font-weight:700;">Order channel: ${escapeHtml(order.channel || order.customer_type || 'Not recorded')}</span></div>
                        </div>
                        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px;">
                            <div style="font-size:10px; font-weight:800; color:#8A681F; text-transform:uppercase;">2. Shipping Destination (Godown)</div>
                            <div style="font-weight:800; font-size:13px; margin-top:2px;">Consignee: ${escapeHtml(order.customer)}</div>
                            <div style="font-size:12px; color:#475569;">Shipping address not recorded</div>
                            <div style="font-size:11.5px; font-weight:700; color:#8A681F; margin-top:3px;">Contact No: ${escapeHtml(order.phone)}</div>
                        </div>
                    </div>

                    <table>
                        <thead>
                            <tr>
                                <th style="width:30px; text-align:center;">#</th>
                                <th>Item Details &amp; Color</th>
                                <th style="text-align:center;">Packed Qty</th>
                                <th style="text-align:center;">QC Verification</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td style="text-align:center;">1</td>
                                <td><strong>${escapeHtml(order.items_summary || 'Line item details not recorded')}</strong><br><small style="color:#64748B;">SKU: ${escapeHtml(order.sku || 'SKU not recorded')} • ${escapeHtml(order.variant || 'Variant not recorded')}</small></td>
                                <td style="text-align:center; font-weight:800; font-size:13px;">Not recorded</td>
                                <td style="text-align:center;"><span style="font-size:10px; font-weight:700; color:#64748B;">Not recorded</span></td>
                            </tr>
                        </tbody>
                    </table>

                    <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; padding:10px 14px; font-size:11.5px; color:#64748B; display:flex; justify-content:space-between; align-items:center;">
                        <div>Carrier: <strong>${escapeHtml(order.shipping || 'Not assigned')}</strong> (Tracking: ${escapeHtml(order.tracking || 'Not recorded')})</div>
                        <div style="font-weight:700; color:#64748B;">QC verification: Not recorded</div>
                    </div>

                    <div style="margin-top:24px; border-top:1px solid #E2DFD7; padding-top:12px; font-size:10.5px; color:#64748B; display:flex; justify-content:space-between;">
                        <div>Order packing summary • Warehouse and dispatch details not recorded</div>
                    </div>
                </body>
                </html>
            `);
            doc.close();

            setTimeout(() => {
                try {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                } catch (e) {
                    console.error(e);
                }
            }, 250);

            if (window.DT_ORDERS) window.DT_ORDERS.showToast('Warehouse Packing Slip PDF initiated directly!');
        },

        openShippingLabelModal: function(orderId) {
            const modal = document.getElementById('orderShippingLabelModal');
            if (!modal) {
                window.location.href = '/admin/orders/shipping-label.php?id=' + encodeURIComponent(orderId);
                return;
            }

            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            const fullPageLink = document.getElementById('shippingLabelModalFullPageLink');
            if (fullPageLink) fullPageLink.href = '/admin/orders/shipping-label.php?id=' + encodeURIComponent(order.id);

            const orderIdTitle = document.getElementById('shippingLabelOrderIdTitle');
            if (orderIdTitle) orderIdTitle.textContent = order.id;

            const modalOrderId = document.getElementById('shippingLabelModalOrderId');
            if (modalOrderId) modalOrderId.textContent = order.id;

            const body = document.getElementById('shippingLabelModalBody');
            if (body) {
                const shippingAddr = (order.address && order.address.shipping) ? order.address.shipping : 'Shipping address not recorded';
                const itemSummary = escapeHtml(order.items_summary || 'Line item details not recorded');
                const sizeVal = escapeHtml(order.size || 'Not recorded');
                const skuVal = escapeHtml(order.sku || 'Not recorded');
                const qtyVal = escapeHtml(order.items_count || 'Not recorded');

                body.innerHTML = `
                    <div class="dt-shipping-label-card" style="max-width:440px; margin:0 auto; background:#FFFFFF; border:2.5px solid #181512; border-radius:8px; padding:16px 20px; font-family:'Plus Jakarta Sans', sans-serif; box-sizing:border-box;">
                        <!-- Header Block -->
                        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #181512; padding-bottom:8px; margin-bottom:10px;">
                            <div>
                                <div style="font-size:16px; font-weight:900; letter-spacing:0.3px; color:#181512; line-height:1.2;">${escapeHtml(String(order.shipping || 'CARRIER NOT ASSIGNED').toUpperCase())}</div>
                                <div style="font-size:9.5px; font-weight:700; color:#64748B; text-transform:uppercase; letter-spacing:0.5px; margin-top:2px;">Carrier and dispatch service details</div>
                            </div>
                            <div style="text-align:right;">
                                <span style="font-size:10.5px; font-weight:800; border:2px solid #181512; padding:3px 10px; border-radius:4px; background:#181512; color:#FFFFFF; letter-spacing:0.5px; display:inline-block;">${escapeHtml(String(order.payment_status || 'unknown').toUpperCase())}</span>
                            </div>
                        </div>

                        <!-- No barcode is generated without a carrier-issued barcode value. -->
                        <div style="text-align:center; padding:8px 0; color:#64748B; font-size:11px;">Carrier barcode: Not recorded</div>
                            <div style="font-family:monospace; font-weight:800; font-size:14.5px; letter-spacing:5px; color:#181512; margin-top:4px;">AWB: ${escapeHtml(order.tracking || 'Not assigned')}</div>
                        </div>

                        <!-- Consignee Delivery Destination -->
                        <div style="border-top:2px solid #181512; border-bottom:2px solid #181512; padding:8px 0; margin-bottom:8px; font-size:12px; line-height:1.4;">
                            <div style="font-size:9px; font-weight:800; text-transform:uppercase; color:#64748B; letter-spacing:0.5px; margin-bottom:2px;">DELIVER TO (CONSIGNEE):</div>
                            <div style="font-size:14px; font-weight:800; color:#181512; margin-bottom:2px;">${escapeHtml(order.customer)}</div>
                            <div style="color:#334155; font-size:11.5px;">${escapeHtml(shippingAddr)}</div>
                        </div>

                        <!-- Product SKU & Size Table (Meesho Marketplace Format) -->
                        <table style="width:100%; border-collapse:collapse; margin-bottom:8px; font-size:11px;">
                            <thead>
                                <tr style="background:#FAF8F4; border:1px solid #E2DFD7; text-align:left; color:#475569;">
                                    <th style="padding:4px 6px; font-weight:800;">ITEM / SKU</th>
                                    <th style="padding:4px 6px; font-weight:800; text-align:center;">SIZE</th>
                                    <th style="padding:4px 6px; font-weight:800; text-align:center;">QTY</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr style="border-bottom:1px solid #E2DFD7;">
                                    <td style="padding:5px 6px;">
                                        <div style="font-weight:800; color:#181512;">${itemSummary}</div>
                                        <div style="font-size:9.5px; color:#64748B; font-family:monospace;">SKU: ${skuVal}</div>
                                    </td>
                                    <td style="padding:5px 6px; text-align:center; font-weight:800; color:#8A681F; white-space:nowrap;">
                                        ${sizeVal}
                                    </td>
                                    <td style="padding:5px 6px; text-align:center; font-weight:900; color:#181512;">
                                        ${qtyVal}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <!-- Order Reference & QC Verification -->
                        <div style="display:flex; justify-content:space-between; align-items:center; font-size:11px; color:#475569; border-top:1px solid #E2DFD7; padding-top:6px; font-weight:700;">
                            <div>Order Reference: <strong style="color:#181512;">${escapeHtml(order.id)}</strong></div>
                            <div style="border:1px solid #181512; padding:2px 8px; border-radius:3px; color:#181512; font-weight:800; font-size:9.5px; text-align:center;">
                                QC: ${escapeHtml(order.qc_status || 'Not recorded')}
                            </div>
                        </div>
                    </div>
                `;
            }

            modal.style.display = 'flex';
        },

        closeShippingLabelModal: function() {
            const modal = document.getElementById('orderShippingLabelModal');
            if (modal) modal.style.display = 'none';
        },

        printShippingLabelDirect: function(orderId) {
            orderId = orderId || document.getElementById('shippingLabelModalOrderId')?.textContent || '';
            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            let iframe = document.getElementById('dtDirectPrintIframe');
            if (!iframe) {
                iframe = document.createElement('iframe');
                iframe.id = 'dtDirectPrintIframe';
                iframe.style.position = 'fixed';
                iframe.style.right = '0';
                iframe.style.bottom = '0';
                iframe.style.width = '0';
                iframe.style.height = '0';
                iframe.style.border = 'none';
                document.body.appendChild(iframe);
            }

            const shippingAddr = (order.address && order.address.shipping) ? order.address.shipping : 'Shipping address not recorded';
                const itemSummary = escapeHtml(order.items_summary || 'Line item details not recorded');
                const sizeVal = escapeHtml(order.size || 'Not recorded');
                const skuVal = escapeHtml(order.sku || 'Not recorded');
                const qtyVal = escapeHtml(order.items_count || 'Not recorded');

            const doc = iframe.contentWindow.document;
            doc.open();
            doc.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Shipping Label ${escapeHtml(order.id)}</title>
                    <style>
                        @page { 
                            size: auto; 
                            margin: 6mm 8mm; 
                        }
                        * { box-sizing: border-box; }
                        html, body { 
                            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, Arial, sans-serif; 
                            margin: 0; 
                            padding: 0; 
                            width: 100%;
                            background: #FFF; 
                            color: #000; 
                            -webkit-print-color-adjust: exact !important; 
                            print-color-adjust: exact !important; 
                        }
                        .dt-shipping-label-card { 
                            width: 100% !important; 
                            max-width: 100% !important; 
                            min-width: 100% !important;
                            margin: 0 auto !important; 
                            background: #FFF !important; 
                            border: 2.5px solid #181512 !important; 
                            border-radius: 8px !important; 
                            padding: 16px 20px !important; 
                            box-sizing: border-box !important; 
                            -webkit-print-color-adjust: exact !important; 
                            print-color-adjust: exact !important; 
                        }
                    </style>
                </head>
                <body>
                    <div class="dt-shipping-label-card">
                        <!-- Header Block -->
                        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #181512; padding-bottom:8px; margin-bottom:10px;">
                            <div>
                                <div style="font-size:16px; font-weight:900; letter-spacing:0.3px; color:#181512; line-height:1.2;">${escapeHtml(String(order.shipping || 'CARRIER NOT ASSIGNED').toUpperCase())}</div>
                                <div style="font-size:9.5px; font-weight:700; color:#64748B; text-transform:uppercase; letter-spacing:0.5px; margin-top:2px;">Carrier and dispatch service details</div>
                            </div>
                            <div style="text-align:right;">
                                <span style="font-size:10.5px; font-weight:800; border:2px solid #181512; padding:3px 10px; border-radius:4px; background:#181512; color:#FFFFFF; letter-spacing:0.5px; display:inline-block;">${escapeHtml(String(order.payment_status || 'unknown').toUpperCase())}</span>
                            </div>
                        </div>

                        <!-- Barcode Section -->
                        <div style="text-align:center; padding:4px 0 6px 0; width:100%;">
                            <svg viewBox="0 0 450 50" width="100%" height="50" style="display:block; margin:0 auto; width:100%;" preserveAspectRatio="none">
                                <rect x="0" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="7" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="13" y="0" width="5" height="50" fill="#000000"/>
                                <rect x="21" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="27" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="37" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="43" y="0" width="8" height="50" fill="#000000"/>
                                <rect x="54" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="61" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="67" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="77" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="84" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="90" y="0" width="8" height="50" fill="#000000"/>
                                <rect x="101" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="107" y="0" width="5" height="50" fill="#000000"/>
                                <rect x="115" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="122" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="132" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="138" y="0" width="5" height="50" fill="#000000"/>
                                <rect x="146" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="152" y="0" width="8" height="50" fill="#000000"/>
                                <rect x="163" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="170" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="176" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="186" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="192" y="0" width="5" height="50" fill="#000000"/>
                                <rect x="200" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="207" y="0" width="8" height="50" fill="#000000"/>
                                <rect x="218" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="224" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="234" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="241" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="247" y="0" width="8" height="50" fill="#000000"/>
                                <rect x="258" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="265" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="271" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="281" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="288" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="294" y="0" width="8" height="50" fill="#000000"/>
                                <rect x="305" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="312" y="0" width="5" height="50" fill="#000000"/>
                                <rect x="320" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="326" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="336" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="343" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="349" y="0" width="8" height="50" fill="#000000"/>
                                <rect x="360" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="366" y="0" width="5" height="50" fill="#000000"/>
                                <rect x="374" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="381" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="391" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="397" y="0" width="5" height="50" fill="#000000"/>
                                <rect x="405" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="412" y="0" width="8" height="50" fill="#000000"/>
                                <rect x="423" y="0" width="3" height="50" fill="#000000"/>
                                <rect x="429" y="0" width="7" height="50" fill="#000000"/>
                                <rect x="439" y="0" width="4" height="50" fill="#000000"/>
                                <rect x="445" y="0" width="5" height="50" fill="#000000"/>
                            </svg>
                            <div style="font-family:monospace; font-weight:800; font-size:14.5px; letter-spacing:5px; color:#181512; margin-top:4px;">AWB: ${escapeHtml(order.tracking || 'Not assigned')}</div>
                        </div>

                        <!-- Consignee Delivery Destination -->
                        <div style="border-top:2px solid #181512; border-bottom:2px solid #181512; padding:8px 0; margin-bottom:8px; font-size:12px; line-height:1.4;">
                            <div style="font-size:9px; font-weight:800; text-transform:uppercase; color:#64748B; letter-spacing:0.5px; margin-bottom:2px;">DELIVER TO (CONSIGNEE):</div>
                            <div style="font-size:14px; font-weight:800; color:#181512; margin-bottom:2px;">${escapeHtml(order.customer)}</div>
                            <div style="color:#334155; font-size:11.5px;">${escapeHtml(shippingAddr)}</div>
                        </div>

                        <!-- Product SKU & Size Table (Meesho Marketplace Format) -->
                        <table style="width:100%; border-collapse:collapse; margin-bottom:8px; font-size:11px;">
                            <thead>
                                <tr style="background:#FAF8F4; border:1px solid #E2DFD7; text-align:left; color:#475569;">
                                    <th style="padding:4px 6px; font-weight:800;">ITEM / SKU</th>
                                    <th style="padding:4px 6px; font-weight:800; text-align:center;">SIZE</th>
                                    <th style="padding:4px 6px; font-weight:800; text-align:center;">QTY</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr style="border-bottom:1px solid #E2DFD7;">
                                    <td style="padding:5px 6px;">
                                        <div style="font-weight:800; color:#181512;">${itemSummary}</div>
                                        <div style="font-size:9.5px; color:#64748B; font-family:monospace;">SKU: ${skuVal}</div>
                                    </td>
                                    <td style="padding:5px 6px; text-align:center; font-weight:800; color:#8A681F; white-space:nowrap;">
                                        ${sizeVal}
                                    </td>
                                    <td style="padding:5px 6px; text-align:center; font-weight:900; color:#181512;">
                                        ${qtyVal}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <!-- Order Reference & QC Verification -->
                        <div style="display:flex; justify-content:space-between; align-items:center; font-size:11px; color:#475569; border-top:1px solid #E2DFD7; padding-top:6px; font-weight:700;">
                            <div>Order Reference: <strong style="color:#181512;">${escapeHtml(order.id)}</strong></div>
                            <div style="border:1px solid #181512; padding:2px 8px; border-radius:3px; color:#181512; font-weight:800; font-size:9.5px; text-align:center;">
                                QC: ${escapeHtml(order.qc_status || 'Not recorded')}
                            </div>
                        </div>
                    </div>
                </body>
                </html>
            `);
            doc.close();

            setTimeout(() => {
                try {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                } catch (e) {
                    console.error(e);
                }
            }, 250);

            if (window.DT_ORDERS) window.DT_ORDERS.showToast(`Printing shipping label for ${escapeHtml(order.id)}`);
        },

        switchDocTab: function(tabName) {
            const orderId = document.getElementById('shippingLabelModalOrderId')?.textContent || '';
            const order = findSavedOrder(orderId);
            if (!order) { notifyMissingSavedOrder('This action'); return; }

            const tabShipping = document.getElementById('tabBtnShippingLabel');
            const tabPacking = document.getElementById('tabBtnPackingSlip');
            const body = document.getElementById('shippingLabelModalBody');
            const footerNote = document.getElementById('shippingLabelFooterNote');
            const printBtnText = document.getElementById('shippingLabelDirectPrintBtnText');
            const printBtn = document.getElementById('shippingLabelDirectPrintBtn');

            if (tabName === 'packing') {
                if (tabShipping) {
                    tabShipping.style.background = '#F1F5F9';
                    tabShipping.style.color = '#64748B';
                    tabShipping.style.borderColor = '#CBD5E1';
                    tabShipping.style.fontWeight = '700';
                }
                if (tabPacking) {
                    tabPacking.style.background = '#FFFFFF';
                    tabPacking.style.color = '#B45309';
                    tabPacking.style.borderColor = '#FCD34D';
                    tabPacking.style.fontWeight = '800';
                }
                if (footerNote) footerNote.textContent = 'Packing details are based on the saved order record.';
                if (printBtnText) printBtnText.textContent = 'Print Packing Manifest';
                if (printBtn) printBtn.onclick = () => window.DT_ORDER_VIEW.printPackingSlipDirect(order.id);

                if (body) {
                    body.innerHTML = `
                        <div style="border:1.5px solid #E2DFD7; border-radius:8px; padding:16px; background:#FFFFFF; font-family:'Plus Jakarta Sans', sans-serif;">
                            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #8A681F; padding-bottom:10px; margin-bottom:12px;">
                                <div>
                                    <h3 style="margin:0; font-size:15px; font-weight:800; color:#181512;">WAREHOUSE PACKING MANIFEST</h3>
                                    <p style="margin:2px 0 0 0; font-size:10.5px; color:#64748B;">QC status: Not recorded</p>
                                </div>
                                <div style="text-align:right;">
                                    <span style="font-size:10px; font-weight:800; background:#FEF3C7; color:#B45309; border:1px solid #FCD34D; padding:2px 6px; border-radius:4px;">DISPATCH SLIP</span>
                                    <div style="font-size:12px; font-weight:800; color:#181512; margin-top:2px;">${escapeHtml(order.id)}</div>
                                </div>
                            </div>

                            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:12px;">
                                <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:10px;">
                                    <div style="font-size:9.5px; font-weight:800; color:#8A681F; text-transform:uppercase;">Consignee Destination</div>
                                    <div style="font-weight:800; font-size:12.5px; color:#181512;">${escapeHtml(order.customer)}</div>
                                    <div style="font-size:11px; color:#475569;">${escapeHtml(order.firm || '')}</div>
                                    <div style="font-size:11px; color:#475569;">TEL: ${escapeHtml(order.phone)}</div>
                                </div>
                                <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:10px;">
                                    <div style="font-size:9.5px; font-weight:800; color:#8A681F; text-transform:uppercase;">Carrier &amp; Tracking</div>
                                    <div style="font-weight:800; font-size:12px; color:#181512;">${escapeHtml(order.shipping || 'Not assigned')}</div>
                                    <div style="font-size:11px; color:#475569;">Tracking reference: ${escapeHtml(order.tracking || 'Not recorded')}</div>
                                    <div style="font-size:10.5px; color:#15803D; font-weight:700;">QC status: ${escapeHtml(order.qc_status || 'Not recorded')}</div>
                                </div>
                            </div>

                            <table style="width:100%; border-collapse:collapse; margin-bottom:12px; font-size:11.5px;">
                                <thead>
                                    <tr style="background:#181512; color:#FAF5E8;">
                                        <th style="padding:6px 8px; text-align:left;">Item Description &amp; SKU</th>
                                        <th style="padding:6px 8px; text-align:center;">Qty</th>
                                        <th style="padding:6px 8px; text-align:center;">QC Verified</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr style="border-bottom:1px solid #E2E8F0;">
                                        <td style="padding:8px;">
                                            <strong>${escapeHtml(order.items_summary || 'Line item details not recorded')}</strong><br>
                                            <small style="color:#64748B;">Batch seal: Not recorded</small>
                                        </td>
                                        <td style="padding:8px; text-align:center; font-weight:800;">${escapeHtml(order.items_count || 'Not recorded')}</td>
                                        <td style="padding:8px; text-align:center; color:#15803D; font-weight:800;">${escapeHtml(order.qc_status || 'Not recorded')}</td>
                                    </tr>
                                </tbody>
                            </table>

                            <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; padding:8px 12px; display:flex; justify-content:space-between; align-items:center; font-size:11px; color:#64748B;">
                                <div>Package count and weight: <strong>Not recorded</strong></div>
                                <div style="font-weight:700; color:#181512;">Dispatch details are based on the saved order record.</div>
                            </div>
                        </div>
                    `;
                }
            } else {
                // Switch back to 4x6 Shipping Label
                if (tabShipping) {
                    tabShipping.style.background = '#FFFFFF';
                    tabShipping.style.color = '#8A681F';
                    tabShipping.style.borderColor = '#D4AF37';
                    tabShipping.style.fontWeight = '800';
                }
                if (tabPacking) {
                    tabPacking.style.background = '#F1F5F9';
                    tabPacking.style.color = '#64748B';
                    tabPacking.style.borderColor = '#CBD5E1';
                    tabPacking.style.fontWeight = '700';
                }
                if (footerNote) footerNote.textContent = 'Carrier label and barcode are not generated by this page';
                if (printBtnText) printBtnText.textContent = 'Print Address Sheet';
                if (printBtn) printBtn.onclick = () => window.DT_ORDER_VIEW.printShippingLabelDirect(order.id);

                this.openShippingLabelModal(order.id);
            }
        }
    };
})(window);


