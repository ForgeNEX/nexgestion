<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.responder'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$contactoId = (int) ($_POST['contacto_id'] ?? 0);
$telefono = trim((string) ($_POST['telefono'] ?? ''));
$nombre = trim((string) ($_POST['nombre'] ?? ''));

if ($contactoId <= 0 && $telefono === '') {
    return ['ok' => false, 'error' => 'Indica un teléfono o selecciona un contacto existente.'];
}

if ($contactoId > 0) {
    $stmt = $pdo->prepare('SELECT id, telefono, no_contactar FROM wa_contactos WHERE id = :id');
    $stmt->execute(['id' => $contactoId]);
    $contacto = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$contacto) { return ['ok' => false, 'error' => 'El contacto no existe.']; }
    if ((int) $contacto['no_contactar'] === 1) {
        return ['ok' => false, 'error' => 'Este contacto ha solicitado no ser contactado.'];
    }
} else {
    $telefonoNorm = wa_normalize_phone($telefono);
    if ($telefonoNorm === '') { return ['ok' => false, 'error' => 'El teléfono indicado no es válido.']; }
    $stmtExist = $pdo->prepare('SELECT id, no_contactar FROM wa_contactos WHERE telefono = :t');
    $stmtExist->execute(['t' => $telefonoNorm]);
    $existente = $stmtExist->fetch(PDO::FETCH_ASSOC);
    if ($existente && (int) $existente['no_contactar'] === 1) {
        return ['ok' => false, 'error' => 'Este contacto ha solicitado no ser contactado.'];
    }
    $contactoId = wa_ensure_contacto($pdo, $telefonoNorm, null, $nombre !== '' ? $nombre : null);
    if ($nombre !== '' && $existente) {
        $pdo->prepare('UPDATE wa_contactos SET nombre = :n WHERE id = :id')->execute(['n' => $nombre, 'id' => $contactoId]);
    }
}

$conversacionId = wa_ensure_conversacion($pdo, $contactoId, true);

return ['ok' => true, 'conversacion_id' => $conversacionId, 'contacto_id' => $contactoId];
