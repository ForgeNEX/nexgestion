<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_expedientes.editar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id        = (int) ($_POST['id']        ?? 0);
$client_id = (int) ($_POST['client_id'] ?? 0);
if ($client_id <= 0) {
    return ['ok' => false, 'error' => 'El cliente es requerido.'];
}

$precio_compraventa  = (float) ($_POST['precio_compraventa']  ?? 0) ?: null;
$hipoteca_solicitada = (float) ($_POST['hipoteca_solicitada'] ?? 0) ?: null;
$plazo_anios         = (int)   ($_POST['plazo_anios']         ?? 0) ?: null;
$banco_id            = (int)   ($_POST['banco_id']            ?? 0) ?: null;
$notaria_id          = (int)   ($_POST['notaria_id']          ?? 0) ?: null;
$colaborador_id      = (int)   ($_POST['colaborador_id']      ?? 0) ?: null;
$simulacion_id       = (int)   ($_POST['simulacion_id']       ?? 0) ?: null;
$inmueble_id         = (int)   ($_POST['inmueble_id']         ?? 0) ?: null;
$honorarios_fijos      = (float) ($_POST['honorarios_fijos']      ?? 0) ?: null;
$honorarios_porcentaje = (float) ($_POST['honorarios_porcentaje'] ?? 0) ?: null;
$cesion_honorarios     = (float) ($_POST['cesion_honorarios']     ?? 0) ?: null;
$notas               = trim(   $_POST['notas']                ?? '') ?: null;
$creado_por          = (int) ($brokerContext['user_id'] ?? 0) ?: null;

try {
    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_expedientes
            SET client_id=?, precio_compraventa=?, hipoteca_solicitada=?, plazo_anios=?,
                banco_id=?, notaria_id=?, colaborador_id=?, simulacion_id=?, inmueble_id=?,
                honorarios_fijos=?, honorarios_porcentaje=?, cesion_honorarios=?, notas=?
            WHERE id=?
        ')->execute([$client_id, $precio_compraventa, $hipoteca_solicitada, $plazo_anios,
                     $banco_id, $notaria_id, $colaborador_id, $simulacion_id, $inmueble_id,
                     $honorarios_fijos, $honorarios_porcentaje, $cesion_honorarios, $notas, $id]);
    } else {
        $maxId  = (int) $pdo->query('SELECT COALESCE(MAX(id),0) FROM broker_expedientes')->fetchColumn();
        $codigo = 'EXP-' . str_pad($maxId + 1, 4, '0', STR_PAD_LEFT);

        $stmt = $pdo->prepare('
            INSERT INTO broker_expedientes
                (codigo, client_id, precio_compraventa, hipoteca_solicitada, plazo_anios,
                 banco_id, notaria_id, colaborador_id, simulacion_id, inmueble_id,
                 honorarios_fijos, honorarios_porcentaje, cesion_honorarios, notas, creado_por)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ');
        $stmt->execute([$codigo, $client_id, $precio_compraventa, $hipoteca_solicitada, $plazo_anios,
                        $banco_id, $notaria_id, $colaborador_id, $simulacion_id, $inmueble_id,
                        $honorarios_fijos, $honorarios_porcentaje, $cesion_honorarios, $notas, $creado_por]);

        $new_id = (int) $pdo->lastInsertId();

        // Auto-crear los 4 hitos del workflow
        $hito_stmt = $pdo->prepare('
            INSERT INTO broker_hitos_expediente (expediente_id, tipo) VALUES (?,?)
        ');
        foreach (['fein', 'oferta_vinculante', 'tasacion', 'firma'] as $tipo) {
            $hito_stmt->execute([$new_id, $tipo]);
        }

        // Si viene de simulación, marcarla como convertida
        if ($simulacion_id > 0) {
            $pdo->prepare('
                UPDATE broker_simulaciones SET estado=\'convertida\', expediente_id=? WHERE id=?
            ')->execute([$new_id, $simulacion_id]);
        }
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_expediente: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el expediente.'];
}
