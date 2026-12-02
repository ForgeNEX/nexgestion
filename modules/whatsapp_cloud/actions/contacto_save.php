<?php
/**
 * whatsapp · contacto_save — crea (sin id) o edita (con id) un contacto de WhatsApp.
 * Campos: nombre, telefono (obligatorio, E.164 único), agente_habitual_id (opcional),
 * no_contactar (0/1). nombre_perfil_wa NO se edita aquí: lo alimenta el webhook.
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_contactos.crear', 'wa_contactos.editar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$id = (int) ($_POST['id'] ?? 0);
$nombre = trim((string) ($_POST['nombre'] ?? ''));
$telefonoRaw = trim((string) ($_POST['telefono'] ?? ''));
$agenteId = (int) ($_POST['agente_habitual_id'] ?? 0);
$noContactar = !empty($_POST['no_contactar']) && (string) $_POST['no_contactar'] !== '0' ? 1 : 0;

$agent = wa_current_agent($pdo, wa_current_user_id());
if ($agent['rol'] === 'lectura') { return ['ok' => false, 'error' => 'Tu rol en WhatsApp es de solo lectura.']; }

if ($telefonoRaw === '') { return ['ok' => false, 'error' => 'El teléfono es obligatorio.']; }
$telefono = wa_normalize_phone($telefonoRaw);
if ($telefono === '' || strlen($telefono) < 8 || strlen($telefono) > 17) {
    return ['ok' => false, 'error' => 'El teléfono no es válido. Usa formato internacional, por ejemplo +34 600 000 000.'];
}
if (mb_strlen($nombre) > 190) { $nombre = mb_substr($nombre, 0, 190); }

// Unicidad del teléfono (excluyendo el propio contacto al editar).
$stmt = $pdo->prepare('SELECT id FROM wa_contactos WHERE telefono = ? AND id <> ?');
$stmt->execute([$telefono, $id]);
$dup = (int) $stmt->fetchColumn();
if ($dup > 0) {
    return ['ok' => false, 'error' => 'Ya existe otro contacto con el teléfono ' . wa_format_phone($telefono) . '.'];
}

// Agente habitual: si se indica, debe existir como usuario del CRM.
$agenteVal = null;
if ($agenteId > 0) {
    try {
        $stmtU = $pdo->prepare('SELECT id FROM users WHERE id = ?');
        $stmtU->execute([$agenteId]);
        if (!$stmtU->fetchColumn()) { return ['ok' => false, 'error' => 'El agente indicado no existe.']; }
    } catch (Throwable $e) { /* tabla users no consultable: se acepta el id sin validar */ }
    $agenteVal = $agenteId;
}

if ($id > 0) {
    $stmt = $pdo->prepare('SELECT id FROM wa_contactos WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'El contacto no existe.']; }
    $pdo->prepare('UPDATE wa_contactos SET nombre = ?, telefono = ?, agente_habitual_id = ?, no_contactar = ? WHERE id = ?')
        ->execute([$nombre !== '' ? $nombre : null, $telefono, $agenteVal, $noContactar, $id]);
    return ['ok' => true, 'id' => $id, 'mensaje' => 'Contacto actualizado.'];
}

$now = date('Y-m-d H:i:s');
$pdo->prepare('INSERT INTO wa_contactos (telefono, nombre, nombre_perfil_wa, cliente_id, prospecto_id, no_contactar, agente_habitual_id, primera_vez, ultima_vez, num_conversaciones, creado_en)
    VALUES (?, ?, NULL, NULL, NULL, ?, ?, NULL, NULL, 0, ?)')
    ->execute([$telefono, $nombre !== '' ? $nombre : null, $noContactar, $agenteVal, $now]);
$nuevoId = (int) $pdo->lastInsertId();

return ['ok' => true, 'id' => $nuevoId, 'mensaje' => 'Contacto creado.'];
