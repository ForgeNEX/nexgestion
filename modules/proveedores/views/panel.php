<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/ui_toolbar.php';
require_once __DIR__ . '/../includes/section_cf_helper.php';
$flash  = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$userId = (int)($_SESSION['user_id'] ?? 0);

// Vista preferida
$vistaActual = 'tabla';
try {
    $st = $pdo->prepare('SELECT vista_preferida FROM prov_view_preferences WHERE user_id = ?');
    $st->execute([$userId]);
    $vistaActual = $st->fetchColumn() ?: 'tabla';
} catch (Throwable $e) {}
$vistaActual = $_GET['vista'] ?? $vistaActual;
if (!in_array($vistaActual, ['tabla','kanban'], true)) $vistaActual = 'tabla';

// Filtros (con soporte de filtros guardados)
nx_toolbar_apply_saved($pdo, 'panel');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 20;
$search    = trim($_GET['search'] ?? '');
$fEstado   = $_GET['estado'] ?? '';
$fPago     = trim($_GET['forma_pago'] ?? '');
$fCal      = trim($_GET['calificacion_min'] ?? '');
$fSector   = trim($_GET['sector'] ?? '');
$fAltaD    = trim($_GET['fecha_alta_desde'] ?? '');
$fAltaH    = trim($_GET['fecha_alta_hasta'] ?? '');
$fEtiq     = array_filter(array_map('intval', (array)($_GET['etiquetas'] ?? [])));
$sort      = trim($_GET['sort'] ?? '');
$dir       = strtolower(trim($_GET['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
$offset    = ($page - 1) * $perPage;

// Etiquetas, estados dinámicos y sectores para filtros
$etiquetas = [];
try { $etiquetas = $pdo->query('SELECT * FROM prov_etiquetas ORDER BY orden ASC, nombre ASC')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$estadosDef = [];
try { $estadosDef = $pdo->query('SELECT * FROM prov_estados ORDER BY orden ASC')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
if (!$estadosDef) {
    $estadosDef = [
        ['slug' => 'activo', 'nombre' => 'Activo', 'color_class' => 'text-emerald-700 bg-emerald-500/10', 'show_as_card' => 1],
        ['slug' => 'inactivo', 'nombre' => 'Inactivo', 'color_class' => 'text-secondary bg-neutral', 'show_as_card' => 1],
        ['slug' => 'en_evaluacion', 'nombre' => 'En evaluación', 'color_class' => 'text-amber-700 bg-amber-500/10', 'show_as_card' => 1],
    ];
}
$sectores = [];
try { $sectores = $pdo->query("SELECT DISTINCT sector FROM prov_proveedores WHERE sector IS NOT NULL AND sector != '' ORDER BY sector")->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) {}

$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('proveedores', 'proveedores_ajustes.gestionar', (int)($_SESSION['group_id'] ?? 0))
    : true;

// Pestañas visibles según Ajustes → prov_module_settings
$tabsVisible = ['productos', 'analisis', 'pedidos'];
try {
    $__st = $pdo->query('SELECT valor FROM prov_module_settings WHERE clave = "tabs_visible"');
    $__r  = $__st->fetchColumn();
    if ($__r !== false) {
        $__decoded = json_decode($__r, true);
        if (is_array($__decoded)) {
            $tabsVisible = $__decoded;
        }
    }
} catch (Throwable $e) {}

// Visibilidad del campo calificación según prov_section_settings
$showCalificacion = true;
try {
    $__st = $pdo->prepare('SELECT visible FROM prov_section_settings WHERE seccion = ? AND campo = ?');
    $__st->execute(['datos', 'calificacion']);
    $__r = $__st->fetchColumn();
    if ($__r !== false) $showCalificacion = (bool)$__r;
} catch (Throwable $e) {}

// KPIs por estado (dinámicos desde prov_estados)
$estadoCounts = [];
$kpiTotal = 0;
try {
    foreach ($pdo->query('SELECT estado, COUNT(*) cnt FROM prov_proveedores GROUP BY estado')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $kpiTotal += (int)$r['cnt'];
        $estadoCounts[$r['estado']] = (int)$r['cnt'];
    }
} catch (Throwable $e) {}

// Query
$where  = [];
$params = [];
if ($search !== '') {
    $like    = "%{$search}%";
    $where[] = '(p.nombre LIKE ? OR p.nif_cif LIKE ? OR p.email LIKE ? OR p.telefono LIKE ? OR p.persona_contacto LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($fEstado !== '') { $where[] = 'p.estado = ?';     $params[] = $fEstado; }
if ($fPago   !== '') { $where[] = 'p.forma_pago LIKE ?'; $params[] = "%{$fPago}%"; }
if ($fCal    !== '') { $where[] = 'p.calificacion >= ?'; $params[] = (int)$fCal; }
if ($fSector !== '') { $where[] = 'p.sector = ?';       $params[] = $fSector; }
if ($fAltaD  !== '') { $where[] = 'p.fecha_alta >= ?';  $params[] = $fAltaD; }
if ($fAltaH  !== '') { $where[] = 'p.fecha_alta <= ?';  $params[] = $fAltaH; }
if ($fEtiq) {
    $ph = implode(',', array_fill(0, count($fEtiq), '?'));
    $where[] = "p.id IN (SELECT proveedor_id FROM prov_proveedor_etiquetas WHERE etiqueta_id IN ({$ph}))";
    foreach ($fEtiq as $e) $params[] = $e;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Ordenación por columna (whitelist)
$sortMap  = ['nombre' => 'p.nombre', 'nif' => 'p.nif_cif', 'sector' => 'p.sector',
             'calificacion' => 'p.calificacion', 'estado' => 'p.estado', 'fecha_alta' => 'p.fecha_alta'];
$orderSql = isset($sortMap[$sort]) ? $sortMap[$sort] . ' ' . $dir : 'p.nombre ASC';

$total = 0;
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM prov_proveedores p {$whereSql}");
    $st->execute($params); $total = (int)$st->fetchColumn();
} catch (Throwable $e) {}
$pages = max(1, (int)ceil($total / $perPage));

$rows = [];
$rowEtiquetas = [];
$rowCFVals    = [];
$datosCFs     = [];
try {
    $st = $pdo->prepare("SELECT * FROM prov_proveedores p {$whereSql} ORDER BY {$orderSql} LIMIT {$perPage} OFFSET {$offset}");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($rows)) {
        $__provIds = implode(',', array_map(fn($r) => (int)$r['id'], $rows));

        // Cargar etiquetas por proveedor
        try {
            $st2 = $pdo->query("SELECT pe.proveedor_id, pe.etiqueta_id FROM prov_proveedor_etiquetas pe WHERE pe.proveedor_id IN ({$__provIds})");
            foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $rowEtiquetas[(int)$row['proveedor_id']][] = (int)$row['etiqueta_id'];
            }
        } catch (Throwable $e) {}

        // Cargar campos personalizados de la sección datos (sector, provincia, etc.)
        try {
            $__cfSt = $pdo->prepare('SELECT id, campo_label FROM prov_section_cf WHERE seccion = ? ORDER BY orden ASC');
            $__cfSt->execute(['datos']);
            $datosCFs = $__cfSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {}
        if (!empty($datosCFs)) {
            try {
                $__cfIds = implode(',', array_map('intval', array_column($datosCFs, 'id')));
                $__vSt   = $pdo->query("SELECT proveedor_id, cf_id, valor FROM prov_section_cfv WHERE proveedor_id IN ({$__provIds}) AND cf_id IN ({$__cfIds}) AND valor IS NOT NULL AND valor <> ''");
                foreach ($__vSt->fetchAll(PDO::FETCH_ASSOC) as $__vr) {
                    $rowCFVals[(int)$__vr['proveedor_id']][(int)$__vr['cf_id']] = $__vr['valor'];
                }
            } catch (Throwable $e) {}
        }
    }
} catch (Throwable $e) {}

$baseUrl  = 'router.php?view=proveedores_panel';
$qsActual = $_GET; unset($qsActual['view'], $qsActual['page']);
function prov_qs(string $key, string $val, array $extra = []): string {
    $p = $_GET;
    unset($p['view']);
    $p = array_merge($p, $extra, [$key => $val]);
    return http_build_query(array_filter($p, fn($v) => $v !== '' && $v !== null));
}
// Colores y etiquetas de estado dinámicos (prov_estados)
$estadoColors = [];
$estadoLabels = [];
foreach ($estadosDef as $__e) {
    $estadoColors[$__e['slug']] = (string)$__e['color_class'];
    $estadoLabels[$__e['slug']] = (string)$__e['nombre'];
}

// Cargar configuración de campos para el formulario crear
$fieldConfig = ['datos' => []];
try {
    $__st = $pdo->prepare('SELECT campo, visible, requerido FROM prov_section_settings WHERE seccion = ?');
    $__st->execute(['datos']);
    foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__r) {
        $fieldConfig['datos'][$__r['campo']] = ['visible' => (bool)$__r['visible'], 'requerido' => (bool)$__r['requerido']];
    }
} catch (Throwable $e) {}

// Cargar campos personalizados de la sección datos
$customFieldsDatos = prov_section_cf_list($pdo, 'datos');

// Definición de campos del sistema
$sectionFieldDefs = [
    'nombre'             => ['label' => 'Nombre / Razón Social',        'type' => 'text', 'required' => true],
    'nif_cif'            => ['label' => 'NIF / CIF',                    'type' => 'text'],
    'telefono'           => ['label' => 'Teléfono',                     'type' => 'tel'],
    'email'              => ['label' => 'Email',                        'type' => 'email'],
    'persona_contacto'   => ['label' => 'Persona de contacto',          'type' => 'text'],
    'ciudad'             => ['label' => 'Ciudad',                       'type' => 'text'],
    'provincia'          => ['label' => 'Provincia',                    'type' => 'text'],
    'direccion'          => ['label' => 'Dirección',                    'type' => 'text'],
    'web'                => ['label' => 'Página web',                   'type' => 'url'],
    'forma_pago'         => ['label' => 'Forma de pago',                'type' => 'text'],
    'plazo_entrega_dias' => ['label' => 'Plazo de entrega (días)',       'type' => 'number'],
    'sector'             => ['label' => 'Sector / Actividad',           'type' => 'text'],
    'calificacion'       => ['label' => 'Calificación / Rating',        'type' => 'number'],
    'notas_internas'     => ['label' => 'Notas internas',               'type' => 'textarea'],
    'fecha_alta'         => ['label' => 'Fecha de alta',                'type' => 'date', 'required' => true],
    'estado'             => ['label' => 'Estado',                       'type' => 'select', 'required' => true],
];

// Campos visibles en el formulario crear
// Mostrar siempre los campos obligatorios, aunque estén marcados como no visibles
$fieldsToShow = [];
foreach ($sectionFieldDefs as $fname => $fdef) {
    $isVisible = $fieldConfig['datos'][$fname]['visible'] ?? true;
    $isRequired = $fieldConfig['datos'][$fname]['requerido'] ?? ($fdef['required'] ?? false);
    $isSystemRequired = $fdef['required'] ?? false;

    // Mostrar si es visible, O si es obligatorio (sistema o configuración)
    if ($isVisible || $isRequired || $isSystemRequired) {
        $fieldsToShow[$fname] = array_merge($fdef, ['required' => $isRequired || $isSystemRequired]);
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Proveedores';
    $moduleHeroDescription = 'Gestión operativa de Proveedores.';
    $moduleHeroActionsHtml = '';
    $__heroPartial = __DIR__ . '/../../../views/partials/module_hero.php';
    if (is_file($__heroPartial)) { include $__heroPartial; }
    else { echo '<div class="flex flex-wrap items-start justify-between gap-3 mb-4"><div><h1 class="text-xl font-bold text-slate-900">' . htmlspecialchars((string)$moduleHeroTitle, ENT_QUOTES, 'UTF-8') . '</h1>' . (!empty($moduleHeroDescription) ? '<p class="text-sm text-slate-500 mt-0.5">' . htmlspecialchars((string)$moduleHeroDescription, ENT_QUOTES, 'UTF-8') . '</p>' : '') . '</div><div class="flex flex-wrap items-center gap-2">' . ($moduleHeroActionsHtml ?? '') . '</div></div>'; }
?>
<div data-module-root="proveedores" class="space-y-5">

    <!-- Cabecera -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <?php if ($isAdmin): ?>
                <a hx-get="router.php?view=proveedores_ajustes" hx-target="#main-content" hx-push-url="true"
                   class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer inline-flex items-center gap-1">
                    <i data-lucide="settings" class="w-3.5 h-3.5"></i> Ajustes
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Flash -->
    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <!-- KPIs (dinámicos por estado, clicables → lista filtrada) -->
    <?php $estadosCard = array_values(array_filter($estadosDef, fn($e) => (int)($e['show_as_card'] ?? 1) === 1)); ?>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <a hx-get="<?php echo s(nx_qs('proveedores_panel', ['vista' => $vistaActual])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Total</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $kpiTotal; ?></p>
        </a>
        <?php foreach ($estadosCard as $__ec): ?>
        <a hx-get="<?php echo s(nx_qs('proveedores_panel', ['estado' => $__ec['slug'], 'vista' => $vistaActual])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary"><?php echo s((string)$__ec['nombre']); ?></p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo (int)($estadoCounts[$__ec['slug']] ?? 0); ?></p>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Modal crear proveedor -->
    <div id="prov-form-crear" class="hidden fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="prov-form-crear-title" data-prov-modal>
      <div class="absolute inset-0 bg-black/40 backdrop-blur-[2px]" onclick="document.getElementById('prov-form-crear').classList.add('hidden')"></div>
      <div class="absolute inset-0 overflow-y-auto p-4 md:p-8">
        <section class="relative bg-surface rounded-xl border border-secondary/20 shadow-2xl w-full max-w-4xl mx-auto mt-[4vh] p-6 space-y-3">
        <div class="flex items-center justify-between">
            <h3 id="prov-form-crear-title" class="font-display font-bold text-primary uppercase inline-flex items-center gap-2"><i data-lucide="building-2" class="w-4 h-4"></i> Nuevo proveedor</h3>
            <button type="button" onclick="document.getElementById('prov-form-crear').classList.add('hidden')"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Cerrar">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <div id="prov-error-message"></div>
        <form id="prov-form" hx-post="router.php?view=proveedores_panel&action=create" hx-target="#main-content"
              hx-on::after-request="prov_handleFormResponse(event)">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php foreach ($fieldsToShow as $fname => $fdef): ?>
                    <?php
                    $label = $fdef['label'];
                    $type = $fdef['type'];
                    $isReq = $fdef['required'] ?? false;
                    $labelText = $label . ($isReq ? ' *' : '');
                    ?>
                    <?php if ($type === 'select'): ?>
                        <div class="space-y-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo $labelText; ?></label>
                            <select name="<?php echo $fname; ?>" <?php echo $isReq ? 'required' : ''; ?> class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                                <option value="">-- Seleccionar --</option>
                                <?php foreach ($estadosDef as $__eo): ?>
                                <option value="<?php echo s((string)$__eo['slug']); ?>"><?php echo s((string)$__eo['nombre']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php elseif ($type === 'textarea'): ?>
                        <div class="md:col-span-2 lg:col-span-3 space-y-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo $labelText; ?></label>
                            <textarea name="<?php echo $fname; ?>" <?php echo $isReq ? 'required' : ''; ?> class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full" rows="3"></textarea>
                        </div>
                    <?php elseif ($type === 'date'): ?>
                        <div class="space-y-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo $labelText; ?></label>
                            <input type="<?php echo $type; ?>" name="<?php echo $fname; ?>" value="<?php echo date('Y-m-d'); ?>" <?php echo $isReq ? 'required' : ''; ?> class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
                        </div>
                    <?php else: ?>
                        <div class="space-y-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo $labelText; ?></label>
                            <input type="<?php echo $type; ?>" name="<?php echo $fname; ?>" <?php echo $isReq ? 'required' : ''; ?> class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php foreach ($customFieldsDatos as $cf): ?>
                    <?php
                    $cfId = (int)$cf['id'];
                    $cfLabel = $cf['campo_label'];
                    $cfType = $cf['campo_tipo'];
                    $cfReq = (bool)$cf['requerido'];
                    $cfLabelText = $cfLabel . ($cfReq ? ' *' : '');
                    $cfName = 'cf_' . $cfId;
                    $cfOpts = $cf['opciones'] ? array_filter(array_map('trim', explode(',', $cf['opciones']))) : [];
                    ?>
                    <?php if ($cfType === 'dropdown' && !empty($cfOpts)): ?>
                        <div class="space-y-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo $cfLabelText; ?></label>
                            <select name="<?php echo $cfName; ?>" <?php echo $cfReq ? 'required' : ''; ?> class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
                                <option value="">-- Seleccionar --</option>
                                <?php foreach ($cfOpts as $opt): ?>
                                    <option value="<?php echo s($opt); ?>"><?php echo s($opt); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php elseif ($cfType === 'textarea'): ?>
                        <div class="md:col-span-2 lg:col-span-3 space-y-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo $cfLabelText; ?></label>
                            <textarea name="<?php echo $cfName; ?>" <?php echo $cfReq ? 'required' : ''; ?> class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full" rows="3"></textarea>
                        </div>
                    <?php elseif ($cfType === 'checkbox'): ?>
                        <div class="flex items-center gap-2">
                            <input type="checkbox" id="<?php echo $cfName; ?>" name="<?php echo $cfName; ?>" value="1" <?php echo $cfReq ? 'required' : ''; ?> class="w-4 h-4 rounded border border-secondary/30">
                            <label for="<?php echo $cfName; ?>" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo $cfLabelText; ?></label>
                        </div>
                    <?php else: ?>
                        <div class="space-y-1">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"><?php echo $cfLabelText; ?></label>
                            <input type="text" name="<?php echo $cfName; ?>" <?php echo $cfReq ? 'required' : ''; ?> class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>

                <!-- Etiquetas -->
                <?php if (!empty($etiquetas)): ?>
                <div class="md:col-span-2 lg:col-span-3 space-y-1">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Etiquetas</label>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($etiquetas as $etq): ?>
                            <label class="flex items-center gap-2 px-3 py-2 rounded-md border border-secondary/20 cursor-pointer hover:bg-neutral/30 transition">
                                <input type="checkbox" name="etiqueta[]" value="<?php echo (int)$etq['id']; ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-4 h-4">
                                <span class="label-mono text-[9px] text-secondary"><?php echo s($etq['nombre']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <button type="button" onclick="document.getElementById('prov-form-crear').classList.add('hidden')" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </div>
        </form>
        </section>
      </div>
    </div>

    <script data-fragment-script="proveedores-panel-1">
    window.prov_handleFormResponse = function(evt) {
        const xhr = evt.detail.xhr;
        try {
            const response = JSON.parse(xhr.responseText);
            if (!response.ok) {
                evt.detail.shouldSwap = false;
                const errorDiv = document.getElementById('prov-error-message');
                if (errorDiv) {
                    errorDiv.innerHTML = '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700">' + (response.error || 'Error al guardar') + '</div>';
                    errorDiv.style.display = 'block';
                    setTimeout(() => {
                        errorDiv.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }, 100);
                }
                return false;
            }
        } catch (e) {}
    };
    if (!window.__provModalEsc) {
        window.__provModalEsc = true;
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('[data-prov-modal]').forEach(function (m) { m.classList.add('hidden'); });
            }
        });
    }
    </script>

    <!-- ── Sección principal: tabs + filtros + contenido ──────────────────────── -->
    <div class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">

        <!-- Barra de navegación por secciones -->
        <?php if (!empty($tabsVisible)): ?>
        <nav class="flex items-stretch border-b border-secondary/10 overflow-x-auto">
            <?php if (in_array('productos', $tabsVisible, true)): ?>
            <a hx-get="router.php?view=proveedores_productos" hx-target="#main-content"
               class="flex items-center gap-2 px-5 py-3.5 label-mono text-[11px] text-secondary hover:text-primary border-b-2 border-transparent hover:border-secondary/30 cursor-pointer whitespace-nowrap transition-colors" hx-push-url="true">
                <i data-lucide="package" class="w-3.5 h-3.5 shrink-0"></i>
                Catálogo de productos
            </a>
            <?php endif; ?>
            <?php if (in_array('analisis', $tabsVisible, true)): ?>
            <a hx-get="router.php?view=proveedores_analisis" hx-target="#main-content"
               class="flex items-center gap-2 px-5 py-3.5 label-mono text-[11px] text-secondary hover:text-primary border-b-2 border-transparent hover:border-secondary/30 cursor-pointer whitespace-nowrap transition-colors" hx-push-url="true">
                <i data-lucide="bar-chart-3" class="w-3.5 h-3.5 shrink-0"></i>
                Análisis
            </a>
            <?php endif; ?>
            <?php if (in_array('pedidos', $tabsVisible, true)): ?>
            <a hx-get="router.php?view=proveedores_pedidos" hx-target="#main-content"
               class="flex items-center gap-2 px-5 py-3.5 label-mono text-[11px] text-secondary hover:text-primary border-b-2 border-transparent hover:border-secondary/30 cursor-pointer whitespace-nowrap transition-colors" hx-push-url="true">
                <i data-lucide="receipt" class="w-3.5 h-3.5 shrink-0"></i>
                Pedidos
            </a>
            <?php endif; ?>
        </nav>
        <?php endif; ?>

        <!-- ── Barra unificada: búsqueda + Filtros ▾ + Exportar ▾ + acción primaria ── -->
        <div class="p-4 border-b border-secondary/10 bg-neutral/10">
            <?php
            $extraBar = '<button id="prov-masivo-btn" type="button" onclick="provToggleMasivo()" class="px-3 py-2 label-mono text-[10px] rounded-md border border-secondary/20 text-secondary">Masivo</button>'
                . '<div class="flex rounded-md overflow-hidden border border-secondary/20 label-mono text-[10px]">'
                . '<a hx-get="' . $baseUrl . '&' . prov_qs('vista', 'tabla') . '" hx-target="#main-content" hx-push-url="true" onclick="provSaveVista(\'tabla\')" class="px-3 py-2 cursor-pointer ' . ($vistaActual === 'tabla' ? 'bg-tertiary text-white' : 'bg-neutral text-secondary') . '">Tabla</a>'
                . '<a hx-get="' . $baseUrl . '&' . prov_qs('vista', 'kanban') . '" hx-target="#main-content" hx-push-url="true" onclick="provSaveVista(\'kanban\')" class="px-3 py-2 cursor-pointer ' . ($vistaActual === 'kanban' ? 'bg-tertiary text-white' : 'bg-neutral text-secondary') . '">Kanban</a>'
                . '</div>';

            nx_toolbar([
                'id'     => 'prov-panel',
                'view'   => 'proveedores_panel',
                'vista'  => 'panel',
                'keep'   => ['vista' => $vistaActual],
                'search' => ['name' => 'search', 'value' => $search, 'placeholder' => 'Buscar por nombre, NIF/CIF, teléfono, email...'],
                'fields' => [
                    ['type' => 'select', 'name' => 'estado', 'label' => 'Estado', 'value' => $fEstado,
                     'options' => array_map(fn($e) => ['value' => $e['slug'], 'label' => $e['nombre'], 'count' => $estadoCounts[$e['slug']] ?? 0], $estadosDef),
                     'all_label' => 'Todos los estados',
                     'create' => ['action' => 'settings_estado_save', 'label' => '+ Nuevo estado', 'extra' => ['op' => 'save']]],
                    ['type' => 'multiselect', 'name' => 'etiquetas', 'label' => 'Etiquetas', 'values' => $fEtiq,
                     'options' => array_map(fn($e) => ['value' => (string)$e['id'], 'label' => $e['nombre'], 'color_class' => $e['color_class']], $etiquetas),
                     'create' => ['action' => 'etiqueta_save', 'label' => '+ Nueva etiqueta', 'extra' => ['op' => 'save']]],
                    ['type' => 'select', 'name' => 'sector', 'label' => 'Categoría / Sector', 'value' => $fSector,
                     'options' => array_combine($sectores, $sectores) ?: [], 'all_label' => 'Todos los sectores'],
                    ['type' => 'select', 'name' => 'calificacion_min', 'label' => 'Calificación mínima', 'value' => $fCal,
                     'options' => ['5' => '★★★★★ (5)', '4' => '★★★★ o más', '3' => '★★★ o más', '2' => '★★ o más', '1' => '★ o más'],
                     'all_label' => 'Cualquier calificación'],
                    ['type' => 'daterange', 'label' => 'Fecha de alta',
                     'from' => ['name' => 'fecha_alta_desde', 'value' => $fAltaD], 'to' => ['name' => 'fecha_alta_hasta', 'value' => $fAltaH]],
                ],
                'export'  => ['action' => 'export', 'formats' => ['csv', 'excel', 'pdf'], 'periods' => true],
                'primary' => ['label' => '+ Añadir proveedor', 'onclick' => "document.getElementById('prov-form-crear').classList.toggle('hidden')"],
                'extra'   => $extraBar,
            ]);
            ?>
        </div>

        <?php if ($vistaActual === 'kanban'): ?>
        <!-- ─── VISTA KANBAN ─────────────────────────────────────────────────── -->
        <?php
        $kanbanEstados = array_column(array_filter($estadosDef, fn($e) => (int)($e['show_as_card'] ?? 1) === 1), 'slug');
        if (!$kanbanEstados) $kanbanEstados = array_column($estadosDef, 'slug');
        $kanbanRows = array_fill_keys($kanbanEstados, []);
        foreach ($rows as $r) { if (isset($kanbanRows[$r['estado']])) $kanbanRows[$r['estado']][] = $r; }
        ?>
        <form id="prov-bulk-form" hx-post="router.php?view=proveedores_panel&action=bulk_action" hx-target="#main-content">
            <!-- Barra de acciones masivas (oculta por defecto) -->
            <div id="prov-bulk-bar" class="hidden px-4 py-2 border-b border-secondary/10 bg-amber-500/5 flex items-center gap-3 flex-wrap">
                <span id="prov-bulk-count" class="label-mono text-[10px] text-secondary">0 seleccionados</span>
                <!-- Eliminar seleccionados -->
                <button type="button" onclick="provBulkDelete()"
                        class="px-3 py-1 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">
                    Eliminar seleccionados
                </button>
                <!-- Asignar etiqueta -->
                <select id="prov-bulk-etiqueta" class="bg-neutral px-2 py-1 rounded-xs text-sm border border-secondary/20 label-mono text-[10px]">
                    <option value="">Asignar etiqueta...</option>
                    <?php foreach ($etiquetas as $et): ?>
                        <option value="<?php echo (int)$et['id']; ?>"><?php echo s((string)$et['nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" onclick="provBulkAsignarEtiqueta()"
                        class="px-3 py-1 rounded-xs bg-tertiary text-white label-mono text-[9px]">Aplicar</button>
                <!-- Acciones existentes -->
                <select name="accion" class="bg-neutral px-2 py-1 rounded-xs text-sm border border-secondary/20 label-mono text-[10px]">
                    <option value="cambiar_estado">Cambiar estado...</option>
                    <option value="exportar">Exportar CSV</option>
                </select>
                <select name="estado" class="bg-neutral px-2 py-1 rounded-xs text-sm border border-secondary/20 label-mono text-[10px]">
                    <?php foreach ($estadosDef as $__eo): ?>
                    <option value="<?php echo s((string)$__eo['slug']); ?>"><?php echo s((string)$__eo['nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" onclick="provBulkApply()" class="px-3 py-1 rounded-xs bg-tertiary text-white label-mono text-[9px]">Aplicar</button>
            </div>
            <div class="p-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <?php foreach ($kanbanEstados as $est): ?>
                    <div class="space-y-2 prov-kanban-col" data-estado-slug="<?php echo s($est); ?>">
                        <div class="flex items-center justify-between px-3 py-2 rounded-md bg-neutral/40 border border-secondary/10">
                            <span class="label-mono text-[10px] font-bold text-secondary uppercase"><?php echo $estadoLabels[$est] ?? $est; ?></span>
                            <span class="label-mono text-[9px] text-secondary"><?php echo count($kanbanRows[$est]); ?></span>
                        </div>
                        <div class="space-y-2 prov-kanban-dropzone" data-estado-slug="<?php echo s($est); ?>">
                        <?php foreach ($kanbanRows[$est] as $r): ?>
                        <div class="rounded-lg border border-secondary/10 bg-neutral/20 p-3 space-y-1.5 relative prov-kanban-card" draggable="true" data-proveedor-id="<?php echo (int)$r['id']; ?>">
                            <div class="prov-chk-col hidden absolute -left-6 top-3">
                                <input type="checkbox" name="ids[]" value="<?php echo (int)$r['id']; ?>" class="prov-chk-row" onchange="provUpdateCount()">
                            </div>
                            <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$r['id']; ?>" hx-target="#main-content"
                               class="font-semibold text-primary text-sm cursor-pointer hover:text-tertiary block" hx-push-url="true"><?php echo s((string)$r['nombre']); ?></a>
                            <p class="label-mono text-[9px] text-secondary"><?php echo s((string)($r['ciudad'] ?? '')); ?><?php if ($r['forma_pago'] ?? ''): ?> · <?php echo s((string)$r['forma_pago']); ?><?php endif; ?></p>
                            <?php if ($showCalificacion): ?>
                            <div class="flex items-center gap-0.5">
                                <?php for ($__s = 1; $__s <= 5; $__s++): ?>
                                    <i data-lucide="star" class="w-3 h-3 <?php echo $__s <= (int)$r['calificacion'] ? 'text-amber-400 fill-amber-400' : 'text-secondary/30'; ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <?php endif; ?>
                            <div class="flex gap-1 flex-wrap mt-1">
                                <?php foreach (array_column($estadosDef, 'slug') as $ne): if ($ne === $est) continue; ?>
                                <!-- Botón directo (sin <form> anidado dentro del form de acciones masivas) -->
                                <button type="button" hx-post="router.php?view=proveedores_panel&action=toggle_estado" hx-target="#main-content"
                                        hx-confirm="¿Cambiar a <?php echo s($estadoLabels[$ne] ?? $ne); ?>?"
                                        hx-vals='<?php echo json_encode(['id' => (string)(int)$r['id'], 'estado' => $ne], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS); ?>'
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-xs border border-secondary/20 label-mono text-[8px] text-secondary"><i data-lucide="chevron-right" class="w-3 h-3"></i> <?php echo s($estadoLabels[$ne] ?? $ne); ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </form>

        <?php else: ?>
        <!-- ─── VISTA TABLA ──────────────────────────────────────────────────── -->
        <?php if (empty($rows)): ?>
            <p class="p-6 label-mono text-[10px] text-secondary">No hay proveedores que coincidan con los filtros.</p>
        <?php else: ?>
            <!-- Acciones en bloque -->
            <form id="prov-bulk-form" hx-post="router.php?view=proveedores_panel&action=bulk_action" hx-target="#main-content">
                <!-- Barra de acciones masivas (oculta por defecto) -->
                <div id="prov-bulk-bar" class="hidden px-4 py-2 border-b border-secondary/10 bg-amber-500/5 flex items-center gap-3 flex-wrap">
                    <span id="prov-bulk-count" class="label-mono text-[10px] text-secondary">0 seleccionados</span>
                    <!-- Eliminar seleccionados -->
                    <button type="button" onclick="provBulkDelete()"
                            class="px-3 py-1 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">
                        Eliminar seleccionados
                    </button>
                    <!-- Asignar etiqueta -->
                    <select id="prov-bulk-etiqueta" class="bg-neutral px-2 py-1 rounded-xs text-sm border border-secondary/20 label-mono text-[10px]">
                        <option value="">Asignar etiqueta...</option>
                        <?php foreach ($etiquetas as $et): ?>
                            <option value="<?php echo (int)$et['id']; ?>"><?php echo s((string)$et['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" onclick="provBulkAsignarEtiqueta()"
                            class="px-3 py-1 rounded-xs bg-tertiary text-white label-mono text-[9px]">Aplicar</button>
                    <!-- Acciones existentes -->
                    <select name="accion" class="bg-neutral px-2 py-1 rounded-xs text-sm border border-secondary/20 label-mono text-[10px]">
                        <option value="cambiar_estado">Cambiar estado...</option>
                        <option value="exportar">Exportar CSV</option>
                    </select>
                    <select name="estado" class="bg-neutral px-2 py-1 rounded-xs text-sm border border-secondary/20 label-mono text-[10px]">
                        <?php foreach ($estadosDef as $__eo): ?>
                        <option value="<?php echo s((string)$__eo['slug']); ?>"><?php echo s((string)$__eo['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" onclick="provBulkApply()" class="px-3 py-1 rounded-xs bg-tertiary text-white label-mono text-[9px]">Aplicar</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-secondary/10 bg-neutral/40">
                                <th class="px-3 py-3 w-8 prov-chk-col hidden"><input type="checkbox" id="prov-chk-all" onchange="(function(c){document.querySelectorAll('.prov-chk-row').forEach(cb=>cb.checked=c.checked); provUpdateCount()})(this)"></th>
                                <?php
                                echo nx_th('proveedores_panel', 'nombre', 'Nombre');
                                echo nx_th('proveedores_panel', 'nif', 'NIF/CIF');
                                ?>
                                <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Teléfono</th>
                                <?php foreach ($datosCFs as $__cfh): ?>
                                <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell"><?php echo s((string)$__cfh['campo_label']); ?></th>
                                <?php endforeach; ?>
                                <?php echo nx_th('proveedores_panel', 'sector', 'Sector'); ?>
                                <?php echo nx_th('proveedores_panel', 'estado', 'Estado'); ?>
                                <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal">Etiquetas</th>
                                <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary font-normal">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-secondary/5">
                            <?php foreach ($rows as $r): ?>
                            <tr class="hover:bg-neutral/20 transition-colors">
                                <td class="px-3 py-3 prov-chk-col hidden"><input type="checkbox" name="ids[]" value="<?php echo (int)$r['id']; ?>" class="prov-chk-row" onchange="provUpdateCount()"></td>
                                <td class="px-4 py-3">
                                    <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$r['id']; ?>" hx-target="#main-content"
                                       class="font-semibold text-primary hover:text-tertiary cursor-pointer block" hx-push-url="true"><?php echo s((string)$r['nombre']); ?></a>
                                    <?php if ($r['persona_contacto'] ?? ''): ?><p class="label-mono text-[9px] text-secondary"><?php echo s((string)$r['persona_contacto']); ?></p><?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-secondary hidden md:table-cell"><?php echo s((string)($r['nif_cif'] ?? '')); ?></td>
                                <td class="px-4 py-3 text-secondary hidden md:table-cell"><?php echo s((string)($r['telefono'] ?? '')); ?></td>
                                <?php foreach ($datosCFs as $__cfc):
                                    $__cfcVal = $rowCFVals[(int)$r['id']][(int)$__cfc['id']] ?? '';
                                ?>
                                <td class="px-4 py-3 text-secondary hidden md:table-cell"><?php echo s((string)$__cfcVal); ?></td>
                                <?php endforeach; ?>
                                <td class="px-4 py-3 text-secondary hidden md:table-cell"><?php echo s((string)($r['sector'] ?? '')); ?></td>
                                <td class="px-4 py-3">
                                    <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[10px] <?php echo $estadoColors[$r['estado']] ?? 'text-secondary bg-neutral'; ?>">
                                        <?php echo $estadoLabels[$r['estado']] ?? s($r['estado']); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <?php
                                        $etiquetasIds = $rowEtiquetas[(int)$r['id']] ?? [];
                                        foreach ($etiquetas as $et) {
                                            if (in_array((int)$et['id'], $etiquetasIds, true)) {
                                                echo '<span class="inline-block px-1.5 py-0.5 rounded-full label-mono text-[9px] ' . s((string)$et['color_class']) . '">' . s((string)$et['nombre']) . '</span>';
                                            }
                                        }
                                        ?>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$r['id']; ?>" hx-target="#main-content"
                                       class="inline-block px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary cursor-pointer mr-1" hx-push-url="true">Ver</a>
                                    <button type="button"
                                            hx-post="router.php?view=proveedores_panel&action=delete"
                                            hx-target="#main-content"
                                            hx-confirm="¿Eliminar a <?php echo s($r['nombre']); ?>?"
                                            hx-vals='{"id":"<?php echo (int)$r['id']; ?>"}'
                                            class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px]">Eliminar</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </form>

            <!-- Paginación -->
            <?php if ($pages > 1): ?>
            <div class="flex items-center justify-between px-4 py-3 border-t border-secondary/10">
                <p class="label-mono text-[10px] text-secondary"><?php echo $total; ?> proveedores · Página <?php echo $page; ?> de <?php echo $pages; ?></p>
                <div class="flex gap-1">
                    <?php if ($page > 1): ?>
                        <a hx-get="<?php echo $baseUrl . '&' . prov_qs('page', (string)($page-1)); ?>" hx-target="#main-content" class="inline-flex items-center gap-1 px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] cursor-pointer"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Anterior</a>
                    <?php endif; ?>
                    <?php if ($page < $pages): ?>
                        <a hx-get="<?php echo $baseUrl . '&' . prov_qs('page', (string)($page+1)); ?>" hx-target="#main-content" class="inline-flex items-center gap-1 px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] cursor-pointer">Siguiente <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>

    </div><!-- fin sección principal -->
</div>

<script data-fragment-script="proveedores-panel-2">
if (!window.nxConfirm) {
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-slate-800 whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="inline-flex items-center rounded-lg border border-slate-300 px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"></button>'
        + '<button type="button" data-nx-ok class="inline-flex items-center rounded-lg px-3 py-1.5 text-[12.5px] font-semibold text-white ' + (opts.tone === 'danger' ? 'bg-red-600 hover:bg-red-500' : 'bg-slate-900 hover:bg-slate-700') + '"></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      ov.querySelector('[data-nx-cancel]').textContent = opts.cancelLabel || 'Cancelar';
      ov.querySelector('[data-nx-ok]').textContent = opts.okLabel || 'Aceptar';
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
      ov.querySelector('[data-nx-cancel]').addEventListener('click', function () { done(false); });
      ov.querySelector('[data-nx-ok]').addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      ov.querySelector('[data-nx-ok]').focus();
    });
  };
}

(function() {
    let masivoActive = false;

    // Persistir la vista preferida (tabla/kanban) sin bloquear la navegación HTMX
    window.provSaveVista = function(vista) {
        try {
            const fd = new FormData();
            fd.append('vista', vista);
            fetch('router.php?view=proveedores_panel&action=view_preference_save', { method: 'POST', body: fd });
        } catch (e) {}
    };

    window.provToggleMasivo = function() {
        masivoActive = !masivoActive;
        const btn = document.getElementById('prov-masivo-btn');
        const bar = document.getElementById('prov-bulk-bar');
        const cols = document.querySelectorAll('.prov-chk-col');
        if (masivoActive) {
            if (btn) { btn.textContent = 'Salir'; btn.classList.add('bg-tertiary', 'text-white'); btn.classList.remove('text-secondary'); }
            if (bar) bar.classList.remove('hidden');
            cols.forEach(c => c.classList.remove('hidden'));
        } else {
            if (btn) { btn.textContent = 'Masivo'; btn.classList.remove('bg-tertiary', 'text-white'); btn.classList.add('text-secondary'); }
            if (bar) bar.classList.add('hidden');
            cols.forEach(c => c.classList.add('hidden'));
            document.querySelectorAll('.prov-chk-row, #prov-chk-all').forEach(cb => cb.checked = false);
            provUpdateCount();
        }
    };

    window.provUpdateCount = function() {
        const n = document.querySelectorAll('.prov-chk-row:checked').length;
        document.getElementById('prov-bulk-count').textContent = n + (n === 1 ? ' seleccionado' : ' seleccionados');
    };

    // Envío común de acciones masivas. Usa FormData (conserva todos los ids[])
    // y para "exportar" hace un POST clásico en pestaña nueva (el CSV no debe
    // inyectarse en el DOM vía HTMX).
    function provBulkSubmit(accion, extra) {
        const form = document.getElementById('prov-bulk-form');
        if (!form) return;
        const url = form.getAttribute('hx-post');
        const ids = [...document.querySelectorAll('.prov-chk-row:checked')].map(cb => cb.value);
        if (ids.length === 0) return alert('No hay proveedores seleccionados.');

        if (accion === 'exportar') {
            const f = document.createElement('form');
            f.method = 'POST'; f.action = url; f.target = '_blank';
            const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
            add('accion', 'exportar');
            ids.forEach(id => add('ids[]', id));
            document.body.appendChild(f);
            f.submit();
            f.remove();
            return;
        }

        const fd = new FormData();
        fd.append('accion', accion);
        ids.forEach(id => fd.append('ids[]', id));
        if (accion === 'cambiar_estado') {
            fd.append('estado', (form.querySelector('select[name="estado"]') || {}).value || '');
        }
        Object.keys(extra || {}).forEach(k => fd.append(k, extra[k]));

        fetch(url, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: (d && (d.message || d.error)) || 'Hecho.', type: (d && d.ok) ? 'success' : 'error' } }));
                if (d && d.ok && window.htmx) htmx.ajax('GET', location.href, { target: '#main-content', swap: 'innerHTML' });
            })
            .catch(() => alert('Error de red al ejecutar la acción masiva.'));
    }

    window.provBulkApply = function() {
        const form = document.getElementById('prov-bulk-form');
        if (!form) return;
        const accion = (form.querySelector('select[name="accion"]') || {}).value || '';
        if (accion === 'cambiar_estado') {
            const n = document.querySelectorAll('.prov-chk-row:checked').length;
            if (n > 0) {
                nxConfirm('¿Cambiar el estado de ' + n + ' proveedor(es)?').then(function (ok) { if (ok) provBulkSubmit(accion, {}); });
                return;
            }
        }
        provBulkSubmit(accion, {});
    };

    window.provBulkDelete = function() {
        const n = document.querySelectorAll('.prov-chk-row:checked').length;
        if (n === 0) return alert('No hay proveedores seleccionados.');
        nxConfirm('¿Eliminar ' + n + ' proveedor(es)? Esta acción no se puede deshacer.', { tone: 'danger' }).then(function (ok) { if (ok) provBulkSubmit('eliminar', {}); });
    };

    window.provBulkAsignarEtiqueta = function() {
        const etiquetaId = (document.getElementById('prov-bulk-etiqueta') || {}).value || '';
        if (!etiquetaId) return alert('Selecciona una etiqueta.');
        provBulkSubmit('asignar_etiqueta', { etiqueta_id: etiquetaId });
    };
})();
</script>

<script data-fragment-script="prov-panel-kanban-dnd">(function(){
    if (window.__provKanbanDndInit) return;
    window.__provKanbanDndInit = true;

    document.addEventListener('dragstart', function(e) {
        const card = e.target.closest('.prov-kanban-card');
        if (!card) return;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', card.getAttribute('data-proveedor-id'));
        card.classList.add('opacity-50');
    });

    document.addEventListener('dragend', function(e) {
        const card = e.target.closest('.prov-kanban-card');
        if (card) card.classList.remove('opacity-50');
    });

    document.addEventListener('dragover', function(e) {
        const zone = e.target.closest('.prov-kanban-dropzone');
        if (!zone) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
    });

    document.addEventListener('drop', function(e) {
        const zone = e.target.closest('.prov-kanban-dropzone');
        if (!zone) return;
        e.preventDefault();

        const proveedorId = e.dataTransfer.getData('text/plain');
        const nuevoEstado = zone.getAttribute('data-estado-slug');
        const card = document.querySelector('.prov-kanban-card[data-proveedor-id="' + proveedorId + '"]');
        const columnaOrigen = card ? card.closest('.prov-kanban-col') : null;
        const estadoOrigen = columnaOrigen ? columnaOrigen.getAttribute('data-estado-slug') : null;

        if (!proveedorId || !nuevoEstado || nuevoEstado === estadoOrigen) return;

        const fd = new FormData();
        fd.append('id', proveedorId);
        fd.append('estado', nuevoEstado);

        fetch('router.php?view=proveedores_panel&action=toggle_estado', {
            method: 'POST',
            body: fd
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d && d.ok) {
                htmx.ajax('GET', location.href, {target: '#main-content', swap: 'innerHTML'});
            } else {
                window.dispatchEvent(new CustomEvent('cp-toast', {detail: {msg: (d && d.error) || 'No se pudo mover el proveedor.', type: 'error'}}));
            }
        })
        .catch(function() {
            window.dispatchEvent(new CustomEvent('cp-toast', {detail: {msg: 'Error de conexión al cambiar el estado.', type: 'error'}}));
        });
    });
})();</script>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
