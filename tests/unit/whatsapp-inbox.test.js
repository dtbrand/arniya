import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = fs.readFileSync(new URL('../../admin/whatsapp/inbox.js', import.meta.url), 'utf8');

class FakeNode {
    constructor(tagName = 'div') {
        this.tagName = tagName;
        this.children = [];
        this.listeners = {};
        this.attributes = {};
        this.dataset = {};
        this.textContent = '';
        this.value = '';
        this.hidden = false;
        this.disabled = false;
        this.className = '';
    }

    addEventListener(type, listener) {
        this.listeners[type] = listener;
    }

    append(...nodes) {
        for (const node of nodes) {
            this.children.push(...(node.isFragment ? node.children : [node]));
        }
    }

    replaceChildren(...nodes) {
        this.children = [];
        this.append(...nodes);
    }

    insertBefore(node, reference) {
        const index = this.children.indexOf(reference);
        this.children.splice(index < 0 ? 0 : index, 0, ...(node.isFragment ? node.children : [node]));
    }

    setAttribute(name, value) {
        this.attributes[name] = value;
    }
}

function createInboxHarness() {
    const ids = [
        'waInboxConversationList',
        'waInboxAlert',
        'waInboxConversationCount',
        'waInboxSearch',
        'waInboxMoreConversations',
        'waInboxRefresh',
        'waInboxContactName',
        'waInboxContactNumber',
        'waInboxOpenWhatsApp',
        'waInboxOlderMessages',
        'waInboxThread',
    ];
    const nodes = Object.fromEntries(ids.map((id) => [id, new FakeNode()]));
    const requests = [];
    const responses = new Map([
        [
            '0',
            {
                success: true,
                total: 2,
                has_more: true,
                conversations: [
                    {
                        id: 101,
                        sender_wa_id: '919100000001',
                        sender_name: 'Alice',
                        message_text: 'Recent message',
                        message_type: 'text',
                        message_count: 1,
                        provider_timestamp: '2026-12-20 10:00:00',
                    },
                ],
                cursor: { before_at: '2026-12-20 10:00:00', before_id: '101' },
            },
        ],
        [
            '1',
            {
                success: true,
                total: 2,
                has_more: false,
                conversations: [
                    {
                        id: 202,
                        sender_wa_id: '919100000002',
                        sender_name: 'Older buyer',
                        message_text: 'Older message',
                        message_type: 'text',
                        message_count: 3,
                        provider_timestamp: '2026-12-19 10:00:00',
                    },
                ],
                cursor: { before_at: '2026-12-19 10:00:00', before_id: '202' },
            },
        ],
    ]);
    const context = {
        URLSearchParams,
        Intl,
        document: {
            getElementById(id) {
                return nodes[id] ?? null;
            },
            createElement(tagName) {
                return new FakeNode(tagName);
            },
            createDocumentFragment() {
                const fragment = new FakeNode('#fragment');
                fragment.isFragment = true;
                return fragment;
            },
        },
        fetch: async (url, options) => {
            const parsed = new URL(url, 'https://example.test');
            requests.push({ url: parsed, options });
            const response = parsed.searchParams.has('before_id')
                ? responses.get('1')
                : responses.get(parsed.searchParams.get('offset') || '0');
            return { ok: true, json: async () => response };
        },
    };
    vm.runInNewContext(source, context);
    return { nodes, requests };
}

test('conversation search stays open to older pages and reports its loaded scope', async () => {
    const { nodes, requests } = createInboxHarness();
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(nodes.waInboxConversationCount.textContent, '1 of 2 conversations loaded');
    assert.equal(nodes.waInboxMoreConversations.hidden, false);

    nodes.waInboxSearch.value = 'older';
    nodes.waInboxSearch.listeners.input();
    assert.equal(nodes.waInboxMoreConversations.hidden, false);
    assert.equal(
        nodes.waInboxConversationList.children[0].textContent,
        'No loaded conversations match. Load older conversations to search further.'
    );

    nodes.waInboxMoreConversations.listeners.click();
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(requests.length, 2);
    assert.equal(requests[1].url.searchParams.get('before_id'), '101');
    assert.equal(requests[1].url.searchParams.get('before_at'), '2026-12-20 10:00:00');
    assert.equal(nodes.waInboxConversationCount.textContent, '1 match in 2 loaded of 2 conversations');
    assert.equal(nodes.waInboxConversationList.children.length, 1);
    assert.equal(nodes.waInboxConversationList.children[0].dataset.sender, '919100000002');
    assert.equal(nodes.waInboxMoreConversations.hidden, true);
});
