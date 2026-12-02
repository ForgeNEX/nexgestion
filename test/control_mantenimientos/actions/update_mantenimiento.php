<?php
declare(strict_types=1);
require __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
$id = (int) ($_POST['id'] ?? 0);
if ($id < 1) { return ['ok' => false, 'error' => 'El mantenimiento indicado no es válido.']; }
$validated = cm_validar_mantenimiento($_POST);
if (!$validated['ok']) { return ['ok' => false, 'error' => $validated['error']]; }
try { if (cm_obtener_mantenimiento($pdo, $id) === null) { return ['ok' => false, 'error' => 'El mantenimiento no existe.']; } cm_actualizar($pdo, $id, $validated['data']); return ['ok' => true, 'message' => 'Mantenimiento actualizado correctamente.']; }
catch (Throwable) { return ['ok' => false, 'error' => 'No se pudo actualizar el mantenimiento.']; }
