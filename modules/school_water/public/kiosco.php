<?php
/** Public, supervised kiosk: no identity is rendered or returned. */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';

if (!headers_sent()) {
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store, private');
}
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$message = '';
$messageType = '';
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    exit('Method Not Allowed');
}
if ($method === 'POST') {
    app_require_same_origin_for_public_write('html');
    $token = trim((string) ($_POST['token'] ?? ''));
    $outcome = 'rejected'; $credentialId = null; $sessionId = null;
    try {
        if (preg_match('/^water1\.[a-f0-9]{64}$/', $token)) {
            $credential = $pdo->prepare("SELECT q.id, q.student_id FROM mod_water_qr_credentials q INNER JOIN mod_water_students st ON st.id=q.student_id WHERE q.token_hash=:hash AND q.status='active' AND (q.expires_at IS NULL OR q.expires_at >= CURRENT_TIMESTAMP) AND st.is_active=1 LIMIT 1");
            $credential->execute([':hash' => hash('sha256', $token)]); $row = $credential->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($row) {
                $credentialId = (int) $row['id'];
                $sessionWindow = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? "CURRENT_TIMESTAMP BETWEEN s.starts_at AND datetime(s.ends_at, '+15 minutes')"
                    : 'CURRENT_TIMESTAMP BETWEEN s.starts_at AND DATE_ADD(s.ends_at, INTERVAL 15 MINUTE)';
                $session = $pdo->prepare("SELECT s.id FROM mod_water_sessions s INNER JOIN mod_water_enrollments e ON e.group_id=s.group_id AND e.student_id=:student_id AND e.status='active' AND e.starts_on<=DATE(s.starts_at) AND (e.ends_on IS NULL OR e.ends_on>=DATE(s.starts_at)) WHERE s.status='scheduled' AND " . $sessionWindow . ' ORDER BY s.starts_at ASC LIMIT 1');
                $session->execute([':student_id' => (int) $row['student_id']]); $sessionId = (int) ($session->fetchColumn() ?: 0);
                if ($sessionId > 0) { $sql = "INSERT INTO mod_water_session_attendance (session_id,student_id,attendance_status,source,created_at,updated_at) VALUES (:session_id,:student_id,'presente','qr',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE session_id=session_id"; if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') $sql = "INSERT INTO mod_water_session_attendance (session_id,student_id,attendance_status,source,created_at,updated_at) VALUES (:session_id,:student_id,'presente','qr',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ON CONFLICT(session_id,student_id) DO NOTHING"; $pdo->prepare($sql)->execute([':session_id'=>$sessionId, ':student_id'=>(int)$row['student_id']]); $outcome='accepted'; }
            }
        }
        $pdo->prepare("INSERT INTO mod_water_qr_scan_audit (credential_id,session_id,outcome,kiosk_label) VALUES (:credential_id,:session_id,:outcome,'supervised')")->execute([':credential_id'=>$credentialId, ':session_id'=>$sessionId ?: null, ':outcome'=>$outcome]);
    } catch (Throwable $e) { error_log('school_water kiosk error: '.$e->getMessage()); }
    $messageType = $outcome === 'accepted' ? 'success' : 'error';
    $message = $outcome === 'accepted' ? 'Entrada registrada.' : 'No se ha podido registrar la entrada. Pide ayuda al personal.';
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Entrada natación</title>
    <style>
        :root { color-scheme: light dark; font-family: ui-sans-serif, system-ui, sans-serif; --surface: #fff; --text: #172033; --muted: #64748b; --line: #cbd5e1; --accent: #2563eb; --success: #047857; --danger: #b91c1c; }
        * { box-sizing: border-box; }
        body { min-height: 100vh; margin: 0; display: grid; place-items: center; background: #f1f5f9; color: var(--text); padding: 1rem; }
        main { width: min(100%, 30rem); border: 1px solid var(--line); border-radius: 1rem; background: var(--surface); padding: clamp(1.5rem, 6vw, 2.5rem); box-shadow: 0 1rem 3rem rgb(15 23 42 / .12); }
        h1 { margin: 0; font-size: clamp(1.75rem, 8vw, 2.5rem); line-height: 1.05; }
        p { color: var(--muted); line-height: 1.5; }
        [data-feedback] { border: 1px solid currentColor; border-radius: .65rem; padding: .75rem 1rem; font-weight: 700; }
        [data-feedback="success"] { color: var(--success); }
        [data-feedback="error"] { color: var(--danger); }
        form { display: grid; gap: 1rem; margin-top: 1.5rem; }
        label { display: grid; gap: .5rem; font-weight: 700; }
        input, button { min-height: 3rem; border-radius: .65rem; font: inherit; }
        input { width: 100%; border: 1px solid var(--line); background: var(--surface); color: var(--text); padding: .75rem 1rem; }
        input:focus-visible, button:focus-visible { outline: 3px solid color-mix(in srgb, var(--accent) 35%, transparent); outline-offset: 2px; }
        button { border: 0; background: var(--accent); color: white; padding: .75rem 1rem; font-weight: 800; cursor: pointer; }
        @media (prefers-color-scheme: dark) { :root { --surface: #111827; --text: #f8fafc; --muted: #cbd5e1; --line: #475569; --accent: #60a5fa; --success: #6ee7b7; --danger: #fca5a5; } body { background: #020617; } }
    </style>
</head>
<body>
<main>
    <h1>Registro de entrada</h1>
    <p>Acerca o escanea el carnet con el personal presente.</p>
    <?php if ($message !== ''): ?><p data-feedback="<?php echo $messageType; ?>" role="status" aria-live="polite"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
    <form method="post" autocomplete="off">
        <label for="water-kiosk-token">Código del carnet</label>
        <input id="water-kiosk-token" name="token" inputmode="text" autocapitalize="none" spellcheck="false" autofocus required>
        <button type="submit">Registrar entrada</button>
    </form>
</main>
</body>
</html>
