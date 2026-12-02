<?php
/**
 * MOD-11 · CALENDARIO Y TAREAS — lógica compartida entre calendario.php,
 * tareas.php y cal_feed.php: constructor de filtros del listado, catálogo de
 * recurrencias, agregador de eventos del calendario (tareas + vencimientos de
 * pólizas + renovaciones en gestión) y el modal de alta/edición de tarea que
 * usan las dos vistas.
 */
require_once __DIR__ . '/helpers.php';

/** Recurrencias soportadas por las tareas (columna cs_tasks.recurrence). */
function cs_task_recurrences(): array {
    return [
        'none'    => 'Sin repetición',
        'diaria'  => 'Diaria',
        'semanal' => 'Semanal',
        'mensual' => 'Mensual',
    ];
}

/** Lunes de la semana actual (inicio de semana ISO, formato Y-m-d). */
function cs_week_start(): string {
    return date('Y-m-d', strtotime('-' . ((int)date('N') - 1) . ' days'));
}
/** Domingo de la semana actual (fin de semana ISO, formato Y-m-d). */
function cs_week_end(): string {
    return date('Y-m-d', strtotime('+' . (7 - (int)date('N')) . ' days'));
}

/**
 * Filtros del listado de tareas desde GET/POST (alias t = cs_tasks).
 * Claves: q, tp (tipo), pr (prioridad), st (estado), ag (agente asignado),
 * d (día exacto YYYY-MM-DD), w (ámbito: abiertas|vencidas|hoy|comp_semana),
 * cli / pol (enlaces entrantes desde fichas de cliente y póliza).
 * Devuelve [$where, $params, $chips].
 */
function cs_task_filters(array $src): array {
    $where = ['1=1']; $params = []; $chips = [];
    $today = date('Y-m-d');

    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(t.title LIKE ? OR t.description LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_task_types()[$tp])) {
        $where[] = 't.task_type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_task_types()[$tp]['label']];
    }
    $pr = trim((string)($src['pr'] ?? ''));
    if (isset(cs_priorities()[$pr])) {
        $where[] = 't.priority = ?'; $params[] = $pr;
        $chips[] = ['k' => 'pr', 'label' => 'Prioridad: ' . cs_priorities()[$pr]['label']];
    }
    $st = trim((string)($src['st'] ?? ''));
    if (isset(cs_task_statuses()[$st])) {
        $where[] = 't.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_task_statuses()[$st]['label']];
    }
    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 't.assigned_to = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }
    $d = trim((string)($src['d'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        $where[] = 't.due_date = ?'; $params[] = $d;
        $chips[] = ['k' => 'd', 'label' => 'Día: ' . cs_date_es($d)];
    }
    $w = trim((string)($src['w'] ?? ''));
    if ($w === 'abiertas') {
        $where[] = "t.status IN ('pendiente','en_progreso')";
        $chips[] = ['k' => 'w', 'label' => 'Solo abiertas'];
    } elseif ($w === 'vencidas') {
        $where[] = "t.status IN ('pendiente','en_progreso') AND t.due_date IS NOT NULL AND t.due_date < ?";
        $params[] = $today;
        $chips[] = ['k' => 'w', 'label' => 'Vencidas'];
    } elseif ($w === 'hoy') {
        $where[] = "t.status IN ('pendiente','en_progreso') AND t.due_date = ?";
        $params[] = $today;
        $chips[] = ['k' => 'w', 'label' => 'Para hoy'];
    } elseif ($w === 'comp_semana') {
        $where[] = "t.status = 'completada' AND t.completed_at >= ?";
        $params[] = cs_week_start() . ' 00:00:00';
        $chips[] = ['k' => 'w', 'label' => 'Completadas esta semana'];
    }
    $cli = (int)($src['cli'] ?? 0);
    if ($cli > 0) {
        $where[] = 't.client_id = ?'; $params[] = $cli;
        $c = cs_fetch('cs_clients', $cli, true);
        $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . ($c ? cs_client_name($c) : '#' . $cli)];
    }
    $pol = (int)($src['pol'] ?? 0);
    if ($pol > 0) {
        $where[] = 't.policy_id = ?'; $params[] = $pol;
        $p = cs_fetch('cs_polizas', $pol, true);
        $chips[] = ['k' => 'pol', 'label' => 'Póliza: ' . ($p ? $p['policy_number'] : '#' . $pol)];
    }
    if (cs_role() === 'agente') { $where[] = 't.assigned_to = ?'; $params[] = cs_agent_id(); }
    return [implode(' AND ', $where), $params, $chips];
}

/**
 * Eventos del calendario para un rango [$from, $to] (ambos Y-m-d inclusive):
 *  - Tareas con due_date (kind 'task'; '_row' lleva la fila completa para el modal).
 *  - Vencimientos de pólizas activas por end_date (kind 'poliza') — se omiten
 *    las que ya tienen una gestión de renovación abierta para no duplicar.
 *  - Renovaciones en gestión por expiry_date (kind 'renovacion').
 * Cada evento: {id,title,date,time,kind,type,priority,status,url} (+_row en tareas).
 */
function cs_cal_events(string $from, string $to): array {
    $pdo = $GLOBALS['pdo'];
    $events = [];

    $scopeT = cs_role() === 'agente' ? ' AND t.assigned_to = ' . cs_agent_id() : '';
    $st = $pdo->prepare("SELECT t.* FROM cs_tasks t
                          WHERE t.due_date IS NOT NULL AND t.due_date BETWEEN ? AND ?{$scopeT}
                          ORDER BY t.due_date, t.due_time IS NULL, t.due_time");
    $st->execute([$from, $to]);
    foreach ($st->fetchAll() as $t) {
        $events[] = [
            'id'       => (int)$t['id'],
            'title'    => (string)$t['title'],
            'date'     => (string)$t['due_date'],
            'time'     => $t['due_time'] ? substr((string)$t['due_time'], 0, 5) : null,
            'kind'     => 'task',
            'type'     => (string)$t['task_type'],
            'priority' => (string)$t['priority'],
            'status'   => (string)$t['status'],
            'url'      => cs_url('tareas', ['d' => (string)$t['due_date']]),
            '_row'     => $t,
        ];
    }

    $st = $pdo->prepare("SELECT p.id, p.policy_number, p.client_name_cache, p.insurance_type, p.end_date
                          FROM cs_polizas p
                          WHERE p.deleted_at IS NULL AND p.status = 'activa'
                            AND p.end_date IS NOT NULL AND p.end_date BETWEEN ? AND ?" . cs_scope_sql('p') . "
                            AND NOT EXISTS (SELECT 1 FROM cs_renovaciones r WHERE r.policy_id = p.id
                                             AND r.status IN ('pendiente','contactado','en_negociacion'))
                          ORDER BY p.end_date");
    $st->execute([$from, $to]);
    foreach ($st->fetchAll() as $p) {
        $events[] = [
            'id'       => (int)$p['id'],
            'title'    => 'Vence ' . $p['policy_number'] . ($p['client_name_cache'] ? ' · ' . $p['client_name_cache'] : ''),
            'date'     => (string)$p['end_date'],
            'time'     => null,
            'kind'     => 'poliza',
            'type'     => (string)$p['insurance_type'],
            'priority' => null,
            'status'   => 'activa',
            'url'      => cs_url('poliza_detalle', ['id' => (int)$p['id']]),
        ];
    }

    $st = $pdo->prepare("SELECT r.id, r.policy_number_cache, r.client_name_cache, r.insurance_type_cache, r.expiry_date, r.status
                          FROM cs_renovaciones r
                          WHERE r.expiry_date IS NOT NULL AND r.expiry_date BETWEEN ? AND ?
                            AND r.status IN ('pendiente','contactado','en_negociacion')" . cs_scope_sql('r') . "
                          ORDER BY r.expiry_date");
    $st->execute([$from, $to]);
    foreach ($st->fetchAll() as $r) {
        $events[] = [
            'id'       => (int)$r['id'],
            'title'    => 'Renovación ' . $r['policy_number_cache'] . ($r['client_name_cache'] ? ' · ' . $r['client_name_cache'] : ''),
            'date'     => (string)$r['expiry_date'],
            'time'     => null,
            'kind'     => 'renovacion',
            'type'     => (string)$r['insurance_type_cache'],
            'priority' => null,
            'status'   => (string)$r['status'],
            'url'      => cs_url('renovaciones', ['id' => (int)$r['id']]),
        ];
    }
    return $events;
}

/** Payload JSON de una fila cs_tasks para el modal (data-cs-task="…"). */
function cs_task_modal_payload(array $t): string {
    return json_encode([
        'id'          => (int)$t['id'],
        'title'       => (string)$t['title'],
        'description' => (string)($t['description'] ?? ''),
        'task_type'   => (string)$t['task_type'],
        'priority'    => (string)$t['priority'],
        'status'      => (string)$t['status'],
        'assigned_to' => (int)($t['assigned_to'] ?? 0),
        'client_id'   => (int)($t['client_id'] ?? 0),
        'due_date'    => (string)($t['due_date'] ?? ''),
        'due_time'    => $t['due_time'] ? substr((string)$t['due_time'], 0, 5) : '',
        'recurrence'  => (string)($t['recurrence'] ?? 'none'),
    ], JSON_UNESCAPED_UNICODE);
}

/**
 * Modal compartido de alta/edición de tarea + su JS (delegación en document):
 *  - [data-cs-task='{json}']            → click abre el modal en modo edición.
 *  - [data-cs-day][data-date=YYYY-MM-DD]→ click en hueco libre abre alta con fecha.
 *  - csTaskNew(date?) / csTaskOpen(obj) → apertura programática.
 * $regionSel = región a recargar tras guardar/eliminar (p.ej. '#cs-cal-region').
 */
function cs_task_modal(string $regionSel): string {
    $agents  = cs_agents_list();
    $clients = cs_clients_list();
    ob_start(); ?>
  <div id="cs-task-modal" data-region="<?php echo s($regionSel); ?>"
       class="hidden fixed inset-0 z-[350] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full p-5 my-8">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2">
          <i data-lucide="check-square" class="w-4 h-4 text-indigo-500"></i>
          <span id="cs-task-modal-title">Nueva tarea</span>
        </p>
        <button type="button" data-cs-task-close class="p-1 rounded-md hover:bg-slate-100"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form id="cs-task-form" class="space-y-3">
        <input type="hidden" name="id" value="0">
        <div>
          <?php echo cs_label('Título', true); ?>
          <input type="text" name="title" maxlength="200" placeholder="p. ej. Llamar al cliente por la renovación…"
                 class="cs-task-input <?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
        <div>
          <?php echo cs_label('Descripción'); ?>
          <textarea name="description" rows="2" class="cs-task-input <?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
        </div>
        <div class="grid grid-cols-3 gap-2">
          <div>
            <?php echo cs_label('Tipo'); ?>
            <select name="task_type" data-core-select class="cs-task-input <?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (cs_task_types() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $k === 'gestion' ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?php echo cs_label('Prioridad'); ?>
            <select name="priority" data-core-select class="cs-task-input <?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (cs_priorities() as $k => $m): ?><option value="<?php echo s($k); ?>" <?php echo $k === 'media' ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?php echo cs_label('Estado'); ?>
            <select name="status" data-core-select class="cs-task-input <?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (cs_task_statuses() as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="grid grid-cols-3 gap-2">
          <div>
            <?php echo cs_label('Fecha límite'); ?>
            <input type="date" name="due_date" class="cs-task-input <?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div>
            <?php echo cs_label('Hora'); ?>
            <input type="time" name="due_time" class="cs-task-input <?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
          </div>
          <div>
            <?php echo cs_label('Repetición'); ?>
            <select name="recurrence" data-core-select class="cs-task-input <?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (cs_task_recurrences() as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <?php echo cs_label('Agente asignado'); ?>
            <select name="assigned_to" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar agente asignado" class="cs-task-input <?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">— Sin asignar —</option>
              <?php foreach ($agents as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s(cs_agent_name($a)); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?php echo cs_label('Cliente vinculado'); ?>
            <select name="client_id" data-core-select data-core-select-search="true" data-core-select-placeholder="Buscar cliente" class="cs-task-input <?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">— Sin cliente —</option>
              <?php foreach ($clients as $c): ?><option value="<?php echo (int)$c['id']; ?>"><?php echo s(cs_client_name($c)); ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="flex items-center justify-between gap-2 pt-3 border-t border-slate-100">
          <?php if (cs_can('eliminar')): ?>
          <button type="button" id="cs-task-delete-btn" class="hidden <?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar
          </button>
          <?php else: ?><span></span><?php endif; ?>
          <div class="flex items-center gap-2">
            <button type="button" data-cs-task-close class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
              <i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

<script data-fragment-script="cs-task-modal">
(function () {
  if (window.__csTaskModalInit) return;
  window.__csTaskModalInit = true;

  var ACTION = function (a) { return 'router.php?view=correduria_calendario&action=' + a; };
  function modal()  { return document.getElementById('cs-task-modal'); }
  function form()   { return document.getElementById('cs-task-form'); }
  function region() { var m = modal(); return m ? (m.getAttribute('data-region') || '#main-content') : '#main-content'; }
  function setV(name, v) {
    var el = form().querySelector('[name="' + name + '"]');
    if (!el) return;
    el.value = v == null ? '' : String(v);
    if (el instanceof HTMLSelectElement && window.CoreSelect) window.CoreSelect.setValue(el, el.value);
  }
  function selectTrigger(el) {
    var wrapper = el && el.closest ? el.closest('[data-core-select-pines]') : null;
    return wrapper ? wrapper.querySelector('[data-core-select-pines-trigger]') : null;
  }
  function clearErrors() {
    form().querySelectorAll('.cs-task-input').forEach(function (el) {
      el.classList.remove('border-red-400', 'ring-2', 'ring-red-100');
      el.removeAttribute('aria-invalid');
      var trigger = selectTrigger(el);
      if (trigger) {
        trigger.removeAttribute('aria-invalid');
        trigger.classList.remove('border-red-400', 'ring-2', 'ring-red-100');
      }
    });
  }
  function open(editing) {
    var m = modal(); if (!m) return;
    clearErrors();
    var tt = document.getElementById('cs-task-modal-title');
    if (tt) tt.textContent = editing ? 'Editar tarea' : 'Nueva tarea';
    var del = document.getElementById('cs-task-delete-btn');
    if (del) del.classList.toggle('hidden', !editing);
    m.classList.remove('hidden');
    var t = form().querySelector('[name=title]'); if (t) setTimeout(function () { t.focus(); }, 50);
  }
  function close() { var m = modal(); if (m) m.classList.add('hidden'); }

  window.csTaskNew = function (date) {
    if (!form()) return;
    form().reset();
    setV('id', 0);
    if (date) setV('due_date', date);
    open(false);
  };
  window.csTaskOpen = function (d) {
    if (!form() || !d) return;
    form().reset();
    ['id', 'title', 'description', 'due_date', 'due_time'].forEach(function (k) { setV(k, d[k]); });
    window.setTimeout(function () {
      ['task_type', 'priority', 'status', 'recurrence'].forEach(function (k) { setV(k, d[k]); });
      setV('assigned_to', d.assigned_to > 0 ? d.assigned_to : '');
      setV('client_id', d.client_id > 0 ? d.client_id : '');
    }, 0);
    open(true);
  };

  document.addEventListener('click', function (e) {
    var m = modal();
    if (m && e.target === m) { close(); return; }
    if (e.target.closest && e.target.closest('[data-cs-task-close]')) { close(); return; }
    var del = e.target.closest && e.target.closest('#cs-task-delete-btn');
    if (del) {
      var id = form().querySelector('[name=id]').value;
      var title = form().querySelector('[name=title]').value || 'esta tarea';
      csConfirm('Se eliminará definitivamente la tarea <strong>' + title.replace(/</g, '&lt;') + '</strong>.', function () {
        csPost(ACTION('task_delete'), { id: id }, function (j) {
          if (j && j.ok) { close(); csReload(region()); }
        });
      }, { title: '¿Eliminar tarea?' });
      return;
    }
    var pill = e.target.closest && e.target.closest('[data-cs-task]');
    if (pill) {
      e.preventDefault();
      try { csTaskOpen(JSON.parse(pill.getAttribute('data-cs-task'))); } catch (err) {}
      return;
    }
    var day = e.target.closest && e.target.closest('[data-cs-day]');
    if (day && !e.target.closest('a,button,[data-cs-task]')) {
      csTaskNew(day.getAttribute('data-date') || '');
    }
  });

  document.addEventListener('submit', function (e) {
    if (e.target.id !== 'cs-task-form') return;
    e.preventDefault();
    clearErrors();
    csPost(ACTION('task_save'), new FormData(e.target), function (j) {
      if (j && j.ok) { close(); csReload(region()); return; }
      if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var el = form().querySelector('[name="' + k + '"]');
        if (!el) return;
        el.classList.add('border-red-400', 'ring-2', 'ring-red-100');
        el.setAttribute('aria-invalid', 'true');
        var trigger = selectTrigger(el);
        if (trigger) {
          trigger.setAttribute('aria-invalid', 'true');
          trigger.classList.add('border-red-400', 'ring-2', 'ring-red-100');
        }
      });
    });
  });
})();
</script>
<?php
    return (string)ob_get_clean();
}
