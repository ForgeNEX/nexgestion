<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.etiquetar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$etiquetaId = (int) ($_POST['etiqueta_id'] ?? 0);
$accion = trim((string) ($_POST['accion'] ?? ''));

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }
if ($etiquetaId <= 0) { return ['ok' => false, 'error' => 'Etiqueta no válida.']; }
if (!in_array($accion, ['add', 'remove'], true)) { return ['ok' => false, 'error' => 'Acción no válida.']; }

$stmtC = $pdo->prepare('SELECT id FROM wa_conversaciones WHERE id = :id');
$stmtC->execute(['id' => $conversacionId]);
if (!$stmtC->fetchColumn()) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$stmtE = $pdo->prepare('SELECT nombre FROM wa_etiquetas WHERE id = :id');
$stmtE->execute(['id' => $etiquetaId]);
$nombreEtq = $stmtE->fetchColumn();
if (!$nombreEtq) { return ['ok' => false, 'error' => 'La etiqueta no existe.']; }

if ($accion === 'add') {
    $stmtExist = $pdo->prepare('SELECT 1 FROM wa_conversacion_etiquetas WHERE conversacion_id = :c AND etiqueta_id = :e');
    $stmtExist->execute(['c' => $conversacionId, 'e' => $etiquetaId]);
    if (!$stmtExist->fetchColumn()) {
        $pdo->prepare('INSERT INTO wa_conversacion_etiquetas (conversacion_id, etiqueta_id) VALUES (:c, :e)')
            ->execute(['c' => $conversacionId, 'e' => $etiquetaId]);
        wa_system_message($pdo, $conversacionId, "Etiqueta '" . $nombreEtq . "' añadida");
    }
} else {
    $pdo->prepare('DELETE FROM wa_conversacion_etiquetas WHERE conversacion_id = :c AND etiqueta_id = :e')
        ->execute(['c' => $conversacionId, 'e' => $etiquetaId]);
    wa_system_message($pdo, $conversacionId, "Etiqueta '" . $nombreEtq . "' quitada");
}

return ['ok' => true, 'conversacion_id' => $conversacionId, 'etiqueta_id' => $etiquetaId, 'accion' => $accion];
