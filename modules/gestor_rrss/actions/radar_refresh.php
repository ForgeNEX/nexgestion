<?php
// action radar_refresh — ejecuta el análisis del radar de la marca activa:
// snapshots de competencia, tendencias y oportunidades (deterministas por
// marca+semana, idempotentes: no duplican lo ya detectado).
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_radar', 'permission' => 'rrss_radar.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/formats.php';
require_once dirname(__DIR__) . '/includes/socialapi.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $mid = (int) $marca['id'];
    $hoy = date('Y-m-d');
    $desde = date('Y-m-d', strtotime('-30 days'));
    $semana = date('o-W');

    // 1) Competencia: refrescar snapshots (idempotente por UNIQUE competidor+fecha)
    $snaps = gr_api_sync_competitors($pdo, $mid, 30);

    // 2) Tendencias: catálogo determinista por sector + palabras clave de la marca
    mt_srand(crc32('tend' . $mid . '·' . $semana));
    $sector = mb_strtolower((string) ($marca['sector'] ?? ''));
    $kws = gr_json_dec(gr_setting_get($pdo, 'radar_keywords_' . $mid, '') ?: ($marca['keywords_json'] ?? '[]'));
    $zona = gr_setting_get($pdo, 'radar_zona_' . $mid, (string) ($marca['zona'] ?? ''));

    $catalogo = [];
    foreach (array_slice($kws, 0, 4) as $kw) {
        $catalogo[] = ['tema', ucfirst((string) $kw), 'instagram'];
    }
    if ($zona !== '') {
        $catalogo[] = ['hashtag', '#' . preg_replace('/[^a-z0-9]/', '', mb_strtolower($zona)), 'instagram'];
    }
    $catalogo[] = ['formato', 'Vídeo corto vertical (Reels/Shorts)', 'instagram'];
    $catalogo[] = ['formato', 'Carrusel educativo "antes y después"', 'instagram'];
    $catalogo[] = ['sonido', 'Audio en tendencia de la semana', 'tiktok'];
    if ($sector !== '') { $catalogo[] = ['tema', 'Novedades del sector ' . $sector, 'linkedin']; }

    $nuevasTend = 0;
    $chkT = $pdo->prepare('SELECT id FROM gr_tendencias WHERE marca_id = ? AND nombre = ?');
    $insT = $pdo->prepare('INSERT INTO gr_tendencias (marca_id, tipo, nombre, plataforma, tendencia, viral, volumen, relevancia, fecha, fuente)
                           VALUES (?,?,?,?,?,?,?,?,?,\'radar\')');
    foreach ($catalogo as [$tipo, $nombre, $plat]) {
        $chkT->execute([$mid, $nombre]);
        if ($chkT->fetchColumn()) { continue; }
        $tendencia = ['subiendo', 'subiendo', 'estable', 'bajando'][mt_rand(0, 3)];
        $viral = ($tendencia === 'subiendo' && mt_rand(0, 2) === 0) ? 1 : 0;
        $insT->execute([$mid, $tipo, $nombre, $plat, $tendencia, $viral,
                        $tipo === 'formato' ? 0 : mt_rand(800, 15000), mt_rand(45, 95), $hoy]);
        $tid = (int) $pdo->lastInsertId();
        $nuevasTend++;
        if ($viral === 1) {
            // dispara la regla interna 'tendencia_viral' (borrador automático)
            gr_evento($pdo, 'radar.tendencia', $mid, 'Tendencia viral detectada: ' . $nombre,
                      ['viral' => 1, 'nombre' => $nombre, 'tipo' => $tipo, 'plataforma' => $plat],
                      null, 'tendencia', $tid);
        }
    }

    // 3) Oportunidades: gaps reales + tendencias en subida + estacional
    $nuevasOpp = 0;
    $chkO = $pdo->prepare('SELECT id FROM gr_oportunidades WHERE marca_id = ? AND titulo = ?');
    $insO = $pdo->prepare('INSERT INTO gr_oportunidades (marca_id, titulo, descripcion, tipo, origen, prioridad, estado, payload_json, fecha)
                           VALUES (?,?,?,?,?,?,\'nueva\',?,?)');
    $addOpp = static function (string $titulo, string $desc, string $origen, string $prioridad, array $payload = [])
              use ($chkO, $insO, $mid, $hoy, &$nuevasOpp): void {
        $chkO->execute([$mid, $titulo]);
        if ($chkO->fetchColumn()) { return; }  // ya existe (nueva, convertida o descartada)
        $insO->execute([$mid, $titulo, $desc, $origen, $origen, $prioridad, gr_json_enc($payload), $hoy]);
        $nuevasOpp++;
    };

    // 3a) Gaps de formato frente a la competencia
    $tq = $pdo->prepare("SELECT DISTINCT tipo FROM gr_posts WHERE marca_id = ? AND estado IN ('publicado','parcial') AND created_at >= ?");
    $tq->execute([$mid, $desde]);
    $misTipos = array_map('strval', $tq->fetchAll(PDO::FETCH_COLUMN));
    $cq = $pdo->prepare('SELECT c.nombre, s.formatos_json FROM gr_comp_snapshots s
                         JOIN gr_competidores c ON c.id = s.competidor_id
                         WHERE c.marca_id = ? AND s.fecha >= ? ORDER BY s.fecha DESC');
    $cq->execute([$mid, date('Y-m-d', strtotime('-7 days'))]);
    $vistos = [];
    foreach ($cq->fetchAll(PDO::FETCH_ASSOC) as $row) {
        foreach (gr_json_dec($row['formatos_json']) as $fmt => $pct) {
            $mio = ['reels' => 'reel', 'video' => 'video', 'carrusel' => 'carrusel', 'imagen' => 'imagen'][$fmt] ?? $fmt;
            if ((int) $pct < 20 || in_array($mio, $misTipos, true) || isset($vistos[$fmt])) { continue; }
            $vistos[$fmt] = true;
            $addOpp('Empieza a publicar en formato ' . $fmt,
                    'Tu competencia (' . $row['nombre'] . ') dedica el ' . (int) $pct . '% de su contenido a ' . $fmt
                    . ' y tú no has publicado ninguno en los últimos 30 días.',
                    'gap', 'alta', ['formato' => $fmt]);
        }
    }

    // 3b) Tendencias en subida sin explotar
    $sq = $pdo->prepare("SELECT * FROM gr_tendencias WHERE marca_id = ? AND tendencia = 'subiendo' ORDER BY relevancia DESC");
    $sq->execute([$mid]);
    foreach (array_slice($sq->fetchAll(PDO::FETCH_ASSOC), 0, 3) as $t) {
        $addOpp('Aprovecha «' . $t['nombre'] . '»',
                'Está en subida' . ((int) $t['viral'] === 1 ? ' y marcada como viral' : '')
                . ' con relevancia ' . (int) $t['relevancia'] . '/100 para tu marca. Publica antes de que se sature.',
                'tendencia', (int) $t['viral'] === 1 ? 'alta' : 'media',
                ['tendencia_id' => (int) $t['id'], 'plataforma' => $t['plataforma']]);
    }

    // 3c) Estacional del mes
    $mes = (int) date('n');
    $temas = [1 => 'Rebajas y propósitos de año nuevo', 2 => 'San Valentín', 3 => 'Primavera y Día del Padre',
              4 => 'Semana Santa', 5 => 'Día de la Madre', 6 => 'Inicio de verano', 7 => 'Rebajas de verano',
              8 => 'Cierre de verano', 9 => 'Vuelta a la rutina', 10 => 'Otoño y Halloween',
              11 => 'Black Friday', 12 => 'Navidad y fin de año'];
    if (isset($temas[$mes])) {
        $addOpp('Campaña de temporada: ' . $temas[$mes],
                'Es la temporada de «' . $temas[$mes] . '». Prepara contenido específico para tu sector'
                . ($marca['sector'] ? ' (' . $marca['sector'] . ')' : '') . ' con 2-3 semanas de antelación.',
                'estacional', 'media', ['mes' => $mes]);
    }

    gr_setting_set($pdo, 'radar_last_run_' . $mid, date('Y-m-d H:i:s'));

    return ['ok' => true,
            'message' => 'Análisis completado: ' . $snaps . ' registros de competencia, '
                       . $nuevasTend . ' tendencias nuevas y ' . $nuevasOpp . ' oportunidades nuevas.',
            'snapshots' => $snaps, 'tendencias' => $nuevasTend, 'oportunidades' => $nuevasOpp];
} catch (Throwable $e) {
    error_log('[gestor_rrss radar_refresh] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo completar el análisis.'];
}
