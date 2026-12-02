<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
ob_start();
error_reporting(0);

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }

    $petIdsRaw = json_decode(trim((string) ($_POST['pet_ids'] ?? '[]')), true);
    if (!is_array($petIdsRaw) || empty($petIdsRaw)) {
        throw new Exception('No se proporcionaron IDs válidos.');
    }
    $petIds = array_values(array_filter(array_map('intval', $petIdsRaw), static fn($id) => $id > 0));
    if (empty($petIds)) {
        throw new Exception('IDs inválidos.');
    }

    $ph   = implode(',', array_fill(0, count($petIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT p.id, p.pet_name, p.breed, p.age_years,
                COALESCE(NULLIF(c.name, ''), p.owner_name) AS owner_name,
                COALESCE(NULLIF(c.phone, ''), p.owner_phone) AS owner_phone,
                COALESCE(NULLIF(c.address, ''), p.owner_address) AS owner_address,
                p.status, p.coat_type, p.temperament_tag, p.last_service, p.medical_alert, p.created_at
         FROM mod_clientes_peludos_pets p
         LEFT JOIN clients c ON c.id = p.client_id
         WHERE p.id IN ($ph)
         ORDER BY p.id ASC"
    );
    $stmt->execute($petIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="clientes_peludos_' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-cache, no-store, must-revalidate');

    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel compatibility
    fputcsv($out, ['ID', 'Nombre mascota', 'Raza', 'Edad (años)', 'Propietario', 'Teléfono', 'Dirección', 'Estado', 'Tipo de pelo', 'Etiquetas', 'Último servicio', 'Alerta médica', 'Fecha de alta'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'],
            $r['pet_name'],
            $r['breed'] ?? '',
            $r['age_years'],
            $r['owner_name'],
            $r['owner_phone'] ?? '',
            $r['owner_address'] ?? '',
            $r['status'],
            $r['coat_type'] ?? '',
            $r['temperament_tag'] ?? '',
            $r['last_service'] ?? '',
            $r['medical_alert'] ?? '',
            $r['created_at'],
        ], ';');
    }
    fclose($out);
} catch (Throwable $e) {
    ob_end_clean();
    error_log('clientes_peludos export_pets error: ' . $e->getMessage());
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
exit;
