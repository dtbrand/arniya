
function escapeWsHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function(ch) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
    });
}

function resellerCsvCell(value) {
    var text = String(value == null ? '' : value);
    // Leading C0 controls and whitespace must be ignored before checking formula markers.
    // eslint-disable-next-line no-control-regex
    if (/^[\s\u0000-\u001f]*[=+\-@]/.test(text)) text = "'" + text;
    return '"' + text.replace(/"/g, '""') + '"';
}

function normalizeResellerWhatsAppPhone(value) {
    var digits = String(value || '').replace(/\D/g, '');
    if (digits.length === 10) return '91' + digits;
    if (digits.length === 11 && digits.charAt(0) === '0') return '91' + digits.slice(1);
    if (digits.length === 12 && digits.indexOf('91') === 0) return digits;
    return '';
}

function resellerLocalDateInputValue(date) {
    var d = date instanceof Date ? date : new Date(date);
    if (isNaN(d.getTime())) return '';
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

function resellerOrderActionArgument(order) {
    try {
        return encodeURIComponent(JSON.stringify(order || {})).replace(/'/g, '%27');
    } catch (e) {
        return '';
    }
}

function resellerSafeImageUrl(value) {
    var source = String(value || '/assets/images/no-image.svg');
    if (!/^https:\/\//i.test(source) && !(source.charAt(0) === '/' && source.charAt(1) !== '/')) source = '/assets/images/no-image.svg';
    return escapeWsHtml(source);
}

function openResellerOrderAction(encodedOrder, action) {
    try {
        var order = JSON.parse(decodeURIComponent(String(encodedOrder || '')));
        if (action === 'details') return viewOrderDetails(order);
        if (action === 'invoice') return openBillInvoiceModal(order);
        if (action === 'repeat') return repeatWholesaleOrder(order);
    } catch (e) {
        if (typeof showWsToast === 'function') showWsToast('Order details could not be opened. Refresh and try again.', 'error');
    }
}

function copyResellerAwbEncoded(encodedValue) {
    try { return copyAwbNumber(decodeURIComponent(String(encodedValue || ''))); } catch (e) { return; }
}


function updateWholesaleCartBadge() {
    try {
        var raw = localStorage.getItem('dtbrands_cart');
        var cart = raw ? JSON.parse(raw) : [];
        var total = cart.reduce(function(acc, item) { return acc + (Number(item.qty) || 1); }, 0);
        var dockBadge = document.getElementById('wsDockCartBadge');
        var hdrBadge = document.getElementById('headerCartBadge');
        if (dockBadge) { dockBadge.textContent = total; dockBadge.style.display = total > 0 ? 'flex' : 'none'; }
        if (hdrBadge) { hdrBadge.textContent = total; hdrBadge.style.display = total > 0 ? 'block' : 'none'; }
    } catch(e) {}
}
window.updateWholesaleCartBadge = updateWholesaleCartBadge;

function updateWholesaleWishlistBadge() {
    try {
        var raw = localStorage.getItem('dtbrands_wishlist');
        var wl = raw ? JSON.parse(raw) : [];
        var total = wl.length;
        var badge = document.getElementById('headerWishlistBadge');
        if (badge) { badge.textContent = total; badge.style.display = total > 0 ? 'block' : 'none'; }
    } catch(e) {}
}
window.updateWholesaleWishlistBadge = updateWholesaleWishlistBadge;



        /* ── Target Gauge Animation ── */

function animateTargetGauge(pct) {
    try {
        var valEl = document.getElementById('targetGaugeVal');
        var fillEl = document.getElementById('targetGaugeFill');
        var tipGlow = document.getElementById('targetGaugeIndicatorGlow');
        var tipDot = document.getElementById('targetGaugeIndicatorDot');
        if (!valEl) return;

        var target = (typeof pct === 'number' && !isNaN(pct)) ? pct : 0;
        target = Math.max(0, Math.min(100, target));
        var start = performance.now();
        var duration = 1200;

        function updateTip(curVal) {
            var angleRad = Math.PI * (1 - (curVal / 100));
            var cx = Math.round((100 + 80 * Math.cos(angleRad)) * 10) / 10;
            var cy = Math.round((100 - 80 * Math.sin(angleRad)) * 10) / 10;
            if (tipGlow) {
                tipGlow.setAttribute('cx', cx);
                tipGlow.setAttribute('cy', cy);
                tipGlow.style.opacity = curVal > 0 ? '1' : '0';
            }
            if (tipDot) {
                tipDot.setAttribute('cx', cx);
                tipDot.setAttribute('cy', cy);
                tipDot.style.opacity = curVal > 0 ? '1' : '0';
            }
        }

        if (target === 0) {
            valEl.textContent = '0%';
            if (fillEl) fillEl.style.strokeDashoffset = 251;
            updateTip(0);
            return;
        }

        function step(time) {
            var progress = Math.min((time - start) / duration, 1);
            var ease = 1 - Math.pow(1 - progress, 3);
            var cur = ease * target;
            var targetOffset = Math.round(251 - (251 * (cur / 100)));
            if (fillEl) fillEl.style.strokeDashoffset = targetOffset;
            valEl.textContent = (cur >= 10 ? cur.toFixed(1) : cur.toFixed(2)) + '%';
            updateTip(cur);
            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                valEl.textContent = (target >= 10 ? target.toFixed(1) : target.toFixed(2)) + '%';
                updateTip(target);
            }
        }
        requestAnimationFrame(step);
    } catch(e) {}
}
window.animateTargetGauge = animateTargetGauge;


     // for global access
        'use strict';

        /* ── Real Database Orders & Tickets Roster (Empty by Default, Hydrated from Live Database) ── */
        var activeOrdersList = Array.isArray(window.b2bOrders) ? window.b2bOrders.slice() : [];
        var activeTicketsList = [];
        var activeGstMode = 'gst';
        var currentOrderStatusFilter = 'all';

        /* ── Unified Luxury Designer Toast Helper ── */
        function showWsToast(msg, explicitType) {
            var container = document.getElementById('wsToastContainer') || document.getElementById('toastContainer');
            if (!container) {
                container = document.createElement('div');
                container.id = 'wsToastContainer';
                container.className = 'ws-toast-container';
                document.body.appendChild(container);
            }

            var raw = String(msg || '').trim();
            var cleanText = raw.replace(/^[\p{Extended_Pictographic}\uFE0E\uFE0F✓♡\s]+/u, '').trim();
            if (!cleanText) cleanText = raw;

            var lower = raw.toLowerCase();
            var badgeType = explicitType || 'success';
            var iconSvg = '';

            if (explicitType === 'cart' || lower.indexOf('cart') !== -1 || lower.indexOf('bag') !== -1 || lower.indexOf('lot') !== -1 || lower.indexOf('pcs') !== -1) {
                badgeType = 'cart';
                iconSvg = '<svg class="toast-svg-cart" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>';
            } else if (explicitType === 'wishlist' || lower.indexOf('wishlist') !== -1 || lower.indexOf('saved') !== -1 || lower.indexOf('♡') !== -1 || lower.indexOf('❤️') !== -1 || lower.indexOf('heart') !== -1) {
                badgeType = 'wishlist';
                iconSvg = '<svg class="toast-svg-heart" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>';
            } else if (explicitType === 'filter' || lower.indexOf('filter') !== -1 || lower.indexOf('lots') !== -1 || lower.indexOf('category') !== -1 || lower.indexOf('saree') !== -1 || lower.indexOf('lehenga') !== -1 || lower.indexOf('kurti') !== -1 || lower.indexOf('available') !== -1) {
                badgeType = 'filter';
                iconSvg = '<svg class="toast-svg-sparkle" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"></path><circle cx="12" cy="12" r="3" fill="#FAF5E8"></circle></svg>';
            } else if (explicitType === 'order' || lower.indexOf('order') !== -1 || lower.indexOf('tracking') !== -1 || lower.indexOf('awb') !== -1 || lower.indexOf('pdf') !== -1 || lower.indexOf('csv') !== -1 || lower.indexOf('statement') !== -1) {
                badgeType = 'order';
                iconSvg = '<svg class="toast-svg-package" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>';
            } else if (explicitType === 'error' || lower.indexOf('failed') !== -1 || lower.indexOf('invalid') !== -1 || lower.indexOf('error') !== -1 || lower.indexOf('enter') !== -1) {
                badgeType = 'error';
                iconSvg = '<svg class="toast-svg-error" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>';
            } else {
                badgeType = 'success';
                iconSvg = '<svg class="toast-svg-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>';
            }

            var t = document.createElement('div');
            t.className = 'ws-toast toast';
            t.style.setProperty('--toast-duration', '3.2s');

            t.innerHTML = '<div class="ws-toast-icon-badge toast-icon-badge badge-' + badgeType + '">' +
                iconSvg +
                '</div>' +
                '<div class="ws-toast-msg toast-msg"></div>' +
                '<button type="button" class="ws-toast-close-btn toast-close-btn" aria-label="Close" style="display:inline-flex; align-items:center; justify-content:center;"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>' +
                '<div class="ws-toast-progress toast-progress"></div>';
            var toastMessage = t.querySelector('.ws-toast-msg');
            if (toastMessage) toastMessage.textContent = cleanText;

            var closeBtn = t.querySelector('.ws-toast-close-btn');
            if (closeBtn) {
                closeBtn.onclick = function(e) {
                    e.stopPropagation();
                    t.classList.add('hide');
                    setTimeout(function() { t.remove(); }, 250);
                };
            }

            container.appendChild(t);

            var timer = setTimeout(function() {
                t.classList.add('hide');
                setTimeout(function() { t.remove(); }, 250);
            }, 3200);

            t.onmouseenter = function() { clearTimeout(timer); };
            t.onmouseleave = function() {
                timer = setTimeout(function() {
                    t.classList.add('hide');
                    setTimeout(function() { t.remove(); }, 250);
                }, 1600);
            };
        }
        window.showWsToast = showWsToast;
        window.showToast = showWsToast;

        /* ── CSRF Token & Role Security Gate ── */
        function dtGetCsrfToken() {
            var m = document.querySelector('meta[name="csrf-token"]');
            return (m && m.getAttribute('content')) || window.DT_CSRF_TOKEN || '';
        }

        function dtJsonHeaders() {
            return {
                'Content-Type': 'application/json',
                'X-CSRF-Token': dtGetCsrfToken()
            };
        }

        function checkResellerSecurity() {
            var gateModal = document.getElementById('wsRoleGateModal');
            if (window.b2bRoleMismatch || !window.b2bUser || !window.b2bUser.id) {
                try { localStorage.removeItem('dtbrands_user'); } catch(e) {}
                if (gateModal) gateModal.classList.add('active');
                return false;
            }
            try {
                localStorage.setItem('dtbrands_user', JSON.stringify(window.b2bUser));
            } catch(e) {}
            if (gateModal) gateModal.classList.remove('active');
            return true;
        }



        function closeRoleGateModal() {
            var gateModal = document.getElementById('wsRoleGateModal');
            if (gateModal) gateModal.classList.remove('active');
        }
        window.closeRoleGateModal = closeRoleGateModal;

        /* ── Universal Modal Show & Hide Engine ── */
        function showModal(modalId) {
            var modal = (typeof modalId === 'string') ? document.getElementById(modalId) : modalId;
            if (!modal) return;
            modal.classList.add('active');
            modal.style.setProperty('display', 'flex', 'important');
            modal.style.setProperty('opacity', '1', 'important');
            modal.style.setProperty('visibility', 'visible', 'important');
            modal.style.setProperty('pointer-events', 'auto', 'important');
            modal.style.setProperty('z-index', '2500000', 'important');
        };

        function hideModal(modalId) {
            var modal = (typeof modalId === 'string') ? document.getElementById(modalId) : modalId;
            if (!modal) return;
            modal.classList.remove('active');
            modal.style.removeProperty('display');
            modal.style.removeProperty('opacity');
            modal.style.removeProperty('visibility');
            modal.style.removeProperty('pointer-events');
            modal.style.removeProperty('z-index');
        };

        /* ── Reseller Wallet Controller ── */
        function openFullWalletModal() {
            showModal('wsFullWalletModal');
            var availEl = document.getElementById('walletAvailableBalance');
            var coinsEl = document.getElementById('walletTotalCoins');
            var mBal = document.getElementById('fullModalWalletBal');
            var mCoins = document.getElementById('fullModalCoinsBal');
            if (availEl && mBal) mBal.textContent = availEl.textContent;
            if (coinsEl && mCoins && coinsEl.textContent.trim() !== '—') mCoins.textContent = coinsEl.textContent;
        };

        function closeFullWalletModal() {
            hideModal('wsFullWalletModal');
        };

        function openVipTierModal() {
            showModal('wsVipTierModal');
        };

        function closeVipTierModal() {
            hideModal('wsVipTierModal');
        };

        function openWalletTopupModal() {
            showModal('wsWalletTopupModal');
        };

        function closeWalletTopupModal() {
            hideModal('wsWalletTopupModal');
        };

        /* ── Tab Navigation Controller ── */


        /* ── Mobile Sidebar Drawer ── */
        function toggleSidebar(force) {
            var sidebar = document.getElementById('wsSidebar');
            var backdrop = document.getElementById('wsSidebarBackdrop');
            if (!sidebar || !backdrop) return;

            var shouldOpen = (typeof force === 'boolean') ? force : !sidebar.classList.contains('open');
            sidebar.classList.toggle('open', shouldOpen);
            backdrop.classList.toggle('active', shouldOpen);
        };

        /* ── Load Reseller Profile & State (Real Database Hydration) ── */
        function loadSavedResellerData() {
            var b2b = window.b2bUser || {};
            var userRaw = localStorage.getItem('dtbrands_user');
            var localUser = userRaw ? JSON.parse(userRaw) : {};
            var user = Object.assign({}, localUser, b2b);

            var name = user.name || 'Reseller Partner';
            var company = user.companyName || user.company_name || '';
            var phone = user.rawPhone || (user.phone ? user.phone.replace(/[^0-9]/g, '').slice(-10) : '');
            var email = user.email || '';
            var gstType = user.gst_type || (user.gstin ? 'gst' : 'non_gst');
            var gstNum = user.gstin || user.gst_number || '';

            var hdrName = document.getElementById('headerUserName');
            if (hdrName && name !== 'Reseller Partner') hdrName.textContent = name;
            var sideName = document.getElementById('sideUserName');
            if (sideName && name !== 'Reseller Partner') sideName.textContent = name;

            // Populate My Details form
            var profName = document.getElementById('wsProfName');
            var profPhone = document.getElementById('wsProfPhone');
            var profEmail = document.getElementById('wsProfEmail');
            if (profName && !profName.value) profName.value = name !== 'Reseller Partner' ? name : '';
            if (profPhone && !profPhone.value) profPhone.value = phone;
            if (profEmail && !profEmail.value) profEmail.value = email;

            // Populate GST form
            if (typeof selectGstMode === 'function') selectGstMode(gstType);
            var compEl = document.getElementById('wsCompanyName');
            var gstEl = document.getElementById('wsGstNumber');
            if (compEl && !compEl.value) compEl.value = company;
            if (gstEl && !gstEl.value) gstEl.value = gstNum;

            // Populate Address Book & Shipping data
            if (typeof renderAddressBookData === 'function') {
                renderAddressBookData(user);
            }
        }
        window.loadSavedResellerData = loadSavedResellerData;

        /* ── Real Database Live Profile & GST Updates ── */
        window.handleSaveWholesalerDetails = function(e) {
            if (e && typeof e.preventDefault === 'function') e.preventDefault();
            var name = (document.getElementById('wsProfName') ? document.getElementById('wsProfName').value : '').trim();
            var phone = (document.getElementById('wsProfPhone') ? document.getElementById('wsProfPhone').value : '').trim();
            var email = (document.getElementById('wsProfEmail') ? document.getElementById('wsProfEmail').value : '').trim();
            var curPass = (document.getElementById('wsCurrentPass') ? document.getElementById('wsCurrentPass').value : '').trim();
            var newPass = (document.getElementById('wsNewPass') ? document.getElementById('wsNewPass').value : '').trim();

            if (!name) {
                window.showWsToast('Please enter your Full Name.', 'error');
                return false;
            }
            if (!/^[6-9]\d{9}$/.test(phone.replace(/\D/g, '').slice(-10)) || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                window.showWsToast('Enter a valid 10-digit Indian mobile number and email address.', 'error');
                return false;
            }
            if (newPass && (!curPass || newPass.length < 6)) {
                window.showWsToast('Enter your current password and a new password of at least 6 characters.', 'error');
                return false;
            }

            var btn = e && e.target ? e.target.querySelector('button[type="submit"]') : null;
            if (btn) { btn.disabled = true; btn.textContent = 'Saving to Database...'; }

            var payload = {
                action: 'update_profile',
                name: name,
                phone: phone,
                email: email
            };
            if (newPass) {
                payload.current_password = curPass;
                payload.new_password = newPass;
            }

            fetch('/api/reseller.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify(Object.assign({ csrf_token: dtGetCsrfToken() }, payload))
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (btn) { btn.disabled = false; btn.textContent = 'Save Profile Changes'; }
                if (res.success) {
                    var user = Object.assign({}, window.b2bUser || {}, res.user || {});
                    user.rawPhone = String(user.phone || phone).replace(/\D/g, '').slice(-10);
                    window.b2bUser = user;
                    try { localStorage.setItem('dtbrands_user', JSON.stringify(user)); } catch (storageError) {}
                    if (document.getElementById('headerUserName')) document.getElementById('headerUserName').textContent = user.name;
                    if (document.getElementById('sideUserName')) document.getElementById('sideUserName').textContent = user.name;
                    if (document.getElementById('wsProfPhone')) document.getElementById('wsProfPhone').value = user.rawPhone;
                    if (document.getElementById('wsProfName')) document.getElementById('wsProfName').value = user.name || name;
                    if (document.getElementById('wsProfEmail')) document.getElementById('wsProfEmail').value = user.email || email;
                    if (document.getElementById('wsCurrentPass')) document.getElementById('wsCurrentPass').value = '';
                    if (document.getElementById('wsNewPass')) document.getElementById('wsNewPass').value = '';
                    window.showWsToast(res.message || 'Reseller Profile updated in live database!', 'success');
                } else {
                    window.showWsToast(res.error || 'Failed to update profile', 'error');
                }
            })
            .catch(function() {
                if (btn) { btn.disabled = false; btn.textContent = 'Save Profile Changes'; }
                window.showWsToast('Could not save profile. Check your connection and try again.', 'error');
            });

            return false;
        };
        window.handleSaveResellerDetails = window.handleSaveWholesalerDetails;

        window.handleSaveGstProfile = function(e) {
            if (e && typeof e.preventDefault === 'function') e.preventDefault();
            var isGst = (typeof activeGstMode !== 'undefined') ? (activeGstMode === 'gst') : true;
            var compName = (document.getElementById('wsCompanyName') ? document.getElementById('wsCompanyName').value : '').trim();
            var gstin = isGst && document.getElementById('wsGstNumber') ? document.getElementById('wsGstNumber').value.trim().toUpperCase() : '';

            if (isGst && (!gstin || !compName)) {
                window.showWsToast('Enter the registered business name and 15-character GSTIN.', 'error');
                return false;
            }

            var btn = e && e.target ? e.target.querySelector('button[type="submit"]') : null;
            if (btn) { btn.disabled = true; btn.textContent = 'Saving Tax Profile...'; }

            fetch('/api/reseller.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify({
                    action: 'update_gst',
                    csrf_token: dtGetCsrfToken(),
                    gst_type: isGst ? 'gst' : 'non_gst',
                    company_name: compName,
                    gstin: gstin
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (btn) { btn.disabled = false; btn.textContent = 'Save Tax Profile'; }
                if (res.success) {
                    var savedUser = res.user && typeof res.user === 'object' ? res.user : {};
                    var user = Object.assign({}, window.b2bUser || {}, savedUser);
                    user.companyName = typeof res.company_name === 'string' ? res.company_name : (user.business_name || compName || '');
                    user.company_name = user.companyName;
                    user.business_name = user.companyName;
                    user.gst_number = typeof res.gstin === 'string' ? res.gstin : '';
                    user.gstin = user.gst_number;
                    if (typeof res.pan === 'string') user.pan = res.pan;
                    user.gst_verified = !!res.gst_verified;
                    if (typeof res.kyc_status === 'string') user.kyc_status = res.kyc_status;
                    user.gst_type = isGst ? 'gst' : 'non_gst';
                    window.b2bUser = user;
                    try { localStorage.setItem('dtbrands_user', JSON.stringify(user)); } catch (storageError) {}

                    var bFull = document.getElementById('addrPreviewBillingFull');
                    if (bFull) {
                        var addressParts = [user.address || user.address_line1, [user.city, user.state, user.pincode].filter(Boolean).join(', '), user.gstin ? 'GSTIN: ' + user.gstin : ''].filter(Boolean);
                        bFull.textContent = addressParts.join(' · ') || 'No billing address saved.';
                    }
                    var gstStatus = document.getElementById('gstVerificationStatus');
                    if (gstStatus) {
                        gstStatus.textContent = user.gst_verified ? 'GSTIN verified by an administrator.' : 'GSTIN format can be checked here; government registration is not verified by this form.';
                        gstStatus.style.color = user.gst_verified ? '#15803D' : '#64748B';
                    }
                    window.showWsToast(res.message || 'GST and business tax profile updated.', 'success');
                } else {
                    window.showWsToast(res.error || 'Invalid GST details', 'error');
                }
            })
            .catch(function() {
                if (btn) { btn.disabled = false; btn.textContent = 'Save Tax Profile'; }
                window.showWsToast('Could not save GST profile. Check your connection and try again.', 'error');
            });

            return false;
        };

        function toggleSameAsBillingAddress(isSame) {
            var notice = document.getElementById('wsSameAddressNotice');
            var customForm = document.getElementById('wsCustomShippingFormWrap');
            var statusPill = document.getElementById('wsSameAddressStatusPill');
            var chk = document.getElementById('wsSameAsBillingCheckbox');

            var shipWarehouse = document.getElementById('wsShipWarehouseName');
            var shipPhone = document.getElementById('wsShipReceiverPhone');
            var shipAddr = document.getElementById('wsShipAddress');
            var shipCity = document.getElementById('wsShipCity');
            var shipPin = document.getElementById('wsShipPincode');

            if (isSame) {
                if (chk) chk.checked = true;
                if (notice) notice.style.display = 'block';
                if (customForm) customForm.style.display = 'none';
                if (statusPill) {
                    statusPill.innerHTML = '<span style="display:inline-flex;align-items:center;gap:3px;"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg><span>Default Active</span></span>';
                    statusPill.style.background = '#DCFCE7';
                    statusPill.style.color = '#15803D';
                    statusPill.style.borderColor = '#BBF7D0';
                }
                if (shipWarehouse) shipWarehouse.required = false;
                if (shipPhone) shipPhone.required = false;
                if (shipAddr) shipAddr.required = false;
                if (shipCity) shipCity.required = false;
                if (shipPin) shipPin.required = false;
            } else {
                if (chk) chk.checked = false;
                if (notice) notice.style.display = 'none';
                if (customForm) customForm.style.display = 'block';
                if (statusPill) {
                    statusPill.innerHTML = '<span style="display:inline-flex;align-items:center;gap:3px;"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg><span>Custom Godown Active</span></span>';
                    statusPill.style.background = '#E0F2FE';
                    statusPill.style.color = '#0369A1';
                    statusPill.style.borderColor = '#BAE6FD';
                }
                if (shipWarehouse) shipWarehouse.required = true;
                if (shipPhone) shipPhone.required = true;
                if (shipAddr) shipAddr.required = true;
                if (shipCity) shipCity.required = true;
                if (shipPin) shipPin.required = true;
            }
        };

        // A first, shorter renderAddressBookData() stood here. It was shadowed by
        // the fuller definition further down (a later declaration of the same name
        // wins), so it never ran; the one kept below also fills the form inputs.
        function toggleEditAddressSection(sectionType) {
            var drawer = document.getElementById('wsAddressEditDrawer');
            var mainWrap = document.getElementById('wsMainAddressSectionWrap');
            var dispatchWrap = document.getElementById('wsDispatchSectionWrap');
            if (!drawer) return;

            // If already open for this section, toggle close
            var isAlreadyOpen = drawer.style.display === 'block' && (
                (sectionType === 'main' && mainWrap.style.display === 'block' && dispatchWrap.style.display !== 'block') ||
                (sectionType === 'dispatch' && dispatchWrap.style.display === 'block' && mainWrap.style.display !== 'block')
            );

            if (isAlreadyOpen) {
                closeEditAddressDrawer();
                return;
            }

            drawer.style.display = 'block';

            if (sectionType === 'main') {
                if (mainWrap) mainWrap.style.display = 'block';
                if (dispatchWrap) dispatchWrap.style.display = 'none';
                if (mainWrap) {
                    mainWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    var firstInp = mainWrap.querySelector('input, textarea');
                    if (firstInp) firstInp.focus();
                }
            } else if (sectionType === 'dispatch') {
                if (mainWrap) mainWrap.style.display = 'none';
                if (dispatchWrap) dispatchWrap.style.display = 'block';
                if (dispatchWrap) {
                    dispatchWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    firstInp = dispatchWrap.querySelector('input, textarea');
                    if (firstInp) firstInp.focus();
                }
            } else {
                if (mainWrap) mainWrap.style.display = 'block';
                if (dispatchWrap) dispatchWrap.style.display = 'block';
            }
        };

        function closeEditAddressDrawer() {
            var drawer = document.getElementById('wsAddressEditDrawer');
            var mainWrap = document.getElementById('wsMainAddressSectionWrap');
            var dispatchWrap = document.getElementById('wsDispatchSectionWrap');
            if (drawer) drawer.style.display = 'none';
            if (mainWrap) mainWrap.style.display = 'none';
            if (dispatchWrap) dispatchWrap.style.display = 'none';
        };

        function renderAddressBookData(user) {
            user = user || {};
            var comp = user.companyName || user.company_name || user.business_name || user.name || '';
            var gstNum = user.gst_number || user.gstin || '';
            var name = user.name || '';
            var phone = user.rawPhone || (user.phone ? user.phone.replace(/[^0-9]/g, '').slice(-10) : '');
            var billAddr = user.address || user.address_line1 || '';
            var billCity = user.city || '';
            var billState = user.state || '';
            var billPin = user.pincode || '';

            // Populate Section 1 form inputs
            var mComp = document.getElementById('wsMainCompName');
            var mPhone = document.getElementById('wsMainContactPhone');
            var mAddr = document.getElementById('wsFullAddress');
            var mCity = document.getElementById('wsCity');
            var mState = document.getElementById('wsStateSelect');
            var mPin = document.getElementById('wsPincode');

            if (mComp) mComp.value = comp;
            if (mPhone) mPhone.value = phone;
            if (mAddr) mAddr.value = billAddr;
            if (mCity) mCity.value = billCity;
            if (mState && billState) mState.value = billState;
            if (mPin) mPin.value = billPin;

            // Populate Card 1 preview
            var bCompEl = document.getElementById('addrPreviewBillingComp');
            var bFullEl = document.getElementById('addrPreviewBillingFull');
            var bAttnEl = document.getElementById('addrPreviewBillingAttn');
            if (bCompEl) bCompEl.textContent = comp;
            if (bFullEl) bFullEl.textContent = [billAddr, [billCity, billState, billPin].filter(Boolean).join(', '), gstNum ? 'GSTIN: ' + gstNum : ''].filter(Boolean).join(' · ') || 'No billing address saved.';
            if (bAttnEl) bAttnEl.textContent = [name, phone].filter(Boolean).join(' · ') || 'No contact details saved.';

            // Populate Section 2 toggle and shipping inputs
            var isSame = user.shipping_same_as_billing !== false;
            var chk = document.getElementById('wsSameAsBillingCheckbox');
            if (chk) chk.checked = isSame;
            toggleSameAsBillingAddress(isSame);

            var dispatchBadge = document.getElementById('addrPreviewDispatchBadge');
            var dispatchTitle = document.getElementById('addrPreviewDispatchTitle');
            var dispatchFull = document.getElementById('addrPreviewDispatchFull');
            var dispatchTrans = document.getElementById('addrPreviewDispatchTransporter');

            var ship = user.custom_shipping || {};
            if (!isSame && ship.address) {
                if (dispatchBadge) dispatchBadge.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="vertical-align:-2px; margin-right:4px;"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>Dispatch: Custom Godown';
                if (dispatchTitle) dispatchTitle.textContent = ship.warehouse_name || 'Custom dispatch address';
                if (dispatchFull) dispatchFull.textContent = [ship.address, [ship.city || billCity, ship.state || billState, ship.pincode || billPin].filter(Boolean).join(', '), (ship.receiver_phone || phone) ? 'Phone: ' + (ship.receiver_phone || phone) : ''].filter(Boolean).join(' · ');
                if (dispatchTrans) dispatchTrans.textContent = ship.transporter ? 'Preferred Hub: ' + ship.transporter : 'No preferred transporter saved.';

                var shipWarehouse = document.getElementById('wsShipWarehouseName');
                var shipPhone = document.getElementById('wsShipReceiverPhone');
                var shipAddr = document.getElementById('wsShipAddress');
                var shipCity = document.getElementById('wsShipCity');
                var shipState = document.getElementById('wsShipStateSelect');
                var shipPin = document.getElementById('wsShipPincode');
                var shipTransporter = document.getElementById('wsShipTransporter');

                if (shipWarehouse) shipWarehouse.value = ship.warehouse_name || '';
                if (shipPhone) shipPhone.value = ship.receiver_phone || '';
                if (shipAddr) shipAddr.value = ship.address || '';
                if (shipCity) shipCity.value = ship.city || '';
                if (shipState && ship.state) shipState.value = ship.state;
                if (shipPin) shipPin.value = ship.pincode || '';
                if (shipTransporter) shipTransporter.value = ship.transporter || '';
            } else {
                if (dispatchBadge) dispatchBadge.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="vertical-align:-2px; margin-right:4px;"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>Dispatch: Same as Billing';
                if (dispatchTitle) dispatchTitle.textContent = 'Direct Storefront Delivery';
                if (dispatchFull) dispatchFull.textContent = billAddr ? 'Same as billing: ' + [billAddr, billCity, billState, billPin].filter(Boolean).join(', ') : 'No dispatch address saved.';
                if (dispatchTrans) dispatchTrans.textContent = 'No preferred transporter saved.';
            }
        }

        window.handleSaveAddress = function(e) {
            if (e && typeof e.preventDefault === 'function') e.preventDefault();

            var mainWrap = document.getElementById('wsMainAddressSectionWrap');
            var dispatchWrap = document.getElementById('wsDispatchSectionWrap');
            var isMainVisible = mainWrap && (mainWrap.style.display !== 'none' && window.getComputedStyle(mainWrap).display !== 'none');
            var isDispatchVisible = dispatchWrap && (dispatchWrap.style.display !== 'none' && window.getComputedStyle(dispatchWrap).display !== 'none');

            // Retrieve cached/current b2b user data for fallbacks
            var userRaw = localStorage.getItem('dtbrands_user');
            var cachedUser = userRaw ? (function(){ try { return JSON.parse(userRaw); } catch(err){ return {}; } })() : {};
            var b2b = window.b2bUser || {};
            var currentUser = Object.assign({}, b2b, cachedUser);

            var mComp = document.getElementById('wsMainCompName') ? document.getElementById('wsMainCompName').value.trim() : '';
            var mPhone = document.getElementById('wsMainContactPhone') ? document.getElementById('wsMainContactPhone').value.trim() : '';
            var mAddr = document.getElementById('wsFullAddress') ? document.getElementById('wsFullAddress').value.trim() : '';
            var mCity = document.getElementById('wsCity') ? document.getElementById('wsCity').value.trim() : '';
            var mState = document.getElementById('wsStateSelect') ? document.getElementById('wsStateSelect').value : '';
            var mPin = document.getElementById('wsPincode') ? document.getElementById('wsPincode').value.trim() : '';

            // If user is editing ONLY the dispatch hub / delivery address
            if (isDispatchVisible && !isMainVisible) {
                if (!mComp) mComp = currentUser.companyName || currentUser.company_name || currentUser.name || '';
                if (!mPhone) mPhone = currentUser.rawPhone || (currentUser.phone ? currentUser.phone.replace(/[^0-9]/g, '').slice(-10) : '');
                if (!mAddr) mAddr = currentUser.address || currentUser.address_line1 || '';
                if (!mCity) mCity = currentUser.city || '';
                if (!mState) mState = currentUser.state || '';
                if (!mPin) mPin = currentUser.pincode || '';
                if (!mAddr || !mCity || !mPin) {
                    (window.showWsToast || showWsToast)('Save a complete billing address before editing dispatch details.', 'error');
                    return false;
                }
            } else {
                // Main billing section is visible: validate required billing fields
                if (!mAddr || !mCity || !mPin) {
                    (window.showWsToast || showWsToast)('Please enter your complete address, city, and 6-digit PIN code.', 'error');
                    return false;
                }
            }

            var isSame = document.getElementById('wsSameAsBillingCheckbox') ? document.getElementById('wsSameAsBillingCheckbox').checked : true;
            var customShipping = null;

            if (!isSame) {
                var sWarehouse = document.getElementById('wsShipWarehouseName') ? document.getElementById('wsShipWarehouseName').value.trim() : '';
                var sPhone = document.getElementById('wsShipReceiverPhone') ? document.getElementById('wsShipReceiverPhone').value.trim() : '';
                var sAddr = document.getElementById('wsShipAddress') ? document.getElementById('wsShipAddress').value.trim() : '';
                var sCity = document.getElementById('wsShipCity') ? document.getElementById('wsShipCity').value.trim() : '';
                var sState = document.getElementById('wsShipStateSelect') ? document.getElementById('wsShipStateSelect').value : 'Gujarat';
                var sPin = document.getElementById('wsShipPincode') ? document.getElementById('wsShipPincode').value.trim() : '';
                var sTrans = document.getElementById('wsShipTransporter') ? document.getElementById('wsShipTransporter').value.trim() : '';

                if (isDispatchVisible && (!sAddr || !sCity || !sPin)) {
                    (window.showWsToast || showWsToast)('Please enter godown address, city, and 6-digit PIN code for custom dispatch.', 'error');
                    return false;
                }

                customShipping = {
                    warehouse_name: sWarehouse,
                    receiver_phone: sPhone || mPhone,
                    address: sAddr || mAddr,
                    city: sCity || mCity,
                    state: sState || mState,
                    pincode: sPin || mPin,
                    transporter: sTrans
                };
            }

            var btn = document.getElementById('wsBtnSaveAddress') ||
                      (e && e.target && e.target.querySelector ? e.target.querySelector('button[type="submit"]') : null) ||
                      (e && e.target && e.target.tagName === 'BUTTON' ? e.target : null) ||
                      document.querySelector('#wsAddressForm button[type="submit"]');

            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.5" style="animation: wsSpin 1s linear infinite;"><circle cx="12" cy="12" r="10" stroke-opacity="0.25" stroke="currentColor"></circle><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor"></path></svg> <span>Saving Address...</span>';
            }

            function updateUIAndClose(successMsg) {
                var userRaw = localStorage.getItem('dtbrands_user');
                var user = userRaw ? (function(){ try { return JSON.parse(userRaw); } catch(err){ return {}; } })() : {};
                if (mComp) user.companyName = mComp;
                if (mPhone) { user.rawPhone = mPhone; user.phone = '+91 ' + mPhone; }
                if (mAddr) user.address = mAddr;
                if (mCity) user.city = mCity;
                if (mState) user.state = mState;
                if (mPin) user.pincode = mPin;
                user.shipping_same_as_billing = isSame;
                if (customShipping) {
                    user.custom_shipping = customShipping;
                } else {
                    delete user.custom_shipping;
                }
                localStorage.setItem('dtbrands_user', JSON.stringify(user));
                if (window.b2bUser) Object.assign(window.b2bUser, user);

                // Update Preview Card 1: Registered GST Billing Address
                var bCompEl = document.getElementById('addrPreviewBillingComp');
                var bFullEl = document.getElementById('addrPreviewBillingFull');
                var bAttnEl = document.getElementById('addrPreviewBillingAttn');
                if (bCompEl) bCompEl.textContent = mComp || (user.name || 'Registered Reseller Account');
                if (bFullEl) bFullEl.textContent = [mAddr, [mCity, mState, mPin].filter(Boolean).join(', '), user.gstin ? 'GSTIN: ' + user.gstin : ''].filter(Boolean).join(' · ') || 'No billing address saved.';
                if (bAttnEl) bAttnEl.textContent = [user.name || mComp, mPhone || user.phone].filter(Boolean).join(' · ') || 'No contact details saved.';

                // Update Preview Card 2: Dispatch & Shipping Hub
                var dispatchBadge = document.getElementById('addrPreviewDispatchBadge');
                var dispatchTitle = document.getElementById('addrPreviewDispatchTitle');
                var dispatchFull = document.getElementById('addrPreviewDispatchFull');
                var dispatchTrans = document.getElementById('addrPreviewDispatchTransporter');
                if (isSame) {
                    if (dispatchBadge) dispatchBadge.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="vertical-align:-2px; margin-right:4px;"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>Dispatch: Same as Billing';
                    if (dispatchTitle) dispatchTitle.textContent = 'Direct Storefront Delivery';
                    if (dispatchFull) dispatchFull.textContent = 'Same as billing: ' + [mAddr, mCity, mState, mPin].filter(Boolean).join(', ');
                    if (dispatchTrans) dispatchTrans.textContent = 'No preferred transporter saved.';
                } else if (customShipping) {
                    if (dispatchBadge) dispatchBadge.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="vertical-align:-2px; margin-right:4px;"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>Dispatch: Custom Godown';
                    if (dispatchTitle) dispatchTitle.textContent = customShipping.warehouse_name;
                    if (dispatchFull) dispatchFull.textContent = [customShipping.address, [customShipping.city, customShipping.state, customShipping.pincode].filter(Boolean).join(', '), customShipping.receiver_phone ? 'Phone: ' + customShipping.receiver_phone : ''].filter(Boolean).join(' · ');
                    if (dispatchTrans) dispatchTrans.textContent = customShipping.transporter ? 'Preferred Hub: ' + customShipping.transporter : 'No preferred transporter saved.';
                }

                if (typeof closeEditAddressDrawer === 'function') closeEditAddressDrawer();
                (window.showWsToast || showWsToast)(successMsg || 'Address details saved successfully!', 'success');
            }

            function restoreBtn() {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#111827" stroke-width="2.2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg> <span>Save Address</span>';
                }
            }

            fetch('/api/reseller.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify({
                    action: 'save_address',
                    csrf_token: dtGetCsrfToken(),
                    company_name: mComp,
                    phone: mPhone,
                    address: mAddr,
                    address_line1: mAddr,
                    city: mCity,
                    state: mState,
                    pincode: mPin,
                    shipping_same_as_billing: isSame,
                    custom_shipping: customShipping
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                restoreBtn();
                if (res && res.success) {
                    updateUIAndClose(res.message || 'Address saved to live database!');
                } else {
                    restoreBtn();
                    window.showWsToast((res && (res.message || res.error)) ? (res.message || res.error) : 'Could not save address.', 'error');
                }
            })
            .catch(function(err) {
                restoreBtn();
                window.showWsToast('Could not save address. Check your connection and try again.', 'error');
            });

            return false;
        };

        /* ── GST Mode Toggle ── */
        function selectGstMode(mode) {
            activeGstMode = mode;
            var cardGst = document.getElementById('gstCardGst');
            var cardNonGst = document.getElementById('gstCardNonGst');
            var compFieldWrap = document.getElementById('wsCompanyNameFieldWrap');
            var gstNumberWrap = document.getElementById('gstNumberFieldWrap');
            var nonGstNoticeWrap = document.getElementById('nonGstNoticeWrap');
            var compInput = document.getElementById('wsCompanyName');
            var gstInput = document.getElementById('wsGstNumber');

            if (mode === 'gst') {
                if (cardGst) cardGst.classList.add('selected');
                if (cardNonGst) cardNonGst.classList.remove('selected');
                if (compFieldWrap) compFieldWrap.style.display = 'flex';
                if (gstNumberWrap) gstNumberWrap.style.display = 'flex';
                if (nonGstNoticeWrap) nonGstNoticeWrap.style.display = 'none';
                if (compInput) compInput.required = true;
                if (gstInput) gstInput.required = true;
            } else {
                if (cardGst) cardGst.classList.remove('selected');
                if (cardNonGst) cardNonGst.classList.add('selected');
                if (compFieldWrap) compFieldWrap.style.display = 'none';
                if (gstNumberWrap) gstNumberWrap.style.display = 'none';
                if (nonGstNoticeWrap) nonGstNoticeWrap.style.display = 'block';
                if (compInput) compInput.required = false;
                if (gstInput) gstInput.required = false;
            }
        };

        /* ── Indian GSTIN Validation ── */
        function validateGstinInput(input) {
            var val = input.value.toUpperCase().replace(/[^0-9A-Z]/g, '');
            input.value = val;
            var stateTag = document.getElementById('gstStateDetectTag');

            var stateMap = {
                '01': 'Jammu & Kashmir', '02': 'Himachal Pradesh', '03': 'Punjab', '04': 'Chandigarh',
                '05': 'Uttarakhand', '06': 'Haryana', '07': 'Delhi', '08': 'Rajasthan',
                '09': 'Uttar Pradesh', '10': 'Bihar', '18': 'Assam', '19': 'West Bengal',
                '20': 'Jharkhand', '21': 'Odisha', '22': 'Chhattisgarh', '23': 'Madhya Pradesh',
                '24': 'Gujarat', '27': 'Maharashtra', '29': 'Karnataka', '30': 'Goa',
                '32': 'Kerala', '33': 'Tamil Nadu', '36': 'Telangana', '37': 'Andhra Pradesh'
            };

            if (val.length >= 2) {
                var prefix = val.substring(0, 2);
                var detectedState = stateMap[prefix];
                if (detectedState && stateTag) {
                    stateTag.textContent = 'State: ' + detectedState + ' (' + prefix + ')';
                }
            }
        };

        /* ── Render Orders Table & Mobile Cards ── */
        function getWsStatusBadgeHtml(status) {
            var s = String(status || '').toLowerCase();
            if (s === 'delivered') {
                return `<span class="ws-status-badge delivered" style="display:inline-flex; align-items:center; gap:3px;"><svg style="width:11px;height:11px;stroke:currentColor;fill:none;stroke-width:2.5;" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"></polyline></svg> DELIVERED</span>`;
            }
            if (s === 'shipped') {
                return `<span class="ws-status-badge shipped" style="display:inline-flex; align-items:center; gap:3px;"><svg style="width:11px;height:11px;stroke:currentColor;fill:none;stroke-width:2.5;" viewBox="0 0 24 24"><path d="M1 3h15v13H1z"></path><path d="M16 8h4l3 3v5h-7V8z"></path><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg> SHIPPED</span>`;
            }
            if (s === 'processing') {
                return `<span class="ws-status-badge processing" style="display:inline-flex; align-items:center; gap:3px;"><svg style="width:11px;height:11px;stroke:currentColor;fill:none;stroke-width:2.5;" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg> PROCESSING</span>`;
            }
            var allowedStatuses = ['pending', 'confirmed', 'unfulfilled', 'packed', 'dispatched', 'out_for_delivery', 'cancelled', 'returned', 'refunded'];
            var safeClass = allowedStatuses.indexOf(s) !== -1 ? s : 'pending';
            return `<span class="ws-status-badge ${safeClass}">${escapeWsHtml(status || 'Pending')}</span>`;
        }

        function renderOrdersView(orders) {
            var tbody = document.getElementById('wsOrdersTbody');
            var mobContainer = document.getElementById('wsMobileOrdersCards');
            var overviewContainer = document.getElementById('overviewOrdersContainer');

            if (!tbody || !mobContainer) return;

            tbody.innerHTML = '';
            mobContainer.innerHTML = '';

            if (orders.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:30px; color:#6B6358;">No matching reseller orders found.</td></tr>';
                mobContainer.innerHTML = '<div style="text-align:center; padding:30px; color:#6B6358; font-weight:600;">No matching orders found.</div>';
                return;
            }

            orders.forEach(function(o) {
                var status = o.fulfillment_status || o.status || 'Pending';
                var badgeHtml = getWsStatusBadgeHtml(status);
                var awb = String(o.awb || o.tracking_number || '');
                if (awb.indexOf('TRK-') === 0) awb = '';
                var courierLabel = o.courier && awb ? escapeWsHtml(o.courier + ' • ' + awb) : 'Courier tracking not assigned';
                var orderId = escapeWsHtml(o.order_number || o.id || '—');
                var orderDate = escapeWsHtml(o.date || o.created_at || '—');
                var productName = escapeWsHtml(o.productName || o.product_name || 'Reseller order');
                var sku = escapeWsHtml(o.sku || '—');
                var image = String(o.image || o.product_image || '/assets/images/no-image.svg');
                if (!/^https:\/\//i.test(image) && !(image.charAt(0) === '/' && image.charAt(1) !== '/')) image = '/assets/images/no-image.svg';
                image = escapeWsHtml(image);
                var quantity = Number(o.qty || o.quantity || 0);
                if (!Number.isFinite(quantity) || quantity < 0) quantity = 0;
                var total = Number(o.total || o.total_amount || 0);
                if (!Number.isFinite(total) || total < 0) total = 0;
                var orderArg = resellerOrderActionArgument(o);

                // 1. Desktop Row
                var tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="ws-order-id-cell"><span style="font-weight:800; padding:2px 7px; background:#FAF8F4; border:1px solid rgba(212,175,55,0.3); border-radius:6px;">${orderId}</span></td>
                    <td style="color:#6B6358; font-weight:600; font-size:0.78rem;">${orderDate}</td>
                    <td>
                        <div class="ws-prod-mini-cell">
                            <img src="${image}" alt="${productName}" class="ws-prod-mini-img" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                            <div>
                                <strong style="font-size:0.84rem; color:var(--ws-text-main); font-family:var(--ws-font-serif);">${productName}</strong>
                                <div style="font-size:0.72rem; color:var(--ws-text-muted);">SKU: ${sku} • ${courierLabel}</div>
                            </div>
                        </div>
                    </td>
                    <td><strong style="font-size:0.84rem;">${quantity} Pcs</strong></td>
                    <td><strong style="color:var(--ws-gold-primary); font-size:0.92rem;">₹${total.toLocaleString('en-IN')}</strong></td>
                    <td>${badgeHtml}</td>
                    <td>
                        <div style="display:flex; gap:6px;">
                            <button class="ws-btn ws-btn-secondary ws-btn-sm" style="font-weight:700;" onclick="openResellerOrderAction('${orderArg}', 'details')">
                                Details
                            </button>
                            <button class="ws-btn ws-btn-primary ws-btn-sm" style="font-weight:700;" onclick="openResellerOrderAction('${orderArg}', 'invoice')">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" style="display:inline-block; vertical-align:middle;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg> <span>Order Summary</span>
                            </button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);

                // 2. Mobile Card
                var card = document.createElement('div');
                card.className = 'ws-mob-order-card';
                card.innerHTML = `
                    <div class="ws-mob-order-top">
                        <span class="ws-order-id-cell" style="font-size:0.84rem; font-weight:800; padding:2px 7px; background:#FAF8F4; border:1px solid rgba(212,175,55,0.3); border-radius:6px;">${orderId}</span>
                        ${badgeHtml}
                    </div>
                    <div class="ws-mob-order-body">
                        <img src="${image}" alt="${productName}" class="ws-mob-order-img" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                        <div class="ws-mob-order-info">
                            <h4 class="ws-mob-order-title">${productName}</h4>
                            <div class="ws-mob-order-meta"><span style="color:#B45309; font-weight:700;">${orderDate}</span> • Lot: <strong>${quantity} Pcs</strong></div>
                            <div class="ws-mob-order-meta">${courierLabel}</div>
                            <div class="ws-mob-order-price-row" style="margin-top:2px;">
                                <span class="ws-mob-order-price">₹${total.toLocaleString('en-IN')}</span>
                            </div>
                        </div>
                    </div>
                    <div class="ws-mob-order-actions">
                        <button class="ws-btn ws-btn-secondary ws-btn-sm" style="font-weight:700; display:inline-flex; align-items:center; justify-content:center; gap:4px;" onclick="openResellerOrderAction('${orderArg}', 'details')">
                            <svg style="width:13px;height:13px;stroke:currentColor;fill:none;stroke-width:2;" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg> Details
                        </button>
                        <button class="ws-btn ws-btn-primary ws-btn-sm" style="font-weight:700; display:inline-flex; align-items:center; justify-content:center; gap:4px;" onclick="openResellerOrderAction('${orderArg}', 'invoice')">
                            <svg style="width:13px;height:13px;stroke:#FFFFFF;fill:none;stroke-width:2;" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg> Order Statement
                        </button>
                    </div>
                `;
                mobContainer.appendChild(card);
            });

            // Populate Overview Recent Snapshot (First 3)
            if (overviewContainer) {
                overviewContainer.innerHTML = '';
                var recent3 = orders.slice(0, 3);
                var overList = document.createElement('div');
                overList.className = 'ws-mobile-order-cards';
                overList.style.display = 'flex';
                recent3.forEach(function(o) {
                    var badgeHtml = getWsStatusBadgeHtml(o.fulfillment_status || o.status);
                    var orderId = escapeWsHtml(o.order_number || o.id || '—');
                    var orderDate = escapeWsHtml(o.date || o.created_at || '—');
                    var productName = escapeWsHtml(o.productName || o.product_name || 'Reseller order');
                    var image = String(o.image || o.product_image || '/assets/images/no-image.svg');
                    if (!/^https:\/\//i.test(image) && !(image.charAt(0) === '/' && image.charAt(1) !== '/')) image = '/assets/images/no-image.svg';
                    image = escapeWsHtml(image);
                    var quantity = Number(o.qty || o.quantity || 0);
                    if (!Number.isFinite(quantity) || quantity < 0) quantity = 0;
                    var total = Number(o.total || o.total_amount || 0);
                    if (!Number.isFinite(total) || total < 0) total = 0;
                    var orderArg = resellerOrderActionArgument(o);
                    var card = document.createElement('div');
                    card.className = 'ws-mob-order-card';
                    card.innerHTML = `
                        <div class="ws-mob-order-top">
                            <span class="ws-order-id-cell" style="font-size:0.84rem; font-weight:800; padding:2px 7px; background:#FAF8F4; border:1px solid rgba(212,175,55,0.3); border-radius:6px;">${orderId}</span>
                            ${badgeHtml}
                        </div>
                        <div class="ws-mob-order-body">
                            <img src="${image}" alt="${productName}" class="ws-mob-order-img" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                            <div class="ws-mob-order-info">
                                <h4 class="ws-mob-order-title">${productName}</h4>
                                <div class="ws-mob-order-meta"><span style="color:#B45309; font-weight:700;">${orderDate}</span> • Lot: <strong>${quantity} Pcs</strong></div>
                                <div class="ws-mob-order-meta">${escapeWsHtml(o.courier && o.awb ? (o.courier + ' • ' + o.awb) : 'Courier tracking not assigned')}</div>
                                <div class="ws-mob-order-price-row" style="margin-top:6px; display:flex; justify-content:space-between; align-items:center;">
                                    <span class="ws-mob-order-price">₹${total.toLocaleString('en-IN')}</span>
                                    <button class="ws-btn ws-btn-primary ws-btn-sm" style="font-weight:700; display:inline-flex; align-items:center; gap:4px;" onclick="openResellerOrderAction('${orderArg}', 'invoice')">
                                        <svg style="width:12px;height:12px;stroke:#FFFFFF;fill:none;stroke-width:2;" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg> Order Statement
                                    </button>
                                </div>
                            </div>
                        </div>
                    `;
                    overList.appendChild(card);
                });
                overviewContainer.appendChild(overList);
            }
        }

        /* ── Filter Orders Controller ── */
        function filterOrdersTable() {
            var input = document.getElementById('wsOrdersSearchInput');
            var search = (input ? input.value : '').toLowerCase().trim();
            var clearBtn = document.getElementById('wsOrdersSearchClear');
            if (clearBtn) clearBtn.style.display = search ? 'flex' : 'none';

            var filtered = activeOrdersList.filter(function(o) {
                var status = String(o.fulfillment_status || o.status || '').toLowerCase();
                var matchStatus = (currentOrderStatusFilter === 'all') || (status === currentOrderStatusFilter.toLowerCase());
                var matchSearch = !search ||
                    String(o.order_number || o.id || '').toLowerCase().includes(search) ||
                    String(o.productName || o.product_name || '').toLowerCase().includes(search) ||
                    String(o.courier || o.courier_name || '').toLowerCase().includes(search) ||
                    String(o.awb || o.tracking_number || '').toLowerCase().includes(search);
                return matchStatus && matchSearch;
            });
            renderOrdersView(filtered);
        };

        function clearOrdersSearch() {
            var input = document.getElementById('wsOrdersSearchInput');
            if (input) {
                input.value = '';
                input.focus();
            }
            var clearBtn = document.getElementById('wsOrdersSearchClear');
            if (clearBtn) clearBtn.style.display = 'none';
            filterOrdersTable();
        };

        function setOrderStatusFilter(status, btn) {
            currentOrderStatusFilter = status;
            btn.parentElement.querySelectorAll('button').forEach(function(b) {
                b.classList.remove('active');
            });
            if (btn) btn.classList.add('active');
            filterOrdersTable();
        };

        /* ════════════════════════════════════════════════════
           ANALYTICS ENGINE: MODES (OVERVIEW/SALES/REVENUE) & DATE RANGES
        ════════════════════════════════════════════════════ */
        var analyticsMode = 'overview';
        var currentSelectedDateRange = 'week';

        function getAnalyticsDateBounds(range) {
            var now = new Date();
            var start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
            var end = new Date(start);
            end.setDate(end.getDate() + 1);
            if (range && typeof range === 'object' && range.type === 'custom') {
                start = new Date(range.start + 'T00:00:00');
                end = new Date(range.end + 'T00:00:00');
                end.setDate(end.getDate() + 1);
            } else if (range === 'week') {
                var weekday = (start.getDay() + 6) % 7;
                start.setDate(start.getDate() - weekday);
                end = new Date(start);
                end.setDate(end.getDate() + 7);
            } else if (range === 'month') {
                start = new Date(now.getFullYear(), now.getMonth(), 1);
                end = new Date(now.getFullYear(), now.getMonth() + 1, 1);
            } else if (range === 'last_month') {
                start = new Date(now.getFullYear(), now.getMonth() - 1, 1);
                end = new Date(now.getFullYear(), now.getMonth(), 1);
            } else if (range === 'year') {
                var fiscalStartYear = now.getMonth() >= 3 ? now.getFullYear() : now.getFullYear() - 1;
                start = new Date(fiscalStartYear, 3, 1);
                end = new Date(fiscalStartYear + 1, 3, 1);
            }
            return { start: start, end: end };
        }

        function filterAnalyticsOrders(orders, range) {
            var bounds = getAnalyticsDateBounds(range);
            if (!bounds || !Array.isArray(orders)) return [];
            return orders.filter(function(order) {
                var rawDate = order.created_at || order.date || order.order_date || '';
                var dateParts = String(rawDate).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
                var orderDate = dateParts
                    ? new Date(Number(dateParts[1]), Number(dateParts[2]) - 1, Number(dateParts[3]), Number(dateParts[4] || 0), Number(dateParts[5] || 0), Number(dateParts[6] || 0))
                    : new Date(rawDate);
                return !isNaN(orderDate.getTime()) && orderDate >= bounds.start && orderDate < bounds.end;
            });
        }

        var WS_ICONS = {
            calendar: '<svg class="ws-ico gold" style="margin-right:4px;" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>',
            dress: '<svg class="ws-ico gold" style="margin-right:5px;" viewBox="0 0 24 24"><path d="M20.38 3.46L16 2 12 5.5 8 2l-4.38 1.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"></path></svg>',
            package: '<svg class="ws-ico" style="width:13px;height:13px;margin-right:3px;stroke:#FFFFFF;" viewBox="0 0 24 24"><line x1="16.5" y1="9.4" x2="7.5" y2="4.21"></line><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>',
            card: '<svg class="ws-ico" style="width:13px;height:13px;margin-right:3px;stroke:#FFFFFF;" viewBox="0 0 24 24"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>'
        };

        function getDynamicAnalyticsData(mode, range) {
            var allOrders = Array.isArray(window.b2bOrders) ? window.b2bOrders : (Array.isArray(activeOrdersList) ? activeOrdersList : []);
            var orders = filterAnalyticsOrders(allOrders, range);
            window.b2bAnalyticsOrders = orders;
            var kpis = window.b2bKpis || {};
            var totalOrders = orders.length;
            var lifetimeOrderCount = allOrders.length;
            var totalSpend = orders.reduce(function(acc, o) { return acc + Number(o.total || o.total_amount || 0); }, 0);
            var totalUnits = orders.reduce(function(acc, o) { return acc + Number(o.items_count || 0); }, 0);
            var commissionRate = Number(kpis.commission_rate || 0);
            var hasCommissionRate = commissionRate > 0;
            var totalEarnings = Math.round(totalSpend * (commissionRate / 100));
            var pendingOrders = orders.filter(function(o) {
                var s = String(o.fulfillment_status || o.status || '').toLowerCase();
                return ['pending', 'confirmed', 'processing', 'packed', 'unfulfilled', 'in transit', 'in_transit', 'dispatched', 'shipped', 'out_for_delivery'].indexOf(s) !== -1;
            }).length;
            var creditLimit = Number(kpis.credit_limit || 0);
            var outstanding = Number(kpis.outstanding_balance || 0);
            var availableBal = Math.max(0, creditLimit - outstanding);
            var tierName = String(kpis.tier || 'Not assigned');
            var targetQuota = Number(kpis.monthly_target || 0);
            var targetAchieved = totalSpend;
            var targetRemaining = Math.max(0, targetQuota - targetAchieved);
            var gaugePct = targetQuota > 0 ? Math.min(100, Math.round((targetAchieved / targetQuota) * 100)) : 0;
            var gaugeOffset = Math.round(251 - (251 * (gaugePct / 100)));

            var cats = [
                { name: "Pure Silk & Zari Sarees", val: '—', fill: 0 },
                { name: "Bridal Velvet & Zardosi Lehengas", val: '—', fill: 0 },
                { name: "Royal Anarkali Kurti Sets", val: '—', fill: 0 },
                { name: "Georgette & Chanderi Fabrics", val: '—', fill: 0 }
            ];

            var cards = [];
            if (mode === 'sales') {
                cards = [
                    { label: "Reseller Orders in Range", val: totalOrders + " Orders", pill: totalOrders > 0 ? "Recorded" : "No orders", isGold: true },
                    { label: "Order Line Items", val: totalUnits + " Lines", pill: "Quantity data unavailable", isGold: false },
                    { label: "Consignments in Transit", val: pendingOrders + " Lots", pill: pendingOrders > 0 ? "Dispatching" : "Cleared", isGold: false },
                    { label: "Courier Delivery", val: "See orders", pill: "Tracking by order", isGold: true }
                ];
            } else if (mode === 'revenue') {
                cards = [
                    { label: "Reseller Order Value", val: "₹" + totalSpend.toLocaleString('en-IN'), pill: "Order totals in range", isGold: true },
                    { label: "Estimated Commission", val: hasCommissionRate ? ("₹" + totalEarnings.toLocaleString('en-IN')) : '—', pill: hasCommissionRate ? (commissionRate + "% Configured Rate") : 'Rate not configured', isGold: false },
                    { label: "Tier Rebate", val: "—", pill: "No rebate ledger", isGold: false },
                    { label: "Net Inflow", val: "—", pill: "Payment ledger required", isGold: true }
                ];
            } else {
                cards = [
                    { label: "Reseller Account Tier", val: tierName, pill: "From account profile", isGold: true },
                    { label: "Total Reseller Orders", val: String(totalOrders), pill: pendingOrders + " In Progress", isGold: false },
                    { label: "Order Line Items", val: totalUnits + " Lines", pill: "Quantity data unavailable", isGold: false },
                    { label: "Reseller Order Value", val: "₹" + totalSpend.toLocaleString('en-IN'), pill: "Order totals in range", isGold: true }
                ];
            }

            return {
                sub: "Reseller account orders matching the selected date range.",
                cards: cards,
                chartTitle: mode === 'sales' ? "Order Line Volume" : (mode === 'revenue' ? "Reseller Order Value (₹)" : "Monthly Reseller Order Value"),
                barActive: new Date().getMonth(),
                gauge: {
                    pct: targetQuota > 0 ? gaugePct + "%" : '—',
                    offset: gaugeOffset,
                    badge: "Order value tracking",
                    desc: targetQuota > 0 ? ("Recorded reseller order value: <strong>₹" + totalSpend.toLocaleString('en-IN') + "</strong>. Remaining to configured target: <strong>₹" + targetRemaining.toLocaleString('en-IN') + "</strong>.") : "A reseller order target has not been configured.",
                    target: targetQuota > 0 ? "₹" + targetQuota.toLocaleString('en-IN') : '—',
                    rev: "₹" + totalSpend.toLocaleString('en-IN'),
                    today: "—"
                },
                catTitle: WS_ICONS.dress + " Category Breakdown (not tracked)",
                cats: cats,
                kpis: [
                    { label: "Configured Commission Rate", num: hasCommissionRate ? (commissionRate + "%") : '—', sub: hasCommissionRate ? "Account rate; payout is not verified here" : "No commission rate configured" },
                    { label: "Customer Delivery TAT", num: "—", sub: "Customer delivery dates are not tracked" },
                    { label: "Estimated Commission", num: hasCommissionRate ? ("₹" + totalEarnings.toLocaleString('en-IN')) : '—', sub: hasCommissionRate ? "Calculated from order value and configured rate" : "Commission is not configured" },
                    { label: "Customer Repeat Rate", num: "—", sub: "End-customer orders and ratings are not linked" }
                ],
                milestoneBadge: "Account profile",
                milestoneVal: tierName + " Member",
                milestoneDesc: "Order milestone shown for reference. Tier benefits and rebates are not configured in this dashboard."
            };
        }

        function updateDashboardAnalytics() {
            var data = getDynamicAnalyticsData(analyticsMode, currentSelectedDateRange);

            // 1. Update Subtitle
            var subEl = document.getElementById('statsSubtitle');
            if (subEl) subEl.textContent = data.sub;

            // 2. Update Top 4 Metric Cards
            for (var i = 0; i < 4; i++) {
                var c = data.cards[i];
                var lbl = document.getElementById('statLabel' + (i + 1));
                var val = document.getElementById('statVal' + (i + 1));
                var pill = document.getElementById('statPill' + (i + 1));
                if (lbl && c) lbl.textContent = c.label;
                if (val && c) {
                    val.textContent = c.val;
                    if (c.isGold) {
                        val.style.color = 'var(--ws-gold-primary)';
                    } else {
                        val.style.color = 'var(--ws-text-main)';
                    }
                }
                if (pill && c) pill.textContent = c.pill;
            }

            // Update 3D Corner Tag dynamically based on tier
            var ribbonTag = document.getElementById('wsTierRibbonTag');
            var ribbonText = document.getElementById('wsTierRibbonText');
            if (ribbonTag && ribbonText && analyticsMode === 'overview') {
                var tierVal = String((window.b2bKpis || {}).tier || '').trim();
                ribbonTag.className = 'ws-tier-ribbon-tag';
                ribbonText.textContent = tierVal ? tierVal.toUpperCase() : 'NOT ASSIGNED';
            }

            // 3. Update Bar Chart Active Column & Title
            var chartTitleEl = document.getElementById('chartTitle');
            if (chartTitleEl) chartTitleEl.innerHTML = data.chartTitle;

            for (var b = 0; b < 12; b++) {
                var col = document.getElementById('barMonth' + b);
                if (col) {
                    col.classList.remove('active');
                    if (b === data.barActive) col.classList.add('active');
                }
            }

            // 4. Update Target Gauge
            var gVal = document.getElementById('targetGaugeVal');
            var gBadge = document.getElementById('targetGaugeBadge');
            var gFill = document.getElementById('targetGaugeFill');
            var gDesc = document.getElementById('targetGaugeDesc');
            var gTarget = document.getElementById('gStatTarget');
            var gRev = document.getElementById('gStatRevenue');
            var gToday = document.getElementById('gStatToday');

            if (gVal) gVal.textContent = data.gauge.pct;
            if (gBadge) gBadge.textContent = data.gauge.badge;
            if (gFill) gFill.style.strokeDashoffset = data.gauge.offset;
            if (gDesc) gDesc.innerHTML = data.gauge.desc;
            if (gTarget) gTarget.textContent = data.gauge.target;
            if (gRev) gRev.textContent = data.gauge.rev;
            if (gToday) gToday.textContent = data.gauge.today;

            // 5. Update Category Breakdown List
            var catTitleEl = document.getElementById('catBreakdownTitle');
            if (catTitleEl) catTitleEl.innerHTML = data.catTitle;

            var catList = document.getElementById('catProgList');
            if (catList && data.cats) {
                catList.innerHTML = '';
                data.cats.forEach(function(item) {
                    var row = document.createElement('div');
                    row.className = 'ws-cat-prog-item';
                    row.innerHTML = `
                        <div class="ws-cat-prog-header">
                            <span class="ws-cat-prog-name">${item.name}</span>
                            <span class="ws-cat-prog-val">${item.val}</span>
                        </div>
                        <div class="ws-cat-prog-track">
                            <div class="ws-cat-prog-fill" style="width: ${item.fill}%;"></div>
                        </div>
                    `;
                    catList.appendChild(row);
                });
            }

            // 6. Update KPIs Grid
            var kpiContainer = document.getElementById('kpiGrid');
            if (kpiContainer && data.kpis) {
                kpiContainer.innerHTML = '';
                data.kpis.forEach(function(k) {
                    var box = document.createElement('div');
                    box.className = 'ws-kpi-box';
                    box.innerHTML = `
                        <div class="ws-kpi-label">${k.label}</div>
                        <div class="ws-kpi-num">${k.num}</div>
                        <div class="ws-kpi-sub">${k.sub}</div>
                    `;
                    kpiContainer.appendChild(box);
                });
            }

            // 7. Update Milestone
            var mBadge = document.getElementById('statsMilestoneBadge');
            var mVal = document.getElementById('statsMilestoneVal');
            var mDesc = document.getElementById('statsMilestoneDesc');
            if (mBadge) mBadge.textContent = data.milestoneBadge;
            if (mVal) mVal.textContent = data.milestoneVal;
            if (mDesc) mDesc.textContent = data.milestoneDesc;
            if (typeof window.renderRealSalesChart === 'function') window.renderRealSalesChart(currentSalesChartStyle);
        };

        function setOverviewFilter(mode, btn) {
            analyticsMode = mode;
            if (btn && btn.parentElement) {
                btn.parentElement.querySelectorAll('button').forEach(function(b) {
                    b.classList.remove('active');
                });
                btn.classList.add('active');
            }
            updateDashboardAnalytics();
            showWsToast(' Switched to ' + mode.toUpperCase() + ' Analytics Mode');
        };

        /* ── Date Range Modal Controller ── */
        function openDateRangePicker() {
            showModal('wsDateRangeModal');
        };

        function closeDateRangeModal() {
            hideModal('wsDateRangeModal');
        };

        function applyDatePreset(presetKey, label) {
            currentSelectedDateRange = presetKey;

            var labelEl = document.getElementById('selectedDateRangeLabel');
            if (labelEl) labelEl.textContent = label;

            // Highlight selected button inside modal
            var modalButtons = document.querySelectorAll('#datePresetButtons button');
            modalButtons.forEach(function(b) {
                b.className = 'ws-btn ws-btn-secondary';
                if (b.getAttribute('onclick') && b.getAttribute('onclick').includes(presetKey)) {
                    b.className = 'ws-btn ws-btn-primary';
                }
            });

            closeDateRangeModal();
            updateDashboardAnalytics();
            showWsToast(' Applied Date Filter: ' + label);
        };

        function applyCustomDateRange() {
            var s = document.getElementById('customStartDate').value;
            var e = document.getElementById('customEndDate').value;
            if (!s || !e) {
                showWsToast('Please select both start and end dates.', 'error');
                return;
            }
            if (new Date(s) > new Date(e)) {
                showWsToast('Start date cannot be after end date.', 'error');
                return;
            }

            var formatD = function(dStr) {
                var d = new Date(dStr);
                var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                return months[d.getMonth()] + ' ' + String(d.getDate()).padStart(2, '0');
            };

            var label = formatD(s) + ' - ' + formatD(e);
            currentSelectedDateRange = { type: 'custom', start: s, end: e };
            var labelEl = document.getElementById('selectedDateRangeLabel');
            if (labelEl) labelEl.textContent = label;

            // Reset preset active buttons
            var modalButtons = document.querySelectorAll('#datePresetButtons button');
            modalButtons.forEach(function(b) {
                b.className = 'ws-btn ws-btn-secondary';
            });

            closeDateRangeModal();
            updateDashboardAnalytics();
            showWsToast(' Applied Custom Calendar Range: ' + label);
        };

        function handleGlobalQuickSearch(input) {
            var val = input.value.trim().toLowerCase();
            if (!val) return;
            var match = activeOrdersList.find(function(o) {
                return String(o.order_number || o.id || '').toLowerCase().includes(val) ||
                    String(o.productName || o.product_name || '').toLowerCase().includes(val) ||
                    String(o.sku || '').toLowerCase().includes(val);
            });
            if (match) {
                viewOrderDetails(match);
            }
        };

        /* ── Render Reports Table & Mobile Cards ── */
        var currentReportCategoryFilter = 'all';
        var currentReportSearchQuery = '';

        function renderReportsView(orders) {
            var tbody = document.getElementById('wsReportsTbody');
            var mobContainer = document.getElementById('wsMobileReportsCards');
            if (!tbody || !mobContainer) return;

            tbody.innerHTML = '';
            mobContainer.innerHTML = '';

            var filtered = (orders || activeOrdersList).filter(function(o) {
                var matchCat = true;
                if (currentReportCategoryFilter !== 'all') {
                    var prodLow = (o.productName || '').toLowerCase();
                    matchCat = prodLow.includes(currentReportCategoryFilter);
                }
                var matchSearch = true;
                if (currentReportSearchQuery) {
                    var q = currentReportSearchQuery.toLowerCase();
                    matchSearch = (o.id || '').toLowerCase().includes(q) ||
                                  (o.productName || '').toLowerCase().includes(q) ||
                                  (o.sku || '').toLowerCase().includes(q) ||
                                  (o.hsn || '').toLowerCase().includes(q) ||
                                  (o.payment || '').toLowerCase().includes(q);
                }
                return matchCat && matchSearch;
            });

            // Update Report KPIs
            var totalTurnover = filtered.reduce(function(acc, o) { return acc + Number(o.total || 0); }, 0);
            var totalTax = filtered.reduce(function(acc, o) { return acc + Number(o.tax || 0); }, 0);
            var totalUnits = filtered.reduce(function(acc, o) { return acc + Number(o.qty || 0); }, 0);
            var avgValue = filtered.length ? Math.round(totalTurnover / filtered.length) : 0;

            var elTurnover = document.getElementById('repKpiTurnover');
            var elTax = document.getElementById('repKpiItc');
            var elUnits = document.getElementById('repKpiUnits');
            var elAvg = document.getElementById('repKpiAvg');

            if (elTurnover) elTurnover.textContent = '₹' + totalTurnover.toLocaleString('en-IN');
            if (elTax) elTax.textContent = '₹' + totalTax.toLocaleString('en-IN');
            if (elUnits) elUnits.textContent = totalUnits + ' Pcs';
            if (elAvg) elAvg.textContent = '₹' + avgValue.toLocaleString('en-IN');

            if (filtered.length === 0) {
                tbody.innerHTML = '<tr><td colspan="10" style="text-align:center; padding:30px; color:#6B6358;">No matching report consignments found.</td></tr>';
                mobContainer.innerHTML = '<div style="text-align:center; padding:30px; color:#6B6358; font-weight:600;">No matching report consignments found.</div>';
                return;
            }

            filtered.forEach(function(o) {
                var orderId = escapeWsHtml(o.order_number || o.id || '—');
                var orderDate = escapeWsHtml(o.date || o.created_at || '—');
                var hsn = escapeWsHtml(o.hsn || '—');
                var productName = escapeWsHtml(o.productName || o.product_name || 'Reseller order');
                var image = resellerSafeImageUrl(o.image || o.product_image);
                var sku = escapeWsHtml(o.sku || '—');
                var courier = escapeWsHtml(o.courier || o.courier_name || 'Courier not assigned');
                var payment = String(o.payment || o.payment_method || 'Not recorded');
                var paymentLabel = escapeWsHtml(payment.split('(')[0]);
                var qty = Number(o.qty || o.quantity || 0);
                if (!Number.isFinite(qty) || qty < 0) qty = 0;
                var total = Number(o.total || o.total_amount || 0);
                var subtotal = Number(o.subtotal || 0);
                var tax = Number(o.tax || o.gst_amount || 0);
                if (!Number.isFinite(total)) total = 0;
                if (!Number.isFinite(subtotal)) subtotal = 0;
                if (!Number.isFinite(tax)) tax = 0;
                var orderArg = resellerOrderActionArgument(o);
                // 1. Desktop Table Row
                var tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="ws-order-id-cell">${orderId}</td>
                    <td style="font-size:0.78rem; color:#6B6358; white-space:nowrap;">${orderDate}</td>
                    <td><span style="font-family:monospace; background:var(--ws-gold-light); color:var(--ws-gold-primary); padding:2px 6px; border-radius:4px; font-weight:700;">${hsn}</span></td>
                    <td>
                        <div class="ws-prod-mini-cell">
                            <img src="${image}" alt="${productName}" class="ws-prod-mini-img" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                            <div>
                                <strong style="font-size:0.84rem; color:var(--ws-text-main);">${productName}</strong>
                                <div style="font-size:0.72rem; color:var(--ws-text-muted);">SKU: ${sku} • ${courier}</div>
                            </div>
                        </div>
                    </td>
                    <td><strong style="font-size:0.84rem;">${qty}</strong></td>
                    <td>₹${subtotal.toLocaleString('en-IN')}</td>
                    <td style="color:#10B981; font-weight:700;">₹${tax.toLocaleString('en-IN')}</td>
                    <td><strong style="color:var(--ws-gold-primary); font-size:0.90rem;">₹${total.toLocaleString('en-IN')}</strong></td>
                    <td style="font-size:0.76rem; color:var(--ws-text-muted);">${escapeWsHtml(payment)}</td>
                    <td>
                        <div style="display:flex; gap:6px;">
                            <button class="ws-btn ws-btn-primary ws-btn-sm" onclick="openResellerOrderAction('${orderArg}', 'invoice')" title="Print order statement">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" style="display:inline-block; vertical-align:middle;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg> <span>Bill</span>
                            </button>
                            <button class="ws-btn ws-btn-secondary ws-btn-sm" onclick="openResellerOrderAction('${orderArg}', 'details')" title="View Details" style="display:inline-flex; align-items:center; justify-content:center; padding:4px 8px;">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);

                // 2. Mobile Responsive Report Card
                var card = document.createElement('div');
                card.className = 'ws-mob-report-card';
                card.innerHTML = `
                    <div class="ws-mob-rep-top">
                        <div>
                            <span class="ws-order-id-cell" style="font-size:0.90rem;">${orderId}</span>
                            <span style="font-size:0.72rem; color:var(--ws-text-muted); margin-left:6px; display:inline-flex; align-items:center; gap:3px;">
                                <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                <span>${orderDate}</span>
                            </span>
                        </div>
                        <span class="ws-status-badge delivered" style="font-size:0.65rem; display:inline-flex; align-items:center; gap:3px;">
                            <svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span>Order record</span>
                        </span>
                    </div>

                    <div class="ws-mob-rep-body">
                        <img src="${image}" alt="${productName}" class="ws-mob-rep-img" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                        <div class="ws-mob-rep-info">
                            <h4 style="font-size:0.88rem; font-weight:700; color:var(--ws-text-main); line-height:1.25; margin-bottom:2px;">${productName}</h4>
                            <div style="font-size:0.74rem; color:var(--ws-text-muted);">
                                SKU: <strong>${sku}</strong> • HSN: <strong style="color:var(--ws-gold-primary); font-family:monospace;">${hsn}</strong>
                            </div>
                            <div style="font-size:0.76rem; font-weight:700; color:var(--ws-text-main); margin-top:2px;">
                                Quantity Lot: <span style="color:var(--ws-gold-primary);">${qty} Pcs</span>
                            </div>
                        </div>
                    </div>

                    <div class="ws-mob-rep-tax-grid">
                        <div>
                            <span style="color:var(--ws-text-muted); font-size:0.68rem; display:block;">Taxable Base:</span>
                            <strong style="color:var(--ws-text-main);">₹${subtotal.toLocaleString('en-IN')}</strong>
                        </div>
                        <div>
                            <span style="color:var(--ws-text-muted); font-size:0.68rem; display:block;">Recorded GST Amount:</span>
                            <strong style="color:#10B981;">₹${tax.toLocaleString('en-IN')}</strong>
                        </div>
                        <div>
                            <span style="color:var(--ws-text-muted); font-size:0.68rem; display:block;">Payment Instrument:</span>
                            <span style="color:var(--ws-text-sub); font-size:0.72rem; font-weight:600;">${paymentLabel}</span>
                        </div>
                        <div>
                            <span style="color:var(--ws-text-muted); font-size:0.68rem; display:block;">Total order amount:</span>
                            <strong style="color:var(--ws-gold-primary); font-size:0.92rem;">₹${total.toLocaleString('en-IN')}</strong>
                        </div>
                    </div>

                    <div class="ws-mob-rep-actions">
                        <button class="ws-btn ws-btn-primary ws-btn-sm" style="width:100%; justify-content:center;" onclick="openResellerOrderAction('${orderArg}', 'invoice')">
                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" style="display:inline-block; vertical-align:middle;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg> <span>Download Order Statement</span>
                        </button>
                        <button class="ws-btn ws-btn-secondary ws-btn-sm" style="width:100%; justify-content:center;" onclick="openResellerOrderAction('${orderArg}', 'details')">
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" style="display:inline-block; vertical-align:middle;"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg> <span>View Details</span>
                        </button>
                    </div>
                `;
                mobContainer.appendChild(card);
            });
        }

        function filterReportsByCategory(category, btn) {
            currentReportCategoryFilter = category;
            if (btn && btn.parentElement) {
                btn.parentElement.querySelectorAll('button').forEach(function(b) { b.classList.remove('active'); });
                btn.classList.add('active');
            }
            renderReportsView(activeOrdersList);
        };

        function handleReportSearch(val) {
            currentReportSearchQuery = val.trim();
            var clearBtn = document.getElementById('reportSearchClear');
            if (clearBtn) clearBtn.style.display = val.trim() ? 'flex' : 'none';
            renderReportsView(activeOrdersList);
        };

        function clearReportSearch() {
            var input = document.getElementById('reportSearchInput');
            if (input) {
                input.value = '';
                input.focus();
            }
            var clearBtn = document.getElementById('reportSearchClear');
            if (clearBtn) clearBtn.style.display = 'none';
            currentReportSearchQuery = '';
            renderReportsView(activeOrdersList);
        };

        /* ── Formal Printable Reseller Procurement Audit Report ── */
        function printWholesaleReport() {
            var modal = document.getElementById('wsPrintableAuditReportModal');
            if (modal) {
                var user = window.b2bUser || (function() {
                    try {
                        var raw = localStorage.getItem('dtbrands_user');
                        return raw ? JSON.parse(raw) : {};
                    } catch(e) { return {}; }
                })();
                var comp = user.companyName || user.company_name || user.business_name || user.name || 'Registered Reseller Account';
                var gst = user.gst_number || user.gstin || 'Not recorded';
                var rep = user.name || 'Authorized Reseller';
                var period = (function() { var now = new Date(); var start = now.getMonth() >= 3 ? now.getFullYear() : now.getFullYear() - 1; return 'FY ' + start + '-' + String(start + 1).slice(-2); })();
                var escapeText = function(value) { return String(value || '').replace(/[&<>"']/g, function(ch) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]; }); };

                var repInfoEl = document.getElementById('auditReportBuyerInfo');
                if (repInfoEl) {
                    var genDate = new Date().toLocaleDateString('en-IN', { day:'numeric', month:'short', year:'numeric' });
                    repInfoEl.innerHTML = `
                        <strong>${escapeText(comp)}</strong> (GSTIN: <strong>${escapeText(gst)}</strong>)<br>
                        Authorized Reseller: ${escapeText(rep)} • Period: ${period}<br>
                        Report Generated: ${genDate}
                    `;
                }

                var tbody = document.getElementById('auditReportTbody');
                if (tbody) {
                    tbody.innerHTML = '';
                    if (!activeOrdersList || activeOrdersList.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="10" style="text-align:center; padding:24px; color:#888;">No resale records found for this account.</td></tr>';
                        if (document.getElementById('auditTotalSub')) document.getElementById('auditTotalSub').textContent = '₹0';
                        if (document.getElementById('auditTotalTax')) document.getElementById('auditTotalTax').textContent = '₹0';
                        if (document.getElementById('auditTotalGrand')) document.getElementById('auditTotalGrand').textContent = '₹0';
                        if (document.getElementById('auditTotalQty')) document.getElementById('auditTotalQty').textContent = '0 Pcs';
                    } else {
                        var totalSub = 0, totalTax = 0, totalGrand = 0, totalQty = 0;
                        activeOrdersList.forEach(function(o, idx) {
                            totalSub += Number(o.subtotal || 0);
                            totalTax += Number(o.tax || 0);
                            totalGrand += Number(o.total || 0);
                            totalQty += Number(o.qty || 0);

                            var tr = document.createElement('tr');
                            tr.innerHTML = `
                                <td>${idx + 1}</td>
                                <td><strong>${escapeText(o.id)}</strong></td>
                                <td>${escapeText(o.date)}</td>
                                <td>${escapeText(o.hsn || 'Not recorded')}</td>
                                <td>${escapeText(o.productName)}</td>
                                <td>${Number(o.qty || 0)} Pcs</td>
                                <td>₹${Number(o.subtotal).toLocaleString('en-IN')}</td>
                                <td>₹${Number(o.tax).toLocaleString('en-IN')}</td>
                                <td><strong>₹${Number(o.total).toLocaleString('en-IN')}</strong></td>
                                <td>${escapeText(o.payment || 'Not recorded')}</td>
                            `;
                            tbody.appendChild(tr);
                        });

                        if (document.getElementById('auditTotalSub')) document.getElementById('auditTotalSub').textContent = '₹' + totalSub.toLocaleString('en-IN');
                        if (document.getElementById('auditTotalTax')) document.getElementById('auditTotalTax').textContent = '₹' + totalTax.toLocaleString('en-IN');
                        if (document.getElementById('auditTotalGrand')) document.getElementById('auditTotalGrand').textContent = '₹' + totalGrand.toLocaleString('en-IN');
                        if (document.getElementById('auditTotalQty')) document.getElementById('auditTotalQty').textContent = totalQty + ' Pcs';
                    }
                }

                showModal('wsPrintableAuditReportModal');
            } else {
                window.print();
            }
        };

        function openPrintableAuditReportModal() {
            printWholesaleReport();
        };

        function closePrintableAuditReportModal() {
            hideModal('wsPrintableAuditReportModal');
        };

        /* ── Export Reports to CSV ── */
        function exportReportsToCsv() {
            if (!activeOrdersList || activeOrdersList.length === 0) {
                showWsToast('No consignment records available to export.');
                return;
            }
            var headers = ["Order ID", "Date", "HSN", "Product Name", "Quantity", "Order Subtotal", "Recorded GST", "Order Total", "Payment Mode", "Courier", "Tracking Number"];
            var rows = activeOrdersList.map(function(o) {
                return [
                    o.order_number || o.id || '',
                    o.date || o.created_at || '',
                    o.hsn || 'Not recorded',
                    o.productName || o.product_name || '',
                    o.qty || o.quantity || 0,
                    o.subtotal || 0,
                    o.tax || o.gst_amount || 0,
                    o.total || o.total_amount || 0,
                    o.payment || o.payment_method || '',
                    o.courier || o.courier_name || '',
                    String(o.awb || '').indexOf('TRK-') === 0 ? '' : (o.awb || '')
                ].map(resellerCsvCell);
            });

            var csvText = [headers.map(resellerCsvCell).join(',')].concat(rows.map(function(row) { return row.join(','); })).join('\r\n');
            var objectUrl = URL.createObjectURL(new Blob(['\uFEFF' + csvText], { type: 'text/csv;charset=utf-8' }));
            var link = document.createElement("a");
            link.setAttribute("href", objectUrl);
            link.setAttribute("download", `DT_Brands_Reseller_Report_${new Date().toISOString().slice(0,10)}.csv`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            setTimeout(function() { URL.revokeObjectURL(objectUrl); }, 1000);
            showWsToast('CSV Spreadsheet downloaded successfully.');
        };

        /* ── Export Wallet Statement to CSV ── */
        function downloadWalletStatement() {
            var wallet = window.b2bWallet || {};
            var txns = Array.isArray(wallet.transactions) ? wallet.transactions : [];
            if (!wallet.available) {
                showWsToast('Wallet ledger is unavailable. No statement was generated.', 'error');
                return;
            }
            if (!txns.length) {
                showWsToast('There are no wallet transactions to export yet.', 'error');
                return;
            }
            var csvCell = function(value) { return '"' + String(value == null ? '' : value).replace(/"/g, '""') + '"'; };
            var headers = ["Txn Reference", "Date", "Particulars", "Type", "Amount (INR)", "Balance After (INR)", "Status"];
            var rows = txns.map(function(txn) {
                return [
                    txn.id,
                    txn.created_at,
                    txn.reference_note || txn.transaction_type,
                    txn.transaction_type,
                    Number(txn.amount || 0).toFixed(2),
                    Number(txn.balance_after || 0).toFixed(2),
                    txn.status
                ].map(csvCell).join(',');
            });
            var csvContent = "\uFEFF" + [headers.map(csvCell).join(",")].concat(rows).join("\r\n");
            var encodedUri = "data:text/csv;charset=utf-8," + encodeURIComponent(csvContent);
            var link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", `DT_Brands_Wallet_Passbook_${new Date().toISOString().slice(0,10)}.csv`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            showWsToast('Wallet transaction statement downloaded.');
        };
        window.downloadWalletStatement = downloadWalletStatement;

        /* ── Render Support Tickets ── */
        function renderTicketsView() {
            var list = document.getElementById('wsTicketList');
            if (!list) return;
            list.innerHTML = '';

            activeTicketsList.forEach(function(t) {
                var isResolved = t.status === 'Resolved';
                var statusColor = isResolved ? '#15803D' : '#D97706';
                var statusBg = isResolved ? 'rgba(21, 128, 61, 0.08)' : 'rgba(217, 119, 6, 0.08)';
                var statusBorder = isResolved ? 'rgba(21, 128, 61, 0.25)' : 'rgba(217, 119, 6, 0.25)';
                var ticketId = escapeWsHtml(t.id || '');
                var orderId = escapeWsHtml(t.orderId || '');
                var status = escapeWsHtml(t.status || '');
                var category = escapeWsHtml(t.category || '');
                var message = escapeWsHtml(t.message || '');
                var date = escapeWsHtml(t.date || '');
                var whatsappText = escapeWsHtml(encodeURIComponent('Hi, following up on Reseller Ticket #' + String(t.id || '')));

                var card = document.createElement('div');
                card.className = 'ws-ticket-card';
                card.innerHTML = `
                    <div class="ws-ticket-head">
                        <div style="display:flex; align-items:center; gap:6px;">
                            <strong class="ws-order-id-cell" style="font-size:0.86rem;">Ticket #${ticketId}</strong>
                            <span style="font-size:0.70rem; color:var(--ws-text-muted);">• Ref: <strong>${orderId}</strong></span>
                        </div>
                        <span style="font-size:0.70rem; font-weight:800; color:${statusColor}; background:${statusBg}; border:1px solid ${statusBorder}; padding:2px 8px; border-radius:12px; display:inline-flex; align-items:center;">
                            ${isResolved ? status : '<span class="ws-pulse-dot"></span> ' + status}
                        </span>
                    </div>
                    <div style="font-size:0.82rem; font-weight:700; color:var(--ws-text-main); margin:4px 0 2px;">${category}</div>
                    <p style="font-size:0.78rem; color:var(--ws-text-sub); margin:0; line-height:1.4; background:#FAF8F4; padding:8px 10px; border-radius:6px; border:1px solid var(--ws-border);">"${message}"</p>
                    <div style="font-size:0.72rem; color:var(--ws-text-muted); margin-top:8px; display:flex; justify-content:space-between; align-items:center;">
                        <span>${date}</span>
                        <a href="https://api.whatsapp.com/send?phone=917046363528&text=${whatsappText}" target="_blank" rel="noopener noreferrer" style="color:#25D366; font-weight:700; text-decoration:none; display:inline-flex; align-items:center; gap:4px;">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="currentColor"><path d="M17.472 14.382c-.301-.15-1.78-.879-2.056-.979-.275-.1-.475-.15-.675.15-.2.3-.775.979-.95 1.179-.175.2-.35.225-.65.075-.3-.15-1.267-.467-2.414-1.49-1.049-.935-1.758-2.09-1.963-2.44-.205-.35-.022-.54.128-.69.135-.135.301-.35.451-.525.15-.175.2-.3.3-.5.1-.2.05-.375-.025-.525-.075-.15-.675-1.628-.925-2.228-.244-.585-.492-.505-.675-.515-.175-.01-.375-.01-.575-.01-.2 0-.525.075-.8.375s-1.05 1.028-1.05 2.505 1.075 2.905 1.225 3.105c.15.2 2.115 3.23 5.125 4.53 3.01 1.3 3.01.867 3.56.817.55-.05 1.78-.727 2.03-1.428.25-.7.25-1.3.175-1.428-.075-.128-.275-.203-.575-.353z"/><path d="M12 2C6.477 2 2 6.477 2 12c0 1.891.524 3.662 1.435 5.176L2 22l4.981-1.307C8.423 21.536 10.155 22 12 22c5.523 0 10-4.477 10-10S17.523 2 12 2zm0 18c-1.63 0-3.14-.492-4.407-1.336l-.316-.209-2.955.775.789-2.88-.228-.363C3.965 14.675 3.5 13.385 3.5 12c0-4.687 3.813-8.5 8.5-8.5s8.5 3.813 8.5 8.5-3.813 8.5-8.5 8.5z"/></svg>
                            <span>WhatsApp Followup</span> <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </a>
                    </div>
                `;
                list.appendChild(card);
            });
        }

        function handleCreateTicket(e) {
            e.preventDefault();
            var orderId = document.getElementById('ticketOrderId').value;
            var category = document.getElementById('ticketCategory').value;
            var message = document.getElementById('ticketMessage').value.trim();

            if (!message) { showWsToast('Please enter issue narrative.', 'error'); return; }

            var newTicket = {
                id: 'TCK-' + Math.floor(100 + Math.random() * 900),
                orderId: orderId,
                category: category,
                status: 'In Progress',
                message: message,
                date: 'Today, ' + new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})
            };

            activeTicketsList.unshift(newTicket);
            renderTicketsView();
            document.getElementById('wsTicketForm').reset();
            showWsToast(' Support ticket created! Concierge assigned.');
        };

        /* ── Order Details Modal ── */
        function viewOrderDetails(o) {
            var modal = document.getElementById('wsOrderDetailsModal');
            var title = document.getElementById('modalOrderTitle');
            var body = document.getElementById('modalOrderBody');
            var footer = document.getElementById('modalOrderFooter');

            if (!modal || !body) return;

            var orderId = o.order_number || o.id || 'N/A';
            if (title) title.textContent = `Order Details #${orderId}`;
            var orderArg = resellerOrderActionArgument(o);

            var itemsHtml = '';
            if (o.items && Array.isArray(o.items) && o.items.length > 0) {
                itemsHtml = o.items.map(function(item) {
                    var itImg = resellerSafeImageUrl(item.primary_image || item.image);
                    var itName = escapeWsHtml(item.product_title || item.product_name || item.name || 'Product');
                    var itSku = escapeWsHtml(item.sku || ('SKU-' + (item.product_id || '')));
                    var itQty = Number(item.quantity || item.qty || 1);
                    var itPrice = Number(item.price || item.unit_price || 0);
                    var itTotal = Number(item.total || (itPrice * itQty));
                    var itVariant = escapeWsHtml([item.color, item.size].filter(Boolean).join(' / ') || '');

                    return `
                    <div style="display:flex; gap:12px; align-items:center; background:#FFFFFF; border:1.5px solid var(--ws-border); border-radius:10px; padding:12px; margin-bottom:10px; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
                        <img src="${itImg}" alt="${itName}" style="width:64px; height:80px; border-radius:8px; object-fit:cover; border:1px solid var(--ws-border); flex-shrink:0; background:#FAF8F4;" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                        <div style="flex:1; min-width:0;">
                            <h4 style="font-size:0.92rem; font-weight:800; color:var(--ws-text-main); margin-bottom:4px; line-height:1.3; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${itName}</h4>
                            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:6px;">
                                <span style="font-size:0.72rem; font-weight:600; background:#FAF8F4; padding:2px 6px; border-radius:4px; border:1px solid var(--ws-border); color:var(--ws-text-sub);">SKU: ${itSku}</span>
                                <span style="font-size:0.72rem; font-weight:600; background:#FAF8F4; padding:2px 6px; border-radius:4px; border:1px solid var(--ws-border); color:var(--ws-text-sub);">${itVariant}</span>
                            </div>
                            <div style="display:flex; justify-content:space-between; align-items:center;">
                                <div style="font-size:0.86rem; font-weight:800; color:var(--ws-gold-primary);">
                                    ${itQty} Pcs <span style="font-size:0.75rem; font-weight:600; color:var(--ws-text-muted);">(@ ₹${itPrice.toLocaleString('en-IN')})</span>
                                </div>
                                <div style="font-size:0.92rem; font-weight:800; color:var(--ws-text-main);">
                                    ₹${itTotal.toLocaleString('en-IN')}
                                </div>
                            </div>
                        </div>
                    </div>`;
                }).join('');
            } else {
                var fallbackName = escapeWsHtml(o.productName || o.product_name || 'Reseller order');
                var fallbackImage = resellerSafeImageUrl(o.image || o.product_image);
                var fallbackSku = escapeWsHtml(o.sku || 'LOT-RS');
                var fallbackHsn = escapeWsHtml(o.hsn || 'Not recorded');
                var fallbackColor = escapeWsHtml(o.color || 'Silk Assorted');
                var fallbackQty = Number(o.qty || o.quantity || 1);
                if (!Number.isFinite(fallbackQty) || fallbackQty < 0) fallbackQty = 0;
                itemsHtml = `
                <div style="display:flex; gap:14px; align-items:center; background:#FFFFFF; border:1.5px solid var(--ws-border); border-radius:10px; padding:14px; margin-bottom:14px; box-shadow:0 1px 4px rgba(0,0,0,0.03);">
                    <img src="${fallbackImage}" alt="${fallbackName}" style="width:72px; height:90px; border-radius:8px; object-fit:cover; border:1px solid var(--ws-border); flex-shrink:0; background:#FAF8F4;" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                    <div style="flex:1; min-width:0;">
                        <h4 style="font-size:0.96rem; font-weight:800; color:var(--ws-text-main); margin-bottom:4px; line-height:1.3;">${fallbackName}</h4>
                        <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:6px;">
                            <span style="font-size:0.72rem; font-weight:600; background:#FAF8F4; padding:2px 6px; border-radius:4px; border:1px solid var(--ws-border); color:var(--ws-text-sub);">SKU: ${fallbackSku}</span>
                            <span style="font-size:0.72rem; font-weight:600; background:#FAF8F4; padding:2px 6px; border-radius:4px; border:1px solid var(--ws-border); color:var(--ws-text-sub);">HSN: ${fallbackHsn}</span>
                            <span style="font-size:0.72rem; font-weight:600; background:#FAF8F4; padding:2px 6px; border-radius:4px; border:1px solid var(--ws-border); color:var(--ws-text-sub);">${fallbackColor}</span>
                        </div>
                        <div style="font-size:0.88rem; font-weight:800; color:var(--ws-gold-primary);">
                            ${fallbackQty} Pcs Lot <span style="font-size:0.76rem; font-weight:600; color:var(--ws-text-muted);">(@ ₹${Number(o.unitPrice || o.total || 0).toLocaleString('en-IN')} / Pc)</span>
                        </div>
                    </div>
                </div>`;
            }

            var fullAddress = [o.shipping_address || o.address, o.shipping_city || o.city, o.shipping_state || o.state, o.shipping_pincode || o.pincode].filter(Boolean).join(', ');
            var addressBlock = fullAddress ? `
                <div style="background:#FFFFFF; border:1px solid var(--ws-border); border-radius:8px; padding:10px 14px; margin-bottom:14px; font-size:0.8rem;">
                    <div style="color:var(--ws-text-muted); font-size:0.70rem; text-transform:uppercase; font-weight:700; margin-bottom:3px; display:flex; align-items:center; gap:5px;">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                        Delivery Destination
                    </div>
                    <div style="font-weight:600; color:var(--ws-text-main); line-height:1.4;">${escapeWsHtml(fullAddress)}</div>
                </div>` : '';

            var orderStatus = o.status || o.fulfillment_status || 'Processing';
            var courierName = o.courier || 'Not assigned';
            var awbNo = o.awb || o.tracking_number || '';
            if (String(awbNo).indexOf('TRK-') === 0) awbNo = '';
            var courierDisplay = awbNo ? `${courierName} (AWB: ${awbNo})` : 'Courier and tracking not assigned';
            var paymentMode = o.payment || o.payment_method || 'Not recorded';
            var statusClass = ['pending', 'confirmed', 'unfulfilled', 'processing', 'packed', 'dispatched', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'returned', 'refunded'].indexOf(String(orderStatus).toLowerCase()) !== -1
                ? String(orderStatus).toLowerCase().replace(/[^a-z0-9]/g, '-') : 'pending';

            body.innerHTML = `
                <!-- Consignment Status Banner -->
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; background:#FAF8F4; border:1.5px solid var(--ws-border); border-radius:10px; padding:12px 16px; margin-bottom:14px;">
                    <div>
                        <div style="font-size:0.72rem; text-transform:uppercase; font-weight:700; letter-spacing:0.5px; color:var(--ws-text-muted);">Consignment Placed</div>
                        <div style="font-size:0.92rem; font-weight:800; color:var(--ws-text-main); margin-top:2px;">${escapeWsHtml(o.date || o.created_at || 'Recently Placed')}</div>
                    </div>
                    <div style="text-align:right;">
                        <div style="font-size:0.72rem; text-transform:uppercase; font-weight:700; letter-spacing:0.5px; color:var(--ws-text-muted); margin-bottom:3px;">Consignment Status</div>
                        <span class="ws-status-badge ${statusClass}" style="font-size:0.75rem; padding:4px 10px;">${escapeWsHtml(orderStatus)}</span>
                    </div>
                </div>

                <!-- Product Items List -->
                ${itemsHtml}

                <!-- Delivery Address -->
                ${addressBlock}

                <!-- Price & Tax Breakdown Card -->
                <div style="background:#FAF8F4; border:1.5px solid var(--ws-gold-border); border-radius:10px; padding:14px 16px; margin-bottom:14px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; font-size:0.84rem;">
                        <span style="color:var(--ws-text-sub); font-weight:600;">Recorded Order Subtotal</span>
                        <span style="color:var(--ws-text-main); font-weight:700;">₹${Number(o.subtotal || o.total || 0).toLocaleString('en-IN')}</span>
                    </div>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; font-size:0.84rem;">
                        <span style="color:var(--ws-text-sub); font-weight:600;">Recorded GST Amount</span>
                        <span style="color:#15803D; font-weight:700;">+₹${Number(o.tax || 0).toLocaleString('en-IN')}</span>
                    </div>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; font-size:0.84rem;">
                        <span style="color:var(--ws-text-sub); font-weight:600;">Recorded Discount</span>
                        <span style="color:#15803D; font-weight:700;">-₹${Number(o.discount || 0).toLocaleString('en-IN')}</span>
                    </div>
                    <div style="display:flex; justify-content:space-between; align-items:center; padding-top:10px; margin-top:4px; border-top:1.5px dashed var(--ws-border); font-size:1.1rem;">
                        <span style="font-weight:800; color:var(--ws-text-main);">Net Amount Paid</span>
                        <span style="font-weight:900; color:var(--ws-gold-primary);">₹${Number(o.total || 0).toLocaleString('en-IN')}</span>
                    </div>
                </div>

                <!-- Logistics & Payment Strip -->
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; font-size:0.78rem; background:#FFFFFF; border:1px solid var(--ws-border); border-radius:8px; padding:10px 14px;">
                    <div>
                        <div style="color:var(--ws-text-muted); font-size:0.70rem; text-transform:uppercase; font-weight:700;">Courier Partner</div>
                        <div style="font-weight:700; color:var(--ws-text-main); margin-top:2px;">${escapeWsHtml(courierDisplay)}</div>
                    </div>
                    <div>
                        <div style="color:var(--ws-text-muted); font-size:0.70rem; text-transform:uppercase; font-weight:700;">Payment Mode</div>
                        <div style="font-weight:700; color:var(--ws-text-main); margin-top:2px;">${escapeWsHtml(paymentMode)}</div>
                    </div>
                </div>
            `;

            if (footer) {
                footer.innerHTML = `
                    <div class="ws-dual-action-grid" style="margin-top:0; padding-top:0; border-top:none;">
                        <button class="ws-btn ws-btn-primary" onclick="openResellerOrderAction('${orderArg}', 'invoice')">
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                            <span>Order Statement PDF</span>
                        </button>
                        <button class="ws-btn ws-btn-secondary" onclick="openResellerOrderAction('${orderArg}', 'repeat')">
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"></polyline><polyline points="10 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
                            <span>Re-Order Lot</span>
                        </button>
                    </div>
                `;
            }

            modal.classList.add('active');
        }
        window.viewOrderDetails = viewOrderDetails;

        function repeatWholesaleOrder(o) {
            closeOrderDetailsModal();
            try {
                var raw = localStorage.getItem('dtbrands_cart');
                var cart = raw ? JSON.parse(raw) : [];
                var exists = cart.find(function(item){ return item.id === o.id || item.name === o.productName; });
                if (exists) {
                    exists.qty = (Number(exists.qty) || 1) + 1;
                } else {
                    cart.push({
                        id: o.id || ('PROD-' + Date.now()),
                        name: o.productName,
                        price: o.unitPrice || 3199,
                        wholesale_price: o.unitPrice || 3199,
                        qty: Number(o.qty) || 12,
                        image: o.image || '/assets/images/no-image.svg',
                        color: o.color || 'Standard',
                        moq: 12
                    });
                }
                localStorage.setItem('dtbrands_cart', JSON.stringify(cart));
                if (typeof window.dtSyncCartServer === 'function') window.dtSyncCartServer();
                updateWholesaleCartBadge();
                if (typeof window.openCartDrawer === 'function') {
                    window.openCartDrawer();
                } else {
                    showWsToast(' ' + o.productName + ' added to reseller cart!');
                }
            } catch(e) {
                showWsToast(' Added to cart!');
            }
        };

        function closeOrderDetailsModal() {
            var modal = document.getElementById('wsOrderDetailsModal');
            if (modal) modal.classList.remove('active');
        };

        /* ── Indian Currency Number to Words Converter ── */
        function convertNumberToIndianWords(num) {
            var units = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
            var tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

            function twoDigits(n) {
                if (n < 20) return units[n];
                return (tens[Math.floor(n / 10)] + ' ' + units[n % 10]).trim();
            }
            function threeDigits(n) {
                var h = Math.floor(n / 100);
                var r = n % 100;
                var res = [];
                if (h > 0) res.push(units[h] + ' Hundred');
                if (r > 0) res.push(twoDigits(r));
                return res.join(' and ');
            }

            var val = Math.round(Number(num || 0) * 100) / 100;
            var rupees = Math.floor(val);
            var paise = Math.round((val - rupees) * 100);

            if (rupees === 0) return 'Zero Rupees only';

            var crores = Math.floor(rupees / 10000000);
            rupees %= 10000000;
            var lakhs = Math.floor(rupees / 100000);
            rupees %= 100000;
            var thousands = Math.floor(rupees / 1000);
            rupees %= 1000;

            var parts = [];
            if (crores > 0) parts.push(twoDigits(crores) + ' Crore');
            if (lakhs > 0) parts.push(twoDigits(lakhs) + ' Lakh');
            if (thousands > 0) parts.push(twoDigits(thousands) + ' Thousand');
            if (rupees > 0) parts.push(threeDigits(rupees));

            var rStr = parts.join(' ') + ' Rupees';
            if (paise > 0) {
                rStr += ' and ' + twoDigits(paise) + ' Paisa only';
            } else {
                rStr += ' only';
            }
            return rStr;
        };

        /* ── Official GST Tax Invoice Modal & Print PDF ── */
        window.openBillInvoiceModal = function(o) {
            if (!o || typeof o !== 'object') return;
            if (typeof closeOrderDetailsModal === 'function') closeOrderDetailsModal();
            var modal = document.getElementById('wsBillInvoiceModal');
            var box = modal ? modal.querySelector('.ws-modal-box') : null;
            if (!modal || !box) return;

            var escape = function(value) {
                return String(value == null ? '' : value).replace(/[&<>"']/g, function(ch) {
                    return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[ch];
                });
            };
            var money = function(value) {
                var amount = Number(value);
                return '₹' + (Number.isFinite(amount) ? amount : 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            };
            var orderNo = String(o.order_number || o.id || 'Not recorded');
            var items = Array.isArray(o.items) ? o.items.filter(function(item) { return item && typeof item === 'object'; }) : [];
            var itemRows = items.map(function(item, index) {
                var quantity = Number(item.quantity || item.qty || 0);
                var price = Number(item.unit_price || item.price || 0);
                var lineTotal = Number(item.total_price || item.subtotal || (price * quantity));
                return '<tr><td>' + (index + 1) + '</td><td>' + escape(item.product_title || item.name || item.title || 'Item') + '</td><td>' + quantity + '</td><td>' + money(price) + '</td><td>' + money(lineTotal) + '</td></tr>';
            }).join('');
            if (!itemRows) itemRows = '<tr><td colspan="5">Line item details are not available for this order.</td></tr>';

            box.innerHTML = `
                <div class="ws-modal-header" style="padding:12px 18px;display:flex;align-items:center;justify-content:space-between;">
                    <h3 class="ws-modal-title" style="margin:0;">Order Summary</h3>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <button type="button" class="ws-btn ws-btn-primary ws-btn-sm" onclick="printInvoiceSheet()">Print / Save PDF</button>
                        <button type="button" class="ws-modal-close-btn" onclick="closeBillInvoiceModal()" aria-label="Close order summary">×</button>
                    </div>
                </div>
                <div class="ws-tax-invoice-wrapper">
                    <div class="ws-tax-invoice-container" id="invoicePrintArea" style="padding:24px;">
                        <h2>DT Brand's &amp; Jai Hanuman Tex</h2>
                        <p><strong>Order summary — not a GST tax invoice or tax reconciliation.</strong></p>
                        <p>For a statutory tax invoice, contact support with this order number.</p>
                        <hr>
                        <p>Order: <strong>${escape(orderNo)}</strong><br>Date: ${escape(o.date || o.created_at || 'Not recorded')}<br>Payment method: ${escape(o.payment_method || o.payment || 'Not recorded')}<br>Payment status: ${escape(o.payment_status || 'Not recorded')}</p>
                        <table class="ws-ti-items-table" style="width:100%;">
                            <thead><tr><th>#</th><th>Item</th><th>Quantity</th><th>Unit price</th><th>Line total</th></tr></thead>
                            <tbody>${itemRows}</tbody>
                        </table>
                        <div style="max-width:360px;margin:18px 0 0 auto;">
                            <p>Recorded subtotal: <strong>${money(o.subtotal)}</strong></p>
                            <p>Recorded discount: <strong>${money(o.discount)}</strong></p>
                            <p>Recorded GST amount: <strong>${money(o.gst_amount || o.tax)}</strong></p>
                            <p>Recorded shipping fee: <strong>${money(o.shipping_fee)}</strong></p>
                            <p>Total order amount: <strong>${money(o.total_amount || o.total)}</strong></p>
                        </div>
                    </div>
                </div>`;
            window.showModal('wsBillInvoiceModal');
        };

        function closeBillInvoiceModal() {
            hideModal('wsBillInvoiceModal');
        }

        function printInvoiceSheet() {
            var modal = document.getElementById('wsBillInvoiceModal');
            if (modal) {
                var wrapper = modal.querySelector('.ws-tax-invoice-wrapper');
                if (wrapper) wrapper.scrollTop = 0;
            }
            window.print();
        }

        /* ── Trending & For You Products Slider Scrolling ── */
        function slideTrendingProducts(dir) {
            var track = document.getElementById('wsTrendingSliderTrack');
            if (!track) return;
            var scrollAmount = track.offsetWidth * 0.75 * dir;
            track.scrollBy({ left: scrollAmount, behavior: 'smooth' });
        }

        function slideForYouProducts(dir) {
            var track = document.getElementById('wsForYouSliderTrack');
            if (!track) return;
            var scrollAmount = track.offsetWidth * 0.75 * dir;
            track.scrollBy({ left: scrollAmount, behavior: 'smooth' });
        }

        function slidePriceBoxes(dir) {
            var track = document.getElementById('wsPriceSliderTrack');
            if (!track) return;
            var scrollAmount = track.offsetWidth * 0.75 * dir;
            track.scrollBy({ left: scrollAmount, behavior: 'smooth' });
        }

        /* ── Unified Real-Time Category & Price Store Filter Engine ── */
        var activePriceTier = null;
        var activeCatalogCategory = 'All';
        var activeCatalogSubCategory = 'all_sub';
        var activeCatalogSubCategoryLabel = '';

        var svgStar = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
        var svgFire = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"></path></svg>';
        var svgDiamond = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l4 6-10 12L2 9z"></path></svg>';
        var svgCrown = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7z"></path></svg>';
        var svgTag = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>';
        var svgLayers = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>';

        var wsCategoryTaxonomy = {
            'Kurtis': {
                title: 'Kurtis & Sets',
                icon: '<svg viewBox="0 0 24 24"><path d="M20.38 3.46L16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/></svg>',
                subcategories: [
                    { name: 'All Kurtis & Sets', filter: 'all_sub', icon: svgStar },
                    { name: 'Sharara & Anarkali Sets', filter: 'sharara', icon: svgFire },
                    { name: 'Straight Cut Kurtis', filter: 'straight', icon: svgTag },
                    { name: 'Lakhnavi Chikan Work', filter: 'chikan', icon: svgDiamond },
                    { name: 'Printed Cotton Kurtis', filter: 'cotton', icon: svgLayers },
                    { name: 'Rayon Everyday Sets', filter: 'rayon', icon: svgStar }
                ]
            },
            'Sarees': {
                title: 'Sarees',
                icon: '<svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>',
                subcategories: [
                    { name: 'All Sarees', filter: 'all_sub', icon: svgLayers },
                    { name: 'Kanjivaram Silk', filter: 'kanjivaram', icon: svgCrown },
                    { name: 'Dola & Paithani Silk', filter: 'dola', icon: svgStar },
                    { name: 'Georgette & Chiffon', filter: 'georgette', icon: svgFire },
                    { name: 'Chanderi Festive', filter: 'chanderi', icon: svgDiamond },
                    { name: 'Bandhani Art Silk', filter: 'bandhani', icon: svgTag }
                ]
            },
            'Lehengas': {
                title: 'Lehengas',
                icon: '<svg viewBox="0 0 24 24"><polygon points="12 2 2 22 22 22 12 2"/><line x1="12" y1="2" x2="12" y2="22"/></svg>',
                subcategories: [
                    { name: 'All Lehengas', filter: 'all_sub', icon: svgCrown },
                    { name: 'Bridal Velvet', filter: 'velvet', icon: svgDiamond },
                    { name: 'Zardosi Heavy Work', filter: 'zardosi', icon: svgStar },
                    { name: 'Semi-Bridal Art Silk', filter: 'silk', icon: svgFire },
                    { name: 'Festive Georgette', filter: 'georgette', icon: svgLayers }
                ]
            },
            'Gowns': {
                title: 'Gowns & Indo-Western',
                icon: '<svg viewBox="0 0 24 24"><path d="M12 2a4 4 0 0 0-4 4c0 3 4 8 4 8s4-5 4-8a4 4 0 0 0-4-4z"/><path d="M5 21c0-4 3-7 7-7s7 3 7 7"/></svg>',
                subcategories: [
                    { name: 'All Gowns', filter: 'all_sub', icon: svgCrown },
                    { name: 'Flared Designer Gowns', filter: 'flared', icon: svgStar },
                    { name: 'Indo-Western Fusion', filter: 'indo', icon: svgFire },
                    { name: 'Embroidered Festive', filter: 'embroidered', icon: svgDiamond }
                ]
            },
            'Dress Materials': {
                title: 'Dress Materials',
                icon: '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>',
                subcategories: [
                    { name: 'All Dress Materials', filter: 'all_sub', icon: svgLayers },
                    { name: 'Pure Cotton Suit Lots', filter: 'cotton', icon: svgStar },
                    { name: 'Chanderi Jacquard Suits', filter: 'chanderi', icon: svgDiamond },
                    { name: 'Silk Touch Unstitched', filter: 'silk', icon: svgCrown }
                ]
            }
        };

        function filterByPriceTier(maxPrice, cardElem) {
            var cards = document.querySelectorAll('.ws-price-box-card');

            if (activePriceTier === maxPrice) {
                // Clicking active price box again toggles off the price filter
                activePriceTier = null;
                cards.forEach(function(c) { c.classList.remove('active'); });
            } else {
                activePriceTier = maxPrice;
                cards.forEach(function(c) { c.classList.remove('active'); });
                if (cardElem) {
                    cardElem.classList.add('active');
                } else {
                    cards.forEach(function(c) {
                        if (c.textContent.indexOf('₹' + Number(maxPrice).toLocaleString('en-IN')) !== -1 || (c.getAttribute('onclick') && c.getAttribute('onclick').indexOf(String(maxPrice)) !== -1)) {
                            c.classList.add('active');
                        }
                    });
                }
            }

            applyUnifiedCatalogFilterEngine(true);
        };

        function selectWsCategory(catName) {
            if (catName === 'All') {
                closeWsCatalogCategoryModal();
                if (typeof window.switchWsTab === 'function') {
                    window.switchWsTab('trending');
                }
                activeCatalogCategory = 'All';
                activeCatalogSubCategory = 'all_sub';
                activeCatalogSubCategoryLabel = '';
                applyUnifiedCatalogFilterEngine(true);
                return;
            }

            // Drill down into sub-categories inside the modal
            renderSubCategoriesInModal(catName);
        };

        function selectWsSubCategory(catName, subFilter, subLabel) {
            closeWsCatalogCategoryModal();
            if (typeof window.switchWsTab === 'function') {
                window.switchWsTab('trending');
            }
            activeCatalogCategory = catName;
            activeCatalogSubCategory = subFilter || 'all_sub';
            activeCatalogSubCategoryLabel = (subFilter === 'all_sub' ? '' : subLabel);
            applyUnifiedCatalogFilterEngine(true);
        };

        function clearCategoryOnlyFilter() {
            activeCatalogCategory = 'All';
            activeCatalogSubCategory = 'all_sub';
            activeCatalogSubCategoryLabel = '';
            applyUnifiedCatalogFilterEngine(false);
        };

        function clearSubCategoryOnlyFilter() {
            activeCatalogSubCategory = 'all_sub';
            activeCatalogSubCategoryLabel = '';
            applyUnifiedCatalogFilterEngine(false);
        };

        function clearPriceOnlyFilter() {
            activePriceTier = null;
            document.querySelectorAll('.ws-price-box-card').forEach(function(c) { c.classList.remove('active'); });
            applyUnifiedCatalogFilterEngine(false);
        };

        function clearAllCatalogFilters() {
            activeCatalogCategory = 'All';
            activeCatalogSubCategory = 'all_sub';
            activeCatalogSubCategoryLabel = '';
            activePriceTier = null;
            document.querySelectorAll('.ws-price-box-card').forEach(function(c) { c.classList.remove('active'); });
            applyUnifiedCatalogFilterEngine(false);
        };

        function resetCatalogFilter() {
            clearAllCatalogFilters();
        };

        function renderMainCategoriesInModal() {
            var backBtn = document.getElementById('wsCatModalBackBtn');
            var titleElem = document.getElementById('wsCatModalHeaderTitle');
            var grid = document.getElementById('wsCatModalDynamicGrid');

            if (backBtn) backBtn.style.display = 'none';
            if (titleElem) titleElem.textContent = 'Select Category';
            if (!grid) return;

            var cats = [
                { id: 'Sarees', title: 'Sarees', icon: '<svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>' },
                { id: 'Kurtis', title: 'Kurtis & Sets', icon: '<svg viewBox="0 0 24 24"><path d="M20.38 3.46L16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/></svg>' },
                { id: 'Lehengas', title: 'Lehengas', icon: '<svg viewBox="0 0 24 24"><polygon points="12 2 2 22 22 22 12 2"/><line x1="12" y1="2" x2="12" y2="22"/></svg>' },
                { id: 'Gowns', title: 'Gowns & Indo-Western', icon: '<svg viewBox="0 0 24 24"><path d="M12 2a4 4 0 0 0-4 4c0 3 4 8 4 8s4-5 4-8a4 4 0 0 0-4-4z"/><path d="M5 21c0-4 3-7 7-7s7 3 7 7"/></svg>' },
                { id: 'Dress Materials', title: 'Dress Materials', icon: '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>' },
                { id: 'All', title: 'All Collections', isAll: true, icon: '<svg viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>' }
            ];

            var html = '';
            cats.forEach(function(c) {
                html += `
                    <div class="ws-cat-tile-card ${c.isAll ? 'all-cat' : ''}" onclick="selectWsCategory('${c.id}')">
                        <div class="ws-cat-tile-icon-wrap">
                            ${c.icon}
                        </div>
                        <div class="ws-cat-tile-content">
                            <div class="ws-cat-tile-title">${c.title}</div>
                        </div>
                        <div class="ws-cat-tile-arrow"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></div>
                    </div>
                `;
            });

            grid.innerHTML = html;
        }

        function renderSubCategoriesInModal(catName) {
            var backBtn = document.getElementById('wsCatModalBackBtn');
            var titleElem = document.getElementById('wsCatModalHeaderTitle');
            var grid = document.getElementById('wsCatModalDynamicGrid');

            var catData = wsCategoryTaxonomy[catName];
            if (!catData || !catData.subcategories) {
                // If no subcategories, filter directly
                selectWsSubCategory(catName, 'all_sub', '');
                return;
            }

            if (backBtn) backBtn.style.display = 'inline-block';
            if (titleElem) titleElem.textContent = catData.title + ' Sub-Categories';
            if (!grid) return;

            var html = '';
            catData.subcategories.forEach(function(sub) {
                html += `
                    <div class="ws-cat-tile-card" onclick="selectWsSubCategory('${catName}', '${sub.filter}', '${sub.name}')">
                        <div class="ws-cat-tile-icon-wrap">
                            <span style="font-size:1.15rem; line-height:1;">${sub.icon}</span>
                        </div>
                        <div class="ws-cat-tile-content">
                            <div class="ws-cat-tile-title">${sub.name}</div>
                        </div>
                        <div class="ws-cat-tile-arrow"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></div>
                    </div>
                `;
            });

            grid.innerHTML = html;
        }

        function applyUnifiedCatalogFilterEngine(showToast) {
            var btnLabel = document.getElementById('wsCatPickerBtnLabel');
            var titleElem = document.getElementById('wsCatalogMainTitle');
            var filterBar = document.getElementById('wsActiveCategoryFilterBar');
            var catPill = document.getElementById('wsFilterCategoryPill');
            var subCatPill = document.getElementById('wsFilterSubCategoryPill');
            var pricePill = document.getElementById('wsFilterPricePill');
            var activeNameElem = document.getElementById('wsActiveCatName');
            var activeSubNameElem = document.getElementById('wsActiveSubCatName');
            var activePriceElem = document.getElementById('wsActivePriceName');
            var activeCountElem = document.getElementById('wsActiveCatCount');

            var track = document.getElementById('wsForYouSliderTrack');
            if (!track) return;

            var productCards = Array.from(track.querySelectorAll('.product-card'));
            var matchCount = 0;
            var matchingCards = [];
            var nonMatchingCards = [];

            // Update UI headers
            if (btnLabel) {
                if (activeCatalogCategory === 'All') {
                    btnLabel.textContent = 'All Categories ▾';
                } else if (activeCatalogSubCategory && activeCatalogSubCategory !== 'all_sub') {
                    btnLabel.textContent = activeCatalogSubCategoryLabel + ' ▾';
                } else {
                    btnLabel.textContent = activeCatalogCategory + ' ▾';
                }
            }
            if (titleElem) {
                if (activeCatalogCategory === 'All') {
                    titleElem.textContent = 'For You';
                } else if (activeCatalogSubCategory && activeCatalogSubCategory !== 'all_sub') {
                    titleElem.textContent = activeCatalogCategory + ' • ' + activeCatalogSubCategoryLabel;
                } else {
                    titleElem.textContent = activeCatalogCategory + ' Catalog';
                }
            }

            // Filter products matching category, sub-category and price
            productCards.forEach(function(card) {
                var prodId = card.getAttribute('data-product-id');
                var pData = (window.allProducts || []).find(function(item) { return Number(item.id) === Number(prodId); });
                var pCat = pData ? (pData.category || '').toLowerCase() : '';
                var cardCat = card.querySelector('.card-cat-photo-tag') ? card.querySelector('.card-cat-photo-tag').textContent.trim().toLowerCase() : '';
                var pName = pData ? (pData.name || '').toLowerCase() : '';
                var pFabric = pData ? (pData.fabric || '').toLowerCase() : '';
                var price = pData ? (Number(pData.wholesale_price) || Number(pData.price) || 0) : 0;

                // 1. Main Category Check
                var isCatMatch = false;
                if (activeCatalogCategory === 'All') {
                    isCatMatch = true;
                } else if (activeCatalogCategory === 'Sarees' && (pCat.indexOf('saree') !== -1 || cardCat.indexOf('saree') !== -1)) {
                    isCatMatch = true;
                } else if (activeCatalogCategory === 'Kurtis' && (pCat.indexOf('kurti') !== -1 || cardCat.indexOf('kurti') !== -1)) {
                    isCatMatch = true;
                } else if (activeCatalogCategory === 'Lehengas' && (pCat.indexOf('lehenga') !== -1 || cardCat.indexOf('lehenga') !== -1)) {
                    isCatMatch = true;
                } else if (activeCatalogCategory === 'Gowns' && (pCat.indexOf('gown') !== -1 || cardCat.indexOf('gown') !== -1)) {
                    isCatMatch = true;
                } else if (activeCatalogCategory === 'Dress Materials' && (pCat.indexOf('dress') !== -1 || pCat.indexOf('dupatta') !== -1 || cardCat.indexOf('dress') !== -1 || cardCat.indexOf('dupatta') !== -1)) {
                    isCatMatch = true;
                } else if (pCat === activeCatalogCategory.toLowerCase() || cardCat === activeCatalogCategory.toLowerCase()) {
                    isCatMatch = true;
                }

                // 2. Sub-Category Check
                var isSubMatch = true;
                if (activeCatalogSubCategory && activeCatalogSubCategory !== 'all_sub') {
                    var kw = activeCatalogSubCategory.toLowerCase();
                    var combinedText = pName + ' ' + pFabric + ' ' + pCat;
                    if (combinedText.indexOf(kw) === -1) {
                        isSubMatch = false;
                    }
                }

                // 3. Price Check
                var isPriceMatch = true;
                if (activePriceTier !== null) {
                    isPriceMatch = (price > 0 && price <= activePriceTier);
                }

                if (isCatMatch && isSubMatch && isPriceMatch) {
                    card.style.display = 'flex';
                    matchingCards.push(card);
                    matchCount++;
                } else {
                    card.style.display = 'none';
                    nonMatchingCards.push(card);
                }
            });

            // Sort matching cards: new arrivals & new catalogue lots first
            matchingCards.sort(function(a, b) {
                var badgeA = (a.querySelector('.card-badge') ? a.querySelector('.card-badge').textContent.toLowerCase() : '');
                var badgeB = (b.querySelector('.card-badge') ? b.querySelector('.card-badge').textContent.toLowerCase() : '');
                var isNewA = badgeA.indexOf('new') !== -1 ? 1 : 0;
                var isNewB = badgeB.indexOf('new') !== -1 ? 1 : 0;
                return isNewB - isNewA;
            });

            // Append matching cards in prioritized order
            matchingCards.forEach(function(card) { track.appendChild(card); });
            nonMatchingCards.forEach(function(card) { track.appendChild(card); });

            // Update Filter Status Bar
            var hasFilter = (activeCatalogCategory !== 'All' || (activeCatalogSubCategory && activeCatalogSubCategory !== 'all_sub') || activePriceTier !== null);
            if (filterBar) {
                if (hasFilter) {
                    filterBar.style.display = 'flex';
                    if (catPill) {
                        if (activeCatalogCategory !== 'All') {
                            catPill.style.display = 'inline-flex';
                            if (activeNameElem) activeNameElem.textContent = activeCatalogCategory;
                        } else {
                            catPill.style.display = 'none';
                        }
                    }
                    if (subCatPill) {
                        if (activeCatalogSubCategory && activeCatalogSubCategory !== 'all_sub') {
                            subCatPill.style.display = 'inline-flex';
                            if (activeSubNameElem) activeSubNameElem.textContent = activeCatalogSubCategoryLabel;
                        } else {
                            subCatPill.style.display = 'none';
                        }
                    }
                    if (pricePill) {
                        if (activePriceTier !== null) {
                            pricePill.style.display = 'inline-flex';
                            if (activePriceElem) activePriceElem.textContent = 'Under ₹' + Number(activePriceTier).toLocaleString('en-IN');
                        } else {
                            pricePill.style.display = 'none';
                        }
                    }
                    if (activeCountElem) {
                        activeCountElem.textContent = '(' + matchCount + ' Lots Available)';
                    }
                } else {
                    filterBar.style.display = 'none';
                }
            }

            if (showToast && typeof window.showWsToast === 'function') {
                if (!hasFilter) {
                    showWsToast('Showing All Available Reseller Lots', 'filter');
                } else if (activeCatalogSubCategory && activeCatalogSubCategory !== 'all_sub') {
                    showWsToast(activeCatalogSubCategoryLabel + ' (' + matchCount + ' Lots Available)', 'filter');
                } else if (activeCatalogCategory !== 'All' && activePriceTier !== null) {
                    showWsToast(activeCatalogCategory + ' Under ₹' + Number(activePriceTier).toLocaleString('en-IN') + ' (' + matchCount + ' Lots)', 'filter');
                } else if (activeCatalogCategory !== 'All') {
                    showWsToast(activeCatalogCategory + ' (' + matchCount + ' Lots Available)', 'filter');
                } else if (activePriceTier !== null) {
                    showWsToast('Under ₹' + Number(activePriceTier).toLocaleString('en-IN') + ' (' + matchCount + ' Lots Available)', 'filter');
                }
            }

            // Smooth scroll to catalog view
            var scrollTarget = document.getElementById('wsActiveCategoryFilterBar') || track;
            if (scrollTarget && hasFilter) {
                scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }

        function openWsCatalogCategoryModal() {
            var modal = document.getElementById('wsCatalogCategoryModal');
            if (!modal) return;

            // If a specific category like Kurtis or Sarees is already active, open its sub-categories directly!
            if (activeCatalogCategory && activeCatalogCategory !== 'All' && wsCategoryTaxonomy[activeCatalogCategory]) {
                renderSubCategoriesInModal(activeCatalogCategory);
            } else {
                renderMainCategoriesInModal();
            }

            showModal('wsCatalogCategoryModal');
        };

        function closeWsCatalogCategoryModal() {
            hideModal('wsCatalogCategoryModal');
        };

        /* ── Smart 1-Line Auto Slider Engine (For Sliders Only) ── */
        function initSmartCatalogAutoSliders() {
            var sliderIds = ['wsTrendingSliderTrack', 'wsPriceSliderTrack'];
            sliderIds.forEach(function(id) {
                var track = document.getElementById(id);
                if (!track) return;
                var isPaused = false;
                track.addEventListener('mouseenter', function() { isPaused = true; });
                track.addEventListener('mouseleave', function() { isPaused = false; });
                track.addEventListener('touchstart', function() { isPaused = true; }, { passive: true });
                track.addEventListener('touchend', function() {
                    setTimeout(function() { isPaused = false; }, 3000);
                }, { passive: true });

                setInterval(function() {
                    if (isPaused || !track.offsetParent) return;
                    var maxScroll = track.scrollWidth - track.clientWidth;
                    if (track.scrollLeft >= maxScroll - 8) {
                        track.scrollTo({ left: 0, behavior: 'smooth' });
                    } else {
                        var card = track.querySelector('.product-card, .ws-price-box-card');
                        var step = card ? (card.offsetWidth + 12) : 200;
                        track.scrollBy({ left: step, behavior: 'smooth' });
                    }
                }, 4000);
            });
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initSmartCatalogAutoSliders);
        } else {
            initSmartCatalogAutoSliders();
        }

        /* ── Direct Add Reseller Lot to Cart with Smart Button Feedback ── */
        function directAddWholesaleToCart(prodOrId, btn) {
            try {
                var prod = (typeof prodOrId === 'object' && prodOrId !== null) ? prodOrId :
                    ((window.allProducts || []).find(function(p) { return Number(p.id) === Number(prodOrId); }) || null);
                // The fallback here used to invent a product at Rs 2,199 with an MOQ of 12,
                // so an id that is no longer in the catalogue still produced a priced line.
                if (!prod || !prod.id) {
                    if (typeof window.showWsToast === 'function') {
                        window.showWsToast('That product is not in the catalogue any more. Please refresh the page.');
                    }
                    return;
                }
                var raw = localStorage.getItem('dtbrands_cart');
                var cart = raw ? JSON.parse(raw) : [];
                var prodId = prod.id;
                var exists = cart.find(function(item) { return Number(item.id) === Number(prodId); });
                var addQty = Number(prod.moq) > 0 ? Number(prod.moq) : 1;
                if (exists) {
                    exists.qty = (Number(exists.qty) || addQty) + addQty;
                } else {
                    cart.push({
                        id: prod.id,
                        name: prod.name,
                        price: Number(prod.reseller_price || prod.trade_price || prod.price) || 0,
                        wholesale_price: Number(prod.reseller_price || prod.trade_price || prod.price) || 0,
                        retail_price: Number(prod.customer_price) || 0,
                        qty: addQty,
                        image: prod.image || '/assets/images/no-image.svg',
                        color: prod.color || '',
                        moq: addQty,
                        category: prod.category || ''
                    });
                }
                localStorage.setItem('dtbrands_cart', JSON.stringify(cart));
                if (typeof window.dtSyncCartServer === 'function') window.dtSyncCartServer();
                updateWholesaleCartBadge();

                // Button Ripple & Check Animation
                if (btn) {
                    btn.classList.add('added');
                    btn.innerHTML = '<svg style="width:14px;height:14px;stroke:#FFFFFF;fill:none;stroke-width:2.8;" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"></polyline></svg>';
                    setTimeout(function() {
                        btn.classList.remove('added');
                        btn.innerHTML = '<svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>';
                    }, 1400);
                }

                if (typeof window.showWsToast === 'function') {
                    showWsToast('Added ' + prod.name + ' (' + addQty + ' Pcs Lot) to Cart!', 'cart');
                }
            } catch(e) {
                console.error(e);
            }
        };
        function openQuickOrderModal(prodOrId) {
            var prod = (typeof prodOrId === 'object' && prodOrId !== null) ? prodOrId :
                ((window.allProducts || []).find(function(p) { return Number(p.id) === Number(prodOrId); }) || null);
            // The fallback here used to invent a product at Rs 2,199 with an MOQ of 12,
            // so an id that is no longer in the catalogue still produced a priced line.
            if (!prod || !prod.id) {
                if (typeof window.showWsToast === 'function') {
                    window.showWsToast('That product is not in the catalogue any more. Please refresh the page.');
                }
                return;
            }
            var userRaw = localStorage.getItem('dtbrands_user');
            var user = userRaw ? JSON.parse(userRaw) : {};
            var company = user.companyName || 'Reseller Buyer';
            var gst = user.gst_number || 'Non-GST';

            var text = `👑 *RESELLER BULK LOT INQUIRY — DT BRAND'S B2B*\n\n` +
                       `*Product:* ${prod.name}${prod.sku ? ` (SKU: ${prod.sku})` : ''}\n` +
                       (prod.hsn ? `*HSN Code:* ${prod.hsn}\n` : '') +
                       `*Reseller B2B Price:* ${Number(prod.reseller_price || prod.trade_price || prod.price) > 0 ? '₹' + Number(prod.reseller_price || prod.trade_price || prod.price) + ' / Pc' : 'to be confirmed'}\n` +
                       (Number(prod.customer_price) > 0 ? `*Suggested Customer Price:* ₹${Number(prod.customer_price)} / Pc\n` : '') +
                       (Number(prod.moq) > 0 ? `*Minimum Order Qty (MOQ):* ${Number(prod.moq)} Pcs\n` : '') +
                       (prod.tier_prices ? `*Lot Pricing:* ${prod.tier_prices}\n` : '') +
                       `\n` +
                       `*Buyer Business:* ${company}\n` +
                       `*GSTIN:* ${gst}\n` +
                       `*Representative:* ${user.name || 'Member'} (${user.phone || ''})\n\n` +
                       `Please confirm lot availability, dispatch turnaround and proforma payment details.`;

            var waUrl = `https://api.whatsapp.com/send?phone=917046363528&text=${encodeURIComponent(text)}`;
            window.open(waUrl, '_blank');
        };

        /* ── Reseller Wishlist Controller ── */
        function toggleWholesaleWishlist(productId, btn) {
            var p = (window.allProducts || []).find(function(item) { return Number(item.id) === Number(productId); });
            if (p && typeof window.toggleWishlistProduct === 'function') {
                var added = window.toggleWishlistProduct(p);
                if (btn) {
                    btn.classList.toggle('active', added);
                    btn.setAttribute('aria-pressed', added ? 'true' : 'false');
                }
                if (typeof showToast === 'function') {
                    showToast(added ? 'Saved ' + p.name + ' to Wishlist' : 'Removed from Wishlist');
                } else if (typeof window.showWsToast === 'function') {
                    showWsToast(added ? ' Saved ' + p.name + ' to Wishlist' : 'Removed from Wishlist');
                }
                return;
            }

            var raw = localStorage.getItem('dtbrands_wishlist');
            var wish = raw ? JSON.parse(raw) : [];
            var idx = wish.findIndex(function(i){ return Number(i.id) === Number(productId); });
            if (idx > -1) {
                wish.splice(idx, 1);
                if (btn) btn.classList.remove('active');
                if (typeof window.showWsToast === 'function') showWsToast('Item removed from Procurement Wishlist');
            } else {
                wish.push({ id: productId });
                if (btn) btn.classList.add('active');
                if (typeof window.showWsToast === 'function') showWsToast('Saved to B2B Procurement Wishlist');
            }
            localStorage.setItem('dtbrands_wishlist', JSON.stringify(wish));
        };

        /* ── Share Reseller Lot (Triggers Smart Share or WhatsApp) ── */
        function shareWholesaleProduct(prod) {
            if (typeof window.shareProductCard === 'function' && prod && prod.id) {
                shareProductCard(prod.id);
                return;
            }
            var text = `*DT BRAND'S B2B RESELLER LOT*\n\n` +
                       `*Product:* ${prod.name}${prod.sku ? ` (SKU: ${prod.sku})` : ''}\n` +
                       `*Reseller B2B Price:* ${Number(prod.reseller_price || prod.trade_price || prod.price) > 0 ? '₹' + Number(prod.reseller_price || prod.trade_price || prod.price) + ' / Pc' : 'to be confirmed'}${Number(prod.customer_price) > 0 ? ` (Suggested customer price: ₹${Number(prod.customer_price)})` : ''}\n` +
                       (Number(prod.moq) > 0 ? `*MOQ:* ${Number(prod.moq)} Pcs Pack\n` : '') +
                       (prod.fabric ? `*Fabric:* ${prod.fabric}\n` : '') +
                       (prod.tier_prices ? `*Lot Rates:* ${prod.tier_prices}\n` : '') +
                       `\n` +
                       `Explore live reseller portal: ${window.location.origin}/reseller.php`;
            var waUrl = `https://api.whatsapp.com/send?text=${encodeURIComponent(text)}`;
            window.open(waUrl, '_blank');
        };

        /* ── Global Product Card Share Function (Matches shop.php Smart Share) ── */
        function shareProductCard(productId) {
            var p = (window.allProducts || []).find(function(item) { return Number(item.id) === Number(productId); });
            if (p && typeof window.openSmartShareModal === 'function') {
                var itemData = {
                    id: p.id,
                    name: p.name,
                    category: p.category,
                    price: p.price,
                    old_price: p.old_price,
                    discount: p.discount,
                    image: p.image,
                    gallery: p.gallery || p.images || (p.image ? [p.image] : []),
                    images: p.images || p.gallery || (p.image ? [p.image] : []),
                    video: p.video || (p.videos && p.videos[0]) || '',
                    videos: p.videos || (p.video ? [p.video] : []),
                    fabric: p.fabric || '',
                    colors: Array.isArray(p.colors) ? p.colors.join(', ') : (p.color || ''),
                    sizes: Array.isArray(p.size) ? p.size.join(', ') : (p.size || ''),
                    url: '/product.php?id=' + p.id
                };
                window.openSmartShareModal(itemData);
            } else if (p) {
                var waUrl = 'https://api.whatsapp.com/send?text=' + encodeURIComponent('Check out ' + p.name + ' on DT Brand\'s Reseller Hub: ' + window.location.origin + '/product.php?id=' + p.id);
                window.open(waUrl, '_blank');
            }
        };

        /* ── Monthly Sales Chart Data & Interactive Tooltips (Dynamic from Live Orders) ── */
        function getMonthlySalesData(orders) {
            var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            var monthTotals = {}, monthQtys = {};
            months.forEach(function(m) { monthTotals[m] = 0; monthQtys[m] = 0; });
            if (Array.isArray(orders)) {
                orders.forEach(function(o) {
                    var d = o.created_at || o.date || o.order_date;
                    if (d) {
                        var dateObj = new Date(d);
                        if (!isNaN(dateObj.getTime())) {
                            if (dateObj.getFullYear() !== new Date().getFullYear()) return;
                            var mName = months[dateObj.getMonth()];
                            var amt = Number(o.total || o.total_amount || 0);
                            var qty = 0;
                            if (Array.isArray(o.items)) {
                                o.items.forEach(function(it){ qty += Number(it.qty || it.quantity || 1); });
                            } else {
                                qty = Number(o.items_count || o.total_items || 0);
                            }
                            monthTotals[mName] += amt;
                            monthQtys[mName] += qty;
                        }
                    }
                });
            }
            return months.map(function(m) {
                var val = monthTotals[m];
                var qty = monthQtys[m];
                return {
                    m: m,
                    raw_val: val,
                    raw_qty: qty,
                    val: '₹' + Math.round(val).toLocaleString('en-IN'),
                    qty: qty + ' Line Items'
                };
            });
        }

        window.showChartNodeTooltip = function(idx) {
            var data = getMonthlySalesData(Array.isArray(window.b2bAnalyticsOrders) ? window.b2bAnalyticsOrders : activeOrdersList);
            var item = data[idx];
            if (!item) return;
            var el = document.getElementById('chartTooltipText');
            if (el) el.textContent = `${item.m}: ${item.val} • ${item.qty}`;
            document.querySelectorAll('.ws-chart-node').forEach(function(node, i) {
                node.classList.toggle('active', i === idx);
            });
            document.querySelectorAll('.ws-chart-x-axis span').forEach(function(span, i) {
                span.classList.toggle('active', i === idx);
            });
        };

        var currentSalesChartStyle = 'zigzag';

        window.renderRealSalesChart = function(styleType) {
            if (styleType) currentSalesChartStyle = styleType;
            var line = document.getElementById('svgLinePath');
            var area = document.getElementById('svgAreaPath');
            var nodes = document.querySelectorAll('.ws-chart-node');
            if (!line || !area) return;

            var chartOrders = Array.isArray(window.b2bAnalyticsOrders) ? window.b2bAnalyticsOrders : activeOrdersList;
            var data = getMonthlySalesData(chartOrders);
            var xCoords = [40, 86, 132, 178, 224, 270, 316, 362, 408, 454, 500, 546];
            var rawValues = data.map(function(d) {
                return (typeof d.raw_val === 'number') ? d.raw_val : (parseFloat(String(d.val || '').replace(/[^0-9.]/g, '')) || 0);
            });

            var maxVal = Math.max.apply(null, rawValues);
            var scaleMax = Math.max(100000, Math.ceil(maxVal / 50000) * 50000);
            var yAxis = document.querySelectorAll('.ws-chart-y-axis span');
            var axisFractions = [1, 0.75, 0.5, 0.25, 0];
            var formatAxisValue = function(value) {
                if (value >= 1000000) return (value / 1000000).toLocaleString('en-IN', { maximumFractionDigits: 1 }) + 'M';
                if (value >= 1000) return (value / 1000).toLocaleString('en-IN', { maximumFractionDigits: 1 }) + 'k';
                return Math.round(value).toLocaleString('en-IN');
            };
            axisFractions.forEach(function(fraction, idx) {
                if (yAxis[idx]) yAxis[idx].textContent = formatAxisValue(scaleMax * fraction);
            });
            var chartTotal = chartOrders.reduce(function(sum, order) { return sum + Number(order.total || order.total_amount || 0); }, 0);
            var tooltip = document.getElementById('chartTooltipText');
            if (tooltip) tooltip.textContent = maxVal > 0
                ? 'Selected range: ₹' + chartTotal.toLocaleString('en-IN') + ' • ' + chartOrders.length + ' orders'
                : 'No dated order values match the selected range.';
            var yBase = 158;
            var yTop = 20;
            var chartHeight = yBase - yTop; // 138px range

            var points = [];
            if (maxVal <= 0) {
                for (var i = 0; i < 12; i++) {
                    points.push({ x: xCoords[i], y: yBase });
                    if (nodes[i]) {
                        nodes[i].setAttribute('cx', xCoords[i]);
                        nodes[i].setAttribute('cy', yBase);
                    }
                }
                var flatLine = 'M ' + xCoords[0] + ',' + yBase + ' L ' + xCoords[11] + ',' + yBase;
                var flatArea = flatLine + ' L ' + xCoords[11] + ',' + yBase + ' L ' + xCoords[0] + ',' + yBase + ' Z';
                line.setAttribute('d', flatLine);
                area.setAttribute('d', flatArea);
                return;
            }

            for (var j = 0; j < 12; j++) {
                var val = rawValues[j];
                var y = Math.round(yBase - ((val / scaleMax) * chartHeight));
                points.push({ x: xCoords[j], y: y });
                if (nodes[j]) {
                    nodes[j].setAttribute('cx', xCoords[j]);
                    nodes[j].setAttribute('cy', y);
                }
            }

            if (currentSalesChartStyle === 'smooth') {
                var dLine = 'M ' + points[0].x + ',' + points[0].y;
                for (var k = 0; k < points.length - 1; k++) {
                    var cpX = Math.round((points[k].x + points[k + 1].x) / 2);
                    dLine += ' C ' + cpX + ',' + points[k].y + ' ' + cpX + ',' + points[k + 1].y + ' ' + points[k + 1].x + ',' + points[k + 1].y;
                }
                var dArea = dLine + ' L ' + points[points.length - 1].x + ',' + yBase + ' L ' + points[0].x + ',' + yBase + ' Z';
                line.setAttribute('d', dLine);
                area.setAttribute('d', dArea);
            } else {
                var dZig = 'M ' + points.map(function(p) { return p.x + ',' + p.y; }).join(' L ');
                var dZigArea = dZig + ' L ' + points[points.length - 1].x + ',' + yBase + ' L ' + points[0].x + ',' + yBase + ' Z';
                line.setAttribute('d', dZig);
                area.setAttribute('d', dZigArea);
            }
        };

        window.switchSalesChartStyle = function(type, btn) {
            document.querySelectorAll('.ws-chart-type-btn').forEach(function(b) { b.classList.remove('active'); });
            if (btn) btn.classList.add('active');
            window.renderRealSalesChart(type);
        };

        /* ── Reseller Logout ── */
        function handleWholesalerLogout() {
            var doLogout = function() {
                fetch('/api/auth.php?action=logout', { method: 'POST', credentials: 'same-origin', headers: dtJsonHeaders(), body: JSON.stringify({ csrf_token: dtGetCsrfToken() }) })
                    .then(function(response) {
                        return response.json().then(function(result) {
                            if (!response.ok || !result || !result.success) throw new Error('Server did not confirm sign out.');
                        });
                    })
                    .then(function() {
                        localStorage.removeItem('dtbrands_user');
                        window.location.href = '/account.php';
                    })
                    .catch(function() {
                        showWsToast('Could not sign out safely. Check your connection and try again.', 'error');
                    });
            };
            if (typeof window.dtShowConfirmModal === 'function') {
                window.dtShowConfirmModal('Are you sure you want to log out of the Reseller Portal?', doLogout, { title: 'Confirm Logout', okText: 'Log Out' });
            } else {
                doLogout();
            }
        };
        window.handleWholesalerLogout = handleWholesalerLogout;

        /* ── Initialize Application ── */
        function initResellerApp() {
            if (!checkResellerSecurity()) return;

            var products = (function() {
                try {
                    var el = document.getElementById('ws-catalog-data');
                    return el ? JSON.parse(el.textContent || el.innerHTML || '[]') : [];
                } catch(e) { return []; }
            })();
            window.allProducts = Array.isArray(products) ? products : [];

            activeOrdersList = Array.isArray(window.b2bOrders) ? window.b2bOrders.slice() : [];
            activeTicketsList = [];

            loadSavedResellerData();
            renderOrdersView(activeOrdersList);
            renderReportsView(activeOrdersList);
            renderTrackingTab(activeOrdersList);
            renderTicketsView();
            updateDashboardAnalytics();
            window.renderRealSalesChart('zigzag');

            var realGaugeVal = (window.b2bKpis && typeof window.b2bKpis.gauge_percent === 'number')
                ? window.b2bKpis.gauge_percent
                : 0;
            animateTargetGauge(realGaugeVal);
            updateWholesaleCartBadge();
        }

        /* ── Live Shipment Tracking Controller ── */
        var activeTrackOrderId = (Array.isArray(activeOrdersList) && activeOrdersList.length > 0) ? activeOrdersList[0].id : null;
        var currentTrackFilter = 'all';

        function renderTrackingTab(orders, selectedId) {
            if (selectedId) activeTrackOrderId = selectedId;
            var heroContainer = document.getElementById('wsActiveTrackHero');
            var gridContainer = document.getElementById('wsTrackingOrdersGrid');
            var headerBadge = document.getElementById('trackHeaderBadge');
            if (!heroContainer || !gridContainer) return;

            var list = orders || activeOrdersList;
            if (!list || list.length === 0) {
                if (headerBadge) {
                    headerBadge.className = 'ws-status-badge';
                    headerBadge.innerHTML = 'No Shipments';
                }
                heroContainer.innerHTML = `
                    <div style="text-align:center; padding:36px 20px; color:var(--ws-text-muted);">
                        <svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" style="margin:0 auto 12px; color:var(--ws-gold-primary);"><line x1="16.5" y1="9.4" x2="7.5" y2="4.21"></line><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                        <h4 style="font-size:1rem; font-weight:800; color:var(--ws-text-main); margin-bottom:6px;">No Active Consignments</h4>
                        <p style="font-size:0.80rem; max-width:380px; margin:0 auto 16px;">You currently have zero active consignments in transit. Place an order from the live catalog to start tracking live dispatches.</p>
                        <a href="/shop.php" class="ws-btn ws-btn-primary ws-btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                            <span>Browse Catalog</span>
                        </a>
                    </div>
                `;
                gridContainer.innerHTML = '<div style="grid-column: 1/-1; text-align:center; padding:20px; font-size:0.80rem; color:var(--ws-text-muted);">No consignment records found.</div>';
                return;
            }

            var currentOrder = list.find(function(o){ return o.id === activeTrackOrderId; }) || list[0];
            if (!currentOrder) return;
            activeTrackOrderId = currentOrder.id;
            var currentStatus = String(currentOrder.status || currentOrder.fulfillment_status || 'processing');
            var trackingNumber = String(currentOrder.awb || currentOrder.tracking_number || '');
            if (trackingNumber.indexOf('TRK-') === 0) trackingNumber = '';
            var courierName = String(currentOrder.courier || currentOrder.courier_name || '').trim();
            var hasLiveTracking = Boolean(trackingNumber && courierName);
            var escapeTrackingText = function(value) { return String(value || '').replace(/[&<>"']/g, function(ch) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]; }); };
            var trackStatusClass = ['pending', 'confirmed', 'unfulfilled', 'processing', 'packed', 'dispatched', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'returned', 'refunded'].indexOf(currentStatus.toLowerCase()) !== -1
                ? currentStatus.toLowerCase().replace(/[^a-z0-9]/g, '-') : 'pending';
            var currentOrderArg = resellerOrderActionArgument(currentOrder);
            var currentOrderIdHtml = escapeTrackingText(currentOrder.order_number || currentOrder.id || '—');
            var currentProductHtml = escapeTrackingText(currentOrder.productName || currentOrder.product_name || 'Reseller order');
            var currentImageHtml = resellerSafeImageUrl(currentOrder.image || currentOrder.product_image);
            var currentQty = Number(currentOrder.qty || currentOrder.quantity || 0);
            if (!Number.isFinite(currentQty) || currentQty < 0) currentQty = 0;
            var currentColorHtml = escapeTrackingText(currentOrder.color || '');
            var courierHtml = escapeTrackingText(courierName || 'Courier not assigned');
            var trackingHtml = escapeTrackingText(trackingNumber);
            var trackingArg = encodeURIComponent(trackingNumber).replace(/'/g, '%27');
            var orderHistory = Array.isArray(currentOrder.history) ? currentOrder.history : [];
            var timelineHtml = orderHistory.length ? orderHistory.map(function(event) {
                var eventStatus = String(event.status || event.new_status || 'Order update');
                var eventDate = event.created_at || event.updated_at || '';
                return '<div class="ws-timeline-step completed"><div class="ws-timeline-dot"></div><div class="ws-timeline-title">' + escapeTrackingText(eventStatus.replace(/[_-]/g, ' ')) + '</div><div class="ws-timeline-date">' + escapeTrackingText(eventDate || 'Recorded status update') + '</div></div>';
            }).join('') : '<div class="ws-timeline-step active"><div class="ws-timeline-dot"></div><div class="ws-timeline-title">Current order status: ' + escapeTrackingText(currentStatus.replace(/[_-]/g, ' ')) + '</div><div class="ws-timeline-date">' + escapeTrackingText(currentOrder.date || currentOrder.created_at || 'Order date not available') + '</div></div>';

            if (headerBadge) {
                headerBadge.className = 'ws-status-badge ' + trackStatusClass;
                headerBadge.textContent = hasLiveTracking ? courierName : 'Tracking not assigned';
            }

            // 1. Render Active Hero Card
            var isDelivered = currentStatus.toLowerCase() === 'delivered';
            var etaText = hasLiveTracking ? 'Courier tracking available' : (isDelivered ? 'Marked delivered' : 'Awaiting courier assignment');
            var etaColor = isDelivered ? '#15803D' : (hasLiveTracking ? 'var(--ws-gold-primary)' : '#B45309');

            heroContainer.innerHTML = `
                <!-- Top Header: Consignment ID + Status Pill + ETA -->
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:12px; padding-bottom:10px; border-bottom:1px dashed var(--ws-border);">
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span class="ws-order-id-cell" style="font-size:1.05rem; font-weight:800;">${currentOrderIdHtml}</span>
                        <span class="ws-status-badge ${trackStatusClass}" style="font-size:0.75rem; padding:3px 8px;">${escapeTrackingText(currentStatus)}</span>
                    </div>
                    <div style="font-size:0.80rem; font-weight:800; color:${etaColor};">
                        ${etaText}
                    </div>
                </div>

                <!-- Product & Courier Info Strip -->
                <div style="display:flex; gap:12px; align-items:center; margin-bottom:14px; background:#FFFFFF; border:1px solid var(--ws-border); border-radius:8px; padding:10px 12px; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
                    <img src="${currentImageHtml}" alt="${currentProductHtml}" style="width:54px; height:68px; border-radius:6px; object-fit:cover; border:1px solid var(--ws-border); flex-shrink:0; background:#FAF8F4;" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                    <div style="flex:1; min-width:0;">
                        <h4 style="font-size:0.92rem; font-weight:800; color:var(--ws-text-main); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:2px;">${currentProductHtml}</h4>
                        <div style="font-size:0.74rem; color:var(--ws-text-muted); margin-bottom:4px;">
                            Consignment Lot: <strong>${currentQty} Pcs</strong>${currentColorHtml ? ' • ' + currentColorHtml : ''}
                        </div>
                        <div style="font-size:0.74rem; color:var(--ws-text-sub); display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                            <span>${hasLiveTracking ? courierHtml : 'Courier not assigned'}</span>
                            ${hasLiveTracking ? `<span style="font-family:monospace; background:#FAF8F4; padding:1px 6px; border-radius:4px; border:1px solid var(--ws-border); font-weight:700;">${trackingHtml}</span>
                            <button onclick="copyResellerAwbEncoded('${trackingArg}')" style="background:transparent; border:none; color:var(--ws-gold-primary); cursor:pointer; display:inline-flex; align-items:center; justify-content:center; padding:2px;" title="Copy tracking number">
                                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                            </button>` : ''}
                        </div>
                    </div>
                </div>

                <div class="ws-track-timeline">${timelineHtml}${hasLiveTracking ? '<div class="ws-timeline-date">Use the courier service for current shipment events.</div>' : ''}</div>

                <!-- Action Buttons: Clean Dual Grid with Auto Sizes -->
                <div class="ws-dual-action-grid">
                    <button class="ws-btn ws-btn-primary" onclick="openResellerOrderAction('${currentOrderArg}', 'invoice')">
                        <svg viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                        <span>Order Statement</span>
                    </button>
                    <button class="ws-btn ws-btn-secondary" onclick="openResellerOrderAction('${currentOrderArg}', 'details')">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        <span>Order Details</span>
                    </button>
                </div>
            `;

            // 2. Render All Consignments List
            gridContainer.innerHTML = '';
            var filteredList = list.filter(function(o) {
                if (currentTrackFilter === 'all') return true;
                return String(o.fulfillment_status || o.status || '').toLowerCase() === currentTrackFilter.toLowerCase();
            });

            filteredList.forEach(function(o) {
                var isSelected = o.id === activeTrackOrderId;
                var cardStatus = String(o.fulfillment_status || o.status || 'Pending');
                var cardStatusClass = ['pending', 'confirmed', 'unfulfilled', 'processing', 'packed', 'dispatched', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'returned', 'refunded'].indexOf(cardStatus.toLowerCase()) !== -1
                    ? cardStatus.toLowerCase().replace(/[^a-z0-9]/g, '-') : 'pending';
                var cardId = escapeTrackingText(o.order_number || o.id || '—');
                var cardName = escapeTrackingText(o.productName || o.product_name || 'Reseller order');
                var cardImage = resellerSafeImageUrl(o.image || o.product_image);
                var cardDate = escapeTrackingText(o.date || o.created_at || '—');
                var cardQty = Number(o.qty || o.quantity || 0);
                if (!Number.isFinite(cardQty) || cardQty < 0) cardQty = 0;
                var cardCourier = escapeTrackingText(o.courier || o.courier_name || 'Courier not assigned');
                var card = document.createElement('div');
                var trackStatusLabel = isSelected ? 'Currently Tracking' : 'Track Consignment &rsaquo;';
                card.className = 'ws-track-order-card' + (isSelected ? ' selected' : '');
                card.onclick = function() {
                    selectTrackingOrder(o.id);
                };
                card.innerHTML = `
                    <img src="${cardImage}" alt="${cardName}" class="ws-track-order-img" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';">
                    <div class="ws-track-order-info">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:6px;">
                            <strong class="ws-order-id-cell" style="font-size:0.86rem;">${cardId}</strong>
                            <span class="ws-status-badge ${cardStatusClass}" style="font-size:0.65rem;">${escapeTrackingText(cardStatus)}</span>
                        </div>
                        <div class="ws-track-order-title">${cardName}</div>
                        <div style="font-size:0.74rem; color:var(--ws-text-muted);">
                            ${cardDate} • <strong>${cardQty} Pcs</strong> • ${o.courier && (o.awb || o.tracking_number) ? cardCourier : 'Courier not assigned'}
                        </div>
                        <div style="font-size:0.72rem; color:var(--ws-gold-primary); font-weight:700; margin-top:2px;">
                            ${trackStatusLabel}
                        </div>
                    </div>
                `;
                gridContainer.appendChild(card);
            });
        }

        function selectTrackingOrder(orderId) {
            activeTrackOrderId = orderId;
            renderTrackingTab(activeOrdersList, orderId);
            var hero = document.getElementById('wsActiveTrackHero');
            if (hero) {
                hero.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            showWsToast(' Loaded tracking timeline for ' + orderId);
        };

        function filterTrackingOrders(status, btn) {
            currentTrackFilter = status;
            if (btn && btn.parentElement) {
                btn.parentElement.querySelectorAll('button').forEach(function(b){ b.classList.remove('active'); });
                btn.classList.add('active');
            }
            renderTrackingTab(activeOrdersList, activeTrackOrderId);
        };

                function copyAwbNumber(awb) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(awb).then(function() {
                    showWsToast(' AWB ' + awb + ' copied to clipboard!');
                }).catch(function() {
                    showWsToast('AWB: ' + awb);
                });
            } else {
                showWsToast('AWB: ' + awb);
            }
        }
        window.copyAwbNumber = copyAwbNumber;

        /* ── Reseller VIP Tier Controller ── */
        function getWholesaleTier() {
            return { tierNum: 0, title: 'Not assigned', shortTitle: 'Not assigned', badgeText: 'Unconfigured', pillText: 'Not configured', discount: 'Not configured', minOrders: 0, maxOrders: 0, nextGoal: 'Tier schedule not configured' };
        }

        /* ── Edit Billing Address Modal Controller ── */
        function openEditMainAddressModal(addrId) {
            var modal = document.getElementById('wsEditMainAddressModal');
            if (!modal) return;
            var hiddenIdEl = document.getElementById('wsMainEditAddressId');
            if (hiddenIdEl) {
                hiddenIdEl.value = (addrId && parseInt(addrId, 10) > 0) ? parseInt(addrId, 10) : '';
            }
            try {
                var userRaw = localStorage.getItem('dtbrands_user');
                var user = userRaw ? JSON.parse(userRaw) : {};
                var b2b = window.b2bUser || {};
                var merged = Object.assign({}, b2b, user);
                var el = function(id) { return document.getElementById(id); };

                var comp = merged.companyName || merged.company_name || merged.business_name || merged.name || '';
                var gstin = merged.gstin || merged.gst_number || '';
                var addr = merged.address || merged.address_line1 || '';
                var city = merged.city || '';
                var state = merged.state || '';
                var pin = merged.pincode || '';
                var phone = merged.rawPhone || (merged.phone ? String(merged.phone).replace(/\D/g, '').slice(-10) : '');

                var domComp = document.getElementById('addrPreviewBillingComp');
                if (!comp && domComp) comp = domComp.textContent.trim();

                if (el('wsMainEditCompName'))      el('wsMainEditCompName').value      = comp;
                if (el('wsMainEditGstNumber'))    el('wsMainEditGstNumber').value     = gstin;
                if (el('wsMainEditAddress'))      el('wsMainEditAddress').value       = addr;
                if (el('wsMainEditCity'))         el('wsMainEditCity').value          = city;
                if (el('wsMainEditState'))        el('wsMainEditState').value         = state;
                if (el('wsMainEditPincode'))      el('wsMainEditPincode').value       = pin;
                if (el('wsMainEditContactPhone')) el('wsMainEditContactPhone').value = phone;
            } catch(e) {}
            showModal('wsEditMainAddressModal');
        };

        function closeEditMainAddressModal() {
            hideModal('wsEditMainAddressModal');
        };

        window.openEditMainAddressModal = openEditMainAddressModal;
        window.closeEditMainAddressModal = closeEditMainAddressModal;

        window.handleSaveMainAddressForm = function(e) {
            if (e && typeof e.preventDefault === 'function') e.preventDefault();
            var el = function(id) { return document.getElementById(id); };
            var addrId = el('wsMainEditAddressId') ? parseInt(el('wsMainEditAddressId').value, 10) : 0;
            var comp = el('wsMainEditCompName') ? el('wsMainEditCompName').value.trim() : '';
            var gstin = el('wsMainEditGstNumber') ? el('wsMainEditGstNumber').value.trim().toUpperCase() : '';
            var addr = el('wsMainEditAddress') ? el('wsMainEditAddress').value.trim() : '';
            var city = el('wsMainEditCity') ? el('wsMainEditCity').value.trim() : '';
            var state = el('wsMainEditState') ? el('wsMainEditState').value : 'Gujarat';
            var pin = el('wsMainEditPincode') ? el('wsMainEditPincode').value.trim() : '';
            var phone = el('wsMainEditContactPhone') ? el('wsMainEditContactPhone').value.trim() : '';

            if (!addr || !city || !pin) {
                (window.showWsToast || showWsToast)('Please enter your complete address, city, and 6-digit PIN code.', 'error');
                return false;
            }

            var btn = document.getElementById('wsBtnSaveMainAddress') ||
                      (e && e.target && e.target.querySelector ? e.target.querySelector('button[type="submit"]') : null);
            var oldHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.5" style="animation: wsSpin 1s linear infinite;"><circle cx="12" cy="12" r="10" stroke-opacity="0.25" stroke="currentColor"></circle><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor"></path></svg> <span>Saving Billing Address...</span>';
            }

            fetch('/api/reseller.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify({
                    action: 'save_address',
                    csrf_token: dtGetCsrfToken(),
                    id: addrId > 0 ? addrId : undefined,
                    address_id: addrId > 0 ? addrId : undefined,
                    address_type: 'billing',
                    is_billing: 1,
                    company_name: comp,
                    phone: phone,
                    address: addr,
                    address_line1: addr,
                    city: city,
                    state: state,
                    pincode: pin,
                    gstin: gstin
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = oldHtml || '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#111827" stroke-width="2.2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg> <span>Save Billing Address</span>';
                }

                if (!res || !res.success) {
                    (window.showWsToast || showWsToast)((res && (res.message || res.error)) || 'Could not save billing address.', 'error');
                    return;
                }
                var userRaw = localStorage.getItem('dtbrands_user');
                var user = userRaw ? JSON.parse(userRaw) : {};
                if (comp) { user.companyName = comp; user.company_name = comp; }
                if (gstin) { user.gst_number = gstin; user.gstin = gstin; }
                if (addr) { user.address = addr; user.address_line1 = addr; }
                if (city) user.city = city;
                if (state) user.state = state;
                if (pin) user.pincode = pin;
                if (phone) { user.rawPhone = phone; user.phone = '+91 ' + phone; }
                localStorage.setItem('dtbrands_user', JSON.stringify(user));

                if (window.b2bUser) {
                    if (comp) { window.b2bUser.companyName = comp; window.b2bUser.company_name = comp; }
                    if (gstin) { window.b2bUser.gstin = gstin; window.b2bUser.gst_number = gstin; }
                    if (addr) { window.b2bUser.address = addr; window.b2bUser.address_line1 = addr; }
                    if (city) window.b2bUser.city = city;
                    if (state) window.b2bUser.state = state;
                    if (pin) window.b2bUser.pincode = pin;
                    if (phone) { window.b2bUser.rawPhone = phone; window.b2bUser.phone = phone; }
                }

                if (typeof closeEditMainAddressModal === 'function') closeEditMainAddressModal();

                var bCompEl = document.getElementById('addrPreviewBillingComp');
                var bFullEl = document.getElementById('addrPreviewBillingFull');
                var bAttnEl = document.getElementById('addrPreviewBillingAttn');
                if (bCompEl) bCompEl.textContent = comp || (user.name || 'Registered Reseller');
                if (bFullEl) {
                    while (bFullEl.firstChild) bFullEl.removeChild(bFullEl.firstChild);
                    bFullEl.appendChild(document.createTextNode(addr));
                    bFullEl.appendChild(document.createElement('br'));
                    bFullEl.appendChild(document.createTextNode(city + ', ' + state + ' - ' + pin));
                    if (gstin) {
                        bFullEl.appendChild(document.createTextNode(' (GSTIN: '));
                        var gstStrong = document.createElement('strong');
                        gstStrong.textContent = gstin;
                        bFullEl.appendChild(gstStrong);
                        bFullEl.appendChild(document.createTextNode(')'));
                    }
                }
                if (bAttnEl) bAttnEl.textContent = 'Attn: ' + (comp || user.name || 'Authorized Reseller') + ' (+91 ' + (phone || user.phone || '') + ')';

                (window.showWsToast || showWsToast)((res && res.message) ? res.message : 'Registered GST Billing Address updated successfully in live database!', 'success');
                setTimeout(function() { window.location.reload(); }, 700);
            })
            .catch(function(err) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = oldHtml;
                }
                if (typeof closeEditMainAddressModal === 'function') closeEditMainAddressModal();
                (window.showWsToast || showWsToast)('Could not save billing address. Check your connection and try again.', 'error');
            });
        };

        /* ── Dynamic Warehouse & Secondary Delivery Address Controllers ── */
        window.openAddAddressModal = function() {
            var title = document.getElementById('wsUserAddrModalTitle');
            if (title) title.textContent = 'Add Delivery Address';
            var idEl = document.getElementById('wsUserAddrId');
            if (idEl) idEl.value = '';
            var typeEl = document.getElementById('wsUserAddrType');
            if (typeEl) typeEl.value = 'shipping';
            var recEl = document.getElementById('wsUserAddrRecipient');
            if (recEl) recEl.value = '';
            var phEl = document.getElementById('wsUserAddrPhone');
            if (phEl) phEl.value = '';
            var l1El = document.getElementById('wsUserAddrLine1');
            if (l1El) l1El.value = '';
            var l2El = document.getElementById('wsUserAddrLine2');
            if (l2El) l2El.value = '';
            var cEl = document.getElementById('wsUserAddrCity');
            if (cEl) cEl.value = '';
            var sEl = document.getElementById('wsUserAddrState');
            if (sEl) sEl.value = '';
            var pEl = document.getElementById('wsUserAddrPincode');
            if (pEl) pEl.value = '';
            var defEl = document.getElementById('wsUserAddrIsDefault');
            if (defEl) defEl.checked = false;

            if (typeof showModal === 'function') {
                showModal('wsUserAddressModal');
            } else if (window.showModal) {
                window.showModal('wsUserAddressModal');
            }
        };

        window.openEditUserAddressModal = function(card) {
            if (!card) return;
            var title = document.getElementById('wsUserAddrModalTitle');
            if (title) title.textContent = 'Edit Delivery Address';
            var idEl = document.getElementById('wsUserAddrId');
            if (idEl) idEl.value = card.id || '';
            var typeEl = document.getElementById('wsUserAddrType');
            if (typeEl) typeEl.value = card.type || (card.is_warehouse ? 'warehouse' : 'shipping');
            var recEl = document.getElementById('wsUserAddrRecipient');
            if (recEl) recEl.value = card.recipient_name || card.name || card.company_name || '';
            var phEl = document.getElementById('wsUserAddrPhone');
            if (phEl) phEl.value = card.phone || '';
            var l1El = document.getElementById('wsUserAddrLine1');
            if (l1El) l1El.value = card.address_line1 || card.address || '';
            var l2El = document.getElementById('wsUserAddrLine2');
            if (l2El) l2El.value = card.address_line2 || '';
            var cEl = document.getElementById('wsUserAddrCity');
            if (cEl) cEl.value = card.city || '';
            var sEl = document.getElementById('wsUserAddrState');
            if (sEl) sEl.value = card.state || '';
            var pEl = document.getElementById('wsUserAddrPincode');
            if (pEl) pEl.value = card.pincode || '';
            var defEl = document.getElementById('wsUserAddrIsDefault');
            if (defEl) defEl.checked = !!(card.is_default_shipping || card.is_default);

            if (typeof showModal === 'function') {
                showModal('wsUserAddressModal');
            } else if (window.showModal) {
                window.showModal('wsUserAddressModal');
            }
        };

        window.closeUserAddressModal = function() {
            if (typeof hideModal === 'function') {
                hideModal('wsUserAddressModal');
            } else if (window.hideModal) {
                window.hideModal('wsUserAddressModal');
            }
        };

        window.handleSaveUserAddressForm = function(e) {
            if (e && typeof e.preventDefault === 'function') e.preventDefault();
            var id = document.getElementById('wsUserAddrId') ? document.getElementById('wsUserAddrId').value.trim() : '';
            var type = document.getElementById('wsUserAddrType') ? document.getElementById('wsUserAddrType').value : 'shipping';
            var recipient = document.getElementById('wsUserAddrRecipient') ? document.getElementById('wsUserAddrRecipient').value.trim() : '';
            var phone = document.getElementById('wsUserAddrPhone') ? document.getElementById('wsUserAddrPhone').value.trim() : '';
            var line1 = document.getElementById('wsUserAddrLine1') ? document.getElementById('wsUserAddrLine1').value.trim() : '';
            var line2 = document.getElementById('wsUserAddrLine2') ? document.getElementById('wsUserAddrLine2').value.trim() : '';
            var city = document.getElementById('wsUserAddrCity') ? document.getElementById('wsUserAddrCity').value.trim() : '';
            var state = document.getElementById('wsUserAddrState') ? document.getElementById('wsUserAddrState').value : 'Gujarat';
            var pincode = document.getElementById('wsUserAddrPincode') ? document.getElementById('wsUserAddrPincode').value.trim() : '';
            var isDef = document.getElementById('wsUserAddrIsDefault') && document.getElementById('wsUserAddrIsDefault').checked ? 1 : 0;

            if (!recipient || !phone || !line1 || !city || !pincode) {
                (window.showWsToast || showWsToast)('Please fill in recipient name, mobile number, full address, city, and 6-digit PIN code.', 'error');
                return false;
            }

            var btn = document.getElementById('wsBtnSaveUserAddrModal') ||
                      (e && e.target && e.target.querySelector ? e.target.querySelector('button[type="submit"]') : null);
            var oldHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.5" style="animation: wsSpin 1s linear infinite;"><circle cx="12" cy="12" r="10" stroke-opacity="0.25" stroke="currentColor"></circle><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor"></path></svg> <span>Saving Address...</span>';
            }

            var apiEndpoint = '/api/reseller.php';

            fetch(apiEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify({
                    action: 'save_address',
                    csrf_token: dtGetCsrfToken(),
                    id: id || '',
                    is_new: id ? 0 : 1,
                    address_type: type,
                    recipient_name: recipient,
                    company_name: recipient,
                    phone: phone,
                    address_line1: line1,
                    address: line1,
                    address_line2: line2,
                    city: city,
                    state: state,
                    pincode: pincode,
                    is_default_shipping: isDef
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = oldHtml || '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#111827" stroke-width="2.2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg> <span>Save Address</span>';
                }
                window.closeUserAddressModal();
                if (res && res.success) {
                    (window.showWsToast || showWsToast)(res.message || 'Address saved to database successfully!', 'success');
                    setTimeout(function() { window.location.reload(); }, 600);
                } else {
                    (window.showWsToast || showWsToast)((res && res.message) ? res.message : 'Could not save address.', 'error');
                }
            })
            .catch(function(err) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = oldHtml;
                }
                (window.showWsToast || showWsToast)('Could not save address. Check your connection and try again.', 'error');
            });

            return false;
        };

        window.setUserDefaultShipping = function(addrId) {
            if (!addrId) return;
            var apiEndpoint = '/api/reseller.php';

            fetch(apiEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify({
                    action: 'set_default_shipping',
                    csrf_token: dtGetCsrfToken(),
                    address_id: addrId
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res && res.success) {
                    (window.showWsToast || showWsToast)(res.message || 'Default shipping destination updated successfully!', 'success');
                    setTimeout(function() { window.location.reload(); }, 500);
                } else {
                    (window.showWsToast || showWsToast)((res && res.message) ? res.message : 'Failed to update default shipping.', 'error');
                }
            })
            .catch(function() {
                (window.showWsToast || showWsToast)('Could not update default shipping destination. Check your connection and try again.', 'error');
            });
        };

        window.deleteUserAddress = function(addrId) {
            if (!addrId) return;
            var performDelete = function() {
                var apiEndpoint = '/api/reseller.php';

                fetch(apiEndpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: dtJsonHeaders(),
                    body: JSON.stringify({
                        action: 'delete_address',
                        csrf_token: dtGetCsrfToken(),
                        address_id: addrId
                    })
                })
                .then(function(r) { return r.json(); })
                .then(function(res) {
                    if (res && res.success) {
                        (window.showWsToast || showWsToast)(res.message || 'Address removed from Address Book.', 'success');
                        var card = document.getElementById('wsUserAddrCard-' + addrId);
                        if (card) {
                            card.style.transition = 'all 0.3s ease';
                            card.style.opacity = '0';
                            card.style.transform = 'scale(0.95)';
                            setTimeout(function() { if (card) card.remove(); }, 300);
                        } else {
                            setTimeout(function() { window.location.reload(); }, 500);
                        }
                    } else {
                        (window.showWsToast || showWsToast)((res && res.message) ? res.message : 'Could not delete address.', 'error');
                    }
                })
                .catch(function() {
                    (window.showWsToast || showWsToast)('Failed to connect to server while removing address.', 'error');
                });
            };
            if (typeof window.dtShowConfirmModal === 'function') {
                window.dtShowConfirmModal('Are you sure you want to remove this address from your Address Book?', performDelete, { title: 'Remove Address', okText: 'Remove' });
            } else {
                (window.showWsToast || showWsToast)('Secure confirmation is unavailable. The address was not removed.', 'error');
            }
        };

        function setTopupAmount(amount, btn) {
            var input = document.getElementById('wsTopupAmountInput');
            if (input) input.value = amount;
            if (btn && btn.parentElement) {
                btn.parentElement.querySelectorAll('button').forEach(function(b){ b.classList.remove('active'); });
                btn.classList.add('active');
            }
        };

        function handleProcessWalletTopup() {
            var input = document.getElementById('wsTopupAmountInput');
            var amount = Number(input ? input.value : 0);
            if (!Number.isFinite(amount) || amount < 5000) {
                showWsToast('Enter a top-up request of at least ₹5,000.', 'error');
                return;
            }
            var channelEl = document.querySelector('input[name="topupChannel"]:checked');
            if (!channelEl || !['rtgs', 'upi'].includes(channelEl.value)) {
                showWsToast('Choose RTGS/NEFT or UPI as the intended payment method.', 'error');
                return;
            }
            var button = document.getElementById('wsWalletTopupSubmit');
            if (button) button.disabled = true;

            fetch('/api/reseller.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify({
                    action: 'wallet_topup_request',
                    csrf_token: dtGetCsrfToken(),
                    amount: amount,
                    channel: channelEl.value
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res && res.success) {
                    if (res.wallet) window.b2bWallet = res.wallet;
                    closeWalletTopupModal();
                    showWsToast((res.message || 'Top-up request recorded.') + ' Wallet funds remain unchanged until verification.', 'success');
                } else {
                    showWsToast((res && (res.error || res.message)) || 'Could not log recharge request.', 'error');
                }
            })
            .catch(function() {
                showWsToast('Unable to reach server for wallet recharge.', 'error');
            })
            .finally(function() {
                if (button) button.disabled = false;
            });
        };

        function requestCreditLimitBoost() {
            var user = window.b2bUser || {};
            var message = [
                'Hi DT Brand\'s Credit Desk, I would like to request a review of my reseller credit limit.',
                'Account: ' + (user.name || 'Reseller customer'),
                'Phone: ' + (user.phone || 'Please identify my account'),
                'Current limit: ₹' + (Number(user.credit_limit) || 0).toLocaleString('en-IN')
            ].join('\n');
            var url = 'https://wa.me/917046363528?text=' + encodeURIComponent(message);
            var contactWindow = window.open(url, '_blank');
            if (contactWindow) contactWindow.opener = null;
            else window.location.href = url;
            showWsToast('WhatsApp opened. Send the message to request a credit review.', 'success');
        };

        function requestWalletWithdrawal() {
            var wallet = window.b2bWallet || {};
            var currentBal = Math.max(0, Number(wallet.balance || 0) - Number(wallet.pending_payout || 0));
            if (!wallet.available || currentBal <= 0) {
                showWsToast('No withdrawable cash wallet balance available.', 'error');
                return;
            }
            fetch('/api/reseller.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify({
                    action: 'wallet_withdraw_request',
                    csrf_token: dtGetCsrfToken(),
                    amount: currentBal
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res && res.success) {
                    if (res.wallet) window.b2bWallet = res.wallet;
                    showWsToast(res.message || 'Payout withdrawal request submitted!', 'success');
                } else {
                    showWsToast((res && (res.error || res.message)) || 'Withdrawal request could not be processed.', 'error');
                }
            })
            .catch(function() {
                showWsToast('Unable to submit payout request right now.', 'error');
            });
        };





        document.addEventListener('DOMContentLoaded', function() {
            initResellerApp();
            updateWholesaleCartBadge();
            updateWholesaleWishlistBadge();
        });
        window.addEventListener('storage', function(e) {
            if (e && e.key === 'dtbrands_user') {
                initResellerApp();
            }
            if (e && e.key === 'dtbrands_cart') {
                updateWholesaleCartBadge();
            }
            if (e && e.key === 'dtbrands_wishlist') {
                updateWholesaleWishlistBadge();
            }
        });

    /* ════════════════════════════════════════════════════════════
           RESELLER CRM, CUSTOMERS & OPERATIONS ENGINE
        ════════════════════════════════════════════════════════════ */

        // 1. Initial Real-World Reseller Customers Dataset (Hydrated from MariaDB reseller_customers)
        var DEFAULT_RESELLER_CUSTOMERS = [];

        function getResellerCustomers() {
            if (Array.isArray(window.resellerCrmContacts)) {
                return window.resellerCrmContacts;
            }
            return [];
        };

        function syncCrmCustomerToDb(custObj) {
            if (!custObj || !window.b2bUser || !window.b2bUser.id) return Promise.resolve(null);
            return fetch('/api/reseller.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: dtJsonHeaders(),
                body: JSON.stringify({
                    action: 'save_crm_customer',
                    csrf_token: dtGetCsrfToken(),
                    id: custObj._dbId || (custObj.id && Number(custObj.id) < 1000000000 ? Number(custObj.id) : 0),
                    name: custObj.name || '',
                    mobile: custObj.mobile || custObj.whatsapp || '',
                    whatsapp: custObj.whatsapp || custObj.mobile || '',
                    email: custObj.email || '',
                    address: custObj.address || '',
                    city: custObj.city || '',
                    state: custObj.state || '',
                    pincode: custObj.pincode || '',
                    tags: Array.isArray(custObj.tags) ? custObj.tags : ['REGULAR'],
                    notes: Array.isArray(custObj.notes) ? custObj.notes : [],
                    followups: Array.isArray(custObj.followups) ? custObj.followups : []
                })
            }).then(function(r) { return r.json(); }).then(function(res) {
                if (res && res.success && res.id) {
                    custObj._dbId = res.id;
                    custObj.id = res.id;
                }
                return res;
            }).catch(function() { return null; });
        }

        function crmPhoneDigits(value) {
            var digits = String(value || '').replace(/\D/g, '');
            if (digits.length === 12 && digits.slice(0, 2) === '91') digits = digits.slice(2);
            if (digits.length === 11 && digits.charAt(0) === '0') digits = digits.slice(1);
            return digits;
        }

        function crmInlineArgument(value) {
            return encodeURIComponent(String(value == null ? '' : value)).replace(/'/g, '%27');
        }

        function deleteResellerCrmCustomer(customerId) {
            var remove = function() {
                fetch('/api/reseller.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: dtJsonHeaders(),
                    body: JSON.stringify({ action: 'delete_crm_customer', csrf_token: dtGetCsrfToken(), id: Number(customerId) })
                }).then(function(r) { return r.json(); }).then(function(res) {
                    if (!res || !res.success) {
                        showWsToast((res && (res.error || res.message)) || 'Customer could not be removed.', 'error');
                        return;
                    }
                    window.resellerCrmContacts = getResellerCustomers().filter(function(c) { return Number(c.id) !== Number(customerId); });
                    selectedCustomerIds.delete(Number(customerId));
                    window.resellerCrmSavedSnapshot = JSON.parse(JSON.stringify(window.resellerCrmContacts));
                    renderCrmCustomers();
                    if (typeof renderDashboardCrmWidgets === 'function') renderDashboardCrmWidgets();
                    if (typeof updateCrmCounts === 'function') updateCrmCounts();
                    var profileModal = document.getElementById('resellerCustomerProfileModal');
                    if (profileModal) profileModal.classList.remove('active');
                    currentActiveProfileCustomer = null;
                    showWsToast(res.message || 'Customer removed from your CRM.', 'success');
                }).catch(function() {
                    showWsToast('Unable to reach the server. Customer was not removed.', 'error');
                });
            };
            var confirmMessage = 'Remove this customer record from your reseller CRM? Existing orders and the buyer account will remain.';
            if (typeof window.dtShowConfirmModal === 'function') {
                window.dtShowConfirmModal(confirmMessage, remove, { title: 'Remove CRM Customer', okText: 'Remove' });
            } else {
                showWsToast('Secure confirmation is unavailable. The customer was not removed.', 'error');
            }
        }

        function saveResellerCustomers(customers, changedCustomer) {
            function renderSavedCrm() {
                renderCrmCustomers();
                if (typeof renderDashboardCrmWidgets === 'function') renderDashboardCrmWidgets(); else if (typeof window.renderDashboardCrmWidgets === 'function') window.renderDashboardCrmWidgets();
                if (typeof updateCrmCounts === 'function') updateCrmCounts(); else if (typeof window.updateCrmCounts === 'function') window.updateCrmCounts();
            }
            if (!changedCustomer) {
                window.resellerCrmContacts = Array.isArray(customers) ? customers : [];
                renderSavedCrm();
                return Promise.resolve(true);
            }
            var changed = Array.isArray(changedCustomer) ? changedCustomer : [changedCustomer];
            if (!changed.length) return Promise.resolve(true);
            return Promise.all(changed.map(syncCrmCustomerToDb)).then(function(results) {
                var saved = results.length > 0 && results.every(function(res) { return res && res.success; });
                var partiallySaved = results.some(function(res) { return res && res.success; }) && !saved;
                if (saved) {
                    window.resellerCrmContacts = Array.isArray(customers) ? customers : [];
                    window.resellerCrmSavedSnapshot = JSON.parse(JSON.stringify(window.resellerCrmContacts));
                    renderSavedCrm();
                    return true;
                }
                return fetch('/api/reseller.php?action=get_crm_customers', { credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(res) {
                        if (res && res.success && Array.isArray(res.customers)) {
                            window.resellerCrmContacts = res.customers;
                            window.resellerCrmSavedSnapshot = JSON.parse(JSON.stringify(res.customers));
                            renderSavedCrm();
                        }
                        showWsToast(partiallySaved
                            ? 'Some CRM updates saved before another failed. The displayed list now matches the server.'
                            : 'Could not save CRM changes. The displayed list was reloaded from the server.', 'error');
                        return false;
                    })
                    .catch(function() {
                        if (Array.isArray(window.resellerCrmSavedSnapshot)) {
                            window.resellerCrmContacts = JSON.parse(JSON.stringify(window.resellerCrmSavedSnapshot));
                            renderSavedCrm();
                        }
                        showWsToast('Could not save CRM changes or reload the server list. Refresh before continuing.', 'error');
                        return false;
                    });
            });
        };

        var currentCustomerFilterTag = 'all';
        var currentCustomerSearchTerm = '';
        var selectedCustomerIds = new Set();
        var currentActiveProfileCustomer = null;

                // 3. Tab Switching Extension
        function switchWsTab(tabName) {
            try {
                if (!tabName) return;
                var cleanName = tabName.toLowerCase();

                // Hide all panes
                document.querySelectorAll('.ws-tab-pane').forEach(function(el) {
                    el.classList.remove('active');
                });
                // Unhighlight all sidebar nav items
                document.querySelectorAll('.ws-nav-item').forEach(function(el) {
                    el.classList.remove('active');
                });
                // Unhighlight all mobile dock items
                document.querySelectorAll('.ws-dock-btn').forEach(function(el) {
                    el.classList.remove('active');
                });

                var targetPaneId = 'tabPane' + cleanName.charAt(0).toUpperCase() + cleanName.slice(1);
                var targetPane = document.getElementById(targetPaneId);
                if (targetPane) {
                    targetPane.classList.add('active');
                } else {
                    console.warn('Pane not found for:', targetPaneId);
                }

                // Highlight active nav item
                document.querySelectorAll('.ws-nav-item').forEach(function(btn) {
                    var attr = btn.getAttribute('onclick') || '';
                    if (attr.toLowerCase().indexOf("'" + cleanName + "'") !== -1 || attr.toLowerCase().indexOf('"' + cleanName + '"') !== -1) {
                        btn.classList.add('active');
                    }
                });

                // Highlight mobile dock item
                var dockBtn = document.getElementById('dockBtn' + cleanName.charAt(0).toUpperCase() + cleanName.slice(1));
                if (dockBtn) dockBtn.classList.add('active');

                // Trigger tab-specific data rendering
                if (cleanName === 'customers') {
                    if (typeof renderCrmCustomers === 'function') renderCrmCustomers();
                    if (typeof updateCrmCounts === 'function') updateCrmCounts();
                } else if (cleanName === 'profit') {
                    if (typeof renderProfitLedger === 'function') renderProfitLedger();
                } else if (cleanName === 'followups') {
                    if (typeof renderFollowupsTable === 'function') renderFollowupsTable();
                } else if (cleanName === 'recommendations') {
                    if (typeof populateRecommendationSelect === 'function') populateRecommendationSelect();
                } else if (cleanName === 'orders') {
                    if (typeof renderOrdersView === 'function') renderOrdersView(activeOrdersList);
                } else if (cleanName === 'overview') {
                    if (typeof renderDashboardCrmWidgets === 'function') renderDashboardCrmWidgets();
                }

                window.scrollTo({ top: 0, behavior: 'smooth' });
                if (typeof toggleSidebar === 'function') toggleSidebar(false);
            } catch(e) {
                console.error('switchWsTab error:', e);
            }
        }
        window.switchWsTab = switchWsTab;


        // 4. Render Customers Table & Mobile Cards
        function getFilteredCrmCustomers(customers) {
            var query = currentCustomerSearchTerm.toLowerCase();
            return (Array.isArray(customers) ? customers : []).filter(function(c) {
                var matchTag = currentCustomerFilterTag === 'all' || (c.tags || []).some(function(t) { return String(t).toUpperCase() === currentCustomerFilterTag.toUpperCase(); });
                var matchSearch = !query || String(c.name || '').toLowerCase().indexOf(query) !== -1 ||
                    String(c.mobile || '').indexOf(currentCustomerSearchTerm) !== -1 || String(c.city || '').toLowerCase().indexOf(query) !== -1;
                return matchTag && matchSearch;
            });
        }

        function renderCrmCustomers() {
            var customers = getResellerCustomers();
            var tbody = document.getElementById('crmCustomersTbody');
            var mobList = document.getElementById('crmCustomersMobileList');
            if (!tbody || !mobList) return;

            tbody.innerHTML = '';
            mobList.innerHTML = '';

            var filtered = getFilteredCrmCustomers(customers);

            if (filtered.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding:30px; color:var(--ws-text-muted);">No customers found matching the criteria.</td></tr>';
                mobList.innerHTML = '<div style="text-align:center; padding:30px; color:var(--ws-text-muted);">No customers found.</div>';
                updateBulkToolbarState();
                return;
            }

            filtered.forEach(function(c) {
                var customerId = Number(c.id) || 0;
                var customerName = escapeWsHtml(c.name || '');
                var customerPhone = escapeWsHtml(c.mobile || '');
                var customerEmail = escapeWsHtml(c.email || 'No email');
                var customerCity = escapeWsHtml(c.city || '');
                var customerState = escapeWsHtml(c.state || '');
                var customerPincode = escapeWsHtml(c.pincode || '');
                var isChecked = selectedCustomerIds.has(customerId);
                var customerMetricsTracked = Object.prototype.hasOwnProperty.call(c, 'totalOrders');
                var orderCountLabel = customerMetricsTracked ? String(Number(c.totalOrders) || 0) : '—';
                var spendLabel = customerMetricsTracked ? '₹' + Number(c.totalPurchase || 0).toLocaleString('en-IN') : '—';
                var profitLabel = customerMetricsTracked ? '₹' + Number(c.totalProfit || 0).toLocaleString('en-IN') : '—';
                var tagsHtml = (c.tags || []).map(function(rawTag) {
                    var t = String(rawTag || '');
                    var cls = 'crm-tag-regular';
                    if (t === 'VIP') cls = 'crm-tag-vip';
                    else if (t === 'REPEAT') cls = 'crm-tag-repeat';
                    else if (t === 'NEW') cls = 'crm-tag-new';
                    else if (t === 'HIGH VALUE') cls = 'crm-tag-highvalue';
                    else if (t === 'INACTIVE') cls = 'crm-tag-inactive';
                    else if (t === 'FOLLOW-UP') cls = 'crm-tag-followup';
                    return '<span class="crm-tag ' + cls + '">' + escapeWsHtml(t) + '</span>';
                }).join(' ');

                // Desktop Table Row
                var tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><input type="checkbox" ${isChecked ? 'checked' : ''} onchange="toggleCustomerSelect(${customerId}, this.checked)"></td>
                    <td>
                        <div style="display:flex; align-items:center; gap:10px; cursor:pointer;" onclick="openCustomerProfileModal(${customerId})">
                            <div style="width:34px; height:34px; border-radius:50%; background:linear-gradient(135deg, #8A681F, #D4AF37); color:#FFF; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:0.80rem;">
                                ${escapeWsHtml((c.name || 'C').charAt(0))}
                            </div>
                            <div>
                                <div style="font-weight:800; font-size:0.84rem; color:var(--ws-text-main);">${customerName}</div>
                                <div style="font-size:0.70rem; color:var(--ws-text-muted);">${customerPhone} &bull; ${customerEmail}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div style="font-size:0.78rem; font-weight:700;">${customerCity}, ${customerState}</div>
                        <div style="font-size:0.68rem; color:var(--ws-text-muted);">${customerPincode}</div>
                    </td>
                    <td><div style="display:flex; gap:4px; flex-wrap:wrap;">${tagsHtml}</div></td>
                    <td style="text-align:right; font-weight:800;">${orderCountLabel}</td>
                    <td style="text-align:right; font-weight:800; color:var(--ws-text-main);">${spendLabel}</td>
                    <td style="text-align:right; font-weight:900; color:#047857;">${profitLabel}</td>
                    <td style="text-align:center; font-size:0.76rem; font-weight:600; color:var(--ws-text-muted); white-space:nowrap; padding:12px 14px;">${customerMetricsTracked ? escapeWsHtml(c.lastOrder || '—') : '—'}</td>
                    <td style="text-align:center; padding:12px 14px; white-space:nowrap;">
                        <div class="crm-action-btn-group">
                            <button class="crm-btn-view" onclick="openCustomerProfileModal(${customerId})" title="View Customer Profile" aria-label="View Customer Profile">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                            <button class="crm-btn-wa" onclick="sendCustomerWhatsAppMessage(${customerId})" title="Chat on WhatsApp" aria-label="WhatsApp Customer">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2z"/></svg>
                            </button>
                            <button class="crm-btn-reorder" onclick="openResellerQuickOrderDrawer(${customerId})" title="1-Tap Quick Reorder" aria-label="Quick Reorder">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#FFFFFF" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                            </button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);

                // Mobile Card View
                var card = document.createElement('div');
                card.className = 'ws-mobile-order-card';
                card.style.borderLeft = '3px solid var(--ws-gold-primary)';
                card.innerHTML = `
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:8px;">
                        <div style="display:flex; align-items:center; gap:8px;" onclick="openCustomerProfileModal(${customerId})">
                            <div style="width:36px; height:36px; border-radius:50%; background:var(--ws-gold-primary); color:#FFF; display:flex; align-items:center; justify-content:center; font-weight:800;">
                                ${escapeWsHtml((c.name || 'C').charAt(0))}
                            </div>
                            <div>
                                <div style="font-weight:800; font-size:0.86rem;">${customerName}</div>
                                <div style="font-size:0.72rem; color:var(--ws-text-muted);">${customerPhone} &bull; ${customerCity}</div>
                            </div>
                        </div>
                        <button class="ws-btn ws-btn-sm" onclick="sendCustomerWhatsAppMessage(${customerId})" style="background:#25D366; color:#FFF; padding:5px 10px; border-radius:6px; display:inline-flex; align-items:center; gap:5px;"><svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" style="display:inline-block; vertical-align:middle;"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2z"/></svg><span>WhatsApp</span></button>
                    </div>
                    <div style="margin-bottom:8px;">${tagsHtml}</div>
                    <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; background:#FAF8F4; padding:8px; border-radius:8px; text-align:center; margin-bottom:10px;">
                        <div>
                            <div style="font-size:0.65rem; color:var(--ws-text-muted);">Orders</div>
                            <div style="font-weight:800; font-size:0.80rem;">${orderCountLabel}</div>
                        </div>
                        <div>
                            <div style="font-size:0.65rem; color:var(--ws-text-muted);">Total Spend</div>
                            <div style="font-weight:800; font-size:0.80rem;">${spendLabel}</div>
                        </div>
                        <div>
                            <div style="font-size:0.65rem; color:var(--ws-text-muted);">Profit</div>
                            <div style="font-weight:900; font-size:0.80rem; color:#047857;">${profitLabel}</div>
                        </div>
                    </div>
                    <div style="display:flex; gap:6px;">
                        <button class="ws-btn ws-btn-secondary ws-btn-sm" style="flex:1; display:inline-flex; align-items:center; justify-content:center; gap:4px;" onclick="openCustomerProfileModal(${customerId})">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                            <span>View Profile</span>
                        </button>
                        <button class="ws-btn ws-btn-primary ws-btn-sm" style="flex:1; display:inline-flex; align-items:center; justify-content:center; gap:4px;" onclick="openResellerQuickOrderDrawer(${customerId})">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                            <span>Quick Order</span>
                        </button>
                    </div>
                `;
                mobList.appendChild(card);
            });
            updateBulkToolbarState();
        };

        // 5. Update CRM KPI summary numbers
        function updateCrmCounts() {
            var customers = getResellerCustomers();
            var total = customers.length;
            var vip = customers.filter(function(c) { return (c.tags || []).indexOf('VIP') !== -1; }).length;
            var hasOrderMetrics = customers.length > 0 && customers.every(function(c) { return Object.prototype.hasOwnProperty.call(c, 'totalOrders'); });
            var repeat = customers.filter(function(c) { return Number(c.totalOrders) > 1; }).length;
            var rate = hasOrderMetrics ? (total > 0 ? ((repeat / total) * 100).toFixed(1) + '%' : '0%') : '—';

            var elTotal = document.getElementById('crmTotalCustomersCount');
            var elVip = document.getElementById('crmVipCustomersCount');
            var elRate = document.getElementById('crmRepeatRateVal');
            var elNav = document.getElementById('navCustomersCount');

            if (elTotal) elTotal.textContent = total;
            if (elVip) elVip.textContent = vip;
            if (elRate) elRate.textContent = rate;
            if (elNav) elNav.textContent = total;
        };

        // 6. Customer Search & Tag Filters
        function filterCustomersByTag(tag, btn) {
            currentCustomerFilterTag = tag;
            var pills = document.querySelectorAll('#customerTagFilterPills .ws-filter-pill');
            pills.forEach(function(p) { p.classList.remove('active'); });
            if (btn) btn.classList.add('active');
            renderCrmCustomers();
        };

        function handleCustomerSearch(val) {
            currentCustomerSearchTerm = (val || '').trim();
            var clearBtn = document.getElementById('customerSearchClear');
            if (clearBtn) clearBtn.style.display = currentCustomerSearchTerm ? 'block' : 'none';
            renderCrmCustomers();
        };

        function clearCustomerSearch() {
            var input = document.getElementById('customerSearchInput');
            if (input) input.value = '';
            handleCustomerSearch('');
        };

        // 7. Customer Profile Modal Controller
        function openCustomerProfileModal(custId) {
            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
            if (!c) return;
            var customerId = Number(c.id) || 0;
            var customerName = escapeWsHtml(c.name || 'Customer');
            var customerMobile = escapeWsHtml(c.mobile || '');
            var customerCity = escapeWsHtml(c.city || '');
            var customerState = escapeWsHtml(c.state || '');
            var customerEmail = escapeWsHtml(c.email || 'N/A');
            var callNumber = String(c.mobile || '').replace(/[^0-9+*#,;]/g, '');

            currentActiveProfileCustomer = c;
            var hero = document.getElementById('crmProfileHero');
            var ribbon = document.getElementById('crmProfileActionRibbon');

            var tagsHtml = (c.tags || []).map(function(t) {
                return '<span class="crm-tag crm-tag-vip">' + escapeWsHtml(t) + '</span>';
            }).join(' ');

            var hasCustomerOrderMetrics = Object.prototype.hasOwnProperty.call(c, 'totalOrders');
            var aov = hasCustomerOrderMetrics && c.totalOrders > 0 ? Math.round(c.totalPurchase / c.totalOrders) : null;

            if (hero) {
                hero.innerHTML = `
                    <div style="display:flex; align-items:center; gap:14px;">
                        <div class="crm-avatar-lg">${escapeWsHtml((c.name || 'C').charAt(0))}</div>
                        <div>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <h2 style="margin:0; font-size:1.15rem; font-weight:900; color:var(--ws-text-main);">${customerName}</h2>
                                ${tagsHtml}
                            </div>
                            <div style="font-size:0.75rem; color:var(--ws-text-muted); margin-top:3px;">
                                ${customerMobile} &bull; ${customerCity}, ${customerState} &bull; ${customerEmail}
                            </div>
                        </div>
                    </div>
                    <div style="display:flex; gap:16px; background:#FFFFFF; padding:10px 16px; border-radius:10px; border:1px solid var(--ws-border);">
                        <div style="text-align:center;">
                            <div style="font-size:0.65rem; color:var(--ws-text-muted); font-weight:700;">TOTAL SPEND</div>
                            <div style="font-size:1.05rem; font-weight:900; color:var(--ws-gold-primary);">${hasCustomerOrderMetrics ? '₹' + Number(c.totalPurchase || 0).toLocaleString('en-IN') : '—'}</div>
                        </div>
                        <div style="text-align:center; border-left:1px solid var(--ws-border); padding-left:14px;">
                            <div style="font-size:0.65rem; color:var(--ws-text-muted); font-weight:700;">PROFIT EARNED</div>
                            <div style="font-size:1.05rem; font-weight:900; color:#047857;">${hasCustomerOrderMetrics ? '₹' + Number(c.totalProfit || 0).toLocaleString('en-IN') : '—'}</div>
                        </div>
                        <div style="text-align:center; border-left:1px solid var(--ws-border); padding-left:14px;">
                            <div style="font-size:0.65rem; color:var(--ws-text-muted); font-weight:700;">AOV</div>
                            <div style="font-size:1.05rem; font-weight:800; color:var(--ws-text-main);">${aov === null ? '—' : '₹' + aov.toLocaleString('en-IN')}</div>
                        </div>
                    </div>
                `;
            }

            if (ribbon) {
                ribbon.innerHTML = `
                    <button class="crm-btn-action wa" onclick="sendCustomerWhatsAppMessage(${customerId})" style="display:inline-flex; align-items:center; gap:5px;">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                        <span>WhatsApp Customer</span>
                    </button>
                    <a href="tel:${callNumber}" class="crm-btn-action" style="display:inline-flex; align-items:center; gap:5px;">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                        <span>Call</span>
                    </a>
                    <button class="crm-btn-action primary" onclick="closeCustomerProfileModal(); openResellerQuickOrderDrawer(${customerId});" style="display:inline-flex; align-items:center; gap:5px;">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                        <span>Order Estimate</span>
                    </button>
                    <button class="crm-btn-action" onclick="openRepeatOrderModal(${customerId})">
                        Repeat Order
                    </button>
                    <button class="crm-btn-action" onclick="openAddNoteModal(${customerId})" style="display:inline-flex; align-items:center; gap:5px;">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                        <span>Add Note</span>
                    </button>
                    <button class="crm-btn-action" onclick="openScheduleFollowupModal(${customerId})" style="display:inline-flex; align-items:center; gap:5px;">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        <span>Add Follow-up</span>
                    </button>
                    <button class="crm-btn-action" onclick="openAddCustomerModal(${customerId})" style="display:inline-flex; align-items:center; gap:5px;">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                        <span>Edit Customer</span>
                    </button>
                    <button class="crm-btn-action danger" onclick="deleteResellerCrmCustomer(${customerId})" title="Remove this record from the reseller CRM">
                        Remove from CRM
                    </button>
                `;
            }

            // Update badge counts
            var notesBadge = document.getElementById('profNotesBadge');
            var followBadge = document.getElementById('profFollowupsBadge');
            if (notesBadge) notesBadge.textContent = (c.notes || []).length;
            if (followBadge) followBadge.textContent = (c.followups || []).length;

            // Load sub tabs
            renderProfileOrdersTab(c);
            renderProfileProductsTab(c);
            renderProfileRecommendedTab(c);
            renderProfileLedgerTab(c);
            renderProfileNotesTab(c);
            renderProfileFollowupsTab(c);
            renderProfileTimelineTab(c);

            var modal = document.getElementById('resellerCustomerProfileModal');
            if (modal) modal.classList.add('active');
        };

        function closeCustomerProfileModal() {
            var modal = document.getElementById('resellerCustomerProfileModal');
            if (modal) modal.classList.remove('active');
        };

        function switchProfileTab(tabKey, btn) {
            document.querySelectorAll('.crm-prof-tab-content').forEach(function(el) {
                el.style.display = 'none';
            });
            document.querySelectorAll('.crm-profile-tab').forEach(function(b) {
                b.classList.remove('active');
            });
            var target = document.getElementById('profTab-' + tabKey);
            if (target) target.style.display = 'block';
            if (btn) btn.classList.add('active');
        };

        function refreshProfileCrmCounts(c) {
            if (!c || !currentActiveProfileCustomer || Number(currentActiveProfileCustomer.id) !== Number(c.id)) return;
            var notesBadge = document.getElementById('profNotesBadge');
            var followBadge = document.getElementById('profFollowupsBadge');
            if (notesBadge) notesBadge.textContent = (c.notes || []).length;
            if (followBadge) followBadge.textContent = (c.followups || []).length;
        }

        // 8. Profile Tab Renderers
        function renderProfileOrdersTab(c) {
            var container = document.getElementById('profOrdersList');
            if (!container) return;
            container.innerHTML = '<div style="padding:18px; color:var(--ws-text-muted);">No end-customer orders are linked to this CRM contact yet. Reseller account orders are shown in the Orders section.</div>';
        };

        /* This tab is labelled "Purchased Products", but nothing here knows what
           any customer bought: it used to take the first four products in the
           catalogue and print "Purchased 2 Times" under each one, for every
           customer. Per-customer reseller purchase history is not stored
           anywhere yet, so the tab says so instead of inventing four sarees. */
        function renderProfileProductsTab(c) {
            var container = document.getElementById('profProductsList');
            if (!container) return;
            container.innerHTML =
                '<div style="grid-column:1 / -1; padding:22px; text-align:center; border:1px dashed var(--ws-border);' +
                ' border-radius:8px; background:#FAF8F4; color:var(--ws-text-muted); font-size:0.8rem;">' +
                'Purchase history for this customer is not recorded in the database yet, so there is nothing to list here.' +
                '</div>';
        };

        function renderProfileRecommendedTab(c) {
            var container = document.getElementById('profRecommendedList');
            if (!container) return;
            var prods = (window.allProducts || []).slice(0, 4);
            if (!prods.length) {
                container.innerHTML =
                    '<div style="grid-column:1 / -1; padding:22px; text-align:center; border:1px dashed var(--ws-border);' +
                    ' border-radius:8px; background:#FAF8F4; color:var(--ws-text-muted); font-size:0.8rem;">' +
                    'No products are in the catalogue yet.</div>';
                return;
            }
            container.innerHTML = prods.map(function(p) {
                /* The price fell back to 2199 whenever a product had no trade
                   price set, so an unpriced saree was quoted at a figure the
                   firm never entered. */
                var rCost = qoProductCost(p);
                var rImg = p.image || '/assets/images/no-image.svg';
                var safeName = escapeWsHtml(p.name || '');
                var safeImage = escapeWsHtml(rImg);
                return `
                    <div class="ws-product-card" style="padding:10px;">
                        <img src="${safeImage}" alt="${safeName}" style="width:100%; height:130px; object-fit:cover; border-radius:6px; margin-bottom:6px;">
                        <div style="font-weight:800; font-size:0.76rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${safeName}</div>
                        <div style="font-size:0.78rem; font-weight:900; color:var(--ws-gold-primary); margin-top:2px;">${rCost > 0 ? '₹' + rCost.toLocaleString('en-IN') : 'Price on request'}</div>
                        <button class="ws-btn ws-btn-primary ws-btn-sm" style="width:100%; margin-top:6px; font-size:0.68rem; padding:4px; display:inline-flex; align-items:center; justify-content:center; gap:4px;" onclick="closeCustomerProfileModal(); openResellerQuickOrderDrawer(${Number(c.id) || 0}, ${Number(p.id) || 0});">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                            <span>Prepare Quote</span>
                        </button>
                    </div>
                `;
            }).join('');
        };

        function renderProfileLedgerTab(c) {
            var container = document.getElementById('profLedgerContent');
            if (!container) return;
            container.textContent = 'Customer sales and transactions are not linked to this CRM contact. Reseller procurement orders belong in the Orders section.';
        };

        function renderProfileNotesTab(c) {
            var container = document.getElementById('profNotesList');
            if (!container) return;
            var notes = c.notes || [];
            if (notes.length === 0) {
                container.innerHTML = '<div style="text-align:center; color:var(--ws-text-muted); padding:20px;">No notes yet. Click "+ Add Note" to create one.</div>';
                return;
            }
            container.innerHTML = notes.map(function(n) {
                return `
                    <div style="background:#FAF8F4; border:1px solid var(--ws-border); border-radius:8px; padding:10px 14px;">
                    <div style="font-size:0.80rem; color:var(--ws-text-main); font-weight:600; line-height:1.4;">${escapeWsHtml(n.text)}</div>
                        <div style="font-size:0.68rem; color:var(--ws-text-muted); margin-top:4px;">${escapeWsHtml(n.date || 'Recently')} &bull; By: <strong>${escapeWsHtml(n.creator || 'Reseller')}</strong></div>
                    </div>
                `;
            }).join('');
        };

        function renderProfileFollowupsTab(c) {
            var container = document.getElementById('profFollowupsList');
            if (!container) return;
            var fList = c.followups || [];
            if (fList.length === 0) {
                container.innerHTML = '<div style="text-align:center; color:var(--ws-text-muted); padding:20px;">No scheduled follow-ups. Click "+ Add Follow-up" to schedule one.</div>';
                return;
            }
            container.innerHTML = fList.map(function(f) {
                var isActive = !['completed', 'cancelled'].includes(String(f.status || 'Pending').toLowerCase());
                return `
                    <div style="background:#FAF8F4; border:1px solid var(--ws-border); border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center;">
                        <div>
                            <div style="font-size:0.82rem; font-weight:800; color:var(--ws-text-main);">${escapeWsHtml(f.note)}</div>
                            <div style="font-size:0.70rem; color:var(--ws-text-muted); margin-top:2px;">${escapeWsHtml(f.date || '')} at ${escapeWsHtml(f.time || '')} &bull; Status: <span class="crm-tag crm-tag-followup">${escapeWsHtml(f.status || 'Pending')}</span></div>
                        </div>
                        ${isActive ? `<button class="ws-btn ws-btn-secondary ws-btn-sm" onclick="markFollowupCompleted(${Number(c.id) || 0}, ${Number(f.id) || 0})">Mark Done</button>` : ''}
                    </div>
                `;
            }).join('');
        };

        function renderProfileTimelineTab(c) {
            var container = document.getElementById('profTimelineList');
            if (!container) return;
            container.textContent = 'Customer order activity is unavailable until end-customer orders are explicitly linked to CRM contacts.';
        };

        // 9. Add / Edit Customer Modal & Smart UI Helpers
        function openAddCustomerModal(editId) {
            var modal = document.getElementById('resellerAddCustomerModal');
            var title = document.getElementById('addCustomerModalTitle');
            var formId = document.getElementById('custFormId');
            var formName = document.getElementById('custFormName');
            var formMobile = document.getElementById('custFormMobile');
            var formWhatsapp = document.getElementById('custFormWhatsapp');
            var formEmail = document.getElementById('custFormEmail');
            var formAddress = document.getElementById('custFormAddress');
            var formCity = document.getElementById('custFormCity');
            var formState = document.getElementById('custFormState');
            var formPincode = document.getElementById('custFormPincode');
            var formTags = document.getElementById('custFormTags');
            var formNotes = document.getElementById('custFormNotes');
            if (formNotes) formNotes.value = '';

            if (editId) {
                var customers = getResellerCustomers();
                var c = customers.find(function(x) { return Number(x.id) === Number(editId); });
                if (c) {
                    if (title) title.innerHTML = '<span>Edit Customer Profile</span>';
                    if (formId) formId.value = c.id;
                    if (formName) formName.value = c.name;
                    if (formMobile) formMobile.value = crmPhoneDigits(c.mobile);
                    if (formWhatsapp) formWhatsapp.value = crmPhoneDigits(c.whatsapp || c.mobile);
                    if (formEmail) formEmail.value = c.email || '';
                    if (formAddress) formAddress.value = c.address || '';
                    if (formCity) formCity.value = c.city || '';
                    if (formState) formState.value = c.state || '';
                    if (formPincode) formPincode.value = c.pincode || '';
                    if (formTags) formTags.value = (c.tags || []).join(', ');
                }
            } else {
                if (title) title.innerHTML = '<span>Add New Customer</span>';
                if (formId) formId.value = '';
                if (formName) formName.value = '';
                if (formMobile) formMobile.value = '';
                if (formWhatsapp) formWhatsapp.value = '';
                if (formEmail) formEmail.value = '';
                if (formAddress) formAddress.value = '';
                if (formCity) formCity.value = '';
                if (formState) formState.value = '';
                if (formPincode) formPincode.value = '';
                if (formTags) formTags.value = 'NEW';
                if (formNotes) formNotes.value = '';
            }

            // Sync clear button states for all inputs
            ['custFormName', 'custFormMobile', 'custFormWhatsapp', 'custFormEmail', 'custFormAddress', 'custFormCity', 'custFormState', 'custFormPincode', 'custFormTags'].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) handleSmartInputChange(el);
            });

            syncCustTagChips();

            if (modal) modal.classList.add('active');
        };

        function handleSmartInputChange(inputEl) {
            if (!inputEl) return;
            var wrap = inputEl.closest ? inputEl.closest('.ws-smart-input-wrap') : null;
            if (!wrap) return;
            var clearBtn = wrap.querySelector('.ws-input-clear-btn');
            if (inputEl.value && inputEl.value.trim().length > 0) {
                wrap.classList.add('has-value');
                if (clearBtn) clearBtn.classList.add('visible');
            } else {
                wrap.classList.remove('has-value');
                if (clearBtn) clearBtn.classList.remove('visible');
            }
        };

        function clearSmartInput(inputId) {
            var input = document.getElementById(inputId);
            if (input) {
                input.value = '';
                handleSmartInputChange(input);
                input.focus();
            }
        };

        function setCustWhatsappSame() {
            var mobile = document.getElementById('custFormMobile');
            var whatsapp = document.getElementById('custFormWhatsapp');
            var btn = document.getElementById('btnCustSyncWhatsapp');
            if (mobile && whatsapp) {
                if (!mobile.value.trim()) {
                    showWsToast('Please enter Mobile Number first', 'error');
                    mobile.focus();
                    return;
                }
                whatsapp.value = mobile.value.trim();
                handleSmartInputChange(whatsapp);
                if (btn) {
                    var origHtml = btn.innerHTML;
                    btn.innerHTML = '<span>Synced!</span>';
                    btn.style.background = '#10B981';
                    btn.style.color = '#FFFFFF';
                    btn.style.borderColor = '#10B981';
                    setTimeout(function() {
                        btn.innerHTML = origHtml;
                        btn.style.background = '';
                        btn.style.color = '';
                        btn.style.borderColor = '';
                    }, 1800);
                }
                showWsToast(' WhatsApp number synced with Mobile!');
            }
        };

        function toggleCustTagChip(chipEl, tagName) {
            var input = document.getElementById('custFormTags');
            if (!input) return;
            var currentTags = input.value.split(',').map(function(t) { return t.trim().toUpperCase(); }).filter(Boolean);
            var tagUpper = tagName.toUpperCase();
            var idx = currentTags.indexOf(tagUpper);
            if (idx > -1) {
                currentTags.splice(idx, 1);
            } else {
                currentTags.push(tagUpper);
            }
            input.value = currentTags.join(', ');
            syncCustTagChips();
        };

        function syncCustTagChips() {
            var input = document.getElementById('custFormTags');
            if (!input) return;
            var currentTags = input.value.split(',').map(function(t) { return t.trim().toUpperCase(); }).filter(Boolean);
            var chips = document.querySelectorAll('#custSmartTagChips .ws-smart-chip');
            chips.forEach(function(chip) {
                var text = chip.textContent.replace(/[^a-zA-Z0-9 ]/g, '').trim().toUpperCase();
                if (currentTags.indexOf(text) > -1) {
                    chip.classList.add('active');
                } else {
                    chip.classList.remove('active');
                }
            });
        };

        function insertCustNotePrompt(promptText) {
            var notes = document.getElementById('custFormNotes');
            if (!notes) return;
            if (notes.value.trim()) {
                if (notes.value.indexOf(promptText) === -1) {
                    notes.value = notes.value.trim() + ' • ' + promptText;
                }
            } else {
                notes.value = promptText;
            }
            notes.focus();
        };

        function handleSmartPinAutoFill(pinVal) {
            var cleanPin = (pinVal || '').trim();
            if (cleanPin.length === 6) {
                var cityInput = document.getElementById('custFormCity');
                var stateInput = document.getElementById('custFormState');
                // PIN prefixes can cover multiple districts; leave location to the user.
            }
        };

        function closeAddCustomerModal() {
            var modal = document.getElementById('resellerAddCustomerModal');
            if (modal) modal.classList.remove('active');
        };

        function handleSaveCustomerSubmit() {
            var formId = document.getElementById('custFormId').value;
            var name = document.getElementById('custFormName').value.trim();
            var mobile = document.getElementById('custFormMobile').value.trim();
            var whatsapp = document.getElementById('custFormWhatsapp').value.trim() || mobile;
            var email = document.getElementById('custFormEmail').value.trim();
            var address = document.getElementById('custFormAddress').value.trim();
            var city = document.getElementById('custFormCity').value.trim();
            var state = document.getElementById('custFormState').value.trim();
            var pincode = document.getElementById('custFormPincode').value.trim();
            var tagsRaw = document.getElementById('custFormTags').value.trim();
            var tags = tagsRaw ? tagsRaw.split(',').map(function(t) { return t.trim().toUpperCase(); }) : ['NEW'];
            var notesText = (document.getElementById('custFormNotes') ? document.getElementById('custFormNotes').value.trim() : '');

            var mobileDigits = crmPhoneDigits(mobile);
            var whatsappDigits = crmPhoneDigits(whatsapp);
            if (!name || name.length > 150 || !/^[6-9]\d{9}$/.test(mobileDigits)) {
                showWsToast('Enter a customer name and valid 10-digit Indian mobile number.', 'error');
                return;
            }
            if (whatsappDigits && !/^[6-9]\d{9}$/.test(whatsappDigits)) {
                showWsToast('Enter a valid 10-digit Indian WhatsApp number.', 'error');
                return;
            }
            if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                showWsToast('Enter a valid email address.', 'error');
                return;
            }
            if (pincode && !/^\d{6}$/.test(pincode)) {
                showWsToast('Enter a valid 6-digit PIN code.', 'error');
                return;
            }
            if (city.length > 100 || state.length > 100 || address.length > 10000 || notesText.length > 5000 || tags.length > 20 || tags.some(function(tag) { return tag.length > 50; })) {
                showWsToast('Keep city/state within 100 characters, address within 10,000, notes within 5,000, and use at most 20 tags of 50 characters each.', 'error');
                return;
            }
            name = name.slice(0, 150);
            mobile = mobileDigits;
            whatsapp = whatsappDigits || mobileDigits;
            tags = Array.from(new Set(tags.filter(Boolean))).slice(0, 20);

            var customers = getResellerCustomers();

            var editedCust = null;
            if (formId) {
                var c = customers.find(function(x) { return Number(x.id) === Number(formId); });
                if (c) {
                    c.name = name;
                    c.mobile = mobile;
                    c.whatsapp = whatsapp;
                    c.email = email;
                    c.address = address;
                    c.city = city;
                    c.state = state;
                    c.pincode = pincode;
                    c.tags = tags;
                    if (notesText) {
                        c.notes = c.notes || [];
                        c.notes.unshift({ id: Date.now(), text: notesText, date: new Date().toLocaleString(), creator: (window.b2bUser && window.b2bUser.name) || 'Reseller Partner' });
                    }
                    editedCust = c;
                }
            } else {
                var newCust = {
                    id: Date.now(),
                    name: name,
                    mobile: mobile,
                    whatsapp: whatsapp,
                    email: email,
                    address: address,
                    city: city,
                    state: state,
                    pincode: pincode,
                    tags: tags,
                    notes: notesText ? [{ id: Date.now(), text: notesText, date: new Date().toLocaleString(), creator: (window.b2bUser && window.b2bUser.name) || 'Reseller Partner' }] : [],
                    followups: []
                };
                customers.unshift(newCust);
                editedCust = newCust;
            }

            if (!editedCust) {
                showWsToast('Customer could not be found. Refresh the page and try again.', 'error');
                return;
            }

            var saveButton = document.getElementById('crmCustomerSaveButton');
            if (saveButton) saveButton.disabled = true;
            saveResellerCustomers(customers, editedCust).then(function(saved) {
                if (saveButton) saveButton.disabled = false;
                if (!saved) return;
                closeAddCustomerModal();
                if (currentActiveProfileCustomer && Number(currentActiveProfileCustomer.id) === Number(editedCust.id)) {
                    openCustomerProfileModal(editedCust.id);
                }

            // Refresh Quick Order customer dropdown & check if quick order is active
            var qoModal = document.getElementById('resellerQuickOrderDrawer');
            var targetId = formId ? Number(formId) : newCust.id;

            var custSelect = document.getElementById('qoCustomerSelect');
            if (custSelect) {
                custSelect.innerHTML = '<option value="">-- Choose Customer --</option>' + customers.map(function(c) {
                    return '<option value="' + (Number(c.id) || 0) + '" ' + (Number(c.id) === Number(targetId) ? 'selected' : '') + '>' + escapeWsHtml(c.name || 'Customer') + ' (' + escapeWsHtml(c.mobile || c.whatsapp || 'No phone') + ' - ' + escapeWsHtml(c.city || 'No city saved') + ')</option>';
                }).join('');
            }

            if (qoModal && qoModal.classList.contains('active')) {
                selectQoCustomer(targetId);
                showWsToast(' Customer "' + name + '" saved & selected for Quick Order!');
            } else {
                showWsToast(' Customer saved successfully!');
            }
            });
        };

        // 10. Quick Order Flow
        /* The reseller's landed cost for one piece, straight from the products
           table. 0 means no trade price is set for that product yet. */
        function qoProductCost(p) {
            if (!p) return 0;
            return Number(p.reseller_price) || Number(p.trade_price) || Number(p.price) || 0;
        }

        function qoProductMinimumQuantity(p) {
            if (!p) return 1;
            var configured = Number(p.moq) || Number((p.moq_lots || {}).single) || 1;
            return Number.isInteger(configured) && configured > 0 ? configured : 1;
        }

        function openResellerQuickOrderDrawer(prefillCustId, prefillProdId) {
            var modal = document.getElementById('resellerQuickOrderDrawer');
            var custSelect = document.getElementById('qoCustomerSelect');
            var prodSelect = document.getElementById('qoProductSelect');

            var customers = getResellerCustomers();
            if (custSelect) {
                custSelect.innerHTML = '<option value="">-- Choose Customer --</option>' + customers.map(function(c) {
                    var id = Number(c.id) || 0;
                    return '<option value="' + id + '" ' + (id === Number(prefillCustId) ? 'selected' : '') + '>' + escapeWsHtml(c.name || 'Customer') + ' (' + escapeWsHtml(c.mobile || c.whatsapp || 'No phone') + ' - ' + escapeWsHtml(c.city || 'No city saved') + ')</option>';
                }).join('');
            }

            var prods = window.allProducts || [];
            if (prodSelect) {
                // Every option used to carry data-cost="2199" data-mrp="3299" for any
                // product whose prices were not set, so the order form opened with an
                // invented cost and MRP and the profit line was fiction. Missing
                // prices now come through as 0 and the form leaves those fields blank.
                prodSelect.innerHTML = '<option value="">-- Choose Product --</option>' + prods.map(function(p) {
                    var oCost = qoProductCost(p);
                    var oMrp = Number(p.customer_price) || 0;
                    return '<option value="' + (Number(p.id) || 0) + '" data-cost="' + oCost + '" data-mrp="' + oMrp + '" ' +
                        (Number(p.id) === Number(prefillProdId) ? 'selected' : '') + '>' +
                        escapeWsHtml(p.name || 'Product') + (oCost > 0 ? ' (Reseller price: ₹' + oCost.toLocaleString('en-IN') + ')' : ' (Price on request)') +
                        '</option>';
                }).join('');
            }

            // Customer selection state
            if (prefillCustId) {
                selectQoCustomer(prefillCustId);
            } else {
                resetQoCustomerSelection();
            }

            // Product selection state
            if (prefillProdId) {
                selectQoProduct(prefillProdId);
            } else {
                resetQoProductSelection();
            }

            if (modal) modal.classList.add('active');
        };

        function closeResellerQuickOrderDrawer() {
            var modal = document.getElementById('resellerQuickOrderDrawer');
            if (modal) modal.classList.remove('active');
            var results = document.getElementById('qoCustomerSearchResults');
            if (results) results.style.display = 'none';
            var prodResults = document.getElementById('qoProductSearchResults');
            if (prodResults) prodResults.style.display = 'none';
        };

        function handleQoCustomerSearchInput(query) {
            var input = document.getElementById('qoCustomerSearchInput');
            var clearBtn = document.getElementById('qoCustomerSearchClearBtn');
            var resultsBox = document.getElementById('qoCustomerSearchResults');
            if (!resultsBox) return;

            var q = (query || '').trim().toLowerCase();
            if (clearBtn) clearBtn.style.display = q.length > 0 ? 'flex' : 'none';

            var customers = getResellerCustomers();
            var matches = customers.filter(function(c) {
                var name = String(c.name || '').toLowerCase();
                var phone = String(c.mobile || c.whatsapp || '').toLowerCase();
                var city = String(c.city || '').toLowerCase();
                return name.indexOf(q) !== -1 || phone.indexOf(q) !== -1 || city.indexOf(q) !== -1;
            });

            if (matches.length === 0) {
                resultsBox.innerHTML = `
                    <div style="padding:12px; text-align:center; color:var(--ws-text-muted); font-size:0.78rem;">
                        No customer found for "<strong>${escapeWsHtml(q)}</strong>"<br>
                        <button type="button" class="ws-btn ws-btn-primary ws-btn-xs" style="margin-top:6px; font-size:0.72rem; padding:4px 10px;" onclick="openAddCustomerModal()">+ Add New Customer</button>
                    </div>
                `;
            } else {
                resultsBox.innerHTML = matches.map(function(c) {
                    var initials = (c.name || 'C').split(' ').map(function(w){return w[0];}).slice(0,2).join('').toUpperCase();
                    var tagHtml = (c.tags && c.tags.length > 0) ? '<span class="ws-qo-item-tag">' + escapeWsHtml(c.tags[0]) + '</span>' : '';
                    return `
                        <div class="ws-qo-autocomplete-item" onclick="selectQoCustomer(${Number(c.id) || 0})">
                            <div class="ws-qo-item-left">
                                <div class="ws-qo-item-avatar">${escapeWsHtml(initials)}</div>
                                <div>
                                    <div class="ws-qo-item-name">${escapeWsHtml(c.name)}</div>
                                    <div class="ws-qo-item-sub">${escapeWsHtml(c.mobile || c.whatsapp || 'N/A')} &bull; ${escapeWsHtml(c.city || '')}</div>
                                </div>
                            </div>
                            <div>${tagHtml}</div>
                        </div>
                    `;
                }).join('');
            }
            resultsBox.style.display = 'block';
        }

        function handleQoCustomerSearchFocus() {
            var input = document.getElementById('qoCustomerSearchInput');
            handleQoCustomerSearchInput(input ? input.value : '');
        }

        function clearQoCustomerSearch() {
            var input = document.getElementById('qoCustomerSearchInput');
            var clearBtn = document.getElementById('qoCustomerSearchClearBtn');
            var resultsBox = document.getElementById('qoCustomerSearchResults');
            if (input) {
                input.value = '';
                input.focus();
            }
            if (clearBtn) clearBtn.style.display = 'none';
            if (resultsBox) resultsBox.style.display = 'none';
        }

        function selectQoCustomer(custId) {
            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
            if (!c) return;

            var select = document.getElementById('qoCustomerSelect');
            if (select) select.value = c.id;

            handleQoCustomerChange(c.id);

            // Populate selected card preview
            var searchRow = document.getElementById('qoCustSearchRow');
            var card = document.getElementById('qoSelectedCustCard');
            var avatar = document.getElementById('qoSelectedCustAvatar');
            var name = document.getElementById('qoSelectedCustName');
            var phone = document.getElementById('qoSelectedCustPhone');
            var city = document.getElementById('qoSelectedCustCity');
            var resultsBox = document.getElementById('qoCustomerSearchResults');

            if (resultsBox) resultsBox.style.display = 'none';

            if (avatar) avatar.textContent = (c.name || 'C').split(' ').map(function(w){return w[0];}).slice(0,2).join('').toUpperCase();
            if (name) name.textContent = c.name;
            if (phone) phone.textContent = (c.mobile || c.whatsapp || '');
            if (city) city.textContent = [c.city, c.state].filter(Boolean).join(', ') || 'No location saved';

            if (searchRow) searchRow.style.display = 'none';
            if (card) card.style.display = 'flex';
        }

        function resetQoCustomerSelection() {
            var select = document.getElementById('qoCustomerSelect');
            if (select) select.value = '';

            var searchRow = document.getElementById('qoCustSearchRow');
            var card = document.getElementById('qoSelectedCustCard');
            var input = document.getElementById('qoCustomerSearchInput');

            if (card) card.style.display = 'none';
            if (searchRow) searchRow.style.display = 'flex';
            if (input) {
                input.value = '';
            }
            clearQoCustomerSearch();
        }

        function handleQoCustomerChange(custId) {
            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
            var addr = document.getElementById('qoShippingAddress');
            if (c && addr) {
                addr.value = [c.address, c.city, c.state, c.pincode].filter(function(part) { return String(part || '').trim() !== ''; }).join(', ');
            }
        };

        // Product SKU & Name Search Handler Suite
        function handleQoProductSearchInput(query) {
            var input = document.getElementById('qoProductSearchInput');
            var clearBtn = document.getElementById('qoProductSearchClearBtn');
            var resultsBox = document.getElementById('qoProductSearchResults');
            if (!resultsBox) return;

            var q = (query || '').trim().toLowerCase();
            if (clearBtn) clearBtn.style.display = q.length > 0 ? 'flex' : 'none';

            var prods = window.allProducts || [];
            var matches = prods.filter(function(p) {
                var name = String(p.name || '').toLowerCase();
                /* Searching used to match against an invented "JHT-<id>" code
                   for any product with no SKU, so typing JHT-7 found a product
                   whose real stock code is something else entirely. */
                var sku = String(p.sku || '').toLowerCase();
                var cat = String(p.category || '').toLowerCase();
                var fabric = String(p.fabric || '').toLowerCase();
                return name.indexOf(q) !== -1 || sku.indexOf(q) !== -1 || cat.indexOf(q) !== -1 || fabric.indexOf(q) !== -1;
            });

            if (matches.length === 0) {
                resultsBox.innerHTML = `
                    <div style="padding:12px; text-align:center; color:var(--ws-text-muted); font-size:0.78rem;">
                        No product found matching "<strong>${escapeWsHtml(q)}</strong>"
                    </div>
                `;
            } else {
                resultsBox.innerHTML = matches.map(function(p) {
                    // Was: cost fell back to Rs 2,199, the MRP was invented as
                    // cost x 1.5, the thumbnail fell back to product1.png (another
                    // product's saree), the SKU to "JHT-<id>" and the category to
                    // "Silk Saree". Nothing here is guessed any more.
                    var cost = qoProductCost(p);
                    var mrp = Number(p.customer_price) || 0;
                    var img = p.image || '/assets/images/no-image.svg';
                    var sku = p.sku || '';
                    var cat = p.category || '';
                    var safeName = escapeWsHtml(p.name || 'Product');
                    var safeSku = escapeWsHtml(sku);
                    var safeCategory = escapeWsHtml(cat);
                    var safeImage = escapeWsHtml(img);
                    return `
                        <div class="ws-qo-prod-item" onclick="selectQoProduct(${Number(p.id) || 0})">
                            <div class="ws-qo-prod-item-left">
                                <img src="${safeImage}" alt="${safeName}" class="ws-qo-prod-item-thumb">
                                <div>
                                    <div class="ws-qo-prod-item-title">${safeName}</div>
                                    <div class="ws-qo-prod-item-sub">${sku ? `<span class="ws-qo-prod-item-sku">SKU: ${safeSku}</span>` : ''}${cat ? ` &bull; ${safeCategory}` : ''}</div>
                                </div>
                            </div>
                            <div class="ws-qo-prod-item-price">
                                <div>${cost > 0 ? '₹' + cost.toLocaleString('en-IN') : 'On request'}</div>
                                ${mrp > 0 ? `<div style="font-size:0.62rem; color:var(--ws-text-muted); font-weight:600;">Suggested customer price: ₹${mrp.toLocaleString('en-IN')}</div>` : ''}
                            </div>
                        </div>
                    `;
                }).join('');
            }
            resultsBox.style.display = 'block';
        }

        function handleQoProductSearchFocus() {
            var input = document.getElementById('qoProductSearchInput');
            handleQoProductSearchInput(input ? input.value : '');
        }

        function clearQoProductSearch() {
            var input = document.getElementById('qoProductSearchInput');
            var clearBtn = document.getElementById('qoProductSearchClearBtn');
            var resultsBox = document.getElementById('qoProductSearchResults');
            if (input) {
                input.value = '';
                input.focus();
            }
            if (clearBtn) clearBtn.style.display = 'none';
            if (resultsBox) resultsBox.style.display = 'none';
        }

        function selectQoProduct(prodId) {
            var prods = window.allProducts || [];
            var p = prods.find(function(x) { return Number(x.id) === Number(prodId); });
            if (!p) return;

            var select = document.getElementById('qoProductSelect');
            if (select) select.value = p.id;

            handleQoProductChange(p.id);

            // Populate selected product preview card
            var searchRow = document.getElementById('qoProdSearchRow');
            var card = document.getElementById('qoSelectedProductCard');
            var img = document.getElementById('qoSelectedProdImg');
            var name = document.getElementById('qoSelectedProdName');
            var sku = document.getElementById('qoSelectedProdSku');
            var costEl = document.getElementById('qoSelectedProdCost');
            var mrpEl = document.getElementById('qoSelectedProdMrp');
            var resultsBox = document.getElementById('qoProductSearchResults');

            if (resultsBox) resultsBox.style.display = 'none';

            var cost = qoProductCost(p);
            var mrp = Number(p.customer_price) || 0;
            var skuText = p.sku || '';

            // Same invented values as the search list (Rs 2,199 cost, cost x 1.5
            // MRP, product1.png, "JHT-<id>") used to land in the selected-product
            // card, which is the summary the reseller reads before submitting.
            if (img) img.src = p.image || '/assets/images/no-image.svg';
            if (name) name.textContent = p.name || 'Product';
            if (sku) sku.textContent = skuText ? 'SKU: ' + skuText : '';
            if (costEl) costEl.textContent = cost > 0 ? '₹' + cost.toLocaleString('en-IN') : 'on request';
            if (mrpEl) mrpEl.textContent = mrp > 0 ? '₹' + mrp.toLocaleString('en-IN') : 'not set';

            if (searchRow) searchRow.style.display = 'none';
            if (card) card.style.display = 'flex';
        }

        function resetQoProductSelection() {
            var select = document.getElementById('qoProductSelect');
            if (select) select.value = '';

            var searchRow = document.getElementById('qoProdSearchRow');
            var card = document.getElementById('qoSelectedProductCard');
            var input = document.getElementById('qoProductSearchInput');

            var costEl = document.getElementById('qoCostPrice');
            var sellEl = document.getElementById('qoSellingPrice');
            var qtyEl = document.getElementById('qoQuantity');
            if (qtyEl) {
                qtyEl.min = '1';
                qtyEl.value = '1';
            }
            var qtyHint = document.getElementById('qoQtyHint');
            if (qtyHint) qtyHint.textContent = 'Qty';
            if (costEl) costEl.value = '';
            if (sellEl) sellEl.value = '';
            calculateQoProfit();

            if (card) card.style.display = 'none';
            if (searchRow) searchRow.style.display = 'flex';
            if (input) {
                input.value = '';
            }
            clearQoProductSearch();
        }

        function handleQoProductChange(prodId) {
            // The cost/MRP came from the selected <option>'s data attributes and fell
            // back to 2199 / 3299, so an unpriced product still filled the form with
            // a cost and a selling price the firm never quoted. Both now come from
            // the product row and stay blank when the price is not set.
            var prods = window.allProducts || [];
            var p = prods.find(function(x) { return Number(x.id) === Number(prodId); });
            var cost = qoProductCost(p);
            var mrp = p ? (Number(p.customer_price) || 0) : 0;

            if (!p) {
                var select = document.getElementById('qoProductSelect');
                var opt = (select && select.selectedIndex >= 0) ? select.options[select.selectedIndex] : null;
                cost = opt ? Number(opt.getAttribute('data-cost')) || 0 : 0;
                mrp = opt ? Number(opt.getAttribute('data-mrp')) || 0 : 0;
            }

            var costEl = document.getElementById('qoCostPrice');
            var sellEl = document.getElementById('qoSellingPrice');
            var qtyEl = document.getElementById('qoQuantity');
            var minimumQty = qoProductMinimumQuantity(p);
            var qtyHint = document.getElementById('qoQtyHint');
            if (qtyEl) {
                qtyEl.min = String(minimumQty);
                if (Number(qtyEl.value) < minimumQty) qtyEl.value = String(minimumQty);
            }
            if (qtyHint) qtyHint.textContent = minimumQty > 1 ? 'Qty (minimum ' + minimumQty + ')' : 'Qty';
            if (costEl) costEl.value = cost > 0 ? cost : '';
            if (sellEl) sellEl.value = mrp > 0 ? mrp : '';
            calculateQoProfit();
        };

        function calculateQoProfit() {
            var qty = Number(document.getElementById('qoQuantity').value);
            var productId = Number((document.getElementById('qoProductSelect') || {}).value || 0);
            var selectedProduct = (window.allProducts || []).find(function(p) { return Number(p.id) === productId; }) || null;
            var cost = Number(document.getElementById('qoCostPrice').value) || 0;
            var sell = Number(document.getElementById('qoSellingPrice').value) || 0;

            var validQty = Number.isInteger(qty) && qty >= qoProductMinimumQuantity(selectedProduct);
            var totalOrder = validQty ? qty * sell : 0;
            var totalProfit = validQty && cost > 0 && sell > 0 ? qty * (sell - cost) : null;

            var elProfit = document.getElementById('qoProfitCalculated');
            var elTotal = document.getElementById('qoTotalOrderVal');

            if (elProfit) elProfit.textContent = totalProfit === null ? '—' : '₹' + totalProfit.toLocaleString('en-IN');
            if (elTotal) elTotal.textContent = validQty && sell > 0 ? '₹' + totalOrder.toLocaleString('en-IN') : '—';
        };

        function downloadResellerOrderEstimate(customer, product, qty, address, resellerPrice, customerPrice) {
            var csvCell = function(value) { return '"' + String(value == null ? '' : value).replace(/"/g, '""') + '"'; };
            var totalUnitPrice = customerPrice > 0 ? customerPrice : resellerPrice;
            var total = qty * totalUnitPrice;
            var spread = resellerPrice > 0 && customerPrice > 0 ? (customerPrice - resellerPrice) * qty : '';
            var rows = [
                ['Estimate type', 'Reseller order estimate'],
                ['Prepared on', new Date().toLocaleString('en-IN')],
                ['Customer', customer.name || ''],
                ['Customer phone', customer.mobile || customer.whatsapp || ''],
                ['Product', product.name || ''],
                ['SKU', product.sku || ''],
                ['Quantity', qty],
                ['Reseller unit price (INR)', resellerPrice > 0 ? resellerPrice.toFixed(2) : ''],
                ['Suggested customer unit price (INR)', customerPrice > 0 ? customerPrice.toFixed(2) : ''],
                ['Estimated total (INR)', total > 0 ? total.toFixed(2) : ''],
                ['Estimated gross spread (INR)', spread === '' ? '' : spread.toFixed(2)],
                ['Delivery address', address],
                ['Order status', 'Estimate only; no order submitted'],
                ['Note', 'Estimate excludes any charges, taxes, discounts, and costs not shown above. Confirm final pricing and availability before ordering.']
            ];
            var csv = '\uFEFF' + rows.map(function(row) { return row.map(csvCell).join(','); }).join('\r\n');
            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
            var url = URL.createObjectURL(blob);
            var link = document.createElement('a');
            var safeCustomer = String(customer.name || 'customer').replace(/[^a-z0-9_-]+/gi, '_').replace(/^_+|_+$/g, '') || 'customer';
            link.href = url;
            link.download = 'DT_Brands_Order_Estimate_' + safeCustomer + '_' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(function() { URL.revokeObjectURL(url); }, 1000);
        }

        function handleQuickOrderSubmit() {
            var custId = Number(document.getElementById('qoCustomerSelect').value);
            var prodId = Number(document.getElementById('qoProductSelect').value);
            var qty = Number(document.getElementById('qoQuantity').value);
            var sell = Number(document.getElementById('qoSellingPrice').value) || 0;
            var cost = Number(document.getElementById('qoCostPrice').value) || 0;
            var shippingAddress = document.getElementById('qoShippingAddress').value.trim();
            var total = qty * sell;

            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === custId; });
            var product = (window.allProducts || []).find(function(x) { return Number(x.id) === prodId; });
            if (!c || !product || !Number.isInteger(qty) || qty < qoProductMinimumQuantity(product) || !Number.isFinite(sell) || sell <= 0 || !shippingAddress) {
                showWsToast('Choose a customer, a product, a valid customer price, quantity, and delivery address to prepare an estimate.', 'error');
                return;
            }
            downloadResellerOrderEstimate(c, product, qty, shippingAddress, cost, sell);
            closeResellerQuickOrderDrawer();
            showWsToast('Estimate CSV downloaded for ' + (product.name || 'product') + ' (₹' + total.toLocaleString('en-IN') + '). No order was submitted.');
        };

        // 11. Repeat Order Modal Flow
        function openRepeatOrderModal(custId, origOrderId) {
            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
            if (!c) return;

            var modal = document.getElementById('resellerRepeatOrderModal');
            var custIdEl = document.getElementById('repeatCustId');
            var origIdEl = document.getElementById('repeatOrigOrderId');
            var detailsBox = document.getElementById('repeatOrderDetailsBox');
            var productSelect = document.getElementById('repeatOrderProduct');
            var addr = document.getElementById('repeatOrderAddress');
            var qty = document.getElementById('repeatOrderQty');

            if (custIdEl) custIdEl.value = c.id;
            if (origIdEl) origIdEl.value = origOrderId || 'PREV';
            if (addr) addr.value = [c.address, c.city, c.state, c.pincode].filter(function(part) { return String(part || '').trim() !== ''; }).join(', ');
            if (qty) qty.value = 1;

            if (detailsBox) detailsBox.textContent = 'Customer: ' + c.name + ' (' + (c.mobile || 'No phone saved') + '). Select a product from the current reseller catalogue; previous purchases are not linked here.';
            if (productSelect) {
                productSelect.replaceChildren(new Option('-- Choose a product --', ''));
                (window.allProducts || []).forEach(function(product) {
                    var option = new Option(product.name || 'Product', String(product.id));
                    productSelect.add(option);
                });
            }

            recalcRepeatOrderTotal();
            if (modal) modal.classList.add('active');
        };

        function closeRepeatOrderModal() {
            var modal = document.getElementById('resellerRepeatOrderModal');
            if (modal) modal.classList.remove('active');
        };

        function recalcRepeatOrderTotal() {
            var qty = Number(document.getElementById('repeatOrderQty').value);
            var productId = Number((document.getElementById('repeatOrderProduct') || {}).value || 0);
            var product = (window.allProducts || []).find(function(p) { return Number(p.id) === productId; }) || null;
            var unitPrice = qoProductCost(product);
            var minimumQty = qoProductMinimumQuantity(product);
            var qtyInput = document.getElementById('repeatOrderQty');
            var qtyHint = document.getElementById('repeatOrderQtyHint');
            if (qtyInput && product) {
                qtyInput.min = String(minimumQty);
                if (Number(qtyInput.value) < minimumQty) qtyInput.value = String(minimumQty);
                qty = Number(qtyInput.value);
                if (qtyHint) qtyHint.textContent = 'Adjust Repeat Quantity (minimum ' + minimumQty + ')';
            } else if (qtyInput) {
                qtyInput.min = '1';
                if (qtyHint) qtyHint.textContent = 'Adjust Repeat Quantity';
            }
            var total = Number.isInteger(qty) && qty >= minimumQty && unitPrice > 0 ? qty * unitPrice : 0;
            var el = document.getElementById('repeatOrderEstimatedTotal');
            if (el) el.textContent = total > 0 ? ('₹' + total.toLocaleString('en-IN')) : 'Select product / price on request';
        };

        function handleRepeatOrderConfirm() {
            var custId = Number(document.getElementById('repeatCustId').value);
            var qty = Number(document.getElementById('repeatOrderQty').value);
            var address = document.getElementById('repeatOrderAddress').value.trim();
            var productId = Number(document.getElementById('repeatOrderProduct').value || 0);
            var baseProd = (window.allProducts || []).find(function(p) { return Number(p.id) === productId; }) || null;
            var unitPrice = qoProductCost(baseProd);
            var total = qty * unitPrice;

            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === custId; });
            if (!c || !baseProd || !Number.isInteger(qty) || qty < qoProductMinimumQuantity(baseProd) || unitPrice <= 0 || !address) {
                showWsToast('Choose a customer, product, quantity, and delivery address to prepare an estimate.', 'error');
                return;
            }
            downloadResellerOrderEstimate(c, baseProd, qty, address, unitPrice, 0);
            closeRepeatOrderModal();
            showWsToast('Estimate CSV downloaded for ' + c.name + ' — ' + baseProd.name + ' (' + qty + ' pcs, ₹' + total.toLocaleString('en-IN') + '). No order was submitted or dispatched.');
        };

        // 12. Notes Engine
        function openAddNoteModal(custId) {
            var modal = document.getElementById('resellerAddNoteModal');
            var formCustId = document.getElementById('noteFormCustomerId');
            var formText = document.getElementById('noteFormText');
            if (formCustId) formCustId.value = custId;
            if (formText) formText.value = '';
            if (modal) modal.classList.add('active');
        };

        function closeAddNoteModal() {
            var modal = document.getElementById('resellerAddNoteModal');
            if (modal) modal.classList.remove('active');
        };

        function handleSaveNoteSubmit() {
            var custId = Number(document.getElementById('noteFormCustomerId').value);
            var text = document.getElementById('noteFormText').value.trim();
            if (!text || text.length > 5000) {
                showWsToast('Enter a note of up to 5,000 characters.', 'error');
                return;
            }

            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === custId; });
            if (c) {
                if (!c.notes) c.notes = [];
                c.notes.unshift({
                    id: Date.now(),
                    text: text,
                    date: new Date().toLocaleString(),
                    creator: (window.b2bUser && window.b2bUser.name) ? window.b2bUser.name : 'Reseller Partner'
                });
                saveResellerCustomers(customers, c).then(function(saved) {
                    if (!saved) return;
                    if (currentActiveProfileCustomer && Number(currentActiveProfileCustomer.id) === custId) {
                        renderProfileNotesTab(c);
                        refreshProfileCrmCounts(c);
                    }
                    closeAddNoteModal();
                    showWsToast('Note saved successfully!');
                });
                return;
            }

            closeAddNoteModal();
            showWsToast('Customer was not found.', 'error');
        };

        // 13. Schedule Follow-up Modal & Actions
        function openScheduleFollowupModal(prefillCustId) {
            var modal = document.getElementById('resellerScheduleFollowupModal');
            var custSelect = document.getElementById('followupFormCustomer');
            var dateEl = document.getElementById('followupFormDate');
            var timeEl = document.getElementById('followupFormTime');
            var noteEl = document.getElementById('followupFormNote');
            var statusEl = document.getElementById('followupFormStatus');

            var customers = getResellerCustomers();
            if (custSelect) {
                custSelect.innerHTML = '<option value="">-- Choose Buyer Profile --</option>' + customers.map(function(c) {
                    return '<option value="' + (Number(c.id) || 0) + '" ' + (Number(c.id) === Number(prefillCustId) ? 'selected' : '') + '>' + escapeWsHtml(c.name || 'Customer') + ' (' + escapeWsHtml(c.mobile || c.whatsapp || 'No phone') + ' • ' + escapeWsHtml(c.city || 'No city saved') + ')</option>';
                }).join('');
            }

            if (dateEl) {
                var tomorrow = new Date();
                tomorrow.setDate(tomorrow.getDate() + 1);
                dateEl.value = resellerLocalDateInputValue(tomorrow);
            }
            if (timeEl) timeEl.value = '11:00';
            if (noteEl) {
                noteEl.value = '';
                if (typeof handleSmartInputChange === 'function') handleSmartInputChange(noteEl);
            }
            if (statusEl) statusEl.value = 'Pending';

            if (modal) modal.classList.add('active');
        };

        function closeScheduleFollowupModal() {
            var modal = document.getElementById('resellerScheduleFollowupModal');
            if (modal) modal.classList.remove('active');
        };

        function setFollowupDatePreset(presetKey) {
            var dateEl = document.getElementById('followupFormDate');
            if (!dateEl) return;
            var target = new Date();
            if (presetKey === 'today') {
                // today
            } else if (presetKey === 'tomorrow') {
                target.setDate(target.getDate() + 1);
            } else if (presetKey === '3days') {
                target.setDate(target.getDate() + 3);
            } else if (presetKey === 'nextweek') {
                target.setDate(target.getDate() + 7);
            }
            dateEl.value = resellerLocalDateInputValue(target);
            showWsToast('Set follow-up date: ' + target.toLocaleDateString('en-IN', { day:'numeric', month:'short' }));
        };

        function insertFollowupTaskPrompt(promptText) {
            var noteEl = document.getElementById('followupFormNote');
            if (!noteEl) return;
            noteEl.value = promptText;
            if (typeof handleSmartInputChange === 'function') handleSmartInputChange(noteEl);
            noteEl.focus();
        };

        function handleSaveFollowupSubmit() {
            var custId = Number(document.getElementById('followupFormCustomer').value);
            var date = document.getElementById('followupFormDate').value;
            var time = document.getElementById('followupFormTime').value || '11:00';
            var note = document.getElementById('followupFormNote').value.trim();
            var status = document.getElementById('followupFormStatus').value || 'Pending';

            if (!custId) {
                showWsToast('Please select a customer.', 'error');
                return;
            }
            if (!date) {
                showWsToast('Please choose a follow-up date.', 'error');
                return;
            }
            if (!note) {
                showWsToast('Please describe the follow-up task note.', 'error');
                return;
            }
            if (note.length > 5000 || !/^\d{4}-\d{2}-\d{2}$/.test(date) || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(time) || !['Pending', 'Completed', 'Rescheduled', 'Cancelled'].includes(status)) {
                showWsToast('Enter a valid follow-up date, time, status, and note (up to 5,000 characters).', 'error');
                return;
            }

            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === custId; });
            if (c) {
                if (!c.followups) c.followups = [];
                c.followups.unshift({
                    id: Date.now(),
                    date: date,
                    time: time,
                    note: note,
                    status: status
                });
                saveResellerCustomers(customers, c).then(function(saved) {
                    if (!saved) return;
                    closeScheduleFollowupModal();
                    renderFollowupsTable();
                    refreshProfileCrmCounts(c);
                    showWsToast('Follow-up task scheduled for ' + c.name + '!');
                });
                return;
            }

            showWsToast('Customer was not found.', 'error');
        };

        function markFollowupCompleted(custId, fId) {
            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
            if (c && c.followups) {
                var f = c.followups.find(function(x) { return Number(x.id) === Number(fId); });
                if (f) f.status = 'Completed';
                saveResellerCustomers(customers, c).then(function(saved) {
                    if (!saved) return;
                    renderFollowupsTable();
                    if (currentActiveProfileCustomer && Number(currentActiveProfileCustomer.id) === Number(custId)) {
                        renderProfileFollowupsTab(c);
                        refreshProfileCrmCounts(c);
                    }
                    showWsToast('Follow-up marked as completed!');
                });
            }
        };

        function deleteFollowupTask(custId, fId) {
            var doDelete = function() {
                var customers = getResellerCustomers();
                var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
                if (c && c.followups) {
                    c.followups = c.followups.filter(function(x) { return Number(x.id) !== Number(fId); });
                    saveResellerCustomers(customers, c).then(function(saved) {
                        if (!saved) return;
                        renderFollowupsTable();
                        if (currentActiveProfileCustomer && Number(currentActiveProfileCustomer.id) === Number(custId)) {
                            renderProfileFollowupsTab(c);
                            refreshProfileCrmCounts(c);
                        }
                        showWsToast('Follow-up reminder removed.');
                    });
                }
            };
            if (typeof window.dtShowConfirmModal === 'function') {
                window.dtShowConfirmModal('Are you sure you want to remove this follow-up reminder?', doDelete, { title: 'Remove Reminder', okText: 'Remove' });
            } else {
                showWsToast('Secure confirmation is unavailable. The reminder was not removed.', 'error');
            }
        };

        function sendCustomerWhatsAppFollowup(custId, customTaskNote) {
            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
            if (!c) return;

            var phone = crmPhoneDigits(c.whatsapp || c.mobile);
            if (!phone) {
                showWsToast('WhatsApp number not found for ' + c.name, 'error');
                return;
            }

            try { customTaskNote = decodeURIComponent(String(customTaskNote || '')); } catch (decodeError) {}
            var text = 'Namaste ' + c.name + '!\n\nHope you are doing well.';
            if (customTaskNote) {
                text += '\nRegarding our scheduled follow-up: ' + customTaskNote;
            } else {
                text += '\nFollowing up to share our latest festive Paithani & pure silk saree arrivals for your boutique!';
            }
            text += '\n\nFeel free to explore and let me know if you would like me to book your order today!\n— ' + ((window.b2bProfile && window.b2bProfile.name) ? window.b2bProfile.name : 'Your Trusted Partner') + ' (DT Brand\'s Reseller)';

            var normalizedPhone = normalizeResellerWhatsAppPhone(phone);
            var url = 'https://wa.me/' + normalizedPhone + '?text=' + encodeURIComponent(text);
            window.open(url, '_blank');
        };

        // 14. Render Dashboard CRM Widgets
        function renderDashboardCrmWidgets() {
            var customers = getResellerCustomers();

            // 1. Follow-ups widget
            var fContainer = document.getElementById('dashFollowupsList');
            if (fContainer) {
                var allFollowups = [];
                customers.forEach(function(c) {
                    (c.followups || []).forEach(function(f) {
                        if (!['Completed', 'Cancelled'].includes(f.status)) {
                            allFollowups.push({ customer: c, task: f });
                        }
                    });
                });

                if (allFollowups.length === 0) {
                    fContainer.innerHTML = '<div style="text-align:center; color:var(--ws-text-muted); font-size:0.75rem; padding:15px;">No pending follow-ups today.</div>';
                } else {
                    fContainer.innerHTML = allFollowups.map(function(item) {
                        return `
                            <div style="background:#FAF8F4; border:1px solid var(--ws-border); border-radius:8px; padding:8px 10px; display:flex; justify-content:space-between; align-items:center;">
                                <div>
                                    <div style="font-weight:800; font-size:0.78rem;">${escapeWsHtml(item.customer.name || 'Customer')}</div>
                                    <div style="font-size:0.68rem; color:var(--ws-text-muted);">${escapeWsHtml(item.task.note || '')} &bull; <strong>${escapeWsHtml(item.task.date || '')}</strong></div>
                                </div>
                                <button class="ws-btn ws-btn-sm" onclick="sendCustomerWhatsAppMessage(${Number(item.customer.id) || 0})" style="background:#15803D; color:#FFF; padding:2px 8px; font-size:0.68rem; display:inline-flex; align-items:center; gap:4px;">
                                    <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                                    <span>Chat</span>
                                </button>
                            </div>
                        `;
                    }).join('');
                }
            }

            // 2. Top Customers Leaderboard widget
            renderTopCustomersList('month');

            // 3. Reorder Opportunities widget
            var rContainer = document.getElementById('dashReorderAlertsList');
            if (rContainer) {
                rContainer.innerHTML = '<div style="padding:12px; color:var(--ws-text-muted);">Reorder alerts need linked customer orders and last-order dates. No CRM-linked order history is available yet.</div>';
            }
        };

        function renderTopCustomersList(period) {
            var container = document.getElementById('dashTopCustomersList');
            if (!container) return;
            var customers = getResellerCustomers();
            var ranked = customers.length > 0 && customers.every(function(c) { return Object.prototype.hasOwnProperty.call(c, 'totalPurchase'); });
            if (!ranked) {
                container.innerHTML = '<div style="padding:12px; color:var(--ws-text-muted);">Customer spend rankings will appear when end-customer orders are connected to CRM contacts.</div>';
                return;
            }
            var sorted = customers.slice().sort(function(a, b) { return Number(b.totalPurchase || 0) - Number(a.totalPurchase || 0); });
            container.innerHTML = sorted.slice(0, 4).map(function(c, idx) {
                return '<div style="padding:8px 10px; border-bottom:1px solid var(--ws-border);">' + (idx + 1) + '. ' + c.name + ' — ₹' + Number(c.totalPurchase || 0).toLocaleString('en-IN') + '</div>';
            }).join('');
        };

        function switchTopCustomersPeriod(period, btn) {
            var pills = btn.parentElement.querySelectorAll('.ws-filter-pill');
            pills.forEach(function(p) { p.classList.remove('active'); });
            btn.classList.add('active');
            renderTopCustomersList(period);
        };

        // 15. Global Live Search (Desktop + Mobile Overlay)
        function openMobileSearchOverlay() {
            var header = document.getElementById('wsMainHeader');
            if (header) header.classList.add('mobile-search-active');
            var mobileInp = document.getElementById('wsMobileSearchInput');
            if (mobileInp) {
                setTimeout(function() {
                    mobileInp.focus();
                }, 100);
            }
        };

        function closeMobileSearchOverlay() {
            var header = document.getElementById('wsMainHeader');
            if (header) header.classList.remove('mobile-search-active');
            var mobileInp = document.getElementById('wsMobileSearchInput');
            if (mobileInp) mobileInp.value = '';
            var desktopInp = document.getElementById('wsGlobalSearchInput');
            if (desktopInp) desktopInp.value = '';
            var clearBtn = document.getElementById('wsMobileSearchClearBtn');
            if (clearBtn) clearBtn.style.display = 'none';
            var resultsBox = document.getElementById('wsGlobalSearchResults');
            if (resultsBox) {
                resultsBox.style.display = 'none';
                resultsBox.innerHTML = '';
            }
        };

        function handleMobileSearchInput(val) {
            var clearBtn = document.getElementById('wsMobileSearchClearBtn');
            if (clearBtn) {
                clearBtn.style.display = (val && val.trim()) ? 'flex' : 'none';
            }
        };

        function clearMobileGlobalSearch() {
            var mobileInp = document.getElementById('wsMobileSearchInput');
            if (mobileInp) {
                mobileInp.value = '';
                mobileInp.focus();
            }
            handleMobileSearchInput('');
            handleGlobalSearch('');
        };

        function clearGlobalSearch() {
            var inp = document.getElementById('wsGlobalSearchInput');
            if (inp) {
                inp.value = '';
                inp.focus();
            }
            var clearBtn = document.getElementById('wsGlobalSearchClear');
            if (clearBtn) clearBtn.style.display = 'none';
            handleGlobalSearch('');
        };

        function handleGlobalSearch(query) {
            var q = (query || '').trim().toLowerCase();
            var resultsBox = document.getElementById('wsGlobalSearchResults');
            var desktopClearBtn = document.getElementById('wsGlobalSearchClear');
            if (desktopClearBtn) desktopClearBtn.style.display = q ? 'block' : 'none';

            if (!resultsBox) return;

            if (!q) {
                resultsBox.style.display = 'none';
                resultsBox.innerHTML = '';
                return;
            }

            var customers = getResellerCustomers().filter(function(c) {
                return (c.name || '').toLowerCase().indexOf(q) !== -1 || (c.mobile || '').indexOf(q) !== -1 || (c.city || '').toLowerCase().indexOf(q) !== -1;
            });

            var orders = (window.allOrders || []).filter(function(o) {
                return String(o.orderId || o.id || '').toLowerCase().indexOf(q) !== -1 || String(o.productName || '').toLowerCase().indexOf(q) !== -1;
            });

            var prods = (window.allProducts || []).filter(function(p) {
                return String(p.name || '').toLowerCase().indexOf(q) !== -1 || String(p.category || '').toLowerCase().indexOf(q) !== -1;
            });

            var html = '';

            if (customers.length > 0) {
                html += '<div class="ws-search-group-title">Customers (' + customers.length + ')</div>';
                customers.slice(0, 4).forEach(function(c) {
                    html += `
                        <div class="ws-search-item" onclick="openCustomerProfileModal(${Number(c.id) || 0}); closeMobileSearchOverlay(); if(document.getElementById('wsGlobalSearchResults')) document.getElementById('wsGlobalSearchResults').style.display='none';">
                            <div>
                                <div class="ws-search-item-title">${escapeWsHtml(c.name)}</div>
                                <div class="ws-search-item-sub">${escapeWsHtml(c.mobile)} &bull; ${escapeWsHtml(c.city || '')}</div>
                            </div>
                            <span class="crm-tag crm-tag-vip" style="display:inline-flex; align-items:center; gap:3px;">Profile <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                        </div>
                    `;
                });
            }

            if (orders.length > 0) {
                html += '<div class="ws-search-group-title">Consignments & Orders (' + orders.length + ')</div>';
                orders.slice(0, 4).forEach(function(o) {
                    var oId = String(o.orderId || o.id || '');
                    html += `
                        <div class="ws-search-item ws-search-order-item" data-order-id="${escapeWsHtml(oId)}">
                            <div>
                                <div class="ws-search-item-title">${escapeWsHtml(oId)} - ${escapeWsHtml(o.productName)}</div>
                                <div class="ws-search-item-sub">Status: <strong>${escapeWsHtml(o.status)}</strong> &bull; Consignment Total: ₹${Number(o.total || o.total_amount || 0).toLocaleString('en-IN')}</div>
                            </div>
                            <span style="font-size:0.70rem; font-weight:800; color:var(--ws-gold-primary); display:inline-flex; align-items:center; gap:3px;">Track <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                        </div>
                    `;
                });
            }

            if (prods.length > 0) {
                html += '<div class="ws-search-group-title">Catalog Lots (' + prods.length + ')</div>';
                prods.slice(0, 4).forEach(function(p) {
                    html += `
                        <div class="ws-search-item" onclick="openResellerQuickOrderDrawer(undefined, ${Number(p.id) || 0}); closeMobileSearchOverlay(); if(document.getElementById('wsGlobalSearchResults')) document.getElementById('wsGlobalSearchResults').style.display='none';">
                            <div>
                                <div class="ws-search-item-title">${escapeWsHtml(p.name)}</div>
                                <div class="ws-search-item-sub">${qoProductCost(p) > 0 ? '₹' + qoProductCost(p).toLocaleString('en-IN') : 'Price on request'} &bull; ${escapeWsHtml(p.category || '')} &bull; MOQ: ${Number(p.moq) > 0 ? Number(p.moq) : 'Not set'} Pcs</div>
                            </div>
                            <span style="font-size:0.70rem; font-weight:800; color:#047857; display:inline-flex; align-items:center; gap:3px;">Quick Order <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                        </div>
                    `;
                });
            }

            if (!html) {
                html = '<div style="padding:14px; font-size:0.78rem; color:var(--ws-text-muted); text-align:center;">No matching customers, orders, or products found for "<strong>' + escapeWsHtml(q) + '</strong>".</div>';
            }

            resultsBox.innerHTML = html;
            resultsBox.querySelectorAll('.ws-search-order-item').forEach(function(item) {
                item.addEventListener('click', function() {
                    openWsOrderModal(item.getAttribute('data-order-id') || '');
                    closeMobileSearchOverlay();
                    resultsBox.style.display = 'none';
                });
            });
            resultsBox.style.display = 'block';
        };

        // 16. WhatsApp Actions Generator
        function sendCustomerWhatsAppMessage(custId) {
            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
            if (!c) return;

            var phone = normalizeResellerWhatsAppPhone(c.whatsapp || c.mobile);
            if (!phone) {
                showWsToast('A valid Indian mobile number is required before opening WhatsApp.', 'error');
                return;
            }
            var senderName = (window.b2bUser && window.b2bUser.name) || 'Reseller Partner';
            var text = `Namaste ${c.name} ji,

I am contacting you from DT Brand's / Arniya.

Would you like me to share products from the current catalogue?

Warm regards,
${senderName} (Reseller Partner)`;
            var url = 'https://api.whatsapp.com/send?phone=' + phone + '&text=' + encodeURIComponent(text);
            window.open(url, '_blank');
        };

        // 17. CSV / Excel Exports
        function exportCustomersCSV() {
            var customers = getResellerCustomers();
            var csv = 'ID,Name,Mobile,WhatsApp,Email,Address,City,State,Pincode,Tags,TotalOrders,TotalPurchase,TotalProfit,LastOrder\r\n';
            customers.forEach(function(c) {
                csv += [c.id, c.name, c.mobile, c.whatsapp, c.email, c.address, c.city, c.state, c.pincode,
                    (c.tags || []).join(';'), c.totalOrders, c.totalPurchase, c.totalProfit, c.lastOrder]
                    .map(resellerCsvCell).join(',') + '\r\n';
            });

            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'Reseller_Customers_' + new Date().toISOString().split('T')[0] + '.csv';
            a.click();
            showWsToast('Customer CSV exported. Untracked order and profit fields are left blank.');
        };

        function exportProfitLedgerCSV() {
            if (!activeOrdersList || activeOrdersList.length === 0) {
                showWsToast('No reseller orders are available to export.');
                return;
            }
            var csv = 'OrderID,Customer,Quantity,SellingPrice,BaseCost,NetProfit,MarginPct,Status,Date\r\n';
            activeOrdersList.forEach(function(o) {
                var id = (o.order_number || o.id);
                var cust = (o.customer_name || 'Customer');
                var qty = (o.qty != null ? o.qty : '');
                var sell = Number(o.total_amount || o.total || 0);
                var status = (o.status || 'Not recorded');
                var date = (o.date || o.created_at || '').split(' ')[0];
                csv += [id, cust, qty, sell, '', '', '', status, date].map(resellerCsvCell).join(',') + '\r\n';
            });

            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'Reseller_Profit_Ledger_' + new Date().toISOString().split('T')[0] + '.csv';
            a.click();
            showWsToast('Order CSV exported. Cost and profit fields are blank because end-customer sales are not linked.');
        };

        // 18. Notifications Modal
        function openResellerNotificationsModal() {
            var modal = document.getElementById('resellerNotificationsModal');
            var list = document.getElementById('resellerNotificationsList');
            if (list) {
                if (activeOrdersList && activeOrdersList.length > 0) {
                    list.innerHTML = activeOrdersList.slice(0, 5).map(function(o) {
                        return `
                            <div style="background:#FAF8F4; border:1px solid var(--ws-border); border-radius:8px; padding:10px; margin-bottom:8px;">
                            <div style="font-weight:800; font-size:0.78rem; color:var(--ws-text-main);">Order #${escapeWsHtml(o.order_number || o.id)}: ${escapeWsHtml(o.status || 'Processing')}</div>
                            <div style="font-size:0.70rem; color:var(--ws-text-muted);">${escapeWsHtml(o.date || o.created_at || '')} &bull; Total: ₹${Number(o.total_amount || o.total || 0).toLocaleString('en-IN')}</div>
                            </div>
                        `;
                    }).join('');
                } else {
                    list.innerHTML = '<div style="text-align:center; padding:20px; color:var(--ws-text-muted); font-size:0.80rem;">No reseller order records are available.</div>';
                }
            }
            if (modal) modal.classList.add('active');
        };

        function closeResellerNotificationsModal() {
            var modal = document.getElementById('resellerNotificationsModal');
            if (modal) modal.classList.remove('active');
        };

        // 19. Initial Boot Hook for CRM
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof updateCrmCounts === 'function') updateCrmCounts(); else if (typeof window.updateCrmCounts === 'function') updateCrmCounts();
            if (typeof renderDashboardCrmWidgets === 'function') renderDashboardCrmWidgets(); else if (typeof window.renderDashboardCrmWidgets === 'function') renderDashboardCrmWidgets();
            updateDashboardAnalytics();
        });

        /* ── Profit Ledger Renderer (Qty Only, Product Name Removed) ── */
        function renderProfitLedger() {
            var tbody = document.getElementById('crmProfitTbody');
            var mobList = document.getElementById('crmProfitMobileList');
            if (!tbody) return;
            var message = 'Profit is unavailable: end-customer sales and their matching product costs are not stored in this CRM. Reseller stock orders are listed in Orders.';
            tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding:30px; color:var(--ws-text-muted);">' + message + '</td></tr>';
            if (mobList) mobList.innerHTML = '<div style="text-align:center; padding:24px; color:var(--ws-text-muted);">' + message + '</div>';
        };

        /* ── Follow-ups Table & Mobile Card Renderer ── */
        var currentFollowupFilter = 'all';
        var currentFollowupSearchQuery = '';

        function filterFollowups(filter, btn) {
            currentFollowupFilter = filter || 'all';

            // 1. Update active filter pills
            var pills = document.querySelectorAll('#followupFilterPills .ws-filter-pill');
            pills.forEach(function(p) {
                p.classList.remove('active');
            });
            if (btn && btn.classList) {
                btn.classList.add('active');
            } else {
                // Find matching pill by filter
                var targetIdx = { 'all': 0, 'pending': 1, 'today': 2, 'completed': 3 }[filter] || 0;
                if (pills[targetIdx]) pills[targetIdx].classList.add('active');
            }

            // 2. Update active KPI Card highlights
            var kpiCards = {
                'all': document.getElementById('kpiCardAll'),
                'pending': document.getElementById('kpiCardPending'),
                'today': document.getElementById('kpiCardToday'),
                'completed': document.getElementById('kpiCardCompleted')
            };
            Object.keys(kpiCards).forEach(function(k) {
                if (kpiCards[k]) {
                    if (k === filter) {
                        kpiCards[k].classList.add('active-filter');
                    } else {
                        kpiCards[k].classList.remove('active-filter');
                    }
                }
            });

            renderFollowupsTable();
        };

        function handleFollowupSearch(val) {
            currentFollowupSearchQuery = (val || '').trim();
            var clearBtn = document.getElementById('followupSearchClear');
            if (clearBtn) clearBtn.style.display = currentFollowupSearchQuery ? 'block' : 'none';
            renderFollowupsTable();
        };

        function clearFollowupSearch() {
            var input = document.getElementById('followupSearchInput');
            if (input) {
                input.value = '';
                input.focus();
            }
            var clearBtn = document.getElementById('followupSearchClear');
            if (clearBtn) clearBtn.style.display = 'none';
            currentFollowupSearchQuery = '';
            renderFollowupsTable();
        };

        function renderFollowupsTable() {
            var tbody = document.getElementById('crmFollowupsTbody');
            var mobList = document.getElementById('crmFollowupsMobileList');
            if (!tbody && !mobList) return;

            var customers = getResellerCustomers();
            var allFollowups = [];
            var todayStr = resellerLocalDateInputValue(new Date());

            var countTotal = 0;
            var countPending = 0;
            var countToday = 0;
            var countCompleted = 0;

            customers.forEach(function(c) {
                (c.followups || []).forEach(function(f) {
                    allFollowups.push({ customer: c, task: f });
                    countTotal++;
                    if (f.status === 'Completed') {
                        countCompleted++;
                    } else if (f.status !== 'Cancelled') {
                        countPending++;
                        if (f.date === todayStr) {
                            countToday++;
                        }
                    }
                });
            });

            // 1. Sync KPI Count Badges
            var elStatTot = document.getElementById('statFollowupsTotal');
            var elStatPend = document.getElementById('statFollowupsPending');
            var elStatTod = document.getElementById('statFollowupsToday');
            var elStatComp = document.getElementById('statFollowupsCompleted');
            if (elStatTot) elStatTot.textContent = countTotal;
            if (elStatPend) elStatPend.textContent = countPending;
            if (elStatTod) elStatTod.textContent = countToday;
            if (elStatComp) elStatComp.textContent = countCompleted;

            // 2. Sync Filter Pill Count Badges
            var elPillAll = document.getElementById('badgeCountAll');
            var elPillPend = document.getElementById('badgeCountPending');
            var elPillTod = document.getElementById('badgeCountToday');
            var elPillComp = document.getElementById('badgeCountCompleted');
            if (elPillAll) elPillAll.textContent = countTotal;
            if (elPillPend) elPillPend.textContent = countPending;
            if (elPillTod) elPillTod.textContent = countToday;
            if (elPillComp) elPillComp.textContent = countCompleted;

            // 3. Sync Sidebar Nav Due Badge
            var navDueBadge = document.getElementById('navFollowupsDueBadge');
            if (navDueBadge) {
                if (countToday > 0) {
                    navDueBadge.textContent = countToday;
                    navDueBadge.style.display = 'inline-flex';
                } else {
                    navDueBadge.style.display = 'none';
                }
            }

            // 4. Apply Status & Search Filtering
            var filtered = allFollowups.filter(function(item) {
                // Status filter
                if (currentFollowupFilter === 'pending' && ['Completed', 'Cancelled'].includes(item.task.status)) return false;
                if (currentFollowupFilter === 'completed' && item.task.status !== 'Completed') return false;
                if (currentFollowupFilter === 'today' && (item.task.date !== todayStr || ['Completed', 'Cancelled'].includes(item.task.status))) return false;

                // Search query filter
                if (currentFollowupSearchQuery) {
                    var q = currentFollowupSearchQuery.toLowerCase();
                    var matchName = (item.customer.name || '').toLowerCase().indexOf(q) !== -1;
                    var matchPhone = (item.customer.mobile || '').indexOf(q) !== -1 || (item.customer.whatsapp || '').indexOf(q) !== -1;
                    var matchNote = (item.task.note || '').toLowerCase().indexOf(q) !== -1;
                    var matchCity = (item.customer.city || '').toLowerCase().indexOf(q) !== -1;
                    if (!matchName && !matchPhone && !matchNote && !matchCity) return false;
                }

                return true;
            });

            // Sort: Today and Pending first, then by date
            filtered.sort(function(a, b) {
                if (a.task.status === 'Completed' && b.task.status !== 'Completed') return 1;
                if (a.task.status !== 'Completed' && b.task.status === 'Completed') return -1;
                return (a.task.date || '').localeCompare(b.task.date || '');
            });

            // 5. Render Desktop Table
            if (tbody) {
                if (filtered.length === 0) {
                    tbody.innerHTML = `
                        <tr>
                            <td colspan="6" style="text-align:center; padding:38px 20px; color:#8C8072;">
                                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#D4AF37" stroke-width="1.8" style="margin-bottom:8px; display:inline-block;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                <div style="font-weight:800; font-size:0.92rem; color:#1E293B;">No follow-up reminders found</div>
                                <div style="font-size:0.76rem; color:#7D7162; margin-top:2px;">Try selecting another filter or schedule a new reminder.</div>
                            </td>
                        </tr>
                    `;
                } else {
                    tbody.innerHTML = filtered.map(function(item) {
                        var isCompleted = item.task.status === 'Completed';
                        var isCancelled = item.task.status === 'Cancelled';
                        var isDueToday = item.task.date === todayStr && !isCompleted && !isCancelled;
                        var isOverdue = item.task.date < todayStr && !isCompleted && !isCancelled;
                        var safeTaskNoteArg = crmInlineArgument(item.task.note || '');

                        var statusBadgeHtml = '';
                        if (isCompleted) {
                            statusBadgeHtml = '<span class="crm-tag" style="background:#DCFCE7; color:#15803D; border:1px solid #86EFAC; font-weight:800; font-size:0.70rem; display:inline-flex; align-items:center;"><svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" style="margin-right:3px;"><polyline points="20 6 9 17 4 12"></polyline></svg>Completed</span>';
                        } else if (isCancelled) {
                            statusBadgeHtml = '<span class="crm-tag" style="background:#F1F5F9; color:#64748B; border:1px solid #CBD5E1; font-weight:800; font-size:0.70rem;">Cancelled</span>';
                        } else if (isDueToday) {
                            statusBadgeHtml = '<span class="crm-tag" style="background:#FFE4E6; color:#E11D48; border:1px solid #FDA4AF; font-weight:800; font-size:0.70rem; display:inline-flex; align-items:center;"><svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="margin-right:3px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>Due Today</span>';
                        } else if (isOverdue) {
                            statusBadgeHtml = '<span class="crm-tag" style="background:#FEF2F2; color:#DC2626; border:1px solid #FECACA; font-weight:800; font-size:0.70rem; display:inline-flex; align-items:center;"><svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:3px;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>Overdue</span>';
                        } else {
                            statusBadgeHtml = '<span class="crm-tag" style="background:#FEF3C7; color:#B45309; border:1px solid #FDE68A; font-weight:800; font-size:0.70rem; display:inline-flex; align-items:center;"><svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:3px;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>Pending</span>';
                        }

                        var formattedDate = item.task.date;
                        try {
                            var d = new Date(item.task.date);
                            formattedDate = d.toLocaleDateString('en-IN', { day:'numeric', month:'short', year:'numeric' });
                        } catch(e) {}

                        return `
                            <tr>
                                <td>
                                    <div class="ws-followup-date-box">
                                        <div class="ws-followup-date-main">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" style="display:inline-block;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                            <span>${escapeWsHtml(formattedDate)}</span>
                                        </div>
                                        <div class="ws-followup-time-tag">
                                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                            <span>${escapeWsHtml(item.task.time || '11:00')}</span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="ws-followup-cust-name" onclick="openCustomerProfileModal(${item.customer.id})" title="View Customer Profile">
                                        <div class="ws-followup-avatar-initial">${escapeWsHtml((item.customer.name || 'C').charAt(0))}</div>
                                        <div>
                                            <div style="font-weight:800; color:#1E293B;">${escapeWsHtml(item.customer.name || 'Customer')}</div>
                                            <div style="font-size:0.68rem; color:#7D7162; font-weight:600;">${escapeWsHtml(item.customer.city || 'No city saved')}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-size:0.78rem; font-weight:700; color:#1E293B; display:flex; align-items:center; gap:5px;">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#25D366" stroke-width="2.2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                                        <span>${escapeWsHtml(item.customer.mobile || item.customer.whatsapp || 'No phone saved')}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="ws-followup-note-card">
                                        ${escapeWsHtml(item.task.note || '')}
                                    </div>
                                </td>
                                <td style="text-align:center;">${statusBadgeHtml}</td>
                                <td style="text-align:center;">
                                    <div style="display:flex; gap:6px; justify-content:center; align-items:center; flex-wrap:wrap;">
                                        <button type="button" class="ws-btn-followup-wa" onclick="sendCustomerWhatsAppFollowup(${Number(item.customer.id) || 0}, '${safeTaskNoteArg}')" title="Send WhatsApp Message">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2.2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                                            <span>WhatsApp</span>
                                        </button>
                                        ${!isCompleted && !isCancelled ? `
                                            <button type="button" class="ws-btn-followup-done" onclick="markFollowupCompleted(${Number(item.customer.id) || 0}, ${Number(item.task.id) || 0})" title="Mark as Done">
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                <span>Done</span>
                                            </button>
                                        ` : ''}
                                        <button type="button" class="ws-btn-action-icon danger" onclick="deleteFollowupTask(${Number(item.customer.id) || 0}, ${Number(item.task.id) || 0})" title="Delete Reminder" style="background:transparent; border:none; color:#DC2626; cursor:pointer; padding:4px; border-radius:6px; display:inline-flex; align-items:center; justify-content:center;">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        `;
                    }).join('');
                }
            }

            // 6. Render Mobile Responsive Cards
            if (mobList) {
                if (filtered.length === 0) {
                    mobList.innerHTML = `
                        <div style="text-align:center; padding:30px 16px; background:#FFFFFF; border:1.5px solid #EFE6D5; border-radius:14px; color:#8C8072;">
                            <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#D4AF37" stroke-width="1.8" style="margin-bottom:8px; display:inline-block;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                            <div style="font-weight:800; font-size:0.92rem; color:#1E293B;">No follow-ups found</div>
                            <div style="font-size:0.76rem; color:#7D7162; margin-top:2px;">Try another filter or schedule a new reminder.</div>
                        </div>
                    `;
                } else {
                    mobList.innerHTML = filtered.map(function(item) {
                        var isCompleted = item.task.status === 'Completed';
                        var isCancelled = item.task.status === 'Cancelled';
                        var isDueToday = item.task.date === todayStr && !isCompleted && !isCancelled;
                        var cardClass = isCompleted ? 'completed' : (isCancelled ? 'cancelled' : (isDueToday ? 'today' : 'pending'));
                        var safeTaskNoteArg = crmInlineArgument(item.task.note || '');

                        var formattedDate = item.task.date;
                        try {
                            var d = new Date(item.task.date);
                            formattedDate = d.toLocaleDateString('en-IN', { day:'numeric', month:'short' });
                        } catch(e) {}

                        var dueBadge = isDueToday ? 'Due Today' : (isCompleted ? 'Completed' : (isCancelled ? 'Cancelled' : formattedDate));

                        return `
                            <div class="ws-mobile-followup-card ${cardClass}">
                                <div class="ws-mobile-followup-top">
                                    <span class="ws-mobile-followup-due">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                        <span>${escapeWsHtml(dueBadge)} &bull; ${escapeWsHtml(item.task.time || '11:00 AM')}</span>
                                    </span>
                                    <span style="font-size:0.68rem; font-weight:800; padding:2px 8px; border-radius:6px; ${isCompleted ? 'background:#DCFCE7; color:#15803D;' : (isCancelled ? 'background:#F1F5F9; color:#64748B;' : (isDueToday ? 'background:#FFE4E6; color:#E11D48;' : 'background:#FEF3C7; color:#B45309;'))}">
                                        ${escapeWsHtml(item.task.status || 'Pending')}
                                    </span>
                                </div>
                                <div class="ws-mobile-followup-cust" onclick="openCustomerProfileModal(${Number(item.customer.id) || 0})">
                                    <div class="ws-followup-avatar-initial">${escapeWsHtml((item.customer.name || 'C').charAt(0))}</div>
                                    <div>
                                        <div style="font-weight:800; font-size:0.90rem; color:#1E293B;">${escapeWsHtml(item.customer.name || 'Customer')}</div>
                                        <div style="font-size:0.72rem; color:#7D7162; font-weight:600;">Tel: ${escapeWsHtml(item.customer.mobile || item.customer.whatsapp || 'No phone saved')} &bull; ${escapeWsHtml(item.customer.city || 'No city saved')}</div>
                                    </div>
                                </div>
                                <div class="ws-mobile-followup-note">
                                    ${escapeWsHtml(item.task.note || '')}
                                </div>
                                <div class="ws-mobile-followup-actions">
                                    <button type="button" class="ws-btn-followup-wa" onclick="sendCustomerWhatsAppFollowup(${Number(item.customer.id) || 0}, '${safeTaskNoteArg}')">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2.2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                                        <span>WhatsApp Chat</span>
                                    </button>
                                    ${!isCompleted && !isCancelled ? `
                                        <button type="button" class="ws-btn-followup-done" onclick="markFollowupCompleted(${Number(item.customer.id) || 0}, ${Number(item.task.id) || 0})">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            <span>Mark Done</span>
                                        </button>
                                    ` : isCompleted ? `
                                        <button type="button" class="ws-btn-followup-done" style="background:#F1F5F9; border-color:#CBD5E1; color:#64748B !important; cursor:default; display:inline-flex; align-items:center; gap:4px;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            <span>Done</span>
                                        </button>
                                    ` : ''}
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            }
        };

        /* ── Recommendations Center Renderer ── */
        /* ── Tailored Recommendation Engine ── */
        function populateRecommendationSelect() {
            var select = document.getElementById('recommendationCustomerSelect');
            if (!select) return;
            var customers = getResellerCustomers();
            select.innerHTML = '<option value="">-- Choose Customer --</option>' + customers.map(function(c) {
                var vipTag = (c.tags && c.tags.length > 0) ? ' [' + escapeWsHtml(c.tags.slice(0, 2).join(', ')) + ']' : '';
                return '<option value="' + (Number(c.id) || 0) + '">' + escapeWsHtml(c.name || 'Customer') + ' (' + escapeWsHtml(c.city || 'No city saved') + vipTag + ')</option>';
            }).join('');
            if (customers.length > 0) {
                select.value = customers[0].id;
                generateCustomerRecommendations(customers[0].id);
            }
        }
        window.populateRecommendationSelect = populateRecommendationSelect;

        function generateCustomerRecommendations(custId) {
            var grid = document.getElementById('recommendationsProductGrid');
            var insightBar = document.getElementById('recommendationCustomerInsightBar');
            if (!grid) return;

            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); }) || customers[0];

            var el = document.getElementById('ws-catalog-data');
            var prods = (window.allProducts && window.allProducts.length > 0) ? window.allProducts : (el ? JSON.parse(el.textContent || '[]') : []);

            // A hardcoded set of six products (ids 101-106, Rs 1,850-4,200 with
            // invented MRPs) used to load whenever the catalogue was empty, so a
            // reseller could pitch and order sarees that do not exist.
            if (prods.length === 0) {
                if (insightBar) insightBar.innerHTML = '';
                grid.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:30px; color:var(--ws-text-muted);">No products are published yet, so there is nothing to recommend.</div>';
                return;
            }

            if (!c) {
                if (insightBar) insightBar.innerHTML = '';
                grid.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:30px; color:var(--ws-text-muted);">Please select a customer to view recommendations.</div>';
                return;
            }

            // Update Dynamic Customer Persona Bar
            if (insightBar) {
                var initials = (c.name || 'C').split(' ').map(function(w){return w[0];}).slice(0,2).join('').toUpperCase();
                // The tags used to default to ['VIP', 'Repeat'], the city/state to
                // Surat/Gujarat, the order count to 1 and lifetime value to
                // Rs 4,500 for a customer with none of that recorded, and every
                // customer was labelled "Prefers: Pure Silk & Sarees".
                var tagHtml = (Array.isArray(c.tags) ? c.tags : []).filter(function(t) { return String(t).trim() !== ''; }).map(function(t, idx) {
                    var cls = idx === 0 ? 'gold' : (idx === 1 ? 'green' : '');
                    return '<span class="ws-rec-persona-pill ' + cls + '">' + escapeWsHtml(t) + '</span>';
                }).join('');
                var place = escapeWsHtml([c.city, c.state].filter(function(v) { return String(v || '').trim() !== ''; }).join(', '));
                var orderCount = Number(c.totalOrders) || 0;
                var spend = Number(c.totalPurchase) || 0;
                var factBits = [];
                if (place) factBits.push(place);
                if (orderCount > 0) {
                    factBits.push(orderCount + ' order' + (orderCount > 1 ? 's' : '')
                        + (spend > 0 ? ' (₹' + spend.toLocaleString('en-IN') + ')' : ''));
                }

                insightBar.innerHTML = `
                    <div class="ws-rec-persona-left">
                        <div class="ws-rec-persona-avatar">${escapeWsHtml(initials)}</div>
                        <div>
                            <div class="ws-rec-persona-name">${escapeWsHtml(c.name)}</div>
                            ${factBits.length ? `<div class="ws-rec-persona-city">
                                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                                ${factBits.join(' &bull; ')}
                            </div>` : ''}
                        </div>
                        <div class="ws-rec-persona-pills">
                            ${tagHtml}
                        </div>
                    </div>
                    <button class="ws-rec-persona-chat-btn" onclick="sendCustomerWhatsAppMessage(${Number(c.id) || 0})" title="Open WhatsApp Chat">
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2z"/></svg>
                        <span>Chat on WA</span>
                    </button>
                `;
            }

            grid.innerHTML = prods.slice(0, 6).map(function(p, idx) {
                // Cost used to fall back to 2199, MRP to 3499, the category to
                // 'Pure Silk' and the photo to product1.png, and every card carried
                // an invented "99% Match" score that nothing computed.
                var cost = qoProductCost(p);
                var customerPrice = Number(p.customer_price) || 0;
                var estSpread = (cost > 0 && customerPrice > 0) ? customerPrice - cost : null;
                var catName = p.category || '';
                var imgUrl = p.image || '/assets/images/no-image.svg';
                var craft = p.fabric || '';
                var safeProductName = escapeWsHtml(p.name || 'Product');
                var safeCategory = escapeWsHtml(catName);
                var safeImageUrl = escapeWsHtml(imgUrl);
                var safeCraft = escapeWsHtml(craft);

                return `
                    <article class="ws-rec-card">
                        <div class="ws-rec-img-wrap">
                            <img src="${safeImageUrl}" alt="${safeProductName}" class="ws-rec-img" loading="lazy">
                            ${catName ? `<span class="ws-rec-badge-cat">${safeCategory}</span>` : ''}
                        </div>
                        <div class="ws-rec-card-body">
                            <div>
                                <h3 class="ws-rec-card-title" title="${safeProductName}">${safeProductName}</h3>
                                ${craft ? `<div class="ws-rec-card-craft">
                                    <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="var(--ws-gold-primary)" stroke-width="2"><path d="M20.38 3.46L16 2 12 5.5 8 2l-4.38 1.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"></path></svg>
                                    <span>${safeCraft}</span>
                                </div>` : ''}
                            </div>

                            <div>
                                <div class="ws-rec-pricing-box">
                                    <div>
                                        <div class="ws-rec-cost-label">${cost > 0 ? 'Cost: ₹' + cost.toLocaleString('en-IN') : 'Cost: on request'}</div>
                                        ${customerPrice > 0 ? `<div class="ws-rec-mrp-val">Suggested customer price: ₹${customerPrice.toLocaleString('en-IN')}</div>` : ''}
                                    </div>
                                    ${estSpread !== null ? `<div class="ws-rec-margin-box">
                                        <div class="ws-rec-profit-label">Est. gross spread</div>
                                        <span class="ws-rec-margin-pill">
                                            ₹${estSpread.toLocaleString('en-IN')}
                                        </span>
                                    </div>` : ''}
                                </div>

                                <div class="ws-rec-actions-row">
                                    <button class="ws-rec-btn-create-order" onclick="openResellerQuickOrderDrawer(${Number(c.id) || 0}, ${Number(p.id) || 0})" title="Create Order for ${escapeWsHtml(c.name)}">
                                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                                        <span>Order</span>
                                    </button>
                                    <button class="ws-rec-btn-wa-pitch" onclick="pitchProductToCustomerWhatsApp(${Number(c.id) || 0}, ${Number(p.id) || 0})" title="Pitch ${safeProductName} to ${escapeWsHtml(c.name)} on WhatsApp" aria-label="Pitch on WhatsApp">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2z"/></svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                `;
            }).join('');
        }
        window.generateCustomerRecommendations = generateCustomerRecommendations;

        function pitchProductToCustomerWhatsApp(custId, prodId) {
            var customers = getResellerCustomers();
            var c = customers.find(function(x) { return Number(x.id) === Number(custId); });
            if (!c) return;

            var el = document.getElementById('ws-catalog-data');
            var prods = (window.allProducts && window.allProducts.length > 0) ? window.allProducts : (el ? JSON.parse(el.textContent || '[]') : []);
            var p = prods.find(function(x) { return Number(x.id) === Number(prodId); });

            // Previously: an unknown product became "Exclusive Pure Silk Saree" at
            // Rs 3,499, and a customer with no number on file was messaged at
            // a hardcoded mobile that belongs to a real stranger.
            if (!p) {
                if (typeof showWsToast === 'function') showWsToast('That product is no longer in the catalogue. Please refresh the page.');
                return;
            }
            var phone = normalizeResellerWhatsAppPhone(c.whatsapp || c.mobile);
            if (!phone) {
                if (typeof showWsToast === 'function') showWsToast('A valid Indian mobile number is required before opening WhatsApp.');
                return;
            }

            var pName = p.name || '';
            var pPrice = Number(p.customer_price || p.retail_price || p.price) || 0;
            // Signed with the logged-in reseller's own name when there is one. The
            // old message was signed "*Rajesh Kumar* (Reseller Partner)" for
            // everybody, and claimed Silk Mark certification and 24-hr dispatch
            // for every product.
            var senderName = '';
            try {
                var meRaw = localStorage.getItem('dtbrands_user');
                if (meRaw) {
                    var me = JSON.parse(meRaw) || {};
                    senderName = String(me.name || me.full_name || me.business_name || '').trim();
                }
            } catch (e) { senderName = ''; }


            var text = 'Namaste ' + c.name + ' ji,\n\nHere is a product from the current catalogue you may be interested in:\n\n*' + pName + '*\n';
            if (pPrice > 0) text += '✨ *Price*: ₹' + pPrice.toLocaleString('en-IN') + '\n';
            if (p.fabric) text += '💎 *Fabric*: ' + p.fabric + '\n';
            if (p.color) text += '🎨 *Colour*: ' + p.color + '\n';
            text += '\n' + window.location.origin + '/product.php?id=' + p.id + '\n';
            text += '\nWould you like me to reserve this piece or share the full catalogue?';
            text += '\n\nWarm regards' + (senderName ? ',\n*' + senderName + '*' : '');

            var url = 'https://api.whatsapp.com/send?phone=' + phone + '&text=' + encodeURIComponent(text);
            window.open(url, '_blank');
            if (typeof showWsToast === 'function') {
                showWsToast(' Opening WhatsApp pitch for ' + c.name + '...');
            }
        }
        window.pitchProductToCustomerWhatsApp = pitchProductToCustomerWhatsApp;








        /* ── CRM Bulk Actions & Modal Controllers ── */
        function toggleCustomerSelect(id, isChecked) {
            var customerId = Number(id);
            if (!Number.isSafeInteger(customerId) || customerId <= 0) return;
            if (isChecked) {
                selectedCustomerIds.add(customerId);
            } else {
                selectedCustomerIds.delete(customerId);
            }
            updateBulkToolbarState();
        }
        window.toggleCustomerSelect = toggleCustomerSelect;

        function toggleSelectAllCustomers(masterCheckbox) {
            var customers = getFilteredCrmCustomers(getResellerCustomers());
            if (masterCheckbox.checked) {
                customers.forEach(function(c) {
                    var id = Number(c.id);
                    if (Number.isSafeInteger(id) && id > 0) selectedCustomerIds.add(id);
                });
            } else {
                customers.forEach(function(c) { selectedCustomerIds.delete(Number(c.id)); });
            }
            renderCrmCustomers();
            updateBulkToolbarState();
        }
        window.toggleSelectAllCustomers = toggleSelectAllCustomers;

        function updateBulkToolbarState() {
            var bar = document.getElementById('crmBulkActionBar');
            var countEl = document.getElementById('crmSelectedCount');
            if (countEl) countEl.textContent = selectedCustomerIds.size;
            if (bar) {
                bar.style.display = selectedCustomerIds.size > 0 ? 'flex' : 'none';
            }
            var master = document.getElementById('crmSelectAllCheckbox');
            if (master) {
                var visible = getFilteredCrmCustomers(getResellerCustomers());
                var selectedVisible = visible.filter(function(c) { return selectedCustomerIds.has(Number(c.id)); }).length;
                master.checked = visible.length > 0 && selectedVisible === visible.length;
                master.indeterminate = selectedVisible > 0 && selectedVisible < visible.length;
            }
        }
        window.updateBulkToolbarState = updateBulkToolbarState;

        function clearCustomerSelection() {
            selectedCustomerIds.clear();
            var master = document.getElementById('crmSelectAllCheckbox');
            if (master) master.checked = false;
            renderCrmCustomers();
            updateBulkToolbarState();
            showWsToast('Selection cleared.');
        }
        window.clearCustomerSelection = clearCustomerSelection;

        function bulkWhatsAppCustomers() {
            if (selectedCustomerIds.size === 0) {
                showWsToast('Please select at least one customer.');
                return;
            }
            var customers = getResellerCustomers();
            var selected = customers.filter(function(c) { return selectedCustomerIds.has(Number(c.id)); });
            if (!selected.length) {
                selectedCustomerIds.clear();
                updateBulkToolbarState();
                showWsToast('The selected customers are no longer in the CRM.', 'error');
                return;
            }
            var sendMsg = function(msg) {
                if (!msg) return;
                var first = selected[0];
                var cleanPhone = normalizeResellerWhatsAppPhone(first.whatsapp || first.mobile);
                if (!cleanPhone) {
                    showWsToast('The first selected customer has no valid WhatsApp number.', 'error');
                    return;
                }
                window.open('https://api.whatsapp.com/send?phone=' + cleanPhone + '&text=' + encodeURIComponent(msg), '_blank');
                showWsToast('Opened a WhatsApp draft for the first selected customer. Send additional messages separately.');
            };
            var defMsg = 'Namaste! Check out our latest festive saree catalogue at exclusive reseller discounts: https://jaihanumantex.in/shop.php';
            if (typeof window.dtShowPromptModal === 'function') {
                window.dtShowPromptModal('Enter a WhatsApp message for the first selected customer:', defMsg, sendMsg, { title: 'WhatsApp Message' });
            }
        }
        window.bulkWhatsAppCustomers = bulkWhatsAppCustomers;

        function bulkAddTagToCustomers() {
            if (selectedCustomerIds.size === 0) {
                showWsToast('Please select at least one customer.');
                return;
            }
            var applyTag = function(tag) {
                if (!tag) return;
                tag = tag.trim().toUpperCase();
                if (!tag || tag.length > 50) {
                    showWsToast('Enter a tag between 1 and 50 characters.', 'error');
                    return;
                }
                var customers = getResellerCustomers();
                var changed = [];
                var skippedAtLimit = 0;
                customers.forEach(function(c) {
                    if (selectedCustomerIds.has(Number(c.id))) {
                        if (!c.tags) c.tags = [];
                        var hasTag = c.tags.some(function(existingTag) { return String(existingTag).toUpperCase() === tag; });
                        if (!hasTag && c.tags.length >= 20) skippedAtLimit++;
                        else if (!hasTag) { c.tags.push(tag); changed.push(c); }
                    }
                });
                saveResellerCustomers(customers, changed).then(function(saved) {
                    if (saved && changed.length) showWsToast('Added tag "' + tag + '" to ' + changed.length + ' customers!' + (skippedAtLimit ? ' ' + skippedAtLimit + ' customers already have 20 tags.' : ''), 'success');
                    else if (saved && skippedAtLimit) showWsToast('No tag added: ' + skippedAtLimit + ' selected customers already have 20 tags.', 'error');
                    else if (saved) showWsToast('Selected customers already have that tag.');
                });
            };
            if (typeof window.dtShowPromptModal === 'function') {
                window.dtShowPromptModal('Enter tag name to add (e.g. VIP, FESTIVE, HIGH VALUE, PROMO):', 'PROMO', applyTag, { title: 'Add Customer Tag' });
            }
        }
        window.bulkAddTagToCustomers = bulkAddTagToCustomers;

        function exportSelectedCustomersCSV() {
            if (selectedCustomerIds.size === 0) {
                exportCustomersCSV();
                return;
            }
            var customers = getResellerCustomers();
            var selected = customers.filter(function(c) { return selectedCustomerIds.has(Number(c.id)); });
            if (!selected.length) {
                selectedCustomerIds.clear();
                updateBulkToolbarState();
                showWsToast('The selected customers are no longer in the CRM.', 'error');
                return;
            }
            var headers = ["ID", "Name", "Mobile", "WhatsApp", "Email", "City", "State", "Pincode", "Tags", "Total Orders", "Total Purchase (INR)", "Total Profit (INR)"];
            var csv = headers.map(resellerCsvCell).join(',') + '\r\n';
            selected.forEach(function(c) {
                csv += [c.id, c.name, c.mobile, c.whatsapp, c.email, c.city, c.state, c.pincode,
                    (c.tags || []).join('; '), c.totalOrders, c.totalPurchase, c.totalProfit]
                    .map(resellerCsvCell).join(',') + '\r\n';
            });
            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            var url = URL.createObjectURL(blob);
            var link = document.createElement('a');
            link.href = url;
            link.download = 'reseller_selected_customers_' + new Date().toISOString().slice(0, 10) + '.csv';
            link.click();
            setTimeout(function() { URL.revokeObjectURL(url); }, 1000);
            showWsToast(' Exported ' + selected.length + ' selected customers to CSV!');
        }
        window.exportSelectedCustomersCSV = exportSelectedCustomersCSV;

        /* ── Saved CRM Filter Presets (local to this browser) ── */
        var resellerSavedFiltersStorageKey = 'dtbrands_reseller_filter_presets';

        function readSavedFilterPresets() {
            try {
                var parsed = JSON.parse(localStorage.getItem(resellerSavedFiltersStorageKey) || '[]');
                return Array.isArray(parsed) ? parsed.filter(function(p) {
                    return p && typeof p.name === 'string';
                }).slice(0, 30).map(function(p) {
                    return { name: p.name, tag: typeof p.tag === 'string' ? p.tag : 'all', search: typeof p.search === 'string' ? p.search : '', savedAt: p.savedAt || '' };
                }) : [];
            } catch (e) {
                return [];
            }
        }

        function renderSavedFilterPresets() {
            var list = document.getElementById('savedFiltersList');
            if (!list) return;
            var presets = readSavedFilterPresets();
            list.textContent = '';
            if (!presets.length) {
                var empty = document.createElement('div');
                empty.className = 'ws-smart-empty-state';
                empty.textContent = 'No saved filters yet. Save the current search and tag filter above.';
                list.appendChild(empty);
                return;
            }
            presets.forEach(function(preset, index) {
                var row = document.createElement('div');
                row.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;border:1px solid var(--ws-border);border-radius:8px;background:#fff;';
                var info = document.createElement('div');
                info.style.cssText = 'min-width:0;';
                var title = document.createElement('div');
                title.style.cssText = 'font-weight:700;overflow-wrap:anywhere;';
                title.textContent = preset.name;
                var details = document.createElement('div');
                details.style.cssText = 'font-size:.72rem;color:var(--ws-text-muted);';
                details.textContent = 'Tag: ' + (preset.tag === 'all' ? 'All' : preset.tag) + (preset.search ? ' • Search: ' + preset.search : '');
                info.appendChild(title);
                info.appendChild(details);
                var actions = document.createElement('div');
                actions.style.cssText = 'display:flex;gap:6px;flex-shrink:0;';
                var apply = document.createElement('button');
                apply.type = 'button';
                apply.className = 'ws-btn ws-btn-primary ws-btn-sm';
                apply.textContent = 'Apply';
                apply.addEventListener('click', function() { applySavedFilterPreset(index); });
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'ws-btn ws-btn-secondary ws-btn-sm';
                remove.setAttribute('aria-label', 'Delete saved filter ' + preset.name);
                remove.textContent = 'Delete';
                remove.addEventListener('click', function() { deleteSavedFilterPreset(index); });
                actions.appendChild(apply);
                actions.appendChild(remove);
                row.appendChild(info);
                row.appendChild(actions);
                list.appendChild(row);
            });
        }

        function openSavedFiltersModal() {
            var m = document.getElementById('resellerSavedFiltersModal');
            renderSavedFilterPresets();
            if (m) m.classList.add('active');
        }
        window.openSavedFiltersModal = openSavedFiltersModal;

        function closeSavedFiltersModal() {
            var m = document.getElementById('resellerSavedFiltersModal');
            if (m) m.classList.remove('active');
        }
        window.closeSavedFiltersModal = closeSavedFiltersModal;

        function saveCurrentFilterPreset() {
            var nameInput = document.getElementById('newFilterNameInput');
            var name = (nameInput ? nameInput.value : '').trim();
            if (!name || name.length > 80) {
                showWsToast('Enter a filter name between 1 and 80 characters.', 'error');
                return;
            }
            var presets = readSavedFilterPresets();
            var existing = presets.findIndex(function(p) { return p.name.toLowerCase() === name.toLowerCase(); });
            var preset = { name: name, tag: currentCustomerFilterTag || 'all', search: currentCustomerSearchTerm || '', savedAt: new Date().toISOString() };
            if (existing >= 0) presets[existing] = preset;
            else if (presets.length < 30) presets.unshift(preset);
            else {
                showWsToast('You can save up to 30 filter presets. Delete one before adding another.', 'error');
                return;
            }
            try {
                localStorage.setItem(resellerSavedFiltersStorageKey, JSON.stringify(presets));
                if (nameInput) nameInput.value = '';
                renderSavedFilterPresets();
                showWsToast('Saved filter preset: ' + name);
            } catch(e) {
                showWsToast('Could not save this preset in browser storage.', 'error');
            }
        }

        function applySavedFilterPreset(index) {
            var preset = readSavedFilterPresets()[Number(index)];
            if (!preset) return;
            currentCustomerFilterTag = preset.tag || 'all';
            currentCustomerSearchTerm = preset.search || '';
            var search = document.getElementById('customerSearchInput');
            if (search) search.value = currentCustomerSearchTerm;
            var clearBtn = document.getElementById('customerSearchClear');
            if (clearBtn) clearBtn.style.display = currentCustomerSearchTerm ? 'block' : 'none';
            document.querySelectorAll('#customerTagFilterPills .ws-filter-pill').forEach(function(pill) {
                var label = pill.textContent.trim().toLowerCase();
                pill.classList.toggle('active', label === currentCustomerFilterTag.toLowerCase() || (currentCustomerFilterTag === 'all' && label.indexOf('all') === 0));
            });
            renderCrmCustomers();
            closeSavedFiltersModal();
            showWsToast('Applied filter preset: ' + preset.name);
        }

        function deleteSavedFilterPreset(index) {
            var presets = readSavedFilterPresets();
            if (!Number.isInteger(Number(index)) || !presets[Number(index)]) return;
            presets.splice(Number(index), 1);
            try {
                localStorage.setItem(resellerSavedFiltersStorageKey, JSON.stringify(presets));
                renderSavedFilterPresets();
                showWsToast('Saved filter deleted.');
            } catch(e) {
                showWsToast('Could not update browser storage.', 'error');
            }
        }
        window.saveCurrentFilterPreset = saveCurrentFilterPreset;
        window.applySavedFilterPreset = applySavedFilterPreset;
        window.deleteSavedFilterPreset = deleteSavedFilterPreset;

        /* ── Order Detail Modal Controller ── */
        function openWsOrderModal(orderId) {
            var modal = document.getElementById('wsOrderDetailsModal') || document.getElementById('resellerOrderModal');
            if (modal) {
                modal.classList.add('active');
            } else {
                showWsToast(' Viewing Order Details for #' + orderId);
            }
        }
        window.openWsOrderModal = openWsOrderModal;

        function closeWsOrderModal() {
            var modal = document.getElementById('wsOrderDetailsModal') || document.getElementById('resellerOrderModal');
            if (modal) modal.classList.remove('active');
        }
        window.closeWsOrderModal = closeWsOrderModal;


// ── Global Window Function Safe Exposer ──
(function() {
    var exposedList = [
        'switchWsTab', 'setOverviewFilter', 'switchSalesChartStyle', 'filterByPriceTier',
        'handleWholesalerLogout', 'initResellerApp', 'checkResellerSecurity', 'closeRoleGateModal',
        'openWsCatalogCategoryModal', 'closeWsCatalogCategoryModal', 'openSmartShareModal', 'closeSmartShareModal',
        'openWalletTopupModal', 'closeWalletTopupModal', 'openEditAddressDrawer', 'closeEditAddressDrawer',
        'selectGstMode', 'toggleSameAsBillingAddress', 'saveGstSettings', 'saveAddressBookSettings',
        'saveProfileSettings', 'updateWholesaleCartBadge', 'updateWholesaleWishlistBadge',
        'animateTargetGauge', 'showWsToast', 'toggleSidebar', 'getResellerCustomers',
        'saveResellerCustomers', 'renderCrmCustomers', 'updateCrmCounts', 'filterCustomersByTag',
        'handleCustomerSearch', 'clearCustomerSearch', 'openCustomerProfileModal', 'closeCustomerProfileModal',
        'switchProfileTab', 'openAddCustomerModal', 'closeAddCustomerModal', 'handleSaveCustomerSubmit',
        'setCustWhatsappSame', 'toggleCustTagChip', 'syncCustTagChips', 'insertCustNotePrompt', 'handleSmartPinAutoFill',
        'handleSmartInputChange', 'clearSmartInput',
        'openResellerQuickOrderDrawer', 'closeResellerQuickOrderDrawer', 'handleQoCustomerSearchInput',
        'handleQoCustomerSearchFocus', 'clearQoCustomerSearch', 'selectQoCustomer', 'resetQoCustomerSelection',
        'handleQoCustomerChange', 'handleQoProductSearchInput', 'handleQoProductSearchFocus',
        'clearQoProductSearch', 'selectQoProduct', 'resetQoProductSelection',
        'handleQoProductChange', 'calculateQoProfit', 'handleQuickOrderSubmit', 'openRepeatOrderModal',
        'closeRepeatOrderModal', 'recalcRepeatOrderTotal', 'handleRepeatOrderConfirm', 'openAddNoteModal',
        'closeAddNoteModal', 'handleSaveNoteSubmit', 'openScheduleFollowupModal', 'closeScheduleFollowupModal',
        'handleSaveFollowupSubmit', 'markFollowupCompleted', 'deleteFollowupTask', 'sendCustomerWhatsAppFollowup',
        'setFollowupDatePreset', 'insertFollowupTaskPrompt', 'filterFollowups', 'handleFollowupSearch', 'clearFollowupSearch',
        'renderDashboardCrmWidgets', 'renderTopCustomersList',
        'switchTopCustomersPeriod', 'handleGlobalSearch', 'sendCustomerWhatsAppMessage', 'exportCustomersCSV',
        'openMobileSearchOverlay', 'closeMobileSearchOverlay', 'handleMobileSearchInput', 'clearMobileGlobalSearch', 'clearGlobalSearch',
        'exportProfitLedgerCSV', 'openResellerNotificationsModal', 'closeResellerNotificationsModal',
        'renderProfitLedger', 'renderFollowupsTable', 'populateRecommendationSelect',
        'generateCustomerRecommendations', 'pitchProductToCustomerWhatsApp', 'convertNumberToIndianWords', 'applyAdvancedOrderFilters',
        'resetAdvancedOrderFilters', 'openSaveFilterModal', 'openSavedFiltersModal', 'closeSavedFiltersModal',
        'saveCurrentFilterPreset', 'renderOrdersView', 'renderReportsView', 'renderTrackingTab',
        'renderTicketsView', 'renderAddressBookData', 'deleteResellerCrmCustomer',
        'directAddWholesaleToCart', 'toggleWholesaleWishlist', 'openQuickOrderModal',
        'shareWholesaleProduct', 'shareProductCard', 'openWishlistDrawer'
    ];

    exposedList.forEach(function(name) {
        try {
            var fn = eval('typeof ' + name + ' !== "undefined" ? ' + name + ' : null');
            if (typeof fn === 'function') {
                window[name] = fn;
            }
        } catch(e) {}
    });

    document.addEventListener('click', function(e) {
        var custSearchWrap = document.querySelector('#qoCustSearchRow .ws-qo-search-wrap');
        var custResultsBox = document.getElementById('qoCustomerSearchResults');
        if (custResultsBox && custSearchWrap && !custSearchWrap.contains(e.target)) {
            custResultsBox.style.display = 'none';
        }

        var prodSearchWrap = document.querySelector('#qoProdSearchRow .ws-qo-search-wrap');
        var prodResultsBox = document.getElementById('qoProductSearchResults');
        if (prodResultsBox && prodSearchWrap && !prodSearchWrap.contains(e.target)) {
            prodResultsBox.style.display = 'none';
        }
    });
})();

