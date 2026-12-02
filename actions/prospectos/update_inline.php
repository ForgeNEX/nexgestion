<?php
/**
 * Actualización inline rápida para grilla de prospectos.
 */
declare(strict_types=1);

$id = (int) ($_POST['id'] ?? 0);
$field = strtolower(trim((string) ($_POST['field'] ?? '')));
$valueRaw = trim((string) ($_POST['value'] ?? ''));

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Prospecto inválido.'];
}

$allowedFields = ['status', 'prospect_type', 'source'];
if (!in_array($field, $allowedFields, true)) {
    return ['ok' => false, 'error' => 'Campo no editable inline.'];
}

try {
    $currentStmt = $pdo->prepare('SELECT id, status, converted_client_id FROM prospects WHERE id = :id LIMIT 1');
    $currentStmt->execute([':id' => $id]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$current) {
        return ['ok' => false, 'error' => 'Prospecto no encontrado.'];
    }

    $isConverted = !empty($current['converted_client_id']) || (($current['status'] ?? '') === 'convertido');
    if ($isConverted && $field !== 'source') {
        return ['ok' => false, 'error' => 'No se puede cambiar este campo en un prospecto convertido.'];
    }

    if ($field === 'status') {
        $value = strtolower($valueRaw);
        $allowedStatus = ['nuevo', 'contactado', 'calificado', 'descartado'];
        if (!in_array($value, $allowedStatus, true)) {
            return ['ok' => false, 'error' => 'Estado no válido.'];
        }
    } elseif ($field === 'prospect_type') {
        $value = strtolower($valueRaw);
        if (!in_array($value, ['persona', 'autonomo', 'empresa'], true)) {
            return ['ok' => false, 'error' => 'Tipo no válido.'];
        }
    } else {
        $value = mb_substr($valueRaw, 0, 120, 'UTF-8');
    }

    $sql = "UPDATE prospects SET {$field} = :value WHERE id = :id LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':value' => $value,
        ':id' => $id,
    ]);

    return ['ok' => true, 'error' => null, 'id' => $id, 'field' => $field, 'value' => $value];
} catch (Throwable $e) {
    error_log('Error inline update prospect: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el prospecto.'];
}
