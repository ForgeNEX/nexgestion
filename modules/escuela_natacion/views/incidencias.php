<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/SwimOperations.php';

use App\Modules\EscuelaNatacion\SwimOperations;

/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$incidents = $staff = [];
try {
    $incidents = $pdo->query("SELECT i.id, i.category, i.title, i.description, i.status, i.assigned_user_id, i.resolution, i.created_at, i.updated_at, u.name AS assigned_name, (SELECT COUNT(*) FROM mod_swim_incident_history h WHERE h.incident_id = i.id) AS history_count FROM mod_swim_operational_incidents i LEFT JOIN users u ON u.id = i.assigned_user_id ORDER BY CASE i.status WHEN 'abierta' THEN 1 WHEN 'en_progreso' THEN 2 WHEN 'resuelta' THEN 3 ELSE 4 END, i.created_at DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $staff = $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log('escuela_natacion incidents view error: ' . $e->getMessage());
}
$rowsJson = json_encode($incidents, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]';
$staffJson = json_encode($staff, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]';
$moduleHeroTitle = 'Incidencias operativas';
$moduleHeroDescription = 'Instalación, material, seguridad de piscina y organización, con responsable y trazabilidad.';
require __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div id="swim-incidents-root" class="mt-5 space-y-5" data-core-select-engine="native">
    <?php if ($flash): ?><?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? '')); ?><div data-action-feedback="1" data-feedback-type="<?php echo $feedbackOk ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s($feedbackMessage); ?>" data-ds-component="badge" data-ds-accent="<?php echo $feedbackOk ? 'success' : 'danger'; ?>" data-ds-accent-role="indicator" role="<?php echo $feedbackOk ? 'status' : 'alert'; ?>" class="rounded-md border px-4 py-3 text-sm"><?php echo s($feedbackMessage); ?></div><?php endif; ?>
    <div data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="indicator" role="note" class="rounded-lg border p-4 text-sm"><strong>Privacidad:</strong> no registres información sanitaria, diagnósticos, lesiones ni información disciplinaria de menores. Estas incidencias no se vinculan a alumnos.</div>
    <details class="rounded-lg border border-secondary/15 bg-surface p-4"><summary class="cursor-pointer font-semibold text-primary">Nueva incidencia operativa</summary><form class="grid gap-3 pt-4 md:grid-cols-2" hx-post="router.php?view=natacion_incidencias&action=create_operational_incident" hx-target="#main-content"><select name="category" required data-core-select data-core-select-search="false" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"><?php foreach (SwimOperations::INCIDENT_CATEGORIES as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select><select name="assigned_user_id" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2"><option value="">Sin asignar</option><?php foreach ($staff as $user): ?><option value="<?php echo (int) $user['id']; ?>"><?php echo s((string) $user['name']); ?></option><?php endforeach; ?></select><input name="title" required maxlength="160" placeholder="Título operativo" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 md:col-span-2"><textarea name="description" required maxlength="1000" rows="3" placeholder="Describe el problema operativo, sin datos personales sensibles" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 md:col-span-2"></textarea><button class="rounded-md bg-tertiary px-4 py-2 font-semibold text-white md:col-span-2">Crear incidencia</button></form></details>
    <section class="rounded-lg border border-secondary/15 bg-surface"><div class="border-b border-secondary/10 p-4"><h3 class="font-semibold text-primary">Cola operativa</h3><p class="mt-1 text-xs text-secondary">Los cambios de estado y resolución quedan registrados en el historial.</p></div><div id="swim-incidents-table" class="p-4"></div></section>
</div>
<script data-fragment-script="swim-incidents-tabulator">
(() => {
    window.CoreSelect?.mount(document.getElementById('swim-incidents-root') || document);
    const root = document.getElementById('swim-incidents-table');
    if (!root || root.dataset.mounted === 'true') return;
    const rows = <?php echo $rowsJson; ?>;
    const staff = <?php echo $staffJson; ?>;
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    const statusLabels = {abierta:'Abierta',en_progreso:'En progreso',resuelta:'Resuelta',cerrada:'Cerrada'};
    const staffOptions = ['<option value="">Sin asignar</option>'].concat(staff.map((user) => `<option value="${Number(user.id)}">${esc(user.name)}</option>`)).join('');
    const mount = () => {
    if (!root.isConnected || root.dataset.mounted === 'true') return;
    root.dataset.mounted = 'true';
    new window.Tabulator(root, {data: rows, layout:'fitColumns', responsiveLayout:'collapse', pagination:true, paginationSize:25, renderComplete:()=>window.CoreSelect?.mount(root), columns:[
        {title:'Categoría',field:'category',width:160,formatter:(cell)=>esc(<?php echo json_encode(SwimOperations::INCIDENT_CATEGORIES, JSON_UNESCAPED_UNICODE); ?>[cell.getValue()] || cell.getValue())},
        {title:'Incidencia',field:'title',minWidth:220,formatter:(cell)=>`<strong>${esc(cell.getValue())}</strong><div class="text-xs text-secondary">${esc(cell.getRow().getData().description)}</div>`},
        {title:'Estado',field:'status',width:130,formatter:(cell)=>esc(statusLabels[cell.getValue()] || cell.getValue())},
        {title:'Responsable',field:'assigned_name',width:170,formatter:(cell)=>esc(cell.getValue() || 'Sin asignar')},
        {title:'Trazas',field:'history_count',width:80,hozAlign:'center'},
        {title:'Gestionar',field:'id',minWidth:360,headerSort:false,formatter:(cell)=>{const row=cell.getRow().getData(); const selected=(value)=>row.status===value?' selected':''; const assigned=staffOptions.replace(`value="${Number(row.assigned_user_id)}"`,`value="${Number(row.assigned_user_id)}" selected`); return `<div class="grid gap-1" data-core-select-engine="native"><select data-role="status" data-core-select data-core-select-search="false" class="rounded border px-2 py-1 text-xs"><option value="abierta"${selected('abierta')}>Abierta</option><option value="en_progreso"${selected('en_progreso')}>En progreso</option><option value="resuelta"${selected('resuelta')}>Resuelta</option><option value="cerrada"${selected('cerrada')}>Cerrada</option></select><select data-role="assigned" data-core-select class="rounded border px-2 py-1 text-xs">${assigned}</select><input data-role="resolution" maxlength="1000" value="${esc(row.resolution || '')}" placeholder="Resolución (obligatoria al cerrar)" class="rounded border px-2 py-1 text-xs"><button data-role="save" class="rounded bg-tertiary px-2 py-1 text-xs font-semibold text-white">Guardar</button></div>`;},cellClick:(event,cell)=>{if(event.target?.dataset?.role!=='save'||!window.htmx)return;const holder=event.target.parentElement;const statusControl=holder.querySelector('[data-role=status]');const assignedControl=holder.querySelector('[data-role=assigned]');window.htmx.ajax('POST','router.php?view=natacion_incidencias&action=update_operational_incident',{target:'#main-content',swap:'innerHTML',values:{incident_id:cell.getValue(),status:window.CoreSelect?.getValue?window.CoreSelect.getValue(statusControl):statusControl.value,assigned_user_id:window.CoreSelect?.getValue?window.CoreSelect.getValue(assignedControl):assignedControl.value,resolution:holder.querySelector('[data-role=resolution]').value}});}}
    ]});
    };
    if (window.Tabulator) mount();
    else if (window.CRMAssetLoader) window.CRMAssetLoader.load('tabulator').then(mount).catch((error) => console.error('No se pudo cargar la cola de incidencias.', error));
})();
</script>
