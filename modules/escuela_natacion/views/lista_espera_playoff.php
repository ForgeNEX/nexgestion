<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/lista_espera_playoff.php
// LISTA DE ESPERA (prototipo Loom «Escuela del Agua OS»): 3 KPI, «Estudiantes en Cola» ordenados por
// tiempo de espera (inscripciones pendientes o excedentes del periodo sin franja vigente en el horario
// curso) y «Buscar Cupo» → franjas compatibles del horario curso con «Asignar».

declare(strict_types=1);

/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/lista_espera_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$canSensitive = swim_can_sensitive($gestor_modulos ?? null, isset($current_group_id) ? (int) $current_group_id : null);
$canEdit = swim_can('natacion_lista_espera.editar', $gestor_modulos ?? null, isset($current_group_id) ? (int) $current_group_id : null);

$dayNames = swim_days();
$period = null;
$periods = [];
$categories = [];
$queue = [];
$loadError = null;
try {
    $periods = array_values(array_filter(swim_periods($pdo), static fn($p) => (string) $p['status'] !== 'cerrado'));
    $period = swim_selected_period($pdo);
    if ($period) {
        $categories = swim_categories($pdo, (int) $period['id']);
        $queue = swim_le_queue($pdo, $period, $canSensitive);
    }
} catch (Throwable $e) {
    error_log('escuela_natacion lista_espera_playoff: ' . $e->getMessage());
    $loadError = 'No se pudo cargar la lista de espera.';
}
$pid = $period ? (int) $period['id'] : 0;
$total = count($queue);
$avg = $total > 0 ? (int) round(array_sum(array_column($queue, 'wait')) / $total) : 0;
$urgent = count(array_filter($queue, static fn($q) => $q['wait'] >= 14));
$selfUrl = swim_view_url('natacion_lista_espera', ['period_id' => $pid ?: null]);
$cribadoUrl = swim_view_url('natacion_cribado', ['period_id' => $pid ?: null]);

$catStyle = static function (array $categories, string $code): string {
    $c = $categories[$code] ?? null;
    $dot = $c ? $c['color_dot'] : '#64748b';
    $txt = $c ? $c['color_text'] : '#475569';
    return '--c:' . $dot . ';--ct:' . $txt;
};
$shortPeriod = static function (array $p): string {
    $name = (string) $p['name'];
    $cut = mb_strpos($name, ' · ');
    return $cut !== false ? mb_substr($name, 0, $cut) : $name;
};

$payload = [
    'periodId' => $pid,
    'canEdit' => $canEdit,
    'validFrom' => $period ? swim_le_default_from($period) : swim_today(),
    'min' => $period ? max(swim_today(), (string) $period['starts_on']) : swim_today(),
    'max' => $period ? (string) $period['ends_on'] : swim_today(),
    'cribadoUrl' => $cribadoUrl,
    'students' => array_map(static fn($q) => ['id' => $q['id'], 'name' => $q['name'], 'time' => $q['time'], 'days' => $q['days'], 'pending' => $q['pending']], $queue),
];
?>
<div class="swim-root swim-le" data-module-root="escuela_natacion" data-swim-view="lista_espera" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>

  <header class="swim-le-head">
    <div>
      <h1 class="swim-le-h1">Lista de Espera</h1>
      <p class="swim-le-lead">Cola inteligente de estudiantes esperando cupo</p>
    </div>
    <?php if (count($periods) > 1): ?>
    <nav class="swim-seg swim-le-periods" aria-label="Periodo">
      <?php foreach ($periods as $p): ?>
        <a class="swim-seg__b<?php echo (int) $p['id'] === $pid ? ' is-active' : ''; ?>" <?php echo swim_nav_attrs(swim_view_url('natacion_lista_espera', ['period_id' => (int) $p['id']])); ?> title="<?php echo s($p['name']); ?>"><?php echo s($shortPeriod($p)); ?></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
  </header>

<?php if ($loadError !== null): ?>
  <div class="swim-empty"><?php echo s($loadError); ?></div>
<?php elseif (!$period): ?>
  <div class="swim-empty">
    <p>No hay ningún curso ni intensivo creado. Créalo en <a class="swim-le-link" <?php echo swim_nav_attrs(swim_view_url('natacion_parametros')); ?>>Temporadas y parámetros</a>.</p>
  </div>
<?php else: ?>
  <section class="swim-le-kpis" aria-label="Resumen">
    <div class="swim-le-kpi swim-le-kpi--blue">
      <p class="swim-le-kpi__l">Total en Espera</p>
      <p class="swim-le-kpi__v"><?php echo $total; ?></p>
    </div>
    <div class="swim-le-kpi swim-le-kpi--amber">
      <p class="swim-le-kpi__l">Espera Promedio</p>
      <p class="swim-le-kpi__v"><?php echo $avg; ?> <?php echo $avg === 1 ? 'día' : 'días'; ?></p>
    </div>
    <div class="swim-le-kpi swim-le-kpi--red">
      <p class="swim-le-kpi__l">Urgentes (14+ días)</p>
      <p class="swim-le-kpi__v"><?php echo $urgent; ?></p>
    </div>
  </section>

  <section class="swim-le-card">
    <div class="swim-le-card__head">
      <h2 class="swim-le-h2">Estudiantes en Cola</h2>
      <p class="swim-le-sub">Ordenados por tiempo de espera · <?php echo s($period['name']); ?></p>
    </div>
    <?php if ($queue === []): ?>
      <div class="swim-le-empty">
        <p class="swim-le-empty__t">No hay alumnos esperando cupo</p>
        <p>Todos los inscritos de <?php echo s($period['name']); ?> tienen franja en el horario curso. Los alumnos que el <a class="swim-le-link" <?php echo swim_nav_attrs($cribadoUrl); ?>>Cribado</a> no pueda encuadrar aparecerán aquí.</p>
      </div>
    <?php else: ?>
    <ul class="swim-le-list">
      <?php foreach ($queue as $q): ?>
      <li class="swim-le-item" data-le-student="<?php echo (int) $q['id']; ?>">
        <div class="swim-le-item__main">
          <div class="swim-le-item__top">
            <h3 class="swim-le-name"><?php echo s($q['name']); ?></h3>
            <span class="swim-le-cat" style="<?php echo s($catStyle($categories, $q['category'])); ?>"><?php echo s(swim_category_label($categories, $q['category'])); ?></span>
            <span class="swim-le-wait swim-le-wait--<?php echo s($q['tone']); ?>" title="En espera desde el <?php echo s(swim_le_fmt_date($q['since'])); ?>"><?php echo swim_icon('clock', 'swim-le-ico-xs'); ?><?php echo (int) $q['wait']; ?> <?php echo $q['wait'] === 1 ? 'día' : 'días'; ?></span>
            <?php if ($q['has_special_need']): ?>
              <span class="swim-le-ne" title="<?php echo s($canSensitive ? $q['special_need'] : 'Necesidad especial'); ?>">⚠ NE</span>
            <?php endif; ?>
          </div>
          <?php if ($q['status'] === 'excedente'): ?>
            <p class="swim-le-reason"><?php echo swim_icon('alert', 'swim-le-ico-xs'); ?>Excedente del cribado<?php echo $q['reason'] !== '' ? ': ' . s($q['reason']) : ''; ?></p>
          <?php endif; ?>
          <div class="swim-le-meta">
            <?php if ($canSensitive): ?>
              <span class="swim-le-meta__i"><?php echo swim_icon('phone', 'swim-le-ico'); ?><?php echo $q['phone'] !== '' ? s($q['phone']) : '<span class="swim-le-dim">Sin teléfono</span>'; ?></span>
            <?php else: ?>
              <span class="swim-le-meta__i"><?php echo swim_icon('user', 'swim-le-ico'); ?><span class="swim-le-mono"><?php echo s($q['code']); ?></span></span>
            <?php endif; ?>
            <span class="swim-le-meta__i"><?php echo swim_icon('calendar', 'swim-le-ico'); ?><?php echo s($q['age']); ?></span>
          </div>
          <p class="swim-le-av">Disponibilidad:</p>
          <div class="swim-le-chips">
            <?php if ($q['days'] === []): ?>
              <span class="swim-le-chip"><?php echo $q['time'] !== '' ? 'Cualquier día ' . s($q['time']) : 'Cualquier día'; ?></span>
            <?php endif; ?>
            <?php foreach ($q['days'] as $d): $done = isset($q['covered'][$d]); ?>
              <span class="swim-le-chip<?php echo $done ? ' swim-le-chip--done' : ''; ?>" title="<?php echo $done ? 'Ya asignado a las ' . s($q['covered'][$d]) : 'Pendiente de cupo'; ?>"><?php echo $done ? '✓ ' : ''; ?><?php echo s($dayNames[$d] ?? $d); ?><?php echo $q['time'] !== '' ? ' ' . s($done ? $q['covered'][$d] : $q['time']) : ''; ?></span>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="swim-le-item__act">
          <button type="button" class="swim-le-btn" data-le-find="<?php echo (int) $q['id']; ?>"><?php echo swim_icon('search', 'swim-le-ico'); ?>Buscar Cupo</button>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>

  <aside class="swim-le-info">
    <?php echo swim_icon('clock', 'swim-le-info__ico'); ?>
    <div>
      <p class="swim-le-info__t">Cola Inteligente</p>
      <p class="swim-le-info__p">El sistema prioriza automáticamente a estudiantes con mayor tiempo de espera. Los casos urgentes (14+ días) requieren atención inmediata.</p>
    </div>
  </aside>

  <div class="swim-modal hidden" data-swim-modal="le-spots" role="dialog" aria-modal="true" aria-labelledby="swim-le-spots-t">
    <div class="swim-modal__box swim-modal__box--lg">
      <div class="swim-modal__head">
        <div>
          <h3 class="swim-modal__title" id="swim-le-spots-t">Buscar Cupo</h3>
          <p class="swim-subtitle" data-le-sub></p>
        </div>
        <button type="button" class="swim-x" data-le-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
      </div>
      <div class="swim-modal__body">
        <div class="swim-le-mfrom">
          <label class="<?php echo s(swim_label_classes('sm')); ?>" for="swim-le-from">Alta desde</label>
          <input id="swim-le-from" type="date" class="<?php echo s(swim_field_classes('text', 'sm', 'inline')); ?>" data-le-from value="<?php echo s($payload['validFrom']); ?>" min="<?php echo s($payload['min']); ?>" max="<?php echo s($payload['max']); ?>">
          <span class="swim-muted swim-xs">Cupo libre calculado desde esta fecha.</span>
        </div>
        <div data-le-notice></div>
        <div data-le-results><p class="swim-muted swim-small">Buscando…</p></div>
      </div>
      <div class="swim-modal__foot">
        <button type="button" class="swim-btn swim-btn--ghost" data-le-close>Cerrar</button>
        <?php if ($canEdit): ?>
          <button type="button" class="swim-btn swim-le-btn swim-le-btn--sm hidden" data-le-multi>Asignar selección</button>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<style>
[data-swim-view="lista_espera"].swim-root{background:linear-gradient(135deg,var(--sw-a-50) 0%,var(--sw-a-50) 55%,var(--sw-g-50) 100%);padding:24px 32px 32px;color:var(--sw-n-800)}
[data-swim-view="lista_espera"] .swim-le-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:28px}
[data-swim-view="lista_espera"] .swim-le-h1{font-size:30px;line-height:1.2;font-weight:700;color:var(--sw-n-900);margin:0}
[data-swim-view="lista_espera"] .swim-le-lead{font-size:16px;color:var(--sw-n-600);margin:4px 0 0}
[data-swim-view="lista_espera"] .swim-le-periods{background:var(--sw-card);box-shadow:0 1px 2px rgba(0,0,0,.06);flex-wrap:wrap}
[data-swim-view="lista_espera"] .swim-le-periods .swim-seg__b.is-active{background:var(--sw-a-700);color:var(--sw-on)}
[data-swim-view="lista_espera"] .swim-le-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px;margin-bottom:32px}
[data-swim-view="lista_espera"] .swim-le-kpi{background:var(--sw-card);border-radius:12px;box-shadow:0 4px 6px -1px rgba(0,0,0,.08),0 2px 4px -2px rgba(0,0,0,.06);padding:24px;border-left:4px solid}
[data-swim-view="lista_espera"] .swim-le-kpi--blue{border-left-color:var(--sw-a-700)}
[data-swim-view="lista_espera"] .swim-le-kpi--amber{border-left-color:var(--sw-y-300)}
[data-swim-view="lista_espera"] .swim-le-kpi--red{border-left-color:var(--sw-r-500)}
[data-swim-view="lista_espera"] .swim-le-kpi__l{font-size:14px;color:var(--sw-n-600);margin:0 0 4px}
[data-swim-view="lista_espera"] .swim-le-kpi__v{font-size:30px;line-height:1.2;font-weight:700;color:var(--sw-n-900);margin:0;font-variant-numeric:tabular-nums}
[data-swim-view="lista_espera"] .swim-le-card{background:var(--sw-card);border-radius:12px;box-shadow:0 4px 6px -1px rgba(0,0,0,.08),0 2px 4px -2px rgba(0,0,0,.06);overflow:hidden}
[data-swim-view="lista_espera"] .swim-le-card__head{padding:24px;border-bottom:1px solid var(--sw-n-200)}
[data-swim-view="lista_espera"] .swim-le-h2{font-size:20px;font-weight:700;color:var(--sw-n-900);margin:0}
[data-swim-view="lista_espera"] .swim-le-sub{font-size:14px;color:var(--sw-n-600);margin:4px 0 0}
[data-swim-view="lista_espera"] .swim-le-list{list-style:none;margin:0;padding:0}
[data-swim-view="lista_espera"] .swim-le-item{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;padding:24px;border-bottom:1px solid var(--sw-n-200);transition:background .15s}
[data-swim-view="lista_espera"] .swim-le-item:last-child{border-bottom:0}
[data-swim-view="lista_espera"] .swim-le-item:hover{background:var(--sw-n-50)}
[data-swim-view="lista_espera"] .swim-le-item__main{flex:1 1 auto;min-width:0}
[data-swim-view="lista_espera"] .swim-le-item__top{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
[data-swim-view="lista_espera"] .swim-le-name{font-size:18px;font-weight:600;color:var(--sw-n-900);margin:0}
[data-swim-view="lista_espera"] .swim-le-cat{display:inline-flex;align-items:center;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:500;color:var(--ct,var(--sw-a-700));background:color-mix(in srgb,var(--c,var(--sw-a-500)) 14%,var(--sw-card))}
[data-swim-view="lista_espera"] .swim-le-wait{display:inline-flex;align-items:center;gap:4px;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:500;border:1px solid}
[data-swim-view="lista_espera"] .swim-le-wait--green{background:var(--sw-g-50);color:var(--sw-g-700);border-color:var(--sw-g-100)}
[data-swim-view="lista_espera"] .swim-le-wait--amber{background:var(--sw-y-50);color:var(--sw-y-600);border-color:var(--sw-y-100)}
[data-swim-view="lista_espera"] .swim-le-wait--red{background:var(--sw-r-50);color:var(--sw-r-700);border-color:var(--sw-r-200)}
[data-swim-view="lista_espera"] .swim-le-ne{display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:var(--sw-y-50);color:var(--sw-y-600);border:1px solid var(--sw-y-200);cursor:help}
[data-swim-view="lista_espera"] .swim-le-reason{display:flex;align-items:center;gap:6px;margin:0 0 8px;font-size:12px;font-weight:600;color:var(--sw-y-600)}
[data-swim-view="lista_espera"] .swim-le-meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;font-size:14px;color:var(--sw-n-600);margin-bottom:16px}
[data-swim-view="lista_espera"] .swim-le-meta__i{display:flex;align-items:center;gap:8px;min-width:0}
[data-swim-view="lista_espera"] .swim-le-ico{width:16px;height:16px;flex:none;color:var(--sw-n-400)}
[data-swim-view="lista_espera"] .swim-le-ico-xs{width:12px;height:12px;flex:none}
[data-swim-view="lista_espera"] .swim-le-dim{color:var(--sw-n-400)}
[data-swim-view="lista_espera"] .swim-le-mono{font-family:"Geist Mono",ui-monospace,SFMono-Regular,Menlo,monospace;font-size:13px}
[data-swim-view="lista_espera"] .swim-le-av{font-size:14px;font-weight:500;color:var(--sw-n-700);margin:0 0 8px}
[data-swim-view="lista_espera"] .swim-le-chips{display:flex;flex-wrap:wrap;gap:8px}
[data-swim-view="lista_espera"] .swim-le-chip{display:inline-flex;align-items:center;padding:4px 12px;border-radius:8px;font-size:12px;font-weight:500;background:var(--sw-a-50);color:var(--sw-a-700);border:1px solid var(--sw-a-200)}
[data-swim-view="lista_espera"] .swim-le-chip--done{background:var(--sw-g-50);color:var(--sw-g-700);border-color:var(--sw-g-200)}
[data-swim-view="lista_espera"] .swim-le-item__act{flex:none}
[data-swim-view="lista_espera"] .swim-le-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:8px 16px;border-radius:8px;border:0;background:var(--sw-a-700);color:var(--sw-on);font-size:15px;font-weight:600;cursor:pointer;transition:background .15s;line-height:1.5}
[data-swim-view="lista_espera"] .swim-le-btn:hover{background:var(--sw-a-800)}
[data-swim-view="lista_espera"] .swim-le-btn .swim-le-ico{color:var(--sw-on);width:16px;height:16px}
[data-swim-view="lista_espera"] .swim-le-btn[disabled]{opacity:.55;cursor:not-allowed}
[data-swim-view="lista_espera"] .swim-le-btn--sm{padding:6px 12px;font-size:13px;height:auto}
[data-swim-view="lista_espera"] .swim-le-info{display:flex;align-items:flex-start;gap:12px;margin-top:24px;padding:16px;border-radius:12px;background:var(--sw-a-50);border:1px solid var(--sw-a-200)}
[data-swim-view="lista_espera"] .swim-le-info__ico{width:20px;height:20px;flex:none;color:var(--sw-a-600);margin-top:2px}
[data-swim-view="lista_espera"] .swim-le-info__t{margin:0 0 4px;font-size:16px;font-weight:600;color:var(--sw-a-900)}
[data-swim-view="lista_espera"] .swim-le-info__p{margin:0;font-size:14px;color:var(--sw-a-700)}
[data-swim-view="lista_espera"] .swim-le-empty{padding:40px 24px;text-align:center;font-size:14px;color:var(--sw-n-500)}
[data-swim-view="lista_espera"] .swim-le-empty__t{font-size:16px;font-weight:600;color:var(--sw-n-700);margin:0 0 6px}
[data-swim-view="lista_espera"] .swim-le-link{color:var(--sw-a-700);font-weight:600;text-decoration:underline}
/* Modal de cupos */
[data-swim-view="lista_espera"] .swim-le-mfrom{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px}
[data-swim-view="lista_espera"] .swim-le-mfrom label{margin:0}
[data-swim-view="lista_espera"] .swim-le-note{display:flex;gap:8px;align-items:flex-start;padding:10px 12px;border-radius:10px;font-size:13px;margin-bottom:12px}
[data-swim-view="lista_espera"] .swim-le-note--info{background:var(--sw-a-50);color:var(--sw-a-700);border:1px solid var(--sw-a-200)}
[data-swim-view="lista_espera"] .swim-le-note--ok{background:var(--sw-g-50);color:var(--sw-g-700);border:1px solid var(--sw-g-200)}
[data-swim-view="lista_espera"] .swim-le-note--warn{background:var(--sw-y-50);color:var(--sw-y-700);border:1px solid var(--sw-y-100)}
[data-swim-view="lista_espera"] .swim-le-day{margin-bottom:16px}
[data-swim-view="lista_espera"] .swim-le-day__h{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:0 0 8px;font-size:12px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--sw-n-500)}
[data-swim-view="lista_espera"] .swim-le-opt{display:flex;align-items:center;gap:12px;padding:10px 12px;border:1px solid var(--sw-n-200);border-radius:12px;margin-bottom:8px;background:var(--sw-card);cursor:pointer}
[data-swim-view="lista_espera"] .swim-le-opt:hover{border-color:var(--sw-a-200);background:var(--sw-a-50)}
[data-swim-view="lista_espera"] .swim-le-opt.is-picked{border-color:var(--sw-a-700);box-shadow:0 0 0 1px var(--sw-a-700);background:var(--sw-a-50)}
[data-swim-view="lista_espera"] .swim-le-opt__pick{width:16px;height:16px;flex:none;accent-color:var(--sw-a-700)}
[data-swim-view="lista_espera"] .swim-le-opt__main{flex:1 1 auto;min-width:0}
[data-swim-view="lista_espera"] .swim-le-opt__t{font-size:14px;font-weight:700;color:var(--sw-n-900);margin:0}
[data-swim-view="lista_espera"] .swim-le-opt__s{font-size:12px;color:var(--sw-n-500);margin:2px 0 0;display:flex;gap:6px;flex-wrap:wrap;align-items:center}
[data-swim-view="lista_espera"] .swim-le-free{display:inline-flex;white-space:nowrap;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:var(--sw-g-50);color:var(--sw-g-700)}
[data-swim-view="lista_espera"] .swim-le-free--empty{background:var(--sw-n-100);color:var(--sw-n-600)}
[data-swim-view="lista_espera"] .swim-le-abs{display:inline-flex;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:var(--sw-y-50);color:var(--sw-y-600)}
[data-swim-view="lista_espera"] .swim-le-none{padding:14px;border:2px dashed var(--sw-n-200);border-radius:12px;font-size:13px;color:var(--sw-n-500)}
@media (max-width:900px){
  [data-swim-view="lista_espera"] .swim-le-kpis{gap:12px}
  [data-swim-view="lista_espera"] .swim-le-kpi{padding:16px}
  [data-swim-view="lista_espera"] .swim-le-kpi__v{font-size:24px}
}
@media (max-width:720px){
  [data-swim-view="lista_espera"].swim-root{padding:16px 12px 24px}
  [data-swim-view="lista_espera"] .swim-le-h1{font-size:24px}
  [data-swim-view="lista_espera"] .swim-le-lead{font-size:14px}
  [data-swim-view="lista_espera"] .swim-le-head{margin-bottom:18px}
  [data-swim-view="lista_espera"] .swim-le-kpis{grid-template-columns:1fr;gap:10px;margin-bottom:20px}
  [data-swim-view="lista_espera"] .swim-le-kpi{padding:14px 16px;display:flex;align-items:center;justify-content:space-between}
  [data-swim-view="lista_espera"] .swim-le-kpi__l{margin:0}
  [data-swim-view="lista_espera"] .swim-le-card__head{padding:18px 16px}
  [data-swim-view="lista_espera"] .swim-le-item{flex-direction:column;padding:18px 16px;gap:12px}
  [data-swim-view="lista_espera"] .swim-le-item__act,[data-swim-view="lista_espera"] .swim-le-item__act .swim-le-btn{width:100%}
  [data-swim-view="lista_espera"] .swim-le-meta{gap:10px}
  [data-swim-view="lista_espera"] .swim-le-opt{flex-wrap:wrap;gap:8px 10px;padding:10px}
  [data-swim-view="lista_espera"] .swim-le-opt__main{flex:1 1 calc(100% - 100px)}
  [data-swim-view="lista_espera"] .swim-le-opt .swim-le-btn{flex:1 1 100%}
  [data-swim-view="lista_espera"] .swim-le-day__h{letter-spacing:.06em}
  [data-swim-view="lista_espera"] .swim-le-mfrom .swim-xs{flex-basis:100%}
}
</style>
<script data-fragment-script="swim-lista-espera">
(function () {
  var root = document.querySelector('[data-swim-view="lista_espera"]'); if (!root || !window.SwimUI) return;
  var DATA = <?php echo swim_js($payload); ?>;
  var UI = window.SwimUI, esc = UI.esc;
  var modal = root.querySelector('[data-swim-modal="le-spots"]');
  if (!modal) return;
  var results = modal.querySelector('[data-le-results]');
  var notice = modal.querySelector('[data-le-notice]');
  var sub = modal.querySelector('[data-le-sub]');
  var fromInput = modal.querySelector('[data-le-from]');
  var multiBtn = modal.querySelector('[data-le-multi]');
  var state = { student: null, changed: false, last: null, busy: false };
  var students = {};
  (DATA.students || []).forEach(function (s) { students[s.id] = s; });

  function plural(n, a, b) { return n + ' ' + (n === 1 ? a : b); }
  function fmt(d) { var p = String(d || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : d; }

  function note(kind, html) { notice.innerHTML = html ? '<div class="swim-le-note swim-le-note--' + kind + '">' + html + '</div>' : ''; }

  function render(r) {
    state.last = r;
    var st = r.student || {};
    sub.textContent = (st.category_label || '') + (st.time ? ' · pide las ' + st.time : '');
    if (!r.days || !r.days.length) {
      results.innerHTML = '<div class="swim-le-note swim-le-note--ok">' + esc(r.message) + '</div>';
      updateMulti(); return;
    }
    if (!r.total) {
      results.innerHTML = '<div class="swim-le-none"><p style="margin:0 0 10px"><strong>No hay cupo compatible</strong> en el horario curso para ' + esc(r.days.map(function (d) { return d.name; }).join(', ')) + ' (categoría, especialidad del profesor o plazas).</p>'
        + '<p style="margin:0 0 12px">Revisa el Cribado para abrir hueco, activar una franja o añadir un profesor.</p>'
        + '<button type="button" class="swim-btn swim-btn--ghost swim-btn--sm" data-le-cribado>Ir al Cribado</button></div>';
      updateMulti(); return;
    }
    var html = '';
    r.days.forEach(function (d) {
      html += '<div class="swim-le-day"><p class="swim-le-day__h"><span>' + esc(d.name) + (st.time ? ' · pedido ' + esc(st.time) : '') + '</span><span>' + plural(d.spots.length, 'opción', 'opciones') + '</span></p>';
      if (!d.spots.length) {
        html += '<div class="swim-le-none">Sin cupo compatible el ' + esc(d.name.toLowerCase()) + '. <button type="button" class="swim-btn swim-btn--link" data-le-cribado>Revisar en el Cribado</button></div>';
      }
      d.spots.forEach(function (o) {
        var free = o.empty ? '<span class="swim-le-free swim-le-free--empty">Franja vacía · ' + plural(o.free, 'plaza', 'plazas') + '</span>' : '<span class="swim-le-free">' + plural(o.free, 'plaza libre', 'plazas libres') + ' de ' + o.capacity + '</span>';
        html += '<label class="swim-le-opt" data-le-opt="' + o.slot_id + '">'
          + (DATA.canEdit ? '<input type="radio" class="swim-le-opt__pick" name="le-pick-' + esc(d.day) + '" value="' + o.slot_id + '" data-le-day="' + esc(d.day) + '">' : '')
          + '<span class="swim-avatar swim-avatar--sm" style="--av:' + esc(o.color) + '">' + esc(o.initials) + '</span>'
          + '<span class="swim-le-opt__main"><p class="swim-le-opt__t">' + esc(o.day_name) + ' ' + esc(o.start) + '–' + esc(o.end) + ' · ' + esc(o.teacher) + '</p>'
          + '<p class="swim-le-opt__s">' + free + (o.diff ? '<span>' + o.diff + ' min de la hora pedida</span>' : (st.time ? '<span>A la hora pedida</span>' : ''))
          + (o.teacher_absent ? '<span class="swim-le-abs">Profesor ausente el ' + esc(fmt(o.first_date)) + '</span>' : '') + '</p></span>'
          + (DATA.canEdit ? '<button type="button" class="swim-le-btn swim-le-btn--sm" data-le-assign="' + o.slot_id + '">Asignar</button>' : '')
          + '</label>';
      });
      html += '</div>';
    });
    results.innerHTML = html;
    updateMulti();
  }

  function picks() { return Array.prototype.slice.call(results.querySelectorAll('.swim-le-opt__pick:checked')); }
  function updateMulti() {
    results.querySelectorAll('[data-le-opt]').forEach(function (el) { var i = el.querySelector('.swim-le-opt__pick'); el.classList.toggle('is-picked', !!(i && i.checked)); });
    if (!multiBtn) return;
    var n = picks().length;
    multiBtn.classList.toggle('hidden', n < 2);
    multiBtn.textContent = 'Asignar ' + plural(n, 'día', 'días') + ' seleccionados';
  }

  function find(studentId) {
    state.student = studentId;
    results.innerHTML = '<p class="swim-muted swim-small">Buscando cupo…</p>';
    return UI.post('natacion_lista_espera', 'waitlist_find_spots', { period_id: DATA.periodId, student_id: studentId, valid_from: fromInput.value }).then(function (r) {
      if (!r || !r.ok) { results.innerHTML = '<div class="swim-le-note swim-le-note--warn">' + esc((r && (r.error || r.message)) || 'No se pudo buscar cupo.') + '</div>'; return r; }
      render(r); return r;
    });
  }

  function place(slotId) {
    return UI.post('natacion_lista_espera', 'waitlist_place', { period_id: DATA.periodId, student_id: state.student, slot_id: slotId, valid_from: fromInput.value });
  }

  function afterPlace(msgs, errors, pending) {
    if (msgs.length) state.changed = true;
    var html = '';
    if (msgs.length) html += msgs.map(function (m) { return esc(m); }).join('<br>');
    if (errors.length) html += (html ? '<br>' : '') + '<strong>' + errors.map(function (m) { return esc(m); }).join('<br>') + '</strong>';
    note(errors.length && !msgs.length ? 'warn' : (pending && pending.length ? 'info' : 'ok'), html);
    if (msgs.length) UI.toast(msgs[msgs.length - 1], 'success');
    if (errors.length) UI.toast(errors[0], 'error');
    return find(state.student);
  }

  function runSequence(slotIds) {
    if (state.busy) return;
    state.busy = true;
    var msgs = [], errors = [], pending = null, i = 0;
    results.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
    if (multiBtn) multiBtn.disabled = true;
    function next() {
      if (i >= slotIds.length) {
        state.busy = false; if (multiBtn) multiBtn.disabled = false;
        return afterPlace(msgs, errors, pending);
      }
      return place(slotIds[i++]).then(function (r) {
        if (r && r.ok) { msgs.push(r.message); pending = r.pending; } else { errors.push((r && (r.error || r.message)) || 'No se pudo asignar.'); }
        return next();
      });
    }
    next();
  }

  root.addEventListener('click', function (e) {
    var f = e.target.closest('[data-le-find]');
    if (f) {
      e.preventDefault();
      var id = parseInt(f.getAttribute('data-le-find'), 10);
      var s = students[id] || { name: '' };
      state.changed = false; note('', '');
      modal.querySelector('.swim-modal__title').textContent = 'Buscar Cupo · ' + s.name;
      sub.textContent = '';
      UI.openModal('le-spots');
      find(id);
      return;
    }
    var a = e.target.closest('[data-le-assign]');
    if (a) { e.preventDefault(); runSequence([parseInt(a.getAttribute('data-le-assign'), 10)]); return; }
    if (e.target.closest('[data-le-multi]')) {
      e.preventDefault();
      runSequence(picks().map(function (i) { return parseInt(i.value, 10); }));
      return;
    }
    if (e.target.closest('[data-le-cribado]')) { e.preventDefault(); UI.closeModal(modal); UI.go(DATA.cribadoUrl); return; }
    if (e.target.closest('[data-le-close]')) { e.preventDefault(); close(); return; }
    if (e.target === modal) { close(); }
  });
  root.addEventListener('change', function (e) {
    if (e.target.matches('.swim-le-opt__pick')) { updateMulti(); return; }
    if (e.target === fromInput && state.student) { note('', ''); find(state.student); }
  });
  function close() {
    UI.closeModal(modal);
    if (state.changed) { state.changed = false; UI.reload(); }
  }
  // Escape o clic en el fondo (los cierra el kit): recargar si hubo asignaciones.
  var obs = new MutationObserver(function () { if (modal.classList.contains('hidden') && state.changed) { state.changed = false; UI.reload(); } });
  obs.observe(modal, { attributes: true, attributeFilter: ['class'] });
})();
</script>
</div>
