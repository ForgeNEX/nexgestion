<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DocuInmo · Fases genéricas del kanban (operacion_tipo = 'ALL').
 *
 * Operaciones soportadas vía POST['op']:
 *   - sin op / 'create'      → alta de nueva fase genérica
 *   - 'toggle_visibility'    → conmuta el flag visible
 *   - 'delete'               → elimina la fase genérica
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$op    = di_post_str('op');
$id    = di_post_int('id');
$label = di_post_str('label');
$color = di_post_str('color', 'blue');

if (!in_array($color, ['blue','indigo','violet','fuchsia','amber','orange','rose','emerald','slate'], true)) {
    $color = 'blue';
}

// ── move_up / move_down: intercambia orden con la fase genérica adyacente ─
if (in_array($op, ['move_up', 'move_down'], true)) {
    if ($id <= 0) return ['ok' => false, 'error' => 'Fase inválida.'];
    try {
        $stCur = $pdo->prepare("SELECT id, orden FROM mod_docuinmo_phases WHERE id = ? AND operacion_tipo = 'ALL'");
        $stCur->execute([$id]);
        $cur = $stCur->fetch(PDO::FETCH_ASSOC);
        if (!$cur) return ['ok' => false, 'error' => 'Fase no encontrada.'];

        $cmp = $op === 'move_up' ? '<' : '>';
        $dir = $op === 'move_up' ? 'DESC' : 'ASC';
        $stNb = $pdo->prepare("SELECT id, orden FROM mod_docuinmo_phases
                               WHERE operacion_tipo = 'ALL' AND orden $cmp ?
                               ORDER BY orden $dir, id $dir LIMIT 1");
        $stNb->execute([(int)$cur['orden']]);
        $nb = $stNb->fetch(PDO::FETCH_ASSOC);
        if (!$nb) return ['ok' => true, 'message' => 'Ya está en el extremo.'];

        $pdo->beginTransaction();
        $pdo->prepare("UPDATE mod_docuinmo_phases SET orden = ? WHERE id = ?")->execute([(int)$nb['orden'],  (int)$cur['id']]);
        $pdo->prepare("UPDATE mod_docuinmo_phases SET orden = ? WHERE id = ?")->execute([(int)$cur['orden'], (int)$nb['id']]);
        $pdo->commit();
        return ['ok' => true, 'message' => 'Orden actualizado.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se pudo reordenar.'];
    }
}

// ── toggle_visibility: invierte el flag de visibilidad de una fase ────────
if ($op === 'toggle_visibility') {
    if ($id <= 0) return ['ok' => false, 'error' => 'Fase inválida.'];
    try {
        $st = $pdo->prepare("SELECT visible, label FROM mod_docuinmo_phases WHERE id = ? AND operacion_tipo = 'ALL'");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => false, 'error' => 'Fase no encontrada.'];
        $newVis = ((int)$row['visible']) === 1 ? 0 : 1;
        $pdo->prepare("UPDATE mod_docuinmo_phases SET visible = ? WHERE id = ?")->execute([$newVis, $id]);
        return ['ok' => true, 'message' => 'Fase «' . (string)$row['label'] . '» ' . ($newVis ? 'visible' : 'oculta') . '.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo cambiar la visibilidad.'];
    }
}

// ── update: edita label, color y/o orden de una fase genérica ─────────────
if ($op === 'update') {
    if ($id <= 0)      return ['ok' => false, 'error' => 'Fase inválida.'];
    if ($label === '') return ['ok' => false, 'error' => 'La etiqueta es obligatoria.'];
    $newOrden = di_post_int('orden', 0);
    try {
        if ($newOrden > 0) {
            $pdo->prepare("UPDATE mod_docuinmo_phases SET label = ?, color = ?, orden = ? WHERE id = ? AND operacion_tipo = 'ALL'")
                ->execute([$label, $color, $newOrden, $id]);
        } else {
            $pdo->prepare("UPDATE mod_docuinmo_phases SET label = ?, color = ? WHERE id = ? AND operacion_tipo = 'ALL'")
                ->execute([$label, $color, $id]);
        }
        return ['ok' => true, 'message' => 'Fase actualizada.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo actualizar la fase.'];
    }
}

// ── reorder: recibe lista de IDs y reescribe el orden en bloques de 10 ────
if ($op === 'reorder') {
    $idsRaw = di_post_str('ids'); // "12,34,56,78"
    $ids    = array_values(array_filter(array_map('intval', explode(',', $idsRaw))));
    if (!$ids) return ['ok' => false, 'error' => 'Lista de orden vacía.'];
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("UPDATE mod_docuinmo_phases SET orden = ? WHERE id = ? AND operacion_tipo = 'ALL'");
        $o  = 10;
        foreach ($ids as $phaseId) {
            $st->execute([$o, $phaseId]);
            $o += 10;
        }
        $pdo->commit();
        return ['ok' => true, 'message' => 'Orden actualizado.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se pudo reordenar.'];
    }
}

// ── delete: borra una fase genérica ───────────────────────────────────────
if ($op === 'delete') {
    if ($id <= 0) return ['ok' => false, 'error' => 'Fase inválida.'];
    try {
        $pdo->prepare("DELETE FROM mod_docuinmo_phases WHERE id = ? AND operacion_tipo = 'ALL'")->execute([$id]);
        return ['ok' => true, 'message' => 'Fase eliminada.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo eliminar.'];
    }
}

// ── create: alta de fase genérica ─────────────────────────────────────────
if ($label === '') {
    return ['ok' => false, 'error' => 'La etiqueta es obligatoria.'];
}
$slugRaw = di_post_str('slug');
$slug    = preg_replace('/[^A-Za-z0-9_]+/', '_', $slugRaw !== '' ? $slugRaw : di_strip_accents($label));
$slug    = strtoupper(trim((string)$slug, '_'));
if ($slug === '') $slug = 'FASE_' . time();

try {
    // Si ya existe ese slug genérico, le añadimos sufijo numérico.
    $base = $slug;
    $i    = 2;
    $stChk = $pdo->prepare("SELECT COUNT(*) FROM mod_docuinmo_phases WHERE operacion_tipo = 'ALL' AND slug = ?");
    while (true) {
        $stChk->execute([$slug]);
        if ((int)$stChk->fetchColumn() === 0) break;
        $slug = $base . '_' . $i++;
        if ($i > 50) break;
    }

    $stOrd = $pdo->prepare("SELECT COALESCE(MAX(orden), 0) + 10 FROM mod_docuinmo_phases WHERE operacion_tipo = 'ALL'");
    $stOrd->execute();
    $orden = (int)$stOrd->fetchColumn();
    $pdo->prepare("INSERT INTO mod_docuinmo_phases (operacion_tipo, slug, label, color, orden, visible, is_final, is_system)
                   VALUES ('ALL', ?, ?, ?, ?, 1, 0, 0)")
        ->execute([$slug, $label, $color, $orden]);
    return ['ok' => true, 'message' => 'Fase genérica añadida.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear la fase.'];
}
