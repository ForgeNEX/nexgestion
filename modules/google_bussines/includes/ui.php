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
function gb_color_classes(string $token): array {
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

/** Badge de estado desde un catálogo gb_*_statuses(): gb_badge(gb_policy_statuses(), 'activa') */
/** Token de color del catálogo → tono semántico de ui_badge_classes(). */
function gb_badge_tone(string $token): string {
    return match (true) {
        in_array($token, ['emerald', 'green', 'teal', 'lime'], true) => 'success',
        in_array($token, ['red', 'rose'], true) => 'danger',
        in_array($token, ['amber', 'orange', 'yellow'], true) => 'warning',
        in_array($token, ['violet', 'purple', 'fuchsia', 'pink'], true) => 'special',
        in_array($token, ['blue', 'sky', 'indigo', 'cyan'], true) => 'info',
        default => 'neutral',
    };
}

function gb_badge(array $catalog, ?string $key): string {
    $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
    // Piel: insignia del core por TONO semántico (el token de color del catálogo se traduce a
    // success/info/warning/danger/special/neutral); el punto hereda el color del tono (bg-current).
    return '<span class="' . s(ui_badge_classes(gb_badge_tone((string) ($m['color'] ?? 'slate')), 'soft', 'sm')) . ' inline-flex items-center gap-1.5 whitespace-nowrap">'
         . '<span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span>' . s($m['label']) . '</span>';
}

/** Chip genérico con icono Lucide desde un catálogo gb_* (tipos de post, métodos…). */
function gb_type_chip(?string $type, ?array $catalog = null): string {
    $m = ($catalog ?? gb_tipos_post())[$type] ?? ['label' => (string)$type, 'icon' => 'tag'];
    return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[11px] font-medium text-slate-700 whitespace-nowrap">'
         . '<i data-lucide="' . s($m['icon'] ?? 'tag') . '" class="w-3.5 h-3.5 text-indigo-500"></i>'
         . s($m['label'] ?? (string)$type) . '</span>';
}

/** Chip cuenta atrás de vencimiento (verde >60d · naranja 30-60 · rojo <30). */
function gb_countdown_chip(?string $endDate): string {
    $d = gb_days_until($endDate);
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
function gb_avatar(string $name, string $size = 'w-7 h-7'): string {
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
function gb_page_header(string $icon, string $title, string $subtitle = '', string $actionsHtml = '', ?string $backUrl = null, string $backLabel = 'Volver'): string {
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
function gb_btn(string $href, string $icon, string $label, string $variant = 'primary', bool $htmx = true): string {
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
function gb_kpis(array $cards, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $n = count($cards);
    $cols = $n <= 4 ? 'lg:grid-cols-' . $n : 'lg:grid-cols-' . min(6, $n);
    $h = '<div class="grid grid-cols-2 md:grid-cols-3 ' . $cols . ' gap-3 mb-4">';
    foreach ($cards as $c) {
        $color = gb_color_classes($c['color'] ?? 'slate');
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
function gb_chips(array $chips, callable $urlFn, string $target, string $clearUrl): string {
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
function gb_th(string $key, string $label, string $sortCol, string $sortDir, callable $urlFn, string $target): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = $urlFn(['s' => $key, 'd' => $next, 'p' => 1], []);
    return '<th class="px-3 py-2 text-left"><a href="#" hx-get="' . s($url) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
              class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-secondary hover:text-primary whitespace-nowrap">'
         . s($label) . ' <span class="text-indigo-500">' . $arrow . '</span></a></th>';
}
function gb_th_plain(string $label, string $align = 'left'): string {
    return '<th class="px-3 py-2 text-' . $align . ' text-[11px] font-semibold uppercase tracking-wide text-secondary whitespace-nowrap">' . s($label) . '</th>';
}

/** Paginación + selector de tamaño de página. $urlFn(array $over, array $remove) */
function gb_pagination(int $total, int $page, int $lastPage, int $offset, int $perPage, callable $urlFn, string $target, string $noun = 'registros'): string {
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
function gb_tabs(array $tabs, string $active, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $h = '<div class="flex flex-wrap items-center gap-1 border-b border-slate-200 mb-4">';
    foreach ($tabs as $key => $t) {
        $is = $key === $active;
        $cls = ui_selectable_classes('tab');
        $current = ui_selected_attribute($is, 'current');
        $push = $swap === 'innerHTML' ? ' hx-push-url="true"' : '';
        $h .= '<a href="' . s($t['url']) . '" hx-get="' . s($t['url']) . '" hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"' . $push . '
                 ' . ($current !== '' ? $current : '') . ' class="' . s($cls) . ' inline-flex items-center gap-1.5 px-3 py-2 -mb-px border-b-2 text-[12.5px] transition-colors">'
            . (isset($t['icon']) ? '<i data-lucide="' . s($t['icon']) . '" class="w-3.5 h-3.5"></i>' : '')
            . s($t['label'])
            . (isset($t['count']) ? '<span class="' . s(ui_badge_classes($is ? 'special' : 'neutral', 'soft', 'xs')) . '">' . (int)$t['count'] . '</span>' : '')
            . '</a>';
    }
    return $h . '</div>';
}

/** Fila de tabla vacía. */
function gb_empty(int $colspan, string $msg = 'No hay resultados que coincidan con los filtros.', string $icon = 'search-x'): string {
    return '<tr><td colspan="' . $colspan . '" class="px-4 py-10 text-center text-secondary text-sm">
              <i data-lucide="' . s($icon) . '" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>' . s($msg) . '</td></tr>';
}

/**
 * Panel de integración entre módulos (regla §17 + nota final 3):
 * comprueba gb_module_active y muestra placeholder elegante si está inactivo.
 */
function gb_integration_panel(string $moduleSlug, string $icon, string $title, string $contentHtml, ?string $footerUrl = null, string $footerLabel = 'Ver todos'): string {
    $h = '<div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">';
    $h .= '<div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
             <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
               <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5 text-indigo-500"></i>' . s($title) . '</p>';
    if ($footerUrl !== null && gb_module_active($moduleSlug)) {
        $h .= '<a href="' . s($footerUrl) . '" hx-get="' . s($footerUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="text-[11px] text-indigo-600 hover:underline">' . s($footerLabel) . ' →</a>';
    }
    $h .= '</div>';
    if (!gb_module_active($moduleSlug)) {
        $h .= '<div class="px-3.5 py-4 text-center">
                 <i data-lucide="plug-zap" class="w-5 h-5 mx-auto mb-1 text-slate-300"></i>
                 <p class="text-[11.5px] text-secondary">El módulo <strong>' . s(gb_crm_modules()[$moduleSlug]['name'] ?? $moduleSlug) . '</strong> no está activo.</p>
                 <p class="text-[10.5px] text-slate-400 mt-0.5">Actívalo en Ajustes → Módulos para ver este panel.</p>
               </div>';
    } else {
        $h .= '<div class="p-3.5">' . $contentHtml . '</div>';
    }
    return $h . '</div>';
}

/** Campo de formulario con error inline (validación §5/§6). */
function gb_field_error(array $errors, string $key): string {
    return isset($errors[$key])
        ? '<p class="text-[11px] text-red-600 mt-1 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i>' . s($errors[$key]) . '</p>'
        : '';
}
function gb_input_cls(array $errors, string $key, string $variant = 'text', string $width = 'block'): string {
    // El llamador declara la forma real de la caja; se conservan el escalón
    // compacto y el gancho de validación ya consumido por el módulo.
    return ui_field_classes($variant, 'sm', $width) . (isset($errors[$key]) ? ' gb-invalid' : '');
}
function gb_label(string $text, bool $required = false): string {
    return '<label class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
         . ($required ? ' <span class="text-red-500">*</span>' : '') . '</label>';
}

/** Toast desde flash del router ($module_action_result). Llamar al inicio de la vista. */
function gb_flash_toast($flash): string {
    if (!is_array($flash) || empty($flash['msg'])) return '';
    $type = ($flash['type'] ?? (($flash['ok'] ?? true) ? 'success' : 'error'));
    return '<script data-fragment-script="gb-flash">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}

/** Toast por parámetro GET (?saved=1 tras HX-Redirect). */
function gb_saved_toast(string $param = 'saved', string $msg = 'Guardado correctamente.'): string {
    if (empty($_GET[$param])) return '';
    return '<script data-fragment-script="gb-saved">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

/**
 * JS global del CRM (una vez por carga de página, HTMX-safe con guard):
 *  - gbConfirm(msg, cb) → modal de confirmación con nombre del registro (§4)
 *  - gbToast(msg, type)
 *  - gbPost(url, data, opts) → fetch POST FormData; JSON o recarga de región
 *  - selección múltiple genérica [data-gb-check-all] / .gb-row-check / #gb-bulk-bar
 *  - envío de formularios .go-ajax-form por fetch con manejo de errores
 */
function gb_shared_js(): string {
    return <<<'HTML'
<script data-fragment-script="gb-shared">
(function () {
  if (window.__gbSharedInit) return;
  window.__gbSharedInit = true;

  window.gbToast = function (msg, type) {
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

  // Modal de confirmación (destructivas §4): crea overlay una sola vez
  window.gbConfirm = function (msg, onOk, opts) {
    opts = opts || {};
    var old = document.getElementById('gb-confirm-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'gb-confirm-overlay';
    ov.className = 'fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4';
    ov.innerHTML =
      '<div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">' +
      '<div class="flex items-start gap-3">' +
      '<span class="w-9 h-9 rounded-full ' + (opts.danger === false ? 'bg-indigo-50' : 'bg-red-50') + ' flex items-center justify-center shrink-0">' +
      '<svg class="w-4.5 h-4.5 ' + (opts.danger === false ? 'text-indigo-600' : 'text-red-600') + '" style="width:18px;height:18px" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></span>' +
      '<div class="flex-1"><p class="text-[13.5px] font-semibold text-slate-900">' + (opts.title || '¿Confirmar acción?') + '</p>' +
      '<p class="text-[12.5px] text-slate-500 mt-1 leading-snug">' + msg + '</p></div></div>' +
      '<div class="flex justify-end gap-2 mt-4">' +
      '<button type="button" data-gb-cancel class="px-3 py-1.5 rounded-lg border border-slate-300 text-[12.5px] font-medium text-slate-600 hover:bg-slate-50">Cancelar</button>' +
      '<button type="button" data-gb-ok class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white ' + (opts.danger === false ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-red-600 hover:bg-red-500') + '">' + (opts.okLabel || 'Sí, continuar') + '</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    ov.querySelector('[data-gb-cancel]').onclick = function () { ov.remove(); };
    ov.addEventListener('click', function (e) { if (e.target === ov) ov.remove(); });
    ov.querySelector('[data-gb-ok]').onclick = function () { ov.remove(); onOk(); };
  };

  // POST helper: siempre pide JSON. El core de producción emite JSON solo con
  // ajax=1 en la URL (sin él re-renderiza la vista con el flash); el router del
  // preview usa el header Accept. Enviamos ambos, y si aun así llega HTML con un
  // flash gb-flash, lo convertimos en {ok,msg} en vez de fallar.
  window.gbPost = function (url, data, cb) {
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
        if (j && j.msg) gbToast(j.msg, j.ok === false ? 'error' : 'success');
        if (cb) cb(j);
        return j;
      })
      .catch(function (err) {
        console.error('gbPost error en ' + url, err);
        gbToast((err && err.message) ? err.message : 'Error de red o respuesta inválida.', 'error');
      });
  };

  function gbCurrentFragmentUrl() {
    var params = new URLSearchParams(window.location.search || '');
    params.delete('action'); params.delete('partial');
    return params.get('view') ? 'router.php?' + params.toString() : '';
  }

  // Recarga una región partial sin solicitar el shell admin.php.
  window.gbReload = function (sel) {
    var el = document.querySelector(sel);
    var url = el && el.getAttribute('data-url') ? el.getAttribute('data-url') : gbCurrentFragmentUrl();
    if (!url || !window.htmx) return false;
    htmx.ajax('GET', url, { target: el ? sel : '#main-content', swap: el ? 'outerHTML' : 'innerHTML' });
    return true;
  };

  // Selección múltiple genérica (delegación en document: sobrevive a HTMX)
  function updateBulkBar(root) {
    var bar = document.getElementById('gb-bulk-bar');
    if (!bar) return;
    var checks = document.querySelectorAll('.gb-row-check:checked');
    bar.classList.toggle('hidden', checks.length === 0);
    var count = document.getElementById('gb-bulk-count');
    if (count) count.textContent = checks.length;
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-gb-check-all]')) {
      document.querySelectorAll('.gb-row-check').forEach(function (c) { c.checked = e.target.checked; });
      updateBulkBar();
    } else if (e.target.matches('.gb-row-check')) {
      updateBulkBar();
    }
  });
  window.gbSelectedIds = function () {
    return Array.from(document.querySelectorAll('.gb-row-check:checked')).map(function (c) { return c.value; });
  };
})();
</script>
HTML;
}

/**
 * Switcher global de ficha activa (regla dura §14). Se muestra en la cabecera
 * de todas las vistas de trabajo (posts, fotos, reviews, seo, radar…).
 * Dropdown Alpine con buscador que lista gb_listings_activos() con su cuenta,
 * marca la activa (gb_listing_activo()) y al elegir navega a la MISMA vista con
 * &listing_id=N (htmx a #main-content, igual que el sidebar) persistiendo la
 * elección vía gbPost a la acción listing_activo.
 */
function gb_listing_selector(string $view): string {
    $fichas = gb_listings_activos();
    if (!$fichas) {
        $nuevaUrl = 'router.php?view=gb_listings';
        return '<a href="' . s($nuevaUrl) . '" hx-get="' . s($nuevaUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-dashed border-slate-300 bg-surface text-[12px] font-medium text-secondary hover:text-indigo-600 hover:border-indigo-300">
                   <i data-lucide="map-pin-off" class="w-3.5 h-3.5"></i>Sin fichas — crear la primera</a>';
    }
    $activo   = gb_listing_activo();
    $activoId = $activo ? (int)$activo['id'] : 0;
    $cuentas  = [];
    try {
        $cuentas = $GLOBALS['pdo']->query('SELECT id, nombre FROM gb_cuentas')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) { /* sin cuentas aún */ }

    $items = '';
    foreach ($fichas as $f) {
        $fid    = (int)$f['id'];
        $es     = $fid === $activoId;
        $cuenta = (string)($cuentas[(int)$f['cuenta_id']] ?? 'Cuenta #' . (int)$f['cuenta_id']);
        $url    = 'router.php?view=' . rawurlencode($view) . '&listing_id=' . $fid;
        $txt    = function_exists('mb_strtolower') ? mb_strtolower($f['nombre'] . ' ' . $cuenta) : strtolower($f['nombre'] . ' ' . $cuenta);
        $items .= '<a href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                      data-txt="' . s($txt) . '"
                      x-show="!q || ($el.dataset.txt || \'\').indexOf(q.toLowerCase()) !== -1"
                      @click="open = false"
                      onclick="if (window.gbPost) gbPost(\'router.php?view=gb_listings&action=listing_activo\', { id: ' . $fid . ' });"
                      class="w-full flex items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 ' . ($es ? 'bg-indigo-50/60' : '') . '">
                     <span class="w-7 h-7 rounded-lg ' . ($es ? 'bg-indigo-100 border border-indigo-200' : 'bg-slate-100 border border-slate-200') . ' flex items-center justify-center shrink-0">
                       <i data-lucide="map-pin" class="w-3.5 h-3.5 ' . ($es ? 'text-indigo-600' : 'text-slate-400') . '"></i></span>
                     <span class="min-w-0 flex-1">
                       <span class="block text-[12.5px] font-semibold text-primary truncate">' . s((string)$f['nombre']) . '</span>
                       <span class="block text-[10.5px] text-secondary truncate">' . s($cuenta) . '</span>
                     </span>'
                 . ($es ? '<i data-lucide="check" class="w-3.5 h-3.5 text-indigo-600 shrink-0"></i>' : '')
                 . '</a>';
    }

    return '<div x-data="{ open: false, q: \'\' }" class="relative">
      <button type="button" @click="open = !open; if (open) $nextTick(function () { if ($refs.gbLselQ) $refs.gbLselQ.focus(); })" @click.outside="open = false"
              class="inline-flex items-center gap-2 pl-2 pr-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:border-indigo-300 hover:bg-slate-50 transition-colors max-w-[280px]"
              title="Cambiar de ficha activa">
        <span class="w-6 h-6 rounded-md bg-indigo-50 border border-indigo-100 flex items-center justify-center shrink-0">
          <i data-lucide="map-pin" class="w-3.5 h-3.5 text-indigo-600"></i></span>
        <span class="truncate">' . s((string)($activo['nombre'] ?? '—')) . '</span>
        <i data-lucide="chevrons-up-down" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
      </button>
      <div x-show="open" x-cloak x-transition.opacity style="display:none"
           class="absolute z-50 mt-1.5 left-0 w-72 bg-white rounded-xl border border-slate-200 shadow-xl overflow-hidden">
        <div class="p-2 border-b border-slate-100 bg-slate-50/60">
          <div class="relative">
            <i data-lucide="search" class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
            <input type="text" x-ref="gbLselQ" x-model="q" placeholder="Buscar ficha o cuenta…" style="padding-left:2rem"
                   class="w-full rounded-lg border border-slate-300 pr-2 py-1.5 text-[12px] bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400">
          </div>
        </div>
        <div class="max-h-64 overflow-y-auto py-1">' . $items . '</div>
        <div class="px-3 py-1.5 border-t border-slate-100 bg-slate-50/60 text-[10.5px] text-secondary">' . count($fichas) . ' ficha' . (count($fichas) === 1 ? '' : 's') . ' · la elección se recuerda</div>
      </div>
    </div>';
}
