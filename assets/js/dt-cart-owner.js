/**
 * Isolate the browser cart by the authenticated storefront identity before
 * page scripts render or mutate the shared legacy cart key.
 */
(function () {
    'use strict';

    var CART_KEY = 'dtbrands_cart';
    var WISH_KEY = 'dtbrands_wishlist';
    var OWNER_KEY = 'dtbrands_cart_owner';

    function readList(key) {
        try {
            var list = JSON.parse(localStorage.getItem(key) || '[]');
            return Array.isArray(list) ? list : [];
        } catch {
            return [];
        }
    }

    function writeList(key, list) {
        try {
            localStorage.setItem(key, JSON.stringify(list));
        } catch { /* Browser storage may be disabled. */ }
    }

    function currentOwner() {
        var user = window.DT_CURRENT_USER;
        var id = user && parseInt(user.id, 10);
        if (!id || id < 1) return 'guest';
        var role = String(user.type || 'customer').toLowerCase().replace(/[^a-z0-9_-]/g, '') || 'customer';
        if (role === 'admin') return 'guest';
        if (role === 'retail') role = 'customer';
        if (role === 'wholesaler') role = 'wholesale';
        return 'account:' + role + ':' + id;
    }

    function storageKey(listKey, owner) {
        var prefix = listKey === WISH_KEY ? 'dtbrands_wishlist' : 'dtbrands_cart';
        if (owner === 'guest') return prefix + '_guest';
        if (/^account:[a-z0-9_-]+:[1-9][0-9]*$/.test(owner)) {
            return prefix + '_' + owner.replace(/^account:/, 'account_').replace(/:/g, '_');
        }
        return prefix + '_unclaimed';
    }

    function setOwner(owner) {
        try {
            localStorage.setItem(OWNER_KEY, owner);
        } catch { /* Browser storage may be disabled. */ }
    }

    function prepare() {
        var owner = currentOwner();
        var previous = '';
        var activeItems = readList(CART_KEY);
        var activeWishlist = readList(WISH_KEY);
        try {
            previous = localStorage.getItem(OWNER_KEY) || '';
        } catch { /* Browser storage may be disabled. */ }

        var promotionItems = [];
        var unclaimedItems = [];
        if (!previous) {
            if (activeItems.length) {
                // A legacy unscoped cart may belong to a different signed-in
                // account. Preserve it for recovery, but never auto-assign it.
                writeList(storageKey(CART_KEY, ''), activeItems);
                writeList(CART_KEY, []);
                unclaimedItems = activeItems;
            }
            if (activeWishlist.length) {
                writeList(storageKey(WISH_KEY, ''), activeWishlist);
                writeList(WISH_KEY, []);
            }
            setOwner(owner);
        } else if (previous !== owner) {
            if (activeItems.length) writeList(storageKey(CART_KEY, previous), activeItems);
            if (activeWishlist.length) writeList(storageKey(WISH_KEY, previous), activeWishlist);
            var restoredItems = readList(storageKey(CART_KEY, owner));
            var restoredWishlist = readList(storageKey(WISH_KEY, owner));
            if (previous === 'guest' && owner !== 'guest' && restoredItems.length === 0) {
                promotionItems = activeItems.slice();
            }
            setOwner(owner);
            writeList(CART_KEY, restoredItems);
            writeList(WISH_KEY, restoredWishlist);
        }

        window.DT_CART_OWNER_TRANSITION = {
            owner: owner,
            promotionItems: promotionItems,
            unclaimedItems: unclaimedItems
        };
        return window.DT_CART_OWNER_TRANSITION;
    }

    window.dtPrepareCartOwner = prepare;
    prepare();
})();
