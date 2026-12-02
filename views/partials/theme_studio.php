<?php
declare(strict_types=1);

$selectedStudioRow = null;
foreach ($studio_catalog as $row) {
    if ((string) ($row['slug'] ?? '') === $studio_slug) {
        $selectedStudioRow = $row;
        break;
    }
}

$initialDraft = $studio_slug !== '' ? $theme_studio->draft($studio_slug) : null;
if ($selectedStudioRow === null && is_array($initialDraft)) {
    $selectedStudioRow = [
        'slug' => $studio_slug,
        'name' => (string) ($initialDraft['name'] ?? $studio_slug),
        'description' => (string) ($initialDraft['description'] ?? ''),
        'status' => 'native-v2',
        'has_draft' => true,
        'versions' => count($theme_studio->versions($studio_slug)),
    ];
}

if ($selectedStudioRow === null && $studio_slug !== '' && is_array($studio_source_theme)) {
    $selectedStudioRow = [
        'slug' => $studio_slug,
        'name' => (string) ($studio_source_theme['name'] ?? $studio_slug),
        'description' => (string) ($studio_source_theme['description'] ?? ''),
        'status' => (string) ($studio_source_theme['resolved']['compatibility'] ?? 'legacy') === 'native' ? 'native-v2' : 'legacy',
        'has_draft' => false,
        'versions' => count($theme_studio->versions($studio_slug)),
    ];
}

$studioDraft = $initialDraft;
if (!is_array($studioDraft) && $studio_slug !== '') {
    $studioDraft = $theme_studio->draft($studio_slug);
}
$studioVersions = $studio_slug !== '' ? $theme_studio->versions($studio_slug) : [];
$pathValue = static function (array $source, array $path, string $fallback = ''): string {
    $value = $source;
    foreach ($path as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $fallback;
        }
        $value = $value[$segment];
    }
    return is_scalar($value) ? (string) $value : $fallback;
};

$studioSourceResolved = is_array($studio_source_theme['resolved']['tokens'] ?? null) ? $studio_source_theme['resolved']['tokens'] : [];
$editorDocument = $studioDraft;
if (!is_array($editorDocument) && is_array($studio_source_theme)) {
    $editorDocument = [
        'slug' => (string) ($studio_source_theme['slug'] ?? $studio_slug),
        'name' => (string) ($studio_source_theme['name'] ?? $studio_slug),
        'description' => (string) ($studio_source_theme['description'] ?? ''),
        'extends' => (string) ($studio_source_theme['resolved']['extends'] ?? 'enterprise'),
        'tokens' => $studioSourceResolved,
        'meta' => [
            'legacySource' => (($selectedStudioRow['status'] ?? 'legacy') === 'legacy'),
            'draft' => false,
        ],
    ];
}

$isLegacySource = (bool) (($selectedStudioRow['status'] ?? 'legacy') === 'legacy' && !is_array($studioDraft));
$editorSlug = (string) ($editorDocument['slug'] ?? $studio_slug);
$previewThemeCss = '';
if ($selectedStudioRow !== null && is_array($editorDocument)) {
    $previewTheme = is_array($studioDraft) ? $studioDraft : $studio_source_theme;
    if (!is_array($previewTheme)) {
        $previewTheme = $editorDocument;
    }
    $previewTheme['resolved'] = (new \App\Themes\ThemeResolver())->resolve($previewTheme);
    $previewThemeCss = $theme_manager->compileThemeCss($previewTheme, '[data-theme="studio-preview"]');
}
?>
<?php if ($selectedStudioRow === null || !is_array($editorDocument)): ?>
    <section class="rounded-[1.75rem] border border-secondary/15 bg-surface p-6 md:p-8">
        <p class="label-mono text-[10px] text-tertiary">THEME STUDIO</p>
        <h4 class="mt-2 text-2xl font-display font-bold text-primary">Crea o abre un borrador</h4>
        <p class="mt-2 max-w-2xl text-sm text-secondary">El Studio no muestra un tema por defecto: elige una base para crear una copia editable, o abre <em>Editar en Studio</em> desde el catálogo.</p>
        <form
            data-core-select-engine="native"
            hx-get="router.php"
            hx-target="<?php echo s($temas_hx_target); ?>"
            hx-swap="innerHTML"
            hx-push-url="true"
            class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-end"
        >
            <input type="hidden" name="view" value="configuracion_temas">
            <input type="hidden" name="section" value="studio">
            <label class="min-w-0 flex-1 text-xs text-secondary">Tema base
                <select name="studio_slug" data-core-select data-core-select-search="true" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <option value="">Selecciona un tema</option>
                    <?php foreach ($studio_catalog as $themeRow): ?>
                        <?php $themeSlug = (string) ($themeRow['slug'] ?? ''); ?>
                        <option value="<?php echo s($themeSlug); ?>"><?php echo s((string) ($themeRow['name'] ?? $themeSlug)); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Nuevo tema desde esta base</button>
        </form>
    </section>
<?php else: ?>
    <div class="space-y-5">
        <div class="rounded-[1.75rem] border border-secondary/15 bg-surface p-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h4 class="text-2xl font-display font-bold text-primary"><?php echo s((string) ($selectedStudioRow['name'] ?? $studio_slug)); ?></h4>
                        <span class="<?php echo $isLegacySource ? ui_badge_classes('warning', 'soft', 'md', true) : ui_badge_classes('success', 'soft', 'md', true); ?>">
                            <?php echo $isLegacySource ? 'LEGACY SOURCE' : 'THEME STUDIO'; ?>
                        </span>
                    </div>
                    <p class="mt-1 label-mono text-[9px] text-secondary"><?php echo s($studio_slug); ?></p>
                    <p class="mt-3 text-sm text-secondary">
                        <?php echo $isLegacySource
                            ? 'Estás editando un tema legacy como fuente. El primer guardado creará una copia v2, ocultará este legacy del catálogo y abrirá esa copia para seguir editando.'
                            : 'Estás editando un tema v2. Guardar mantiene el mismo slug; publicar reemplaza su versión publicada y archiva el estado anterior.'; ?>
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        href="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas'])); ?>"
                        hx-get="<?php echo s('router.php?' . http_build_query(['view' => 'configuracion_temas', 'section' => 'catalog'])); ?>"
                        hx-target="<?php echo s($temas_hx_target); ?>"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s('admin.php?' . http_build_query(['view' => 'configuracion', 'section' => 'configuracion_temas'])); ?>"
                        class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                    >Volver al catálogo</a>
                    <?php if ($studio_slug !== $active_slug): ?>
                        <button type="button" data-studio-apply="<?php echo s($studio_slug); ?>" class="rounded-xl border border-tertiary/30 bg-tertiary/10 px-4 py-2 text-xs font-semibold text-tertiary">Aplicar publicado</button>
                    <?php else: ?>
                        <span class="<?php echo ui_badge_classes('emerald', 'soft', 'lg'); ?>">Tema activo</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="rounded-[1.5rem] border border-secondary/15 bg-surface p-3">
            <div class="flex items-center justify-between gap-3 px-1 pb-2">
                <p class="label-mono text-[10px] text-secondary"><?php echo $isLegacySource ? 'PREVIEW EN VIVO DEL TEMA ACTUAL' : 'PREVIEW EN VIVO DEL BORRADOR'; ?></p>
                <span class="label-mono text-[9px] text-secondary">Cambios sin guardar</span>
            </div>
            <style>
                <?php echo $previewThemeCss; ?>
                [data-theme="studio-preview"] { color: var(--ds-semantic-content-primary); background: var(--ds-semantic-surface-canvas); font-family: var(--ds-primitive-typography-body-fontfamily), sans-serif; }
                [data-theme="studio-preview"] .studio-preview-canvas { min-height: 330px; display: grid; grid-template-columns: 170px 1fr; gap: 14px; padding: 14px; background: radial-gradient(circle at 90% 0%, color-mix(in srgb, var(--ds-semantic-action-primary) 18%, transparent), transparent 38%), var(--ds-semantic-surface-canvas); }
                [data-theme="studio-preview"] .studio-preview-nav, [data-theme="studio-preview"] .studio-preview-card { border: 1px solid color-mix(in srgb, var(--ds-semantic-border-default) 26%, transparent); background: var(--ds-semantic-surface-card); border-radius: var(--ds-primitive-rounded-lg); }
                [data-theme="studio-preview"] .studio-preview-nav { padding: 16px; }
                [data-theme="studio-preview"] .studio-preview-brand { font: 800 18px/1 var(--ds-primitive-typography-display-fontfamily), sans-serif; margin-bottom: 24px; }
                [data-theme="studio-preview"] .studio-preview-nav span { display: block; margin-top: 7px; padding: 9px 10px; border-radius: var(--ds-primitive-rounded-md); font-size: 12px; }
                [data-theme="studio-preview"] .studio-preview-nav span:first-of-type { background: var(--ds-semantic-action-primary); color: var(--ds-semantic-content-inverse); }
                [data-theme="studio-preview"] .studio-preview-main { min-width: 0; }
                [data-theme="studio-preview"] .studio-preview-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
                [data-theme="studio-preview"] .studio-preview-kicker { margin: 0 0 5px; color: var(--ds-semantic-content-secondary); font: 700 9px/1 var(--ds-primitive-typography-label-fontfamily), monospace; letter-spacing: .15em; }
                [data-theme="studio-preview"] h6 { margin: 0; font: 800 clamp(24px, 3vw, 40px)/1 var(--ds-primitive-typography-display-fontfamily), sans-serif; }
                [data-theme="studio-preview"] .studio-preview-button { border: 0; border-radius: var(--ds-primitive-rounded-md); background: var(--ds-semantic-action-primary); color: var(--ds-semantic-content-inverse); padding: 11px 15px; font-weight: 700; white-space: nowrap; }
                [data-theme="studio-preview"] .studio-preview-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 18px; }
                [data-theme="studio-preview"] .studio-preview-card { padding: 15px; min-height: 118px; }
                [data-theme="studio-preview"] .studio-preview-card small { color: var(--ds-semantic-content-secondary); }
                [data-theme="studio-preview"] .studio-preview-card strong { display: block; margin-top: 18px; font: 800 28px/1 var(--ds-primitive-typography-display-fontfamily), sans-serif; }
                [data-theme="studio-preview"] .studio-preview-libraries { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 12px; }
                [data-theme="studio-preview"] .studio-preview-library { min-width: 0; overflow: hidden; border: 1px solid var(--ds-semantic-border-default); border-radius: var(--ds-primitive-rounded-md); background: var(--ds-semantic-surface-card); color: var(--ds-semantic-content-primary); }
                [data-theme="studio-preview"] .studio-preview-library-title { padding: 8px 10px; border-bottom: 1px solid var(--ds-semantic-border-subtle); color: var(--ds-semantic-content-secondary); font: 700 9px/1 var(--ds-primitive-typography-label-fontfamily), monospace; letter-spacing: .08em; text-transform: uppercase; }
                [data-theme-library-preview="rich-editor"] .studio-preview-editor-toolbar { display: flex; gap: 5px; padding: 8px 10px; border-bottom: 1px solid var(--ds-component-richeditor-toolbarborder); background: var(--ds-component-richeditor-toolbarbackground); color: var(--ds-component-richeditor-toolbarcontent); }
                [data-theme-library-preview="rich-editor"] .studio-preview-editor-tool { display: grid; width: 22px; height: 22px; place-items: center; border-radius: var(--ds-primitive-rounded-xs); background: var(--ds-component-richeditor-toolhover); color: var(--ds-component-richeditor-toolactive); font-size: 10px; font-weight: 800; }
                [data-theme-library-preview="rich-editor"] .studio-preview-editor-body { min-height: 72px; padding: 11px; background: var(--ds-component-richeditor-background); color: var(--ds-component-richeditor-content); font-size: 11px; line-height: 1.5; }
                [data-theme-library-preview="rich-editor"] .studio-preview-editor-body span { background: var(--ds-component-richeditor-markerbackground); color: var(--ds-component-richeditor-markercontent); }
                [data-theme-library-preview="tag-input"] .studio-preview-tags { display: flex; min-height: 72px; flex-wrap: wrap; align-content: flex-start; gap: 6px; padding: 10px; border-bottom: 1px solid var(--ds-component-taginput-border); background: var(--ds-component-taginput-background); }
                [data-theme-library-preview="tag-input"] .studio-preview-tag { border: 1px solid var(--ds-component-taginput-tagborder); border-radius: var(--ds-component-taginput-tagradius); background: var(--ds-component-taginput-tagbackground); color: var(--ds-component-taginput-tagcontent); padding: 5px 7px; font-size: 10px; font-weight: 650; }
                [data-theme-library-preview="tag-input"] .studio-preview-tag-option { padding: 7px 10px; background: var(--ds-component-taginput-optionselected); color: var(--ds-component-taginput-optionselectedcontent); font-size: 10px; }
                [data-theme-library-preview="calendar"] .studio-preview-calendar { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 3px; padding: 9px; background: var(--ds-component-calendar-background); color: var(--ds-component-calendar-content); }
                [data-theme-library-preview="calendar"] .studio-preview-calendar span { display: grid; min-height: 24px; place-items: center; border-radius: var(--ds-primitive-rounded-xs); color: var(--ds-component-calendar-muted); font-size: 9px; }
                [data-theme-library-preview="calendar"] .studio-preview-calendar .is-today { background: var(--ds-component-calendar-todaybackground); color: var(--ds-component-calendar-content); font-weight: 800; }
                [data-theme-library-preview="calendar"] .studio-preview-calendar .has-event { background: var(--ds-component-calendar-eventbackground); color: var(--ds-component-calendar-eventcontent); font-weight: 800; }
                [data-theme-library-preview="data-grid"] .studio-preview-data-grid { width: 100%; border-collapse: collapse; background: var(--ds-component-datagrid-background); color: var(--ds-component-datagrid-content); font-size: 10px; }
                [data-theme-library-preview="data-grid"] .studio-preview-data-grid th { padding: 8px 9px; background: var(--ds-component-datagrid-headerbackground); color: var(--ds-component-datagrid-headercontent); text-align: left; font: 700 9px/1 var(--ds-primitive-typography-label-fontfamily), monospace; }
                [data-theme-library-preview="data-grid"] .studio-preview-data-grid td { padding: 8px 9px; border-bottom: 1px solid var(--ds-component-datagrid-border); }
                [data-theme-library-preview="data-grid"] .studio-preview-data-grid tr:last-child { background: var(--ds-component-datagrid-rowhover); }
                @media (max-width: 760px) { [data-theme="studio-preview"] .studio-preview-canvas { grid-template-columns: 1fr; } [data-theme="studio-preview"] .studio-preview-nav { display: none; } [data-theme="studio-preview"] .studio-preview-grid, [data-theme="studio-preview"] .studio-preview-libraries { grid-template-columns: 1fr; } [data-theme="studio-preview"] .studio-preview-header { align-items: flex-start; flex-direction: column; } }
            </style>
            <div data-theme="studio-preview" data-theme-preview-canvas="1" data-preset="<?php echo s((string) ($editorDocument['extends'] ?? 'enterprise')); ?>" class="overflow-hidden rounded-xl border border-secondary/15">
                <div class="studio-preview-canvas">
                    <aside class="studio-preview-nav"><div class="studio-preview-brand"><?php echo s((string) ($editorDocument['name'] ?? $studio_slug)); ?></div><span>Resumen</span><span>Clientes</span><span>Operaciones</span></aside>
                    <div class="studio-preview-main">
                        <div class="studio-preview-header"><div><p class="studio-preview-kicker">DESIGN SYSTEM V2</p><h6>Centro de operaciones</h6></div><button type="button" class="studio-preview-button">Nueva oportunidad</button></div>
                        <div class="studio-preview-grid"><article class="studio-preview-card"><small>Pipeline activo</small><strong>€248K</strong></article><article class="studio-preview-card"><small>Conversión</small><strong>34%</strong></article><article class="studio-preview-card"><small>Tareas críticas</small><strong>08</strong></article></div>
                        <div class="studio-preview-libraries" aria-label="Vista previa de librerías integradas">
                            <article class="studio-preview-library" data-theme-library-preview="rich-editor">
                                <div class="studio-preview-library-title">Editor rico</div>
                                <div class="studio-preview-editor-toolbar" aria-hidden="true"><span class="studio-preview-editor-tool">B</span><span class="studio-preview-editor-tool">I</span><span class="studio-preview-editor-tool">L</span></div>
                                <div class="studio-preview-editor-body">Seguimiento comercial con <span>prioridad visible</span> y notas del equipo.</div>
                            </article>
                            <article class="studio-preview-library" data-theme-library-preview="tag-input">
                                <div class="studio-preview-library-title">Etiquetas</div>
                                <div class="studio-preview-tags"><span class="studio-preview-tag">Cliente activo</span><span class="studio-preview-tag">Renovación</span></div>
                                <div class="studio-preview-tag-option">Añadir: Seguimiento</div>
                            </article>
                            <article class="studio-preview-library" data-theme-library-preview="calendar">
                                <div class="studio-preview-library-title">Calendario</div>
                                <div class="studio-preview-calendar" aria-label="Semana de ejemplo"><span>L</span><span>M</span><span>X</span><span>J</span><span>V</span><span>S</span><span>D</span><span>10</span><span>11</span><span class="is-today">12</span><span class="has-event">13</span><span>14</span><span>15</span><span>16</span></div>
                            </article>
                            <article class="studio-preview-library" data-theme-library-preview="data-grid">
                                <div class="studio-preview-library-title">Datos</div>
                                <table class="studio-preview-data-grid"><thead><tr><th>Cuenta</th><th>Estado</th></tr></thead><tbody><tr><td>Atelier Norte</td><td>Activa</td></tr><tr><td>Orbital Systems</td><td>Revisión</td></tr></tbody></table>
                            </article>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <form
            data-core-select-engine="native"
            data-theme-studio-form="1"
            data-studio-legacy-source="<?php echo $isLegacySource ? '1' : '0'; ?>"
            data-studio-source-slug="<?php echo s($studio_slug); ?>"
            hx-post="router.php?view=configuracion_temas&section=studio&studio_slug=<?php echo s($studio_slug); ?>&action=studio_draft_save"
            hx-target="<?php echo s($temas_hx_target); ?>"
            hx-swap="innerHTML"
            class="rounded-[1.5rem] border border-secondary/15 bg-surface p-4 space-y-4"
        >
            <input type="hidden" name="slug" value="<?php echo s($studio_slug); ?>">

            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="label-mono text-[10px] text-tertiary"><?php echo $isLegacySource ? 'Copia editable v2' : 'Borrador / tema v2'; ?></p>
                    <h5 class="mt-1 text-xl font-display font-bold text-primary"><?php echo s((string) ($editorDocument['name'] ?? $studio_slug)); ?></h5>
                </div>
                <div class="flex flex-wrap gap-2">
                    <?php if (!empty($canManageThemesConfig)): ?>
                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md', true); ?>"><?php echo $isLegacySource ? 'Guardar como copia' : 'Guardar'; ?></button>
                        <?php if (!$isLegacySource): ?>
                            <button
                                type="submit"
                                data-studio-publish="1"
                                hx-post="router.php?view=configuracion_temas&section=studio&studio_slug=<?php echo s($studio_slug); ?>&action=studio_publish"
                                class="<?php echo ui_button_classes('primary', 'md'); ?>"
                            >Publicar</button>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="rounded-xl px-4 py-2 text-xs font-semibold <?php echo ui_badge_skin_classes('neutral'); ?>">Solo lectura</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <label class="text-xs text-secondary">Nombre
                    <input name="name" value="<?php echo s((string) ($editorDocument['name'] ?? '')); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="text-xs text-secondary">Preset
                    <select name="preset" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                        <?php foreach (['enterprise', 'editorial', 'soft-saas', 'industrial', 'glass', 'minimal', 'terminal'] as $preset): ?>
                            <option value="<?php echo s($preset); ?>" <?php echo ((string) ($editorDocument['extends'] ?? '') === $preset) ? 'selected' : ''; ?>><?php echo s(ucwords(str_replace('-', ' ', $preset))); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="md:col-span-2 text-xs text-secondary">Descripción
                    <textarea name="description" rows="1" class="mt-1 <?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) ($editorDocument['description'] ?? '')); ?></textarea>
                </label>
            </div>

            <div>
                <p class="label-mono text-[10px] text-secondary mb-2">FOUNDATIONS · COLOR <?php echo crm_config_ui_tooltip('Los seis colores base alimentan superficies, texto, acciones y contraste del tema.'); ?></p>
                <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2">
                    <?php foreach ([
                        'primary' => 'Primary', 'secondary' => 'Secondary', 'tertiary' => 'Action',
                        'neutral' => 'Canvas', 'surface' => 'Surface', 'on_primary' => 'On primary'
                    ] as $key => $label): ?>
                        <?php $value = $pathValue($editorDocument, ['tokens', 'primitive', 'colors', $key], '#000000'); ?>
                        <label class="rounded-lg border border-secondary/10 p-2 text-[10px] text-secondary">
                            <?php echo s($label); ?>
                            <span class="mt-1 flex items-center gap-1">
                                <input type="color" value="<?php echo s($value); ?>" data-theme-color-picker="<?php echo s($key); ?>" class="h-7 w-8">
                                <input name="color_<?php echo s($key); ?>" value="<?php echo s($value); ?>" data-theme-color-value="<?php echo s($key); ?>" class="min-w-0 flex-1 text-[10px] <?php echo ui_field_classes('text', 'sm', 'auto'); ?>">
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <p class="label-mono text-[10px] text-secondary mb-2">ESTADOS <?php echo crm_config_ui_tooltip('Cada estado dispone de texto, superficie y borde para badges, iconos, KPI y feedback.'); ?></p>
                <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-6 gap-2">
                    <?php foreach ([
                        'status_success' => ['Éxito', ['tokens', 'semantic', 'status', 'success'], '#067647'],
                        'status_success_surface' => ['Fondo éxito', ['tokens', 'semantic', 'status', 'success_surface'], '#ECFDF3'],
                        'status_success_border' => ['Borde éxito', ['tokens', 'semantic', 'status', 'success_border'], '#ABEFC6'],
                        'status_warning' => ['Aviso', ['tokens', 'semantic', 'status', 'warning'], '#B54708'],
                        'status_warning_surface' => ['Fondo aviso', ['tokens', 'semantic', 'status', 'warning_surface'], '#FFFAEB'],
                        'status_warning_border' => ['Borde aviso', ['tokens', 'semantic', 'status', 'warning_border'], '#FEDF89'],
                        'status_danger' => ['Error', ['tokens', 'semantic', 'status', 'danger'], '#B42318'],
                        'status_danger_surface' => ['Fondo error', ['tokens', 'semantic', 'status', 'danger_surface'], '#FEF3F2'],
                        'status_danger_border' => ['Borde error', ['tokens', 'semantic', 'status', 'danger_border'], '#FECDCA'],
                        'status_info' => ['Información', ['tokens', 'semantic', 'status', 'info'], '#155EEF'],
                        'status_info_surface' => ['Fondo información', ['tokens', 'semantic', 'status', 'info_surface'], '#EFF8FF'],
                        'status_info_border' => ['Borde información', ['tokens', 'semantic', 'status', 'info_border'], '#B2CCFF'],
                        'status_special' => ['Especial', ['tokens', 'semantic', 'status', 'special'], '#6941C6'],
                        'status_special_surface' => ['Fondo especial', ['tokens', 'semantic', 'status', 'special_surface'], '#F9F5FF'],
                        'status_special_border' => ['Borde especial', ['tokens', 'semantic', 'status', 'special_border'], '#E9D7FE'],
                    ] as $field => [$label, $path, $fallback]): ?>
                        <?php $value = $pathValue($editorDocument, $path, $fallback); ?>
                        <label class="rounded-lg border border-secondary/10 p-2 text-[10px] text-secondary">
                            <?php echo s($label); ?>
                            <span class="mt-1 flex items-center gap-1">
                                <input type="color" value="<?php echo s(preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value) ? $value : (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $fallback) ? $fallback : '#000000')); ?>" data-theme-color-picker="<?php echo s($field); ?>" class="h-7 w-8">
                                <input name="<?php echo s($field); ?>" value="<?php echo s($value); ?>" data-theme-color-value="<?php echo s($field); ?>" class="min-w-0 flex-1 text-[10px] <?php echo ui_field_classes('text', 'sm', 'auto'); ?>">
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <p class="label-mono text-[10px] text-secondary mb-2">VISUALIZACIÓN DE DATOS <?php echo crm_config_ui_tooltip('Paleta compartida por ECharts, rejilla y ejes. Los gráficos pueden sobrescribirla sólo cuando el dato tenga una semántica propia.'); ?></p>
                <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-2">
                    <?php foreach ([
                        'data_series_1' => ['Serie 1', ['tokens', 'semantic', 'data', 'series_1'], '#2563EB'],
                        'data_series_2' => ['Serie 2', ['tokens', 'semantic', 'data', 'series_2'], '#6941C6'],
                        'data_series_3' => ['Serie 3', ['tokens', 'semantic', 'data', 'series_3'], '#067647'],
                        'data_series_4' => ['Serie 4', ['tokens', 'semantic', 'data', 'series_4'], '#B54708'],
                        'data_series_5' => ['Serie 5', ['tokens', 'semantic', 'data', 'series_5'], '#B42318'],
                        'data_grid' => ['Rejilla', ['tokens', 'semantic', 'data', 'grid'], '#E4E7EC'],
                        'data_axis' => ['Ejes', ['tokens', 'semantic', 'data', 'axis'], '#667085'],
                    ] as $field => [$label, $path, $fallback]): ?>
                        <?php $value = $pathValue($editorDocument, $path, $fallback); ?>
                        <label class="rounded-lg border border-secondary/10 p-2 text-[10px] text-secondary">
                            <?php echo s($label); ?>
                            <span class="mt-1 flex items-center gap-1">
                                <input type="color" value="<?php echo s(preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value) ? $value : $fallback); ?>" data-theme-color-picker="<?php echo s($field); ?>" class="h-7 w-8">
                                <input name="<?php echo s($field); ?>" value="<?php echo s($value); ?>" data-theme-color-value="<?php echo s($field); ?>" class="min-w-0 flex-1 text-[10px] <?php echo ui_field_classes('text', 'sm', 'auto'); ?>">
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">TIPOGRAFÍA <?php echo crm_config_ui_tooltip('Familias tipográficas para títulos, texto y etiquetas del sistema.'); ?></p>
                    <?php foreach (['display' => 'Display', 'body' => 'Body', 'label' => 'Label'] as $key => $label): ?>
                        <label class="block text-xs text-secondary mb-1"><?php echo s($label); ?>
                            <input name="font_<?php echo s($key); ?>" value="<?php echo s($pathValue($editorDocument, ['tokens', 'primitive', 'typography', $key, 'fontFamily'])); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                        </label>
                    <?php endforeach; ?>
                </div>
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">RADIOS</p>
                    <?php foreach (['sm', 'md', 'lg', 'xl'] as $key): ?>
                        <label class="block text-xs text-secondary mb-1"><?php echo strtoupper($key); ?>
                            <input name="radius_<?php echo s($key); ?>" value="<?php echo s($pathValue($editorDocument, ['tokens', 'primitive', 'rounded', $key])); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                        </label>
                    <?php endforeach; ?>
                </div>
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">RECIPES <?php echo crm_config_ui_tooltip('Variantes visuales avanzadas para componentes comunes.'); ?></p>
                    <?php foreach (['button', 'card', 'table', 'list', 'detail', 'form', 'overlay', 'density'] as $key): ?>
                        <label class="block text-xs text-secondary mb-1"><?php echo ucfirst($key); ?>
                            <input name="recipe_<?php echo s($key); ?>" value="<?php echo s($pathValue($editorDocument, $key === 'density' ? ['tokens', 'recipes', $key] : ['tokens', 'recipes', $key, 'variant'])); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <p class="label-mono text-[10px] text-secondary mb-2">LAYOUT RECIPES</p>
                <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2">
                    <?php foreach (['shell', 'dashboard', 'form', 'table', 'list', 'detail'] as $key): ?>
                        <label class="text-xs text-secondary"><?php echo ucfirst($key); ?>
                            <input name="layout_<?php echo s($key); ?>" value="<?php echo s($pathValue($editorDocument, $key === 'detail' ? ['tokens', 'layout', $key, 'mode'] : ['tokens', 'layout', $key])); ?>" class="mt-1 <?php echo ui_field_classes('text'); ?>">
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <p class="label-mono text-[10px] text-secondary mb-2">SIDEBAR CLICKUP <?php echo crm_config_ui_tooltip('Colores específicos de la barra lateral compacta.'); ?></p>
                <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-6 gap-2">
                    <?php foreach ([
                        'sidebar_background' => ['Sidebar background', ['tokens', 'component', 'sidebar', 'background'], '#070E1A'],
                        'sidebar_content' => ['Sidebar content', ['tokens', 'component', 'sidebar', 'content'], '#FFFFFF'],
                        'sidebar_icon_color' => ['Iconos monocromos', ['tokens', 'component', 'sidebar', 'iconColor'], '#94A3B8'],
                        'sidebar_animated_icon_background' => ['Fondo iconos animados (transparent = sin fondo)', ['tokens', 'component', 'sidebar', 'animatedIconBackground'], 'transparent'],
                        'sidebar_divider' => ['Sidebar divider', ['tokens', 'component', 'sidebar', 'divider'], '#344054'],
                        'sidebar_button_background' => ['Button background', ['tokens', 'component', 'sidebar', 'buttonBackground'], '#070E1A'],
                        'sidebar_button_content' => ['Button content', ['tokens', 'component', 'sidebar', 'buttonContent'], '#FFFFFF'],
                        'sidebar_button_hover_background' => ['Button hover bg', ['tokens', 'component', 'sidebar', 'buttonHoverBackground'], '#1E293B'],
                        'sidebar_button_hover_content' => ['Button hover text', ['tokens', 'component', 'sidebar', 'buttonHoverContent'], '#FFFFFF'],
                        'sidebar_button_active_background' => ['Button active bg', ['tokens', 'component', 'sidebar', 'buttonActiveBackground'], '#1F2937'],
                        'sidebar_button_active_content' => ['Button active text', ['tokens', 'component', 'sidebar', 'buttonActiveContent'], '#FFFFFF'],
                        'sidebar_active_background' => ['Accent active', ['tokens', 'component', 'sidebar', 'activeBackground'], '#155EEF'],
                        'sidebar_active_content' => ['Accent text', ['tokens', 'component', 'sidebar', 'activeContent'], '#FFFFFF'],
                    ] as $field => [$label, $path, $fallback]): ?>
                        <?php $value = $pathValue($editorDocument, $path, $fallback); ?>
                        <label class="rounded-lg border border-secondary/10 p-2 text-[10px] text-secondary">
                            <?php echo s($label); ?>
                            <span class="mt-1 flex items-center gap-1">
                                <input type="color" value="<?php echo s(preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value) ? $value : $fallback); ?>" data-theme-color-picker="<?php echo s($field); ?>" class="h-7 w-8">
                                <input name="<?php echo s($field); ?>" value="<?php echo s($value); ?>" data-theme-color-value="<?php echo s($field); ?>" class="min-w-0 flex-1 text-[10px] <?php echo ui_field_classes('text', 'sm', 'auto'); ?>">
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <p class="label-mono text-[10px] text-secondary mb-2">PRIMITIVES CORE <?php echo crm_config_ui_tooltip('Ajustes curados para controles, selección y overlays compartidos. No cambian el contrato ni el comportamiento de cada primitive.'); ?></p>
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-3">
                    <?php foreach ([
                        'Controles y selección' => [
                            'input_background' => ['Fondo de campo', ['tokens', 'component', 'input', 'background'], '#FFFFFF'],
                            'input_border' => ['Borde de campo', ['tokens', 'component', 'input', 'border'], '#D0D5DD'],
                            'choice_selected_background' => ['Elección activa', ['tokens', 'component', 'choice', 'selectedBackground'], '#EFF8FF'],
                            'choice_accent' => ['Acento de elección', ['tokens', 'component', 'choice', 'accent'], '#155EEF'],
                            'select_trigger_background' => ['Trigger Select', ['tokens', 'component', 'select', 'triggerBackground'], '#FFFFFF'],
                            'select_menu_background' => ['Menú Select', ['tokens', 'component', 'select', 'menuBackground'], '#FFFFFF'],
                            'select_option_selected' => ['Opción Select activa', ['tokens', 'component', 'select', 'optionSelected'], '#EFF8FF'],
                        ],
                        'Interacción y calendario' => [
                            'tabs_active_background' => ['Tab activa', ['tokens', 'component', 'tabs', 'activeBackground'], '#155EEF'],
                            'menu_hover_background' => ['Menú al pasar', ['tokens', 'component', 'menu', 'hoverBackground'], '#F2F4F7'],
                            'tooltip_trigger_background' => ['Ayuda en reposo', ['tokens', 'component', 'tooltip', 'triggerBackground'], '#EFF8FF'],
                            'datepicker_selected' => ['Fecha seleccionada', ['tokens', 'component', 'datepicker', 'selected'], '#155EEF'],
                            'datepicker_hover' => ['Fecha al pasar', ['tokens', 'component', 'datepicker', 'hover'], '#EFF8FF'],
                        ],
                        'Archivos y overlays' => [
                            'filepond_background' => ['Fondo de archivo', ['tokens', 'component', 'filepond', 'background'], '#F9FAFB'],
                            'filepond_accent' => ['Acento de archivo', ['tokens', 'component', 'filepond', 'accent'], '#155EEF'],
                            'slideover_background' => ['Panel lateral', ['tokens', 'component', 'slideover', 'background'], '#FFFFFF'],
                            'slideover_backdrop' => ['Capa lateral', ['tokens', 'component', 'slideover', 'backdrop'], '#04132C'],
                            'floating_view_background' => ['Vista flotante', ['tokens', 'component', 'floatingView', 'background'], '#FFFFFF'],
                            'floating_view_action_hover' => ['Acción flotante', ['tokens', 'component', 'floatingView', 'actionHover'], '#155EEF'],
                        ],
                        'Librerías integradas' => [
                            'rich_editor_background' => ['Fondo del editor', ['tokens', 'component', 'richEditor', 'background'], '#FFFFFF'],
                            'rich_editor_toolbar_background' => ['Toolbar del editor', ['tokens', 'component', 'richEditor', 'toolbarBackground'], '#F9FAFB'],
                            'tag_input_tag_background' => ['Chip de etiquetas', ['tokens', 'component', 'tagInput', 'tagBackground'], '#EFF8FF'],
                            'tag_input_accent' => ['Acento de etiquetas', ['tokens', 'component', 'tagInput', 'optionSelected'], '#155EEF'],
                            'calendar_today_background' => ['Día actual', ['tokens', 'component', 'calendar', 'todayBackground'], '#EFF8FF'],
                            'calendar_event_background' => ['Evento por defecto', ['tokens', 'component', 'calendar', 'eventBackground'], '#155EEF'],
                            'data_grid_header_background' => ['Cabecera de datos', ['tokens', 'component', 'dataGrid', 'headerBackground'], '#101828'],
                            'data_grid_row_hover' => ['Fila al pasar', ['tokens', 'component', 'dataGrid', 'rowHover'], '#EFF8FF'],
                        ],
                    ] as $group => $fields): ?>
                        <div class="rounded-xl border border-secondary/10 bg-neutral/30 p-3">
                            <p class="label-mono mb-2 text-[9px] text-secondary"><?php echo s($group); ?></p>
                            <div class="grid grid-cols-2 gap-2">
                                <?php foreach ($fields as $field => [$label, $path, $fallback]): ?>
                                    <?php $value = $pathValue($editorDocument, $path, $fallback); ?>
                                    <label class="rounded-lg border border-secondary/10 bg-surface p-2 text-[10px] text-secondary">
                                        <?php echo s($label); ?>
                                        <span class="mt-1 flex items-center gap-1">
                                            <input type="color" value="<?php echo s(preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value) ? $value : $fallback); ?>" data-theme-color-picker="<?php echo s($field); ?>" class="h-7 w-8">
                                            <input name="<?php echo s($field); ?>" value="<?php echo s($value); ?>" data-theme-color-value="<?php echo s($field); ?>" class="min-w-0 flex-1 text-[10px] <?php echo ui_field_classes('text', 'sm', 'auto'); ?>">
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php
            $studioIconPalette = $editorDocument['tokens']['component']['sidebar']['iconPalette'] ?? [];
            $studioIconPalette = is_array($studioIconPalette) ? $studioIconPalette : [];
            foreach (['default', 'dashboard', 'clientes', 'prospectos', 'calendario', 'tareas', 'tickets', 'gestion'] as $paletteKey) {
                if (!array_key_exists($paletteKey, $studioIconPalette)) {
                    $studioIconPalette[$paletteKey] = '';
                }
            }
            ksort($studioIconPalette);
            ?>
            <div>
                <?php $studioIconColorMode = $pathValue($editorDocument, ['tokens', 'component', 'sidebar', 'iconColorMode'], 'monochrome'); ?>
                <label class="mb-3 block max-w-xs text-[10px] text-secondary">
                    Modo de color de iconos
                    <select name="sidebar_icon_color_mode" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                        <option value="monochrome" <?php echo $studioIconColorMode === 'monochrome' ? 'selected' : ''; ?>>Monocromo</option>
                        <option value="palette" <?php echo $studioIconColorMode === 'palette' ? 'selected' : ''; ?>>Paleta por módulo</option>
                    </select>
                </label>
                <p class="label-mono text-[10px] text-secondary mb-2">ACENTOS DE ICONOS <?php echo crm_config_ui_tooltip('Solo se aplican en modo “Paleta por módulo”. “default” cubre módulos externos o entradas sin color específico.'); ?></p>
                <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-2">
                    <?php foreach ($studioIconPalette as $viewId => $paletteValue): ?>
                        <?php
                        $viewId = strtolower(trim((string) $viewId));
                        if ($viewId === '' || preg_match('/^[a-z0-9_\-]+$/', $viewId) !== 1) {
                            continue;
                        }
                        $field = 'sidebar_icon_' . $viewId;
                        $value = is_scalar($paletteValue) ? (string) $paletteValue : '';
                        $fallback = preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value) ? $value : '#64748B';
                        ?>
                        <label class="rounded-lg border border-secondary/10 p-2 text-[10px] text-secondary">
                            <?php echo s($viewId); ?>
                            <span class="mt-1 flex items-center gap-1">
                                <input type="color" value="<?php echo s($fallback); ?>" data-theme-color-picker="<?php echo s($field); ?>" class="h-7 w-8">
                                <input name="<?php echo s($field); ?>" value="<?php echo s($value); ?>" data-theme-color-value="<?php echo s($field); ?>" class="min-w-0 flex-1 text-[10px] <?php echo ui_field_classes('text', 'sm', 'auto'); ?>">
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </form>

        <?php if (!$isLegacySource && !empty($studioVersions)): ?>
            <div class="rounded-[1.75rem] border border-secondary/15 bg-surface p-4">
                <p class="label-mono text-[10px] text-secondary mb-3">HISTORIAL Y ROLLBACK</p>
                <div class="space-y-2">
                    <?php foreach ($studioVersions as $version): ?>
                        <form hx-post="router.php?view=configuracion_temas&section=studio&studio_slug=<?php echo s($studio_slug); ?>&action=studio_rollback" hx-target="<?php echo s($temas_hx_target); ?>" hx-swap="innerHTML" class="flex items-center justify-between gap-3 rounded-xl border border-secondary/10 p-3">
                            <input type="hidden" name="slug" value="<?php echo s($studio_slug); ?>">
                            <input type="hidden" name="version" value="<?php echo s((string) ($version['file'] ?? '')); ?>">
                            <span class="text-xs text-secondary"><?php echo s((string) ($version['date'] ?? '')); ?></span>
                            <?php if (!empty($canManageThemesConfig)): ?>
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Restaurar</button>
                            <?php endif; ?>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<script>
(() => {
    const reloadCurrentAdminView = function () {
        const url = new URL(window.location.href);
        url.searchParams.set('_theme_refresh', String(Date.now()));
        if (window.CoreConfigSpa && typeof window.CoreConfigSpa.reloadCurrentSection === 'function') {
            const studioSlug = url.searchParams.get('studio_slug') || '';
            if (window.CoreConfigSpa.reloadCurrentSection('configuracion_temas', {
                _theme_refresh: url.searchParams.get('_theme_refresh'),
                studio_slug: studioSlug
            })) {
                return;
            }
        }
        // Fallback técnico para páginas servidas sin HTMX.
        window.location.href = url.toString();
    };

    document.querySelectorAll('[data-theme-color-picker]').forEach((picker) => {
        picker.addEventListener('input', () => {
            const key = picker.getAttribute('data-theme-color-picker') || '';
            const input = document.querySelector('[data-theme-color-value="' + key + '"]');
            if (input) input.value = picker.value;
        });
    });

    document.querySelectorAll('[data-studio-apply]').forEach((button) => {
        button.addEventListener('click', async () => {
            const slug = button.getAttribute('data-studio-apply') || '';
            if (!slug) return;
            button.disabled = true;
            button.textContent = 'Aplicando...';
            try {
                const response = await fetch('actions/usuarios/save_setting.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ key: 'theme_slug', value: slug })
                });
                const payload = await response.json();
                if (!response.ok || !payload?.ok) throw new Error(payload?.error || 'No se pudo aplicar.');
                reloadCurrentAdminView();
            } catch (error) {
                button.disabled = false;
                button.textContent = 'Aplicar publicado';
                window.CorePines?.toast?.(error?.message || 'No se pudo aplicar el tema.', 'error');
            }
        });
    });

    const form = document.querySelector('[data-theme-studio-form="1"]');
    const previewCanvas = document.querySelector('[data-theme-preview-canvas="1"]');
    const previewVariableMap = {
        color_primary: ['--ds-primitive-colors-primary', '--ds-semantic-content-primary', '--ds-semantic-action-primary-hover'],
        color_secondary: ['--ds-primitive-colors-secondary', '--ds-semantic-content-secondary'],
        color_tertiary: ['--ds-primitive-colors-tertiary', '--ds-semantic-action-primary', '--ds-semantic-action-focus'],
        color_neutral: ['--ds-primitive-colors-neutral', '--ds-semantic-surface-canvas', '--ds-semantic-surface-sunken'],
        color_surface: ['--ds-primitive-colors-surface', '--ds-semantic-surface-card', '--ds-semantic-surface-elevated'],
        color_on_primary: ['--ds-primitive-colors-on-primary', '--ds-semantic-content-inverse'],
        status_success: ['--ds-semantic-status-success'], status_success_surface: ['--ds-semantic-status-success-surface'],
        status_success_border: ['--ds-semantic-status-success-border'],
        status_warning: ['--ds-semantic-status-warning'], status_warning_surface: ['--ds-semantic-status-warning-surface'],
        status_warning_border: ['--ds-semantic-status-warning-border'],
        status_danger: ['--ds-semantic-status-danger', '--ds-semantic-action-destructive'], status_danger_surface: ['--ds-semantic-status-danger-surface'],
        status_danger_border: ['--ds-semantic-status-danger-border'],
        status_info: ['--ds-semantic-status-info'], status_info_surface: ['--ds-semantic-status-info-surface'],
        status_info_border: ['--ds-semantic-status-info-border'],
        status_special: ['--ds-semantic-status-special'], status_special_surface: ['--ds-semantic-status-special-surface'],
        status_special_border: ['--ds-semantic-status-special-border'],
        data_series_1: ['--ds-semantic-data-series-1', '--ds-component-chart-seriesprimary'],
        data_series_2: ['--ds-semantic-data-series-2', '--ds-component-chart-seriessecondary'],
        data_series_3: ['--ds-semantic-data-series-3', '--ds-component-chart-seriespositive'],
        data_series_4: ['--ds-semantic-data-series-4', '--ds-component-chart-seriesattention'],
        data_series_5: ['--ds-semantic-data-series-5', '--ds-component-chart-seriesnegative'],
        data_grid: ['--ds-semantic-data-grid', '--ds-component-chart-grid'],
        data_axis: ['--ds-semantic-data-axis', '--ds-component-chart-axis'],
        sidebar_icon_color: ['--ds-component-sidebar-iconcolor'],
        sidebar_animated_icon_background: ['--ds-component-sidebar-animatediconbackground'],
        input_background: ['--ds-component-input-background'], input_border: ['--ds-component-input-border'],
        choice_selected_background: ['--ds-component-choice-selectedbackground'], choice_accent: ['--ds-component-choice-accent'],
        select_trigger_background: ['--ds-component-select-triggerbackground'], select_menu_background: ['--ds-component-select-menubackground'],
        select_option_selected: ['--ds-component-select-optionselected'], tabs_active_background: ['--ds-component-tabs-activebackground'],
        menu_hover_background: ['--ds-component-menu-hoverbackground'], tooltip_trigger_background: ['--ds-component-tooltip-triggerbackground'],
        datepicker_selected: ['--ds-component-datepicker-selected'], datepicker_hover: ['--ds-component-datepicker-hover'],
        filepond_background: ['--ds-component-filepond-background'], filepond_accent: ['--ds-component-filepond-accent'],
        slideover_background: ['--ds-component-slideover-background'], slideover_backdrop: ['--ds-component-slideover-backdrop'],
        floating_view_background: ['--ds-component-floatingview-background'], floating_view_action_hover: ['--ds-component-floatingview-actionhover'],
        rich_editor_background: ['--ds-component-richeditor-background'], rich_editor_toolbar_background: ['--ds-component-richeditor-toolbarbackground'],
        tag_input_tag_background: ['--ds-component-taginput-tagbackground'], tag_input_accent: ['--ds-component-taginput-optionselected'],
        calendar_today_background: ['--ds-component-calendar-todaybackground'], calendar_event_background: ['--ds-component-calendar-eventbackground'],
        data_grid_header_background: ['--ds-component-datagrid-headerbackground'], data_grid_row_hover: ['--ds-component-datagrid-rowhover'],
        font_display: ['--ds-primitive-typography-display-fontfamily'], font_body: ['--ds-primitive-typography-body-fontfamily'],
        font_label: ['--ds-primitive-typography-label-fontfamily'], radius_sm: ['--ds-primitive-rounded-sm'],
        radius_md: ['--ds-primitive-rounded-md'], radius_lg: ['--ds-primitive-rounded-lg'], radius_xl: ['--ds-primitive-rounded-xl']
    };
    const syncLivePreview = () => {
        if (!(form instanceof HTMLFormElement) || !(previewCanvas instanceof HTMLElement)) return;
        const fields = {};
        new FormData(form).forEach((value, key) => {
            if (typeof value === 'string') fields[key] = value;
        });
        Object.entries(fields).forEach(([field, value]) => {
            (previewVariableMap[field] || []).forEach((variable) => previewCanvas.style.setProperty(variable, value));
            if (field.startsWith('sidebar_icon_') && field !== 'sidebar_icon_color' && field !== 'sidebar_icon_color_mode') {
                const viewId = field.slice('sidebar_icon_'.length).replace(/_/g, '-');
                previewCanvas.style.setProperty('--ds-component-sidebar-iconpalette-' + viewId, value);
            }
        });
        previewCanvas.dataset.preset = String(fields.preset || '');
    };
    if (form instanceof HTMLFormElement) {
        form.addEventListener('input', syncLivePreview);
        form.addEventListener('change', syncLivePreview);
    }
    if (form instanceof HTMLFormElement && form.dataset.studioLegacySource === '1') {
        form.addEventListener('submit', (event) => {
            const submitter = event.submitter;
            if (!(submitter instanceof HTMLElement)) return;
            if (submitter.hasAttribute('data-studio-publish')) return;

            const currentName = String((form.querySelector('[name="name"]') || {}).value || '').trim();
            const copyName = window.prompt('Nombre de la copia editable v2', currentName ? (currentName + ' V2') : 'Nuevo tema v2');
            if (!copyName) {
                event.preventDefault();
                return;
            }
            const slugify = (value) => value
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .replace(/-{2,}/g, '-');
            const suggestedSlug = slugify(copyName) || (form.dataset.studioSourceSlug || 'theme-v2-copy') + '-v2';
            const copySlug = window.prompt('Slug de la copia editable v2', suggestedSlug);
            if (!copySlug) {
                event.preventDefault();
                return;
            }

            let copyNameField = form.querySelector('input[name="copy_name"]');
            if (!(copyNameField instanceof HTMLInputElement)) {
                copyNameField = document.createElement('input');
                copyNameField.type = 'hidden';
                copyNameField.name = 'copy_name';
                form.appendChild(copyNameField);
            }
            copyNameField.value = copyName;

            let copySlugField = form.querySelector('input[name="copy_slug"]');
            if (!(copySlugField instanceof HTMLInputElement)) {
                copySlugField = document.createElement('input');
                copySlugField.type = 'hidden';
                copySlugField.name = 'copy_slug';
                form.appendChild(copySlugField);
            }
            copySlugField.value = slugify(copySlug);

            const nameField = form.querySelector('input[name="name"]');
            if (nameField instanceof HTMLInputElement) {
                nameField.value = copyName;
            }
        });
    }

    if (window.CoreSelect?.mount) window.CoreSelect.mount(document);
})();
</script>
