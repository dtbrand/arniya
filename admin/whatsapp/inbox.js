(() => {
    'use strict';

    const listNode = document.getElementById('waInboxConversationList');
    if (!listNode) return;

    const state = {
        conversations: [],
        totalConversations: 0,
        conversationCursor: null,
        selectedSender: '',
        thread: [],
        hasMoreConversations: false,
        hasMoreMessages: false,
        loadingConversations: false,
        threadRequest: 0,
    };
    const nodes = {
        alert: document.getElementById('waInboxAlert'),
        count: document.getElementById('waInboxConversationCount'),
        search: document.getElementById('waInboxSearch'),
        moreConversations: document.getElementById('waInboxMoreConversations'),
        refresh: document.getElementById('waInboxRefresh'),
        name: document.getElementById('waInboxContactName'),
        number: document.getElementById('waInboxContactNumber'),
        openChat: document.getElementById('waInboxOpenWhatsApp'),
        olderMessages: document.getElementById('waInboxOlderMessages'),
        thread: document.getElementById('waInboxThread'),
    };

    function setAlert(message) {
        nodes.alert.textContent = message || '';
        nodes.alert.hidden = !message;
    }

    async function request(params) {
        const query = new URLSearchParams(params);
        const response = await fetch(`/api/whatsapp/inbox.php?${query.toString()}`, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        let data;
        try {
            data = await response.json();
        } catch {
            throw new Error('The server returned an invalid inbox response.');
        }
        if (!response.ok || !data || data.success !== true) {
            throw new Error(data?.message || 'Inbox data could not be loaded.');
        }
        return data;
    }

    function formatDate(value, utc = false) {
        if (typeof value !== 'string' || !value) return 'Time unavailable';
        const normalized = value.includes('T') ? value : value.replace(' ', 'T');
        const date = new Date(utc && !/[zZ]|[+-][0-9]{2}:[0-9]{2}$/.test(normalized) ? `${normalized}Z` : normalized);
        if (Number.isNaN(date.getTime())) return 'Time unavailable';
        return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
    }

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function makeConversation(conversation) {
        const button = element('button', 'wa-inbox-conversation');
        button.type = 'button';
        button.dataset.sender = conversation.sender_wa_id;
        button.setAttribute('aria-pressed', conversation.sender_wa_id === state.selectedSender ? 'true' : 'false');
        const top = element('span', 'wa-inbox-conversation-top');
        const contact = element('span', 'wa-inbox-conversation-contact');
        contact.append(
            element(
                'strong',
                'wa-inbox-conversation-name',
                conversation.sender_name || `+${conversation.sender_wa_id}`
            ),
            element('span', 'wa-inbox-conversation-phone', `+${conversation.sender_wa_id}`)
        );
        top.append(
            contact,
            element(
                'time',
                'wa-inbox-conversation-time',
                formatDate(
                    conversation.provider_timestamp || conversation.received_at || conversation.last_message_at,
                    true
                )
            )
        );
        const preview = element(
            'span',
            'wa-inbox-conversation-preview',
            conversation.message_text || `${conversation.message_type || 'Message'} received`
        );
        const footer = element('span', 'wa-inbox-conversation-footer');
        footer.append(
            element('span', 'wa-inbox-type', String(conversation.message_type || 'message').replaceAll('_', ' '))
        );
        footer.append(element('span', 'wa-inbox-count', `${Number(conversation.message_count) || 0} inbound`));
        button.append(top, preview, footer);
        button.addEventListener('click', () => selectConversation(conversation));
        return button;
    }

    function renderConversations() {
        const query = (nodes.search.value || '').trim().toLocaleLowerCase();
        const visible = state.conversations.filter((conversation) => {
            const haystack =
                `${conversation.sender_name || ''} ${conversation.sender_wa_id || ''} ${conversation.message_text || ''}`.toLocaleLowerCase();
            return !query || haystack.includes(query);
        });
        listNode.replaceChildren();
        if (!visible.length) {
            listNode.append(
                element(
                    'p',
                    'wa-inbox-empty',
                    query
                        ? state.hasMoreConversations
                            ? 'No loaded conversations match. Load older conversations to search further.'
                            : 'No conversations match this search.'
                        : 'No inbound conversations have been received yet.'
                )
            );
        } else {
            visible.forEach((conversation) => listNode.append(makeConversation(conversation)));
        }
        if (query) {
            const matchLabel = visible.length === 1 ? 'match' : 'matches';
            nodes.count.textContent = `${visible.length} ${matchLabel} in ${state.conversations.length} loaded of ${state.totalConversations} conversations`;
        } else if (state.totalConversations > state.conversations.length) {
            nodes.count.textContent = `${state.conversations.length} of ${state.totalConversations} conversations loaded`;
        } else if (state.totalConversations === 0) {
            nodes.count.textContent = 'No conversations';
        } else {
            nodes.count.textContent =
                state.totalConversations === 1 ? '1 conversation' : `${state.totalConversations} conversations`;
        }
        nodes.moreConversations.hidden = !state.hasMoreConversations;
    }

    async function loadConversations({ append = false } = {}) {
        if (state.loadingConversations) return;
        state.loadingConversations = true;
        nodes.moreConversations.disabled = true;
        setAlert('');
        if (!append && state.conversations.length === 0) {
            listNode.replaceChildren(element('p', 'wa-inbox-empty', 'Loading conversations…'));
            nodes.count.textContent = 'Loading conversations…';
        }
        try {
            const params = { view: 'conversations', limit: '100' };
            if (append && state.conversationCursor) {
                params.before_at = state.conversationCursor.before_at;
                params.before_id = state.conversationCursor.before_id;
            } else {
                params.offset = append ? String(state.conversations.length) : '0';
            }
            const data = await request(params);
            const incoming = Array.isArray(data.conversations) ? data.conversations : [];
            state.conversations = append ? state.conversations.concat(incoming) : incoming;
            state.totalConversations =
                Number.isSafeInteger(data.total) && data.total >= 0 ? data.total : state.conversations.length;
            state.hasMoreConversations = data.has_more === true;
            state.conversationCursor =
                data.cursor && typeof data.cursor.before_at === 'string' && typeof data.cursor.before_id === 'string'
                    ? data.cursor
                    : null;
            renderConversations();
        } catch (error) {
            setAlert(error.message || 'WhatsApp inbox is unavailable.');
            if (!state.conversations.length) {
                listNode.replaceChildren(element('p', 'wa-inbox-empty', 'Conversations could not be loaded.'));
                nodes.count.textContent = 'Unavailable';
            }
        } finally {
            state.loadingConversations = false;
            nodes.moreConversations.disabled = false;
        }
    }

    function makeMessage(message) {
        const article = element('article', 'wa-inbox-message');
        const body = element('p', 'wa-inbox-message-body', message.message_text || 'Message content unavailable.');
        const meta = element('div', 'wa-inbox-message-meta');
        const type = String(message.message_type || 'message').replaceAll('_', ' ');
        meta.append(element('span', 'wa-inbox-type', type));
        const time = element('time', '', formatDate(message.provider_timestamp || message.received_at, true));
        meta.append(time);
        article.append(body, meta);
        return article;
    }

    function renderThread({ prepend = false, messages = [] } = {}) {
        if (!prepend) nodes.thread.replaceChildren();
        if (!messages.length && !state.thread.length) {
            nodes.thread.append(
                element('p', 'wa-inbox-thread-placeholder', 'No inbound messages are saved for this conversation yet.')
            );
            return;
        }
        const fragment = document.createDocumentFragment();
        messages.forEach((message) => fragment.append(makeMessage(message)));
        if (prepend) nodes.thread.insertBefore(fragment, nodes.thread.firstChild);
        else nodes.thread.append(fragment);
    }

    async function loadThread({ beforeId = '', prepend = false } = {}) {
        const sender = state.selectedSender;
        if (!sender) return;
        const requestId = ++state.threadRequest;
        setAlert('');
        if (!prepend) {
            state.thread = [];
            nodes.thread.replaceChildren(element('p', 'wa-inbox-thread-placeholder', 'Loading messages…'));
            nodes.olderMessages.hidden = true;
        } else {
            nodes.olderMessages.disabled = true;
        }
        try {
            const params = { view: 'messages', sender, limit: '100' };
            if (beforeId) params.before_id = String(beforeId);
            const data = await request(params);
            if (requestId !== state.threadRequest || sender !== state.selectedSender) return;
            const incoming = Array.isArray(data.messages) ? data.messages : [];
            state.thread = prepend ? incoming.concat(state.thread) : incoming;
            state.hasMoreMessages = data.has_more === true;
            nodes.olderMessages.hidden = !state.hasMoreMessages;
            renderThread({ prepend, messages: incoming });
        } catch (error) {
            if (requestId !== state.threadRequest) return;
            setAlert(error.message || 'Messages could not be loaded.');
            if (!prepend)
                nodes.thread.replaceChildren(
                    element('p', 'wa-inbox-thread-placeholder', 'Messages could not be loaded.')
                );
        } finally {
            if (requestId === state.threadRequest) nodes.olderMessages.disabled = false;
        }
    }

    function selectConversation(conversation) {
        state.selectedSender = String(conversation.sender_wa_id || '');
        state.thread = [];
        nodes.name.textContent = conversation.sender_name || `+${state.selectedSender}`;
        nodes.number.textContent = `+${state.selectedSender}`;
        nodes.openChat.href = `https://wa.me/${encodeURIComponent(state.selectedSender)}`;
        nodes.openChat.hidden = !/^[0-9]{8,16}$/.test(state.selectedSender);
        renderConversations();
        loadThread();
    }

    nodes.search.addEventListener('input', renderConversations);
    nodes.refresh.addEventListener('click', async () => {
        await loadConversations();
        if (state.selectedSender) await loadThread();
    });
    nodes.moreConversations.addEventListener('click', () => loadConversations({ append: true }));
    nodes.olderMessages.addEventListener('click', () => {
        const firstMessage = state.thread[0];
        if (firstMessage?.id) loadThread({ beforeId: firstMessage.id, prepend: true });
    });

    loadConversations();
})();
