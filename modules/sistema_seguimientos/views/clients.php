<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';
gpc_guard_view($pdo, 'gpc_clients');

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$clientGroupId = $current_group_id ?? null;
$canCreateClient = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_clients.crear', $clientGroupId);
$canEditClient = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_clients.editar', $clientGroupId);
$canDeleteClient = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_clients.eliminar', $clientGroupId);
$canExportClients = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_clients.exportar', $clientGroupId);

$q = trim((string)($_GET['q'] ?? ''));
$fSector = (int)($_GET['sector'] ?? 0);
$mode = (string)($_GET['mode'] ?? 'list');
$editId = (int)($_GET['id'] ?? 0);

$sectors = gpc_sectors($pdo);

$where = []; $params = [];
if ($q !== '') {
    $where[] = "(c.name LIKE ? OR c.company LIKE ? OR c.email LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($fSector > 0) { $where[] = "c.sector_id = ?"; $params[] = $fSector; }
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$clients = [];
try {
    $sql = "SELECT c.id, c.prospect_id, c.name, c.company, c.email, c.phone, c.address, c.province, c.sector_id, c.registered_at,
                   s.name AS sector_name, s.color AS sector_color
            FROM mod_gpc_clients c
            LEFT JOIN mod_gpc_sectors s ON s.id = c.sector_id
            $whereSql
            ORDER BY c.registered_at DESC, c.id DESC";
    $st = $pdo->prepare($sql); $st->execute($params);
    $clients = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$editing = null;
if ($mode === 'new' && $editId > 0) {
    try {
        $st = $pdo->prepare("SELECT * FROM mod_gpc_clients WHERE id = ? LIMIT 1");
        $st->execute([$editId]);
        $editing = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {}
}
?>
<div data-module-root="gestion_prospectos_clientes" class="space-y-5">
    <?php echo gpc_render_module_header('gpc_clients', 'Clientes', 'Cartera oficial. Recibe prospectos cuando se convierten.', $flash); ?>

    <?php $activeF = ($fSector > 0 ? 1 : 0); ?>
    <section class="bg-surface rounded-lg border border-secondary/15 p-3" x-data="{ filtersOpen: false }">
        <form method="get" class="space-y-2"
              hx-get="<?php echo s(gpc_url('gpc_clients')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
              hx-trigger="change from:select, keyup changed delay:300ms from:input[name='q'], submit">
            <input type="hidden" name="view" value="gpc_clients">
            <div class="flex items-center gap-2">
                <div class="relative flex-1">
                    <label for="gpc-clients-query" class="sr-only">Buscar clientes</label>
                    <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary pointer-events-none"></i>
                    <input id="gpc-clients-query" type="search" name="q" value="<?php echo s($q); ?>" placeholder="Buscar nombre, empresa o email"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> pl-8 pr-3">
                </div>
                <button type="button" @click="filtersOpen = !filtersOpen"
                        :aria-pressed="filtersOpen.toString()"
                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> <?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?> shrink-0">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                    Filtros
                    <?php if ($activeF > 0): ?>
                        <span data-ds-component="badge" data-ds-accent="info" data-ds-accent-role="badge" class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo $activeF; ?></span>
                    <?php endif; ?>
                </button>
                <?php if ($canCreateClient): ?>
                    <a href="<?php echo s(gpc_url('gpc_clients', ['mode' => 'new'])); ?>"
                       hx-get="<?php echo s(gpc_url('gpc_clients', ['mode' => 'new'])); ?>"
                       hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                       class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> shrink-0" data-motion-pop="1">
                        <i data-lucide="user-plus" class="w-3.5 h-3.5" aria-hidden="true"></i>
                        Registrar
                    </a>
                <?php endif; ?>
                <?php if ($canExportClients): ?>
                    <a href="<?php echo s(gpc_url('gpc_clients', ['action' => 'client_export'])); ?>" target="_blank"
                       class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> shrink-0">
                        <i data-lucide="download" class="w-3.5 h-3.5" aria-hidden="true"></i> Exportar
                    </a>
                <?php endif; ?>
                <a href="<?php echo s(gpc_url('gpc_forecast')); ?>"
                   hx-get="<?php echo s(gpc_url('gpc_forecast')); ?>"
                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> shrink-0">
                    <i data-lucide="trending-up" class="w-3.5 h-3.5" aria-hidden="true"></i> Forecast
                </a>
            </div>
            <div x-show="filtersOpen" x-cloak x-collapse class="grid grid-cols-1 md:grid-cols-3 gap-2 pt-2 border-t border-secondary/10">
                <div>
                    <label for="gpc-clients-sector-filter" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Sector heredado</label>
                    <select id="gpc-clients-sector-filter" name="sector" data-core-select
                            class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                        <option value="0">— Todos —</option>
                        <?php foreach ($sectors as $sec): ?>
                            <option value="<?php echo (int)$sec['id']; ?>" <?php echo $fSector === (int)$sec['id'] ? 'selected' : ''; ?>><?php echo s((string)$sec['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </form>
    </section>

    <?php if ($mode === 'new' && ($editing ? $canEditClient : $canCreateClient)): ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-5">
            <h3 class="font-display font-bold text-primary text-base mb-3"><?php echo $editing ? 'Editar cliente' : 'Registrar cliente'; ?></h3>
            <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-3"
                  hx-post="<?php echo s(gpc_url('gpc_clients', ['action' => $editing ? 'client_update' : 'client_create'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <?php if ($editing): ?>
                    <input type="hidden" name="id" value="<?php echo (int)$editing['id']; ?>">
                <?php endif; ?>
                <div class="md:col-span-6">
                    <label for="gpc-client-name" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                    <input id="gpc-client-name" required type="text" name="name" value="<?php echo s((string)($editing['name'] ?? '')); ?>"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                </div>
                <div class="md:col-span-6">
                    <label for="gpc-client-company" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Empresa</label>
                    <input id="gpc-client-company" type="text" name="company" value="<?php echo s((string)($editing['company'] ?? '')); ?>"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                </div>
                <div class="md:col-span-6">
                    <label for="gpc-client-email" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Email</label>
                    <input id="gpc-client-email" type="email" name="email" value="<?php echo s((string)($editing['email'] ?? '')); ?>"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                </div>
                <div class="md:col-span-3">
                    <label for="gpc-client-phone" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Teléfono</label>
                    <input id="gpc-client-phone" type="tel" name="phone" value="<?php echo s((string)($editing['phone'] ?? '')); ?>"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                </div>
                <div class="md:col-span-3">
                    <label for="gpc-client-sector" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Sector</label>
                    <select id="gpc-client-sector" name="sector_id" data-core-select
                            class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-0.5">
                        <option value="0">— Sin sector —</option>
                        <?php foreach ($sectors as $sec): ?>
                            <option value="<?php echo (int)$sec['id']; ?>" <?php echo (int)($editing['sector_id'] ?? 0) === (int)$sec['id'] ? 'selected' : ''; ?>><?php echo s((string)$sec['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-12">
                    <label for="gpc-client-notes" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Notas</label>
                    <textarea id="gpc-client-notes" name="notes" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-0.5"><?php echo s((string)($editing['notes'] ?? '')); ?></textarea>
                </div>
                <div class="md:col-span-12 flex justify-end gap-2 pt-2 border-t border-secondary/10">
                    <a href="<?php echo s(gpc_url('gpc_clients')); ?>"
                       hx-get="<?php echo s(gpc_url('gpc_clients')); ?>"
                       hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                       class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</a>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>" data-motion-pop="1">
                        <?php echo $editing ? 'Guardar cambios' : 'Crear cliente'; ?>
                    </button>
                </div>
            </form>
        </section>
    <?php elseif ($mode === 'new'): ?>
        <section role="status" data-ds-accent="warning" class="bg-warning/10 border border-warning/30 rounded-lg p-4 text-[13px] text-primary">
            No tienes permiso para <?php echo $editing ? 'editar este cliente' : 'registrar clientes'; ?>.
            <a href="<?php echo s(gpc_url('gpc_clients')); ?>" hx-get="<?php echo s(gpc_url('gpc_clients')); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> ml-2">Volver a clientes</a>
        </section>
    <?php else: ?>
        <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden">
            <table class="w-full text-[13px]">
                <thead class="bg-neutral/60 text-[10px] label-mono text-secondary uppercase">
                    <tr>
                        <th class="text-left px-3 py-2">Cliente</th>
                        <th class="text-left px-3 py-2">Empresa</th>
                        <th class="text-left px-3 py-2">Contacto</th>
                        <th class="text-left px-3 py-2">Sector</th>
                        <th class="text-left px-3 py-2">Alta</th>
                        <th class="text-right px-3 py-2">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10" data-auto-animate="1">
                    <?php if (!$clients): ?>
                        <tr><td colspan="6" class="px-3 py-6 text-center text-secondary text-[12px]">Sin clientes todavía. Convierte un prospecto desde Kanban o Seguimiento para crear el primero.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($clients as $c): ?>
                        <tr class="hover:bg-neutral/30">
                            <td class="px-3 py-2">
                                <p class="font-semibold text-primary"><?php echo s((string)$c['name']); ?></p>
                                <?php if (!empty($c['prospect_id'])): ?>
                                    <p class="text-[10px] text-secondary">← desde prospecto #<?php echo (int)$c['prospect_id']; ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2 text-secondary"><?php echo s((string)($c['company'] ?? '')); ?></td>
                            <td class="px-3 py-2">
                                <?php if (!empty($c['email'])): ?><p class="text-[11px]"><?php echo s((string)$c['email']); ?></p><?php endif; ?>
                                <?php if (!empty($c['phone'])): ?><p class="text-[11px] text-secondary"><?php echo s((string)$c['phone']); ?></p><?php endif; ?>
                            </td>
                            <td class="px-3 py-2">
                                <?php if (!empty($c['sector_name'])): ?>
                                    <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge"
                                          class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>">
                                        <span class="w-1.5 h-1.5 rounded-full" style="background-color: <?php echo s((string)$c['sector_color']); ?>"></span>
                                        <?php echo s((string)$c['sector_name']); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2 text-[11px] text-secondary"><?php echo s((string)$c['registered_at']); ?></td>
                            <td class="px-3 py-2 text-right">
                                <?php if ($canEditClient): ?>
                                    <a href="<?php echo s(gpc_url('gpc_clients', ['mode' => 'new', 'id' => $c['id']])); ?>"
                                       hx-get="<?php echo s(gpc_url('gpc_clients', ['mode' => 'new', 'id' => $c['id']])); ?>"
                                       hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                       class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" aria-label="Editar cliente <?php echo s((string) $c['name']); ?>" title="Editar">
                                        <i data-lucide="pencil" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($canDeleteClient): ?>
                                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_clients', ['action' => 'client_delete'])); ?>"
                                          hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este cliente?">
                                        <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                        <button type="submit" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Eliminar cliente <?php echo s((string) $c['name']); ?>" title="Eliminar">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>
</div>
<?php echo gpc_enter_to_next_script(); ?>
