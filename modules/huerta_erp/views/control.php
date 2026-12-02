<?php
/**
 * tec_control · Centro de control — la pantalla de las 8:00.
 * Mapa con los técnicos (posición del fichaje del core / app), sus zonas y las órdenes del día;
 * panel lateral con fichaje, zona, furgoneta, progreso y puntos de cada técnico; KPIs; feed de
 * cierres. Refresco casi en tiempo real por polling a la acción GET control_datos (sin recargar).
 * Sin Leaflet (o sin red) sigue funcionando como lista.
 */
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_fibra.php';
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$f = tec_fib_control_filtros($_GET);
$gestiona = tec_puede('tec_control.gestionar');
try {
    $datos = tec_fib_control_datos($pdo, $f);
} catch (Throwable $e) {
    error_log('[huerta_erp] control: ' . $e->getMessage());
    $datos = ['ok' => false, 'tecnicos' => [], 'ordenes' => [], 'kpis' => [], 'feed' => [], 'zonas' => [], 'ahora' => tec_now(), 'fecha' => $f['fecha'], 'es_hoy' => true];
}
$refresco = max(15, min(600, (int) tec_ajuste($pdo, 'refresco_segundos', '60')));
$hoy = tec_today();
$ayer = (new DateTimeImmutable('yesterday', tec_tz()))->format('Y-m-d');
$filtrosUrl = array_filter(['fecha' => $f['fecha'], 'operadora_id' => $f['operadora_id'] ?: null, 'comercializadora_id' => $f['comercializadora_id'] ?: null, 'zona_id' => $f['zona_id'] ?: null, 'linea' => $f['linea']]);
$urlDatos = tec_action_url('tec_control', 'control_datos', $filtrosUrl);
$urlSync = tec_action_url('tec_control', 'control_sync');
$apiOps = array_filter(tec_operadoras($pdo), static fn($o) => (string) $o['conector'] === 'api_rest');

// El hero del core queda fuera de [data-module-root]: los SVG necesitan tamaño explícito ahí.
$icoHero = static fn(string $n): string => str_replace('<svg ', '<svg width="16" height="16" ', tec_icon($n));
$acciones = '';
if ($gestiona) {
    $acciones .= '<button type="button" class="' . s(tec_btn('primary', 'md')) . '" data-tec-ctl-sync title="' . s($apiOps ? 'Pide ahora las órdenes a las operadoras con API' : 'Ninguna operadora tiene API configurada todavía') . '">' . $icoHero('refresh') . 'Sincronizar ahora</button>';
}
$acciones .= '<a ' . tec_nav_attrs(tec_url('tec_ordenes', ['desde' => $f['fecha'], 'hasta' => $f['fecha']])) . ' class="' . s(tec_btn('secondary', 'md')) . '">' . $icoHero('box') . 'Órdenes del día</a>';

$acciones = '<div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end">' . $acciones . '</div>';
tec_shell_open('tec_control', 'Centro de control', 'Dónde está cada técnico, su zona y sus órdenes del día. Se actualiza solo cada ' . $refresco . ' s.', $acciones, $module_action_result ?? null);

$estados = tec_estados_orden();
$tones = ['neutral', 'info', 'success', 'warning', 'danger', 'special'];
$badgeTpl = [];
foreach ($tones as $t) {
    $badgeTpl[$t] = tec_badge('__L__', $t);
}
$jsCfg = [
    'datosUrl' => $urlDatos,
    'syncUrl' => $gestiona ? $urlSync : '',
    'ordenesUrl' => tec_url('tec_ordenes', ['desde' => $f['fecha'], 'hasta' => $f['fecha']]),
    'refresco' => $refresco,
    'centro' => ['lat' => (float) str_replace(',', '.', tec_ajuste($pdo, 'mapa_lat', '41.1189')), 'lng' => (float) str_replace(',', '.', tec_ajuste($pdo, 'mapa_lng', '1.2445')), 'zoom' => (int) tec_ajuste($pdo, 'mapa_zoom', '11')],
    'badges' => $badgeTpl,
    'btnSm' => tec_btn('secondary', 'sm'),
    'btnGhost' => tec_btn('ghost', 'sm'),
    'fecha' => $f['fecha'],
    'linea' => $f['linea'],
];
?>
<style>
[data-module-root="huerta_erp"] .tec-ctl-filtros{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
[data-module-root="huerta_erp"] .tec-ctl-filtros > label{display:flex;flex-direction:column;gap:4px;min-width:150px;flex:1 1 150px;max-width:230px}
[data-module-root="huerta_erp"] .tec-ctl-dias{display:flex;gap:6px;align-items:flex-end}
[data-module-root="huerta_erp"] .tec-ctl-grid{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:16px;align-items:start}
[data-module-root="huerta_erp"] .tec-ctl-mapcard{padding:0;overflow:hidden;position:relative}
[data-module-root="huerta_erp"] #tec-ctl-map{height:calc(100vh - 330px);min-height:460px;width:100%;background:#e5e7eb;z-index:0}
[data-module-root="huerta_erp"] .tec-ctl-mapbar{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between;padding:8px 12px;border-bottom:1px solid rgba(100,116,139,.18);font-size:12px}
[data-module-root="huerta_erp"] .tec-ctl-legend{display:flex;flex-wrap:wrap;gap:4px 10px}
[data-module-root="huerta_erp"] .tec-ctl-legend span{display:inline-flex;align-items:center;gap:4px;white-space:nowrap}
[data-module-root="huerta_erp"] .tec-ctl-nomap{padding:40px 16px;text-align:center;font-size:13px;opacity:.75}
[data-module-root="huerta_erp"] .tec-ctl-panel{padding:0;display:flex;flex-direction:column;max-height:calc(100vh - 290px);min-height:500px}
[data-module-root="huerta_erp"] .tec-ctl-panel__head{padding:12px 14px;border-bottom:1px solid rgba(100,116,139,.18);display:flex;justify-content:space-between;align-items:center;gap:8px}
[data-module-root="huerta_erp"] .tec-ctl-list{overflow-y:auto;flex:1}
[data-module-root="huerta_erp"] .tec-ctl-tec{display:block;width:100%;text-align:left;padding:10px 14px;border-bottom:1px solid rgba(100,116,139,.12);background:transparent;cursor:pointer;color:inherit;font:inherit}
[data-module-root="huerta_erp"] .tec-ctl-tec:hover{background:rgba(100,116,139,.06)}
[data-module-root="huerta_erp"] .tec-ctl-tec[aria-pressed="true"]{background:rgba(37,99,235,.08);box-shadow:inset 3px 0 0 #2563eb}
[data-module-root="huerta_erp"] .tec-ctl-tec__row{display:flex;align-items:center;gap:10px}
[data-module-root="huerta_erp"] .tec-ctl-av{width:34px;height:34px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:12px;flex:none;background:var(--c,#2563eb)}
[data-module-root="huerta_erp"] .tec-ctl-tec__name{font-weight:700;font-size:13px;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
[data-module-root="huerta_erp"] .tec-ctl-tec__meta{font-size:11.5px;opacity:.72;margin:3px 0 0 44px;line-height:1.45}
[data-module-root="huerta_erp"] .tec-ctl-bar{height:6px;border-radius:999px;background:rgba(100,116,139,.18);overflow:hidden;margin:6px 0 3px 44px}
[data-module-root="huerta_erp"] .tec-ctl-bar > i{display:block;height:100%;background:#16a34a;border-radius:999px;transition:width .4s}
[data-module-root="huerta_erp"] .tec-ctl-prog{display:flex;justify-content:space-between;font-size:11.5px;margin-left:44px}
[data-module-root="huerta_erp"] .tec-ctl-old{color:#b45309;font-weight:600}
[data-module-root="huerta_erp"] .tec-ctl-bottom{display:grid;grid-template-columns:340px minmax(0,1fr);gap:16px;align-items:start}
[data-module-root="huerta_erp"] .tec-ctl-feed{list-style:none;margin:0;padding:0;max-height:420px;overflow-y:auto}
[data-module-root="huerta_erp"] .tec-ctl-feed li{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-bottom:1px solid rgba(100,116,139,.12);font-size:12.5px}
[data-module-root="huerta_erp"] .tec-ctl-feed li.is-new{animation:tecCtlFlash 2.4s ease-out}
[data-module-root="huerta_erp"] .tec-ctl-feed__h{font-weight:800;font-variant-numeric:tabular-nums;min-width:42px}
[data-module-root="huerta_erp"] .tec-ctl-cards{display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));max-height:520px;overflow-y:auto;padding:2px}
[data-module-root="huerta_erp"] .tec-ctl-cards .tec-orden{padding:10px 12px}
[data-module-root="huerta_erp"] .tec-ctl-cards .tec-orden.is-new{animation:tecCtlFlash 2.4s ease-out}
[data-module-root="huerta_erp"] .tec-ctl-chips{display:flex;flex-wrap:wrap;gap:4px;margin-top:6px;align-items:center}
[data-module-root="huerta_erp"] .tec-ctl-pin{width:34px;height:34px;border-radius:999px;background:var(--c,#2563eb);color:#fff;font:800 12px/34px system-ui,sans-serif;text-align:center;border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.35)}
[data-module-root="huerta_erp"] .tec-ctl-pin.is-old{opacity:.55;border-style:dashed;border-color:#b45309}
[data-module-root="huerta_erp"] .tec-ctl-pin.is-sel{outline:3px solid #0f172a;outline-offset:1px}
[data-module-root="huerta_erp"] .tec-ctl-pin.is-fuera{filter:grayscale(.7)}
[data-module-root="huerta_erp"] .leaflet-popup-content{margin:10px 12px;min-width:230px}
[data-module-root="huerta_erp"] .leaflet-div-icon.tec-ctl-icon{background:transparent;border:0}
[data-module-root="huerta_erp"] .tec-ctl-status{display:inline-flex;align-items:center;gap:6px;opacity:.8}
[data-module-root="huerta_erp"] .tec-ctl-live{width:8px;height:8px;border-radius:999px;background:#16a34a;box-shadow:0 0 0 0 rgba(22,163,74,.6);animation:tecCtlPulse 2s infinite}
[data-module-root="huerta_erp"] .tec-ctl-live.is-off{background:#94a3b8;animation:none}
@keyframes tecCtlPulse{0%{box-shadow:0 0 0 0 rgba(22,163,74,.55)}70%{box-shadow:0 0 0 8px rgba(22,163,74,0)}100%{box-shadow:0 0 0 0 rgba(22,163,74,0)}}
@keyframes tecCtlFlash{0%{background:rgba(250,204,21,.45)}100%{background:transparent}}
@media (max-width:1100px){[data-module-root="huerta_erp"] .tec-ctl-grid,[data-module-root="huerta_erp"] .tec-ctl-bottom{grid-template-columns:minmax(0,1fr)}
 [data-module-root="huerta_erp"] .tec-ctl-panel{max-height:none;min-height:0}
 [data-module-root="huerta_erp"] .tec-ctl-list{max-height:60vh}
 [data-module-root="huerta_erp"] #tec-ctl-map{height:55vh;min-height:320px}}
@media (max-width:640px){[data-module-root="huerta_erp"] .tec-ctl-filtros > label{max-width:none;min-width:130px}}
</style>

<div data-tec-ctl data-cfg="<?= s(tec_json($jsCfg)) ?>" data-initial="<?= s(tec_json($datos)) ?>" class="space-y-4">
    <form class="tec-card tec-ctl-filtros" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change, submit" action="router.php" method="get">
        <input type="hidden" name="view" value="tec_control">
        <label class="<?= s(tec_label('sm')) ?>">Fecha
            <input type="date" name="fecha" value="<?= s($f['fecha']) ?>" class="<?= s(tec_field('text', 'sm')) ?>">
        </label>
        <div class="tec-ctl-dias">
            <?php foreach ([$hoy => 'Hoy', $ayer => 'Ayer'] as $d => $lbl): ?>
                <a <?= tec_nav_attrs(tec_url('tec_control', array_merge($filtrosUrl, ['fecha' => $d]))) ?> class="<?= s(tec_btn($f['fecha'] === $d ? 'primary' : 'secondary', 'sm')) ?>"><?= s($lbl) ?></a>
            <?php endforeach; ?>
        </div>
        <label class="<?= s(tec_label('sm')) ?>">Operadora
            <select name="operadora_id" class="<?= s(tec_field('select', 'sm')) ?>">
                <option value="">Todas</option>
                <?php foreach (tec_operadoras($pdo) as $op): ?>
                    <option value="<?= (int) $op['id'] ?>" <?= (int) $op['id'] === $f['operadora_id'] ? 'selected' : '' ?>><?= s($op['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="<?= s(tec_label('sm')) ?>">Comercializadora
            <select name="comercializadora_id" class="<?= s(tec_field('select', 'sm')) ?>">
                <option value="">Todas</option>
                <?php foreach (tec_comercializadoras($pdo) as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $f['comercializadora_id'] ? 'selected' : '' ?>><?= s($c['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="<?= s(tec_label('sm')) ?>">Zona
            <select name="zona_id" class="<?= s(tec_field('select', 'sm')) ?>">
                <option value="">Todas</option>
                <?php foreach (tec_zonas($pdo) as $z): ?>
                    <option value="<?= (int) $z['id'] ?>" <?= (int) $z['id'] === $f['zona_id'] ? 'selected' : '' ?>><?= s($z['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="<?= s(tec_label('sm')) ?>">Línea
            <select name="linea" class="<?= s(tec_field('select', 'sm')) ?>">
                <?php foreach (['fibra' => 'Fibra', 'reformas' => 'Reformas / averías', 'todas' => 'Todas'] as $k => $lbl): ?>
                    <option value="<?= s($k) ?>" <?= $f['linea'] === $k ? 'selected' : '' ?>><?= s($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <noscript><button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>">Aplicar</button></noscript>
    </form>

    <section class="tec-kpis" aria-label="Resumen del día">
        <?php foreach ([
            'total' => ['Órdenes del día', ''],
            'realizadas' => ['Realizadas', ''],
            'en_curso' => ['En curso', ''],
            'pendientes' => ['Pendientes', ''],
            'fichados' => ['Técnicos fichados', ''],
            'cumplimiento' => ['Cumplimiento', ''],
        ] as $k => [$lbl]): ?>
            <div class="tec-kpi"><div class="tec-kpi__label"><?= s($lbl) ?></div><div class="tec-kpi__value" data-kpi="<?= s($k) ?>">—</div><div class="tec-kpi__sub" data-kpi-sub="<?= s($k) ?>">&nbsp;</div></div>
        <?php endforeach; ?>
    </section>

    <div class="tec-ctl-grid">
        <section class="tec-card tec-ctl-mapcard" aria-label="Mapa de técnicos y órdenes">
            <div class="tec-ctl-mapbar">
                <span class="tec-ctl-status"><span class="tec-ctl-live" data-ctl-live></span><span data-ctl-status>Cargando…</span></span>
                <span class="tec-ctl-legend" aria-label="Leyenda de estados">
                    <?php foreach (['pendiente', 'citada', 'en_curso', 'realizado', 'ausente', 'cancelada', 'reprogramada'] as $e): ?>
                        <span><span class="tec-dot" style="background:<?= s($estados[$e]['color']) ?>"></span><?= s($estados[$e]['label']) ?></span>
                    <?php endforeach; ?>
                </span>
            </div>
            <div id="tec-ctl-map" data-ctl-map role="application" aria-label="Mapa"></div>
            <div class="tec-ctl-nomap" data-ctl-nomap hidden>El mapa no está disponible ahora mismo (sin conexión con el servidor de mapas). La lista de técnicos y órdenes sigue actualizándose.</div>
        </section>

        <aside class="tec-card tec-ctl-panel" aria-label="Técnicos">
            <div class="tec-ctl-panel__head">
                <strong style="font-size:14px">Técnicos <span class="tec-muted" data-ctl-ntec></span></strong>
                <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-ctl-todos hidden><?= tec_icon('users') ?>Ver todos</button>
            </div>
            <div class="tec-ctl-list" data-ctl-tecs role="list"></div>
        </aside>
    </div>

    <div class="tec-ctl-bottom">
        <section class="tec-card" aria-label="Últimos cierres">
            <h2 class="tec-card__title"><?= tec_icon('check') ?>Últimos cierres</h2>
            <ul class="tec-ctl-feed" data-ctl-feed></ul>
        </section>
        <section class="tec-card" aria-label="Órdenes">
            <h2 class="tec-card__title" style="justify-content:space-between"><span style="display:flex;gap:8px;align-items:center"><?= tec_icon('box') ?><span data-ctl-otitle>Órdenes del día</span></span>
                <a href="#" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-ctl-verordenes hx-boost="false"><?= tec_icon('eye') ?>Abrir en Órdenes</a></h2>
            <div class="tec-ctl-cards" data-ctl-cards></div>
        </section>
    </div>
</div>

<script data-fragment-script="huerta-tec-control">
(function () {
    var root = document.querySelector('[data-tec-ctl]');
    if (!root || root.dataset.init === '1') { return; }
    root.dataset.init = '1';
    var cfg = JSON.parse(root.getAttribute('data-cfg') || '{}');
    var data = JSON.parse(root.getAttribute('data-initial') || '{}');
    root.removeAttribute('data-initial');
    var sel = null, map = null, capas = { zonas: null, ordenes: null, tecnicos: null }, marcOrden = {}, marcTec = {};
    var nuevas = {}, ultimo = Date.now(), cargando = false;
    if (window.__tecCtlTimer) { clearInterval(window.__tecCtlTimer); }
    if (window.__tecCtlTick) { clearInterval(window.__tecCtlTick); }

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function badge(label, tone) { return (cfg.badges[tone] || cfg.badges.neutral).replace('__L__', esc(label)); }
    function num(n) { return String(Math.round(n * 100) / 100).replace('.', ','); }
    function q(s) { return root.querySelector(s); }
    function tecById(id) { for (var i = 0; i < data.tecnicos.length; i++) { if (data.tecnicos[i].id === id) { return data.tecnicos[i]; } } return null; }
    function ordenesSel() { return data.ordenes.filter(function (o) { return sel === null ? true : (sel === 0 ? !o.tecnico_id : o.tecnico_id === sel); }); }

    function tarjeta(o, compacta) {
        var linea = esc(o.franja) + ' › ' + esc(o.codigo) + (o.marca ? ' › ' + esc(o.marca.toUpperCase()) : '');
        var h = '<article class="tec-orden' + (nuevas[o.id] ? ' is-new' : '') + '" data-ctl-orden="' + o.id + '" style="--tec-orden-color:' + esc(o.marca_color) + '">';
        if (o.marca) { h += '<span class="tec-brand" style="background:' + esc(o.marca_color) + ';color:' + esc(o.marca_texto) + '">' + esc(o.marca) + '</span> <span class="tec-muted">' + esc(o.operadora) + '</span>'; }
        h += '<div class="tec-orden__linea" style="color:' + esc(o.marca_legible || o.marca_color) + '">' + linea + '</div>';
        h += '<div class="tec-orden__cliente">' + esc(o.cliente || 'Cliente sin nombre') + '</div>';
        h += '<div class="tec-orden__meta">' + esc(o.direccion || 'Sin dirección') + (o.cp || o.poblacion ? '<br>' + esc((o.cp + ' ' + o.poblacion).trim()) : '') + (o.telefono && !compacta ? '<br>' + esc(o.telefono) : '') + '</div>';
        h += '<div class="tec-ctl-chips">' + (o.tipo ? badge(o.tipo, 'info') : '') + badge(o.estado_label, o.estado_tone) + (o.cerrada_at ? '<span class="tec-muted">' + esc(o.cerrada_at) + '</span>' : '') + (o.aprox ? '<span class="tec-muted" title="Sin coordenadas: se muestra en el centro de su zona">≈ ubicación aproximada</span>' : '') + '</div>';
        h += '<div class="tec-orden__meta" style="margin-top:4px"><strong>' + esc(o.tecnico || 'Sin técnico') + '</strong></div>';
        return h + '</article>';
    }

    function renderKpis() {
        var k = data.kpis || {};
        var set = function (key, v, sub) { var n = q('[data-kpi="' + key + '"]'); if (n) { n.textContent = v; } var s = q('[data-kpi-sub="' + key + '"]'); if (s) { s.textContent = sub || ' '; } };
        set('total', k.total || 0, (k.sin_tecnico ? k.sin_tecnico + ' sin técnico · ' : '') + (data.fecha_humana || ''));
        set('realizadas', k.realizadas || 0, k.incidencias ? k.incidencias + ' ausentes/canceladas' : 'Cerradas: ' + (k.cerradas || 0));
        set('en_curso', k.en_curso || 0, 'Ahora mismo');
        set('pendientes', k.pendientes || 0, 'Por empezar o citadas');
        set('fichados', (k.fichados || 0) + '/' + (k.tecnicos || 0), 'Fichador del core');
        set('cumplimiento', (k.cumplimiento || 0) + ' %', 'Realizadas / total');
    }

    function renderTecnicos() {
        var box = q('[data-ctl-tecs]'); if (!box) { return; }
        var h = '';
        data.tecnicos.forEach(function (t) {
            var fi = t.fichaje || {};
            var pos;
            if (t.lat === null) { pos = '<span class="tec-ctl-old">Sin posición</span>'; }
            else if (t.pos_antigua) { pos = '<span class="tec-ctl-old">Posición antigua · ' + esc(t.pos_at) + (t.pos_min !== null && t.pos_min >= 60 ? ' (hace ' + Math.floor(t.pos_min / 60) + ' h)' : '') + '</span>'; }
            else { pos = 'Posición ' + esc(t.pos_at) + (t.pos_min !== null ? ' (hace ' + t.pos_min + ' min)' : '') + (t.pos_fuente === 'fichaje' ? ' · fichaje' : ''); }
            var obj = t.objetivo > 0 ? ' / ' + num(t.objetivo) : '';
            h += '<button type="button" class="tec-ctl-tec" role="listitem" data-ctl-tec="' + t.id + '" aria-pressed="' + (sel === t.id ? 'true' : 'false') + '">'
                + '<span class="tec-ctl-tec__row"><span class="tec-ctl-av" style="--c:' + esc(t.color) + '">' + esc(t.iniciales) + '</span><span class="tec-ctl-tec__name">' + esc(t.nombre) + '</span>' + badge(fi.label + (fi.entrada ? ' ' + fi.entrada : ''), fi.tone) + '</span>'
                + '<span class="tec-ctl-tec__meta" style="display:block"><span class="tec-dot" style="background:' + esc(t.zona_color) + ';width:8px;height:8px"></span> ' + esc(t.zona || 'Sin zona') + (t.vehiculo ? ' · ' + esc(t.vehiculo) : '') + '<br>' + pos + '</span>'
                + '<span class="tec-ctl-bar" style="display:block"><i style="width:' + t.progreso + '%"></i></span>'
                + '<span class="tec-ctl-prog"><span>' + t.cerradas + '/' + t.total + ' cerradas' + (t.en_curso ? ' · ' + t.en_curso + ' en curso' : '') + '</span><span>' + num(t.puntos) + obj + ' pt</span></span>'
                + '</button>';
        });
        var sinTec = data.ordenes.filter(function (o) { return !o.tecnico_id; }).length;
        if (sinTec) {
            h += '<button type="button" class="tec-ctl-tec" data-ctl-tec="0" aria-pressed="' + (sel === 0 ? 'true' : 'false') + '"><span class="tec-ctl-tec__row"><span class="tec-ctl-av" style="--c:#94a3b8">?</span><span class="tec-ctl-tec__name">Sin técnico asignado</span>' + badge(sinTec + ' órdenes', 'warning') + '</span></button>';
        }
        if (!data.tecnicos.length) { h = '<div class="tec-empty">No hay técnicos activos para estos filtros.</div>'; }
        box.innerHTML = h;
        var n = q('[data-ctl-ntec]'); if (n) { n.textContent = '(' + data.tecnicos.length + ')'; }
        var todos = q('[data-ctl-todos]'); if (todos) { todos.hidden = sel === null; }
    }

    function renderFeed() {
        var ul = q('[data-ctl-feed]'); if (!ul) { return; }
        if (!data.feed.length) { ul.innerHTML = '<li class="tec-muted">Todavía no se ha cerrado ninguna orden ' + (data.es_hoy ? 'hoy' : 'ese día') + '.</li>'; return; }
        ul.innerHTML = data.feed.map(function (x) {
            return '<li class="' + (nuevas[x.id] ? 'is-new' : '') + '" data-ctl-feed-id="' + x.id + '"><span class="tec-ctl-feed__h">' + esc(x.hora) + '</span><span style="flex:1;min-width:0"><strong>' + esc(x.tecnico) + '</strong> · ' + esc(x.codigo)
                + (x.marca ? ' <span class="tec-brand" style="background:' + esc(x.marca_color) + ';color:#fff;padding:0 5px;font-size:10px">' + esc(x.marca) + '</span>' : '') + '<br><span class="tec-muted">' + esc(x.tipo) + '</span></span>' + badge(x.estado_label, x.estado_tone) + '</li>';
        }).join('');
    }

    function renderCards() {
        var box = q('[data-ctl-cards]'); if (!box) { return; }
        var lista = ordenesSel();
        var t = sel ? tecById(sel) : null;
        var tit = q('[data-ctl-otitle]');
        if (tit) { tit.textContent = sel === null ? 'Órdenes del día (' + lista.length + ')' : (sel === 0 ? 'Órdenes sin técnico (' + lista.length + ')' : 'Órdenes de ' + (t ? t.nombre : '') + ' (' + lista.length + ')'); }
        var ver = q('[data-ctl-verordenes]');
        if (ver) { ver.setAttribute('href', cfg.ordenesUrl + (sel ? '&tecnico_id=' + sel : (sel === 0 ? '&sin_tecnico=1' : '')) + (cfg.linea === 'reformas' ? '' : '')); }
        box.innerHTML = lista.length ? lista.map(function (o) { return tarjeta(o, true); }).join('') : '<div class="tec-empty">Sin órdenes para esta selección.</div>';
    }

    function iconoTec(t) {
        var cls = 'tec-ctl-pin' + (t.pos_antigua ? ' is-old' : '') + (sel === t.id ? ' is-sel' : '') + ((t.fichaje || {}).estado === 'fuera' || (t.fichaje || {}).estado === 'sin_fichar' ? ' is-fuera' : '');
        return window.L.divIcon({ className: 'tec-ctl-icon', html: '<div class="' + cls + '" style="--c:' + esc(t.color) + '">' + esc(t.iniciales) + '</div>', iconSize: [34, 34], iconAnchor: [17, 17] });
    }

    function renderMapa(ajustar) {
        if (!map || !window.L) { return; }
        var L = window.L;
        capas.zonas.clearLayers(); capas.ordenes.clearLayers(); capas.tecnicos.clearLayers(); marcOrden = {}; marcTec = {};
        (data.zonas || []).forEach(function (z) {
            L.circle([z.lat, z.lng], { radius: z.radio, color: z.color, weight: 1.5, dashArray: '6 6', fillColor: z.color, fillOpacity: 0.07, interactive: false }).addTo(capas.zonas);
            L.marker([z.lat, z.lng], { icon: L.divIcon({ className: 'tec-ctl-icon', html: '<span style="font:700 11px system-ui;color:' + esc(z.color) + ';white-space:nowrap;text-shadow:0 0 3px #fff,0 0 3px #fff">' + esc(z.nombre) + '</span>', iconSize: [120, 14], iconAnchor: [60, -22] }), interactive: false, keyboard: false }).addTo(capas.zonas);
        });
        var puntos = [];
        data.ordenes.forEach(function (o) {
            if (o.lat === null || o.lng === null) { return; }
            var activo = sel === null || (sel === 0 ? !o.tecnico_id : o.tecnico_id === sel);
            var m = L.circleMarker([o.lat, o.lng], { radius: activo ? 8 : 5, color: o.marca_color, weight: 2.5, dashArray: o.aprox ? '3 3' : null, fillColor: o.estado_color, fillOpacity: activo ? 0.95 : 0.25, opacity: activo ? 1 : 0.3 });
            m.bindPopup('<div data-module-root="huerta_erp" style="font-family:inherit">' + tarjeta(o, false) + '</div>', { maxWidth: 300 });
            m.addTo(capas.ordenes); marcOrden[o.id] = m;
            if (activo) { puntos.push([o.lat, o.lng]); }
        });
        data.tecnicos.forEach(function (t) {
            if (t.lat === null || t.lng === null) { return; }
            var m = L.marker([t.lat, t.lng], { icon: iconoTec(t), zIndexOffset: sel === t.id ? 1000 : 500, title: t.nombre });
            m.bindTooltip(esc(t.nombre) + ' · ' + t.cerradas + '/' + t.total + (t.pos_antigua ? ' · posición antigua (' + esc(t.pos_at) + ')' : ' · ' + esc(t.pos_at)), { direction: 'top', offset: [0, -16] });
            m.on('click', function () { seleccionar(t.id, true); });
            m.addTo(capas.tecnicos); marcTec[t.id] = m;
            if (sel === null || sel === t.id) { puntos.push([t.lat, t.lng]); }
        });
        if (ajustar && puntos.length) { map.fitBounds(L.latLngBounds(puntos).pad(0.12), { maxZoom: sel ? 14 : 13 }); }
    }

    function seleccionar(id, desdeMapa) {
        sel = (sel === id && !desdeMapa) ? null : id;
        renderTecnicos(); renderCards(); renderMapa(true);
        var b = q('[data-ctl-tec="' + sel + '"]'); if (b && desdeMapa && b.scrollIntoView) { b.scrollIntoView({ block: 'nearest' }); }
    }

    function estado(txt, vivo) {
        var s = q('[data-ctl-status]'); if (s) { s.textContent = txt; }
        var l = q('[data-ctl-live]'); if (l) { l.classList.toggle('is-off', !vivo); }
    }
    function tick() {
        if (!document.body.contains(root)) { clearInterval(window.__tecCtlTimer); clearInterval(window.__tecCtlTick); return; }
        var falta = Math.max(0, cfg.refresco - Math.round((Date.now() - ultimo) / 1000));
        if (!data.es_hoy) { estado('Día ' + (data.fecha_humana || '') + ' · actualizado a las ' + (data.hora || ''), false); return; }
        estado('Actualizado ' + (data.hora || '') + ' · siguiente en ' + falta + ' s', !document.hidden);
    }

    function aplicar(nuevo, avisar) {
        var antes = {};
        (data.ordenes || []).forEach(function (o) { antes[o.id] = o; });
        nuevas = {};
        var cierres = [];
        (nuevo.ordenes || []).forEach(function (o) {
            var a = antes[o.id];
            if (a && !a.cerrada && o.cerrada) { nuevas[o.id] = 1; cierres.push(o); }
            else if (!a && Object.keys(antes).length) { nuevas[o.id] = 1; }
        });
        data = nuevo;
        renderKpis(); renderTecnicos(); renderFeed(); renderCards(); renderMapa(false);
        if (avisar && cierres.length && window.tecToast) {
            window.tecToast(cierres.length === 1 ? (cierres[0].tecnico || 'Sin técnico') + ' ha cerrado ' + cierres[0].codigo + ' (' + cierres[0].estado_label + ')' : cierres.length + ' órdenes cerradas desde la última actualización', 'success');
        }
    }

    function refrescar() {
        if (cargando || !document.body.contains(root)) { return; }
        cargando = true;
        window.tecGet(cfg.datosUrl + '&since=' + encodeURIComponent(data.ahora || '')).then(function (res) {
            cargando = false; ultimo = Date.now();
            if (res && res.ok && res.tecnicos) { aplicar(res, true); tick(); } else { estado('No se pudo actualizar' + (res && res.error ? ': ' + res.error : ''), false); }
        }).catch(function () { cargando = false; ultimo = Date.now(); estado('Sin conexión · reintentando', false); });
    }

    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ctl-tec]');
        if (b) { e.preventDefault(); seleccionar(parseInt(b.getAttribute('data-ctl-tec'), 10), false); return; }
        if (e.target.closest('[data-ctl-todos]')) { e.preventDefault(); sel = null; renderTecnicos(); renderCards(); renderMapa(true); return; }
        var v = e.target.closest('[data-ctl-verordenes]');
        if (v) { e.preventDefault(); window.tecGo(v.getAttribute('href')); return; }
        var c = e.target.closest('.tec-ctl-cards [data-ctl-orden]');
        if (c && map) { var m = marcOrden[parseInt(c.getAttribute('data-ctl-orden'), 10)]; if (m) { map.setView(m.getLatLng(), Math.max(map.getZoom(), 14)); m.openPopup(); var mc = q('[data-ctl-map]'); if (mc && mc.scrollIntoView) { mc.scrollIntoView({ block: 'center', behavior: 'smooth' }); } } }
    });
    var syncBtn = document.querySelector('[data-tec-ctl-sync]');
    if (syncBtn && !syncBtn.dataset.init) {
        syncBtn.dataset.init = '1';
        syncBtn.addEventListener('click', function () {
            if (!cfg.syncUrl) { return; }
            syncBtn.disabled = true;
            window.tecPost(cfg.syncUrl, { fecha: cfg.fecha, linea: cfg.linea === 'todas' ? '' : cfg.linea }).then(function (r) {
                syncBtn.disabled = false;
                window.tecToast((r && (r.message || r.error)) || 'Sincronización terminada.', r && r.ok ? 'success' : 'error');
                refrescar();
            }).catch(function () { syncBtn.disabled = false; window.tecToast('Error de red al sincronizar.', 'error'); });
        });
    }

    renderKpis(); renderTecnicos(); renderFeed(); renderCards(); tick();
    window.__tecCtlTimer = setInterval(function () { if (!document.hidden && data.es_hoy) { refrescar(); } }, cfg.refresco * 1000);
    window.__tecCtlTick = setInterval(tick, 1000);
    if (!window.__tecCtlVis) {
        window.__tecCtlVis = true;
        document.addEventListener('visibilitychange', function () { if (!document.hidden && window.__tecCtlRefrescar) { window.__tecCtlRefrescar(); } });
    }
    window.__tecCtlRefrescar = function () { if (data.es_hoy && Date.now() - ultimo > 10000) { refrescar(); } };

    var nodoMapa = q('[data-ctl-map]');
    function sinMapa() { if (nodoMapa) { nodoMapa.hidden = true; } var n = q('[data-ctl-nomap]'); if (n) { n.hidden = false; } }
    var carga = window.CRMAssetLoader && window.CRMAssetLoader.load ? window.CRMAssetLoader.load('geo') : Promise.reject(new Error('sin loader'));
    Promise.resolve(carga).then(function () {
        if (!window.L || !nodoMapa || !document.body.contains(nodoMapa)) { sinMapa(); return; }
        var L = window.L;
        map = L.map(nodoMapa, { zoomControl: true, scrollWheelZoom: true }).setView([cfg.centro.lat, cfg.centro.lng], cfg.centro.zoom || 11);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
        capas.zonas = L.layerGroup().addTo(map); capas.ordenes = L.layerGroup().addTo(map); capas.tecnicos = L.layerGroup().addTo(map);
        renderMapa(true);
        setTimeout(function () { map.invalidateSize(); }, 250);
    }).catch(sinMapa);
})();
</script>
<?php
tec_shell_close();
