<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id           = di_post_int('id');
$expedienteId = di_post_int('expediente_id');
$docName      = di_post_str('document_name');
$signingOrder = strtoupper(di_post_str('signing_order', 'PARALLEL'));
$expiresAt    = di_post_nullable_date('expires_at');
$signersRaw   = di_post_str('signers');

// ── op=status: solo cambia el estado del proceso de firma ─────────────────
if (di_post_str('op') === 'status') {
    $firmaId = di_post_int('firma_id');
    $status  = strtoupper(di_post_str('status'));
    if ($firmaId <= 0 || !in_array($status, ['PENDIENTE','ENVIADO','COMPLETADO','RECHAZADO'], true)) {
        return ['ok' => false, 'error' => 'Datos de firma inválidos.'];
    }
    try {
        $pdo->prepare('UPDATE mod_docuinmo_firmas SET status = ? WHERE id = ?')->execute([$status, $firmaId]);
        return ['ok' => true, 'message' => 'Firma marcada como ' . $status . '.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo actualizar la firma.'];
    }
}

if (!in_array($signingOrder, ['PARALLEL','SEQUENTIAL'], true)) $signingOrder = 'PARALLEL';
if ($expedienteId <= 0 || $docName === '') {
    return ['ok' => false, 'error' => 'Datos incompletos.'];
}

// Parse signers — one per line, format: Name <email>, ROLE
$signers = [];
foreach (preg_split('/\R/', $signersRaw) as $line) {
    $line = trim($line);
    if ($line === '') continue;
    if (preg_match('/^(.+?)\s*<([^>]+)>\s*(?:,\s*(.+))?$/u', $line, $m)) {
        $signers[] = [
            'name'   => trim($m[1]),
            'email'  => trim($m[2]),
            'role'   => strtoupper(trim($m[3] ?? 'OTRO')),
            'status' => 'PENDIENTE',
        ];
    }
}
$signersJson = json_encode($signers, JSON_UNESCAPED_UNICODE);

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_docuinmo_firmas SET document_name=?, signing_order=?, signers_json=?, expires_at=? WHERE id=?')
            ->execute([$docName, $signingOrder, $signersJson, $expiresAt, $id]);
    } else {
        $pdo->prepare('INSERT INTO mod_docuinmo_firmas (expediente_id, document_name, status, signing_order, signers_json, expires_at) VALUES (?,?,?,?,?,?)')
            ->execute([$expedienteId, $docName, 'PENDIENTE', $signingOrder, $signersJson, $expiresAt]);
    }
    return ['ok' => true, 'message' => 'Firma programada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la firma.'];
}
