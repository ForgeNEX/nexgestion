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

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim($_POST['nombre'] ?? '');
$icono  = trim($_POST['icono'] ?? '');
$orden  = (int)($_POST['orden'] ?? 0);

if ($nombre === '') return ['ok' => false, 'error' => 'El nombre de la sección es obligatorio.'];

try {
    if ($id > 0) {
        $st = $pdo->prepare('SELECT id, is_system FROM col_profile_sections WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => false, 'error' => 'Sección no encontrada.'];
        if ($row['is_system']) return ['ok' => false, 'error' => 'Las secciones del sistema no se pueden modificar.'];

        $pdo->prepare('UPDATE col_profile_sections SET nombre = ?, icono = ?, orden = ? WHERE id = ?')
            ->execute([mb_substr($nombre, 0, 100), mb_substr($icono, 0, 100), $orden, $id]);
        return ['ok' => true, 'message' => 'Sección personalizada actualizada correctamente.'];
    } else {
        $slug = 'sec_' . preg_replace('/[^a-z0-9_]/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nombre)));
        $slug = preg_replace('/_+/', '_', trim($slug, '_')) ?: 'sec_' . time();

        $base = $slug; $i = 1;
        while (true) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM col_profile_sections WHERE slug = ?');
            $st->execute([$slug]);
            if ((int)$st->fetchColumn() === 0) break;
            $slug = $base . '_' . $i++;
        }

        if ($orden <= 0) {
            $st = $pdo->query('SELECT COALESCE(MAX(orden), 0) + 1 FROM col_profile_sections');
            $orden = (int)$st->fetchColumn();
        }

        $pdo->prepare('INSERT INTO col_profile_sections (slug, nombre, icono, orden, visible, is_system) VALUES (?,?,?,?,1,0)')
            ->execute([mb_substr($slug, 0, 100), mb_substr($nombre, 0, 100), mb_substr($icono, 0, 100), $orden]);
        return ['ok' => true, 'message' => 'Sección personalizada creada correctamente.'];
    }
} catch (Throwable $e) {
    error_log('custom_section_save error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la sección: ' . $e->getMessage()];
}
