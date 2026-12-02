<?php
/**
 * GOOGLE BUSINESS · Radar SEO (gb_radar) — Sección 9.
 * Radar continuo de competencia y keywords de la ficha activa:
 *  - Auto-run al cargar si la frecuencia configurada venció (diaria/semanal);
 *    en producción el core puede llamar gb_radar_run() desde su cron.
 *  - [Analizar ahora] (radar_analyze forzado, muestra el resumen devuelto) y
 *    [Configurar radar] (modal: frecuencia, radio, zona, fuentes con estado
 *    de disponibilidad, máx. competidores → radar_config_save).
 *  - Panel «Oportunidades ahora mismo»: top recomendaciones abiertas por
 *    puntuación con [Convertir en tarea] / [Convertir en post] / descartar.
 *  - Alertas (no leídas resaltadas; alerta_leida / alertas_leidas).
 *  - Gráfica Apache ECharts «tú vs competencia» (reseñas propias acumuladas vs
 *    2 competidores top desde gb_competidor_historial).
 *  - Historial de análisis (gb_radar_runs, resumen expandible) + [Informe]
 *    (radar_informe imprimible) + exportación CSV (radar_export).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/ai.php';
require_once __DIR__ . '/../includes/radar.php';
gb_require('ver');

$flash = $module_action_result ?? null;
$pdo   = $GLOBALS['pdo'];

echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();

$listing = gb_listing_activo();
if (!$listing) {
    echo '<div data-module-root="google_bussines">';
    echo gb_page_header('radar', 'Radar SEO', 'Vigilancia continua de competencia y keywords de tus fichas', gb_listing_selector('gb_radar'));
    echo '<div class="bg-surface rounded-xl border border-slate-200 p-10 text-center">
            <i data-lucide="radar" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>
            <p class="text-sm font-semibold text-primary">Todavía no hay fichas que vigilar</p>
            <p class="text-[12px] text-secondary mt-1 mb-4">Crea tu primera ficha de Google Business para activar el radar de competencia.</p>'
        . gb_btn('router.php?view=gb_listings', 'map-pin', 'Ir a Fichas / ubicaciones')
        . '</div></div>';
    return;
}
$lid    = (int)$listing['id'];
$config = gb_radar_config($lid);

// ── Auto-run: el "radar de fondo" del preview (regla de la Sección 9) ────────
$autoEjecutado = false;
if (($config['frecuencia'] ?? 'semanal') !== 'manual' && gb_radar_vencido($config)) {
    try {
        $auto = gb_radar_run($lid, false);
        $autoEjecutado = !empty($auto['ejecutado']);
        if ($autoEjecutado) $config = gb_radar_config($lid); // refresca ultimo_analisis
    } catch (Throwable $e) { error_log('[gb_radar auto-run] ' . $e->getMessage()); }
}

$fuentesCatalogo = gb_radar_fuentes();
$fuentesConfig   = gb_json_list($config['fuentes'] ?? '');
$frecuencias     = gb_radar_frecuencias();
$tiposReco       = gb_tipos_recomendacion();
$iaOn            = gb_ai_disponible();

// ── Datos de la ficha ────────────────────────────────────────────────────────
$st = $pdo->prepare("SELECT r.*, k.keyword AS kw FROM gb_recomendaciones r LEFT JOIN gb_keywords k ON k.id = r.keyword_id
                     WHERE r.listing_id = ? AND r.estado = 'nueva' ORDER BY r.puntuacion DESC, r.prioridad ASC LIMIT 10");
$st->execute([$lid]);
$oportunidades = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$st = $pdo->prepare('SELECT * FROM gb_alertas WHERE listing_id = ? ORDER BY leida ASC, created_at DESC LIMIT 15');
$st->execute([$lid]);
$alertas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
$st = $pdo->prepare('SELECT COUNT(*) FROM gb_alertas WHERE listing_id = ? AND leida = 0');
$st->execute([$lid]);
$alertasNoLeidas = (int)$st->fetchColumn();

$st = $pdo->prepare('SELECT * FROM gb_competidores WHERE listing_id = ? AND activo = 1 ORDER BY num_reviews DESC');
$st->execute([$lid]);
$competidores = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$st = $pdo->prepare('SELECT * FROM gb_radar_runs WHERE listing_id = ? ORDER BY fecha DESC, id DESC LIMIT 12');
$st->execute([$lid]);
$runs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$st = $pdo->prepare('SELECT COUNT(*) FROM gb_keywords WHERE listing_id = ? AND activo = 1');
$st->execute([$lid]);
$numKeywords = (int)$st->fetchColumn();

$sinDatosRadar = !$competidores && !$runs && !$oportunidades && $numKeywords === 0;

// ── Serie "tú vs competencia" (12 semanas, lunes ISO) ────────────────────────
$semanas = [];
$lunes0  = strtotime(date('o') . '-W' . date('W') . '-1');
for ($i = 11; $i >= 0; $i--) $semanas[] = date('Y-m-d', strtotime('-' . ($i * 7) . ' days', $lunes0));

$st = $pdo->prepare('SELECT fecha FROM gb_reviews WHERE listing_id = ? ORDER BY fecha');
$st->execute([$lid]);
$fechasReviews = array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
$seriePropia = [];
foreach ($semanas as $lunes) {
    $finSemana = date('Y-m-d', strtotime($lunes . ' +6 days'));
    $n = 0;
    foreach ($fechasReviews as $f) { if (substr($f, 0, 10) <= $finSemana) $n++; }
    $seriePropia[] = $n;
}
$top2 = array_slice($competidores, 0, 2);
$seriesComp = [];
$stH = $pdo->prepare('SELECT num_reviews FROM gb_competidor_historial WHERE competidor_id = ? AND fecha <= ? ORDER BY fecha DESC LIMIT 1');
foreach ($top2 as $c) {
    $serie = [];
    foreach ($semanas as $lunes) {
        $stH->execute([(int)$c['id'], date('Y-m-d', strtotime($lunes . ' +6 days'))]);
        $v = $stH->fetchColumn();
        $serie[] = $v === false ? null : (int)$v;
    }
    $seriesComp[] = ['name' => (string)$c['nombre'], 'data' => $serie];
}
$chartData = [
    'labels' => array_map(fn($d) => date('d/m', strtotime($d)), $semanas),
    'series' => array_merge([['name' => $listing['nombre'] . ' (tú)', 'data' => $seriePropia]], $seriesComp),
];

$prioReco = [1 => ['label' => 'Alta', 'tone' => 'danger'],
             2 => ['label' => 'Media', 'tone' => 'warning'],
             3 => ['label' => 'Baja', 'tone' => 'neutral']];
$prioAlerta = ['alta' => 'danger', 'media' => 'warning', 'baja' => 'neutral'];
$iconosAlerta = ['competidor' => 'swords', 'keyword' => 'search', 'review' => 'message-square',
                 'horario' => 'clock', 'festivo' => 'calendar-days', 'sistema' => 'settings-2'];
?>
<div data-module-root="google_bussines"
     x-data="{}"
     @gb-radar-resumen.window="window.CorePines.openModal('gb-radar-result-modal', { initialFocus: '[data-core-pines-modal-dialog]' })">
  <style>[x-cloak]{display:none !important}</style>

  <?php
  $botones = gb_listing_selector('gb_radar')
    . '<button type="button" id="gb-radar-analyze-btn" onclick="gbRadarAnalyze(' . $lid . ')"
         class="' . s(ui_button_classes('primary', 'sm')) . '">
         <i data-lucide="radar" class="w-3.5 h-3.5"></i><span>Analizar ahora</span></button>'
    . '<button type="button" onclick="gbRadarConfigOpen()"
         class="' . s(ui_button_classes('secondary', 'sm')) . '">
         <i data-lucide="settings-2" class="w-3.5 h-3.5"></i>Configurar radar</button>'
    . '<form method="POST" action="router.php?view=gb_radar&action=radar_informe" hx-boost="false" target="_blank" class="inline">
         <input type="hidden" name="listing_id" value="' . $lid . '">
         <button type="submit" class="' . s(ui_button_classes('secondary', 'sm')) . '">
           <i data-lucide="file-text" class="w-3.5 h-3.5"></i>Informe</button></form>'
    . '<form method="POST" action="router.php?view=gb_radar&action=radar_export" hx-boost="false" target="_blank" class="inline">
         <input type="hidden" name="listing_id" value="' . $lid . '">
         <button type="submit" title="Exportar competidores y keywords en CSV"
                 class="' . s(ui_button_classes('secondary', 'sm')) . '">
           <i data-lucide="download" class="w-3.5 h-3.5"></i>CSV</button></form>';
  echo gb_page_header('radar', 'Radar SEO',
      'Vigilancia continua de competencia, keywords y oportunidades de «' . s((string)$listing['nombre']) . '»', $botones);
  ?>

  <?php if ($autoEjecutado): ?>
  <div class="flex items-center gap-2 rounded-lg bg-indigo-50 border border-indigo-200 px-3 py-2 mb-3 text-[12px] text-indigo-800">
    <i data-lucide="sparkles" class="w-3.5 h-3.5 shrink-0"></i>
    Análisis automático ejecutado al abrir el radar (frecuencia <?= s($frecuencias[$config['frecuencia']]['label'] ?? $config['frecuencia']) ?> vencida). Los datos que ves ya están al día.
  </div>
  <?php endif; ?>

  <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mb-4 text-[11.5px] text-secondary">
    <span class="inline-flex items-center gap-1"><i data-lucide="timer" class="w-3.5 h-3.5 text-indigo-500"></i>
      Frecuencia: <strong class="text-primary"><?= s($frecuencias[$config['frecuencia']]['label'] ?? $config['frecuencia']) ?></strong></span>
    <span class="inline-flex items-center gap-1"><i data-lucide="history" class="w-3.5 h-3.5 text-indigo-500"></i>
      Último análisis: <strong class="text-primary"><?= s($config['ultimo_analisis'] ? gb_datetime_es($config['ultimo_analisis']) : 'nunca') ?></strong></span>
    <span class="inline-flex items-center gap-1"><i data-lucide="map" class="w-3.5 h-3.5 text-indigo-500"></i>
      Zona: <strong class="text-primary"><?= s(($config['zona'] ?: 'sin definir') . ' · ' . str_replace('.', ',', (string)$config['radio_km']) . ' km') ?></strong></span>
    <span class="inline-flex items-center gap-1"><i data-lucide="swords" class="w-3.5 h-3.5 text-indigo-500"></i>
      <strong class="text-primary"><?= count($competidores) ?></strong>&nbsp;competidores vigilados · <strong class="text-primary"><?= $numKeywords ?></strong>&nbsp;keywords</span>
  </div>

  <?php if ($sinDatosRadar): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-10 text-center mb-4">
    <i data-lucide="radar" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>
    <p class="text-sm font-semibold text-primary">El radar de esta ficha todavía no tiene datos</p>
    <p class="text-[12px] text-secondary mt-1 mb-4">Lanza el primer análisis: detectará competidores cercanos, keywords con hueco y oportunidades accionables.</p>
    <button type="button" onclick="gbRadarAnalyze(<?= $lid ?>)"
            class="<?= s(ui_button_classes('primary', 'sm')) ?>">
      <i data-lucide="radar" class="w-3.5 h-3.5"></i>Ejecutar el primer análisis</button>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 mb-4">
    <!-- ── Oportunidades ahora mismo ─────────────────────────────────────── -->
    <div class="xl:col-span-2 bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
        <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5">
          <i data-lucide="zap" class="w-3.5 h-3.5 text-amber-500"></i>Oportunidades ahora mismo
          <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>"><?= count($oportunidades) ?></span></p>
        <p class="text-[10.5px] text-secondary">ordenadas por potencial (0-100)</p>
      </div>
      <?php if (!$oportunidades): ?>
      <div class="p-8 text-center text-secondary text-[12.5px]">
        <i data-lucide="party-popper" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
        No hay oportunidades pendientes. El próximo análisis del radar generará nuevas recomendaciones si detecta movimientos.
      </div>
      <?php else: ?>
      <div class="divide-y divide-slate-100">
        <?php foreach ($oportunidades as $o):
            $tipo = $tiposReco[(string)$o['tipo']] ?? ['label' => (string)$o['tipo'], 'color' => 'slate', 'icon' => 'tag'];
            $tipoTono = gb_badge_tone((string)($tipo['color'] ?? 'slate'));
            $prio = $prioReco[(int)$o['prioridad']] ?? $prioReco[2];
            $punt = (int)$o['puntuacion'];
            $puntCls = $punt >= 75 ? 'text-emerald-600' : ($punt >= 50 ? 'text-amber-600' : 'text-slate-500'); ?>
        <div class="px-4 py-3 hover:bg-indigo-50/30 transition-colors">
          <div class="flex items-start gap-3">
            <div class="flex flex-col items-center shrink-0 w-11">
              <span class="text-[17px] font-bold tabular-nums <?= $puntCls ?>"><?= $punt ?></span>
              <span class="text-[9px] uppercase tracking-wide text-slate-400">/100</span>
            </div>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-1.5 mb-0.5">
              <span class="<?= s(ui_badge_classes($tipoTono, 'soft', 'xs')) ?>">
                  <i data-lucide="<?= s($tipo['icon'] ?? 'tag') ?>" class="w-3 h-3"></i><?= s($tipo['label']) ?></span>
                <span class="<?= s(ui_badge_classes($prio['tone'], 'soft', 'xs')) ?>">Prioridad <?= s($prio['label']) ?></span>
                <?php if (!empty($o['kw'])): ?>
                <span class="<?= s(ui_badge_classes('info', 'soft', 'xs')) ?>">«<?= s((string)$o['kw']) ?>»</span>
                <?php endif; ?>
              </div>
              <p class="text-[13px] font-semibold text-primary leading-snug"><?= s((string)$o['titulo']) ?></p>
              <?php if (!empty($o['detalle'])): ?>
              <p class="text-[11.5px] text-secondary mt-0.5 leading-snug"><?= s((string)$o['detalle']) ?></p>
              <?php endif; ?>
            </div>
            <div class="flex flex-col sm:flex-row items-end sm:items-center gap-1.5 shrink-0">
              <button type="button" onclick="gbRecTarea(<?= (int)$o['id'] ?>)" title="Añadir al checklist de tareas pendientes"
                      class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                <i data-lucide="list-plus" class="w-3 h-3"></i>Tarea</button>
              <button type="button" onclick="gbRecPost(<?= (int)$o['id'] ?>)" title="Crear un borrador de publicación con IA sobre este tema"
                      class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= $iaOn ? '' : 'opacity-60' ?>">
                <i data-lucide="megaphone" class="w-3 h-3"></i>Post</button>
              <button type="button" onclick="gbRecDescartar(<?= (int)$o['id'] ?>, '<?= s(addslashes((string)$o['titulo'])) ?>')" title="Descartar recomendación" aria-label="Descartar recomendación"
                      class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>">
                <i data-lucide="x" class="w-3.5 h-3.5"></i></button>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- ── Alertas del radar ─────────────────────────────────────────────── -->
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
        <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5">
          <i data-lucide="bell-ring" class="w-3.5 h-3.5 text-red-500"></i>Alertas
          <?php if ($alertasNoLeidas): ?><span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'xs'), ENT_QUOTES) ?>"><?= $alertasNoLeidas ?> sin leer</span><?php endif; ?>
        </p>
        <?php if ($alertasNoLeidas): ?>
        <button type="button" onclick="gbAlertasLeidas(<?= $lid ?>)" class="<?= s(ui_button_classes('ghost', 'sm')) ?>">Marcar todas leídas</button>
        <?php endif; ?>
      </div>
      <?php if (!$alertas): ?>
      <div class="p-8 text-center text-secondary text-[12.5px]">
        <i data-lucide="bell-off" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>Sin alertas por ahora: el radar avisará de movimientos relevantes de la competencia.
      </div>
      <?php else: ?>
      <div class="divide-y divide-slate-100 max-h-[430px] overflow-y-auto">
        <?php foreach ($alertas as $a): $noLeida = (int)$a['leida'] === 0; ?>
        <div class="px-3.5 py-2.5 flex items-start gap-2.5 <?= $noLeida ? 'bg-red-50/40' : 'opacity-70' ?>">
          <span class="w-6 h-6 rounded-lg <?= $noLeida ? 'bg-red-100 border border-red-200' : 'bg-slate-100 border border-slate-200' ?> flex items-center justify-center shrink-0 mt-0.5">
            <i data-lucide="<?= s($iconosAlerta[(string)$a['tipo']] ?? 'bell') ?>" class="w-3 h-3 <?= $noLeida ? 'text-red-600' : 'text-slate-400' ?>"></i></span>
          <div class="min-w-0 flex-1">
            <p class="text-[12px] font-semibold text-primary leading-snug"><?= s((string)$a['titulo']) ?></p>
            <?php if (!empty($a['detalle'])): ?><p class="text-[11px] text-secondary mt-0.5 leading-snug"><?= s((string)$a['detalle']) ?></p><?php endif; ?>
            <div class="flex items-center gap-1.5 mt-1">
              <span class="<?= s(ui_badge_classes($prioAlerta[(string)$a['prioridad']] ?? $prioAlerta['media'], 'soft', 'xs')) ?>"><?= s(ucfirst((string)$a['prioridad'])) ?></span>
              <span class="text-[10px] text-slate-400"><?= s(gb_ago((string)$a['created_at'])) ?></span>
            </div>
          </div>
          <?php if ($noLeida): ?>
          <button type="button" onclick="gbAlertaLeida(<?= (int)$a['id'] ?>)" title="Marcar como leída" aria-label="Marcar alerta como leída"
                  class="shrink-0 <?= s(ui_button_classes('secondary', 'sm', true)) ?>">
            <i data-lucide="check" class="w-3.5 h-3.5"></i></button>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ── Tú vs competencia (evolución de reseñas) ────────────────────────── -->
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5">
        <i data-lucide="line-chart" class="w-3.5 h-3.5 text-indigo-500"></i>Tú vs competencia · reseñas acumuladas (12 semanas)</p>
      <?php if ($top2): ?>
      <p class="text-[10.5px] text-secondary">comparando con <?= s(implode(' y ', array_map(fn($c) => '«' . $c['nombre'] . '»', $top2))) ?></p>
      <?php endif; ?>
    </div>
    <?php if (!$competidores): ?>
    <div class="p-8 text-center text-secondary text-[12.5px]">
      <i data-lucide="line-chart" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
      Aún no hay competidores vigilados: ejecuta un análisis para que el radar los detecte y empiece la comparativa.
    </div>
    <?php else: ?>
    <div class="p-3"><div id="gb-radar-chart" style="min-height:265px"></div></div>
    <?php endif; ?>
  </div>

  <!-- ── Historial de análisis ───────────────────────────────────────────── -->
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5">
        <i data-lucide="history" class="w-3.5 h-3.5 text-indigo-500"></i>Historial de análisis</p>
      <p class="text-[10.5px] text-secondary"><?= count($runs) ?> análisis registrados</p>
    </div>
    <?php if (!$runs): ?>
    <div class="p-8 text-center text-secondary text-[12.5px]">
      <i data-lucide="hourglass" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>Todavía no se ha ejecutado ningún análisis del radar en esta ficha.
    </div>
    <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-[12.5px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gb_th_plain('Fecha') . gb_th_plain('Fuente') . gb_th_plain('Alertas', 'center') . gb_th_plain('Recomendaciones', 'center') . gb_th_plain('Resumen') ?>
        </tr></thead>
        <tbody>
          <?php foreach ($runs as $run):
              $resumenRun = (string)($run['resumen'] ?? '');
              $corto = function_exists('mb_substr') ? mb_substr($resumenRun, 0, 110) : substr($resumenRun, 0, 110);
              $esLargo = (function_exists('mb_strlen') ? mb_strlen($resumenRun) : strlen($resumenRun)) > 110; ?>
          <tr class="border-b border-slate-100 align-top hover:bg-indigo-50/30" x-data="{ open: false }">
            <td class="px-3 py-2 whitespace-nowrap font-medium text-primary"><?= s(gb_datetime_es((string)$run['fecha'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><span class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?>">
              <i data-lucide="satellite-dish" class="w-3 h-3 text-indigo-500"></i><?= s((string)($run['fuente'] ?: 'simulación')) ?></span></td>
            <td class="px-3 py-2 text-center"><span class="text-[12px] font-bold <?= (int)$run['num_alertas'] > 0 ? 'text-red-600' : 'text-slate-400' ?>"><?= (int)$run['num_alertas'] ?></span></td>
            <td class="px-3 py-2 text-center"><span class="text-[12px] font-bold <?= (int)$run['num_recomendaciones'] > 0 ? 'text-indigo-600' : 'text-slate-400' ?>"><?= (int)$run['num_recomendaciones'] ?></span></td>
            <td class="px-3 py-2 text-secondary leading-snug">
              <span x-show="!open"><?= s($corto) ?><?= $esLargo ? '…' : '' ?></span>
              <span x-show="open" x-cloak style="white-space:pre-line"><?= s($resumenRun) ?></span>
              <?php if ($esLargo): ?>
              <button type="button" @click="open = !open" class="mt-0.5 <?= s(ui_button_classes('ghost', 'sm')) ?>" x-text="open ? 'Ver menos ↑' : 'Ver completo ↓'"></button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── Modal · Configurar radar ────────────────────────────────────────── -->
  <div id="gb-radar-config-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gb-radar-config-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <div class="flex items-center gap-2">
          <span class="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center">
            <i data-lucide="settings-2" class="w-4 h-4 text-indigo-600"></i></span>
          <div>
            <h2 id="gb-radar-config-title" class="text-[14px] font-bold text-primary">Configurar radar</h2>
            <p class="text-[11px] text-secondary"><?= s((string)$listing['nombre']) ?></p>
          </div>
        </div>
        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close">&times;</button>
      </header>
      <form id="gb-radar-config-form" class="core-pines-modal__form" autocomplete="off">
        <div class="core-pines-modal__body space-y-3.5">
        <input type="hidden" name="listing_id" value="<?= $lid ?>">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="gb-radar-frecuencia" class="<?= s(ui_field_label_classes('sm')) ?>">Frecuencia de análisis <span class="text-red-500">*</span></label>
            <select id="gb-radar-frecuencia" name="frecuencia" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach ($frecuencias as $fk => $f): ?>
              <option value="<?= s($fk) ?>" <?= ($config['frecuencia'] ?? 'semanal') === $fk ? 'selected' : '' ?>><?= s($f['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <p data-err-for="frecuencia" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div>
            <label for="gb-radar-max-competidores" class="<?= s(ui_field_label_classes('sm')) ?>">Máx. competidores vigilados <span class="text-red-500">*</span></label>
            <input id="gb-radar-max-competidores" type="number" name="max_competidores" min="1" max="25" value="<?= (int)$config['max_competidores'] ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="max_competidores" class="text-[11px] text-red-600 mt-1"></p>
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="gb-radar-radio-km" class="<?= s(ui_field_label_classes('sm')) ?>">Radio de vigilancia (km) <span class="text-red-500">*</span></label>
            <input id="gb-radar-radio-km" type="text" name="radio_km" inputmode="decimal" value="<?= s(str_replace('.', ',', (string)$config['radio_km'])) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <p data-err-for="radio_km" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div>
            <label for="gb-radar-zona" class="<?= s(ui_field_label_classes('sm')) ?>">Zona / área a vigilar</label>
            <input id="gb-radar-zona" type="text" name="zona" maxlength="160" value="<?= s((string)($config['zona'] ?? '')) ?>" placeholder="p. ej. Casco Antiguo y Macarena" class="<?= s(ui_field_classes('text', 'sm')) ?>">
          </div>
        </div>
        <div>
          <p class="<?= s(ui_field_label_classes('sm')) ?>">Fuentes de datos <span class="text-red-500">*</span></p>
          <div class="space-y-1.5">
            <?php foreach ($fuentesCatalogo as $fk => $f): $disp = !empty($f['disponible']); ?>
            <label class="flex items-start gap-2.5 rounded-lg border px-3 py-2 cursor-pointer transition-colors <?= $disp ? 'border-slate-200 hover:border-indigo-300' : 'border-slate-200 bg-slate-50' ?>">
              <input type="checkbox" name="fuentes[]" value="<?= s($fk) ?>" <?= in_array($fk, $fuentesConfig, true) ? 'checked' : '' ?>
                     class="mt-0.5 <?= s(ui_field_classes('choice')) ?>">
              <span class="min-w-0 flex-1">
                <span class="flex items-center gap-1.5">
                  <span class="text-[12.5px] font-semibold text-primary"><?= s($f['label']) ?></span>
                  <?php if ($disp): ?>
                  <span class="<?= s(ui_badge_classes('success', 'soft', 'sm')) ?>">Disponible</span>
                  <?php else: ?>
                  <span class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?>">No disponible</span>
                  <?php endif; ?>
                </span>
                <span class="block text-[10.5px] text-secondary mt-0.5 leading-snug"><?= s((string)$f['detalle']) ?></span>
              </span>
            </label>
            <?php endforeach; ?>
          </div>
          <p data-err-for="fuentes" class="text-[11px] text-red-600 mt-1"></p>
          <p class="text-[10.5px] text-slate-400 mt-1.5">Si ninguna fuente marcada está disponible, el radar del entorno de demostración usa la simulación local determinista.</p>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">
            <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar configuración</button>
        </div>
      </form>
    </section>
    </div>
  </div>

  <!-- ── Modal · Resumen del análisis (tras «Analizar ahora») ────────────── -->
  <div id="gb-radar-result-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gb-radar-result-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <div class="flex items-center gap-2">
          <span class="w-8 h-8 rounded-lg bg-emerald-50 border border-emerald-100 flex items-center justify-center">
            <i data-lucide="radar" class="w-4 h-4 text-emerald-600"></i></span>
          <div>
            <h2 id="gb-radar-result-title" class="text-[14px] font-bold text-primary">Análisis completado</h2>
            <p class="text-[11px] text-secondary" id="gb-radar-result-counts"></p>
          </div>
        </div>
        <button type="button" onclick="gbRadarResultClose()" aria-label="Cerrar y actualizar" class="core-pines-modal__close">&times;</button>
      </header>
      <div class="core-pines-modal__body">
        <p class="text-[12.5px] text-primary leading-relaxed whitespace-pre-line" id="gb-radar-result-summary"></p>
        <div class="flex justify-end mt-4">
          <button type="button" onclick="gbRadarResultClose()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
            <i data-lucide="refresh-ccw" class="w-3.5 h-3.5"></i>Ver los datos actualizados</button>
        </div>
      </div>
    </section>
    </div>
  </div>

  <script type="application/json" id="gb-radar-chart-data"><?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
</div>

<script data-fragment-script="gb-radar">
(function () {
  var modalScope = document.querySelector('[data-module-root="google_bussines"]');
  if (modalScope && window.CorePines && typeof window.CorePines.mountModals === 'function') {
    window.CorePines.mountModals(modalScope);
    window.CoreSelect && typeof window.CoreSelect.mount === 'function' && window.CoreSelect.mount(modalScope);
  }
  // La gráfica se re-renderiza en CADA carga/swap (los datos cambian);
  // los listeners globales solo se registran una vez (guard).
  function gbRadarRenderChart() {
    var el = document.getElementById('gb-radar-chart-data');
    var node = document.getElementById('gb-radar-chart');
    if (!el || !node || !window.CRMECharts || typeof window.CRMECharts.render !== 'function') return;
    var data;
    try { data = JSON.parse(el.textContent); } catch (e) { return; }
    window.__gbRadarCharts = window.__gbRadarCharts || {};
    window.CRMECharts.render(node, {
      chart: { type: 'line', height: 260, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'Inter, ui-sans-serif, sans-serif' },
      series: data.series,
      xaxis: { categories: data.labels, labels: { style: { fontSize: '10px' } } },
      yaxis: { labels: { style: { fontSize: '10px' } }, title: { text: 'Reseñas acumuladas', style: { fontSize: '10px', color: '#94a3b8' } } },
      colors: ['#6366f1', '#f59e0b', '#94a3b8'],
      stroke: { curve: 'smooth', width: [3, 2, 2], dashArray: [0, 4, 4] },
      markers: { size: 0, hover: { size: 4 } },
      dataLabels: { enabled: false },
      grid: { borderColor: '#f1f5f9' },
      legend: { fontSize: '11px', position: 'top', horizontalAlign: 'right' },
      tooltip: { shared: true, y: { formatter: function (v) { return v === null ? 'sin datos' : v + ' reseñas'; } } }
    }).then(function (instance) {
      if (instance) window.__gbRadarCharts.main = instance;
    });
  }
  gbRadarRenderChart();

  if (window.__gbRadarInit) return;
  window.__gbRadarInit = true;

  var ACTION = function (a) { return 'router.php?view=gb_radar&action=' + a; };

  window.gbRadarConfigOpen = function () {
    if (!window.CorePines || typeof window.CorePines.openModal !== 'function') return;
    window.CorePines.openModal('gb-radar-config-modal', { initialFocus: '[name="frecuencia"]' });
  };

  window.gbRadarResultClose = function () {
    if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
      window.CorePines.closeModal('gb-radar-result-modal');
    }
    window.gbRadarReload();
  };

  window.gbRadarReload = function () {
    var lid = document.querySelector('#gb-radar-config-form [name=listing_id]');
    var url = 'router.php?view=gb_radar' + (lid ? '&listing_id=' + lid.value : '');
    if (window.htmx) htmx.ajax('GET', url, { target: '#main-content', swap: 'innerHTML' });
    else window.location.href = url;
  };

  window.gbRadarAnalyze = function (listingId) {
    var btn = document.getElementById('gb-radar-analyze-btn');
    if (btn) { btn.disabled = true; btn.classList.add('opacity-60'); var sp = btn.querySelector('span'); if (sp) sp.textContent = 'Analizando…'; }
    gbPost(ACTION('radar_analyze'), { listing_id: listingId }, function (j) {
      if (btn) { btn.disabled = false; btn.classList.remove('opacity-60'); var sp = btn.querySelector('span'); if (sp) sp.textContent = 'Analizar ahora'; }
      if (!j || j.ok === false) return;
      var contadores = (j.snapshots || 0) + ' snapshots · ' + (j.keywords_nuevas || 0) + ' keywords nuevas · '
                     + (j.alertas || 0) + ' alertas · ' + (j.recomendaciones || 0) + ' recomendaciones'
                     + (j.competidor_nuevo ? ' · competidor nuevo: ' + j.competidor_nuevo : '');
      var resumen = document.getElementById('gb-radar-result-summary');
      var counts = document.getElementById('gb-radar-result-counts');
      if (resumen) resumen.textContent = j.resumen || '';
      if (counts) counts.textContent = contadores;
      window.dispatchEvent(new CustomEvent('gb-radar-resumen', { detail: { resumen: j.resumen || '', contadores: contadores } }));
    });
  };

  window.gbRecTarea = function (id) {
    gbPost(ACTION('radar_rec_tarea'), { id: id }, function (j) {
      if (j && j.ok !== false) gbRadarReload();
    });
  };

  window.gbRecPost = function (id) {
    gbPost(ACTION('radar_rec_post'), { id: id }, function (j) {
      if (j && j.ok !== false) gbRadarReload();
    });
  };

  window.gbRecDescartar = function (id, titulo) {
    gbConfirm('Se descartará la recomendación <strong>' + titulo + '</strong>. Dejará de aparecer en «Oportunidades ahora mismo».', function () {
      gbPost(ACTION('radar_rec_descartar'), { id: id }, function (j) {
        if (j && j.ok !== false) gbRadarReload();
      });
    }, { title: '¿Descartar recomendación?', okLabel: 'Sí, descartar' });
  };

  window.gbAlertaLeida = function (id) {
    gbPost(ACTION('alerta_leida'), { id: id }, function (j) {
      if (j && j.ok !== false) gbRadarReload();
    });
  };

  window.gbAlertasLeidas = function (listingId) {
    gbPost(ACTION('alertas_leidas'), { listing_id: listingId }, function (j) {
      if (j && j.ok !== false) gbRadarReload();
    });
  };

  // Guardado del modal de configuración (delegado en document, HTMX-safe).
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || f.id !== 'gb-radar-config-form') return;
    e.preventDefault();
    f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
    gbPost(ACTION('radar_config_save'), new FormData(f), function (j) {
      if (j && j.errors) {
        Object.keys(j.errors).forEach(function (k) {
          var el = f.querySelector('[data-err-for="' + k + '"]');
          if (el) el.textContent = j.errors[k];
        });
        return;
      }
      if (j && j.ok !== false) gbRadarReload();
    });
  });
})();
</script>
