<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/services_billing.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = (bool) ($module_action_result['ok'] ?? false);
    $actionError = $module_action_result['error'] ?? null;
}

$selectedClientId = (int) ($_GET['client_id'] ?? 0);
if (isset($module_action_result['selected_client_id'])) {
    $selectedClientId = (int) $module_action_result['selected_client_id'];
}
$serviciosTab = strtolower(trim((string) ($_POST['tab'] ?? $_GET['tab'] ?? 'servicios')));
if (!in_array($serviciosTab, ['servicios', 'historial'], true)) {
    $serviciosTab = 'servicios';
}

$driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$processedCycles = 0;

$clients = [];
$services = [];
$history = [];
$serviceMediaCountMap = [];

try {
    it_services_ensure_schema($pdo);
    $processedCycles = it_services_process_due_billings($pdo);

    $clientsStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1200');
    $clients = $clientsStmt ? ($clientsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $servicesSql = "
        SELECT
            s.id,
            s.client_id,
            c.name AS client_name,
            s.service_name,
            s.service_type,
            s.price_amount,
            s.recurrence_interval,
            s.recurrence_unit,
            s.started_at,
            s.last_billed_at,
            s.next_charge_at,
            s.status,
            s.notes
        FROM mod_it_client_services s
        INNER JOIN clients c ON c.id = s.client_id
        WHERE s.billing_mode = 'recurrente'
    ";

    if ($selectedClientId > 0) {
        $servicesSql .= ' AND s.client_id = :client_id ';
    }

    if ($driver === 'sqlite') {
        $servicesSql .= ' ORDER BY s.status ASC, date(s.next_charge_at) ASC, s.id DESC';
    } else {
        $servicesSql .= ' ORDER BY s.status ASC, s.next_charge_at ASC, s.id DESC';
    }

    $servicesStmt = $pdo->prepare($servicesSql);
    if ($selectedClientId > 0) {
        $servicesStmt->execute([':client_id' => $selectedClientId]);
    } else {
        $servicesStmt->execute();
    }
    $services = $servicesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($services !== []) {
        $serviceIds = [];
        foreach ($services as $row) {
            $sid = (int) ($row['id'] ?? 0);
            if ($sid > 0) {
                $serviceIds[] = $sid;
            }
        }
        if ($serviceIds !== []) {
            $ph = implode(',', array_fill(0, count($serviceIds), '?'));
            $mcStmt = $pdo->prepare("
                SELECT entity_id, COUNT(*) AS total
                FROM core_media
                WHERE entity_type = 'it_service'
                  AND entity_id IN ($ph)
                GROUP BY entity_id
            ");
            $mcStmt->execute($serviceIds);
            foreach (($mcStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $mc) {
                $serviceMediaCountMap[(int) ($mc['entity_id'] ?? 0)] = (int) ($mc['total'] ?? 0);
            }
        }
    }

    $historySql = "
        SELECT
            h.id,
            h.service_id,
            h.client_id,
            c.name AS client_name,
            s.service_name,
            h.billed_for_date,
            h.billed_amount,
            h.status,
            h.created_at
        FROM mod_it_service_billing_history h
        INNER JOIN clients c ON c.id = h.client_id
        LEFT JOIN mod_it_client_services s ON s.id = h.service_id
    ";
    if ($selectedClientId > 0) {
        $historySql .= ' WHERE h.client_id = :client_id ';
    }
    if ($driver === 'sqlite') {
        $historySql .= ' ORDER BY date(h.billed_for_date) DESC, h.id DESC LIMIT 80';
    } else {
        $historySql .= ' ORDER BY h.billed_for_date DESC, h.id DESC LIMIT 80';
    }

    $historyStmt = $pdo->prepare($historySql);
    if ($selectedClientId > 0) {
        $historyStmt->execute([':client_id' => $selectedClientId]);
    } else {
        $historyStmt->execute();
    }
    $history = $historyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar la vista de servicios TI.';
    error_log('Error it servicios panel: ' . $e->getMessage());
}

$stats = [
    'total' => 0,
    'active' => 0,
    'due_today' => 0,
    'monthly_amount' => 0.0,
];
foreach ($services as $row) {
    $stats['total']++;
    $status = strtolower(trim((string) ($row['status'] ?? '')));
    if ($status === 'activo') {
        $stats['active']++;
    }
    $next = trim((string) ($row['next_charge_at'] ?? ''));
    if ($next !== '' && $next <= $today) {
        $stats['due_today']++;
    }
    $amount = isset($row['price_amount']) ? (float) $row['price_amount'] : 0.0;
    if ($status === 'activo') {
        $stats['monthly_amount'] += $amount;
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'IT Servicios';
    $moduleHeroDescription = 'Servicios contratados por cliente con ciclo, próxima facturación y cierre automático de ciclos vencidos.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section class="space-y-5" x-data="{ svcTab: '<?php echo s($serviciosTab); ?>' }">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Operación ejecutada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($processedCycles > 0): ?>
        <div class="bg-sky-500/10 border border-sky-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-sky-700">Se cerraron automáticamente <?php echo $processedCycles; ?> ciclo(s) vencido(s) y se registraron como "facturado".</p>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        <article class="bg-surface border border-secondary/10 rounded-lg p-4">
            <p class="label-mono text-[10px] text-secondary">Servicios recurrentes</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) $stats['total']; ?></p>
        </article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4">
            <p class="label-mono text-[10px] text-secondary">Activos</p>
            <p class="text-3xl font-display font-bold text-emerald-700"><?php echo (int) $stats['active']; ?></p>
        </article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4">
            <p class="label-mono text-[10px] text-secondary">Vencen hoy o antes</p>
            <p class="text-3xl font-display font-bold text-amber-700"><?php echo (int) $stats['due_today']; ?></p>
        </article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4">
            <p class="label-mono text-[10px] text-secondary">Importe activo (€)</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo number_format((float) $stats['monthly_amount'], 2, ',', '.'); ?></p>
        </article>
    </div>

    <section class="bg-surface border border-secondary/10 rounded-lg p-4 space-y-3">
        <p class="label-mono text-[10px] text-secondary">Este filtro de cliente se aplica a las dos pestañas de abajo.</p>
        <form hx-get="router.php?view=it_servicios" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" :value="svcTab">
                <input type="hidden" name="view" value="it_servicios">
                <label class="label-mono text-[10px] text-secondary">Cliente</label>
                <select name="client_id" class="bg-neutral px-2 py-1 rounded-md text-xs border border-secondary/20 focus:border-tertiary outline-hidden min-w-[220px]">
                    <option value="0">Todos</option>
                    <?php foreach ($clients as $client): ?>
                        <?php $cid = (int) ($client['id'] ?? 0); ?>
                        <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary">Filtrar</button>
            </form>
        <?php if ($selectedClientId > 0): ?>
            <div class="rounded-md border border-secondary/20 bg-neutral/20 px-3 py-2 flex items-center justify-between gap-2">
                <p class="label-mono text-[10px] text-secondary">Contexto activo: cliente #<?php echo (int) $selectedClientId; ?></p>
                <button
                    hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $selectedClientId; ?>&tab=it_services"
                    hx-target="#main-content"
                    class="px-3 py-1 rounded-xs border border-secondary/20 text-primary label-mono text-[9px] hover:text-tertiary hover:border-tertiary/30 transition-all"
                >Abrir Espacio TI del cliente</button>
            </div>
        <?php endif; ?>
    </section>

    <div class="flex flex-wrap gap-6 border-b border-secondary/10 overflow-x-auto">
        <button type="button" @click="svcTab = 'servicios'" role="tab" :aria-selected="svcTab === 'servicios'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Servicios <span class="label-mono text-[9px] text-secondary">(<?php echo count($services); ?>)</span></button>
        <button type="button" @click="svcTab = 'historial'" role="tab" :aria-selected="svcTab === 'historial'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Historial facturado <span class="label-mono text-[9px] text-secondary">(<?php echo count($history); ?>)</span></button>
    </div>

    <section x-show="svcTab === 'servicios'" class="space-y-4">
        <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
            <details>
            <summary class="list-none inline-flex px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight cursor-pointer">Nuevo servicio</summary>
            <form hx-post="router.php?view=it_servicios&action=create_service" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-3">
<input type="hidden" name="tab" :value="svcTab">
                <?php if ($selectedClientId > 0): ?>
                    <input type="hidden" name="client_id" value="<?php echo (int) $selectedClientId; ?>">
                    <div class="block md:col-span-2">
                        <span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span>
                        <div class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 text-primary">
                            <?php
                            $selectedClientLabel = 'Cliente #' . (int) $selectedClientId;
                            foreach ($clients as $client) {
                                if ((int) ($client['id'] ?? 0) === $selectedClientId) {
                                    $selectedClientLabel = (string) ($client['name'] ?? $selectedClientLabel);
                                    break;
                                }
                            }
                            echo s($selectedClientLabel);
                            ?>
                        </div>
                    </div>
                <?php else: ?>
                    <label class="block md:col-span-2">
                        <span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span>
                        <select name="client_id" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="">Seleccionar cliente</option>
                            <?php foreach ($clients as $client): ?>
                                <?php $cid = (int) ($client['id'] ?? 0); ?>
                                <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label class="block md:col-span-2">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Nombre del servicio</span>
                    <input type="text" name="service_name" required placeholder="Ej: Mantenimiento Web Pro" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Tipo</span>
                    <select name="service_type" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="web">Web</option>
                        <option value="hosting">Hosting</option>
                        <option value="dominio">Dominio</option>
                        <option value="licencias">Licencias</option>
                        <option value="cloud">Cloud</option>
                        <option value="soporte">Soporte</option>
                        <option value="otro">Otro</option>
                    </select>
                </label>
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Precio base (€)</span>
                    <input type="text" name="price_amount" placeholder="100.00" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Cada</span>
                    <input type="number" name="recurrence_interval" min="1" value="1" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Unidad</span>
                    <select name="recurrence_unit" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="month">Mes(es)</option>
                        <option value="week">Semana(s)</option>
                        <option value="day">Día(s)</option>
                        <option value="year">Año(s)</option>
                    </select>
                </label>
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Inicio</span>
                    <input type="text" name="started_at" data-core-datepicker data-core-datepicker-placeholder="Inicio" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Próxima facturación</span>
                    <input type="text" name="next_charge_at" data-core-datepicker data-core-datepicker-placeholder="Próximo cobro" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label class="block">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Estado</span>
                    <select name="status" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="activo">Activo</option>
                        <option value="pausa">Pausa</option>
                        <option value="baja">Baja</option>
                    </select>
                </label>
                <label class="block md:col-span-3">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Descripción</span>
                    <textarea name="notes" rows="2" placeholder="¿Qué incluye este servicio?" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea>
                </label>
                <input type="hidden" name="billing_mode" value="recurrente">
                <div class="md:col-span-4 flex justify-end">
                    <button type="submit" class="px-5 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar servicio</button>
                </div>
            </form>
        </details>
        </section>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10 flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Servicios recurrentes contratados</h3>
            <span class="label-mono text-[10px] text-secondary"><?php echo (int) count($services); ?> registro(s)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Servicio</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Precio</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Recurrencia</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Próxima facturación</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Estado</th>
                        <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($services)): ?>
                        <tr><td colspan="7" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin servicios recurrentes para los filtros actuales.</td></tr>
                    <?php else: ?>
                        <?php foreach ($services as $service): ?>
                            <?php
                            $serviceId = (int) ($service['id'] ?? 0);
                            $clientId = (int) ($service['client_id'] ?? 0);
                            $status = strtolower(trim((string) ($service['status'] ?? '')));
                            $nextCharge = trim((string) ($service['next_charge_at'] ?? ''));
                            $interval = max(1, (int) ($service['recurrence_interval'] ?? 1));
                            $unit = (string) ($service['recurrence_unit'] ?? 'month');
                            $isOverdue = ($nextCharge !== '' && $status === 'activo' && $nextCharge <= $today);
                            ?>
                            <tr>
                                <td class="px-4 py-3 text-sm text-primary">
                                    <button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo $clientId; ?>" hx-target="#main-content" class="hover:underline text-left"><?php echo s((string) ($service['client_name'] ?? 'Cliente')); ?></button>
                                </td>
                                <td class="px-4 py-3 text-sm text-primary">
                                    <p class="font-semibold"><?php echo s((string) ($service['service_name'] ?? 'Servicio')); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($service['service_type'] ?? '')); ?></p>
                                </td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary">€<?php echo number_format((float) ($service['price_amount'] ?? 0), 2, ',', '.'); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s(it_services_cycle_label($interval, $unit)); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] <?php echo $isOverdue ? 'text-amber-700' : 'text-secondary'; ?>"><?php echo s($nextCharge !== '' ? $nextCharge : '-'); ?></td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo $status === 'activo' ? 'bg-emerald-500/10 border border-emerald-500/30 text-emerald-700' : ($status === 'pausa' ? 'bg-amber-500/10 border border-amber-500/30 text-amber-700' : 'bg-slate-500/10 border border-slate-500/30 text-slate-700'); ?>"><?php echo s($status); ?></span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <button
                                        type="button"
                                        class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary mr-1 it-open-service-media"
                                        data-service-id="<?php echo $serviceId; ?>"
                                    >Medios (<?php echo (int) ($serviceMediaCountMap[$serviceId] ?? 0); ?>)</button>
                                    <button
                                        hx-get="router.php?view=clientes&modo=detalle&id=<?php echo $clientId; ?>&tab=it_services"
                                        hx-target="#main-content"
                                        class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-primary mr-1"
                                    >Espacio TI</button>
                                    <form hx-post="router.php?view=it_servicios&action=delete_service" hx-target="#main-content" hx-swap="innerHTML" class="inline" hx-confirm="¿Eliminar servicio recurrente?">
                                        <input type="hidden" name="id" value="<?php echo $serviceId; ?>">
                                        <input type="hidden" name="client_id" value="<?php echo $selectedClientId; ?>">
                                        <button type="submit" class="px-3 py-1 rounded-xs label-mono text-[9px] border border-red-500/30 bg-red-500/10 text-red-700">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    </section>

    <section x-show="svcTab === 'historial'" class="space-y-4">
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10 flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Historial facturado</h3>
            <span class="label-mono text-[10px] text-secondary"><?php echo (int) count($history); ?> registro(s)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Servicio</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Fecha facturada</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Importe</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($history === []): ?>
                        <tr><td colspan="5" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Aún no hay ciclos facturados.</td></tr>
                    <?php else: ?>
                        <?php foreach ($history as $row): ?>
                            <tr>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['client_name'] ?? 'Cliente')); ?></td>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['service_name'] ?? 'Servicio')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['billed_for_date'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary">€<?php echo number_format((float) ($row['billed_amount'] ?? 0), 2, ',', '.'); ?></td>
                                <td class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] bg-emerald-500/10 border border-emerald-500/30 text-emerald-700"><?php echo s((string) ($row['status'] ?? 'facturado')); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    </section>
</section>
<script>
(() => {
    const serviceButtons = document.querySelectorAll('.it-open-service-media[data-service-id]');
    serviceButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const serviceId = parseInt(String(btn.getAttribute('data-service-id') || '0'), 10) || 0;
            if (serviceId <= 0) return;
            if (typeof window.coreOpenMediaPicker === 'function') {
                window.coreOpenMediaPicker({
                    entityType: 'it_service',
                    entityId: serviceId,
                    contextTitle: 'Servicio TI #' + serviceId,
                    targetInputId: '',
                    targetLabelId: ''
                });
                return;
            }
            alert('No se pudo abrir Medios en este momento.');
        });
    });
})();
</script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
