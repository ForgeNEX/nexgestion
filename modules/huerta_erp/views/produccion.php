<?php
/**
 * tec_produccion — Producción y puntos.
 * Pestañas: registro (alta rápida ID + tipo, listado filtrable, validación masiva), hoja (réplica digital de la hoja
 * física "PRODUCCION ORANGE" por técnico y mes: editar/añadir líneas, importar CSV/XLSX, exportar XLSX) y resumen
 * (puntos por técnico/día/actividad, objetivo, importe operadora, pago destajo, ranking y gráfico).
 * Dominio en includes/tec_produccion.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_produccion.php';

$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$tab = (string) ($_GET['tab'] ?? 'registro');
$tab = in_array($tab, ['registro', 'hoja', 'resumen'], true) ? $tab : 'registro';
$f = tec_prod_filtros($_GET);
$tecnicos = tec_tecnicos($pdo, false);
$tecActivos = tec_tecnicos($pdo, true);
$operadoras = tec_operadoras($pdo, false);
$actividades = tec_actividades($pdo, '', true);
$estados = tec_produccion_estados();
$origenes = tec_origenes();
$puedeRegistrar = tec_puede('tec_produccion.registrar');
$puedeValidar = tec_puede('tec_produccion.validar');
$num = static fn(float $v, int $d = 2): string => tec_fmt_num($v, $d);

$filtrosUrl = array_filter([
    'periodo' => $f['periodo'], 'tecnico_id' => $f['tecnico_id'] ?: null, 'operadora_id' => $f['operadora_id'] ?: null,
    'estado' => $f['estado'], 'origen' => $f['origen'], 'actividad_id' => $f['actividad_id'] ?: null, 'q' => $f['q'],
], static fn($v) => $v !== null && $v !== '');

/** Opciones de actividades agrupadas (fibra por grupo, reformas aparte). */
$optActividades = static function (int $sel = 0, bool $vacio = true) use ($actividades): string {
    $h = $vacio ? '<option value="">— Tipo de trabajo —</option>' : '';
    $grupos = [];
    foreach ($actividades as $a) {
        $g = (string) $a['linea'] === 'reformas' ? 'Reformas / averías' : 'Fibra · ' . ucfirst((string) $a['grupo']);
        $grupos[$g][] = $a;
    }
    foreach ($grupos as $g => $lista) {
        $h .= '<optgroup label="' . s($g) . '">';
        foreach ($lista as $a) {
            $txt = $a['codigo'] . ' · ' . $a['descripcion'] . ((string) ($a['columna_hoja'] ?? '') !== '' ? ' [' . $a['columna_hoja'] . ']' : '');
            $h .= '<option value="' . (int) $a['id'] . '"' . ((int) $a['id'] === $sel ? ' selected' : '') . '>' . s($txt) . '</option>';
        }
        $h .= '</optgroup>';
    }
    return $h;
};
$optTecnicos = static function (int $sel = 0, string $vacio = '— Técnico —', bool $soloActivos = true) use ($tecnicos, $tecActivos): string {
    $h = $vacio !== '' ? '<option value="">' . s($vacio) . '</option>' : '';
    foreach ($soloActivos ? $tecActivos : $tecnicos as $t) {
        $h .= '<option value="' . (int) $t['id'] . '"' . ((int) $t['id'] === $sel ? ' selected' : '') . '>' . s(tec_tecnico_nombre($t)) . ($t['estado'] === 'baja' ? ' (baja)' : '') . '</option>';
    }
    return $h;
};
$optOperadoras = static function (int $sel = 0, string $vacio = '— Operadora —', bool $sinOp = false) use ($operadoras): string {
    $h = '<option value="">' . s($vacio) . '</option>';
    foreach ($operadoras as $o) {
        $h .= '<option value="' . (int) $o['id'] . '"' . ((int) $o['id'] === $sel ? ' selected' : '') . '>' . s($o['nombre']) . '</option>';
    }
    if ($sinOp) {
        $h .= '<option value="-1"' . ($sel === -1 ? ' selected' : '') . '>Sin operadora</option>';
    }
    return $h;
};

// Cabecera: acciones
$exportParams = $filtrosUrl + ['tipo' => $tab === 'resumen' ? 'resumen' : 'listado'];
$acciones = '';
if ($puedeRegistrar && $tab === 'registro') {
    $acciones .= '<button type="button" class="' . s(tec_btn('primary', 'sm')) . '" data-prod-new>' . tec_icon('plus') . 'Registrar producción</button>';
}
if ($tab !== 'hoja') {
    $acciones .= '<a class="' . s(tec_btn('secondary', 'sm')) . '" href="' . s(tec_action_url('tec_produccion', 'produccion_export', $exportParams)) . '" target="_blank" hx-boost="false" rel="noopener">' . tec_icon('download') . 'Exportar XLSX</a>';
}

tec_shell_open('tec_produccion', 'Producción y puntos', 'Registro de trabajos por ID de orden y tipo, hoja PRODUCCION ORANGE por técnico y resumen de puntos, importes y destajo.', $acciones, $module_action_result ?? null);
?>
<style>
[data-module-root="huerta_erp"] .tec-prod-tabs{display:flex;gap:4px;flex-wrap:wrap}
[data-module-root="huerta_erp"] .tec-prod-quick{display:grid;gap:10px;grid-template-columns:minmax(150px,1.1fr) 140px minmax(150px,1fr) minmax(220px,1.6fr) 80px auto auto;align-items:end}
@media (max-width:1100px){[data-module-root="huerta_erp"] .tec-prod-quick{grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}}
[data-module-root="huerta_erp"] .tec-prod-filtros{display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));align-items:end}
[data-module-root="huerta_erp"] .tec-prod-bulk{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:8px 10px;border-radius:10px;background:rgba(100,116,139,.07);margin-bottom:10px;font-size:13px}
[data-module-root="huerta_erp"] .tec-prod-check{display:inline-flex;align-items:center;gap:6px;font-size:13px;white-space:nowrap}
[data-module-root="huerta_erp"] .tec-prod-pag{display:flex;gap:6px;align-items:center;justify-content:flex-end;margin-top:10px;font-size:13px}
[data-module-root="huerta_erp"] .tec-prod-cod{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;font-weight:700}
/* Hoja PRODUCCION ORANGE: réplica de la hoja física */
[data-module-root="huerta_erp"] .tec-hoja-papel{background:#fff;color:#0f172a;border-radius:6px;padding:18px 18px 22px;box-shadow:0 1px 0 rgba(15,23,42,.05),0 8px 24px rgba(15,23,42,.06);border:1px solid rgba(100,116,139,.25)}
[data-module-root="huerta_erp"] .tec-hoja-titulo{text-align:center;font-size:22px;font-weight:600;letter-spacing:.03em;margin:0 0 10px}
[data-module-root="huerta_erp"] .tec-hoja-tecnico{display:flex;gap:24px;flex-wrap:wrap;align-items:baseline;font-size:15px;margin:0 0 14px 28px}
[data-module-root="huerta_erp"] .tec-hoja-tecnico b{font-weight:600;border-bottom:1.5px solid #0f172a;padding:0 18px 1px 6px;min-width:180px;display:inline-block}
[data-module-root="huerta_erp"] .tec-hoja-wrap{overflow-x:auto}
[data-module-root="huerta_erp"] table.tec-hoja{border-collapse:collapse;min-width:980px;width:100%;font-size:12px;color:#0f172a}
[data-module-root="huerta_erp"] table.tec-hoja th,[data-module-root="huerta_erp"] table.tec-hoja td{border:1px solid #1e293b;padding:3px 5px;height:24px}
[data-module-root="huerta_erp"] table.tec-hoja thead th{font-size:10.5px;font-weight:600;text-align:center;vertical-align:bottom;line-height:1.25;white-space:nowrap;background:#fff}
[data-module-root="huerta_erp"] table.tec-hoja thead th span{display:block;min-height:13px}
[data-module-root="huerta_erp"] table.tec-hoja td.c{text-align:center;font-variant-numeric:tabular-nums;font-weight:600}
[data-module-root="huerta_erp"] table.tec-hoja td.f{white-space:nowrap;width:78px;text-align:center}
[data-module-root="huerta_erp"] table.tec-hoja td.i{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11.5px;min-width:130px}
[data-module-root="huerta_erp"] table.tec-hoja tbody tr[data-hoja-edit]{cursor:pointer}
[data-module-root="huerta_erp"] table.tec-hoja tbody tr[data-hoja-edit]:hover td{background:#fff7ed}
[data-module-root="huerta_erp"] table.tec-hoja tr.pend td.f{box-shadow:inset 3px 0 0 #f59e0b}
[data-module-root="huerta_erp"] table.tec-hoja tr.nueva td{color:#94a3b8;text-align:center;font-size:11px}
[data-module-root="huerta_erp"] table.tec-hoja tfoot td{font-weight:800;background:#f1f5f9}
[data-module-root="huerta_erp"] table.tec-hoja th.x,[data-module-root="huerta_erp"] table.tec-hoja td.x{border:none;background:transparent;width:30px;padding:0 0 0 6px}
[data-module-root="huerta_erp"] .tec-hoja-leyenda{display:flex;gap:14px;flex-wrap:wrap;font-size:12px;opacity:.75;margin-top:10px}
[data-module-root="huerta_erp"] .tec-hoja-celdas{display:grid;gap:10px;align-items:end;grid-template-columns:repeat(auto-fill,minmax(120px,1fr))}
/* Resumen */
[data-module-root="huerta_erp"] .tec-prod-barra{height:6px;border-radius:99px;background:rgba(100,116,139,.18);overflow:hidden;min-width:70px}
[data-module-root="huerta_erp"] .tec-prod-barra i{display:block;height:100%;border-radius:99px}
[data-module-root="huerta_erp"] table.tec-matriz{border-collapse:separate;border-spacing:2px;font-size:11px}
[data-module-root="huerta_erp"] table.tec-matriz th{font-weight:600;opacity:.7;padding:2px 4px;white-space:nowrap;text-align:center}
[data-module-root="huerta_erp"] table.tec-matriz th.n{text-align:left;min-width:140px}
[data-module-root="huerta_erp"] table.tec-matriz td{min-width:30px;height:24px;text-align:center;border-radius:4px;font-variant-numeric:tabular-nums;font-weight:600}
[data-module-root="huerta_erp"] table.tec-matriz td.n{text-align:left;font-weight:600;white-space:nowrap;padding-right:8px}
[data-module-root="huerta_erp"] table.tec-matriz .ok{background:rgba(22,163,74,.2);color:#14532d}
[data-module-root="huerta_erp"] table.tec-matriz .med{background:rgba(245,158,11,.22);color:#78350f}
[data-module-root="huerta_erp"] table.tec-matriz .bajo{background:rgba(220,38,38,.15);color:#7f1d1d}
[data-module-root="huerta_erp"] table.tec-matriz .sinobj{background:rgba(37,99,235,.12);color:#1e3a8a}
[data-module-root="huerta_erp"] table.tec-matriz .fin{background:rgba(100,116,139,.06)}
[data-module-root="huerta_erp"] .tec-rank{display:inline-flex;width:24px;height:24px;border-radius:99px;align-items:center;justify-content:center;font-size:12px;font-weight:800;background:rgba(100,116,139,.12)}
[data-module-root="huerta_erp"] .tec-rank--1{background:#fde68a}
[data-module-root="huerta_erp"] .tec-rank--2{background:#e2e8f0}
[data-module-root="huerta_erp"] .tec-rank--3{background:#fed7aa}
</style>

<nav class="tec-prod-tabs ui-selectable-track inline-flex rounded-md p-1" aria-label="Pestañas de producción">
    <?php foreach (['registro' => 'Registro', 'hoja' => 'Hoja PRODUCCION ORANGE', 'resumen' => 'Resumen y puntos'] as $k => $lbl):
        $u = tec_url('tec_produccion', ['tab' => $k] + $filtrosUrl); ?>
        <a <?= tec_nav_attrs($u) ?> class="<?= s(ui_selectable_classes('segment')) ?> inline-flex h-8 items-center rounded-md px-3 text-sm font-semibold" <?= ui_selected_attribute($tab === $k, 'current') ?>><?= s($lbl) ?></a>
    <?php endforeach; ?>
</nav>

<?php
/* ═════════════════════════════ PESTAÑA REGISTRO ═════════════════════════════ */
if ($tab === 'registro'):
    $pagina = max(1, (int) ($_GET['pag'] ?? 1));
    $porPagina = 100;
    $l = tec_prod_listado($pdo, $f, $porPagina, ($pagina - 1) * $porPagina);
    $t = $l['totales'];
    $paginas = max(1, (int) ceil($l['total'] / $porPagina));
?>
<?php if ($puedeRegistrar): ?>
<section class="tec-card">
    <h2 class="tec-card__title"><?= tec_icon('plus') ?>Alta rápida <span class="tec-muted" style="font-weight:400">— como en la app: basta el ID de la orden y el tipo</span></h2>
    <form class="tec-prod-quick" data-tec-ajax data-prod-quick hx-boost="false" method="post" action="<?= s(tec_action_url('tec_produccion', 'produccion_guardar')) ?>">
        <label><span class="<?= s(tec_label('sm')) ?>">Técnico</span>
            <select name="tecnico_id" required class="<?= s(tec_field('select', 'md')) ?>"><?= $optTecnicos($f['tecnico_id']) ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Fecha</span>
            <input type="date" name="fecha" value="<?= s(tec_today()) ?>" required class="<?= s(tec_field('text', 'md')) ?>" data-prod-fecha></label>
        <label><span class="<?= s(tec_label('sm')) ?>">ID orden</span>
            <input type="text" name="codigo_orden" maxlength="80" placeholder="PP80062623231" autocomplete="off" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Tipo de trabajo</span>
            <select name="actividad_id" required class="<?= s(tec_field('select', 'md')) ?>"><?= $optActividades() ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Cant.</span>
            <input type="number" name="cantidad" value="1" min="0.01" step="0.01" class="<?= s(tec_field('number', 'md')) ?>"></label>
        <label class="tec-prod-check" style="height:40px"><input type="checkbox" name="festivo" value="1" class="<?= s(tec_field('choice')) ?>" data-prod-festivo <?= tec_es_festivo(tec_today()) ? 'checked' : '' ?>> Festivo</label>
        <button type="submit" class="<?= s(tec_btn('primary', 'md')) ?>"><?= tec_icon('check') ?>Registrar</button>
    </form>
    <p class="<?= s(tec_help('sm')) ?>">La operadora y la orden se enlazan solas si el ID existe en Órdenes. Queda <b>pendiente</b> hasta que se valide.</p>
</section>
<?php endif; ?>

<section class="tec-card">
    <form class="tec-prod-filtros" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <input type="hidden" name="view" value="tec_produccion"><input type="hidden" name="tab" value="registro">
        <label><span class="<?= s(tec_label('sm')) ?>">Periodo</span><input type="month" name="periodo" value="<?= s($f['periodo']) ?>" class="<?= s(tec_field('text', 'sm')) ?>"></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Técnico</span><select name="tecnico_id" class="<?= s(tec_field('select', 'sm')) ?>"><?= $optTecnicos($f['tecnico_id'], 'Todos', false) ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Operadora</span><select name="operadora_id" class="<?= s(tec_field('select', 'sm')) ?>"><?= $optOperadoras($f['operadora_id'], 'Todas', true) ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Estado</span><select name="estado" class="<?= s(tec_field('select', 'sm')) ?>">
            <option value="">Pendiente + validada</option>
            <?php foreach ($estados as $k => $e): ?><option value="<?= s($k) ?>" <?= $f['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?>
            <option value="todos" <?= $f['estado'] === 'todos' ? 'selected' : '' ?>>Todas (incl. rechazadas)</option>
        </select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Origen</span><select name="origen" class="<?= s(tec_field('select', 'sm')) ?>"><option value="">Todos</option>
            <?php foreach ($origenes as $k => $o): ?><option value="<?= s($k) ?>" <?= $f['origen'] === $k ? 'selected' : '' ?>><?= s($o) ?></option><?php endforeach; ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Actividad</span><select name="actividad_id" class="<?= s(tec_field('select', 'sm')) ?>"><?= str_replace('— Tipo de trabajo —', 'Todas', $optActividades($f['actividad_id'])) ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">ID orden</span><input type="search" name="q" value="<?= s($f['q']) ?>" placeholder="Buscar ID" class="<?= s(tec_field('text', 'sm')) ?>"></label>
        <div style="display:flex;gap:6px"><button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('search') ?>Filtrar</button>
            <a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'registro'])) ?> class="<?= s(tec_btn('ghost', 'sm')) ?>">Limpiar</a></div>
    </form>
</section>

<div class="tec-kpis">
    <div class="tec-kpi"><div class="tec-kpi__label">Líneas</div><div class="tec-kpi__value"><?= number_format((int) ($t['lineas'] ?? 0), 0, ',', '.') ?></div><div class="tec-kpi__sub"><?= s(tec_fecha_humana($f['desde'])) ?> – <?= s(tec_fecha_humana($f['hasta'])) ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Puntos</div><div class="tec-kpi__value"><?= s($num((float) ($t['puntos'] ?? 0), 1)) ?></div><div class="tec-kpi__sub"><?= s($num((float) ($t['cantidad'] ?? 0))) ?> uds.</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">A facturar a operadora</div><div class="tec-kpi__value"><?= s(tec_money((int) ($t['importe_cents'] ?? 0))) ?></div><div class="tec-kpi__sub">según baremo</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Pago técnicos (destajo)</div><div class="tec-kpi__value"><?= s(tec_money((int) ($t['pago_cents'] ?? 0))) ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Pendientes de validar</div><div class="tec-kpi__value"><?= (int) ($t['pendientes'] ?? 0) ?></div>
        <?php if ((int) ($t['pendientes'] ?? 0) > 0 && $f['estado'] !== 'pendiente'): ?><div class="tec-kpi__sub"><a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'registro', 'estado' => 'pendiente'] + $filtrosUrl)) ?> class="underline">Ver pendientes</a></div><?php endif; ?></div>
</div>

<section class="tec-card">
    <?php if ($puedeValidar || $puedeRegistrar): ?>
    <div class="tec-prod-bulk" data-prod-bulkbar>
        <label class="tec-prod-check"><input type="checkbox" data-prod-all class="<?= s(tec_field('choice')) ?>"> Seleccionar página</label>
        <span class="tec-muted" data-prod-selcount>0 seleccionadas</span>
        <span style="flex:1"></span>
        <?php if ($puedeValidar): ?>
            <button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-prod-bulk="validar"><?= tec_icon('check') ?>Validar</button>
            <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-prod-bulk="rechazar"><?= tec_icon('x') ?>Rechazar…</button>
            <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-prod-bulk="pendiente">Devolver a pendiente</button>
        <?php endif; ?>
        <button type="button" class="<?= s(tec_btn('danger', 'sm')) ?>" data-prod-bulk="eliminar"><?= tec_icon('trash') ?>Eliminar</button>
    </div>
    <?php endif; ?>
    <?php if ($l['filas'] === []): ?>
        <div class="tec-empty">No hay producción con estos filtros.</div>
    <?php else: ?>
    <div class="tec-table-wrap">
        <table class="tec-table">
            <thead><tr>
                <th style="width:28px"></th><th>Fecha</th><th>Técnico</th><th>ID orden</th><th>Tipo de trabajo</th><th class="num">Cant.</th><th class="num">Puntos</th>
                <th class="num">Importe</th><th class="num">Pago téc.</th><th>Operadora</th><th>Origen</th><th>Estado</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($l['filas'] as $r):
                $e = $estados[$r['estado']] ?? ['label' => $r['estado'], 'tone' => 'neutral'];
                $json = tec_json(['id' => (int) $r['id'], 'tecnico_id' => (int) $r['tecnico_id'], 'fecha' => substr((string) $r['fecha'], 0, 10), 'codigo_orden' => (string) $r['codigo_orden'],
                    'actividad_id' => (int) $r['actividad_id'], 'cantidad' => (float) $r['cantidad'], 'festivo' => (int) $r['festivo'], 'operadora_id' => (int) $r['operadora_id'], 'notas' => (string) $r['notas']]);
            ?>
                <tr>
                    <td><input type="checkbox" data-prod-chk value="<?= (int) $r['id'] ?>" class="<?= s(tec_field('choice')) ?>" aria-label="Seleccionar línea"></td>
                    <td style="white-space:nowrap"><?= s(tec_fecha_humana((string) $r['fecha'])) ?> <span class="tec-muted"><?= s(tec_dia_semana(substr((string) $r['fecha'], 0, 10))) ?></span></td>
                    <td><a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'registro', 'tecnico_id' => (int) $r['tecnico_id']] + $filtrosUrl)) ?>><?= s(trim($r['tec_nombre'] . ' ' . $r['tec_apellidos'])) ?></a></td>
                    <td class="tec-prod-cod"><?= s((string) $r['codigo_orden'] ?: '—') ?></td>
                    <td><span class="tec-prod-cod"><?= s((string) $r['act_codigo']) ?></span> <?= s((string) $r['act_descripcion']) ?><?= (int) $r['festivo'] === 1 ? ' ' . tec_badge('Festivo', 'special') : '' ?></td>
                    <td class="num"><?= s($num((float) $r['cantidad'])) ?></td>
                    <td class="num"><?= s($num((float) $r['puntos'])) ?></td>
                    <td class="num"><?= s(tec_money((int) $r['importe_cents'])) ?></td>
                    <td class="num"><?= s(tec_money((int) $r['pago_tecnico_cents'])) ?></td>
                    <td><?= s((string) ($r['operadora_nombre'] ?? '')) ?: '<span class="tec-muted">—</span>' ?></td>
                    <td><span class="tec-muted"><?= s($origenes[$r['origen']] ?? $r['origen']) ?></span></td>
                    <td><?= tec_badge($e['label'], $e['tone']) ?><?php if ($r['estado'] === 'rechazado' && (string) $r['motivo_rechazo'] !== ''): ?><div class="tec-muted" style="max-width:220px"><?= s((string) $r['motivo_rechazo']) ?></div><?php endif; ?></td>
                    <td style="white-space:nowrap">
                        <?php if ($puedeRegistrar): ?>
                            <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-prod-edit="<?= s($json) ?>" title="Editar" aria-label="Editar"><?= tec_icon('edit') ?></button>
                            <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-prod-del="<?= (int) $r['id'] ?>" title="Eliminar" aria-label="Eliminar"><?= tec_icon('trash') ?></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($paginas > 1): ?>
        <div class="tec-prod-pag">
            <span class="tec-muted">Página <?= $pagina ?> de <?= $paginas ?> · <?= number_format($l['total'], 0, ',', '.') ?> líneas</span>
            <?php if ($pagina > 1): ?><a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'registro', 'pag' => $pagina - 1] + $filtrosUrl)) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">‹ Anterior</a><?php endif; ?>
            <?php if ($pagina < $paginas): ?><a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'registro', 'pag' => $pagina + 1] + $filtrosUrl)) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">Siguiente ›</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php endif; ?>
</section>

<!-- Modal alta / edición -->
<div class="tec-modal" id="m-prod" hidden>
    <div class="tec-modal__dialog">
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_produccion', 'produccion_guardar')) ?>" data-prod-form>
            <div class="tec-modal__head"><strong data-prod-form-title>Registrar producción</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
            <div class="tec-modal__body tec-form-grid">
                <input type="hidden" name="id" value="">
                <label><span class="<?= s(tec_label('sm')) ?>">Técnico *</span><select name="tecnico_id" required class="<?= s(tec_field('select')) ?>"><?= $optTecnicos(0, '— Técnico —', false) ?></select></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Fecha *</span><input type="date" name="fecha" required value="<?= s(tec_today()) ?>" class="<?= s(tec_field('text')) ?>" data-prod-fecha></label>
                <label><span class="<?= s(tec_label('sm')) ?>">ID orden</span><input type="text" name="codigo_orden" maxlength="80" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></label>
                <label style="grid-column:1/-1"><span class="<?= s(tec_label('sm')) ?>">Tipo de trabajo *</span><select name="actividad_id" required class="<?= s(tec_field('select')) ?>"><?= $optActividades() ?></select></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Cantidad</span><input type="number" name="cantidad" value="1" min="0.01" step="0.01" class="<?= s(tec_field('number')) ?>"></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Operadora</span><select name="operadora_id" class="<?= s(tec_field('select')) ?>"><?= $optOperadoras(0, 'Automática (por ID de orden)') ?></select></label>
                <label class="tec-prod-check" style="align-self:end;height:40px"><input type="checkbox" name="festivo" value="1" class="<?= s(tec_field('choice')) ?>" data-prod-festivo> Festivo / fin de semana</label>
                <label style="grid-column:1/-1"><span class="<?= s(tec_label('sm')) ?>">Notas</span><textarea name="notas" rows="2" maxlength="1000" class="<?= s(tec_field('textarea')) ?>"></textarea></label>
                <p class="<?= s(tec_help('sm')) ?>" style="grid-column:1/-1">Puntos, importe y pago se calculan con el baremo vigente. Si cambias tipo, cantidad o festivo de una línea validada vuelve a pendiente.</p>
            </div>
            <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary', 'sm')) ?>">Guardar</button></div>
        </form>
    </div>
</div>

<!-- Modal rechazo -->
<div class="tec-modal" id="m-prod-rechazo" hidden>
    <div class="tec-modal__dialog" style="max-width:480px">
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_produccion', 'produccion_validar')) ?>">
            <div class="tec-modal__head"><strong>Rechazar producción</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
            <div class="tec-modal__body">
                <input type="hidden" name="op" value="rechazar"><input type="hidden" name="ids" value="" data-prod-rechazo-ids>
                <p class="tec-muted" data-prod-rechazo-txt style="margin:0 0 8px"></p>
                <label><span class="<?= s(tec_label('sm')) ?>">Motivo *</span><textarea name="motivo" rows="3" required maxlength="500" placeholder="Ej.: la operadora no lo reconoce / duplicado / tipo incorrecto" class="<?= s(tec_field('textarea')) ?>"></textarea></label>
            </div>
            <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('danger', 'sm')) ?>">Rechazar</button></div>
        </form>
    </div>
</div>

<?php
/* ═════════════════════════════ PESTAÑA HOJA ═════════════════════════════ */
elseif ($tab === 'hoja'):
    $tecId = $f['tecnico_id'] ?: (int) (array_key_first($tecActivos) ?? 0);
    $tec = $tecId > 0 ? ($tecnicos[$tecId] ?? null) : null;
    $h = $tec ? tec_prod_hoja_datos($pdo, $tecId, $f['periodo']) : null;
    $cols = $h ? $h['columnas'] : array_fill_keys(TEC_PROD_HOJA_COLUMNAS, ['actividad_id' => null, 'codigo' => null, 'ids' => []]);
    $mesTxt = (static function (string $p): string {
        $m = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return ucfirst($m[(int) substr($p, 5, 2)]) . ' ' . substr($p, 0, 4);
    })($f['periodo']);
    $cab = static function (string $c): string {
        $p = explode(' ', $c, 2);
        return count($p) === 2 ? '<span>' . s($p[0]) . '</span><span>' . s($p[1]) . '</span>' : '<span></span><span>' . s($c) . '</span>';
    };
?>
<section class="tec-card">
    <form class="tec-prod-filtros" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <input type="hidden" name="view" value="tec_produccion"><input type="hidden" name="tab" value="hoja">
        <label><span class="<?= s(tec_label('sm')) ?>">Técnico</span><select name="tecnico_id" class="<?= s(tec_field('select', 'sm')) ?>" data-prod-autosubmit><?= $optTecnicos($tecId, '', false) ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Mes</span><input type="month" name="periodo" value="<?= s($f['periodo']) ?>" class="<?= s(tec_field('text', 'sm')) ?>" data-prod-autosubmit></label>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
            <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>">Ver hoja</button>
            <?php if ($tec): ?>
                <?php if ($puedeRegistrar): ?>
                    <button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-hoja-new><?= tec_icon('plus') ?>Añadir línea</button>
                    <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-open="m-hoja-imp"><?= tec_icon('upload') ?>Importar hoja</button>
                <?php endif; ?>
                <a class="<?= s(tec_btn('secondary', 'sm')) ?>" href="<?= s(tec_action_url('tec_produccion', 'produccion_export', ['tipo' => 'hoja', 'tecnico_id' => $tecId, 'periodo' => $f['periodo']])) ?>" target="_blank" hx-boost="false" rel="noopener"><?= tec_icon('download') ?>Exportar XLSX</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<?php if (!$tec): ?>
    <div class="tec-card tec-empty">Da de alta técnicos para ver su hoja de producción.</div>
<?php else:
    $totalLineas = count($h['filas']);
    $totalUds = array_sum($h['totales']);
?>
<div class="tec-hoja-papel">
    <h2 class="tec-hoja-titulo">PRODUCCION ORANGE</h2>
    <div class="tec-hoja-tecnico"><span>TECNICO:<b><?= s(mb_strtoupper(tec_tecnico_nombre($tec))) ?></b></span><span class="tec-muted"><?= s($mesTxt) ?> · <?= $totalLineas ?> órdenes · <?= s($num((float) $totalUds)) ?> uds.</span></div>
    <div class="tec-hoja-wrap">
        <table class="tec-hoja">
            <thead><tr>
                <th><span></span><span>FECHA</span></th><th><span></span><span>ID</span></th>
                <?php foreach ($cols as $c => $def): ?><th title="<?= s($def['codigo'] ? $def['codigo'] : 'Sin actividad en el baremo') ?>"><?= $cab($c) ?></th><?php endforeach; ?>
                <th class="x"></th>
            </tr></thead>
            <tbody>
            <?php foreach ($h['filas'] as $fl):
                $pend = isset($fl['estados']['pendiente']);
                $json = tec_json(['fecha' => $fl['fecha'], 'codigo' => $fl['codigo'], 'celdas' => $fl['celdas']]);
            ?>
                <tr class="<?= $pend ? 'pend' : '' ?>" <?= $puedeRegistrar ? 'data-hoja-edit="' . s($json) . '"' : '' ?> title="<?= $pend ? 'Con líneas pendientes de validar' : 'Validada' ?>">
                    <td class="f"><?= s(tec_fecha_humana($fl['fecha'])) ?></td>
                    <td class="i"><?= s($fl['codigo']) ?></td>
                    <?php foreach ($cols as $c => $def): ?><td class="c"><?= isset($fl['celdas'][$c]) ? s($num((float) $fl['celdas'][$c])) : '' ?></td><?php endforeach; ?>
                    <td class="x"><?php if ($puedeRegistrar): ?><span class="tec-muted"><?= tec_icon('edit') ?></span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($puedeRegistrar): for ($i = 0; $i < ($totalLineas ? 2 : 6); $i++): ?>
                <tr class="nueva" data-hoja-edit="{}"><td class="f"></td><td class="i"><?= $i === 0 ? '+ añadir línea' : '' ?></td><?php foreach ($cols as $c => $def): ?><td></td><?php endforeach; ?><td class="x"></td></tr>
            <?php endfor; endif; ?>
            </tbody>
            <tfoot><tr><td class="f">TOTAL</td><td class="i"><?= $totalLineas ?> órdenes</td>
                <?php foreach ($cols as $c => $def): ?><td class="c"><?= ($h['totales'][$c] ?? 0) > 0 ? s($num((float) $h['totales'][$c])) : '' ?></td><?php endforeach; ?><td class="x"></td></tr></tfoot>
        </table>
    </div>
    <div class="tec-hoja-leyenda">
        <span><span class="tec-dot" style="background:#f59e0b"></span> Línea con producción pendiente de validar</span>
        <span>Pulsa una fila para corregirla; las celdas son cantidades por columna.</span>
        <?php if ($h['sin_columna'] !== []): ?>
            <span><?= tec_icon('alert') ?> Fuera de la hoja (actividades sin columna): <?php $p = []; foreach ($h['sin_columna'] as $cod => $q) { $p[] = s($cod) . ' × ' . s($num((float) $q)); } echo implode(', ', $p); ?> — míralas en Registro.</span>
        <?php endif; ?>
    </div>
</div>

<!-- Modal línea de la hoja -->
<div class="tec-modal" id="m-hoja" hidden>
    <div class="tec-modal__dialog tec-modal__dialog--wide">
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_produccion', 'produccion_guardar')) ?>" data-hoja-form>
            <div class="tec-modal__head"><strong data-hoja-title>Línea de la hoja · <?= s(tec_tecnico_nombre($tec)) ?></strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
            <div class="tec-modal__body">
                <input type="hidden" name="modo" value="hoja"><input type="hidden" name="tecnico_id" value="<?= (int) $tecId ?>">
                <input type="hidden" name="fecha_orig" value=""><input type="hidden" name="codigo_orig" value="">
                <div class="tec-form-grid" style="margin-bottom:14px">
                    <label><span class="<?= s(tec_label('sm')) ?>">FECHA *</span><input type="date" name="fecha" required value="<?= s(min(tec_today(), $h['hasta'])) ?>" class="<?= s(tec_field('text')) ?>"></label>
                    <label><span class="<?= s(tec_label('sm')) ?>">ID *</span><input type="text" name="codigo_orden" required maxlength="80" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></label>
                    <label><span class="<?= s(tec_label('sm')) ?>">Operadora (líneas nuevas)</span><select name="operadora_id" class="<?= s(tec_field('select')) ?>"><?= $optOperadoras(0, 'Automática (por ID de orden)') ?></select></label>
                </div>
                <div class="tec-hoja-celdas">
                    <?php foreach ($cols as $c => $def): ?>
                        <label><span class="<?= s(tec_label('sm')) ?>"><?= s($c) ?> <span class="tec-muted"><?= s((string) ($def['codigo'] ?? '—')) ?></span></span>
                            <input type="number" min="0" step="0.01" name="celdas[<?= s($c) ?>]" data-hoja-celda="<?= s($c) ?>" class="<?= s(tec_field('number', 'sm')) ?>" <?= $def['actividad_id'] === null ? 'disabled title="Sin actividad en el baremo"' : '' ?>></label>
                    <?php endforeach; ?>
                </div>
                <p class="<?= s(tec_help('sm')) ?>">Deja a 0 o vacía una columna para quitarla. Las líneas nuevas entran como pendientes; si cambias la cantidad de una validada vuelve a pendiente.</p>
            </div>
            <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary', 'sm')) ?>">Guardar línea</button></div>
        </form>
    </div>
</div>

<!-- Modal importar hoja -->
<div class="tec-modal" id="m-hoja-imp" hidden>
    <div class="tec-modal__dialog" style="max-width:560px">
        <form data-tec-ajax hx-boost="false" method="post" enctype="multipart/form-data" action="<?= s(tec_action_url('tec_produccion', 'produccion_importar')) ?>">
            <div class="tec-modal__head"><strong>Importar hoja PRODUCCION ORANGE</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
            <div class="tec-modal__body" style="display:grid;gap:12px">
                <label><span class="<?= s(tec_label('sm')) ?>">Fichero (.xlsx o .csv) *</span><input type="file" name="file" required accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="<?= s(tec_field('text')) ?>" style="padding-top:6px"></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Técnico</span><select name="tecnico_id" class="<?= s(tec_field('select')) ?>"><?= $optTecnicos(0, 'El de la celda TECNICO: de la hoja', false) ?></select></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Operadora</span><select name="operadora_id" class="<?= s(tec_field('select')) ?>"><?= $optOperadoras(0, 'Automática (por ID de orden)') ?></select></label>
                <p class="<?= s(tec_help('sm')) ?>">Formato de la hoja física transcrita: fila 1 <code>PRODUCCION ORANGE; TECNICO:; nombre</code>, fila 2 <code>FECHA; ID; ALTA; ALTA 80; MONT; POSTE 20-60…</code> y una fila por orden con la cantidad (o una X) en su columna. El XLSX exportado de esta pantalla sirve de plantilla. Las líneas ya registradas no se duplican.</p>
            </div>
            <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary', 'sm')) ?>"><?= tec_icon('upload') ?>Importar</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
/* ═════════════════════════════ PESTAÑA RESUMEN ═════════════════════════════ */
else:
    $res = tec_prod_resumen_tecnicos($pdo, $f);
    $dias = tec_prod_resumen_dias($pdo, ['hasta' => min($f['hasta'], max($f['desde'], tec_today()))] + $f);
    $acts = tec_prod_resumen_actividades($pdo, $f);
    $totPts = array_sum(array_column($res, 'puntos'));
    $totImp = array_sum(array_column($res, 'importe_cents'));
    $totPago = array_sum(array_column($res, 'pago_cents'));
    $totTrab = array_sum(array_column($res, 'trabajos'));
    $diasTec = array_sum(array_column($res, 'dias'));
    $conObj = array_filter($res, static fn($r) => $r['cumplimiento_pct'] !== null);
    $sobreObj = count(array_filter($conObj, static fn($r) => $r['cumplimiento_pct'] >= 100));
    // Gráfico: puntos por día + objetivo (objetivo diario × técnicos con producción ese día)
    $objDia = [];
    foreach ($dias['dias'] as $d) {
        $o = 0.0;
        foreach ($dias['matriz'] as $tid => $porDia) {
            if (isset($porDia[$d], $res[$tid])) {
                $o += $res[$tid]['objetivo_dia'];
            }
        }
        $objDia[] = round($o, 2);
    }
    $chart = ['chart' => ['type' => 'bar'], 'series' => [['name' => 'Puntos', 'type' => 'bar', 'data' => array_values(array_map(static fn($v) => round((float) $v, 2), $dias['total_dia']))]],
        'xaxis' => ['categories' => array_map(static fn($d) => substr($d, 8, 2) . '/' . substr($d, 5, 2), $dias['dias'])]];
    if (array_sum($objDia) > 0) {
        $chart['series'][] = ['name' => 'Objetivo', 'type' => 'line', 'data' => $objDia];
    }
?>
<section class="tec-card">
    <form class="tec-prod-filtros" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <input type="hidden" name="view" value="tec_produccion"><input type="hidden" name="tab" value="resumen">
        <label><span class="<?= s(tec_label('sm')) ?>">Periodo</span><input type="month" name="periodo" value="<?= s($f['periodo']) ?>" class="<?= s(tec_field('text', 'sm')) ?>"></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Técnico</span><select name="tecnico_id" class="<?= s(tec_field('select', 'sm')) ?>"><?= $optTecnicos($f['tecnico_id'], 'Todos', false) ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Operadora</span><select name="operadora_id" class="<?= s(tec_field('select', 'sm')) ?>"><?= $optOperadoras($f['operadora_id'], 'Todas', true) ?></select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Estado</span><select name="estado" class="<?= s(tec_field('select', 'sm')) ?>">
            <option value="">Pendiente + validada</option><option value="validado" <?= $f['estado'] === 'validado' ? 'selected' : '' ?>>Solo validada</option><option value="pendiente" <?= $f['estado'] === 'pendiente' ? 'selected' : '' ?>>Solo pendiente</option></select></label>
        <div><button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('search') ?>Ver</button></div>
    </form>
</section>

<div class="tec-kpis">
    <div class="tec-kpi"><div class="tec-kpi__label">Puntos</div><div class="tec-kpi__value"><?= s($num($totPts, 1)) ?></div><div class="tec-kpi__sub"><?= count($res) ?> técnicos · <?= $diasTec ?> jornadas</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Trabajos</div><div class="tec-kpi__value"><?= number_format($totTrab, 0, ',', '.') ?></div><div class="tec-kpi__sub"><?= $diasTec > 0 ? s($num($totTrab / $diasTec, 1)) . ' por jornada' : '—' ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">A facturar a operadora</div><div class="tec-kpi__value"><?= s(tec_money($totImp)) ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Pago técnicos (destajo)</div><div class="tec-kpi__value"><?= s(tec_money($totPago)) ?></div><div class="tec-kpi__sub">margen <?= s(tec_money($totImp - $totPago)) ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Media puntos / jornada</div><div class="tec-kpi__value"><?= $diasTec > 0 ? s($num($totPts / $diasTec, 2)) : '—' ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Sobre objetivo</div><div class="tec-kpi__value"><?= $conObj ? $sobreObj . ' / ' . count($conObj) : '—' ?></div><div class="tec-kpi__sub"><?= $conObj ? 'técnicos ≥ 100 %' : 'sin objetivo configurado' ?></div></div>
</div>

<section class="tec-card">
    <h2 class="tec-card__title"><?= tec_icon('calendar') ?>Puntos por día<?= $f['tecnico_id'] && isset($tecnicos[$f['tecnico_id']]) ? ' · ' . s(tec_tecnico_nombre($tecnicos[$f['tecnico_id']])) : '' ?></h2>
    <?php if ($totPts <= 0): ?><div class="tec-empty">Sin producción en el periodo.</div>
    <?php else: ?><div data-crm-chart="echarts" data-chart-height="280" style="height:280px" data-chart-config="<?= s(tec_json($chart)) ?>"></div><?php endif; ?>
</section>

<section class="tec-card">
    <h2 class="tec-card__title"><?= tec_icon('users') ?>Ranking de técnicos</h2>
    <?php if ($res === []): ?><div class="tec-empty">Sin producción en el periodo.</div><?php else: ?>
    <div class="tec-table-wrap"><table class="tec-table">
        <thead><tr><th>#</th><th>Técnico</th><th>Pago</th><th class="num">Días</th><th class="num">Trabajos</th><th class="num">Puntos</th><th class="num">Pts/día</th><th class="num">Objetivo/día</th><th>Cumplimiento</th><th class="num">A facturar</th><th class="num">Pago destajo</th><th class="num">Pend.</th></tr></thead>
        <tbody>
        <?php foreach ($res as $r):
            $pct = $r['cumplimiento_pct'];
            $col = $pct === null ? '#64748b' : ($pct >= 100 ? '#16a34a' : ($pct >= 75 ? '#f59e0b' : '#dc2626'));
            $mod = (string) ($r['tecnico']['modalidad_pago'] ?? 'fijo');
        ?>
            <tr>
                <td><span class="tec-rank tec-rank--<?= (int) $r['ranking'] ?>"><?= (int) $r['ranking'] ?></span></td>
                <td><a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'hoja', 'tecnico_id' => $r['tecnico_id'], 'periodo' => $f['periodo']])) ?> title="Ver su hoja"><?= s($r['nombre']) ?></a></td>
                <td><?= tec_badge(tec_modalidades_pago()[$mod] ?? $mod, $mod === 'fijo' ? 'neutral' : 'info') ?></td>
                <td class="num"><?= (int) $r['dias'] ?></td>
                <td class="num"><?= (int) $r['trabajos'] ?></td>
                <td class="num"><strong><?= s($num($r['puntos'], 1)) ?></strong></td>
                <td class="num"><?= s($num($r['puntos_dia'], 2)) ?></td>
                <td class="num"><?= $r['objetivo_dia'] > 0 ? s($num($r['objetivo_dia'], 1)) : '<span class="tec-muted">—</span>' ?></td>
                <td style="min-width:130px"><?php if ($pct !== null): ?><div style="display:flex;align-items:center;gap:6px"><div class="tec-prod-barra" style="flex:1"><i style="width:<?= min(100, max(2, (int) round($pct))) ?>%;background:<?= $col ?>"></i></div><span style="font-size:12px;font-weight:700;color:<?= $col ?>"><?= s($num($pct, 0)) ?> %</span></div><?php else: ?><span class="tec-muted">Sin objetivo</span><?php endif; ?></td>
                <td class="num"><?= s(tec_money($r['importe_cents'])) ?></td>
                <td class="num"<?= $mod === 'fijo' ? ' style="opacity:.55" title="Salario fijo: importe orientativo"' : '' ?>><?= s(tec_money($r['pago_cents'])) ?></td>
                <td class="num"><?= $r['pendientes'] > 0 ? tec_badge((string) $r['pendientes'], 'warning') : '0' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php if ($res !== []): ?>
<section class="tec-card">
    <h2 class="tec-card__title"><?= tec_icon('clock') ?>Puntos por técnico y día <span class="tec-muted" style="font-weight:400">— verde ≥ objetivo, ámbar ≥ 75 %, rojo por debajo</span></h2>
    <div style="overflow-x:auto">
        <table class="tec-matriz">
            <thead><tr><th class="n">Técnico</th><?php foreach ($dias['dias'] as $d): ?><th title="<?= s(tec_dia_semana($d)) ?>"><?= s(substr($d, 8, 2)) ?><br><span style="font-weight:400"><?= s(mb_substr(tec_dia_semana($d), 0, 1)) ?></span></th><?php endforeach; ?><th>Total</th></tr></thead>
            <tbody>
            <?php foreach ($res as $tid => $r): ?>
                <tr><td class="n"><?= s($r['nombre']) ?></td>
                <?php foreach ($dias['dias'] as $d):
                    $c = $dias['matriz'][$tid][$d] ?? null;
                    $cls = '';
                    if ($c) {
                        $o = $r['objetivo_dia'];
                        $cls = $o <= 0 ? 'sinobj' : ($c['puntos'] >= $o ? 'ok' : ($c['puntos'] >= 0.75 * $o ? 'med' : 'bajo'));
                    } elseif (tec_es_festivo($d)) {
                        $cls = 'fin';
                    }
                ?><td class="<?= $cls ?>" <?= $c ? 'title="' . s(tec_fecha_humana($d) . ': ' . $num($c['puntos']) . ' pts, ' . $c['lineas'] . ' líneas') . '"' : '' ?>><?= $c ? s($num($c['puntos'], 1)) : '' ?></td><?php endforeach; ?>
                <td><strong><?= s($num($r['puntos'], 1)) ?></strong></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="tec-card">
    <h2 class="tec-card__title"><?= tec_icon('barcode') ?>Por actividad (código MOI)</h2>
    <?php if ($acts === []): ?><div class="tec-empty">Sin producción en el periodo.</div><?php else: ?>
    <div class="tec-table-wrap"><table class="tec-table">
        <thead><tr><th>Código</th><th>Actividad</th><th>Columna hoja</th><th class="num">Líneas</th><th class="num">Cantidad</th><th class="num">Puntos</th><th class="num">A facturar</th><th class="num">Pago técnicos</th><th class="num">% puntos</th></tr></thead>
        <tbody>
        <?php foreach ($acts as $a): ?>
            <tr>
                <td class="tec-prod-cod"><a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'registro', 'actividad_id' => $a['actividad_id']] + $filtrosUrl)) ?>><?= s($a['codigo']) ?></a></td>
                <td><?= s($a['descripcion']) ?></td>
                <td><?= $a['columna_hoja'] !== '' ? s($a['columna_hoja']) : '<span class="tec-muted">—</span>' ?></td>
                <td class="num"><?= (int) $a['lineas'] ?></td>
                <td class="num"><?= s($num($a['cantidad'])) ?></td>
                <td class="num"><?= s($num($a['puntos'], 1)) ?></td>
                <td class="num"><?= s(tec_money($a['importe_cents'])) ?></td>
                <td class="num"><?= s(tec_money($a['pago_cents'])) ?></td>
                <td class="num"><?= $totPts > 0 ? s($num($a['puntos'] / $totPts * 100, 1)) . ' %' : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td></td><td><strong>Total</strong></td><td></td><td class="num"><strong><?= array_sum(array_column($acts, 'lineas')) ?></strong></td><td class="num"><strong><?= s($num(array_sum(array_column($acts, 'cantidad')))) ?></strong></td><td class="num"><strong><?= s($num($totPts, 1)) ?></strong></td><td class="num"><strong><?= s(tec_money($totImp)) ?></strong></td><td class="num"><strong><?= s(tec_money($totPago)) ?></strong></td><td></td></tr></tfoot>
    </table></div>
    <?php endif; ?>
</section>
<?php endif; ?>

<script data-fragment-script="huerta-tec_produccion">
(function () {
    var V = '1';
    if (window.__tecProdJs === V) { return; }
    window.__tecProdJs = V;
    var ACT_VAL = <?= json_encode(tec_action_url('tec_produccion', 'produccion_validar')) ?>;
    var ACT_DEL = <?= json_encode(tec_action_url('tec_produccion', 'produccion_eliminar')) ?>;
    function root() { return document.querySelector('[data-module-root="huerta_erp"][data-tec-view="tec_produccion"]'); }
    function esFinde(v) { if (!v) { return false; } var d = new Date(v + 'T12:00:00'); var n = d.getDay(); return n === 0 || n === 6; }
    function seleccion() { var r = root(); return r ? Array.prototype.map.call(r.querySelectorAll('[data-prod-chk]:checked'), function (c) { return c.value; }) : []; }
    function contar() { var r = root(); if (!r) { return; } var n = seleccion().length; var s = r.querySelector('[data-prod-selcount]'); if (s) { s.textContent = n + (n === 1 ? ' seleccionada' : ' seleccionadas'); } }
    function resultado(res) { if (res && res.ok) { window.tecToast(res.message || 'Hecho.', 'success'); window.tecReload(); } else { window.tecToast((res && (res.error || res.message)) || 'No se pudo completar.', 'error'); } }
    function rellenar(form, d) {
        Object.keys(d).forEach(function (k) {
            var el = form.elements[k]; if (!el) { return; }
            if (el.type === 'checkbox') { el.checked = !!Number(d[k]); } else { el.value = (d[k] === null || (k === 'operadora_id' && !d[k])) ? '' : d[k]; }
        });
    }

    document.addEventListener('change', function (e) {
        var r = root(); if (!r || !r.contains(e.target)) { return; }
        if (e.target.matches('[data-prod-autosubmit]') && e.target.form) { e.target.form.requestSubmit(); return; }
        if (e.target.matches('[data-prod-all]')) { r.querySelectorAll('[data-prod-chk]').forEach(function (c) { c.checked = e.target.checked; }); contar(); return; }
        if (e.target.matches('[data-prod-chk]')) { contar(); return; }
        if (e.target.matches('[data-prod-fecha]')) { var f = e.target.form && e.target.form.querySelector('[data-prod-festivo]'); if (f) { f.checked = esFinde(e.target.value); } }
        if (e.target.form && e.target.form.hasAttribute('data-prod-quick') && (e.target.name === 'tecnico_id' || e.target.name === 'fecha')) {
            try { sessionStorage.setItem('tecProdQuick', JSON.stringify({ tecnico_id: e.target.form.elements.tecnico_id.value, fecha: e.target.form.elements.fecha.value })); } catch (x) {}
        }
    });

    document.addEventListener('click', function (e) {
        var r = root(); if (!r || !e.target.closest || !r.contains(e.target)) { return; }
        var b = e.target.closest('[data-prod-new]');
        if (b) {
            var fm = r.querySelector('[data-prod-form]'); fm.reset(); fm.elements.id.value = '';
            r.querySelector('[data-prod-form-title]').textContent = 'Registrar producción';
            var fe = fm.querySelector('[data-prod-fecha]'); fm.querySelector('[data-prod-festivo]').checked = esFinde(fe.value);
            window.tecModal.open('m-prod'); return;
        }
        b = e.target.closest('[data-prod-edit]');
        if (b) {
            var fm2 = r.querySelector('[data-prod-form]'); fm2.reset();
            rellenar(fm2, JSON.parse(b.getAttribute('data-prod-edit')));
            r.querySelector('[data-prod-form-title]').textContent = 'Editar línea de producción';
            window.tecModal.open('m-prod'); return;
        }
        b = e.target.closest('[data-prod-del]');
        if (b) {
            var id = b.getAttribute('data-prod-del');
            window.tecConfirm('¿Eliminar esta línea de producción?', { tone: 'danger' }).then(function (ok) { if (ok) { window.tecPost(ACT_DEL, { ids: [id] }).then(resultado); } });
            return;
        }
        b = e.target.closest('[data-prod-bulk]');
        if (b) {
            var ids = seleccion(); var op = b.getAttribute('data-prod-bulk');
            if (!ids.length) { window.tecToast('Selecciona al menos una línea.', 'error'); return; }
            if (op === 'rechazar') {
                r.querySelector('[data-prod-rechazo-ids]').value = ids.join(',');
                r.querySelector('[data-prod-rechazo-txt]').textContent = ids.length + (ids.length === 1 ? ' línea seleccionada.' : ' líneas seleccionadas.');
                window.tecModal.open('m-prod-rechazo'); return;
            }
            if (op === 'eliminar') {
                window.tecConfirm('¿Eliminar ' + ids.length + (ids.length === 1 ? ' línea' : ' líneas') + ' de producción? No se puede deshacer.', { tone: 'danger' }).then(function (ok) { if (ok) { window.tecPost(ACT_DEL, { ids: ids }).then(resultado); } });
                return;
            }
            window.tecPost(ACT_VAL, { ids: ids, op: op }).then(resultado); return;
        }
        b = e.target.closest('[data-hoja-edit],[data-hoja-new]');
        if (b) {
            var hf = r.querySelector('[data-hoja-form]'); if (!hf) { return; }
            var d = b.hasAttribute('data-hoja-edit') ? JSON.parse(b.getAttribute('data-hoja-edit') || '{}') : {};
            var nueva = !d.codigo && !d.fecha;
            hf.querySelectorAll('[data-hoja-celda]').forEach(function (i) { var c = i.getAttribute('data-hoja-celda'); i.value = d.celdas && d.celdas[c] ? d.celdas[c] : ''; });
            hf.elements.fecha_orig.value = d.fecha || ''; hf.elements.codigo_orig.value = d.codigo || '';
            hf.elements.codigo_orden.value = d.codigo || '';
            if (d.fecha) { hf.elements.fecha.value = d.fecha; } else if (!hf.elements.fecha.dataset.def) { hf.elements.fecha.dataset.def = hf.elements.fecha.value; } else { hf.elements.fecha.value = hf.elements.fecha.dataset.def; }
            r.querySelector('[data-hoja-title]').textContent = nueva ? 'Añadir línea a la hoja' : 'Corregir línea ' + d.codigo;
            window.tecModal.open('m-hoja'); return;
        }
    });

    // Alta rápida: recuerda técnico y fecha entre registros (se repite mucho el mismo técnico/día).
    function restaurar() {
        var r = root(); var q = r && r.querySelector('[data-prod-quick]'); if (!q || q.dataset.init) { return; } q.dataset.init = '1';
        try { var m = JSON.parse(sessionStorage.getItem('tecProdQuick') || 'null'); if (m) { if (m.tecnico_id && !q.elements.tecnico_id.value) { q.elements.tecnico_id.value = m.tecnico_id; } if (m.fecha) { q.elements.fecha.value = m.fecha; q.querySelector('[data-prod-festivo]').checked = esFinde(m.fecha); } } } catch (x) {}
        if (q.elements.tecnico_id.value) { q.elements.codigo_orden.focus(); }
    }
    window.__tecProdRestaurar = restaurar;
    document.addEventListener('htmx:afterSettle', function () { setTimeout(restaurar, 0); });
})();
if (window.__tecProdRestaurar) { window.__tecProdRestaurar(); }
</script>
<?php
tec_shell_close();
