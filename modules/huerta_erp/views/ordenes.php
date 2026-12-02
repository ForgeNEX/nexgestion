<?php
/**
 * tec_ordenes · Órdenes de fibra.
 * Listado con búsqueda en vivo, filtros, orden y paginación; vista "tarjetas" como el portal
 * Planificación de la operadora (agrupadas por técnico y día) o tabla (agrupable por técnico).
 * Alta/edición en modal (comercializadora autodetectada por prefijo, tipo → actividad), cambio de
 * estado (cerrar genera producción), reasignación masiva, eliminar, geocodificar, importador del
 * Excel de la operadora (plan B), sincronización con API y exportación XLSX/CSV.
 */
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_fibra.php';
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$VISTA = 'tec_ordenes';
$f = tec_fib_filtros($_GET, 'fibra');
$f['linea'] = 'fibra';
$gestiona = tec_puede('tec_ordenes.gestionar');
$modo = (string) ($_GET['vista'] ?? 'tarjetas') === 'tabla' ? 'tabla' : 'tarjetas';
$agrupar = $modo === 'tabla' && !empty($_GET['agrupar']);
$porPag = $modo === 'tabla' ? 50 : 60;
$pag = max(1, (int) ($_GET['p'] ?? 1));
$fq = array_filter([
    'desde' => $f['desde'], 'hasta' => $f['hasta'], 'q' => $f['q'], 'tecnico_id' => $f['tecnico_id'] ?: null, 'operadora_id' => $f['operadora_id'] ?: null,
    'comercializadora_id' => $f['comercializadora_id'] ?: null, 'zona_id' => $f['zona_id'] ?: null, 'estado' => $f['estado'], 'tipo' => $f['tipo'],
    'orden' => $f['orden'] !== 'franja' ? $f['orden'] : null, 'sin_tecnico' => $f['sin_tecnico'] ?: null,
    'vista' => $modo !== 'tarjetas' ? $modo : null, 'agrupar' => $agrupar ? 1 : null,
], static fn($v) => $v !== null && $v !== '' && $v !== 0);

$fConsulta = $f;
if ($modo === 'tarjetas') {
    $fConsulta['orden'] = $f['orden'] === 'fecha_desc' ? 'grupo_desc' : 'grupo';
} elseif ($agrupar) {
    $fConsulta['orden'] = 'grupo_tecnico';
}
$res = ['total' => 0, 'filas' => []];
$resumen = [];
$sinCoord = 0;
try {
    $res = tec_fib_buscar($pdo, $fConsulta, $porPag, ($pag - 1) * $porPag);
    if ($res['total'] > 0 && $pag > (int) ceil($res['total'] / $porPag)) {
        $pag = (int) ceil($res['total'] / $porPag);
        $res = tec_fib_buscar($pdo, $fConsulta, $porPag, ($pag - 1) * $porPag);
    }
    $resumen = tec_fib_resumen_estados($pdo, $f);
    [$w, $p] = tec_fib_where($f);
    $st = $pdo->prepare("SELECT COUNT(*) FROM tec_ordenes o WHERE $w AND o.lat IS NULL AND o.direccion IS NOT NULL AND o.direccion <> ''");
    $st->execute($p);
    $sinCoord = (int) $st->fetchColumn();
} catch (Throwable $e) {
    error_log('[huerta_erp] ordenes: ' . $e->getMessage());
}
$paginas = max(1, (int) ceil($res['total'] / $porPag));

$tecnicos = tec_tecnicos($pdo, true, 'fibra');
$tecnicosTodos = tec_tecnicos($pdo, false, 'fibra');
$operadoras = tec_operadoras($pdo, true, 'fibra');
$coms = tec_comercializadoras($pdo);
$zonas = tec_zonas($pdo);
$actividades = tec_actividades($pdo, 'fibra');
$estados = tec_estados_orden();
$tipos = tec_fib_tipos($pdo, 'fibra');
$hoy = tec_today();
$d = static fn(string $mod) => (new DateTimeImmutable($hoy, tec_tz()))->modify($mod)->format('Y-m-d');

// Importación recién hecha: resumen persistente.
$impResumen = null;
if ((int) ($_GET['imp'] ?? 0) > 0) {
    $st = $pdo->prepare('SELECT * FROM tec_importaciones WHERE id = :id');
    $st->execute([':id' => (int) $_GET['imp']]);
    $impResumen = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

$icoHero = static fn(string $n): string => str_replace('<svg ', '<svg width="16" height="16" ', tec_icon($n));
$acciones = '';
if ($gestiona) {
    $acciones .= '<button type="button" class="' . s(tec_btn('primary', 'md')) . '" data-fib-nueva>' . $icoHero('plus') . 'Nueva orden</button>';
    $acciones .= '<button type="button" class="' . s(tec_btn('secondary', 'md')) . '" data-tec-open="m-fib-import">' . $icoHero('upload') . 'Importar Excel</button>';
    $acciones .= '<button type="button" class="' . s(tec_btn('secondary', 'md')) . '" data-tec-open="m-fib-sync">' . $icoHero('refresh') . 'Sincronizar API</button>';
}
$urlExport = static fn(string $fmt) => tec_action_url('tec_ordenes', 'ordenes_export', array_diff_key($fq, ['vista' => 1, 'agrupar' => 1]) + ['formato' => $fmt]);
$acciones .= '<a href="' . s($urlExport('xlsx')) . '" hx-boost="false" target="_blank" rel="noopener" class="' . s(tec_btn('secondary', 'md')) . '">' . $icoHero('download') . 'Excel</a>';
$acciones .= '<a href="' . s($urlExport('csv')) . '" hx-boost="false" target="_blank" rel="noopener" class="' . s(tec_btn('ghost', 'md')) . '" title="Exportar en CSV">CSV</a>';

$acciones = '<div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end">' . $acciones . '</div>';
tec_shell_open($VISTA, 'Órdenes de fibra', 'Órdenes asignadas por Teleco y Obremo a cada técnico: planificación del día, cierres y volcado del Excel de la operadora.', $acciones, $module_action_result ?? null);

// Datos para el JS del modal.
$prefijos = [];
foreach (tec_comercializadoras($pdo, false) as $c) {
    $prefijos[] = ['id' => (int) $c['id'], 'nombre' => (string) $c['nombre'], 'codigo' => (string) $c['codigo'], 'prefijos' => array_values(array_filter(preg_split('/[\s,;]+/', mb_strtoupper((string) $c['prefijos'])) ?: []))];
}
$mapeo = [];
try {
    foreach ($pdo->query('SELECT texto_origen, actividad_id, operadora_id FROM tec_mapeo_tipos')->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $mapeo[] = ['t' => mb_strtolower(trim((string) $m['texto_origen'])), 'a' => (int) $m['actividad_id'], 'o' => $m['operadora_id'] !== null ? (int) $m['operadora_id'] : null];
    }
} catch (Throwable $e) {
}
$acts = [];
foreach ($actividades as $a) {
    $acts[] = ['id' => (int) $a['id'], 'c' => mb_strtolower((string) $a['codigo']), 'd' => mb_strtolower((string) $a['descripcion']), 'o' => $a['operadora_id'] !== null ? (int) $a['operadora_id'] : null];
}
$zonasCp = [];
foreach ($zonas as $z) {
    $zonasCp[] = ['id' => (int) $z['id'], 'cps' => array_values(array_filter(preg_split('/[\s,;]+/', (string) $z['codigos_postales']) ?: []))];
}
$jsCfg = [
    'vista' => $VISTA,
    'prefijos' => $prefijos,
    'mapeo' => $mapeo,
    'acts' => $acts,
    'zonas' => $zonasCp,
    'urlEstado' => tec_action_url($VISTA, 'orden_estado'),
    'urlAsignar' => tec_action_url($VISTA, 'orden_asignar'),
    'urlEliminar' => tec_action_url($VISTA, 'orden_eliminar'),
    'urlGeo' => tec_action_url($VISTA, 'orden_geocodificar'),
    'urlExport' => tec_action_url($VISTA, 'ordenes_export', ['formato' => 'xlsx']),
    'desde' => $f['desde'],
    'hasta' => $f['hasta'],
    'hoy' => $hoy,
];

$tecNombre = static function (?array $t): string {
    return $t ? tec_tecnico_nombre($t) : 'Sin técnico';
};
$linkPag = static fn(int $n) => tec_url($VISTA, $fq + ['p' => $n]);
?>
<style>
[data-module-root="huerta_erp"] .tec-fib-filtros{display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));align-items:end}
[data-module-root="huerta_erp"] .tec-fib-filtros label{display:flex;flex-direction:column;gap:4px}
[data-module-root="huerta_erp"] .tec-fib-filtros .tec-fib-q{grid-column:span 2}
[data-module-root="huerta_erp"] .tec-fib-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between}
[data-module-root="huerta_erp"] .tec-fib-quick{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
[data-module-root="huerta_erp"] .tec-fib-estados{display:flex;flex-wrap:wrap;gap:6px}
[data-module-root="huerta_erp"] .tec-fib-estados a{display:inline-flex;align-items:center;gap:6px;border:1px solid rgba(100,116,139,.22);border-radius:999px;padding:3px 10px;font-size:12px;font-weight:600;text-decoration:none;color:inherit}
[data-module-root="huerta_erp"] .tec-fib-estados a[aria-current]{border-color:#0f172a;background:rgba(15,23,42,.06)}
[data-module-root="huerta_erp"] .tec-fib-group{margin-top:6px}
[data-module-root="huerta_erp"] .tec-fib-group__head{display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:8px 2px;font-size:13px}
[data-module-root="huerta_erp"] .tec-fib-group__head strong{font-size:14px}
[data-module-root="huerta_erp"] .tec-fib-cards{display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(290px,1fr))}
[data-module-root="huerta_erp"] .tec-fib-card__top{display:flex;align-items:center;gap:8px;margin-bottom:4px}
[data-module-root="huerta_erp"] .tec-fib-card__op{font-size:11px;opacity:.6;margin-left:auto}
[data-module-root="huerta_erp"] .tec-fib-chips{display:flex;flex-wrap:wrap;gap:4px;align-items:center;margin-top:6px}
[data-module-root="huerta_erp"] .tec-fib-card__foot{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px;padding-top:6px;border-top:1px dashed rgba(100,116,139,.2);font-size:12px}
[data-module-root="huerta_erp"] .tec-fib-tec{display:inline-flex;align-items:center;gap:6px;font-weight:600}
[data-module-root="huerta_erp"] .tec-fib-card__acts{display:inline-flex;gap:2px}
[data-module-root="huerta_erp"] .tec-fib-card.is-sel{box-shadow:0 0 0 2px #2563eb}
[data-module-root="huerta_erp"] .tec-fib-bulk{position:sticky;top:0;z-index:5;display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:#0f172a;color:#fff;border-radius:12px;padding:8px 12px}
[data-module-root="huerta_erp"] .tec-fib-bulk select{max-width:220px}
[data-module-root="huerta_erp"] .tec-fib-pag{display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:center;margin-top:12px}
[data-module-root="huerta_erp"] .tec-fib-imp{border-left:4px solid #16a34a}
[data-module-root="huerta_erp"] .tec-fib-imp ul{margin:6px 0 0 18px;font-size:12px;list-style:disc}
[data-module-root="huerta_erp"] .tec-fib-hint{font-size:11.5px;color:#15803d;min-height:15px}
[data-module-root="huerta_erp"] table.tec-table tr.tec-fib-grp td{background:rgba(100,116,139,.08);font-weight:700}
[data-module-root="huerta_erp"] .tec-fib-busy{opacity:.55;transition:opacity .15s}
@media (max-width:640px){[data-module-root="huerta_erp"] .tec-fib-filtros .tec-fib-q{grid-column:1/-1}[data-module-root="huerta_erp"] .tec-fib-cards{grid-template-columns:minmax(0,1fr)}}
</style>

<div data-tec-fib data-cfg="<?= s(tec_json($jsCfg)) ?>" class="space-y-4">
<?php if ($impResumen): $ir = json_decode((string) $impResumen['resumen_json'], true) ?: []; ?>
    <div class="tec-card tec-fib-imp" role="status">
        <strong>Importación de «<?= s($impResumen['fichero']) ?>» (<?= s(tec_fecha_humana((string) $impResumen['created_at'])) ?>)</strong>
        <div class="tec-muted" style="font-size:13px;opacity:.85"><?= s(tec_fib_resumen_txt($ir + ['filas' => 0, 'nuevas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0])) ?></div>
        <?php if (!empty($ir['errores']) || !empty($ir['avisos'])): ?>
            <ul><?php foreach (array_slice(array_merge($ir['errores'] ?? [], $ir['avisos'] ?? []), 0, 12) as $l): ?><li><?= s($l) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </div>
<?php endif; ?>

    <form class="tec-card space-y-3" data-fib-filtros hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="submit" action="router.php" method="get">
        <input type="hidden" name="view" value="<?= s($VISTA) ?>">
        <?php if ($modo !== 'tarjetas'): ?><input type="hidden" name="vista" value="<?= s($modo) ?>"><?php endif; ?>
        <?php if ($agrupar): ?><input type="hidden" name="agrupar" value="1"><?php endif; ?>
        <div class="tec-fib-filtros">
            <label class="tec-fib-q <?= s(tec_label('sm')) ?>">Buscar
                <input type="search" name="q" value="<?= s($f['q']) ?>" placeholder="ID de orden, cliente, dirección, teléfono, CP…" class="<?= s(tec_field('text', 'sm')) ?>" autocomplete="off" data-fib-q>
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Desde
                <input type="date" name="desde" value="<?= s($f['desde']) ?>" class="<?= s(tec_field('text', 'sm')) ?>">
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Hasta
                <input type="date" name="hasta" value="<?= s($f['hasta']) ?>" class="<?= s(tec_field('text', 'sm')) ?>">
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Técnico
                <select name="tecnico_id" class="<?= s(tec_field('select', 'sm')) ?>">
                    <option value="">Todos</option>
                    <?php foreach ($tecnicosTodos as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === $f['tecnico_id'] ? 'selected' : '' ?>><?= s(tec_tecnico_nombre($t)) ?><?= $t['estado'] === 'baja' ? ' (baja)' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Operadora
                <select name="operadora_id" class="<?= s(tec_field('select', 'sm')) ?>">
                    <option value="">Todas</option>
                    <?php foreach ($operadoras as $op): ?>
                        <option value="<?= (int) $op['id'] ?>" <?= (int) $op['id'] === $f['operadora_id'] ? 'selected' : '' ?>><?= s($op['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Comercializadora
                <select name="comercializadora_id" class="<?= s(tec_field('select', 'sm')) ?>">
                    <option value="">Todas</option>
                    <?php foreach ($coms as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $f['comercializadora_id'] ? 'selected' : '' ?>><?= s($c['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Estado
                <select name="estado" class="<?= s(tec_field('select', 'sm')) ?>">
                    <option value="">Todos</option>
                    <?php foreach (tec_fib_estado_grupos() as $k => $lbl): ?>
                        <option value="<?= s($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= s($lbl) ?></option>
                    <?php endforeach; ?>
                    <?php foreach ($estados as $k => $e): ?>
                        <option value="<?= s($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Zona
                <select name="zona_id" class="<?= s(tec_field('select', 'sm')) ?>">
                    <option value="">Todas</option>
                    <?php foreach ($zonas as $z): ?>
                        <option value="<?= (int) $z['id'] ?>" <?= (int) $z['id'] === $f['zona_id'] ? 'selected' : '' ?>><?= s($z['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Tipo
                <select name="tipo" class="<?= s(tec_field('select', 'sm')) ?>">
                    <option value="">Todos</option>
                    <?php foreach ($tipos as $t): ?>
                        <option value="<?= s($t) ?>" <?= $f['tipo'] === $t ? 'selected' : '' ?>><?= s($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="<?= s(tec_label('sm')) ?>">Ordenar por
                <select name="orden" class="<?= s(tec_field('select', 'sm')) ?>">
                    <?php foreach (tec_fib_ordenaciones() as $k => $lbl): ?>
                        <option value="<?= s($k) ?>" <?= $f['orden'] === $k ? 'selected' : '' ?>><?= s($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="tec-fib-bar">
            <div class="tec-fib-quick">
                <?php
                $rangos = ['Hoy' => [$hoy, $hoy], 'Ayer' => [$d('-1 day'), $d('-1 day')], 'Mañana' => [$d('+1 day'), $d('+1 day')], 'Esta semana' => [$d('monday this week'), $d('sunday this week')], 'Este mes' => [$d('first day of this month'), $d('last day of this month')]];
                foreach ($rangos as $lbl => [$a, $b]):
                    $on = $f['desde'] === $a && $f['hasta'] === $b; ?>
                    <a <?= tec_nav_attrs(tec_url($VISTA, array_merge($fq, ['desde' => $a, 'hasta' => $b, 'p' => null]))) ?> class="<?= s(tec_btn($on ? 'primary' : 'secondary', 'sm')) ?>"><?= s($lbl) ?></a>
                <?php endforeach; ?>
                <?php if ($f['q'] !== '' || $f['tecnico_id'] || $f['operadora_id'] || $f['comercializadora_id'] || $f['zona_id'] || $f['estado'] !== '' || $f['tipo'] !== '' || $f['sin_tecnico']): ?>
                    <a <?= tec_nav_attrs(tec_url($VISTA, array_intersect_key($fq, ['desde' => 1, 'hasta' => 1, 'vista' => 1, 'agrupar' => 1]))) ?> class="<?= s(tec_btn('ghost', 'sm')) ?>"><?= tec_icon('x') ?>Quitar filtros</a>
                <?php endif; ?>
            </div>
            <div class="ui-selectable-track inline-flex items-center gap-1 rounded-md p-1" role="group" aria-label="Modo de vista">
                <?php
                $seg = function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('segment') : 'tec-seg';
                foreach (['tarjetas' => 'Tarjetas', 'tabla' => 'Tabla'] as $k => $lbl):
                    $sa = function_exists('ui_selected_attribute') ? (string) ui_selected_attribute($modo === $k, 'current') : ($modo === $k ? 'aria-current="page"' : ''); ?>
                    <a <?= tec_nav_attrs(tec_url($VISTA, array_merge($fq, ['vista' => $k === 'tarjetas' ? null : $k, 'agrupar' => null, 'p' => null]))) ?> <?= $sa ?> class="<?= s($seg) ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold"><?= s($lbl) ?></a>
                <?php endforeach; ?>
                <?php if ($modo === 'tabla'):
                    $sa = function_exists('ui_selected_attribute') ? (string) ui_selected_attribute($agrupar, 'current') : ($agrupar ? 'aria-current="page"' : ''); ?>
                    <a <?= tec_nav_attrs(tec_url($VISTA, array_merge($fq, ['agrupar' => $agrupar ? null : 1, 'p' => null]))) ?> <?= $sa ?> class="<?= s($seg) ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold">Agrupar por técnico</a>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <div id="tec-fib-results" data-fib-results class="space-y-3">
        <div class="tec-fib-bar">
            <div class="tec-fib-estados" aria-label="Órdenes por estado">
                <?php $totalRango = array_sum($resumen); ?>
                <a <?= tec_nav_attrs(tec_url($VISTA, array_merge($fq, ['estado' => null, 'p' => null]))) ?> <?= $f['estado'] === '' ? 'aria-current="true"' : '' ?>>Todas <strong><?= (int) $totalRango ?></strong></a>
                <?php foreach ($estados as $k => $e): if (empty($resumen[$k])) { continue; } ?>
                    <a <?= tec_nav_attrs(tec_url($VISTA, array_merge($fq, ['estado' => $k, 'p' => null]))) ?> <?= $f['estado'] === $k ? 'aria-current="true"' : '' ?>><span class="tec-dot" style="background:<?= s($e['color']) ?>"></span><?= s($e['label']) ?> <strong><?= (int) $resumen[$k] ?></strong></a>
                <?php endforeach; ?>
            </div>
            <div class="tec-fib-quick">
                <span class="tec-muted"><?= (int) $res['total'] ?> órdenes<?= $f['desde'] === $f['hasta'] ? ' · ' . s(tec_dia_semana($f['desde']) . ' ' . tec_fecha_humana($f['desde'])) : ' · ' . s(tec_fecha_humana($f['desde']) . ' – ' . tec_fecha_humana($f['hasta'])) ?></span>
                <?php if ($gestiona && $sinCoord > 0): ?>
                    <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-fib-geo-pend title="Buscar coordenadas de las órdenes sin ubicar en este rango"><?= tec_icon('pin') ?>Ubicar <?= (int) $sinCoord ?> sin coordenadas</button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($gestiona): ?>
        <div class="tec-fib-bulk" data-fib-bulk hidden>
            <strong><span data-fib-nsel>0</span> seleccionadas</strong>
            <select class="<?= s(tec_field('select', 'sm')) ?>" data-fib-bulk-tec aria-label="Asignar a técnico">
                <option value="">Asignar a…</option>
                <option value="0">— Sin técnico —</option>
                <?php foreach ($tecnicos as $t): ?><option value="<?= (int) $t['id'] ?>"><?= s(tec_tecnico_nombre($t)) ?></option><?php endforeach; ?>
            </select>
            <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-fib-bulk-asignar><?= tec_icon('user') ?>Asignar</button>
            <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-fib-bulk-estado><?= tec_icon('check') ?>Cambiar estado</button>
            <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-fib-bulk-geo><?= tec_icon('pin') ?>Ubicar</button>
            <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-fib-bulk-export><?= tec_icon('download') ?>Exportar</button>
            <button type="button" class="<?= s(tec_btn('danger', 'sm')) ?>" data-fib-bulk-del data-tec-confirm="¿Eliminar las órdenes seleccionadas? La producción ya registrada se conserva." data-tec-confirm-tone="danger"><?= tec_icon('trash') ?>Eliminar</button>
            <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-fib-bulk-none style="color:#fff">Quitar selección</button>
        </div>
        <?php endif; ?>

        <?php if ($res['filas'] === []): ?>
            <div class="tec-card tec-empty">
                No hay órdenes con estos filtros.
                <?php if ($gestiona): ?><br>Vuelca el Excel de la operadora con <strong>Importar Excel</strong> o crea una con <strong>Nueva orden</strong>.<?php endif; ?>
            </div>
        <?php elseif ($modo === 'tarjetas'): ?>
            <?php
            $grupos = [];
            foreach ($res['filas'] as $o) {
                $grupos[$o['fecha'] . '|' . (int) $o['tecnico_id']][] = $o;
            }
            foreach ($grupos as $k => $lista):
                [$gf, $gt] = explode('|', $k);
                $t = $tecnicosTodos[(int) $gt] ?? null;
                $cerr = count(array_filter($lista, static fn($o) => $estados[(string) $o['estado']]['cerrada'] ?? false));
                $pts = array_sum(array_map(static fn($o) => in_array($o['estado'], ['realizado', 'certificada'], true) ? (float) $o['a_puntos'] : 0.0, $lista)); ?>
                <section class="tec-fib-group" aria-label="<?= s($tecNombre($t) . ' ' . $gf) ?>">
                    <div class="tec-fib-group__head">
                        <?php if ($gestiona): ?><input type="checkbox" data-fib-selgrp aria-label="Seleccionar todas las órdenes del grupo"><?php endif; ?>
                        <span class="tec-dot" style="background:<?= s(tec_fib_color($t['color'] ?? '', '#94a3b8')) ?>;width:12px;height:12px"></span>
                        <strong><?= s($tecNombre($t)) ?></strong>
                        <span class="tec-muted"><?= s(tec_dia_semana($gf) . ' ' . tec_fecha_humana($gf)) ?> · <?= count($lista) ?> órdenes · <?= $cerr ?> cerradas<?= $pts > 0 ? ' · ' . s(tec_fmt_num($pts)) . ' pt' : '' ?></span>
                    </div>
                    <div class="tec-fib-cards">
                        <?php foreach ($lista as $o) {
                            echo tec_fib_tarjeta_html($o, ['seleccionable' => $gestiona, 'acciones' => $gestiona, 'json' => tec_fib_orden_json($o)]);
                        } ?>
                    </div>
                </section>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="tec-table-wrap">
                <table class="tec-table">
                    <thead><tr>
                        <?php if ($gestiona): ?><th style="width:28px"><input type="checkbox" data-fib-selall aria-label="Seleccionar todas"></th><?php endif; ?>
                        <th>Fecha</th><th>Franja</th><th>ID orden</th><th>Cliente</th><th>Dirección</th><th>Tipo</th><th>Estado</th><th>Técnico</th><th>Zona</th><?php if ($gestiona): ?><th class="num">Acciones</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php $grpActual = null;
                    foreach ($res['filas'] as $o):
                        $e = $estados[(string) $o['estado']] ?? ['label' => $o['estado'], 'tone' => 'neutral'];
                        if ($agrupar && $grpActual !== (int) $o['tecnico_id']):
                            $grpActual = (int) $o['tecnico_id'];
                            $t = $tecnicosTodos[$grpActual] ?? null; ?>
                            <tr class="tec-fib-grp"><td colspan="<?= $gestiona ? 11 : 9 ?>"><span class="tec-dot" style="background:<?= s(tec_fib_color($t['color'] ?? '', '#94a3b8')) ?>"></span> <?= s($tecNombre($t)) ?></td></tr>
                        <?php endif; ?>
                        <tr data-orden-id="<?= (int) $o['id'] ?>" data-fib-json="<?= s(tec_fib_orden_json($o)) ?>">
                            <?php if ($gestiona): ?><td><input type="checkbox" class="tec-fib-sel" value="<?= (int) $o['id'] ?>" aria-label="Seleccionar <?= s($o['codigo_externo']) ?>"></td><?php endif; ?>
                            <td style="white-space:nowrap"><?= s(tec_fecha_humana((string) $o['fecha'])) ?></td>
                            <td style="white-space:nowrap"><?= s(tec_fib_franja($o['franja_inicio'], $o['franja_fin'])) ?></td>
                            <td style="white-space:nowrap"><strong><?= s($o['codigo_externo']) ?></strong><br><?= tec_fib_brand_html($o) ?> <span class="tec-muted"><?= s($o['op_nombre'] ?? '') ?></span></td>
                            <td><?= s($o['cliente_nombre'] ?? '') ?><?php if (!empty($o['telefono'])): ?><br><span class="tec-muted"><?= s($o['telefono']) ?></span><?php endif; ?></td>
                            <td><?= s($o['direccion'] ?? '') ?><br><span class="tec-muted"><?= s(trim((string) $o['codigo_postal'] . ' ' . (string) $o['poblacion'])) ?></span></td>
                            <td><?= s($o['tipo_trabajo'] ?? '') ?><?php if (!empty($o['a_codigo'])): ?><br><span class="tec-muted"><?= s($o['a_codigo']) ?></span><?php endif; ?></td>
                            <td><?= tec_badge((string) $e['label'], (string) $e['tone']) ?><?php if (!empty($o['cerrada_at']) && ($e['cerrada'] ?? false)): ?><br><span class="tec-muted"><?= s(substr((string) $o['cerrada_at'], 11, 5)) ?></span><?php endif; ?></td>
                            <td style="white-space:nowrap"><span class="tec-dot" style="background:<?= s(tec_fib_color($o['t_color'] ?? '', '#cbd5e1')) ?>"></span> <?= s(trim((string) $o['t_nombre'] . ' ' . (string) $o['t_apellidos']) ?: 'Sin técnico') ?></td>
                            <td><?= s($o['z_nombre'] ?? '') ?></td>
                            <?php if ($gestiona): ?>
                            <td class="num" style="white-space:nowrap">
                                <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-fib-edit="<?= (int) $o['id'] ?>" title="Editar" aria-label="Editar"><?= tec_icon('edit') ?></button>
                                <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-fib-estado="<?= (int) $o['id'] ?>" title="Cambiar estado" aria-label="Cambiar estado"><?= tec_icon('check') ?></button>
                                <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-fib-del="<?= (int) $o['id'] ?>" data-tec-confirm="¿Eliminar la orden <?= s($o['codigo_externo']) ?>?" title="Eliminar" aria-label="Eliminar"><?= tec_icon('trash') ?></button>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($paginas > 1): ?>
            <nav class="tec-fib-pag" aria-label="Paginación">
                <?php if ($pag > 1): ?><a <?= tec_nav_attrs($linkPag($pag - 1)) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">‹ Anterior</a><?php endif; ?>
                <span class="tec-muted">Página <?= $pag ?> de <?= $paginas ?> · <?= (int) $res['total'] ?> órdenes</span>
                <?php if ($pag < $paginas): ?><a <?= tec_nav_attrs($linkPag($pag + 1)) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">Siguiente ›</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>

<?php if ($gestiona): ?>
    <!-- Modal alta / edición -->
    <div class="tec-modal" id="m-fib-orden" hidden role="dialog" aria-modal="true" aria-labelledby="m-fib-orden-t">
        <div class="tec-modal__dialog tec-modal__dialog--wide">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VISTA, 'orden_guardar')) ?>" data-fib-form>
                <div class="tec-modal__head"><h2 id="m-fib-orden-t" style="font-weight:800;font-size:16px;margin:0" data-fib-form-title>Nueva orden</h2>
                    <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body space-y-3">
                    <input type="hidden" name="id" value="">
                    <input type="hidden" name="linea" value="fibra">
                    <div class="tec-form-grid">
                        <label class="<?= s(tec_label()) ?>">Operadora *
                            <select name="operadora_id" required class="<?= s(tec_field('select')) ?>">
                                <?php foreach ($operadoras as $op): ?><option value="<?= (int) $op['id'] ?>"><?= s($op['nombre']) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= s(tec_label()) ?>">ID de orden *
                            <input name="codigo_externo" required maxlength="80" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="PP80062623231" data-fib-cod>
                            <span class="tec-fib-hint" data-fib-cod-hint></span>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Comercializadora
                            <select name="comercializadora_id" class="<?= s(tec_field('select')) ?>" data-fib-com>
                                <option value="">Detectar por el ID</option>
                                <?php foreach ($coms as $c): ?><option value="<?= (int) $c['id'] ?>"><?= s($c['nombre']) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Técnico
                            <select name="tecnico_id" class="<?= s(tec_field('select')) ?>">
                                <option value="">Sin asignar</option>
                                <?php foreach ($tecnicos as $t): ?><option value="<?= (int) $t['id'] ?>"><?= s(tec_tecnico_nombre($t)) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Tipo (texto de la operadora)
                            <input name="tipo_trabajo" maxlength="190" list="dl-fib-tipos" class="<?= s(tec_field()) ?>" placeholder="Alta Solo Datos, Averia…" data-fib-tipo>
                            <datalist id="dl-fib-tipos"><?php foreach ($tipos as $t): ?><option value="<?= s($t) ?>"></option><?php endforeach; ?></datalist>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Actividad del baremo
                            <select name="actividad_id" class="<?= s(tec_field('select')) ?>" data-fib-act>
                                <option value="">Deducir del tipo</option>
                                <?php foreach ($actividades as $a): ?><option value="<?= (int) $a['id'] ?>"><?= s($a['codigo'] . ' · ' . $a['descripcion']) ?><?= $a['puntos'] !== null ? ' (' . s(tec_fmt_num((float) $a['puntos'])) . ' pt)' : '' ?></option><?php endforeach; ?>
                            </select>
                            <span class="tec-fib-hint" data-fib-act-hint></span>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Fecha *
                            <input type="date" name="fecha" required class="<?= s(tec_field()) ?>" value="<?= s($f['desde']) ?>">
                        </label>
                        <label class="<?= s(tec_label()) ?>">Franja desde
                            <input type="time" name="franja_inicio" class="<?= s(tec_field()) ?>">
                        </label>
                        <label class="<?= s(tec_label()) ?>">Franja hasta
                            <input type="time" name="franja_fin" class="<?= s(tec_field()) ?>">
                        </label>
                        <label class="<?= s(tec_label()) ?>">Estado
                            <select name="estado" class="<?= s(tec_field('select')) ?>">
                                <?php foreach ($estados as $k => $e): ?><option value="<?= s($k) ?>"><?= s($e['label']) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div class="tec-form-grid">
                        <label class="<?= s(tec_label()) ?>">Cliente
                            <input name="cliente_nombre" maxlength="190" class="<?= s(tec_field()) ?>">
                        </label>
                        <label class="<?= s(tec_label()) ?>">Teléfono
                            <input name="telefono" type="tel" maxlength="40" class="<?= s(tec_field()) ?>">
                        </label>
                        <label class="<?= s(tec_label()) ?>">Email
                            <input name="email" type="email" maxlength="190" class="<?= s(tec_field()) ?>">
                        </label>
                        <label class="<?= s(tec_label()) ?>" style="grid-column:1/-1">Dirección
                            <input name="direccion" maxlength="190" class="<?= s(tec_field()) ?>">
                        </label>
                        <label class="<?= s(tec_label()) ?>">CP
                            <input name="codigo_postal" maxlength="10" inputmode="numeric" class="<?= s(tec_field()) ?>" data-fib-cp>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Población
                            <input name="poblacion" maxlength="120" class="<?= s(tec_field()) ?>">
                        </label>
                        <label class="<?= s(tec_label()) ?>">Provincia
                            <input name="provincia" maxlength="120" class="<?= s(tec_field()) ?>" value="Tarragona">
                        </label>
                        <label class="<?= s(tec_label()) ?>">Zona
                            <select name="zona_id" class="<?= s(tec_field('select')) ?>" data-fib-zona>
                                <option value="">Por CP</option>
                                <?php foreach ($zonas as $z): ?><option value="<?= (int) $z['id'] ?>"><?= s($z['nombre']) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Latitud
                            <input name="lat" inputmode="decimal" class="<?= s(tec_field()) ?>" placeholder="Se calcula de la dirección">
                        </label>
                        <label class="<?= s(tec_label()) ?>">Longitud
                            <input name="lng" inputmode="decimal" class="<?= s(tec_field()) ?>">
                        </label>
                    </div>
                    <label class="<?= s(tec_label()) ?>" style="display:block">Observaciones
                        <textarea name="observaciones" rows="2" maxlength="2000" class="<?= s(tec_field('textarea')) ?>"></textarea>
                    </label>
                    <p class="<?= s(tec_help('sm')) ?>">Al guardar como <strong>Realizada</strong> con técnico y actividad se genera su producción automáticamente (sin duplicar si ya la registró desde la app).</p>
                </div>
                <div class="tec-modal__foot">
                    <button type="button" class="<?= s(tec_btn('danger', 'md')) ?>" data-fib-form-del hidden style="margin-right:auto" data-tec-confirm="¿Eliminar esta orden?"><?= tec_icon('trash') ?>Eliminar</button>
                    <button type="button" class="<?= s(tec_btn('secondary', 'md')) ?>" data-tec-close>Cancelar</button>
                    <button type="submit" class="<?= s(tec_btn('primary', 'md')) ?>"><?= tec_icon('check') ?>Guardar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal estado -->
    <div class="tec-modal" id="m-fib-estado" hidden role="dialog" aria-modal="true" aria-labelledby="m-fib-estado-t">
        <div class="tec-modal__dialog" style="max-width:480px">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VISTA, 'orden_estado')) ?>" data-fib-estado-form>
                <div class="tec-modal__head"><h2 id="m-fib-estado-t" style="font-weight:800;font-size:16px;margin:0" data-fib-estado-title>Cambiar estado</h2>
                    <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body space-y-3">
                    <div data-fib-estado-ids></div>
                    <label class="<?= s(tec_label()) ?>" style="display:block">Nuevo estado
                        <select name="estado" required class="<?= s(tec_field('select')) ?>">
                            <?php foreach ($estados as $k => $e): ?><option value="<?= s($k) ?>" <?= $k === 'realizado' ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="<?= s(tec_label()) ?>" style="display:block">Nota (opcional)
                        <input name="observaciones" maxlength="300" class="<?= s(tec_field()) ?>" placeholder="Motivo de ausencia, reprogramación…">
                    </label>
                    <p class="<?= s(tec_help('sm')) ?>">Pasar a <strong>Realizada</strong> genera la producción del técnico.</p>
                </div>
                <div class="tec-modal__foot">
                    <button type="button" class="<?= s(tec_btn('secondary', 'md')) ?>" data-tec-close>Cancelar</button>
                    <button type="submit" class="<?= s(tec_btn('primary', 'md')) ?>"><?= tec_icon('check') ?>Aplicar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal importar -->
    <div class="tec-modal" id="m-fib-import" hidden role="dialog" aria-modal="true" aria-labelledby="m-fib-import-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax data-tec-after="keep" hx-boost="false" method="post" enctype="multipart/form-data" action="<?= s(tec_action_url($VISTA, 'ordenes_importar')) ?>" data-fib-import>
                <div class="tec-modal__head"><h2 id="m-fib-import-t" style="font-weight:800;font-size:16px;margin:0">Volcar Excel de la operadora (plan B)</h2>
                    <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body space-y-3">
                    <p style="font-size:13px;margin:0">Sube el Excel (.xlsx) o CSV de planificación que envía la operadora. Se reconocen las columnas <em>ID orden / Orden / Código</em>, <em>Comercializadora / Marca</em>, <em>Tipo</em>, <em>Estado</em>, <em>Fecha</em>, <em>Hora</em> o <em>Franja</em> (<code>09:00 (09:00 - 12:00)</code>), cliente, dirección, CP, teléfono, email, <em>Técnico</em> (nombre, código o usuario del portal) y <em>Operadora</em>. Si una orden ya existe se actualiza: puedes volcar el mismo fichero varias veces.</p>
                    <label class="<?= s(tec_label()) ?>" style="display:block">Fichero *
                        <input type="file" name="fichero" required accept=".xlsx,.csv,.txt,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" class="<?= s(tec_field('text')) ?>">
                    </label>
                    <div class="tec-form-grid">
                        <label class="<?= s(tec_label()) ?>">Operadora (si el fichero no la indica)
                            <select name="operadora_id" class="<?= s(tec_field('select')) ?>">
                                <option value="">Según la columna «Operadora»</option>
                                <?php foreach ($operadoras as $op): ?><option value="<?= (int) $op['id'] ?>"><?= s($op['nombre']) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Técnico (si es el Excel de un técnico)
                            <select name="tecnico_id" class="<?= s(tec_field('select')) ?>">
                                <option value="">Según la columna «Técnico»</option>
                                <?php foreach ($tecnicos as $t): ?><option value="<?= (int) $t['id'] ?>"><?= s(tec_tecnico_nombre($t)) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="<?= s(tec_label()) ?>">Fecha (si el fichero no la trae)
                            <input type="date" name="fecha" class="<?= s(tec_field()) ?>" value="<?= s($f['desde']) ?>">
                        </label>
                    </div>
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px"><input type="checkbox" name="simular" value="1" data-fib-simular> Solo comprobar (no guarda nada: muestra qué pasaría)</label>
                    <div class="tec-card" data-fib-import-res hidden style="font-size:13px"></div>
                    <p class="<?= s(tec_help('sm')) ?>">Plantilla: <a href="<?= s(tec_action_url($VISTA, 'ordenes_export', ['plantilla' => 1, 'formato' => 'xlsx'])) ?>" hx-boost="false" target="_blank" rel="noopener">Excel (.xlsx)</a> · <a href="<?= s(tec_action_url($VISTA, 'ordenes_export', ['plantilla' => 1, 'formato' => 'csv'])) ?>" hx-boost="false" target="_blank" rel="noopener">CSV</a></p>
                </div>
                <div class="tec-modal__foot">
                    <button type="button" class="<?= s(tec_btn('secondary', 'md')) ?>" data-tec-close>Cerrar</button>
                    <button type="submit" class="<?= s(tec_btn('primary', 'md')) ?>"><?= tec_icon('upload') ?><span data-fib-import-lbl>Importar</span></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal sincronizar -->
    <div class="tec-modal" id="m-fib-sync" hidden role="dialog" aria-modal="true" aria-labelledby="m-fib-sync-t">
        <div class="tec-modal__dialog" style="max-width:520px">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VISTA, 'ordenes_sync')) ?>">
                <div class="tec-modal__head"><h2 id="m-fib-sync-t" style="font-weight:800;font-size:16px;margin:0">Sincronizar con la API de la operadora</h2>
                    <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body space-y-3">
                    <?php $conApi = array_filter($operadoras, static fn($o) => (string) $o['conector'] === 'api_rest'); ?>
                    <?php if (!$conApi): ?>
                        <p style="font-size:13px;margin:0">Ninguna operadora tiene todavía la API configurada (Teleco y Obremo la tienen pedida). Cuando la den, se configura en <strong>Ajustes → Operadoras</strong> y aquí se descargan las órdenes de todos los técnicos de una vez. Mientras tanto usa <strong>Importar Excel</strong>.</p>
                    <?php endif; ?>
                    <label class="<?= s(tec_label()) ?>" style="display:block">Operadora
                        <select name="operadora_id" class="<?= s(tec_field('select')) ?>">
                            <option value="">Todas las que tienen API</option>
                            <?php foreach ($operadoras as $op): ?><option value="<?= (int) $op['id'] ?>"><?= s($op['nombre']) ?> — <?= s(tec_conectores()[(string) $op['conector']] ?? $op['conector']) ?><?= !empty($op['ultima_sync_at']) ? ' · última ' . s(tec_fecha_humana((string) $op['ultima_sync_at'])) : '' ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="<?= s(tec_label()) ?>" style="display:block">Fecha
                        <input type="date" name="fecha" class="<?= s(tec_field()) ?>" value="<?= s($f['desde']) ?>">
                    </label>
                </div>
                <div class="tec-modal__foot">
                    <button type="button" class="<?= s(tec_btn('secondary', 'md')) ?>" data-tec-close>Cancelar</button>
                    <button type="submit" class="<?= s(tec_btn('primary', 'md')) ?>"><?= tec_icon('refresh') ?>Sincronizar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
</div>

<script data-fragment-script="huerta-tec-ordenes">
(function () {
    var root = document.querySelector('[data-tec-fib]');
    if (!root || root.dataset.init === '1') { return; }
    root.dataset.init = '1';
    var cfg = JSON.parse(root.getAttribute('data-cfg') || '{}');
    var modRoot = root.closest('[data-module-root="huerta_erp"]');
    function q(s, b) { return (b || root).querySelector(s); }
    function qa(s, b) { return Array.prototype.slice.call((b || root).querySelectorAll(s)); }
    function norm(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }

    /* ── Selección y acciones masivas ── */
    function seleccion() { return qa('.tec-fib-sel:checked').map(function (c) { return c.value; }); }
    function pintarSel() {
        var ids = seleccion(); var bar = q('[data-fib-bulk]');
        if (bar) { bar.hidden = ids.length === 0; var n = q('[data-fib-nsel]'); if (n) { n.textContent = ids.length; } }
        qa('.tec-fib-card').forEach(function (c) { var cb = c.querySelector('.tec-fib-sel'); c.classList.toggle('is-sel', !!(cb && cb.checked)); });
    }
    function tras(res) {
        if (res && res.ok) { window.tecToast(res.message || 'Hecho.', 'success'); window.tecReload(); }
        else { window.tecToast((res && (res.error || res.message)) || 'No se pudo completar.', 'error'); }
    }
    function abrirEstado(ids, titulo) {
        var box = q('[data-fib-estado-ids]'); if (!box) { return; }
        box.innerHTML = ids.map(function (id) { return '<input type="hidden" name="ids[]" value="' + parseInt(id, 10) + '">'; }).join('');
        var t = q('[data-fib-estado-title]'); if (t) { t.textContent = titulo; }
        window.tecModal.open('m-fib-estado');
    }

    /* ── Modal de orden ── */
    var form = q('[data-fib-form]');
    function autoCom() {
        if (!form) { return; }
        var cod = (form.elements.codigo_externo.value || '').toUpperCase().trim(); var sel = form.elements.comercializadora_id; var hint = q('[data-fib-cod-hint]');
        var mejor = null, largo = 0;
        cfg.prefijos.forEach(function (c) { c.prefijos.forEach(function (p) { if (p && cod.indexOf(p) === 0 && p.length > largo) { mejor = c; largo = p.length; } }); });
        if (hint) { hint.textContent = mejor ? 'Comercializadora detectada: ' + mejor.nombre : (cod ? 'Prefijo no reconocido: elige la comercializadora' : ''); }
        if (mejor && (sel.value === '' || sel.dataset.auto === '1')) { sel.value = String(mejor.id); sel.dataset.auto = '1'; }
    }
    function autoAct() {
        if (!form) { return; }
        var t = norm(form.elements.tipo_trabajo.value); var sel = form.elements.actividad_id; var hint = q('[data-fib-act-hint]'); var op = parseInt(form.elements.operadora_id.value, 10) || null;
        if (!t) { if (hint) { hint.textContent = ''; } return; }
        var id = null;
        cfg.mapeo.forEach(function (m) { if (norm(m.t) === t && (m.o === null || m.o === op) && (id === null || m.o === op)) { id = m.a; } });
        if (id === null) { cfg.acts.forEach(function (a) { if (id === null && (norm(a.c) === t || norm(a.d) === t)) { id = a.id; } }); }
        if (id !== null && (sel.value === '' || sel.dataset.auto === '1')) { sel.value = String(id); sel.dataset.auto = '1'; }
        if (hint) { hint.textContent = id !== null ? 'Actividad deducida del tipo' : 'Tipo sin mapeo: elige la actividad (o se quedará sin producción)'; hint.style.color = id !== null ? '' : '#b45309'; }
    }
    function autoZona() {
        if (!form) { return; }
        var cp = (form.elements.codigo_postal.value || '').trim(); var sel = form.elements.zona_id; if (!cp || (sel.value !== '' && sel.dataset.auto !== '1')) { return; }
        var z = null; cfg.zonas.forEach(function (x) { x.cps.forEach(function (p) { if (z === null && (p === cp || (p.slice(-1) === '*' && cp.indexOf(p.slice(0, -1)) === 0))) { z = x.id; } }); });
        if (z !== null) { sel.value = String(z); sel.dataset.auto = '1'; }
    }
    function abrirOrden(datos) {
        if (!form) { return; }
        form.reset();
        ['comercializadora_id', 'actividad_id', 'zona_id'].forEach(function (n) { form.elements[n].dataset.auto = ''; });
        form.elements.id.value = '';
        form.elements.fecha.value = cfg.desde || cfg.hoy;
        form.elements.estado.value = 'pendiente';
        var del = q('[data-fib-form-del]');
        if (datos) {
            Object.keys(datos).forEach(function (k) { var el = form.elements[k]; if (el && datos[k] !== null && datos[k] !== undefined && el.type !== 'file') { el.value = String(datos[k]); } });
            if (datos.franja_inicio) { form.elements.franja_inicio.value = String(datos.franja_inicio).slice(0, 5); }
            if (datos.franja_fin) { form.elements.franja_fin.value = String(datos.franja_fin).slice(0, 5); }
        }
        var t = q('[data-fib-form-title]'); if (t) { t.textContent = datos ? 'Editar orden ' + (datos.codigo_externo || '') : 'Nueva orden'; }
        if (del) { del.hidden = !datos; del.dataset.id = datos ? datos.id : ''; }
        var h1 = q('[data-fib-cod-hint]'); if (h1) { h1.textContent = ''; } var h2 = q('[data-fib-act-hint]'); if (h2) { h2.textContent = ''; }
        if (!datos) { autoCom(); }
        window.tecModal.open('m-fib-orden');
    }
    function jsonDe(id) {
        var n = root.querySelector('[data-orden-id="' + parseInt(id, 10) + '"][data-fib-json]');
        try { return n ? JSON.parse(n.getAttribute('data-fib-json')) : null; } catch (e) { return null; }
    }
    if (form) {
        form.elements.codigo_externo.addEventListener('input', autoCom);
        form.elements.tipo_trabajo.addEventListener('change', autoAct);
        form.elements.tipo_trabajo.addEventListener('input', function () { clearTimeout(form.__t); form.__t = setTimeout(autoAct, 300); });
        form.elements.operadora_id.addEventListener('change', autoAct);
        form.elements.codigo_postal.addEventListener('input', autoZona);
        ['comercializadora_id', 'actividad_id', 'zona_id'].forEach(function (n) { form.elements[n].addEventListener('change', function () { this.dataset.auto = ''; }); });
    }

    /* ── Importador: resumen dentro del modal y recarga con el informe ── */
    var imp = q('[data-fib-import]');
    if (imp) {
        var sim = q('[data-fib-simular]', imp);
        if (sim) { sim.addEventListener('change', function () { var l = q('[data-fib-import-lbl]', imp); if (l) { l.textContent = sim.checked ? 'Comprobar' : 'Importar'; } }); }
        imp.addEventListener('tec:saved', function (e) {
            var r = e.detail || {}; var box = q('[data-fib-import-res]', imp);
            if (sim && sim.checked) { if (box) { box.hidden = false; box.textContent = r.message || ''; } return; }
            var rs = r.resumen || {};
            var url = 'router.php?view=' + cfg.vista + (rs.desde ? '&desde=' + rs.desde + '&hasta=' + (rs.hasta || rs.desde) : '') + '&imp=' + (rs.importacion_id || '');
            window.tecModal.close('m-fib-import');
            window.tecGo(url);
        });
    }

    /* ── Búsqueda en vivo (sustituye solo los resultados, sin perder el foco) ── */
    var filtros = q('[data-fib-filtros]'); var qInput = q('[data-fib-q]'); var tBusca = null, ctrl = null;
    function buscar() {
        if (!filtros) { return; }
        var params = new URLSearchParams(new FormData(filtros)); params.delete('p');
        Array.from(params.keys()).forEach(function (k) { if (params.get(k) === '') { params.delete(k); } });
        var url = 'router.php?' + params.toString();
        var res = q('[data-fib-results]'); if (res) { res.classList.add('tec-fib-busy'); }
        if (ctrl && ctrl.abort) { ctrl.abort(); }
        ctrl = window.AbortController ? new AbortController() : null;
        fetch(url, { credentials: 'same-origin', headers: { 'HX-Request': 'true', 'HX-Target': 'main-content' }, signal: ctrl ? ctrl.signal : undefined })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nuevo = doc.querySelector('[data-fib-results]');
                if (nuevo && res) { res.innerHTML = nuevo.innerHTML; res.classList.remove('tec-fib-busy'); if (window.htmx) { window.htmx.process(res); } pintarSel(); }
                if (modRoot) { modRoot.setAttribute('data-tec-url', url); }
                try { history.replaceState({}, '', url.replace(/^router\.php/, window.location.pathname.indexOf('admin.php') >= 0 ? 'admin.php' : 'router.php')); } catch (e) {}
            }).catch(function () { if (res) { res.classList.remove('tec-fib-busy'); } });
    }
    if (filtros) {
        filtros.addEventListener('change', function (e) {
            if (e.target.matches('select, input[type=date]')) {
                if (window.htmx) { window.htmx.trigger(filtros, 'submit'); } else if (filtros.requestSubmit) { filtros.requestSubmit(); }
            }
        });
    }
    if (qInput) {
        qInput.addEventListener('input', function () { clearTimeout(tBusca); tBusca = setTimeout(buscar, 350); });
        qInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(tBusca); buscar(); } });
    }

    /* ── Delegación de clics ── */
    root.addEventListener('change', function (e) {
        if (e.target.matches('.tec-fib-sel')) { pintarSel(); }
        if (e.target.matches('[data-fib-selgrp]')) { var sec = e.target.closest('.tec-fib-group'); qa('.tec-fib-sel', sec).forEach(function (c) { c.checked = e.target.checked; }); pintarSel(); }
        if (e.target.matches('[data-fib-selall]')) { qa('.tec-fib-sel').forEach(function (c) { c.checked = e.target.checked; }); pintarSel(); }
    });
    root.addEventListener('click', function (e) {
        var b;
        if ((b = e.target.closest('[data-fib-edit]'))) { e.preventDefault(); abrirOrden(jsonDe(b.getAttribute('data-fib-edit'))); return; }
        if ((b = e.target.closest('[data-fib-estado]'))) { e.preventDefault(); var d = jsonDe(b.getAttribute('data-fib-estado')); abrirEstado([b.getAttribute('data-fib-estado')], 'Cambiar estado de ' + (d ? d.codigo_externo : 'la orden')); return; }
        if ((b = e.target.closest('[data-fib-del]'))) { e.preventDefault(); window.tecPost(cfg.urlEliminar, { ids: [b.getAttribute('data-fib-del')] }).then(tras); return; }
        if ((b = e.target.closest('[data-fib-form-del]'))) { e.preventDefault(); window.tecModal.close('m-fib-orden'); window.tecPost(cfg.urlEliminar, { ids: [b.dataset.id] }).then(tras); return; }
        if (e.target.closest('[data-fib-bulk-none]')) { qa('.tec-fib-sel, [data-fib-selgrp], [data-fib-selall]').forEach(function (c) { c.checked = false; }); pintarSel(); return; }
        if (e.target.closest('[data-fib-bulk-asignar]')) {
            var s = q('[data-fib-bulk-tec]'); if (!s || s.value === '') { window.tecToast('Elige a qué técnico asignar.', 'error'); return; }
            window.tecPost(cfg.urlAsignar, { ids: seleccion(), tecnico_id: s.value }).then(tras); return;
        }
        if (e.target.closest('[data-fib-bulk-estado]')) { var ids = seleccion(); abrirEstado(ids, 'Cambiar estado de ' + ids.length + ' órdenes'); return; }
        if (e.target.closest('[data-fib-bulk-geo]')) { window.tecToast('Buscando coordenadas…'); window.tecPost(cfg.urlGeo, { ids: seleccion() }).then(tras); return; }
        if (e.target.closest('[data-fib-bulk-export]')) { window.open(cfg.urlExport + '&' + seleccion().map(function (i) { return 'ids[]=' + encodeURIComponent(i); }).join('&'), '_blank', 'noopener'); return; }
        if (e.target.closest('[data-fib-bulk-del]')) { window.tecPost(cfg.urlEliminar, { ids: seleccion() }).then(tras); return; }
        if (e.target.closest('[data-fib-geo-pend]')) { window.tecToast('Buscando coordenadas…'); window.tecPost(cfg.urlGeo, { pendientes: 1, desde: cfg.desde, hasta: cfg.hasta }).then(tras); return; }
    });
    var nueva = document.querySelector('[data-fib-nueva]');
    if (nueva && !nueva.dataset.init) { nueva.dataset.init = '1'; nueva.addEventListener('click', function () { abrirOrden(null); }); }
    pintarSel();
})();
</script>
<?php
tec_shell_close();
