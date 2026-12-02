<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/documentos_helper.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$provId = (int)($_POST['proveedor_id'] ?? 0);
$tipo   = trim($_POST['tipo'] ?? 'otro');
if ($provId <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

// Validate tipo against database
$validTipos = [];
try {
    $st = $pdo->query('SELECT slug FROM prov_tipos_documento');
    $validTipos = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'slug');
} catch (Throwable $e) {}

if (!in_array($tipo, $validTipos, true)) $tipo = 'otro';
if (empty($_FILES['archivo']['name'])) return ['ok' => false, 'error' => 'No se seleccionó ningún archivo.'];

$file     = $_FILES['archivo'];
$maxSize  = 20 * 1024 * 1024;
if ($file['size'] > $maxSize) return ['ok' => false, 'error' => 'Archivo demasiado grande (máx 20 MB).'];

$ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$allowed  = ['pdf','jpg','jpeg','png','gif','webp','doc','docx','xls','xlsx','csv','zip'];
if (!in_array($ext, $allowed, true)) return ['ok' => false, 'error' => 'Tipo de archivo no permitido.'];

// Carpeta de mediateca del core (README_MEDIOS.md §4): uploads/media/<entidad>/<id>/
$uploadDir = prov_documentos_root() . '/uploads/media/proveedores/' . $provId . '/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

$safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($file['name']));
$fileName = date('Ymd_His') . '_' . $safeName;
$destPath = $uploadDir . $fileName;
$rutaRelativa = 'uploads/media/proveedores/' . $provId . '/' . $fileName;

if (!move_uploaded_file($file['tmp_name'], $destPath)) return ['ok' => false, 'error' => 'Error al guardar el archivo.'];

try {
    $st = $pdo->prepare('INSERT INTO prov_documentos (proveedor_id, tipo, nombre_archivo, ruta_archivo, tamano_bytes, subido_por) VALUES (?,?,?,?,?,?)');
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $st->execute([$provId, $tipo, $safeName, $rutaRelativa, $file['size'], $userId ?: null]);

    // Indexar también en la mediateca del core (core_media), para que el
    // documento aparezca en el módulo Medios además de en la ficha del
    // proveedor. Best-effort: el esquema real de core_media puede tener más
    // columnas que el preview; si el INSERT amplio falla, se reintenta con
    // el mínimo común. Nunca debe romper la subida si la mediateca no encaja.
    try {
        $stProv = $pdo->prepare('SELECT nombre FROM prov_proveedores WHERE id = ?');
        $stProv->execute([$provId]);
        $provNombre = (string)($stProv->fetchColumn() ?: ('Proveedor #' . $provId));
        $mimeMap = ['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png',
            'gif'=>'image/gif','webp'=>'image/webp','csv'=>'text/csv','zip'=>'application/zip',
            'doc'=>'application/msword','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls'=>'application/vnd.ms-excel','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';
        try {
            $pdo->prepare('INSERT INTO core_media (entity_type, entity_id, file_name, path, mime_type, access_scope) VALUES (?,?,?,?,?,?)')
                ->execute(['proveedores', $provId, $provNombre . ' · ' . $safeName, $rutaRelativa, $mime, 'proveedores']);
        } catch (Throwable $eWide) {
            $pdo->prepare('INSERT INTO core_media (entity_type, entity_id, file_name) VALUES (?,?,?)')
                ->execute(['proveedores', $provId, $provNombre . ' · ' . $safeName]);
        }
    } catch (Throwable $eMedia) {}

    if (function_exists('core_notify')) {
        try {
            $stP = $pdo->prepare('SELECT created_by, nombre FROM prov_proveedores WHERE id = ?');
            $stP->execute([$provId]);
            $prov = $stP->fetch(PDO::FETCH_ASSOC);
            $destino = (int)($prov['created_by'] ?? 0);
            if ($prov && $destino > 0 && $destino !== $userId) {
                core_notify($destino, 'Nuevo documento subido para ' . $prov['nombre'] . ': ' . $safeName, 'info',
                    'router.php?view=proveedores_perfil&id=' . $provId . '&tab=documentos',
                    ['module' => 'proveedores', 'entity_type' => 'documento', 'entity_id' => $provId]);
            }
        } catch (Throwable $e) {}
    }

    return ['ok' => true, 'message' => 'Documento subido correctamente.'];
} catch (Throwable $e) {
    @unlink($destPath);
    return ['ok' => false, 'error' => 'Error al registrar el documento.'];
}
