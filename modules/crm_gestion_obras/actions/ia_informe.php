<?php
/**
 * CORECONS · IA · informe de salud financiera en lenguaje natural.
 * Genera, por cada obra activa (o la filtrada por obra_id), un párrafo honesto
 * a partir de métricas REALES: baseline vs coste real, desviación, progreso,
 * riesgos activos y calendario. Sale como documento imprimible (go_pdf_shell).
 * No devuelve array (emite body y return;).
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_ia_paneles.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$obraId = (int)($_POST['obra_id'] ?? $_GET['obra_id'] ?? 0);

$sql = "SELECT * FROM go_obras WHERE estado IN ('planificacion','ejecucion','parada','terminada')";
$params = [];
if ($obraId > 0) { $sql = "SELECT * FROM go_obras WHERE id = ?"; $params = [$obraId]; }
$sql .= $obraId > 0 ? '' : ' ORDER BY id';
$st = $pdo->prepare($sql);
$st->execute($params);
$obras = $st->fetchAll();

$body = '';
if (!$obras) {
    $body = '<p>No hay obras activas para analizar en este momento.</p>';
}

foreach ($obras as $o) {
    $d = go_desviacion_obra($pdo, $o);
    $cat = go_coste_real_obra($pdo, (int)$o['id'])['por_categoria'];
    $riesgos = $pdo->prepare("SELECT tipo, nivel, descripcion FROM go_riesgos WHERE obra_id = ? AND estado = 'activo'");
    $riesgos->execute([(int)$o['id']]);
    $riesgos = $riesgos->fetchAll();

    // Calendario: tareas vencidas sin completar
    $venc = (int)$pdo->query("SELECT COUNT(*) FROM go_crono_tareas WHERE obra_id = " . (int)$o['id']
        . " AND date(fecha_fin) < " . go_sql_today($pdo) . " AND progreso_pct < 100")->fetchColumn();

    // Redacción en lenguaje natural (honesta: dice cuando no hay dato)
    $estadoTxt = ['ok' => 'dentro de presupuesto', 'riesgo' => 'en zona de riesgo', 'desviada' => 'desviada por encima del umbral'][$d['estado']] ?? $d['estado'];
    $p = 'La obra <b>' . s($o['numero']) . ' «' . s($o['nombre']) . '»</b> se encuentra en estado «' . s($o['estado'])
       . '» con un avance del ' . s(go_pct((float)$o['progreso_pct'], 0)) . '. ';
    if ($d['baseline'] > 0) {
        $p .= 'Sobre un presupuesto base (PEC) de <b>' . go_money($d['baseline']) . '</b>, el coste real acumulado es de <b>'
            . go_money($d['real']) . '</b>, lo que supone una desviación del <b>' . ($d['pct'] >= 0 ? '+' : '') . go_pct($d['pct'])
            . '</b>: la obra está <b>' . $estadoTxt . '</b>. ';
    } else {
        $p .= 'No tiene un presupuesto base asociado, por lo que no puede calcularse la desviación económica; el coste real registrado hasta ahora es de <b>'
            . go_money($d['real']) . '</b>. ';
    }
    $desglose = array_filter($cat, fn($v) => $v > 0);
    if ($desglose) {
        $trozos = [];
        foreach ($desglose as $k => $v) $trozos[] = go_money($v) . ' en ' . str_replace('_', ' ', $k);
        $p .= 'El gasto se reparte en ' . implode(', ', $trozos) . '. ';
    }
    if ($venc > 0) {
        $p .= 'Atención: hay <b>' . $venc . ' tarea(s) de calendario vencida(s)</b> sin completar, lo que anticipa un riesgo de retraso. ';
    }
    if ($riesgos) {
        $p .= 'El sistema mantiene ' . count($riesgos) . ' riesgo(s) activo(s): '
            . implode('; ', array_map(fn($r) => strtolower($r['tipo']) . ' (' . $r['nivel'] . ')', $riesgos)) . '. ';
    } else {
        $p .= 'No hay riesgos activos registrados para esta obra. ';
    }

    $body .= '<div class="section-title">' . s($o['numero']) . ' · ' . s($o['nombre']) . '</div><p style="line-height:1.6">' . $p . '</p>';
}

echo go_pdf_shell('Informe de salud financiera de obras', $body, [
    'filters' => $obraId > 0 ? 'Obra concreta' : 'Todas las obras activas',
]);
return;
