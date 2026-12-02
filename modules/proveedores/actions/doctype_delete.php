<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$id = (int)($_POST['id'] ?? 0);

if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

try {
    // Get the slug
    $st = $pdo->prepare('SELECT slug FROM prov_tipos_documento WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Tipo no encontrado.'];

    $slug = $row['slug'];

    // Check if documents use this type
    $st = $pdo->prepare('SELECT COUNT(*) FROM prov_documentos WHERE tipo=?');
    $st->execute([$slug]);
    $count = (int)$st->fetchColumn();

    if ($count > 0) {
        return ['ok' => false, 'error' => 'No se puede eliminar: hay ' . $count . ' documento(s) usando este tipo. Reasigna primero los documentos.'];
    }

    // Delete the type
    $st = $pdo->prepare('DELETE FROM prov_tipos_documento WHERE id=?');
    $st->execute([$id]);
    return ['ok' => true, 'message' => 'Tipo de documento eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar: ' . $e->getMessage()];
}
