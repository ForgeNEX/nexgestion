<?php
/**
 * MOD-15 · INFORMES — registro de los 10 informes y sus constructores.
 * Cada informe devuelve ['kpis'=>[], 'header'=>[], 'rows'=>[], 'charts'=>[]]
 * y se comparte entre la vista (render en página) y rep_export (PDF/Excel).
 */
require_once __DIR__ . '/helpers.php';

function cs_reports(): array {
    return [
        'produccion_agente'   => ['title' => 'Producción por agente',   'icon' => 'user-check',    'desc' => 'Pólizas nuevas, prima, renovaciones y comisión por agente.'],
        'produccion_ramo'     => ['title' => 'Producción por ramo',     'icon' => 'shapes',        'desc' => 'Cartera y nueva producción por tipo de seguro.'],
        'produccion_compania' => ['title' => 'Producción por compañía', 'icon' => 'building-2',    'desc' => 'Volumen, prima y comisiones por aseguradora.'],
        'tasa_renovacion'     => ['title' => 'Tasa de renovación',      'icon' => 'refresh-ccw',   'desc' => '% renovado sobre vencimientos gestionados.'],
        'tasa_cancelacion'    => ['title' => 'Tasa de cancelación',     'icon' => 'shield-off',    'desc' => 'Bajas de cartera por periodo, ramo y agente.'],
        'evolucion_cartera'   => ['title' => 'Evolución de cartera',    'icon' => 'line-chart',    'desc' => 'Pólizas activas y prima por mes (24 meses).'],
        'siniestralidad'      => ['title' => 'Siniestralidad',          'icon' => 'triangle-alert','desc' => 'Siniestros por tipo/compañía, importes y tiempos.'],
        'comisiones'          => ['title' => 'Análisis de comisiones',  'icon' => 'euro',          'desc' => 'Comisión devengada vs pagada por agente y compañía.'],
        'pipeline'            => ['title' => 'Pipeline / Forecast',     'icon' => 'trending-up',   'desc' => 'Prospectos por etapa y previsión ponderada.'],
        'cumplimiento'        => ['title' => 'Cumplimiento (DGSFP)',    'icon' => 'scale',         'desc' => 'Documentación exigible pendiente o caducada y RGPD.'],
    ];
}

/** Rango del selector de periodo de informes: this_month|last_month|quarter|year|custom */
function cs_report_period(array $src): array {
    $p = (string)($src['periodo'] ?? 'year');
    switch ($p) {
        case 'this_month': return [date('Y-m-01'), date('Y-m-t'), 'Este mes'];
        case 'last_month': return [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month')), 'Mes pasado'];
        case 'quarter':
            $qStart = sprintf('%s-%02d-01', date('Y'), (int)(floor(((int)date('n') - 1) / 3) * 3 + 1));
            return [$qStart, date('Y-m-d'), 'Este trimestre'];
        case 'custom':
            $f = (string)($src['from'] ?? date('Y-01-01'));
            $t = (string)($src['to'] ?? date('Y-m-d'));
            return [$f, $t, 'Del ' . cs_date_es($f) . ' al ' . cs_date_es($t)];
        default: return [date('Y-01-01'), date('Y-12-31'), 'Este año'];
    }
}

function cs_report_build(PDO $pdo, string $key, string $from, string $to, array $src = []): array {
    switch ($key) {
        case 'produccion_agente': {
            require_once __DIR__ . '/mod_agentes.php';
            $rows = []; $chartCats = []; $chartPrima = []; $chartCom = [];
            foreach ($pdo->query('SELECT * FROM cs_agents WHERE deleted_at IS NULL ORDER BY first_name') as $a) {
                $id = (int)$a['id'];
                $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE agent_id = ? AND deleted_at IS NULL AND date(created_at) BETWEEN ? AND ?");
                $st->execute([$id, $from, $to]);
                [$n, $prima] = $st->fetch(PDO::FETCH_NUM);
                $st = $pdo->prepare("SELECT SUM(CASE WHEN status='renovado' THEN 1 ELSE 0 END), SUM(CASE WHEN status IN ('renovado','cancelado','no_renovado') THEN 1 ELSE 0 END) FROM cs_renovaciones WHERE agent_id = ? AND date(updated_at) BETWEEN ? AND ?");
                $st->execute([$id, $from, $to]);
                [$ren, $renT] = $st->fetch(PDO::FETCH_NUM);
                $st = $pdo->prepare("SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE agent_id = ? AND date(printf('%04d-%02d-01', period_year, period_month)) BETWEEN date(?,'start of month') AND ?");
                $st->execute([$id, $from, $to]);
                $com = (float)$st->fetchColumn();
                $name = cs_agent_name($a);
                $rows[] = [$name, (int)$n, cs_money((float)$prima), $renT > 0 ? round($ren / $renT * 100) . ' %' : '—', cs_money($com)];
                $chartCats[] = explode(' ', $name)[0]; $chartPrima[] = round((float)$prima, 2); $chartCom[] = round($com, 2);
            }
            return ['header' => ['Agente', 'Pólizas nuevas', 'Prima generada', 'Renovaciones', 'Comisión'],
                    'rows' => $rows,
                    'charts' => [['type' => 'bar', 'title' => 'Prima nueva vs comisión por agente',
                        'config' => ['chart' => ['type' => 'bar', 'height' => 260], 'series' => [['name' => 'Prima nueva €', 'data' => $chartPrima], ['name' => 'Comisión €', 'data' => $chartCom]], 'xaxis' => ['categories' => $chartCats], 'colors' => ['#6366f1', '#10b981']]]]];
        }
        case 'produccion_ramo': {
            $rows = []; $labels = []; $counts = [];
            $totActive = max(1, (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'")->fetchColumn());
            foreach (cs_insurance_types() as $k => $m) {
                $active = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa' AND insurance_type = " . $pdo->quote($k))->fetchColumn();
                $prima  = (float)$pdo->query("SELECT COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa' AND insurance_type = " . $pdo->quote($k))->fetchColumn();
                $st = $pdo->prepare("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND insurance_type = ? AND date(created_at) BETWEEN ? AND ?");
                $st->execute([$k, $from, $to]);
                $new = (int)$st->fetchColumn();
                if (!$active && !$new) continue;
                $rows[] = [$m['label'], $active, cs_money($prima), round($active / $totActive * 100, 1) . ' %', $new];
                $labels[] = $m['label']; $counts[] = $active;
            }
            return ['header' => ['Ramo', 'Pólizas activas', 'Prima cartera', '% cartera', 'Nueva producción'],
                    'rows' => $rows,
                    'charts' => [['type' => 'donut', 'title' => 'Distribución de cartera por ramo',
                        'config' => ['chart' => ['type' => 'donut', 'height' => 280], 'series' => $counts, 'labels' => $labels, 'legend' => ['position' => 'bottom']]]]];
        }
        case 'produccion_compania': {
            $rows = []; $cats = []; $primas = [];
            foreach ($pdo->query('SELECT * FROM cs_companies WHERE deleted_at IS NULL ORDER BY name') as $c) {
                $id = (int)$c['id'];
                $active = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa' AND company_id = {$id}")->fetchColumn();
                $prima  = (float)$pdo->query("SELECT COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa' AND company_id = {$id}")->fetchColumn();
                $com    = (float)$pdo->query("SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE company_id = {$id}")->fetchColumn();
                $sin    = (float)$pdo->query("SELECT COALESCE(SUM(settled_amount),0) FROM cs_siniestros s JOIN cs_polizas p ON p.id = s.policy_id WHERE p.company_id = {$id} AND s.deleted_at IS NULL")->fetchColumn();
                $loss   = $prima > 0 ? round($sin / $prima * 100, 1) . ' %' : '—';
                if (!$active) continue;
                $rows[] = [$c['name'], $active, cs_money($prima), cs_money($com), $loss];
                $cats[] = $c['short_name'] ?: $c['name']; $primas[] = round($prima, 2);
            }
            return ['header' => ['Compañía', 'Pólizas activas', 'Prima', 'Comisión acumulada', 'Ratio siniestralidad'],
                    'rows' => $rows,
                    'charts' => [['type' => 'bar', 'title' => 'Prima de cartera por compañía',
                        'config' => ['chart' => ['type' => 'bar', 'height' => 260], 'plotOptions' => ['bar' => ['horizontal' => true]], 'series' => [['name' => 'Prima €', 'data' => $primas]], 'xaxis' => ['categories' => $cats], 'colors' => ['#6366f1']]]]];
        }
        case 'tasa_renovacion': {
            $mode = (string)($src['by'] ?? 'agente');
            $rows = [];
            if ($mode === 'tipo') {
                $groups = $pdo->query("SELECT insurance_type_cache g, SUM(status='renovado') r, SUM(status IN ('cancelado','no_renovado')) c FROM cs_renovaciones WHERE date(updated_at) BETWEEN " . $pdo->quote($from) . ' AND ' . $pdo->quote($to) . ' GROUP BY 1')->fetchAll();
                foreach ($groups as $g) $rows[] = [cs_type_label($g['g']), (int)$g['r'], (int)$g['c'], ($g['r'] + $g['c']) > 0 ? round($g['r'] / ($g['r'] + $g['c']) * 100, 1) . ' %' : '—'];
                $header = ['Tipo', 'Renovadas', 'Perdidas', 'Tasa'];
            } else {
                foreach ($pdo->query('SELECT * FROM cs_agents WHERE deleted_at IS NULL') as $a) {
                    $st = $pdo->prepare("SELECT SUM(status='renovado'), SUM(status IN ('cancelado','no_renovado')) FROM cs_renovaciones WHERE agent_id = ? AND date(updated_at) BETWEEN ? AND ?");
                    $st->execute([(int)$a['id'], $from, $to]);
                    [$r, $c] = $st->fetch(PDO::FETCH_NUM);
                    $rows[] = [cs_agent_name($a), (int)$r, (int)$c, ($r + $c) > 0 ? round($r / ($r + $c) * 100, 1) . ' %' : '—'];
                }
                $header = ['Agente', 'Renovadas', 'Perdidas', 'Tasa'];
            }
            // tendencia 12 meses
            $cats = []; $vals = [];
            for ($i = 11; $i >= 0; $i--) {
                $m0 = date('Y-m-01', strtotime("-{$i} months"));
                $m1 = date('Y-m-t', strtotime($m0));
                $st = $pdo->prepare("SELECT SUM(status='renovado'), SUM(status IN ('cancelado','no_renovado')) FROM cs_renovaciones WHERE date(updated_at) BETWEEN ? AND ?");
                $st->execute([$m0, $m1]);
                [$r, $c] = $st->fetch(PDO::FETCH_NUM);
                $cats[] = date('m/y', strtotime($m0));
                $vals[] = ($r + $c) > 0 ? round($r / ($r + $c) * 100, 1) : null;
            }
            return ['header' => $header, 'rows' => $rows,
                    'charts' => [['type' => 'line', 'title' => 'Tasa de renovación · últimos 12 meses',
                        'config' => ['chart' => ['type' => 'line', 'height' => 240], 'series' => [['name' => 'Tasa %', 'data' => $vals]], 'xaxis' => ['categories' => $cats], 'stroke' => ['curve' => 'smooth'], 'colors' => ['#10b981']]]]];
        }
        case 'tasa_cancelacion': {
            $rows = [];
            $st = $pdo->prepare("SELECT insurance_type, COUNT(*) n, COALESCE(SUM(premium_annual),0) prima FROM cs_polizas WHERE deleted_at IS NULL AND status = 'cancelada' AND date(updated_at) BETWEEN ? AND ? GROUP BY insurance_type ORDER BY n DESC");
            $st->execute([$from, $to]);
            foreach ($st->fetchAll() as $r) $rows[] = [cs_type_label($r['insurance_type']), (int)$r['n'], cs_money($r['prima'])];
            $renCancel = $pdo->prepare("SELECT COUNT(*) FROM cs_renovaciones WHERE status IN ('cancelado','no_renovado') AND date(updated_at) BETWEEN ? AND ?");
            $renCancel->execute([$from, $to]);
            return ['header' => ['Ramo', 'Pólizas canceladas', 'Prima perdida'],
                    'rows' => $rows,
                    'kpis' => [[
                        'id' => 'informe_cancelacion_vencimientos_perdidos',
                        'label' => 'Vencimientos perdidos en el periodo',
                        'value' => (int)$renCancel->fetchColumn(),
                        'tone' => 'danger',
                    ]],
                    'charts' => []];
        }
        case 'evolucion_cartera': {
            $cats = []; $activas = []; $primas = []; $rows = [];
            for ($i = 23; $i >= 0; $i--) {
                $eom = date('Y-m-t', strtotime("-{$i} months"));
                $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE deleted_at IS NULL AND date(start_date) <= ? AND (end_date IS NULL OR date(end_date) >= ?) AND status NOT IN ('borrador')");
                $st->execute([$eom, $eom]);
                [$n, $p] = $st->fetch(PDO::FETCH_NUM);
                $cats[] = date('m/y', strtotime($eom));
                $activas[] = (int)$n; $primas[] = round((float)$p, 2);
                if ($i < 12) $rows[] = [date('m/Y', strtotime($eom)), (int)$n, cs_money((float)$p)];
            }
            return ['header' => ['Mes', 'Pólizas vigentes', 'Prima en cartera'], 'rows' => $rows,
                    'charts' => [['type' => 'line', 'title' => 'Pólizas vigentes · 24 meses',
                        'config' => ['chart' => ['type' => 'area', 'height' => 260], 'series' => [['name' => 'Pólizas', 'data' => $activas]], 'xaxis' => ['categories' => $cats], 'stroke' => ['curve' => 'smooth'], 'colors' => ['#6366f1'], 'dataLabels' => ['enabled' => false]]]]];
        }
        case 'siniestralidad': {
            $rows = [];
            $st = $pdo->prepare("SELECT type, COUNT(*) n, AVG(COALESCE(settled_amount, estimated_amount)) avg_amt,
                    AVG(CASE WHEN settled_at IS NOT NULL THEN " . cs_sql_days_diff($pdo, 'settled_at', 'report_date') . " END) avg_days,
                    COALESCE(SUM(settled_amount),0) settled, COALESCE(SUM(estimated_amount),0) estimated
                    FROM cs_siniestros WHERE deleted_at IS NULL AND date(report_date) BETWEEN ? AND ? GROUP BY type ORDER BY n DESC");
            $st->execute([$from, $to]);
            foreach ($st->fetchAll() as $r) {
                $rows[] = [cs_type_label($r['type']), (int)$r['n'], cs_money($r['avg_amt']),
                           $r['avg_days'] !== null ? round($r['avg_days']) . ' días' : '—',
                           cs_money($r['estimated']), cs_money($r['settled'])];
            }
            return ['header' => ['Tipo', 'Siniestros', 'Coste medio', 'T. medio resolución', 'Estimado', 'Liquidado'], 'rows' => $rows, 'charts' => []];
        }
        case 'comisiones': {
            $rows = []; $cats = []; $pend = []; $pag = [];
            foreach ($pdo->query('SELECT * FROM cs_agents WHERE deleted_at IS NULL') as $a) {
                $id = (int)$a['id'];
                $st = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='pendiente' THEN commission_amount END),0),
                        COALESCE(SUM(CASE WHEN status='pagada' THEN commission_amount END),0)
                        FROM cs_comisiones WHERE agent_id = ? AND date(printf('%04d-%02d-01', period_year, period_month)) BETWEEN date(?,'start of month') AND ?");
                $st->execute([$id, $from, $to]);
                [$p, $g] = $st->fetch(PDO::FETCH_NUM);
                $rows[] = [cs_agent_name($a), cs_money((float)$p), cs_money((float)$g), cs_money((float)$p + (float)$g)];
                $cats[] = explode(' ', cs_agent_name($a))[0]; $pend[] = round((float)$p, 2); $pag[] = round((float)$g, 2);
            }
            return ['header' => ['Agente', 'Pendiente', 'Pagada', 'Total'], 'rows' => $rows,
                    'charts' => [['type' => 'bar', 'title' => 'Comisión pendiente vs pagada',
                        'config' => ['chart' => ['type' => 'bar', 'stacked' => true, 'height' => 240], 'series' => [['name' => 'Pendiente', 'data' => $pend], ['name' => 'Pagada', 'data' => $pag]], 'xaxis' => ['categories' => $cats], 'colors' => ['#f97316', '#10b981']]]]];
        }
        case 'pipeline': {
            $rows = []; $labels = []; $vals = [];
            $forecast = 0.0;
            foreach (cs_prospect_stages() as $k => $m) {
                if (in_array($k, ['ganado', 'perdido'], true)) continue;
                $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(estimated_premium),0), COALESCE(SUM(estimated_premium * probability / 100.0),0) FROM cs_prospectos WHERE deleted_at IS NULL AND stage = ?");
                $st->execute([$k]);
                [$n, $v, $w] = $st->fetch(PDO::FETCH_NUM);
                $forecast += (float)$w;
                $rows[] = [$m['label'], (int)$n, cs_money((float)$v), $m['prob'] . ' %', cs_money((float)$w)];
                $labels[] = $m['label']; $vals[] = (int)$n;
            }
            $won  = (int)$pdo->query("SELECT COUNT(*) FROM cs_prospectos WHERE deleted_at IS NULL AND stage = 'ganado'")->fetchColumn();
            $lost = (int)$pdo->query("SELECT COUNT(*) FROM cs_prospectos WHERE deleted_at IS NULL AND stage = 'perdido'")->fetchColumn();
            return ['header' => ['Etapa', 'Leads', 'Valor estimado', 'Probabilidad', 'Forecast ponderado'], 'rows' => $rows,
                    'kpis' => [
                        [
                            'id' => 'informe_pipeline_forecast_ponderado',
                            'label' => 'Forecast total ponderado',
                            'value' => cs_money($forecast),
                            'tone' => 'neutral',
                        ],
                        [
                            'id' => 'informe_pipeline_tasa_cierre_historica',
                            'label' => 'Tasa de cierre histórica',
                            'value' => ($won + $lost) > 0 ? round($won / ($won + $lost) * 100) . ' %' : '—',
                            'tone' => 'neutral',
                        ],
                    ],
                    'charts' => [['type' => 'bar', 'title' => 'Embudo por etapa',
                        'config' => ['chart' => ['type' => 'bar', 'height' => 240], 'plotOptions' => ['bar' => ['horizontal' => true, 'distributed' => true]], 'series' => [['name' => 'Leads', 'data' => $vals]], 'xaxis' => ['categories' => $labels], 'legend' => ['show' => false]]]]];
        }
        case 'cumplimiento': {
            $rows = [];
            $st = $pdo->query("SELECT cd.*, c.gdpr_consent FROM cs_compliance_docs cd LEFT JOIN cs_clients c ON c.id = cd.client_id
                               WHERE cd.status IN ('pendiente','caducado') ORDER BY cd.status DESC, cd.expiry_date");
            foreach ($st->fetchAll() as $r) {
                $rows[] = [$r['client_name_cache'] ?: ('#' . $r['client_id']), cs_compliance_types()[$r['doc_type']] ?? $r['doc_type'],
                           cs_compliance_statuses()[$r['status']]['label'] ?? $r['status'], cs_date_es($r['expiry_date'])];
            }
            $sinRgpd = (int)$pdo->query('SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND gdpr_consent = 0')->fetchColumn();
            $cad30 = (int)$pdo->query("SELECT COUNT(*) FROM cs_compliance_docs WHERE expiry_date IS NOT NULL AND date(expiry_date) BETWEEN CURRENT_DATE AND '" . date('Y-m-d', strtotime('+30 days')) . "'")->fetchColumn();
            return ['header' => ['Cliente', 'Documento', 'Estado', 'Caducidad'], 'rows' => $rows,
                    'kpis' => [
                        [
                            'id' => 'informe_cumplimiento_clientes_sin_rgpd',
                            'label' => 'Clientes sin RGPD',
                            'value' => $sinRgpd,
                            'tone' => 'danger',
                        ],
                        [
                            'id' => 'informe_cumplimiento_docs_caducan_30_dias',
                            'label' => 'Docs. caducan en 30 días',
                            'value' => $cad30,
                            'tone' => 'warning',
                        ],
                    ], 'charts' => []];
        }
    }
    return ['header' => [], 'rows' => [], 'charts' => []];
}
