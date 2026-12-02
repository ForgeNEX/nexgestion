<?php
/**
 * PROYECTOS · Componentes de UI compartidos.
 * Badges, KPIs clicables, chips de filtros, cabeceras ordenables, paginación,
 * tabs, avatares, barras de progreso/carga, semáforo de salud, estados vacíos
 * y el bloque JS global (confirmaciones, toasts, pjPost, iconos) HTMX-safe.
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
function pj_color_classes(string $token): array {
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

/** Badge de estado desde un catálogo pj_*(): pj_badge(pj_fases(), 'en_curso') */
/** Token de color del catálogo → tono semántico de ui_badge_classes(). */
function pj_badge_tone(string $token): string {
    return match (true) {
        in_array($token, ['emerald', 'green', 'teal', 'lime'], true) => 'success',
        in_array($token, ['red', 'rose'], true) => 'danger',
        in_array($token, ['amber', 'orange', 'yellow'], true) => 'warning',
        in_array($token, ['violet', 'purple', 'fuchsia', 'pink'], true) => 'special',
        in_array($token, ['blue', 'sky', 'indigo', 'cyan'], true) => 'info',
        default => 'neutral',
    };
}

function pj_badge(array $catalog, ?string $key): string {
    $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
    // Piel: insignia del core por TONO semántico (el token de color del catálogo se traduce a
    // success/info/warning/danger/special/neutral); el punto hereda el color del tono (bg-current).
    return '<span class="' . s(ui_badge_classes(pj_badge_tone((string) ($m['color'] ?? 'slate')), 'soft', 'sm')) . ' inline-flex items-center gap-1.5 whitespace-nowrap">'
         . '<span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span>' . s($m['label']) . '</span>';
}

/**
 * Avatar de iniciales con color determinista por hash y title con el nombre.
 * Acepta id de usuario core (int o string numérica) o directamente un nombre.
 */
function pj_avatar($userIdONombre, string $size = 'w-7 h-7'): string {
    $name = '';
    if (is_int($userIdONombre) || (is_string($userIdONombre) && $userIdONombre !== '' && ctype_digit($userIdONombre))) {
        $id = (int)$userIdONombre;
        if ($id > 0) $name = pj_users_options()[$id] ?? '';
    } else {
        $name = trim((string)$userIdONombre);
    }
    if ($name === '') {
        return '<span class="' . $size . ' rounded-full bg-slate-200 text-slate-500 text-[10px] font-bold inline-flex items-center justify-center shrink-0" title="Sin asignar">?</span>';
    }
    $parts = preg_split('/\s+/', $name) ?: [];
    $ini = strtoupper(substr($parts[0] ?? '?', 0, 1) . substr($parts[1] ?? '', 0, 1));
    $hues = ['bg-indigo-500', 'bg-emerald-500', 'bg-orange-500', 'bg-sky-500', 'bg-purple-500', 'bg-rose-500'];
    $bg = $hues[crc32($name) % count($hues)];
    return '<span class="' . $size . ' rounded-full ' . $bg . ' text-white text-[10px] font-bold inline-flex items-center justify-center shrink-0" title="' . s($name) . '">' . s($ini) . '</span>';
}

/**
 * Cabecera de página del módulo: título + subtítulo + botones de acción.
 * $backUrl añade el breadcrumb "← Volver".
 */
function pj_page_header(string $icon, string $title, string $subtitle = '', string $actionsHtml = '', ?string $backUrl = null, string $backLabel = 'Volver'): string {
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

/** Botón primario / secundario / peligro homogéneos. */
function pj_btn(string $href, string $icon, string $label, string $variant = 'primary', bool $htmx = true): string {
    // Piel: primitiva del core (variantes primary|secondary|danger|ghost, escalón sm = 32px).
    $cls = ui_button_classes(in_array($variant, ['primary', 'danger', 'ghost'], true) ? $variant : 'secondary', 'sm');
    $hx = $htmx ? ' hx-get="' . s($href) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"' : '';
    return '<a href="' . s($href) . '"' . $hx . ' class="' . s($cls) . ' inline-flex">
              <i data-lucide="' . s($icon) . '" class="w-3.5 h-3.5"></i>' . s($label) . '</a>';
}

/**
 * Fila de KPI cards clicables.
 * $cards: [['label','value','color','icon'?,'url'?,'sub'?], …]
 * $target/$swap: si la url es un partial (p.ej. '#pj-x-region' + outerHTML).
 */
function pj_kpis(array $cards, string $target = '#main-content', string $swap = 'innerHTML'): string {
    $n = count($cards);
    $cols = $n <= 4 ? 'lg:grid-cols-' . $n : 'lg:grid-cols-' . min(6, $n);
    $h = '<div class="grid grid-cols-2 md:grid-cols-3 ' . $cols . ' gap-3 mb-4">';
    foreach ($cards as $c) {
        $color = pj_color_classes($c['color'] ?? 'slate');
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
function pj_chips(array $chips, callable $urlFn, string $target, string $clearUrl): string {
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
function pj_th(string $key, string $label, string $sortCol, string $sortDir, callable $urlFn, string $target): string {
    $next  = ($sortCol === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortCol === $key ? ($sortDir === 'asc' ? '↑' : '↓') : '';
    $url   = $urlFn(['s' => $key, 'd' => $next, 'p' => 1], []);
    return '<th class="px-3 py-2 text-left"><a href="#" hx-get="' . s($url) . '" hx-target="' . s($target) . '" hx-swap="outerHTML"
              class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-secondary hover:text-primary whitespace-nowrap">'
         . s($label) . ' <span class="text-indigo-500">' . $arrow . '</span></a></th>';
}
function pj_th_plain(string $label, string $align = 'left'): string {
    return '<th class="px-3 py-2 text-' . $align . ' text-[11px] font-semibold uppercase tracking-wide text-secondary whitespace-nowrap">' . s($label) . '</th>';
}

/** Paginación + selector de tamaño de página. $urlFn(array $over, array $remove) */
function pj_pagination(int $total, int $page, int $lastPage, int $offset, int $perPage, callable $urlFn, string $target, string $noun = 'registros'): string {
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
function pj_tabs(array $tabs, string $active, string $target = '#main-content', string $swap = 'innerHTML'): string {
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
function pj_empty(int $colspan, string $msg = 'No hay resultados que coincidan con los filtros.', string $icon = 'search-x'): string {
    return '<tr><td colspan="' . $colspan . '" class="px-4 py-10 text-center text-secondary text-sm">
              <i data-lucide="' . s($icon) . '" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>' . s($msg) . '</td></tr>';
}

/** Campo de formulario con error inline. */
function pj_field_error(array $errors, string $key): string {
    return isset($errors[$key])
        ? '<p class="text-[11px] text-red-600 mt-1 flex items-center gap-1"><i data-lucide="circle-alert" class="w-3 h-3"></i>' . s($errors[$key]) . '</p>'
        : '';
}
/** @ui-field-adapter variants=text,select,textarea,choice variant-arg=3 variant-default=text */
function pj_input_cls(array $errors, string $key, string $variant = 'text'): string {
    // Piel: primitiva del core con variante correcta, escalón sm y estado inválido local.
    return ui_field_classes($variant, 'sm') . (isset($errors[$key]) ? ' pj-invalid' : '');
}
function pj_label(string $text, bool $required = false, ?string $for = null): string {
    $forAttribute = $for !== null ? ' for="' . s($for) . '"' : '';
    return '<label' . $forAttribute . ' class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
         . ($required ? ' <span class="text-red-500">*</span>' : '') . '</label>';
}

// ═══════════════════════════════════════════════════════════════════════════
// COMPONENTES PROPIOS DEL DOMINIO · progreso, semáforo, carga de equipo
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Barra fina de progreso con % al lado. $color (token o null): si es null se
 * elige automáticamente por tramo de avance (≥67 verde · ≥34 ámbar · <34 rojo).
 */
function pj_progress_bar($pct, ?string $color = null): string {
    $p = max(0, min(100, (float)($pct ?? 0)));
    if ($color === null) {
        $color = $p >= 67 ? 'emerald' : ($p >= 34 ? 'amber' : 'red');
    }
    $c = pj_color_classes($color);
    $w = number_format($p, ($p == (int)$p) ? 0 : 1, '.', '');
    $txt = number_format($p, ($p == (int)$p) ? 0 : 1, ',', '.') . '%';
    return '<span class="inline-flex items-center gap-2 w-full" title="' . s($txt) . ' completado">'
         . '<span class="flex-1 h-1.5 rounded-full bg-slate-100 overflow-hidden" style="min-width:48px">'
         . '<span class="block h-full rounded-full ' . $c['dot'] . '" style="width:' . $w . '%"></span></span>'
         . '<span class="text-[11px] font-semibold ' . $c['text'] . ' whitespace-nowrap">' . s($txt) . '</span></span>';
}

/** Semáforo de salud del proyecto: tres puntos ● con el estado activo encendido. */
function pj_semaforo(?string $salud): string {
    $salud = in_array($salud, ['verde', 'ambar', 'rojo'], true) ? $salud : 'verde';
    $label = pj_saludes()[$salud]['label'] ?? $salud;
    $dots = '';
    foreach (['verde' => 'bg-emerald-500', 'ambar' => 'bg-amber-500', 'rojo' => 'bg-red-500'] as $k => $on) {
        $cls = $k === $salud ? $on : 'bg-slate-200';
        $ring = $k === $salud ? ' ring-2 ring-offset-1 ' . str_replace('bg-', 'ring-', $on) . '/30' : '';
        $dots .= '<span class="w-2.5 h-2.5 rounded-full ' . $cls . $ring . '"></span>';
    }
    return '<span class="inline-flex items-center gap-1" title="Salud: ' . s($label) . '">' . $dots . '</span>';
}

/**
 * Barra de carga del equipo con color según el % de la persona respecto a la
 * media del equipo: rojo si supera $umbralRojo % de la media, ámbar si supera
 * $umbralAlto %, verde en equilibrio (umbrales de pj_settings, en %: 130/110).
 */
function pj_carga_bar(float $pct, float $media, float $umbralAlto = 110.0, float $umbralRojo = 130.0): string {
    $ratio = $media > 0 ? ($pct / $media) * 100 : 0.0;
    if ($ratio >= $umbralRojo)      { $color = 'red';     $estado = 'Sobrecarga'; }
    elseif ($ratio >= $umbralAlto)  { $color = 'amber';   $estado = 'Carga alta'; }
    else                            { $color = 'emerald'; $estado = 'Equilibrado'; }
    $c = pj_color_classes($color);
    $w = number_format(max(0, min(100, $pct)), 1, '.', '');
    $txt = number_format($pct, 1, ',', '.') . '%';
    return '<span class="inline-flex items-center gap-2 w-full" title="' . s($estado . ' · ' . $txt . ' del total del equipo (media ' . number_format($media, 1, ',', '.') . '%)') . '">'
         . '<span class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden" style="min-width:64px">'
         . '<span class="block h-full rounded-full ' . $c['dot'] . '" style="width:' . $w . '%"></span></span>'
         . '<span class="text-[11px] font-semibold ' . $c['text'] . ' whitespace-nowrap">' . s($txt) . '</span></span>';
}

// ═══════════════════════════════════════════════════════════════════════════
// TOASTS + JS GLOBAL
// ═══════════════════════════════════════════════════════════════════════════

/** Toast desde flash del router ($module_action_result). Llamar al inicio de la vista. */
function pj_flash_toast($flash): string {
    if (!is_array($flash) || empty($flash['msg'])) return '';
    $type = ($flash['type'] ?? (($flash['ok'] ?? true) ? 'success' : 'error'));
    return '<script data-fragment-script="pj-flash">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($type) . '}}));</script>';
}

/** Toast por parámetro GET (?saved=1 tras HX-Redirect). */
function pj_saved_toast(string $param = 'saved', string $msg = 'Guardado correctamente.'): string {
    if (empty($_GET[$param])) return '';
    return '<script data-fragment-script="pj-saved">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ',type:"success"}}));</script>';
}

/**
 * JS global del módulo (una vez por carga de página, HTMX-safe con guard):
 *  - pjToast(msg, type)
 *  - pjConfirm(msg, cb, opts) → modal de confirmación (destructivas)
 *  - pjPost(url, data, cb) → fetch POST FormData → JSON. SIN cabecera
 *    HX-Request y con '&ajax=1' añadido a la URL (contrato del core real:
 *    sin ajax=1 el core re-renderiza la vista en vez de emitir JSON).
 *  - pjIcons() → lucide.createIcons() en carga y tras cada swap de HTMX
 *  - pjReload(sel) → re-carga una región partial (elemento con data-url)
 *  - selección múltiple genérica [data-pj-check-all] / .pj-row-check / #pj-bulk-bar
 */
function pj_shared_js(): string {
    return <<<'HTML'
<script data-fragment-script="pj-shared">
(function () {
  if (window.__pjSharedInit) return;
  window.__pjSharedInit = true;

  window.pjToast = function (msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'success' } }));
  };

  // Iconos Lucide: el shell del core solo los convierte en la carga inicial; tras
  // cada swap de HTMX (regiones parciales, navegación) los <i data-lucide> nuevos
  // quedarían invisibles. Re-convertimos aquí (idempotente: los SVG ya creados no se tocan).
  var pjIconsTries = 0;
  function pjIcons() {
    if (window.lucide && typeof lucide.createIcons === 'function') {
      try { lucide.createIcons(); } catch (e) {}
    } else if (pjIconsTries++ < 20) {
      setTimeout(pjIcons, 300); // lucide aún no cargado (script defer del shell)
    }
  }
  window.pjIcons = pjIcons;
  pjIcons();
  document.addEventListener('htmx:afterSwap', function () { pjIcons(); });
  document.addEventListener('htmx:oobAfterSwap', function () { pjIcons(); });

  // Modal de confirmación (acciones destructivas): crea overlay una sola vez
  window.pjConfirm = function (msg, onOk, opts) {
    opts = opts || {};
    var old = document.getElementById('pj-confirm-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'pj-confirm-overlay';
    ov.className = 'fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4';
    ov.innerHTML =
      '<div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">' +
      '<div class="flex items-start gap-3">' +
      '<span class="w-9 h-9 rounded-full ' + (opts.danger === false ? 'bg-indigo-50' : 'bg-red-50') + ' flex items-center justify-center shrink-0">' +
      '<svg class="w-4.5 h-4.5 ' + (opts.danger === false ? 'text-indigo-600' : 'text-red-600') + '" style="width:18px;height:18px" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></span>' +
      '<div class="flex-1"><p class="text-[13.5px] font-semibold text-slate-900">' + (opts.title || '¿Confirmar acción?') + '</p>' +
      '<p class="text-[12.5px] text-slate-500 mt-1 leading-snug">' + msg + '</p></div></div>' +
      '<div class="flex justify-end gap-2 mt-4">' +
      '<button type="button" data-pj-cancel class="px-3 py-1.5 rounded-lg border border-slate-300 text-[12.5px] font-medium text-slate-600 hover:bg-slate-50">Cancelar</button>' +
      '<button type="button" data-pj-ok class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white ' + (opts.danger === false ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-red-600 hover:bg-red-500') + '">' + (opts.okLabel || 'Sí, continuar') + '</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    ov.querySelector('[data-pj-cancel]').onclick = function () { ov.remove(); };
    ov.addEventListener('click', function (e) { if (e.target === ov) ov.remove(); });
    ov.querySelector('[data-pj-ok]').onclick = function () { ov.remove(); onOk(); };
  };

  // POST helper: siempre pide JSON. El core de producción emite JSON solo con
  // ajax=1 en la URL (sin él re-renderiza la vista con el flash); el router del
  // preview usa el header Accept. Enviamos ambos, y si aun así llega HTML con un
  // flash pj-flash, lo convertimos en {ok,msg} en vez de fallar. NUNCA se envía
  // cabecera HX-Request (con ella el router devolvería HTML, no JSON).
  window.pjPost = function (url, data, cb) {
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
        if (j && j.msg) pjToast(j.msg, j.ok === false ? 'error' : 'success');
        if (cb) cb(j);
        return j;
      })
      .catch(function (err) {
        console.error('pjPost error en ' + url, err);
        pjToast((err && err.message) ? err.message : 'Error de red o respuesta inválida.', 'error');
      });
  };

  function pjCurrentFragmentUrl() {
    var params = new URLSearchParams(window.location.search || '');
    params.delete('action'); params.delete('partial');
    return params.get('view') ? 'router.php?' + params.toString() : '';
  }

  // Recarga una región partial sin solicitar el shell admin.php.
  window.pjReload = function (sel) {
    var el = document.querySelector(sel);
    var url = el && el.getAttribute('data-url') ? el.getAttribute('data-url') : pjCurrentFragmentUrl();
    if (!url || !window.htmx) return false;
    htmx.ajax('GET', url, { target: el ? sel : '#main-content', swap: el ? 'outerHTML' : 'innerHTML' });
    return true;
  };

  // Selección múltiple genérica (delegación en document: sobrevive a HTMX)
  function updateBulkBar() {
    var bar = document.getElementById('pj-bulk-bar');
    if (!bar) return;
    var checks = document.querySelectorAll('.pj-row-check:checked');
    bar.classList.toggle('hidden', checks.length === 0);
    var count = document.getElementById('pj-bulk-count');
    if (count) count.textContent = checks.length;
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-pj-check-all]')) {
      document.querySelectorAll('.pj-row-check').forEach(function (c) { c.checked = e.target.checked; });
      updateBulkBar();
    } else if (e.target.matches('.pj-row-check')) {
      updateBulkBar();
    }
  });
  window.pjSelectedIds = function () {
    return Array.from(document.querySelectorAll('.pj-row-check:checked')).map(function (c) { return c.value; });
  };
})();
</script>
HTML;
}

// ═══════════════════════════════════════════════════════════════════════════
// GUÍA DE ESTA SECCIÓN (tour contextual)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core). $key identifica el array de pasos registrado en JS con
 * window.pjGuideSteps[$key] (cada vista vuelca su propio <script> con los
 * pasos justo antes de pj_guide_engine_js()).
 */
function pj_guide_button(string $key): string {
    return '<button type="button" onclick="pjGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Sin dependencias de Alpine: cada paso es {sel, title, text}
 * y si `sel` no está visible en el DOM (p. ej. pertenece a otra pestaña) el
 * tooltip se muestra centrado en vez de fallar. Namespace propio (pjGuide*)
 * para no colisionar con el motor homónimo de otros módulos del CRM.
 */
function pj_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="pj-guide-engine">
(function () {
  if (window.__pjGuideEngineInit) return; window.__pjGuideEngineInit = true;
  window.pjGuideSteps = window.pjGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'pj-guide-backdrop';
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
        '<button type="button" data-pjg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-pjg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-pjg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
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

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    els.tooltip.querySelector('[data-pjg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-pjg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-pjg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.pjGuideStart = function (key) {
    var steps = window.pjGuideSteps[key];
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
