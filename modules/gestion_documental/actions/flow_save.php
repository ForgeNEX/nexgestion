<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Gestión Documental · Flujos personalizados (custom operation types).
 *
 * Operaciones soportadas vía POST['op']:
 *   - sin op / 'create'      → alta de flujo
 *   - 'update'               → renombrar
 *   - 'toggle_visibility'    → conmutar visibilidad
 *   - 'delete'               → eliminar (solo custom, no built-in)
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$op    = gd_post_str('op');
$id    = gd_post_int('id');
$label = gd_post_str('label');

// ── toggle_visibility ────────────────────────────────────────────────────
if ($op === 'toggle_visibility') {
    if ($id <= 0) return ['ok' => false, 'error' => 'Flujo inválido.'];
    try {
        $st = $pdo->prepare("SELECT visible, label FROM mod_gestdoc_custom_flows WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => false, 'error' => 'Flujo no encontrado.'];
        $newVis = ((int)$row['visible']) === 1 ? 0 : 1;
        $pdo->prepare("UPDATE mod_gestdoc_custom_flows SET visible = ? WHERE id = ?")->execute([$newVis, $id]);
        return ['ok' => true, 'message' => 'Flujo «' . (string)$row['label'] . '» ' . ($newVis ? 'visible' : 'oculto') . '.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo cambiar la visibilidad.'];
    }
}

// ── delete ──────────────────────────────────────────────────────────────
if ($op === 'delete') {
    if ($id <= 0) return ['ok' => false, 'error' => 'Flujo inválido.'];
    try {
        // Obtener el slug para limpiar también las fases de ese flujo
        $st = $pdo->prepare("SELECT slug FROM mod_gestdoc_custom_flows WHERE id = ?");
        $st->execute([$id]);
        $slug = (string)$st->fetchColumn();
        if ($slug === '') return ['ok' => false, 'error' => 'Flujo no encontrado.'];
        // Comprobar que no haya expedientes asignados
        $stUse = $pdo->prepare("SELECT COUNT(*) FROM mod_gestdoc_expedientes WHERE operacion_tipo = ?");
        $stUse->execute([$slug]);
        if ((int)$stUse->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Hay expedientes usando este flujo. Reasígnalos primero.'];
        }
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM mod_gestdoc_phases WHERE operacion_tipo = ?")->execute([$slug]);
        $pdo->prepare("DELETE FROM mod_gestdoc_templates WHERE operacion_tipo = ?")->execute([$slug]);
        $pdo->prepare("DELETE FROM mod_gestdoc_custom_flows WHERE id = ?")->execute([$id]);
        $pdo->commit();
        return ['ok' => true, 'message' => 'Flujo eliminado.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se pudo eliminar.'];
    }
}

// ── update ──────────────────────────────────────────────────────────────
if ($op === 'update') {
    if ($id <= 0)      return ['ok' => false, 'error' => 'Flujo inválido.'];
    if ($label === '') return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
    try {
        $pdo->prepare("UPDATE mod_gestdoc_custom_flows SET label = ? WHERE id = ?")->execute([$label, $id]);
        return ['ok' => true, 'message' => 'Flujo actualizado.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo actualizar.'];
    }
}

// ── create ──────────────────────────────────────────────────────────────
if ($label === '') return ['ok' => false, 'error' => 'El nombre del flujo es obligatorio.'];

$slugRaw = gd_post_str('slug');
$slug    = preg_replace('/[^A-Za-z0-9_]+/', '_', $slugRaw !== '' ? $slugRaw : gd_strip_accents($label));
$slug    = strtoupper(trim((string)$slug, '_'));
if ($slug === '') $slug = 'FLUJO_' . time();

// Bloquear colisiones con los slugs base
$reserved = ['GENERAL','ALL'];
if (in_array($slug, $reserved, true)) {
    $slug = $slug . '_CUSTOM';
}

try {
    // Si ya existe, añadir sufijo numérico
    $base = $slug; $i = 2;
    $stChk = $pdo->prepare("SELECT COUNT(*) FROM mod_gestdoc_custom_flows WHERE slug = ?");
    while (true) {
        $stChk->execute([$slug]);
        if ((int)$stChk->fetchColumn() === 0) break;
        $slug = $base . '_' . $i++;
        if ($i > 50) break;
    }
    $stOrd = $pdo->query("SELECT COALESCE(MAX(orden), 0) + 10 FROM mod_gestdoc_custom_flows");
    $orden = (int)$stOrd->fetchColumn();

    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO mod_gestdoc_custom_flows (slug, label, orden, visible) VALUES (?, ?, ?, 1)")
        ->execute([$slug, $label, $orden]);

    // ── Fases iniciales: copiadas de un flujo existente o set mínimo ──────
    // Sin esto el flujo nace inutilizable (kanban vacío, sin fase inicial).
    $copyFrom = strtoupper(gd_post_str('copy_from', 'GENERAL'));
    $seeded   = 0;
    if ($copyFrom !== '' && $copyFrom !== 'NONE') {
        $stSrc = $pdo->prepare("SELECT slug, label, color, orden, is_final FROM mod_gestdoc_phases WHERE operacion_tipo = ? ORDER BY orden ASC, id ASC");
        $stSrc->execute([$copyFrom]);
        $stInsPh = $pdo->prepare("INSERT INTO mod_gestdoc_phases (operacion_tipo, slug, label, color, orden, is_final, is_system) VALUES (?,?,?,?,?,?,0)");
        foreach (($stSrc->fetchAll(PDO::FETCH_ASSOC) ?: []) as $p) {
            $stInsPh->execute([$slug, (string)$p['slug'], (string)$p['label'], (string)$p['color'], (int)$p['orden'], (int)$p['is_final']]);
            $seeded++;
        }
    }
    if ($seeded === 0 && $copyFrom !== 'NONE') {
        $defaults = [
            ['APERTURA','Apertura','blue',10,0],
            ['EN_CURSO','En curso','amber',20,0],
            ['REVISION','Revisión','violet',30,0],
            ['CERRADO','Cerrado','emerald',40,1],
        ];
        $stInsPh = $pdo->prepare("INSERT INTO mod_gestdoc_phases (operacion_tipo, slug, label, color, orden, is_final, is_system) VALUES (?,?,?,?,?,?,0)");
        foreach ($defaults as $p) { $stInsPh->execute([$slug, $p[0], $p[1], $p[2], $p[3], $p[4]]); $seeded++; }
    }
    $pdo->commit();

    $msg = 'Flujo «' . $label . '» creado';
    $msg .= $seeded > 0 ? " con {$seeded} fases iniciales. Ajusta sus fases y checklist abajo." : ' (sin fases: añádelas abajo).';
    return ['ok' => true, 'message' => $msg];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'No se pudo crear el flujo.'];
}
