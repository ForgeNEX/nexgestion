<?php
/**
 * PROYECTOS · actions/tarea_save.php — crea/edita una tarea (o subtarea) del cronograma.
 *
 * Valida título/asignado/fechas (límite >= inicio). Sincroniza pj_dependencias
 * (delete + insert de las del formulario) validando cada una con
 * pj_dependencia_valida (error claro si crearía un ciclo). Si cambian las
 * fechas dispara pj_replan_cascade y el flash informa "N tareas re-planificadas".
 * Si cambia el asignado: pj_notify al nuevo + tarea espejo en el core
 * (pj_core_task_create; si crea, nota 'sync_core' en auditoría) + auditoría del
 * campo responsable. Audita también los cambios de fechas (campo/old/new).
 * Si es subtarea, recalcula el avance del padre. updated_at siempre en PHP.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.crear'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/plan.php';

$pdo = $GLOBALS['pdo'];
$now = date('Y-m-d H:i:s');

$id  = (int)($_POST['id'] ?? 0);
$pid = (int)($_POST['pid'] ?? ($_GET['pid'] ?? 0));
if ($pid <= 0 || !pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'msg' => 'Proyecto no válido.', 'type' => 'error'];
}

$titulo      = trim((string)($_POST['titulo'] ?? ''));
$descripcion = trim((string)($_POST['descripcion'] ?? ''));
$asignado    = (int)($_POST['asignado_user_id'] ?? 0);
$estado      = (string)($_POST['estado'] ?? 'por_hacer');
$prioridad   = (string)($_POST['prioridad'] ?? 'media');
$fechaIni    = trim((string)($_POST['fecha_inicio'] ?? ''));
$fechaLim    = trim((string)($_POST['fecha_limite'] ?? ''));
$horasEst    = pj_dec($_POST['horas_estimadas'] ?? '');
$avancePost  = $_POST['avance'] ?? null;
$listaId     = (int)($_POST['lista_id'] ?? 0) ?: null;
$iniId       = (int)($_POST['iniciativa_id'] ?? 0) ?: null;
$parentId    = (int)($_POST['parent_id'] ?? 0) ?: null;
$seguidores  = array_values(array_unique(array_map('intval', (array)($_POST['seguidores'] ?? []))));
$depsForm    = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['dependencias'] ?? [])))));

if (!isset(pj_estados_tarea()[$estado]))   { $estado = 'por_hacer'; }
if (!isset(pj_prioridades()[$prioridad]))  { $prioridad = 'media'; }

$errors = [];
if ($titulo === '')  { $errors['titulo'] = 'El título es obligatorio.'; }
if ($asignado <= 0)  { $errors['asignado_user_id'] = 'Indica la persona asignada.'; }
elseif (!isset(pj_users_options()[$asignado])) { $errors['asignado_user_id'] = 'El usuario asignado no existe.'; }
foreach (['fecha_inicio' => $fechaIni, 'fecha_limite' => $fechaLim] as $k => $v) {
    if ($v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $errors[$k] = 'Fecha no válida.'; }
}
if (!isset($errors['fecha_inicio'], $errors['fecha_limite']) && $fechaIni !== '' && $fechaLim !== '' && $fechaLim < $fechaIni) {
    $errors['fecha_limite'] = 'La fecha límite debe ser igual o posterior a la de inicio.';
}
if ($parentId !== null) {
    $padre = pj_fetch('pj_tareas', $parentId);
    if (!$padre || (int)$padre['proyecto_id'] !== $pid) { $errors['parent_id'] = 'La tarea padre no pertenece al proyecto.'; }
    elseif (!empty($padre['parent_id'])) { $errors['parent_id'] = 'No se permiten subtareas de subtareas.'; }
    elseif ($id > 0 && $parentId === $id) { $errors['parent_id'] = 'Una tarea no puede ser subtarea de sí misma.'; }
}
if ($errors) {
    return ['ok' => false, 'msg' => reset($errors), 'type' => 'error', 'errors' => $errors, 'old' => $_POST];
}

$old = null;
if ($id > 0) {
    $old = pj_fetch('pj_tareas', $id);
    if (!$old || (int)$old['proyecto_id'] !== $pid) {
        return ['ok' => false, 'msg' => 'La tarea no existe en este proyecto.', 'type' => 'error'];
    }
}

try {
    $pdo->beginTransaction();

    if ($id > 0) {
        // % avance: si avance_auto y tiene subtareas, se ignora el input (lo calcula el motor)
        $stSubs = $pdo->prepare('SELECT COUNT(*) FROM pj_tareas WHERE parent_id = ?');
        $stSubs->execute([$id]);
        $tieneSubs = (int)$stSubs->fetchColumn() > 0;
        $avance = ($tieneSubs && (int)$old['avance_auto'] === 1)
            ? (int)$old['avance']
            : max(0, min(100, (int)($avancePost ?? $old['avance'])));
        $completadaAt = $old['completada_at'];
        if ($estado === 'hecho') { $avance = 100; if (!$completadaAt) { $completadaAt = $now; } }
        elseif ($old['estado'] === 'hecho') { $completadaAt = null; }

        $pdo->prepare('UPDATE pj_tareas SET titulo=?, descripcion=?, asignado_user_id=?, seguidores=?, estado=?, prioridad=?,
                         fecha_inicio=?, fecha_limite=?, horas_estimadas=?, avance=?, lista_id=?, iniciativa_id=?, parent_id=?,
                         completada_at=?, updated_at=? WHERE id=?')
            ->execute([$titulo, $descripcion !== '' ? $descripcion : null, $asignado,
                       $seguidores ? json_encode($seguidores) : null, $estado, $prioridad,
                       $fechaIni !== '' ? $fechaIni : null, $fechaLim !== '' ? $fechaLim : null,
                       $horasEst, $avance, $listaId, $iniId, $parentId, $completadaAt, $now, $id]);
    } else {
        $avance = max(0, min(100, (int)($avancePost ?? 0)));
        $completadaAt = null;
        if ($estado === 'hecho') { $avance = 100; $completadaAt = $now; }
        $pdo->prepare('INSERT INTO pj_tareas (proyecto_id, iniciativa_id, lista_id, parent_id, titulo, descripcion,
                         asignado_user_id, seguidores, estado, prioridad, fecha_inicio, fecha_limite, horas_estimadas,
                         avance, completada_at, created_at, updated_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$pid, $iniId, $listaId, $parentId, $titulo, $descripcion !== '' ? $descripcion : null,
                       $asignado, $seguidores ? json_encode($seguidores) : null, $estado, $prioridad,
                       $fechaIni !== '' ? $fechaIni : null, $fechaLim !== '' ? $fechaLim : null, $horasEst,
                       $avance, $completadaAt, $now, $now]);
        $id = (int)$pdo->lastInsertId();
    }

    // ── Sync de dependencias: delete + insert validando ciclos ──────────────
    $st = $pdo->prepare('SELECT depende_de_id FROM pj_dependencias WHERE tarea_id = ? ORDER BY depende_de_id');
    $st->execute([$id]);
    $depsAntes = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $pdo->prepare('DELETE FROM pj_dependencias WHERE tarea_id = ?')->execute([$id]);
    $depsOk = [];
    foreach ($depsForm as $depId) {
        if ($depId === $id) { continue; }
        $depT = pj_fetch('pj_tareas', $depId);
        if (!$depT || (int)$depT['proyecto_id'] !== $pid) { continue; }
        if (!pj_dependencia_valida($pdo, $pid, $id, $depId)) {
            $pdo->rollBack();
            return ['ok' => false, 'type' => 'error', 'old' => $_POST,
                    'msg' => 'La dependencia con «' . $depT['titulo'] . '» crearía un ciclo y no se puede guardar.',
                    'errors' => ['dependencias' => 'Dependencia circular con «' . $depT['titulo'] . '».']];
        }
        $st = $pdo->prepare('SELECT 1 FROM pj_dependencias WHERE tarea_id = ? AND depende_de_id = ?');
        $st->execute([$id, $depId]);
        if (!$st->fetchColumn()) {
            $pdo->prepare('INSERT INTO pj_dependencias (proyecto_id, tarea_id, depende_de_id) VALUES (?,?,?)')
                ->execute([$pid, $id, $depId]);
        }
        $depsOk[] = $depId;
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'msg' => 'Error al guardar la tarea: ' . $e->getMessage(), 'type' => 'error'];
}

// ── Auditoría + efectos colaterales (fuera de la transacción principal) ─────
$detalles = [];

if ($old === null) {
    pj_audit($pid, 'pj_tareas', $id, 'crear', null, null, $titulo);
} else {
    pj_audit($pid, 'pj_tareas', $id, 'editar', null, null, $titulo);
}
// Dependencias: audita solo si el conjunto cambió (old/new legibles)
$depsNuevasOrd = $depsOk; sort($depsNuevasOrd);
if ($depsNuevasOrd !== $depsAntes) {
    pj_audit($pid, 'pj_tareas', $id, 'dependencia', 'dependencias',
        $depsAntes ? implode(',', $depsAntes) : '—',
        $depsNuevasOrd ? implode(',', $depsNuevasOrd) : '—');
}

// Fechas: auditar y re-planificar en cascada si cambian
$fechasCambiadas = false;
if ($old !== null) {
    foreach ([['fecha_inicio', $fechaIni !== '' ? $fechaIni : null], ['fecha_limite', $fechaLim !== '' ? $fechaLim : null]] as [$campo, $nuevo]) {
        if ((string)($old[$campo] ?? '') !== (string)($nuevo ?? '')) {
            $fechasCambiadas = true;
            pj_audit($pid, 'pj_tareas', $id, 'fecha', $campo, $old[$campo] ?: '—', $nuevo ?: '—');
        }
    }
} elseif ($fechaIni !== '' || $fechaLim !== '') {
    $fechasCambiadas = true; // tarea nueva con fechas: puede empujar dependientes existentes
}
if ($fechasCambiadas) {
    $movidas = pj_replan_cascade($pdo, $pid, $id);
    if ($movidas > 0) {
        $detalles[] = $movidas . ' ' . ($movidas === 1 ? 'tarea re-planificada' : 'tareas re-planificadas') . ' en cascada';
    }
}

// Asignado nuevo o cambiado → notificar + tarea espejo en el core + auditoría
$asignadoCambio = $old === null ? $asignado > 0 : ((int)$old['asignado_user_id'] !== $asignado);
if ($asignadoCambio) {
    $nombreNuevo = pj_users_options()[$asignado] ?? ('Usuario #' . $asignado);
    $proyecto = pj_fetch('pj_proyectos', $pid);
    pj_notify($asignado, 'info',
        'Se te ha asignado la tarea «' . $titulo . '»',
        'Proyecto: ' . (string)($proyecto['nombre'] ?? '#' . $pid) . ($fechaLim !== '' ? ' · Fecha límite ' . pj_date_es($fechaLim) : ''),
        'router.php?view=proyectos_cronograma&pid=' . $pid);
    $tablaCore = pj_core_task_create([
        'titulo'    => '[Proyecto] ' . $titulo,
        'detalle'   => 'Tarea del proyecto «' . (string)($proyecto['nombre'] ?? '#' . $pid) . '» (módulo Proyectos).',
        'fecha'     => $fechaLim !== '' ? $fechaLim : null,
        'user_id'   => $asignado,
        'client_id' => (int)($proyecto['client_id'] ?? 0) ?: null,
        'created_by'=> pj_current_user_id(),
    ]);
    if ($tablaCore !== null) {
        pj_audit($pid, 'pj_tareas', $id, 'sync_core', 'tarea_espejo', null, 'Creada tarea espejo en el core (tabla ' . $tablaCore . ')');
    }
    pj_audit($pid, 'pj_tareas', $id, 'asignar', 'responsable',
        $old !== null && !empty($old['asignado_user_id']) ? (pj_users_options()[(int)$old['asignado_user_id']] ?? ('#' . $old['asignado_user_id'])) : '—',
        $nombreNuevo);
}

// Subtarea → recalcular avance (y horas) del padre
if ($parentId !== null) {
    pj_recalc_avance_tarea($pdo, $parentId);
} elseif ($old !== null && !empty($old['parent_id']) && (int)$old['parent_id'] !== (int)$parentId) {
    pj_recalc_avance_tarea($pdo, (int)$old['parent_id']); // dejó de ser subtarea de aquel padre
}
pj_recalc_avance_tarea($pdo, $id);

$msg = ($old === null ? 'Tarea «' . $titulo . '» creada.' : 'Tarea «' . $titulo . '» actualizada.');
if ($depsOk) { $detalles[] = count($depsOk) . ' ' . (count($depsOk) === 1 ? 'dependencia' : 'dependencias'); }
if ($detalles) { $msg .= ' ' . implode(' · ', $detalles) . '.'; }

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'id' => $id];
