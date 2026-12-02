(function () {
    if (window.__corechatShellBootstrapped) {
        return;
    }
    window.__corechatShellBootstrapped = true;

    const bootstrapUrl = 'router.php?view=corechat&action=bootstrap_state';
    const unreadUrl = 'router.php?view=corechat&action=unread_counters';
    const feedBaseUrl = 'router.php?view=corechat&action=feed';
    const topicDetailBaseUrl = 'router.php?view=corechat&action=topic_detail';
    const topicEventsBaseUrl = 'router.php?view=corechat&action=events_since';
    const messagePostUrl = 'router.php?view=corechat&action=message_post';
    const topicCreateUrl = 'router.php?view=corechat&action=topic_create';
    const topicRenameUrl = 'router.php?view=corechat&action=topic_rename';
    const topicArchiveUrl = 'router.php?view=corechat&action=topic_archive';
    const topicDeleteUrl = 'router.php?view=corechat&action=topic_delete';
    const topicFollowUrl = 'router.php?view=corechat&action=topic_follow';
    const topicStatusUrl = 'router.php?view=corechat&action=topic_status';
    const channelCreateUrl = 'router.php?view=corechat&action=channel_create';
    const channelRenameUrl = 'router.php?view=corechat&action=channel_rename';
    const channelArchiveUrl = 'router.php?view=corechat&action=channel_archive';
    const channelDeleteUrl = 'router.php?view=corechat&action=channel_delete';
    const columnLayoutStorageKey = 'corechat:column-layout:v1';
    const launcherPollIntervalMs = 45000;
    const launcherPollTimeoutMs = 12000;
    const launcherState = window.__corechatLauncherState || {
        initialized: false,
        inFlight: false,
        intervalId: null
    };
    window.__corechatLauncherState = launcherState;

    function safeJson(response) {
        return response.text().then(function (raw) {
            const text = String(raw || '').trim();
            try {
                return JSON.parse(text);
            } catch (error) {
                const start = text.indexOf('{');
                const end = text.lastIndexOf('}');
                if (start !== -1 && end !== -1 && end > start) {
                    try {
                        return JSON.parse(text.slice(start, end + 1));
                    } catch (_) {}
                }
                return {
                    ok: false,
                    error: 'Respuesta inválida del servidor.',
                    debug: text.slice(0, 300)
                };
            }
        });
    }

    function fetchJson(url, options) {
        const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        const timeoutId = controller ? window.setTimeout(function () {
            try { controller.abort(); } catch (_) {}
        }, launcherPollTimeoutMs) : null;
        const fetchOptions = options || {};
        return fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            cache: 'no-store',
            signal: controller ? controller.signal : undefined
        }).then(safeJson).finally(function () {
            if (timeoutId) {
                window.clearTimeout(timeoutId);
            }
        });
    }

    function postJson(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload || {})
        }).then(safeJson);
    }

    function mountLauncher(payload) {
        const launcher = document.querySelector('[data-corechat-launcher="1"]');
        if (!(launcher instanceof HTMLElement)) {
            return;
        }
        const badge = launcher.querySelector('[data-corechat-launcher-badge]');
        const unread = Number((payload && payload.unread_total) || 0);
        const mentions = Number((payload && payload.mention_total) || 0);
        launcher.dataset.corechatUnread = String(unread);
        launcher.dataset.corechatMentions = String(mentions);
        if (badge instanceof HTMLElement) {
            const total = mentions > 0 ? mentions : unread;
            badge.textContent = String(total);
            badge.hidden = total <= 0;
        }
    }

    function syncLauncherVisibility() {
        const launcher = document.querySelector('[data-corechat-launcher="1"]');
        const mainContent = document.getElementById('main-content');
        if (!(launcher instanceof HTMLElement)) {
            if (mainContent instanceof HTMLElement) {
                mainContent.classList.remove('corechat-host');
            }
            return;
        }
        const isCoreChatView = !!document.querySelector('[data-corechat-app="1"]');
        launcher.style.display = isCoreChatView ? 'none' : '';
        if (!isCoreChatView) {
            // HTMX puede desmontar la vista sin destruir Alpine; invalida su polling pendiente.
            window.__corechatActiveInstanceKey = '';
        }
        if (mainContent instanceof HTMLElement) {
            mainContent.classList.toggle('corechat-host', isCoreChatView);
        }
    }

    window.CoreChatLauncher = {
        refresh: function () {
            if (launcherState.inFlight) {
                return Promise.resolve(null);
            }
            launcherState.inFlight = true;
            return fetchJson(unreadUrl).then(function (payload) {
                if (payload && payload.ok) {
                    mountLauncher(payload.launcher || {});
                }
                syncLauncherVisibility();
                return payload;
            }).catch(function () {
                return null;
            }).finally(function () {
                launcherState.inFlight = false;
            });
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        if (launcherState.initialized) {
            syncLauncherVisibility();
            return;
        }
        launcherState.initialized = true;
        syncLauncherVisibility();
        window.CoreChatLauncher.refresh();
        launcherState.intervalId = window.setInterval(function () {
            window.CoreChatLauncher.refresh();
        }, launcherPollIntervalMs);
    });

    document.body.addEventListener('htmx:afterSwap', function () {
        syncLauncherVisibility();
    });

    function registerCoreChatApp() {
        if (!window.Alpine || typeof window.Alpine.data !== 'function') {
            return false;
        }
        window.Alpine.data('corechatApp', function (bootPayload = null, initialTopicPayload = null, initialFeedPayload = null) {
        let tiptapInstance = null;
        return {
            loading: false,
                channels: [],
                topics: [],
                messages: [],
                feedPosts: [],
                feedAllPosts: [],
                feedTags: [],
                feedPage: 1,
                feedHasMore: false,
                feedMode: false,
                feedLoading: false,
                composerMode: 'publication',
                publicationTitle: '',
                replyTargetTopicId: 0,
                replyTargetMessageId: 0,
                contextEntities: [],
                topicHashtags: [],
                relatedTopics: [],
                agents: [],
                launcher: {
                    unread_total: 0,
                    mention_total: 0,
                    active_topics_total: 0
                },
                viewer: {
                    id: 0,
                    group_id: 0,
                    is_admin: false
                },
                preferences: {
                    last_channel_id: 0,
                    last_topic_id: 0
                },
                permissions: {
                    can_create_channel: false
                },
                activeChannelId: 0,
                activeTopicId: 0,
                channelFilter: 'all',
                activeChannelTitle: '# corechat',
                activeTopicTitle: 'Fundación CoreChat',
                activeTopicMeta: null,
                paging: {
                    has_older: false,
                    before_message_id: null
                },
                latestEventId: 0,
                topicLoading: false,
                loadingOlderMessages: false,
                sending: false,
                creatingChannel: false,
                newChannelTitle: '',
                creatingTopicForChannelId: 0,
                newTopicTitle: '',
                newTopicAudienceScope: 'internal',
                newTopicClientId: 0,
                newTopicClientQuery: '',
                newTopicClientOptions: [],
                newTopicClientLookupTimer: null,
                editingChannelId: 0,
                editingChannelTitle: '',
                editingTopicId: 0,
                editingTopicTitle: '',
                composerExpanded: false,
                composerAutoCollapseLockedUntil: 0,
                editorReady: false,
                mediaDialogOpen: false,
                mediaDialogType: 'image',
                mediaDialogUrl: '',
                mediaDialogError: '',
                activeReadingMessageId: 0,
                readingFocusFrame: 0,
                pollTimer: null,
                eventsRequestInFlight: false,
                topicRequestToken: 0,
                readTimers: {},
                visibleReadObserver: null,
                lastCommittedReadMessageId: 0,
                columnLayout: {
                    channels: 240,
                    topics: 280,
                    rail: 256
                },
                columnResizeState: null,
                boundColumnResizeMove: null,
                boundColumnResizeEnd: null,
                instanceKey: '',
                composerState: {
                    json: { type: 'doc', content: [{ type: 'paragraph' }] },
                    html: '',
                    text: ''
                },
                tagFilter: {
                    active: false,
                    slug: '',
                    label: '',
                    scope: 'topic'
                },
                searchFilter: {
                    active: false,
                    query: '',
                    scope: 'topic'
                },
                searchInput: '',
                searchPanelOpen: false,
                init: function () {
                    const mainContent = document.getElementById('main-content');
                    if (mainContent) {
                        mainContent.classList.add('corechat-host');
                    }
                    if (this.pollTimer) {
                        window.clearInterval(this.pollTimer);
                        this.pollTimer = null;
                    }
                    this.teardownVisibleReadObserver();
                    if (this.editor && typeof this.editor.destroy === 'function') {
                        try { this.editor.destroy(); } catch (_) {}
                    }
                    this.editor = null;
                    this.editorReady = false;
                    this.instanceKey = `corechat-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
                    window.__corechatActiveInstanceKey = this.instanceKey;
                    this.loadColumnLayout();
                    this.applyColumnLayout();
                    syncLauncherVisibility();
                    if (bootPayload && bootPayload.ok) {
                        this.applyBootstrap(bootPayload);
                        this.initEditor();
                        this.startPolling();
                        if (initialFeedPayload && initialFeedPayload.ok) {
                            this.applyFeedPayload(initialFeedPayload);
                        } else if (this.activeChannelId > 0) {
                            this.loadChannelFeed(this.activeChannelId);
                        }
                        return;
                    }
                    this.loading = true;
                    fetchJson(bootstrapUrl).then((payload) => {
                        if (!payload || !payload.ok) {
                            this.loading = false;
                            return;
                        }
                        this.applyBootstrap(payload);
                        this.initEditor();
                        this.startPolling();
                        if (this.activeChannelId > 0) {
                            this.loadChannelFeed(this.activeChannelId);
                        }
                    }).catch(() => {
                        this.loading = false;
                    });
                },
                applyBootstrap: function (payload) {
                    this.viewer = payload.viewer || this.viewer;
                    this.channels = Array.isArray(payload.channels) ? payload.channels : [];
                    this.topics = Array.isArray(payload.topics) ? payload.topics : [];
                    this.launcher = payload.launcher || this.launcher;
                    this.preferences = payload.preferences || this.preferences;
                    this.permissions = payload.permissions || this.permissions;
                    this.activeChannelId = Number((payload.active_channel && payload.active_channel.id) || this.preferences.last_channel_id || 0);
                    this.activeTopicId = Number((payload.active_topic && payload.active_topic.id) || this.preferences.last_topic_id || 0);
                    this.activeTopicMeta = null;
                    this.feedPosts = [];
                    this.feedAllPosts = [];
                    this.feedTags = [];
                    this.feedPage = 1;
                    this.feedHasMore = false;
                    this.feedMode = false;
                    this.searchPanelOpen = false;
                    this.syncLabels();
                    mountLauncher(this.launcher);
                    this.applyColumnLayout();
                    this.loading = false;
                },
                applyFeedPayload: function (payload, append = false) {
                    this.feedMode = true;
                    const nextPosts = Array.isArray(payload && payload.feed) ? payload.feed : [];
                    this.feedAllPosts = append ? [...this.feedAllPosts, ...nextPosts] : nextPosts;
                    this.feedTags = Array.isArray(payload && payload.tags) ? payload.tags : this.feedTags;
                    this.feedPage = Number((payload && payload.paging && payload.paging.page) || 1);
                    this.feedHasMore = !!(payload && payload.paging && payload.paging.has_more);
                    this.feedLoading = false;
                    this.applyActiveFeedFilter();
                    if (!this.activeTopicId && this.feedMode && this.feedAllPosts.length > 0) {
                        this.activeTopicId = Number((this.feedAllPosts[0].topic && this.feedAllPosts[0].topic.id) || 0);
                    }
                    this.syncFeedMessages();
                    if (payload && payload.channel) {
                        this.activeChannelId = Number(payload.channel.id || this.activeChannelId || 0);
                        this.activeChannelTitle = payload.channel.slug ? '# ' + payload.channel.slug : this.activeChannelTitle;
                    }
                    this.syncLabels();
                    this.$nextTick(() => this.setupVisibleReadObserver());
                },
                syncFeedMessages: function () {
                    this.messages = this.feedPosts.reduce((all, post) => {
                        const publication = post && post.publication ? [post.publication] : [];
                        const replies = Array.isArray(post && post.replies) ? post.replies : [];
                        return all.concat(publication, replies);
                    }, []);
                },
                applyActiveFeedFilter: function () {
                    const tag = this.tagFilter && this.tagFilter.active ? String(this.tagFilter.slug || '').toLowerCase() : '';
                    const query = this.searchFilter && this.searchFilter.active ? String(this.searchFilter.query || '').toLowerCase() : '';
                    if (tag) {
                        this.feedPosts = this.feedAllPosts.filter((post) => {
                            const topicTags = Array.isArray(post && post.topic && post.topic.hashtags) ? post.topic.hashtags : [];
                            const messages = [post && post.publication, ...((post && post.replies) || [])].filter(Boolean);
                            return topicTags.some((item) => String(item.slug || '').toLowerCase() === tag)
                                || messages.some((message) => (message.hashtags || []).some((item) => String(item.slug || '').toLowerCase() === tag));
                        });
                        return;
                    }
                    if (query) {
                        this.feedPosts = this.feedAllPosts.filter((post) => {
                            const haystack = [post && post.topic && post.topic.title, post && post.publication && post.publication.body_text, ...((post && post.replies) || []).map((reply) => reply.body_text)].join(' ').toLowerCase();
                            return haystack.includes(query);
                        });
                        return;
                    }
                    this.feedPosts = this.feedAllPosts.slice();
                },
                appendFeedReply: function (message, topicId = 0) {
                    if (!message || !this.feedMode) {
                        return false;
                    }
                    const targetTopicId = Number(message.topic_id || topicId || this.activeTopicId || 0);
                    const post = this.feedAllPosts.find((item) => Number(item && item.topic && item.topic.id) === targetTopicId);
                    if (!post) {
                        return false;
                    }
                    const existingReplies = Array.isArray(post.replies) ? post.replies : [];
                    if (!existingReplies.some((item) => Number(item && item.id) === Number(message.id || 0))) {
                        post.replies = [...existingReplies, message];
                        post.reply_count = Number(post.reply_count || existingReplies.length) + 1;
                    }
                    this.applyActiveFeedFilter();
                    this.syncFeedMessages();
                    this.$nextTick(() => this.setupVisibleReadObserver());
                    return true;
                },
                captureFeedScrollPosition: function (topicId = 0) {
                    const viewport = this.getMessagesViewport();
                    if (!(viewport instanceof HTMLElement)) {
                        return null;
                    }
                    const targetTopicId = Number(topicId || this.activeTopicId || 0);
                    const node = targetTopicId > 0
                        ? viewport.querySelector('[data-feed-topic-id="' + targetTopicId + '"]')
                        : null;
                    const viewportRect = viewport.getBoundingClientRect();
                    const nodeRect = node instanceof HTMLElement ? node.getBoundingClientRect() : null;
                    return {
                        scrollTop: viewport.scrollTop,
                        topicId: targetTopicId,
                        anchorOffset: nodeRect ? nodeRect.top - viewportRect.top : null
                    };
                },
                restoreFeedScrollPosition: function (state) {
                    if (!state) {
                        return;
                    }
                    this.$nextTick(() => {
                        window.requestAnimationFrame(() => {
                            const viewport = this.getMessagesViewport();
                            if (!(viewport instanceof HTMLElement)) {
                                return;
                            }
                            const node = state.topicId > 0
                                ? viewport.querySelector('[data-feed-topic-id="' + state.topicId + '"]')
                                : null;
                            if (node instanceof HTMLElement && Number.isFinite(state.anchorOffset)) {
                                const viewportRect = viewport.getBoundingClientRect();
                                const currentOffset = node.getBoundingClientRect().top - viewportRect.top;
                                viewport.scrollTop += currentOffset - state.anchorOffset;
                            } else {
                                viewport.scrollTop = Number(state.scrollTop || 0);
                            }
                            this.scheduleReadingFocusUpdate();
                        });
                    });
                },
                loadColumnLayout: function () {
                    try {
                        const raw = window.localStorage ? window.localStorage.getItem(columnLayoutStorageKey) : '';
                        if (!raw) {
                            return;
                        }
                        const parsed = JSON.parse(raw);
                        if (!parsed || typeof parsed !== 'object') {
                            return;
                        }
                        this.columnLayout = {
                            channels: this.clampColumnWidth(parsed.channels, 'channels'),
                            topics: this.clampColumnWidth(parsed.topics, 'topics'),
                            rail: this.clampColumnWidth(parsed.rail, 'rail')
                        };
                    } catch (_) {}
                },
                persistColumnLayout: function () {
                    try {
                        if (!window.localStorage) {
                            return;
                        }
                        window.localStorage.setItem(columnLayoutStorageKey, JSON.stringify({
                            channels: this.columnLayout.channels,
                            topics: this.columnLayout.topics,
                            rail: this.columnLayout.rail
                        }));
                    } catch (_) {}
                },
                clampColumnWidth: function (value, columnKey) {
                    const numeric = Math.round(Number(value || 0));
                    if (columnKey === 'channels') {
                        return Math.max(180, Math.min(420, Number.isFinite(numeric) ? numeric : 240));
                    }
                    if (columnKey === 'rail') {
                        return Math.max(208, Math.min(440, Number.isFinite(numeric) ? numeric : 256));
                    }
                    return Math.max(220, Math.min(560, Number.isFinite(numeric) ? numeric : 280));
                },
                applyColumnLayout: function () {
                    const shell = this.$refs && this.$refs.shell instanceof HTMLElement
                        ? this.$refs.shell
                        : null;
                    if (!shell) {
                        return;
                    }
                    shell.style.setProperty('--corechat-col-channels', `${this.clampColumnWidth(this.columnLayout.channels, 'channels')}px`);
                   shell.style.setProperty('--corechat-col-topics', `${this.clampColumnWidth(this.columnLayout.topics, 'topics')}px`);
                    shell.style.setProperty('--corechat-col-rail', this.clampColumnWidth(this.columnLayout.rail, 'rail') + 'px');
                },
                getUserColor: function (name) {
                    if (!name) return '#6b7280'; // default gray
                    let hash = 0;
                    for (let i = 0; i < name.length; i++) {
                        hash = name.charCodeAt(i) + ((hash << 5) - hash);
                    }
                    // A curated list of pastel/bright colors for users
                    const colors = [
                        '#ef4444', '#f97316', '#f59e0b', '#84cc16', 
                        '#10b981', '#14b8a6', '#06b6d4', '#3b82f6', 
                        '#6366f1', '#8b5cf6', '#d946ef', '#f43f5e'
                    ];
                    return colors[Math.abs(hash) % colors.length];
                },
                isPublicationRoot: function (message) {
                    return Number(message && message.message_seq ? message.message_seq : 0) === 1;
                },
                applyTopicPayload: function (payload) {
                    this.feedMode = false;
                    this.teardownVisibleReadObserver();
                    this.messages = Array.isArray(payload.messages) ? payload.messages : [];
                    this.contextEntities = Array.isArray(payload.context_entities) ? payload.context_entities : [];
                    this.topicHashtags = Array.isArray(payload.hashtags) ? payload.hashtags : [];
                    this.relatedTopics = Array.isArray(payload.related_topics) ? payload.related_topics : [];
                    this.agents = Array.isArray(payload.agents) ? payload.agents : [];
                    this.activeTopicMeta = payload.topic || null;
                    this.paging = payload && payload.paging ? {
                        has_older: !!payload.paging.has_older,
                        before_message_id: payload.paging.before_message_id ? Number(payload.paging.before_message_id) : null
                    } : { has_older: false, before_message_id: null };
                    this.tagFilter = payload && payload.tag_filter ? {
                        active: !!payload.tag_filter.active,
                        slug: String(payload.tag_filter.slug || ''),
                        label: String(payload.tag_filter.label || ''),
                        scope: ['topic', 'channel', 'global'].includes(String(payload.tag_filter.scope || 'topic')) ? String(payload.tag_filter.scope || 'topic') : 'topic'
                    } : { active: false, slug: '', label: '', scope: 'topic' };
                    this.searchFilter = payload && payload.search_filter ? {
                        active: !!payload.search_filter.active,
                        query: String(payload.search_filter.query || ''),
                        scope: ['topic', 'channel', 'global'].includes(String(payload.search_filter.scope || 'topic')) ? String(payload.search_filter.scope || 'topic') : 'topic'
                    } : { active: false, query: '', scope: 'topic' };
                    this.searchInput = this.searchFilter.active ? this.searchFilter.query : '';
                    this.activeTopicTitle = payload.topic && payload.topic.title ? payload.topic.title : this.activeTopicTitle;
                    this.activeChannelTitle = payload.channel && payload.channel.slug ? '# ' + payload.channel.slug : this.activeChannelTitle;
                    this.latestEventId = Number((payload.topic && payload.topic.latest_event_id) || 0);
                    this.lastCommittedReadMessageId = Number((payload.topic && payload.topic.last_read_message_id) || 0);
                    this.topicLoading = false;
                    this.$nextTick(() => {
                        this.restoreTopicScrollPosition();
                        this.setupVisibleReadObserver();
                        this.scheduleReadingFocusUpdate();
                    });
                },
                destroyEditor: function () {
                    if (tiptapInstance && typeof tiptapInstance.destroy === 'function') {
                        try { tiptapInstance.destroy(); } catch (_) {}
                    }
                    tiptapInstance = null;
                    this.editorReady = false;
                },
                initEditor: function () {
                    if (this.editorReady) {
                        return;
                    }
                    if (!window.CoreChatEditor) {
                        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
                            window.CRMAssetLoader.load('corechatEditor').then(() => this.initEditor()).catch(() => {
                                this.notify('error', 'No se pudo cargar el editor de CoreChat.');
                            });
                        }
                        return;
                    }
                    const mountTarget = document.getElementById('corechat-editor');
                    if (!(mountTarget instanceof HTMLElement)) {
                        return;
                    }
                    tiptapInstance = window.CoreChatEditor.mount({
                        element: mountTarget,
                        placeholder: 'Escribe un mensaje. Usa @ para citar y añade imagen o YouTube por enlace.',
                        onUpdate: (payload) => {
                            this.composerState = payload;
                        },
                        onSubmit: () => this.sendMessage(),
                        onEscape: () => this.collapseComposer('escape')
                    });
                    this.editor = tiptapInstance;
                    this.editorReady = !!tiptapInstance;
                },
                runEditorCommand: function (callback) {
                    if (!tiptapInstance || typeof callback !== 'function') {
                        return;
                    }
                    const instance = tiptapInstance;
                    window.requestAnimationFrame(() => {
                        if (!instance || instance !== tiptapInstance) {
                            return;
                        }
                        if (instance.isDestroyed || !instance.view) {
                            return;
                        }
                        try {
                            callback(instance);
                        } catch (error) {
                            console.warn('[corechat] editor command failed:', error);
                        }
                    });
                },
                expandComposer: function () {
                    this.composerExpanded = true;
                    this.composerAutoCollapseLockedUntil = Date.now() + 500;
                    this.$nextTick(() => {
                        if (tiptapInstance && typeof tiptapInstance.chain === 'function') {
                            tiptapInstance.chain().focus('end').run();
                        }
                        window.requestAnimationFrame(() => {
                            this.scrollMessagesToBottom(true);
                        });
                    });
                },
                closeComposer: function (reason = 'close') {
                    if (this.mediaDialogOpen) {
                        this.closeMediaDialog();
                        return;
                    }
                    this.composerExpanded = false;
                    this.composerMode = 'publication';
                    this.publicationTitle = '';
                    this.replyTargetTopicId = 0;
                    this.replyTargetMessageId = 0;
                    this.resetComposerEditor(false);
                    this.composerAutoCollapseLockedUntil = 0;
                },
                collapseComposer: function (reason) {
                    this.closeComposer(reason || 'close');
                },
                onMessagesScroll: function () {
                    this.scheduleReadingFocusUpdate();
                },
                scheduleReadingFocusUpdate: function () {
                    if (this.readingFocusFrame) {
                        window.cancelAnimationFrame(this.readingFocusFrame);
                    }
                    this.readingFocusFrame = window.requestAnimationFrame(() => {
                        this.readingFocusFrame = 0;
                        this.updateReadingFocus();
                    });
                },
                updateReadingFocus: function () {
                    const viewport = this.getMessagesViewport();
                    if (!(viewport instanceof HTMLElement)) {
                        this.activeReadingMessageId = 0;
                        return;
                    }
                    const messageNodes = Array.from(viewport.querySelectorAll('[data-message-id]'));
                    if (messageNodes.length === 0) {
                        this.activeReadingMessageId = 0;
                        return;
                    }
                    const viewportRect = viewport.getBoundingClientRect();
                    const anchorY = viewportRect.top + Math.min(viewportRect.height * 0.36, 220);
                    let bestId = 0;
                    let bestDistance = Number.POSITIVE_INFINITY;

                    messageNodes.forEach((node) => {
                        if (!(node instanceof HTMLElement)) {
                            return;
                        }
                        const rect = node.getBoundingClientRect();
                        const visibleTop = Math.max(rect.top, viewportRect.top);
                        const visibleBottom = Math.min(rect.bottom, viewportRect.bottom);
                        const visibleHeight = visibleBottom - visibleTop;
                        if (visibleHeight <= 12) {
                            return;
                        }
                        const targetY = Math.min(Math.max(anchorY, rect.top), rect.bottom);
                        const distance = Math.abs(targetY - anchorY);
                        if (distance < bestDistance) {
                            bestDistance = distance;
                            bestId = Number(node.dataset.messageId || 0);
                        }
                    });

                    this.activeReadingMessageId = bestId > 0 ? bestId : 0;
                },
                openMediaDialog: function (type) {
                    this.composerExpanded = true;
                    this.composerAutoCollapseLockedUntil = Date.now() + 500;
                    this.mediaDialogType = type === 'youtube' ? 'youtube' : 'image';
                    this.mediaDialogOpen = true;
                    this.mediaDialogUrl = '';
                    this.mediaDialogError = '';
                    this.$nextTick(() => {
                        const target = this.$refs && this.$refs.mediaUrlInput;
                        if (target && typeof target.focus === 'function') {
                            target.focus();
                            if (typeof target.select === 'function') {
                                target.select();
                            }
                        }
                    });
                },
                closeMediaDialog: function () {
                    this.mediaDialogOpen = false;
                    this.mediaDialogUrl = '';
                    this.mediaDialogError = '';
                    this.$nextTick(() => {
                        if (tiptapInstance && typeof tiptapInstance.chain === 'function') {
                            tiptapInstance.chain().focus('end').run();
                        }
                    });
                },
                submitMediaDialog: function () {
                    const type = this.mediaDialogType === 'youtube' ? 'youtube' : 'image';
                    const rawUrl = String(this.mediaDialogUrl || '').trim();
                    if (!rawUrl) {
                        this.mediaDialogError = type === 'youtube' ? 'Introduce una URL de YouTube.' : 'Introduce la URL directa de la imagen.';
                        return;
                    }
                    if (!window.CoreChatEditor) {
                        this.mediaDialogError = 'El editor no está disponible.';
                        return;
                    }

                    if (type === 'image') {
                        const normalizedImageUrl = typeof window.CoreChatEditor.validateRemoteImageUrl === 'function'
                            ? window.CoreChatEditor.validateRemoteImageUrl(rawUrl)
                            : '';
                        if (!normalizedImageUrl) {
                            this.mediaDialogError = 'La imagen debe ser un enlace directo http/https a .png, .jpg, .jpeg, .gif, .webp o .avif.';
                            return;
                        }
                        this.runEditorCommand((editor) => editor.chain().focus('end').insertRemoteImage(normalizedImageUrl).run());
                    } else {
                        const youtube = typeof window.CoreChatEditor.validateYoutubeUrl === 'function'
                            ? window.CoreChatEditor.validateYoutubeUrl(rawUrl)
                            : null;
                        if (!youtube || !youtube.watchUrl) {
                            this.mediaDialogError = 'La URL no corresponde a un video válido de YouTube.';
                            return;
                        }
                        this.runEditorCommand((editor) => editor.chain().focus('end').insertYoutubeEmbed(youtube.watchUrl).run());
                    }

                    this.closeMediaDialog();
                },
                quoteMessage: function(id) {
                    const msg = this.messages.find(m => m.id === id);
                    if (!msg) return;
                    if (this.feedMode) {
                        this.composerMode = 'reply';
                        this.replyTargetTopicId = Number(msg.topic_id || this.activeTopicId || 0);
                        this.replyTargetMessageId = Number(msg.id || 0);
                    }
                    this.composerExpanded = true;
                    this.composerAutoCollapseLockedUntil = Date.now() + 500;
                    if (tiptapInstance) {
                        const actorName = msg.actor && msg.actor.name ? msg.actor.name : 'Usuario';
                        let textToQuote = '';
                        if (msg.body_html) {
                            const tmp = document.createElement('div');
                            tmp.innerHTML = msg.body_html;
                            textToQuote = tmp.innerText || tmp.textContent || '';
                        }
                        textToQuote = textToQuote.trim();
                        this.$nextTick(() => {
                            try {
                                tiptapInstance.chain()
                                    .focus('end')
                                    .insertContent(`<blockquote><strong>${actorName}</strong>: ${textToQuote}</blockquote><p></p>`)
                                    .run();
                            } catch (e) {
                                console.warn('[corechat] Editor transaction error', e);
                                this.runEditorCommand((instance) => {
                                    instance.commands.insertContent(`<blockquote><strong>${actorName}</strong>: ${textToQuote}</blockquote><p></p>`);
                                    instance.commands.focus('end');
                                });
                            }
                        });
                    }
                },
                teardownVisibleReadObserver: function () {
                    if (this.visibleReadObserver && typeof this.visibleReadObserver.disconnect === 'function') {
                        try {
                            this.visibleReadObserver.disconnect();
                        } catch (_) {}
                    }
                    this.visibleReadObserver = null;
                    Object.keys(this.readTimers || {}).forEach((id) => {
                        window.clearTimeout(this.readTimers[id]);
                    });
                    this.readTimers = {};
                },
                setupVisibleReadObserver: function () {
                    this.teardownVisibleReadObserver();
                    if ((this.tagFilter && this.tagFilter.active) || (this.searchFilter && this.searchFilter.active)) {
                        return;
                    }
                    const viewport = this.getMessagesViewport();
                    if (!(viewport instanceof HTMLElement)) {
                        return;
                    }
                    const messageNodes = Array.from(viewport.querySelectorAll('[data-message-id]'));
                    if (messageNodes.length === 0) {
                        return;
                    }
                    if (typeof window.IntersectionObserver !== 'function') {
                        return;
                    }
                    this.visibleReadObserver = new window.IntersectionObserver((entries) => {
                        entries.forEach((entry) => {
                            const target = entry.target;
                            if (!(target instanceof HTMLElement)) {
                                return;
                            }
                            const messageId = Number(target.dataset.messageId || 0);
                            if (messageId <= 0) {
                                return;
                            }
                            if (entry.isIntersecting && entry.intersectionRatio >= 0.66) {
                                this.queueVisibleRead(messageId);
                                return;
                            }
                            this.cancelVisibleRead(messageId);
                        });
                    }, {
                        root: viewport,
                        threshold: [0.66]
                    });
                    messageNodes.forEach((node) => {
                        this.visibleReadObserver.observe(node);
                    });
                },
                startPublication: function () {
                    if (!this.activeChannelId || !this.canCreateTopic(this.getActiveChannel())) {
                        this.notify('error', 'No tienes permiso para publicar en este canal.');
                        return;
                    }
                    this.composerMode = 'publication';
                    this.replyTargetTopicId = 0;
                    this.replyTargetMessageId = 0;
                    this.expandComposer();
                },
                startFeedReply: function (topicId, messageId = 0) {
                    const nextTopicId = Number(topicId || 0);
                    if (nextTopicId <= 0) {
                        return;
                    }
                    this.composerMode = 'reply';
                    this.replyTargetTopicId = nextTopicId;
                    this.replyTargetMessageId = Number(messageId || 0);
                    this.activeTopicId = nextTopicId;
                    this.syncLabels();
                    this.expandComposer();
                },
                queueVisibleRead: function (messageId) {
                    const targetId = Number(messageId || 0);
                    if (targetId <= 0 || this.readTimers[targetId]) {
                        return;
                    }
                    const message = (Array.isArray(this.messages) ? this.messages : []).find((item) => Number(item.id || 0) === targetId);
                    if (!message || !message.meta || !message.meta.is_unread || message.meta.is_own) {
                        return;
                    }
                    this.readTimers[targetId] = window.setTimeout(() => {
                        delete this.readTimers[targetId];
                        this.markMessagesReadThrough(targetId);
                    }, 900);
                },
                cancelVisibleRead: function (messageId) {
                    const targetId = Number(messageId || 0);
                    if (!targetId || !this.readTimers[targetId]) {
                        return;
                    }
                    window.clearTimeout(this.readTimers[targetId]);
                    delete this.readTimers[targetId];
                },
                markMessagesReadThrough: function (messageId) {
                    const targetId = Number(messageId || 0);
                    if (!this.activeTopicId || targetId <= 0 || targetId <= Number(this.lastCommittedReadMessageId || 0)) {
                        return;
                    }
                    const viewerId = Number((this.viewer && this.viewer.id) || 0);
                    let unreadDelta = 0;
                    let mentionDelta = 0;
                    this.messages = (Array.isArray(this.messages) ? this.messages : []).map((message) => {
                        const currentId = Number((message && message.id) || 0);
                        if (!message || !message.meta || !message.meta.is_unread || currentId <= 0 || currentId > targetId) {
                            return message;
                        }
                        unreadDelta += 1;
                        if (viewerId > 0 && Array.isArray(message.mentions) && message.mentions.some((mention) => {
                            return String((mention && mention.type) || '') === 'user'
                                && Number((mention && mention.mentioned_user_id) || 0) === viewerId;
                        })) {
                            mentionDelta += 1;
                        }
                        message.meta.is_unread = false;
                        return message;
                    });
                    if (unreadDelta <= 0) {
                        return;
                    }
                    this.lastCommittedReadMessageId = targetId;
                    const topic = this.getActiveTopic();
                    if (topic) {
                        topic.unread_count = Math.max(0, Number(topic.unread_count || 0) - unreadDelta);
                        topic.mention_count = Math.max(0, Number(topic.mention_count || 0) - mentionDelta);
                    }
                    if (this.activeTopicMeta) {
                        this.activeTopicMeta.unread_count = Math.max(0, Number(this.activeTopicMeta.unread_count || 0) - unreadDelta);
                        this.activeTopicMeta.mention_count = Math.max(0, Number(this.activeTopicMeta.mention_count || 0) - mentionDelta);
                        this.activeTopicMeta.last_read_message_id = Math.max(Number(this.activeTopicMeta.last_read_message_id || 0), targetId);
                    }
                    const channel = this.getActiveChannel();
                    if (channel) {
                        channel.unread_count = Math.max(0, Number(channel.unread_count || 0) - unreadDelta);
                        channel.mention_count = Math.max(0, Number(channel.mention_count || 0) - mentionDelta);
                    }
                    if (this.launcher) {
                        this.launcher.unread_total = Math.max(0, Number(this.launcher.unread_total || 0) - unreadDelta);
                        this.launcher.mention_total = Math.max(0, Number(this.launcher.mention_total || 0) - mentionDelta);
                    }
                    postJson('router.php?view=corechat&action=message_read', { message_id: targetId }).then((payload) => {
                        if (payload && payload.ok && payload.launcher) {
                            this.launcher = payload.launcher;
                        }
                        if (window.CoreChatLauncher && typeof window.CoreChatLauncher.refresh === 'function') {
                            window.CoreChatLauncher.refresh();
                        }
                    }).catch(() => {});
                },
                isToolbarActive: function (type) {
                    if (!tiptapInstance) {
                        return false;
                    }
                    if (type === 'bold') {
                        return !!tiptapInstance.isActive && tiptapInstance.isActive('bold');
                    }
                    if (type === 'italic') {
                        return !!tiptapInstance.isActive && tiptapInstance.isActive('italic');
                    }
                    if (type === 'bulletList') {
                        return !!tiptapInstance.isActive && tiptapInstance.isActive('bulletList');
                    }
                    if (type === 'codeBlock') {
                        return !!tiptapInstance.isActive && tiptapInstance.isActive('codeBlock');
                    }
                    return false;
                },
                toggleBold: function () {
                    this.runEditorCommand((editor) => editor.chain().focus().toggleBold().run());
                },
                toggleItalic: function () {
                    this.runEditorCommand((editor) => editor.chain().focus().toggleItalic().run());
                },
                toggleBulletList: function () {
                    this.runEditorCommand((editor) => editor.chain().focus().toggleBulletList().run());
                },
                toggleCodeBlock: function () {
                    this.runEditorCommand((editor) => editor.chain().focus().toggleCodeBlock().run());
                },
                insertMentionTrigger: function () {
                    this.runEditorCommand((editor) => editor.chain().focus().insertContent('@').run());
                },
                notify: function (type, message) {
                    if (window.CorePines && typeof window.CorePines.toast === 'function') {
                        window.CorePines.toast({ type: type, message: message });
                        return;
                    }
                    if (type === 'error') {
                        window.alert(message);
                    }
                },
                isAdmin: function () {
                    return !!(this.viewer && this.viewer.is_admin);
                },
                visibleChannels: function () {
                    const filter = String(this.channelFilter || 'all');
                    if (filter === 'all') {
                        return this.channels;
                    }
                    return (this.channels || []).filter((channel) => String((channel && channel.channel_kind) || '') === filter);
                },
                setChannelFilter: function (filter) {
                    this.channelFilter = ['all', 'team', 'client'].includes(String(filter)) ? String(filter) : 'all';
                },
                getFollowModeLabel: function (followMode) {
                    const value = String(followMode || 'watching');
                    if (value === 'participating') return 'participando';
                    if (value === 'muted') return 'silenciado';
                    return 'siguiendo';
                },
                getTopicStatusLabel: function (status) {
                    const value = String(status || 'open');
                    if (value === 'resolved') return 'Resuelto';
                    if (value === 'archived') return 'Archivado';
                    return 'Abierto';
                },
                normalizeClientLookupItem: function (item) {
                    const rawLabel = String((item && item.label) || '').trim();
                    const labelParts = rawLabel.split('·');
                    const resolvedName = labelParts.length > 1 ? labelParts.slice(1).join('·').trim() : rawLabel;
                    return {
                        id: Number((item && item.entity_id) || 0),
                        name: resolvedName || rawLabel || ('Cliente #' + String((item && item.entity_id) || '')),
                        subtitle: String((item && item.subtitle) || '').trim()
                    };
                },
                getActiveChannel: function () {
                    return this.channels.find((item) => Number(item.id) === Number(this.activeChannelId)) || null;
                },
                getActiveTopic: function () {
                    return this.topics.find((item) => Number(item.id) === Number(this.activeTopicId)) || null;
                },
                canCreateChannel: function () {
                    return !!(this.permissions && this.permissions.can_create_channel);
                },
                canCreateTopic: function (channel) {
                    return !!(channel && channel.permissions && channel.permissions.can_create_topic);
                },
                canManageChannel: function (channel) {
                    return !!(channel && channel.permissions && channel.permissions.can_manage);
                },
                canManageTopic: function (topic) {
                    const permissions = topic && topic.permissions ? topic.permissions : (this.activeTopicMeta && this.activeTopicMeta.permissions ? this.activeTopicMeta.permissions : null);
                    return !!(permissions && permissions.can_manage);
                },
                startColumnResize: function (columnKey, event) {
                    const shell = this.$refs && this.$refs.shell instanceof HTMLElement
                        ? this.$refs.shell
                        : null;
                    if (!shell || window.innerWidth <= 1024) {
                        return;
                    }
                    const pointerId = event && Number.isFinite(event.pointerId) ? event.pointerId : null;
                    if (event && event.target && typeof event.target.setPointerCapture === 'function' && pointerId !== null) {
                        try { event.target.setPointerCapture(pointerId); } catch (_) {}
                    }
                    this.columnResizeState = {
                        key: ['topics', 'rail'].includes(columnKey) ? columnKey : 'channels',
                        shellWidth: shell.clientWidth,
                        startX: Number(event.clientX || 0),
                        channels: this.clampColumnWidth(this.columnLayout.channels, 'channels'),
                        topics: this.clampColumnWidth(this.columnLayout.topics, 'topics'),
                        rail: this.clampColumnWidth(this.columnLayout.rail, 'rail')
                    };
                    shell.classList.add('is-resizing');
                    this.boundColumnResizeMove = this.onColumnResizeMove.bind(this);
                    this.boundColumnResizeEnd = this.stopColumnResize.bind(this);
                    window.addEventListener('pointermove', this.boundColumnResizeMove);
                    window.addEventListener('pointerup', this.boundColumnResizeEnd);
                    window.addEventListener('pointercancel', this.boundColumnResizeEnd);
                },
                onColumnResizeMove: function (event) {
                    if (!this.columnResizeState) {
                        return;
                    }
                    const deltaX = Number(event.clientX || 0) - Number(this.columnResizeState.startX || 0);
                    const shellWidth = Number(this.columnResizeState.shellWidth || 0);
                    const baseChannels = Number(this.columnResizeState.channels || 240);
                    const baseTopics = Number(this.columnResizeState.topics || 280);
                    const baseRail = Number(this.columnResizeState.rail || 256);
                    if (this.columnResizeState.key === 'channels') {
                        const nextChannels = this.clampColumnWidth(baseChannels + deltaX, 'channels');
                        const maxChannels = Math.max(180, shellWidth - baseTopics - 320);
                        this.columnLayout.channels = Math.min(nextChannels, maxChannels);
                    } else if (this.columnResizeState.key === 'topics') {
                        const nextTopics = this.clampColumnWidth(baseTopics + deltaX, 'topics');
                        const maxTopics = Math.max(220, shellWidth - this.columnLayout.channels - 320);
                        this.columnLayout.topics = Math.min(nextTopics, maxTopics);
                    } else {
                        const nextRail = this.clampColumnWidth(baseRail - deltaX, 'rail');
                        const maxRail = Math.max(208, shellWidth - this.columnLayout.channels - 420);
                        this.columnLayout.rail = Math.min(nextRail, maxRail);
                    }
                    this.applyColumnLayout();
                },
                stopColumnResize: function () {
                    const shell = this.$refs && this.$refs.shell instanceof HTMLElement
                        ? this.$refs.shell
                        : null;
                    if (shell) {
                        shell.classList.remove('is-resizing');
                    }
                    if (this.boundColumnResizeMove) {
                        window.removeEventListener('pointermove', this.boundColumnResizeMove);
                    }
                    if (this.boundColumnResizeEnd) {
                        window.removeEventListener('pointerup', this.boundColumnResizeEnd);
                        window.removeEventListener('pointercancel', this.boundColumnResizeEnd);
                    }
                    this.boundColumnResizeMove = null;
                    this.boundColumnResizeEnd = null;
                    this.columnResizeState = null;
                    this.columnLayout.channels = this.clampColumnWidth(this.columnLayout.channels, 'channels');
                    this.columnLayout.topics = this.clampColumnWidth(this.columnLayout.topics, 'topics');
                    this.columnLayout.rail = this.clampColumnWidth(this.columnLayout.rail, 'rail');
                    this.applyColumnLayout();
                    this.persistColumnLayout();
                },
                mountTopicCreationControls: function () {
                    const root = this.$refs && this.$refs.topicCreateForm instanceof HTMLElement
                        ? this.$refs.topicCreateForm
                        : null;
                    if (!root || !window.CoreSelect || typeof window.CoreSelect.mount !== 'function') {
                        return;
                    }
                    window.requestAnimationFrame(() => {
                        window.CoreSelect.mount(root);
                    });
                },
                onNewTopicAudienceScopeChange: function () {
                    if (String(this.newTopicAudienceScope || 'internal') !== 'client_shared') {
                        this.clearNewTopicClientSelection();
                    }
                },
                clearNewTopicClientSelection: function () {
                    this.newTopicClientId = 0;
                    this.newTopicClientQuery = '';
                    this.newTopicClientOptions = [];
                    if (this.newTopicClientLookupTimer) {
                        window.clearTimeout(this.newTopicClientLookupTimer);
                        this.newTopicClientLookupTimer = null;
                    }
                },
                lookupNewTopicClients: function () {
                    if (String(this.newTopicAudienceScope || 'internal') !== 'client_shared') {
                        return;
                    }
                    if (this.newTopicClientLookupTimer) {
                        window.clearTimeout(this.newTopicClientLookupTimer);
                    }
                    const query = String(this.newTopicClientQuery || '').trim();
                    if (query === '') {
                        this.newTopicClientOptions = [];
                        this.newTopicClientId = 0;
                        return;
                    }
                    this.newTopicClientId = 0;
                    this.newTopicClientLookupTimer = window.setTimeout(() => {
                        fetchJson(`router.php?view=corechat&action=mention_lookup&q=${encodeURIComponent(query)}`).then((payload) => {
                            const items = Array.isArray(payload && payload.items) ? payload.items : [];
                            this.newTopicClientOptions = items
                                .filter((item) => String((item && item.entity_type) || '') === 'client')
                                .map((item) => this.normalizeClientLookupItem(item))
                                .filter((item) => item.id > 0);
                        }).catch(() => {
                            this.newTopicClientOptions = [];
                        });
                    }, 180);
                },
                selectNewTopicClient: function (option) {
                    this.newTopicClientId = Number((option && option.id) || 0);
                    this.newTopicClientQuery = String((option && option.name) || '').trim();
                    this.newTopicClientOptions = [];
                },
                refreshWorkspace: function (options = {}) {
                    const channelId = Number(options.channelId || 0);
                    const topicId = Number(options.topicId || 0);
                    let url = bootstrapUrl;
                    const params = new URLSearchParams();
                    if (channelId > 0) {
                        params.set('channel_id', String(channelId));
                    }
                    if (topicId > 0) {
                        params.set('topic_id', String(topicId));
                    }
                    if (params.toString() !== '') {
                        url += `&${params.toString()}`;
                    }
                    return fetchJson(url).then((payload) => {
                        if (!payload || !payload.ok) {
                            return payload;
                        }
                        this.applyBootstrap(payload);
                        if (this.activeChannelId > 0) {
                            this.loadChannelFeed(this.activeChannelId);
                        } else {
                            this.messages = [];
                            this.feedPosts = [];
                            this.activeTopicMeta = null;
                            this.topicLoading = false;
                        }
                        return payload;
                    });
                },
                syncLabels: function () {
                    const activeChannel = this.channels.find((item) => Number(item.id) === Number(this.activeChannelId));
                    const activeTopic = this.topics.find((item) => Number(item.id) === Number(this.activeTopicId));
                    this.activeChannelTitle = activeChannel ? '# ' + (activeChannel.slug || activeChannel.name || 'corechat') : '# corechat';
                    this.activeTopicTitle = activeTopic ? (activeTopic.title || 'Topic activo') : 'Fundación CoreChat';
                },
                selectChannel: function (channelId) {
                    this.teardownVisibleReadObserver();
                    this.activeChannelId = Number(channelId || 0);
                    this.activeTopicId = 0;
                    this.topics = [];
                    this.messages = [];
                    this.feedPosts = [];
                    this.feedAllPosts = [];
                    this.feedTags = [];
                    this.feedPage = 1;
                    this.feedHasMore = false;
                    this.tagFilter = { active: false, slug: '', label: '', scope: 'channel' };
                    this.searchFilter = { active: false, query: '', scope: 'channel' };
                    this.searchInput = '';
                    this.activeTopicMeta = null;
                    this.paging = { has_older: false, before_message_id: null };
                    this.syncLabels();
                    this.refreshWorkspace({ channelId: this.activeChannelId });
                },
                selectTopic: function (topicId) {
                    this.activeTopicId = Number(topicId || 0);
                    this.tagFilter = { active: false, slug: '', label: '', scope: 'topic' };
                    this.searchFilter = { active: false, query: '', scope: 'topic' };
                    this.searchInput = '';
                    this.relatedTopics = [];
                    this.paging = { has_older: false, before_message_id: null };
                    this.syncLabels();
                    this.scrollToFeedTopic(this.activeTopicId);
                },
                loadChannelFeed: function (channelId, append = false, scrollState = null) {
                    const nextChannelId = Number(channelId || 0);
                    if (nextChannelId <= 0) {
                        this.feedPosts = [];
                        this.feedAllPosts = [];
                        this.messages = [];
                        return;
                    }
                    this.feedLoading = true;
                    const page = append ? Number(this.feedPage || 1) + 1 : 1;
                    fetchJson(`${feedBaseUrl}&channel_id=${encodeURIComponent(nextChannelId)}&page=${encodeURIComponent(page)}`).then((payload) => {
                        if (nextChannelId !== Number(this.activeChannelId)) {
                            return;
                        }
                        if (!payload || !payload.ok) {
                            this.feedLoading = false;
                            this.notify('error', (payload && payload.error) ? payload.error : 'No se pudo cargar el feed.');
                            return;
                        }
                        this.applyFeedPayload(payload, append);
                        if (scrollState) {
                            this.restoreFeedScrollPosition(scrollState);
                        }
                    }).catch(() => {
                        this.feedLoading = false;
                        this.notify('error', 'Falló la comunicación con el feed.');
                    });
                },
                loadMoreFeed: function () {
                    if (this.feedLoading || !this.feedHasMore || !this.activeChannelId) {
                        return;
                    }
                    this.loadChannelFeed(this.activeChannelId, true);
                },
                scrollToFeedTopic: function (topicId) {
                    const targetId = Number(topicId || 0);
                    if (targetId <= 0) {
                        return;
                    }
                    this.$nextTick(() => {
                        const viewport = this.getMessagesViewport();
                        const node = viewport ? viewport.querySelector(`[data-feed-topic-id="${targetId}"]`) : null;
                        if (node instanceof HTMLElement) {
                            node.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    });
                },
                openChannelContextMenu: function(e, channel) {
                    if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
                    const items = [];
                    if (this.canCreateTopic(channel)) {
                        items.push({
                            label: 'Nuevo topic',
                            onClick: () => {
                                this.activeChannelId = Number(channel.id || 0);
                                this.startCreateTopic();
                            }
                        });
                    }
                    if (this.canManageChannel(channel)) {
                        if (items.length > 0) {
                            items.push({ separator: true });
                        }
                        items.push({ label: 'Renombrar canal', onClick: () => this.startRenameChannel(channel) });
                        items.push({ label: 'Archivar canal', onClick: () => this.archiveChannel(channel.id) });
                        items.push({ label: 'Eliminar canal', danger: true, onClick: () => this.deleteChannel(channel.id) });
                    }
                    if (items.length > 0) {
                        window.CorePines.openContextMenu({ x: e.clientX, y: e.clientY, items: items });
                    }
                },
                openTopicContextMenu: function(e, topic) {
                    if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
                    const items = [];
                    items.push({ label: 'Seguir topic', onClick: () => this.setTopicFollowMode(topic.id, 'watching') });
                    items.push({ label: 'Participar', onClick: () => this.setTopicFollowMode(topic.id, 'participating') });
                    items.push({ label: 'Silenciar', onClick: () => this.setTopicFollowMode(topic.id, 'muted') });
                    if (this.canManageTopic(topic)) {
                        items.push({ separator: true });
                        if (String(topic.status || 'open') === 'resolved') {
                            items.push({ label: 'Reabrir topic', onClick: () => this.setTopicStatus(topic.id, 'open') });
                        } else {
                            items.push({ label: 'Resolver topic', onClick: () => this.setTopicStatus(topic.id, 'resolved') });
                        }
                        items.push({ label: 'Renombrar topic', onClick: () => this.startRenameTopic(topic) });
                        items.push({ label: 'Archivar topic', onClick: () => this.archiveTopic(topic.id) });
                        items.push({ label: 'Eliminar topic', danger: true, onClick: () => this.deleteTopic(topic.id) });
                    }
                    if (items.length > 0) {
                        window.CorePines.openContextMenu({ x: e.clientX, y: e.clientY, items: items });
                    }
                },
                openChannelListContextMenu: function(e) {
                    if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function' || !this.canCreateChannel()) return;
                    if (e && e.target && typeof e.target.closest === 'function' && e.target.closest('.corechat-list-card')) {
                        return;
                    }
                    window.CorePines.openContextMenu({
                        x: e.clientX,
                        y: e.clientY,
                        items: [{ label: 'Nuevo canal', onClick: () => this.startCreateChannel() }]
                    });
                },
                openTopicListContextMenu: function(e) {
                    const activeChannel = this.getActiveChannel();
                    if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function' || !activeChannel || !this.canCreateTopic(activeChannel)) return;
                    if (e && e.target && typeof e.target.closest === 'function' && e.target.closest('.corechat-list-card')) {
                        return;
                    }
                    window.CorePines.openContextMenu({
                        x: e.clientX,
                        y: e.clientY,
                        items: [{ label: 'Nuevo topic', onClick: () => this.startCreateTopic() }]
                    });
                },
                onDragStartTopic: function(e, topic) {
                    e.dataTransfer.setData('text/plain', topic.id);
                    e.dataTransfer.effectAllowed = 'move';
                },
                onDropChannel: function(e, targetChannelId) {
                    const topicId = e.dataTransfer.getData('text/plain');
                    if (!topicId || !targetChannelId) return;
                    postJson('router.php?view=corechat&action=topic_move', {
                        topic_id: topicId,
                        channel_id: targetChannelId
                    }).then(res => {
                        if (res && res.ok) {
                            this.refreshWorkspace({
                                channelId: Number((res && res.channel_id) || targetChannelId || 0),
                                topicId: Number((res && res.topic_id) || topicId || 0)
                            });
                        } else if (res && res.error) {
                            this.notify('error', res.error);
                        }
                    });
                },
                setTopicFollowMode: function (topicId, followMode) {
                    postJson(topicFollowUrl, { topic_id: topicId, follow_mode: followMode }).then((res) => {
                        if (!res || !res.ok) {
                            this.notify('error', (res && res.error) ? res.error : 'No se pudo actualizar el seguimiento del topic.');
                            return;
                        }
                        this.refreshWorkspace({ channelId: this.activeChannelId, topicId: this.activeTopicId });
                    });
                },
                setTopicStatus: function (topicId, status) {
                    postJson(topicStatusUrl, { topic_id: topicId, status: status }).then((res) => {
                        if (!res || !res.ok) {
                            this.notify('error', (res && res.error) ? res.error : 'No se pudo actualizar el estado del topic.');
                            return;
                        }
                        const nextTopicId = status === 'archived' ? 0 : Number(topicId || 0);
                        this.refreshWorkspace({ channelId: Number((res && res.channel_id) || this.activeChannelId || 0), topicId: nextTopicId });
                    });
                },
                toggleSupport: function (messageId) {
                    const message = this.messages.find((item) => Number(item.id) === Number(messageId));
                    if (!message) return;
                    if (!message.meta) {
                        message.meta = {};
                    }
                    const nextSupport = !message.meta.has_supported;
                    postJson('router.php?view=corechat&action=message_support', {
                        message_id: messageId,
                        support: nextSupport
                    }).then((res) => {
                        if (!res || !res.ok) {
                            this.notify('error', (res && res.error) ? res.error : 'No se pudo actualizar el apoyo.');
                            return;
                        }
                        const currentCount = Number(message.meta.support_count || 0);
                        message.meta.has_supported = nextSupport;
                        message.meta.support_count = Math.max(0, currentCount + (nextSupport ? 1 : -1));
                    });
                },
                toggleFavorite: function (messageId) {
                    const message = this.messages.find((item) => Number(item.id) === Number(messageId));
                    if (!message) return;
                    if (!message.meta) {
                        message.meta = {};
                    }
                    const nextFavorite = !message.meta.is_favorite;
                    postJson('router.php?view=corechat&action=message_favorite', {
                        message_id: messageId,
                        favorite: nextFavorite
                    }).then((res) => {
                        if (!res || !res.ok) {
                            this.notify('error', (res && res.error) ? res.error : 'No se pudo marcar el favorito.');
                            return;
                        }
                        message.meta.is_favorite = nextFavorite;
                    });
                },
                setTagFilter: function (slug, label, scope = 'topic') {
                    const nextSlug = String(slug || '').trim().replace(/^#+/, '');
                    if (this.feedAllPosts.length > 0) {
                        this.setFeedTagFilter(nextSlug, label);
                        return;
                    }
                    if (!nextSlug || !this.activeTopicId) {
                        return;
                    }
                    this.searchFilter = { active: false, query: '', scope: 'topic' };
                    this.searchInput = '';
                    this.tagFilter = {
                        active: true,
                        slug: nextSlug,
                        label: String(label || `#${nextSlug}`),
                        scope: ['topic', 'channel', 'global'].includes(String(scope || 'topic')) ? String(scope || 'topic') : 'topic'
                    };
                    this.loadTopic(this.activeTopicId);
                },
                setFeedTagFilter: function (slug, label) {
                    const nextSlug = String(slug || '').trim().replace(/^#+/, '').toLowerCase();
                    if (!nextSlug) {
                        return;
                    }
                    this.tagFilter = { active: true, slug: nextSlug, label: String(label || `#${nextSlug}`), scope: 'channel' };
                    this.searchFilter = { active: false, query: '', scope: 'channel' };
                    this.searchInput = '';
                    this.applyActiveFeedFilter();
                    this.syncFeedMessages();
                },
                clearTagFilter: function () {
                    if (!this.tagFilter || !this.tagFilter.active) {
                        return;
                    }
                    this.tagFilter = { active: false, slug: '', label: '', scope: 'topic' };
                    this.relatedTopics = [];
                    if (this.feedAllPosts.length > 0) {
                        this.applyActiveFeedFilter();
                        this.syncFeedMessages();
                        return;
                    }
                    if (this.activeTopicId) {
                        this.loadTopic(this.activeTopicId);
                    }
                },
                submitSearch: function () {
                    if (this.feedAllPosts.length > 0) {
                        const query = String(this.searchInput || '').trim().toLowerCase();
                        if (!query) {
                            this.clearActiveFilter();
                            this.closeSearchPanel();
                            return;
                        }
                        if (query.startsWith('#')) {
                            this.setFeedTagFilter(query, query);
                            this.closeSearchPanel();
                            return;
                        }
                        this.searchFilter = { active: true, query: query, scope: 'channel' };
                        this.tagFilter = { active: false, slug: '', label: '', scope: 'channel' };
                        this.applyActiveFeedFilter();
                        this.syncFeedMessages();
                        this.closeSearchPanel();
                        return;
                    }
                    if (!this.activeTopicId) {
                        return;
                    }
                    const query = String(this.searchInput || '').trim();
                    if (query === '') {
                        this.clearSearchFilter();
                        this.closeSearchPanel();
                        return;
                    }
                    if (query.startsWith('#')) {
                        this.setTagFilter(query, query, this.getActiveFilterScope());
                        this.closeSearchPanel();
                        return;
                    }
                    this.tagFilter = { active: false, slug: '', label: '', scope: 'topic' };
                    this.searchFilter = {
                        active: true,
                        query: query,
                        scope: this.getActiveFilterScope()
                    };
                    this.closeSearchPanel();
                    this.loadTopic(this.activeTopicId);
                },
                clearSearchFilter: function () {
                    const hadSearch = !!(this.searchFilter && this.searchFilter.active);
                    this.searchFilter = { active: false, query: '', scope: 'topic' };
                    this.searchInput = '';
                    this.relatedTopics = [];
                    if (this.feedAllPosts.length > 0) {
                        this.applyActiveFeedFilter();
                        this.syncFeedMessages();
                        return;
                    }
                    if (hadSearch && this.activeTopicId) {
                        this.loadTopic(this.activeTopicId);
                    }
                },
                setSearchFilterScope: function (scope) {
                    if (!this.searchFilter || !this.searchFilter.active) {
                        return;
                    }
                    const nextScope = ['topic', 'channel', 'global'].includes(String(scope || 'topic')) ? String(scope || 'topic') : 'topic';
                    if (this.searchFilter.scope === nextScope) {
                        return;
                    }
                    this.searchFilter.scope = nextScope;
                    this.loadTopic(this.activeTopicId);
                },
                clearActiveFilter: function () {
                    if (this.tagFilter && this.tagFilter.active) {
                        this.clearTagFilter();
                        this.closeSearchPanel();
                        return;
                    }
                    this.clearSearchFilter();
                    this.closeSearchPanel();
                },
                toggleSearchPanel: function () {
                    if (this.searchPanelOpen) {
                        this.closeSearchPanel();
                        return;
                    }
                    this.searchPanelOpen = true;
                    this.$nextTick(() => {
                        const input = this.$refs && this.$refs.searchInput;
                        if (input && typeof input.focus === 'function') {
                            try {
                                input.focus({ preventScroll: true });
                            } catch (_) {
                                input.focus();
                            }
                            if (typeof input.select === 'function') {
                                input.select();
                            }
                        }
                    });
                },
                closeSearchPanel: function () {
                    this.searchPanelOpen = false;
                },
                getActiveFilterScope: function () {
                    if (this.tagFilter && this.tagFilter.active) {
                        return this.tagFilter.scope || 'topic';
                    }
                    if (this.searchFilter && this.searchFilter.active) {
                        return this.searchFilter.scope || 'topic';
                    }
                    return 'topic';
                },
                setTagFilterScope: function (scope) {
                    if (!this.tagFilter || !this.tagFilter.active) {
                        return;
                    }
                    const nextScope = ['topic', 'channel', 'global'].includes(String(scope || 'topic')) ? String(scope || 'topic') : 'topic';
                    if (this.tagFilter.scope === nextScope) {
                        return;
                    }
                    this.tagFilter.scope = nextScope;
                    this.loadTopic(this.activeTopicId);
                },
                handleMessagesViewportClick: function (event) {
                    const target = event && event.target && typeof event.target.closest === 'function'
                        ? event.target.closest('.corechat-inline-hashtag')
                        : null;
                    if (!(target instanceof HTMLElement)) {
                        return;
                    }
                    event.preventDefault();
                    this.setTagFilter(target.dataset.hashtagSlug || '', target.dataset.hashtagLabel || '', 'topic');
                },
                copyLink: function (messageId) {
                    const message = (this.messages || []).find((item) => Number(item.id || 0) === Number(messageId || 0));
                    const topicId = Number((message && message.topic_id) || this.activeTopicId || 0);
                    const link = `${window.location.origin}${window.location.pathname}?view=corechat&topic_id=${encodeURIComponent(topicId)}#message-${encodeURIComponent(messageId)}`;
                    const onSuccess = () => this.notify('success', 'Enlace copiado.');
                    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                        navigator.clipboard.writeText(link).then(onSuccess).catch(() => {
                            this.notify('error', 'No se pudo copiar el enlace.');
                        });
                        return;
                    }
                    this.notify('error', 'Copiado no disponible en este navegador.');
                },
                copyTopicLink: function () {
                    if (!this.activeTopicId) {
                        return;
                    }
                    const link = `${window.location.origin}${window.location.pathname}?view=corechat&channel_id=${encodeURIComponent(this.activeChannelId)}&topic_id=${encodeURIComponent(this.activeTopicId)}`;
                    const onSuccess = () => this.notify('success', 'Enlace del topic copiado.');
                    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                        navigator.clipboard.writeText(link).then(onSuccess).catch(() => {
                            this.notify('error', 'No se pudo copiar el enlace.');
                        });
                        return;
                    }
                    this.notify('error', 'Copiado no disponible en este navegador.');
                },
                deleteMessage: function (messageId) {
                    if (!this.isAdmin()) return;
                    if (!window.confirm('¿Eliminar este mensaje?')) return;
                    postJson('router.php?view=corechat&action=message_delete', { message_id: messageId }).then((res) => {
                        if (!res || !res.ok) {
                            this.notify('error', (res && res.error) ? res.error : 'No se pudo eliminar el mensaje.');
                            return;
                        }
                        if (this.feedAllPosts.length > 0) {
                            this.loadChannelFeed(this.activeChannelId);
                            return;
                        }
                        this.messages = (Array.isArray(this.messages) ? this.messages : []).filter((item) => Number(item.id) !== Number(messageId));
                        if (this.activeTopicMeta && Number(res.topic_id || 0) === Number(this.activeTopicId)) {
                            this.activeTopicMeta.message_count = Number(res.message_count || this.messages.length);
                        }
                    });
                },
                startRenameChannel: function (channel) {
                    if (!this.canManageChannel(channel)) return;
                    this.creatingChannel = false;
                    this.creatingTopicForChannelId = 0;
                    this.cancelRenameTopic();
                    this.editingChannelId = Number(channel.id || 0);
                    this.editingChannelTitle = String(channel.name || channel.slug || '').trim();
                    this.$nextTick(() => {
                        if (this.$refs.channelRenameInput) this.$refs.channelRenameInput.focus();
                    });
                },
                cancelRenameChannel: function () {
                    this.editingChannelId = 0;
                    this.editingChannelTitle = '';
                },
                submitRenameChannel: function (channelId) {
                    const nextTitle = String(this.editingChannelTitle || '').trim();
                    if (!channelId || nextTitle === '') {
                        this.cancelRenameChannel();
                        return;
                    }
                    postJson(channelRenameUrl, { channel_id: channelId, title: nextTitle }).then((res) => {
                        if (res && res.ok) {
                            this.cancelRenameChannel();
                            this.refreshWorkspace({ channelId: channelId });
                            return;
                        }
                        this.notify('error', (res && res.error) ? res.error : 'No se pudo renombrar el canal.');
                    });
                },
                archiveChannel: function (channelId) {
                    if (!window.confirm('¿Archivar este canal?')) return;
                    postJson(channelArchiveUrl, { channel_id: channelId }).then((res) => {
                        if (res && res.ok) {
                            this.refreshWorkspace();
                            return;
                        }
                        this.notify('error', (res && res.error) ? res.error : 'No se pudo archivar el canal.');
                    });
                },
                deleteChannel: function(id) {
                    if (confirm('¿Seguro que deseas eliminar este canal completo?')) {
                        postJson(channelDeleteUrl, { channel_id: id }).then(res => {
                            if (res && res.ok) {
                                this.refreshWorkspace();
                                return;
                            }
                            if (res && res.error) {
                                this.notify('error', res.error);
                            }
                        });
                    }
                },
                startRenameTopic: function (topic) {
                    if (!this.canManageTopic(topic)) return;
                    this.creatingChannel = false;
                    this.cancelRenameChannel();
                    this.creatingTopicForChannelId = 0;
                    this.editingTopicId = Number(topic.id || 0);
                    this.editingTopicTitle = String(topic.title || '').trim();
                    this.$nextTick(() => {
                        if (this.$refs.topicRenameInput) this.$refs.topicRenameInput.focus();
                    });
                },
                cancelRenameTopic: function () {
                    this.editingTopicId = 0;
                    this.editingTopicTitle = '';
                },
                submitRenameTopic: function (topicId) {
                    const nextTitle = String(this.editingTopicTitle || '').trim();
                    if (!topicId || nextTitle === '') {
                        this.cancelRenameTopic();
                        return;
                    }
                    postJson(topicRenameUrl, { topic_id: topicId, title: nextTitle }).then((res) => {
                        if (res && res.ok) {
                            this.cancelRenameTopic();
                            this.refreshWorkspace({ channelId: this.activeChannelId, topicId: topicId });
                            return;
                        }
                        this.notify('error', (res && res.error) ? res.error : 'No se pudo renombrar el topic.');
                    });
                },
                archiveTopic: function (topicId) {
                    if (!window.confirm('¿Archivar este topic?')) return;
                    postJson(topicArchiveUrl, { topic_id: topicId }).then((res) => {
                        if (res && res.ok) {
                            this.refreshWorkspace({ channelId: this.activeChannelId });
                            return;
                        }
                        this.notify('error', (res && res.error) ? res.error : 'No se pudo archivar el topic.');
                    });
                },
                deleteTopic: function(id) {
                    if (confirm('¿Seguro que deseas eliminar este topic completo?')) {
                        postJson(topicDeleteUrl, { topic_id: id }).then(res => {
                            if (res && res.ok) {
                                this.refreshWorkspace({ channelId: Number((res && res.channel_id) || this.activeChannelId || 0) });
                                return;
                            }
                            if (res && res.error) {
                                this.notify('error', res.error);
                            }
                        });
                    }
                },
                loadTopic: function (topicId) {
                    if (!topicId) {
                        return;
                    }
                    const requestToken = ++this.topicRequestToken;
                    this.teardownVisibleReadObserver();
                    this.topicLoading = true;
                    fetchJson(this.buildTopicDetailUrl(topicId)).then((payload) => {
                        if (requestToken !== this.topicRequestToken || Number(topicId) !== Number(this.activeTopicId)) {
                            return;
                        }
                        if (!payload || !payload.ok) {
                            this.topicLoading = false;
                            return;
                        }
                        this.applyTopicPayload(payload);
                    }).catch(() => {
                        if (requestToken !== this.topicRequestToken) {
                            return;
                        }
                        this.topicLoading = false;
                    });
                },
                createTopic: function () {
                    // Deprecated: used inline input now
                    this.startCreateTopic();
                },
                startCreateChannel: function () {
                    if (!this.canCreateChannel()) return;
                    this.cancelRenameChannel();
                    this.cancelRenameTopic();
                    this.cancelNewTopic();
                    this.creatingChannel = true;
                    this.newChannelTitle = '';
                    this.$nextTick(() => {
                        if (this.$refs.channelInput) this.$refs.channelInput.focus();
                    });
                },
                cancelNewChannel: function () {
                    this.creatingChannel = false;
                    this.newChannelTitle = '';
                },
                submitNewChannel: function () {
                    const title = this.newChannelTitle.trim();
                    if (!title) {
                        this.cancelNewChannel();
                        return;
                    }
                    postJson(channelCreateUrl, { title: title })
                        .then(res => {
                            if (res && res.ok && res.channel) {
                                this.cancelNewChannel();
                                this.refreshWorkspace({ channelId: Number(res.channel.id || 0) });
                            } else if (res && res.error) {
                                this.notify('error', res.error);
                            }
                        });
                },
                startCreateTopic: function () {
                    const activeChannel = this.getActiveChannel();
                    if (!this.activeChannelId || !this.canCreateTopic(activeChannel)) return;
                    this.creatingChannel = false;
                    this.cancelRenameChannel();
                    this.cancelRenameTopic();
                    this.creatingTopicForChannelId = this.activeChannelId;
                    this.newTopicTitle = '';
                    this.newTopicAudienceScope = 'internal';
                    this.clearNewTopicClientSelection();
                    this.$nextTick(() => {
                        this.mountTopicCreationControls();
                        window.requestAnimationFrame(() => {
                            if (this.$refs.topicInput) this.$refs.topicInput.focus();
                        });
                    });
                },
                cancelNewTopic: function () {
                    this.creatingTopicForChannelId = 0;
                    this.newTopicTitle = '';
                    this.newTopicAudienceScope = 'internal';
                    this.clearNewTopicClientSelection();
                },
                submitNewTopic: function () {
                    if (!this.creatingTopicForChannelId) return;
                    const title = this.newTopicTitle.trim();
                    if (!title) {
                        this.cancelNewTopic();
                        return;
                    }
                    const audienceScope = String(this.newTopicAudienceScope || 'internal');
                    if (audienceScope === 'client_shared' && Number(this.newTopicClientId || 0) <= 0) {
                        this.notify('error', 'Selecciona un cliente antes de compartir el topic.');
                        return;
                    }
                    postJson(topicCreateUrl, { 
                        channel_id: this.creatingTopicForChannelId, 
                        title: title,
                        audience_scope: audienceScope,
                        shared_client_id: audienceScope === 'client_shared' ? Number(this.newTopicClientId || 0) : 0
                    })
                    .then(res => {
                        if (res && res.ok && res.topic) {
                            const nextChannelId = this.creatingTopicForChannelId;
                            this.cancelNewTopic();
                            this.refreshWorkspace({ channelId: nextChannelId, topicId: Number(res.topic.id || 0) });
                        } else if (res && res.error) {
                            this.notify('error', res.error);
                        }
                    });
                },
                getMessagesViewport: function () {
                    return this.$refs && this.$refs.messagesViewport instanceof HTMLElement
                        ? this.$refs.messagesViewport
                        : null;
                },
                buildTopicDetailUrl: function (topicId) {
                    let url = `${topicDetailBaseUrl}&topic_id=${encodeURIComponent(topicId)}`;
                    if (this.tagFilter && this.tagFilter.active && this.tagFilter.slug) {
                        url += `&tag=${encodeURIComponent(this.tagFilter.slug)}&scope=${encodeURIComponent(this.tagFilter.scope || 'topic')}`;
                    } else if (this.searchFilter && this.searchFilter.active && this.searchFilter.query) {
                        url += `&search=${encodeURIComponent(this.searchFilter.query)}&scope=${encodeURIComponent(this.searchFilter.scope || 'topic')}`;
                    }
                    return url;
                },
                buildOlderMessagesUrl: function () {
                    if (!this.activeTopicId || !this.paging || !this.paging.before_message_id) {
                        return '';
                    }
                    return `${this.buildTopicDetailUrl(this.activeTopicId)}&before_message_id=${encodeURIComponent(this.paging.before_message_id)}`;
                },
                restoreTopicScrollPosition: function () {
                    const viewport = this.getMessagesViewport();
                    if (!(viewport instanceof HTMLElement)) {
                        return;
                    }
                    const canTrackUnread = !((this.tagFilter && this.tagFilter.active) || (this.searchFilter && this.searchFilter.active));
                    const firstUnread = canTrackUnread
                        ? (Array.isArray(this.messages) ? this.messages : []).find((message) => message && message.meta && message.meta.is_unread)
                        : null;
                    if (firstUnread && Number((this.activeTopicMeta && this.activeTopicMeta.unread_count) || 0) > 0) {
                        const targetNode = viewport.querySelector(`[data-message-id="${Number(firstUnread.id || 0)}"]`);
                        if (targetNode instanceof HTMLElement) {
                            viewport.scrollTop = Math.max(0, targetNode.offsetTop - Math.round(viewport.clientHeight * 0.16));
                            return;
                        }
                    }
                    viewport.scrollTop = viewport.scrollHeight;
                },
                scrollMessagesToBottom: function (force) {
                    const viewport = this.getMessagesViewport();
                    if (!(viewport instanceof HTMLElement)) {
                        return;
                    }
                    const nearBottom = (viewport.scrollHeight - viewport.clientHeight - viewport.scrollTop) < 120;
                    if (force || nearBottom) {
                        viewport.scrollTop = viewport.scrollHeight;
                    }
                    this.scheduleReadingFocusUpdate();
                },
                loadOlderMessages: function () {
                    if (this.loadingOlderMessages || !this.paging || !this.paging.has_older || !this.paging.before_message_id) {
                        return;
                    }
                    const viewport = this.getMessagesViewport();
                    const previousHeight = viewport ? viewport.scrollHeight : 0;
                    const previousTop = viewport ? viewport.scrollTop : 0;
                    this.loadingOlderMessages = true;
                    fetchJson(this.buildOlderMessagesUrl()).then((payload) => {
                        this.loadingOlderMessages = false;
                        if (!payload || !payload.ok) {
                            return;
                        }
                        const olderMessages = Array.isArray(payload.messages) ? payload.messages : [];
                        this.messages = [...olderMessages, ...(Array.isArray(this.messages) ? this.messages : [])];
                        this.paging = payload && payload.paging ? {
                            has_older: !!payload.paging.has_older,
                            before_message_id: payload.paging.before_message_id ? Number(payload.paging.before_message_id) : null
                        } : { has_older: false, before_message_id: null };
                        this.$nextTick(() => {
                            if (viewport) {
                                const nextHeight = viewport.scrollHeight;
                                viewport.scrollTop = previousTop + (nextHeight - previousHeight);
                            }
                            this.setupVisibleReadObserver();
                            this.scheduleReadingFocusUpdate();
                        });
                    }).catch(() => {
                        this.loadingOlderMessages = false;
                    });
                },
                startPolling: function () {
                    if (this.pollTimer) {
                        window.clearInterval(this.pollTimer);
                    }
                    this.pollTimer = window.setInterval(() => {
                        if (window.__corechatActiveInstanceKey !== this.instanceKey) {
                            window.clearInterval(this.pollTimer);
                            this.pollTimer = null;
                            return;
                        }
                        if (document.visibilityState === 'hidden') {
                            return;
                        }
                        if (this.feedMode) {
                            if (window.CoreChatLauncher && typeof window.CoreChatLauncher.refresh === 'function') {
                                window.CoreChatLauncher.refresh();
                            }
                        } else if (this.activeTopicId > 0) {
                            this.pollTopicEvents();
                        } else if (window.CoreChatLauncher && typeof window.CoreChatLauncher.refresh === 'function') {
                            window.CoreChatLauncher.refresh();
                        }
                    }, 12000);
                },
                pollTopicEvents: function () {
                    if (this.eventsRequestInFlight || !this.activeTopicId) {
                        return;
                    }
                    const topicId = Number(this.activeTopicId);
                    const afterId = Number(this.latestEventId || 0);
                    this.eventsRequestInFlight = true;
                    fetchJson(`${topicEventsBaseUrl}&topic_id=${encodeURIComponent(topicId)}&after_id=${encodeURIComponent(afterId)}`).then((payload) => {
                        if (topicId !== Number(this.activeTopicId)) {
                            return;
                        }
                        if (!payload || !payload.ok) {
                            return;
                        }
                        this.latestEventId = Number(payload.latest_event_id || this.latestEventId || 0);
                        if (payload.has_updates) {
                            this.loadTopic(topicId);
                            if (window.CoreChatLauncher && typeof window.CoreChatLauncher.refresh === 'function') {
                                window.CoreChatLauncher.refresh();
                            }
                        }
                    }).catch(() => {}).finally(() => {
                        this.eventsRequestInFlight = false;
                    });
                },
                sendMessage: function () {
                    if (this.composerMode === 'publication') {
                        this.publishPublication();
                        return;
                    }
                    if (this.sending || !this.editorReady || !this.activeTopicId) {
                        return;
                    }
                    const isEditorEmpty = tiptapInstance && typeof tiptapInstance.isEmpty === 'boolean'
                        ? tiptapInstance.isEmpty
                        : false;
                    const text = tiptapInstance && typeof tiptapInstance.getText === 'function'
                        ? String(tiptapInstance.getText() || '').trim()
                        : String((this.composerState && this.composerState.text) || '').trim();
                    const bodyJson = tiptapInstance && typeof tiptapInstance.getJSON === 'function'
                        ? tiptapInstance.getJSON()
                        : (this.composerState.json || { type: 'doc', content: [{ type: 'paragraph' }] });
                    if (text === '' && isEditorEmpty) {
                        if (window.CorePines && typeof window.CorePines.toast === 'function') {
                            window.CorePines.toast({ type: 'warning', message: 'El mensaje está vacío.' });
                        }
                        return;
                    }
                    const replyTopicId = Number(this.replyTargetTopicId || this.activeTopicId || 0);
                    const feedScrollState = this.feedMode
                        ? this.captureFeedScrollPosition(replyTopicId)
                        : null;
                    this.sending = true;
                    postJson(messagePostUrl, {
                        topic_id: replyTopicId,
                        reply_to_message_id: this.replyTargetMessageId || null,
                        body_json: bodyJson
                    }).then((payload) => {
                        this.sending = false;
                        if (!payload || !payload.ok) {
                            if (payload && payload.debug) {
                                console.warn('[corechat] message_post failed:', payload.debug);
                            }
                            if (window.CorePines && typeof window.CorePines.toast === 'function') {
                                const message = payload && payload.error ? payload.error : 'No se pudo enviar el mensaje.';
                                window.CorePines.toast({ type: 'error', message: payload && payload.debug ? `${message} (${payload.debug})` : message });
                            }
                            return;
                        }
                        try {
                            let feedReplyHandled = false;
                            if (this.feedMode) {
                                feedReplyHandled = this.appendFeedReply(payload.message, replyTopicId);
                                if (!feedReplyHandled) {
                                    this.loadChannelFeed(this.activeChannelId, false, feedScrollState);
                                }
                            } else if (payload.message && !(this.tagFilter && this.tagFilter.active) && !(this.searchFilter && this.searchFilter.active)) {
                                this.messages = [...(Array.isArray(this.messages) ? this.messages : []), payload.message];
                                this.latestEventId = Number((((payload.topic || {}).last_event_id) || this.latestEventId || 0));
                            } else {
                                this.loadTopic(this.activeTopicId);
                            }

                            this.closeComposer('sent');

                            this.$nextTick(() => {
                                if (this.feedMode && feedScrollState) {
                                    this.restoreFeedScrollPosition(feedScrollState);
                                } else if (!this.feedMode) {
                                    this.scrollMessagesToBottom(true);
                                }
                            });

                            if (window.CoreChatLauncher && typeof window.CoreChatLauncher.refresh === 'function') {
                                try {
                                    window.CoreChatLauncher.refresh();
                                } catch (refreshError) {
                                    console.warn('[corechat] launcher refresh failed:', refreshError);
                                }
                            }
                        } catch (postSuccessError) {
                            console.error('[corechat] post-success flow failed:', postSuccessError);
                            if (!payload.message) {
                                this.loadTopic(this.activeTopicId);
                            }
                        }
                    }).catch(() => {
                        this.sending = false;
                        if (window.CorePines && typeof window.CorePines.toast === 'function') {
                            window.CorePines.toast({ type: 'error', message: 'Falló la comunicación con el chat.' });
                        }
                    });
                },
                publishPublication: function () {
                    if (this.sending || !this.editorReady || !this.activeChannelId) {
                        return;
                    }
                    const title = String(this.publicationTitle || '').trim();
                    if (!title) {
                        this.notify('error', 'Añade un asunto con hashtags.');
                        return;
                    }
                    const titleTags = [...new Set((title.match(/#[\wÀ-ÿ-]+/g) || []).map((tag) => tag.toLowerCase()))];
                    if (titleTags.length < 2) {
                        this.notify('error', 'El asunto debe incluir al menos dos hashtags, por ejemplo: #noticia #urgente sobre el #jueves.');
                        return;
                    }
                    const isEditorEmpty = tiptapInstance && typeof tiptapInstance.isEmpty === 'boolean'
                        ? tiptapInstance.isEmpty
                        : false;
                    const text = tiptapInstance && typeof tiptapInstance.getText === 'function'
                        ? String(tiptapInstance.getText() || '').trim()
                        : String((this.composerState && this.composerState.text) || '').trim();
                    const bodyJson = tiptapInstance && typeof tiptapInstance.getJSON === 'function'
                        ? tiptapInstance.getJSON()
                        : (this.composerState.json || { type: 'doc', content: [{ type: 'paragraph' }] });
                    if (text === '' && isEditorEmpty) {
                        this.notify('error', 'Escribe el contenido de la publicación.');
                        return;
                    }
                    this.sending = true;
                    postJson(topicCreateUrl, {
                        channel_id: this.activeChannelId,
                        title: title,
                        audience_scope: 'internal',
                        shared_client_id: 0
                    }).then((topicPayload) => {
                        if (!topicPayload || !topicPayload.ok || !topicPayload.topic) {
                            throw new Error((topicPayload && topicPayload.error) || 'No se pudo crear la publicación.');
                        }
                        return postJson(messagePostUrl, {
                            topic_id: Number(topicPayload.topic.id || 0),
                            body_json: bodyJson
                        }).then((messagePayload) => {
                            if (!messagePayload || !messagePayload.ok) {
                                throw new Error((messagePayload && messagePayload.error) || 'No se pudo guardar el contenido.');
                            }
                            return topicPayload;
                        });
                    }).then((topicPayload) => {
                        this.sending = false;
                        this.closeComposer('sent');
                        this.refreshWorkspace({
                            channelId: this.activeChannelId,
                            topicId: Number(topicPayload.topic.id || 0)
                        });
                        if (window.CoreChatLauncher && typeof window.CoreChatLauncher.refresh === 'function') {
                            window.CoreChatLauncher.refresh();
                        }
                    }).catch((error) => {
                        this.sending = false;
                        this.notify('error', error && error.message ? error.message : 'No se pudo publicar en el feed.');
                    });
                },
                resetComposerEditor: function (focus = true) {
                    this.composerState = { json: { type: 'doc', content: [{ type: 'paragraph' }] }, html: '', text: '' };
                    if (tiptapInstance && tiptapInstance.commands) {
                        try {
                            if (typeof tiptapInstance.commands.clearContent === 'function') {
                                tiptapInstance.commands.clearContent(true);
                            }
                            if (focus && typeof tiptapInstance.commands.focus === 'function') {
                                tiptapInstance.commands.focus('end');
                            }
                        } catch (editorError) {
                            console.warn('[corechat] editor reset failed:', editorError);
                        }
                    }
                },
                initials: function (name) {
                    const raw = String(name || '').trim();
                    if (!raw) {
                        return 'US';
                    }
                    return raw.split(/\s+/).slice(0, 2).map((part) => part.charAt(0).toUpperCase()).join('');
                },
                timeLabel: function (value) {
                    const raw = String(value || '');
                    return raw.length >= 16 ? raw.slice(11, 16) : raw;
                }
            };
        });
        return true;
    }

    if (!registerCoreChatApp()) {
        document.addEventListener('alpine:init', function () {
            registerCoreChatApp();
        });
    }
})();
