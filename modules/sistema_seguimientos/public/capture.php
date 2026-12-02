<?php
/**
 * Endpoint público — captura de prospecto desde landing externa.
 * Alias canónico: leads/captura
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../views/_helpers.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}
$flash = null;
if ($method === 'POST') {
    if (function_exists('app_require_same_origin_for_public_write')) {
        app_require_same_origin_for_public_write('html');
    }
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $msg   = trim((string)($_POST['message'] ?? ''));
    if ($name === '') {
        $flash = ['ok' => false, 'error' => 'El nombre es obligatorio.'];
    } elseif (!gpc_valid_email($email)) {
        $flash = ['ok' => false, 'error' => 'El email no es válido.'];
    } else {
        try {
            $pdo->prepare("INSERT INTO mod_gpc_prospects
                (type, name, email, mobile_phone, notes, source, section, status, lead_score)
                VALUES (?,?,?,?,?,?,?,?,?)")
                ->execute(['PERSON', $name, $email ?: null, $phone ?: null, $msg ?: null, 'public_form', 'PROSPECTS', 'NUEVO', 'warm']);
            $id = (int)$pdo->lastInsertId();
            gpc_log_event($pdo, $id, 'created', 'Captura pública desde landing', ['source' => 'public_form']);
            $flash = ['ok' => true, 'message' => 'Gracias, hemos recibido tu solicitud. Te contactaremos en breve.'];
        } catch (Throwable $e) {
            $flash = ['ok' => false, 'error' => 'No se pudo registrar tu solicitud.'];
        }
    }
}
?>
<!doctype html><html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Captura de lead</title>
<style>
:root { --primary:#0f172a; --tertiary:#6366f1; --neutral:#f1f5f9; --secondary:#64748b; }
* { box-sizing: border-box; }
body { font: 14px/1.5 Inter, system-ui, sans-serif; color: var(--primary); background: var(--neutral); margin: 0; padding: 24px; }
.gpc-capture { max-width: 520px; margin: 24px auto; background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 8px 32px rgba(15,23,42,0.05); }
.gpc-capture h1 { margin: 0 0 4px; font-size: 22px; }
.gpc-capture p.lead { margin: 0 0 18px; color: var(--secondary); font-size: 13px; }
.gpc-capture label { display:block; font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color: var(--secondary); margin: 12px 0 4px; }
.gpc-capture input, .gpc-capture textarea {
    width:100%; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; font: inherit;
    background: var(--neutral);
}
.gpc-capture textarea { min-height: 90px; resize: vertical; }
.gpc-capture button { margin-top: 18px; padding: 10px 18px; background: var(--tertiary); color:#fff; border:0; border-radius:8px; font-weight:600; cursor:pointer; }
.gpc-msg-ok  { background:#ecfdf5; border:1px solid #6ee7b7; color:#065f46; padding:10px 14px; border-radius:8px; margin-bottom:14px; font-size:13px; }
.gpc-msg-err { background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:10px 14px; border-radius:8px; margin-bottom:14px; font-size:13px; }
</style>
</head>
<body>
<div class="gpc-capture">
    <h1>Cuéntanos brevemente quién eres</h1>
    <p class="lead">Te contactaremos en menos de 24h con la información que necesitas.</p>
    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <p class="gpc-msg-ok"><?php echo s((string)$flash['message']); ?></p>
    <?php elseif ($flash && !empty($flash['error'])): ?>
        <p class="gpc-msg-err"><?php echo s((string)$flash['error']); ?></p>
    <?php endif; ?>
    <form method="post" class="gpc-form">
        <label>Nombre *</label>
        <input name="name" required maxlength="190">
        <label>Email</label>
        <input name="email" type="email" maxlength="190">
        <label>Teléfono</label>
        <input name="phone" type="tel" maxlength="40">
        <label>¿En qué te podemos ayudar?</label>
        <textarea name="message" maxlength="2000"></textarea>
        <button type="submit">Enviar</button>
    </form>
</div>
</body></html>
<?php
exit;
