<?php
/** Alta/edición de la credencial de portal de un técnico en una operadora. Contraseña vacía = conservar. POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_tecnicos.credenciales'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';

$tid = (int) ($_POST['tecnico_id'] ?? 0);
$opId = (int) ($_POST['operadora_id'] ?? 0);
$t = tec_tecnico($pdo, $tid);
$ops = tec_operadoras($pdo, false);
if (!$t) {
    return ['ok' => false, 'error' => 'Selecciona un técnico válido.'];
}
if (!isset($ops[$opId])) {
    return ['ok' => false, 'error' => 'Selecciona la operadora.'];
}
$usuario = mb_substr(trim((string) ($_POST['usuario'] ?? '')), 0, 160);
$pass = (string) ($_POST['password'] ?? '');
if ($usuario === '') {
    return ['ok' => false, 'error' => 'El usuario del portal es obligatorio.'];
}
if (mb_strlen($pass) > 500) {
    return ['ok' => false, 'error' => 'Contraseña demasiado larga.'];
}
$sel = $pdo->prepare('SELECT * FROM tec_credenciales WHERE tecnico_id = :t AND operadora_id = :o');
$sel->execute([':t' => $tid, ':o' => $opId]);
$prev = $sel->fetch(PDO::FETCH_ASSOC);
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0 && $prev && (int) $prev['id'] !== $id) {
    return ['ok' => false, 'error' => 'Este técnico ya tiene credencial en ' . $ops[$opId]['nombre'] . '. Edita esa.'];
}
if ($id > 0 && !$prev) {
    // Cambio de operadora de una credencial existente.
    $chk = $pdo->prepare('SELECT * FROM tec_credenciales WHERE id = :id AND tecnico_id = :t');
    $chk->execute([':id' => $id, ':t' => $tid]);
    $prev = $chk->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$prev) {
        return ['ok' => false, 'error' => 'La credencial no existe.'];
    }
}
if (!$prev && $pass === '') {
    return ['ok' => false, 'error' => 'Indica la contraseña del portal.'];
}
$enc = $pass !== '' ? tec_encrypt($pdo, $pass) : (string) $prev['password_enc'];
$idExt = mb_substr(trim((string) ($_POST['id_externo'] ?? '')), 0, 80);
$notas = mb_substr(trim((string) ($_POST['notas'] ?? '')), 0, 1000);
if ($prev) {
    $pdo->prepare('UPDATE tec_credenciales SET operadora_id = :o, usuario = :us, password_enc = :p, id_externo = :ie, notas = :n, updated_by = :by, updated_at = :u WHERE id = :id')
        ->execute([':o' => $opId, ':us' => $usuario, ':p' => $enc, ':ie' => $idExt !== '' ? $idExt : null, ':n' => $notas !== '' ? $notas : null,
            ':by' => tec_user_id() ?: null, ':u' => tec_now(), ':id' => (int) $prev['id']]);
    $cid = (int) $prev['id'];
} else {
    $pdo->prepare('INSERT INTO tec_credenciales (tecnico_id, operadora_id, usuario, password_enc, id_externo, notas, updated_by, updated_at) VALUES (:t, :o, :us, :p, :ie, :n, :by, :u)')
        ->execute([':t' => $tid, ':o' => $opId, ':us' => $usuario, ':p' => $enc, ':ie' => $idExt !== '' ? $idExt : null, ':n' => $notas !== '' ? $notas : null,
            ':by' => tec_user_id() ?: null, ':u' => tec_now()]);
    $cid = (int) $pdo->lastInsertId();
}
tec_log($pdo, 'credencial', $cid, $prev ? 'editar' : 'alta', $ops[$opId]['nombre'] . ' · usuario ' . $usuario . ($pass !== '' ? ' · contraseña cambiada' : ''), $tid);
return ['ok' => true, 'message' => 'Credencial de ' . $ops[$opId]['nombre'] . ' guardada.'];
