<?php
/**
 * NEX Obras · gob_obras · Eliminar obra y TODOS sus datos de ejecución: cronograma, tareas,
 * subcontratas (+hitos), documentos (+ficheros de storage), incidencias
 * (+acciones+evidencias), costes y certificaciones.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyectos.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$obra = $id > 0 ? gob_fetch('gob_obras', $id) : null;
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$storage = app_module_upload_dir('gob_obras') . '/';

try {
    $pdo->beginTransaction();

    // Ficheros de documentos y evidencias de incidencias
    $st = $pdo->prepare('SELECT file_name FROM gob_documentos WHERE obra_id = ? AND file_name IS NOT NULL');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) {
        $p = $storage . basename((string)$f);
        if ($f && is_file($p)) @unlink($p);
    }
    $st = $pdo->prepare('SELECT evidencias FROM gob_incidencias WHERE obra_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $ev) {
        foreach ((array)(json_decode((string)$ev, true) ?: []) as $f) {
            $p = $storage . basename((string)$f);
            if (is_string($f) && $f !== '' && is_file($p)) @unlink($p);
        }
    }

    $pdo->prepare('DELETE FROM gob_incidencia_acciones WHERE incidencia_id IN (SELECT id FROM gob_incidencias WHERE obra_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_incidencias WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_subcontrata_hitos WHERE subcontrata_id IN (SELECT id FROM gob_subcontratas WHERE obra_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_subcontratas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_crono_tareas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_tareas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_documentos WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_costes WHERE obra_id = ?')->execute([$id]);

    // ── Tablas de módulos hermanos: probe + try/catch, semántica del monolito ──
    // Certificaciones (gob_finanzas): mueren con la obra, como en el monolito.
    if (gob_table_exists($pdo, 'gob_certificaciones')) {
        try { $pdo->prepare('DELETE FROM gob_certificaciones WHERE obra_id = ?')->execute([$id]); } catch (Throwable $e) {}
    }
    // Facturas (gob_finanzas): documento fiscal, se conserva desvinculado.
    if (gob_table_exists($pdo, 'gob_facturas')) {
        try { $pdo->prepare('UPDATE gob_facturas SET obra_id = NULL WHERE obra_id = ?')->execute([$id]); } catch (Throwable $e) {}
    }
    // Garantías (gob_postventa): sin obra no tienen objeto asegurable.
    if (gob_table_exists($pdo, 'gob_garantias')) {
        try { $pdo->prepare('DELETE FROM gob_garantias WHERE obra_id = ?')->execute([$id]); } catch (Throwable $e) {}
    }
    // Pedidos (gob_compras): se conservan desvinculados (histórico de compras).
    if (gob_table_exists($pdo, 'gob_pedidos')) {
        try { $pdo->prepare('UPDATE gob_pedidos SET obra_id = NULL WHERE obra_id = ?')->execute([$id]); } catch (Throwable $e) {}
    }
    // Desligar el presupuesto origen (queda aceptado, pero sin obra)
    if (gob_table_exists($pdo, 'gob_presupuestos')) {
        try { $pdo->prepare('UPDATE gob_presupuestos SET obra_id = NULL WHERE obra_id = ?')->execute([$id]); } catch (Throwable $e) {}
    }
    $pdo->prepare('DELETE FROM gob_obras WHERE id = ?')->execute([$id]);

    $pdo->commit();
    gob_audit('obras', 'gob_obras', $id, 'eliminar', 'numero', $obra['numero'], null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Obra ' . $obra['numero'] . ' eliminada con todos sus datos.', 'type' => 'success'];
