<?php
/**
 * NEX Obras · gob_seguimientos — Alta/edición de ETAPA del pipeline (gob_etapas).
 * Crear (sin id): genera `clave` slug único. Editar (id): cambia label/color/
 * icon/orden; la `clave` es inmutable (la referencian gob_oportunidades.etapa).
 * Retorno array JSON para el modal de pipeline.php.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

try {
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    if (!$pdo instanceof PDO) return gob_action_respond(['ok' => false, 'msg' => 'Sin conexión a la base de datos.', 'type' => 'error']);
    gobs_etapas_ensure($pdo);

    $id    = (int)($_POST['id'] ?? 0);
    $label = trim((string)($_POST['label'] ?? ''));
    $color = trim((string)($_POST['color'] ?? 'slate'));
    $icon  = trim((string)($_POST['icon'] ?? '')) ?: 'circle';
    $orden = (int)($_POST['orden'] ?? 0);

    // El color debe existir en la paleta soportada; si no, slate.
    $coloresOk = ['emerald','teal','blue','sky','indigo','violet','purple','fuchsia','lime','amber','orange','yellow','red','rose','slate'];
    if (!in_array($color, $coloresOk, true)) $color = 'slate';

    $errors = [];
    if ($label === '') $errors['label'] = 'El nombre de la etapa es obligatorio.';
    if ($errors) return gob_action_respond(['ok' => false, 'errors' => $errors, 'old' => $_POST]);

    // Coloca la etapa $id en la POSICIÓN $pos (1 = primera columna) y renumera
    // TODAS las activas a 1..N. El "orden" del formulario es una posición humana,
    // no un peso libre: las etapas de serie se sembraban 0..4 y al poner orden 3
    // la etapa no caía en la 3ª columna porque las dos primeras valían 0 y 1.
    $reordenar = function (int $id, int $pos) use ($pdo): void {
        $ids = array_map('intval', $pdo->query("SELECT id FROM gob_etapas WHERE activo = 1 ORDER BY orden, id")->fetchAll(PDO::FETCH_COLUMN));
        $resto = array_values(array_diff($ids, [$id]));
        $pos = max(1, min($pos > 0 ? $pos : count($ids), count($resto) + 1));
        array_splice($resto, $pos - 1, 0, [$id]);
        $st = $pdo->prepare("UPDATE gob_etapas SET orden = ? WHERE id = ?");
        foreach ($resto as $i => $eid) $st->execute([$i + 1, $eid]);
    };

    if ($id > 0) {
        $old = gob_fetch('gob_etapas', $id);
        if (!$old) return gob_action_respond(['ok' => false, 'msg' => 'La etapa no existe.', 'type' => 'error']);
        $pdo->prepare("UPDATE gob_etapas SET label = ?, color = ?, icon = ? WHERE id = ?")
            ->execute([$label, $color, $icon, $id]);
        // Sin orden indicado se mantiene la posición actual (índice en el listado, no el peso guardado).
        if ($orden <= 0) {
            $orden = 1 + (int)array_search($id, array_map('intval',
                $pdo->query("SELECT id FROM gob_etapas WHERE activo = 1 ORDER BY orden, id")->fetchAll(PDO::FETCH_COLUMN)), true);
        }
        $reordenar($id, $orden);
        gob_audit('crm', 'gob_etapas', $id, 'editar');
        return gob_action_respond(['ok' => true, 'msg' => 'Etapa actualizada.', 'type' => 'success', 'id' => $id]);
    }

    // Alta: clave slug única a partir del label.
    $base = strtolower($label);
    $base = strtr($base, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u','à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u']);
    $base = preg_replace('/[^a-z0-9]+/', '_', $base);
    $base = trim((string)$base, '_');
    if ($base === '') $base = 'etapa';
    $clave = $base;
    $n = 1;
    $chk = $pdo->prepare("SELECT COUNT(*) FROM gob_etapas WHERE clave = ?");
    while (true) {
        $chk->execute([$clave]);
        if ((int)$chk->fetchColumn() === 0) break;
        $clave = $base . '_' . (++$n);
    }
    // Alta al final provisionalmente; $reordenar la coloca en la posición pedida
    // (o la deja al final si no se indicó orden) y renumera 1..N.
    $pdo->prepare("INSERT INTO gob_etapas (clave, label, color, icon, orden, activo) VALUES (?,?,?,?,?,1)")
        ->execute([$clave, $label, $color, $icon, 999999]);
    $id = (int)$pdo->lastInsertId();
    $reordenar($id, $orden);
    gob_audit('crm', 'gob_etapas', $id, 'crear');
    return gob_action_respond(['ok' => true, 'msg' => 'Etapa creada.', 'type' => 'success', 'id' => $id]);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al guardar la etapa: ' . $e->getMessage(), 'type' => 'error']);
}
