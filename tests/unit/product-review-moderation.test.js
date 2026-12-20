import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const indexSource = fs.readFileSync(new URL('../../admin/products/reviews/index.php', import.meta.url), 'utf8');
const pendingSource = fs.readFileSync(new URL('../../admin/products/reviews/pending.php', import.meta.url), 'utf8');

function pageScript(source, replaceReviewFilter = false) {
    let script = source.match(/<script>\s*([\s\S]*?)<\/script>/)?.[1];
    assert.ok(script, 'The review route must include its inline moderation script.');
    if (replaceReviewFilter) {
        script = script.replace(/const reviewStatusFilter = [^;]+;/, 'const reviewStatusFilter = "pending";');
    }
    return script;
}

function createIndexHarness(apiResponse) {
    const fields = {
        revCustName: { value: 'Customer One' },
        revProductId: { value: '27' },
        revComment: { value: 'Good fabric and finish.' },
        revStars: { value: '5' },
        revHeadline: { value: 'Excellent' },
        revVerified: { value: '0' },
        addReviewModal: { style: { display: 'block' } },
    };
    const requests = [];
    const toasts = [];
    let reloadCount = 0;
    let timerCount = 0;
    const context = {
        URLSearchParams,
        setTimeout() { timerCount += 1; return timerCount; },
        document: { getElementById: id => fields[id] ?? null },
        window: {
            dtAdminFetch(url, options) {
                requests.push({ url, options });
                return Promise.resolve({
                    ok: apiResponse.ok,
                    json: () => Promise.resolve(apiResponse.data),
                });
            },
            location: { reload() { reloadCount += 1; } },
            showToast(message, type) { toasts.push({ message, type }); },
        },
    };
    vm.runInNewContext(pageScript(indexSource, true), context);
    return { context, fields, requests, toasts, getReloadCount: () => reloadCount, getTimerCount: () => timerCount };
}

function createPendingHarness(apiResponse) {
    const row = { removed: false, remove() { this.removed = true; } };
    const button = { disabled: false };
    const toasts = [];
    const requests = [];
    const context = {
        URLSearchParams,
        document: { getElementById: id => id === 'pending-row-13' ? row : null },
        window: {
            dtAdminFetch(url, options) {
                requests.push({ url, options });
                return Promise.resolve({ ok: apiResponse.ok, json: () => Promise.resolve(apiResponse.data) });
            },
            showToast(message, type) { toasts.push({ message, type }); },
        },
    };
    vm.runInNewContext(pageScript(pendingSource), context);
    return { context, row, button, toasts, requests };
}

test('review mutations use the CSRF helper and require confirmed HTTP plus JSON success', async () => {
    const failed = createIndexHarness({ ok: true, data: { success: false, message: 'Rejected by server.' } });
    await assert.rejects(failed.context.sendReviewAction(new URLSearchParams('action=approve')), /Rejected by server/);
    assert.equal(failed.requests.length, 1);
    assert.equal(failed.requests[0].url, '/api/reviews.php');

    const httpFailure = createIndexHarness({ ok: false, data: { success: true } });
    await assert.rejects(httpFailure.context.sendReviewAction(new URLSearchParams('action=approve')), /not confirmed/);

    const success = createIndexHarness({ ok: true, data: { success: true, message: 'Saved.' } });
    const result = await success.context.sendReviewAction(new URLSearchParams('action=approve'));
    assert.equal(result.message, 'Saved.');
});

test('failed manual review save keeps the editor open and never schedules a reload', async () => {
    const harness = createIndexHarness({ ok: false, data: { success: false, message: 'Write failed.' } });
    await harness.context.submitNewReview();

    assert.equal(harness.fields.addReviewModal.style.display, 'block');
    assert.equal(harness.getTimerCount(), 0);
    assert.equal(harness.getReloadCount(), 0);
    assert.equal(harness.requests.length, 1);
    assert.equal(harness.requests[0].options.method, 'POST');
    assert.equal(harness.toasts.at(-1).type, 'error');
});

test('pending moderation removes a row only after explicit successful confirmation', async () => {
    const failure = createPendingHarness({ ok: true, data: { success: false, message: 'Moderation failed.' } });
    await failure.context.moderatePending(13, 'approve', failure.button);
    assert.equal(failure.row.removed, false);
    assert.equal(failure.button.disabled, false);
    assert.equal(failure.toasts.at(-1).type, 'error');

    const success = createPendingHarness({ ok: true, data: { success: true, message: 'Approved.' } });
    await success.context.moderatePending(13, 'approve', success.button);
    assert.equal(success.row.removed, true);
    assert.equal(success.toasts.at(-1).type, 'success');
});
