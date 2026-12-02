<?php
/**
 * Alta / edición manual de una orden (fibra y reformas). Idempotente vía tec_orden_upsert:
 * autodetecta comercializadora por prefijo del ID, zona por CP y actividad por tipo; al
 * pasar a "realizado" genera la producción del técnico.
 * POST: id (edición), operadora_id*, codigo_externo*, linea, tecnico_id, comercializadora_id, marca,
 * tipo_trabajo, actividad_id, fecha, franja_inicio, franja_fin, cliente_nombre, direccion,
 * codigo_postal, poblacion, provincia, telefono, email, lat, lng, zona_id, estado, observaciones
 * (+ reformas: gremio, prioridad, cobertura, sla_contacto_at, sla_resolucion_at, cita_at).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ordenes.gestionar', 'tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_fibra.php';
require_once dirname(__DIR__) . '/includes/tec_geo.php';

try {
    $id = (int) ($_POST['id'] ?? 0);
    $d = tec_fib_datos_post($_POST);
    $prev = null;
    if ($id > 0) {
        $st = $pdo->prepare('SELECT * FROM tec_ordenes WHERE id = :id');
        $st->execute([':id' => $id]);
        $prev = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$prev) {
            return ['ok' => false, 'error' => 'La orden ya no existe.'];
        }
    }
    $opId = (int) ($d['operadora_id'] ?? ($prev['operadora_id'] ?? 0));
    $cod = trim((string) ($d['codigo_externo'] ?? ($prev['codigo_externo'] ?? '')));
    if ($opId <= 0 || !isset(tec_operadoras($pdo, false)[$opId])) {
        return ['ok' => false, 'error' => 'Elige la operadora de la orden.'];
    }
    if ($cod === '') {
        return ['ok' => false, 'error' => 'El ID de la orden es obligatorio.'];
    }
    if (($d['email'] ?? '') === '__invalido__') {
        return ['ok' => false, 'error' => 'El email del cliente no es válido.'];
    }
    if (isset($d['tecnico_id']) && $d['tecnico_id'] !== null && !tec_tecnico($pdo, (int) $d['tecnico_id'])) {
        return ['ok' => false, 'error' => 'El técnico elegido no existe.'];
    }
    if (!isset($d['linea']) && !$prev) {
        $d['linea'] = (string) ($_GET['view'] ?? '') === 'tec_reformas' ? 'reformas' : 'fibra';
    }
    if (!$prev && empty($d['fecha'])) {
        $d['fecha'] = tec_today();
    }
    if (array_key_exists('fecha', $d) && $d['fecha'] === null) {
        unset($d['fecha']);
    }
    $dup = $pdo->prepare('SELECT id FROM tec_ordenes WHERE operadora_id = :o AND codigo_externo = :c');
    $dup->execute([':o' => $opId, ':c' => $cod]);
    $otro = (int) $dup->fetchColumn();
    if ($otro > 0 && $otro !== $id) {
        return ['ok' => false, 'error' => 'Ya existe una orden ' . $cod . ' de esa operadora. Búscala y edítala.'];
    }
    // Reapertura: si el estado nuevo no es de cierre, se borra la hora de cierre.
    $estados = tec_estados_orden();
    if (isset($d['estado']) && !($estados[$d['estado']]['cerrada'] ?? false)) {
        $d['cerrada_at'] = null;
    }
    $pdo->beginTransaction();
    if ($prev && ((int) $prev['operadora_id'] !== $opId || (string) $prev['codigo_externo'] !== $cod)) {
        $pdo->prepare('UPDATE tec_ordenes SET operadora_id = :o, codigo_externo = :c, updated_at = :u WHERE id = :id')
            ->execute([':o' => $opId, ':c' => mb_substr($cod, 0, 80), ':u' => tec_now(), ':id' => $id]);
    }
    $d['operadora_id'] = $opId;
    $d['codigo_externo'] = $cod;
    $r = tec_fib_upsert($pdo, $d, 'manual');
    if ($prev && isset($d['estado']) && ($estados[(string) $prev['estado']]['cerrada'] ?? false) && !($estados[$d['estado']]['cerrada'] ?? false)) {
        tec_fib_reabrir_produccion($pdo, (int) $r['id']);
    }
    $pdo->commit();
    $msg = $r['accion'] === 'nueva' ? 'Orden ' . $cod . ' creada.' : ($r['accion'] === 'actualizada' ? 'Orden ' . $cod . ' guardada.' : 'Sin cambios en la orden ' . $cod . '.');
    // Ubicación: si no tiene coordenadas y hay dirección, intentar (caché / Nominatim si está activado).
    $st = $pdo->prepare('SELECT lat, direccion, produccion_generada, tecnico_id, actividad_id, estado, linea FROM tec_ordenes WHERE id = :id');
    $st->execute([':id' => $r['id']]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if ($o && $o['lat'] === null && trim((string) $o['direccion']) !== '') {
        try {
            tec_orden_geocodificar($pdo, (int) $r['id']);
        } catch (Throwable $e) {
            error_log('[huerta_erp] geocodificar: ' . $e->getMessage());
        }
    }
    if ($r['produccion']) {
        $msg .= ' Producción del técnico generada.';
    }
    if ($o && $o['estado'] === 'realizado' && (string) $o['linea'] === 'fibra' && (int) $o['produccion_generada'] !== 1 && ((int) $o['tecnico_id'] <= 0 || (int) $o['actividad_id'] <= 0)) {
        $msg .= ' Aviso: no se generó producción porque falta ' . ((int) $o['tecnico_id'] <= 0 ? 'el técnico' : 'el tipo de trabajo del baremo') . '.';
    }
    tec_log($pdo, 'orden', (int) $r['id'], $r['accion'] === 'nueva' ? 'crear' : 'editar', $cod);
    return ['ok' => true, 'message' => $msg, 'id' => (int) $r['id']];
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] orden_guardar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la orden: ' . $e->getMessage()];
}
