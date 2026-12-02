<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/guide.php';
$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'col_section_settings.gestionar', $groupId)
    : false;
if (!$isAdmin) {
    echo '<p class="label-mono text-[10px] text-red-700">Acceso denegado.</p>';
    return;
}

$flash   = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$seccion = trim($_GET['seccion'] ?? '');
$colId   = (int)($_GET['colId'] ?? 0);

// Build allowed sections dynamically (system + custom)
$allowedSections = ['perfil', 'empresa', 'rol', 'contratos', 'evaluacion', 'facturacion', 'dashboard', 'clientes'];
try {
    $st = $pdo->query('SELECT slug FROM col_profile_sections');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if (!in_array($slug, $allowedSections, true)) $allowedSections[] = $slug;
    }
} catch (Throwable $e) {}

if (!in_array($seccion, $allowedSections, true)) {
    echo '<p class="label-mono text-[10px] text-red-700">Sección no válida.</p>';
    return;
}

$sectionLabels = [
    'perfil'      => 'Perfil',
    'empresa'     => 'Empresa',
    'rol'         => 'Rol y Función',
    'contratos'   => 'Contratos',
    'evaluacion'  => 'Evaluación',
    'facturacion' => 'Facturación',
    'dashboard'   => 'Dashboard',
    'clientes'    => 'Clientes',
];

// Field definitions per section (system_required = cannot be made optional)
$sectionFieldDefs = [
    'perfil' => [
        ['name' => 'nombre',           'label' => 'Nombre',                     'system_required' => true],
        ['name' => 'apellidos',        'label' => 'Apellidos',                  'system_required' => false],
        ['name' => 'dni_nie',          'label' => 'DNI / NIE / Pasaporte',      'system_required' => false],
        ['name' => 'fecha_nacimiento', 'label' => 'Fecha de nacimiento',        'system_required' => false],
        ['name' => 'nacionalidad',     'label' => 'Nacionalidad',               'system_required' => false],
        ['name' => 'telefono',         'label' => 'Teléfono',                   'system_required' => true],
        ['name' => 'email_personal',   'label' => 'Email personal',             'system_required' => true],
        ['name' => 'email_corporativo','label' => 'Email corporativo',          'system_required' => false],
        ['name' => 'cargo',            'label' => 'Cargo / Puesto',             'system_required' => true],
        ['name' => 'departamento',     'label' => 'Departamento',               'system_required' => false],
        ['name' => 'codigo_interno',   'label' => 'Código interno',             'system_required' => false],
        ['name' => 'zona_geografica',  'label' => 'Zona geográfica',            'system_required' => false],
        ['name' => 'fecha_alta',       'label' => 'Fecha de alta',              'system_required' => true],
        ['name' => 'foto_url',         'label' => 'Foto de perfil',             'system_required' => false],
        ['name' => 'tipo',             'label' => 'Tipo de colaborador',        'system_required' => true],
        ['name' => 'estado',           'label' => 'Estado',                     'system_required' => true],
        ['name' => 'direccion',        'label' => 'Dirección',                  'system_required' => false],
        ['name' => 'especializacion',  'label' => 'Área de especialización',    'system_required' => false],
    ],
    'empresa' => [
        ['name' => 'nombre',           'label' => 'Razón social / Nombre',      'system_required' => true],
        ['name' => 'cif',              'label' => 'CIF / NIF empresa',          'system_required' => false],
        ['name' => 'razon_social',     'label' => 'Nombre legal completo',      'system_required' => false],
        ['name' => 'telefono',         'label' => 'Teléfono empresa',           'system_required' => false],
        ['name' => 'email',            'label' => 'Email empresa',              'system_required' => false],
        ['name' => 'web',              'label' => 'Web corporativa',            'system_required' => false],
        ['name' => 'sector',           'label' => 'Sector / Industria',         'system_required' => false],
        ['name' => 'num_empleados',    'label' => 'Nº de empleados',           'system_required' => false],
        ['name' => 'persona_contacto', 'label' => 'Persona de contacto',        'system_required' => false],
        ['name' => 'estado',           'label' => 'Estado empresa',             'system_required' => false],
        ['name' => 'domicilio_fiscal', 'label' => 'Domicilio fiscal',           'system_required' => false],
    ],
    'rol' => [
        ['name' => 'categoria',            'label' => 'Categoría',                  'system_required' => false],
        ['name' => 'rol_proyecto',         'label' => 'Rol en proyecto',            'system_required' => false],
        ['name' => 'nivel_acceso_crm',     'label' => 'Nivel de acceso al CRM',     'system_required' => false],
        ['name' => 'manager_id',           'label' => 'Responsable / Manager',      'system_required' => false],
        ['name' => 'prioridad',            'label' => 'Prioridad',                  'system_required' => false],
        ['name' => 'tipo_tarifa',          'label' => 'Tipo de tarifa',             'system_required' => false],
        ['name' => 'comision_tarifa',      'label' => 'Importe / % comisión',       'system_required' => false],
        ['name' => 'especializacion_tags', 'label' => 'Especialización (etiquetas)','system_required' => false],
    ],
    'contratos' => [
        ['name' => 'tipo',        'label' => 'Tipo de contrato', 'system_required' => true],
        ['name' => 'estado',      'label' => 'Estado contrato',  'system_required' => false],
        ['name' => 'fecha_inicio','label' => 'Fecha inicio',     'system_required' => true],
        ['name' => 'fecha_fin',   'label' => 'Fecha fin',        'system_required' => false],
        ['name' => 'archivo_url', 'label' => 'URL del archivo',  'system_required' => false],
        ['name' => 'notas',       'label' => 'Notas',            'system_required' => false],
    ],
    'evaluacion' => [
        ['name' => 'rating',      'label' => 'Puntuación',               'system_required' => true],
        ['name' => 'periodo',     'label' => 'Período',                  'system_required' => false],
        ['name' => 'comentarios', 'label' => 'Comentarios',              'system_required' => false],
        ['name' => 'hito_fecha',  'label' => 'Fecha del hito',           'system_required' => false],
        ['name' => 'hito_desc',   'label' => 'Descripción del hito',     'system_required' => false],
        ['name' => 'inc_fecha',   'label' => 'Fecha de incidencia',      'system_required' => false],
        ['name' => 'inc_estado',  'label' => 'Estado de incidencia',     'system_required' => false],
        ['name' => 'inc_desc',    'label' => 'Descripción incidencia',   'system_required' => false],
    ],
    'facturacion' => [
        ['name' => 'pago_concepto', 'label' => 'Concepto (pago)',       'system_required' => true],
        ['name' => 'pago_importe',  'label' => 'Importe (pago)',        'system_required' => true],
        ['name' => 'pago_fecha',    'label' => 'Fecha de pago',         'system_required' => true],
        ['name' => 'pago_estado',   'label' => 'Estado (pago)',         'system_required' => false],
        ['name' => 'fac_num',       'label' => 'Número de factura',     'system_required' => true],
        ['name' => 'fac_fecha',     'label' => 'Fecha (factura)',        'system_required' => true],
        ['name' => 'fac_importe',   'label' => 'Importe (factura)',      'system_required' => true],
        ['name' => 'fac_estado',    'label' => 'Estado (factura)',       'system_required' => false],
        ['name' => 'fac_archivo',   'label' => 'URL archivo (factura)', 'system_required' => false],
    ],
    'dashboard' => [
        ['name' => 'kpi_total',      'label' => 'Total colaboradores',           'system_required' => false],
        ['name' => 'kpi_activos',    'label' => 'Colaboradores activos',          'system_required' => false],
        ['name' => 'kpi_contratos',  'label' => 'Contratos próximos a vencer',   'system_required' => false],
        ['name' => 'kpi_pagado',     'label' => 'Pagado este mes',               'system_required' => false],
        ['name' => 'chart_tipo',     'label' => 'Distribución por tipo',         'system_required' => false],
        ['name' => 'chart_contratos','label' => 'Lista contratos vencimiento',   'system_required' => false],
    ],
    'clientes' => [
        ['name' => 'tipo_relacion',    'label' => 'Tipo de relación',     'system_required' => false],
        ['name' => 'fecha_vinculacion','label' => 'Fecha de vinculación', 'system_required' => true],
        ['name' => 'estado',           'label' => 'Estado relación',      'system_required' => false],
    ],
];

$fields = $sectionFieldDefs[$seccion] ?? [];

// Load current settings
$currentSettings = [];
try {
    $st = $pdo->prepare('SELECT campo, visible, requerido FROM col_section_settings WHERE seccion = ?');
    $st->execute([$seccion]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $currentSettings[$r['campo']] = ['visible' => (bool)$r['visible'], 'requerido' => (bool)$r['requerido']];
    }
} catch (Throwable $e) {}

// Load custom fields for this section
$customFields = [];
try {
    $st = $pdo->prepare('SELECT * FROM col_custom_fields WHERE seccion = ? ORDER BY orden ASC');
    $st->execute([$seccion]);
    $customFields = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$returnUrl = $colId > 0
    ? 'router.php?view=colaboradores_perfil&id=' . $colId . '&tab=' . $seccion
    : 'router.php?view=colaboradores_panel';
$settingsUrl = 'router.php?view=col_section_settings&seccion=' . $seccion . '&colId=' . $colId;

$tipoFieldLabels = ['text' => 'Texto', 'number' => 'Número', 'date' => 'Fecha', 'dropdown' => 'Desplegable', 'textarea' => 'Área de texto', 'checkbox' => 'Casilla (sí/no)'];
?>
<div data-module-root="col_section_settings" class="space-y-5">

    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="label-mono text-[10px] text-secondary mb-0.5">Configuración de sección</p>
            <h3 class="text-lg font-display font-bold text-primary"><?php echo $sectionLabels[$seccion] ?? $seccion; ?></h3>
            <p class="label-mono text-[9px] text-secondary mt-0.5">Los cambios afectan a todos los colaboradores del sistema.</p>
        </div>
        <div class="flex items-center gap-2">
        <?php if ($colId > 0): ?>
        <a hx-get="<?php echo $returnUrl; ?>" hx-target="#main-content"
           class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer whitespace-nowrap">
            ← Volver al perfil
        </a>
        <?php endif; ?>
        <?php echo col_guide_button('section_settings'); ?>
        </div>
    </div>

    <!-- Flash -->
    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'Configuración guardada.')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error.')); ?></div>
    <?php endif; ?>

    <!-- 1. Campos originales del sistema -->
    <section id="col-guide-campos" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h4 class="font-display font-bold text-primary uppercase text-sm">Visibilidad de campos originales</h4>
        <?php if (empty($fields)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay campos configurables en esta sección.</p>
        <?php else: ?>
        <form hx-post="<?php echo $settingsUrl . '&action=section_settings_save'; ?>" hx-target="#main-content">
            <input type="hidden" name="seccion" value="<?php echo s($seccion); ?>">
            <input type="hidden" name="all_campos" value="<?php echo s(implode(',', array_column($fields, 'name'))); ?>">
            <div class="space-y-2">
                <div class="grid grid-cols-12 gap-2 px-3 py-1 label-mono text-[9px] text-secondary">
                    <span class="col-span-5">Campo</span>
                    <span class="col-span-2 text-center">Visible</span>
                    <span class="col-span-2 text-center">Obligatorio</span>
                    <span class="col-span-3"></span>
                </div>
                <?php foreach ($fields as $f): ?>
                    <?php
                    $isVisible  = $currentSettings[$f['name']]['visible']  ?? true;
                    $isRequired = $currentSettings[$f['name']]['requerido'] ?? false;
                    $sysReq     = $f['system_required'];
                    ?>
                    <div class="grid grid-cols-12 gap-2 items-center px-3 py-2 rounded-md <?php echo !$isVisible ? 'opacity-50' : ''; ?> border border-secondary/5 bg-neutral/10">
                        <div class="col-span-5">
                            <p class="text-sm text-primary"><?php echo s($f['label']); ?></p>
                            <?php if ($sysReq): ?>
                                <span class="label-mono text-[9px] text-secondary">Campo del sistema</span>
                            <?php endif; ?>
                        </div>
                        <div class="col-span-2 flex justify-center">
                            <input type="checkbox" name="visible[<?php echo s($f['name']); ?>]"
                                   <?php echo $isVisible ? 'checked' : ''; ?>
                                   class="w-4 h-4 rounded border border-secondary/30 cursor-pointer"
                                   title="<?php echo $sysReq ? 'Los campos obligatorios del sistema pueden ocultarse pero no eliminarse' : ''; ?>">
                        </div>
                        <div class="col-span-2 flex justify-center">
                            <?php if (!$sysReq): ?>
                                <input type="checkbox" name="requerido[<?php echo s($f['name']); ?>]"
                                       <?php echo $isRequired ? 'checked' : ''; ?>
                                       class="w-4 h-4 rounded border border-secondary/30 cursor-pointer">
                            <?php else: ?>
                                <span class="inline-block w-4 h-4 rounded bg-tertiary/20 border border-tertiary/30 text-center label-mono text-[8px] text-tertiary leading-4" title="Obligatorio del sistema">R</span>
                            <?php endif; ?>
                        </div>
                        <div class="col-span-3 label-mono text-[9px] text-secondary text-right">
                            <?php echo $sysReq ? 'Sistema · Req.' : 'Obligatorio'; ?>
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

    <!-- 2. Campos personalizados -->
    <section id="col-guide-campos-custom" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h4 class="font-display font-bold text-primary uppercase text-sm">Campos personalizados</h4>
            <button onclick="document.getElementById('col-cf-form').classList.toggle('hidden')"
                    class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir campo</button>
        </div>

        <!-- Formulario nuevo campo personalizado -->
        <div id="col-cf-form" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20 space-y-3">
            <form hx-post="<?php echo $settingsUrl . '&action=custom_field_save'; ?>" hx-target="#main-content">
                <input type="hidden" name="seccion" value="<?php echo s($seccion); ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre del campo *</label>
                        <input type="text" name="campo_label" required maxlength="200" placeholder="Ej: Número de afiliación"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo de campo</label>
                        <select name="campo_tipo" id="col-cf-tipo"
                                onchange="document.getElementById('col-cf-opciones-wrap').classList.toggle('hidden', this.value!=='dropdown')"
                                class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <?php foreach ($tipoFieldLabels as $v => $l): ?>
                                <option value="<?php echo $v; ?>"><?php echo $l; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="col-cf-opciones-wrap" class="md:col-span-2 hidden space-y-2">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Opciones (mínimo 1 requerida)</label>
                        <div id="col-cf-opciones-container" class="space-y-2">
                            <div class="flex gap-2">
                                <input type="text" name="opciones[]" placeholder="Primera opción" maxlength="200"
                                       class="flex-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                                <button type="button" class="px-2 py-1 text-secondary label-mono text-[10px] opacity-50 cursor-not-allowed" disabled>✕</button>
                            </div>
                        </div>
                        <button type="button" onclick="colAddOption()" class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:border-secondary/40">+ Añadir opción</button>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" name="requerido" id="col-cf-req"
                               class="w-4 h-4 rounded border border-secondary/30">
                        <label for="col-cf-req" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Campo obligatorio</label>
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="document.getElementById('col-cf-form').classList.add('hidden')"
                            class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Crear campo</button>
                </div>
            </form>
        </div>

        <!-- Lista de campos personalizados -->
        <?php if (empty($customFields)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay campos personalizados en esta sección. Usa el botón para añadir.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($customFields as $cf): ?>
                    <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/20">
                        <div>
                            <p class="text-sm font-semibold text-primary"><?php echo s((string)$cf['campo_label']); ?></p>
                            <p class="label-mono text-[9px] text-secondary">
                                <?php echo $tipoFieldLabels[$cf['campo_tipo']] ?? $cf['campo_tipo']; ?>
                                <?php if ($cf['requerido']): ?> · <span class="text-amber-700">Obligatorio</span><?php endif; ?>
                                <?php if ($cf['opciones']): ?> · <?php
                                    $opcionesStr = $cf['opciones'];
                                    $separator = strpos($opcionesStr, '||') !== false ? '||' : ',';
                                    $opcOpts = array_filter(array_map('trim', explode($separator, $opcionesStr)), fn($v) => $v !== '');
                                    echo 'Opciones: ' . implode(', ', array_map('htmlspecialchars', $opcOpts, [ENT_QUOTES], ['UTF-8']));
                                ?><?php endif; ?>
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <!-- Eliminar campo personalizado -->
                            <form hx-post="<?php echo $settingsUrl . '&action=custom_field_delete'; ?>"
                                  hx-target="#main-content"
                                  hx-confirm="¿Eliminar el campo «<?php echo s((string)$cf['campo_label']); ?>»? Se eliminarán también todos los datos guardados en este campo."
                                  class="inline">
                                <input type="hidden" name="id" value="<?php echo (int)$cf['id']; ?>">
                                <button type="submit" class="px-2.5 py-1 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<script data-fragment-script="col-guide-steps-section-settings">
window.colGuideSteps = window.colGuideSteps || {};
window.colGuideSteps.section_settings = [
  { sel: null, title: 'Configuración de sección', text: 'Se abre desde el icono de engranaje de cada pestaña de la ficha de colaborador. Controla, sección a sección, qué campos se ven, cuáles son obligatorios y qué campos personalizados adicionales existen. Los cambios afectan a TODOS los colaboradores, no solo al que tenías abierto.' },
  { sel: '#col-guide-campos', title: 'Campos originales', text: 'Marca «Visible» para ocultar un campo del sistema que no uses, o «Obligatorio» para exigirlo al guardar. Los campos marcados como «Campo del sistema» son imprescindibles para el funcionamiento del módulo y no se pueden ocultar.' },
  { sel: '#col-guide-campos-custom', title: 'Campos personalizados', text: 'Añade campos propios a esta sección (texto, número, fecha, desplegable, área de texto o casilla sí/no) para datos que el sistema no contempla de partida. Cada colaborador rellena su valor desde la propia pestaña.' }
];
</script>
<?php echo col_guide_engine_js(); ?>
<script data-fragment-script="colaboradores-section-settings-1">
function colAddOption() {
    const container = document.getElementById('col-cf-opciones-container');
    const count = container.querySelectorAll('input[name="opciones[]"]').length;
    const div = document.createElement('div');
    div.className = 'flex gap-2';
    div.innerHTML = `
        <input type="text" name="opciones[]" placeholder="Opción ${count + 1}" maxlength="200"
               class="flex-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
        <button type="button" onclick="this.parentElement.remove()" class="px-2 py-1 text-red-700 label-mono text-[10px] hover:opacity-80">✕</button>
    `;
    container.appendChild(div);
}
</script>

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
