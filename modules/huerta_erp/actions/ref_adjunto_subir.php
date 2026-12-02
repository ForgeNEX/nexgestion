<?php
/**
 * Reformas: sube uno o varios adjuntos (campo `fichero` o `fichero[]`) de un tipo
 * (foto antes/después, parte firmado, presupuesto…). Se guardan con
 * tec_guardar_subida() en el área 'reformas' (fuera del paquete).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$ordenId = (int) ($_POST['orden_id'] ?? 0);
$o = tec_ref_orden($pdo, $ordenId);
if (!$o) { return ['ok' => false, 'error' => 'Orden de reformas no encontrada.']; }
$tipo = (string) ($_POST['tipo'] ?? '');
if (!array_key_exists($tipo, tec_adjunto_tipos())) { return ['ok' => false, 'error' => 'Selecciona el tipo de adjunto.']; }

$f = $_FILES['fichero'] ?? null;
$lista = [];
if (is_array($f) && is_array($f['name'] ?? null)) {
    foreach (array_keys($f['name']) as $k) {
        $lista[] = ['name' => $f['name'][$k], 'tmp_name' => $f['tmp_name'][$k], 'error' => $f['error'][$k], 'size' => $f['size'][$k], 'type' => $f['type'][$k] ?? ''];
    }
} elseif (is_array($f)) {
    $lista[] = $f;
}
$lista = array_values(array_filter($lista, static fn($x) => (int) ($x['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
if ($lista === []) { return ['ok' => false, 'error' => 'Selecciona al menos un fichero.']; }
if (count($lista) > 20) { return ['ok' => false, 'error' => 'Máximo 20 ficheros por envío.']; }

$mimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif', 'application/pdf'];
$ok = 0;
$errores = [];
foreach ($lista as $file) {
    try {
        $s = tec_guardar_subida($file, 'reformas', $mimes);
        $pdo->prepare('INSERT INTO tec_orden_adjuntos (orden_id, tipo, ruta, nombre, mime, created_by, created_at) VALUES (:o, :t, :r, :n, :m, :by, :c)')
            ->execute([':o' => $ordenId, ':t' => $tipo, ':r' => $s['ruta'], ':n' => $s['nombre'], ':m' => $s['mime'], ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
        $ok++;
    } catch (Throwable $e) {
        $errores[] = (string) ($file['name'] ?? 'fichero') . ': ' . $e->getMessage();
    }
}
if ($ok === 0) { return ['ok' => false, 'error' => implode(' ', $errores) ?: 'No se pudo subir el fichero.']; }
tec_log($pdo, 'orden', $ordenId, 'ref_adjunto', $ok . ' × ' . tec_adjunto_tipos()[$tipo]);
return ['ok' => true, 'message' => $ok === 1 ? 'Adjunto subido.' : "$ok adjuntos subidos." . ($errores ? ' Con errores: ' . implode(' ', $errores) : '')];
