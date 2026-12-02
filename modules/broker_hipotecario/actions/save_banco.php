<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_bancos.editar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id     = (int) ($_POST['id']   ?? 0);
$nombre = trim($_POST['nombre'] ?? '');
if ($nombre === '') {
    return ['ok' => false, 'error' => 'El nombre es requerido.'];
}

$logo_url = trim($_POST['logo_url'] ?? '') ?: null;
$activo   = isset($_POST['activo']) ? 1 : 0;

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE broker_bancos SET nombre=?, logo_url=?, activo=? WHERE id=?')
            ->execute([$nombre, $logo_url, $activo, $id]);
    } else {
        $pdo->prepare('INSERT INTO broker_bancos (nombre, logo_url, activo) VALUES (?,?,?)')
            ->execute([$nombre, $logo_url, $activo]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_banco: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el banco.'];
}
