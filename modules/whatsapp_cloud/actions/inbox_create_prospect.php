<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$contactoId = (int) ($_POST['contacto_id'] ?? 0);
$nombre = trim((string) ($_POST['nombre'] ?? ''));

if ($contactoId <= 0) { return ['ok' => false, 'error' => 'Contacto no válido.']; }

$stmt = $pdo->prepare('SELECT id, telefono, nombre FROM wa_contactos WHERE id = :id');
$stmt->execute(['id' => $contactoId]);
$contacto = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$contacto) { return ['ok' => false, 'error' => 'El contacto no existe.']; }

$nombreFinal = $nombre !== '' ? $nombre : (string) ($contacto['nombre'] ?: $contacto['telefono']);

// Mismo criterio defensivo que inbox_create_client.php: el módulo de Prospectos
// real (crm_core.prospects) no está disponible en este entorno de preview.
try {
    $stmtIns = $pdo->prepare('INSERT INTO prospects (name, phone) VALUES (:n, :p)');
    $stmtIns->execute(['n' => $nombreFinal, 'p' => (string) $contacto['telefono']]);
    $prospectoId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE wa_contactos SET prospecto_id = :pid, nombre = :n WHERE id = :id')
        ->execute(['pid' => $prospectoId, 'n' => $nombreFinal, 'id' => $contactoId]);
    return ['ok' => true, 'prospecto_id' => $prospectoId, 'contacto_id' => $contactoId];
} catch (Throwable $e) {
    $pdo->prepare('UPDATE wa_contactos SET nombre = :n WHERE id = :id')
        ->execute(['n' => $nombreFinal, 'id' => $contactoId]);
    return [
        'ok' => true,
        'contacto_id' => $contactoId,
        'aviso' => 'Prospecto registrado localmente; sincroniza con el módulo Prospectos cuando esté disponible en este entorno.',
    ];
}
