<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/alumnos_playoff.php — «Alumnos» (natacion_alumnos)
// Réplica de la pantalla «Alumnos» del prototipo bolt «Escuela del Agua OS» (Loom t012–t034):
// buscador, filtros, tabla con semáforo de pagos y cuadro «Sistema de Semáforo». Alta/edición en
// modal (alumnos_student_save) y ficha lateral con clases, asistencia y pagos; baja con
// alumnos_student_delete. Semáforo: cargos de mod_swim_payments (atrasado = pendiente con
// vencimiento pasado) o, si el alumno no tiene cargos, students.payment_status.

declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/asistencia_helpers.php';
if (is_file(dirname(__DIR__) . '/includes/finanzas_helpers.php')) {
    require_once dirname(__DIR__) . '/includes/finanzas_helpers.php';
}

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$swimGroup = isset($current_group_id) ? (int) $current_group_id : null;
$canSensitive = swim_can_sensitive($gestor_modulos ?? null, $swimGroup);
$canEdit = swim_can('natacion_alumnos.editar', $gestor_modulos ?? null, $swimGroup);
$canDelete = swim_can('natacion_alumnos.eliminar', $gestor_modulos ?? null, $swimGroup);

$today = swim_today();
$dayNames = swim_days();
$expLabels = ['sin_experiencia' => 'Sin experiencia', 'iniciacion' => 'Iniciación', 'intermedio' => 'Intermedio', 'avanzado' => 'Avanzado'];
$payLabels = ['pagado' => 'Pagado', 'pendiente' => 'Pendiente', 'atrasado' => 'Atrasado', 'fallido' => 'Fallido', 'validacion' => 'Validación Pendiente'];
$chargeLabels = ['pagado' => 'Pagado', 'pendiente' => 'Pendiente', 'validacion' => 'Validación', 'anulado' => 'Anulado'];

$period = null;
$categories = [];
$teachers = [];
$rows = [];
$payload = [];
$loadError = false;
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 120, 'UTF-8');
$openId = max(0, (int) ($_GET['student_id'] ?? 0));

$fmtFee = static function (int $cents): string {
    if ($cents <= 0) {
        return '—';
    }
    // Mismo formato que Finanzas: «65 €», «65,50 €», «1.250 €».
    if (function_exists('swim_fin_eur')) {
        return swim_fin_eur($cents);
    }
    return number_format($cents / 100, $cents % 100 !== 0 ? 2 : 0, ',', '.') . ' €';
};
$ageShort = static function (?int $months, array $row): string {
    if ($months === null) {
        return '—';
    }
    return $months < 24 ? $months . ' m' : (string) intdiv($months, 12);
};

try {
    $period = swim_as_period($pdo);
    $pid = $period ? (int) $period['id'] : 0;
    $categories = swim_categories($pdo, $pid ?: null);
    if ($period) {
        foreach (swim_period_teachers($pdo, $pid) as $t) {
            $teachers[$t['user_id']] = $t;
        }
    }
    $refDate = $period ? swim_reference_date($period) : $today;

    $students = $pdo->query('SELECT id, first_name, last_name, birth_date, age_years, age_months, category, experience_level, requested_days_json, requested_time_start, requested_time_end, payment_status, monthly_fee_cents, student_code, playoff_ref, special_need FROM mod_swim_students WHERE is_active = 1 ORDER BY first_name, last_name, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $contacts = [];
    if ($canSensitive && $students) {
        foreach ($pdo->query('SELECT student_id, role, contact_name, phone, email, is_primary FROM mod_swim_student_contacts ORDER BY student_id, is_primary DESC, id')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            $contacts[(int) $c['student_id']][] = ['r' => (string) $c['role'], 'n' => (string) $c['contact_name'], 'p' => (string) ($c['phone'] ?? ''), 'e' => (string) ($c['email'] ?? ''), 'pr' => (int) $c['is_primary'] === 1];
        }
    }

    $slotsBy = $period ? swim_as_student_slots($pdo, $pid, $refDate) : [];
    $stats = $period ? swim_as_mark_stats($pdo, $pid, $today) : [];
    $recent = [];
    if ($period) {
        $rs = $pdo->prepare("SELECT m.student_id, m.mark_date, m.status FROM mod_swim_daily_marks m INNER JOIN mod_swim_course_slots cs ON cs.id = m.slot_id WHERE cs.period_id = :p AND m.mark_date <= :d AND m.status IN ('ausente', 'justificado', 'avisada', 'retraso') ORDER BY m.mark_date DESC");
        $rs->execute([':p' => $pid, ':d' => $today]);
        foreach ($rs->fetchAll(PDO::FETCH_ASSOC) ?: [] as $m) {
            $sid = (int) $m['student_id'];
            if (count($recent[$sid] ?? []) < 6) {
                $recent[$sid][] = ['d' => (string) $m['mark_date'], 's' => (string) $m['status']];
            }
        }
    }

    // Cargos (Finanzas). La tabla llega con la migración 000007: si falta, se usa students.payment_status.
    $charges = [];
    $chargeState = [];
    try {
        foreach ($pdo->query("SELECT id, student_id, period_month, concept, due_date, amount_cents, status, paid_at FROM mod_swim_payments WHERE status <> 'anulado' ORDER BY period_month DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $p) {
            $sid = (int) $p['student_id'];
            $st = (string) $p['status'];
            $due = substr((string) $p['due_date'], 0, 10);
            $late = $st === 'pendiente' && $due !== '' && $due < $today;
            $chargeState[$sid] ??= ['late' => false, 'val' => false, 'pend' => false];
            $chargeState[$sid]['late'] = $chargeState[$sid]['late'] || $late;
            $chargeState[$sid]['val'] = $chargeState[$sid]['val'] || $st === 'validacion';
            $chargeState[$sid]['pend'] = $chargeState[$sid]['pend'] || $st === 'pendiente';
            if (count($charges[$sid] ?? []) < 6) {
                $charges[$sid][] = ['m' => (string) $p['period_month'], 'c' => (string) $p['concept'], 'due' => $due, 'a' => (int) $p['amount_cents'], 's' => $late ? 'atrasado' : $st, 'paid' => $p['paid_at'] ? substr((string) $p['paid_at'], 0, 10) : ''];
            }
        }
    } catch (Throwable $e) {
        error_log('escuela_natacion alumnos (payments): ' . $e->getMessage());
    }

    foreach ($students as $s) {
        $sid = (int) $s['id'];
        $name = trim((string) $s['first_name'] . ' ' . (string) $s['last_name']);
        if (isset($chargeState[$sid])) {
            $cs = $chargeState[$sid];
            $pay = $cs['late'] ? 'atrasado' : ($cs['val'] ? 'validacion' : ($cs['pend'] ? 'pendiente' : 'pagado'));
        } else {
            $pay = (string) $s['payment_status'];
            if (!in_array($pay, ['pagado', 'pendiente', 'fallido', 'validacion'], true)) {
                $pay = 'pendiente';
            }
        }
        // Semáforo del prototipo: fila roja con ⓘ si el pago está pendiente, fallido o atrasado.
        $alert = in_array($pay, ['pendiente', 'fallido', 'atrasado'], true);
        $slots = $slotsBy[$sid] ?? [];
        $tIds = [];
        $tNames = [];
        foreach ($slots as $sl) {
            $tid = (int) $sl['teacher_user_id'];
            if (!isset($tNames[$tid])) {
                $tIds[] = $tid;
                $tNames[$tid] = $teachers[$tid]['name'] ?? ('Profesor #' . $tid);
            }
        }
        $ct = $contacts[$sid] ?? [];
        $primary = $ct[0] ?? null;
        $months = swim_age_months($s);
        $days = swim_json_decode((string) ($s['requested_days_json'] ?? ''), []);
        $days = is_array($days) ? implode('', array_filter(array_map('strval', $days), static fn($d) => isset($dayNames[$d]))) : '';
        $st = $stats[$sid] ?? [];
        $fee = (int) $s['monthly_fee_cents'];
        $rows[] = [
            'id' => $sid,
            'name' => $name,
            'age' => $ageShort($months, $s),
            'cat' => (string) $s['category'],
            'tutor' => $primary['n'] ?? '',
            'phone' => $primary['p'] ?? '',
            'teachers' => implode(', ', $tNames),
            'tids' => $tIds,
            'pay' => $pay,
            'alert' => $alert,
            'fee' => $fmtFee($fee),
        ];
        $payload[$sid] = [
            'id' => $sid,
            'fn' => (string) $s['first_name'],
            'ln' => (string) $s['last_name'],
            'n' => $name,
            'code' => (string) ($s['student_code'] ?: swim_next_student_code($pdo, $sid)),
            'ref' => (string) ($s['playoff_ref'] ?? ''),
            'cat' => (string) $s['category'],
            'exp' => (string) $s['experience_level'],
            'age' => swim_age_label($s),
            'bd' => $s['birth_date'] ? substr((string) $s['birth_date'], 0, 10) : '',
            'days' => $days,
            'ts' => $s['requested_time_start'] ? substr((string) $s['requested_time_start'], 0, 5) : '',
            'te' => $s['requested_time_end'] ? substr((string) $s['requested_time_end'], 0, 5) : '',
            'pay' => $pay,
            'pst' => (string) $s['payment_status'],
            'fee' => $fee,
            'ne' => trim((string) ($s['special_need'] ?? '')) !== '',
            'need' => $canSensitive ? (string) ($s['special_need'] ?? '') : '',
            'contacts' => $canSensitive ? $ct : [],
            'teachers' => implode(', ', $tNames),
            'slots' => array_map(static fn($sl) => ['d' => $sl['day'], 's' => $sl['start_time'], 'e' => $sl['end_time'], 't' => (int) $sl['teacher_user_id']], $slots),
            'att' => [
                'presente' => (int) ($st['presente'] ?? 0),
                'retraso' => (int) ($st['retraso'] ?? 0),
                'ausente' => (int) ($st['ausente'] ?? 0),
                'justificado' => (int) ($st['justificado'] ?? 0),
                'avisada' => (int) ($st['avisada'] ?? 0),
            ],
            'recent' => $recent[$sid] ?? [],
            'charges' => $charges[$sid] ?? [],
        ];
    }
} catch (Throwable $e) {
    $loadError = true;
    error_log('escuela_natacion alumnos: ' . $e->getMessage());
}

$alertCount = count(array_filter($rows, static fn($r) => $r['alert']));
$selfUrl = swim_view_url('natacion_alumnos', ['period_id' => $period['id'] ?? null, 'q' => $q, 'student_id' => $openId ?: null]);
$finUrl = swim_view_url('natacion_finanzas');
$teacherJs = [];
foreach ($teachers as $tid => $t) {
    $teacherJs[$tid] = ['name' => $t['name'], 'color' => $t['color']];
}
$catJs = [];
foreach ($categories as $code => $c) {
    $catJs[$code] = ['l' => $c['label'], 'c' => $c['color_dot'], 't' => $c['color_text']];
}
$jsData = [
    'students' => $payload,
    'teachers' => $teacherJs,
    'cats' => $catJs,
    'days' => $dayNames,
    'exp' => $expLabels,
    'pay' => $payLabels,
    'charge' => $chargeLabels,
    'marks' => swim_mark_statuses(),
    'canSensitive' => $canSensitive,
    'canEdit' => $canEdit,
    'canDelete' => $canDelete,
    'fieldSm' => swim_field_classes('text', 'sm'),
    'finUrl' => $finUrl,
    'periodId' => (int) ($period['id'] ?? 0),
    'periodName' => (string) ($period['name'] ?? ''),
    'q' => $q,
    'openId' => $openId,
];

$catChip = static function (array $categories, string $code): string {
    $c = $categories[$code] ?? ['label' => $code !== '' ? ucfirst($code) : 'Sin categoría', 'color_dot' => '#94a3b8', 'color_text' => '#475569'];
    return '<span class="swim-al-lvl" style="--c:' . s($c['color_dot']) . ';--ct:' . s($c['color_text']) . '">' . s($c['label']) . '</span>';
};
$payChip = static function (string $pay) use ($payLabels): string {
    $ico = '';
    if ($pay === 'pagado') {
        $ico = '<svg viewBox="0 0 24 24" aria-hidden="true"><use href="#swim-al-i-ok"/></svg>';
    } elseif ($pay === 'fallido' || $pay === 'atrasado') {
        $ico = '<svg viewBox="0 0 24 24" aria-hidden="true"><use href="#swim-al-i-alert"/></svg>';
    }
    return '<span class="swim-al-pay swim-al-pay--' . s($pay) . '">' . $ico . s($payLabels[$pay] ?? $pay) . '</span>';
};
$alertIco = '<svg class="swim-al-alert" viewBox="0 0 24 24" aria-label="Pago con incidencia" role="img"><use href="#swim-al-i-alert"/></svg>';
$phoneIco = '<svg class="swim-al-phone__ico" viewBox="0 0 24 24" aria-hidden="true"><use href="#swim-al-i-phone"/></svg>';
$lockRow = '<svg class="swim-ico swim-ico--sm" viewBox="0 0 24 24" aria-hidden="true"><use href="#swim-al-i-lock"/></svg>';
$lockIco = '<svg class="swim-ico swim-ico--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="alumnos" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>
  <svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>
    <symbol id="swim-al-i-ok" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></symbol>
    <symbol id="swim-al-i-alert" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></symbol>
    <symbol id="swim-al-i-phone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></symbol>
    <symbol id="swim-al-i-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
  </defs></svg>

  <header class="swim-al-head">
    <div>
      <h1 class="swim-al-h1">Alumnos</h1>
      <p class="swim-al-sub">Gestión de estudiantes y datos de contacto</p>
    </div>
    <div class="swim-row swim-wrap swim-al-headacts">
      <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm" data-al-csv title="Exportar a CSV (datos visibles con tus permisos)"><?php echo swim_icon('download'); ?>CSV</button>
      <?php if ($canEdit): ?>
      <button type="button" class="swim-btn swim-btn--blue swim-al-new" data-al-new><?php echo swim_icon('plus'); ?>Nuevo alumno</button>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($loadError): ?>
  <div class="swim-card"><p class="swim-muted" style="margin:0">No se pudieron cargar los alumnos. Inténtalo de nuevo en unos segundos.</p></div>
  <?php else: ?>
  <section class="swim-al-card">
    <div class="swim-al-tools">
      <label class="swim-al-search">
        <?php echo swim_icon('search', 'swim-al-search__ico'); ?>
        <input type="search" class="<?php echo s(swim_field_classes('text', 'md')); ?> swim-al-search__in" data-al-q value="<?php echo s($q); ?>" placeholder="Buscar por nombre, padre o teléfono..." aria-label="Buscar por nombre, padre o teléfono" autocomplete="off">
      </label>
      <div class="swim-al-total" data-al-total>Total: <?php echo count($rows); ?> alumnos</div>
      <div class="swim-al-filters">
        <select class="<?php echo s(swim_field_classes('select', 'md', 'auto')); ?> swim-al-sel" data-al-f="cat" data-al-cat-filter aria-label="Filtrar por nivel">
          <option value="">Todos los niveles</option>
          <?php foreach ($categories as $code => $c): ?><option value="<?php echo s($code); ?>"><?php echo s($c['label']); ?></option><?php endforeach; ?>
        </select>
        <select class="<?php echo s(swim_field_classes('select', 'md', 'auto')); ?> swim-al-sel" data-al-f="pay" aria-label="Filtrar por estado de pago">
          <option value="">Todos los pagos</option>
          <option value="!alert">Con alerta (rojo)</option>
          <?php foreach ($payLabels as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
        </select>
        <select class="<?php echo s(swim_field_classes('select', 'md', 'auto')); ?> swim-al-sel" data-al-f="t" aria-label="Filtrar por profesor">
          <option value="">Todos los profesores</option>
          <?php foreach ($teachers as $tid => $t): ?><option value="<?php echo (int) $tid; ?>"><?php echo s($t['name']); ?></option><?php endforeach; ?>
          <option value="0">Sin profesor asignado</option>
        </select>
      </div>
    </div>

    <?php if (!$rows): ?>
    <div class="swim-empty" style="margin-top:20px">
      <p style="margin:0 0 8px;font-weight:700;color:var(--sw-n-700)">Aún no hay alumnos.</p>
      <p style="margin:0">Da de alta el primero con «Nuevo alumno» o impórtalos desde la DB en
        <a <?php echo swim_nav_attrs(swim_view_url('natacion_cribado')); ?>>Cribado</a>
        (antes, revisa la temporada en <a <?php echo swim_nav_attrs(swim_view_url('natacion_parametros')); ?>>Parámetros</a>).</p>
    </div>
    <?php else: ?>
    <div class="swim-al-scroll">
      <table class="swim-al-table">
        <thead>
          <tr><th>Nombre</th><th>Edad</th><th>Nivel</th><th>Padre/Tutor</th><th>Teléfono</th><th>Profesor</th><th>Estado de pago</th><th>Mensualidad</th></tr>
        </thead>
        <tbody data-al-body>
          <?php foreach ($rows as $r):
              $search = mb_strtolower($r['name'] . ' ' . $r['tutor'] . ' ' . preg_replace('/\D/', '', $r['phone']) . ' ' . $r['phone'] . ' ' . ($payload[$r['id']]['code'] ?? ''), 'UTF-8'); ?>
          <tr class="swim-al-tr<?php echo $r['alert'] ? ' is-alert' : ''; ?>" tabindex="0" data-al-row="<?php echo (int) $r['id']; ?>" data-q="<?php echo s($search); ?>" data-cat="<?php echo s($r['cat']); ?>" data-pay="<?php echo s($r['pay']); ?>" data-alert="<?php echo $r['alert'] ? '1' : '0'; ?>" data-t=",<?php echo s(implode(',', $r['tids'])); ?>,">
            <td class="swim-al-name" data-l="Nombre"><?php echo $r['alert'] ? $alertIco : ''; ?><span><?php echo s($r['name']); ?></span></td>
            <td class="swim-al-age" data-l="Edad"><?php echo s($r['age']); ?><?php echo ctype_digit($r['age']) ? '<span class="swim-al-yrs"> años</span>' : ''; ?></td>
            <td data-l="Nivel"><?php echo $catChip($categories, $r['cat']); ?></td>
            <td class="swim-al-soft" data-l="Padre/Tutor"><?php echo $canSensitive ? s($r['tutor'] !== '' ? $r['tutor'] : '—') : '<span class="swim-al-lock">' . $lockRow . 'Restringido</span>'; ?></td>
            <td class="swim-al-soft" data-l="Teléfono"><?php if ($canSensitive): ?><span class="swim-al-phone"><?php echo $phoneIco; ?><?php echo s($r['phone'] !== '' ? $r['phone'] : '—'); ?></span><?php else: ?><span class="swim-al-lock"><?php echo $lockRow; ?>Restringido</span><?php endif; ?></td>
            <td class="swim-al-soft swim-al-teach" data-l="Profesor"><?php echo $r['teachers'] !== '' ? s($r['teachers']) : '<span class="swim-al-none">Sin asignar</span>'; ?></td>
            <td data-l="Estado de pago"><?php echo $payChip($r['pay']); ?></td>
            <td class="swim-al-fee" data-l="Mensualidad"><?php echo s($r['fee']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <p class="swim-al-noresults hidden" data-al-none>No se encontraron alumnos con ese criterio de búsqueda</p>
    </div>
    <div class="swim-al-pager" data-al-pager>
      <span class="swim-al-count" data-al-count><?php echo count($rows); ?> alumnos</span>
      <div class="swim-row">
        <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm" data-al-page="-1" aria-label="Página anterior"><?php echo swim_icon('chevron-left'); ?></button>
        <span class="swim-al-pageinfo" data-al-pageinfo>1 / 1</span>
        <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm" data-al-page="1" aria-label="Página siguiente"><?php echo swim_icon('chevron-right'); ?></button>
      </div>
    </div>
    <?php endif; ?>
  </section>

  <aside class="swim-al-legend" aria-label="Sistema de Semáforo">
    <svg class="swim-al-legend__ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
    <div>
      <p class="swim-al-legend__t">Sistema de Semáforo</p>
      <p class="swim-al-legend__d">Las filas con fondo rojo indican alumnos con pagos pendientes o fallidos. Contacta a los padres para regularizar la situación.</p>
    </div>
  </aside>
  <?php endif; ?>

  <!-- Ficha lateral -->
  <div class="swim-drawer hidden" data-swim-modal="al-drawer" role="dialog" aria-modal="true" aria-label="Ficha del alumno">
    <div class="swim-drawer__panel swim-al-drawer" data-al-drawer></div>
  </div>

  <?php if ($canEdit): ?>
  <!-- Alta / edición -->
  <div class="swim-modal hidden" data-swim-modal="al-form" role="dialog" aria-modal="true" aria-labelledby="al-form-title">
    <form hx-boost="false" class="swim-modal__box swim-modal__box--lg" data-al-form novalidate>
      <div class="swim-modal__head">
        <h3 class="swim-modal__title" id="al-form-title" data-al-form-title>Nuevo alumno</h3>
        <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
      </div>
      <div class="swim-modal__body">
        <input type="hidden" name="student_id" value="">
        <input type="hidden" name="period_id" value="<?php echo (int) ($period['id'] ?? 0); ?>">
        <div class="swim-form">
          <div class="swim-form swim-form-2">
            <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-fn">Nombre *</label><input id="al-fn" name="first_name" required maxlength="120" class="<?php echo s(swim_field_classes()); ?>"></div>
            <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-ln">Apellidos *</label><input id="al-ln" name="last_name" required maxlength="160" class="<?php echo s(swim_field_classes()); ?>"></div>
          </div>
          <div class="swim-form swim-form-2">
            <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-bd">Fecha de nacimiento</label><input id="al-bd" type="date" name="birth_date" max="<?php echo s($today); ?>" class="<?php echo s(swim_field_classes()); ?>"></div>
            <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-exp">Nivel</label>
              <select id="al-exp" name="experience_level" class="<?php echo s(swim_field_classes('select')); ?>">
                <?php foreach ($expLabels as $k => $l): ?><option value="<?php echo s($k); ?>"<?php echo $k === 'iniciacion' ? ' selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
              </select></div>
          </div>
          <div>
            <label class="<?php echo s(swim_label_classes()); ?>" for="al-cat">Categoría *</label>
            <select id="al-cat" name="category" class="<?php echo s(swim_field_classes('select')); ?>" data-al-cat-pick>
              <option value="">Elige la categoría…</option>
              <?php foreach ($categories as $code => $c): ?>
              <option value="<?php echo s($code); ?>"><?php echo s($c['label']); ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($canEdit): ?>
            <button type="button" class="swim-btn swim-btn--ghost swim-btn--xs swim-al-catbtn" data-al-cats-toggle aria-expanded="false" aria-controls="al-cats"><?php echo swim_icon('settings', 'swim-ico swim-ico--sm'); ?> Gestionar categorías</button>
            <div class="swim-al-cats hidden" id="al-cats" data-al-cats>
              <p class="swim-al-cats__hint">Cambia el nombre o el color y pulsa <b>✓</b>. Solo se pueden borrar las categorías sin alumnos activos.</p>
              <div class="swim-al-cats__list" data-al-cats-list></div>
              <div class="swim-al-cats__row swim-al-cats__new">
                <input type="color" class="swim-al-cats__color" value="#0ea5e9" data-al-cat-newcolor aria-label="Color de la nueva categoría">
                <input type="text" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" maxlength="60" placeholder="Nueva categoría" data-al-cat-newlabel aria-label="Nombre de la nueva categoría">
                <button type="button" class="swim-btn swim-btn--blue swim-btn--sm" data-al-cat-add><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Añadir</button>
              </div>
            </div>
            <?php endif; ?>
          </div>
          <div class="swim-form swim-form-2">
            <div>
              <span class="<?php echo s(swim_label_classes()); ?>">Días pedidos</span>
              <div class="swim-al-days" role="group" aria-label="Días pedidos">
                <?php foreach ($dayNames as $d => $dn): ?>
                <label title="<?php echo s($dn); ?>"><input type="checkbox" name="days[]" value="<?php echo s($d); ?>"><span><?php echo s($d); ?></span></label>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="swim-form swim-form-2">
              <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-ts">Hora desde</label><input id="al-ts" type="time" name="time_start" step="300" class="<?php echo s(swim_field_classes()); ?>"></div>
              <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-te">Hasta</label><input id="al-te" type="time" name="time_end" step="300" class="<?php echo s(swim_field_classes()); ?>"></div>
            </div>
          </div>
          <div class="swim-al-contact" data-al-contact>
            <div class="swim-form swim-form-2">
              <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-tutor">Padre/Tutor</label><input id="al-tutor" name="tutor" maxlength="160" class="<?php echo s(swim_field_classes()); ?>"></div>
              <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-phone">Teléfono *</label><input id="al-phone" name="phone" type="tel" maxlength="20" class="<?php echo s(swim_field_classes()); ?>" placeholder="+34 600 000 000"></div>
            </div>
            <div style="margin-top:12px"><label class="<?php echo s(swim_label_classes()); ?>" for="al-email">Email</label><input id="al-email" name="email" type="email" maxlength="190" class="<?php echo s(swim_field_classes()); ?>"></div>
          </div>
          <p class="swim-al-locknote hidden" data-al-contact-lock><?php echo $lockIco; ?> Los contactos solo se ven y se editan con el permiso de datos sensibles.</p>
          <div class="swim-form swim-form-2">
            <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-fee">Mensualidad (€/mes)</label><input id="al-fee" name="monthly_fee" inputmode="decimal" class="<?php echo s(swim_field_classes()); ?>" placeholder="65"></div>
            <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-pay">Estado de pago</label>
              <select id="al-pay" name="payment_status" class="<?php echo s(swim_field_classes('select')); ?>">
                <option value="pagado">Pagado</option><option value="pendiente" selected>Pendiente</option><option value="fallido">Fallido</option><option value="validacion">Validación pendiente</option>
              </select></div>
          </div>
          <?php if ($canSensitive): ?>
          <div><label class="<?php echo s(swim_label_classes()); ?>" for="al-need">Necesidad especial (dato sensible)</label><textarea id="al-need" name="special_need" maxlength="500" rows="2" class="<?php echo s(swim_field_classes('textarea')); ?>" placeholder="Vacío si no tiene"></textarea></div>
          <?php endif; ?>
          <p class="swim-al-hint" data-al-form-hint>El alumno queda inscrito en <?php echo s($period['name'] ?? 'el periodo vigente'); ?> pendiente de cribado.</p>
        </div>
      </div>
      <div class="swim-modal__foot">
        <button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button>
        <button type="submit" class="swim-btn swim-btn--blue" data-al-submit>Guardar</button>
      </div>
    </form>
  </div>
  <?php endif; ?>

<style>
[data-swim-view="alumnos"] .swim-al-catbtn{margin-top:8px}
[data-swim-view="alumnos"] .swim-al-cats{margin-top:8px;border:1px solid var(--sw-n-200);border-radius:12px;padding:10px;background:var(--sw-n-50);display:grid;gap:6px}
[data-swim-view="alumnos"] .swim-al-cats__hint{margin:0 0 2px;font-size:12px;color:var(--sw-n-500)}
[data-swim-view="alumnos"] .swim-al-cats__list{display:grid;gap:6px}
[data-swim-view="alumnos"] .swim-al-cats__row{display:flex;gap:6px;align-items:center}
[data-swim-view="alumnos"] .swim-al-cats__row input[type="text"]{flex:1 1 auto;min-width:0}
[data-swim-view="alumnos"] .swim-al-cats__color{width:32px;height:28px;padding:0;border:1px solid var(--sw-n-300);border-radius:8px;background:none;flex:none;cursor:pointer}
[data-swim-view="alumnos"] .swim-al-cats__new{border-top:1px dashed var(--sw-n-300);padding-top:8px;margin-top:2px}
[data-swim-view="alumnos"] .swim-al-cats__empty{font-size:12px;color:var(--sw-n-500)}
.swim-root[data-swim-view="alumnos"]{background:linear-gradient(135deg,var(--sw-a-50) 0%,var(--sw-n-50) 45%,var(--sw-a-50) 100%);padding:28px 32px}
[data-swim-view="alumnos"] .swim-al-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:26px}
[data-swim-view="alumnos"] .swim-al-h1{font-size:34px;font-weight:800;color:var(--sw-n-900);margin:0;letter-spacing:-.01em;line-height:1.15}
[data-swim-view="alumnos"] .swim-al-sub{font-size:16px;color:var(--sw-n-600);margin:8px 0 0}
[data-swim-view="alumnos"] .swim-al-new{height:42px;padding:0 18px;border-radius:12px;box-shadow:0 4px 12px color-mix(in srgb,var(--sw-a-600) 25%,transparent)}
[data-swim-view="alumnos"] .swim-al-card{background:var(--sw-card);border-radius:16px;box-shadow:0 10px 25px -8px color-mix(in srgb,var(--sw-n-900) 12%,transparent),0 1px 3px color-mix(in srgb,var(--sw-n-900) 6%,transparent);padding:26px}
[data-swim-view="alumnos"] .swim-al-tools{display:flex;gap:12px;align-items:center;margin-bottom:22px}
[data-swim-view="alumnos"] .swim-al-total{font-size:14px;color:var(--sw-n-600);font-weight:500;white-space:nowrap;flex:none}
[data-swim-view="alumnos"] .swim-al-search{position:relative;flex:1 1 auto;min-width:0;display:block}
[data-swim-view="alumnos"] .swim-al-search__ico{position:absolute;left:16px;top:50%;transform:translateY(-50%);width:20px;height:20px;color:var(--sw-n-400);pointer-events:none}
[data-swim-view="alumnos"] .swim-al-search .swim-al-search__in{height:52px;width:100%;padding-left:48px;border-radius:12px;font-size:16px;border:1px solid var(--sw-n-300)}
[data-swim-view="alumnos"] .swim-al-filters{display:flex;gap:8px;flex:none}
[data-swim-view="alumnos"] .swim-al-filters .swim-al-sel{height:52px;border-radius:12px;font-size:14px;max-width:190px;border:1px solid var(--sw-n-300)}
[data-swim-view="alumnos"] .swim-al-scroll{overflow-x:auto}
[data-swim-view="alumnos"] .swim-al-table{width:100%;border-collapse:collapse;font-size:15px;min-width:900px}
[data-swim-view="alumnos"] .swim-al-table thead th{background:var(--sw-n-50);text-align:left;font-size:12.5px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--sw-n-600);padding:15px 14px;white-space:nowrap}
[data-swim-view="alumnos"] .swim-al-table tbody td{padding:17px 14px;border-bottom:1px solid var(--sw-n-100);vertical-align:middle;color:var(--sw-n-900)}
[data-swim-view="alumnos"] .swim-al-tr{cursor:pointer;transition:background .12s}
[data-swim-view="alumnos"] .swim-al-tr:hover td{background:var(--sw-n-50)}
[data-swim-view="alumnos"] .swim-al-tr:focus-visible{outline:2px solid var(--sw-a-500);outline-offset:-2px}
[data-swim-view="alumnos"] .swim-al-tr.is-alert td{background:var(--sw-r-50)}
[data-swim-view="alumnos"] .swim-al-tr.is-alert:hover td{background:var(--sw-r-100)}
[data-swim-view="alumnos"] .swim-al-name{font-weight:600;font-size:16px;white-space:nowrap}
[data-swim-view="alumnos"] .swim-al-name>span{vertical-align:middle}
[data-swim-view="alumnos"] .swim-al-alert{width:18px;height:18px;color:var(--sw-r-600);vertical-align:middle;margin-right:10px;flex:none}
[data-swim-view="alumnos"] .swim-al-age{color:var(--sw-n-700);white-space:nowrap}
[data-swim-view="alumnos"] .swim-al-yrs{display:none}
[data-swim-view="alumnos"] .swim-al-soft{color:var(--sw-n-700);white-space:nowrap}
[data-swim-view="alumnos"] .swim-al-soft.swim-al-teach{white-space:normal;min-width:110px}
[data-swim-view="alumnos"] .swim-al-lvl{display:inline-block;font-size:13px;font-weight:600;padding:4px 12px;border-radius:999px;color:var(--ct,var(--sw-a-700));background:color-mix(in srgb,var(--c,var(--sw-a-500)) 16%,var(--sw-card));white-space:nowrap}
[data-swim-view="alumnos"] .swim-al-phone{display:inline-flex;align-items:center;gap:10px}
[data-swim-view="alumnos"] .swim-al-phone__ico{width:17px;height:17px;color:var(--sw-n-400)}
[data-swim-view="alumnos"] .swim-al-lock{display:inline-flex;align-items:center;gap:6px;color:var(--sw-n-400);font-size:13px;font-style:italic}
[data-swim-view="alumnos"] .swim-al-none{color:var(--sw-n-400);font-style:italic;font-size:13px}
[data-swim-view="alumnos"] .swim-al-pay{display:inline-flex;align-items:center;gap:5px;font-size:13px;font-weight:500;padding:4px 12px;border-radius:999px;border:1px solid;white-space:nowrap}
[data-swim-view="alumnos"] .swim-al-pay svg{width:14px;height:14px;flex:none}
[data-swim-view="alumnos"] .swim-al-pay--pagado{background:var(--sw-g-50);color:var(--sw-g-800);border-color:var(--sw-g-100)}
[data-swim-view="alumnos"] .swim-al-pay--pendiente{background:var(--sw-y-50);color:var(--sw-y-700);border-color:var(--sw-y-100)}
[data-swim-view="alumnos"] .swim-al-pay--fallido,[data-swim-view="alumnos"] .swim-al-pay--atrasado{background:var(--sw-r-100);color:var(--sw-r-700);border-color:var(--sw-r-200)}
[data-swim-view="alumnos"] .swim-al-pay--validacion{background:var(--sw-n-100);color:var(--sw-n-800);border-color:var(--sw-n-200)}
[data-swim-view="alumnos"] .swim-al-pay--anulado{background:var(--sw-n-50);color:var(--sw-n-400);border-color:var(--sw-n-200);text-decoration:line-through}
[data-swim-view="alumnos"] .swim-al-fee{font-weight:700;white-space:nowrap}
[data-swim-view="alumnos"] .swim-al-r{text-align:right}
[data-swim-view="alumnos"] .swim-al-table thead th.swim-al-r{text-align:right}
[data-swim-view="alumnos"] .swim-al-noresults{text-align:center;color:var(--sw-n-500);font-size:14px;padding:28px 0;margin:0}
[data-swim-view="alumnos"] .swim-al-pager{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-top:16px}
[data-swim-view="alumnos"] .swim-al-count,[data-swim-view="alumnos"] .swim-al-pageinfo{font-size:13px;color:var(--sw-n-500);font-variant-numeric:tabular-nums}
[data-swim-view="alumnos"] .swim-al-legend{display:flex;gap:14px;align-items:flex-start;margin-top:30px;background:var(--sw-a-50);border:1px solid var(--sw-a-100);border-radius:12px;padding:18px 22px}
[data-swim-view="alumnos"] .swim-al-legend__ico{width:22px;height:22px;color:var(--sw-a-600);flex:none;margin-top:1px}
[data-swim-view="alumnos"] .swim-al-legend__t{margin:0;font-size:17px;font-weight:600;color:var(--sw-a-900)}
[data-swim-view="alumnos"] .swim-al-legend__d{margin:6px 0 0;font-size:15px;color:var(--sw-a-700)}
[data-swim-view="alumnos"] .swim-al-days{display:flex;gap:6px;flex-wrap:wrap}
[data-swim-view="alumnos"] .swim-al-days label{cursor:pointer;position:relative}
[data-swim-view="alumnos"] .swim-al-days input{position:absolute;opacity:0;pointer-events:none}
[data-swim-view="alumnos"] .swim-al-days span{display:grid;place-items:center;width:38px;height:38px;border-radius:10px;border:1px solid var(--sw-n-200);background:var(--sw-card);font-weight:800;font-size:13px;color:var(--sw-n-600)}
[data-swim-view="alumnos"] .swim-al-days input:checked+span{background:var(--sw-a-600);border-color:var(--sw-a-600);color:var(--sw-on)}
[data-swim-view="alumnos"] .swim-al-days input:focus-visible+span{outline:2px solid var(--sw-a-500);outline-offset:2px}
[data-swim-view="alumnos"] .swim-pick input:focus-visible+.swim-cat{outline:2px solid var(--sw-a-500);outline-offset:2px}
[data-swim-view="alumnos"] .swim-al-locknote{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--sw-n-500);background:var(--sw-n-50);border:1px dashed var(--sw-n-200);border-radius:12px;padding:10px 12px;margin:0}
[data-swim-view="alumnos"] .swim-al-hint{font-size:12px;color:var(--sw-n-500);margin:0}
/* El confirm del kit (z 80) debe quedar sobre la ficha lateral (z 85). */
[data-swim-view="alumnos"] .swim-modal[role="alertdialog"]{z-index:90}
/* Ficha */
[data-swim-view="alumnos"] .swim-al-drawer{max-width:460px;border-radius:24px 0 0 24px;display:flex;flex-direction:column}
[data-swim-view="alumnos"] .swim-al-dr__head{position:sticky;top:0;background:var(--sw-card);z-index:1;padding:24px 24px 16px;border-bottom:1px solid var(--sw-n-100);display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
[data-swim-view="alumnos"] .swim-al-dr__name{font-size:24px;font-weight:900;color:var(--sw-n-900);margin:8px 0 0;line-height:1.15}
[data-swim-view="alumnos"] .swim-al-dr__meta{font-size:13px;color:var(--sw-n-500);margin:4px 0 0}
[data-swim-view="alumnos"] .swim-al-dr__x{width:36px;height:36px;border-radius:999px;border:0;background:var(--sw-n-100);color:var(--sw-n-600);font-weight:800;cursor:pointer;flex:none}
[data-swim-view="alumnos"] .swim-al-dr__x:hover{background:var(--sw-n-200)}
[data-swim-view="alumnos"] .swim-al-dr__body{padding:18px 24px;display:flex;flex-direction:column;gap:22px;flex:1 1 auto}
[data-swim-view="alumnos"] .swim-al-dr__h{font-size:12px;font-weight:800;color:var(--sw-n-400);text-transform:uppercase;letter-spacing:.08em;margin:0 0 8px;display:flex;align-items:center;justify-content:space-between;gap:8px}
[data-swim-view="alumnos"] .swim-al-dr__h a{font-size:11px;letter-spacing:0;text-transform:none;color:var(--sw-a-600);text-decoration:none;font-weight:800}
[data-swim-view="alumnos"] .swim-al-dr__grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
[data-swim-view="alumnos"] .swim-al-dr__kv{background:var(--sw-n-50);border-radius:12px;padding:8px 12px;min-width:0}
[data-swim-view="alumnos"] .swim-al-dr__kv .k{font-size:10px;font-weight:700;color:var(--sw-n-500);text-transform:uppercase;letter-spacing:.06em;margin:0}
[data-swim-view="alumnos"] .swim-al-dr__kv .v{font-size:14px;font-weight:700;color:var(--sw-n-800);margin:2px 0 0;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="alumnos"] .swim-al-dr__need{background:var(--sw-r-50);border:1px solid var(--sw-r-200);border-radius:16px;padding:14px 16px}
[data-swim-view="alumnos"] .swim-al-dr__need p{margin:0}
[data-swim-view="alumnos"] .swim-al-dr__need .t{font-size:12px;font-weight:900;color:var(--sw-r-600);text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px}
[data-swim-view="alumnos"] .swim-al-dr__need .d{font-size:14px;font-weight:700;color:var(--sw-r-800)}
[data-swim-view="alumnos"] .swim-al-dr__contact{background:var(--sw-n-50);border-radius:16px;padding:12px;display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:8px}
[data-swim-view="alumnos"] .swim-al-dr__contact p{margin:0}
[data-swim-view="alumnos"] .swim-al-dr__contact .r{font-size:10px;color:var(--sw-n-500);font-weight:700;text-transform:uppercase}
[data-swim-view="alumnos"] .swim-al-dr__contact .n{font-size:14px;font-weight:800;color:var(--sw-n-800)}
[data-swim-view="alumnos"] .swim-al-dr__contact .p{font:12px ui-monospace,Menlo,monospace;color:var(--sw-n-500)}
[data-swim-view="alumnos"] .swim-al-dr__contact .e{font-size:12px;color:var(--sw-n-400);overflow:hidden;text-overflow:ellipsis}
[data-swim-view="alumnos"] .swim-al-dr__acts{display:flex;flex-direction:column;gap:6px}
[data-swim-view="alumnos"] .swim-al-dr__acts a{width:32px;height:32px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:15px;text-decoration:none}
[data-swim-view="alumnos"] .swim-al-dr__acts .wa{background:var(--sw-g-50)}[data-swim-view="alumnos"] .swim-al-dr__acts .tel{background:var(--sw-a-100)}[data-swim-view="alumnos"] .swim-al-dr__acts .mail{background:var(--sw-y-50)}
[data-swim-view="alumnos"] .swim-al-dr__asg{display:flex;align-items:center;gap:10px;background:var(--sw-n-50);border-radius:12px;padding:8px 12px;margin-bottom:6px;font-size:13px}
[data-swim-view="alumnos"] .swim-al-dr__asg i{width:10px;height:10px;border-radius:99px;flex:none}
[data-swim-view="alumnos"] .swim-al-dr__asg .tn{font-weight:800;color:var(--sw-n-700)}
[data-swim-view="alumnos"] .swim-al-dr__asg .dn{color:var(--sw-n-500)}
[data-swim-view="alumnos"] .swim-al-dr__asg .tm{margin-left:auto;font-family:ui-monospace,Menlo,monospace;color:var(--sw-n-700)}
[data-swim-view="alumnos"] .swim-al-dr__att{display:grid;grid-template-columns:repeat(5,1fr);gap:6px}
[data-swim-view="alumnos"] .swim-al-dr__att div{border-radius:12px;padding:8px 4px;text-align:center}
[data-swim-view="alumnos"] .swim-al-dr__att b{display:block;font-size:18px;font-weight:900;line-height:1.1}
[data-swim-view="alumnos"] .swim-al-dr__att span{font-size:10px;font-weight:700}
[data-swim-view="alumnos"] .swim-al-dr__list{margin:8px 0 0;padding:0;list-style:none}
[data-swim-view="alumnos"] .swim-al-dr__list li{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:13px;padding:7px 0;border-bottom:1px solid var(--sw-n-100);color:var(--sw-n-700)}
[data-swim-view="alumnos"] .swim-al-dr__list li:last-child{border-bottom:0}
[data-swim-view="alumnos"] .swim-al-dr__lock{font-size:12px;color:var(--sw-n-500);background:var(--sw-n-50);border:1px dashed var(--sw-n-200);border-radius:12px;padding:10px 12px;margin:0}
[data-swim-view="alumnos"] .swim-al-dr__foot{position:sticky;bottom:0;background:var(--sw-card);border-top:1px solid var(--sw-n-100);padding:14px 24px;display:flex;gap:8px;justify-content:flex-end}
@media (max-width:760px){
  .swim-root[data-swim-view="alumnos"]{padding:16px}
  [data-swim-view="alumnos"] .swim-al-h1{font-size:28px}
  [data-swim-view="alumnos"] .swim-al-sub{font-size:14px}
  [data-swim-view="alumnos"] .swim-al-card{padding:14px}
  [data-swim-view="alumnos"] .swim-al-tools{flex-direction:column;align-items:stretch}
  [data-swim-view="alumnos"] .swim-al-filters{display:grid;grid-template-columns:1fr 1fr;gap:8px}
  [data-swim-view="alumnos"] .swim-al-filters .swim-al-sel{max-width:none;width:100%;height:44px}
  [data-swim-view="alumnos"] .swim-al-filters .swim-al-sel:last-child{grid-column:1 / -1}
  [data-swim-view="alumnos"] .swim-al-search .swim-al-search__in{height:48px}
  [data-swim-view="alumnos"] .swim-al-table{min-width:0;display:block}
  [data-swim-view="alumnos"] .swim-al-table thead{display:none}
  [data-swim-view="alumnos"] .swim-al-table tbody{display:flex;flex-direction:column;gap:10px}
  [data-swim-view="alumnos"] .swim-al-tr{display:grid;grid-template-columns:1fr auto;gap:6px 10px;border:1px solid var(--sw-n-200);border-radius:14px;padding:12px 14px;background:var(--sw-card)}
  [data-swim-view="alumnos"] .swim-al-tr.is-alert{background:var(--sw-r-50);border-color:var(--sw-r-200)}
  [data-swim-view="alumnos"] .swim-al-table tbody td{display:block;padding:0;border:0;background:transparent!important;font-size:13px;min-width:0}
  [data-swim-view="alumnos"] .swim-al-table tbody td.swim-al-name{font-size:16px;grid-column:1;overflow:hidden;text-overflow:ellipsis}
  [data-swim-view="alumnos"] .swim-al-table tbody td.swim-al-fee{grid-column:2;grid-row:1;font-size:15px}
  [data-swim-view="alumnos"] .swim-al-table tbody td .swim-al-yrs{display:inline}
  [data-swim-view="alumnos"] .swim-al-table tbody td[data-l="Edad"]{color:var(--sw-n-500);grid-column:2;text-align:right}
  [data-swim-view="alumnos"] .swim-al-table tbody td[data-l="Nivel"]{grid-column:1;grid-row:2}
  [data-swim-view="alumnos"] .swim-al-table tbody td[data-l="Padre/Tutor"],[data-swim-view="alumnos"] .swim-al-table tbody td[data-l="Teléfono"],[data-swim-view="alumnos"] .swim-al-table tbody td[data-l="Profesor"]{grid-column:1 / -1;white-space:normal}
  [data-swim-view="alumnos"] .swim-al-table tbody td[data-l="Profesor"]::before{content:"Profesor: ";color:var(--sw-n-400)}
  [data-swim-view="alumnos"] .swim-al-table tbody td[data-l="Estado de pago"]{grid-column:1 / -1}
  [data-swim-view="alumnos"] .swim-al-legend{padding:14px 16px}
  [data-swim-view="alumnos"] .swim-al-legend__d{font-size:13px}
  [data-swim-view="alumnos"] .swim-al-drawer{border-radius:0}
  [data-swim-view="alumnos"] .swim-al-dr__att{grid-template-columns:repeat(3,1fr)}
}
</style>
<script data-fragment-script="swim-alumnos">
(function () {
  var root = document.querySelector('[data-swim-view="alumnos"]'); if (!root) return;
  var UI = window.SwimUI; if (!UI) return;
  var DATA = <?php echo swim_js($jsData); ?>;
  var S = DATA.students, esc = UI.esc, PAGE = 50, page = 0;
  function $(sel, ctx) { return (ctx || root).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
  function catChip(code) { var c = DATA.cats[code] || { l: code || 'Sin categoría', c: '#94a3b8', t: '#475569' }; return '<span class="swim-al-lvl" style="--c:' + esc(c.c) + ';--ct:' + esc(c.t) + '">' + esc(c.l) + '</span>'; }
  function payChip(k, labels) { var ic = k === 'pagado' ? 'ok' : ((k === 'fallido' || k === 'atrasado') ? 'alert' : ''); return '<span class="swim-al-pay swim-al-pay--' + esc(k) + '">' + (ic ? '<svg viewBox="0 0 24 24" aria-hidden="true"><use href="#swim-al-i-' + ic + '"/></svg>' : '') + esc((labels || DATA.pay)[k] || k) + '</span>'; }
  function fee(c) { c = +c || 0; if (c <= 0) return '—'; var parts = (c / 100).toFixed(c % 100 === 0 ? 0 : 2).split('.'); return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (parts[1] ? ',' + parts[1] : '') + ' €'; }
  function fdate(d) { if (!d) return ''; var p = String(d).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : d; }
  var MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
  function fmonth(m) { var p = String(m || '').split('-'); return p.length === 2 ? (MONTHS[(+p[1]) - 1] || p[1]) + ' ' + p[0] : m; }

  // ── Filtros y paginación ──
  var rows = $$('[data-al-row]');
  var qIn = $('[data-al-q]');
  function norm(v) { return String(v || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  rows.forEach(function (r) { r._q = norm(r.getAttribute('data-q')); });
  function matches() {
    var q = norm(qIn ? qIn.value.trim() : ''), qd = q.replace(/\D/g, '');
    var fc = ($('[data-al-f="cat"]') || {}).value || '', fp = ($('[data-al-f="pay"]') || {}).value || '', ft = ($('[data-al-f="t"]') || {}).value || '';
    return rows.filter(function (r) {
      if (q && r._q.indexOf(q) < 0 && !(qd.length >= 3 && r._q.indexOf(qd) >= 0)) return false;
      if (fc && r.getAttribute('data-cat') !== fc) return false;
      if (fp === '!alert' && r.getAttribute('data-alert') !== '1') return false;
      if (fp && fp !== '!alert' && r.getAttribute('data-pay') !== fp) return false;
      if (ft === '0' && r.getAttribute('data-t') !== ',,') return false;
      if (ft && ft !== '0' && r.getAttribute('data-t').indexOf(',' + ft + ',') < 0) return false;
      return true;
    });
  }
  function render() {
    var m = matches(), pages = Math.max(1, Math.ceil(m.length / PAGE));
    if (page >= pages) page = pages - 1; if (page < 0) page = 0;
    var show = {}; m.slice(page * PAGE, page * PAGE + PAGE).forEach(function (r) { show[r.getAttribute('data-al-row')] = 1; });
    rows.forEach(function (r) { r.classList.toggle('hidden', !show[r.getAttribute('data-al-row')]); });
    var none = $('[data-al-none]'); if (none) none.classList.toggle('hidden', m.length > 0);
    var cnt = $('[data-al-count]');
    if (cnt) cnt.textContent = m.length === rows.length ? rows.length + ' alumnos' : m.length + ' de ' + rows.length + ' alumnos';
    var tot = $('[data-al-total]'); if (tot) tot.textContent = 'Total: ' + m.length + ' alumnos';
    var pi = $('[data-al-pageinfo]'); if (pi) pi.textContent = (page + 1) + ' / ' + pages;
    $$('[data-al-page]').forEach(function (b) { var d = +b.getAttribute('data-al-page'); b.disabled = (d < 0 && page === 0) || (d > 0 && page >= pages - 1); });
    var pager = $('[data-al-pager]'); if (pager) pager.querySelector('.swim-row').style.visibility = pages > 1 ? '' : 'hidden';
  }
  if (qIn) qIn.addEventListener('input', UI.debounce(function () { page = 0; render(); }, 150));
  $$('[data-al-f]').forEach(function (s) { s.addEventListener('change', function () { page = 0; render(); }); });
  render();

  // ── Ficha ──
  function openDrawer(sid) {
    var s = S[sid]; if (!s) return;
    var h = '<div class="swim-al-dr__head"><div>' + catChip(s.cat) + ' ' + payChip(s.pay)
      + '<h2 class="swim-al-dr__name">' + esc(s.n) + '</h2><p class="swim-al-dr__meta">' + esc(s.age) + ' · ' + esc(DATA.exp[s.exp] || s.exp || '—') + ' · ID: ' + esc(s.code) + (s.ref ? ' · DB: ' + esc(s.ref) : '') + '</p></div>'
      + '<button type="button" class="swim-al-dr__x" data-swim-close aria-label="Cerrar ficha">✕</button></div><div class="swim-al-dr__body">';
    if (s.ne) { h += '<div class="swim-al-dr__need"><p class="t">⚠️ Necesidad especial</p><p class="d">' + (s.need ? esc(s.need) : '⚠ NE · detalle visible solo con permiso de datos sensibles') + '</p></div>'; }
    var days = s.days ? s.days.split('').map(function (d) { return DATA.days[d] || d; }).join(', ') : 'Sin días';
    h += '<div><p class="swim-al-dr__h">Datos</p><div class="swim-al-dr__grid">'
      + '<div class="swim-al-dr__kv"><p class="k">Nacimiento</p><p class="v">' + esc(s.bd ? fdate(s.bd) : '—') + '</p></div>'
      + '<div class="swim-al-dr__kv"><p class="k">Mensualidad</p><p class="v">' + esc(fee(s.fee)) + (s.fee > 0 ? '/mes' : '') + '</p></div>'
      + '<div class="swim-al-dr__kv" style="grid-column:1 / -1"><p class="k">Días y hora pedidos</p><p class="v">' + esc(days) + (s.ts ? ' · ' + esc(s.ts) + (s.te ? '–' + esc(s.te) : '') : '') + '</p></div></div></div>';
    h += '<div><p class="swim-al-dr__h">Contactos</p>';
    if (!DATA.canSensitive) { h += '<p class="swim-al-dr__lock">🔒 Contactos visibles solo con el permiso de datos sensibles.</p>'; }
    else if (!s.contacts.length) { h += '<p class="swim-muted swim-small" style="margin:0">Sin contactos registrados.</p>'; }
    else {
      s.contacts.forEach(function (ct) {
        var digits = String(ct.p || '').replace(/\D/g, ''); if (digits.length === 9) digits = '34' + digits;
        h += '<div class="swim-al-dr__contact"><div style="min-width:0"><p class="r">' + esc(ct.r) + (ct.pr ? ' · principal' : '') + '</p><p class="n">' + esc(ct.n) + '</p>' + (ct.p ? '<p class="p">' + esc(ct.p) + '</p>' : '') + (ct.e ? '<p class="e">' + esc(ct.e) + '</p>' : '') + '</div><div class="swim-al-dr__acts">'
          + (digits ? '<a class="wa" href="https://wa.me/' + esc(digits) + '" target="_blank" rel="noopener noreferrer" title="WhatsApp" aria-label="WhatsApp">💬</a><a class="tel" href="tel:' + esc(ct.p) + '" title="Llamar" aria-label="Llamar">📞</a>' : '')
          + (ct.e ? '<a class="mail" href="mailto:' + esc(ct.e) + '" title="Email" aria-label="Email">✉️</a>' : '') + '</div></div>';
      });
    }
    h += '</div><div><p class="swim-al-dr__h">Clases asignadas' + (DATA.periodName ? ' · ' + esc(DATA.periodName) : '') + '</p>';
    if (!s.slots.length) { h += '<p class="swim-muted swim-small" style="font-style:italic;margin:0">Sin franja asignada en el horario curso.</p>'; }
    s.slots.forEach(function (p) { var t = DATA.teachers[p.t] || {}; h += '<div class="swim-al-dr__asg"><i style="background:' + esc(t.color || '#64748b') + '"></i><span class="tn">' + esc(t.name || ('Profesor #' + p.t)) + '</span><span class="dn">' + esc(DATA.days[p.d] || p.d) + '</span><span class="tm">' + esc(p.s) + '–' + esc(p.e) + '</span></div>'; });
    var a = s.att;
    h += '</div><div><p class="swim-al-dr__h">Asistencia del periodo</p><div class="swim-al-dr__att">'
      + '<div style="background:var(--sw-g-50);color:var(--sw-g-700)"><b>' + a.presente + '</b><span>Asistencias</span></div>'
      + '<div style="background:var(--sw-a-50);color:var(--sw-a-700)"><b>' + a.retraso + '</b><span>Retrasos</span></div>'
      + '<div style="background:var(--sw-r-50);color:var(--sw-r-700)"><b>' + a.ausente + '</b><span>Faltas</span></div>'
      + '<div style="background:var(--sw-y-50);color:var(--sw-y-600)"><b>' + a.justificado + '</b><span>Justificadas</span></div>'
      + '<div style="background:var(--sw-y-50);color:var(--sw-y-700)"><b>' + a.avisada + '</b><span>Avisadas</span></div></div>';
    if (s.recent.length) { h += '<ul class="swim-al-dr__list">' + s.recent.map(function (r) { return '<li><span>' + esc(fdate(r.d)) + '</span><span class="swim-muted">' + esc(DATA.marks[r.s] || r.s) + '</span></li>'; }).join('') + '</ul>'; }
    h += '</div><div><p class="swim-al-dr__h">Pagos <a href="' + esc(DATA.finUrl + '&q=' + encodeURIComponent(s.n)) + '" data-swim-go>Ver en Finanzas →</a></p>';
    if (!s.charges.length) { h += '<p class="swim-muted swim-small" style="margin:0">Sin cargos registrados. Estado de la ficha: ' + payChip(s.pst || 'pendiente') + '</p>'; }
    else { h += '<ul class="swim-al-dr__list">' + s.charges.map(function (c) { var lbl = c.s === 'atrasado' ? DATA.pay : DATA.charge; return '<li><span><b>' + esc(fmonth(c.m)) + '</b> <span class="swim-muted">· ' + esc(c.c) + '</span></span><span class="swim-row"><b>' + esc(fee(c.a)) + '</b>' + payChip(c.s, lbl) + '</span></li>'; }).join('') + '</ul>'; }
    h += '</div></div>';
    if (DATA.canEdit || DATA.canDelete) {
      h += '<div class="swim-al-dr__foot">'
        + (DATA.canDelete ? '<button type="button" class="swim-btn swim-btn--ghost" style="color:var(--sw-r-600)" data-al-del="' + sid + '"><?php echo swim_icon('trash'); ?>Dar de baja</button>' : '')
        + (DATA.canEdit ? '<button type="button" class="swim-btn swim-btn--blue" data-al-edit="' + sid + '"><?php echo swim_icon('edit'); ?>Editar</button>' : '') + '</div>';
    }
    $('[data-al-drawer]').innerHTML = h;
    UI.openModal('al-drawer');
  }

  // ── Alta / edición ──
  var form = $('[data-al-form]');
  function openForm(sid) {
    if (!form) return;
    var s = sid ? S[sid] : null;
    form.reset();
    var cbox = $('[data-al-cats]', form); if (cbox) { cbox.classList.add('hidden'); var ct = $('[data-al-cats-toggle]', form); if (ct) ct.setAttribute('aria-expanded', 'false'); }
    form.elements.student_id.value = s ? s.id : '';
    $('[data-al-form-title]').textContent = s ? 'Editar alumno · ' + s.n : 'Nuevo alumno';
    $('[data-al-form-hint]').classList.toggle('hidden', !!s);
    var lockContacts = !!s && !DATA.canSensitive;
    $('[data-al-contact]').classList.toggle('hidden', lockContacts);
    $('[data-al-contact-lock]').classList.toggle('hidden', !lockContacts);
    if (s) {
      form.elements.first_name.value = s.fn; form.elements.last_name.value = s.ln;
      form.elements.birth_date.value = s.bd || '';
      if (s.exp && DATA.exp[s.exp]) form.elements.experience_level.value = s.exp;
      form.elements.category.value = DATA.cats[s.cat] ? s.cat : '';
      $$('input[name="days[]"]', form).forEach(function (i) { i.checked = s.days.indexOf(i.value) >= 0; });
      form.elements.time_start.value = s.ts || ''; form.elements.time_end.value = s.te || '';
      var c = s.contacts[0];
      if (c) { form.elements.tutor.value = c.n || ''; form.elements.phone.value = c.p || ''; form.elements.email.value = c.e || ''; }
      form.elements.monthly_fee.value = s.fee > 0 ? String(s.fee / 100).replace('.', ',') : '';
      form.elements.payment_status.value = ['pagado', 'pendiente', 'fallido', 'validacion'].indexOf(s.pst) >= 0 ? s.pst : 'pendiente';
      if (form.elements.special_need) form.elements.special_need.value = s.need || '';
    }
    UI.openModal('al-form');
  }
  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var el = form.elements;
      if (!el.first_name.value.trim() || !el.last_name.value.trim()) { UI.toast('Nombre y apellidos son obligatorios.', 'error'); return; }
      if (!form.elements.category.value) { UI.toast('Elige la categoría.', 'error'); form.elements.category.focus(); return; }
      var editing = !!el.student_id.value, sendContact = !editing || DATA.canSensitive;
      if (sendContact && !el.phone.value.trim()) { UI.toast('El teléfono de contacto es obligatorio.', 'error'); el.phone.focus(); return; }
      var fd = new FormData(form);
      if (!sendContact) { fd.delete('phone'); fd.delete('email'); fd.delete('tutor'); }
      var btn = $('[data-al-submit]'); btn.disabled = true;
      UI.post('natacion_alumnos', 'alumnos_student_save', fd, { period_id: DATA.periodId || '' }).then(function (r) {
        btn.disabled = false;
        if (r && r.ok) { UI.closeModal('al-form'); }
        UI.handle(r);
      });
    });
  }

  // ── Categorías: crear, modificar y borrar desde el alta del alumno ──
  var catsDirty = false;
  var CAT_PALETTE = ['#0ea5e9', '#6366f1', '#14b8a6', '#f59e0b', '#ef4444', '#a855f7', '#22c55e', '#ec4899', '#64748b'];
  function catText(hex) {
    var m = /^#([0-9a-f]{6})$/i.exec(hex || ''); if (!m) return '#334155';
    var n = parseInt(m[1], 16), f = function (v) { return Math.round(v * 0.55 + 0x1f * 0.45); };
    var h = function (v) { return ('0' + v.toString(16)).slice(-2); };
    return '#' + h(f(n >> 16 & 255)) + h(f(n >> 8 & 255)) + h(f(n & 255));
  }
  function renderCats() {
    var pick = $('[data-al-cat-pick]', form); if (!pick) return;
    var sel = pick.value || '';
    var codes = Object.keys(DATA.cats);
    pick.innerHTML = '<option value="">Elige la categoría…</option>' + codes.map(function (code) {
      return '<option value="' + esc(code) + '"' + (code === sel ? ' selected' : '') + '>' + esc(DATA.cats[code].l) + '</option>';
    }).join('');
    var f = $('[data-al-cat-filter]');
    if (f) {
      var fv = f.value;
      f.innerHTML = '<option value="">Todos los niveles</option>' + codes.map(function (code) { return '<option value="' + esc(code) + '">' + esc(DATA.cats[code].l) + '</option>'; }).join('');
      f.value = DATA.cats[fv] ? fv : '';
    }
    var list = $('[data-al-cats-list]', form); if (!list) return;
    list.innerHTML = codes.length ? codes.map(function (code) {
      var c = DATA.cats[code], color = /^#[0-9a-f]{6}$/i.test(c.c) ? c.c : '#64748b';
      return '<div class="swim-al-cats__row" data-al-cat-row="' + esc(code) + '">'
        + '<input type="color" class="swim-al-cats__color" value="' + esc(color) + '" data-al-cat-color aria-label="Color de ' + esc(c.l) + '">'
        + '<input type="text" class="' + esc(DATA.fieldSm) + '" maxlength="60" value="' + esc(c.l) + '" data-al-cat-label aria-label="Nombre de la categoría">'
        + '<button type="button" class="swim-btn swim-btn--soft swim-btn--sm swim-btn--icon" data-al-cat-save="' + esc(code) + '" title="Guardar cambios" aria-label="Guardar ' + esc(c.l) + '"><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?></button>'
        + '<button type="button" class="swim-btn swim-btn--ghost swim-btn--sm swim-btn--icon" data-al-cat-del="' + esc(code) + '" title="Borrar categoría" aria-label="Borrar ' + esc(c.l) + '"><?php echo swim_icon('trash', 'swim-ico swim-ico--sm'); ?></button>'
        + '</div>';
    }).join('') : '<p class="swim-al-cats__empty">No hay categorías todavía.</p>';
    var nc = $('[data-al-cat-newcolor]', form); if (nc) nc.value = CAT_PALETTE[codes.length % CAT_PALETTE.length];
  }
  function catSave(code, label, color, btn) {
    label = (label || '').trim();
    if (!label) { UI.toast('Pon un nombre a la categoría.', 'error'); return; }
    if (btn) btn.disabled = true;
    var data = { label: label, color_dot: color, color_text: catText(color) };
    if (code) data.code = code;
    UI.post('natacion_alumnos', 'alumnos_category_save', data).then(function (r) {
      if (btn) btn.disabled = false;
      UI.handle(r, { reload: false });
      if (!r || !r.ok) return;
      var k = r.code || code;
      DATA.cats[k] = { l: label, c: data.color_dot, t: data.color_text };
      catsDirty = true;
      if (!code) { var nl = $('[data-al-cat-newlabel]', form); if (nl) nl.value = ''; }
      renderCats();
      if (!code) { form.elements.category.value = k; }
    });
  }
  function catDelete(code) {
    var c = DATA.cats[code]; if (!c) return;
    UI.confirm('Se borrará la categoría «' + c.l + '». Las franjas que la tuvieran quedan sin categoría. Si tiene alumnos activos no se podrá borrar.', { title: '¿Borrar la categoría?', tone: 'danger', accept: 'Borrar' }).then(function (ok) {
      if (!ok) return;
      UI.post('natacion_alumnos', 'alumnos_category_delete', { code: code }).then(function (r) {
        UI.handle(r, { reload: false });
        if (!r || !r.ok) return;
        delete DATA.cats[code]; catsDirty = true; renderCats();
      });
    });
  }
  if (form && $('[data-al-cats]', form)) {
    renderCats();
    form.addEventListener('click', function (e) {
      var t;
      if ((t = e.target.closest('[data-al-cats-toggle]'))) {
        var box = $('[data-al-cats]', form), open = box.classList.contains('hidden');
        box.classList.toggle('hidden', !open); t.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { var nl = $('[data-al-cat-newlabel]', form); if (nl) nl.focus(); }
        return;
      }
      if ((t = e.target.closest('[data-al-cat-add]'))) { catSave('', ($('[data-al-cat-newlabel]', form) || {}).value, ($('[data-al-cat-newcolor]', form) || {}).value, t); return; }
      if ((t = e.target.closest('[data-al-cat-save]'))) { var row = t.closest('[data-al-cat-row]'); catSave(t.getAttribute('data-al-cat-save'), $('[data-al-cat-label]', row).value, $('[data-al-cat-color]', row).value, t); return; }
      if ((t = e.target.closest('[data-al-cat-del]'))) { catDelete(t.getAttribute('data-al-cat-del')); return; }
    });
    // Intro en los campos de categoría guarda esa categoría y NO envía el alta del alumno.
    form.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      if (e.target.matches('[data-al-cat-newlabel]')) { e.preventDefault(); $('[data-al-cat-add]', form).click(); }
      else if (e.target.matches('[data-al-cat-label]')) { e.preventDefault(); $('[data-al-cat-save]', e.target.closest('[data-al-cat-row]')).click(); }
    });
    // Si se cierra el alta sin guardar tras tocar categorías, se recarga para que la tabla muestre los nombres nuevos.
    form.addEventListener('click', function (e) { if (catsDirty && e.target.closest('[data-swim-close]')) { catsDirty = false; setTimeout(function () { UI.reload(); }, 50); } });
  }

  function del(sid) {
    var s = S[sid]; if (!s) return;
    UI.confirm('Se dará de baja a ' + s.n + ': sale del horario curso desde hoy y de la bandeja del cribado. El historial (asistencias y pagos) se conserva.', { title: '¿Dar de baja al alumno?', tone: 'danger', accept: 'Dar de baja' }).then(function (ok) {
      if (!ok) return;
      UI.post('natacion_alumnos', 'alumnos_student_delete', { student_id: sid }).then(function (r) {
        if (!r || !r.ok) { UI.handle(r); return; }
        UI.closeModal('al-drawer'); UI.handle(r, { reload: false });
        // Recarga sin ?student_id (la ficha de un alumno de baja ya no se abre).
        var u = (root.getAttribute('data-swim-url') || '').replace(/([?&])student_id=\d+(&|$)/, '$1').replace(/[?&]$/, '');
        UI.go(u + (u.indexOf('?') >= 0 ? '&' : '?') + '_swim=' + Date.now(), false);
      });
    });
  }

  // ── CSV (en el navegador, con lo que el usuario puede ver) ──
  function csv() {
    var head = ['Código', 'Nombre', 'Apellidos', 'Edad', 'Nivel', 'Padre/Tutor', 'Teléfono', 'Email', 'Profesor', 'Estado de pago', 'Mensualidad (€)', 'Días', 'Hora'];
    var lines = [head];
    matches().forEach(function (r) {
      var s = S[r.getAttribute('data-al-row')]; if (!s) return;
      var c = s.contacts[0] || {};
      lines.push([s.code, s.fn, s.ln, s.age, (DATA.cats[s.cat] || {}).l || s.cat, DATA.canSensitive ? (c.n || '') : 'Restringido', DATA.canSensitive ? (c.p || '') : 'Restringido', DATA.canSensitive ? (c.e || '') : 'Restringido', s.teachers, DATA.pay[s.pay] || s.pay, s.fee ? (s.fee / 100).toFixed(2).replace('.', ',') : '', s.days, s.ts ? s.ts + (s.te ? '-' + s.te : '') : '']);
    });
    var txt = '﻿' + lines.map(function (l) { return l.map(function (v) { v = String(v == null ? '' : v); if (/^[=+\-@]/.test(v)) v = "'" + v; return /[";\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(';'); }).join('\r\n');
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([txt], { type: 'text/csv;charset=utf-8' }));
    var d = new Date(), pad = function (n) { return (n < 10 ? '0' : '') + n; };
    a.download = 'alumnos_' + d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + '.csv'; document.body.appendChild(a); a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }

  root.addEventListener('click', function (e) {
    var t;
    if ((t = e.target.closest('[data-al-page]'))) { page += +t.getAttribute('data-al-page'); render(); var sc = $('.swim-al-card'); if (sc && sc.scrollIntoView) sc.scrollIntoView({ block: 'start', behavior: 'smooth' }); return; }
    if ((t = e.target.closest('[data-al-new]'))) { openForm(null); return; }
    if ((t = e.target.closest('[data-al-csv]'))) { csv(); return; }
    if ((t = e.target.closest('[data-al-edit]'))) { var id = t.getAttribute('data-al-edit'); UI.closeModal('al-drawer'); openForm(id); return; }
    if ((t = e.target.closest('[data-al-del]'))) { del(t.getAttribute('data-al-del')); return; }
    if ((t = e.target.closest('[data-al-row]'))) { if (e.target.closest('a,button')) return; openDrawer(t.getAttribute('data-al-row')); }
  });
  // Enlace directo desde otras vistas: ?student_id=N abre la ficha (y ?q= ya prefiltra la tabla).
  if (DATA.openId) {
    if (S[DATA.openId]) { setTimeout(function () { openDrawer(String(DATA.openId)); }, 60); }
    else { UI.toast('Ese alumno no está activo (dado de baja o inexistente).', 'error'); }
  }
  root.addEventListener('keydown', function (e) {
    var t = e.target.closest && e.target.closest('[data-al-row]');
    if (t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openDrawer(t.getAttribute('data-al-row')); }
  });
})();
</script>
</div>
