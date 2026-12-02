<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$tab   = (string)($_GET['tab'] ?? 'sectors');

$tabs = [
    'navigation'      => ['label' => 'Navegación',             'icon' => 'menu'],
    'sectors'         => ['label' => 'Sectores y subsectores', 'icon' => 'tags'],
    'tags'            => ['label' => 'Etiquetas',              'icon' => 'tag'],
    'kanban_stages'   => ['label' => 'Etapas Kanban',          'icon' => 'columns-3'],
    'followup_stages' => ['label' => 'Etapas Seguimiento',     'icon' => 'history'],
    'templates'       => ['label' => 'Plantillas mensaje',     'icon' => 'message-square'],
    'custom_fields'   => ['label' => 'Campos personalizados',  'icon' => 'list-plus'],
    'rules'           => ['label' => 'Reglas automáticas',     'icon' => 'workflow'],
    'scoring'         => ['label' => 'Lead scoring',           'icon' => 'flame'],
    'sla'             => ['label' => 'SLAs por sector',        'icon' => 'timer'],
    'products'        => ['label' => 'Productos / servicios',  'icon' => 'package'],
    'permissions'     => ['label' => 'Permisos por sector',    'icon' => 'shield'],
    'notifications'   => ['label' => 'Notificaciones',         'icon' => 'bell'],
    'ai'              => ['label' => 'Funciones IA',           'icon' => 'sparkles'],
    'webhooks'        => ['label' => 'Webhooks',               'icon' => 'webhook'],
    'integrations'    => ['label' => 'Integraciones CRM',      'icon' => 'plug'],
    'general'         => ['label' => 'General',                'icon' => 'settings'],
];

$navDisplayMode = gpc_nav_display_mode($pdo);
$navHidden      = gpc_nav_hidden_views($pdo);
$kanbanDefaultView = (string)gpc_get_setting($pdo, 'kanban_default_view', 'kanban');
if (!in_array($kanbanDefaultView, ['kanban', 'list'], true)) $kanbanDefaultView = 'kanban';

// ── Datos comunes ──────────────────────────────────────────────────────────
$sectors = gpc_sectors($pdo, true);
$tags = gpc_tags($pdo);
$kStages = gpc_kanban_stages($pdo, null);
$fStages = gpc_followup_stages($pdo);

$templates = []; try { $templates = $pdo->query("SELECT t.id, t.kind, t.name, t.subject, t.body, t.is_default, t.sector_id, t.lang, s.name AS sector_name, s.color AS sector_color
                                                  FROM mod_gpc_templates t LEFT JOIN mod_gpc_sectors s ON s.id = t.sector_id
                                                  ORDER BY t.kind, t.lang, t.name")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
$customFields = []; try { $customFields = $pdo->query("SELECT id, field_key, field_label, field_type, options, required, visible, order_pos FROM mod_gpc_custom_fields ORDER BY order_pos ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
$rules = []; try { $rules = $pdo->query("SELECT id, name, conditions_json, actions_json, enabled FROM mod_gpc_rules ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}

$aiFlags = [
    'ai_enabled'              => ['Habilitar capa IA (master)',    (string)gpc_get_setting($pdo, 'ai_enabled', '0')],
    'ai_classify_enabled'     => ['Clasificación automática por sector', (string)gpc_get_setting($pdo, 'ai_classify_enabled', '0')],
    'ai_draft_enabled'        => ['Redacción de primer contacto',  (string)gpc_get_setting($pdo, 'ai_draft_enabled', '0')],
    'ai_summary_enabled'      => ['Resumen de campaña en lenguaje natural', (string)gpc_get_setting($pdo, 'ai_summary_enabled', '0')],
    'ai_enrichment_enabled'   => ['Enriquecimiento de datos desde web/nombre', (string)gpc_get_setting($pdo, 'ai_enrichment_enabled', '0')],
    'ai_best_channel_enabled' => ['Sugerencia de mejor canal/hora', (string)gpc_get_setting($pdo, 'ai_best_channel_enabled', '0')],
];

$generalSettings = [
    'default_phone_prefix' => (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34'),
    'whatsapp_group_endpoint' => (string)gpc_get_setting($pdo, 'whatsapp_group_endpoint', ''),
    'reminders_default_days_before' => (string)gpc_get_setting($pdo, 'reminders_default_days_before', '3'),
    'confetti_on_conversion' => (string)gpc_get_setting($pdo, 'confetti_on_conversion', '1'),
    'api_key' => (string)gpc_get_setting($pdo, 'api_key', ''),
];
?>
<div data-module-root="gestion_prospectos_clientes" class="space-y-5">
    <?php echo gpc_render_module_header('gpc_config', 'Configuración del módulo', 'Sectores, etapas, plantillas y reglas en un solo sitio.', $flash); ?>

    <nav class="flex flex-wrap gap-1 bg-surface rounded-lg border border-secondary/15 p-2">
        <?php foreach ($tabs as $tid => $meta):
            $isActive = $tid === $tab;
            ?>
            <a href="<?php echo s(gpc_url('gpc_config', ['tab' => $tid])); ?>"
               hx-get="<?php echo s(gpc_url('gpc_config', ['tab' => $tid])); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               <?php echo ui_selected_attribute($isActive, 'current'); ?>
               class="<?= htmlspecialchars(ui_selectable_classes('chip'), ENT_QUOTES) ?> inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md text-[11px] font-medium">
                <i data-lucide="<?php echo s($meta['icon']); ?>" class="w-3.5 h-3.5"></i>
                <?php echo s($meta['label']); ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($tab === 'sectors'): ?>
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <div class="lg:col-span-1 bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm mb-2">Nuevo sector</h3>
                <form class="gpc-form space-y-2"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'sector_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="parent_id" value="0">
                    <input type="text" name="name" required placeholder="Nombre del sector"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <input type="color" name="color" value="#6366f1" class="<?= htmlspecialchars(ui_field_classes('color', 'sm', 'auto'), ENT_QUOTES) ?> w-12 h-8">
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">Crear sector</button>
                </form>
            </div>
            <div class="lg:col-span-2 space-y-3" data-auto-animate="1">
                <?php // v4: enlaces "editar" con prompt() — máxima compatibilidad ?>
                <?php if (!$sectors): ?>
                    <p class="text-[12px] text-secondary">Aún no hay sectores.</p>
                <?php endif; ?>
                <?php
                $sectorSaveUrl = s(gpc_url('gpc_config', ['action' => 'sector_save']));
                $sectorDelUrl  = s(gpc_url('gpc_config', ['action' => 'sector_delete']));
                ?>
                <?php
                $svgPencil = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>';
                $svgTrash  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>';
                ?>
                <?php foreach ($sectors as $sec): ?>
                    <article class="bg-surface rounded-lg border border-secondary/15 overflow-hidden">
                        <header class="px-3 py-2 flex items-center gap-2 border-b border-secondary/10"
                                style="background: linear-gradient(90deg, <?php echo s((string)$sec['color']); ?>15 0%, transparent 100%)">
                            <span class="w-2.5 h-2.5 rounded-full" style="background-color: <?php echo s((string)$sec['color']); ?>"></span>
                            <h4 class="text-[13px] font-bold text-primary flex-1"><?php echo s((string)$sec['name']); ?></h4>
                            <button type="button"
                                    onclick="gpcEditSector(event, <?php echo (int)$sec['id']; ?>, <?php echo s(json_encode((string)$sec['name'])); ?>, <?php echo s(json_encode((string)$sec['color'])); ?>);"
                                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Editar">
                                <?php echo $svgPencil; ?>
                            </button>
                            <form class="inline gpc-form" hx-post="<?php echo $sectorDelUrl; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este sector y sus subsectores?">
                                <input type="hidden" name="id" value="<?php echo (int)$sec['id']; ?>">
                                <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex items-center justify-center" title="Eliminar">
                                    <?php echo $svgTrash; ?>
                                </button>
                            </form>
                        </header>
                        <div class="px-3 py-2 space-y-1">
                            <?php foreach (($sec['subsectors'] ?? []) as $ss): ?>
                                <div class="flex items-center justify-between gap-2 px-2 py-1 rounded hover:bg-neutral/40">
                                    <span class="text-[12px] text-primary flex-1"><?php echo s((string)$ss['name']); ?></span>
                                    <button type="button"
                                            onclick="gpcEditSector(event, <?php echo (int)$ss['id']; ?>, <?php echo s(json_encode((string)$ss['name'])); ?>, <?php echo s(json_encode((string)$ss['color'])); ?>);"
                                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Editar">
                                        <?php echo $svgPencil; ?>
                                    </button>
                                    <form class="gpc-form" hx-post="<?php echo $sectorDelUrl; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este subsector?">
                                        <input type="hidden" name="id" value="<?php echo (int)$ss['id']; ?>">
                                        <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex items-center justify-center" title="Eliminar">
                                            <?php echo $svgTrash; ?>
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                            <form class="gpc-form mt-1 flex items-center gap-2"
                                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'sector_save'])); ?>"
                                  hx-target="#main-content" hx-swap="innerHTML">
                                <input type="hidden" name="parent_id" value="<?php echo (int)$sec['id']; ?>">
                                <input type="text" name="name" placeholder="Nuevo subsector…" required
                                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> flex-1">
                                <input type="color" name="color" value="<?php echo s((string)$sec['color']); ?>" class="<?= htmlspecialchars(ui_field_classes('color', 'sm', 'auto'), ENT_QUOTES) ?> w-8 h-7">
                                <button class="px-2 py-1 rounded-md bg-tertiary/10 text-tertiary text-[11px]">+ añadir</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <!-- Modal de edición de sector / subsector -->
        <div id="gpc-sector-edit-modal" class="fixed inset-0 z-[200] hidden items-center justify-center p-4"
             style="background: rgba(15,23,42,0.55);">
            <div class="w-full max-w-md bg-surface rounded-lg border border-secondary/20 shadow-2xl overflow-hidden"
                 onclick="event.stopPropagation();">
                <header class="flex items-center justify-between px-4 py-3 border-b border-secondary/15">
                    <h4 class="font-display font-bold text-primary text-sm">Editar sector</h4>
                    <button type="button" onclick="gpcCloseSectorModal()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Cerrar">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                    </button>
                </header>
                <form id="gpc-sector-edit-form" class="p-4 space-y-3" onsubmit="event.preventDefault(); gpcSubmitSectorEdit();">
                    <input type="hidden" id="gpc-sector-edit-id" value="">
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre</label>
                        <input type="text" id="gpc-sector-edit-name" required
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Color</label>
                        <input type="color" id="gpc-sector-edit-color" value="#6366f1"
                               class="<?= htmlspecialchars(ui_field_classes('color', 'sm', 'auto'), ENT_QUOTES) ?> w-12 h-9">
                    </div>
                    <p id="gpc-sector-edit-error" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] hidden"></p>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-secondary/10">
                        <button type="button" onclick="gpcCloseSectorModal()"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                        <button type="submit" id="gpc-sector-edit-save"
                                class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">
                            Guardar
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script data-fragment-script="gpc-sector-edit-v5">
        (function(){
            const modal = document.getElementById('gpc-sector-edit-modal');
            if (!modal) return;
            const nameEl  = document.getElementById('gpc-sector-edit-name');
            const colorEl = document.getElementById('gpc-sector-edit-color');
            const idEl    = document.getElementById('gpc-sector-edit-id');
            const errEl   = document.getElementById('gpc-sector-edit-error');
            const saveBtn = document.getElementById('gpc-sector-edit-save');

            window.gpcCloseSectorModal = function() {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                errEl.classList.add('hidden'); errEl.textContent = '';
            };
            modal.addEventListener('click', e => { if (e.target === modal) window.gpcCloseSectorModal(); });
            document.addEventListener('keydown', e => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) window.gpcCloseSectorModal(); });

            window.gpcEditSector = function(ev, id, currentName, currentColor) {
                if (ev) ev.preventDefault();
                idEl.value    = String(id);
                nameEl.value  = currentName || '';
                colorEl.value = (currentColor && /^#[0-9a-fA-F]{6}$/.test(currentColor)) ? currentColor : '#6366f1';
                errEl.classList.add('hidden'); errEl.textContent = '';
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                setTimeout(() => nameEl.focus(), 30);
            };

            window.gpcSubmitSectorEdit = async function() {
                const name = (nameEl.value || '').trim();
                if (!name) {
                    errEl.textContent = 'El nombre no puede estar vacío.';
                    errEl.classList.remove('hidden');
                    return;
                }
                saveBtn.disabled = true; saveBtn.textContent = 'Guardando…';
                try {
                    const body = new URLSearchParams({ id: idEl.value, name, color: colorEl.value });
                    const r = await fetch('<?php echo $sectorSaveUrl; ?>', {
                        method: 'POST', body, headers: { 'HX-Request': 'true' }
                    });
                    const html = await r.text();
                    document.getElementById('main-content').innerHTML = html;
                    if (window.htmx) htmx.process(document.getElementById('main-content'));
                } catch (e) {
                    errEl.textContent = 'Error al guardar. Inténtalo de nuevo.';
                    errEl.classList.remove('hidden');
                    saveBtn.disabled = false; saveBtn.textContent = 'Guardar';
                }
            };
        })();
        </script>

    <?php elseif ($tab === 'tags'): ?>
    <?php
    $tagSaveUrl = s(gpc_url('gpc_config', ['action' => 'tag_save']));
    $tagDelUrl  = s(gpc_url('gpc_config', ['action' => 'tag_delete']));
    ?>
    <div x-data="{
        modal: false,
        editId: null,
        editName: '',
        editColor: '#3B82F6',
        createColor: '#3B82F6',
        colors: ['#3B82F6','#6366F1','#8B5CF6','#EC4899','#EF4444','#F97316','#F59E0B','#10B981','#14B8A6','#0EA5E9','#64748B','#1E293B','#DC2626','#16A34A','#D946EF'],
        openEdit(id, name, color) {
            this.editId = id; this.editName = name; this.editColor = color || '#3B82F6'; this.modal = true;
            this.$nextTick(function(){ var i = document.getElementById('gpcTagModalName'); if(i) i.focus(); });
        },
        save() {
            if (!this.editName.trim()) return;
            var body = new URLSearchParams({ id: String(this.editId), name: this.editName.trim(), color: this.editColor });
            fetch('<?php echo $tagSaveUrl; ?>', { method: 'POST', body: body, headers: { 'HX-Request': 'true' } })
                .then(function(r){ return r.text(); })
                .then(function(html){ document.getElementById('main-content').innerHTML = html; if(window.htmx) htmx.process(document.getElementById('main-content')); })
                .catch(function(){ alert('Error al guardar.'); });
            this.modal = false;
        }
    }">
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <div class="bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm mb-2">Nueva etiqueta</h3>
                <form class="gpc-form space-y-3" hx-post="<?php echo $tagSaveUrl; ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <input type="text" name="name" required placeholder="Nombre" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <input type="hidden" name="color" :value="createColor">
                    <div>
                        <p class="text-[11px] text-secondary mb-1.5">Color:</p>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="c in colors" :key="c">
                                <button type="button" @click.prevent="createColor = c"
                                        :style="'background-color:' + c"
                                        :aria-label="'Seleccionar color ' + c" :aria-pressed="createColor === c"
                                        class="<?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?> w-6 h-6 rounded-full border-2 border-white transition-transform duration-100"></button>
                            </template>
                        </div>
                        <div class="mt-2 flex items-center gap-1.5">
                            <span class="w-3 h-3 rounded-full shadow" :style="'background-color:' + createColor"></span>
                            <span x-text="createColor" class="text-[11px] label-mono text-secondary"></span>
                        </div>
                    </div>
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">Crear etiqueta</button>
                </form>
            </div>
            <div class="lg:col-span-2 bg-surface rounded-lg border border-secondary/15 p-4 flex flex-wrap gap-2 content-start" data-auto-animate="1">
                <?php if (!$tags): ?><p class="text-[12px] text-secondary">No hay etiquetas.</p><?php endif; ?>
                <?php foreach ($tags as $t): ?>
                    <div class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md border border-secondary/20 text-[12px]">
                        <span class="w-2 h-2 rounded-full" style="background-color: <?php echo s((string)$t['color']); ?>"></span>
                        <span class="max-w-[260px] truncate" title="<?php echo s((string)$t['name']); ?>"><?php echo s((string)$t['name']); ?></span>
                        <button type="button"
                                @click="openEdit(<?php echo (int)$t['id']; ?>, <?php echo s(json_encode((string)$t['name'])); ?>, <?php echo s(json_encode((string)$t['color'])); ?>)"
                                class="text-secondary hover:text-primary ml-1" title="Editar">
                            <i data-lucide="pencil" class="w-3 h-3"></i>
                        </button>
                        <form class="inline gpc-form" hx-post="<?php echo $tagDelUrl; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar etiqueta «<?php echo s((string)$t['name']); ?>»?">
                            <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                            <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> ml-1" title="Eliminar">×</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Modal edición de etiqueta -->
        <div x-show="modal" x-cloak
             @click.self="modal = false"
             style="position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.45);">
            <div @click.stop
                 style="background:#fff;border-radius:0.75rem;padding:1.5rem;width:min(420px,92vw);box-shadow:0 24px 64px rgba(0,0,0,0.22);">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.25rem;">
                    <h3 style="font-size:15px;font-weight:700;color:#0f172a;margin:0;">Editar etiqueta</h3>
                <button type="button" @click="modal = false"
                            class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>">&times;</button>
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Nombre</label>
                        <input id="gpcTagModalName" x-model="editName" type="text"
                               @keydown.enter.prevent="save()"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"
                               placeholder="Nombre de la etiqueta">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Color</label>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="c in colors" :key="c">
                                <button type="button" @click="editColor = c"
                                        :style="'background-color:' + c"
                                        :aria-label="'Seleccionar color ' + c" :aria-pressed="editColor === c"
                                        class="<?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?> w-8 h-8 rounded-full border-2 border-white transition-transform duration-100"></button>
                            </template>
                        </div>
                        <div class="mt-2.5 flex items-center gap-2">
                            <span class="w-4 h-4 rounded-full shadow" :style="'background-color:' + editColor"></span>
                            <span x-text="editColor" class="text-[12px] label-mono text-secondary"></span>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-5">
                    <button type="button" @click="modal = false"
                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                    <button type="button" @click="save()"
                            :disabled="!editName.trim()"
                            class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($tab === 'kanban_stages'): ?>
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <div class="bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm mb-2">Nueva etapa Kanban</h3>
                <form class="gpc-form space-y-2"
                      action="<?php echo s(gpc_url('gpc_config', ['action' => 'kanban_stage_save'])); ?>"
                      method="post"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'kanban_stage_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML"
                      hx-push-url="<?php echo s(gpc_url('gpc_config', ['tab' => 'kanban_stages'])); ?>">
                    <input type="text" name="name" required placeholder="Nombre etapa" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <select name="color" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                        <?php foreach (['indigo','blue','violet','fuchsia','amber','orange','rose','emerald','slate'] as $c): ?>
                            <option value="<?php echo s($c); ?>"><?php echo s($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="order_pos" value="100" min="0" placeholder="Orden" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">Crear etapa</button>
                </form>
            </div>
            <div class="lg:col-span-2 bg-surface rounded-lg border border-secondary/15 overflow-hidden">
                <?php foreach ($kStages as $st): $pal = gpc_color_palette((string)$st['color']); ?>
                    <div class="border-b border-secondary/10 last:border-0" x-data="{ editing: false }">
                        <!-- Fila display -->
                        <div x-show="!editing" class="px-3 py-2 flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0 <?php echo $pal['bar']; ?>"></span>
                            <span class="text-[13px] text-primary"><?php echo s((string)$st['name']); ?></span>
                            <?php if ((int)$st['is_first']): ?><span class="<?= htmlspecialchars(ui_badge_classes('special', 'soft', 'xs'), ENT_QUOTES) ?>">primera</span><?php endif; ?>
                            <?php if ((int)$st['is_final']): ?><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>">final</span><?php endif; ?>
                            <span class="ml-auto text-[10px] label-mono text-secondary">#<?php echo (int)$st['order_pos']; ?></span>
                            <button type="button" @click="editing = true"
                                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                            </button>
                            <button type="button"
                                    hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'kanban_stage_delete'])); ?>"
                                    hx-target="#main-content" hx-swap="innerHTML"
                                    hx-push-url="<?php echo s(gpc_url('gpc_config', ['tab' => 'kanban_stages'])); ?>"
                                    hx-confirm="¿Eliminar la etapa «<?php echo s((string)$st['name']); ?>»? Los prospectos en ella quedarán sin etapa."
                                    hx-vals='{"id":"<?php echo (int)$st['id']; ?>"}'
                                    class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" title="Eliminar">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                            </button>
                        </div>
                        <!-- Formulario edición inline — x-show mantiene el form en el DOM para que HTMX lo procese -->
                        <div x-show="editing">
                            <form class="px-3 py-3 bg-neutral/40 space-y-2"
                                  action="<?php echo s(gpc_url('gpc_config', ['action' => 'kanban_stage_save'])); ?>"
                                  method="post"
                                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'kanban_stage_save'])); ?>"
                                  hx-target="#main-content" hx-swap="innerHTML"
                                  hx-push-url="<?php echo s(gpc_url('gpc_config', ['tab' => 'kanban_stages'])); ?>">
                                <input type="hidden" name="id" value="<?php echo (int)$st['id']; ?>">
                                <input type="hidden" name="is_first" value="<?php echo (int)$st['is_first']; ?>">
                                <input type="hidden" name="is_final" value="<?php echo (int)$st['is_final']; ?>">
                                <div class="grid grid-cols-2 gap-2">
                                    <input type="text" name="name" value="<?php echo s((string)$st['name']); ?>" required
                                           placeholder="Nombre etapa"
                                           class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                                    <select name="color" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                        <?php foreach (['indigo','blue','violet','fuchsia','amber','orange','rose','emerald','slate'] as $c): ?>
                                            <option value="<?php echo s($c); ?>" <?php echo $c === (string)$st['color'] ? 'selected' : ''; ?>><?php echo s($c); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="flex items-center gap-3 flex-wrap">
                                    <input type="number" name="order_pos" value="<?php echo (int)$st['order_pos']; ?>" min="0" placeholder="Orden"
                                           class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-20">
                                    <div class="ml-auto flex items-center gap-1.5">
                                        <button type="button" @click="editing = false"
                                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                                            Cancelar
                                        </button>
                                        <button type="submit"
                                                class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                                            Guardar
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$kStages): ?><p class="px-3 py-3 text-[12px] text-secondary">Sin etapas.</p><?php endif; ?>
            </div>
        </section>

    <?php elseif ($tab === 'followup_stages'): ?>
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <div class="bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm mb-2">Nueva etapa de seguimiento</h3>
                <form class="gpc-form space-y-2"
                      action="<?php echo s(gpc_url('gpc_config', ['action' => 'followup_stage_save'])); ?>"
                      method="post"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'followup_stage_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML"
                      hx-push-url="<?php echo s(gpc_url('gpc_config', ['tab' => 'followup_stages'])); ?>">
                    <input type="text" name="name" required placeholder="Nombre" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <select name="color" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                        <?php foreach (['amber','orange','fuchsia','blue','rose','slate','emerald'] as $c): ?>
                            <option value="<?php echo s($c); ?>"><?php echo s($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="order_pos" value="100" min="0" placeholder="Orden" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">Crear etapa</button>
                </form>
            </div>
            <div class="lg:col-span-2 bg-surface rounded-lg border border-secondary/15 overflow-hidden">
                <?php foreach ($fStages as $st): $pal = gpc_color_palette((string)$st['color']); ?>
                    <div class="border-b border-secondary/10 last:border-0" x-data="{ editing: false }">
                        <!-- Fila display -->
                        <div x-show="!editing" class="px-3 py-2 flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0 <?php echo $pal['bar']; ?>"></span>
                            <span class="text-[13px] text-primary"><?php echo s((string)$st['name']); ?></span>
                            <span class="ml-auto text-[10px] label-mono text-secondary">#<?php echo (int)$st['order_pos']; ?></span>
                            <button type="button" @click="editing = true"
                                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                            </button>
                            <form class="inline" action="<?php echo s(gpc_url('gpc_config', ['action' => 'followup_stage_delete'])); ?>" method="post" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'followup_stage_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s(gpc_url('gpc_config', ['tab' => 'followup_stages'])); ?>" hx-confirm="¿Eliminar la etapa «<?php echo s((string)$st['name']); ?>»?">
                                <input type="hidden" name="id" value="<?php echo (int)$st['id']; ?>">
                                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                                </button>
                            </form>
                        </div>
                        <!-- Formulario edición inline — x-show mantiene el form en el DOM para que HTMX lo procese -->
                        <div x-show="editing">
                            <form class="px-3 py-3 bg-neutral/40 space-y-2"
                                  action="<?php echo s(gpc_url('gpc_config', ['action' => 'followup_stage_save'])); ?>"
                                  method="post"
                                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'followup_stage_save'])); ?>"
                                  hx-target="#main-content" hx-swap="innerHTML"
                                  hx-push-url="<?php echo s(gpc_url('gpc_config', ['tab' => 'followup_stages'])); ?>">
                                <input type="hidden" name="id" value="<?php echo (int)$st['id']; ?>">
                                <div class="grid grid-cols-2 gap-2">
                                    <input type="text" name="name" value="<?php echo s((string)$st['name']); ?>" required
                                           placeholder="Nombre etapa"
                                           class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                                    <select name="color" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                        <?php foreach (['amber','orange','fuchsia','blue','rose','slate','emerald'] as $c): ?>
                                            <option value="<?php echo s($c); ?>" <?php echo $c === (string)$st['color'] ? 'selected' : ''; ?>><?php echo s($c); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="flex items-center gap-3">
                                    <input type="number" name="order_pos" value="<?php echo (int)$st['order_pos']; ?>" min="0" placeholder="Orden"
                                           class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-20">
                                    <div class="ml-auto flex items-center gap-1.5">
                                        <button type="button" @click="editing = false"
                                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                                            Cancelar
                                        </button>
                                        <button type="submit"
                                                class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                                            Guardar
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$fStages): ?><p class="px-3 py-3 text-[12px] text-secondary">Sin etapas.</p><?php endif; ?>
            </div>
        </section>

    <?php elseif ($tab === 'templates'): ?>
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <div class="bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm mb-2">Nueva plantilla</h3>
                <form class="gpc-form space-y-2" x-data="{
                        mode: 'classic',
                        kind: 'whatsapp',
                        body: '',
                        subject: '',
                        previewHtml() {
                            const safe = (this.body || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                            const lines = safe.split(/\n/).map(l => l ? '<p style=\'margin:0 0 8px\'>' + l + '</p>' : '<br>').join('');
                            return '<html><head><style>body{font-family:Inter,Arial,sans-serif;color:#1e293b;padding:16px;font-size:13px;line-height:1.5}h1{font-size:18px;margin:0 0 8px;color:#0f172a}.sub{color:#94a3b8;font-size:12px;margin-bottom:12px;border-bottom:1px solid #e2e8f0;padding-bottom:8px}</style></head><body>' +
                                '<h1>' + (this.subject ? this.subject.replace(/</g,'&lt;') : '<span style=color:#cbd5e1>(sin asunto)</span>') + '</h1>' +
                                '<div class=sub>De: noreply@nexgestion · Para: prospecto@ejemplo.com</div>' +
                                '<div>' + lines + '</div></body></html>';
                        }
                      }"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'template_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <select name="kind" x-model="kind" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                        <option value="whatsapp">WhatsApp</option>
                        <option value="email">Email</option>
                        <option value="call_script">Guion de llamada</option>
                    </select>
                    <input type="text" name="name" required placeholder="Nombre interno" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <div class="grid grid-cols-2 gap-2">
                        <select name="sector_id" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <option value="0">— Global (sectores) —</option>
                            <?php foreach (gpc_sectors($pdo, false) as $sec): ?>
                                <option value="<?php echo (int)$sec['id']; ?>"><?php echo s((string)$sec['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="lang" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <?php foreach (gpc_languages_catalog() as $code => $label): ?>
                                <option value="<?php echo s($code); ?>" <?php echo $code === 'es' ? 'selected' : ''; ?>><?php echo s($label); ?> (<?php echo s($code); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <input type="text" name="subject" x-model="subject" placeholder="Asunto (sólo email)" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">

                    <div class="ui-selectable-track inline-flex rounded-md p-1 text-[11px]">
                        <button type="button" @click="mode='classic'" :aria-pressed="mode === 'classic'" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> <?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?>">Clásico</button>
                        <button type="button" @click="mode='blocks'" :aria-pressed="mode === 'blocks'" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> <?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?>">Bloques EditorJS</button>
                    </div>

                    <div x-show="mode==='classic'">
                        <textarea name="body" x-model="body" rows="5" placeholder="Cuerpo. Variables: {name}, {company}, {agent}, {sector}, {custom.tu_clave}." class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"></textarea>
                    </div>

                    <div x-show="kind==='email' && body" class="border border-secondary/15 rounded-md overflow-hidden">
                        <header class="px-2.5 py-1.5 bg-neutral/60 border-b border-secondary/10 flex items-center justify-between">
                            <span class="text-[10px] label-mono text-secondary uppercase">Vista previa email</span>
                            <span class="text-[9px] text-secondary">live render · sandboxed iframe</span>
                        </header>
                        <iframe sandbox="" :srcdoc="previewHtml()" style="width:100%; height: 220px; border: 0; background: #f8fafc"></iframe>
                    </div>

                    <div x-show="mode==='blocks'" x-cloak>
                        <p class="text-[10px] text-secondary mb-1">Edita por bloques (párrafos, listas, encabezados…). Se guarda como JSON y se serializa a texto plano para WhatsApp / SMS.</p>
                        <div id="gpc-tpl-editor" class="bg-white border border-secondary/20 rounded-md p-2 min-h-[160px]"></div>
                        <input type="hidden" name="body_json" id="gpc-tpl-body-json" value="">
                    </div>

                    <p class="text-[10px] text-secondary">
                        Variables custom: <code class="bg-neutral px-1 py-0.5 rounded">{custom.clave}</code> se sustituye con el valor del prospecto.
                    </p>
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">Guardar plantilla</button>
                </form>

                <script data-fragment-script="gpc-tpl-editor">
                (function(){
                    if (window.__gpcTplEditorInit) return; window.__gpcTplEditorInit = true;
                    const holder = document.getElementById('gpc-tpl-editor');
                    const json = document.getElementById('gpc-tpl-body-json');
                    if (!holder || !json) return;
                    if (typeof window.CoreRichEditor !== 'function') {
                        holder.innerHTML = '<p style="color:#94a3b8;font-size:11px">Editor por bloques no disponible. Usa el modo clásico.</p>';
                        return;
                    }
                    let editor = null;
                    try {
                        editor = new window.CoreRichEditor({ holder: 'gpc-tpl-editor', data: {}, placeholder: 'Escribe el contenido en bloques…' });
                    } catch (err) {
                        holder.innerHTML = '<p style="color:#94a3b8;font-size:11px">Editor por bloques no disponible. Usa el modo clásico.</p>';
                        return;
                    }
                    const form = holder.closest('form');
                    if (form && editor) {
                        form.addEventListener('submit', async function(e){
                            try { const data = await editor.save(); json.value = JSON.stringify(data); } catch(err){}
                        });
                    }
                })();
                </script>
            </div>
            <div class="lg:col-span-2 space-y-2" data-auto-animate="1">
                <?php if (!$templates): ?><p class="text-[12px] text-secondary">No hay plantillas.</p><?php endif; ?>
                <?php foreach ($templates as $tpl): ?>
                    <article class="bg-surface rounded-lg border border-secondary/15 p-3">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo s((string)$tpl['kind']); ?></span>
                            <strong class="text-[13px]"><?php echo s((string)$tpl['name']); ?></strong>
                            <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?> font-mono">🌐 <?php echo s((string)($tpl['lang'] ?? 'es')); ?></span>
                            <?php if (!empty($tpl['sector_name'])): ?>
                                <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>">
                                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: <?php echo s((string)$tpl['sector_color']); ?>"></span>
                                    <?php echo s((string)$tpl['sector_name']); ?>
                                </span>
                            <?php else: ?>
                                <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?>">global</span>
                            <?php endif; ?>
                            <?php if ((int)$tpl['is_default']): ?><span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'xs'), ENT_QUOTES) ?>">default</span><?php endif; ?>
                            <form class="inline ml-auto gpc-form" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'template_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar plantilla?">
                                <input type="hidden" name="id" value="<?php echo (int)$tpl['id']; ?>">
                                <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">eliminar</button>
                            </form>
                        </div>
                        <?php if (!empty($tpl['subject'])): ?><p class="text-[11px] text-secondary mt-1">Asunto: <?php echo s((string)$tpl['subject']); ?></p><?php endif; ?>
                        <pre class="text-[11px] text-primary bg-neutral/40 rounded p-2 mt-2 whitespace-pre-wrap"><?php echo s((string)$tpl['body']); ?></pre>

                        <?php $history = gpc_template_history_list($pdo, (int)$tpl['id']); ?>
                        <?php if ($history): ?>
                            <details class="mt-2">
                                <summary data-ds-accent="info" data-ds-accent-role="link" class="cursor-pointer text-[11px]">Historial de versiones · <?php echo count($history); ?></summary>
                                <div class="mt-1 space-y-1">
                                    <?php foreach (array_slice($history, 0, 10) as $h): ?>
                                        <div class="bg-surface rounded border border-secondary/15 p-2 text-[11px] flex items-center gap-2">
                                            <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo s((string)$h['change_type']); ?></span>
                                            <span class="text-secondary text-[10px]"><?php echo s((string)$h['changed_at']); ?></span>
                                            <?php if (!empty($h['user_name'])): ?>
                                                <span class="text-secondary text-[10px]">· <?php echo s((string)$h['user_name']); ?></span>
                                            <?php endif; ?>
                                            <span class="text-primary text-[10px] truncate min-w-0 flex-1"><?php echo s(substr((string)$h['body'], 0, 80)); ?>…</span>
                                            <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'template_restore'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Restaurar esta versión?">
                                                <input type="hidden" name="history_id" value="<?php echo (int)$h['id']; ?>">
                                <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">restaurar</button>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        <?php endif; ?>

                        <details class="mt-2" x-data="{ open: false }">
                            <summary class="cursor-pointer text-[11px] text-secondary">Editar plantilla</summary>
                            <form class="gpc-form mt-2 space-y-1.5"
                                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'template_update'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                <input type="hidden" name="id" value="<?php echo (int)$tpl['id']; ?>">
                                <div class="grid grid-cols-2 gap-1.5">
                                    <input type="text" name="name" value="<?php echo s((string)$tpl['name']); ?>" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                                    <select name="kind" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                        <?php foreach (['whatsapp','email','call_script'] as $k): ?>
                                            <option value="<?php echo s($k); ?>" <?php echo (string)$tpl['kind'] === $k ? 'selected' : ''; ?>><?php echo s($k); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <input type="text" name="subject" value="<?php echo s((string)($tpl['subject'] ?? '')); ?>" placeholder="Asunto" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                                <textarea name="body" required rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"><?php echo s((string)$tpl['body']); ?></textarea>
                                <div class="grid grid-cols-2 gap-1.5">
                                    <select name="sector_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                        <option value="0">— Global —</option>
                                        <?php foreach (gpc_sectors($pdo, false) as $sec): ?>
                                            <option value="<?php echo (int)$sec['id']; ?>" <?php echo (int)($tpl['sector_id'] ?? 0) === (int)$sec['id'] ? 'selected' : ''; ?>><?php echo s((string)$sec['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select name="lang" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                        <?php foreach (gpc_languages_catalog() as $code => $label): ?>
                                            <option value="<?php echo s($code); ?>" <?php echo (string)($tpl['lang'] ?? 'es') === $code ? 'selected' : ''; ?>><?php echo s($code); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> w-full">Guardar cambios (crea snapshot)</button>
                            </form>
                        </details>

                        <?php $variants = gpc_template_variants($pdo, (int)$tpl['id']); ?>
                        <details class="mt-2" <?php echo $variants ? 'open' : ''; ?>>
                            <summary class="cursor-pointer text-[11px] text-tertiary">A/B testing · <?php echo count($variants); ?> variante(s)</summary>
                            <?php if ($variants): ?>
                                <div class="mt-1 space-y-1">
                                    <?php foreach ($variants as $v): ?>
                                        <div class="bg-surface rounded border border-secondary/15 p-2 text-[11px]">
                                            <div class="flex items-center gap-2">
                                                <strong class="text-primary"><?php echo s((string)$v['label']); ?></strong>
                                                <span class="<?= htmlspecialchars(ui_badge_classes('special', 'soft', 'xs'), ENT_QUOTES) ?>">peso <?php echo (int)$v['weight']; ?></span>
                                                <form class="ml-auto inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'template_variant_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                                    <input type="hidden" name="id" value="<?php echo (int)$v['id']; ?>">
                                                    <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" title="Eliminar variante">×</button>
                                                </form>
                                            </div>
                                            <p class="text-secondary mt-0.5 text-[10px] line-clamp-2"><?php echo s((string)$v['body']); ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <form class="gpc-form mt-2 grid grid-cols-1 md:grid-cols-12 gap-1.5"
                                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'template_variant_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                <input type="hidden" name="template_id" value="<?php echo (int)$tpl['id']; ?>">
                                <input type="text" name="label" required placeholder="Etiqueta (A/B/C…)" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> md:col-span-3">
                                <input type="number" name="weight" min="1" value="1" placeholder="peso" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> md:col-span-1">
                                <textarea name="body" required rows="2" placeholder="Body alternativo (variables {name}…)" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?> md:col-span-7"></textarea>
                                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm', true), ENT_QUOTES) ?> md:col-span-1" aria-label="Añadir variante">+</button>
                            </form>
                        </details>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

    <?php elseif ($tab === 'custom_fields'): ?>
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <div class="bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm mb-2">Nuevo campo</h3>
                <form class="gpc-form space-y-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'custom_field_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <input type="text" name="field_key" required pattern="[a-z0-9_]+" placeholder="clave (a_z_0_9)" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <input type="text" name="field_label" required placeholder="Etiqueta visible" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <select name="field_type" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                        <?php foreach (['text'=>'Texto','number'=>'Número','select'=>'Selector','date'=>'Fecha','textarea'=>'Texto largo','checkbox'=>'Sí/No'] as $k=>$v): ?>
                            <option value="<?php echo s($k); ?>"><?php echo s($v); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="options" placeholder="Opciones (CSV, solo para selector)" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-2"><input type="checkbox" name="required" value="1" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>"> Obligatorio</label>
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">Guardar campo</button>
                </form>
            </div>
            <div class="lg:col-span-2 bg-surface rounded-lg border border-secondary/15 overflow-hidden" data-auto-animate="1">
                <?php if (!$customFields): ?><p class="px-3 py-3 text-[12px] text-secondary">No hay campos personalizados.</p><?php endif; ?>
                <?php foreach ($customFields as $f): ?>
                    <div class="px-3 py-2 border-b border-secondary/10 flex items-center gap-2 text-[12px]">
                        <span class="font-mono text-secondary text-[11px]"><?php echo s((string)$f['field_key']); ?></span>
                        <span class="text-primary font-semibold"><?php echo s((string)$f['field_label']); ?></span>
                        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo s((string)$f['field_type']); ?></span>
                        <?php if ((int)$f['required']): ?><span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>">obligatorio</span><?php endif; ?>
                        <form class="inline ml-auto gpc-form" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'custom_field_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar campo?">
                            <input type="hidden" name="id" value="<?php echo (int)$f['id']; ?>">
                            <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">eliminar</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

    <?php elseif ($tab === 'rules'): ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4">
            <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
                <div>
                    <h3 class="font-display font-bold text-primary text-sm">Reglas de automatización</h3>
                    <p class="text-[12px] text-secondary mt-0.5">
                        Crea condiciones como “si un prospecto pasa N días sin movimiento en etapa X → mover a Seguimiento / etiquetar / alertarme”.
                        El motor las evalúa al pulsar “Ejecutar ahora” o desde el cron del CRM (<code class="bg-neutral px-1 py-0.5 rounded">router.php?view=gpc_config&amp;action=rules_run&amp;cron=1</code>).
                    </p>
                </div>
                <form hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'rules_run'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>" data-motion-pop="1">
                        <i data-lucide="play" class="w-3.5 h-3.5"></i> Ejecutar ahora
                    </button>
                </form>
            </div>
            <?php
            $kanbanStagesAll = gpc_kanban_stages($pdo, null);
            $tagsAll = gpc_tags($pdo);
            $stagesForJs = json_encode(array_map(fn($s) => ['slug' => $s['slug'], 'name' => $s['name']], $kanbanStagesAll), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
            $tagsForJs   = json_encode(array_map(fn($t) => ['id' => (int)$t['id'], 'name' => $t['name'], 'color' => $t['color']], $tagsAll), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
            ?>
            <script type="application/json" id="gpc-rule-editor-data">{"stages": <?php echo $stagesForJs ?: '[]'; ?>, "tags": <?php echo $tagsForJs ?: '[]'; ?>}</script>
            <div x-data="gpcRuleEditor()" x-init="initFromDom()"
                 class="bg-neutral/30 rounded-lg border border-secondary/15 p-3 space-y-3">
                <form class="gpc-form space-y-3"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'rule_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="conditions_json" :value="JSON.stringify(buildConditions())">
                    <input type="hidden" name="actions_json"    :value="JSON.stringify(buildActions())">

                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre de la regla</label>
                        <input type="text" name="name" required x-model="name"
                               placeholder="Ej. Sin movimiento 7d en primer contacto"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-0.5">
                    </div>

                    <!-- ── CONDICIONES ─────────────────────────────────── -->
                    <fieldset class="border border-secondary/15 rounded-md p-3">
                        <legend class="text-[10px] label-mono text-secondary uppercase px-1">Cuando se cumpla TODO esto</legend>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2 text-[12px]">
                            <label class="space-y-0.5">
                                <span class="text-secondary">Sección</span>
                                <select x-model="cond.section" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                    <option value="">— Cualquiera —</option>
                                    <?php foreach (gpc_section_catalog() as $code => $meta): ?>
                                        <option value="<?php echo s($code); ?>"><?php echo s($meta['label']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="space-y-0.5">
                                <span class="text-secondary">Etapa Kanban</span>
                                <select x-model="cond.stage_slug" data-core-select
                                        class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                    <option value="">— Cualquiera —</option>
                                    <?php foreach ($kanbanStagesAll as $stRow): ?>
                                        <option value="<?php echo s((string)$stRow['slug']); ?>"><?php echo s((string)$stRow['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="space-y-0.5">
                                <span class="text-secondary">Lead score</span>
                                <select x-model="cond.lead_score" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                    <option value="">— Cualquiera —</option>
                                    <option value="hot">Caliente</option>
                                    <option value="warm">Templado</option>
                                    <option value="cold">Frío</option>
                                </select>
                            </label>
                            <label class="space-y-0.5">
                                <span class="text-secondary">Días sin movimiento</span>
                                <input type="number" x-model.number="cond.days_in_stage" min="0" placeholder="0 = no usar"
                                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                            </label>
                            <label class="space-y-0.5">
                                <span class="text-secondary">Días sin contacto</span>
                                <input type="number" x-model.number="cond.days_inactive" min="0" placeholder="0 = no usar"
                                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                            </label>
                            <label class="space-y-0.5">
                                <span class="text-secondary">Estado (status)</span>
                                <input type="text" x-model="cond.status" placeholder="ej. EN_KANBAN"
                                       class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                            </label>
                        </div>
                    </fieldset>

                    <!-- ── ACCIONES ────────────────────────────────────── -->
                    <fieldset class="border border-secondary/15 rounded-md p-3">
                        <legend class="text-[10px] label-mono text-secondary uppercase px-1">Acciones a aplicar</legend>
                        <template x-for="(act, i) in actions" :key="i">
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-end mb-2 text-[12px]">
                                <label class="md:col-span-3 space-y-0.5">
                                    <span class="text-secondary">Tipo</span>
                                    <select x-model="act.type" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                        <option value="move">Mover a sección</option>
                                        <option value="notify">Notificar</option>
                                        <option value="tag">Añadir etiqueta</option>
                                        <option value="set_lead_score">Cambiar lead score</option>
                                    </select>
                                </label>

                                <!-- move -->
                                <template x-if="act.type === 'move'">
                                    <label class="md:col-span-8 space-y-0.5">
                                        <span class="text-secondary">Sección destino</span>
                                        <select x-model="act.section" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                            <?php foreach (gpc_section_catalog() as $code => $meta): ?>
                                                <option value="<?php echo s($code); ?>"><?php echo s($meta['label']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </template>

                                <!-- notify -->
                                <template x-if="act.type === 'notify'">
                                    <div class="md:col-span-8 grid grid-cols-1 md:grid-cols-3 gap-2">
                                        <input type="text" x-model="act.title" placeholder="Título" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> md:col-span-2">
                                        <select x-model="act.severity" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                            <option value="info">Info</option>
                                            <option value="warning">Aviso</option>
                                            <option value="danger">Crítico</option>
                                        </select>
                                    </div>
                                </template>

                                <!-- tag -->
                                <template x-if="act.type === 'tag'">
                                    <label class="md:col-span-8 space-y-0.5">
                                        <span class="text-secondary">Etiqueta</span>
                                        <select x-model.number="act.tag_id" data-core-select
                                                class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                            <option value="0">— Selecciona —</option>
                                            <?php foreach ($tagsAll as $tRow): ?>
                                                <option value="<?php echo (int)$tRow['id']; ?>"><?php echo s((string)$tRow['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </template>

                                <!-- set_lead_score -->
                                <template x-if="act.type === 'set_lead_score'">
                                    <label class="md:col-span-8 space-y-0.5">
                                        <span class="text-secondary">Score destino</span>
                                        <select x-model="act.score" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                                            <option value="hot">Caliente</option>
                                            <option value="warm">Templado</option>
                                            <option value="cold">Frío</option>
                                        </select>
                                    </label>
                                </template>

                                <button type="button" @click="actions.splice(i, 1)"
                                        class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> md:col-span-1" aria-label="Eliminar acción">
                                    ×
                                </button>
                            </div>
                        </template>
                        <button type="button" @click="actions.push({type:'move', section:'FOLLOWUP'})"
                                class="px-2.5 py-1 rounded-md border border-tertiary/30 bg-tertiary/5 text-tertiary text-[11px]">
                            + añadir acción
                        </button>
                    </fieldset>

                    <div class="flex items-center justify-between">
                        <details class="text-[10px] text-secondary">
                            <summary class="cursor-pointer">Ver JSON generado</summary>
                            <div class="mt-1 font-mono bg-white/60 p-2 rounded">
                                <p>cond = <span x-text="JSON.stringify(buildConditions())"></span></p>
                                <p>acts = <span x-text="JSON.stringify(buildActions())"></span></p>
                            </div>
                        </details>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">
                            Guardar regla
                        </button>
                    </div>
                </form>
            </div>

            <script data-fragment-script="gpc-rule-editor">
            (function(){
                if (window.__gpcRuleEditorInit) return; window.__gpcRuleEditorInit = true;
                const factory = () => ({
                    name: '',
                    stages: [],
                    tags: [],
                    cond: { section:'', stage_slug:'', lead_score:'', days_in_stage:0, days_inactive:0, status:'' },
                    actions: [{ type:'move', section:'FOLLOWUP' }],
                    init(stages, tags) { this.stages = stages || []; this.tags = tags || []; },
                    initFromDom() {
                        try {
                            const el = document.getElementById('gpc-rule-editor-data');
                            if (el && el.textContent) {
                                const d = JSON.parse(el.textContent);
                                this.stages = Array.isArray(d.stages) ? d.stages : [];
                                this.tags   = Array.isArray(d.tags)   ? d.tags   : [];
                            }
                        } catch (e) { /* mantener defaults */ }
                    },
                    buildConditions() {
                        const c = {};
                        if (this.cond.section)       c.section       = this.cond.section;
                        if (this.cond.stage_slug)    c.stage_slug    = this.cond.stage_slug;
                        if (this.cond.lead_score)    c.lead_score    = this.cond.lead_score;
                        if (+this.cond.days_in_stage > 0) c.days_in_stage = +this.cond.days_in_stage;
                        if (+this.cond.days_inactive > 0) c.days_inactive = +this.cond.days_inactive;
                        if (this.cond.status)        c.status        = this.cond.status;
                        return c;
                    },
                    buildActions() {
                        return this.actions
                            .filter(a => a && a.type)
                            .map(a => {
                                if (a.type === 'move') return { type:'move', section: a.section || 'FOLLOWUP' };
                                if (a.type === 'notify') return { type:'notify', title: a.title || 'Regla disparada', severity: a.severity || 'info' };
                                if (a.type === 'tag') return { type:'tag', tag_id: +(a.tag_id || 0) };
                                if (a.type === 'set_lead_score') return { type:'set_lead_score', score: a.score || 'warm' };
                                return null;
                            }).filter(Boolean);
                    },
                });
                window.gpcRuleEditor = factory;
                window.crmAlpineFactory('gpcRuleEditor', factory);
            })();
            </script>
            <div class="mt-3 divide-y divide-secondary/10" data-auto-animate="1">
                <?php if (!$rules): ?><p class="text-[12px] text-secondary py-3">No hay reglas configuradas.</p><?php endif; ?>
                <?php foreach ($rules as $r): ?>
                    <div class="py-2 grid grid-cols-12 gap-2 items-center text-[12px]">
                        <strong class="col-span-3"><?php echo s((string)$r['name']); ?></strong>
                        <code class="col-span-4 text-[10px] text-primary"><?php echo s((string)$r['conditions_json']); ?></code>
                        <code data-ds-accent="success" data-ds-accent-role="text" class="col-span-3 text-[10px]"><?php echo s((string)$r['actions_json']); ?></code>
                        <span class="col-span-1 text-[10px]"><?php echo (int)$r['enabled'] ? 'ON' : 'OFF'; ?></span>
                        <form class="col-span-1 text-right gpc-form" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'rule_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar regla?">
                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                            <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">eliminar</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

    <?php elseif ($tab === 'scoring'): ?>
        <?php
        $scoreRules = [];
        try { $scoreRules = $pdo->query("SELECT id, name, event_type, days_window, min_count, points, enabled FROM mod_gpc_score_rules ORDER BY points DESC, id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
        $eventTypesAvail = [];
        try { $eventTypesAvail = $pdo->query("SELECT DISTINCT event_type FROM mod_gpc_history ORDER BY event_type")->fetchAll(PDO::FETCH_COLUMN) ?: []; } catch (Throwable $e) {}
        ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 class="font-display font-bold text-primary text-sm">Reglas de lead scoring</h3>
                    <p class="text-[12px] text-secondary mt-0.5">
                        Cada regla suma o resta puntos según cuántas veces ocurra un tipo de evento en una ventana de N días.
                        Mapeo final: <span data-ds-accent="danger" data-ds-accent-role="text" class="font-bold">≥15 hot</span> · <span data-ds-accent="warning" data-ds-accent-role="text" class="font-bold">≥5 warm</span> · resto cold.
                    </p>
                </div>
                <form hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'score_recompute'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Recalcular todos
                    </button>
                </form>
            </div>

            <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-2 border-t border-secondary/10 pt-3"
                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'score_rule_save'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <input type="text" name="name" required placeholder="Nombre de la regla"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-4">
                <select name="event_type" required data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> md:col-span-3">
                    <option value="">— Tipo de evento —</option>
                    <?php foreach ($eventTypesAvail as $et): ?>
                        <option value="<?php echo s((string)$et); ?>"><?php echo s((string)$et); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="days_window" min="1" value="30" title="Ventana en días"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-2">
                <input type="number" name="min_count" min="1" value="1" title="Mínimo de ocurrencias"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-1">
                <input type="number" name="points" value="5" title="Puntos (positivos o negativos)"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-1">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md', true), ENT_QUOTES) ?> md:col-span-1" aria-label="Añadir regla">+</button>
            </form>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden" data-auto-animate="1">
            <table class="w-full text-[12px]">
                <thead class="bg-neutral/60 text-[10px] label-mono text-secondary uppercase">
                    <tr>
                        <th class="text-left px-3 py-2">Nombre</th>
                        <th class="text-left px-3 py-2">Evento</th>
                        <th class="text-left px-3 py-2">Ventana</th>
                        <th class="text-left px-3 py-2">≥ N</th>
                        <th class="text-left px-3 py-2">Puntos</th>
                        <th class="text-right px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (!$scoreRules): ?>
                        <tr><td colspan="6" class="px-3 py-6 text-center text-secondary">Sin reglas configuradas.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($scoreRules as $sr):
                        $tone = ((int)$sr['points'] >= 0) ? 'success' : 'danger';
                    ?>
                        <tr>
                            <td class="px-3 py-2 font-semibold text-primary"><?php echo s((string)$sr['name']); ?></td>
                            <td class="px-3 py-2 font-mono text-[11px]"><?php echo s((string)$sr['event_type']); ?></td>
                            <td class="px-3 py-2"><?php echo (int)$sr['days_window']; ?> días</td>
                            <td class="px-3 py-2"><?php echo (int)$sr['min_count']; ?></td>
                            <td class="px-3 py-2 font-bold" data-ds-accent="<?php echo $tone; ?>" data-ds-accent-role="value"><?php echo (((int)$sr['points']) > 0 ? '+' : '') . (int)$sr['points']; ?></td>
                            <td class="px-3 py-2 text-right">
                                <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'score_rule_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar regla?">
                                    <input type="hidden" name="id" value="<?php echo (int)$sr['id']; ?>">
                                    <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Eliminar regla">×</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

    <?php elseif ($tab === 'products'): ?>
        <?php $products = gpc_products_all($pdo); ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <div>
                <h3 class="font-display font-bold text-primary text-sm">Catálogo de productos / servicios</h3>
                <p class="text-[12px] text-secondary mt-0.5">
                    Crea aquí los productos o servicios que vendes a tus prospectos. En la ficha del prospecto podrás asignar productos con cantidad, precio y descuento para luego generar presupuesto PDF.
                </p>
            </div>
            <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-2"
                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'product_save'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <input type="text" name="name" required placeholder="Nombre"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-4">
                <input type="text" name="sku" placeholder="SKU"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'block', 'mono'), ENT_QUOTES) ?> md:col-span-2">
                <input type="text" name="category" placeholder="Categoría"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-2">
                <input type="number" name="price" step="0.01" min="0" value="0" required title="Precio base"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-2">
                <select name="currency" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> md:col-span-1">
                    <option value="EUR">EUR</option>
                    <option value="USD">USD</option>
                    <option value="GBP">GBP</option>
                </select>
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md', true), ENT_QUOTES) ?> md:col-span-1" aria-label="Añadir producto">+</button>
                <textarea name="description" rows="2" placeholder="Descripción (opcional)"
                          class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> md:col-span-12"></textarea>
            </form>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden" data-auto-animate="1">
            <table class="w-full text-[12px]">
                <thead class="bg-neutral/60 text-[10px] label-mono text-secondary uppercase">
                    <tr><th class="text-left px-3 py-2">Producto</th><th class="text-left px-3 py-2">SKU</th><th class="text-left px-3 py-2">Categoría</th><th class="text-right px-3 py-2">Precio</th><th class="text-right px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (!$products): ?>
                        <tr><td colspan="5" class="px-3 py-6 text-center text-secondary">Sin productos.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($products as $pr): ?>
                        <tr>
                            <td class="px-3 py-2">
                                <p class="font-semibold text-primary"><?php echo s((string)$pr['name']); ?></p>
                                <?php if (!empty($pr['description'])): ?><p class="text-[10px] text-secondary truncate max-w-md"><?php echo s((string)$pr['description']); ?></p><?php endif; ?>
                            </td>
                            <td class="px-3 py-2 font-mono text-[11px] text-secondary"><?php echo s((string)($pr['sku'] ?? '')); ?></td>
                            <td class="px-3 py-2"><?php if (!empty($pr['category'])): ?><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo s((string)$pr['category']); ?></span><?php endif; ?></td>
                            <td class="px-3 py-2 text-right font-bold"><?php echo number_format((float)$pr['price'], 2); ?> <?php echo s((string)$pr['currency']); ?></td>
                            <td class="px-3 py-2 text-right">
                                <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'product_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar producto?">
                                    <input type="hidden" name="id" value="<?php echo (int)$pr['id']; ?>">
                                    <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Eliminar producto">×</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

    <?php elseif ($tab === 'sla'): ?>
        <?php $slaRules = gpc_sla_rules_all($pdo); ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <div>
                <h3 class="font-display font-bold text-primary text-sm">SLAs por sector y sección</h3>
                <p class="text-[12px] text-secondary mt-0.5">
                    Define tiempos máximos de respuesta (horas) desde el último contacto del prospecto.
                    Cada prospecto en la lista muestra un chip de cumplimiento basado en su SLA aplicable.
                    Match: primero <em>sector + sección</em>, fallback a <em>global (sin sector) + sección</em>.
                </p>
            </div>
            <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-2"
                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'sla_rule_save'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <select name="sector_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> md:col-span-4">
                    <option value="0">— Global (todos los sectores) —</option>
                    <?php foreach (gpc_sectors($pdo, false) as $sec): ?>
                        <option value="<?php echo (int)$sec['id']; ?>"><?php echo s((string)$sec['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="section" required data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> md:col-span-3">
                    <option value="">— Sección —</option>
                    <?php foreach (gpc_section_catalog() as $k => $meta): ?>
                        <option value="<?php echo s($k); ?>"><?php echo s($meta['label']); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="max_hours_response" min="1" value="24" required title="Horas máx. respuesta"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-2" placeholder="Resp. (h)">
                <input type="number" name="max_hours_resolve" min="0" placeholder="Resolución (h, opcional)"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-2">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md', true), ENT_QUOTES) ?> md:col-span-1" aria-label="Añadir SLA">+</button>
            </form>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden" data-auto-animate="1">
            <table class="w-full text-[12px]">
                <thead class="bg-neutral/60 text-[10px] label-mono text-secondary uppercase">
                    <tr><th class="text-left px-3 py-2">Sector</th><th class="text-left px-3 py-2">Sección</th><th class="text-left px-3 py-2">Resp. máx.</th><th class="text-left px-3 py-2">Resol. máx.</th><th class="text-right px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (!$slaRules): ?>
                        <tr><td colspan="5" class="px-3 py-6 text-center text-secondary">Sin reglas. Los prospectos no tienen SLA aplicable.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($slaRules as $r): ?>
                        <tr>
                            <td class="px-3 py-2">
                                <?php if (!empty($r['sector_name'])): ?>
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full" style="background-color: <?php echo s((string)$r['color']); ?>"></span>
                                        <?php echo s((string)$r['sector_name']); ?>
                                    </span>
                                <?php else: ?>
                            <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?>">global</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2"><span class="font-mono text-[11px]"><?php echo s((string)$r['section']); ?></span></td>
                            <td class="px-3 py-2"><strong><?php echo (int)$r['max_hours_response']; ?> h</strong></td>
                            <td class="px-3 py-2"><?php echo $r['max_hours_resolve'] ? (int)$r['max_hours_resolve'] . ' h' : '—'; ?></td>
                            <td class="px-3 py-2 text-right">
                                <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'sla_rule_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar SLA?">
                                    <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                    <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Eliminar SLA">×</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

    <?php elseif ($tab === 'permissions'): ?>
        <?php
        $grants = []; $usersAll = gpc_users($pdo);
        try {
            $grants = $pdo->query("SELECT g.user_id, g.sector_id, g.role, u.name AS user_name, s.name AS sector_name, s.color
                                   FROM mod_gpc_sector_grants g
                                   LEFT JOIN users u ON u.id = g.user_id
                                   LEFT JOIN mod_gpc_sectors s ON s.id = g.sector_id
                                   ORDER BY u.name, s.name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <div>
                <h3 class="font-display font-bold text-primary text-sm">Permisos granulares por sector</h3>
                <p class="text-[12px] text-secondary mt-0.5">
                    Cuando un usuario tiene al menos un grant, sólo ve los prospectos de los sectores listados aquí
                    (más los que no tienen sector asignado). Si no tiene ningún grant, ve todo. Esto se aplica a la lista,
                    Tabulator y mapa automáticamente.
                </p>
            </div>
            <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-2"
                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'sector_grant_save'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <select name="user_id" required data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> md:col-span-4">
                    <option value="">— Usuario —</option>
                    <?php foreach ($usersAll as $u): ?>
                        <option value="<?php echo (int)$u['id']; ?>"><?php echo s((string)$u['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="sector_id" required data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> md:col-span-5">
                    <option value="">— Sector —</option>
                    <?php foreach (gpc_sectors($pdo, false) as $sec): ?>
                        <option value="<?php echo (int)$sec['id']; ?>"><?php echo s((string)$sec['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="role" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> md:col-span-2">
                    <option value="view">view</option>
                    <option value="edit" selected>edit</option>
                    <option value="admin">admin</option>
                </select>
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md', true), ENT_QUOTES) ?> md:col-span-1" aria-label="Añadir permiso de sector">+</button>
            </form>
        </section>
        <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden" data-auto-animate="1">
            <table class="w-full text-[12px]">
                <thead class="bg-neutral/60 text-[10px] label-mono text-secondary uppercase">
                    <tr><th class="text-left px-3 py-2">Usuario</th><th class="text-left px-3 py-2">Sector</th><th class="text-left px-3 py-2">Rol</th><th class="text-right px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (!$grants): ?>
                        <tr><td colspan="4" class="px-3 py-6 text-center text-secondary">Sin grants. Todos los usuarios ven todo.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($grants as $g): ?>
                        <tr>
                            <td class="px-3 py-2">
                                <?php echo gpc_render_avatar((int)$g['user_id'], (string)($g['user_name'] ?? '')); ?>
                                <span class="ml-1"><?php echo s((string)($g['user_name'] ?? '#' . $g['user_id'])); ?></span>
                            </td>
                            <td class="px-3 py-2">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full" style="background-color: <?php echo s((string)($g['color'] ?? '#94a3b8')); ?>"></span>
                                    <?php echo s((string)($g['sector_name'] ?? '#' . $g['sector_id'])); ?>
                                </span>
                            </td>
                            <td class="px-3 py-2"><span class="<?= htmlspecialchars(ui_badge_classes('special', 'soft', 'xs'), ENT_QUOTES) ?> font-mono"><?php echo s((string)$g['role']); ?></span></td>
                            <td class="px-3 py-2 text-right">
                                <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'sector_grant_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Retirar permiso?">
                                    <input type="hidden" name="user_id" value="<?php echo (int)$g['user_id']; ?>">
                                    <input type="hidden" name="sector_id" value="<?php echo (int)$g['sector_id']; ?>">
                                    <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Retirar permiso de sector">×</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

    <?php elseif ($tab === 'notifications'): ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <h3 class="font-display font-bold text-primary text-sm">Canal WhatsApp para alertas</h3>
            <p class="text-[12px] text-secondary">El envío automático a un grupo de WhatsApp requiere conectar un endpoint (WhatsApp Business API o bridge). Pega aquí la URL/clave que te facilite tu integrador.</p>
            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="clave" value="whatsapp_group_endpoint">
                <input type="url" name="valor" value="<?php echo s($generalSettings['whatsapp_group_endpoint']); ?>"
                       placeholder="https://api.whatsapp.tuservicio/grupo/xxx" class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?> flex-1">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </form>
            <?php if ($generalSettings['whatsapp_group_endpoint'] !== ''): ?>
                <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'whatsapp_test'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                        <i data-lucide="send" class="w-3.5 h-3.5"></i> Probar envío al canal
                    </button>
                </form>
            <?php endif; ?>
            <p class="text-[11px] text-secondary">
                Contrato del endpoint: el módulo enviará <code>POST application/json</code> con
                <code>{"title","body","prospect_id","kind","severity","sent_at","module"}</code>.
                Cualquier bridge (n8n, Make, función serverless o WhatsApp Business API)
                que acepte ese payload sirve.
            </p>
            <div class="border-t border-secondary/10 pt-3">
                <h3 class="font-display font-bold text-primary text-sm mb-2">Recordatorios escalonados por defecto</h3>
                <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="clave" value="reminders_default_days_before">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Avisar X días antes:</label>
                    <input type="number" name="valor" value="<?php echo s($generalSettings['reminders_default_days_before']); ?>" min="0" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-24">
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
                </form>
            </div>
        </section>

    <?php elseif ($tab === 'webhooks'): ?>
        <?php
        $webhooks = [];
        try { $webhooks = $pdo->query("SELECT id, url, events_json, secret, enabled, last_status, last_at FROM mod_gpc_webhooks ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
        $eventsCatalog = gpc_webhook_events_catalog();

        $queueStats = ['pending' => 0, 'failed' => 0];
        $queueRecent = [];
        try {
            $queueStats['pending'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_webhook_queue WHERE status = 'pending'")->fetchColumn();
            $queueStats['failed']  = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_webhook_queue WHERE status = 'failed'")->fetchColumn();
            $queueRecent = $pdo->query("SELECT q.id, q.event, q.attempts, q.status, q.next_try_at, q.last_response, w.url
                                        FROM mod_gpc_webhook_queue q LEFT JOIN mod_gpc_webhooks w ON w.id = q.webhook_id
                                        ORDER BY q.id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        ?>

        <?php if ($queueStats['pending'] > 0 || $queueStats['failed'] > 0 || $queueRecent): ?>
            <section data-ds-tone="attention" class="rounded-lg p-3">
                <div class="flex items-center justify-between">
                    <div>
                        <p data-ds-accent="warning" data-ds-accent-role="text" class="text-[10px] label-mono uppercase tracking-widest">Cola de reintentos</p>
                        <p data-ds-accent="warning" data-ds-accent-role="text" class="text-[12px] mt-0.5">
                            <strong><?php echo (int)$queueStats['pending']; ?></strong> pendientes ·
                            <strong><?php echo (int)$queueStats['failed']; ?></strong> fallidas tras 5 intentos.
                            Endpoint cron: <code data-ds-accent="warning" data-ds-accent-role="text" class="px-1 rounded text-[10px]">router.php?view=gpc_config&amp;action=webhook_retry_queue&amp;cron=1</code>
                        </p>
                    </div>
                    <form hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'webhook_retry_queue'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                        <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Procesar ahora
                        </button>
                    </form>
                </div>
                <?php if ($queueRecent): ?>
                    <div class="mt-2 space-y-1 text-[11px]">
                        <?php foreach ($queueRecent as $q):
                            $sTone = match ($q['status']) {
                                'sent'    => 'success',
                                'failed'  => 'danger',
                                default   => 'warning',
                            };
                        ?>
                            <div class="flex items-center gap-2 px-2 py-1 rounded bg-surface/70 border border-secondary/15">
                                <span class="font-mono w-32 truncate"><?php echo s((string)$q['event']); ?></span>
                                <span data-ds-accent="<?php echo $sTone; ?>" data-ds-accent-role="text" class="<?php echo $q['status'] === 'failed' ? 'font-bold' : ''; ?>"><?php echo s((string)$q['status']); ?></span>
                                <span class="text-secondary">attempts: <?php echo (int)$q['attempts']; ?></span>
                                <?php if (!empty($q['next_try_at'])): ?><span class="text-secondary">próx.: <?php echo s((string)$q['next_try_at']); ?></span><?php endif; ?>
                                <span class="ml-auto text-secondary truncate max-w-xs"><?php echo s((string)$q['url']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <div>
                <h3 class="font-display font-bold text-primary text-sm">Nuevo webhook saliente</h3>
                <p class="text-[12px] text-secondary mt-0.5">
                    Cuando ocurra alguno de los eventos seleccionados, el módulo enviará un <code>POST application/json</code>
                    a tu URL con la firma <code>X-Gpc-Signature: sha256=&lt;hmac&gt;</code> (si configuras secret).
                </p>
            </div>
            <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-2"
                  hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'webhook_save'])); ?>"
                  hx-target="#main-content" hx-swap="innerHTML">
                <input type="url" name="url" required placeholder="https://tu-endpoint.com/hook"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> md:col-span-6">
                <input type="text" name="secret" placeholder="Secret HMAC (opcional)"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'block', 'mono'), ENT_QUOTES) ?> md:col-span-4">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> md:col-span-2">Registrar</button>
                <div class="md:col-span-12 grid grid-cols-2 md:grid-cols-3 gap-1 mt-1">
                    <?php foreach ($eventsCatalog as $ev => $label): ?>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
                            <input type="checkbox" name="events[]" value="<?php echo s($ev); ?>" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">
                            <span class="font-mono"><?php echo s($ev); ?></span>
                            <span class="text-secondary">· <?php echo s($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </form>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden" data-auto-animate="1">
            <?php if (!$webhooks): ?>
                <p class="text-[12px] text-secondary text-center py-4">Aún no hay webhooks configurados.</p>
            <?php endif; ?>
            <?php foreach ($webhooks as $w):
                $evList = json_decode((string)$w['events_json'], true) ?: [];
                $statusTone = match (true) {
                    str_starts_with((string)($w['last_status'] ?? ''), 'http_2') => 'success',
                    str_starts_with((string)($w['last_status'] ?? ''), 'http_4') ||
                    str_starts_with((string)($w['last_status'] ?? ''), 'http_5') => 'danger',
                    $w['last_status'] === 'sent' => 'info',
                    default => 'neutral',
                };
            ?>
                <article class="px-3 py-2 border-b border-secondary/10 flex flex-wrap items-center gap-2 text-[12px]">
                    <div class="min-w-0 flex-1">
                        <p class="font-mono text-primary truncate"><?php echo s((string)$w['url']); ?></p>
                        <div class="flex flex-wrap gap-1 mt-1">
                            <?php foreach ($evList as $ev): ?>
                                <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?> font-mono"><?php echo s($ev); ?></span>
                            <?php endforeach; ?>
                            <?php if (!empty($w['secret'])): ?>
                                <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>">HMAC</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="<?= htmlspecialchars(ui_badge_classes($statusTone, 'soft', 'xs'), ENT_QUOTES) ?>">
                        <?php echo s((string)($w['last_status'] ?? 'sin disparar')); ?>
                    </span>
                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'webhook_test'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                        <input type="hidden" name="id" value="<?php echo (int)$w['id']; ?>">
                        <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Probar</button>
                    </form>
                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'webhook_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar webhook?">
                        <input type="hidden" name="id" value="<?php echo (int)$w['id']; ?>">
                        <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" aria-label="Eliminar webhook">×</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </section>

    <?php elseif ($tab === 'integrations'): ?>
        <?php
        $crmProv = (string)gpc_get_setting($pdo, 'crm_export_provider', 'none');
        $crmTok  = (string)gpc_get_setting($pdo, 'crm_export_token', '');
        $crmEnd  = (string)gpc_get_setting($pdo, 'crm_export_endpoint', '');
        $crmDom  = (string)gpc_get_setting($pdo, 'crm_export_pipedrive_domain', '');
        ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <div>
                <h3 class="font-display font-bold text-primary text-sm">CRM externo · exportación de prospectos</h3>
                <p class="text-[12px] text-secondary mt-0.5">
                    Cuando se exporta un prospecto desde su ficha, el módulo envía sus datos al CRM seleccionado.
                    El ID externo y el código HTTP quedan registrados en el historial.
                </p>
            </div>
            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="clave" value="crm_export_provider">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Proveedor</label>
                <select name="valor" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                    <?php foreach (gpc_crm_providers_catalog() as $pid => $pname): ?>
                        <option value="<?php echo s($pid); ?>" <?php echo $crmProv === $pid ? 'selected' : ''; ?>><?php echo s($pname); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </form>

            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="clave" value="crm_export_token">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Token / API key</label>
                <input type="text" name="valor" value="<?php echo s($crmTok); ?>" placeholder="Bearer o api_token"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto', 'mono'), ENT_QUOTES) ?> flex-1">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </form>

            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="clave" value="crm_export_pipedrive_domain">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Pipedrive · subdominio</label>
                <input type="text" name="valor" value="<?php echo s($crmDom); ?>" placeholder="micompany (de micompany.pipedrive.com)"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?> flex-1">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </form>

            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="clave" value="crm_export_endpoint">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Custom · endpoint URL</label>
                <input type="url" name="valor" value="<?php echo s($crmEnd); ?>" placeholder="https://tu-crm.example.com/contacts"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?> flex-1">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </form>

            <details class="text-[11px] text-secondary">
                <summary class="cursor-pointer">Mapeo de campos</summary>
                <pre class="bg-neutral mt-1 p-2 rounded text-[10px] font-mono text-primary">HubSpot:   { properties: { firstname, lastname, email, phone, company, address, state, industry, lifecyclestage:"lead" } }
Pipedrive: { name, email[], phone[], org_name }
Custom:    { source, prospect_id, contact: { ... todos los campos ... } }</pre>
            </details>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <div>
                <h3 class="font-display font-bold text-primary text-sm">ETL bidireccional · Pull + Webhook entrante</h3>
                <p class="text-[12px] text-secondary mt-0.5">
                    Configura un token para que tu CRM externo te avise por webhook cuando un contacto cambie.
                    Endpoint público: <code class="bg-neutral px-1 rounded">router.php?public=crm/inbound</code> (POST JSON,
                    header <code>X-Gpc-Inbound-Token</code>).
                </p>
            </div>
            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="clave" value="crm_inbound_token">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Token entrante</label>
                <input type="text" name="valor" value="<?php echo s((string)gpc_get_setting($pdo, 'crm_inbound_token', '')); ?>" placeholder="Cadena secreta compartida con tu CRM"
                       class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto', 'mono'), ENT_QUOTES) ?> flex-1">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </form>
            <form class="gpc-form" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'crm_pull'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i> Hacer pull ahora (custom)
                </button>
            </form>
            <div class="border-t border-secondary/10 pt-3 mt-3">
                <h4 class="font-display font-bold text-primary text-sm">OAuth 2.0 (HubSpot / Pipedrive)</h4>
                <p class="text-[12px] text-secondary mt-0.5">
                    Configura client_id y client_secret de tu app OAuth en el provider, y un redirect URI público que apunte a
                    <code class="bg-neutral px-1 rounded">router.php?public=oauth/callback&amp;provider=hubspot</code>.
                    Después pulsa "Conectar" para iniciar el flujo authorize.
                </p>
                <form class="gpc-form flex items-center gap-2 mt-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="clave" value="crm_oauth_redirect_uri">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Redirect URI</label>
                    <input type="url" name="valor" value="<?php echo s((string)gpc_get_setting($pdo, 'crm_oauth_redirect_uri', '')); ?>" placeholder="https://tu-host/router.php?public=oauth/callback&amp;provider=hubspot"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md', 'auto'), ENT_QUOTES) ?> flex-1">
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
                </form>

                <?php foreach (['hubspot' => 'HubSpot', 'pipedrive' => 'Pipedrive'] as $prov => $label):
                    $status = gpc_oauth_status($pdo, $prov);
                    $cid = (string)gpc_get_setting($pdo, "crm_oauth_{$prov}_client_id", '');
                    $cse = (string)gpc_get_setting($pdo, "crm_oauth_{$prov}_client_secret", '');
                ?>
                    <details class="mt-2 bg-neutral/30 rounded-md border border-secondary/15">
                        <summary class="cursor-pointer px-2.5 py-1.5 text-[12px] flex items-center gap-2">
                            <strong><?php echo s($label); ?></strong>
                            <?php if ($status['connected'] && !$status['expired']): ?>
                                <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'xs'), ENT_QUOTES) ?>">conectado</span>
                                <span class="text-secondary text-[10px]">expira en <?php echo (int)floor($status['remaining'] / 3600); ?>h</span>
                            <?php elseif ($status['connected'] && $status['expired']): ?>
                                <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>">token caducado</span>
                            <?php else: ?>
                                <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>">desconectado</span>
                            <?php endif; ?>
                        </summary>
                        <div class="p-2.5 space-y-2 text-[12px]">
                            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                <input type="hidden" name="clave" value="crm_oauth_<?php echo s($prov); ?>_client_id">
                                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-24">client_id</label>
                                <input type="text" name="valor" value="<?php echo s($cid); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> flex-1">
                                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
                            </form>
                            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                <input type="hidden" name="clave" value="crm_oauth_<?php echo s($prov); ?>_client_secret">
                                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-24">client_secret</label>
                                <input type="password" name="valor" value="<?php echo s($cse); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> flex-1">
                                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
                            </form>
                            <button type="button"
                                    @click="
                                        const fd = new FormData(); fd.append('provider', '<?php echo s($prov); ?>');
                                        fetch('router.php?view=gpc_config&action=crm_oauth_start', { method: 'POST', body: fd })
                                          .then(r => r.json()).then(d => { if (d.ok) window.open(d.authorize_url, '_blank'); else alert(d.error || 'Error'); });
                                    "
                                    class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                                <i data-lucide="link" class="w-3.5 h-3.5"></i> Conectar <?php echo s($label); ?>
                            </button>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>

            <details class="text-[11px] text-secondary mt-3">
                <summary class="cursor-pointer">Payload esperado en inbound</summary>
                <pre class="bg-neutral mt-1 p-2 rounded text-[10px] font-mono text-primary">{ "provider": "hubspot|pipedrive|custom",
  "external_id": 123,
  "name": "Lucía García",
  "email": "lucia@x.com",
  "phone": "+34600111222",
  "company": "ACME",
  "sector_slug": "hosteleria",
  "notes": "..." }</pre>
            </details>
        </section>

    <?php elseif ($tab === 'navigation'): ?>
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            <!-- Modo de visualización -->
            <div class="bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm">Estilo del menú superior</h3>
                <p class="text-[12px] text-secondary mt-1 mb-3">Elige cómo se muestran las pestañas del módulo (Prospectos, Archivados, Clientes…).</p>
                <form class="gpc-form space-y-2"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="clave" value="nav_display_mode">
                    <?php foreach ([
                        'both'  => ['Icono y texto',  'Lo más claro: cada pestaña muestra icono + nombre.'],
                        'icons' => ['Solo iconos',    'Menú compacto. Pasa el ratón por encima para ver el nombre.'],
                        'text'  => ['Solo texto',     'Sin iconos, solo el nombre de la sección.'],
                    ] as $val => [$lab, $desc]):
                        $checked = $navDisplayMode === $val;
                    ?>
                        <label <?php echo ui_selected_attribute($checked, 'data'); ?> class="<?= htmlspecialchars(ui_selectable_classes('card'), ENT_QUOTES) ?> flex items-start gap-2 p-2 rounded-md border border-secondary/15 cursor-pointer">
                            <input type="radio" name="valor" value="<?php echo s($val); ?>" <?php echo $checked ? 'checked' : ''; ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?> mt-0.5">
                            <div class="min-w-0">
                                <p class="text-[12px] font-semibold text-primary"><?php echo s($lab); ?></p>
                                <p class="text-[11px] text-secondary"><?php echo s($desc); ?></p>
                            </div>
                        </label>
                    <?php endforeach; ?>
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">Aplicar estilo</button>
                </form>
            </div>

            <!-- Vista por defecto Prospectos -->
            <div class="bg-surface rounded-lg border border-secondary/15 p-4 lg:col-span-2">
                <h3 class="font-display font-bold text-primary text-sm">Vista por defecto de Prospectos</h3>
                <p class="text-[12px] text-secondary mt-1 mb-3">Cómo se abre la sección "Prospectos" cuando entras (cada usuario puede cambiarlo desde el toggle de la propia pantalla, su preferencia se recuerda en el navegador).</p>
                <form class="gpc-form flex items-center gap-2"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="clave" value="kanban_default_view">
                    <label <?php echo ui_selected_attribute($kanbanDefaultView === 'kanban', 'data'); ?> class="<?= htmlspecialchars(ui_selectable_classes('card'), ENT_QUOTES) ?> flex-1 flex items-center gap-2 p-2 rounded-md border border-secondary/15 cursor-pointer">
                        <input type="radio" name="valor" value="kanban" <?php echo $kanbanDefaultView === 'kanban' ? 'checked' : ''; ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">
                        <i data-lucide="columns-3" class="w-4 h-4 text-secondary"></i>
                        <span class="text-[12px] font-semibold text-primary">Kanban</span>
                        <span class="text-[11px] text-secondary">— Tablero con columnas por etapa.</span>
                    </label>
                    <label <?php echo ui_selected_attribute($kanbanDefaultView === 'list', 'data'); ?> class="<?= htmlspecialchars(ui_selectable_classes('card'), ENT_QUOTES) ?> flex-1 flex items-center gap-2 p-2 rounded-md border border-secondary/15 cursor-pointer">
                        <input type="radio" name="valor" value="list" <?php echo $kanbanDefaultView === 'list' ? 'checked' : ''; ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">
                        <i data-lucide="list" class="w-4 h-4 text-secondary"></i>
                        <span class="text-[12px] font-semibold text-primary">Lista</span>
                        <span class="text-[11px] text-secondary">— Tabla compacta por etapa.</span>
                    </label>
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Aplicar</button>
                </form>
            </div>

            <!-- Visibilidad de secciones -->
            <div class="bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm">Secciones visibles</h3>
                <p class="text-[12px] text-secondary mt-1 mb-3">Desactiva las secciones que no usas. Quedan bloqueadas también por URL directa para no interferir con otros módulos.</p>
                <form class="gpc-form space-y-2"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'nav_settings_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <?php foreach (gpc_section_views() as $vid => $meta):
                        $visible = !in_array($vid, $navHidden, true);
                    ?>
                        <label class="flex items-center justify-between gap-2 p-2 rounded-md border border-secondary/15 hover:bg-neutral/40">
                            <span class="inline-flex items-center gap-2 text-[12px] text-primary">
                                <i data-lucide="<?php echo s($meta['icon']); ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-3.5 h-3.5"></i>
                                <?php echo s($meta['label']); ?>
                            </span>
                            <span class="inline-flex items-center gap-2">
                                <input type="checkbox" name="visible[]" value="<?php echo s($vid); ?>" <?php echo $visible ? 'checked' : ''; ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?>">
                                <span class="text-[11px] text-secondary"><?php echo $visible ? 'Visible' : 'Oculta'; ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <p class="text-[11px] text-secondary italic">Dashboard y Configuración siempre permanecen visibles.</p>
                    <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">Guardar visibilidad</button>
                </form>
            </div>
        </section>

    <?php elseif ($tab === 'ai'): ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-2">
            <h3 class="font-display font-bold text-primary text-sm mb-2">Capa IA · interruptores individuales</h3>
            <p class="text-[12px] text-secondary mb-2">Cada función IA se enciende y apaga por separado. Cuando todas están apagadas, el módulo funciona sin llamadas externas.</p>
            <?php foreach ($aiFlags as $key => [$label, $value]): ?>
                <form class="gpc-form flex items-center justify-between gap-3 py-1.5 border-t border-secondary/10"
                      hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML">
                    <input type="hidden" name="clave" value="<?php echo s($key); ?>">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>"><?php echo s($label); ?></label>
                    <div class="flex items-center gap-2">
                        <select name="valor" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                            <option value="1" <?php echo $value==='1'?'selected':''; ?>>Activado</option>
                            <option value="0" <?php echo $value!=='1'?'selected':''; ?>>Desactivado</option>
                        </select>
                        <button class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Aplicar</button>
                    </div>
                </form>
            <?php endforeach; ?>
        </section>

    <?php else: ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <h3 class="font-display font-bold text-primary text-sm">Ajustes generales</h3>
            <form class="gpc-form flex items-center gap-2" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="clave" value="default_phone_prefix">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Prefijo telefónico por defecto:</label>
                <input type="text" name="valor" value="<?php echo s($generalSettings['default_phone_prefix']); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-24">
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </form>
            <div class="border-t border-secondary/10 pt-3 mt-3">
                <h3 class="font-display font-bold text-primary text-sm mb-2">API REST v1</h3>
                <p class="text-[12px] text-secondary mb-2">
                    Base URL: <code class="bg-neutral px-1 py-0.5 rounded">router.php?public=gpc/api/v1/&lt;recurso&gt;</code>
                    · Recursos: <code>prospects</code>, <code>sectors</code>, <code>clients</code>, <code>health</code>.
                    Autenticación: header <code>X-API-Key</code> o query <code>?api_key=</code>.
                </p>
                <div class="flex items-center gap-2">
                    <input type="text" readonly value="<?php echo s($generalSettings['api_key']); ?>"
                           placeholder="(sin generar todavía)"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto', 'mono'), ENT_QUOTES) ?> flex-1"
                           onclick="this.select()">
                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'api_key_regenerate'])); ?>" hx-target="#main-content" hx-swap="innerHTML"
                          hx-confirm="<?php echo $generalSettings['api_key'] === '' ? 'Generar nueva API key?' : 'Regenerar la API key invalidará la actual. ¿Continuar?'; ?>">
                        <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">
                            <i data-lucide="key" class="w-3.5 h-3.5"></i> <?php echo $generalSettings['api_key'] === '' ? 'Generar API key' : 'Regenerar'; ?>
                        </button>
                    </form>
                </div>
                <details class="mt-2 text-[11px] text-secondary">
                    <summary class="cursor-pointer">Ejemplos de uso</summary>
                    <pre class="bg-neutral mt-1 p-2 rounded text-[10px] font-mono text-primary">curl -H "X-API-Key: tu_clave" "https://tu-host/router.php?public=gpc/api/v1/prospects&page=1&size=20"
curl -X POST -H "X-API-Key: tu_clave" -H "Content-Type: application/json" \
     -d '{"name":"Nuevo lead","email":"lead@x.es","sector_id":1}' \
     "https://tu-host/router.php?public=gpc/api/v1/prospects"
curl -X PATCH -H "X-API-Key: tu_clave" -H "Content-Type: application/json" \
     -d '{"lead_score":"hot"}' \
     "https://tu-host/router.php?public=gpc/api/v1/prospects/42"</pre>
                </details>
            </div>
            <form class="gpc-form flex items-center gap-2 mt-3" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'settings_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="clave" value="confetti_on_conversion">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Confetti al convertir prospecto a cliente:</label>
                <select name="valor" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'md', 'auto'), ENT_QUOTES) ?>">
                    <option value="1" <?php echo $generalSettings['confetti_on_conversion']==='1'?'selected':''; ?>>Sí</option>
                    <option value="0" <?php echo $generalSettings['confetti_on_conversion']!=='1'?'selected':''; ?>>No</option>
                </select>
                <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </form>
            <div class="border-t border-secondary/10 pt-3 mt-3">
                <h3 class="font-display font-bold text-primary text-sm mb-1">Mantenimiento y recuperación</h3>
                <p class="text-[12px] text-secondary mb-2">
                    Herramientas de recuperación de datos. El resultado se muestra como mensaje al terminar.
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'prospect_restore_assignments_config', 'tab' => 'general'])); ?>"
                          hx-target="#main-content" hx-swap="innerHTML"
                          hx-confirm="Esta acción busca asignaciones que apuntan a prospectos que ya no existen y recrea una ficha básica de prospecto para cada una, devolviéndolos a 'Mis prospectos'. ¿Continuar?">
                        <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">
                            <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
                            Recuperar prospectos desde asignaciones
                        </button>
                    </form>
                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_config', ['action' => 'prospect_recover_orphans_config', 'tab' => 'general'])); ?>"
                          hx-target="#main-content" hx-swap="innerHTML"
                          hx-confirm="Esta acción busca prospectos huérfanos (p. ej. archivados o desvinculados) y los devuelve a la sección PROSPECTS para que vuelvan a ser visibles. ¿Continuar?">
                        <button class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">
                            <i data-lucide="archive-restore" class="w-3.5 h-3.5"></i>
                            Recuperar prospectos huérfanos
                        </button>
                    </form>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>
<?php echo gpc_enter_to_next_script(); ?>
