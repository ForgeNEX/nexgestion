<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

gt_workshop_ensure_operational_schema($pdo);
$settings = gt_settings_get($pdo);

$assignedUserId = (int) ($_GET['assigned_user_id'] ?? 0);
$eventKind = trim((string) ($_GET['event_kind'] ?? ''));
$staffUsers = gt_fetch_active_users_basic($pdo, 250);
$allowedKinds = ['opened', 'delivery', 'payment_due'];
if ($eventKind !== '' && !in_array($eventKind, $allowedKinds, true)) {
    $eventKind = '';
}

$rows = [];
$calendarEvents = [];
$todayOpenings = 0;
$nextDeliveries = 0;
$lateDeliveries = 0;
$duePayments = 0;

try {
    $where = [];
    $params = [];

    // Permisos por rol: sin «Ver órdenes de otros», solo las asignadas o con tareas propias.
    $gtpHook = __DIR__ . '/../lib/permisos.php';
    if (is_file($gtpHook)) {
        require_once $gtpHook;
        if (function_exists('gt_perm_filtro_asignadas')) {
            [$gtpSql, $gtpParams] = gt_perm_filtro_asignadas($pdo, 'o');
            if ($gtpSql !== '') {
                $where[] = $gtpSql;
                $params += $gtpParams;
            }
        }
    }
    if ($assignedUserId > 0) {
        $where[] = 'o.assigned_user_id = :assigned_user_id';
        $params[':assigned_user_id'] = $assignedUserId;
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = $pdo->prepare("
        SELECT
            o.id,
            o.public_code,
            o.status,
            o.opened_at,
            o.promised_delivery_at,
            o.payment_status,
            o.payment_due_at,
            o.assigned_user_id,
            o.breakdown_reason,
            c.name AS client_name,
            v.plate,
            v.brand,
            v.model,
            u.name AS assigned_user_name
        FROM mod_gt_work_orders o
        INNER JOIN clients c ON c.id = o.client_id
        INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
        LEFT JOIN users u ON u.id = o.assigned_user_id
        {$whereSql}
        ORDER BY o.updated_at DESC
        LIMIT 800
    ");
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $rows = [];
}

require_once __DIR__ . '/../lib/panel_indicadores.php';
$todayStart = strtotime(date('Y-m-d 00:00:00'));
$todayEnd = strtotime(date('Y-m-d 23:59:59'));
$next7End = strtotime('+7 days 23:59:59');
// Un solo vocabulario: el detalle del evento muestra la FASE del flujo (sin flujo, el estado).
$agendaFases = gtpi_fases($pdo) !== null;
$agendaFaseInfo = gtpi_fases_de_ordenes($pdo, $rows, $settings);

// Eventos para FullCalendar: fecha ISO 8601 local («2026-09-29T10:00:00»; duración por defecto 1 h)
// y color por clase (tokens del tema) en lugar de hex.
$makeEvent = static function (string $id, string $title, int $startTs, string $kind, array $meta = [], bool $late = false): array {
    return [
        'id' => $id,
        'title' => $title,
        'start' => date('Y-m-d\TH:i:s', $startTs),
        'allDay' => false,
        'classNames' => ['gt-agenda-ev', 'gt-agenda-ev--' . ($late ? 'late' : $kind)],
        'extendedProps' => array_merge(['kind' => $kind], $meta),
    ];
};

foreach ($rows as $row) {
    $orderId = (int) ($row['id'] ?? 0);
    $plate = trim((string) ($row['plate'] ?? ''));
    $clientName = trim((string) ($row['client_name'] ?? ''));
    $statusLabel = isset($agendaFaseInfo[$orderId]) ? gtpi_etiqueta($agendaFaseInfo[$orderId]) : gt_status_label($settings, (string) ($row['status'] ?? 'recibido'));
    $vehicle = trim($plate . ' · ' . (string) ($row['brand'] ?? '') . ' ' . (string) ($row['model'] ?? ''));
    $commonMeta = [
        'order_id' => $orderId,
        'public_code' => (string) ($row['public_code'] ?? ''),
        'client_name' => $clientName,
        'vehicle' => $vehicle,
        'status_label' => $statusLabel,
        'assigned_user_name' => (string) ($row['assigned_user_name'] ?? ''),
        'reason' => (string) ($row['breakdown_reason'] ?? ''),
    ];

    $openedTs = gt_panel_fecha_ts((string) ($row['opened_at'] ?? ''));
    if ($openedTs !== null && ($eventKind === '' || $eventKind === 'opened')) {
        $calendarEvents[] = $makeEvent('opened-' . $orderId, 'Recepción · ' . $plate, $openedTs, 'opened', $commonMeta);
        if ($openedTs >= $todayStart && $openedTs <= $todayEnd) {
            $todayOpenings++;
        }
    }

    $promisedTs = gt_panel_fecha_ts((string) ($row['promised_delivery_at'] ?? ''));
    if ($promisedTs !== null && ($eventKind === '' || $eventKind === 'delivery')) {
        $isLate = $promisedTs < time() && (string) ($row['status'] ?? '') !== 'entregado';
        $calendarEvents[] = $makeEvent('delivery-' . $orderId, 'Entrega · ' . $plate, $promisedTs, 'delivery', $commonMeta, $isLate);
        if ($promisedTs >= $todayStart && $promisedTs <= $next7End && (string) ($row['status'] ?? '') !== 'entregado') {
            $nextDeliveries++;
        }
        if ($isLate) {
            $lateDeliveries++;
        }
    }

    $paymentTs = gt_panel_fecha_ts((string) ($row['payment_due_at'] ?? ''));
    $paymentStatus = trim((string) ($row['payment_status'] ?? 'pending'));
    if ($paymentTs !== null && $paymentStatus !== 'paid' && ($eventKind === '' || $eventKind === 'payment_due')) {
        $calendarEvents[] = $makeEvent('payment-' . $orderId, 'Cobro · ' . $plate, $paymentTs, 'payment_due', $commonMeta);
        if ($paymentTs <= $next7End) {
            $duePayments++;
        }
    }
}

$calendarPayload = json_encode($calendarEvents, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<div class="space-y-6" id="gt-agenda-root">
    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-2" data-guia="agenda-accesos">
            <button type="button" hx-get="router.php?view=gt_recepcion" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase" hx-push-url="admin.php?view=gt_recepcion">Nueva recepción</button>
            <button type="button" hx-get="router.php?view=gt_panel" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase" hx-push-url="admin.php?view=gt_panel">Volver al panel</button>
        </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'default';
        $moduleHeroTitle = 'Agenda Taller';
        $moduleHeroDescription = 'Compromisos de entrega, recepciones y cobros próximos en una sola vista.';
        require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gt_agenda'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3" data-guia="agenda-tarjetas">
        <article class="rounded-lg border border-secondary/15 bg-surface p-4"><p class="label-mono text-[10px] text-secondary">Recepciones hoy</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $todayOpenings; ?></p></article>
        <article class="rounded-lg border border-amber-500/25 bg-amber-500/10 p-4"><p class="label-mono text-[10px] text-amber-700">Entregas 7 días</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $nextDeliveries; ?></p></article>
        <article class="rounded-lg border border-red-500/25 bg-red-500/10 p-4"><p class="label-mono text-[10px] text-red-700">Entregas vencidas</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $lateDeliveries; ?></p></article>
        <article class="rounded-lg border border-sky-500/25 bg-sky-500/10 p-4"><p class="label-mono text-[10px] text-sky-700">Cobros próximos</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $duePayments; ?></p></article>
    </section>

    <form hx-get="router.php?view=gt_agenda" hx-target="#main-content" hx-swap="innerHTML" data-guia="agenda-filtros" class="bg-surface rounded-lg border border-secondary/10 p-4 grid grid-cols-1 md:grid-cols-4 gap-3">
        <div>
            <label class="label-mono text-[10px] text-secondary block mb-1">Responsable</label>
            <select name="assigned_user_id" data-core-select class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="0">Todos</option>
                <?php foreach ($staffUsers as $user): ?>
                    <option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo $assignedUserId === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="label-mono text-[10px] text-secondary block mb-1">Tipo de evento</label>
            <select name="event_kind" data-core-select class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="">Todos</option>
                <option value="opened" <?php echo $eventKind === 'opened' ? 'selected' : ''; ?>>Recepciones</option>
                <option value="delivery" <?php echo $eventKind === 'delivery' ? 'selected' : ''; ?>>Compromisos de entrega</option>
                <option value="payment_due" <?php echo $eventKind === 'payment_due' ? 'selected' : ''; ?>>Cobros pendientes</option>
            </select>
        </div>
        <div class="md:col-span-2 flex items-end justify-end gap-2">
            <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Filtrar</button>
            <button type="button" hx-get="router.php?view=gt_agenda" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase" hx-push-url="admin.php?view=gt_agenda">Reset</button>
        </div>
    </form>

    <section class="bg-surface rounded-lg border border-secondary/10 p-3 sm:p-4 overflow-hidden">
        <div class="flex flex-wrap items-center gap-2 mb-3" data-guia="agenda-leyenda">
            <span class="label-mono text-[10px] text-secondary mr-2">Leyenda:</span>
            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-md bg-emerald-500/10 text-emerald-700 border border-emerald-500/20 label-mono text-[10px]"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>Recepción</span>
            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-md bg-amber-500/10 text-amber-700 border border-amber-500/20 label-mono text-[10px]"><span class="w-2 h-2 rounded-full bg-amber-500"></span>Entrega</span>
            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-md bg-sky-500/10 text-sky-700 border border-sky-500/20 label-mono text-[10px]"><span class="w-2 h-2 rounded-full bg-sky-500"></span>Cobro</span>
            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-md bg-red-500/10 text-red-700 border border-red-500/20 label-mono text-[10px]"><span class="w-2 h-2 rounded-full bg-red-500"></span>Entrega vencida</span>
        </div>
        <div id="gt-workshop-calendar" data-guia="agenda-calendario" class="min-h-[74vh]"></div>
    </section>

    <div id="gt-agenda-preview" class="hidden fixed inset-0 z-50">
        <div data-gt-agenda-close class="absolute inset-0 bg-primary/55 backdrop-blur-xs"></div>
        <div class="relative z-10 h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="w-full max-w-none sm:max-w-3xl h-[100dvh] sm:h-auto sm:max-h-[88dvh] bg-surface border border-secondary/20 rounded-none sm:rounded-lg shadow-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-secondary/15 flex items-center justify-between">
                    <h3 id="gt-agenda-preview-title" class="font-display font-bold uppercase text-primary text-xl">Detalle</h3>
                    <button type="button" data-gt-agenda-close class="w-10 h-10 rounded-md border border-secondary/20 text-secondary hover:text-primary">×</button>
                </div>
                <div id="gt-agenda-preview-body" class="p-4 space-y-3 text-sm text-secondary"></div>
                <div class="px-4 py-3 border-t border-secondary/15 flex justify-end">
                    <button type="button" id="gt-agenda-open-order" data-guia="agenda-abrir-orden" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Abrir orden</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    /* Color de cada tipo de evento desde los tokens del tema (FullCalendar lee estas variables). */
    #gt-agenda-root .gt-agenda-ev { --gt-ev: var(--color-tertiary); --fc-event-bg-color: var(--gt-ev); --fc-event-border-color: var(--gt-ev); --fc-event-text-color: var(--color-on_primary, var(--color-surface)); }
    #gt-agenda-root .gt-agenda-ev--opened { --gt-ev: var(--ds-semantic-status-success, var(--color-tertiary)); }
    #gt-agenda-root .gt-agenda-ev--delivery { --gt-ev: var(--ds-semantic-status-warning, var(--color-tertiary)); }
    #gt-agenda-root .gt-agenda-ev--payment_due { --gt-ev: var(--ds-semantic-status-info, var(--color-tertiary)); }
    #gt-agenda-root .gt-agenda-ev--late { --gt-ev: var(--ds-semantic-status-danger, var(--color-tertiary)); }
    #gt-agenda-root .fc-event.gt-agenda-ev { cursor: pointer; }
</style>
<script data-fragment-script="taller-agenda-runtime">
(() => {
    const root = document.getElementById('gt-agenda-root');
    const calendarEl = document.getElementById('gt-workshop-calendar');
    const events = <?php echo $calendarPayload ?: '[]'; ?>;
    if (!root || !calendarEl || root.dataset.gtAgendaRuntime) {
        return;
    }
    root.dataset.gtAgendaRuntime = 'loading';
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Cerrar la ficha rápida y abrir la orden: delegación en document, una sola vez por página.
    if (!window.__gtAgendaDelegacion) {
        window.__gtAgendaDelegacion = true;
        document.addEventListener('click', (ev) => {
            const target = ev.target instanceof Element ? ev.target : null;
            if (!target || !document.getElementById('gt-agenda-root')) return;
            const preview = document.getElementById('gt-agenda-preview');
            if (target.closest('[data-gt-agenda-close]')) {
                preview?.classList.add('hidden');
                return;
            }
            const openBtn = target.closest('#gt-agenda-open-order');
            if (openBtn) {
                const orderId = parseInt(openBtn.dataset.orderId || '0', 10) || 0;
                if (!orderId) return;
                preview?.classList.add('hidden');
                if (window.htmx) {
                    window.htmx.ajax('GET', `router.php?view=gtot_orden&id=${encodeURIComponent(orderId)}`, { target: '#main-content', swap: 'innerHTML' });
                    try { window.history.pushState({}, '', `admin.php?view=gtot_orden&id=${encodeURIComponent(orderId)}`); } catch (e) { /* sin historial */ }
                }
            }
        });
    }

    const loadCalendar = () => {
        if (window.FullCalendar && typeof window.FullCalendar.Calendar === 'function') {
            return Promise.resolve();
        }
        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
            return window.CRMAssetLoader.load('fullCalendar');
        }
        return Promise.reject(new Error('CRMAssetLoader no está disponible.'));
    };

    // Semana y Mes colocan los eventos midiendo la rejilla: si se pinta con el contenedor sin caja
    // (fragmento aún oculto o recién insertado por HTMX) los eventos quedan con alto 0 o escondidos en «+N».
    // Por eso se espera a que tenga tamaño real y se vuelve a medir cuando cambia.
    const hasBox = () => calendarEl.isConnected && calendarEl.offsetWidth > 0 && calendarEl.getClientRects().length > 0;
    const whenVisible = () => new Promise((resolve) => {
        if (hasBox()) { resolve(); return; }
        let frames = 0;
        const tick = () => {
            if (hasBox() || !calendarEl.isConnected || ++frames > 600) { resolve(); return; }
            window.requestAnimationFrame(tick);
        };
        window.requestAnimationFrame(tick);
    });

    loadCalendar().then(whenVisible).then(() => {
        if (!window.FullCalendar || typeof window.FullCalendar.Calendar !== 'function') {
            throw new Error('FullCalendar no está disponible.');
        }
        if (!calendarEl.isConnected) {
            return;
        }
        const preview = document.getElementById('gt-agenda-preview');
        const previewTitle = document.getElementById('gt-agenda-preview-title');
        const previewBody = document.getElementById('gt-agenda-preview-body');
        const openOrderBtn = document.getElementById('gt-agenda-open-order');
        const openPreview = (eventApi) => {
            const props = eventApi.extendedProps || {};
            const orderId = parseInt(props.order_id || 0, 10) || 0;
            if (openOrderBtn) openOrderBtn.dataset.orderId = String(orderId);
            previewTitle.textContent = eventApi.title || 'Detalle';
            const item = (label, value) => `<article class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3"><p class="label-mono text-[10px] text-secondary">${label}</p><p class="text-primary">${esc(value)}</p></article>`;
            previewBody.innerHTML = item('Orden', `#${orderId} · ${props.public_code || ''}`)
                + item('Cliente', props.client_name || '')
                + item('Vehículo', props.vehicle || '')
                + item(<?php echo json_encode($agendaFases ? 'Fase' : 'Estado', JSON_UNESCAPED_UNICODE); ?>, props.status_label || '')
                + item('Responsable', props.assigned_user_name || 'Sin asignar')
                + item('Motivo', props.reason || '');
            preview?.classList.remove('hidden');
        };

        // Una sola instancia viva: la de una visita anterior a la agenda se destruye.
        if (window.__gtAgendaCalendar) {
            try { window.__gtAgendaCalendar.destroy(); } catch (_) {}
            window.__gtAgendaCalendar = null;
        }
        if (window.__gtAgendaResize) {
            window.__gtAgendaResize.disconnect();
            window.__gtAgendaResize = null;
        }

        let pendingSize = false;
        const remeasure = () => {
            if (pendingSize) return;
            pendingSize = true;
            window.requestAnimationFrame(() => {
                pendingSize = false;
                if (calendarEl.isConnected && hasBox() && window.__gtAgendaCalendar === calendar) {
                    calendar.updateSize();
                }
            });
        };

        const calendar = new window.FullCalendar.Calendar(calendarEl, {
            locale: 'es',
            firstDay: 1,
            initialView: 'timeGridWeek',
            // Alto fijo (no «auto»): con «auto» la rejilla del mes no tiene alto propio y
            // dayMaxEvents manda todos los eventos a «+N más».
            height: Math.max(560, Math.round(window.innerHeight * 0.74)),
            scrollTime: '08:00:00',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,listWeek'
            },
            buttonText: {
                today: 'Hoy',
                month: 'Mes',
                week: 'Semana',
                list: 'Lista'
            },
            navLinks: true,
            editable: false,
            selectable: false,
            dayMaxEvents: true,
            events,
            datesSet: remeasure,
            eventClick(info) {
                info.jsEvent.preventDefault();
                openPreview(info.event);
            }
        });
        window.__gtAgendaCalendar = calendar;
        calendar.render();
        remeasure();
        if ('ResizeObserver' in window) {
            window.__gtAgendaResize = new ResizeObserver(remeasure);
            window.__gtAgendaResize.observe(calendarEl);
        }
        root.dataset.gtAgendaRuntime = 'ready';

        if (window.CorePines?.mountAll) window.CorePines.mountAll(root);
    }).catch((error) => {
        root.dataset.gtAgendaRuntime = 'error';
        calendarEl.innerHTML = '<div role="alert" class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">No se pudo cargar la agenda del taller.</div>';
        console.error(error);
    });
})();
</script>
