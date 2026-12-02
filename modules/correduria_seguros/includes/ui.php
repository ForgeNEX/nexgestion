<?php
/**
 * CORREDURÍA · Componentes de UI compartidos.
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

/**
 * Tono de catálogo para chips y colores auxiliares de iconos.
 * El core gobierna la piel del badge; la paleta legacy solo conserva previews
 * aisladas donde aún no está cargado su helper oficial.
 */
function cs_color_classes(string $token): array {
    $map = [
        'emerald' => ['badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500', 'text' => 'text-emerald-600'],
        'blue'    => ['badge' => 'bg-blue-50 text-blue-700 border-blue-200',          'dot' => 'bg-blue-500',    'text' => 'text-blue-600'],
        'indigo'  => ['badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200',    'dot' => 'bg-indigo-500',  'text' => 'text-indigo-600'],
        'sky'     => ['badge' => 'bg-sky-50 text-sky-700 border-sky-200',             'dot' => 'bg-sky-500',     'text' => 'text-sky-600'],
        'purple'  => ['badge' => 'bg-purple-50 text-purple-700 border-purple-200',    'dot' => 'bg-purple-500',  'text' => 'text-purple-600'],
        'orange'  => ['badge' => 'bg-orange-50 text-orange-700 border-orange-200',    'dot' => 'bg-orange-500',  'text' => 'text-orange-500'],
        'yellow'  => ['badge' => 'bg-yellow-50 text-yellow-700 border-yellow-200',    'dot' => 'bg-yellow-500',  'text' => 'text-yellow-600'],
        'red'     => ['badge' => 'bg-red-50 text-red-700 border-red-200',             'dot' => 'bg-red-500',     'text' => 'text-red-600'],
        'rose'    => ['badge' => 'bg-rose-50 text-rose-700 border-rose-200',          'dot' => 'bg-rose-500',    'text' => 'text-rose-600'],
        'slate'   => ['badge' => 'bg-slate-100 text-slate-600 border-slate-200',      'dot' => 'bg-slate-400',   'text' => 'text-slate-600'],
    ];
    $classes = $map[$token] ?? $map['slate'];
    $classes['tone'] = cs_badge_tone($token);
    if (function_exists('ui_badge_skin_classes')) {
        $classes['badge'] = ui_badge_skin_classes($classes['tone'], 'soft');
    }
    return $classes;
}

/** Badge de estado desde un catálogo cs_*_statuses(): cs_badge(cs_policy_statuses(), 'activa') */
/** Token de color del catálogo → tono semántico de ui_badge_classes(). */
function cs_badge_tone(string $token): string {
    return match (true) {
        in_array($token, ['emerald', 'green', 'teal', 'lime'], true) => 'success',
        in_array($token, ['red', 'rose'], true) => 'danger',
        in_array($token, ['amber', 'orange', 'yellow'], true) => 'warning',
        in_array($token, ['violet', 'purple', 'fuchsia', 'pink'], true) => 'special',
        in_array($token, ['blue', 'sky', 'indigo', 'cyan'], true) => 'info',
        default => 'neutral',
    };
}

function cs_badge(array $catalog, ?string $key): string {
    $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
    // Piel: insignia del core por TONO semántico (el token de color del catálogo se traduce a
    // success/info/warning/danger/special/neutral); el punto hereda el color del tono (bg-current).
    return '<span class="' . s(ui_badge_classes(cs_badge_tone((string) ($m['color'] ?? 'slate')), 'soft', 'sm')) . ' inline-flex items-center gap-1.5 whitespace-nowrap">'
         . '<span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span>' . s($m['label']) . '</span>';
}

/** Chip de tipo de seguro con su icono Lucide (regla UI global §3). */
function cs_type_chip(?string $type): string {
    return '<span class="' . s(ui_badge_classes('neutral', 'soft', 'sm')) . ' gap-1.5 whitespace-nowrap">'
         . '<i data-lucide="' . s(cs_type_icon($type)) . '" class="w-3.5 h-3.5 text-indigo-500"></i>'
         . s(cs_type_label($type)) . '</span>';
}

/** Chip cuenta atrás de vencimiento (verde >60d · naranja 30-60 · rojo <30). */
function cs_countdown_chip(?string $endDate): string {
    $d = cs_days_until($endDate);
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
function cs_avatar(string $name, string $size = 'w-7 h-7'): string {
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
function cs_page_header(string $icon, string $title, string $subtitle = '', string $actionsHtml = '', ?string $backUrl = null, string $backLabel = 'Volver'): string {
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
function cs_btn(string $href, string $icon, string $label, string $variant = 'primary', bool $htmx = true): string {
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
function cs_kpis(array $cards, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $n = count($cards);
    $cols = $n <= 4 ? 'lg:grid-cols-' . $n : 'lg:grid-cols-' . min(6, $n);
    $h = '<div class="grid grid-cols-2 md:grid-cols-3 ' . $cols . ' gap-3 mb-4">';
    foreach ($cards as $c) {
        $color = cs_color_classes($c['color'] ?? 'slate');
        $inner = '<div class="flex items-start justify-between gap-1">'
               . '<p class="text-[11px] text-secondary leading-tight">' . s($c['label']) . '</p>'
               . (isset($c['icon']) ? '<i data-lucide="' . s($c['icon']) . '" class="w-3.5 h-3.5 ' . $color['text'] . ' shrink-0"></i>' : '')
               . '</div>'
               . '<p class="text-xl font-bold ' . $color['text'] . ' mt-0.5">' . $c['value'] . '</p>'
               . (isset($c['sub']) ? '<p class="text-[10.5px] text-secondary mt-0.5">' . $c['sub'] . '</p>' : '');
        if (!empty($c['url'])) {
            $pushUrl = $swap === 'innerHTML' ? ' hx-push-url="true"' : '';
            $h .= '<a href="#" hx-get="' . s($c['url']) . '" hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"' . $pushUrl . '
                     class="bg-surface rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">' . $inner . '</a>';
        } else {
            $h .= '<div class="bg-surface rounded-xl border border-slate-200 p-3.5">' . $inner . '</div>';
        }
    }
    return $h . '</div>';
}

/**
 * Chips de filtros activos con ✕ para quitar cada uno + limpiar todos.
 * $chips: [['k'=>clave GET,'label'=>…], …]  $urlFn(array $over, array $remove): string
 */
function cs_chips(array $chips, callable $urlFn, string $target, string $clearUrl): string {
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
function cs_th(string $key, string $label, string $sortCol, string $sortDir, callable $urlFn, string $target): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = $urlFn(['s' => $key, 'd' => $next, 'p' => 1], []);
    return '<th class="px-3 py-2 text-left"><a href="#" hx-get="' . s($url) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
              class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-secondary hover:text-primary whitespace-nowrap">'
         . s($label) . ' <span class="text-indigo-500">' . $arrow . '</span></a></th>';
}
function cs_th_plain(string $label, string $align = 'left'): string {
    return '<th class="px-3 py-2 text-' . $align . ' text-[11px] font-semibold uppercase tracking-wide text-secondary whitespace-nowrap">' . s($label) . '</th>';
}

/** Paginación + selector de tamaño de página. $urlFn(array $over, array $remove) */
function cs_pagination(int $total, int $page, int $lastPage, int $offset, int $perPage, callable $urlFn, string $target, string $noun = 'registros'): string {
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
function cs_tabs(array $tabs, string $active, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $h = '<div class="flex flex-wrap items-center gap-1 border-b border-slate-200 mb-4">';
    foreach ($tabs as $key => $t) {
        $is = $key === $active;
        $cls = $is ? 'border-indigo-600 text-indigo-700 font-semibold' : 'border-transparent text-secondary hover:text-primary hover:border-slate-300';
        $countBadge = ui_badge_classes($is ? 'special' : 'neutral', 'soft', 'xs', true);
        $push = $swap === 'innerHTML' ? ' hx-push-url="true"' : '';
        $h .= '<a href="' . s($t['url']) . '" hx-get="' . s($t['url']) . '" hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"' . $push . '
                 class="inline-flex items-center gap-1.5 px-3 py-2 -mb-px border-b-2 text-[12.5px] transition-colors ' . $cls . '">'
            . (isset($t['icon']) ? '<i data-lucide="' . s($t['icon']) . '" class="w-3.5 h-3.5"></i>' : '')
            . s($t['label'])
            . (isset($t['count']) ? '<span class="' . s($countBadge) . '">' . (int)$t['count'] . '</span>' : '')
            . '</a>';
    }
    return $h . '</div>';
}

/** Fila de tabla vacía. */
function cs_empty(int $colspan, string $msg = 'No hay resultados que coincidan con los filtros.', string $icon = 'search-x'): string {
    return '<tr><td colspan="' . $colspan . '" class="px-4 py-10 text-center text-secondary text-sm">
              <i data-lucide="' . s($icon) . '" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>' . s($msg) . '</td></tr>';
}

/**
 * Panel de integración entre módulos (regla §17 + nota final 3):
 * comprueba cs_module_active y muestra placeholder elegante si está inactivo.
 */
function cs_integration_panel(string $moduleSlug, string $icon, string $title, string $contentHtml, ?string $footerUrl = null, string $footerLabel = 'Ver todos'): string {
    $h = '<div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">';
    $h .= '<div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
             <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
               <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5 text-indigo-500"></i>' . s($title) . '</p>';
    if ($footerUrl !== null && cs_module_active($moduleSlug)) {
        $h .= '<a href="' . s($footerUrl) . '" hx-get="' . s($footerUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="text-[11px] text-indigo-600 hover:underline">' . s($footerLabel) . ' →</a>';
    }
    $h .= '</div>';
    if (!cs_module_active($moduleSlug)) {
        $h .= '<div class="px-3.5 py-4 text-center">
                 <i data-lucide="plug-zap" class="w-5 h-5 mx-auto mb-1 text-slate-300"></i>
                 <p class="text-[11.5px] text-secondary">El módulo <strong>' . s(cs_crm_modules()[$moduleSlug]['name'] ?? $moduleSlug) . '</strong> no está activo.</p>
                 <p class="text-[10.5px] text-slate-400 mt-0.5">Actívalo en Ajustes → Módulos para ver este panel.</p>
               </div>';
    } else {
        $h .= '<div class="p-3.5">' . $contentHtml . '</div>';
    }
    return $h . '</div>';
}

/** Campo de formulario con error inline (validación §5/§6). */
function cs_field_error(array $errors, string $key): string {
    return isset($errors[$key])
        ? '<p class="text-[11px] text-red-600 mt-1 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i>' . s($errors[$key]) . '</p>'
        : '';
}
function cs_input_cls(array $errors, string $key): string {
    // Piel: primitiva del core (caja de texto, escalón sm). El estado inválido conserva
    // el gancho cs-invalid para que el JS pueda marcar/limpiar el campo.
    return ui_field_classes('text', 'sm') . (isset($errors[$key]) ? ' cs-invalid' : '');
}
function cs_label(string $text, bool $required = false): string {
    return '<label class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
         . ($required ? ' <span class="text-red-500">*</span>' : '') . '</label>';
}

/** Toast desde flash del router ($module_action_result). Llamar al inicio de la vista. */
function cs_flash_toast($flash): string {
    if (!is_array($flash) || empty($flash['msg'])) return '';
    $type = ($flash['type'] ?? (($flash['ok'] ?? true) ? 'success' : 'error'));
    return '<script data-fragment-script="cs-flash">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}

/** Toast por parámetro GET (?saved=1 tras HX-Redirect). */
function cs_saved_toast(string $param = 'saved', string $msg = 'Guardado correctamente.'): string {
    if (empty($_GET[$param])) return '';
    return '<script data-fragment-script="cs-saved">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

/**
 * JS global del CRM (una vez por carga de página, HTMX-safe con guard):
 *  - csConfirm(msg, cb) → modal de confirmación con nombre del registro (§4)
 *  - csToast(msg, type)
 *  - csPost(url, data, opts) → fetch POST FormData; JSON o recarga de región
 *  - selección múltiple genérica [data-cs-check-all] / .cs-row-check / #cs-bulk-bar
 *  - envío de formularios .cs-ajax-form por fetch con manejo de errores
 */
function cs_shared_js(): string {
    $confirmButtonClasses = json_encode([
        'cancel' => ui_button_classes('secondary', 'sm'),
        'primary' => ui_button_classes('primary', 'sm'),
        'danger' => ui_button_classes('danger', 'sm'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

    return str_replace('__CS_CONFIRM_BUTTON_CLASSES__', (string)$confirmButtonClasses, <<<'HTML'
<script data-fragment-script="cs-shared">
(function () {
  if (window.__csSharedInit) return;
  window.__csSharedInit = true;
  var confirmButtonClasses = __CS_CONFIRM_BUTTON_CLASSES__;

  window.csToast = function (msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'success' } }));
  };

  // Modal de confirmación (destructivas §4): crea overlay una sola vez
  window.csConfirm = function (msg, onOk, opts) {
    opts = opts || {};
    var old = document.getElementById('cs-confirm-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'cs-confirm-overlay';
    ov.className = 'fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4';
    ov.innerHTML =
      '<div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">' +
      '<div class="flex items-start gap-3">' +
      '<span class="w-9 h-9 rounded-full ' + (opts.danger === false ? 'bg-indigo-50' : 'bg-red-50') + ' flex items-center justify-center shrink-0">' +
      '<svg class="w-4.5 h-4.5 ' + (opts.danger === false ? 'text-indigo-600' : 'text-red-600') + '" style="width:18px;height:18px" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></span>' +
      '<div class="flex-1"><p class="text-[13.5px] font-semibold text-slate-900">' + (opts.title || '¿Confirmar acción?') + '</p>' +
      '<p class="text-[12.5px] text-slate-500 mt-1 leading-snug">' + msg + '</p></div></div>' +
      '<div class="flex justify-end gap-2 mt-4">' +
      '<button type="button" data-cs-cancel class="' + confirmButtonClasses.cancel + '">Cancelar</button>' +
      '<button type="button" data-cs-ok class="' + (opts.danger === false ? confirmButtonClasses.primary : confirmButtonClasses.danger) + '">' + (opts.okLabel || 'Sí, continuar') + '</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function' && ov.querySelector('select[data-core-select]')) {
      window.CoreSelect.mount(ov);
    }
    ov.querySelector('[data-cs-cancel]').onclick = function () { ov.remove(); };
    ov.addEventListener('click', function (e) { if (e.target === ov) ov.remove(); });
    ov.querySelector('[data-cs-ok]').onclick = function () { ov.remove(); onOk(); };
  };

  // POST helper: siempre pide JSON (sin Accept text/html → el router emite JSON)
  window.csPost = function (url, data, cb) {
    var fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.keys(data || {}).forEach(function (k) {
      if (Array.isArray(data[k])) data[k].forEach(function (v) { fd.append(k + '[]', v); });
      else fd.append(k, data[k]);
    });
    return fetch(url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.msg) csToast(j.msg, j.ok === false ? 'error' : 'success');
        if (cb) cb(j);
        return j;
      })
      .catch(function () { csToast('Error de red o respuesta inválida.', 'error'); });
  };

  function csCurrentFragmentUrl() {
    var params = new URLSearchParams(window.location.search || '');
    params.delete('action');
    params.delete('partial');
    return params.get('view') ? 'router.php?' + params.toString() : '';
  }

  // Recarga una región partial sin pedir nunca el shell admin.php.
  window.csReload = function (sel) {
    var el = document.querySelector(sel);
    var url = el && el.getAttribute('data-url') ? el.getAttribute('data-url') : csCurrentFragmentUrl();
    if (!url || !window.htmx) return false;
    htmx.ajax('GET', url, { target: el ? sel : '#main-content', swap: el ? 'outerHTML' : 'innerHTML' });
    return true;
  };

  // Selección múltiple genérica (delegación en document: sobrevive a HTMX)
  function updateBulkBar(root) {
    var bar = document.getElementById('cs-bulk-bar');
    if (!bar) return;
    var checks = document.querySelectorAll('.cs-row-check:checked');
    bar.classList.toggle('hidden', checks.length === 0);
    var count = document.getElementById('cs-bulk-count');
    if (count) count.textContent = checks.length;
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-cs-check-all]')) {
      document.querySelectorAll('.cs-row-check').forEach(function (c) { c.checked = e.target.checked; });
      updateBulkBar();
    } else if (e.target.matches('.cs-row-check')) {
      updateBulkBar();
    }
  });
  window.csSelectedIds = function () {
    return Array.from(document.querySelectorAll('.cs-row-check:checked')).map(function (c) { return c.value; });
  };
})();
</script>
HTML);
}
