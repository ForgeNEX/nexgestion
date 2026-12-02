<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/guide.php';
$colId = (int)($_GET['id'] ?? 0);

// Load visible sections dynamically; fall back to hardcoded defaults if table missing
$allProfileSections  = []; // slug => row
$customSectionsMap   = []; // slug => row, only custom sections
$systemSectionSlugs  = ['perfil','empresa','rol','contratos','evaluacion','facturacion','dashboard','clientes'];
$systemSectionLabels = ['perfil'=>'Perfil','empresa'=>'Empresa','rol'=>'Rol y Función','contratos'=>'Contratos','evaluacion'=>'Evaluación','facturacion'=>'Facturación','dashboard'=>'Dashboard','clientes'=>'Clientes'];
try {
    $st = $pdo->query('SELECT * FROM col_profile_sections ORDER BY orden ASC, id ASC');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $sec) {
        if ($sec['visible']) {
            $allProfileSections[$sec['slug']] = $sec;
            if (!$sec['is_system']) $customSectionsMap[$sec['slug']] = $sec;
        }
    }
} catch (Throwable $e) {}

$validTabs = !empty($allProfileSections)
    ? array_keys($allProfileSections)
    : $systemSectionSlugs;

$tab = in_array($_GET['tab'] ?? '', $validTabs) ? ($_GET['tab'] ?? 'perfil') : 'perfil';
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$validationErrors = [];
if ($flash && !($flash['ok'] ?? false) && is_array($flash['validation_errors'] ?? null)) {
    foreach ($flash['validation_errors'] as $errMsg) {
        if (preg_match('/campo.*?(\d+)/', $errMsg, $m)) {
            $validationErrors[(int)$m[1]] = true;
        }
    }
}

$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$canManageSections = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'col_section_settings.gestionar', $groupId)
    : false;
$canEdit = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'colaboradores_perfil.editar', $groupId)
    : false;

$col = null;
try {
    $st = $pdo->prepare('SELECT c.*, e.nombre AS empresa_nombre FROM col_colaboradores c LEFT JOIN col_empresas e ON e.id = c.empresa_id WHERE c.id = ?');
    $st->execute([$colId]);
    $col = $st->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

if (!$col) {
    echo '<div data-module-root="colaboradores" class="p-6 space-y-3"><p class="text-red-600 label-mono text-sm">Colaborador no encontrado.</p>'
       . '<a hx-get="router.php?view=colaboradores_panel" hx-target="#main-content" class="label-mono text-[10px] text-tertiary underline cursor-pointer">← Volver a Colaboradores</a></div>';
    return;
}

// Load dynamic tipos and estados
$tipoLabels  = [];
$estadoLabels = [];
$estadoColors = [];
$tipoBadge = ['comercial'=>'info', 'freelance'=>'special', 'empleado'=>'success', 'proveedor'=>'warning', 'socio'=>'danger'];
try {
    $st = $pdo->query('SELECT slug, nombre FROM col_tipos ORDER BY orden ASC');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tipoLabels[$r['slug']] = $r['nombre'];
    }
} catch (Throwable $e) {
    $tipoLabels = ['comercial'=>'Comercial','freelance'=>'Freelance','empleado'=>'Empleado','proveedor'=>'Proveedor','socio'=>'Socio'];
}
try {
    $st = $pdo->query('SELECT slug, nombre, color_class FROM col_estados ORDER BY orden ASC');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $estadoLabels[$r['slug']] = $r['nombre'];
        $estadoColors[$r['slug']] = match (true) {
            str_contains((string)$r['color_class'], 'emerald') => 'success',
            str_contains((string)$r['color_class'], 'red'), str_contains((string)$r['color_class'], 'rose') => 'danger',
            str_contains((string)$r['color_class'], 'amber') => 'warning',
            str_contains((string)$r['color_class'], 'blue'), str_contains((string)$r['color_class'], 'sky') => 'info',
            str_contains((string)$r['color_class'], 'violet') => 'special',
            default => 'neutral',
        };
    }
} catch (Throwable $e) {
    $estadoLabels = ['activo'=>'Activo','inactivo'=>'Inactivo','baja'=>'Baja','suspendido'=>'Suspendido'];
    $estadoColors = ['activo'=>'success','inactivo'=>'neutral','baja'=>'danger','suspendido'=>'warning'];
}

// Load section settings for current tab
$secSettings = [];
try {
    $st = $pdo->prepare('SELECT campo, visible, requerido FROM col_section_settings WHERE seccion = ?');
    $st->execute([$tab]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $secSettings[$r['campo']] = ['visible' => (bool)$r['visible'], 'requerido' => (bool)$r['requerido']];
    }
} catch (Throwable $e) {}

// Field visibility helpers (defaults to visible=true if no setting saved)
$fVisible  = fn(string $n): bool => $secSettings[$n]['visible'] ?? true;
$fRequired = fn(string $n, bool $sysReq): bool => $sysReq || ($secSettings[$n]['requerido'] ?? false);

// Load custom fields for current tab + their values for this collaborator
$customFields = [];
$customValues = [];
try {
    $st = $pdo->prepare('SELECT * FROM col_custom_fields WHERE seccion = ? ORDER BY orden ASC');
    $st->execute([$tab]);
    $customFields = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
if (!empty($customFields)) {
    try {
        $cfIds = array_column($customFields, 'id');
        $in    = implode(',', array_fill(0, count($cfIds), '?'));
        $st    = $pdo->prepare("SELECT custom_field_id, valor FROM col_custom_field_values WHERE colaborador_id = ? AND custom_field_id IN ({$in})");
        $st->execute(array_merge([$colId], $cfIds));
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $customValues[(int)$r['custom_field_id']] = $r['valor'];
        }
    } catch (Throwable $e) {}
}

// Datos por tab
$d = [];
switch ($tab) {
    case 'empresa':
        $d['emp'] = [];
        if ($col['empresa_id']) {
            try {
                $st = $pdo->prepare('SELECT * FROM col_empresas WHERE id = ?');
                $st->execute([$col['empresa_id']]);
                $d['emp'] = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {}
        }
        break;
    case 'rol':
        $d['rol'] = [];
        try {
            $st = $pdo->prepare('SELECT * FROM col_rol_funciones WHERE colaborador_id = ?');
            $st->execute([$colId]);
            $d['rol'] = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        $d['managers'] = [];
        try {
            $st = $pdo->query('SELECT id, nombre, apellidos FROM col_colaboradores WHERE estado = "activo" ORDER BY nombre');
            $d['managers'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        break;
    case 'contratos':
        $d['contratos'] = [];
        try {
            $st = $pdo->prepare('SELECT * FROM col_contratos WHERE colaborador_id = ? ORDER BY created_at DESC');
            $st->execute([$colId]);
            $d['contratos'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        break;
    case 'evaluacion':
        $d['evals'] = $d['hitos'] = $d['incidencias'] = [];
        try {
            $st = $pdo->prepare('SELECT * FROM col_evaluaciones WHERE colaborador_id = ? ORDER BY created_at DESC');
            $st->execute([$colId]); $d['evals'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $st = $pdo->prepare('SELECT * FROM col_hitos WHERE colaborador_id = ? ORDER BY fecha DESC');
            $st->execute([$colId]); $d['hitos'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $st = $pdo->prepare('SELECT * FROM col_incidencias WHERE colaborador_id = ? ORDER BY fecha DESC');
            $st->execute([$colId]); $d['incidencias'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        break;
    case 'facturacion':
        $d['pagos'] = $d['facturas'] = [];
        $d['total_pagado'] = $d['total_pendiente'] = 0.0;
        try {
            $st = $pdo->prepare('SELECT * FROM col_pagos WHERE colaborador_id = ? ORDER BY fecha_pago DESC');
            $st->execute([$colId]); $d['pagos'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $st = $pdo->prepare('SELECT * FROM col_facturas WHERE colaborador_id = ? ORDER BY fecha DESC');
            $st->execute([$colId]); $d['facturas'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $st = $pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM col_pagos WHERE colaborador_id = ? AND estado = "pagado"');
            $st->execute([$colId]); $d['total_pagado'] = (float)$st->fetchColumn();
            $st = $pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM col_pagos WHERE colaborador_id = ? AND estado = "pendiente"');
            $st->execute([$colId]); $d['total_pendiente'] = (float)$st->fetchColumn();
        } catch (Throwable $e) {}
        break;
    case 'dashboard':
        $d['total'] = $d['activos'] = $d['pagado_mes'] = 0;
        $d['por_tipo'] = $d['contratos_pronto'] = [];
        // ── Datos personales de este colaborador ──────────────────────────
        $d['col_contratos_propios']    = [];
        $d['col_rol']                  = [];
        $d['col_ultima_eval']          = null;
        $d['col_num_evals']            = 0;
        $d['col_hitos_recientes']      = [];
        $d['col_incidencias_abiertas'] = [];
        $d['col_total_pagado_all']     = 0.0;
        $d['col_total_pendiente']      = 0.0;
        $d['col_num_facturas']         = 0;
        $d['col_num_clientes']         = 0;
        $d['col_dias_activo']          = 0;
        try {
            // Estadísticas globales del módulo
            $st = $pdo->query('SELECT COUNT(*) FROM col_colaboradores'); $d['total'] = (int)$st->fetchColumn();
            $st = $pdo->query('SELECT COUNT(*) FROM col_colaboradores WHERE estado = "activo"'); $d['activos'] = (int)$st->fetchColumn();
            $st = $pdo->query('SELECT tipo, COUNT(*) cnt FROM col_colaboradores GROUP BY tipo');
            $d['por_tipo'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $st = $pdo->prepare('SELECT c.id, c.tipo, c.fecha_fin, c.estado, col.nombre, col.apellidos FROM col_contratos c JOIN col_colaboradores col ON col.id = c.colaborador_id WHERE c.fecha_fin IS NOT NULL AND c.estado = "activo" AND c.fecha_fin BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY c.fecha_fin ASC');
            $st->execute(); $d['contratos_pronto'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $st = $pdo->query('SELECT COALESCE(SUM(importe),0) FROM col_pagos WHERE estado = "pagado" AND fecha_pago >= DATE_FORMAT(CURDATE(),"%%Y-%%m-01")');
            $d['pagado_mes'] = (float)$st->fetchColumn();
            // Contratos propios del colaborador
            $st = $pdo->prepare('SELECT * FROM col_contratos WHERE colaborador_id = ? ORDER BY fecha_fin ASC');
            $st->execute([$colId]); $d['col_contratos_propios'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            // Rol y función
            $st = $pdo->prepare('SELECT * FROM col_rol_funciones WHERE colaborador_id = ?');
            $st->execute([$colId]); $d['col_rol'] = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            // Evaluaciones
            $st = $pdo->prepare('SELECT * FROM col_evaluaciones WHERE colaborador_id = ? ORDER BY created_at DESC LIMIT 1');
            $st->execute([$colId]); $d['col_ultima_eval'] = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            $st = $pdo->prepare('SELECT COUNT(*) FROM col_evaluaciones WHERE colaborador_id = ?');
            $st->execute([$colId]); $d['col_num_evals'] = (int)$st->fetchColumn();
            // Hitos recientes
            $st = $pdo->prepare('SELECT * FROM col_hitos WHERE colaborador_id = ? ORDER BY fecha DESC LIMIT 3');
            $st->execute([$colId]); $d['col_hitos_recientes'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            // Incidencias abiertas
            $st = $pdo->prepare('SELECT * FROM col_incidencias WHERE colaborador_id = ? AND estado = "abierta" ORDER BY fecha DESC');
            $st->execute([$colId]); $d['col_incidencias_abiertas'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            // Facturación
            $st = $pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM col_pagos WHERE colaborador_id = ? AND estado = "pagado"');
            $st->execute([$colId]); $d['col_total_pagado_all'] = (float)$st->fetchColumn();
            $st = $pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM col_pagos WHERE colaborador_id = ? AND estado = "pendiente"');
            $st->execute([$colId]); $d['col_total_pendiente'] = (float)$st->fetchColumn();
            $st = $pdo->prepare('SELECT COUNT(*) FROM col_facturas WHERE colaborador_id = ?');
            $st->execute([$colId]); $d['col_num_facturas'] = (int)$st->fetchColumn();
            // Clientes vinculados
            $st = $pdo->prepare('SELECT COUNT(*) FROM col_clientes_rel WHERE colaborador_id = ?');
            $st->execute([$colId]); $d['col_num_clientes'] = (int)$st->fetchColumn();
            // Antigüedad
            if (!empty($col['fecha_alta'])) {
                try { $d['col_dias_activo'] = (int)(new DateTime($col['fecha_alta']))->diff(new DateTime())->days; } catch (Throwable $e2) {}
            }
        } catch (Throwable $e) {}
        break;
    case 'clientes':
        $d['rels'] = [];
        try {
            $st = $pdo->prepare('SELECT r.*, cl.name AS cliente_nombre, cl.email AS cliente_email FROM col_clientes_rel r JOIN clients cl ON cl.id = r.cliente_id WHERE r.colaborador_id = ? ORDER BY r.created_at DESC');
            $st->execute([$colId]); $d['rels'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        break;
}

// Build tabsNav from visible sections; fall back to hardcoded if DB not available
$tabsNav = [];
if (!empty($allProfileSections)) {
    foreach ($allProfileSections as $slug => $sec) {
        $label = $systemSectionLabels[$slug] ?? $sec['nombre'];
        if (!empty($sec['icono'])) $label = $sec['icono'] . ' ' . $label;
        $tabsNav[$slug] = $label;
    }
}
if (empty($tabsNav)) {
    $tabsNav = $systemSectionLabels;
}
$perfilBase = 'router.php?view=colaboradores_perfil&id=' . $colId;

$tipoKey    = $col['tipo'] ?? 'empleado';
$estadoKey  = $col['estado'] ?? 'activo';
$nombreCompleto = trim(($col['nombre'] ?? '') . ' ' . ($col['apellidos'] ?? ''));

// Field rendering helpers
function col_input(string $name, string $label, string $val, string $type = 'text', bool $req = false, string $extra = ''): string {
    global $canEdit;
    $req_attr = $req ? 'required' : '';
    $val_esc  = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    $lbl_esc  = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $id = 'col-field-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);
    return '<div><label for="' . $id . '" class="' . s(ui_field_label_classes()) . '">' . $lbl_esc . ($req ? ' *' : '') . '</label>'
         . '<input id="' . $id . '" type="' . s($type) . '" name="' . s($name) . '" value="' . $val_esc . '" ' . $req_attr . ' ' . $extra . ($canEdit ? '' : ' disabled') . ' class="' . s(ui_field_classes()) . '"></div>';
}
function col_select(string $name, string $label, string $val, array $opts, bool $req = false): string {
    global $canEdit;
    $lbl_esc = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $id = 'col-field-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);
    $html = '<div><label for="' . $id . '" class="' . s(ui_field_label_classes()) . '">' . $lbl_esc . ($req ? ' *' : '') . '</label>'
          . '<select id="' . $id . '" name="' . s($name) . '" data-core-select data-core-select-search="false" data-core-select-engine="native" ' . ($req ? 'required' : '') . ($canEdit ? '' : ' disabled') . ' class="' . s(ui_field_classes('select')) . '">';
    if (!$req) $html .= '<option value="">— Seleccionar —</option>';
    foreach ($opts as $v => $l) {
        $sel = ($val === (string)$v) ? 'selected' : '';
        $html .= '<option value="' . htmlspecialchars($v, ENT_QUOTES) . '" ' . $sel . '>' . htmlspecialchars($l, ENT_QUOTES) . '</option>';
    }
    return $html . '</select></div>';
}
function col_textarea(string $name, string $label, string $val, int $rows = 3): string {
    global $canEdit;
    $val_esc = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    $lbl_esc = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    $id = 'col-field-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);
    return '<div class="md:col-span-2"><label for="' . $id . '" class="' . s(ui_field_label_classes()) . '">' . $lbl_esc . '</label>'
         . '<textarea id="' . $id . '" name="' . s($name) . '" rows="' . max(1, $rows) . '"' . ($canEdit ? '' : ' disabled') . ' class="' . s(ui_field_classes('textarea')) . '">' . $val_esc . '</textarea></div>';
}

// Render a custom field input
function col_custom_field_input(array $cf, string $currentVal, bool $hasError = false): string {
    global $canEdit;
    $id    = (int)$cf['id'];
    $key   = 'cfv_' . $id;
    $label = htmlspecialchars($cf['campo_label'], ENT_QUOTES, 'UTF-8');
    $req   = (int)$cf['requerido'] ? 'required' : '';
    $star  = (int)$cf['requerido'] ? ' *' : '';
    $val   = htmlspecialchars($currentVal, ENT_QUOTES, 'UTF-8');
    $errorAttrs = $hasError ? ' aria-invalid="true"' : '';
    $fieldClass = ui_field_classes();
    $labelClass = ui_field_label_classes();

    switch ($cf['campo_tipo']) {
        case 'textarea':
            return '<div class="md:col-span-2"><label for="' . $key . '" class="' . s($labelClass) . '">' . $label . $star . '</label>'
                 . '<textarea id="' . $key . '" name="' . $key . '" rows="3" ' . $req . $errorAttrs . ($canEdit ? '' : ' disabled') . ' class="' . s(ui_field_classes('textarea')) . '">' . $val . '</textarea></div>';
        case 'checkbox':
            $checked = ($currentVal === '1') ? 'checked' : '';
            return '<div class="flex items-center gap-2 pt-5"><input id="' . $key . '" type="checkbox" name="' . $key . '" ' . $checked . $errorAttrs . ($canEdit ? '' : ' disabled') . ' class="' . s(ui_field_classes('choice')) . '">'
                 . '<label for="' . $key . '" class="' . s($labelClass) . '">' . $label . '</label></div>';
        case 'dropdown':
            $opcionesStr = $cf['opciones'] ?? '';
            $separator = strpos($opcionesStr, '||') !== false ? '||' : ',';
            $opts = array_filter(array_map('trim', explode($separator, $opcionesStr)), fn($v) => $v !== '');
            $html = '<div><label for="' . $key . '" class="' . s($labelClass) . '">' . $label . $star . '</label>'
                  . '<select id="' . $key . '" name="' . $key . '" data-core-select data-core-select-search="false" data-core-select-engine="native" ' . $req . $errorAttrs . ($canEdit ? '' : ' disabled') . ' class="' . s(ui_field_classes('select')) . '">'
                  . '<option value="">— Seleccionar —</option>';
            foreach ($opts as $o) {
                $oEsc = htmlspecialchars($o, ENT_QUOTES, 'UTF-8');
                $html .= '<option value="' . $oEsc . '" ' . ($currentVal === $o ? 'selected' : '') . '>' . $oEsc . '</option>';
            }
            return $html . '</select></div>';
        default:
            $type = $cf['campo_tipo'] === 'number' ? 'number' : ($cf['campo_tipo'] === 'date' ? 'date' : 'text');
            return '<div><label for="' . $key . '" class="' . s($labelClass) . '">' . $label . $star . '</label>'
                 . '<input id="' . $key . '" type="' . $type . '" name="' . $key . '" value="' . $val . '" ' . $req . $errorAttrs . ($canEdit ? '' : ' disabled') . ' class="' . s($fieldClass) . '"></div>';
    }
}

// Section settings gear button (requires the section settings capability)
function col_settings_gear(string $seccion, int $colId, bool $canManageSections): string {
    if (!$canManageSections) return '';
    $url = htmlspecialchars('router.php?view=col_section_settings&seccion=' . $seccion . '&colId=' . $colId, ENT_QUOTES);
    return '<a hx-get="' . $url . '" hx-target="#main-content"
               class="' . s(ui_button_classes('secondary', 'sm')) . '" title="Configurar sección">
               ⚙ Configurar sección
            </a>';
}
?>
<div data-module-root="colaboradores" class="space-y-4">

    <!-- Barra superior -->
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex items-center gap-3 flex-wrap">
            <a hx-get="router.php?view=colaboradores_panel" hx-target="#main-content"
               class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> whitespace-nowrap">
                ← Colaboradores
            </a>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl font-display font-bold text-primary"><?php echo s($nombreCompleto); ?></h2>
                    <span class="<?php echo s(ui_badge_classes($tipoBadge[$tipoKey] ?? 'neutral', 'soft', 'sm')); ?>">
                        <?php echo $tipoLabels[$tipoKey] ?? s($tipoKey); ?>
                    </span>
                    <span class="<?php echo s(ui_badge_classes($estadoColors[$estadoKey] ?? 'neutral', 'soft', 'sm')); ?>">
                        <?php echo $estadoLabels[$estadoKey] ?? s($estadoKey); ?>
                    </span>
                </div>
                <p class="label-mono text-[10px] text-secondary mt-0.5">
                    <?php echo s((string)($col['email_personal'] ?? '')); ?>
                    <?php if ($col['telefono'] ?? ''): ?> · <?php echo s((string)$col['telefono']); ?><?php endif; ?>
                    <?php if ($col['empresa_nombre'] ?? ''): ?> · <?php echo s((string)$col['empresa_nombre']); ?><?php endif; ?>
                    <?php if ($col['codigo_interno'] ?? ''): ?> · <span class="text-secondary/60">#<?php echo s((string)$col['codigo_interno']); ?></span><?php endif; ?>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2"><?php echo col_guide_button('perfil'); ?></div>
    </div>

    <!-- Flash -->
    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div role="status" class="rounded-md px-4 py-3 <?php echo s(ui_badge_classes('success', 'soft', 'md')); ?>"><?php echo s((string)($flash['message'] ?? 'Cambios guardados.')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div role="alert" class="rounded-md px-4 py-3 <?php echo s(ui_badge_classes('danger', 'soft', 'md')); ?>"><?php echo s((string)($flash['error'] ?? 'Error.')); ?></div>
    <?php endif; ?>

    <!-- Navegación de tabs -->
    <nav id="col-guide-tabs" class="flex overflow-x-auto gap-0 border-b border-secondary/10" aria-label="Secciones del perfil">
        <?php foreach ($tabsNav as $tKey => $tLabel): ?>
            <?php $isActive = ($tab === $tKey); ?>
            <a hx-get="<?php echo $perfilBase . '&tab=' . s($tKey); ?>" hx-target="#main-content" <?php echo ui_selected_attribute($isActive, 'current'); ?>
               class="<?php echo s(ui_selectable_classes('tab')); ?> whitespace-nowrap px-4 py-2.5 label-mono text-[10px] cursor-pointer">
                <?php echo $tLabel; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- ─── TAB: PERFIL ──────────────────────────────────────────────────────── -->
    <?php if ($tab === 'perfil'): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-display font-bold text-primary uppercase">Datos personales y profesionales</h3>
            <?php echo col_settings_gear('perfil', $colId, $canManageSections); ?>
        </div>
        <form hx-post="<?php echo $perfilBase . '&action=update&tab=perfil'; ?>" hx-target="#main-content">
            <input type="hidden" name="id" value="<?php echo $colId; ?>">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php if ($fVisible('nombre')): echo col_input('nombre', 'Nombre', (string)($col['nombre'] ?? ''), 'text', $fRequired('nombre', true)); endif; ?>
                <?php if ($fVisible('apellidos')): echo col_input('apellidos', 'Apellidos', (string)($col['apellidos'] ?? ''), 'text', $fRequired('apellidos', false)); endif; ?>
                <?php if ($fVisible('dni_nie')): echo col_input('dni_nie', 'DNI / NIE / Pasaporte', (string)($col['dni_nie'] ?? ''), 'text', $fRequired('dni_nie', false)); endif; ?>
                <?php if ($fVisible('fecha_nacimiento')): echo col_input('fecha_nacimiento', 'Fecha de nacimiento', (string)($col['fecha_nacimiento'] ?? ''), 'date', $fRequired('fecha_nacimiento', false)); endif; ?>
                <?php if ($fVisible('nacionalidad')): echo col_input('nacionalidad', 'Nacionalidad', (string)($col['nacionalidad'] ?? ''), 'text', $fRequired('nacionalidad', false)); endif; ?>
                <?php if ($fVisible('telefono')): echo col_input('telefono', 'Teléfono', (string)($col['telefono'] ?? ''), 'text', $fRequired('telefono', true)); endif; ?>
                <?php if ($fVisible('email_personal')): echo col_input('email_personal', 'Email personal', (string)($col['email_personal'] ?? ''), 'email', $fRequired('email_personal', true)); endif; ?>
                <?php if ($fVisible('email_corporativo')): echo col_input('email_corporativo', 'Email corporativo', (string)($col['email_corporativo'] ?? ''), 'email', $fRequired('email_corporativo', false)); endif; ?>
                <?php if ($fVisible('cargo')): echo col_input('cargo', 'Cargo / Puesto', (string)($col['cargo'] ?? ''), 'text', $fRequired('cargo', true)); endif; ?>
                <?php if ($fVisible('departamento')): echo col_input('departamento', 'Departamento', (string)($col['departamento'] ?? ''), 'text', $fRequired('departamento', false)); endif; ?>
                <?php if ($fVisible('codigo_interno')): echo col_input('codigo_interno', 'Código interno', (string)($col['codigo_interno'] ?? ''), 'text', $fRequired('codigo_interno', false)); endif; ?>
                <?php if ($fVisible('zona_geografica')): echo col_input('zona_geografica', 'Zona geográfica', (string)($col['zona_geografica'] ?? ''), 'text', $fRequired('zona_geografica', false)); endif; ?>
                <?php if ($fVisible('fecha_alta')): echo col_input('fecha_alta', 'Fecha de alta', (string)($col['fecha_alta'] ?? ''), 'date', $fRequired('fecha_alta', true)); endif; ?>

                <?php /* ─── MEJORA 2: Foto de perfil con integración de Medios ─── */ ?>
                <?php if ($fVisible('foto_url')): ?>
                <div class="md:col-span-2">
                <label for="col-foto-url-input" class="<?= s(ui_field_label_classes()) ?>">Foto de perfil</label>
                    <div class="flex flex-wrap gap-2 items-start">
                        <input type="url" name="foto_url" id="col-foto-url-input"
                               value="<?php echo s((string)($col['foto_url'] ?? '')); ?>"
                               placeholder="URL de la imagen o usa los botones para cargar desde Medios..."
                               class="<?php echo s(ui_field_classes()); ?> ui-field flex-1 min-w-0"
                               oninput="colFotoPreview(this.value)" <?php if (!$canEdit) echo 'disabled'; ?>>
                        <?php if ($canEdit): ?>
                        <button type="button" onclick="colAbrirMediaFoto(<?php echo $colId; ?>)"
                                class="<?= s(ui_button_classes('secondary', 'sm')) ?> whitespace-nowrap"
                                title="Seleccionar imagen desde Medios">
                            📁 Seleccionar de Medios
                        </button>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"
                               title="Subir nuevo archivo de imagen">
                            📤 Subir archivo
                            <input type="file" id="col-foto-file" accept="image/jpeg,image/png,image/gif,image/webp"
                                   class="<?php echo s(ui_field_classes('file')); ?> hidden" onchange="colSubirFoto(this, <?php echo $colId; ?>)">
                        </label>
                        <?php endif; ?>
                    </div>
                    <div id="col-foto-uploading" class="hidden mt-2 label-mono text-[10px] text-secondary">Subiendo imagen...</div>
                    <div id="col-foto-preview" class="mt-2 <?php echo empty($col['foto_url']) ? 'hidden' : ''; ?>">
                        <img id="col-foto-img" src="<?php echo s((string)($col['foto_url'] ?? '')); ?>"
                             alt="Foto de perfil" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> h-24 w-24 object-cover">
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($fVisible('tipo')): echo col_select('tipo', 'Tipo de colaborador', (string)($col['tipo'] ?? ''), $tipoLabels, $fRequired('tipo', true)); endif; ?>
                <?php if ($fVisible('estado')): echo col_select('estado', 'Estado', (string)($col['estado'] ?? ''), $estadoLabels, $fRequired('estado', true)); endif; ?>
                <?php if ($fVisible('direccion')): echo col_textarea('direccion', 'Dirección', (string)($col['direccion'] ?? ''), 2); endif; ?>
                <?php if ($fVisible('especializacion')): echo col_textarea('especializacion', 'Área de especialización', (string)($col['especializacion'] ?? ''), 2); endif; ?>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <?php if ($canEdit): ?><button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar cambios</button><?php endif; ?>
            </div>
        </form>

        <?php if (!empty($customFields)): ?>
        <div class="border-t border-secondary/10 pt-4 space-y-3">
            <h4 class="label-mono text-[10px] text-secondary uppercase">Campos personalizados</h4>
            <form hx-post="<?php echo $perfilBase . '&action=custom_field_values_save&tab=perfil'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="seccion" value="perfil">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($customFields as $cf): ?>
                        <?php echo col_custom_field_input($cf, (string)($customValues[(int)$cf['id']] ?? ''), isset($validationErrors[(int)$cf['id']])); ?>
                    <?php endforeach; ?>
                </div>
                <div class="flex justify-end mt-3">
                    <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Guardar campos personalizados</button><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>

    <!-- ─── TAB: EMPRESA ────────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'empresa'): ?>
    <?php $emp = $d['emp'] ?? []; ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-display font-bold text-primary uppercase">Datos de empresa</h3>
            <?php echo col_settings_gear('empresa', $colId, $canManageSections); ?>
        </div>
        <form hx-post="<?php echo $perfilBase . '&action=update_empresa&tab=empresa'; ?>" hx-target="#main-content">
            <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
            <?php if (!empty($emp['id'])): ?><input type="hidden" name="empresa_id" value="<?php echo (int)$emp['id']; ?>"><?php endif; ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php if ($fVisible('nombre')): echo col_input('nombre', 'Razón social / Nombre empresa', (string)($emp['nombre'] ?? ''), 'text', $fRequired('nombre', true)); endif; ?>
                <?php if ($fVisible('cif')): echo col_input('cif', 'CIF / NIF empresa', (string)($emp['cif'] ?? ''), 'text', $fRequired('cif', false)); endif; ?>
                <?php if ($fVisible('razon_social')): echo col_input('razon_social', 'Nombre legal completo', (string)($emp['razon_social'] ?? ''), 'text', $fRequired('razon_social', false)); endif; ?>
                <?php if ($fVisible('telefono')): echo col_input('telefono', 'Teléfono empresa', (string)($emp['telefono'] ?? ''), 'text', $fRequired('telefono', false)); endif; ?>
                <?php if ($fVisible('email')): echo col_input('email', 'Email empresa', (string)($emp['email'] ?? ''), 'email', $fRequired('email', false)); endif; ?>
                <?php if ($fVisible('web')): echo col_input('web', 'Web corporativa', (string)($emp['web'] ?? ''), 'url', $fRequired('web', false)); endif; ?>
                <?php if ($fVisible('sector')): echo col_input('sector', 'Sector / Industria', (string)($emp['sector'] ?? ''), 'text', $fRequired('sector', false)); endif; ?>
                <?php if ($fVisible('num_empleados')): echo col_input('num_empleados', 'Nº de empleados', (string)($emp['num_empleados'] ?? ''), 'number', $fRequired('num_empleados', false)); endif; ?>
                <?php if ($fVisible('persona_contacto')): echo col_input('persona_contacto', 'Persona de contacto', (string)($emp['persona_contacto'] ?? ''), 'text', $fRequired('persona_contacto', false)); endif; ?>
                <?php if ($fVisible('estado')): echo col_select('estado', 'Estado empresa', (string)($emp['estado'] ?? 'activa'), ['activa'=>'Activa','en_liquidacion'=>'En liquidación','inactiva'=>'Inactiva'], $fRequired('estado', false)); endif; ?>
                <?php if ($fVisible('domicilio_fiscal')): echo col_textarea('domicilio_fiscal', 'Domicilio fiscal', (string)($emp['domicilio_fiscal'] ?? ''), 2); endif; ?>
            </div>
            <?php if (!empty($emp['cliente_id'])): ?>
                <p class="mt-3"><span class="<?php echo s(ui_badge_classes('success')); ?>">✓ Vinculada a cliente CRM #<?php echo (int)$emp['cliente_id']; ?></span></p>
            <?php endif; ?>
            <div class="flex justify-end mt-4">
                <?php if ($canEdit): ?><button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar empresa</button><?php endif; ?>
            </div>
        </form>
        <?php if (!empty($customFields)): ?>
        <div class="border-t border-secondary/10 pt-4 space-y-3">
            <h4 class="label-mono text-[10px] text-secondary uppercase">Campos personalizados</h4>
            <form hx-post="<?php echo $perfilBase . '&action=custom_field_values_save&tab=empresa'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="seccion" value="empresa">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($customFields as $cf): echo col_custom_field_input($cf, (string)($customValues[(int)$cf['id']] ?? ''), isset($validationErrors[(int)$cf['id']])); endforeach; ?>
                </div>
                <div class="flex justify-end mt-3">
                    <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Guardar campos personalizados</button><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>

    <!-- ─── TAB: ROL Y FUNCIÓN ───────────────────────────────────────────────── -->
    <?php elseif ($tab === 'rol'): ?>
    <?php $rol = $d['rol'] ?? []; $managers = $d['managers'] ?? []; ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-display font-bold text-primary uppercase">Rol y Función</h3>
            <?php echo col_settings_gear('rol', $colId, $canManageSections); ?>
        </div>
        <form hx-post="<?php echo $perfilBase . '&action=update_rol&tab=rol'; ?>" hx-target="#main-content">
            <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php if ($fVisible('categoria')): echo col_select('categoria', 'Categoría de colaboración', (string)($rol['categoria'] ?? ''), ['comercial'=>'Comercial','marketing'=>'Marketing','desarrollo'=>'Desarrollo','administracion'=>'Administración','soporte'=>'Soporte','consultoria'=>'Consultoría','operaciones'=>'Operaciones','logistica'=>'Logística'], $fRequired('categoria', false)); endif; ?>
                <?php if ($fVisible('rol_proyecto')): echo col_input('rol_proyecto', 'Rol en proyecto / cuenta', (string)($rol['rol_proyecto'] ?? ''), 'text', $fRequired('rol_proyecto', false)); endif; ?>
                <?php if ($fVisible('nivel_acceso_crm')): echo col_select('nivel_acceso_crm', 'Nivel de acceso al CRM', (string)($rol['nivel_acceso_crm'] ?? 'sin_acceso'), ['sin_acceso'=>'Sin acceso','lectura'=>'Lectura','escritura'=>'Escritura','administrador'=>'Administrador'], $fRequired('nivel_acceso_crm', false)); endif; ?>
                <?php if ($fVisible('manager_id')): ?>
                <div>
                    <label for="col-manager-id" class="<?= s(ui_field_label_classes()) ?>">Responsable / Manager</label>
                    <select id="col-manager-id" name="manager_id" data-core-select data-core-select-search="false" data-core-select-engine="native" <?php if (!$canEdit) echo 'disabled'; ?> class="<?php echo s(ui_field_classes('select', 'md')); ?>">
                        <option value="">— Sin manager —</option>
                        <?php foreach ($managers as $m): if ((int)$m['id'] === $colId) continue; ?>
                            <option value="<?php echo (int)$m['id']; ?>" <?php if ((string)($rol['manager_id'] ?? '') === (string)$m['id']) echo 'selected'; ?>>
                                <?php echo s(trim($m['nombre'] . ' ' . $m['apellidos'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if ($fVisible('prioridad')): echo col_select('prioridad', 'Prioridad / Importancia estratégica', (string)($rol['prioridad'] ?? 'media'), ['alta'=>'Alta','media'=>'Media','baja'=>'Baja'], $fRequired('prioridad', false)); endif; ?>
                <?php if ($fVisible('tipo_tarifa')): ?>
                <div>
                    <label for="col-tipo-tarifa" class="<?= s(ui_field_label_classes()) ?>">Tipo de tarifa</label>
                    <select id="col-tipo-tarifa" name="tipo_tarifa" data-core-select data-core-select-search="false" data-core-select-engine="native" <?php if (!$canEdit) echo 'disabled'; ?> class="<?php echo s(ui_field_classes('select', 'md')); ?>">
                        <option value="">— Sin tarifa —</option>
                        <?php foreach (['fijo'=>'Fijo','por_hora'=>'Por hora','por_proyecto'=>'Por proyecto','comision'=>'Comisión %'] as $v=>$l): ?>
                            <option value="<?php echo $v; ?>" <?php if (($rol['tipo_tarifa'] ?? '') === $v) echo 'selected'; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if ($fVisible('comision_tarifa')): echo col_input('comision_tarifa', 'Importe / % de comisión', (string)($rol['comision_tarifa'] ?? ''), 'number', $fRequired('comision_tarifa', false)); endif; ?>
                <?php if ($fVisible('especializacion_tags')): echo col_textarea('especializacion_tags', 'Especialización (etiquetas separadas por coma)', (string)($rol['especializacion_tags'] ?? ''), 2); endif; ?>
            </div>
            <div class="flex justify-end mt-4">
                <?php if ($canEdit): ?><button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar rol</button><?php endif; ?>
            </div>
        </form>
        <?php if (!empty($customFields)): ?>
        <div class="border-t border-secondary/10 pt-4 space-y-3">
            <h4 class="label-mono text-[10px] text-secondary uppercase">Campos personalizados</h4>
            <form hx-post="<?php echo $perfilBase . '&action=custom_field_values_save&tab=rol'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="seccion" value="rol">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($customFields as $cf): echo col_custom_field_input($cf, (string)($customValues[(int)$cf['id']] ?? ''), isset($validationErrors[(int)$cf['id']])); endforeach; ?>
                </div>
                <div class="flex justify-end mt-3">
                    <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Guardar campos personalizados</button><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>

    <!-- ─── TAB: CONTRATOS ───────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'contratos'): ?>
    <?php $contratos = $d['contratos'] ?? []; ?>
    <?php
    $tipoContratoLabels = ['laboral'=>'Laboral','mercantil'=>'Mercantil','nda'=>'NDA','colaboracion'=>'Colaboración','autonomo'=>'Autónomo'];
    $estadoContratoColors = ['activo'=>'success','vencido'=>'danger','pendiente_firma'=>'warning','terminado'=>'neutral'];
    $hoy = date('Y-m-d');
    $en30dias = date('Y-m-d', strtotime('+30 days'));
    ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-display font-bold text-primary uppercase">Contratos y Documentos</h3>
            <div class="flex items-center gap-2">
                <?php echo col_settings_gear('contratos', $colId, $canManageSections); ?>
                <?php if ($canEdit): ?>
                <button onclick="document.getElementById('col-add-contrato').classList.toggle('hidden')"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir contrato</button>
                <?php endif; ?>
            </div>
        </div>

        <div id="col-add-contrato" class="hidden border border-secondary/10 rounded-md p-4 space-y-3 bg-neutral/20">
            <form hx-post="<?php echo $perfilBase . '&action=add_contrato&tab=contratos'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php if ($fVisible('tipo')): echo col_select('tipo', 'Tipo de contrato', '', $tipoContratoLabels, $fRequired('tipo', true)); endif; ?>
                    <?php if ($fVisible('estado')): echo col_select('estado', 'Estado', 'pendiente_firma', ['activo'=>'Activo','vencido'=>'Vencido','pendiente_firma'=>'Pendiente firma','terminado'=>'Terminado'], $fRequired('estado', false)); endif; ?>
                    <?php if ($fVisible('fecha_inicio')): echo col_input('fecha_inicio', 'Fecha inicio', '', 'date', $fRequired('fecha_inicio', true)); endif; ?>
                    <?php if ($fVisible('fecha_fin')): echo col_input('fecha_fin', 'Fecha fin / Renovación', '', 'date', $fRequired('fecha_fin', false)); endif; ?>
                    <?php if ($fVisible('archivo_url')): ?>
                    <div class="md:col-span-2">
                        <label class="block label-mono text-[10px] text-secondary mb-1">Archivo del contrato (PDF)<?php if ($fRequired('archivo_url', false)) echo ' *'; ?></label>
                        <div class="flex flex-wrap gap-2 items-start">
                            <input type="url" name="archivo_url" id="col-contrato-url-input"
                                   value="" placeholder="URL del archivo o usa los botones para cargar desde Medios..."
                                   class="<?php echo s(ui_field_classes()); ?> ui-field flex-1 min-w-0"
                                   oninput="colContratoUrlChange(this.value)"
                                   <?php if ($fRequired('archivo_url', false)) echo 'required'; ?> <?php if (!$canEdit) echo 'disabled'; ?>>
                            <?php if ($canEdit): ?>
                            <button type="button" onclick="colAbrirMediaContrato(<?php echo $colId; ?>)"
                                    class="<?= s(ui_button_classes('secondary', 'sm')) ?> whitespace-nowrap"
                                    title="Seleccionar PDF desde el gestor de Medios">
                                📁 Seleccionar de Medios
                            </button>
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>"
                                   title="Subir nuevo archivo PDF desde tu dispositivo">
                                📤 Subir PDF
                                <input type="file" id="col-contrato-file" accept="application/pdf,.pdf"
                                   class="<?php echo s(ui_field_classes('file')); ?> hidden" onchange="colSubirContrato(this, <?php echo $colId; ?>)">
                            </label>
                            <?php endif; ?>
                        </div>
                        <div id="col-contrato-uploading" class="hidden mt-2 label-mono text-[10px] text-secondary">Subiendo archivo...</div>
                        <div id="col-contrato-preview" class="hidden mt-2 flex items-center gap-2">
                            <span class="text-base">📄</span>
                            <a id="col-contrato-link" href="#" target="_blank" rel="noopener"
                               class="label-mono text-[10px] text-tertiary underline break-all">Ver PDF adjunto</a>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($fVisible('notas')): echo col_textarea('notas', 'Notas', '', 2); endif; ?>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <?php if ($canEdit): ?><button type="button" onclick="document.getElementById('col-add-contrato').classList.add('hidden')" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar contrato</button><?php endif; ?>
                </div>
            </form>
        </div>

        <?php if (empty($contratos)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay contratos registrados.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($contratos as $c): ?>
                    <?php $esCercano = $c['fecha_fin'] && $c['fecha_fin'] >= $hoy && $c['fecha_fin'] <= $en30dias && $c['estado'] === 'activo'; ?>
                    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <p class="font-semibold text-primary"><?php echo $tipoContratoLabels[$c['tipo']] ?? s($c['tipo']); ?></p>
                                <span class="<?php echo s(ui_badge_classes($estadoContratoColors[$c['estado']] ?? 'neutral')); ?>">
                                    <?php echo ['activo'=>'Activo','vencido'=>'Vencido','pendiente_firma'=>'Pendiente firma','terminado'=>'Terminado'][$c['estado']] ?? $c['estado']; ?>
                                </span>
                                <?php if ($esCercano): ?><span class="<?php echo s(ui_badge_classes('warning')); ?>">⚠ Vence pronto</span><?php endif; ?>
                            </div>
                            <p class="label-mono text-[10px] text-secondary mt-1">
                                Inicio: <?php echo s((string)$c['fecha_inicio']); ?>
                                <?php if ($c['fecha_fin']): ?> · Fin: <?php echo s((string)$c['fecha_fin']); ?><?php endif; ?>
                            </p>
                            <?php if (!empty($c['archivo_url'])): ?><a href="<?php echo s((string)$c['archivo_url']); ?>" target="_blank" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> underline">Descargar documento</a><?php endif; ?>
                            <?php if (!empty($c['notas'])): ?><p class="text-sm text-secondary mt-1"><?php echo s((string)$c['notas']); ?></p><?php endif; ?>
                        </div>
                        <form hx-post="<?php echo $perfilBase . '&action=delete_contrato&tab=contratos'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar este contrato?">
                            <input type="hidden" name="contrato_id" value="<?php echo (int)$c['id']; ?>">
                            <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                            <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">Eliminar</button><?php endif; ?>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($customFields)): ?>
        <div class="border-t border-secondary/10 pt-4 space-y-3">
            <h4 class="label-mono text-[10px] text-secondary uppercase">Campos personalizados</h4>
            <form hx-post="<?php echo $perfilBase . '&action=custom_field_values_save&tab=contratos'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="seccion" value="contratos">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($customFields as $cf): echo col_custom_field_input($cf, (string)($customValues[(int)$cf['id']] ?? ''), isset($validationErrors[(int)$cf['id']])); endforeach; ?>
                </div>
                <div class="flex justify-end mt-3">
                            <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Guardar campos personalizados</button><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>

    <!-- ─── TAB: EVALUACIÓN ─────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'evaluacion'): ?>
    <?php $evals = $d['evals'] ?? []; $hitos = $d['hitos'] ?? []; $incidencias = $d['incidencias'] ?? []; ?>
    <div class="space-y-4">
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h3 class="font-display font-bold text-primary uppercase">Evaluaciones de rendimiento</h3>
                <div class="flex items-center gap-2">
                    <?php echo col_settings_gear('evaluacion', $colId, $canManageSections); ?>
                <?php if ($canEdit): ?><button onclick="document.getElementById('col-add-eval').classList.toggle('hidden')"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir evaluación</button>
                <?php endif; ?>
                </div>
            </div>
            <div id="col-add-eval" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $perfilBase . '&action=add_evaluacion&tab=evaluacion'; ?>" hx-target="#main-content">
                    <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php if ($fVisible('rating')): echo col_input('rating', 'Puntuación (1-5)', '3', 'number', $fRequired('rating', true), 'min="1" max="5"'); endif; ?>
                        <?php if ($fVisible('periodo')): echo col_select('periodo', 'Período', 'trimestral', ['trimestral'=>'Trimestral','anual'=>'Anual','puntual'=>'Puntual'], $fRequired('periodo', false)); endif; ?>
                        <?php if ($fVisible('comentarios')): echo col_textarea('comentarios', 'Comentarios', '', 3); endif; ?>
                    </div>
                    <div class="flex justify-end gap-2 mt-3">
                        <?php if ($canEdit): ?><button type="button" onclick="document.getElementById('col-add-eval').classList.add('hidden')" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                        <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button><?php endif; ?>
                    </div>
                </form>
            </div>
            <?php if (empty($evals)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin evaluaciones registradas.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($evals as $ev): ?>
                        <div class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                            <div class="flex items-center gap-3">
                                <span class="text-lg font-bold text-primary"><?php echo str_repeat('★', (int)$ev['rating']) . str_repeat('☆', 5 - (int)$ev['rating']); ?></span>
                                <span class="label-mono text-[10px] text-secondary"><?php echo ['trimestral'=>'Trimestral','anual'=>'Anual','puntual'=>'Puntual'][$ev['periodo']] ?? $ev['periodo']; ?></span>
                                <span class="label-mono text-[10px] text-secondary/60"><?php echo s((string)($ev['created_at'] ?? '')); ?></span>
                            </div>
                            <?php if (!empty($ev['comentarios'])): ?><p class="text-sm text-secondary mt-1"><?php echo s((string)$ev['comentarios']); ?></p><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-bold text-primary uppercase">Hitos y logros</h3>
                <?php if ($canEdit): ?><button onclick="document.getElementById('col-add-hito').classList.toggle('hidden')"
                        class="<?= s(ui_button_classes('primary', 'sm')) ?>">+ Hito</button><?php endif; ?>
            </div>
            <div id="col-add-hito" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $perfilBase . '&action=add_hito&tab=evaluacion'; ?>" hx-target="#main-content">
                    <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php if ($fVisible('hito_fecha')): echo col_input('fecha', 'Fecha', date('Y-m-d'), 'date', $fRequired('hito_fecha', false)); endif; ?>
                        <?php if ($fVisible('hito_desc')): echo col_textarea('descripcion', 'Descripción del hito', '', 2); endif; ?>
                    </div>
                    <div class="flex justify-end mt-3">
                        <?php if ($canEdit): ?><button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar hito</button><?php endif; ?>
                    </div>
                </form>
            </div>
            <?php if (empty($hitos)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin hitos registrados.</p>
            <?php else: ?>
                <ul class="space-y-1">
                    <?php foreach ($hitos as $h): ?>
                        <li class="flex gap-3 items-start px-3 py-2 rounded-md bg-neutral/20 border border-secondary/10">
                            <span class="label-mono text-[10px] text-secondary whitespace-nowrap"><?php echo s((string)$h['fecha']); ?></span>
                            <span class="text-sm text-primary"><?php echo s((string)$h['descripcion']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-bold text-primary uppercase">Incidencias</h3>
                <?php if ($canEdit): ?><button onclick="document.getElementById('col-add-inc').classList.toggle('hidden')"
                        class="<?= s(ui_button_classes('danger', 'sm')) ?>">+ Incidencia</button><?php endif; ?>
            </div>
            <div id="col-add-inc" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $perfilBase . '&action=add_incidencia&tab=evaluacion'; ?>" hx-target="#main-content">
                    <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php if ($fVisible('inc_fecha')): echo col_input('fecha', 'Fecha', date('Y-m-d'), 'date', $fRequired('inc_fecha', false)); endif; ?>
                        <?php if ($fVisible('inc_estado')): echo col_select('estado', 'Estado', 'abierta', ['abierta'=>'Abierta','cerrada'=>'Cerrada'], $fRequired('inc_estado', false)); endif; ?>
                        <?php if ($fVisible('inc_desc')): echo col_textarea('descripcion', 'Descripción de la incidencia', '', 2); endif; ?>
                    </div>
                    <div class="flex justify-end mt-3">
                        <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">Registrar incidencia</button><?php endif; ?>
                    </div>
                </form>
            </div>
            <?php if (empty($incidencias)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin incidencias registradas.</p>
            <?php else: ?>
                <ul class="space-y-1">
                    <?php foreach ($incidencias as $inc): ?>
                        <li class="flex gap-3 items-start px-3 py-2 rounded-md border border-secondary/10 bg-surface">
                            <span class="label-mono text-[10px] whitespace-nowrap"><span class="<?php echo s(ui_badge_classes($inc['estado']==='abierta' ? 'danger' : 'neutral')); ?>"><?php echo s((string)$inc['fecha']); ?> · <?php echo $inc['estado']==='abierta'?'Abierta':'Cerrada'; ?></span></span>
                            <span class="text-sm text-primary"><?php echo s((string)$inc['descripcion']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <?php if (!empty($customFields)): ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <h4 class="label-mono text-[10px] text-secondary uppercase">Campos personalizados de Evaluación</h4>
            <form hx-post="<?php echo $perfilBase . '&action=custom_field_values_save&tab=evaluacion'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="seccion" value="evaluacion">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($customFields as $cf): echo col_custom_field_input($cf, (string)($customValues[(int)$cf['id']] ?? ''), isset($validationErrors[(int)$cf['id']])); endforeach; ?>
                </div>
                <div class="flex justify-end mt-3">
                    <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Guardar campos personalizados</button><?php endif; ?>
                </div>
            </form>
        </section>
        <?php endif; ?>
    </div>

    <!-- ─── TAB: FACTURACIÓN ─────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'facturacion'): ?>
    <?php $pagos = $d['pagos'] ?? []; $facturas = $d['facturas'] ?? []; ?>
    <div class="space-y-4">
        <div class="grid grid-cols-2 gap-3">
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary">Total pagado</p>
                <p class="text-2xl font-display font-bold text-primary"><?php echo number_format($d['total_pagado'] ?? 0, 2, ',', '.'); ?> €</p>
            </div>
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary">Pendiente de pago</p>
                <p class="text-2xl font-display font-bold text-primary"><?php echo number_format($d['total_pendiente'] ?? 0, 2, ',', '.'); ?> €</p>
            </div>
        </div>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h3 class="font-display font-bold text-primary uppercase">Pagos realizados</h3>
                <div class="flex items-center gap-2">
                    <?php echo col_settings_gear('facturacion', $colId, $canManageSections); ?>
                    <?php if ($canEdit): ?><button onclick="document.getElementById('col-add-pago').classList.toggle('hidden')"
                            class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir pago</button><?php endif; ?>
                </div>
            </div>
            <div id="col-add-pago" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $perfilBase . '&action=add_pago&tab=facturacion'; ?>" hx-target="#main-content">
                    <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php if ($fVisible('pago_concepto')): echo col_input('concepto', 'Concepto', '', 'text', $fRequired('pago_concepto', true)); endif; ?>
                        <?php if ($fVisible('pago_importe')): echo col_input('importe', 'Importe (€)', '', 'number', $fRequired('pago_importe', true), 'step="0.01" min="0"'); endif; ?>
                        <?php if ($fVisible('pago_fecha')): echo col_input('fecha_pago', 'Fecha de pago', date('Y-m-d'), 'date', $fRequired('pago_fecha', true)); endif; ?>
                        <?php if ($fVisible('pago_estado')): echo col_select('estado', 'Estado', 'pagado', ['pendiente'=>'Pendiente','pagado'=>'Pagado','vencido'=>'Vencido'], $fRequired('pago_estado', false)); endif; ?>
                    </div>
                    <div class="flex justify-end mt-3">
                        <?php if ($canEdit): ?><button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar pago</button><?php endif; ?>
                    </div>
                </form>
            </div>
            <?php if (empty($pagos)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin pagos registrados.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-secondary/10">
                            <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal">Concepto</th>
                            <th class="py-2 text-right label-mono text-[10px] text-secondary font-normal">Importe</th>
                            <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Fecha</th>
                            <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal">Estado</th>
                        </tr></thead>
                        <tbody class="divide-y divide-secondary/5">
                            <?php $pagoColors = ['pendiente'=>'warning','pagado'=>'success','vencido'=>'danger'];
                            foreach ($pagos as $p): ?>
                                <tr>
                                    <td class="py-2 text-primary"><?php echo s((string)$p['concepto']); ?></td>
                                    <td class="py-2 text-right font-semibold text-primary"><?php echo number_format((float)$p['importe'], 2, ',', '.'); ?> €</td>
                                    <td class="py-2 text-secondary hidden md:table-cell"><?php echo s((string)$p['fecha_pago']); ?></td>
                                    <td class="py-2"><span class="<?php echo s(ui_badge_classes($pagoColors[$p['estado']] ?? 'neutral')); ?>"><?php echo ['pendiente'=>'Pendiente','pagado'=>'Pagado','vencido'=>'Vencido'][$p['estado']] ?? $p['estado']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-bold text-primary uppercase">Facturas emitidas por el colaborador</h3>
                <?php if ($canEdit): ?><button onclick="document.getElementById('col-add-factura').classList.toggle('hidden')"
                        class="<?= s(ui_button_classes('primary', 'sm')) ?>">+ Añadir factura</button><?php endif; ?>
            </div>
            <div id="col-add-factura" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $perfilBase . '&action=add_factura&tab=facturacion'; ?>" hx-target="#main-content">
                    <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php if ($fVisible('fac_num')): echo col_input('num_factura', 'Número de factura', '', 'text', $fRequired('fac_num', true)); endif; ?>
                        <?php if ($fVisible('fac_fecha')): echo col_input('fecha', 'Fecha', date('Y-m-d'), 'date', $fRequired('fac_fecha', true)); endif; ?>
                        <?php if ($fVisible('fac_importe')): echo col_input('importe', 'Importe (€)', '', 'number', $fRequired('fac_importe', true), 'step="0.01" min="0"'); endif; ?>
                        <?php if ($fVisible('fac_estado')): echo col_select('estado', 'Estado', 'pendiente', ['pendiente'=>'Pendiente','pagada'=>'Pagada','vencida'=>'Vencida'], $fRequired('fac_estado', false)); endif; ?>
                        <?php if ($fVisible('fac_archivo')): echo col_input('archivo_url', 'URL del archivo', '', 'url', $fRequired('fac_archivo', false)); endif; ?>
                    </div>
                    <div class="flex justify-end mt-3">
                        <?php if ($canEdit): ?><button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar factura</button><?php endif; ?>
                    </div>
                </form>
            </div>
            <?php if (empty($facturas)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin facturas registradas.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-secondary/10">
                            <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal">Nº Factura</th>
                            <th class="py-2 text-right label-mono text-[10px] text-secondary font-normal">Importe</th>
                            <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Fecha</th>
                            <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal">Estado</th>
                            <th class="py-2 text-right label-mono text-[10px] text-secondary font-normal">Doc.</th>
                        </tr></thead>
                        <tbody class="divide-y divide-secondary/5">
                            <?php $facColors = ['pendiente'=>'warning','pagada'=>'success','vencida'=>'danger'];
                            foreach ($facturas as $f): ?>
                                <tr>
                                    <td class="py-2 font-mono text-primary"><?php echo s((string)$f['num_factura']); ?></td>
                                    <td class="py-2 text-right font-semibold text-primary"><?php echo number_format((float)$f['importe'], 2, ',', '.'); ?> €</td>
                                    <td class="py-2 text-secondary hidden md:table-cell"><?php echo s((string)$f['fecha']); ?></td>
                                    <td class="py-2"><span class="<?php echo s(ui_badge_classes($facColors[$f['estado']] ?? 'neutral')); ?>"><?php echo ['pendiente'=>'Pendiente','pagada'=>'Pagada','vencida'=>'Vencida'][$f['estado']] ?? $f['estado']; ?></span></td>
                                    <td class="py-2 text-right"><?php if ($f['archivo_url']): ?><a href="<?php echo s((string)$f['archivo_url']); ?>" target="_blank" class="label-mono text-[9px] text-tertiary underline">PDF</a><?php endif; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <?php if (!empty($customFields)): ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <h4 class="label-mono text-[10px] text-secondary uppercase">Campos personalizados de Facturación</h4>
            <form hx-post="<?php echo $perfilBase . '&action=custom_field_values_save&tab=facturacion'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="seccion" value="facturacion">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($customFields as $cf): echo col_custom_field_input($cf, (string)($customValues[(int)$cf['id']] ?? ''), isset($validationErrors[(int)$cf['id']])); endforeach; ?>
                </div>
                <div class="flex justify-end mt-3">
                    <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Guardar campos personalizados</button><?php endif; ?>
                </div>
            </form>
        </section>
        <?php endif; ?>
    </div>

    <!-- ─── TAB: DASHBOARD ───────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'dashboard'): ?>
    <?php
    $porTipo            = [];
    foreach ($d['por_tipo'] ?? [] as $r) $porTipo[$r['tipo']] = (int)$r['cnt'];
    $tipoContratoLabels = ['laboral'=>'Laboral','mercantil'=>'Mercantil','nda'=>'NDA','colaboracion'=>'Colaboración','autonomo'=>'Autónomo'];
    $ctrColors          = ['activo'=>'success','vencido'=>'danger','pendiente_firma'=>'warning','terminado'=>'neutral'];
    $hoy                = date('Y-m-d');
    $en30d              = date('Y-m-d', strtotime('+30 days'));
    $contratosActivos   = array_filter($d['col_contratos_propios'] ?? [], fn($c) => $c['estado'] === 'activo');
    $contratosPF        = array_filter($d['col_contratos_propios'] ?? [], fn($c) => $c['estado'] === 'pendiente_firma');
    ?>
    <div class="space-y-5">
        <div class="flex justify-end"><?php echo col_settings_gear('dashboard', $colId, $canManageSections); ?></div>

        <!-- ── KPIs personales ── -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary">Antigüedad</p>
                <p class="text-2xl font-display font-bold text-primary"><?php echo $d['col_dias_activo'] ?? 0; ?> <span class="text-sm font-normal text-secondary">días</span></p>
                <?php if (!empty($col['fecha_alta'])): ?><p class="label-mono text-[9px] text-secondary/60 mt-0.5">Alta: <?php echo s((string)$col['fecha_alta']); ?></p><?php endif; ?>
            </div>
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary">Contratos activos</p>
                <p class="text-2xl font-display font-bold text-primary"><?php echo count($contratosActivos); ?></p>
                <?php if (count($contratosPF)): ?><p class="label-mono text-[9px] text-secondary mt-0.5"><?php echo count($contratosPF); ?> pendiente<?php echo count($contratosPF) > 1 ? 's' : ''; ?> firma</p><?php endif; ?>
            </div>
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary">Total cobrado</p>
                <p class="text-2xl font-display font-bold text-primary"><?php echo number_format($d['col_total_pagado_all'] ?? 0, 2, ',', '.'); ?> €</p>
                <?php if (($d['col_total_pendiente'] ?? 0) > 0): ?><p class="label-mono text-[9px] text-secondary mt-0.5"><?php echo number_format($d['col_total_pendiente'], 2, ',', '.'); ?> € pendiente</p><?php endif; ?>
            </div>
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary">Clientes vinculados</p>
                <p class="text-2xl font-display font-bold text-primary"><?php echo $d['col_num_clientes'] ?? 0; ?></p>
                <?php if ($d['col_num_facturas'] ?? 0): ?><p class="label-mono text-[9px] text-secondary/60 mt-0.5"><?php echo $d['col_num_facturas']; ?> factura<?php echo $d['col_num_facturas'] != 1 ? 's' : ''; ?></p><?php endif; ?>
            </div>
        </div>

        <!-- ── Contratos + Evaluación ── -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

            <!-- Contratos del colaborador -->
            <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="font-display font-bold text-primary uppercase">Contratos</h3>
                    <a hx-get="<?php echo $perfilBase . '&tab=contratos'; ?>" hx-target="#main-content"
                       class="label-mono text-[9px] text-tertiary cursor-pointer hover:underline">Ver todos →</a>
                </div>
                <?php if (empty($d['col_contratos_propios'])): ?>
                    <p class="label-mono text-[10px] text-secondary">Sin contratos registrados.</p>
                <?php else: ?>
                <div class="space-y-2">
                <?php foreach ($d['col_contratos_propios'] as $c):
                    $esCercano  = $c['fecha_fin'] && $c['fecha_fin'] >= $hoy && $c['fecha_fin'] <= $en30d && $c['estado'] === 'activo';
                    $esPasado   = $c['fecha_fin'] && $c['fecha_fin'] < $hoy  && $c['estado'] === 'activo';
                    $diasRest   = $c['fecha_fin'] ? abs((int)(new DateTime())->diff(new DateTime($c['fecha_fin']))->days) : null;
                    $rowClass   = 'border-secondary/10 bg-surface';
                ?>
                    <div class="px-3 py-2.5 rounded-md border <?php echo $rowClass; ?>">
                        <div class="flex flex-wrap items-center gap-1.5 mb-1">
                            <span class="text-sm font-semibold text-primary"><?php echo $tipoContratoLabels[$c['tipo']] ?? s((string)$c['tipo']); ?></span>
                            <span class="<?php echo s(ui_badge_classes($ctrColors[$c['estado']] ?? 'neutral')); ?>"><?php echo ['activo'=>'Activo','vencido'=>'Vencido','pendiente_firma'=>'Pend. firma','terminado'=>'Terminado'][$c['estado']] ?? $c['estado']; ?></span>
                            <?php if ($esCercano): ?><span class="<?php echo s(ui_badge_classes('warning')); ?>">⚠ Vence pronto</span><?php endif; ?>
                            <?php if ($esPasado):  ?><span class="<?php echo s(ui_badge_classes('danger')); ?>">✗ Vencido</span><?php endif; ?>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <p class="label-mono text-[9px] text-secondary">
                                <?php echo s((string)$c['fecha_inicio']); ?> → <?php echo $c['fecha_fin'] ? s((string)$c['fecha_fin']) : '—'; ?>
                                <?php if ($diasRest !== null && in_array($c['estado'], ['activo','pendiente_firma'])): ?>
                                    <span class="text-secondary">
                                        (<?php echo $esPasado ? '-' : ''; ?><?php echo $diasRest; ?> días)
                                    </span>
                                <?php endif; ?>
                            </p>
                            <?php if (!empty($c['archivo_url'])): ?><a href="<?php echo s((string)$c['archivo_url']); ?>" target="_blank" class="label-mono text-[9px] text-tertiary underline whitespace-nowrap">📄 PDF</a><?php endif; ?>
                        </div>
                        <?php if (!empty($c['notas'])): ?><p class="label-mono text-[9px] text-secondary/70 mt-1 truncate"><?php echo s((string)$c['notas']); ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>

            <!-- Evaluación y rendimiento -->
            <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="font-display font-bold text-primary uppercase">Evaluación y rendimiento</h3>
                    <a hx-get="<?php echo $perfilBase . '&tab=evaluacion'; ?>" hx-target="#main-content"
                       class="label-mono text-[9px] text-tertiary cursor-pointer hover:underline">Ver evaluaciones →</a>
                </div>
                <?php if ($d['col_ultima_eval']): ?>
                    <?php $ev = $d['col_ultima_eval']; ?>
                    <div class="px-3 py-3 rounded-md bg-neutral/30 border border-secondary/10 space-y-1">
                        <div class="flex items-center gap-3 flex-wrap">
                            <span class="text-xl leading-none"><?php echo str_repeat('★', (int)$ev['rating']) . str_repeat('☆', 5 - (int)$ev['rating']); ?></span>
                            <span class="label-mono text-[10px] text-secondary"><?php echo ['trimestral'=>'Trimestral','anual'=>'Anual','puntual'=>'Puntual'][$ev['periodo']] ?? $ev['periodo']; ?></span>
                            <span class="label-mono text-[9px] text-secondary/60"><?php echo s((string)substr($ev['created_at'] ?? '', 0, 10)); ?></span>
                        </div>
                        <?php if (!empty($ev['comentarios'])): ?><p class="text-sm text-secondary"><?php echo s((string)$ev['comentarios']); ?></p><?php endif; ?>
                    </div>
                    <p class="label-mono text-[9px] text-secondary"><?php echo $d['col_num_evals']; ?> evaluación<?php echo $d['col_num_evals'] != 1 ? 'es' : ''; ?> en total</p>
                <?php else: ?>
                    <p class="label-mono text-[10px] text-secondary">Sin evaluaciones registradas.</p>
                <?php endif; ?>

                <?php if (!empty($d['col_hitos_recientes'])): ?>
                <div class="border-t border-secondary/10 pt-3 space-y-1.5">
                    <p class="label-mono text-[9px] text-secondary uppercase tracking-wider">Últimos hitos</p>
                    <?php foreach ($d['col_hitos_recientes'] as $h): ?>
                        <div class="flex gap-2 items-start">
                            <span class="label-mono text-[9px] text-secondary whitespace-nowrap mt-0.5"><?php echo s((string)$h['fecha']); ?></span>
                            <span class="text-sm text-primary">🏆 <?php echo s((string)$h['descripcion']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($d['col_incidencias_abiertas'])): ?>
                <div class="border-t border-secondary/10 pt-3 space-y-1.5">
                    <p class="label-mono text-[9px] uppercase tracking-wider"><span class="<?php echo s(ui_badge_classes('danger')); ?>">⚠ Incidencias abiertas (<?php echo count($d['col_incidencias_abiertas']); ?>)</span></p>
                    <?php foreach ($d['col_incidencias_abiertas'] as $inc): ?>
                        <div class="flex gap-2 items-start">
                            <span class="label-mono text-[9px] text-secondary whitespace-nowrap mt-0.5"><?php echo s((string)$inc['fecha']); ?></span>
                            <span class="text-sm text-primary"><?php echo s((string)$inc['descripcion']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>
        </div>

        <!-- ── Rol y Empresa ── -->
        <?php if (!empty($d['col_rol']) || !empty($col['empresa_nombre'])): ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <?php if (!empty($d['col_rol'])): $rol = $d['col_rol']; ?>
            <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="font-display font-bold text-primary uppercase">Rol y función</h3>
                    <a hx-get="<?php echo $perfilBase . '&tab=rol'; ?>" hx-target="#main-content"
                       class="label-mono text-[9px] text-tertiary cursor-pointer hover:underline">Editar →</a>
                </div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                    <?php if (!empty($rol['categoria'])): ?><div><dt class="label-mono text-[9px] text-secondary">Categoría</dt><dd class="text-sm text-primary"><?php echo s((string)$rol['categoria']); ?></dd></div><?php endif; ?>
                    <?php if (!empty($rol['rol_proyecto'])): ?><div><dt class="label-mono text-[9px] text-secondary">Rol</dt><dd class="text-sm text-primary"><?php echo s((string)$rol['rol_proyecto']); ?></dd></div><?php endif; ?>
                    <?php if (!empty($rol['tipo_tarifa'])): ?>
                    <div><dt class="label-mono text-[9px] text-secondary">Tarifa</dt>
                    <dd class="text-sm text-primary"><?php echo ['fijo'=>'Fijo','por_hora'=>'Por hora','por_proyecto'=>'Por proyecto','comision'=>'Comisión %'][$rol['tipo_tarifa']] ?? s((string)$rol['tipo_tarifa']); ?>
                    <?php if (!empty($rol['comision_tarifa'])): ?> · <strong><?php echo number_format((float)$rol['comision_tarifa'], 2, ',', '.'); ?></strong><?php endif; ?></dd></div>
                    <?php endif; ?>
                    <?php if (!empty($rol['nivel_acceso_crm'])): ?><div><dt class="label-mono text-[9px] text-secondary">Acceso CRM</dt><dd class="text-sm text-primary"><?php echo ['sin_acceso'=>'Sin acceso','lectura'=>'Lectura','escritura'=>'Escritura','administrador'=>'Admin'][$rol['nivel_acceso_crm']] ?? s((string)$rol['nivel_acceso_crm']); ?></dd></div><?php endif; ?>
                    <?php if (!empty($rol['prioridad'])): ?><div><dt class="label-mono text-[9px] text-secondary">Prioridad</dt><dd class="text-sm text-primary"><?php echo ['alta'=>'🔴 Alta','media'=>'🟡 Media','baja'=>'🟢 Baja'][$rol['prioridad']] ?? s((string)$rol['prioridad']); ?></dd></div><?php endif; ?>
                </dl>
            </section>
            <?php endif; ?>

            <?php if (!empty($col['empresa_nombre'])): ?>
            <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="font-display font-bold text-primary uppercase">Empresa</h3>
                    <a hx-get="<?php echo $perfilBase . '&tab=empresa'; ?>" hx-target="#main-content"
                       class="label-mono text-[9px] text-tertiary cursor-pointer hover:underline">Editar →</a>
                </div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                    <div class="col-span-2"><dt class="label-mono text-[9px] text-secondary">Razón social</dt><dd class="text-sm text-primary font-semibold"><?php echo s((string)$col['empresa_nombre']); ?></dd></div>
                    <?php if (!empty($col['cargo'])): ?><div><dt class="label-mono text-[9px] text-secondary">Cargo</dt><dd class="text-sm text-primary"><?php echo s((string)$col['cargo']); ?></dd></div><?php endif; ?>
                    <?php if (!empty($col['departamento'])): ?><div><dt class="label-mono text-[9px] text-secondary">Departamento</dt><dd class="text-sm text-primary"><?php echo s((string)$col['departamento']); ?></dd></div><?php endif; ?>
                    <?php if (!empty($col['zona_geografica'])): ?><div><dt class="label-mono text-[9px] text-secondary">Zona</dt><dd class="text-sm text-primary"><?php echo s((string)$col['zona_geografica']); ?></dd></div><?php endif; ?>
                    <?php if (!empty($col['email_corporativo'])): ?><div><dt class="label-mono text-[9px] text-secondary">Email corp.</dt><dd class="text-sm text-primary break-all"><?php echo s((string)$col['email_corporativo']); ?></dd></div><?php endif; ?>
                </dl>
            </section>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- ── Estadísticas globales del módulo ── -->
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
            <h3 class="label-mono text-[10px] text-secondary uppercase tracking-wider">Estadísticas globales del módulo</h3>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <?php if ($fVisible('kpi_total')): ?>
                <div class="bg-neutral/40 rounded-md p-3">
                    <p class="label-mono text-[9px] text-secondary">Total colaboradores</p>
                    <p class="text-2xl font-display font-bold text-primary"><?php echo $d['total'] ?? 0; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($fVisible('kpi_activos')): ?>
                <div class="bg-neutral/40 rounded-md p-3">
                    <p class="label-mono text-[9px] text-secondary">Activos</p>
                    <p class="text-2xl font-display font-bold text-primary"><?php echo $d['activos'] ?? 0; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($fVisible('kpi_contratos')): ?>
                <div class="bg-neutral/40 rounded-md p-3">
                    <p class="label-mono text-[9px] text-secondary">Contratos venciendo (30d)</p>
                    <p class="text-2xl font-display font-bold text-primary"><?php echo count($d['contratos_pronto'] ?? []); ?></p>
                </div>
                <?php endif; ?>
                <?php if ($fVisible('kpi_pagado')): ?>
                <div class="bg-neutral/40 rounded-md p-3">
                    <p class="label-mono text-[9px] text-secondary">Pagado este mes</p>
                    <p class="text-xl font-display font-bold text-primary"><?php echo number_format($d['pagado_mes'] ?? 0, 2, ',', '.'); ?> €</p>
                </div>
                <?php endif; ?>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php if ($fVisible('chart_tipo')): ?>
                <div class="space-y-2">
                    <p class="label-mono text-[9px] text-secondary uppercase tracking-wider">Distribución por tipo</p>
                    <?php foreach ($tipoLabels as $v => $l): ?>
                        <?php $cnt = $porTipo[$v] ?? 0; $pct = ($d['total'] ?? 0) > 0 ? round($cnt / $d['total'] * 100) : 0; ?>
                        <div>
                            <div class="flex justify-between label-mono text-[9px] mb-1">
                                <span class="text-secondary"><?php echo s($l); ?></span>
                                <span class="text-primary font-bold"><?php echo $cnt; ?> (<?php echo $pct; ?>%)</span>
                            </div>
                            <div class="h-1.5 rounded-full bg-neutral overflow-hidden">
                                <div class="h-full bg-tertiary rounded-full" style="width:<?php echo $pct; ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if ($fVisible('chart_contratos')): ?>
                <div class="space-y-2">
                    <p class="label-mono text-[9px] text-secondary uppercase tracking-wider">Contratos próximos a vencer (módulo)</p>
                    <?php if (empty($d['contratos_pronto'])): ?>
                        <p class="label-mono text-[9px] text-secondary">Ningún contrato vence en los próximos 30 días.</p>
                    <?php else: ?>
                        <ul class="space-y-1.5">
                            <?php foreach ($d['contratos_pronto'] as $c): ?>
                                <li class="flex justify-between items-center px-3 py-1.5 rounded-md bg-surface border border-secondary/10">
                                    <span class="text-sm text-primary"><?php echo s(trim($c['nombre'] . ' ' . $c['apellidos'])); ?></span>
                                    <span class="label-mono text-[9px] text-secondary whitespace-nowrap ml-2"><?php echo s((string)$c['fecha_fin']); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>

    </div>

    <!-- ─── TAB: CLIENTES ────────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'clientes'): ?>
    <?php $rels = $d['rels'] ?? []; ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-display font-bold text-primary uppercase">Clientes vinculados</h3>
            <div class="flex items-center gap-2">
                <?php echo col_settings_gear('clientes', $colId, $canManageSections); ?>
                <?php if ($canEdit): ?><button onclick="document.getElementById('col-add-cliente').classList.toggle('hidden')"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Vincular cliente</button><?php endif; ?>
            </div>
        </div>

        <div id="col-add-cliente" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20 space-y-3">
            <div>
                <label for="col-buscar-cliente" class="<?= s(ui_field_label_classes()) ?>">Buscar cliente</label>
                <input type="text" id="col-buscar-cliente" placeholder="Nombre, email o teléfono..."
                       hx-get="<?php echo $perfilBase . '&action=search_clientes'; ?>"
                       hx-target="#col-resultados-clientes"
                       hx-trigger="input changed delay:400ms"
                       name="q"
                       class="<?php echo s(ui_field_classes()); ?> ui-field">
                <div id="col-resultados-clientes" class="mt-1 space-y-1"></div>
            </div>
            <form id="col-form-vincular" hx-post="<?php echo $perfilBase . '&action=link_cliente&tab=clientes'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="cliente_id" id="col-cliente-id-sel" value="">
                <div id="col-cliente-sel-info" class="hidden rounded-md px-3 py-2 mb-3 <?php echo s(ui_badge_classes('success')); ?>"></div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php if ($fVisible('tipo_relacion')): echo col_select('tipo_relacion', 'Tipo de relación', 'comercial_asignado', ['gestor'=>'Gestor','proveedor_servicio'=>'Proveedor de servicio','comercial_asignado'=>'Comercial asignado','consultor'=>'Consultor'], $fRequired('tipo_relacion', false)); endif; ?>
                    <?php if ($fVisible('fecha_vinculacion')): echo col_input('fecha_vinculacion', 'Fecha de vinculación', date('Y-m-d'), 'date', $fRequired('fecha_vinculacion', true)); endif; ?>
                    <?php if ($fVisible('estado')): echo col_select('estado', 'Estado relación', 'activo', ['activo'=>'Activo','en_espera'=>'En espera','en_negociacion'=>'En negociación','finalizado'=>'Finalizado'], $fRequired('estado', false)); endif; ?>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <?php if ($canEdit): ?><button type="button" onclick="document.getElementById('col-add-cliente').classList.add('hidden')" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                    <button type="submit" id="col-btn-vincular" disabled class="<?= s(ui_button_classes('primary', 'sm')) ?> disabled:opacity-40">Vincular</button><?php endif; ?>
                </div>
            </form>
            <script data-fragment-script="colaboradores-perfil-1">
            (function(){
                document.getElementById('col-resultados-clientes').addEventListener('click', function(e){
                    var btn = e.target.closest('[data-cliente-id]');
                    if (!btn) return;
                    document.getElementById('col-cliente-id-sel').value = btn.dataset.clienteId;
                    document.getElementById('col-cliente-sel-info').textContent = '✓ Seleccionado: ' + btn.dataset.clienteNombre;
                    document.getElementById('col-cliente-sel-info').classList.remove('hidden');
                    document.getElementById('col-btn-vincular').disabled = false;
                    document.getElementById('col-resultados-clientes').innerHTML = '';
                    document.getElementById('col-buscar-cliente').value = btn.dataset.clienteNombre;
                });
            })();
            </script>
        </div>

        <?php if (empty($rels)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay clientes vinculados.</p>
        <?php else: ?>
            <?php
            $relLabels = ['gestor'=>'Gestor','proveedor_servicio'=>'Proveedor servicio','comercial_asignado'=>'Comercial asignado','consultor'=>'Consultor'];
            $relEstadoColors = ['activo'=>'success','en_espera'=>'warning','en_negociacion'=>'info','finalizado'=>'neutral'];
            ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-secondary/10">
                        <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal">Cliente</th>
                        <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Tipo relación</th>
                        <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Desde</th>
                        <th class="py-2 text-left label-mono text-[10px] text-secondary font-normal">Estado</th>
                        <th class="py-2 text-right label-mono text-[10px] text-secondary font-normal">Acción</th>
                    </tr></thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php foreach ($rels as $r): ?>
                            <tr>
                                <td class="py-2 font-semibold text-primary">
                                    <?php echo s((string)($r['cliente_nombre'] ?? '')); ?>
                                    <p class="label-mono text-[9px] text-secondary font-normal"><?php echo s((string)($r['cliente_email'] ?? '')); ?></p>
                                </td>
                                <td class="py-2 text-secondary hidden md:table-cell"><?php echo $relLabels[$r['tipo_relacion']] ?? s($r['tipo_relacion']); ?></td>
                                <td class="py-2 text-secondary hidden md:table-cell"><?php echo s((string)$r['fecha_vinculacion']); ?></td>
                                <td class="py-2"><span class="<?php echo s(ui_badge_classes($relEstadoColors[$r['estado']] ?? 'neutral')); ?>"><?php echo ['activo'=>'Activo','en_espera'=>'En espera','en_negociacion'=>'En negociación','finalizado'=>'Finalizado'][$r['estado']] ?? $r['estado']; ?></span></td>
                                <td class="py-2 text-right">
                                    <form hx-post="<?php echo $perfilBase . '&action=unlink_cliente&tab=clientes'; ?>" hx-target="#main-content" hx-confirm="¿Desvincular este cliente?" class="inline">
                                        <input type="hidden" name="rel_id" value="<?php echo (int)$r['id']; ?>">
                                        <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                                        <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">Desvincular</button><?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if (!empty($customFields)): ?>
        <div class="border-t border-secondary/10 pt-4 space-y-3">
            <h4 class="label-mono text-[10px] text-secondary uppercase">Campos personalizados</h4>
            <form hx-post="<?php echo $perfilBase . '&action=custom_field_values_save&tab=clientes'; ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="seccion" value="clientes">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($customFields as $cf): echo col_custom_field_input($cf, (string)($customValues[(int)$cf['id']] ?? ''), isset($validationErrors[(int)$cf['id']])); endforeach; ?>
                </div>
                <div class="flex justify-end mt-3">
                    <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Guardar campos personalizados</button><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </section>
    <!-- ─── TAB: SECCIÓN PERSONALIZADA ─────────────────────────────────────────── -->
    <?php elseif (!empty($customSectionsMap[$tab])): ?>
    <?php $currentSection = $customSectionsMap[$tab]; ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-display font-bold text-primary uppercase">
                <?php if ($currentSection['icono']): ?><?php echo s($currentSection['icono']); ?> <?php endif; ?>
                <?php echo s($currentSection['nombre']); ?>
            </h3>
            <?php echo col_settings_gear($tab, $colId, $canManageSections); ?>
        </div>
        <?php if (!empty($customFields)): ?>
        <div class="space-y-3">
            <form hx-post="<?php echo $perfilBase . '&action=custom_field_values_save&tab=' . urlencode($tab); ?>" hx-target="#main-content">
                <input type="hidden" name="colaborador_id" value="<?php echo $colId; ?>">
                <input type="hidden" name="seccion" value="<?php echo s($tab); ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($customFields as $cf): echo col_custom_field_input($cf, (string)($customValues[(int)$cf['id']] ?? ''), isset($validationErrors[(int)$cf['id']])); endforeach; ?>
                </div>
                <div class="flex justify-end mt-3">
                    <?php if ($canEdit): ?><button type="submit" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Guardar</button><?php endif; ?>
                </div>
            </form>
        </div>
        <?php else: ?>
        <p class="label-mono text-[10px] text-secondary">Esta sección no tiene campos configurados aún.
            <?php if ($canManageSections): ?><a hx-get="router.php?view=col_section_settings&seccion=<?php echo urlencode($tab); ?>&colId=<?php echo $colId; ?>" hx-target="#main-content" class="text-tertiary underline cursor-pointer">Añadir campos</a>.<?php endif; ?>
        </p>
        <?php endif; ?>
    </section>
    <?php endif; ?>

</div>

<!-- ─── MEJORA 2: JavaScript para integración de Medios ──────────────────────── -->
<script data-fragment-script="colaboradores-perfil-2">
function colFotoPreview(url) {
    var preview = document.getElementById('col-foto-preview');
    var img = document.getElementById('col-foto-img');
    if (!preview || !img) return;
    if (url) {
        img.src = url;
        preview.classList.remove('hidden');
    } else {
        preview.classList.add('hidden');
    }
}

function colAbrirMediaFoto(colId) {
    var w = 900, h = 600;
    var left = Math.max(0, (screen.width - w) / 2);
    var top = Math.max(0, (screen.height - h) / 2);
    var url = 'router.php?view=media_browser&entity_type=colaboradores&entity_id=' + colId + '&mode=select&mime_filter=image&callback=colMediaFotoCallback';
    window._colMediaBrowserWin = window.open(url, 'col_media_browser', 'width=' + w + ',height=' + h + ',left=' + left + ',top=' + top + ',resizable=yes,scrollbars=yes');
}

function colMediaFotoCallback(fileUrl) {
    var input = document.getElementById('col-foto-url-input');
    if (input) {
        input.value = fileUrl;
        colFotoPreview(fileUrl);
    }
    if (window._colMediaBrowserWin) {
        window._colMediaBrowserWin.close();
        window._colMediaBrowserWin = null;
    }
}

// Listen for postMessage from media browser popup
window.addEventListener('message', function(event) {
    if (event.data && event.data.type === 'col_media_select' && event.data.url) {
        colMediaFotoCallback(event.data.url);
    }
}, false);

function colSubirFoto(input, colId) {
    if (!input.files || !input.files[0]) return;
    var uploading = document.getElementById('col-foto-uploading');
    if (uploading) uploading.classList.remove('hidden');

    var formData = new FormData();
    formData.append('file', input.files[0]);
    formData.append('colaborador_id', colId);

    fetch('router.php?view=colaboradores_perfil&action=media_foto_upload&id=' + colId, {
        method: 'POST',
        body: formData
    })
    .then(function(r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    })
    .then(function(data) {
        if (uploading) uploading.classList.add('hidden');
        if (data.ok && data.url) {
            var input2 = document.getElementById('col-foto-url-input');
            if (input2) input2.value = data.url;
            colFotoPreview(data.url);
        } else {
            alert('Error al subir la imagen: ' + (data.error || 'Error desconocido'));
        }
    })
    .catch(function(err) {
        if (uploading) uploading.classList.add('hidden');
        alert('Error al subir la imagen. Comprueba la conexión e inténtalo de nuevo.');
    });

    // Reset file input so same file can be re-selected if needed
    input.value = '';
}

// ── Contrato PDF: integración con Medios ─────────────────────────────────────

function colAbrirMediaContrato(colId) {
    if (typeof window.coreOpenMediaPicker === 'function') {
        window.coreOpenMediaPicker({
            entityType:   'colaboradores',
            entityId:     colId,
            contextTitle: 'Archivos del colaborador',
            targetInputId: 'col-contrato-url-input',
            targetLabelId: ''
        });
        return;
    }
    window.crmNotify
        ? window.crmNotify('No se pudo abrir Medios en este momento.', 'error')
        : alert('No se pudo abrir Medios en este momento.');
}

// Reaccionar cuando coreOpenMediaPicker rellena el input (evento change)
document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'col-contrato-url-input') {
        colContratoUrlChange(e.target.value);
    }
});

function colContratoUrlChange(url) {
    var preview = document.getElementById('col-contrato-preview');
    var link    = document.getElementById('col-contrato-link');
    if (!preview || !link) return;
    if (url) {
        link.href = url;
        var parts = url.split('/');
        link.textContent = parts[parts.length - 1] || 'Ver PDF adjunto';
        preview.classList.remove('hidden');
    } else {
        preview.classList.add('hidden');
    }
}

function colSubirContrato(fileInput, colId) {
    if (!fileInput.files || !fileInput.files[0]) return;
    var uploading = document.getElementById('col-contrato-uploading');
    if (uploading) uploading.classList.remove('hidden');

    var formData = new FormData();
    formData.append('file', fileInput.files[0]);
    formData.append('colaborador_id', colId);

    fetch('router.php?view=colaboradores_perfil&action=media_contrato_upload&id=' + colId, {
        method: 'POST',
        body: formData
    })
    .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    })
    .then(function (data) {
        if (uploading) uploading.classList.add('hidden');
        if (data.ok && data.url) {
            var urlInput = document.getElementById('col-contrato-url-input');
            if (urlInput) urlInput.value = data.url;
            colContratoUrlChange(data.url);
        } else {
            alert('Error al subir el archivo: ' + (data.error || 'Error desconocido'));
        }
    })
    .catch(function () {
        if (uploading) uploading.classList.add('hidden');
        alert('Error al subir el archivo. Comprueba la conexión e inténtalo de nuevo.');
    });

    fileInput.value = ''; // Permite re-seleccionar el mismo archivo si es necesario
}
</script>

<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>

<script data-fragment-script="col-guide-steps-perfil">
window.colGuideSteps = window.colGuideSteps || {};
window.colGuideSteps.perfil = [
  { sel: null, title: 'Ficha del colaborador', text: 'Vista completa de una persona o empresa colaboradora, organizada en pestañas: perfil, empresa, rol, contratos, evaluación, facturación, dashboard y clientes vinculados. Qué pestañas ves y qué campos son obligatorios depende de cómo lo haya configurado el administrador del módulo.' },
  { sel: '#col-guide-tabs', title: 'Pestañas de la ficha', text: 'Perfil (datos personales/profesionales), Empresa (si colabora a través de una empresa), Rol y Función (categoría, manager, tarifa), Contratos, Evaluación (valoraciones, hitos, incidencias), Facturación (pagos y facturas), Dashboard (resumen personal) y Clientes (vínculo con clientes del CRM).' },
  { sel: 'a[href*="tab=perfil"]', title: 'Perfil', text: 'Datos personales y profesionales: contacto, cargo, fechas, tipo y estado. La foto de perfil se puede pegar por URL, elegir desde Medios o subir un archivo nuevo.' },
  { sel: 'a[href*="tab=empresa"]', title: 'Empresa', text: 'Solo tiene sentido si el colaborador trabaja a través de una empresa (CIF, razón social, sector…). Si la empresa ya está vinculada a un cliente del CRM, lo verás indicado debajo del formulario.' },
  { sel: 'a[href*="tab=rol"]', title: 'Rol y Función', text: 'Categoría de colaboración, rol en el proyecto, nivel de acceso al CRM, responsable/manager y tipo de tarifa (fijo, por hora, por proyecto o comisión).' },
  { sel: 'a[href*="tab=contratos"]', title: 'Contratos', text: '«+ Añadir contrato» registra el tipo (laboral, mercantil, NDA…), fechas y el PDF adjunto (subido o elegido desde Medios). Un contrato activo que vence en menos de 30 días se marca con «⚠ Vence pronto».' },
  { sel: 'a[href*="tab=evaluacion"]', title: 'Evaluación', text: 'Tres bloques: evaluaciones de rendimiento (puntuación 1-5 con estrellas), hitos y logros, e incidencias (abiertas/cerradas). Todo queda en el historial de esta pestaña, no se puede editar después de guardado.' },
  { sel: 'a[href*="tab=facturacion"]', title: 'Facturación', text: 'Pagos que la empresa hace al colaborador y facturas que el colaborador emite. Las tarjetas superiores («Total pagado» / «Pendiente de pago») se calculan solo con los pagos, no con las facturas.' },
  { sel: 'a[href*="tab=dashboard"]', title: 'Dashboard', text: 'Resumen personal: antigüedad, contratos activos, total cobrado y clientes vinculados, más un acceso rápido a los últimos contratos, evaluación e incidencias. Al final también hay estadísticas globales del módulo (no solo de este colaborador).' },
  { sel: 'a[href*="tab=clientes"]', title: 'Clientes', text: '«+ Vincular cliente» busca en los clientes del CRM y crea una relación con tipo (gestor, proveedor de servicio, comercial asignado, consultor), fecha y estado — así se sabe qué colaborador lleva a qué cliente.' }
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
