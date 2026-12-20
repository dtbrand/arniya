import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const notificationSource = fs.readFileSync(
    new URL('../../admin/notifications/notifications.js', import.meta.url),
    'utf8'
);
const pageHandlers = [
    ['index.php', 'handleQuickDispatch'],
    ['whatsapp.php', 'handleSendTestWa'],
    ['email.php', 'handleSendTestEmail'],
    ['sms.php', 'handleSendTestSms'],
    ['push.php', 'handleSendPush'],
    ['templates.php', 'handleExecuteTestSend'],
];

function loadNotifications() {
    const context = { window: {} };
    vm.runInNewContext(notificationSource, context);
    return context.window.DTNotifications;
}

test('notification follow-up actions run only after an explicit successful response', () => {
    const notifications = loadNotifications();
    const calls = [];
    const afterSuccess = (result) => calls.push(result);

    assert.equal(notifications.afterSuccessfulDispatch({ success: false }, afterSuccess), false);
    assert.equal(notifications.afterSuccessfulDispatch(null, afterSuccess), false);
    assert.equal(notifications.afterSuccessfulDispatch({ success: 'true' }, afterSuccess), false);
    assert.deepEqual(calls, []);

    const result = { success: true, demo: true };
    assert.equal(notifications.afterSuccessfulDispatch(result, afterSuccess), true);
    assert.equal(calls.length, 1);
    assert.equal(calls[0], result);
});

test('all notification test forms preserve failure state and gate close/reload behavior', () => {
    for (const [file, handler] of pageHandlers) {
        const source = fs.readFileSync(new URL(`../../admin/notifications/${file}`, import.meta.url), 'utf8');
        const handlerSource = source.match(new RegExp(`function ${handler}\\b[\\s\\S]*?^\\}`, 'm'))?.[0];

        assert.ok(handlerSource, `${file} must define ${handler}`);
        assert.match(handlerSource, /\.then\(result\s*=>\s*\{/);
        assert.match(handlerSource, /afterSuccessfulDispatch\(result,\s*\(\)\s*=>\s*\{/);
    }
});
