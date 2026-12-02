<?php
/**
 * Kit de interfaz del módulo tecnicos: cabecera (module_hero del core), barra de
 * secciones, portador de feedback, insignias por tono y JS compartido versionado.
 *
 * Reglas (BUILD_SPEC.md §UI):
 *  - Piel de botones/campos/insignias/pestañas SIEMPRE con primitivas del core:
 *    ui_button_classes(), ui_field_classes(), ui_field_label_classes(), ui_render_badge(),
 *    ui_selectable_classes()+ui_selected_attribute(). Nada de bg-*-500 a mano en controles.
 *  - Clases propias SOLO para maquetación de superficies del dominio (tarjetas de orden,
 *    mapa, tablero), acotadas bajo [data-module-root="huerta_erp"] .tec-*.
 *  - Navegación: hx-get + hx-target="#main-content" (o tecGo()); nunca window.location.
 *  - Confirmaciones: tecConfirm() (promesa). Nada de confirm()/alert() nativos.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';

if (defined('TEC_UI_LOADED')) {
    return;
}
define('TEC_UI_LOADED', 1);

const TEC_JS_VERSION = '1.0.0';

/** Secciones del módulo (el manifiesto declara permiso y ruta; esto declara presencia). */
function tec_navegacion(): array
{
    return [
        ['view' => 'tec_control', 'label' => 'Control'],
        ['view' => 'tec_ordenes', 'label' => 'Órdenes fibra'],
        ['view' => 'tec_reformas', 'label' => 'Reformas'],
        ['view' => 'tec_produccion', 'label' => 'Producción'],
        ['view' => 'tec_conciliacion', 'label' => 'Conciliación'],
        ['view' => 'tec_tecnicos', 'label' => 'Técnicos'],
        ['view' => 'tec_horarios', 'label' => 'Horarios'],
        ['view' => 'tec_almacen', 'label' => 'Almacén'],
        ['view' => 'tec_equipos', 'label' => 'Equipos'],
        ['view' => 'tec_vehiculos', 'label' => 'Vehículos'],
        ['view' => 'tec_dashboard', 'label' => 'Rentabilidad'],
        ['view' => 'tec_ajustes', 'label' => 'Ajustes'],
        ['view' => 'tec_mi_jornada', 'label' => 'Mi jornada'],
    ];
}

/**
 * Secciones a mostrar en la barra de una vista: SOLO las de su mismo grupo del
 * organigrama (Fibra, Reformas, Almacén y vehículos, Rentabilidad, Campo,
 * Ajustes…). La fuente de la verdad de los grupos es hue_nav_grupos() (sidebar);
 * aquí se filtra tec_navegacion() a las vistas de ese grupo. Si no se puede
 * resolver el grupo, se devuelve la barra completa (comportamiento anterior).
 */
function tec_navegacion_grupo(string $vistaActiva): array
{
    $todas = tec_navegacion();
    try {
        if (!function_exists('hue_nav_grupos')) {
            $flujo = __DIR__ . '/hue_flujo.php';
            if (is_file($flujo)) {
                require_once $flujo;
            }
        }
        if (!function_exists('hue_nav_grupos')) {
            return $todas;
        }
        $delGrupo = null;
        foreach (hue_nav_grupos() as $grupo) {
            $vistas = [];
            foreach ($grupo['links'] as $l) {
                if (($l[0] ?? '') !== '') {
                    $vistas[$l[0]] = true;
                }
            }
            if (isset($vistas[$vistaActiva])) {
                $delGrupo = $vistas;
                break;
            }
        }
        if ($delGrupo === null) {
            return $todas;
        }
        $filtradas = array_values(array_filter($todas, static fn($it) => isset($delGrupo[$it['view']])));
        return $filtradas !== [] ? $filtradas : $todas;
    } catch (Throwable $e) {
        return $todas;
    }
}

/** URL staff de una vista con parámetros (para href/hx-get). */
function tec_url(string $view, array $params = []): string
{
    $q = http_build_query(array_filter($params, static fn($v) => $v !== null && $v !== ''));
    return 'router.php?view=' . $view . ($q !== '' ? '&' . $q : '');
}

/** URL de acción (POST por hx-post/fetch). Para fetch JSON añadir &ajax=1 (tecPost lo hace solo). */
function tec_action_url(string $view, string $action, array $params = []): string
{
    return tec_url($view, $params) . '&action=' . $action;
}

/** Atributos de un enlace de navegación interna ya escapados. */
function tec_nav_attrs(string $url): string
{
    return 'href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"';
}

function tec_badge(string $label, string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string
{
    if (function_exists('ui_render_badge')) {
        return (string) ui_render_badge($label, $tone, $variant, $size);
    }
    return '<span class="tec-badge tec-badge--' . s($tone) . '">' . s($label) . '</span>';
}

function tec_btn(string $variant = 'secondary', string $size = 'md', bool $iconOnly = false): string
{
    return (function_exists('ui_button_classes') ? (string) ui_button_classes($variant, $size, $iconOnly) : 'tec-btn tec-btn--' . $variant) . ' inline-flex items-center gap-1.5';
}

function tec_field(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string
{
    return function_exists('ui_field_classes') ? (string) ui_field_classes($variant, $size, $width, $family) : 'tec-field';
}

function tec_label(string $size = 'md'): string
{
    return function_exists('ui_field_label_classes') ? (string) ui_field_label_classes($size) : 'tec-label';
}

function tec_help(string $size = 'md'): string
{
    return function_exists('ui_field_help_classes') ? (string) ui_field_help_classes($size) : 'tec-help';
}

/** Icono SVG en línea (trazo tipo Lucide). */
function tec_icon(string $name, string $class = 'tec-ico'): string
{
    static $p = [
        'map' => '<path d="M9 18l-6 3V6l6-3 6 3 6-3v15l-6 3-6-3z"/><path d="M9 3v15M15 6v15"/>',
        'pin' => '<path d="M12 22s7-7.2 7-12a7 7 0 1 0-14 0c0 4.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
        'refresh' => '<path d="M21 12a9 9 0 1 1-2.64-6.36L21 8"/><path d="M21 3v5h-5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5M12 3v12"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'truck' => '<path d="M1 3h15v13H1zM16 8h4l3 3v5h-7"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
        'box' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'chat' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'camera' => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
        'swap' => '<path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
        'wrench' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'alert' => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'euro' => '<path d="M4 10h12M4 14h9M19 6a7.7 7.7 0 0 0-5.2-2A7.9 7.9 0 0 0 6 12c0 4.4 3.5 8 7.8 8 2 0 3.8-.8 5.2-2"/>',
        'fuel' => '<path d="M3 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18M3 22h12M15 10h2a2 2 0 0 1 2 2v3a2 2 0 0 0 4 0V9l-3-3"/><path d="M6 7h6"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'barcode' => '<path d="M3 5v14M7 5v14M11 5v14M14 5v14M18 5v14M21 5v14"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'key' => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
        'eye' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'trash' => '<path d="M3 6h18M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'edit' => '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'signature' => '<path d="M3 17c3-3 5-9 7-9s-1 9 2 9 3-4 5-4 2 3 4 3"/><path d="M3 21h18"/>',
    ];
    $d = $p[$name] ?? $p['check'];
    return '<svg class="' . s($class) . '" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/** Portador del toast global del core (no pinta caja propia). */
function tec_feedback(mixed $resultado): string
{
    if (!is_array($resultado) || !array_key_exists('ok', $resultado)) {
        return '';
    }
    $ok = $resultado['ok'] === true;
    $msg = $ok ? (string) ($resultado['message'] ?? 'Guardado.') : (string) ($resultado['error'] ?? 'No se pudo completar la acción.');
    return '<div data-action-feedback="1" data-feedback-type="' . ($ok ? 'success' : 'error') . '" data-feedback-message="' . s($msg) . '" hidden></div>'
        . '<div class="tec-flash tec-flash--' . ($ok ? 'ok' : 'err') . '" data-tec-flash role="status">' . s($msg) . '</div>';
}

/**
 * Abre el shell de una vista: cabecera del core + barra de secciones + raíz del módulo.
 * $accionesHtml: botones de la cabecera (ya escapados).
 */
function tec_shell_open(string $vistaActiva, string $titulo, string $descripcion, string $accionesHtml = '', mixed $resultado = null): void
{
    $moduleHeroTitle = $titulo;
    $moduleHeroDescription = $descripcion;
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-4';
    $moduleHeroActionsHtml = $accionesHtml;
    $hero = __DIR__ . '/../../../views/partials/module_hero.php';
    if (is_file($hero)) {
        include $hero;
    } else {
        echo '<header class="tec-hero"><div><h1>' . s($titulo) . '</h1><p>' . s($descripcion) . '</p></div><div class="tec-hero__actions">' . $accionesHtml . '</div></header>';
    }
    $url = 'router.php?' . http_build_query(array_diff_key($_GET, ['action' => 1, 'ajax' => 1, '_tec' => 1]));
    echo '<div data-module-root="huerta_erp" data-tec-view="' . s($vistaActiva) . '" data-tec-url="' . s($url) . '" class="tec-root space-y-4">';
    echo '<nav class="tec-sections" aria-label="Secciones de Técnicos"><div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1">';
    foreach (tec_navegacion_grupo($vistaActiva) as $it) {
        $on = $it['view'] === $vistaActiva;
        $u = tec_url($it['view']);
        $sel = function_exists('ui_selected_attribute') ? (string) ui_selected_attribute($on, 'current') : ($on ? 'aria-current="page"' : '');
        $cls = function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('segment') : 'tec-seg';
        echo '<a ' . tec_nav_attrs($u) . ' ' . $sel . ' class="' . s($cls) . ' inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold">' . s($it['label']) . '</a>';
    }
    echo '</div></nav>';
    echo tec_feedback($resultado);
    tec_shared_css();
}

function tec_shell_close(): void
{
    echo '</div>';
    tec_shared_js();
    echo '<script data-fragment-script="tecnicos-flash">setTimeout(function(){document.querySelectorAll("[data-tec-flash]").forEach(function(n){n.remove();});},6000);</script>';
}

/** Aviso de esquema no instalado. Devuelve true si la vista debe cortar. */
function tec_guard_schema(PDO $pdo): bool
{
    if (tec_schema_ready($pdo)) {
        return false;
    }
    echo '<div class="tec-card" role="alert"><strong>El módulo Técnicos no está instalado del todo.</strong> Ve a Gestión → Módulos y pulsa Instalar/Actualizar en «Técnicos de campo».</div>';
    return true;
}

function tec_shared_css(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    ?>
<style>
[data-module-root="huerta_erp"] .hidden, [data-module-root="huerta_erp"] [hidden]{display:none!important}
[data-module-root="huerta_erp"] .tec-ico{width:16px;height:16px;flex:none}
[data-module-root="huerta_erp"] .tec-card{background:var(--color-surface,#fff);border:1px solid rgba(100,116,139,.18);border-radius:14px;padding:16px}
[data-module-root="huerta_erp"] .tec-card__title{font-weight:700;font-size:14px;margin:0 0 10px;display:flex;align-items:center;gap:8px}
[data-module-root="huerta_erp"] .tec-grid{display:grid;gap:16px}
[data-module-root="huerta_erp"] .tec-kpis{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}
[data-module-root="huerta_erp"] .tec-kpi{background:var(--color-surface,#fff);border:1px solid rgba(100,116,139,.18);border-radius:14px;padding:12px 14px}
[data-module-root="huerta_erp"] .tec-kpi__label{font-size:11px;text-transform:uppercase;letter-spacing:.04em;opacity:.65}
[data-module-root="huerta_erp"] .tec-kpi__value{font-size:22px;font-weight:800;line-height:1.2;margin-top:2px}
[data-module-root="huerta_erp"] .tec-kpi__sub{font-size:12px;opacity:.7}
[data-module-root="huerta_erp"] .tec-table-wrap{overflow-x:auto;border:1px solid rgba(100,116,139,.18);border-radius:12px}
[data-module-root="huerta_erp"] table.tec-table{width:100%;border-collapse:collapse;font-size:13px}
[data-module-root="huerta_erp"] table.tec-table th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.04em;opacity:.7;padding:8px 10px;border-bottom:1px solid rgba(100,116,139,.2);white-space:nowrap;background:rgba(100,116,139,.06)}
[data-module-root="huerta_erp"] table.tec-table td{padding:8px 10px;border-bottom:1px solid rgba(100,116,139,.12);vertical-align:top}
[data-module-root="huerta_erp"] table.tec-table td.num,[data-module-root="huerta_erp"] table.tec-table th.num{text-align:right;font-variant-numeric:tabular-nums}
[data-module-root="huerta_erp"] table.tec-table tr:hover td{background:rgba(100,116,139,.04)}
[data-module-root="huerta_erp"] .tec-muted{opacity:.65;font-size:12px}
[data-module-root="huerta_erp"] .tec-toolbar{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end}
[data-module-root="huerta_erp"] .tec-flash{border-radius:10px;padding:8px 12px;font-size:13px;font-weight:600}
[data-module-root="huerta_erp"] .tec-flash--ok{background:rgba(22,163,74,.1);color:#166534}
[data-module-root="huerta_erp"] .tec-flash--err{background:rgba(220,38,38,.1);color:#991b1b}
[data-module-root="huerta_erp"] .tec-empty{padding:28px;text-align:center;opacity:.7;font-size:13px}
[data-module-root="huerta_erp"] .tec-dot{display:inline-block;width:10px;height:10px;border-radius:999px;flex:none}
[data-module-root="huerta_erp"] .tec-brand{display:inline-flex;align-items:center;border-radius:6px;padding:2px 8px;font-size:11px;font-weight:800;letter-spacing:.02em;text-transform:uppercase}
/* Tarjeta de orden al estilo del portal "Planificación" de la operadora */
[data-module-root="huerta_erp"] .tec-orden{position:relative;border:1px solid rgba(100,116,139,.18);border-left:4px solid var(--tec-orden-color,#f59e0b);border-radius:10px;padding:12px 14px;background:var(--color-surface,#fff)}
[data-module-root="huerta_erp"] .tec-orden__linea{font-weight:700;font-size:13px;color:var(--tec-orden-color,#f59e0b)}
[data-module-root="huerta_erp"] .tec-orden__cliente{font-weight:700;font-size:13px;margin-top:4px}
[data-module-root="huerta_erp"] .tec-orden__meta{font-size:12px;opacity:.8;line-height:1.5}
/* Modal propio (HTMX-safe) */
[data-module-root="huerta_erp"] .tec-modal{position:fixed;inset:0;z-index:60;display:flex;align-items:flex-start;justify-content:center;padding:4vh 12px;background:rgba(15,23,42,.45);overflow-y:auto}
[data-module-root="huerta_erp"] .tec-modal__dialog{background:var(--color-surface,#fff);border-radius:16px;width:100%;max-width:720px;box-shadow:0 20px 50px rgba(0,0,0,.25)}
[data-module-root="huerta_erp"] .tec-modal__dialog--wide{max-width:1040px}
[data-module-root="huerta_erp"] .tec-modal__head{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 18px;border-bottom:1px solid rgba(100,116,139,.18)}
[data-module-root="huerta_erp"] .tec-modal__body{padding:16px 18px}
[data-module-root="huerta_erp"] .tec-modal__foot{display:flex;justify-content:flex-end;gap:8px;padding:12px 18px;border-top:1px solid rgba(100,116,139,.18)}
[data-module-root="huerta_erp"] .tec-form-grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr))}
[data-module-root="huerta_erp"] .tec-tabs{display:flex;gap:4px;flex-wrap:wrap}
@media (max-width:640px){[data-module-root="huerta_erp"] .tec-kpi__value{font-size:18px}}
.tec-toast-host{position:fixed;right:16px;bottom:16px;z-index:80;display:flex;flex-direction:column;gap:8px}
.tec-toast{background:#0f172a;color:#fff;border-radius:10px;padding:10px 14px;font-size:13px;box-shadow:0 10px 30px rgba(0,0,0,.25);max-width:360px}
.tec-toast--error{background:#991b1b}
.tec-confirm{position:fixed;inset:0;z-index:90;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.45);padding:16px}
.tec-confirm__box{background:#fff;color:#0f172a;border-radius:14px;max-width:420px;width:100%;padding:18px;box-shadow:0 20px 50px rgba(0,0,0,.3)}
.tec-confirm__actions{display:flex;justify-content:flex-end;gap:8px;margin-top:14px}
</style>
    <?php
}

/**
 * JS compartido (guard VERSIONADO con teardown: el shell no recarga entre navegaciones).
 * API global: tecGo(url), tecReload(), tecPost(url, data|FormData) → Promise<json>,
 * tecGet(url) → Promise<json>, tecConfirm(msg, {tone}) → Promise<bool>, tecToast(msg, tipo),
 * tecModal.open(id)/close(id). Declarativo:
 *   data-tec-open="<id modal>"   abre modal;  data-tec-close  cierra el modal contenedor
 *   form[data-tec-ajax]          envía por fetch (&ajax=1) y al OK recarga la vista (o data-tec-after="none")
 *   [data-tec-confirm="texto"]   pide confirmación antes de submit/click
 */
function tec_shared_js(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    ?>
<script data-fragment-script="tecnicos-shared">
(function () {
    var TEC_JS = <?php echo json_encode(TEC_JS_VERSION); ?>;
    if (window.__tecSharedVersion === TEC_JS) { return; }
    if (window.__tecTeardown) { window.__tecTeardown.forEach(function (off) { try { off(); } catch (e) {} }); }
    window.__tecTeardown = []; window.__tecSharedVersion = TEC_JS;
    function on(t, tipo, fn, cap) { t.addEventListener(tipo, fn, cap); window.__tecTeardown.push(function () { t.removeEventListener(tipo, fn, cap); }); }
    function root() { return document.querySelector('[data-module-root="huerta_erp"]'); }
    function sinTec(url) { return String(url).replace(/[?&]_tec=\d+/, ''); }

    window.tecGo = function (url, push) {
        url = sinTec(url);
        if (window.htmx && document.getElementById('main-content')) {
            window.htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
            if (push !== false) { try { history.pushState({}, '', url.replace(/^router\.php/, window.location.pathname.indexOf('admin.php') >= 0 ? 'admin.php' : 'router.php')); } catch (e) {} }
        } else { window.location.href = url; }
    };
    window.tecReload = function () {
        var r = root(); var url = r ? r.getAttribute('data-tec-url') : window.location.href;
        url = sinTec(url) + (url.indexOf('?') >= 0 ? '&' : '?') + '_tec=' + Date.now();
        if (window.htmx && document.getElementById('main-content')) { window.htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' }); }
        else { window.location.href = url; }
    };
    function conAjax(url) { return url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1'; }
    function parse(r) {
        return r.text().then(function (t) {
            try { return JSON.parse(t); } catch (e) {
                var m = t.match(/data-feedback-type="(success|error)"[^>]*data-feedback-message="([^"]*)"/);
                if (m) { return { ok: m[1] === 'success', message: m[2], error: m[2] }; }
                return { ok: r.ok, error: r.ok ? null : ('Error ' + r.status) };
            }
        });
    }
    window.tecPost = function (url, data) {
        var body = data instanceof FormData ? data : (function () { var f = new FormData(); Object.keys(data || {}).forEach(function (k) { var v = data[k]; if (Array.isArray(v)) { v.forEach(function (x) { f.append(k + '[]', x); }); } else if (v !== undefined && v !== null) { f.append(k, v); } }); return f; })();
        return fetch(conAjax(url), { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(parse);
    };
    window.tecGet = function (url) {
        return fetch(conAjax(url), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(parse);
    };
    window.tecToast = function (msg, tipo) {
        if (!msg) { return; }
        var host = document.querySelector('.tec-toast-host');
        if (!host) { host = document.createElement('div'); host.className = 'tec-toast-host'; host.setAttribute('aria-live', 'polite'); document.body.appendChild(host); }
        var t = document.createElement('div'); t.className = 'tec-toast' + (tipo === 'error' ? ' tec-toast--error' : ''); t.textContent = msg; host.appendChild(t);
        setTimeout(function () { t.remove(); }, 4200);
    };
    window.tecConfirm = function (msg, opts) {
        opts = opts || {};
        if (typeof window.nxConfirm === 'function') { return Promise.resolve(window.nxConfirm(msg, opts)); }
        return new Promise(function (resolve) {
            var prev = document.activeElement;
            var w = document.createElement('div'); w.className = 'tec-confirm'; w.setAttribute('role', 'alertdialog'); w.setAttribute('aria-modal', 'true');
            w.innerHTML = '<div class="tec-confirm__box"><p style="margin:0;font-size:14px"></p><div class="tec-confirm__actions"><button type="button" data-tec-confirm-cancel class="<?php echo s(tec_btn('secondary', 'sm')); ?>">Cancelar</button><button type="button" data-tec-confirm-accept class="<?php echo s(tec_btn('primary', 'sm')); ?>">Confirmar</button></div></div>';
            w.querySelector('p').textContent = msg;
            if (opts.tone === 'danger') { w.querySelector('[data-tec-confirm-accept]').className = <?php echo json_encode(tec_btn('danger', 'sm')); ?>; }
            document.body.appendChild(w);
            var ok = w.querySelector('[data-tec-confirm-accept]'); ok.focus();
            function fin(v) { w.remove(); document.removeEventListener('keydown', key, true); if (prev && prev.focus) { prev.focus(); } resolve(v); }
            function key(e) { if (e.key === 'Escape') { e.preventDefault(); fin(false); } if (e.key === 'Tab') { e.preventDefault(); (document.activeElement === ok ? w.querySelector('[data-tec-confirm-cancel]') : ok).focus(); } }
            document.addEventListener('keydown', key, true);
            ok.addEventListener('click', function () { fin(true); });
            w.querySelector('[data-tec-confirm-cancel]').addEventListener('click', function () { fin(false); });
        });
    };
    window.tecModal = {
        open: function (id) { var m = document.getElementById(id); if (!m) { return; } m.hidden = false; m.classList.remove('hidden'); var f = m.querySelector('input:not([type=hidden]),select,textarea'); if (f) { setTimeout(function () { f.focus(); }, 30); } },
        close: function (id) { var m = typeof id === 'string' ? document.getElementById(id) : id; if (m) { m.hidden = true; } }
    };

    // Red de seguridad hx-boost: enlaces router.php? dentro del módulo sin hx-get → tecGo. Misma vista → tecGo siempre.
    on(document, 'click', function (e) {
        var a = e.target.closest && e.target.closest('[data-module-root="huerta_erp"] a[href^="router.php?"]');
        if (!a || a.target === '_blank' || a.hasAttribute('download') || a.getAttribute('hx-boost') === 'false' || e.ctrlKey || e.metaKey) { return; }
        var r = root(); var cur = r ? (r.getAttribute('data-tec-url') || '') : '';
        var vDest = (a.getAttribute('href').match(/[?&]view=([a-z_]+)/) || [])[1];
        var vCur = (cur.match(/[?&]view=([a-z_]+)/) || [])[1];
        if (!a.hasAttribute('hx-get') || (vDest && vDest === vCur)) { e.preventDefault(); e.stopPropagation(); window.tecGo(a.getAttribute('href')); }
    }, true);

    on(document, 'click', function (e) {
        var o = e.target.closest && e.target.closest('[data-tec-open]');
        if (o) { e.preventDefault(); window.tecModal.open(o.getAttribute('data-tec-open')); return; }
        var c = e.target.closest && e.target.closest('[data-tec-close]');
        if (c) { e.preventDefault(); window.tecModal.close(c.closest('.tec-modal')); return; }
        var m = e.target.classList && e.target.classList.contains('tec-modal') ? e.target : null;
        if (m && m.closest('[data-module-root="huerta_erp"]')) { window.tecModal.close(m); }
    });
    on(document, 'keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        var abiertos = Array.prototype.filter.call(document.querySelectorAll('[data-module-root="huerta_erp"] .tec-modal'), function (m) { return !m.hidden; });
        if (abiertos.length) { window.tecModal.close(abiertos[abiertos.length - 1]); }
    });
    // Confirmación declarativa en botones/enlaces (fase captura: antes que htmx).
    on(document, 'click', function (e) {
        var b = e.target.closest && e.target.closest('[data-module-root="huerta_erp"] [data-tec-confirm]:not(form)');
        if (!b || b.dataset.tecConfirmed === '1') { return; }
        e.preventDefault(); e.stopImmediatePropagation();
        window.tecConfirm(b.getAttribute('data-tec-confirm'), { tone: b.getAttribute('data-tec-confirm-tone') || 'danger' }).then(function (ok) {
            if (!ok) { return; } b.dataset.tecConfirmed = '1'; b.click(); delete b.dataset.tecConfirmed;
        });
    }, true);
    // Formularios por fetch: form[data-tec-ajax] (hx-boost="false" obligatorio en el form).
    on(document, 'submit', function (e) {
        var f = e.target;
        if (!f.matches || !f.matches('[data-module-root="huerta_erp"] form[data-tec-ajax]')) { return; }
        e.preventDefault(); e.stopImmediatePropagation();
        var enviar = function () {
            var btn = f.querySelector('[type=submit]'); if (btn) { btn.disabled = true; }
            window.tecPost(f.getAttribute('action'), new FormData(f)).then(function (res) {
                if (btn) { btn.disabled = false; }
                if (res && res.ok) {
                    window.tecToast(res.message || 'Guardado.', 'success');
                    var after = f.getAttribute('data-tec-after') || 'reload';
                    var m = f.closest('.tec-modal'); if (m && after !== 'keep') { window.tecModal.close(m); }
                    if (after === 'reload') { window.tecReload(); }
                    f.dispatchEvent(new CustomEvent('tec:saved', { bubbles: true, detail: res }));
                } else { window.tecToast((res && (res.error || res.message)) || 'No se pudo guardar.', 'error'); }
            }).catch(function () { if (btn) { btn.disabled = false; } window.tecToast('Error de red. Inténtalo de nuevo.', 'error'); });
        };
        var msg = f.getAttribute('data-tec-confirm');
        if (msg) { window.tecConfirm(msg, { tone: f.getAttribute('data-tec-confirm-tone') || 'danger' }).then(function (ok) { if (ok) { enviar(); } }); } else { enviar(); }
    }, true);
})();
</script>
    <?php
}
