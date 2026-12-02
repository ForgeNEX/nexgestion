<?php
/**
 * Harness de preview standalone de /workspace (reconstruido 28-jul-2026 tras
 * perderse entre sesiones). Provee lo mínimo que router.php y los módulos
 * (sobre todo la suite gob_*) asumen que aporta el core real: conexión PDO
 * SQLite, sesión con un usuario "admin" ya autenticado, helper global s(),
 * app_path()/app_public_url(), di_ensure_columns() y las tablas núcleo
 * mínimas (clients/users) de las que dependen los módulos gob_* (crm_core).
 *
 * Idempotente: cada CREATE TABLE usa IF NOT EXISTS y los install.sqlite.sql +
 * seed.preview.php de cada módulo se ejecutan también de forma idempotente
 * (guardas propias por COUNT / gob_settings). Los fallos de un módulo NO
 * deben impedir que arranque el resto (try/catch por módulo).
 */

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($_SESSION['user_id'])) $_SESSION['user_id'] = 1;
if (!isset($_SESSION['is_admin'])) $_SESSION['is_admin'] = 1;
if (!isset($_SESSION['group_id'])) $_SESSION['group_id'] = 1;

if (!function_exists('s')) {
    function s($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('app_path')) {
    function app_path(string $rel): string { return $rel; }
}
if (!function_exists('app_public_url')) {
    function app_public_url(string $alias, array $params = []): string {
        $qs = $params ? ('&' . http_build_query($params)) : '';
        return 'router.php?public=' . rawurlencode($alias) . $qs;
    }
}
if (!function_exists('app_verify_same_origin_request')) {
    function app_verify_same_origin_request(): bool { return true; } // preview: sin CSRF real
}
if (!function_exists('di_ensure_columns')) {
    /** Añade columnas idempotentemente a una tabla ya existente (SQLite). */
    function di_ensure_columns(PDO $pdo, string $table, array $cols): void {
        try {
            $existing = [];
            foreach ($pdo->query("PRAGMA table_info($table)") as $c) { $existing[$c['name']] = true; }
            foreach ($cols as $col => $type) {
                if (!isset($existing[$col])) {
                    $pdo->exec("ALTER TABLE $table ADD COLUMN $col $type");
                }
            }
        } catch (Throwable $e) { /* tabla no existe todavía: el install.sql la crea ya con la columna */ }
    }
}

$dbFile = __DIR__ . '/_mascotas_preview.db';
try {
    $pdo = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = OFF');
} catch (Throwable $e) {
    http_response_code(500);
    die('No se pudo abrir la BD de preview: ' . htmlspecialchars($e->getMessage()));
}
$GLOBALS['pdo'] = $pdo;

// ── Núcleo mínimo (crm_core): clients/users, de los que dependen TODOS los
//    módulos gob_* (client_id, responsable_id, user_id...). ──────────────────
$pdo->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT,
    is_admin INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    address TEXT,
    zona TEXT,
    email TEXT,
    phone TEXT,
    nif TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)");
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    $pdo->exec("INSERT INTO users (id, name, email, is_admin) VALUES (1, 'Admin Preview', 'admin@preview.local', 1)");
    $pdo->exec("INSERT INTO users (name, email, is_admin) VALUES ('Jefe de Obra Demo', 'jefeobra@preview.local', 0)");
}
if ((int)$pdo->query('SELECT COUNT(*) FROM clients')->fetchColumn() === 0) {
    $pdo->exec("INSERT INTO clients (name, address, zona, email, phone, nif) VALUES
        ('Promociones Alcázar SL', 'Av. de la Constitución 12, Sevilla', 'Sevilla capital', 'contacto@alcazarsl.es', '954111222', 'B41000001'),
        ('Residencial Los Olivos', 'Calle Feria 45, Sevilla', 'Sevilla capital', 'admin@losolivos.es', '954333444', 'B41000002'),
        ('Constructora Guadalquivir', 'Pol. Ind. La Negrilla, Sevilla', 'Sevilla este', 'info@guadalquivirsa.es', '954555666', 'B41000003')");
}

// ── Instala esquema + seed de cada módulo gob_* (y gob_base primero: los demás
//    dependen de sus tablas transversales). Tolerante a fallos por módulo. ───
$gobModulesOrder = [
    'gob_base', 'gob_seguimientos', 'gob_reservas', 'gob_clientes360',
    'gob_presupuestos', 'gob_obras', 'gob_finanzas', 'gob_rrhh',
    'gob_compras', 'gob_postventa', 'gob_ia', 'gob_mercado_precios',
    // Módulos externos que reutilizan el mismo cargador de install/seed.
    'flota', 'captacion_vehiculos',
];
foreach ($gobModulesOrder as $gobMod) {
    $modRoot = __DIR__ . '/' . $gobMod;
    if (!is_dir($modRoot)) continue;
    try {
        $sqlFile = $modRoot . '/db/install.sqlite.sql';
        if (is_file($sqlFile)) {
            $sql = (string)file_get_contents($sqlFile);
            // Quita las líneas de comentario COMPLETAS antes de trocear en
            // sentencias: si no, una sentencia real precedida de comentarios
            // de cabecera (patrón habitual al inicio de estos ficheros) cae
            // en el mismo "chunk" que el comentario y el filtro de abajo
            // ("empieza por --") la descarta ENTERA junto al comentario.
            $sqlNoComments = implode("\n", array_filter(
                explode("\n", str_replace("\r\n", "\n", $sql)),
                static fn($line) => strpos(ltrim($line), '--') !== 0
            ));
            // Ejecuta sentencia a sentencia: exec() de PDO SQLite no soporta
            // fiablemente varios statements separados por ';' en un solo exec.
            foreach (array_filter(array_map('trim', explode(';', $sqlNoComments))) as $stmt) {
                $stmt = trim($stmt);
                if ($stmt === '') continue;
                try { $pdo->exec($stmt); } catch (Throwable $e) { /* CREATE INDEX duplicado, etc. */ }
            }
        }
    } catch (Throwable $e) {
        error_log("[preview db.php] fallo install {$gobMod}: " . $e->getMessage());
    }
}
foreach ($gobModulesOrder as $gobMod) {
    $modRoot = __DIR__ . '/' . $gobMod;
    if (!is_dir($modRoot)) continue;
    try {
        $seedFile = $modRoot . '/db/seed.preview.php';
        if (is_file($seedFile)) {
            (function () use ($pdo, $seedFile) { require $seedFile; })();
        }
    } catch (Throwable $e) {
        error_log("[preview db.php] fallo seed {$gobMod}: " . $e->getMessage());
    }
}
