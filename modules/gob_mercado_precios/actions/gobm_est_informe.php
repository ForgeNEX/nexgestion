<?php
/**
 * NEX Obras · gob_mercado_precios · Informe imprimible de un estudio: la
 * consulta lanzada, las fuentes consultadas (con su URL) y los precios
 * obtenidos con su horquilla. Sirve como justificación documental del precio
 * que se lleva a un presupuesto.
 *
 * Documento standalone (gob_pdf_shell): se abre con target="_blank" +
 * hx-boost="false" desde la vista.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_estudio_detalle.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$e  = $id > 0 ? gob_fetch('gob_mp_estudios', $id) : null;
if (!$e) return ['ok' => false, 'msg' => 'Ese estudio ya no existe.', 'type' => 'error'];

$st = $pdo->prepare('SELECT * FROM gob_mp_resultados WHERE estudio_id = ? ORDER BY posicion ASC');
$st->execute([$id]);
$resultados = $st->fetchAll(PDO::FETCH_ASSOC);

$st = $pdo->prepare('SELECT * FROM gob_mp_precios WHERE estudio_id = ? ORDER BY precio_medio ASC');
$st->execute([$id]);
$precios = $st->fetchAll(PDO::FETCH_ASSOC);

$ubi = trim((string)($e['municipio'] ?? '') . (($e['municipio'] ?? '') && ($e['provincia'] ?? '') ? ', ' : '') . (string)($e['provincia'] ?? ''));

ob_start(); ?>
<h2 style="margin:0 0 4px"><?= s($e['titulo']) ?></h2>
<p style="margin:0 0 16px;color:#555;font-size:12px">
  Concepto: <strong><?= s($e['concepto']) ?></strong> ·
  Unidad: <strong><?= s(gobm_unidad_label((string)$e['unidad'])) ?></strong>
  <?php if ($ubi !== ''): ?> · Ubicación: <strong><?= s($ubi) ?></strong><?php endif; ?>
  · Tipo de obra: <strong><?= s(gob_type_label((string)$e['tipo_obra'])) ?></strong>
</p>

<table style="width:100%;border-collapse:collapse;margin-bottom:18px;font-size:12px">
  <tr><td style="padding:4px 8px;background:#f5f5f5;width:190px"><strong>Consulta lanzada</strong></td>
      <td style="padding:4px 8px"><?= s($e['consulta']) ?></td></tr>
  <tr><td style="padding:4px 8px;background:#f5f5f5"><strong>Buscador</strong></td>
      <td style="padding:4px 8px"><?= s(gobm_proveedores()[(string)$e['proveedor']]['label'] ?? (string)$e['proveedor']) ?></td></tr>
  <tr><td style="padding:4px 8px;background:#f5f5f5"><strong>Última búsqueda</strong></td>
      <td style="padding:4px 8px"><?= s(gob_datetime_es((string)($e['buscado_at'] ?? '')) ?: 'sin ejecutar') ?></td></tr>
  <?php if ((float)$e['precio_medio'] > 0): ?>
  <tr><td style="padding:4px 8px;background:#f5f5f5"><strong>Horquilla obtenida</strong></td>
      <td style="padding:4px 8px"><?= s(gob_money((float)$e['precio_min'], '') . ' – ' . gob_money((float)$e['precio_max']) . ' / ' . gobm_unidad_label((string)$e['unidad'])) ?>
      · medio <?= s(gob_money((float)$e['precio_medio'])) ?></td></tr>
  <?php endif; ?>
</table>

<h3 style="margin:0 0 6px;font-size:14px">Precios obtenidos (<?= count($precios) ?>)</h3>
<?php if (!$precios): ?>
  <p style="font-size:12px;color:#777">Este estudio todavía no tiene precios extraídos.</p>
<?php else: ?>
<table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:18px">
  <thead><tr style="background:#eee">
    <th style="padding:5px;text-align:left">Concepto</th>
    <th style="padding:5px;text-align:right">Mín</th>
    <th style="padding:5px;text-align:right">Medio</th>
    <th style="padding:5px;text-align:right">Máx</th>
    <th style="padding:5px;text-align:left">Ud.</th>
    <th style="padding:5px;text-align:left">Fuente</th>
    <th style="padding:5px;text-align:left">Fiabilidad</th>
    <th style="padding:5px;text-align:left">Método</th>
  </tr></thead>
  <tbody>
  <?php foreach ($precios as $p): ?>
    <tr style="border-bottom:1px solid #eee">
      <td style="padding:5px"><?= s($p['concepto']) ?><?= (int)$p['verificado'] === 1 ? ' ✔' : '' ?></td>
      <td style="padding:5px;text-align:right"><?= s(gob_money((float)$p['precio_min'], '')) ?></td>
      <td style="padding:5px;text-align:right"><strong><?= s(gob_money((float)$p['precio_medio'], '')) ?></strong></td>
      <td style="padding:5px;text-align:right"><?= s(gob_money((float)$p['precio_max'], '')) ?></td>
      <td style="padding:5px"><?= s(gobm_unidad_label((string)$p['unidad'])) ?></td>
      <td style="padding:5px"><?= s($p['fuente_nombre'] ?: '—') ?></td>
      <td style="padding:5px"><?= s(gobm_fiabilidades()[(string)$p['fiabilidad']]['label'] ?? (string)$p['fiabilidad']) ?></td>
      <td style="padding:5px"><?= s(gobm_metodos()[(string)$p['metodo']]['label'] ?? (string)$p['metodo']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<h3 style="margin:0 0 6px;font-size:14px">Fuentes consultadas (<?= count($resultados) ?>)</h3>
<?php if (!$resultados): ?>
  <p style="font-size:12px;color:#777">Todavía no se ha ejecutado ninguna búsqueda.</p>
<?php else: ?>
<ol style="font-size:11px;padding-left:18px;margin:0">
  <?php foreach ($resultados as $r): ?>
    <li style="margin-bottom:5px">
      <strong><?= s($r['titulo'] ?: $r['dominio']) ?></strong>
      — <?= s(gobm_estados_resultado()[(string)$r['estado']]['label'] ?? (string)$r['estado']) ?>
      <?php if ((int)$r['n_precios'] > 0): ?> · <?= (int)$r['n_precios'] ?> precio(s)<?php endif; ?>
      <br><span style="color:#666;word-break:break-all"><?= s($r['url']) ?></span>
    </li>
  <?php endforeach; ?>
</ol>
<?php endif; ?>

<p style="margin-top:20px;font-size:10px;color:#777;border-top:1px solid #ddd;padding-top:8px">
  Los importes recogidos aquí proceden de las páginas listadas y son ORIENTATIVOS: no sustituyen a una oferta
  de proveedor ni a una tarifa contratada. Los marcados como no verificados no han sido revisados por una persona.
</p>
<?php
$body = ob_get_clean();

echo gob_pdf_shell('Estudio de precios · ' . $e['titulo'], $body, [
    'subtitle' => 'Generado el ' . date('d/m/Y H:i'),
]);
exit;
