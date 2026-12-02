<?php
require_once __DIR__ . '/_guard.php';
$guard = peluqueria_canina_action_bootstrap(__FILE__, ['peluqueria_recepcion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$petId = (int) ($_POST['perro_id'] ?? $_POST['pet_id'] ?? 0);
$productId = (int) ($_POST['producto_id'] ?? $_POST['product_id'] ?? 0);
$notes = trim((string) ($_POST['notas'] ?? ''));
$userId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

if ($petId <= 0 || $productId <= 0) {
    return ['ok' => false, 'error' => 'Mascota o producto inválido.'];
}

try {
    $chkPet = $pdo->prepare('SELECT id FROM peluqueria_canina_perros WHERE id = :id LIMIT 1');
    $chkPet->execute([':id' => $petId]);
    if (!$chkPet->fetchColumn()) {
        return ['ok' => false, 'error' => 'Mascota no encontrada.'];
    }

    $chkPr = $pdo->prepare('SELECT id FROM peluqueria_canina_productos WHERE id = :id AND activo = 1 LIMIT 1');
    $chkPr->execute([':id' => $productId]);
    if (!$chkPr->fetchColumn()) {
        return ['ok' => false, 'error' => 'Producto no disponible.'];
    }

    $ins = $pdo->prepare("
        INSERT INTO peluqueria_canina_perro_productos
        (perro_id, producto_id, notas, aplicado_por, aplicado_at)
        VALUES
        (:perro_id, :producto_id, :notas, :aplicado_por, CURRENT_TIMESTAMP)
    ");
    $ins->execute([
        ':perro_id' => $petId,
        ':producto_id' => $productId,
        ':notas' => $notes !== '' ? mb_substr($notes, 0, 500, 'UTF-8') : null,
        ':aplicado_por' => $userId > 0 ? $userId : null,
    ]);

    return ['ok' => true, 'message' => 'Producto aplicado.', 'redirect' => 'router.php?view=peluqueria_recepcion'];
} catch (Throwable $e) {
    error_log('peluqueria_canina apply_product error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar el producto aplicado.'];
}
