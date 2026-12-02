<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/perfil/update.php - Actualización de perfil propio

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../helpers.php';

use App\Themes\ThemeManager;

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

$current_user = auth_get_current_user($pdo);
$user_id = isset($current_user['id']) ? (int) $current_user['id'] : 0;
if ($user_id <= 0) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$name = trim((string) ($_POST['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$document_id = strtoupper(trim((string) ($_POST['document_id'] ?? '')));
$address = trim((string) ($_POST['address'] ?? ''));
$theme_slug = trim((string) ($_POST['theme_slug'] ?? ''));
$current_password = (string) ($_POST['current_password'] ?? '');
$new_password = (string) ($_POST['new_password'] ?? '');
$new_password_confirm = (string) ($_POST['new_password_confirm'] ?? '');
$avatar_style = strtolower(trim((string) ($_POST['avatar_style'] ?? '')));
$avatar_seed = trim((string) ($_POST['avatar_seed'] ?? ''));

if ($name === '' || $email === '') {
    return ['ok' => false, 'error' => 'Nombre y correo son obligatorios.'];
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El correo no es válido.'];
}

if ($document_id !== '' && !is_valid_spanish_dni_nie($document_id)) {
    return ['ok' => false, 'error' => 'El DNI/NIE no es válido.'];
}

if ($new_password !== '' || $new_password_confirm !== '' || $current_password !== '') {
    if ($current_password === '') {
        return ['ok' => false, 'error' => 'Debes indicar tu contraseña actual para cambiarla.'];
    }
    if ($new_password === '' || $new_password_confirm === '') {
        return ['ok' => false, 'error' => 'Completa la nueva contraseña y su confirmación.'];
    }
    if ($new_password !== $new_password_confirm) {
        return ['ok' => false, 'error' => 'La confirmación de contraseña no coincide.'];
    }
    if (strlen($new_password) < 8) {
        return ['ok' => false, 'error' => 'La nueva contraseña debe tener al menos 8 caracteres.'];
    }
}

$theme_manager = new ThemeManager(dirname(__DIR__, 2) . '/themes');
if ($theme_slug === '' || !$theme_manager->isValidThemeSlug($theme_slug)) {
    return ['ok' => false, 'error' => 'Selecciona un tema válido.'];
}

$avatar_choice = user_avatar_catalog_choice($avatar_style, $avatar_seed, $email !== '' ? $email : $name);
$avatar_style = (string) ($avatar_choice['style'] ?? 'identicon');
$avatar_seed = (string) ($avatar_choice['seed'] ?? 'default-user');

try {
    $stmtCurrent = $pdo->prepare('SELECT id, email, password_hash FROM users WHERE id = :id LIMIT 1');
    $stmtCurrent->execute([':id' => $user_id]);
    $current_user_row = $stmtCurrent->fetch(PDO::FETCH_ASSOC);
    if (!$current_user_row) {
        return ['ok' => false, 'error' => 'No se encontró el usuario actual.'];
    }

    if ($new_password !== '' && !password_verify($current_password, (string) ($current_user_row['password_hash'] ?? ''))) {
        return ['ok' => false, 'error' => 'La contraseña actual no es correcta.'];
    }

    $checkEmail = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email AND id <> :id');
    $checkEmail->execute([
        ':email' => $email,
        ':id' => $user_id,
    ]);
    if ((int) $checkEmail->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ese correo ya está en uso por otro usuario.'];
    }

$stmtTheme = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
$stmtTheme->execute([
    ':user_id' => $user_id,
    ':setting_key' => 'theme_slug',
]);
$previous_theme = (string) ($stmtTheme->fetchColumn() ?: '');

    $pdo->beginTransaction();

    if ($new_password !== '') {
        $stmtUpdate = $pdo->prepare('
            UPDATE users
            SET name = :name,
                email = :email,
                document_id = :document_id,
                address = :address,
                avatar_style = :avatar_style,
                avatar_seed = :avatar_seed,
                password_hash = :password_hash
            WHERE id = :id
        ');
        $stmtUpdate->execute([
            ':name' => $name,
            ':email' => $email,
            ':document_id' => $document_id !== '' ? $document_id : null,
            ':address' => $address !== '' ? $address : null,
            ':avatar_style' => $avatar_style,
            ':avatar_seed' => $avatar_seed,
            ':password_hash' => password_hash($new_password, PASSWORD_DEFAULT),
            ':id' => $user_id,
        ]);
    } else {
        $stmtUpdate = $pdo->prepare('
            UPDATE users
            SET name = :name,
                email = :email,
                document_id = :document_id,
                address = :address,
                avatar_style = :avatar_style,
                avatar_seed = :avatar_seed
            WHERE id = :id
        ');
        $stmtUpdate->execute([
            ':name' => $name,
            ':email' => $email,
            ':document_id' => $document_id !== '' ? $document_id : null,
            ':address' => $address !== '' ? $address : null,
            ':avatar_style' => $avatar_style,
            ':avatar_seed' => $avatar_seed,
            ':id' => $user_id,
        ]);
    }

    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $stmtSetting = $pdo->prepare('
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(user_id, setting_key) DO UPDATE SET
                setting_value = excluded.setting_value,
                updated_at = CURRENT_TIMESTAMP
        ');
    } else {
        $stmtSetting = $pdo->prepare('
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = CURRENT_TIMESTAMP
        ');
    }

    $stmtSetting->execute([
        ':user_id' => $user_id,
        ':setting_key' => 'theme_slug',
        ':setting_value' => $theme_slug,
    ]);

    $pdo->commit();

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['user_name'] = $name;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_avatar_style'] = $avatar_style;
    $_SESSION['user_avatar_seed'] = $avatar_seed;

    return [
        'ok' => true,
        'error' => null,
        'theme_changed' => $previous_theme !== $theme_slug,
        'sidebar_changed' => false,
    ];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al actualizar perfil: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el perfil.'];
}
