<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$contextEntityType = trim((string) ($_GET['entity_type'] ?? ''));
$contextEntityId = (int) ($_GET['entity_id'] ?? 0);
$contextLock = ((int) ($_GET['lock_context'] ?? 0)) === 1;
$contextTitle = trim((string) ($_GET['context_title'] ?? ''));
// MD4-300: Medios deja de tener una vista de dashboard dedicada. Su vista
// operativa es «archivos»; `modo=dashboard`, un `modo` vacío o cualquier otro
// valor son aliases compatibles que aterrizan aquí sin perder el resto de la
// URL (`entity_type`, `entity_id`, `lock_context` y `context_title` se siguen
// leyendo abajo).
$mediaMode = 'archivos';
if ($contextEntityType === '' || $contextEntityId <= 0) {
    $contextEntityType = '';
    $contextEntityId = 0;
    $contextLock = false;
}

$mediaQuotaUsage = \App\Media\MediaQuota::fromEnvironment(dirname(__DIR__))->usage();
$mediaPrimaryAdminId = isset($pdo, $gestor_modulos)
    ? \App\Auth\TenantOwnerResolver::primaryAdminUserId($pdo, $gestor_modulos)
    : 0;
$canPurgeMediaTrash = $mediaPrimaryAdminId > 0 && $mediaPrimaryAdminId === (int) ($current_user['id'] ?? 0);

if (!function_exists('media_dashboard_format_bytes')) {
    function media_dashboard_format_bytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $power);
        $precision = $power === 0 ? 0 : ($value >= 10 ? 1 : 2);
        return number_format($value, $precision, ',', '.') . ' ' . $units[$power];
    }
}

if (!function_exists('media_dashboard_scope_label')) {
    function media_dashboard_scope_label(string $scope): string
    {
        $normalized = strtolower(trim($scope));
        return match ($normalized) {
            'public' => 'Público',
            'entity' => 'Entidad',
            'owner' => 'Propietario',
            default => 'Privado',
        };
    }
}

if (!function_exists('media_dashboard_kind_label')) {
    function media_dashboard_kind_label(string $mimeType): string
    {
        $mimeType = strtolower(trim($mimeType));
        if ($mimeType === 'application/pdf') {
            return 'PDF';
        }
        if (str_starts_with($mimeType, 'image/')) {
            return 'Imagen';
        }
        if (str_starts_with($mimeType, 'video/')) {
            return 'Video';
        }
        if (str_contains($mimeType, 'sheet') || str_contains($mimeType, 'excel') || str_contains($mimeType, 'csv')) {
            return 'Tabla';
        }
        if (str_contains($mimeType, 'word') || str_contains($mimeType, 'document') || str_contains($mimeType, 'text/')) {
            return 'Documento';
        }
        return 'Otro';
    }
}

$frameUrl = app_path('elfinder_host.php');
$frameQuery = [];
if ($contextEntityType !== '' && $contextEntityId > 0) {
    $frameQuery['entity_type'] = $contextEntityType;
    $frameQuery['entity_id'] = $contextEntityId;
    $frameQuery['lock_context'] = $contextLock ? '1' : '0';
}
if ($frameQuery !== []) {
    $frameUrl .= '?' . http_build_query($frameQuery);
}

$mediaBaseAdminUrl = 'admin.php?view=media';
$mediaBaseRouterUrl = 'router.php?view=media';
if ($contextEntityType !== '' && $contextEntityId > 0) {
    $mediaContextQuery = '&entity_type=' . rawurlencode($contextEntityType)
        . '&entity_id=' . $contextEntityId
        . '&lock_context=' . ($contextLock ? '1' : '0');
    $mediaBaseAdminUrl .= $mediaContextQuery;
    $mediaBaseRouterUrl .= $mediaContextQuery;
    if ($contextTitle !== '') {
        $mediaBaseAdminUrl .= '&context_title=' . rawurlencode($contextTitle);
        $mediaBaseRouterUrl .= '&context_title=' . rawurlencode($contextTitle);
    }
}
$mediaFilesAdminUrl = $mediaBaseAdminUrl . '&modo=archivos';
$mediaFilesRouterUrl = $mediaBaseRouterUrl . '&modo=archivos';

$mediaStats = [
    'total' => 0,
    'total_bytes' => 0,
    'linked_count' => 0,
    'public_count' => 0,
    'private_count' => 0,
    'image_count' => 0,
    'pdf_count' => 0,
    'video_count' => 0,
    'other_count' => 0,
];
$contextStats = [
    'files' => 0,
    'bytes' => 0,
];
$recentMediaRows = [];

try {
    $summarySql = "
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(size), 0) AS total_bytes,
            SUM(CASE WHEN entity_type IS NOT NULL AND entity_type <> '' AND entity_id IS NOT NULL THEN 1 ELSE 0 END) AS linked_count,
            SUM(CASE WHEN COALESCE(access_scope, 'private') = 'public' THEN 1 ELSE 0 END) AS public_count,
            SUM(CASE WHEN COALESCE(access_scope, 'private') <> 'public' THEN 1 ELSE 0 END) AS private_count,
            SUM(CASE WHEN mime_type LIKE 'image/%' THEN 1 ELSE 0 END) AS image_count,
            SUM(CASE WHEN mime_type = 'application/pdf' THEN 1 ELSE 0 END) AS pdf_count,
            SUM(CASE WHEN mime_type LIKE 'video/%' THEN 1 ELSE 0 END) AS video_count
        FROM core_media
    ";
    $summaryStmt = $pdo->query($summarySql);
    $summary = $summaryStmt ? (array) ($summaryStmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
    $mediaStats['total'] = (int) ($summary['total'] ?? 0);
    $mediaStats['total_bytes'] = (int) ($summary['total_bytes'] ?? 0);
    $mediaStats['linked_count'] = (int) ($summary['linked_count'] ?? 0);
    $mediaStats['public_count'] = (int) ($summary['public_count'] ?? 0);
    $mediaStats['private_count'] = (int) ($summary['private_count'] ?? 0);
    $mediaStats['image_count'] = (int) ($summary['image_count'] ?? 0);
    $mediaStats['pdf_count'] = (int) ($summary['pdf_count'] ?? 0);
    $mediaStats['video_count'] = (int) ($summary['video_count'] ?? 0);
    $mediaStats['other_count'] = max(
        0,
        $mediaStats['total'] - $mediaStats['image_count'] - $mediaStats['pdf_count'] - $mediaStats['video_count']
    );

    if ($contextEntityType !== '' && $contextEntityId > 0) {
        $contextStmt = $pdo->prepare("
            SELECT COUNT(*) AS total, COALESCE(SUM(size), 0) AS total_bytes
            FROM core_media
            WHERE entity_type = :entity_type AND entity_id = :entity_id
        ");
        $contextStmt->execute([
            ':entity_type' => $contextEntityType,
            ':entity_id' => $contextEntityId,
        ]);
        $contextRow = (array) ($contextStmt->fetch(PDO::FETCH_ASSOC) ?: []);
        $contextStats['files'] = (int) ($contextRow['total'] ?? 0);
        $contextStats['bytes'] = (int) ($contextRow['total_bytes'] ?? 0);
    }

    $recentSql = "
        SELECT id, original_name, mime_type, size, access_scope, entity_type, entity_id, created_at
        FROM core_media
        ORDER BY created_at DESC, id DESC
        LIMIT 8
    ";
    $recentStmt = $pdo->query($recentSql);
    $recentMediaRows = $recentStmt ? ($recentStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    $recentMediaRows = [];
}

// ---------------------------------------------------------------------------
// MD4-300: mini dashboard de área. El explorador es un iframe sobre
// `elfinder_host.php`, que sólo admite contexto de entidad por URL
// (`entity_type`, `entity_id`, `lock_context`) y ningún filtro de tipo,
// vínculo o visibilidad. Los seis bloques —y sus alternativas— enlazan a
// `modo=archivos` conservando ese contexto, sin filtro adicional real.
// ---------------------------------------------------------------------------
$mediaKpiCard = static function (string $id, string $label, string $value, string $tone) use ($mediaFilesAdminUrl, $mediaFilesRouterUrl): array {
    return [
        'id' => $id,
        'label' => $label,
        'value' => $value,
        'tone' => $tone,
        'href' => $mediaFilesAdminUrl,
        'hx' => [
            'get' => $mediaFilesRouterUrl,
            'target' => '#main-content',
            'pushUrl' => $mediaFilesAdminUrl,
        ],
    ];
};
$mediaMiniDashboardCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    'archivos' => ['label' => 'Archivos', 'card' => $mediaKpiCard('archivos', 'Archivos', number_format($mediaStats['total'], 0, ',', '.'), 'neutral')],
    'espacio_usado' => ['label' => 'Espacio usado', 'card' => $mediaKpiCard('espacio_usado', 'Espacio usado', media_dashboard_format_bytes((int) $mediaQuotaUsage['used_bytes']), 'neutral')],
    'vinculados' => ['label' => 'Vinculados', 'card' => $mediaKpiCard('vinculados', 'Vinculados', number_format($mediaStats['linked_count'], 0, ',', '.'), 'neutral')],
    'publicos' => ['label' => 'Públicos', 'card' => $mediaKpiCard('publicos', 'Públicos', number_format($mediaStats['public_count'], 0, ',', '.'), 'neutral')],
    'privados' => ['label' => 'Privados', 'card' => $mediaKpiCard('privados', 'Privados', number_format($mediaStats['private_count'], 0, ',', '.'), 'neutral')],
    // Papelera entra como métrica de sólo lectura: la acción de purgar se
    // queda en la vista (toolbar del explorador), nunca dentro de la tarjeta.
    'papelera' => ['label' => 'Papelera', 'card' => $mediaKpiCard('papelera', 'Papelera', media_dashboard_format_bytes((int) $mediaQuotaUsage['trash_bytes']), 'neutral')],
];
$mediaMiniDashboardDefaults = ['archivos', 'espacio_usado', 'vinculados', 'publicos'];
?>

<style>
    .media-dashboard-card { border-radius: 1rem; border: 1px solid rgba(107, 114, 128, .18); background: linear-gradient(180deg, rgba(255,255,255,.92) 0%, rgba(250,250,252,.9) 100%); box-shadow: 0 10px 30px rgba(12,18,28,.06); }
    /* Solo geometria: el color de la pildora sale de `ui_badge_skin_classes()` en el marcado. */
    .media-dashboard-chip { display: inline-flex; align-items: center; gap: .35rem; border-radius: 999px; padding: .2rem .55rem; font-size: 10px; line-height: 1; }
    #main-content:has(#media-elfinder-page.media-elfinder-page--files) { display: flex; flex-direction: column; min-height: 0; }
    #media-elfinder-page { width: 100%; min-width: 0; }
    #media-elfinder-page.media-elfinder-page--files { display: flex; flex: 1 1 auto; flex-direction: column; width: 100%; height: auto; min-height: 0; gap: 1.5rem; }
    #media-elfinder-page.media-elfinder-page--files > [data-ds-component="module-hero"] { flex: 0 0 auto; }
    #media-elfinder-page.media-elfinder-page--files > .media-elfinder-card { flex: 1 1 auto; min-height: 0; }
    #media-elfinder-shell { width: 100%; min-width: 0; position: relative; overflow: hidden; }
    .media-elfinder-shell--normal { height: clamp(420px, calc(100dvh - 250px), 1200px); max-width: 100%; border-radius: 1rem; }
    .media-elfinder-shell--full { height: auto; min-height: 0; flex: 1 1 auto; border-radius: 0 0 1rem 1rem; }
    .media-elfinder-overlay { position: fixed; inset: 0; z-index: 1200; display: flex; flex-direction: column; background: rgba(15, 23, 42, .38); backdrop-filter: blur(10px); padding: .5rem; }
    .media-elfinder-overlay__panel { width: 100%; height: 100%; min-height: 0; border-radius: .75rem; overflow: hidden; background: rgba(255,255,255,.96); box-shadow: 0 35px 80px rgba(15,23,42,.28); display: flex; flex-direction: column; }
    .media-elfinder-overlay__body { flex: 1; min-height: 0; background: #fff; }
    .media-elfinder-frame-host { width: 100%; height: 100%; min-width: 0; min-height: 0; flex: 1 1 auto; display: flex; align-items: stretch; justify-content: stretch; }
    #media-elfinder-frame { width: 100%; height: 100%; min-width: 0; border: 0; display: block; }
    [x-cloak] { display: none !important; }
    @media (max-width: 1024px) {
        .media-elfinder-shell--normal { height: clamp(420px, calc(100dvh - 190px), 1200px); }
        .media-elfinder-shell--full { height: auto; min-height: 0; }
    }
    @media (max-width: 640px) {
        .media-elfinder-overlay { padding: 0; }
        .media-elfinder-overlay__panel { border-radius: 0; }
    }
</style>

<script data-fragment-script="media-elfinder-shell-registration">
(() => {
    if (typeof window.mediaElfinderShell === 'function') return;
    window.mediaElfinderShell = function mediaElfinderShell() {
        return {
            isFullscreen: true,
            initialized: false,
            init() {
                if (this.initialized) return;
                this.initialized = true;
                document.body.classList.add('overflow-hidden');
                this.$nextTick(() => {
                    this.moveFrame(this.$refs.fullscreenHost);
                    this.$refs.collapseButton?.focus({ preventScroll: true });
                    setTimeout(() => this.syncFrameLayout(), 120);
                    setTimeout(() => this.syncFrameLayout(), 400);
                });
            },
            destroy() {
                document.body.classList.remove('overflow-hidden');
            },
            openFullscreen() {
                this.isFullscreen = true;
                document.body.classList.add('overflow-hidden');
                this.$nextTick(() => {
                    this.moveFrame(this.$refs.fullscreenHost);
                    this.$refs.collapseButton?.focus({ preventScroll: true });
                });
            },
            closeFullscreen() {
                this.isFullscreen = false;
                document.body.classList.remove('overflow-hidden');
                this.$nextTick(() => {
                    this.moveFrame(this.$refs.normalHost);
                    this.$refs.expandButton?.focus({ preventScroll: true });
                });
            },
            moveFrame(target) {
                const frame = document.getElementById('media-elfinder-frame');
                if (!(frame instanceof HTMLIFrameElement) || !(target instanceof HTMLElement)) return;
                if (frame.parentElement !== target) {
                    target.appendChild(frame);
                }
                this.applyFrameSize(target, frame);
                this.syncFrameLayout();
            },
            applyFrameSize(target, frame) {
                if (!(target instanceof HTMLElement) || !(frame instanceof HTMLIFrameElement)) return;
                frame.style.width = '100%';
                frame.style.removeProperty('height');
                target.style.removeProperty('height');
            },
            syncFrameLayout() {
                const frame = document.getElementById('media-elfinder-frame');
                const parent = frame?.parentElement;
                if (parent instanceof HTMLElement && frame instanceof HTMLIFrameElement) {
                    this.applyFrameSize(parent, frame);
                }
                window.dispatchEvent(new Event('resize'));
                try {
                    frame?.contentWindow?.dispatchEvent(new Event('resize'));
                } catch (e) {}
            },
            refreshFrame() {
                const frame = document.getElementById('media-elfinder-frame');
                if (!(frame instanceof HTMLIFrameElement)) return;
                frame.src = frame.src;
            },
        };
    };
})();
</script>

<div id="media-elfinder-page" class="animate-in fade-in slide-in-from-bottom-2 duration-500 <?php echo $mediaMode === 'archivos' ? 'media-elfinder-page--files' : 'space-y-6'; ?>">
    <?php ob_start(); ?>
        <?php if ($contextEntityType !== ''): ?>
        <span
            class="media-dashboard-chip <?php echo ui_badge_skin_classes('neutral', 'soft'); ?>"
            title="La vista está enfocada a un registro concreto del CRM."
        >Contexto bloqueado</span>
        <?php endif; ?>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'media';
        $moduleHeroTitle = 'Medios';
        $moduleHeroDescription = ($contextEntityType !== '' && $contextEntityId > 0)
            ? ('Gestión completa del repositorio filtrado por ' . ($contextTitle !== '' ? $contextTitle : 'registro vinculado') . '.')
            : 'Explorador completo del repositorio central de archivos y adjuntos del CRM.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>
    <?php
        // MD4-300: el mini dashboard se coloca entre la cabecera y el bloque de
        // explorador. Medios no tiene contenedor `data-core-list`: su bloque
        // operativo es el iframe de elFinder. `scope` estrena identidad
        // (`media_mini`) en vez de reutilizar `media_dashboard`: esa scope
        // guardaba geometría GridStack de cinco widgets que ya no existen.
        $coreMiniDashboard = [
            'container_id' => 'media-mini-dashboard',
            'scope' => 'media_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Medios',
            'catalog' => $mediaMiniDashboardCatalog,
            'default_ids' => $mediaMiniDashboardDefaults,
            'pdo' => $pdo,
            'user_id' => (int) ($current_user['id'] ?? 0),
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    ?>

    <?php if (isset($mediaFileTrashResult) && is_array($mediaFileTrashResult)): ?>
        <?php if (($mediaFileTrashResult['ok'] ?? false) === true): ?>
            <div class="mt-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700" data-action-feedback="1" data-feedback-type="success" data-feedback-message="Papelera de Medios vaciada.">
                Papelera de Medios vaciada: <?php echo (int) ($mediaFileTrashResult['files'] ?? 0); ?> archivos y <?php echo s(media_dashboard_format_bytes((int) ($mediaFileTrashResult['bytes'] ?? 0))); ?> liberados.
            </div>
        <?php else: ?>
            <div class="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) ($mediaFileTrashResult['error'] ?? 'No se pudo vaciar la papelera de Medios.')); ?>">
                <?php echo s((string) ($mediaFileTrashResult['error'] ?? 'No se pudo vaciar la papelera de Medios.')); ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <section x-data="typeof window.mediaElfinderShell === 'function' ? window.mediaElfinderShell() : { __mediaFallback: true, isFullscreen: false, init() {}, destroy() { document.body.classList.remove('overflow-hidden'); }, openFullscreen() {}, closeFullscreen() {}, refreshFrame() {} }" x-init="init()" class="media-dashboard-card media-elfinder-card overflow-hidden flex flex-col w-full min-h-0 transition-all duration-300">
        <div class="flex items-center justify-between border-b border-secondary/10 bg-neutral/30 w-full shrink-0 px-3 py-2">
            <div class="flex items-center gap-2 text-primary">
                <i data-lucide="folder-open" class="w-4 h-4 text-tertiary"></i>
                <h3 class="font-display font-bold uppercase tracking-tight text-sm">Explorador de archivos</h3>
            </div>
            <div class="flex items-center gap-2">
                <?php if ($canPurgeMediaTrash && (int) $mediaQuotaUsage['trash_files'] > 0): ?>
                    <form method="post" hx-post="router.php?view=media&action=purge_file_trash" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false" onsubmit="return confirm('Vaciarás definitivamente la papelera de Medios y liberarás este espacio. Esta acción no se puede deshacer. ¿Continuar?');">
                        <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>" title="Vaciar papelera de Medios">
                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> VACIAR PAPELERA
                        </button>
                    </form>
                <?php endif; ?>
                <button type="button" id="media-elfinder-refresh" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" title="Recargar panel">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> RECARGAR
                </button>
                <button type="button" x-ref="expandButton" @click="openFullscreen()" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" title="Pantalla completa">
                    <div class="flex items-center gap-1.5"><i data-lucide="maximize" class="w-3.5 h-3.5"></i> EXPANDIR</div>
                </button>
            </div>
        </div>
        <div id="media-elfinder-shell" class="media-elfinder-shell--full w-full bg-surface relative flex-1 flex flex-col items-stretch justify-stretch">
            <div x-ref="normalHost" class="media-elfinder-frame-host w-full h-full flex-1 min-h-0">
                <iframe id="media-elfinder-frame" title="Explorador de archivos" src="<?php echo s($frameUrl); ?>" class="w-full h-full flex-1 border-0 m-0 p-0 block" style="min-width: 100%;" loading="lazy"></iframe>
            </div>
        </div>
        <template x-teleport="body">
            <div
                x-cloak
                x-show="isFullscreen"
                x-transition.opacity.duration.200ms
                @keydown.escape.window="if (isFullscreen) closeFullscreen()"
                class="media-elfinder-overlay"
            >
                <div class="media-elfinder-overlay__panel">
                    <div class="flex items-center justify-between border-b border-secondary/10 bg-neutral/30 px-5 py-3 shrink-0">
                        <div class="flex items-center gap-2 text-primary">
                            <i data-lucide="folder-open" class="w-4 h-4 text-tertiary"></i>
                            <h3 class="font-display font-bold uppercase tracking-tight text-sm">Explorador de archivos</h3>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="refreshFrame()" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" title="Recargar panel">
                                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> RECARGAR
                            </button>
                            <button type="button" x-ref="collapseButton" @click="closeFullscreen()" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" title="Contraer">
                                <div class="flex items-center gap-1.5"><i data-lucide="minimize" class="w-3.5 h-3.5"></i> CONTRAER</div>
                            </button>
                        </div>
                    </div>
                    <div class="media-elfinder-overlay__body">
                        <div x-ref="fullscreenHost" class="media-elfinder-frame-host w-full h-full flex-1 min-h-0"></div>
                    </div>
                </div>
            </div>
        </template>
    </section>
</div>

<script data-fragment-script>
(() => {
    (() => {
        const shell = document.querySelector('#media-elfinder-page [x-data]');
        const state = shell?._x_dataStack?.[0];
        if (!state?.__mediaFallback || typeof window.mediaElfinderShell !== 'function') return;
        Object.assign(state, window.mediaElfinderShell());
        delete state.__mediaFallback;
        state.init?.();
    })();

    const root = document.getElementById('main-content');
    if (root) {
        if (window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
            window.CRMECharts.autoMount(root);
        }
        if (window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
            window.CRMECharts.autoMount(root);
        }
    }
    const frame = document.getElementById('media-elfinder-frame');
    const refreshButton = document.getElementById('media-elfinder-refresh');
    if (!(frame instanceof HTMLIFrameElement)) return;

    const applyFrameSize = () => {
        const parent = frame.parentElement;
        if (!(parent instanceof HTMLElement)) return;
        frame.style.width = '100%';
        frame.style.removeProperty('height');
        parent.style.removeProperty('height');
    };

    const syncFrameLayout = () => {
        applyFrameSize();
        try {
            frame.contentWindow?.dispatchEvent(new Event('resize'));
        } catch (e) {}
    };

    frame.addEventListener('load', syncFrameLayout);
    window.addEventListener('resize', syncFrameLayout);
    refreshButton?.addEventListener('click', () => {
        frame.src = frame.src;
    });

    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            syncFrameLayout();
            setTimeout(syncFrameLayout, 120);
            setTimeout(syncFrameLayout, 400);
        });
    });
})();
</script>
