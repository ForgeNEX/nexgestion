<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (CRM_INSTALLED) {
    header('Location: index.php');
    exit;
}

function installer_config_path(): string
{
    return __DIR__ . DIRECTORY_SEPARATOR . '.env';
}

function installer_license_path(): string
{
    return is_file(__DIR__ . DIRECTORY_SEPARATOR . 'LICENSE') ? (__DIR__ . DIRECTORY_SEPARATOR . 'LICENSE') : (__DIR__ . DIRECTORY_SEPARATOR . 'LICENSE.txt');
}

function installer_read_license_markdown(): string
{
    $path = installer_license_path();
    if (!is_file($path)) {
        return "# Licencia no disponible\n\nNo se encontró `LICENSE` en la raíz del proyecto.";
    }

    $contents = @file_get_contents($path);
    if (!is_string($contents) || trim($contents) === '') {
        return "# Licencia no disponible\n\n`LICENSE` está vacío o no se pudo leer.";
    }

    return $contents;
}

function installer_quote_env_value($value): string
{
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    return '"' . addcslashes((string) $value, "\\\"\n\r\t$") . '"';
}

function installer_write_env(array $values): array
{
    $path = installer_config_path();
    $existing = [];
    if (is_file($path)) {
        $raw = (string) @file_get_contents($path);
        $lines = preg_split('/\R/u', $raw) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $parts = explode('=', $trimmed, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $k = trim($parts[0]);
            $v = trim($parts[1]);
            if ($k !== '') {
                $existing[$k] = $v;
            }
        }
    }

    foreach ($values as $key => $value) {
        $existing[(string) $key] = installer_quote_env_value($value);
    }

    $orderedKeys = [
        'CRM_INSTALLED',
        'APP_NAME',
        'APP_VERSION',
        'DB_DRIVER',
        'DB_HOST',
        'DB_PORT',
        'DB_NAME',
        'DB_USER',
        'DB_PASS',
        'DB_PATH',
        'COLOR_PRIMARY',
        'COLOR_SECONDARY',
        'COLOR_TERTIARY',
        'COLOR_NEUTRAL',
        'COLOR_SURFACE',
    ];

    $lines = [];
    foreach ($orderedKeys as $k) {
        if (array_key_exists($k, $existing)) {
            $lines[] = $k . '=' . $existing[$k];
            unset($existing[$k]);
        }
    }
    foreach ($existing as $k => $v) {
        $lines[] = $k . '=' . $v;
    }
    $content = implode(PHP_EOL, $lines) . PHP_EOL;

    $result = @file_put_contents($path, $content);
    if ($result === false) {
        return ['ok' => false, 'error' => 'No se pudo guardar .env (permisos insuficientes).'];
    }

    return ['ok' => true];
}

function installer_preflight_checks(): array
{
    $checks = [];
    $checks[] = [
        'label' => 'PHP >= 8.1',
        'ok' => version_compare(PHP_VERSION, '8.1.0', '>='),
        'detail' => PHP_VERSION,
    ];
    $checks[] = [
        'label' => 'Extensión PDO',
        'ok' => extension_loaded('pdo'),
        'detail' => extension_loaded('pdo') ? 'OK' : 'No disponible',
    ];
    $checks[] = [
        'label' => '.env writable',
        'ok' => (is_file(installer_config_path()) && is_writable(installer_config_path())) || (!is_file(installer_config_path()) && is_writable(__DIR__)),
        'detail' => installer_config_path(),
    ];
    $checks[] = [
        'label' => 'Carpeta raíz writable',
        'ok' => is_writable(__DIR__),
        'detail' => __DIR__,
    ];
    $checks[] = [
        'label' => 'Extensión pdo_mysql',
        'ok' => extension_loaded('pdo_mysql'),
        'detail' => extension_loaded('pdo_mysql') ? 'OK' : 'No disponible',
    ];
    $checks[] = [
        'label' => 'Extensión pdo_sqlite',
        'ok' => extension_loaded('pdo_sqlite'),
        'detail' => extension_loaded('pdo_sqlite') ? 'OK' : 'No disponible',
    ];

    return $checks;
}

$checks = installer_preflight_checks();
$hasFatalPreflight = false;
foreach ($checks as $check) {
    if (!($check['ok'] ?? false) && in_array($check['label'], ['PHP >= 8.1', 'Extensión PDO', '.env writable'], true)) {
        $hasFatalPreflight = true;
        break;
    }
}

$driver = strtolower(trim((string) ($_POST['db_driver'] ?? DB_DRIVER)));
if (!in_array($driver, ['mysql', 'sqlite'], true)) {
    $driver = 'mysql';
}

$dbHost = trim((string) ($_POST['db_host'] ?? DB_HOST));
$dbPort = (int) ($_POST['db_port'] ?? DB_PORT);
$dbName = trim((string) ($_POST['db_name'] ?? DB_NAME));
$dbUser = trim((string) ($_POST['db_user'] ?? DB_USER));
$dbPass = (string) ($_POST['db_pass'] ?? DB_PASS);
$dbPath = trim((string) ($_POST['db_path'] ?? DB_PATH));

$adminName = trim((string) ($_POST['admin_name'] ?? 'Administrador'));
$adminEmail = trim((string) ($_POST['admin_email'] ?? 'admin@crm.com'));
$adminPassword = (string) ($_POST['admin_password'] ?? '');

$error = null;
$success = null;
$licenseAccepted = !empty($_SESSION['installer_license_accepted']);
$licenseMarkdown = installer_read_license_markdown();
$step = strtolower(trim((string) ($_GET['step'] ?? ($licenseAccepted ? 'form' : 'license'))));
if (!in_array($step, ['license', 'form', 'bootstrap'], true)) {
    $step = $licenseAccepted ? 'form' : 'license';
}
if (!$licenseAccepted) {
    $step = 'license';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept_license'])) {
    if (isset($_POST['license_ack']) && $_POST['license_ack'] === '1') {
        $_SESSION['installer_license_accepted'] = true;
        header('Location: install.php?step=form');
        exit;
    }
    $error = 'Debes aceptar la licencia para continuar con la instalación.';
    $step = 'license';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'form' && !$hasFatalPreflight) {
    if ($driver === 'mysql' && !extension_loaded('pdo_mysql')) {
        $error = 'No está disponible la extensión pdo_mysql.';
    } elseif ($driver === 'sqlite' && !extension_loaded('pdo_sqlite')) {
        $error = 'No está disponible la extensión pdo_sqlite.';
    } elseif ($adminName === '' || $adminEmail === '' || $adminPassword === '') {
        $error = 'Debes completar los datos del administrador inicial.';
    } elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'El email del administrador no es válido.';
    } elseif (strlen($adminPassword) < 8) {
        $error = 'La contraseña del administrador debe tener al menos 8 caracteres.';
    } elseif ($driver === 'mysql' && ($dbHost === '' || $dbName === '' || $dbUser === '' || $dbPort <= 0)) {
        $error = 'Completa todos los campos de conexión MySQL.';
    } elseif ($driver === 'sqlite' && $dbPath === '') {
        $error = 'Debes indicar la ruta del archivo SQLite.';
    } else {
        // Test de conexión antes de persistir .env.
        try {
            if ($driver === 'mysql') {
                $dsn = 'mysql:host=' . $dbHost . ';port=' . $dbPort . ';dbname=' . $dbName . ';charset=utf8mb4';
                $testPdo = new PDO($dsn, $dbUser, $dbPass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                $testPdo->query('SELECT 1');
            } else {
                $sqliteDir = dirname($dbPath);
                if (!is_dir($sqliteDir)) {
                    @mkdir($sqliteDir, 0775, true);
                }
                if (!is_dir($sqliteDir) || !is_writable($sqliteDir)) {
                    throw new RuntimeException('La carpeta destino de SQLite no es escribible: ' . $sqliteDir);
                }
                $testPdo = new PDO('sqlite:' . $dbPath, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $testPdo->query('SELECT 1');
            }
        } catch (Throwable $e) {
            $error = 'No se pudo conectar a la base de datos: ' . $e->getMessage();
        }

        if ($error === null) {
            $_SESSION['installer_admin'] = [
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => $adminPassword,
            ];

            $write = installer_write_env([
                'CRM_INSTALLED' => false,
                'DB_DRIVER' => $driver,
                'DB_HOST' => $dbHost,
                'DB_PORT' => $dbPort,
                'DB_NAME' => $dbName,
                'DB_USER' => $dbUser,
                'DB_PASS' => $dbPass,
                'DB_PATH' => $dbPath,
            ]);
            if (!($write['ok'] ?? false)) {
                $error = (string) ($write['error'] ?? 'No se pudo guardar .env.');
            } else {
                header('Location: install.php?step=bootstrap');
                exit;
            }
        }
    }
}

if ($step === 'bootstrap' && !$hasFatalPreflight) {
    $adminData = $_SESSION['installer_admin'] ?? null;
    if (!is_array($adminData) || empty($adminData['email']) || empty($adminData['password']) || empty($adminData['name'])) {
        $error = 'No hay datos de administrador pendientes. Completa el formulario de instalación.';
        $step = 'form';
    } else {
        try {
            require __DIR__ . '/db.php';

            $adminGroupId = (int) ($pdo->query("SELECT id FROM groups WHERE name = 'Administrador' LIMIT 1")->fetchColumn() ?: 0);
            if ($adminGroupId <= 0) {
                $insertGroup = $pdo->prepare('INSERT INTO groups (name, description) VALUES (:name, :description)');
                $insertGroup->execute([
                    ':name' => 'Administrador',
                    ':description' => 'Acceso total al sistema y configuración',
                ]);
                $adminGroupId = (int) $pdo->lastInsertId();
            }

            $userId = (int) ($pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
            if ($userId > 0) {
                $updateUser = $pdo->prepare("
                    UPDATE users
                    SET group_id = :group_id,
                        name = :name,
                        email = :email,
                        password_hash = :password_hash,
                        status = 'active'
                    WHERE id = :id
                ");
                $updateUser->execute([
                    ':group_id' => $adminGroupId,
                    ':name' => (string) $adminData['name'],
                    ':email' => (string) $adminData['email'],
                    ':password_hash' => password_hash((string) $adminData['password'], PASSWORD_DEFAULT),
                    ':id' => $userId,
                ]);
            } else {
                $insertUser = $pdo->prepare("
                    INSERT INTO users (group_id, name, email, password_hash, status)
                    VALUES (:group_id, :name, :email, :password_hash, 'active')
                ");
                $insertUser->execute([
                    ':group_id' => $adminGroupId,
                    ':name' => (string) $adminData['name'],
                    ':email' => (string) $adminData['email'],
                    ':password_hash' => password_hash((string) $adminData['password'], PASSWORD_DEFAULT),
                ]);
            }

            $writeInstalled = installer_write_env(['CRM_INSTALLED' => true]);
            if (!($writeInstalled['ok'] ?? false)) {
                throw new RuntimeException((string) ($writeInstalled['error'] ?? 'No se pudo marcar CRM_INSTALLED=true.'));
            }

            unset($_SESSION['installer_admin']);
            unset($_SESSION['installer_license_accepted']);
            $success = 'Instalación completada correctamente. Ya puedes iniciar sesión.';
        } catch (Throwable $e) {
            $error = 'Falló la inicialización final: ' . $e->getMessage();
            $step = 'form';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalador - <?php echo APP_NAME; ?></title>
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico">
    <link rel="stylesheet" href="assets/css/compiled.css">
    <style>
        .license-content h1, .license-content h2, .license-content h3 { font-weight: 700; margin-top: 1.25rem; margin-bottom: 0.5rem; color: #0f172a; }
        .license-content h1 { font-size: 1.5rem; }
        .license-content h2 { font-size: 1.25rem; }
        .license-content h3 { font-size: 1.1rem; }
        .license-content p, .license-content ul, .license-content ol, .license-content pre, .license-content blockquote { margin: 0.75rem 0; color: #1e293b; line-height: 1.6; }
        .license-content ul, .license-content ol { padding-left: 1.25rem; }
        .license-content li { margin: 0.25rem 0; }
        .license-content hr { border: 0; border-top: 1px solid #cbd5e1; margin: 1rem 0; }
        .license-content code { background: #f1f5f9; padding: 0.1rem 0.35rem; border-radius: 0.25rem; font-size: 0.9em; }
        .license-content pre { background: #0f172a; color: #e2e8f0; padding: 0.75rem; border-radius: 0.5rem; overflow: auto; }
        .license-content a { color: #c2410c; text-decoration: underline; }
    </style>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
    <div class="max-w-5xl mx-auto py-10 px-4">
        <div class="mb-8">
            <h1 class="text-3xl font-bold tracking-tight">Instalador de <?php echo APP_NAME; ?></h1>
            <p class="text-sm text-slate-600 mt-2">
                <?php echo $step === 'license' ? 'Paso 1: revisión y aceptación de licencia.' : 'Configura entorno, base de datos y administrador inicial.'; ?>
            </p>
        </div>

        <?php if ($success !== null): ?>
            <div class="mb-6 rounded border border-emerald-300 bg-emerald-50 px-4 py-3 text-emerald-800">
                <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <a href="<?php echo htmlspecialchars(app_path('login.php'), ENT_QUOTES, 'UTF-8'); ?>" class="inline-flex items-center rounded bg-emerald-600 text-white px-4 py-2 font-semibold hover:bg-emerald-700">Ir al login</a>
            <?php exit; ?>
        <?php endif; ?>

        <?php if ($error !== null): ?>
            <div class="mb-6 rounded border border-red-300 bg-red-50 px-4 py-3 text-red-800">
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <?php if ($step === 'license'): ?>
            <div class="rounded border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900 mb-5">
                <p class="text-sm">
                    <strong>IMPORTANTE:</strong> Debes leer y aceptar la licencia antes de continuar con la instalación.
                </p>
            </div>
            <div class="rounded border border-slate-200 bg-white p-6">
                <h2 class="text-lg font-semibold mb-3">Licencia de uso</h2>
                <p class="text-sm text-slate-600 mb-4">Contenido cargado desde <code>LICENSE</code> (AGPL-3.0).</p>
                <div id="license-content" class="license-content rounded border border-slate-200 bg-slate-50 p-4 max-h-[60vh] overflow-auto"></div>
                <noscript>
                    <pre class="mt-4 rounded border border-slate-200 bg-slate-50 p-4 text-xs whitespace-pre-wrap"><?php echo htmlspecialchars($licenseMarkdown, ENT_QUOTES, 'UTF-8'); ?></pre>
                </noscript>

                <form method="post" class="mt-6 space-y-4">
                    <label class="flex items-start gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="license_ack" value="1" class="mt-1 h-4 w-4 rounded border-slate-300 text-orange-600 focus:ring-orange-500">
                        <span>He leído y acepto la licencia del software.</span>
                    </label>
                    <button type="submit" name="accept_license" value="1" class="inline-flex items-center rounded bg-orange-600 text-white px-4 py-2 font-semibold hover:bg-orange-700">
                        Aceptar y continuar
                    </button>
                </form>
            </div>
        <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-1 rounded border border-slate-200 bg-white p-4">
                <h2 class="font-semibold mb-3">Pre-check</h2>
                <ul class="space-y-2 text-sm">
                    <?php foreach ($checks as $check): ?>
                        <li class="flex items-start justify-between gap-3">
                            <span><?php echo htmlspecialchars((string) $check['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="<?php echo !empty($check['ok']) ? 'text-emerald-700' : 'text-red-700'; ?>">
                                <?php echo !empty($check['ok']) ? 'OK' : 'FAIL'; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($hasFatalPreflight): ?>
                    <p class="mt-4 text-xs text-red-700">Corrige los errores críticos antes de continuar.</p>
                <?php endif; ?>
            </div>

            <div class="lg:col-span-2 rounded border border-slate-200 bg-white p-6">
                <form method="post" class="space-y-5" <?php echo $hasFatalPreflight ? 'aria-disabled="true"' : ''; ?>>
                    <div>
                        <h2 class="font-semibold mb-3">Base de datos</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="md:col-span-2">
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Driver</label>
                                <select name="db_driver" id="db-driver" class="w-full rounded border border-slate-300 px-3 py-2">
                                    <option value="mysql" <?php echo $driver === 'mysql' ? 'selected' : ''; ?>>MySQL</option>
                                    <option value="sqlite" <?php echo $driver === 'sqlite' ? 'selected' : ''; ?>>SQLite</option>
                                </select>
                            </div>

                            <div class="db-mysql">
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Host</label>
                                <input type="text" name="db_host" value="<?php echo htmlspecialchars($dbHost, ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded border border-slate-300 px-3 py-2">
                            </div>
                            <div class="db-mysql">
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Puerto</label>
                                <input type="number" name="db_port" min="1" value="<?php echo (int) $dbPort; ?>" class="w-full rounded border border-slate-300 px-3 py-2">
                            </div>
                            <div class="db-mysql">
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Base de datos</label>
                                <input type="text" name="db_name" value="<?php echo htmlspecialchars($dbName, ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded border border-slate-300 px-3 py-2">
                            </div>
                            <div class="db-mysql">
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Usuario</label>
                                <input type="text" name="db_user" value="<?php echo htmlspecialchars($dbUser, ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded border border-slate-300 px-3 py-2">
                            </div>
                            <div class="db-mysql md:col-span-2">
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Contraseña</label>
                                <input type="password" name="db_pass" value="<?php echo htmlspecialchars($dbPass, ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded border border-slate-300 px-3 py-2">
                            </div>

                            <div class="db-sqlite md:col-span-2">
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Ruta archivo SQLite</label>
                                <input type="text" name="db_path" value="<?php echo htmlspecialchars($dbPath, ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded border border-slate-300 px-3 py-2">
                            </div>
                        </div>
                    </div>

                    <div>
                        <h2 class="font-semibold mb-3">Administrador inicial</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="md:col-span-2">
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Nombre</label>
                                <input type="text" name="admin_name" value="<?php echo htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded border border-slate-300 px-3 py-2" required>
                            </div>
                            <div>
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Email</label>
                                <input type="email" name="admin_email" value="<?php echo htmlspecialchars($adminEmail, ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded border border-slate-300 px-3 py-2" required>
                            </div>
                            <div>
                                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Contraseña</label>
                                <input type="password" name="admin_password" class="w-full rounded border border-slate-300 px-3 py-2" required minlength="8">
                            </div>
                        </div>
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="inline-flex items-center rounded bg-orange-600 text-white px-4 py-2 font-semibold hover:bg-orange-700 disabled:opacity-50" <?php echo $hasFatalPreflight ? 'disabled' : ''; ?>>
                            Guardar configuración e instalar
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="assets/vendor/marked/marked.min.js?v=1"></script>
    <script>
    (function () {
        const target = document.getElementById('license-content');
        if (target && typeof marked !== 'undefined') {
            const markdown = <?php echo json_encode($licenseMarkdown, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            target.innerHTML = marked.parse(markdown, {
                breaks: true,
                mangle: false,
                headerIds: false
            });
        }
    })();

    (function () {
        if (<?php echo json_encode($step, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> === 'license') {
            return;
        }

    (function () {
        const driver = document.getElementById('db-driver');
        const mysqlBlocks = document.querySelectorAll('.db-mysql');
        const sqliteBlocks = document.querySelectorAll('.db-sqlite');
        if (!driver) return;

        const toggle = function () {
            const isMysql = driver.value === 'mysql';
            mysqlBlocks.forEach((el) => {
                el.style.display = isMysql ? '' : 'none';
            });
            sqliteBlocks.forEach((el) => {
                el.style.display = isMysql ? 'none' : '';
            });
        };

        driver.addEventListener('change', toggle);
        toggle();
    })();
    })();
    </script>
</body>
</html>
