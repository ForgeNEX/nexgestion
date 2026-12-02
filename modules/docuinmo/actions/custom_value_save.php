<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DocuInmo · Guarda los valores de los campos personalizados de un expediente.
 *
 * Entrada POST:
 *   - expediente_id
 *   - cf[<custom_field_id>] = valor   (uno por campo del formulario)
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$expedienteId = di_post_int('expediente_id');
$values       = $_POST['cf'] ?? [];
if ($expedienteId <= 0 || !is_array($values)) {
    return ['ok' => false, 'error' => 'Datos inválidos.'];
}

$stExp = $pdo->prepare('SELECT id FROM mod_docuinmo_expedientes WHERE id = ?');
$stExp->execute([$expedienteId]);
if (!$stExp->fetchColumn()) return ['ok' => false, 'error' => 'Expediente no encontrado.'];

try {
    $stField = $pdo->prepare('SELECT id FROM mod_docuinmo_custom_fields WHERE id = ?');
    $stChk   = $pdo->prepare('SELECT id FROM mod_docuinmo_custom_values WHERE expediente_id = ? AND custom_field_id = ?');
    $stUpd   = $pdo->prepare('UPDATE mod_docuinmo_custom_values SET valor = ? WHERE id = ?');
    $stIns   = $pdo->prepare('INSERT INTO mod_docuinmo_custom_values (expediente_id, custom_field_id, valor) VALUES (?,?,?)');

    $pdo->beginTransaction();
    $saved = 0;
    foreach ($values as $fieldId => $valor) {
        $fieldId = (int)$fieldId;
        if ($fieldId <= 0) continue;
        $stField->execute([$fieldId]);
        if (!$stField->fetchColumn()) continue;
        $valor = trim((string)$valor);
        $stChk->execute([$expedienteId, $fieldId]);
        $existing = $stChk->fetchColumn();
        if ($existing) {
            $stUpd->execute([$valor === '' ? null : $valor, (int)$existing]);
        } else {
            $stIns->execute([$expedienteId, $fieldId, $valor === '' ? null : $valor]);
        }
        $saved++;
    }
    $pdo->commit();
    return ['ok' => true, 'message' => "Campos personalizados guardados ({$saved})."];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'No se pudieron guardar los campos.'];
}
