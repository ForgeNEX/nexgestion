<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'colaboradores_admin.gestionar', $groupId)
    : false;
if (!$isAdmin) return ['ok' => false, 'error' => 'Acceso denegado.'];

$op     = trim($_POST['op'] ?? '');
$id     = (int)($_POST['id'] ?? 0);
$nombre = trim($_POST['nombre'] ?? '');

if ($op === 'delete') {
    if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
    try {
        // Prevent deleting if collaborators use this type
        $st = $pdo->prepare('SELECT COUNT(*) FROM col_tipos WHERE id = ?');
        $st->execute([$id]);
        $slug = null;
        $st2 = $pdo->prepare('SELECT slug FROM col_tipos WHERE id = ?');
        $st2->execute([$id]);
        $row = $st2->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => false, 'error' => 'Tipo no encontrado.'];
        $slug = $row['slug'];

        $st3 = $pdo->prepare('SELECT COUNT(*) FROM col_colaboradores WHERE tipo = ?');
        $st3->execute([$slug]);
        $cnt = (int)$st3->fetchColumn();
        if ($cnt > 0) return ['ok' => false, 'error' => "No se puede eliminar: hay {$cnt} colaborador(es) con este tipo asignado."];

        $pdo->prepare('DELETE FROM col_tipos WHERE id = ?')->execute([$id]);
        return ['ok' => true, 'message' => 'Tipo eliminado correctamente.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Error al eliminar el tipo.'];
    }
}

if ($op === 'save') {
    if ($nombre === '') return ['ok' => false, 'error' => 'El nombre del tipo es obligatorio.'];
    $slug = preg_replace('/[^a-z0-9_]/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nombre)));
    $slug = preg_replace('/_+/', '_', trim($slug, '_')) ?: 'tipo_' . time();

    if ($id > 0) {
        // Edit
        try {
            $existing = null;
            $st = $pdo->prepare('SELECT slug FROM col_tipos WHERE id = ?');
            $st->execute([$id]);
            $existing = $st->fetchColumn();
            if (!$existing) return ['ok' => false, 'error' => 'Tipo no encontrado.'];

            // Update name; slug stays the same to avoid breaking existing data
            $pdo->prepare('UPDATE col_tipos SET nombre = ? WHERE id = ?')->execute([
                mb_substr($nombre, 0, 100), $id
            ]);
            return ['ok' => true, 'message' => 'Tipo actualizado correctamente.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Error al actualizar el tipo.'];
        }
    } else {
        // Create
        try {
            // Ensure unique slug
            $base = $slug; $i = 1;
            while (true) {
                $st = $pdo->prepare('SELECT COUNT(*) FROM col_tipos WHERE slug = ?');
                $st->execute([$slug]);
                if ((int)$st->fetchColumn() === 0) break;
                $slug = $base . '_' . $i++;
            }
            $orden = (int)$pdo->query('SELECT COALESCE(MAX(orden),0)+1 FROM col_tipos')->fetchColumn();
            $pdo->prepare('INSERT INTO col_tipos (nombre, slug, orden) VALUES (?,?,?)')->execute([
                mb_substr($nombre, 0, 100), $slug, $orden
            ]);
            return ['ok' => true, 'message' => 'Tipo creado correctamente.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Error al crear el tipo. Compruebe que el nombre no esté duplicado.'];
        }
    }
}

return ['ok' => false, 'error' => 'Operación no reconocida.'];
