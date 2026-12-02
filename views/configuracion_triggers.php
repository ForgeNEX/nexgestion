<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_triggers.php
require_once __DIR__ . '/partials/config_ui.php';

$triggers_flash = null;
$driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
$canManageTriggersConfig = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'configuracion_triggers.gestionar', $current_group_id);
$canExportTriggersConfig = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'configuracion_triggers.exportar', $current_group_id);
$canExportSimulation = $canExportTriggersConfig;
$projectRoot = dirname(__DIR__);
$cronEntryPath = $projectRoot . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'cron_entry.php';
$phpBinary = defined('PHP_BINARY') && is_string(PHP_BINARY) && trim(PHP_BINARY) !== '' ? trim(PHP_BINARY) : 'php';
$cronCommand = $phpBinary . ' ' . $cronEntryPath;
$cronScheduleEvery5 = '*/5 * * * * ' . $cronCommand . ' >> ' . $projectRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'cron.log 2>&1';
$isStandaloneTriggersView = isset($_GET['view']) && (string) $_GET['view'] === 'configuracion_triggers';
$triggersTarget = $isStandaloneTriggersView ? '#main-content' : '#config-seccion';
$visualGraphPostedOverride = null;
$visualNamePostedOverride = null;
$visualPriorityPostedOverride = null;
$triggerRunsStatus = strtolower(trim((string) ($_GET['run_status'] ?? '')));
$triggerRunsEvent = trim((string) ($_GET['run_event'] ?? ''));
$triggerRunsDateFrom = trim((string) ($_GET['run_date_from'] ?? ''));
$triggerRunsDateTo = trim((string) ($_GET['run_date_to'] ?? ''));
$triggerRunsLimit = (int) ($_GET['run_limit'] ?? 25);
$triggerRunsPage = (int) ($_GET['run_page'] ?? 1);
if (!in_array($triggerRunsStatus, ['', 'executed', 'no_op', 'failed'], true)) {
    $triggerRunsStatus = '';
}
if ($triggerRunsDateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $triggerRunsDateFrom)) {
    $triggerRunsDateFrom = '';
}
if ($triggerRunsDateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $triggerRunsDateTo)) {
    $triggerRunsDateTo = '';
}
if ($triggerRunsLimit < 10 || $triggerRunsLimit > 200) {
    $triggerRunsLimit = 25;
}
if ($triggerRunsPage < 1) {
    $triggerRunsPage = 1;
}

$buildTriggerHistoryRouterUrl = static function (array $overrides = []) use (
    $triggerRunsStatus,
    $triggerRunsEvent,
    $triggerRunsDateFrom,
    $triggerRunsDateTo,
    $triggerRunsLimit,
    $triggerRunsPage
): string {
    $params = [
        'view' => 'configuracion_triggers',
        'tab' => 'historial',
        'run_status' => $triggerRunsStatus,
        'run_event' => $triggerRunsEvent,
        'run_date_from' => $triggerRunsDateFrom,
        'run_date_to' => $triggerRunsDateTo,
        'run_limit' => $triggerRunsLimit,
        'run_page' => $triggerRunsPage,
    ];
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }
    return 'router.php?' . http_build_query($params);
};

$eventOptions = [
    'after_client_create' => 'Alta de cliente',
    'on_prospect_converted' => 'Conversión de prospecto',
    'on_task_completed' => 'Tarea completada',
    'after_task_create' => 'Alta de tarea',
    'after_note_create' => 'Alta de nota (hub notas)',
    'after_client_note_create' => 'Alta de nota en cliente 360',
    'task.overdue' => 'Tarea vencida (cron)',
    'prospect.inactive_72h' => 'Lead inactivo 72h (cron)',
    'on_client_inactivity_risk' => 'Riesgo de inactividad cliente',
    'on_prospect_inactivity_risk' => 'Riesgo de inactividad prospecto',
    'ticket.created' => 'Ticket creado',
    'ticket.customer_replied' => 'Ticket respondido por cliente',
    'ticket.staff_replied' => 'Ticket respondido por staff',
    'ticket.status_changed' => 'Ticket cambio de estado',
];

$actionOptions = [
    'create_task' => 'Crear tarea',
    'escalate_task' => 'Escalar tarea existente',
    'send_notification' => 'Enviar notificación',
    'send_push_notification' => 'Enviar push web',
    'run_escalation' => 'Escalado multicanal',
    'fire_webhook' => 'Disparar webhook',
    'update_client_stage' => 'Actualizar etapa de cliente',
    'assign_client_tag' => 'Asignar etiqueta a cliente',
    'create_client_note' => 'Crear nota en cliente',
    'emit_event' => 'Emitir evento encadenado',
    'refresh_client_health' => 'Recalcular health score cliente',
    'ticket_set_status' => 'Ticket: actualizar estado',
    'prospect_set_status' => 'Lead: actualizar estado',
    'email_send_smtp' => 'Enviar correo SMTP',
];

$systemTriggerCatalog = [
    'Sistema: tarea de seguimiento en alta cliente' => [
        'category' => 'seguimiento_comercial',
        'title' => 'Alta de cliente con continuidad',
        'summary' => 'Cuando nace un cliente, el CRM crea una tarea inicial para que no se enfríe la relación.',
        'impact' => 'Crea seguimiento operativo desde el minuto uno.',
    ],
    'Sistema: aviso de conversión de prospecto' => [
        'category' => 'seguimiento_comercial',
        'title' => 'Conversión de lead a cliente',
        'summary' => 'Cuando un prospecto se convierte, el CRM avisa para activar continuidad comercial o de onboarding.',
        'impact' => 'Evita que una conversión se quede sin reacción interna.',
    ],
    'Sistema: avisar tarea vencida' => [
        'category' => 'tareas_productividad',
        'title' => 'Tarea vencida',
        'summary' => 'Si una tarea vence y sigue abierta, el CRM insiste para que alguien actúe.',
        'impact' => 'Reduce olvido operativo y tareas muertas.',
    ],
    'Sistema: recomendar seguimiento de lead inactivo' => [
        'category' => 'seguimiento_comercial',
        'title' => 'Lead sin actividad 72h',
        'summary' => 'Si un lead se enfría, el CRM propone retomar el contacto con una siguiente acción sugerida.',
        'impact' => 'Aumenta continuidad comercial en oportunidades vivas.',
    ],
    'Sistema: riesgo de inactividad cliente' => [
        'category' => 'clientes_inactivos',
        'title' => 'Cliente en riesgo de inactividad',
        'summary' => 'Detecta clientes sin movimiento y empuja a recuperarlos antes de que se desconecten.',
        'impact' => 'Protege cartera y relación recurrente.',
    ],
    'Sistema: riesgo de inactividad prospecto' => [
        'category' => 'seguimiento_comercial',
        'title' => 'Prospecto con riesgo de enfriarse',
        'summary' => 'Marca prospectos sin actividad suficiente para que el equipo vuelva a mover la oportunidad.',
        'impact' => 'Evita que leads antiguos desaparezcan en el sistema.',
    ],
    'Sistema: triage ticket nuevo' => [
        'category' => 'tickets_soporte',
        'title' => 'Ticket nuevo con recepción activa',
        'summary' => 'Cuando entra un ticket, el CRM acusa recibo, avisa al equipo y deja seguimiento si nadie actúa.',
        'impact' => 'Reduce tiempos muertos y convierte el buzón en flujo operativo.',
    ],
    'Sistema: escalar respuesta de cliente en ticket' => [
        'category' => 'tickets_soporte',
        'title' => 'Cliente reabre el ritmo del ticket',
        'summary' => 'Si el cliente vuelve a escribir, el CRM reactiva al equipo y escala si nadie responde.',
        'impact' => 'Evita respuestas olvidadas y rebotes silenciosos en soporte.',
    ],
    'Sistema: seguimiento tras respuesta de staff en ticket' => [
        'category' => 'tickets_soporte',
        'title' => 'Respuesta enviada, cierre vigilado',
        'summary' => 'Tras responder al cliente, el CRM revisa si el ticket sigue abierto en espera y fuerza continuidad antes de que se estanque.',
        'impact' => 'Empuja el cierre o la siguiente acción sin generar escalados si el estado ya cambió.',
    ],
];

$automationCategoryCatalog = [
    'seguimiento_comercial' => [
        'label' => 'Seguimiento comercial',
        'description' => 'Leads, conversiones y continuidad de cliente.',
    ],
    'tareas_productividad' => [
        'label' => 'Tareas y productividad',
        'description' => 'Tareas vencidas, ejecución pendiente y disciplina operativa.',
    ],
    'clientes_inactivos' => [
        'label' => 'Clientes inactivos',
        'description' => 'Señales para reactivar relaciones que se enfrían.',
    ],
    'tickets_soporte' => [
        'label' => 'Tickets y soporte',
        'description' => 'Recepción, triage y continuidad operativa de incidencias entrantes.',
    ],
    'general' => [
        'label' => 'General',
        'description' => 'Automatizaciones base no clasificadas todavía.',
    ],
];

$conditionOperatorOptions = [
    'eq' => '=',
    'ne' => '!=',
    'gt' => '>',
    'gte' => '>=',
    'lt' => '<',
    'lte' => '<=',
    'contains' => 'contiene',
    'empty' => 'vacío',
    'not_empty' => 'no vacío',
];

$automationNodeCatalog = [];
$automationNodeCatalogPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'automation_nodes.php';
if (is_file($automationNodeCatalogPath)) {
    $loadedCatalog = require $automationNodeCatalogPath;
    if (is_array($loadedCatalog)) {
        $automationNodeCatalog = $loadedCatalog;
    }
}

$modulesRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'modules';
if (is_dir($modulesRoot)) {
    $manifestPaths = glob($modulesRoot . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'manifest.json');
    if (is_array($manifestPaths)) {
        foreach ($manifestPaths as $manifestPath) {
            $raw = @file_get_contents($manifestPath);
            if (!is_string($raw) || trim($raw) === '') {
                continue;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                continue;
            }
            $moduleSlug = trim((string) ($decoded['slug'] ?? basename(dirname($manifestPath))));
            $moduleNodes = $decoded['automation_nodes'] ?? null;
            if (!is_array($moduleNodes)) {
                continue;
            }
            foreach ($moduleNodes as $moduleNode) {
                if (!is_array($moduleNode)) {
                    continue;
                }
                $moduleNode['provider'] = $moduleSlug;
                $automationNodeCatalog[] = $moduleNode;
            }
        }
    }
}

$automationNodeCatalog = array_values(array_filter($automationNodeCatalog, static function (array $node): bool {
    $type = strtolower(trim((string) ($node['type'] ?? '')));
    $key = trim((string) ($node['key'] ?? ''));
    $title = trim((string) ($node['title'] ?? ''));
    return $key !== '' && $title !== '' && in_array($type, ['trigger', 'condition', 'action'], true);
}));

if (!function_exists('trigger_safe_json_encode')) {
    function trigger_safe_json_encode(array $payload): string
    {
        try {
            return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return '{}';
        }
    }
}

if (!function_exists('trigger_safe_json_decode')) {
    function trigger_safe_json_decode(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return [];
        }
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('trigger_dt_local')) {
    function trigger_dt_local(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        try {
            return (new DateTime($value))->format('Y-m-d\TH:i');
        } catch (Throwable $e) {
            return '';
        }
    }
}

if (!function_exists('trigger_fetch_one')) {
    function trigger_fetch_one(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT * FROM core_triggers WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('trigger_normalize_placeholders_text')) {
    function trigger_normalize_placeholders_text(string $text): string
    {
        if ($text === '') {
            return $text;
        }
        $map = [
            '{EMAIL}' => '{email}',
            '{NAME}' => '{name}',
            '{ID}' => '{id}',
            '{CREATED_AT}' => '{created_at}',
            '{UPDATED_AT}' => '{updated_at}',
            '{CLIENT_EMAIL}' => '{client.email}',
            '{CLIENT_NAME}' => '{client.name}',
            '{CLIENT_ID}' => '{client.id}',
            '{TASK_ID}' => '{task.id}',
            '{TASK_TITLE}' => '{task.title}',
            '{TICKET_ID}' => '{ticket.id}',
            '{TICKET_SUBJECT}' => '{ticket.subject}',
        ];
        return strtr($text, $map);
    }
}

if (!function_exists('trigger_normalize_placeholders')) {
    function trigger_normalize_placeholders(mixed $value): mixed
    {
        if (is_string($value)) {
            return trigger_normalize_placeholders_text($value);
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = trigger_normalize_placeholders($v);
            }
            return $out;
        }
        return $value;
    }
}
if (!function_exists('trigger_extract_simple_condition')) {
    function trigger_extract_simple_condition(array $condition): array
    {
        $field = trim((string) ($condition['field'] ?? ''));
        $operator = strtolower(trim((string) ($condition['operator'] ?? 'eq')));
        $value = (string) ($condition['value'] ?? '');
        if ($field !== '') {
            return ['field' => $field, 'operator' => $operator !== '' ? $operator : 'eq', 'value' => $value];
        }
        $rules = $condition['rules'] ?? null;
        if (is_array($rules)) {
            foreach ($rules as $rule) {
                if (!is_array($rule)) {
                    continue;
                }
                $f = trim((string) ($rule['field'] ?? ''));
                if ($f === '') {
                    continue;
                }
                $op = strtolower(trim((string) ($rule['operator'] ?? 'eq')));
                $val = (string) ($rule['value'] ?? '');
                return ['field' => $f, 'operator' => $op !== '' ? $op : 'eq', 'value' => $val];
            }
        }
        return ['field' => '', 'operator' => 'eq', 'value' => ''];
    }
}

if (!function_exists('trigger_preset_exists')) {
    function trigger_preset_exists(PDO $pdo, string $name): bool
    {
        $stmt = $pdo->prepare('SELECT id FROM core_triggers WHERE is_system = 1 AND name = :name LIMIT 1');
        $stmt->execute([':name' => $name]);
        return (bool) $stmt->fetchColumn();
    }
}

if (!function_exists('trigger_will_create_cycle')) {
    function trigger_will_create_cycle(PDO $pdo, string $fromEvent, string $toEvent, int $editingId = 0): bool
    {
        $fromEvent = strtolower(trim($fromEvent));
        $toEvent = strtolower(trim($toEvent));
        if ($fromEvent === '' || $toEvent === '') {
            return false;
        }
        if ($fromEvent === $toEvent) {
            return true;
        }

        $stmt = $pdo->query("SELECT id, event, action_params_json FROM core_triggers WHERE is_active = 1 AND action = 'emit_event'");
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $graph = [];
        foreach ($rows as $row) {
            $rowId = (int) ($row['id'] ?? 0);
            if ($editingId > 0 && $rowId === $editingId) {
                continue;
            }
            $source = strtolower(trim((string) ($row['event'] ?? '')));
            if ($source === '') {
                continue;
            }
            $params = trigger_safe_json_decode((string) ($row['action_params_json'] ?? ''));
            $target = strtolower(trim((string) ($params['event'] ?? '')));
            if ($target === '') {
                continue;
            }
            if (!isset($graph[$source])) {
                $graph[$source] = [];
            }
            $graph[$source][] = $target;
        }

        if (!isset($graph[$fromEvent])) {
            $graph[$fromEvent] = [];
        }
        $graph[$fromEvent][] = $toEvent;

        $stack = [$toEvent];
        $visited = [];
        while ($stack !== []) {
            $node = array_pop($stack);
            if (!is_string($node) || $node === '') {
                continue;
            }
            if (isset($visited[$node])) {
                continue;
            }
            $visited[$node] = true;
            if ($node === $fromEvent) {
                return true;
            }
            foreach (($graph[$node] ?? []) as $next) {
                $next = strtolower(trim((string) $next));
                if ($next !== '' && !isset($visited[$next])) {
                    $stack[] = $next;
                }
            }
        }

        return false;
    }
}

if (!function_exists('trigger_sim_context_value')) {
    function trigger_sim_context_value(array $contextData, string $path): mixed
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        if (array_key_exists($path, $contextData)) {
            return $contextData[$path];
        }
        $parts = explode('.', $path);
        $cursor = $contextData;
        foreach ($parts as $part) {
            if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
                return null;
            }
            $cursor = $cursor[$part];
        }
        return $cursor;
    }
}

if (!function_exists('trigger_sim_compare')) {
    function trigger_sim_compare(mixed $actual, mixed $expected, string $operator): bool
    {
        $operator = strtolower(trim($operator));
        $normalized = match ($operator) {
            '=', '==' => 'eq',
            '!=', '<>', 'not_eq' => 'ne',
            '>', 'gt' => 'gt',
            '>=', 'gte' => 'gte',
            '<', 'lt' => 'lt',
            '<=', 'lte' => 'lte',
            'contains', 'contiene' => 'contains',
            'empty', 'is_empty' => 'empty',
            'not_empty', 'is_not_empty' => 'not_empty',
            default => 'eq',
        };
        if ($normalized === 'empty') {
            return trim((string) $actual) === '';
        }
        if ($normalized === 'not_empty') {
            return trim((string) $actual) !== '';
        }
        if ($normalized === 'contains') {
            $left = mb_strtolower((string) $actual, 'UTF-8');
            $right = mb_strtolower((string) $expected, 'UTF-8');
            return $right !== '' && mb_strpos($left, $right, 0, 'UTF-8') !== false;
        }
        if (in_array($normalized, ['gt', 'gte', 'lt', 'lte'], true)) {
            $left = is_numeric((string) $actual) ? (float) $actual : null;
            $right = is_numeric((string) $expected) ? (float) $expected : null;
            if ($left !== null && $right !== null) {
                return match ($normalized) {
                    'gt' => $left > $right,
                    'gte' => $left >= $right,
                    'lt' => $left < $right,
                    'lte' => $left <= $right,
                    default => false,
                };
            }
        }
        if ($normalized === 'ne') {
            return (string) $actual !== (string) $expected;
        }
        return (string) $actual === (string) $expected;
    }
}

if (!function_exists('trigger_sim_matches_condition')) {
    function trigger_sim_matches_condition(array $condition, array $contextData): bool
    {
        if ($condition === []) {
            return true;
        }
        $field = trim((string) ($condition['field'] ?? ''));
        $operator = (string) ($condition['operator'] ?? 'eq');
        $value = $condition['value'] ?? null;
        if ($field !== '') {
            $actual = trigger_sim_context_value($contextData, $field);
            return trigger_sim_compare($actual, $value, $operator);
        }
        foreach ($condition as $k => $v) {
            $actual = trigger_sim_context_value($contextData, (string) $k);
            if ((string) $actual !== (string) $v) {
                return false;
            }
        }
        return true;
    }
}

/** @var array<string,mixed>|null $trigger_simulation */
$trigger_simulation = null;

$exportSim = strtolower(trim((string) ($_GET['export_sim'] ?? '')));
if (in_array($exportSim, ['json', 'csv'], true)) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        auth_start_session();
    }
    if (!$canExportSimulation) {
        http_response_code(403);
        echo 'No tienes permisos para exportar simulaciones.';
        exit;
    }
    $payload = $_SESSION['trigger_simulation_last'] ?? null;
    $steps = is_array($payload) && is_array($payload['steps'] ?? null) ? $payload['steps'] : [];
    if ($exportSim === 'json') {
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="trigger_simulation.json"');
        echo json_encode($payload ?: ['steps' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="trigger_simulation.csv"');
    $out = fopen('php://output', 'wb');
    if ($out !== false) {
        fputcsv($out, ['depth', 'event', 'trigger_id', 'trigger_name', 'action', 'status', 'reason'], ';');
        foreach ($steps as $step) {
            fputcsv($out, [
                (int) ($step['depth'] ?? 0),
                (string) ($step['event'] ?? ''),
                (int) ($step['trigger_id'] ?? 0),
                (string) ($step['trigger_name'] ?? ''),
                (string) ($step['action'] ?? ''),
                (string) ($step['status'] ?? ''),
                (string) ($step['reason'] ?? ''),
            ], ';');
        }
        fclose($out);
    }
    exit;
}

$triggerRunsWhereSql = ' WHERE 1=1';
$triggerRunsParams = [];
if ($triggerRunsStatus !== '') {
    $triggerRunsWhereSql .= ' AND status = :run_status';
    $triggerRunsParams[':run_status'] = $triggerRunsStatus;
}
if ($triggerRunsEvent !== '') {
    $triggerRunsWhereSql .= ' AND event_name LIKE :run_event';
    $triggerRunsParams[':run_event'] = '%' . $triggerRunsEvent . '%';
}
if ($triggerRunsDateFrom !== '') {
    $triggerRunsWhereSql .= ' AND created_at >= :run_date_from';
    $triggerRunsParams[':run_date_from'] = $triggerRunsDateFrom . ' 00:00:00';
}
if ($triggerRunsDateTo !== '') {
    $triggerRunsWhereSql .= ' AND created_at <= :run_date_to';
    $triggerRunsParams[':run_date_to'] = $triggerRunsDateTo . ' 23:59:59';
}

$exportRuns = strtolower(trim((string) ($_GET['export_runs'] ?? '')));
if ($exportRuns === 'csv') {
    if (!$canExportTriggersConfig) {
        http_response_code(403);
        echo 'No tienes permisos para exportar ejecuciones.';
        return;
    }
    $stmtExportRuns = $pdo->prepare('
        SELECT id, execution_id, event_name, trigger_id, action_name, status, message, depth, created_at
        FROM core_trigger_runs
        ' . $triggerRunsWhereSql . '
        ORDER BY id DESC
        LIMIT 5000
    ');
    foreach ($triggerRunsParams as $key => $value) {
        $stmtExportRuns->bindValue($key, $value);
    }
    $stmtExportRuns->execute();
    $exportRows = $stmtExportRuns->fetchAll(PDO::FETCH_ASSOC) ?: [];
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="trigger_runs_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'wb');
    if ($out !== false) {
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['id', 'execution_id', 'created_at', 'event_name', 'trigger_id', 'action_name', 'status', 'depth', 'message'], ';');
        foreach ($exportRows as $exportRow) {
            fputcsv($out, [
                (string) ($exportRow['id'] ?? ''),
                (string) ($exportRow['execution_id'] ?? ''),
                (string) ($exportRow['created_at'] ?? ''),
                (string) ($exportRow['event_name'] ?? ''),
                (string) ($exportRow['trigger_id'] ?? ''),
                (string) ($exportRow['action_name'] ?? ''),
                (string) ($exportRow['status'] ?? ''),
                (string) ($exportRow['depth'] ?? ''),
                (string) ($exportRow['message'] ?? ''),
            ], ';');
        }
        fclose($out);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['_action'] ?? ''));

    if ($action === 'simulate_chain') {
        $postedGraphRaw = trim((string) ($_POST['visual_graph_json'] ?? ''));
        if ($postedGraphRaw !== '') {
            $postedGraph = trigger_safe_json_decode($postedGraphRaw);
            if ($postedGraph !== []) {
                $visualGraphPostedOverride = $postedGraph;
            }
        }
        $postedName = trim((string) ($_POST['name'] ?? ''));
        if ($postedName !== '') {
            $visualNamePostedOverride = $postedName;
        }
        $postedPriority = (int) ($_POST['priority'] ?? 0);
        if ($postedPriority > 0) {
            $visualPriorityPostedOverride = max(1, min(999, $postedPriority));
        }
    }

    if ($action === 'simulate_chain') {
        $startEvent = strtolower(trim((string) ($_POST['simulate_event'] ?? '')));
        $depthLimit = max(1, min(10, (int) ($_POST['simulate_depth'] ?? 5)));
        $ctxRaw = trim((string) ($_POST['simulate_context_json'] ?? ''));
        $contextData = [];
        if ($ctxRaw !== '') {
            $decoded = trigger_safe_json_decode($ctxRaw);
            if ($decoded !== []) {
                $contextData = $decoded;
            }
        }
        if ($startEvent === '') {
            $triggers_flash = ['ok' => false, 'msg' => 'Selecciona un evento inicial para simular.'];
        } else {
            $stmt = $pdo->query('SELECT id, name, event, action, condition_json, action_params_json, is_active FROM core_triggers ORDER BY priority ASC, id ASC');
            $allRows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            $index = [];
            foreach ($allRows as $row) {
                if ((int) ($row['is_active'] ?? 0) !== 1) {
                    continue;
                }
                $evt = strtolower(trim((string) ($row['event'] ?? '')));
                if ($evt === '') {
                    continue;
                }
                if (!isset($index[$evt])) {
                    $index[$evt] = [];
                }
                $index[$evt][] = $row;
            }
            $steps = [];
            $queue = [[
                'event' => $startEvent,
                'depth' => 0,
                'path_events' => [$startEvent => true],
                'event_hits' => [],
            ]];
            $maxEventHits = 2;
            while ($queue !== []) {
                $node = array_shift($queue);
                if (!is_array($node)) {
                    continue;
                }
                $eventName = (string) ($node['event'] ?? '');
                $depth = (int) ($node['depth'] ?? 0);
                $pathEvents = is_array($node['path_events'] ?? null) ? $node['path_events'] : [];
                $eventHits = is_array($node['event_hits'] ?? null) ? $node['event_hits'] : [];
                if ($depth > $depthLimit) {
                    continue;
                }
                $eventHits[$eventName] = (int) ($eventHits[$eventName] ?? 0) + 1;
                if ($eventHits[$eventName] > $maxEventHits) {
                    $steps[] = ['depth' => $depth, 'event' => $eventName, 'status' => 'skipped', 'reason' => 'max_event_hits'];
                    continue;
                }
                foreach (($index[$eventName] ?? []) as $trigger) {
                    $triggerId = (int) ($trigger['id'] ?? 0);
                    $condition = trigger_safe_json_decode((string) ($trigger['condition_json'] ?? ''));
                    $matched = trigger_sim_matches_condition($condition, $contextData + ['event' => $eventName]);
                    $actionName = strtolower(trim((string) ($trigger['action'] ?? '')));
                    $step = [
                        'depth' => $depth,
                        'event' => $eventName,
                        'trigger_id' => $triggerId,
                        'trigger_name' => (string) ($trigger['name'] ?? ''),
                        'action' => $actionName,
                        'matched' => $matched,
                        'status' => $matched ? 'would_run' : 'filtered',
                        'reason' => $matched ? '' : 'condition_not_matched',
                    ];
                    $steps[] = $step;
                    if ($matched && $actionName === 'run_escalation') {
                        $params = trigger_safe_json_decode((string) ($trigger['action_params_json'] ?? ''));
                        $escalationSteps = trigger_normalize_escalation_steps($params['steps'] ?? []);
                        foreach ($escalationSteps as $escalationIndex => $escalationStep) {
                            $escalationAction = strtolower(trim((string) ($escalationStep['action'] ?? '')));
                            $escalationDelayMinutes = max(0, (int) ($escalationStep['delay_minutes'] ?? 0));
                            $steps[] = [
                                'depth' => $depth,
                                'event' => $eventName,
                                'trigger_id' => $triggerId,
                                'trigger_name' => (string) ($trigger['name'] ?? ''),
                                'action' => $escalationAction,
                                'matched' => true,
                                'status' => 'would_run',
                                'reason' => $escalationDelayMinutes > 0
                                    ? 'scheduled_in_' . $escalationDelayMinutes . 'm'
                                    : 'immediate_step_' . ($escalationIndex + 1),
                            ];
                        }
                    }
                    if (!$matched || $actionName !== 'emit_event') {
                        continue;
                    }
                    $params = trigger_safe_json_decode((string) ($trigger['action_params_json'] ?? ''));
                    $nextEvent = strtolower(trim((string) ($params['event'] ?? '')));
                    if ($nextEvent === '') {
                        continue;
                    }
                    if (isset($pathEvents[$nextEvent])) {
                        $steps[] = ['depth' => $depth + 1, 'event' => $nextEvent, 'status' => 'skipped', 'reason' => 'cycle_detected'];
                        continue;
                    }
                    $nextPath = $pathEvents;
                    $nextPath[$nextEvent] = true;
                    $queue[] = [
                        'event' => $nextEvent,
                        'depth' => $depth + 1,
                        'path_events' => $nextPath,
                        'event_hits' => $eventHits,
                    ];
                }
            }
            $trigger_simulation = [
                'start_event' => $startEvent,
                'depth_limit' => $depthLimit,
                'context_json' => $ctxRaw,
                'steps' => $steps,
            ];
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['trigger_simulation_last'] = $trigger_simulation;
            }
            $triggers_flash = ['ok' => true, 'msg' => 'Simulación completada (dry-run).'];
        }
    }

    if ($action === 'run_signals_now' || $action === 'run_cron_now') {
        try {
            $automationEnabled = ((string) app_env('AUTOMATION_ENABLED', '1')) === '1';
            if (!$automationEnabled) {
                $triggers_flash = ['ok' => false, 'msg' => 'AUTOMATION_ENABLED=0. Activa señales cron para ejecutar este ciclo.'];
            } else {
                $engine = new \App\Automation\AutomationEngine($pdo);
                $run = $engine->runCycle();
                $signals = (int) ($run['signals'] ?? 0);
                $emitted = (int) ($run['emitted'] ?? 0);
                $triggers_flash = ['ok' => true, 'msg' => "Señales cron ejecutadas. Detectadas {$signals} · emitidas {$emitted}."];
            }
        } catch (Throwable $e) {
            $triggers_flash = ['ok' => false, 'msg' => 'Error al ejecutar señales cron: ' . $e->getMessage()];
        }
    }

    if ($action === 'run_inactivity_now') {
        try {
            $inactivityEnabled = ((string) app_env('INACTIVITY_RISK_ENABLED', '1')) === '1';
            if (!$inactivityEnabled) {
                $triggers_flash = ['ok' => false, 'msg' => 'INACTIVITY_RISK_ENABLED=0. Activa riesgo de inactividad para ejecutar este ciclo.'];
            } elseif (!class_exists(\App\Insights\InactivityRiskService::class)) {
                $triggers_flash = ['ok' => false, 'msg' => 'El servicio de riesgo de inactividad no está disponible.'];
            } else {
                $riskRun = (new \App\Insights\InactivityRiskService($pdo))->runCycle();
                $riskProcessed = (int) ($riskRun['processed'] ?? 0);
                $riskEmitted = (int) ($riskRun['emitted'] ?? 0);
                $riskClients = (int) ($riskRun['clients'] ?? 0);
                $riskProspects = (int) ($riskRun['prospects'] ?? 0);
                $triggers_flash = ['ok' => true, 'msg' => "Riesgo de inactividad ejecutado. Procesados {$riskProcessed} ({$riskClients} clientes / {$riskProspects} leads) · emitidos {$riskEmitted}."];
            }
        } catch (Throwable $e) {
            $triggers_flash = ['ok' => false, 'msg' => 'Error al ejecutar riesgo de inactividad: ' . $e->getMessage()];
        }
    }

    if ($action === 'save_trigger') {
        $id = (int) ($_POST['trigger_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $event = strtolower(trim((string) ($_POST['event'] ?? '')));
        $triggerAction = strtolower(trim((string) ($_POST['action'] ?? '')));
        $priority = max(1, min(999, (int) ($_POST['priority'] ?? 10)));

        $conditionField = trim((string) ($_POST['condition_field'] ?? ''));
        $conditionOperator = strtolower(trim((string) ($_POST['condition_operator'] ?? 'eq')));
        $conditionValue = trim((string) ($_POST['condition_value'] ?? ''));

        $existing = $id > 0 ? trigger_fetch_one($pdo, $id) : null;
        if ($id > 0 && !$existing) {
            $triggers_flash = ['ok' => false, 'msg' => 'El trigger no existe.'];
        } elseif ($name === '') {
            $triggers_flash = ['ok' => false, 'msg' => 'El nombre es obligatorio.'];
        } elseif (!isset($eventOptions[$event])) {
            $triggers_flash = ['ok' => false, 'msg' => 'El evento no es válido.'];
        } elseif (!isset($actionOptions[$triggerAction])) {
            $triggers_flash = ['ok' => false, 'msg' => 'La acción no es válida.'];
        } else {
            $condition = [];
            if ($conditionField !== '' || $conditionValue !== '' || in_array($conditionOperator, ['empty', 'not_empty'], true)) {
                if ($conditionField === '') {
                    $triggers_flash = ['ok' => false, 'msg' => 'Para la condición debes informar campo.'];
                } else {
                    if (!isset($conditionOperatorOptions[$conditionOperator])) {
                        $conditionOperator = 'eq';
                    }
                    if (!in_array($conditionOperator, ['empty', 'not_empty'], true) && $conditionValue === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'Para este operador debes informar valor.'];
                    }
                    $condition = [
                        'field' => $conditionField,
                        'operator' => $conditionOperator,
                        'value' => $conditionValue,
                    ];
                }
            }

            if ($triggers_flash === null) {
                $actionParams = [];
                if ($triggerAction === 'create_task') {
                    $taskTitle = trim((string) ($_POST['task_title'] ?? ''));
                    $taskDescription = trim((string) ($_POST['task_description'] ?? ''));
                    $taskStatus = strtolower(trim((string) ($_POST['task_status'] ?? 'por_hacer')));
                    $taskPriority = strtolower(trim((string) ($_POST['task_priority'] ?? 'media')));
                    $taskDueAt = trim((string) ($_POST['task_due_at'] ?? ''));
                    if ($taskTitle === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'La acción "Crear tarea" requiere título.'];
                    } else {
                        if (!in_array($taskStatus, ['por_hacer', 'en_progreso', 'review', 'realizada'], true)) {
                            $taskStatus = 'por_hacer';
                        }
                        if (!in_array($taskPriority, ['baja', 'media', 'alta'], true)) {
                            $taskPriority = 'media';
                        }
                        $actionParams = [
                            'title' => $taskTitle,
                            'description' => $taskDescription,
                            'status' => $taskStatus,
                            'priority' => $taskPriority,
                        ];
                        if ($taskDueAt !== '') {
                            try {
                                $actionParams['due_at'] = (new DateTime($taskDueAt))->format('Y-m-d H:i:s');
                            } catch (Throwable $e) {
                                // Ignorar formato inválido
                            }
                        }
                    }
                } elseif ($triggerAction === 'send_notification') {
                    $notifMessage = trim((string) ($_POST['notif_message'] ?? ''));
                    $notifType = strtolower(trim((string) ($_POST['notif_type'] ?? 'info')));
                    $notifHref = trim((string) ($_POST['notif_href'] ?? ''));
                    $notifUserIdRaw = trim((string) ($_POST['notif_user_id'] ?? ''));
                    if ($notifMessage === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'La acción "Enviar notificación" requiere mensaje.'];
                    } else {
                        if (!in_array($notifType, ['info', 'warning', 'success', 'error'], true)) {
                            $notifType = 'info';
                        }
                        $actionParams = [
                            'message' => $notifMessage,
                            'type' => $notifType,
                        ];
                        if ($notifHref !== '') {
                            $actionParams['href'] = $notifHref;
                        }
                        if ($notifUserIdRaw !== '' && is_numeric($notifUserIdRaw)) {
                            $actionParams['user_id'] = max(0, (int) $notifUserIdRaw);
                        }
                    }
                } elseif ($triggerAction === 'fire_webhook') {
                    $webhookEvent = strtolower(trim((string) ($_POST['webhook_event'] ?? '')));
                    if ($webhookEvent === '') {
                        $webhookEvent = 'trigger.' . $event;
                    }
                    $actionParams = ['event' => $webhookEvent];
                } elseif ($triggerAction === 'update_client_stage') {
                    $targetStage = strtolower(trim((string) ($_POST['client_stage'] ?? '')));
                    if ($targetStage === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'Debes indicar etapa destino.'];
                    } else {
                        $actionParams = ['lifecycle_stage' => $targetStage];
                    }
                } elseif ($triggerAction === 'assign_client_tag') {
                    $tagName = trim((string) ($_POST['client_tag_name'] ?? ''));
                    $tagColor = strtoupper(trim((string) ($_POST['client_tag_color'] ?? '#3B82F6')));
                    if ($tagName === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'Debes indicar el nombre de etiqueta.'];
                    } else {
                        if (!preg_match('/^#[0-9A-F]{6}$/', $tagColor)) {
                            $tagColor = '#3B82F6';
                        }
                        $actionParams = ['tag_name' => $tagName, 'tag_color' => $tagColor];
                    }
                } elseif ($triggerAction === 'create_client_note') {
                    $noteContent = trim((string) ($_POST['client_note_content'] ?? ''));
                    $noteUserIdRaw = trim((string) ($_POST['client_note_user_id'] ?? ''));
                    if ($noteContent === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'Debes indicar contenido de nota.'];
                    } else {
                        $actionParams = ['note' => $noteContent];
                        if ($noteUserIdRaw !== '' && is_numeric($noteUserIdRaw)) {
                            $actionParams['user_id'] = max(0, (int) $noteUserIdRaw);
                        }
                    }
                } elseif ($triggerAction === 'emit_event') {
                    $emitEventName = strtolower(trim((string) ($_POST['emit_event_name'] ?? '')));
                    if ($emitEventName === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'Debes indicar el evento a emitir.'];
                    } elseif (!preg_match('/^[a-z0-9._-]+$/', $emitEventName)) {
                        $triggers_flash = ['ok' => false, 'msg' => 'El evento encadenado contiene caracteres no válidos.'];
                    } elseif (trigger_will_create_cycle($pdo, $event, $emitEventName, $id)) {
                        $triggers_flash = ['ok' => false, 'msg' => 'Este encadenamiento crea un ciclo de eventos. Ajusta el flujo para mantener un DAG sin bucles.'];
                    } else {
                        $actionParams = ['event' => $emitEventName];
                    }
                } elseif ($triggerAction === 'ticket_set_status') {
                    $ticketStatus = strtolower(trim((string) ($_POST['ticket_status_target'] ?? 'answered_staff')));
                    if (!in_array($ticketStatus, ['open', 'answered_customer', 'answered_staff', 'closed'], true)) {
                        $ticketStatus = 'answered_staff';
                    }
                    $actionParams = ['status' => $ticketStatus];
                } elseif ($triggerAction === 'prospect_set_status') {
                    $prospectStatus = strtolower(trim((string) ($_POST['prospect_status_target'] ?? 'contactado')));
                    if ($prospectStatus === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'Debes indicar estado destino del lead.'];
                    } else {
                        $actionParams = ['status' => $prospectStatus];
                    }
                } elseif ($triggerAction === 'email_send_smtp') {
                    $emailTo = trim((string) ($_POST['smtp_to'] ?? ''));
                    $emailSubject = trim((string) ($_POST['smtp_subject'] ?? ''));
                    $emailBody = trim((string) ($_POST['smtp_body'] ?? ''));
                    if ($emailTo === '' || $emailSubject === '' || $emailBody === '') {
                        $triggers_flash = ['ok' => false, 'msg' => 'La acción SMTP requiere destinatario, asunto y mensaje.'];
                    } else {
                        $actionParams = [
                            'to' => $emailTo,
                            'subject' => $emailSubject,
                            'body' => $emailBody,
                        ];
                    }
                } elseif ($triggerAction === 'run_escalation') {
                    $stepsRaw = trigger_safe_json_decode((string) ($_POST['escalation_steps_json'] ?? ''));
                    $actionParams = ['steps' => trigger_normalize_escalation_steps($stepsRaw)];
                    $escalationError = trigger_validate_escalation_steps($pdo, $event, (array) ($actionParams['steps'] ?? []), $id);
                    if (is_string($escalationError) && $escalationError !== '') {
                        $triggers_flash = ['ok' => false, 'msg' => $escalationError];
                    }
                }

                if ($triggers_flash === null) {
                    $conditionJson = $condition === [] ? null : trigger_safe_json_encode($condition);
                    $actionParamsJson = $actionParams === [] ? null : trigger_safe_json_encode($actionParams);

                    if ($id > 0) {
                        $stmt = $pdo->prepare("
                            UPDATE core_triggers
                            SET name = :name,
                                event = :event,
                                condition_json = :condition_json,
                                action = :action,
                                action_params_json = :action_params_json,
                                priority = :priority
                            WHERE id = :id
                            LIMIT 1
                        ");
                        $stmt->execute([
                            ':id' => $id,
                            ':name' => $name,
                            ':event' => $event,
                            ':condition_json' => $conditionJson,
                            ':action' => $triggerAction,
                            ':action_params_json' => $actionParamsJson,
                            ':priority' => $priority,
                        ]);
                        $triggers_flash = ['ok' => true, 'msg' => 'Trigger actualizado.'];
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
                            VALUES (:name, :event, :condition_json, :action, :action_params_json, :priority, 0, 1)
                        ");
                        $stmt->execute([
                            ':name' => $name,
                            ':event' => $event,
                            ':condition_json' => $conditionJson,
                            ':action' => $triggerAction,
                            ':action_params_json' => $actionParamsJson,
                            ':priority' => $priority,
                        ]);
                        $triggers_flash = ['ok' => true, 'msg' => 'Trigger creado.'];
                    }
                }
            }
        }
    }

    if ($action === 'save_visual_trigger') {
        $id = (int) ($_POST['trigger_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $priority = max(1, min(999, (int) ($_POST['priority'] ?? 10)));
        $graphRaw = trim((string) ($_POST['visual_graph_json'] ?? ''));
        if ($name === '') {
            $triggers_flash = ['ok' => false, 'msg' => 'El nombre es obligatorio.'];
        } else {
            $graph = trigger_safe_json_decode($graphRaw);
            if (!is_array($graph) || $graph === []) {
                $decodedAlt = json_decode(htmlspecialchars_decode($graphRaw, ENT_QUOTES), true);
                if (is_array($decodedAlt)) {
                    $graph = $decodedAlt;
                }
            }
            $nodes = [];
            if (isset($graph['drawflow']) && is_array($graph['drawflow'])) {
                foreach ($graph['drawflow'] as $moduleGraph) {
                    if (isset($moduleGraph['data']) && is_array($moduleGraph['data'])) {
                        foreach ($moduleGraph['data'] as $n) {
                            if (is_array($n)) {
                                $nodes[] = $n;
                            }
                        }
                    }
                }
            } elseif (isset($graph['data']) && is_array($graph['data'])) {
                foreach ($graph['data'] as $n) {
                    if (is_array($n)) {
                        $nodes[] = $n;
                    }
                }
            }
            $triggerNode = null;
            $conditionNode = null;
            $actionNode = null;
            $nodesById = [];
            foreach ($nodes as $node) {
                if (!is_array($node)) {
                    continue;
                }
                $nodeId = (string) ($node['id'] ?? '');
                if ($nodeId !== '') {
                    $nodesById[$nodeId] = $node;
                }
                $class = strtolower(trim((string) ($node['class'] ?? '')));
                $nameNode = strtolower(trim((string) ($node['name'] ?? '')));
                $isTrigger = ($class === 'trigger' || $nameNode === 'trigger' || strpos($class, 'trigger') !== false || strpos($nameNode, 'trigger') !== false);
                $isCondition = ($class === 'condition' || $nameNode === 'condition' || strpos($class, 'condition') !== false || strpos($nameNode, 'condition') !== false || strpos($class, 'condicion') !== false || strpos($nameNode, 'condicion') !== false);
                $isAction = ($class === 'action' || $nameNode === 'action' || strpos($class, 'action') !== false || strpos($nameNode, 'action') !== false || strpos($class, 'accion') !== false || strpos($nameNode, 'accion') !== false);
                $dataNode = is_array($node['data'] ?? null) ? $node['data'] : [];
                if (!$isTrigger && isset($dataNode['event'])) {
                    $isTrigger = true;
                }
                if (!$isAction && isset($dataNode['action'])) {
                    $isAction = true;
                }
                if ($isTrigger && $triggerNode === null) {
                    $triggerNode = $node;
                } elseif ($isCondition && $conditionNode === null) {
                    $conditionNode = $node;
                } elseif ($isAction && $actionNode === null) {
                    $actionNode = $node;
                }
            }
            if ((!is_array($triggerNode) || !is_array($actionNode)) && $id > 0) {
                $existing = trigger_fetch_one($pdo, $id);
                if (is_array($existing)) {
                    $existingEvent = strtolower(trim((string) ($existing['event'] ?? '')));
                    $existingAction = strtolower(trim((string) ($existing['action'] ?? '')));
                    $existingCondition = trigger_extract_simple_condition(trigger_safe_json_decode((string) ($existing['condition_json'] ?? '')));
                    $existingActionParams = trigger_safe_json_decode((string) ($existing['action_params_json'] ?? ''));
                    if ($existingEvent !== '' && $existingAction !== '') {
                        $triggerNode = ['data' => ['event' => $existingEvent], 'class' => 'trigger', 'name' => 'trigger'];
                        $actionNode = ['data' => ['action' => $existingAction, 'params_json' => trigger_safe_json_encode(is_array($existingActionParams) ? $existingActionParams : [])], 'class' => 'action', 'name' => 'action'];
                        if (is_array($existingCondition)) {
                            $conditionNode = ['data' => [
                                'field' => (string) ($existingCondition['field'] ?? ''),
                                'operator' => (string) ($existingCondition['operator'] ?? 'eq'),
                                'value' => (string) ($existingCondition['value'] ?? ''),
                            ], 'class' => 'condition', 'name' => 'condition'];
                        }
                    }
                }
            }
            if (!is_array($triggerNode) || !is_array($actionNode)) {
                $triggers_flash = ['ok' => false, 'msg' => 'El flujo visual requiere Trigger y Acción.'];
            } else {
                // Si hay conexiones válidas, priorizar el camino Trigger -> (Condition?) -> Action.
                $walkNextNode = static function (array $node) use ($nodesById): ?array {
                    $outputs = is_array($node['outputs'] ?? null) ? $node['outputs'] : [];
                    foreach ($outputs as $output) {
                        $connections = is_array($output['connections'] ?? null) ? $output['connections'] : [];
                        foreach ($connections as $conn) {
                            $targetId = (string) ($conn['node'] ?? '');
                            if ($targetId !== '' && isset($nodesById[$targetId]) && is_array($nodesById[$targetId])) {
                                return $nodesById[$targetId];
                            }
                        }
                    }
                    return null;
                };
                $firstHop = $walkNextNode($triggerNode);
                if (is_array($firstHop)) {
                    $firstClass = strtolower(trim((string) ($firstHop['class'] ?? '')));
                    if ($firstClass === 'condition') {
                        $conditionNode = $firstHop;
                        $secondHop = $walkNextNode($firstHop);
                        if (is_array($secondHop) && strtolower(trim((string) ($secondHop['class'] ?? ''))) === 'action') {
                            $actionNode = $secondHop;
                        }
                    } elseif ($firstClass === 'action') {
                        $actionNode = $firstHop;
                        $conditionNode = null;
                    }
                }

                $triggerData = is_array($triggerNode['data'] ?? null) ? $triggerNode['data'] : [];
                $conditionData = is_array($conditionNode['data'] ?? null) ? $conditionNode['data'] : [];
                $actionData = is_array($actionNode['data'] ?? null) ? $actionNode['data'] : [];

                $event = strtolower(trim((string) ($triggerData['event'] ?? '')));
                $triggerAction = strtolower(trim((string) ($actionData['action'] ?? '')));
                if (!isset($eventOptions[$event])) {
                    $triggers_flash = ['ok' => false, 'msg' => 'Evento inválido en Trigger.'];
                } elseif (!isset($actionOptions[$triggerAction])) {
                    $triggers_flash = ['ok' => false, 'msg' => 'Acción inválida en Acción.'];
                } else {
                    $condition = [];
                    $conditionField = trim((string) ($conditionData['field'] ?? ''));
                    $conditionOperator = strtolower(trim((string) ($conditionData['operator'] ?? 'eq')));
                    $conditionValue = trim((string) ($conditionData['value'] ?? ''));
                    if ($conditionField !== '' || $conditionValue !== '' || in_array($conditionOperator, ['empty', 'not_empty'], true)) {
                        if ($conditionField === '') {
                            $triggers_flash = ['ok' => false, 'msg' => 'La condición visual requiere campo.'];
                        } else {
                            if (!isset($conditionOperatorOptions[$conditionOperator])) {
                                $conditionOperator = 'eq';
                            }
                            if (!in_array($conditionOperator, ['empty', 'not_empty'], true) && $conditionValue === '') {
                                $triggers_flash = ['ok' => false, 'msg' => 'La condición visual requiere valor.'];
                            } else {
                                $condition = [
                                    'field' => $conditionField,
                                    'operator' => $conditionOperator,
                                    'value' => $conditionValue,
                                ];
                            }
                        }
                    }
                    if ($triggers_flash === null) {
                        $actionParams = [];
                        $actionParamsRaw = trim((string) ($actionData['params_json'] ?? ''));
                        if ($actionParamsRaw !== '') {
                            $actionParams = trigger_safe_json_decode($actionParamsRaw);
                        }
                        $actionParams = is_array($actionParams) ? $actionParams : [];
                        if ($actionParams === []) {
                            if ($triggerAction === 'send_notification') {
                                $message = trim((string) ($actionData['message'] ?? ''));
                                $type = strtolower(trim((string) ($actionData['type'] ?? 'info')));
                                $href = trim((string) ($actionData['href'] ?? ''));
                                $userId = (int) ($actionData['user_id'] ?? 0);
                                if ($message !== '') {
                                    $actionParams['message'] = $message;
                                }
                                if ($type !== '') {
                                    $actionParams['type'] = $type;
                                }
                                if ($href !== '') {
                                    $actionParams['href'] = $href;
                                }
                                if ($userId > 0) {
                                    $actionParams['user_id'] = $userId;
                                }
                            } elseif ($triggerAction === 'create_task') {
                                $title = trim((string) ($actionData['title'] ?? ''));
                                $description = trim((string) ($actionData['description'] ?? ''));
                                $status = strtolower(trim((string) ($actionData['status'] ?? 'por_hacer')));
                                $priorityV = strtolower(trim((string) ($actionData['priority'] ?? 'media')));
                                $dueAt = trim((string) ($actionData['due_at'] ?? ''));
                                if ($title !== '') {
                                    $actionParams['title'] = $title;
                                }
                                if ($description !== '') {
                                    $actionParams['description'] = $description;
                                }
                                if ($status !== '') {
                                    $actionParams['status'] = $status;
                                }
                                if ($priorityV !== '') {
                                    $actionParams['priority'] = $priorityV;
                                }
                                if ($dueAt !== '') {
                                    $actionParams['due_at'] = $dueAt;
                                }
                            } elseif ($triggerAction === 'emit_event') {
                                $emitEvent = strtolower(trim((string) ($actionData['event'] ?? '')));
                                if ($emitEvent !== '') {
                                    $actionParams['event'] = $emitEvent;
                                }
                            } elseif ($triggerAction === 'assign_client_tag') {
                                $tagName = trim((string) ($actionData['tag_name'] ?? ''));
                                $tagColor = trim((string) ($actionData['tag_color'] ?? ''));
                                if ($tagName !== '') {
                                    $actionParams['tag_name'] = $tagName;
                                }
                                if ($tagColor !== '') {
                                    $actionParams['tag_color'] = $tagColor;
                                }
                            } elseif ($triggerAction === 'ticket_set_status') {
                                $status = strtolower(trim((string) ($actionData['status'] ?? '')));
                                if ($status !== '') {
                                    $actionParams['status'] = $status;
                                }
                            } elseif ($triggerAction === 'prospect_set_status') {
                                $status = strtolower(trim((string) ($actionData['status'] ?? '')));
                                if ($status !== '') {
                                    $actionParams['status'] = $status;
                                }
                            } elseif ($triggerAction === 'update_client_stage') {
                                $stage = strtolower(trim((string) ($actionData['stage'] ?? '')));
                                if ($stage !== '') {
                                    $actionParams['lifecycle_stage'] = $stage;
                                }
                            } elseif ($triggerAction === 'create_client_note') {
                                $content = trim((string) ($actionData['content'] ?? ''));
                                $category = trim((string) ($actionData['category'] ?? 'general'));
                                if ($content !== '') {
                                    $actionParams['note'] = $content;
                                }
                                if ($category !== '') {
                                    $actionParams['category'] = $category;
                                }
                            } elseif ($triggerAction === 'fire_webhook') {
                                $eventName = strtolower(trim((string) ($actionData['event'] ?? '')));
                                $url = trim((string) ($actionData['url'] ?? ''));
                                if ($eventName !== '') {
                                    $actionParams['event'] = $eventName;
                                }
                                if ($url !== '') {
                                    $actionParams['url'] = $url;
                                }
                            } elseif ($triggerAction === 'email_send_smtp') {
                                $to = trim((string) ($actionData['to'] ?? ''));
                                $subject = trim((string) ($actionData['subject'] ?? ''));
                                $body = trim((string) ($actionData['body'] ?? ''));
                                $isHtml = (int) ($actionData['is_html'] ?? 0);
                                if ($to !== '') {
                                    $actionParams['to'] = $to;
                                }
                                if ($subject !== '') {
                                    $actionParams['subject'] = $subject;
                                }
                                if ($body !== '') {
                                    $actionParams['body'] = $body;
                                }
                                $actionParams['is_html'] = $isHtml === 1 ? 1 : 0;
                            } elseif ($triggerAction === 'run_escalation') {
                                $stepsRaw = $actionData['steps'] ?? [];
                                if (is_string($stepsRaw) && trim($stepsRaw) !== '') {
                                    $decodedSteps = trigger_safe_json_decode($stepsRaw);
                                    if ($decodedSteps !== []) {
                                        $stepsRaw = $decodedSteps;
                                    }
                                }
                                $actionParams['steps'] = trigger_normalize_escalation_steps($stepsRaw);
                            }
                        }
                        $actionParams = trigger_normalize_placeholders($actionParams);
                        if ($triggerAction === 'create_task' && trim((string) ($actionParams['title'] ?? '')) === '') {
                            $triggers_flash = ['ok' => false, 'msg' => 'create_task requiere `title` en params JSON.'];
                        } elseif ($triggerAction === 'send_notification' && trim((string) ($actionParams['message'] ?? '')) === '') {
                            $triggers_flash = ['ok' => false, 'msg' => 'send_notification requiere `message` en params JSON.'];
                        } elseif ($triggerAction === 'emit_event') {
                            $emitEventName = strtolower(trim((string) ($actionParams['event'] ?? '')));
                            if ($emitEventName === '' || !preg_match('/^[a-z0-9._-]+$/', $emitEventName)) {
                                $triggers_flash = ['ok' => false, 'msg' => 'emit_event requiere `event` válido en params JSON.'];
                            } elseif (trigger_will_create_cycle($pdo, $event, $emitEventName, 0)) {
                                $triggers_flash = ['ok' => false, 'msg' => 'Este encadenamiento crea un ciclo de eventos.'];
                            }
                        } elseif ($triggerAction === 'ticket_set_status' && trim((string) ($actionParams['status'] ?? '')) === '') {
                            $triggers_flash = ['ok' => false, 'msg' => 'ticket_set_status requiere `status`.'];
                        } elseif ($triggerAction === 'prospect_set_status' && trim((string) ($actionParams['status'] ?? '')) === '') {
                            $triggers_flash = ['ok' => false, 'msg' => 'prospect_set_status requiere `status`.'];
                        } elseif ($triggerAction === 'update_client_stage' && trim((string) ($actionParams['lifecycle_stage'] ?? $actionParams['stage'] ?? '')) === '') {
                            $triggers_flash = ['ok' => false, 'msg' => 'update_client_stage requiere `lifecycle_stage`.'];
                        } elseif ($triggerAction === 'create_client_note' && trim((string) ($actionParams['note'] ?? $actionParams['content'] ?? '')) === '') {
                            $triggers_flash = ['ok' => false, 'msg' => 'create_client_note requiere `note`.'];
                        } elseif ($triggerAction === 'fire_webhook' && trim((string) ($actionParams['event'] ?? '')) === '') {
                            $triggers_flash = ['ok' => false, 'msg' => 'fire_webhook requiere `event`.'];
                        } elseif ($triggerAction === 'email_send_smtp'
                            && (trim((string) ($actionParams['to'] ?? '')) === ''
                            || trim((string) ($actionParams['subject'] ?? '')) === ''
                            || trim((string) ($actionParams['body'] ?? '')) === '')
                        ) {
                            $triggers_flash = ['ok' => false, 'msg' => 'email_send_smtp requiere `to`, `subject` y `body`.'];
                        } elseif ($triggerAction === 'run_escalation') {
                            $actionParams['steps'] = trigger_normalize_escalation_steps($actionParams['steps'] ?? []);
                            $escalationError = trigger_validate_escalation_steps($pdo, $event, (array) ($actionParams['steps'] ?? []), $id);
                            if (is_string($escalationError) && $escalationError !== '') {
                                $triggers_flash = ['ok' => false, 'msg' => $escalationError];
                            }
                        }
                        if ($triggers_flash === null) {
                            $conditionJson = $condition === [] ? null : trigger_safe_json_encode($condition);
                            $actionParams['_visual_graph'] = $graph;
                            $actionParamsJson = $actionParams === [] ? null : trigger_safe_json_encode($actionParams);
                            if ($id > 0) {
                                $stmt = $pdo->prepare("
                                    UPDATE core_triggers
                                    SET name = :name,
                                        event = :event,
                                        condition_json = :condition_json,
                                        action = :action,
                                        action_params_json = :action_params_json,
                                        priority = :priority
                                    WHERE id = :id
                                    LIMIT 1
                                ");
                                $stmt->execute([
                                    ':id' => $id,
                                    ':name' => $name,
                                    ':event' => $event,
                                    ':condition_json' => $conditionJson,
                                    ':action' => $triggerAction,
                                    ':action_params_json' => $actionParamsJson,
                                    ':priority' => $priority,
                                ]);
                                $triggers_flash = ['ok' => true, 'msg' => 'Trigger visual actualizado.'];
                            } else {
                                $stmt = $pdo->prepare("
                                    INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
                                    VALUES (:name, :event, :condition_json, :action, :action_params_json, :priority, 0, 1)
                                ");
                                $stmt->execute([
                                    ':name' => $name,
                                    ':event' => $event,
                                    ':condition_json' => $conditionJson,
                                    ':action' => $triggerAction,
                                    ':action_params_json' => $actionParamsJson,
                                    ':priority' => $priority,
                                ]);
                                $triggers_flash = ['ok' => true, 'msg' => 'Trigger visual creado.'];
                            }
                        }
                    }
                }
            }
        }
    }

    if ($action === 'install_presets') {
        $presets = [
            [
                'name' => 'Preset - Empresa sin representante',
                'event' => 'after_client_create',
                'condition' => ['client_type' => 'empresa', 'representative_count' => 0],
                'action' => 'send_notification',
                'params' => ['message' => 'Revisar representantes de empresa {name}', 'type' => 'warning', 'href' => 'router.php?view=clientes&modo=detalle&id={id}'],
                'priority' => 10,
            ],
            [
                'name' => 'Preset - Datos de contacto incompletos',
                'event' => 'after_client_create',
                'condition' => ['field' => 'email', 'operator' => 'empty', 'value' => ''],
                'action' => 'create_task',
                'params' => ['title' => 'Completar email del cliente {name}', 'description' => 'Cliente sin email al alta', 'status' => 'por_hacer', 'priority' => 'alta'],
                'priority' => 20,
            ],
            [
                'name' => 'Preset - Notificar alta empresa',
                'event' => 'after_client_create',
                'condition' => ['field' => 'client_type', 'operator' => 'eq', 'value' => 'empresa'],
                'action' => 'send_notification',
                'params' => ['message' => 'Nueva empresa registrada: {name}', 'type' => 'info'],
                'priority' => 30,
            ],
            [
                'name' => 'Preset - Notificar alta persona',
                'event' => 'after_client_create',
                'condition' => ['field' => 'client_type', 'operator' => 'eq', 'value' => 'persona'],
                'action' => 'send_notification',
                'params' => ['message' => 'Nuevo cliente persona: {name}', 'type' => 'info'],
                'priority' => 40,
            ],
            [
                'name' => 'Preset - Tarea post conversión prospecto',
                'event' => 'on_prospect_converted',
                'condition' => [],
                'action' => 'create_task',
                'params' => ['title' => 'Seguimiento post-conversión: {client.name}', 'description' => 'Prospecto convertido: {prospect.name}', 'status' => 'por_hacer', 'priority' => 'media'],
                'priority' => 50,
            ],
            [
                'name' => 'Preset - Notificar conversión prospecto',
                'event' => 'on_prospect_converted',
                'condition' => [],
                'action' => 'send_notification',
                'params' => ['message' => 'Prospecto convertido: {prospect.name} -> {client.name}', 'type' => 'success', 'href' => 'admin.php?view=clientes&modo=detalle&id={client.id}'],
                'priority' => 60,
            ],
            [
                'name' => 'Preset - Webhook conversión prospecto',
                'event' => 'on_prospect_converted',
                'condition' => [],
                'action' => 'fire_webhook',
                'params' => ['event' => 'trigger.prospect_converted'],
                'priority' => 70,
            ],
            [
                'name' => 'Preset - Notificar tarea completada',
                'event' => 'on_task_completed',
                'condition' => [],
                'action' => 'send_notification',
                'params' => ['message' => 'Tarea completada: {title}', 'type' => 'success', 'href' => 'admin.php?view=tareas'],
                'priority' => 80,
            ],
            [
                'name' => 'Preset - Webhook tarea completada',
                'event' => 'on_task_completed',
                'condition' => [],
                'action' => 'fire_webhook',
                'params' => ['event' => 'trigger.task_completed'],
                'priority' => 90,
            ],
            [
                'name' => 'Preset - Crear follow-up tras tarea realizada',
                'event' => 'on_task_completed',
                'condition' => [],
                'action' => 'create_task',
                'params' => ['title' => 'Follow-up de tarea: {title}', 'description' => 'Seguimiento automático post-completado', 'status' => 'por_hacer', 'priority' => 'baja'],
                'priority' => 100,
            ],
            [
                'name' => 'Preset - Ticket SEO mover lead',
                'event' => 'ticket.created',
                'condition' => ['field' => 'ticket_message', 'operator' => 'contains', 'value' => 'seo'],
                'action' => 'prospect_set_status',
                'params' => ['status' => 'contactado'],
                'priority' => 120,
            ],
            [
                'name' => 'Preset - Ticket SEO tarea comercial',
                'event' => 'ticket.created',
                'condition' => ['field' => 'ticket_message', 'operator' => 'contains', 'value' => 'seo'],
                'action' => 'create_task',
                'params' => ['title' => 'Lead caliente desde ticket #{ticket_id}', 'description' => 'Solicita presupuesto SEO. Revisar y contactar en <24h.', 'status' => 'por_hacer', 'priority' => 'alta'],
                'priority' => 130,
            ],
            [
                'name' => 'Preset - Ticket presupuesto mover lead',
                'event' => 'ticket.created',
                'condition' => ['field' => 'ticket_message', 'operator' => 'contains', 'value' => 'presupuesto'],
                'action' => 'prospect_set_status',
                'params' => ['status' => 'contactado'],
                'priority' => 140,
            ],
            [
                'name' => 'Preset - Ticket presupuesto tarea comercial',
                'event' => 'ticket.created',
                'condition' => ['field' => 'ticket_message', 'operator' => 'contains', 'value' => 'presupuesto'],
                'action' => 'create_task',
                'params' => ['title' => 'Lead caliente desde ticket #{ticket_id}', 'description' => 'Solicita presupuesto. Revisar y contactar en <24h.', 'status' => 'por_hacer', 'priority' => 'alta'],
                'priority' => 150,
            ],
            [
                'name' => 'Preset - Cliente empresa a etapa activa',
                'event' => 'after_client_create',
                'condition' => ['field' => 'client_type', 'operator' => 'eq', 'value' => 'empresa'],
                'action' => 'update_client_stage',
                'params' => ['stage' => 'cliente_activo'],
                'priority' => 160,
            ],
            [
                'name' => 'Preset - Nota automática alta cliente',
                'event' => 'after_client_create',
                'condition' => [],
                'action' => 'create_client_note',
                'params' => ['content' => 'Alta registrada automáticamente: {name} ({email})', 'category' => 'automatizacion'],
                'priority' => 170,
            ],
            [
                'name' => 'Preset - Ticket cliente respondió pasar a open',
                'event' => 'ticket.customer_replied',
                'condition' => [],
                'action' => 'ticket_set_status',
                'params' => ['status' => 'open'],
                'priority' => 180,
            ],
            [
                'name' => 'Preset - Inactividad cliente playbook recuperación',
                'event' => 'on_client_inactivity_risk',
                'condition' => ['field' => 'risk_level', 'operator' => 'eq', 'value' => 'high'],
                'action' => 'run_escalation',
                'params' => [
                    'steps' => [
                        [
                            'action' => 'refresh_client_health',
                            'delay_minutes' => 0,
                            'params' => ['client_id' => '{client_id}'],
                        ],
                        [
                            'action' => 'send_notification',
                            'delay_minutes' => 0,
                            'params' => [
                                'type' => 'warning',
                                'message' => 'Cliente con riesgo de inactividad ({risk_level}) {days_inactive}d: {client_name}',
                                'href' => 'router.php?view=clientes&modo=detalle&id={client_id}',
                                'user_id' => '{assigned_user_id}',
                                'skip_push' => 1,
                            ],
                        ],
                        [
                            'action' => 'create_task',
                            'delay_minutes' => 240,
                            'params' => [
                                'title' => 'Reactivar cliente inactivo: {client_name}',
                                'description' => 'Cliente con riesgo {risk_level} y {days_inactive} días sin movimiento. Revisar recuperación.',
                                'status' => 'por_hacer',
                                'priority' => 'alta',
                                'client_id' => '{client_id}',
                                'created_by_user_id' => '{assigned_user_id}',
                            ],
                        ],
                    ],
                ],
                'priority' => 190,
            ],
            [
                'name' => 'Preset - Ticket creado enviar mail seguimiento',
                'event' => 'ticket.created',
                'condition' => [],
                'action' => 'email_send_smtp',
                'params' => [
                    'to' => '{ticket.client_email}',
                    'subject' => 'Hemos recibido tu ticket #{ticket_id}',
                    'body' => "Hola {ticket_client_name},\n\nHemos recibido tu solicitud \"{ticket_subject}\" y te responderemos en breve.",
                    'is_html' => 0,
                ],
                'priority' => 200,
            ],
            [
                'name' => 'Preset - Ticket nuevo playbook recepción',
                'event' => 'ticket.created',
                'condition' => [],
                'action' => 'run_escalation',
                'params' => [
                    'steps' => [
                        [
                            'action' => 'send_notification',
                            'delay_minutes' => 0,
                            'params' => [
                                'type' => 'info',
                                'message' => 'Ticket nuevo: {ticket_subject}',
                                'href' => 'router.php?view=tickets_view&id={ticket_id}',
                                'user_id' => '{created_by_user_id}',
                                'skip_push' => 1,
                            ],
                        ],
                        [
                            'action' => 'email_send_smtp',
                            'delay_minutes' => 0,
                            'params' => [
                                'to' => '{ticket_client_email}',
                                'subject' => 'Hemos recibido tu ticket #{ticket_id}',
                                'body' => "Hola {ticket_client_name},\n\nHemos recibido tu solicitud \"{ticket_subject}\" y nuestro equipo la está revisando.",
                                'is_html' => 0,
                            ],
                        ],
                        [
                            'action' => 'create_task',
                            'delay_minutes' => 45,
                            'params' => [
                                'title' => 'Revisar ticket nuevo #{ticket_id}: {ticket_subject}',
                                'description' => "Ticket entrante pendiente de primera acción.\nCliente: {ticket_client_name}\nCanal: {ticket_source}\nPrioridad: {ticket_priority}",
                                'status' => 'por_hacer',
                                'priority' => 'alta',
                                'client_id' => '{client_id}',
                                'created_by_user_id' => '{created_by_user_id}',
                            ],
                        ],
                    ],
                ],
                'priority' => 205,
            ],
            [
                'name' => 'Preset - Lead inactivo emitir evento encadenado',
                'event' => 'prospect.inactive_72h',
                'condition' => ['field' => 'prospect_status', 'operator' => 'ne', 'value' => 'convertido'],
                'action' => 'emit_event',
                'params' => ['event' => 'on_prospect_inactivity_risk'],
                'priority' => 210,
            ],
            [
                'name' => 'Preset - Webhook ticket staff replied',
                'event' => 'ticket.staff_replied',
                'condition' => [],
                'action' => 'fire_webhook',
                'params' => ['event' => 'trigger.ticket_staff_replied'],
                'priority' => 220,
            ],
            [
                'name' => 'Preset - Ticket cliente respondió playbook reacción',
                'event' => 'ticket.customer_replied',
                'condition' => [],
                'action' => 'run_escalation',
                'params' => [
                    'steps' => [
                        [
                            'action' => 'send_notification',
                            'delay_minutes' => 0,
                            'params' => [
                                'type' => 'warning',
                                'message' => 'Cliente respondió ticket #{ticket_id}: {ticket_subject}',
                                'href' => 'router.php?view=tickets_view&id={ticket_id}',
                                'user_id' => '{created_by_user_id}',
                                'skip_push' => 1,
                            ],
                        ],
                        [
                            'action' => 'send_push_notification',
                            'delay_minutes' => 20,
                            'params' => [
                                'title' => 'Ticket reactivado por cliente',
                                'body' => 'Sigue pendiente: {ticket_subject}',
                                'href' => 'router.php?view=tickets_view&id={ticket_id}',
                                'user_id' => '{created_by_user_id}',
                                'type' => 'warning',
                            ],
                        ],
                        [
                            'action' => 'create_task',
                            'delay_minutes' => 90,
                            'params' => [
                                'title' => 'Responder ticket #{ticket_id}: {ticket_subject}',
                                'description' => "El cliente ha vuelto a escribir y sigue esperando respuesta.\nCliente: {ticket_client_name}\nMensaje: {ticket_message}",
                                'status' => 'por_hacer',
                                'priority' => 'alta',
                                'client_id' => '{client_id}',
                                'created_by_user_id' => '{created_by_user_id}',
                            ],
                        ],
                    ],
                ],
                'priority' => 230,
            ],
            [
                'name' => 'Preset - Ticket staff respondió seguimiento de cierre',
                'event' => 'ticket.staff_replied',
                'condition' => [],
                'action' => 'run_escalation',
                'params' => [
                    'steps' => [
                        [
                            'action' => 'send_notification',
                            'delay_minutes' => 1440,
                            'params' => [
                                'type' => 'warning',
                                'message' => 'Ticket #{ticket_id} sigue a la espera tras tu respuesta: {ticket_subject}',
                                'href' => 'router.php?view=tickets_view&id={ticket_id}',
                                'user_id' => '{created_by_user_id}',
                                'skip_push' => 1,
                                '_refresh_entity' => 'ticket',
                                '_only_if_ticket_status_in' => ['answered_staff'],
                            ],
                        ],
                        [
                            'action' => 'create_task',
                            'delay_minutes' => 2880,
                            'params' => [
                                'title' => 'Cerrar o reactivar ticket #{ticket_id}: {ticket_subject}',
                                'description' => "Han pasado 48h desde la última respuesta del staff y el ticket sigue en espera.\nCliente: {ticket_client_name}\nEstado actual: {ticket_status}\nRevisar si procede cierre, recordatorio o nueva acción.",
                                'status' => 'por_hacer',
                                'priority' => 'media',
                                'client_id' => '{client_id}',
                                'created_by_user_id' => '{created_by_user_id}',
                                '_refresh_entity' => 'ticket',
                                '_only_if_ticket_status_in' => ['answered_staff'],
                            ],
                        ],
                    ],
                ],
                'priority' => 240,
            ],
        ];

        $created = 0;
        foreach ($presets as $preset) {
            $name = (string) ($preset['name'] ?? '');
            if ($name === '' || trigger_preset_exists($pdo, $name)) {
                continue;
            }
            $stmt = $pdo->prepare("
                INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
                VALUES (:name, :event, :condition_json, :action, :action_params_json, :priority, 0, 1)
            ");
            $stmt->execute([
                ':name' => $name,
                ':event' => (string) ($preset['event'] ?? 'after_client_create'),
                ':condition_json' => !empty($preset['condition']) ? trigger_safe_json_encode((array) $preset['condition']) : null,
                ':action' => (string) ($preset['action'] ?? 'send_notification'),
                ':action_params_json' => !empty($preset['params']) ? trigger_safe_json_encode((array) $preset['params']) : null,
                ':priority' => (int) ($preset['priority'] ?? 100),
            ]);
            $created++;
        }
        $triggers_flash = ['ok' => true, 'msg' => $created > 0 ? "Presets instalados: {$created}" : 'No se añadieron presets (ya existentes).'];
    }

    if ($action === 'toggle_trigger') {
        $id = (int) ($_POST['trigger_id'] ?? 0);
        $row = trigger_fetch_one($pdo, $id);
        if (!$row) {
            $triggers_flash = ['ok' => false, 'msg' => 'No se encontró el trigger.'];
        } else {
            $nextState = (int) ($row['is_active'] ?? 0) === 1 ? 0 : 1;
            $stmt = $pdo->prepare('UPDATE core_triggers SET is_active = :active WHERE id = :id LIMIT 1');
            $stmt->execute([
                ':active' => $nextState,
                ':id' => $id,
            ]);
            $triggers_flash = ['ok' => true, 'msg' => $nextState === 1 ? 'Trigger activado.' : 'Trigger desactivado.'];
        }
    }

    if ($action === 'delete_trigger') {
        $id = (int) ($_POST['trigger_id'] ?? 0);
        $row = trigger_fetch_one($pdo, $id);
        if (!$row) {
            $triggers_flash = ['ok' => false, 'msg' => 'No se encontró el trigger.'];
        } else {
            $stmt = $pdo->prepare('DELETE FROM core_triggers WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $triggers_flash = ['ok' => true, 'msg' => 'Trigger eliminado.'];
        }
    }

    if ($action === 'purge_run_history_range') {
        $purgeFrom = trim((string) ($_POST['purge_run_date_from'] ?? ''));
        $purgeTo = trim((string) ($_POST['purge_run_date_to'] ?? ''));
        if (($purgeFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $purgeFrom)) || ($purgeTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $purgeTo))) {
            $triggers_flash = ['ok' => false, 'msg' => 'Las fechas del historial no son válidas.'];
        } elseif ($purgeFrom === '' && $purgeTo === '') {
            $triggers_flash = ['ok' => false, 'msg' => 'Indica al menos una fecha para limpiar el historial.'];
        } else {
            $purgeSql = 'DELETE FROM core_trigger_runs WHERE 1=1';
            $purgeParams = [];
            if ($purgeFrom !== '') {
                $purgeSql .= ' AND created_at >= :purge_from';
                $purgeParams[':purge_from'] = $purgeFrom . ' 00:00:00';
            }
            if ($purgeTo !== '') {
                $purgeSql .= ' AND created_at <= :purge_to';
                $purgeParams[':purge_to'] = $purgeTo . ' 23:59:59';
            }
            $purgeStmt = $pdo->prepare($purgeSql);
            $purgeStmt->execute($purgeParams);
            $triggers_flash = ['ok' => true, 'msg' => 'Ejecuciones eliminadas: ' . (int) $purgeStmt->rowCount() . '.'];
        }
    }

    if ($action === 'purge_run_history_keep_latest') {
        $keepLatestRuns = max(0, (int) ($_POST['keep_latest_runs'] ?? 0));
        if ($keepLatestRuns <= 0) {
            $purgeStmt = $pdo->prepare('DELETE FROM core_trigger_runs');
            $purgeStmt->execute();
        } elseif ($driver === 'sqlite') {
            $purgeStmt = $pdo->prepare('DELETE FROM core_trigger_runs WHERE id NOT IN (SELECT id FROM core_trigger_runs ORDER BY id DESC LIMIT :keep_latest)');
            $purgeStmt->bindValue(':keep_latest', $keepLatestRuns, PDO::PARAM_INT);
            $purgeStmt->execute();
        } else {
            $purgeStmt = $pdo->prepare('DELETE FROM core_trigger_runs WHERE id NOT IN (SELECT id FROM (SELECT id FROM core_trigger_runs ORDER BY id DESC LIMIT :keep_latest) keep_rows)');
            $purgeStmt->bindValue(':keep_latest', $keepLatestRuns, PDO::PARAM_INT);
            $purgeStmt->execute();
        }
        $triggers_flash = ['ok' => true, 'msg' => $keepLatestRuns > 0
            ? ('Historial compactado. Conservadas las últimas ' . $keepLatestRuns . ' ejecuciones.')
            : 'Historial de ejecuciones vaciado.'];
    }
}

$editingId = (int) ($_GET['edit_id'] ?? 0);
$editingTrigger = $editingId > 0 ? trigger_fetch_one($pdo, $editingId) : null;

$triggersStmt = $pdo->query('
    SELECT *
    FROM core_triggers
    ORDER BY is_system DESC, priority ASC, id ASC
');
$triggers = $triggersStmt ? $triggersStmt->fetchAll(PDO::FETCH_ASSOC) : [];
$triggersById = [];
$systemTriggers = [];
$customTriggers = [];
$kpiTotal = count($triggers);
$kpiActive = 0;
$kpiPaused = 0;
$kpiSystem = 0;
foreach ($triggers as $kpiRow) {
    $triggerId = (int) ($kpiRow['id'] ?? 0);
    if ($triggerId > 0) {
        $triggersById[$triggerId] = $kpiRow;
    }
    if ((int) ($kpiRow['is_active'] ?? 0) === 1) {
        $kpiActive++;
    } else {
        $kpiPaused++;
    }
    if ((int) ($kpiRow['is_system'] ?? 0) === 1) {
        $kpiSystem++;
        $systemTriggers[] = $kpiRow;
    } else {
        $customTriggers[] = $kpiRow;
    }
}

if (!function_exists('trigger_normalize_escalation_steps')) {
    function trigger_normalize_escalation_steps(mixed $rawSteps): array
    {
        if (!is_array($rawSteps)) {
            return [];
        }

        $steps = [];
        foreach ($rawSteps as $rawStep) {
            if (!is_array($rawStep)) {
                continue;
            }
            $action = strtolower(trim((string) ($rawStep['action'] ?? '')));
            if ($action === '' || $action === 'run_escalation') {
                continue;
            }
            $params = trigger_normalize_placeholders(is_array($rawStep['params'] ?? null) ? $rawStep['params'] : []);
            $delayMinutes = max(0, (int) ($rawStep['delay_minutes'] ?? 0));
            $delaySeconds = max(0, (int) ($rawStep['delay_seconds'] ?? ($delayMinutes * 60)));
            $steps[] = [
                'action' => $action,
                'delay_minutes' => (int) floor($delaySeconds / 60),
                'delay_seconds' => $delaySeconds,
                'params' => $params,
            ];
        }

        return $steps;
    }
}

if (!function_exists('trigger_validate_escalation_steps')) {
    function trigger_validate_escalation_steps(PDO $pdo, string $event, array $steps, int $editingId = 0): ?string
    {
        if ($steps === []) {
            return 'Debes definir al menos un escalón en el playbook.';
        }

        foreach ($steps as $index => $step) {
            $stepNo = $index + 1;
            $action = strtolower(trim((string) ($step['action'] ?? '')));
            $params = is_array($step['params'] ?? null) ? $step['params'] : [];
            if ($action === '' || $action === 'run_escalation') {
                return 'El escalón ' . $stepNo . ' tiene una acción inválida.';
            }
            if ($action === 'send_notification' && trim((string) ($params['message'] ?? '')) === '') {
                return 'El escalón ' . $stepNo . ' de campana requiere `message`.';
            }
            if ($action === 'send_push_notification' && trim((string) ($params['body'] ?? $params['message'] ?? '')) === '') {
                return 'El escalón ' . $stepNo . ' de push requiere `body`.';
            }
            if ($action === 'email_send_smtp'
                && (trim((string) ($params['to'] ?? '')) === ''
                || trim((string) ($params['subject'] ?? '')) === ''
                || trim((string) ($params['body'] ?? '')) === '')
            ) {
                return 'El escalón ' . $stepNo . ' de email requiere `to`, `subject` y `body`.';
            }
            if ($action === 'create_task' && trim((string) ($params['title'] ?? '')) === '') {
                return 'El escalón ' . $stepNo . ' de tarea requiere `title`.';
            }
            if ($action === 'emit_event') {
                $emitEventName = strtolower(trim((string) ($params['event'] ?? '')));
                if ($emitEventName === '' || !preg_match('/^[a-z0-9._-]+$/', $emitEventName)) {
                    return 'El escalón ' . $stepNo . ' requiere un `event` válido.';
                }
                if (trigger_will_create_cycle($pdo, $event, $emitEventName, $editingId)) {
                    return 'El escalón ' . $stepNo . ' crea un ciclo de eventos.';
                }
            }
        }

        return null;
    }
}

if (!function_exists('trigger_find_escalation_step')) {
    function trigger_find_escalation_step(array $steps, string $action): ?array
    {
        $action = strtolower(trim($action));
        foreach ($steps as $step) {
            if (!is_array($step)) {
                continue;
            }
            if (strtolower(trim((string) ($step['action'] ?? ''))) === $action) {
                return $step;
            }
        }
        return null;
    }
}

if (!function_exists('trigger_escalation_channels')) {
    function trigger_escalation_channels(array $actionParams): array
    {
        $steps = trigger_normalize_escalation_steps($actionParams['steps'] ?? []);
        $channels = [];
        foreach ($steps as $step) {
            $action = strtolower(trim((string) ($step['action'] ?? '')));
            if ($action === 'send_notification') {
                $channels['campana'] = 'Campana';
            } elseif ($action === 'send_push_notification') {
                $channels['push'] = 'Push';
            } elseif ($action === 'email_send_smtp') {
                $channels['email'] = 'Email';
            } elseif ($action === 'create_task') {
                $channels['tarea'] = 'Tarea';
            } elseif ($action === 'emit_event') {
                $channels['evento'] = 'Evento';
            }
        }
        return array_values($channels);
    }
}
$kpiLastSimSteps = 0;
if (is_array($trigger_simulation)) {
    $kpiLastSimSteps = count((array) ($trigger_simulation['steps'] ?? []));
} elseif (session_status() === PHP_SESSION_ACTIVE) {
    $simLast = $_SESSION['trigger_simulation_last'] ?? null;
    if (is_array($simLast)) {
        $kpiLastSimSteps = count((array) ($simLast['steps'] ?? []));
    }
}
$kpiRunsExecuted24h = 0;
$kpiRunsNoOp24h = 0;
$kpiRunsFail24h = 0;
$triggerRunSummaryById = [];
$recentTriggerRuns = [];
$triggerRunsTotal = 0;
$triggerRunsPages = 1;
$triggerRunsOffset = 0;
try {
    $stmtRuns = $pdo->query("
        SELECT
            SUM(CASE WHEN status = 'executed' THEN 1 ELSE 0 END) AS executed_24h,
            SUM(CASE WHEN status = 'no_op' THEN 1 ELSE 0 END) AS noop_24h,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_24h
        FROM core_trigger_runs
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ");
    $runsRow = $stmtRuns ? $stmtRuns->fetch(PDO::FETCH_ASSOC) : null;
    $kpiRunsExecuted24h = (int) ($runsRow['executed_24h'] ?? 0);
    $kpiRunsNoOp24h = (int) ($runsRow['noop_24h'] ?? 0);
    $kpiRunsFail24h = (int) ($runsRow['failed_24h'] ?? 0);
} catch (Throwable $e) {
    try {
        $stmtRunsSqlite = $pdo->query("
            SELECT
                SUM(CASE WHEN status = 'executed' THEN 1 ELSE 0 END) AS executed_24h,
                SUM(CASE WHEN status = 'no_op' THEN 1 ELSE 0 END) AS noop_24h,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_24h
            FROM core_trigger_runs
            WHERE created_at >= DATETIME('now', '-24 hours')
        ");
        $runsRow = $stmtRunsSqlite ? $stmtRunsSqlite->fetch(PDO::FETCH_ASSOC) : null;
        $kpiRunsExecuted24h = (int) ($runsRow['executed_24h'] ?? 0);
        $kpiRunsNoOp24h = (int) ($runsRow['noop_24h'] ?? 0);
        $kpiRunsFail24h = (int) ($runsRow['failed_24h'] ?? 0);
    } catch (Throwable $e2) {
        $kpiRunsExecuted24h = 0;
        $kpiRunsNoOp24h = 0;
        $kpiRunsFail24h = 0;
    }
}
try {
    $stmtRunHistory = $pdo->query("
        SELECT trigger_id, status, message, created_at
        FROM core_trigger_runs
        WHERE trigger_id IS NOT NULL
        ORDER BY id DESC
    ");
    $rowsRunHistory = $stmtRunHistory ? $stmtRunHistory->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($rowsRunHistory as $runRow) {
        $triggerId = (int) ($runRow['trigger_id'] ?? 0);
        if ($triggerId <= 0) {
            continue;
        }
        if (!isset($triggerRunSummaryById[$triggerId])) {
            $triggerRunSummaryById[$triggerId] = [
                'last_status' => (string) ($runRow['status'] ?? ''),
                'last_message' => (string) ($runRow['message'] ?? ''),
                'last_at' => (string) ($runRow['created_at'] ?? ''),
                'executed_24h' => 0,
                'noop_24h' => 0,
                'failed_24h' => 0,
            ];
        }
        $createdAtTs = strtotime((string) ($runRow['created_at'] ?? ''));
        if ($createdAtTs !== false && $createdAtTs >= (time() - 86400)) {
            $statusKey = strtolower(trim((string) ($runRow['status'] ?? '')));
            if ($statusKey === 'executed') {
                $triggerRunSummaryById[$triggerId]['executed_24h']++;
            } elseif ($statusKey === 'no_op') {
                $triggerRunSummaryById[$triggerId]['noop_24h']++;
            } elseif ($statusKey === 'failed') {
                $triggerRunSummaryById[$triggerId]['failed_24h']++;
            }
        }
    }
} catch (Throwable $e) {
    $triggerRunSummaryById = [];
}
try {
    $stmtRecentRunsCount = $pdo->prepare('SELECT COUNT(*) FROM core_trigger_runs ' . $triggerRunsWhereSql);
    foreach ($triggerRunsParams as $key => $value) {
        $stmtRecentRunsCount->bindValue($key, $value);
    }
    $stmtRecentRunsCount->execute();
    $triggerRunsTotal = (int) ($stmtRecentRunsCount->fetchColumn() ?: 0);
    $triggerRunsPages = max(1, (int) ceil($triggerRunsTotal / $triggerRunsLimit));
    if ($triggerRunsPage > $triggerRunsPages) {
        $triggerRunsPage = $triggerRunsPages;
    }
    $triggerRunsOffset = ($triggerRunsPage - 1) * $triggerRunsLimit;
    $stmtRecentRuns = $pdo->prepare('
        SELECT id, execution_id, event_name, trigger_id, action_name, status, message, depth, created_at
        FROM core_trigger_runs
        ' . $triggerRunsWhereSql . '
        ORDER BY id DESC
        LIMIT :limit OFFSET :offset
    ');
    foreach ($triggerRunsParams as $key => $value) {
        $stmtRecentRuns->bindValue($key, $value);
    }
    $stmtRecentRuns->bindValue(':limit', $triggerRunsLimit, PDO::PARAM_INT);
    $stmtRecentRuns->bindValue(':offset', $triggerRunsOffset, PDO::PARAM_INT);
    $stmtRecentRuns->execute();
    $recentTriggerRuns = $stmtRecentRuns->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $recentTriggerRuns = [];
    $triggerRunsTotal = 0;
    $triggerRunsPages = 1;
    $triggerRunsOffset = 0;
}
$triggerGraphEdges = [];
$triggerGraphNodes = [];
foreach ($triggers as $tRow) {
    $src = strtolower(trim((string) ($tRow['event'] ?? '')));
    if ($src === '') {
        continue;
    }
    $triggerGraphNodes[$src] = true;
    if (strtolower(trim((string) ($tRow['action'] ?? ''))) !== 'emit_event') {
        continue;
    }
    $params = trigger_safe_json_decode((string) ($tRow['action_params_json'] ?? ''));
    $dst = strtolower(trim((string) ($params['event'] ?? '')));
    if ($dst === '') {
        continue;
    }
    $triggerGraphNodes[$dst] = true;
    $triggerGraphEdges[] = [
        'source' => $src,
        'target' => $dst,
        'trigger_id' => (int) ($tRow['id'] ?? 0),
        'trigger_name' => (string) ($tRow['name'] ?? ''),
        'is_active' => (int) ($tRow['is_active'] ?? 0) === 1,
    ];
}
$graphNodeList = array_keys($triggerGraphNodes);
sort($graphNodeList);
$simulateEventDefault = strtolower(trim((string) ($_POST['simulate_event'] ?? '')));
if ($simulateEventDefault === '') {
    $simulateEventDefault = 'after_client_create';
}
$simulateDepthDefault = max(1, min(10, (int) ($_POST['simulate_depth'] ?? 5)));
$simulateContextDefault = trim((string) ($_POST['simulate_context_json'] ?? ''));
$graphFilterEvent = strtolower(trim((string) ($_GET['graph_event'] ?? '')));
$graphFilterState = strtolower(trim((string) ($_GET['graph_state'] ?? 'all')));
$filteredGraphEdges = array_values(array_filter($triggerGraphEdges, static function (array $edge) use ($graphFilterEvent, $graphFilterState): bool {
    if ($graphFilterEvent !== '' && (string) ($edge['source'] ?? '') !== $graphFilterEvent && (string) ($edge['target'] ?? '') !== $graphFilterEvent) {
        return false;
    }
    if ($graphFilterState === 'active') {
        return !empty($edge['is_active']);
    }
    if ($graphFilterState === 'paused') {
        return empty($edge['is_active']);
    }
    return true;
}));
$systemTriggerGroups = [];
foreach ($systemTriggers as $systemTriggerRow) {
    $triggerName = trim((string) ($systemTriggerRow['name'] ?? ''));
    $catalogMeta = $systemTriggerCatalog[$triggerName] ?? null;
    $categoryKey = trim((string) ($catalogMeta['category'] ?? 'general'));
    if ($categoryKey === '' || !isset($automationCategoryCatalog[$categoryKey])) {
        $categoryKey = 'general';
    }
    if (!isset($systemTriggerGroups[$categoryKey])) {
        $systemTriggerGroups[$categoryKey] = [];
    }
    $systemTriggerGroups[$categoryKey][] = $systemTriggerRow;
}

$formName = (string) ($editingTrigger['name'] ?? '');
$formEvent = (string) ($editingTrigger['event'] ?? 'after_client_create');
$formAction = (string) ($editingTrigger['action'] ?? 'create_task');
$formPriority = (int) ($editingTrigger['priority'] ?? 10);
$formCondition = trigger_safe_json_decode((string) ($editingTrigger['condition_json'] ?? ''));
$formConditionField = trim((string) ($formCondition['field'] ?? ''));
$formConditionOperator = strtolower(trim((string) ($formCondition['operator'] ?? 'eq')));
if (!isset($conditionOperatorOptions[$formConditionOperator])) {
    $formConditionOperator = 'eq';
}
$formConditionValue = trim((string) ($formCondition['value'] ?? ''));
$formActionParams = trigger_safe_json_decode((string) ($editingTrigger['action_params_json'] ?? ''));
$basicConditionFields = ['client_type', 'lifecycle_stage', 'email', 'status', 'priority', 'name'];
$basicActions = ['create_task', 'escalate_task', 'send_notification', 'run_escalation', 'update_client_stage', 'assign_client_tag', 'create_client_note', 'emit_event'];
$formUiMode = 'advanced';
if (in_array($formAction, $basicActions, true) && ($formConditionField === '' || in_array($formConditionField, $basicConditionFields, true))) {
    $formUiMode = 'basic';
}
$legacyEditId = (int) ($_GET['edit_id'] ?? 0);
$hasEditRequest = $legacyEditId > 0;
$visualEditingId = (int) ($_GET['visual_id'] ?? $_POST['trigger_id'] ?? 0);
if ($visualEditingId <= 0 && $legacyEditId > 0) {
    $visualEditingId = $legacyEditId;
}
$visualEditingTrigger = $visualEditingId > 0 ? trigger_fetch_one($pdo, $visualEditingId) : null;
$visualInitialGraph = [];
if (is_array($visualEditingTrigger)) {
    $vActionParams = trigger_safe_json_decode((string) ($visualEditingTrigger['action_params_json'] ?? ''));
    $embeddedGraph = $vActionParams['_visual_graph'] ?? null;
    if (is_array($embeddedGraph)) {
        $visualInitialGraph = $embeddedGraph;
    } else {
        $eventV = strtolower(trim((string) ($visualEditingTrigger['event'] ?? 'after_client_create')));
        $actionV = strtolower(trim((string) ($visualEditingTrigger['action'] ?? 'send_notification')));
        $conditionV = trigger_extract_simple_condition(trigger_safe_json_decode((string) ($visualEditingTrigger['condition_json'] ?? '')));
        unset($vActionParams['_visual_graph']);
        $hasConditionV = trim((string) ($conditionV['field'] ?? '')) !== ''
            || trim((string) ($conditionV['value'] ?? '')) !== ''
            || in_array(strtolower(trim((string) ($conditionV['operator'] ?? 'eq'))), ['empty', 'not_empty'], true);
        $graphData = [
            1 => [
                'id' => 1,
                'name' => 'trigger',
                'class' => 'trigger',
                'data' => ['event' => $eventV],
                'html' => '',
                'typenode' => false,
                'inputs' => [],
                'outputs' => ['output_1' => ['connections' => [['node' => $hasConditionV ? '2' : '3', 'output' => 'input_1']]]],
                'pos_x' => 80,
                'pos_y' => 120,
            ],
            3 => [
                'id' => 3,
                'name' => 'action',
                'class' => 'action',
                'data' => [
                    'action' => $actionV,
                    'params_json' => trigger_safe_json_encode($vActionParams),
                ],
                'html' => '',
                'typenode' => false,
                'inputs' => ['input_1' => ['connections' => [['node' => $hasConditionV ? '2' : '1', 'input' => 'output_1']]]],
                'outputs' => [],
                'pos_x' => 780,
                'pos_y' => 120,
            ],
        ];
        if ($hasConditionV) {
            $graphData[2] = [
                'id' => 2,
                'name' => 'condition',
                'class' => 'condition',
                'data' => [
                    'field' => (string) ($conditionV['field'] ?? ''),
                    'operator' => (string) ($conditionV['operator'] ?? 'eq'),
                    'value' => (string) ($conditionV['value'] ?? ''),
                ],
                'html' => '',
                'typenode' => false,
                'inputs' => ['input_1' => ['connections' => [['node' => '1', 'input' => 'output_1']]]],
                'outputs' => ['output_1' => ['connections' => [['node' => '3', 'output' => 'input_1']]]],
                'pos_x' => 430,
                'pos_y' => 120,
            ];
        }
        $visualInitialGraph = [
            'drawflow' => [
                'Home' => [
                    'data' => $graphData,
                ],
            ],
        ];
    }
}
if (is_array($visualGraphPostedOverride)) {
    $visualInitialGraph = $visualGraphPostedOverride;
}
if (is_array($visualEditingTrigger)) {
    if (is_string($visualNamePostedOverride) && $visualNamePostedOverride !== '') {
        $visualEditingTrigger['name'] = $visualNamePostedOverride;
    }
    if (is_int($visualPriorityPostedOverride) && $visualPriorityPostedOverride > 0) {
        $visualEditingTrigger['priority'] = $visualPriorityPostedOverride;
    }
}
$activeTab = strtolower(trim((string) ($_GET['tab'] ?? $_POST['tab'] ?? '')));
$activeTab = match ($activeTab) {
    'panel' => 'resumen',
    'existentes' => 'personalizadas',
    'simulacion' => 'avanzado',
    default => $activeTab,
};
if (!in_array($activeTab, ['resumen', 'base', 'personalizadas', 'historial', 'avanzado', 'visual'], true)) {
    if ($hasEditRequest) {
        $activeTab = 'visual';
    } elseif (is_array($trigger_simulation)) {
        $activeTab = 'avanzado';
    } else {
        $activeTab = 'resumen';
    }
}
if ($visualEditingId > 0) {
    $activeTab = 'visual';
}
?>

<div class="space-y-4">
    <section data-ds-component="module-hero" class="rounded-[1.75rem] border border-tertiary/15 bg-surface/90 px-5 py-4 shadow-[0_20px_60px_-35px_rgba(15,23,42,0.35)]">
        <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
            <div class="space-y-2">
                <p class="label-mono text-secondary">Automatización del CRM</p>
                <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Automatizaciones y workflows</h2>
                <?php echo crm_config_ui_tooltip('Gobierno de automatizaciones', 'Define reglas, disparadores y acciones automáticas del CRM desde un único workspace operativo. Aquí se gobiernan plantillas, ejecución y estado sin tocar código.'); ?>
                <div class="flex" data-context-guide-slot></div>
            </div>
            <div data-automation-kpis="compact" class="grid w-80 max-w-full grid-cols-2 gap-2 self-start">
                <?php echo crm_config_ui_stat_card('Automatizaciones', (string) $kpiTotal, 'catálogo total', 'text-primary', true); ?>
                <?php echo crm_config_ui_stat_card('Activas', (string) $kpiActive, $kpiPaused . ' pausadas', 'text-primary', true); ?>
                <?php echo crm_config_ui_stat_card('OK 24h', (string) $kpiRunsExecuted24h, $kpiRunsFail24h . ' fallos', 'text-primary', true); ?>
                <?php echo crm_config_ui_stat_card('Sin efecto', (string) $kpiRunsNoOp24h, 'ejecuciones vacías', 'text-primary', true); ?>
            </div>
        </div>
    </section>

<div class="bg-surface border border-secondary/10 rounded-[1.5rem] p-6 space-y-6">
    <?php if ($activeTab !== 'visual'): ?>
        <?php
        /*
         * PISTA HUNDIDA Y SELECCIONADA ELEVADA: forma `segment`.
         *
         * Esta barra usaba `tab`, cuya marca es un filete inferior que se
         * alinea con la LINEA BASE del contenedor. Aqui el contenedor era un
         * `nav` sin `border-b` y sin pista, asi que el filete quedaba suelto
         * dentro de una caja `rounded-md`: el sitio no habia elegido patron.
         *
         * El criterio esta escrito en `assets/css/src/app.css`, junto a
         * `.ui-selectable--tab`. Se elige `segment` porque es un conmutador de
         * secciones dentro de una tarjeta, no una navegacion apoyada en un
         * borde. La pista la pinta el CONTENEDOR y la geometria se queda en el
         * marcado, copiando el patron de `views/notas.php`; los botones dejan
         * de escribir `border` porque un segmento no lo lleva.
         */
        ?>
        <nav class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1" aria-label="Secciones de automatización">
            <button type="button" data-trigger-tab-btn="resumen" role="tab" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[10px]">Resumen</button>
            <button type="button" data-trigger-tab-btn="base" role="tab" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[10px]">Base</button>
            <button type="button" data-trigger-tab-btn="personalizadas" role="tab" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[10px]">Personalizadas</button>
            <button type="button" data-trigger-tab-btn="historial" role="tab" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[10px]">Historial</button>
            <button type="button" data-trigger-tab-btn="avanzado" role="tab" aria-selected="false" class="<?php echo ui_selectable_classes('segment'); ?> px-3 py-1.5 rounded-md label-mono text-[10px]">Avanzado</button>
        </nav>
    <?php endif; ?>

    <section data-trigger-pane="resumen" class="rounded-[1.5rem] border border-secondary/10 bg-surface/70 p-5 space-y-4 <?php echo $activeTab === 'resumen' ? '' : 'hidden'; ?>">
        <div class="grid grid-cols-1 xl:grid-cols-[1.2fr_.8fr] gap-4">
            <div class="rounded-[1.5rem] border border-secondary/10 bg-neutral/20 p-5 space-y-4">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">Centro vivo</p>
                    <h4 class="font-display font-bold text-primary uppercase tracking-tight">Haz que el CRM trabaje por su cuenta sin perder control</h4>
                    <?php echo crm_config_ui_tooltip('Inicio guiado', 'Empieza desde una base guiada y luego ajusta disparador, condición y acción sin dejar ayuda fija ocupando la vista.'); ?>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <article class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                        <p class="label-mono text-[10px] text-secondary mb-2">1</p>
                        <div class="flex items-center gap-2">
                            <h5 class="font-display font-bold text-primary uppercase tracking-tight">Activa comportamientos base</h5>
                            <?php echo crm_config_ui_tooltip('Leads, tareas, reuniones o clientes inactivos ya pueden moverse solos.'); ?>
                        </div>
                    </article>
                    <article class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                        <p class="label-mono text-[10px] text-secondary mb-2">2</p>
                        <div class="flex items-center gap-2">
                            <h5 class="font-display font-bold text-primary uppercase tracking-tight">Escala por canales</h5>
                            <?php echo crm_config_ui_tooltip('Campana primero. Después push, email o seguimiento si nadie actúa.'); ?>
                        </div>
                    </article>
                    <article class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                        <p class="label-mono text-[10px] text-secondary mb-2">3</p>
                        <div class="flex items-center gap-2">
                            <h5 class="font-display font-bold text-primary uppercase tracking-tight">Mantén continuidad</h5>
                            <?php echo crm_config_ui_tooltip('El motor crea tareas y nuevas acciones para sostener seguimientos.'); ?>
                        </div>
                    </article>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <?php foreach (['seguimiento_comercial', 'tareas_productividad', 'clientes_inactivos'] as $categoryHighlight): ?>
                        <?php
                        $categoryMeta = $automationCategoryCatalog[$categoryHighlight] ?? null;
                        if (!is_array($categoryMeta)) {
                            continue;
                        }
                        $categoryCount = count((array) ($systemTriggerGroups[$categoryHighlight] ?? []));
                        ?>
                        <article class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                            <p class="label-mono text-[10px] text-secondary mb-2"><?php echo $categoryCount; ?> base</p>
                            <div class="flex items-center gap-2">
                                <h5 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s((string) ($categoryMeta['label'] ?? '')); ?></h5>
                                <?php echo crm_config_ui_tooltip((string) ($categoryMeta['description'] ?? '')); ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" data-trigger-start-empty class="<?php echo ui_button_classes('primary', 'md'); ?>">Nueva automatización</button>
                    <button type="button" data-trigger-tab-btn="base" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Revisar automatizaciones base</button>
                </div>
            </div>
            <div class="rounded-[1.5rem] border border-secondary/10 bg-neutral/20 p-5 space-y-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-2">Pulso</p>
                    <h4 class="font-display font-bold text-primary uppercase tracking-tight">Estado del motor</h4>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <article class="border border-secondary/10 rounded-md p-3 bg-surface/70">
                        <p class="label-mono text-[10px] text-secondary">Total</p>
                        <p class="text-xl font-bold text-primary"><?php echo (int) $kpiTotal; ?></p>
                    </article>
                    <article class="rounded-2xl border border-emerald-500/20 bg-emerald-500/5 p-3">
                        <p class="label-mono text-[10px] text-emerald-700">Activas</p>
                        <p class="text-xl font-bold text-emerald-700"><?php echo (int) $kpiActive; ?></p>
                    </article>
                    <article class="rounded-2xl border border-amber-500/20 bg-amber-500/5 p-3">
                        <p class="label-mono text-[10px] text-amber-700">Pausadas</p>
                        <p class="text-xl font-bold text-amber-700"><?php echo (int) $kpiPaused; ?></p>
                    </article>
                    <article class="rounded-2xl border border-sky-500/20 bg-sky-500/5 p-3">
                        <p class="label-mono text-[10px] text-sky-700">OK 24h</p>
                        <p class="text-xl font-bold text-sky-700"><?php echo (int) $kpiRunsExecuted24h; ?></p>
                    </article>
                    <article class="border border-secondary/10 rounded-md p-3 bg-surface/70 col-span-2">
                        <p class="label-mono text-[10px] text-secondary">Requieren revisión</p>
                        <p class="text-xl font-bold text-primary"><?php echo (int) $kpiRunsNoOp24h; ?> no hicieron nada / <?php echo (int) $kpiRunsFail24h; ?> fallaron</p>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section data-trigger-pane="avanzado" class="rounded-[1.5rem] border border-secondary/10 bg-surface/70 p-5 space-y-4 <?php echo $activeTab === 'avanzado' ? '' : 'hidden'; ?>">
        <div>
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Operación avanzada</h4>
                <?php echo crm_config_ui_tooltip('Lanza comprobaciones manuales, revisa relaciones internas y simula escenarios sin disparar acciones reales.'); ?>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <article class="rounded-[1.5rem] border border-secondary/10 bg-neutral/20 p-5 space-y-3">
                <div>
                    <div class="flex items-center gap-2">
                        <h5 class="font-display font-bold text-primary uppercase tracking-tight">Revisar avisos automáticos</h5>
                        <?php echo crm_config_ui_tooltip('Comprueba tareas vencidas, leads sin movimiento y otros avisos periódicos.'); ?>
                    </div>
                </div>
                <?php if ($canManageTriggersConfig): ?>
                    <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML">
                        <input type="hidden" name="_action" value="run_signals_now">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> w-full">Ejecutar avisos</button>
                    </form>
                <?php else: ?>
                    <p class="text-sm text-secondary">Solo lectura. Necesitas `configuracion_triggers.gestionar` para ejecutar ciclos manuales.</p>
                <?php endif; ?>
            </article>
            <article class="rounded-[1.5rem] border border-secondary/10 bg-neutral/20 p-5 space-y-3">
                <div>
                    <div class="flex items-center gap-2">
                        <h5 class="font-display font-bold text-primary uppercase tracking-tight">Riesgo de inactividad</h5>
                        <?php echo crm_config_ui_tooltip('Detecta clientes o leads que necesitan atención por falta de actividad.'); ?>
                    </div>
                </div>
                <?php if ($canManageTriggersConfig): ?>
                    <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML">
                        <input type="hidden" name="_action" value="run_inactivity_now">
                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?> w-full">Ejecutar riesgo</button>
                    </form>
                <?php endif; ?>
            </article>
        </div>
        <details class="rounded-[1.5rem] border border-secondary/10 bg-neutral/10 p-4">
            <summary class="cursor-pointer font-display font-bold text-primary uppercase tracking-tight">Configuración avanzada del ciclo automático</summary>
            <div class="mt-4 space-y-3">
                <div class="space-y-2">
                    <label class="label-mono text-[10px] text-secondary block">Comando principal</label>
                    <div class="flex flex-col md:flex-row gap-2">
                        <input id="triggers-cron-command" type="text" readonly value="<?php echo s($cronCommand); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        <button type="button" data-copy-input="triggers-cron-command" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Copiar</button>
                    </div>
                </div>
                <div class="space-y-2">
                    <label class="label-mono text-[10px] text-secondary block">Programación recomendada</label>
                    <div class="flex flex-col md:flex-row gap-2">
                        <input id="triggers-cron-5m" type="text" readonly value="<?php echo s($cronScheduleEvery5); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        <button type="button" data-copy-input="triggers-cron-5m" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Copiar</button>
                    </div>
                </div>
                <p class="label-mono text-[10px] text-secondary">Usa esta programación en tu servidor para que el ciclo automático funcione sin intervención manual.</p>
            </div>
        </details>
    </section>

    <?php if (is_array($triggers_flash)): ?>
        <div class="<?php echo !empty($triggers_flash['ok']) ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700' : 'bg-red-500/10 border-red-500/30 text-red-700'; ?> rounded-2xl border px-4 py-3">
            <p class="label-mono text-[10px]"><?php echo s((string) ($triggers_flash['msg'] ?? '')); ?></p>
        </div>
    <?php endif; ?>

    <section data-trigger-pane="visual" class="rounded-[1.5rem] border border-secondary/10 bg-surface/70 p-5 space-y-4 <?php echo $activeTab === 'visual' ? '' : 'hidden'; ?>">
        <link rel="stylesheet" href="assets/vendor/drawflow/drawflow.min.css?v=1">
        <style>
            .df-node .title-box { font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
            .df-node .box { background: var(--color-surface, #fff); border: 1px solid rgba(85,97,118,.2); border-radius: 8px; padding: 10px; min-width: 220px; width: 100%; box-sizing: border-box; }
            .df-node .box label { display:block; font-size:10px; color:#6b778c; margin-bottom:4px; text-transform: uppercase; letter-spacing: .04em; }
            .df-node .box input:not(.ui-field), .df-node .box select:not(.ui-field), .df-node .box textarea:not(.ui-field) { width:100%; border:1px solid rgba(85,97,118,.2); border-radius:6px; padding:8px; font-size:12px; background:#f7f9fc; }
            .df-node .box textarea { min-height: 88px; resize: vertical; }
            #trigger-visual-canvas { height: 520px; border: 1px solid rgba(85,97,118,.15); border-radius: 10px; background: linear-gradient(0deg, rgba(243,245,249,.6), rgba(243,245,249,.6)); }
            .drawflow .drawflow-node.selected { border-color:#0ea5e9 !important; }
            .drawflow .drawflow-node { height: auto !important; min-width: 290px; }
            .drawflow .drawflow-node.action { min-width: 420px; }
            .drawflow .drawflow-node .drawflow_content_node { overflow: visible; height: auto !important; }
            .vb-canvas-wrap { position: relative; }
            .vb-node-modal { position: fixed; inset: 0; z-index: 80; display: none; }
            .vb-node-modal.open { display: block; }
            .vb-node-panel { width: min(760px, 94vw); max-height: 80vh; overflow: auto; }
            .vb-hidden-engine { position: absolute; left: -99999px; top: -99999px; width: 1200px; height: 520px; opacity: 0; pointer-events: none; overflow: hidden; }
            .vb-simple-card { border: 1px solid rgba(85,97,118,.12); border-radius: 14px; background: rgba(247,249,252,.85); padding: 18px; }
            .vb-simple-card h5 { margin-bottom: 8px; }
            .vb-simple-label { display: block; font-size: 10px; color: #6b778c; margin-bottom: 6px; text-transform: uppercase; letter-spacing: .08em; }
            /* ACOTADA CON `:not(.ui-field)`, NO BORRADA. Esta hoja no esta en
               ninguna capa, asi que ganaba a `@layer components` -donde vive
               `.ui-field`- y a `@layer utilities`. Con el `:not()` deja de
               seleccionar el campo que migra y sigue vistiendo el que no:
               los que `actionFieldsHtml` y `selectHtml` construyen, que
               comparten plantilla con el nodo de Drawflow y no pueden llevar
               una sola geometria. Precedente: `core-pines.css` en 6a68f12 y
               03daa44. */
            .vb-simple-input:not(.ui-field), .vb-simple-select:not(.ui-field), .vb-simple-fields input:not(.ui-field), .vb-simple-fields select:not(.ui-field), .vb-simple-fields textarea:not(.ui-field) {
                width: 100%;
                border: 1px solid rgba(85,97,118,.18);
                border-radius: 10px;
                padding: 10px 12px;
                font-size: 14px;
                background: var(--color-surface, #fff);
                color: var(--color-primary, #162033);
            }
            .vb-simple-fields textarea:not(.ui-field) { min-height: 92px; resize: vertical; }
            .vb-template-btn.active { border-color: rgba(37,99,235,.45); background: rgba(37,99,235,.08); }
        </style>
        <div class="flex items-center justify-between gap-3">
            <div>
                <h4 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo $visualEditingId > 0 ? 'Editar automatización' : 'Diseñador de automatización'; ?></h4>
                <?php echo crm_config_ui_tooltip('Diseñador visual', 'Configura la regla paso a paso, simúlala y guarda cuando quede lista, sin mantener ayuda descriptiva fija en pantalla.'); ?>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    hx-get="router.php?view=configuracion_triggers&tab=personalizadas"
                    hx-target="<?php echo s($triggersTarget); ?>"
                    hx-swap="innerHTML"
                    class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                >Volver</button>
                <button type="button" data-trigger-start-empty class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Empezar de nuevo</button>
                <button type="button" data-trigger-open-sim class="<?php echo ui_button_classes('primary', 'sm'); ?>">Probar</button>
            </div>
        </div>
        <?php if ($visualEditingId <= 0): ?>
            <div class="vb-simple-card">
                <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                    <div>
                        <p class="label-mono text-[10px] text-secondary mb-1">Plantillas rápidas</p>
                        <h5 class="font-display font-bold text-primary uppercase tracking-tight">Empieza con una base</h5>
                    </div>
                    <button type="button" data-trigger-start-empty class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Vacía</button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 mt-4">
                    <button type="button" data-trigger-template="notify_client_create" class="vb-template-btn text-left border border-secondary/15 rounded-xl bg-surface px-4 py-3 hover:border-secondary/35">
                        <p class="font-display font-bold text-primary text-sm uppercase tracking-tight">Alta cliente</p>
                        <p class="text-sm text-secondary mt-1">Enviar aviso al crear cliente.</p>
                    </button>
                    <button type="button" data-trigger-template="client_followup_task" class="vb-template-btn text-left border border-secondary/15 rounded-xl bg-surface px-4 py-3 hover:border-secondary/35">
                        <p class="font-display font-bold text-primary text-sm uppercase tracking-tight">Seguimiento</p>
                        <p class="text-sm text-secondary mt-1">Crear tarea tras un alta.</p>
                    </button>
                    <button type="button" data-trigger-template="inactive_lead_alert" class="vb-template-btn text-left border border-secondary/15 rounded-xl bg-surface px-4 py-3 hover:border-secondary/35">
                        <p class="font-display font-bold text-primary text-sm uppercase tracking-tight">Lead inactivo</p>
                        <p class="text-sm text-secondary mt-1">Avisar tras 72h sin movimiento.</p>
                    </button>
                </div>
            </div>
        <?php endif; ?>
        <form id="trigger-visual-form" hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML" class="space-y-3">
            <input type="hidden" name="_action" value="save_visual_trigger">
            <input type="hidden" name="tab" value="visual">
            <input type="hidden" name="trigger_id" value="<?php echo (int) ($visualEditingTrigger['id'] ?? 0); ?>">
            <input type="hidden" name="visual_graph_json" id="visual_graph_json" value="">
            <div class="vb-hidden-engine" aria-hidden="true">
                <div id="trigger-visual-canvas"></div>
            </div>
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                <article class="vb-simple-card space-y-3">
                    <div>
                        <p class="label-mono text-[10px] text-secondary mb-1">Paso 1</p>
                        <h5 class="font-display font-bold text-primary uppercase tracking-tight">Cuando ocurre</h5>
                    </div>
                    <div>
                        <label class="vb-simple-label" for="trigger-simple-event">Disparador</label>
                        <select id="trigger-simple-event" data-core-select data-core-select-search="false" data-core-select-placeholder="Disparador" class="vb-simple-select <?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($eventOptions as $value => $label): ?>
                                <option value="<?php echo s((string) $value); ?>"><?php echo s((string) $label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </article>
                <article class="vb-simple-card space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="label-mono text-[10px] text-secondary mb-1">Paso 2</p>
                            <h5 class="font-display font-bold text-primary uppercase tracking-tight">Solo si se cumple</h5>
                        </div>
                        <label class="inline-flex items-center gap-2 text-sm text-secondary">
                            <input id="trigger-simple-condition-enabled" type="checkbox" class="<?php echo ui_field_classes('choice'); ?>">
                            <span>Usar condición</span>
                        </label>
                    </div>
                    <div id="trigger-simple-condition-fields" class="space-y-3">
                        <div>
                            <label class="vb-simple-label" for="trigger-simple-condition-field">Campo</label>
                            <select id="trigger-simple-condition-field" data-core-select data-core-select-placeholder="Campo" class="vb-simple-select <?php echo ui_field_classes('select'); ?>"></select>
                        </div>
                        <div>
                            <label class="vb-simple-label" for="trigger-simple-condition-operator">Comparación</label>
                            <select id="trigger-simple-condition-operator" data-core-select data-core-select-search="false" data-core-select-placeholder="Comparación" class="vb-simple-select <?php echo ui_field_classes('select'); ?>">
                                <?php foreach ($conditionOperatorOptions as $value => $label): ?>
                                    <option value="<?php echo s((string) $value); ?>"><?php echo s((string) $label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="trigger-simple-condition-value-wrap"></div>
                    </div>
                </article>
                <article class="vb-simple-card space-y-3">
                    <div>
                        <p class="label-mono text-[10px] text-secondary mb-1">Paso 3</p>
                        <h5 class="font-display font-bold text-primary uppercase tracking-tight">Entonces hacer</h5>
                    </div>
                    <div>
                        <label class="vb-simple-label" for="trigger-simple-action">Acción</label>
                        <select id="trigger-simple-action" data-core-select data-core-select-search="false" data-core-select-placeholder="Acción" class="vb-simple-select <?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($actionOptions as $value => $label): ?>
                                <option value="<?php echo s((string) $value); ?>"><?php echo s((string) $label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="trigger-simple-action-fields" class="vb-simple-fields space-y-3"></div>
                </article>
            </div>
            <div class="vb-simple-card space-y-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary mb-1">Resumen</p>
                    <div id="trigger-visual-compile-summary" class="text-sm text-primary font-medium">Disparador pendiente -> Sin condición -> Acción pendiente</div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-[1fr_140px] gap-3">
                    <div>
                        <label class="vb-simple-label" for="trigger-visual-name">Nombre de la automatización</label>
                        <input id="trigger-visual-name" type="text" name="name" required value="<?php echo s((string) ($visualEditingTrigger['name'] ?? '')); ?>" class="vb-simple-input <?php echo ui_field_classes('text'); ?>" placeholder="Ej. Aviso al crear cliente empresa">
                    </div>
                    <div>
                        <label class="vb-simple-label" for="trigger-visual-priority">Prioridad</label>
                        <input id="trigger-visual-priority" type="number" name="priority" form="trigger-visual-form" min="1" max="999" value="<?php echo (int) ($visualEditingTrigger['priority'] ?? 10); ?>" class="vb-simple-input <?php echo ui_field_classes('text'); ?>">
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2">
                <?php if ($canManageTriggersConfig): ?>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar automatización</button>
                <?php else: ?>
                    <p class="text-sm text-secondary">Solo lectura. Necesitas `configuracion_triggers.gestionar` para guardar automatizaciones.</p>
                <?php endif; ?>
            </div>
        </form>
        <form id="trigger-visual-sim-form" class="hidden">
            <input type="hidden" name="_action" value="simulate_chain">
            <input type="hidden" name="tab" value="visual">
            <input type="hidden" name="simulate_event" id="trigger-visual-sim-event-hidden" value="<?php echo s((string) $simulateEventDefault); ?>">
            <input type="hidden" name="trigger_id" id="trigger-visual-sim-trigger-id" value="<?php echo (int) ($visualEditingTrigger['id'] ?? 0); ?>">
            <input type="hidden" name="name" id="trigger-visual-sim-name" value="<?php echo s((string) ($visualEditingTrigger['name'] ?? '')); ?>">
            <input type="hidden" name="priority" id="trigger-visual-sim-priority" value="<?php echo (int) ($visualEditingTrigger['priority'] ?? 10); ?>">
            <input type="hidden" name="visual_graph_json" id="trigger-visual-sim-graph" value="">
            <input type="hidden" name="simulate_depth" id="trigger-visual-sim-depth-hidden" value="<?php echo $simulateDepthDefault; ?>">
            <input type="hidden" name="simulate_context_json" id="trigger-visual-sim-context-hidden" value="<?php echo s($simulateContextDefault); ?>">
        </form>
        <div class="vb-node-modal" data-trigger-sim-modal>
            <div class="absolute inset-0 bg-black/40" data-trigger-sim-close></div>
            <div class="absolute inset-0 flex items-start justify-center p-4 pt-12">
                <div class="vb-node-panel bg-surface border border-secondary/20 rounded-xl shadow-2xl">
                    <div class="p-4 border-b border-secondary/10 flex items-center justify-between gap-3">
                        <div>
                            <h5 class="font-display font-bold text-primary text-lg">Prueba rápida</h5>
                            <p class="label-mono text-[10px] text-secondary">Dry-run del escenario actual.</p>
                        </div>
                        <button type="button" data-trigger-sim-close class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cerrar</button>
                    </div>
                    <div id="trigger-sim-modal-body" class="p-4">
                        <p class="label-mono text-[10px] text-secondary">Pulsa `Probar` para cargar el dry-run aquí.</p>
                    </div>
                </div>
            </div>
        </div>
        <div id="trigger-sim-response-fragment" class="hidden">
            <div class="space-y-4">
                <?php
                $simSteps = is_array($trigger_simulation['steps'] ?? null) ? $trigger_simulation['steps'] : [];
                $simWouldRun = 0;
                $simFiltered = 0;
                $simSkipped = 0;
                foreach ($simSteps as $step) {
                    $stepStatusCount = (string) ($step['status'] ?? '');
                    if ($stepStatusCount === 'would_run') {
                        $simWouldRun++;
                    } elseif ($stepStatusCount === 'filtered') {
                        $simFiltered++;
                    } elseif ($stepStatusCount === 'skipped') {
                        $simSkipped++;
                    }
                }
                $simEventKey = strtolower(trim((string) $simulateEventDefault));
                $simEventFieldHints = [
                    'after_client_create' => ['client_type', 'representative_count', 'lifecycle_stage', 'email', 'name', 'status', 'client_id', 'created_by_user_id'],
                    'after_task_create' => ['status', 'priority', 'name', 'task_id', 'client_id', 'prospect_id', 'created_by_user_id'],
                    'on_task_completed' => ['status', 'priority', 'name', 'task_id', 'client_id', 'prospect_id', 'created_by_user_id'],
                    'prospect.inactive_72h' => ['prospect_status', 'days_inactive', 'name', 'email', 'prospect_id', 'created_by_user_id'],
                    'on_client_inactivity_risk' => ['risk_level', 'days_inactive', 'client_type', 'name', 'client_name', 'client_email', 'client_id', 'assigned_user_id', 'assigned_user_name', 'assigned_user_email', 'created_by_user_id'],
                    'on_prospect_inactivity_risk' => ['risk_level', 'days_inactive', 'prospect_status', 'name', 'prospect_id', 'created_by_user_id'],
                    'ticket.created' => ['ticket_status', 'priority', 'ticket_priority', 'ticket_department', 'ticket_source', 'ticket_subject', 'ticket_message', 'ticket_client_name', 'ticket_client_email', 'ticket_id', 'client_id', 'created_by_user_id', 'guest_name', 'guest_email'],
                    'ticket_customer_replied' => ['ticket_status', 'priority', 'ticket_priority', 'ticket_department', 'ticket_source', 'ticket_subject', 'ticket_message', 'ticket_client_name', 'ticket_client_email', 'ticket_id', 'client_id', 'created_by_user_id', 'guest_name', 'guest_email'],
                    'ticket_staff_replied' => ['ticket_status', 'priority', 'ticket_priority', 'ticket_department', 'ticket_source', 'ticket_subject', 'ticket_message', 'ticket_client_name', 'ticket_client_email', 'ticket_id', 'client_id', 'created_by_user_id', 'guest_name', 'guest_email'],
                    'ticket_status_changed' => ['ticket_status', 'previous_status', 'priority', 'ticket_subject', 'ticket_id', 'created_by_user_id'],
                    'on_prospect_converted' => ['prospect_status', 'name', 'email', 'prospect_id', 'client_id', 'created_by_user_id'],
                ];
                $simEventTemplateHints = [
                    'after_client_create' => ['{name}', '{email}', '{client_type}', '{representative_count}', '{lifecycle_stage}', '{client_id}'],
                    'after_task_create' => ['{name}', '{status}', '{priority}', '{task_id}', '{client_id}', '{prospect_id}'],
                    'on_task_completed' => ['{name}', '{status}', '{priority}', '{task_id}', '{client_id}', '{prospect_id}'],
                    'prospect.inactive_72h' => ['{name}', '{email}', '{prospect_status}', '{days_inactive}', '{prospect_id}'],
                    'on_client_inactivity_risk' => ['{name}', '{client_name}', '{client_email}', '{client_type}', '{risk_level}', '{days_inactive}', '{client_id}', '{assigned_user_id}', '{assigned_user_name}', '{assigned_user_email}'],
                    'on_prospect_inactivity_risk' => ['{name}', '{prospect_status}', '{risk_level}', '{days_inactive}', '{prospect_id}'],
                    'ticket.created' => ['{ticket_subject}', '{ticket_message}', '{ticket_client_name}', '{ticket_client_email}', '{ticket_status}', '{ticket_priority}', '{ticket_department}', '{ticket_source}', '{ticket_id}', '{client_id}', '{created_by_user_id}', '{guest_name}', '{guest_email}'],
                    'ticket_customer_replied' => ['{ticket_subject}', '{ticket_message}', '{ticket_client_name}', '{ticket_client_email}', '{ticket_status}', '{ticket_priority}', '{ticket_department}', '{ticket_source}', '{ticket_id}', '{client_id}', '{created_by_user_id}'],
                    'ticket_staff_replied' => ['{ticket_subject}', '{ticket_message}', '{ticket_client_name}', '{ticket_client_email}', '{ticket_status}', '{ticket_priority}', '{ticket_department}', '{ticket_source}', '{ticket_id}', '{client_id}', '{created_by_user_id}'],
                    'ticket_status_changed' => ['{ticket_subject}', '{ticket_status}', '{previous_status}', '{ticket_id}', '{created_by_user_id}'],
                    'on_prospect_converted' => ['{name}', '{email}', '{prospect_status}', '{prospect_id}', '{client_id}'],
                ];
                $simEventExamples = [
                    'after_client_create' => '{"client_type":"empresa","representative_count":1,"name":"Acme","email":"hola@acme.com"}',
                    'after_task_create' => '{"status":"por_hacer","priority":"media","name":"Llamada inicial","client_id":361}',
                    'on_task_completed' => '{"status":"hecha","priority":"alta","name":"Enviar propuesta","client_id":361}',
                    'prospect.inactive_72h' => '{"prospect_status":"contactado","days_inactive":4,"name":"Marta"}',
                    'on_client_inactivity_risk' => '{"risk_level":"high","days_inactive":21,"client_type":"empresa","name":"Acme","client_name":"Acme","client_email":"equipo@acme.test","client_id":44,"assigned_user_id":7,"assigned_user_name":"Lucia","assigned_user_email":"lucia@crm.test"}',
                    'on_prospect_inactivity_risk' => '{"risk_level":"medium","days_inactive":9,"prospect_status":"contactado","name":"Carlos"}',
                    'ticket.created' => '{"ticket_status":"open","ticket_priority":"alta","ticket_department":"Soporte","ticket_source":"IMAP","ticket_subject":"Error de acceso","ticket_message":"No puedo entrar en mi cuenta.","ticket_client_name":"Ana","ticket_client_email":"ana@demo.test","ticket_id":12,"client_id":33,"created_by_user_id":4,"guest_name":"Ana","guest_email":"ana@demo.test"}',
                    'ticket_customer_replied' => '{"ticket_status":"answered_customer","ticket_priority":"alta","ticket_department":"Soporte","ticket_source":"IMAP","ticket_subject":"Seguimiento","ticket_message":"Sigo esperando respuesta.","ticket_client_name":"Ana","ticket_client_email":"ana@demo.test","ticket_id":12,"client_id":33,"created_by_user_id":4}',
                    'ticket_staff_replied' => '{"ticket_status":"answered_staff","ticket_priority":"alta","ticket_department":"Soporte","ticket_source":"CRM","ticket_subject":"Seguimiento","ticket_message":"Estamos revisándolo.","ticket_client_name":"Ana","ticket_client_email":"ana@demo.test","ticket_id":12,"client_id":33,"created_by_user_id":4}',
                    'ticket_status_changed' => '{"ticket_status":"closed","previous_status":"answered_staff","ticket_subject":"Incidencia resuelta","ticket_id":12,"created_by_user_id":4}',
                    'on_prospect_converted' => '{"prospect_status":"convertido","name":"Laura","email":"laura@demo.com","prospect_id":19,"client_id":361}',
                ];
                $simHintFields = $simEventFieldHints[$simEventKey] ?? ['name', 'status', 'id'];
                $simHintTemplates = $simEventTemplateHints[$simEventKey] ?? ['{name}', '{status}', '{id}'];
                $simHintExample = $simEventExamples[$simEventKey] ?? '{"name":"Ejemplo","status":"nuevo"}';
                ?>
                <form data-trigger-modal-sim-form class="space-y-3">
                    <input type="hidden" name="_action" value="simulate_chain">
                    <input type="hidden" name="tab" value="visual">
                    <input type="hidden" name="simulate_event" value="<?php echo s((string) $simulateEventDefault); ?>">
                    <input type="hidden" name="trigger_id" value="<?php echo (int) ($visualEditingTrigger['id'] ?? 0); ?>">
                    <input type="hidden" name="name" value="<?php echo s((string) ($visualEditingTrigger['name'] ?? '')); ?>">
                    <input type="hidden" name="priority" value="<?php echo (int) ($visualEditingTrigger['priority'] ?? 10); ?>">
                    <input type="hidden" name="visual_graph_json" value="<?php echo s(json_encode($visualInitialGraph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="vb-simple-label">Se probará con</label>
                            <input type="text" readonly class="vb-simple-input text-secondary <?php echo ui_field_classes('text'); ?>" value="<?php echo s((string) ($eventOptions[$simulateEventDefault] ?? $simulateEventDefault)); ?>">
                        </div>
                        <div>
                            <label class="vb-simple-label" for="trigger-modal-sim-depth">Profundidad</label>
                            <input id="trigger-modal-sim-depth" type="number" name="simulate_depth" min="1" max="10" value="<?php echo $simulateDepthDefault; ?>" class="vb-simple-input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="md:col-span-2">
                            <label class="vb-simple-label" for="trigger-modal-sim-context">Contexto opcional</label>
                            <textarea id="trigger-modal-sim-context" name="simulate_context_json" rows="3" placeholder='{"client_type":"empresa","name":"Acme"}' class="vb-simple-input <?php echo ui_field_classes('textarea'); ?>"><?php echo s($simulateContextDefault); ?></textarea>
                            <div class="mt-3 rounded-xl border border-secondary/10 bg-neutral/30 px-4 py-3 space-y-3">
                                <div>
                                    <p class="label-mono text-[10px] text-secondary mb-2">Estas claves salen del JSON que escribes aquí para simular el caso</p>
                                    <div class="flex flex-wrap gap-2">
                                        <?php foreach ($simHintFields as $hintField): ?>
                                            <span class="px-2 py-1 rounded-md label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s((string) $hintField); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div>
                                    <p class="label-mono text-[10px] text-secondary mb-2">También puedes usarlas dentro de mensajes, tareas o textos automáticos</p>
                                    <div class="flex flex-wrap gap-2">
                                        <?php foreach ($simHintTemplates as $hintTemplate): ?>
                                            <span class="px-2 py-1 rounded-md label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s((string) $hintTemplate); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div>
                                    <p class="label-mono text-[10px] text-secondary mb-2">Ejemplo rápido</p>
                                    <code class="block rounded-md bg-surface border border-secondary/10 px-3 py-2 text-xs text-secondary break-all"><?php echo s($simHintExample); ?></code>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="flex justify-end">
                        <?php if ($canManageTriggersConfig): ?>
                            <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Volver a probar</button>
                        <?php endif; ?>
                    </div>
                </form>
                <?php if (is_array($triggers_flash) && empty($triggers_flash['ok'])): ?>
                    <div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-red-700">
                        <p class="label-mono text-[10px]"><?php echo s((string) ($triggers_flash['msg'] ?? '')); ?></p>
                    </div>
                <?php endif; ?>
                <?php if (is_array($trigger_simulation)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3">
                            <p class="label-mono text-[10px] text-emerald-700 mb-1">Se ejecutarían</p>
                            <p class="font-display font-bold text-2xl text-emerald-800"><?php echo $simWouldRun; ?></p>
                        </div>
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">
                            <p class="label-mono text-[10px] text-amber-700 mb-1">No aplicarían</p>
                            <p class="font-display font-bold text-2xl text-amber-800"><?php echo $simFiltered; ?></p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                            <p class="label-mono text-[10px] text-slate-700 mb-1">Saltadas</p>
                            <p class="font-display font-bold text-2xl text-slate-800"><?php echo $simSkipped; ?></p>
                        </div>
                    </div>
                    <div class="border border-secondary/10 rounded-md overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-neutral/30">
                                <tr>
                                    <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Nivel</th>
                                    <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Cuándo</th>
                                    <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Qué haría</th>
                                    <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Qué pasará</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-secondary/10">
                                <?php if ($simSteps === []): ?>
                                    <tr><td colspan="4" class="px-3 py-3 label-mono text-[10px] text-secondary">No se encontraron automatizaciones para este escenario.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($simSteps as $step): ?>
                                        <?php
                                        $status = (string) ($step['status'] ?? 'n/a');
                                        $reason = trim((string) ($step['reason'] ?? ''));
                                        $humanStatus = 'Sin evaluar';
                                        $humanReason = '';
                                        $resultClass = 'text-secondary';
                                        if ($status === 'would_run') {
                                            $humanStatus = 'Se ejecutará';
                                            $resultClass = 'text-emerald-700';
                                        } elseif ($status === 'filtered') {
                                            $humanStatus = 'No aplica para este caso';
                                            $resultClass = 'text-amber-700';
                                            if ($reason === 'condition_not_matched') {
                                                $humanReason = 'La condición no se cumple con este contexto.';
                                            }
                                        } elseif ($status === 'skipped') {
                                            $humanStatus = 'Se omite';
                                            $resultClass = 'text-slate-700';
                                            if ($reason === 'cycle_detected') {
                                                $humanReason = 'Se detuvo para evitar un bucle.';
                                            } elseif ($reason === 'max_event_hits') {
                                                $humanReason = 'Se alcanzó el límite de repeticiones del evento.';
                                            }
                                        }
                                        if ($humanReason === '' && preg_match('/^scheduled_in_(\d+)m$/', $reason, $m) === 1) {
                                            $humanReason = 'Queda programado para dentro de ' . (int) ($m[1] ?? 0) . ' min.';
                                        } elseif ($humanReason === '' && preg_match('/^immediate_step_(\d+)$/', $reason, $m) === 1) {
                                            $humanReason = 'Escalón inmediato #' . (int) ($m[1] ?? 0) . '.';
                                        }
                                        if ($humanReason === '' && $reason !== '') {
                                            $humanReason = $reason;
                                        }
                                        ?>
                                        <tr>
                                            <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo (int) ($step['depth'] ?? 0); ?></td>
                                            <td class="px-3 py-2 text-secondary"><?php echo s((string) ($eventOptions[(string) ($step['event'] ?? '')] ?? (string) ($step['event'] ?? ''))); ?></td>
                                            <td class="px-3 py-2 text-secondary"><?php echo s((string) ($actionOptions[(string) ($step['action'] ?? '')] ?? (string) ($step['action'] ?? ''))); ?></td>
                                            <td class="px-3 py-2 <?php echo $resultClass; ?>">
                                                <div class="font-medium"><?php echo s($humanStatus); ?></div>
                                                <?php if ($humanReason !== ''): ?>
                                                    <div class="text-xs opacity-80 mt-1"><?php echo s($humanReason); ?></div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="label-mono text-[10px] text-secondary">Pulsa `Volver a probar` para ver el resultado del escenario actual.</p>
                <?php endif; ?>
            </div>
        </div>
        <div class="vb-node-modal" data-vb-node-modal>
            <div class="absolute inset-0 bg-black/40" data-vb-close-modal></div>
            <div class="absolute inset-0 flex items-start justify-center p-4 pt-12">
                <div class="vb-node-panel bg-surface border border-secondary/20 rounded-xl shadow-2xl">
                    <div class="p-4 border-b border-secondary/10">
                        <h5 class="font-display font-bold text-primary text-lg">Añadir o sustituir paso</h5>
                        <input type="text" data-vb-node-search-modal class="mt-3 <?php echo ui_field_classes('text'); ?>" placeholder="Buscar nodos...">
                    </div>
                    <div class="p-4">
                        <div data-vb-node-list-modal class="flex flex-col gap-2"></div>
                    </div>
                    <div class="p-4 border-t border-secondary/10 flex justify-end">
                        <button type="button" data-vb-close-modal class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section data-trigger-pane="avanzado" class="border border-secondary/10 rounded-md p-4 space-y-4 <?php echo $activeTab === 'avanzado' ? '' : 'hidden'; ?>">
        <div class="flex flex-col gap-2 md:flex-row md:items-start md:justify-between">
            <div>
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Automatizaciones activas</h4>
            </div>
            <button type="button" data-trigger-open-visual data-trigger-start-empty class="<?php echo ui_button_classes('primary', 'md'); ?>">Nueva automatización</button>
        </div>
        <div class="rounded-[1.5rem] border border-secondary/10 bg-neutral/20 p-4 space-y-3">
            <div>
                <h5 class="font-display font-bold text-primary uppercase tracking-tight">Relaciones entre automatizaciones</h5>
            </div>
            <form hx-get="router.php" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <input type="hidden" name="view" value="configuracion_triggers">
                <input type="hidden" name="tab" value="avanzado">
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Situación</label>
                    <select name="graph_event" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Todas las situaciones</option>
                        <?php foreach ($graphNodeList as $evt): ?>
                            <option value="<?php echo s($evt); ?>" <?php echo $graphFilterEvent === $evt ? 'selected' : ''; ?>><?php echo s((string) ($eventOptions[$evt] ?? $evt)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Estado</label>
                    <select name="graph_state" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="all" <?php echo $graphFilterState === 'all' ? 'selected' : ''; ?>>Todas</option>
                        <option value="active" <?php echo $graphFilterState === 'active' ? 'selected' : ''; ?>>Solo activas</option>
                        <option value="paused" <?php echo $graphFilterState === 'paused' ? 'selected' : ''; ?>>Solo pausadas</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> w-full">Filtrar relaciones</button>
                </div>
            </form>
            <?php if ($filteredGraphEdges === []): ?>
                <p class="label-mono text-[10px] text-secondary">No hay relaciones encadenadas para este filtro.</p>
            <?php else: ?>
                <div class="overflow-x-auto border border-secondary/10 rounded-md">
                    <table class="w-full text-sm">
                        <thead class="bg-neutral/30">
                            <tr>
                                <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Situación inicial</th>
                                <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Continuidad</th>
                                <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Automatización</th>
                                <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-secondary/10">
                            <?php foreach ($filteredGraphEdges as $edge): ?>
                                <tr>
                                    <td class="px-3 py-2 text-secondary"><?php echo s((string) ($eventOptions[(string) ($edge['source'] ?? '')] ?? (string) ($edge['source'] ?? ''))); ?></td>
                                    <td class="px-3 py-2 text-secondary"><?php echo s((string) ($eventOptions[(string) ($edge['target'] ?? '')] ?? (string) ($edge['target'] ?? ''))); ?></td>
                                    <td class="px-3 py-2 text-secondary">
                                        <button
                                            hx-get="router.php?view=configuracion_triggers&tab=visual&visual_id=<?php echo (int) ($edge['trigger_id'] ?? 0); ?>"
                                            hx-target="<?php echo s($triggersTarget); ?>"
                                            hx-swap="innerHTML"
                                            class="label-mono text-[10px] text-tertiary hover:underline"
                                        >
                                            <?php echo s((string) ($edge['trigger_name'] ?? '')); ?>
                                        </button>
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="<?php echo !empty($edge['is_active']) ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('warning', 'soft', 'sm'); ?>">
                                            <?php echo !empty($edge['is_active']) ? 'ACTIVA' : 'PAUSADA'; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section data-trigger-pane="base" class="border border-secondary/10 rounded-md overflow-hidden <?php echo $activeTab === 'base' ? '' : 'hidden'; ?>">
        <div class="px-4 py-3 border-b border-secondary/10 bg-neutral/40">
            <div class="flex items-center gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Automatizaciones base del CRM</h4>
                <?php echo crm_config_ui_tooltip('Nacen activas para que el CRM tenga vida desde el inicio, pero siguen siendo pausables y editables.'); ?>
            </div>
        </div>
        <?php if ($systemTriggers === []): ?>
            <div class="p-4">
                <p class="label-mono text-[10px] text-secondary">No hay automatizaciones base seedadas.</p>
            </div>
        <?php else: ?>
            <div class="space-y-6 p-4">
                <?php foreach ($systemTriggerGroups as $categoryKey => $groupTriggers): ?>
                    <?php $categoryMeta = $automationCategoryCatalog[$categoryKey] ?? $automationCategoryCatalog['general']; ?>
                    <section class="space-y-3">
                        <div class="flex flex-col gap-1 md:flex-row md:items-end md:justify-between">
                            <div>
                                <h5 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s((string) ($categoryMeta['label'] ?? 'General')); ?></h5>
                                <p class="text-sm text-secondary"><?php echo s((string) ($categoryMeta['description'] ?? '')); ?></p>
                            </div>
                            <span class="label-mono text-[10px] text-secondary"><?php echo count($groupTriggers); ?> automatización(es) base</span>
                        </div>
                        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                            <?php foreach ($groupTriggers as $trigger): ?>
                                <?php
                                $id = (int) ($trigger['id'] ?? 0);
                                $isActive = (int) ($trigger['is_active'] ?? 0) === 1;
                                $event = (string) ($trigger['event'] ?? '');
                                $action = (string) ($trigger['action'] ?? '');
                                $runSummary = $triggerRunSummaryById[$id] ?? null;
                                $lastStatus = strtolower(trim((string) ($runSummary['last_status'] ?? '')));
                                $lastMessage = trim((string) ($runSummary['last_message'] ?? ''));
                                $lastAt = trim((string) ($runSummary['last_at'] ?? ''));
                                $lastClass = ui_badge_classes('neutral', 'soft', 'sm');
                                if ($lastStatus === 'executed') {
                                    $lastClass = ui_badge_classes('info', 'soft', 'sm');
                                } elseif ($lastStatus === 'failed') {
                                    $lastClass = ui_badge_classes('danger', 'soft', 'sm');
                                } elseif ($lastStatus === 'no_op') {
                                    $lastClass = ui_badge_classes('warning', 'soft', 'sm');
                                }
                                $systemMeta = $systemTriggerCatalog[(string) ($trigger['name'] ?? '')] ?? null;
                                $displayTitle = (string) ($systemMeta['title'] ?? (string) ($trigger['name'] ?? ''));
                                $displaySummary = (string) ($systemMeta['summary'] ?? '');
                                $displayImpact = (string) ($systemMeta['impact'] ?? '');
                                $actionParams = trigger_safe_json_decode((string) ($trigger['action_params_json'] ?? ''));
                                $escalationChannels = $action === 'run_escalation' ? trigger_escalation_channels($actionParams) : [];
                                ?>
                                <article class="rounded-[1.5rem] border border-secondary/10 bg-surface/70 p-4 space-y-4">
                                    <div class="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
                                        <div class="space-y-2">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <h6 class="font-display font-bold text-primary text-lg"><?php echo s($displayTitle); ?></h6>
                                                <span class="<?php echo ui_badge_classes('slate', 'soft', 'sm'); ?>">BASE</span>
                                                <span class="<?php echo $isActive ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('warning', 'soft', 'sm'); ?>">
                                                    <?php echo $isActive ? 'ACTIVA' : 'PAUSADA'; ?>
                                                </span>
                                            </div>
                                            <?php if ($displaySummary !== ''): ?>
                                                <p class="text-sm text-secondary"><?php echo s($displaySummary); ?></p>
                                            <?php endif; ?>
                                            <p class="text-sm text-secondary">
                                                <span class="font-medium text-primary"><?php echo s((string) ($eventOptions[$event] ?? $event)); ?></span>
                                                <?php echo ' -> '; ?>
                                                <span class="font-medium text-primary"><?php echo s((string) ($actionOptions[$action] ?? $action)); ?></span>
                                            </p>
                                            <?php if ($escalationChannels !== []): ?>
                                                <div class="flex flex-wrap gap-1.5">
                                                    <?php foreach ($escalationChannels as $channelLabel): ?>
                                                        <span class="<?php echo ui_badge_classes('violet', 'soft', 'sm'); ?>"><?php echo s($channelLabel); ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($displayImpact !== ''): ?>
                                                <p class="label-mono text-[10px] text-secondary">Impacto: <?php echo s($displayImpact); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-3 xl:justify-end">
                                            <?php if ($canManageTriggersConfig): ?>
                                            <?php if ($canManageTriggersConfig): ?>
                                                <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML">
                                                    <input type="hidden" name="_action" value="toggle_trigger">
                                                    <input type="hidden" name="trigger_id" value="<?php echo $id; ?>">
                                                    <input type="hidden" name="tab" value="base">
                                                    <button type="submit" class="label-mono text-[10px] <?php echo $isActive ? 'text-amber-700' : 'text-emerald-700'; ?> hover:underline">
                                                        <?php echo $isActive ? 'Pausar' : 'Activar'; ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php endif; ?>
                                            <button
                                                hx-get="router.php?view=configuracion_triggers&tab=visual&visual_id=<?php echo $id; ?>"
                                                hx-target="<?php echo s($triggersTarget); ?>"
                                                hx-swap="innerHTML"
                                                class="label-mono text-[10px] text-primary hover:underline"
                                            >
                                                Editar
                                            </button>
                                            <?php if ($canManageTriggersConfig): ?>
                                            <?php if ($canManageTriggersConfig): ?>
                                                <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML" hx-confirm="¿Eliminar este trigger?">
                                                    <input type="hidden" name="_action" value="delete_trigger">
                                                    <input type="hidden" name="trigger_id" value="<?php echo $id; ?>">
                                                    <input type="hidden" name="tab" value="base">
                                                    <button type="submit" class="label-mono text-[10px] text-red-700 hover:underline">Eliminar</button>
                                                </form>
                                            <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-[1fr_auto] gap-3 items-start">
                                        <div class="space-y-2">
                                            <p class="label-mono text-[10px] text-secondary">Actividad reciente</p>
                                            <?php if ($lastStatus !== ''): ?>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="<?php echo $lastClass; ?>"><?php echo s($lastStatus); ?></span>
                                                    <?php if ($lastAt !== ''): ?>
                                                        <span class="label-mono text-[9px] text-secondary"><?php echo s($lastAt); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($lastMessage !== ''): ?>
                                                    <p class="text-sm text-secondary"><?php echo s(mb_substr($lastMessage, 0, 120, 'UTF-8')); ?></p>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <p class="text-sm text-secondary">Sin actividad reciente.</p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="<?php echo ui_badge_classes('sky', 'soft', 'sm'); ?>">OK <?php echo (int) ($runSummary['executed_24h'] ?? 0); ?></span>
                                            <span class="<?php echo ui_badge_classes('slate', 'soft', 'sm'); ?>">NO-OP <?php echo (int) ($runSummary['noop_24h'] ?? 0); ?></span>
                                            <span class="<?php echo ui_badge_classes('rose', 'soft', 'sm'); ?>">FAIL <?php echo (int) ($runSummary['failed_24h'] ?? 0); ?></span>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section data-trigger-pane="personalizadas" class="border border-secondary/10 rounded-md overflow-hidden <?php echo $activeTab === 'personalizadas' ? '' : 'hidden'; ?>">
        <div class="px-4 py-3 border-b border-secondary/10 bg-neutral/40 flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
            <div>
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Automatizaciones personalizadas</h4>
                <p class="label-mono text-[10px] text-secondary">Reglas editables del equipo sobre el motor del CRM.</p>
            </div>
            <button type="button" data-trigger-open-visual data-trigger-start-empty class="<?php echo ui_button_classes('primary', 'md'); ?>">Nueva automatización</button>
        </div>
        <?php if ($customTriggers === []): ?>
            <div class="p-4">
                <p class="label-mono text-[10px] text-secondary">No hay automatizaciones personalizadas todavía.</p>
            </div>
        <?php else: ?>
            <div class="divide-y divide-secondary/10">
                <?php foreach ($customTriggers as $trigger): ?>
                    <?php
                    $id = (int) ($trigger['id'] ?? 0);
                    $isActive = (int) ($trigger['is_active'] ?? 0) === 1;
                    $event = (string) ($trigger['event'] ?? '');
                    $action = (string) ($trigger['action'] ?? '');
                    $actionParams = trigger_safe_json_decode((string) ($trigger['action_params_json'] ?? ''));
                    $escalationChannels = $action === 'run_escalation' ? trigger_escalation_channels($actionParams) : [];
                    $runSummary = $triggerRunSummaryById[$id] ?? null;
                    $lastStatus = strtolower(trim((string) ($runSummary['last_status'] ?? '')));
                    $lastMessage = trim((string) ($runSummary['last_message'] ?? ''));
                    $lastAt = trim((string) ($runSummary['last_at'] ?? ''));
                    $lastClass = ui_badge_classes('neutral', 'soft', 'sm');
                    if ($lastStatus === 'executed') {
                        $lastClass = ui_badge_classes('info', 'soft', 'sm');
                    } elseif ($lastStatus === 'failed') {
                        $lastClass = ui_badge_classes('danger', 'soft', 'sm');
                    } elseif ($lastStatus === 'no_op') {
                        $lastClass = ui_badge_classes('warning', 'soft', 'sm');
                    }
                    ?>
                    <article class="p-4 space-y-3">
                        <div class="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
                            <div class="space-y-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h5 class="font-display font-bold text-primary text-lg"><?php echo s((string) ($trigger['name'] ?? '')); ?></h5>
                                    <span class="<?php echo ui_badge_classes('violet', 'soft', 'sm'); ?>">CUSTOM</span>
                                    <span class="<?php echo $isActive ? ui_badge_classes('success', 'soft', 'sm') : ui_badge_classes('warning', 'soft', 'sm'); ?>">
                                        <?php echo $isActive ? 'ACTIVA' : 'PAUSADA'; ?>
                                    </span>
                                </div>
                                <p class="text-sm text-secondary">
                                    <span class="font-medium text-primary"><?php echo s((string) ($eventOptions[$event] ?? $event)); ?></span>
                                    <?php echo ' -> '; ?>
                                    <span class="font-medium text-primary"><?php echo s((string) ($actionOptions[$action] ?? $action)); ?></span>
                                </p>
                                <?php if ($escalationChannels !== []): ?>
                                    <div class="flex flex-wrap gap-1.5">
                                        <?php foreach ($escalationChannels as $channelLabel): ?>
                                            <span class="<?php echo ui_badge_classes('violet', 'soft', 'sm'); ?>"><?php echo s($channelLabel); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="flex flex-wrap items-center gap-3 xl:justify-end">
                                <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML">
                                    <input type="hidden" name="_action" value="toggle_trigger">
                                    <input type="hidden" name="trigger_id" value="<?php echo $id; ?>">
                                    <input type="hidden" name="tab" value="personalizadas">
                                    <button type="submit" class="label-mono text-[10px] <?php echo $isActive ? 'text-amber-700' : 'text-emerald-700'; ?> hover:underline">
                                        <?php echo $isActive ? 'Pausar' : 'Activar'; ?>
                                    </button>
                                </form>
                                <button
                                    hx-get="router.php?view=configuracion_triggers&tab=visual&visual_id=<?php echo $id; ?>"
                                    hx-target="<?php echo s($triggersTarget); ?>"
                                    hx-swap="innerHTML"
                                    class="label-mono text-[10px] text-primary hover:underline"
                                >
                                    Editar
                                </button>
                                <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML" hx-confirm="¿Eliminar este trigger?">
                                    <input type="hidden" name="_action" value="delete_trigger">
                                    <input type="hidden" name="trigger_id" value="<?php echo $id; ?>">
                                    <input type="hidden" name="tab" value="personalizadas">
                                    <button type="submit" class="label-mono text-[10px] text-red-700 hover:underline">Eliminar</button>
                                </form>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-[1fr_auto] gap-3 items-start">
                            <div class="space-y-2">
                                <p class="label-mono text-[10px] text-secondary">Actividad reciente</p>
                                <?php if ($lastStatus !== ''): ?>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="<?php echo $lastClass; ?>"><?php echo s($lastStatus); ?></span>
                                        <?php if ($lastAt !== ''): ?>
                                            <span class="label-mono text-[9px] text-secondary"><?php echo s($lastAt); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($lastMessage !== ''): ?>
                                        <p class="text-sm text-secondary"><?php echo s(mb_substr($lastMessage, 0, 120, 'UTF-8')); ?></p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-sm text-secondary">Sin actividad reciente.</p>
                                <?php endif; ?>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="<?php echo ui_badge_classes('sky', 'soft', 'sm'); ?>">OK <?php echo (int) ($runSummary['executed_24h'] ?? 0); ?></span>
                                <span class="<?php echo ui_badge_classes('slate', 'soft', 'sm'); ?>">NO-OP <?php echo (int) ($runSummary['noop_24h'] ?? 0); ?></span>
                                <span class="<?php echo ui_badge_classes('rose', 'soft', 'sm'); ?>">FAIL <?php echo (int) ($runSummary['failed_24h'] ?? 0); ?></span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section data-trigger-pane="historial" class="border border-secondary/10 rounded-md p-4 space-y-4 <?php echo $activeTab === 'historial' ? '' : 'hidden'; ?>">
        <div>
            <h4 class="font-display font-bold text-primary uppercase tracking-tight">Historial de ejecuciones</h4>
            <p class="label-mono text-[10px] text-secondary">Últimos ciclos del motor con resultado real por evento y acción.</p>
        </div>
        <form data-core-select-engine="native" hx-get="router.php" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-5 gap-3">
            <input type="hidden" name="view" value="configuracion_triggers">
            <input type="hidden" name="tab" value="historial">
            <input type="hidden" name="run_page" value="1">
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Estado</label>
                <select name="run_status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="" <?php echo $triggerRunsStatus === '' ? 'selected' : ''; ?>>Todos</option>
                    <option value="executed" <?php echo $triggerRunsStatus === 'executed' ? 'selected' : ''; ?>>OK</option>
                    <option value="no_op" <?php echo $triggerRunsStatus === 'no_op' ? 'selected' : ''; ?>>No-op</option>
                    <option value="failed" <?php echo $triggerRunsStatus === 'failed' ? 'selected' : ''; ?>>Fail</option>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Evento</label>
                <input type="text" name="run_event" value="<?php echo s($triggerRunsEvent); ?>" placeholder="ticket.created" class="<?php echo ui_field_classes('text'); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Desde</label>
                <input type="text" name="run_date_from" value="<?php echo s($triggerRunsDateFrom); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Hasta</label>
                <input type="text" name="run_date_to" value="<?php echo s($triggerRunsDateTo); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="flex items-end">
                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> w-full">Filtrar</button>
            </div>
        </form>
        <div class="flex flex-wrap items-center justify-end gap-2">
            <?php if ($canExportTriggersConfig): ?>
                <a href="<?php echo s($buildTriggerHistoryRouterUrl(['export_runs' => 'csv'])); ?>" class="px-3 py-1.5 rounded-md border border-tertiary/30 label-mono text-[10px] text-tertiary hover:bg-tertiary/10">Exportar CSV</a>
            <?php endif; ?>
            <button
                type="button"
                hx-get="<?php echo s($buildTriggerHistoryRouterUrl([
                    'run_status' => null,
                    'run_event' => null,
                    'run_date_from' => null,
                    'run_date_to' => null,
                    'run_limit' => 25,
                    'run_page' => 1,
                ])); ?>"
                hx-target="<?php echo s($triggersTarget); ?>"
                hx-swap="innerHTML"
                class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
            >
                Restablecer vista
            </button>
        </div>
        <?php if ($canManageTriggersConfig): ?>
            <?php ob_start(); ?>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <input type="hidden" name="_action" value="purge_run_history_range">
                    <input type="hidden" name="tab" value="historial">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Borrar desde</label>
                        <input type="text" name="purge_run_date_from" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Borrar hasta</label>
                        <input type="text" name="purge_run_date_to" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" hx-confirm="¿Eliminar ejecuciones del rango indicado?" class="<?php echo ui_button_classes('danger', 'sm'); ?> w-full">Borrar por fecha</button>
                    </div>
                </form>
                <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <input type="hidden" name="_action" value="purge_run_history_keep_latest">
                    <input type="hidden" name="tab" value="historial">
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Cuántas ejecuciones conservar</label>
                        <input type="number" min="0" step="1" name="keep_latest_runs" value="1000" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" hx-confirm="Se conservarán sólo las ejecuciones más recientes que indicas y el resto se borrará. ¿Seguir?" class="<?php echo ui_button_classes('secondary', 'sm'); ?> w-full">Borrar las más antiguas</button>
                    </div>
                </form>
            </div>
            <?php echo crm_config_ui_danger_zone(
                'Borrar historial de ejecuciones',
                'Se pierde el registro de qué hizo cada automatización y cuándo. No se puede recuperar.',
                (string) ob_get_clean()
            ); ?>
        <?php endif; ?>
        <div class="border border-secondary/10 rounded-md overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-neutral/30">
                    <tr>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Fecha</th>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Evento</th>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Automatización</th>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Acción</th>
                        <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Resultado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($recentTriggerRuns === []): ?>
                        <tr><td colspan="5" class="px-3 py-3 label-mono text-[10px] text-secondary">Sin ejecuciones registradas todavía.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentTriggerRuns as $runRow): ?>
                            <?php
                            $runTriggerId = (int) ($runRow['trigger_id'] ?? 0);
                            $runTrigger = $triggersById[$runTriggerId] ?? null;
                            $runStatus = strtolower(trim((string) ($runRow['status'] ?? '')));
                            $runStatusClass = ui_badge_classes('neutral', 'soft', 'sm');
                            if ($runStatus === 'executed') {
                                $runStatusClass = ui_badge_classes('info', 'soft', 'sm');
                            } elseif ($runStatus === 'failed') {
                                $runStatusClass = ui_badge_classes('danger', 'soft', 'sm');
                            } elseif ($runStatus === 'no_op') {
                                $runStatusClass = ui_badge_classes('warning', 'soft', 'sm');
                            }
                            ?>
                            <tr>
                                <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($runRow['created_at'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-secondary"><?php echo s((string) ($eventOptions[(string) ($runRow['event_name'] ?? '')] ?? (string) ($runRow['event_name'] ?? ''))); ?></td>
                                <td class="px-3 py-2 text-secondary">
                                    <?php if (is_array($runTrigger)): ?>
                                        <?php echo s((string) ($runTrigger['name'] ?? '')); ?>
                                    <?php elseif ($runTriggerId > 0): ?>
                                        #<?php echo $runTriggerId; ?>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2 text-secondary"><?php echo s((string) ($actionOptions[(string) ($runRow['action_name'] ?? '')] ?? (string) ($runRow['action_name'] ?? ''))); ?></td>
                                <td class="px-3 py-2">
                                    <span class="<?php echo $runStatusClass; ?>"><?php echo s($runStatus !== '' ? $runStatus : 'n/a'); ?></span>
                                    <?php if (trim((string) ($runRow['message'] ?? '')) !== ''): ?>
                                        <div class="text-xs text-secondary mt-1"><?php echo s(mb_substr((string) ($runRow['message'] ?? ''), 0, 140, 'UTF-8')); ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $triggerRunsPerPageControl = '<select id="trigger-runs-per-page" data-core-select data-core-select-engine="native" data-core-select-search="false" data-core-select-placeholder="Por página" class="' . ui_field_classes('select', 'md', 'auto') . '">';
        foreach ([10, 25, 50, 100, 200] as $limitOption) {
            $selected = $triggerRunsLimit === $limitOption ? ' selected' : '';
            $triggerRunsPerPageControl .= '<option value="' . $limitOption . '"' . $selected . '>' . $limitOption . '</option>';
        }
        $triggerRunsPerPageControl .= '</select>';
        $prevRunsPage = max(1, $triggerRunsPage - 1);
        $nextRunsPage = min($triggerRunsPages, $triggerRunsPage + 1);
        $triggerRunsNav = '<a href="' . s($buildTriggerHistoryRouterUrl(['run_page' => $prevRunsPage])) . '" hx-get="' . s($buildTriggerHistoryRouterUrl(['run_page' => $prevRunsPage])) . '" hx-target="' . s($triggersTarget) . '" hx-swap="innerHTML" class="px-4 h-10 inline-flex items-center rounded-md border border-secondary/20 label-mono text-[10px] text-primary ' . ($triggerRunsPage <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-neutral') . '">Anterior</a>';
        $triggerRunsNav .= '<span class="px-4 h-10 inline-flex items-center rounded-md border border-secondary/10 bg-surface label-mono text-[10px] text-secondary">Página ' . (int) $triggerRunsPage . ' / ' . (int) $triggerRunsPages . '</span>';
        $triggerRunsNav .= '<a href="' . s($buildTriggerHistoryRouterUrl(['run_page' => $nextRunsPage])) . '" hx-get="' . s($buildTriggerHistoryRouterUrl(['run_page' => $nextRunsPage])) . '" hx-target="' . s($triggersTarget) . '" hx-swap="innerHTML" class="px-4 h-10 inline-flex items-center rounded-md border border-secondary/20 label-mono text-[10px] text-primary ' . ($triggerRunsPage >= $triggerRunsPages ? 'pointer-events-none opacity-40' : 'hover:bg-neutral') . '">Siguiente</a>';
        $tableFooterSummary = 'Mostrando ' . ($triggerRunsTotal > 0 ? (int) ($triggerRunsOffset + 1) : 0) . '-' . (int) min($triggerRunsOffset + $triggerRunsLimit, $triggerRunsTotal) . ' de ' . (int) $triggerRunsTotal . ' ejecuciones';
        $tableFooterPerPageControl = $triggerRunsPerPageControl;
        $tableFooterNav = $triggerRunsNav;
        $tableFooterClass = 'mt-4';
        include __DIR__ . '/partials/core_table_footer.php';
        ?>
    </section>

    <section data-trigger-pane="avanzado" class="hidden border border-secondary/10 rounded-md p-4 space-y-4 <?php echo $activeTab === 'avanzado' ? '' : 'hidden'; ?>">
        <div>
            <h4 class="font-display font-bold text-primary uppercase tracking-tight">Simular cadena (dry-run)</h4>
            <p class="label-mono text-[10px] text-secondary">No ejecuta acciones reales. Solo evalúa qué triggers se dispararían y detecta cortes por ciclo/límites.</p>
        </div>
        <?php if ($canManageTriggersConfig): ?>
            <form hx-post="router.php?view=configuracion_triggers" hx-target="<?php echo s($triggersTarget); ?>" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <input type="hidden" name="_action" value="simulate_chain">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Evento inicial</label>
                    <select name="simulate_event" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($eventOptions as $value => $label): ?>
                            <option value="<?php echo s((string) $value); ?>" <?php echo $simulateEventDefault === $value ? 'selected' : ''; ?>><?php echo s((string) $label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Profundidad máxima</label>
                    <input type="number" name="simulate_depth" min="1" max="10" value="<?php echo $simulateDepthDefault; ?>" class="<?php echo ui_field_classes('text'); ?>">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> w-full">Simular</button>
                </div>
                <div class="md:col-span-3">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Contexto (JSON, opcional)</label>
                    <textarea name="simulate_context_json" rows="3" placeholder='{"client_type":"empresa","name":"Acme"}' class="<?php echo ui_field_classes('textarea'); ?>"><?php echo s($simulateContextDefault); ?></textarea>
                </div>
            </form>
        <?php else: ?>
            <p class="text-sm text-secondary">Necesitas `configuracion_triggers.gestionar` para lanzar simulaciones o ejecutar automatizaciones manuales.</p>
        <?php endif; ?>
        <?php if (is_array($trigger_simulation)): ?>
            <?php $simSteps = is_array($trigger_simulation['steps'] ?? null) ? $trigger_simulation['steps'] : []; ?>
            <?php if ($canExportSimulation): ?>
                <div class="flex gap-2">
                    <a href="router.php?view=configuracion_triggers&export_sim=json" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Exportar JSON</a>
                    <a href="router.php?view=configuracion_triggers&export_sim=csv" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Exportar CSV</a>
                </div>
            <?php endif; ?>
            <div class="border border-secondary/10 rounded-md overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-neutral/30">
                        <tr>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Depth</th>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Evento</th>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Disparador</th>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Acción</th>
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary">Resultado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if ($simSteps === []): ?>
                            <tr><td colspan="5" class="px-3 py-3 label-mono text-[10px] text-secondary">No se encontraron pasos para ese escenario.</td></tr>
                        <?php else: ?>
                            <?php foreach ($simSteps as $step): ?>
                                <?php
                                $status = (string) ($step['status'] ?? 'n/a');
                                $resultClass = $status === 'would_run' ? 'text-emerald-700' : ($status === 'filtered' || $status === 'skipped' ? 'text-amber-700' : 'text-secondary');
                                $reason = trim((string) ($step['reason'] ?? ''));
                                ?>
                                <tr>
                                    <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo (int) ($step['depth'] ?? 0); ?></td>
                                    <td class="px-3 py-2 label-mono text-[10px] text-primary"><?php echo s((string) ($step['event'] ?? '')); ?></td>
                                    <td class="px-3 py-2 text-secondary">
                                        <?php if ((int) ($step['trigger_id'] ?? 0) > 0): ?>
                                            #<?php echo (int) ($step['trigger_id'] ?? 0); ?> · <?php echo s((string) ($step['trigger_name'] ?? '')); ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($step['action'] ?? '')); ?></td>
                                    <td class="px-3 py-2 <?php echo $resultClass; ?>">
                                        <?php echo s($status); ?><?php echo $reason !== '' ? ' · ' . s($reason) : ''; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>


</div>

<script>
(() => {
    const tabButtons = Array.from(document.querySelectorAll('[data-trigger-tab-btn]'));
    const tabPanes = Array.from(document.querySelectorAll('[data-trigger-pane]'));
    let currentTab = <?php echo json_encode($activeTab, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const applyTab = () => {
        tabPanes.forEach((pane) => {
            const paneTab = String(pane.getAttribute('data-trigger-pane') || '');
            pane.classList.toggle('hidden', paneTab !== currentTab);
        });
        tabButtons.forEach((btn) => {
            const tab = String(btn.getAttribute('data-trigger-tab-btn') || '');
            const active = tab === currentTab;
            // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    };
    tabButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            currentTab = String(btn.getAttribute('data-trigger-tab-btn') || 'resumen');
            applyTab();
        });
    });
    window.triggerTabsApi = {
        open(tab) {
            currentTab = String(tab || 'resumen');
            applyTab();
        },
        current() {
            return currentTab;
        },
    };
    applyTab();

    document.querySelectorAll('[data-copy-input]').forEach((button) => {
        button.addEventListener('click', async () => {
            const id = String(button.getAttribute('data-copy-input') || '').trim();
            if (!id) return;
            const input = document.getElementById(id);
            if (!(input instanceof HTMLInputElement)) return;
            const value = String(input.value || '');
            if (!value) return;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(value);
                } else {
                    input.select();
                    document.execCommand('copy');
                    input.setSelectionRange(0, 0);
                }
                const original = button.textContent;
                button.textContent = 'Copiado';
                setTimeout(() => {
                    button.textContent = original;
                }, 1200);
            } catch (e) {
            }
        });
    });

})();
</script>
<script src="assets/vendor/drawflow/drawflow.min.js?v=1"></script>
<script>
(() => {
    let editor = null;
    /*
     * La piel de los campos del nodo viaja como DATO, igual que el catalogo y
     * las opciones de arriba: el literal de la primitiva no puede vivir dentro
     * de un `<script>`. El escalon `node` reproduce la geometria que la hoja
     * de esta vista imponia -8 px de relleno, 12 px de cuerpo, 38 de alto-, de
     * modo que el lienzo no se mueve y el color pasa a salir del tema.
     */
    const nodeFieldSkin = <?php echo json_encode([
        'field_text' => ui_field_classes('text', 'node'),
        'field_select' => ui_field_classes('select', 'node'),
        'field_textarea' => ui_field_classes('textarea', 'node'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const nodeCatalog = <?php echo json_encode($automationNodeCatalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || [];
    const visualInitialGraph = <?php echo json_encode($visualInitialGraph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
    const isVisualEditing = <?php echo $visualEditingId > 0 ? 'true' : 'false'; ?>;
    const eventOptions = <?php echo json_encode($eventOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const actionOptions = <?php echo json_encode($actionOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const conditionOptions = <?php echo json_encode($conditionOperatorOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const conditionFieldOptions = {
        client_type: 'Tipo de cliente',
        lifecycle_stage: 'Etapa cliente',
        email: 'Email',
        status: 'Estado',
        priority: 'Prioridad',
        name: 'Nombre',
        ticket_message: 'Mensaje ticket',
        ticket_status: 'Estado ticket',
        prospect_status: 'Estado lead',
        risk_level: 'Nivel de riesgo',
        days_inactive: 'Días inactivo',
    };
    const eventConditionFieldMap = {
        after_client_create: ['client_type', 'representative_count', 'lifecycle_stage', 'email', 'name', 'status'],
        on_prospect_converted: ['prospect_status', 'name', 'email'],
        on_task_completed: ['status', 'priority', 'name'],
        after_task_create: ['status', 'priority', 'name'],
        after_note_create: ['name', 'status'],
        after_client_note_create: ['client_type', 'name', 'status'],
        task_overdue: ['status', 'priority', 'name'],
        prospect_inactive_72h: ['prospect_status', 'days_inactive', 'name', 'email'],
        on_client_inactivity_risk: ['risk_level', 'days_inactive', 'client_type', 'name', 'client_name', 'client_email', 'assigned_user_id', 'assigned_user_name'],
        on_prospect_inactivity_risk: ['risk_level', 'days_inactive', 'prospect_status', 'name'],
        ticket_created: ['ticket_message', 'ticket_status', 'priority', 'ticket_priority', 'ticket_department', 'ticket_source', 'ticket_client_name', 'ticket_client_email'],
        ticket_customer_replied: ['ticket_message', 'ticket_status', 'priority', 'ticket_priority', 'ticket_department', 'ticket_source', 'ticket_client_name', 'ticket_client_email'],
        ticket_staff_replied: ['ticket_message', 'ticket_status', 'priority', 'ticket_priority', 'ticket_department', 'ticket_source', 'ticket_client_name', 'ticket_client_email'],
        ticket_status_changed: ['ticket_status', 'previous_status', 'priority'],
    };
    const conditionFieldValueOptions = {
        client_type: ['persona', 'autonomo', 'empresa'],
        lifecycle_stage: ['lead', 'prospecto', 'cliente', 'cliente_activo'],
        status: ['nuevo', 'contactado', 'calificado', 'perdido', 'convertido', 'open', 'answered_customer', 'answered_staff', 'closed'],
        priority: ['baja', 'media', 'alta'],
        ticket_status: ['open', 'answered_customer', 'answered_staff', 'closed'],
        prospect_status: ['nuevo', 'contactado', 'calificado', 'perdido', 'convertido'],
        risk_level: ['low', 'medium', 'high'],
    };
    const quickTemplates = {
        notify_client_create: {
            name: 'Aviso al crear cliente',
            priority: 10,
            state: {
                trigger: { event: 'after_client_create' },
                condition: null,
                action: { action: 'send_notification', params_json: '{"message":"Nuevo cliente: {name}","type":"info"}' },
            },
        },
        client_followup_task: {
            name: 'Tarea de seguimiento tras alta',
            priority: 20,
            state: {
                trigger: { event: 'after_client_create' },
                condition: null,
                action: { action: 'create_task', params_json: '{"title":"Seguimiento de {name}","description":"Revisar alta y primer contacto.","status":"por_hacer","priority":"media"}' },
            },
        },
        inactive_lead_alert: {
            name: 'Aviso de lead inactivo 72h',
            priority: 20,
            state: {
                trigger: { event: 'prospect.inactive_72h' },
                condition: { field: 'prospect_status', operator: 'ne', value: 'convertido' },
                action: { action: 'send_notification', params_json: '{"message":"Lead inactivo 72h: {name}","type":"warning"}' },
            },
        },
        overdue_task_escalation: {
            name: 'Escalado de tarea vencida',
            priority: 25,
            state: {
                trigger: { event: 'task.overdue' },
                condition: null,
                action: { action: 'run_escalation', params_json: '{"steps":[{"action":"send_notification","delay_minutes":0,"params":{"message":"Tarea vencida: {title}","type":"warning","user_id":"{assigned_user_id}","href":"router.php?view=tareas&modo=lista","skip_push":1}},{"action":"send_push_notification","delay_minutes":15,"params":{"title":"Tarea vencida","body":"Seguimos sin respuesta sobre {title}","user_id":"{assigned_user_id}","href":"router.php?view=tareas&modo=lista","_refresh_entity":"task"}},{"action":"escalate_task","delay_minutes":120,"params":{"task_id":"{task_id}","priority":"alta","_refresh_entity":"task"}}]}' },
            },
        },
    };

    const esc = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const selectHtml = (name, source, value = '') => {
        let opts = Object.keys(source).map((k) => {
            const selected = String(k) === String(value) ? ' selected' : '';
            return '<option value="' + esc(k) + '"' + selected + '>' + esc(source[k]) + '</option>';
        }).join('');
        if (value !== '' && !Object.prototype.hasOwnProperty.call(source, String(value))) {
            opts = '<option value="' + esc(value) + '" selected>' + esc(value) + ' (legacy)</option>' + opts;
        }
        return '<label>' + name + '</label><select class="' + nodeFieldSkin.field_select + '" df-' + name.toLowerCase().replace(/[^a-z0-9_]/g, '_') + '>' + opts + '</select>';
    };
    const conditionValueFieldHtml = (field = '', value = '') => {
        const values = conditionFieldValueOptions[String(field)] || null;
        if (Array.isArray(values) && values.length > 0) {
            const opts = values.map((v) => '<option value="' + esc(v) + '"' + (String(v) === String(value) ? ' selected' : '') + '>' + esc(v) + '</option>').join('');
            const legacyOpt = (String(value).trim() !== '' && values.indexOf(String(value)) === -1)
                ? '<option value="' + esc(value) + '" selected>' + esc(value) + ' (legacy)</option>'
                : '';
            return '<label class="vb-simple-label" for="trigger-simple-condition-value">Valor</label><select id="trigger-simple-condition-value" class="vb-simple-select <?php echo ui_field_classes('select'); ?>" df-value>' + legacyOpt + opts + '</select>';
        }
        return '<label class="vb-simple-label" for="trigger-simple-condition-value">Valor</label><input id="trigger-simple-condition-value" type="text" class="vb-simple-input <?php echo ui_field_classes('text'); ?>" df-value value="' + esc(value) + '" placeholder="Ej. empresa">';
    };

    const triggerNodeHtml = (eventValue = 'after_client_create') => (
        '<div class="df-node"><div class="title-box">Disparador</div><div class="box">'
        + selectHtml('event', eventOptions, eventValue)
        + '</div></div>'
    );
    const conditionNodeHtml = (field = '', operator = 'eq', value = '', allowedFields = null) => (
        '<div class="df-node"><div class="title-box">Condición</div><div class="box">'
        + selectHtml('field', (() => {
            if (!Array.isArray(allowedFields) || allowedFields.length === 0) return conditionFieldOptions;
            const filtered = {};
            allowedFields.forEach((f) => {
                if (Object.prototype.hasOwnProperty.call(conditionFieldOptions, f)) {
                    filtered[f] = conditionFieldOptions[f];
                }
            });
            return Object.keys(filtered).length > 0 ? filtered : conditionFieldOptions;
        })(), field)
        + selectHtml('operator', conditionOptions, operator)
        + '<div data-condition-value-wrap>' + (() => {
            const values = conditionFieldValueOptions[String(field)] || null;
            if (Array.isArray(values) && values.length > 0) {
                const opts = values.map((v) => '<option value="' + esc(v) + '"' + (String(v) === String(value) ? ' selected' : '') + '>' + esc(v) + '</option>').join('');
                const legacyOpt = (String(value).trim() !== '' && values.indexOf(String(value)) === -1)
                    ? '<option value="' + esc(value) + '" selected>' + esc(value) + ' (legacy)</option>'
                    : '';
                return '<label>value</label><select class="' + nodeFieldSkin.field_select + '" df-value>' + legacyOpt + opts + '</select>';
            }
            return '<label>value</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-value value="' + String(value).replace(/"/g, '&quot;') + '" placeholder="empresa">';
        })() + '</div>'
        + '</div></div>'
    );
    const parseActionParams = (paramsRaw) => {
        if (typeof paramsRaw !== 'string' || paramsRaw.trim() === '') return {};
        try {
            const parsed = JSON.parse(paramsRaw);
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (e) {
            return {};
        }
    };

    const actionFieldsHtml = (actionValue = 'send_notification', params = {}) => {
        if (actionValue === 'send_notification') {
            return ''
                + '<label>mensaje</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-message value="' + esc(params.message || '') + '" placeholder="Nuevo cliente: {name}">'
                + '<label>tipo</label>' + selectHtml('type', { info: 'Info', success: 'Success', warning: 'Warning', error: 'Error' }, String(params.type || 'info'))
                + '<label>enlace (opcional)</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-href value="' + esc(params.href || '') + '" placeholder="admin.php?view=...">'
                + '<label>usuario_id (opcional)</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-user_id value="' + esc(params.user_id || '') + '" placeholder="123 o {assigned_user_id}">';
        }
        if (actionValue === 'create_task') {
            return ''
                + '<label>titulo</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-title value="' + esc(params.title || '') + '" placeholder="Seguimiento de {name}">'
                + '<label>descripcion</label><textarea class="' + nodeFieldSkin.field_textarea + '" df-description placeholder="Detalle de tarea...">' + esc(params.description || '') + '</textarea>'
                + '<label>estado</label>' + selectHtml('status', { por_hacer: 'Por hacer', en_progreso: 'En progreso', review: 'Review', realizada: 'Realizada' }, String(params.status || 'por_hacer'))
                + '<label>prioridad</label>' + selectHtml('priority', { baja: 'Baja', media: 'Media', alta: 'Alta' }, String(params.priority || 'media'))
                + '<label>fecha limite (opcional)</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-due_at value="' + esc(params.due_at || '') + '" placeholder="2026-05-24 18:00:00">';
        }
        if (actionValue === 'escalate_task') {
            return ''
                + '<label>tarea_id</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-task_id value="' + esc(params.task_id || '{task_id}') + '" placeholder="{task_id}">'
                + '<label>prioridad mínima</label>' + selectHtml('priority', { baja: 'Baja', media: 'Media', alta: 'Alta' }, String(params.priority || 'alta'))
                + '<label>reprogramar en (min)</label><input class="' + nodeFieldSkin.field_text + '" type="number" min="0" df-escalation_due_minutes value="' + esc(params.escalation_due_minutes || '') + '" placeholder="120">';
        }
        if (actionValue === 'emit_event') {
            return '<label>evento</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-event value="' + esc(params.event || '') + '" placeholder="task.overdue.escalated">';
        }
        if (actionValue === 'assign_client_tag') {
            return ''
                + '<label>nombre etiqueta</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-tag_name value="' + esc(params.tag_name || '') + '" placeholder="vip">'
                + '<label>color</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-tag_color value="' + esc(params.tag_color || '#3B82F6') + '" placeholder="#3B82F6">';
        }
        if (actionValue === 'ticket_set_status') {
            return ''
                + '<label>estado ticket</label>' + selectHtml('status', { open: 'Open', answered_customer: 'Answered customer', answered_staff: 'Answered staff', closed: 'Closed' }, String(params.status || 'answered_staff'));
        }
        if (actionValue === 'prospect_set_status') {
            return ''
                + '<label>estado lead</label>' + selectHtml('status', { nuevo: 'Nuevo', contactado: 'Contactado', calificado: 'Calificado', perdido: 'Perdido', convertido: 'Convertido' }, String(params.status || 'contactado'));
        }
        if (actionValue === 'update_client_stage') {
            const stageValue = String(params.lifecycle_stage || params.stage || 'cliente_activo');
            return ''
                + '<label>etapa cliente</label>' + selectHtml('stage', { lead: 'Lead', prospecto: 'Prospecto', cliente: 'Cliente', cliente_activo: 'Cliente activo' }, stageValue);
        }
        if (actionValue === 'create_client_note') {
            const noteValue = String(params.note || params.content || '');
            return ''
                + '<label>contenido</label><textarea class="' + nodeFieldSkin.field_textarea + '" df-content placeholder="Nota automática...">' + esc(noteValue) + '</textarea>'
                + '<label>categoría</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-category value="' + esc(params.category || 'general') + '" placeholder="general">';
        }
        if (actionValue === 'fire_webhook') {
            return ''
                + '<label>evento webhook</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-event value="' + esc(params.event || '') + '" placeholder="trigger.custom">'
                + '<label>url (opcional)</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-url value="' + esc(params.url || '') + '" placeholder="https://example.com/webhook">';
        }
        if (actionValue === 'email_send_smtp') {
            return ''
                + '<label>to</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-to value="' + esc(params.to || '') + '" placeholder="{email}">'
                + '<label>subject</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-subject value="' + esc(params.subject || '') + '" placeholder="Seguimiento automático">'
                + '<label>body</label><textarea class="' + nodeFieldSkin.field_textarea + '" df-body placeholder="Contenido del correo...">' + esc(params.body || '') + '</textarea>'
                + '<label>is_html</label>' + selectHtml('is_html', { '0': 'No', '1': 'Sí' }, String(params.is_html ?? '0'));
        }
        if (actionValue === 'run_escalation') {
            const steps = Array.isArray(params.steps) ? params.steps : [];
            const bell = steps.find((step) => String(step?.action || '') === 'send_notification') || {};
            const push = steps.find((step) => String(step?.action || '') === 'send_push_notification') || {};
            const email = steps.find((step) => String(step?.action || '') === 'email_send_smtp') || {};
            const task = steps.find((step) => ['create_task', 'escalate_task'].includes(String(step?.action || ''))) || {};
            const emit = steps.find((step) => String(step?.action || '') === 'emit_event') || {};
            const bellParams = bell.params || {};
            const pushParams = push.params || {};
            const emailParams = email.params || {};
            const taskParams = task.params || {};
            const emitParams = emit.params || {};
            return ''
                + '<p class="label-mono text-[10px] text-secondary">Playbook guiado: campana inicial y escalado opcional por push, email, tarea y evento.</p>'
                + '<label>campana inmediata</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-bell-message value="' + esc(bellParams.message || '') + '" placeholder="Tarea vencida: {title}">'
                + '<label>usuario campana</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-bell-user value="' + esc(bellParams.user_id || '') + '" placeholder="{assigned_user_id}">'
                + '<label>enlace campana</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-bell-href value="' + esc(bellParams.href || '') + '" placeholder="router.php?view=tareas&modo=lista">'
                + '<label>push tras (min)</label><input class="' + nodeFieldSkin.field_text + '" type="number" min="0" df-escalation-push-delay value="' + esc(push.delay_minutes ?? '') + '" placeholder="15">'
                + '<label>titulo push</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-push-title value="' + esc(pushParams.title || '') + '" placeholder="Alerta CRM">'
                + '<label>mensaje push</label><textarea class="' + nodeFieldSkin.field_textarea + '" df-escalation-push-body placeholder="Seguimos sin respuesta sobre {title}">' + esc(pushParams.body || pushParams.message || '') + '</textarea>'
                + '<label>usuario push</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-push-user value="' + esc(pushParams.user_id || '') + '" placeholder="{assigned_user_id}">'
                + '<label>email tras (min)</label><input class="' + nodeFieldSkin.field_text + '" type="number" min="0" df-escalation-email-delay value="' + esc(email.delay_minutes ?? '') + '" placeholder="60">'
                + '<label>to email</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-email-to value="' + esc(emailParams.to || '') + '" placeholder="{email}">'
                + '<label>subject email</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-email-subject value="' + esc(emailParams.subject || '') + '" placeholder="Seguimiento automático">'
                + '<label>body email</label><textarea class="' + nodeFieldSkin.field_textarea + '" df-escalation-email-body placeholder="Contenido del correo...">' + esc(emailParams.body || '') + '</textarea>'
                + '<label>tarea/escalado tras (min)</label><input class="' + nodeFieldSkin.field_text + '" type="number" min="0" df-escalation-task-delay value="' + esc(task.delay_minutes ?? '') + '" placeholder="120">'
                + '<label>titulo tarea</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-task-title value="' + esc(taskParams.title || '') + '" placeholder="Escalar seguimiento de {title}">'
                + '<label>descripcion tarea</label><textarea class="' + nodeFieldSkin.field_textarea + '" df-escalation-task-description placeholder="Nadie actuó, revisar manualmente.">' + esc(taskParams.description || '') + '</textarea>'
                + '<label>prioridad tarea</label>' + selectHtml('escalation_task_priority', { baja: 'Baja', media: 'Media', alta: 'Alta' }, String(taskParams.priority || 'alta'))
                + '<label>evento tras (min)</label><input class="' + nodeFieldSkin.field_text + '" type="number" min="0" df-escalation-event-delay value="' + esc(emit.delay_minutes ?? '') + '" placeholder="180">'
                + '<label>emitir evento</label><input class="' + nodeFieldSkin.field_text + '" type="text" df-escalation-event-name value="' + esc(emitParams.event || '') + '" placeholder="lead.recovery.followup">'
                + '<label>JSON libre (opcional)</label><textarea class="' + nodeFieldSkin.field_textarea + '" df-params_json placeholder=\'{"steps":[...]}\'>'
                + esc(JSON.stringify(params || {}))
                + '</textarea>';
        }
        if (actionValue === 'refresh_client_health') {
            return '<p class="label-mono text-[10px] text-secondary">Sin parámetros. Recalcula el health score del cliente actual.</p>';
        }
        return '<label>Parámetros</label><textarea class="' + nodeFieldSkin.field_textarea + '" df-params_json placeholder=\'{"clave":"valor"}\'>' + esc(JSON.stringify(params || {})) + '</textarea>';
    };

    const actionNodeHtml = (actionValue = 'send_notification', paramsJson = '{"message":"Nuevo cliente: {name}","type":"info"}') => {
        const params = parseActionParams(String(paramsJson || ''));
        return '<div class="df-node"><div class="title-box">Acción</div><div class="box">'
            + selectHtml('action', actionOptions, actionValue)
            + '<div data-action-fields>' + actionFieldsHtml(actionValue, params) + '</div>'
            + '</div></div>';
    };
    const collectActionParams = (actionValue, scopeEl) => {
        const params = {};
        if (!(scopeEl instanceof HTMLElement)) return params;
        const getValue = (selector) => {
            const el = scopeEl.querySelector(selector);
            return el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement
                ? String(el.value || '').trim()
                : '';
        };
        if (actionValue === 'send_notification') {
            const message = getValue('[df-message]');
            const type = getValue('[df-type]');
            const href = getValue('[df-href]');
            const userId = getValue('[df-user_id]');
            if (message !== '') params.message = message;
            if (type !== '') params.type = type;
            if (href !== '') params.href = href;
            if (userId !== '') params.user_id = userId;
            return params;
        }
        if (actionValue === 'create_task') {
            ['title', 'description', 'status', 'priority', 'due_at'].forEach((key) => {
                const value = getValue('[df-' + key + ']');
                if (value !== '') params[key] = value;
            });
            return params;
        }
        if (actionValue === 'escalate_task') {
            ['task_id', 'priority', 'escalation_due_minutes'].forEach((key) => {
                const value = getValue('[df-' + key + ']');
                if (value !== '') params[key] = value;
            });
            return params;
        }
        if (actionValue === 'emit_event') {
            const value = getValue('[df-event]');
            if (value !== '') params.event = value;
            return params;
        }
        if (actionValue === 'assign_client_tag') {
            ['tag_name', 'tag_color'].forEach((key) => {
                const value = getValue('[df-' + key + ']');
                if (value !== '') params[key] = value;
            });
            return params;
        }
        if (actionValue === 'ticket_set_status' || actionValue === 'prospect_set_status') {
            const value = getValue('[df-status]');
            if (value !== '') params.status = value;
            return params;
        }
        if (actionValue === 'update_client_stage') {
            const value = getValue('[df-stage]');
            if (value !== '') params.lifecycle_stage = value;
            return params;
        }
        if (actionValue === 'create_client_note') {
            const note = getValue('[df-content]');
            const category = getValue('[df-category]');
            if (note !== '') params.note = note;
            if (category !== '') params.category = category;
            return params;
        }
        if (actionValue === 'fire_webhook') {
            ['event', 'url'].forEach((key) => {
                const value = getValue('[df-' + key + ']');
                if (value !== '') params[key] = value;
            });
            return params;
        }
        if (actionValue === 'email_send_smtp') {
            ['to', 'subject', 'body', 'is_html'].forEach((key) => {
                const value = getValue('[df-' + key + ']');
                if (value !== '') params[key] = value;
            });
            return params;
        }
        if (actionValue === 'run_escalation') {
            const steps = [];
            const bellMessage = getValue('[df-escalation-bell-message]');
            const bellUser = getValue('[df-escalation-bell-user]');
            const bellHref = getValue('[df-escalation-bell-href]');
            if (bellMessage !== '') {
                const bellStep = {
                    action: 'send_notification',
                    delay_minutes: 0,
                    params: { message: bellMessage, skip_push: 1, type: 'warning' },
                };
                if (bellUser !== '') bellStep.params.user_id = bellUser;
                if (bellHref !== '') bellStep.params.href = bellHref;
                steps.push(bellStep);
            }

            const pushDelay = getValue('[df-escalation-push-delay]');
            const pushTitle = getValue('[df-escalation-push-title]');
            const pushBody = getValue('[df-escalation-push-body]');
            const pushUser = getValue('[df-escalation-push-user]');
            if (pushBody !== '') {
                const pushStep = {
                    action: 'send_push_notification',
                    delay_minutes: pushDelay !== '' ? Number(pushDelay) : 0,
                    params: { body: pushBody, type: 'warning' },
                };
                if (pushTitle !== '') pushStep.params.title = pushTitle;
                if (pushUser !== '') pushStep.params.user_id = pushUser;
                if (bellHref !== '') pushStep.params.href = bellHref;
                steps.push(pushStep);
            }

            const emailDelay = getValue('[df-escalation-email-delay]');
            const emailTo = getValue('[df-escalation-email-to]');
            const emailSubject = getValue('[df-escalation-email-subject]');
            const emailBody = getValue('[df-escalation-email-body]');
            if (emailTo !== '' || emailSubject !== '' || emailBody !== '') {
                steps.push({
                    action: 'email_send_smtp',
                    delay_minutes: emailDelay !== '' ? Number(emailDelay) : 0,
                    params: { to: emailTo, subject: emailSubject, body: emailBody, is_html: 0 },
                });
            }

            const taskDelay = getValue('[df-escalation-task-delay]');
            const taskTitle = getValue('[df-escalation-task-title]');
            const taskDescription = getValue('[df-escalation-task-description]');
            const taskPriority = getValue('[df-escalation_task_priority]');
            if (taskTitle !== '') {
                steps.push({
                    action: 'create_task',
                    delay_minutes: taskDelay !== '' ? Number(taskDelay) : 0,
                    params: { title: taskTitle, description: taskDescription, priority: taskPriority || 'alta', status: 'por_hacer' },
                });
            }

            const emitDelay = getValue('[df-escalation-event-delay]');
            const emitEventName = getValue('[df-escalation-event-name]');
            if (emitEventName !== '') {
                steps.push({
                    action: 'emit_event',
                    delay_minutes: emitDelay !== '' ? Number(emitDelay) : 0,
                    params: { event: emitEventName },
                });
            }

            params.steps = steps;
            return params;
        }
        const raw = getValue('[df-params_json]');
        if (raw !== '') {
            try {
                return JSON.parse(raw);
            } catch (e) {
                return {};
            }
        }
        return params;
    };
    const getSimpleEls = () => ({
        event: document.getElementById('trigger-simple-event'),
        conditionEnabled: document.getElementById('trigger-simple-condition-enabled'),
        conditionFields: document.getElementById('trigger-simple-condition-fields'),
        conditionField: document.getElementById('trigger-simple-condition-field'),
        conditionOperator: document.getElementById('trigger-simple-condition-operator'),
        conditionValueWrap: document.getElementById('trigger-simple-condition-value-wrap'),
        action: document.getElementById('trigger-simple-action'),
        actionFields: document.getElementById('trigger-simple-action-fields'),
        name: document.getElementById('trigger-visual-name'),
    });

    const hydrateImportedGraph = (graph) => {
        if (!graph || typeof graph !== 'object') return graph;
        const data = graph?.drawflow?.Home?.data;
        if (!data || typeof data !== 'object') return graph;

        Object.keys(data).forEach((id) => {
            const node = data[id];
            if (!node || typeof node !== 'object') return;
            const nodeTypeRaw = String(node.class || node.name || '').toLowerCase();
            const nodeData = (node.data && typeof node.data === 'object') ? node.data : {};

            if (nodeTypeRaw.indexOf('trigger') !== -1) {
                const event = String(nodeData.event || 'after_client_create');
                node.html = triggerNodeHtml(event);
                node.class = 'trigger';
                node.name = 'trigger';
            } else if (nodeTypeRaw.indexOf('condition') !== -1 || nodeTypeRaw.indexOf('condicion') !== -1) {
                const field = String(nodeData.field || '');
                const operator = String(nodeData.operator || 'eq');
                const value = String(nodeData.value || '');
                node.html = conditionNodeHtml(field, operator, value);
                node.class = 'condition';
                node.name = 'condition';
            } else if (nodeTypeRaw.indexOf('action') !== -1 || nodeTypeRaw.indexOf('accion') !== -1) {
                const action = String(nodeData.action || 'send_notification');
                const paramsJson = String(nodeData.params_json || '{"message":"Nuevo cliente: {name}","type":"info"}');
                node.html = actionNodeHtml(action, paramsJson);
                node.class = 'action';
                node.name = 'action';
            }
        });

        return graph;
    };

    let vbNodeSpawnIndex = 0;
    const getCanvasTriggerEvent = () => {
        const triggerEventInput = document.querySelector('#trigger-visual-canvas .drawflow-node select[df-event]');
        if (!(triggerEventInput instanceof HTMLSelectElement)) return '';
        return String(triggerEventInput.value || '').trim();
    };
    const getAllowedConditionFieldsByCanvasTrigger = () => {
        const triggerEvent = getCanvasTriggerEvent();
        const normalized = String(triggerEvent || '')
            .toLowerCase()
            .replace(/[.\-]/g, '_')
            .replace(/__+/g, '_')
            .trim();
        if (eventConditionFieldMap[normalized]) return eventConditionFieldMap[normalized];
        if (normalized.indexOf('ticket') !== -1) return ['ticket_message', 'ticket_status', 'priority', 'name'];
        if (normalized.indexOf('prospect') !== -1 || normalized.indexOf('lead') !== -1) return ['prospect_status', 'risk_level', 'days_inactive', 'email', 'name'];
        if (normalized.indexOf('task') !== -1) return ['status', 'priority', 'name'];
        if (normalized.indexOf('client') !== -1) return ['client_type', 'lifecycle_stage', 'status', 'email', 'name', 'risk_level', 'days_inactive'];
        return Object.keys(conditionFieldOptions);
    };
    const nextNodePosition = () => {
        const canvas = document.getElementById('trigger-visual-canvas');
        const width = Math.max(900, canvas ? canvas.clientWidth : 1200);
        const height = Math.max(520, canvas ? canvas.clientHeight : 700);
        const baseX = 80 + (vbNodeSpawnIndex % 5) * 190;
        const baseY = 90 + Math.floor(vbNodeSpawnIndex / 5) * 120;
        const jitterX = Math.floor(Math.random() * 90) - 45;
        const jitterY = Math.floor(Math.random() * 80) - 40;
        vbNodeSpawnIndex += 1;
        return {
            x: Math.max(20, Math.min(width - 280, baseX + jitterX)),
            y: Math.max(20, Math.min(height - 220, baseY + jitterY)),
        };
    };

    const nodeKindFromData = (nodeData = {}) => {
        const className = String(nodeData.class || nodeData.name || '').toLowerCase();
        if (className.indexOf('trigger') !== -1) return 'trigger';
        if (className.indexOf('condition') !== -1 || className.indexOf('condicion') !== -1) return 'condition';
        if (className.indexOf('action') !== -1 || className.indexOf('accion') !== -1) return 'action';
        if (nodeData.data && typeof nodeData.data === 'object') {
            if (Object.prototype.hasOwnProperty.call(nodeData.data, 'event')) return 'trigger';
            if (Object.prototype.hasOwnProperty.call(nodeData.data, 'field')) return 'condition';
            if (Object.prototype.hasOwnProperty.call(nodeData.data, 'action')) return 'action';
        }
        return '';
    };
    const extractLinearStateFromGraph = (graph) => {
        const fallback = {
            trigger: { event: 'after_client_create' },
            condition: null,
            action: { action: 'send_notification', params_json: '{"message":"Nuevo cliente: {name}","type":"info"}' },
        };
        const data = graph?.drawflow?.Home?.data;
        if (!data || typeof data !== 'object') return fallback;
        const state = { trigger: null, condition: null, action: null };
        Object.keys(data).forEach((id) => {
            const node = data[id];
            if (!node || typeof node !== 'object') return;
            const kind = nodeKindFromData(node);
            if (kind === '' || state[kind]) return;
            const payload = (node.data && typeof node.data === 'object') ? node.data : {};
            if (kind === 'trigger') {
                state.trigger = { event: String(payload.event || 'after_client_create') };
            } else if (kind === 'condition') {
                state.condition = {
                    field: String(payload.field || ''),
                    operator: String(payload.operator || 'eq'),
                    value: String(payload.value || ''),
                };
            } else if (kind === 'action') {
                state.action = {
                    action: String(payload.action || 'send_notification'),
                    params_json: String(payload.params_json || '{"message":"Nuevo cliente: {name}","type":"info"}'),
                };
            }
        });
        return {
            trigger: state.trigger || fallback.trigger,
            condition: state.condition,
            action: state.action || fallback.action,
        };
    };

    const extractLinearState = () => {
        const fallback = extractLinearStateFromGraph({});
        if (!editor) return fallback;
        return extractLinearStateFromGraph(editor.export());
    };

    const updateCompileSummary = (state = null) => {
        const target = document.getElementById('trigger-visual-compile-summary');
        if (!(target instanceof HTMLElement)) return;
        const compiled = state || extractLinearState();
        const triggerLabel = String(eventOptions[String(compiled?.trigger?.event || '')] || compiled?.trigger?.event || 'Disparador pendiente');
        const actionKey = String(compiled?.action?.action || '');
        const actionLabel = String(actionOptions[actionKey] || actionKey || 'Acción pendiente');
        const conditionLabel = compiled?.condition && String(compiled.condition.field || '').trim() !== ''
            ? ('Condición: ' + String(conditionFieldOptions[String(compiled.condition.field || '')] || compiled.condition.field || 'custom'))
            : 'Sin condición';
        target.textContent = triggerLabel + ' -> ' + conditionLabel + ' -> ' + actionLabel;
    };
    const refreshSimpleConditionValue = (field = '', value = '') => {
        const els = getSimpleEls();
        if (!(els.conditionValueWrap instanceof HTMLElement)) return;
        els.conditionValueWrap.innerHTML = conditionValueFieldHtml(field, value);
    };
    const refreshSimpleConditionFields = () => {
        const els = getSimpleEls();
        if (!(els.conditionField instanceof HTMLSelectElement)) return;
        const triggerEvent = els.event instanceof HTMLSelectElement ? String(els.event.value || '') : '';
        const normalized = String(triggerEvent || '')
            .toLowerCase()
            .replace(/[.\-]/g, '_')
            .replace(/__+/g, '_')
            .trim();
        const allowed = eventConditionFieldMap[normalized] || ['name', 'status'];
        const current = String(els.conditionField.value || '');
        const filtered = {};
        allowed.forEach((key) => {
            if (Object.prototype.hasOwnProperty.call(conditionFieldOptions, key)) {
                filtered[key] = conditionFieldOptions[key];
            }
        });
        els.conditionField.innerHTML = Object.keys(filtered).map((key) => '<option value="' + esc(key) + '"' + (key === current ? ' selected' : '') + '>' + esc(filtered[key]) + '</option>').join('');
        if (!filtered[current]) {
            els.conditionField.value = String(allowed[0] || '');
        }
        const currentValueEl = document.getElementById('trigger-simple-condition-value');
        const currentValue = currentValueEl instanceof HTMLInputElement || currentValueEl instanceof HTMLSelectElement ? String(currentValueEl.value || '') : '';
        refreshSimpleConditionValue(String(els.conditionField.value || ''), currentValue);
    };
    const renderSimpleActionFields = (actionValue = 'send_notification', paramsJson = '') => {
        const els = getSimpleEls();
        if (!(els.actionFields instanceof HTMLElement)) return;
        const params = parseActionParams(String(paramsJson || ''));
        els.actionFields.innerHTML = actionFieldsHtml(actionValue, params);
    };
    const readSimpleDesignerState = () => {
        const els = getSimpleEls();
        const event = els.event instanceof HTMLSelectElement ? String(els.event.value || 'after_client_create') : 'after_client_create';
        const action = els.action instanceof HTMLSelectElement ? String(els.action.value || 'send_notification') : 'send_notification';
        const hasCondition = els.conditionEnabled instanceof HTMLInputElement ? Boolean(els.conditionEnabled.checked) : false;
        let condition = null;
        if (hasCondition && els.conditionField instanceof HTMLSelectElement && els.conditionOperator instanceof HTMLSelectElement) {
            const valueEl = document.getElementById('trigger-simple-condition-value');
            const conditionValue = valueEl instanceof HTMLInputElement || valueEl instanceof HTMLSelectElement ? String(valueEl.value || '').trim() : '';
            condition = {
                field: String(els.conditionField.value || ''),
                operator: String(els.conditionOperator.value || 'eq'),
                value: conditionValue,
            };
        }
        return {
            trigger: { event: event },
            condition: condition,
            action: {
                action: action,
                params_json: JSON.stringify(collectActionParams(action, els.actionFields)),
            },
        };
    };
    const populateSimpleDesigner = (state = null) => {
        const compiled = state || extractLinearStateFromGraph(visualInitialGraph);
        const els = getSimpleEls();
        if (els.event instanceof HTMLSelectElement) els.event.value = String(compiled?.trigger?.event || 'after_client_create');
        const hasCondition = Boolean(compiled?.condition && String(compiled.condition.field || '').trim() !== '');
        if (els.conditionEnabled instanceof HTMLInputElement) els.conditionEnabled.checked = hasCondition;
        refreshSimpleConditionFields();
        if (els.conditionField instanceof HTMLSelectElement) els.conditionField.value = String(compiled?.condition?.field || els.conditionField.value || '');
        if (els.conditionOperator instanceof HTMLSelectElement) els.conditionOperator.value = String(compiled?.condition?.operator || 'eq');
        refreshSimpleConditionValue(String(compiled?.condition?.field || (els.conditionField instanceof HTMLSelectElement ? els.conditionField.value : '')), String(compiled?.condition?.value || ''));
        if (els.action instanceof HTMLSelectElement) els.action.value = String(compiled?.action?.action || 'send_notification');
        renderSimpleActionFields(String(compiled?.action?.action || 'send_notification'), String(compiled?.action?.params_json || ''));
        if (els.conditionFields instanceof HTMLElement) {
            els.conditionFields.classList.toggle('hidden', !hasCondition);
        }
        updateCompileSummary(compiled);
    };
    const syncSimpleDesignerToEditor = () => {
        const state = readSimpleDesignerState();
        initVisualBuilder();
        rebuildLinearFlow(state);
        updateCompileSummary(state);
    };

    const rebuildLinearFlow = (state = null) => {
        if (!editor) return;
        const compiled = state || extractLinearState();
        editor.clear();
        const triggerId = editor.addNode(
            'trigger',
            0,
            1,
            80,
            200,
            'trigger',
            { event: String(compiled.trigger?.event || 'after_client_create') },
            triggerNodeHtml(String(compiled.trigger?.event || 'after_client_create')),
            false
        );
        let previousId = triggerId;
        if (compiled.condition && (String(compiled.condition.field || '').trim() !== '' || String(compiled.condition.value || '').trim() !== '' || ['empty', 'not_empty'].includes(String(compiled.condition.operator || '')))) {
            const conditionId = editor.addNode(
                'condition',
                1,
                1,
                390,
                200,
                'condition',
                {
                    field: String(compiled.condition.field || ''),
                    operator: String(compiled.condition.operator || 'eq'),
                    value: String(compiled.condition.value || ''),
                },
                conditionNodeHtml(
                    String(compiled.condition.field || ''),
                    String(compiled.condition.operator || 'eq'),
                    String(compiled.condition.value || ''),
                    getAllowedConditionFieldsByCanvasTrigger()
                ),
                false
            );
            editor.addConnection(String(triggerId), String(conditionId), 'output_1', 'input_1');
            previousId = conditionId;
        }
        const actionId = editor.addNode(
            'action',
            1,
            0,
            730,
            180,
            'action',
            {
                action: String(compiled.action?.action || 'send_notification'),
                params_json: String(compiled.action?.params_json || '{"message":"Nuevo cliente: {name}","type":"info"}'),
            },
            actionNodeHtml(
                String(compiled.action?.action || 'send_notification'),
                String(compiled.action?.params_json || '{"message":"Nuevo cliente: {name}","type":"info"}')
            ),
            false
        );
        editor.addConnection(String(previousId), String(actionId), 'output_1', 'input_1');
        refreshAllConditionNodesForTrigger();
        syncSimEventFromCanvas();
        updateCompileSummary(compiled);
    };

    const addNode = (kind, defaults = {}) => {
        if (!editor) return;
        const current = extractLinearState();
        if (kind === 'trigger') {
            current.trigger = { event: String(defaults.event || 'after_client_create') };
        } else if (kind === 'condition') {
            current.condition = {
                field: String(defaults.field || ''),
                operator: String(defaults.operator || 'eq'),
                value: String(defaults.value || ''),
            };
        } else if (kind === 'action') {
            current.action = {
                action: String(defaults.action || 'send_notification'),
                params_json: String(defaults.params_json || '{"message":"Nuevo cliente: {name}","type":"info"}'),
            };
        }
        rebuildLinearFlow(current);
    };

    const seedDefaultNodes = () => {
        if (!editor) return;
        rebuildLinearFlow({
            trigger: { event: 'after_client_create' },
            condition: { field: '', operator: 'eq', value: '' },
            action: { action: 'send_notification', params_json: '{"message":"Nuevo cliente: {name}","type":"info"}' },
        });
    };

    const syncVisualMeta = (name = '', priority = 10) => {
        const nameInput = document.querySelector('#trigger-visual-form input[name="name"]');
        const priorityInput = document.getElementById('trigger-visual-priority');
        if (nameInput instanceof HTMLInputElement) {
            nameInput.value = String(name || '');
        }
        if (priorityInput instanceof HTMLInputElement) {
            priorityInput.value = String(priority || 10);
        }
    };

    const startEmptyFlow = () => {
        syncVisualMeta('', 10);
        const emptyState = {
            trigger: { event: 'after_client_create' },
            condition: null,
            action: { action: 'send_notification', params_json: '{"message":"Nuevo cliente: {name}","type":"info"}' },
        };
        populateSimpleDesigner(emptyState);
        syncSimpleDesignerToEditor();
        document.querySelectorAll('.vb-template-btn').forEach((btn) => btn.classList.remove('active'));
    };

    const applyQuickTemplate = (templateKey) => {
        const template = quickTemplates[String(templateKey || '')];
        if (!template) return;
        syncVisualMeta(String(template.name || ''), Number(template.priority || 10));
        populateSimpleDesigner(template.state || null);
        syncSimpleDesignerToEditor();
        document.querySelectorAll('.vb-template-btn').forEach((btn) => {
            btn.classList.toggle('active', String(btn.getAttribute('data-trigger-template') || '') === String(templateKey || ''));
        });
    };

    const refreshActionNodeUI = (selectEl) => {
        if (!(selectEl instanceof HTMLSelectElement)) return;
        const box = selectEl.closest('.box');
        if (!box) return;
        const fieldsWrap = box.querySelector('[data-action-fields]');
        if (!(fieldsWrap instanceof HTMLElement)) return;
        const action = String(selectEl.value || 'send_notification');
        fieldsWrap.innerHTML = actionFieldsHtml(action, {});
    };

    const refreshConditionNodeUI = (fieldSelectEl) => {
        if (!(fieldSelectEl instanceof HTMLSelectElement)) return;
        const box = fieldSelectEl.closest('.box');
        if (!box) return;
        const valueWrap = box.querySelector('[data-condition-value-wrap]');
        if (!(valueWrap instanceof HTMLElement)) return;
        const currentValueInput = box.querySelector('[df-value]');
        const currentValue = currentValueInput ? String(currentValueInput.value || '') : '';
        valueWrap.innerHTML = conditionValueFieldHtml(String(fieldSelectEl.value || ''), currentValue);
    };
    const refreshAllConditionNodesForTrigger = () => {
        const allowed = getAllowedConditionFieldsByCanvasTrigger();
        if (!Array.isArray(allowed) || allowed.length === 0) return;
        const nodes = document.querySelectorAll('#trigger-visual-canvas .drawflow-node.condition');
        nodes.forEach((nodeEl) => {
            const fieldSelect = nodeEl.querySelector('select[df-field]');
            if (!(fieldSelect instanceof HTMLSelectElement)) return;
            const current = String(fieldSelect.value || '');
            const filtered = {};
            allowed.forEach((f) => {
                if (Object.prototype.hasOwnProperty.call(conditionFieldOptions, f)) {
                    filtered[f] = conditionFieldOptions[f];
                }
            });
            fieldSelect.innerHTML = Object.keys(filtered).map((k) => {
                const selected = k === current ? ' selected' : '';
                return '<option value="' + esc(k) + '"' + selected + '>' + esc(filtered[k]) + '</option>';
            }).join('');
            if (!filtered[current]) {
                fieldSelect.value = String(allowed[0] || '');
            }
            refreshConditionNodeUI(fieldSelect);
        });
    };

    const initVisualBuilder = () => {
        if (editor) return;
        const canvas = document.getElementById('trigger-visual-canvas');
        const visualForm = document.getElementById('trigger-visual-form');
        const graphInput = document.getElementById('visual_graph_json');
        if (!canvas || !visualForm || !graphInput) return;
        const DrawflowCtor = (window.Drawflow && window.Drawflow.default) ? window.Drawflow.default : window.Drawflow;
        if (typeof DrawflowCtor !== 'function') return;

        editor = new DrawflowCtor(canvas);
        editor.reroute = true;
        editor.start();
        editor.zoom_reset();
        if (isVisualEditing && Object.keys(visualInitialGraph).length > 0) {
            try {
                const hydratedGraph = hydrateImportedGraph(structuredClone(visualInitialGraph));
                editor.import(hydratedGraph);
            } catch (e) {
                try {
                    editor.import(hydrateImportedGraph(JSON.parse(JSON.stringify(visualInitialGraph))));
                } catch (e2) {
                    seedDefaultNodes();
                }
            }
        } else {
            seedDefaultNodes();
        }
        rebuildLinearFlow(extractLinearState());
        populateSimpleDesigner(extractLinearState());
        refreshAllConditionNodesForTrigger();
        syncSimEventFromCanvas();

        const syncVisualGraphInput = () => {
            if (!editor || !(graphInput instanceof HTMLInputElement)) return;
            graphInput.value = JSON.stringify(editor.export());
        };
        visualForm.addEventListener('submit', syncVisualGraphInput);
        const submitBtn = visualForm.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.addEventListener('click', syncVisualGraphInput);
        }
        visualForm.addEventListener('htmx:configRequest', syncVisualGraphInput);
        syncVisualGraphInput();
    };

    const syncSimEventFromCanvas = () => {
        const simForm = document.getElementById('trigger-visual-sim-form');
        if (!(simForm instanceof HTMLFormElement)) return;
        const simEvent = document.getElementById('trigger-visual-sim-event-hidden');
        if (!(simEvent instanceof HTMLInputElement)) return;
        const triggerEventInput = document.querySelector('#trigger-visual-canvas .drawflow-node select[df-event]');
        const value = triggerEventInput instanceof HTMLSelectElement ? String(triggerEventInput.value || '').trim() : '';
        const effective = value || String(simEvent.value || '').trim();
        simEvent.value = effective;
    };

    const nodeSearchModal = document.querySelector('[data-vb-node-search-modal]');
    const nodeListModal = document.querySelector('[data-vb-node-list-modal]');
    const nodeModal = document.querySelector('[data-vb-node-modal]');
    const openModalBtn = document.querySelector('[data-vb-open-modal]');
    const closeModalElements = document.querySelectorAll('[data-vb-close-modal]');
    const simModal = document.querySelector('[data-trigger-sim-modal]');
    const simCloseElements = document.querySelectorAll('[data-trigger-sim-close]');
    const simOpenButtons = document.querySelectorAll('[data-trigger-open-sim]');
    const simModalBody = document.getElementById('trigger-sim-modal-body');

    const openSimModal = () => {
        if (simModal instanceof HTMLDivElement) {
            simModal.classList.add('open');
        }
    };
    const closeSimModal = () => {
        if (simModal instanceof HTMLDivElement) {
            simModal.classList.remove('open');
        }
    };
    const syncSimHiddenFields = () => {
        initVisualBuilder();
        syncSimpleDesignerToEditor();
        syncSimEventFromCanvas();
        const simGraph = document.getElementById('trigger-visual-sim-graph');
        if (simGraph instanceof HTMLInputElement && editor) {
            simGraph.value = JSON.stringify(editor.export());
        }
        const nameInput = document.querySelector('#trigger-visual-form input[name="name"]');
        const priorityInput = document.getElementById('trigger-visual-priority');
        const simName = document.getElementById('trigger-visual-sim-name');
        const simPriority = document.getElementById('trigger-visual-sim-priority');
        const simDepth = document.getElementById('trigger-visual-sim-depth-hidden');
        const simContext = document.getElementById('trigger-visual-sim-context-hidden');
        const modalDepth = document.getElementById('trigger-modal-sim-depth');
        const modalContext = document.getElementById('trigger-modal-sim-context');
        if (nameInput instanceof HTMLInputElement && simName instanceof HTMLInputElement) {
            simName.value = String(nameInput.value || '');
        }
        if (priorityInput instanceof HTMLInputElement && simPriority instanceof HTMLInputElement) {
            simPriority.value = String(priorityInput.value || '10');
        }
        if (simDepth instanceof HTMLInputElement) {
            simDepth.value = modalDepth instanceof HTMLInputElement ? String(modalDepth.value || simDepth.value || '5') : String(simDepth.value || '5');
        }
        if (simContext instanceof HTMLInputElement) {
            simContext.value = modalContext instanceof HTMLTextAreaElement ? String(modalContext.value || '') : String(simContext.value || '');
        }
    };
    const renderSimLoading = () => {
        if (!(simModalBody instanceof HTMLElement)) return;
        simModalBody.innerHTML = '<div class="space-y-2"><p class="label-mono text-[10px] text-secondary">Probando escenario...</p><div class="h-10 rounded-md bg-neutral/60 animate-pulse"></div><div class="h-28 rounded-md bg-neutral/40 animate-pulse"></div></div>';
    };
    const renderSimError = (message = 'No se pudo cargar la prueba.') => {
        if (!(simModalBody instanceof HTMLElement)) return;
        simModalBody.innerHTML = '<div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-red-700"><p class="label-mono text-[10px]">' + esc(message) + '</p></div>';
    };
    const loadSimulationModal = async (overrides = {}) => {
        const simForm = document.getElementById('trigger-visual-sim-form');
        if (!(simForm instanceof HTMLFormElement)) return;
        syncSimHiddenFields();
        const formData = new FormData(simForm);
        Object.entries(overrides || {}).forEach(([key, value]) => {
            formData.set(String(key), String(value ?? ''));
        });
        renderSimLoading();
        try {
            const response = await fetch('router.php?view=configuracion_triggers', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) {
                renderSimError('La prueba devolvió un error ' + response.status + '.');
                return;
            }
            const html = await response.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const fragment = doc.getElementById('trigger-sim-response-fragment');
            if (!(fragment instanceof HTMLElement) || !(simModalBody instanceof HTMLElement)) {
                renderSimError('No se pudo preparar la respuesta de prueba.');
                return;
            }
            simModalBody.innerHTML = fragment.innerHTML;
        } catch (error) {
            renderSimError(error instanceof Error ? error.message : 'No se pudo cargar la prueba.');
        }
    };

    const renderNodeCatalog = () => {
        const modalQ = (nodeSearchModal instanceof HTMLInputElement ? String(nodeSearchModal.value || '') : '').toLowerCase().trim();
        const q = modalQ;
        if (nodeListModal instanceof HTMLDivElement) nodeListModal.innerHTML = '';

        nodeCatalog.forEach((node) => {
            const haystack = [node.title, node.key, ...(node.tags || [])].join(' ').toLowerCase();
            if (q && haystack.indexOf(q) === -1) return;
            const addHandler = () => {
                initVisualBuilder();
                const defaults = (node && typeof node.defaults === 'object' && node.defaults) ? node.defaults : {};
                addNode(String(node.type || ''), defaults);
                if (nodeModal instanceof HTMLDivElement) nodeModal.classList.remove('open');
            };
            if (nodeListModal instanceof HTMLDivElement) {
                const row = document.createElement('button');
                row.type = 'button';
                row.className = 'w-full text-left p-3 rounded-md border border-secondary/20 hover:border-tertiary/40 hover:bg-neutral/50';
                row.innerHTML = '<p class="font-display font-bold text-primary text-sm">' + String(node.title || node.key || 'Nodo') + '</p>'
                    + '<p class="label-mono text-[10px] text-secondary mt-1">' + String((node.tags || []).join(' · ')) + '</p>'
                    + '<p class="label-mono text-[10px] text-tertiary mt-2">Sustituye el paso actual de este tipo</p>';
                row.addEventListener('click', addHandler);
                nodeListModal.appendChild(row);
            }
        });

        if (nodeListModal instanceof HTMLDivElement && nodeListModal.children.length === 0) {
            const emptyModal = document.createElement('p');
            emptyModal.className = 'label-mono text-[10px] text-secondary';
            emptyModal.textContent = 'Sin coincidencias';
            nodeListModal.appendChild(emptyModal);
        }
    };

    const clearBtn = document.querySelector('[data-vb-clear]');
    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            startEmptyFlow();
        });
    }

    const bindSimpleDesigner = () => {
        const els = getSimpleEls();
        if (els.event instanceof HTMLSelectElement) {
            els.event.addEventListener('change', () => {
                refreshSimpleConditionFields();
                syncSimpleDesignerToEditor();
            });
        }
        if (els.conditionEnabled instanceof HTMLInputElement) {
            els.conditionEnabled.addEventListener('change', () => {
                if (els.conditionFields instanceof HTMLElement) {
                    els.conditionFields.classList.toggle('hidden', !els.conditionEnabled.checked);
                }
                syncSimpleDesignerToEditor();
            });
        }
        if (els.conditionField instanceof HTMLSelectElement) {
            els.conditionField.addEventListener('change', () => {
                refreshSimpleConditionValue(String(els.conditionField.value || ''), '');
                syncSimpleDesignerToEditor();
            });
        }
        if (els.conditionOperator instanceof HTMLSelectElement) {
            els.conditionOperator.addEventListener('change', syncSimpleDesignerToEditor);
        }
        if (els.action instanceof HTMLSelectElement) {
            els.action.addEventListener('change', () => {
                renderSimpleActionFields(String(els.action.value || 'send_notification'), '{}');
                syncSimpleDesignerToEditor();
            });
        }
        els.conditionValueWrap?.addEventListener('change', syncSimpleDesignerToEditor);
        els.conditionValueWrap?.addEventListener('input', syncSimpleDesignerToEditor);
        els.actionFields?.addEventListener('change', syncSimpleDesignerToEditor);
        els.actionFields?.addEventListener('input', syncSimpleDesignerToEditor);
    };

    document.querySelectorAll('[data-trigger-start-empty]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (window.triggerTabsApi) {
                window.triggerTabsApi.open('visual');
            }
            setTimeout(startEmptyFlow, 0);
        });
    });

    const triggerRunsPerPage = document.getElementById('trigger-runs-per-page');
    triggerRunsPerPage?.addEventListener('change', () => {
        const params = new URLSearchParams(window.location.search);
        params.set('view', 'configuracion_triggers');
        params.set('tab', 'historial');
        params.set('run_limit', String(triggerRunsPerPage.value || '25'));
        params.set('run_page', '1');
        if (window.htmx) {
            window.htmx.ajax('GET', 'router.php?' + params.toString(), { target: <?php echo json_encode($triggersTarget, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, swap: 'innerHTML' });
        }
    });

    document.querySelectorAll('[data-trigger-template]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const templateKey = String(btn.getAttribute('data-trigger-template') || '');
            if (window.triggerTabsApi) {
                window.triggerTabsApi.open('visual');
            }
            setTimeout(() => applyQuickTemplate(templateKey), 0);
        });
    });
    simOpenButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            openSimModal();
            loadSimulationModal();
        });
    });
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-trigger-modal-sim-form')) return;
        e.preventDefault();
        const depthInput = form.querySelector('input[name="simulate_depth"]');
        const contextInput = form.querySelector('textarea[name="simulate_context_json"]');
        loadSimulationModal({
            simulate_depth: depthInput instanceof HTMLInputElement ? String(depthInput.value || '5') : '5',
            simulate_context_json: contextInput instanceof HTMLTextAreaElement ? String(contextInput.value || '') : '',
        });
    });

    if (openModalBtn) {
        openModalBtn.addEventListener('click', () => {
            if (nodeModal instanceof HTMLDivElement) {
                nodeModal.classList.add('open');
                if (nodeSearchModal instanceof HTMLInputElement) {
                    nodeSearchModal.value = '';
                    nodeSearchModal.focus();
                }
            }
            renderNodeCatalog();
        });
    }
    closeModalElements.forEach((el) => {
        el.addEventListener('click', () => {
            if (nodeModal instanceof HTMLDivElement) nodeModal.classList.remove('open');
        });
    });
    if (nodeModal instanceof HTMLDivElement) {
        nodeModal.addEventListener('click', (e) => {
            if (e.target === nodeModal) nodeModal.classList.remove('open');
        });
    }
    simCloseElements.forEach((el) => {
        el.addEventListener('click', closeSimModal);
    });
    if (simModal instanceof HTMLDivElement) {
        simModal.addEventListener('click', (e) => {
            if (e.target === simModal) closeSimModal();
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (nodeModal instanceof HTMLDivElement) nodeModal.classList.remove('open');
        closeSimModal();
    });

    document.querySelectorAll('[data-trigger-tab-btn]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const tab = String(btn.getAttribute('data-trigger-tab-btn') || '');
            if (tab === 'visual') {
                setTimeout(initVisualBuilder, 0);
                setTimeout(renderNodeCatalog, 0);
            }
        });
    });

    if (nodeSearchModal instanceof HTMLInputElement) nodeSearchModal.addEventListener('input', renderNodeCatalog);
    renderNodeCatalog();
    bindSimpleDesigner();

    const visualPaneInitial = document.querySelector('[data-trigger-pane="visual"]');
    if (visualPaneInitial && !visualPaneInitial.classList.contains('hidden')) {
        setTimeout(initVisualBuilder, 0);
        setTimeout(() => {
            populateSimpleDesigner(extractLinearStateFromGraph(visualInitialGraph));
            syncSimpleDesignerToEditor();
        }, 0);
    }

    const enhanceTriggerSelects = (scope) => {
        const root = scope instanceof HTMLElement ? scope : document;
        root.querySelectorAll('select.vb-simple-select:not([data-core-select]), #trigger-simple-condition-value-wrap select:not([data-core-select]), #trigger-simple-action-fields select:not([data-core-select])').forEach((select) => {
            if (!(select instanceof HTMLSelectElement)) return;
            select.setAttribute('data-core-select', '');
            const optionCount = Array.from(select.options || []).filter((opt) => !opt.disabled).length;
            if (optionCount <= 8 && !select.multiple) {
                select.setAttribute('data-core-select-search', 'false');
            }
            if (!select.dataset.coreSelectPlaceholder) {
                const label = select.previousElementSibling;
                if (label instanceof HTMLElement) {
                    const labelText = String(label.textContent || '').trim();
                    if (labelText !== '') select.dataset.coreSelectPlaceholder = labelText;
                }
            }
        });
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(root));
        }
    };

    enhanceTriggerSelects(document);
    const triggerDynamicObserver = document.getElementById('trigger-simple-action-fields');
    if (triggerDynamicObserver instanceof HTMLElement && typeof window.MutationObserver === 'function') {
        const observer = new MutationObserver(() => enhanceTriggerSelects(triggerDynamicObserver));
        observer.observe(triggerDynamicObserver, { childList: true, subtree: true });
    }
    const triggerConditionObserver = document.getElementById('trigger-simple-condition-value-wrap');
    if (triggerConditionObserver instanceof HTMLElement && typeof window.MutationObserver === 'function') {
        const observer = new MutationObserver(() => enhanceTriggerSelects(triggerConditionObserver));
        observer.observe(triggerConditionObserver, { childList: true, subtree: true });
    }

})();
</script>


