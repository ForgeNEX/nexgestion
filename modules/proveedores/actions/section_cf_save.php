<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar', 'prov_section_settings.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$id         = (int)($_POST['id'] ?? 0);
$seccion    = trim($_POST['seccion'] ?? '');
$campoLabel = trim($_POST['campo_label'] ?? '');
$campoTipo  = trim($_POST['campo_tipo'] ?? 'text');
$requerido  = isset($_POST['requerido']) ? 1 : 0;

$opcionesRaw = $_POST['opciones'] ?? [];
if (is_string($opcionesRaw)) {
    $opciones = trim($opcionesRaw) !== '' ? trim($opcionesRaw) : '';
} else {
    $filtered = array_filter(array_map('trim', (array)$opcionesRaw));
    $opciones = !empty($filtered) ? implode('||', $filtered) : '';
}

$allowedSections = ['datos', 'contactos', 'productos', 'pedidos', 'documentos', 'evaluacion'];
try {
    $st = $pdo->query('SELECT slug FROM prov_profile_sections');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if (!in_array($slug, $allowedSections, true)) $allowedSections[] = $slug;
    }
} catch (Throwable $e) {}

$allowedTipos = ['text', 'number', 'date', 'dropdown', 'textarea', 'checkbox', 'email', 'url', 'phone', 'file'];

if (!in_array($seccion, $allowedSections, true)) return ['ok' => false, 'error' => 'Sección no válida.'];
if ($campoLabel === '') return ['ok' => false, 'error' => 'El nombre del campo es obligatorio.'];
if (!in_array($campoTipo, $allowedTipos, true)) return ['ok' => false, 'error' => 'Tipo de campo no válido.'];
if ($campoTipo === 'dropdown' && $opciones === '') return ['ok' => false, 'error' => 'Los campos desplegables necesitan al menos una opción.'];

$campoNombre = 'cf_' . preg_replace('/[^a-z0-9_]/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $campoLabel)));
$campoNombre = preg_replace('/_+/', '_', trim($campoNombre, '_'));

try {
    if ($id > 0) {
        $st = $pdo->prepare('SELECT id FROM prov_section_cf WHERE id = ?');
        $st->execute([$id]);
        if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Campo no encontrado.'];

        $pdo->prepare('UPDATE prov_section_cf SET campo_label=?, campo_tipo=?, requerido=?, opciones=? WHERE id=?')
            ->execute([mb_substr($campoLabel, 0, 200), $campoTipo, $requerido, $campoTipo === 'dropdown' ? $opciones : null, $id]);
        return ['ok' => true, 'message' => 'Campo personalizado actualizado.'];
    } else {
        $base = $campoNombre; $i = 1;
        while (true) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM prov_section_cf WHERE seccion=? AND campo_nombre=?');
            $st->execute([$seccion, $campoNombre]);
            if ((int)$st->fetchColumn() === 0) break;
            $campoNombre = $base . '_' . $i++;
        }
        $st = $pdo->prepare('SELECT COALESCE(MAX(orden),0)+1 FROM prov_section_cf WHERE seccion=?');
        $st->execute([$seccion]);
        $orden = (int)($st->fetchColumn() ?: 1);

        $pdo->prepare('INSERT INTO prov_section_cf (seccion, campo_nombre, campo_label, campo_tipo, requerido, opciones, orden) VALUES (?,?,?,?,?,?,?)')
            ->execute([$seccion, mb_substr($campoNombre, 0, 100), mb_substr($campoLabel, 0, 200), $campoTipo, $requerido, $campoTipo === 'dropdown' ? $opciones : null, $orden]);
        return ['ok' => true, 'message' => 'Campo personalizado creado correctamente.'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar el campo personalizado.'];
}
