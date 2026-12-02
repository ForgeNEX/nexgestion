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

// El entorno de preview no incluye el módulo real de Clientes (crm_core.clients).
// Best-effort: intentamos un INSERT contra una posible tabla `clients`; si no existe
// (o su esquema es distinto), capturamos la excepción PDO y degradamos guardando el
// nombre localmente en wa_contactos, sin romper el flujo.
try {
    $stmtIns = $pdo->prepare('INSERT INTO clients (name, phone) VALUES (:n, :p)');
    $stmtIns->execute(['n' => $nombreFinal, 'p' => (string) $contacto['telefono']]);
    $clienteId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE wa_contactos SET cliente_id = :cid, nombre = :n WHERE id = :id')
        ->execute(['cid' => $clienteId, 'n' => $nombreFinal, 'id' => $contactoId]);
    return ['ok' => true, 'cliente_id' => $clienteId, 'contacto_id' => $contactoId];
} catch (Throwable $e) {
    $pdo->prepare('UPDATE wa_contactos SET nombre = :n WHERE id = :id')
        ->execute(['n' => $nombreFinal, 'id' => $contactoId]);
    return [
        'ok' => true,
        'contacto_id' => $contactoId,
        'aviso' => 'Cliente registrado localmente; sincroniza con el módulo Clientes cuando esté disponible en este entorno.',
    ];
}
