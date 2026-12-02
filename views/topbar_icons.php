<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

declare(strict_types=1);

use App\Marketplace\ControlPlaneClient;
use App\Marketplace\TenantModuleCatalog;

// views/topbar_icons.php - Iconos core + montajes de módulos en topbar

if (!isset($gestor_modulos)) {
    require_once __DIR__ . '/../db.php';
    require_once __DIR__ . '/../helpers.php';
    require_once __DIR__ . '/../src/Notifications/core_activity_notifications.php';
    require_once __DIR__ . '/../src/Modulos/GestorModulos.php';
    $gestor_modulos = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__));
} elseif (!function_exists('s')) {
    require_once __DIR__ . '/../helpers.php';
}
if (!function_exists('core_notif_purge_orphans')) {
    require_once __DIR__ . '/../src/Notifications/core_activity_notifications.php';
}

$currentUserId = 0;
if (isset($current_user_id) && (int) $current_user_id > 0) {
    $currentUserId = (int) $current_user_id;
} elseif (isset($current_user['id']) && (int) $current_user['id'] > 0) {
    $currentUserId = (int) $current_user['id'];
} elseif (isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
    $currentUserId = (int) $_SESSION['user_id'];
}

$notificationItems = [];
$notificationUnread = 0;
$notificationAttentionTableExists = function_exists('app_notification_attention_table_exists')
    && app_notification_attention_table_exists($pdo);
$tableExists = static function (PDO $pdo, string $tableName): bool {
    static $cache = [];
    $key = strtolower($tableName);
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
        $stmt->execute([':name' => $tableName]);
        return $cache[$key] = (bool) $stmt->fetchColumn();
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
    $stmt->execute([':name' => $tableName]);
    return $cache[$key] = ((int) $stmt->fetchColumn()) > 0;
};
$formatNotifMeta = static function (string $createdAt): string {
    $ts = strtotime($createdAt);
    if ($ts === false) {
        return '';
    }

    $delta = time() - $ts;
    if ($delta < 60) {
        return 'Ahora';
    }
    if ($delta < 3600) {
        return (string) max(1, (int) floor($delta / 60)) . 'm';
    }
    if ($delta < 86400) {
        return (string) max(1, (int) floor($delta / 3600)) . 'h';
    }

    return date('d/m H:i', $ts);
};

if ($currentUserId > 0) {
    try {
        $readVisibleSince = date('Y-m-d H:i:s', time() - (3 * 24 * 60 * 60));
        $shouldPurgeOrphans = true;
        if (function_exists('app_cache')) {
            try {
                $purgeThrottleKey = 'notifications:purge-orphans:' . $currentUserId;
                if (app_cache()->get($purgeThrottleKey) !== null) {
                    $shouldPurgeOrphans = false;
                } else {
                    app_cache()->set($purgeThrottleKey, 1, 60);
                }
            } catch (Throwable $e) {
                // Si la caché no está disponible, conservar la limpieza como fallback.
            }
        }
        if ($shouldPurgeOrphans) {
            core_notif_purge_orphans($pdo, $currentUserId, $readVisibleSince);
        }
        if ($tableExists($pdo, 'notifications')) {
            $stmtUnread = $pdo->prepare("\n                SELECT COUNT(*)\n                FROM notifications\n                WHERE (user_id = :uid OR user_id IS NULL)\n                  AND is_read = 0\n            ");
            $stmtUnread->execute([':uid' => $currentUserId]);
            $notificationUnread += (int) $stmtUnread->fetchColumn();

            $attentionJoin = $notificationAttentionTableExists
                ? ' LEFT JOIN notification_attention na ON na.notification_id = n.id AND na.user_id = :attention_uid '
                : '';
            $attentionSelect = $notificationAttentionTableExists
                ? ', na.id AS attention_id, na.state AS attention_state, na.snoozed_until AS attention_snoozed_until'
                : ', NULL AS attention_id, NULL AS attention_state, NULL AS attention_snoozed_until';
            $attentionFilter = $notificationAttentionTableExists
                ? " AND (na.id IS NULL OR na.state <> 'snoozed' OR na.snoozed_until IS NULL OR na.snoozed_until <= CURRENT_TIMESTAMP)"
                : '';
            $stmtItems = $pdo->prepare("\n                SELECT n.id, n.type, n.message, n.href, n.is_read, n.created_at{$attentionSelect}\n                FROM notifications n{$attentionJoin}\n                WHERE (n.user_id = :uid OR n.user_id IS NULL)\n                  AND (\n                        n.is_read = 0\n                        OR n.created_at >= :read_visible_since\n                      ){$attentionFilter}\n                ORDER BY n.id DESC\n                LIMIT 12\n            ");
            $stmtItems->execute([
                ':uid' => $currentUserId,
                ':read_visible_since' => $readVisibleSince,
                ...($notificationAttentionTableExists ? [':attention_uid' => $currentUserId] : []),
            ]);
            $rows = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $notificationItems[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'source' => 'notifications',
                    'type' => (string) ($row['type'] ?? 'info'),
                    'message' => trim((string) ($row['message'] ?? '')),
                    'href' => trim((string) ($row['href'] ?? '')),
                    'is_read' => (int) ($row['is_read'] ?? 0) === 1,
                    'is_attention' => (int) ($row['attention_id'] ?? 0) > 0
                        && (string) ($row['attention_state'] ?? '') === 'open',
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'meta' => $formatNotifMeta((string) ($row['created_at'] ?? '')),
                ];
            }
        }

        if ($tableExists($pdo, 'chat_notifications')) {
            $stmtChatUnread = $pdo->prepare("\n                SELECT COUNT(*)\n                FROM chat_notifications\n                WHERE user_id = :uid\n                  AND is_read = 0\n            ");
            $stmtChatUnread->execute([':uid' => $currentUserId]);
            $notificationUnread += (int) $stmtChatUnread->fetchColumn();

            $stmtChatItems = $pdo->prepare("\n                SELECT cn.id, cn.notification_type, cn.is_read, cn.created_at, cn.channel_id, cn.topic_id,\n                       ct.title AS topic_title, cc.slug AS channel_slug, cu.name AS actor_name\n                FROM chat_notifications cn\n                LEFT JOIN chat_topics ct ON ct.id = cn.topic_id\n                LEFT JOIN chat_channels cc ON cc.id = cn.channel_id\n                LEFT JOIN chat_messages cm ON cm.id = cn.message_id\n                LEFT JOIN users cu ON cu.id = cm.user_id\n                WHERE cn.user_id = :uid\n                  AND (\n                        cn.is_read = 0\n                        OR cn.created_at >= :read_visible_since\n                      )\n                ORDER BY cn.id DESC\n                LIMIT 12\n            ");
            $stmtChatItems->execute([
                ':uid' => $currentUserId,
                ':read_visible_since' => $readVisibleSince,
            ]);
            $chatRows = $stmtChatItems->fetchAll(PDO::FETCH_ASSOC);

            foreach ($chatRows as $row) {
                $topicId = (int) ($row['topic_id'] ?? 0);
                $channelId = (int) ($row['channel_id'] ?? 0);
                $topicTitle = trim((string) ($row['topic_title'] ?? 'CoreChat'));
                $actorName = trim((string) ($row['actor_name'] ?? 'Alguien'));
                $message = $actorName . ' te ha mencionado en CoreChat';
                if ($topicTitle !== '') {
                    $message .= ': ' . $topicTitle;
                }
                $href = 'admin.php?view=corechat';
                if ($channelId > 0) {
                    $href .= '&channel_id=' . $channelId;
                }
                if ($topicId > 0) {
                    $href .= '&topic_id=' . $topicId;
                }
                $notificationItems[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'source' => 'corechat',
                    'type' => (string) ($row['notification_type'] ?? 'mention'),
                    'message' => $message,
                    'href' => $href,
                    'is_read' => (int) ($row['is_read'] ?? 0) === 1,
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'meta' => $formatNotifMeta((string) ($row['created_at'] ?? '')),
                ];
            }
        }

        usort($notificationItems, static function (array $a, array $b): int {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        $notificationItems = array_slice($notificationItems, 0, 12);
    } catch (Throwable $e) {
        $notificationItems = [];
        $notificationUnread = 0;
    }
}

$notificationItems = array_values(array_filter($notificationItems, static function (array $item): bool {
    return trim((string) ($item['href'] ?? '')) !== '';
}));

$typeMap = [
    'info' => ['label' => 'Info', 'class' => 'text-blue-700', 'accent' => 'info'],
    'warning' => ['label' => 'Aviso', 'class' => 'text-amber-700', 'accent' => 'warning'],
    'success' => ['label' => 'OK', 'class' => 'text-emerald-700', 'accent' => 'success'],
    'error' => ['label' => 'Error', 'class' => 'text-rose-700', 'accent' => 'danger'],
    'mention' => ['label' => 'Chat', 'class' => 'text-sky-700', 'accent' => 'special'],
];

$topbar_mounts = $gestor_modulos->obtenerMontajes('topbar.icons', isset($current_group_id) ? (int) $current_group_id : null);
$topbar_group_id = isset($current_group_id) ? (int) $current_group_id : (int) ($current_user['group_id'] ?? 0);
$can_open_internal_store = false;
$topbar_store_modules = [];
$topbar_owned_store_modules = [];
$topbar_local_module_states = [];
$topbar_module_rows = $gestor_modulos->obtenerModulos();
foreach ($topbar_module_rows as $topbarModuleRow) {
    $topbarSlug = strtolower(trim((string) ($topbarModuleRow['slug'] ?? '')));
    if ($topbarSlug !== '') {
        $topbar_local_module_states[$topbarSlug] = [
            'installed' => (bool) ($topbarModuleRow['installed'] ?? false),
            'enabled' => (bool) ($topbarModuleRow['enabled'] ?? false),
        ];
    }
}
$topbar_tenant_billing_summary = null;
$topbar_tenant_billing_error = null;
$topbar_store_error = null;
$loadTopbarRemote = static function (string $cacheKey, callable $loader): array {
    if (function_exists('app_cache')) {
        try {
            $cached = app_cache()->get($cacheKey);
            if (is_array($cached) && array_key_exists('ok', $cached)) {
                return $cached;
            }
        } catch (Throwable $e) {
            // La topbar debe continuar aunque falle la caché.
        }
    }

    $result = $loader();
    if (function_exists('app_cache')) {
        try {
            app_cache()->set($cacheKey, $result, 60);
        } catch (Throwable $e) {
            // La respuesta remota sigue siendo válida aunque no pueda cachearse.
        }
    }
    return $result;
};
if ($can_open_internal_store) {
    $topbar_catalog = new TenantModuleCatalog($pdo);
    $topbar_local_index = $topbar_catalog->indexed();
    $tenantSlugForBilling = strtolower(trim((string) app_env('TENANT_SLUG', '')));
    if ($tenantSlugForBilling !== '') {
        try {
            $controlPlaneClient = new ControlPlaneClient(
                defined('CONTROL_PLANE_URL') ? CONTROL_PLANE_URL : '',
                defined('MODULE_STORE_CRM_ID') ? MODULE_STORE_CRM_ID : '',
                defined('MODULE_STORE_SHARED_SECRET') ? MODULE_STORE_SHARED_SECRET : '',
            );
            $catalogResp = $loadTopbarRemote(
                'topbar:tenant-store-catalog:' . sha1($tenantSlugForBilling),
                static fn(): array => $controlPlaneClient->fetchTenantStoreCatalog($tenantSlugForBilling)
            );
            if ((bool) ($catalogResp['ok'] ?? false) && is_array($catalogResp['modules'] ?? null)) {
                foreach ((array) $catalogResp['modules'] as $remoteModule) {
                    if (!is_array($remoteModule)) {
                        continue;
                    }
                    $slug = strtolower(trim((string) ($remoteModule['slug'] ?? '')));
                    if ($slug === '') {
                        continue;
                    }
                    $localModule = is_array($topbar_local_index[$slug] ?? null) ? $topbar_local_index[$slug] : [];
                    $mergedModule = array_merge($localModule, $remoteModule);
                    $mergedModule['slug'] = $slug;
                    $mergedModule['owned'] = array_key_exists('owned', $remoteModule)
                        ? (bool) $remoteModule['owned']
                        : $topbar_catalog->isOwned($mergedModule);
                    $topbar_store_modules[] = $mergedModule;
                    if (!empty($mergedModule['owned'])) {
                        $topbar_owned_store_modules[] = $mergedModule;
                    }
                }
            } else {
                $topbar_store_error = trim((string) ($catalogResp['error'] ?? ''));
            }
            $billingResp = $loadTopbarRemote(
                'topbar:tenant-billing-summary:' . sha1($tenantSlugForBilling),
                static fn(): array => $controlPlaneClient->fetchTenantBillingSummary($tenantSlugForBilling)
            );
            if ((bool) ($billingResp['ok'] ?? false) && is_array($billingResp['snapshot'] ?? null)) {
                $topbar_tenant_billing_summary = $billingResp['snapshot'];
            } else {
                $topbar_tenant_billing_error = trim((string) ($billingResp['error'] ?? ''));
            }
        } catch (Throwable $e) {
            $topbar_store_error = $topbar_store_error ?: $e->getMessage();
            $topbar_tenant_billing_error = $e->getMessage();
        }
    } else {
        $topbar_store_error = 'TENANT_SLUG no está configurado en este CRM.';
    }
    if ($topbar_owned_store_modules === [] && $topbar_local_index !== []) {
        foreach ($topbar_local_index as $slug => $localModule) {
            if (!$topbar_catalog->isOwned($localModule)) {
                continue;
            }
            $localModule['owned'] = true;
            $topbar_owned_store_modules[] = $localModule;
        }
    }
    if ($topbar_store_modules === [] && $topbar_owned_store_modules !== []) {
        $topbar_store_modules = $topbar_owned_store_modules;
    }
}
$format_module_price = static function (array $billing): string {
    $amount = (int) ($billing['amount_cents'] ?? 0);
    if ($amount <= 0) {
        return 'Gratis';
    }
    return number_format($amount / 100, 2, ',', '.') . ' €' . (($billing['billing_type'] ?? 'one_time') === 'monthly' ? '/mes' : ' pago único');
};
$format_topbar_amount = static function (int $amountCents, string $billingType): string {
    $label = number_format($amountCents / 100, 2, ',', '.') . ' €';
    return $billingType === 'monthly' ? ($label . '/mes') : ($label . ' pago único');
};
$topbar_tenant_billing_summary = is_array($topbar_tenant_billing_summary ?? null) ? $topbar_tenant_billing_summary : null;
$topbar_tenant_billing_lines = is_array($topbar_tenant_billing_summary['billing_lines'] ?? null) ? $topbar_tenant_billing_summary['billing_lines'] : [];
$topbar_tenant_direct_purchases = is_array($topbar_tenant_billing_summary['direct_purchases'] ?? null) ? $topbar_tenant_billing_summary['direct_purchases'] : [];
$topbar_tenant_invoice_events = is_array($topbar_tenant_billing_summary['invoice_events'] ?? null) ? $topbar_tenant_billing_summary['invoice_events'] : [];

/* La pareja claro/oscuro pertenece al tema, no a una inversión local. Cuando
 * este fragmento se recarga por HTMX no hereda las variables de admin.php,
 * por eso resuelve de nuevo el tema activo antes de decidir si muestra el
 * conmutador. */
$topbar_active_theme = is_array($active_theme ?? null) ? $active_theme : null;
if ($topbar_active_theme === null && class_exists(\App\Themes\ThemeManager::class)) {
    $topbar_theme_slug = null;
    if ($currentUserId > 0) {
        try {
            $topbarThemeStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
            $topbarThemeStmt->execute([':user_id' => $currentUserId, ':setting_key' => 'theme_slug']);
            $topbar_theme_slug = (string) ($topbarThemeStmt->fetchColumn() ?: '') ?: null;
        } catch (Throwable $e) {
            $topbar_theme_slug = null;
        }
    }
    $topbar_active_theme = (new \App\Themes\ThemeManager(dirname(__DIR__) . '/themes'))->resolveTheme($topbar_theme_slug);
}
$topbar_theme_meta = is_array($topbar_active_theme['meta'] ?? null) ? $topbar_active_theme['meta'] : [];
$topbar_theme_counterpart = strtolower(trim((string) ($topbar_theme_meta['counterpart'] ?? '')));
$topbar_theme_is_dark = strtolower(trim((string) ($topbar_theme_meta['appearance'] ?? 'light'))) === 'dark';
$topbar_theme_toggle_available = $topbar_theme_counterpart !== ''
    && class_exists(\App\Themes\ThemeManager::class)
    && (new \App\Themes\ThemeManager(dirname(__DIR__) . '/themes'))->isValidThemeSlug($topbar_theme_counterpart);
?>

<?php if ($topbar_theme_toggle_available): ?>
    <button type="button"
            data-theme-toggle="1"
            data-theme-toggle-slug="<?php echo s($topbar_theme_counterpart); ?>"
            data-theme-toggle-url="<?php echo s(app_path('actions/usuarios/save_setting.php')); ?>"
            data-theme-toggle-refresh-url="<?php echo s(app_path('router.php?view=topbar_icons_fragment')); ?>"
            class="<?php echo ui_button_classes('ghost', 'sm', true); ?>"
            aria-label="<?php echo $topbar_theme_is_dark ? 'Activar modo claro' : 'Activar modo oscuro'; ?>"
            aria-pressed="<?php echo $topbar_theme_is_dark ? 'true' : 'false'; ?>"
            title="<?php echo $topbar_theme_is_dark ? 'Activar modo claro' : 'Activar modo oscuro'; ?>">
        <i <?php echo core_icon_attrs($topbar_theme_is_dark ? 'sun' : 'moon', 'h-5 w-5'); ?>></i>
    </button>
<?php endif; ?>

<div class="relative" id="notifications-root"
     data-mark-read-url="<?php echo s(app_path('actions/notifications/mark_read.php')); ?>"
     data-mark-all-url="<?php echo s(app_path('actions/notifications/mark_all_read.php')); ?>"
     data-snooze-url="<?php echo s(app_path('actions/notifications/snooze.php')); ?>">
    <button id="notifications-toggle" type="button" class="<?php echo ui_button_classes('ghost', 'sm', true); ?> relative" title="Notificaciones">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
        <span id="notif-count-badge"
              data-count="<?php echo (int) $notificationUnread; ?>"
              <?php if ($notificationUnread > 0): ?>
              class="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 px-1 inline-flex items-center justify-center rounded-full bg-tertiary text-white text-[9px] font-bold"
              <?php endif; ?>><?php echo $notificationUnread > 0 ? (int) min($notificationUnread, 99) : ''; ?></span>
    </button>

    <div id="notifications-menu" class="hidden fixed w-96 max-w-[92vw] bg-surface border border-secondary/20 rounded-md shadow-xl overflow-hidden z-[360]">
        <div class="px-3 py-2 border-b border-secondary/10 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <p class="label-mono text-[9px] text-secondary">Notificaciones</p>
                <span id="notif-count-panel" class="label-mono text-[9px] text-tertiary"><?php echo (int) $notificationUnread; ?></span>
            </div>
            <button id="notifications-mark-all" type="button" class="label-mono text-[9px] text-secondary hover:text-tertiary transition-colors <?php echo $notificationUnread > 0 ? '' : 'hidden'; ?>">Marcar todo</button>
        </div>

        <div id="notifications-list" class="max-h-[360px] overflow-y-auto">
            <?php if (empty($notificationItems)): ?>
                <p id="notifications-empty" class="px-3 py-4 label-mono text-[9px] text-secondary">Sin notificaciones.</p>
            <?php else: ?>
                <p id="notifications-empty" class="px-3 py-4 label-mono text-[9px] text-secondary hidden">Sin notificaciones.</p>
                <?php foreach ($notificationItems as $item): ?>
                    <?php
                    $itemType = (string) ($item['type'] ?? 'info');
                    $itemMeta = $typeMap[$itemType] ?? ['label' => strtoupper(substr($itemType, 0, 8)), 'class' => 'text-blue-700', 'accent' => 'info'];
                    $itemRead = (bool) ($item['is_read'] ?? false);
                    $itemHref = (string) ($item['href'] ?? '');
                    if ($itemHref === '') {
                        continue;
                    }
                    $itemRouterHref = (string) preg_replace('~(^|/)admin\.php(?=\?|$)~i', '$1router.php', $itemHref);
                    $itemAdminHref = (string) preg_replace('~(^|/)router\.php(?=\?|$)~i', '$1admin.php', $itemRouterHref);
                    ?>
                    <div class="px-3 py-2 border-b border-secondary/10 last:border-b-0 hover:bg-neutral/40 transition-colors <?php echo $itemRead ? '' : 'bg-neutral/40'; ?>"
                         data-ds-accent="<?php echo s((string) ($itemMeta['accent'] ?? 'info')); ?>"
                         data-notification-item="1"
                         data-notification-id="<?php echo (int) ($item['id'] ?? 0); ?>"
                         data-notification-source="<?php echo s((string) ($item['source'] ?? 'notifications')); ?>"
                         data-notification-href="<?php echo s($itemRouterHref); ?>"
                         data-notification-read="<?php echo $itemRead ? '1' : '0'; ?>">
                        <div class="flex items-start justify-between gap-3">
                            <button type="button" data-notification-open="1" class="min-w-0 flex-1 text-left">
                                <p data-ds-accent-role="text" class="label-mono text-[9px] <?php echo s((string) $itemMeta['class']); ?>"><?php echo s((string) $itemMeta['label']); ?></p>
                                <p class="text-xs text-primary font-semibold truncate"><?php echo s((string) ($item['message'] ?? '')); ?></p>
                            </button>
                            <a href="<?php echo s($itemAdminHref); ?>"
                               hx-get="<?php echo s($itemRouterHref); ?>"
                               hx-target="#main-content"
                               hx-push-url="<?php echo s($itemAdminHref); ?>"
                               data-notification-nav-link="1"
                               class="hidden"
                               tabindex="-1"
                               aria-hidden="true"></a>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="label-mono text-[8px] text-secondary whitespace-nowrap"><?php echo s((string) ($item['meta'] ?? '')); ?></span>
                                <?php if (!empty($item['is_attention'])): ?>
                                    <button type="button"
                                            data-notification-snooze="1"
                                            data-snooze-minutes="1440"
                                            class="label-mono text-[8px] text-secondary hover:text-tertiary transition-colors">Aplazar</button>
                                <?php endif; ?>
                                <button type="button"
                                        data-notification-mark-read="1"
                                        class="label-mono text-[8px] text-secondary hover:text-tertiary transition-colors <?php echo $itemRead ? 'hidden' : ''; ?>">Leída</button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($can_open_internal_store): ?>
    <?php $topbar_store_accents = ['primary', 'success', 'warning', 'special', 'info']; ?>
    <div id="internal-module-store"
         data-core-pines-modal-root="1"
         data-core-pines-modal-variant="settings"
         data-core-pines-modal-size="wide"
         hidden
         aria-hidden="true"
         class="core-pines-modal core-pines-modal--settings core-pines-modal--wide nx-store-modal">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog"
                     aria-modal="true"
                     aria-labelledby="internal-module-store-title"
                     aria-describedby="internal-module-store-description"
                     tabindex="-1"
                     data-core-pines-modal-dialog="1"
                     class="core-pines-modal__dialog nx-store-dialog">
                <header class="core-pines-modal__header">
                    <div class="nx-store-heading">
                        <span data-ds-component="icon-tile" data-ds-accent="primary" data-ds-accent-role="icon" class="nx-store-heading__icon" aria-hidden="true">
                            <i <?php echo core_icon_attrs('store', 'h-5 w-5'); ?>></i>
                        </span>
                        <div>
                            <p class="core-pines-modal__eyebrow">Catálogo del tenant</p>
                            <h2 id="internal-module-store-title" class="core-pines-modal__title">Tienda de módulos</h2>
                            <p id="internal-module-store-description" class="core-pines-modal__description">Explora, gestiona y revisa los módulos asociados a este CRM.</p>
                        </div>
                    </div>
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar tienda de módulos">
                        <i <?php echo core_icon_attrs('x', 'h-5 w-5'); ?>></i>
                    </button>
                </header>

                <div class="core-pines-modal__content core-pines-tabs nx-store-content"
                     data-core-pines-tabs="1"
                     data-core-pines-tabs-variant="line">
                    <div class="nx-store-toolbar">
                        <nav class="core-pines-tabs__list nx-store-tabs" role="tablist" aria-label="Secciones de la tienda">
                            <button id="internal-store-tab-explorar" type="button" role="tab" aria-controls="internal-store-panel-explorar" aria-selected="true" tabindex="0" data-core-pines-tab-trigger="1" data-internal-store-tab="explorar" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">
                                <i <?php echo core_icon_attrs('sparkles', 'h-4 w-4'); ?>></i>
                                <span>Explorar</span>
                            </button>
                            <button id="internal-store-tab-directorio" type="button" role="tab" aria-controls="internal-store-panel-directorio" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" data-internal-store-tab="directorio" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">
                                <i <?php echo core_icon_attrs('package-check', 'h-4 w-4'); ?>></i>
                                <span>Mi directorio</span>
                            </button>
                            <button id="internal-store-tab-gastos" type="button" role="tab" aria-controls="internal-store-panel-gastos" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" data-internal-store-tab="gastos" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">
                                <i <?php echo core_icon_attrs('receipt-text', 'h-4 w-4'); ?>></i>
                                <span>Mis gastos</span>
                            </button>
                        </nav>

                        <div class="nx-store-search" data-internal-store-search-region>
                            <label for="internal-module-store-search" class="nx-store-search__label">Buscar en el catálogo</label>
                            <div class="nx-store-search__control">
                                <i <?php echo core_icon_attrs('search', 'nx-store-search__icon h-4 w-4'); ?>></i>
                                <input id="internal-module-store-search"
                                       data-internal-store-search
                                       type="search"
                                       class="core-pines-modal__input pl-9 pr-10 <?php echo ui_field_classes('text'); ?>"
                                       placeholder="Nombre, función o identificador…"
                                       autocomplete="off"
                                       aria-describedby="internal-module-store-results"
                                       <?php echo $topbar_store_modules === [] ? 'disabled' : ''; ?>>
                                <button type="button" data-internal-store-search-clear class="nx-store-search__clear" aria-label="Limpiar búsqueda" hidden>
                                    <i <?php echo core_icon_attrs('x', 'h-4 w-4'); ?>></i>
                                </button>
                            </div>
                            <p id="internal-module-store-results" data-internal-store-results class="nx-store-search__results" aria-live="polite"><?php echo count($topbar_store_modules); ?> módulos disponibles</p>
                        </div>
                    </div>

                    <div class="core-pines-modal__body nx-store-body">
                <section id="internal-store-panel-explorar" role="tabpanel" aria-labelledby="internal-store-tab-explorar" data-core-pines-tabs-panel="1" class="core-pines-tabs__panel nx-store-panel">
                <?php if ($topbar_store_error !== null && $topbar_store_error !== ''): ?>
                    <aside class="nx-store-notice" role="status" data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="indicator">
                        <span class="nx-store-notice__icon" aria-hidden="true"><i <?php echo core_icon_attrs('triangle-alert', 'h-4 w-4'); ?>></i></span>
                        <div class="min-w-0">
                            <p class="nx-store-notice__title">Catálogo comercial no conectado</p>
                            <p class="nx-store-notice__copy"><?php echo $topbar_store_modules === [] ? 'Configura la conexión del tenant para cargar la oferta oficial.' : 'Mientras se restablece la conexión, mostramos los módulos disponibles en este CRM.'; ?></p>
                            <details class="nx-store-notice__details">
                                <summary>Ver detalle técnico</summary>
                                <p><?php echo s($topbar_store_error); ?></p>
                            </details>
                        </div>
                    </aside>
                <?php endif; ?>
                <?php if ($topbar_store_modules === []): ?>
                    <div class="admin-soft-panel rounded-2xl p-8 text-center">
                        <p class="font-bold text-primary">El catálogo aún no está disponible.</p>
                        <p class="mt-2 text-sm text-secondary">Cuando el Panel publique el catálogo oficial aparecerá aquí para compra directa.</p>
                    </div>
                <?php else: ?>
                    <div data-internal-store-grid class="nx-store-grid">
                        <?php foreach ($topbar_store_modules as $module): ?>
                            <?php
                            $billing = is_array($module['billing'] ?? null) ? $module['billing'] : [];
                            $moduleSlug = strtolower(trim((string) ($module['slug'] ?? '')));
                            $locallyInstalled = !empty($topbar_local_module_states[$moduleSlug]['installed']);
                            $storeAccent = $topbar_store_accents[abs((int) crc32((string) ($module['slug'] ?? ''))) % count($topbar_store_accents)];
                            ?>
                            <article data-internal-store-card data-search="<?php echo s(mb_strtolower((string) ($module['name'] ?? '') . ' ' . (string) ($module['slug'] ?? '') . ' ' . (string) ($module['description'] ?? ''), 'UTF-8')); ?>" class="nx-store-card">
                                <div class="flex items-start justify-between gap-3">
                                    <span data-ds-component="icon-tile" data-ds-accent="<?php echo s($storeAccent); ?>" data-ds-accent-role="icon" class="nx-store-card__icon" aria-hidden="true">
                                        <i <?php echo core_icon_attrs((string) ($module['icon'] ?? 'package'), 'h-5 w-5'); ?>></i>
                                    </span>
                                    <span data-ds-component="badge" data-ds-accent="<?php echo !empty($module['owned']) ? 'success' : 'primary'; ?>" data-ds-accent-role="badge" class="nx-store-card__status label-mono">
                                        <?php echo !empty($module['owned']) ? 'Ya pertenece' : s($format_module_price($billing)); ?>
                                    </span>
                                </div>
                                <h3 class="nx-store-card__title"><?php echo s((string) ($module['name'] ?? 'Módulo')); ?></h3>
                                <p class="nx-store-card__description line-clamp-2"><?php echo s((string) ($module['description'] ?? '')); ?></p>
                                <div class="nx-store-card__footer">
                                    <span class="nx-store-card__slug label-mono"><?php echo s((string) ($module['slug'] ?? '')); ?></span>
                                    <?php if (!empty($module['owned']) && !$locallyInstalled): ?>
                                        <form hx-post="<?php echo s(app_path('router.php?view=modulos&action=acquire_from_panel')); ?>" hx-swap="none" hx-indicator="#hx-global-loading">
                                            <input type="hidden" name="slug" value="<?php echo s((string) ($module['slug'] ?? '')); ?>">
                                            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex text-[9px]">Reinstalar</button>
                                        </form>
                                    <?php elseif (!empty($module['owned'])): ?>
                                        <a href="<?php echo s(app_path('admin.php?view=configuracion&section=configuracion_modulos')); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex text-[9px]">Gestionar</a>
                                    <?php else: ?>
                                        <form hx-post="<?php echo s(app_path('router.php?view=modulos&action=acquire_from_panel')); ?>" hx-swap="none" hx-indicator="#hx-global-loading">
                                            <input type="hidden" name="slug" value="<?php echo s((string) ($module['slug'] ?? '')); ?>">
                                            <?php
                                            $coreAction = [
                                                'label' => (int) ($billing['amount_cents'] ?? 0) === 0 ? 'Añadir gratis' : 'Comprar',
                                                'variant' => 'primary',
                                                'type' => 'submit',
                                            ];
                                            include __DIR__ . '/partials/core_action.php';
                                            ?>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <div data-internal-store-no-results class="nx-store-empty" hidden>
                        <span class="nx-store-empty__icon" aria-hidden="true"><i <?php echo core_icon_attrs('search-x', 'h-5 w-5'); ?>></i></span>
                        <p class="font-bold text-primary">No hay módulos que coincidan</p>
                        <p class="text-xs text-secondary">Prueba con otro nombre, función o identificador.</p>
                    </div>
                <?php endif; ?>
                </section>
                <section id="internal-store-panel-directorio" role="tabpanel" aria-labelledby="internal-store-tab-directorio" data-core-pines-tabs-panel="1" class="core-pines-tabs__panel nx-store-panel" hidden>
                    <?php if ($topbar_owned_store_modules === []): ?>
                        <div class="admin-soft-panel rounded-2xl p-8 text-center">
                            <p class="font-bold text-primary">Aún no tienes módulos en propiedad.</p>
                            <p class="mt-2 text-sm text-secondary">Cuando compres o recibas módulos oficiales aparecerán aquí como parte de tu directorio.</p>
                        </div>
                    <?php else: ?>
                        <div class="mb-4 flex items-center justify-between gap-3">
                            <div>
                                <p class="label-mono text-[9px] text-secondary">Directorio del tenant</p>
                                <h3 class="mt-1 text-lg font-black text-primary">Módulos que ya te pertenecen</h3>
                            </div>
                            <a href="<?php echo s(app_path('admin.php?view=configuracion&section=configuracion_modulos')); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex text-[9px]">Abrir gestión completa</a>
                        </div>
                        <div class="nx-store-grid">
                            <?php foreach ($topbar_owned_store_modules as $module): ?>
                                <?php
                                $billing = is_array($module['billing'] ?? null) ? $module['billing'] : [];
                                $storeAccent = $topbar_store_accents[abs((int) crc32((string) ($module['slug'] ?? ''))) % count($topbar_store_accents)];
                                ?>
                                <article class="nx-store-card">
                                    <div class="flex items-start justify-between gap-3">
                                        <span data-ds-component="icon-tile" data-ds-accent="<?php echo s($storeAccent); ?>" data-ds-accent-role="icon" class="nx-store-card__icon" aria-hidden="true">
                                            <i <?php echo core_icon_attrs((string) ($module['icon'] ?? 'package'), 'h-5 w-5'); ?>></i>
                                        </span>
                                        <span data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="badge" class="nx-store-card__status label-mono">Ya pertenece</span>
                                    </div>
                                    <h3 class="nx-store-card__title"><?php echo s((string) ($module['name'] ?? 'Módulo')); ?></h3>
                                    <p class="nx-store-card__description line-clamp-2"><?php echo s((string) ($module['description'] ?? '')); ?></p>
                                    <div class="nx-store-card__meta">
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="label-mono text-[9px] text-secondary">Slug</span>
                                            <span class="label-mono text-[9px] text-primary"><?php echo s((string) ($module['slug'] ?? '')); ?></span>
                                        </div>
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="label-mono text-[9px] text-secondary">Modelo</span>
                                            <span class="label-mono text-[9px] text-primary"><?php echo s($format_module_price($billing)); ?></span>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <section id="internal-store-panel-gastos" role="tabpanel" aria-labelledby="internal-store-tab-gastos" data-core-pines-tabs-panel="1" class="core-pines-tabs__panel nx-store-panel" hidden>
                    <?php if ($topbar_tenant_billing_summary !== null): ?>
                        <div class="space-y-4">
                            <div class="rounded-2xl border border-secondary/10 bg-white/70 p-4">
                                <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
                                    <div>
                                        <p class="label-mono text-[9px] text-secondary">Resumen económico</p>
                                        <h3 class="mt-2 text-lg font-black text-primary">Lo que ya pagas en este CRM</h3>
                                    </div>
                                    <span class="inline-flex items-center rounded-2xl px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">
                                        Estado: <?php echo s((string) ($topbar_tenant_billing_summary['billing_status_label'] ?? 'Sin facturación')); ?>
                                    </span>
                                </div>
                                <div class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3">
                                    <?php
                                    $topbarBillingKpiCards = [
                                        ['id' => 'topbar_billing_monthly_total', 'label' => 'Mensual total', 'value' => (string) ($topbar_tenant_billing_summary['monthly_total_label'] ?? '0,00 €')],
                                        ['id' => 'topbar_billing_contract_monthly', 'label' => 'Contrato', 'value' => (string) ($topbar_tenant_billing_summary['contract_monthly_label'] ?? '0,00 €')],
                                        ['id' => 'topbar_billing_one_time_total', 'label' => 'Pagado único', 'value' => (string) ($topbar_tenant_billing_summary['one_time_total_label'] ?? '0,00 €')],
                                    ];
                                    foreach ($topbarBillingKpiCards as $coreKpiCard):
                                        $coreKpiCard['surface'] = true;
                                        include __DIR__ . '/partials/core_kpi_card.php';
                                    endforeach;
                                    unset($coreKpiCard, $topbarBillingKpiCards);
                                    ?>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                                <div class="rounded-2xl border border-secondary/10 bg-white/70 p-4">
                                    <div class="flex items-center justify-between gap-3 mb-3">
                                        <div>
                                            <p class="label-mono text-[9px] text-secondary">Recurrencia</p>
                                            <h4 class="text-sm font-black text-primary">Líneas mensuales</h4>
                                        </div>
                                        <span class="label-mono text-[9px] text-secondary"><?php echo count($topbar_tenant_billing_lines); ?> líneas</span>
                                    </div>
                                    <div class="space-y-3">
                                        <?php if ($topbar_tenant_billing_lines === []): ?>
                                            <p class="label-mono text-[9px] text-secondary">Sin líneas recurrentes activas.</p>
                                        <?php else: ?>
                                            <?php foreach ($topbar_tenant_billing_lines as $billingLine): ?>
                                                <?php
                                                $billingType = strtolower(trim((string) ($billingLine['billing_type'] ?? 'one_time')));
                                                $lineAmount = (int) ($billingLine['net_amount_cents'] ?? 0);
                                                ?>
                                                <div class="rounded-2xl border border-secondary/10 bg-white px-3 py-3">
                                                    <div class="flex items-start justify-between gap-3">
                                                        <div class="min-w-0">
                                                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($billingLine['label'] ?? $billingLine['module_slug'] ?? 'Servicio')); ?></p>
                                                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($billingLine['status_label'] ?? '')); ?></p>
                                                        </div>
                                                        <span class="label-mono text-[9px] text-primary whitespace-nowrap"><?php echo s($format_topbar_amount($lineAmount, $billingType)); ?></span>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="rounded-2xl border border-secondary/10 bg-white/70 p-4">
                                    <div class="flex items-center justify-between gap-3 mb-3">
                                        <div>
                                            <p class="label-mono text-[9px] text-secondary">Compras</p>
                                            <h4 class="text-sm font-black text-primary">Pagos ya realizados</h4>
                                        </div>
                                        <span class="label-mono text-[9px] text-secondary"><?php echo count($topbar_tenant_direct_purchases); ?> módulos</span>
                                    </div>
                                    <div class="space-y-3">
                                        <?php if ($topbar_tenant_direct_purchases === []): ?>
                                            <p class="label-mono text-[9px] text-secondary">Todavía no hay compras directas registradas.</p>
                                        <?php else: ?>
                                            <?php foreach ($topbar_tenant_direct_purchases as $directPurchase): ?>
                                                <?php $directBillingType = strtolower(trim((string) ($directPurchase['billing_type'] ?? 'one_time'))); ?>
                                                <div class="rounded-2xl border border-secondary/10 bg-white px-3 py-3">
                                                    <div class="flex items-start justify-between gap-3">
                                                        <div class="min-w-0">
                                                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($directPurchase['module_name'] ?? $directPurchase['module_slug'] ?? 'Módulo')); ?></p>
                                                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($directPurchase['status_label'] ?? 'Activo')); ?></p>
                                                        </div>
                                                        <span class="label-mono text-[9px] text-primary whitespace-nowrap"><?php echo s($format_topbar_amount((int) ($directPurchase['amount_cents'] ?? 0), $directBillingType)); ?></span>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php if ($topbar_tenant_invoice_events !== []): ?>
                                <div class="rounded-2xl border border-secondary/10 bg-white/70 p-4">
                                    <div class="flex items-center justify-between gap-3 mb-3">
                                        <div>
                                            <p class="label-mono text-[9px] text-secondary">Actividad</p>
                                            <h4 class="text-sm font-black text-primary">Últimos cobros</h4>
                                        </div>
                                    </div>
                                    <div class="space-y-3">
                                        <?php foreach (array_slice($topbar_tenant_invoice_events, 0, 4) as $invoiceEvent): ?>
                                            <div class="rounded-2xl border border-secondary/10 bg-white px-3 py-3 flex items-center justify-between gap-3">
                                                <div class="min-w-0">
                                                    <p class="text-sm font-semibold text-primary"><?php echo s((string) ($invoiceEvent['event_type_label'] ?? 'Evento Stripe')); ?></p>
                                                    <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($invoiceEvent['created_at'] ?? '')); ?></p>
                                                </div>
                                                <span class="label-mono text-[9px] text-primary whitespace-nowrap"><?php echo s(number_format(((int) ($invoiceEvent['amount_cents'] ?? 0)) / 100, 2, ',', '.') . ' €'); ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($topbar_tenant_billing_error !== null && $topbar_tenant_billing_error !== ''): ?>
                        <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-4">
                            <p class="label-mono text-[10px] text-amber-700">No se pudo cargar el resumen económico: <?php echo s($topbar_tenant_billing_error); ?></p>
                        </div>
                    <?php else: ?>
                        <div class="admin-soft-panel rounded-2xl p-8 text-center">
                            <p class="font-bold text-primary">Todavía no hay gastos visibles.</p>
                            <p class="mt-2 text-sm text-secondary">Cuando este tenant entre en ciclo de cobro o compre módulos oficiales, aparecerán aquí.</p>
                        </div>
                    <?php endif; ?>
                </section>
                    </div>
                </div>
            </section>
        </div>
    </div>
    <script>
    (() => {
        const getModal = () => document.getElementById('internal-module-store');
        const normalizeSearch = (value) => String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLocaleLowerCase('es')
            .trim();
        const updateSearchRegion = (tab) => {
            const modal = getModal();
            if (!modal) return;
            const searchRegion = modal.querySelector('[data-internal-store-search-region]');
            const search = modal.querySelector('[data-internal-store-search]');
            const isExplore = tab === 'explorar';
            if (searchRegion instanceof HTMLElement) searchRegion.hidden = !isExplore;
            if (search instanceof HTMLInputElement) search.disabled = !isExplore || modal.querySelectorAll('[data-internal-store-card]').length === 0;
        };
        const filterModules = (input) => {
            const modal = getModal();
            if (!modal || !(input instanceof HTMLInputElement)) return;
            const query = normalizeSearch(input.value);
            let visible = 0;
            const cards = Array.from(modal.querySelectorAll('[data-internal-store-card]'));
            cards.forEach((card) => {
                const matches = query === '' || normalizeSearch(card.getAttribute('data-search')).includes(query);
                card.hidden = !matches;
                if (matches) visible += 1;
            });
            const clear = modal.querySelector('[data-internal-store-search-clear]');
            if (clear instanceof HTMLElement) clear.hidden = query === '';
            const results = modal.querySelector('[data-internal-store-results]');
            if (results instanceof HTMLElement) {
                results.textContent = query === ''
                    ? `${cards.length} ${cards.length === 1 ? 'módulo disponible' : 'módulos disponibles'}`
                    : `${visible} ${visible === 1 ? 'resultado' : 'resultados'}`;
            }
            const empty = modal.querySelector('[data-internal-store-no-results]');
            if (empty instanceof HTMLElement) empty.hidden = query === '' || visible > 0;
        };
        if (window.__internalModuleStoreBound) return;
        window.__internalModuleStoreBound = true;
        const open = () => {
            const modal = getModal();
            if (!modal || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
            if (typeof window.CorePines.mountTabs === 'function') window.CorePines.mountTabs(modal);
            const explore = modal.querySelector('[data-internal-store-tab="explorar"]');
            if (explore instanceof HTMLElement && explore.getAttribute('aria-selected') !== 'true') explore.click();
            const search = modal.querySelector('[data-internal-store-search]');
            if (search instanceof HTMLInputElement) {
                search.value = '';
                filterModules(search);
            }
            updateSearchRegion('explorar');
            window.CorePines.openModal(modal, {
                initialFocus: search instanceof HTMLInputElement && !search.disabled
                    ? '#internal-module-store-search'
                    : '#internal-store-tab-explorar'
            });
        };
        document.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            if (target?.closest('[data-internal-store-open]')) { event.preventDefault(); open(); }
            const tabTrigger = target?.closest('[data-internal-store-tab]');
            if (tabTrigger) {
                updateSearchRegion(String(tabTrigger.getAttribute('data-internal-store-tab') || 'explorar'));
            }
            const clear = target?.closest('[data-internal-store-search-clear]');
            if (clear) {
                event.preventDefault();
                const modal = getModal();
                const search = modal?.querySelector('[data-internal-store-search]');
                if (search instanceof HTMLInputElement) {
                    search.value = '';
                    filterModules(search);
                    search.focus();
                }
            }
        });
        document.addEventListener('input', (event) => {
            const input = event.target instanceof HTMLInputElement ? event.target : null;
            if (!input?.matches('[data-internal-store-search]')) return;
            filterModules(input);
        });
    })();
    </script>
<?php endif; ?>

<?php foreach ($topbar_mounts as $mount): ?>
    <?php
    if (!is_array($mount)) {
        continue;
    }
    $module_mount = $mount;
    $module_mount_point = 'topbar.icons';
    $module_mount_target = '#main-content';
    $module_mount_swap = 'innerHTML';
    $module_mount_view_id = (string) ($mount['id'] ?? '');
    $module_mount_title = (string) ($mount['title'] ?? $module_mount_view_id);
    $module_mount_path = (string) ($mount['path'] ?? '');
    if ($module_mount_path === '' || !is_file($module_mount_path)) {
        continue;
    }
    include $module_mount_path;
    ?>
<?php endforeach; ?>

