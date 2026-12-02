<?php
/**
 * Partial · formulario crear/editar prospecto.
 * Heredado en views/prospects.php cuando mode=new o mode=new&id=X
 *
 * @var PDO $pdo
 * @var array $sectors
 * @var array $tags
 */
$editId = (int)($_GET['id'] ?? 0);
$current = [
    'id' => 0, 'type' => 'COMPANY', 'name' => '', 'company_name' => '',
    'mobile_phone' => '', 'landline_phone' => '', 'email' => '', 'address' => '',
    'province' => '', 'website' => '', 'sector_id' => 0, 'subsector_id' => 0,
    'source' => 'manual', 'lead_score' => 'cold', 'next_action_date' => '',
    'notes' => '', 'default_message' => '', 'tags' => [],
];
if ($editId > 0) {
    try {
        $st = $pdo->prepare('SELECT * FROM mod_gpc_prospects WHERE id = ? LIMIT 1');
        $st->execute([$editId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if ($r) {
            $current = array_merge($current, $r);
            $tagRows = gpc_tags_for_prospect($pdo, $editId);
            $current['tags'] = array_map(fn($t) => (int)$t['id'], $tagRows);
        }
    } catch (Throwable $e) {}
}
$subsectors = $current['sector_id'] ? gpc_subsectors_for($pdo, (int)$current['sector_id']) : [];
$action = $editId > 0 ? 'prospect_update' : 'prospect_create';
?>
<section class="bg-surface rounded-lg border border-secondary/15 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <h3 class="font-display font-bold text-primary text-base"><?php echo $editId > 0 ? 'Editar prospecto' : 'Nuevo prospecto'; ?></h3>
            <p class="text-[12px] text-secondary mt-0.5">Pulsa Enter para avanzar al siguiente campo. Ctrl+Enter envía el formulario.</p>
        </div>
        <div class="flex items-center gap-3">
            <button type="button" id="gpc-ai-btn"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                Rellenar con IA
            </button>
            <a href="<?php echo s(gpc_url('gpc_prospects')); ?>"
               hx-get="<?php echo s(gpc_url('gpc_prospects')); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm'), ENT_QUOTES) ?>">← Volver al listado</a>
        </div>
    </div>

    <form id="gpc-prospect-form" class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-3"
          hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => $action])); ?>"
          hx-target="#main-content" hx-swap="innerHTML">
        <?php if ($editId > 0): ?>
            <input type="hidden" name="id" value="<?php echo (int)$editId; ?>">
        <?php endif; ?>

        <div class="md:col-span-3">
            <label for="gpc-prospect-type" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo</label>
            <select id="gpc-prospect-type" name="type" data-core-select data-core-select-placeholder="Seleccionar tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-0.5">
                <?php foreach (gpc_type_catalog() as $code => $label): ?>
                    <option value="<?php echo s($code); ?>" <?php echo (string)$current['type'] === $code ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="md:col-span-5">
            <label for="gpc-prospect-name" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre / Persona de contacto *</label>
            <input id="gpc-prospect-name" type="text" name="name" required value="<?php echo s((string)$current['name']); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>
        <div class="md:col-span-4">
            <label for="gpc-prospect-company-name" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Razón social / empresa</label>
            <input id="gpc-prospect-company-name" type="text" name="company_name" value="<?php echo s((string)$current['company_name']); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>

        <div class="md:col-span-4">
            <label for="gpc-prospect-mobile-phone" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Móvil</label>
            <input id="gpc-prospect-mobile-phone" type="tel" name="mobile_phone" value="<?php echo s((string)$current['mobile_phone']); ?>"
                   placeholder="<?php echo s((string)gpc_get_setting($pdo,'default_phone_prefix','+34')); ?> 6XX XXX XXX"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>
        <div class="md:col-span-4">
            <label for="gpc-prospect-landline-phone" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Fijo</label>
            <input id="gpc-prospect-landline-phone" type="tel" name="landline_phone" value="<?php echo s((string)$current['landline_phone']); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>
        <div class="md:col-span-4">
            <label for="gpc-prospect-email" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Email</label>
            <input id="gpc-prospect-email" type="email" name="email" value="<?php echo s((string)$current['email']); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>

        <div class="md:col-span-6">
            <label for="gpc-prospect-address" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Dirección</label>
            <input id="gpc-prospect-address" type="text" name="address" value="<?php echo s((string)$current['address']); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>
        <div class="md:col-span-3">
            <label for="gpc-prospect-province" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Provincia (si no hay dirección)</label>
            <input id="gpc-prospect-province" type="text" name="province" value="<?php echo s((string)$current['province']); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>
        <div class="md:col-span-3">
            <label for="gpc-prospect-website" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Sitio web</label>
            <input id="gpc-prospect-website" type="url" name="website" value="<?php echo s((string)$current['website']); ?>"
                   placeholder="https://"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>

        <div class="md:col-span-4">
            <label for="gpc-sector-picker" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Sector</label>
            <select name="sector_id" id="gpc-sector-picker" data-core-select data-core-select-placeholder="Seleccionar sector" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-0.5">
                <option value="0">— Sin sector —</option>
                <?php foreach ($sectors as $sec): ?>
                    <option value="<?php echo (int)$sec['id']; ?>" data-color="<?php echo s((string)$sec['color']); ?>"
                            <?php echo (int)$current['sector_id'] === (int)$sec['id'] ? 'selected' : ''; ?>>
                        <?php echo s((string)$sec['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="md:col-span-4">
            <label for="gpc-subsector-picker" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Subsector</label>
            <select name="subsector_id" id="gpc-subsector-picker" data-core-select data-core-select-placeholder="Seleccionar subsector" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-0.5">
                <option value="0">— Sin subsector —</option>
                <?php foreach ($subsectors as $ss): ?>
                    <option value="<?php echo (int)$ss['id']; ?>" <?php echo (int)$current['subsector_id'] === (int)$ss['id'] ? 'selected' : ''; ?>>
                        <?php echo s((string)$ss['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="md:col-span-2">
            <label for="gpc-prospect-lead-score" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Lead score</label>
            <select id="gpc-prospect-lead-score" name="lead_score" data-core-select data-core-select-placeholder="Seleccionar lead score" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-0.5">
                <option value="cold" <?php echo $current['lead_score']==='cold'?'selected':''; ?>>Frío</option>
                <option value="warm" <?php echo $current['lead_score']==='warm'?'selected':''; ?>>Templado</option>
                <option value="hot"  <?php echo $current['lead_score']==='hot' ?'selected':''; ?>>Caliente</option>
            </select>
        </div>
        <div class="md:col-span-2">
            <label for="gpc-prospect-next-action-date" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Próxima acción</label>
            <input id="gpc-prospect-next-action-date" type="text" name="next_action_date" value="<?php echo s((string)$current['next_action_date']); ?>" data-core-datepicker data-core-datepicker-placeholder="Próxima acción" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
        </div>

        <!-- ── Fila A: Idioma + Etiquetas ──────────────────────────── -->
        <div class="col-span-full grid grid-cols-1 md:grid-cols-2 gap-3 min-w-0">
            <div class="min-w-0">
                <label for="gpc-prospect-lang" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Idioma de contacto</label>
                <select id="gpc-prospect-lang" name="lang" data-core-select data-core-select-placeholder="Seleccionar idioma" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-0.5">
                    <option value="">— Sin definir —</option>
                    <?php foreach (gpc_languages_catalog() as $code => $label):
                        $sel = ((string)($current['lang'] ?? '') === $code) ? 'selected' : ''; ?>
                        <option value="<?php echo s($code); ?>" <?php echo $sel; ?>><?php echo s($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php
            $tagsJson    = s(json_encode(array_map(fn($t) => ["id"=>(int)$t["id"],"name"=>(string)$t["name"],"color"=>(string)$t["color"]], $tags), JSON_UNESCAPED_UNICODE));
            $selectedIds = array_values(array_map('intval', $current["tags"]));
            $selectedJson = s(json_encode($selectedIds));
            $selectedTags = array_values(array_filter($tags, static fn(array $tag): bool => in_array((int)$tag['id'], $selectedIds, true)));
            ?>
            <div class="min-w-0">
            <span id="gpc-prospect-tags-label" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Etiquetas</span>
            <div class="mt-1 flex flex-wrap items-center gap-1.5 p-2 rounded-md border border-secondary/20 bg-neutral/40 min-h-[44px]">
                <div data-gpc-tag-summary class="contents">
                    <?php if ($selectedTags === []): ?>
                        <span class="text-[12px] text-secondary italic">Sin etiquetas asignadas</span>
                    <?php else: foreach ($selectedTags as $selectedTag): ?>
                        <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md border border-tertiary/40 bg-tertiary/10 text-[12px] text-primary" data-gpc-tag-chip="<?php echo (int)$selectedTag['id']; ?>">
                            <span class="w-2 h-2 rounded-full shrink-0" style="background-color: <?php echo s((string)$selectedTag['color']); ?>"></span>
                            <span class="truncate max-w-[180px]" title="<?php echo s((string)$selectedTag['name']); ?>"><?php echo s((string)$selectedTag['name']); ?></span>
                            <button type="button" data-gpc-remove-tag="<?php echo (int)$selectedTag['id']; ?>"
                                    class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>"
                                    aria-label="Quitar etiqueta <?php echo s((string)$selectedTag['name']); ?>" title="Quitar">×</button>
                        </span>
                    <?php endforeach; endif; ?>
                </div>
                <?php foreach ($selectedIds as $selectedId): ?>
                    <input type="hidden" name="tag_ids[]" value="<?php echo $selectedId; ?>" data-gpc-tag-selection>
                <?php endforeach; ?>
                <button type="button" onclick="window.CorePines?.openModal('gpc-tags-modal', { initialFocus: '#gpc-tags-search' })"
                        aria-labelledby="gpc-prospect-tags-label"
                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> ml-auto">
                    <i data-lucide="tags" class="w-3.5 h-3.5"></i> Seleccionar etiquetas
                </button>
            </div>

            <!-- Modal de etiquetas: estado propio porque CorePines lo porta a body. -->
            <div id="gpc-tags-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide"
                 x-data="{
                 tags: <?php echo $tagsJson; ?>,
                 selected: <?php echo $selectedJson; ?>,
                 search: '',
                 creating: false, newName: '', newColor: '#3B82F6', saving: false, error: '',
                 get filteredTags() {
                     const q = (this.search || '').toLowerCase().trim();
                     if (!q) return this.tags;
                     return this.tags.filter(t => (t.name || '').toLowerCase().includes(q));
                 },
                 get selectedTags() {
                     return this.tags.filter(t => this.selected.includes(+t.id));
                 },
                 syncSelection() {
                     const form = document.getElementById('gpc-prospect-form');
                     if (!form) return;
                     form.querySelectorAll('[data-gpc-tag-selection]').forEach(node => node.remove());
                     this.selected.forEach(id => {
                         const input = document.createElement('input');
                         input.type = 'hidden'; input.name = 'tag_ids[]'; input.value = String(id);
                         input.setAttribute('data-gpc-tag-selection', '');
                         form.appendChild(input);
                     });
                     const summary = form.querySelector('[data-gpc-tag-summary]');
                     if (!summary) return;
                     summary.replaceChildren();
                     const selectedTags = this.selectedTags;
                     if (!selectedTags.length) {
                         const empty = document.createElement('span');
                         empty.className = 'text-[12px] text-secondary italic';
                         empty.textContent = 'Sin etiquetas asignadas';
                         summary.appendChild(empty);
                         return;
                     }
                     selectedTags.forEach(tag => {
                         const chip = document.createElement('span');
                         chip.className = 'inline-flex items-center gap-1.5 px-2 py-1 rounded-md border border-tertiary/40 bg-tertiary/10 text-[12px] text-primary';
                         chip.setAttribute('data-gpc-tag-chip', String(tag.id));
                         const color = document.createElement('span');
                         color.className = 'w-2 h-2 rounded-full shrink-0';
                         color.style.backgroundColor = tag.color;
                         const name = document.createElement('span');
                         name.className = 'truncate max-w-[180px]'; name.textContent = tag.name;
                         name.title = tag.name;
                         const remove = document.createElement('button');
                         remove.type = 'button'; remove.className = <?php echo s(json_encode(ui_button_classes('danger', 'sm', true))); ?>;
                         remove.setAttribute('aria-label', 'Quitar etiqueta ' + tag.name);
                         remove.title = 'Quitar'; remove.textContent = '×';
                         remove.addEventListener('click', () => this.toggleSelect(tag.id, false));
                         chip.append(color, name, remove); summary.appendChild(chip);
                     });
                 },
                 toggleSelect(id, on) {
                     id = +id;
                     if (on && !this.selected.includes(id)) this.selected.push(id);
                     else if (!on) this.selected = this.selected.filter(x => x !== id);
                     this.syncSelection();
                 },
                 isSelected(id) { return this.selected.includes(+id); },
                 async createTag() {
                     if (!this.newName || this.saving) return;
                     this.saving = true; this.error = '';
                     try {
                         const body = new URLSearchParams({ name: this.newName, color: this.newColor, format: 'json' });
                         const r = await fetch('router.php?view=gpc_prospects&action=prospect_tag_save', { method: 'POST', body, headers: { 'X-Requested-With': 'fetch' } });
                         const d = await r.json();
                         if (!d.ok) { this.error = d.message || 'Error'; return; }
                         this.tags.push(d.tag);
                         this.toggleSelect(d.tag.id, true);
                         this.newName = ''; this.creating = false;
                     } catch (e) { this.error = 'Error de red.'; }
                     finally { this.saving = false; }
                 },
                 async removeTag(tg) {
                     if (!(await nxConfirm('¿Eliminar la etiqueta «' + tg.name + '» del catálogo? Se quitará de todos los prospectos.', { tone: 'danger' }))) return;
                     try {
                         const body = new URLSearchParams({ id: tg.id, format: 'json' });
                         const r = await fetch('router.php?view=gpc_prospects&action=prospect_tag_delete', { method: 'POST', body, headers: { 'X-Requested-With': 'fetch' } });
                         const d = await r.json();
                         if (!d.ok) {
                             if (window.CorePines && typeof window.CorePines.toast === 'function') window.CorePines.toast({ type: 'error', message: d.message || 'Error' });
                             return;
                         }
                         this.tags = this.tags.filter(x => x.id !== tg.id);
                         this.selected = this.selected.filter(x => x !== tg.id);
                         this.syncSelection();
                     } catch (e) {
                         if (window.CorePines && typeof window.CorePines.toast === 'function') window.CorePines.toast({ type: 'error', message: 'Error de red.' });
                     }
                 }
             }" x-init="syncSelection()">
                <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
                <div class="core-pines-modal__viewport">
                    <section role="dialog" aria-modal="true" aria-labelledby="gpc-tags-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                        <header class="core-pines-modal__header">
                            <div>
                                <h4 id="gpc-tags-modal-title" class="core-pines-modal__title">Etiquetas</h4>
                                <p class="core-pines-modal__description">Marca las que apliquen a este prospecto.</p>
                            </div>
                            <button type="button" data-core-pines-modal-close="1"
                                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" aria-label="Cerrar etiquetas">
                                <i data-lucide="x" class="w-4 h-4"></i>
                            </button>
                        </header>
                        <div class="core-pines-modal__body space-y-3">
                            <div class="relative">
                                <i data-lucide="search" class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary pointer-events-none"></i>
                                <input id="gpc-tags-search" type="text" x-model="search" aria-label="Buscar etiqueta" placeholder="Buscar etiqueta…"
                                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> pl-8 pr-3">
                            </div>
                            <div class="space-y-1">
                                <template x-for="t in filteredTags" :key="t.id">
                                    <div class="flex items-center justify-between gap-2 px-2 py-1.5 rounded-md hover:bg-neutral/60">
                                        <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0">
                                            <input type="checkbox" :checked="isSelected(t.id)"
                                                   @change="toggleSelect(t.id, $event.target.checked)"
                                                   class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>">
                                            <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="'background-color: ' + t.color"></span>
                                            <span class="text-[13px] text-primary truncate" :title="t.name" x-text="t.name"></span>
                                        </label>
                                        <button type="button" @click="removeTag(t)"
                                                class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>"
                                                aria-label="Eliminar etiqueta del catálogo" title="Eliminar etiqueta del catálogo">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </div>
                                </template>
                                <p x-show="!filteredTags.length && !creating" class="text-[12px] text-secondary text-center py-4 italic">
                                    Sin coincidencias. Crea una nueva etiqueta abajo.
                                </p>
                            </div>
                            <div x-show="creating" x-cloak class="space-y-2">
                                <p class="text-[10px] label-mono text-secondary uppercase">Crear etiqueta</p>
                                <input type="text" x-model="newName" aria-label="Nombre de la nueva etiqueta" placeholder="Nombre"
                                       @keydown.enter.prevent="createTag()"
                                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                                <div class="flex items-center gap-2">
                                    <input type="color" x-model="newColor" aria-label="Color de la nueva etiqueta" class="<?= htmlspecialchars(ui_field_classes('color', 'sm', 'auto'), ENT_QUOTES) ?>">
                                    <button type="button" :disabled="!newName || saving" @click="createTag()"
                                            class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> flex-1 justify-center">
                                        <span x-show="!saving">Crear y seleccionar</span>
                                        <span x-show="saving">Creando…</span>
                                    </button>
                                    <button type="button" @click="creating = false; newName = ''; error = ''"
                                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
                                </div>
                                <p x-show="error" x-text="error" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px]"></p>
                            </div>
                        </div>
                        <footer class="core-pines-modal__footer">
                            <div x-show="!creating" class="mr-auto">
                                <button type="button" @click="creating = true; newName = search; error = ''"
                                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> justify-center border-dashed">
                                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Nueva etiqueta
                                </button>
                            </div>
                            <span class="text-[11px] text-secondary"><span x-text="selected.length"></span> seleccionadas</span>
                            <button type="button" data-core-pines-modal-close="1"
                                    class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Hecho</button>
                        </footer>
                    </section>
                </div>
            </div>
            </div>
        </div>
        <!-- /Fila A -->

        <!-- ── Fila B: Mensaje predeterminado ──────────────────────── -->
        <div class="col-span-full min-w-0">
            <label for="gpc-prospect-default-message" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Mensaje predeterminado (WhatsApp / Email)</label>
            <textarea id="gpc-prospect-default-message" name="default_message" rows="3"
                      placeholder="Texto que se usará al pulsar el botón directo de WhatsApp o email. Si se deja vacío, se usará la plantilla por defecto del canal."
                      class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-0.5"><?php echo s((string)$current['default_message']); ?></textarea>
            <p class="mt-1 text-[10px] text-secondary">
                Variables disponibles:
                <code class="px-1 py-0.5 rounded bg-neutral border border-secondary/15">{name}</code>
                <code class="px-1 py-0.5 rounded bg-neutral border border-secondary/15">{company}</code>
                <code class="px-1 py-0.5 rounded bg-neutral border border-secondary/15">{sector}</code>
                <code class="px-1 py-0.5 rounded bg-neutral border border-secondary/15">{agent}</code>
            </p>
        </div>

        <!-- ── Fila C: Notas ───────────────────────────────────────── -->
        <div class="col-span-full min-w-0">
            <label for="gpc-prospect-notes" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Notas (Ctrl+Enter para guardar)</label>
            <textarea id="gpc-prospect-notes" name="notes" rows="3"
                      class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-0.5"><?php echo s((string)$current['notes']); ?></textarea>
        </div>

        <!-- ── Fila D: Pie con botones ─────────────────────────────── -->
        <div class="col-span-full mt-2 pt-3 border-t border-secondary/10 flex flex-wrap items-center justify-end gap-3">
            <a href="<?php echo s(gpc_url('gpc_prospects')); ?>"
               hx-get="<?php echo s(gpc_url('gpc_prospects')); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</a>
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>" data-motion-pop="1">
                <?php echo $editId > 0 ? 'Guardar cambios' : 'Crear prospecto'; ?>
            </button>
        </div>
    </form>

    <!-- ── Modal IA ───────────────────────────────────────────────────────── -->
    <div id="gpc-ai-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="gpc-ai-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <h4 id="gpc-ai-title" class="core-pines-modal__title flex items-center gap-2">
                        <i data-lucide="sparkles" data-ds-accent="special" data-ds-accent-role="icon" class="w-4 h-4"></i>
                        Rellenar con IA
                    </h4>
                    <p class="core-pines-modal__description">
                        Pega cualquier texto con datos del prospecto (tarjeta, email, LinkedIn, web…) y la IA extraerá los campos automáticamente.
                    </p>
                </div>
                <button type="button" data-core-pines-modal-close="1"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Cerrar">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </header>
            <div class="core-pines-modal__body">
                <label for="gpc-ai-text" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Texto a analizar</label>
                <textarea id="gpc-ai-text" rows="10"
                          placeholder="Pega aquí el texto con los datos del prospecto…&#10;&#10;Ejemplos: tarjeta de visita escaneada, perfil de LinkedIn, email recibido, página web de la empresa…"
                          class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> min-h-[180px]"></textarea>
                <p id="gpc-ai-status" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="mt-2 text-[12px] hidden"></p>
            </div>
            <footer class="core-pines-modal__footer">
                <button type="button" data-core-pines-modal-close="1"
                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                    Cancelar
                </button>
                <button type="button" id="gpc-ai-process"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                    <span>Procesar con IA</span>
                </button>
            </footer>
            </section>
        </div>
    </div>

    <script data-fragment-script="gpc-ai-prospect">
var gpcProspectForm = document.getElementById('gpc-prospect-form');
if (gpcProspectForm) {
  gpcProspectForm.querySelectorAll('[data-gpc-remove-tag]').forEach(function (button) {
    button.addEventListener('click', function () {
      var id = button.getAttribute('data-gpc-remove-tag');
      gpcProspectForm.querySelectorAll('[data-gpc-tag-selection]').forEach(function (input) {
        if (input.value === id) input.remove();
      });
      var chip = gpcProspectForm.querySelector('[data-gpc-tag-chip="' + id + '"]');
      if (chip) chip.remove();
      var summary = gpcProspectForm.querySelector('[data-gpc-tag-summary]');
      if (summary && !summary.querySelector('[data-gpc-tag-chip]')) {
        var empty = document.createElement('span');
        empty.className = 'text-[12px] text-secondary italic';
        empty.textContent = 'Sin etiquetas asignadas';
        summary.appendChild(empty);
      }
    });
  });
}

if (!window.nxConfirm) {
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    var cancelClasses = <?php echo json_encode(ui_button_classes('secondary', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
    var primaryClasses = <?php echo json_encode(ui_button_classes('primary', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
    var dangerClasses = <?php echo json_encode(ui_button_classes('danger', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-[var(--ds-component-modal-backdrop,rgba(15,23,42,.5))] p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" data-ds-tone="neutral" class="w-full max-w-sm rounded-xl border border-secondary/20 bg-surface p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel></button>'
        + '<button type="button" data-nx-ok></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      var cancelButton = ov.querySelector('[data-nx-cancel]');
      var okButton = ov.querySelector('[data-nx-ok]');
      cancelButton.className = cancelClasses;
      okButton.className = opts.tone === 'danger' ? dangerClasses : primaryClasses;
      cancelButton.textContent = opts.cancelLabel || 'Cancelar';
      okButton.textContent = opts.okLabel || 'Aceptar';
      var onKey = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); return; }
        if (e.key === 'Tab') {
          var b = ov.querySelectorAll('button'); var f = b[0], l = b[b.length - 1];
          if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
          else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
        }
      };
      var done = function (ok) {
        ov.remove(); document.removeEventListener('keydown', onKey, true);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(ok);
      };
      cancelButton.addEventListener('click', function () { done(false); });
      okButton.addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      okButton.focus();
    });
  };
}

    (function(){
        var modal   = document.getElementById('gpc-ai-modal');
        var btn     = document.getElementById('gpc-ai-btn');
        var process = document.getElementById('gpc-ai-process');
        var textarea= document.getElementById('gpc-ai-text');
        var status  = document.getElementById('gpc-ai-status');
        if (!modal || !btn) return;

        function openModal() {
            status.classList.add('hidden');
            if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                window.CorePines.openModal(modal, { initialFocus: textarea });
            }
        }
        function closeModal() {
            status.classList.add('hidden');
            if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
                window.CorePines.closeModal(modal);
            }
        }

        btn.addEventListener('click', openModal);

        process.addEventListener('click', async function() {
            var text = textarea.value.trim();
            if (!text) {
                status.textContent = 'Pega algún texto primero.';
                status.classList.remove('hidden');
                return;
            }
            process.disabled = true;
            process.querySelector('span').textContent = 'Procesando…';
            status.classList.add('hidden');
            try {
                var body = new URLSearchParams({ text: text, format: 'json' });
                var r = await fetch('router.php?view=gpc_prospects&action=ai_prospect_parse', {
                    method: 'POST', body: body,
                    headers: { 'X-Requested-With': 'fetch' }
                });
                var d = await r.json();
                if (!d.ok) {
                    status.textContent = d.error || 'Error al procesar.';
                    status.classList.remove('hidden');
                    return;
                }
                fillForm(d.data);
                textarea.value = '';
                closeModal();
            } catch(e) {
                status.textContent = 'Error de red. Inténtalo de nuevo.';
                status.classList.remove('hidden');
            } finally {
                process.disabled = false;
                process.querySelector('span').textContent = 'Procesar con IA';
            }
        });

        function setField(name, value) {
            if (!value) return;
            var el = document.querySelector('[name="' + name + '"]');
            if (!el) return;
            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function fillForm(data) {
            if (data.type)           setField('type', data.type);
            if (data.name)           setField('name', data.name);
            if (data.company_name)   setField('company_name', data.company_name);
            if (data.mobile_phone)   setField('mobile_phone', data.mobile_phone);
            if (data.landline_phone) setField('landline_phone', data.landline_phone);
            if (data.email)          setField('email', data.email);
            if (data.address)        setField('address', data.address);
            if (data.province)       setField('province', data.province);
            if (data.website)        setField('website', data.website);
            if (data.notes)          setField('notes', data.notes);
        }
    })();
    </script>

    <script data-fragment-script="gpc-sector-picker">
    (function(){
      const sec = document.getElementById('gpc-sector-picker');
      const sub = document.getElementById('gpc-subsector-picker');
      if (!sec || !sub) return;

      function setSubsectorOptions(options) {
        if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
          window.CoreSelect.setOptions(sub, options, '0');
          return;
        }
        sub.replaceChildren();
        options.forEach(function(option) {
          const node = document.createElement('option');
          node.value = String(option.value);
          node.textContent = String(option.label);
          sub.appendChild(node);
        });
        sub.value = '0';
      }

      sec.addEventListener('change', async function(){
        setSubsectorOptions([{ value: '0', label: '— Cargando… —' }]);
        const id = sec.value;
        try {
          const r = await fetch('router.php?view=gpc_prospects&action=prospect_history&subsectors_for=' + encodeURIComponent(id), { headers: { 'X-Requested-With': 'fetch' } });
          if (!r.ok) throw new Error('http');
          const data = await r.json();
          setSubsectorOptions([{ value: '0', label: '— Sin subsector —' }].concat(
            (data.subsectors || []).map(function(item) {
              return { value: String(item.id), label: String(item.name) };
            })
          ));
        } catch(e) {
          setSubsectorOptions([{ value: '0', label: '— Sin subsector —' }]);
        }
      });
      // Mark form unsubmittable by Enter when subsector menu is open is N/A — Enter-to-next already handled globally.
    })();
    </script>
</section>
