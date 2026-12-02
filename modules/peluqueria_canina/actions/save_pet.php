<?php
require_once __DIR__ . '/_guard.php';
$guard = peluqueria_canina_action_bootstrap(__FILE__, ['peluqueria_perros.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$petId = (int) ($_POST['pet_id'] ?? 0);
$clienteId = (int) ($_POST['cliente_id'] ?? 0);
$nombre = trim((string) ($_POST['nombre'] ?? ''));
$tipoPelo = trim((string) ($_POST['tipo_pelo'] ?? ''));
$alergias = trim((string) ($_POST['alergias'] ?? ''));
$tamano = strtolower(trim((string) ($_POST['tamano'] ?? 'mediano')));
$preferencias = trim((string) ($_POST['preferencias'] ?? ''));
$productosRecomendados = trim((string) ($_POST['productos_recomendados'] ?? ''));
$redirect = trim((string) ($_POST['redirect'] ?? ''));
$publicToken = bin2hex(random_bytes(16));

if ($clienteId <= 0 || $nombre === '') {
    return ['ok' => false, 'error' => 'Cliente y nombre de mascota son obligatorios.'];
}
if (!in_array($tamano, ['pequeno', 'mediano', 'grande', 'gigante'], true)) {
    $tamano = 'mediano';
}

try {
    if ($petId > 0) {
        $stmt = $pdo->prepare("
            UPDATE peluqueria_canina_perros
            SET cliente_id = :cliente_id,
                nombre = :nombre,
                tipo_pelo = :tipo_pelo,
                alergias = :alergias,
                tamano = :tamano,
                preferencias = :preferencias,
                productos_recomendados = :productos_recomendados,
                public_token = COALESCE(NULLIF(public_token, ''), :public_token),
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':cliente_id' => $clienteId,
            ':nombre' => $nombre,
            ':tipo_pelo' => $tipoPelo !== '' ? $tipoPelo : null,
            ':alergias' => $alergias !== '' ? $alergias : null,
            ':tamano' => $tamano,
            ':preferencias' => $preferencias !== '' ? $preferencias : null,
            ':productos_recomendados' => $productosRecomendados !== '' ? $productosRecomendados : null,
            ':public_token' => $publicToken,
            ':id' => $petId,
        ]);
        $msg = "Mascota '{$nombre}' actualizada.";
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO peluqueria_canina_perros
            (cliente_id, nombre, tipo_pelo, alergias, tamano, preferencias, productos_recomendados, en_peluqueria, estado, public_token, created_at, updated_at)
            VALUES
            (:cliente_id, :nombre, :tipo_pelo, :alergias, :tamano, :preferencias, :productos_recomendados, 0, 'espera', :public_token, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':cliente_id' => $clienteId,
            ':nombre' => $nombre,
            ':tipo_pelo' => $tipoPelo !== '' ? $tipoPelo : null,
            ':alergias' => $alergias !== '' ? $alergias : null,
            ':tamano' => $tamano,
            ':preferencias' => $preferencias !== '' ? $preferencias : null,
            ':productos_recomendados' => $productosRecomendados !== '' ? $productosRecomendados : null,
            ':public_token' => $publicToken,
        ]);
        $msg = "Mascota '{$nombre}' registrada.";
    }

    if ($redirect === '' || !preg_match('/^router\.php\?/', $redirect)) {
        $redirect = 'router.php?view=peluqueria_perros';
    }

    return ['ok' => true, 'message' => $msg, 'redirect' => $redirect];
} catch (Throwable $e) {
    error_log('peluqueria_canina save_pet error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la mascota.'];
}
