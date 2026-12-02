<?php
/**
 * CORECONS · Garantías de obra (go_garantias):
 *   op=activar_entregada → botón "Activar garantías de obra entregada": crea
 *     las 3 garantías LOE que falten (acabados 12m, instalaciones 36m,
 *     estructural 120m) contadas desde fecha_fin_real de la obra entregada.
 *   sin op               → alta manual: obra, tipo, fecha_inicio y duración
 *     (por defecto los meses del catálogo go_tipos_garantia); fecha_fin y
 *     estado (activa/vencida) se calculan aquí.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_garantias.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$op     = (string)($_POST['op'] ?? '');
$obraId = (int)($_POST['obra_id'] ?? 0);
$obra   = $obraId > 0 ? go_fetch('go_obras', $obraId) : null;
$tiposG = go_tipos_garantia();
$hoy    = date('Y-m-d');

// ── Activación LOE de una obra entregada ─────────────────────────────────────
if ($op === 'activar_entregada') {
    if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];
    if ($obra['estado'] !== 'entregada') return ['ok' => false, 'msg' => 'Solo se activan garantías de obras ENTREGADAS (estado actual: ' . $obra['estado'] . ').', 'type' => 'error'];

    $inicio = (string)($obra['fecha_fin_real'] ?: $hoy);
    $st = $pdo->prepare('SELECT tipo FROM go_garantias WHERE obra_id = ?');
    $st->execute([$obraId]);
    $existentes = array_column($st->fetchAll(), 'tipo');

    $n = 0;
    try {
        $ins = $pdo->prepare("INSERT INTO go_garantias (obra_id, tipo, fecha_inicio, duracion_meses, fecha_fin, estado) VALUES (?,?,?,?,?,?)");
        foreach ($tiposG as $t => $meta) {
            if (in_array($t, $existentes, true)) continue;
            $meses = (int)($meta['meses'] ?? 12);
            $fin   = date('Y-m-d', strtotime($inicio . ' +' . $meses . ' months'));
            $ins->execute([$obraId, $t, $inicio, $meses, $fin, $fin < $hoy ? 'vencida' : 'activa']);
            go_audit('postventa', 'go_garantias', (int)$pdo->lastInsertId(), 'crear', 'tipo', null, $t . ' (' . $obra['numero'] . ')');
            $n++;
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Error al activar las garantías: ' . $e->getMessage(), 'type' => 'error'];
    }
    if ($n === 0) return ['ok' => true, 'msg' => 'La obra ' . $obra['numero'] . ' ya tenía las 3 garantías LOE activadas.', 'type' => 'success'];
    return ['ok' => true, 'msg' => $n . ' garantía(s) LOE activadas para ' . $obra['numero'] . ' desde ' . go_date_es($inicio) . '.', 'type' => 'success'];
}

// ── Alta manual ──────────────────────────────────────────────────────────────
$tipo   = (string)($_POST['tipo'] ?? 'acabados');
$inicio = trim((string)($_POST['fecha_inicio'] ?? ''));
$meses  = (int)($_POST['duracion_meses'] ?? 0);

$errors = [];
if (!$obra) $errors['obra_id'] = 'Selecciona la obra de la garantía.';
if (!isset($tiposG[$tipo])) $errors['tipo'] = 'Tipo de garantía no válido.';
if ($inicio === '' || !strtotime($inicio)) $errors['fecha_inicio'] = 'Indica la fecha de inicio de la garantía.';
if ($meses <= 0) $meses = (int)($tiposG[$tipo]['meses'] ?? 12); // por defecto, los meses del catálogo
if ($errors) return ['errors' => $errors, 'old' => $_POST];

// Evitar duplicados: una garantía ACTIVA del mismo tipo por obra
$st = $pdo->prepare("SELECT COUNT(*) FROM go_garantias WHERE obra_id = ? AND tipo = ? AND estado = 'activa' AND date(fecha_fin) >= " . go_sql_today($pdo) . "");
$st->execute([$obraId, $tipo]);
if ((int)$st->fetchColumn() > 0) {
    return ['errors' => ['tipo' => 'La obra ya tiene una garantía activa de tipo ' . ($tiposG[$tipo]['label'] ?? $tipo) . '.'], 'old' => $_POST];
}

$fin = date('Y-m-d', strtotime($inicio . ' +' . $meses . ' months'));
try {
    $pdo->prepare('INSERT INTO go_garantias (obra_id, tipo, fecha_inicio, duracion_meses, fecha_fin, estado) VALUES (?,?,?,?,?,?)')
        ->execute([$obraId, $tipo, $inicio, $meses, $fin, $fin < $hoy ? 'vencida' : 'activa']);
    go_audit('postventa', 'go_garantias', (int)$pdo->lastInsertId(), 'crear', 'tipo', null, $tipo . ' (' . $obra['numero'] . ')');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la garantía: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Garantía ' . ($tiposG[$tipo]['label'] ?? $tipo) . ' de ' . $obra['numero'] . ' registrada hasta ' . go_date_es($fin) . '.', 'type' => 'success'];
