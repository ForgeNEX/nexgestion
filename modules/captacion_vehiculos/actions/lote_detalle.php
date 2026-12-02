<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · lote_detalle — detalle de un lote de importación.
 *
 * GET: id (cv_import_lotes.id). Devuelve un fragmento HTML (resumen del lote +
 * tabla de cv_anuncio_eventos del lote, patrón dup_panel.php: emite su propio
 * cuerpo y `return;` sin array) o, con ajax=1, JSON vía cv_action_respond.
 * Se usa desde el historial de lotes de la vista de importación (hx-get).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_importar.ver', 'capt_panel.ver'], ['GET']);
$ajax  = (int)($_GET['ajax'] ?? 0) === 1;
if (!$guard['ok']) {
    if ($ajax) return $guard;
    echo '<div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-[12.5px]">'
       . s((string)($guard['msg'] ?? 'No tienes permiso para ver el detalle del lote.')) . '</div>';
    return;
}
require_once __DIR__ . '/../includes/ui.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_GET['id'] ?? 0);

$lote = null;
if ($id > 0) {
    try {
        $st = $pdo->prepare('SELECT * FROM cv_import_lotes WHERE id = ?');
        $st->execute([$id]);
        $lote = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) { $lote = null; }
}
if (!$lote) {
    if ($ajax) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El lote de importación no existe.']);
    echo '<div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-4 py-3 text-[12.5px]">El lote de importación no existe.</div>';
    return;
}

$eventos = [];
try {
    $st = $pdo->prepare('SELECT e.*, c.matricula, c.marca, c.modelo, c.anuncio_titulo, c.prop_nombre
                         FROM cv_anuncio_eventos e
                         LEFT JOIN cv_captaciones c ON c.id = e.captacion_id
                         WHERE e.lote_id = ?
                         ORDER BY e.id DESC LIMIT 500');
    $st->execute([$id]);
    $eventos = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { $eventos = []; }

if ($ajax) {
    return cv_action_respond(['ok' => true, 'lote' => $lote, 'eventos' => $eventos]);
}

$tipoEv = function (string $t): array {
    $map = [
        'alta'        => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'sparkles',       'Alta'],
        'precio_baja' => ['bg-sky-50 text-sky-700 border-sky-200',             'trending-down',  'Bajada de precio'],
        'precio_sube' => ['bg-orange-50 text-orange-700 border-orange-200',    'trending-up',    'Subida de precio'],
        'cambio'      => ['bg-slate-100 text-slate-600 border-slate-300',      'pencil-line',    'Cambio'],
        'retirado'    => ['bg-red-50 text-red-700 border-red-200',             'eye-off',        'Retirado'],
        'republicado' => ['bg-amber-50 text-amber-700 border-amber-200',       'rotate-ccw',     'Republicado'],
    ];
    return $map[$t] ?? ['bg-slate-100 text-slate-600 border-slate-300', 'circle', $t !== '' ? $t : '—'];
};
$chips = [
    ['Total', (int)$lote['total'], 'text-primary'],
    ['Nuevas', (int)$lote['nuevas'], 'text-emerald-600'],
    ['Actualizadas', (int)$lote['actualizadas'], 'text-sky-600'],
    ['Sin cambios', (int)$lote['sin_cambios'], 'text-slate-500'],
    ['Ya gestionadas', (int)$lote['ya_gestionadas'], 'text-violet-600'],
    ['Retiradas', (int)$lote['retiradas'], 'text-red-600'],
    ['Republicadas', (int)$lote['republicadas'], 'text-amber-600'],
    ['Repetidas', (int)$lote['duplicadas'], 'text-amber-700'],
    ['Errores', (int)$lote['errores'], 'text-red-600'],
];
$portalesTxt = [];
foreach (array_filter(array_map('trim', explode(',', (string)($lote['portales'] ?? '')))) as $p) {
    $portalesTxt[] = cv_opt_label('plataforma', $p, $p);
}
?>
<div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
  <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/60">
    <h3 class="text-[13.5px] font-bold text-primary flex items-center gap-2">
      <i data-lucide="package-search" class="w-4 h-4 text-indigo-500"></i>
      Lote de importación #<?= (int)$lote['id'] ?>
      <span class="inline-flex items-center px-2 py-0.5 rounded-full border text-[10.5px] font-semibold <?= (string)$lote['modo'] === 'scrapper' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-slate-100 text-slate-600 border-slate-300' ?>">
        <?= (string)$lote['modo'] === 'scrapper' ? 'Scrapper' : 'Plantilla' ?></span>
      <?php if ((int)$lote['sync_retiradas'] === 1): ?>
      <span class="inline-flex items-center px-2 py-0.5 rounded-full border text-[10.5px] font-semibold bg-red-50 text-red-700 border-red-200">Sincronizó retiradas</span>
      <?php endif; ?>
    </h3>
    <p class="text-[11.5px] text-secondary mt-0.5">
      <?= s((string)($lote['fichero'] ?: 'fichero sin nombre')) ?> ·
      <?= s(cv_datetime_es((string)$lote['created_at'])) ?> ·
      importado por <?= s((string)($lote['usuario'] ?: '—')) ?>
      <?php if ($portalesTxt): ?> · portales: <?= s(implode(', ', $portalesTxt)) ?><?php endif; ?>
    </p>
  </div>

  <div class="flex flex-wrap gap-2 px-4 py-3 border-b border-slate-100">
    <?php foreach ($chips as [$lbl, $num, $cls]): ?>
    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 text-[11.5px]">
      <span class="font-bold <?= $cls ?>"><?= $num ?></span>
      <span class="text-secondary"><?= s($lbl) ?></span>
    </span>
    <?php endforeach; ?>
  </div>

  <?php if (!$eventos): ?>
    <div class="px-4 py-8 text-center text-secondary text-[12.5px]">
      Este lote no generó eventos de anuncio (altas, cambios de precio, retiradas o republicaciones).
    </div>
  <?php else: ?>
    <div class="overflow-x-auto" style="max-height:24rem;overflow-y:auto">
      <table class="w-full text-[12.5px]">
        <thead class="sticky top-0">
          <tr>
            <?= cv_th_plain('Fecha') ?>
            <?= cv_th_plain('Captación') ?>
            <?= cv_th_plain('Evento') ?>
            <?= cv_th_plain('Campo') ?>
            <?= cv_th_plain('Antes') ?>
            <?= cv_th_plain('Después') ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($eventos as $e):
            [$cls, $ico, $lbl] = $tipoEv((string)$e['tipo']);
            $cid = (int)$e['captacion_id'];
            $veh = trim((string)($e['marca'] ?? '') . ' ' . (string)($e['modelo'] ?? ''));
            if ($veh === '') $veh = mb_substr((string)($e['anuncio_titulo'] ?? ''), 0, 40);
            $urlF = 'router.php?view=capt_ficha&id=' . $cid;
        ?>
          <tr class="hover:bg-slate-50/60">
            <td class="px-3 py-1.5 text-secondary whitespace-nowrap"><?= s(cv_datetime_es((string)$e['created_at'])) ?></td>
            <td class="px-3 py-1.5">
              <a href="<?= s($urlF) ?>" hx-get="<?= s($urlF) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="text-indigo-600 font-semibold hover:underline">#<?= $cid ?></a>
              <span class="text-primary"> <?= s($veh !== '' ? $veh : ((string)($e['matricula'] ?? '') ?: '—')) ?></span>
              <?php if (!empty($e['prop_nombre'])): ?><span class="text-[11px] text-secondary"> · <?= s((string)$e['prop_nombre']) ?></span><?php endif; ?>
            </td>
            <td class="px-3 py-1.5 whitespace-nowrap">
              <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[10.5px] font-semibold <?= $cls ?>">
                <i data-lucide="<?= $ico ?>" class="w-3 h-3"></i><?= s($lbl) ?></span>
            </td>
            <td class="px-3 py-1.5 text-secondary"><?= s((string)($e['campo'] ?? '') ?: '—') ?></td>
            <td class="px-3 py-1.5 text-secondary" style="max-width:14rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= s((string)($e['valor_anterior'] ?? '') !== '' ? (string)$e['valor_anterior'] : '—') ?></td>
            <td class="px-3 py-1.5 text-primary" style="max-width:14rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= s((string)($e['valor_nuevo'] ?? '') !== '' ? (string)$e['valor_nuevo'] : '—') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<script data-fragment-script="cv-lote-detalle-icons">if (window.cvIcons) window.cvIcons();</script>
<?php
return;
