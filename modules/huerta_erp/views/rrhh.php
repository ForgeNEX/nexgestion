<?php
/**
 * Grupo Huerta ERP · Administración › RRHH · Panel (vista `hue_rrhh`).
 *
 * Portada del panel de recursos_humanos al modelo del ERP (maestro = hue_trabajadores):
 *  - Panel: plantilla activa, altas/bajas del año, ausentes hoy (hue_ausencias + fichador del core),
 *    horas extra del mes (fichador), coste de personal (nóminas), alertas (contratos, prueba,
 *    documentos, PRL y EPI caducados o por caducar), cumpleaños y gráficas.
 *  - Plantilla y contratos: datos laborales ampliados (hue_rrhh_fichas) editables.
 *  - Documentos del trabajador (contrato, nómina, DNI, certificado, PRL, otros) con caducidad.
 *  - Evaluaciones de desempeño con objetivos.
 * Enlaza las pantallas del fork (trabajadores, ausencias, partes, coste/hora, PRL) y Nóminas.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/hue_admin.php';
hue_require('ver');
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
$flash = $module_action_result ?? null;

if (!hue_admin_schema_ready($pdo)) {
    echo '<div data-module-root="huerta_erp" class="p-6"><div class="bg-surface rounded-xl border border-secondary/10 p-6 text-center text-sm text-secondary">'
        . 'El esquema de Administración no está instalado. Reinstala o actualiza el módulo <strong>Grupo Huerta ERP</strong>.</div></div>';
    return;
}

$tabs = ['panel', 'plantilla', 'documentos', 'evaluaciones'];
$tab = (string) ($_GET['tab'] ?? 'panel');
if (!in_array($tab, $tabs, true)) {
    $tab = 'panel';
}
$gestionar = tec_puede('hue_rrhh.gestionar');
$hoy = tec_today();
$anio = substr($hoy, 0, 4);
$mes = substr($hoy, 0, 7);
$trabajadores = hue_admin_trabajadores($pdo);
$activos = array_filter($trabajadores, static fn($t) => $t['estado'] === 'activo');
$trabOpts = hue_admin_trabajadores_opciones($pdo);
$lineas = hue_admin_lineas();
$contratos = hue_admin_tipos_contrato();
$tiposDoc = hue_admin_tipos_documento();
$trabF = (int) ($_GET['trab'] ?? 0);
if (!isset($trabajadores[$trabF])) {
    $trabF = 0;
}
$url = static fn(array $p = []): string => hue_admin_url('hue_rrhh', $p);
$fecha = static fn(?string $d): string => $d ? tec_fecha_humana(substr($d, 0, 10)) : '—';
$fieldCls = s(ui_field_classes('text', 'sm'));
$selectCls = s(ui_field_classes('select', 'sm'));
$areaCls = s(ui_field_classes('textarea', 'sm'));

/** Tarjeta de sección con cabecera (patrón del kit del fork). */
$card = static function (string $icon, string $titulo, string $cuerpo, string $extra = ''): string {
    return '<div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">'
        . '<div class="flex items-center justify-between gap-2 px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30">'
        . '<p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="' . s($icon) . '" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>' . s($titulo) . '</p>'
        . $extra . '</div>' . $cuerpo . '</div>';
};
$vacio = static fn(string $msg, string $icon = 'check-circle'): string => '<div class="px-4 py-8 text-center text-[12px] text-secondary"><i data-lucide="' . s($icon) . '" class="w-5 h-5 mx-auto mb-1.5 text-tertiary"></i>' . s($msg) . '</div>';
$linkTrab = static function (int $tid, string $nombre): string {
    $u = hue_admin_url('hue_trabajador_detalle', ['id' => $tid]);
    return '<a href="' . s($u) . '" hx-get="' . s($u) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-medium text-primary hover:underline">' . s($nombre) . '</a>';
};
$toneNivel = ['danger' => 'danger', 'warning' => 'warning', 'info' => 'info'];

// Accesos a las pantallas del fork (rama Administración del organigrama)
$nav = hue_btn(hue_admin_url('hue_trabajadores'), 'users', 'Trabajadores', 'secondary')
    . hue_btn(hue_admin_url('hue_ausencias'), 'calendar-off', 'Ausencias', 'secondary')
    . hue_btn(hue_admin_url('hue_partes'), 'clipboard-list', 'Partes', 'secondary')
    . hue_btn(hue_admin_url('hue_costes_mo'), 'calculator', 'Coste/hora', 'secondary')
    . hue_btn(hue_admin_url('hue_prl'), 'hard-hat', 'PRL / EPI', 'secondary')
    . hue_btn(hue_admin_url('hue_nominas'), 'receipt-euro', 'Nóminas', 'primary');

$nDocs = (int) $pdo->query('SELECT COUNT(*) FROM hue_rrhh_documentos')->fetchColumn();
$nEvals = (int) $pdo->query('SELECT COUNT(*) FROM hue_evaluaciones')->fetchColumn();
$tabsHtml = hue_tabs([
    'panel' => ['label' => 'Panel', 'url' => $url(), 'icon' => 'layout-dashboard'],
    'plantilla' => ['label' => 'Plantilla y contratos', 'url' => $url(['tab' => 'plantilla']), 'icon' => 'id-card', 'count' => count($activos)],
    'documentos' => ['label' => 'Documentos', 'url' => $url(['tab' => 'documentos']), 'icon' => 'folder-open', 'count' => $nDocs],
    'evaluaciones' => ['label' => 'Evaluaciones', 'url' => $url(['tab' => 'evaluaciones']), 'icon' => 'star', 'count' => $nEvals],
], $tab);

$exportBtn = static function (string $tipo, string $label = 'Excel', array $extra = []) use ($url): string {
    $u = hue_admin_url('hue_rrhh', ['action' => 'rrhh_export', 'tipo' => $tipo, 'format' => 'xlsx'] + $extra);
    return '<a href="' . s($u) . '" hx-boost="false" target="_blank" rel="noopener" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>' . s($label) . '</a>';
};
?>
<div data-module-root="huerta_erp" id="hue-rrhh-root" x-data>
  <?= hue_flash_toast($flash) ?>
  <?= hue_page_header('users', 'RRHH · Panel', 'Administración · plantilla, contratos, ausencias, horas, PRL/EPI, documentos y evaluaciones', $nav) ?>
  <?= $tabsHtml ?>

<?php if ($tab === 'panel'):
    // ── KPIs ────────────────────────────────────────────────────────────────
    $altas = count(array_filter($trabajadores, static fn($t) => substr($t['fecha_alta'], 0, 4) === $anio));
    $bajas = count(array_filter($trabajadores, static fn($t) => substr($t['fecha_baja'], 0, 4) === $anio));
    $ausentes = hue_rrhh_ausentes($pdo, $hoy);
    $fichadorOn = tec_fichador_activo($pdo);
    $extraMin = array_sum(hue_rrhh_extra_minutos($pdo, $mes . '-01', $hoy));
    $ultPer = (string) ($pdo->query('SELECT MAX(periodo) FROM hue_nominas')->fetchColumn() ?: '');
    $costeUlt = 0;
    if ($ultPer !== '') {
        foreach (hue_nominas_coste($pdo, $ultPer, $ultPer) as $m) {
            $costeUlt += array_sum($m);
        }
    }
    $alertas = hue_rrhh_alertas($pdo);
    $nUrg = count(array_filter($alertas, static fn($a) => $a['nivel'] === 'danger'));
    echo hue_kpis([
        ['label' => 'Plantilla activa', 'value' => (string) count($activos), 'sub' => count($trabajadores) . ' fichas en total', 'url' => hue_admin_url('hue_trabajadores')],
        ['label' => 'Altas / bajas ' . $anio, 'value' => $altas . ' / ' . $bajas, 'sub' => 'según fecha de alta y de baja', 'url' => $url(['tab' => 'plantilla'])],
        ['label' => 'Ausentes hoy', 'value' => (string) count($ausentes), 'sub' => 'RRHH + fichador', 'url' => hue_admin_url('hue_ausencias')],
        ['label' => 'Horas extra ' . hue_admin_mes_label($mes), 'value' => $fichadorOn ? tec_fmt_num($extraMin / 60, 1) . ' h' : '—', 'sub' => $fichadorOn ? 'fichador del core' : 'fichador no activo'],
        ['label' => 'Coste de personal', 'value' => $ultPer !== '' ? tec_money($costeUlt) : '—', 'sub' => $ultPer !== '' ? 'nóminas de ' . hue_admin_mes_label($ultPer) : 'sin nóminas registradas', 'url' => hue_admin_url('hue_nominas')],
        ['label' => 'Alertas', 'value' => (string) count($alertas), 'sub' => $nUrg . ' vencidas', 'url' => $url(['tab' => 'plantilla'])],
    ]);

    // ── Alertas ─────────────────────────────────────────────────────────────
    $iconAl = ['contrato' => 'file-signature', 'prueba' => 'user-clock', 'documento' => 'file-warning', 'prl' => 'graduation-cap', 'epi' => 'hard-hat'];
    ob_start();
    if (!$alertas) {
        echo $vacio('Sin alertas: contratos, documentos, PRL y EPI al día.');
    } else {
        echo '<ul class="divide-y divide-secondary/5 max-h-[340px] overflow-y-auto">';
        foreach (array_slice($alertas, 0, 40) as $a) {
            $dest = in_array($a['tipo'], ['prl', 'epi'], true) ? hue_admin_url('hue_prl', ['trab' => $a['trabajador_id']])
                : ($a['tipo'] === 'documento' ? $url(['tab' => 'documentos', 'trab' => $a['trabajador_id']]) : $url(['tab' => 'plantilla']));
            echo '<li><a href="' . s($dest) . '" hx-get="' . s($dest) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex items-center gap-2.5 px-3.5 py-2 hover:bg-neutral/30">'
                . '<span class="' . s(ui_badge_classes($toneNivel[$a['nivel']] ?? 'neutral', 'soft', 'sm')) . ' inline-flex items-center justify-center w-7 h-7 shrink-0"><i data-lucide="' . s($iconAl[$a['tipo']] ?? 'bell') . '" class="w-3.5 h-3.5"></i></span>'
                . '<span class="min-w-0"><span class="block text-[12.5px] font-medium text-primary truncate">' . s($a['nombre']) . '</span>'
                . '<span class="block text-[11px] text-secondary truncate">' . s($a['texto']) . '</span></span></a></li>';
        }
        echo '</ul>';
    }
    $htmlAlertas = (string) ob_get_clean();

    // ── Ausentes hoy ────────────────────────────────────────────────────────
    ob_start();
    if (!$ausentes) {
        echo $vacio('Nadie ausente hoy.', 'user-check');
    } else {
        echo '<ul class="divide-y divide-secondary/5">';
        foreach ($ausentes as $a) {
            echo '<li class="flex items-center justify-between gap-2 px-3.5 py-2"><span class="flex items-center gap-2 min-w-0">' . hue_avatar($a['nombre']) . '<span class="text-[12.5px] truncate">' . $linkTrab($a['trabajador_id'], $a['nombre']) . '</span></span>'
                . '<span class="flex items-center gap-1.5 shrink-0">' . hue_admin_badge(hue_rrhh_tipo_ausencia_label($a['tipo']), $a['tipo'] === 'baja' || str_contains($a['tipo'], 'sick') ? 'danger' : 'info')
                . '<span class="text-[11px] text-secondary">hasta ' . s($fecha($a['hasta'])) . '</span>'
                . ($a['fuente'] === 'fichador' ? '<span class="text-[10px] text-tertiary">fichador</span>' : '') . '</span></li>';
        }
        echo '</ul>';
    }
    $htmlAusentes = (string) ob_get_clean();

    // ── Cumpleaños del mes ──────────────────────────────────────────────────
    $cumples = array_filter($activos, static fn($t) => $t['fecha_nacimiento'] !== '' && substr($t['fecha_nacimiento'], 5, 2) === substr($mes, 5, 2));
    uasort($cumples, static fn($a, $b) => strcmp(substr($a['fecha_nacimiento'], 8, 2), substr($b['fecha_nacimiento'], 8, 2)));
    ob_start();
    if (!$cumples) {
        echo $vacio('Ningún cumpleaños este mes.', 'cake');
    } else {
        echo '<ul class="divide-y divide-secondary/5">';
        foreach ($cumples as $t) {
            $dia = substr($t['fecha_nacimiento'], 8, 2);
            $esHoy = substr($t['fecha_nacimiento'], 5, 5) === substr($hoy, 5, 5);
            echo '<li class="flex items-center justify-between gap-2 px-3.5 py-2"><span class="flex items-center gap-2 min-w-0">' . hue_avatar($t['nombre']) . '<span class="text-[12.5px] truncate">' . $linkTrab($t['id'], $t['nombre']) . '</span></span>'
                . ($esHoy ? hue_admin_badge('¡Hoy!', 'success') : '<span class="text-[11.5px] text-secondary">día ' . s($dia) . '</span>') . '</li>';
        }
        echo '</ul>';
    }
    $htmlCumples = (string) ob_get_clean();

    // ── Contratos que vencen y periodos de prueba (60 días) ──────────────────
    $lim60 = date('Y-m-d', strtotime($hoy . ' +60 days'));
    $vencen = [];
    foreach ($activos as $t) {
        if ($t['fecha_fin_contrato'] !== '' && $t['fecha_fin_contrato'] <= $lim60) {
            $vencen[] = ['t' => $t, 'que' => 'Fin de contrato', 'fecha' => $t['fecha_fin_contrato']];
        }
        if ($t['fecha_fin_prueba'] !== '' && $t['fecha_fin_prueba'] >= $hoy && $t['fecha_fin_prueba'] <= $lim60) {
            $vencen[] = ['t' => $t, 'que' => 'Fin de periodo de prueba', 'fecha' => $t['fecha_fin_prueba']];
        }
    }
    usort($vencen, static fn($a, $b) => strcmp($a['fecha'], $b['fecha']));
    ob_start();
    if (!$vencen) {
        echo $vacio('Ningún contrato ni periodo de prueba vence en 60 días.', 'file-check');
    } else {
        echo '<table class="w-full text-[12.5px]"><tbody>';
        foreach ($vencen as $v) {
            echo '<tr class="border-b border-secondary/5"><td class="px-3.5 py-2">' . $linkTrab($v['t']['id'], $v['t']['nombre']) . '</td>'
                . '<td class="px-2 py-2 text-secondary">' . s($v['que']) . '<span class="block text-[11px] text-tertiary">' . s($contratos[$v['t']['tipo_contrato']]['label'] ?? '') . '</span></td>'
                . '<td class="px-3.5 py-2 text-right whitespace-nowrap">' . hue_countdown_chip($v['fecha']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    $htmlVencen = (string) ob_get_clean();

    // ── PRL / EPI por caducar ───────────────────────────────────────────────
    $prlCad = hue_rrhh_prl_caducidades($pdo, 30);
    ob_start();
    if (!$prlCad) {
        echo $vacio('Formación PRL y EPIs vigentes.', 'shield-check');
    } else {
        echo '<table class="w-full text-[12.5px]"><tbody>';
        foreach (array_slice($prlCad, 0, 25) as $r) {
            echo '<tr class="border-b border-secondary/5"><td class="px-3.5 py-2">' . ($r['trabajador_id'] > 0 ? $linkTrab($r['trabajador_id'], $r['nombre']) : s($r['nombre'])) . '</td>'
                . '<td class="px-2 py-2 text-secondary">' . hue_admin_badge($r['tipo'] === 'epi' ? 'EPI' : 'PRL', $r['tipo'] === 'epi' ? 'warning' : 'info') . ' ' . s($r['concepto']) . '</td>'
                . '<td class="px-3.5 py-2 text-right whitespace-nowrap">' . hue_countdown_chip($r['fecha']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    $htmlPrl = (string) ob_get_clean();

    // ── Gráficas ────────────────────────────────────────────────────────────
    $mesesG = hue_admin_meses(date('Y-m', strtotime($mes . '-01 -11 months')), $mes);
    $porLinea = hue_nominas_coste_lineas($pdo, $mesesG[0], $mes);
    $colLinea = ['fibra' => '#0ea5e9', 'reformas' => '#f59e0b', 'ambas' => '#8b5cf6', 'oficina' => '#64748b'];
    $seriesCoste = [];
    $coloresCoste = [];
    foreach ($lineas as $lk => $lv) {
        if (empty($porLinea[$lk])) {
            continue;
        }
        $seriesCoste[] = ['name' => $lv['label'], 'stack' => 'coste', 'data' => array_map(static fn($m) => round(($porLinea[$lk][$m] ?? 0) / 100, 2), $mesesG)];
        $coloresCoste[] = $colLinea[$lk];
    }
    $cfgCoste = ['chart' => ['type' => 'bar', 'height' => 260, 'stacked' => true, 'toolbar' => ['show' => false]], 'series' => $seriesCoste,
        'xaxis' => ['categories' => array_map(static fn($m) => hue_admin_mes_label($m), $mesesG)], 'colors' => $coloresCoste];
    $porLineaPlantilla = [];
    foreach ($activos as $t) {
        $porLineaPlantilla[$t['linea']] = ($porLineaPlantilla[$t['linea']] ?? 0) + 1;
    }
    $cfgPlantilla = ['chart' => ['type' => 'bar', 'height' => 260, 'toolbar' => ['show' => false]],
        'series' => [['name' => 'Trabajadores activos', 'data' => array_values(array_map(static fn($k) => $porLineaPlantilla[$k] ?? 0, array_keys($lineas)))]],
        'xaxis' => ['categories' => array_values(array_map(static fn($l) => $l['label'], $lineas))], 'colors' => ['#6366f1']];
    $horasMes = $fichadorOn ? hue_rrhh_horas_por_mes($pdo, date('Y-m-01', strtotime($mes . '-01 -5 months')), $hoy) : [];
    $cfgHoras = $horasMes ? ['chart' => ['type' => 'line', 'height' => 260, 'toolbar' => ['show' => false]],
        'series' => [['name' => 'Trabajadas (h)', 'data' => array_values(array_map(static fn($r) => round($r['worked'] / 60, 1), $horasMes))],
                     ['name' => 'Extra (h)', 'data' => array_values(array_map(static fn($r) => round($r['extra'] / 60, 1), $horasMes))]],
        'xaxis' => ['categories' => array_map(static fn($m) => hue_admin_mes_label($m), array_keys($horasMes))], 'colors' => ['#6366f1', '#f59e0b']] : null;
    $fichUrl = tec_fichador_url($pdo);
    ?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <div class="lg:col-span-2"><?= $card('bell-ring', 'Alertas de RRHH', $htmlAlertas, '<span class="text-[11px] text-secondary">' . count($alertas) . '</span>' . $exportBtn('alertas', 'Excel')) ?></div>
    <div class="space-y-4">
      <?= $card('calendar-off', 'Ausentes hoy', $htmlAusentes, '<span class="text-[11px] text-secondary">' . s($fecha($hoy)) . '</span>') ?>
      <?= $card('cake', 'Cumpleaños de ' . hue_admin_mes_label($mes, false), $htmlCumples) ?>
    </div>
  </div>
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <?= $card('file-clock', 'Contratos y periodos de prueba · 60 días', $htmlVencen) ?>
    <?= $card('shield-alert', 'PRL y EPI caducados o por caducar · 30 días', $htmlPrl, hue_btn(hue_admin_url('hue_prl'), 'arrow-right', 'Ver PRL', 'ghost')) ?>
  </div>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <div class="lg:col-span-2"><?= $card('receipt-euro', 'Coste de personal (nóminas) · 12 meses por línea',
        $seriesCoste ? '<div class="p-3"><div data-crm-chart="echarts" data-chart-config="' . s(json_encode($cfgCoste, JSON_UNESCAPED_UNICODE)) . '" style="min-height:260px"></div></div>'
                     : $vacio('Aún no hay nóminas registradas. Impórtalas desde Nóminas.', 'receipt-euro'),
        hue_btn(hue_admin_url('hue_nominas'), 'arrow-right', 'Nóminas', 'ghost')) ?></div>
    <?= $card('users', 'Plantilla activa por línea', '<div class="p-3"><div data-crm-chart="echarts" data-chart-config="' . s(json_encode($cfgPlantilla, JSON_UNESCAPED_UNICODE)) . '" style="min-height:260px"></div></div>') ?>
  </div>
  <?php if ($cfgHoras): ?>
  <div class="mb-4"><?= $card('alarm-clock', 'Horas trabajadas y extra · últimos 6 meses (fichador del core)',
      '<div class="p-3"><div data-crm-chart="echarts" data-chart-config="' . s(json_encode($cfgHoras, JSON_UNESCAPED_UNICODE)) . '" style="min-height:260px"></div></div>',
      hue_btn($fichUrl, 'arrow-right', 'Fichador', 'ghost')) ?></div>
  <?php elseif (!$fichadorOn): ?>
  <p class="text-[12px] text-secondary flex items-center gap-1.5 mb-4"><i data-lucide="info" class="w-3.5 h-3.5"></i>Activa el fichador del core para ver horas trabajadas, horas extra y ausencias fichadas.</p>
  <?php endif; ?>

<?php elseif ($tab === 'plantilla'):
    $lf = (string) ($_GET['linea'] ?? '');
    $ef = (string) ($_GET['estado'] ?? 'activo');
    $q = trim((string) ($_GET['q'] ?? ''));
    $docsPor = [];
    foreach ($pdo->query('SELECT trabajador_id, COUNT(*) AS n FROM hue_rrhh_documentos GROUP BY trabajador_id')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $docsPor[(int) $r['trabajador_id']] = (int) $r['n'];
    }
    $lista = array_filter($trabajadores, static function ($t) use ($lf, $ef, $q) {
        if ($lf !== '' && $t['linea'] !== $lf) {
            return false;
        }
        if ($ef !== '' && $t['estado'] !== $ef) {
            return false;
        }
        return $q === '' || str_contains(tec_norm($t['nombre'] . ' ' . $t['dni'] . ' ' . $t['puesto']), tec_norm($q));
    });
    $sinFicha = count(array_filter($activos, static fn($t) => $t['ficha'] === null));
    $temp = count(array_filter($activos, static fn($t) => in_array($t['tipo_contrato'], ['temporal', 'practicas', 'formacion'], true)));
    $vence30 = count(array_filter($activos, static fn($t) => $t['fecha_fin_contrato'] !== '' && $t['fecha_fin_contrato'] <= date('Y-m-d', strtotime($hoy . ' +30 days'))));
    echo hue_kpis([
        ['label' => 'Activos', 'value' => (string) count($activos)],
        ['label' => 'Contratos temporales', 'value' => (string) $temp, 'sub' => 'temporal, prácticas, formación'],
        ['label' => 'Vencen en 30 días', 'value' => (string) $vence30, 'sub' => 'o ya vencidos'],
        ['label' => 'Sin datos laborales', 'value' => (string) $sinFicha, 'sub' => 'completa DNI y contrato'],
    ]);
    ?>
  <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change, input changed delay:400ms from:find input[name=q]" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="hue_rrhh"><input type="hidden" name="tab" value="plantilla">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar nombre, DNI o puesto…" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> min-w-[260px]">
    <select name="linea" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Todas las líneas</option>
      <?php foreach ($lineas as $k => $l): ?><option value="<?= s($k) ?>" <?= $lf === $k ? 'selected' : '' ?>><?= s($l['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="estado" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_trabajador() as $k => $e): ?><option value="<?= s($k) ?>" <?= $ef === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?>
    </select>
    <span class="ml-auto"><?= $exportBtn('plantilla', 'Exportar plantilla') ?></span>
  </form>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th_plain('Trabajador') ?><?= hue_th_plain('DNI/NIE') ?><?= hue_th_plain('Línea') ?><?= hue_th_plain('Contrato') ?><?= hue_th_plain('Alta') ?>
        <?= hue_th_plain('Fin contrato') ?><?= hue_th_plain('Fin prueba') ?><?= hue_th_plain('Nacimiento') ?><?= hue_th_plain('Docs', 'right') ?><?= hue_th_plain('', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$lista) echo hue_empty(10, 'No hay trabajadores con estos filtros. Dalos de alta en Trabajadores.', 'users'); ?>
        <?php foreach ($lista as $t):
            $json = s(json_encode(['trabajador_id' => $t['id'], 'nombre' => $t['nombre'], 'dni' => $t['dni'], 'num_ss' => $t['num_ss'], 'fecha_nacimiento' => $t['fecha_nacimiento'],
                'puesto' => (string) ($t['ficha']['puesto'] ?? ''), 'linea' => (string) ($t['ficha']['linea'] ?? ''), 'tipo_contrato' => $t['tipo_contrato'] ?: 'indefinido',
                'jornada' => $t['jornada'] ?: 'completa', 'fecha_fin_contrato' => $t['fecha_fin_contrato'], 'fecha_fin_prueba' => $t['fecha_fin_prueba'],
                'fecha_baja' => (string) ($t['ficha']['fecha_baja'] ?? ''), 'motivo_baja' => $t['motivo_baja'], 'notas' => (string) ($t['ficha']['notas'] ?? ''),
                'es_tecnico' => $t['tecnico_id'] > 0], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-2"><div class="flex items-center gap-2"><?= hue_avatar($t['nombre']) ?><div class="min-w-0"><?= $linkTrab($t['id'], $t['nombre']) ?>
            <span class="block text-[11px] text-secondary"><?= s($t['puesto'] ?: '—') ?><?= $t['tecnico_id'] ? ' · técnico' : '' ?><?= $t['estado'] !== 'activo' ? ' · ' . s(hue_estados_trabajador()[$t['estado']]['label'] ?? $t['estado']) : '' ?></span></div></div></td>
          <td class="px-3 py-2 text-[12px] font-mono"><?= s($t['dni'] ?: '—') ?></td>
          <td class="px-3 py-2"><?= hue_badge($lineas, $t['linea']) ?></td>
          <td class="px-3 py-2"><?= $t['tipo_contrato'] !== '' ? hue_badge($contratos, $t['tipo_contrato']) : '<span class="text-[11.5px] text-tertiary">Sin datos</span>' ?>
            <?= $t['jornada'] === 'parcial' ? '<span class="block text-[11px] text-secondary">Parcial</span>' : '' ?></td>
          <td class="px-3 py-2 text-[12px] whitespace-nowrap"><?= s($fecha($t['fecha_alta'])) ?></td>
          <td class="px-3 py-2"><?= $t['fecha_fin_contrato'] !== '' ? hue_countdown_chip($t['fecha_fin_contrato']) : '<span class="text-[11.5px] text-tertiary">—</span>' ?></td>
          <td class="px-3 py-2"><?= $t['fecha_fin_prueba'] !== '' && $t['fecha_fin_prueba'] >= $hoy ? hue_countdown_chip($t['fecha_fin_prueba']) : '<span class="text-[11.5px] text-tertiary">' . s($t['fecha_fin_prueba'] !== '' ? 'Superado' : '—') . '</span>' ?></td>
          <td class="px-3 py-2 text-[12px] whitespace-nowrap"><?= s($fecha($t['fecha_nacimiento'])) ?></td>
          <td class="px-3 py-2 text-right"><?php $nd = $docsPor[$t['id']] ?? 0; $du = $url(['tab' => 'documentos', 'trab' => $t['id']]); ?>
            <a href="<?= s($du) ?>" hx-get="<?= s($du) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[12px] hover:underline <?= $nd ? 'text-primary' : 'text-tertiary' ?>"><?= $nd ?></a></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($gestionar): ?><button type="button" aria-label="Editar datos laborales" aria-haspopup="dialog" aria-controls="hue-ficha-modal" onclick='hueRrhhFicha(<?= $json ?>)' class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <p class="text-[11.5px] text-secondary flex items-center gap-1.5 mb-4"><i data-lucide="info" class="w-3.5 h-3.5"></i>Nombre, categoría, coste/hora y estado se editan en la ficha del trabajador. Aquí se completan los datos laborales (DNI, contrato, prueba, nacimiento). La línea de los técnicos la marca su ficha de técnico.</p>

  <div id="hue-ficha-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="hue-ficha-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-ficha-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-ficha-form" class="core-pines-modal__form" data-hue-rrhh-form="ficha_guardar">
        <input type="hidden" name="trabajador_id">
        <header class="core-pines-modal__header">
          <h3 id="hue-ficha-title" class="core-pines-modal__title">Datos laborales</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-3 gap-3">
          <div><?= hue_label('DNI / NIE') ?><input name="dni" class="<?= $fieldCls ?>" autocomplete="off"><p data-err="dni" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Nº Seguridad Social') ?><input name="num_ss" class="<?= $fieldCls ?>" autocomplete="off"></div>
          <div><?= hue_label('Fecha de nacimiento') ?><input type="date" name="fecha_nacimiento" class="<?= $fieldCls ?>"><p data-err="fecha_nacimiento" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Puesto') ?><input name="puesto" class="<?= $fieldCls ?>" placeholder="Técnico FTTH, administrativa…"></div>
          <div data-hue-linea><?= hue_label('Línea (no técnicos)') ?><select name="linea" class="<?= $selectCls ?>"><option value="">Oficina (defecto)</option><?php foreach ($lineas as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= hue_label('Jornada') ?><select name="jornada" class="<?= $selectCls ?>"><?php foreach (hue_admin_jornadas() as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l) ?></option><?php endforeach; ?></select></div>
          <div><?= hue_label('Tipo de contrato') ?><select name="tipo_contrato" class="<?= $selectCls ?>"><?php foreach ($contratos as $k => $l): ?><option value="<?= s($k) ?>"><?= s($l['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= hue_label('Fin de contrato') ?><input type="date" name="fecha_fin_contrato" class="<?= $fieldCls ?>"><p data-err="fecha_fin_contrato" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fin del periodo de prueba') ?><input type="date" name="fecha_fin_prueba" class="<?= $fieldCls ?>"><p data-err="fecha_fin_prueba" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha de baja') ?><input type="date" name="fecha_baja" class="<?= $fieldCls ?>"></div>
          <div class="md:col-span-2"><?= hue_label('Motivo de baja') ?><input name="motivo_baja" class="<?= $fieldCls ?>"></div>
          <div class="md:col-span-3"><?= hue_label('Notas') ?><textarea name="notas" rows="2" class="<?= $areaCls ?>"></textarea></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>

<?php elseif ($tab === 'documentos'):
    $tf = (string) ($_GET['tipo'] ?? '');
    $w = '1=1';
    $p = [];
    if ($trabF > 0) {
        $w .= ' AND trabajador_id = :t';
        $p[':t'] = $trabF;
    }
    if (isset($tiposDoc[$tf])) {
        $w .= ' AND tipo = :ti';
        $p[':ti'] = $tf;
    }
    $st = $pdo->prepare("SELECT * FROM hue_rrhh_documentos WHERE $w ORDER BY created_at DESC, id DESC LIMIT 500");
    $st->execute($p);
    $docs = $st->fetchAll(PDO::FETCH_ASSOC);
    $lim30 = date('Y-m-d', strtotime($hoy . ' +30 days'));
    $kCad = (int) $pdo->query("SELECT COUNT(*) FROM hue_rrhh_documentos WHERE fecha_caducidad IS NOT NULL AND fecha_caducidad < '" . $hoy . "'")->fetchColumn();
    $kPronto = (int) $pdo->query("SELECT COUNT(*) FROM hue_rrhh_documentos WHERE fecha_caducidad IS NOT NULL AND fecha_caducidad >= '" . $hoy . "' AND fecha_caducidad <= '" . $lim30 . "'")->fetchColumn();
    $conContrato = [];
    foreach ($pdo->query("SELECT DISTINCT trabajador_id FROM hue_rrhh_documentos WHERE tipo = 'contrato'")->fetchAll(PDO::FETCH_COLUMN) as $x) {
        $conContrato[(int) $x] = true;
    }
    $sinContrato = count(array_filter($activos, static fn($t) => !isset($conContrato[$t['id']])));
    echo hue_kpis([
        ['label' => 'Documentos', 'value' => (string) $nDocs],
        ['label' => 'Caducados', 'value' => (string) $kCad],
        ['label' => 'Caducan en 30 días', 'value' => (string) $kPronto],
        ['label' => 'Activos sin contrato subido', 'value' => (string) $sinContrato],
    ]);
    ?>
  <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="hue_rrhh"><input type="hidden" name="tab" value="documentos">
    <select name="trab" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="0">Todos los trabajadores</option>
      <?php foreach ($trabOpts as $id => $n): ?><option value="<?= (int) $id ?>" <?= $trabF === (int) $id ? 'selected' : '' ?>><?= s($n) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach ($tiposDoc as $k => $d): ?><option value="<?= s($k) ?>" <?= $tf === $k ? 'selected' : '' ?>><?= s($d['label']) ?></option><?php endforeach; ?>
    </select>
    <span class="ml-auto flex items-center gap-2"><?= $exportBtn('documentos', 'Excel', $trabF ? ['trab' => $trabF] : []) ?>
    <?php if ($gestionar): ?><button type="button" aria-haspopup="dialog" aria-controls="hue-doc-modal" onclick="hueRrhhDocNuevo(<?= (int) $trabF ?>)" class="<?= s(ui_button_classes('primary', 'sm')) ?>"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Subir documento</button><?php endif; ?></span>
  </form>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th_plain('Trabajador') ?><?= hue_th_plain('Tipo') ?><?= hue_th_plain('Documento') ?><?= hue_th_plain('Periodo') ?><?= hue_th_plain('Caducidad') ?><?= hue_th_plain('Subido') ?><?= hue_th_plain('', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$docs) echo hue_empty(7, 'No hay documentos. Sube contratos, DNI, certificados o formación PRL de cada trabajador.', 'folder-open'); ?>
        <?php foreach ($docs as $d):
            $ver = hue_admin_url('hue_rrhh', ['action' => 'documento_ver', 'id' => $d['id']]);
            $td = $tiposDoc[$d['tipo']] ?? $tiposDoc['otro']; ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-2 text-[12.5px]"><?= $linkTrab((int) $d['trabajador_id'], $trabajadores[(int) $d['trabajador_id']]['nombre'] ?? ('#' . $d['trabajador_id'])) ?></td>
          <td class="px-3 py-2"><?= hue_badge($tiposDoc, $d['tipo']) ?></td>
          <td class="px-3 py-2"><a href="<?= s($ver) ?>" hx-boost="false" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-primary hover:underline"><i data-lucide="<?= s($td['icon']) ?>" class="w-3.5 h-3.5 text-secondary"></i><?= s($d['nombre']) ?></a>
            <?= $d['notas'] ? '<span class="block text-[11px] text-secondary">' . s($d['notas']) . '</span>' : '' ?></td>
          <td class="px-3 py-2 text-[12px]"><?= s($d['periodo'] ? hue_admin_mes_label((string) $d['periodo']) : '—') ?></td>
          <td class="px-3 py-2"><?= $d['fecha_caducidad'] ? hue_countdown_chip(substr((string) $d['fecha_caducidad'], 0, 10)) : '<span class="text-[11.5px] text-tertiary">—</span>' ?></td>
          <td class="px-3 py-2 text-[12px] text-secondary whitespace-nowrap"><?= s($fecha($d['created_at'])) ?> · <?= s(hue_admin_tamano((int) $d['size_bytes'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="<?= s($ver) ?>" hx-boost="false" target="_blank" rel="noopener" aria-label="Ver documento" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> inline-flex"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
            <?php if ($gestionar): ?><button type="button" aria-label="Eliminar documento" data-hue-rrhh-del="documento_eliminar" data-id="<?= (int) $d['id'] ?>" data-msg="Se eliminará el documento «<?= s($d['nombre']) ?>» y su fichero." class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <div id="hue-doc-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="hue-doc-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-doc-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-doc-form" class="core-pines-modal__form" data-hue-rrhh-form="documento_subir" enctype="multipart/form-data">
        <header class="core-pines-modal__header">
          <h3 id="hue-doc-title" class="core-pines-modal__title">Subir documento</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Trabajador', true) ?><select name="trabajador_id" class="<?= $selectCls ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $id => $n): ?><option value="<?= (int) $id ?>"><?= s($n) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Tipo', true) ?><select name="tipo" class="<?= $selectCls ?>"><?php foreach ($tiposDoc as $k => $d): ?><option value="<?= s($k) ?>"><?= s($d['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= hue_label('Nombre') ?><input name="nombre" class="<?= $fieldCls ?>" placeholder="Por defecto, el del fichero"></div>
          <div data-hue-doc-periodo hidden><?= hue_label('Periodo de la nómina') ?><input type="month" name="periodo" class="<?= $fieldCls ?>"><p data-err="periodo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha de caducidad') ?><input type="date" name="fecha_caducidad" class="<?= $fieldCls ?>"><p data-err="fecha_caducidad" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Fichero (PDF, imagen o Word · máx. 10 MB)', true) ?><input type="file" name="documento" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" class="<?= $fieldCls ?>"><p data-err="documento" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Notas') ?><input name="notas" class="<?= $fieldCls ?>"></div>
        </div>
        <p class="text-[11px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="bell" class="w-3 h-3"></i>Con fecha de caducidad, el panel avisa 30 días antes y cuando vence (DNI, certificados, formación).</p>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Subir</button>
        </footer>
      </form>
    </section></div>
  </div>

<?php else: /* evaluaciones */
    $w = '1=1';
    $p = [];
    if ($trabF > 0) {
        $w .= ' AND trabajador_id = :t';
        $p[':t'] = $trabF;
    }
    $st = $pdo->prepare("SELECT * FROM hue_evaluaciones WHERE $w ORDER BY fecha DESC, id DESC LIMIT 300");
    $st->execute($p);
    $evs = $st->fetchAll(PDO::FETCH_ASSOC);
    $objs = [];
    foreach ($pdo->query('SELECT evaluacion_id, titulo, estado FROM hue_evaluacion_objetivos ORDER BY evaluacion_id, orden')->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $objs[(int) $o['evaluacion_id']][] = ['titulo' => $o['titulo'], 'estado' => $o['estado']];
    }
    $st = $pdo->prepare('SELECT COUNT(*) AS n, AVG(puntuacion) AS m FROM hue_evaluaciones WHERE fecha >= :d1 AND fecha <= :h1');
    $st->execute([':d1' => $anio . '-01-01', ':h1' => $anio . '-12-31']);
    $ka = $st->fetch(PDO::FETCH_ASSOC);
    $st = $pdo->prepare('SELECT DISTINCT trabajador_id FROM hue_evaluaciones WHERE fecha >= :d1');
    $st->execute([':d1' => $anio . '-01-01']);
    $evaluados = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    $sinEval = count(array_filter($activos, static fn($t) => !isset($evaluados[$t['id']])));
    $oTot = (int) $pdo->query('SELECT COUNT(*) FROM hue_evaluacion_objetivos')->fetchColumn();
    $oOk = (int) $pdo->query("SELECT COUNT(*) FROM hue_evaluacion_objetivos WHERE estado = 'cumplido'")->fetchColumn();
    echo hue_kpis([
        ['label' => 'Evaluaciones ' . $anio, 'value' => (string) (int) $ka['n']],
        ['label' => 'Nota media ' . $anio, 'value' => $ka['m'] !== null ? tec_fmt_num((float) $ka['m'], 1) . ' / 10' : '—'],
        ['label' => 'Activos sin evaluar ' . $anio, 'value' => (string) $sinEval],
        ['label' => 'Objetivos cumplidos', 'value' => $oTot ? round($oOk * 100 / $oTot) . ' %' : '—', 'sub' => $oOk . ' de ' . $oTot],
    ]);
    $toneNota = static fn(int $n): string => $n >= 8 ? 'success' : ($n >= 5 ? 'info' : 'danger');
    ?>
  <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="hue_rrhh"><input type="hidden" name="tab" value="evaluaciones">
    <select name="trab" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="0">Todos los trabajadores</option>
      <?php foreach ($trabOpts as $id => $n): ?><option value="<?= (int) $id ?>" <?= $trabF === (int) $id ? 'selected' : '' ?>><?= s($n) ?></option><?php endforeach; ?>
    </select>
    <span class="ml-auto flex items-center gap-2"><?= $exportBtn('evaluaciones', 'Excel', $trabF ? ['trab' => $trabF] : []) ?>
    <?php if ($gestionar): ?><button type="button" aria-haspopup="dialog" aria-controls="hue-eval-modal" onclick="hueRrhhEval(null, <?= (int) $trabF ?>)" class="<?= s(ui_button_classes('primary', 'sm')) ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva evaluación</button><?php endif; ?></span>
  </form>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th_plain('Trabajador') ?><?= hue_th_plain('Fecha') ?><?= hue_th_plain('Periodo') ?><?= hue_th_plain('Nota') ?><?= hue_th_plain('Objetivos') ?><?= hue_th_plain('Comentarios') ?><?= hue_th_plain('', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$evs) echo hue_empty(7, 'Sin evaluaciones registradas.', 'star'); ?>
        <?php foreach ($evs as $e):
            $ob = $objs[(int) $e['id']] ?? [];
            $cum = count(array_filter($ob, static fn($o) => $o['estado'] === 'cumplido'));
            $json = s(json_encode(['id' => (int) $e['id'], 'trabajador_id' => (int) $e['trabajador_id'], 'fecha' => substr((string) $e['fecha'], 0, 10), 'periodo' => $e['periodo'],
                'puntuacion' => (int) $e['puntuacion'], 'comentarios' => (string) $e['comentarios'], 'plan_mejora' => (string) $e['plan_mejora'], 'objetivos' => $ob], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20 align-top">
          <td class="px-3 py-2 text-[12.5px]"><?= $linkTrab((int) $e['trabajador_id'], $trabajadores[(int) $e['trabajador_id']]['nombre'] ?? ('#' . $e['trabajador_id'])) ?>
            <?= $e['evaluador_nombre'] ? '<span class="block text-[11px] text-secondary">por ' . s($e['evaluador_nombre']) . '</span>' : '' ?></td>
          <td class="px-3 py-2 text-[12px] whitespace-nowrap"><?= s($fecha($e['fecha'])) ?></td>
          <td class="px-3 py-2 text-[12px]"><?= s($e['periodo']) ?></td>
          <td class="px-3 py-2"><?= hue_admin_badge((int) $e['puntuacion'] . ' / 10', $toneNota((int) $e['puntuacion'])) ?></td>
          <td class="px-3 py-2 text-[12px]"><?php if ($ob): ?><span class="font-medium"><?= $cum ?>/<?= count($ob) ?> cumplidos</span>
            <ul class="mt-0.5 space-y-0.5"><?php foreach (array_slice($ob, 0, 4) as $o): ?><li class="text-[11px] text-secondary flex items-center gap-1"><?= hue_badge(hue_admin_estados_objetivo(), $o['estado']) ?> <?= s($o['titulo']) ?></li><?php endforeach; ?></ul>
            <?php else: ?><span class="text-tertiary">—</span><?php endif; ?></td>
          <td class="px-3 py-2 text-[12px] text-secondary max-w-[320px]"><?= s(mb_strimwidth((string) $e['comentarios'], 0, 160, '…')) ?>
            <?= $e['plan_mejora'] ? '<span class="block text-[11px] mt-0.5"><strong>Plan:</strong> ' . s(mb_strimwidth((string) $e['plan_mejora'], 0, 120, '…')) . '</span>' : '' ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($gestionar): ?>
            <button type="button" aria-label="Editar evaluación" aria-haspopup="dialog" aria-controls="hue-eval-modal" onclick='hueRrhhEval(<?= $json ?>)' class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar evaluación" data-hue-rrhh-del="evaluacion_eliminar" data-id="<?= (int) $e['id'] ?>" data-msg="Se eliminará la evaluación <?= s($e['periodo']) ?> y sus objetivos." class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <div id="hue-eval-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="hue-eval-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-eval-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-eval-form" class="core-pines-modal__form" data-hue-rrhh-form="evaluacion_guardar">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-eval-title" class="core-pines-modal__title">Nueva evaluación</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-4 gap-3">
          <div class="md:col-span-2"><?= hue_label('Trabajador', true) ?><select name="trabajador_id" class="<?= $selectCls ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $id => $n): ?><option value="<?= (int) $id ?>"><?= s($n) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha', true) ?><input type="date" name="fecha" class="<?= $fieldCls ?>"><p data-err="fecha" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Nota (1-10)', true) ?><input type="number" name="puntuacion" min="1" max="10" step="1" class="<?= $fieldCls ?>"><p data-err="puntuacion" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Periodo evaluado', true) ?><input name="periodo" class="<?= $fieldCls ?>" placeholder="S1 <?= s($anio) ?>, Año <?= s($anio) ?>…"><p data-err="periodo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-4"><?= hue_label('Comentarios') ?><textarea name="comentarios" rows="2" class="<?= $areaCls ?>"></textarea></div>
          <div class="md:col-span-4"><?= hue_label('Plan de mejora') ?><textarea name="plan_mejora" rows="2" class="<?= $areaCls ?>"></textarea></div>
          <div class="md:col-span-4">
            <div class="flex items-center justify-between mb-1"><?= hue_label('Objetivos') ?><button type="button" data-hue-obj-add class="<?= s(ui_button_classes('ghost', 'sm')) ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir objetivo</button></div>
            <div data-hue-obj-list class="space-y-1.5"></div>
            <template data-hue-obj-tpl><div class="flex items-center gap-2" data-hue-obj-row>
              <input name="objetivo_titulo[]" class="<?= $fieldCls ?>" placeholder="Objetivo…">
              <select name="objetivo_estado[]" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>"><?php foreach (hue_admin_estados_objetivo() as $k => $o): ?><option value="<?= s($k) ?>"><?= s($o['label']) ?></option><?php endforeach; ?></select>
              <button type="button" data-hue-obj-del aria-label="Quitar objetivo" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="x" class="w-3.5 h-3.5"></i></button>
            </div></template>
          </div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar evaluación</button>
        </footer>
      </form>
    </section></div>
  </div>
<?php endif; ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="huerta-hue_rrhh">
(function () {
  var BASE = 'router.php?view=hue_rrhh';
  var HOY = <?= json_encode($hoy) ?>;
  function reload() { if (window.hueReload) window.hueReload('#main-content'); }
  function modal(id, open, focus) {
    if (!window.CorePines) { var m = document.getElementById(id); if (m) m.hidden = !open; return; }
    if (open) window.CorePines.openModal(id, focus ? { initialFocus: focus } : undefined); else window.CorePines.closeModal(id);
    if (window.hueIcons) window.hueIcons(document.getElementById(id));
  }
  function clearErrs(f) { f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function showErrs(f, errs) { Object.keys(errs || {}).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = errs[k]; p.classList.remove('hidden'); } }); }
  function fill(f, d) { Object.keys(d).forEach(function (k) { var el = f.elements[k]; if (el && el.tagName && d[k] != null && typeof d[k] !== 'object') el.value = d[k]; }); }
  function objRow(list, tpl, titulo, estado) {
    var frag = tpl.content.cloneNode(true); var row = frag.querySelector('[data-hue-obj-row]');
    row.querySelector('input').value = titulo || ''; row.querySelector('select').value = estado || 'parcial';
    list.appendChild(frag); if (window.hueIcons) window.hueIcons(list);
  }

  window.hueRrhhFicha = function (d) {
    var f = document.getElementById('hue-ficha-form'); if (!f) return;
    f.reset(); clearErrs(f); fill(f, d);
    document.getElementById('hue-ficha-title').textContent = 'Datos laborales · ' + (d.nombre || '');
    var li = f.querySelector('[data-hue-linea]'); if (li) li.hidden = !!d.es_tecnico;
    modal('hue-ficha-modal', true, '[name="dni"]');
  };
  window.hueRrhhDocNuevo = function (trab) {
    var f = document.getElementById('hue-doc-form'); if (!f) return;
    f.reset(); clearErrs(f); if (trab) f.elements.trabajador_id.value = String(trab);
    f.querySelector('[data-hue-doc-periodo]').hidden = true;
    modal('hue-doc-modal', true, '[name="trabajador_id"]');
  };
  window.hueRrhhEval = function (d, trab) {
    var f = document.getElementById('hue-eval-form'); if (!f) return;
    f.reset(); clearErrs(f); f.elements.id.value = '';
    var list = f.querySelector('[data-hue-obj-list]'), tpl = f.querySelector('[data-hue-obj-tpl]');
    list.innerHTML = '';
    if (d) { fill(f, d); (d.objetivos || []).forEach(function (o) { objRow(list, tpl, o.titulo, o.estado); }); }
    else { f.elements.fecha.value = HOY; f.elements.puntuacion.value = '7'; if (trab) f.elements.trabajador_id.value = String(trab); }
    if (!list.children.length) objRow(list, tpl, '', 'parcial');
    document.getElementById('hue-eval-title').textContent = d ? 'Editar evaluación' : 'Nueva evaluación';
    modal('hue-eval-modal', true, '[name="trabajador_id"]');
  };

  if (window.__hueRrhhInit) return;
  window.__hueRrhhInit = true;
  document.addEventListener('submit', function (e) {
    var f = e.target.closest ? e.target.closest('form[data-hue-rrhh-form]') : null;
    if (!f) return;
    e.preventDefault(); clearErrs(f);
    var btn = f.querySelector('[type=submit]'); if (btn) btn.disabled = true;
    var pr = window.huePost(BASE + '&action=' + f.getAttribute('data-hue-rrhh-form'), new FormData(f), function (j) {
      if (j && j.ok) { var m = f.closest('[data-core-pines-modal-root]'); if (m) modal(m.id, false); reload(); }
      else if (j && j.errors) showErrs(f, j.errors);
    });
    if (pr && pr.finally) pr.finally(function () { if (btn) btn.disabled = false; });
  });
  document.addEventListener('click', function (e) {
    var del = e.target.closest ? e.target.closest('[data-hue-rrhh-del]') : null;
    if (del && del.closest('#hue-rrhh-root')) {
      window.hueConfirm(del.getAttribute('data-msg') || '¿Eliminar?', function () {
        window.huePost(BASE + '&action=' + del.getAttribute('data-hue-rrhh-del'), { id: del.getAttribute('data-id') }, function (j) { if (j && j.ok) reload(); });
      }, { title: '¿Eliminar?', okLabel: 'Eliminar' });
      return;
    }
    var add = e.target.closest ? e.target.closest('[data-hue-obj-add]') : null;
    if (add) { var f = add.closest('form'); objRow(f.querySelector('[data-hue-obj-list]'), f.querySelector('[data-hue-obj-tpl]'), '', 'parcial'); return; }
    var rm = e.target.closest ? e.target.closest('[data-hue-obj-del]') : null;
    if (rm) { rm.closest('[data-hue-obj-row]').remove(); }
  });
  document.addEventListener('change', function (e) {
    if (e.target && e.target.name === 'tipo' && e.target.closest('#hue-doc-form')) {
      var box = document.querySelector('#hue-doc-form [data-hue-doc-periodo]'); if (box) box.hidden = e.target.value !== 'nomina';
    }
  });
})();
</script>
