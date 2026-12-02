<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$op = di_post_str('op'); // '', 'create', 'update', 'move_up', 'move_down'

$id     = di_post_int('id');
$opType = strtoupper(di_post_str('operacion_tipo'));
$label  = di_post_str('label');
$color  = di_post_str('color', 'blue');
$orden  = di_post_int('orden', 0);

if (!di_allowed_operacion($opType)) {
    return ['ok' => false, 'error' => 'Tipo de operación inválido.'];
}
if (!in_array($color, ['blue','indigo','violet','fuchsia','amber','orange','rose','emerald','slate'], true)) {
    $color = 'blue';
}

// ── move_up / move_down: intercambia orden con el vecino adyacente ────────
if (in_array($op, ['move_up', 'move_down'], true)) {
    if ($id <= 0) return ['ok' => false, 'error' => 'Fase inválida.'];
    try {
        $stCur = $pdo->prepare('SELECT id, operacion_tipo, orden FROM mod_docuinmo_phases WHERE id = ?');
        $stCur->execute([$id]);
        $cur = $stCur->fetch(PDO::FETCH_ASSOC);
        if (!$cur) return ['ok' => false, 'error' => 'Fase no encontrada.'];

        $cmp = $op === 'move_up' ? '<' : '>';
        $dir = $op === 'move_up' ? 'DESC' : 'ASC';
        $stNb = $pdo->prepare("SELECT id, orden FROM mod_docuinmo_phases
                               WHERE operacion_tipo = ? AND orden $cmp ?
                               ORDER BY orden $dir, id $dir LIMIT 1");
        $stNb->execute([(string)$cur['operacion_tipo'], (int)$cur['orden']]);
        $nb = $stNb->fetch(PDO::FETCH_ASSOC);
        if (!$nb) return ['ok' => true, 'message' => 'Ya está en el extremo.'];

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE mod_docuinmo_phases SET orden = ? WHERE id = ?')->execute([(int)$nb['orden'],  (int)$cur['id']]);
        $pdo->prepare('UPDATE mod_docuinmo_phases SET orden = ? WHERE id = ?')->execute([(int)$cur['orden'], (int)$nb['id']]);
        $pdo->commit();
        return ['ok' => true, 'message' => 'Orden actualizado.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se pudo reordenar.'];
    }
}

// ── update: edita label / color / orden de una fase existente ─────────────
if ($op === 'update' || $id > 0) {
    if ($id <= 0)            return ['ok' => false, 'error' => 'Fase inválida.'];
    if ($label === '')       return ['ok' => false, 'error' => 'Etiqueta obligatoria.'];
    try {
        if ($orden > 0) {
            $pdo->prepare('UPDATE mod_docuinmo_phases SET label = ?, color = ?, orden = ? WHERE id = ?')
                ->execute([$label, $color, $orden, $id]);
        } else {
            $pdo->prepare('UPDATE mod_docuinmo_phases SET label = ?, color = ? WHERE id = ?')
                ->execute([$label, $color, $id]);
        }
        return ['ok' => true, 'message' => 'Fase actualizada.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo actualizar la fase.'];
    }
}

// ── create: alta de fase nueva ────────────────────────────────────────────
if ($label === '') {
    return ['ok' => false, 'error' => 'La etiqueta es obligatoria.'];
}
// Slug: si lo manda el formulario lo usamos; si no, lo derivamos de la etiqueta.
$slugRaw = di_post_str('slug');
$slug    = preg_replace('/[^A-Za-z0-9_]+/', '_', $slugRaw !== '' ? $slugRaw : di_strip_accents($label));
$slug    = strtoupper(trim((string)$slug, '_'));
if ($slug === '') $slug = 'FASE_' . time();

try {
    // Si ya existe ese slug para ese tipo de operación, le añadimos sufijo numérico.
    $base = $slug;
    $i    = 2;
    $stChk = $pdo->prepare('SELECT COUNT(*) FROM mod_docuinmo_phases WHERE operacion_tipo = ? AND slug = ?');
    while (true) {
        $stChk->execute([$opType, $slug]);
        if ((int)$stChk->fetchColumn() === 0) break;
        $slug = $base . '_' . $i++;
        if ($i > 50) break;
    }

    $stOrd = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) + 10 FROM mod_docuinmo_phases WHERE operacion_tipo = ?');
    $stOrd->execute([$opType]);
    $newOrden = $orden > 0 ? $orden : (int)$stOrd->fetchColumn();
    $pdo->prepare('INSERT INTO mod_docuinmo_phases (operacion_tipo, slug, label, color, orden, is_final, is_system) VALUES (?,?,?,?,?,0,0)')
        ->execute([$opType, $slug, $label, $color, $newOrden]);
    return ['ok' => true, 'message' => 'Fase añadida.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear la fase.'];
}
