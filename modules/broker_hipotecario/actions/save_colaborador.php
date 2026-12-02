<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';

$brokerContext = broker_action_bootstrap(__FILE__, ['broker_config.editar', 'broker_config.gestionar'], ['POST']);
if (!($brokerContext['ok'] ?? false)) {
    return $brokerContext;
}

$id      = (int)  ($_POST['id']     ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
if ($prospectId <= 0) {
    return ['ok' => false, 'error' => 'Debes seleccionar un prospecto del CRM.'];
}

$empresa              = trim(   $_POST['empresa']              ?? '') ?: null;
$telefono             = trim(   $_POST['telefono']             ?? '') ?: null;
$email                = trim(   $_POST['email']                ?? '') ?: null;
$tipo                 = trim(   $_POST['tipo']                 ?? 'otro');
$comision_porcentaje  = (float) ($_POST['comision_porcentaje'] ?? 0) ?: null;
$comision_fija        = (float) ($_POST['comision_fija']       ?? 0) ?: null;
$activo               = isset(  $_POST['activo'])               ? 1 : 0;
$notas                = trim(   $_POST['notas']                ?? '') ?: null;

$tipos_validos = ['inmobiliaria', 'comercial', 'api', 'otro'];
if (!in_array($tipo, $tipos_validos)) {
    $tipo = 'otro';
}

try {
    $stmtProspect = $pdo->prepare('SELECT id, name, phone, email FROM prospects WHERE id = ? LIMIT 1');
    $stmtProspect->execute([$prospectId]);
    $prospect = $stmtProspect->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$prospect) {
        return ['ok' => false, 'error' => 'El prospecto seleccionado no existe en CRM.'];
    }

    $nombre = trim((string) ($prospect['name'] ?? ''));
    if ($nombre === '') {
        return ['ok' => false, 'error' => 'El prospecto seleccionado no tiene nombre válido.'];
    }
    if ($telefono === null || $telefono === '') {
        $telefono = trim((string) ($prospect['phone'] ?? '')) ?: null;
    }
    if ($email === null || $email === '') {
        $email = trim((string) ($prospect['email'] ?? '')) ?: null;
    }

    if ($id > 0) {
        $pdo->prepare('
            UPDATE broker_colaboradores
            SET prospect_id=?, nombre=?, empresa=?, telefono=?, email=?, tipo=?,
                comision_porcentaje=?, comision_fija=?, activo=?, notas=?
            WHERE id=?
        ')->execute([$prospectId, $nombre, $empresa, $telefono, $email, $tipo,
                     $comision_porcentaje, $comision_fija, $activo, $notas, $id]);
    } else {
        $pdo->prepare('
            INSERT INTO broker_colaboradores
                (prospect_id, nombre, empresa, telefono, email, tipo, comision_porcentaje, comision_fija, activo, notas)
            VALUES (?,?,?,?,?,?,?,?,?,?)
        ')->execute([$prospectId, $nombre, $empresa, $telefono, $email, $tipo,
                     $comision_porcentaje, $comision_fija, $activo, $notas]);
    }
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('broker save_colaborador: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el colaborador.'];
}
