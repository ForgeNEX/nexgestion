<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$nombre = trim($_POST['nombre'] ?? '');
$id = (int)($_POST['id'] ?? 0);

if ($nombre === '') return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
if (strlen($nombre) > 100) return ['ok' => false, 'error' => 'El nombre no puede exceder 100 caracteres.'];

// Generate slug from nombre
$slug = mb_strtolower(preg_replace('/[^a-z0-9]+/i', '_', $nombre), 'UTF-8');
$slug = trim($slug, '_');

if ($slug === '') return ['ok' => false, 'error' => 'No se pudo generar un slug válido.'];

try {
    if ($id > 0) {
        // Update existing: solo el nombre. El slug se mantiene estable porque
        // prov_documentos.tipo referencia el slug y cambiarlo rompería esos vínculos.
        $st = $pdo->prepare('SELECT id FROM prov_tipos_documento WHERE id=?');
        $st->execute([$id]);
        if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Tipo no encontrado.'];
        $st = $pdo->prepare('UPDATE prov_tipos_documento SET nombre=? WHERE id=?');
        $st->execute([$nombre, $id]);
        return ['ok' => true, 'message' => 'Tipo de documento actualizado.'];
    } else {
        // Check if slug already exists
        $st = $pdo->prepare('SELECT id FROM prov_tipos_documento WHERE slug=?');
        $st->execute([$slug]);
        if ($st->fetchColumn()) {
            // Deduplicate slug
            $counter = 2;
            $original_slug = $slug;
            while (true) {
                $new_slug = $original_slug . '_' . $counter;
                $st->execute([$new_slug]);
                if (!$st->fetchColumn()) {
                    $slug = $new_slug;
                    break;
                }
                $counter++;
            }
        }
        // Insert new (al final de la lista: los seeds usan orden 10..50)
        $orden = (int)$pdo->query('SELECT COALESCE(MAX(orden),0)+10 FROM prov_tipos_documento')->fetchColumn();
        $st = $pdo->prepare('INSERT INTO prov_tipos_documento (nombre, slug, orden) VALUES (?,?,?)');
        $st->execute([$nombre, $slug, $orden]);
        return ['ok' => true, 'message' => 'Tipo de documento creado.'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar el tipo: ' . $e->getMessage()];
}
