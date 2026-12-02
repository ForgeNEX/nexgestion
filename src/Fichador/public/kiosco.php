<?php

declare(strict_types=1);

if (!defined('CRM_PUBLIC_ROUTE_CONTEXT')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../actions/_schema.php';
require_once __DIR__ . '/../actions/_channel_policy.php';
require_once __DIR__ . '/../actions/_kiosk_auth.php';
require_once __DIR__ . '/../actions/_identity.php';
require_once __DIR__ . '/../actions/_geo_check.php';
require_once __DIR__ . '/../actions/_clock_persistence.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    exit;
}
header('Cache-Control: no-store, private');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
$nonce = base64_encode(random_bytes(16));
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'nonce-{$nonce}'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

fichador_ensure_schema($pdo);
$enabled = fichador_clock_channel_enabled($pdo, 'kiosk');
$geoSettings = $pdo->query('SELECT geolocation_required, geofence_enabled FROM time_clock_settings ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
$geoRequired = (int) ($geoSettings['geolocation_required'] ?? 0) === 1 || (int) ($geoSettings['geofence_enabled'] ?? 0) === 1;
$message = '';
$success = false;
if ($method === 'POST') {
    app_require_same_origin_for_public_write('html');
    if (!$enabled) {
        http_response_code(403);
        $message = 'El fichaje por kiosco está desactivado.';
    } else {
        $clockType = strtolower(trim((string) ($_POST['clock_type'] ?? '')));
        $employeeCode = trim((string) ($_POST['employee_code'] ?? ''));
        $pin = trim((string) ($_POST['pin'] ?? ''));
        $userId = fichador_kiosk_worker($pdo, $employeeCode, $pin);
        if ($userId === null || !in_array($clockType, ['in', 'out', 'break_start', 'break_end'], true)) {
            http_response_code(422);
            $message = 'No se pudo registrar. Comprueba el código, PIN y tipo de fichaje.';
        } else {
            $identity = fichador_require_legal_identity($pdo, $userId);
            $rawGeo = [
                trim((string) ($_POST['latitude'] ?? '')),
                trim((string) ($_POST['longitude'] ?? '')),
                trim((string) ($_POST['accuracy_meters'] ?? '')),
            ];
            $geoValid = array_reduce($rawGeo, static fn (bool $ok, string $value): bool => $ok && ($value === '' || is_numeric($value)), true);
            $latitude = $geoValid && $rawGeo[0] !== '' ? (float) $rawGeo[0] : null;
            $longitude = $geoValid && $rawGeo[1] !== '' ? (float) $rawGeo[1] : null;
            $accuracy = $geoValid && $rawGeo[2] !== '' ? (float) $rawGeo[2] : null;
            $geoError = $geoValid ? fichador_clock_geo_error($pdo, $latitude, $longitude, $accuracy) : 'Ubicación inválida.';
            if (!$identity['ok'] || !is_array($identity['identity']) || $geoError !== null) {
                http_response_code(422);
                $message = $geoError ?? 'El perfil laboral no está habilitado para fichar.';
            } else {
                $snapshot = fichador_legal_identity_snapshot($identity['identity']);
                try {
                    $result = fichador_record_clock_entry($pdo, $userId, $clockType, [
                        'legal_name_snapshot' => $snapshot['name'],
                        'legal_document_snapshot' => $snapshot['document'],
                        'legal_identity_version' => 1,
                        'entry_source' => 'kiosk',
                        'latitude' => $latitude,
                        'longitude' => $longitude,
                        'accuracy_meters' => $accuracy,
                        'source_ip' => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64, 'UTF-8'),
                        'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255, 'UTF-8'),
                        'timezone' => 'UTC',
                        'new_shift' => (int) ($_POST['new_shift'] ?? 0) === 1 ? 1 : 0,
                    ]);
                    $success = ($result['ok'] ?? false) === true;
                    if ($success) {
                        $message = 'Fichaje registrado a las ' . date('H:i') . '. Conserva tu justificante: ' . substr((string) ($result['hash'] ?? ''), 0, 12);
                    } else {
                        http_response_code(422);
                        $message = (string) ($result['error'] ?? 'No se pudo registrar el fichaje.');
                    }
                } catch (Throwable $e) {
                    error_log('fichador kiosk: ' . $e->getMessage());
                    http_response_code(500);
                    $message = 'No se pudo registrar el fichaje. Comunícalo a RR. HH.';
                }
            }
        }
    }
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kiosco de fichaje</title>
    <style>body{font:1rem system-ui;margin:0;background:#f4f5f7;color:#172033;display:grid;place-items:center;min-height:100vh}main{width:min(92vw,32rem);padding:2rem;background:white;border:1px solid #d7dce3;border-radius:1rem}form{display:grid;gap:1rem}label{display:grid;gap:.3rem}input,select,button{font:inherit;padding:.8rem}button{background:#174a74;color:white;border:0;border-radius:.4rem}p[role=status]{padding:1rem;background:#edf3f8}</style>
</head>
<body><main>
    <h1>Kiosco de fichaje</h1>
    <?php if ($message !== ''): ?><p role="status"><?php echo $escape($message); ?></p><?php endif; ?>
    <?php if (!$enabled): ?>
        <p>El fichaje por kiosco está desactivado.</p>
    <?php else: ?>
        <form method="post" id="fichador-kiosk-form" autocomplete="off">
            <label>Código de empleado <input name="employee_code" required maxlength="40" autocomplete="off"></label>
            <label>PIN personal <input name="pin" type="password" required minlength="8" maxlength="8" inputmode="numeric" autocomplete="off"></label>
            <label>Operación <select name="clock_type"><option value="in">Entrada</option><option value="out">Salida</option><option value="break_start">Inicio de pausa</option><option value="break_end">Fin de pausa</option></select></label>
            <label><input type="checkbox" name="new_shift" value="1"> Nueva jornada; la anterior queda incompleta</label>
            <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy_meters">
            <button type="submit">Registrar fichaje</button>
        </form>
        <?php if ($geoRequired): ?><script nonce="<?php echo $escape($nonce); ?>">
        document.getElementById('fichador-kiosk-form').addEventListener('submit', function (event) {
            if (this.dataset.geoReady === '1') return;
            event.preventDefault();
            const form = this;
            if (!navigator.geolocation || !window.isSecureContext) { form.dataset.geoReady = '1'; form.requestSubmit(); return; }
            navigator.geolocation.getCurrentPosition(function (position) {
                form.elements.latitude.value = String(position.coords.latitude);
                form.elements.longitude.value = String(position.coords.longitude);
                form.elements.accuracy_meters.value = String(position.coords.accuracy);
                form.dataset.geoReady = '1'; form.requestSubmit();
            }, function () { form.dataset.geoReady = '1'; form.requestSubmit(); }, {enableHighAccuracy:true, timeout:10000, maximumAge:0});
        });
        </script><?php endif; ?>
    <?php endif; ?>
</main></body></html>
