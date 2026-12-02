<?php
/** Grupo Huerta · Sincronización de la app de campo (parte_sync).
 *  IDEMPOTENTE por sync_uid: recibir el mismo uid dos veces NO crea un parte
 *  duplicado — si ya existe se actualiza (si sigue pendiente) o se ignora (si ya
 *  fue validado). Simula el envío desde el móvil del tajo. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_partes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$uid = trim((string)($_POST['sync_uid'] ?? ''));
if ($uid === '') return ['ok' => false, 'msg' => 'Falta el identificador de sincronización (sync_uid).', 'type' => 'error'];

$trab  = (int)($_POST['trabajador_id'] ?? 0);
$obra  = (int)($_POST['obra_id'] ?? 0);
$fecha = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$horas = hue_dec($_POST['horas'] ?? null) ?? 0.0;
$tareas = trim((string)($_POST['tareas'] ?? '')) ?: null;
$mats  = trim((string)($_POST['materiales'] ?? '')) ?: null;
$obs   = trim((string)($_POST['observaciones'] ?? '')) ?: null;

// Un dispositivo de campo referencia a un trabajador/obra reales; si no vienen en
// el payload de prueba, tomamos los primeros disponibles para simular el envío.
if ($trab <= 0) $trab = (int)$pdo->query("SELECT id FROM hue_trabajadores WHERE estado='activo' ORDER BY id LIMIT 1")->fetchColumn();
if ($obra <= 0) $obra = (int)$pdo->query("SELECT id FROM hue_obras ORDER BY id DESC LIMIT 1")->fetchColumn();
if ($trab <= 0 || $obra <= 0) return ['ok' => false, 'msg' => 'No hay trabajadores u obras para asociar el parte.', 'type' => 'error'];

try {
    $st = $pdo->prepare("SELECT id, estado FROM hue_partes WHERE sync_uid = ? LIMIT 1");
    $st->execute([$uid]);
    $existe = $st->fetch();

    if ($existe) {
        if ($existe['estado'] === 'validado') {
            // Ya procesado: no se toca (idempotencia dura)
            return ['ok' => true, 'action' => 'ignored', 'id' => (int)$existe['id'],
                    'msg' => 'Parte ya sincronizado y validado (no se duplica).', 'type' => 'success'];
        }
        $pdo->prepare("UPDATE hue_partes SET trabajador_id=?, obra_id=?, fecha=?, horas=?, tareas=?, materiales=?, observaciones=? WHERE id=?")
            ->execute([$trab, $obra, $fecha, $horas, $tareas, $mats, $obs, (int)$existe['id']]);
        hue_audit('rrhh', 'hue_partes', (int)$existe['id'], 'sync', 'sync_uid', $uid, 'update');
        return ['ok' => true, 'action' => 'updated', 'id' => (int)$existe['id'],
                'msg' => 'Parte sincronizado (actualizado, sin duplicar).', 'type' => 'success'];
    }

    $pdo->prepare("INSERT INTO hue_partes (trabajador_id, obra_id, fecha, horas, tareas, materiales, observaciones, estado, sync_uid) VALUES (?,?,?,?,?,?,?, 'pendiente', ?)")
        ->execute([$trab, $obra, $fecha, $horas, $tareas, $mats, $obs, $uid]);
    $id = (int)$pdo->lastInsertId();
    hue_audit('rrhh', 'hue_partes', $id, 'sync', 'sync_uid', null, $uid);
    return ['ok' => true, 'action' => 'created', 'id' => $id, 'msg' => 'Parte recibido de la app de campo.', 'type' => 'success'];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error de sincronización: ' . $e->getMessage(), 'type' => 'error'];
}
