<?php
/**
 * CORREDURÍA DE SEGUROS · CRM — Helpers compartidos.
 * Catálogos de todos los módulos, formato es-ES, ajustes, notificaciones,
 * auditoría, registro de módulos, numeración automática, cachés de nombres,
 * servicios transversales (comisiones, lead scoring, comunicaciones, tareas,
 * ficheros) y utilidades de listados (filtros, orden, paginación, URLs).
 *
 * Convención: TODO código en inglés-nombres/español-UI, dinero DECIMAL con coma
 * en UI, fechas DD/MM/YYYY en UI e ISO en BD. Prefijo cs_ en funciones y tablas.
 */

require_once __DIR__ . '/permissions.php';
// El core real (admin.php) provee estos ficheros en la raíz de la app; en el
// entorno de preview standalone (/workspace, sin el core) no existen y db.php
// aporta los stubs necesarios. Cargarlos solo si están presentes evita el
// Error fatal de require en preview sin alterar el comportamiento en producción.
// IMPORTANTE: db.php del core debe cargarse primero para garantizar $pdo antes
// de helpers/auth y evitar 500 fatales en vistas/acciones del módulo.
foreach (['/db.php', '/helpers.php', '/auth.php', '/src/Modulos/GestorModulos.php'] as $__coreDep) {
    $__coreDepPath = dirname(__DIR__, 3) . $__coreDep;
    if (is_file($__coreDepPath)) {
        require_once $__coreDepPath;
    }
}
unset($__coreDep, $__coreDepPath);

if (!function_exists('app_public_url')) {
    /**
     * Fallback solo para entrada directa a public/*.php sin core ni harness de
     * preview (ambos definen antes el helper canónico con soporte de rewrite).
     */
    function app_public_url(string $alias, array $params = []): string {
        $url = 'router.php?public_alias=' . urlencode($alias);
        return $params ? $url . '&' . http_build_query($params) : $url;
    }
}

if (!function_exists('cs_action_respond')) {
    /** Devuelve el array o emite JSON y corta si el cliente lo está esperando. */
    function cs_action_respond(array $r): array {
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        if (strpos($accept, 'application/json') !== false && !headers_sent()) {
            while (ob_get_level() > 0) { @ob_end_clean(); }
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($r, JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $r;
    }
}

if (!empty($_GET['action'])
    && strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
    && empty($GLOBALS['__cs_fatal_json_hook'])) {
    $GLOBALS['__cs_fatal_json_hook'] = true;
    register_shutdown_function(function () {
        $e = error_get_last();
        if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
        while (ob_get_level() > 0) { @ob_end_clean(); }
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'ok'   => false,
            'type' => 'error',
            'msg'  => 'Error interno: ' . $e['message'] . ' — ' . basename((string)$e['file']) . ':' . $e['line'],
        ], JSON_UNESCAPED_UNICODE);
    });
}

if (!function_exists('cs_is_mysql')) {
    function cs_is_mysql(PDO $pdo): bool {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }
}

if (!function_exists('cs_sql_now')) {
    function cs_sql_now(PDO $pdo): string {
        return cs_is_mysql($pdo) ? 'NOW()' : "datetime('now')";
    }
}

if (!function_exists('cs_sql_today')) {
    function cs_sql_today(PDO $pdo): string {
        return cs_is_mysql($pdo) ? 'CURDATE()' : "date('now')";
    }
}

if (!function_exists('cs_sql_date_add_days')) {
    function cs_sql_date_add_days(PDO $pdo, int $days): string {
        if (cs_is_mysql($pdo)) {
            return $days >= 0
                ? "DATE_ADD(CURDATE(), INTERVAL $days DAY)"
                : 'DATE_SUB(CURDATE(), INTERVAL ' . abs($days) . ' DAY)';
        }
        return "date('now','" . ($days >= 0 ? '+' : '-') . abs($days) . " days')";
    }
}

if (!function_exists('cs_sql_month_expr')) {
    function cs_sql_month_expr(PDO $pdo, string $expr): string {
        return cs_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y-%m')" : "strftime('%Y-%m', $expr)";
    }
}

if (!function_exists('cs_sql_days_diff')) {
    /** Días enteros entre dos expresiones fecha, ($a - $b), portable sqlite/mysql. */
    function cs_sql_days_diff(PDO $pdo, string $a, string $b): string {
        return cs_is_mysql($pdo)
            ? "DATEDIFF($a, $b)"
            : "CAST(julianday($a) - julianday($b) AS INTEGER)";
    }
}

if (!function_exists('cs_sql_name_concat')) {
    /** Concatena "a espacio b" en SQL, portable sqlite/mysql (|| vs CONCAT). */
    function cs_sql_name_concat(string $a, string $b): string {
        return cs_is_mysql($GLOBALS['pdo']) ? "CONCAT($a, ' ', $b)" : "$a || ' ' || $b";
    }
}

if (!function_exists('cs_sql_hours_diff')) {
    /** Horas (con decimales) entre dos expresiones datetime, ($a - $b). */
    function cs_sql_hours_diff(PDO $pdo, string $a, string $b): string {
        return cs_is_mysql($pdo)
            ? "(TIMESTAMPDIFF(SECOND, $b, $a) / 3600.0)"
            : "((julianday($a) - julianday($b)) * 24)";
    }
}


// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS
// Cada entrada: ['label' => …, 'color' => token, 'icon' => lucide?]
// ═══════════════════════════════════════════════════════════════════════════

function cs_insurance_types(): array {
    return [
        'vida'                    => ['label' => 'Vida',                    'icon' => 'heart-pulse'],
        'auto'                    => ['label' => 'Auto',                    'icon' => 'car'],
        'hogar'                   => ['label' => 'Hogar',                   'icon' => 'home'],
        'salud'                   => ['label' => 'Salud',                   'icon' => 'stethoscope'],
        'rc_general'              => ['label' => 'RC General',              'icon' => 'scale'],
        'rc_profesional'          => ['label' => 'RC Profesional',          'icon' => 'briefcase'],
        'multirriesgo_comercio'   => ['label' => 'Multirriesgo Comercio',   'icon' => 'store'],
        'multirriesgo_industrial' => ['label' => 'Multirriesgo Industrial', 'icon' => 'factory'],
        'accidentes'              => ['label' => 'Accidentes',              'icon' => 'triangle-alert'],
        'decesos'                 => ['label' => 'Decesos',                 'icon' => 'flower-2'],
        'viaje'                   => ['label' => 'Viaje',                   'icon' => 'plane'],
        'transporte'              => ['label' => 'Transporte',              'icon' => 'truck'],
        'agricultura'             => ['label' => 'Agricultura',             'icon' => 'wheat'],
        'ciberseguridad'          => ['label' => 'Ciberseguridad',          'icon' => 'lock'],
        'otros'                   => ['label' => 'Otros',                   'icon' => 'file-text'],
    ];
}
function cs_type_label(?string $t): string { return cs_insurance_types()[$t]['label'] ?? (string)$t; }
function cs_type_icon(?string $t): string  { return cs_insurance_types()[$t]['icon']  ?? 'file-text'; }

function cs_policy_statuses(): array {
    return [
        'activa'     => ['label' => 'Activa',     'color' => 'emerald'],
        'pendiente'  => ['label' => 'Pendiente',  'color' => 'blue'],
        'vencida'    => ['label' => 'Vencida',    'color' => 'orange'],
        'suspendida' => ['label' => 'Suspendida', 'color' => 'yellow'],
        'cancelada'  => ['label' => 'Cancelada',  'color' => 'red'],
        'borrador'   => ['label' => 'Borrador',   'color' => 'slate'],
    ];
}

function cs_client_types(): array {
    return [
        'particular' => ['label' => 'Particular', 'color' => 'indigo', 'icon' => 'user'],
        'empresa'    => ['label' => 'Empresa',    'color' => 'sky',    'icon' => 'building-2'],
    ];
}
function cs_client_statuses(): array {
    return [
        'activo'    => ['label' => 'Activo',    'color' => 'emerald'],
        'inactivo'  => ['label' => 'Inactivo',  'color' => 'slate'],
        'potencial' => ['label' => 'Potencial', 'color' => 'purple'],
    ];
}
function cs_client_origins(): array {
    return [
        'manual'      => ['label' => 'Alta manual', 'color' => 'slate'],
        'importacion' => ['label' => 'Importación', 'color' => 'blue'],
        'prospecto'   => ['label' => 'Prospecto',   'color' => 'purple'],
        'portal'      => ['label' => 'Portal',      'color' => 'sky'],
        'referido'    => ['label' => 'Referido',    'color' => 'emerald'],
    ];
}

function cs_renewal_statuses(): array {
    return [
        'pendiente'      => ['label' => 'Pendiente',      'color' => 'orange'],
        'contactado'     => ['label' => 'Contactado',     'color' => 'blue'],
        'en_negociacion' => ['label' => 'En negociación', 'color' => 'purple'],
        'renovado'       => ['label' => 'Renovado',       'color' => 'emerald'],
        'cancelado'      => ['label' => 'Cancelado',      'color' => 'red'],
        'no_renovado'    => ['label' => 'No renovado',    'color' => 'slate'],
    ];
}
function cs_risk_levels(): array {
    return [
        'bajo'  => ['label' => 'Bajo',  'color' => 'emerald'],
        'medio' => ['label' => 'Medio', 'color' => 'yellow'],
        'alto'  => ['label' => 'Alto',  'color' => 'red'],
    ];
}

function cs_quote_statuses(): array {
    return [
        'borrador'  => ['label' => 'Borrador',  'color' => 'slate'],
        'enviada'   => ['label' => 'Enviada',   'color' => 'blue'],
        'aceptada'  => ['label' => 'Aceptada',  'color' => 'emerald'],
        'rechazada' => ['label' => 'Rechazada', 'color' => 'red'],
        'vencida'   => ['label' => 'Vencida',   'color' => 'orange'],
    ];
}

function cs_claim_statuses(): array {
    return [
        'abierto'                  => ['label' => 'Abierto',               'color' => 'blue'],
        'en_tramitacion'           => ['label' => 'En tramitación',        'color' => 'indigo'],
        'pendiente_documentacion'  => ['label' => 'Pend. documentación',   'color' => 'yellow'],
        'pendiente_peritacion'     => ['label' => 'Pend. peritación',      'color' => 'orange'],
        'resuelto'                 => ['label' => 'Resuelto',              'color' => 'emerald'],
        'cerrado'                  => ['label' => 'Cerrado',               'color' => 'slate'],
        'denegado'                 => ['label' => 'Denegado',              'color' => 'red'],
    ];
}
/** Estados de siniestro considerados "abiertos" para KPIs e integraciones. */
function cs_claim_open_states(): array {
    return ['abierto', 'en_tramitacion', 'pendiente_documentacion', 'pendiente_peritacion'];
}
function cs_gestion_types(): array {
    return [
        'nota'          => ['label' => 'Nota',             'icon' => 'sticky-note',   'color' => 'slate'],
        'llamada'       => ['label' => 'Llamada',          'icon' => 'phone',         'color' => 'blue'],
        'email'         => ['label' => 'Email',            'icon' => 'mail',          'color' => 'indigo'],
        'documento'     => ['label' => 'Documento',        'icon' => 'file-text',     'color' => 'sky'],
        'estado_cambio' => ['label' => 'Cambio de estado', 'icon' => 'refresh-ccw',   'color' => 'purple'],
        'perito'        => ['label' => 'Perito',           'icon' => 'hard-hat',      'color' => 'orange'],
        'resolucion'    => ['label' => 'Resolución',       'icon' => 'check-circle-2','color' => 'emerald'],
    ];
}

function cs_priorities(): array {
    return [
        'baja'    => ['label' => 'Baja',    'color' => 'slate'],
        'media'   => ['label' => 'Media',   'color' => 'blue'],
        'alta'    => ['label' => 'Alta',    'color' => 'orange'],
        'urgente' => ['label' => 'Urgente', 'color' => 'red'],
    ];
}

function cs_commission_statuses(): array {
    return [
        'pendiente' => ['label' => 'Pendiente', 'color' => 'orange'],
        'pagada'    => ['label' => 'Pagada',    'color' => 'emerald'],
        'revisada'  => ['label' => 'Revisada',  'color' => 'blue'],
    ];
}
function cs_structure_types(): array {
    return [
        'porcentaje' => ['label' => '% sobre prima', 'color' => 'indigo'],
        'fijo'       => ['label' => 'Importe fijo',  'color' => 'sky'],
        'escalonado' => ['label' => 'Escalonado',    'color' => 'purple'],
    ];
}

function cs_prospect_stages(): array {
    return [
        'lead'                => ['label' => 'Lead',                 'color' => 'slate',   'prob' => 10],
        'contactado'          => ['label' => 'Contactado',           'color' => 'blue',    'prob' => 25],
        'reunion_programada'  => ['label' => 'Reunión programada',   'color' => 'indigo',  'prob' => 40],
        'cotizacion_enviada'  => ['label' => 'Cotización enviada',   'color' => 'purple',  'prob' => 60],
        'negociacion'         => ['label' => 'Negociación',          'color' => 'orange',  'prob' => 80],
        'ganado'              => ['label' => 'Ganado',               'color' => 'emerald', 'prob' => 100],
        'perdido'             => ['label' => 'Perdido',              'color' => 'red',     'prob' => 0],
    ];
}
function cs_prospect_origins(): array {
    return [
        'web'            => ['label' => 'Web',            'color' => 'sky'],
        'referido'       => ['label' => 'Referido',       'color' => 'emerald'],
        'llamada'        => ['label' => 'Llamada',        'color' => 'blue'],
        'evento'         => ['label' => 'Evento',         'color' => 'purple'],
        'redes_sociales' => ['label' => 'Redes sociales', 'color' => 'indigo'],
        'otra'           => ['label' => 'Otra',           'color' => 'slate'],
    ];
}

function cs_document_types(): array {
    return [
        'poliza_firmada'      => ['label' => 'Póliza firmada',        'icon' => 'shield-check'],
        'dni_nie'             => ['label' => 'DNI / NIE',             'icon' => 'id-card'],
        'parte_siniestro'     => ['label' => 'Parte de siniestro',    'icon' => 'triangle-alert'],
        'cotizacion'          => ['label' => 'Cotización',            'icon' => 'clipboard-list'],
        'contrato'            => ['label' => 'Contrato',              'icon' => 'file-signature'],
        'nota_cobertura'      => ['label' => 'Nota de cobertura',     'icon' => 'file-check'],
        'cuestionario_salud'  => ['label' => 'Cuestionario de salud', 'icon' => 'stethoscope'],
        'justificante_pago'   => ['label' => 'Justificante de pago',  'icon' => 'receipt'],
        'informe_perito'      => ['label' => 'Informe de perito',     'icon' => 'hard-hat'],
        'consentimiento_rgpd' => ['label' => 'Consentimiento RGPD',   'icon' => 'shield'],
        'otro'                => ['label' => 'Otro',                  'icon' => 'file'],
    ];
}

function cs_channels(): array {
    return [
        'email'    => ['label' => 'Email',    'icon' => 'mail',                'color' => 'indigo'],
        'llamada'  => ['label' => 'Llamada',  'icon' => 'phone',               'color' => 'blue'],
        'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'message-circle',      'color' => 'emerald'],
        'reunion'  => ['label' => 'Reunión',  'icon' => 'users',               'color' => 'purple'],
        'carta'    => ['label' => 'Carta',    'icon' => 'mail-open',           'color' => 'orange'],
        'otro'     => ['label' => 'Otro',     'icon' => 'message-square-dashed','color' => 'slate'],
    ];
}
function cs_comm_statuses(): array {
    return [
        'planificada' => ['label' => 'Planificada', 'color' => 'blue'],
        'completada'  => ['label' => 'Completada',  'color' => 'emerald'],
        'cancelada'   => ['label' => 'Cancelada',   'color' => 'slate'],
    ];
}
function cs_trigger_events(): array {
    return [
        'renewal_reminder' => 'Recordatorio de renovación',
        'welcome'          => 'Bienvenida nuevo cliente',
        'claim_opened'     => 'Siniestro abierto',
        'claim_resolved'   => 'Siniestro resuelto',
        'payment_reminder' => 'Recordatorio de pago',
        'birthday'         => 'Cumpleaños',
        'manual'           => 'Envío manual',
    ];
}

function cs_task_types(): array {
    return [
        'llamada'      => ['label' => 'Llamada',      'icon' => 'phone'],
        'reunion'      => ['label' => 'Reunión',      'icon' => 'users'],
        'visita'       => ['label' => 'Visita',       'icon' => 'map-pin'],
        'email'        => ['label' => 'Email',        'icon' => 'mail'],
        'gestion'      => ['label' => 'Gestión',      'icon' => 'clipboard-check'],
        'recordatorio' => ['label' => 'Recordatorio', 'icon' => 'bell'],
        'otro'         => ['label' => 'Otro',         'icon' => 'circle-dot'],
    ];
}
function cs_task_statuses(): array {
    return [
        'pendiente'   => ['label' => 'Pendiente',   'color' => 'orange'],
        'en_progreso' => ['label' => 'En progreso', 'color' => 'blue'],
        'completada'  => ['label' => 'Completada',  'color' => 'emerald'],
        'cancelada'   => ['label' => 'Cancelada',   'color' => 'slate'],
    ];
}

function cs_invoice_types(): array {
    return [
        'recibo_prima'       => ['label' => 'Recibo de prima',       'color' => 'indigo'],
        'factura_honorarios' => ['label' => 'Factura de honorarios', 'color' => 'sky'],
        'nota_cargo'         => ['label' => 'Nota de cargo',         'color' => 'purple'],
    ];
}
function cs_invoice_statuses(): array {
    return [
        'pendiente'   => ['label' => 'Pendiente',   'color' => 'orange'],
        'pagada'      => ['label' => 'Pagada',      'color' => 'emerald'],
        'vencida'     => ['label' => 'Vencida',     'color' => 'red'],
        'anulada'     => ['label' => 'Anulada',     'color' => 'slate'],
        'fraccionada' => ['label' => 'Fraccionada', 'color' => 'blue'],
    ];
}
function cs_payment_methods(): array {
    return [
        'domiciliacion' => 'Domiciliación',
        'transferencia' => 'Transferencia',
        'tarjeta'       => 'Tarjeta',
        'efectivo'      => 'Efectivo',
    ];
}
function cs_frequencies(): array {
    return [
        'anual'      => ['label' => 'Anual',      'div' => 1],
        'semestral'  => ['label' => 'Semestral',  'div' => 2],
        'trimestral' => ['label' => 'Trimestral', 'div' => 4],
        'mensual'    => ['label' => 'Mensual',    'div' => 12],
    ];
}

function cs_agent_statuses(): array {
    return [
        'activo'     => ['label' => 'Activo',     'color' => 'emerald'],
        'inactivo'   => ['label' => 'Inactivo',   'color' => 'slate'],
        'vacaciones' => ['label' => 'Vacaciones', 'color' => 'sky'],
    ];
}
function cs_contract_types(): array {
    return ['empleado' => 'Empleado', 'autonomo' => 'Autónomo', 'colaborador' => 'Colaborador'];
}
function cs_commission_profiles(): array {
    return ['junior' => 'Junior', 'senior' => 'Senior', 'especialista' => 'Especialista', 'director' => 'Director'];
}

function cs_compliance_types(): array {
    return [
        'cuestionario_necesidades' => 'Cuestionario de necesidades',
        'documento_adecuacion'     => 'Documento de adecuación',
        'consentimiento_rgpd'      => 'Consentimiento RGPD',
        'declaracion_salud'        => 'Declaración de salud',
        'cuestionario_previo'      => 'Cuestionario previo',
        'ipid'                     => 'IPID',
        'dip'                      => 'DIP',
        'contrato_mediacion'       => 'Contrato de mediación',
        'otros'                    => 'Otros',
    ];
}
function cs_compliance_statuses(): array {
    return [
        'pendiente' => ['label' => 'Pendiente', 'color' => 'orange'],
        'entregado' => ['label' => 'Entregado', 'color' => 'blue'],
        'firmado'   => ['label' => 'Firmado',   'color' => 'emerald'],
        'caducado'  => ['label' => 'Caducado',  'color' => 'red'],
    ];
}

function cs_ticket_categories(): array {
    return [
        'consulta_poliza'    => 'Consulta de póliza',
        'gestion_siniestro'  => 'Gestión de siniestro',
        'modificacion_datos' => 'Modificación de datos',
        'facturacion'        => 'Facturación',
        'queja'              => 'Queja',
        'otro'               => 'Otro',
    ];
}
function cs_ticket_statuses(): array {
    return [
        'abierto'            => ['label' => 'Abierto',            'color' => 'blue'],
        'en_proceso'         => ['label' => 'En proceso',         'color' => 'indigo'],
        'pendiente_cliente'  => ['label' => 'Pendiente asegurado', 'color' => 'yellow'],
        'pendiente_compania' => ['label' => 'Pendiente compañía', 'color' => 'orange'],
        'resuelto'           => ['label' => 'Resuelto',           'color' => 'emerald'],
        'cerrado'            => ['label' => 'Cerrado',            'color' => 'slate'],
    ];
}
function cs_ticket_origins(): array {
    return [
        'agente'         => 'Agente',
        'portal_cliente' => 'Portal asegurado',
        'email'          => 'Email',
        'telefono'       => 'Teléfono',
        'otro'           => 'Otro',
    ];
}

function cs_campaign_types(): array {
    return [
        'email'    => ['label' => 'Email',    'icon' => 'mail',           'color' => 'indigo'],
        'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'message-circle', 'color' => 'emerald'],
        'carta'    => ['label' => 'Carta',    'icon' => 'mail-open',      'color' => 'orange'],
    ];
}
function cs_campaign_statuses(): array {
    return [
        'borrador'   => ['label' => 'Borrador',   'color' => 'slate'],
        'programada' => ['label' => 'Programada', 'color' => 'blue'],
        'enviando'   => ['label' => 'Enviando',   'color' => 'indigo'],
        'enviada'    => ['label' => 'Enviada',    'color' => 'emerald'],
        'pausada'    => ['label' => 'Pausada',    'color' => 'yellow'],
        'cancelada'  => ['label' => 'Cancelada',  'color' => 'red'],
    ];
}
function cs_segment_types(): array {
    return [
        'todos'             => 'Todos los clientes activos',
        'por_tipo_poliza'   => 'Por tipo de póliza',
        'por_vencimiento'   => 'Por vencimiento de póliza',
        'por_compania'      => 'Por compañía',
        'por_agente'        => 'Por agente',
        'por_estado_cliente'=> 'Por estado del cliente',
        'manual'            => 'Lista manual',
    ];
}
function cs_recipient_statuses(): array {
    return [
        'pendiente'   => ['label' => 'Pendiente',   'color' => 'slate'],
        'enviado'     => ['label' => 'Enviado',     'color' => 'blue'],
        'abierto'     => ['label' => 'Abierto',     'color' => 'emerald'],
        'click'       => ['label' => 'Click',       'color' => 'indigo'],
        'rebotado'    => ['label' => 'Rebotado',    'color' => 'red'],
        'desuscrito'  => ['label' => 'Desuscrito',  'color' => 'orange'],
    ];
}

function cs_portal_statuses(): array {
    return [
        'activo'               => ['label' => 'Activo',            'color' => 'emerald'],
        'inactivo'             => ['label' => 'Inactivo',          'color' => 'slate'],
        'pendiente_activacion' => ['label' => 'Pend. activación',  'color' => 'orange'],
    ];
}

function cs_lost_reasons(): array {
    return ['precio' => 'Precio', 'competencia' => 'Se fue a la competencia', 'sin_respuesta' => 'Sin respuesta',
            'no_interesado' => 'Ya no está interesado', 'cobertura' => 'Coberturas insuficientes', 'otro' => 'Otro'];
}
function cs_cancel_reasons(): array {
    return ['precio' => 'Precio elevado', 'competencia' => 'Cambio a otra correduría', 'siniestralidad' => 'Siniestralidad',
            'venta_bien' => 'Venta del bien asegurado', 'impago' => 'Impago', 'fallecimiento' => 'Fallecimiento', 'otro' => 'Otro'];
}

function cs_coverage_suggestions(): array {
    return [
        'auto'  => ['Responsabilidad Civil Obligatoria', 'Daños propios', 'Robo', 'Lunas', 'Asistencia en carretera', 'Conductor'],
        'hogar' => ['Continente', 'Contenido', 'Responsabilidad Civil', 'Daños por agua', 'Robo', 'Asistencia hogar'],
        'vida'  => ['Fallecimiento', 'Invalidez absoluta', 'Invalidez profesional', 'Doble capital por accidente'],
        'salud' => ['Asistencia primaria', 'Especialistas', 'Hospitalización', 'Dental', 'Reembolso de gastos'],
        'rc_general' => ['RC Explotación', 'RC Patronal', 'RC Productos', 'Defensa jurídica'],
        'rc_profesional' => ['RC Profesional', 'Defensa jurídica', 'Inhabilitación profesional', 'Protección de datos'],
        'multirriesgo_comercio' => ['Continente', 'Contenido', 'Pérdida de beneficios', 'Robo', 'RC Explotación', 'Rotura de cristales'],
        'multirriesgo_industrial' => ['Incendio', 'Avería de maquinaria', 'Pérdida de beneficios', 'RC Explotación', 'Robo'],
        'accidentes' => ['Fallecimiento por accidente', 'Invalidez permanente', 'Asistencia sanitaria'],
        'decesos' => ['Servicio funerario completo', 'Traslado nacional', 'Traslado internacional', 'Asistencia familiar'],
        'viaje' => ['Asistencia médica', 'Cancelación', 'Equipajes', 'Repatriación'],
        'transporte' => ['Daños a la mercancía', 'Robo', 'RC del transportista'],
        'agricultura' => ['Pedrisco', 'Helada', 'Incendio de cosecha', 'Ganado'],
        'ciberseguridad' => ['Respuesta a incidentes', 'RC frente a terceros', 'Pérdida de beneficios', 'Extorsión cibernética'],
        'otros' => [],
    ];
}

/** Los 20 submódulos del CRM (registro cs_modules). */
function cs_crm_modules(): array {
    return [
        'DASHBOARD'      => ['name' => 'Panel principal',          'view' => 'correduria_dashboard',      'icon' => 'layout-dashboard'],
        'CLIENTES'       => ['name' => 'Asegurados',               'view' => 'correduria_clientes',       'icon' => 'users'],
        'POLIZAS'        => ['name' => 'Pólizas',                  'view' => 'correduria_polizas',        'icon' => 'shield'],
        'RENOVACIONES'   => ['name' => 'Renovaciones',             'view' => 'correduria_renovaciones',   'icon' => 'refresh-ccw'],
        'COTIZACIONES'   => ['name' => 'Multicotización',          'view' => 'correduria_cotizaciones',   'icon' => 'clipboard-list'],
        'SINIESTROS'     => ['name' => 'Siniestros',               'view' => 'correduria_siniestros',     'icon' => 'triangle-alert'],
        'COMISIONES'     => ['name' => 'Comisiones',               'view' => 'correduria_comisiones',     'icon' => 'euro'],
        'PROSPECTOS'     => ['name' => 'Prospectos',               'view' => 'correduria_prospectos',     'icon' => 'trending-up'],
        'DOCUMENTOS'     => ['name' => 'Gestión documental',       'view' => 'correduria_documentos',     'icon' => 'folder-open'],
        'COMUNICACIONES' => ['name' => 'Comunicaciones',           'view' => 'correduria_comunicaciones', 'icon' => 'message-square'],
        'CALENDARIO'     => ['name' => 'Calendario y tareas',      'view' => 'correduria_calendario',     'icon' => 'calendar'],
        'FACTURACION'    => ['name' => 'Facturación',              'view' => 'correduria_facturacion',    'icon' => 'receipt'],
        'COMPANIAS'      => ['name' => 'Compañías',                'view' => 'correduria_companias',      'icon' => 'building-2'],
        'AGENTES'        => ['name' => 'Agentes',                  'view' => 'correduria_agentes',        'icon' => 'user-check'],
        'INFORMES'       => ['name' => 'Informes',                 'view' => 'correduria_informes',       'icon' => 'bar-chart-3'],
        'CUMPLIMIENTO'   => ['name' => 'Cumplimiento DGSFP',       'view' => 'correduria_cumplimiento',   'icon' => 'scale'],
        'TICKETS'        => ['name' => 'Tickets',                  'view' => 'correduria_tickets',        'icon' => 'ticket'],
        'CAMPANAS'       => ['name' => 'Campañas',                 'view' => 'correduria_campanas',       'icon' => 'megaphone'],
        'PORTAL'         => ['name' => 'Portal del cliente',       'view' => 'correduria_portal_gestion', 'icon' => 'globe'],
        'IMPORTACION'    => ['name' => 'Importación/Exportación',  'view' => 'correduria_importacion',    'icon' => 'arrow-up-down'],
    ];
}

// ═══════════════════════════════════════════════════════════════════════════
// FORMATO es-ES
// ═══════════════════════════════════════════════════════════════════════════

function cs_money($v, string $suffix = ' €'): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 2, ',', '.') . $suffix;
}
function cs_pct($v, int $dec = 1): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, $dec, ',', '.') . ' %';
}
function cs_date_es(?string $iso): string {
    if (!$iso) return '—';
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y', $ts) : '—';
}
function cs_datetime_es(?string $iso): string {
    if (!$iso) return '—';
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y H:i', $ts) : '—';
}
/** "1.234,56" → 1234.56 · '' → null */
function cs_dec($raw): ?float {
    $v = trim((string)$raw);
    if ($v === '') return null;
    $v = str_replace([' ', '€', '%'], '', $v);
    if (strpos($v, ',') !== false) { $v = str_replace('.', '', $v); $v = str_replace(',', '.', $v); }
    return is_numeric($v) ? (float)$v : null;
}
function cs_days_until(?string $iso): ?int {
    if (!$iso) return null;
    $end = strtotime($iso . ' 00:00:00');
    if (!$end) return null;
    return (int)floor(($end - strtotime(date('Y-m-d') . ' 00:00:00')) / 86400);
}
/** "hace 3 días" / "en 2 h" relativo. */
function cs_ago(?string $iso): string {
    if (!$iso) return '—';
    $ts = strtotime($iso);
    if (!$ts) return '—';
    $d = time() - $ts;
    $abs = abs($d); $pre = $d >= 0 ? 'hace ' : 'en ';
    if ($abs < 3600) return $pre . max(1, (int)round($abs / 60)) . ' min';
    if ($abs < 86400) return $pre . (int)round($abs / 3600) . ' h';
    return $pre . (int)round($abs / 86400) . ' días';
}
/** Valida NIF/NIE/CIF español (formato). */
function cs_nif_valid(string $nif): bool {
    $nif = strtoupper(trim($nif));
    return (bool)(preg_match('/^\d{8}[A-Z]$/', $nif)          // DNI
        || preg_match('/^[XYZ]\d{7}[A-Z]$/', $nif)            // NIE
        || preg_match('/^[ABCDEFGHJKLMNPQRSUVW]\d{7}[0-9A-J]$/', $nif)); // CIF
}

// ═══════════════════════════════════════════════════════════════════════════
// AJUSTES · NOTIFICACIONES · AUDITORÍA · REGISTRO DE MÓDULOS
// ═══════════════════════════════════════════════════════════════════════════

function cs_setting_get(string $key, $default = null) {
    if (!isset($GLOBALS['__cs_settings_cache'])) {
        $cache = [];
        try {
            foreach ($GLOBALS['pdo']->query('SELECT setting_key, setting_value FROM cs_settings') as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Throwable $e) {}
        $GLOBALS['__cs_settings_cache'] = $cache;
    }
    return array_key_exists($key, $GLOBALS['__cs_settings_cache']) ? $GLOBALS['__cs_settings_cache'][$key] : $default;
}
function cs_setting_set(string $key, $value, string $group = 'general', ?string $label = null, string $type = 'text'): void {
    $pdo = $GLOBALS['pdo'];
    if (isset($GLOBALS['__cs_settings_cache'])) {
        $GLOBALS['__cs_settings_cache'][$key] = $value === null ? null : (string)$value;
    }
    $st = $pdo->prepare('SELECT id FROM cs_settings WHERE setting_key = ?');
    $st->execute([$key]);
    if ($st->fetchColumn()) {
        $pdo->prepare("UPDATE cs_settings SET setting_value = ?, updated_at = datetime('now') WHERE setting_key = ?")
            ->execute([$value === null ? null : (string)$value, $key]);
    } else {
        $pdo->prepare('INSERT INTO cs_settings (setting_key, setting_value, setting_group, label, type) VALUES (?,?,?,?,?)')
            ->execute([$key, $value === null ? null : (string)$value, $group, $label, $type]);
    }
}

/** Notify::send del prompt maestro. En preview todos los avisos van al user 1. */
function cs_notify(int $userId, string $type, string $title, string $message = '', string $link = ''): void {
    try {
        $GLOBALS['pdo']->prepare('INSERT INTO cs_notifications (user_id, type, title, message, link) VALUES (?,?,?,?,?)')
            ->execute([$userId ?: 1, $type, $title, $message, $link]);
    } catch (Throwable $e) {}
}
function cs_unread_count(): int {
    try {
        return (int)$GLOBALS['pdo']->query('SELECT COUNT(*) FROM cs_notifications WHERE user_id = ' . (int)($_SESSION['user_id'] ?? 1) . ' AND is_read = 0')->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

function cs_audit(string $module, int $recordId, string $action, ?string $field = null, $old = null, $new = null): void {
    try {
        $GLOBALS['pdo']->prepare('INSERT INTO cs_audit_log (module, record_id, user_id, action, field_name, old_value, new_value, ip_address) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$module, $recordId, (int)($_SESSION['user_id'] ?? 0), $action, $field,
                       $old === null ? null : (string)$old, $new === null ? null : (string)$new,
                       $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {}
}
/** Diff campo a campo (trait Auditable): una fila de auditoría por cambio. */
function cs_audit_diff(string $module, int $recordId, array $before, array $after, array $fields): void {
    foreach ($fields as $f => $_label) {
        if (!array_key_exists($f, $after)) continue;
        $o = $before[$f] ?? null;
        $n = $after[$f];
        if ((string)$o === (string)$n) continue;
        cs_audit($module, $recordId, 'editar', $f, $o, $n);
    }
}

/** Module::isInstalled del prompt maestro (submódulos del CRM). */
function cs_module_active(string $slug): bool {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach ($GLOBALS['pdo']->query('SELECT slug, is_active FROM cs_modules') as $r) {
                $cache[strtoupper((string)$r['slug'])] = (bool)$r['is_active'];
            }
        } catch (Throwable $e) {}
    }
    return $cache[strtoupper($slug)] ?? false;
}

/** Numeración COT-YYYY-NNNN, SIN-…, LEAD-…, FAC-…, TKT-… */
function cs_number(string $prefix, string $table, string $column): string {
    $pdo  = $GLOBALS['pdo'];
    $year = date('Y');
    $like = $prefix . '-' . $year . '-%';
    $max  = (string)$pdo->query("SELECT {$column} FROM {$table} WHERE {$column} LIKE " . $pdo->quote($like) . " ORDER BY {$column} DESC LIMIT 1")->fetchColumn();
    $n    = $max ? ((int)substr($max, strrpos($max, '-') + 1)) + 1 : 1;
    return sprintf('%s-%s-%04d', $prefix, $year, $n);
}

// ═══════════════════════════════════════════════════════════════════════════
// ENTIDADES · fetch + display + cachés
// ═══════════════════════════════════════════════════════════════════════════

function cs_client_name(?array $c): string {
    if (!$c) return '—';
    if (($c['client_type'] ?? 'particular') === 'empresa') return (string)($c['company_name'] ?: '—');
    return trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')) ?: '—';
}
function cs_agent_name(?array $a): string {
    if (!$a) return '—';
    return trim(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? '')) ?: '—';
}

function cs_fetch(string $table, int $id, bool $withDeleted = false): ?array {
    $soft = in_array($table, ['cs_clients','cs_polizas','cs_cotizaciones','cs_siniestros','cs_prospectos',
                              'cs_documents','cs_facturas','cs_companies','cs_agents'], true);
    $sql  = "SELECT * FROM {$table} WHERE id = ?" . (($soft && !$withDeleted) ? ' AND deleted_at IS NULL' : '');
    $st = $GLOBALS['pdo']->prepare($sql);
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function cs_agents_list(bool $onlyActive = true): array {
    $sql = "SELECT * FROM cs_agents WHERE deleted_at IS NULL" . ($onlyActive ? " AND status = 'activo'" : '') . ' ORDER BY first_name, last_name';
    return $GLOBALS['pdo']->query($sql)->fetchAll();
}
function cs_companies_list(bool $onlyActive = true): array {
    $sql = 'SELECT * FROM cs_companies WHERE deleted_at IS NULL' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY name';
    return $GLOBALS['pdo']->query($sql)->fetchAll();
}
function cs_clients_list(): array {
    return $GLOBALS['pdo']->query("SELECT id, client_type, first_name, last_name, company_name, nif FROM cs_clients WHERE deleted_at IS NULL AND status != 'inactivo' ORDER BY COALESCE(company_name, last_name)")->fetchAll();
}

/** Refresca *_name_cache en $d a partir de client_id / company_id / agent_id. */
function cs_refresh_caches(array &$d): void {
    $pdo = $GLOBALS['pdo'];
    if (!empty($d['client_id'])) {
        $c = cs_fetch('cs_clients', (int)$d['client_id'], true);
        if ($c) $d['client_name_cache'] = cs_client_name($c);
    }
    if (!empty($d['company_id']) && array_key_exists('company_name_cache', $d)) {
        $c = cs_fetch('cs_companies', (int)$d['company_id'], true);
        if ($c) $d['company_name_cache'] = (string)$c['name'];
    }
    if (!empty($d['agent_id']) && array_key_exists('agent_name_cache', $d)) {
        $a = cs_fetch('cs_agents', (int)$d['agent_id'], true);
        if ($a) $d['agent_name_cache'] = cs_agent_name($a);
    }
    if (!empty($d['policy_id']) && array_key_exists('policy_number_cache', $d)) {
        $p = cs_fetch('cs_polizas', (int)$d['policy_id'], true);
        if ($p) $d['policy_number_cache'] = (string)$p['policy_number'];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// SERVICIOS TRANSVERSALES
// ═══════════════════════════════════════════════════════════════════════════

/**
 * CommissionService::calculate — hook de MOD-03 al guardar póliza.
 * Busca cs_commission_structures (compañía + tipo); si no hay, usa
 * commission_rate de la póliza. Upsert de cs_comisiones del periodo actual.
 */
function cs_commission_calculate(int $policyId): void {
    $pdo = $GLOBALS['pdo'];
    $p = cs_fetch('cs_polizas', $policyId, true);
    if (!$p || !in_array($p['status'], ['activa', 'pendiente'], true)) return;

    $rate = null; $amount = null;
    $st = $pdo->prepare('SELECT * FROM cs_commission_structures WHERE company_id = ? AND insurance_type = ? AND is_active = 1 LIMIT 1');
    $st->execute([(int)$p['company_id'], (string)$p['insurance_type']]);
    $str = $st->fetch();
    $premium = (float)($p['premium_annual'] ?? 0);

    if ($str) {
        if ($str['structure_type'] === 'porcentaje') { $rate = (float)$str['rate']; $amount = round($premium * $rate / 100, 2); }
        elseif ($str['structure_type'] === 'fijo')   { $rate = null; $amount = (float)$str['rate']; }
        else {
            foreach ((json_decode((string)$str['tiers'], true) ?: []) as $tier) {
                $min = (float)($tier['min_premium'] ?? 0);
                $max = $tier['max_premium'] !== null && $tier['max_premium'] !== '' ? (float)$tier['max_premium'] : null;
                if ($premium >= $min && ($max === null || $premium <= $max)) {
                    $rate = (float)($tier['rate'] ?? 0);
                    $amount = round($premium * $rate / 100, 2);
                    break;
                }
            }
        }
    }
    if ($amount === null && $p['commission_rate'] !== null) {
        $rate = (float)$p['commission_rate'];
        $amount = round($premium * $rate / 100, 2);
    }
    if ($amount === null) return;

    $m = (int)date('n'); $y = (int)date('Y');
    $st = $pdo->prepare('SELECT id, status FROM cs_comisiones WHERE policy_id = ? AND period_month = ? AND period_year = ?');
    $st->execute([$policyId, $m, $y]);
    $row = $st->fetch();
    $vals = [
        'agent_id' => $p['agent_id'], 'agent_name_cache' => $p['agent_name_cache'],
        'company_id' => $p['company_id'], 'company_name_cache' => $p['company_name_cache'],
        'client_name_cache' => $p['client_name_cache'], 'policy_number_cache' => $p['policy_number'],
        'insurance_type' => $p['insurance_type'], 'premium_amount' => $premium,
        'commission_rate' => $rate, 'commission_amount' => $amount,
    ];
    if ($row) {
        if ($row['status'] === 'pagada') return; // no tocar liquidaciones ya pagadas
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($vals)));
        $pdo->prepare("UPDATE cs_comisiones SET {$set}, updated_at = datetime('now') WHERE id = ?")
            ->execute([...array_values($vals), (int)$row['id']]);
    } else {
        $cols = implode(', ', array_keys($vals));
        $ph   = implode(', ', array_fill(0, count($vals), '?'));
        $pdo->prepare("INSERT INTO cs_comisiones (policy_id, period_month, period_year, {$cols}) VALUES (?,?,?,{$ph})")
            ->execute([$policyId, $m, $y, ...array_values($vals)]);
    }
}

/** LeadScoringService — recalcula el score 0-100 de un prospecto. */
function cs_lead_score(array $p): int {
    $score = 0;
    if (!empty($p['email'])) $score += 20;
    if (!empty($p['phone'])) $score += 15;
    if ((float)($p['estimated_premium'] ?? 0) > 1000) $score += 30;
    if (!empty($p['first_contact_at']) && !empty($p['created_at'])
        && (strtotime($p['first_contact_at']) - strtotime($p['created_at'])) <= 86400) $score += 20;
    if (($p['origin'] ?? '') === 'referido') $score += 15;
    return min(100, $score);
}

/** Registra una comunicación (MOD-10). Devuelve id. */
function cs_log_comm(array $d): int {
    $pdo = $GLOBALS['pdo'];
    $d += ['client_id' => null, 'policy_id' => null, 'siniestro_id' => null, 'prospect_id' => null,
           'agent_id' => null, 'channel' => 'otro', 'direction' => 'saliente', 'subject' => null,
           'body' => null, 'outcome' => null, 'duration_minutes' => null, 'scheduled_at' => null,
           'completed_at' => date('Y-m-d H:i:s'), 'status' => 'completada'];
    $pdo->prepare('INSERT INTO cs_communications (client_id, policy_id, siniestro_id, prospect_id, agent_id, channel, direction, subject, body, outcome, duration_minutes, scheduled_at, completed_at, status)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$d['client_id'], $d['policy_id'], $d['siniestro_id'], $d['prospect_id'], $d['agent_id'],
                   $d['channel'], $d['direction'], $d['subject'], $d['body'], $d['outcome'],
                   $d['duration_minutes'], $d['scheduled_at'], $d['completed_at'], $d['status']]);
    return (int)$pdo->lastInsertId();
}

/** Crea una tarea (MOD-11) y notifica al agente asignado. Devuelve id. */
function cs_task_create(array $d): int {
    $pdo = $GLOBALS['pdo'];
    $d += ['description' => null, 'task_type' => 'gestion', 'priority' => 'media', 'status' => 'pendiente',
           'assigned_to' => null, 'created_by' => (int)($_SESSION['user_id'] ?? 1), 'client_id' => null,
           'policy_id' => null, 'siniestro_id' => null, 'prospect_id' => null, 'due_date' => null,
           'due_time' => null, 'reminder_at' => null, 'recurrence' => 'none'];
    $pdo->prepare('INSERT INTO cs_tasks (title, description, task_type, priority, status, assigned_to, created_by, client_id, policy_id, siniestro_id, prospect_id, due_date, due_time, reminder_at, recurrence)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$d['title'], $d['description'], $d['task_type'], $d['priority'], $d['status'],
                   $d['assigned_to'], $d['created_by'], $d['client_id'], $d['policy_id'],
                   $d['siniestro_id'], $d['prospect_id'], $d['due_date'], $d['due_time'],
                   $d['reminder_at'], $d['recurrence']]);
    $id = (int)$pdo->lastInsertId();
    cs_notify(1, 'tarea', 'Nueva tarea asignada', (string)$d['title'], 'router.php?view=correduria_tareas');
    return $id;
}

/** Renderiza variables {{client_name}}, {{policy_number}}, {{expiry_date}}, {{agent_name}}… */
function cs_render_template(string $body, array $vars): string {
    foreach ($vars as $k => $v) $body = str_replace('{{' . $k . '}}', (string)$v, $body);
    return $body;
}

/**
 * "Envía" una plantilla (simulado en preview): registra en cs_automation_log,
 * suma sent_count y deja rastro en el log de comunicaciones. Devuelve true si
 * la plantilla existe y está activa.
 */
function cs_send_template(string $triggerEvent, ?int $clientId, array $vars = [], ?int $ruleId = null): bool {
    $pdo = $GLOBALS['pdo'];
    $st = $pdo->prepare('SELECT * FROM cs_communication_templates WHERE trigger_event = ? AND is_active = 1 LIMIT 1');
    $st->execute([$triggerEvent]);
    $tpl = $st->fetch();
    if (!$tpl) return false;

    $client = $clientId ? cs_fetch('cs_clients', $clientId, true) : null;
    $vars += [
        'client_name'   => $client ? cs_client_name($client) : '',
        'agent_name'    => '',
        'brand_name'    => cs_setting_get('brand_name', 'Correduría'),
        'policy_number' => '', 'expiry_date' => '',
    ];
    $subject = cs_render_template((string)($tpl['subject'] ?? $tpl['name']), $vars);
    $body    = cs_render_template((string)$tpl['body'], $vars);

    $pdo->prepare('INSERT INTO cs_automation_log (rule_id, template_id, recipient, client_id, subject, status) VALUES (?,?,?,?,?,?)')
        ->execute([$ruleId, (int)$tpl['id'], $client['email'] ?? null, $clientId, $subject, 'enviado']);
    $pdo->prepare('UPDATE cs_communication_templates SET sent_count = sent_count + 1 WHERE id = ?')->execute([(int)$tpl['id']]);
    if ($clientId) {
        cs_log_comm(['client_id' => $clientId, 'channel' => $tpl['channel'] === 'whatsapp' ? 'whatsapp' : 'email',
                     'direction' => 'saliente', 'subject' => $subject, 'body' => $body,
                     'outcome' => 'Envío automático (' . $triggerEvent . ')']);
    }
    return true;
}

// ── Ficheros (File Storage compartido) ──────────────────────────────────────

function cs_storage_dir(): string {
    return app_module_upload_dir('correduria_seguros');
}

/**
 * Sube $_FILES[$field] al almacén y crea la fila cs_files.
 * Devuelve ['ok'=>true,'id'=>N,'name'=>…] o ['ok'=>false,'error'=>…].
 */
function cs_file_store(string $module, ?int $recordId, ?string $fileType, string $field = 'file', bool $clientVisible = false): array {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'No se ha seleccionado ningún archivo.'];
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'Error al subir el archivo (código ' . $f['error'] . ').'];
    if ($f['size'] > 20 * 1024 * 1024)  return ['ok' => false, 'error' => 'El archivo supera el máximo de 20 MB.'];

    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx', 'csv', 'txt'];
    if (!in_array($ext, $allowed, true)) return ['ok' => false, 'error' => 'Formato no permitido. Usa: PDF, JPG, PNG, DOCX, XLSX, CSV.'];

    $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!@move_uploaded_file($f['tmp_name'], cs_storage_dir() . '/' . $stored)) {
        // php -S en preview: fallback a copy para tests CLI
        if (!@copy($f['tmp_name'], cs_storage_dir() . '/' . $stored)) {
            return ['ok' => false, 'error' => 'No se pudo guardar el archivo en el almacén.'];
        }
    }
    $pdo = $GLOBALS['pdo'];
    $pdo->prepare('INSERT INTO cs_files (module, record_id, file_type, original_name, stored_name, mime_type, size_kb, is_client_visible, uploaded_by)
                   VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$module, $recordId, $fileType, (string)$f['name'], $stored, (string)($f['type'] ?? ''),
                   (int)ceil($f['size'] / 1024), $clientVisible ? 1 : 0, (int)($_SESSION['user_id'] ?? 1)]);
    return ['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'name' => (string)$f['name']];
}

/** Sirve un cs_file de forma segura (controller, nunca URL directa). */
function cs_file_serve(int $fileId, bool $inline = false): void {
    $f = cs_fetch('cs_files', $fileId);
    $path = $f ? cs_storage_dir() . '/' . $f['stored_name'] : '';
    if (!$f || !is_file($path)) { http_response_code(404); echo 'Archivo no encontrado.'; return; }
    header('Content-Type: ' . ($f['mime_type'] ?: 'application/octet-stream'));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode($f['original_name']) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
}

// ═══════════════════════════════════════════════════════════════════════════
// LISTADOS · filtros, orden, URLs
// ═══════════════════════════════════════════════════════════════════════════

/** URL de una vista del CRM: cs_url('clientes', ['id'=>3]) */
function cs_url(string $viewSuffix, array $params = []): string {
    $qs = http_build_query($params);
    return 'router.php?view=correduria_' . $viewSuffix . ($qs !== '' ? '&' . $qs : '');
}

/**
 * URL conservando los filtros actuales de $_GET (excepto claves técnicas);
 * $over sobrescribe/añade, $remove elimina.
 */
function cs_qs(string $viewSuffix, array $over = [], array $remove = []): string {
    $cur = $_GET;
    unset($cur['view'], $cur['action']);
    foreach ($remove as $k) unset($cur[$k]);
    foreach ($over as $k => $v) { if ($v === null) unset($cur[$k]); else $cur[$k] = $v; }
    $qs = http_build_query($cur);
    return 'router.php?view=correduria_' . $viewSuffix . ($qs !== '' ? '&' . $qs : '');
}

/** ORDER BY seguro por whitelist. */
function cs_sort_sql(array $map, string $col, string $dir, string $fallback): string {
    $sql = $map[$col] ?? $fallback;
    $d   = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';
    return $sql . ' ' . $d;
}

/** Paginación estándar: devuelve [$total, $page, $lastPage, $offset]. */
function cs_page_calc(PDO $pdo, string $countSql, array $params, int $perPage = 25): array {
    $st = $pdo->prepare($countSql);
    $st->execute($params);
    $total = (int)$st->fetchColumn();
    $lastPage = max(1, (int)ceil($total / max(1, $perPage)));
    $page = min(max(1, (int)($_GET['p'] ?? 1)), $lastPage);
    return [$total, $page, $lastPage, ($page - 1) * $perPage];
}

/** Tamaño de página seleccionable 10/25/50/100 (spec UI global §9). */
function cs_per_page(): int {
    $pp = (int)($_GET['pp'] ?? 25);
    return in_array($pp, [10, 25, 50, 100], true) ? $pp : 25;
}
