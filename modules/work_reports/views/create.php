<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/work_reports/views/create.php
/** @var PDO $pdo */
require_once __DIR__ . '/../lib/template_fields.php';
require_once __DIR__ . '/../../../auth.php';

$currentUser = auth_get_current_user($pdo);
$currentUserName = trim((string) ($currentUser['name'] ?? ''));

$stmt = $pdo->query("SELECT * FROM work_report_templates WHERE is_active = 1 ORDER BY name ASC, id DESC");
$templates = $stmt->fetchAll(PDO::FETCH_ASSOC);
$selectedTemplateId = (int) ($_GET['template_id'] ?? 0);
$template = null;
foreach ($templates as &$templateRow) {
    $templateRow['normalized_fields'] = work_reports_normalize_template_fields(json_decode((string) ($templateRow['structure_json'] ?? '[]'), true));
    if ($selectedTemplateId > 0 && (int) ($templateRow['id'] ?? 0) === $selectedTemplateId) {
        $template = $templateRow;
    }
}
unset($templateRow);

if (!$template && !empty($templates)) {
    $template = $templates[0];
    $selectedTemplateId = (int) ($template['id'] ?? 0);
}

if (!$template) {
    echo "<div class='p-12 text-center opacity-50'><p class='label-mono uppercase tracking-widest text-secondary'>No hay plantillas de partes activas.</p></div>";
    return;
}

$fields = is_array($template['normalized_fields'] ?? null) ? $template['normalized_fields'] : [];

// Obtener clientes para el selector
$stmtClients = $pdo->query("SELECT id, name FROM clients ORDER BY name ASC");
$clients = $stmtClients->fetchAll(PDO::FETCH_ASSOC);

$planDate = trim((string) ($_GET['plan_date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $planDate)) {
    $planDate = date('Y-m-d');
}
$availablePlanPoints = [];
try {
    $stmtPlanPoints = $pdo->prepare("
        SELECT p.id, p.title, p.address, p.priority, p.status, p.client_id, c.name AS client_name
        FROM work_route_plan_points p
        LEFT JOIN clients c ON c.id = p.client_id
        LEFT JOIN work_route_plans rp ON rp.id = p.plan_id
        WHERE rp.plan_date = ? AND p.status IN ('pending', 'assigned', 'in_progress')
        ORDER BY p.sort_order ASC, p.id ASC
    ");
    $stmtPlanPoints->execute([$planDate]);
    $availablePlanPoints = $stmtPlanPoints->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $availablePlanPoints = [];
}

$prefillPlanPoint = null;
$prefillClientId = (int) ($_GET['client_id'] ?? 0);
$prefillPlanPointId = (int) ($_GET['plan_point_id'] ?? 0);
if ($prefillPlanPointId > 0) {
    try {
        $stmtPoint = $pdo->prepare("
            SELECT p.*, c.name AS client_name
            FROM work_route_plan_points p
            LEFT JOIN clients c ON c.id = p.client_id
            WHERE p.id = ? LIMIT 1
        ");
        $stmtPoint->execute([$prefillPlanPointId]);
        $prefillPlanPoint = $stmtPoint->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($prefillPlanPoint && (int) ($prefillPlanPoint['client_id'] ?? 0) > 0) {
            $prefillClientId = (int) $prefillPlanPoint['client_id'];
        }
    } catch (Throwable $e) {
        $prefillPlanPoint = null;
    }
}
?>

<style>
    .wr-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        border-radius: 0.55rem;
        border: 1px solid transparent;
        font-weight: 700;
        transition: background-color .15s ease, color .15s ease, border-color .15s ease, transform .15s ease, box-shadow .15s ease;
    }
    .wr-btn:focus-visible {
        outline: 2px solid color-mix(in srgb, var(--color-tertiary) 35%, transparent);
        outline-offset: 1px;
    }
    .wr-btn:disabled { opacity: .6; cursor: not-allowed; transform: none; }
    .wr-btn-sm { padding: .45rem .7rem; font-size: .72rem; }
    .wr-btn-md { padding: .55rem .95rem; font-size: .78rem; }
    .wr-btn-lg { padding: .9rem 1.2rem; font-size: .84rem; width: 100%; }
    .wr-btn-icon { width: 2rem; height: 2rem; padding: 0; }
    .wr-btn-primary {
        background: var(--color-tertiary);
        color: var(--color-on_primary);
        box-shadow: 0 8px 18px color-mix(in srgb, var(--color-tertiary) 18%, transparent);
    }
    .wr-btn-primary:hover:not(:disabled) { opacity: .92; transform: translateY(-1px); }
    .wr-btn-neutral {
        background: var(--color-neutral);
        border-color: color-mix(in srgb, var(--color-secondary) 24%, transparent);
        color: var(--color-primary);
    }
    .wr-btn-neutral:hover:not(:disabled) {
        border-color: color-mix(in srgb, var(--color-tertiary) 40%, transparent);
        color: var(--color-tertiary);
        background: color-mix(in srgb, var(--color-tertiary) 8%, var(--color-neutral));
    }
    .wr-btn-ghost {
        background: transparent;
        border-color: color-mix(in srgb, var(--color-secondary) 22%, transparent);
        color: var(--color-secondary);
    }
    .wr-btn-ghost:hover:not(:disabled) {
        color: var(--color-primary);
        border-color: color-mix(in srgb, var(--color-primary) 30%, transparent);
        background: color-mix(in srgb, var(--color-primary) 6%, transparent);
    }
    .wr-btn-danger {
        background: color-mix(in srgb, var(--color-primary) 10%, transparent);
        border-color: color-mix(in srgb, var(--color-primary) 26%, transparent);
        color: var(--color-primary);
    }
    .wr-btn-danger:hover:not(:disabled) {
        background: color-mix(in srgb, var(--color-primary) 16%, transparent);
        border-color: color-mix(in srgb, var(--color-primary) 32%, transparent);
    }
</style>

<script src="assets/vendor/signature_pad/signature_pad.umd.min.js?v=1"></script>

<script data-fragment-script="work-reports-create">
(() => {
    const availablePlanPoints = <?= json_encode($availablePlanPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const prefillPlanPoint = <?= json_encode($prefillPlanPoint, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const prefillClientId = <?= (int) $prefillClientId ?>;
    const prefillPlanPointId = <?= (int) $prefillPlanPointId ?>;
    const currentUserName = <?= json_encode($currentUserName, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const availableClients = <?= json_encode(array_map(static function (array $client): array {
        return [
            'id' => (int) ($client['id'] ?? 0),
            'name' => (string) ($client['name'] ?? ''),
        ];
    }, $clients), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const availableTemplates = <?= json_encode(array_map(static function (array $templateRow): array {
        return [
            'id' => (int) ($templateRow['id'] ?? 0),
            'name' => (string) ($templateRow['name'] ?? ''),
            'fields' => is_array($templateRow['normalized_fields'] ?? null) ? $templateRow['normalized_fields'] : [],
        ];
    }, $templates), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const toast = (type, message) => {
        if (window.CorePines && typeof window.CorePines.toast === 'function') {
            window.CorePines.toast({ type, message });
            return;
        }
        window.alert(message);
    };
    const workReportFillerFactory = () => ({
        saving: false,
        templateId: <?= (int) $template['id'] ?>,
        availableTemplates: Array.isArray(availableTemplates) ? availableTemplates : [],
        clientId: prefillClientId > 0 ? String(prefillClientId) : '',
        availableClients: Array.isArray(availableClients) ? availableClients : [],
        planPointId: prefillPlanPointId > 0 ? prefillPlanPointId : 0,
        arrivalTime: '',
        departureTime: '',
        breakMinutes: 0,
        availablePlanPoints: Array.isArray(availablePlanPoints) ? availablePlanPoints : [],
        selectedPlanPointSummary: prefillPlanPoint || null,
        dynamicFields: [],
        technicianSignerName: currentUserName || '',
        clientSignerName: '',
        technicianSignatureData: '',
        clientSignatureData: '',
        technicianPad: null,
        clientPad: null,

        init() {
            this.syncTemplateState();
            this.$watch('clientId', () => this.syncClientSignerName());
            if (this.planPointId > 0) {
                this.applyPlanPointSelection(String(this.planPointId));
            }
            this.$nextTick(() => this.setupSignaturePads());
        },
        get currentTemplate() {
            return this.availableTemplates.find((item) => Number(item.id) === Number(this.templateId)) || this.availableTemplates[0] || null;
        },
        get currentTemplateName() {
            return this.currentTemplate?.name || 'Parte de trabajo';
        },
        get selectedClientName() {
            return this.availableClients.find((item) => String(item.id) === String(this.clientId))?.name || '';
        },
        makeFieldState(fields) {
            return (Array.isArray(fields) ? fields : []).map((field) => ({
                ...field,
                value: field.type === 'check' ? false : '',
                files: [],
                uploading: false
            }));
        },
        syncTemplateState() {
            this.dynamicFields = this.makeFieldState(this.currentTemplate?.fields || []);
        },
        syncClientSignerName() {
            if (!String(this.clientSignerName || '').trim()) {
                this.clientSignerName = this.selectedClientName || '';
            }
        },
        resizeSignaturePad(canvas, pad, value = '') {
            if (!(canvas instanceof HTMLCanvasElement) || !pad) return;
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            const width = canvas.offsetWidth || 320;
            const height = canvas.offsetHeight || 160;
            canvas.width = Math.floor(width * ratio);
            canvas.height = Math.floor(height * ratio);
            const ctx = canvas.getContext('2d');
            if (ctx) {
                ctx.scale(ratio, ratio);
            }
            pad.clear();
            if (value && typeof value === 'string' && value.startsWith('data:image/')) {
                const image = new Image();
                image.onload = () => {
                    const drawCtx = canvas.getContext('2d');
                    if (!drawCtx) return;
                    drawCtx.clearRect(0, 0, width, height);
                    drawCtx.drawImage(image, 0, 0, width, height);
                    pad._empty = false;
                };
                image.src = value;
            }
        },
        setupSignaturePads() {
            if (typeof window.SignaturePad !== 'function') return;
            if (this.$refs.techSignatureCanvas instanceof HTMLCanvasElement && !this.technicianPad) {
                this.technicianPad = new window.SignaturePad(this.$refs.techSignatureCanvas, { penColor: '#0f172a', backgroundColor: '#ffffff' });
                this.resizeSignaturePad(this.$refs.techSignatureCanvas, this.technicianPad, this.technicianSignatureData);
            }
            if (this.$refs.clientSignatureCanvas instanceof HTMLCanvasElement && !this.clientPad) {
                this.clientPad = new window.SignaturePad(this.$refs.clientSignatureCanvas, { penColor: '#0f172a', backgroundColor: '#ffffff' });
                this.resizeSignaturePad(this.$refs.clientSignatureCanvas, this.clientPad, this.clientSignatureData);
            }
        },
        clearSignature(type) {
            if (type === 'technician' && this.technicianPad) {
                this.technicianPad.clear();
                this.technicianSignatureData = '';
                return;
            }
            if (type === 'client' && this.clientPad) {
                this.clientPad.clear();
                this.clientSignatureData = '';
            }
        },
        captureSignature(type) {
            if (type === 'technician' && this.technicianPad) {
                this.technicianSignatureData = this.technicianPad.isEmpty() ? '' : this.technicianPad.toDataURL('image/png');
                return;
            }
            if (type === 'client' && this.clientPad) {
                this.clientSignatureData = this.clientPad.isEmpty() ? '' : this.clientPad.toDataURL('image/png');
            }
        },
        buildPayloadFields() {
            const payload = Array.isArray(this.dynamicFields) ? [...this.dynamicFields] : [];
            payload.push({
                key: 'firma_tecnico_sat',
                type: 'signature',
                label: 'Firma del tecnico',
                required: false,
                depends_on: '',
                signer_name: this.technicianSignerName,
                value: this.technicianSignatureData
            });
            payload.push({
                key: 'firma_cliente_sat',
                type: 'signature',
                label: 'Firma del cliente',
                required: false,
                depends_on: '',
                signer_name: this.clientSignerName,
                value: this.clientSignatureData
            });
            return payload;
        },
        visibleFields() {
            const fieldMap = {};
            this.dynamicFields.forEach((field) => {
                fieldMap[field.key] = field;
            });
            return this.dynamicFields.filter((field) => !field.depends_on || !!fieldMap[field.depends_on]?.value);
        },
        fieldVisible(field) {
            if (!field || !field.depends_on) return true;
            const parent = this.dynamicFields.find((item) => item.key === field.depends_on);
            return !!parent?.value;
        },
        changeTemplate(rawValue) {
            const nextId = parseInt(String(rawValue || '0'), 10) || 0;
            if (nextId <= 0) return;
            this.templateId = nextId;
            this.syncTemplateState();
            this.$nextTick(() => this.setupSignaturePads());
            const query = new URLSearchParams(window.location.search || '');
            query.set('view', 'work_reports_create');
            query.set('template_id', String(nextId));
            if (this.planPointId > 0) query.set('plan_point_id', String(this.planPointId));
            if (this.clientId) query.set('client_id', String(this.clientId));
            if (window.history && typeof window.history.replaceState === 'function') {
                window.history.replaceState({}, '', 'admin.php?' + query.toString());
            }
        },
        applyPlanPointSelection(rawValue) {
            const pointId = parseInt(String(rawValue || '0'), 10) || 0;
            this.planPointId = pointId > 0 ? pointId : 0;
            const selected = this.availablePlanPoints.find((item) => Number(item.id) === this.planPointId) || null;
            this.selectedPlanPointSummary = selected;
            if (selected && Number(selected.client_id || 0) > 0) {
                this.clientId = String(selected.client_id);
            }
        },

        setNow(type) {
            const now = new Date();
            now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
            const iso = now.toISOString().slice(0, 16);
            if (type === 'arrival') this.arrivalTime = iso;
            else this.departureTime = iso;
        },

        uploadFile(event, fieldIdx) {
            const file = event.target.files[0];
            if (!file) return;

            this.dynamicFields[fieldIdx].uploading = true;
            const fd = new FormData();
            fd.append('photo', file);

            fetch('router.php?view=work_reports_create&action=upload_report_photo', {
                method: 'POST', body: fd
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    this.dynamicFields[fieldIdx].files.push({ url: data.url, name: file.name, path: data.path });
                } else {
                    toast('error', 'Error: ' + data.message);
                }
            })
            .finally(() => {
                this.dynamicFields[fieldIdx].uploading = false;
                event.target.value = '';
            });
        },

        removeFile(fieldIdx, fileIdx) {
            this.dynamicFields[fieldIdx].files.splice(fileIdx, 1);
        },

        saveReport() {
            if (!this.clientId) {
                toast('error', 'Selecciona un cliente.');
                return;
            }
            this.captureSignature('technician');
            this.captureSignature('client');
            for (const field of this.visibleFields()) {
                if (!field.required) continue;
                if (field.type === 'check' && !field.value) {
                    toast('error', `Marca el check obligatorio: ${field.label}`);
                    return;
                }
                if (field.type === 'text' && !String(field.value || '').trim()) {
                    toast('error', `Completa el campo obligatorio: ${field.label}`);
                    return;
                }
                if ((field.type === 'photo' || field.type === 'doc') && (!Array.isArray(field.files) || field.files.length === 0)) {
                    toast('error', `Adjunta al menos un archivo en: ${field.label}`);
                    return;
                }
            }
            this.saving = true;

            const fd = new FormData();
            fd.append('template_id', this.templateId);
            fd.append('client_id', this.clientId);
            fd.append('plan_point_id', String(this.planPointId || 0));
            fd.append('arrival_time', this.arrivalTime);
            fd.append('departure_time', this.departureTime);
            fd.append('break_minutes', this.breakMinutes);
            fd.append('data_json', JSON.stringify(this.buildPayloadFields()));

            fetch('router.php?view=work_reports_create&action=save_work_report', {
                method: 'POST', body: fd
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    toast('success', 'Parte guardado con exito');
                    htmx.ajax('GET', 'router.php?view=work_reports_list', {target: '#main-content', pushUrl: 'admin.php?view=work_reports_list'});
                } else {
                    toast('error', 'Error: ' + data.message);
                }
            })
            .finally(() => this.saving = false);
        }
    });

    window.workReportFiller = workReportFillerFactory;

    const registerWorkReportFiller = () => {
        if (!window.Alpine) return;
        window.Alpine.data('workReportFiller', workReportFillerFactory);
    };

    if (window.Alpine) {
        registerWorkReportFiller();
    } else {
        document.addEventListener('alpine:init', registerWorkReportFiller, { once: true });
    }
})();
</script>

<div class="max-w-6xl mx-auto p-4 md:p-8 space-y-8 animate-fade-in" x-data="workReportFiller()" x-init="init()">
    <?php $workReportsHeroExtraHtml = ''; $workReportsHeroActive = 'create'; $workReportsHeroTitle = 'Completar parte'; $workReportsHeroDescription = 'Registra el trabajo, tiempos y evidencias del destino asignado.'; include __DIR__ . '/partials/module_hero.php'; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <div class="lg:col-span-2 space-y-6">
            <!-- Cliente y Tiempos -->
            <section class="bg-surface border border-secondary/20 rounded-xl p-6 space-y-6 shadow-xs">
                <div>
                    <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Plantilla activa</label>
                    <select x-model="templateId" @change="changeTemplate($event.target.value)" class="w-full bg-neutral border border-secondary/20 rounded px-4 py-3 text-primary font-bold focus:border-tertiary outline-hidden">
                        <template x-for="templateOption in availableTemplates" :key="templateOption.id">
                            <option :value="templateOption.id" x-text="templateOption.name"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Cliente / Proyecto *</label>
                    <select x-model="clientId" class="w-full bg-neutral border border-secondary/20 rounded px-4 py-3 text-primary font-bold focus:border-tertiary outline-hidden">
                        <option value="">Selecciona un cliente...</option>
                        <?php foreach($clients as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                    <div>
                        <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Hora de Llegada</label>
                        <div class="flex gap-2">
                            <input type="text" x-model="arrivalTime" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Llegada" class="flex-1 bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:border-tertiary outline-hidden">
                            <button @click="setNow('arrival')" class="inline-flex items-center justify-center w-8 h-8 rounded-md border border-secondary/20 bg-neutral text-primary hover:text-tertiary hover:border-tertiary/40 transition-all" title="Usar hora actual"><i data-core-icon="clock" class="w-4 h-4"></i></button>
                        </div>
                    </div>
                    <div>
                        <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Hora de Salida</label>
                        <div class="flex gap-2">
                            <input type="text" x-model="departureTime" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Salida" class="flex-1 bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary focus:border-tertiary outline-hidden">
                            <button @click="setNow('departure')" class="inline-flex items-center justify-center w-8 h-8 rounded-md border border-secondary/20 bg-neutral text-primary hover:text-tertiary hover:border-tertiary/40 transition-all" title="Usar hora actual"><i data-core-icon="clock" class="w-4 h-4"></i></button>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Tiempo de Descanso (minutos)</label>
                    <input type="number" x-model="breakMinutes" class="w-full bg-neutral border border-secondary/20 rounded px-4 py-2 text-primary font-mono focus:border-tertiary outline-hidden" placeholder="0">
                </div>
            </section>

            <section class="bg-surface border border-secondary/20 rounded-xl p-6 space-y-4 shadow-xs">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="label-mono text-xs font-bold text-primary uppercase tracking-widest">Tarea planificada</h3>
                    <button
                        type="button"
                        class="wr-btn wr-btn-ghost wr-btn-sm"
                        @click="htmx.ajax('GET', 'router.php?view=work_reports_planner', {target: '#main-content', pushUrl: 'admin.php?view=work_reports_planner'})"
                    >
                        Abrir planificador
                    </button>
                </div>
                <select
                    x-model="planPointId"
                    @change="applyPlanPointSelection(planPointId)"
                    class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary"
                >
                    <option value="">Sin tarea planificada</option>
                    <?php foreach ($availablePlanPoints as $point): ?>
                        <option value="<?= (int) $point['id'] ?>">
                            #<?= (int) $point['id'] ?> · <?= htmlspecialchars((string) $point['title']) ?> · <?= htmlspecialchars((string) $point['priority']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div x-show="selectedPlanPointSummary" class="rounded-lg border border-secondary/15 p-3 bg-neutral/15">
                    <div class="text-sm font-bold text-primary" x-text="selectedPlanPointSummary ? selectedPlanPointSummary.title : ''"></div>
                    <div class="text-xs text-secondary mt-1" x-text="selectedPlanPointSummary ? (selectedPlanPointSummary.address || '') : ''"></div>
                    <div class="text-[11px] text-secondary mt-1">
                        <span x-text="selectedPlanPointSummary ? ('Prioridad: ' + selectedPlanPointSummary.priority) : ''"></span>
                        <span class="mx-1">·</span>
                        <span x-text="selectedPlanPointSummary && selectedPlanPointSummary.client_name ? selectedPlanPointSummary.client_name : 'Sin cliente vinculado'"></span>
                    </div>
                </div>
            </section>

            <!-- Formulario Dinámico -->
            <section class="bg-surface border border-secondary/20 rounded-xl p-6 space-y-6 shadow-xs">
                <h3 class="label-mono text-xs font-bold text-primary uppercase tracking-widest border-b border-secondary/10 pb-3">Detalles del Trabajo</h3>
                
                <template x-for="(field, index) in dynamicFields" :key="field.key || index">
                    <div class="space-y-2" x-show="fieldVisible(field)">
                        <label x-show="field.type !== 'check'" class="block text-xs font-bold text-primary uppercase" x-text="field.label + (field.required ? ' *' : '')"></label>
                        <p x-show="field.help" class="text-xs text-secondary" x-text="field.help"></p>
                        
                        <template x-if="field.type === 'text'">
                            <textarea x-model="field.value" class="w-full bg-neutral border border-secondary/20 rounded p-3 text-sm text-primary focus:border-tertiary outline-hidden h-24" :placeholder="field.placeholder || 'Escribe aqui...'"></textarea>
                        </template>

                        <template x-if="field.type === 'check'">
                            <label class="flex items-center gap-3 cursor-pointer p-3 bg-neutral/30 rounded border border-secondary/10 hover:bg-neutral/50 transition-colors">
                                <input type="checkbox" x-model="field.value" class="w-5 h-5 rounded border-secondary/30 text-tertiary focus:ring-tertiary">
                                <span class="text-sm text-secondary font-bold uppercase tracking-wider" x-text="field.label"></span>
                            </label>
                        </template>

                        <template x-if="field.type === 'photo' || field.type === 'doc'">
                            <div class="space-y-3">
                                <div class="flex items-center gap-4">
                                    <button @click="$refs['file_'+index].click()" class="wr-btn wr-btn-neutral wr-btn-md text-xs">
                                        <span x-show="field.type === 'photo'"><i data-core-icon="camera" class="w-4 h-4"></i></span><span x-show="field.type !== 'photo'"><i data-core-icon="file-up" class="w-4 h-4"></i></span>
                                        <span x-text="field.type === 'photo' ? 'Capturar Imagen' : 'Subir Documento'"></span>
                                    </button>
                                    <input type="file" :x-ref="'file_'+index" class="hidden" @change="uploadFile($event, index)" :accept="field.type === 'photo' ? 'image/*' : '.pdf,.doc,.docx'">
                                    <div x-show="field.uploading" class="text-[10px] text-tertiary animate-pulse font-bold uppercase">Subiendo...</div>
                                </div>
                                
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2" x-show="field.files && field.files.length > 0">
                                    <template x-for="(file, fIdx) in field.files" :key="fIdx">
                                        <div class="relative group aspect-square bg-neutral rounded border border-secondary/10 overflow-hidden">
                                            <template x-if="field.type === 'photo'">
                                                <img :src="file.url" class="w-full h-full object-cover">
                                            </template>
                                            <template x-if="field.type === 'doc'">
                                                <div class="w-full h-full flex flex-col items-center justify-center p-2 text-center">
                                                    <i data-core-icon="file-text" class="w-5 h-5 text-red-500 mb-1"></i>
                                                    <span class="text-[8px] truncate w-full" x-text="file.name"></span>
                                                </div>
                                            </template>
                                            <button @click="removeFile(index, fIdx)" class="absolute top-1 right-1 inline-flex items-center justify-center w-5 h-5 rounded-full bg-neutral/90 border border-secondary/20 text-primary opacity-0 group-hover:opacity-100 transition-opacity hover:text-tertiary hover:border-tertiary/40" title="Quitar archivo">
                                                <i data-core-icon="x" class="w-2.5 h-2.5"></i>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </section>

            <section class="bg-surface border border-secondary/20 rounded-xl p-6 space-y-6 shadow-xs">
                <h3 class="label-mono text-xs font-bold text-primary uppercase tracking-widest border-b border-secondary/10 pb-3">Firmas</h3>
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                    <div class="space-y-3">
                        <label class="block text-xs font-bold text-primary uppercase">Tecnico actuante</label>
                        <input type="text" x-model="technicianSignerName" class="w-full bg-neutral border border-secondary/20 rounded px-4 py-3 text-primary font-bold focus:border-tertiary outline-hidden" placeholder="Nombre del tecnico">
                        <div class="rounded-xl border border-secondary/15 bg-white overflow-hidden">
                            <canvas x-ref="techSignatureCanvas" @pointerup="captureSignature('technician')" @pointerleave="captureSignature('technician')" class="block w-full h-40 touch-none"></canvas>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" @click="clearSignature('technician')" class="wr-btn wr-btn-ghost wr-btn-sm">Limpiar firma</button>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <label class="block text-xs font-bold text-primary uppercase">Cliente conforme</label>
                        <input type="text" x-model="clientSignerName" class="w-full bg-neutral border border-secondary/20 rounded px-4 py-3 text-primary font-bold focus:border-tertiary outline-hidden" placeholder="Nombre del firmante cliente">
                        <div class="rounded-xl border border-secondary/15 bg-white overflow-hidden">
                            <canvas x-ref="clientSignatureCanvas" @pointerup="captureSignature('client')" @pointerleave="captureSignature('client')" class="block w-full h-40 touch-none"></canvas>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" @click="clearSignature('client')" class="wr-btn wr-btn-ghost wr-btn-sm">Limpiar firma</button>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <section class="bg-surface border border-secondary/20 rounded-xl p-6 shadow-xs sticky top-6">
                <h3 class="label-mono text-[10px] text-secondary uppercase mb-4 font-bold tracking-widest border-b border-secondary/10 pb-2">Resumen</h3>
                <button @click="saveReport" :disabled="saving" class="wr-btn wr-btn-primary wr-btn-lg rounded-xl">
                    <i data-core-icon="send" class="w-4 h-4" x-show="!saving"></i>
                    <i data-core-icon="loader-circle" class="w-4 h-4 animate-spin" x-show="saving"></i>
                    <span class="label-mono uppercase text-sm tracking-widest" x-text="saving ? 'Guardando...' : 'Finalizar Parte'"></span>
                </button>
            </section>
        </div>
    </div>
</div>
