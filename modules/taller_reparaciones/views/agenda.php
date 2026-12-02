<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

tr_workshop_ensure_operational_schema($pdo);
$settings = tr_settings_get($pdo);

$assignedUserId = (int) ($_GET['assigned_user_id'] ?? 0);
$eventKind = trim((string) ($_GET['event_kind'] ?? ''));
$staffUsers = tr_fetch_active_users_basic($pdo, 250);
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
        FROM mod_tr_work_orders o
        INNER JOIN clients c ON c.id = o.client_id
        INNER JOIN mod_tr_vehicles v ON v.id = o.vehicle_id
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

$todayStart = strtotime(date('Y-m-d 00:00:00'));
$todayEnd = strtotime(date('Y-m-d 23:59:59'));
$next7End = strtotime('+7 days 23:59:59');

$makeEvent = static function (string $id, string $title, string $startAt, ?string $endAt, string $color, string $kind, array $meta = []): array {
    $event = [
        'id' => $id,
        'title' => $title,
        'start' => $startAt,
        'allDay' => false,
        'backgroundColor' => $color,
        'borderColor' => $color,
        'textColor' => '#ffffff',
        'extendedProps' => array_merge(['kind' => $kind], $meta),
    ];
    if ($endAt !== null && $endAt !== '') {
        $event['end'] = $endAt;
    }
    return $event;
};

foreach ($rows as $row) {
    $orderId = (int) ($row['id'] ?? 0);
    $plate = trim((string) ($row['plate'] ?? ''));
    $clientName = trim((string) ($row['client_name'] ?? ''));
    $statusLabel = tr_status_label($settings, (string) ($row['status'] ?? 'recibido'));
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

    $openedAt = trim((string) ($row['opened_at'] ?? ''));
    if ($openedAt !== '' && ($eventKind === '' || $eventKind === 'opened')) {
        $calendarEvents[] = $makeEvent(
            'opened-' . $orderId,
            'Recepción · ' . $plate,
            $openedAt,
            null,
            '#0f766e',
            'opened',
            $commonMeta
        );
        $openedTs = strtotime($openedAt);
        if ($openedTs !== false && $openedTs >= $todayStart && $openedTs <= $todayEnd) {
            $todayOpenings++;
        }
    }

    $promisedAt = trim((string) ($row['promised_delivery_at'] ?? ''));
    if ($promisedAt !== '' && ($eventKind === '' || $eventKind === 'delivery')) {
        $isLate = strtotime($promisedAt) !== false && strtotime($promisedAt) < time() && (string) ($row['status'] ?? '') !== 'entregado';
        $calendarEvents[] = $makeEvent(
            'delivery-' . $orderId,
            'Entrega · ' . $plate,
            $promisedAt,
            null,
            $isLate ? '#dc2626' : '#d97706',
            'delivery',
            $commonMeta
        );
        $promisedTs = strtotime($promisedAt);
        if ($promisedTs !== false && $promisedTs >= $todayStart && $promisedTs <= $next7End && (string) ($row['status'] ?? '') !== 'entregado') {
            $nextDeliveries++;
        }
        if ($isLate) {
            $lateDeliveries++;
        }
    }

    $paymentDueAt = trim((string) ($row['payment_due_at'] ?? ''));
    $paymentStatus = trim((string) ($row['payment_status'] ?? 'pending'));
    if ($paymentDueAt !== '' && $paymentStatus !== 'paid' && ($eventKind === '' || $eventKind === 'payment_due')) {
        $calendarEvents[] = $makeEvent(
            'payment-' . $orderId,
            'Cobro · ' . $plate,
            $paymentDueAt,
            null,
            '#2563eb',
            'payment_due',
            $commonMeta
        );
        $paymentTs = strtotime($paymentDueAt);
        if ($paymentTs !== false && $paymentTs <= $next7End) {
            $duePayments++;
        }
    }
}

$calendarPayload = json_encode($calendarEvents, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<div class="space-y-6" id="tr-agenda-root">
    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" hx-get="router.php?view=tr_recepcion" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Nueva recepción</button>
            <button type="button" hx-get="router.php?view=tr_panel" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Volver al panel</button>
        </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'default';
        $moduleHeroTitle = 'Agenda Taller';
        $moduleHeroDescription = 'Compromisos de entrega, recepciones y cobros próximos en una sola vista.';
        include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        <article class="rounded-lg border border-secondary/15 bg-surface p-4"><p class="label-mono text-[10px] text-secondary">Recepciones hoy</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $todayOpenings; ?></p></article>
        <article class="rounded-lg border border-amber-500/25 bg-amber-500/10 p-4"><p class="label-mono text-[10px] text-amber-700">Entregas 7 días</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $nextDeliveries; ?></p></article>
        <article class="rounded-lg border border-red-500/25 bg-red-500/10 p-4"><p class="label-mono text-[10px] text-red-700">Entregas vencidas</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $lateDeliveries; ?></p></article>
        <article class="rounded-lg border border-sky-500/25 bg-sky-500/10 p-4"><p class="label-mono text-[10px] text-sky-700">Cobros próximos</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $duePayments; ?></p></article>
    </section>

    <form hx-get="router.php?view=tr_agenda" hx-target="#main-content" hx-swap="innerHTML" class="bg-surface rounded-lg border border-secondary/10 p-4 grid grid-cols-1 md:grid-cols-4 gap-3">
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
            <button type="button" hx-get="router.php?view=tr_agenda" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Reset</button>
        </div>
    </form>

    <section class="bg-surface rounded-lg border border-secondary/10 p-3 sm:p-4 overflow-hidden">
        <div class="flex flex-wrap items-center gap-2 mb-3">
            <span class="label-mono text-[10px] text-secondary mr-2">Leyenda:</span>
            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-md bg-emerald-500/10 text-emerald-700 border border-emerald-500/20 label-mono text-[10px]"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>Recepción</span>
            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-md bg-amber-500/10 text-amber-700 border border-amber-500/20 label-mono text-[10px]"><span class="w-2 h-2 rounded-full bg-amber-500"></span>Entrega</span>
            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-md bg-sky-500/10 text-sky-700 border border-sky-500/20 label-mono text-[10px]"><span class="w-2 h-2 rounded-full bg-sky-500"></span>Cobro</span>
            <span class="inline-flex items-center gap-2 px-2 py-1 rounded-md bg-red-500/10 text-red-700 border border-red-500/20 label-mono text-[10px]"><span class="w-2 h-2 rounded-full bg-red-500"></span>Entrega vencida</span>
        </div>
        <div id="tr-workshop-calendar" class="min-h-[74vh]"></div>
    </section>

    <div id="tr-agenda-preview" class="hidden fixed inset-0 z-50">
        <div data-tr-agenda-close class="absolute inset-0 bg-primary/55 backdrop-blur-xs"></div>
        <div class="relative z-10 h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="w-full max-w-none sm:max-w-3xl h-[100dvh] sm:h-auto sm:max-h-[88dvh] bg-surface border border-secondary/20 rounded-none sm:rounded-lg shadow-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-secondary/15 flex items-center justify-between">
                    <h3 id="tr-agenda-preview-title" class="font-display font-bold uppercase text-primary text-xl">Detalle</h3>
                    <button type="button" data-tr-agenda-close class="w-10 h-10 rounded-md border border-secondary/20 text-secondary hover:text-primary">×</button>
                </div>
                <div id="tr-agenda-preview-body" class="p-4 space-y-3 text-sm text-secondary"></div>
                <div class="px-4 py-3 border-t border-secondary/15 flex justify-end">
                    <button type="button" id="tr-agenda-open-order" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Abrir orden</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script data-fragment-script="taller-agenda-runtime">
(() => {
    const root = document.getElementById('tr-agenda-root');
    const calendarEl = document.getElementById('tr-workshop-calendar');
    const preview = document.getElementById('tr-agenda-preview');
    const previewTitle = document.getElementById('tr-agenda-preview-title');
    const previewBody = document.getElementById('tr-agenda-preview-body');
    const openOrderBtn = document.getElementById('tr-agenda-open-order');
    const events = <?php echo $calendarPayload ?: '[]'; ?>;
    if (!root || !calendarEl || root.dataset.trAgendaRuntime === 'loading' || root.dataset.trAgendaRuntime === 'ready') {
        return;
    }
    root.dataset.trAgendaRuntime = 'loading';

    const loadCalendar = () => {
        if (window.FullCalendar && typeof window.FullCalendar.Calendar === 'function') {
            return Promise.resolve();
        }
        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
            return window.CRMAssetLoader.load('fullCalendar');
        }
        return new Promise((resolve, reject) => {
            const existing = document.querySelector('script[data-taller-agenda-fullcalendar="1"]');
            if (existing) {
                existing.addEventListener('load', resolve, { once: true });
                existing.addEventListener('error', reject, { once: true });
                return;
            }
            const script = document.createElement('script');
            script.src = 'assets/js/fullcalendar.global.min.js?v=1';
            script.dataset.tallerAgendaFullcalendar = '1';
            script.addEventListener('load', resolve, { once: true });
            script.addEventListener('error', reject, { once: true });
            document.head.appendChild(script);
        });
    };

    loadCalendar().then(() => {
        if (!window.FullCalendar || typeof window.FullCalendar.Calendar !== 'function') {
            throw new Error('FullCalendar no está disponible.');
        }

        const closePreview = () => preview?.classList.add('hidden');
        root.querySelectorAll('[data-tr-agenda-close]').forEach((btn) => btn.addEventListener('click', closePreview));

        let currentOrderId = 0;
        const openPreview = (eventApi) => {
            const props = eventApi.extendedProps || {};
            currentOrderId = parseInt(props.order_id || 0, 10) || 0;
            previewTitle.textContent = eventApi.title || 'Detalle';
            previewBody.innerHTML = `
            <article class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">Orden</p>
                <p class="font-bold text-primary">#${currentOrderId} · ${props.public_code || ''}</p>
            </article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">Cliente</p>
                <p class="text-primary">${props.client_name || ''}</p>
            </article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">Vehículo</p>
                <p class="text-primary">${props.vehicle || ''}</p>
            </article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">Estado</p>
                <p class="text-primary">${props.status_label || ''}</p>
            </article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">Responsable</p>
                <p class="text-primary">${props.assigned_user_name || 'Sin asignar'}</p>
            </article>
            <article class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                <p class="label-mono text-[10px] text-secondary">Motivo</p>
                <p class="text-primary">${props.reason || ''}</p>
            </article>
            `;
            preview?.classList.remove('hidden');
        };

        openOrderBtn?.addEventListener('click', () => {
            if (!currentOrderId) return;
            closePreview();
            if (window.htmx) {
                window.htmx.ajax('GET', `router.php?view=tr_orden&id=${encodeURIComponent(currentOrderId)}`, { target: '#main-content', swap: 'innerHTML' });
            }
        });

        const calendar = new window.FullCalendar.Calendar(calendarEl, {
        locale: 'es',
        initialView: 'timeGridWeek',
        height: 'auto',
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
        eventClick(info) {
            info.jsEvent.preventDefault();
            openPreview(info.event);
        }
        });
        calendar.render();
        root.dataset.trAgendaRuntime = 'ready';

        if (window.CorePines?.mountAll) window.CorePines.mountAll(root);
    }).catch((error) => {
        root.dataset.trAgendaRuntime = 'error';
        calendarEl.innerHTML = '<div role="alert" class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">No se pudo cargar la agenda del taller.</div>';
        console.error(error);
    });
})();
</script>
