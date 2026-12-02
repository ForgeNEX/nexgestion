<?php
/**
 * CORECONS · Alta/edición de incidencia de POSTVENTA (go_incidencias ámbito
 * 'postventa'): obra origen (normalmente entregada), cliente derivado de la
 * obra, tipo de defecto, responsable (users), fecha límite y evidencias
 * (ficheros a ../storage/, JSON de nombres). Crea con go_next_number('INC'),
 * registra la acción en el historial auditable y notifica al responsable.
 * El flash indica si la incidencia queda cubierta por una garantía activa.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

/** Garantía activa de la obra que cubre el tipo de incidencia (o null). */
if (!function_exists('go_pv_garantia_cubre')) {
    function go_pv_garantia_cubre(PDO $pdo, int $obraId, string $tipoInc): ?array {
        if ($obraId <= 0) return null;
        $map = [
            'estructural'         => ['estructural'],
            'humedades'           => ['acabados', 'estructural'],
            'acabados'            => ['acabados'],
            'defecto_instalacion' => ['instalaciones'],
            'suministro'          => ['instalaciones'],
        ];
        $tipos = $map[$tipoInc] ?? ['acabados', 'instalaciones', 'estructural']; // seguridad/otro: cualquiera activa
        $in = implode(',', array_fill(0, count($tipos), '?'));
        $st = $GLOBALS['pdo']->prepare(
            "SELECT * FROM go_garantias WHERE obra_id = ? AND estado = 'activa' AND date(fecha_fin) >= " . go_sql_today($pdo) . "
              AND tipo IN ($in) ORDER BY date(fecha_fin) DESC LIMIT 1");
        $st->execute(array_merge([$obraId], $tipos));
        $g = $st->fetch();
        return $g ?: null;
    }
}

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? go_fetch('go_incidencias', $id) : null;
if ($id > 0 && (!$prev || $prev['ambito'] !== 'postventa')) {
    return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
}

$obraId = $prev ? (int)$prev['obra_id'] : (int)($_POST['obra_id'] ?? 0);
$obra   = $obraId > 0 ? go_fetch('go_obras', $obraId) : null;

$titulo = trim((string)($_POST['titulo'] ?? ''));
$tipo   = (string)($_POST['tipo'] ?? 'otro');
if (!isset(go_tipos_incidencia()[$tipo])) $tipo = 'otro';
$desc   = trim((string)($_POST['descripcion'] ?? '')) ?: null;
$resp   = (int)($_POST['responsable_id'] ?? 0) ?: null;
$limite = trim((string)($_POST['fecha_limite'] ?? '')) ?: null;

$errors = [];
if (!$obra)          $errors['obra_id'] = 'Selecciona la obra de origen de la incidencia.';
if ($titulo === '')  $errors['titulo']  = 'El título de la incidencia es obligatorio.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

// Evidencias: ficheros nuevos se AÑADEN a las existentes (JSON de nombres)
$evid = $prev ? (array)(json_decode((string)$prev['evidencias'], true) ?: []) : [];
if (!empty($_FILES['evidencias']['name']) && is_array($_FILES['evidencias']['name'])) {
    foreach ($_FILES['evidencias']['name'] as $i => $n) {
        if ($n === '' || (int)$_FILES['evidencias']['error'][$i] !== UPLOAD_ERR_OK) continue;
        if (!is_uploaded_file($_FILES['evidencias']['tmp_name'][$i])) continue;
        $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string)$n));
        $fn = 'pv' . $obraId . '_' . uniqid() . '_' . $orig;
        if (@move_uploaded_file($_FILES['evidencias']['tmp_name'][$i], app_module_upload_dir('crm_gestion_obras') . '/' . $fn)) $evid[] = $fn;
    }
}
$evidJson = $evid ? json_encode(array_values($evid), JSON_UNESCAPED_UNICODE) : null;

try {
    $uid = go_current_user_id() ?: 1;
    if ($id > 0) {
        $pdo->prepare('UPDATE go_incidencias SET tipo=?, titulo=?, descripcion=?, evidencias=?, responsable_id=?, fecha_limite=? WHERE id=?')
            ->execute([$tipo, $titulo, $desc, $evidJson, $resp, $limite, $id]);
        $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
            ->execute([$id, 'Ficha de la incidencia actualizada', $uid]);
        go_audit('postventa', 'go_incidencias', $id, 'editar');
        $numero = $prev['numero'];
        if ($resp && $resp !== (int)($prev['responsable_id'] ?? 0)) {
            go_notify($resp, 'incidencia', 'Incidencia ' . $numero . ' asignada', $titulo . ' · ' . $obra['numero'],
                'router.php?view=obras_postventa_detalle&id=' . $id);
        }
    } else {
        $numero = go_next_number($pdo, 'INC');
        $pdo->prepare("INSERT INTO go_incidencias (numero, ambito, obra_id, client_id, tipo, titulo, descripcion, evidencias, responsable_id, estado, fecha_limite)
                       VALUES (?, 'postventa', ?,?,?,?,?,?,?, 'abierta', ?)")
            ->execute([$numero, $obraId, (int)$obra['client_id'] ?: null, $tipo, $titulo, $desc, $evidJson, $resp, $limite]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
            ->execute([$id, 'Incidencia de postventa registrada sobre la obra ' . $obra['numero'], $uid]);
        go_audit('postventa', 'go_incidencias', $id, 'crear', 'numero', null, $numero);
        if ($resp) {
            go_notify($resp, 'incidencia', 'Incidencia de postventa ' . $numero . ' asignada',
                $titulo . ' · ' . $obra['numero'], 'router.php?view=obras_postventa_detalle&id=' . $id);
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la incidencia: ' . $e->getMessage(), 'type' => 'error'];
}

$gar = go_pv_garantia_cubre($pdo, $obraId, $tipo);
$msgGar = $gar
    ? ' Cubierta por garantía ' . (go_tipos_garantia()[$gar['tipo']]['label'] ?? $gar['tipo']) . ' (hasta ' . go_date_es($gar['fecha_fin']) . ').'
    : ' Sin garantía activa que cubra este tipo.';

return ['ok' => true, 'msg' => 'Incidencia ' . $numero . ' guardada.' . $msgGar, 'type' => 'success'];
