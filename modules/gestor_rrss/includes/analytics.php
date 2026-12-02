<?php
// modules/gestor_rrss/includes/analytics.php — cálculo de métricas compartido
// por la vista de analítica, ana_data y ana_export (una sola fuente de verdad).
// TODO el SQL es portable: los rangos se calculan en PHP y van como parámetros.

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/formats.php';

/** Resuelve el periodo pedido → ['desde'=>Y-m-d,'hasta'=>Y-m-d,'label'=>...]. */
function gr_ana_periodo(array $q): array
{
    $periodo = (string) ($q['periodo'] ?? '30d');
    $hasta = date('Y-m-d');
    $labels = ['hoy' => 'Hoy', '7d' => 'Últimos 7 días', '30d' => 'Últimos 30 días',
               '90d' => 'Últimos 90 días', 'anio' => 'Últimos 12 meses', 'rango' => 'Rango personalizado'];
    switch ($periodo) {
        case 'hoy':  $desde = $hasta; break;
        case '7d':   $desde = date('Y-m-d', strtotime('-6 days')); break;
        case '90d':  $desde = date('Y-m-d', strtotime('-89 days')); break;
        case 'anio': $desde = date('Y-m-d', strtotime('-364 days')); break;
        case 'rango':
            $desde = (string) ($q['desde'] ?? date('Y-m-d', strtotime('-29 days')));
            $hasta = (string) ($q['hasta'] ?? date('Y-m-d'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) { $desde = date('Y-m-d', strtotime('-29 days')); }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) { $hasta = date('Y-m-d'); }
            if ($desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }
            break;
        default:
            $periodo = '30d';
            $desde = date('Y-m-d', strtotime('-29 days'));
    }
    return ['periodo' => $periodo, 'desde' => $desde, 'hasta' => $hasta,
            'label' => $labels[$periodo] ?? 'Últimos 30 días'];
}

/** Agrupa una serie diaria [fecha=>valor] por dia|semana|mes (en PHP, portable). */
function gr_ana_agrupar(array $serie, string $gran, bool $ultimoValor = false): array
{
    if ($gran === 'dia') { return $serie; }
    $out = [];
    foreach ($serie as $fecha => $valor) {
        $ts = strtotime((string) $fecha);
        $clave = $gran === 'mes' ? date('Y-m', $ts) : date('o-\SW', $ts);
        if ($ultimoValor) { $out[$clave] = $valor; }        // stock (followers)
        else { $out[$clave] = ($out[$clave] ?? 0) + $valor; } // flujo (alcance…)
    }
    return $out;
}

/** Métricas agregadas de una marca en el periodo. */
function gr_ana_marca(PDO $pdo, int $marcaId, string $desde, string $hasta, ?string $plataforma = null): array
{
    $args = [$marcaId, $desde, $hasta];
    $filtro = '';
    if ($plataforma) { $filtro = ' AND c.plataforma = ?'; $args[] = $plataforma; }

    // Series diarias por fecha
    $st = $pdo->prepare("SELECT m.fecha,
                SUM(m.followers) AS followers, SUM(m.alcance) AS alcance,
                SUM(m.impresiones) AS impresiones, SUM(m.engagement) AS engagement, SUM(m.clics) AS clics
            FROM gr_metricas m JOIN gr_cuentas c ON c.id = m.cuenta_id
            WHERE c.marca_id = ? AND m.fecha >= ? AND m.fecha <= ?$filtro
            GROUP BY m.fecha ORDER BY m.fecha");
    $st->execute($args);
    $series = ['followers' => [], 'alcance' => [], 'impresiones' => [], 'engagement' => [], 'clics' => []];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        foreach ($series as $k => $_) { $series[$k][$r['fecha']] = (int) $r[$k]; }
    }

    $fol = $series['followers'];
    $folIni = $fol ? (int) reset($fol) : 0;
    $folFin = $fol ? (int) end($fol) : 0;
    $alcance = array_sum($series['alcance']);
    $engagement = array_sum($series['engagement']);

    // Por plataforma (para series comparadas)
    $st2 = $pdo->prepare("SELECT c.plataforma, m.fecha, SUM(m.followers) AS f, SUM(m.engagement) AS e
            FROM gr_metricas m JOIN gr_cuentas c ON c.id = m.cuenta_id
            WHERE c.marca_id = ? AND m.fecha >= ? AND m.fecha <= ?$filtro
            GROUP BY c.plataforma, m.fecha ORDER BY m.fecha");
    $st2->execute($args);
    $porPlat = [];
    foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $porPlat[$r['plataforma']]['followers'][$r['fecha']] = (int) $r['f'];
        $porPlat[$r['plataforma']]['engagement'][$r['fecha']] = (int) $r['e'];
    }

    // Publicaciones del periodo (por fecha efectiva)
    $hastaFin = $hasta . ' 23:59:59';
    $pq = $pdo->prepare("SELECT * FROM gr_posts WHERE marca_id = ?
            AND COALESCE(published_at, scheduled_at, created_at) >= ?
            AND COALESCE(published_at, scheduled_at, created_at) <= ? ORDER BY COALESCE(published_at, scheduled_at, created_at) DESC");
    $pq->execute([$marcaId, $desde, $hastaFin]);
    $posts = $pq->fetchAll(PDO::FETCH_ASSOC);
    $publicados = array_values(array_filter($posts, static fn($p) => in_array($p['estado'], ['publicado', 'parcial'], true)));
    $fallidos = array_values(array_filter($posts, static fn($p) => in_array($p['estado'], ['fallido', 'parcial'], true)));

    // Mix de formatos
    $mix = [];
    foreach ($publicados as $p) { $mix[$p['tipo']] = ($mix[$p['tipo']] ?? 0) + 1; }

    // Interacciones: tasa y tiempo de respuesta (calculado en PHP, portable)
    $iq = $pdo->prepare('SELECT tipo, estado, sentimiento, rating, created_at, respondido_at
                         FROM gr_interacciones WHERE marca_id = ? AND created_at >= ? AND created_at <= ?');
    $iq->execute([$marcaId, $desde, $hastaFin]);
    $inter = $iq->fetchAll(PDO::FETCH_ASSOC);
    $respondidas = 0;
    $sumaHoras = 0.0;
    $conTiempo = 0;
    $pendientes = 0;
    foreach ($inter as $i) {
        if ($i['estado'] === 'respondida') {
            $respondidas++;
            if (!empty($i['respondido_at'])) {
                $d = strtotime((string) $i['respondido_at']) - strtotime((string) $i['created_at']);
                if ($d >= 0) { $sumaHoras += $d / 3600; $conTiempo++; }
            }
        } elseif ($i['estado'] === 'nueva') { $pendientes++; }
    }

    // Reseñas (todas las de la marca, no solo del periodo, para la media global)
    $rq = $pdo->prepare("SELECT rating, texto, autor, created_at FROM gr_interacciones
                         WHERE marca_id = ? AND tipo = 'resena' AND rating IS NOT NULL ORDER BY created_at DESC");
    $rq->execute([$marcaId]);
    $resenas = $rq->fetchAll(PDO::FETCH_ASSOC);
    $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    $sumaR = 0;
    foreach ($resenas as $r) { $dist[(int) $r['rating']] = ($dist[(int) $r['rating']] ?? 0) + 1; $sumaR += (int) $r['rating']; }

    return [
        'series' => $series,
        'por_plataforma' => $porPlat,
        'kpis' => [
            'followers' => $folFin,
            'followers_delta' => $folFin - $folIni,
            'followers_pct' => $folIni > 0 ? round(($folFin - $folIni) / $folIni * 100, 1) : null,
            'alcance' => $alcance,
            'impresiones' => array_sum($series['impresiones']),
            'engagement' => $engagement,
            'engagement_rate' => $alcance > 0 ? round($engagement / $alcance * 100, 2) : 0.0,
            'clics' => array_sum($series['clics']),
            'publicaciones' => count($publicados),
            'fallidos' => count($fallidos),
            'interacciones' => count($inter),
            'pendientes' => $pendientes,
            'tasa_respuesta' => count($inter) > 0 ? round($respondidas / count($inter) * 100, 1) : 0.0,
            'tiempo_respuesta_h' => $conTiempo > 0 ? round($sumaHoras / $conTiempo, 1) : null,
            'resenas_total' => count($resenas),
            'resenas_media' => $resenas ? round($sumaR / count($resenas), 2) : null,
        ],
        'mix' => $mix,
        'posts' => $posts,
        'publicados' => $publicados,
        'resenas' => $resenas,
        'resenas_dist' => $dist,
    ];
}

/**
 * Reparte el engagement diario entre los posts publicados ese día para estimar
 * el rendimiento de cada publicación (no hay métricas por post en la API simulada).
 */
function gr_ana_top_posts(PDO $pdo, int $marcaId, array $ana, int $limite = 8): array
{
    $engPorDia = $ana['series']['engagement'] ?? [];
    $porDia = [];
    foreach ($ana['publicados'] as $p) {
        $f = substr((string) ($p['published_at'] ?: $p['scheduled_at'] ?: $p['created_at']), 0, 10);
        $porDia[$f][] = $p;
    }
    $out = [];
    foreach ($porDia as $fecha => $lista) {
        $total = (int) ($engPorDia[$fecha] ?? 0);
        $n = max(1, count($lista));
        foreach ($lista as $idx => $p) {
            // reparto determinista con ligera variación por post
            mt_srand(crc32('eng' . $p['id']));
            $peso = $total > 0 ? intdiv($total, $n) + mt_rand(-intdiv($total, $n * 4) ?: 0, intdiv($total, $n * 4) ?: 0)
                               : mt_rand(20, 400);
            $p['engagement_est'] = max(0, $peso);
            $out[] = $p;
        }
    }
    usort($out, static fn($a, $b) => $b['engagement_est'] <=> $a['engagement_est']);
    return array_slice($out, 0, $limite);
}

/** Plataformas de destino de un post (para pintar chips). */
function gr_ana_post_plataformas(PDO $pdo, int $postId): array
{
    $st = $pdo->prepare('SELECT DISTINCT c.plataforma FROM gr_post_destinos d
                         JOIN gr_cuentas c ON c.id = d.cuenta_id WHERE d.post_id = ?');
    $st->execute([$postId]);
    return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Vista de agencia: una fila por CLIENTE con sus marcas anidadas.
 * Nunca mezcla datos de clientes distintos.
 */
function gr_ana_agencia(PDO $pdo, string $desde, string $hasta): array
{
    $marcas = gr_user_brands($pdo);
    $hastaFin = $hasta . ' 23:59:59';
    $clientes = [];
    $totales = ['marcas' => 0, 'cuentas_ok' => 0, 'cuentas_exp' => 0, 'publicados' => 0,
                'fallidos' => 0, 'pendientes' => 0, 'followers' => 0, 'engagement' => 0];
    $alertas = [];
    $platCount = [];
    $engPorDia = [];

    foreach ($marcas as $m) {
        $mid = (int) $m['id'];
        $cq = $pdo->prepare('SELECT * FROM gr_cuentas WHERE marca_id = ?');
        $cq->execute([$mid]);
        $cuentas = $cq->fetchAll(PDO::FETCH_ASSOC);
        $ok = 0; $exp = 0;
        foreach ($cuentas as $c) {
            if ($c['estado'] === 'conectada') {
                $ok++;
                $platCount[$c['plataforma']] = ($platCount[$c['plataforma']] ?? 0) + 1;
            } elseif ($c['estado'] === 'expirada') {
                $exp++;
                $alertas[] = ['tipo' => 'token', 'cliente' => (string) ($m['cliente_nombre'] ?? '—'),
                              'marca' => (string) $m['nombre'], 'detalle' => 'Token expirado en ' . $c['plataforma'],
                              'plataforma' => (string) $c['plataforma']];
            }
        }

        $pq = $pdo->prepare("SELECT estado, COUNT(*) AS n FROM gr_posts WHERE marca_id = ?
                AND COALESCE(published_at, scheduled_at, created_at) >= ?
                AND COALESCE(published_at, scheduled_at, created_at) <= ? GROUP BY estado");
        $pq->execute([$mid, $desde, $hastaFin]);
        $porEstado = [];
        foreach ($pq->fetchAll(PDO::FETCH_ASSOC) as $r) { $porEstado[$r['estado']] = (int) $r['n']; }
        $pub = ($porEstado['publicado'] ?? 0) + ($porEstado['parcial'] ?? 0);
        $fal = ($porEstado['fallido'] ?? 0) + ($porEstado['parcial'] ?? 0);

        if ($fal > 0) {
            $fq = $pdo->prepare("SELECT id, texto, estado FROM gr_posts WHERE marca_id = ?
                    AND estado IN ('fallido','parcial')
                    AND COALESCE(published_at, scheduled_at, created_at) >= ? LIMIT 5");
            $fq->execute([$mid, $desde]);
            foreach ($fq->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $alertas[] = ['tipo' => 'post', 'cliente' => (string) ($m['cliente_nombre'] ?? '—'),
                              'marca' => (string) $m['nombre'],
                              'detalle' => 'Publicación ' . $f['estado'] . ': ' . mb_substr((string) $f['texto'], 0, 60),
                              'post_id' => (int) $f['id']];
            }
        }

        $iq = $pdo->prepare("SELECT COUNT(*) FROM gr_interacciones WHERE marca_id = ? AND estado = 'nueva'");
        $iq->execute([$mid]);
        $pend = (int) $iq->fetchColumn();

        $mq = $pdo->prepare('SELECT m.fecha, SUM(m.followers) AS f, SUM(m.engagement) AS e
                             FROM gr_metricas m JOIN gr_cuentas c ON c.id = m.cuenta_id
                             WHERE c.marca_id = ? AND m.fecha >= ? AND m.fecha <= ?
                             GROUP BY m.fecha ORDER BY m.fecha');
        $mq->execute([$mid, $desde, $hasta]);
        $folFin = 0; $eng = 0;
        foreach ($mq->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $folFin = (int) $r['f'];
            $eng += (int) $r['e'];
            $engPorDia[$r['fecha']] = ($engPorDia[$r['fecha']] ?? 0) + (int) $r['e'];
        }

        $fila = ['id' => $mid, 'nombre' => (string) $m['nombre'], 'color' => (string) $m['color_primario'],
                 'logo' => $m['logo_url'] ?? null, 'cuentas_ok' => $ok, 'cuentas_exp' => $exp,
                 'publicados' => $pub, 'fallidos' => $fal, 'pendientes' => $pend,
                 'followers' => $folFin, 'engagement' => $eng];

        $cid = (int) $m['client_id'];
        if (!isset($clientes[$cid])) {
            $clientes[$cid] = ['id' => $cid, 'nombre' => (string) ($m['cliente_nombre'] ?? 'Sin cliente'),
                               'marcas' => [], 'cuentas_ok' => 0, 'cuentas_exp' => 0, 'publicados' => 0,
                               'fallidos' => 0, 'pendientes' => 0, 'followers' => 0, 'engagement' => 0];
        }
        $clientes[$cid]['marcas'][] = $fila;
        foreach (['cuentas_ok', 'cuentas_exp', 'publicados', 'fallidos', 'pendientes', 'followers', 'engagement'] as $k) {
            $clientes[$cid][$k] += $fila[$k];
            $totales[$k] += $fila[$k];
        }
        $totales['marcas']++;
    }

    ksort($engPorDia);
    return ['clientes' => array_values($clientes), 'totales' => $totales,
            'alertas' => $alertas, 'plataformas' => $platCount, 'engagement_dia' => $engPorDia];
}
