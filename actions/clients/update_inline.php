<?php
/**
 * Actualización inline rápida para grilla de clientes.
 */
declare(strict_types=1);

$id = (int) ($_POST['id'] ?? 0);
$field = strtolower(trim((string) ($_POST['field'] ?? '')));
$valueRaw = trim((string) ($_POST['value'] ?? ''));

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Cliente inválido.'];
}

$allowedFields = ['client_type', 'city', 'province'];
if (!in_array($field, $allowedFields, true)) {
    return ['ok' => false, 'error' => 'Campo no editable inline.'];
}

try {
    $currentStmt = $pdo->prepare('SELECT id, client_type FROM clients WHERE id = :id LIMIT 1');
    $currentStmt->execute([':id' => $id]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$current) {
        return ['ok' => false, 'error' => 'Cliente no encontrado.'];
    }

    if ($field === 'client_type') {
        $value = strtolower($valueRaw);
        if (!in_array($value, ['persona', 'empresa'], true)) {
            return ['ok' => false, 'error' => 'Tipo no válido.'];
        }
    } else {
        $value = mb_substr($valueRaw, 0, 120, 'UTF-8');
    }

    $sql = "UPDATE clients SET {$field} = :value, updated_at = CURRENT_TIMESTAMP WHERE id = :id LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':value' => $value,
        ':id' => $id,
    ]);

    return ['ok' => true, 'error' => null, 'id' => $id, 'field' => $field, 'value' => $value];
} catch (Throwable $e) {
    error_log('Error inline update client: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el cliente.'];
}

