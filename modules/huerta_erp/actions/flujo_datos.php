<?php
/**
 * Grupo Huerta ERP · cifras vivas de la portada (GET JSON).
 * Devuelve ['ok'=>true,'data'=>[nodo => {v,l,v2?,l2?,tone?,p?}], 'hora'=>'HH:MM'].
 * Cada cifra se calcula en su propio try/catch (hue_fl_datos): una tabla aún no
 * instalada deja ese dato en «—» sin tumbar el resto.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_flujo.ver'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/hue_flujo.php';
try {
    $data = hue_fl_datos($pdo);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudieron calcular las cifras.'];
}
return ['ok' => true, 'data' => $data, 'hora' => substr(tec_now(), 11, 5), 'fecha' => tec_today()];
