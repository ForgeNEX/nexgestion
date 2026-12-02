<?php
/**
 * NEX Obras · gob_rrhh — MATRIZ DE COMPETENCIAS/FORMACIONES.
 * Tabla cruzada trabajador × tipo de formación PRL, con estado vigente/
 * caducado/pendiente por celda — para saber rápido quién está cualificado
 * para qué tipo de obra. Se alimenta de los datos ya existentes de
 * views/prl.php (gob_prl); no crea una tabla de competencias nueva porque
 * las formaciones ya cubren el caso de uso.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobh_ensure_schema($pdo);

$flash = $module_action_result ?? null;

$trabs = $pdo->query("SELECT id, nombre, categoria, estado FROM gob_trabajadores WHERE estado='activo' ORDER BY nombre")->fetchAll();
$cats  = $pdo->query("SELECT nombre, label FROM gob_categorias ORDER BY label")->fetchAll(PDO::FETCH_KEY_PAIR);

$prl = $pdo->query("SELECT trabajador_id, formacion, estado, fecha_caducidad FROM gob_prl ORDER BY formacion")->fetchAll();

// Columnas = formaciones distintas registradas en el sistema (orden alfabético)
$formaciones = [];
foreach ($prl as $p) $formaciones[$p['formacion']] = true;
$formaciones = array_keys($formaciones);
sort($formaciones);

// Celda[trabajador_id][formacion] = fila de gob_prl más reciente (si hay varias, la de caducidad más lejana)
$celda = [];
foreach ($prl as $p) {
    $tid = (int)$p['trabajador_id'];
    $f   = $p['formacion'];
    if (!isset($celda[$tid][$f]) || (string)($p['fecha_caducidad'] ?? '') > (string)($celda[$tid][$f]['fecha_caducidad'] ?? '')) {
        $celda[$tid][$f] = $p;
    }
}

$kTrab = count($trabs);
$kForm = count($formaciones);
$kCeldas = 0; $kVigentes = 0;
foreach ($celda as $porForm) foreach ($porForm as $c) { $kCeldas++; if (($c['estado'] ?? '') === 'vigente') $kVigentes++; }
?>
<div data-module-root="gob_rrhh" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('grid-3x3', 'Matriz de competencias', 'Trabajador × formación PRL: quién está cualificado y con qué vigencia',
        '<a href="router.php?view=gobh_prl" hx-get="router.php?view=gobh_prl" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors bg-surface text-primary hover:bg-slate-50 border-slate-300"><i data-lucide="graduation-cap" class="w-3.5 h-3.5"></i>Gestionar formaciones</a>'
        . gobh_guide_button('matriz')) ?>

  <div id="gobh-guide-kpis"><?= gob_kpis([
      ['label' => 'Trabajadores activos', 'value' => $kTrab, 'color' => 'indigo', 'icon' => 'users'],
      ['label' => 'Formaciones distintas', 'value' => $kForm, 'color' => 'blue', 'icon' => 'graduation-cap'],
      ['label' => 'Cualificaciones vigentes', 'value' => $kVigentes, 'color' => 'emerald', 'icon' => 'badge-check'],
  ]) ?></div>

  <?php if (!$trabs || !$formaciones): ?>
  <div class="bg-surface rounded-xl border border-slate-200 px-4 py-10 text-center text-[12.5px] text-secondary">
    <i data-lucide="grid-3x3" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
    <?= !$trabs ? 'No hay trabajadores activos.' : 'Aún no hay formaciones PRL registradas: la matriz se rellena desde EPIs y formación PRL.' ?>
  </div>
  <?php else: ?>
  <div id="gobh-guide-matriz" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-auto max-h-[70vh]">
      <table class="text-[12px] border-collapse">
        <thead>
          <tr class="sticky top-0 z-10 bg-slate-50">
            <th class="sticky left-0 z-20 bg-slate-50 border-b border-r border-slate-200 px-3 py-2 text-left font-semibold text-secondary whitespace-nowrap">Trabajador</th>
            <?php foreach ($formaciones as $f): ?>
            <th class="border-b border-slate-200 px-2 py-2 font-semibold text-secondary whitespace-nowrap text-center" style="min-width:110px"><?= s($f) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($trabs as $t): $tid = (int)$t['id']; ?>
          <tr class="hover:bg-indigo-50/30">
            <td class="sticky left-0 z-10 bg-white border-r border-b border-slate-100 px-3 py-1.5 font-medium whitespace-nowrap">
              <a href="router.php?view=gobh_trabajador_detalle&id=<?= $tid ?>&tab=prl" hx-get="router.php?view=gobh_trabajador_detalle&id=<?= $tid ?>&tab=prl" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-700 hover:underline"><?= s((string)$t['nombre']) ?></a>
              <span class="block text-[10.5px] text-secondary"><?= s($cats[$t['categoria']] ?? (string)$t['categoria']) ?></span>
            </td>
            <?php foreach ($formaciones as $f):
                $c = $celda[$tid][$f] ?? null; ?>
            <td class="border-b border-slate-100 px-2 py-1.5 text-center">
              <?php if (!$c): ?>
                <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> justify-center w-6 h-6" title="Sin registro"><i data-lucide="minus" class="w-3 h-3"></i></span>
              <?php elseif ($c['estado'] === 'vigente'): ?>
                <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?> justify-center w-6 h-6" title="Vigente<?= $c['fecha_caducidad'] ? ' hasta ' . s(gob_date_es($c['fecha_caducidad'])) : '' ?>"><i data-lucide="check" class="w-3.5 h-3.5"></i></span>
              <?php elseif ($c['estado'] === 'caducada'): ?>
                <span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'sm'), ENT_QUOTES) ?> justify-center w-6 h-6" title="Caducada<?= $c['fecha_caducidad'] ? ' el ' . s(gob_date_es($c['fecha_caducidad'])) : '' ?>"><i data-lucide="x" class="w-3.5 h-3.5"></i></span>
              <?php else: ?>
                <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?> justify-center w-6 h-6" title="Pendiente"><i data-lucide="clock" class="w-3.5 h-3.5"></i></span>
              <?php endif; ?>
            </td>
            <?php endforeach; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <p class="text-[11px] text-slate-400 mt-2 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>Se alimenta de las formaciones PRL registradas (EPIs y formación PRL). Una celda vacía significa que el trabajador no tiene esa formación registrada.</p>
  <?php endif; ?>
</div>
<script data-fragment-script="gobh-guide-steps-matriz">
window.gobhGuideSteps = window.gobhGuideSteps || {};
window.gobhGuideSteps.matriz = [
  { sel: null, title: 'Matriz de competencias', text: 'Tabla cruzada trabajador × formación PRL: de un vistazo, quién está cualificado para cada tipo de trabajo y con qué vigencia. Se alimenta automáticamente de la formación PRL registrada en cada ficha de trabajador, no es una tabla independiente.' },
  { sel: '#gobh-guide-kpis', title: 'Indicadores', text: 'Trabajadores activos, formaciones distintas registradas en el sistema y número total de cualificaciones actualmente vigentes.' },
  { sel: '#gobh-guide-matriz', title: 'Cómo leer la matriz', text: 'Cada fila es un trabajador y cada columna una formación. El check verde es «vigente», la X roja «caducada», el reloj ámbar «pendiente» y el guion gris indica que no hay registro de esa formación para ese trabajador. Haz clic en el nombre para ir a su pestaña de Formación PRL.' },
  { sel: null, title: 'Gestionar formaciones', text: 'El botón «Gestionar formaciones» lleva a la vista EPIs y formación PRL, donde se dan de alta o se eliminan las formaciones que después aparecen aquí como columnas.' }
];
</script>
<?= gobh_guide_engine_js() ?>
<?= gob_shared_js() ?><?= gobh_date_esc_js() ?>
