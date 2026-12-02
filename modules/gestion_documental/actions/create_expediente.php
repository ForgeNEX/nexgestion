<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$clientId    = gd_post_int('client_id');
$operacion   = strtoupper(gd_post_str('operacion_tipo', 'GENERAL'));
$opSize      = strtoupper(gd_post_str('operation_size', 'INDIVIDUAL'));
$currentPhase = strtoupper(gd_post_str('current_phase', 'APERTURA'));
if ($currentPhase === '') $currentPhase = 'APERTURA';
$ubicacion   = gd_post_str('asunto_ubicacion');
$localidad   = gd_post_str('asunto_localidad');
$valor       = gd_post_nullable_float('asunto_valor');
$respFirmas  = gd_post_int('responsable_firmas_user_id');
$respMkt     = gd_post_int('responsable_marketing_user_id');
$notas       = gd_post_str('notas');

if ($clientId <= 0)               return ['ok' => false, 'error' => 'Cliente obligatorio.'];
if (!gd_allowed_operacion($operacion)) return ['ok' => false, 'error' => 'Tipo de operación inválido.'];

// La fase inicial debe pertenecer al flujo del tipo elegido (o ser genérica);
// si no, se usa la primera fase del flujo para no dejar el expediente huérfano.
try {
    $stPh = $pdo->prepare("SELECT COUNT(*) FROM mod_gestdoc_phases WHERE operacion_tipo IN (?, 'ALL') AND slug = ?");
    $stPh->execute([$operacion, $currentPhase]);
    if ((int)$stPh->fetchColumn() === 0) {
        $stFirst = $pdo->prepare('SELECT slug FROM mod_gestdoc_phases WHERE operacion_tipo = ? ORDER BY orden ASC, id ASC LIMIT 1');
        $stFirst->execute([$operacion]);
        $first = $stFirst->fetchColumn();
        if ($first !== false) $currentPhase = (string)$first;
    }
} catch (Throwable $e) { /* tabla de fases no disponible: se mantiene la fase por defecto */ }

try {
    $stClient = $pdo->prepare('SELECT name FROM clients WHERE id = ?');
    $stClient->execute([$clientId]);
    $clientRow = $stClient->fetch(PDO::FETCH_ASSOC);
    if (!$clientRow) return ['ok' => false, 'error' => 'El cliente no existe.'];

    $titulo = $operacion . ' · ' . (string)$clientRow['name'];

    $pdo->beginTransaction();
    $stIns = $pdo->prepare("INSERT INTO mod_gestdoc_expedientes
        (client_id, titulo, operacion_tipo, operation_size, estado, current_phase,
         asunto_ubicacion, asunto_localidad, asunto_valor,
         notas, responsable_comercial_user_id, responsable_firmas_user_id, responsable_marketing_user_id, created_by)
        VALUES (?, ?, ?, ?, 'ACTIVO', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stIns->execute([
        $clientId, $titulo, $operacion, $opSize, $currentPhase,
        $ubicacion ?: null, $localidad ?: null, $valor,
        $notas ?: null,
        (int)($_SESSION['user_id'] ?? 0) ?: null,
        $respFirmas > 0 ? $respFirmas : null,
        $respMkt > 0 ? $respMkt : null,
        (int)($_SESSION['user_id'] ?? 0) ?: null,
    ]);
    $newId = (int)$pdo->lastInsertId();

    gd_assign_code_if_missing($pdo, $newId);
    gd_sync_template_items_from_action($pdo, $newId, $operacion);

    $pdo->prepare("INSERT INTO mod_gestdoc_phase_history (expediente_id, from_phase, to_phase, notas, changed_by_user_id) VALUES (?,?,?,?,?)")
        ->execute([$newId, null, $currentPhase, 'Apertura del expediente', (int)($_SESSION['user_id'] ?? 0) ?: null]);

    $pdo->commit();

    // ── Re-render: enviar al detalle del expediente recién creado ──
    // El router incluyó esta action en su propio scope, así que podemos
    // reescribir $view e $_GET['id'] para que renderice la ficha del
    // nuevo expediente como respuesta al POST. Además empujamos la URL
    // en el navegador con HX-Push-Url para mantener histórico/back coherentes.
    $view = 'gestdoc_expediente';
    $_GET['view'] = 'gestdoc_expediente';
    $_GET['id']   = (string)$newId;
    $_GET['tab']  = 'dashboard';
    if (!headers_sent()) {
        header('HX-Push-Url: router.php?view=gestdoc_expediente&id=' . $newId);
    }

    return ['ok' => true, 'message' => 'Expediente creado correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'error' => 'No se pudo crear el expediente: ' . $e->getMessage()];
}
