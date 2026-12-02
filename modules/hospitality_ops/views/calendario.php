<?php
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);
$propertyId = hos_primary_property_id($pdo);
$from = (string) ($_GET['from'] ?? date('Y-m-d'));
$to = (string) ($_GET['to'] ?? date('Y-m-d', strtotime($from . ' +13 day')));
$feedUrl = 'router.php?view=hospitality_ops_calendario&action=calendar_feed'
    . '&from=' . urlencode($from)
    . '&to=' . urlencode($to)
    . ($propertyId ? '&property_id=' . $propertyId : '');
$calendarId = 'hospitality-ops-calendar-' . substr(md5((string) microtime(true) . (string) mt_rand()), 0, 8);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Reservas';
    $moduleHeroDescription = 'Calendario de disponibilidad de reservas.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_estancias';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
    $hospitalitySubsectionActive = 'reservas-calendario';
    $hospitalitySubsectionItems = [
        ['view' => 'hospitality_ops_estancias', 'key' => 'reservas-lista', 'label' => 'Listado de reservas', 'icon' => 'list'],
        ['view' => 'hospitality_ops_calendario', 'key' => 'reservas-calendario', 'label' => 'Calendario de reservas', 'icon' => 'calendar'],
    ];
    ob_start();
    include __DIR__ . '/partials/section_icon_actions.php';
    $hospitalitySubsectionActionsHtml = trim((string) ob_get_clean());
?>
<div class="mb-4"><?php echo $hospitalitySubsectionActionsHtml; ?></div>
<div class="space-y-6" data-core-select-engine="native" data-theme-surface="module">
    <form method="get" action="admin.php" class="rounded-lg border border-secondary/10 bg-surface p-4 grid gap-3 md:grid-cols-4" hx-get="router.php?view=hospitality_ops_calendario" hx-target="#main-content" hx-push-url="admin.php?view=hospitality_ops_calendario">
        <input type="hidden" name="view" value="hospitality_ops_calendario">
        <div class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm text-primary">Alojamiento operativo</div>
        <input type="text" name="from" value="<?php echo s($from); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
        <input type="text" name="to" value="<?php echo s($to); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
        <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white">Actualizar</button>
    </form>
    <section class="rounded-lg border border-secondary/10 bg-surface p-4">
        <div class="mb-3 text-xs text-secondary">Calendario visual base. Reserva = verde. Bloqueo = ámbar.</div>
        <div id="<?php echo s($calendarId); ?>-error" role="alert" class="mb-3 hidden rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700"></div>
        <div id="<?php echo s($calendarId); ?>" class="min-h-[72vh]"></div>
    </section>
</div>
<script data-fragment-script="hospitality-ops-calendar">
(function () {
    const root = document.getElementById('<?php echo s($calendarId); ?>');
    if (!root || root.dataset.initialized === '1') return;
    const errorRoot = document.getElementById('<?php echo s($calendarId); ?>-error');
    const feedUrl = <?php echo json_encode($feedUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const showError = function (message) {
        if (!errorRoot) return;
        errorRoot.textContent = message;
        errorRoot.classList.remove('hidden');
    };
    const clearError = function () {
        if (!errorRoot) return;
        errorRoot.textContent = '';
        errorRoot.classList.add('hidden');
    };
    const loadScriptOnce = function (src) {
        return new Promise(function (resolve, reject) {
            const existing = document.querySelector('script[data-hospitality-fullcalendar-src="' + src + '"]');
            if (existing) {
                if (existing.dataset.loaded === '1') {
                    resolve();
                    return;
                }
                existing.addEventListener('load', resolve, { once: true });
                existing.addEventListener('error', function () { reject(new Error('No se pudo cargar ' + src)); }, { once: true });
                return;
            }
            const script = document.createElement('script');
            script.src = src;
            script.async = false;
            script.defer = false;
            script.dataset.hospitalityFullcalendarSrc = src;
            script.addEventListener('load', function () {
                script.dataset.loaded = '1';
                resolve();
            }, { once: true });
            script.addEventListener('error', function () { reject(new Error('No se pudo cargar ' + src)); }, { once: true });
            document.head.appendChild(script);
        });
    };
    const ensureFullCalendar = function () {
        if (window.FullCalendar && typeof window.FullCalendar.Calendar === 'function') {
            return Promise.resolve();
        }
        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
            return window.CRMAssetLoader.load('fullCalendar');
        }
        return loadScriptOnce('assets/js/fullcalendar.global.min.js?v=1');
    };
    const mount = function () {
        if (!(window.FullCalendar && typeof window.FullCalendar.Calendar === 'function')) {
            showError('El calendario no pudo inicializarse porque FullCalendar no está disponible. Recarga la vista o revisa los assets.');
            return;
        }
        root.dataset.initialized = '1';
        const calendar = new FullCalendar.Calendar(root, {
        locale: 'es',
        initialView: window.matchMedia('(max-width: 767px)').matches ? 'listWeek' : 'dayGridMonth',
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
        height: 'auto',
        eventSources: [{
            events: async function(fetchInfo, successCallback, failureCallback) {
                try {
                    const rsp = await fetch(feedUrl + '&start=' + encodeURIComponent(fetchInfo.startStr) + '&end=' + encodeURIComponent(fetchInfo.endStr), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const contentType = rsp.headers.get('content-type') || '';
                    if (!rsp.ok || !contentType.includes('application/json')) {
                        throw new Error('Respuesta inválida del calendario (' + rsp.status + ').');
                    }
                    const data = await rsp.json();
                    if (!Array.isArray(data.events)) {
                        throw new Error(data.error || 'El calendario no devolvió una lista de eventos.');
                    }
                    clearError();
                    successCallback(data.events);
                } catch (error) {
                    showError(error && error.message
                        ? error.message
                        : 'No se pudo cargar la disponibilidad. Recarga la vista e inténtalo de nuevo.');
                    failureCallback(error);
                }
            }
        }],
        dateClick: function(info) {
            const checkin = info.dateStr;
            const checkoutDate = new Date(info.date.getTime() + 86400000);
            const checkout = checkoutDate.toISOString().slice(0, 10);
            const contextualUrl = 'router.php?view=hospitality_ops_estancias&open_create=stay'
                + '&prefill_checkin=' + encodeURIComponent(checkin)
                + '&prefill_checkout=' + encodeURIComponent(checkout)
                + <?php echo json_encode($propertyId ? "'&prefill_property_id=" . (int) $propertyId . "'" : "''"); ?>;
            let pushUrl = 'admin.php?view=hospitality_ops_estancias&open_create=stay'
                + '&prefill_checkin=' + encodeURIComponent(checkin)
                + '&prefill_checkout=' + encodeURIComponent(checkout);
            <?php if ($propertyId): ?>
            pushUrl += '&prefill_property_id=<?php echo (int) $propertyId; ?>';
            <?php endif; ?>
            if (window.htmx) {
                window.htmx.ajax('GET', contextualUrl, '#main-content');
                if (window.history && window.history.pushState) {
                    window.history.pushState({}, '', pushUrl);
                }
                return;
            }
            window.location.assign(pushUrl);
        },
        eventClick: function(info) {
            info.jsEvent.preventDefault();
            const ext = info.event.extendedProps || {};
            const url = ext.edit_url || '';
            const pushUrl = ext.push_url || '';
            if (url && window.htmx) {
                window.htmx.ajax('GET', url, '#main-content');
                if (pushUrl && window.history && window.history.pushState) {
                    window.history.pushState({}, '', pushUrl);
                }
                return;
            }
            if (pushUrl) window.location.assign(pushUrl);
        }
        });
        calendar.render();
    };
    ensureFullCalendar().then(mount).catch(function (error) {
        console.error('Hospedaje calendar assets load error', error);
        showError('No se pudo cargar el calendario. Revisa la conexión o los assets del CRM e inténtalo de nuevo.');
    });
})();
</script>
