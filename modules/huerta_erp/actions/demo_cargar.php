<?php
/** Ajustes técnicos · Demostración: carga los datos de demostración (todo registrado para borrarlo sin rastro). */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ajustes.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Sin conexión a la base de datos.'];
}
require_once dirname(__DIR__) . '/includes/hue_demo.php';
@set_time_limit(180);
return hue_demo_cargar($pdo);
