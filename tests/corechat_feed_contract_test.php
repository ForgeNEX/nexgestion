<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$common = file_get_contents($root . '/actions/corechat/_common.php');
$feedAction = file_get_contents($root . '/actions/corechat/feed.php');
$router = file_get_contents($root . '/router.php');
$view = file_get_contents($root . '/views/corechat.php');
$shell = file_get_contents($root . '/assets/js/corechat-shell.js');
$css = file_get_contents($root . '/assets/css/corechat.css');

$assertions = [
    'channel feed payload exists' => str_contains($common, 'function corechat_channel_feed_payload'),
    'feed has aggregate tag cloud' => str_contains($common, 'function corechat_fetch_channel_tag_cloud') && str_contains($common, "'tags' => corechat_fetch_channel_tag_cloud"),
    'feed supports pagination' => str_contains($common, "'has_more' => count(\$allTopics)") && str_contains($feedAction, "['page']"),
    'title hashtags are persisted with OP' => str_contains($common, 'corechat_extract_title_hashtags((string) ($topic[\'title\'] ?? \'\'))'),
    'feed action uses channel payload' => str_contains($feedAction, 'corechat_channel_feed_payload'),
    'feed route is allowlisted' => str_contains($router, "'feed'") && str_contains($router, "view === 'corechat'"),
    'view passes initial feed payload' => str_contains($view, 'corechatInitialFeedPayload') && str_contains($view, 'corechatApp(window.__corechatBootPayload || null, window.__corechatInitialTopicPayload || null, window.__corechatInitialFeedPayload || null)'),
    'view renders publication root' => str_contains($view, 'Publicación original') && str_contains($view, 'corechat-feed-message--op'),
    'view renders replies below publication' => str_contains($view, 'corechat-feed-replies') && str_contains($view, 'startFeedReply(post.topic.id)'),
    'shell loads channel feed' => str_contains($shell, 'const feedBaseUrl') && str_contains($shell, 'loadChannelFeed'),
    'shell creates topic and OP' => str_contains($shell, 'publishPublication') && str_contains($shell, 'topicCreateUrl') && str_contains($shell, 'messagePostUrl'),
    'shell supports local hashtag feed filtering' => str_contains($shell, 'setFeedTagFilter'),
    'feed composer requires hashtag subject' => str_contains($view, 'Asunto y etiquetas') && str_contains($shell, 'al menos dos hashtags'),
    'feed has visible tag rail' => str_contains($view, 'corechat-feed-tagrail') && str_contains($view, 'loadMoreFeed'),
    'feed visual hierarchy exists' => str_contains($css, '.corechat-feed-post') && str_contains($css, '.corechat-stage.is-feed'),
    'feed uses one modal composer' => str_contains($view, 'corechat-composer-backdrop') && str_contains($view, 'closeComposer(\'away\')') && !str_contains($view, 'corechat-composer-minimized'),
    'composer resets after close or send' => str_contains($shell, 'closeComposer: function') && str_contains($shell, "this.closeComposer('sent')"),
    'channel filters are removed from visual header' => !str_contains($view, '>Todos</button>') && !str_contains($view, '>Equipo</button>') && !str_contains($view, '>Clientes</button>'),
    'tag rail has a persisted resizer' => str_contains($view, "startColumnResize('rail'") && str_contains($shell, "columnLayout.rail") && str_contains($shell, 'columnLayoutStorageKey'),
    'feed reply preserves viewport' => str_contains($shell, 'captureFeedScrollPosition') && str_contains($shell, 'appendFeedReply') && str_contains($shell, 'restoreFeedScrollPosition'),
    'tag cloud ignores archived message history and deduplicates topics' => str_contains($common, "t.status <> 'archived'") && str_contains($common, "GROUP BY h.id, h.slug, h.label, mh.topic_id"),
    'editor suggestions stay above composer modal' => str_contains($css, '.corechat-editor-suggest') && str_contains($css, 'z-index: 1400'),
    'media dialogs open after click without backdrop race' => str_contains($view, "@click.prevent.stop=\"openMediaDialog('image')\"") && str_contains($view, "@click.prevent.stop=\"openMediaDialog('youtube')\""),
    'feed header removes redundant eyebrow and subtitle' => str_contains($view, "'is-feed-header': feedMode") && str_contains($view, "x-show=\"!feedMode\" x-text=\"'Topic activo'\"") && str_contains($view, 'corechat-stage__compact-meta'),
    'search panel is anchored inside header' => str_contains($view, '<div class="corechat-stage__search"') && str_contains($css, '.corechat-stage__search') && str_contains($shell, 'input.focus({ preventScroll: true })'),
    'search input uses integrated focus ring' => str_contains($css, '.corechat-search-box__input:focus-visible') && str_contains($css, 'outline: none !important'),
    'topic management requires channel access' => str_contains($common, 'if (!corechat_user_can_access_channel_row($topicRow, $viewerId, (int) ($viewer[\'group_id\'] ?? 0), $pdo))') && str_contains($common, 'function corechat_user_can_manage_topic'),
    'archived topics reject direct posts' => str_contains($common, "if ((string) (\$topic['status'] ?? 'open') === 'archived')") && str_contains($common, 'Este topic está archivado.'),
];

$failed = [];
foreach ($assertions as $label => $passed) {
    if (!$passed) {
        $failed[] = $label;
    }
}

if ($failed !== []) {
    fwrite(STDERR, "CoreChat feed contract failed:\n - " . implode("\n - ", $failed) . "\n");
    exit(1);
}

echo 'CoreChat feed contract passed (' . count($assertions) . " assertions).\n";
