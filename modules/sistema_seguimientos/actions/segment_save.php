<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_followup.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Guarda un segmento. Acepta dos modos:
 *   1) filter_json (string JSON ya construido) — para uso programático.
 *   2) filtros sueltos (q, section, sector, sub, score, tag) — para guardado
 *      directo desde la barra de filtros de Prospectos.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$name = trim((string)gpc_post('name', ''));
if ($name === '') return ['ok' => false, 'error' => 'Pon un nombre al segmento.'];

$raw = trim((string)gpc_post('filter_json', ''));
if ($raw !== '') {
    if (json_decode($raw, true) === null) return ['ok' => false, 'error' => 'Filtro: JSON inválido.'];
    $filterJson = $raw;
} else {
    $filters = [
        'q'       => trim((string)gpc_post('q', '')),
        'section' => trim((string)gpc_post('section', '')),
        'sector'  => (int)gpc_post('sector', 0),
        'sub'     => (int)gpc_post('sub', 0),
        'score'   => trim((string)gpc_post('score', '')),
        'tag'     => (int)gpc_post('tag', 0),
    ];
    // Limpia vacíos
    $filters = array_filter($filters, fn($v) => $v !== '' && $v !== 0);
    if (!$filters) return ['ok' => false, 'error' => 'No hay filtros aplicados que guardar.'];
    $filterJson = json_encode($filters, JSON_UNESCAPED_UNICODE);
}

try {
    $pdo->prepare('INSERT INTO mod_gpc_segments (name, filter_json, description, created_by) VALUES (?,?,?,?)')
        ->execute([$name, $filterJson, trim((string)gpc_post('description', '')) ?: null, (int)($_SESSION['user_id'] ?? 0) ?: null]);
    return ['ok' => true, 'message' => 'Segmento «' . $name . '» guardado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar: ' . $e->getMessage()];
}
