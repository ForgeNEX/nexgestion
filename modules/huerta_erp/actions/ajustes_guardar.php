<?php
/** Ajustes técnicos · parámetros generales del módulo. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ajustes.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_ajustes.php';

return tec_aj_try(static function () use ($pdo): array {
    if (($_POST['_parametros'] ?? '') !== '1') {
        return ['ok' => false, 'error' => 'Envía el formulario de parámetros completo.'];
    }
    $n = tec_aj_parametros_guardar($pdo, $_POST);
    return ['ok' => true, 'message' => 'Parámetros guardados (' . $n . ').'];
});
