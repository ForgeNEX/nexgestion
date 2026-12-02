<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div id="energia-kanban-wrap" class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos para crear tablas.</p></div>';
    return;
}
$q = trim((string) ($_GET['energia-q'] ?? ''));
$servicio = trim((string) ($_GET['energia-servicio'] ?? ''));
$estado = trim((string) ($_GET['energia-estado'] ?? ''));
$roleFilters = energia_contract_role_filters($pdo, [
    'director_user_id' => (int) ($_GET['energia-director'] ?? $_GET['director_user_id'] ?? 0),
    'manager_user_id' => (int) ($_GET['energia-manager'] ?? $_GET['manager_user_id'] ?? 0),
    'owner_user_id' => (int) ($_GET['energia-owner'] ?? $_GET['owner_user_id'] ?? 0),
]);
$desde = trim((string) ($_GET['energia-desde'] ?? ''));
$hasta = trim((string) ($_GET['energia-hasta'] ?? ''));
$clientId = (int) ($_GET['client_id'] ?? ($_GET['energia-client-id-filter'] ?? 0));
$carrierId = (int) ($_GET['carrier_id'] ?? ($_GET['energia-carrier-id-filter'] ?? 0));
$tagId = (int) ($_GET['energia-tag-filter'] ?? $_GET['tag_id'] ?? 0);
$gerenciaId = (int) ($_GET['energia-gerencia'] ?? $_GET['gerencia_id'] ?? 0);
$showArchived = (int) ($_GET['energia-archived'] ?? $_GET['archived'] ?? 0) === 1;
$serviceLabels = energia_service_labels();
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$can = static function (string $perm) use ($gestor_modulos, $groupId): bool {
    return isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', $perm, $groupId);
};
$canEdit = $can('energia_contratos.editar');
$canCreate = $can('energia_contratos.crear');
$canEditState = $can('energia_contratos.editar_estado');
$canDelete = $can('energia_contratos.eliminar');
$supportsBlocked = energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado');
$focusedClientSuffix = $clientId > 0 ? '&client_id=' . $clientId : '';
if ($showArchived) {
    echo '<div id="energia-kanban-wrap" class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><div class="flex items-center justify-between gap-3"><p class="label-mono text-[10px] text-amber-700">La papelera solo se muestra en lista para permitir restauración controlada.</p><button hx-get="router.php?view=energia_contratos&modo=lista&archived=1' . $focusedClientSuffix . '" hx-target="#main-content" class="px-3 py-2 rounded-md border border-amber-500/30 label-mono text-[10px] text-amber-700">Abrir papelera</button></div></div>';
    return;
}
$accessScope = energia_contract_access_scope(
    $pdo,
    (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
    $groupId,
    'c',
    'energia_kanban_access'
);
$where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []));
$params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []));
$where[] = energia_contract_active_where($pdo, 'c');
if ($q !== '') { $where[] = '(c.contrato_ref LIKE :q OR COALESCE(c.referencia_externa, "") LIKE :q OR COALESCE(c.referencia_comercializadora, "") LIKE :q OR c.cliente_nombre LIKE :q OR COALESCE(c.cups, "") LIKE :q OR COALESCE(c.cups_gas, "") LIKE :q)'; $params[':q'] = '%' . $q . '%'; }
if ($estado !== '') { $where[] = 'c.estado = :estado'; $params[':estado'] = $estado; }
if ($servicio !== '') { $where[] = 'c.servicio = :servicio'; $params[':servicio'] = $servicio; }
if ($desde !== '') { $where[] = 'c.fecha_alta >= :desde'; $params[':desde'] = $desde; }
if ($hasta !== '') { $where[] = 'c.fecha_alta <= :hasta'; $params[':hasta'] = $hasta; }
if ($clientId > 0) { $where[] = 'c.client_id = :client_id'; $params[':client_id'] = $clientId; }
if ($carrierId > 0) { $where[] = 'c.comercializadora_id = :carrier_id'; $params[':carrier_id'] = $carrierId; }
if ($gerenciaId > 0) { $where[] = 'c.gerencia_id = :gerencia_id'; $params[':gerencia_id'] = $gerenciaId; }
if ($tagId > 0 && energia_table_exists($pdo, 'mod_energia_contrato_etiquetas')) { $where[] = 'EXISTS (SELECT 1 FROM mod_energia_contrato_etiquetas ct WHERE ct.contrato_id = c.id AND ct.etiqueta_id = :tag_id)'; $params[':tag_id'] = $tagId; }
$sql = 'SELECT c.id, c.client_id, c.contrato_ref, c.referencia_comercializadora, c.cliente_nombre, c.servicio, c.estado, c.cups, c.cups_gas, c.fecha_alta, c.fecha_activacion, c.updated_at, c.datos_json, ' . ($supportsBlocked ? 'c.bloqueado' : '0 AS bloqueado') . ', g.nombre AS gerencia_nombre, du.name AS director_nombre, mu.name AS gerente_nombre, ou.name AS comercial_nombre, co.nombre AS comercializadora_nombre FROM mod_energia_contratos c LEFT JOIN mod_energia_comercializadoras co ON co.id=c.comercializadora_id LEFT JOIN mod_energia_gerencias g ON g.id=c.gerencia_id LEFT JOIN users du ON du.id=g.director_user_id LEFT JOIN users mu ON mu.id=g.manager_user_id LEFT JOIN users ou ON ou.id=c.owner_user_id';
if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
$kanbanLimit = 400;
$countSql = 'SELECT COUNT(*) FROM mod_energia_contratos c LEFT JOIN mod_energia_gerencias g ON g.id=c.gerencia_id';
if ($where) { $countSql .= ' WHERE ' . implode(' AND ', $where); }
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$sql .= ' ORDER BY c.updated_at DESC LIMIT ' . $kanbanLimit;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$estados = array_values(array_filter(energia_estados($pdo), static fn(array $e): bool => (int) ($e['activo'] ?? 1) === 1));
$kanbanTransitionPolicies = [];
foreach ($estados as $stateDefinition) {
    $stateKey = (string) ($stateDefinition['clave'] ?? '');
    if ($stateKey === '') continue;
    $kanbanTransitionPolicies[$stateKey] = [
        'requires_motive' => (int) ($stateDefinition['requires_motive'] ?? 0) === 1,
        'requires_operational_date' => (int) ($stateDefinition['requires_operational_date'] ?? 0) === 1,
    ];
}
$kanbanTransitionPoliciesJson = json_encode($kanbanTransitionPolicies, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
$cols = [];
foreach ($estados as $e) { $cols[(string)$e['clave']] = ['meta' => $e, 'items' => []]; }
foreach ($rows as $r) {
    $k = (string)($r['estado'] ?? '');
    if (!isset($cols[$k])) { $cols[$k] = ['meta' => ['clave'=>$k,'nombre'=>ucfirst($k)], 'items' => []]; }
    $cols[$k]['items'][] = $r;
}
?>
<style>
  #energia-kanban-wrap .energia-kanban-column { background: color-mix(in srgb, var(--energia-status-color, var(--color-secondary)) 6%, var(--color-surface)); }
  #energia-kanban-wrap .energia-kanban-header { background: color-mix(in srgb, var(--energia-status-color, var(--color-tertiary)) 58%, var(--color-surface)); color: var(--color-primary); }
  #energia-kanban-wrap .energia-kanban-card { box-shadow: 0 1px 2px rgb(15 23 42 / .06); }
  #energia-kanban-wrap .energia-kanban-card:hover { transform: translateY(-1px); box-shadow: 0 7px 16px rgb(15 23 42 / .10); }
</style>
<div id="energia-kanban-wrap" class="grid grid-cols-1 xl:grid-cols-4 gap-4">
  <?php if ($totalRows > $kanbanLimit): ?><div class="xl:col-span-4 flex flex-col gap-2 rounded-lg border border-amber-500/30 bg-amber-500/5 px-4 py-3 text-sm text-secondary md:flex-row md:items-center md:justify-between"><p><strong class="text-primary">Kanban enfocado:</strong> muestra los <?php echo $kanbanLimit; ?> contratos con cambios más recientes de <?php echo $totalRows; ?> que cumplen el filtro.</p><button hx-get="router.php?view=energia_contratos&modo=lista" hx-target="#main-content" hx-include="#energia-q,#energia-estado,#energia-servicio,#energia-gerencia,#energia-director,#energia-manager,#energia-owner,#energia-desde,#energia-hasta,#energia-client-id-filter,#energia-archived,#energia-carrier-id-filter,#energia-carrier-payment-pending" class="shrink-0 rounded-md border border-amber-500/30 px-3 py-1.5 label-mono text-[9px] text-amber-700">Abrir vista avanzada completa</button></div><?php endif; ?>
  <?php foreach ($cols as $statusKey => $pack): $meta=$pack['meta']; $items=$pack['items']; $statusColor=trim((string)($meta['color'] ?? '')); $statusColor=preg_match('/^#[0-9a-fA-F]{3,8}$/', $statusColor) ? $statusColor : '#64748b'; ?>
    <section class="energia-kanban-column rounded-xl border border-secondary/15 border-t-4 p-3 min-h-[360px]" data-kanban-column="1" data-status="<?php echo s((string)$statusKey); ?>" style="--energia-status-color: <?php echo s($statusColor); ?>; border-top-color: <?php echo s($statusColor); ?>;">
      <header class="energia-kanban-header flex items-center justify-between gap-3 mb-3 rounded-lg px-3 py-2.5 shadow-xs">
        <h3 class="font-display font-bold uppercase text-sm truncate"><?php echo s((string)($meta['nombre'] ?? $statusKey)); ?></h3>
        <span data-kanban-column-count="1" class="inline-flex min-w-7 justify-center rounded-md bg-white/20 px-2 py-0.5 label-mono text-[10px]"><?php echo count($items); ?></span>
      </header>
      <div class="space-y-3 min-h-[280px]" data-kanban-body="1">
        <?php foreach ($items as $r): ?>
          <?php
            $service = (string) ($r['servicio'] ?? '');
            $cardData = json_decode((string) ($r['datos_json'] ?? ''), true);
            $cardData = is_array($cardData) ? $cardData : [];
            $serviceTone = match ($service) { 'luz' => 'bg-amber-500/10 text-amber-700 border-amber-500/25', 'gas' => 'bg-orange-500/10 text-orange-700 border-orange-500/25', 'caes' => 'bg-emerald-500/10 text-emerald-700 border-emerald-500/25', default => 'bg-sky-500/10 text-sky-700 border-sky-500/25' };
            $supplyCode = trim((string) ($r['cups'] ?? '')) !== '' ? (string) $r['cups'] : (string) ($r['cups_gas'] ?? '');
            $dueAt = trim((string) ($cardData['fecha_vencimiento_comercial'] ?? ''));
            $dueTs = $dueAt !== '' ? strtotime($dueAt) : false;
            $dueTone = $dueTs !== false && $dueTs < strtotime('today') ? 'text-rose-700 bg-rose-500/10 border-rose-500/25' : 'text-secondary bg-neutral/50 border-secondary/10';
          ?>
          <article class="energia-kanban-card rounded-lg border border-secondary/15 bg-surface p-3 transition-all <?php echo $canEditState ? 'cursor-move' : ''; ?>" draggable="<?php echo $canEditState ? 'true' : 'false'; ?>" data-kanban-card="1" data-id="<?php echo (int)$r['id']; ?>" data-status="<?php echo s((string)$statusKey); ?>">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0"><p class="truncate font-semibold text-sm text-primary"><?php echo s((string)$r['cliente_nombre']); ?></p><p class="mt-1 label-mono text-[9px] text-secondary"><?php echo s((string)$r['contrato_ref']); ?></p></div>
              <?php if ($canEdit): ?><button type="button" hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) $r['id']; ?>" hx-target="#main-content" class="shrink-0 p-1 text-secondary hover:text-tertiary" title="Editar contrato" aria-label="Editar contrato">✎</button><?php endif; ?>
            </div>
            <div class="mt-3 flex flex-wrap gap-1.5"><span class="inline-flex rounded-md border px-2 py-1 label-mono text-[8px] <?php echo $serviceTone; ?>"><?php echo s($serviceLabels[$service] ?? ucfirst($service)); ?></span><?php if (strtolower(trim((string) ($cardData['mantenimiento'] ?? 'no'))) === 'si'): ?><span class="inline-flex rounded-md border border-violet-500/25 bg-violet-500/10 px-2 py-1 label-mono text-[8px] text-violet-700">MANT.</span><?php endif; ?><?php if ((int) ($r['bloqueado'] ?? 0) === 1): ?><span class="inline-flex rounded-md border border-amber-500/25 bg-amber-500/10 px-2 py-1 label-mono text-[8px] text-amber-700">BLOQUEADO</span><?php endif; ?></div>
            <div class="mt-3 space-y-1.5 text-xs text-secondary"><p class="truncate"><span class="label-mono text-[8px] text-secondary/70">CÍA</span> · <?php echo s((string)($r['comercializadora_nombre'] ?? 'Sin comercializadora')); ?></p><?php if ($supplyCode !== ''): ?><p class="truncate label-mono text-[9px] text-secondary">CUPS · <?php echo s($supplyCode); ?></p><?php endif; ?><p class="truncate"><span class="label-mono text-[8px] text-secondary/70">COMERCIAL</span> · <?php echo s(trim((string) ($r['comercial_nombre'] ?? '')) !== '' ? (string) $r['comercial_nombre'] : 'Sin asignar'); ?></p></div>
            <div class="mt-3 flex flex-wrap items-center gap-1.5 label-mono text-[8px]"><?php if ($dueAt !== ''): ?><span class="rounded-md border px-2 py-1 <?php echo $dueTone; ?>" title="Vencimiento comercial">VENCE <?php echo s(energia_format_short_date($dueAt)); ?></span><?php elseif ((string) ($r['fecha_activacion'] ?? '') !== ''): ?><span class="rounded-md border border-emerald-500/20 bg-emerald-500/10 px-2 py-1 text-emerald-700">ACTIVO <?php echo s(energia_format_short_date((string) $r['fecha_activacion'])); ?></span><?php endif; ?><span class="ml-auto text-secondary/70" title="Último cambio">#<?php echo (int) $r['id']; ?></span></div>
            <?php if ((int) ($r['client_id'] ?? 0) <= 0): ?><p class="mt-2 label-mono text-[8px] text-amber-700">Sin cliente CRM enlazado</p><?php endif; ?>
            <div class="mt-3 flex flex-wrap gap-2 border-t border-secondary/10 pt-3">
              <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) $r['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-md border border-secondary/20 label-mono text-[9px] text-secondary">Abrir</button>
              <?php if ($canCreate): ?><button hx-get="router.php?view=energia_contrato_form&renew_from=<?php echo (int) $r['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-md border border-emerald-500/30 label-mono text-[9px] text-emerald-700">Renovar</button><?php endif; ?>
              <?php if ($canEdit && (int) ($r['client_id'] ?? 0) <= 0): ?><form hx-post="router.php?view=energia_contratos&action=sync_contract_client" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><button type="submit" class="px-3 py-1 rounded-md border border-amber-500/30 text-amber-700 label-mono text-[9px]">Vincular cliente</button></form><?php endif; ?>
              <?php if ($canDelete): ?><form hx-post="router.php?view=energia_contratos&action=delete_contract" hx-target="#main-content" hx-confirm="¿Archivar contrato?" class="inline"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><button type="submit" class="px-3 py-1 rounded-md border border-red-500/30 text-red-700 label-mono text-[9px]">Archivar</button></form><?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
</div>

<script>
(() => {
  const wrap = document.getElementById('energia-kanban-wrap');
  if (!wrap) return;
  const cards = Array.from(wrap.querySelectorAll('[data-kanban-card="1"]'));
  const cols = Array.from(wrap.querySelectorAll('[data-kanban-column="1"]'));
  if (!cards.length || !cols.length) return;
  const canDrag = <?php echo $canEditState ? 'true' : 'false'; ?>;
  const transitionPolicies = <?php echo $kanbanTransitionPoliciesJson; ?>;
  if (!canDrag) return;
  let dragging = null;
  const placeholder = document.createElement('div');
  placeholder.className = 'h-14 rounded-md border-2 border-dashed border-tertiary/40 bg-tertiary/5';
  const removePh = () => { if (placeholder.parentNode) placeholder.parentNode.removeChild(placeholder); };

  const toast = (type, message) => {
    if (window.CorePines && typeof window.CorePines.toast === 'function') {
      window.CorePines.toast({ type, message });
    }
  };
  const updateColumnCount = (column) => {
    const body = column?.querySelector('[data-kanban-body="1"]');
    const count = column?.querySelector('[data-kanban-column-count="1"]');
    if (body && count) count.textContent = String(body.querySelectorAll('[data-kanban-card="1"]').length);
  };
  const persist = async (card, status) => {
    const id = parseInt(card.dataset.id || '0', 10);
    if (!id || !status) return false;
    const policy = transitionPolicies[status] || {};
    if (policy.requires_motive || policy.requires_operational_date) {
      toast('warning', 'Este estado exige datos operativos. Abre el contrato para completar el cambio.');
      return false;
    }
    try {
      if (!window.htmx || typeof window.htmx.ajax !== 'function') throw new Error('HTMX no disponible');
      await window.htmx.ajax('POST', 'router.php?view=energia_contratos&action=update_contract_status', {
        swap: 'none',
        values: { id: String(id), status, source: 'kanban' }
      });
      return true;
    } catch (e) {
      toast('error', 'No se pudo guardar el estado del contrato.');
      return false;
    }
  };
  const moveCardToStatus = async (card, column, beforeNode = null) => {
    const targetBody = column?.querySelector('[data-kanban-body="1"]');
    const previousBody = card?.parentElement;
    const previousColumn = previousBody?.closest('[data-kanban-column="1"]');
    const previousStatus = card?.dataset.status || '';
    const nextSibling = card?.nextElementSibling || null;
    const nextStatus = column?.dataset.status || '';
    if (!card || !targetBody || !nextStatus || nextStatus === previousStatus) return;
    if (beforeNode && beforeNode.parentNode === targetBody) targetBody.insertBefore(card, beforeNode); else targetBody.appendChild(card);
    card.dataset.status = nextStatus;
    updateColumnCount(previousColumn);
    updateColumnCount(column);
    if (!await persist(card, nextStatus)) {
      if (previousBody) previousBody.insertBefore(card, nextSibling);
      card.dataset.status = previousStatus;
      updateColumnCount(previousColumn);
      updateColumnCount(column);
      return;
    }
    toast('success', 'Estado del contrato actualizado.');
  };

  cards.forEach((c) => {
    c.addEventListener('dragstart', () => { dragging = c; c.dataset.kanbanDragging = '1'; c.classList.add('opacity-70'); });
    c.addEventListener('dragend', () => { if (dragging) { dragging.classList.remove('opacity-70'); delete dragging.dataset.kanbanDragging; } dragging = null; removePh(); });
    c.addEventListener('contextmenu', (event) => {
      if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
      event.preventDefault();
      const currentStatus = c.dataset.status || '';
      const contractId = parseInt(c.dataset.id || '0', 10);
      const menuItems = [{
        label: 'Abrir contrato',
        onClick: () => {
          if (contractId > 0 && window.htmx) window.htmx.ajax('GET', 'router.php?view=energia_contrato_detalle&id=' + contractId, { target: '#main-content', swap: 'innerHTML' });
        }
      }, { separator: true }];
      cols.filter((column) => (column.dataset.status || '') !== currentStatus).forEach((column) => {
        const label = column.querySelector('.energia-kanban-header h3')?.textContent?.trim() || 'estado';
        const targetStatus = column.dataset.status || '';
        const policy = transitionPolicies[targetStatus] || {};
        if (policy.requires_motive || policy.requires_operational_date) {
          menuItems.push({ label: 'Abrir para mover a ' + label, onClick: () => {
            if (contractId > 0 && window.htmx) window.htmx.ajax('GET', 'router.php?view=energia_contrato_detalle&id=' + contractId, { target: '#main-content', swap: 'innerHTML' });
          } });
        } else {
          menuItems.push({ label: 'Mover a ' + label, onClick: () => { void moveCardToStatus(c, column); } });
        }
      });
      window.CorePines.openContextMenu({ x: event.clientX, y: event.clientY, items: menuItems });
    });
  });

  cols.forEach((col) => {
    const body = col.querySelector('[data-kanban-body="1"]');
    if (!body) return;
    col.addEventListener('dragover', (e) => {
      e.preventDefault();
      if (!dragging) return;
      const after = Array.from(body.querySelectorAll('[data-kanban-card="1"]')).find((el) => {
        const rect = el.getBoundingClientRect();
        return e.clientY < rect.top + rect.height / 2;
      });
      if (after) body.insertBefore(placeholder, after); else body.appendChild(placeholder);
    });
    col.addEventListener('drop', async (e) => {
      e.preventDefault();
      if (!dragging) return;
      const newStatus = col.dataset.status || '';
      const oldStatus = dragging.dataset.status || '';
      const beforeNode = placeholder.parentNode === body ? placeholder : null;
      if (newStatus && newStatus !== oldStatus) {
        await moveCardToStatus(dragging, col, beforeNode);
      } else if (beforeNode) {
        body.insertBefore(dragging, beforeNode);
      } else {
        body.appendChild(dragging);
      }
      removePh();
    });
  });
})();
</script>
