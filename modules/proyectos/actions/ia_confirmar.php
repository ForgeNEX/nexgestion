<?php
/**
 * PROYECTOS · actions/ia_confirmar.php — Convierte un borrador IA en un proyecto
 * REAL. Recibe el draft editado en cliente (draft_json), cliente, responsable y
 * fecha de inicio; valida los tres y la estructura (pj_ai_validar_estructura);
 * crea pj_proyectos (nombre = titulo_sugerido, objetivo, cache de cliente, fase
 * planificacion, fecha_inicio, fecha_fin = inicio + estimacion_semanas,
 * presupuesto_horas = suma de horas del plan) y vuelca todo el plan con
 * pj_plantilla_aplicar (iniciativas, listas, tareas, subtareas, dependencias e
 * hitos con fechas laborables). Marca el draft como confirmado con proyecto_id,
 * audita y notifica al responsable. Éxito → HX-Redirect al detalle (return, sin
 * array). Errores → array con msg (el router re-renderiza la vista con el toast).
 *
 * OJO índices de dependencias: el draft del motor IA usa depende_de POR
 * INICIATIVA (aplanando sus listas), mientras que pj_plantilla_aplicar espera
 * índices GLOBALES de tarea. Aquí se remapea local→global antes de aplicar.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_ia.crear', 'proyectos_ia.gestionar'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/ai.php';
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

/**
 * Remapea la estructura del draft (depende_de POR INICIATIVA) al formato de
 * pj_plantillas.estructura (depende_de GLOBAL) que consume pj_plantilla_aplicar.
 */
if (!function_exists('pj_ia_draft_to_estructura')) {
    function pj_ia_draft_to_estructura(array $draft): array
    {
        $est = ['iniciativas' => [], 'hitos' => []];
        $base = 0;
        foreach ((array)($draft['iniciativas'] ?? []) as $ini) {
            $iniOut = [
                'nombre' => (string)($ini['nombre'] ?? ''),
                'color'  => (string)($ini['color'] ?? 'indigo'),
                'listas' => [],
            ];
            $local = 0;
            foreach ((array)($ini['listas'] ?? []) as $lista) {
                $listaOut = ['nombre' => (string)($lista['nombre'] ?? 'Tareas'), 'tareas' => []];
                foreach ((array)($lista['tareas'] ?? []) as $t) {
                    if (!is_array($t)) continue;
                    $deps = [];
                    foreach ((array)($t['depende_de'] ?? []) as $d) {
                        $deps[] = $base + (int)$d; // índice local (dentro de la iniciativa) → global
                    }
                    $tOut = [
                        'titulo'        => (string)($t['titulo'] ?? ''),
                        'horas'         => (float)($t['horas'] ?? 0),
                        'offset_dias'   => max(0, (int)($t['offset_dias'] ?? 0)),
                        'duracion_dias' => max(1, (int)($t['duracion_dias'] ?? 1)),
                        'subtareas'     => array_values(array_filter(array_map(
                            fn($s) => is_array($s) ? (string)($s['titulo'] ?? '') : (string)$s,
                            (array)($t['subtareas'] ?? [])
                        ), fn($s) => $s !== '')),
                    ];
                    if ($deps) $tOut['depende_de'] = $deps;
                    $listaOut['tareas'][] = $tOut;
                    $local++;
                }
                $iniOut['listas'][] = $listaOut;
            }
            $base += $local;
            $est['iniciativas'][] = $iniOut;
        }
        foreach ((array)($draft['hitos'] ?? []) as $h) {
            if (!is_array($h)) continue;
            $nombre = (string)($h['nombre'] ?? '');
            if ($nombre === '') continue;
            $est['hitos'][] = [
                'nombre'      => $nombre,
                'tipo'        => in_array(($h['tipo'] ?? 'hito'), ['hito', 'entrega'], true) ? $h['tipo'] : 'hito',
                'offset_dias' => max(0, (int)($h['offset_dias'] ?? 0)),
            ];
        }
        return $est;
    }
}

$draftId     = (int)($_POST['draft_id'] ?? 0);
$clientId    = (int)($_POST['client_id'] ?? 0);
$responsable = (int)($_POST['responsable_user_id'] ?? 0);
$fechaInicio = trim((string)($_POST['fecha_inicio'] ?? ''));

// ── Base: draft editado en cliente (prioridad) o el guardado ────────────────
$row = $draftId > 0 ? pj_fetch('pj_ia_drafts', $draftId) : null;
$draft = null;
$rawCliente = (string)($_POST['draft_json'] ?? '');
if ($rawCliente !== '') {
    $dec = json_decode($rawCliente, true);
    if (is_array($dec)) $draft = $dec;
}
if ($draft === null && $row) {
    $dec = json_decode((string)($row['draft'] ?? ''), true);
    if (is_array($dec)) $draft = $dec;
}

// ── Validación ──────────────────────────────────────────────────────────────
$errors = [];
if ($draftId <= 0 || !$row) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El borrador no existe o ya no está disponible.'];
}
if (!is_array($draft) || !pj_ai_validar_estructura($draft)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El plan no es válido: necesita al menos una iniciativa con tareas.'];
}
if ($clientId <= 0 || pj_client_name($clientId) === '—') {
    $errors['client_id'] = 'Selecciona un cliente válido.';
}
if ($responsable <= 0 || !isset(pj_users_options()[$responsable])) {
    $errors['responsable_user_id'] = 'Selecciona un responsable válido.';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio) || !strtotime($fechaInicio)) {
    $errors['fecha_inicio'] = 'Indica una fecha de inicio válida.';
}
if ($errors) {
    return ['ok' => false, 'type' => 'error', 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los datos: ' . implode(' ', $errors)];
}

// ── Cálculos derivados (fechas en PHP, portabilidad) ────────────────────────
$nombre     = (string)($draft['titulo_sugerido'] ?? 'Nuevo proyecto');
$objetivo   = trim((string)($draft['objetivo'] ?? '')) ?: null;
$estimacion = max(0.5, (float)($draft['estimacion_semanas'] ?? 1));

$totalHoras = 0.0;
foreach ((array)$draft['iniciativas'] as $ini) {
    foreach ((array)($ini['listas'] ?? []) as $lista) {
        foreach ((array)($lista['tareas'] ?? []) as $t) {
            $totalHoras += max(0.0, (float)($t['horas'] ?? 0));
        }
    }
}
$totalHoras = round($totalHoras, 1);

try {
    $fechaFin = (new DateTime($fechaInicio))->modify('+' . (int)ceil($estimacion * 7) . ' days')->format('Y-m-d');
} catch (Throwable $e) {
    $fechaFin = $fechaInicio;
}

$clienteNombre = pj_client_name($clientId);
$now = date('Y-m-d H:i:s');

// ── Crear el proyecto + volcar el plan ──────────────────────────────────────
try {
    $pdo->prepare('INSERT INTO pj_proyectos (nombre, client_id, cliente_nombre, objetivo, fase, salud,
                    responsable_user_id, fecha_inicio, fecha_fin, presupuesto_horas, plantilla_id, created_at, updated_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([
            $nombre, $clientId, $clienteNombre, $objetivo, 'planificacion', 'verde',
            $responsable, $fechaInicio, $fechaFin, $totalHoras > 0 ? $totalHoras : null, null, $now, $now,
        ]);
    $proyectoId = (int)$pdo->lastInsertId();
    pj_audit($proyectoId, 'pj_proyectos', $proyectoId, 'crear', 'origen', null, 'Generado con IA (' . ($draft['motor'] ?? 'heuristico') . ')');

    $estructura = pj_ia_draft_to_estructura($draft);
    $resTpl = pj_plantilla_aplicar($pdo, $proyectoId, $estructura, $fechaInicio);
    pj_audit($proyectoId, 'pj_proyectos', $proyectoId, 'crear', 'plan_ia', null,
        $resTpl['iniciativas'] . ' iniciativas, ' . $resTpl['tareas'] . ' tareas, ' . $resTpl['hitos'] . ' hitos');

    // Marcar el borrador como confirmado.
    $pdo->prepare('UPDATE pj_ia_drafts SET estado = ?, proyecto_id = ?, draft = ?, updated_at = ? WHERE id = ?')
        ->execute(['confirmado', $proyectoId, json_encode($draft, JSON_UNESCAPED_UNICODE), $now, $draftId]);

    pj_notify($responsable, 'info', 'Nuevo proyecto asignado: «' . $nombre . '»',
        'Se ha creado desde el generador IA para ' . $clienteNombre . '.',
        'router.php?view=proyectos_detalle&id=' . $proyectoId);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al crear el proyecto: ' . $e->getMessage()];
}

header('HX-Redirect: router.php?view=proyectos_detalle&id=' . $proyectoId . '&saved=1');
return;
