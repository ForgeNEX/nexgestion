<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/apoyo.php
// LISTADO DE PROPUESTA Y CONTROL DE CLASES DE APOYO: propuestas (PROP-xx) con su categoría, objetivo,
// tutor y alumnos; cada alumno se reasigna a un hueco libre del horario de uso diario (ausencias avisadas
// o plazas libres) de la fecha elegida.

declare(strict_types=1);

/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/diario_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canSensitive = swim_can_sensitive($gestor_modulos ?? null, $groupId);
$canCreate = swim_can('natacion_apoyo.crear', $gestor_modulos ?? null, $groupId);
$canEdit = swim_can('natacion_apoyo.editar', $gestor_modulos ?? null, $groupId);

$today = swim_today();
$spotDate = swim_valid_date((string) ($_GET['spot_date'] ?? '')) ?? $today;
// Estados como en el prototipo Playoff (las claves son las de swimd_proposal_statuses()).
$statusLabels = array_merge(swimd_proposal_statuses(), ['pendiente' => 'Pendiente Aprobación', 'en_revision' => 'En Revisión', 'aprobada' => 'Aprobada & Activa']);
$tab = (string) ($_GET['tab'] ?? '');
if (!isset($statusLabels[$tab])) {
    $tab = '';
}
$openId = (int) ($_GET['open'] ?? 0);
$openStudent = (int) ($_GET['student'] ?? 0);

$proposals = [];
$studentsByProposal = [];
$briefs = [];
$allStudents = [];
$users = [];
$teachers = [];
$categories = [];
$spots = [];
$spotReason = null;
$period = null;
$loadError = false;
try {
    $period = swim_period_for_date($pdo, $today) ?? swim_selected_period($pdo);
    $categories = swim_categories($pdo, $period ? (int) $period['id'] : null);
    $rows = $pdo->query('SELECT p.*, u.name AS tutor_name FROM mod_swim_support_proposals p LEFT JOIN users u ON u.id = p.tutor_user_id ORDER BY p.id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
        $proposals[(int) $row['id']] = [
            'id' => (int) $row['id'],
            'code' => (string) $row['code'],
            'title' => (string) $row['title'],
            'cat' => (string) ($row['category_code'] ?? ''),
            'objective' => (string) ($row['objective'] ?? ''),
            'tutor_id' => $row['tutor_user_id'] !== null ? (int) $row['tutor_user_id'] : null,
            'tutor' => (string) ($row['tutor_name'] ?? ''),
            'status' => (string) $row['status'],
            'notes' => (string) ($row['notes'] ?? ''),
            'students' => [],
        ];
    }
    $ss = $pdo->query('SELECT ss.proposal_id, ss.student_id, ss.status, ss.assigned_date, ss.assigned_slot_id, cs.start_time, cs.end_time, cs.teacher_user_id, tu.name AS teacher_name FROM mod_swim_support_students ss LEFT JOIN mod_swim_course_slots cs ON cs.id = ss.assigned_slot_id LEFT JOIN users tu ON tu.id = cs.teacher_user_id ORDER BY ss.id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $ids = [];
    foreach ($ss as $row) {
        $pid = (int) $row['proposal_id'];
        if (!isset($proposals[$pid])) {
            continue;
        }
        $ids[] = (int) $row['student_id'];
        $proposals[$pid]['students'][] = [
            'id' => (int) $row['student_id'],
            'status' => (string) $row['status'],
            'date' => $row['assigned_date'] ? (string) $row['assigned_date'] : null,
            'slot' => $row['assigned_slot_id'] !== null ? (int) $row['assigned_slot_id'] : null,
            'teacher' => (string) ($row['teacher_name'] ?? ''),
            'start' => (string) ($row['start_time'] ?? ''),
            'end' => (string) ($row['end_time'] ?? ''),
        ];
    }
    $briefs = swim_students_brief($pdo, $ids, $canSensitive);
    if ($canCreate || $canEdit) {
        foreach ($pdo->query('SELECT id, first_name, last_name, category, student_code FROM mod_swim_students WHERE is_active = 1 ORDER BY first_name, last_name')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $allStudents[] = ['id' => (int) $row['id'], 'n' => trim((string) $row['first_name'] . ' ' . (string) $row['last_name']), 'c' => (string) ($row['student_code'] ?: ('STU-' . (1000 + (int) $row['id']))), 'cat' => (string) $row['category']];
        }
        foreach ($pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $users[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }
    }
    if ($period) {
        foreach (swim_period_teachers($pdo, (int) $period['id']) as $t) {
            $teachers[$t['user_id']] = ['id' => $t['user_id'], 'name' => $t['name'], 'color' => $t['color'], 'specs' => $t['specialties']];
        }
    }
    $projection = swim_day_projection($pdo, $spotDate);
    $spotReason = swimd_non_lective_reason($projection);
    if ($spotReason === null) {
        foreach ($projection['teachers'] as $col) {
            if ($col['absent']) {
                continue;
            }
            foreach ($col['slots'] as $slot) {
                if ((int) $slot['free'] <= 0) {
                    continue;
                }
                $freed = [];
                foreach ($slot['regular'] as $r) {
                    if ($r['status'] === 'avisada') {
                        $freed[] = (int) $r['student_id'];
                    }
                }
                $spots[] = ['slot' => (int) $slot['id'], 'tid' => $col['teacher']['user_id'], 'teacher' => $col['teacher']['name'], 'color' => $col['teacher']['color'], 'specs' => $col['teacher']['specialties'],
                    'start' => $slot['start_time'], 'end' => $slot['end_time'], 'cat' => $slot['category_code'], 'free' => (int) $slot['free'], 'freed' => count($freed),
                    'in' => array_merge(array_map(static fn($r) => (int) $r['student_id'], $slot['regular']), array_map(static fn($x) => (int) $x['student_id'], $slot['extras']))];
            }
        }
        usort($spots, static fn($a, $b) => [$b['freed'] > 0 ? 1 : 0, $a['start'], $a['teacher']] <=> [$a['freed'] > 0 ? 1 : 0, $b['start'], $b['teacher']]);
    }
} catch (Throwable $e) {
    $loadError = true;
    error_log('escuela_natacion apoyo: ' . $e->getMessage());
}

$counts = array_fill_keys(array_keys($statusLabels), 0);
foreach ($proposals as $p) {
    if (isset($counts[$p['status']])) {
        $counts[$p['status']]++;
    }
}
$badge = ['pendiente' => 'amber', 'en_revision' => 'blue', 'aprobada' => 'emerald', 'asignada' => 'indigo', 'realizada' => 'dark', 'cancelada' => 'rose'];
$selfUrl = swim_view_url('natacion_apoyo', ['tab' => $tab, 'spot_date' => $spotDate !== $today ? $spotDate : null]);
$studentName = static fn(int $id): string => $briefs[$id]['name'] ?? ('Alumno #' . $id);
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="apoyo" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>

  <div class="swim-card swim-ap-head">
    <div class="swim-grow">
      <div class="swim-row swim-wrap">
        <h2 class="swim-ap-h2">Listado de Propuestas y Control de Clases de Apoyo</h2>
        <span class="swim-ap-reg"><?php echo count($proposals); ?> Registradas</span>
      </div>
      <p class="swim-ap-sub">Reasigna alumnos a clases de apoyo en los huecos disponibles por no asistencias avisadas.</p>
    </div>
    <?php if ($canCreate): ?>
    <button type="button" class="swim-btn swim-btn--emerald swim-ap-new" data-ap-new><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Crear Nueva Propuesta</button>
    <?php endif; ?>
  </div>

  <div class="swim-ap-bar swim-noprint">
    <div class="swim-ap-filters" role="tablist" aria-label="Filtrar por estado">
      <button type="button" class="swim-ap-f<?php echo $tab === '' ? ' is-active' : ''; ?>" data-ap-filter="" role="tab" aria-selected="<?php echo $tab === '' ? 'true' : 'false'; ?>">Todas <span><?php echo count($proposals); ?></span></button>
      <?php foreach ($statusLabels as $code => $label): ?>
      <button type="button" class="swim-ap-f<?php echo $tab === $code ? ' is-active' : ''; ?>" data-ap-filter="<?php echo s($code); ?>" data-tone="<?php echo s($badge[$code]); ?>" role="tab" aria-selected="<?php echo $tab === $code ? 'true' : 'false'; ?>"><?php echo s($label); ?> <span><?php echo (int) $counts[$code]; ?></span></button>
      <?php endforeach; ?>
    </div>
    <input type="search" class="<?php echo s(swim_field_classes('text', 'sm')); ?> swim-ap-q" placeholder="Buscar propuesta, alumno o tutor…" data-ap-q aria-label="Buscar propuesta">
  </div>

<?php if ($loadError): ?>
  <div class="swim-empty">No se pudieron cargar las propuestas de apoyo. Inténtalo de nuevo en unos segundos.</div>
<?php elseif ($proposals === []): ?>
  <div class="swim-empty swim-ap-empty">
    <div class="swim-ap-empty__ico"><?php echo swim_icon('hand', 'swim-ico swim-ico--xl'); ?></div>
    <b>Aún no hay propuestas de apoyo.</b><br>
    Crea una propuesta con sus alumnos y reasígnalos a los huecos que dejan las ausencias avisadas en el <a <?php echo swim_nav_attrs(swim_view_url('natacion_horario_diario')); ?>>Horario de uso diario</a>.
    <?php if ($canCreate): ?><div style="margin-top:12px"><button type="button" class="swim-btn swim-btn--emerald swim-btn--sm" data-ap-new><?php echo swim_icon('plus', 'swim-ico swim-ico--sm'); ?> Crear Nueva Propuesta</button></div><?php endif; ?>
  </div>
<?php else: ?>
  <div class="swim-ap-grid" data-ap-grid>
    <?php foreach ($proposals as $p):
        $total = count($p['students']);
        $assigned = count(array_filter($p['students'], static fn($x) => $x['status'] !== 'pendiente'));
        $search = mb_strtolower($p['code'] . ' ' . $p['title'] . ' ' . $p['objective'] . ' ' . $p['tutor'] . ' ' . swim_category_label($categories, $p['cat']) . ' ' . implode(' ', array_map(static fn($x) => $studentName($x['id']), $p['students'])), 'UTF-8');
        ?>
    <article class="swim-ap-card" data-ap-card="<?php echo $p['id']; ?>" data-status="<?php echo s($p['status']); ?>" data-search="<?php echo s($search); ?>"<?php echo $tab !== '' && $tab !== $p['status'] ? ' hidden' : ''; ?>>
      <div>
        <div class="swim-ap-card__top">
          <span class="swim-ap-st swim-ap-st--<?php echo s($badge[$p['status']] ?? 'dark'); ?>"><?php echo s($statusLabels[$p['status']] ?? $p['status']); ?></span>
          <span class="swim-ap-code"><?php echo s($p['code']); ?></span>
        </div>
        <h3 class="swim-ap-title"><?php echo s($p['title']); ?></h3>
        <p class="swim-ap-meta">Categoría: <?php echo swim_category_chip($categories, $p['cat']); ?></p>
        <?php if ($p['objective'] !== ''): ?><p class="swim-ap-meta">Objetivo: <strong><?php echo s($p['objective']); ?></strong></p><?php endif; ?>
        <div class="swim-ap-card__info">
          <p><?php echo swim_icon('graduation', 'swim-ico swim-ico--sm'); ?> Alumnos: <strong><?php echo $assigned; ?> Asignado<?php echo $assigned === 1 ? '' : 's'; ?></strong> / <?php echo $total; ?></p>
          <div class="swim-ap-prog" aria-hidden="true"><span style="width:<?php echo $total > 0 ? (int) round(100 * $assigned / $total) : 0; ?>%"></span></div>
          <p><?php echo swim_icon('user', 'swim-ico swim-ico--sm'); ?> <?php echo $p['tutor'] !== '' ? s($p['tutor']) : '<span class="swim-muted">Sin tutor asignado</span>'; ?></p>
        </div>
      </div>
      <div class="swim-ap-card__btns">
        <button type="button" class="swim-ap-btn-soft" data-ap-details="<?php echo $p['id']; ?>">Detalles</button>
        <?php if ($canEdit && $p['status'] === 'pendiente'): ?>
        <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm" data-ap-quick="en_revision" data-ap-id="<?php echo $p['id']; ?>">Iniciar revisión</button>
        <?php endif; ?>
        <?php if ($canEdit && in_array($p['status'], ['pendiente', 'en_revision'], true)): ?>
        <button type="button" class="swim-btn swim-btn--blue swim-btn--sm" data-ap-quick="aprobada" data-ap-id="<?php echo $p['id']; ?>">Aprobar</button>
        <?php endif; ?>
        <?php if ($canEdit && !in_array($p['status'], ['cancelada', 'realizada'], true)): ?>
        <button type="button" class="swim-btn swim-btn--emerald swim-btn--sm" data-ap-reassign="<?php echo $p['id']; ?>"<?php echo $total - $assigned === 0 ? ' title="Todos sus alumnos tienen hueco asignado"' : ''; ?>>Reasignar</button>
        <?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <div class="swim-empty hidden" data-ap-none>Ninguna propuesta coincide con el filtro.</div>
<?php endif; ?>

  <!-- Modal: crear / editar propuesta -->
  <div class="swim-modal hidden" data-swim-modal="ap-form" role="dialog" aria-modal="true" aria-labelledby="ap-form-title">
    <div class="swim-modal__box swim-modal__box--lg">
      <div class="swim-modal__head">
        <h3 class="swim-modal__title" id="ap-form-title" data-ap-form-title>Nueva Propuesta de Clase de Apoyo</h3>
        <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
      </div>
      <div class="swim-modal__body">
        <form hx-boost="false" class="swim-form" data-ap-form autocomplete="off">
          <input type="hidden" name="id" value="">
          <div>
            <label class="<?php echo s(swim_label_classes()); ?>" for="ap-title">Título de la propuesta</label>
            <input type="text" id="ap-title" name="title" maxlength="160" required class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="Ej: Refuerzo de crol">
          </div>
          <div class="swim-form swim-form-2">
            <div>
              <label class="<?php echo s(swim_label_classes()); ?>" for="ap-cat">Categoría</label>
              <select id="ap-cat" name="category_code" required class="<?php echo s(swim_field_classes('select', 'sm')); ?>">
                <?php foreach ($categories as $code => $cat): ?><option value="<?php echo s($code); ?>"><?php echo s($cat['label']); ?></option><?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="<?php echo s(swim_label_classes()); ?>" for="ap-obj">Objetivo</label>
              <input type="text" id="ap-obj" name="objective" maxlength="160" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="Ej: Técnica de crol, recuperación…">
            </div>
          </div>
          <div>
            <label class="<?php echo s(swim_label_classes()); ?>" for="ap-tutor">Tutor (profesor)</label>
            <select id="ap-tutor" name="tutor_user_id" class="<?php echo s(swim_field_classes('select', 'sm')); ?>" data-ap-tutor></select>
          </div>
          <div>
            <label class="<?php echo s(swim_label_classes()); ?>" for="ap-notes">Notas</label>
            <textarea id="ap-notes" name="notes" maxlength="1000" rows="2" class="<?php echo s(swim_field_classes('textarea', 'sm')); ?>" placeholder="Motivo, evaluación, observaciones…"></textarea>
          </div>
          <div>
            <div class="swim-between swim-row"><label class="<?php echo s(swim_label_classes()); ?>" for="ap-sq">Alumnos</label><span class="swim-xs swim-muted" data-ap-selcount>0 seleccionados</span></div>
            <div class="swim-ap-chips" data-ap-chips></div>
            <input type="search" id="ap-sq" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" placeholder="Buscar alumno de la categoría por nombre o código…" data-ap-sq>
            <div class="swim-ap-pick" data-ap-pick role="listbox" aria-multiselectable="true" aria-label="Alumnos de la categoría"></div>
          </div>
        </form>
      </div>
      <div class="swim-modal__foot">
        <button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button>
        <button type="button" class="swim-btn swim-btn--emerald" data-ap-save><?php echo swim_icon('check', 'swim-ico swim-ico--sm'); ?> Guardar Propuesta</button>
      </div>
    </div>
  </div>

  <!-- Modal: detalles de la propuesta -->
  <div class="swim-modal hidden" data-swim-modal="ap-details" role="dialog" aria-modal="true" aria-labelledby="ap-det-title">
    <div class="swim-modal__box swim-modal__box--lg">
      <div class="swim-modal__head">
        <div><div class="swim-row"><span class="swim-ap-code" data-ap-det-code></span><span data-ap-det-badge></span></div><h3 class="swim-modal__title" id="ap-det-title" data-ap-det-title></h3></div>
        <button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button>
      </div>
      <div class="swim-modal__body" data-ap-det-body></div>
      <div class="swim-modal__foot">
        <?php if ($canCreate): ?><button type="button" class="swim-btn swim-btn--ghost" data-ap-edit><?php echo swim_icon('edit', 'swim-ico swim-ico--sm'); ?> Editar propuesta</button><?php endif; ?>
        <button type="button" class="swim-btn swim-btn--soft" data-swim-close>Cerrar</button>
      </div>
    </div>
  </div>

<style>
[data-swim-view="apoyo"] .swim-ap-head{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:24px;margin-bottom:16px}
[data-swim-view="apoyo"] .swim-ap-h2{font-size:20px;font-weight:800;color:var(--s900);margin:0}
[data-swim-view="apoyo"] .swim-ap-reg{background:var(--e100);color:var(--sw-g-800);font-size:12px;font-weight:800;padding:2px 10px;border-radius:999px;white-space:nowrap}
[data-swim-view="apoyo"] .swim-ap-sub{font-size:12px;color:var(--s500);margin:4px 0 0}
[data-swim-view="apoyo"] .swim-ap-new{height:36px;font-size:12px}
[data-swim-view="apoyo"] .swim-ap-bar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}
[data-swim-view="apoyo"] .swim-ap-filters{display:flex;gap:6px;flex-wrap:wrap}
[data-swim-view="apoyo"] .swim-ap-f{border:1px solid var(--s200);background:var(--sw-card);color:var(--s600);font-size:12px;font-weight:700;padding:6px 12px;border-radius:12px;cursor:pointer;display:inline-flex;align-items:center;gap:6px;font-family:inherit}
[data-swim-view="apoyo"] .swim-ap-f span{font-size:10px;font-weight:800;background:var(--s100);color:var(--s600);border-radius:999px;padding:0 7px}
[data-swim-view="apoyo"] .swim-ap-f:hover{background:var(--s50)}
[data-swim-view="apoyo"] .swim-ap-f.is-active{background:var(--s800);border-color:var(--s800);color:var(--sw-on);box-shadow:0 1px 3px color-mix(in srgb,var(--sw-n-900) 20%,transparent)}
[data-swim-view="apoyo"] .swim-ap-f.is-active span{background:color-mix(in srgb,var(--sw-card) 20%,transparent);color:var(--sw-on)}
[data-swim-view="apoyo"] .swim-ap-q{max-width:280px}
[data-swim-view="apoyo"] .swim-ap-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px}
[data-swim-view="apoyo"] .swim-ap-card{background:var(--sw-card);border:1px solid var(--s200);border-radius:16px;box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 5%,transparent);padding:20px;display:flex;flex-direction:column;justify-content:space-between;transition:border-color .15s,box-shadow .15s}
[data-swim-view="apoyo"] .swim-ap-card:hover{border-color:var(--e500);box-shadow:0 6px 18px color-mix(in srgb,var(--sw-n-900) 8%,transparent)}
[data-swim-view="apoyo"] .swim-ap-card[hidden]{display:none}
[data-swim-view="apoyo"] .swim-ap-card__top{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
[data-swim-view="apoyo"] .swim-ap-st{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;padding:2px 8px;border-radius:5px}
[data-swim-view="apoyo"] .swim-ap-st--amber{background:var(--a100);color:var(--sw-y-700)}
[data-swim-view="apoyo"] .swim-ap-st--blue{background:var(--b100);color:var(--sw-a-800)}
[data-swim-view="apoyo"] .swim-ap-st--emerald{background:var(--e100);color:var(--sw-g-800)}
[data-swim-view="apoyo"] .swim-ap-st--indigo{background:var(--i100);color:var(--sw-a-900)}
[data-swim-view="apoyo"] .swim-ap-st--dark{background:var(--s800);color:var(--sw-on)}
[data-swim-view="apoyo"] .swim-ap-st--rose{background:var(--r100);color:var(--r700)}
[data-swim-view="apoyo"] .swim-ap-code{font-size:12px;font-weight:800;color:var(--s400)}
[data-swim-view="apoyo"] .swim-ap-title{font-size:14px;font-weight:800;color:var(--s800);margin:0}
[data-swim-view="apoyo"] .swim-ap-meta{font-size:12px;color:var(--s500);margin:5px 0 0;display:flex;align-items:center;gap:6px;flex-wrap:wrap}
[data-swim-view="apoyo"] .swim-ap-meta strong{color:var(--s700)}
[data-swim-view="apoyo"] .swim-ap-card__info{margin-top:16px;padding-top:12px;border-top:1px solid var(--s100);font-size:12px;color:var(--s600)}
[data-swim-view="apoyo"] .swim-ap-card__info p{margin:0 0 5px;display:flex;align-items:center;gap:6px}
[data-swim-view="apoyo"] .swim-ap-card__info .swim-ico{color:var(--s400)}
[data-swim-view="apoyo"] .swim-ap-card__info strong{color:var(--s800)}
[data-swim-view="apoyo"] .swim-ap-prog{height:5px;background:var(--s100);border-radius:999px;overflow:hidden;margin:0 0 7px}
[data-swim-view="apoyo"] .swim-ap-prog span{display:block;height:100%;background:var(--e500);border-radius:999px}
[data-swim-view="apoyo"] .swim-ap-card__btns{margin-top:18px;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
[data-swim-view="apoyo"] .swim-ap-approve-note{margin:0 0 10px;padding:8px 12px;border-radius:10px;background:var(--sw-y-50);border:1px dashed var(--sw-y-400);color:var(--sw-y-700);font-size:12px}
[data-swim-view="apoyo"] .swim-ap-btn-soft{flex:1 1 auto;height:30px;border:0;border-radius:10px;background:var(--s100);color:var(--s700);font-size:12px;font-weight:600;cursor:pointer;font-family:inherit}
[data-swim-view="apoyo"] .swim-ap-btn-soft:hover{background:var(--s200)}
[data-swim-view="apoyo"] .swim-ap-empty{background:var(--sw-card);padding:40px 20px}
[data-swim-view="apoyo"] .swim-ap-empty__ico{width:48px;height:48px;border-radius:14px;background:var(--e100);color:var(--e700);display:grid;place-items:center;margin:0 auto 10px}
[data-swim-view="apoyo"] .swim-ap-chips{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px}
[data-swim-view="apoyo"] .swim-ap-chip{display:inline-flex;align-items:center;gap:4px;background:var(--e50);border:1px solid var(--sw-g-200);color:var(--sw-g-800);font-size:11px;font-weight:700;border-radius:999px;padding:2px 4px 2px 9px}
[data-swim-view="apoyo"] .swim-ap-chip button{border:0;background:transparent;color:inherit;cursor:pointer;font-size:13px;line-height:1;padding:0 4px}
[data-swim-view="apoyo"] .swim-ap-pick{margin-top:8px;max-height:220px;overflow:auto;border:1px solid var(--s200);border-radius:12px;padding:4px}
[data-swim-view="apoyo"] .swim-ap-opt{display:flex;align-items:center;gap:10px;padding:6px 8px;border-radius:9px;cursor:pointer;font-size:13px;color:var(--s800)}
[data-swim-view="apoyo"] .swim-ap-opt:hover{background:var(--s50)}
[data-swim-view="apoyo"] .swim-ap-opt input{width:15px;height:15px;accent-color:var(--sw-g-600);flex:none}
[data-swim-view="apoyo"] .swim-ap-opt small{color:var(--s500);font-size:11px}
[data-swim-view="apoyo"] .swim-ap-info{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 18px;font-size:12px;margin-bottom:16px}
[data-swim-view="apoyo"] .swim-ap-info dt{font-size:10px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--s500)}
[data-swim-view="apoyo"] .swim-ap-info dd{margin:2px 0 0;color:var(--s800);font-weight:600}
[data-swim-view="apoyo"] .swim-ap-state{display:flex;align-items:flex-end;gap:8px;flex-wrap:wrap;padding:12px;border-radius:12px;background:var(--s50);border:1px solid var(--s200);margin-bottom:16px}
[data-swim-view="apoyo"] .swim-ap-state>div{flex:1 1 180px}
[data-swim-view="apoyo"] .swim-ap-srow{display:flex;align-items:center;gap:10px;padding:10px 4px;border-bottom:1px solid var(--s100)}
[data-swim-view="apoyo"] .swim-ap-srow:last-child{border-bottom:0}
[data-swim-view="apoyo"] .swim-ap-srow__n{font-size:13px;font-weight:700;color:var(--s800)}
[data-swim-view="apoyo"] .swim-ap-srow__m{font-size:11px;color:var(--s500)}
[data-swim-view="apoyo"] .swim-ap-sst{font-size:11px;font-weight:700;border-radius:8px;padding:3px 8px;white-space:nowrap}
[data-swim-view="apoyo"] .swim-ap-sst.is-pendiente{background:var(--s100);color:var(--s600)}
[data-swim-view="apoyo"] .swim-ap-sst.is-asignado{background:var(--sw-g-50);color:var(--sw-g-800);border:1px solid var(--sw-g-200)}
[data-swim-view="apoyo"] .swim-ap-sst.is-realizado{background:var(--e100);color:var(--sw-g-800)}
[data-swim-view="apoyo"] .swim-ap-assign{margin:4px 0 8px;padding:12px;border-radius:12px;background:var(--e50);border:1px solid var(--sw-g-200)}
[data-swim-view="apoyo"] .swim-ap-assign__h{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap;margin-bottom:10px}
[data-swim-view="apoyo"] .swim-ap-spots{display:flex;flex-direction:column;gap:6px;max-height:240px;overflow:auto}
[data-swim-view="apoyo"] .swim-ap-spot{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:10px;background:var(--sw-card);border:1px solid var(--s200);cursor:pointer;font-size:12px}
[data-swim-view="apoyo"] .swim-ap-spot.is-hueco{background:var(--a50);border-color:var(--sw-y-100)}
[data-swim-view="apoyo"] .swim-ap-spot input{accent-color:var(--sw-g-600)}
[data-swim-view="apoyo"] .swim-ap-spot b{color:var(--s800)}
[data-swim-view="apoyo"] .swim-ap-dot{width:8px;height:8px;border-radius:99px;flex:none}
@media (max-width:1100px){[data-swim-view="apoyo"] .swim-ap-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
[data-swim-view="apoyo"] [data-ap-det-body]{overflow-x:hidden}
@media (max-width:720px){[data-swim-view="apoyo"] .swim-ap-srow{flex-wrap:wrap}[data-swim-view="apoyo"] .swim-ap-srow .swim-grow{flex:1 1 150px}[data-swim-view="apoyo"] .swim-ap-sst{white-space:normal}[data-swim-view="apoyo"] .swim-ap-grid{grid-template-columns:minmax(0,1fr);gap:12px}[data-swim-view="apoyo"] .swim-ap-head{padding:16px}[data-swim-view="apoyo"] .swim-ap-new{width:100%}[data-swim-view="apoyo"] .swim-ap-q{max-width:none}[data-swim-view="apoyo"] .swim-ap-info{grid-template-columns:minmax(0,1fr)}}
</style>
<script data-fragment-script="swim-apoyo">
(function () {
  var root = document.querySelector('[data-swim-view="apoyo"]'); if (!root) return;
  var DATA = <?php echo swim_js([
      'today' => $today,
      'spotDate' => $spotDate,
      'spotReason' => $spotReason,
      'tab' => $tab,
      'open' => $openId,
      'openStudent' => $openStudent,
      'canEdit' => $canEdit,
      'canCreate' => $canCreate,
      'base' => swim_view_url('natacion_apoyo'),
      'proposals' => (object) $proposals,
      'names' => (object) array_map(static fn($b) => ['n' => $b['name'], 'c' => $b['code'], 'cat' => $b['category'], 'ne' => $b['has_special_need'], 'sn' => $b['special_need']], $briefs),
      'students' => $allStudents,
      'users' => $users,
      'teachers' => (object) $teachers,
      'cats' => (object) array_map(static fn($c) => ['l' => $c['label'], 'c' => $c['color_dot'], 't' => $c['color_text']], $categories),
      'statuses' => $statusLabels,
      'badge' => $badge,
      'spots' => $spots,
  ]); ?>;
  var esc = SwimUI.esc, VIEW = 'natacion_apoyo';
  function catChip(code) { var c = DATA.cats[code] || { l: code || 'Sin categoría', c: '#94a3b8', t: '#475569' }; return '<span class="swim-cat" style="--c:' + esc(c.c) + ';--ct:' + esc(c.t) + '"><i></i>' + esc(c.l) + '</span>'; }
  function fmtDate(d) { if (!d) return ''; var p = d.split('-'); var dt = new Date(+p[0], +p[1] - 1, +p[2]); return ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'][dt.getDay()] + ' ' + p[2] + '/' + p[1]; }
  function nameOf(id) { var n = DATA.names[id]; if (n) return n.n; for (var i = 0; i < DATA.students.length; i++) if (DATA.students[i].id === id) return DATA.students[i].n; return 'Alumno #' + id; }
  function urlWith(p) { var q = []; Object.keys(p).forEach(function (k) { if (p[k]) q.push(encodeURIComponent(k) + '=' + encodeURIComponent(p[k])); }); return DATA.base + (q.length ? '&' + q.join('&') : ''); }
  var state = { tab: DATA.tab, q: '' };

  // ── Filtros ──
  function applyFilter() {
    var shown = 0;
    root.querySelectorAll('[data-ap-card]').forEach(function (c) {
      var ok = (!state.tab || c.getAttribute('data-status') === state.tab) && (!state.q || c.getAttribute('data-search').indexOf(state.q) >= 0);
      c.hidden = !ok; if (ok) shown++;
    });
    root.querySelectorAll('[data-ap-filter]').forEach(function (b) { var on = b.getAttribute('data-ap-filter') === state.tab; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    var none = root.querySelector('[data-ap-none]'); if (none) none.classList.toggle('hidden', shown > 0 || !root.querySelector('[data-ap-card]'));
    var r = root; r.setAttribute('data-swim-url', urlWith({ tab: state.tab, spot_date: DATA.spotDate !== DATA.today ? DATA.spotDate : '' }));
  }
  var q = root.querySelector('[data-ap-q]');
  if (q) q.addEventListener('input', SwimUI.debounce(function () { state.q = q.value.toLowerCase().trim(); applyFilter(); }, 150));

  // ── Formulario de propuesta ──
  var form = root.querySelector('[data-ap-form]');
  var sel = {};
  function tutorOptions(cat, current) {
    var h = '<option value="">— Sin tutor —</option>', inT = {};
    var ts = Object.keys(DATA.teachers).map(function (k) { return DATA.teachers[k]; });
    if (ts.length) {
      h += '<optgroup label="Profesores del periodo">';
      ts.forEach(function (t) { inT[t.id] = 1; var ok = !t.specs.length || t.specs.indexOf(cat) >= 0; h += '<option value="' + t.id + '"' + (ok ? '' : ' disabled') + (current === t.id ? ' selected' : '') + '>' + esc(t.name) + (ok ? '' : ' (no da ' + esc((DATA.cats[cat] || {}).l || cat) + ')') + '</option>'; });
      h += '</optgroup>';
    }
    var others = DATA.users.filter(function (u) { return !inT[u.id]; });
    if (others.length) { h += '<optgroup label="Otros usuarios">'; others.forEach(function (u) { h += '<option value="' + u.id + '"' + (current === u.id ? ' selected' : '') + '>' + esc(u.name) + '</option>'; }); h += '</optgroup>'; }
    return h;
  }
  function renderPick() {
    if (!form) return;
    var cat = form.category_code.value, qq = (root.querySelector('[data-ap-sq]').value || '').toLowerCase().trim();
    var list = DATA.students.filter(function (s) { return s.cat === cat && (!qq || s.n.toLowerCase().indexOf(qq) >= 0 || s.c.toLowerCase().indexOf(qq) >= 0); });
    var box = root.querySelector('[data-ap-pick]');
    box.innerHTML = list.length ? list.slice(0, 200).map(function (s) { return '<label class="swim-ap-opt"><input type="checkbox" value="' + s.id + '"' + (sel[s.id] ? ' checked' : '') + ' data-ap-opt><span class="swim-grow">' + esc(s.n) + ' <small>' + esc(s.c) + '</small></span></label>'; }).join('') : '<div class="swim-empty" style="padding:14px">No hay alumnos activos de esta categoría' + (qq ? ' con «' + esc(qq) + '»' : '') + '.</div>';
    var ids = Object.keys(sel);
    root.querySelector('[data-ap-chips]').innerHTML = ids.map(function (id) { return '<span class="swim-ap-chip">' + esc(nameOf(+id)) + '<button type="button" data-ap-unsel="' + id + '" aria-label="Quitar">×</button></span>'; }).join('');
    root.querySelector('[data-ap-selcount]').textContent = ids.length + ' seleccionado' + (ids.length === 1 ? '' : 's');
  }
  function openForm(p) {
    if (!form) return;
    form.reset(); sel = {};
    form.id.value = p ? p.id : '';
    root.querySelector('[data-ap-form-title]').textContent = p ? 'Editar ' + p.code + ' · ' + p.title : 'Nueva Propuesta de Clase de Apoyo';
    if (p) { form.title.value = p.title; form.category_code.value = p.cat; form.objective.value = p.objective; form.notes.value = p.notes; p.students.forEach(function (s) { sel[s.id] = s.status; }); }
    form.tutor_user_id.innerHTML = tutorOptions(form.category_code.value, p ? p.tutor_id : null);
    root.querySelector('[data-ap-sq]').value = '';
    renderPick();
    SwimUI.openModal('ap-form');
  }
  if (form) {
    form.category_code.addEventListener('change', function () {
      var cat = form.category_code.value, cur = +form.tutor_user_id.value || null;
      Object.keys(sel).forEach(function (id) { var s = DATA.students.filter(function (x) { return x.id === +id; })[0]; if (s && s.cat !== cat && sel[id] === true) delete sel[id]; });
      form.tutor_user_id.innerHTML = tutorOptions(cat, cur);
      renderPick();
    });
    root.querySelector('[data-ap-sq]').addEventListener('input', SwimUI.debounce(renderPick, 150));
    root.querySelector('[data-ap-pick]').addEventListener('change', function (e) { var c = e.target.closest('[data-ap-opt]'); if (!c) return; if (c.checked) { sel[c.value] = sel[c.value] || true; } else if (sel[c.value] === true || sel[c.value] === 'pendiente') { delete sel[c.value]; } else { c.checked = true; SwimUI.toast('Ese alumno ya tiene su clase asignada: deshazla desde Detalles.', 'error'); } renderPick(); });
    root.querySelector('[data-ap-chips]').addEventListener('click', function (e) { var b = e.target.closest('[data-ap-unsel]'); if (!b) return; var v = sel[b.getAttribute('data-ap-unsel')]; if (v === true || v === 'pendiente') { delete sel[b.getAttribute('data-ap-unsel')]; renderPick(); } else { SwimUI.toast('Ese alumno ya tiene su clase asignada: deshazla desde Detalles.', 'error'); } });
    root.querySelector('[data-ap-save]').addEventListener('click', function () {
      if (!form.title.value.trim()) { SwimUI.toast('El título es obligatorio.', 'error'); form.title.focus(); return; }
      var btn = this; btn.disabled = true;
      SwimUI.post(VIEW, 'support_save', { id: form.id.value, title: form.title.value, category_code: form.category_code.value, objective: form.objective.value, tutor_user_id: form.tutor_user_id.value, notes: form.notes.value, student_ids: Object.keys(sel) })
        .then(function (r) { btn.disabled = false; if (r && r.ok) SwimUI.closeModal('ap-form'); SwimUI.handle(r); });
    });
  }

  // ── Detalles ──
  var det = { p: null, assign: null };
  function stStudent(s) {
    if (s.status === 'pendiente') return '<span class="swim-ap-sst is-pendiente">Pendiente</span>';
    var when = fmtDate(s.date) + (s.teacher ? ' · ' + s.teacher + ' ' + s.start + '-' + s.end : '');
    return '<span class="swim-ap-sst is-' + (s.status === 'realizado' ? 'realizado' : 'asignado') + '">' + (s.status === 'realizado' ? 'Realizado' : 'Asignado') + ' · ' + esc(when) + '</span>';
  }
  function spotsFor(p, sid) {
    var cat = (DATA.names[sid] && DATA.names[sid].cat) || p.cat;
    return DATA.spots.filter(function (sp) {
      if (sp.in.indexOf(sid) >= 0) return false;
      if (sp.cat && sp.cat !== cat) return false;
      if (sp.specs && sp.specs.length && sp.specs.indexOf(cat) < 0) return false;
      return true;
    });
  }
  function renderDetails() {
    var p = det.p; if (!p) return;
    root.querySelector('[data-ap-det-code]').textContent = p.code;
    root.querySelector('[data-ap-det-badge]').innerHTML = '<span class="swim-ap-st swim-ap-st--' + esc(DATA.badge[p.status] || 'dark') + '">' + esc(DATA.statuses[p.status] || p.status) + '</span>';
    root.querySelector('[data-ap-det-title]').textContent = p.title;
    var h = '<dl class="swim-ap-info"><div><dt>Categoría</dt><dd>' + catChip(p.cat) + '</dd></div><div><dt>Objetivo</dt><dd>' + esc(p.objective || '—') + '</dd></div><div><dt>Tutor</dt><dd>' + esc(p.tutor || 'Sin tutor asignado') + '</dd></div><div><dt>Notas</dt><dd>' + esc(p.notes || '—') + '</dd></div></dl>';
    if (DATA.canEdit) {
      h += '<div class="swim-ap-state"><div><label class="<?php echo s(swim_label_classes()); ?>" for="ap-st">Estado de la propuesta</label><select id="ap-st" class="<?php echo s(swim_field_classes('select', 'sm')); ?>" data-ap-st>';
      Object.keys(DATA.statuses).forEach(function (k) { h += '<option value="' + k + '"' + (k === p.status ? ' selected' : '') + '>' + esc(DATA.statuses[k]) + '</option>'; });
      h += '</select></div><button type="button" class="swim-btn swim-btn--blue swim-btn--sm" data-ap-st-save>Cambiar estado</button></div>';
    }
    var done = p.students.filter(function (s) { return s.status !== 'pendiente'; }).length;
    h += '<div class="swim-between swim-row" style="margin-bottom:4px"><span class="swim-eyebrow">Alumnos · ' + done + ' asignados / ' + p.students.length + '</span><a class="swim-xs" href="' + esc('router.php?view=natacion_horario_diario') + '" data-swim-go>Abrir horario de uso diario →</a></div>';
    if (!p.students.length) h += '<div class="swim-empty" style="padding:14px">La propuesta no tiene alumnos. Añádelos con «Editar propuesta».</div>';
    var open = !['cancelada', 'realizada'].includes(p.status);
    var needsApproval = p.status === 'pendiente' || p.status === 'en_revision';
    if (needsApproval && p.students.length) h += '<p class="swim-ap-approve-note">Esta propuesta está «' + esc(DATA.statuses[p.status] || p.status) + '»: apruébala (Estado de la propuesta → ' + esc(DATA.statuses.aprobada || 'Aprobada') + ') para poder reasignar a sus alumnos.</p>';
    p.students.forEach(function (s) {
      var nm = DATA.names[s.id] || {};
      h += '<div class="swim-ap-srow"><span class="swim-avatar swim-avatar--sm swim-avatar--soft">' + esc((nm.n || '?').split(' ').map(function (x) { return x.charAt(0); }).join('').slice(0, 2).toUpperCase()) + '</span><div class="swim-grow"><div class="swim-ap-srow__n">' + esc(nm.n || nameOf(s.id)) + (nm.ne ? ' <span class="swim-badge swim-badge--amber" title="' + esc(nm.sn || 'Necesidad especial') + '">⚠ NE</span>' : '') + '</div><div class="swim-ap-srow__m">' + esc((nm.c || '') + ' · ' + ((DATA.cats[nm.cat] || {}).l || nm.cat || '')) + (nm.cat && p.cat && nm.cat !== p.cat ? ' · <b style="color:var(--sw-y-600)">⚠ no es de ' + esc((DATA.cats[p.cat] || {}).l || p.cat) + '</b>' : '') + '</div></div>' + stStudent(s);
      if (DATA.canEdit) {
        if (s.status === 'pendiente' && open && needsApproval) h += '<button type="button" class="swim-btn swim-btn--ghost swim-btn--xs" data-ap-need-approval title="Aprueba la propuesta antes de reasignar">Reasignar</button>';
        else if (s.status === 'pendiente' && open) h += '<button type="button" class="swim-btn swim-btn--emerald swim-btn--xs" data-ap-assign-open="' + s.id + '">Reasignar</button>';
        else if (s.status !== 'pendiente') h += '<button type="button" class="swim-btn swim-btn--ghost swim-btn--xs" data-ap-unassign="' + s.id + '">Deshacer</button>';
      }
      h += '</div>';
      if (det.assign === s.id) h += assignPanel(p, s.id);
    });
    root.querySelector('[data-ap-det-body]').innerHTML = h;
  }
  function assignPanel(p, sid) {
    var h = '<div class="swim-ap-assign"><div class="swim-ap-assign__h"><div><label class="<?php echo s(swim_label_classes()); ?>" for="ap-date">Fecha de la clase de apoyo</label><input type="date" id="ap-date" class="<?php echo s(swim_field_classes('text', 'sm')); ?>" value="' + esc(DATA.spotDate) + '" data-ap-date></div><span class="swim-xs swim-muted" style="padding-bottom:8px">Huecos compatibles con ' + esc((DATA.cats[(DATA.names[sid] || {}).cat || p.cat] || {}).l || p.cat) + ' el ' + esc(fmtDate(DATA.spotDate)) + '</span></div>';
    if (DATA.spotReason) {
      h += '<div class="swim-empty" style="padding:14px">El ' + esc(fmtDate(DATA.spotDate)) + ' ' + esc(DATA.spotReason) + ' Elige otra fecha.</div>';
    } else {
      var list = spotsFor(p, sid);
      if (!list.length) h += '<div class="swim-empty" style="padding:14px">No hay huecos compatibles ese día. Prueba otra fecha o registra ausencias avisadas en el horario de uso diario.</div>';
      else h += '<div class="swim-ap-spots" role="radiogroup" aria-label="Huecos libres">' + list.map(function (sp, i) { return '<label class="swim-ap-spot' + (sp.freed ? ' is-hueco' : '') + '"><input type="radio" name="ap-spot" value="' + sp.slot + '"' + (i === 0 ? ' checked' : '') + '><span class="swim-ap-dot" style="background:' + esc(sp.color) + '"></span><span class="swim-grow"><b>' + esc(sp.teacher) + ' · ' + esc(sp.start) + '-' + esc(sp.end) + '</b> ' + (sp.freed ? '<span class="swim-badge swim-badge--amber">Hueco por ausencia avisada</span>' : '') + '<br><span class="swim-muted">' + (sp.cat ? esc((DATA.cats[sp.cat] || {}).l || sp.cat) + ' · ' : '') + sp.free + ' plaza' + (sp.free === 1 ? '' : 's') + ' libre' + (sp.free === 1 ? '' : 's') + '</span></span></label>'; }).join('') + '</div>';
    }
    h += '<div class="swim-row" style="justify-content:flex-end;margin-top:10px"><button type="button" class="swim-btn swim-btn--ghost swim-btn--sm" data-ap-assign-cancel>Cancelar</button><button type="button" class="swim-btn swim-btn--emerald swim-btn--sm" data-ap-assign-save="' + sid + '"' + (DATA.spotReason || !spotsFor(p, sid).length ? ' disabled' : '') + '>Asignar hueco</button></div></div>';
    return h;
  }
  function openDetails(id, assignSid) {
    var p = DATA.proposals[id]; if (!p) return;
    det = { p: p, assign: assignSid || null };
    renderDetails();
    SwimUI.openModal('ap-details');
    root.setAttribute('data-swim-url', urlWith({ tab: state.tab, open: p.id, spot_date: DATA.spotDate !== DATA.today ? DATA.spotDate : '' }));
  }
  var detBody = root.querySelector('[data-ap-det-body]');
  detBody.addEventListener('click', function (e) {
    var t;
    if ((t = e.target.closest('[data-ap-assign-open]'))) { det.assign = +t.getAttribute('data-ap-assign-open'); renderDetails(); return; }
    if (e.target.closest('[data-ap-assign-cancel]')) { det.assign = null; renderDetails(); return; }
    if ((t = e.target.closest('[data-ap-assign-save]'))) {
      var r = detBody.querySelector('input[name="ap-spot"]:checked'); if (!r) { SwimUI.toast('Elige un hueco libre.', 'error'); return; }
      t.disabled = true;
      SwimUI.post(VIEW, 'support_assign', { proposal_id: det.p.id, student_id: t.getAttribute('data-ap-assign-save'), date: DATA.spotDate, slot_id: r.value }).then(function (res) { t.disabled = false; SwimUI.handle(res); });
      return;
    }
    if ((t = e.target.closest('[data-ap-unassign]'))) {
      var sid = t.getAttribute('data-ap-unassign');
      SwimUI.confirm('¿Deshacer la asignación de ' + nameOf(+sid) + '? Se libera su plaza en el horario de uso diario y vuelve a pendiente.', { tone: 'danger', accept: 'Deshacer' }).then(function (ok) {
        if (!ok) return;
        SwimUI.post(VIEW, 'support_unassign', { proposal_id: det.p.id, student_id: sid }).then(function (res) { SwimUI.handle(res); });
      });
      return;
    }
    if (e.target.closest('[data-ap-need-approval]')) { SwimUI.toast('Para reasignar, antes hay que aprobar la propuesta ' + det.p.code + '.', 'error'); return; }
    if (e.target.closest('[data-ap-st-save]')) {
      var st = detBody.querySelector('[data-ap-st]').value;
      if (st === det.p.status) { SwimUI.toast('La propuesta ya está en ese estado.'); return; }
      var go = function () { SwimUI.post(VIEW, 'support_status', { id: det.p.id, status: st }).then(function (res) { SwimUI.handle(res); }); };
      if (st === 'cancelada') SwimUI.confirm('¿Cancelar ' + det.p.code + '? Se retiran sus reasignaciones de hoy en adelante.', { tone: 'danger', accept: 'Cancelar propuesta', cancel: 'Volver' }).then(function (ok) { if (ok) go(); });
      else go();
    }
  });
  detBody.addEventListener('change', function (e) {
    var d = e.target.closest('[data-ap-date]'); if (!d || !d.value) return;
    SwimUI.go(urlWith({ tab: state.tab, spot_date: d.value, open: det.p.id, student: det.assign }), false);
  });
  var detModal = root.querySelector('[data-swim-modal="ap-details"]');
  if (window.MutationObserver) new MutationObserver(function () { if (detModal.classList.contains('hidden')) { det.assign = null; root.setAttribute('data-swim-url', urlWith({ tab: state.tab, spot_date: DATA.spotDate !== DATA.today ? DATA.spotDate : '' })); } }).observe(detModal, { attributes: true, attributeFilter: ['class'] });
  var editBtn = root.querySelector('[data-ap-edit]');
  if (editBtn) editBtn.addEventListener('click', function () { var p = det.p; SwimUI.closeModal('ap-details'); openForm(p); });

  // ── Delegación ──
  root.addEventListener('click', function (e) {
    var t;
    if ((t = e.target.closest('[data-ap-filter]'))) { state.tab = t.getAttribute('data-ap-filter'); applyFilter(); return; }
    if (e.target.closest('[data-ap-new]')) { SwimUI.closeModal('ap-details'); openForm(null); return; }
    if ((t = e.target.closest('[data-ap-details]'))) { openDetails(+t.getAttribute('data-ap-details')); return; }
    if ((t = e.target.closest('[data-ap-quick]'))) {
      var qs = t.getAttribute('data-ap-quick'), qp = DATA.proposals[+t.getAttribute('data-ap-id')]; if (!qp) return;
      t.disabled = true;
      SwimUI.post(VIEW, 'support_status', { id: qp.id, status: qs }).then(function (res) { t.disabled = false; SwimUI.handle(res); });
      return;
    }
    if ((t = e.target.closest('[data-ap-reassign]'))) {
      var p = DATA.proposals[+t.getAttribute('data-ap-reassign')]; if (!p) return;
      if (p.status === 'pendiente' || p.status === 'en_revision') {
        SwimUI.toast('Para reasignar alumnos, antes hay que aprobar la propuesta ' + p.code + ' (estado: ' + (DATA.statuses[p.status] || p.status) + '). Pulsa «Aprobar».', 'error');
        return;
      }
      var first = p.students.filter(function (s) { return s.status === 'pendiente'; })[0];
      if (!first) SwimUI.toast(p.students.length ? 'Todos los alumnos de ' + p.code + ' tienen hueco asignado.' : p.code + ' no tiene alumnos: añádelos con «Editar propuesta».');
      openDetails(p.id, first ? first.id : null);
    }
  });
  applyFilter();
  if (DATA.open && DATA.proposals[DATA.open]) openDetails(DATA.open, DATA.openStudent || null);
})();
</script>
</div>
