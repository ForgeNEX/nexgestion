<?php
// gestor_rrss · post_save — guarda el composer multi-red.
// submit_mode: borrador | programar | publicar | aprobar.
// Aislamiento: el post y TODAS las cuentas de destino se validan contra la
// marca activa. Antes de programar/publicar se hace dry-run de validación por
// cada plataforma destino (errors bloquean; warnings van en el message).
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_post_form', 'permission' => 'rrss_post_form.crear', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';
require_once __DIR__ . '/../includes/jobs.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
$marcaId = (int) $marca['id'];

// ── Entrada ─────────────────────────────────────────────────────────────────
$postId    = (int) ($_POST['id'] ?? 0);
$texto     = trim((string) ($_POST['texto'] ?? ''));
$link      = trim((string) ($_POST['link'] ?? ''));
$ubicacion = trim((string) ($_POST['ubicacion'] ?? ''));
$tipo      = (string) ($_POST['tipo'] ?? 'imagen');
$mode      = (string) ($_POST['submit_mode'] ?? 'borrador');
$hashtags  = gr_json_dec($_POST['hashtags_json'] ?? '[]');
$menciones = gr_json_dec($_POST['menciones_json'] ?? '[]');
$media     = gr_json_dec($_POST['media_json'] ?? '[]');
$adaptaciones = is_array($_POST['adaptaciones'] ?? null) ? $_POST['adaptaciones'] : [];
$cuentasIn = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['cuentas'] ?? [])))));

if (!in_array($tipo, ['imagen', 'video', 'carrusel', 'texto', 'story', 'reel'], true)) { $tipo = 'imagen'; }
if (!in_array($mode, ['borrador', 'programar', 'publicar', 'aprobar'], true)) { $mode = 'borrador'; }
// media saneada: solo entradas con url
$media = array_values(array_filter($media, static fn($m) => is_array($m) && !empty($m['url'])));
$media = array_map(static fn($m) => ['url' => (string) $m['url'], 'tipo' => (string) ($m['tipo'] ?? 'imagen')], $media);

if ($texto === '' && $media === []) {
    return ['ok' => false, 'error' => 'La publicación necesita al menos texto o una imagen/vídeo.'];
}

// ── Cuentas: deben pertenecer a la marca activa (rechaza ajenas) ────────────
$cuentas = [];
if ($cuentasIn !== []) {
    $ph = implode(',', array_fill(0, count($cuentasIn), '?'));
    $st = $pdo->prepare("SELECT * FROM gr_cuentas WHERE marca_id = ? AND id IN ($ph)");
    $st->execute(array_merge([$marcaId], $cuentasIn));
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) { $cuentas[(int) $c['id']] = $c; }
    if (count($cuentas) !== count($cuentasIn)) {
        return ['ok' => false, 'error' => 'Alguna cuenta seleccionada no pertenece a la marca activa.'];
    }
}
if (in_array($mode, ['programar', 'publicar'], true) && $cuentas === []) {
    return ['ok' => false, 'error' => 'Selecciona al menos una cuenta de destino para programar o publicar.'];
}

// ── Fecha de programación ───────────────────────────────────────────────────
$scheduledAt = null;
$schedRaw = trim((string) ($_POST['scheduled_at'] ?? ''));
if ($schedRaw !== '') {
    $ts = strtotime(str_replace('T', ' ', $schedRaw));
    if ($ts === false) { return ['ok' => false, 'error' => 'Fecha de programación no válida.']; }
    $scheduledAt = date('Y-m-d H:i:s', $ts);
}
if ($mode === 'programar') {
    if ($scheduledAt === null) { return ['ok' => false, 'error' => 'Indica fecha y hora para programar la publicación.']; }
    if (strtotime($scheduledAt) <= time()) {
        return ['ok' => false, 'error' => 'La fecha de programación debe ser futura (usa «Publicar ahora» si quieres publicar ya).'];
    }
}

// ── Dry-run por plataforma ANTES de programar/publicar ──────────────────────
$warnings = [];
if (in_array($mode, ['programar', 'publicar'], true)) {
    $plataformas = array_values(array_unique(array_map(static fn($c) => (string) $c['plataforma'], $cuentas)));
    $errores = [];
    foreach ($plataformas as $pl) {
        $adaptado = trim((string) ($adaptaciones[$pl] ?? ''));
        $payload = [
            'texto'    => $adaptado !== '' ? $adaptado : $texto,
            'hashtags' => $hashtags,
            'media'    => $media,
            'tipo'     => $tipo,
            'link'     => $link,
        ];
        $v = gr_api_validate($pdo, $pl, $payload);
        $plNombre = gr_platform($pl)['nombre'] ?? $pl;
        foreach ($v['errors'] as $e) { $errores[] = '[' . $plNombre . '] ' . $e; }
        foreach ($v['warnings'] as $w) { $warnings[] = '[' . $plNombre . '] ' . $w; }
    }
    if ($errores !== []) {
        return ['ok' => false,
                'error' => 'Validación bloqueada, no se ha publicado ni programado: ' . implode(' · ', $errores),
                'errors' => $errores, 'warnings' => $warnings];
    }
}

// ── Guardar gr_posts ────────────────────────────────────────────────────────
$estado = ['borrador' => 'borrador', 'programar' => 'programado',
           'publicar' => 'borrador', 'aprobar' => 'pendiente_aprobacion'][$mode];
$token = null;
if ($mode === 'aprobar') { $token = 'apr_' . gr_token(16); }

if ($postId > 0) {
    $st = $pdo->prepare('SELECT * FROM gr_posts WHERE id = ? AND marca_id = ?');
    $st->execute([$postId, $marcaId]);
    $existing = $st->fetch(PDO::FETCH_ASSOC);
    if (!$existing) { return ['ok' => false, 'error' => 'Publicación no encontrada en la marca activa.']; }
    if (!in_array($existing['estado'], ['borrador', 'programado', 'rechazado', 'pendiente_aprobacion'], true)) {
        return ['ok' => false, 'error' => 'Esta publicación ya no es editable (estado ' . $existing['estado'] . ').'];
    }
    $pdo->prepare('UPDATE gr_posts SET texto = ?, link = ?, ubicacion = ?, tipo = ?, media_json = ?,
                   hashtags_json = ?, menciones_json = ?, estado = ?, scheduled_at = ?,
                   aprobacion_token = COALESCE(?, aprobacion_token), updated_at = CURRENT_TIMESTAMP
                   WHERE id = ?')
        ->execute([$texto, $link ?: null, $ubicacion ?: null, $tipo, gr_json_enc($media),
                   gr_json_enc($hashtags), gr_json_enc($menciones), $estado, $scheduledAt, $token, $postId]);
} else {
    $pdo->prepare("INSERT INTO gr_posts (marca_id, texto, link, ubicacion, tipo, media_json, hashtags_json,
                    menciones_json, estado, origen, scheduled_at, aprobacion_token, created_by)
                   VALUES (?,?,?,?,?,?,?,?,?, 'manual', ?, ?, ?)")
        ->execute([$marcaId, $texto, $link ?: null, $ubicacion ?: null, $tipo, gr_json_enc($media),
                   gr_json_enc($hashtags), gr_json_enc($menciones), $estado, $scheduledAt, $token,
                   gr_current_user_id()]);
    $postId = (int) $pdo->lastInsertId();
}

// ── Reemplazar destinos (estado pendiente + texto adaptado por plataforma) ──
$pdo->prepare('DELETE FROM gr_post_destinos WHERE post_id = ?')->execute([$postId]);
foreach ($cuentas as $cid => $c) {
    $adaptado = trim((string) ($adaptaciones[$c['plataforma']] ?? ''));
    $pdo->prepare("INSERT INTO gr_post_destinos (post_id, cuenta_id, estado, texto_adaptado)
                   VALUES (?, ?, 'pendiente', ?)")
        ->execute([$postId, $cid, $adaptado !== '' ? $adaptado : null]);
}

$sufijoWarn = $warnings !== [] ? ' Avisos: ' . implode(' · ', $warnings) : '';

// ── Resultado según modo ────────────────────────────────────────────────────
if ($mode === 'programar') {
    gr_evento($pdo, 'post.programado', $marcaId, 'Publicación programada para ' . $scheduledAt,
              ['post_id' => $postId, 'scheduled_at' => $scheduledAt, 'texto' => $texto], null, 'post', $postId);
    return ['ok' => true, 'id' => $postId,
            'message' => 'Publicación #' . $postId . ' programada para ' . gr_fmt_fecha($scheduledAt)
                       . ' en ' . count($cuentas) . ' cuenta(s).' . $sufijoWarn];
}

if ($mode === 'publicar') {
    $st = $pdo->prepare('SELECT * FROM gr_posts WHERE id = ?');
    $st->execute([$postId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    $res = gr_publish_post($pdo, $row);
    $total = $res['ok'] + $res['fail'];
    $msg = 'Publicación #' . $postId . ': ' . $res['estado'] . ' (' . $res['ok'] . '/' . $total . ' cuentas publicadas'
         . ($res['fail'] > 0 ? ', ' . $res['fail'] . ' fallidas — puedes reintentar desde la lista).' : ').');
    return ['ok' => true, 'id' => $postId, 'estado' => $res['estado'], 'message' => $msg . $sufijoWarn];
}

if ($mode === 'aprobar') {
    $url = app_public_url('gestor-rrss/aprobar', ['token' => $token]);
    return ['ok' => true, 'id' => $postId, 'url' => $url,
            'message' => 'Publicación #' . $postId . ' enviada a aprobación. Enlace para el cliente: ' . $url . $sufijoWarn];
}

return ['ok' => true, 'id' => $postId,
        'message' => 'Borrador #' . $postId . ' guardado' . ($cuentas !== [] ? ' con ' . count($cuentas) . ' destino(s).' : '.') . $sufijoWarn];
