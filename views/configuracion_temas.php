<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_temas.php - Selector de temas predefinidos

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/partials/config_ui.php';

use App\Marketplace\Identity;
use App\Marketplace\StoreClient;
use App\Themes\ThemeManager;
use App\Themes\ThemeStudioService;

$current_user = auth_get_current_user($pdo);
$current_user_id = isset($current_user['id']) ? (int) $current_user['id'] : 0;

$theme_manager = new ThemeManager(__DIR__ . '/../themes');
$theme_studio = new ThemeStudioService(__DIR__ . '/../themes', __DIR__ . '/../storage/theme-studio');
$themes = $theme_manager->getThemes();
$studio_catalog = $theme_studio->catalog();
$temas_hx_target = $temas_hx_target ?? '#config-seccion';
$theme_action_result = is_array($module_action_result ?? null) ? $module_action_result : null;
$canManageThemesConfig = isset($gestor_modulos, $current_group_id) && $gestor_modulos->tienePermiso('crm_core', 'configuracion_temas.gestionar', $current_group_id);

$storeThemes = [];
$storeThemeError = null;
if (defined('MODULE_STORE_ENABLED') && MODULE_STORE_ENABLED) {
    try {
        $storeClient = new StoreClient(
            (string) (defined('MODULE_STORE_URL') ? MODULE_STORE_URL : ''),
            (int) (defined('MODULE_STORE_TIMEOUT') ? MODULE_STORE_TIMEOUT : 10),
            Identity::resolveCrmInstanceId($pdo),
            (string) (defined('MODULE_STORE_SHARED_SECRET') ? MODULE_STORE_SHARED_SECRET : '')
        );
        if ($storeClient->enabled()) {
            $storeResp = $storeClient->fetchCatalog((string) APP_VERSION, (string) PHP_VERSION, 'theme');
            if ((bool) ($storeResp['ok'] ?? false)) {
                $catalog = is_array($storeResp['modules'] ?? null) ? $storeResp['modules'] : [];
                $storeThemes = array_values(array_filter($catalog, static function (array $m): bool {
                    return strtolower(trim((string) ($m['type'] ?? 'plugin'))) === 'theme';
                }));
            } else {
                $storeThemeError = (string) ($storeResp['error'] ?? 'No se pudo consultar la tienda de temas.');
            }
        } else {
            $storeThemeError = 'La URL de tienda no está configurada.';
        }
    } catch (Throwable $e) {
        $storeThemeError = $e->getMessage();
    }
}

$requested_q = trim((string) ($_GET['q'] ?? ''));
$requested_section = strtolower(trim((string) ($_GET['section'] ?? 'catalog')));
if (!in_array($requested_section, ['catalog', 'studio', 'store'], true)) {
    $requested_section = 'catalog';
}
$studio_slug = strtolower(trim((string) ($_GET['studio_slug'] ?? $_POST['slug'] ?? '')));
if (is_array($theme_action_result) && !empty($theme_action_result['slug'])) {
    $studio_slug = strtolower(trim((string) $theme_action_result['slug']));
}
$requested_page = (int) ($_GET['page'] ?? 1);
if ($requested_page < 1) {
    $requested_page = 1;
}
$requested_per_page = (int) ($_GET['per_page'] ?? 12);
if (!in_array($requested_per_page, [6, 12, 24, 48], true)) {
    $requested_per_page = 12;
}

$active_slug = null;
if ($current_user_id > 0) {
    $stmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
    $stmt->execute([
        ':user_id' => $current_user_id,
        ':setting_key' => 'theme_slug',
    ]);
    $active_slug = (string) ($stmt->fetchColumn() ?: '');
}

$active_theme = $theme_manager->resolveTheme($active_slug);
$active_slug = (string) ($active_theme['slug'] ?? '');
$themes_filtered = array_values(array_filter($studio_catalog, static function (array $theme) use ($requested_q): bool {
    if ($requested_q === '') {
        return true;
    }

    $needle = strtolower($requested_q);
    $slug = strtolower((string) ($theme['slug'] ?? ''));
    $name = strtolower((string) ($theme['name'] ?? $slug));
    return str_contains($slug, $needle) || str_contains($name, $needle);
}));

$total_themes = count($themes_filtered);
$total_pages = max(1, (int) ceil($total_themes / $requested_per_page));
if ($requested_page > $total_pages) {
    $requested_page = $total_pages;
}
$offset_themes = ($requested_page - 1) * $requested_per_page;
$themes_page = array_slice($themes_filtered, $offset_themes, $requested_per_page);
$studio_source_theme = $studio_slug !== '' ? $theme_manager->getThemeBySlug($studio_slug) : null;

$build_themes_query = static function (array $overrides = []) use ($requested_q, $requested_page, $requested_per_page, $requested_section): string {
    $params = [
        'view' => 'configuracion_temas',
        'section' => $requested_section,
        'q' => $requested_q,
        'page' => $requested_page,
        'per_page' => $requested_per_page,
    ];

    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }

    if ((string) ($params['q'] ?? '') === '') {
        unset($params['q']);
    }

    return 'router.php?' . http_build_query($params);
};
$localThemesTotal = count($themes);
$storeThemesTotal = count($storeThemes);
$moduleHeroTitle = 'TEMAS';
$moduleHeroDescription = 'Estudio de temas versionado para migrar, editar, previsualizar, publicar y restaurar temas del tenant.';
$moduleHeroActionsHtml = '';
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
?>

<div class="mt-4 space-y-6">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <?php echo crm_config_ui_stat_card('Activo', (string) ($active_theme['name'] ?? $active_slug ?: 'Base'), 'Tema actualmente aplicado al usuario/tenant.', 'text-tertiary'); ?>
        <?php echo crm_config_ui_stat_card('Locales', (string) $localThemesTotal, 'Temas cargados en `/themes`.'); ?>
        <?php echo crm_config_ui_stat_card('Tienda', (string) $storeThemesTotal, defined('MODULE_STORE_ENABLED') && MODULE_STORE_ENABLED ? 'Catálogo remoto ya consultado.' : 'Tienda deshabilitada en este entorno.', defined('MODULE_STORE_ENABLED') && MODULE_STORE_ENABLED ? 'text-primary' : 'text-secondary'); ?>
    </div>

<div class="bg-surface border border-secondary/10 rounded-[1.75rem] p-6 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">
    <?php if (is_array($theme_action_result)): ?>
        <div
            class="mb-4 rounded-2xl border px-3 py-2 <?php echo !empty($theme_action_result['ok']) ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700' : 'border-red-500/30 bg-red-500/10 text-red-700'; ?>"
            data-action-feedback="1"
            data-feedback-type="<?php echo !empty($theme_action_result['ok']) ? 'success' : 'error'; ?>"
            data-feedback-message="<?php echo s((string) ($theme_action_result['message'] ?? $theme_action_result['error'] ?? 'Operación procesada.')); ?>"
        >
            <p class="label-mono text-[10px]"><?php echo s((string) ($theme_action_result['message'] ?? $theme_action_result['error'] ?? 'Operación procesada.')); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex items-start justify-between gap-4 mb-5">
        <div>
            <h3 class="text-xl font-display font-bold text-primary uppercase mb-1">Theme Studio</h3>
            <div class="flex items-center gap-2">
                <p class="label-mono text-[10px] text-secondary">Edición, migración y publicación versionada.</p>
                <?php echo crm_config_ui_tooltip('Los temas legacy se convierten en borradores v2 y solo reemplazan su versión publicada tras confirmación explícita.'); ?>
            </div>
        </div>
        <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Actual: <?php echo s((string) ($active_theme['name'] ?? $active_slug)); ?></span>
    </div>

    <?php
    /*
     * LA PISTA LA PINTA EL CONTENEDOR. Esto era un grupo de bordes unidos sin
     * fondo propio: `segment` marca lo seleccionado en blanco y el grupo YA era
     * blanco, asi que activa y hermanas quedaban en el mismo color. Pasa a la
     * pista hundida del precedente de Notas -fondo y relleno en el contenedor,
     * geometria en el marcado- y los separadores `border-r` sobran.
     */
    ?>
    <div class="ui-selectable-track mb-5 inline-flex items-center gap-1 rounded-md border border-secondary/20 p-1">
        <a
            data-theme-section="catalog"
            href="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas'])); ?>"
            hx-get="<?php echo s('router.php?' . http_build_query(['view' => 'configuracion_temas', 'section' => 'catalog', 'q' => $requested_q, 'per_page' => $requested_per_page, 'page' => 1])); ?>"
            hx-target="<?php echo s($temas_hx_target); ?>"
            hx-swap="innerHTML"
            hx-push-url="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas'])); ?>"
            <?php echo ui_selected_attribute($requested_section === 'catalog', 'current'); ?>
            class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-2 rounded-md label-mono text-[10px]"
        >Catálogo</a>
        <a
            data-theme-section="store"
            href="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas'])); ?>"
            hx-get="<?php echo s('router.php?' . http_build_query(['view' => 'configuracion_temas', 'section' => 'store', 'q' => $requested_q, 'per_page' => $requested_per_page, 'page' => 1])); ?>"
            hx-target="<?php echo s($temas_hx_target); ?>"
            hx-swap="innerHTML"
            hx-push-url="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas'])); ?>"
            <?php echo ui_selected_attribute($requested_section === 'store', 'current'); ?>
            class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-2 rounded-md label-mono text-[10px]"
        >Tienda</a>
        <a
            data-theme-section="studio"
            href="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas'])); ?>"
            hx-get="<?php echo s('router.php?' . http_build_query(['view' => 'configuracion_temas', 'section' => 'studio'])); ?>"
            hx-target="<?php echo s($temas_hx_target); ?>"
            hx-swap="innerHTML"
            hx-push-url="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas', 'studio_slug' => $studio_slug])); ?>"
            <?php echo ui_selected_attribute($requested_section === 'studio', 'current'); ?>
            class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-2 rounded-md label-mono text-[10px]"
        >Theme Studio</a>
    </div>

    <?php if ($requested_section === 'catalog' || $requested_section === 'store'): ?>
    <form
        data-core-select-engine="native"
        hx-get="router.php"
        hx-target="<?php echo s($temas_hx_target); ?>"
        hx-swap="innerHTML"
        class="grid grid-cols-1 md:grid-cols-[1fr_auto_auto] gap-3 items-end mb-5"
    >
        <input type="hidden" name="view" value="configuracion_temas">
        <input type="hidden" name="section" value="<?php echo s($requested_section); ?>">
        <input type="hidden" name="page" value="1">
        <div>
            <label class="label-mono text-[10px] text-secondary mb-2 block">Filtrar por nombre</label>
            <input type="text" name="q" value="<?php echo s($requested_q); ?>" placeholder="Ej: midnight" class="<?php echo ui_field_classes('text'); ?> text-xs">
        </div>
        <div>
            <label class="label-mono text-[10px] text-secondary mb-2 block">Por página</label>
            <select name="per_page" data-core-select data-core-select-search="false" data-core-select-placeholder="Por página" class="<?php echo ui_field_classes('select'); ?> text-xs">
                <option value="6" <?php echo $requested_per_page === 6 ? 'selected' : ''; ?>>6</option>
                <option value="12" <?php echo $requested_per_page === 12 ? 'selected' : ''; ?>>12</option>
                <option value="24" <?php echo $requested_per_page === 24 ? 'selected' : ''; ?>>24</option>
                <option value="48" <?php echo $requested_per_page === 48 ? 'selected' : ''; ?>>48</option>
            </select>
        </div>
        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
            Aplicar
        </button>
    </form>
    <?php endif; ?>

    <?php if ($requested_section === 'catalog'): ?>
        <?php include __DIR__ . '/partials/theme_catalog.php'; ?>
    <?php endif; ?>

    <?php if ($requested_section === 'studio'): ?>
        <?php include __DIR__ . '/partials/theme_studio.php'; ?>
    <?php endif; ?>

    <?php if ($requested_section === 'store'): ?>
    <div class="mb-5 p-4 rounded-lg border border-secondary/15 bg-neutral/15">
        <div class="flex items-center justify-between gap-3 mb-3">
            <h4 class="font-display font-bold text-primary uppercase tracking-tight">Tienda de temas</h4>
            <span class="label-mono text-[9px] text-secondary">Solo tienda</span>
        </div>
        <?php if (!(defined('MODULE_STORE_ENABLED') && MODULE_STORE_ENABLED)): ?>
            <p class="label-mono text-[10px] text-amber-700">Tienda deshabilitada en este entorno (`MODULE_STORE_ENABLED=0`).</p>
        <?php elseif ($storeThemeError !== null): ?>
            <p class="label-mono text-[10px] text-red-700"><?php echo s($storeThemeError); ?></p>
        <?php elseif (empty($storeThemes)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay temas publicados en la tienda.</p>
        <?php else: ?>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                <?php foreach ($storeThemes as $st): ?>
                    <?php
                    $stSlug = strtolower(trim((string) ($st['slug'] ?? '')));
                    $stName = (string) ($st['name'] ?? $stSlug);
                    $stVersion = (string) ($st['version'] ?? '');
                    $stPriceType = strtolower(trim((string) ($st['price_type'] ?? 'free')));
                    $stPriceAmount = (string) ($st['price_amount'] ?? '0');
                    $stCurrency = strtoupper((string) ($st['currency'] ?? 'EUR'));
                    $stPrice = $stPriceType === 'paid' ? trim($stPriceAmount . ' ' . $stCurrency) : 'Gratis';
                    ?>
                    <div class="border border-secondary/15 rounded-md p-3 bg-surface">
                        <p class="font-display font-bold text-primary uppercase"><?php echo s($stName); ?></p>
                        <p class="label-mono text-[10px] text-secondary"><?php echo s($stSlug); ?> · <?php echo s($stVersion !== '' ? $stVersion : 'n/a'); ?> · <?php echo s($stPrice); ?></p>
                        <?php if ($canManageThemesConfig): ?>
                            <form
                                hx-post="router.php?view=configuracion_temas&action=install_from_store"
                                hx-target="<?php echo s($temas_hx_target); ?>"
                                hx-swap="innerHTML"
                                class="mt-2"
                            >
                                <input type="hidden" name="slug" value="<?php echo s($stSlug); ?>">
                                <input type="hidden" name="version" value="<?php echo s($stVersion); ?>">
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Instalar tema</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($requested_section === 'local' && empty($themes_page)): ?>
        <p class="label-mono text-[10px] text-secondary">No hay temas cargados en `/themes`.</p>
    <?php elseif ($requested_section === 'local'): ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <?php foreach ($themes_page as $theme): ?>
                <?php
                $slug = (string) ($theme['slug'] ?? '');
                $name = (string) ($theme['name'] ?? $slug);
                $description = (string) ($theme['description'] ?? '');
                $tokens = is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [];
                $colors = is_array($tokens['colors'] ?? null) ? $tokens['colors'] : [];
                $primary = (string) ($colors['primary'] ?? '#17191C');
                $secondary = (string) ($colors['secondary'] ?? '#636870');
                $tertiary = (string) ($colors['tertiary'] ?? '#FF6A00');
                $neutral = (string) ($colors['neutral'] ?? '#F2F3F5');
                $surface = (string) ($colors['surface'] ?? '#FFFFFF');
                $typography = is_array($tokens['typography'] ?? null) ? $tokens['typography'] : [];
                $rounded = is_array($tokens['rounded'] ?? null) ? $tokens['rounded'] : [];
                $fontDisplay = (string) (($typography['display']['fontFamily'] ?? 'Space Grotesk'));
                $fontBody = (string) (($typography['body']['fontFamily'] ?? 'Inter'));
                $fontLabel = (string) (($typography['label']['fontFamily'] ?? 'IBM Plex Mono'));
                $radiusSm = (string) ($rounded['sm'] ?? '3px');
                $radiusMd = (string) ($rounded['md'] ?? '6px');
                $radiusLg = (string) ($rounded['lg'] ?? '10px');
                $themeFontHref = (string) $theme_manager->buildGoogleFontsHref($tokens);
                if ($themeFontHref === '') {
                    $themeFontHref = app_path('assets/css/theme-fonts-local.css?v=1');
                }
                $is_active = $slug === $active_slug;
                ?>
                <article class="border border-secondary/15 rounded-lg p-4 bg-neutral/20">
                    <div class="flex items-start justify-between gap-3 mb-3">
                        <div>
                            <h4 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s($name); ?></h4>
                            <p class="text-xs text-secondary"><?php echo s($description); ?></p>
                        </div>
                        <?php if ($is_active): ?>
                            <span class="<?php echo ui_badge_classes('emerald', 'soft', 'sm'); ?>">Activo</span>
                        <?php endif; ?>
                    </div>

                    <div class="grid grid-cols-5 gap-2 mb-4">
                        <div class="h-10 rounded-xs border border-secondary/20" title="primary" style="background: <?php echo s($primary); ?>;"></div>
                        <div class="h-10 rounded-xs border border-secondary/20" title="secondary" style="background: <?php echo s($secondary); ?>;"></div>
                        <div class="h-10 rounded-xs border border-secondary/20" title="tertiary" style="background: <?php echo s($tertiary); ?>;"></div>
                        <div class="h-10 rounded-xs border border-secondary/20" title="neutral" style="background: <?php echo s($neutral); ?>;"></div>
                        <div class="h-10 rounded-xs border border-secondary/20" title="surface" style="background: <?php echo s($surface); ?>;"></div>
                    </div>

                    <div class="text-[10px] label-mono text-secondary mb-3">
                        <?php echo s($primary); ?> · <?php echo s($secondary); ?> · <?php echo s($tertiary); ?>
                    </div>

                    <button
                        type="button"
                        data-theme-slug="<?php echo s($slug); ?>"
                        data-theme-primary="<?php echo s($primary); ?>"
                        data-theme-secondary="<?php echo s($secondary); ?>"
                        data-theme-tertiary="<?php echo s($tertiary); ?>"
                        data-theme-neutral="<?php echo s($neutral); ?>"
                        data-theme-surface="<?php echo s($surface); ?>"
                        data-theme-font-body="<?php echo s($fontBody); ?>"
                        data-theme-font-display="<?php echo s($fontDisplay); ?>"
                        data-theme-font-label="<?php echo s($fontLabel); ?>"
                        data-theme-radius-sm="<?php echo s($radiusSm); ?>"
                        data-theme-radius-md="<?php echo s($radiusMd); ?>"
                        data-theme-radius-lg="<?php echo s($radiusLg); ?>"
                        data-theme-fonts-href="<?php echo s($themeFontHref); ?>"
                        <?php echo ui_selected_attribute($is_active, 'pressed'); ?>
                        class="<?php echo ui_selectable_classes('card'); ?> w-full rounded-2xl border px-4 py-2.5 label-mono text-[10px] transition-all<?php echo $is_active ? ' cursor-default' : ''; ?>"
                        <?php echo $is_active ? 'disabled' : ''; ?>
                    >
                        <?php echo $is_active ? 'Tema activo' : 'Aplicar tema'; ?>
                    </button>
                    <?php if (!$is_active): ?>
                        <button
                            type="button"
                            data-theme-preview="1"
                            data-theme-slug="<?php echo s($slug); ?>"
                            data-theme-primary="<?php echo s($primary); ?>"
                            data-theme-secondary="<?php echo s($secondary); ?>"
                            data-theme-tertiary="<?php echo s($tertiary); ?>"
                            data-theme-neutral="<?php echo s($neutral); ?>"
                            data-theme-surface="<?php echo s($surface); ?>"
                            data-theme-font-body="<?php echo s($fontBody); ?>"
                            data-theme-font-display="<?php echo s($fontDisplay); ?>"
                            data-theme-font-label="<?php echo s($fontLabel); ?>"
                            data-theme-radius-sm="<?php echo s($radiusSm); ?>"
                            data-theme-radius-md="<?php echo s($radiusMd); ?>"
                            data-theme-radius-lg="<?php echo s($radiusLg); ?>"
                            data-theme-fonts-href="<?php echo s($themeFontHref); ?>"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?> mt-2 w-full md:hidden"
                        >Previsualizar</button>

                        <form
                            hx-post="router.php?view=configuracion_temas&action=delete_theme"
                            hx-target="<?php echo s($temas_hx_target); ?>"
                            hx-swap="innerHTML"
                            class="mt-2"
                            onsubmit="return confirm('¿Eliminar este tema local?');"
                        >
                            <input type="hidden" name="slug" value="<?php echo s($slug); ?>">
                            <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?> w-full">Eliminar tema</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="mt-5 pt-4 border-t border-secondary/10 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <p class="label-mono text-[10px] text-secondary">
                Mostrando <?php echo $total_themes > 0 ? ($offset_themes + 1) : 0; ?>-<?php echo min($offset_themes + $requested_per_page, $total_themes); ?>
                de <?php echo $total_themes; ?> temas
            </p>
            <div class="inline-flex items-center gap-2">
                <button
                    type="button"
                    <?php if ($requested_page > 1): ?>
                        hx-get="<?php echo s($build_themes_query(['page' => $requested_page - 1])); ?>"
                        hx-target="<?php echo s($temas_hx_target); ?>"
                        hx-swap="innerHTML"
                    <?php else: ?>
                        disabled
                    <?php endif; ?>
                    class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary disabled:text-secondary disabled:opacity-60 hover:bg-neutral transition-all"
                >
                    Anterior
                </button>
                <span class="label-mono text-[9px] text-secondary px-2">Página <?php echo $requested_page; ?> / <?php echo $total_pages; ?></span>
                <button
                    type="button"
                    <?php if ($requested_page < $total_pages): ?>
                        hx-get="<?php echo s($build_themes_query(['page' => $requested_page + 1])); ?>"
                        hx-target="<?php echo s($temas_hx_target); ?>"
                        hx-swap="innerHTML"
                    <?php else: ?>
                        disabled
                    <?php endif; ?>
                    class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary disabled:text-secondary disabled:opacity-60 hover:bg-neutral transition-all"
                >
                    Siguiente
                </button>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    const buttons = document.querySelectorAll('button[data-theme-slug]');
    if (!buttons.length) return;
    const previewButtons = document.querySelectorAll('button[data-theme-preview="1"]');
    let previewTimer = null;
    let committedSnapshot = null;

    function pickLogoColor(tertiary, primary) {
        const h = String(tertiary || '').trim();
        if (!/^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(h)) return String(primary || tertiary || '');
        let hex = h;
        if (hex.length === 4) {
            hex = '#' + hex[1] + hex[1] + hex[2] + hex[2] + hex[3] + hex[3];
        }
        const r = parseInt(hex.slice(1, 3), 16);
        const g = parseInt(hex.slice(3, 5), 16);
        const b = parseInt(hex.slice(5, 7), 16);
        const lum = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
        return lum > 0.72 ? String(primary || tertiary || '') : String(tertiary || primary || '');
    }

    function syncSidebarLogoColor() {
        const root = document.documentElement;
        const styles = getComputedStyle(root);
        const tertiary = (root.style.getPropertyValue('--color-tertiary') || styles.getPropertyValue('--color-tertiary') || '').trim();
        const primary = (root.style.getPropertyValue('--color-primary') || styles.getPropertyValue('--color-primary') || '').trim();
        const next = pickLogoColor(tertiary, primary);
        if (next && document.body) {
            document.body.style.setProperty('--crm-logo-color', next);
        }
    }

    function applyThemeToDocument(button) {
        const root = document.documentElement;
        const map = [
            ['--color-primary', 'themePrimary'],
            ['--color-secondary', 'themeSecondary'],
            ['--color-tertiary', 'themeTertiary'],
            ['--color-neutral', 'themeNeutral'],
            ['--color-surface', 'themeSurface'],
            ['--font-body', 'themeFontBody'],
            ['--font-display', 'themeFontDisplay'],
            ['--font-label', 'themeFontLabel'],
            ['--radius-sm', 'themeRadiusSm'],
            ['--radius-md', 'themeRadiusMd'],
            ['--radius-lg', 'themeRadiusLg']
        ];
        map.forEach(([cssVar, datasetKey]) => {
            const value = button.dataset[datasetKey];
            if (value) {
                root.style.setProperty(cssVar, value);
            }
        });

        const fontsHref = button.dataset.themeFontsHref || '';
        if (fontsHref) {
            let fontsLink = document.getElementById('theme-fonts-link');
            if (!fontsLink) {
                fontsLink = document.createElement('link');
                fontsLink.id = 'theme-fonts-link';
                fontsLink.rel = 'stylesheet';
                document.head.appendChild(fontsLink);
            }
            if (fontsLink.getAttribute('href') !== fontsHref) {
                fontsLink.setAttribute('href', fontsHref);
            }
        }

        syncSidebarLogoColor();
    }
    function captureThemeSnapshot() {
        const root = document.documentElement;
        const vars = [
            '--color-primary',
            '--color-secondary',
            '--color-tertiary',
            '--color-neutral',
            '--color-surface',
            '--font-body',
            '--font-display',
            '--font-label',
            '--radius-sm',
            '--radius-md',
            '--radius-lg'
        ];
        const values = {};
        vars.forEach((v) => {
            values[v] = root.style.getPropertyValue(v);
        });
        const fontsLink = document.getElementById('theme-fonts-link');
        return {
            values,
            fontsHref: fontsLink ? (fontsLink.getAttribute('href') || '') : ''
        };
    }
    function restoreThemeSnapshot(snapshot) {
        if (!snapshot) return;
        const root = document.documentElement;
        Object.entries(snapshot.values || {}).forEach(([k, v]) => {
            root.style.setProperty(k, v || '');
        });
        const fontsLink = document.getElementById('theme-fonts-link');
        if (fontsLink && snapshot.fontsHref) {
            fontsLink.setAttribute('href', snapshot.fontsHref);
        }
        syncSidebarLogoColor();
    }
    committedSnapshot = captureThemeSnapshot();
    function schedulePreview(button) {
        if (previewTimer) {
            clearTimeout(previewTimer);
            previewTimer = null;
        }
        previewTimer = setTimeout(() => applyThemeToDocument(button), 60);
    }
    function clearPreview() {
        if (previewTimer) {
            clearTimeout(previewTimer);
            previewTimer = null;
        }
        restoreThemeSnapshot(committedSnapshot);
    }

    buttons.forEach((button) => {
        if (!button.disabled) {
            button.addEventListener('mouseenter', () => schedulePreview(button));
            button.addEventListener('focus', () => schedulePreview(button));
            button.addEventListener('mouseleave', clearPreview);
            button.addEventListener('blur', clearPreview);
        }
        button.addEventListener('click', async () => {
            if (button.disabled) return;
            const slug = button.getAttribute('data-theme-slug') || '';
            if (!slug) return;

            button.disabled = true;
            const originalText = button.textContent;
            button.textContent = 'Aplicando...';

            try {
                const response = await fetch('actions/usuarios/save_setting.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ key: 'theme_slug', value: slug })
                });
                const payload = await response.json();
                if (!response.ok || !payload?.ok) {
                    throw new Error(payload?.error || 'Error al guardar el tema.');
                }
                if (payload.theme_runtime && window.CoreThemeRuntime?.apply) {
                    window.CoreThemeRuntime.apply(payload.theme_runtime);
                } else {
                    applyThemeToDocument(button);
                }
                committedSnapshot = captureThemeSnapshot();
                const currentUrl = new URL(window.location.href);
                const currentSection = String(currentUrl.searchParams.get('section') || 'configuracion_temas');
                const studioSlug = String(currentUrl.searchParams.get('studio_slug') || '').trim();
                const routerParams = new URLSearchParams({ view: 'configuracion_temas', section: currentSection });
                const adminParams = new URLSearchParams({ view: 'configuracion', section: 'configuracion_temas' });
                if (studioSlug) {
                    routerParams.set('studio_slug', studioSlug);
                    adminParams.set('studio_slug', studioSlug);
                }
                const routerUrl = 'router.php?' + routerParams.toString();
                const adminUrl = 'admin.php?' + adminParams.toString();
                if (window.CoreConfigSpa && typeof window.CoreConfigSpa.reload === 'function' && window.CoreConfigSpa.reload(routerUrl, adminUrl)) {
                    return;
                }
                window.location.href = adminUrl;
            } catch (error) {
                button.disabled = false;
                button.textContent = originalText;
                alert(error?.message || 'No se pudo aplicar el tema.');
            }
        });
    });

    previewButtons.forEach((button) => {
        button.addEventListener('click', () => {
            schedulePreview(button);
            setTimeout(() => restoreThemeSnapshot(committedSnapshot), 1800);
        });
    });
})();
</script>
<script>
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
})();
</script>
<script>
(() => {
    const refresh = () => {
        const themeSelect = document.getElementById('theme-lab-theme');
        const presetSelect = document.getElementById('theme-lab-preset');
        const frame = document.getElementById('theme-lab-frame');
        if (!themeSelect || !presetSelect || !frame) return;
        const params = new URLSearchParams({
            slug: String(themeSelect.value || ''),
            preset: String(presetSelect.value || 'enterprise')
        });
        frame.src = 'theme_preview.php?' + params.toString();
    };
    if (!window.__themeLabEventsBound) {
        window.__themeLabEventsBound = true;
        document.addEventListener('change', (event) => {
            if (event.target?.matches?.('#theme-lab-theme, #theme-lab-preset')) {
                refresh();
            }
        });
    }
})();
</script>
