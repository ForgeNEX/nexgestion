<?php
require_once __DIR__ . '/../lib/template_fields.php';

$templateStmt = $pdo->query("SELECT id, name, structure_json FROM work_report_templates WHERE is_active = 1 AND usage_scope = 'free' ORDER BY name ASC");
$freeTemplates = $templateStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
foreach ($freeTemplates as &$freeTemplate) {
    $freeTemplate['fields'] = work_reports_normalize_template_fields(json_decode((string) ($freeTemplate['structure_json'] ?? '[]'), true));
}
unset($freeTemplate);
$freeReportId = max(0, (int) ($_GET['report_id'] ?? 0));
$freeReport = null;
if ($freeReportId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM work_reports WHERE id = ? AND user_id = ? AND report_kind = 'free' AND status = 'returned' LIMIT 1");
    $stmt->execute([$freeReportId, (int) ($GLOBALS['current_user_id'] ?? 0)]);
    $freeReport = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
?>
<script data-fragment-script="work-reports-free-report">
(() => {
  const templates = <?= json_encode($freeTemplates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const report = <?= json_encode($freeReport, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const toast = (type, message) => window.CorePines?.toast ? window.CorePines.toast({type, message}) : window.alert(message);
  const component = () => ({
    templates, report, saving:false, templateId: report?.template_id || templates[0]?.id || 0, destination:report?.manual_destination || '', contact:report?.manual_contact || '', address:report?.manual_address || '', originType:report?.origin_type || 'emergency', arrivalTime:report?.arrival_time ? String(report.arrival_time).replace(' ', 'T').slice(0,16) : '', departureTime:report?.departure_time ? String(report.departure_time).replace(' ', 'T').slice(0,16) : '', breakMinutes:report?.break_minutes || 0, travelKm:report?.travel_km || '', latitude:report?.latitude || '', longitude:report?.longitude || '', fields:[],
    init() { if (!this.arrivalTime) this.setNow('arrival'); this.syncTemplate(); },
    get currentTemplate() { return this.templates.find((item) => Number(item.id) === Number(this.templateId)) || null; },
    syncTemplate() { let storedFields = []; try { storedFields = this.report ? JSON.parse(this.report.data_json || '[]') : []; } catch (_error) {} const previous = Array.isArray(storedFields) ? storedFields.reduce((result, field) => ({...result, [field.key]: field}), {}) : {}; this.fields = (this.currentTemplate?.fields || []).map((field) => ({...field, ...(previous[field.key] || {}), value: previous[field.key]?.value ?? (field.type === 'check' ? false : ''), files: previous[field.key]?.files || []})); this.$nextTick(() => window.CoreFilePond?.mount?.(this.$root)); },
    isVisible(field) { return !field.depends_on || this.fields.find((item) => item.key === field.depends_on)?.value === true; },
    setNow(target) { const now = new Date(); now.setMinutes(now.getMinutes() - now.getTimezoneOffset()); this[target === 'arrival' ? 'arrivalTime' : 'departureTime'] = now.toISOString().slice(0,16); },
    locate() { if (!navigator.geolocation) { toast('error','Tu dispositivo no permite obtener la ubicación.'); return; } navigator.geolocation.getCurrentPosition((position) => { this.latitude = position.coords.latitude.toFixed(7); this.longitude = position.coords.longitude.toFixed(7); toast('success','Ubicación actual registrada.'); }, () => toast('error','No se pudo obtener la ubicación.')); },
    validate() { if (!String(this.destination).trim()) return 'Indica el destino o lugar de la intervención.'; for (const field of this.fields.filter((item) => this.isVisible(item) && item.required)) { if (field.type === 'check' && !field.value) return `Completa: ${field.label}`; if (field.type === 'text' && !String(field.value || '').trim()) return `Completa: ${field.label}`; if (['photo', 'doc'].includes(field.type) && !field.files?.length) return `Adjunta: ${field.label}`; } return ''; },
    async submit() { const error = this.validate(); if (error) { toast('error', error); return; } if (!window.confirm('¿Enviar este parte libre a revisión? Después no podrás modificarlo.')) return; this.saving = true; try { const form = new FormData(this.$root); form.set('template_id', this.templateId); form.set('data_json', JSON.stringify(this.fields.map(({uploading, ...field}) => field))); const response = await fetch('router.php?view=work_reports_free_report&action=save_free_report', {method:'POST', body:form}); const result = await response.json(); if (result.status !== 'success') throw new Error(result.message || 'No se pudo enviar el parte.'); window.CoreConfetti?.success(); toast('success', result.message || 'Parte enviado para revisión.'); htmx.ajax('GET', 'router.php?view=work_reports_my_tasks', {target:'#main-content', pushUrl:'admin.php?view=work_reports_my_tasks'}); } catch (error) { toast('error', error.message || 'No se pudo enviar el parte.'); } finally { this.saving = false; } }
  });
  const register = () => window.Alpine?.data('workReportsFreeReport', component);
  if (window.Alpine) register(); else document.addEventListener('alpine:init', register, {once:true});
})();
</script>

<div class="max-w-5xl mx-auto p-4 md:p-8 space-y-6 animate-fade-in" x-data="workReportsFreeReport()" x-init="init()">
  <section class="rounded-xl border border-secondary/20 bg-surface p-6 flex flex-wrap items-start justify-between gap-4">
    <div><p class="label-mono text-[11px] text-secondary">PARTES DE TRABAJO</p><h1 class="mt-2 text-2xl font-bold text-primary"><?= $freeReport ? 'Corregir parte libre' : 'Registrar parte libre' ?></h1><p class="mt-2 max-w-2xl text-secondary"><?= $freeReport ? 'Corrige las observaciones y reenvía el parte a revisión.' : 'Documenta una intervención no planificada. Este parte oficial se enviará a revisión y no requiere cliente ni ruta previa.' ?></p><?php if (!empty($freeReport['review_note'])): ?><p class="mt-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-primary"><strong>Corrección solicitada:</strong> <?= nl2br(htmlspecialchars((string) $freeReport['review_note'])) ?></p><?php endif; ?></div>
    <a href="admin.php?view=work_reports_my_tasks" hx-get="router.php?view=work_reports_my_tasks" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-4 py-2 text-sm font-bold text-primary">Volver a mis tareas</a>
  </section>

  <?php if ($freeTemplates === []): ?>
    <section class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-6 text-primary">No hay tipos de partes libres disponibles. Actualiza el módulo para instalar las tres plantillas base.</section>
  <?php else: ?>
  <form class="space-y-6" @submit.prevent="submit()" enctype="multipart/form-data"><input type="hidden" name="report_id" value="<?= (int) ($freeReport['id'] ?? 0) ?>">
    <section class="rounded-xl border border-secondary/20 bg-surface p-6 space-y-5">
      <header><p class="label-mono text-[10px] text-secondary">DATOS OPERATIVOS</p><h2 class="mt-1 text-lg font-bold text-primary">Intervención no planificada</h2></header>
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <label class="block text-sm font-bold text-primary">Tipo de parte<select name="template_id" x-bind:value="templateId" @change="templateId = $event.target.value; syncTemplate()" data-core-select data-core-select-engine="native" class="mt-2 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 font-normal"><?php foreach ($freeTemplates as $templateOption): ?><option value="<?= (int) $templateOption['id'] ?>"><?= htmlspecialchars((string) $templateOption['name']) ?></option><?php endforeach; ?></select></label>
        <label class="block text-sm font-bold text-primary">Origen<select name="origin_type" x-model="originType" data-core-select class="mt-2 w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 font-normal"><option value="emergency">Emergencia</option><option value="manager_request">Orden del responsable</option><option value="client_request">Solicitud directa</option><option value="recurring">Trabajo recurrente</option><option value="other">Otro</option></select></label>
        <label class="block text-sm font-bold text-primary">Destino o empresa *<input name="manual_destination" x-model="destination" required class="mt-2 h-10 w-full rounded-md border border-secondary/20 bg-neutral px-3 font-normal" placeholder="Nombre del lugar, empresa o destino"></label>
        <label class="block text-sm font-bold text-primary">Persona de contacto<input name="manual_contact" x-model="contact" class="mt-2 h-10 w-full rounded-md border border-secondary/20 bg-neutral px-3 font-normal" placeholder="Nombre y teléfono si procede"></label>
        <label class="block text-sm font-bold text-primary md:col-span-2">Dirección o ubicación<input name="manual_address" x-model="address" class="mt-2 h-10 w-full rounded-md border border-secondary/20 bg-neutral px-3 font-normal" placeholder="Dirección, municipio o referencia de acceso"></label>
        <label class="block text-sm font-bold text-primary">Llegada<div class="mt-2 flex gap-2"><input name="arrival_time" type="datetime-local" x-model="arrivalTime" class="h-10 min-w-0 flex-1 rounded-md border border-secondary/20 bg-neutral px-3 font-normal"><button type="button" @click="setNow('arrival')" class="rounded-md border border-secondary/20 px-3 text-xs">Ahora</button></div></label>
        <label class="block text-sm font-bold text-primary">Salida<div class="mt-2 flex gap-2"><input name="departure_time" type="datetime-local" x-model="departureTime" class="h-10 min-w-0 flex-1 rounded-md border border-secondary/20 bg-neutral px-3 font-normal"><button type="button" @click="setNow('departure')" class="rounded-md border border-secondary/20 px-3 text-xs">Ahora</button></div></label>
        <label class="block text-sm font-bold text-primary">Pausa (minutos)<input name="break_minutes" type="number" min="0" x-model="breakMinutes" class="mt-2 h-10 w-full rounded-md border border-secondary/20 bg-neutral px-3 font-normal"></label>
        <label class="block text-sm font-bold text-primary">Kilómetros de desplazamiento<input name="travel_km" type="number" min="0" step="0.1" x-model="travelKm" class="mt-2 h-10 w-full rounded-md border border-secondary/20 bg-neutral px-3 font-normal"></label>
      </div>
      <div class="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-secondary/20 p-3"><button type="button" @click="locate()" class="rounded-md border border-secondary/20 px-3 py-2 text-sm font-bold">Usar mi ubicación</button><span class="text-xs text-secondary" x-show="latitude && longitude" x-text="`${latitude}, ${longitude}`"></span><input type="hidden" name="latitude" x-model="latitude"><input type="hidden" name="longitude" x-model="longitude"></div>
    </section>

    <section class="rounded-xl border border-secondary/20 bg-surface p-6 space-y-5"><header><p class="label-mono text-[10px] text-secondary">FORMULARIO</p><h2 class="mt-1 text-lg font-bold text-primary" x-text="currentTemplate?.name"></h2></header><div class="grid grid-cols-1 gap-4 md:grid-cols-2"><template x-for="field in fields" :key="field.key"><label x-show="isVisible(field)" class="block text-sm font-bold text-primary"><span x-text="field.label + (field.required ? ' *' : '')"></span><template x-if="field.type === 'check'"><input type="checkbox" class="ml-3" x-model="field.value"></template><template x-if="field.type === 'text'"><input type="text" x-model="field.value" :placeholder="field.placeholder" class="mt-2 h-10 w-full rounded-md border border-secondary/20 bg-neutral px-3 font-normal"></template><template x-if="field.type === 'photo' || field.type === 'doc'"><span class="mt-2 block"><span class="mb-2 block text-xs font-normal text-secondary" x-text="field.help"></span><input type="file" :name="'files[' + field.key + ']'" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false" :data-core-filepond-label-idle="field.type === 'photo' ? 'Arrastra una foto o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>' : 'Arrastra un documento o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>'" :data-core-filepond-expected-types="field.type === 'photo' ? 'Admite JPG, PNG y WEBP' : 'Admite PDF, DOC o DOCX'" :accept="field.type === 'photo' ? 'image/jpeg,image/png,image/webp' : 'application/pdf,.doc,.docx'" @change="field.files = $event.target.files?.length ? [{name:$event.target.files[0].name}] : []"><span class="mt-1 block text-xs font-normal text-secondary" x-show="field.files.length" x-text="field.files[0]?.name"></span></span></template><span class="mt-1 block text-xs font-normal text-secondary" x-show="field.help" x-text="field.help"></span></label></template></div></section>
    <footer class="flex justify-end"><button type="submit" :disabled="saving" class="rounded-md bg-tertiary px-5 py-3 text-sm font-bold text-on_primary disabled:opacity-60" x-text="saving ? 'Enviando…' : 'Enviar parte a revisión'"></button></footer>
  </form>
  <?php endif; ?>
</div>
