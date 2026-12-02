<?php
/**
 * Grupo Huerta · Componentes de UI compartidos.
 * Badges, KPIs clicables, chips de filtros, cabeceras ordenables, paginación,
 * tabs, paneles de integración entre módulos, estados vacíos y el bloque JS
 * global (confirmaciones, toasts, selección múltiple) HTMX-safe.
 * Todos devuelven string HTML — las vistas hacen echo.
 */

require_once __DIR__ . '/helpers.php';

// ── Primitivas de piel del core (helpers.php del core, cargado por router.php) ──
// Fuera del core (harness de preview) no existen: estos shims reproducen la piel
// legacy de la suite para que las vistas rendericen igual. En producción NO se
// ejecutan: gana la primitiva real (modules/STACK_CORE_UI.md, «Primitivas de piel»).
if (!function_exists('ui_button_classes')) {
    function ui_button_classes(string $variant = 'secondary', string $size = 'md', bool $iconOnly = false): string {
        $base = 'inline-flex items-center gap-1.5 rounded-lg border font-semibold transition-colors';
        $sz = $iconOnly ? ($size === 'sm' ? 'p-1.5' : 'p-2') : ($size === 'sm' ? 'px-3 py-1.5 text-[12.5px]' : 'px-3.5 py-2 text-[13px]');
        $v = match ($variant) {
            'primary' => 'bg-slate-900 text-white hover:bg-slate-700 border-slate-900',
            'danger'  => 'bg-red-600 text-white hover:bg-red-500 border-red-600',
            'ghost'   => 'border-transparent text-secondary hover:bg-slate-100 hover:text-primary',
            default   => 'bg-surface text-primary hover:bg-slate-50 border-slate-300',
        };
        return "$base $sz $v";
    }
}
if (!function_exists('ui_field_classes')) {
    function ui_field_classes(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string {
        if ($variant === 'choice') return 'w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-200';
        $base = 'rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400 transition-shadow disabled:bg-slate-50 disabled:text-slate-400';
        $sz = $size === 'sm' ? 'px-2.5 py-1.5 text-[13px]' : 'px-3 py-2 text-[13px]';
        $variantClasses = $variant === 'textarea' ? ' resize-y field-sizing-content' : '';
        return $base . ' ' . $sz . ($width === 'auto' ? '' : ' w-full') . ($family === 'mono' ? ' font-mono' : ' font-sans') . $variantClasses;
    }
}
if (!function_exists('ui_field_label_classes')) {
    function ui_field_label_classes(string $size = 'md'): string {
        return 'block text-[11.5px] font-semibold text-slate-600 normal-case tracking-normal ' . ($size === 'sm' ? 'mb-0.5' : 'mb-1');
    }
}
if (!function_exists('ui_field_help_classes')) {
    function ui_field_help_classes(string $size = 'md'): string {
        return 'text-[11px] text-slate-400 ' . ($size === 'sm' ? 'mt-0.5' : 'mt-1');
    }
}
if (!function_exists('ui_badge_classes')) {
    function ui_badge_classes(string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string {
        $t = match ($tone) {
            'success' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'info'    => 'bg-blue-50 text-blue-700 border-blue-200',
            'warning' => 'bg-amber-50 text-amber-700 border-amber-300',
            'danger'  => 'bg-red-50 text-red-700 border-red-200',
            'special' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            default   => 'bg-slate-100 text-slate-600 border-slate-200',
        };
        $sz = $size === 'xs' ? 'px-1.5 py-0.5 text-[10px]' : 'px-2 py-0.5 text-[11px]';
        return "inline-flex items-center gap-1 rounded-full border font-semibold whitespace-nowrap $sz $t";
    }
}
if (!function_exists('ui_render_badge')) {
    function ui_render_badge(string $label, string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string {
        return '<span class="' . s(ui_badge_classes($tone, $variant, $size)) . '">' . s($label) . '</span>';
    }
}
if (!function_exists('ui_selectable_classes')) {
    function ui_selectable_classes(string $shape = 'chip'): string { return 'ui-selectable ui-selectable--' . preg_replace('/[^a-z]/', '', $shape); }
}
if (!function_exists('ui_selected_attribute')) {
    function ui_selected_attribute(bool $activo, string $modo = 'selected'): string {
        return match ($modo) {
            'pressed' => 'aria-pressed="' . ($activo ? 'true' : 'false') . '"',
            'current' => $activo ? 'aria-current="page"' : '',
            'data'    => $activo ? 'data-selected="1"' : '',
            default   => 'aria-selected="' . ($activo ? 'true' : 'false') . '"',
        };
    }
}

/** Paleta de tokens → clases Tailwind (badge suave con borde + punto). */
function hue_color_classes(string $token): array {
    $map = [
        'emerald' => ['badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500', 'text' => 'text-emerald-600'],
        'teal'    => ['badge' => 'bg-teal-50 text-teal-700 border-teal-200',          'dot' => 'bg-teal-500',    'text' => 'text-teal-600'],
        'blue'    => ['badge' => 'bg-blue-50 text-blue-700 border-blue-200',          'dot' => 'bg-blue-500',    'text' => 'text-blue-600'],
        'sky'     => ['badge' => 'bg-sky-50 text-sky-700 border-sky-200',             'dot' => 'bg-sky-500',     'text' => 'text-sky-600'],
        'indigo'  => ['badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200',    'dot' => 'bg-indigo-500',  'text' => 'text-indigo-600'],
        'violet'  => ['badge' => 'bg-violet-50 text-violet-700 border-violet-200',    'dot' => 'bg-violet-500',  'text' => 'text-violet-600'],
        'purple'  => ['badge' => 'bg-purple-50 text-purple-700 border-purple-200',    'dot' => 'bg-purple-500',  'text' => 'text-purple-600'],
        'fuchsia' => ['badge' => 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200', 'dot' => 'bg-fuchsia-500', 'text' => 'text-fuchsia-600'],
        'lime'    => ['badge' => 'bg-lime-50 text-lime-700 border-lime-200',          'dot' => 'bg-lime-500',    'text' => 'text-lime-600'],
        'amber'   => ['badge' => 'bg-amber-50 text-amber-700 border-amber-200',       'dot' => 'bg-amber-500',   'text' => 'text-amber-600'],
        'orange'  => ['badge' => 'bg-orange-50 text-orange-700 border-orange-200',    'dot' => 'bg-orange-500',  'text' => 'text-orange-500'],
        'yellow'  => ['badge' => 'bg-yellow-50 text-yellow-700 border-yellow-200',    'dot' => 'bg-yellow-500',  'text' => 'text-yellow-600'],
        'red'     => ['badge' => 'bg-red-50 text-red-700 border-red-200',             'dot' => 'bg-red-500',     'text' => 'text-red-600'],
        'rose'    => ['badge' => 'bg-rose-50 text-rose-700 border-rose-200',          'dot' => 'bg-rose-500',    'text' => 'text-rose-600'],
        'slate'   => ['badge' => 'bg-slate-100 text-slate-600 border-slate-200',      'dot' => 'bg-slate-400',   'text' => 'text-slate-600'],
    ];
    return $map[$token] ?? $map['slate'];
}

/** Badge de estado desde un catálogo hue_*_statuses(): hue_badge(hue_policy_statuses(), 'activa') */
/** Token de color del catálogo → tono semántico de ui_badge_classes(). */
function hue_badge_tone(string $token): string {
    return match (true) {
        in_array($token, ['emerald', 'green', 'teal', 'lime'], true) => 'success',
        in_array($token, ['red', 'rose'], true) => 'danger',
        in_array($token, ['amber', 'orange', 'yellow'], true) => 'warning',
        in_array($token, ['violet', 'purple', 'fuchsia', 'pink'], true) => 'special',
        in_array($token, ['blue', 'sky', 'indigo', 'cyan'], true) => 'info',
        default => 'neutral',
    };
}

function hue_badge(array $catalog, ?string $key): string {
    $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
    // Piel: insignia del core por TONO semántico (el token de color del catálogo se traduce a
    // success/info/warning/danger/special/neutral); el punto hereda el color del tono (bg-current).
    return '<span class="' . s(ui_badge_classes(hue_badge_tone((string) ($m['color'] ?? 'slate')), 'soft', 'sm')) . ' inline-flex items-center gap-1.5 whitespace-nowrap">'
         . '<span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span>' . s($m['label']) . '</span>';
}

/** Chip de tipo de obra con su icono Lucide (regla UI global §3). */
function hue_type_chip(?string $type): string {
    return '<span class="' . s(ui_badge_classes('neutral', 'soft', 'sm')) . ' gap-1.5">'
         . '<i data-lucide="' . s(hue_type_icon($type)) . '" class="w-3.5 h-3.5 text-secondary"></i>'
         . s(hue_type_label($type)) . '</span>';
}

/** Chip cuenta atrás de vencimiento (verde >60d · naranja 30-60 · rojo <30). */
function hue_countdown_chip(?string $endDate): string {
    $d = hue_days_until($endDate);
    if ($d === null) return '<span class="text-secondary text-xs">—</span>';
    if ($d < 0)       { $tone = 'danger';            $txt = 'Vencida hace ' . abs($d) . ' d'; }
    elseif ($d < 7)   { $tone = 'danger';             $txt = $d . ' días'; }
    elseif ($d <= 30) { $tone = 'warning';    $txt = $d . ' días'; }
    elseif ($d <= 60) { $tone = 'warning';    $txt = $d . ' días'; }
    else              { $tone = 'success'; $txt = $d . ' días'; }
    return '<span class="' . s(ui_badge_classes($tone, 'soft', 'sm')) . ' inline-flex items-center gap-1 whitespace-nowrap">'
         . '<i data-lucide="calendar-clock" class="w-3 h-3"></i>' . s($txt) . '</span>';
}

/** Avatar de iniciales. */
function hue_avatar(string $name, string $size = 'w-7 h-7'): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    // Inicial por carácter UTF-8 (Àlex, Núria…), no por byte
    $first = static fn(string $w): string => preg_match('/^./u', $w, $m) ? $m[0] : '';
    $ini = $first($parts[0] ?? '?') . $first($parts[1] ?? '');
    $ini = function_exists('mb_strtoupper') ? mb_strtoupper($ini, 'UTF-8') : strtoupper($ini);
    $hues = ['bg-indigo-500', 'bg-emerald-500', 'bg-orange-500', 'bg-sky-500', 'bg-purple-500', 'bg-rose-500'];
    $bg = $hues[crc32($name) % count($hues)];
    return '<span class="' . $size . ' rounded-full ' . $bg . ' text-white text-[10px] font-bold inline-flex items-center justify-center shrink-0" title="' . s($name) . '">' . s($ini) . '</span>';
}

/**
 * Cabecera de página del módulo: título + subtítulo + botones de acción.
 * $backUrl añade el breadcrumb "← Volver" (regla UI global §11).
 */
function hue_page_header(string $icon, string $title, string $subtitle = '', string $actionsHtml = '', ?string $backUrl = null, string $backLabel = 'Volver'): string {
    // Si la pantalla pertenece a un mosaico y el llamante no pidió otro destino,
    // el breadcrumb vuelve a su mosaico («← Volver a Presupuestos»). Así las 24
    // pantallas agrupadas ganan el enlace sin tocarlas una a una, y las vistas de
    // detalle que ya pasan su propio $backUrl conservan el suyo.
    if ($backUrl === null && function_exists('hue_hub_back')) {
        [$hubUrl, $hubTitle] = hue_hub_back(trim((string) ($_GET['view'] ?? '')));
        if ($hubUrl !== null) {
            $backUrl   = $hubUrl;
            $backLabel = 'Volver a ' . $hubTitle;
        }
    }
    $backHtml = '';
    if ($backUrl !== null) {
        $backHtml = '<a href="' . s($backUrl) . '" hx-get="' . s($backUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="inline-flex items-center gap-1 text-[12px] text-secondary hover:text-tertiary">'
            . '<i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> ' . s($backLabel) . '</a>';
    }
    ob_start();
    $moduleHeroKey = 'default';
    $moduleHeroTitle = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
    $moduleHeroDescription = html_entity_decode(strip_tags($subtitle), ENT_QUOTES, 'UTF-8');
    $moduleHeroActionsHtml = $backHtml . $actionsHtml;
    include __DIR__ . '/../../../views/partials/module_hero.php';
    return (string) ob_get_clean();
}

/** Botón primario / secundario homogéneos. */
function hue_btn(string $href, string $icon, string $label, string $variant = 'primary', bool $htmx = true): string {
    // Piel: primitiva del core (variantes primary|secondary|danger|ghost, escalón sm = 32px).
    $cls = ui_button_classes(in_array($variant, ['primary', 'danger', 'ghost'], true) ? $variant : 'secondary', 'sm');
    $hx = $htmx ? ' hx-get="' . s($href) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"' : '';
    return '<a href="' . s($href) . '"' . $hx . ' class="' . s($cls) . ' inline-flex">
              <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5"></i>' . s($label) . '</a>';
}

/**
 * Fila de KPI cards clicables.
 * $cards: [['label','value','url'?,'sub'?], …]. Legacy color/icon inputs are
 * accepted for caller compatibility but intentionally do not style the metric.
 * $target/$swap: si la url es un partial (p.ej. '#xx-region' + outerHTML).
 */
function hue_kpis(array $cards, string $target = '#main-content', string $swap = 'innerHTML'): string {
    static $renderSequence = 0;
    $renderSequence++;
    $n = count($cards);
    $cols = $n <= 4 ? 'lg:grid-cols-' . $n : 'lg:grid-cols-' . min(6, $n);
    $h = '<div class="grid grid-cols-2 md:grid-cols-3 ' . $cols . ' gap-3 mb-4">';
    foreach ($cards as $index => $c) {
        $url = trim((string) ($c['url'] ?? ''));
        $coreKpiCard = [
            'id' => 'crm-obras-' . substr(md5((string) ($_GET['view'] ?? '') . ':' . $renderSequence . ':' . $index . ':' . (string) ($c['label'] ?? '')), 0, 12),
            'label' => (string) ($c['label'] ?? ''),
            'value' => html_entity_decode((string) ($c['value'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'tone' => 'neutral',
            'surface' => true,
            'density' => 'compact',
        ];
        if (isset($c['sub'])) $coreKpiCard['hint'] = (string) $c['sub'];
        if ($url !== '') {
            $coreKpiCard['href'] = $url;
            $coreKpiCard['hx'] = [
                'get' => $url,
                'target' => $target,
                'swap' => $swap,
                'pushUrl' => $swap === 'innerHTML' ? 'true' : '',
            ];
        }
        ob_start();
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
        $h .= (string) ob_get_clean();
    }
    return $h . '</div>';
}

/**
 * Chips de filtros activos con ✕ para quitar cada uno + limpiar todos.
 * $chips: [['k'=>clave GET,'label'=>…], …]  $urlFn(array $over, array $remove): string
 */
function hue_chips(array $chips, callable $urlFn, string $target, string $clearUrl): string {
    if (!$chips) return '';
    $h = '<div class="flex flex-wrap items-center gap-1.5 mb-3">';
    foreach ($chips as $c) {
        $label = (string) ($c['label'] ?? '');
        $h .= '<span data-ds-component="badge" data-ds-accent="info" class="' . s(ui_badge_classes('info', 'soft', 'sm')) . '">'
            . s($label)
            . '<a href="#" hx-get="' . s($urlFn(['p' => 1], [$c['k']])) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
                 class="' . s(ui_button_classes('ghost', 'sm', true)) . ' w-4 h-4" aria-label="Quitar filtro ' . s($label) . '" title="Quitar filtro">✕</a></span>';
    }
    $h .= '<a href="' . s($clearUrl) . '" hx-get="' . s($clearUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="text-[11px] text-secondary hover:text-primary underline underline-offset-2 ml-1">Limpiar filtros</a></div>';
    return $h;
}

/** <th> ordenable que re-renderiza el partial de la tabla. */
function hue_th(string $key, string $label, string $sortCol, string $sortDir, callable $urlFn, string $target): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = $urlFn(['s' => $key, 'd' => $next, 'p' => 1], []);
    return '<th class="px-3 py-2 text-left"><a href="#" hx-get="' . s($url) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
              class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-secondary hover:text-primary whitespace-nowrap">'
         . s($label) . ' <span class="text-tertiary">' . $arrow . '</span></a></th>';
}
function hue_th_plain(string $label, string $align = 'left'): string {
    return '<th class="px-3 py-2 text-' . $align . ' text-[11px] font-semibold uppercase tracking-wide text-secondary whitespace-nowrap">' . s($label) . '</th>';
}

/** Paginación + selector de tamaño de página. $urlFn(array $over, array $remove) */
function hue_pagination(int $total, int $page, int $lastPage, int $offset, int $perPage, callable $urlFn, string $target, string $noun = 'registros'): string {
    $btn = function (int $n, string $label, bool $active = false, bool $disabled = false) use ($urlFn, $target): string {
        if ($disabled) return '<span class="px-2.5 py-1 rounded-md text-[12px] text-tertiary" aria-disabled="true">' . s($label) . '</span>';
        $cls = ui_selectable_classes('chip') . ' px-2.5 py-1 rounded-md text-[12px] font-medium';
        return '<a href="#" hx-get="' . s($urlFn(['p' => $n], [])) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
                  class="' . s($cls) . '" ' . ui_selected_attribute($active, 'current') . '>' . s($label) . '</a>';
    };
    $h = '<div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 border-t border-secondary/10 bg-neutral/60">';
    $h .= '<div class="flex items-center gap-3"><p class="text-[12px] text-secondary">Mostrando '
        . ($total ? ($offset + 1) . '–' . min($offset + $perPage, $total) : 0) . ' de ' . $total . ' ' . s($noun) . '</p>';
    $h .= '<div class="flex items-center gap-1">';
    foreach ([10, 25, 50, 100] as $pp) {
        $cls = ui_selectable_classes('chip') . ' px-1.5 py-0.5 rounded text-[10.5px] font-medium';
        $h .= '<a href="#" hx-get="' . s($urlFn(['pp' => $pp, 'p' => 1], [])) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
                 class="' . s($cls) . '" ' . ui_selected_attribute($pp === $perPage, 'data') . '>' . $pp . '</a>';
    }
    $h .= '</div></div><div class="flex items-center gap-1">';
    $h .= $btn(max(1, $page - 1), '‹', false, $page <= 1);
    $from = max(1, $page - 2); $to = min($lastPage, $page + 2);
    if ($from > 1) $h .= $btn(1, '1') . ($from > 2 ? '<span class="text-tertiary text-[12px]">…</span>' : '');
    for ($i = $from; $i <= $to; $i++) $h .= $btn($i, (string)$i, $i === $page);
    if ($to < $lastPage) $h .= ($to < $lastPage - 1 ? '<span class="text-tertiary text-[12px]">…</span>' : '') . $btn($lastPage, (string)$lastPage);
    $h .= $btn(min($lastPage, $page + 1), '›', false, $page >= $lastPage);
    return $h . '</div></div>';
}

/** Tabs de navegación (estado/tab dentro de una vista). $tabs: key => ['label','url','count'?,'icon'?] */
function hue_tabs(array $tabs, string $active, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $h = '<div class="flex flex-wrap items-center gap-1 border-b border-secondary/10 mb-4">';
    foreach ($tabs as $key => $t) {
        $is = $key === $active;
        $cls = ui_selectable_classes('tab') . ' ' . ($is ? 'font-semibold' : '');
        $push = $swap === 'innerHTML' ? ' hx-push-url="true"' : '';
        $h .= '<a href="' . s($t['url']) . '" hx-get="' . s($t['url']) . '" hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"' . $push . '
                 class="inline-flex items-center gap-1.5 px-3 py-2 -mb-px border-b-2 text-[12.5px] transition-colors ' . s($cls) . '" ' . ui_selected_attribute($is, 'current') . '>'
            . (isset($t['icon']) ? '<i data-lucide="' . s($t['icon']) . '" class="w-3.5 h-3.5"></i>' : '')
            . s($t['label'])
            . (isset($t['count']) ? '<span class="' . s(ui_badge_classes($is ? 'info' : 'neutral', 'soft', 'xs')) . '">' . (int)$t['count'] . '</span>' : '')
            . '</a>';
    }
    return $h . '</div>';
}

/** Fila de tabla vacía. */
function hue_empty(int $colspan, string $msg = 'No hay resultados que coincidan con los filtros.', string $icon = 'search-x'): string {
    return '<tr><td colspan="' . $colspan . '" class="px-4 py-10 text-center text-secondary text-sm">
              <i data-lucide="' . s($icon) . '" class="w-6 h-6 mx-auto mb-2 text-tertiary"></i>' . s($msg) . '</td></tr>';
}

/**
 * Panel de integración entre módulos (regla §17 + nota final 3):
 * comprueba hue_module_active y muestra placeholder elegante si está inactivo.
 */
function hue_integration_panel(string $moduleSlug, string $icon, string $title, string $contentHtml, ?string $footerUrl = null, string $footerLabel = 'Ver todos'): string {
    $h = '<div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">';
    $h .= '<div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/60">
             <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
               <i data-lucide="' . s($icon) . '" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>' . s($title) . '</p>';
    if ($footerUrl !== null && hue_module_active($moduleSlug)) {
        $h .= '<a href="' . s($footerUrl) . '" hx-get="' . s($footerUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 data-ds-accent="primary" data-ds-accent-role="text" class="text-[11px] hover:underline">' . s($footerLabel) . ' →</a>';
    }
    $h .= '</div>';
    if (!hue_module_active($moduleSlug)) {
        $h .= '<div class="px-3.5 py-4 text-center">
                 <i data-lucide="plug-zap" class="w-5 h-5 mx-auto mb-1 text-tertiary"></i>
                 <p class="text-[11.5px] text-secondary">El módulo <strong>' . s(hue_crm_modules()[$moduleSlug]['name'] ?? $moduleSlug) . '</strong> no está activo.</p>
                 <p class="text-[10.5px] text-tertiary mt-0.5">Actívalo en Ajustes → Módulos para ver este panel.</p>
               </div>';
    } else {
        $h .= '<div class="p-3.5">' . $contentHtml . '</div>';
    }
    return $h . '</div>';
}

/** Campo de formulario con error inline (validación §5/§6). */
function hue_field_error(array $errors, string $key): string {
    return isset($errors[$key])
        ? '<p data-ds-accent="danger" data-ds-accent-role="text" role="alert" class="text-[11px] mt-1 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i>' . s($errors[$key]) . '</p>'
        : '';
}
/** @ui-field-adapter variants=text,select,textarea variant-arg=3 variant-default=text */
function hue_input_cls(array $errors, string $key, string $variant = 'text'): string {
    // Piel: primitiva del core, con variante de control. El estado inválido conserva
    // el gancho hue-invalid para que el JS pueda marcar/limpiar el campo.
    return ui_field_classes($variant, 'sm') . (isset($errors[$key]) ? ' hue-invalid' : '');
}
function hue_label(string $text, bool $required = false): string {
    return '<label class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
         . ($required ? ' <span data-ds-accent="danger" data-ds-accent-role="text">*</span>' : '') . '</label>';
}

/** Toast desde flash del router ($module_action_result). Llamar al inicio de la vista. */
function hue_flash_toast($flash): string {
    if (!is_array($flash) || empty($flash['msg'])) return '';
    $type = ($flash['type'] ?? (($flash['ok'] ?? true) ? 'success' : 'error'));
    return '<script data-fragment-script="hue-flash">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}

/** Toast por parámetro GET (?saved=1 tras HX-Redirect). */
function hue_saved_toast(string $param = 'saved', string $msg = 'Guardado correctamente.'): string {
    if (empty($_GET[$param])) return '';
    return '<script data-fragment-script="hue-saved">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

/**
 * JS global del CRM (una vez por carga de página, HTMX-safe con guard):
 *  - hueConfirm(msg, cb) → modal de confirmación con nombre del registro (§4)
 *  - hueToast(msg, type)
 *  - huePost(url, data, opts) → fetch POST FormData; JSON o recarga de región
 *  - selección múltiple genérica [data-hue-check-all] / .hue-row-check / #hue-bulk-bar
 *  - envío de formularios .hue-ajax-form por fetch con manejo de errores
 */
function hue_shared_js(): string {
    $script = <<<'HTML'
<script data-fragment-script="hue-shared">
(function () {
  if (window.__goSharedInit) return;
  window.__goSharedInit = true;
  window.hueToast = function (msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'success' } }));
  };

  // Mantiene la API histórica, pero los iconos y swaps los administra el core.
  function hueIcons(scope) {
    if (window.CoreIcons && typeof window.CoreIcons.mount === 'function') {
      return window.CoreIcons.mount(scope || document);
    }
  }
  window.hueIcons = hueIcons;

  // Modal de confirmación (destructivas §4): crea overlay una sola vez
  window.hueConfirm = function (msg, onOk, opts) {
    opts = opts || {};
    var old = document.getElementById('hue-confirm-overlay');
    if (old) {
      if (window.CorePines && typeof window.CorePines.closeModal === 'function') window.CorePines.closeModal(old);
      old.remove();
    }
    var ov = document.createElement('div');
    ov.id = 'hue-confirm-overlay';
    ov.className = 'core-pines-modal core-pines-modal--settings';
    ov.setAttribute('data-core-pines-modal-root', '1');
    ov.setAttribute('data-core-pines-modal-variant', 'settings');
    ov.setAttribute('data-core-pines-modal-dismissible', 'true');
    ov.setAttribute('aria-labelledby', 'hue-confirm-title');
    ov.hidden = true;
    ov.setAttribute('aria-hidden', 'true');
    var backdrop = document.createElement('div');
    backdrop.className = 'core-pines-modal__backdrop';
    backdrop.setAttribute('data-core-pines-modal-backdrop', '1');
    var viewport = document.createElement('div');
    viewport.className = 'core-pines-modal__viewport';
    var dialog = document.createElement('section');
    dialog.className = 'core-pines-modal__dialog';
    dialog.setAttribute('data-core-pines-modal-dialog', '1');
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', 'hue-confirm-title');
    dialog.setAttribute('tabindex', '-1');
    var header = document.createElement('header');
    header.className = 'core-pines-modal__header';
    var title = document.createElement('h2');
    title.id = 'hue-confirm-title';
    title.className = 'core-pines-modal__title';
    title.setAttribute('data-hue-title', '');
    title.textContent = opts.title || '¿Confirmar acción?';
    var icon = document.createElement('i');
    icon.setAttribute('data-lucide', 'triangle-alert');
    icon.setAttribute('data-ds-accent', opts.danger === false ? 'info' : 'danger');
    icon.setAttribute('data-ds-accent-role', 'text');
    icon.setAttribute('aria-hidden', 'true');
    icon.className = 'w-4 h-4 shrink-0';
    header.appendChild(icon);
    header.appendChild(title);
    var body = document.createElement('div');
    body.className = 'core-pines-modal__body';
    var message = document.createElement('p');
    message.className = 'text-[12.5px] text-secondary leading-snug';
    message.setAttribute('data-hue-message', '');
    var strong = null;
    String(msg == null ? '' : msg).split(/(<\/?strong>)/gi).forEach(function (part) {
      if (part.toLowerCase() === '<strong>') {
        strong = document.createElement('strong');
        message.appendChild(strong);
      } else if (part.toLowerCase() === '</strong>') {
        strong = null;
      } else if (part !== '') {
        (strong || message).appendChild(document.createTextNode(part));
      }
    });
    body.appendChild(message);
    var footer = document.createElement('footer');
    footer.className = 'core-pines-modal__footer';
    var cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.setAttribute('data-hue-cancel', '');
    cancel.setAttribute('data-core-pines-modal-close', '1');
    cancel.className = 'core-pines-modal__secondary-action ' + __GO_CONFIRM_SECONDARY__;
    cancel.textContent = 'Cancelar';
    var confirm = document.createElement('button');
    confirm.type = 'button';
    confirm.setAttribute('data-hue-ok', '');
    confirm.className = opts.danger === false
      ? 'core-pines-modal__primary-action ' + __GO_CONFIRM_PRIMARY__
      : 'core-pines-modal__danger-action ' + __GO_CONFIRM_DANGER__;
    confirm.textContent = opts.okLabel || 'Sí, continuar';
    footer.appendChild(cancel);
    footer.appendChild(confirm);
    dialog.appendChild(header);
    dialog.appendChild(body);
    dialog.appendChild(footer);
    viewport.appendChild(dialog);
    ov.appendChild(backdrop);
    ov.appendChild(viewport);
    document.body.appendChild(ov);
    hueIcons(ov);
    if (window.CorePines && typeof window.CorePines.openModal === 'function') {
      window.CorePines.openModal(ov, { initialFocus: '[data-hue-cancel]' });
    }
    var close = function () {
      if (window.CorePines && typeof window.CorePines.closeModal === 'function') window.CorePines.closeModal(ov);
      ov.remove();
    };
    cancel.addEventListener('click', close, { once: true });
    confirm.addEventListener('click', function () {
      close();
      if (typeof onOk === 'function') onOk();
    }, { once: true });
  };

  // POST helper: siempre pide JSON. El core de producción emite JSON solo con
  // ajax=1 en la URL (sin él re-renderiza la vista con el flash); el router del
  // preview usa el header Accept. Enviamos ambos, y si aun así llega HTML con un
  // flash hue-flash, lo convertimos en {ok,msg} en vez de fallar.
  window.huePost = function (url, data, cb) {
    if (url.indexOf('ajax=1') === -1) url += (url.indexOf('?') === -1 ? '?' : '&') + 'ajax=1';
    var fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.keys(data || {}).forEach(function (k) {
      if (Array.isArray(data[k])) data[k].forEach(function (v) { fd.append(k + '[]', v); });
      else fd.append(k, data[k]);
    });
    return fetch(url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
      .then(function (r) {
        return r.text().then(function (txt) {
          var j = null;
          try { j = JSON.parse(txt); } catch (e) {}
          if (!j && r.ok) {
            // Contrato flash del core: la acción corrió bien y el core devolvió la
            // vista re-renderizada con el toast; extraemos msg/type del fragmento.
            var m = (txt || '').match(/cp-toast",\{detail:\{msg:(".*?"),type:("[a-z]+")\}\}/);
            if (m) { try { j = { ok: JSON.parse(m[2]) !== 'error', msg: JSON.parse(m[1]), _flashHtml: true }; } catch (e) {} }
          }
          if (!j) {
            var preview = (txt || '').replace(/\s+/g, ' ').trim().slice(0, 300);
            throw new Error('HTTP ' + r.status + (r.ok ? '' : ' (' + r.statusText + ')') + ' — respuesta no JSON: ' + (preview || '(vacía)'));
          }
          return j;
        });
      })
      .then(function (j) {
        if (j && j.msg) hueToast(j.msg, j.ok === false ? 'error' : 'success');
        if (cb) cb(j);
        return j;
      })
      .catch(function (err) {
        console.error('huePost error en ' + url, err);
        hueToast((err && err.message) ? err.message : 'Error de red o respuesta inválida.', 'error');
      });
  };

  // El shell conserva admin.php en la barra. Una recarga de módulo debe pedir
  // siempre router.php; pedir window.location.href inyectaría el shell completo
  // dentro de #main-content.
  function hueCurrentFragmentUrl() {
    var params = new URLSearchParams(window.location.search || '');
    params.delete('action');
    params.delete('partial');
    return params.get('view') ? 'router.php?' + params.toString() : '';
  }

  // Recarga una región partial (elemento con data-url) vía HTMX.
  window.hueReload = function (sel) {
    var el = document.querySelector(sel);
    var url = el && el.getAttribute('data-url') ? el.getAttribute('data-url') : hueCurrentFragmentUrl();
    if (!url || !window.htmx) return false;
    htmx.ajax('GET', url, { target: el ? sel : '#main-content', swap: el ? 'outerHTML' : 'innerHTML' });
    return true;
  };

  // Selección múltiple genérica (delegación en document: sobrevive a HTMX)
  function updateBulkBar(root) {
    var bar = document.getElementById('hue-bulk-bar');
    if (!bar) return;
    var checks = document.querySelectorAll('.hue-row-check:checked');
    bar.classList.toggle('hidden', checks.length === 0);
    var count = document.getElementById('hue-bulk-count');
    if (count) count.textContent = checks.length;
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-hue-check-all]')) {
      document.querySelectorAll('.hue-row-check').forEach(function (c) { c.checked = e.target.checked; });
      updateBulkBar();
    } else if (e.target.matches('.hue-row-check')) {
      updateBulkBar();
    }
  });
  window.hueSelectedIds = function () {
    return Array.from(document.querySelectorAll('.hue-row-check:checked')).map(function (c) { return c.value; });
  };

  document.addEventListener('htmx:sendError', function () {
    hueToast('Sin conexión con el servidor: la operación no se ha guardado.', 'error');
  });

})();
</script>
HTML;
    return str_replace(
        ['__GO_CONFIRM_SECONDARY__', '__GO_CONFIRM_PRIMARY__', '__GO_CONFIRM_DANGER__'],
        [
            json_encode(ui_button_classes('secondary', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
            json_encode(ui_button_classes('primary', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
            json_encode(ui_button_classes('danger', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
        ],
        $script
    );
}

// Capa de mosaicos (agrupación del menú por objetivo). Se carga al final para
// que hubs.php encuentre ya definidas las funciones de este kit; en su nivel
// superior solo declara funciones, así que la carga cruzada es segura.
require_once __DIR__ . '/hubs.php';
