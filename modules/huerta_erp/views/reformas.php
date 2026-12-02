<?php
/**
 * Vista tec_reformas — «Reformas y averías».
 * Órdenes de avería de Teleco / Endesa (tec_ordenes.linea = 'reformas'):
 *   ?tab=tablero (defecto) | lista | certificacion, filtros por GET, y ?id=N = detalle de la orden.
 * Flujo: recibida → contacto + cita (SLA) → visitas/diagnóstico → presupuesto si no cubierto →
 * reparación → cierre con fotos, partidas y firma → certificación mensual (XLSX; la factura
 * la emite el core).
 */
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_reformas.php';
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$V = 'tec_reformas';
$estados = tec_estados_orden();
$prioridades = tec_prioridades();
$gremios = tec_gremios();
$coberturas = tec_coberturas();
$presEstados = tec_presupuesto_estados();
$resultados = tec_visita_resultados();
$partTipos = tec_partida_tipos();
$adjTipos = tec_adjunto_tipos();
$puedeGestionar = tec_puede('tec_reformas.gestionar');
$puedeCertificar = tec_puede('tec_reformas.certificar');
$operadoras = tec_operadoras($pdo, false, 'reformas');
$tecnicos = tec_tecnicos($pdo, true, 'reformas');
$todosTecnicos = tec_tecnicos($pdo, false);
$id = (int) ($_GET['id'] ?? 0);
$tab = in_array((string) ($_GET['tab'] ?? ''), ['tablero', 'lista', 'certificacion'], true) ? (string) $_GET['tab'] : 'tablero';

$seg = static function (bool $on): string {
    $cls = function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('segment') : 'tec-seg';
    $sel = function_exists('ui_selected_attribute') ? (string) ui_selected_attribute($on, 'current') : ($on ? 'aria-current="page"' : '');
    return 'class="' . s($cls) . ' inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold" ' . $sel;
};
$tecNombre = static function ($o) use ($todosTecnicos): string {
    $t = $todosTecnicos[(int) ($o['tecnico_id'] ?? 0)] ?? null;
    return $t ? tec_tecnico_nombre($t) : '';
};
$opColor = static fn(array $o): string => tec_ref_color($o);
$semaforo = static function (array $sla, bool $grande = false): string {
    $col = ['danger' => '#dc2626', 'warning' => '#f59e0b', 'success' => '#16a34a'][$sla['tone']] ?? '#94a3b8';
    return '<span class="ref-sla' . ($grande ? ' ref-sla--lg' : '') . '"><span class="tec-dot" style="background:' . $col . ';box-shadow:0 0 0 3px ' . $col . '33"></span>' . tec_badge($sla['label'], $sla['tone']) . '</span>';
};
$accionUrl = static fn(string $a, array $p = []): string => tec_action_url($V, $a, $p);
$hid = static fn(string $n, $v): string => '<input type="hidden" name="' . s($n) . '" value="' . s((string) $v) . '">';

/* ───────────── Cabecera ───────────── */
$icoH = static fn(string $n): string => str_replace('<svg ', '<svg width="16" height="16" ', tec_icon($n));
$acciones = '';
if ($puedeGestionar && $id === 0) {
    $acciones .= '<button type="button" class="' . s(tec_btn('primary')) . '" data-tec-open="ref-m-nueva">' . $icoH('plus') . 'Nueva avería</button>';
}
$acciones .= '<a ' . tec_nav_attrs(tec_url($V, ['tab' => 'certificacion'])) . ' class="' . s(tec_btn('secondary')) . '">' . $icoH('euro') . 'Certificación</a>';
tec_shell_open($V, 'Reformas y averías', 'Órdenes de avería de Teleco y Endesa: cita dentro de plazo, visitas, presupuesto, cierre con firma y certificación mensual por baremo.', $acciones, $module_action_result ?? null);
?>
<style>
[data-module-root="huerta_erp"] .ref-sla{display:inline-flex;align-items:center;gap:6px}
[data-module-root="huerta_erp"] .ref-sla--lg .tec-dot{width:14px;height:14px}
[data-module-root="huerta_erp"] .ref-board{display:grid;grid-template-columns:repeat(6,minmax(205px,1fr));gap:12px;overflow-x:auto;padding-bottom:6px}
[data-module-root="huerta_erp"] .ref-col{background:rgba(100,116,139,.07);border-radius:14px;padding:10px;display:flex;flex-direction:column;gap:8px;min-height:160px}
[data-module-root="huerta_erp"] .ref-col__head{display:flex;justify-content:space-between;align-items:baseline;gap:6px;font-weight:700;font-size:13px;padding:2px 4px}
[data-module-root="huerta_erp"] .ref-col__sum{font-size:11px;opacity:.65;font-weight:600}
[data-module-root="huerta_erp"] a.tec-orden{display:block;text-decoration:none;color:inherit;transition:box-shadow .15s}
[data-module-root="huerta_erp"] a.tec-orden:hover{box-shadow:0 4px 14px rgba(15,23,42,.12)}
[data-module-root="huerta_erp"] .tec-orden--vencida{background:linear-gradient(0deg,rgba(220,38,38,.06),rgba(220,38,38,.06)),var(--color-surface,#fff)}
[data-module-root="huerta_erp"] .ref-card__badges{display:flex;flex-wrap:wrap;gap:4px;margin-top:6px}
[data-module-root="huerta_erp"] .ref-card__foot{display:flex;justify-content:space-between;gap:6px;margin-top:6px;font-size:12px;opacity:.8}
[data-module-root="huerta_erp"] .ref-card__foot strong,[data-module-root="huerta_erp"] .ref-col__sum{white-space:nowrap}
[data-module-root="huerta_erp"] .ref-detail{display:grid;gap:16px;grid-template-columns:minmax(0,2fr) minmax(0,1fr)}
@media (max-width:1100px){[data-module-root="huerta_erp"] .ref-detail{grid-template-columns:minmax(0,1fr)}}
[data-module-root="huerta_erp"] .ref-dl{display:grid;grid-template-columns:auto 1fr;gap:4px 12px;font-size:13px;margin:0}
[data-module-root="huerta_erp"] .ref-dl dt{opacity:.6}
[data-module-root="huerta_erp"] .ref-dl dd{margin:0;font-weight:600;overflow-wrap:anywhere}
[data-module-root="huerta_erp"] .ref-tot{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
[data-module-root="huerta_erp"] .ref-tot > div{background:rgba(100,116,139,.07);border-radius:10px;padding:8px 10px}
[data-module-root="huerta_erp"] .ref-tot b{display:block;font-size:17px}
[data-module-root="huerta_erp"] .ref-gal{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:10px}
[data-module-root="huerta_erp"] .ref-gal figure{margin:0;border:1px solid rgba(100,116,139,.2);border-radius:10px;overflow:hidden;background:rgba(100,116,139,.05);position:relative}
[data-module-root="huerta_erp"] .ref-gal img{width:100%;height:110px;object-fit:cover;display:block}
[data-module-root="huerta_erp"] .ref-gal .ref-gal__doc{height:110px;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;opacity:.7}
[data-module-root="huerta_erp"] .ref-gal figcaption{font-size:11px;padding:4px 6px;display:flex;justify-content:space-between;align-items:center;gap:4px}
[data-module-root="huerta_erp"] .ref-firma{border:2px dashed rgba(100,116,139,.45);border-radius:12px;background:#fff;width:100%;height:180px;touch-action:none;cursor:crosshair;display:block}
[data-module-root="huerta_erp"] .ref-firma-img{max-width:320px;max-height:140px;border:1px solid rgba(100,116,139,.25);border-radius:10px;background:#fff}
[data-module-root="huerta_erp"] .ref-sla-box{border-radius:12px;padding:10px 12px;border:1px solid rgba(100,116,139,.2)}
[data-module-root="huerta_erp"] .ref-sla-box--danger{background:rgba(220,38,38,.08);border-color:rgba(220,38,38,.35)}
[data-module-root="huerta_erp"] .ref-sla-box--warning{background:rgba(245,158,11,.1);border-color:rgba(245,158,11,.4)}
[data-module-root="huerta_erp"] .ref-sla-box--success{background:rgba(22,163,74,.08);border-color:rgba(22,163,74,.3)}
[data-module-root="huerta_erp"] .ref-row-vencida td:first-child{box-shadow:inset 3px 0 0 #dc2626}
[data-module-root="huerta_erp"] .ref-nw,[data-module-root="huerta_erp"][data-tec-view="tec_reformas"] table.tec-table td.num{white-space:nowrap}
[data-module-root="huerta_erp"] .ref-parts{font-size:12px;opacity:.8;margin-top:2px}
</style>
<?php
/* ═════════════════════════ DETALLE ?id=N ═════════════════════════ */
if ($id > 0):
    $o = tec_ref_orden($pdo, $id);
    if (!$o) {
        echo '<div class="tec-card tec-empty">La orden de reformas #' . (int) $id . ' no existe. <a ' . tec_nav_attrs(tec_url($V)) . ' class="underline">Volver a la bandeja</a></div>';
        tec_shell_close();
        return;
    }
    $visitas = tec_ref_visitas($pdo, $id);
    $partidas = tec_ref_partidas($pdo, $id);
    $adjuntos = tec_ref_adjuntos($pdo, $id);
    $actividades = tec_actividades($pdo, 'reformas');
    $articulos = tec_ref_articulos($pdo);
    $cerrada = (bool) ($estados[(string) $o['estado']]['cerrada'] ?? false);
    $certificada = (string) $o['estado'] === 'certificada';
    $editable = $puedeGestionar && !$certificada;
    $color = $opColor($o);
    $margenPct = tec_ref_margen_pct((int) $o['importe_total_cents'], (int) $o['coste_total_cents']);
    $firmaAdj = null;
    foreach ($adjuntos as $a) {
        if ((string) $a['ruta'] === (string) $o['firma_path']) {
            $firmaAdj = $a;
        }
    }
    $log = [];
    try {
        $stl = $pdo->prepare("SELECT ts, accion, detalle FROM tec_log WHERE entidad = 'orden' AND entidad_id = :id ORDER BY id DESC LIMIT 12");
        $stl->execute([':id' => $id]);
        $log = $stl->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
    }
    $citaF = $o['cita_at'] ? substr((string) $o['cita_at'], 0, 10) : '';
    $citaH = $o['cita_at'] ? substr((string) $o['cita_at'], 11, 5) : '';
    $slaTone = $o['sla']['tone'];
?>
<div class="flex flex-wrap items-center justify-between gap-2">
    <a <?= tec_nav_attrs(tec_url($V)) ?> class="<?= s(tec_btn('ghost', 'sm')) ?>">← Bandeja de reformas</a>
    <div class="flex flex-wrap gap-2">
        <?php if ($editable): ?><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-tec-open="ref-m-nueva"><?= tec_icon('edit') ?>Editar datos</button><?php endif; ?>
        <a <?= tec_nav_attrs(tec_url('hue_presupuesto_form')) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>" title="Si la avería se convierte en una obra de reforma para el cliente, abre un presupuesto de obra"><?= tec_icon('edit') ?>Convertir en presupuesto de obra</a>
    </div>
</div>

<section class="tec-card" style="border-left:5px solid <?= s($color) ?>">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="tec-brand" style="background:<?= s($color) ?>;color:#fff"><?= s($o['operadora_nombre'] ?? 'Operadora') ?></span>
                <h2 class="text-lg font-extrabold" style="margin:0"><?= s($o['codigo_externo']) ?></h2>
                <?= tec_badge($estados[(string) $o['estado']]['label'] ?? (string) $o['estado'], $estados[(string) $o['estado']]['tone'] ?? 'neutral') ?>
                <?php if ((string) $o['prioridad'] !== 'normal'): ?><?= tec_badge($prioridades[(string) $o['prioridad']]['label'] ?? (string) $o['prioridad'], $prioridades[(string) $o['prioridad']]['tone'] ?? 'warning', 'solid') ?><?php endif; ?>
                <?php if ($o['gremio']): ?><?= tec_badge($gremios[(string) $o['gremio']] ?? (string) $o['gremio'], 'special') ?><?php endif; ?>
                <?php if ($o['cobertura']): ?><?= tec_badge($coberturas[(string) $o['cobertura']] ?? (string) $o['cobertura'], (string) $o['cobertura'] === 'cubierto' ? 'success' : 'warning') ?><?php endif; ?>
            </div>
            <p class="mt-2 text-sm font-semibold"><?= s($o['tipo_trabajo'] ?: 'Avería') ?></p>
            <p class="tec-muted">Recibida el <?= s(tec_fecha_humana((string) $o['fecha'])) ?> · origen <?= s(tec_origenes()[(string) $o['origen']] ?? (string) $o['origen']) ?></p>
        </div>
        <div class="ref-sla-box ref-sla-box--<?= s($slaTone) ?>" style="min-width:260px">
            <div class="text-xs font-bold uppercase" style="opacity:.7;letter-spacing:.04em">Plazo SLA</div>
            <div class="mt-1"><?= $semaforo($o['sla'], true) ?></div>
            <dl class="ref-dl mt-2">
                <dt>Contacto antes de</dt><dd><?= s(tec_fecha_humana((string) $o['sla_contacto_at']) ?: '—') ?></dd>
                <dt>Contactado</dt><dd><?= $o['contactado_at'] ? s(tec_fecha_humana((string) $o['contactado_at'])) . (($o['sla_contacto_at'] && $o['contactado_at'] > $o['sla_contacto_at']) ? ' ' . tec_badge('tarde', 'danger') : ' ' . tec_badge('en plazo', 'success')) : '<span class="tec-muted">pendiente</span>' ?></dd>
                <dt>Resolver antes de</dt><dd><?= s(tec_fecha_humana((string) $o['sla_resolucion_at']) ?: '—') ?></dd>
                <dt>Cita</dt><dd><?= $o['cita_at'] ? s(tec_fecha_humana((string) $o['cita_at'])) : '<span class="tec-muted">sin cita</span>' ?></dd>
            </dl>
        </div>
    </div>
</section>

<div class="ref-detail">
<div class="tec-grid" style="align-content:start">

    <!-- Visitas -->
    <section class="tec-card">
        <div class="flex items-center justify-between gap-2">
            <h3 class="tec-card__title"><?= tec_icon('wrench') ?>Visitas (<?= count($visitas) ?>)</h3>
            <?php if ($editable): ?><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-ref-fill='<?= s(tec_json(['id' => '', 'tecnico_id' => (int) $o['tecnico_id'] ?: '', 'fecha' => tec_today(), 'hora_inicio' => '', 'hora_fin' => '', 'horas' => '', 'resultado' => '', 'notas' => '', '_nueva' => 1])) ?>' data-ref-modal="ref-m-visita"><?= tec_icon('plus') ?>Añadir visita</button><?php endif; ?>
        </div>
        <?php if (!$visitas): ?>
            <div class="tec-empty">Sin visitas. Registra la visita de diagnóstico o reparación con sus horas.</div>
        <?php else: ?>
        <div class="tec-table-wrap"><table class="tec-table">
            <thead><tr><th>Fecha</th><th>Técnico</th><th>Horario</th><th class="num">Horas</th><th>Resultado</th><th>Notas</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($visitas as $v): ?>
                <tr>
                    <td><?= s(tec_fecha_humana((string) $v['fecha'])) ?></td>
                    <td><?= s(trim((string) $v['tecnico_nombre'] . ' ' . (string) $v['tecnico_apellidos'])) ?></td>
                    <td><?= s(trim(substr((string) $v['hora_inicio'], 0, 5) . ' – ' . substr((string) $v['hora_fin'], 0, 5), ' –')) ?></td>
                    <td class="num"><?= s(tec_fmt_num((float) $v['horas'])) ?></td>
                    <td><?= tec_badge($resultados[(string) $v['resultado']] ?? (string) $v['resultado'], (string) $v['resultado'] === 'reparado' ? 'success' : (in_array((string) $v['resultado'], ['pendiente_material', 'pendiente_presupuesto'], true) ? 'warning' : 'neutral')) ?></td>
                    <td class="tec-muted" style="max-width:260px"><?= s($v['notas']) ?></td>
                    <td class="whitespace-nowrap">
                        <?php if ($editable): ?>
                        <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Editar" aria-label="Editar visita" data-ref-modal="ref-m-visita" data-ref-fill='<?= s(tec_json(['id' => (int) $v['id'], 'tecnico_id' => (int) $v['tecnico_id'], 'fecha' => (string) $v['fecha'], 'hora_inicio' => substr((string) $v['hora_inicio'], 0, 5), 'hora_fin' => substr((string) $v['hora_fin'], 0, 5), 'horas' => tec_fmt_num((float) $v['horas']), 'resultado' => (string) $v['resultado'], 'notas' => (string) $v['notas']])) ?>'><?= tec_icon('edit') ?></button>
                        <form class="inline" data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_visita_eliminar')) ?>" data-tec-confirm="¿Eliminar esta visita?"><?= $hid('id', $v['id']) ?><button type="submit" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Eliminar" aria-label="Eliminar visita"><?= tec_icon('trash') ?></button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>

    <!-- Partidas -->
    <section class="tec-card">
        <div class="flex items-center justify-between gap-2">
            <h3 class="tec-card__title"><?= tec_icon('euro') ?>Partidas (<?= count($partidas) ?>)</h3>
            <?php if ($editable): ?><button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-ref-modal="ref-m-partida" data-ref-fill='<?= s(tec_json(['id' => '', 'tipo' => 'mano_obra', 'actividad_id' => '', 'articulo_id' => '', 'descripcion' => '', 'cantidad' => '1', 'precio' => '', 'coste' => '', 'facturable' => 1])) ?>'><?= tec_icon('plus') ?>Añadir partida</button><?php endif; ?>
        </div>
        <?php if (!$partidas): ?>
            <div class="tec-empty">Sin partidas. Añade mano de obra, desplazamiento y material con el precio del baremo o libre.</div>
        <?php else: ?>
        <div class="tec-table-wrap"><table class="tec-table">
            <thead><tr><th>Tipo</th><th>Descripción</th><th class="num">Cant.</th><th class="num">Precio</th><th class="num">Importe</th><th class="num">Coste</th><th>Fact.</th><th></th></tr></thead>
            <tbody>
            <?php $sumI = 0; $sumC = 0; foreach ($partidas as $pa):
                $imp = (int) round((int) $pa['precio_cents'] * (float) $pa['cantidad']);
                $cos = (int) round((int) $pa['coste_cents'] * (float) $pa['cantidad']);
                $sumI += (int) $pa['facturable'] ? $imp : 0; $sumC += $cos; ?>
                <tr>
                    <td><?= s($partTipos[(string) $pa['tipo']] ?? (string) $pa['tipo']) ?></td>
                    <td><?= s($pa['descripcion']) ?><?php if ($pa['actividad_codigo'] || $pa['articulo_codigo']): ?><div class="tec-muted"><?= s(trim((string) $pa['actividad_codigo'] . ' ' . (string) $pa['articulo_codigo'])) ?></div><?php endif; ?></td>
                    <td class="num"><?= s(tec_fmt_num((float) $pa['cantidad'])) ?></td>
                    <td class="num"><?= s(tec_money((int) $pa['precio_cents'])) ?></td>
                    <td class="num"><?= (int) $pa['facturable'] ? s(tec_money($imp)) : '<span class="tec-muted">' . s(tec_money($imp)) . '</span>' ?></td>
                    <td class="num"><?= s(tec_money($cos)) ?></td>
                    <td><?= (int) $pa['facturable'] ? tec_badge('Sí', 'success') : tec_badge('No', 'neutral') ?></td>
                    <td class="whitespace-nowrap">
                        <?php if ($editable): ?>
                        <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Editar" aria-label="Editar partida" data-ref-modal="ref-m-partida" data-ref-fill='<?= s(tec_json(['id' => (int) $pa['id'], 'tipo' => (string) $pa['tipo'], 'actividad_id' => (int) $pa['actividad_id'] ?: '', 'articulo_id' => (int) $pa['articulo_id'] ?: '', 'descripcion' => (string) $pa['descripcion'], 'cantidad' => tec_fmt_num((float) $pa['cantidad']), 'precio' => number_format((int) $pa['precio_cents'] / 100, 2, ',', ''), 'coste' => number_format((int) $pa['coste_cents'] / 100, 2, ',', ''), 'facturable' => (int) $pa['facturable']])) ?>'><?= tec_icon('edit') ?></button>
                        <form class="inline" data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_partida_eliminar')) ?>" data-tec-confirm="¿Eliminar esta partida?"><?= $hid('id', $pa['id']) ?><button type="submit" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Eliminar" aria-label="Eliminar partida"><?= tec_icon('trash') ?></button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="4">Total facturable / coste</th><th class="num"><?= s(tec_money($sumI)) ?></th><th class="num"><?= s(tec_money($sumC)) ?></th><th colspan="2"></th></tr></tfoot>
        </table></div>
        <?php endif; ?>
    </section>

    <!-- Adjuntos -->
    <section class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('camera') ?>Fotos y documentos (<?= count($adjuntos) ?>)</h3>
        <?php if ($adjuntos): ?>
        <div class="ref-gal">
            <?php foreach ($adjuntos as $a):
                $url = $accionUrl('ref_adjunto_ver', ['id' => (int) $a['id']]);
                $esImg = str_starts_with((string) $a['mime'], 'image/') && !in_array((string) $a['mime'], ['image/heic', 'image/heif'], true); ?>
                <figure>
                    <a href="<?= s($url) ?>" target="_blank" rel="noopener" hx-boost="false" title="<?= s($a['nombre']) ?>">
                        <?php if ($esImg): ?><img src="<?= s($url) ?>"<?= (string) $a['tipo'] === 'firma' ? ' style="object-fit:contain;background:#fff"' : '' ?> alt="<?= s(($adjTipos[(string) $a['tipo']] ?? 'Adjunto') . ' ' . $a['nombre']) ?>" loading="lazy">
                        <?php else: ?><div class="ref-gal__doc"><?= s(strtoupper(pathinfo((string) $a['nombre'], PATHINFO_EXTENSION) ?: 'DOC')) ?></div><?php endif; ?>
                    </a>
                    <figcaption>
                        <?= tec_badge($adjTipos[(string) $a['tipo']] ?? (string) $a['tipo'], in_array((string) $a['tipo'], ['foto_antes'], true) ? 'warning' : (in_array((string) $a['tipo'], ['foto_despues', 'parte', 'firma'], true) ? 'success' : 'neutral')) ?>
                        <?php if ($editable): ?><form class="inline" data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_adjunto_eliminar')) ?>" data-tec-confirm="¿Eliminar este adjunto?"><?= $hid('id', $a['id']) ?><button type="submit" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" title="Eliminar" aria-label="Eliminar adjunto"><?= tec_icon('trash') ?></button></form><?php endif; ?>
                    </figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
            <div class="tec-empty">Sin adjuntos. Sube las fotos del antes y el después, el parte firmado o el presupuesto.</div>
        <?php endif; ?>
        <?php if ($editable): ?>
        <form data-tec-ajax hx-boost="false" method="post" enctype="multipart/form-data" action="<?= s($accionUrl('ref_adjunto_subir')) ?>" class="tec-toolbar mt-3">
            <?= $hid('orden_id', $id) ?>
            <div><label class="<?= s(tec_label('sm')) ?>" for="ref-adj-tipo">Tipo</label>
                <select id="ref-adj-tipo" name="tipo" class="<?= s(tec_field('select', 'sm', 'inline')) ?>">
                    <?php foreach ($adjTipos as $k => $l): if ($k === 'firma') { continue; } ?><option value="<?= s($k) ?>"<?= $k === ($cerrada ? 'foto_despues' : 'foto_antes') ? ' selected' : '' ?>><?= s($l) ?></option><?php endforeach; ?>
                </select></div>
            <div style="flex:1;min-width:200px"><label class="<?= s(tec_label('sm')) ?>" for="ref-adj-file">Ficheros (fotos o PDF)</label>
                <input id="ref-adj-file" type="file" name="fichero[]" multiple accept="image/*,application/pdf" class="<?= s(tec_field('file', 'sm')) ?>" required></div>
            <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('upload') ?>Subir</button>
        </form>
        <?php endif; ?>
    </section>

    <!-- Cierre -->
    <section class="tec-card" id="ref-cierre">
        <h3 class="tec-card__title"><?= tec_icon('signature') ?>Cierre y conformidad del cliente</h3>
        <?php if ($cerrada): ?>
            <dl class="ref-dl">
                <dt>Resultado</dt><dd><?= tec_badge($estados[(string) $o['estado']]['label'], $estados[(string) $o['estado']]['tone']) ?></dd>
                <dt>Cerrada</dt><dd><?= s(tec_fecha_humana((string) $o['cerrada_at'])) ?></dd>
                <dt>Conforme</dt><dd><?= s(trim((string) $o['conforme_nombre'] . ((string) $o['conforme_dni'] !== '' ? ' · DNI ' . $o['conforme_dni'] : '')) ?: '—') ?></dd>
                <?php if ($certificada): ?><dt>Certificada</dt><dd><?= s((string) $o['certificada_periodo']) ?></dd><?php endif; ?>
            </dl>
            <?php if ($firmaAdj): ?><img class="ref-firma-img mt-3" src="<?= s($accionUrl('ref_adjunto_ver', ['id' => (int) $firmaAdj['id']])) ?>" alt="Firma del cliente"><?php endif; ?>
        <?php elseif ($puedeGestionar): ?>
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_cierre')) ?>" data-ref-cierre>
                <?= $hid('orden_id', $id) ?>
                <input type="hidden" name="firma" value="">
                <div class="tec-form-grid">
                    <div><label class="<?= s(tec_label()) ?>" for="ref-c-res">Resultado</label>
                        <select id="ref-c-res" name="resultado" class="<?= s(tec_field('select')) ?>">
                            <option value="realizado">Reparada — realizada</option>
                            <option value="cancelada">No se repara — cancelada</option>
                        </select></div>
                    <div><label class="<?= s(tec_label()) ?>" for="ref-c-f">Fecha</label><input id="ref-c-f" type="date" name="fecha" value="<?= s(tec_today()) ?>" class="<?= s(tec_field()) ?>"></div>
                    <div><label class="<?= s(tec_label()) ?>" for="ref-c-h">Hora</label><input id="ref-c-h" type="time" name="hora" value="<?= s(substr(tec_now(), 11, 5)) ?>" class="<?= s(tec_field()) ?>"></div>
                    <div><label class="<?= s(tec_label()) ?>" for="ref-c-n">Conforme: nombre del cliente</label><input id="ref-c-n" name="conforme_nombre" value="<?= s($o['cliente_nombre']) ?>" class="<?= s(tec_field()) ?>" autocomplete="off"></div>
                    <div><label class="<?= s(tec_label()) ?>" for="ref-c-d">DNI / NIE</label><input id="ref-c-d" name="conforme_dni" class="<?= s(tec_field()) ?>" autocomplete="off"></div>
                </div>
                <div class="mt-3">
                    <div class="flex items-center justify-between gap-2"><span class="<?= s(tec_label()) ?>">Firma del cliente</span><button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-ref-firma-borrar>Borrar firma</button></div>
                    <canvas class="ref-firma" data-ref-firma aria-label="Zona de firma: firma con el dedo o el ratón"></canvas>
                    <p class="<?= s(tec_help()) ?>">Firma con el dedo o el ratón. Si el cliente firmó el parte en papel, súbelo como «Parte firmado» y deja la firma en blanco.</p>
                </div>
                <div class="mt-3"><label class="<?= s(tec_label()) ?>" for="ref-c-notas">Notas de cierre</label><textarea id="ref-c-notas" name="notas" rows="2" class="<?= s(tec_field('textarea')) ?>" placeholder="Trabajo realizado, material pendiente de retirar…"></textarea></div>
                <div class="mt-3 flex justify-end"><button type="submit" class="<?= s(tec_btn('primary')) ?>" data-tec-confirm-tone="primary"><?= tec_icon('check') ?>Cerrar orden</button></div>
            </form>
        <?php else: ?>
            <div class="tec-empty">Orden abierta.</div>
        <?php endif; ?>
    </section>
</div>

<div class="tec-grid" style="align-content:start">
    <!-- Cliente -->
    <section class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('user') ?>Cliente y dirección</h3>
        <dl class="ref-dl">
            <dt>Cliente</dt><dd><?= s($o['cliente_nombre'] ?: '—') ?></dd>
            <dt>Dirección</dt><dd><?= s(trim((string) $o['direccion'] . ', ' . trim((string) $o['codigo_postal'] . ' ' . (string) $o['poblacion']), ', ') ?: '—') ?></dd>
            <dt>Teléfono</dt><dd><?= $o['telefono'] ? '<a class="underline" href="tel:' . s(preg_replace('/[^0-9+]/', '', (string) $o['telefono'])) . '" hx-boost="false">' . s($o['telefono']) . '</a>' : '—' ?></dd>
            <dt>Email</dt><dd><?= $o['email'] ? '<a class="underline" href="mailto:' . s($o['email']) . '" hx-boost="false">' . s($o['email']) . '</a>' : '—' ?></dd>
        </dl>
        <?php $dirMapa = trim((string) $o['direccion'] . ' ' . (string) $o['codigo_postal'] . ' ' . (string) $o['poblacion']);
        $qMapa = ($o['lat'] && $o['lng']) ? $o['lat'] . ',' . $o['lng'] : $dirMapa;
        if ($qMapa !== ''): ?>
            <a class="<?= s(tec_btn('ghost', 'sm')) ?> mt-2" href="https://www.google.com/maps/search/?api=1&amp;query=<?= s(rawurlencode((string) $qMapa)) ?>" target="_blank" rel="noopener" hx-boost="false"><?= tec_icon('pin') ?>Cómo llegar</a>
        <?php endif; ?>
        <?php if (trim((string) $o['observaciones']) !== ''): ?>
            <div class="mt-3 text-sm" style="white-space:pre-line"><strong>Observaciones</strong><br><?= s($o['observaciones']) ?></div>
        <?php endif; ?>
    </section>

    <!-- Contacto y cita -->
    <?php if ($puedeGestionar && !$cerrada): ?>
    <section class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('calendar') ?>Contacto y cita</h3>
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_cita')) ?>">
            <?= $hid('orden_id', $id) ?>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="contactado" value="1" class="<?= s(tec_field('choice')) ?>" <?= $o['contactado_at'] ? '' : 'checked' ?>> Contacto con el cliente realizado ahora</label>
            <div class="tec-form-grid mt-2" style="grid-template-columns:repeat(2,minmax(0,1fr))">
                <div><label class="<?= s(tec_label('sm')) ?>" for="ref-ci-f">Fecha cita</label><input id="ref-ci-f" type="date" name="cita_fecha" value="<?= s($citaF) ?>" class="<?= s(tec_field('text', 'sm')) ?>"></div>
                <div><label class="<?= s(tec_label('sm')) ?>" for="ref-ci-h">Hora</label><input id="ref-ci-h" type="time" name="cita_hora" value="<?= s($citaH) ?>" class="<?= s(tec_field('text', 'sm')) ?>"></div>
            </div>
            <div class="mt-2"><label class="<?= s(tec_label('sm')) ?>" for="ref-ci-n">Notas del contacto</label><input id="ref-ci-n" name="notas" class="<?= s(tec_field('text', 'sm')) ?>" placeholder="Cliente prefiere por la mañana…"></div>
            <div class="mt-3 flex justify-end"><button type="submit" class="<?= s(tec_btn('primary', 'sm')) ?>"><?= tec_icon('check') ?>Guardar cita</button></div>
        </form>
    </section>

    <!-- Técnico -->
    <section class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('users') ?>Técnico asignado</h3>
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('orden_asignar')) ?>" class="tec-toolbar">
            <?= $hid('id', $id) ?>
            <div style="flex:1;min-width:180px"><label class="sr-only" for="ref-tec">Técnico</label>
                <select id="ref-tec" name="tecnico_id" class="<?= s(tec_field('select', 'sm')) ?>" required>
                    <option value="">— Sin asignar —</option>
                    <?php foreach ($tecnicos as $t): ?><option value="<?= (int) $t['id'] ?>"<?= (int) $t['id'] === (int) $o['tecnico_id'] ? ' selected' : '' ?>><?= s(tec_tecnico_nombre($t)) ?><?= $t['gremios'] ? ' · ' . s($t['gremios']) : '' ?></option><?php endforeach; ?>
                </select></div>
            <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>">Asignar</button>
        </form>
    </section>
    <?php else: ?>
    <section class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('users') ?>Técnico</h3>
        <p class="text-sm font-semibold"><?= s($tecNombre($o) ?: 'Sin asignar') ?></p>
    </section>
    <?php endif; ?>

    <!-- Totales -->
    <section class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('euro') ?>Totales</h3>
        <div class="ref-tot">
            <div><span class="tec-muted">Horas</span><b><?= s(tec_fmt_num((float) $o['horas_total'])) ?> h</b></div>
            <div><span class="tec-muted">Importe</span><b><?= s(tec_money((int) $o['importe_total_cents'])) ?></b></div>
            <div><span class="tec-muted">Coste</span><b><?= s(tec_money((int) $o['coste_total_cents'])) ?></b></div>
            <div><span class="tec-muted">Margen</span><b style="color:<?= $o['margen_cents'] < 0 ? '#dc2626' : '#15803d' ?>"><?= s(tec_money($o['margen_cents'])) ?><?= $margenPct !== null ? ' <small>(' . s(tec_fmt_num($margenPct, 1)) . ' %)</small>' : '' ?></b></div>
        </div>
    </section>

    <!-- Presupuesto -->
    <section class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('edit') ?>Presupuesto</h3>
        <p class="text-sm"><?= tec_badge($presEstados[(string) $o['presupuesto_estado']]['label'] ?? 'No requiere', $presEstados[(string) $o['presupuesto_estado']]['tone'] ?? 'neutral') ?>
            <?php if ((int) $o['presupuesto_importe_cents'] > 0): ?> <strong><?= s(tec_money((int) $o['presupuesto_importe_cents'])) ?></strong><?php endif; ?></p>
        <?php if ($editable && !$cerrada): ?>
        <form data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_presupuesto')) ?>" class="mt-2">
            <?= $hid('orden_id', $id) ?>
            <div class="tec-form-grid" style="grid-template-columns:repeat(2,minmax(0,1fr))">
                <div><label class="<?= s(tec_label('sm')) ?>" for="ref-p-e">Estado</label>
                    <select id="ref-p-e" name="presupuesto_estado" class="<?= s(tec_field('select', 'sm')) ?>">
                        <?php foreach ($presEstados as $k => $e): ?><option value="<?= s($k) ?>"<?= $k === (string) $o['presupuesto_estado'] ? ' selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?>
                    </select></div>
                <div><label class="<?= s(tec_label('sm')) ?>" for="ref-p-i">Importe (€)</label><input id="ref-p-i" name="importe" inputmode="decimal" value="<?= (int) $o['presupuesto_importe_cents'] > 0 ? s(number_format((int) $o['presupuesto_importe_cents'] / 100, 2, ',', '')) : '' ?>" placeholder="<?= s(number_format((int) $o['importe_total_cents'] / 100, 2, ',', '')) ?>" class="<?= s(tec_field('text', 'sm')) ?>"></div>
                <div style="grid-column:1/-1"><label class="<?= s(tec_label('sm')) ?>" for="ref-p-c">Cobertura</label>
                    <select id="ref-p-c" name="cobertura" class="<?= s(tec_field('select', 'sm')) ?>">
                        <option value="">— sin cambios —</option>
                        <?php foreach ($coberturas as $k => $l): ?><option value="<?= s($k) ?>"<?= $k === (string) $o['cobertura'] ? ' selected' : '' ?>><?= s($l) ?></option><?php endforeach; ?>
                    </select></div>
            </div>
            <label class="mt-2 flex items-center gap-2 text-xs"><input type="checkbox" name="desde_partidas" value="1" class="<?= s(tec_field('choice')) ?>"> Si no indico importe, usar el total de partidas</label>
            <div class="mt-2 flex justify-end"><button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>">Guardar presupuesto</button></div>
        </form>
        <p class="<?= s(tec_help('sm')) ?>">Sube el PDF del presupuesto en «Fotos y documentos» (tipo Presupuesto). Si la reparación se convierte en una obra, usa «Convertir en presupuesto de obra».</p>
        <?php endif; ?>
    </section>

    <!-- Historial -->
    <?php if ($log): ?>
    <section class="tec-card">
        <h3 class="tec-card__title"><?= tec_icon('clock') ?>Historial</h3>
        <ul class="text-xs space-y-1">
            <?php foreach ($log as $l): ?><li><span class="tec-muted"><?= s(tec_fecha_humana((string) $l['ts'])) ?></span> · <?= s($l['detalle'] ?: $l['accion']) ?></li><?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>
</div>
</div>

<?php if ($editable): ?>
<!-- Modal visita -->
<div class="tec-modal" id="ref-m-visita" hidden role="dialog" aria-modal="true" aria-labelledby="ref-m-visita-t">
  <div class="tec-modal__dialog">
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_visita_guardar')) ?>">
      <div class="tec-modal__head"><h3 id="ref-m-visita-t" class="font-bold">Visita</h3><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
      <div class="tec-modal__body">
        <?= $hid('orden_id', $id) ?><input type="hidden" name="id" value="">
        <div class="tec-form-grid">
            <div><label class="<?= s(tec_label()) ?>" for="ref-v-t">Técnico</label>
                <select id="ref-v-t" name="tecnico_id" class="<?= s(tec_field('select')) ?>" required>
                    <option value="">—</option>
                    <?php foreach ($tecnicos as $t): ?><option value="<?= (int) $t['id'] ?>"><?= s(tec_tecnico_nombre($t)) ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-v-f">Fecha</label><input id="ref-v-f" type="date" name="fecha" class="<?= s(tec_field()) ?>" required></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-v-hi">Hora inicio</label><input id="ref-v-hi" type="time" name="hora_inicio" class="<?= s(tec_field()) ?>"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-v-hf">Hora fin</label><input id="ref-v-hf" type="time" name="hora_fin" class="<?= s(tec_field()) ?>"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-v-h">Horas</label><input id="ref-v-h" name="horas" inputmode="decimal" class="<?= s(tec_field()) ?>" placeholder="se calcula del horario"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-v-r">Resultado</label>
                <select id="ref-v-r" name="resultado" class="<?= s(tec_field('select')) ?>" required>
                    <option value="">—</option>
                    <?php foreach ($resultados as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l) ?></option><?php endforeach; ?>
                </select></div>
        </div>
        <div class="mt-3"><label class="<?= s(tec_label()) ?>" for="ref-v-n">Notas / diagnóstico</label><textarea id="ref-v-n" name="notas" rows="3" class="<?= s(tec_field('textarea')) ?>"></textarea></div>
        <fieldset class="mt-3 space-y-1" data-ref-solo-nueva>
            <legend class="<?= s(tec_label('sm')) ?>">Generar partidas del baremo</legend>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="partida_mo" value="1" checked class="<?= s(tec_field('choice')) ?>"> Mano de obra por las horas (REF-HORA, coste/hora del técnico)</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="partida_desp" value="1" <?= $visitas ? '' : 'checked' ?> class="<?= s(tec_field('choice')) ?>"> Desplazamiento (REF-DESP)</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="partida_urg" value="1" <?= !$visitas && (string) $o['prioridad'] !== 'normal' ? 'checked' : '' ?> class="<?= s(tec_field('choice')) ?>"> Recargo urgencia (REF-URG)</label>
        </fieldset>
      </div>
      <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar visita</button></div>
    </form>
  </div>
</div>

<!-- Modal partida -->
<div class="tec-modal" id="ref-m-partida" hidden role="dialog" aria-modal="true" aria-labelledby="ref-m-partida-t">
  <div class="tec-modal__dialog">
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_partida_guardar')) ?>" data-ref-partida>
      <div class="tec-modal__head"><h3 id="ref-m-partida-t" class="font-bold">Partida</h3><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
      <div class="tec-modal__body">
        <?= $hid('orden_id', $id) ?><input type="hidden" name="id" value="">
        <div class="tec-form-grid">
            <div><label class="<?= s(tec_label()) ?>" for="ref-p-tipo">Tipo</label>
                <select id="ref-p-tipo" name="tipo" class="<?= s(tec_field('select')) ?>">
                    <?php foreach ($partTipos as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l) ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-p-act">Actividad del baremo</label>
                <select id="ref-p-act" name="actividad_id" class="<?= s(tec_field('select')) ?>">
                    <option value="">— precio libre —</option>
                    <?php foreach ($actividades as $a): ?><option value="<?= (int) $a['id'] ?>" data-precio="<?= s(number_format((int) $a['precio_cents'] / 100, 2, ',', '')) ?>" data-desc="<?= s($a['descripcion']) ?>"><?= s($a['codigo'] . ' · ' . $a['descripcion'] . ' (' . tec_money((int) $a['precio_cents']) . '/' . ($a['unidad'] ?: 'ud') . ')') ?></option><?php endforeach; ?>
                </select></div>
            <div data-ref-solo-material><label class="<?= s(tec_label()) ?>" for="ref-p-art">Artículo de almacén</label>
                <select id="ref-p-art" name="articulo_id" class="<?= s(tec_field('select')) ?>">
                    <option value="">— ninguno —</option>
                    <?php foreach ($articulos as $a): ?><option value="<?= (int) $a['id'] ?>" data-coste="<?= s(number_format((int) $a['coste_cents'] / 100, 2, ',', '')) ?>" data-desc="<?= s($a['nombre']) ?>"><?= s($a['codigo'] . ' · ' . $a['nombre']) ?></option><?php endforeach; ?>
                </select></div>
        </div>
        <div class="mt-3"><label class="<?= s(tec_label()) ?>" for="ref-p-d">Descripción</label><input id="ref-p-d" name="descripcion" class="<?= s(tec_field()) ?>" maxlength="255"></div>
        <div class="tec-form-grid mt-3">
            <div><label class="<?= s(tec_label()) ?>" for="ref-p-q">Cantidad</label><input id="ref-p-q" name="cantidad" inputmode="decimal" value="1" class="<?= s(tec_field()) ?>" required></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-p-pr">Precio unitario (€)</label><input id="ref-p-pr" name="precio" inputmode="decimal" class="<?= s(tec_field()) ?>" placeholder="del baremo"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-p-co">Coste unitario (€)</label><input id="ref-p-co" name="coste" inputmode="decimal" class="<?= s(tec_field()) ?>" placeholder="automático"></div>
        </div>
        <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" name="facturable" value="1" checked class="<?= s(tec_field('choice')) ?>"> Facturable a la operadora / cliente</label>
        <p class="<?= s(tec_help()) ?>">Sin precio se aplica el del baremo. Sin coste: mano de obra = coste/hora del técnico; material = coste del artículo.</p>
      </div>
      <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar partida</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
/* ═════════════════════════ BANDEJA ═════════════════════════ */
else:
    $f = tec_ref_filtros($_GET);
    $k = tec_ref_kpis($pdo);
    $periodoCert = tec_periodo((string) ($_GET['periodo'] ?? ''));
    $filtrosUrl = array_filter($f, static fn($v) => $v !== '' && $v !== 0);
    $tabUrl = static fn(string $t, array $extra = []): string => tec_url($V, array_merge($t === 'certificacion' ? [] : $filtrosUrl, ['tab' => $t], $extra));
?>
<section class="tec-kpis">
    <a <?= tec_nav_attrs(tec_url($V, ['tab' => 'lista', 'estado' => 'abiertas'])) ?> class="tec-kpi" style="text-decoration:none;color:inherit"><div class="tec-kpi__label">Abiertas</div><div class="tec-kpi__value"><?= (int) $k['abiertas'] ?></div><div class="tec-kpi__sub"><?= (int) $k['riesgo'] ?> con plazo a punto de vencer</div></a>
    <a <?= tec_nav_attrs(tec_url($V, ['tab' => 'lista', 'estado' => 'abiertas', 'sla' => 'vencido'])) ?> class="tec-kpi" style="text-decoration:none;color:inherit;<?= $k['fuera_plazo'] > 0 ? 'border-color:rgba(220,38,38,.5);background:rgba(220,38,38,.06)' : '' ?>"><div class="tec-kpi__label">Fuera de plazo</div><div class="tec-kpi__value" style="<?= $k['fuera_plazo'] > 0 ? 'color:#dc2626' : '' ?>"><?= (int) $k['fuera_plazo'] ?></div><div class="tec-kpi__sub">SLA de contacto o resolución vencido</div></a>
    <a <?= tec_nav_attrs(tec_url($V, ['tab' => 'lista', 'cita' => 'hoy'])) ?> class="tec-kpi" style="text-decoration:none;color:inherit"><div class="tec-kpi__label">Citas hoy</div><div class="tec-kpi__value"><?= (int) $k['citas_hoy'] ?></div><div class="tec-kpi__sub"><?= s(tec_fecha_humana(tec_today())) ?></div></a>
    <a <?= tec_nav_attrs(tec_url($V, ['tab' => 'lista', 'estado' => 'abiertas', 'presu' => 'pendiente'])) ?> class="tec-kpi" style="text-decoration:none;color:inherit"><div class="tec-kpi__label">Pendientes de presupuesto</div><div class="tec-kpi__value"><?= (int) $k['presupuesto_pend'] ?></div><div class="tec-kpi__sub">por preparar o enviados</div></a>
    <a <?= tec_nav_attrs(tec_url($V, ['tab' => 'certificacion'])) ?> class="tec-kpi" style="text-decoration:none;color:inherit"><div class="tec-kpi__label">A certificar este mes</div><div class="tec-kpi__value"><?= s(tec_money($k['a_certificar_cents'])) ?></div><div class="tec-kpi__sub"><?= (int) $k['a_certificar_n'] ?> órdenes realizadas</div></a>
    <div class="tec-kpi"><div class="tec-kpi__label">Margen medio (mes)</div><div class="tec-kpi__value" style="color:<?= ($k['margen_pct'] ?? 0) < 0 ? '#dc2626' : 'inherit' ?>"><?= $k['margen_pct'] !== null ? s(tec_fmt_num($k['margen_pct'], 1)) . ' %' : '—' ?></div><div class="tec-kpi__sub"><?= s(tec_money($k['margen_cents'])) ?> en órdenes cerradas</div></div>
</section>

<nav class="flex flex-wrap items-center justify-between gap-2" aria-label="Vistas de reformas">
    <div class="ui-selectable-track inline-flex flex-wrap items-center gap-1 rounded-md p-1">
        <a <?= tec_nav_attrs($tabUrl('tablero')) ?> <?= $seg($tab === 'tablero') ?>>Tablero</a>
        <a <?= tec_nav_attrs($tabUrl('lista')) ?> <?= $seg($tab === 'lista') ?>>Lista</a>
        <a <?= tec_nav_attrs($tabUrl('certificacion')) ?> <?= $seg($tab === 'certificacion') ?>>Certificación mensual</a>
    </div>
</nav>

<?php if ($tab !== 'certificacion'):
    $ordenes = tec_ref_ordenes($pdo, $f, 1500);
    $nFiltros = count(array_filter([$f['operadora_id'], $f['tecnico_id'], $f['gremio'], $f['prioridad'], $f['estado'], $f['sla'], $f['desde'], $f['hasta'], $f['q'], $f['presu'], $f['cita']]));
?>
<form class="tec-card tec-toolbar" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change, submit" data-ref-filtros>
    <?= $hid('view', $V) ?><?= $hid('tab', $tab) ?>
    <?php if ($f['presu'] !== ''): ?><?= $hid('presu', $f['presu']) ?><?php endif; ?>
    <?php if ($f['cita'] !== ''): ?><?= $hid('cita', $f['cita']) ?><?php endif; ?>
    <div style="min-width:180px;flex:1"><label class="<?= s(tec_label('sm')) ?>" for="ref-f-q">Buscar</label><input id="ref-f-q" type="search" name="q" value="<?= s($f['q']) ?>" placeholder="Orden, cliente, dirección, teléfono…" class="<?= s(tec_field('text', 'sm')) ?>"></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-f-op">Operadora</label>
        <select id="ref-f-op" name="operadora_id" class="<?= s(tec_field('select', 'sm', 'inline')) ?>"><option value="">Todas</option>
            <?php foreach ($operadoras as $op): ?><option value="<?= (int) $op['id'] ?>"<?= (int) $op['id'] === $f['operadora_id'] ? ' selected' : '' ?>><?= s($op['nombre']) ?></option><?php endforeach; ?></select></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-f-t">Técnico</label>
        <select id="ref-f-t" name="tecnico_id" class="<?= s(tec_field('select', 'sm', 'inline')) ?>"><option value="">Todos</option><option value="sin"<?= $f['tecnico_id'] === 'sin' ? ' selected' : '' ?>>Sin asignar</option>
            <?php foreach ($tecnicos as $t): ?><option value="<?= (int) $t['id'] ?>"<?= (string) $t['id'] === $f['tecnico_id'] ? ' selected' : '' ?>><?= s(tec_tecnico_nombre($t)) ?></option><?php endforeach; ?></select></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-f-g">Gremio</label>
        <select id="ref-f-g" name="gremio" class="<?= s(tec_field('select', 'sm', 'inline')) ?>"><option value="">Todos</option>
            <?php foreach ($gremios as $kk => $l): ?><option value="<?= s($kk) ?>"<?= $kk === $f['gremio'] ? ' selected' : '' ?>><?= s($l) ?></option><?php endforeach; ?></select></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-f-p">Prioridad</label>
        <select id="ref-f-p" name="prioridad" class="<?= s(tec_field('select', 'sm', 'inline')) ?>"><option value="">Todas</option>
            <?php foreach ($prioridades as $kk => $pr): ?><option value="<?= s($kk) ?>"<?= $kk === $f['prioridad'] ? ' selected' : '' ?>><?= s($pr['label']) ?></option><?php endforeach; ?></select></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-f-e">Estado</label>
        <select id="ref-f-e" name="estado" class="<?= s(tec_field('select', 'sm', 'inline')) ?>"><option value="">Todos</option><option value="abiertas"<?= $f['estado'] === 'abiertas' ? ' selected' : '' ?>>Abiertas</option>
            <?php foreach ($estados as $kk => $e): ?><option value="<?= s($kk) ?>"<?= $kk === $f['estado'] ? ' selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?></select></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-f-s">SLA</label>
        <select id="ref-f-s" name="sla" class="<?= s(tec_field('select', 'sm', 'inline')) ?>"><option value="">Todos</option><option value="vencido"<?= $f['sla'] === 'vencido' ? ' selected' : '' ?>>Vencido</option><option value="riesgo"<?= $f['sla'] === 'riesgo' ? ' selected' : '' ?>>Vencido o &lt; 2 h</option></select></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-f-d">Desde</label><input id="ref-f-d" type="date" name="desde" value="<?= s($f['desde']) ?>" class="<?= s(tec_field('text', 'sm', 'inline')) ?>"></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-f-h">Hasta</label><input id="ref-f-h" type="date" name="hasta" value="<?= s($f['hasta']) ?>" class="<?= s(tec_field('text', 'sm', 'inline')) ?>"></div>
    <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('search') ?>Filtrar</button>
    <?php if ($nFiltros): ?><a <?= tec_nav_attrs(tec_url($V, ['tab' => $tab])) ?> class="<?= s(tec_btn('ghost', 'sm')) ?>">Limpiar (<?= (int) $nFiltros ?>)</a><?php endif; ?>
</form>

<?php if ($tab === 'tablero'):
    $cols = tec_ref_columnas();
    $porCol = array_fill_keys(array_keys($cols), []);
    $fuera = 0;
    foreach ($ordenes as $o) {
        $puesto = false;
        foreach ($cols as $ck => $c) {
            if (in_array((string) $o['estado'], $c['estados'], true)) { $porCol[$ck][] = $o; $puesto = true; break; }
        }
        if (!$puesto) { $fuera++; }
    }
    // Dentro de cada columna abierta: primero las de SLA vencido y después por plazo/cita.
    $peso = ['danger' => 0, 'warning' => 1, 'success' => 2, 'neutral' => 3];
    foreach (['pendiente', 'citada', 'en_curso', 'en_espera'] as $ck) {
        usort($porCol[$ck], static fn($a, $b) => [$peso[$a['sla']['tone']] ?? 3, (string) ($a['cita_at'] ?: $a['sla_resolucion_at'])] <=> [$peso[$b['sla']['tone']] ?? 3, (string) ($b['cita_at'] ?: $b['sla_resolucion_at'])]);
    }
?>
<div class="ref-board" role="list">
    <?php foreach ($cols as $ck => $c):
        $lista = $porCol[$ck];
        $sum = array_sum(array_map(static fn($o) => (int) $o['importe_total_cents'], $lista)); ?>
    <section class="ref-col" role="listitem" aria-label="<?= s($c['label']) ?>">
        <div class="ref-col__head"><span><?= s($c['label']) ?> <span class="tec-muted">(<?= count($lista) ?>)</span></span><?php if ($sum > 0): ?><span class="ref-col__sum"><?= s(tec_money($sum)) ?></span><?php endif; ?></div>
        <?php foreach (array_slice($lista, 0, 40) as $o):
            $color = $opColor($o);
            $cab = $o['cita_at'] ? tec_fecha_humana((string) $o['cita_at']) : 'Sin cita';
            $tn = trim((string) $o['tecnico_nombre'] . ' ' . (string) $o['tecnico_apellidos']); ?>
            <a <?= tec_nav_attrs(tec_url($V, ['id' => (int) $o['id']])) ?> class="tec-orden<?= $o['sla']['tone'] === 'danger' ? ' tec-orden--vencida' : '' ?>" style="--tec-orden-color:<?= s($color) ?>">
                <div class="tec-orden__linea"><?= s($cab) ?> › <?= s($o['codigo_externo']) ?> › <?= s(mb_strtoupper((string) $o['operadora_nombre'])) ?></div>
                <div class="tec-orden__cliente"><?= s($o['cliente_nombre'] ?: '—') ?></div>
                <div class="tec-orden__meta"><?= s($o['tipo_trabajo']) ?><br><?= s(trim((string) $o['direccion'] . ', ' . (string) $o['poblacion'], ', ')) ?></div>
                <?php if (!in_array($ck, ['realizado', 'certificada'], true)): ?><div class="mt-1"><?= $semaforo($o['sla']) ?></div><?php endif; ?>
                <div class="ref-card__badges">
                    <?php if ((string) $o['prioridad'] !== 'normal'): ?><?= tec_badge($prioridades[(string) $o['prioridad']]['label'] ?? '', $prioridades[(string) $o['prioridad']]['tone'] ?? 'warning') ?><?php endif; ?>
                    <?php if ($o['gremio']): ?><?= tec_badge($gremios[(string) $o['gremio']] ?? (string) $o['gremio'], 'neutral') ?><?php endif; ?>
                    <?php if (in_array((string) $o['presupuesto_estado'], ['pendiente', 'enviado'], true)): ?><?= tec_badge('Presupuesto ' . mb_strtolower($presEstados[(string) $o['presupuesto_estado']]['label']), 'warning') ?><?php endif; ?>
                </div>
                <div class="ref-card__foot"><span><?= $tn !== '' ? s($tn) : '<em>Sin técnico</em>' ?></span><?php if ((int) $o['importe_total_cents'] > 0): ?><strong><?= s(tec_money((int) $o['importe_total_cents'])) ?></strong><?php endif; ?></div>
            </a>
        <?php endforeach; ?>
        <?php if (count($lista) > 40): ?><a <?= tec_nav_attrs(tec_url($V, array_merge($filtrosUrl, ['tab' => 'lista', 'estado' => $ck]))) ?> class="<?= s(tec_btn('ghost', 'sm')) ?>">Ver las <?= count($lista) ?> en la lista</a><?php endif; ?>
        <?php if (!$lista): ?><div class="tec-empty" style="padding:14px">Nada aquí</div><?php endif; ?>
    </section>
    <?php endforeach; ?>
</div>
<?php if ($fuera > 0): ?><p class="tec-muted"><?= (int) $fuera ?> órdenes ausentes o canceladas no aparecen en el tablero. <a <?= tec_nav_attrs(tec_url($V, array_merge($filtrosUrl, ['tab' => 'lista']))) ?> class="underline">Ver en la lista</a></p><?php endif; ?>

<?php else: /* lista */ ?>
<div class="tec-table-wrap">
<table class="tec-table">
    <thead><tr><th>SLA</th><th>Orden</th><th>Cliente / dirección</th><th>Gremio</th><th>Prioridad</th><th>Técnico</th><th>Cita</th><th>Estado</th><th>Presupuesto</th><th class="num">Importe</th><th class="num">Margen</th></tr></thead>
    <tbody>
    <?php foreach ($ordenes as $o):
        $u = tec_url($V, ['id' => (int) $o['id']]);
        $mp = tec_ref_margen_pct((int) $o['importe_total_cents'], (int) $o['coste_total_cents']); ?>
        <tr class="<?= $o['sla']['tone'] === 'danger' ? 'ref-row-vencida' : '' ?>">
            <td class="whitespace-nowrap"><?= $semaforo($o['sla']) ?></td>
            <td class="whitespace-nowrap"><a <?= tec_nav_attrs($u) ?> class="font-bold underline"><?= s($o['codigo_externo']) ?></a><div><span class="tec-brand" style="background:<?= s($opColor($o)) ?>;color:#fff"><?= s($o['operadora_nombre']) ?></span></div><div class="tec-muted"><?= s(tec_fecha_humana((string) $o['fecha'])) ?></div></td>
            <td><strong><?= s($o['cliente_nombre']) ?></strong><div class="tec-muted"><?= s(trim((string) $o['direccion'] . ', ' . (string) $o['poblacion'], ', ')) ?></div><div class="tec-muted"><?= s($o['tipo_trabajo']) ?></div></td>
            <td><?= s($gremios[(string) $o['gremio']] ?? '—') ?></td>
            <td class="ref-nw"><?= tec_badge($prioridades[(string) $o['prioridad']]['label'] ?? (string) $o['prioridad'], $prioridades[(string) $o['prioridad']]['tone'] ?? 'neutral') ?></td>
            <td><?= s(trim((string) $o['tecnico_nombre'] . ' ' . (string) $o['tecnico_apellidos']) ?: '—') ?></td>
            <td class="whitespace-nowrap"><?= $o['cita_at'] ? s(tec_fecha_humana((string) $o['cita_at'])) : '—' ?></td>
            <td class="ref-nw"><?= tec_badge($estados[(string) $o['estado']]['label'] ?? (string) $o['estado'], $estados[(string) $o['estado']]['tone'] ?? 'neutral') ?></td>
            <td><?= (string) $o['presupuesto_estado'] !== 'no_requiere' ? tec_badge($presEstados[(string) $o['presupuesto_estado']]['label'] ?? '', $presEstados[(string) $o['presupuesto_estado']]['tone'] ?? 'neutral') . ((int) $o['presupuesto_importe_cents'] > 0 ? '<div class="tec-muted">' . s(tec_money((int) $o['presupuesto_importe_cents'])) . '</div>' : '') : '<span class="tec-muted">—</span>' ?></td>
            <td class="num"><?= s(tec_money((int) $o['importe_total_cents'])) ?></td>
            <td class="num" style="color:<?= $o['margen_cents'] < 0 ? '#dc2626' : 'inherit' ?>"><?= s(tec_money($o['margen_cents'])) ?><?= $mp !== null ? '<div class="tec-muted">' . s(tec_fmt_num($mp, 1)) . ' %</div>' : '' ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$ordenes): ?><tr><td colspan="11" class="tec-empty">No hay órdenes de reformas con estos filtros.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>
<p class="tec-muted"><?= count($ordenes) ?> órdenes.</p>
<?php endif; ?>

<?php else: /* ═════ certificación ═════ */
    $opCert = (int) ($_GET['operadora_id'] ?? 0);
    $grupos = tec_ref_certificacion($pdo, $periodoCert, $opCert);
    $res = tec_reformas_resumen_periodo($pdo, $periodoCert);
    $expUrl = static fn(array $p): string => $accionUrl('ref_certificacion_export', $p);
?>
<form class="tec-card tec-toolbar" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change, submit">
    <?= $hid('view', $V) ?><?= $hid('tab', 'certificacion') ?>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-c-per">Periodo</label><input id="ref-c-per" type="month" name="periodo" value="<?= s($periodoCert) ?>" class="<?= s(tec_field('text', 'sm', 'inline')) ?>"></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="ref-c-op">Operadora</label>
        <select id="ref-c-op" name="operadora_id" class="<?= s(tec_field('select', 'sm', 'inline')) ?>"><option value="">Todas</option>
            <?php foreach ($operadoras as $op): ?><option value="<?= (int) $op['id'] ?>"<?= (int) $op['id'] === $opCert ? ' selected' : '' ?>><?= s($op['nombre']) ?></option><?php endforeach; ?></select></div>
    <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>">Ver</button>
    <div style="flex:1"></div>
    <a class="<?= s(tec_btn('secondary', 'sm')) ?>" href="<?= s($expUrl(['periodo' => $periodoCert, 'operadora_id' => $opCert ?: null, 'alcance' => 'todas'])) ?>" target="_blank" rel="noopener" hx-boost="false"><?= tec_icon('download') ?>Exportar XLSX del periodo</a>
</form>

<section class="tec-kpis">
    <div class="tec-kpi"><div class="tec-kpi__label">Cerradas en <?= s($periodoCert) ?></div><div class="tec-kpi__value"><?= (int) $res['ordenes'] ?></div><div class="tec-kpi__sub"><?= s(tec_fmt_num($res['horas'])) ?> h de mano de obra</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Importe cerrado</div><div class="tec-kpi__value"><?= s(tec_money($res['importe_cents'])) ?></div><div class="tec-kpi__sub">coste <?= s(tec_money($res['coste_cents'])) ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Margen</div><div class="tec-kpi__value"><?= $res['margen_pct'] !== null ? s(tec_fmt_num($res['margen_pct'], 1)) . ' %' : '—' ?></div><div class="tec-kpi__sub"><?= s(tec_money($res['margen_cents'])) ?></div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Certificado en el periodo</div><div class="tec-kpi__value"><?= s(tec_money($res['certificado_cents'])) ?></div><div class="tec-kpi__sub">pendiente hasta fin de mes: <?= s(tec_money($res['pendiente_certificar_cents'])) ?></div></div>
</section>

<p class="tec-muted">Se certifican las órdenes <strong>realizadas</strong> cerradas hasta el último día del periodo (incluidas las que quedaron de meses anteriores). Tras certificar, exporta el detalle y emite la factura desde <strong>Facturación</strong> del CRM: este módulo no genera facturas.</p>

<?php if (!$grupos): ?>
    <div class="tec-card tec-empty">No hay órdenes realizadas pendientes ni certificadas en <?= s($periodoCert) ?>.</div>
<?php endif; ?>
<?php foreach ($grupos as $opId => $gr):
    $color = $opColor(['operadora_color' => (string) ($gr['operadora']['color'] ?? ''), 'operadora_id' => (int) $opId]); ?>
<section class="tec-card" style="border-top:4px solid <?= s($color) ?>">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="tec-card__title" style="margin:0"><span class="tec-brand" style="background:<?= s($color) ?>;color:#fff"><?= s($gr['operadora']['nombre']) ?></span> Pendiente <?= s(tec_money($gr['tot_pend'])) ?> · Certificado <?= s(tec_money($gr['tot_cert'])) ?></h3>
        <a class="<?= s(tec_btn('ghost', 'sm')) ?>" href="<?= s($expUrl(['periodo' => $periodoCert, 'operadora_id' => (int) $opId, 'alcance' => 'todas'])) ?>" target="_blank" rel="noopener" hx-boost="false"><?= tec_icon('download') ?>XLSX <?= s($gr['operadora']['nombre']) ?></a>
    </div>
    <?php foreach (['pendientes' => 'Realizadas pendientes de certificar', 'certificadas' => 'Certificadas en ' . $periodoCert] as $parte => $tit):
        if (!$gr[$parte]) { continue; }
        $rev = $parte === 'certificadas'; ?>
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('ref_certificar')) ?>" class="mt-3" data-tec-confirm="<?= $rev ? '¿Devolver las órdenes seleccionadas a «realizada»?' : '¿Marcar como certificadas en ' . s($periodoCert) . ' las órdenes seleccionadas?' ?>" data-tec-confirm-tone="<?= $rev ? 'danger' : 'primary' ?>">
        <?= $hid('periodo', $periodoCert) ?><?= $hid('operadora_id', (int) $opId) ?><?php if ($rev): ?><?= $hid('modo', 'revertir') ?><?php endif; ?>
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <h4 class="text-sm font-bold"><?= s($tit) ?> (<?= count($gr[$parte]) ?>)</h4>
            <?php if ($puedeCertificar): ?><button type="submit" class="<?= s(tec_btn($rev ? 'ghost' : 'primary', 'sm')) ?>"><?= $rev ? 'Revertir selección' : tec_icon('check') . 'Marcar como certificadas' ?></button><?php endif; ?>
        </div>
        <div class="tec-table-wrap"><table class="tec-table">
            <thead><tr><th><?php if ($puedeCertificar): ?><input type="checkbox" class="<?= s(tec_field('choice')) ?>" data-ref-todos <?= $rev ? '' : 'checked' ?> aria-label="Seleccionar todas"><?php endif; ?></th><th>Orden</th><th>Cierre</th><th>Cliente</th><th>Técnico</th><th>Partidas facturables</th><th class="num">Importe</th><th class="num">Margen</th></tr></thead>
            <tbody>
            <?php foreach ($gr[$parte] as $o): ?>
                <tr>
                    <td><?php if ($puedeCertificar): ?><input type="checkbox" name="ids[]" value="<?= (int) $o['id'] ?>" class="<?= s(tec_field('choice')) ?>" <?= $rev ? '' : 'checked' ?> aria-label="Seleccionar <?= s($o['codigo_externo']) ?>"><?php endif; ?></td>
                    <td class="whitespace-nowrap"><a <?= tec_nav_attrs(tec_url($V, ['id' => (int) $o['id']])) ?> class="font-bold underline"><?= s($o['codigo_externo']) ?></a></td>
                    <td class="whitespace-nowrap"><?= s(tec_fecha_humana(substr((string) $o['cerrada_at'], 0, 10))) ?></td>
                    <td><?= s($o['cliente_nombre']) ?><div class="tec-muted"><?= s($gremios[(string) $o['gremio']] ?? '') ?></div></td>
                    <td><?= s(trim((string) $o['tecnico_nombre'] . ' ' . (string) $o['tecnico_apellidos']) ?: '—') ?></td>
                    <td><?php if (!$o['partidas']): ?><?= tec_badge('Sin partidas', 'warning') ?><?php else: ?><div class="ref-parts"><?= s(implode(' · ', array_map(static fn($pa) => ($pa['actividad_codigo'] ?: mb_substr((string) $pa['descripcion'], 0, 28)) . ' ×' . tec_fmt_num((float) $pa['cantidad']), $o['partidas']))) ?></div><?php endif; ?></td>
                    <td class="num"><?= s(tec_money((int) $o['importe_total_cents'])) ?></td>
                    <td class="num"><?= s(tec_money($o['margen_cents'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </form>
    <?php endforeach; ?>
</section>
<?php endforeach; ?>
<?php endif; /* tabs */ ?>

<?php endif; /* detalle / bandeja */ ?>

<?php if ($puedeGestionar && ($id === 0 || !empty($o))): $oe = $id > 0 ? $o : null; $sel = static fn($a, $b): string => (string) $a === (string) $b ? ' selected' : ''; ?>
<!-- Modal: alta / edición de datos de la orden (acción orden_guardar) -->
<div class="tec-modal" id="ref-m-nueva" hidden role="dialog" aria-modal="true" aria-labelledby="ref-m-nueva-t">
  <div class="tec-modal__dialog tec-modal__dialog--wide">
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s($accionUrl('orden_guardar')) ?>"<?= $oe ? '' : ' data-tec-after="none" data-ref-nueva' ?>>
      <div class="tec-modal__head"><h3 id="ref-m-nueva-t" class="font-bold"><?= $oe ? 'Datos de la orden ' . s($oe['codigo_externo']) : 'Nueva orden de avería' ?></h3><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
      <div class="tec-modal__body">
        <?= $hid('linea', 'reformas') ?><?php if ($oe): ?><?= $hid('id', (int) $oe['id']) ?><?php endif; ?>
        <div class="tec-form-grid">
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-op">Operadora</label>
                <select id="ref-n-op" name="operadora_id" class="<?= s(tec_field('select')) ?>" required>
                    <?php foreach ($operadoras as $op): ?><option value="<?= (int) $op['id'] ?>"<?= $sel($op['id'], $oe['operadora_id'] ?? '') ?>><?= s($op['nombre']) ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-cod">ID de la orden</label><input id="ref-n-cod" name="codigo_externo" value="<?= s($oe['codigo_externo'] ?? '') ?>" class="<?= s(tec_field()) ?>" required placeholder="END-…"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-f">Fecha recepción</label><input id="ref-n-f" type="date" name="fecha" value="<?= s($oe['fecha'] ?? tec_today()) ?>" class="<?= s(tec_field()) ?>"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-g">Gremio</label>
                <select id="ref-n-g" name="gremio" class="<?= s(tec_field('select')) ?>"><?php foreach ($gremios as $kk => $l): ?><option value="<?= s($kk) ?>"<?= $sel($kk, $oe['gremio'] ?? '') ?>><?= s($l) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-p">Prioridad</label>
                <select id="ref-n-p" name="prioridad" class="<?= s(tec_field('select')) ?>"><?php foreach ($prioridades as $kk => $pr): ?><option value="<?= s($kk) ?>"<?= $sel($kk, $oe['prioridad'] ?? '') ?>><?= s($pr['label']) ?></option><?php endforeach; ?></select></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-c">Cobertura</label>
                <select id="ref-n-c" name="cobertura" class="<?= s(tec_field('select')) ?>"><?php foreach ($coberturas as $kk => $l): ?><option value="<?= s($kk) ?>"<?= $sel($kk, $oe['cobertura'] ?? '') ?>><?= s($l) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="mt-3"><label class="<?= s(tec_label()) ?>" for="ref-n-tt">Avería / trabajo</label><input id="ref-n-tt" name="tipo_trabajo" value="<?= s($oe['tipo_trabajo'] ?? '') ?>" class="<?= s(tec_field()) ?>" placeholder="Salta el diferencial en cocina" required></div>
        <div class="tec-form-grid mt-3">
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-cl">Cliente</label><input id="ref-n-cl" name="cliente_nombre" value="<?= s($oe['cliente_nombre'] ?? '') ?>" class="<?= s(tec_field()) ?>"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-tel">Teléfono</label><input id="ref-n-tel" name="telefono" value="<?= s($oe['telefono'] ?? '') ?>" type="tel" class="<?= s(tec_field()) ?>"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-em">Email</label><input id="ref-n-em" name="email" value="<?= s($oe['email'] ?? '') ?>" type="email" class="<?= s(tec_field()) ?>"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-dir">Dirección</label><input id="ref-n-dir" name="direccion" value="<?= s($oe['direccion'] ?? '') ?>" class="<?= s(tec_field()) ?>"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-cp">Código postal</label><input id="ref-n-cp" name="codigo_postal" value="<?= s($oe['codigo_postal'] ?? '') ?>" class="<?= s(tec_field()) ?>" inputmode="numeric"></div>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-pob">Población</label><input id="ref-n-pob" name="poblacion" value="<?= s($oe['poblacion'] ?? '') ?>" class="<?= s(tec_field()) ?>"></div>
            <?php if (!$oe): ?>
            <div><label class="<?= s(tec_label()) ?>" for="ref-n-tec">Técnico</label>
                <select id="ref-n-tec" name="tecnico_id" class="<?= s(tec_field('select')) ?>"><option value="">— Sin asignar —</option><?php foreach ($tecnicos as $t): ?><option value="<?= (int) $t['id'] ?>"><?= s(tec_tecnico_nombre($t)) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
        </div>
        <div class="mt-3"><label class="<?= s(tec_label()) ?>" for="ref-n-obs">Observaciones</label><textarea id="ref-n-obs" name="observaciones" rows="2" class="<?= s(tec_field('textarea')) ?>"><?= s($oe['observaciones'] ?? '') ?></textarea></div>
        <p class="<?= s(tec_help()) ?>"><?= $oe ? 'El técnico, la cita y el estado se cambian desde sus bloques del detalle.' : 'Los plazos SLA de contacto y resolución se calculan con los ajustes (urgente/emergencia usan el plazo corto).' ?></p>
      </div>
      <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>"><?= $oe ? 'Guardar' : 'Crear orden' ?></button></div>
    </form>
  </div>
</div>
<?php endif; ?>


<script data-fragment-script="huerta-tec_reformas">
(function () {
    var root = document.querySelector('[data-module-root="huerta_erp"][data-tec-view="tec_reformas"]');
    if (!root || root.dataset.refInit === '1') { return; }
    root.dataset.refInit = '1';

    // Rellenar y abrir modales de edición (visita / partida).
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ref-fill]');
        if (!b) { return; }
        e.preventDefault();
        var m = document.getElementById(b.getAttribute('data-ref-modal'));
        if (!m) { return; }
        var d = {}; try { d = JSON.parse(b.getAttribute('data-ref-fill')); } catch (err) {}
        var f = m.querySelector('form'); f.reset();
        Object.keys(d).forEach(function (k) {
            var el = f.elements[k]; if (!el) { return; }
            if (el.type === 'checkbox') { el.checked = !!d[k]; } else { el.value = d[k] === null ? '' : d[k]; }
        });
        var solo = m.querySelector('[data-ref-solo-nueva]'); if (solo) { solo.hidden = !d._nueva; }
        syncMaterial(f);
        window.tecModal.open(m.id);
    });

    // Partida: baremo → descripción/precio; artículo → descripción/coste.
    function syncMaterial(f) {
        if (!f || !f.matches('[data-ref-partida]')) { return; }
        var w = f.querySelector('[data-ref-solo-material]'); if (w) { w.hidden = f.elements.tipo.value !== 'material'; }
    }
    root.addEventListener('change', function (e) {
        var f = e.target.form;
        if (!f || !f.matches('[data-ref-partida]')) { return; }
        if (e.target.name === 'tipo') { syncMaterial(f); }
        var opt = e.target.selectedOptions ? e.target.selectedOptions[0] : null;
        if (e.target.name === 'actividad_id' && opt && opt.value) {
            if (!f.elements.descripcion.value) { f.elements.descripcion.value = opt.getAttribute('data-desc') || ''; }
            f.elements.precio.placeholder = opt.getAttribute('data-precio') || 'del baremo';
        }
        if (e.target.name === 'articulo_id' && opt && opt.value) {
            if (!f.elements.descripcion.value) { f.elements.descripcion.value = opt.getAttribute('data-desc') || ''; }
            if (!f.elements.coste.value) { f.elements.coste.value = opt.getAttribute('data-coste') || ''; }
        }
    });

    // Alta de orden: al guardar, abrir su detalle.
    root.addEventListener('tec:saved', function (e) {
        if (!e.target.matches('[data-ref-nueva]')) { return; }
        var id = e.detail && e.detail.id;
        if (id) { window.tecGo('router.php?view=tec_reformas&id=' + encodeURIComponent(id)); } else { window.tecReload(); }
    });

    // Certificación: marcar/desmarcar todas.
    root.addEventListener('change', function (e) {
        if (!e.target.matches('[data-ref-todos]')) { return; }
        var f = e.target.closest('form');
        f.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = e.target.checked; });
    });

    // Firma en canvas → dataURL en el hidden `firma` (se actualiza al terminar cada trazo).
    var cv = root.querySelector('[data-ref-firma]');
    if (cv) {
        var form = cv.closest('form'), ctx = cv.getContext('2d'), dib = false, hay = false, last = null;
        function ajustar() {
            var r = cv.getBoundingClientRect(), dpr = window.devicePixelRatio || 1;
            cv.width = Math.max(1, Math.round(r.width * dpr)); cv.height = Math.max(1, Math.round(r.height * dpr));
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0); ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0f172a';
            hay = false; form.elements.firma.value = '';
        }
        function pos(e) { var r = cv.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
        cv.addEventListener('pointerdown', function (e) { e.preventDefault(); dib = true; last = pos(e); try { cv.setPointerCapture(e.pointerId); } catch (err) {} ctx.beginPath(); ctx.arc(last.x, last.y, 1, 0, Math.PI * 2); ctx.fillStyle = '#0f172a'; ctx.fill(); hay = true; });
        cv.addEventListener('pointermove', function (e) { if (!dib) { return; } var p = pos(e); ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke(); last = p; });
        function fin() { if (!dib) { return; } dib = false; if (hay) { form.elements.firma.value = cv.toDataURL('image/png'); } }
        cv.addEventListener('pointerup', fin); cv.addEventListener('pointercancel', fin); cv.addEventListener('pointerleave', fin);
        form.querySelector('[data-ref-firma-borrar]').addEventListener('click', function () { ctx.clearRect(0, 0, cv.width, cv.height); hay = false; form.elements.firma.value = ''; });
        requestAnimationFrame(ajustar);
    }
})();
</script>
<?php
tec_shell_close();
