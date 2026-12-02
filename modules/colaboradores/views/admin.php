<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/guide.php';
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'colaboradores_admin.gestionar', $groupId)
    : false;

$stats = [];
try {
    $st = $pdo->query('SELECT estado, COUNT(*) cnt FROM col_colaboradores GROUP BY estado');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $stats[$r['estado']] = (int)$r['cnt'];
    }
} catch (Throwable $e) {}

$totalContratos = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM col_contratos WHERE estado = "activo"');
    $totalContratos = (int)$st->fetchColumn();
} catch (Throwable $e) {}

$totalEmpresas = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM col_empresas');
    $totalEmpresas = (int)$st->fetchColumn();
} catch (Throwable $e) {}

// Load dynamic tipos and estados
$tipos   = [];
$estados = [];
try {
    $st = $pdo->query('SELECT * FROM col_tipos ORDER BY orden ASC');
    $tipos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
try {
    $st = $pdo->query('SELECT * FROM col_estados ORDER BY orden ASC');
    $estados = $st->fetchAll(PDO::FETCH_ASSOC);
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
<div data-module-root="colaboradores_admin" class="space-y-5">
    <div class="flex items-center justify-between">
        <div>
            <p class="label-mono text-secondary mb-1">Configuración</p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary">Colaboradores · Admin</h2>
        </div>
        <div class="flex items-center gap-2">
            <a hx-get="router.php?view=colaboradores_panel" hx-target="#main-content"
               class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] cursor-pointer">
                ← Ir a Colaboradores
            </a>
            <?php echo col_guide_button('admin'); ?>
        </div>
    </div>

    <!-- Flash -->
    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'Operación completada.')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error.')); ?></div>
    <?php endif; ?>

    <!-- KPIs -->
    <div id="col-guide-admin-kpis" class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary">Activos</p>
            <p class="text-2xl font-display font-bold text-emerald-700"><?php echo $stats['activo'] ?? 0; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary">Inactivos / Baja</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo ($stats['inactivo'] ?? 0) + ($stats['baja'] ?? 0); ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary">Contratos activos</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $totalContratos; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary">Empresas registradas</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $totalEmpresas; ?></p>
        </div>
    </div>

    <!-- Información del módulo -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-2">
        <h3 class="font-display font-bold text-primary uppercase">Información del módulo</h3>
        <p class="label-mono text-[10px] text-secondary">Versión: <span class="text-primary">1.2.0</span></p>
        <p class="label-mono text-[10px] text-secondary">Slug: <span class="text-primary">colaboradores</span></p>
        <p class="label-mono text-[10px] text-secondary">Tablas: col_colaboradores, col_empresas, col_rol_funciones, col_contratos, col_evaluaciones, col_hitos, col_incidencias, col_pagos, col_facturas, col_clientes_rel, col_tipos, col_estados, col_section_settings, col_custom_fields, col_custom_field_values, col_profile_sections</p>
    </section>

    <?php if ($isAdmin): ?>

    <!-- ─── MEJORA 1: Gestión de Tipos ───────────────────────────────────────── -->
    <section id="col-guide-tipos" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase">Tipos de colaborador</h3>
            <button onclick="document.getElementById('col-form-tipo').classList.toggle('hidden')"
                    class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir tipo</button>
        </div>

        <!-- Formulario nuevo tipo -->
        <div id="col-form-tipo" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
            <form hx-post="router.php?view=colaboradores_admin&action=settings_tipo_save" hx-target="#main-content">
                <input type="hidden" name="op" value="save">
                <div class="flex gap-3 items-end">
                    <div class="flex-1">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre del tipo *</label>
                        <input type="text" name="nombre" required maxlength="100" placeholder="Ej: Consultor"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div class="flex gap-2">
                        <button type="button" onclick="document.getElementById('col-form-tipo').classList.add('hidden')"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                        <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Guardar</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Lista de tipos -->
        <?php if (empty($tipos)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay tipos definidos.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($tipos as $t): ?>
                    <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/20">
                        <div class="flex items-center gap-3">
                            <span class="text-sm font-semibold text-primary"><?php echo s((string)$t['nombre']); ?></span>
                            <span class="label-mono text-[9px] text-secondary/60"><?php echo s((string)$t['slug']); ?></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <!-- Editar nombre -->
                            <button type="button"
                                    onclick="colEditTipo(<?php echo (int)$t['id']; ?>, '<?php echo addslashes(s((string)$t['nombre'])); ?>')"
                                    class="px-2.5 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary">
                                Editar
                            </button>
                            <!-- Eliminar -->
                            <form hx-post="router.php?view=colaboradores_admin&action=settings_tipo_save"
                                  hx-target="#main-content"
                                  hx-confirm="¿Eliminar el tipo «<?php echo s((string)$t['nombre']); ?>»? Solo es posible si no hay colaboradores con este tipo asignado."
                                  class="inline">
                                <input type="hidden" name="op" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                                <button type="submit" class="px-2.5 py-1 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Modal inline para editar tipo -->
        <div id="col-edit-tipo-modal" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
            <form hx-post="router.php?view=colaboradores_admin&action=settings_tipo_save" hx-target="#main-content">
                <input type="hidden" name="op" value="save">
                <input type="hidden" name="id" id="col-edit-tipo-id">
                <div class="flex gap-3 items-end">
                    <div class="flex-1">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nuevo nombre *</label>
                        <input type="text" name="nombre" id="col-edit-tipo-nombre" required maxlength="100"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div class="flex gap-2">
                        <button type="button" onclick="document.getElementById('col-edit-tipo-modal').classList.add('hidden')"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                        <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Actualizar</button>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <!-- ─── MEJORA 1: Gestión de Estados ─────────────────────────────────────── -->
    <section id="col-guide-estados" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase">Estados de colaborador</h3>
            <button onclick="document.getElementById('col-form-estado').classList.toggle('hidden')"
                    class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir estado</button>
        </div>

        <!-- Formulario nuevo estado -->
        <div id="col-form-estado" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
            <form hx-post="router.php?view=colaboradores_admin&action=settings_estado_save" hx-target="#main-content">
                <input type="hidden" name="op" value="save">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre del estado *</label>
                        <input type="text" name="nombre" required maxlength="100" placeholder="Ej: Excedencia"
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
                            <input type="checkbox" name="show_as_card" checked
                                   class="w-4 h-4 rounded border border-secondary/30">
                            <span class="label-mono text-[10px] text-secondary">Mostrar como tarjeta en panel</span>
                        </label>
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="document.getElementById('col-form-estado').classList.add('hidden')"
                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                    <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Guardar</button>
                </div>
            </form>
        </div>

        <!-- Lista de estados -->
        <?php if (empty($estados)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay estados definidos.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($estados as $e): ?>
                    <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/20">
                        <div class="flex items-center gap-3 flex-wrap">
                            <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[10px] <?php echo s((string)$e['color_class']); ?>">
                                <?php echo s((string)$e['nombre']); ?>
                            </span>
                            <span class="label-mono text-[9px] text-secondary/60"><?php echo s((string)$e['slug']); ?></span>
                            <?php if ($e['show_as_card']): ?>
                                <span class="label-mono text-[9px] text-emerald-700">✓ Tarjeta visible</span>
                            <?php else: ?>
                                <span class="label-mono text-[9px] text-secondary">Tarjeta oculta</span>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center gap-2">
                            <!-- Toggle card -->
                            <form hx-post="router.php?view=colaboradores_admin&action=settings_estado_save"
                                  hx-target="#main-content" class="inline">
                                <input type="hidden" name="op" value="toggle_card">
                                <input type="hidden" name="id" value="<?php echo (int)$e['id']; ?>">
                                <button type="submit" class="px-2.5 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary">
                                    <?php echo $e['show_as_card'] ? 'Ocultar tarjeta' : 'Mostrar tarjeta'; ?>
                                </button>
                            </form>
                            <!-- Editar -->
                            <button type="button"
                                    onclick="colEditEstado(<?php echo (int)$e['id']; ?>, '<?php echo addslashes(s((string)$e['nombre'])); ?>', '<?php echo addslashes(s((string)$e['color_class'])); ?>', <?php echo $e['show_as_card'] ? 'true' : 'false'; ?>)"
                                    class="px-2.5 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary">
                                Editar
                            </button>
                            <!-- Eliminar -->
                            <form hx-post="router.php?view=colaboradores_admin&action=settings_estado_save"
                                  hx-target="#main-content"
                                  hx-confirm="¿Eliminar el estado «<?php echo s((string)$e['nombre']); ?>»? Solo es posible si no hay colaboradores con este estado."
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

        <!-- Modal inline para editar estado -->
        <div id="col-edit-estado-modal" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
            <form hx-post="router.php?view=colaboradores_admin&action=settings_estado_save" hx-target="#main-content">
                <input type="hidden" name="op" value="save">
                <input type="hidden" name="id" id="col-edit-estado-id">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                        <input type="text" name="nombre" id="col-edit-estado-nombre" required maxlength="100"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Color de etiqueta</label>
                        <select name="color_class" id="col-edit-estado-color" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <?php foreach ($colorOptions as $cls => $label): ?>
                                <option value="<?php echo $cls; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="show_as_card" id="col-edit-estado-card"
                                   class="w-4 h-4 rounded border border-secondary/30">
                            <span class="label-mono text-[10px] text-secondary">Mostrar tarjeta</span>
                        </label>
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="document.getElementById('col-edit-estado-modal').classList.add('hidden')"
                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                    <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Actualizar</button>
                </div>
            </form>
        </div>
    </section>

    <!-- ─── SECCIONES DE LA FICHA ───────────────────────────────────────────── -->
    <?php
    $profileSections = [];
    try {
        $st = $pdo->query('SELECT * FROM col_profile_sections ORDER BY orden ASC, id ASC');
        $profileSections = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    // Pre-load data counts for custom sections (to show in delete confirm)
    $sectionDataCounts = [];
    foreach ($profileSections as $sec) {
        if ($sec['is_system']) continue;
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM col_custom_field_values cfv JOIN col_custom_fields cf ON cf.id = cfv.custom_field_id WHERE cf.seccion = ?');
            $st->execute([$sec['slug']]);
            $sectionDataCounts[$sec['id']] = (int)$st->fetchColumn();
        } catch (Throwable $e) {}
    }
    $adminBase = 'router.php?view=colaboradores_admin';
    $systemSlugs = ['perfil','empresa','rol','contratos','evaluacion','facturacion','dashboard','clientes'];
    ?>
    <section id="col-guide-secciones" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="font-display font-bold text-primary uppercase">Secciones de la ficha de colaborador</h3>
                <p class="label-mono text-[9px] text-secondary mt-0.5">Controla qué secciones aparecen en la ficha de cada colaborador y añade secciones personalizadas.</p>
            </div>
            <button onclick="document.getElementById('col-form-section').classList.toggle('hidden')"
                    class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir sección</button>
        </div>

        <!-- Formulario nueva sección personalizada -->
        <div id="col-form-section" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20 space-y-3">
            <form hx-post="<?php echo $adminBase . '&action=custom_section_save'; ?>" hx-target="#main-content">
                <p class="label-mono text-[10px] text-secondary font-semibold mb-3">Nueva sección personalizada</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="md:col-span-1">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre de la sección *</label>
                        <input type="text" name="nombre" required maxlength="100" placeholder="Ej: Documentación"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Icono (emoji opcional)</label>
                        <input type="text" name="icono" maxlength="10" placeholder="📋"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Posición en el menú (orden)</label>
                        <input type="number" name="orden" min="1" max="999"
                               value="<?php echo count($profileSections) + 1; ?>"
                               class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="document.getElementById('col-form-section').classList.add('hidden')"
                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                    <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Crear sección</button>
                </div>
            </form>
        </div>

        <!-- Modal edición sección personalizada -->
        <div id="col-edit-section-modal" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20 space-y-3">
            <form hx-post="<?php echo $adminBase . '&action=custom_section_save'; ?>" hx-target="#main-content">
                <input type="hidden" name="id" id="col-edit-section-id">
                <p class="label-mono text-[10px] text-secondary font-semibold mb-3">Editar sección personalizada</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="md:col-span-1">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label>
                        <input type="text" name="nombre" id="col-edit-section-nombre" required maxlength="100"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Icono (emoji)</label>
                        <input type="text" name="icono" id="col-edit-section-icono" maxlength="10"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Posición</label>
                        <input type="number" name="orden" id="col-edit-section-orden" min="1" max="999"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="document.getElementById('col-edit-section-modal').classList.add('hidden')"
                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                    <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Actualizar</button>
                </div>
            </form>
        </div>

        <!-- Lista de secciones con toggle de visibilidad -->
        <?php if (empty($profileSections)): ?>
            <div class="bg-amber-500/10 border border-amber-500/20 rounded-md px-4 py-3 label-mono text-[10px] text-amber-700">
                La tabla de secciones no existe aún. Ejecuta la migración <code>migrate.mysql.sql</code> o reinstala el módulo.
            </div>
        <?php else: ?>
        <form hx-post="<?php echo $adminBase . '&action=section_visibility_save'; ?>" hx-target="#main-content">
            <input type="hidden" name="all_sections" value="<?php echo s(implode(',', array_column($profileSections, 'slug'))); ?>">
            <div class="space-y-2 mb-4">
                <div class="grid grid-cols-12 gap-2 px-3 py-1 label-mono text-[9px] text-secondary">
                    <span class="col-span-1 text-center">Visible</span>
                    <span class="col-span-5">Sección</span>
                    <span class="col-span-3">Tipo</span>
                    <span class="col-span-3"></span>
                </div>
                <?php foreach ($profileSections as $sec): ?>
                    <?php
                    $isLocked  = ($sec['slug'] === 'perfil'); // Perfil cannot be hidden
                    $isVisible = (bool)$sec['visible'];
                    $isSystem  = (bool)$sec['is_system'];
                    $dataCount = $sectionDataCounts[$sec['id']] ?? 0;
                    ?>
                    <div class="grid grid-cols-12 gap-2 items-center px-3 py-2.5 rounded-md border border-secondary/5 bg-neutral/10 <?php echo !$isVisible ? 'opacity-60' : ''; ?>">
                        <div class="col-span-1 flex justify-center">
                            <?php if ($isLocked): ?>
                                <input type="checkbox" name="visible[]" value="<?php echo s($sec['slug']); ?>" checked disabled
                                       class="w-4 h-4 rounded border border-secondary/30 opacity-50 cursor-not-allowed" title="La sección Perfil es obligatoria">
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
                            <?php if (!$isSystem): ?>
                                <button type="button"
                                        onclick="colEditSection(<?php echo (int)$sec['id']; ?>, '<?php echo addslashes(s($sec['nombre'])); ?>', '<?php echo addslashes(s($sec['icono'] ?? '')); ?>', <?php echo (int)$sec['orden']; ?>)"
                                        class="px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary">
                                    Editar
                                </button>
                                <form hx-post="<?php echo $adminBase . '&action=custom_section_delete'; ?>"
                                      hx-target="#main-content"
                                      hx-confirm="<?php $warn = $dataCount > 0 ? "ATENCIÓN: Esta sección tiene {$dataCount} dato(s) guardado(s) que se perderán permanentemente.\n\n" : ''; echo addslashes($warn . '¿Eliminar la sección «' . $sec['nombre'] . '»? Se eliminarán también todos sus campos y datos. Esta acción no se puede deshacer.'); ?>"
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
    </section>

    <?php else: ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5">
        <p class="label-mono text-[10px] text-secondary">La configuración de tipos y estados es accesible solo para administradores.</p>
    </section>
    <?php endif; ?>
</div>

<script data-fragment-script="colaboradores-admin-1">
function colEditTipo(id, nombre) {
    document.getElementById('col-edit-tipo-id').value = id;
    document.getElementById('col-edit-tipo-nombre').value = nombre;
    document.getElementById('col-form-tipo').classList.add('hidden');
    document.getElementById('col-edit-tipo-modal').classList.remove('hidden');
    document.getElementById('col-edit-tipo-modal').scrollIntoView({behavior:'smooth', block:'nearest'});
}
function colEditSection(id, nombre, icono, orden) {
    document.getElementById('col-edit-section-id').value = id;
    document.getElementById('col-edit-section-nombre').value = nombre;
    document.getElementById('col-edit-section-icono').value = icono;
    document.getElementById('col-edit-section-orden').value = orden;
    document.getElementById('col-form-section').classList.add('hidden');
    document.getElementById('col-edit-section-modal').classList.remove('hidden');
    document.getElementById('col-edit-section-modal').scrollIntoView({behavior:'smooth', block:'nearest'});
}
function colEditEstado(id, nombre, color, showCard) {
    document.getElementById('col-edit-estado-id').value = id;
    document.getElementById('col-edit-estado-nombre').value = nombre;
    document.getElementById('col-edit-estado-color').value = color;
    document.getElementById('col-edit-estado-card').checked = showCard;
    document.getElementById('col-form-estado').classList.add('hidden');
    document.getElementById('col-edit-estado-modal').classList.remove('hidden');
    document.getElementById('col-edit-estado-modal').scrollIntoView({behavior:'smooth', block:'nearest'});
}
</script>

<script data-fragment-script="col-guide-steps-admin">
window.colGuideSteps = window.colGuideSteps || {};
window.colGuideSteps.admin = [
  { sel: null, title: 'Colaboradores · Admin', text: 'Panel de administración del módulo: estadísticas globales, catálogos de tipos y estados de colaborador, y qué secciones se ven en la ficha de cada colaborador. Solo accesible con permiso de gestión.' },
  { sel: '#col-guide-admin-kpis', title: 'Estadísticas globales', text: 'Colaboradores activos e inactivos/de baja, contratos activos y empresas registradas en todo el módulo (no de un colaborador en concreto).' },
  { sel: '#col-guide-tipos', title: 'Tipos de colaborador', text: 'El catálogo que rellena el selector «Tipo» al crear o editar un colaborador (comercial, freelance, empleado…). Un tipo solo se puede eliminar si ningún colaborador lo tiene asignado.' },
  { sel: '#col-guide-estados', title: 'Estados de colaborador', text: 'Cada estado tiene un color de etiqueta y puede mostrarse u ocultarse como tarjeta KPI en el listado principal («Mostrar/Ocultar tarjeta»). Igual que los tipos, no se puede borrar un estado en uso.' },
  { sel: '#col-guide-secciones', title: 'Secciones de la ficha', text: 'Marca qué pestañas ven los usuarios en la ficha de colaborador (la de «Perfil» no se puede ocultar) y añade secciones personalizadas propias con su icono y posición. Desde el icono de engranaje de cada pestaña en la ficha se controla además qué campos son visibles u obligatorios en esa sección.' }
];
</script>
<?php echo col_guide_engine_js(); ?>
<script data-fragment-script="col-ux-init">
(function () {
  'use strict';
  function colUxInit(root) {
    if (!root || root.dataset.colUxInited === '1') return;
    root.dataset.colUxInited = '1';

    /* ── 1. Tabulator: Enter avanza al campo siguiente ── */
    root.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var el = e.target;
      if (!el || !['INPUT', 'SELECT'].includes(el.tagName)) return;
      var t = (el.type || '').toLowerCase();
      if (['submit','button','reset','checkbox','radio','file'].includes(t)) return;
      var form = el.closest('form');
      if (!form) return;
      e.preventDefault();
      var sel = 'input:not([type="hidden"]):not([type="submit"]):not([type="button"])' +
                ':not([type="reset"]):not([type="checkbox"]):not([type="radio"]):not([type="file"]),' +
                'select,textarea';
      var fields = Array.from(form.querySelectorAll(sel)).filter(function (f) {
        return !f.disabled && f.offsetParent !== null;
      });
      var i = fields.indexOf(el);
      if (i >= 0 && i < fields.length - 1) {
        var nxt = fields[i + 1];
        nxt.focus();
        if (nxt.tagName === 'INPUT' && !['date','time','datetime-local','color','range'].includes(nxt.type)) {
          try { nxt.select(); } catch (_) {}
        }
      }
    });

    /* ── 2. Motion One: pop en botones de envío ── */
    root.querySelectorAll('button[type="submit"]:not([data-motion-pop])').forEach(function (b) {
      b.setAttribute('data-motion-pop', '1');
    });

    /* ── 3. Motion One: reveal en secciones de formulario ── */
    root.querySelectorAll('section:not([data-motion-reveal])').forEach(function (s) {
      s.setAttribute('data-motion-reveal', '1');
    });

    /* ── 4. AutoAnimate: listas dinámicas cortas ── */
    root.querySelectorAll('.space-y-2,.space-y-1').forEach(function (list) {
      if (!list.dataset.autoAnimate && !list.querySelector('table')) {
        list.setAttribute('data-auto-animate', '1');
      }
    });

    /* ── 5. Activar wrappers del core si están disponibles ── */
    if (window.CoreMotion && typeof window.CoreMotion.mount === 'function') window.CoreMotion.mount(root);
    if (window.CoreAutoAnimate && typeof window.CoreAutoAnimate.mount === 'function') window.CoreAutoAnimate.mount(root);
  }

  /* Init inmediato en carga del fragmento */
  document.querySelectorAll('[data-module-root]').forEach(colUxInit);

  /* Un único listener htmx:afterSwap por sesión de página */
  if (!document._colUxHtmx) {
    document._colUxHtmx = true;
    document.addEventListener('htmx:afterSwap', function () {
      document.querySelectorAll('[data-module-root]').forEach(colUxInit);
    });
  }
})();
</script>
