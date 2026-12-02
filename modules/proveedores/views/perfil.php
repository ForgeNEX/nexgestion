<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/section_cf_helper.php';

// ── Endpoint JSON: obtener historial de precios ────────────────────────────────
if (isset($_GET['_get_historial']) && (int)$_GET['_get_historial'] > 0) {
    $__ppId = (int)$_GET['_get_historial'];
    $__hist = [];
    try {
        $__st = $pdo->prepare('SELECT fecha_registro, precio, precio_anterior, moneda, usuario_nombre FROM prov_historial_precios WHERE proveedor_producto_id = ? ORDER BY fecha_registro DESC, id DESC LIMIT 200');
        $__st->execute([$__ppId]);
        foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__h) {
            $__ts = strtotime($__h['fecha_registro']);
            $__hist[] = [
                'fecha' => $__h['fecha_registro'],
                'fecha_fmt' => $__ts ? date('d/m/Y H:i', $__ts) : $__h['fecha_registro'],
                'precio' => $__h['precio'],
                'precio_anterior' => $__h['precio_anterior'],
                'moneda' => $__h['moneda'] ?? 'EUR',
                'usuario' => $__h['usuario_nombre'] ?? null
            ];
        }
    } catch (Throwable $e) {}
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['hist' => $__hist]);
    return;
}

// ── Historial de precios — respuesta parcial ──────────────────────────────────
if (isset($_GET['_hist_pp']) && (int)$_GET['_hist_pp'] > 0) {
    $__ppId      = (int)$_GET['_hist_pp'];
    $__prodNom   = '';
    $__hist      = [];
    $__histCols  = ['precio_anterior' => true, 'variacion' => true, 'usuario' => true];
    $__histPeriod = 'full';
    try {
        $__stCfg = $pdo->query("SELECT clave, valor FROM prov_module_settings WHERE clave IN ('hist_cols_visible','hist_periodo_defecto')");
        foreach ($__stCfg->fetchAll(PDO::FETCH_ASSOC) as $__r) {
            if ($__r['clave'] === 'hist_cols_visible')    { $__d2 = json_decode($__r['valor'], true); if (is_array($__d2)) $__histCols = $__d2; }
            if ($__r['clave'] === 'hist_periodo_defecto') $__histPeriod = $__r['valor'];
        }
    } catch (Throwable $e) {}
    try {
        $__st = $pdo->prepare('SELECT p.nombre AS prod_nombre, pr.nombre AS prov_nombre FROM prov_proveedor_producto pp JOIN prov_productos p ON p.id=pp.producto_id JOIN prov_proveedores pr ON pr.id=pp.proveedor_id WHERE pp.id=? LIMIT 1');
        $__st->execute([$__ppId]);
        $__row2   = $__st->fetch(PDO::FETCH_ASSOC);
        $__prodNom = (string)($__row2['prod_nombre'] ?? '');
        $__provNom = (string)($__row2['prov_nombre'] ?? '');
    } catch (Throwable $e) { $__provNom = ''; }
    try {
        $__st = $pdo->prepare('SELECT fecha_registro, precio, precio_anterior, moneda, usuario_nombre FROM prov_historial_precios WHERE proveedor_producto_id = ? ORDER BY fecha_registro DESC, id DESC LIMIT 200');
        $__st->execute([$__ppId]);
        $__hist = $__st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $__e) {}
    if ($__histPeriod !== 'full' && !empty($__hist)) {
        $__months = ['3m' => 3, '6m' => 6, '12m' => 12][$__histPeriod] ?? null;
        if ($__months) {
            $__cutoff = strtotime("-{$__months} months");
            $__hist   = array_values(array_filter($__hist, fn($h) => strtotime($h['fecha_registro']) >= $__cutoff));
        }
    }
    $__htitle = 'HISTORIAL DE PRECIOS';
    if ($__prodNom) $__htitle .= ' — ' . htmlspecialchars($__prodNom, ENT_QUOTES);
    if ($__provNom) $__htitle .= ' · ' . htmlspecialchars($__provNom, ENT_QUOTES);
    echo '<h4 class="font-display font-bold text-primary text-sm uppercase mb-3">' . $__htitle . '</h4>';
    if (empty($__hist)) {
        echo '<p class="label-mono text-[10px] text-secondary italic">Aún no hay registros de precio para este producto.</p>';
    } else {
        echo '<div class="overflow-x-auto">';
        echo '<table class="w-full text-xs"><thead><tr class="border-b border-secondary/10 bg-neutral/30">';
        echo '<th class="px-2 py-1.5 text-left label-mono text-[9px] text-secondary font-normal">Fecha</th>';
        if (!empty($__histCols['precio_anterior'])) echo '<th class="px-2 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Precio anterior</th>';
        echo '<th class="px-2 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Precio nuevo</th>';
        if (!empty($__histCols['variacion'])) echo '<th class="px-2 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Variación</th>';
        if (!empty($__histCols['usuario'])) echo '<th class="px-2 py-1.5 text-left label-mono text-[9px] text-secondary font-normal">Usuario</th>';
        echo '</tr></thead><tbody class="divide-y divide-secondary/5">';
        $__cnt = count($__hist);
        for ($__i = 0; $__i < $__cnt; $__i++) {
            $__h     = $__hist[$__i];
            $__nuevo = (float)$__h['precio'];
            $__mon   = htmlspecialchars((string)($__h['moneda'] ?? 'EUR'), ENT_QUOTES);
            if ($__h['precio_anterior'] !== null) {
                $__ant = (float)$__h['precio_anterior'];
            } elseif (isset($__hist[$__i + 1])) {
                $__ant = (float)$__hist[$__i + 1]['precio'];
            } else {
                $__ant = null;
            }
            $__ts = strtotime((string)$__h['fecha_registro']);
            $__fechaFmt = $__ts ? date('d/m/Y H:i', $__ts) : htmlspecialchars((string)$__h['fecha_registro'], ENT_QUOTES);
            if ($__ant !== null) {
                $__diff = $__nuevo - $__ant;
                $__pct  = $__ant > 0 ? round($__diff / $__ant * 100, 1) : 0;
                $__sign = $__diff >= 0 ? '+' : '';
                if ($__diff > 0.001)       $__varHtml = '<span class="text-red-600">↑ ' . $__sign . number_format($__diff,2,',','.') . ' ' . $__mon . ' / ' . $__sign . number_format($__pct,1) . '%</span>';
                elseif ($__diff < -0.001)  $__varHtml = '<span class="text-emerald-600">↓ ' . number_format($__diff,2,',','.') . ' ' . $__mon . ' / ' . number_format($__pct,1) . '%</span>';
                else                       $__varHtml = '<span class="text-secondary">= Sin cambio</span>';
                $__antHtml = number_format($__ant,2,',','.') . ' ' . $__mon;
            } else {
                $__varHtml = '<span class="label-mono text-[9px] text-secondary/60 italic">Primera entrada</span>';
                $__antHtml = '—';
            }
            $__uname = !empty($__h['usuario_nombre']) ? htmlspecialchars((string)$__h['usuario_nombre'], ENT_QUOTES) : '—';
            echo '<tr>';
            echo '<td class="px-2 py-1.5 text-secondary label-mono text-[9px] whitespace-nowrap">' . $__fechaFmt . '</td>';
            if (!empty($__histCols['precio_anterior'])) echo '<td class="px-2 py-1.5 text-right font-mono text-secondary">' . $__antHtml . '</td>';
            echo '<td class="px-2 py-1.5 text-right font-mono text-primary font-semibold">' . number_format($__nuevo,2,',','.') . ' ' . $__mon . '</td>';
            if (!empty($__histCols['variacion'])) echo '<td class="px-2 py-1.5 text-right whitespace-nowrap">' . $__varHtml . '</td>';
            if (!empty($__histCols['usuario'])) echo '<td class="px-2 py-1.5 text-secondary label-mono text-[9px]">' . $__uname . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
    return;
}
$provId = (int)($_GET['id'] ?? 0);
$tab    = trim($_GET['tab'] ?? 'resumen');
$flash  = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$userId = (int)($_SESSION['user_id'] ?? 0);


$validTabs = ['resumen','datos','contactos','productos','pedidos','documentos','evaluacion','notas'];
// For backward compat: if tab=campos_extra, redirect to first custom field or fall back to datos
if ($tab === 'campos_extra') $tab = 'datos';
if (!in_array($tab, $validTabs, true) && !str_starts_with($tab, 'cf_')) $tab = 'datos';

$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('proveedores', 'prov_section_settings.gestionar', $groupId)
    : false;

$prov = null;
try {
    $st = $pdo->prepare('SELECT * FROM prov_proveedores WHERE id = ?');
    $st->execute([$provId]);
    $prov = $st->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

if (!$prov) {
    echo '<div data-module-root="proveedores" class="p-6 space-y-3"><p class="text-red-600 label-mono text-sm">Proveedor no encontrado.</p>'
       . '<a hx-get="router.php?view=proveedores_panel" hx-target="#main-content" class="' . htmlspecialchars(ui_button_classes("secondary", "sm"), ENT_QUOTES, "UTF-8") . ' inline-flex gap-1" hx-push-url="true"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver</a></div>';
    return;
}

// Cargar campos personalizados (antes de construir $tabsNav para inyectarlos como tabs)
$customFields = [];
$customValues = [];
try {
    $st = $pdo->prepare('SELECT * FROM prov_custom_fields WHERE entidad="proveedor" AND visible=1 ORDER BY orden ASC');
    $st->execute();
    $customFields = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($customFields)) {
        $cfIds = array_column($customFields, 'id');
        $in = implode(',', array_fill(0, count($cfIds), '?'));
        $st = $pdo->prepare("SELECT field_id, valor FROM prov_custom_field_values WHERE entidad_id = ? AND field_id IN ({$in})");
        $st->execute(array_merge([$provId], $cfIds));
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $customValues[(int)$r['field_id']] = $r['valor'];
    }
} catch (Throwable $e) {}

// Estadísticas de actividad del proveedor (para bloque de resumen)
$provStats = ['total_pedidos' => 0, 'total_gasto' => 0.0, 'ult_pedido_fecha' => null, 'ult_pedido_estado' => null, 'num_productos' => 0];
try {
    $__st = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(total),0) AS gasto FROM prov_pedidos WHERE proveedor_id = ? AND estado NOT IN ('cancelado','borrador')");
    $__st->execute([$provId]);
    $__r = $__st->fetch(PDO::FETCH_ASSOC);
    $provStats['total_pedidos'] = (int)$__r['cnt'];
    $provStats['total_gasto']   = (float)$__r['gasto'];
} catch (Throwable $e) {}
try {
    $__st = $pdo->prepare('SELECT fecha_pedido, estado FROM prov_pedidos WHERE proveedor_id = ? ORDER BY fecha_pedido DESC, id DESC LIMIT 1');
    $__st->execute([$provId]);
    $__r = $__st->fetch(PDO::FETCH_ASSOC);
    if ($__r) { $provStats['ult_pedido_fecha'] = $__r['fecha_pedido']; $provStats['ult_pedido_estado'] = $__r['estado']; }
} catch (Throwable $e) {}
try {
    $__st = $pdo->prepare('SELECT COUNT(*) FROM prov_proveedor_producto WHERE proveedor_id = ?');
    $__st->execute([$provId]);
    $provStats['num_productos'] = (int)$__st->fetchColumn();
} catch (Throwable $e) {}

// Estados dinámicos desde prov_estados (fallback a los de fábrica)
$estadoColors = ['activo'=>'text-emerald-700 bg-emerald-500/10','inactivo'=>'text-secondary bg-neutral','en_evaluacion'=>'text-amber-700 bg-amber-500/10'];
$estadoLabels = ['activo'=>'Activo','inactivo'=>'Inactivo','en_evaluacion'=>'En evaluación'];
try {
    $__estRows = $pdo->query('SELECT slug, nombre, color_class FROM prov_estados ORDER BY orden ASC')->fetchAll(PDO::FETCH_ASSOC);
    if ($__estRows) {
        $estadoColors = []; $estadoLabels = [];
        foreach ($__estRows as $__er) {
            $estadoColors[$__er['slug']] = (string)$__er['color_class'];
            $estadoLabels[$__er['slug']] = (string)$__er['nombre'];
        }
    }
} catch (Throwable $e) {}
$perfilBase = 'router.php?view=proveedores_perfil&id=' . $provId;
$tabsNav = ['resumen'=>'Resumen','datos'=>'Datos','contactos'=>'Contactos','productos'=>'Productos','pedidos'=>'Pedidos','documentos'=>'Documentos','evaluacion'=>'Evaluación','notas'=>'Notas'];
// Inject custom fields as independent tabs
foreach ($customFields as $cf) {
    $tabsNav['cf_'.(int)$cf['id']] = htmlspecialchars($cf['label'], ENT_QUOTES, 'UTF-8');
}

// Ocultar tabs según visibilidad configurada en Ajustes -> prov_profile_sections
$_managedSections = ['datos','contactos','productos','pedidos','documentos','evaluacion'];
try {
    $__st = $pdo->query('SELECT slug, visible FROM prov_profile_sections');
    foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__row) {
        if (!(int)$__row['visible'] && isset($tabsNav[$__row['slug']])) {
            unset($tabsNav[$__row['slug']]);
        }
    }
} catch (Throwable $e) {}
// Si el tab activo fue ocultado, caer a datos
if (!array_key_exists($tab, $tabsNav) && in_array($tab, $_managedSections, true)) {
    $tab = 'datos';
}



// Cargar configuración de campos de la sección activa
$seccionSettings = [];
$seccionCF       = [];
$seccionCFVals   = [];
if (in_array($tab, ['datos','contactos','productos','documentos','evaluacion'], true)) {
    try {
        $__st = $pdo->prepare('SELECT campo, visible, requerido FROM prov_section_settings WHERE seccion = ?');
        $__st->execute([$tab]);
        foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__r) {
            $seccionSettings[$__r['campo']] = ['visible' => (bool)$__r['visible'], 'requerido' => (bool)$__r['requerido']];
        }
    } catch (Throwable $e) {}
    $seccionCF = prov_section_cf_list($pdo, $tab);
    if ($tab === 'datos' && !empty($seccionCF)) {
        try {
            $__cfIds = implode(',', array_map('intval', array_column($seccionCF, 'id')));
            $__st = $pdo->prepare("SELECT cf_id, valor FROM prov_section_cfv WHERE proveedor_id = ? AND cf_id IN ({$__cfIds})");
            $__st->execute([$provId]);
            foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__r) {
                $seccionCFVals[(int)$__r['cf_id']] = $__r['valor'];
            }
        } catch (Throwable $e) {}
    }
}
// Compatibilidad con panel.php — calificación se gestiona ahora desde $seccionSettings
$showCalificacion = isset($seccionSettings['calificacion']) ? (bool)$seccionSettings['calificacion']['visible'] : true;

// Cargar etiquetas — después de validar que existe el proveedor
$allEtiquetas = [];
$provEtiquetas = [];
try {
    $st = $pdo->query('SELECT * FROM prov_etiquetas ORDER BY orden ASC');
    $allEtiquetas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if ((int)$provId > 0) {
        $st = $pdo->prepare('SELECT e.* FROM prov_etiquetas e INNER JOIN prov_proveedor_etiquetas pe ON e.id = pe.etiqueta_id WHERE pe.proveedor_id = ? ORDER BY e.orden ASC');
        $st->execute([$provId]);
        $provEtiquetas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {}

// Datos por tab
$d = [];
switch ($tab) {
    case 'resumen':
        // Cargar datos para el resumen
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM prov_contactos WHERE proveedor_id=?');
            $st->execute([$provId]); $d['num_contactos'] = (int)$st->fetchColumn();

            $st = $pdo->prepare('SELECT * FROM prov_contactos WHERE proveedor_id=? ORDER BY nombre LIMIT 3');
            $st->execute([$provId]); $d['contactos_sample'] = $st->fetchAll(PDO::FETCH_ASSOC);

            $st = $pdo->prepare('SELECT COUNT(*) FROM prov_notas WHERE proveedor_id=?');
            $st->execute([$provId]); $d['num_notas'] = (int)$st->fetchColumn();

            $st = $pdo->prepare('SELECT * FROM prov_notas WHERE proveedor_id=? ORDER BY created_at DESC LIMIT 1');
            $st->execute([$provId]); $d['nota_reciente'] = $st->fetch(PDO::FETCH_ASSOC);

            // Estadísticas de productos
            $st = $pdo->prepare('SELECT COUNT(*) cnt, MIN(precio_compra) minp, MAX(precio_compra) maxp, AVG(precio_compra) avgp FROM prov_proveedor_producto WHERE proveedor_id=? AND precio_compra IS NOT NULL');
            $st->execute([$provId]); $d['precio_stats'] = $st->fetch(PDO::FETCH_ASSOC);

            $st = $pdo->prepare('SELECT pp.*, p.nombre AS prod_nombre FROM prov_proveedor_producto pp JOIN prov_productos p ON p.id=pp.producto_id WHERE pp.proveedor_id=? ORDER BY pp.created_at DESC LIMIT 5');
            $st->execute([$provId]); $d['productos_recientes'] = $st->fetchAll(PDO::FETCH_ASSOC);

            // Evaluaciones e incidencias
            $st = $pdo->prepare('SELECT AVG(calificacion) avgcal, COUNT(*) cnt FROM prov_evaluaciones WHERE proveedor_id=?');
            $st->execute([$provId]); $d['eval_summary'] = $st->fetch(PDO::FETCH_ASSOC);

            $st = $pdo->prepare("SELECT COUNT(*) FROM prov_incidencias WHERE proveedor_id=? AND estado NOT IN ('resuelta','cerrada')");
            $st->execute([$provId]); $d['num_incidencias_abiertas'] = (int)$st->fetchColumn();

            $st = $pdo->prepare('SELECT * FROM prov_incidencias WHERE proveedor_id=? ORDER BY fecha_apertura DESC LIMIT 1');
            $st->execute([$provId]); $d['incidencia_reciente'] = $st->fetch(PDO::FETCH_ASSOC);

            // Pedidos mensuales (últimos 12 meses) para las gráficas (portable MySQL/SQLite)
            $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $__mesExpr = $__drv === 'sqlite' ? "strftime('%Y-%m', fecha_pedido)" : "DATE_FORMAT(fecha_pedido,'%Y-%m')";
            $st = $pdo->prepare("SELECT {$__mesExpr} AS mes, COUNT(*) AS n, SUM(total) AS total FROM prov_pedidos WHERE proveedor_id=? AND estado NOT IN ('cancelado','borrador') GROUP BY mes ORDER BY mes DESC LIMIT 12");
            $st->execute([$provId]); $d['pedidos_mensuales'] = array_reverse($st->fetchAll(PDO::FETCH_ASSOC));

            // Pedidos por estado (para el donut)
            $st = $pdo->prepare('SELECT estado, COUNT(*) AS n FROM prov_pedidos WHERE proveedor_id=? GROUP BY estado');
            $st->execute([$provId]); $d['pedidos_estados'] = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $d = ['num_contactos'=>0,'contactos_sample'=>[],'num_notas'=>0,'nota_reciente'=>null,'precio_stats'=>['cnt'=>0,'minp'=>null,'maxp'=>null,'avgp'=>null],'productos_recientes'=>[],'eval_summary'=>['avgcal'=>null,'cnt'=>0],'num_incidencias_abiertas'=>0,'incidencia_reciente'=>null,'pedidos_mensuales'=>[],'pedidos_estados'=>[]];
        }
        break;
    case 'contactos':
        try { $st = $pdo->prepare('SELECT * FROM prov_contactos WHERE proveedor_id=? ORDER BY nombre'); $st->execute([$provId]); $d['contactos'] = $st->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { $d['contactos'] = []; }
        $d['contacto_cfvals'] = [];
        if (!empty($d['contactos'])) {
            try {
                $__cids = implode(',', array_map('intval', array_column($d['contactos'], 'id')));
                $__st2 = $pdo->query("SELECT entity_id, cf_id, valor FROM prov_scf_item_vals WHERE seccion='contactos' AND entity_id IN ({$__cids})");
                foreach ($__st2->fetchAll(PDO::FETCH_ASSOC) as $__r) {
                    $d['contacto_cfvals'][(int)$__r['entity_id']][(int)$__r['cf_id']] = $__r['valor'];
                }
            } catch (Throwable $e) {}
        }
        break;
    case 'productos':
        try {
            $st = $pdo->prepare('SELECT pp.*, p.codigo, p.nombre AS prod_nombre, p.categoria FROM prov_proveedor_producto pp JOIN prov_productos p ON p.id=pp.producto_id WHERE pp.proveedor_id=? ORDER BY p.nombre');
            $st->execute([$provId]); $d['productos'] = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { $d['productos'] = []; }
        // Cargar fechas de precios (última actualización)
        $d['fechas_precios'] = [];
        if (!empty($d['productos'])) {
            try {
                $__ppIds = array_column($d['productos'], 'id');
                $__in    = implode(',', array_fill(0, count($__ppIds), '?'));
                $__st    = $pdo->prepare("SELECT proveedor_producto_id, MAX(fecha_registro) AS fecha FROM prov_historial_precios WHERE proveedor_producto_id IN ({$__in}) GROUP BY proveedor_producto_id");
                $__st->execute($__ppIds);
                foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__h) {
                    $__pid = (int)$__h['proveedor_producto_id'];
                    $__ts = strtotime($__h['fecha']);
                    $d['fechas_precios'][$__pid] = $__ts ? date('d/m/Y', $__ts) : $__h['fecha'];
                }
            } catch (Throwable $e) {}
        }
        $d['prod_cfvals'] = [];
        if (!empty($d['productos'])) {
            try {
                $__ppids2 = implode(',', array_map('intval', array_column($d['productos'], 'id')));
                $__stcf2  = $pdo->query("SELECT entity_id, cf_id, valor FROM prov_scf_item_vals WHERE seccion='productos' AND entity_id IN ({$__ppids2})");
                foreach ($__stcf2->fetchAll(PDO::FETCH_ASSOC) as $__r) {
                    $d['prod_cfvals'][(int)$__r['entity_id']][(int)$__r['cf_id']] = $__r['valor'];
                }
            } catch (Throwable $e) {}
        }
        break;
    case 'pedidos':
        try { $st = $pdo->prepare('SELECT * FROM prov_pedidos WHERE proveedor_id=? ORDER BY fecha_pedido DESC LIMIT 10'); $st->execute([$provId]); $d['pedidos'] = $st->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { $d['pedidos'] = []; }
        break;
    case 'documentos':
        try { $st = $pdo->prepare('SELECT * FROM prov_documentos WHERE proveedor_id=? ORDER BY fecha_subida DESC'); $st->execute([$provId]); $d['docs'] = $st->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { $d['docs'] = []; }
        break;
    case 'evaluacion':
        try {
            $st = $pdo->prepare('SELECT * FROM prov_evaluaciones WHERE proveedor_id=? ORDER BY created_at DESC'); $st->execute([$provId]); $d['evals'] = $st->fetchAll(PDO::FETCH_ASSOC);
            $st = $pdo->prepare('SELECT * FROM prov_incidencias WHERE proveedor_id=? ORDER BY fecha_apertura DESC'); $st->execute([$provId]); $d['incidencias'] = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { $d['evals'] = []; $d['incidencias'] = []; }
        break;
    case 'notas':
        try { $st = $pdo->prepare('SELECT * FROM prov_notas WHERE proveedor_id=? ORDER BY created_at DESC'); $st->execute([$provId]); $d['notas'] = $st->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { $d['notas'] = []; }
        break;
}

function prov_inp(string $name, string $label, string $val, string $type='text', bool $req=false, string $extra=''): string {
    $r = $req ? 'required' : ''; $v = htmlspecialchars($val,ENT_QUOTES,'UTF-8'); $l = htmlspecialchars($label,ENT_QUOTES,'UTF-8');
    $labelClasses = htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES, 'UTF-8');
    $fieldClasses = htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES, 'UTF-8');
    return '<label class="'.$labelClasses.'">'.$l.($req?' *':'').'<input type="'.$type.'" name="'.$name.'" value="'.$v.'" '.$r.' '.$extra.' class="'.$fieldClasses.'"></label>';
}
function prov_sel(string $name, string $label, string $val, array $opts, bool $req=false): string {
    $l = htmlspecialchars($label,ENT_QUOTES,'UTF-8');
    $labelClasses = htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES, 'UTF-8');
    $fieldClasses = htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES, 'UTF-8');
    $h = '<label class="'.$labelClasses.'">'.$l.'<select data-core-select name="'.$name.'" '.($req?'required':'').' class="'.$fieldClasses.'">';
    foreach ($opts as $v => $lv) { $s = $val===(string)$v?'selected':''; $h .= '<option value="'.htmlspecialchars($v,ENT_QUOTES).'" '.$s.'>'.htmlspecialchars($lv,ENT_QUOTES).'</option>'; }
    return $h.'</select></label>';
}
function prov_ta(string $name, string $label, string $val, int $rows=3): string {
    $v = htmlspecialchars($val,ENT_QUOTES,'UTF-8'); $l = htmlspecialchars($label,ENT_QUOTES,'UTF-8');
    $labelClasses = htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES, 'UTF-8');
    $fieldClasses = htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES, 'UTF-8');
    return '<label class="md:col-span-2 '.$labelClasses.'">'.$l.'<textarea name="'.$name.'" rows="'.$rows.'" class="'.$fieldClasses.'">'.$v.'</textarea></label>';
}
function prov_fv(array $s, string $c, bool $def = true): bool {
    return isset($s[$c]) ? (bool)$s[$c]['visible'] : $def;
}
function prov_fr(array $s, string $c, bool $def = false): bool {
    return isset($s[$c]) ? (bool)$s[$c]['requerido'] : $def;
}
function prov_fmt_cfval(array $cf, string $val): string {
    if ($val === '') return '—';
    switch ($cf['campo_tipo']) {
        case 'number':   return is_numeric($val) ? number_format((float)$val, 2, ',', '.') : htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
        case 'date':     return htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
        case 'checkbox': return $val === '1' ? '<i data-lucide="check" class="w-3.5 h-3.5 inline-block"></i>' : '<i data-lucide="x" class="w-3.5 h-3.5 inline-block"></i>';
        default:         return htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    }
}
function prov_scf_input(array $cf, string $val = ''): string {
    $id  = (int)$cf['id'];
    $key = 'scfv_' . $id;
    $l   = htmlspecialchars($cf['campo_label'], ENT_QUOTES, 'UTF-8');
    $v   = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    $req = $cf['requerido'] ? 'required' : '';
    $star = $cf['requerido'] ? ' *' : '';
    $labelClasses = htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES, 'UTF-8');
    $fieldClasses = static fn(string $variant, string $family = 'body'): string => htmlspecialchars(ui_field_classes($variant, 'md', 'block', $family), ENT_QUOTES, 'UTF-8');
    $sep  = strpos($cf['opciones'] ?? '', '||') !== false ? '||' : ',';
    switch ($cf['campo_tipo']) {
        case 'textarea':
            return "<label class=\"md:col-span-2 {$labelClasses}\">{$l}{$star}<textarea name=\"{$key}\" rows=\"2\" {$req} class=\"{$fieldClasses('textarea')}\">{$v}</textarea></label>";
        case 'checkbox':
            $chk = $val === '1' ? 'checked' : '';
            $choiceClasses = $fieldClasses('choice');
            return "<label class=\"inline-flex items-center gap-2 pt-5 text-secondary\"><input type=\"checkbox\" name=\"{$key}\" {$chk} class=\"{$choiceClasses}\">{$l}</label>";
        case 'dropdown':
            $opts = array_filter(array_map('trim', explode($sep, $cf['opciones'] ?? '')));
            $h = "<label class=\"{$labelClasses}\">{$l}{$star}<select data-core-select name=\"{$key}\" {$req} class=\"{$fieldClasses('select')}\"><option value=\"\">— Seleccionar —</option>";
            foreach ($opts as $o) { $oe = htmlspecialchars($o, ENT_QUOTES); $h .= "<option value=\"{$oe}\"" . ($val === $o ? ' selected' : '') . ">{$oe}</option>"; }
            return $h . '</select></label>';
        default:
            $t = in_array($cf['campo_tipo'], ['number','date','email','url']) ? $cf['campo_tipo'] : 'text';
            if ($cf['campo_tipo'] === 'phone') $t = 'tel';
            return "<label class=\"{$labelClasses}\">{$l}{$star}<input type=\"{$t}\" name=\"{$key}\" value=\"{$v}\" {$req} class=\"{$fieldClasses('text')}\"></label>";
    }
}
function prov_settings_gear(string $seccion, int $provId, bool $isAdmin): string {
    if (!$isAdmin) return '';
    $url = htmlspecialchars('router.php?view=prov_section_settings&seccion=' . urlencode($seccion) . '&provId=' . $provId, ENT_QUOTES);
    return '<a hx-get="' . $url . '" hx-target="#main-content"
               class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES, 'UTF-8') . ' inline-flex cursor-pointer" title="Configurar sección">
               ⚙ Configurar sección
            </a>';
}

function prov_cf_input(array $cf, string $val): string {
    $key = 'cfv_'.$cf['id']; $l = htmlspecialchars($cf['label'],ENT_QUOTES,'UTF-8'); $v = htmlspecialchars($val,ENT_QUOTES,'UTF-8'); $req = $cf['obligatorio']?'required':''; $star=$cf['obligatorio']?' *':'';
    $labelClasses = htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES, 'UTF-8');
    $textClasses = htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES, 'UTF-8');
    switch ($cf['tipo']) {
        case 'textarea': return '<label class="md:col-span-2 '.$labelClasses.'">'.$l.$star.'<textarea name="'.$key.'" rows="3" '.$req.' class="'.htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES, 'UTF-8').'">'.$v.'</textarea></label>';
        case 'checkbox': $c=$val==='1'?'checked':''; return '<label class="inline-flex items-center gap-2 pt-5 text-secondary"><input type="checkbox" name="'.$key.'" '.$c.' class="'.htmlspecialchars(ui_field_classes('choice', 'md', 'block', 'body'), ENT_QUOTES, 'UTF-8').'">'.$l.'</label>';
        case 'select': $opts=json_decode($cf['opciones_json']??'[]',true)?:[];$h='<label class="'.$labelClasses.'">'.$l.$star.'<select data-core-select name="'.$key.'" '.$req.' class="'.htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES, 'UTF-8').'"><option value="">— Seleccionar —</option>';foreach($opts as $o){$oE=htmlspecialchars($o,ENT_QUOTES,'UTF-8');$h.='<option value="'.$oE.'" '.($val===$o?'selected':'').'>'.$oE.'</option>';}return $h.'</select></label>';
        default: $t=in_array($cf['tipo'],['number','date','email','url','phone'])?$cf['tipo']:'text'; if($t==='phone')$t='tel'; return '<label class="'.$labelClasses.'">'.$l.$star.'<input type="'.$t.'" name="'.$key.'" value="'.$v.'" '.$req.' class="'.$textClasses.'"></label>';
    }
}
?>
<div data-module-root="proveedores" class="space-y-4">

    <!-- Cabecera -->
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex items-center gap-3 flex-wrap">
            <a hx-get="router.php?view=proveedores_panel" hx-target="#main-content"
               class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex gap-1" hx-push-url="true">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Proveedores
            </a>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-xl font-display font-bold text-primary"><?php echo s((string)$prov['nombre']); ?></h2>
                    <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[10px] <?php echo $estadoColors[$prov['estado']] ?? 'text-secondary bg-neutral'; ?>">
                        <?php echo $estadoLabels[$prov['estado']] ?? s($prov['estado']); ?>
                    </span>
                    <?php if ($showCalificacion): ?>
                    <span class="text-amber-400 text-sm inline-flex items-center gap-0.5"><?php for ($__i=0;$__i<5;$__i++): ?><i data-lucide="star" class="w-3 h-3<?php echo $__i < (int)$prov['calificacion'] ? ' fill-current' : ' opacity-30'; ?>"></i><?php endfor; ?></span>
                    <?php endif; ?>
                </div>
                <p class="label-mono text-[10px] text-secondary mt-0.5">
                    <?php echo s((string)($prov['email'] ?? '')); ?>
                    <?php if ($prov['telefono'] ?? ''): ?> · <?php echo s((string)$prov['telefono']); ?><?php endif; ?>
                    <?php if ($prov['provincia'] ?? ''): ?> · <?php echo s((string)$prov['provincia']); ?><?php endif; ?>
                    <?php if ($prov['nif_cif'] ?? ''): ?> · <?php echo s((string)$prov['nif_cif']); ?><?php endif; ?>
                </p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a hx-get="router.php?view=proveedores_pedidos&proveedor_id=<?php echo $provId; ?>" hx-target="#main-content"
               class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>" hx-push-url="true">
                🛒 Pedido
            </a>
            <?php if (!empty($prov['email'])): ?>
            <button type="button" data-prov-open-email aria-haspopup="dialog" onclick="window.CorePines.openModal('prov-email-modal', { initialFocus: '#prov-email-asunto' })"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">✉ Email</button>
            <?php endif; ?>
            <form hx-post="router.php?view=proveedores_panel&action=clone" hx-target="#main-content" class="inline">
                <input type="hidden" name="id" value="<?php echo $provId; ?>">
                <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">⧉ Clonar</button>
            </form>
        </div>
    </div>

    <?php if (!empty($prov['email'])): ?>
    <!-- Modal enviar email -->
    <div id="prov-email-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"
         hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="prov-email-modal-title" tabindex="-1"
                 data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <h3 id="prov-email-modal-title" class="core-pines-modal__title">Enviar email</h3>
                    <p class="core-pines-modal__description">Para: <?php echo s((string)$prov['email']); ?></p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar envío de email"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
            </header>
            <form hx-post="<?php echo $perfilBase . '&action=send_email&tab=' . htmlspecialchars($tab, ENT_QUOTES); ?>" hx-target="#main-content"
                  hx-disabled-elt="find button[type='submit']" class="core-pines-modal__form">
                <input type="hidden" name="id" value="<?php echo $provId; ?>">
                <div class="core-pines-modal__body space-y-3">
                    <div>
                        <label for="prov-email-asunto" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Asunto *</label>
                        <input id="prov-email-asunto" type="text" name="asunto" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label for="prov-email-cuerpo" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Mensaje *</label>
                        <textarea id="prov-email-cuerpo" name="cuerpo" rows="6" required class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"></textarea>
                    </div>
                </div>
                <footer class="core-pines-modal__footer">
                    <button type="button" data-core-pines-modal-close="1"
                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> core-pines-modal__secondary-action">Cancelar</button>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> core-pines-modal__primary-action">Enviar</button>
                </footer>
            </form>
        </section>
        </div>
    </div>
    <?php endif; ?>

    <!-- Flash -->
    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <!-- Resumen de actividad -->
    <?php
    $__pedEstadoLbls = ['borrador'=>'Borrador','enviado'=>'Enviado','confirmado'=>'Confirmado','recibido'=>'Recibido','parcial'=>'Parcial','cancelado'=>'Cancelado'];
    ?>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary">Pedidos realizados</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $provStats['total_pedidos']; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary">Gasto acumulado</p>
            <p class="text-lg font-display font-bold text-primary"><?php echo number_format($provStats['total_gasto'], 0, ',', '.'); ?> €</p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary">Último pedido</p>
            <?php if ($provStats['ult_pedido_fecha']): ?>
                <p class="text-sm font-semibold text-primary"><?php echo s((string)$provStats['ult_pedido_fecha']); ?></p>
                <p class="label-mono text-[9px] text-secondary"><?php echo $__pedEstadoLbls[$provStats['ult_pedido_estado']] ?? s((string)$provStats['ult_pedido_estado']); ?></p>
            <?php else: ?>
                <p class="label-mono text-[10px] text-secondary/60">Sin pedidos</p>
            <?php endif; ?>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary">Productos suministrados</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $provStats['num_productos']; ?></p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex overflow-x-auto gap-0 border-b border-secondary/10">
        <?php foreach ($tabsNav as $tKey => $tLabel): $isActive = $tab === $tKey; ?>
            <a hx-get="<?php echo $perfilBase . '&tab=' . $tKey; ?>" hx-target="#main-content" hx-push-url="true" data-prov-tab="<?php echo $tKey; ?>"
               class="whitespace-nowrap px-4 py-2.5 label-mono text-[10px] cursor-pointer border-b-2 transition-colors <?php echo $isActive ? 'border-tertiary text-primary font-bold' : 'border-transparent text-secondary hover:text-primary'; ?>">
                <?php echo $tLabel; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <script data-fragment-script="proveedores-perfil-1">
    (function() {
        var provId = <?php echo $provId; ?>;
        var curTab = '<?php echo $tab; ?>';
        var key = 'prov_tab_' + provId;

        // Save tab on every click
        document.querySelectorAll('[data-prov-tab]').forEach(function(el) {
            el.addEventListener('click', function() {
                sessionStorage.setItem(key, el.getAttribute('data-prov-tab'));
            });
        });

        // Restore on load (only when on default 'resumen' and not already restoring)
        if (curTab === 'resumen' && !sessionStorage.getItem('prov_restoring_' + provId)) {
            var saved = sessionStorage.getItem(key);
            if (saved && saved !== 'resumen') {
                sessionStorage.setItem('prov_restoring_' + provId, '1');
                htmx.ajax('GET', 'router.php?view=proveedores_perfil&id=' + provId + '&tab=' + saved, {target: '#main-content', swap: 'innerHTML'});
                return;
            }
        }
        sessionStorage.removeItem('prov_restoring_' + provId);
    })();
    </script>

    <!-- ─── TAB: RESUMEN ───────────────────────────────────────────────────────── -->
    <?php if ($tab === 'resumen'): ?>
    <div class="space-y-4">
        <!-- Bloque 1: Datos clave -->
        <section class="bg-surface rounded-lg border border-secondary/10 p-5">
            <h3 class="font-display font-bold text-primary uppercase mb-4">Datos clave</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php
                $__datosClave = [
                    ['Nombre',        (string)$prov['nombre'],                 'clipboard-list', 'bg-tertiary/10 text-tertiary'],
                    ['Ciudad',        (string)($prov['ciudad'] ?? '—'),        'map-pin',        'bg-emerald-500/10 text-emerald-700'],
                    ['Teléfono',      (string)($prov['telefono'] ?? '—'),      'phone',          'bg-blue-500/10 text-blue-700'],
                    ['Email',         (string)($prov['email'] ?? '—'),         'mail',           'bg-violet-500/10 text-violet-700'],
                    ['Forma de pago', (string)($prov['forma_pago'] ?? '—'),    'credit-card',    'bg-amber-500/10 text-amber-700'],
                    ['Sector',        (string)($prov['sector'] ?? '—'),        'building-2',     'bg-orange-500/10 text-orange-700'],
                ];
                foreach ($__datosClave as [$__dcL, $__dcV, $__dcI, $__dcC]):
                ?>
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 rounded-md <?php echo $__dcC; ?> flex items-center justify-center"><i data-lucide="<?php echo $__dcI; ?>" class="w-5 h-5"></i></div>
                    <div>
                        <p class="label-mono text-[10px] text-secondary"><?php echo $__dcL; ?></p>
                        <p class="font-semibold text-primary"><?php echo s($__dcV !== '' ? $__dcV : '—'); ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Bloque 2: KPIs -->
        <section class="bg-surface rounded-lg border border-secondary/10 p-5">
            <h3 class="font-display font-bold text-primary uppercase mb-4">KPIs</h3>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <a hx-get="<?php echo $perfilBase . '&tab=pedidos'; ?>" hx-push-url="true" hx-target="#main-content"
                   class="bg-neutral/20 rounded-md p-3 border border-secondary/10 cursor-pointer hover:border-indigo-300 transition-colors group">
                    <div class="flex items-center justify-between mb-1">
                        <p class="label-mono text-[10px] text-secondary">Pedidos</p>
                        <i data-lucide="shopping-cart" class="w-4 h-4 text-indigo-500"></i>
                    </div>
                    <p class="text-2xl font-display font-bold text-primary group-hover:text-indigo-600"><?php echo $provStats['total_pedidos']; ?></p>
                </a>
                <a hx-get="<?php echo $perfilBase . '&tab=pedidos'; ?>" hx-push-url="true" hx-target="#main-content"
                   class="bg-neutral/20 rounded-md p-3 border border-secondary/10 cursor-pointer hover:border-emerald-300 transition-colors group">
                    <div class="flex items-center justify-between mb-1">
                        <p class="label-mono text-[10px] text-secondary">Gasto total</p>
                        <i data-lucide="euro" class="w-4 h-4 text-emerald-500"></i>
                    </div>
                    <p class="text-xl font-display font-bold text-primary group-hover:text-emerald-600"><?php echo number_format($provStats['total_gasto'], 0, ',', '.'); ?> €</p>
                </a>
                <a hx-get="<?php echo $perfilBase . '&tab=productos'; ?>" hx-push-url="true" hx-target="#main-content"
                   class="bg-neutral/20 rounded-md p-3 border border-secondary/10 cursor-pointer hover:border-sky-300 transition-colors group">
                    <div class="flex items-center justify-between mb-1">
                        <p class="label-mono text-[10px] text-secondary">Productos</p>
                        <i data-lucide="package" class="w-4 h-4 text-sky-500"></i>
                    </div>
                    <p class="text-2xl font-display font-bold text-primary group-hover:text-sky-600"><?php echo $provStats['num_productos']; ?></p>
                </a>
                <a hx-get="<?php echo $perfilBase . '&tab=evaluacion'; ?>" hx-push-url="true" hx-target="#main-content"
                   class="bg-neutral/20 rounded-md p-3 border border-secondary/10 cursor-pointer hover:border-amber-300 transition-colors">
                    <div class="flex items-center justify-between mb-1">
                        <p class="label-mono text-[10px] text-secondary">Calificación</p>
                        <i data-lucide="star" class="w-4 h-4 text-amber-500"></i>
                    </div>
                    <p class="text-lg text-amber-400 inline-flex items-center gap-0.5"><?php for ($__i=0;$__i<5;$__i++): ?><i data-lucide="star" class="w-4 h-4<?php echo $__i < (int)$prov['calificacion'] ? ' fill-current' : ' opacity-30'; ?>"></i><?php endfor; ?></p>
                </a>
            </div>
        </section>

        <!-- Bloque 3: Productos -->
        <section class="bg-surface rounded-lg border border-secondary/10 p-5">
            <h3 class="font-display font-bold text-primary uppercase mb-4">Productos suministrados</h3>
            <?php if (!empty($d['productos_recientes'])): ?>
                <div class="space-y-2">
                    <?php foreach ($d['productos_recientes'] as $pp): ?>
                    <div class="flex items-center justify-between px-3 py-2 rounded-md bg-neutral/20 border border-secondary/10">
                        <span class="text-sm text-primary"><?php echo s((string)($pp['prod_nombre'] ?? '')); ?></span>
                        <span class="label-mono text-[10px] text-secondary"><?php echo number_format((float)($pp['precio_compra'] ?? 0), 2, ',', '.'); ?> €</span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php if ((int)($d['precio_stats']['cnt'] ?? 0) > 0): ?>
                <div class="mt-3 pt-3 border-t border-secondary/10 grid grid-cols-3 gap-2 text-center">
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Mín</p>
                        <p class="font-semibold text-primary"><?php echo number_format((float)($d['precio_stats']['minp'] ?? 0), 2, ',', '.'); ?> €</p>
                    </div>
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Promedio</p>
                        <p class="font-semibold text-primary"><?php echo number_format((float)($d['precio_stats']['avgp'] ?? 0), 2, ',', '.'); ?> €</p>
                    </div>
                    <div>
                        <p class="label-mono text-[9px] text-secondary">Máx</p>
                        <p class="font-semibold text-primary"><?php echo number_format((float)($d['precio_stats']['maxp'] ?? 0), 2, ',', '.'); ?> €</p>
                    </div>
                </div>
                <?php endif; ?>
            <?php else: ?>
                <p class="label-mono text-[10px] text-secondary/60">Sin productos registrados.</p>
            <?php endif; ?>
        </section>

        <!-- Bloque 4: Actividad de pedidos (gráficas ECharts, patrón del dashboard del core) -->
        <?php
        // Configs ECharts (declarativo vía data-crm-chart; el core las monta con CRMECharts)
        $chartGasto = null; $chartPedidosMes = null; $chartEstadosPie = null;
        if (!empty($d['pedidos_mensuales'])) {
            $chartGasto = [
                'grid'    => ['left' => 8, 'right' => 16, 'top' => 30, 'bottom' => 8, 'containLabel' => true],
                'tooltip' => ['trigger' => 'axis'],
                'xAxis'   => ['type' => 'category', 'data' => array_map(static fn($r) => $r['mes'], $d['pedidos_mensuales']), 'axisLabel' => ['fontSize' => 10]],
                'yAxis'   => ['type' => 'value', 'name' => '€', 'nameTextStyle' => ['fontSize' => 10]],
                'series'  => [[
                    'name' => 'Gasto', 'type' => 'line', 'smooth' => true,
                    'data' => array_map(static fn($r) => round((float)$r['total'], 2), $d['pedidos_mensuales']),
                    'itemStyle' => ['color' => '#2a78d6'], 'areaStyle' => ['opacity' => 0.08],
                ]],
            ];
            $chartPedidosMes = [
                'grid'    => ['left' => 8, 'right' => 16, 'top' => 20, 'bottom' => 8, 'containLabel' => true],
                'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
                'xAxis'   => ['type' => 'category', 'data' => array_map(static fn($r) => $r['mes'], $d['pedidos_mensuales']), 'axisLabel' => ['fontSize' => 10]],
                'yAxis'   => ['type' => 'value', 'minInterval' => 1],
                'series'  => [[
                    'name' => 'Pedidos', 'type' => 'bar', 'barMaxWidth' => 32,
                    'data' => array_map(static fn($r) => (int)$r['n'], $d['pedidos_mensuales']),
                    'itemStyle' => ['color' => '#1baf7a', 'borderRadius' => [4, 4, 0, 0]],
                    'label' => ['show' => true, 'position' => 'top', 'fontSize' => 11],
                ]],
            ];
        }
        if (!empty($d['pedidos_estados'])) {
            // Colores de estado (semánticos): etiqueta + hueco blanco entre porciones
            // refuerzan la identidad, el color nunca va solo.
            $__pedEstLbl = ['borrador' => 'Borrador', 'enviado' => 'Enviado', 'confirmado' => 'Confirmado', 'parcial' => 'Parcial', 'recibido' => 'Recibido', 'cancelado' => 'Cancelado'];
            $__pedEstCol = ['borrador' => '#8a8985', 'enviado' => '#2a78d6', 'confirmado' => '#4a3aa7', 'parcial' => '#fab219', 'recibido' => '#0ca30c', 'cancelado' => '#d03b3b'];
            $chartEstadosPie = [
                'tooltip' => ['trigger' => 'item'],
                'legend'  => ['bottom' => 0, 'left' => 'center', 'textStyle' => ['fontSize' => 11]],
                'series'  => [[
                    'type' => 'pie', 'radius' => ['42%', '68%'], 'center' => ['50%', '44%'], 'avoidLabelOverlap' => true,
                    'itemStyle' => ['borderColor' => '#fff', 'borderWidth' => 2],
                    'label' => ['show' => true, 'formatter' => '{b}: {c}', 'fontSize' => 11],
                    'data' => array_map(static fn($r) => [
                        'value' => (int)$r['n'],
                        'name'  => $__pedEstLbl[$r['estado']] ?? $r['estado'],
                        'itemStyle' => ['color' => $__pedEstCol[$r['estado']] ?? '#8a8985'],
                    ], $d['pedidos_estados']),
                ]],
            ];
        }
        ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5">
            <h3 class="font-display font-bold text-primary uppercase mb-4">Actividad de pedidos</h3>
            <?php if ($chartGasto || $chartEstadosPie): ?>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <?php if ($chartGasto): ?>
                    <div class="bg-neutral/10 rounded-lg border border-secondary/10 p-4 lg:col-span-2">
                        <h4 class="label-mono text-[10px] font-bold text-primary mb-2 inline-flex items-center gap-1.5"><i data-lucide="trending-up" class="w-3.5 h-3.5 text-blue-600"></i> Evolución de gasto · últimos 12 meses</h4>
                        <div data-crm-chart="echarts" data-chart-config='<?php echo s(json_encode($chartGasto, JSON_UNESCAPED_UNICODE)); ?>' style="min-height:240px"></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($chartEstadosPie): ?>
                    <div class="bg-neutral/10 rounded-lg border border-secondary/10 p-4">
                        <h4 class="label-mono text-[10px] font-bold text-primary mb-2 inline-flex items-center gap-1.5"><i data-lucide="chart-pie" class="w-3.5 h-3.5 text-violet-600"></i> Pedidos por estado</h4>
                        <div data-crm-chart="echarts" data-chart-config='<?php echo s(json_encode($chartEstadosPie, JSON_UNESCAPED_UNICODE)); ?>' style="min-height:240px"></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($chartPedidosMes): ?>
                    <div class="bg-neutral/10 rounded-lg border border-secondary/10 p-4 lg:col-span-3">
                        <h4 class="label-mono text-[10px] font-bold text-primary mb-2 inline-flex items-center gap-1.5"><i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-emerald-600"></i> Pedidos por mes</h4>
                        <div data-crm-chart="echarts" data-chart-config='<?php echo s(json_encode($chartPedidosMes, JSON_UNESCAPED_UNICODE)); ?>' style="min-height:200px"></div>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="grid grid-cols-2 gap-3 text-center mt-4">
                    <div class="bg-neutral/20 rounded-md p-3 border border-secondary/10">
                        <p class="label-mono text-[10px] text-secondary">Total acumulado</p>
                        <p class="text-xl font-display font-bold text-primary"><?php echo number_format($provStats['total_gasto'], 0, ',', '.'); ?> €</p>
                    </div>
                    <div class="bg-neutral/20 rounded-md p-3 border border-secondary/10">
                        <p class="label-mono text-[10px] text-secondary">Pedidos totales</p>
                        <p class="text-xl font-display font-bold text-primary"><?php echo $provStats['total_pedidos']; ?></p>
                    </div>
                </div>
            <?php else: ?>
                <div class="flex flex-col items-center gap-2 py-8 text-center">
                    <i data-lucide="chart-line" class="w-8 h-8 text-secondary/30"></i>
                    <p class="label-mono text-[10px] text-secondary/60">Sin pedidos registrados todavía — las gráficas aparecerán con el primer pedido.</p>
                </div>
            <?php endif; ?>
        </section>

        <!-- Bloque 5: Evaluación -->
        <section class="bg-surface rounded-lg border border-secondary/10 p-5">
            <h3 class="font-display font-bold text-primary uppercase mb-4">Evaluación</h3>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">Calificación promedio</p>
                    <?php if ($d['eval_summary']['avgcal'] !== null): ?>
                        <p class="text-3xl text-amber-400 mb-1"><?php echo number_format((float)$d['eval_summary']['avgcal'], 1, '.', ''); ?> / 5</p>
                        <p class="text-sm text-amber-400 inline-flex items-center gap-0.5"><?php for ($__i=0;$__i<5;$__i++): ?><i data-lucide="star" class="w-3.5 h-3.5<?php echo $__i < round((float)$d['eval_summary']['avgcal']) ? ' fill-current' : ' opacity-30'; ?>"></i><?php endfor; ?></p>
                    <?php else: ?>
                        <p class="label-mono text-[10px] text-secondary/60">Sin evaluaciones</p>
                    <?php endif; ?>
                </div>
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">Datos</p>
                    <p class="text-lg font-semibold text-primary mb-2"><?php echo (int)($d['eval_summary']['cnt'] ?? 0); ?> evaluaciones</p>
                    <p class="text-lg font-semibold <?php echo $d['num_incidencias_abiertas'] > 0 ? 'text-red-700' : 'text-emerald-700'; ?>"><?php echo $d['num_incidencias_abiertas']; ?> incidencias abiertas</p>
                </div>
            </div>
        </section>

        <!-- Bloque 6: Contactos -->
        <section class="bg-surface rounded-lg border border-secondary/10 p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-primary uppercase">Contactos</h3>
                <span class="label-mono text-[10px] bg-neutral/20 px-2 py-1 rounded"><?php echo $d['num_contactos']; ?> total</span>
            </div>
            <?php if (!empty($d['contactos_sample'])): ?>
                <div class="space-y-2 mb-3">
                    <?php foreach ($d['contactos_sample'] as $c): ?>
                    <div class="px-3 py-2 rounded-md bg-neutral/20 border border-secondary/10">
                        <p class="font-semibold text-primary"><?php echo s((string)$c['nombre']); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo s((string)($c['cargo'] ?? '—')); ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($d['num_contactos'] > 3): ?>
                    <a hx-get="<?php echo $perfilBase . '&tab=contactos'; ?>" hx-push-url="true" hx-target="#main-content"
                       class="text-tertiary label-mono text-[10px] underline cursor-pointer inline-flex items-center gap-0.5">Ver todos <i data-lucide="chevron-right" class="w-3 h-3"></i></a>
                <?php endif; ?>
            <?php else: ?>
                <p class="label-mono text-[10px] text-secondary/60">Sin contactos registrados.</p>
            <?php endif; ?>
        </section>

        <!-- Bloque 7: Notas -->
        <section class="bg-surface rounded-lg border border-secondary/10 p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-display font-bold text-primary uppercase">Notas</h3>
                <span class="label-mono text-[10px] bg-neutral/20 px-2 py-1 rounded"><?php echo $d['num_notas']; ?> total</span>
            </div>
            <?php if ($d['nota_reciente']): ?>
                <div class="bg-neutral/20 rounded-md p-3 border border-secondary/10 mb-3">
                    <p class="text-sm text-primary mb-2 line-clamp-2"><?php echo s((string)($d['nota_reciente']['nota'] ?? '')); ?></p>
                    <p class="label-mono text-[9px] text-secondary"><?php echo date('d/m/Y H:i', strtotime($d['nota_reciente']['created_at'])); ?></p>
                </div>
                <a hx-get="<?php echo $perfilBase . '&tab=notas'; ?>" hx-push-url="true" hx-target="#main-content"
                   class="text-tertiary label-mono text-[10px] underline cursor-pointer inline-flex items-center gap-0.5">Ver todas <i data-lucide="chevron-right" class="w-3 h-3"></i></a>
            <?php else: ?>
                <p class="label-mono text-[10px] text-secondary/60">Sin notas registradas.</p>
            <?php endif; ?>
        </section>
    </div>

    <!-- ─── TAB: DATOS ─────────────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'datos'): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase">Datos del proveedor</h3>
            <?php echo prov_settings_gear('datos', $provId, $isAdmin); ?>
        </div>
        <form hx-post="<?php echo $perfilBase . '&action=update&tab=datos'; ?>" hx-target="#main-content">
            <input type="hidden" name="id" value="<?php echo $provId; ?>">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php echo prov_inp('nombre','Nombre',(string)$prov['nombre'],'text',true); ?>
                <?php if (prov_fv($seccionSettings,'nif_cif')): echo prov_inp('nif_cif','NIF / CIF',(string)($prov['nif_cif']??''),'text',prov_fr($seccionSettings,'nif_cif')); endif; ?>
                <?php if (prov_fv($seccionSettings,'telefono')): echo prov_inp('telefono','Teléfono',(string)($prov['telefono']??''),'text',prov_fr($seccionSettings,'telefono')); endif; ?>
                <?php if (prov_fv($seccionSettings,'email')): echo prov_inp('email','Email',(string)($prov['email']??''),'email',prov_fr($seccionSettings,'email')); endif; ?>
                <?php if (prov_fv($seccionSettings,'persona_contacto')): echo prov_inp('persona_contacto','Persona de contacto',(string)($prov['persona_contacto']??''),'text',prov_fr($seccionSettings,'persona_contacto')); endif; ?>
                <?php if (prov_fv($seccionSettings,'ciudad',true)): echo prov_inp('ciudad','Ciudad',(string)($prov['ciudad']??''),'text',prov_fr($seccionSettings,'ciudad')); endif; ?>
                <?php if (prov_fv($seccionSettings,'provincia',true)): echo prov_inp('provincia','Provincia',(string)($prov['provincia']??''),'text',prov_fr($seccionSettings,'provincia')); endif; ?>
                <?php if (prov_fv($seccionSettings,'direccion',true)): echo prov_inp('direccion','Dirección',(string)($prov['direccion']??''),'text',prov_fr($seccionSettings,'direccion')); endif; ?>
                <?php if (prov_fv($seccionSettings,'web')): echo prov_inp('web','Web',(string)($prov['web']??''),'url',prov_fr($seccionSettings,'web')); endif; ?>
                <?php if (prov_fv($seccionSettings,'forma_pago')): echo prov_inp('forma_pago','Forma de pago',(string)($prov['forma_pago']??''),'text',prov_fr($seccionSettings,'forma_pago')); endif; ?>
                <?php if (prov_fv($seccionSettings,'plazo_entrega_dias',true)): echo prov_inp('plazo_entrega_dias','Plazo entrega (días)',(string)($prov['plazo_entrega_dias']??''),'number',prov_fr($seccionSettings,'plazo_entrega_dias'),'min="0"'); endif; ?>
                <?php if (prov_fv($seccionSettings,'calificacion')): echo prov_inp('calificacion','Calificación (1-5)',(string)($prov['calificacion']??3),'number',prov_fr($seccionSettings,'calificacion'),'min="1" max="5"'); endif; ?>
                <?php if (prov_fv($seccionSettings,'sector',false)): echo prov_inp('sector','Sector / Actividad',(string)($prov['sector']??''),'text',prov_fr($seccionSettings,'sector')); endif; ?>
                <?php echo prov_inp('fecha_alta','Fecha de alta',(string)($prov['fecha_alta']??date('Y-m-d')),'date',true); ?>
                <?php echo prov_sel('estado','Estado',(string)$prov['estado'],$estadoLabels,true); ?>
                <?php if (prov_fv($seccionSettings,'notas_internas')): echo prov_ta('notas_internas','Notas internas',(string)($prov['notas_internas']??''),3); endif; ?>
                <?php foreach ($seccionCF as $__cf): if (!empty($__cf)) echo prov_scf_input($__cf, (string)($seccionCFVals[(int)$__cf['id']] ?? '')); endforeach; ?>
            </div>
            <div class="flex justify-end mt-4">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar cambios</button>
            </div>
        </form>
    </section>

    <!-- ─── Sección Etiquetas ─────────────────────────────────────────────────── -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Etiquetas</h3>
        <div class="flex flex-wrap gap-2 items-center">
            <?php foreach ($provEtiquetas as $et): ?>
                <div class="flex items-center gap-1 px-2 py-0.5 rounded-full label-mono text-[10px] <?php echo s((string)$et['color_class']); ?>">
                    <?php echo s((string)$et['nombre']); ?>
                    <form hx-post="<?php echo $perfilBase . '&action=etiqueta_remove&tab=datos'; ?>" hx-target="#main-content" class="inline">
                        <input type="hidden" name="proveedor_id" value="<?php echo $provId; ?>">
                        <input type="hidden" name="etiqueta_id" value="<?php echo (int)$et['id']; ?>">
                        <button type="submit" aria-label="Quitar etiqueta" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> ml-1">×</button>
                    </form>
                </div>
            <?php endforeach; ?>
            <!-- Selector para añadir -->
            <?php
            $assignedIds = array_map(fn($e) => (int)$e['id'], $provEtiquetas);
            $unassignedEtiquetas = array_filter($allEtiquetas, fn($e) => !in_array((int)$e['id'], $assignedIds, true));
            ?>
            <?php if (!empty($unassignedEtiquetas)): ?>
            <form hx-post="<?php echo $perfilBase . '&action=etiqueta_assign&tab=datos'; ?>" hx-target="#main-content" class="flex gap-2 items-center">
                <input type="hidden" name="proveedor_id" value="<?php echo $provId; ?>">
                <select data-core-select name="etiqueta_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>" required aria-label="Etiqueta a añadir">
                    <option value="">+ Añadir etiqueta</option>
                    <?php foreach ($unassignedEtiquetas as $et): ?>
                    <option value="<?php echo (int)$et['id']; ?>"><?php echo s((string)$et['nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Añadir</button>
            </form>
            <?php endif; ?>
        </div>
    </section>

    <!-- ─── TAB: CONTACTOS ────────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'contactos'): ?>
    <?php $contactos = $d['contactos'] ?? []; ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase">Contactos</h3>
            <div class="flex items-center gap-2">
                <?php echo prov_settings_gear('contactos', $provId, $isAdmin); ?>
                <button onclick="document.getElementById('prov-add-contacto').classList.toggle('hidden')"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir contacto</button>
            </div>
        </div>
        <div id="prov-add-contacto" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
            <form hx-post="<?php echo $perfilBase . '&action=add_contacto&tab=contactos'; ?>" hx-target="#main-content">
                <input type="hidden" name="proveedor_id" value="<?php echo $provId; ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php echo prov_inp('nombre','Nombre *','','text',true); ?>
                    <?php if (prov_fv($seccionSettings,'cargo')): echo prov_inp('cargo','Cargo','','text',prov_fr($seccionSettings,'cargo')); endif; ?>
                    <?php if (prov_fv($seccionSettings,'telefono')): echo prov_inp('telefono','Teléfono','','text',prov_fr($seccionSettings,'telefono')); endif; ?>
                    <?php if (prov_fv($seccionSettings,'email')): echo prov_inp('email','Email','','email',prov_fr($seccionSettings,'email')); endif; ?>
                    <?php foreach ($seccionCF as $__cf): if (!empty($__cf)) echo prov_scf_input($__cf); endforeach; ?>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="document.getElementById('prov-add-contacto').classList.add('hidden')" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
                </div>
            </form>
        </div>
        <?php if (empty($contactos)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay contactos registrados.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-secondary/10 bg-neutral/30">
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Nombre</th>
                        <?php if (prov_fv($seccionSettings,'cargo')): ?><th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Cargo</th><?php endif; ?>
                        <?php if (prov_fv($seccionSettings,'telefono')): ?><th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Teléfono</th><?php endif; ?>
                        <?php if (prov_fv($seccionSettings,'email')): ?><th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Email</th><?php endif; ?>
                        <?php foreach ($seccionCF as $__cfh): ?><th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal"><?php echo s((string)$__cfh['campo_label']); ?></th><?php endforeach; ?>
                        <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Acc.</th>
                    </tr></thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php foreach ($contactos as $c): ?>
                        <tr>
                            <td class="px-3 py-2 font-medium text-primary"><?php echo s((string)$c['nombre']); ?></td>
                            <?php if (prov_fv($seccionSettings,'cargo')): ?><td class="px-3 py-2 text-secondary"><?php echo s((string)($c['cargo']??'')); ?></td><?php endif; ?>
                            <?php if (prov_fv($seccionSettings,'telefono')): ?><td class="px-3 py-2 text-secondary"><?php echo s((string)($c['telefono']??'')); ?></td><?php endif; ?>
                            <?php if (prov_fv($seccionSettings,'email')): ?><td class="px-3 py-2 text-secondary"><?php echo s((string)($c['email']??'')); ?></td><?php endif; ?>
                            <?php foreach ($seccionCF as $__cfc): ?><td class="px-3 py-2 text-secondary"><?php echo prov_fmt_cfval($__cfc, (string)($d['contacto_cfvals'][(int)$c['id']][(int)$__cfc['id']] ?? '')); ?></td><?php endforeach; ?>
                            <td class="px-3 py-2 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" onclick="provOpenEditContacto(<?php echo (int)$c['id']; ?>)"
                                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Editar</button>
                                    <form hx-post="<?php echo $perfilBase.'&action=delete_contacto&tab=contactos'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar contacto?" class="inline">
                                        <input type="hidden" name="contacto_id" value="<?php echo (int)$c['id']; ?>">
                                        <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- Plantillas inertes de formulario de edición por contacto -->
        <?php foreach ($contactos as $c): ?>
        <template id="prov-edit-c-tpl-<?php echo (int)$c['id']; ?>">
            <form hx-post="<?php echo $perfilBase.'&action=update_contacto&tab=contactos'; ?>" hx-target="#main-content" hx-on::after-request="provCloseEditContacto()" class="core-pines-modal__form">
                <input type="hidden" name="contacto_id" value="<?php echo (int)$c['id']; ?>">
                <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="prov-edit-contacto-<?php echo (int)$c['id']; ?>-nombre" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Nombre *</label>
                        <input id="prov-edit-contacto-<?php echo (int)$c['id']; ?>-nombre" type="text" name="nombre" value="<?php echo s((string)$c['nombre']); ?>" required
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <?php if (prov_fv($seccionSettings,'cargo')): ?>
                    <div>
                        <label for="prov-edit-contacto-<?php echo (int)$c['id']; ?>-cargo" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Cargo</label>
                        <input id="prov-edit-contacto-<?php echo (int)$c['id']; ?>-cargo" type="text" name="cargo" value="<?php echo s((string)($c['cargo']??'')); ?>"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <?php endif; ?>
                    <?php if (prov_fv($seccionSettings,'telefono')): ?>
                    <div>
                        <label for="prov-edit-contacto-<?php echo (int)$c['id']; ?>-telefono" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Teléfono</label>
                        <input id="prov-edit-contacto-<?php echo (int)$c['id']; ?>-telefono" type="text" name="telefono" value="<?php echo s((string)($c['telefono']??'')); ?>"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <?php endif; ?>
                    <?php if (prov_fv($seccionSettings,'email')): ?>
                    <div>
                        <label for="prov-edit-contacto-<?php echo (int)$c['id']; ?>-email" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Email</label>
                        <input id="prov-edit-contacto-<?php echo (int)$c['id']; ?>-email" type="email" name="email" value="<?php echo s((string)($c['email']??'')); ?>"
                               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <?php endif; ?>
                    <?php foreach ($seccionCF as $__cf): if (!empty($__cf)) echo prov_scf_input($__cf, (string)($d['contacto_cfvals'][(int)$c['id']][(int)$__cf['id']] ?? '')); endforeach; ?>
                </div>
                </div>
                <div class="core-pines-modal__footer">
                    <button type="button" data-core-pines-modal-close="1"
                            class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> core-pines-modal__secondary-action">Cancelar</button>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> core-pines-modal__primary-action">Guardar</button>
                </div>
            </form>
        </template>
        <?php endforeach; ?>

        <!-- Modal editar contacto -->
        <div id="prov-edit-c-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"
             hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="prov-edit-c-modal-title" tabindex="-1"
                         data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <h3 id="prov-edit-c-modal-title" class="core-pines-modal__title">Editar contacto</h3>
                            <p class="core-pines-modal__description">Actualiza los datos y guarda los cambios.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de contacto"
                                class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
                    </header>
                    <div id="prov-edit-c-modal-body"></div>
                </section>
            </div>
        </div>
        <script data-fragment-script="proveedores-perfil-2">
        window.provOpenEditContacto = function(id) {
            var tpl = document.getElementById('prov-edit-c-tpl-' + id);
            var body = document.getElementById('prov-edit-c-modal-body');
            var modal = document.getElementById('prov-edit-c-modal');
            if (!tpl || !body || !modal || !tpl.content || !window.CorePines) return;
            body.replaceChildren(tpl.content.cloneNode(true));
            if (window.htmx && typeof window.htmx.process === 'function') window.htmx.process(body);
            window.CorePines.openModal(modal, { initialFocus: '#prov-edit-contacto-' + id + '-nombre' });
        };
        window.provCloseEditContacto = function() {
            var modal = document.getElementById('prov-edit-c-modal');
            if (modal && window.CorePines) window.CorePines.closeModal(modal);
        };
        </script>
    </section>

    <!-- ─── TAB: PRODUCTOS ───────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'productos'): ?>
    <?php $productos = $d['productos'] ?? []; ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase">Productos suministrados</h3>
            <div class="flex items-center gap-2">
                <?php echo prov_settings_gear('productos', $provId, $isAdmin); ?>
                <a hx-get="router.php?view=proveedores_productos" hx-target="#main-content" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>" hx-push-url="true">Ver catálogo completo</a>
                <button onclick="document.getElementById('prov-add-prod').classList.toggle('hidden')" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Añadir producto</button>
            </div>
        </div>
        <div id="prov-add-prod" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
            <form hx-post="router.php?view=proveedores_perfil&id=<?php echo $provId; ?>&action=add_producto_perfil&tab=productos" hx-target="#main-content">
                <input type="hidden" name="proveedor_id" value="<?php echo $provId; ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php echo prov_inp('producto_nombre','Nombre del producto *','','text',true); ?>
                    <?php if (prov_fv($seccionSettings,'codigo')): echo prov_inp('producto_codigo','Código / SKU','','text',prov_fr($seccionSettings,'codigo')); endif; ?>
                    <?php if (prov_fv($seccionSettings,'precio_compra')): echo prov_inp('precio_compra','Precio compra','','number',prov_fr($seccionSettings,'precio_compra'),'step="0.01" min="0"'); endif; ?>
                    <?php if (prov_fv($seccionSettings,'moneda')): echo prov_sel('moneda','Moneda','EUR',['EUR'=>'EUR','USD'=>'USD','GBP'=>'GBP'],prov_fr($seccionSettings,'moneda')); endif; ?>
                    <?php if (prov_fv($seccionSettings,'categoria',false)): echo prov_inp('categoria','Categoría','','text',prov_fr($seccionSettings,'categoria')); endif; ?>
                    <?php if (prov_fv($seccionSettings,'stock_minimo',false)): echo prov_inp('stock_minimo','Stock mínimo','','number',prov_fr($seccionSettings,'stock_minimo'),'min="0"'); endif; ?>
                    <?php if (prov_fv($seccionSettings,'plazo_entrega')): echo prov_inp('plazo_entrega_dias','Lead time (días)','','number',prov_fr($seccionSettings,'plazo_entrega'),'min="0"'); endif; ?>
                    <?php if (prov_fv($seccionSettings,'disponibilidad')): echo prov_sel('disponibilidad','Disponibilidad','disponible',['disponible'=>'Disponible','no_disponible'=>'No disponible','descatalogado'=>'Descatalogado'],prov_fr($seccionSettings,'disponibilidad')); endif; ?>
                    <?php foreach ($seccionCF as $__cf): if (!empty($__cf)) echo prov_scf_input($__cf); endforeach; ?>
                </div>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" onclick="document.getElementById('prov-add-prod').classList.add('hidden')" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
                </div>
            </form>
        </div>
        <?php if (empty($productos)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay productos registrados para este proveedor.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="border-b border-secondary/10 bg-neutral/40">
                            <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal">Producto</th>
                            <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary font-normal">Precio compra</th>
                            <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Fecha precio</th>
                            <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal">Disponibilidad</th>
                            <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary font-normal">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php
                        $dispColors  = ['disponible'=>'text-emerald-700 bg-emerald-500/10','no_disponible'=>'text-red-700 bg-red-500/10','descatalogado'=>'text-secondary bg-neutral'];
                        $dispLabels  = ['disponible'=>'Disponible','no_disponible'=>'No disponible','descatalogado'=>'Descatalogado'];
                        $fechaPrecios = $d['fechas_precios'] ?? [];

                        // Cargar historial de precios para JavaScript
                        $__ppIds = array_column($productos, 'id');
                        $__historialData = [];
                        if (!empty($__ppIds)) {
                            try {
                                $__in = implode(',', array_fill(0, count($__ppIds), '?'));
                                $__st = $pdo->prepare("SELECT proveedor_producto_id, fecha_registro, precio, precio_anterior, moneda, usuario_nombre FROM prov_historial_precios WHERE proveedor_producto_id IN ({$__in}) ORDER BY proveedor_producto_id, fecha_registro DESC, id DESC LIMIT 200");
                                $__st->execute($__ppIds);
                                foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__h) {
                                    $__pid = (int)$__h['proveedor_producto_id'];
                                    if (!isset($__historialData[$__pid])) $__historialData[$__pid] = [];
                                    $__ts = strtotime($__h['fecha_registro']);
                                    $__historialData[$__pid][] = [
                                        'fecha' => $__h['fecha_registro'],
                                        'fecha_fmt' => $__ts ? date('d/m/Y H:i', $__ts) : $__h['fecha_registro'],
                                        'precio' => $__h['precio'],
                                        'precio_anterior' => $__h['precio_anterior'],
                                        'moneda' => $__h['moneda'] ?? 'EUR',
                                        'usuario' => $__h['usuario_nombre'] ?? null
                                    ];
                                }
                            } catch (Throwable $e) {}
                        }
                        ?>
                        <script data-fragment-script="proveedores-perfil-3">
                            window.prov_pp_data = {};
                            <?php foreach ($__ppIds as $ppId): ?>
                                window.prov_pp_data[<?php echo $ppId; ?>] = <?php echo json_encode(['hist' => $__historialData[$ppId] ?? []], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
                            <?php endforeach; ?>
                        </script>
                        <?php
                        foreach ($productos as $p):
                            $__ppId = (int)$p['id'];
                            $__fPrecio = $fechaPrecios[$__ppId] ?? '—';
                        ?>
                        <tr class="hover:bg-neutral/20 transition-colors">
                            <td class="px-4 py-3">
                                <p class="font-medium text-primary"><?php echo s((string)$p['prod_nombre']); ?></p>
                                <?php if (($p['codigo']??'')): ?><p class="label-mono text-[9px] text-secondary"><?php echo s((string)$p['codigo']); ?></p><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right font-mono text-primary whitespace-nowrap">
                                <?php echo $p['precio_compra'] !== null ? number_format((float)$p['precio_compra'],2,',','.') . ' ' . s($p['moneda']) : '—'; ?>
                            </td>
                            <td class="px-4 py-3 text-secondary label-mono text-[10px] hidden md:table-cell"><?php echo $__fPrecio; ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[9px] <?php echo $dispColors[$p['disponibilidad']] ?? ''; ?>">
                                    <?php echo $dispLabels[$p['disponibilidad']] ?? s($p['disponibilidad']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button type="button"
                                        onclick="provOpenUpdatePrecio(<?php echo $__ppId; ?>, <?php echo s(json_encode((string)$p['prod_nombre'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>, <?php echo json_encode($p['precio_compra'] !== null ? (float)$p['precio_compra'] : null); ?>, <?php echo s(json_encode((string)($p['moneda'] ?: 'EUR'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>)"
                                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> mr-1">Actualizar precio</button>
                                <button type="button"
                                        onclick="provAbrirHistorialPerfil(<?php echo $__ppId; ?>, <?php echo s(json_encode((string)$p['prod_nombre'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>)"
                                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> mr-1">Historial</button>
                                <form hx-post="router.php?view=proveedores_perfil&id=<?php echo $provId; ?>&action=toggle_disponibilidad_perfil&tab=productos" hx-target="#main-content" class="inline">
                                    <input type="hidden" name="pp_id" value="<?php echo $__ppId; ?>">
                                    <input type="hidden" name="disponibilidad" value="<?php echo $p['disponibilidad']==='disponible'?'no_disponible':'disponible'; ?>">
                                    <button class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> mr-1"><?php echo $p['disponibilidad']==='disponible'?'↓ Pausar':'↑ Activar'; ?></button>
                                </form>
                                <form hx-post="router.php?view=proveedores_perfil&id=<?php echo $provId; ?>&action=delete_producto_rel_perfil&tab=productos" hx-target="#main-content" hx-confirm="¿Eliminar esta relación?" class="inline">
                                    <input type="hidden" name="pp_id" value="<?php echo $__ppId; ?>">
                                    <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- ─── TAB: PEDIDOS ─────────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'pedidos'): ?>
    <?php $pedidos = $d['pedidos'] ?? []; ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase">Últimos pedidos</h3>
            <div class="flex items-center gap-2">
                <?php echo prov_settings_gear('pedidos', $provId, $isAdmin); ?>
                <a hx-get="router.php?view=proveedores_pedidos&proveedor_id=<?php echo $provId; ?>" hx-target="#main-content"
                   class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>" hx-push-url="true">+ Crear pedido</a>
            </div>
        </div>
        <?php if (empty($pedidos)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay pedidos registrados.</p>
        <?php else: ?>
            <?php $pedEstados = ['borrador'=>'text-secondary bg-neutral','enviado'=>'text-blue-700 bg-blue-500/10','confirmado'=>'text-emerald-700 bg-emerald-500/10','recibido'=>'text-emerald-700 bg-emerald-500/10','parcial'=>'text-amber-700 bg-amber-500/10','cancelado'=>'text-red-700 bg-red-500/10']; ?>
            <div class="space-y-2">
                <?php foreach ($pedidos as $p): ?>
                <div class="flex items-center justify-between rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                    <div>
                        <p class="font-mono font-semibold text-primary"><?php echo s((string)$p['numero_pedido']); ?></p>
                        <p class="label-mono text-[10px] text-secondary"><?php echo s((string)$p['fecha_pedido']); ?></p>
                    </div>
                    <div class="text-right">
                        <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[9px] <?php echo $pedEstados[$p['estado']] ?? ''; ?>"><?php echo ucfirst($p['estado']); ?></span>
                        <p class="label-mono text-[10px] text-primary font-bold mt-1"><?php echo number_format((float)$p['total'],2,',','.'); ?> <?php echo s((string)$p['moneda']); ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- ─── TAB: DOCUMENTOS ──────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'documentos'): ?>
    <?php
    $docs = $d['docs'] ?? [];
    // Load document types from DB
    $tiposDocumento = [];
    try {
        $st = $pdo->query('SELECT * FROM prov_tipos_documento ORDER BY orden ASC');
        $tiposDocumento = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $tiposDocumento = [];
    }
    if (empty($tiposDocumento)) {
        // Fallback si la tabla no existe o está vacía (alineado con el ENUM de prov_documentos.tipo)
        $tiposDocumento = [
            ['slug'=>'factura','nombre'=>'Factura'],['slug'=>'contrato','nombre'=>'Contrato'],
            ['slug'=>'certificado','nombre'=>'Certificado'],['slug'=>'catalogo','nombre'=>'Catálogo'],
            ['slug'=>'otro','nombre'=>'Otro'],
        ];
    }
    ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-display font-bold text-primary uppercase">Documentos</h3>
            <div class="flex items-center gap-2">
                <?php echo prov_settings_gear('documentos', $provId, $isAdmin); ?>
                <button type="button" data-prov-open-upload aria-haspopup="dialog" onclick="window.CorePines.openModal('prov-upload-doc-modal', { initialFocus: '#prov-doc-tipo' })"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex gap-1.5">
                    <i data-lucide="upload" class="w-3.5 h-3.5"></i> Subir documento
                </button>
            </div>
        </div>

        <!-- Modal subir documento -->
        <div id="prov-upload-doc-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"
             hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="prov-upload-doc-title" tabindex="-1"
                         data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                        <h3 id="prov-upload-doc-title" class="core-pines-modal__title">
                            <i data-lucide="upload" class="w-4 h-4"></i> Subir documento
                        </h3>
                        <p class="core-pines-modal__description">Adjunta un archivo al expediente de este proveedor.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar subida de documento"
                                class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> core-pines-modal__close">
                            <i data-lucide="x" class="w-4 h-4"></i>
                        </button>
                    </header>
                    <form hx-post="<?php echo $perfilBase . '&action=upload_documento&tab=documentos'; ?>" hx-target="#main-content" hx-encoding="multipart/form-data" enctype="multipart/form-data" class="core-pines-modal__form">
                        <div class="core-pines-modal__body space-y-4">
                        <input type="hidden" name="proveedor_id" value="<?php echo $provId; ?>">
                        <div class="space-y-1">
                            <label for="prov-doc-tipo" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Tipo de documento</label>
                            <select id="prov-doc-tipo" data-core-select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                                <?php foreach ($tiposDocumento as $t): ?>
                                    <option value="<?php echo htmlspecialchars($t['slug'], ENT_QUOTES); ?>"><?php echo htmlspecialchars($t['nombre'], ENT_QUOTES); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <label for="prov-doc-archivo" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Archivo</label>
                            <input id="prov-doc-archivo" type="file" name="archivo" required
                                   accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx,.csv,.zip"
                                   data-core-filepond
                                   data-core-filepond-accepted-file-types="application/pdf,image/jpeg,image/png,image/gif,image/webp,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,application/zip"
                                   data-core-filepond-allow-image-preview="false"
                                   data-core-filepond-label-idle="Arrastra un documento o <span class='filepond--label-action'>explora tu equipo</span>"
                                   data-core-filepond-label-max-file-size="Tamaño máximo: {filesize}"
                                   data-core-filepond-label-max-file-size-exceeded="Archivo demasiado grande (máx. 20 MB)."
                                   data-core-filepond-max-file-size="20MB"
                                   data-core-filepond-max-files="1"
                                   data-core-filepond-multiple="false"
                                   data-core-filepond-store-as-file="true">
                        </div>
                        </div>
                        <footer class="core-pines-modal__footer">
                            <button type="button" data-core-pines-modal-close="1"
                                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> core-pines-modal__secondary-action">Cancelar</button>
                            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> core-pines-modal__primary-action inline-flex gap-1.5">
                                <i data-lucide="upload" class="w-3.5 h-3.5"></i> Subir documento
                            </button>
                        </footer>
                    </form>
                </section>
            </div>
        </div>

        <?php if (empty($docs)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay documentos adjuntos.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php $tipoIcons = ['factura'=>'receipt','contrato'=>'file-text','certificado'=>'shield-check','catalogo'=>'book-open','otro'=>'paperclip'];
                foreach ($docs as $doc): ?>
                <div class="flex items-center justify-between rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                    <div class="flex items-center gap-3">
                        <span><i data-lucide="<?php echo $tipoIcons[$doc['tipo']] ?? 'paperclip'; ?>" class="w-4 h-4 text-secondary"></i></span>
                        <div>
                            <a href="router.php?view=proveedores_perfil&id=<?php echo $provId; ?>&action=ver_documento&doc_id=<?php echo (int)$doc['id']; ?>" target="_blank" class="font-medium text-primary hover:text-tertiary underline label-mono text-[10px]"><?php echo s((string)$doc['nombre_archivo']); ?></a>
                            <p class="label-mono text-[9px] text-secondary"><?php if (prov_fv($seccionSettings,'tipo')): echo s((string)$doc['tipo']) . ' · '; endif; ?><?php echo $doc['tamano_bytes'] ? number_format($doc['tamano_bytes']/1024,1) . ' KB · ' : ''; ?><?php echo s((string)$doc['fecha_subida']); ?></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <a href="router.php?view=proveedores_perfil&id=<?php echo $provId; ?>&action=ver_documento&doc_id=<?php echo (int)$doc['id']; ?>" target="_blank"
                           class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Ver documento" aria-label="Ver documento">
                            <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                        </a>
                        <form hx-post="<?php echo $perfilBase.'&action=delete_documento&tab=documentos'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar documento?" class="inline">
                            <input type="hidden" name="doc_id" value="<?php echo (int)$doc['id']; ?>">
                            <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">Eliminar</button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- ─── TAB: EVALUACIÓN ──────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'evaluacion'): ?>
    <?php $evals = $d['evals'] ?? []; $incidencias = $d['incidencias'] ?? []; ?>
    <div class="space-y-4">
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-bold text-primary uppercase">Evaluaciones</h3>
                <div class="flex items-center gap-2">
                    <?php echo prov_settings_gear('evaluacion', $provId, $isAdmin); ?>
                    <button onclick="document.getElementById('prov-add-eval').classList.toggle('hidden')" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">+ Evaluación</button>
                </div>
            </div>
            <div id="prov-add-eval" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $perfilBase.'&action=add_evaluacion&tab=evaluacion'; ?>" hx-target="#main-content" hx-disabled-elt="find button[type='submit']">
                    <input type="hidden" name="proveedor_id" value="<?php echo $provId; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php echo prov_inp('calificacion','Calificación (1-5)','3','number',true,'min="1" max="5"'); ?>
                        <?php if (prov_fv($seccionSettings,'tipo')): echo prov_sel('tipo','Tipo','rutina',['rutina'=>'Rutina','incidencia'=>'Por incidencia','auditoria'=>'Auditoría'],prov_fr($seccionSettings,'tipo')); endif; ?>
                        <?php if (prov_fv($seccionSettings,'comentarios')): echo prov_ta('comentario','Comentario','',3); endif; ?>
                        <?php if (prov_fv($seccionSettings,'fecha',true)): echo prov_inp('fecha_eval','Fecha de evaluación',date('Y-m-d'),'date',prov_fr($seccionSettings,'fecha')); endif; ?>
                        <?php foreach ($seccionCF as $__cf): if (!empty($__cf)) echo prov_scf_input($__cf); endforeach; ?>
                    </div>
                    <div class="flex justify-end mt-3">
                        <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar evaluación</button>
                    </div>
                </form>
            </div>
            <?php if (empty($evals)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin evaluaciones.</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($evals as $ev): ?>
                    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3">
                        <div class="flex items-center gap-3">
                            <span class="text-amber-400 inline-flex items-center gap-0.5"><?php for ($__i=0;$__i<5;$__i++): ?><i data-lucide="star" class="w-3 h-3<?php echo $__i < (int)$ev['calificacion'] ? ' fill-current' : ' opacity-30'; ?>"></i><?php endfor; ?></span>
                            <?php if (prov_fv($seccionSettings,'tipo') && ($ev['tipo']??'')): ?><span class="label-mono text-[9px] text-secondary"><?php echo s((string)$ev['tipo']); ?></span><?php endif; ?>
                            <?php if (prov_fv($seccionSettings,'fecha',false) && ($ev['created_at']??'')): ?><span class="label-mono text-[9px] text-secondary/60"><?php echo s((string)$ev['created_at']); ?></span><?php endif; ?>
                        </div>
                        <?php if (prov_fv($seccionSettings,'comentarios') && ($ev['comentario']??'')): ?><p class="text-sm text-secondary mt-1"><?php echo s((string)$ev['comentario']); ?></p><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-bold text-primary uppercase">Incidencias</h3>
                <button onclick="document.getElementById('prov-add-inc').classList.toggle('hidden')" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">+ Incidencia</button>
            </div>
            <div id="prov-add-inc" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/20">
                <form hx-post="<?php echo $perfilBase.'&action=add_incidencia&tab=evaluacion'; ?>" hx-target="#main-content" hx-disabled-elt="find button[type='submit']">
                    <input type="hidden" name="proveedor_id" value="<?php echo $provId; ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php echo prov_inp('titulo','Título *','','text',true); ?>
                        <?php echo prov_inp('fecha_apertura','Fecha',date('Y-m-d'),'date',prov_fr($seccionSettings,'fecha',false)); ?>
                        <?php if (prov_fv($seccionSettings,'inc_estado')): echo prov_sel('estado','Estado','abierta',['abierta'=>'Abierta','resuelta'=>'Resuelta'],prov_fr($seccionSettings,'inc_estado')); endif; ?>
                        <?php if (prov_fv($seccionSettings,'inc_desc')): echo prov_ta('descripcion','Descripción','',2); endif; ?>
                    </div>
                    <div class="flex justify-end mt-3">
                        <button type="submit" class="<?= htmlspecialchars(ui_button_classes('danger', 'md'), ENT_QUOTES) ?>">Registrar incidencia</button>
                    </div>
                </form>
            </div>
            <?php foreach ($incidencias as $inc): ?>
            <div class="rounded-md border px-4 py-3 <?php echo $inc['estado']==='abierta'?'border-red-500/20 bg-red-500/5':'border-secondary/10 bg-neutral/20'; ?>">
                <div class="flex items-center justify-between">
                    <p class="font-medium text-primary"><?php echo s((string)$inc['titulo']); ?></p>
                    <span class="label-mono text-[9px] <?php echo $inc['estado']==='abierta'?'text-red-700':'text-secondary'; ?>"><?php echo $inc['estado']==='abierta'?'Abierta':'Resuelta'; ?></span>
                </div>
                <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string)$inc['fecha_apertura']); ?></p>
                <?php if (prov_fv($seccionSettings,'inc_desc') && ($inc['descripcion']??'')): ?><p class="text-sm text-secondary mt-1"><?php echo s((string)$inc['descripcion']); ?></p><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </section>
    </div>

    <!-- ─── TAB: NOTAS ───────────────────────────────────────────────────────── -->
    <?php elseif ($tab === 'notas'): ?>
    <?php $notas = $d['notas'] ?? []; ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase">Notas internas</h3>
        <form hx-post="<?php echo $perfilBase.'&action=create_nota&tab=notas'; ?>" hx-target="#main-content" class="space-y-2">
            <input type="hidden" name="proveedor_id" value="<?php echo $provId; ?>">
            <textarea aria-label="Nota interna" name="nota" rows="3" required placeholder="Escribe una nota..." class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"></textarea>
            <div class="flex justify-end">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Añadir nota</button>
            </div>
        </form>
        <?php if (empty($notas)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay notas.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($notas as $n): ?>
                <div class="rounded-md border border-secondary/10 bg-neutral/20 px-4 py-3 flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-primary"><?php echo s((string)$n['nota']); ?></p>
                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string)$n['created_at']); ?></p>
                    </div>
                    <form hx-post="<?php echo $perfilBase.'&action=delete_nota&tab=notas'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar nota?" class="inline">
                        <input type="hidden" name="nota_id" value="<?php echo (int)$n['id']; ?>">
                        <button aria-label="Eliminar nota" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>">×</button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- ─── TAB: CUSTOM FIELDS (INDIVIDUAL) ───────────────────────────────────── -->
    <?php elseif (str_starts_with($tab, 'cf_')):
        $cfId = (int)substr($tab, 3);
        $matchedCF = null;
        foreach ($customFields as $cf) {
            if ((int)$cf['id'] === $cfId) { $matchedCF = $cf; break; }
        }
        if ($matchedCF):
    ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase"><?php echo htmlspecialchars($matchedCF['label'], ENT_QUOTES, 'UTF-8'); ?></h3>
        <form hx-post="<?php echo $perfilBase.'&action=custom_field_values_save&tab='.$tab; ?>" hx-target="#main-content">
            <input type="hidden" name="entidad_id" value="<?php echo $provId; ?>">
            <input type="hidden" name="entidad" value="proveedor">
            <input type="hidden" name="cf_submitted[]" value="<?php echo (int)$matchedCF['id']; ?>">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php echo prov_cf_input($matchedCF, (string)($customValues[(int)$matchedCF['id']] ?? '')); ?>
            </div>
            <div class="flex justify-end mt-4">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar</button>
            </div>
        </form>
    </section>
    <?php endif; endif; ?>

</div>

<!-- Modal Historial de Precios (Perfil) -->
<div id="prov-historial-modal-perfil" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="prov-hist-titulo-perfil" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog relative bg-surface rounded-lg border border-secondary/15 shadow-2xl w-full max-w-4xl mx-4 max-h-[90vh] overflow-hidden flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/10 bg-neutral/20 shrink-0">
            <div>
                <p class="label-mono text-[9px] text-secondary uppercase font-semibold tracking-wide">Historial de Precios</p>
                <p id="prov-hist-titulo-perfil" class="text-lg font-display font-bold text-primary mt-1"></p>
            </div>
            <button type="button" aria-label="Cerrar historial de precios" onclick="provCerrarHistorialPerfil()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <div id="prov-hist-contenido-perfil" class="flex-1 overflow-y-auto p-6">
            <p class="label-mono text-[10px] text-secondary">Cargando...</p>
        </div>
    </section>
    </div>
</div>

<!-- Modal actualizar precio -->
<div id="prov-upd-precio-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="prov-upd-precio-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog relative bg-surface rounded-xl border border-secondary/15 shadow-xl w-full max-w-sm mx-4 p-6">
        <div class="flex items-center justify-between mb-5">
            <div>
                <h3 id="prov-upd-precio-title" class="font-display font-bold text-primary uppercase text-sm">Actualizar precio</h3>
                <p id="prov-upd-prod-nombre" class="label-mono text-[10px] text-secondary mt-0.5"></p>
            </div>
            <button type="button" aria-label="Cerrar actualización de precio" onclick="provCloseUpdatePrecio()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <form id="prov-upd-precio-form"
              hx-post="router.php?view=proveedores_perfil&id=<?php echo $provId; ?>&tab=productos&action=update_precio_perfil"
              hx-target="#main-content"
              hx-on::after-request="if(event.detail.xhr.status === 200) { provRefrescarHistorialDespuesActualizacion(); } provCloseUpdatePrecio();">
            <input type="hidden" name="pp_id" id="prov-upd-pp-id">
            <div class="space-y-4">
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Precio actual</label>
                    <p id="prov-upd-precio-actual" class="font-mono text-primary text-sm"></p>
                </div>
                <div>
                    <label for="prov-upd-nuevo-precio" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Nuevo precio *</label>
                    <input type="number" name="nuevo_precio" id="prov-upd-nuevo-precio"
                           step="0.01" min="0" required
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                </div>
                <div class="bg-neutral/40 rounded-md px-3 py-2 border border-secondary/15">
                    <p class="label-mono text-[9px] text-secondary">Fecha del cambio: <span class="text-primary font-semibold"><?php echo date('d/m/Y H:i'); ?></span></p>
                    <p class="label-mono text-[9px] text-secondary/70 mt-0.5">La fecha se registra automáticamente en el servidor.</p>
                </div>
            </div>
            <div class="flex justify-end gap-2 mt-5">
                <button type="button" onclick="provCloseUpdatePrecio()"
                        class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?>">Cancelar</button>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar cambio de precio</button>
            </div>
        </form>
    </section>
    </div>
</div>
<script data-fragment-script="proveedores-perfil-5">
(function() {
    window.provOpenUpdatePrecio = function(ppId, nombre, precioActual, moneda) {
        document.getElementById('prov-upd-pp-id').value = ppId;
        document.getElementById('prov-upd-prod-nombre').textContent = nombre;
        document.getElementById('prov-upd-precio-actual').textContent = precioActual !== null
            ? parseFloat(precioActual).toFixed(2).replace('.', ',') + ' ' + moneda
            : '—';
        document.getElementById('prov-upd-nuevo-precio').value = precioActual !== null ? parseFloat(precioActual).toFixed(2) : '';
        window.CorePines.openModal('prov-upd-precio-modal', { initialFocus: '#prov-upd-nuevo-precio' });
        htmx.process(document.getElementById('prov-upd-precio-form'));
    };
    window.provCloseUpdatePrecio = function() {
        window.CorePines.closeModal('prov-upd-precio-modal');
    };

    function historialText(tag, classes, value) {
        var node = document.createElement(tag);
        if (classes) node.className = classes;
        node.textContent = value == null ? '' : String(value);
        return node;
    }

    // El historial puede contener datos persistidos; se compone sólo con nodos y textContent.
    window.renderHistorialPerfil = function(ppId) {
        var ppData = window.prov_pp_data || {};
        var pp = ppData[ppId];
        if (!pp) return historialText('p', 'label-mono text-[10px] text-secondary', 'No hay datos de historial.');
        var hist = pp.hist || [];
        if (hist.length === 0) {
            return historialText('p', 'label-mono text-[10px] text-secondary italic text-center py-4', 'Aún no hay registros de precio. Actualiza el precio para comenzar el historial.');
        }
        var wrapper = document.createElement('div');
        wrapper.className = 'overflow-x-auto';
        var table = document.createElement('table'); table.className = 'w-full text-xs';
        var thead = document.createElement('thead'), heading = document.createElement('tr');
        heading.className = 'border-b border-secondary/10 bg-neutral/30';
        [['Fecha','text-left'],['Precio anterior','text-right'],['Precio nuevo','text-right'],['Variación','text-right'],['Usuario','text-left']].forEach(function(item) {
            heading.appendChild(historialText('th', 'px-4 py-3 ' + item[1] + ' label-mono text-[9px] text-secondary font-normal', item[0]));
        });
        thead.appendChild(heading); table.appendChild(thead);
        var tbody = document.createElement('tbody'); tbody.className = 'divide-y divide-secondary/5';
        for (var i = 0; i < hist.length; i++) {
            var r = hist[i];
            var nuevo = parseFloat(r.precio);
            var mon = r.moneda || 'EUR';
            var ant = r.precio_anterior ? parseFloat(r.precio_anterior) : (i+1 < hist.length ? parseFloat(hist[i+1].precio) : null);
            var fechaFmt = r.fecha_fmt || r.fecha;
            var variation, previous;
            if (ant !== null) {
                var diff = nuevo - ant;
                var pct = ant > 0 ? Math.round(diff / ant * 1000) / 10 : 0;
                var sign = diff >= 0 ? '+' : '';
                if (Math.abs(diff) > 0.001) {
                    var dir = diff > 0 ? '↑' : '↓';
                    var color = diff > 0 ? 'text-red-600' : 'text-emerald-600';
                    variation = historialText('span', color + ' font-semibold', dir + ' ' + sign + pct.toFixed(1) + '% (' + sign + diff.toFixed(2) + ' ' + mon + ')');
                } else {
                    variation = historialText('span', 'text-secondary label-mono text-[9px]', 'Sin cambio');
                }
                previous = ant.toFixed(2) + ' ' + mon;
            } else {
                variation = historialText('span', 'label-mono text-[9px] text-secondary/50 italic', 'Registro inicial');
                previous = '—';
            }
            var uname = r.usuario || '—';
            var row = document.createElement('tr'); row.className = 'hover:bg-neutral/20';
            row.appendChild(historialText('td', 'px-4 py-3 label-mono text-[9px] text-secondary whitespace-nowrap', fechaFmt));
            row.appendChild(historialText('td', 'px-4 py-3 text-right font-mono text-secondary', previous));
            row.appendChild(historialText('td', 'px-4 py-3 text-right font-mono text-primary font-semibold', nuevo.toFixed(2) + ' ' + mon));
            var variationCell = document.createElement('td'); variationCell.className = 'px-4 py-3 text-right whitespace-nowrap'; variationCell.appendChild(variation); row.appendChild(variationCell);
            row.appendChild(historialText('td', 'px-4 py-3 label-mono text-[9px] text-secondary', uname));
            tbody.appendChild(row);
        }
        table.appendChild(tbody); wrapper.appendChild(table);
        return wrapper;
    };

    window.provAbrirHistorialPerfil = function(ppId, titulo) {
        var modal = document.getElementById('prov-historial-modal-perfil');
        var tit = document.getElementById('prov-hist-titulo-perfil');
        var cont = document.getElementById('prov-hist-contenido-perfil');
        if (tit) tit.textContent = titulo || '';
        if (cont) cont.replaceChildren(renderHistorialPerfil(ppId));
        if (modal) window.CorePines.openModal(modal, { initialFocus: '[aria-label="Cerrar historial de precios"]' });
    };

    window.provCerrarHistorialPerfil = function() {
        var modal = document.getElementById('prov-historial-modal-perfil');
        if (modal) window.CorePines.closeModal(modal);
    };

    window.provRefrescarHistorialDespuesActualizacion = function() {
        var ppId = parseInt(document.getElementById('prov-upd-pp-id').value || 0);
        if (ppId <= 0) return;

        // Recargar datos del historial desde el servidor
        fetch('router.php?view=proveedores_perfil&id=<?php echo $provId; ?>&_get_historial=' + ppId, { headers: { 'HX-Request': 'true' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.hist) {
                    // Actualizar los datos en memoria
                    if (!window.prov_pp_data) window.prov_pp_data = {};
                    window.prov_pp_data[ppId] = { hist: data.hist };

                    // Si el modal está abierto, refrescar su contenido
                    var modal = document.getElementById('prov-historial-modal-perfil');
                    if (modal && !modal.hidden) {
                        var cont = document.getElementById('prov-hist-contenido-perfil');
                        if (cont) cont.replaceChildren(renderHistorialPerfil(ppId));
                    }
                }
            })
            .catch(function(e) { console.error('Error recargando historial:', e); });
    };
})();
</script>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
