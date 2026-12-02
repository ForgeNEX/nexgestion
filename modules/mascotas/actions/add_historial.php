<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_expediente.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
header('Content-Type: application/json; charset=utf-8');
ob_start();
$petId = (int) ($_POST['pet_id'] ?? 0);
$entryType = strtolower(trim((string) ($_POST['entry_type'] ?? 'tecnico')));
$entryTitle = trim((string) ($_POST['entry_title'] ?? ''));
$entryNotes = trim((string) ($_POST['entry_notes'] ?? ''));
$redirectTo = strtolower(trim((string) ($_POST['redirect_to'] ?? '')));

$visitDate = trim((string) ($_POST['visit_date'] ?? ''));
$serviceName = trim((string) ($_POST['service_name'] ?? ''));
$priceAmount = trim((string) ($_POST['price_amount'] ?? ''));
$notesTech = trim((string) ($_POST['notes_tech'] ?? ''));

$userId = (int) ($_SESSION['user_id'] ?? 0);

if (!in_array($entryType, ['tecnico', 'medico', 'comportamiento'], true)) {
    $entryType = 'tecnico';
}


if ($entryTitle === '' && ($serviceName !== '' || $visitDate !== '' || $priceAmount !== '' || $notesTech !== '')) {
    $entryTitle = ($visitDate !== '' ? $visitDate . ' · ' : '') . ($serviceName !== '' ? $serviceName : 'Sesión técnica');

    $composed = [];
    if ($priceAmount !== '') {
        $num = (float) str_replace(',', '.', $priceAmount);
        $composed[] = 'Precio cobrado: €' . number_format($num, 2, '.', '');
    }
    if ($notesTech !== '') {
        $composed[] = $notesTech;
    }
    if ($entryNotes === '' && $composed !== []) {
        $entryNotes = implode("\n", $composed);
    }
}

if ($petId <= 0 || $entryTitle === '') {
    $result = ['ok' => false, 'error' => 'Expediente inválido o título vacío.'];
    ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
}

try {
    $chk = $pdo->prepare('SELECT id FROM mod_clientes_peludos_pets WHERE id = :id LIMIT 1');
    $chk->execute([':id' => $petId]);
    if (!$chk->fetchColumn()) {
        $result = ['ok' => false, 'error' => 'Animal no encontrado.'];
        ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
    }

    $ins = $pdo->prepare('INSERT INTO mod_clientes_peludos_historial (pet_id, entry_type, entry_title, entry_notes, created_by, created_at) VALUES (:pet_id, :entry_type, :entry_title, :entry_notes, :created_by, CURRENT_TIMESTAMP)');
    $ins->execute([
        ':pet_id' => $petId,
        ':entry_type' => $entryType,
        ':entry_title' => mb_substr($entryTitle, 0, 180),
        ':entry_notes' => $entryNotes !== '' ? $entryNotes : null,
        ':created_by' => $userId > 0 ? $userId : null,
    ]);

    // Actualizar updated_at y last_service del animal
    try {
        $upd = $pdo->prepare('UPDATE mod_clientes_peludos_pets SET updated_at = CURRENT_TIMESTAMP, last_service = :last_service WHERE id = :id');
        $upd->execute([':last_service' => mb_substr($entryTitle, 0, 160), ':id' => $petId]);
    } catch (Throwable $_e) {}

    $redirect = $redirectTo === 'panel'
        ? 'router.php?view=clientes_peludos_panel'
        : 'router.php?view=clientes_peludos_expediente&id=' . $petId;

    $result = ['ok' => true, 'message' => 'Entrada de historial guardada.', 'redirect' => $redirect];
    ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
} catch (Throwable $e) {
    error_log('clientes_peludos add_historial error: ' . $e->getMessage());
    $result = ['ok' => false, 'error' => 'No se pudo guardar el historial.'];
    ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
}
