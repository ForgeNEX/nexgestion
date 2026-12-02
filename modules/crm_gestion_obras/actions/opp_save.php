<?php
/**
 * CORECONS · D2 CRM — Alta/edición de OPORTUNIDAD del pipeline (go_oportunidades).
 * Valida nombre + etapa contra go_etapas_pipeline. Retorno array JSON para el
 * modal de pipeline.php (fetch con Accept: application/json).
 *
 * NOTA: todo el cuerpo va dentro de un try/catch(Throwable) para que CUALQUIER
 * error (incluidos los de parseo de $_POST o helpers, fuera del INSERT) devuelva
 * SIEMPRE JSON y nunca la página HTML 500 del core, mostrando además la causa
 * real en el toast.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../includes/helpers.php';

try {
    // El $pdo local puede no estar en scope si el core incluye la acción dentro
    // de una función; los helpers usan $GLOBALS['pdo'], así que aquí igual.
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    if (!$pdo instanceof PDO) return go_action_respond(['ok' => false, 'msg' => 'Sin conexión a la base de datos.', 'type' => 'error']);

    $id      = (int)($_POST['id'] ?? 0);
    $nombre  = trim((string)($_POST['nombre'] ?? ''));
    $cliente = (int)($_POST['client_id'] ?? 0) ?: null;
    $leadId  = (int)($_POST['lead_id'] ?? 0) ?: null;
    $tipo    = (string)($_POST['tipo_obra'] ?? 'reforma_integral');
    $importe = go_dec($_POST['importe_estimado'] ?? null) ?? 0.0;
    $etapa   = (string)($_POST['etapa'] ?? 'contacto');
    $prob    = go_dec($_POST['prob_cierre'] ?? null);
    $agente  = (int)($_POST['agente_id'] ?? 0) ?: null;

    $errors = [];
    if ($nombre === '') $errors['nombre'] = 'El nombre de la oportunidad es obligatorio.';
    if (!isset(go_tipos_obra()[$tipo])) $tipo = 'reforma_integral';
    if (!isset(go_etapas_pipeline()[$etapa])) $errors['etapa'] = 'Etapa no válida.';
    if ($prob !== null && ($prob < 0 || $prob > 100)) $errors['prob_cierre'] = 'La probabilidad debe estar entre 0 y 100.';
    if ($errors) {
        return go_action_respond(['ok' => false, 'errors' => $errors, 'old' => $_POST, 'msg' => 'Revisa los campos obligatorios.']);
    }

    if ($id > 0) {
        $old = go_fetch('go_oportunidades', $id);
        if (!$old) {
            return go_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);
        }
        // Si cambia la etapa desde el formulario, reinicia el contador de días en etapa
        $etapaDesde = ($old['etapa'] !== $etapa) ? date('Y-m-d H:i:s') : $old['etapa_desde'];
        $pdo->prepare("UPDATE go_oportunidades SET nombre=?, client_id=?, lead_id=?, tipo_obra=?, importe_estimado=?,
                              etapa=?, etapa_desde=?, prob_cierre=?, agente_id=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
            ->execute([$nombre, $cliente, $leadId, $tipo, $importe, $etapa, $etapaDesde, $prob ?? (float)$old['prob_cierre'], $agente, $id]);
        go_audit('crm', 'go_oportunidades', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO go_oportunidades (nombre, client_id, lead_id, tipo_obra, importe_estimado, etapa, etapa_desde, estado, prob_cierre, agente_id)
                       VALUES (?,?,?,?,?,?, " . go_sql_now($pdo) . ", 'abierta', ?, ?)")
            ->execute([$nombre, $cliente, $leadId, $tipo, $importe, $etapa, $prob ?? 0, $agente]);
        $id = (int)$pdo->lastInsertId();
        go_audit('crm', 'go_oportunidades', $id, 'crear');
    }
} catch (Throwable $e) {
    return go_action_respond(['ok' => false, 'msg' => 'Error al guardar la oportunidad: ' . $e->getMessage(), 'type' => 'error']);
}

return go_action_respond(['ok' => true, 'msg' => 'Oportunidad guardada.', 'type' => 'success', 'id' => $id]);
