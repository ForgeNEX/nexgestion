<?php
/** Ajustes técnicos · probar la conexión API de una operadora (con los datos del formulario, sin guardar). */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ajustes.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_ajustes.php';

return tec_aj_try(static function () use ($pdo): array {
    if (!function_exists('tec_conector_probar') && is_file(dirname(__DIR__) . '/includes/tec_conectores.php')) {
        require_once dirname(__DIR__) . '/includes/tec_conectores.php';
    }
    if (!function_exists('tec_conector_probar')) {
        return ['ok' => false, 'error' => 'El conector de operadoras aún no está disponible en esta instalación.'];
    }
    $id = (int) ($_POST['id'] ?? 0);
    $op = tec_aj_operadora_desde_post($pdo, $_POST, $id);
    if ($id > 0) {
        $st = $pdo->prepare('SELECT * FROM tec_operadoras WHERE id = :id');
        $st->execute([':id' => $id]);
        $op = array_merge($st->fetch(PDO::FETCH_ASSOC) ?: [], $op);
    }
    $op['id'] = $id;
    if ((string) $op['conector'] !== 'api_rest') {
        return ['ok' => false, 'error' => 'Solo se prueba la conexión del conector «API REST».'];
    }
    $r = tec_conector_probar($pdo, $op, (string) ($_POST['fecha_prueba'] ?? ''));
    return ['ok' => (bool) ($r['ok'] ?? false), 'message' => (string) ($r['mensaje'] ?? ''), 'error' => (string) ($r['mensaje'] ?? 'Sin respuesta.'),
        'status' => (int) ($r['status'] ?? 0), 'registros' => (int) ($r['registros'] ?? 0), 'muestra' => $r['muestra'] ?? []];
});
