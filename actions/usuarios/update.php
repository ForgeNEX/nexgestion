<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/usuarios/update.php - Actualizar usuario

/** @var PDO $pdo */
require_once __DIR__ . '/../_guard.php';
core_action_require_permission($pdo, 'crm_core.usuarios.editar');
require_once __DIR__ . '/../../db.php';

if (!function_exists('is_valid_spanish_dni_nie')) {
    function is_valid_spanish_dni_nie(string $value): bool
    {
        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($value)) ?? '');
        if ($normalized === '') {
            return false;
        }

        if (preg_match('/^[XYZ]\d{7}[A-Z]$/', $normalized) === 1) {
            $prefix_map = ['X' => '0', 'Y' => '1', 'Z' => '2'];
            $normalized = $prefix_map[$normalized[0]] . substr($normalized, 1);
        }

        if (preg_match('/^\d{8}[A-Z]$/', $normalized) !== 1) {
            return false;
        }

        $letters = 'TRWAGMYFPDXBNJZSQVHLCKE';
        $number = (int) substr($normalized, 0, 8);
        $expected = $letters[$number % 23];
        $given = substr($normalized, -1);

        return $expected === $given;
    }
}

$id = (int) ($_POST['id'] ?? 0);
$name = trim($_POST['name'] ?? '');
$email = trim($_POST['email'] ?? '');
$group_id = isset($_POST['group_id']) && $_POST['group_id'] !== '' ? (int) $_POST['group_id'] : 0;
$status = trim($_POST['status'] ?? 'active');
$password = (string) ($_POST['password'] ?? '');
$document_id = strtoupper(trim($_POST['document_id'] ?? ''));
$address = trim($_POST['address'] ?? '');
$department = trim((string) ($_POST['department'] ?? ''));
$sex = strtolower(trim((string) ($_POST['sex'] ?? '')));

if ($id <= 0 || $name === '' || $email === '') {
    return ['ok' => false, 'error' => 'Datos incompletos para actualizar el usuario.'];
}

if ($group_id <= 0) {
    return ['ok' => false, 'error' => 'Debes asignar un grupo al usuario.'];
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email no es válido.'];
}

if ($document_id !== '' && !is_valid_spanish_dni_nie($document_id)) {
    return ['ok' => false, 'error' => 'El DNI/NIE no es válido.'];
}

if (!in_array($status, ['active', 'inactive'], true)) {
    $status = 'active';
}

if ($department !== '' && function_exists('mb_substr')) {
    $department = mb_substr($department, 0, 120, 'UTF-8');
} else {
    $department = substr($department, 0, 120);
}
if (!in_array($sex, ['', 'female', 'male', 'other', 'unspecified'], true)) {
    return ['ok' => false, 'error' => 'El sexo seleccionado no es válido.'];
}

try {
    $groupCheck = $pdo->prepare('SELECT id FROM groups WHERE id = :id LIMIT 1');
    $groupCheck->execute([':id' => $group_id]);
    if (!$groupCheck->fetchColumn()) {
        return ['ok' => false, 'error' => 'El grupo seleccionado no existe.'];
    }

    $check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND id != ?");
    $check->execute([$email, $id]);
    if ((int) $check->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'El email ya está en uso por otro usuario.'];
    }

    if ($password !== '') {
        $stmt = $pdo->prepare("
            UPDATE users
            SET group_id = :group_id,
                name = :name,
                email = :email,
                document_id = :document_id,
                address = :address,
                department = :department,
                sex = :sex,
                status = :status,
                password_hash = :password_hash
            WHERE id = :id
        ");
        $stmt->execute([
            ':group_id' => $group_id,
            ':name' => $name,
            ':email' => $email,
            ':document_id' => $document_id !== '' ? $document_id : null,
            ':address' => $address !== '' ? $address : null,
            ':department' => $department !== '' ? $department : null,
            ':sex' => $sex !== '' ? $sex : null,
            ':status' => $status,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':id' => $id,
        ]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE users
            SET group_id = :group_id,
                name = :name,
                email = :email,
                document_id = :document_id,
                address = :address,
                department = :department,
                sex = :sex,
                status = :status
            WHERE id = :id
        ");
        $stmt->execute([
            ':group_id' => $group_id,
            ':name' => $name,
            ':email' => $email,
            ':document_id' => $document_id !== '' ? $document_id : null,
            ':address' => $address !== '' ? $address : null,
            ':department' => $department !== '' ? $department : null,
            ':sex' => $sex !== '' ? $sex : null,
            ':status' => $status,
            ':id' => $id,
        ]);
    }

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log("Error al actualizar usuario: " . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el usuario.'];
}
