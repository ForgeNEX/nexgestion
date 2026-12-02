<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el módulo Energía desde Módulos.</p></div>';
    return;
}
$serviceLabels = energia_service_labels();
$isFloatingModal = (string) ($_GET['modal'] ?? '') === '1';
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canCreateContract = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_contratos.crear', $groupId);
$states = array_values(array_filter(energia_estados($pdo), static fn(array $state): bool => (int) ($state['activo'] ?? 0) === 1));
$carriers = $pdo->query('SELECT id, nombre FROM mod_energia_comercializadoras WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$gerencias = $pdo->query('SELECT id, nombre FROM mod_energia_gerencias WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$selected = [
    'estado' => trim((string) ($_GET['estado'] ?? '')),
    'servicio' => trim((string) ($_GET['servicio'] ?? '')),
    'carrier_id' => (int) ($_GET['carrier_id'] ?? 0),
    'gerencia_id' => (int) ($_GET['gerencia_id'] ?? 0),
];
$calendarId = 'energia-contract-calendar-' . substr(md5((string) microtime(true) . (string) mt_rand()), 0, 10);
?>
<div class="space-y-6 <?php echo $isFloatingModal ? 'p-1' : ''; ?>" id="<?php echo s($calendarId); ?>" data-core-select-engine="native">
  <?php if (!$isFloatingModal): ?><?php ob_start(); ?><div class="flex flex-wrap gap-2"><button hx-get="router.php?view=energia_contratos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Vista avanzada</button><button hx-get="router.php?view=energia_contratos&modo=kanban" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Kanban</button><?php if ($canCreateContract): ?><button hx-get="router.php?view=energia_contrato_form&id=0" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Nuevo contrato</button><?php endif; ?></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'energy'; $moduleHeroTitle = 'Energía · Calendario'; $moduleHeroDescription = 'Altas, activaciones, bajas y renovaciones en una lectura operativa conectada al expediente.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?><?php else: ?><div class="rounded-lg border border-tertiary/15 bg-tertiary/5 px-4 py-3"><p class="label-mono text-[10px] text-tertiary">Seguimiento contextual</p><p class="mt-1 text-sm text-secondary">Altas, activaciones, bajas y renovaciones sin abandonar el listado de contratos.</p></div><?php endif; ?>
  <form data-energia-calendar-filters <?php echo $isFloatingModal ? 'method="get" action="router.php?view=energia_calendario&modal=1" data-core-floating-view-form' : 'hx-get="router.php?view=energia_calendario" hx-target="#main-content"'; ?> class="rounded-xl border border-secondary/10 bg-surface p-4 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3"><select name="estado" data-core-select class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos los estados</option><?php foreach ($states as $state): ?><option value="<?php echo s((string) $state['clave']); ?>" <?php echo $selected['estado'] === (string) $state['clave'] ? 'selected' : ''; ?>><?php echo s((string) $state['nombre']); ?></option><?php endforeach; ?></select><select name="servicio" data-core-select class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos los servicios</option><?php foreach ($serviceLabels as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo $selected['servicio'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select><select name="carrier_id" data-core-select class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todas las comercializadoras</option><?php foreach ($carriers as $carrier): ?><option value="<?php echo (int) $carrier['id']; ?>" <?php echo $selected['carrier_id'] === (int) $carrier['id'] ? 'selected' : ''; ?>><?php echo s((string) $carrier['nombre']); ?></option><?php endforeach; ?></select><select name="gerencia_id" data-core-select class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todas las gerencias</option><?php foreach ($gerencias as $gerencia): ?><option value="<?php echo (int) $gerencia['id']; ?>" <?php echo $selected['gerencia_id'] === (int) $gerencia['id'] ? 'selected' : ''; ?>><?php echo s((string) $gerencia['nombre']); ?></option><?php endforeach; ?></select><button class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm">Aplicar filtros</button><fieldset class="md:col-span-2 xl:col-span-5 flex flex-wrap gap-4 pt-1"><legend class="sr-only">Hitos</legend><?php foreach (['alta' => ['Alta', 'bg-blue-500'], 'activacion' => ['Activación', 'bg-emerald-500'], 'baja' => ['Baja / cancelación', 'bg-rose-500'], 'renovacion' => ['Renovación', 'bg-amber-500']] as $type => [$label, $colorClass]): ?><label class="inline-flex items-center gap-2 text-xs text-primary"><input type="checkbox" name="event_types[]" value="<?php echo s($type); ?>" checked class="rounded border-secondary/30 text-tertiary" data-energia-calendar-kind><span class="w-2 h-2 rounded-full <?php echo $colorClass; ?>"></span><?php echo s($label); ?></label><?php endforeach; ?></fieldset></form>
  <section class="rounded-xl border border-secondary/10 bg-surface p-4 overflow-hidden"><div class="mb-4 flex flex-wrap gap-3 label-mono text-[9px] text-secondary"><span>Azul: alta</span><span>Verde: activación</span><span>Rojo: baja</span><span>Ámbar: renovación</span></div><div data-energia-calendar-host class="min-h-[68vh]"></div></section>
</div>
<script data-fragment-script="energia-contract-calendar">
(() => {
  const isFloatingModal = <?php echo $isFloatingModal ? 'true' : 'false'; ?>;
  const root = document.getElementById(<?php echo json_encode($calendarId); ?>);
  if (!root || root.dataset.calendarReady === '1') return;
  root.dataset.calendarReady = '1';
  const host = root.querySelector('[data-energia-calendar-host]');
  const form = root.querySelector('[data-energia-calendar-filters]');
  if (!host || !form) return;
  const asset = <?php echo json_encode(app_path('assets/js/fullcalendar.global.min.js')); ?>;
  const loadCalendar = () => new Promise((resolve, reject) => {
    if (window.FullCalendar) return resolve();
    const selector = 'script[data-energia-fullcalendar-src="' + CSS.escape(asset) + '"]';
    const existing = document.querySelector(selector);
    if (existing) { existing.addEventListener('load', resolve, {once:true}); existing.addEventListener('error', reject, {once:true}); return; }
    const script = document.createElement('script'); script.src = asset; script.async = false; script.dataset.energiaFullcalendarSrc = asset;
    script.addEventListener('load', resolve, {once:true}); script.addEventListener('error', reject, {once:true}); document.head.appendChild(script);
  });
  loadCalendar().then(() => {
    if (!window.FullCalendar) throw new Error('FullCalendar no disponible');
    const calendar = new FullCalendar.Calendar(host, {locale:'es', initialView: window.matchMedia('(max-width: 767px)').matches ? 'listWeek' : 'dayGridMonth', height:'auto', headerToolbar:{left:'prev,next today',center:'title',right:'dayGridMonth,timeGridWeek,listWeek'}, buttonText:{today:'Hoy',month:'Mes',week:'Semana',list:'Lista'}, eventSources:[{events: async (fetchInfo, success, failure) => { try { const params = new URLSearchParams(new FormData(form)); params.set('start', fetchInfo.startStr); params.set('end', fetchInfo.endStr); const response = await fetch('router.php?view=energia_calendario&action=calendar_feed&' + params.toString(), {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}}); if (!response.ok) throw new Error('calendar-feed'); const payload = await response.json(); success(Array.isArray(payload.events) ? payload.events : []); } catch (error) { failure(error); } }}], eventClick(info) { info.jsEvent.preventDefault(); const url = info.event.extendedProps?.detail_url || ''; if (url && window.htmx) { if (isFloatingModal && window.CoreFloatingView) window.CoreFloatingView.close(); window.htmx.ajax('GET', url, '#main-content'); } }});
    calendar.render();
    root.querySelectorAll('[data-energia-calendar-kind]').forEach((input) => input.addEventListener('change', () => calendar.refetchEvents()));
  }).catch(() => { host.innerHTML = '<div class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 label-mono text-[10px] text-red-700">No se pudo cargar el calendario de contratos.</div>'; });
})();
</script>
