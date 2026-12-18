(function () {
    'use strict';

    var closeCurrentDialog = null;

    if (typeof window.dtShowConfirmModal !== 'function') {
        window.dtShowConfirmModal = function (message, onConfirm) {
            var previousFocus = document.activeElement;
            if (closeCurrentDialog) closeCurrentDialog();
            var overlay = document.createElement('div');
            overlay.className = 'dt-confirm-overlay';
            overlay.setAttribute('role', 'presentation');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:100200;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(17,24,39,.62);';

            var dialog = document.createElement('section');
            dialog.setAttribute('role', 'alertdialog');
            dialog.setAttribute('aria-modal', 'true');
            dialog.setAttribute('aria-labelledby', 'dtConfirmDialogTitle');
            dialog.style.cssText = 'width:min(100%,440px);box-sizing:border-box;background:#fff;border:1px solid #D4AF37;border-radius:14px;box-shadow:0 24px 50px rgba(0,0,0,.32);overflow:hidden;font-family:Inter,"Plus Jakarta Sans",sans-serif;';

            var heading = document.createElement('h2');
            heading.id = 'dtConfirmDialogTitle';
            heading.textContent = 'Confirm Action';
            heading.style.cssText = 'margin:0;padding:16px 20px;background:linear-gradient(135deg,#181512,#2A241E);color:#D4AF37;font-size:16px;font-weight:800;';

            var body = document.createElement('p');
            body.textContent = String(message || 'Are you sure you want to continue?');
            body.style.cssText = 'margin:0;padding:20px;color:#1F2937;font-size:14px;line-height:1.55;';

            var footer = document.createElement('div');
            footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;padding:14px 20px;border-top:1px solid #E5E7EB;background:#F9FAFB;';
            var cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'dt-btn-pale';
            cancel.textContent = 'Cancel';
            cancel.style.cssText = 'min-height:40px;padding:8px 16px;border:1px solid #D4AF37;border-radius:8px;background:#FAF5E8;color:#705114;font-weight:700;cursor:pointer;';
            var confirmButton = document.createElement('button');
            confirmButton.type = 'button';
            confirmButton.className = 'dt-btn-gold';
            confirmButton.textContent = 'Confirm';
            confirmButton.style.cssText = 'min-height:40px;padding:8px 16px;border:1px solid #8A681F;border-radius:8px;background:linear-gradient(135deg,#B8860B,#D4AF37,#E6CA65);color:#111827;font-weight:800;cursor:pointer;';
            footer.append(cancel, confirmButton);
            dialog.append(heading, body, footer);
            overlay.appendChild(dialog);

            function close() {
                document.removeEventListener('keydown', onKeydown);
                overlay.remove();
                if (closeCurrentDialog === close) closeCurrentDialog = null;
                if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
            }
            function onKeydown(event) {
                if (event.key === 'Escape') close();
                if (event.key === 'Tab') {
                    var buttons = [cancel, confirmButton];
                    var index = buttons.indexOf(document.activeElement);
                    if (event.shiftKey && index <= 0) {
                        event.preventDefault();
                        confirmButton.focus();
                    } else if (!event.shiftKey && index === buttons.length - 1) {
                        event.preventDefault();
                        cancel.focus();
                    }
                }
            }
            cancel.addEventListener('click', close);
            confirmButton.addEventListener('click', function () {
                close();
                if (typeof onConfirm === 'function') onConfirm();
            });
            overlay.addEventListener('click', function (event) {
                if (event.target === overlay) close();
            });
            closeCurrentDialog = close;
            document.addEventListener('keydown', onKeydown);
            document.body.appendChild(overlay);
            confirmButton.focus();
        };
    }

    window.dtRunConfirmedAdminAction = function (message, onConfirm) {
        if (typeof window.dtShowConfirmModal !== 'function') {
            var error = 'The confirmation dialog is unavailable. No action was taken.';
            if (typeof window.showToast === 'function') window.showToast(error, 'error');
            else console.error(error);
            return false;
        }
        window.dtShowConfirmModal(String(message || 'Are you sure you want to continue?'), function () {
            if (typeof onConfirm === 'function') onConfirm();
        });
        return true;
    };

    window.dtConfirmAdminForm = function (form, event, message) {
        if (!form || !event) return false;
        if (form.dataset.dtConfirmApproved === '1') {
            delete form.dataset.dtConfirmApproved;
            return true;
        }
        event.preventDefault();
        return window.dtRunConfirmedAdminAction(message, function () {
            if (!form.isConnected) return;
            form.dataset.dtConfirmApproved = '1';
            try {
                if (typeof form.requestSubmit === 'function') {
                    if (event.submitter && event.submitter.form === form) form.requestSubmit(event.submitter);
                    else form.requestSubmit();
                } else {
                    HTMLFormElement.prototype.submit.call(form);
                }
            } finally {
                window.setTimeout(function () { delete form.dataset.dtConfirmApproved; }, 0);
            }
        });
    };
})();
