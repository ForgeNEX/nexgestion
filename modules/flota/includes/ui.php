<?php
/**
 * FLOTA · Componentes de UI compartidos.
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
        return $base . ' ' . $sz . ($width === 'auto' ? '' : ' w-full') . ($family === 'mono' ? ' font-mono' : ' font-sans');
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
function fl_color_classes(string $token): array {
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

/** Badge de estado desde un catálogo fl_*_statuses(): fl_badge(fl_policy_statuses(), 'activa') */
/** Token de color del catálogo → tono semántico de ui_badge_classes(). */
function fl_badge_tone(string $token): string {
    return match (true) {
        in_array($token, ['emerald', 'green', 'teal', 'lime'], true) => 'success',
        in_array($token, ['red', 'rose'], true) => 'danger',
        in_array($token, ['amber', 'orange', 'yellow'], true) => 'warning',
        in_array($token, ['violet', 'purple', 'fuchsia', 'pink'], true) => 'special',
        in_array($token, ['blue', 'sky', 'indigo', 'cyan'], true) => 'info',
        default => 'neutral',
    };
}

function fl_badge(array $catalog, ?string $key): string {
    $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
    // Piel: insignia del core por TONO semántico (el token de color del catálogo se traduce a
    // success/info/warning/danger/special/neutral); el punto hereda el color del tono (bg-current).
    return '<span class="' . s(ui_badge_classes(fl_badge_tone((string) ($m['color'] ?? 'slate')), 'soft', 'sm')) . ' inline-flex items-center gap-1.5 whitespace-nowrap">'
         . '<span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span>' . s($m['label']) . '</span>';
}

/** Chip de tipo de obra con su icono Lucide (regla UI global §3). */
function fl_type_chip(?string $type): string {
    return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[11px] font-medium text-slate-700 whitespace-nowrap">'
         . '<i data-lucide="' . s(fl_type_icon($type)) . '" class="w-3.5 h-3.5 text-indigo-500"></i>'
         . s(fl_type_label($type)) . '</span>';
}

/** Chip cuenta atrás de vencimiento (verde >60d · naranja 30-60 · rojo <30). */
function fl_countdown_chip(?string $endDate): string {
    $d = fl_days_until($endDate);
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
function fl_avatar(string $name, string $size = 'w-7 h-7'): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $ini = strtoupper(substr($parts[0] ?? '?', 0, 1) . substr($parts[1] ?? '', 0, 1));
    $hues = ['bg-indigo-500', 'bg-emerald-500', 'bg-orange-500', 'bg-sky-500', 'bg-purple-500', 'bg-rose-500'];
    $bg = $hues[crc32($name) % count($hues)];
    return '<span class="' . $size . ' rounded-full ' . $bg . ' text-white text-[10px] font-bold inline-flex items-center justify-center shrink-0" title="' . s($name) . '">' . s($ini) . '</span>';
}

/**
 * Cabecera de página del módulo: título + subtítulo + botones de acción.
 * $backUrl añade el breadcrumb "← Volver" (regla UI global §11).
 */
function fl_page_header(string $icon, string $title, string $subtitle = '', string $actionsHtml = '', ?string $backUrl = null, string $backLabel = 'Volver'): string {
    $backHtml = '';
    if ($backUrl !== null) {
        $backHtml = '<a href="' . s($backUrl) . '" hx-get="' . s($backUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="inline-flex items-center gap-1 text-[12px] text-secondary hover:text-indigo-600">'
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
function fl_btn(string $href, string $icon, string $label, string $variant = 'primary', bool $htmx = true): string {
    // Piel: primitiva del core (variantes primary|secondary|danger|ghost, escalón sm = 32px).
    $cls = ui_button_classes(in_array($variant, ['primary', 'danger', 'ghost'], true) ? $variant : 'secondary', 'sm');
    $hx = $htmx ? ' hx-get="' . s($href) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"' : '';
    return '<a href="' . s($href) . '"' . $hx . ' class="' . s($cls) . ' inline-flex">
              <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5"></i>' . s($label) . '</a>';
}

/**
 * Fila de KPI cards clicables.
 * $cards: [['label','value','color','icon'?,'url'?,'sub'?], …]
 * $target/$swap: si la url es un partial (p.ej. '#xx-region' + outerHTML).
 */
function fl_kpis(array $cards, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $n = count($cards);
    $cols = $n <= 4 ? 'lg:grid-cols-' . $n : 'lg:grid-cols-' . min(6, $n);
    $h = '<div class="grid grid-cols-2 md:grid-cols-3 ' . $cols . ' gap-3 mb-4">';
    foreach ($cards as $c) {
        $color = fl_color_classes($c['color'] ?? 'slate');
        $inner = '<div class="flex items-start justify-between gap-1">'
               . '<p class="text-[11px] text-secondary leading-tight">' . s($c['label']) . '</p>'
               . (isset($c['icon']) ? '<span class="w-7 h-7 rounded-lg border flex items-center justify-center shrink-0 ' . $color['badge'] . '"><i data-lucide="' . s($c['icon']) . '" class="w-4 h-4"></i></span>' : '')
               . '</div>'
               . '<p class="text-xl font-bold ' . $color['text'] . ' mt-0.5">' . $c['value'] . '</p>'
               . (isset($c['sub']) ? '<p class="text-[10.5px] text-secondary mt-0.5">' . $c['sub'] . '</p>' : '');
        if (!empty($c['url'])) {
            $pushUrl = $swap === 'innerHTML' ? ' hx-push-url="true"' : '';
            $h .= '<a href="#" hx-get="' . s($c['url']) . '" hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"' . $pushUrl . '
                     class="fl-kpi-card bg-surface rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">' . $inner . '</a>';
        } else {
            $h .= '<div class="fl-kpi-card bg-surface rounded-xl border border-slate-200 p-3.5">' . $inner . '</div>';
        }
    }
    return $h . '</div>';
}

/**
 * Chips de filtros activos con ✕ para quitar cada uno + limpiar todos.
 * $chips: [['k'=>clave GET,'label'=>…], …]  $urlFn(array $over, array $remove): string
 */
function fl_chips(array $chips, callable $urlFn, string $target, string $clearUrl): string {
    if (!$chips) return '';
    $h = '<div class="flex flex-wrap items-center gap-1.5 mb-3">';
    foreach ($chips as $c) {
        $h .= '<span class="inline-flex items-center gap-1 pl-2.5 pr-1 py-1 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-700 text-[11px] font-medium">'
            . s($c['label'])
            . '<a href="#" hx-get="' . s($urlFn(['p' => 1], [$c['k']])) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
                 class="w-4 h-4 flex items-center justify-center rounded-full hover:bg-indigo-100" title="Quitar filtro">✕</a></span>';
    }
    $h .= '<a href="' . s($clearUrl) . '" hx-get="' . s($clearUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="text-[11px] text-secondary hover:text-primary underline underline-offset-2 ml-1">Limpiar filtros</a></div>';
    return $h;
}

/** <th> ordenable que re-renderiza el partial de la tabla. */
function fl_th(string $key, string $label, string $sortCol, string $sortDir, callable $urlFn, string $target): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = $urlFn(['s' => $key, 'd' => $next, 'p' => 1], []);
    return '<th class="px-3 py-2 text-left"><a href="#" hx-get="' . s($url) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
              class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-white/80 hover:text-white whitespace-nowrap">'
         . s($label) . ' <span class="text-indigo-300 font-bold">' . $arrow . '</span></a></th>';
}
function fl_th_plain(string $label, string $align = 'left'): string {
    return '<th class="px-3 py-2 text-' . $align . ' text-[11px] font-semibold uppercase tracking-wide text-white/80 whitespace-nowrap">' . s($label) . '</th>';
}

/** Paginación + selector de tamaño de página. $urlFn(array $over, array $remove) */
function fl_pagination(int $total, int $page, int $lastPage, int $offset, int $perPage, callable $urlFn, string $target, string $noun = 'registros'): string {
    $btn = function (int $n, string $label, bool $active = false, bool $disabled = false) use ($urlFn, $target): string {
        if ($disabled) return '<span class="px-2.5 py-1 rounded-md text-[12px] text-slate-300">' . s($label) . '</span>';
        $cls = $active ? 'bg-slate-900 text-white' : 'text-secondary hover:bg-slate-100';
        return '<a href="#" hx-get="' . s($urlFn(['p' => $n], [])) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
                  class="px-2.5 py-1 rounded-md text-[12px] font-medium ' . $cls . '">' . s($label) . '</a>';
    };
    $h = '<div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 border-t border-slate-200 bg-slate-50/60">';
    $h .= '<div class="flex items-center gap-3"><p class="text-[12px] text-secondary">Mostrando '
        . ($total ? ($offset + 1) . '–' . min($offset + $perPage, $total) : 0) . ' de ' . $total . ' ' . s($noun) . '</p>';
    $h .= '<div class="flex items-center gap-1">';
    foreach ([10, 25, 50, 100] as $pp) {
        $cls = $pp === $perPage ? 'bg-slate-200 text-primary' : 'text-secondary hover:bg-slate-100';
        $h .= '<a href="#" hx-get="' . s($urlFn(['pp' => $pp, 'p' => 1], [])) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
                 class="px-1.5 py-0.5 rounded text-[10.5px] font-medium ' . $cls . '">' . $pp . '</a>';
    }
    $h .= '</div></div><div class="flex items-center gap-1">';
    $h .= $btn(max(1, $page - 1), '‹', false, $page <= 1);
    $from = max(1, $page - 2); $to = min($lastPage, $page + 2);
    if ($from > 1) $h .= $btn(1, '1') . ($from > 2 ? '<span class="text-slate-300 text-[12px]">…</span>' : '');
    for ($i = $from; $i <= $to; $i++) $h .= $btn($i, (string)$i, $i === $page);
    if ($to < $lastPage) $h .= ($to < $lastPage - 1 ? '<span class="text-slate-300 text-[12px]">…</span>' : '') . $btn($lastPage, (string)$lastPage);
    $h .= $btn(min($lastPage, $page + 1), '›', false, $page >= $lastPage);
    return $h . '</div></div>';
}

/** Tabs de navegación (estado/tab dentro de una vista). $tabs: key => ['label','url','count'?,'icon'?] */
function fl_tabs(array $tabs, string $active, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $h = '<div class="flex flex-wrap items-center gap-1 border-b border-slate-200 mb-4">';
    foreach ($tabs as $key => $t) {
        $is = $key === $active;
        $cls = $is ? 'border-indigo-600 text-indigo-700 font-semibold' : 'border-transparent text-secondary hover:text-primary hover:border-slate-300';
        $push = $swap === 'innerHTML' ? ' hx-push-url="true"' : '';
        $h .= '<a href="' . s($t['url']) . '" hx-get="' . s($t['url']) . '" hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"' . $push . '
                 class="inline-flex items-center gap-1.5 px-3 py-2 -mb-px border-b-2 text-[12.5px] transition-colors ' . $cls . '">'
            . (isset($t['icon']) ? '<i data-lucide="' . s($t['icon']) . '" class="w-3.5 h-3.5"></i>' : '')
            . s($t['label'])
            . (isset($t['count']) ? '<span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold ' . ($is ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-500') . '">' . (int)$t['count'] . '</span>' : '')
            . '</a>';
    }
    return $h . '</div>';
}

/** Fila de tabla vacía. */
function fl_empty(int $colspan, string $msg = 'No hay resultados que coincidan con los filtros.', string $icon = 'search-x'): string {
    return '<tr><td colspan="' . $colspan . '" class="px-4 py-10 text-center text-secondary text-sm">
              <span class="w-12 h-12 mx-auto mb-2.5 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center">
                <i data-lucide="' . s($icon) . '" class="w-6 h-6 text-slate-500"></i>
              </span>' . s($msg) . '</td></tr>';
}

/**
 * Panel de integración entre módulos (regla §17 + nota final 3):
 * comprueba fl_module_active y muestra placeholder elegante si está inactivo.
 */
function fl_integration_panel(string $moduleSlug, string $icon, string $title, string $contentHtml, ?string $footerUrl = null, string $footerLabel = 'Ver todos'): string {
    $h = '<div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">';
    $h .= '<div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
             <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
               <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5 text-indigo-500"></i>' . s($title) . '</p>';
    if ($footerUrl !== null && fl_module_active($moduleSlug)) {
        $h .= '<a href="' . s($footerUrl) . '" hx-get="' . s($footerUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="text-[11px] text-indigo-600 hover:underline">' . s($footerLabel) . ' →</a>';
    }
    $h .= '</div>';
    if (!fl_module_active($moduleSlug)) {
        $h .= '<div class="px-3.5 py-4 text-center">
                 <i data-lucide="plug-zap" class="w-5 h-5 mx-auto mb-1 text-slate-500"></i>
                 <p class="text-[11.5px] text-secondary">El módulo <strong>' . s(fl_crm_modules()[$moduleSlug]['name'] ?? $moduleSlug) . '</strong> no está activo.</p>
                 <p class="text-[10.5px] text-slate-400 mt-0.5">Actívalo en Ajustes → Módulos para ver este panel.</p>
               </div>';
    } else {
        $h .= '<div class="p-3.5">' . $contentHtml . '</div>';
    }
    return $h . '</div>';
}

/** Campo de formulario con error inline (validación §5/§6). */
function fl_field_error(array $errors, string $key): string {
    return isset($errors[$key])
        ? '<p class="text-[11px] text-red-600 mt-1 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i>' . s($errors[$key]) . '</p>'
        : '';
}
function fl_input_cls(array $errors, string $key): string {
    // Piel: primitiva del core (caja de texto, escalón sm). El estado inválido conserva
    // el gancho fl-invalid para que el JS pueda marcar/limpiar el campo.
    return ui_field_classes('text', 'sm') . (isset($errors[$key]) ? ' fl-invalid' : '');
}
function fl_label(string $text, bool $required = false): string {
    return '<label class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
         . ($required ? ' <span class="text-red-500">*</span>' : '') . '</label>';
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón que en la suite gob_*): abre un
 * tour con backdrop + spotlight + tooltip "Paso X de N" sobre los botones y
 * secciones reales de la vista. $key identifica el array de pasos registrado
 * en JS con window.flGuideSteps[$key] (cada vista vuelca su propio <script>
 * con los pasos justo antes de fl_guide_engine_js()).
 */
function fl_guide_button(string $key): string {
    return '<button type="button" onclick="flGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Namespace propio (window.flGuideSteps/flGuideStart) para no
 * colisionar con el de otros módulos (gob_obras y el resto de la suite gob_*
 * usan su propio window.<ns>GuideSteps). Sin dependencias de Alpine: cada
 * paso es {sel, title, text} y si `sel` no está visible en el DOM el tooltip
 * cae centrado en vez de fallar.
 */
function fl_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="fl-guide-engine">
(function () {
  if (window.__flGuideEngineInit) return; window.__flGuideEngineInit = true;
  window.flGuideSteps = window.flGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'fl-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #6366f1,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
    els.tooltip = document.createElement('div');
    els.tooltip.style.cssText = 'position:fixed;z-index:2002;width:340px;max-width:calc(100vw - 24px);background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid #e2e8f0;padding:16px;display:none;font-family:inherit';
    document.body.appendChild(els.backdrop);
    document.body.appendChild(els.highlight);
    document.body.appendChild(els.tooltip);
    els.backdrop.addEventListener('click', close);
  }

  function render() {
    var step = state.steps[state.i], n = state.steps.length;
    var target = step.sel ? document.querySelector(step.sel) : null;
    var visible = !!(target && target.offsetParent !== null);

    if (visible) target.scrollIntoView({ behavior: 'auto', block: 'center' });

    if (visible) {
      var r = target.getBoundingClientRect();
      els.highlight.style.display = 'block';
      els.highlight.style.top = (r.top - 6) + 'px';
      els.highlight.style.left = (r.left - 6) + 'px';
      els.highlight.style.width = (r.width + 12) + 'px';
      els.highlight.style.height = (r.height + 12) + 'px';
    } else {
      els.highlight.style.display = 'none';
    }

    var prevDisabled = state.i === 0;
    els.tooltip.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">' +
        '<h3 style="font-size:14px;font-weight:700;color:#0f172a;margin:0;line-height:1.3">' + step.title + '</h3>' +
        '<button type="button" data-gg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-gg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
        '</div>' +
      '</div>';
    els.tooltip.style.display = 'block';

    var tw = els.tooltip.offsetWidth || 340, pad = 14, tx, ty;
    if (visible) {
      var r2 = target.getBoundingClientRect();
      tx = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      ty = r2.bottom + 14;
      var th = els.tooltip.offsetHeight || 150;
      if (ty + th > window.innerHeight - pad) ty = Math.max(pad, r2.top - th - 14);
    } else {
      tx = window.innerWidth / 2 - tw / 2;
      ty = window.innerHeight / 2 - 90;
    }
    els.tooltip.style.left = tx + 'px';
    els.tooltip.style.top = ty + 'px';

    els.tooltip.querySelector('[data-gg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-gg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-gg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.flGuideStart = function (key) {
    var steps = window.flGuideSteps[key];
    if (!steps || !steps.length) return;
    if (!els.backdrop) build();
    state.i = 0; state.steps = steps;
    els.backdrop.style.display = 'block';
    render();
  };

  window.addEventListener('resize', function () {
    if (els.tooltip && els.tooltip.style.display === 'block') render();
  });
})();
</script>
HTML;
}

/** Toast desde flash del router ($module_action_result). Llamar al inicio de la vista. */
function fl_flash_toast($flash): string {
    if (!is_array($flash) || empty($flash['msg'])) return '';
    $type = ($flash['type'] ?? (($flash['ok'] ?? true) ? 'success' : 'error'));
    return '<script data-fragment-script="fl-flash">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}

/** Toast por parámetro GET (?saved=1 tras HX-Redirect). */
function fl_saved_toast(string $param = 'saved', string $msg = 'Guardado correctamente.'): string {
    if (empty($_GET[$param])) return '';
    return '<script data-fragment-script="fl-saved">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

/**
 * JS global del CRM (una vez por carga de página, HTMX-safe con guard):
 *  - flConfirm(msg, cb) → modal de confirmación con nombre del registro (§4)
 *  - flToast(msg, type)
 *  - flPost(url, data, opts) → fetch POST FormData; JSON o recarga de región
 *  - selección múltiple genérica [data-fl-check-all] / .fl-row-check / #fl-bulk-bar
 *  - envío de formularios .go-ajax-form por fetch con manejo de errores
 */
function fl_shared_js(): string {
    // Marcador de versión: `window.FLOTA_VERSION` en la consola del navegador
    // dice qué build del módulo se está sirviendo (sirve para descartar cachés o
    // copias antiguas cuando un fix «no aparece»).
    $version = defined('FL_VERSION') ? FL_VERSION : '?';
    return '<script data-fragment-script="fl-version">window.FLOTA_VERSION=' . json_encode($version) . ';</script>' . <<<'HTML'
<style>
/* Cabeceras de tabla del módulo: contraste garantizado sea cual sea el tema
   del core (los temas repintan thead; aquí fijamos fondo Y texto juntos). */
[data-module-root="flota"] thead { background:#0f172a !important; }
[data-module-root="flota"] thead th,
[data-module-root="flota"] thead th a { color:rgba(255,255,255,.85) !important; }
[data-module-root="flota"] thead th a:hover { color:#ffffff !important; }
[data-module-root="flota"] thead th a > span { color:#a5b4fc !important; } /* flecha de orden */
/* Media de las tarjetas del panel: área de foto SIEMPRE 16/9 y uniforme; la
   imagen se recorta centrada (object-cover) sea del tamaño que sea. Inmune al
   Tailwind recortado de producción (block/aspect-video pueden no existir). */
[data-module-root="flota"] .fl-card-media {
  display:block; width:100%; aspect-ratio:16/9; overflow:hidden; background:#f1f5f9;
}
@supports not (aspect-ratio: 16/9) {
  [data-module-root="flota"] .fl-card-media { height:170px; }
}
[data-module-root="flota"] .fl-card-media img {
  display:block; width:100%; height:100%; object-fit:cover; object-position:center;
}
[data-module-root="flota"] .fl-card-media > span {
  display:flex; width:100%; height:100%; align-items:center; justify-content:center;
}
/* Tarjeta completa: columna a altura total de su fila del grid → todas iguales */
[data-module-root="flota"] .fl-card { display:flex; flex-direction:column; height:100%; }
/* Cards (KPIs y tarjetas): borde definido + elevación al hover, estándar de los
   módulos core, fijado aquí para que ningún tema lave el borde. */
[data-module-root="flota"] .fl-card,
[data-module-root="flota"] .fl-kpi-card {
  /* z-index:0 explícito: las cards van después en el DOM que la barra de
     acciones y, sin nivel propio, tapaban los menús desplegables (Exportar).
     Con su propio contexto en el nivel 0 siempre quedan por debajo. */
  position:relative; z-index:0;
  background:#ffffff !important;
  border:1px solid #6366f1 !important;
  border-radius:12px;
  box-shadow:0 1px 3px rgba(79,70,229,.14), 0 1px 2px rgba(15,23,42,.06);
  transition:border-color .15s ease, box-shadow .15s ease, transform .15s ease;
}
[data-module-root="flota"] a.fl-kpi-card:hover,
[data-module-root="flota"] .fl-card:hover {
  border-color:#4f46e5 !important;
  box-shadow:0 6px 16px rgba(79,70,229,.22);
  transform:translateY(-1px);
}
/* Campos de formulario: filo indigo definido y visible en todo momento,
   misma referencia visual que las cards del inventario. */
[data-module-root="flota"] input:not([type=checkbox]):not([type=radio]):not([type=file]):not([type=hidden]),
[data-module-root="flota"] select,
[data-module-root="flota"] textarea {
  border:1px solid #6366f1 !important;
  background:#ffffff;
  box-shadow:0 1px 2px rgba(79,70,229,.08);
}
[data-module-root="flota"] input:not([type=checkbox]):not([type=radio]):not([type=file]):not([type=hidden]):focus,
[data-module-root="flota"] select:focus,
[data-module-root="flota"] textarea:focus {
  border-color:#4f46e5 !important;
  box-shadow:0 0 0 3px rgba(99,102,241,.18);
  outline:none;
}
/* Los campos con error de validación conservan su filo rojo */
[data-module-root="flota"] input.border-red-300, [data-module-root="flota"] select.border-red-300,
[data-module-root="flota"] textarea.border-red-300 { border-color:#fca5a5 !important; }
[data-module-root="flota"] input.border-red-300:focus, [data-module-root="flota"] select.border-red-300:focus,
[data-module-root="flota"] textarea.border-red-300:focus {
  border-color:#f87171 !important; box-shadow:0 0 0 3px rgba(248,113,113,.18);
}
/* Popovers del módulo (menú Exportar, selector rápido de estado): se trasladan a
   <body> al abrirse (ver el controlador fl-pop más abajo), así que se estilizan
   por clase y NO cuelgan de ningún contenedor animado del shell. Fondo y
   opacidad con !important: las animaciones WAAPI del core (AutoAnimate / Motion
   One) dejaban el panel translúcido aunque su propio opacity fuera 1. */
.fl-pop-panel {
  position: fixed;
  z-index: 2147483000;
  background: #ffffff !important;
  opacity: 1 !important;
  filter: none !important;
  backdrop-filter: none !important;
  mix-blend-mode: normal !important;
  isolation: isolate;
  color: #0f172a;
  box-shadow: 0 12px 32px rgba(15, 23, 42, .22), 0 2px 8px rgba(15, 23, 42, .12);
}
.fl-pop-panel[hidden] { display: none !important; }
.fl-pop-panel * { opacity: 1; }
/* Popovers que NO se portalan (paletas de color de Configuración): al menos que
   nada del tema los lave — fondo y opacidad propios blindados. */
.fl-pop-solid {
  background: #ffffff !important;
  opacity: 1 !important;
  filter: none !important;
  backdrop-filter: none !important;
  mix-blend-mode: normal !important;
}
/* Scrollbars finos y discretos en los contenedores con scroll del módulo
   (tabla del panel, previsualización de importación, galería…). */
[data-module-root="flota"] ::-webkit-scrollbar { width:5px; height:5px; }
[data-module-root="flota"] ::-webkit-scrollbar-track { background:transparent; }
[data-module-root="flota"] ::-webkit-scrollbar-thumb { background:#64748b; border-radius:9999px; }
[data-module-root="flota"] ::-webkit-scrollbar-thumb:hover { background:#475569; }
@supports (-moz-appearance: none) {
  [data-module-root="flota"] * { scrollbar-width:thin; scrollbar-color:#64748b transparent; }
}
</style>
<script data-fragment-script="fl-shared">
(function () {
  if (window.__flSharedInit) return;
  window.__flSharedInit = true;

  window.flToast = function (msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'success' } }));
  };

  // Iconos Lucide: el shell del core solo los convierte en la carga inicial; tras
  // cada swap de HTMX (regiones parciales, navegación) los <i data-lucide> nuevos
  // quedarían invisibles. Re-convertimos aquí (idempotente: los SVG ya creados no se tocan).
  var flIconsTries = 0;
  function flIcons() {
    if (window.lucide && typeof lucide.createIcons === 'function') {
      try { lucide.createIcons(); } catch (e) {}
    } else if (flIconsTries++ < 20) {
      setTimeout(flIcons, 300); // lucide aún no cargado (script defer del shell)
    }
  }
  window.flIcons = flIcons;
  flIcons();
  document.addEventListener('htmx:afterSwap', function () { flIcons(); });
  document.addEventListener('htmx:oobAfterSwap', function () { flIcons(); });

  // ── Popovers del módulo (sin Alpine, con portal a <body>) ─────────────────
  // Marcado: .fl-pop > [data-fl-pop-btn] + [data-fl-pop-panel hidden].
  // Se saca el panel de su contenedor al abrirlo: allí heredaba la opacidad de
  // las animaciones del shell y se veía translúcido (el z-index ya era
  // correcto). Delegación en document → sobrevive a los swaps de HTMX.
  (function () {
    var abierto = null;   // {panel, btn, ancla}

    function colocar() {
      if (!abierto) return;
      var r = abierto.btn.getBoundingClientRect();
      var w = abierto.panel.offsetWidth || 256;
      var left = Math.min(Math.max(8, r.right - w), window.innerWidth - w - 8);
      var top  = r.bottom + 6;
      // Si no cabe debajo, se abre hacia arriba.
      if (top + abierto.panel.offsetHeight > window.innerHeight - 8) {
        top = Math.max(8, r.top - abierto.panel.offsetHeight - 6);
      }
      abierto.panel.style.left = Math.round(left) + 'px';
      abierto.panel.style.top  = Math.round(top) + 'px';
    }

    function cerrar() {
      if (!abierto) return;
      var a = abierto; abierto = null;
      a.panel.hidden = true;
      a.btn.setAttribute('aria-expanded', 'false');
      // Devolver el panel a su sitio en el DOM del módulo.
      if (a.ancla && a.ancla.parentNode) a.ancla.parentNode.insertBefore(a.panel, a.ancla);
      if (a.ancla && a.ancla.parentNode) a.ancla.parentNode.removeChild(a.ancla);
    }

    function abrir(btn) {
      cerrar();
      var caja  = btn.closest('.fl-pop');
      var panel = caja && caja.querySelector('[data-fl-pop-panel]');
      if (!panel) return;
      var ancla = document.createComment('fl-pop');       // marca su hueco original
      panel.parentNode.insertBefore(ancla, panel);
      document.body.appendChild(panel);
      panel.hidden = false;
      btn.setAttribute('aria-expanded', 'true');
      abierto = { panel: panel, btn: btn, ancla: ancla };
      colocar();
    }

    document.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || typeof t.closest !== 'function') { if (abierto) cerrar(); return; }
      var btn = t.closest('[data-fl-pop-btn]');
      if (btn) {
        e.preventDefault();
        if (abierto && abierto.btn === btn) cerrar(); else abrir(btn);
        return;
      }
      if (abierto && !t.closest('[data-fl-pop-panel]')) cerrar();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrar(); });
    window.addEventListener('resize', colocar);
    window.addEventListener('scroll', colocar, true);
    // Al enviar el formulario (target=_blank) y ante cualquier swap de HTMX, se
    // cierra: si no, el panel quedaría huérfano colgando de <body>.
    document.addEventListener('submit', function (e) {
      var t = e.target;
      if (abierto && t && typeof t.closest === 'function' && t.closest('[data-fl-pop-panel]')) setTimeout(cerrar, 0);
    });
    document.body.addEventListener('htmx:beforeSwap', cerrar);
    window.flPopClose = cerrar;
  })();

  // Modal de confirmación (destructivas §4): crea overlay una sola vez
  window.flConfirm = function (msg, onOk, opts) {
    opts = opts || {};
    var old = document.getElementById('fl-confirm-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'fl-confirm-overlay';
    ov.className = 'fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4';
    ov.innerHTML =
      '<div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">' +
      '<div class="flex items-start gap-3">' +
      '<span class="w-9 h-9 rounded-full ' + (opts.danger === false ? 'bg-indigo-50' : 'bg-red-50') + ' flex items-center justify-center shrink-0">' +
      '<svg class="w-4.5 h-4.5 ' + (opts.danger === false ? 'text-indigo-600' : 'text-red-600') + '" style="width:18px;height:18px" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></span>' +
      '<div class="flex-1"><p class="text-[13.5px] font-semibold text-slate-900">' + (opts.title || '¿Confirmar acción?') + '</p>' +
      '<p class="text-[12.5px] text-slate-500 mt-1 leading-snug">' + msg + '</p></div></div>' +
      '<div class="flex justify-end gap-2 mt-4">' +
      '<button type="button" data-fl-cancel class="px-3 py-1.5 rounded-lg border border-slate-300 text-[12.5px] font-medium text-slate-600 hover:bg-slate-50">Cancelar</button>' +
      '<button type="button" data-fl-ok class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white ' + (opts.danger === false ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-red-600 hover:bg-red-500') + '">' + (opts.okLabel || 'Sí, continuar') + '</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    ov.querySelector('[data-fl-cancel]').onclick = function () { ov.remove(); };
    ov.addEventListener('click', function (e) { if (e.target === ov) ov.remove(); });
    ov.querySelector('[data-fl-ok]').onclick = function () { ov.remove(); onOk(); };
  };

  // POST helper: siempre pide JSON. El core de producción emite JSON solo con
  // ajax=1 en la URL (sin él re-renderiza la vista con el flash); el router del
  // preview usa el header Accept. Enviamos ambos, y si aun así llega HTML con un
  // flash fl-flash, lo convertimos en {ok,msg} en vez de fallar.
  window.flPost = function (url, data, cb) {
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
        if (j && j.msg) flToast(j.msg, j.ok === false ? 'error' : 'success');
        if (cb) cb(j);
        return j;
      })
      .catch(function (err) {
        console.error('flPost error en ' + url, err);
        flToast((err && err.message) ? err.message : 'Error de red o respuesta inválida.', 'error');
      });
  };

  function flCurrentFragmentUrl() {
    var params = new URLSearchParams(window.location.search || '');
    params.delete('action'); params.delete('partial');
    return params.get('view') ? 'router.php?' + params.toString() : '';
  }

  // Recarga una región partial sin solicitar el shell admin.php.
  window.flReload = function (sel) {
    var el = document.querySelector(sel);
    var url = el && el.getAttribute('data-url') ? el.getAttribute('data-url') : flCurrentFragmentUrl();
    if (!url || !window.htmx) return false;
    htmx.ajax('GET', url, { target: el ? sel : '#main-content', swap: el ? 'outerHTML' : 'innerHTML' });
    return true;
  };

  // Selección múltiple genérica (delegación en document: sobrevive a HTMX)
  function updateBulkBar(root) {
    var bar = document.getElementById('fl-bulk-bar');
    if (!bar) return;
    var checks = document.querySelectorAll('.fl-row-check:checked');
    bar.classList.toggle('hidden', checks.length === 0);
    var count = document.getElementById('fl-bulk-count');
    if (count) count.textContent = checks.length;
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-fl-check-all]')) {
      document.querySelectorAll('.fl-row-check').forEach(function (c) { c.checked = e.target.checked; });
      updateBulkBar();
    } else if (e.target.matches('.fl-row-check')) {
      updateBulkBar();
    }
  });
  window.flSelectedIds = function () {
    return Array.from(document.querySelectorAll('.fl-row-check:checked')).map(function (c) { return c.value; });
  };
})();
</script>
HTML;
}
