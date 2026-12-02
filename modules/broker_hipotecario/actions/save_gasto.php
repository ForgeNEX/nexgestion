<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_config.gestionar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id          = (int)   ($_POST['id']          ?? 0);
$nombre      = trim(   $_POST['nombre']       ?? '');
if ($nombre === '') {
    return ['ok' => false, 'error' => 'El nombre es requerido.'];
}

$tipo        = trim(   $_POST['tipo']         ?? 'fijo');
$valor       = (float) ($_POST['valor']       ?? 0);
$base        = trim(   $_POST['base']         ?? 'escrituracion');
$descripcion = trim(   $_POST['descripcion']  ?? '') ?: null;
$activoRaw   = $_POST['activo'] ?? null;
$activo      = $activoRaw === null
    ? ($id > 0 ? 1 : 1)
    : ((int)$activoRaw === 1 ? 1 : 0);
$orden       = (int)   ($_POST['orden']        ?? 100);

if (!in_array($tipo, ['porcentaje', 'fijo'])) {
    $tipo = 'fijo';
}
if ($base === 'precio_escrituracion') $base = 'escrituracion';
if ($base === 'hipoteca_solicitada')  $base = 'hipoteca';
if ($base === 'precio_compraventa')   $base = 'compraventa';
if (!in_array($base, ['escrituracion', 'hipoteca', 'compraventa'], true)) $base = 'escrituracion';

try {
    if ($id > 0) {
        try {
            $pdo->prepare('
                UPDATE broker_gastos_predefinidos
                SET nombre=?, tipo=?, valor=?, base=?, descripcion=?, activo=?, orden=?
                WHERE id=?
            ')->execute([$nombre, $tipo, $valor, $base, $descripcion, $activo, $orden, $id]);
        } catch (Throwable $e) {
            $pdo->prepare('
                UPDATE broker_gastos_predefinidos
                SET nombre=?, tipo=?, valor=?, descripcion=?, activo=?, orden=?
                WHERE id=?
            ')->execute([$nombre, $tipo, $valor, $descripcion, $activo, $orden, $id]);
        }
    } else {
        try {
            $pdo->prepare('
                INSERT INTO broker_gastos_predefinidos (nombre, tipo, valor, base, descripcion, activo, orden)
                VALUES (?,?,?,?,?,?,?)
            ')->execute([$nombre, $tipo, $valor, $base, $descripcion, $activo, $orden]);
        } catch (Throwable $e) {
            $pdo->prepare('
                INSERT INTO broker_gastos_predefinidos (nombre, tipo, valor, descripcion, activo, orden)
                VALUES (?,?,?,?,?,?)
            ')->execute([$nombre, $tipo, $valor, $descripcion, $activo, $orden]);
        }
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_gasto: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el gasto.'];
}
