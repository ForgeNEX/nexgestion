<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_simulador.editar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

function brokerNormalizeBase($base): string {
    $b = strtolower(trim((string)$base));
    if ($b === 'hipoteca' || $b === 'hipoteca_solicitada') return 'hipoteca';
    if ($b === 'compraventa' || $b === 'precio_compraventa' || $b === 'precio') return 'compraventa';
    return 'escrituracion';
}

$is_ajax = !empty($_POST['_ajax']);

$id         = (int) ($_POST['id'] ?? 0);
$client_ids = array_values(array_filter(array_map('intval', (array) ($_POST['client_ids'] ?? []))));

if (empty($client_ids)) {
    if ($is_ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'Se requiere al menos un titular.']); exit; }
    return ['ok' => false, 'error' => 'Se requiere al menos un titular.'];
}

$titulo              = trim(   $_POST['titulo']              ?? '') ?: null;
$precio_inmueble     = (float) ($_POST['precio_inmueble']    ?? 0);
$hipoteca            = (float) ($_POST['hipoteca']           ?? 0);
$plazo_anios         = (int)   ($_POST['plazo_anios']        ?? 30);
$tin                 = (float) ($_POST['tin']                ?? 0);
$cuota_mensual       = (float) ($_POST['cuota_mensual']      ?? 0);
$ltv                 = (float) ($_POST['ltv']                ?? 0);
$dti                 = (float) ($_POST['dti']                ?? 0) ?: null;
$precio_escrituracion= (float) ($_POST['precio_escrituracion']?? 0) ?: null;
$inmueble_id         = (int)   ($_POST['inmueble_id']        ?? 0) ?: null;
$notaria_id          = (int)   ($_POST['notaria_id']         ?? 0) ?: null;
$gastos_json         = trim(   $_POST['gastos_json']         ?? '') ?: null;
$datos_json          = trim(   $_POST['datos_json']          ?? '') ?: null;
$estado              = trim(   $_POST['estado']              ?? 'borrador');
$creado_por          = $_SESSION['user_id'] ?? null;

if (!in_array($estado, ['borrador', 'validada', 'convertida'])) $estado = 'borrador';

if ($gastos_json) {
    $gastosArr = json_decode($gastos_json, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($gastosArr)) {
        foreach ($gastosArr as &$g) {
            if (!is_array($g)) continue;
            $g['base'] = brokerNormalizeBase($g['base'] ?? null);
        }
        unset($g);
        $gastos_json = json_encode($gastosArr, JSON_UNESCAPED_UNICODE);
    }
}

if ($datos_json) {
    $datosArr = json_decode($datos_json, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($datosArr) && !empty($datosArr['gastos']) && is_array($datosArr['gastos'])) {
        foreach ($datosArr['gastos'] as &$g) {
            if (!is_array($g)) continue;
            $g['base'] = brokerNormalizeBase($g['base'] ?? null);
        }
        unset($g);
        $datos_json = json_encode($datosArr, JSON_UNESCAPED_UNICODE);
    }
}

try {
    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_simulaciones
            SET titulo=?, precio_inmueble=?, hipoteca=?, plazo_anios=?, tin=?,
                cuota_mensual=?, ltv=?, dti=?, precio_escrituracion=?,
                inmueble_id=?, notaria_id=?, gastos_json=?, datos_json=?, estado=?
            WHERE id=?
        ')->execute([$titulo, $precio_inmueble, $hipoteca, $plazo_anios, $tin,
                     $cuota_mensual, $ltv, $dti, $precio_escrituracion,
                     $inmueble_id, $notaria_id, $gastos_json, $datos_json, $estado, $id]);

        $pdo->prepare('DELETE FROM broker_simulacion_clientes WHERE simulacion_id=?')->execute([$id]);
    } else {
        $maxId  = (int) $pdo->query('SELECT COALESCE(MAX(id),0) FROM broker_simulaciones')->fetchColumn();
        $codigo = 'SIM-' . str_pad($maxId + 1, 4, '0', STR_PAD_LEFT);

        $pdo->prepare('
            INSERT INTO broker_simulaciones
                (codigo, titulo, precio_inmueble, hipoteca, plazo_anios, tin,
                 cuota_mensual, ltv, dti, precio_escrituracion,
                 inmueble_id, notaria_id, gastos_json, datos_json, estado, creado_por)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ')->execute([$codigo, $titulo, $precio_inmueble, $hipoteca, $plazo_anios, $tin,
                     $cuota_mensual, $ltv, $dti, $precio_escrituracion,
                     $inmueble_id, $notaria_id, $gastos_json, $datos_json, $estado, $creado_por]);
        $id = (int) $pdo->lastInsertId();
    }

    $pivot = $pdo->prepare('INSERT INTO broker_simulacion_clientes (simulacion_id, client_id, es_titular) VALUES (?,?,1)');
    foreach ($client_ids as $cid) {
        $pivot->execute([$id, $cid]);
    }

    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'id' => $id]);
        exit;
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_simulacion: ' . $e->getMessage());
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Error al guardar la simulación.']);
        exit;
    }
    return ['ok' => false, 'error' => 'Error al guardar la simulación.'];
}
