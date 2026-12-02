<?php

declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "activity_observatory_contract_test: SKIP (pdo_sqlite no disponible)\n";
    exit(0);
}

require_once dirname(__DIR__) . '/src/Audit/audit.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/src/Application/Service/ActivityObservatoryService.php';

use App\Application\Service\ActivityObservatoryService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL,
    email TEXT NOT NULL,
    status TEXT NOT NULL,
    department TEXT NULL,
    sex TEXT NULL,
    avatar_style TEXT NULL,
    avatar_seed TEXT NULL,
    group_id INTEGER NULL
)');
$pdo->exec('CREATE TABLE active_sessions (
    session_id TEXT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    started_at TEXT NOT NULL,
    last_seen_at TEXT NOT NULL,
    client_type TEXT NULL,
    expired_at TEXT NULL
)');
$pdo->exec('CREATE TABLE core_audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_type TEXT NOT NULL,
    actor_user_id INTEGER NULL,
    actor_label TEXT NULL,
    event_type TEXT NOT NULL,
    event_name TEXT NOT NULL,
    resource_type TEXT NULL,
    resource_id TEXT NULL,
    created_at TEXT NOT NULL
)');
$pdo->exec('CREATE TABLE core_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL
)');
$pdo->exec('CREATE TABLE api_keys (id INTEGER PRIMARY KEY, user_id INTEGER NULL)');
$pdo->exec('ALTER TABLE api_keys ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1');
$pdo->exec('CREATE TABLE agent_profiles (id INTEGER PRIMARY KEY, slug TEXT NOT NULL, name TEXT NOT NULL, description TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1)');
$pdo->exec('CREATE TABLE agent_profile_api_keys (id INTEGER PRIMARY KEY, agent_profile_id INTEGER NOT NULL, api_key_id INTEGER NOT NULL, is_active INTEGER NOT NULL DEFAULT 1)');
$pdo->exec("INSERT INTO agent_profiles (id, slug, name, description, is_active) VALUES (21, 'hermes', 'Hermes IA', 'Agente de operaciones', 1)");
$pdo->exec("INSERT INTO agent_profile_api_keys (id, agent_profile_id, api_key_id, is_active) VALUES (31, 21, 3, 1)");
$pdo->exec('CREATE TABLE agent_activity_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    api_key_id INTEGER NOT NULL,
    agent_name TEXT NULL,
    agent_profile_id INTEGER NULL,
    correlation_id TEXT NULL,
    event_type TEXT NOT NULL,
    resource TEXT NOT NULL,
    status_code INTEGER NOT NULL,
    created_at TEXT NOT NULL
)');

$now = date('Y-m-d H:i:s');
$pdo->exec("INSERT INTO groups (id, name) VALUES (7, 'Operaciones')");
$pdo->exec("INSERT INTO users (id, name, email, status, avatar_style, avatar_seed, group_id)
    VALUES (12, 'Alicia', 'alicia@example.test', 'active', 'sage', '12', 7),
           (13, 'Bruno', 'bruno@example.test', 'active', 'blue', '13', 7)");
$pdo->exec("UPDATE users SET department = 'Operaciones', sex = 'female' WHERE id = 12");
$stmt = $pdo->prepare('INSERT INTO active_sessions (session_id, user_id, started_at, last_seen_at, client_type, expired_at) VALUES (?, ?, ?, ?, ?, NULL)');
$stmt->execute(['session-alicia', 12, $now, $now, 'mobile']);
$stale = date('Y-m-d H:i:s', time() - 300);
$stmt = $pdo->prepare('INSERT INTO active_sessions (session_id, user_id, started_at, last_seen_at, client_type, expired_at) VALUES (?, ?, ?, ?, ?, ?)');
$stmt->execute(['session-bruno', 13, $stale, $stale, 'web', $stale]);
$stmt = $pdo->prepare('INSERT INTO core_audit_log (actor_type, actor_user_id, actor_label, event_type, event_name, resource_type, resource_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$stmt->execute(['staff', 12, 'Alicia', 'object_action', 'clientes.update', 'clientes', '42', $now]);
$stmt = $pdo->prepare('INSERT INTO core_notes (created_by_user_id, created_at) VALUES (?, ?)');
$stmt->execute([12, $now]);
$pdo->exec("INSERT INTO api_keys (id, user_id) VALUES (3, 12)");
$stmt = $pdo->prepare('INSERT INTO agent_activity_log (api_key_id, agent_profile_id, agent_name, correlation_id, event_type, resource, status_code, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$stmt->execute([3, 21, 'Agente CRM', 'corr-12', 'memory.write', 'agent/memory', 200, $now]);

$service = new ActivityObservatoryService($pdo);
$snapshot = $service->snapshot();
$characters = $snapshot['characters'] ?? [];
$alice = array_values(array_filter($characters, static fn (array $character): bool => (int) ($character['id'] ?? 0) === 12))[0] ?? null;
$events = $snapshot['events'] ?? [];

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(count($characters) === 3, 'El observatorio debe exponer usuarios y perfiles IA asignados como personajes.');
$assert(is_array($alice) && ($alice['presence']['state'] ?? '') === 'present', 'La sesión reciente debe marcar al usuario como presente.');
$assert(is_array($alice) && ($alice['department'] ?? '') === 'Operaciones' && !array_key_exists('sex', $alice), 'El personaje debe proyectar departamento sin exponer el sexo en el mapa general.');
$assert(is_array($alice) && str_contains((string) ($alice['avatar_url'] ?? ''), '/lorelei/svg?'), 'El avatar conectado debe elegir una apariencia coherente con el sexo del perfil.');
$assert(is_array($alice) && ($alice['presence']['client_type'] ?? '') === 'mobile', 'La presencia debe conservar si el usuario está conectado desde la app móvil.');
$hermes = array_values(array_filter($characters, static fn (array $character): bool => ($character['entity_type'] ?? '') === 'agent'))[0] ?? null;
$assert(is_array($hermes) && ($hermes['name'] ?? '') === 'Hermes IA' && ($hermes['department'] ?? '') === 'Agentes de IA', 'El agente asignado debe aparecer con el nombre del perfil y el departamento IA.');
$assert(is_array($hermes) && ($hermes['presence']['client_type'] ?? '') === 'agent' && str_contains((string) ($hermes['avatar_url'] ?? ''), '/bottts-neutral/svg?'), 'El personaje IA debe proyectar actividad y avatar robot.');
$assert(is_array($alice) && ($alice['presence']['connected_since'] ?? '') === $now, 'La presencia debe conservar desde cuándo está abierta la sesión.');
$bruno = array_values(array_filter($characters, static fn (array $character): bool => (int) ($character['id'] ?? 0) === 13))[0] ?? null;
$assert(is_array($bruno) && ($bruno['presence']['state'] ?? '') === 'away' && ($bruno['presence']['session_count'] ?? 0) === 0, 'Una sesión cerrada reciente debe conservar la última conexión sin mostrar al usuario como conectado.');
$assert(is_array($alice) && (int) ($alice['metrics']['recent_notes'] ?? 0) === 1, 'Las notas recientes deben alimentar el contador visual.');
$assert(count($events) === 2, 'El feed debe combinar auditoría y actividad agentica.');
$assert(($events[0]['source'] ?? '') !== ($events[1]['source'] ?? ''), 'Las fuentes del feed deben conservar su procedencia.');
$assert(!array_key_exists('request_meta_json', $events[0]) && !array_key_exists('response_meta_json', $events[1]), 'La vista visual no debe filtrar payloads técnicos.');

$detail = $service->userDetail(12);
$assert(is_array($detail) && (($detail['user']['sex'] ?? '') === 'female') && (($detail['user']['sex_label'] ?? '') === 'Mujer'), 'El detalle autorizado debe conservar la información de sexo del perfil.');
$assert(is_array($detail) && count($detail['events'] ?? []) === 2, 'El detalle de personaje debe recuperar toda la actividad reciente del usuario.');
$agentDetail = $service->agentDetail(21);
$assert(is_array($agentDetail) && (($agentDetail['agent']['name'] ?? '') === 'Hermes IA'), 'El detalle del personaje IA debe resolver el perfil asignado.');
$assert(is_array($agentDetail) && count($agentDetail['events'] ?? []) === 1, 'El detalle del personaje IA debe recuperar sus eventos agenticos: ' . json_encode($agentDetail['events'] ?? []));
$incremental = $service->snapshot(40, 1, 1);
$assert(count($incremental['events'] ?? []) === 0, 'Los cursores deben permitir polling incremental sin repetir eventos.');

$adminView = (string) file_get_contents(dirname(__DIR__) . '/admin.php');
$configView = (string) file_get_contents(dirname(__DIR__) . '/views/configuracion.php');
$observatoryView = (string) file_get_contents(dirname(__DIR__) . '/views/partials/audit_observatory.php');
$gate = (string) file_get_contents(dirname(__DIR__) . '/actions/_http_gate.php');
$usersView = (string) file_get_contents(dirname(__DIR__) . '/views/usuarios.php');
$createAction = (string) file_get_contents(dirname(__DIR__) . '/actions/usuarios/create.php');
$updateAction = (string) file_get_contents(dirname(__DIR__) . '/actions/usuarios/update.php');
$staffResource = (string) file_get_contents(dirname(__DIR__) . '/api/resources/StaffResource.php');
$staffSession = (string) file_get_contents(dirname(__DIR__) . '/api/StaffSession.php');
$apiIndex = (string) file_get_contents(dirname(__DIR__) . '/api/index.php');
$sqliteMigration = (string) file_get_contents(dirname(__DIR__) . '/db/migrations/sqlite/20260808_000140_add_user_profile_observatory_fields.sql');
$mysqlMigration = (string) file_get_contents(dirname(__DIR__) . '/db/migrations/mysql/20260808_000140_add_user_profile_observatory_fields.sql');
$mysqlMigrationRepair = (string) file_get_contents(dirname(__DIR__) . '/db/migrations/mysql/20260809_000141_reconcile_user_profile_observatory_migration_checksum.sql');
$sqliteSessionMigration = (string) file_get_contents(dirname(__DIR__) . '/db/migrations/sqlite/20260808_000141_add_active_session_client_type.sql');
$mysqlSessionMigration = (string) file_get_contents(dirname(__DIR__) . '/db/migrations/mysql/20260808_000141_add_active_session_client_type.sql');
$assert(str_contains($adminView, 'audit_mode=office') && str_contains($adminView, 'Abrir Modo oficina'), 'El acceso rápido debe quedar en el topbar con permiso de auditoría.');
$assert(str_contains($configView, "config_load_query['audit_mode'] = 'office'"), 'El shell de configuración debe conservar el modo oficina al cargar la sección.');
$assert(str_contains($observatoryView, 'data-activity-observatory="1"') && str_contains($observatoryView, 'data-observatory-directory'), 'La vista debe ofrecer escena y alternativa textual.');
$assert(str_contains($gate, "configuracion/auditoria_observatorio.php") && str_contains($gate, "configuracion_auditoria.ver"), 'El endpoint debe reutilizar el permiso delegable de auditoría.');
$assert(str_contains($usersView, 'name="department"') && str_contains($usersView, 'name="sex"'), 'El perfil de usuario debe permitir guardar departamento y sexo.');
$assert(str_contains($createAction, ':department') && str_contains($createAction, ':sex') && str_contains($updateAction, 'department = :department') && str_contains($updateAction, 'sex = :sex'), 'Alta y edición deben persistir los nuevos datos del perfil.');
$assert(str_contains($sqliteMigration, 'ADD COLUMN department') && str_contains($sqliteMigration, 'ADD COLUMN sex'), 'SQLite debe migrar los nuevos campos del perfil.');
$assert(str_contains($mysqlMigration, 'ADD COLUMN IF NOT EXISTS department') && str_contains($mysqlMigration, 'ADD COLUMN IF NOT EXISTS sex') && str_contains($mysqlMigration, 'ADD KEY IF NOT EXISTS idx_users_department'), 'MySQL/MariaDB debe migrar los nuevos campos del perfil de forma idempotente.');
$assert(str_contains($mysqlMigrationRepair, '20260808_000140_add_user_profile_observatory_fields.sql') && str_contains($mysqlMigrationRepair, "status = 'applied'"), 'La reconciliación debe actualizar solo el checksum de 000140 ya aplicada.');
$assert(str_contains($sqliteSessionMigration, 'ADD COLUMN client_type') && str_contains($mysqlSessionMigration, 'ADD COLUMN client_type'), 'La sesión debe poder distinguir web y móvil.');
$assert(str_contains($staffResource, 'heartbeat') && str_contains($staffSession, "'mobile'") && str_contains($apiIndex, "'/staff/auth/heartbeat'"), 'La API staff debe publicar el heartbeat móvil.');

echo "activity_observatory_contract_test: OK\n";
