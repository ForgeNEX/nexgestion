<?php
/** @var PDO $pdo */
$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('proveedores', 'prov_section_settings.gestionar', $groupId)
    : true;
if (!$isAdmin) {
    echo '<p class="label-mono text-[10px] text-red-700 p-6">Acceso denegado.</p>';
    return;
}

$flash   = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$seccion = trim($_GET['seccion'] ?? '');
$provId  = (int)($_GET['provId'] ?? 0);

// Secciones permitidas: sistema + personalizadas
$allowedSections = ['datos', 'contactos', 'productos', 'pedidos', 'documentos', 'evaluacion'];
try {
    $st = $pdo->query('SELECT slug FROM prov_profile_sections');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if (!in_array($slug, $allowedSections, true)) $allowedSections[] = $slug;
    }
} catch (Throwable $e) {}

if (!in_array($seccion, $allowedSections, true)) {
    echo '<p class="label-mono text-[10px] text-red-700 p-6">Sección no válida.</p>';
    return;
}

$sectionLabels = [
    'datos'      => 'Datos',
    'contactos'  => 'Contactos',
    'productos'  => 'Productos',
    'pedidos'    => 'Pedidos',
    'documentos' => 'Documentos',
    'evaluacion' => 'Evaluación',
];

// Definición de campos por sección (system_required = no puede hacerse opcional)
$sectionFieldDefs = [
    'datos' => [
        ['name' => 'nombre',             'label' => 'Nombre / Razón Social',        'system_required' => true],
        ['name' => 'nif_cif',            'label' => 'NIF / CIF',                    'system_required' => false],
        ['name' => 'telefono',           'label' => 'Teléfono',                     'system_required' => false],
        ['name' => 'email',              'label' => 'Email',                        'system_required' => false],
        ['name' => 'persona_contacto',   'label' => 'Persona de contacto',          'system_required' => false],
        ['name' => 'ciudad',             'label' => 'Ciudad',                       'system_required' => false],
        ['name' => 'provincia',          'label' => 'Provincia',                    'system_required' => false],
        ['name' => 'direccion',          'label' => 'Dirección',                    'system_required' => false],
        ['name' => 'web',                'label' => 'Página web',                   'system_required' => false],
        ['name' => 'forma_pago',         'label' => 'Forma de pago',                'system_required' => false],
        ['name' => 'plazo_entrega_dias', 'label' => 'Plazo de entrega (días)',       'system_required' => false],
        ['name' => 'sector',             'label' => 'Sector / Actividad',           'system_required' => false],
        ['name' => 'calificacion',       'label' => 'Calificación / Rating',        'system_required' => false],
        ['name' => 'notas_internas',     'label' => 'Notas internas',               'system_required' => false],
        ['name' => 'fecha_alta',         'label' => 'Fecha de alta',                'system_required' => true],
        ['name' => 'estado',             'label' => 'Estado',                       'system_required' => true],
    ],
    'contactos' => [
        ['name' => 'nombre',    'label' => 'Nombre del contacto', 'system_required' => true],
        ['name' => 'cargo',     'label' => 'Cargo',               'system_required' => false],
        ['name' => 'telefono',  'label' => 'Teléfono',            'system_required' => false],
        ['name' => 'email',     'label' => 'Email',               'system_required' => false],
        ['name' => 'principal', 'label' => 'Contacto principal',  'system_required' => false],
    ],
    'productos' => [
        ['name' => 'nombre',         'label' => 'Nombre del producto (campo clave)',  'system_required' => true],
        ['name' => 'codigo',         'label' => 'Código / SKU',                       'system_required' => false],
        ['name' => 'precio_compra',  'label' => 'Precio de compra',                   'system_required' => false],
        ['name' => 'moneda',         'label' => 'Moneda',                             'system_required' => false],
        ['name' => 'categoria',      'label' => 'Categoría (oculto por defecto)',      'system_required' => false],
        ['name' => 'stock_minimo',   'label' => 'Stock mínimo (oculto por defecto)',   'system_required' => false],
        ['name' => 'plazo_entrega',  'label' => 'Lead time / Plazo de entrega',        'system_required' => false],
        ['name' => 'disponibilidad', 'label' => 'Disponibilidad',                     'system_required' => true],
    ],
    'pedidos' => [
        ['name' => 'numero_pedido', 'label' => 'Número de pedido', 'system_required' => true],
        ['name' => 'fecha_pedido',  'label' => 'Fecha',            'system_required' => true],
        ['name' => 'estado',        'label' => 'Estado',           'system_required' => true],
        ['name' => 'total',         'label' => 'Total',            'system_required' => false],
        ['name' => 'notas',         'label' => 'Notas',            'system_required' => false],
    ],
    'documentos' => [
        ['name' => 'nombre',           'label' => 'Nombre del documento',     'system_required' => true],
        ['name' => 'tipo',             'label' => 'Tipo de documento',        'system_required' => false],
        ['name' => 'fecha_subida',     'label' => 'Fecha de subida',          'system_required' => true],
        ['name' => 'archivo',          'label' => 'Archivo',                  'system_required' => true],
        ['name' => 'descripcion',      'label' => 'Descripción',              'system_required' => false],
    ],
    'evaluacion' => [
        ['name' => 'calificacion',  'label' => 'Calificación (campo clave evaluación)', 'system_required' => true],
        ['name' => 'tipo',          'label' => 'Tipo de evaluación',                    'system_required' => false],
        ['name' => 'comentarios',   'label' => 'Comentarios',                           'system_required' => false],
        ['name' => 'fecha',         'label' => 'Fecha de evaluación (oculta por defecto)','system_required' => false],
        ['name' => 'inc_tipo',      'label' => 'Tipo de incidencia (oculto por defecto)','system_required' => false],
        ['name' => 'inc_severidad', 'label' => 'Severidad incidencia (oculta por defecto)','system_required' => false],
        ['name' => 'inc_estado',    'label' => 'Estado incidencia',                     'system_required' => false],
        ['name' => 'inc_desc',      'label' => 'Descripción incidencia',                'system_required' => false],
    ],
];

$fields = $sectionFieldDefs[$seccion] ?? [];

// Cargar configuración actual
$currentSettings = [];
try {
    $st = $pdo->prepare('SELECT campo, visible, requerido FROM prov_section_settings WHERE seccion = ?');
    $st->execute([$seccion]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $currentSettings[$r['campo']] = ['visible' => (bool)$r['visible'], 'requerido' => (bool)$r['requerido']];
    }
} catch (Throwable $e) {}

// Cargar campos personalizados de esta sección
$customFields = [];
try {
    $st = $pdo->prepare('SELECT * FROM prov_section_cf WHERE seccion = ? ORDER BY orden ASC');
    $st->execute([$seccion]);
    $customFields = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$returnUrl   = $provId > 0 ? 'router.php?view=proveedores_perfil&id=' . $provId . '&tab=' . $seccion : 'router.php?view=proveedores_ajustes';
$settingsUrl = 'router.php?view=prov_section_settings&seccion=' . urlencode($seccion) . '&provId=' . $provId;

$tipoFieldLabels = [
    'text'     => 'Texto',
    'number'   => 'Número',
    'date'     => 'Fecha',
    'dropdown' => 'Desplegable',
    'textarea' => 'Área de texto',
    'checkbox' => 'Casilla (sí/no)',
    'email'    => 'Email',
    'url'      => 'URL',
    'phone'    => 'Teléfono',
    'file'     => 'Archivo',
];
?>
<div data-module-root="prov_section_settings" class="space-y-5">

    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="label-mono text-[10px] text-secondary mb-0.5">Configuración de sección · Proveedores</p>
            <h3 class="text-lg font-display font-bold text-primary"><?php echo $sectionLabels[$seccion] ?? s($seccion); ?></h3>
            <p class="label-mono text-[9px] text-secondary mt-0.5">Los cambios afectan a todos los proveedores del sistema.</p>
        </div>
        <a hx-get="<?php echo $returnUrl; ?>" hx-target="#main-content"
           class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer whitespace-nowrap inline-flex items-center gap-1">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver<?php echo $provId > 0 ? ' al proveedor' : ' a Ajustes'; ?>
        </a>
    </div>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'Configuración guardada.')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error.')); ?></div>
    <?php endif; ?>

    <!-- Visibilidad de campos originales -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h4 class="font-display font-bold text-primary uppercase text-sm"><i data-lucide="eye" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Visibilidad de campos originales</h4>
        <?php if (empty($fields)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay campos configurables en esta sección.</p>
        <?php else: ?>
        <form hx-post="<?php echo $settingsUrl . '&action=profile_field_settings_save'; ?>" hx-target="#main-content">
            <input type="hidden" name="seccion" value="<?php echo s($seccion); ?>">
            <input type="hidden" name="all_campos" value="<?php echo s(implode(',', array_column($fields, 'name'))); ?>">
            <!-- Dos columnas de tarjetas compactas: cada campo con su propia configuración -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <?php foreach ($fields as $f): ?>
                    <?php
                    $isVisible  = $currentSettings[$f['name']]['visible']  ?? true;
                    $isRequired = $currentSettings[$f['name']]['requerido'] ?? false;
                    $sysReq     = $f['system_required'];
                    ?>
                    <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/10 <?php echo !$isVisible ? 'opacity-50' : ''; ?>">
                        <div class="min-w-0">
                            <p class="text-sm text-primary truncate"><?php echo s($f['label']); ?></p>
                            <span class="label-mono text-[8px] <?php echo $sysReq ? 'text-tertiary' : 'text-secondary/60'; ?>"><?php echo $sysReq ? 'Sistema · obligatorio' : 'Opcional'; ?></span>
                        </div>
                        <div class="flex items-center gap-4 shrink-0">
                            <label class="flex flex-col items-center gap-1 cursor-pointer" title="Visible en la ficha">
                                <span class="label-mono text-[8px] text-secondary uppercase">Visible</span>
                                <input type="checkbox" name="visible[<?php echo s($f['name']); ?>]"
                                       <?php echo $isVisible ? 'checked' : ''; ?>
                                       class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                            </label>
                            <label class="flex flex-col items-center gap-1 <?php echo $sysReq ? '' : 'cursor-pointer'; ?>" title="<?php echo $sysReq ? 'Obligatorio del sistema' : 'Marcar como obligatorio'; ?>">
                                <span class="label-mono text-[8px] text-secondary uppercase">Oblig.</span>
                                <?php if (!$sysReq): ?>
                                    <input type="checkbox" name="requerido[<?php echo s($f['name']); ?>]"
                                           <?php echo $isRequired ? 'checked' : ''; ?>
                                           class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                                <?php else: ?>
                                    <span class="inline-flex items-center justify-center w-4 h-4 rounded bg-tertiary/20 border border-tertiary/30 label-mono text-[7px] text-tertiary">R</span>
                                <?php endif; ?>
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar configuración</button>
            </div>
        </form>
        <?php endif; ?>
    </section>

    <!-- Campos personalizados de esta sección -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h4 class="font-display font-bold text-primary uppercase text-sm"><i data-lucide="list-plus" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Campos personalizados</h4>
            <button onclick="provScfNewForm()"
                    class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i> Añadir campo</button>
        </div>

        <div id="prov-scf-form" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20 space-y-3">
            <p id="prov-scf-form-title" class="label-mono text-[10px] text-secondary uppercase"></p>
            <form id="prov-scf-form-el" hx-post="<?php echo $settingsUrl . '&action=section_cf_save'; ?>" hx-target="#main-content">
                <input type="hidden" name="seccion" value="<?php echo s($seccion); ?>">
                <input type="hidden" name="id" id="prov-scf-id" value="0">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre del campo *</label>
                        <input type="text" name="campo_label" id="prov-scf-label" required maxlength="200" placeholder="Ej: Número de proveedor"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo de campo</label>
                        <select name="campo_tipo" id="prov-scf-tipo"
                                onchange="document.getElementById('prov-scf-opts-wrap').classList.toggle('hidden', this.value!=='dropdown')"
                                class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <?php foreach ($tipoFieldLabels as $v => $l): ?>
                                <option value="<?php echo $v; ?>"><?php echo $l; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="prov-scf-opts-wrap" class="md:col-span-2 hidden space-y-2">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Opciones (mínimo 1)</label>
                        <div id="prov-scf-opts-container" class="space-y-2">
                            <div class="flex gap-2">
                                <input type="text" name="opciones[]" placeholder="Primera opción" maxlength="200"
                                       class="flex-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                                <button type="button" class="px-2 py-1 text-secondary label-mono text-[10px] opacity-40 cursor-not-allowed inline-flex items-center" disabled><i data-lucide="x" class="w-3.5 h-3.5"></i></button>
                            </div>
                        </div>
                        <button type="button" onclick="provScfAddOption()"
                                class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i> Añadir opción</button>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" name="requerido" id="prov-scf-req"
                               class="w-4 h-4 rounded border border-secondary/30">
                        <label for="prov-scf-req" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Campo obligatorio</label>
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="provScfCancelForm()"
                            class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
                    <button type="submit" id="prov-scf-submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Crear campo</button>
                </div>
            </form>
        </div>

        <?php if (empty($customFields)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay campos personalizados en esta sección.</p>
        <?php else: ?>
            <form hx-post="<?php echo $settingsUrl . '&action=section_cf_settings_save'; ?>" hx-target="#main-content">
                <input type="hidden" name="seccion" value="<?php echo s($seccion); ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    <?php foreach ($customFields as $cf): ?>
                    <?php
                    $cfVisible   = isset($cf['visible']) ? (bool)$cf['visible'] : true;
                    $cfRequerido = (bool)$cf['requerido'];
                    $sep  = strpos($cf['opciones'] ?? '', '||') !== false ? '||' : ',';
                    $opts = $cf['opciones'] ? array_filter(array_map('trim', explode($sep, $cf['opciones']))) : [];
                    ?>
                    <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/10 <?php echo !$cfVisible ? 'opacity-50' : ''; ?>">
                        <div class="min-w-0">
                            <p class="text-sm text-primary font-semibold truncate"><?php echo s((string)$cf['campo_label']); ?></p>
                            <p class="label-mono text-[8px] text-secondary truncate">
                                <?php echo $tipoFieldLabels[$cf['campo_tipo']] ?? s($cf['campo_tipo']); ?>
                                <?php if (!empty($opts)): ?> · <?php echo s(implode(', ', $opts)); ?><?php endif; ?>
                            </p>
                        </div>
                        <div class="flex items-center gap-4 shrink-0">
                            <label class="flex flex-col items-center gap-1 cursor-pointer" title="Visible en la ficha">
                                <span class="label-mono text-[8px] text-secondary uppercase">Visible</span>
                                <input type="checkbox" name="cf_visible[<?php echo (int)$cf['id']; ?>]"
                                       <?php echo $cfVisible ? 'checked' : ''; ?>
                                       class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                            </label>
                            <label class="flex flex-col items-center gap-1 cursor-pointer" title="Marcar como obligatorio">
                                <span class="label-mono text-[8px] text-secondary uppercase">Oblig.</span>
                                <input type="checkbox" name="cf_requerido[<?php echo (int)$cf['id']; ?>]"
                                       <?php echo $cfRequerido ? 'checked' : ''; ?>
                                       class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                            </label>
                            <button type="button"
                                    onclick='provScfEditForm(<?php echo (int)$cf['id']; ?>, <?php echo json_encode((string)$cf['campo_label'], JSON_HEX_APOS | JSON_HEX_QUOT); ?>, <?php echo json_encode((string)$cf['campo_tipo'], JSON_HEX_APOS | JSON_HEX_QUOT); ?>, <?php echo $cfRequerido ? 'true' : 'false'; ?>, <?php echo json_encode(array_values($opts), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Editar campo">
                                <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                            </button>
                            <button type="button" hx-post="<?php echo $settingsUrl . '&action=section_cf_delete'; ?>"
                                    hx-target="#main-content"
                                    hx-confirm="¿Eliminar el campo «<?php echo s((string)$cf['campo_label']); ?>»? Se eliminarán también todos los datos guardados en este campo."
                                    hx-vals='{"id":"<?php echo (int)$cf['id']; ?>"}'
                                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Eliminar campo">
                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar visibilidad</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
</div>

<script data-fragment-script="proveedores-section-settings-1">
(function() {
    window.provScfAddOption = function(value) {
        var container = document.getElementById('prov-scf-opts-container');
        var count = container.querySelectorAll('input[name="opciones[]"]').length;
        var div = document.createElement('div');
        div.className = 'flex gap-2';
        div.innerHTML = '<input type="text" name="opciones[]" placeholder="Opción ' + (count + 1) + '" maxlength="200" class="flex-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">'
                      + '<button type="button" onclick="this.parentElement.remove()" class="px-2 py-1 text-red-700 label-mono text-[10px] hover:opacity-80">&times;</button>';
        container.appendChild(div);
        if (value) div.querySelector('input').value = value;
    };

    function provScfResetOptions() {
        var container = document.getElementById('prov-scf-opts-container');
        container.innerHTML = '';
        provScfAddOption();
    }

    window.provScfNewForm = function() {
        document.getElementById('prov-scf-id').value = '0';
        document.getElementById('prov-scf-label').value = '';
        document.getElementById('prov-scf-tipo').value = 'text';
        document.getElementById('prov-scf-req').checked = false;
        provScfResetOptions();
        document.getElementById('prov-scf-opts-wrap').classList.add('hidden');
        document.getElementById('prov-scf-form-title').textContent = '';
        document.getElementById('prov-scf-submit').textContent = 'Crear campo';
        document.getElementById('prov-scf-form').classList.remove('hidden');
    };

    window.provScfEditForm = function(id, label, tipo, requerido, opciones) {
        document.getElementById('prov-scf-id').value = String(id);
        document.getElementById('prov-scf-label').value = label || '';
        document.getElementById('prov-scf-tipo').value = tipo || 'text';
        document.getElementById('prov-scf-req').checked = !!requerido;
        provScfResetOptions();
        if (tipo === 'dropdown' && Array.isArray(opciones) && opciones.length) {
            var container = document.getElementById('prov-scf-opts-container');
            container.innerHTML = '';
            opciones.forEach(function(opt) { provScfAddOption(opt); });
        }
        document.getElementById('prov-scf-opts-wrap').classList.toggle('hidden', tipo !== 'dropdown');
        document.getElementById('prov-scf-form-title').textContent = 'Editando: ' + (label || '');
        document.getElementById('prov-scf-submit').textContent = 'Guardar cambios';
        document.getElementById('prov-scf-form').classList.remove('hidden');
        document.getElementById('prov-scf-form').scrollIntoView({behavior: 'smooth', block: 'nearest'});
    };

    window.provScfCancelForm = function() {
        document.getElementById('prov-scf-form').classList.add('hidden');
        provScfNewForm();
        document.getElementById('prov-scf-form').classList.add('hidden');
    };
})();
</script>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
