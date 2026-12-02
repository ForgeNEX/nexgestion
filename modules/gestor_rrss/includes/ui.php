<?php
// modules/gestor_rrss/includes/ui.php — Shell visual del módulo: cabecera con
// identidad de la marca activa (logo + colores), switcher siempre visible,
// navegación entre secciones y JS compartido (grPost/grToast/grConfirm).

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

/** Pestañas de navegación del módulo (vista => [icono lucide, etiqueta, necesita marca]). */
function gr_nav_tabs(): array
{
    return [
        'rrss_panel'          => ['building-2',      'Clientes y marcas', false],
        'rrss_marca'          => ['sparkles',        'Hub de marca',      true],
        'rrss_cuentas'        => ['plug-zap',        'Cuentas',           true],
        'rrss_posts'          => ['send',            'Publicaciones',     true],
        'rrss_calendario'     => ['calendar-days',   'Calendario',        true],
        'rrss_inbox'          => ['inbox',           'Bandeja',           true],
        'rrss_radar'          => ['radar',           'Radar',             true],
        'rrss_analitica'      => ['bar-chart-3',     'Analítica',         false],
        'rrss_automatizacion' => ['workflow',        'Automatización',    false],
        'rrss_ajustes'        => ['settings-2',      'Ajustes',           false],
    ];
}

/** Chip de plataforma (icono + color). $estado colorea el punto de salud. */
function gr_platform_chip(string $plataforma, ?string $estado = null, bool $conNombre = false): string
{
    $pl = gr_platform($plataforma);
    if (!$pl) { return ''; }
    $dot = '';
    if ($estado !== null) {
        $c = ['conectada' => '#22c55e', 'expirada' => '#f59e0b', 'desconectada' => '#cbd5e1'][$estado] ?? '#cbd5e1';
        $dot = '<span style="width:7px;height:7px;border-radius:9999px;background:' . $c . ';display:inline-block"></span>';
    }
    $nombre = $conNombre ? '<span class="text-xs font-medium">' . s($pl['nombre']) . '</span>' : '';
    return '<span class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5" title="' . s($pl['nombre']) . '"'
        . ' style="border-color:' . s($pl['color']) . '33;background:' . s($pl['color']) . '14;color:' . s($pl['color']) . '">'
        . '<i data-lucide="' . s($pl['icono']) . '" style="width:13px;height:13px"></i>' . $nombre . $dot . '</span>';
}

/** Badge de estado genérico (usa gr_badge_estado de helpers). */
function gr_badge(string $estado): string
{
    [$label, $style] = gr_badge_estado($estado);
    return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium" style="' . $style . '">' . s($label) . '</span>';
}

/** Avatar circular con inicial (fallback si no hay imagen). */
function gr_avatar(?string $url, string $nombre, int $px = 32, string $bg = '#4f46e5'): string
{
    if ($url) {
        return '<img src="' . s($url) . '" alt="" style="width:' . $px . 'px;height:' . $px . 'px;border-radius:9999px;object-fit:cover;flex:none">';
    }
    $ini = function_exists('mb_substr') ? mb_substr(trim($nombre) ?: '?', 0, 1) : substr(trim($nombre) ?: '?', 0, 1);
    return '<span style="width:' . $px . 'px;height:' . $px . 'px;border-radius:9999px;background:' . s($bg)
        . ';color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:600;font-size:' . (int) ($px * 0.45) . 'px;flex:none">'
        . s(strtoupper($ini)) . '</span>';
}

/**
 * Abre el shell del módulo: root encapsulado + cabecera brandeada + switcher + tabs + flash.
 * $ctx: ['active' => 'rrss_posts', 'title' => opcional, 'require_brand' => bool]
 * Devuelve la marca activa (o null). Si require_brand y no hay marca, pinta el
 * selector de marca y devuelve false → la vista debe hacer `return`.
 */
function gr_shell_open(PDO $pdo, array $ctx = [])
{
    $active = (string) ($ctx['active'] ?? 'rrss_panel');
    $marca = gr_active_brand($pdo);
    $brands = gr_user_brands($pdo);
    $flash = $GLOBALS['module_action_result'] ?? null;

    // URL de la vista actual (sin la acción): la usa grReload para re-renderizar
    // dentro del shell del CRM en vez de recargar el navegador.
    $qs = $_GET;
    unset($qs['action'], $qs['ajax'], $qs['partial'], $qs['_gr']);
    $qs['view'] = $qs['view'] ?? $active;
    $selfUrl = 'router.php?' . http_build_query($qs);

    echo '<div data-module-root="gestor_rrss" class="p-4" data-gr-url="' . s($selfUrl) . '"'
       . ' style="' . gr_brand_css($marca) . 'max-width:1400px;margin:0 auto">';

    // ── Cabecera brandeada ──
    $grad = 'linear-gradient(100deg, var(--gr-primary), var(--gr-secondary))';
    echo '<div class="rounded-2xl mb-4 overflow-hidden shadow-xs" style="background:' . $grad . '">';
    echo '<div class="flex flex-wrap items-center gap-3 p-4" style="color:#fff">';
    if ($marca) {
        echo gr_avatar($marca['logo_url'] ?? null, (string) $marca['nombre'], 46, 'rgba(255,255,255,.25)');
        echo '<div style="min-width:0">';
        echo '<div class="text-xs" style="opacity:.85">' . s($marca['cliente_nombre'] ?? 'Cliente') . '</div>';
        echo '<div class="text-lg font-semibold leading-tight">' . s($marca['nombre']) . '</div>';
        echo '</div>';
    } else {
        echo '<span style="width:46px;height:46px;border-radius:12px;background:rgba(255,255,255,.2);display:inline-flex;align-items:center;justify-content:center"><i data-lucide="share-2" style="width:22px;height:22px"></i></span>';
        echo '<div><div class="text-xs" style="opacity:.85">Gestor de Redes Sociales</div>'
           . '<div class="text-lg font-semibold leading-tight">Vista de agencia</div></div>';
    }
    // switcher de marca (siempre visible)
    // hx-boost="false": lo envía grSwitchBrand por JS; sin esto el core lo
    // interceptaría y sacaría al usuario del shell.
    echo '<form class="ml-auto flex items-center gap-2 gr-ajax-form" method="post" hx-boost="false"'
       . ' action="router.php?view=rrss_panel&action=marca_switch&ajax=1" data-gr-switcher>';
    echo '<label class="text-xs" style="opacity:.85">Marca activa</label>';
    echo '<select name="marca_id" class="text-sm rounded-lg border-0 py-1.5 pr-8" style="color:#1e293b;min-width:210px" onchange="grSwitchBrand(this)">';
    echo '<option value="0"' . ($marca ? '' : ' selected') . '>— Vista de agencia —</option>';
    $lastCliente = null;
    foreach ($brands as $b) {
        $cli = (string) ($b['cliente_nombre'] ?? 'Sin cliente');
        if ($cli !== $lastCliente) {
            if ($lastCliente !== null) { echo '</optgroup>'; }
            echo '<optgroup label="' . s($cli) . '">';
            $lastCliente = $cli;
        }
        $sel = ($marca && (int) $marca['id'] === (int) $b['id']) ? ' selected' : '';
        echo '<option value="' . (int) $b['id'] . '"' . $sel . '>' . s($b['nombre']) . '</option>';
    }
    if ($lastCliente !== null) { echo '</optgroup>'; }
    echo '</select></form>';
    echo '</div>';

    // ── Tabs ──
    echo '<div class="flex flex-wrap gap-1 px-3 pb-2" style="overflow-x:auto">';
    foreach (gr_nav_tabs() as $view => [$icon, $label, $needsBrand]) {
        if ($needsBrand && !$marca) { continue; }
        $is = $view === $active
            || ($view === 'rrss_posts' && $active === 'rrss_post_form')
            || ($view === 'rrss_panel' && $active === 'rrss_marca_form');
        $style = $is
            ? 'background:rgba(255,255,255,.95);color:#1e293b;font-weight:600'
            : 'background:rgba(255,255,255,.15);color:#fff';
        echo '<a href="router.php?view=' . $view . '" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm" style="' . $style . '" hx-get="router.php?view=' . $view . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">'
           . '<i data-lucide="' . $icon . '" style="width:15px;height:15px"></i>' . s($label) . '</a>';
    }
    echo '</div></div>';

    // ── Flash de acción ──
    if (is_array($flash) && array_key_exists('ok', $flash)) {
        if (!empty($flash['ok'])) {
            $msg = (string) ($flash['message'] ?? 'Operación realizada correctamente.');
            echo '<div class="rounded-xl px-4 py-3 mb-4 text-sm flex items-center gap-2" style="background:#dcfce7;color:#166534">'
               . '<i data-lucide="check-circle-2" style="width:16px;height:16px"></i>' . s($msg) . '</div>';
        } else {
            echo '<div class="rounded-xl px-4 py-3 mb-4 text-sm flex items-center gap-2" style="background:#fee2e2;color:#b91c1c">'
               . '<i data-lucide="alert-circle" style="width:16px;height:16px"></i>' . s((string) ($flash['error'] ?? 'Error desconocido.')) . '</div>';
        }
    }

    // require_brand: si la sección exige marca y no la hay → selector y cortar
    if (!empty($ctx['require_brand']) && !$marca) {
        echo '<div class="rounded-2xl border bg-white p-8 text-center">';
        echo '<i data-lucide="mouse-pointer-click" style="width:36px;height:36px;margin:0 auto;color:#94a3b8"></i>';
        echo '<h3 class="mt-3 text-lg font-semibold" style="color:#1e293b">Selecciona una marca para continuar</h3>';
        echo '<p class="text-sm mt-1" style="color:#64748b">Esta sección trabaja siempre sobre la marca activa: elige una en el selector superior o entra desde el panel de clientes.</p>';
        echo '<a href="router.php?view=rrss_panel" class="inline-flex items-center gap-2 mt-4 rounded-lg px-4 py-2 text-sm text-white" style="background:var(--gr-primary)" hx-get="router.php?view=rrss_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"><i data-lucide="building-2" style="width:15px;height:15px"></i>Ir a clientes y marcas</a>';
        echo '</div>';
        gr_shell_close();
        return false;
    }
    return $marca;
}

/** Cierra el shell y emite el JS compartido (una sola vez por página). */
function gr_shell_close(): void
{
    echo '</div>';
    gr_shared_js();
}

/**
 * Botón "Guía de esta sección" (mismo patrón que en gob_obras/flota/proyectos):
 * abre un tour contextual con pasos {sel, title, text} registrados en
 * window.grGuideSteps[$key] por la propia vista. Namespace JS propio
 * (grGuideSteps/grGuideStart) para no colisionar con otros módulos.
 */
function gr_guide_button(string $key): string
{
    return '<button type="button" onclick="grGuideStart(\'' . $key . '\')"'
        . ' class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-2 text-sm" style="background:#fff;color:#334155;border-color:#e2e8f0">'
        . '<i data-lucide="circle-help" style="width:14px;height:14px"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento; se emite fuera de gr_shell_open
 * para no tocar esa función). Igual que en gob_obras: backdrop + spotlight +
 * tooltip con "Paso X de N"/Anterior/Siguiente, fallback centrado si el
 * selector del paso no está visible (p. ej. pertenece a otra pestaña).
 */
function gr_guide_engine_js(): string
{
    return <<<'HTML'
<script data-fragment-script="gr-guide-engine">
(function () {
  if (window.__grGuideEngineInit) return; window.__grGuideEngineInit = true;
  window.grGuideSteps = window.grGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gr-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #4f46e5,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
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

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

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

  window.grGuideStart = function (key) {
    var steps = window.grGuideSteps[key];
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

function gr_shared_js(): void
{
    static $done = false;
    if ($done) { return; }
    $done = true;
    ?>
<script data-fragment-script>
(function () {
    // El CRM es una shell que no se recarga entre vistas, así que un guard del
    // tipo «si ya está inicializado, salir» dejaba congelada para toda la sesión
    // la PRIMERA versión de este script: tras un despliegue seguían activos los
    // manejadores viejos (p. ej. confirmaciones con el diálogo nativo) hasta que
    // el usuario recargaba a mano. Se versiona el guard y, si llega una versión
    // distinta, se desmontan los manejadores anteriores antes de registrar los
    // nuevos (así tampoco se duplican).
    var GR_JS = '1.0.4';
    if (window.__grSharedVersion === GR_JS) { if (window.grIcons) window.grIcons(); return; }
    if (window.__grTeardown) {
        window.__grTeardown.forEach(function (off) { try { off(); } catch (e) {} });
    }
    window.__grTeardown = [];
    window.__grSharedVersion = GR_JS;
    window.__grSharedInit = true; // compatibilidad con versiones anteriores

    function on(target, tipo, fn, captura) {
        target.addEventListener(tipo, fn, captura);
        window.__grTeardown.push(function () { target.removeEventListener(tipo, fn, captura); });
    }

    window.grIcons = function () {
        try { if (window.lucide && lucide.createIcons) lucide.createIcons(); } catch (e) {}
    };
    grIcons();
    on(document, 'htmx:afterSwap', grIcons);
    on(document, 'htmx:afterSettle', grIcons);

    window.grToast = function (msg, ok) {
        var t = document.createElement('div');
        t.textContent = msg;
        t.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;padding:10px 16px;border-radius:10px;' +
            'font-size:14px;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.18);transition:opacity .3s;' +
            'background:' + (ok === false ? '#dc2626' : '#16a34a');
        document.body.appendChild(t);
        setTimeout(function () { t.style.opacity = '0'; }, 2600);
        setTimeout(function () { t.remove(); }, 3000);
    };

    // Modal de confirmación propio (sustituye a window.confirm, que bloquea la
    // interfaz, no es accesible y rompe la automatización de pruebas).
    // DEVUELVE UNA PROMESA: grConfirm(msg).then(function (ok) { … }).
    // Ganchos estables para automatización: [data-gr-modal],
    // [data-gr-confirm-accept] y [data-gr-confirm-cancel].
    window.grConfirm = function (msg, opts) {
        opts = opts || {};
        var texto = msg || '¿Seguro? Esta acción no se puede deshacer.';
        var peligro = opts.tone === 'danger' || (opts.tone !== 'safe' &&
            /elimin|borra|desconect|revoc|retir|cancel|descart/i.test(texto));

        return new Promise(function (resolve) {
            var previo = document.activeElement;
            var overlay = document.createElement('div');
            overlay.setAttribute('data-gr-modal', 'confirm');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:10000;display:flex;align-items:center;' +
                'justify-content:center;padding:20px;background:rgba(15,23,42,.55);backdrop-filter:blur(2px)';

            var card = document.createElement('div');
            card.setAttribute('role', 'alertdialog');
            card.setAttribute('aria-modal', 'true');
            card.setAttribute('aria-labelledby', 'gr-modal-title');
            card.setAttribute('aria-describedby', 'gr-modal-desc');
            card.style.cssText = 'background:#fff;border-radius:16px;max-width:440px;width:100%;' +
                'box-shadow:0 20px 50px rgba(0,0,0,.25);padding:22px;font-size:14px;color:#1e293b';

            var h = document.createElement('h2');
            h.id = 'gr-modal-title';
            h.textContent = opts.title || (peligro ? 'Confirmar acción' : '¿Continuar?');
            h.style.cssText = 'margin:0 0 8px;font-size:17px;font-weight:600;display:flex;align-items:center;gap:8px';
            var icono = document.createElement('span');
            icono.setAttribute('aria-hidden', 'true');
            icono.textContent = peligro ? '⚠️' : '❓';
            h.insertBefore(icono, h.firstChild);

            var p = document.createElement('p');
            p.id = 'gr-modal-desc';
            p.textContent = texto;
            p.style.cssText = 'margin:0 0 18px;color:#475569;line-height:1.5';

            var acciones = document.createElement('div');
            acciones.style.cssText = 'display:flex;gap:8px;justify-content:flex-end';

            var cancelar = document.createElement('button');
            cancelar.type = 'button';
            cancelar.setAttribute('data-gr-confirm-cancel', '');
            cancelar.textContent = opts.cancelLabel || 'Cancelar';
            cancelar.style.cssText = 'border:1px solid #e2e8f0;background:#fff;color:#334155;border-radius:10px;' +
                'padding:9px 16px;font-size:14px;cursor:pointer';

            var aceptar = document.createElement('button');
            aceptar.type = 'button';
            aceptar.setAttribute('data-gr-confirm-accept', '');
            aceptar.textContent = opts.okLabel || (peligro ? 'Sí, continuar' : 'Aceptar');
            aceptar.style.cssText = 'border:0;border-radius:10px;padding:9px 16px;font-size:14px;font-weight:600;' +
                'cursor:pointer;color:#fff;background:' + (peligro ? '#dc2626' : 'var(--gr-primary, #4f46e5)');

            acciones.appendChild(cancelar);
            acciones.appendChild(aceptar);
            card.appendChild(h);
            card.appendChild(p);
            card.appendChild(acciones);
            overlay.appendChild(card);

            var scrollPrevio = document.body.style.overflow;
            var cerrar = function (valor) {
                document.removeEventListener('keydown', teclado, true);
                overlay.remove();
                document.body.style.overflow = scrollPrevio;
                if (previo && previo.focus) { try { previo.focus(); } catch (e) {} }
                resolve(valor);
            };
            var teclado = function (ev) {
                if (ev.key === 'Escape') { ev.preventDefault(); cerrar(false); return; }
                if (ev.key !== 'Tab') { return; }
                // foco atrapado dentro del diálogo
                var focos = [cancelar, aceptar];
                var i = focos.indexOf(document.activeElement);
                ev.preventDefault();
                focos[(i + (ev.shiftKey ? focos.length - 1 : 1)) % focos.length].focus();
            };

            cancelar.addEventListener('click', function () { cerrar(false); });
            aceptar.addEventListener('click', function () { cerrar(true); });
            overlay.addEventListener('click', function (ev) { if (ev.target === overlay) { cerrar(false); } });
            on(document, 'keydown', teclado, true);

            document.body.style.overflow = 'hidden';
            document.body.appendChild(overlay);
            aceptar.focus();
        });
    };

    // POST JSON a una acción del módulo. Añade ajax=1 SIEMPRE (contrato del core).
    window.grPost = function (url, data) {
        if (url.indexOf('ajax=1') === -1) url += (url.indexOf('?') === -1 ? '?' : '&') + 'ajax=1';
        var body = data instanceof FormData ? data : (function () {
            var fd = new FormData();
            Object.keys(data || {}).forEach(function (k) {
                var v = data[k];
                if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); });
                else if (v !== undefined && v !== null) fd.append(k, v);
            });
            return fd;
        })();
        return fetch(url, { method: 'POST', body: body, headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.text(); })
            .then(function (txt) {
                try { return JSON.parse(txt); }
                catch (e) {
                    // fallback: el core re-renderizó la vista con flash HTML
                    var m = txt.match(/"ok"\s*:\s*(true|false)/);
                    return { ok: m ? m[1] === 'true' : false, error: m ? null : 'Respuesta no válida' };
                }
            });
    };

    // Navegación DENTRO del shell del CRM. Un window.location a router.php saca
    // al usuario del shell (el core sirve las vistas en #main-content), así que
    // se navega con htmx cuando está disponible.
    window.grGo = function (url, opts) {
        opts = opts || {};
        var target = document.getElementById('main-content');
        if (!window.htmx || !target) { window.location.href = url; return Promise.resolve(); }
        // Al re-pedir la MISMA vista (refresco tras guardar) se añade un
        // parámetro único: sin él una respuesta cacheada devuelve la lista
        // anterior y el usuario no ve lo que acaba de crear.
        var pedir = opts.fresh ? url + (url.indexOf('?') === -1 ? '?' : '&') + '_gr=' + Date.now() : url;
        return window.htmx.ajax('GET', pedir, { target: '#main-content', swap: 'innerHTML' })
            .then(function () {
                try { history.pushState(null, '', url); } catch (e) {}
                if (window.grIcons) { grIcons(); }
            })
            .catch(function () { window.location.href = url; });
    };

    // ¿La URL apunta a la vista que ya se está mostrando?
    function grMismaVista(url) {
        var root = document.querySelector('[data-module-root="gestor_rrss"][data-gr-url]');
        if (!root) { return false; }
        var vista = function (u) { var m = /[?&]view=([^&]*)/.exec(u || ''); return m ? m[1] : ''; };
        var v = vista(url);
        return v !== '' && v === vista(root.getAttribute('data-gr-url'));
    }

    // Re-renderiza la vista actual del módulo sin recargar la página entera.
    // Se usa tras guardar para que la lista refleje de inmediato lo creado.
    window.grReload = function () {
        var root = document.querySelector('[data-module-root="gestor_rrss"][data-gr-url]');
        var url = root && root.getAttribute('data-gr-url');
        if (url) { return grGo(url, { fresh: true }); }
        window.location.reload();
    };

    // Red de seguridad de navegación: cualquier enlace del módulo a router.php
    // se resuelve dentro del shell. En FASE DE CAPTURA para adelantarse al
    // hx-boost del core, que si no volcaría la respuesta sobre <body> y acabaría
    // sacando al usuario al Dashboard. Cubre también los enlaces construidos
    // dinámicamente o desde PHP que no lleven los atributos hx-* explícitos.
    on(document, 'click', function (ev) {
        var a = ev.target.closest && ev.target.closest('a[href]');
        if (!a) { return; }
        if (!a.closest('[data-module-root="gestor_rrss"]')) { return; }
        var href = a.getAttribute('href') || '';
        if (href.indexOf('router.php?') !== 0) { return; }
        // descargas y documentos aparte: navegación nativa a propósito
        if (a.getAttribute('target') === '_blank' || a.getAttribute('hx-boost') === 'false') { return; }
        // Enlaces a OTRA vista: los gestiona htmx con sus atributos hx-*.
        // Enlaces a la MISMA vista que solo cambian parámetros (sub-pestañas
        // ?tab=, limpiar filtros…): los servimos aquí. Delegarlos en el shell
        // dejaba el primer clic sin efecto —cambiaba la URL pero no el
        // contenido— y obligaba a pulsar dos veces.
        if (a.getAttribute('hx-get') && a.getAttribute('hx-target') && !grMismaVista(href)) { return; }
        if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.button !== 0) { return; }
        ev.preventDefault();
        ev.stopPropagation();
        grGo(href);
    }, true);

    window.grSwitchBrand = function (sel) {
        grPost('router.php?view=rrss_panel&action=marca_switch', { marca_id: sel.value })
            .then(function (r) {
                if (r.ok) { grGo('router.php?view=' + (parseInt(sel.value, 10) > 0 ? 'rrss_marca' : 'rrss_panel')); }
                else grToast(r.error || 'No se pudo cambiar de marca', false);
            });
    };

    window.grCopy = function (txt) {
        (navigator.clipboard ? navigator.clipboard.writeText(txt) : Promise.reject())
            .then(function () { grToast('Copiado al portapapeles'); })
            .catch(function () {
                var i = document.createElement('input'); i.value = txt; document.body.appendChild(i);
                i.select(); document.execCommand('copy'); i.remove(); grToast('Copiado al portapapeles');
            });
    };

    // Delegación genérica: <form class="gr-ajax-form" hx-boost="false"> → grPost + toast + reload/redirect
    on(document, 'submit', function (ev) {
        var f = ev.target.closest('form.gr-ajax-form');
        if (!f) return;
        ev.preventDefault();
        var datos = new FormData(f);
        var seguir = f.dataset.grConfirm
            ? grConfirm(f.dataset.grConfirm, { tone: f.dataset.grConfirmTone })
            : Promise.resolve(true);
        seguir.then(function (ok) {
            if (!ok) { return; }
            grPost(f.getAttribute('action'), datos).then(function (r) {
                if (r.ok) {
                    if (f.dataset.grRedirect) grGo(f.dataset.grRedirect);
                    else { grToast(r.message || 'Guardado'); if (f.dataset.grNoreload === undefined) grReload(); }
                } else grToast(r.error || 'Error', false);
            });
        });
    });

    // Delegación genérica: <button data-gr-action="url" data-gr-confirm data-gr-params='{"id":1}'>
    on(document, 'click', function (ev) {
        var b = ev.target.closest('[data-gr-action]');
        if (!b) return;
        ev.preventDefault();
        var pide = b.dataset.grConfirm !== undefined && b.dataset.grConfirm !== 'false';
        var seguir = pide
            ? grConfirm(b.dataset.grConfirm || undefined, { tone: b.dataset.grConfirmTone })
            : Promise.resolve(true);
        seguir.then(function (ok) {
            if (!ok) { return; }
            var params = {};
            try { params = JSON.parse(b.dataset.grParams || '{}'); } catch (e) {}
            grPost(b.dataset.grAction, params).then(function (r) {
                if (r.ok) {
                    if (b.dataset.grRedirect) grGo(b.dataset.grRedirect);
                    else { grToast(r.message || 'Hecho'); grReload(); }
                } else grToast(r.error || 'Error', false);
            });
        });
    });
})();
</script>
    <?php
}
