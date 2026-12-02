<?php
// action ana_export — exporta la analítica (Excel/CSV) o el informe imprimible (PDF).
// EMITE su propio cuerpo y termina: nunca devuelve array de flash.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_analitica', 'permission' => 'rrss_analitica.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/formats.php';
require_once dirname(__DIR__) . '/includes/analytics.php';
require_once dirname(__DIR__) . '/includes/export.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

$formato = (string) ($_GET['formato'] ?? 'csv');
if (in_array($formato, ['xls', 'excel'], true)) { $formato = 'xlsx'; }
if (!in_array($formato, ['csv', 'xlsx', 'pdf'], true)) { $formato = 'csv'; }
$modo = (string) ($_GET['modo'] ?? 'marca');
$per = gr_ana_periodo($_GET);
$sufijo = $per['desde'] . '_' . $per['hasta'];

try {
    if ($modo === 'agencia') {
        $ag = gr_ana_agencia($pdo, $per['desde'], $per['hasta']);
        $rows = [];
        foreach ($ag['clientes'] as $c) {
            foreach ($c['marcas'] as $m) {
                $rows[] = [
                    'cliente' => $c['nombre'], 'marca' => $m['nombre'],
                    'cuentas_conectadas' => $m['cuentas_ok'], 'cuentas_expiradas' => $m['cuentas_exp'],
                    'publicaciones' => $m['publicados'], 'con_incidencias' => $m['fallidos'],
                    'sin_responder' => $m['pendientes'], 'seguidores' => $m['followers'],
                    'engagement' => $m['engagement'],
                ];
            }
        }
        if ($formato === 'pdf') {
            $t = $ag['totales'];
            $html = '<h2>Resumen de la agencia · ' . s($per['label']) . '</h2><table><tr>'
                . '<th>Clientes</th><th>Marcas</th><th>Cuentas OK</th><th>Expiradas</th><th>Publicaciones</th><th>Sin responder</th></tr><tr>'
                . '<td>' . count($ag['clientes']) . '</td><td>' . (int) $t['marcas'] . '</td><td>' . (int) $t['cuentas_ok'] . '</td>'
                . '<td>' . (int) $t['cuentas_exp'] . '</td><td>' . (int) $t['publicados'] . '</td><td>' . (int) $t['pendientes'] . '</td></tr></table>';
            $html .= '<h2>Desglose por cliente</h2><table><tr><th>Cliente</th><th>Marca</th><th>Cuentas</th>'
                . '<th>Publicadas</th><th>Incidencias</th><th>Sin responder</th><th>Seguidores</th><th>Engagement</th></tr>';
            foreach ($rows as $r) {
                $html .= '<tr><td>' . s($r['cliente']) . '</td><td>' . s($r['marca']) . '</td><td>' . (int) $r['cuentas_conectadas']
                    . ($r['cuentas_expiradas'] ? ' (+' . (int) $r['cuentas_expiradas'] . ' expiradas)' : '') . '</td><td>'
                    . (int) $r['publicaciones'] . '</td><td>' . (int) $r['con_incidencias'] . '</td><td>' . (int) $r['sin_responder']
                    . '</td><td>' . gr_fmt_num($r['seguidores']) . '</td><td>' . gr_fmt_num($r['engagement']) . '</td></tr>';
            }
            $html .= '</table>';
            if ($ag['alertas']) {
                $html .= '<h2>Alertas</h2><table><tr><th>Cliente</th><th>Marca</th><th>Alerta</th></tr>';
                foreach ($ag['alertas'] as $al) {
                    $html .= '<tr><td>' . s($al['cliente']) . '</td><td>' . s($al['marca']) . '</td><td>' . s($al['detalle']) . '</td></tr>';
                }
                $html .= '</table>';
            }
            gr_pdf_shell('Informe de agencia · Redes Sociales', $html, null);
            return;
        }
        gr_export_emit('rrss_agencia_' . $sufijo, $rows, [
            'cliente' => 'Cliente', 'marca' => 'Marca', 'cuentas_conectadas' => 'Cuentas conectadas',
            'cuentas_expiradas' => 'Cuentas expiradas', 'publicaciones' => 'Publicaciones',
            'con_incidencias' => 'Con incidencias', 'sin_responder' => 'Sin responder',
            'seguidores' => 'Seguidores', 'engagement' => 'Engagement',
        ], $formato);
        return;
    }

    // ── Modo marca ──
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $plat = (string) ($_GET['plataforma'] ?? '');
    $ana = gr_ana_marca($pdo, (int) $marca['id'], $per['desde'], $per['hasta'], $plat ?: null);
    $k = $ana['kpis'];

    $rows = [];
    foreach ($ana['series']['followers'] as $fecha => $_) {
        $rows[] = [
            'fecha' => $fecha,
            'seguidores' => (int) ($ana['series']['followers'][$fecha] ?? 0),
            'alcance' => (int) ($ana['series']['alcance'][$fecha] ?? 0),
            'impresiones' => (int) ($ana['series']['impresiones'][$fecha] ?? 0),
            'engagement' => (int) ($ana['series']['engagement'][$fecha] ?? 0),
            'clics' => (int) ($ana['series']['clics'][$fecha] ?? 0),
        ];
    }

    if ($formato === 'pdf') {
        $html = '<h2>Resumen · ' . s($per['label']) . ' (' . s($per['desde']) . ' → ' . s($per['hasta']) . ')</h2>';
        $html .= '<table><tr><th>Seguidores</th><th>Variación</th><th>Alcance</th><th>Impresiones</th>'
            . '<th>Engagement</th><th>Tasa</th><th>Publicaciones</th><th>Tasa respuesta</th></tr><tr>'
            . '<td>' . gr_fmt_num($k['followers']) . '</td>'
            . '<td>' . ($k['followers_delta'] >= 0 ? '+' : '') . gr_fmt_num($k['followers_delta'])
            . ($k['followers_pct'] !== null ? ' (' . $k['followers_pct'] . '%)' : '') . '</td>'
            . '<td>' . gr_fmt_num($k['alcance']) . '</td><td>' . gr_fmt_num($k['impresiones']) . '</td>'
            . '<td>' . gr_fmt_num($k['engagement']) . '</td><td>' . $k['engagement_rate'] . '%</td>'
            . '<td>' . (int) $k['publicaciones'] . '</td><td>' . $k['tasa_respuesta'] . '%'
            . ($k['tiempo_respuesta_h'] !== null ? ' (' . $k['tiempo_respuesta_h'] . ' h)' : '') . '</td></tr></table>';

        if ($k['resenas_total'] > 0) {
            $html .= '<h2>Reseñas</h2><p>Media <strong>' . s((string) $k['resenas_media']) . ' ★</strong> sobre '
                . (int) $k['resenas_total'] . ' valoraciones.</p>';
        }

        $top = gr_ana_top_posts($pdo, (int) $marca['id'], $ana);
        if ($top) {
            $html .= '<h2>Publicaciones destacadas</h2><table><tr><th>Publicación</th><th>Tipo</th><th>Estado</th><th>Fecha</th><th>Engagement est.</th></tr>';
            foreach ($top as $p) {
                $html .= '<tr><td>' . s(mb_substr((string) $p['texto'], 0, 90)) . '</td><td>' . s((string) $p['tipo'])
                    . '</td><td>' . s((string) $p['estado']) . '</td><td>' . s(gr_fmt_fecha($p['published_at'] ?: $p['scheduled_at']))
                    . '</td><td>' . gr_fmt_num($p['engagement_est']) . '</td></tr>';
            }
            $html .= '</table>';
        }

        $html .= '<h2>Detalle diario</h2><table><tr><th>Fecha</th><th>Seguidores</th><th>Alcance</th>'
            . '<th>Impresiones</th><th>Engagement</th><th>Clics</th></tr>';
        foreach ($rows as $r) {
            $html .= '<tr><td>' . s($r['fecha']) . '</td><td>' . gr_fmt_num($r['seguidores']) . '</td><td>' . gr_fmt_num($r['alcance'])
                . '</td><td>' . gr_fmt_num($r['impresiones']) . '</td><td>' . gr_fmt_num($r['engagement'])
                . '</td><td>' . gr_fmt_num($r['clics']) . '</td></tr>';
        }
        $html .= '</table>';

        gr_pdf_shell('Informe de ' . (string) $marca['nombre'], $html, $marca);
        return;
    }

    gr_export_emit('rrss_' . preg_replace('/[^a-z0-9]+/', '_', mb_strtolower((string) $marca['nombre'])) . '_' . $sufijo,
        $rows, ['fecha' => 'Fecha', 'seguidores' => 'Seguidores', 'alcance' => 'Alcance',
                'impresiones' => 'Impresiones', 'engagement' => 'Engagement', 'clics' => 'Clics'], $formato);
    return;
} catch (Throwable $e) {
    error_log('[gestor_rrss ana_export] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar la exportación.'];
}
