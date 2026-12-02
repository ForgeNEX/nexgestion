<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
gpc_ensure_prospect_contacts_table($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$prospectId = (int)gpc_post('prospect_id', 0);
$id         = (int)gpc_post('id', 0);
$name       = trim((string)gpc_post('name', ''));
$role       = trim((string)gpc_post('role', ''));
$phone      = trim((string)gpc_post('phone', ''));
$email      = trim((string)gpc_post('email', ''));
$notes      = trim((string)gpc_post('notes', ''));
$isPrimary  = (string)gpc_post('is_primary', '') === '1' ? 1 : 0;

if ($prospectId <= 0) return ['ok' => false, 'error' => 'Prospecto requerido.'];
if ($name === '')     return ['ok' => false, 'error' => 'El nombre de la persona es obligatorio.'];
if ($email !== '' && !gpc_valid_email($email)) {
    return ['ok' => false, 'error' => 'Email con formato inválido.'];
}

try {
    if ($id > 0) {
        $st = $pdo->prepare("UPDATE mod_gpc_prospect_contacts
                             SET name = ?, role = ?, phone = ?, email = ?, notes = ?, is_primary = ?, updated_at = CURRENT_TIMESTAMP
                             WHERE id = ? AND prospect_id = ?");
        $st->execute([$name, ($role ?: null), ($phone ?: null), ($email ?: null), ($notes ?: null), $isPrimary, $id, $prospectId]);
        gpc_log_event($pdo, $prospectId, 'contact_updated', "Persona de contacto actualizada: $name", ['contact_id' => $id]);
        $msg = 'Persona actualizada.';
    } else {
        $st = $pdo->prepare("INSERT INTO mod_gpc_prospect_contacts
                             (prospect_id, name, role, phone, email, notes, is_primary)
                             VALUES (?, ?, ?, ?, ?, ?, ?)");
        $st->execute([$prospectId, $name, ($role ?: null), ($phone ?: null), ($email ?: null), ($notes ?: null), $isPrimary]);
        $newId = (int)$pdo->lastInsertId();
        gpc_log_event($pdo, $prospectId, 'contact_added', "Persona de contacto añadida: $name", ['contact_id' => $newId, 'role' => $role]);
        $msg = 'Persona añadida.';
    }

    // Si se marca como primary, desmarcar las demás
    if ($isPrimary) {
        $excludeId = $id > 0 ? $id : (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE mod_gpc_prospect_contacts SET is_primary = 0 WHERE prospect_id = ? AND id <> ?")
            ->execute([$prospectId, $excludeId]);
    }

    // Re-renderizar la ficha del prospecto
    $_GET['mode'] = 'detail';
    $_GET['id']   = $prospectId;
    return ['ok' => true, 'message' => $msg];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar: ' . $e->getMessage()];
}
