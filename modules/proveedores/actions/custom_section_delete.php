<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

// Elimina una sección personalizada (prov_profile_sections) y toda su configuración
// asociada: campos personalizados (prov_section_cf), valores (prov_section_cfv,
// prov_scf_item_vals) y visibilidad de campos (prov_section_settings).
$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID de sección no válido.'];

try {
    $st = $pdo->prepare('SELECT slug, nombre, is_system FROM prov_profile_sections WHERE id = ?');
    $st->execute([$id]);
    $sec = $st->fetch(PDO::FETCH_ASSOC);
    if (!$sec) return ['ok' => false, 'error' => 'Sección no encontrada.'];
    if ((int)$sec['is_system'] === 1) {
        return ['ok' => false, 'error' => 'Las secciones de sistema no se pueden eliminar; puedes ocultarlas con la casilla de visibilidad.'];
    }

    $slug = (string)$sec['slug'];
    $pdo->beginTransaction();
    // Borrado explícito de valores por si las FK están desactivadas (SQLite)
    $stCf = $pdo->prepare('SELECT id FROM prov_section_cf WHERE seccion = ?');
    $stCf->execute([$slug]);
    $cfIds = array_map('intval', $stCf->fetchAll(PDO::FETCH_COLUMN));
    if ($cfIds !== []) {
        $in = implode(',', $cfIds);
        $pdo->exec("DELETE FROM prov_section_cfv WHERE cf_id IN ({$in})");
        $pdo->exec("DELETE FROM prov_scf_item_vals WHERE cf_id IN ({$in})");
    }
    $pdo->prepare('DELETE FROM prov_section_cf WHERE seccion = ?')->execute([$slug]);
    $pdo->prepare('DELETE FROM prov_section_settings WHERE seccion = ?')->execute([$slug]);
    $pdo->prepare('DELETE FROM prov_profile_sections WHERE id = ?')->execute([$id]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Sección «' . (string)$sec['nombre'] . '» eliminada junto con sus campos y datos.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'error' => 'Error al eliminar la sección.'];
}
