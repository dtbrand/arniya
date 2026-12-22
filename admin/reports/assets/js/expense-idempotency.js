(function (global) {
    'use strict';

    const storagePrefix = 'dt:operating-expense-request:v1:';

    function canonicalAmount(value) {
        const amount = String(value ?? '').trim();
        const match = amount.match(/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/);
        return match ? `${match[1]}.${(match[2] || '').padEnd(2, '0')}` : amount;
    }

    function canonicalRequest(payload) {
        if (payload.action === 'reverse') {
            return {
                action: 'reverse',
                entry_id: String(payload.entry_id ?? '').trim(),
                reason: String(payload.reason ?? '').trim(),
            };
        }

        return {
            action: 'create',
            amount: canonicalAmount(payload.amount),
            category: String(payload.category ?? '')
                .trim()
                .toLowerCase(),
            description: String(payload.description ?? '').trim(),
            incurred_on: String(payload.incurred_on ?? '').trim(),
            vendor: String(payload.vendor ?? '').trim(),
            reference_text: String(payload.reference_text ?? '').trim(),
        };
    }

    function storageSlot(payload) {
        if (payload.action === 'reverse') {
            const entryId = String(payload.entry_id ?? '').trim();
            if (!/^[1-9][0-9]{0,18}$/.test(entryId))
                throw new Error('Choose a valid expense entry before reversing it.');
            return `${storagePrefix}reverse:${entryId}`;
        }
        if (payload.action !== 'create') throw new Error('Choose a supported expense action.');
        return `${storagePrefix}create`;
    }

    async function requestFingerprint(payload) {
        if (!global.crypto?.subtle?.digest || typeof global.TextEncoder !== 'function') {
            throw new Error('Secure expense retry protection is unavailable in this browser. No request was sent.');
        }
        const bytes = new global.TextEncoder().encode(JSON.stringify(canonicalRequest(payload)));
        const digest = await global.crypto.subtle.digest('SHA-256', bytes);
        return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    function createRequestKey() {
        if (!global.crypto?.getRandomValues)
            throw new Error('Secure expense retry protection is unavailable in this browser. No request was sent.');
        const bytes = new Uint8Array(16);
        global.crypto.getRandomValues(bytes);
        return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    async function stableExpenseRequestKey(payload) {
        const slot = storageSlot(payload);
        const fingerprint = await requestFingerprint(payload);
        let storedValue;
        try {
            storedValue = global.sessionStorage.getItem(slot);
        } catch {
            throw new Error('Browser session storage is unavailable. No expense request was sent.');
        }

        if (storedValue) {
            try {
                const stored = JSON.parse(storedValue);
                if (stored.fingerprint === fingerprint && /^[a-f0-9]{32}$/.test(stored.key)) return stored.key;
            } catch {
                // Replace invalid local retry state with a fresh, scoped key.
            }
        }

        const key = createRequestKey();
        try {
            global.sessionStorage.setItem(slot, JSON.stringify({ fingerprint, key }));
        } catch {
            throw new Error(
                'Browser session storage could not preserve this request for retries. No expense request was sent.'
            );
        }
        return key;
    }

    function clearExpenseRequestKey(payload, key) {
        try {
            const slot = storageSlot(payload);
            const stored = JSON.parse(global.sessionStorage.getItem(slot) || 'null');
            if (stored?.key === key) global.sessionStorage.removeItem(slot);
        } catch {
            // The saved server result remains authoritative if local cleanup fails.
        }
    }

    global.DTExpenseIdempotency = Object.freeze({ stableExpenseRequestKey, clearExpenseRequestKey });
})(window);
