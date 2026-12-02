<?php

require_once __DIR__ . '/../lib.php';
$catalog = transfers_catalog($pdo);
$vehicles = $catalog['vehicles'];
$from = (string) ($_GET['from'] ?? date('Y-m-d'));
$to = (string) ($_GET['to'] ?? date('Y-m-d', strtotime($from . ' +13 day')));
$feedUrl = 'router.php?view=transfers_calendario&action=calendar_feed';
$calendarId = 'transfers-calendar-' . substr(md5((string) microtime(true) . (string) mt_rand()), 0, 8);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Transfers · Calendario';
    $moduleHeroDescription = 'Vista especializada de reservas y bloqueos. También se proyecta al calendario global del CRM.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div id="transfers-calendar-root" data-module-root="transfers-calendar" class="space-y-6">
    <nav class="flex flex-wrap gap-2" aria-label="Secciones de Transfers"><a href="router.php?view=transfers_panel" hx-get="router.php?view=transfers_panel" hx-target="#main-content" class="rounded-full border border-secondary/20 px-4 py-2 text-xs font-semibold text-primary">Reservas</a><a href="router.php?view=transfers_calendario" hx-get="router.php?view=transfers_calendario" hx-target="#main-content" class="rounded-full bg-tertiary px-4 py-2 text-xs font-semibold text-white">Calendario</a><a href="router.php?view=transfers_catalogo" hx-get="router.php?view=transfers_catalogo" hx-target="#main-content" class="rounded-full border border-secondary/20 px-4 py-2 text-xs font-semibold text-primary">Catálogo</a></nav>
    <section class="rounded-2xl border border-secondary/10 bg-surface p-4"><form class="grid gap-3 md:grid-cols-4" hx-get="router.php?view=transfers_calendario" hx-target="#main-content"><label class="text-sm text-secondary">Desde<input type="date" name="from" value="<?php echo s($from); ?>" class="mt-1 w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2 text-sm text-primary"></label><label class="text-sm text-secondary">Hasta<input type="date" name="to" value="<?php echo s($to); ?>" class="mt-1 w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2 text-sm text-primary"></label><div class="flex items-end"><button class="w-full rounded-xl bg-tertiary px-4 py-2 text-sm font-semibold text-white">Actualizar</button></div></form></section>
    <section class="grid gap-6 xl:grid-cols-[1fr_320px]"><section class="rounded-2xl border border-secondary/10 bg-surface p-4"><div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="text-xs text-secondary">Verde = reserva · ámbar = bloqueo</p><a href="router.php?view=transfers_panel" hx-get="router.php?view=transfers_panel" hx-target="#main-content" class="text-xs font-semibold text-tertiary">Abrir bandeja</a></div><div id="<?php echo s($calendarId); ?>" class="min-h-[72vh]"></div></section><section class="rounded-2xl border border-secondary/10 bg-surface p-5"><p class="label-mono text-[10px] uppercase tracking-[0.16em] text-secondary">Disponibilidad</p><h2 class="mt-1 text-lg font-display font-bold text-primary">Crear bloqueo</h2><p class="mt-1 text-sm text-secondary">Bloqueo global o de un vehículo para que la landing no lo ofrezca.</p><form method="post" action="router.php?view=transfers_calendario&action=create_block" class="mt-4 grid gap-3"><label class="text-sm text-secondary">Vehículo<select name="vehicle_id" class="mt-1 w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2 text-sm text-primary"><option value="">Toda la flota</option><?php foreach ($vehicles as $vehicle): ?><option value="<?php echo (int) $vehicle['id']; ?>"><?php echo s((string) $vehicle['name']); ?></option><?php endforeach; ?></select></label><label class="text-sm text-secondary">Inicio<input type="datetime-local" name="start_at" required value="<?php echo s($from); ?>T08:00" class="mt-1 w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2 text-sm text-primary"></label><label class="text-sm text-secondary">Fin<input type="datetime-local" name="end_at" required value="<?php echo s($from); ?>T12:00" class="mt-1 w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2 text-sm text-primary"></label><label class="text-sm text-secondary">Motivo<input name="reason" required maxlength="190" placeholder="Mantenimiento, descanso…" class="mt-1 w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2 text-sm text-primary"></label><button class="rounded-xl bg-amber-600 px-4 py-3 text-sm font-semibold text-white">Bloquear disponibilidad</button></form></section></section>
</div>
<script data-fragment-script="transfers-calendar">
(function () {
    const root = document.getElementById('<?php echo s($calendarId); ?>');
    if (!root || root.dataset.initialized === '1') return;
    const feedUrl = <?php echo json_encode($feedUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const fail = function (message) { root.innerHTML = '<div role="alert" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">' + message + '</div>'; };
    const load = function () {
        if (window.FullCalendar && typeof window.FullCalendar.Calendar === 'function') return Promise.resolve();
        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') return window.CRMAssetLoader.load('fullCalendar');
        return new Promise(function (resolve, reject) { const existing = document.querySelector('script[data-transfers-fullcalendar]'); if (existing) { existing.addEventListener('load', resolve, {once:true}); existing.addEventListener('error', reject, {once:true}); return; } const script = document.createElement('script'); script.src = 'assets/js/fullcalendar.global.min.js?v=1'; script.dataset.transfersFullcalendar = '1'; script.onload = resolve; script.onerror = reject; document.head.appendChild(script); });
    };
    load().then(function () { if (!window.FullCalendar) { fail('FullCalendar no está disponible.'); return; } root.dataset.initialized = '1'; const calendar = new FullCalendar.Calendar(root, { locale: 'es', initialView: window.matchMedia('(max-width: 767px)').matches ? 'listWeek' : 'dayGridMonth', headerToolbar: {left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,listWeek'}, buttonText: {today: 'Hoy', month: 'Mes', week: 'Semana', list: 'Lista'}, height: 'auto', events: async function (info, success, failure) { try { const response = await fetch(feedUrl + '&start=' + encodeURIComponent(info.startStr) + '&end=' + encodeURIComponent(info.endStr), {headers: {'X-Requested-With': 'XMLHttpRequest'}}); const data = await response.json(); success(Array.isArray(data.events) ? data.events : []); } catch (error) { failure(error); } }, eventClick: function (info) { const url = info.event.extendedProps && info.event.extendedProps.edit_url; if (url && window.htmx) { info.jsEvent.preventDefault(); window.htmx.ajax('GET', url, '#main-content'); } } }); calendar.render(); }).catch(function () { fail('No se pudo cargar el calendario del CRM.'); });
})();
</script>
