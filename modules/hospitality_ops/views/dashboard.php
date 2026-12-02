<?php
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$result = is_array($module_action_result ?? null) ? $module_action_result : [];
$actionOk = ($result['ok'] ?? null) === true;
$property = hos_primary_property($pdo);
$propertyId = (int) ($property['id'] ?? 0);
$units = hos_fetch_units($pdo, $propertyId);
$openCreate = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openEditPropertyId = (int) ($_GET['open_edit_property'] ?? 0);
$editProperty = $openEditPropertyId > 0 ? hos_fetch_property($pdo, $openEditPropertyId) : null;

$requestedFrom = trim((string) ($_GET['from'] ?? ''));
$calendarStart = hos_parse_date($requestedFrom) ?: new DateTimeImmutable('today');
$calendarDays = 14;
$calendarEndExclusive = $calendarStart->modify('+' . $calendarDays . ' days');
$weekdayLabels = [1 => 'LUN', 2 => 'MAR', 3 => 'MIÉ', 4 => 'JUE', 5 => 'VIE', 6 => 'SÁB', 7 => 'DOM'];
$calendarData = hos_fetch_calendar_data($pdo, $calendarStart->format('Y-m-d'), $calendarEndExclusive->format('Y-m-d'), $propertyId ?: null);
$eventsByUnit = [];
$calendarLanesByUnit = [];
foreach ($calendarData['events'] as $event) {
    $eventStart = hos_parse_date(substr((string) ($event['start'] ?? ''), 0, 10));
    $eventEnd = hos_parse_date(substr((string) ($event['end'] ?? ''), 0, 10));
    if (!$eventStart || !$eventEnd) {
        continue;
    }
    $startIndex = (int) floor(($eventStart->getTimestamp() - $calendarStart->getTimestamp()) / 86400);
    $endIndex = (int) ceil(($eventEnd->getTimestamp() - $calendarStart->getTimestamp()) / 86400);
    // La estancia se representa también sobre su día de salida. Así la agenda
    // muestra el relevo de huéspedes y puede reservar un carril para ambos.
    if ((string) ($event['type'] ?? '') === 'reservation') {
        $endIndex++;
    }
    $startIndex = max(0, $startIndex);
    $endIndex = min($calendarDays, $endIndex);
    if ($endIndex <= $startIndex) {
        continue;
    }
    $event['calendar_offset'] = $startIndex;
    $event['calendar_span'] = $endIndex - $startIndex;
    if ((string) ($event['type'] ?? '') === 'reservation') {
        $reservationGuests = hos_fetch_reservation_guests($pdo, (int) ($event['id'] ?? 0));
        $guestNames = array_values(array_filter(array_map(static fn(array $guest): string => trim((string) ($guest['name'] ?? '')), $reservationGuests)));
        $event['calendar_guest_names'] = $guestNames !== []
            ? $guestNames
            : [trim((string) ($event['extendedProps']['guest_name'] ?? $event['title'] ?? 'Huésped'))];
    }
    $eventsByUnit[(int) ($event['unit_id'] ?? 0)][] = $event;
}
foreach ($eventsByUnit as $unitId => &$unitEvents) {
    usort($unitEvents, static function (array $left, array $right): int {
        $startComparison = ((int) $left['calendar_offset']) <=> ((int) $right['calendar_offset']);
        return $startComparison !== 0
            ? $startComparison
            : ((int) $right['calendar_span']) <=> ((int) $left['calendar_span']);
    });
    $laneEnds = [];
    foreach ($unitEvents as &$event) {
        $lane = 0;
        while (isset($laneEnds[$lane]) && (int) $event['calendar_offset'] <= $laneEnds[$lane]) {
            $lane++;
        }
        $event['calendar_lane'] = $lane;
        $laneEnds[$lane] = (int) $event['calendar_offset'] + (int) $event['calendar_span'] - 1;
    }
    unset($event);
    $calendarLanesByUnit[(int) $unitId] = max(1, count($laneEnds));
}
unset($unitEvents);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Hospedaje';
    $moduleHeroDescription = 'Disponibilidad y operación diaria por habitación.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_dashboard';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native" data-theme-surface="module">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($result['message'] ?? 'Alojamiento guardado correctamente.')); ?>" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($result['message'] ?? 'Alojamiento guardado correctamente.')); ?></p></div><?php elseif (!empty($result['error'])): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $result['error']); ?>" class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $result['error']); ?></p></div><?php endif; ?>

    <?php if (($openCreate === 'property' || $editProperty) && !$actionOk):
        $propertyFormRecord = $editProperty ?: $property;
        $propertyFormView = 'hospitality_ops_dashboard';
        $propertyFormAdminUrl = 'admin.php?view=hospitality_ops_dashboard';
        $propertyFormRouteUrl = 'router.php?view=hospitality_ops_dashboard';
        include __DIR__ . '/partials/property_form_modal.php';
    endif; ?>

    <section class="rounded-lg border border-secondary/10 bg-surface" aria-labelledby="hospitality-room-calendar-title" data-hospitality-room-calendar="1">
        <header class="flex flex-col gap-4 border-b border-secondary/10 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <p class="label-mono text-[10px] text-tertiary">AGENDA OPERATIVA</p>
                <h2 id="hospitality-room-calendar-title" class="mt-1 font-display text-xl font-bold text-primary">Disponibilidad por habitación</h2>
                <p class="mt-1 text-sm text-secondary"><?php echo s((string) ($property['name'] ?? 'Mi alojamiento')); ?> · 14 días · pulsa un hueco para crear una reserva.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php $previousStart = $calendarStart->modify('-' . $calendarDays . ' days')->format('Y-m-d'); $nextStart = $calendarStart->modify('+' . $calendarDays . ' days')->format('Y-m-d'); ?>
                <a href="<?php echo s('admin.php?view=hospitality_ops_dashboard&from=' . $previousStart); ?>" hx-get="<?php echo s('router.php?view=hospitality_ops_dashboard&from=' . $previousStart); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=hospitality_ops_dashboard&from=' . $previousStart); ?>" class="inline-flex h-9 items-center rounded-md border border-secondary/20 px-3 text-sm font-semibold text-primary hover:border-tertiary/40" aria-label="Ver 14 días anteriores">←</a>
                <a href="admin.php?view=hospitality_ops_dashboard" hx-get="router.php?view=hospitality_ops_dashboard" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=hospitality_ops_dashboard" class="inline-flex h-9 items-center rounded-md border border-secondary/20 px-3 text-sm font-semibold text-primary hover:border-tertiary/40">Hoy</a>
                <a href="<?php echo s('admin.php?view=hospitality_ops_dashboard&from=' . $nextStart); ?>" hx-get="<?php echo s('router.php?view=hospitality_ops_dashboard&from=' . $nextStart); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=hospitality_ops_dashboard&from=' . $nextStart); ?>" class="inline-flex h-9 items-center rounded-md border border-secondary/20 px-3 text-sm font-semibold text-primary hover:border-tertiary/40" aria-label="Ver 14 días siguientes">→</a>
                <a href="<?php echo s('admin.php?view=hospitality_ops_dashboard&open_edit_property=' . $propertyId); ?>" hx-get="<?php echo s('router.php?view=hospitality_ops_dashboard&open_edit_property=' . $propertyId); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=hospitality_ops_dashboard&open_edit_property=' . $propertyId); ?>" class="inline-flex h-9 items-center rounded-md border border-secondary/20 px-3 text-sm font-semibold text-primary hover:border-tertiary/40">Alojamiento</a>
            </div>
        </header>

        <div class="flex flex-wrap gap-4 border-b border-secondary/10 bg-neutral/30 px-5 py-3 text-xs text-secondary">
            <span class="inline-flex items-center gap-2"><i class="h-2.5 w-2.5 rounded-full bg-emerald-500"></i>Reserva</span>
            <span class="inline-flex items-center gap-2"><i class="h-2.5 w-2.5 rounded-full bg-red-500"></i>No disponible · Bloqueo</span>
            <span class="inline-flex items-center gap-2"><i class="h-2.5 w-2.5 rounded-xs bg-tertiary/20"></i>Fin de semana</span>
            <span class="inline-flex items-center gap-2">Haz clic en una reserva para abrir su ficha.</span>
        </div>

        <div class="overflow-x-auto overflow-y-hidden" data-hospitality-room-calendar-scroll="1">
            <div class="min-w-[1120px]" style="display:grid;grid-template-columns:12rem repeat(14,minmax(64px,1fr));">
                <div class="sticky left-0 z-20 border-b border-secondary/10 bg-surface px-4 py-3 text-xs font-semibold text-secondary">HABITACIÓN</div>
                <?php for ($dayIndex = 0; $dayIndex < $calendarDays; $dayIndex++): ?>
                    <?php
                    $day = $calendarStart->modify('+' . $dayIndex . ' days');
                    $dayOfWeek = (int) $day->format('N');
                    $isWeekend = $dayOfWeek >= 6;
                    $isToday = $day->format('Y-m-d') === date('Y-m-d');
                    $calendarHeaderClass = $isWeekend ? 'bg-tertiary/5' : 'bg-surface';
                    $calendarHeaderClass .= $isToday ? ' text-tertiary ring-1 ring-inset ring-tertiary/20' : ' text-secondary';
                    ?>
                    <div class="border-b border-l border-secondary/10 px-1 py-2 text-center <?php echo $calendarHeaderClass; ?>" <?php echo $isWeekend ? 'title="Fin de semana"' : ''; ?>>
                        <p class="label-mono text-[9px]"><?php echo s($weekdayLabels[$dayOfWeek]); ?></p>
                        <p class="mt-1 text-sm font-semibold"><?php echo s($day->format('d')); ?></p>
                    </div>
                <?php endfor; ?>

                <?php if ($units === []): ?>
                    <div class="sticky left-0 z-10 border-b border-secondary/10 bg-surface px-4 py-5 text-sm font-semibold text-primary">Sin habitaciones</div>
                    <div class="col-span-14 border-b border-l border-secondary/10 px-4 py-5 text-sm text-secondary">Crea una habitación para empezar a planificar disponibilidad.</div>
                <?php endif; ?>
                <?php foreach ($units as $unit): ?>
                    <?php
                    $unitId = (int) $unit['id'];
                    $unitEvents = $eventsByUnit[$unitId] ?? [];
                    $calendarLaneCount = $calendarLanesByUnit[$unitId] ?? 1;
                    $calendarRowHeight = max(80, 24 + ($calendarLaneCount * 44));
                    ?>
                    <div class="sticky left-0 z-10 flex min-h-20 flex-col justify-center border-b border-secondary/10 bg-surface px-4" style="min-height:<?php echo $calendarRowHeight; ?>px;">
                        <p class="text-sm font-semibold text-primary"><?php echo s((string) $unit['unit_code']); ?></p>
                        <p class="truncate text-xs text-secondary"><?php echo s((string) $unit['name']); ?></p>
                    </div>
                    <div class="relative min-h-20 border-b border-l border-secondary/10" style="grid-column:span 14 / span 14;min-height:<?php echo $calendarRowHeight; ?>px;">
                        <div class="absolute inset-0" style="display:grid;grid-template-columns:repeat(14,minmax(64px,1fr));">
                            <?php for ($dayIndex = 0; $dayIndex < $calendarDays; $dayIndex++): ?>
                                <?php
                                $day = $calendarStart->modify('+' . $dayIndex . ' days');
                                $isWeekend = (int) $day->format('N') >= 6;
                                $checkin = $day->format('Y-m-d');
                                $checkout = $day->modify('+1 day')->format('Y-m-d');
                                $createQuery = '&open_create=stay&prefill_unit_id=' . $unitId . '&prefill_checkin=' . $checkin . '&prefill_checkout=' . $checkout;
                                ?>
                                <a href="<?php echo s('admin.php?view=hospitality_ops_estancias' . $createQuery); ?>" hx-get="<?php echo s('router.php?view=hospitality_ops_estancias' . $createQuery); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=hospitality_ops_estancias' . $createQuery); ?>" class="border-r border-secondary/10 transition <?php echo $isWeekend ? 'bg-tertiary/5 hover:bg-tertiary/15 focus-visible:bg-tertiary/15' : 'hover:bg-tertiary/10 focus-visible:bg-tertiary/10'; ?> focus-visible:outline-hidden" aria-label="Crear reserva para <?php echo s((string) $unit['unit_code']); ?> el <?php echo s($checkin); ?>"></a>
                            <?php endfor; ?>
                        </div>
                        <?php foreach ($unitEvents as $event): ?>
                            <?php
                            $isReservation = (string) ($event['type'] ?? '') === 'reservation';
                            $eventQuery = $isReservation ? '&open_detail=' . (int) $event['id'] : '&open_edit=' . (int) $event['id'];
                            $eventView = $isReservation ? 'hospitality_ops_estancias' : 'hospitality_ops_bloqueos';
                            $eventLabel = $isReservation ? (string) ($event['extendedProps']['guest_name'] ?? $event['title']) : (string) $event['title'];
                            $arrival = (string) ($event['extendedProps']['arrival_time'] ?? '08:00');
                            $departure = (string) ($event['extendedProps']['departure_time'] ?? '19:00');
                            $reservationTooltip = $isReservation
                                ? 'Huéspedes: ' . implode(', ', array_filter($event['calendar_guest_names'] ?? [])) . ' | Entrada: ' . substr((string) ($event['start'] ?? ''), 0, 10) . ' ' . $arrival . ' | Salida: ' . substr((string) ($event['end'] ?? ''), 0, 10) . ' ' . $departure
                                : $eventLabel;
                            ?>
                            <a href="<?php echo s('admin.php?view=' . $eventView . $eventQuery); ?>" hx-get="<?php echo s('router.php?view=' . $eventView . $eventQuery); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s('admin.php?view=' . $eventView . $eventQuery); ?>" data-hospitality-reservation-tooltip="<?php echo $isReservation ? '1' : '0'; ?>" data-tooltip-content="<?php echo s($reservationTooltip); ?>" aria-label="<?php echo s($isReservation ? $reservationTooltip . '. Abrir ficha de reserva.' : $eventLabel . '. Habitación no disponible.'); ?>" class="absolute z-10 flex h-10 items-center overflow-hidden rounded-md px-2 text-xs font-semibold shadow-xs transition hover:brightness-95 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary <?php echo $isReservation ? 'bg-emerald-600 text-white' : 'bg-red-600 text-white'; ?>" style="top:calc(.75rem + <?php echo (int) ($event['calendar_lane'] ?? 0); ?> * 2.75rem);left:calc(<?php echo (int) $event['calendar_offset']; ?> * (100% / 14) + .2rem);width:calc(<?php echo (int) $event['calendar_span']; ?> * (100% / 14) - .4rem);">
                                <span class="truncate"><?php echo s($eventLabel); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>
<script data-fragment-script="hospitality-room-calendar-tooltips">
(() => {
    const root = document.querySelector('[data-hospitality-room-calendar="1"]');
    if (!root || !window.CorePines?.openTooltip) return;
    root.querySelectorAll('[data-hospitality-reservation-tooltip="1"]').forEach((reservation) => {
        if (reservation.dataset.hospitalityTooltipBound === '1') return;
        reservation.dataset.hospitalityTooltipBound = '1';
        const open = () => window.CorePines.openTooltip(reservation, {
            message: reservation.getAttribute('data-tooltip-content') || '',
            placement: 'top'
        });
        reservation.addEventListener('mouseenter', open);
        reservation.addEventListener('focus', open);
        reservation.addEventListener('mouseleave', () => window.CorePines.closeTooltip?.());
        reservation.addEventListener('blur', () => window.CorePines.closeTooltip?.());
    });
})();
</script>
<?php include __DIR__ . '/partials/uix_contract.php'; ?>
<?php if (($openCreate === 'property' || $editProperty) && !$actionOk): ?><script data-fragment-script="hospitality-property-form-modal">(function(){var root=document.getElementById('hospitality-property-form-modal');if(!root||!window.CorePines)return;window.CorePines.mountModals(document);window.CorePines.openModal(root,{initialFocus:'#hospitality-property-address'});}());</script><?php endif; ?>
