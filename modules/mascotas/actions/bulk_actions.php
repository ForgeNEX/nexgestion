<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
header('Content-Type: application/json; charset=utf-8');
ob_start();

$result = ['ok' => false, 'error' => null];

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }

    $action = trim((string) ($_POST['action'] ?? ''));
    $petIdsJson = trim((string) ($_POST['pet_ids'] ?? ''));

    if (empty($petIdsJson)) {
        throw new Exception('No se proporcionaron IDs de peludos.');
    }

    $petIds = json_decode($petIdsJson, true);
    if (!is_array($petIds) || empty($petIds)) {
        throw new Exception('IDs de peludos inválidos.');
    }

    $petIds = array_filter(array_map(static fn($id) => (int) $id, $petIds), static fn($id) => $id > 0);
    if (empty($petIds)) {
        throw new Exception('No hay IDs válidos.');
    }

    if ($action === 'assign_tags') {
        $tagId = (int) ($_POST['tag_id'] ?? 0);
        if ($tagId <= 0) {
            throw new Exception('Etiqueta no válida.');
        }

        $placeholders = implode(',', array_fill(0, count($petIds), '?'));
        $stmt = $pdo->prepare("SELECT id, temperament_tag FROM mod_clientes_peludos_pets WHERE id IN ($placeholders)");
        $stmt->execute($petIds);
        $pets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($pets)) {
            throw new Exception('No se encontraron peludos.');
        }

        $stmt = $pdo->prepare('SELECT name FROM mod_clientes_peludos_tags WHERE id = :tag_id');
        $stmt->execute([':tag_id' => $tagId]);
        $tagRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$tagRow) {
            throw new Exception('Etiqueta no encontrada.');
        }

        $tagName = $tagRow['name'];

        foreach ($pets as $pet) {
            $existingTags = $pet['temperament_tag'] ? explode(',', $pet['temperament_tag']) : [];
            $existingTags = array_map('trim', $existingTags);

            if (!in_array($tagName, $existingTags, true)) {
                $existingTags[] = $tagName;
                $newTags = implode(', ', $existingTags);

                $updateStmt = $pdo->prepare('UPDATE mod_clientes_peludos_pets SET temperament_tag = :tags WHERE id = :id');
                $updateStmt->execute([':tags' => $newTags, ':id' => $pet['id']]);
            }
        }

        $result['ok'] = true;

    } elseif ($action === 'delete_pets') {
        $placeholders = implode(',', array_fill(0, count($petIds), '?'));

        $pdo->prepare("DELETE FROM mod_clientes_peludos_agenda WHERE pet_id IN ($placeholders)")->execute($petIds);
        $pdo->prepare("DELETE FROM mod_clientes_peludos_historial WHERE pet_id IN ($placeholders)")->execute($petIds);
        $pdo->prepare("DELETE FROM mod_clientes_peludos_pets WHERE id IN ($placeholders)")->execute($petIds);

        $result['ok'] = true;

    } elseif ($action === 'change_status') {
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));
        if ($newStatus === '') {
            throw new Exception('Estado inválido.');
        }
        $placeholders = implode(',', array_fill(0, count($petIds), '?'));
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $nowExpr = $driver === 'sqlite' ? "datetime('now')" : 'NOW()';
        $stmt = $pdo->prepare("UPDATE mod_clientes_peludos_pets SET status = ?, updated_at = $nowExpr WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$newStatus], $petIds));
        $result['ok'] = true;
        $result['message'] = 'Estado actualizado en ' . $stmt->rowCount() . ' registro(s).';

    } else {
        throw new Exception('Acción no válida.');
    }

} catch (PDOException $e) {
    error_log('Database error: ' . $e->getMessage());
    $result['error'] = 'Error de base de datos: ' . $e->getMessage();

} catch (Throwable $e) {
    error_log('Bulk actions error: ' . $e->getMessage());
    $result['error'] = $e->getMessage();
}

ob_end_clean();
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
