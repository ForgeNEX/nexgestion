<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/work_reports/views/admin_templates.php
/** @var PDO $pdo */
require_once __DIR__ . '/../lib/template_fields.php';

$stmt = $pdo->query("SELECT * FROM work_report_templates ORDER BY created_at DESC");
$templates = $stmt->fetchAll(PDO::FETCH_ASSOC);
$templateFieldCounts = [];
foreach ($templates as $templateRow) {
    $decoded = work_reports_normalize_template_fields(json_decode((string) ($templateRow['structure_json'] ?? '[]'), true));
    $templateFieldCounts[(int) ($templateRow['id'] ?? 0)] = is_array($decoded) ? count($decoded) : 0;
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
    .wr-btn-sm { padding: .4rem .7rem; font-size: .68rem; }
    .wr-btn-md { padding: .55rem .95rem; font-size: .78rem; }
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

<script data-fragment-script="work-reports-admin-templates">
(() => {
    const workReportTemplateManagerFactory = () => ({
        isEditing: false,
        saving: false,
        currentId: null,
        name: '',
        fields: [],
        
        init() {
            // Inicialización si fuera necesaria
        },

        makeKey(value, fallback = 'campo') {
            const raw = String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            const normalized = raw.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
            return normalized || fallback;
        },

        normalizeField(field, index = 0) {
            const type = ['text', 'photo', 'doc', 'check'].includes(field?.type) ? field.type : 'text';
            const label = String(field?.label || '').trim() || `Campo ${index + 1}`;
            const key = this.makeKey(field?.key || label, `campo_${index + 1}`);
            const dependsOn = this.makeKey(field?.depends_on || '', '');
            return {
                key,
                type,
                label,
                required: !!field?.required,
                placeholder: String(field?.placeholder || ''),
                help: String(field?.help || ''),
                depends_on: dependsOn
            };
        },

        normalizeFields(fields) {
            const used = new Set();
            return (Array.isArray(fields) ? fields : []).map((field, index) => {
                const normalized = this.normalizeField(field, index);
                let candidate = normalized.key;
                let suffix = 2;
                while (used.has(candidate)) {
                    candidate = `${normalized.key}_${suffix}`;
                    suffix += 1;
                }
                normalized.key = candidate;
                used.add(candidate);
                return normalized;
            }).map((field) => ({
                ...field,
                depends_on: field.depends_on && used.has(field.depends_on) ? field.depends_on : ''
            }));
        },

        emptyField(type = 'text') {
            return this.normalizeField({ type, label: '', required: false, placeholder: '', help: '', depends_on: '' }, this.fields.length);
        },

        templateChecks(currentIndex = null) {
            return this.fields
                .filter((field, index) => field.type === 'check' && index !== currentIndex)
                .map((field) => ({ key: field.key, label: field.label || field.key }));
        },

        createNew() {
            this.currentId = null;
            this.name = 'Nueva plantilla SAT';
            this.fields = this.normalizeFields([
                { type: 'text', label: 'Motivo de la intervencion', required: true, placeholder: 'Averia, mantenimiento, instalacion, revision...', help: 'Resume por que se acude al cliente.' },
                { type: 'text', label: 'Diagnostico tecnico', required: true, placeholder: 'Causa detectada, sintomas y contexto.', help: 'Describe el problema encontrado y su origen.' },
                { type: 'check', label: 'Se han consumido repuestos o consumibles', required: false, help: 'Marca si se usaron piezas o material del tecnico.' },
                { type: 'text', label: 'Detalle de repuestos y consumibles', required: false, placeholder: 'Codigo, descripcion, cantidad, coste...', depends_on: 'se_han_consumido_repuestos_o_consumibles' },
                { type: 'text', label: 'Observaciones finales', required: false, placeholder: 'Recomendaciones, seguimiento o comentarios del cliente.' }
            ]);
            this.isEditing = true;
        },

        editTemplate(t) {
            this.currentId = t.id;
            this.name = t.name;
            try {
                const parsed = JSON.parse(t.structure_json);
                this.fields = this.normalizeFields(parsed);
            } catch(e) { this.fields = []; }
            this.isEditing = true;
        },

        addField(type) {
            this.fields.push(this.emptyField(type));
        },

        removeField(index) {
            this.fields.splice(index, 1);
            this.fields = this.normalizeFields(this.fields);
        },

        syncField(index) {
            const current = this.fields[index];
            if (!current) return;
            const originalKey = current.key;
            current.key = this.makeKey(current.key || current.label, `campo_${index + 1}`);
            if (!current.key) {
                current.key = `campo_${index + 1}`;
            }
            this.fields.forEach((field, fieldIndex) => {
                if (fieldIndex !== index && field.depends_on === originalKey) {
                    field.depends_on = current.key;
                }
            });
            this.fields = this.normalizeFields(this.fields);
        },

        saveTemplate() {
            if (!this.name || this.fields.length === 0) return alert('Nombre y al menos un campo requeridos.');
            this.saving = true;
            const fd = new FormData();
            if (this.currentId) fd.append('id', this.currentId);
            fd.append('name', this.name);
            fd.append('structure', JSON.stringify(this.normalizeFields(this.fields)));

            fetch('router.php?view=work_reports_admin&action=save_work_report_template', {
                method: 'POST', body: fd
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    htmx.ajax('GET', 'router.php?view=work_reports_admin', {target: '#main-content'});
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(e => alert('Error de conexión'))
            .finally(() => this.saving = false);
        }
    });

    window.workReportTemplateManager = workReportTemplateManagerFactory;
    window.crmAlpineFactory('workReportTemplateManager', workReportTemplateManagerFactory);
})();
</script>

<div class="max-w-6xl mx-auto p-4 md:p-8 space-y-8 animate-fade-in" x-data="workReportTemplateManager()">
    <?php $workReportsHeroExtraHtml = ''; ?>
    <?php $workReportsHeroActive = 'templates'; $workReportsHeroTitle = 'Diseñador de partes'; $workReportsHeroDescription = 'Configura los formularios dinámicos para tus operarios.'; include __DIR__ . '/partials/module_hero.php'; ?>

    <div class="flex flex-wrap items-center justify-end gap-2 rounded-xl border border-secondary/20 bg-surface p-3">
        <button @click="createNew()" class="wr-btn wr-btn-primary wr-btn-md label-mono"><i data-core-icon="plus" class="w-4 h-4"></i> Nueva plantilla</button>
    </div>

    <!-- Lista de Plantillas -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6" x-show="!isEditing">
        <?php if (empty($templates)): ?>
            <div class="col-span-full p-12 text-center bg-surface border border-dashed border-secondary/30 rounded-xl opacity-60">
                <i data-core-icon="file-pen-line" class="w-9 h-9 mb-4 text-secondary"></i>
                <p class="font-mono text-sm uppercase tracking-widest text-secondary">No hay plantillas creadas todavía.</p>
            </div>
        <?php else: ?>
            <?php foreach ($templates as $t): ?>
                <div class="bg-surface border border-secondary/20 rounded-xl p-6 shadow-xs hover:shadow-md transition-shadow group relative">
                    <div class="flex justify-between items-start mb-4">
                        <span class="label-mono text-[10px] text-secondary"><?php echo date('d M Y', strtotime($t['created_at'])); ?></span>
                        <div class="flex gap-2">
                            <button @click="editTemplate(<?= htmlspecialchars(json_encode($t), ENT_QUOTES) ?>)" class="inline-flex items-center justify-center w-8 h-8 rounded-md border border-secondary/20 bg-neutral text-primary hover:text-tertiary hover:border-tertiary/40 transition-all" title="Editar plantilla"><i data-core-icon="square-pen" class="w-4 h-4"></i></button>
                        </div>
                    </div>
                    <h3 class="font-display font-bold text-xl text-primary uppercase mb-2"><?php echo htmlspecialchars($t['name']); ?></h3>
                    <div class="text-[10px] label-mono text-secondary/60">
                        Campos definidos: <?= (int) ($templateFieldCounts[(int) ($t['id'] ?? 0)] ?? 0) ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Editor de Plantilla -->
    <div x-show="isEditing" x-cloak class="bg-surface border border-secondary/20 rounded-xl shadow-xl overflow-hidden animate-slide-up">
        <div class="p-6 bg-neutral border-b border-secondary/10 flex justify-between items-center">
            <h2 class="font-display font-bold text-lg text-primary uppercase" x-text="currentId ? 'Editando Plantilla' : 'Nueva Plantilla'"></h2>
            <button @click="isEditing = false" class="inline-flex items-center justify-center w-8 h-8 rounded-md border border-secondary/20 text-secondary hover:text-primary hover:bg-neutral/40 transition-colors" title="Cerrar"><i data-core-icon="x" class="w-4 h-4"></i></button>
        </div>

        <div class="p-8 space-y-6">
            <div>
                <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Nombre del Parte</label>
                <input type="text" x-model="name" class="w-full bg-neutral border border-secondary/20 rounded px-4 py-3 text-primary font-display font-bold focus:border-tertiary outline-hidden transition-colors">
            </div>

            <div class="space-y-4">
                <div class="flex justify-between items-center">
                    <h3 class="label-mono text-xs font-bold text-primary uppercase tracking-widest">Estructura del Formulario</h3>
                    <div class="flex gap-2">
                         <button @click="addField('text')" class="wr-btn wr-btn-neutral wr-btn-sm">+ TEXTO</button>
                         <button @click="addField('photo')" class="wr-btn wr-btn-neutral wr-btn-sm">+ FOTO</button>
                         <button @click="addField('doc')" class="wr-btn wr-btn-neutral wr-btn-sm">+ DOC</button>
                         <button @click="addField('check')" class="wr-btn wr-btn-neutral wr-btn-sm">+ CHECK</button>
                    </div>
                </div>

                <div class="space-y-3 min-h-[100px] bg-neutral/30 rounded-lg p-4 border border-secondary/10">
                    <template x-for="(field, index) in fields" :key="index">
                        <div class="space-y-4 bg-surface border border-secondary/10 p-4 rounded shadow-xs">
                            <div class="flex gap-3 items-center">
                                <div class="bg-neutral w-8 h-8 rounded flex items-center justify-center text-secondary">
                                    <span x-show="field.type === 'text'"><i data-core-icon="align-left" class="w-4 h-4"></i></span>
                                    <span x-show="field.type === 'photo'"><i data-core-icon="camera" class="w-4 h-4"></i></span>
                                    <span x-show="field.type === 'doc'"><i data-core-icon="file-text" class="w-4 h-4"></i></span>
                                    <span x-show="field.type === 'check'"><i data-core-icon="square-check" class="w-4 h-4"></i></span>
                                </div>
                                <input type="text" x-model="field.label" @input="syncField(index)" placeholder="Etiqueta..." class="flex-1 bg-transparent border-b border-secondary/10 py-1 text-sm text-primary font-bold focus:border-tertiary outline-hidden">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" x-model="field.required" class="rounded border-secondary/30 text-tertiary">
                                    <span class="text-[9px] font-bold text-secondary uppercase">Oblig.</span>
                                </label>
                                <button @click="removeField(index)" class="inline-flex items-center justify-center w-8 h-8 rounded-md border border-secondary/20 bg-neutral text-primary hover:text-tertiary hover:border-tertiary/40 transition-all" title="Eliminar campo"><i data-core-icon="trash-2" class="w-3 h-3"></i></button>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Clave interna</label>
                                    <input type="text" x-model="field.key" @input="syncField(index)" placeholder="equipo_numero_serie" class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary outline-hidden focus:border-tertiary">
                                </div>
                                <div>
                                    <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Visible si</label>
                                    <select x-model="field.depends_on" class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary outline-hidden focus:border-tertiary">
                                        <option value="">Siempre visible</option>
                                        <template x-for="option in templateChecks(index)" :key="option.key">
                                            <option :value="option.key" x-text="option.label"></option>
                                        </template>
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Placeholder</label>
                                    <input type="text" x-model="field.placeholder" placeholder="Texto de ayuda dentro del campo" class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary outline-hidden focus:border-tertiary">
                                </div>
                                <div>
                                    <label class="block label-mono text-[10px] text-secondary uppercase mb-2 font-bold">Ayuda breve</label>
                                    <input type="text" x-model="field.help" placeholder="Contexto para el tecnico" class="w-full bg-neutral border border-secondary/20 rounded px-3 py-2 text-sm text-primary outline-hidden focus:border-tertiary">
                                </div>
                            </div>
                            <div class="text-[10px] text-secondary" x-show="field.depends_on">
                                Este campo solo se mostrara si el check vinculado esta marcado.
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="pt-6 border-t border-secondary/10 flex justify-end gap-3">
                <button @click="isEditing = false" class="wr-btn wr-btn-ghost wr-btn-md text-xs uppercase">Cancelar</button>
                <button @click="saveTemplate" :disabled="saving" class="wr-btn wr-btn-primary wr-btn-md">
                    <i data-core-icon="loader-circle" class="w-4 h-4 animate-spin" x-show="saving"></i>
                    <span class="label-mono uppercase text-xs" x-text="saving ? 'Guardando...' : 'Guardar Plantilla'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
