<?php
/** @var PDO $pdo */
$flash  = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$userId = (int)($_SESSION['user_id'] ?? 0);
$baseUrl = 'router.php?view=proveedores_ajustes';

// Campos personalizados
$customFields = [];
try {
    $st = $pdo->query('SELECT * FROM prov_custom_fields ORDER BY entidad, orden ASC');
    $customFields = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Filtros guardados
$savedFilters = [];
try {
    $st = $pdo->prepare('SELECT * FROM prov_saved_filters WHERE user_id=? ORDER BY nombre');
    $st->execute([$userId]);
    $savedFilters = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Tipos de documento
$tiposDocumento = [];
try {
    $st = $pdo->query('SELECT * FROM prov_tipos_documento ORDER BY orden ASC');
    $tiposDocumento = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$entidades = ['proveedor'=>'Proveedor','producto'=>'Producto','pedido'=>'Pedido'];
$tipos = ['text'=>'Texto','number'=>'Número','date'=>'Fecha','select'=>'Desplegable','checkbox'=>'Checkbox','textarea'=>'Área de texto','url'=>'URL','email'=>'Email','phone'=>'Teléfono'];
?>
<div data-module-root="proveedores" class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="label-mono text-secondary mb-1">Módulo · Proveedores</p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary">Ajustes</h2>
        </div>
        <a hx-get="router.php?view=proveedores_panel" hx-target="#main-content" class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer inline-flex items-center gap-1" hx-push-url="true"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Panel</a>
    </div>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <!-- Sección 1: Vista preferida -->
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="layout-grid" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Vista por defecto del panel</h3>
            <span class="label-mono text-[10px] text-secondary"><i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></span>
        </summary>
        <div class="px-5 pb-5 pt-4 space-y-3 border-t border-secondary/10">
            <form hx-post="router.php?view=proveedores_panel&action=view_preference_save" hx-target="#main-content" class="flex gap-3 items-center">
                <select name="vista" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                    <option value="tabla">Tabla</option>
                    <option value="kanban">Kanban</option>
                </select>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar preferencia</button>
            </form>
        </div>
    </details>

    <!-- Sección 2: Campos personalizados -->
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="list-plus" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Campos personalizados</h3>
            <button onclick="event.stopPropagation(); this.closest('details').open=true; document.getElementById('prov-add-field').classList.toggle('hidden')"
                    class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i> Añadir campo</button>
        </summary>
        <div class="px-5 pb-5 pt-4 space-y-4 border-t border-secondary/10">
        <div id="prov-add-field" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
            <form hx-post="<?php echo $baseUrl.'&action=custom_field_save'; ?>" hx-target="#main-content">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Etiqueta visible *</label>
                        <input type="text" name="label" required maxlength="200" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Entidad</label>
                        <select name="entidad" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <?php foreach ($entidades as $v=>$l): ?><option value="<?php echo $v; ?>"><?php echo $l; ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo</label>
                        <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <?php foreach ($tipos as $v=>$l): ?><option value="<?php echo $v; ?>"><?php echo $l; ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Opciones (si es desplegable, separar con coma)</label>
                        <input type="text" name="opciones" placeholder="Opción1, Opción2, Opción3" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Orden</label>
                        <input type="number" name="orden" value="0" min="0" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div class="flex gap-4 items-center pt-4">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-2">
                            <input type="checkbox" name="visible" checked class="w-4 h-4 rounded border border-secondary/30"> Visible
                        </label>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-2">
                            <input type="checkbox" name="obligatorio" class="w-4 h-4 rounded border border-secondary/30"> Obligatorio
                        </label>
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="document.getElementById('prov-add-field').classList.add('hidden')" class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Crear campo</button>
                </div>
            </form>
        </div>

        <?php if (empty($customFields)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay campos personalizados. Crea el primero con el botón de arriba.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-secondary/10 bg-neutral/30">
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Etiqueta</th>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Entidad</th>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Tipo</th>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Visible</th>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Oblig.</th>
                        <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Acciones</th>
                    </tr></thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php foreach ($customFields as $cf): ?>
                        <tr>
                            <td class="px-3 py-2 font-medium text-primary"><?php echo s((string)$cf['label']); ?></td>
                            <td class="px-3 py-2 text-secondary"><?php echo $entidades[$cf['entidad']] ?? s($cf['entidad']); ?></td>
                            <td class="px-3 py-2 text-secondary"><?php echo $tipos[$cf['tipo']] ?? s($cf['tipo']); ?></td>
                            <td class="px-3 py-2"><span class="<?php echo $cf['visible']?'text-emerald-700':'text-secondary'; ?>"><?php echo $cf['visible']?'Sí':'No'; ?></span></td>
                            <td class="px-3 py-2"><span class="<?php echo $cf['obligatorio']?'text-amber-700':'text-secondary'; ?>"><?php echo $cf['obligatorio']?'Sí':'No'; ?></span></td>
                            <td class="px-3 py-2 text-right">
                                <form hx-post="<?php echo $baseUrl.'&action=custom_field_delete'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar campo '<?php echo s($cf['label']); ?>'?" class="inline">
                                    <input type="hidden" name="field_id" value="<?php echo (int)$cf['id']; ?>">
                                    <button class="px-2 py-0.5 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        </div>
    </details>

    <?php
    // ── Bloque de configuración avanzada (admin) ──────────────────────────────
    $isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
        ? $gestor_modulos->tienePermiso('proveedores', 'proveedores_ajustes.gestionar', (int)($_SESSION['group_id'] ?? 0))
        : true;

        // Cargar estados dinámicos
    $provEstados = [];
    try {
        $st = $pdo->query('SELECT * FROM prov_estados ORDER BY orden ASC');
        $provEstados = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    // Cargar etiquetas
    $provEtiquetas = [];
    try {
        $st = $pdo->query('SELECT * FROM prov_etiquetas ORDER BY orden ASC');
        $provEtiquetas = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    // Cargar secciones de la ficha
    $profileSections = [];
    try {
        $st = $pdo->query('SELECT * FROM prov_profile_sections ORDER BY orden ASC, id ASC');
        $profileSections = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    // Cargar configuración de pestañas
    $tabsVisible = ['productos', 'analisis', 'pedidos'];
    try {
        $st = $pdo->query('SELECT valor FROM prov_module_settings WHERE clave = "tabs_visible"');
        $r = $st->fetchColumn();
        if ($r) $tabsVisible = json_decode($r, true) ?: $tabsVisible;
    } catch (Throwable $e) {}

    $colorOptions = [
        'text-emerald-700 bg-emerald-500/10' => 'Verde (Activo)',
        'text-secondary bg-neutral'          => 'Gris (Neutro)',
        'text-red-700 bg-red-500/10'         => 'Rojo (Alerta)',
        'text-amber-700 bg-amber-500/10'     => 'Ámbar (Advertencia)',
        'text-blue-700 bg-blue-500/10'       => 'Azul',
        'text-violet-700 bg-violet-500/10'   => 'Violeta',
        'text-rose-700 bg-rose-500/10'       => 'Rosa',
        'text-sky-700 bg-sky-500/10'         => 'Celeste',
    ];
    ?>

    <?php if ($isAdmin): ?>

    <!-- ── Pestañas del módulo ────────────────────────────────────── -->
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <div>
                <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="sliders-horizontal" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Pestañas del módulo</h3>
                <p class="label-mono text-[9px] text-secondary mt-0.5">Controla qué pestañas de navegación aparecen sobre el listado de proveedores.</p>
            </div>
            <span class="label-mono text-[10px] text-secondary ml-3 shrink-0"><i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></span>
        </summary>
        <div class="px-5 pb-5 pt-4 space-y-4 border-t border-secondary/10">
        <form hx-post="<?php echo $baseUrl . '&action=settings_tab_save'; ?>" hx-target="#main-content">
            <div class="space-y-2">
                <?php
                $tabDefs = [
                    'productos' => ['label' => 'Catálogo de productos', 'desc' => 'Listado N:N de productos por proveedor'],
                    'analisis'  => ['label' => 'Análisis',              'desc' => 'Dashboard KPIs, top proveedores, alertas'],
                    'pedidos'   => ['label' => 'Pedidos',               'desc' => 'Gestión ligera de pedidos a proveedores'],
                ];
                foreach ($tabDefs as $slug => $def):
                    $checked = in_array($slug, $tabsVisible, true);
                ?>
                <div class="flex items-center justify-between px-3 py-2.5 rounded-md border border-secondary/5 bg-neutral/10">
                    <div>
                        <p class="text-sm text-primary"><?php echo $def['label']; ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo $def['desc']; ?></p>
                    </div>
                    <input type="checkbox" name="tabs[]" value="<?php echo $slug; ?>"
                           <?php echo $checked ? 'checked' : ''; ?>
                           class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                </div>
                <?php endforeach; ?>
            </div>
            <div class="flex justify-end mt-3">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar pestañas</button>
            </div>
        </form>
        </div>
    </details>

    <!-- ── Secciones de la ficha de proveedor ─────────────────────── -->
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <div>
                <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="layout-list" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Secciones de la ficha de proveedor</h3>
                <p class="label-mono text-[9px] text-secondary mt-0.5">Controla qué pestañas aparecen en la ficha de cada proveedor y añade secciones personalizadas.</p>
            </div>
            <button onclick="event.stopPropagation(); this.closest('details').open=true; document.getElementById('prov-form-section').classList.toggle('hidden')"
                    class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[10px] ml-3 shrink-0 inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i> Añadir sección</button>
        </summary>
        <div class="px-5 pb-5 pt-4 space-y-4 border-t border-secondary/10">
            <div id="prov-form-section" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $baseUrl . '&action=custom_section_save'; ?>" hx-target="#main-content">
                    <p class="label-mono text-[10px] text-secondary font-semibold mb-3">Nueva sección personalizada</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="md:col-span-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre de la sección *</label>
                            <input type="text" name="nombre" required maxlength="100" placeholder="Ej: Certificaciones"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                        </div>
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Icono (emoji opcional)</label>
                            <input type="text" name="icono" maxlength="10" placeholder="📋"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                        </div>
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Posición (orden)</label>
                            <input type="number" name="orden" min="1" max="999"
                                   value="<?php echo count($profileSections) + 1; ?>"
                                   class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 mt-3">
                        <button type="button" onclick="document.getElementById('prov-form-section').classList.add('hidden')"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                        <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Crear sección</button>
                    </div>
                </form>
            </div>
            <?php if (empty($profileSections)): ?>
                <div class="bg-amber-500/10 border border-amber-500/20 rounded-md px-4 py-3 label-mono text-[10px] text-amber-700">
                    La tabla de secciones no existe aún. Ejecuta la migración <code>migrate.mysql.sql</code>.
                </div>
            <?php else: ?>
            <form hx-post="<?php echo $baseUrl . '&action=profile_section_visibility_save'; ?>" hx-target="#main-content">
                <input type="hidden" name="all_sections" value="<?php echo s(implode(',', array_column($profileSections, 'slug'))); ?>">
                <div class="space-y-2 mb-4">
                    <div class="grid grid-cols-12 gap-2 px-3 py-1 label-mono text-[9px] text-secondary">
                        <span class="col-span-1 text-center">Visible</span>
                        <span class="col-span-5">Sección</span>
                        <span class="col-span-3">Tipo</span>
                        <span class="col-span-3 text-right">Configurar</span>
                    </div>
                    <?php foreach ($profileSections as $sec): ?>
                        <?php
                        $isLocked  = ($sec['slug'] === 'datos');
                        $isVisible = (bool)$sec['visible'];
                        $isSystem  = (bool)$sec['is_system'];
                        ?>
                        <div class="grid grid-cols-12 gap-2 items-center px-3 py-2.5 rounded-md border border-secondary/5 bg-neutral/10 <?php echo !$isVisible ? 'opacity-60' : ''; ?>">
                            <div class="col-span-1 flex justify-center">
                                <?php if ($isLocked): ?>
                                    <input type="checkbox" name="visible[]" value="<?php echo s($sec['slug']); ?>" checked disabled
                                           class="w-4 h-4 rounded border border-secondary/30 opacity-50 cursor-not-allowed" title="La sección Datos es obligatoria">
                                <?php else: ?>
                                    <input type="checkbox" name="visible[]" value="<?php echo s($sec['slug']); ?>"
                                           <?php echo $isVisible ? 'checked' : ''; ?>
                                           class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                                <?php endif; ?>
                            </div>
                            <div class="col-span-5">
                                <p class="text-sm text-primary">
                                    <?php if ($sec['icono']): ?><span class="mr-1"><?php echo s($sec['icono']); ?></span><?php endif; ?>
                                    <?php echo s($sec['nombre']); ?>
                                </p>
                                <?php if ($isLocked): ?><span class="label-mono text-[9px] text-secondary">Sección base · no ocultable</span><?php endif; ?>
                            </div>
                            <div class="col-span-3">
                                <span class="label-mono text-[9px] <?php echo $isSystem ? 'text-secondary' : 'text-tertiary'; ?>">
                                    <?php echo $isSystem ? 'Sistema' : 'Personalizada'; ?>
                                </span>
                            </div>
                            <div class="col-span-3 flex justify-end gap-1.5">
                                <a hx-get="router.php?view=prov_section_settings&seccion=<?php echo urlencode($sec['slug']); ?>" hx-target="#main-content"
                                   class="px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary cursor-pointer inline-flex items-center gap-1" hx-push-url="true">
                                    <i data-lucide="settings" class="w-3 h-3"></i> Config
                                </a>
                                <?php if (!$isSystem): ?>
                                    <form hx-post="<?php echo $baseUrl . '&action=custom_section_delete'; ?>"
                                          hx-target="#main-content"
                                          hx-confirm="¿Eliminar la sección «<?php echo s((string)$sec['nombre']); ?>»? Se eliminarán también todos sus campos y datos."
                                          class="inline">
                                        <input type="hidden" name="id" value="<?php echo (int)$sec['id']; ?>">
                                        <button type="submit" class="px-2 py-1 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar visibilidad</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </details>

    <!-- ── Estados de proveedor ───────────────────────────────────── -->
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="list-checks" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Estados de proveedor</h3>
            <button onclick="event.stopPropagation(); this.closest('details').open=true; document.getElementById('prov-form-estado').classList.toggle('hidden')"
                    class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i> Añadir estado</button>
        </summary>
        <div class="px-5 pb-5 pt-4 space-y-4 border-t border-secondary/10">
            <div id="prov-form-estado" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $baseUrl . '&action=settings_estado_save'; ?>" hx-target="#main-content">
                    <input type="hidden" name="op" value="save">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre del estado *</label>
                            <input type="text" name="nombre" required maxlength="100" placeholder="Ej: En Revisión"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                        </div>
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Color de etiqueta</label>
                            <select name="color_class" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                                <?php foreach ($colorOptions as $cls => $label): ?>
                                    <option value="<?php echo $cls; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex items-end">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="show_as_card" checked class="w-4 h-4 rounded border border-secondary/30">
                                <span class="label-mono text-[10px] text-secondary">Tarjeta visible en panel</span>
                            </label>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 mt-3">
                        <button type="button" onclick="document.getElementById('prov-form-estado').classList.add('hidden')"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                        <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Guardar</button>
                    </div>
                </form>
            </div>
            <?php if (empty($provEstados)): ?>
                <div class="bg-amber-500/10 border border-amber-500/20 rounded-md px-4 py-3 label-mono text-[10px] text-amber-700">
                    La tabla de estados no existe aún. Ejecuta la migración <code>migrate.mysql.sql</code>.
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($provEstados as $e): ?>
                    <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/20">
                        <div class="flex items-center gap-3 flex-wrap">
                            <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[10px] <?php echo s((string)$e['color_class']); ?>">
                                <?php echo s((string)$e['nombre']); ?>
                            </span>
                            <span class="label-mono text-[9px] text-secondary/60"><?php echo s((string)$e['slug']); ?></span>
                            <?php if ($e['show_as_card']): ?>
                                <span class="label-mono text-[9px] text-emerald-700 inline-flex items-center gap-1"><i data-lucide="check" class="w-3 h-3"></i> Tarjeta visible</span>
                            <?php else: ?>
                                <span class="label-mono text-[9px] text-secondary">Tarjeta oculta</span>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <form hx-post="<?php echo $baseUrl . '&action=settings_estado_save'; ?>" hx-target="#main-content" class="inline">
                                <input type="hidden" name="op" value="toggle_card">
                                <input type="hidden" name="id" value="<?php echo (int)$e['id']; ?>">
                                <button type="submit" class="px-2.5 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary">
                                    <?php echo $e['show_as_card'] ? 'Ocultar tarjeta' : 'Mostrar tarjeta'; ?>
                                </button>
                            </form>
                            <button type="button"
                                    onclick="provEditEstado(<?php echo (int)$e['id']; ?>, '<?php echo addslashes(s((string)$e['nombre'])); ?>', '<?php echo addslashes(s((string)$e['color_class'])); ?>', <?php echo $e['show_as_card'] ? 'true' : 'false'; ?>)"
                                    class="px-2.5 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary">
                                Editar
                            </button>
                            <form hx-post="<?php echo $baseUrl . '&action=settings_estado_save'; ?>" hx-target="#main-content"
                                  hx-confirm="¿Eliminar el estado «<?php echo s((string)$e['nombre']); ?>»? Solo es posible si no hay proveedores con este estado."
                                  class="inline">
                                <input type="hidden" name="op" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int)$e['id']; ?>">
                                <button type="submit" class="px-2.5 py-1 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <!-- Modal edición estado inline -->
            <div id="prov-edit-estado-modal" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $baseUrl . '&action=settings_estado_save'; ?>" hx-target="#main-content">
                    <input type="hidden" name="op" value="save">
                    <input type="hidden" name="id" id="prov-edit-estado-id">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                            <input type="text" name="nombre" id="prov-edit-estado-nombre" required maxlength="100"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                        </div>
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Color de etiqueta</label>
                            <select name="color_class" id="prov-edit-estado-color" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                                <?php foreach ($colorOptions as $cls => $label): ?>
                                    <option value="<?php echo $cls; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex items-end">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="show_as_card" id="prov-edit-estado-card" class="w-4 h-4 rounded border border-secondary/30">
                                <span class="label-mono text-[10px] text-secondary">Tarjeta visible</span>
                            </label>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 mt-3">
                        <button type="button" onclick="document.getElementById('prov-edit-estado-modal').classList.add('hidden')"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                        <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Actualizar</button>
                    </div>
                </form>
            </div>
        </div>
    </details>

    <!-- ── Etiquetas de proveedor ──────────────────────────────────── -->
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="tag" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Etiquetas de proveedor</h3>
            <button onclick="event.stopPropagation(); this.closest('details').open=true; document.getElementById('prov-form-etiqueta').classList.toggle('hidden')"
                    class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i> Añadir etiqueta</button>
        </summary>
        <div class="px-5 pb-5 pt-4 space-y-4 border-t border-secondary/10">
            <div id="prov-form-etiqueta" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $baseUrl . '&action=etiqueta_save'; ?>" hx-target="#main-content">
                    <input type="hidden" name="op" value="save">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre de la etiqueta *</label>
                            <input type="text" name="nombre" required maxlength="100" placeholder="Ej: Proveedor VIP"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                        </div>
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Color de etiqueta</label>
                            <select name="color_class" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                                <?php foreach ($colorOptions as $cls => $label): ?>
                                    <option value="<?php echo $cls; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div></div>
                    </div>
                    <div class="flex justify-end gap-2 mt-3">
                        <button type="button" onclick="document.getElementById('prov-form-etiqueta').classList.add('hidden')"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                        <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Guardar</button>
                    </div>
                </form>
            </div>
            <?php if (empty($provEtiquetas)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay etiquetas. Crea la primera con el botón de arriba.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($provEtiquetas as $et): ?>
                    <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/20">
                        <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[10px] <?php echo s((string)$et['color_class']); ?>">
                            <?php echo s((string)$et['nombre']); ?>
                        </span>
                        <div class="flex items-center gap-2 flex-wrap">
                            <button type="button"
                                    onclick="provEditEtiqueta(<?php echo (int)$et['id']; ?>, '<?php echo addslashes(s((string)$et['nombre'])); ?>', '<?php echo addslashes(s((string)$et['color_class'])); ?>')"
                                    class="px-2.5 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary">
                                Editar
                            </button>
                            <form hx-post="<?php echo $baseUrl . '&action=etiqueta_save'; ?>" hx-target="#main-content"
                                  hx-confirm="¿Eliminar la etiqueta «<?php echo s((string)$et['nombre']); ?>»?"
                                  class="inline">
                                <input type="hidden" name="op" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int)$et['id']; ?>">
                                <button type="submit" class="px-2.5 py-1 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <!-- Modal edición etiqueta inline -->
            <div id="prov-edit-etiqueta-modal" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $baseUrl . '&action=etiqueta_save'; ?>" hx-target="#main-content">
                    <input type="hidden" name="op" value="save">
                    <input type="hidden" name="id" id="prov-edit-etiqueta-id">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                            <input type="text" name="nombre" id="prov-edit-etiqueta-nombre" required maxlength="100"
                                   class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                        </div>
                        <div>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Color de etiqueta</label>
                            <select name="color_class" id="prov-edit-etiqueta-color" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                                <?php foreach ($colorOptions as $cls => $label): ?>
                                    <option value="<?php echo $cls; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div></div>
                    </div>
                    <div class="flex justify-end gap-2 mt-3">
                        <button type="button" onclick="document.getElementById('prov-edit-etiqueta-modal').classList.add('hidden')"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                        <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Actualizar</button>
                    </div>
                </form>
            </div>
        </div>
    </details>

    <?php else: ?>
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden" open>
        <summary class="px-5 py-4 list-none">
            <p class="label-mono text-[10px] text-secondary">La configuración avanzada es accesible solo para administradores.</p>
        </summary>
    </details>
    <?php endif; ?>

    <!-- ── Historial de precios ─────────────────────────────────── -->
    <?php
    $histUmbralCfg  = '0';
    $histPeriodoCfg = 'full';
    $histColsCfg    = ['precio_anterior' => true, 'variacion' => true, 'usuario' => true];
    try {
        $__stH = $pdo->query("SELECT clave, valor FROM prov_module_settings WHERE clave IN ('hist_alerta_umbral','hist_periodo_defecto','hist_cols_visible')");
        foreach ($__stH->fetchAll(PDO::FETCH_ASSOC) as $__rH) {
            if ($__rH['clave'] === 'hist_alerta_umbral')   $histUmbralCfg  = $__rH['valor'];
            if ($__rH['clave'] === 'hist_periodo_defecto') $histPeriodoCfg = $__rH['valor'];
            if ($__rH['clave'] === 'hist_cols_visible')    { $__d = json_decode($__rH['valor'], true); if (is_array($__d)) $histColsCfg = $__d; }
        }
    } catch (Throwable $e) {}
    ?>
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <div>
                <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="history" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Configuración del historial de precios</h3>
                <p class="label-mono text-[9px] text-secondary mt-0.5">Alertas de variación, columnas visibles y período por defecto.</p>
            </div>
            <span class="label-mono text-[10px] text-secondary ml-3 shrink-0"><i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></span>
        </summary>
        <div class="px-5 pb-5 pt-4 border-t border-secondary/10">
            <form hx-post="<?php echo $baseUrl . '&action=hist_settings_save'; ?>" hx-target="#main-content">
                <div class="space-y-5">
                    <!-- Umbral de alerta -->
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Umbral de alerta de variación de precio</label>
                        <p class="label-mono text-[9px] text-secondary mb-2">Si el nuevo precio supera esta variación (%) respecto al anterior, aparecerá un icono <i data-lucide="triangle-alert" class="w-3 h-3 inline-block align-[-2px]"></i> en el catálogo.</p>
                        <div class="flex items-center gap-2">
                            <input type="number" name="hist_alerta_umbral" value="<?php echo s($histUmbralCfg); ?>"
                                   min="0" max="999" step="0.1"
                                   class="w-28 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                            <span class="label-mono text-[10px] text-secondary">%</span>
                            <span class="label-mono text-[9px] text-secondary">(0 = desactivado)</span>
                        </div>
                    </div>

                    <!-- Columnas visibles en el historial -->
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Columnas visibles en el historial de precios</label>
                        <div class="space-y-2">
                            <div class="flex items-center justify-between px-3 py-2 rounded-md border border-secondary/5 bg-neutral/10">
                                <p class="text-sm text-primary">Fecha</p>
                                <span class="label-mono text-[9px] text-secondary px-2 py-0.5 rounded bg-neutral border border-secondary/10">Siempre visible</span>
                            </div>
                            <div class="flex items-center justify-between px-3 py-2 rounded-md border border-secondary/5 bg-neutral/10">
                                <p class="text-sm text-primary">Precio anterior</p>
                                <input type="checkbox" name="col_precio_anterior" value="1" <?php echo !empty($histColsCfg['precio_anterior']) ? 'checked' : ''; ?>
                                       class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                            </div>
                            <div class="flex items-center justify-between px-3 py-2 rounded-md border border-secondary/5 bg-neutral/10">
                                <p class="text-sm text-primary">Precio nuevo</p>
                                <span class="label-mono text-[9px] text-secondary px-2 py-0.5 rounded bg-neutral border border-secondary/10">Siempre visible</span>
                            </div>
                            <div class="flex items-center justify-between px-3 py-2 rounded-md border border-secondary/5 bg-neutral/10">
                                <p class="text-sm text-primary">Variación</p>
                                <input type="checkbox" name="col_variacion" value="1" <?php echo !empty($histColsCfg['variacion']) ? 'checked' : ''; ?>
                                       class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                            </div>
                            <div class="flex items-center justify-between px-3 py-2 rounded-md border border-secondary/5 bg-neutral/10">
                                <p class="text-sm text-primary">Usuario</p>
                                <input type="checkbox" name="col_usuario" value="1" <?php echo !empty($histColsCfg['usuario']) ? 'checked' : ''; ?>
                                       class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                            </div>
                        </div>
                    </div>

                    <!-- Período por defecto -->
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Período por defecto del historial</label>
                        <p class="label-mono text-[9px] text-secondary mb-2">Registros mostrados al abrir el historial de un producto.</p>
                        <select name="hist_periodo_defecto" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                            <option value="3m"  <?php echo $histPeriodoCfg === '3m'  ? 'selected' : ''; ?>>Últimos 3 meses</option>
                            <option value="6m"  <?php echo $histPeriodoCfg === '6m'  ? 'selected' : ''; ?>>Últimos 6 meses</option>
                            <option value="12m" <?php echo $histPeriodoCfg === '12m' ? 'selected' : ''; ?>>Últimos 12 meses</option>
                            <option value="full"<?php echo $histPeriodoCfg === 'full' ? 'selected' : ''; ?>>Historial completo</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end mt-5">
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar configuración</button>
                </div>
            </form>
        </div>
    </details>

    <!-- ── Filtros guardados ─────────────────────────────────────── -->
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="filter" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Filtros guardados</h3>
            <button onclick="event.stopPropagation(); this.closest('details').open=true; document.getElementById('prov-add-filter').classList.toggle('hidden')"
                    class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i> Añadir filtro</button>
        </summary>
        <div class="px-5 pb-5 pt-4 space-y-4 border-t border-secondary/10">
            <div id="prov-add-filter" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $baseUrl.'&action=saved_filter_save'; ?>" hx-target="#main-content" class="flex gap-3 flex-wrap items-end">
                    <div class="flex-1 min-w-[200px]">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre del filtro *</label>
                        <input type="text" name="nombre" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <input type="hidden" name="filtros_json" value="{}">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-2">
                        <input type="checkbox" name="es_global" class="w-4 h-4 rounded border border-secondary/30"> Compartido
                    </label>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
                </form>
            </div>
            <?php if (empty($savedFilters)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay filtros guardados.</p>
            <?php else: ?>
                <ul class="space-y-1">
                    <?php foreach ($savedFilters as $sf): ?>
                    <li class="flex items-center justify-between rounded-md bg-neutral/20 border border-secondary/10 px-3 py-2">
                        <span class="label-mono text-[10px] text-primary"><?php echo s((string)$sf['nombre']); ?></span>
                        <form hx-post="<?php echo $baseUrl.'&action=saved_filter_delete'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar filtro?" class="inline">
                            <input type="hidden" name="filter_id" value="<?php echo (int)$sf['id']; ?>">
                            <button class="px-2 py-0.5 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                        </form>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </details>

    <!-- ── Tipos de documento ────────────────────────────────────── -->
    <details class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
            <h3 class="font-display font-bold text-primary uppercase"><i data-lucide="file-type" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Tipos de documento</h3>
            <button onclick="event.stopPropagation(); this.closest('details').open=true; document.getElementById('prov-add-doctype').classList.toggle('hidden')"
                    class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i> Añadir tipo</button>
        </summary>
        <div class="px-5 pb-5 pt-4 space-y-4 border-t border-secondary/10">
            <div id="prov-add-doctype" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $baseUrl.'&action=doctype_save'; ?>" hx-target="#main-content">
                    <div class="flex gap-3 items-end">
                        <div class="flex-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                            <input type="text" name="nombre" required maxlength="100" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>" placeholder="ej: Factura, Contrato...">
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" onclick="document.getElementById('prov-add-doctype').classList.add('hidden')" class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
                            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Crear tipo</button>
                        </div>
                    </div>
                </form>
            </div>

            <?php if (empty($tiposDocumento)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay tipos de documento. Crea el primero con el botón de arriba.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-secondary/10 bg-neutral/30">
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Nombre</th>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Slug</th>
                            <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Acciones</th>
                        </tr></thead>
                        <tbody class="divide-y divide-secondary/5">
                            <?php foreach ($tiposDocumento as $tipo): ?>
                            <tr>
                                <td class="px-3 py-2 font-medium text-primary"><?php echo s((string)$tipo['nombre']); ?></td>
                                <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string)$tipo['slug']); ?></td>
                                <td class="px-3 py-2 text-right">
                                    <form hx-post="<?php echo $baseUrl.'&action=doctype_delete'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar tipo de documento '<?php echo s($tipo['nombre']); ?>'?" class="inline">
                                        <input type="hidden" name="id" value="<?php echo (int)$tipo['id']; ?>">
                                        <button class="px-2 py-0.5 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </details>

</div>

<script data-fragment-script="proveedores-ajustes-1">
(function() {
    window.provEditEstado = function(id, nombre, color, showCard) {
        document.getElementById('prov-edit-estado-id').value    = id;
        document.getElementById('prov-edit-estado-nombre').value = nombre;
        document.getElementById('prov-edit-estado-color').value  = color;
        document.getElementById('prov-edit-estado-card').checked = showCard;
        document.getElementById('prov-form-estado').classList.add('hidden');
        document.getElementById('prov-edit-estado-modal').classList.remove('hidden');
        document.getElementById('prov-edit-estado-modal').scrollIntoView({behavior:'smooth', block:'nearest'});
    };

    window.provEditEtiqueta = function(id, nombre, color) {
        document.getElementById('prov-edit-etiqueta-id').value    = id;
        document.getElementById('prov-edit-etiqueta-nombre').value = nombre;
        document.getElementById('prov-edit-etiqueta-color').value  = color;
        document.getElementById('prov-form-etiqueta').classList.add('hidden');
        document.getElementById('prov-edit-etiqueta-modal').classList.remove('hidden');
        document.getElementById('prov-edit-etiqueta-modal').scrollIntoView({behavior:'smooth', block:'nearest'});
    };
})();
</script>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
