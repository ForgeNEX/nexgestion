<?php
/**
 * FLOTA · Acción estado_save — crea o actualiza un estado del ciclo de vida.
 * Crear (sin id): clave slug única generada del nombre (server-side), es_sistema=0.
 * Actualizar: en estados de sistema (es_sistema=1) SOLO nombre/color/orden/activo
 * — la clave NUNCA se toca (las reglas de negocio dependen de ella).
 * Valida: nombre no vacío ni duplicado, color dentro de los tokens de
 * fl_color_classes.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$color  = trim((string)($_POST['color'] ?? 'slate'));
$orden  = (int)($_POST['orden'] ?? 0);
$activo = (int)($_POST['activo'] ?? 1) ? 1 : 0;

// Tokens válidos de fl_color_classes (includes/ui.php) — misma lista, mismo orden.
$tokensValidos = ['emerald', 'teal', 'blue', 'sky', 'indigo', 'violet', 'purple', 'fuchsia',
                  'lime', 'amber', 'orange', 'yellow', 'red', 'rose', 'slate'];

if ($nombre === '') {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre del estado no puede estar vacío.']);
}
if (mb_strlen($nombre) > 120) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre del estado es demasiado largo (máx. 120 caracteres).']);
}
if (!in_array($color, $tokensValidos, true)) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El color «' . $color . '» no es válido. Elige uno de la paleta.']);
}

// Nombre duplicado (case-insensitive, excluyendo la propia fila al editar).
$st = $pdo->prepare('SELECT COUNT(*) FROM fl_estados WHERE LOWER(nombre) = LOWER(?) AND id <> ?');
$st->execute([$nombre, $id]);
if ((int)$st->fetchColumn() > 0) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ya existe otro estado llamado «' . $nombre . '».']);
}

if ($id > 0) {
    // ── Actualizar ───────────────────────────────────────────────────────────
    $estado = fl_fetch('fl_estados', $id);
    if (!$estado) {
        return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El estado no existe.']);
    }
    // Tanto en sistema como en custom la clave es inmutable: solo estos 4 campos.
    $pdo->prepare('UPDATE fl_estados SET nombre = ?, color = ?, orden = ?, activo = ? WHERE id = ?')
        ->execute([$nombre, $color, $orden, $activo, $id]);
    return fl_action_respond([
        'ok'  => true,
        'id'  => $id,
        'msg' => 'Estado «' . $nombre . '» actualizado.',
    ]);
}

// ── Crear (siempre custom: es_sistema=0, clave slug única desde el nombre) ──
$base = strtolower(strtr($nombre, [
    'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
    'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
]));
$base = trim((string)preg_replace('/[^a-z0-9]+/', '_', $base), '_');
if ($base === '') $base = 'estado';
$base = substr($base, 0, 50);

$clave = $base;
$sufijo = 2;
$chk = $pdo->prepare('SELECT COUNT(*) FROM fl_estados WHERE clave = ?');
while (true) {
    $chk->execute([$clave]);
    if (!(int)$chk->fetchColumn()) break;
    $clave = $base . '_' . $sufijo++;
}

if ($orden <= 0) {
    $orden = (int)$pdo->query('SELECT COALESCE(MAX(orden), 0) FROM fl_estados')->fetchColumn() + 10;
}

$pdo->prepare('INSERT INTO fl_estados (clave, nombre, color, orden, es_sistema, activo) VALUES (?,?,?,?,0,?)')
    ->execute([$clave, $nombre, $color, $orden, $activo]);
$nuevoId = (int)$pdo->lastInsertId();

return fl_action_respond([
    'ok'    => true,
    'id'    => $nuevoId,
    'clave' => $clave,
    'msg'   => 'Estado «' . $nombre . '» creado.',
]);
