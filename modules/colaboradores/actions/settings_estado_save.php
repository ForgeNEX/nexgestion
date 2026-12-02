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

$op          = trim($_POST['op'] ?? '');
$id          = (int)($_POST['id'] ?? 0);
$nombre      = trim($_POST['nombre'] ?? '');
$colorClass  = trim($_POST['color_class'] ?? 'text-secondary bg-neutral');
$showAsCard  = isset($_POST['show_as_card']) ? 1 : 0;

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
        $st = $pdo->prepare('SELECT slug FROM col_estados WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => false, 'error' => 'Estado no encontrado.'];

        $st2 = $pdo->prepare('SELECT COUNT(*) FROM col_colaboradores WHERE estado = ?');
        $st2->execute([$row['slug']]);
        $cnt = (int)$st2->fetchColumn();
        if ($cnt > 0) return ['ok' => false, 'error' => "No se puede eliminar: hay {$cnt} colaborador(es) con este estado asignado."];

        $pdo->prepare('DELETE FROM col_estados WHERE id = ?')->execute([$id]);
        return ['ok' => true, 'message' => 'Estado eliminado correctamente.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Error al eliminar el estado.'];
    }
}

if ($op === 'toggle_card') {
    if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
    try {
        $pdo->prepare('UPDATE col_estados SET show_as_card = 1 - show_as_card WHERE id = ?')->execute([$id]);
        return ['ok' => true, 'message' => 'Visibilidad de tarjeta actualizada.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Error al actualizar el estado.'];
    }
}

if ($op === 'save') {
    if ($nombre === '') return ['ok' => false, 'error' => 'El nombre del estado es obligatorio.'];

    if ($id > 0) {
        try {
            $st = $pdo->prepare('SELECT id FROM col_estados WHERE id = ?');
            $st->execute([$id]);
            if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Estado no encontrado.'];

            $pdo->prepare('UPDATE col_estados SET nombre = ?, color_class = ?, show_as_card = ? WHERE id = ?')->execute([
                mb_substr($nombre, 0, 100), $colorClass, $showAsCard, $id
            ]);
            return ['ok' => true, 'message' => 'Estado actualizado correctamente.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Error al actualizar el estado.'];
        }
    } else {
        $slug = preg_replace('/[^a-z0-9_]/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nombre)));
        $slug = preg_replace('/_+/', '_', trim($slug, '_')) ?: 'estado_' . time();
        try {
            $base = $slug; $i = 1;
            while (true) {
                $st = $pdo->prepare('SELECT COUNT(*) FROM col_estados WHERE slug = ?');
                $st->execute([$slug]);
                if ((int)$st->fetchColumn() === 0) break;
                $slug = $base . '_' . $i++;
            }
            $orden = (int)$pdo->query('SELECT COALESCE(MAX(orden),0)+1 FROM col_estados')->fetchColumn();
            $pdo->prepare('INSERT INTO col_estados (nombre, slug, color_class, show_as_card, orden) VALUES (?,?,?,?,?)')->execute([
                mb_substr($nombre, 0, 100), $slug, $colorClass, $showAsCard, $orden
            ]);
            return ['ok' => true, 'message' => 'Estado creado correctamente.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Error al crear el estado.'];
        }
    }
}

return ['ok' => false, 'error' => 'Operación no reconocida.'];
