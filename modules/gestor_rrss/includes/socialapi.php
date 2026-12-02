<?php
// modules/gestor_rrss/includes/socialapi.php — Adaptador SocialAPI.AI.
//
// La conexión/credenciales las gestiona NEXGESTION (conector del core). Este
// módulo NUNCA pide ni muestra API keys: si el conector no está disponible
// (preview standalone) todo se SIMULA de forma determinista para poder probar
// la interfaz completa. El modelo de datos replica el de la API:
// Brand / Account / Post / Interaction / Capability, con claves brand-scoped
// (aislamiento por marca: toda llamada lleva la marca y solo opera sobre ella).

require_once __DIR__ . '/helpers.php';

/** ¿Hay conector real del core? */
function gr_api_available(): bool
{
    return function_exists('socialapi_request');
}

/**
 * Llamada genérica a la API. Con conector real delega; sin él, simula.
 * @return array{ok:bool,data:mixed,error:?string}
 */
function gr_api_call(PDO $pdo, string $method, string $path, array $data = []): array
{
    if (gr_api_available()) {
        try {
            $res = socialapi_request($method, $path, $data);
            return ['ok' => true, 'data' => $res, 'error' => null];
        } catch (Throwable $e) {
            return ['ok' => false, 'data' => null, 'error' => $e->getMessage()];
        }
    }
    return ['ok' => true, 'data' => gr_api_simulate($method, $path, $data), 'error' => null];
}

/** Simulación determinista (misma entrada → misma salida). */
function gr_api_simulate(string $method, string $path, array $data)
{
    mt_srand(crc32($method . '|' . $path . '|' . gr_json_enc($data)));
    return ['simulated' => true, 'path' => $path];
}

/** URL del flujo OAuth ya gestionado por la plataforma (simulada en preview). */
function gr_api_connect_url(PDO $pdo, array $marca, string $plataforma): string
{
    if (gr_api_available()) {
        $r = gr_api_call($pdo, 'POST', '/accounts/connect', [
            'brand_id' => $marca['api_brand_id'] ?? null, 'platform' => $plataforma,
        ]);
        if ($r['ok'] && !empty($r['data']['url'])) { return (string) $r['data']['url']; }
    }
    return '#gr-oauth-simulado-' . $plataforma;
}

/**
 * Publica un post en varias cuentas de SU marca.
 * En preview: éxito determinista ~90% por cuenta (para poder probar "parcial"
 * y "reintentar"): falla cuando crc32(post_id·cuenta_id) % 10 === 0, y siempre
 * falla en cuentas con estado 'expirada'.
 * @param array $post fila gr_posts
 * @param array $cuentas filas gr_cuentas (todas de la misma marca)
 * @return array<int,array{cuenta_id:int,ok:bool,api_id:?string,error:?string}>
 */
function gr_api_publish(PDO $pdo, array $post, array $cuentas): array
{
    $out = [];
    foreach ($cuentas as $c) {
        $cid = (int) $c['id'];
        if ((int) $c['marca_id'] !== (int) $post['marca_id']) {
            $out[] = ['cuenta_id' => $cid, 'ok' => false, 'api_id' => null,
                      'error' => 'Aislamiento: la cuenta no pertenece a la marca del post.'];
            continue;
        }
        if (($c['estado'] ?? '') === 'expirada') {
            $out[] = ['cuenta_id' => $cid, 'ok' => false, 'api_id' => null,
                      'error' => 'Token expirado: reconecta la cuenta.'];
            continue;
        }
        if (($c['estado'] ?? '') !== 'conectada') {
            $out[] = ['cuenta_id' => $cid, 'ok' => false, 'api_id' => null,
                      'error' => 'Cuenta no conectada.'];
            continue;
        }
        if (gr_api_available()) {
            $r = gr_api_call($pdo, 'POST', '/posts', [
                'account_id' => $c['api_account_id'], 'content' => $post['texto'],
                'media' => gr_json_dec($post['media_json'] ?? '[]'),
            ]);
            $out[] = ['cuenta_id' => $cid, 'ok' => $r['ok'],
                      'api_id' => $r['ok'] ? (string) ($r['data']['id'] ?? '') : null,
                      'error' => $r['error']];
            continue;
        }
        $fails = (crc32('pub' . (int) $post['id'] . '·' . $cid) % 10) === 0;
        $out[] = $fails
            ? ['cuenta_id' => $cid, 'ok' => false, 'api_id' => null,
               'error' => 'La plataforma rechazó la publicación (simulado). Reintenta.']
            : ['cuenta_id' => $cid, 'ok' => true,
               'api_id' => 'sim_' . $c['plataforma'] . '_' . dechex(crc32('id' . $post['id'] . $cid)), 'error' => null];
    }
    return $out;
}

/** Dry-run de validación: constraints de la plataforma (local + API si existe). */
function gr_api_validate(PDO $pdo, string $plataforma, array $payload): array
{
    $local = gr_validate_post($pdo, $plataforma, $payload);
    if (gr_api_available()) {
        $r = gr_api_call($pdo, 'POST', '/posts/validate', ['platform' => $plataforma] + $payload);
        if ($r['ok'] && is_array($r['data'])) {
            $local['errors'] = array_merge($local['errors'], (array) ($r['data']['errors'] ?? []));
            $local['warnings'] = array_merge($local['warnings'], (array) ($r['data']['warnings'] ?? []));
            $local['ok'] = $local['errors'] === [];
        }
    }
    return $local;
}

// ── Sincronización simulada (inbox + métricas) ──────────────────────────────

/**
 * Trae interacciones nuevas de la marca → gr_interacciones. Determinista por
 * (marca, día): re-ejecutar el mismo día no duplica (api_id estable + guard).
 * @return int nº de interacciones nuevas
 */
function gr_api_sync_inbox(PDO $pdo, int $marcaId): int
{
    $st = $pdo->prepare("SELECT * FROM gr_cuentas WHERE marca_id = ? AND estado = 'conectada'");
    $st->execute([$marcaId]);
    $cuentas = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$cuentas) { return 0; }

    $autores = ['maria.glez', 'pedro_ruiz', 'lolamartin', 'javi.serrano', 'carmen88', 'antonio_diaz', 'lucia.fdez', 'davidmoreno'];
    $plantillas = [
        ['comentario', '¡Me encanta! ¿Tenéis envío a toda España?', 'positivo', null],
        ['comentario', 'Qué buena pinta 😍', 'positivo', null],
        ['comentario', 'Llevo dos semanas esperando respuesta, muy mal servicio.', 'negativo', null],
        ['dm', 'Hola, ¿me podéis pasar precio y disponibilidad?', 'neutro', null],
        ['dm', '¿Hacéis descuento para grupos? Quiero reservar.', 'positivo', null],
        ['resena', 'Trato excelente y muy profesionales. Repetiré seguro.', 'positivo', 5],
        ['resena', 'Bien en general, aunque tuvimos que esperar bastante.', 'neutro', 3],
        ['resena', 'Mala experiencia, no lo recomiendo.', 'negativo', 1],
        ['mencion', 'Descubrimiento de la semana: no os lo perdáis 👏', 'positivo', null],
    ];
    $hoy = date('Y-m-d');
    $nuevos = 0;
    foreach ($cuentas as $c) {
        $caps = gr_json_dec($c['capacidades_json'] ?? '[]');
        mt_srand(crc32('inbox' . $marcaId . '·' . $c['id'] . '·' . $hoy));
        $n = mt_rand(0, 2);
        for ($i = 0; $i < $n; $i++) {
            $t = $plantillas[mt_rand(0, count($plantillas) - 1)];
            [$tipo, $texto, $sent, $rating] = $t;
            $capNeeded = ['comentario' => 'comments', 'dm' => 'dms', 'resena' => 'reviews', 'mencion' => 'mentions'][$tipo];
            if ($caps && !in_array($capNeeded, $caps, true)) { continue; }
            $apiId = 'sim_' . $c['plataforma'] . '_' . dechex(crc32($hoy . $c['id'] . $i . $tipo));
            $chk = $pdo->prepare('SELECT id FROM gr_interacciones WHERE api_id = ?');
            $chk->execute([$apiId]);
            if ($chk->fetchColumn()) { continue; }
            $pdo->prepare('INSERT INTO gr_interacciones
                    (marca_id, cuenta_id, plataforma, tipo, api_id, autor, texto, rating, sentimiento, estado)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'nueva\')')
                ->execute([$marcaId, (int) $c['id'], $c['plataforma'], $tipo, $apiId,
                           '@' . $autores[mt_rand(0, count($autores) - 1)], $texto, $rating, $sent]);
            $iid = (int) $pdo->lastInsertId();
            gr_evento($pdo, 'inbox.' . $tipo, $marcaId, 'Nueva interacción: ' . $tipo,
                      ['texto' => $texto, 'sentimiento' => $sent, 'rating' => $rating, 'interaccion_id' => $iid],
                      (int) $c['id'], 'interaccion', $iid);
            $nuevos++;
        }
    }
    return $nuevos;
}

/**
 * Métricas diarias por cuenta → gr_metricas (idempotente por UNIQUE cuenta+fecha).
 * Serie determinista con crecimiento suave.
 * @return int filas insertadas
 */
function gr_api_sync_metrics(PDO $pdo, int $marcaId, int $dias = 1): int
{
    $st = $pdo->prepare("SELECT * FROM gr_cuentas WHERE marca_id = ? AND estado <> 'desconectada'");
    $st->execute([$marcaId]);
    $cuentas = $st->fetchAll(PDO::FETCH_ASSOC);
    $ins = 0;
    foreach ($cuentas as $c) {
        $base = max(200, (int) $c['followers']);
        for ($d = $dias - 1; $d >= 0; $d--) {
            $fecha = date('Y-m-d', strtotime("-$d days"));
            mt_srand(crc32('met' . $c['id'] . '·' . $fecha));
            $offset = (int) round(($dias - 1 - $d) * $base * 0.002);
            $fol = $base - (int) round($dias * $base * 0.002) + $offset + mt_rand(-5, 8);
            $alc = (int) round($fol * (0.15 + mt_rand(0, 20) / 100));
            $imp = (int) round($alc * (1.2 + mt_rand(0, 60) / 100));
            $eng = (int) round($alc * (0.02 + mt_rand(0, 6) / 100));
            $cli = (int) round($eng * 0.3);
            try {
                $q = gr_is_mysql($pdo)
                    ? 'INSERT IGNORE INTO gr_metricas (cuenta_id, fecha, followers, alcance, impresiones, engagement, clics, publicaciones) VALUES (?,?,?,?,?,?,?,?)'
                    : 'INSERT OR IGNORE INTO gr_metricas (cuenta_id, fecha, followers, alcance, impresiones, engagement, clics, publicaciones) VALUES (?,?,?,?,?,?,?,?)';
                $ok = $pdo->prepare($q)->execute([(int) $c['id'], $fecha, max(0, $fol), $alc, $imp, $eng, $cli, mt_rand(0, 2)]);
                if ($ok) { $ins++; }
            } catch (Throwable $e) { /* duplicado */ }
        }
        // followers de la cuenta = último valor de la serie
        try {
            $last = $pdo->prepare('SELECT followers FROM gr_metricas WHERE cuenta_id = ? ORDER BY fecha DESC LIMIT 1');
            $last->execute([(int) $c['id']]);
            $f = $last->fetchColumn();
            if ($f !== false) {
                $pdo->prepare('UPDATE gr_cuentas SET followers = ? WHERE id = ?')->execute([(int) $f, (int) $c['id']]);
            }
        } catch (Throwable $e) { /* noop */ }
    }
    return $ins;
}

/**
 * Snapshot diario de competidores de la marca (determinista, idempotente).
 * @return int snapshots insertados
 */
function gr_api_sync_competitors(PDO $pdo, int $marcaId, int $dias = 1): int
{
    $st = $pdo->prepare('SELECT * FROM gr_competidores WHERE marca_id = ? AND activo = 1');
    $st->execute([$marcaId]);
    $ins = 0;
    $formatos = [['reels' => 60, 'carrusel' => 25, 'imagen' => 15], ['imagen' => 50, 'video' => 30, 'carrusel' => 20], ['video' => 70, 'imagen' => 30]];
    $tags = [['#ofertas', '#local', '#novedad'], ['#lifestyle', '#tips', '#promo'], ['#trend', '#comunidad', '#detrasdelascamaras']];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $comp) {
        $base = 500 + (crc32('cf' . $comp['id']) % 20000);
        for ($d = $dias - 1; $d >= 0; $d--) {
            $fecha = date('Y-m-d', strtotime("-$d days"));
            mt_srand(crc32('comp' . $comp['id'] . '·' . $fecha));
            $fol = $base + (int) round(($dias - 1 - $d) * $base * 0.003) + mt_rand(-10, 15);
            $i = crc32('f' . $comp['id']) % 3;
            try {
                $q = gr_is_mysql($pdo)
                    ? 'INSERT IGNORE INTO gr_comp_snapshots (competidor_id, fecha, followers, posts_semana, engagement_rate, formatos_json, hashtags_json, top_post_json) VALUES (?,?,?,?,?,?,?,?)'
                    : 'INSERT OR IGNORE INTO gr_comp_snapshots (competidor_id, fecha, followers, posts_semana, engagement_rate, formatos_json, hashtags_json, top_post_json) VALUES (?,?,?,?,?,?,?,?)';
                $ok = $pdo->prepare($q)->execute([
                    (int) $comp['id'], $fecha, $fol, mt_rand(2, 9), round(mt_rand(150, 650) / 100, 2),
                    gr_json_enc($formatos[$i]), gr_json_enc($tags[$i]),
                    gr_json_enc(['texto' => 'Su mejor post del día', 'likes' => mt_rand(50, 900)]),
                ]);
                if ($ok) { $ins++; }
            } catch (Throwable $e) { /* duplicado */ }
        }
    }
    return $ins;
}
