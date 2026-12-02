<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos.</p></div>';
    return;
}
$modo = strtolower(trim((string) ($_GET['modo'] ?? 'kanban')));
$modo = in_array($modo, ['kanban', 'lista'], true) ? $modo : 'kanban';
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canManage = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_estados.gestionar', $groupId);
$rows = $pdo->query('SELECT * FROM mod_energia_estados ORDER BY activo DESC, orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
$supportsTransitionPolicy = energia_table_has_column($pdo, 'mod_energia_estados', 'transition_kind');
$activos = [];
$inactivos = [];
foreach ($rows as $r) {
    if ((int) ($r['activo'] ?? 0) === 1) {
        $activos[] = $r;
    } else {
        $inactivos[] = $r;
    }
}
$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = trim((string) ($module_action_result['message'] ?? ''));
}
?>
<div class="space-y-5" data-core-select-engine="native">
  <?php if ($actionOk === true): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operacion completada.'); ?></p></div><?php endif; ?>
  <?php if ($actionError): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

  <?php ob_start(); ?>
    <div class="inline-flex items-center bg-neutral rounded-md p-1 border border-secondary/20">
      <button hx-get="router.php?view=energia_estados&modo=kanban" hx-target="#main-content" class="px-4 py-2 rounded-xs text-sm font-display <?php echo $modo === 'kanban' ? 'bg-surface text-primary' : 'text-secondary'; ?>">Kanban</button>
      <button hx-get="router.php?view=energia_estados&modo=lista" hx-target="#main-content" class="px-4 py-2 rounded-xs text-sm font-display <?php echo $modo === 'lista' ? 'bg-surface text-primary' : 'text-secondary'; ?>">Lista</button>
    </div>
  <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'energy'; $moduleHeroTitle = 'Energía · Estados'; $moduleHeroDescription = 'Pipeline operativo y configuración de estados para los contratos.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

  <?php if ($canManage): ?><section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <form hx-post="router.php?view=energia_estados&action=upsert_estado" hx-target="#main-content" class="grid grid-cols-1 gap-3 md:grid-cols-4">
      <input name="clave" required placeholder="clave" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
      <input name="nombre" required placeholder="Nombre" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
      <input name="color" placeholder="#22c55e" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
      <input name="orden" type="number" value="100" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
      <?php if ($supportsTransitionPolicy): ?>
        <div class="md:col-span-4 rounded-lg border border-secondary/10 bg-neutral/20 p-4">
          <div class="mb-3"><p class="label-mono text-[9px] text-tertiary">Política de transición</p><p class="mt-1 text-xs text-secondary">Estas reglas son consumidas por ficha, tabla, Kanban, acciones masivas y automatismos.</p></div>
          <div class="grid grid-cols-1 gap-3 md:grid-cols-3 xl:grid-cols-4">
            <label><span class="label-mono text-[9px] text-secondary">Tratamiento</span><select name="transition_kind" data-core-select class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="normal">Flujo normal</option><option value="incident">Incidencia / bloqueo</option></select></label>
            <label><span class="label-mono text-[9px] text-secondary">Fecha exigida</span><select name="operational_date_field" data-core-select class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Sin fecha obligatoria</option><option value="fecha_alta">Fecha de alta</option><option value="fecha_activacion">Fecha de activación</option><option value="fecha_baja">Fecha de baja</option><option value="fecha_cancelacion">Fecha de cancelación</option></select></label>
            <label><span class="label-mono text-[9px] text-secondary">Automatización</span><select name="automation_event" data-core-select class="mt-1 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Cambio normal</option><option value="contract.activated">Alta / activación</option><option value="contract.dropped">Baja / rechazo</option><option value="contract.expired">Vencimiento</option></select></label>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 pt-5 text-xs text-primary"><label class="inline-flex items-center gap-2"><input type="checkbox" name="requires_motive" value="1"> Motivo obligatorio</label><label class="inline-flex items-center gap-2"><input type="checkbox" name="requires_operational_date" value="1"> Fecha obligatoria</label><label class="inline-flex items-center gap-2"><input type="checkbox" name="marks_urgent" value="1"> Urgente</label><label class="inline-flex items-center gap-2"><input type="checkbox" name="allowed_when_paid" value="1"> Admite pagados</label></div>
          </div>
        </div>
      <?php endif; ?>
      <button class="md:col-start-4 px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Guardar estado</button>
    </form>
  </section><?php else: ?><div class="rounded-lg border border-secondary/10 bg-surface px-4 py-3 text-sm text-secondary">Consulta el pipeline y su orden. La configuración de estados requiere el permiso de gestión.</div><?php endif; ?>

  <?php if ($modo === 'lista'): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto">
        <table data-ds-component="table" class="w-full text-left border-collapse min-w-[980px]">
          <thead>
            <tr class="bg-neutral/40 border-b border-secondary/10">
              <th class="px-4 py-3 label-mono text-secondary">Clave</th>
              <th class="px-4 py-3 label-mono text-secondary">Nombre</th>
              <th class="px-4 py-3 label-mono text-secondary">Color</th>
              <th class="px-4 py-3 label-mono text-secondary">Orden</th>
              <th class="px-4 py-3 label-mono text-secondary">Activo</th>
              <th class="px-4 py-3 label-mono text-secondary text-right">Guardar</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-secondary/10">
            <?php if (!$rows): ?><tr><td colspan="6" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay estados.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($r['clave'] ?? '')); ?></td>
                <?php if ($canManage): ?>
                <td class="px-4 py-3">
                  <form hx-post="router.php?view=energia_estados&action=upsert_estado" hx-target="#main-content" class="grid grid-cols-12 gap-2 items-center">
                    <input type="hidden" name="clave" value="<?php echo s((string) ($r['clave'] ?? '')); ?>">
                    <input class="col-span-4 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" name="nombre" value="<?php echo s((string) ($r['nombre'] ?? '')); ?>" required>
                    <input class="col-span-3 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" name="color" value="<?php echo s((string) ($r['color'] ?? '')); ?>" placeholder="#22c55e">
                    <input class="col-span-2 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" type="number" name="orden" value="<?php echo (int) ($r['orden'] ?? 100); ?>">
                    <select class="col-span-2 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" name="activo" data-core-select>
                      <option value="1" <?php echo (int) ($r['activo'] ?? 0) === 1 ? 'selected' : ''; ?>>Si</option>
                      <option value="0" <?php echo (int) ($r['activo'] ?? 0) === 0 ? 'selected' : ''; ?>>No</option>
                    </select>
                    <button class="col-span-1 px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px]">OK</button>
                    <?php if ($supportsTransitionPolicy): ?><details class="col-span-12 rounded-md border border-secondary/10 bg-neutral/20 p-3">
                      <summary class="cursor-pointer label-mono text-[9px] text-tertiary">Reglas operativas</summary>
                      <div class="mt-3 grid grid-cols-1 gap-2 md:grid-cols-3">
                        <select name="transition_kind" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-xs"><option value="normal" <?php echo (string) ($r['transition_kind'] ?? 'normal') === 'normal' ? 'selected' : ''; ?>>Flujo normal</option><option value="incident" <?php echo (string) ($r['transition_kind'] ?? '') === 'incident' ? 'selected' : ''; ?>>Incidencia / bloqueo</option></select>
                        <select name="operational_date_field" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-xs"><option value="">Sin fecha</option><?php foreach (['fecha_alta' => 'Fecha alta', 'fecha_activacion' => 'Fecha activación', 'fecha_baja' => 'Fecha baja', 'fecha_cancelacion' => 'Fecha cancelación'] as $fieldKey => $fieldLabel): ?><option value="<?php echo $fieldKey; ?>" <?php echo (string) ($r['operational_date_field'] ?? '') === $fieldKey ? 'selected' : ''; ?>><?php echo $fieldLabel; ?></option><?php endforeach; ?></select>
                        <select name="automation_event" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-xs"><option value="">Cambio normal</option><?php foreach (['contract.activated' => 'Alta / activación', 'contract.dropped' => 'Baja / rechazo', 'contract.expired' => 'Vencimiento'] as $eventKey => $eventLabel): ?><option value="<?php echo $eventKey; ?>" <?php echo (string) ($r['automation_event'] ?? '') === $eventKey ? 'selected' : ''; ?>><?php echo $eventLabel; ?></option><?php endforeach; ?></select>
                        <div class="md:col-span-3 flex flex-wrap gap-4 text-xs"><label><input type="checkbox" name="requires_motive" value="1" <?php echo (int) ($r['requires_motive'] ?? 0) === 1 ? 'checked' : ''; ?>> Motivo</label><label><input type="checkbox" name="requires_operational_date" value="1" <?php echo (int) ($r['requires_operational_date'] ?? 0) === 1 ? 'checked' : ''; ?>> Fecha obligatoria</label><label><input type="checkbox" name="marks_urgent" value="1" <?php echo (int) ($r['marks_urgent'] ?? 0) === 1 ? 'checked' : ''; ?>> Urgente</label><label><input type="checkbox" name="allowed_when_paid" value="1" <?php echo (int) ($r['allowed_when_paid'] ?? 0) === 1 ? 'checked' : ''; ?>> Admite pagados</label></div>
                      </div>
                    </details><?php endif; ?>
                  </form>
                </td>
                <td class="px-4 py-3 text-sm text-secondary"><?php echo s((string) (($r['color'] ?? '') !== '' ? $r['color'] : '-')); ?></td>
                <td class="px-4 py-3 text-sm text-secondary"><?php echo (int) ($r['orden'] ?? 100); ?></td>
                <td class="px-4 py-3 text-sm text-secondary"><?php echo (int) ($r['activo'] ?? 0) === 1 ? 'Si' : 'No'; ?></td>
                <td class="px-4 py-3 text-right text-secondary label-mono text-[10px]">inline</td>
                <?php else: ?>
                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($r['nombre'] ?? '')); ?></td>
                <td class="px-4 py-3 text-sm text-secondary"><?php echo s((string) (($r['color'] ?? '') !== '' ? $r['color'] : '-')); ?></td>
                <td class="px-4 py-3 text-sm text-secondary"><?php echo (int) ($r['orden'] ?? 100); ?></td>
                <td class="px-4 py-3 text-sm text-secondary"><?php echo (int) ($r['activo'] ?? 0) === 1 ? 'Si' : 'No'; ?></td>
                <td class="px-4 py-3 text-right text-secondary label-mono text-[10px]">Solo lectura</td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php else: ?>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4" id="energia-estados-board">
      <section class="bg-surface rounded-lg border border-emerald-500/30 p-3" data-kanban-column="1" data-activo="1">
        <header class="flex items-center justify-between mb-3">
          <h3 class="font-display font-bold text-primary uppercase text-sm">Activos</h3>
          <span class="label-mono text-[10px] text-secondary"><?php echo count($activos); ?></span>
        </header>
        <div class="space-y-3 min-h-[240px]" data-kanban-body="1">
          <?php foreach ($activos as $r): ?>
            <article class="p-3 rounded-md border border-secondary/20 bg-neutral/20 <?php echo $canManage ? 'cursor-move' : ''; ?>" <?php echo $canManage ? 'draggable="true"' : ''; ?> data-kanban-card="1" data-id="<?php echo (int) ($r['id'] ?? 0); ?>" data-order="<?php echo (int) ($r['orden'] ?? 100); ?>" data-activo="1">
              <p class="font-semibold text-sm text-primary"><?php echo s((string) ($r['nombre'] ?? '')); ?></p>
              <p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($r['clave'] ?? '')); ?> · orden <?php echo (int) ($r['orden'] ?? 100); ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="bg-surface rounded-lg border border-secondary/20 p-3" data-kanban-column="1" data-activo="0">
        <header class="flex items-center justify-between mb-3">
          <h3 class="font-display font-bold text-primary uppercase text-sm">Inactivos</h3>
          <span class="label-mono text-[10px] text-secondary"><?php echo count($inactivos); ?></span>
        </header>
        <div class="space-y-3 min-h-[240px]" data-kanban-body="1">
          <?php foreach ($inactivos as $r): ?>
            <article class="p-3 rounded-md border border-secondary/20 bg-neutral/20 <?php echo $canManage ? 'cursor-move' : ''; ?>" <?php echo $canManage ? 'draggable="true"' : ''; ?> data-kanban-card="1" data-id="<?php echo (int) ($r['id'] ?? 0); ?>" data-order="<?php echo (int) ($r['orden'] ?? 100); ?>" data-activo="0">
              <p class="font-semibold text-sm text-primary"><?php echo s((string) ($r['nombre'] ?? '')); ?></p>
              <p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($r['clave'] ?? '')); ?> · orden <?php echo (int) ($r['orden'] ?? 100); ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
    </div>

    <?php if ($canManage): ?><script>
    (() => {
      const board = document.getElementById('energia-estados-board');
      if (!board) return;
      const cards = Array.from(board.querySelectorAll('[data-kanban-card="1"]'));
      const columns = Array.from(board.querySelectorAll('[data-kanban-column="1"]'));
      if (!cards.length || !columns.length) return;

      let dragging = null;
      const placeholder = document.createElement('div');
      placeholder.className = 'h-14 rounded-md border-2 border-dashed border-tertiary/40 bg-tertiary/5';

      const removePlaceholder = () => { if (placeholder.parentNode) placeholder.parentNode.removeChild(placeholder); };
      const persistCard = async (card) => {
        const id = parseInt(card.dataset.id || '0', 10);
        const parentCol = card.closest('[data-kanban-column="1"]');
        const activo = parseInt(parentCol?.dataset.activo || '1', 10) === 1 ? 1 : 0;
        const body = parentCol?.querySelector('[data-kanban-body="1"]');
        const siblings = body ? Array.from(body.querySelectorAll('[data-kanban-card="1"]')) : [];
        const orden = (siblings.indexOf(card) + 1) * 10;
        const payload = new URLSearchParams();
        payload.set('id', String(id));
        payload.set('activo', String(activo));
        payload.set('orden', String(orden));
        try {
          const response = await fetch('router.php?view=energia_estados&action=update_estado_layout', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
              'HX-Request': 'true',
              'X-Requested-With': 'XMLHttpRequest'
            },
            body: payload.toString(),
          });
          if (!response.ok) throw new Error('No se pudo guardar el estado.');
          card.dataset.order = String(orden);
        } catch (e) {
          window.alert('No se pudo guardar el cambio del kanban.');
        }
      };

      cards.forEach((card) => {
        card.addEventListener('dragstart', () => {
          dragging = card;
          card.classList.add('opacity-70');
        });
        card.addEventListener('dragend', async () => {
          if (dragging) dragging.classList.remove('opacity-70');
          removePlaceholder();
          const dropped = dragging;
          dragging = null;
          if (dropped) await persistCard(dropped);
        });
      });

      columns.forEach((column) => {
        const body = column.querySelector('[data-kanban-body="1"]');
        if (!body) return;
        column.addEventListener('dragover', (e) => {
          e.preventDefault();
          if (!dragging) return;
          const after = Array.from(body.querySelectorAll('[data-kanban-card="1"]')).find((el) => {
            const rect = el.getBoundingClientRect();
            return e.clientY < rect.top + rect.height / 2;
          });
          if (after) body.insertBefore(placeholder, after); else body.appendChild(placeholder);
        });
        column.addEventListener('drop', (e) => {
          e.preventDefault();
          if (!dragging) return;
          if (placeholder.parentNode === body) body.insertBefore(dragging, placeholder); else body.appendChild(dragging);
          dragging.dataset.activo = column.dataset.activo || '1';
          removePlaceholder();
        });
      });
    })();
    </script><?php endif; ?>
  <?php endif; ?>
</div>
