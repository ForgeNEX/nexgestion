<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$client_type_input = strtolower(trim((string) ($_POST['client_type'] ?? 'persona')));
$is_autonomo = $client_type_input === 'autonomo';
$first_name = trim((string) ($_POST['first_name'] ?? ''));
$last_name1 = trim((string) ($_POST['last_name1'] ?? ''));
$last_name2 = trim((string) ($_POST['last_name2'] ?? ''));
$dni = strtoupper(trim((string) ($_POST['dni'] ?? '')));
$phone = trim((string) ($_POST['phone'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));

$name = trim(implode(' ', array_filter([$first_name, $last_name1, $last_name2], static fn (string $v): bool => $v !== '')));
if ($name === '') {
    return ['ok' => false, 'error' => 'Indica al menos el nombre del representante.'];
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email del representante no es válido.'];
}

try {
    $pdo->beginTransaction();

    if ($dni !== '') {
        $checkDni = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE dni = ?');
        $checkDni->execute([$dni]);
        if ((int) $checkDni->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Ya existe un cliente con ese NIF.'];
        }
    }

    if ($email !== '') {
        $checkEmail = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE email = ?');
        $checkEmail->execute([$email]);
        if ((int) $checkEmail->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Ya existe un cliente con ese email.'];
        }
    }

    $insert = $pdo->prepare("INSERT INTO clients (name, first_name, last_name1, last_name2, client_type, lifecycle_stage, dni, phone, email)
        VALUES (:name, :first_name, :last_name1, :last_name2, 'persona', 'cliente', :dni, :phone, :email)");
    $insert->execute([
        ':name' => $name,
        ':first_name' => $first_name !== '' ? $first_name : null,
        ':last_name1' => $last_name1 !== '' ? $last_name1 : null,
        ':last_name2' => $last_name2 !== '' ? $last_name2 : null,
        ':dni' => $dni !== '' ? $dni : null,
        ':phone' => $phone !== '' ? $phone : null,
        ':email' => $email !== '' ? $email : null,
    ]);

    $clientId = (int) $pdo->lastInsertId();
    if ($is_autonomo && $clientId > 0) {
        $findTag = $pdo->prepare("SELECT id FROM client_tags WHERE LOWER(name) IN ('autónomo','autonomo') LIMIT 1");
        $findTag->execute();
        $tagId = (int) ($findTag->fetchColumn() ?: 0);
        if ($tagId <= 0) {
            $createTag = $pdo->prepare('INSERT INTO client_tags (name, color) VALUES (:name, :color)');
            $createTag->execute([':name' => 'Autónomo', ':color' => '#0EA5A4']);
            $tagId = (int) $pdo->lastInsertId();
        }
        if ($tagId > 0) {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $assign = $pdo->prepare('INSERT INTO client_tag_assignments (client_id, tag_id) VALUES (:client_id, :tag_id) ON CONFLICT(client_id, tag_id) DO NOTHING');
            } else {
                $assign = $pdo->prepare('INSERT INTO client_tag_assignments (client_id, tag_id) VALUES (:client_id, :tag_id) ON DUPLICATE KEY UPDATE tag_id = VALUES(tag_id)');
            }
            $assign->execute([':client_id' => $clientId, ':tag_id' => $tagId]);
        }
    }

    $pdo->commit();

    return [
        'ok' => true,
        'id' => $clientId,
        'name' => $name,
        'email' => $email,
        'error' => null,
    ];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error quick representative prospecto: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el representante.'];
}
