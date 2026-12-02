<?php
// gestor_rrss · posts_import_csv — importación masiva de publicaciones desde CSV
// (separador ';', cabecera: texto;tipo;fecha_programada;plataformas;hashtags).
// dry_run=1 valida fila a fila y devuelve el resumen SIN insertar.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_posts', 'permission' => 'rrss_posts.crear', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
$marcaId = (int) $marca['id'];
$dryRun = !empty($_POST['dry_run']);

// ── Leer fichero ────────────────────────────────────────────────────────────
$tmp = $_FILES['file']['tmp_name'] ?? '';
if ($tmp === '' || !is_readable($tmp)) {
    return ['ok' => false, 'error' => 'No se recibió ningún fichero CSV. Selecciona uno y vuelve a intentarlo.'];
}
$raw = (string) file_get_contents($tmp);
if ($raw === '') { return ['ok' => false, 'error' => 'El fichero CSV está vacío.']; }
if (str_starts_with($raw, "\xEF\xBB\xBF")) { $raw = substr($raw, 3); }

// ── Cuentas conectadas de la marca por plataforma ───────────────────────────
$st = $pdo->prepare("SELECT id, plataforma FROM gr_cuentas WHERE marca_id = ? AND estado = 'conectada'");
$st->execute([$marcaId]);
$cuentasPorPlat = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $cuentasPorPlat[$c['plataforma']][] = (int) $c['id'];
}
$platsValidas = array_keys(gr_platforms());
$tiposValidos = ['imagen', 'video', 'carrusel', 'texto', 'story', 'reel'];

// ── Parseo y validación fila a fila ─────────────────────────────────────────
$lineas = preg_split('/\r\n|\r|\n/', $raw) ?: [];
$validas = [];
$errores = [];
$numLinea = 0;
foreach ($lineas as $linea) {
    $numLinea++;
    if (trim($linea) === '') { continue; }
    $celdas = str_getcsv($linea, ';');
    $texto = trim((string) ($celdas[0] ?? ''));
    // cabecera: primera línea con "texto" literal
    if ($numLinea === 1 && strtolower($texto) === 'texto') { continue; }
    $tipo = strtolower(trim((string) ($celdas[1] ?? '')));
    $fecha = trim((string) ($celdas[2] ?? ''));
    $platsRaw = trim((string) ($celdas[3] ?? ''));
    $tagsRaw = trim((string) ($celdas[4] ?? ''));

    $errsFila = [];
    if ($texto === '') { $errsFila[] = 'texto vacío'; }
    if ($tipo === '') { $tipo = 'texto'; }
    if (!in_array($tipo, $tiposValidos, true)) { $errsFila[] = 'tipo desconocido «' . $tipo . '»'; }

    $sched = null;
    if ($fecha !== '') {
        $ts = strtotime($fecha);
        if ($ts === false) {
            $errsFila[] = 'fecha inválida «' . $fecha . '»';
        } elseif ($ts <= time()) {
            $errsFila[] = 'la fecha programada debe ser futura';
        } else {
            $sched = date('Y-m-d H:i:s', $ts);
        }
    }

    $cuentaIds = [];
    if ($platsRaw !== '') {
        foreach (explode(',', $platsRaw) as $p) {
            $p = strtolower(trim($p));
            if ($p === '') { continue; }
            if (!in_array($p, $platsValidas, true)) {
                $errsFila[] = 'plataforma desconocida «' . $p . '»';
            } elseif (empty($cuentasPorPlat[$p])) {
                $errsFila[] = 'sin cuenta conectada de ' . $p . ' en la marca';
            } else {
                foreach ($cuentasPorPlat[$p] as $cid) { $cuentaIds[] = $cid; }
            }
        }
    }
    if ($sched !== null && $cuentaIds === [] && $errsFila === []) {
        $errsFila[] = 'un post programado necesita al menos una plataforma conectada';
    }

    $hashtags = [];
    if ($tagsRaw !== '') {
        foreach (preg_split('/[\s,]+/', $tagsRaw) ?: [] as $h) {
            $h = trim($h);
            if ($h === '') { continue; }
            $hashtags[] = str_starts_with($h, '#') ? $h : '#' . $h;
        }
    }

    if ($errsFila !== []) {
        $errores[] = 'L' . $numLinea . ': ' . implode(', ', $errsFila);
    } else {
        $validas[] = ['texto' => $texto, 'tipo' => $tipo, 'sched' => $sched,
                      'cuentas' => array_values(array_unique($cuentaIds)), 'hashtags' => $hashtags];
    }
}

$detalle = $errores !== [] ? ' Errores → ' . implode(' · ', array_slice($errores, 0, 8))
         . (count($errores) > 8 ? ' · (+' . (count($errores) - 8) . ' más)' : '') : '';

if ($dryRun) {
    return ['ok' => true,
            'message' => 'Validación (dry-run): ' . count($validas) . ' fila(s) válidas y '
                       . count($errores) . ' con errores. No se ha insertado nada.' . $detalle,
            'validas' => count($validas), 'errores' => $errores];
}

if ($validas === []) {
    return ['ok' => false, 'error' => 'Ninguna fila válida para importar.' . $detalle, 'errores' => $errores];
}

$insertados = 0;
foreach ($validas as $v) {
    $pdo->prepare("INSERT INTO gr_posts (marca_id, texto, tipo, hashtags_json, estado, origen, scheduled_at, created_by)
                   VALUES (?,?,?,?,?, 'csv', ?, ?)")
        ->execute([$marcaId, $v['texto'], $v['tipo'], gr_json_enc($v['hashtags']),
                   $v['sched'] !== null ? 'programado' : 'borrador', $v['sched'], gr_current_user_id()]);
    $postId = (int) $pdo->lastInsertId();
    foreach ($v['cuentas'] as $cid) {
        $pdo->prepare("INSERT INTO gr_post_destinos (post_id, cuenta_id, estado) VALUES (?, ?, 'pendiente')")
            ->execute([$postId, $cid]);
    }
    if ($v['sched'] !== null) {
        gr_evento($pdo, 'post.programado', $marcaId, 'Post importado por CSV y programado para ' . $v['sched'],
                  ['post_id' => $postId], null, 'post', $postId);
    }
    $insertados++;
}

return ['ok' => true,
        'message' => 'Importación completada: ' . $insertados . ' publicación(es) creadas'
                   . ($errores !== [] ? ' y ' . count($errores) . ' fila(s) descartadas.' . $detalle : '.'),
        'insertados' => $insertados, 'errores' => $errores];
