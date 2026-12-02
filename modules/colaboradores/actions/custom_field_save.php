<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['col_section_settings.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'col_section_settings.gestionar', $groupId)
    : false;
if (!$isAdmin) return ['ok' => false, 'error' => 'Acceso denegado.'];

$id          = (int)($_POST['id'] ?? 0);
$seccion     = trim($_POST['seccion'] ?? '');
$campoLabel  = trim($_POST['campo_label'] ?? '');
$campoTipo   = trim($_POST['campo_tipo'] ?? 'text');
$requerido   = isset($_POST['requerido']) ? 1 : 0;

// Handle opciones: either as array or legacy comma-separated string
$opcionesRaw = $_POST['opciones'] ?? [];
if (is_string($opcionesRaw)) {
    $opcionesRaw = trim($opcionesRaw);
    $opciones = $opcionesRaw !== '' ? $opcionesRaw : '';
} else {
    $filteredOpciones = array_map('trim', (array)$opcionesRaw);
    $filteredOpciones = array_filter($filteredOpciones, fn($v) => $v !== '');
    $opciones = !empty($filteredOpciones) ? implode('||', $filteredOpciones) : '';
}

$allowedSections = ['perfil', 'empresa', 'rol', 'contratos', 'evaluacion', 'facturacion', 'dashboard', 'clientes'];
try {
    $st = $pdo->query('SELECT slug FROM col_profile_sections');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if (!in_array($slug, $allowedSections, true)) $allowedSections[] = $slug;
    }
} catch (Throwable $e) {}

$allowedTipos = ['text', 'number', 'date', 'dropdown', 'textarea', 'checkbox'];

if (!in_array($seccion, $allowedSections, true)) return ['ok' => false, 'error' => 'Sección no válida.'];
if ($campoLabel === '') return ['ok' => false, 'error' => 'El nombre del campo es obligatorio.'];
if (!in_array($campoTipo, $allowedTipos, true)) return ['ok' => false, 'error' => 'Tipo de campo no válido.'];
if ($campoTipo === 'dropdown' && $opciones === '') return ['ok' => false, 'error' => 'Los campos desplegables necesitan al menos una opción.'];

// Generate field name slug
$campoNombre = 'cf_' . preg_replace('/[^a-z0-9_]/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $campoLabel)));
$campoNombre = preg_replace('/_+/', '_', trim($campoNombre, '_'));

try {
    if ($id > 0) {
        // Update (label, tipo, requerido, opciones only; nombre stays to avoid data issues)
        $st = $pdo->prepare('SELECT id FROM col_custom_fields WHERE id = ?');
        $st->execute([$id]);
        if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Campo no encontrado.'];

        $pdo->prepare('UPDATE col_custom_fields SET campo_label=?, campo_tipo=?, requerido=?, opciones=? WHERE id=?')->execute([
            mb_substr($campoLabel, 0, 200),
            $campoTipo,
            $requerido,
            $campoTipo === 'dropdown' ? $opciones : null,
            $id,
        ]);
        return ['ok' => true, 'message' => 'Campo personalizado actualizado.'];
    } else {
        // Create: ensure unique campo_nombre within section
        $base = $campoNombre; $i = 1;
        while (true) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM col_custom_fields WHERE seccion=? AND campo_nombre=?');
            $st->execute([$seccion, $campoNombre]);
            if ((int)$st->fetchColumn() === 0) break;
            $campoNombre = $base . '_' . $i++;
        }
        $st = $pdo->prepare('SELECT COALESCE(MAX(orden),0)+1 FROM col_custom_fields WHERE seccion=?');
        $st->execute([$seccion]);
        $orden = (int)($st->fetchColumn() ?: 1);

        $pdo->prepare('INSERT INTO col_custom_fields (seccion, campo_nombre, campo_label, campo_tipo, requerido, opciones, orden) VALUES (?,?,?,?,?,?,?)')->execute([
            $seccion,
            mb_substr($campoNombre, 0, 100),
            mb_substr($campoLabel, 0, 200),
            $campoTipo,
            $requerido,
            $campoTipo === 'dropdown' ? $opciones : null,
            $orden,
        ]);
        return ['ok' => true, 'message' => 'Campo personalizado creado correctamente.'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar el campo personalizado.'];
}
