<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

// Crea una sección personalizada de la ficha de proveedor (prov_profile_sections).
// La UI de Ajustes lista las secciones desde esa tabla y perfil.php lee su visibilidad.
$nombre = trim($_POST['nombre'] ?? '');
$icono  = trim($_POST['icono'] ?? '');
$orden  = (int)($_POST['orden'] ?? 0);

if ($nombre === '') return ['ok' => false, 'error' => 'El nombre de la sección es obligatorio.'];
if (mb_strlen($nombre) > 100) return ['ok' => false, 'error' => 'El nombre no puede exceder 100 caracteres.'];
if (mb_strlen($icono) > 10) $icono = mb_substr($icono, 0, 10);

$slugBase = @iconv('UTF-8', 'ASCII//TRANSLIT', $nombre);
if ($slugBase === false || $slugBase === '') $slugBase = $nombre;
$slug = preg_replace('/[^a-z0-9_]/', '_', strtolower($slugBase));
$slug = preg_replace('/_+/', '_', trim((string)$slug, '_'));
if ($slug === '' || $slug === null) $slug = 'seccion_' . time();

try {
    // Slug único (las secciones de sistema también viven aquí)
    $base = $slug; $i = 1;
    while (true) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM prov_profile_sections WHERE slug = ?');
        $st->execute([$slug]);
        if ((int)$st->fetchColumn() === 0) break;
        $slug = $base . '_' . $i++;
    }
    if ($orden <= 0) {
        $orden = (int)$pdo->query('SELECT COALESCE(MAX(orden),0)+1 FROM prov_profile_sections')->fetchColumn();
    }
    $pdo->prepare('INSERT INTO prov_profile_sections (slug, nombre, icono, orden, visible, is_system) VALUES (?,?,?,?,1,0)')
        ->execute([$slug, mb_substr($nombre, 0, 100), $icono !== '' ? $icono : null, $orden]);
    return ['ok' => true, 'message' => 'Sección «' . $nombre . '» creada. Configura sus campos desde el botón Config.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al crear la sección.'];
}
