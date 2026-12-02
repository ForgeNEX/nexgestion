<?php
require_once __DIR__ . '/../actions/corechat/_common.php';
$corechatViewerName = (string) ($_SESSION['user_name'] ?? $_SESSION['name'] ?? 'Usuario');
$corechatBootstrapPayload = ['ok' => false];
$corechatInitialTopicPayload = null;
$corechatInitialFeedPayload = null;
$corechatViewer = corechat_current_user($pdo);
if ($corechatViewer) {
    $corechatPreferredChannelId = isset($_GET['channel_id']) ? (int) $_GET['channel_id'] : 0;
    $corechatPreferredTopicId = isset($_GET['topic_id']) ? (int) $_GET['topic_id'] : 0;
    $corechatBootstrapPayload = corechat_bootstrap_payload($pdo, $corechatViewer, $corechatPreferredChannelId, $corechatPreferredTopicId);
    $initialChannelId = (int) (($corechatBootstrapPayload['active_channel']['id'] ?? 0));
    if (($corechatBootstrapPayload['ok'] ?? false) && $initialChannelId > 0) {
        $corechatInitialFeedPayload = corechat_channel_feed_payload($pdo, $corechatViewer, $initialChannelId);
    }
    $initialTopicId = (int) (($corechatBootstrapPayload['active_topic']['id'] ?? 0));
    if (($corechatBootstrapPayload['ok'] ?? false) && $initialTopicId > 0) {
        $corechatInitialTopicPayload = corechat_topic_detail_payload($pdo, $corechatViewer, $initialTopicId);
    }
}
?>
<section
    class="corechat-shell"
    x-data="Object.assign({ paging: { has_older: false, before_message_id: null }, loadingOlderMessages: false, searchFilter: { active: false, query: '', scope: 'topic' }, tagFilter: { active: false, slug: '', label: '', scope: 'topic' } }, corechatApp(window.__corechatBootPayload || null, window.__corechatInitialTopicPayload || null, window.__corechatInitialFeedPayload || null))"
    x-init="init()"
    data-corechat-app="1"
    x-ref="shell"
>
    <aside class="corechat-column corechat-column--channels">
        <div class="corechat-filter-row">
            <button type="button" class="corechat-icon-btn" aria-label="Crear canal" @click="startCreateChannel()" x-show="canCreateChannel()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"></path></svg>
            </button>
        </div>

        <div class="corechat-list" role="list" @contextmenu.prevent="openChannelListContextMenu($event)">
            <template x-if="loading">
                <div class="corechat-empty">Cargando canales...</div>
            </template>
            <template x-if="!loading && channels.length === 0">
                <div class="corechat-empty">
                    <strong>CoreChat todavía no tiene canales.</strong>
                </div>
            </template>

            <template x-if="creatingChannel">
                <div class="corechat-inline-creation">
                    <input type="text" class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> flex-1 min-w-0" x-model="newChannelTitle" @keydown.enter.prevent="submitNewChannel()" @keydown.escape.prevent="cancelNewChannel()" placeholder="Nombre del nuevo canal..." x-ref="channelInput">
                    <button type="button" class="corechat-inline-btn" @click="submitNewChannel()"><i data-core-icon="check" class="w-4 h-4"></i></button>
                    <button type="button" class="corechat-inline-btn" @click="cancelNewChannel()"><i data-core-icon="x" class="w-4 h-4"></i></button>
                </div>
            </template>

            <template x-for="channel in visibleChannels()" :key="channel.id">
                <div>
                    <template x-if="editingChannelId === channel.id">
                        <div class="corechat-inline-creation">
                            <input type="text" class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> flex-1 min-w-0" x-model="editingChannelTitle" @keydown.enter.prevent="submitRenameChannel(channel.id)" @keydown.escape.prevent="cancelRenameChannel()" x-ref="channelRenameInput">
                            <button type="button" class="corechat-inline-btn" @click="submitRenameChannel(channel.id)"><i data-core-icon="check" class="w-4 h-4"></i></button>
                            <button type="button" class="corechat-inline-btn" @click="cancelRenameChannel()"><i data-core-icon="x" class="w-4 h-4"></i></button>
                        </div>
                    </template>
                    <template x-if="editingChannelId !== channel.id">
                        <button
                            type="button"
                            class="corechat-list-card"
                            :class="{ 'is-active': activeChannelId === channel.id }"
                            @click="selectChannel(channel.id)"
                            @dblclick.prevent="startRenameChannel(channel)"
                            @contextmenu.stop.prevent="openChannelContextMenu($event, channel)"
                            @dragover.prevent
                            @drop="onDropChannel($event, channel.id)"
                        >
                            <div class="corechat-list-card__top">
                                <span class="corechat-list-card__title" x-text="'# ' + channel.slug"></span>
                                <span class="corechat-list-card__actions">
                                    <span
                                        class="corechat-inline-icon"
                                        data-core-pines-tooltip="1"
                                        data-tooltip-placement="top"
                                        :data-tooltip-content="channel.description || 'Canal operativo sin descripción todavía.'"
                                        aria-label="Descripción del canal"
                                    >
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                            <circle cx="12" cy="12" r="9"></circle>
                                            <path d="M12 17v-5"></path>
                                            <path d="M12 8h.01"></path>
                                        </svg>
                                    </span>
                                    <span class="corechat-list-card__pill" x-text="channel.channel_kind"></span>
                                </span>
                            </div>
                            <div class="corechat-list-card__meta">
                                <span x-text="channel.topic_open_count + ' publicaciones'"></span>
                                <span class="corechat-list-card__counter" x-show="channel.unread_count > 0" x-text="channel.unread_count + ' nuevos'"></span>
                            </div>
                        </button>
                    </template>
                </div>
            </template>
        </div>
        <button
            type="button"
            class="corechat-column-resizer corechat-column-resizer--channels"
            aria-label="Redimensionar columna de canales"
            @pointerdown.prevent="startColumnResize('channels', $event)"
        ></button>
    </aside>

    <aside class="corechat-column corechat-column--topics">
        <div class="corechat-column__header">
            <div>
                <span class="corechat-column__eyebrow">Publicaciones</span>
                <h2 class="corechat-column__title" x-text="activeChannelTitle"></h2>
            </div>
            <button type="button" class="corechat-icon-btn" aria-label="Nuevo topic" @click="startCreateTopic()" x-show="canCreateTopic(getActiveChannel())">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M12 5v14M5 12h14"></path>
                </svg>
            </button>
        </div>

        <div class="corechat-list" role="list" @contextmenu.prevent="openTopicListContextMenu($event)">
            <template x-if="loading && topics.length === 0">
                <div class="corechat-empty">Cargando publicaciones...</div>
            </template>
            <template x-if="!loading && topics.length === 0">
                <div class="corechat-empty">
                    <strong>No hay publicaciones todavía.</strong>
                </div>
            </template>

            <template x-if="creatingTopicForChannelId === activeChannelId && activeChannelId > 0">
                <div x-ref="topicCreateForm">
                    <div class="corechat-inline-creation">
                        <input type="text" class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> flex-1 min-w-0" x-model="newTopicTitle" @keydown.enter.prevent="submitNewTopic()" @keydown.escape.prevent="cancelNewTopic()" placeholder="Título de la publicación..." x-ref="topicInput">
                        <select class="<?php echo ui_field_classes('select', 'sm', 'auto'); ?> corechat-inline-select" data-core-select x-model="newTopicAudienceScope" @change="onNewTopicAudienceScopeChange()">
                            <option value="internal">Interno</option>
                            <option value="client_shared">Compartido con cliente</option>
                        </select>
                        <button type="button" class="corechat-inline-btn" @click="submitNewTopic()"><i data-core-icon="check" class="w-4 h-4"></i></button>
                        <button type="button" class="corechat-inline-btn" @click="cancelNewTopic()"><i data-core-icon="x" class="w-4 h-4"></i></button>
                    </div>
                    <div class="corechat-inline-creation corechat-inline-creation--stacked" x-show="newTopicAudienceScope === 'client_shared'">
                        <div class="corechat-inline-lookup">
                            <input
                                type="text"
                                class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> flex-1 min-w-0"
                                x-model="newTopicClientQuery"
                                @input="lookupNewTopicClients()"
                                @focus="lookupNewTopicClients()"
                                @keydown.escape.prevent="clearNewTopicClientSelection()"
                                placeholder="Buscar cliente para compartir..."
                            >
                            <button type="button" class="corechat-inline-btn" @click="clearNewTopicClientSelection()" x-show="newTopicClientId > 0" aria-label="Limpiar cliente">
                                <i data-core-icon="eraser" class="w-4 h-4"></i>
                            </button>
                            <div class="corechat-inline-lookup__menu" x-show="newTopicAudienceScope === 'client_shared' && (newTopicClientOptions || []).length > 0">
                                <template x-for="option in newTopicClientOptions" :key="option.id">
                                    <button type="button" class="corechat-inline-lookup__item" @click="selectNewTopicClient(option)">
                                        <strong x-text="option.name"></strong>
                                        <span x-text="option.subtitle || ('Cliente #' + option.id)"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <p class="corechat-inline-help" x-show="newTopicClientId > 0">
                            Compartido con <strong x-text="newTopicClientQuery"></strong>.
                        </p>
                    </div>
                </div>
            </template>

            <template x-for="topic in topics" :key="topic.id">
                <div>
                    <template x-if="editingTopicId === topic.id">
                        <div class="corechat-inline-creation">
                            <input type="text" class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> flex-1 min-w-0" x-model="editingTopicTitle" @keydown.enter.prevent="submitRenameTopic(topic.id)" @keydown.escape.prevent="cancelRenameTopic()" x-ref="topicRenameInput">
                            <button type="button" class="corechat-inline-btn" @click="submitRenameTopic(topic.id)"><i data-core-icon="check" class="w-4 h-4"></i></button>
                            <button type="button" class="corechat-inline-btn" @click="cancelRenameTopic()"><i data-core-icon="x" class="w-4 h-4"></i></button>
                        </div>
                    </template>
                    <template x-if="editingTopicId !== topic.id">
                        <button
                            type="button"
                            class="corechat-list-card corechat-list-card--topic"
                            :class="{ 'is-active': activeTopicId === topic.id }"
                            @click="selectTopic(topic.id)"
                            @dblclick.prevent="startRenameTopic(topic)"
                            @contextmenu.stop.prevent="openTopicContextMenu($event, topic)"
                            draggable="true"
                            @dragstart="onDragStartTopic($event, topic)"
                        >
                            <div class="corechat-list-card__top">
                                <span class="corechat-list-card__title" x-text="topic.title"></span>
                                <span class="corechat-topic-badge" x-text="topic.unread_count > 0 ? topic.unread_count : topic.message_count"></span>
                            </div>
                            <p class="corechat-list-card__copy">
                                <span x-text="getTopicStatusLabel(topic.status)"></span>
                                <span>·</span>
                                <span x-text="topic.message_count > 1 ? (topic.message_count - 1) + ' comentarios' : 'sin comentarios'"></span>
                                <span x-show="topic.audience_scope === 'client_shared'">·</span>
                                <span x-show="topic.audience_scope === 'client_shared'" x-text="'Cliente: ' + ((topic && topic.shared_client_name) ? topic.shared_client_name : 'compartido')"></span>
                                <span x-show="topic.mention_count > 0">·</span>
                                <span x-show="topic.mention_count > 0" x-text="topic.mention_count + ' menciones'"></span>
                            </p>
                        </button>
                    </template>
                </div>
            </template>
        </div>
        <button
            type="button"
            class="corechat-column-resizer corechat-column-resizer--topics"
            aria-label="Redimensionar columna de topics"
            @pointerdown.prevent="startColumnResize('topics', $event)"
        ></button>
    </aside>

    <section class="corechat-column corechat-column--conversation">
            <div class="corechat-stage" :class="{ 'is-feed': feedMode || feedLoading }">
                <div class="corechat-stage__header" :class="{ 'is-feed-header': feedMode }">
                    <div class="corechat-stage__header-copy">
                        <span class="corechat-column__eyebrow" x-show="!feedMode" x-text="'Topic activo'"></span>
                        <h2 class="corechat-stage__title" x-text="feedMode ? activeChannelTitle : activeTopicTitle"></h2>
                        <p class="corechat-stage__subtitle" x-show="!feedMode">
                            <span x-text="activeChannelTitle"></span>
                            <span>·</span>
                            <span x-show="activeTopicMeta && activeTopicMeta.audience_scope === 'client_shared'" x-text="'Compartido con ' + ((activeTopicMeta && activeTopicMeta.shared_client_name) ? activeTopicMeta.shared_client_name : 'cliente')"></span>
                            <span x-show="activeTopicMeta && activeTopicMeta.audience_scope === 'client_shared'">·</span>
                            <span x-text="launcher.active_topics_total + ' publicaciones seguidas'"></span>
                        </p>
                    </div>
                <div class="corechat-stage__actions">
                    <span class="corechat-stage__compact-meta" x-show="feedMode" :title="'Publicaciones seguidas: ' + launcher.active_topics_total" aria-label="Publicaciones seguidas">
                        <i data-core-icon="newspaper" class="w-4 h-4" aria-hidden="true"></i>
                        <span x-text="launcher.active_topics_total"></span>
                    </span>
                    <span class="corechat-state-pill" x-show="!feedMode" x-text="activeTopicMeta ? getTopicStatusLabel(activeTopicMeta.status) : 'Sin topic'"></span>
                    <button type="button" class="corechat-icon-btn" aria-label="Redactar publicación" title="Redactar publicación" @click="startPublication()" x-show="feedMode && canCreateTopic(getActiveChannel())">
                        <i data-core-icon="square-pen" class="w-4 h-4"></i>
                    </button>
                    <button type="button" class="corechat-icon-btn" aria-label="Buscar mensajes" title="Buscar publicaciones" @click="toggleSearchPanel()" x-show="activeTopicId > 0" :class="{ 'is-active': searchPanelOpen || (searchFilter && searchFilter.active) }">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="11" cy="11" r="7"></circle>
                            <path d="m20 20-3.5-3.5"></path>
                        </svg>
                    </button>
                    <button type="button" class="corechat-icon-btn" aria-label="Cambiar seguimiento" @click="setTopicFollowMode(activeTopicId, activeTopicMeta && activeTopicMeta.follow_mode === 'watching' ? 'muted' : 'watching')" x-show="!feedMode && activeTopicId > 0">
                        <span x-show="activeTopicMeta && activeTopicMeta.follow_mode === 'muted'"><i data-core-icon="bell-off" class="w-4 h-4"></i></span><span x-show="!(activeTopicMeta && activeTopicMeta.follow_mode === 'muted')"><i data-core-icon="bell" class="w-4 h-4"></i></span>
                    </button>
                    <button type="button" class="corechat-icon-btn" aria-label="Resolver topic" @click="setTopicStatus(activeTopicId, activeTopicMeta && activeTopicMeta.status === 'resolved' ? 'open' : 'resolved')" x-show="!feedMode && activeTopicId > 0 && canManageTopic(activeTopicMeta)">
                        <span x-show="activeTopicMeta && activeTopicMeta.status === 'resolved'"><i data-core-icon="rotate-ccw" class="w-4 h-4"></i></span><span x-show="!(activeTopicMeta && activeTopicMeta.status === 'resolved')"><i data-core-icon="check" class="w-4 h-4"></i></span>
                    </button>
                    <button type="button" class="corechat-icon-btn" aria-label="Copiar enlace del topic" @click="copyTopicLink()" x-show="!feedMode && activeTopicId > 0">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7"></path>
                            <path d="M12 16V4"></path>
                            <path d="m7 9 5-5 5 5"></path>
                        </svg>
                    </button>
                </div>
                <div class="corechat-stage__search" x-show="searchPanelOpen" x-cloak @click.outside="closeSearchPanel()" @keydown.escape.prevent.stop="closeSearchPanel()">
                    <form class="corechat-search-form" @submit.prevent="submitSearch()">
                        <label class="corechat-search-box" aria-label="Buscar mensajes o hashtags">
                            <svg class="corechat-search-box__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="7"></circle>
                                <path d="m20 20-3.5-3.5"></path>
                            </svg>
                            <input type="search" class="corechat-search-box__input" x-ref="searchInput" x-model.trim="searchInput" placeholder="Buscar texto o #hashtag..." @keydown.escape.prevent.stop="closeSearchPanel()">
                        </label>
                        <button type="submit" class="corechat-icon-btn" aria-label="Buscar" title="Buscar">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="7"></circle>
                                <path d="m20 20-3.5-3.5"></path>
                            </svg>
                        </button>
                        <button type="button" class="corechat-icon-btn" aria-label="Cerrar buscador" title="Cerrar buscador" @click="closeSearchPanel()">
                            <i data-core-icon="x" class="w-4 h-4"></i>
                        </button>
                    </form>
                </div>
            </div>

            <div class="corechat-topic-tags" x-show="!feedMode && ((topicHashtags || []).length > 0 || (tagFilter && tagFilter.active) || (searchFilter && searchFilter.active))">
                <div class="corechat-topic-tags__cloud" x-show="(topicHashtags || []).length > 0">
                    <template x-for="tag in topicHashtags" :key="tag.slug">
                        <button type="button" class="corechat-topic-tags__chip" :class="{ 'is-active': tagFilter && tagFilter.slug === tag.slug }" @click="setTagFilter(tag.slug, tag.label, 'topic')">
                            <span x-text="tag.label"></span>
                            <span class="corechat-topic-tags__count" x-text="tag.usage_count"></span>
                        </button>
                    </template>
                </div>
                <div class="corechat-topic-tags__filter" x-show="(tagFilter && tagFilter.active) || (searchFilter && searchFilter.active)">
                    <strong x-text="tagFilter && tagFilter.active ? 'Hashtag activo' : 'Búsqueda activa'"></strong>
                    <span class="corechat-topic-tags__active-label" x-text="tagFilter && tagFilter.active ? tagFilter.label : searchFilter.query"></span>
                    <?php
                    /*
                     * ALCANCE DEL FILTRO: estado en el ATRIBUTO, piel en la primitiva.
                     *
                     * Estos tres botones eran el unico conmutador del core SIN UN SOLO
                     * ATRIBUTO ARIA: el estado vivia en la clase `is-active` que ponia
                     * Alpine, y `assets/css/corechat.css` la pintaba por su cuenta. Un
                     * conmutador sin `aria-pressed` no se anuncia en un lector de
                     * pantalla -no es solo divergencia de piel, es accesibilidad-.
                     *
                     * Ahora el estado es `aria-pressed`, que Alpine enlaza igual de
                     * bien, y la piel sale de `.ui-selectable`.
                     *
                     * FORMA: `segment`, no `chip`. Se clasifico primero como filtro
                     * por su nombre, y el nombre no decide: lo que decide es si son
                     * MUTUAMENTE EXCLUYENTES. `scope` es un solo valor -`topic`,
                     * `channel` o `global`- y `getActiveFilterScope()` devuelve uno:
                     * nunca hay dos encendidos. Es seleccion unica, y en `chip` la
                     * activa y la inactiva se separan catorce puntos sumando canales
                     * -dos grises iguales-, frente a 39 con pista y `segment`.
                     */
                    ?>
                    <div class="corechat-topic-tags__scopes ui-selectable-track items-center gap-1 rounded-md p-1">
                        <button type="button" class="corechat-filter-chip <?php echo ui_selectable_classes('segment'); ?>" :aria-pressed="getActiveFilterScope() === 'topic' ? 'true' : 'false'" @click="tagFilter && tagFilter.active ? setTagFilterScope('topic') : setSearchFilterScope('topic')">Topic</button>
                        <button type="button" class="corechat-filter-chip <?php echo ui_selectable_classes('segment'); ?>" :aria-pressed="getActiveFilterScope() === 'channel' ? 'true' : 'false'" @click="tagFilter && tagFilter.active ? setTagFilterScope('channel') : setSearchFilterScope('channel')">Canal</button>
                        <button type="button" class="corechat-filter-chip <?php echo ui_selectable_classes('segment'); ?>" :aria-pressed="getActiveFilterScope() === 'global' ? 'true' : 'false'" @click="tagFilter && tagFilter.active ? setTagFilterScope('global') : setSearchFilterScope('global')">CoreChat</button>
                    </div>
                    <button type="button" class="corechat-icon-btn" aria-label="Limpiar filtro" @click="clearActiveFilter()">✕</button>
                </div>
                <div class="corechat-tag-topics" x-show="getActiveFilterScope() !== 'topic' && (((tagFilter && tagFilter.active) || (searchFilter && searchFilter.active)) && (relatedTopics || []).length > 0)">
                    <template x-for="item in relatedTopics" :key="item.id">
                        <button type="button" class="corechat-tag-topics__item" @click="selectTopic(item.id)">
                            <strong x-text="item.title"></strong>
                            <span x-text="'# ' + (item.channel_slug || 'canal') + ' · ' + item.matched_messages + ' mensajes'"></span>
                        </button>
                    </template>
                </div>
            </div>

            <aside class="corechat-feed-tagrail" x-show="feedMode">
                <div class="corechat-feed-tagrail__header">
                    <span class="corechat-column__eyebrow">Explorar</span>
                    <h3>Etiquetas</h3>
                    <p>Filtra las publicaciones relacionadas.</p>
                </div>
                <button type="button" class="corechat-feed-tagrail__all" :class="{ 'is-active': !(tagFilter && tagFilter.active) && !(searchFilter && searchFilter.active) }" @click="clearActiveFilter()">
                    Todas las publicaciones
                </button>
                <div class="corechat-feed-tagrail__list">
                    <template x-for="tag in feedTags" :key="'rail-' + tag.slug">
                        <button type="button" class="corechat-feed-tag" :class="{ 'is-active': tagFilter && tagFilter.slug === tag.slug }" @click="setFeedTagFilter(tag.slug, tag.label)">
                            <span x-text="tag.label"></span>
                            <small x-text="tag.usage_count"></small>
                        </button>
                    </template>
                </div>
                <div class="corechat-feed-tagrail__active" x-show="(tagFilter && tagFilter.active) || (searchFilter && searchFilter.active)">
                    <span>Filtro activo</span>
                    <strong x-text="tagFilter && tagFilter.active ? tagFilter.label : searchFilter.query"></strong>
                    <button type="button" @click="clearActiveFilter()">Limpiar filtro</button>
                </div>
                <button
                    type="button"
                    class="corechat-column-resizer corechat-column-resizer--rail"
                    aria-label="Redimensionar panel de etiquetas"
                    @pointerdown.prevent="startColumnResize('rail', $event)"
                ></button>
            </aside>

            <div class="corechat-stage__messages" x-ref="messagesViewport" @scroll="onMessagesScroll()" @click="handleMessagesViewportClick($event)">
                <template x-if="feedLoading">
                    <div class="corechat-feed-loading corechat-empty">Cargando publicaciones...</div>
                </template>
                <template x-if="!feedLoading && feedMode && feedPosts.length === 0 && channels.length > 0">
                    <div class="corechat-feed-empty">
                        <span class="corechat-feed-empty__icon"><i data-core-icon="newspaper" class="w-4 h-4"></i></span>
                        <strong>El feed está listo para empezar.</strong>
                        <p>Comparte una noticia, una decisión o un avance con tu equipo.</p>
                        <button type="button" class="corechat-send-btn" @click="startPublication()" x-show="canCreateTopic(getActiveChannel())">Crear publicación</button>
                    </div>
                </template>
                <template x-for="post in feedPosts" :key="'feed-' + post.topic.id">
                    <article class="corechat-feed-post" :data-feed-topic-id="post.topic.id">
                        <header class="corechat-feed-post__header">
                            <div>
                                <span class="corechat-feed-post__eyebrow">Publicación · <span x-text="post.topic.status === 'resolved' ? 'Resuelta' : 'Abierta'"></span></span>
                                <h3 class="corechat-feed-post__title" x-show="!post.publication" x-text="post.topic.title"></h3>
                            </div>
                            <button type="button" class="corechat-icon-btn" aria-label="Seguir publicación" @click="setTopicFollowMode(post.topic.id, post.topic.follow_mode === 'watching' ? 'muted' : 'watching')">
                                <span x-show="post.topic.follow_mode === 'muted'"><i data-core-icon="bell-off" class="w-4 h-4"></i></span><span x-show="post.topic.follow_mode !== 'muted'"><i data-core-icon="bell" class="w-4 h-4"></i></span>
                            </button>
                        </header>
                        <template x-if="post.publication">
                            <article class="corechat-feed-message corechat-feed-message--op corechat-message-card is-publication-root"
                                     :class="{ 'is-unread': post.publication.meta && post.publication.meta.is_unread }"
                                     :style="`--corechat-message-accent: ${getUserColor(post.publication.actor && post.publication.actor.name ? post.publication.actor.name : '<?php echo s($corechatViewerName); ?>')};`"
                                     :data-message-id="post.publication.id">
                                <div class="corechat-message-card__avatar">
                                    <img x-show="post.publication.actor && post.publication.actor.avatar_url" class="corechat-message-card__avatar-image" :src="post.publication.actor && post.publication.actor.avatar_url" :alt="post.publication.actor && post.publication.actor.name ? post.publication.actor.name : 'Avatar usuario'">
                                    <span x-show="!(post.publication.actor && post.publication.actor.avatar_url)" x-text="initials(post.publication.actor && post.publication.actor.name ? post.publication.actor.name : '<?php echo s($corechatViewerName); ?>')"></span>
                                </div>
                                    <div class="corechat-message-card__body">
                                        <div class="corechat-message-card__meta">
                                        <span class="corechat-message-card__kind">Publicación original</span>
                                        <strong :style="`color: ${getUserColor(post.publication.actor && post.publication.actor.name ? post.publication.actor.name : '<?php echo s($corechatViewerName); ?>')}`" x-text="post.publication.actor && post.publication.actor.name ? post.publication.actor.name : 'Sistema'"></strong>
                                        <span x-text="post.publication.actor && post.publication.actor.role_label ? post.publication.actor.role_label : 'Staff'"></span>
                                        <span x-text="timeLabel(post.publication.created_at)"></span>
                                        </div>
                                    <h3 class="corechat-feed-publication-title" x-text="post.topic.title"></h3>
                                    <div class="corechat-message-card__content prose prose-sm" x-html="post.publication.body_html"></div>
                                    <div class="corechat-message-card__actions">
                                        <button type="button" aria-label="Apoyar" class="corechat-reaction-btn" @click="toggleSupport(post.publication.id)"><span x-show="post.publication.meta && post.publication.meta.has_supported"><i data-core-icon="heart" class="w-4 h-4 fill-current"></i></span><span x-show="!(post.publication.meta && post.publication.meta.has_supported)"><i data-core-icon="heart" class="w-4 h-4"></i></span></button>
                                        <button type="button" aria-label="Favorito" @click.stop="toggleFavorite(post.publication.id)"><span x-show="post.publication.meta && post.publication.meta.is_favorite"><i data-core-icon="star" class="w-4 h-4 fill-current"></i></span><span x-show="!(post.publication.meta && post.publication.meta.is_favorite)"><i data-core-icon="star" class="w-4 h-4"></i></span></button>
                                        <button type="button" aria-label="Responder" @click.stop="startFeedReply(post.topic.id, post.publication.id)"><i data-core-icon="reply" class="w-4 h-4"></i></button>
                                        <button type="button" aria-label="Copiar link" @click.stop="copyLink(post.publication.id)"><i data-core-icon="link" class="w-4 h-4"></i></button>
                                    </div>
                                    <div class="corechat-chip-row" x-show="(post.publication.hashtags || []).length > 0">
                                        <template x-for="tag in (post.publication.hashtags || [])" :key="tag.slug">
                                            <button type="button" class="corechat-chip corechat-chip--hashtag" @click="setFeedTagFilter(tag.slug, tag.label)" x-text="tag.label"></button>
                                        </template>
                                    </div>
                                </div>
                            </article>
                        </template>
                        <div class="corechat-feed-replies" x-show="(post.replies || []).length > 0">
                            <div class="corechat-feed-replies__label"><span x-text="post.reply_count"></span> comentarios</div>
                            <template x-for="reply in (post.replies || [])" :key="reply.id">
                                <article class="corechat-feed-message corechat-feed-message--reply corechat-message-card is-reply" :class="{ 'is-unread': reply.meta && reply.meta.is_unread }" :data-message-id="reply.id">
                                    <div class="corechat-message-card__avatar">
                                        <img x-show="reply.actor && reply.actor.avatar_url" class="corechat-message-card__avatar-image" :src="reply.actor && reply.actor.avatar_url" :alt="reply.actor && reply.actor.name ? reply.actor.name : 'Avatar usuario'">
                                        <span x-show="!(reply.actor && reply.actor.avatar_url)" x-text="initials(reply.actor && reply.actor.name ? reply.actor.name : '<?php echo s($corechatViewerName); ?>')"></span>
                                    </div>
                                    <div class="corechat-message-card__body">
                                        <div class="corechat-message-card__meta"><strong :style="`color: ${getUserColor(reply.actor && reply.actor.name ? reply.actor.name : '<?php echo s($corechatViewerName); ?>')}`" x-text="reply.actor && reply.actor.name ? reply.actor.name : 'Sistema'"></strong><span x-text="reply.actor && reply.actor.role_label ? reply.actor.role_label : 'Staff'"></span><span x-text="timeLabel(reply.created_at)"></span></div>
                                        <div class="corechat-message-card__content prose prose-sm" x-html="reply.body_html"></div>
                                        <div class="corechat-message-card__actions">
                                            <button type="button" aria-label="Apoyar" class="corechat-reaction-btn" @click="toggleSupport(reply.id)"><span x-show="reply.meta && reply.meta.has_supported"><i data-core-icon="heart" class="w-4 h-4 fill-current"></i></span><span x-show="!(reply.meta && reply.meta.has_supported)"><i data-core-icon="heart" class="w-4 h-4"></i></span></button>
                                            <button type="button" aria-label="Responder" @click.stop="startFeedReply(post.topic.id, reply.id)"><i data-core-icon="reply" class="w-4 h-4"></i></button>
                                            <button type="button" aria-label="Citar" @click.stop="quoteMessage(reply.id)"><i data-core-icon="quote" class="w-4 h-4"></i></button>
                                        </div>
                                    </div>
                                </article>
                            </template>
                        </div>
                        <button type="button" class="corechat-feed-post__reply" @click="startFeedReply(post.topic.id)">
                            <i data-core-icon="message-circle" class="w-4 h-4"></i><span>Añadir comentario</span>
                        </button>
                    </article>
                </template>
                <template x-if="feedMode && feedHasMore">
                    <div class="corechat-feed-pagination">
                        <button type="button" class="corechat-load-more__btn" @click="loadMoreFeed()" :disabled="feedLoading">
                            <span x-text="feedLoading ? 'Cargando publicaciones...' : 'Cargar más publicaciones'"></span>
                        </button>
                    </div>
                </template>

                <template x-if="!feedMode && topicLoading">
                    <div class="corechat-empty">Cargando conversación...</div>
                </template>
                <template x-if="!feedMode && !topicLoading && !(tagFilter && tagFilter.active) && !(searchFilter && searchFilter.active) && (typeof paging !== 'undefined') && paging && paging.has_older">
                    <div class="corechat-load-more">
                        <button type="button" class="corechat-load-more__btn" @click="loadOlderMessages()" :disabled="!!loadingOlderMessages">
                            <span x-text="loadingOlderMessages ? 'Cargando mensajes antiguos...' : 'Cargar más mensajes'"></span>
                        </button>
                    </div>
                </template>
                <template x-if="!feedMode && !topicLoading && messages.length === 0">
                    <div class="corechat-empty" x-text="tagFilter && tagFilter.active ? 'No hay mensajes para este hashtag en el alcance seleccionado.' : ((searchFilter && searchFilter.active) ? 'No hay mensajes para esta búsqueda en el alcance seleccionado.' : 'Este topic todavía no tiene mensajes.')"></div>
                </template>
                <template x-if="!feedMode && !topicLoading && messages.length > 0">
                    <div class="corechat-date-separator"><span>Hoy</span></div>
                </template>
                <template x-if="!feedMode">
                <template x-for="message in messages" :key="message.id">
                    <article class="corechat-message-card" 
                             :class="{ 'is-publication-root': isPublicationRoot(message), 'is-reply': !isPublicationRoot(message), 'is-own': message.meta && message.meta.is_own, 'is-unread': message.meta && message.meta.is_unread, 'is-reading-focus': Number(activeReadingMessageId || 0) === Number(message.id || 0) }"
                             :style="`--corechat-message-accent: ${getUserColor(message.actor && message.actor.name ? message.actor.name : '<?php echo s($corechatViewerName); ?>')};`"
                             :data-message-id="message.id">
                        <div class="corechat-message-card__avatar" 
                             :style="!(message.actor && message.actor.avatar_url) ? `background-color: ${getUserColor(message.actor && message.actor.name ? message.actor.name : '<?php echo s($corechatViewerName); ?>')}; color: #fff;` : ''">
                            <template x-if="message.actor && message.actor.avatar_url">
                                <img class="corechat-message-card__avatar-image" :src="message.actor.avatar_url" :alt="message.actor && message.actor.name ? message.actor.name : 'Avatar usuario'">
                            </template>
                            <template x-if="!(message.actor && message.actor.avatar_url)">
                                <span x-text="initials(message.actor && message.actor.name ? message.actor.name : '<?php echo s($corechatViewerName); ?>')"></span>
                            </template>
                        </div>
                        <div class="corechat-message-card__body">
                            <div class="corechat-message-card__meta">
                                <span class="corechat-message-card__kind" x-show="isPublicationRoot(message)">Publicación original</span>
                                <strong :style="`color: ${getUserColor(message.actor && message.actor.name ? message.actor.name : '<?php echo s($corechatViewerName); ?>')}`"
                                        x-text="message.actor && message.actor.name ? message.actor.name : 'Sistema'"></strong>
                                <span x-text="message.actor && message.actor.role_label ? message.actor.role_label : 'Staff'"></span>
                                <span x-show="((tagFilter && tagFilter.active && tagFilter.scope !== 'topic') || (searchFilter && searchFilter.active && searchFilter.scope !== 'topic'))" x-text="'# ' + (message.channel_slug || 'canal') + ' / ' + (message.topic_title || 'topic')"></span>
                                <span x-text="timeLabel(message.created_at)"></span>
                            </div>
                            <div class="corechat-message-card__content prose prose-sm" x-html="message.body_html"></div>

                            <div class="corechat-message-card__actions">
                                <button type="button" aria-label="Apoyar" class="corechat-reaction-btn" @click="toggleSupport(message.id)">
                                    <span x-show="message.meta && message.meta.has_supported" style="color: var(--color-danger)"><i data-core-icon="heart" class="w-4 h-4 fill-current"></i></span><span x-show="!(message.meta && message.meta.has_supported)"><i data-core-icon="heart" class="w-4 h-4"></i></span>
                                </button>
                                <button type="button" aria-label="Favorito" @click.stop="toggleFavorite(message.id)">
                                    <span x-show="message.meta && message.meta.is_favorite" style="color: #eab308"><i data-core-icon="star" class="w-4 h-4 fill-current"></i></span><span x-show="!(message.meta && message.meta.is_favorite)"><i data-core-icon="star" class="w-4 h-4"></i></span>
                                </button>
                                <button type="button" aria-label="Citar" @click.stop="quoteMessage(message.id)"><i data-core-icon="reply" class="w-4 h-4"></i></button>
                                <button type="button" aria-label="Copiar link" @click.stop="copyLink(message.id)"><i data-core-icon="link" class="w-4 h-4"></i></button>
                                <template x-if="isAdmin()">
                                    <button type="button" aria-label="Eliminar" @click="deleteMessage(message.id)" style="color:var(--color-danger);"><i data-core-icon="trash-2" class="w-4 h-4"></i></button>
                                </template>
                            </div>

                            <div class="corechat-chip-row" x-show="(message.mentions || []).filter(mention => mention.status === 'updated').length > 0">
                                <template x-for="mention in (message.mentions || []).filter(mention => mention.status === 'updated')" :key="mention.entity_type + ':' + mention.entity_id + ':' + mention.label">
                                    <template x-if="mention.url">
                                        <a
                                            class="corechat-chip corechat-chip--mention"
                                            :class="{ 'is-updated': mention.status === 'updated', 'is-user': mention.type === 'user' }"
                                            :href="mention.url"
                                            data-core-pines-tooltip="1"
                                            data-tooltip-placement="top"
                                            :data-tooltip-content="(mention.type === 'user' ? 'Usuario' : (mention.entity_type || 'Entidad')) + ' · ' + (mention.label || '@mención')"
                                            x-text="mention.label || '@mención'"
                                        ></a>
                                    </template>
                                    <template x-if="!mention.url">
                                        <span class="corechat-chip corechat-chip--mention" :class="{ 'is-updated': mention.status === 'updated', 'is-user': mention.type === 'user' }" x-text="mention.label || '@mención'"></span>
                                    </template>
                                </template>
                            </div>
                            
                            <div class="corechat-reactions" x-show="message.meta && message.meta.support_count > 0">
                                <button type="button" class="corechat-reaction-btn" 
                                        :class="{'is-supported': message.meta && message.meta.has_supported}"
                                        @click="toggleSupport(message.id)">
                                    <span x-text="(message.meta && message.meta.has_supported) ? '❤️' : '🤍'"></span>
                                    <span x-text="message.meta.support_count"></span>
                                </button>
                            </div>
                        </div>
                    </article>
                </template>
                </template>
            </div>

        </div>
    </section>

    <div class="corechat-composer-backdrop" x-show="composerExpanded && activeChannelId > 0" x-cloak @keydown.escape.window="closeComposer('escape')">
        <div class="corechat-composer-dialog" role="dialog" aria-modal="true" :aria-label="composerMode === 'publication' ? 'Redactar publicación' : 'Responder a publicación'" @click.stop>
            <div class="corechat-composer-dialog__header">
                <div>
                    <span class="corechat-column__eyebrow" x-text="composerMode === 'publication' ? 'Nueva publicación' : 'Nuevo comentario'"></span>
                    <h2 x-text="composerMode === 'publication' ? '¿Qué quieres compartir con tu equipo?' : 'Responder a la publicación'"></h2>
                    <p x-show="composerMode === 'reply'">Tu respuesta quedará asociada a la publicación seleccionada.</p>
                </div>
                <button type="button" class="corechat-icon-btn" @click="closeComposer('close')" aria-label="Cerrar redacción"><i data-core-icon="x" class="w-4 h-4"></i></button>
            </div>

            <div class="corechat-composer">
                    <div class="corechat-composer__context" x-show="composerMode === 'reply'">
                        <span><i data-core-icon="reply" class="w-4 h-4"></i> Respondiendo dentro de la publicación</span>
                    </div>
                    <label class="corechat-publication-title" x-show="composerMode === 'publication'">
                        <span>Asunto y etiquetas</span>
                        <input type="text" class="<?php echo ui_field_classes('text'); ?>" x-model="publicationTitle" list="corechat-feed-tags" placeholder="#noticia #urgente sobre el #jueves" maxlength="180">
                        <datalist id="corechat-feed-tags">
                            <template x-for="tag in feedTags" :key="'suggestion-' + tag.slug">
                                <option :value="tag.label"></option>
                            </template>
                        </datalist>
                        <small>Usa al menos dos hashtags. Las etiquetas nuevas se incorporan automáticamente al feed.</small>
                    </label>
                    <div class="corechat-composer__toolbar">
                        <button type="button" class="corechat-toolbar-btn" :class="{ 'is-active': isToolbarActive('bold') }" @mousedown.prevent="toggleBold()" aria-label="Negrita">B</button>
                        <button type="button" class="corechat-toolbar-btn" :class="{ 'is-active': isToolbarActive('italic') }" @mousedown.prevent="toggleItalic()" aria-label="Cursiva">I</button>
                        <button type="button" class="corechat-toolbar-btn" @mousedown.prevent="insertMentionTrigger()" aria-label="Mencionar">@</button>
                        <button type="button" class="corechat-toolbar-btn" @click.prevent.stop="openMediaDialog('image')" aria-label="Insertar imagen remota" title="Insertar imagen remota">🖼</button>
                        <button type="button" class="corechat-toolbar-btn" @click.prevent.stop="openMediaDialog('youtube')" aria-label="Insertar video de YouTube" title="Insertar video de YouTube">▶</button>
                        <button type="button" class="corechat-toolbar-btn" :class="{ 'is-active': isToolbarActive('bulletList') }" @mousedown.prevent="toggleBulletList()" aria-label="Lista">•</button>
                        <button type="button" class="corechat-toolbar-btn" :class="{ 'is-active': isToolbarActive('codeBlock') }" @mousedown.prevent="toggleCodeBlock()" aria-label="Código">&lt;/&gt;</button>
                    </div>
                    <div class="corechat-composer__canvas">
                        <div x-ignore>
                            <div id="corechat-editor" class="corechat-editor"></div>
                        </div>
                        <div class="corechat-composer__actions">
                            <span class="corechat-composer__placeholder">@ menciona · # etiqueta · selecciona una sugerencia · imagen · vídeo · Ctrl+Enter para enviar</span>
                            <button type="button" class="corechat-send-btn" @click="sendMessage()" :disabled="sending || !editorReady">
                                <span x-text="sending ? 'Guardando...' : (composerMode === 'publication' ? 'Publicar en el feed' : 'Responder')"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="corechat-dialog-backdrop" x-show="mediaDialogOpen" x-cloak>
                <div class="corechat-dialog" @click.stop @keydown.escape.window="closeMediaDialog()">
                    <div class="corechat-dialog__header">
                        <div>
                            <strong x-text="mediaDialogType === 'youtube' ? 'Insertar video de YouTube' : 'Insertar imagen remota'"></strong>
                            <p x-text="mediaDialogType === 'youtube' ? 'Pega un enlace de YouTube para incrustarlo en un tamaño fijo.' : 'Pega un enlace directo a la imagen para mostrarla en un marco estándar.'"></p>
                        </div>
                        <button type="button" class="corechat-icon-btn" @click="closeMediaDialog()" aria-label="Cerrar">✕</button>
                    </div>
                    <label class="corechat-dialog__field">
                        <span x-text="mediaDialogType === 'youtube' ? 'URL de YouTube' : 'URL directa de imagen'"></span>
                        <input
                            x-ref="mediaUrlInput"
                            x-model.trim="mediaDialogUrl"
                            type="url"
                            class="<?php echo ui_field_classes('text'); ?>"
                            :placeholder="mediaDialogType === 'youtube' ? 'https://www.youtube.com/watch?v=...' : 'https://servidor.com/imagen.jpg'"
                            @keydown.enter.prevent="submitMediaDialog()"
                        >
                    </label>
                    <p class="corechat-dialog__error" x-show="mediaDialogError" x-text="mediaDialogError"></p>
                    <div class="corechat-dialog__actions">
                        <button type="button" class="corechat-toolbar-btn" @click="closeMediaDialog()">Cancelar</button>
                        <button type="button" class="corechat-send-btn" @click="submitMediaDialog()">Insertar</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script data-fragment-script="corechat-view">
(() => {
  window.__corechatBootPayload = <?php echo json_encode($corechatBootstrapPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
  window.__corechatInitialTopicPayload = <?php echo json_encode($corechatInitialTopicPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
  window.__corechatInitialFeedPayload = <?php echo json_encode($corechatInitialFeedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
  window.__corechatViewer = <?php echo json_encode($corechatViewer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
  if (window.CoreChatLauncher && typeof window.CoreChatLauncher.refresh === 'function') {
    window.CoreChatLauncher.refresh();
  }
})();
</script>
