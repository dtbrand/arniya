import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

const ownerScript = readFileSync(new URL('../../assets/js/dt-cart-owner.js', import.meta.url), 'utf8');

function bootCartOwner(initialStorage, user) {
    const values = new Map(Object.entries(initialStorage));
    const localStorage = {
        getItem(key) {
            return values.has(key) ? values.get(key) : null;
        },
        setItem(key, value) {
            values.set(String(key), String(value));
        },
    };
    const window = { DT_CURRENT_USER: user };
    runInNewContext(ownerScript, { window, localStorage });
    return {
        transition: window.DT_CART_OWNER_TRANSITION,
        read(key) {
            return values.get(key) ?? null;
        },
    };
}

test('switching accounts quarantines the previous account cart without promoting it', () => {
    const priorCart = [{ id: 1101, product_id: 1101, qty: 1 }];
    const state = bootCartOwner({
        dtbrands_cart: JSON.stringify(priorCart),
        dtbrands_wishlist: JSON.stringify([{ id: 1102, product_id: 1102 }]),
        dtbrands_cart_owner: 'account:customer:11',
    }, { id: 22, type: 'customer' });

    assert.equal(state.read('dtbrands_cart_owner'), 'account:customer:22');
    assert.deepEqual(JSON.parse(state.read('dtbrands_cart')), []);
    assert.deepEqual(JSON.parse(state.read('dtbrands_wishlist')), []);
    assert.deepEqual(JSON.parse(state.read('dtbrands_cart_account_customer_11')), priorCart);
    assert.deepEqual(JSON.parse(state.read('dtbrands_wishlist_account_customer_11')), [{ id: 1102, product_id: 1102 }]);
    assert.deepEqual(JSON.parse(JSON.stringify(state.transition.promotionItems)), []);
});

test('an explicitly marked guest cart can be promoted when the account has no local cart', () => {
    const guestCart = [{ id: 1201, product_id: 1201, qty: 2 }];
    const state = bootCartOwner({
        dtbrands_cart: JSON.stringify(guestCart),
        dtbrands_cart_owner: 'guest',
    }, { id: 22, type: 'customer' });

    assert.equal(state.read('dtbrands_cart_owner'), 'account:customer:22');
    assert.deepEqual(JSON.parse(state.read('dtbrands_cart')), []);
    assert.deepEqual(JSON.parse(state.read('dtbrands_cart_guest')), guestCart);
    assert.deepEqual(JSON.parse(JSON.stringify(state.transition.promotionItems)), guestCart);
});

test('a guest cart does not overwrite an existing local cart for the account', () => {
    const guestCart = [{ id: 1201, product_id: 1201, qty: 2 }];
    const accountCart = [{ id: 2201, product_id: 2201, qty: 1 }];
    const state = bootCartOwner({
        dtbrands_cart: JSON.stringify(guestCart),
        dtbrands_cart_owner: 'guest',
        dtbrands_cart_account_customer_22: JSON.stringify(accountCart),
    }, { id: 22, type: 'customer' });

    assert.deepEqual(JSON.parse(state.read('dtbrands_cart')), accountCart);
    assert.deepEqual(JSON.parse(JSON.stringify(state.transition.promotionItems)), []);
});

test('an unowned legacy cart is preserved but never assigned to a signed-in account', () => {
    const legacyCart = [{ id: 1301, product_id: 1301, qty: 1 }];
    const state = bootCartOwner({ dtbrands_cart: JSON.stringify(legacyCart) }, { id: 22, type: 'customer' });

    assert.deepEqual(JSON.parse(state.read('dtbrands_cart')), []);
    assert.deepEqual(JSON.parse(state.read('dtbrands_cart_unclaimed')), legacyCart);
    assert.deepEqual(JSON.parse(JSON.stringify(state.transition.promotionItems)), []);
});
