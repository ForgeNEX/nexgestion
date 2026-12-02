<?php
/** Alta / edición de un artículo del catálogo (equipo, material, herramienta, EPI). POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_almacen.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$in = static fn(string $k): string => trim((string) ($_POST[$k] ?? ''));
$id = (int) ($_POST['id'] ?? 0);
$previo = $id > 0 ? tec_articulo($pdo, $id) : null;
if ($id > 0 && !$previo) {
    return ['ok' => false, 'error' => 'El artículo no existe.'];
}
$codigo = mb_strtoupper(mb_substr(preg_replace('/\s+/', '-', $in('codigo')) ?? '', 0, 60));
$nombre = mb_substr($in('nombre'), 0, 160);
if ($codigo === '' || $nombre === '') {
    return ['ok' => false, 'error' => 'Código y nombre son obligatorios.'];
}
$cat = $in('categoria') ?: 'material';
if (!isset(tec_articulo_categorias()[$cat])) {
    return ['ok' => false, 'error' => 'Categoría no válida.'];
}
$serial = !empty($_POST['serializado']) ? 1 : 0;
$prop = $in('propiedad') === 'operadora' ? 'operadora' : 'empresa';
$st = $pdo->prepare('SELECT id FROM tec_articulos WHERE UPPER(codigo) = :c AND id <> :id');
$st->execute([':c' => $codigo, ':id' => $id]);
if ($st->fetchColumn()) {
    return ['ok' => false, 'error' => 'Ya existe un artículo con el código ' . $codigo . '.'];
}
if ($previo && (int) $previo['serializado'] !== $serial) {
    $c1 = $pdo->prepare('SELECT COUNT(*) FROM tec_equipos WHERE articulo_id = :a1');
    $c1->execute([':a1' => $id]);
    $c2 = $pdo->prepare('SELECT COUNT(*) FROM tec_stock WHERE articulo_id = :a2 AND cantidad <> 0');
    $c2->execute([':a2' => $id]);
    if ((int) $c1->fetchColumn() + (int) $c2->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'No se puede cambiar «serializado» con existencias registradas.'];
    }
}
$cad = (int) ($_POST['caducidad_meses'] ?? 0);
$opId = (int) ($_POST['operadora_id'] ?? 0);
$vals = [
    ':cod' => $codigo, ':nom' => $nombre, ':cat' => $cat, ':ser' => $serial, ':uni' => mb_substr($in('unidad') ?: 'ud', 0, 20),
    ':min' => max(0, tec_num($_POST['stock_minimo'] ?? 0)), ':cos' => max(0, tec_cents($_POST['coste'] ?? '0')), ':pro' => $prop,
    ':op' => $prop === 'operadora' && $opId > 0 ? $opId : null, ':cad' => $cad > 0 ? min($cad, 240) : null,
    ':act' => isset($_POST['activo']) ? ((int) $_POST['activo'] === 1 ? 1 : 0) : (int) ($previo['activo'] ?? 1),
    ':not' => $in('notas') ?: null, ':u' => tec_now(),
];
if ($previo) {
    $vals[':id'] = $id;
    $pdo->prepare('UPDATE tec_articulos SET codigo = :cod, nombre = :nom, categoria = :cat, serializado = :ser, unidad = :uni, stock_minimo = :min, coste_cents = :cos, propiedad = :pro, operadora_id = :op, caducidad_meses = :cad, activo = :act, notas = :not, updated_at = :u WHERE id = :id')
        ->execute($vals);
    tec_log($pdo, 'articulo', $id, 'editar', $codigo);
    return ['ok' => true, 'message' => 'Artículo actualizado.', 'id' => $id];
}
$vals[':c'] = tec_now();
$pdo->prepare('INSERT INTO tec_articulos (codigo, nombre, categoria, serializado, unidad, stock_minimo, coste_cents, propiedad, operadora_id, caducidad_meses, activo, notas, created_at, updated_at)
    VALUES (:cod, :nom, :cat, :ser, :uni, :min, :cos, :pro, :op, :cad, :act, :not, :c, :u)')->execute($vals);
$nuevo = (int) $pdo->lastInsertId();
tec_log($pdo, 'articulo', $nuevo, 'crear', $codigo);
return ['ok' => true, 'message' => 'Artículo creado.', 'id' => $nuevo];
