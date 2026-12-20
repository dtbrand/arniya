import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const pageSource = fs.readFileSync(new URL('../../admin/whatsapp/templates.php', import.meta.url), 'utf8');
const inlineScript = pageSource.match(/<script>\s*([\s\S]*?)<\/script>/)?.[1];
assert.ok(inlineScript, 'WhatsApp template editor script must be present in the admin page.');

function createEditorHarness(saveResult = { success: true, message: 'Template saved.' }) {
    const fields = {
        waTemplateSaveForm: { reset() {}, scrollIntoView() {} },
        waSavedTemplateKey: { value: '' },
        waSavedTemplateTitle: { value: '', focus() {} },
        waSavedTemplateCategory: { value: 'Marketing' },
        waSavedTemplateMetaId: { value: '' },
        waSavedTemplateContent: { value: '' },
        waSavedTemplateStatus: { value: '1' },
        waTemplateEditorHeading: { textContent: '' },
        waTemplateSaveButton: {
            disabled: false,
            querySelector(selector) {
                assert.equal(selector, 'span');
                return this.label;
            },
            label: { textContent: '' },
        },
        waTemplateSaveStatus: {
            textContent: '',
            style: {},
            attributes: {},
            setAttribute(name, value) {
                this.attributes[name] = value;
            },
        },
    };
    const editButton = {
        dataset: {
            templateKey: 'wa_dispatch',
            templateTitle: 'Dispatch update',
            templateCategory: 'Utility',
            templateMetaId: 'meta_123',
            templateContent: 'Order {{order_number}} dispatched.',
            templateActive: '0',
        },
        addEventListener(event, listener) {
            assert.equal(event, 'click');
            this.onClick = listener;
        },
    };
    const deleteButton = {
        dataset: { waDeleteTemplate: '17' },
        disabled: false,
        addEventListener(event, listener) {
            assert.equal(event, 'click');
            this.onClick = listener;
        },
    };
    const requests = [];
    const toasts = [];
    let reloadCount = 0;
    const context = {
        URLSearchParams,
        setTimeout(callback) {
            callback();
            return 1;
        },
        document: {
            getElementById(id) {
                return fields[id] ?? null;
            },
            querySelectorAll(selector) {
                if (selector === '[data-wa-edit-template]') return [editButton];
                if (selector === '[data-wa-delete-template]') return [deleteButton];
                assert.fail(`Unexpected selector: ${selector}`);
            },
        },
        window: {
            dtAdminFetch(url, options) {
                requests.push({ url, options });
                return Promise.resolve({ json: () => Promise.resolve(saveResult) });
            },
            location: {
                reload() {
                    reloadCount += 1;
                },
            },
        },
        DTWhatsApp: {
            applyTemplate() {},
            showToast(message, type) {
                toasts.push({ message, type });
            },
            confirmAction(title, message, onConfirm) {
                this.confirmation = { title, message };
                onConfirm();
            },
        },
    };
    vm.runInNewContext(inlineScript, context);
    return { context, editButton, deleteButton, fields, requests, toasts, getReloadCount: () => reloadCount };
}

test('editing a saved template loads its safe fields and preserves inactive state', () => {
    const { editButton, fields } = createEditorHarness();

    editButton.onClick();

    assert.equal(fields.waSavedTemplateKey.value, 'wa_dispatch');
    assert.equal(fields.waSavedTemplateTitle.value, 'Dispatch update');
    assert.equal(fields.waSavedTemplateCategory.value, 'Utility');
    assert.equal(fields.waSavedTemplateMetaId.value, 'meta_123');
    assert.equal(fields.waSavedTemplateContent.value, 'Order {{order_number}} dispatched.');
    assert.equal(fields.waSavedTemplateStatus.value, '0');
    assert.equal(fields.waTemplateSaveButton.label.textContent, 'Update template');
});

test('saving a template submits all edited fields and reloads only after confirmed success', async () => {
    const { context, fields, requests, getReloadCount } = createEditorHarness();
    fields.waSavedTemplateKey.value = 'wa_dispatch';
    fields.waSavedTemplateTitle.value = 'Dispatch update';
    fields.waSavedTemplateCategory.value = 'Utility';
    fields.waSavedTemplateMetaId.value = 'meta_123';
    fields.waSavedTemplateContent.value = 'Order {{order_number}} dispatched.';
    fields.waSavedTemplateStatus.value = '0';

    context.window.handleSaveWhatsAppTemplate({ preventDefault() {} });
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/api/whatsapp.php');
    assert.equal(requests[0].options.method, 'POST');
    const body = new URLSearchParams(requests[0].options.body);
    assert.equal(body.get('action'), 'save_template');
    assert.equal(body.get('template_key'), 'wa_dispatch');
    assert.equal(body.get('category'), 'Utility');
    assert.equal(body.get('meta_template_id'), 'meta_123');
    assert.equal(body.get('is_active'), '0');
    assert.equal(body.get('content'), 'Order {{order_number}} dispatched.');
    assert.equal(getReloadCount(), 1);
    assert.equal(fields.waTemplateSaveButton.disabled, false);
});

test('a rejected save stays on the editor and shows an accessible error', async () => {
    const { context, fields, getReloadCount } = createEditorHarness({
        success: false,
        message: 'Audit storage is unavailable.',
    });

    context.window.handleSaveWhatsAppTemplate({ preventDefault() {} });
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(fields.waTemplateSaveStatus.textContent, 'Audit storage is unavailable.');
    assert.equal(fields.waTemplateSaveStatus.attributes.role, 'alert');
    assert.equal(getReloadCount(), 0);
    assert.equal(fields.waTemplateSaveButton.disabled, false);
});

test('deleting a saved template uses the styled confirmation and reloads after success', async () => {
    const { context, deleteButton, requests, toasts, getReloadCount } = createEditorHarness();

    deleteButton.onClick();
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(context.DTWhatsApp.confirmation.title, 'Delete WhatsApp template?');
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/api/whatsapp.php');
    assert.equal(requests[0].options.method, 'POST');
    const body = new URLSearchParams(requests[0].options.body);
    assert.equal(body.get('action'), 'delete_template');
    assert.equal(body.get('id'), '17');
    assert.equal(deleteButton.disabled, true);
    assert.equal(toasts[0].type, 'success');
    assert.equal(getReloadCount(), 1);
});

test('a rejected delete keeps the template visible and restores the action', async () => {
    const { deleteButton, toasts, getReloadCount } = createEditorHarness({
        success: false,
        message: 'Audit storage is unavailable.',
    });

    deleteButton.onClick();
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(deleteButton.disabled, false);
    assert.equal(toasts[0].message, 'Audit storage is unavailable.');
    assert.equal(toasts[0].type, 'error');
    assert.equal(getReloadCount(), 0);
});
