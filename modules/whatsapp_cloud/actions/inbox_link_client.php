<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.gestionar'], ['GET', 'POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

// modo=buscar (GET): búsqueda de clientes del CRM para el picker "Vincular a cliente existente".
// Best-effort: no hay contrato público documentado de una tabla `clients` para módulos externos;
// si no existe/columnas distintas, degrada a resultados vacíos sin romper el flujo.
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    $q = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($q) < 2) { return ['ok' => true, 'resultados' => []]; }
    $resultados = [];
    foreach ([['clients', 'name'], ['clients', 'nombre']] as [$tabla, $col]) {
        try {
            $stmt = $pdo->prepare("SELECT id, {$col} AS nombre FROM {$tabla} WHERE {$col} LIKE :q ORDER BY {$col} LIMIT 20");
            $stmt->execute(['q' => '%' . $q . '%']);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $resultados[] = ['id' => (int) $row['id'], 'nombre' => (string) $row['nombre']];
            }
            if ($resultados !== []) break;
        } catch (Throwable $e) { /* tabla/columna inexistente en este entorno: probar siguiente variante */ }
    }
    return ['ok' => true, 'resultados' => $resultados];
}

$contactoId = (int) ($_POST['contacto_id'] ?? 0);
$clienteId = (int) ($_POST['cliente_id'] ?? 0);

if ($contactoId <= 0) { return ['ok' => false, 'error' => 'Contacto no válido.']; }
if ($clienteId <= 0) { return ['ok' => false, 'error' => 'Indica el cliente a vincular.']; }

$stmt = $pdo->prepare('SELECT id FROM wa_contactos WHERE id = :id');
$stmt->execute(['id' => $contactoId]);
if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'El contacto no existe.']; }

// Asunción documentada: este entorno de preview no expone una tabla `clients` real
// consultable desde el módulo whatsapp (no hay API pública del core para validar el
// id contra crm_core). Guardamos el id recibido en wa_contactos.cliente_id sin
// validar su existencia contra otra tabla; el core real, si valida referencialmente,
// rechazará ids inexistentes en el guardado del CRM, no aquí.
$pdo->prepare('UPDATE wa_contactos SET cliente_id = :cid WHERE id = :id')
    ->execute(['cid' => $clienteId, 'id' => $contactoId]);

return ['ok' => true, 'contacto_id' => $contactoId, 'cliente_id' => $clienteId];
