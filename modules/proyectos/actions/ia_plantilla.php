<?php
/**
 * PROYECTOS · actions/ia_plantilla.php — Guarda un borrador de plan IA como
 * plantilla reutilizable (pj_plantillas, origen 'ia'). Toma el draft editado en
 * cliente (draft_json) si viene, o el guardado; lo remapea al formato canónico
 * de estructura (depende_de GLOBAL, sin fechas concretas). Devuelve {ok, msg}
 * en JSON para el fetch (pjPost), con enlace a la sección Plantillas. NUNCA
 * hace echo (el router lo emite).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_ia.crear', 'proyectos_ia.gestionar'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/ai.php';
$pdo = $GLOBALS['pdo'];

/** Remapea el draft (depende_de por iniciativa) al formato de plantilla (depende_de GLOBAL). */
if (!function_exists('pj_ia_draft_to_estructura')) {
    function pj_ia_draft_to_estructura(array $draft): array
    {
        $est = ['iniciativas' => [], 'hitos' => []];
        $base = 0;
        foreach ((array)($draft['iniciativas'] ?? []) as $ini) {
            $iniOut = ['nombre' => (string)($ini['nombre'] ?? ''), 'color' => (string)($ini['color'] ?? 'indigo'), 'listas' => []];
            $local = 0;
            foreach ((array)($ini['listas'] ?? []) as $lista) {
                $listaOut = ['nombre' => (string)($lista['nombre'] ?? 'Tareas'), 'tareas' => []];
                foreach ((array)($lista['tareas'] ?? []) as $t) {
                    if (!is_array($t)) continue;
                    $deps = [];
                    foreach ((array)($t['depende_de'] ?? []) as $d) { $deps[] = $base + (int)$d; }
                    $tOut = [
                        'titulo'        => (string)($t['titulo'] ?? ''),
                        'horas'         => (float)($t['horas'] ?? 0),
                        'offset_dias'   => max(0, (int)($t['offset_dias'] ?? 0)),
                        'duracion_dias' => max(1, (int)($t['duracion_dias'] ?? 1)),
                        'subtareas'     => array_values(array_filter(array_map(
                            fn($s) => is_array($s) ? (string)($s['titulo'] ?? '') : (string)$s,
                            (array)($t['subtareas'] ?? [])
                        ), fn($s) => $s !== '')),
                    ];
                    if ($deps) $tOut['depende_de'] = $deps;
                    $listaOut['tareas'][] = $tOut;
                    $local++;
                }
                $iniOut['listas'][] = $listaOut;
            }
            $base += $local;
            $est['iniciativas'][] = $iniOut;
        }
        foreach ((array)($draft['hitos'] ?? []) as $h) {
            if (!is_array($h)) continue;
            $nombre = (string)($h['nombre'] ?? '');
            if ($nombre === '') continue;
            $est['hitos'][] = [
                'nombre'      => $nombre,
                'tipo'        => in_array(($h['tipo'] ?? 'hito'), ['hito', 'entrega'], true) ? $h['tipo'] : 'hito',
                'offset_dias' => max(0, (int)($h['offset_dias'] ?? 0)),
            ];
        }
        return $est;
    }
}

$draftId = (int)($_POST['draft_id'] ?? 0);
$row = $draftId > 0 ? pj_fetch('pj_ia_drafts', $draftId) : null;

$draft = null;
$rawCliente = (string)($_POST['draft_json'] ?? '');
if ($rawCliente !== '') {
    $dec = json_decode($rawCliente, true);
    if (is_array($dec)) $draft = $dec;
}
if ($draft === null && $row) {
    $dec = json_decode((string)($row['draft'] ?? ''), true);
    if (is_array($dec)) $draft = $dec;
}
if (!is_array($draft) || !pj_ai_validar_estructura($draft)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El plan no es válido para guardarlo como plantilla.'];
}

$nombre = trim((string)($_POST['nombre'] ?? ''));
if ($nombre === '') $nombre = trim((string)($draft['titulo_sugerido'] ?? 'Plantilla generada por IA'));
if ($nombre === '') $nombre = 'Plantilla generada por IA';
if (mb_strlen($nombre) > 150) $nombre = mb_substr($nombre, 0, 150);

$tiposValidos = ['web', 'crm', 'automatizacion', 'ecommerce', 'app', 'marketing', 'general'];
$tipo = in_array(($draft['tipo'] ?? ''), $tiposValidos, true) ? (string)$draft['tipo'] : 'general';
$descripcion = trim((string)($draft['objetivo'] ?? '')) ?: null;

$estructura = pj_ia_draft_to_estructura($draft);
if (empty($estructura['iniciativas'])) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El plan no contiene iniciativas para guardar.'];
}
$now = date('Y-m-d H:i:s');

try {
    $pdo->prepare('INSERT INTO pj_plantillas (nombre, tipo, descripcion, estructura, origen, created_at, updated_at)
                   VALUES (?,?,?,?,?,?,?)')
        ->execute([$nombre, $tipo, $descripcion, json_encode($estructura, JSON_UNESCAPED_UNICODE), 'ia', $now, $now]);
    $plantillaId = (int)$pdo->lastInsertId();
    pj_audit(null, 'pj_plantillas', $plantillaId, 'crear', 'origen', null, 'ia');
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar la plantilla: ' . $e->getMessage()];
}

return [
    'ok'           => true,
    'plantilla_id' => $plantillaId,
    'msg'          => 'Plantilla «' . $nombre . '» guardada. Ya está disponible en la sección Plantillas.',
];
