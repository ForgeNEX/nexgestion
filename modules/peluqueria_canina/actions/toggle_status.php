<?php
require_once __DIR__ . '/_guard.php';
$guard = peluqueria_canina_action_bootstrap(__FILE__, ['peluqueria_recepcion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$petId = (int) ($_POST['perro_id'] ?? $_POST['pet_id'] ?? 0);
if ($petId <= 0) {
    return ['ok' => false, 'error' => 'Mascota inválida.'];
}

$status = strtolower(trim((string) ($_POST['estado'] ?? '')));
if (!in_array($status, ['espera', 'lavado', 'corte', 'finalizado'], true)) {
    $status = null;
}

try {
    $st = $pdo->prepare('SELECT en_peluqueria FROM peluqueria_canina_perros WHERE id = :id LIMIT 1');
    $st->execute([':id' => $petId]);
    $current = $st->fetchColumn();
    if ($current === false) {
        return ['ok' => false, 'error' => 'Mascota no encontrada.'];
    }
    $newInShop = ((int) $current) === 1 ? 0 : 1;
    if ($status === null) {
        $status = $newInShop === 1 ? 'lavado' : 'finalizado';
    }

    $up = $pdo->prepare("
        UPDATE peluqueria_canina_perros
        SET en_peluqueria = :in_shop,
            estado = :estado,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $up->execute([
        ':in_shop' => $newInShop,
        ':estado' => $status,
        ':id' => $petId,
    ]);

    return ['ok' => true, 'message' => 'Estado actualizado.', 'redirect' => 'router.php?view=peluqueria_recepcion'];
} catch (Throwable $e) {
    error_log('peluqueria_canina toggle_status error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar estado.'];
}
