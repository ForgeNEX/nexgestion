<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · dup_forzar.
 *
 * SOLO ADMINISTRADOR (BUILD_SPEC §3.1 y §3.2): autoriza crear una captación
 * pese a existir una coincidencia BLOQUEANTE (registro vivo de otro comercial).
 * Devuelve un token de forzado — mismo esquema firmado que `dup_confirmar` —
 * que `captacion_save` exige para saltarse el bloqueo, y deja el rastro
 * obligatorio: `cv_duplicados` con resultado `forzado_admin` y `cv_auditoria`.
 *
 * El bloqueo del navegador NO es la protección: `captacion_save` vuelve a
 * ejecutar `cv_dup_buscar` en servidor y sin este token rechaza el alta.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_form.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

if (!cv_es_admin()) {
    return cv_action_respond([
        'ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede forzar la creación de una captación duplicada.',
    ]);
}

// ═══════════════════════════════════════════════════════════════════════════
// TOKENS DE DUPLICADO (idénticos a dup_confirmar.php; cada acción es un
// fichero autónomo y no se puede añadir un include nuevo a includes/).
// ═══════════════════════════════════════════════════════════════════════════
if (!function_exists('cv_dup_secreto')) {
    function cv_dup_secreto(): string {
        $s = (string)cv_setting_get('cv_dup_token_secret', '');
        if (strlen($s) < 32) {
            try { $s = bin2hex(random_bytes(24)); }
            catch (Throwable $e) { $s = hash('sha256', uniqid('cv', true) . microtime(true)); }
            cv_setting_set('cv_dup_token_secret', $s);
        }
        return $s;
    }
}
if (!function_exists('cv_dup_huella')) {
    function cv_dup_huella(array $d): string {
        return sha1(implode('|', [
            cv_norm_tel((string)($d['tel1'] ?? '')),
            cv_norm_tel((string)($d['tel2'] ?? '')),
            cv_norm_matricula((string)($d['matricula'] ?? '')),
            cv_norm_vin((string)($d['vin'] ?? '')),
            cv_norm_email((string)($d['email'] ?? '')),
            cv_norm_nombre((string)($d['nombre'] ?? '')),
        ]));
    }
}
if (!function_exists('cv_dup_token_crear')) {
    function cv_dup_token_crear(string $proposito, string $huella, int $minutos = 180): string {
        $payload = ['p' => $proposito, 'u' => cv_current_user_id(), 'f' => $huella, 'e' => time() + $minutos * 60];
        $b = rtrim(strtr(base64_encode((string)json_encode($payload)), '+/', '-_'), '=');
        $tok = $b . '.' . hash_hmac('sha256', $b, cv_dup_secreto());
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!isset($_SESSION['cv_dup_tokens']) || !is_array($_SESSION['cv_dup_tokens'])) $_SESSION['cv_dup_tokens'] = [];
            $_SESSION['cv_dup_tokens'][$tok] = $payload['e'];
            if (count($_SESSION['cv_dup_tokens']) > 40) $_SESSION['cv_dup_tokens'] = array_slice($_SESSION['cv_dup_tokens'], -20, null, true);
        }
        return $tok;
    }
}
if (!function_exists('cv_dup_token_valido')) {
    function cv_dup_token_valido(?string $token, string $proposito, string $huella): bool {
        $token = trim((string)$token);
        if ($token === '' || strpos($token, '.') === false) return false;
        [$b, $firma] = explode('.', $token, 2);
        if (!hash_equals(hash_hmac('sha256', $b, cv_dup_secreto()), $firma)) return false;
        $json = base64_decode(strtr($b, '-_', '+/') . str_repeat('=', (4 - strlen($b) % 4) % 4), true);
        $p = $json !== false ? json_decode((string)$json, true) : null;
        if (!is_array($p)) return false;
        if ((string)($p['p'] ?? '') !== $proposito) return false;
        if ((int)($p['u'] ?? 0) !== cv_current_user_id()) return false;
        if ((int)($p['e'] ?? 0) < time()) return false;
        return hash_equals((string)($p['f'] ?? ''), $huella);
    }
}

$datos = [
    'tel1'      => (string)($_POST['tel1'] ?? ''),
    'tel2'      => (string)($_POST['tel2'] ?? ''),
    'matricula' => (string)($_POST['matricula'] ?? ''),
    'vin'       => (string)($_POST['vin'] ?? ''),
    'email'     => (string)($_POST['email'] ?? ''),
    'nombre'    => (string)($_POST['nombre'] ?? ''),
];
$motivo = trim((string)($_POST['motivo'] ?? ''));
if ($motivo === '') $motivo = 'Creación forzada por el administrador pese a la coincidencia bloqueante.';

$ids = [];
foreach ((array)($_POST['ids'] ?? []) as $v) if ((int)$v > 0) $ids[] = (int)$v;
$ids = array_values(array_unique($ids));

$uname = cv_current_user_name();
$n = 0;
foreach ($ids as $cid) {
    $c = cv_captacion($cid);
    if (!$c) continue;
    $campo = (string)($_POST['campos'][$cid] ?? $_POST['campo'] ?? 'prop_tel1');
    $pct   = (int)($_POST['pcts'][$cid] ?? $_POST['pct'] ?? 100);
    $valor = $datos['matricula'] !== '' ? $datos['matricula'] : $datos['tel1'];
    cv_dup_registrar($cid, $campo, $valor, $pct, 'forzado_admin', null, (string)($c['comercial_nombre'] ?? ''));
    cv_audit($cid, 'duplicado', 'Creación duplicada autorizada',
             cv_captacion_label($c) . ' · coincidencia ' . $pct . '%',
             'Forzada por ' . $uname . ' (administrador)', $motivo);
    $n++;
}
if ($n === 0) {
    cv_audit(null, 'duplicado', 'Creación duplicada autorizada', null,
             'Forzada por ' . $uname . ' (administrador)', $motivo);
}

return cv_action_respond([
    'ok'          => true,
    'token'       => cv_dup_token_crear('forzado', cv_dup_huella($datos)),
    'registrados' => $n,
    'msg'         => 'Creación autorizada como administrador. Queda registrada en el historial y en el panel de duplicados.',
]);
