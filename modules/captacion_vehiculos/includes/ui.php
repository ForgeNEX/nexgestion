<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Componentes de UI compartidos.
 * Badges, KPIs clicables, chips de filtros, cabeceras ordenables, paginación,
 * tabs, paneles de integración entre módulos, estados vacíos y el bloque JS
 * global (confirmaciones, toasts, selección múltiple) HTMX-safe.
 * Todos devuelven string HTML — las vistas hacen echo.
 */

require_once __DIR__ . '/dominio.php';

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
function cv_color_classes(string $token): array {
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
        'cyan'    => ['badge' => 'bg-cyan-50 text-cyan-700 border-cyan-200',          'dot' => 'bg-cyan-500',    'text' => 'text-cyan-600'],
        'pink'    => ['badge' => 'bg-pink-50 text-pink-700 border-pink-200',          'dot' => 'bg-pink-500',    'text' => 'text-pink-600'],
        'zinc'    => ['badge' => 'bg-zinc-100 text-zinc-600 border-zinc-200',         'dot' => 'bg-zinc-400',    'text' => 'text-zinc-600'],
    ];
    return $map[$token] ?? $map['slate'];
}

/** Badge de estado desde un catálogo cv_*_statuses(): cv_badge(cv_policy_statuses(), 'activa') */
/** Token de color del catálogo → tono semántico de ui_badge_classes(). */
function cv_badge_tone(string $token): string {
    return match (true) {
        in_array($token, ['emerald', 'green', 'teal', 'lime'], true) => 'success',
        in_array($token, ['red', 'rose'], true) => 'danger',
        in_array($token, ['amber', 'orange', 'yellow'], true) => 'warning',
        in_array($token, ['violet', 'purple', 'fuchsia', 'pink'], true) => 'special',
        in_array($token, ['blue', 'sky', 'indigo', 'cyan'], true) => 'info',
        default => 'neutral',
    };
}

function cv_badge(array $catalog, ?string $key): string {
    $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
    // Piel: insignia del core por TONO semántico (el token de color del catálogo se traduce a
    // success/info/warning/danger/special/neutral); el punto hereda el color del tono (bg-current).
    return '<span class="' . s(ui_badge_classes(cv_badge_tone((string) ($m['color'] ?? 'slate')), 'soft', 'sm')) . ' inline-flex items-center gap-1.5 whitespace-nowrap">'
         . '<span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span>' . s($m['label']) . '</span>';
}

/** Chip de tipo de obra con su icono Lucide (regla UI global §3). */
function cv_type_chip(?string $type): string {
    return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[11px] font-medium text-slate-700 whitespace-nowrap">'
         . '<i data-lucide="' . s(cv_type_icon($type)) . '" class="w-3.5 h-3.5 text-indigo-500"></i>'
         . s(cv_type_label($type)) . '</span>';
}

/** Chip cuenta atrás de vencimiento (verde >60d · naranja 30-60 · rojo <30). */
function cv_countdown_chip(?string $endDate): string {
    $d = cv_days_until($endDate);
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
function cv_avatar(string $name, string $size = 'w-7 h-7'): string {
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
function cv_page_header(string $icon, string $title, string $subtitle = '', string $actionsHtml = '', ?string $backUrl = null, string $backLabel = 'Volver'): string {
    $backHtml = '';
    if ($backUrl !== null) {
        $backHtml = '<a href="' . s($backUrl) . '" hx-get="' . s($backUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false" class="inline-flex items-center gap-1 text-[12px] text-secondary hover:text-indigo-600">'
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
function cv_btn(string $href, string $icon, string $label, string $variant = 'primary', bool $htmx = true): string {
    // Piel: primitiva del core (variantes primary|secondary|danger|ghost, escalón sm = 32px).
    $cls = ui_button_classes(in_array($variant, ['primary', 'danger', 'ghost'], true) ? $variant : 'secondary', 'sm');
    $hx = $htmx ? ' hx-get="' . s($href) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"' : '';
    return '<a href="' . s($href) . '"' . $hx . ' class="' . s($cls) . ' inline-flex">
              <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5"></i>' . s($label) . '</a>';
}

/**
 * Fila de KPI cards clicables.
 * $cards: [['label','value','color','icon'?,'url'?,'sub'?], …]
 * $target/$swap: si la url es un partial (p.ej. '#xx-region' + outerHTML).
 */
function cv_kpis(array $cards, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $n = count($cards);
    $cols = $n <= 4 ? 'lg:grid-cols-' . $n : 'lg:grid-cols-' . min(6, $n);
    $h = '<div class="grid grid-cols-2 md:grid-cols-3 ' . $cols . ' gap-3 mb-4">';
    foreach ($cards as $c) {
        $color = cv_color_classes($c['color'] ?? 'slate');
        $inner = '<div class="flex items-start justify-between gap-1">'
               . '<p class="text-[11px] text-secondary leading-tight">' . s($c['label']) . '</p>'
               . (isset($c['icon']) ? '<span class="w-7 h-7 rounded-lg border flex items-center justify-center shrink-0 ' . $color['badge'] . '"><i data-lucide="' . s($c['icon']) . '" class="w-4 h-4"></i></span>' : '')
               . '</div>'
               . '<p class="text-xl font-bold ' . $color['text'] . ' mt-0.5">' . $c['value'] . '</p>'
               . (isset($c['sub']) ? '<p class="text-[10.5px] text-secondary mt-0.5">' . $c['sub'] . '</p>' : '');
        if (!empty($c['url'])) {
            // Una tarjeta puede saltar a OTRA vista completa (p. ej. «Duplicados
            // bloqueados» → capt_config) en vez de refrescar la región del
            // listado: en ese caso trae su propio target/swap (normalmente
            // #main-content/innerHTML) porque mezclarlo con el destino de las
            // demás rompía la pantalla — la vista de destino sustituía por
            // dentro al contenedor de la región en vez de navegar de verdad.
            $t  = (string)($c['target'] ?? $target);
            $sw = (string)($c['swap'] ?? $swap);
            $pushUrl = $sw === 'innerHTML' ? ' hx-push-url="false"' : '';
            $h .= '<a href="#" hx-get="' . s($c['url']) . '" hx-target="' . s($t) . '" hx-swap="' . s($sw) . '"' . $pushUrl . '
                     class="cv-kpi-card bg-surface rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">' . $inner . '</a>';
        } else {
            $h .= '<div class="cv-kpi-card bg-surface rounded-xl border border-slate-200 p-3.5">' . $inner . '</div>';
        }
    }
    return $h . '</div>';
}

/**
 * Chips de filtros activos con ✕ para quitar cada uno + limpiar todos.
 * $chips: [['k'=>clave GET,'label'=>…], …]  $urlFn(array $over, array $remove): string
 */
function cv_chips(array $chips, callable $urlFn, string $target, string $clearUrl): string {
    if (!$chips) return '';
    $h = '<div class="flex flex-wrap items-center gap-1.5 mb-3">';
    foreach ($chips as $c) {
        $h .= '<span class="inline-flex items-center gap-1 pl-2.5 pr-1 py-1 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-700 text-[11px] font-medium">'
            . s($c['label'])
            . '<a href="#" hx-get="' . s($urlFn(['p' => 1], [$c['k']])) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
                 class="w-4 h-4 flex items-center justify-center rounded-full hover:bg-indigo-100" title="Quitar filtro">✕</a></span>';
    }
    $h .= '<a href="' . s($clearUrl) . '" hx-get="' . s($clearUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
             class="text-[11px] text-secondary hover:text-primary underline underline-offset-2 ml-1">Limpiar filtros</a></div>';
    return $h;
}

/** <th> ordenable que re-renderiza el partial de la tabla. */
function cv_th(string $key, string $label, string $sortCol, string $sortDir, callable $urlFn, string $target): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = $urlFn(['s' => $key, 'd' => $next, 'p' => 1], []);
    return '<th class="px-3 py-2 text-left"><a href="#" hx-get="' . s($url) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
              class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-white/80 hover:text-white whitespace-nowrap">'
         . s($label) . ' <span class="text-indigo-300 font-bold">' . $arrow . '</span></a></th>';
}
function cv_th_plain(string $label, string $align = 'left'): string {
    return '<th class="px-3 py-2 text-' . $align . ' text-[11px] font-semibold uppercase tracking-wide text-white/80 whitespace-nowrap">' . s($label) . '</th>';
}

/** Paginación + selector de tamaño de página. $urlFn(array $over, array $remove) */
function cv_pagination(int $total, int $page, int $lastPage, int $offset, int $perPage, callable $urlFn, string $target, string $noun = 'registros'): string {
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
function cv_tabs(array $tabs, string $active, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $h = '<div class="flex flex-wrap items-center gap-1 border-b border-slate-200 mb-4">';
    foreach ($tabs as $key => $t) {
        $is = $key === $active;
        $cls = $is ? 'border-indigo-600 text-indigo-700 font-semibold' : 'border-transparent text-secondary hover:text-primary hover:border-slate-300';
        $push = $swap === 'innerHTML' ? ' hx-push-url="false"' : '';
        $h .= '<a href="' . s($t['url']) . '" hx-get="' . s($t['url']) . '" hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"' . $push . '
                 class="inline-flex items-center gap-1.5 px-3 py-2 -mb-px border-b-2 text-[12.5px] transition-colors ' . $cls . '">'
            . (isset($t['icon']) ? '<i data-lucide="' . s($t['icon']) . '" class="w-3.5 h-3.5"></i>' : '')
            . s($t['label'])
            . (isset($t['count']) ? '<span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold ' . ($is ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-500') . '">' . (int)$t['count'] . '</span>' : '')
            . '</a>';
    }
    return $h . '</div>';
}

/**
 * Chip rojo «Ya registrado»: el MISMO aviso de teléfono repetido en todas las
 * vistas del módulo (bandeja de Scrapeados, listado, tablero, archivo y ficha).
 *
 * Al pulsarlo abre el pop-up compartido `cvDupPopup` con el detalle real que
 * devuelve la acción `telefono_check` (quién la gestiona, desde cuándo, estado,
 * vehículo, portal, último contacto y acceso a la ficha existente), de modo que
 * el usuario ve exactamente lo mismo se mire desde donde se mire.
 *
 * @param int    $id   Captación a la que pertenece el chip (se excluye de la
 *                     comprobación: si no, coincidiría consigo misma).
 * @param string $tel1 Teléfono principal tal cual se muestra.
 * @param string $tel2 Teléfono secundario (opcional).
 * @param string $tam  'sm' para las tarjetas del kanban, 'md' para las tablas.
 */
function cv_dup_chip(int $id, string $tel1, string $tel2 = '', string $tam = 'md'): string {
    $tels = array_values(array_filter([trim($tel1), trim($tel2)], fn($t) => $t !== ''));
    if (!$tels) return '';
    $cls = $tam === 'sm'
        ? 'gap-0.5 px-1.5 py-0 text-[10px]'
        : 'gap-1 px-2 py-0.5 text-[11px]';
    $ico = $tam === 'sm' ? 'w-2.5 h-2.5' : 'w-3 h-3';
    return '<button type="button" onclick="cvDupVer(' . $id . ', ' . s(json_encode($tels)) . ')"'
         . ' title="Este teléfono ya está registrado: ver quién lo gestiona"'
         . ' class="cv-dup-chip inline-flex items-center rounded-full border border-red-300 bg-red-100 font-bold text-red-700 hover:bg-red-200 ' . $cls . '">'
         . '<i data-lucide="octagon-alert" class="' . $ico . '"></i>Ya registrado</button>';
}

/**
 * URL del panel de métricas que ESTE usuario puede abrir.
 *
 * Cada ámbito es una vista con permiso propio (`metrica_admin` /
 * `metrica_comercial`), así que el botón «Panel» debe llevar a la que tenga
 * concedida; si no tiene ninguna de las dos (instalación antigua en la que solo
 * está dado de alta `capt_dashboard`), se cae a la vista de siempre.
 */
function cv_panel_metricas_url(): string {
    if (cv_puede_vista('metrica_admin'))     return 'router.php?view=metrica_admin';
    if (cv_puede_vista('metrica_comercial')) return 'router.php?view=metrica_comercial';
    return '';                                // sin ninguno de los dos: no hay panel que ofrecer
}

/** Botón «Panel» de métricas, vacío si el usuario no tiene ningún ámbito concedido. */
function cv_btn_panel_metricas(string $label = 'Panel'): string {
    $url = cv_panel_metricas_url();
    return $url === '' ? '' : cv_btn($url, 'layout-dashboard', $label, 'secondary');
}

/** Fila de tabla vacía. */
function cv_empty(int $colspan, string $msg = 'No hay resultados que coincidan con los filtros.', string $icon = 'search-x'): string {
    return '<tr><td colspan="' . $colspan . '" class="px-4 py-10 text-center text-secondary text-sm">
              <span class="w-12 h-12 mx-auto mb-2.5 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center">
                <i data-lucide="' . s($icon) . '" class="w-6 h-6 text-slate-500"></i>
              </span>' . s($msg) . '</td></tr>';
}

/**
 * Panel de integración entre módulos (regla §17 + nota final 3):
 * comprueba cv_module_active y muestra placeholder elegante si está inactivo.
 */
function cv_integration_panel(string $moduleSlug, string $icon, string $title, string $contentHtml, ?string $footerUrl = null, string $footerLabel = 'Ver todos'): string {
    $h = '<div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">';
    $h .= '<div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
             <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
               <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5 text-indigo-500"></i>' . s($title) . '</p>';
    if ($footerUrl !== null && cv_module_active($moduleSlug)) {
        $h .= '<a href="' . s($footerUrl) . '" hx-get="' . s($footerUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 class="text-[11px] text-indigo-600 hover:underline">' . s($footerLabel) . ' →</a>';
    }
    $h .= '</div>';
    if (!cv_module_active($moduleSlug)) {
        $h .= '<div class="px-3.5 py-4 text-center">
                 <i data-lucide="plug-zap" class="w-5 h-5 mx-auto mb-1 text-slate-500"></i>
                 <p class="text-[11.5px] text-secondary">El módulo <strong>' . s(cv_crm_modules()[$moduleSlug]['name'] ?? $moduleSlug) . '</strong> no está activo.</p>
                 <p class="text-[10.5px] text-slate-400 mt-0.5">Actívalo en Ajustes → Módulos para ver este panel.</p>
               </div>';
    } else {
        $h .= '<div class="p-3.5">' . $contentHtml . '</div>';
    }
    return $h . '</div>';
}

/** Campo de formulario con error inline (validación §5/§6). */
function cv_field_error(array $errors, string $key): string {
    return isset($errors[$key])
        ? '<p class="text-[11px] text-red-600 mt-1 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i>' . s($errors[$key]) . '</p>'
        : '';
}
function cv_input_cls(array $errors, string $key): string {
    // Piel: primitiva del core (caja de texto, escalón sm). El estado inválido conserva
    // el gancho cv-invalid para que el JS pueda marcar/limpiar el campo.
    return ui_field_classes('text', 'sm') . (isset($errors[$key]) ? ' cv-invalid' : '');
}
function cv_label(string $text, bool $required = false): string {
    return '<label class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
         . ($required ? ' <span class="text-red-500">*</span>' : '') . '</label>';
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón que en la suite gob_*): abre un
 * tour con backdrop + spotlight + tooltip "Paso X de N" sobre los botones y
 * secciones reales de la vista. $key identifica el array de pasos registrado
 * en JS con window.cvGuideSteps[$key] (cada vista vuelca su propio <script>
 * con los pasos justo antes de cv_guide_engine_js()).
 */
function cv_guide_button(string $key): string {
    return '<button type="button" onclick="cvGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Namespace propio (window.cvGuideSteps/cvGuideStart) para no
 * colisionar con el de otros módulos (gob_obras y el resto de la suite gob_*
 * usan su propio window.<ns>GuideSteps). Sin dependencias de Alpine: cada
 * paso es {sel, title, text} y si `sel` no está visible en el DOM el tooltip
 * cae centrado en vez de fallar.
 */
function cv_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="cv-guide-engine">
(function () {
  if (window.__cvGuideEngineInit) return; window.__cvGuideEngineInit = true;
  window.cvGuideSteps = window.cvGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'cv-guide-backdrop';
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
    // «Visible» = existe, se muestra Y ocupa algo. Varias anclas están en el DOM
    // pero vacías (avisos que rellena el JS), ocultas (barra de selección) o en
    // otra pestaña: sin la comprobación de tamaño, el recuadro se dibujaba sobre
    // lo que hubiera al lado y el texto no cuadraba con lo señalado.
    var target = step.sel ? document.querySelector(step.sel) : null;
    var rect = target ? target.getBoundingClientRect() : null;
    var visible = !!(target && target.offsetParent !== null && rect.width > 4 && rect.height > 4);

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

  window.cvGuideStart = function (key) {
    var steps = window.cvGuideSteps[key];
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
function cv_flash_toast($flash): string {
    if (!is_array($flash) || empty($flash['msg'])) return '';
    $type = ($flash['type'] ?? (($flash['ok'] ?? true) ? 'success' : 'error'));
    return '<script data-fragment-script="cv-flash">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}

/** Toast por parámetro GET (?saved=1 tras HX-Redirect). */
function cv_saved_toast(string $param = 'saved', string $msg = 'Guardado correctamente.'): string {
    if (empty($_GET[$param])) return '';
    return '<script data-fragment-script="cv-saved">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

/**
 * JS global del CRM (una vez por carga de página, HTMX-safe con guard):
 *  - cvConfirm(msg, cb) → modal de confirmación con nombre del registro (§4)
 *  - cvToast(msg, type)
 *  - cvPost(url, data, opts) → fetch POST FormData; JSON o recarga de región
 *  - selección múltiple genérica [data-cv-check-all] / .cv-row-check / #cv-bulk-bar
 *  - envío de formularios .go-ajax-form por fetch con manejo de errores
 */
function cv_shared_js(): string {
    // Marcador de versión: `window.CAPTACION_VERSION` en la consola del navegador
    // dice qué build del módulo se está sirviendo (sirve para descartar cachés o
    // copias antiguas cuando un fix «no aparece»).
    $version = defined('CV_VERSION') ? CV_VERSION : '?';
    // ── Guardián de la barra de direcciones ────────────────────────────────
    // El shell del core sirve la página con SU propia URL. Las pantallas
    // internas del módulo (ficha, formulario, Scrapeados…) se navegan por HTMX,
    // pero si su URL se queda escrita en la barra, al recargar (F5) el core no
    // sabe restaurarlas y te deja en el Dashboard. Aquí se guarda la URL con la
    // que el core sirvió la página y se restaura si algo la ha cambiado: la
    // navegación sigue igual, solo deja de dejar rastro que rompa el F5.
    // Cubre también la redirección tras guardar (HX-Location, que empuja la URL
    // por su cuenta y no se puede desactivar por atributo).
    $guard = <<<'JS'
<script data-fragment-script="cv-url-guard">
(function () {
  if (window.__cvUrlGuardInit) return;
  window.__cvUrlGuardInit = true;

  // Ruta con la que el shell sirve la aplicación. Se lee en la PRIMERA ejecución
  // del módulo, que ocurre mientras se inserta la respuesta: htmx todavía no ha
  // escrito nada en la barra, así que aquí siempre está la ruta buena del core.
  var base = window.location.pathname;

  // Pantallas internas: el shell no las sabe restaurar en una recarga y acaba
  // llevando al Dashboard, porque solo sirve como página completa las vistas
  // que son entrada de menú. En vez de borrarlas de la barra —que dejaba la
  // recarga a salvo pero rompía marcadores y enlaces compartidos—, se traducen
  // a su forma equivalente sobre `capt_panel`, que SÍ es entrada de menú y sabe
  // abrir la pantalla interna (ver el bloque `ir=`/`open=` de views/panel.php).
  //   …view=capt_ficha&id=12&tab=contactos → …view=capt_panel&ir=ficha&open=12&tab=contactos
  // Las dos vistas de ámbito del panel de métricas (`metrica_admin` y
  // `metrica_comercial`, con permiso propio) son internas igual que las
  // `capt_*`: entran en la misma traducción, con `ir=` = su propio id.
  var INTERNAS = /[?&]view=(capt_(?:ficha|form|archivo|dashboard|ranking|importar|scrapeados|config)|metrica_admin|metrica_comercial)\b/;

  function normalizar() {
    try {
      var m = INTERNAS.exec(window.location.href);
      if (!m) return;
      // `capt_ficha` → ir=ficha; `metrica_admin` → ir=metrica_admin.
      var pantalla = m[1].indexOf('capt_') === 0 ? m[1].slice(5) : m[1];
      var u = new URL(window.location.href);
      var id     = u.searchParams.get('id');
      var tab    = u.searchParams.get('tab');
      var bloque = u.searchParams.get('bloque');

      u.pathname = base;
      u.searchParams.set('view', 'capt_panel');
      u.searchParams.set('ir', pantalla);
      ['id', 'from', 'bloque', 'partial', 'action', 'ajax', 'saved'].forEach(function (k) {
        u.searchParams.delete(k);
      });
      if (id && /^\d+$/.test(id) && +id > 0) u.searchParams.set('open', id);
      else u.searchParams.delete('open');
      // La pestaña solo significa algo en la ficha, y el bloque en la
      // configuración; en el resto ensucian.
      if (tab && pantalla === 'ficha') u.searchParams.set('tab', tab);
      else u.searchParams.delete('tab');
      if (bloque && pantalla === 'config') u.searchParams.set('bloque', bloque);
      else u.searchParams.delete('bloque');

      history.replaceState(history.state, '', u.toString());
    } catch (e) {}
  }

  document.body.addEventListener('htmx:pushedIntoHistory', normalizar);
  document.body.addEventListener('htmx:replacedInHistory', normalizar);
  normalizar();
})();
</script>
JS;
    return '<script data-fragment-script="cv-version">window.CAPTACION_VERSION=' . json_encode($version) . ';</script>' . $guard . <<<'HTML'
<style>
/* Cabeceras de tabla del módulo: contraste garantizado sea cual sea el tema
   del core (los temas repintan thead; aquí fijamos fondo Y texto juntos). */
[data-module-root="captacion_vehiculos"] thead { background:#0f172a !important; }
[data-module-root="captacion_vehiculos"] thead th,
[data-module-root="captacion_vehiculos"] thead th a { color:rgba(255,255,255,.85) !important; }
[data-module-root="captacion_vehiculos"] thead th a:hover { color:#ffffff !important; }
[data-module-root="captacion_vehiculos"] thead th a > span { color:#a5b4fc !important; } /* flecha de orden */
/* Media de las tarjetas del panel: área de foto SIEMPRE 16/9 y uniforme; la
   imagen se recorta centrada (object-cover) sea del tamaño que sea. Inmune al
   Tailwind recortado de producción (block/aspect-video pueden no existir). */
[data-module-root="captacion_vehiculos"] .cv-card-media {
  display:block; width:100%; aspect-ratio:16/9; overflow:hidden; background:#f1f5f9;
}
@supports not (aspect-ratio: 16/9) {
  [data-module-root="captacion_vehiculos"] .cv-card-media { height:170px; }
}
[data-module-root="captacion_vehiculos"] .cv-card-media img {
  display:block; width:100%; height:100%; object-fit:cover; object-position:center;
}
[data-module-root="captacion_vehiculos"] .cv-card-media > span {
  display:flex; width:100%; height:100%; align-items:center; justify-content:center;
}
/* Tarjeta completa: columna a altura total de su fila del grid → todas iguales */
[data-module-root="captacion_vehiculos"] .cv-card { display:flex; flex-direction:column; height:100%; }
/* Cards (KPIs y tarjetas): borde definido + elevación al hover, estándar de los
   módulos core, fijado aquí para que ningún tema lave el borde. */
[data-module-root="captacion_vehiculos"] .cv-card,
[data-module-root="captacion_vehiculos"] .cv-kpi-card {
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
[data-module-root="captacion_vehiculos"] a.cv-kpi-card:hover,
[data-module-root="captacion_vehiculos"] .cv-card:hover {
  border-color:#4f46e5 !important;
  box-shadow:0 6px 16px rgba(79,70,229,.22);
  transform:translateY(-1px);
}
/* Campos de formulario: filo indigo definido y visible en todo momento,
   misma referencia visual que las cards del inventario. */
[data-module-root="captacion_vehiculos"] input:not([type=checkbox]):not([type=radio]):not([type=file]):not([type=hidden]),
[data-module-root="captacion_vehiculos"] select,
[data-module-root="captacion_vehiculos"] textarea {
  border:1px solid #6366f1 !important;
  background:#ffffff;
  box-shadow:0 1px 2px rgba(79,70,229,.08);
}
[data-module-root="captacion_vehiculos"] input:not([type=checkbox]):not([type=radio]):not([type=file]):not([type=hidden]):focus,
[data-module-root="captacion_vehiculos"] select:focus,
[data-module-root="captacion_vehiculos"] textarea:focus {
  border-color:#4f46e5 !important;
  box-shadow:0 0 0 3px rgba(99,102,241,.18);
  outline:none;
}
/* Los campos con error de validación conservan su filo rojo */
[data-module-root="captacion_vehiculos"] input.border-red-300, [data-module-root="captacion_vehiculos"] select.border-red-300,
[data-module-root="captacion_vehiculos"] textarea.border-red-300 { border-color:#fca5a5 !important; }
[data-module-root="captacion_vehiculos"] input.border-red-300:focus, [data-module-root="captacion_vehiculos"] select.border-red-300:focus,
[data-module-root="captacion_vehiculos"] textarea.border-red-300:focus {
  border-color:#f87171 !important; box-shadow:0 0 0 3px rgba(248,113,113,.18);
}
/* Popovers del módulo (menú Exportar, selector rápido de estado): se trasladan a
   <body> al abrirse (ver el controlador cv-pop más abajo), así que se estilizan
   por clase y NO cuelgan de ningún contenedor animado del shell. Fondo y
   opacidad con !important: las animaciones WAAPI del core (AutoAnimate / Motion
   One) dejaban el panel translúcido aunque su propio opacity fuera 1. */
.cv-pop-panel {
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
.cv-pop-panel[hidden] { display: none !important; }
/* El atributo `hidden` DEBE ganar dentro del módulo.
   Trampa de Tailwind: `display:none` del atributo hidden viene de la hoja del
   navegador y cualquier clase de utilidad de display (`flex`, `grid`,
   `inline-flex`…) la sobrescribe, porque una clase del autor pesa más. Los
   modales de la ficha son `hidden class="… flex …"`: al cerrarlos con
   `el.hidden = true` seguían viéndose y el botón Cancelar parecía no responder.
   Misma familia que el conflicto ya corregido en la barra de selección. */
[data-module-root="captacion_vehiculos"] [hidden],
[data-cv-modal][hidden],
[data-cv-pop-panel][hidden] { display: none !important; }
.cv-pop-panel * { opacity: 1; }
/* Popovers que NO se portalan (paletas de color de Configuración): al menos que
   nada del tema los lave — fondo y opacidad propios blindados. */
.cv-pop-solid {
  background: #ffffff !important;
  opacity: 1 !important;
  filter: none !important;
  backdrop-filter: none !important;
  mix-blend-mode: normal !important;
}
/* Scrollbars finos y discretos en los contenedores con scroll del módulo
   (tabla del panel, previsualización de importación, galería…). */
[data-module-root="captacion_vehiculos"] ::-webkit-scrollbar { width:5px; height:5px; }
[data-module-root="captacion_vehiculos"] ::-webkit-scrollbar-track { background:transparent; }
[data-module-root="captacion_vehiculos"] ::-webkit-scrollbar-thumb { background:#64748b; border-radius:9999px; }
[data-module-root="captacion_vehiculos"] ::-webkit-scrollbar-thumb:hover { background:#475569; }
@supports (-moz-appearance: none) {
  [data-module-root="captacion_vehiculos"] * { scrollbar-width:thin; scrollbar-color:#64748b transparent; }
}
</style>
<script data-fragment-script="cv-shared">
(function () {
  if (window.__cvSharedInit) return;
  window.__cvSharedInit = true;

  // Aquí vivía la mitigación del «handleSidebarRevalidate has already been
  // declared» del shell, que este módulo no provocaba. El core ya hace las dos
  // cosas que pedía: sus declaraciones de ámbito global son idempotentes
  // (`window.x = window.x || …`, admin.php) y htmx.config.refreshOnHistoryMiss
  // se decide una sola vez, también en admin.php. Un módulo no toca
  // configuración global de htmx.

  // ── Avisos del módulo ──────────────────────────────────────────────────────
  // Antes esto solo lanzaba el evento `cp-toast` al shell del core. Si el shell
  // no lo escucha (o la pantalla no monta su contenedor de avisos), NADA se ve:
  // ni los éxitos ni los errores. Efecto en producción: pulsar un botón y que
  // «no pase nada», aunque el servidor hubiera respondido con un error claro.
  // Ahora se avisa al shell y, si nadie pinta nada, el módulo pinta su propio
  // aviso. Nunca se pierde un mensaje.
  window.cvToast = function (msg, type) {
    type = type || 'success';
    var antes = document.querySelectorAll('[data-cv-toast], .toast, [data-toast], .cp-toast, #toast-container > *').length;
    try {
      window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type } }));
    } catch (e) {}
    setTimeout(function () {
      var ahora = document.querySelectorAll('[data-cv-toast], .toast, [data-toast], .cp-toast, #toast-container > *').length;
      if (ahora > antes) return;                 // el shell ya lo ha pintado
      cvToastPropio(msg, type);
    }, 120);
  };
  function cvToastPropio(msg, type) {
    var caja = document.getElementById('cv-toast-wrap');
    if (!caja) {
      caja = document.createElement('div');
      caja.id = 'cv-toast-wrap';
      caja.setAttribute('data-cv-toast-wrap', '');
      caja.style.cssText = 'position:fixed;right:16px;bottom:16px;display:flex;flex-direction:column;gap:8px;'
                         + 'z-index:2147483000;max-width:min(420px,90vw);pointer-events:none';
      document.body.appendChild(caja);
    }
    var colores = {
      success: ['#ecfdf5', '#a7f3d0', '#065f46', 'check-circle-2'],
      error:   ['#fef2f2', '#fecaca', '#991b1b', 'alert-circle'],
      warning: ['#fffbeb', '#fde68a', '#92400e', 'alert-triangle'],
      info:    ['#eff6ff', '#bfdbfe', '#1e40af', 'info']
    };
    var c = colores[type] || colores.info;
    var el = document.createElement('div');
    el.setAttribute('data-cv-toast', '');
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.style.cssText = 'pointer-events:auto;background:' + c[0] + ';border:1px solid ' + c[1] + ';color:' + c[2]
                     + ';border-radius:10px;padding:10px 12px;font-size:12.5px;line-height:1.35;font-weight:500;'
                     + 'box-shadow:0 8px 24px rgba(15,23,42,.14);display:flex;gap:8px;align-items:flex-start;'
                     + 'opacity:0;transform:translateY(6px);transition:opacity .18s,transform .18s';
    var texto = document.createElement('span');
    texto.style.cssText = 'flex:1;white-space:pre-line';
    texto.textContent = String(msg == null ? '' : msg);       // textContent: nunca inyecta HTML
    var cerrar = document.createElement('button');
    cerrar.type = 'button';
    cerrar.textContent = '×';
    cerrar.setAttribute('aria-label', 'Cerrar aviso');
    cerrar.style.cssText = 'background:none;border:0;color:inherit;font-size:16px;line-height:1;cursor:pointer;opacity:.6';
    cerrar.onclick = function () { quitar(); };
    el.appendChild(texto); el.appendChild(cerrar);
    caja.appendChild(el);
    requestAnimationFrame(function () { el.style.opacity = '1'; el.style.transform = 'translateY(0)'; });
    var t = setTimeout(quitar, type === 'error' ? 9000 : 4500);   // los errores se leen despacio
    function quitar() {
      clearTimeout(t);
      el.style.opacity = '0'; el.style.transform = 'translateY(6px)';
      setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 200);
    }
  }
  window.cvToastPropio = cvToastPropio;

  // Iconos Lucide: el shell del core solo los convierte en la carga inicial; tras
  // cada swap de HTMX (regiones parciales, navegación) los <i data-lucide> nuevos
  // quedarían invisibles. Re-convertimos aquí (idempotente: los SVG ya creados no se tocan).
  var cvIconsTries = 0;
  function cvIcons() {
    if (window.lucide && typeof lucide.createIcons === 'function') {
      try { lucide.createIcons(); } catch (e) {}
    } else if (cvIconsTries++ < 20) {
      setTimeout(cvIcons, 300); // lucide aún no cargado (script defer del shell)
    }
  }
  window.cvIcons = cvIcons;
  cvIcons();
  document.addEventListener('htmx:afterSwap', function () { cvIcons(); });
  document.addEventListener('htmx:oobAfterSwap', function () { cvIcons(); });

  // ── Calendario del core (CoreDatepicker / flatpickr) ───────────────────────
  // Causa raíz del fallo «escribo la fecha a mano y se pierde»: el shell monta
  // flatpickr sobre los campos de fecha pidiendo el idioma «es», y en las
  // instalaciones donde ese paquete de idioma no está cargado flatpickr lanza
  // «invalid locale es» y deja la inicialización a medias — lo tecleado se queda
  // en el campo visible pero NUNCA se sincroniza con el campo real que viaja en
  // el formulario, así que se guardaba vacío. Registrar aquí el idioma español
  // ANTES de que el core monte el calendario elimina el error de raíz. Es
  // idempotente y no toca nada si el idioma ya existe.
  function cvFlatpickrEs() {
    var fp = window.flatpickr;
    if (!fp || !fp.l10ns || fp.l10ns.es) return;
    var es = {
      weekdays: {
        shorthand: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'],
        longhand: ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
      },
      months: {
        shorthand: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
        longhand: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
      },
      ordinal: function () { return 'º'; },
      firstDayOfWeek: 1,
      rangeSeparator: ' a ',
      time_24hr: true
    };
    fp.l10ns.es = es;
    try { if (fp.localize && fp.l10ns.default) fp.localize(es); } catch (e) {}
  }
  cvFlatpickrEs();
  // flatpickr puede cargar en diferido (CRMAssetLoader): reintentar un rato.
  var cvFpTries = 0;
  var cvFpTimer = setInterval(function () {
    cvFlatpickrEs();
    if ((window.flatpickr && flatpickr.l10ns && flatpickr.l10ns.es) || cvFpTries++ > 40) clearInterval(cvFpTimer);
  }, 250);
  document.addEventListener('htmx:afterSwap', cvFlatpickrEs);

  // Rescate del valor tecleado sobre un calendario del core.
  //
  // Con el idioma ya registrado, flatpickr arranca bien, pero al escribir la
  // fecha a mano su propio blur la re-parsea con SU formato configurado y, si
  // no la entiende, REVIERTE al valor anterior en silencio (el síntoma pasó de
  // «se guarda vacío» a «vuelve al original»). Este manejador corre en fase de
  // captura —antes que el blur de flatpickr— y aplica él mismo la fecha
  // tecleada si es válida, tanto si el campo con calendario es el propio input
  // como si es el campo visible (altInput) de otro. Acepta 20/11/2026,
  // 20-11-2026, 20.11.2026 y 2026-11-20.
  function cvFechaTecleada(txt) {
    txt = String(txt || '').trim();
    var m = txt.match(/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/);
    if (m) {
      var d = new Date(+m[3], +m[2] - 1, +m[1]);
      return (d.getFullYear() === +m[3] && d.getMonth() === +m[2] - 1 && d.getDate() === +m[1]) ? d : null;
    }
    m = txt.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (m) {
      var d2 = new Date(+m[1], +m[2] - 1, +m[3]);
      return (d2.getFullYear() === +m[1] && d2.getMonth() === +m[2] - 1 && d2.getDate() === +m[3]) ? d2 : null;
    }
    return null;
  }
  function cvFpDe(el) {
    if (el._flatpickr) return el._flatpickr;                    // calendario sobre el propio campo
    var caja = el.parentElement && el.parentElement.parentElement ? el.parentElement.parentElement : el.parentElement;
    if (!caja || !caja.querySelectorAll) return null;
    var candidatos = caja.querySelectorAll('input');
    for (var i = 0; i < candidatos.length; i++) {
      var fp = candidatos[i]._flatpickr;
      if (fp && fp.altInput === el) return fp;                  // el es el campo visible de otro
    }
    return null;
  }
  document.addEventListener('focusout', function (e) {
    var el = e.target;
    if (!el || el.tagName !== 'INPUT' || !el.closest) return;
    if (!el.closest('[data-module-root="captacion_vehiculos"]')) return;
    var fp = cvFpDe(el);
    if (!fp) return;
    var d = cvFechaTecleada(el.value);
    if (!d) return;                                             // ilegible: que actúe la validación normal
    var actual = fp.selectedDates && fp.selectedDates[0] ? fp.selectedDates[0] : null;
    if (actual && actual.getFullYear() === d.getFullYear()
        && actual.getMonth() === d.getMonth() && actual.getDate() === d.getDate()) return;  // sin cambio real
    try { fp.setDate(d, true); } catch (err) {
      var iso = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
      fp.input.value = iso;
      fp.input.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }, true);

  // ── Popovers del módulo (sin Alpine, con portal a <body>) ─────────────────
  // Marcado: .cv-pop > [data-cv-pop-btn] + [data-cv-pop-panel hidden].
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
      var caja  = btn.closest('.cv-pop');
      var panel = caja && caja.querySelector('[data-cv-pop-panel]');
      if (!panel) return;
      var ancla = document.createComment('cv-pop');       // marca su hueco original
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
      var btn = t.closest('[data-cv-pop-btn]');
      if (btn) {
        e.preventDefault();
        if (abierto && abierto.btn === btn) cerrar(); else abrir(btn);
        return;
      }
      if (abierto && !t.closest('[data-cv-pop-panel]')) cerrar();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrar(); });
    window.addEventListener('resize', colocar);
    window.addEventListener('scroll', colocar, true);
    // Al enviar el formulario (target=_blank) y ante cualquier swap de HTMX, se
    // cierra: si no, el panel quedaría huérfano colgando de <body>.
    document.addEventListener('submit', function (e) {
      var t = e.target;
      if (abierto && t && typeof t.closest === 'function' && t.closest('[data-cv-pop-panel]')) setTimeout(cerrar, 0);
    });
    document.body.addEventListener('htmx:beforeSwap', cerrar);
    window.cvPopClose = cerrar;
  })();

  // Modal de confirmación (destructivas §4): crea overlay una sola vez
  window.cvConfirm = function (msg, onOk, opts) {
    opts = opts || {};
    var old = document.getElementById('cv-confirm-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'cv-confirm-overlay';
    ov.className = 'fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4';
    ov.innerHTML =
      '<div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">' +
      '<div class="flex items-start gap-3">' +
      '<span class="w-9 h-9 rounded-full ' + (opts.danger === false ? 'bg-indigo-50' : 'bg-red-50') + ' flex items-center justify-center shrink-0">' +
      '<svg class="w-4.5 h-4.5 ' + (opts.danger === false ? 'text-indigo-600' : 'text-red-600') + '" style="width:18px;height:18px" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></span>' +
      '<div class="flex-1"><p class="text-[13.5px] font-semibold text-slate-900">' + (opts.title || '¿Confirmar acción?') + '</p>' +
      '<p class="text-[12.5px] text-slate-500 mt-1 leading-snug">' + msg + '</p></div></div>' +
      '<div class="flex justify-end gap-2 mt-4">' +
      '<button type="button" data-cv-cancel class="px-3 py-1.5 rounded-lg border border-slate-300 text-[12.5px] font-medium text-slate-600 hover:bg-slate-50">Cancelar</button>' +
      '<button type="button" data-cv-ok class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white ' + (opts.danger === false ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-red-600 hover:bg-red-500') + '">' + (opts.okLabel || 'Sí, continuar') + '</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    ov.querySelector('[data-cv-cancel]').onclick = function () { ov.remove(); };
    ov.addEventListener('click', function (e) { if (e.target === ov) ov.remove(); });
    ov.querySelector('[data-cv-ok]').onclick = function () { ov.remove(); onOk(); };
  };

  // ── Pop-up de teléfono ya registrado (1.5.9) ──────────────────────────────
  // Aviso BLOQUEANTE y compartido por los tres caminos por los que se puede
  // colar un duplicado: la bandeja Scrapeados («Pasar a captación» y
  // «Asignar»), el alta de captación (paso previo y comprobación en vivo) y el
  // paso a Clientes desde la ficha. Hasta ahora el aviso era pasivo —un chip
  // rojo en la fila y un KPI—, así que el usuario asignaba sin verlo y acababa
  // con dos comerciales trabajando el mismo propietario.
  //
  //   info      objeto (o array de objetos) con el detalle aplanado que
  //             devuelve la acción `telefono_check`: telefono, comercial,
  //             desde, estado_label, vehiculo, matricula, plataforma_label,
  //             ultimo_contacto, ficha_url, nivel, en_bandeja, cliente.
  //   opciones  { titulo, intro, permitirContinuar, okLabel, onContinuar,
  //               onCancelar, verFicha:false }
  //
  // Mismo patrón que cvConfirm: overlay creado al vuelo, cierre por Escape y
  // por clic fuera, z-index INLINE (el Tailwind del core no trae z-50) y sin
  // Alpine. La lista se pinta entera: si el teléfono coincide con varias
  // captaciones, se ven todas.
  window.cvDupPopup = function (info, opciones) {
    opciones = opciones || {};
    var lista = Object.prototype.toString.call(info) === '[object Array]'
      ? info.slice() : (info ? [info] : []);
    lista = lista.filter(function (x) { return x && (x.registrado !== false); });
    if (!lista.length) { if (opciones.onContinuar) opciones.onContinuar(); return null; }

    function esc(v) {
      return String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function dato(etiqueta, valor, fuerte) {
      var v = (valor === null || valor === undefined || valor === '') ? '—' : valor;
      return '<div style="min-width:0">' +
             '<span style="display:block;font-size:10.5px;text-transform:uppercase;letter-spacing:.03em;color:#b91c1c">' + esc(etiqueta) + '</span>' +
             '<span style="display:block;font-size:12.5px;color:#7f1d1d;' + (fuerte ? 'font-weight:700' : 'font-weight:500') + '">' + esc(v) + '</span>' +
             '</div>';
    }

    var primeraUrl = '';
    var tarjetas = lista.map(function (d) {
      d = d || {};
      var url = d.ficha_url || (d.cliente && d.cliente.url) || '';
      if (!primeraUrl && url) primeraUrl = url;
      var quien = (d.comercial && String(d.comercial).trim() !== '') ? d.comercial
                : (d.comercial_label && String(d.comercial_label).trim() !== '') ? d.comercial_label
                : (d.en_bandeja ? 'Nadie todavía (está en la bandeja de Scrapeados)' : 'Sin asignar');
      var cab = (d.telefono || d.tel || '') !== ''
        ? 'Teléfono ' + esc(d.telefono || d.tel) : 'Coincidencia';
      var h = '<div style="border:1px solid #fecaca;background:#fff1f2;border-radius:10px;padding:10px 12px;margin-top:8px">' +
        '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">' +
          '<span style="font-size:13px;font-weight:800;color:#991b1b">' + cab + '</span>' +
          (d.nivel_label ? '<span style="font-size:10.5px;font-weight:700;color:#991b1b;background:#fee2e2;border:1px solid #fecaca;border-radius:999px;padding:1px 8px">' + esc(d.nivel_label) + '</span>' : '') +
        '</div>' +
        '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;margin-top:8px">' +
          dato('Lo gestiona', quien, true) +
          dato('Desde', d.desde || d.desde_label) +
          dato('Estado', d.estado_label) +
          dato('Vehículo', (d.vehiculo || '') + ((d.matricula || '') !== '' ? ' · ' + d.matricula : '')) +
          dato('Plataforma', d.plataforma_label) +
          dato('Último contacto', d.ultimo_contacto) +
        '</div>';
      if (d.cliente && d.cliente.nombre) {
        h += '<p style="margin-top:8px;font-size:12px;color:#7f1d1d">También está en <strong>Clientes</strong> como ' +
             esc(d.cliente.nombre) + '.</p>';
      }
      if (url) {
        h += '<div style="margin-top:8px"><button type="button" data-cv-dup-ir="' + esc(url) + '" ' +
             'style="font-size:11.5px;font-weight:700;color:#4f46e5;background:none;border:0;padding:0;cursor:pointer;text-decoration:underline">Abrir esta ficha</button></div>';
      }
      return h + '</div>';
    }).join('');

    var old = document.getElementById('cv-dup-popup-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'cv-dup-popup-overlay';
    ov.setAttribute('data-cv-dup-popup', '1');
    ov.style.cssText = 'position:fixed;inset:0;z-index:900;background:rgba(15,23,42,.55);display:flex;align-items:center;justify-content:center;padding:16px';
    ov.innerHTML =
      '<div role="dialog" aria-modal="true" style="background:#fff;border:2px solid #ef4444;border-radius:14px;box-shadow:0 20px 45px rgba(0,0,0,.28);max-width:560px;width:100%;max-height:88vh;overflow:auto">' +
        '<div style="display:flex;align-items:flex-start;gap:10px;padding:16px 16px 0 16px">' +
          '<span style="width:38px;height:38px;border-radius:999px;background:#fee2e2;display:flex;align-items:center;justify-content:center;flex:0 0 auto">' +
            '<svg style="width:20px;height:20px;color:#dc2626" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></span>' +
          '<div style="min-width:0;flex:1">' +
            '<p style="font-size:15px;font-weight:800;color:#991b1b;margin:0">' + esc(opciones.titulo || 'Este teléfono YA está registrado') + '</p>' +
            '<p style="font-size:12.5px;color:#b91c1c;margin:4px 0 0 0;line-height:1.35">' +
              esc(opciones.intro || (lista.length === 1
                ? 'Ya hay una captación con ese número en el sistema. Revisa quién la lleva antes de seguir.'
                : 'Hay ' + lista.length + ' coincidencias con esos números. Revisa quién las lleva antes de seguir.')) +
            '</p>' +
          '</div>' +
        '</div>' +
        '<div style="padding:4px 16px 0 16px">' + tarjetas + '</div>' +
        '<div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;padding:14px 16px 16px 16px">' +
          (primeraUrl && opciones.verFicha !== false
            ? '<button type="button" data-cv-dup-ver style="padding:8px 12px;border-radius:9px;border:1px solid #c7d2fe;background:#eef2ff;color:#4338ca;font-size:12.5px;font-weight:700;cursor:pointer;min-height:40px">Ver ficha existente</button>'
            : '') +
          (opciones.permitirContinuar
            ? '<button type="button" data-cv-dup-seguir style="padding:8px 12px;border-radius:9px;border:1px solid #fca5a5;background:#fff;color:#b91c1c;font-size:12.5px;font-weight:700;cursor:pointer;min-height:40px">' + esc(opciones.okLabel || 'Continuar de todas formas') + '</button>'
            : '') +
          '<button type="button" data-cv-dup-cancelar style="padding:8px 12px;border-radius:9px;border:1px solid #cbd5e1;background:#fff;color:#334155;font-size:12.5px;font-weight:700;cursor:pointer;min-height:40px">Cancelar</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(ov);

    function cerrar() {
      document.removeEventListener('keydown', onEsc);
      if (ov.parentNode) ov.parentNode.removeChild(ov);
    }
    function onEsc(e) { if (e.key === 'Escape') { cerrar(); if (opciones.onCancelar) opciones.onCancelar(); } }
    document.addEventListener('keydown', onEsc);
    ov.addEventListener('click', function (e) {
      if (e.target === ov) { cerrar(); if (opciones.onCancelar) opciones.onCancelar(); }
    });
    function abrir(url) {
      cerrar();
      if (!url) return;
      if (url.indexOf('router.php') === 0 && window.htmx) {
        htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
      } else {
        window.location.href = url;
      }
    }
    ov.querySelector('[data-cv-dup-cancelar]').onclick = function () {
      cerrar(); if (opciones.onCancelar) opciones.onCancelar();
    };
    var bSeguir = ov.querySelector('[data-cv-dup-seguir]');
    if (bSeguir) bSeguir.onclick = function () { cerrar(); if (opciones.onContinuar) opciones.onContinuar(); };
    var bVer = ov.querySelector('[data-cv-dup-ver]');
    if (bVer) bVer.onclick = function () { abrir(primeraUrl); };
    Array.prototype.slice.call(ov.querySelectorAll('[data-cv-dup-ir]')).forEach(function (b) {
      b.onclick = function () { abrir(b.getAttribute('data-cv-dup-ir')); };
    });
    return ov;
  };

  // Consulta `telefono_check` y, si algún número está registrado, enseña el
  // pop-up; si están todos libres, sigue directamente. Atajo para que los tres
  // puntos de entrada no repitan la misma llamada.
  //
  // `tels` admite cadenas ('600112233') u objetos {tel, excluir_id}: la bandeja
  // de Scrapeados necesita excluir la propia fila que se está asignando (si no,
  // el teléfono coincidiría consigo mismo y avisaría siempre).
  window.cvDupComprobarTels = function (tels, opciones, alSeguir) {
    opciones = opciones || {};
    var limpios = [], excluir = [], hayExcluir = false;
    (tels || []).forEach(function (t) {
      var val = (t && typeof t === 'object') ? t.tel : t;
      var ex  = (t && typeof t === 'object') ? (parseInt(t.excluir_id, 10) || 0) : 0;
      val = String(val === null || val === undefined ? '' : val).trim();
      if (val.replace(/\D/g, '').length < 6) return;
      limpios.push(val);
      excluir.push(ex);
      if (ex > 0) hayExcluir = true;
    });
    if (!limpios.length) { alSeguir(); return; }
    var datos = { tels: limpios };
    if (hayExcluir) datos.excluir = excluir;
    if (opciones.excluirId) datos.excluir_id = opciones.excluirId;
    window.cvPost('router.php?view=capt_panel&action=telefono_check', datos, function (j) {
      // Sin lista de resultados no se puede afirmar nada; aquí el criterio es
      // no bloquear el trabajo por un fallo de red (a diferencia del alta, este
      // aviso es informativo y el servidor revalida igual al guardar).
      if (!j || j.ok === false || !Array.isArray(j.resultados)) { alSeguir(); return; }
      var reg = j.resultados.filter(function (r) { return r && r.registrado; });
      if (!reg.length) { alSeguir(); return; }
      window.cvDupPopup(reg, {
        titulo: opciones.titulo,
        intro: opciones.intro,
        permitirContinuar: opciones.permitirContinuar !== false,
        okLabel: opciones.okLabel,
        onContinuar: alSeguir,
        onCancelar: opciones.onCancelar
      });
    }, { onFail: alSeguir });                     // sin respuesta: seguir, no dejar el flujo colgado
  };

  // Abre el aviso de «teléfono ya registrado» de una captación concreta: el
  // chip rojo `cv_dup_chip()` de cualquier vista del módulo entra por aquí, de
  // modo que el usuario ve siempre el MISMO pop-up con el mismo detalle.
  // `excluir_id` es imprescindible: sin él la captación coincidiría consigo
  // misma y el aviso saldría siempre.
  window.cvDupVer = function (id, tels) {
    var lista = (tels || []).map(function (t) { return { tel: t, excluir_id: id }; });
    if (!lista.length || !window.cvDupComprobarTels) return;
    window.cvDupComprobarTels(lista, {
      permitirContinuar: false,
      intro: 'Este número ya está en el sistema en otra captación o en un cliente del CRM. Revisa quién lo lleva antes de trabajarlo.'
    }, function () {});   // sin coincidencias (o sin respuesta): no se muestra nada
  };

  // Lee la respuesta de una acción venga como venga. El core de producción no
  // siempre devuelve JSON limpio: según la pantalla re-renderiza la vista y el
  // resultado de la acción viaja dentro del HTML. Se intenta, en orden:
  //   1) JSON puro (el caso normal);
  //   2) sobre <!--CVJSON:{…}--> que emite cv_action_respond() cuando el core
  //      ya había volcado salida y no podía mandar cabeceras JSON;
  //   3) JSON pegado al principio o al final del HTML (acción que respondió con
  //      las cabeceras ya enviadas);
  //   4) el flash cp-toast del core → {ok, msg};
  //   5) fragmento de vista del propio módulo sin flash: la acción corrió y no
  //      tenía nada que decir (p. ej. el borrador automático) → {ok:true}.
  // Busca un objeto JSON `{"ok":…}` incrustado en un texto y lo devuelve
  // parseado (o null). Recorta contando llaves y saltando cadenas y escapes.
  function cvJsonIncrustado(t) {
    var re = /\{\s*"ok"\s*:/g, m;
    while ((m = re.exec(t)) !== null) {
      var i = m.index, nivel = 0, enCadena = false, escape = false;
      for (var p = i; p < t.length; p++) {
        var c = t.charAt(p);
        if (enCadena) {
          if (escape) escape = false;
          else if (c === '\\') escape = true;
          else if (c === '"') enCadena = false;
          continue;
        }
        if (c === '"') { enCadena = true; continue; }
        if (c === '{') nivel++;
        else if (c === '}') {
          nivel--;
          if (nivel === 0) {
            try { return JSON.parse(t.slice(i, p + 1)); } catch (e) {}
            break;
          }
        }
      }
    }
    return null;
  }

  function cvLeerRespuesta(txt) {
    var t = (txt || '').trim();
    if (!t) return null;
    try { return JSON.parse(t); } catch (e) {}

    var m = t.match(/<!--CVJSON:([\s\S]*?)-->/);
    if (m) { try { return JSON.parse(m[1]); } catch (e) {} }

    // JSON suelto pegado al HTML (acción que respondió con las cabeceras ya
    // enviadas): se localiza por su apertura y se recorta contando llaves,
    // ignorando las que vayan dentro de cadenas.
    var suelto = cvJsonIncrustado(t);
    if (suelto) return suelto;

    var f = t.match(/cp-toast",\{detail:\{msg:(".*?"),type:("[a-z]+")\}\}/);
    if (f) { try { return { ok: JSON.parse(f[2]) !== 'error', msg: JSON.parse(f[1]), _flashHtml: true }; } catch (e) {} }

    // El core devolvió una vista del módulo re-renderizada y sin toast. La
    // acción probablemente corrió, pero NO hay datos que leer, así que esto no
    // es una respuesta: se marca como tal y decide quien llamó.
    //
    // ⚠️ Nunca tratarlo como `{ok:true}` a secas: una acción de CONSULTA sin
    // datos parecería «no hay nada» — el control de duplicados llegó a decir
    // «Libre: nadie lo está trabajando» sobre un teléfono que sí existía, que
    // es justo el fallo que ese control debe impedir. Solo `opts.aceptaVistaHtml`
    // (procesos de fondo sin resultado, como el borrador) lo da por bueno.
    if (/data-module-root="captacion_vehiculos"|data-fragment-script="cv-version"/.test(t)) {
      return { _viewHtml: true, _sinDatos: true };
    }
    return null;
  }

  // POST helper: siempre pide JSON, por tres vías a la vez (cabecera Accept,
  // X-Requested-With y `ajax=1` en la URL) porque no todas sobreviven al camino
  // hasta la acción. Opciones: `silent` calla los toasts (procesos de fondo),
  // `aceptaVistaHtml` da por buena una respuesta sin datos (solo para acciones
  // cuyo resultado no se lee), y `onFail` avisa de los fallos sin respuesta.
  window.cvPost = function (url, data, cb, opts) {
    opts = opts || {};
    if (url.indexOf('ajax=1') === -1) url += (url.indexOf('?') === -1 ? '?' : '&') + 'ajax=1';
    var fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.keys(data || {}).forEach(function (k) {
      if (Array.isArray(data[k])) data[k].forEach(function (v) { fd.append(k + '[]', v); });
      else fd.append(k, data[k]);
    });
    return fetch(url, {
      method: 'POST',
      body: fd,
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (r) {
        return r.text().then(function (txt) {
          var j = cvLeerRespuesta(txt);
          if (j && j._sinDatos && !opts.aceptaVistaHtml) {
            // El servidor contestó con la pantalla, no con el resultado. Para
            // quien espera datos esto es un fallo, no un «no hay nada».
            throw new Error('El servidor no ha devuelto el resultado de la acción (respondió con la pantalla). '
              + 'Vuelve a intentarlo; si sigue igual, recarga la página.');
          }
          if (j && j._sinDatos) j.ok = true;             // proceso de fondo: basta con que corriera
          if (!j) {
            var preview = (txt || '').replace(/\s+/g, ' ').trim().slice(0, 300);
            throw new Error('HTTP ' + r.status + (r.ok ? '' : ' (' + r.statusText + ')') + ' — respuesta no JSON: ' + (preview || '(vacía)'));
          }
          if (!r.ok && j.ok === undefined) j.ok = false;
          return j;
        });
      })
      .then(function (j) {
        if (j && j.msg && !opts.silent) cvToast(j.msg, j.ok === false ? 'error' : 'success');
        if (cb) cb(j);
        return j;
      })
      .catch(function (err) {
        // Si la página se está yendo (recarga, navegación, cierre), el navegador
        // cancela las peticiones en vuelo y `fetch` rechaza con «Failed to
        // fetch». No es un fallo: no hay que asustar con un aviso que además
        // desaparece con la propia navegación.
        if (window.__cvSaliendo) return;

        console.error('cvPost error en ' + url, err);
        // `opts.onFail`: el callback normal solo corre cuando hay respuesta; esto
        // permite a quien llama reaccionar al fallo (p. ej. refrescar la pantalla
        // para ver cómo ha quedado de verdad).
        if (opts.onFail) { try { opts.onFail(err); } catch (e) {} }
        if (opts.silent) return;

        // «Failed to fetch» / «NetworkError» / «Load failed» (Safari) = la
        // petición NO llegó a completarse: conexión cortada, servidor que cierra
        // sin responder o página recargándose. Como puede haber llegado al
        // servidor A MEDIAS, no se reintenta sola —repetir a ciegas un cambio de
        // estado o un borrado es peor que no hacer nada— y se le dice al usuario
        // qué hacer.
        if (cvEsFalloDeRed(err)) {
          cvToast('Se ha perdido la conexión con el servidor y la acción no ha llegado a confirmarse. '
            + 'Recarga la pantalla para ver cómo ha quedado antes de repetirla.', 'error');
          return;
        }
        cvToast((err && err.message) ? err.message : 'Error de red o respuesta inválida.', 'error');
      });
  };

  function cvEsFalloDeRed(err) {
    if (!err) return false;
    if (err.name === 'AbortError') return true;
    var m = String(err.message || '');
    return (typeof TypeError !== 'undefined' && err instanceof TypeError)
      || /failed to fetch|networkerror|load failed|network request failed/i.test(m);
  }

  // La página se va: a partir de aquí, cualquier petición cancelada es normal.
  window.addEventListener('pagehide', function () { window.__cvSaliendo = true; });
  window.addEventListener('beforeunload', function () { window.__cvSaliendo = true; });

  function cvCurrentFragmentUrl() {
    var params = new URLSearchParams(window.location.search || '');
    params.delete('action'); params.delete('partial');
    return params.get('view') ? 'router.php?' + params.toString() : '';
  }

  // Recarga una región partial sin solicitar el shell admin.php.
  window.cvReload = function (sel) {
    var el = document.querySelector(sel);
    var url = el && el.getAttribute('data-url') ? el.getAttribute('data-url') : cvCurrentFragmentUrl();
    if (!url || !window.htmx) return false;
    htmx.ajax('GET', url, { target: el ? sel : '#main-content', swap: el ? 'outerHTML' : 'innerHTML' });
    return true;
  };

  // Selección múltiple genérica (delegación en document: sobrevive a HTMX)
  function updateBulkBar(root) {
    var bar = document.getElementById('cv-bulk-bar');
    if (!bar) return;
    var checks = document.querySelectorAll('.cv-row-check:checked');
    bar.classList.toggle('hidden', checks.length === 0);
    var count = document.getElementById('cv-bulk-count');
    if (count) count.textContent = checks.length;
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-cv-check-all]')) {
      document.querySelectorAll('.cv-row-check').forEach(function (c) { c.checked = e.target.checked; });
      updateBulkBar();
    } else if (e.target.matches('.cv-row-check')) {
      updateBulkBar();
    }
  });
  window.cvSelectedIds = function () {
    return Array.from(document.querySelectorAll('.cv-row-check:checked')).map(function (c) { return c.value; });
  };
})();
</script>
HTML;
}
