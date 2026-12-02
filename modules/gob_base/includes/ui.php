<?php
/**
 * NEX Obras (suite gob_*) · Componentes de UI compartidos.
 * Badges, KPIs clicables, chips de filtros, cabeceras ordenables, paginación,
 * tabs, paneles de integración entre módulos, estados vacíos y el bloque JS
 * global (confirmaciones, toasts, selección múltiple) HTMX-safe.
 * Todos devuelven string HTML — las vistas hacen echo.
 */

require_once __DIR__ . '/../lib.php'; // lib de la suite (autocontenida)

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
function gob_color_classes(string $token): array {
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

/** Badge de estado desde un catálogo gob_*_statuses(): gob_badge(gob_policy_statuses(), 'activa') */
/** Token de color del catálogo → tono semántico de ui_badge_classes(). */
function gob_badge_tone(string $token): string {
    return match (true) {
        in_array($token, ['emerald', 'green', 'teal', 'lime'], true) => 'success',
        in_array($token, ['red', 'rose'], true) => 'danger',
        in_array($token, ['amber', 'orange', 'yellow'], true) => 'warning',
        in_array($token, ['violet', 'purple', 'fuchsia', 'pink'], true) => 'special',
        in_array($token, ['blue', 'sky', 'indigo', 'cyan'], true) => 'info',
        default => 'neutral',
    };
}

function gob_badge(array $catalog, ?string $key): string {
    $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
    // Piel: insignia del core por TONO semántico (el token de color del catálogo se traduce a
    // success/info/warning/danger/special/neutral); el punto hereda el color del tono (bg-current).
    return '<span class="' . s(ui_badge_classes(gob_badge_tone((string) ($m['color'] ?? 'slate')), 'soft', 'sm')) . ' inline-flex items-center gap-1.5 whitespace-nowrap">'
         . '<span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span>' . s($m['label']) . '</span>';
}

/** Chip de tipo de obra con su icono Lucide (regla UI global §3). */
function gob_type_chip(?string $type): string {
    return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[11px] font-medium text-slate-700 whitespace-nowrap">'
         . '<i data-lucide="' . s(gob_type_icon($type)) . '" class="w-3.5 h-3.5 text-indigo-500"></i>'
         . s(gob_type_label($type)) . '</span>';
}

/** Chip cuenta atrás de vencimiento (verde >60d · naranja 30-60 · rojo <30). */
function gob_countdown_chip(?string $endDate): string {
    $d = gob_days_until($endDate);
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
function gob_avatar(string $name, string $size = 'w-7 h-7'): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $ini = strtoupper(substr($parts[0] ?? '?', 0, 1) . substr($parts[1] ?? '', 0, 1));
    $hues = ['bg-indigo-500', 'bg-emerald-500', 'bg-orange-500', 'bg-sky-500', 'bg-purple-500', 'bg-rose-500'];
    $bg = $hues[crc32($name) % count($hues)];
    return '<span class="' . $size . ' rounded-full ' . $bg . ' text-white text-[10px] font-bold inline-flex items-center justify-center shrink-0" title="' . s($name) . '">' . s($ini) . '</span>';
}

/**
 * URL NAVEGABLE del shell staff a partir de la URL de fragmento del módulo.
 * `router.php?view=…` sirve el FRAGMENTO (lo pide htmx); el shell del core sirve
 * la página completa en `admin.php?view=…`. Si un <a> deja `router.php` en el
 * href (o lo empuja con hx-push-url), una navegación real —clic con el boost del
 * core interceptando, recarga, botón atrás, abrir en pestaña nueva— entra por
 * router.php sin shell y el core devuelve al usuario al Panel/Dashboard.
 * Regla: href/hx-push-url → admin.php · hx-get/hx-post → router.php.
 */
function gob_admin_url(string $url): string {
    if (strncmp($url, 'router.php?', 11) !== 0) return $url;
    // Acciones, descargas y endpoints públicos SIEMPRE entran por router.php:
    // no los sirve el shell y admin.php no los resolvería.
    if (preg_match('/[?&](action|public|public_alias|partial)=/', $url)) return $url;
    return 'admin.php?' . substr($url, 11);
}

/**
 * Atributos de un enlace de navegación del shell (href navegable + fragmento htmx).
 * $push: empuja la URL de admin.php (no la de router.php) al historial.
 */
function gob_nav_attrs(string $routerUrl, string $target = '#main-content', string $swap = 'innerHTML', bool $push = true): string {
    return ' href="' . s(gob_admin_url($routerUrl)) . '"'
         . ' hx-get="' . s($routerUrl) . '"'
         . ' hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"'
         . ($push ? ' hx-push-url="' . s(gob_admin_url($routerUrl)) . '"' : '');
}

/**
 * Cabecera de página del módulo: título + subtítulo + botones de acción.
 * $backUrl añade el breadcrumb "← Volver" (regla UI global §11).
 */
function gob_page_header(string $icon, string $title, string $subtitle = '', string $actionsHtml = '', ?string $backUrl = null, string $backLabel = 'Volver'): string {
    $backHtml = '';
    if ($backUrl !== null) {
        $backHtml = '<a' . gob_nav_attrs($backUrl) . ' class="inline-flex items-center gap-1 text-[12px] text-secondary hover:text-indigo-600">'
            . '<i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> ' . s($backLabel) . '</a>';
    }
    ob_start();
    $moduleHeroKey = 'default';
    $moduleHeroTitle = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
    $moduleHeroDescription = html_entity_decode(strip_tags($subtitle), ENT_QUOTES, 'UTF-8');
    $moduleHeroActionsHtml = $backHtml . $actionsHtml;
    $moduleHeroPartial = __DIR__ . '/../../../views/partials/module_hero.php';
    if (is_file($moduleHeroPartial)) {
        include $moduleHeroPartial;
    } else {
        // Sin el parcial del core (preview standalone): cabecera equivalente.
        echo '<div class="flex flex-wrap items-start justify-between gap-3 mb-4"><div><h1 class="text-xl font-bold text-slate-900">' . s($moduleHeroTitle) . '</h1>'
           . ($moduleHeroDescription !== '' ? '<p class="text-sm text-slate-500 mt-0.5">' . s($moduleHeroDescription) . '</p>' : '')
           . '</div><div class="flex flex-wrap items-center gap-2">' . $moduleHeroActionsHtml . '</div></div>';
    }
    return (string) ob_get_clean();
}

/** Botón primario / secundario homogéneos. */
function gob_btn(string $href, string $icon, string $label, string $variant = 'primary', bool $htmx = true): string {
    // Piel: primitiva del core (variantes primary|secondary|danger|ghost, escalón sm = 32px).
    $cls = ui_button_classes(in_array($variant, ['primary', 'danger', 'ghost'], true) ? $variant : 'secondary', 'sm');
    // Sin htmx el enlace es una descarga/PDF/endpoint público: href tal cual.
    $attrs = $htmx ? gob_nav_attrs($href) : ' href="' . s($href) . '"';
    return '<a' . $attrs . ' class="' . s($cls) . ' inline-flex">
              <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5"></i>' . s($label) . '</a>';
}

/**
 * Botón de ENVÍO de formulario (<button type="submit">), no un enlace.
 * Ojo: gob_btn() es un <a> de navegación (href, icon, label) — usarlo como
 * botón de submit produce un enlace hx-get a una URL inexistente (404).
 * $id permite que el JS de la vista cambie la etiqueta (crear ↔ editar).
 */
function gob_submit(string $label, string $icon = 'save', string $id = '', string $variant = 'primary'): string {
    $cls = ui_button_classes(in_array($variant, ['primary', 'danger', 'ghost'], true) ? $variant : 'secondary', 'sm');
    return '<button type="submit"' . ($id !== '' ? ' id="' . s($id) . '"' : '')
         . ' class="' . s($cls) . ' inline-flex">
              <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5"></i><span data-btn-label>' . s($label) . '</span></button>';
}

/**
 * Fila de KPI cards clicables.
 * $cards: [['label','value','color','icon'?,'url'?,'sub'?], …]
 * $target/$swap: si la url es un partial (p.ej. '#xx-region' + outerHTML).
 */
function gob_kpis(array $cards, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $n = count($cards);
    $cols = $n <= 4 ? 'lg:grid-cols-' . $n : 'lg:grid-cols-' . min(6, $n);
    $h = '<div class="grid grid-cols-2 md:grid-cols-3 ' . $cols . ' gap-3 mb-4">';
    foreach ($cards as $c) {
        $color = gob_color_classes($c['color'] ?? 'slate');
        $inner = '<div class="flex items-start justify-between gap-1">'
               . '<p class="text-[11px] text-secondary leading-tight">' . s($c['label']) . '</p>'
               . (isset($c['icon']) ? '<i data-lucide="' . s($c['icon']) . '" class="w-3.5 h-3.5 ' . $color['text'] . ' shrink-0"></i>' : '')
               . '</div>'
               . '<p class="text-xl font-bold ' . $color['text'] . ' mt-0.5">' . $c['value'] . '</p>'
               . (isset($c['sub']) ? '<p class="text-[10.5px] text-secondary mt-0.5">' . $c['sub'] . '</p>' : '');
        if (!empty($c['url'])) {
            // Con swap de la vista completa el KPI ES navegación (href navegable +
            // push de admin.php); si recarga solo una región parcial, no navega.
            $attrs = $swap === 'innerHTML'
                ? gob_nav_attrs($c['url'], $target, $swap)
                : ' href="#" hx-get="' . s($c['url']) . '" hx-target="' . s($target) . '" hx-swap="' . s($swap) . '"';
            $h .= '<a' . $attrs . '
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
function gob_chips(array $chips, callable $urlFn, string $target, string $clearUrl): string {
    if (!$chips) return '';
    $h = '<div class="flex flex-wrap items-center gap-1.5 mb-3">';
    foreach ($chips as $c) {
        $h .= '<span class="inline-flex items-center gap-1 pl-2.5 pr-1 py-1 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-700 text-[11px] font-medium">'
            . s($c['label'])
            . '<a href="#" hx-get="' . s($urlFn(['p' => 1], [$c['k']])) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
                 class="w-4 h-4 flex items-center justify-center rounded-full hover:bg-indigo-100" title="Quitar filtro">✕</a></span>';
    }
    $h .= '<a' . gob_nav_attrs($clearUrl) . '
             class="text-[11px] text-secondary hover:text-primary underline underline-offset-2 ml-1">Limpiar filtros</a></div>';
    return $h;
}

/** <th> ordenable que re-renderiza el partial de la tabla. */
function gob_th(string $key, string $label, string $sortCol, string $sortDir, callable $urlFn, string $target): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = $urlFn(['s' => $key, 'd' => $next, 'p' => 1], []);
    return '<th class="px-3 py-2 text-left"><a href="#" hx-get="' . s($url) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
              class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-secondary hover:text-primary whitespace-nowrap">'
         . s($label) . ' <span class="text-indigo-500">' . $arrow . '</span></a></th>';
}
function gob_th_plain(string $label, string $align = 'left'): string {
    return '<th class="px-3 py-2 text-' . $align . ' text-[11px] font-semibold uppercase tracking-wide text-secondary whitespace-nowrap">' . s($label) . '</th>';
}

/** Paginación + selector de tamaño de página. $urlFn(array $over, array $remove) */
function gob_pagination(int $total, int $page, int $lastPage, int $offset, int $perPage, callable $urlFn, string $target, string $noun = 'registros'): string {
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
function gob_tabs(array $tabs, string $active, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $h = '<div class="flex flex-wrap items-center gap-1 border-b border-slate-200 mb-4">';
    foreach ($tabs as $key => $t) {
        $is = $key === $active;
        $cls = $is ? 'border-indigo-600 text-indigo-700 font-semibold' : 'border-transparent text-secondary hover:text-primary hover:border-slate-300';
        $h .= '<a' . gob_nav_attrs($t['url'], $target, $swap, $swap === 'innerHTML') . '
                 class="inline-flex items-center gap-1.5 px-3 py-2 -mb-px border-b-2 text-[12.5px] transition-colors ' . $cls . '">'
            . (isset($t['icon']) ? '<i data-lucide="' . s($t['icon']) . '" class="w-3.5 h-3.5"></i>' : '')
            . s($t['label'])
            . (isset($t['count']) ? '<span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold ' . ($is ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-500') . '">' . (int)$t['count'] . '</span>' : '')
            . '</a>';
    }
    return $h . '</div>';
}

/** Fila de tabla vacía. */
function gob_empty(int $colspan, string $msg = 'No hay resultados que coincidan con los filtros.', string $icon = 'search-x'): string {
    return '<tr><td colspan="' . $colspan . '" class="px-4 py-10 text-center text-secondary text-sm">
              <i data-lucide="' . s($icon) . '" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>' . s($msg) . '</td></tr>';
}

/**
 * Panel de integración entre módulos (regla §17 + nota final 3):
 * comprueba gob_module_active y muestra placeholder elegante si está inactivo.
 */
function gob_integration_panel(string $moduleSlug, string $icon, string $title, string $contentHtml, ?string $footerUrl = null, string $footerLabel = 'Ver todos'): string {
    $h = '<div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">';
    $h .= '<div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
             <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
               <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5 text-indigo-500"></i>' . s($title) . '</p>';
    if ($footerUrl !== null && gob_module_active($moduleSlug)) {
        $h .= '<a' . gob_nav_attrs($footerUrl) . '
                 class="text-[11px] text-indigo-600 hover:underline">' . s($footerLabel) . ' →</a>';
    }
    $h .= '</div>';
    if (!gob_module_active($moduleSlug)) {
        $h .= '<div class="px-3.5 py-4 text-center">
                 <i data-lucide="plug-zap" class="w-5 h-5 mx-auto mb-1 text-slate-300"></i>
                 <p class="text-[11.5px] text-secondary">El módulo <strong>' . s(gob_crm_modules()[$moduleSlug]['name'] ?? $moduleSlug) . '</strong> no está activo.</p>
                 <p class="text-[10.5px] text-slate-400 mt-0.5">Actívalo en Ajustes → Módulos para ver este panel.</p>
               </div>';
    } else {
        $h .= '<div class="p-3.5">' . $contentHtml . '</div>';
    }
    return $h . '</div>';
}

/**
 * Campo de formulario con error inline (validación §5/§6).
 * Lleva data-gob-err="<campo>" para que el JS compartido lo oculte en cuanto el
 * usuario corrige el campo (el error no debe sobrevivir a la corrección).
 */
function gob_field_error(array $errors, string $key): string {
    return isset($errors[$key])
        ? '<p data-gob-err="' . s($key) . '" class="text-[11px] text-red-600 mt-1 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i>' . s($errors[$key]) . '</p>'
        : '<p data-gob-err="' . s($key) . '" class="text-[11px] text-red-600 mt-1 hidden items-center gap-1"></p>';
}
function gob_input_cls(array $errors, string $key): string {
    // Piel: primitiva del core (caja de texto, escalón sm). El estado inválido conserva
    // el gancho gob-invalid que usa el JS de la suite para marcar/limpiar errores.
    return ui_field_classes('text', 'sm') . (isset($errors[$key]) ? ' gob-invalid' : '');
}
function gob_label(string $text, bool $required = false): string {
    return '<label class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
         . ($required ? ' <span class="text-red-500">*</span>' : '') . '</label>';
}

/** Toast desde flash del router ($module_action_result). Llamar al inicio de la vista. */
function gob_flash_toast($flash): string {
    // Una respuesta con error nunca debe ir acompañada del «Guardado correctamente»
    // de gob_saved_toast() (se llama justo después en las vistas).
    if (is_array($flash) && (($flash['ok'] ?? true) === false || !empty($flash['errors']))) {
        $GLOBALS['__gob_flash_error'] = true;
    }
    if (!is_array($flash) || empty($flash['msg'])) return '';
    $type = ($flash['type'] ?? (($flash['ok'] ?? true) ? 'success' : 'error'));
    return '<script data-fragment-script="go-flash">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}

/** Toast por parámetro GET (?saved=1 tras HX-Redirect). */
function gob_saved_toast(string $param = 'saved', string $msg = 'Guardado correctamente.'): string {
    if (empty($_GET[$param]) || !empty($GLOBALS['__gob_flash_error'])) return '';
    return '<script data-fragment-script="go-saved">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

/**
 * JS global del CRM (una vez por carga de página, HTMX-safe con guard):
 *  - gobConfirm(msg, cb) → modal de confirmación con nombre del registro (§4)
 *  - gobToast(msg, type)
 *  - gobPost(url, data, opts) → fetch POST FormData; JSON o recarga de región
 *  - selección múltiple genérica [data-gob-check-all] / .gob-row-check / #gob-bulk-bar
 *  - errores inline que se limpian al escribir + validación de rangos que BLOQUEA el envío
 *  - sincronización de los controles de filtro con la región recargada
 *  - red de seguridad de navegación: ningún enlace del módulo sale del shell
 *
 * ⚠️ El guard va VERSIONADO (GOB_JS): el shell del core no se recarga al navegar,
 * así que sin versión la PRIMERA generación del script se queda registrada para
 * siempre y los arreglos posteriores no llegan al usuario hasta que recarga a mano.
 * REGLA: al tocar este JS, subir GOB_JS.
 */
function gob_shared_js(): string {
    return <<<'HTML'
<script data-fragment-script="go-shared">
(function () {
  var GOB_JS = '1.2.7';
  if (window.__goSharedVersion === GOB_JS) return;
  if (window.__goTeardown) window.__goTeardown.forEach(function (off) { try { off(); } catch (e) {} });
  window.__goTeardown = [];
  window.__goSharedVersion = GOB_JS;
  window.__goSharedInit = true;

  /** addEventListener con baja registrada, para que la versión siguiente pueda relevarlo. */
  function on(target, type, fn, capture) {
    target.addEventListener(type, fn, capture);
    window.__goTeardown.push(function () { target.removeEventListener(type, fn, capture); });
  }

  window.gobToast = function (msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'success' } }));
  };

  // Iconos Lucide: el shell del core solo los convierte en la carga inicial; tras
  // cada swap de HTMX (regiones parciales, navegación) los <i data-lucide> nuevos
  // quedarían invisibles. Re-convertimos aquí (idempotente: los SVG ya creados no se tocan).
  var gobIconsTries = 0;
  function gobIcons() {
    if (window.lucide && typeof lucide.createIcons === 'function') {
      try { lucide.createIcons(); } catch (e) {}
    } else if (gobIconsTries++ < 20) {
      setTimeout(gobIcons, 300); // lucide aún no cargado (script defer del shell)
    }
  }
  window.gobIcons = gobIcons;
  gobIcons();
  on(document, 'htmx:afterSwap', function () { gobIcons(); });
  on(document, 'htmx:oobAfterSwap', function () { gobIcons(); });

  // Modal de confirmación (destructivas §4): crea overlay una sola vez
  window.gobConfirm = function (msg, onOk, opts) {
    opts = opts || {};
    var old = document.getElementById('go-confirm-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'go-confirm-overlay';
    ov.className = 'fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4';
    ov.innerHTML =
      '<div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">' +
      '<div class="flex items-start gap-3">' +
      '<span class="w-9 h-9 rounded-full ' + (opts.danger === false ? 'bg-indigo-50' : 'bg-red-50') + ' flex items-center justify-center shrink-0">' +
      '<svg class="w-4.5 h-4.5 ' + (opts.danger === false ? 'text-indigo-600' : 'text-red-600') + '" style="width:18px;height:18px" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></span>' +
      '<div class="flex-1"><p class="text-[13.5px] font-semibold text-slate-900">' + (opts.title || '¿Confirmar acción?') + '</p>' +
      '<p class="text-[12.5px] text-slate-500 mt-1 leading-snug">' + msg + '</p></div></div>' +
      '<div class="flex justify-end gap-2 mt-4">' +
      '<button type="button" data-go-cancel class="px-3 py-1.5 rounded-lg border border-slate-300 text-[12.5px] font-medium text-slate-600 hover:bg-slate-50">Cancelar</button>' +
      '<button type="button" data-go-ok class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white ' + (opts.danger === false ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-red-600 hover:bg-red-500') + '">' + (opts.okLabel || 'Sí, continuar') + '</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    ov.querySelector('[data-go-cancel]').onclick = function () { ov.remove(); };
    ov.addEventListener('click', function (e) { if (e.target === ov) ov.remove(); });
    ov.querySelector('[data-go-ok]').onclick = function () { ov.remove(); onOk(); };
  };

  // POST helper: siempre pide JSON. El core de producción emite JSON solo con
  // ajax=1 en la URL (sin él re-renderiza la vista con el flash); el router del
  // preview usa el header Accept. Enviamos ambos, y si aun así llega HTML con un
  // flash go-flash, lo convertimos en {ok,msg} en vez de fallar.
  window.gobPost = function (url, data, cb) {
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
        if (j && j.msg) gobToast(j.msg, j.ok === false ? 'error' : 'success');
        if (cb) cb(j);
        return j;
      })
      .catch(function (err) {
        console.error('gobPost error en ' + url, err);
        gobToast((err && err.message) ? err.message : 'Error de red o respuesta inválida.', 'error');
      });
  };

  /** URL de FRAGMENTO de la vista actual. Nunca se recarga desde
   *  window.location.href tal cual: en producción esa URL es de admin.php (el
   *  shell completo del core), así que htmx inyectaría la página entera
   *  —sidebar, cabecera, otro #main-content y una segunda copia de los modales
   *  y formularios con los MISMOS id— dentro del área de contenido. Con ids
   *  duplicados, getElementById devuelve el elemento equivocado y los envíos
   *  acaban mandando valores por defecto en vez de lo que teclea el usuario. */
  function currentFragmentUrl() {
    var p = new URLSearchParams(window.location.search || '');
    p.delete('action'); p.delete('partial');
    if (!p.get('view')) return null;             // sin ?view= no sabemos qué pedir
    return 'router.php?' + p.toString();
  }

  // Espera a que termine una petición htmx.ajax (promesa en htmx ≥1.9; si no,
  // el siguiente afterSettle/responseError, con tope de 15 s).
  function htmxDone(p) {
    if (p && typeof p.then === 'function') return p.then(function () {}, function () {});
    return new Promise(function (res) {
      var fin = function () {
        document.removeEventListener('htmx:afterSettle', fin);
        document.removeEventListener('htmx:responseError', fin);
        document.removeEventListener('htmx:swapError', fin);
        res();
      };
      document.addEventListener('htmx:afterSettle', fin);
      document.addEventListener('htmx:responseError', fin);
      document.addEventListener('htmx:swapError', fin);
      setTimeout(fin, 15000);
    });
  }

  // Peticiones htmx EN COLA por destino. Varias acciones seguidas (promocionar
  // 3 precios, añadir 3 widgets…) lanzaban recargas en paralelo sobre la misma
  // región: la 1ª la sustituía (outerHTML) y la 2ª intentaba pintar sobre el
  // nodo ya retirado → htmx:swapError «Cannot read properties of null
  // (reading 'querySelector'/'insertBefore')» aunque el dato sí se guardaba.
  // Ahora solo hay una en vuelo por destino; las que llegan mientras tanto se
  // funden en UNA siguiente (la última gana, que es la que trae el estado final).
  // El destino se resuelve al lanzar cada una, nunca con un nodo viejo.
  var colas = {};
  window.gobAjaxSeq = function (key, fn) {
    var c = colas[key] || (colas[key] = { busy: false, next: null, waiters: [] });
    return new Promise(function (res) {
      c.waiters.push(res);
      if (c.busy) { c.next = fn; return; }
      c.busy = true;
      (function run(f) {
        var ws = c.waiters; c.waiters = [];
        var p;
        try { p = f(); } catch (e) { p = null; }
        htmxDone(p).then(function () {
          ws.forEach(function (w) { w(); });
          if (c.next) { var n = c.next; c.next = null; run(n); }
          else c.busy = false;
        });
      })(fn);
    });
  };

  // Recarga una región partial (elemento con data-url) vía HTMX
  window.gobReload = function (sel) {
    if (!window.htmx) return;
    return gobAjaxSeq('reload:' + sel, function () {
      var el = document.querySelector(sel);
      var frag = currentFragmentUrl();
      if (el) {
        var url = el.getAttribute('data-url') || frag;
        if (url) return htmx.ajax('GET', url, { target: sel, swap: 'outerHTML' });
      } else if (frag) {
        return htmx.ajax('GET', frag, { target: '#main-content', swap: 'innerHTML' });
      }
      return null;
    });
  };

  // Selección múltiple genérica (delegación en document: sobrevive a HTMX)
  function updateBulkBar(root) {
    var bar = document.getElementById('gob-bulk-bar');
    if (!bar) return;
    var checks = document.querySelectorAll('.gob-row-check:checked');
    bar.classList.toggle('hidden', checks.length === 0);
    var count = document.getElementById('go-bulk-count');
    if (count) count.textContent = checks.length;
  }
  on(document, 'change', function (e) {
    if (e.target.matches('[data-gob-check-all]')) {
      document.querySelectorAll('.gob-row-check').forEach(function (c) { c.checked = e.target.checked; });
      updateBulkBar();
    } else if (e.target.matches('.gob-row-check')) {
      updateBulkBar();
    }
  });
  window.gobSelectedIds = function () {
    return Array.from(document.querySelectorAll('.gob-row-check:checked')).map(function (c) { return c.value; });
  };

  // ── Errores inline: pintarlos, y limpiarlos EN CUANTO el usuario corrige ─────
  // Un error obsoleto sobre un campo ya relleno es peor que no mostrar nada.
  function findSlot(input) {
    var f = input.form || (input.closest ? input.closest('form') : null);
    if (!f || !input.name) return null;
    return f.querySelector('[data-gob-err="' + input.name + '"]') || f.querySelector('[data-err="' + input.name + '"]');
  }
  /** Igual que findSlot pero crea el hueco si la vista no lo trae (solo al marcar error). */
  function errSlot(input) {
    var p = findSlot(input);
    if (p || !input.name || !input.parentNode) return p;
    p = document.createElement('p');
    p.setAttribute('data-gob-err', input.name);
    p.className = 'text-[11px] text-red-600 mt-1 hidden';
    input.parentNode.appendChild(p);
    return p;
  }
  function markInvalid(input, msg) {
    var p = errSlot(input);
    if (p) { p.textContent = msg; p.classList.remove('hidden'); }
    input.classList.add('gob-invalid');
    input.classList.remove('border-slate-300');
    input.classList.add('border-red-300');
  }
  function clearInvalid(input) {
    var p = findSlot(input);
    if (p) { p.textContent = ''; p.classList.add('hidden'); }
    input.classList.remove('gob-invalid', 'border-red-300');
    if (!input.classList.contains('border-slate-300')) input.classList.add('border-slate-300');
  }
  window.gobMarkInvalid = markInvalid;
  window.gobClearInvalid = clearInvalid;
  window.gobClearErrors = function (form) {
    if (!form) return;
    form.querySelectorAll('[data-gob-err], [data-err]').forEach(function (p) { p.textContent = ''; p.classList.add('hidden'); });
    form.querySelectorAll('.gob-invalid').forEach(function (i) { i.classList.remove('gob-invalid', 'border-red-300'); i.classList.add('border-slate-300'); });
  };
  on(document, 'input', function (e) {
    var t = e.target;
    if (!t || !t.name || !(t.form || (t.closest && t.closest('form')))) return;
    if (t.classList && t.classList.contains('gob-invalid')) clearInvalid(t);
    else {
      var p = findSlot(t);
      if (p && !p.classList.contains('hidden')) { p.textContent = ''; p.classList.add('hidden'); }
    }
  }, true);

  // ── Validación de rangos EN CLIENTE, en fase de CAPTURA ──────────────────────
  // Bloquea el envío antes de que htmx (cuyo handler vive en el propio <form>)
  // pueda mandarlo: nunca debe convivir un error en rojo con «Guardado».
  // Acepta coma decimal (es-ES). Los límites replican los del servidor.
  window.gobNum = function (raw) {
    var v = String(raw == null ? '' : raw).trim().replace(/\s/g, '').replace(',', '.');
    if (v === '' || !/^-?\d*\.?\d+$/.test(v)) return null;
    return parseFloat(v);
  };
  window.gobValidateForm = function (form) {
    var ok = true, first = null;
    form.querySelectorAll('[data-gob-num]').forEach(function (i) {
      if (i.disabled || i.type === 'hidden') return;
      var raw = (i.value || '').trim();
      if (raw === '' && !i.required) { clearInvalid(i); return; }
      var n = window.gobNum(raw);
      var min = i.hasAttribute('data-gob-min') ? parseFloat(i.getAttribute('data-gob-min')) : null;
      var max = i.hasAttribute('data-gob-max') ? parseFloat(i.getAttribute('data-gob-max')) : null;
      var msg = null;
      if (n === null) msg = 'Indica un número.';
      else if (i.hasAttribute('data-gob-int') && n !== Math.round(n)) msg = 'Debe ser un número entero.';
      else if (min !== null && max !== null && (n < min || n > max)) msg = 'Debe estar entre ' + min + ' y ' + max + '.';
      else if (min !== null && n < min) msg = 'No puede ser menor que ' + min + '.';
      else if (max !== null && n > max) msg = 'No puede ser mayor que ' + max + '.';
      if (msg) { ok = false; markInvalid(i, msg); if (!first) first = i; }
      else clearInvalid(i);
    });
    if (!ok && first) first.focus();
    return ok;
  };
  // Formato de email: mensaje propio en vez del bubble nativo del navegador
  // (inconsistente entre navegadores/idiomas; los formularios llevan novalidate).
  var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  window.gobValidateEmails = function (form) {
    var ok = true, first = null;
    form.querySelectorAll('input[type="email"]').forEach(function (i) {
      if (i.disabled) return;
      var v = (i.value || '').trim();
      if (v === '') { if (!i.required) clearInvalid(i); return; }
      if (!EMAIL_RE.test(v)) { ok = false; markInvalid(i, 'Formato de email no válido (ej. nombre@dominio.es).'); if (!first) first = i; }
      else clearInvalid(i);
    });
    if (!ok && first) first.focus();
    return ok;
  };
  on(document, 'submit', function (e) {
    var f = e.target;
    if (!f || f.tagName !== 'FORM') return;
    var okNum = !f.querySelector('[data-gob-num]') || window.gobValidateForm(f);
    var okMail = window.gobValidateEmails(f);
    if (!okNum || !okMail) {
      e.preventDefault(); e.stopPropagation();
      gobToast('Revisa los campos marcados: no se ha guardado nada.', 'error');
    }
  }, true);

  // ── Filtros: los controles viven FUERA de la región que se recarga, así que
  // tras filtrar por KPI, chip u orden se quedaban mostrando el valor anterior
  // (el «desfase» entre lo seleccionado y el filtro realmente aplicado).
  // Los re-sincronizamos desde la URL real de la región ya cargada.
  function syncFilters() {
    document.querySelectorAll('form[data-gob-filters]').forEach(function (f) {
      var region = document.querySelector(f.getAttribute('data-gob-filters'));
      if (!region) return;
      var url = region.getAttribute('data-url') || '';
      var qs = url.indexOf('?') === -1 ? '' : url.slice(url.indexOf('?') + 1);
      var p = new URLSearchParams(qs);
      Array.prototype.forEach.call(f.elements, function (el) {
        if (!el.name || el.type === 'hidden' || el === document.activeElement) return;
        var v = p.get(el.name);
        el.value = v === null ? '' : v;
      });
    });
  }
  on(document, 'htmx:afterSwap', syncFilters);
  syncFilters();

  // ── Red de seguridad de navegación ──────────────────────────────────────────
  // router.php sirve FRAGMENTOS: si un enlace del módulo llega ahí como
  // navegación real (href sin hx-get, boost del core, etc.) el usuario acaba en
  // el Panel. Interceptamos en CAPTURA cualquier enlace a router.php?view= de un
  // módulo y lo servimos en #main-content, empujando la URL de admin.php.
  function currentView() {
    return new URLSearchParams(window.location.search).get('view') || '';
  }
  function adminUrl(routerUrl) {
    return /[?&](action|public|public_alias|partial)=/.test(routerUrl)
      ? routerUrl : routerUrl.replace(/^router\.php\?/, 'admin.php?');
  }
  window.gobGo = function (routerUrl) {
    if (!window.htmx) { window.location.href = adminUrl(routerUrl); return; }
    htmx.ajax('GET', routerUrl, { target: '#main-content', swap: 'innerHTML' });
    try { window.history.pushState({}, '', adminUrl(routerUrl)); } catch (e) {}
  };
  on(document, 'click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest ? e.target.closest('a') : null;
    if (!a || !a.closest('[data-module-root]')) return;
    if (a.getAttribute('hx-boost') === 'false' || a.target === '_blank') return;
    var raw = a.getAttribute('hx-get') || a.getAttribute('href') || '';
    if (raw.indexOf('router.php?view=') !== 0) return;
    if (/[?&](action|public|public_alias)=/.test(raw)) return;   // descargas/PDF: paso libre
    // Enlaces a la vista YA activa (sub-pestañas ?tab=, limpiar filtros): htmx
    // cambiaba la URL pero no el contenido y había que pulsar dos veces.
    var dest = new URLSearchParams(raw.slice(raw.indexOf('?') + 1)).get('view');
    var target = a.getAttribute('hx-target');
    if (a.hasAttribute('hx-get') && dest !== currentView() && (!target || target === '#main-content')) return; // htmx ya lo hace bien
    if (a.hasAttribute('hx-get') && target && target !== '#main-content') return;                              // región parcial: suyo
    e.preventDefault();
    e.stopPropagation();
    window.gobGo(raw);
  }, true);

  // Formularios GET con hx-push-url="true" (filtros que navegan, p.ej. el
  // selector del comparador): htmx empuja la URL de router.php tal cual. La
  // reescribimos a admin.php antes de que entre en el historial — cubre
  // htmx 1.x (detail.history.path) y 2.x (detail.path).
  on(document, 'htmx:beforeHistoryUpdate', function (e) {
    var d = e.detail || {};
    var path = d.path || (d.history && d.history.path) || '';
    if (path.indexOf('router.php?') !== 0) return;
    if (/[?&](action|public|public_alias|partial)=/.test(path)) return;
    var admin = 'admin.php?' + path.slice('router.php?'.length);
    if (d.history) d.history.path = admin; else d.path = admin;
  });

  // Buscador global RETIRADO (27-jul-2026, a petición del usuario: causaba
  // bloqueos de interfaz). Limpieza de restos por si una pestaña ya cargada
  // tiene el botón/overlay antiguos inyectados en document.body.
  ['gob-gsearch-btn', 'gob-gsearch-overlay'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) el.remove();
  });

  // Compatibilidad para las vistas de la suite: la reparación de Alpine es del
  // core. Esta delegación mantiene su API sin duplicar teardown ni initTree.
  window.gobAlpine = function (name, factory) {
    if (typeof window.crmAlpineFactory === 'function') {
      window.crmAlpineFactory(name, factory);
    } else if (typeof factory === 'function') {
      window[name] = factory;
    }
  };

  // ── Fechas tecleadas en el selector de calendario del core ──────────────────
  // CoreDatepicker (flatpickr) convierte <input type="date"> en una casilla
  // visible «dd/mm/aaaa» + el campo real oculto. Lo que se TECLEA en la visible
  // no llegaba al oculto: el servidor recibía la fecha vacía («La fecha de
  // inicio es obligatoria») aunque en pantalla se viese escrita. Aquí la fecha
  // tecleada se interpreta y se vuelca al campo real al salir de la casilla y,
  // sobre todo, en FASE DE CAPTURA del submit, antes de que htmx o gobPost
  // serialicen el formulario. Solo actúa dentro de vistas gob_*.
  function fechaDeTexto(fp, txt) {
    txt = String(txt || '').trim();
    if (!txt) return null;
    var m = txt.match(/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2}|\d{4})$/);
    if (m) {
      var y = +m[3]; if (y < 100) y += 2000;
      var d = new Date(y, +m[2] - 1, +m[1]);
      return (d.getMonth() === +m[2] - 1 && d.getDate() === +m[1]) ? d : null;
    }
    m = txt.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
    if (m) return new Date(+m[1], +m[2] - 1, +m[3]);
    try { var p = fp.parseDate(txt, fp.config.altFormat || fp.config.dateFormat); if (p && !isNaN(p)) return p; } catch (e) {}
    return null;
  }
  function sincronizaFecha(inp) {
    var fp = inp && inp._flatpickr;
    if (!fp || !fp.altInput || !inp.closest('[data-module-root^="gob_"]')) return;
    var txt = fp.altInput.value;
    if (!String(txt || '').trim()) return;
    var d = fechaDeTexto(fp, txt);
    if (!d) return;
    var actual = fp.selectedDates && fp.selectedDates[0];
    if (!actual || actual.toDateString() !== d.toDateString()) fp.setDate(d, true);
  }
  function sincronizaFechas(root) {
    if (!root || !root.querySelectorAll) return;
    root.querySelectorAll('input').forEach(function (i) { if (i._flatpickr) sincronizaFecha(i); });
  }
  on(document, 'submit', function (e) { sincronizaFechas(e.target); }, true);
  on(document, 'htmx:configRequest', function (e) {
    var elt = e.detail && e.detail.elt;
    var f = elt && (elt.tagName === 'FORM' ? elt : (elt.closest && elt.closest('form')));
    if (!f) return;
    sincronizaFechas(f);
    var ps = e.detail.parameters;
    if (ps) f.querySelectorAll('input').forEach(function (i) {
      if (i._flatpickr && i.name && i.value && !ps[i.name]) {
        if (typeof ps.set === 'function') ps.set(i.name, i.value); else ps[i.name] = i.value;
      }
    });
  });
  on(document, 'focusout', function (e) {
    var t = e.target;
    if (!t || !t.classList || !t.previousElementSibling) return;
    var orig = t.previousElementSibling;
    if (orig._flatpickr && orig._flatpickr.altInput === t) sincronizaFecha(orig);
  }, true);
  // Permitir teclear la fecha (flatpickr sin allowInput deja la casilla readonly).
  on(document, 'focusin', function (e) {
    var t = e.target;
    if (!t || !t.readOnly || !t.previousElementSibling) return;
    var orig = t.previousElementSibling;
    if (orig._flatpickr && orig._flatpickr.altInput === t && t.closest('[data-module-root^="gob_"]')
        && !(window.matchMedia && window.matchMedia('(pointer: coarse)').matches)) {
      t.readOnly = false;
    }
  }, true);

  // ── Nunca fallar en silencio ────────────────────────────────────────────────
  // Un guardado que devuelve error HTTP (403 de permisos, 404 de acción no
  // encontrada, 500…) no mostraba NADA: el usuario creía que había guardado.
  on(document, 'htmx:responseError', function (e) {
    var d = e.detail || {};
    var st = (d.xhr && d.xhr.status) || 0;
    var msg = st === 403 ? 'Sin permisos para esta operación. No se ha guardado nada.'
            : st === 404 ? 'La operación no está disponible (404). No se ha guardado nada.'
            : 'No se pudo completar la operación (error ' + (st || '?') + '). No se ha guardado nada.';
    gobToast(msg, 'error');
  });
  on(document, 'htmx:sendError', function () {
    gobToast('Sin conexión con el servidor: no se ha guardado nada.', 'error');
  });
})();
</script>
HTML;
}
