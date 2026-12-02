<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
// Etiquetas se crean/editan/eliminan desde varias páginas (Panel, Productos,
// Pedidos, Ajustes); basta con tener permiso de edición en cualquiera de ellas.
$guard = proveedores_action_bootstrap(__FILE__, [
    'proveedores_panel.editar',
    'proveedores_productos.editar',
    'proveedores_pedidos.editar',
    'proveedores_ajustes.gestionar',
], ['POST']);
if (!$guard['ok']) return $guard;

// Auto-reparación: la tabla vive en migrate; en despliegues sin migrar no existe
// y todas las operaciones de etiquetas fallarían en silencio.
try {
    $pdo->query('SELECT 1 FROM prov_etiquetas LIMIT 1');
} catch (Throwable $e) {
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS prov_etiquetas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nombre TEXT NOT NULL,
                color_class TEXT NOT NULL DEFAULT 'text-secondary bg-neutral',
                orden INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT (datetime('now')))");
            $pdo->exec("CREATE TABLE IF NOT EXISTS prov_proveedor_etiquetas (
                proveedor_id INTEGER NOT NULL,
                etiqueta_id INTEGER NOT NULL,
                PRIMARY KEY (proveedor_id, etiqueta_id))");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS prov_etiquetas (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                nombre VARCHAR(100) NOT NULL,
                color_class VARCHAR(200) NOT NULL DEFAULT 'text-secondary bg-neutral',
                orden INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS prov_proveedor_etiquetas (
                proveedor_id INT UNSIGNED NOT NULL,
                etiqueta_id INT UNSIGNED NOT NULL,
                PRIMARY KEY (proveedor_id, etiqueta_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    } catch (Throwable $e2) {
        return ['ok' => false, 'error' => 'La tabla de etiquetas no existe y no se pudo crear: ' . mb_substr($e2->getMessage(), 0, 160)];
    }
}

$op         = trim($_POST['op'] ?? '');
$id         = (int)($_POST['id'] ?? 0);
$nombre     = trim($_POST['nombre'] ?? '');
$colorClass = trim($_POST['color_class'] ?? 'text-secondary bg-neutral');

$allowedColors = [
    'text-emerald-700 bg-emerald-500/10',
    'text-secondary bg-neutral',
    'text-red-700 bg-red-500/10',
    'text-amber-700 bg-amber-500/10',
    'text-blue-700 bg-blue-500/10',
    'text-violet-700 bg-violet-500/10',
    'text-rose-700 bg-rose-500/10',
    'text-sky-700 bg-sky-500/10',
];
if (!in_array($colorClass, $allowedColors, true)) {
    $colorClass = 'text-secondary bg-neutral';
}

if ($op === 'delete') {
    if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM prov_proveedor_etiquetas WHERE etiqueta_id = ?');
        $st->execute([$id]);
        $cnt = (int)$st->fetchColumn();

        $pdo->prepare('DELETE FROM prov_etiquetas WHERE id = ?')->execute([$id]);
        return ['ok' => true, 'message' => 'Etiqueta eliminada correctamente.' . ($cnt > 0 ? " ({$cnt} proveedor(es) afectado(s))" : '')];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Error al eliminar la etiqueta: ' . mb_substr($e->getMessage(), 0, 160)];
    }
}

if ($op === 'save') {
    if ($nombre === '') return ['ok' => false, 'error' => 'El nombre de la etiqueta es obligatorio.'];

    if ($id > 0) {
        try {
            $st = $pdo->prepare('SELECT id FROM prov_etiquetas WHERE id = ?');
            $st->execute([$id]);
            if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Etiqueta no encontrada.'];
            $pdo->prepare('UPDATE prov_etiquetas SET nombre=?, color_class=? WHERE id=?')
                ->execute([mb_substr($nombre, 0, 100), $colorClass, $id]);
            return ['ok' => true, 'message' => 'Etiqueta actualizada correctamente.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Error al actualizar la etiqueta: ' . mb_substr($e->getMessage(), 0, 160)];
        }
    } else {
        try {
            $orden = (int)$pdo->query('SELECT COALESCE(MAX(orden),0)+1 FROM prov_etiquetas')->fetchColumn();
            $pdo->prepare('INSERT INTO prov_etiquetas (nombre, color_class, orden) VALUES (?,?,?)')
                ->execute([mb_substr($nombre, 0, 100), $colorClass, $orden]);
            return ['ok' => true, 'message' => 'Etiqueta creada correctamente.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Error al crear la etiqueta: ' . mb_substr($e->getMessage(), 0, 160)];
        }
    }
}

return ['ok' => false, 'error' => 'Operación no reconocida.'];
