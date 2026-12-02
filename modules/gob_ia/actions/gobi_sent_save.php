<?php
/**
 * gobi_sent_save · Registro/edición manual de un sentimiento de cliente
 * (gob_sentimientos): texto, clasificación, tema y cliente opcional.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo    = $GLOBALS['pdo'];
$id     = (int)($_POST['id'] ?? 0);
$texto  = trim((string)($_POST['texto'] ?? ''));
$sent   = (string)($_POST['sentimiento'] ?? 'neutral');
$tema   = trim((string)($_POST['tema'] ?? '')) ?: null;
$cli    = (int)($_POST['client_id'] ?? 0) ?: null;
$origen = (string)($_POST['entity_type'] ?? 'encuesta');
$fecha  = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');

$errors = [];
if ($texto === '') $errors['texto'] = 'El texto de la valoración es obligatorio.';
if (!isset(gobi_sentimientos_cat()[$sent])) $errors['sentimiento'] = 'Clasificación no válida.';
if ($tema !== null && !isset(gobi_temas_sentimiento()[$tema])) $errors['tema'] = 'Tema no válido.';
if (!in_array($origen, ['encuesta', 'email', 'interaccion'], true)) $origen = 'encuesta';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $errors['fecha'] = 'Fecha no válida.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        if (!gob_fetch('gob_sentimientos', $id)) return ['ok' => false, 'msg' => 'El registro no existe.', 'type' => 'error'];
        $pdo->prepare('UPDATE gob_sentimientos SET entity_type = ?, client_id = ?, texto = ?, sentimiento = ?, tema = ?, fecha = ? WHERE id = ?')
            ->execute([$origen, $cli, $texto, $sent, $tema, $fecha, $id]);
        gob_audit('ia', 'gob_sentimientos', $id, 'editar', 'sentimiento', null, $sent);
    } else {
        $pdo->prepare('INSERT INTO gob_sentimientos (entity_type, client_id, texto, sentimiento, tema, fecha) VALUES (?,?,?,?,?,?)')
            ->execute([$origen, $cli, $texto, $sent, $tema, $fecha]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('ia', 'gob_sentimientos', $id, 'crear', null, null, $sent);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la valoración: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Valoración registrada como ' . $sent . '.', 'type' => 'success'];
