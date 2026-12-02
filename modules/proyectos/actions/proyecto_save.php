<?php
/**
 * PROYECTOS · actions/proyecto_save.php — alta/edición de pj_proyectos.
 *
 * Valida nombre + cliente + responsable y fin > inicio; INSERT/UPDATE con
 * cache de cliente_nombre (pj_client_name); audita en pj_auditoria (priorizando
 * fechas y responsable); si viene plantilla_id en el ALTA aplica
 * pj_plantilla_aplicar; si cambia el responsable notifica al nuevo (pj_notify);
 * si hay proxima_revision nueva crea la pj_revisiones programada + evento core
 * (pj_core_event_create). Éxito → HX-Redirect al detalle &saved=1; errores →
 * ['errors'=>…, 'old'=>$_POST]. Fechas SIEMPRE calculadas en PHP (portabilidad).
 */
require_once __DIR__ . '/_guard.php';
$__guard = proyectos_action_bootstrap(__FILE__, ['proyectos_form.crear', 'proyectos_form.editar'], ['POST']);
if (empty($__guard['ok'])) {
    return ['ok' => false, 'msg' => $__guard['error'] ?? 'Acceso denegado.', 'type' => 'error'];
}
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$id          = (int)($_POST['id'] ?? 0);
$nombre      = trim((string)($_POST['nombre'] ?? ''));
$clientId    = (int)($_POST['client_id'] ?? 0);
$responsable = (int)($_POST['responsable_user_id'] ?? 0);
$decisor     = (int)($_POST['decisor_user_id'] ?? 0) ?: null;
$objetivo    = trim((string)($_POST['objetivo'] ?? ''));
$criterios   = trim((string)($_POST['criterios_exito'] ?? ''));

$fase  = (string)($_POST['fase'] ?? 'planificacion');
if (!isset(pj_fases()[$fase])) $fase = 'planificacion';
$salud = (string)($_POST['salud'] ?? 'verde');
if (!isset(pj_saludes()[$salud])) $salud = 'verde';
$cadencia = (string)($_POST['cadencia_revision'] ?? 'quincenal');
if (!isset(pj_cadencias()[$cadencia])) $cadencia = 'quincenal';

$isoDate = function ($raw): ?string {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) || !strtotime($raw)) return false; // inválida
    return $raw;
};
$fechaInicio = $isoDate($_POST['fecha_inicio'] ?? '');
$fechaFin    = $isoDate($_POST['fecha_fin'] ?? '');
$proxRev     = $isoDate($_POST['proxima_revision'] ?? '');

$presuImporte = pj_dec($_POST['presupuesto_importe'] ?? '');
$presuHoras   = pj_dec($_POST['presupuesto_horas'] ?? '');

// ── Validación ──────────────────────────────────────────────────────────────
$errors = [];
if ($nombre === '')     $errors['nombre'] = 'El nombre del proyecto es obligatorio.';
if ($clientId <= 0)     $errors['client_id'] = 'Selecciona el cliente del proyecto.';
elseif (pj_client_name($clientId) === '—') $errors['client_id'] = 'El cliente seleccionado no existe en el CRM.';
if ($responsable <= 0)  $errors['responsable_user_id'] = 'Asigna un responsable del proyecto.';
elseif (!isset(pj_users_options()[$responsable])) $errors['responsable_user_id'] = 'El usuario responsable no existe.';
if ($fechaInicio === false) $errors['fecha_inicio'] = 'Fecha de inicio no válida.';
if ($fechaFin === false)    $errors['fecha_fin'] = 'Fecha de fin no válida.';
if ($proxRev === false)     $errors['proxima_revision'] = 'Fecha de revisión no válida.';
if (is_string($fechaInicio) && is_string($fechaFin) && $fechaFin <= $fechaInicio) {
    $errors['fecha_fin'] = 'La fecha de fin debe ser posterior a la de inicio.';
}
if (($_POST['presupuesto_importe'] ?? '') !== '' && $presuImporte === null) $errors['presupuesto_importe'] = 'Importe no válido (usa formato 1.500,00).';
if (($_POST['presupuesto_horas'] ?? '') !== '' && $presuHoras === null)    $errors['presupuesto_horas'] = 'Horas no válidas.';
if ($presuImporte !== null && $presuImporte < 0) $errors['presupuesto_importe'] = 'El importe no puede ser negativo.';
if ($presuHoras !== null && $presuHoras < 0)     $errors['presupuesto_horas'] = 'Las horas no pueden ser negativas.';

$plantillaId = $id === 0 ? (int)($_POST['plantilla_id'] ?? 0) : 0;
if ($plantillaId > 0 && !pj_fetch('pj_plantillas', $plantillaId)) {
    $errors['plantilla_id'] = 'La plantilla indicada ya no existe.';
}

if ($errors) return ['errors' => $errors, 'old' => $_POST];

$clienteNombre = pj_client_name($clientId);
$now = date('Y-m-d H:i:s'); // fecha en PHP: portabilidad SQLite/MySQL

try {
    if ($id > 0) {
        // ── EDICIÓN ─────────────────────────────────────────────────────────
        $oldRow = pj_fetch('pj_proyectos', $id);
        if (!$oldRow) return ['ok' => false, 'msg' => 'El proyecto no existe.', 'type' => 'error'];

        $pdo->prepare('UPDATE pj_proyectos SET nombre=?, client_id=?, cliente_nombre=?, objetivo=?, fase=?, salud=?,
                        responsable_user_id=?, decisor_user_id=?, fecha_inicio=?, fecha_fin=?, presupuesto_importe=?,
                        presupuesto_horas=?, criterios_exito=?, cadencia_revision=?, proxima_revision=?, updated_at=?
                       WHERE id=?')
            ->execute([$nombre, $clientId, $clienteNombre, $objetivo !== '' ? $objetivo : null, $fase, $salud,
                       $responsable, $decisor, $fechaInicio, $fechaFin, $presuImporte,
                       $presuHoras, $criterios !== '' ? $criterios : null, $cadencia, $proxRev, $now, $id]);

        pj_audit($id, 'pj_proyectos', $id, 'editar');
        // Auditoría destacada: fechas y responsable (requisito §9)
        if ((string)$oldRow['fecha_inicio'] !== (string)$fechaInicio) pj_audit($id, 'pj_proyectos', $id, 'fecha', 'fecha_inicio', $oldRow['fecha_inicio'], $fechaInicio);
        if ((string)$oldRow['fecha_fin'] !== (string)$fechaFin)       pj_audit($id, 'pj_proyectos', $id, 'fecha', 'fecha_fin', $oldRow['fecha_fin'], $fechaFin);
        if ((string)$oldRow['fase'] !== $fase)                        pj_audit($id, 'pj_proyectos', $id, 'estado', 'fase', $oldRow['fase'], $fase);

        $respAnterior = (int)$oldRow['responsable_user_id'];
        if ($respAnterior !== $responsable) {
            pj_audit($id, 'pj_proyectos', $id, 'asignar', 'responsable_user_id', $respAnterior, $responsable);
            pj_notify($responsable, 'info', 'Ahora eres responsable del proyecto «' . $nombre . '»',
                'Se te ha asignado la responsabilidad del proyecto de ' . $clienteNombre . '.',
                'router.php?view=proyectos_detalle&id=' . $id);
        }

        $revNueva = is_string($proxRev) && $proxRev !== (string)$oldRow['proxima_revision'];
    } else {
        // ── ALTA ────────────────────────────────────────────────────────────
        $pdo->prepare('INSERT INTO pj_proyectos (nombre, client_id, cliente_nombre, objetivo, fase, salud,
                        responsable_user_id, decisor_user_id, fecha_inicio, fecha_fin, presupuesto_importe,
                        presupuesto_horas, criterios_exito, cadencia_revision, proxima_revision, plantilla_id, created_at, updated_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$nombre, $clientId, $clienteNombre, $objetivo !== '' ? $objetivo : null, $fase, $salud,
                       $responsable, $decisor, $fechaInicio, $fechaFin, $presuImporte,
                       $presuHoras, $criterios !== '' ? $criterios : null, $cadencia, $proxRev,
                       $plantillaId ?: null, $now, $now]);
        $id = (int)$pdo->lastInsertId();
        pj_audit($id, 'pj_proyectos', $id, 'crear', null, null, $nombre);

        // Aplicar plantilla: precarga iniciativas/listas/tareas/hitos desde fecha_inicio
        if ($plantillaId > 0) {
            $resTpl = pj_plantilla_aplicar($pdo, $id, $plantillaId, is_string($fechaInicio) ? $fechaInicio : date('Y-m-d'));
            pj_audit($id, 'pj_proyectos', $id, 'crear', 'plantilla_id', null,
                'Plantilla #' . $plantillaId . ' aplicada: ' . $resTpl['iniciativas'] . ' iniciativas, ' . $resTpl['tareas'] . ' tareas, ' . $resTpl['hitos'] . ' hitos');
        }

        pj_notify($responsable, 'info', 'Nuevo proyecto asignado: «' . $nombre . '»',
            'Eres el responsable del proyecto de ' . $clienteNombre . '.',
            'router.php?view=proyectos_detalle&id=' . $id);

        $revNueva = is_string($proxRev);
    }

    // Revisión programada + evento en el calendario del core
    if (!empty($revNueva)) {
        $stR = $pdo->prepare('SELECT COUNT(*) FROM pj_revisiones WHERE proyecto_id = ? AND fecha = ? AND estado = ?');
        $stR->execute([$id, $proxRev, 'programada']);
        if ((int)$stR->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO pj_revisiones (proyecto_id, fecha, responsable_user_id, estado, created_at) VALUES (?,?,?,?,?)')
                ->execute([$id, $proxRev, $decisor ?: $responsable, 'programada', $now]);
            $revId = (int)$pdo->lastInsertId();
            pj_audit($id, 'pj_revisiones', $revId, 'crear', 'fecha', null, $proxRev);
            pj_core_event_create([
                'titulo'      => 'Revisión de estado · ' . $nombre,
                'inicio'      => $proxRev,
                'descripcion' => 'Revisión ' . (pj_cadencias()[$cadencia]['label'] ?? $cadencia) . ' del proyecto «' . $nombre . '» (' . $clienteNombre . ').',
                'user_id'     => $decisor ?: $responsable,
                'client_id'   => $clientId,
            ]);
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el proyecto: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: router.php?view=proyectos_detalle&id=' . $id . '&saved=1');
return;
