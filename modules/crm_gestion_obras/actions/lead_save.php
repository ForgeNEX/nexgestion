<?php
/**
 * CORECONS · D2 CRM — Alta/edición de LEAD (go_leads).
 * Validación: nombre + (teléfono o email). Al guardar (crear Y editar) reclasifica
 * con go_lead_score (score, clasificación caliente/templado/frío y prob. de cierre).
 * Retorno: array JSON {ok,errors?} — el modal de leads.php lo consume por fetch.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id       = (int)($_POST['id'] ?? 0);
$nombre   = trim((string)($_POST['nombre'] ?? ''));
$empresa  = trim((string)($_POST['empresa'] ?? '')) ?: null;
$telefono = trim((string)($_POST['telefono'] ?? '')) ?: null;
$email    = trim((string)($_POST['email'] ?? '')) ?: null;
$canal    = (string)($_POST['canal'] ?? 'manual');
$tipo     = (string)($_POST['tipo_proyecto'] ?? 'reforma_integral');
$zona     = trim((string)($_POST['zona'] ?? '')) ?: null;
$presu    = go_dec($_POST['presupuesto_estimado'] ?? null);
$estado   = (string)($_POST['estado'] ?? 'nuevo');
$agente   = (int)($_POST['agente_id'] ?? 0) ?: null;

$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre es obligatorio.';
if ($telefono === null && $email === null) {
    $errors['telefono'] = 'Indica al menos un teléfono o un email.';
    $errors['email']    = 'Indica al menos un teléfono o un email.';
}
if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'El email no es válido.';
if (!isset(go_canales_lead()[$canal]))  $canal  = 'manual';
if (!isset(go_tipos_obra()[$tipo]))     $tipo   = 'reforma_integral';
if (!isset(go_estados_lead()[$estado])) $estado = 'nuevo';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $old = go_fetch('go_leads', $id);
        if (!$old) return ['ok' => false, 'msg' => 'El lead no existe.', 'type' => 'error'];
        $pdo->prepare("UPDATE go_leads SET nombre=?, empresa=?, telefono=?, email=?, canal=?, tipo_proyecto=?, zona=?,
                              presupuesto_estimado=?, estado=?, agente_id=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
            ->execute([$nombre, $empresa, $telefono, $email, $canal, $tipo, $zona, $presu, $estado, $agente, $id]);
        go_audit('crm', 'go_leads', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO go_leads (nombre, empresa, telefono, email, canal, tipo_proyecto, zona, presupuesto_estimado, estado, agente_id)
                       VALUES (?,?,?,?,?,?,?,?,?,?)")
            ->execute([$nombre, $empresa, $telefono, $email, $canal, $tipo, $zona, $presu, $estado, $agente]);
        $id = (int)$pdo->lastInsertId();
        go_audit('crm', 'go_leads', $id, 'crear');
    }
    // Clasificación IA al guardar (regla D2): score + clasificación + probabilidad
    $sc = go_lead_score($pdo, go_fetch('go_leads', $id) ?? []);
    $pdo->prepare("UPDATE go_leads SET score=?, clasificacion=?, prob_cierre=? WHERE id=?")
        ->execute([$sc['score'], $sc['clasificacion'], $sc['prob'], $id]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el lead: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Lead guardado y clasificado (' . (go_clasificaciones_lead()[$sc['clasificacion']]['label'] ?? $sc['clasificacion']) . ', score ' . (int)$sc['score'] . ').', 'type' => 'success', 'id' => $id, 'score' => $sc];
