<?php
$plannerFeedUrl = (string) ($plannerFeedUrl ?? 'router.php?view=hospitality_ops_estancias&action=reservation_calendar_feed');
$plannerInitialView = (string) ($plannerInitialView ?? 'timeGridWeek');
$plannerEditingReservationId = (int) ($plannerEditingReservationId ?? 0);
$plannerDraftLabel = (string) ($plannerDraftLabel ?? 'Nueva reserva');
$plannerId = 'hospitality-reservation-assistant-' . substr(md5((string) microtime(true) . (string) mt_rand()), 0, 8);
?>
<style>
    [data-hospitality-reservation-calendar-assistant="1"] .fc { font-size:.76rem !important; }
    [data-hospitality-reservation-calendar-assistant="1"] .fc .fc-toolbar.fc-header-toolbar { margin-bottom:.55rem !important; gap:.35rem; }
    [data-hospitality-reservation-calendar-assistant="1"] .fc .fc-toolbar-title { font-size:.84rem !important; font-weight:800; text-transform:none; letter-spacing:0; }
    [data-hospitality-reservation-calendar-assistant="1"] .fc .fc-button { padding:.32rem .46rem !important; font-size:.7rem !important; }
    [data-hospitality-reservation-calendar-assistant="1"] .fc .fc-timegrid-slot { height:2rem; }
    [data-hospitality-reservation-calendar-assistant="1"] .fc .fc-timegrid-slot-label-cushion,
    [data-hospitality-reservation-calendar-assistant="1"] .fc .fc-col-header-cell-cushion { font-size:.66rem; }
    [data-hospitality-reservation-calendar-assistant="1"] .fc .fc-scrollgrid { border-radius:.5rem; overflow:hidden; border-color:color-mix(in srgb, var(--color-secondary, #64748b) 18%, transparent); }
    [data-hospitality-reservation-calendar-assistant="1"] .fc .fc-event { border-radius:.35rem; padding:0 .15rem; }
</style>
<aside id="<?php echo s($plannerId); ?>" data-hospitality-reservation-calendar-assistant="1" class="min-w-0 rounded-lg border border-secondary/15 bg-neutral/40 p-3 shadow-xs lg:sticky lg:top-0">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="label-mono text-[9px] text-tertiary">Disponibilidad</p>
            <h4 class="mt-1 font-display text-base font-bold text-primary">Disponibilidad de la habitación</h4>
        </div>
        <span data-planner-range-label="1" class="rounded-full bg-tertiary/10 px-2.5 py-1 text-[10px] font-semibold text-tertiary">Sin ajustar</span>
    </div>
    <p class="mt-2 text-xs leading-relaxed text-secondary">Las fechas del formulario y el bloque azul se mantienen sincronizados. También puedes arrastrarlo o redimensionarlo aquí.</p>
    <div class="mt-3 flex flex-wrap gap-3 text-[11px] text-secondary" aria-label="Leyenda de disponibilidad">
        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-indigo-500"></span>Esta reserva</span>
        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Ocupada</span>
        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-500"></span>Bloqueada</span>
    </div>
    <div class="mt-3 inline-flex rounded-md border border-secondary/15 bg-surface p-1" aria-label="Vista del calendario">
        <button type="button" data-planner-view="timeGridWeek" aria-pressed="true" class="rounded px-2.5 py-1 text-[11px] font-semibold text-white bg-tertiary">Semana</button>
        <button type="button" data-planner-view="dayGridMonth" aria-pressed="false" class="rounded px-2.5 py-1 text-[11px] font-semibold text-secondary">Mes</button>
    </div>
    <div data-planner-calendar="1" class="mt-3 min-h-[430px] cursor-crosshair overflow-hidden rounded-md bg-surface focus:outline-hidden focus:ring-2 focus:ring-tertiary/40"></div>
</aside>
<script data-fragment-script="hospitality-reservation-calendar-assistant">
(function () {
    const root = document.getElementById(<?php echo json_encode($plannerId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>);
    if (!root || root.dataset.initialized === '1') return;

    const calendarRoot = root.querySelector('[data-planner-calendar="1"]');
    const rangeLabel = root.querySelector('[data-planner-range-label="1"]');
    const form = root.closest('form');
    const unitField = form ? form.querySelector('[name="unit_id"]') : null;
    const checkinField = form ? form.querySelector('[name="checkin_date"]') : null;
    const checkoutField = form ? form.querySelector('[name="checkout_date"]') : null;
    const arrivalField = form ? form.querySelector('[name="arrival_time_expected"]') : null;
    const departureField = form ? form.querySelector('[name="departure_time_expected"]') : null;
    const viewButtons = Array.from(root.querySelectorAll('[data-planner-view]'));
    const feedUrl = <?php echo json_encode($plannerFeedUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const initialView = <?php echo json_encode($plannerInitialView, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const editingReservationId = <?php echo (int) $plannerEditingReservationId; ?>;
    const draftLabel = <?php echo json_encode($plannerDraftLabel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const draftEventId = 'hospitality-reservation-draft';
    let syncingFields = false;

    const pad = function (value) { return String(value).padStart(2, '0'); };
    const formatDate = function (date) {
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
    };
    const formatTime = function (date) { return pad(date.getHours()) + ':' + pad(date.getMinutes()); };
    const addDays = function (date, days) {
        const copy = new Date(date.getTime());
        copy.setDate(copy.getDate() + days);
        return copy;
    };
    const parseFields = function () {
        if (!checkinField || !checkoutField || !arrivalField || !departureField) return null;
        const start = new Date(String(checkinField.value || '') + 'T' + String(arrivalField.value || '08:00') + ':00');
        const end = new Date(String(checkoutField.value || '') + 'T' + String(departureField.value || '19:00') + ':00');
        if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end <= start) return null;
        return { start: start, end: end };
    };
    const setDateField = function (field, value) {
        if (!field) return;
        if (window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
            window.CoreDatepicker.setValue(field, value, true);
            return;
        }
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const setTimeField = function (field, value) {
        if (!field) return;
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const formatRangeLabel = function (start, end) {
        try {
            const dateFormat = new Intl.DateTimeFormat('es-ES', { day: '2-digit', month: 'short' });
            return dateFormat.format(start) + ' · ' + formatTime(start) + ' → ' + dateFormat.format(end) + ' · ' + formatTime(end);
        } catch (_) {
            return formatDate(start) + ' → ' + formatDate(end);
        }
    };
    const normalizeSelection = function (startValue, endValue, allDay) {
        const start = new Date(startValue.getTime());
        let end = new Date(endValue.getTime());
        if (allDay) {
            start.setHours(8, 0, 0, 0);
            end.setHours(19, 0, 0, 0);
        }
        if (formatDate(end) <= formatDate(start)) {
            end = addDays(start, 1);
            end.setHours(allDay ? 19 : start.getHours(), allDay ? 0 : start.getMinutes(), 0, 0);
        }
        return { start: start, end: end };
    };
    const showError = function (message) {
        calendarRoot.innerHTML = '<div role="alert" class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">' + message + '</div>';
    };
    const loadScriptOnce = function (src) {
        return new Promise(function (resolve, reject) {
            const existing = document.querySelector('script[data-hospitality-fullcalendar-src="' + src + '"]');
            if (existing) {
                if (existing.dataset.loaded === '1') return resolve();
                existing.addEventListener('load', resolve, { once: true });
                existing.addEventListener('error', reject, { once: true });
                return;
            }
            const script = document.createElement('script');
            script.src = src;
            script.async = false;
            script.dataset.hospitalityFullcalendarSrc = src;
            script.addEventListener('load', function () { script.dataset.loaded = '1'; resolve(); }, { once: true });
            script.addEventListener('error', reject, { once: true });
            document.head.appendChild(script);
        });
    };
    const ensureFullCalendar = function () {
        if (window.FullCalendar && typeof window.FullCalendar.Calendar === 'function') return Promise.resolve();
        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') return window.CRMAssetLoader.load('fullCalendar');
        return loadScriptOnce('assets/js/fullcalendar.global.min.js?v=1');
    };

    const mount = function () {
        if (!(window.FullCalendar && typeof window.FullCalendar.Calendar === 'function')) {
            showError('No se pudo inicializar el planificador. Recarga la vista o revisa los assets del CRM.');
            return;
        }
        root.dataset.initialized = '1';
        let calendar = null;
        const applyDraftToCalendar = function () {
            if (!calendar || syncingFields) return;
            const interval = parseFields();
            const current = calendar.getEventById(draftEventId);
            if (!interval) {
                if (current) current.remove();
                if (rangeLabel) rangeLabel.textContent = 'Completa las fechas';
                return;
            }
            if (current) {
                current.setDates(interval.start, interval.end, { allDay: false });
            } else {
                calendar.addEvent({
                    id: draftEventId,
                    title: draftLabel,
                    start: interval.start,
                    end: interval.end,
                    allDay: false,
                    editable: true,
                    backgroundColor: '#6366f1',
                    borderColor: '#4f46e5'
                });
            }
            if (rangeLabel) rangeLabel.textContent = formatRangeLabel(interval.start, interval.end);
        };
        const applyCalendarToFields = function (startValue, endValue, allDay) {
            const interval = normalizeSelection(startValue, endValue, allDay === true);
            syncingFields = true;
            setDateField(checkinField, formatDate(interval.start));
            setDateField(checkoutField, formatDate(interval.end));
            setTimeField(arrivalField, formatTime(interval.start));
            setTimeField(departureField, formatTime(interval.end));
            syncingFields = false;
            applyDraftToCalendar();
        };
        calendar = new window.FullCalendar.Calendar(calendarRoot, {
            locale: 'es',
            initialView: window.matchMedia('(max-width: 767px)').matches ? 'timeGridDay' : initialView,
            initialDate: (parseFields() || {}).start || new Date(),
            headerToolbar: { left: 'prev,next', center: 'title', right: '' },
            buttonText: { today: 'Hoy', week: 'Semana', month: 'Mes' },
            allDaySlot: true,
            nowIndicator: false,
            selectable: true,
            selectMirror: true,
            selectOverlap: function (event) { return event.id === draftEventId; },
            selectMinDistance: 5,
            selectLongPressDelay: 250,
            slotMinTime: '06:00:00',
            slotMaxTime: '23:00:00',
            slotDuration: '00:30:00',
            height: 430,
            editable: false,
            eventSources: [{
                events: async function (fetchInfo, successCallback, failureCallback) {
                    try {
                        const url = new URL(feedUrl, window.location.href);
                        url.searchParams.set('start', fetchInfo.startStr);
                        url.searchParams.set('end', fetchInfo.endStr);
                        const response = await fetch(url.pathname + url.search, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                        if (!response.ok) throw new Error('HTTP ' + response.status);
                        const contentType = response.headers.get('content-type') || '';
                        if (!contentType.includes('application/json')) throw new Error('La respuesta del calendario no es JSON.');
                        const payload = await response.json();
                        const selectedUnit = unitField ? String(unitField.value || '') : '';
                        const events = Array.isArray(payload.events) ? payload.events : [];
                        successCallback(selectedUnit === '' ? [] : events.filter(function (event) {
                            const extended = event.extendedProps || {};
                            const sameUnit = String(extended.unit_id || event.unit_id || '') === selectedUnit;
                            const isCurrentReservation = editingReservationId > 0
                                && String(extended.event_type || event.type || '') === 'reservation'
                                && Number(event.id || 0) === editingReservationId;
                            return sameUnit && !isCurrentReservation;
                        }));
                    } catch (error) {
                        console.error('Hospitality reservation planner feed error', error);
                        failureCallback(error);
                    }
                }
            }],
            select: function (info) {
                applyCalendarToFields(info.start, info.end, info.allDay);
                calendar.unselect();
            },
            dateClick: function (info) {
                const start = info.date;
                const end = addDays(start, 1);
                if (!info.allDay) end.setHours(19, 0, 0, 0);
                applyCalendarToFields(start, end, info.allDay);
            },
            eventAllow: function (_dropInfo, draggedEvent) { return draggedEvent.id === draftEventId; },
            eventDrop: function (info) { if (info.event.id === draftEventId && info.event.start && info.event.end) applyCalendarToFields(info.event.start, info.event.end, false); },
            eventResize: function (info) { if (info.event.id === draftEventId && info.event.start && info.event.end) applyCalendarToFields(info.event.start, info.event.end, false); }
        });
        calendar.render();
        applyDraftToCalendar();
        [checkinField, checkoutField, arrivalField, departureField].forEach(function (field) {
            if (!field) return;
            field.addEventListener('change', applyDraftToCalendar);
            field.addEventListener('input', applyDraftToCalendar);
        });
        if (unitField) unitField.addEventListener('change', function () { calendar.refetchEvents(); });
        viewButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                const nextView = String(button.dataset.plannerView || '');
                if (!nextView) return;
                calendar.changeView(nextView);
                viewButtons.forEach(function (item) {
                    const active = item === button;
                    item.setAttribute('aria-pressed', active ? 'true' : 'false');
                    item.classList.toggle('bg-tertiary', active);
                    item.classList.toggle('text-white', active);
                    item.classList.toggle('text-secondary', !active);
                });
            });
        });
        window.setTimeout(function () { calendar.updateSize(); }, 80);
        window.setTimeout(function () { calendar.updateSize(); }, 260);
        root.addEventListener('htmx:beforeCleanupElement', function () { calendar.destroy(); }, { once: true });
    };

    ensureFullCalendar().then(mount).catch(function (error) {
        console.error('Hospitality reservation calendar assistant assets error', error);
        showError('No se pudo cargar el calendario auxiliar. Puedes completar las fechas manualmente.');
    });
})();
</script>
