<?php
declare(strict_types=1);
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
$validated = cm_validar_mantenimiento($_POST);
if (!$validated['ok']) { return ['ok' => false, 'error' => $validated['error']]; }
try { cm_crear($pdo, $validated['data']); return ['ok' => true, 'message' => 'Mantenimiento creado correctamente.']; }
catch (Throwable) { return ['ok' => false, 'error' => 'No se pudo crear el mantenimiento.']; }
