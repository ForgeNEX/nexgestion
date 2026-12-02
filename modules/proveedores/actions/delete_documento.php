<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/documentos_helper.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$id = (int)($_POST['doc_id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
try {
    $st = $pdo->prepare('SELECT proveedor_id, nombre_archivo, ruta_archivo FROM prov_documentos WHERE id = ?');
    $st->execute([$id]);
    $doc = $st->fetch(PDO::FETCH_ASSOC);
    $ruta = $doc['ruta_archivo'] ?? null;
    if ($ruta) {
        $path = prov_documentos_root() . '/' . $ruta;
        if (is_file($path)) @unlink($path);
        // Limpieza best-effort del índice de Medios: se intenta primero por
        // ruta (si el esquema real la tiene) y si no por nombre de archivo,
        // ya que no se puede asumir qué columnas expone core_media en producción.
        try {
            $pdo->prepare("DELETE FROM core_media WHERE entity_type = 'proveedores' AND entity_id = ? AND path = ?")
                ->execute([(int)$doc['proveedor_id'], $ruta]);
        } catch (Throwable $eMedia) {
            try {
                $pdo->prepare("DELETE FROM core_media WHERE entity_type = 'proveedores' AND entity_id = ? AND file_name LIKE ?")
                    ->execute([(int)$doc['proveedor_id'], '%' . $doc['nombre_archivo']]);
            } catch (Throwable $eMedia2) {}
        }
    }
    $pdo->prepare('DELETE FROM prov_documentos WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Documento eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el documento.'];
}
