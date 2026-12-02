<?php
/**
 * PROYECTOS · actions/lista_save.php — crea/edita una lista de tareas
 * (pj_listas) dentro de un proyecto, opcionalmente colgada de una iniciativa.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/helpers.php';

$pdo    = $GLOBALS['pdo'];
$id     = (int)($_POST['id'] ?? 0);
$pid    = (int)($_POST['pid'] ?? ($_GET['pid'] ?? 0));
$nombre = trim((string)($_POST['nombre'] ?? ''));
$iniId  = (int)($_POST['iniciativa_id'] ?? 0) ?: null;

if ($pid <= 0 || !pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'msg' => 'Proyecto no válido.', 'type' => 'error'];
}
if ($nombre === '') {
    return ['ok' => false, 'msg' => 'El nombre de la lista es obligatorio.', 'type' => 'error',
            'errors' => ['nombre' => 'El nombre es obligatorio.'], 'old' => $_POST];
}
if ($iniId !== null) {
    $ini = pj_fetch('pj_iniciativas', $iniId);
    if (!$ini || (int)$ini['proyecto_id'] !== $pid) { $iniId = null; }
}

try {
    if ($id > 0) {
        $lista = pj_fetch('pj_listas', $id);
        if (!$lista || (int)$lista['proyecto_id'] !== $pid) {
            return ['ok' => false, 'msg' => 'La lista no existe en este proyecto.', 'type' => 'error'];
        }
        $pdo->prepare('UPDATE pj_listas SET nombre = ?, iniciativa_id = ? WHERE id = ?')
            ->execute([$nombre, $iniId, $id]);
        pj_audit($pid, 'pj_listas', $id, 'editar', 'nombre', $lista['nombre'], $nombre);
    } else {
        $st = $pdo->prepare('SELECT COALESCE(MAX(orden),0)+1 FROM pj_listas WHERE proyecto_id = ?');
        $st->execute([$pid]);
        $orden = (int)$st->fetchColumn();
        $pdo->prepare('INSERT INTO pj_listas (proyecto_id, iniciativa_id, nombre, orden) VALUES (?,?,?,?)')
            ->execute([$pid, $iniId, $nombre, $orden]);
        $id = (int)$pdo->lastInsertId();
        pj_audit($pid, 'pj_listas', $id, 'crear', null, null, $nombre);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la lista: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'type' => 'success', 'id' => $id, 'msg' => 'Lista «' . $nombre . '» guardada.'];
