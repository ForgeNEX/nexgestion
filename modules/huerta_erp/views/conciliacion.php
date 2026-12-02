<?php
/**
 * tec_conciliacion — Conciliación con la operadora.
 * Importa el Excel mensual de liquidación (Periodo, Operadora, Tipo Mov, Contrata, Centro, ID Servicio, Descripción
 * Servicio, Cantidad, Extra Fest. Altas, Cant. Total) y lo cruza por código de servicio con la producción registrada
 * por los técnicos (pendiente + validada). Dominio en includes/tec_produccion.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_produccion.php';

$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$periodos = tec_prod_liquidacion_periodos($pdo);
$mesAnterior = (new DateTimeImmutable('first day of last month', tec_tz()))->format('Y-m');
$periodo = tec_periodo((string) ($_GET['periodo'] ?? ($periodos[0] ?? $mesAnterior)));
$operadoras = tec_operadoras($pdo, false);
$opId = (int) ($_GET['operadora_id'] ?? 0);
$opId = isset($operadoras[$opId]) ? $opId : 0;
$c = tec_prod_conciliacion($pdo, $periodo, $opId ?: null);
$k = $c['kpis'];
$importaciones = tec_prod_importaciones($pdo, 'liquidacion', 60);
$actividades = tec_actividades($pdo, '', false);
$tecnicos = tec_tecnicos($pdo, false);
$puedeGestionar = tec_puede('tec_conciliacion.gestionar');
$num = static fn(float $v, int $d = 2): string => tec_fmt_num($v, $d);
$signo = static fn(float $v, int $d = 2): string => ($v > 0 ? '+' : '') . tec_fmt_num($v, $d);
$meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$mesTxt = ucfirst($meses[(int) substr($periodo, 5, 2)]) . ' ' . substr($periodo, 0, 4);
if (!in_array($periodo, $periodos, true)) {
    $periodos[] = $periodo;
    rsort($periodos);
}

$acciones = '';
if ($puedeGestionar) {
    $acciones .= '<button type="button" class="' . s(tec_btn('primary', 'sm')) . '" data-tec-open="m-liq-imp">' . tec_icon('upload') . 'Importar liquidación</button>';
}
$acciones .= '<a class="' . s(tec_btn('secondary', 'sm')) . '" href="' . s(tec_action_url('tec_conciliacion', 'conciliacion_export', ['periodo' => $periodo, 'operadora_id' => $opId ?: null])) . '" target="_blank" hx-boost="false" rel="noopener">' . tec_icon('download') . 'Exportar XLSX</a>';

tec_shell_open('tec_conciliacion', 'Conciliación operadoras', 'Liquidación mensual de la operadora frente a la producción registrada por los técnicos, código a código.', $acciones, $module_action_result ?? null);
?>
<style>
[data-module-root="huerta_erp"] .tec-conc-filtros{display:flex;gap:10px;flex-wrap:wrap;align-items:end}
[data-module-root="huerta_erp"] .tec-conc-filtros label{min-width:170px}
[data-module-root="huerta_erp"] table[data-conc-tabla] td.num{white-space:nowrap}
[data-module-root="huerta_erp"] table[data-conc-tabla] td.desc{min-width:200px}
[data-module-root="huerta_erp"] .tec-conc-cod{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;font-weight:700;white-space:nowrap}
[data-module-root="huerta_erp"] table.tec-table tr.tec-conc-row{cursor:pointer}
[data-module-root="huerta_erp"] table.tec-table th.grp{text-align:center;border-bottom:none;padding-bottom:0}
[data-module-root="huerta_erp"] table.tec-table td.sep,[data-module-root="huerta_erp"] table.tec-table th.sep{border-left:1px solid rgba(100,116,139,.2)}
[data-module-root="huerta_erp"] .tec-conc-dif--pos{color:#b45309;font-weight:800}
[data-module-root="huerta_erp"] .tec-conc-dif--neg{color:#1d4ed8;font-weight:800}
[data-module-root="huerta_erp"] .tec-conc-det td{background:rgba(100,116,139,.05)!important}
[data-module-root="huerta_erp"] .tec-conc-ids{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px}
[data-module-root="huerta_erp"] .tec-conc-ids span{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;padding:1px 6px;border-radius:6px;background:rgba(100,116,139,.12)}
[data-module-root="huerta_erp"] .tec-conc-ids span.p{background:rgba(245,158,11,.18)}
[data-module-root="huerta_erp"] .tec-conc-chev{display:inline-block;transition:transform .15s;opacity:.5}
[data-module-root="huerta_erp"] tr[aria-expanded="true"] .tec-conc-chev{transform:rotate(90deg)}
[data-module-root="huerta_erp"] .tec-conc-map{display:grid;gap:8px;grid-template-columns:110px minmax(160px,1fr) minmax(200px,1.5fr) auto auto;align-items:center;padding:8px 0;border-top:1px solid rgba(100,116,139,.12)}
@media (max-width:900px){[data-module-root="huerta_erp"] .tec-conc-map{grid-template-columns:1fr}}
</style>

<section class="tec-card">
    <form class="tec-conc-filtros" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
        <input type="hidden" name="view" value="tec_conciliacion">
        <label><span class="<?= s(tec_label('sm')) ?>">Periodo liquidado</span>
            <select name="periodo" class="<?= s(tec_field('select', 'sm')) ?>" data-conc-autosubmit>
                <?php foreach ($periodos as $p): ?><option value="<?= s($p) ?>" <?= $p === $periodo ? 'selected' : '' ?>><?= s(ucfirst($meses[(int) substr($p, 5, 2)]) . ' ' . substr($p, 0, 4)) ?></option><?php endforeach; ?>
            </select></label>
        <label><span class="<?= s(tec_label('sm')) ?>">Operadora / contrata</span>
            <select name="operadora_id" class="<?= s(tec_field('select', 'sm')) ?>" data-conc-autosubmit>
                <option value="">Todas</option>
                <?php foreach ($operadoras as $o): ?><option value="<?= (int) $o['id'] ?>" <?= (int) $o['id'] === $opId ? 'selected' : '' ?>><?= s($o['nombre']) ?></option><?php endforeach; ?>
            </select></label>
        <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('search') ?>Ver</button>
        <span class="tec-muted" style="margin-left:auto">Registrado = producción del <?= s(tec_fecha_humana($c['desde'])) ?> al <?= s(tec_fecha_humana($c['hasta'])) ?> pendiente + validada (sin rechazadas).</span>
    </form>
</section>

<?php if (!$k['liquidacion']): ?>
<div class="tec-card" role="status" style="display:flex;gap:10px;align-items:center">
    <?= tec_icon('alert') ?><div><strong>No hay liquidación importada para <?= s($mesTxt) ?>.</strong> <span class="tec-muted">La operadora la envía a mes vencido (~10 días). Mientras tanto ves solo lo registrado.</span></div>
    <?php if ($puedeGestionar): ?><button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" style="margin-left:auto" data-tec-open="m-liq-imp"><?= tec_icon('upload') ?>Importar</button><?php endif; ?>
</div>
<?php endif; ?>

<div class="tec-kpis">
    <div class="tec-kpi"><div class="tec-kpi__label">Declara la operadora</div><div class="tec-kpi__value"><?= s($num($k['op_total'])) ?> <span style="font-size:13px;font-weight:600">uds.</span></div><div class="tec-kpi__sub"><?= s(tec_money($k['op_importe_cents'])) ?> según baremo</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Registrado por técnicos</div><div class="tec-kpi__value"><?= s($num($k['reg_total'])) ?> <span style="font-size:13px;font-weight:600">uds.</span></div><div class="tec-kpi__sub"><?= s(tec_money($k['reg_importe_cents'])) ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Diferencia</div><div class="tec-kpi__value <?= $k['diferencia'] > 0 ? 'tec-conc-dif--pos' : ($k['diferencia'] < 0 ? 'tec-conc-dif--neg' : '') ?>"><?= s($signo($k['diferencia'])) ?></div><div class="tec-kpi__sub"><?= (int) $k['cuadran'] ?> códigos cuadran · <?= (int) $k['descuadres'] ?> no</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">€ en riesgo</div><div class="tec-kpi__value" style="color:<?= $k['riesgo_cents'] > 0 ? '#b91c1c' : 'inherit' ?>"><?= s(tec_money($k['riesgo_cents'])) ?></div><div class="tec-kpi__sub">trabajo registrado que no liquidan<?= $k['exceso_cents'] > 0 ? ' · liquidan de más ' . s(tec_money($k['exceso_cents'])) : '' ?></div></div>
</div>

<?php if ($k['sin_operadora'] > 0): ?>
<div class="tec-card tec-muted" role="status"><?= tec_icon('alert') ?> Hay <strong><?= (int) $k['sin_operadora'] ?></strong> líneas de producción del periodo sin operadora asignada que no cuentan al filtrar por operadora.
    <a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'registro', 'periodo' => $periodo, 'operadora_id' => -1])) ?> class="underline">Revisarlas</a></div>
<?php endif; ?>

<?php if ($c['sin_actividad'] !== []): ?>
<section class="tec-card" style="border-color:rgba(245,158,11,.5)">
    <h2 class="tec-card__title"><?= tec_icon('alert') ?>Códigos de la liquidación que no están en el baremo (<?= count($c['sin_actividad']) ?>)</h2>
    <p class="tec-muted" style="margin:0 0 6px">Sin actividad no se pueden valorar ni cruzar con la producción. Mapéalos a una actividad existente o créalos en el baremo.</p>
    <?php foreach ($c['sin_actividad'] as $i => $sa): ?>
        <?php if ($puedeGestionar): ?>
        <form class="tec-conc-map" data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_conciliacion', 'liquidacion_mapear')) ?>">
            <input type="hidden" name="codigo" value="<?= s($sa['codigo']) ?>"><input type="hidden" name="operadora_id" value="<?= $opId ?: '' ?>"><input type="hidden" name="modo" value="mapear" data-conc-modo>
            <span class="tec-conc-cod"><?= s($sa['codigo']) ?></span>
            <span><?= s($sa['descripcion']) ?> <span class="tec-muted">· <?= s($num($sa['total'])) ?> uds.</span></span>
            <select name="actividad_id" class="<?= s(tec_field('select', 'sm')) ?>">
                <option value="">— Mapear a actividad existente —</option>
                <?php foreach ($actividades as $a): ?><option value="<?= (int) $a['id'] ?>"><?= s($a['codigo'] . ' · ' . $a['descripcion']) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>">Mapear</button>
            <button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-conc-crear="<?= s(tec_json($sa)) ?>"><?= tec_icon('plus') ?>Crear en baremo</button>
        </form>
        <?php else: ?>
            <div class="tec-conc-map"><span class="tec-conc-cod"><?= s($sa['codigo']) ?></span><span><?= s($sa['descripcion']) ?></span></div>
        <?php endif; ?>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="tec-card">
    <h2 class="tec-card__title"><?= tec_icon('check') ?>Conciliación <?= s($mesTxt) ?><?= $opId ? ' · ' . s($operadoras[$opId]['nombre']) : '' ?> <span class="tec-muted" style="font-weight:400">— pulsa un código para ver técnicos e IDs</span></h2>
    <?php if ($c['filas'] === []): ?>
        <div class="tec-empty">Ni liquidación ni producción registrada en <?= s($mesTxt) ?>.</div>
    <?php else: ?>
    <div class="tec-table-wrap">
        <table class="tec-table" data-conc-tabla>
            <thead>
                <tr><th colspan="2"></th><th colspan="3" class="grp sep">Operadora</th><th colspan="3" class="grp sep">Registrado técnicos</th><th colspan="3" class="grp sep">Cuadre</th><th colspan="3" class="grp sep">Importe (baremo)</th></tr>
                <tr><th>ID servicio</th><th>Descripción</th>
                    <th class="num sep">Cantidad</th><th class="num">Extra fest.</th><th class="num">Cant. total</th>
                    <th class="num sep">Validada</th><th class="num">Pendiente</th><th class="num">Total</th>
                    <th class="num sep">Dif.</th><th class="num">%</th><th>Estado</th>
                    <th class="num sep">Operadora</th><th class="num">Registrado</th><th class="num">Dif. €</th></tr>
            </thead>
            <tbody>
            <?php foreach ($c['filas'] as $i => $fl):
                $det = $fl['actividad_id'] !== null ? ($c['detalle'][$fl['actividad_id']] ?? []) : [];
                $cls = $fl['diferencia'] > 0.005 ? 'tec-conc-dif--pos' : ($fl['diferencia'] < -0.005 ? 'tec-conc-dif--neg' : '');
            ?>
                <tr class="tec-conc-row" data-conc-toggle="conc-det-<?= $i ?>" aria-expanded="false" tabindex="0">
                    <td><span class="tec-conc-chev">▸</span> <span class="tec-conc-cod"><?= s($fl['codigo']) ?></span><?= $fl['actividad_id'] === null ? ' ' . tec_badge('Sin baremo', 'warning') : '' ?></td>
                    <td class="desc"><?= s($fl['descripcion']) ?></td>
                    <td class="num sep"><?= $fl['op_total'] > 0 || $fl['op_cantidad'] > 0 ? s($num($fl['op_cantidad'])) : '<span class="tec-muted">—</span>' ?></td>
                    <td class="num"><?= $fl['op_extra'] > 0 ? s($num($fl['op_extra'])) : '' ?></td>
                    <td class="num"><strong><?= s($num($fl['op_total'])) ?></strong></td>
                    <td class="num sep"><?= s($num($fl['reg_validado'])) ?></td>
                    <td class="num"><?= $fl['reg_pendiente'] > 0 ? s($num($fl['reg_pendiente'])) : '' ?></td>
                    <td class="num"><strong><?= s($num($fl['reg_total'])) ?></strong></td>
                    <td class="num sep <?= $cls ?>"><?= abs($fl['diferencia']) < 0.005 ? '0' : s($signo($fl['diferencia'])) ?></td>
                    <td class="num <?= $cls ?>"><?= abs($fl['diferencia']) < 0.005 ? '' : s($signo($fl['pct'], 1)) . ' %' ?></td>
                    <td style="white-space:nowrap"><span class="tec-dot" style="background:<?= $fl['tone'] === 'success' ? '#16a34a' : ($fl['tone'] === 'warning' ? '#f59e0b' : '#dc2626') ?>"></span> <?= tec_badge($fl['estado'], $fl['tone']) ?></td>
                    <td class="num sep"><?= s(tec_money($fl['op_importe_cents'])) ?></td>
                    <td class="num"><?= s(tec_money($fl['reg_importe_cents'])) ?></td>
                    <td class="num <?= $cls ?>"><?= $fl['dif_importe_cents'] !== 0 ? s(tec_money($fl['dif_importe_cents'])) : '' ?></td>
                </tr>
                <tr class="tec-conc-det" id="conc-det-<?= $i ?>" hidden>
                    <td colspan="14">
                        <?php if ($fl['actividad_id'] === null): ?>
                            <span class="tec-muted">Mapea el código al baremo para cruzarlo con la producción.</span>
                        <?php elseif ($det === []): ?>
                            <span class="tec-muted">Ningún técnico ha registrado este código en el periodo<?= $opId ? ' para esta operadora' : '' ?>.</span>
                        <?php else:
                            uasort($det, static fn($a, $b) => $b['cantidad'] <=> $a['cantidad']); ?>
                            <table class="tec-table" style="background:transparent">
                                <thead><tr><th>Técnico</th><th class="num">Líneas</th><th class="num">Cantidad</th><th class="num">Validada</th><th>IDs de orden (ámbar = pendiente)</th></tr></thead>
                                <tbody>
                                <?php foreach ($det as $tid => $d): ?>
                                    <tr>
                                        <td style="white-space:nowrap"><a <?= tec_nav_attrs(tec_url('tec_produccion', ['tab' => 'registro', 'periodo' => $periodo, 'tecnico_id' => $tid, 'actividad_id' => $fl['actividad_id']])) ?>><?= s(isset($tecnicos[$tid]) ? tec_tecnico_nombre($tecnicos[$tid]) : 'Técnico #' . $tid) ?></a></td>
                                        <td class="num"><?= (int) $d['n'] ?></td><td class="num"><?= s($num($d['cantidad'])) ?></td><td class="num"><?= s($num($d['validado'])) ?></td>
                                        <td><div class="tec-conc-ids"><?php foreach (array_slice($d['ids'], 0, 40) as $x): ?><span class="<?= $x['estado'] === 'pendiente' ? 'p' : '' ?>" title="<?= s(tec_fecha_humana($x['fecha'])) ?>"><?= s($x['codigo'] !== '' ? $x['codigo'] : 'sin ID') ?></span><?php endforeach; ?><?= count($d['ids']) > 40 ? '<span>+' . (count($d['ids']) - 40) . ' más</span>' : '' ?></div></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td></td><td><strong>Total</strong></td><td class="sep"></td><td></td><td class="num"><strong><?= s($num($k['op_total'])) ?></strong></td><td class="sep"></td><td></td><td class="num"><strong><?= s($num($k['reg_total'])) ?></strong></td>
                <td class="num sep"><strong><?= s($signo($k['diferencia'])) ?></strong></td><td></td><td></td><td class="num sep"><strong><?= s(tec_money($k['op_importe_cents'])) ?></strong></td><td class="num"><strong><?= s(tec_money($k['reg_importe_cents'])) ?></strong></td><td></td></tr></tfoot>
        </table>
    </div>
    <p class="<?= s(tec_help('sm')) ?>">Diferencia = registrado − declarado. <b>Positiva</b>: trabajo hecho que la operadora no liquida (reclamar; cuenta como € en riesgo). <b>Negativa</b>: la operadora liquida más de lo registrado (falta registrar producción). Verde cuadra, ámbar ≤ 5 %, rojo &gt; 5 %.</p>
    <?php endif; ?>
</section>

<section class="tec-card">
    <h2 class="tec-card__title"><?= tec_icon('upload') ?>Liquidaciones importadas</h2>
    <?php if ($importaciones === []): ?><div class="tec-empty">Aún no se ha importado ninguna liquidación.</div><?php else: ?>
    <div class="tec-table-wrap"><table class="tec-table">
        <thead><tr><th>Importada</th><th>Periodo</th><th>Operadora</th><th>Fichero</th><th class="num">Líneas</th><th class="num">Con baremo</th><th class="num">Sin baremo</th><th class="num">Cant. total</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($importaciones as $im):
            $rj = json_decode((string) ($im['resumen_json'] ?? ''), true) ?: []; ?>
            <tr>
                <td style="white-space:nowrap"><?= s(tec_fecha_humana((string) $im['created_at'])) ?></td>
                <td><a <?= tec_nav_attrs(tec_url('tec_conciliacion', ['periodo' => (string) $im['periodo'], 'operadora_id' => $im['operadora_id'] ?: null])) ?>><?= s((string) $im['periodo']) ?></a></td>
                <td><?= s((string) ($im['operadora_nombre'] ?? '')) ?: '<span class="tec-muted">' . s((string) ($rj['operadora_texto'] ?? '—')) . '</span>' ?></td>
                <td class="tec-muted"><?= s((string) $im['fichero']) ?></td>
                <td class="num"><?= (int) $im['filas'] ?></td>
                <td class="num"><?= (int) $im['filas_ok'] ?></td>
                <td class="num"><?= (int) $im['filas_error'] > 0 ? tec_badge((string) $im['filas_error'], 'warning') : '0' ?></td>
                <td class="num"><?= isset($rj['cantidad_total']) ? s($num((float) $rj['cantidad_total'])) : '' ?></td>
                <td><?php if ($puedeGestionar): ?><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-conc-del="<?= (int) $im['id'] ?>" title="Eliminar importación" aria-label="Eliminar importación"><?= tec_icon('trash') ?></button><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php if ($puedeGestionar): ?>
<div class="tec-modal" id="m-liq-imp" hidden>
    <div class="tec-modal__dialog" style="max-width:560px">
        <form data-tec-ajax hx-boost="false" method="post" enctype="multipart/form-data" action="<?= s(tec_action_url('tec_conciliacion', 'liquidacion_importar')) ?>">
            <div class="tec-modal__head"><strong>Importar liquidación de la operadora</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
            <div class="tec-modal__body" style="display:grid;gap:12px">
                <label><span class="<?= s(tec_label('sm')) ?>">Excel de liquidación (.xlsx o .csv) *</span><input type="file" name="file" required accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="<?= s(tec_field('text')) ?>" style="padding-top:6px"></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Operadora / contrata que la envía</span><select name="operadora_id" class="<?= s(tec_field('select')) ?>">
                    <option value="">Detectar por la columna Operadora (o todas)</option>
                    <?php foreach ($operadoras as $o): ?><option value="<?= (int) $o['id'] ?>" <?= (int) $o['id'] === $opId ? 'selected' : '' ?>><?= s($o['nombre']) ?></option><?php endforeach; ?></select>
                    <span class="<?= s(tec_help('sm')) ?>">Si la eliges, se cruza solo con la producción de esa operadora.</span></label>
                <label class="tec-prod-check" style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="reemplazar" value="1" checked class="<?= s(tec_field('choice')) ?>"> Sustituir la liquidación ya importada del mismo periodo y operadora</label>
                <p class="<?= s(tec_help('sm')) ?>">Columnas: Periodo (2026_08) · Operadora · Tipo Mov · Contrata · Centro · ID Servicio · Descripción Servicio · Cantidad · Extra Fest. Altas · Cant. Total. Se admite el Excel tal cual lo manda la operadora.</p>
            </div>
            <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary', 'sm')) ?>"><?= tec_icon('upload') ?>Importar</button></div>
        </form>
    </div>
</div>

<div class="tec-modal" id="m-liq-crear" hidden>
    <div class="tec-modal__dialog" style="max-width:620px">
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_conciliacion', 'liquidacion_mapear')) ?>" data-conc-crear-form>
            <div class="tec-modal__head"><strong>Crear actividad en el baremo</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
            <div class="tec-modal__body tec-form-grid">
                <input type="hidden" name="modo" value="crear"><input type="hidden" name="operadora_id" value="<?= $opId ?: '' ?>">
                <label><span class="<?= s(tec_label('sm')) ?>">Código</span><input type="text" name="codigo" readonly class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></label>
                <label style="grid-column:span 2"><span class="<?= s(tec_label('sm')) ?>">Descripción *</span><input type="text" name="descripcion" required maxlength="255" class="<?= s(tec_field('text')) ?>"></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Grupo</span><select name="grupo" class="<?= s(tec_field('select')) ?>"><?php foreach (['alta', 'poste', 'averia', 'postventa', 'deco', 'venta', 'extra', 'otros'] as $gr): ?><option value="<?= $gr ?>" <?= $gr === 'otros' ? 'selected' : '' ?>><?= ucfirst($gr) ?></option><?php endforeach; ?></select></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Columna hoja física</span><select name="columna_hoja" class="<?= s(tec_field('select')) ?>"><option value="">— Ninguna —</option><?php foreach (TEC_PROD_HOJA_COLUMNAS as $col): ?><option><?= s($col) ?></option><?php endforeach; ?></select></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Puntos</span><input type="text" inputmode="decimal" name="puntos" value="0" class="<?= s(tec_field('text')) ?>"></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Precio operadora (€)</span><input type="text" inputmode="decimal" name="precio" value="0,00" class="<?= s(tec_field('text')) ?>"></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Precio festivo (€)</span><input type="text" inputmode="decimal" name="precio_festivo" value="0,00" class="<?= s(tec_field('text')) ?>"></label>
                <label><span class="<?= s(tec_label('sm')) ?>">Pago técnico (€)</span><input type="text" inputmode="decimal" name="pago" value="0,00" class="<?= s(tec_field('text')) ?>"></label>
            </div>
            <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary', 'sm')) ?>">Crear y asignar</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<script data-fragment-script="huerta-tec_conciliacion">
(function () {
    if (window.__tecConcJs === '1') { return; }
    window.__tecConcJs = '1';
    var ACT_DEL = <?= json_encode(tec_action_url('tec_conciliacion', 'liquidacion_eliminar')) ?>;
    function root() { return document.querySelector('[data-module-root="huerta_erp"][data-tec-view="tec_conciliacion"]'); }
    function toggle(tr) {
        var d = document.getElementById(tr.getAttribute('data-conc-toggle')); if (!d) { return; }
        d.hidden = !d.hidden; tr.setAttribute('aria-expanded', d.hidden ? 'false' : 'true');
    }
    document.addEventListener('change', function (e) {
        var r = root(); if (!r || !r.contains(e.target)) { return; }
        if (e.target.matches('[data-conc-autosubmit]') && e.target.form) { e.target.form.requestSubmit(); }
    });
    document.addEventListener('keydown', function (e) {
        var r = root(); if (!r || !e.target.closest) { return; }
        var tr = e.target.closest('[data-conc-toggle]'); if (tr && r.contains(tr) && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); toggle(tr); }
    });
    document.addEventListener('click', function (e) {
        var r = root(); if (!r || !e.target.closest || !r.contains(e.target)) { return; }
        if (e.target.closest('a,button,input,select')) {
            var b = e.target.closest('[data-conc-del]');
            if (b) {
                window.tecConfirm('¿Eliminar esta importación y todas sus líneas de liquidación?', { tone: 'danger' }).then(function (ok) {
                    if (!ok) { return; }
                    window.tecPost(ACT_DEL, { id: b.getAttribute('data-conc-del') }).then(function (res) {
                        if (res && res.ok) { window.tecToast(res.message, 'success'); window.tecReload(); } else { window.tecToast((res && res.error) || 'No se pudo eliminar.', 'error'); }
                    });
                });
                return;
            }
            var c = e.target.closest('[data-conc-crear]');
            if (c) {
                var d = JSON.parse(c.getAttribute('data-conc-crear')); var f = r.querySelector('[data-conc-crear-form]');
                f.reset(); f.elements.codigo.value = d.codigo || ''; f.elements.descripcion.value = d.descripcion || '';
                window.tecModal.open('m-liq-crear');
            }
            return;
        }
        var tr = e.target.closest('[data-conc-toggle]'); if (tr) { toggle(tr); }
    });
})();
</script>
<?php
tec_shell_close();
