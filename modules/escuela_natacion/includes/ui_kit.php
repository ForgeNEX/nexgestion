<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/ui_kit.php
// Kit visual del Programa Creador Playoff. Reproduce la piel de los prototipos del cliente
// (Vercel "Escuela del Agua OS", Gemini Cribado, Control de Asistencia y Panel Playoff) con
// clases propias acotadas a [data-module-root="escuela_natacion"] .swim-*. No selecciona
// input/select/textarea: los campos usan las primitivas del core (swim_field_classes()).

declare(strict_types=1);

if (defined('SWIM_UI_KIT_LOADED')) {
    return;
}
define('SWIM_UI_KIT_LOADED', 1);

const SWIM_UI_VERSION = '2.1.0';

if (!function_exists('s')) {
    function s(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

/** Clases de campo del core (con respaldo fuera del core). */
function swim_field_classes(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string
{
    if (function_exists('ui_field_classes')) {
        return (string) ui_field_classes($variant, $size, $width, $family);
    }
    $base = 'swim-field' . ($size === 'sm' ? ' swim-field--sm' : '') . ($width === 'block' ? ' swim-field--block' : '') . ($family === 'mono' ? ' swim-mono' : '');
    return $variant === 'select' ? $base . ' swim-field--select' : $base;
}

function swim_label_classes(string $size = 'md'): string
{
    return function_exists('ui_field_label_classes') ? (string) ui_field_label_classes($size) : 'swim-label';
}

/** Icono SVG en línea (trazos estilo Lucide). */
function swim_icon(string $name, string $class = 'swim-ico'): string
{
    static $paths = [
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user-plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5M12 3v12"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'minus' => '<path d="M5 12h14"/>',
        'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4M12 17h.01"/>',
        'zap' => '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
        'trash' => '<path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
        'moon' => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'database' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/><path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/>',
        'filter' => '<path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3z"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'message' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 5L2 7"/>',
        'qr' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
        'printer' => '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'file' => '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>',
        'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'layers' => '<path d="m12 2 10 5-10 5L2 7l10-5z"/><path d="m2 17 10 5 10-5M2 12l10 5 10-5"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'refresh' => '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/>',
        'arrow-right' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'home' => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
        'clipboard' => '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
        'hand' => '<path d="M11 14h2a2 2 0 1 0 0-4h-3c-.6 0-1.1.2-1.4.6L3 16"/><path d="m7 20 1.6-1.4c.3-.4.8-.6 1.4-.6h4c1.1 0 2.1-.4 2.8-1.2l4.6-4.4a2 2 0 0 0-2.75-2.91l-4.2 3.9"/><path d="m2 15 6 6"/>',
        'diagram' => '<rect x="3" y="3" width="6" height="6" rx="1"/><rect x="15" y="3" width="6" height="6" rx="1"/><rect x="9" y="15" width="6" height="6" rx="1"/><path d="M6 9v2a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V9M12 13v2"/>',
        'waves' => '<path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/>',
        'star' => '<path d="m12 2 3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'eye' => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'grip' => '<circle cx="9" cy="5" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="9" cy="19" r="1"/><circle cx="15" cy="5" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="15" cy="19" r="1"/>',
        'sparkles' => '<path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/>',
        'graduation' => '<path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-3"/>',
        'euro' => '<path d="M4 10h12M4 14h9M19 6a7.7 7.7 0 0 0-5.2-2A7.9 7.9 0 0 0 6 12c0 4.4 3.5 8 7.8 8 2 0 3.8-.8 5.2-2"/>',
    ];
    $body = $paths[$name] ?? $paths['star'];
    return '<svg class="' . s($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

/** Insignia de categoría (punto + texto con su color). */
function swim_category_chip(array $categories, ?string $code, string $extraClass = ''): string
{
    $code = (string) $code;
    $cat = $categories[$code] ?? ['label' => $code !== '' ? $code : 'Sin categoría', 'color_text' => '#475569', 'color_dot' => '#94a3b8'];
    return '<span class="swim-cat ' . s($extraClass) . '" style="--c:' . s($cat['color_dot']) . ';--ct:' . s($cat['color_text']) . '"><i></i>' . s($cat['label']) . '</span>';
}

/** Bloque de aviso/flash compatible con el core (data-action-feedback). */
function swim_flash(?array $flash): string
{
    if (!$flash) {
        return '';
    }
    $ok = (bool) ($flash['ok'] ?? false);
    $msg = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? ($ok ? 'Guardado.' : 'Error')));
    return '<div data-action-feedback="1" data-feedback-type="' . ($ok ? 'success' : 'error') . '" data-feedback-message="' . s($msg) . '" role="' . ($ok ? 'status' : 'alert') . '" class="swim-flash ' . ($ok ? 'swim-flash--ok' : 'swim-flash--err') . '">' . s($msg) . '</div>';
}

/** URL de una vista del módulo. */
function swim_view_url(string $view, array $params = []): string
{
    $params = array_filter($params, static fn($v) => $v !== null && $v !== '');
    return 'router.php?view=' . rawurlencode($view) . ($params ? '&' . http_build_query($params) : '');
}

/** Atributos de un enlace interno HTMX-safe. */
function swim_nav_attrs(string $url): string
{
    return 'href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"';
}

/** Aviso cuando falta aplicar la migración (entre publicar y pulsar «Actualizar» en Gestión de módulos). */
function swim_schema_notice(): string
{
    return '<div class="swim-root" data-module-root="escuela_natacion">' . swim_ui_assets()
        . '<div class="swim-card" style="max-width:720px;margin:24px auto;text-align:center">'
        . '<p class="swim-eyebrow">Escuela Natación 2.0.0</p><h2 class="swim-title" style="margin-top:6px">Falta actualizar el módulo</h2>'
        . '<p class="swim-subtitle" style="font-size:14px;margin-top:10px">Las pantallas del Programa Creador necesitan sus tablas nuevas. Un administrador debe ir a <strong>Configuración › Módulos › Escuela Natación</strong> y pulsar <strong>Actualizar</strong> para aplicar la migración. No se pierde ningún dato.</p>'
        . '</div></div>';
}

/**
 * Estilos + JS compartido. Emitir UNA vez por vista, dentro de la raíz del módulo.
 */
function swim_ui_assets(): string
{
    ob_start();
    ?>
<style data-swim-kit="<?php echo SWIM_UI_VERSION; ?>">
[data-module-root="escuela_natacion"] .hidden{display:none!important}
/* Colores: SOLO tokens del tema del CRM (Tema Studio). --sw-n-NNN neutros, --sw-a-NNN acento (tertiary),
   --sw-g-NNN, --sw-y-NNN y --sw-r-NNN estados éxito, aviso y peligro. No añadir colores fijos. */
.swim-root,.swim-modal,.swim-drawer,[data-module-root="escuela_natacion"]{--sw-ink:var(--color-primary,#17191c);--sw-mut:var(--color-secondary,#636870);--sw-acc:var(--color-tertiary,#2f63d9);--sw-bg:var(--color-neutral,#f2f3f5);--sw-card:var(--color-surface,#fff);--sw-on:var(--color-on_primary,#fff);--sw-ok:var(--ds-semantic-status-success,#067647);--sw-warn:var(--ds-semantic-status-warning,#b54708);--sw-bad:var(--ds-semantic-status-danger,#b42318);--sw-n-50:var(--sw-bg);--sw-n-100:color-mix(in srgb,var(--sw-mut) 8%,var(--sw-card));--sw-n-200:color-mix(in srgb,var(--sw-mut) 15%,var(--sw-card));--sw-n-300:color-mix(in srgb,var(--sw-mut) 26%,var(--sw-card));--sw-n-400:color-mix(in srgb,var(--sw-mut) 60%,var(--sw-card));--sw-n-500:var(--sw-mut);--sw-n-600:color-mix(in srgb,var(--sw-mut) 65%,var(--sw-ink));--sw-n-700:color-mix(in srgb,var(--sw-mut) 40%,var(--sw-ink));--sw-n-800:color-mix(in srgb,var(--sw-mut) 18%,var(--sw-ink));--sw-n-900:var(--sw-ink);--sw-n-950:var(--sw-ink);--sw-a-50:color-mix(in srgb,var(--sw-acc) 7%,var(--sw-card));--sw-a-100:color-mix(in srgb,var(--sw-acc) 14%,var(--sw-card));--sw-a-200:color-mix(in srgb,var(--sw-acc) 26%,var(--sw-card));--sw-a-300:color-mix(in srgb,var(--sw-acc) 45%,var(--sw-card));--sw-a-400:color-mix(in srgb,var(--sw-acc) 72%,var(--sw-card));--sw-a-500:var(--sw-acc);--sw-a-600:var(--sw-acc);--sw-a-700:color-mix(in srgb,var(--sw-acc) 82%,var(--sw-ink));--sw-a-800:color-mix(in srgb,var(--sw-acc) 68%,var(--sw-ink));--sw-a-900:color-mix(in srgb,var(--sw-acc) 55%,var(--sw-ink));--sw-a-950:color-mix(in srgb,var(--sw-acc) 42%,var(--sw-ink));--sw-g-50:color-mix(in srgb,var(--sw-ok) 7%,var(--sw-card));--sw-g-100:color-mix(in srgb,var(--sw-ok) 14%,var(--sw-card));--sw-g-200:color-mix(in srgb,var(--sw-ok) 26%,var(--sw-card));--sw-g-300:color-mix(in srgb,var(--sw-ok) 45%,var(--sw-card));--sw-g-400:color-mix(in srgb,var(--sw-ok) 72%,var(--sw-card));--sw-g-500:var(--sw-ok);--sw-g-600:var(--sw-ok);--sw-g-700:color-mix(in srgb,var(--sw-ok) 82%,var(--sw-ink));--sw-g-800:color-mix(in srgb,var(--sw-ok) 68%,var(--sw-ink));--sw-g-900:color-mix(in srgb,var(--sw-ok) 55%,var(--sw-ink));--sw-g-950:color-mix(in srgb,var(--sw-ok) 42%,var(--sw-ink));--sw-y-50:color-mix(in srgb,var(--sw-warn) 7%,var(--sw-card));--sw-y-100:color-mix(in srgb,var(--sw-warn) 14%,var(--sw-card));--sw-y-200:color-mix(in srgb,var(--sw-warn) 26%,var(--sw-card));--sw-y-300:color-mix(in srgb,var(--sw-warn) 45%,var(--sw-card));--sw-y-400:color-mix(in srgb,var(--sw-warn) 72%,var(--sw-card));--sw-y-500:var(--sw-warn);--sw-y-600:var(--sw-warn);--sw-y-700:color-mix(in srgb,var(--sw-warn) 82%,var(--sw-ink));--sw-y-800:color-mix(in srgb,var(--sw-warn) 68%,var(--sw-ink));--sw-y-900:color-mix(in srgb,var(--sw-warn) 55%,var(--sw-ink));--sw-y-950:color-mix(in srgb,var(--sw-warn) 42%,var(--sw-ink));--sw-r-50:color-mix(in srgb,var(--sw-bad) 7%,var(--sw-card));--sw-r-100:color-mix(in srgb,var(--sw-bad) 14%,var(--sw-card));--sw-r-200:color-mix(in srgb,var(--sw-bad) 26%,var(--sw-card));--sw-r-300:color-mix(in srgb,var(--sw-bad) 45%,var(--sw-card));--sw-r-400:color-mix(in srgb,var(--sw-bad) 72%,var(--sw-card));--sw-r-500:var(--sw-bad);--sw-r-600:var(--sw-bad);--sw-r-700:color-mix(in srgb,var(--sw-bad) 82%,var(--sw-ink));--sw-r-800:color-mix(in srgb,var(--sw-bad) 68%,var(--sw-ink));--sw-r-900:color-mix(in srgb,var(--sw-bad) 55%,var(--sw-ink));--sw-r-950:color-mix(in srgb,var(--sw-bad) 42%,var(--sw-ink))}
.swim-root{--s50:var(--sw-n-50);--s100:var(--sw-n-100);--s200:var(--sw-n-200);--s300:var(--sw-n-300);--s400:var(--sw-n-400);--s500:var(--sw-n-500);--s600:var(--sw-n-600);--s700:var(--sw-n-700);--s800:var(--sw-n-800);--s900:var(--sw-n-900);--s950:var(--sw-n-950);--b950:var(--sw-a-950);--b900:var(--sw-a-900);--b700:var(--sw-a-700);--b600:var(--sw-a-600);--b500:var(--sw-a-500);--b100:var(--sw-a-100);--b50:var(--sw-a-50);--i700:var(--sw-a-800);--i600:var(--sw-a-700);--i500:var(--sw-a-600);--i100:var(--sw-a-100);--i50:var(--sw-a-50);--e700:var(--sw-g-700);--e600:var(--sw-g-600);--e500:var(--sw-g-500);--e100:var(--sw-g-100);--e50:var(--sw-g-50);--a700:var(--sw-y-600);--a600:var(--sw-y-500);--a500:var(--sw-y-400);--a400:var(--sw-y-300);--a100:var(--sw-y-50);--a50:var(--sw-y-50);--r700:var(--sw-r-700);--r600:var(--sw-r-600);--r500:var(--sw-r-500);--r100:var(--sw-r-100);--r50:var(--sw-r-50);--red600:var(--sw-r-600);--c500:var(--sw-a-400);color:var(--s800);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--s50);border-radius:16px;padding:16px;min-height:60vh;position:relative}
.swim-root *{box-sizing:border-box}
.swim-root .swim-mono{font-family:"Geist Mono",ui-monospace,SFMono-Regular,Menlo,monospace;font-variant-numeric:tabular-nums}
.swim-root .swim-ico{width:16px;height:16px;flex:none;display:inline-block;vertical-align:middle}
.swim-root .swim-ico--lg{width:20px;height:20px}.swim-root .swim-ico--xl{width:24px;height:24px}.swim-root .swim-ico--sm{width:13px;height:13px}
.swim-root .swim-row{display:flex;align-items:center;gap:8px}.swim-root .swim-wrap{flex-wrap:wrap}.swim-root .swim-between{justify-content:space-between}.swim-root .swim-grow{flex:1 1 auto;min-width:0}
.swim-root .swim-stack>*+*{margin-top:12px}.swim-root .swim-stack-lg>*+*{margin-top:20px}
.swim-root .swim-grid{display:grid;gap:16px}.swim-root .swim-grid-2{grid-template-columns:repeat(auto-fit,minmax(280px,1fr))}.swim-root .swim-grid-3{grid-template-columns:repeat(auto-fit,minmax(240px,1fr))}.swim-root .swim-grid-4{grid-template-columns:repeat(auto-fit,minmax(200px,1fr))}
.swim-root .swim-muted{color:var(--s500)}.swim-root .swim-small{font-size:12px}.swim-root .swim-xs{font-size:11px}.swim-root .swim-bold{font-weight:700}.swim-root .swim-black{font-weight:900}
.swim-root .swim-eyebrow{font-size:10px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--s500)}
.swim-root .swim-title{font-size:20px;font-weight:800;color:var(--s900);margin:0;line-height:1.2}
.swim-root .swim-subtitle{font-size:12px;color:var(--s500);margin:2px 0 0}
.swim-root .swim-card{background:var(--sw-card);border:1px solid var(--s200);border-radius:16px;box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 5%,transparent);padding:20px}
.swim-root .swim-card--tight{padding:14px}.swim-root .swim-card--flush{padding:0;overflow:hidden}
.swim-root .swim-card__head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;border-bottom:1px solid var(--s100)}
.swim-root .swim-card__title{font-size:15px;font-weight:800;color:var(--s900);margin:0;display:flex;align-items:center;gap:8px}
/* Cabecera tipo Vercel (logo + stats + acciones) */
.swim-root .swim-topbar{display:flex;align-items:center;gap:18px;flex-wrap:wrap;background:var(--sw-card);border:1px solid var(--s200);border-radius:16px;padding:14px 18px;box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 5%,transparent)}
.swim-root .swim-brand{display:flex;align-items:center;gap:12px;min-width:210px}
.swim-root .swim-brand__logo{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;color:var(--sw-on);background:linear-gradient(135deg,var(--sw-a-500),var(--sw-a-600));box-shadow:0 4px 12px color-mix(in srgb,var(--sw-a-600) 30%,transparent)}
.swim-root .swim-brand__name{font-size:17px;font-weight:900;color:var(--s900);line-height:1.1}
.swim-root .swim-brand__sub{font-size:11px;color:var(--s500)}
.swim-root .swim-stat{text-align:center;min-width:72px}
.swim-root .swim-stat__v{font-size:22px;font-weight:900;color:var(--s900);line-height:1;font-variant-numeric:tabular-nums}
.swim-root .swim-stat__l{font-size:10px;color:var(--s500);line-height:1.25;margin-top:3px}
/* Botones */
.swim-root .swim-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:38px;padding:0 14px;border-radius:12px;font-size:13px;font-weight:700;border:1px solid transparent;cursor:pointer;background:var(--s900);color:var(--sw-on);white-space:nowrap;transition:filter .15s,background .15s,transform .05s;text-decoration:none;line-height:1}
.swim-root .swim-btn:hover{filter:brightness(1.08)}.swim-root .swim-btn:active{transform:translateY(1px)}.swim-root .swim-btn[disabled]{opacity:.5;cursor:not-allowed}
.swim-root .swim-btn--sm{height:30px;padding:0 10px;border-radius:10px;font-size:12px}
.swim-root .swim-btn--xs{height:24px;padding:0 8px;border-radius:8px;font-size:11px}
.swim-root .swim-btn--icon{width:30px;padding:0}
.swim-root .swim-btn--emerald{background:var(--e600)}.swim-root .swim-btn--blue{background:var(--b600)}.swim-root .swim-btn--indigo{background:var(--i600)}.swim-root .swim-btn--red{background:var(--red600)}.swim-root .swim-btn--amber{background:var(--a500);color:var(--sw-on)}.swim-root .swim-btn--rose{background:var(--r600)}.swim-root .swim-btn--cyan{background:var(--sw-a-600)}
.swim-root .swim-btn--ghost{background:var(--sw-card);color:var(--s700);border-color:var(--s200)}.swim-root .swim-btn--ghost:hover{background:var(--s50);filter:none}
.swim-root .swim-btn--soft{background:var(--s100);color:var(--s700)}
.swim-root .swim-btn--link{background:transparent;color:var(--b600);padding:0;height:auto}
/* Pestañas de día (pastilla) */
.swim-root .swim-daytabs{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
.swim-root .swim-daytab{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:12px;font-size:15px;font-weight:800;color:var(--s600);background:transparent;border:0;cursor:pointer;text-decoration:none}
.swim-root .swim-daytab:hover{background:var(--s100)}
.swim-root .swim-daytab.is-active{background:var(--s900);color:var(--sw-on)}
.swim-root .swim-daytab__n{font-size:11px;font-weight:800;padding:1px 7px;border-radius:999px;background:var(--s100);color:var(--s600)}
.swim-root .swim-daytab.is-active .swim-daytab__n{background:color-mix(in srgb,var(--sw-card) 20%,transparent);color:var(--sw-on)}
/* Segmentado */
.swim-root .swim-seg{display:inline-flex;background:var(--s100);border-radius:12px;padding:4px;gap:4px}
.swim-root .swim-seg__b{border:0;background:transparent;padding:7px 14px;border-radius:9px;font-size:12px;font-weight:700;color:var(--s600);cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-decoration:none}
.swim-root .swim-seg__b.is-active{background:var(--sw-card);color:var(--s900);box-shadow:0 1px 3px color-mix(in srgb,var(--sw-n-900) 12%,transparent)}
/* Insignias */
.swim-root .swim-badge{display:inline-flex;align-items:center;gap:5px;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:var(--s100);color:var(--s600);white-space:nowrap}
.swim-root .swim-badge--emerald{background:var(--e100);color:var(--e700)}.swim-root .swim-badge--amber{background:var(--a100);color:var(--a700)}.swim-root .swim-badge--rose{background:var(--r100);color:var(--r700)}.swim-root .swim-badge--indigo{background:var(--i100);color:var(--i700)}.swim-root .swim-badge--blue{background:var(--b100);color:var(--b700)}.swim-root .swim-badge--dark{background:var(--s900);color:var(--sw-on)}
.swim-root .swim-dot{width:8px;height:8px;border-radius:999px;background:var(--e500);display:inline-block}
.swim-root .swim-dot--pulse{animation:swimPulse 1.6s infinite}
@keyframes swimPulse{0%{box-shadow:0 0 0 0 color-mix(in srgb,var(--sw-g-500) 60%,transparent)}70%{box-shadow:0 0 0 7px color-mix(in srgb,var(--sw-g-500) 0%,transparent)}100%{box-shadow:0 0 0 0 color-mix(in srgb,var(--sw-g-500) 0%,transparent)}}
/* Categoría */
.swim-root .swim-cat{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;color:var(--ct,var(--sw-n-700));background:color-mix(in srgb,var(--c,var(--sw-n-500)) 12%,var(--sw-card));border:1px solid color-mix(in srgb,var(--c,var(--sw-n-500)) 30%,var(--sw-card));padding:1px 8px;border-radius:999px;white-space:nowrap}
.swim-root .swim-cat i{width:7px;height:7px;border-radius:99px;background:var(--c,var(--sw-n-500));display:inline-block}
/* Avatar */
.swim-root .swim-avatar{width:36px;height:36px;border-radius:999px;display:inline-grid;place-items:center;font-size:12px;font-weight:800;color:var(--sw-on);background:var(--av,var(--sw-a-600));flex:none}
.swim-root .swim-avatar--sm{width:28px;height:28px;font-size:11px}
.swim-root .swim-avatar--soft{background:var(--i100);color:var(--i700)}
/* Tabla */
.swim-root .swim-table{width:100%;border-collapse:separate;border-spacing:0;font-size:13px}
.swim-root .swim-table th{font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:var(--s500);font-weight:800;text-align:left;padding:10px 14px;background:var(--s50);border-bottom:1px solid var(--s200)}
.swim-root .swim-table td{padding:12px 14px;border-bottom:1px solid var(--s100);vertical-align:middle}
.swim-root .swim-table tr:hover td{background:var(--s50)}
/* Barra de progreso */
.swim-root .swim-progress{height:12px;background:var(--s100);border-radius:999px;overflow:hidden;display:flex}
.swim-root .swim-progress>span{display:block;height:100%}
/* Flash */
.swim-root .swim-flash{border-radius:12px;padding:10px 14px;font-size:13px;font-weight:600;margin-bottom:12px}
.swim-root .swim-flash--ok{background:var(--e50);color:var(--e700);border:1px solid var(--e100)}.swim-root .swim-flash--err{background:var(--r50);color:var(--r700);border:1px solid var(--r100)}
/* Vacío */
.swim-root .swim-empty{border:2px dashed var(--s200);border-radius:16px;padding:28px;text-align:center;color:var(--s500);font-size:13px}
/* Modal */
.swim-root .swim-modal{position:fixed;inset:0;z-index:80;display:flex;align-items:center;justify-content:center;padding:16px;background:color-mix(in srgb,var(--sw-n-900) 60%,transparent);backdrop-filter:blur(4px)}
.swim-root .swim-modal[role="alertdialog"]{z-index:120}
.swim-root .swim-modal__box{background:var(--sw-card);color:var(--s800);border-radius:18px;box-shadow:0 25px 50px -12px rgba(0,0,0,.35);width:100%;max-width:460px;max-height:92vh;display:flex;flex-direction:column;animation:swimSlideIn .25s cubic-bezier(.16,1,.3,1)}
.swim-root .swim-modal__box--lg{max-width:720px}.swim-root .swim-modal__box--xl{max-width:1180px}
.swim-root .swim-modal__head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px 22px;border-bottom:1px solid var(--s100)}
.swim-root .swim-modal__title{font-size:16px;font-weight:800;margin:0;color:var(--s900)}
.swim-root .swim-modal__body{padding:18px 22px;overflow:auto}
.swim-root .swim-modal__foot{display:flex;justify-content:flex-end;gap:8px;padding:14px 22px;border-top:1px solid var(--s100);background:var(--s50);border-radius:0 0 18px 18px}
.swim-root .swim-x{border:0;background:transparent;color:var(--s400);cursor:pointer;border-radius:8px;padding:4px;display:inline-flex}.swim-root .swim-x:hover{background:var(--s100);color:var(--s700)}
@keyframes swimSlideIn{from{transform:translateY(1.5rem);opacity:0}to{transform:translateY(0);opacity:1}}
@keyframes swimSlideLeft{from{transform:translateX(100%)}to{transform:translateX(0)}}
@keyframes swimFadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
.swim-root .swim-fade{animation:swimFadeIn .25s ease-out both}
/* Drawer lateral (ficha) */
.swim-root .swim-drawer{position:fixed;inset:0;z-index:85;display:flex;justify-content:flex-end;background:color-mix(in srgb,var(--sw-n-900) 45%,transparent);backdrop-filter:blur(2px)}
.swim-root .swim-drawer__panel{width:100%;max-width:440px;height:100%;background:var(--sw-card);color:var(--s800);overflow:auto;box-shadow:-20px 0 40px rgba(0,0,0,.2);animation:swimSlideLeft .35s cubic-bezier(.16,1,.3,1)}
.swim-root .swim-drawer__head{padding:20px 22px;border-bottom:1px solid var(--s100);display:flex;gap:12px;align-items:flex-start;justify-content:space-between}
.swim-root .swim-drawer__sec{padding:16px 22px;border-bottom:1px solid var(--s100)}
.swim-root .swim-drawer__sec h4{margin:0 0 10px;font-size:10px;letter-spacing:.14em;text-transform:uppercase;color:var(--s500);font-weight:800}
/* Toast */
.swim-toasts{position:fixed;right:20px;bottom:20px;z-index:95;display:flex;flex-direction:column;gap:8px;pointer-events:none}
.swim-toast{pointer-events:auto;display:flex;align-items:center;gap:10px;background:var(--sw-n-900);color:var(--sw-on);border-radius:14px;padding:12px 16px;font-size:13px;font-weight:600;box-shadow:0 15px 30px rgba(0,0,0,.25);animation:swimSlideIn .25s cubic-bezier(.16,1,.3,1);max-width:380px;font-family:Inter,ui-sans-serif,system-ui,sans-serif}
.swim-toast--ok{background:var(--sw-g-600)}.swim-toast--err{background:var(--sw-r-600)}
/* Formularios (respaldo fuera del core) */
.swim-root .swim-field{height:38px;border:1px solid var(--s200);border-radius:10px;padding:0 10px;font-size:13px;background:var(--sw-card);color:var(--s800)}
.swim-root .swim-field--block{width:100%}.swim-root .swim-field--sm{height:32px;font-size:12px}
.swim-root textarea.swim-field{height:auto;padding:8px 10px;min-height:80px}
.swim-root .swim-label{display:block;font-size:12px;font-weight:700;color:var(--s600);margin-bottom:4px}
.swim-root .swim-form{display:grid;gap:12px}.swim-root .swim-form-2{grid-template-columns:1fr 1fr}
.swim-root .swim-check{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:var(--s700);cursor:pointer}
/* Chips de selección (categorías/colores) */
.swim-root .swim-pick{display:flex;flex-wrap:wrap;gap:6px}
.swim-root .swim-pick label{cursor:pointer}.swim-root .swim-pick input{position:absolute;opacity:0;pointer-events:none}
.swim-root .swim-pick input:checked+.swim-cat{background:var(--c);color:var(--sw-on);border-color:var(--c)}
.swim-root .swim-pick input:checked+.swim-cat i{background:var(--sw-card)}
.swim-root .swim-swatch{width:26px;height:26px;border-radius:999px;background:var(--c);display:inline-block;border:3px solid var(--sw-card);box-shadow:0 0 0 1px var(--s200)}
.swim-root .swim-pick input:checked+.swim-swatch{box-shadow:0 0 0 2px var(--s900)}
/* Scroll horizontal de columnas */
.swim-root .swim-hscroll{overflow-x:auto;padding-bottom:8px}
.swim-root .swim-hscroll::-webkit-scrollbar{height:8px;width:8px}.swim-root .swim-hscroll::-webkit-scrollbar-thumb{background:var(--s300);border-radius:8px}
/* Menú desplegable */
.swim-root .swim-menu{position:relative;display:inline-block}
.swim-root .swim-menu__list{position:absolute;right:0;top:calc(100% + 6px);min-width:210px;background:var(--sw-card);border:1px solid var(--s200);border-radius:12px;box-shadow:0 15px 30px color-mix(in srgb,var(--sw-n-900) 15%,transparent);padding:6px;z-index:60}
.swim-root .swim-menu__item{display:flex;width:100%;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;border:0;background:transparent;color:var(--s700);font-size:13px;font-weight:600;cursor:pointer;text-align:left;text-decoration:none}
.swim-root .swim-menu__item:hover{background:var(--s100)}
/* ── Tema oscuro (Cribado · prototipo Gemini) ── */
.swim-root.swim-dark{background:var(--s900);color:var(--sw-n-900)}
.swim-root.swim-dark .swim-card{background:var(--s800);border-color:var(--s700);color:var(--sw-n-800)}
.swim-root.swim-dark .swim-muted{color:var(--s400)}
.swim-root.swim-dark .swim-btn--ghost{background:var(--s800);color:var(--sw-n-800);border-color:var(--s700)}.swim-root.swim-dark .swim-btn--ghost:hover{background:var(--s700)}
.swim-root.swim-dark .swim-menu__list{background:var(--s800);border-color:var(--s700)}.swim-root.swim-dark .swim-menu__item{color:var(--sw-n-800)}.swim-root.swim-dark .swim-menu__item:hover{background:var(--s700)}
.swim-root.swim-dark .swim-hscroll::-webkit-scrollbar-thumb{background:var(--s600)}
.swim-root.swim-dark .swim-cat{background:color-mix(in srgb,var(--c) 18%,var(--sw-n-100));border-color:color-mix(in srgb,var(--c) 45%,var(--sw-n-100));color:color-mix(in srgb,var(--c) 70%,var(--sw-on))}
.swim-root.swim-dark .swim-seg{background:var(--s900)}.swim-root.swim-dark .swim-seg__b{color:var(--s400)}.swim-root.swim-dark .swim-seg__b.is-active{background:var(--b500);color:var(--sw-on)}
@media print{.swim-noprint{display:none!important}.swim-root{background:var(--sw-card)!important;padding:0}}
@media (max-width:720px){.swim-root{padding:10px;border-radius:0}.swim-root .swim-form-2{grid-template-columns:1fr}}
</style>
<script data-fragment-script="swim-ui-kit">
(function () {
  var V = <?php echo json_encode(SWIM_UI_VERSION); ?>;
  if (window.SwimUI && window.SwimUI.version === V) { return; }
  if (window.__swimTeardown) { window.__swimTeardown.forEach(function (off) { try { off(); } catch (e) {} }); }
  window.__swimTeardown = [];
  function on(t, type, fn, cap) { t.addEventListener(type, fn, cap); window.__swimTeardown.push(function () { t.removeEventListener(type, fn, cap); }); }
  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  function toastHost() { var h = document.querySelector('.swim-toasts'); if (!h) { h = document.createElement('div'); h.className = 'swim-toasts'; document.body.appendChild(h); } return h; }
  function toast(msg, type) {
    var t = document.createElement('div');
    t.className = 'swim-toast' + (type === 'error' ? ' swim-toast--err' : (type === 'success' ? ' swim-toast--ok' : ''));
    t.setAttribute('role', type === 'error' ? 'alert' : 'status');
    t.textContent = msg; toastHost().appendChild(t);
    setTimeout(function () { t.style.transition = 'opacity .3s'; t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 320); }, type === 'error' ? 5000 : 3500);
  }
  function actionUrl(view, action, params) {
    var q = 'router.php?view=' + encodeURIComponent(view) + '&action=' + encodeURIComponent(action) + '&ajax=1';
    if (params) { Object.keys(params).forEach(function (k) { if (params[k] !== undefined && params[k] !== null && params[k] !== '') q += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }); }
    return q;
  }
  // POST a una acción del módulo; devuelve la carga JSON {ok, message|error, ...}.
  function post(view, action, data, params) {
    var body;
    if (data instanceof FormData) { body = data; }
    else { body = new FormData(); Object.keys(data || {}).forEach(function (k) { var v = data[k]; if (Array.isArray(v)) { v.forEach(function (x) { body.append(k + '[]', x); }); } else if (v !== undefined && v !== null) { body.append(k, typeof v === 'object' ? JSON.stringify(v) : v); } }); }
    return fetch(actionUrl(view, action, params), { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.text().then(function (txt) { var j = null; try { j = JSON.parse(txt); } catch (e) {} if (!j) { j = { ok: r.ok, message: r.ok ? 'Hecho.' : ('Error ' + r.status) }; } if (!r.ok && j.ok !== false) { j.ok = false; } return j; }); })
      .catch(function () { return { ok: false, error: 'No se pudo contactar con el servidor.' }; });
  }
  function currentUrl() { var root = document.querySelector('[data-module-root="escuela_natacion"][data-swim-url]'); return root ? root.getAttribute('data-swim-url') : null; }
  function go(url, push) {
    if (window.htmx && document.getElementById('main-content')) {
      window.htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
      if (push !== false) { try { history.pushState({}, '', url.replace(/[?&]_swim=\d+/, '')); } catch (e) {} }
    } else { window.location.href = url; }
  }
  function reload() { var u = currentUrl() || window.location.href; go(u + (u.indexOf('?') >= 0 ? '&' : '?') + '_swim=' + Date.now(), false); }
  // Modales: <div data-swim-modal="id" class="swim-modal hidden">…</div>
  var lastFocus = null;
  function openModal(id) {
    var m = document.querySelector('[data-swim-modal="' + id + '"]'); if (!m) return null;
    lastFocus = document.activeElement; m.classList.remove('hidden'); m.setAttribute('aria-hidden', 'false');
    var f = m.querySelector('[autofocus], input:not([type=hidden]), select, textarea, button'); if (f) { setTimeout(function () { try { f.focus(); } catch (e) {} }, 30); }
    return m;
  }
  function closeModal(el) {
    var m = typeof el === 'string' ? document.querySelector('[data-swim-modal="' + el + '"]') : (el && el.closest ? el.closest('[data-swim-modal]') : null);
    if (!m) return; m.classList.add('hidden'); m.setAttribute('aria-hidden', 'true');
    if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) {} }
  }
  function confirmBox(msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var root = document.querySelector('[data-module-root="escuela_natacion"]') || document.body;
      var wrap = document.createElement('div');
      wrap.className = 'swim-modal'; wrap.setAttribute('role', 'alertdialog'); wrap.setAttribute('aria-modal', 'true');
      wrap.innerHTML = '<div class="swim-modal__box"><div class="swim-modal__head"><h3 class="swim-modal__title">' + esc(opts.title || '¿Confirmar?') + '</h3></div><div class="swim-modal__body"><p style="margin:0;font-size:14px;color:var(--sw-n-600)">' + esc(msg) + '</p></div><div class="swim-modal__foot"><button type="button" class="swim-btn swim-btn--ghost" data-c="0">' + esc(opts.cancel || 'Cancelar') + '</button><button type="button" class="swim-btn ' + (opts.tone === 'danger' ? 'swim-btn--red' : 'swim-btn--blue') + '" data-c="1">' + esc(opts.accept || 'Confirmar') + '</button></div></div>';
      root.appendChild(wrap);
      var prev = document.activeElement; var ok = wrap.querySelector('[data-c="1"]'); setTimeout(function () { ok.focus(); }, 20);
      function done(v) { document.removeEventListener('keydown', key, true); wrap.remove(); if (prev && prev.focus) { try { prev.focus(); } catch (e) {} } resolve(v); }
      function key(e) { if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); done(false); return; } if (e.key === 'Tab') { var b = wrap.querySelectorAll('button'); if (e.shiftKey && document.activeElement === b[0]) { e.preventDefault(); b[b.length - 1].focus(); } else if (!e.shiftKey && document.activeElement === b[b.length - 1]) { e.preventDefault(); b[0].focus(); } } }
      document.addEventListener('keydown', key, true);
      wrap.addEventListener('click', function (e) { if (e.target === wrap) done(false); var c = e.target.closest('[data-c]'); if (c) done(c.getAttribute('data-c') === '1'); });
    });
  }
  // Resultado estándar de una acción: toast + recarga opcional.
  function handle(res, opts) {
    opts = opts || {};
    if (res && res.ok) { toast(res.message || opts.success || 'Guardado.', 'success'); if (opts.reload !== false) reload(); }
    else { toast((res && (res.error || res.message)) || 'No se pudo completar la acción.', 'error'); }
    return res;
  }
  // Delegación global
  on(document, 'click', function (e) {
    var o = e.target.closest('[data-swim-open]'); if (o && o.closest('[data-module-root="escuela_natacion"]')) { e.preventDefault(); openModal(o.getAttribute('data-swim-open')); return; }
    var c = e.target.closest('[data-swim-close]'); if (c && c.closest('[data-module-root="escuela_natacion"]')) { e.preventDefault(); closeModal(c); return; }
    var m = e.target.classList && (e.target.classList.contains('swim-modal') || e.target.classList.contains('swim-drawer')) && e.target.hasAttribute('data-swim-modal') ? e.target : null; if (m) { closeModal(m); return; }
    var g = e.target.closest('a[data-swim-go]'); if (g) { e.preventDefault(); go(g.getAttribute('href')); return; }
    if (e.target.closest('.swim-menu__list') && !e.target.closest('.swim-menu__item')) { return; } // clic dentro del menú (p. ej. selector Día/Semana): no cerrar
    var mt = e.target.closest('[data-swim-menu-toggle]');
    document.querySelectorAll('[data-module-root="escuela_natacion"] .swim-menu__list').forEach(function (l) { if (!mt || l.parentElement !== mt.closest('.swim-menu')) l.classList.add('hidden'); });
    if (mt) { e.preventDefault(); var list = mt.closest('.swim-menu').querySelector('.swim-menu__list'); if (list) list.classList.toggle('hidden'); }
  }, true);
  on(document, 'keydown', function (e) {
    if (e.key !== 'Escape' || e.defaultPrevented) return;
    if (document.querySelector('[data-module-root="escuela_natacion"] .swim-modal[role="alertdialog"]:not(.hidden):not([data-swim-modal])')) return;
    var open = Array.prototype.slice.call(document.querySelectorAll('[data-module-root="escuela_natacion"] [data-swim-modal]:not(.hidden)'));
    if (open.length) { closeModal(open[open.length - 1]); }
  });
  // Atrás/Adelante tras SwimUI.go: htmx no guardó estado para esas entradas, así que se re-sirve la vista.
  on(window, 'popstate', function (e) {
    if (e.state && e.state.htmx) return;
    if (!document.querySelector('[data-module-root="escuela_natacion"]')) return;
    if (!/[?&]view=natacion_/.test(window.location.search)) return;
    go(window.location.pathname.replace(/^.*\//, '') + window.location.search, false);
  });
  window.SwimUI = { version: V, esc: esc, toast: toast, post: post, actionUrl: actionUrl, go: go, reload: reload, openModal: openModal, closeModal: closeModal, confirm: confirmBox, handle: handle,
    debounce: function (fn, ms) { var t; return function () { var a = arguments, s = this; clearTimeout(t); t = setTimeout(function () { fn.apply(s, a); }, ms || 250); }; } };
})();
</script>
<?php
    return (string) ob_get_clean();
}
