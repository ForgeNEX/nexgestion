<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · dup_confirmar.
 *
 * El comercial ha visto el panel ÁMBAR de posibles duplicados y afirma
 * explícitamente que «no es la misma persona ni el mismo vehículo»
 * (BUILD_SPEC §3.2). Aquí se deja constancia con su nombre en `cv_duplicados`
 * (resultado `confirmado_distinto`) y en `cv_auditoria`, y se devuelve un
 * TOKEN de confirmación que `captacion_save` exige para dejar guardar cuando
 * hubo avisos.
 *
 * El token es un HMAC-SHA256 firmado con un secreto propio del módulo
 * (`cv_dup_token_secret`, autogenerado en cv_settings) sobre: propósito +
 * usuario + huella de los datos sensibles + caducidad. Consecuencias buscadas:
 *  - no se puede fabricar desde el navegador;
 *  - no sirve para otro usuario ni pasadas 3 horas;
 *  - si el comercial CAMBIA el teléfono, la matrícula, el bastidor, el email o
 *    el nombre después de confirmar, la huella deja de cuadrar y el servidor
 *    vuelve a exigir confirmación (el aviso que confirmó ya no es el mismo).
 * Se anota además en la sesión, que es lo que pide el contrato; el HMAC es lo
 * que hace que siga funcionando aunque la petición caiga en otro worker.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_form.crear', 'capt_form.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

// ═══════════════════════════════════════════════════════════════════════════
// TOKENS DE DUPLICADO (compartidos con dup_forzar y captacion_save; se
// declaran con function_exists porque cada acción es un fichero autónomo y no
// se puede añadir un include nuevo a includes/).
// ═══════════════════════════════════════════════════════════════════════════
if (!function_exists('cv_dup_secreto')) {
    /** Secreto de firma del módulo (se genera solo la primera vez). */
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
    /** Huella de los datos que provocan duplicado: si cambian, el token caduca. */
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

// ── Datos tecleados (la huella se calcula sobre ellos) ──────────────────────
$datos = [
    'tel1'      => (string)($_POST['tel1'] ?? ''),
    'tel2'      => (string)($_POST['tel2'] ?? ''),
    'matricula' => (string)($_POST['matricula'] ?? ''),
    'vin'       => (string)($_POST['vin'] ?? ''),
    'email'     => (string)($_POST['email'] ?? ''),
    'nombre'    => (string)($_POST['nombre'] ?? ''),
];

$ids = [];
foreach ((array)($_POST['ids'] ?? []) as $v) if ((int)$v > 0) $ids[] = (int)$v;
$ids = array_values(array_unique($ids));

$uname = cv_current_user_name();
$n = 0;
foreach ($ids as $cid) {
    $c = cv_captacion($cid);
    if (!$c) continue;
    $campo = (string)($_POST['campos'][$cid] ?? $_POST['campo'] ?? 'prop_tel1');
    $pct   = (int)($_POST['pcts'][$cid] ?? $_POST['pct'] ?? 0);
    $valor = $datos['matricula'] !== '' ? $datos['matricula'] : $datos['tel1'];
    cv_dup_registrar($cid, $campo, $valor, $pct, 'confirmado_distinto', null,
                     (string)($c['comercial_nombre'] ?? ''));
    cv_audit($cid, 'duplicado', 'Posible duplicado descartado',
             cv_captacion_label($c) . ' · coincidencia ' . $pct . '%',
             'Descartado por ' . $uname,
             $uname . ' ha confirmado que no es la misma persona ni el mismo vehículo.');
    $n++;
}

if ($n === 0) {
    // Sin candidatos identificados el token sigue teniendo sentido (el usuario
    // ha marcado la casilla), pero se deja constancia global igualmente.
    cv_audit(null, 'duplicado', 'Posible duplicado descartado', null,
             'Descartado por ' . $uname,
             $uname . ' ha confirmado que la captación que está dando de alta no es un duplicado.');
}

return cv_action_respond([
    'ok'         => true,
    'token'      => cv_dup_token_crear('confirmado', cv_dup_huella($datos)),
    'registrados'=> $n,
    'msg'        => 'Anotado: has confirmado que no es la misma persona ni el mismo vehículo. Ya puedes guardar.',
]);
