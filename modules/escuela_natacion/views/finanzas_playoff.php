<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/finanzas_playoff.php
// «Finanzas» (natacion_finanzas). Reproduce la pantalla Finanzas del prototipo bolt «Escuela del
// Agua OS» (Loom): título, 4 tarjetas de color (cobrado, pendientes, atrasados y tasa de cobro) e
// «Historial de Pagos». Añade selector de mes, filtros, buscador, generación de mensualidades
// (payments_generate), cobro/validación/anulación (payment_update), cuota del alumno
// (student_fee_update) y exportación CSV de remesas en el navegador.

declare(strict_types=1);

/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
require_once dirname(__DIR__) . '/includes/finanzas_helpers.php';
if (!swim_schema_ready($pdo) || !swim_fin_ready($pdo)) { echo swim_schema_notice(); return; }

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canEdit = swim_can('natacion_finanzas.editar', $gestor_modulos ?? null, $groupId);

$today = swim_today();
$thisMonth = substr($today, 0, 7);
$nextMonth = date('Y-m', strtotime($thisMonth . '-01 +1 month'));
$monthParam = trim((string) ($_GET['month'] ?? ''));
$month = $monthParam === 'todos' ? 'todos' : (swim_fin_valid_month($monthParam) ?? $thisMonth);
$fStatus = (string) ($_GET['estado'] ?? '');
if (!in_array($fStatus, ['', 'atrasado', 'pendiente', 'validacion', 'pagado', 'anulado'], true)) { $fStatus = ''; }
$fCat = preg_match('/^[a-z_]{1,40}$/', (string) ($_GET['cat'] ?? '')) ? (string) $_GET['cat'] : '';
$fQ = trim((string) ($_GET['q'] ?? ''));
$fQ = function_exists('mb_substr') ? mb_substr($fQ, 0, 80) : substr($fQ, 0, 80);

$categories = [];
$months = [];
$rows = [];
$kpi = ['pagado' => 0, 'pendiente' => 0, 'atrasado' => 0, 'validacion' => 0, 'n_pagado' => 0, 'n_pendiente' => 0, 'n_atrasado' => 0, 'n_validacion' => 0];
$activeWithFee = 0;
$loadError = false;

try {
    $categories = swim_categories($pdo, null);
    foreach ($pdo->query('SELECT DISTINCT period_month FROM mod_swim_payments ORDER BY period_month DESC')->fetchAll(PDO::FETCH_COLUMN) ?: [] as $m) {
        $months[(string) $m] = true;
    }
    $months[$thisMonth] = true;
    $months[$nextMonth] = true;
    if ($month !== 'todos') { $months[$month] = true; }
    krsort($months);
    $activeWithFee = (int) $pdo->query('SELECT COUNT(*) FROM mod_swim_students WHERE is_active = 1 AND monthly_fee_cents > 0')->fetchColumn();

    $sql = 'SELECT p.id, p.student_id, p.period_month, p.concept, p.due_date, p.amount_cents, p.status, p.paid_at, p.method, p.notes,
                   s.first_name, s.last_name, s.category, s.student_code, s.monthly_fee_cents
            FROM mod_swim_payments p LEFT JOIN mod_swim_students s ON s.id = p.student_id';
    if ($month === 'todos') {
        $st = $pdo->query($sql . ' ORDER BY p.period_month DESC, p.id LIMIT 5000');
    } else {
        $st = $pdo->prepare($sql . ' WHERE p.period_month = :m');
        $st->execute([':m' => $month]);
    }
    $order = ['atrasado' => 0, 'pendiente' => 1, 'validacion' => 2, 'pagado' => 3, 'anulado' => 4];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $status = (string) $r['status'];
        $eff = swim_fin_effective_status($status, (string) $r['due_date'], $today);
        $cents = (int) $r['amount_cents'];
        if (isset($kpi[$eff])) { $kpi[$eff] += $cents; $kpi['n_' . $eff]++; }
        $sid = (int) $r['student_id'];
        $name = trim((string) ($r['first_name'] ?? '') . ' ' . (string) ($r['last_name'] ?? ''));
        $rows[] = [
            'id' => (int) $r['id'], 'sid' => $sid, 'name' => $name !== '' ? $name : ('Alumno #' . $sid),
            'code' => (string) (($r['student_code'] ?? '') ?: ('STU-' . (1000 + $sid))), 'cat' => (string) ($r['category'] ?? ''),
            'concept' => (string) $r['concept'], 'month' => (string) $r['period_month'], 'due' => substr((string) $r['due_date'], 0, 10),
            'due_label' => swim_fin_date_label((string) $r['due_date']), 'amount' => $cents, 'amount_label' => swim_fin_eur($cents),
            'status' => $status, 'eff' => $eff, 'method' => (string) ($r['method'] ?? ''), 'paid_at' => (string) ($r['paid_at'] ?? ''),
            'notes' => (string) ($r['notes'] ?? ''), 'fee' => (int) ($r['monthly_fee_cents'] ?? 0), 'o' => $order[$eff] ?? 9,
        ];
    }
    usort($rows, static fn($a, $b) => [$a['o'], $a['due'], $a['name']] <=> [$b['o'], $b['due'], $b['name']]);
} catch (Throwable $e) {
    error_log('escuela_natacion finanzas: ' . $e->getMessage());
    $loadError = true;
}

$base = $kpi['pagado'] + $kpi['pendiente'] + $kpi['atrasado'];
$rate = $base > 0 ? (int) round($kpi['pagado'] * 100 / $base) : 0;
$monthLabel = $month === 'todos' ? 'todos los meses' : swim_fin_month_label($month);
$cobradoLabel = $month === $thisMonth ? 'Cobrado Este Mes' : ($month === 'todos' ? 'Cobrado Total' : 'Cobrado ' . swim_fin_month_label($month));
$genMonth = $month === 'todos' ? $thisMonth : $month;
$methods = swim_fin_methods();
$statusLabels = ['atrasado' => 'Atrasado', 'pendiente' => 'Pendiente', 'validacion' => 'Validación', 'pagado' => 'Pagado', 'anulado' => 'Anulado'];

$selfUrl = swim_view_url('natacion_finanzas', ['month' => $month === $thisMonth ? null : $month, 'estado' => $fStatus, 'cat' => $fCat, 'q' => $fQ]);
$payload = [
    'rows' => array_map(static fn($r) => array_diff_key($r, ['o' => 1]), $rows),
    'month' => $month, 'monthLabel' => $monthLabel, 'thisMonth' => $thisMonth, 'canEdit' => $canEdit,
    'methods' => $methods, 'statusLabels' => $statusLabels,
    'cats' => array_map(static fn($c) => $c['label'], $categories),
];
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="finanzas" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>

  <header class="swim-fn-head">
    <div class="swim-grow">
      <h1 class="swim-fn-h1">Finanzas</h1>
      <p class="swim-fn-sub">Control de pagos y cobros mensuales</p>
    </div>
    <div class="swim-fn-tools swim-noprint">
      <label class="swim-fn-month">
        <?php echo swim_icon('calendar', 'swim-ico'); ?>
        <span class="swim-fn-sr">Mes</span>
        <select class="<?php echo s(swim_field_classes('select', 'sm', 'auto')); ?>" data-fn-month aria-label="Mes">
          <?php foreach (array_keys($months) as $m): ?>
            <option value="<?php echo s($m); ?>" <?php echo $m === $month ? 'selected' : ''; ?>><?php echo s(swim_fin_month_label($m)); ?></option>
          <?php endforeach; ?>
          <option value="todos" <?php echo $month === 'todos' ? 'selected' : ''; ?>>Todos los meses</option>
        </select>
      </label>
      <?php if ($canEdit): ?>
        <button type="button" class="swim-btn swim-btn--emerald" data-swim-open="fn-gen"><?php echo swim_icon('plus'); ?> Generar mensualidades del mes</button>
      <?php endif; ?>
      <button type="button" class="swim-btn swim-btn--ghost" data-fn-export title="Descarga en CSV los cargos que se ven en la tabla (con los filtros aplicados)"><?php echo swim_icon('download'); ?> Exportar remesa CSV</button>
    </div>
  </header>

  <?php if ($loadError): ?>
    <div class="swim-flash swim-flash--err">No se pudieron cargar los pagos. Inténtalo de nuevo en unos minutos.</div>
  <?php endif; ?>

  <section class="swim-fn-cards" aria-label="Resumen de <?php echo s($monthLabel); ?>">
    <article class="swim-fn-card swim-fn-card--green">
      <div><p class="swim-fn-card__l"><?php echo s($cobradoLabel); ?></p><p class="swim-fn-card__v"><?php echo s(swim_fin_eur($kpi['pagado'])); ?></p><p class="swim-fn-card__n"><?php echo (int) $kpi['n_pagado']; ?> recibo<?php echo $kpi['n_pagado'] === 1 ? '' : 's'; ?></p></div>
      <span class="swim-fn-card__i"><?php echo swim_fin_icon('dollar', 'swim-ico'); ?></span>
    </article>
    <article class="swim-fn-card swim-fn-card--amber">
      <div><p class="swim-fn-card__l">Pagos Pendientes</p><p class="swim-fn-card__v"><?php echo s(swim_fin_eur($kpi['pendiente'])); ?></p><p class="swim-fn-card__n"><?php echo (int) $kpi['n_pendiente']; ?> sin vencer<?php echo $kpi['n_validacion'] ? ' · ' . (int) $kpi['n_validacion'] . ' en validación' : ''; ?></p></div>
      <span class="swim-fn-card__i"><?php echo swim_icon('calendar', 'swim-ico'); ?></span>
    </article>
    <article class="swim-fn-card swim-fn-card--red">
      <div><p class="swim-fn-card__l">Pagos Atrasados</p><p class="swim-fn-card__v"><?php echo s(swim_fin_eur($kpi['atrasado'])); ?></p><p class="swim-fn-card__n"><?php echo (int) $kpi['n_atrasado']; ?> vencido<?php echo $kpi['n_atrasado'] === 1 ? '' : 's'; ?></p></div>
      <span class="swim-fn-card__i"><?php echo swim_fin_icon('alert-circle', 'swim-ico'); ?></span>
    </article>
    <article class="swim-fn-card swim-fn-card--blue">
      <div><p class="swim-fn-card__l">Tasa de Cobro</p><p class="swim-fn-card__v"><?php echo $rate; ?>%</p><p class="swim-fn-card__n"><?php echo s($monthLabel); ?></p></div>
      <span class="swim-fn-card__i"><?php echo swim_fin_icon('trending-up', 'swim-ico'); ?></span>
    </article>
  </section>

  <section class="swim-fn-panel">
    <div class="swim-fn-panel__head">
      <div>
        <h2 class="swim-fn-h2">Historial de Pagos</h2>
        <p class="swim-fn-sub2">Registro completo de transacciones</p>
      </div>
      <div class="swim-fn-filters swim-noprint">
        <label class="swim-fn-search">
          <?php echo swim_icon('search', 'swim-ico'); ?>
          <input type="search" class="<?php echo s(swim_field_classes('text', 'sm', 'block')); ?>" placeholder="Buscar alumno, código o concepto…" value="<?php echo s($fQ); ?>" data-fn-q aria-label="Buscar">
        </label>
        <select class="<?php echo s(swim_field_classes('select', 'sm', 'auto')); ?>" data-fn-status aria-label="Estado">
          <option value="">Todos los estados</option>
          <?php foreach ($statusLabels as $k => $l): ?>
            <option value="<?php echo s($k); ?>" <?php echo $fStatus === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
          <?php endforeach; ?>
        </select>
        <select class="<?php echo s(swim_field_classes('select', 'sm', 'auto')); ?>" data-fn-cat aria-label="Categoría">
          <option value="">Todas las categorías</option>
          <?php foreach ($categories as $code => $c): ?>
            <option value="<?php echo s($code); ?>" <?php echo $fCat === $code ? 'selected' : ''; ?>><?php echo s($c['label']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <?php if ($rows === []): ?>
      <div class="swim-fn-emptywrap">
        <div class="swim-empty">
          <?php if ($activeWithFee === 0): ?>
            <p class="swim-bold" style="margin:0 0 6px">Aún no hay alumnos con cuota mensual.</p>
            <p style="margin:0 0 12px">Da de alta alumnos (o impórtalos de la DB) y asígnales su cuota en <a <?php echo swim_nav_attrs(swim_view_url('natacion_alumnos')); ?>>Alumnos</a>. Después, genera aquí las mensualidades.</p>
          <?php else: ?>
            <p class="swim-bold" style="margin:0 0 6px">No hay cargos en <?php echo s($monthLabel); ?>.</p>
            <p style="margin:0 0 12px">Pulsa «Generar mensualidades del mes» para crear la mensualidad de cada alumno con plaza en el horario curso.</p>
            <?php if ($canEdit): ?><button type="button" class="swim-btn swim-btn--emerald swim-btn--sm" data-swim-open="fn-gen"><?php echo swim_icon('plus'); ?> Generar mensualidades</button><?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <div class="swim-fn-tablewrap">
        <table class="swim-fn-table">
          <thead>
            <tr><th>Alumno</th><th>Concepto</th><th>Fecha de vencimiento</th><th>Monto</th><th>Estado</th><th class="swim-fn-th-act"><span class="swim-fn-sr">Acciones</span></th></tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): $eff = $r['eff']; ?>
              <tr class="swim-fn-row swim-fn-row--<?php echo s($eff); ?>" data-fn-row="<?php echo (int) $r['id']; ?>" data-eff="<?php echo s($eff); ?>" data-cat="<?php echo s($r['cat']); ?>" >
                <td class="swim-fn-c-name">
                  <span class="swim-fn-name">
                    <?php if ($eff === 'atrasado'): ?><span class="swim-fn-late" title="Pago atrasado"><?php echo swim_fin_icon('alert-circle', 'swim-ico'); ?></span><?php endif; ?>
                    <span><?php echo s($r['name']); ?><small class="swim-fn-meta"><?php echo s($r['code']); ?><?php if ($r['cat'] !== ''): ?> · <?php echo s(swim_category_label($categories, $r['cat'])); ?><?php endif; ?></small></span>
                  </span>
                </td>
                <td class="swim-fn-c-concept"><?php echo s($r['concept']); ?></td>
                <td class="swim-fn-c-due"><span class="swim-fn-due"><?php echo swim_icon('calendar', 'swim-ico'); ?><?php echo s($r['due_label']); ?></span></td>
                <td class="swim-fn-c-amount"><?php echo s($r['amount_label']); ?></td>
                <td class="swim-fn-c-status">
                  <span class="swim-fn-st swim-fn-st--<?php echo s($eff); ?>">
                    <?php if ($eff === 'atrasado'): echo swim_fin_icon('alert-circle', 'swim-ico swim-ico--sm'); elseif ($eff === 'pagado'): echo swim_fin_icon('check-circle', 'swim-ico swim-ico--sm'); elseif ($eff === 'validacion'): echo swim_fin_icon('hourglass', 'swim-ico swim-ico--sm'); endif; ?>
                    <?php echo s($statusLabels[$eff] ?? $eff); ?>
                  </span>
                  <?php if ($eff === 'pagado' && $r['method'] !== ''): ?><small class="swim-fn-method"><?php echo s($methods[$r['method']] ?? $r['method']); ?></small><?php endif; ?>
                </td>
                <td class="swim-fn-c-act swim-noprint">
                  <?php if ($canEdit): ?>
                    <?php if (in_array($eff, ['atrasado', 'pendiente', 'validacion'], true)): ?>
                      <button type="button" class="swim-fn-act swim-fn-act--pay" data-fn-pay="<?php echo (int) $r['id']; ?>" title="Marcar pagado"><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?><span>Cobrar</span></button>
                    <?php endif; ?>
                    <button type="button" class="swim-fn-act" data-fn-manage="<?php echo (int) $r['id']; ?>" title="Gestionar pago" aria-label="Gestionar pago de <?php echo s($r['name']); ?>"><?php echo swim_fin_icon('more', 'swim-ico'); ?></button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <div class="swim-fn-none hidden" data-fn-none>Ningún cargo coincide con los filtros.</div>
      </div>
      <div class="swim-fn-foot"><span data-fn-count></span></div>
    <?php endif; ?>
  </section>

  <?php if (!$loadError): ?>
  <div class="swim-fn-notes">
    <div class="swim-fn-note swim-fn-note--red">
      <span class="swim-fn-note__ico"><?php echo swim_fin_icon('alert-circle', 'swim-ico'); ?></span>
      <div>
        <h3 class="swim-fn-note__t">Pagos Atrasados</h3>
        <p class="swim-fn-note__p">Hay <?php echo (int) $kpi['n_atrasado']; ?> pagos vencidos que requieren seguimiento inmediato. Contacta a los responsables para regularizar la situación.</p>
      </div>
    </div>
    <div class="swim-fn-note swim-fn-note--blue">
      <span class="swim-fn-note__ico"><svg class="swim-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/></svg></span>
      <div>
        <h3 class="swim-fn-note__t">Proyección Mensual</h3>
        <p class="swim-fn-note__p">Con una tasa de cobro del <?php echo (int) $rate; ?>%, se espera recaudar aproximadamente <?php echo s(swim_fin_eur($kpi['pagado'] + $kpi['pendiente'])); ?> <?php echo $month === $thisMonth ? 'este mes' : ($month === 'todos' ? 'en total' : 'en ' . s($monthLabel)); ?>.</p>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($canEdit): ?>
  <!-- Generar mensualidades -->
  <div class="swim-modal hidden" data-swim-modal="fn-gen" role="dialog" aria-modal="true" aria-labelledby="fn-gen-t">
    <div class="swim-modal__box">
      <div class="swim-modal__head"><h3 class="swim-modal__title" id="fn-gen-t">Generar mensualidades del mes</h3><button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button></div>
      <form hx-boost="false" class="swim-modal__body swim-form" data-fn-gen-form>
        <div class="swim-form swim-form-2">
          <label><span class="<?php echo s(swim_label_classes()); ?>">Mes</span><input type="month" name="period_month" required value="<?php echo s($genMonth); ?>" class="<?php echo s(swim_field_classes('text', 'md', 'block')); ?>"></label>
          <label><span class="<?php echo s(swim_label_classes()); ?>">Día de vencimiento</span><input type="number" name="due_day" min="1" max="28" value="5" required class="<?php echo s(swim_field_classes('text', 'md', 'block')); ?>"></label>
        </div>
        <fieldset class="swim-fn-scope">
          <legend class="<?php echo s(swim_label_classes()); ?>">Alumnos</legend>
          <label class="swim-check"><input type="radio" name="scope" value="horario" checked> Con plaza en el horario curso ese mes</label>
          <label class="swim-check"><input type="radio" name="scope" value="todos"> Todos los alumnos activos con cuota</label>
        </fieldset>
        <p class="swim-fn-help">Se crea un cargo «Mensualidad &lt;Mes&gt; &lt;Año&gt;» por alumno activo con el importe de su cuota mensual. Con la primera opción solo entran los alumnos que tienen alguna franja vigente en el horario curso durante ese mes; con la segunda, todos los alumnos activos con cuota mayor que 0. Los alumnos sin cuota se saltan y los cargos que ya existen no se duplican, así que puedes repetirlo sin riesgo.</p>
      </form>
      <div class="swim-modal__foot"><button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button><button type="button" class="swim-btn swim-btn--emerald" data-fn-gen-go><?php echo swim_icon('plus'); ?> Generar</button></div>
    </div>
  </div>

  <!-- Cobrar -->
  <div class="swim-modal hidden" data-swim-modal="fn-pay" role="dialog" aria-modal="true" aria-labelledby="fn-pay-t">
    <div class="swim-modal__box">
      <div class="swim-modal__head"><h3 class="swim-modal__title" id="fn-pay-t">Marcar como pagado</h3><button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button></div>
      <div class="swim-modal__body swim-form">
        <div class="swim-fn-sum" data-fn-pay-sum></div>
        <fieldset class="swim-fn-methods">
          <legend class="<?php echo s(swim_label_classes()); ?>">Método de pago</legend>
          <?php foreach ($methods as $k => $l): ?>
            <label><input type="radio" name="fn_method" value="<?php echo s($k); ?>" <?php echo $k === 'efectivo' ? 'checked' : ''; ?>><span><?php echo s($l); ?></span></label>
          <?php endforeach; ?>
        </fieldset>
        <label><span class="<?php echo s(swim_label_classes()); ?>">Nota (opcional)</span><input type="text" maxlength="500" data-fn-pay-notes class="<?php echo s(swim_field_classes('text', 'md', 'block')); ?>" placeholder="Ej.: nº de operación"></label>
      </div>
      <div class="swim-modal__foot"><button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button><button type="button" class="swim-btn swim-btn--emerald" data-fn-pay-go><?php echo swim_icon('check'); ?> Confirmar cobro</button></div>
    </div>
  </div>

  <!-- Gestionar -->
  <div class="swim-modal hidden" data-swim-modal="fn-manage" role="dialog" aria-modal="true" aria-labelledby="fn-man-t">
    <div class="swim-modal__box">
      <div class="swim-modal__head"><h3 class="swim-modal__title" id="fn-man-t">Gestionar pago</h3><button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button></div>
      <div class="swim-modal__body swim-form">
        <div class="swim-fn-sum" data-fn-man-sum></div>
        <div class="swim-fn-ops" data-fn-ops>
          <button type="button" class="swim-btn swim-btn--emerald swim-btn--sm" data-fn-op="pagado"><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Marcar pagado</button>
          <button type="button" class="swim-btn swim-btn--soft swim-btn--sm" data-fn-op="validacion"><?php echo swim_fin_icon('hourglass', 'swim-ico swim-ico--sm'); ?> Pasar a validación</button>
          <button type="button" class="swim-btn swim-btn--amber swim-btn--sm" data-fn-op="pendiente"><?php echo swim_icon('refresh', 'swim-ico swim-ico--sm'); ?> Volver a pendiente</button>
          <button type="button" class="swim-btn swim-btn--red swim-btn--sm" data-fn-op="anulado"><?php echo swim_fin_icon('ban', 'swim-ico swim-ico--sm'); ?> Anular</button>
        </div>
        <div class="swim-fn-fee">
          <p class="swim-eyebrow" style="margin:0 0 8px">Cuota mensual del alumno</p>
          <div class="swim-row">
            <input type="text" inputmode="decimal" data-fn-fee class="<?php echo s(swim_field_classes('text', 'sm', 'auto')); ?>" aria-label="Cuota en euros" style="max-width:120px">
            <span class="swim-muted swim-small">€/mes</span>
            <button type="button" class="swim-btn swim-btn--blue swim-btn--sm" data-fn-fee-go>Guardar cuota</button>
          </div>
          <label class="swim-check" style="margin-top:8px"><input type="checkbox" data-fn-fee-apply checked> Aplicar también a sus cargos pendientes de este mes y siguientes</label>
        </div>
      </div>
      <div class="swim-modal__foot"><button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cerrar</button></div>
    </div>
  </div>
  <?php endif; ?>

<style>
[data-swim-view="finanzas"].swim-root{background:linear-gradient(135deg,var(--sw-n-50) 0%,var(--sw-a-50) 100%);padding:28px 32px 32px}
[data-swim-view="finanzas"] .swim-fn-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
[data-swim-view="finanzas"] .swim-fn-head{display:flex;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:28px}
[data-swim-view="finanzas"] .swim-fn-h1{margin:0;font-size:34px;line-height:1.15;font-weight:800;color:var(--sw-n-900);letter-spacing:-.01em}
[data-swim-view="finanzas"] .swim-fn-sub{margin:6px 0 0;font-size:16px;color:var(--sw-n-600)}
[data-swim-view="finanzas"] .swim-fn-tools{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
[data-swim-view="finanzas"] .swim-fn-month{display:inline-flex;align-items:center;gap:6px;color:var(--sw-n-500)}
[data-swim-view="finanzas"] .swim-fn-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:24px;margin-bottom:26px}
[data-swim-view="finanzas"] .swim-fn-card{position:relative;display:flex;align-items:center;justify-content:space-between;gap:12px;border-radius:14px;padding:24px 26px;color:var(--sw-on);min-height:112px;box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-n-900) 12%,transparent),0 4px 6px -4px color-mix(in srgb,var(--sw-n-900) 10%,transparent)}
[data-swim-view="finanzas"] .swim-fn-card p{margin:0}
[data-swim-view="finanzas"] .swim-fn-card--green{background:linear-gradient(135deg,var(--sw-g-400),var(--sw-g-500))}
[data-swim-view="finanzas"] .swim-fn-card--amber{background:linear-gradient(135deg,var(--sw-y-300),var(--sw-y-500))}
[data-swim-view="finanzas"] .swim-fn-card--red{background:linear-gradient(135deg,var(--sw-r-500),var(--sw-r-600))}
[data-swim-view="finanzas"] .swim-fn-card--blue{background:linear-gradient(135deg,var(--sw-a-500),var(--sw-a-700))}
[data-swim-view="finanzas"] .swim-fn-card__l{font-size:14px;font-weight:500;opacity:.92}
[data-swim-view="finanzas"] .swim-fn-card__v{font-size:30px;font-weight:800;line-height:1.1;margin-top:8px!important;font-variant-numeric:tabular-nums;white-space:nowrap}
[data-swim-view="finanzas"] .swim-fn-card__n{font-size:11px;opacity:.8;margin-top:4px!important}
[data-swim-view="finanzas"] .swim-fn-card__i{flex:none;width:56px;height:56px;border-radius:12px;background:color-mix(in srgb,var(--sw-card) 20%,transparent);display:grid;place-items:center}
[data-swim-view="finanzas"] .swim-fn-card__i .swim-ico{width:30px;height:30px}
[data-swim-view="finanzas"] .swim-fn-panel{background:var(--sw-card);border-radius:14px;box-shadow:0 10px 15px -3px color-mix(in srgb,var(--sw-n-900) 6%,transparent),0 4px 6px -4px color-mix(in srgb,var(--sw-n-900) 5%,transparent);overflow:hidden}
[data-swim-view="finanzas"] .swim-fn-panel__head{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:26px 26px 20px;border-bottom:1px solid var(--sw-n-100)}
[data-swim-view="finanzas"] .swim-fn-h2{margin:0;font-size:21px;font-weight:700;color:var(--sw-n-900)}
[data-swim-view="finanzas"] .swim-fn-sub2{margin:4px 0 0;font-size:14px;color:var(--sw-n-500)}
[data-swim-view="finanzas"] .swim-fn-filters{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
[data-swim-view="finanzas"] .swim-fn-search{position:relative;display:block;width:260px;max-width:100%}
[data-swim-view="finanzas"] .swim-fn-search>.swim-ico{position:absolute;left:10px;top:50%;transform:translateY(-50%);color:var(--sw-n-400);pointer-events:none;z-index:1}
[data-swim-view="finanzas"] .swim-fn-search>input{padding-left:32px!important}
[data-swim-view="finanzas"] .swim-fn-tablewrap{overflow-x:auto}
[data-swim-view="finanzas"] .swim-fn-table{width:100%;border-collapse:collapse;font-size:14.5px}
[data-swim-view="finanzas"] .swim-fn-table th{text-align:left;font-size:12px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--sw-n-600);background:var(--sw-n-50);padding:14px 26px;white-space:nowrap}
[data-swim-view="finanzas"] .swim-fn-table td{padding:16px 26px;border-top:1px solid var(--sw-n-100);vertical-align:middle;color:var(--sw-n-600)}
[data-swim-view="finanzas"] .swim-fn-th-act{width:1%}
[data-swim-view="finanzas"] .swim-fn-row--atrasado td{background:var(--sw-r-50)}
[data-swim-view="finanzas"] .swim-fn-row--pendiente td{background:var(--sw-y-50)}
[data-swim-view="finanzas"] .swim-fn-row--anulado td{color:var(--sw-n-400)}
[data-swim-view="finanzas"] .swim-fn-row:hover td{filter:brightness(.985)}
[data-swim-view="finanzas"] .swim-fn-name{display:inline-flex;align-items:center;gap:8px;font-weight:600;color:var(--sw-n-900);font-size:15px}
[data-swim-view="finanzas"] .swim-fn-row--anulado .swim-fn-name{color:var(--sw-n-400);text-decoration:line-through}
[data-swim-view="finanzas"] .swim-fn-meta{display:block;font-size:11px;font-weight:500;color:var(--sw-n-400);margin-top:1px}
[data-swim-view="finanzas"] .swim-fn-late{color:var(--sw-r-600);display:inline-flex}
[data-swim-view="finanzas"] .swim-fn-due{display:inline-flex;align-items:center;gap:8px;white-space:nowrap}
[data-swim-view="finanzas"] .swim-fn-due .swim-ico{color:var(--sw-n-400)}
[data-swim-view="finanzas"] .swim-fn-c-amount{font-weight:700;color:var(--sw-n-900)!important;white-space:nowrap;font-variant-numeric:tabular-nums}
[data-swim-view="finanzas"] .swim-fn-st{display:inline-flex;align-items:center;gap:4px;padding:3px 12px;border-radius:999px;font-size:12.5px;font-weight:500;border:1px solid;white-space:nowrap}
[data-swim-view="finanzas"] .swim-fn-st--atrasado{background:var(--sw-r-50);border-color:var(--sw-r-300);color:var(--sw-r-600)}
[data-swim-view="finanzas"] .swim-fn-st--pendiente{background:var(--sw-y-50);border-color:var(--sw-y-200);color:var(--sw-y-700)}
[data-swim-view="finanzas"] .swim-fn-st--pagado{background:var(--sw-g-50);border-color:var(--sw-g-200);color:var(--sw-g-700)}
[data-swim-view="finanzas"] .swim-fn-st--validacion{background:var(--sw-n-100);border-color:var(--sw-n-300);color:var(--sw-n-600)}
[data-swim-view="finanzas"] .swim-fn-st--anulado{background:var(--sw-n-50);border-color:var(--sw-n-200);color:var(--sw-n-400);text-decoration:line-through}
[data-swim-view="finanzas"] .swim-fn-method{display:block;font-size:11px;color:var(--sw-n-400);margin:3px 0 0 4px}
[data-swim-view="finanzas"] .swim-fn-c-act{white-space:nowrap;text-align:right;padding-left:0!important}
[data-swim-view="finanzas"] .swim-fn-act{display:inline-flex;align-items:center;gap:4px;height:28px;min-width:28px;justify-content:center;padding:0 8px;border-radius:8px;border:1px solid var(--sw-n-200);background:var(--sw-card);color:var(--sw-n-600);font-size:12px;font-weight:600;cursor:pointer;vertical-align:middle}
[data-swim-view="finanzas"] .swim-fn-act:hover{background:var(--sw-n-50);color:var(--sw-n-900)}
[data-swim-view="finanzas"] .swim-fn-act--pay{border-color:var(--sw-g-200);color:var(--sw-g-700);background:var(--sw-g-50);margin-right:4px}
[data-swim-view="finanzas"] .swim-fn-act--pay:hover{background:var(--sw-g-50);color:var(--sw-g-800)}
[data-swim-view="finanzas"] .swim-fn-none{padding:26px;text-align:center;color:var(--sw-n-500);font-size:13px}
[data-swim-view="finanzas"] .swim-fn-foot{padding:12px 26px;border-top:1px solid var(--sw-n-100);font-size:12px;color:var(--sw-n-500)}
[data-swim-view="finanzas"] .swim-fn-notes{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px;margin-top:24px}
[data-swim-view="finanzas"] .swim-fn-note{display:flex;align-items:flex-start;gap:12px;border-radius:8px;padding:16px;border:1px solid}
[data-swim-view="finanzas"] .swim-fn-note--red{background:var(--sw-r-50);border-color:var(--sw-r-200);color:var(--sw-r-800)}
[data-swim-view="finanzas"] .swim-fn-note--blue{background:var(--sw-a-50);border-color:var(--sw-a-200);color:var(--sw-a-800)}
[data-swim-view="finanzas"] .swim-fn-note__ico{display:inline-flex;flex:none;margin-top:2px}
[data-swim-view="finanzas"] .swim-fn-note--red .swim-fn-note__ico{color:var(--sw-r-600)}
[data-swim-view="finanzas"] .swim-fn-note--blue .swim-fn-note__ico{color:var(--sw-a-600)}
[data-swim-view="finanzas"] .swim-fn-note__t{font-size:16px;font-weight:600;margin:0 0 4px}
[data-swim-view="finanzas"] .swim-fn-note--red .swim-fn-note__t{color:var(--sw-r-900)}
[data-swim-view="finanzas"] .swim-fn-note--blue .swim-fn-note__t{color:var(--sw-a-900)}
[data-swim-view="finanzas"] .swim-fn-note__p{font-size:14px;margin:0;line-height:1.45}
@media (max-width:767px){[data-swim-view="finanzas"] .swim-fn-notes{grid-template-columns:1fr;gap:16px}}
[data-swim-view="finanzas"] .swim-fn-emptywrap{padding:26px}
[data-swim-view="finanzas"] .swim-fn-help{margin:0;font-size:12px;color:var(--sw-n-500);line-height:1.5}
[data-swim-view="finanzas"] .swim-fn-scope{border:0;padding:0;margin:0;display:grid;gap:6px}
[data-swim-view="finanzas"] .swim-fn-methods{border:0;padding:0;margin:0;display:flex;flex-wrap:wrap;gap:8px}
[data-swim-view="finanzas"] .swim-fn-methods legend{width:100%}
[data-swim-view="finanzas"] .swim-fn-methods label{cursor:pointer}
[data-swim-view="finanzas"] .swim-fn-methods label>input{position:absolute;opacity:0;pointer-events:none}
[data-swim-view="finanzas"] .swim-fn-methods label>span{display:inline-flex;align-items:center;height:34px;padding:0 14px;border-radius:10px;border:1px solid var(--sw-n-200);background:var(--sw-card);font-size:13px;font-weight:600;color:var(--sw-n-700)}
[data-swim-view="finanzas"] .swim-fn-methods label>input:checked+span{background:var(--sw-g-600);border-color:var(--sw-g-600);color:var(--sw-on)}
[data-swim-view="finanzas"] .swim-fn-methods label>input:focus-visible+span{outline:2px solid var(--sw-a-600);outline-offset:2px}
[data-swim-view="finanzas"] .swim-fn-sum{background:var(--sw-n-50);border:1px solid var(--sw-n-200);border-radius:12px;padding:12px 14px;font-size:13px;color:var(--sw-n-600)}
[data-swim-view="finanzas"] .swim-fn-sum b{color:var(--sw-n-900)}
[data-swim-view="finanzas"] .swim-fn-ops{display:flex;flex-wrap:wrap;gap:8px}
[data-swim-view="finanzas"] .swim-fn-fee{border-top:1px solid var(--sw-n-100);padding-top:14px}
@media (max-width:1180px){[data-swim-view="finanzas"] .swim-fn-cards{grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}}
@media (max-width:720px){
  [data-swim-view="finanzas"].swim-root{padding:16px 12px}
  [data-swim-view="finanzas"] .swim-fn-head{margin-bottom:18px}
  [data-swim-view="finanzas"] .swim-fn-h1{font-size:28px}
  [data-swim-view="finanzas"] .swim-fn-sub{font-size:14px}
  [data-swim-view="finanzas"] .swim-fn-tools{width:100%}
  [data-swim-view="finanzas"] .swim-fn-tools .swim-btn{flex:1 1 auto}
  [data-swim-view="finanzas"] .swim-fn-cards{gap:10px;margin-bottom:18px}
  [data-swim-view="finanzas"] .swim-fn-card{padding:14px;min-height:0;align-items:flex-start}
  [data-swim-view="finanzas"] .swim-fn-card__l{font-size:12px}
  [data-swim-view="finanzas"] .swim-fn-card__v{font-size:21px}
  [data-swim-view="finanzas"] .swim-fn-card__i{width:34px;height:34px;border-radius:9px}
  [data-swim-view="finanzas"] .swim-fn-card__i .swim-ico{width:18px;height:18px}
  [data-swim-view="finanzas"] .swim-fn-panel__head{padding:18px 14px 14px}
  [data-swim-view="finanzas"] .swim-fn-filters,[data-swim-view="finanzas"] .swim-fn-search{width:100%}
  [data-swim-view="finanzas"] .swim-fn-filters select{flex:1 1 40%}
  [data-swim-view="finanzas"] .swim-fn-table thead{display:none}
  [data-swim-view="finanzas"] .swim-fn-table,[data-swim-view="finanzas"] .swim-fn-table tbody{display:block}
  [data-swim-view="finanzas"] .swim-fn-table tr{display:grid;grid-template-columns:1fr auto;gap:4px 10px;padding:12px 14px;border-top:1px solid var(--sw-n-100)}
  [data-swim-view="finanzas"] .swim-fn-table tr.hidden{display:none!important}
  [data-swim-view="finanzas"] .swim-fn-row--atrasado{background:var(--sw-r-50)}
  [data-swim-view="finanzas"] .swim-fn-row--pendiente{background:var(--sw-y-50)}
  [data-swim-view="finanzas"] .swim-fn-table td{display:block;padding:0!important;border:0;background:transparent!important;font-size:13px}
  [data-swim-view="finanzas"] .swim-fn-c-name{grid-column:1}
  [data-swim-view="finanzas"] .swim-fn-c-amount{grid-column:2;grid-row:1;text-align:right;font-size:15px!important}
  [data-swim-view="finanzas"] .swim-fn-c-concept{grid-column:1}
  [data-swim-view="finanzas"] .swim-fn-c-status{grid-column:2;grid-row:2;text-align:right}
  [data-swim-view="finanzas"] .swim-fn-c-due{grid-column:1}
  [data-swim-view="finanzas"] .swim-fn-c-act{grid-column:2;grid-row:3;text-align:right}
  [data-swim-view="finanzas"] .swim-fn-foot{padding:12px 14px}
}
</style>
<script data-fragment-script="swim-finanzas">
(function () {
  var root = document.querySelector('[data-swim-view="finanzas"]'); if (!root) return;
  var DATA = <?php echo swim_js($payload); ?>;
  var UI = window.SwimUI;
  var VIEW = 'natacion_finanzas';
  var byId = {}; DATA.rows.forEach(function (r) { byId[r.id] = r; });
  var current = null;
  function eur(c) { var neg = c < 0; c = Math.abs(c); var ent = Math.floor(c / 100), dec = c % 100; return (neg ? '-' : '') + String(ent).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (dec ? ',' + (dec < 10 ? '0' : '') + dec : '') + ' €'; }
  function q(sel) { return root.querySelector(sel); }
  function filters() {
    return { q: (q('[data-fn-q]') || {}).value || '', estado: (q('[data-fn-status]') || {}).value || '', cat: (q('[data-fn-cat]') || {}).value || '' };
  }
  function matches(r, f) {
    if (f.estado ? r.eff !== f.estado : r.eff === 'anulado') return false;
    if (f.cat && r.cat !== f.cat) return false;
    if (f.q) { var hay = (r.name + ' ' + r.code + ' ' + r.concept).toLowerCase(); if (hay.indexOf(f.q.toLowerCase().trim()) < 0) return false; }
    return true;
  }
  function visibleRows() { var f = filters(); return DATA.rows.filter(function (r) { return matches(r, f); }); }
  function apply() {
    var f = filters(); var shown = 0, sum = 0;
    root.querySelectorAll('[data-fn-row]').forEach(function (tr) {
      var r = byId[tr.getAttribute('data-fn-row')]; var ok = r && matches(r, f);
      tr.classList.toggle('hidden', !ok); if (ok) { shown++; sum += r.amount; }
    });
    var none = q('[data-fn-none]'); if (none) none.classList.toggle('hidden', shown > 0);
    var cnt = q('[data-fn-count]');
    if (cnt) cnt.textContent = 'Mostrando ' + shown + ' de ' + DATA.rows.length + ' cargos · ' + eur(sum) + (f.estado ? '' : ' (sin anulados)');
    // Mantener los filtros al recargar tras una acción.
    var u = root.getAttribute('data-swim-url') || ''; var base = u.split('?')[0]; var p = new URLSearchParams(u.split('?')[1] || '');
    ['q', 'estado', 'cat'].forEach(function (k) { if (f[k]) p.set(k, f[k]); else p.delete(k); });
    root.setAttribute('data-swim-url', base + '?' + p.toString());
  }
  function summary(r) {
    var st = DATA.statusLabels[r.eff] || r.eff;
    return '<div><b>' + UI.esc(r.name) + '</b> <span style="color:var(--sw-n-400)">' + UI.esc(r.code) + '</span></div>'
      + '<div>' + UI.esc(r.concept) + ' · vence ' + UI.esc(r.due_label) + '</div>'
      + '<div style="margin-top:4px"><b style="font-size:16px">' + UI.esc(r.amount_label) + '</b> · ' + UI.esc(st)
      + (r.method ? ' · ' + UI.esc(DATA.methods[r.method] || r.method) : '') + (r.paid_at ? ' · ' + UI.esc(r.paid_at.slice(0, 10).split('-').reverse().join('/')) : '') + '</div>'
      + (r.notes ? '<div style="margin-top:4px;color:var(--sw-n-500)">' + UI.esc(r.notes) + '</div>' : '');
  }
  function openPay(r) {
    current = r; var s = q('[data-fn-pay-sum]'); if (s) s.innerHTML = summary(r);
    var m = root.querySelector('input[name="fn_method"][value="' + (r.method || 'efectivo') + '"]') || root.querySelector('input[name="fn_method"]'); if (m) m.checked = true;
    var n = q('[data-fn-pay-notes]'); if (n) n.value = r.notes || '';
    UI.openModal('fn-pay');
  }
  function openManage(r) {
    current = r; var s = q('[data-fn-man-sum]'); if (s) s.innerHTML = summary(r);
    root.querySelectorAll('[data-fn-op]').forEach(function (b) {
      var op = b.getAttribute('data-fn-op'); var hide = op === r.status && op !== 'pagado';
      if (op === 'pagado' && r.status === 'pagado') hide = true;
      b.classList.toggle('hidden', hide);
    });
    var fee = q('[data-fn-fee]'); if (fee) fee.value = String(r.fee % 100 ? (r.fee / 100).toFixed(2) : r.fee / 100).replace('.', ',');
    UI.openModal('fn-manage');
  }
  function update(r, status, extra) {
    var data = { payment_id: r.id, status: status }; Object.keys(extra || {}).forEach(function (k) { data[k] = extra[k]; });
    return UI.post(VIEW, 'payment_update', data).then(function (res) { UI.handle(res); return res; });
  }
  root.addEventListener('input', function (e) { if (e.target.matches('[data-fn-q]')) debounced(); });
  var debounced = UI.debounce(apply, 150);
  root.addEventListener('change', function (e) {
    if (e.target.matches('[data-fn-status],[data-fn-cat]')) { apply(); return; }
    if (e.target.matches('[data-fn-month]')) {
      var f = filters(); var p = { month: e.target.value };
      var url = 'router.php?view=' + VIEW + '&month=' + encodeURIComponent(p.month) + (f.estado ? '&estado=' + encodeURIComponent(f.estado) : '') + (f.cat ? '&cat=' + encodeURIComponent(f.cat) : '') + (f.q ? '&q=' + encodeURIComponent(f.q) : '');
      UI.go(url);
    }
  });
  root.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-fn-pay]'))) { var r1 = byId[b.getAttribute('data-fn-pay')]; if (r1) openPay(r1); return; }
    if ((b = e.target.closest('[data-fn-manage]'))) { var r2 = byId[b.getAttribute('data-fn-manage')]; if (r2) openManage(r2); return; }
    if ((b = e.target.closest('[data-fn-pay-go]'))) {
      if (!current) return; var m = root.querySelector('input[name="fn_method"]:checked');
      if (!m) { UI.toast('Elige el método de pago.', 'error'); return; }
      b.disabled = true;
      update(current, 'pagado', { method: m.value, notes: (q('[data-fn-pay-notes]') || {}).value || '' }).then(function (res) { b.disabled = false; if (res && res.ok) UI.closeModal('fn-pay'); });
      return;
    }
    if ((b = e.target.closest('[data-fn-op]'))) {
      if (!current) return; var op = b.getAttribute('data-fn-op'); var r = current;
      if (op === 'pagado') { UI.closeModal('fn-manage'); openPay(r); return; }
      var ask = op === 'anulado'
        ? UI.confirm('¿Anular «' + r.concept + '» de ' + r.name + ' (' + r.amount_label + ')? Dejará de contar como deuda; podrás volver a ponerlo pendiente.', { title: 'Anular cargo', tone: 'danger', accept: 'Anular' })
        : (op === 'pendiente' && r.status === 'pagado'
          ? UI.confirm('¿Deshacer el cobro de «' + r.concept + '» de ' + r.name + '? Volverá a estar pendiente.', { title: 'Volver a pendiente', accept: 'Volver a pendiente' })
          : Promise.resolve(true));
      ask.then(function (ok) { if (!ok) return; update(r, op, {}).then(function (res) { if (res && res.ok) UI.closeModal('fn-manage'); }); });
      return;
    }
    if ((b = e.target.closest('[data-fn-fee-go]'))) {
      if (!current) return; var val = (q('[data-fn-fee]') || {}).value || ''; var ap = q('[data-fn-fee-apply]');
      b.disabled = true;
      UI.post(VIEW, 'student_fee_update', { student_id: current.sid, euros: val, apply_pending: ap && ap.checked ? 1 : 0 }).then(function (res) { b.disabled = false; UI.handle(res); if (res && res.ok) UI.closeModal('fn-manage'); });
      return;
    }
    if ((b = e.target.closest('[data-fn-gen-go]'))) {
      var form = q('[data-fn-gen-form]'); if (!form) return;
      if (!form.reportValidity()) return;
      var fd = new FormData(form); b.disabled = true;
      UI.post(VIEW, 'payments_generate', fd).then(function (res) {
        b.disabled = false;
        if (res && res.ok) { UI.closeModal('fn-gen'); var mm = res.period_month; if (mm && mm !== DATA.month) { UI.toast(res.message, 'success'); UI.go('router.php?view=' + VIEW + '&month=' + encodeURIComponent(mm)); return; } }
        UI.handle(res);
      });
      return;
    }
    if ((b = e.target.closest('[data-fn-export]'))) { exportCsv(); return; }
  });
  function csvCell(v) { v = String(v == null ? '' : v); if (/^[=+\-@]/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; }
  function exportCsv() {
    var rows = visibleRows();
    if (!rows.length) { UI.toast('No hay cargos que exportar con estos filtros.', 'error'); return; }
    var head = ['Referencia', 'Código alumno', 'Alumno', 'Categoría', 'Concepto', 'Mes', 'Vencimiento', 'Importe (€)', 'Estado', 'Método', 'Fecha de pago', 'Nota'];
    var lines = [head.map(csvCell).join(';')];
    rows.forEach(function (r) {
      lines.push([
        'REC-' + r.id, r.code, r.name, DATA.cats[r.cat] || r.cat, r.concept, r.month, r.due.split('-').reverse().join('/'),
        (r.amount / 100).toFixed(2).replace('.', ','), DATA.statusLabels[r.eff] || r.eff, DATA.methods[r.method] || r.method || '',
        r.paid_at ? r.paid_at.slice(0, 10).split('-').reverse().join('/') : '', r.notes
      ].map(csvCell).join(';'));
    });
    var blob = new Blob(['﻿' + lines.join('\r\n') + '\r\n'], { type: 'text/csv;charset=utf-8' });
    var a = document.createElement('a'); a.href = URL.createObjectURL(blob);
    a.download = 'remesa_' + (DATA.month === 'todos' ? 'todos' : DATA.month) + (filters().estado ? '_' + filters().estado : '') + '.csv';
    document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    UI.toast(rows.length + ' cargos exportados.', 'success');
  }
  apply();
})();
</script>
</div>
