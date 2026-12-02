<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
ob_start();

$result = ['ok' => false, 'error' => null, 'message' => null, 'id' => null];

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }

    // Auto-create tables if missing
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_clientes_peludos_states (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, color TEXT NOT NULL DEFAULT '#3B82F6', is_default INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_clientes_peludos_tags (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, color TEXT NOT NULL DEFAULT '#3B82F6', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_clientes_peludos_states (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL UNIQUE, color VARCHAR(7) NOT NULL DEFAULT '#3B82F6', is_default TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_cp_states_name (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_clientes_peludos_tags (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL UNIQUE, color VARCHAR(7) NOT NULL DEFAULT '#3B82F6', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_cp_tags_name (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    } catch (Throwable $e) {
        error_log('clientes_peludos settings auto-create tables: ' . $e->getMessage());
    }

    $subAction = trim((string) ($_POST['sub_action'] ?? ''));
    $type      = trim((string) ($_POST['type'] ?? ''));
    $id        = (int) ($_POST['id'] ?? 0);
    $name      = trim((string) ($_POST['name'] ?? ''));
    $color     = trim((string) ($_POST['color'] ?? '#3B82F6'));

    if ($subAction === 'create') {
        if (empty($name)) {
            throw new Exception('El nombre no puede estar vacío.');
        }

        if ($type === 'state') {
            try {
                $stmt = $pdo->prepare('INSERT INTO mod_clientes_peludos_states (name, color, is_default) VALUES (:name, :color, 0)');
                if (!$stmt->execute([':name' => $name, ':color' => $color])) {
                    throw new Exception('Error al insertar estado: ' . implode(', ', $stmt->errorInfo()));
                }
                $result['ok'] = true;
                $result['id'] = (int) $pdo->lastInsertId();
                $result['message'] = 'Estado creado correctamente';
            } catch (Throwable $e) {
                throw new Exception('Tabla de estados no disponible: ' . $e->getMessage());
            }

        } elseif ($type === 'tag') {
            try {
                $stmt = $pdo->prepare('INSERT INTO mod_clientes_peludos_tags (name, color) VALUES (:name, :color)');
                if (!$stmt->execute([':name' => $name, ':color' => $color])) {
                    throw new Exception('Error al insertar etiqueta: ' . implode(', ', $stmt->errorInfo()));
                }
                $result['ok'] = true;
                $result['id'] = (int) $pdo->lastInsertId();
                $result['message'] = 'Etiqueta creada correctamente';
            } catch (Throwable $e) {
                throw new Exception('Tabla de etiquetas no disponible: ' . $e->getMessage());
            }

        } elseif ($type === 'breed') {
            try {
                $stmt = $pdo->prepare('INSERT INTO mod_clientes_peludos_breeds (name) VALUES (:name)');
                if (!$stmt->execute([':name' => $name])) {
                    throw new Exception('Error al insertar raza: ' . implode(', ', $stmt->errorInfo()));
                }
                $result['ok'] = true;
                $result['id'] = (int) $pdo->lastInsertId();
                $result['message'] = 'Raza creada correctamente';
            } catch (Throwable $e) {
                throw new Exception('Tabla de razas no disponible: ' . $e->getMessage());
            }

        } else {
            throw new Exception('Tipo no válido: ' . $type);
        }

    } elseif ($subAction === 'update') {
        if ($id <= 0) {
            throw new Exception('ID inválido.');
        }
        if (empty($name)) {
            throw new Exception('El nombre no puede estar vacío.');
        }

        if ($type === 'state') {
            $stmt = $pdo->prepare('SELECT is_default FROM mod_clientes_peludos_states WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $state = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$state) {
                throw new Exception('Estado no encontrado.');
            }

            if ($state['is_default'] && $name !== 'Activo') {
                throw new Exception('No se puede cambiar el nombre del estado por defecto.');
            }

            $stmt = $pdo->prepare('UPDATE mod_clientes_peludos_states SET name = :name, color = :color WHERE id = :id');
            $stmt->execute([':name' => $name, ':color' => $color, ':id' => $id]);
            $result['ok'] = true;

        } elseif ($type === 'tag') {
            $stmt = $pdo->prepare('UPDATE mod_clientes_peludos_tags SET name = :name, color = :color WHERE id = :id');
            $stmt->execute([':name' => $name, ':color' => $color, ':id' => $id]);
            $result['ok'] = true;

        } elseif ($type === 'breed') {
            $stmt = $pdo->prepare('UPDATE mod_clientes_peludos_breeds SET name = :name WHERE id = :id');
            $stmt->execute([':name' => $name, ':id' => $id]);
            $result['ok'] = true;

        } else {
            throw new Exception('Tipo no válido.');
        }

    } elseif ($subAction === 'delete') {
        if ($id <= 0) {
            throw new Exception('ID inválido.');
        }

        if ($type === 'state') {
            $stmt = $pdo->prepare('SELECT is_default FROM mod_clientes_peludos_states WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $state = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$state) {
                throw new Exception('Estado no encontrado.');
            }

            if ($state['is_default']) {
                throw new Exception('No se puede eliminar el estado por defecto.');
            }

            $stmt = $pdo->prepare('DELETE FROM mod_clientes_peludos_states WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $result['ok'] = true;

        } elseif ($type === 'tag') {
            $stmt = $pdo->prepare('DELETE FROM mod_clientes_peludos_tags WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $result['ok'] = true;

        } elseif ($type === 'breed') {
            $stmt = $pdo->prepare('DELETE FROM mod_clientes_peludos_breeds WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $result['ok'] = true;

        } else {
            throw new Exception('Tipo no válido.');
        }

    } else {
        throw new Exception('Acción no válida.');
    }

} catch (PDOException $e) {
    error_log('Database error: ' . $e->getMessage());
    $result['error'] = 'Error de base de datos: ' . $e->getMessage();

} catch (Throwable $e) {
    error_log('Settings error: ' . $e->getMessage());
    $result['error'] = $e->getMessage();
}

ob_end_clean();
header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
