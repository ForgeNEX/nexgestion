<?php

require_once dirname(__DIR__, 2) . '/src/Forms/lib.php';
formularios_ensure_schema($pdo);

$id = (int) ($_GET['id'] ?? 0);
$form = $id > 0 ? formularios_get_form($pdo, $id) : null;
$latestVersion = $form ? (formularios_get_latest_version($pdo, (int) $form['id']) ?? null) : null;
$schema = $latestVersion ? (formularios_decode_schema((string) ($latestVersion['schema_json'] ?? '')) ?? []) : formularios_default_contact_template_schema();
$templates = formularios_get_templates($pdo);
$fieldTypes = formularios_field_types();
$staffUsers = formularios_get_staff_users($pdo);
$submissionStatuses = formularios_get_submission_statuses($pdo);
$currentUser = $GLOBALS['current_user'] ?? (function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null);
$formulariosPermissions = formularios_permissions($pdo, is_array($currentUser) ? $currentUser : null);
$isExistingForm = (int) ($form['id'] ?? 0) > 0;
$canManageForms = $formulariosPermissions['manage_view'] || $formulariosPermissions['manage_edit'] || $formulariosPermissions['manage_gestionar'];
$canModifyBuilder = $isExistingForm
    ? ($formulariosPermissions['builder_edit'] || $formulariosPermissions['builder_gestionar'])
    : ($formulariosPermissions['builder_create'] || $formulariosPermissions['builder_gestionar']);
$canPublishBuilder = $formulariosPermissions['builder_gestionar'];
$builderConfig = [
    'formId' => (int) ($form['id'] ?? 0),
    'initialName' => (string) ($form['name'] ?? ''),
    'initialDescription' => (string) ($form['description'] ?? ''),
    'initialSchema' => $schema,
    'canModify' => $canModifyBuilder,
    'canPublish' => $canPublishBuilder,
    'fieldTypes' => $fieldTypes,
    'automationRule' => is_array($form['automation_rule'] ?? null) ? $form['automation_rule'] : formularios_default_automation_rule(),
    'staffUsers' => array_map(static function (array $user): array {
        return [
            'id' => (int) ($user['id'] ?? 0),
            'name' => (string) ($user['name'] ?? ''),
        ];
    }, $staffUsers),
    'submissionStatuses' => array_values(array_map(static function (array $status): array {
        return [
            'key' => (string) ($status['key'] ?? ''),
            'label' => (string) ($status['label'] ?? ''),
            'color' => (string) ($status['color'] ?? '#0ea5e9'),
            'is_default' => !empty($status['is_default']),
        ];
    }, $submissionStatuses)),
    'templates' => array_map(static function (array $template): array {
        return [
            'id' => (int) ($template['id'] ?? 0),
            'name' => (string) ($template['name'] ?? ''),
            'description' => (string) ($template['description'] ?? ''),
            'schema' => json_decode((string) ($template['schema_json'] ?? '[]'), true) ?: [],
        ];
    }, $templates),
];
?>
<style>
    #formularios-builder-root {
        width: 100%;
        max-width: 100%;
    }

    #formularios-builder-workspace {
        display: grid;
        gap: 1.5rem;
        grid-template-columns: minmax(0, 1fr);
        align-items: start;
    }

    #formularios-builder-canvas,
    #formularios-builder-sidebar,
    #builder-fields-list > div[data-field-card="1"] {
        min-width: 0;
        width: 100%;
    }

    @media (min-width: 1280px) {
        #formularios-builder-workspace {
            grid-template-columns: minmax(0, 1fr) 24rem;
        }
    }
</style>
<div class="space-y-6 w-full max-w-full" id="formularios-builder-root">
    <section class="rounded-2xl border border-slate-200 bg-white p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <p class="label-mono text-[10px] text-secondary uppercase">Editor de formularios</p>
                <h1 class="text-2xl font-bold text-primary" id="builder-form-title"><?php echo s((string) ($form['name'] ?? 'Nuevo formulario')); ?></h1>
                <p class="text-sm text-secondary mt-2">Constructor simple por bloques: añade, elimina, reordena y publica.</p>
                <?php if (!$canModifyBuilder): ?>
                    <p class="mt-3 <?php echo ui_badge_classes('warning', 'soft', 'lg', true); ?>">Modo solo lectura</p>
                <?php endif; ?>
            </div>
            <div class="flex flex-wrap items-center gap-2 justify-end">
                <?php if ($canManageForms): ?>
                <button
                    hx-get="router.php?view=formularios_manage"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=formularios_manage"
                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                >
                    <i data-lucide="list" class="w-4 h-4"></i>Gestionar formularios
                </button>
                <?php endif; ?>
                <?php if ($canModifyBuilder): ?>
                <button type="button" data-action="open-blocks" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                    <i data-lucide="plus-square" class="w-4 h-4"></i>Añadir bloque
                </button>
                <button type="button" data-action="save-draft" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                    <i data-lucide="save" class="w-4 h-4"></i>Guardar borrador
                </button>
                <?php endif; ?>
                <?php if ($canPublishBuilder): ?>
                <button type="button" data-action="save-publish" class="<?php echo ui_button_classes('primary', 'md'); ?>">
                    <i data-lucide="rocket" class="w-4 h-4"></i><span data-role="publish-label">Guardar y publicar</span>
                </button>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div>
                <label class="label-mono text-[10px] text-secondary uppercase" for="builder-name">Nombre del formulario</label>
                <input type="text" id="builder-name" placeholder="Ej. Formulario de contacto" class="mt-2 <?php echo ui_field_classes('text'); ?>" <?php echo $canModifyBuilder ? '' : 'readonly'; ?>>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary uppercase" for="builder-description">Descripción</label>
                <textarea id="builder-description" rows="3" class="mt-2 <?php echo ui_field_classes('textarea'); ?>" <?php echo $canModifyBuilder ? '' : 'readonly'; ?>></textarea>
            </div>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <p class="label-mono text-[10px] text-secondary uppercase">Automatización</p>
                <h2 class="text-lg font-semibold text-primary mt-1">Qué hacer cuando llegue una respuesta</h2>
                <p class="text-sm text-secondary mt-2">Configura relación CRM, estado inicial y responsable por defecto.</p>
            </div>
        </div>
        <div class="mt-5 grid grid-cols-1 xl:grid-cols-2 gap-4">
            <div class="space-y-4">
                <label class="inline-flex items-center gap-3 text-sm text-primary">
                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" id="automation-link-client" <?php echo $canModifyBuilder ? '' : 'disabled'; ?>>
                    <span>Vincular automáticamente si el correo ya existe en clientes</span>
                </label>
                <label class="inline-flex items-center gap-3 text-sm text-primary">
                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" id="automation-link-prospect" <?php echo $canModifyBuilder ? '' : 'disabled'; ?>>
                    <span>Vincular automáticamente si el correo ya existe en prospectos</span>
                </label>
                <label class="inline-flex items-center gap-3 text-sm text-primary">
                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" id="automation-create-prospect" <?php echo $canModifyBuilder ? '' : 'disabled'; ?>>
                    <span>Crear prospecto nuevo si no existe relación previa y hay correo</span>
                </label>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="label-mono text-[10px] text-secondary uppercase" for="automation-default-assignee">Asignado por defecto</label>
                    <select id="automation-default-assignee" class="mt-2 <?php echo ui_field_classes('select'); ?>" <?php echo $canModifyBuilder ? '' : 'disabled'; ?>>
                        <option value="0">Sin asignar</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary uppercase" for="automation-default-status">Estado inicial</label>
                    <select id="automation-default-status" class="mt-2 <?php echo ui_field_classes('select'); ?>" <?php echo $canModifyBuilder ? '' : 'disabled'; ?>>
                        <option value="">Estado por defecto del sistema</option>
                    </select>
                </div>
            </div>
        </div>
    </section>

    <div id="formularios-builder-workspace">
        <div id="formularios-builder-canvas" class="rounded-2xl border border-slate-200 bg-white p-5">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div>
                    <p class="label-mono text-[10px] text-secondary uppercase">Vista previa</p>
                    <h2 class="text-lg font-semibold text-primary">Estructura del formulario</h2>
                </div>
                <div class="flex items-center gap-3">
                    <p class="text-xs text-secondary">Arrastra o usa flechas para reordenar.</p>
                    <?php if ($canModifyBuilder): ?>
                    <button type="button" data-action="open-blocks-inline" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                        <i data-lucide="plus" class="w-4 h-4"></i>Bloques
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="space-y-3" id="builder-fields-list"></div>
        </div>

        <div id="formularios-builder-sidebar" class="rounded-2xl border border-slate-200 bg-white p-5 h-fit">
            <div id="builder-empty-editor" class="text-sm text-secondary">
                Haz clic en un bloque para editar sus propiedades.
            </div>
            <div id="builder-editor" class="space-y-4 hidden">
                <div>
                    <p class="label-mono text-[10px] text-secondary uppercase">Propiedades del bloque</p>
                    <h3 class="text-lg font-semibold text-primary mt-2" id="editor-title">Bloque</h3>
                </div>
                <div data-editor-group="page">
                    <p class="label-mono text-[10px] text-secondary uppercase">Página del asistente</p>
                    <div class="mt-2 flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-3">
                        <div>
                            <p class="text-sm font-semibold text-primary" id="editor-page-number">Página 1</p>
                            <p class="text-xs text-secondary mt-1">Nueva página cada 4 preguntas. Puedes mover este bloque entre pasos.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" id="editor-page-prev" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                                <i data-lucide="chevron-left" class="w-4 h-4"></i>Anterior
                            </button>
                            <button type="button" id="editor-page-next" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                                Siguiente<i data-lucide="chevron-right" class="w-4 h-4"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary uppercase" for="editor-label">Etiqueta</label>
                    <input type="text" id="editor-label" class="mt-2 <?php echo ui_field_classes('text'); ?>" <?php echo $canModifyBuilder ? '' : 'readonly'; ?>>
                </div>
                <div data-editor-group="name">
                    <label class="label-mono text-[10px] text-secondary uppercase" for="editor-name">Nombre técnico</label>
                    <input type="text" id="editor-name" class="mt-2 <?php echo ui_field_classes('text'); ?>" <?php echo $canModifyBuilder ? '' : 'readonly'; ?>>
                </div>
                <div data-editor-group="placeholder">
                    <label class="label-mono text-[10px] text-secondary uppercase" for="editor-placeholder">Texto de ejemplo</label>
                    <input type="text" id="editor-placeholder" class="mt-2 <?php echo ui_field_classes('text'); ?>" <?php echo $canModifyBuilder ? '' : 'readonly'; ?>>
                </div>
                <div data-editor-group="content">
                    <label class="label-mono text-[10px] text-secondary uppercase" for="editor-content">Contenido</label>
                    <textarea rows="5" id="editor-content" class="mt-2 <?php echo ui_field_classes('textarea'); ?>" <?php echo $canModifyBuilder ? '' : 'readonly'; ?>></textarea>
                </div>
                <div data-editor-group="help">
                    <label class="label-mono text-[10px] text-secondary uppercase" for="editor-help">Texto de ayuda</label>
                    <textarea rows="3" id="editor-help" class="mt-2 <?php echo ui_field_classes('textarea'); ?>" <?php echo $canModifyBuilder ? '' : 'readonly'; ?>></textarea>
                </div>
                <div data-editor-group="options">
                    <label class="label-mono text-[10px] text-secondary uppercase" for="editor-options">Opciones</label>
                    <textarea rows="5" id="editor-options" class="mt-2 <?php echo ui_field_classes('textarea'); ?>" <?php echo $canModifyBuilder ? '' : 'readonly'; ?>></textarea>
                    <p class="text-xs text-secondary mt-2">Una opción por línea.</p>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-primary" data-editor-group="required">
                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" id="editor-required" <?php echo $canModifyBuilder ? '' : 'disabled'; ?>>
                    <span>Campo obligatorio</span>
                </label>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="formularios-builder-config"><?php echo json_encode($builderConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
<script>
(function () {
    const root = document.getElementById('formularios-builder-root');
    const configNode = document.getElementById('formularios-builder-config');
    if (!root || !configNode) {
        return;
    }

    const config = JSON.parse(configNode.textContent || '{}');
    const QUESTIONS_PER_PAGE = <?php echo (int) formularios_questions_per_page(); ?>;
    const state = {
        formId: Number(config.formId || 0),
        name: config.initialName || '',
        description: config.initialDescription || '',
        fields: Array.isArray(config.initialSchema) ? clone(config.initialSchema) : [],
        canModify: !!config.canModify,
        canPublish: !!config.canPublish,
        templates: Array.isArray(config.templates) ? config.templates : [],
        fieldTypes: config.fieldTypes || {},
        staffUsers: Array.isArray(config.staffUsers) ? config.staffUsers : [],
        submissionStatuses: Array.isArray(config.submissionStatuses) ? config.submissionStatuses : [],
        automation: Object.assign({
            link_existing_client: true,
            link_existing_prospect: true,
            create_prospect_if_missing: true,
            default_assigned_user_id: 0,
            default_status_key: ''
        }, config.automationRule || {}),
        selectedIndex: Array.isArray(config.initialSchema) && config.initialSchema.length ? 0 : null,
        dragIndex: null,
        saving: false
    };

    const els = {
        title: document.getElementById('builder-form-title'),
        name: document.getElementById('builder-name'),
        description: document.getElementById('builder-description'),
        automationLinkClient: document.getElementById('automation-link-client'),
        automationLinkProspect: document.getElementById('automation-link-prospect'),
        automationCreateProspect: document.getElementById('automation-create-prospect'),
        automationDefaultAssignee: document.getElementById('automation-default-assignee'),
        automationDefaultStatus: document.getElementById('automation-default-status'),
        fieldsList: document.getElementById('builder-fields-list'),
        emptyEditor: document.getElementById('builder-empty-editor'),
        editor: document.getElementById('builder-editor'),
        editorTitle: document.getElementById('editor-title'),
        editorPageNumber: document.getElementById('editor-page-number'),
        editorPagePrev: document.getElementById('editor-page-prev'),
        editorPageNext: document.getElementById('editor-page-next'),
        editorLabel: document.getElementById('editor-label'),
        editorName: document.getElementById('editor-name'),
        editorPlaceholder: document.getElementById('editor-placeholder'),
        editorContent: document.getElementById('editor-content'),
        editorHelp: document.getElementById('editor-help'),
        editorOptions: document.getElementById('editor-options'),
        editorRequired: document.getElementById('editor-required'),
        saveDraft: root.querySelector('[data-action="save-draft"]'),
        savePublish: root.querySelector('[data-action="save-publish"]'),
        openBlocks: root.querySelector('[data-action="open-blocks"]'),
        openBlocksInline: root.querySelector('[data-action="open-blocks-inline"]'),
        publishLabel: root.querySelector('[data-role="publish-label"]'),
        groupPage: root.querySelector('[data-editor-group="page"]'),
        groupName: root.querySelector('[data-editor-group="name"]'),
        groupPlaceholder: root.querySelector('[data-editor-group="placeholder"]'),
        groupContent: root.querySelector('[data-editor-group="content"]'),
        groupHelp: root.querySelector('[data-editor-group="help"]'),
        groupOptions: root.querySelector('[data-editor-group="options"]'),
        groupRequired: root.querySelector('[data-editor-group="required"]')
    };

    bindEvents();
    populateAutomationOptions();
    syncMetaInputs();
    render();

    function canModifyCurrentForm() {
        return !!state.canModify;
    }

    function bindEvents() {
        els.name.addEventListener('input', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            state.name = event.target.value;
        });

        els.description.addEventListener('input', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            state.description = event.target.value;
        });

        els.automationLinkClient.addEventListener('change', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            state.automation.link_existing_client = !!event.target.checked;
        });

        els.automationLinkProspect.addEventListener('change', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            state.automation.link_existing_prospect = !!event.target.checked;
        });

        els.automationCreateProspect.addEventListener('change', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            state.automation.create_prospect_if_missing = !!event.target.checked;
        });

        els.automationDefaultAssignee.addEventListener('change', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            state.automation.default_assigned_user_id = Number(event.target.value || 0);
        });

        els.automationDefaultStatus.addEventListener('change', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            state.automation.default_status_key = String(event.target.value || '');
        });

        if (els.saveDraft) {
            els.saveDraft.addEventListener('click', function () {
                save(false);
            });
        }

        if (els.savePublish) {
            els.savePublish.addEventListener('click', function () {
                save(true);
            });
        }

        if (els.openBlocks) {
            els.openBlocks.addEventListener('click', openBlocksSlideover);
        }

        if (els.openBlocksInline) {
            els.openBlocksInline.addEventListener('click', openBlocksSlideover);
        }

        els.editorLabel.addEventListener('input', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            updateCurrentField('label', event.target.value);
        });

        if (els.editorPagePrev) {
            els.editorPagePrev.addEventListener('click', function () {
                if (!canModifyCurrentForm()) {
                    return;
                }
                shiftCurrentFieldPage(-1);
            });
        }

        if (els.editorPageNext) {
            els.editorPageNext.addEventListener('click', function () {
                if (!canModifyCurrentForm()) {
                    return;
                }
                shiftCurrentFieldPage(1);
            });
        }

        els.editorName.addEventListener('input', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            updateCurrentField('name', event.target.value);
        });

        els.editorPlaceholder.addEventListener('input', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            updateCurrentField('placeholder', event.target.value);
        });

        els.editorContent.addEventListener('input', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            updateCurrentField('content', event.target.value);
        });

        els.editorHelp.addEventListener('input', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            updateCurrentField('help_text', event.target.value);
        });

        els.editorOptions.addEventListener('input', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            updateCurrentField('options', event.target.value.split('\n').map(function (value) {
                return value.trim();
            }).filter(Boolean));
        });

        els.editorRequired.addEventListener('change', function (event) {
            if (!canModifyCurrentForm()) {
                return;
            }
            updateCurrentField('required', !!event.target.checked);
        });
    }

    function clone(value) {
        return JSON.parse(JSON.stringify(value));
    }

    function uid() {
        return 'f_' + Math.random().toString(36).slice(2, 10);
    }

    function currentField() {
        if (state.selectedIndex === null) {
            return null;
        }
        return state.fields[state.selectedIndex] || null;
    }

    function isQuestionField(field) {
        return !!field && ['info', 'divider'].indexOf(field.type) === -1;
    }

    function normalizePageNumbers() {
        const pages = Array.from(new Set(state.fields.map(function (field) {
            return Math.max(1, Number(field.page || 1));
        }))).sort(function (a, b) {
            return a - b;
        });
        const pageMap = new Map();
        pages.forEach(function (page, index) {
            pageMap.set(page, index + 1);
        });
        state.fields.forEach(function (field) {
            field.page = pageMap.get(Math.max(1, Number(field.page || 1))) || 1;
        });
    }

    function ensurePages() {
        const allHavePage = state.fields.every(function (field) {
            return Number(field.page || 0) > 0;
        });

        if (allHavePage) {
            state.fields.forEach(function (field) {
                field.page = Math.max(1, Number(field.page || 1));
            });
            normalizePageNumbers();
            return;
        }

        let page = 1;
        let questionsInPage = 0;
        state.fields.forEach(function (field) {
            field.page = page;
            if (isQuestionField(field)) {
                questionsInPage += 1;
                if (questionsInPage >= QUESTIONS_PER_PAGE) {
                    page += 1;
                    questionsInPage = 0;
                }
            }
        });
        normalizePageNumbers();
    }

    function maxPage() {
        return state.fields.reduce(function (carry, field) {
            return Math.max(carry, Math.max(1, Number(field.page || 1)));
        }, 1);
    }

    function getPageGroups() {
        const groups = new Map();
        state.fields.forEach(function (field, index) {
            const page = Math.max(1, Number(field.page || 1));
            if (!groups.has(page)) {
                groups.set(page, []);
            }
            groups.get(page).push({ field: field, index: index });
        });

        return Array.from(groups.keys()).sort(function (a, b) {
            return a - b;
        }).map(function (page) {
            return {
                page: page,
                items: groups.get(page) || []
            };
        });
    }

    function shiftFieldPage(index, delta) {
        if (!canModifyCurrentForm()) {
            return;
        }
        const field = state.fields[index];
        if (!field) {
            return;
        }
        field.page = Math.max(1, Number(field.page || 1) + delta);
        normalizePageNumbers();
        state.selectedIndex = index;
        render();
    }

    function shiftCurrentFieldPage(delta) {
        if (state.selectedIndex === null) {
            return;
        }
        shiftFieldPage(state.selectedIndex, delta);
    }

    function syncMetaInputs() {
        els.name.value = state.name;
        els.description.value = state.description;
        els.automationLinkClient.checked = !!state.automation.link_existing_client;
        els.automationLinkProspect.checked = !!state.automation.link_existing_prospect;
        els.automationCreateProspect.checked = !!state.automation.create_prospect_if_missing;
        els.automationDefaultAssignee.value = String(Number(state.automation.default_assigned_user_id || 0));
        els.automationDefaultStatus.value = String(state.automation.default_status_key || '');
    }

    function populateAutomationOptions() {
        const assigneeFragment = document.createDocumentFragment();
        state.staffUsers.forEach(function (user) {
            const option = document.createElement('option');
            option.value = String(Number(user.id || 0));
            option.textContent = String(user.name || 'Usuario');
            assigneeFragment.appendChild(option);
        });
        els.automationDefaultAssignee.appendChild(assigneeFragment);

        const statusFragment = document.createDocumentFragment();
        state.submissionStatuses.forEach(function (status) {
            const option = document.createElement('option');
            option.value = String(status.key || '');
            option.textContent = String(status.label || status.key || 'Estado');
            statusFragment.appendChild(option);
        });
        els.automationDefaultStatus.appendChild(statusFragment);
    }

    function openBlocksSlideover() {
        if (!canModifyCurrentForm()) {
            window.alert('No tienes permiso para modificar este formulario.');
            return;
        }
        const node = document.createElement('div');
        node.className = 'space-y-6';

        const templatesSection = document.createElement('section');
        templatesSection.innerHTML = '<div class="mb-3"><p class="label-mono text-[10px] text-secondary uppercase">Plantillas base</p><h4 class="mt-1 text-lg font-semibold text-primary">Empieza con una base</h4></div>';
        const templatesWrap = document.createElement('div');
        templatesWrap.className = 'space-y-2';

        state.templates.forEach(function (template) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'w-full rounded-2xl border border-slate-200 px-4 py-4 text-left hover:bg-slate-50';
            button.innerHTML = '<p class="font-semibold text-primary text-sm">' + escapeHtml(template.name) + '</p><p class="mt-1 text-xs text-secondary">' + escapeHtml(template.description || '') + '</p>';
            button.addEventListener('click', function () {
                if (!window.confirm('Se reemplazará la estructura actual del formulario por la plantilla elegida.')) {
                    return;
                }
                state.fields = clone(template.schema || []);
                ensureFieldIds();
                state.selectedIndex = state.fields.length ? 0 : null;
                render();
                closeSlideover();
            });
            templatesWrap.appendChild(button);
        });

        templatesSection.appendChild(templatesWrap);
        node.appendChild(templatesSection);

        const blocksSection = document.createElement('section');
        blocksSection.innerHTML = '<div class="mb-3"><p class="label-mono text-[10px] text-secondary uppercase">Bloques</p><h4 class="mt-1 text-lg font-semibold text-primary">Añadir campo</h4></div>';
        const blocksWrap = document.createElement('div');
        blocksWrap.className = 'grid grid-cols-1 sm:grid-cols-2 gap-2';

        Object.keys(state.fieldTypes).forEach(function (typeKey) {
            const meta = state.fieldTypes[typeKey] || {};
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'inline-flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-3 text-sm font-medium text-primary hover:bg-slate-50';
            button.innerHTML = '<span class="inline-flex items-center gap-2"><i data-lucide="' + escapeHtml(meta.icon || 'plus') + '" class="w-4 h-4 text-tertiary"></i>' + escapeHtml(meta.label || typeKey) + '</span><i data-lucide="plus" class="w-3.5 h-3.5 text-slate-400"></i>';
            button.addEventListener('click', function () {
                state.fields.push(baseField(typeKey));
                state.selectedIndex = state.fields.length - 1;
                render();
                closeSlideover();
            });
            blocksWrap.appendChild(button);
        });

        blocksSection.appendChild(blocksWrap);
        node.appendChild(blocksSection);

        if (window.CorePines && typeof window.CorePines.openSlideover === 'function') {
            window.CorePines.openSlideover({
                title: 'Añadir bloque',
                node: node
            });
            refreshIcons();
            return;
        }

        window.alert('El componente lateral no está disponible en esta carga.');
    }

    function ensureFieldIds() {
        state.fields = state.fields.map(function (field, index) {
            const next = clone(field || {});
            if (!next.id) {
                next.id = uid();
            }
            if (!next.type) {
                next.type = 'text';
            }
            if (!next.label) {
                next.label = next.type === 'info' ? 'Texto informativo' : (next.type === 'divider' ? 'Separador' : 'Campo ' + (index + 1));
            }
            if (!Object.prototype.hasOwnProperty.call(next, 'required')) {
                next.required = false;
            }
            if (!Array.isArray(next.options)) {
                next.options = [];
            }
            next.name = next.name || '';
            next.placeholder = next.placeholder || '';
            next.help_text = next.help_text || '';
            next.content = next.content || '';
            next.page = Math.max(1, Number(next.page || 0));
            return next;
        });
        ensurePages();
    }

    function baseField(type) {
        return {
            id: uid(),
            type: type,
            label: type === 'info' ? 'Texto informativo' : (type === 'divider' ? 'Separador' : 'Nuevo campo'),
            name: type === 'info' || type === 'divider' ? '' : 'campo_' + (state.fields.length + 1),
            placeholder: '',
            help_text: '',
            content: type === 'info' ? 'Texto libre para dar contexto al invitado.' : '',
            required: false,
            page: currentField() ? Math.max(1, Number(currentField().page || 1)) : maxPage(),
            options: ['select', 'radio', 'checkbox'].indexOf(type) !== -1 ? ['Opcion 1', 'Opcion 2'] : []
        };
    }

    function fieldTypeLabel(type) {
        const meta = state.fieldTypes && state.fieldTypes[type] ? state.fieldTypes[type] : null;
        return meta && meta.label ? String(meta.label) : String(type || 'Bloque');
    }

    function fieldTypeAccentLabel(type) {
        const label = fieldTypeLabel(type);
        return label === 'Email' ? 'Correo electrónico' : label;
    }

    function updateCurrentField(key, value) {
        if (!canModifyCurrentForm()) {
            return;
        }
        const field = currentField();
        if (!field) {
            return;
        }
        field[key] = value;
        render();
    }

    function moveField(index, targetIndex) {
        if (!canModifyCurrentForm()) {
            return;
        }
        if (targetIndex < 0 || targetIndex >= state.fields.length || index === targetIndex) {
            return;
        }
        const item = state.fields.splice(index, 1)[0];
        state.fields.splice(targetIndex, 0, item);
        state.selectedIndex = targetIndex;
        render();
    }

    function removeField(index) {
        if (!canModifyCurrentForm()) {
            return;
        }
        state.fields.splice(index, 1);
        if (!state.fields.length) {
            state.selectedIndex = null;
        } else if (state.selectedIndex !== null && state.selectedIndex >= state.fields.length) {
            state.selectedIndex = state.fields.length - 1;
        }
        render();
    }

    function duplicateField(index) {
        if (!canModifyCurrentForm()) {
            return;
        }
        const copy = clone(state.fields[index]);
        copy.id = uid();
        state.fields.splice(index + 1, 0, copy);
        state.selectedIndex = index + 1;
        render();
    }

    function render() {
        if (els.title) {
            const trimmedName = String(state.name || '').trim();
            els.title.textContent = trimmedName !== '' ? trimmedName : 'Nuevo formulario';
        }
        if (els.name) {
            els.name.value = state.name || '';
        }
        if (els.description) {
            els.description.value = state.description || '';
        }
        ensureFieldIds();
        renderFields();
        renderEditor();
        updateSavingUi();
        refreshIcons();
    }

    function renderFields() {
        els.fieldsList.innerHTML = '';

        if (!state.fields.length) {
            const empty = document.createElement('div');
            empty.className = 'rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-4 py-12 text-center text-secondary';
            empty.textContent = 'Añade bloques para empezar a construir el formulario.';
            els.fieldsList.appendChild(empty);
            return;
        }

        getPageGroups().forEach(function (group) {
            const section = document.createElement('section');
            const questionCount = group.items.filter(function (item) {
                return isQuestionField(item.field);
            }).length;
            section.className = 'rounded-2xl border border-slate-200 bg-slate-50/70 p-3 space-y-3';
            section.innerHTML = '<div class="flex items-center justify-between gap-3 px-1 py-1"><div><p class="label-mono text-[10px] text-secondary uppercase">Página ' + escapeHtml(String(group.page)) + '</p><p class="text-sm font-semibold text-primary mt-1">Paso ' + escapeHtml(String(group.page)) + '</p></div><p class="text-xs text-secondary">' + escapeHtml(String(questionCount)) + ' preguntas</p></div>';

            group.items.forEach(function (entry) {
            const field = entry.field;
            const index = entry.index;
            const card = document.createElement('div');
            card.dataset.fieldCard = '1';
            card.className = 'rounded-2xl border bg-white shadow-xs transition-all ' + (state.selectedIndex === index ? 'border-indigo-400 ring-2 ring-indigo-100 shadow-md' : 'border-slate-200');
            card.draggable = true;
            card.addEventListener('dragstart', function () {
                state.dragIndex = index;
            });
            card.addEventListener('dragover', function (event) {
                event.preventDefault();
            });
            card.addEventListener('drop', function (event) {
                event.preventDefault();
                if (state.dragIndex === null || state.dragIndex === index) {
                    return;
                }
                const moved = state.fields.splice(state.dragIndex, 1)[0];
                state.fields.splice(index, 0, moved);
                state.selectedIndex = index;
                state.dragIndex = null;
                render();
            });
            card.addEventListener('click', function () {
                state.selectedIndex = index;
                render();
            });

            card.innerHTML = '<div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3"><div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><p class="font-semibold text-primary">' + escapeHtml(field.label || 'Sin título') + '</p><span class="<?php echo ui_badge_classes('info', 'soft', 'md', true); ?>">Página ' + escapeHtml(String(field.page || 1)) + '</span></div><p class="text-xs text-secondary mt-1">' + escapeHtml(fieldTypeAccentLabel(field.type || '')) + '</p></div><div class="flex items-center gap-1 shrink-0"><button type="button" class="p-2 rounded-md hover:bg-slate-50" data-action="page-prev" title="Mover a la página anterior"><i data-lucide="panel-left-close" class="w-4 h-4"></i></button><button type="button" class="p-2 rounded-md hover:bg-slate-50" data-action="page-next" title="Mover a la página siguiente"><i data-lucide="panel-right-close" class="w-4 h-4"></i></button><span class="cursor-move <?php echo ui_badge_classes('neutral', 'soft', 'md'); ?>"><i data-lucide="grip-vertical" class="w-3.5 h-3.5"></i></span><button type="button" class="p-2 rounded-md hover:bg-slate-50" data-action="up" title="Subir"><i data-lucide="arrow-up" class="w-4 h-4"></i></button><button type="button" class="p-2 rounded-md hover:bg-slate-50" data-action="down" title="Bajar"><i data-lucide="arrow-down" class="w-4 h-4"></i></button><button type="button" class="p-2 rounded-md hover:bg-slate-50" data-action="duplicate" title="Duplicar"><i data-lucide="copy" class="w-4 h-4"></i></button><button type="button" class="<?php echo ui_button_classes('danger', 'sm', true); ?>" data-action="remove" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button></div></div><div class="px-4 py-4 space-y-3">' + previewHtml(field) + '</div>';

            card.querySelector('[data-action="up"]').addEventListener('click', function (event) {
                event.stopPropagation();
                moveField(index, index - 1);
            });
            card.querySelector('[data-action="page-prev"]').addEventListener('click', function (event) {
                event.stopPropagation();
                shiftFieldPage(index, -1);
            });
            card.querySelector('[data-action="page-next"]').addEventListener('click', function (event) {
                event.stopPropagation();
                shiftFieldPage(index, 1);
            });
            card.querySelector('[data-action="down"]').addEventListener('click', function (event) {
                event.stopPropagation();
                moveField(index, index + 1);
            });
            card.querySelector('[data-action="duplicate"]').addEventListener('click', function (event) {
                event.stopPropagation();
                duplicateField(index);
            });
            card.querySelector('[data-action="remove"]').addEventListener('click', function (event) {
                event.stopPropagation();
                removeField(index);
            });

            section.appendChild(card);
        });
            els.fieldsList.appendChild(section);
        });
    }

    function renderEditor() {
        const field = currentField();
        const isInfo = field && field.type === 'info';
        const isDivider = field && field.type === 'divider';
        const hasOptions = field && ['select', 'radio', 'checkbox'].indexOf(field.type) !== -1;
        const hasPlaceholder = field && ['info', 'divider', 'radio', 'checkbox'].indexOf(field.type) === -1;
        const basicField = field && ['info', 'divider'].indexOf(field.type) === -1;

        if (!field) {
            els.emptyEditor.classList.remove('hidden');
            els.editor.classList.add('hidden');
            return;
        }

        els.emptyEditor.classList.add('hidden');
        els.editor.classList.remove('hidden');
        els.editorTitle.textContent = field.label || 'Bloque';
        els.editorPageNumber.textContent = 'Página ' + String(field.page || 1);
        els.editorPagePrev.disabled = Number(field.page || 1) <= 1;
        els.editorLabel.value = field.label || '';
        els.editorName.value = field.name || '';
        els.editorPlaceholder.value = field.placeholder || '';
        els.editorContent.value = field.content || '';
        els.editorHelp.value = field.help_text || '';
        els.editorOptions.value = Array.isArray(field.options) ? field.options.join('\n') : '';
        els.editorRequired.checked = !!field.required;

        toggleGroup(els.groupPage, true);
        toggleGroup(els.groupName, basicField);
        toggleGroup(els.groupPlaceholder, !!hasPlaceholder);
        toggleGroup(els.groupContent, !!isInfo);
        toggleGroup(els.groupHelp, basicField);
        toggleGroup(els.groupOptions, !!hasOptions);
        toggleGroup(els.groupRequired, basicField);
    }

    function toggleGroup(node, visible) {
        if (!node) {
            return;
        }
        node.classList.toggle('hidden', !visible);
    }

    function previewHtml(field) {
        if (field.type === 'info') {
            return '<div class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">' + escapeHtml(field.content || 'Texto informativo') + '</div>';
        }

        if (field.type === 'divider') {
            return '<div class="space-y-2"><p class="text-sm font-semibold text-primary">' + escapeHtml(field.label || 'Separador') + '</p><div class="h-px bg-slate-200"></div></div>';
        }

        let inputHtml = '';

        if (['text', 'email', 'phone', 'number', 'date'].indexOf(field.type) !== -1) {
            const inputType = field.type === 'phone' ? 'text' : field.type;
            inputHtml = '<input type="' + escapeHtml(inputType) + '" placeholder="' + escapeHtml(field.placeholder || '') + '" class="<?php echo ui_field_classes('text'); ?>" disabled>';
        } else if (field.type === 'textarea') {
            inputHtml = '<textarea rows="3" placeholder="' + escapeHtml(field.placeholder || '') + '" class="<?php echo ui_field_classes('textarea'); ?>" disabled></textarea>';
        } else if (field.type === 'select') {
            inputHtml = '<select class="<?php echo ui_field_classes('select'); ?>" disabled><option>' + escapeHtml(field.placeholder || 'Selecciona una opción') + '</option></select>';
        } else if (field.type === 'radio' || field.type === 'checkbox') {
            const options = Array.isArray(field.options) ? field.options : [];
            inputHtml = '<div class="space-y-2">' + options.map(function (option) {
                return '<label class="inline-flex items-center gap-2 text-sm text-primary"><input class="<?php echo ui_field_classes('choice'); ?>" type="' + escapeHtml(field.type) + '" disabled><span>' + escapeHtml(option) + '</span></label>';
            }).join('') + '</div>';
        }

        return '<div class="space-y-2"><label class="text-sm font-semibold text-primary">' + escapeHtml(field.label || 'Campo') + (field.required ? ' <span class="text-red-500">*</span>' : '') + '</label>' + inputHtml + (field.help_text ? '<p class="text-xs text-secondary">' + escapeHtml(field.help_text) + '</p>' : '') + '</div>';
    }

    function updateSavingUi() {
        const disabled = !!state.saving;
        if (els.saveDraft) {
            els.saveDraft.disabled = disabled || !state.canModify;
        }
        if (els.savePublish) {
            els.savePublish.disabled = disabled || !state.canPublish;
        }
        if (els.openBlocks) {
            els.openBlocks.disabled = disabled || !state.canModify;
        }
        if (els.openBlocksInline) {
            els.openBlocksInline.disabled = disabled || !state.canModify;
        }
        if (els.publishLabel) {
            els.publishLabel.textContent = disabled ? 'Guardando...' : 'Guardar y publicar';
        }
    }

    function formulariosNavigateAfterSave(redirectUrl) {
        const redirect = String(redirectUrl || '').trim();
        if (!redirect) {
            return false;
        }

        const routerRedirect = redirect.replace(/^admin\.php\?/, 'router.php?');
        if (window.CRMSpaces && typeof window.CRMSpaces.navigate === 'function' && window.CRMSpaces.navigate(routerRedirect, redirect)) {
            return true;
        }

        if (window.htmx && typeof window.htmx.ajax === 'function') {
            const navigationSource = document.createElement('a');
            navigationSource.hidden = true;
            navigationSource.href = redirect;
            navigationSource.setAttribute('hx-push-url', redirect);
            document.body.appendChild(navigationSource);

            const cleanup = function () {
                navigationSource.remove();
            };
            const request = window.htmx.ajax('GET', routerRedirect, {
                source: navigationSource,
                target: '#main-content',
                swap: 'innerHTML'
            });
            if (request && typeof request.then === 'function') {
                request.then(cleanup, cleanup);
            } else {
                cleanup();
            }
            return true;
        }

        window.location.href = redirect;
        return true;
    }

    function save(publish) {
        if (state.saving) {
            return;
        }

        if (publish && !state.canPublish) {
            window.alert('No tienes permiso para publicar formularios.');
            return;
        }

        if (!publish && !state.canModify) {
            window.alert('No tienes permiso para editar este formulario.');
            return;
        }

        if (!String(state.name || '').trim()) {
            window.alert('Indica un nombre para el formulario.');
            return;
        }

        if (!state.fields.length) {
            window.alert('Añade al menos un bloque antes de guardar.');
            return;
        }

        state.saving = true;
        updateSavingUi();

        const fd = new FormData();
        fd.append('id', String(state.formId));
        fd.append('name', String(state.name || '').trim());
        fd.append('description', String(state.description || '').trim());
        fd.append('schema_json', JSON.stringify(state.fields));
        fd.append('automation_json', JSON.stringify(state.automation || {}));
        fd.append('publish', publish ? '1' : '0');

        fetch('router.php?view=formularios_builder&action=save_form&ajax=1', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.text();
        }).then(function (text) {
            return parseJsonResponse(text);
        }).then(function (data) {
            state.saving = false;
            updateSavingUi();
            if (data && data.ok) {
                if (formulariosNavigateAfterSave(data.redirect)) {
                    return;
                }
                if (window.CRMSpaces && typeof window.CRMSpaces.reload === 'function' && window.CRMSpaces.reload('router.php?view=formularios_builder')) {
                    return;
                }
                if (typeof window.crmReloadMainContent === 'function' && window.crmReloadMainContent('router.php?view=formularios_builder', 'admin.php?view=formularios_builder')) {
                    return;
                }
                window.location.reload();
                return;
            }
            window.alert((data && (data.msg || data.error)) || 'No se pudo guardar el formulario.');
        }).catch(function () {
            state.saving = false;
            updateSavingUi();
            window.alert('No se pudo guardar el formulario.');
        });
    }

    function refreshIcons() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    }

    function parseJsonResponse(text) {
        const raw = String(text == null ? '' : text).trim();
        if (raw === '') {
            throw new Error('Respuesta vacia.');
        }

        try {
            return JSON.parse(raw);
        } catch (error) {
            const start = raw.indexOf('{');
            const end = raw.lastIndexOf('}');
            if (start !== -1 && end !== -1 && end > start) {
                return JSON.parse(raw.slice(start, end + 1));
            }
            throw error;
        }
    }

    function closeSlideover() {
        if (window.CorePines && typeof window.CorePines.closeSlideover === 'function') {
            window.CorePines.closeSlideover();
        }
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
})();
</script>
