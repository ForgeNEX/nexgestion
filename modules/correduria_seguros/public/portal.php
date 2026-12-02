<?php
/**
 * MOD-19 · PORTAL DEL CLIENTE — área privada pública (?public=correduria/portal).
 * Página standalone SIN el shell del CRM: HTML + CSS propios (sin CDNs).
 * Sesión PHP propia bajo la clave cs_portal_user_id (no pisa la del CRM).
 *
 * Flujos:
 *   ?token=XXX          → activación / reset: fijar contraseña (min 8) → activo + login
 *   POST csp=login      → login email + contraseña (password_verify)
 *   ?logout=1           → cierra solo la sesión del portal
 *   POST csp=ticket     → abre consulta (cs_tickets origin portal_cliente + respuesta inicial)
 *   ?dl=ID&h=HASH       → descarga segura de documento visible (hash md5(id.'|'.brand))
 * Patrón PRG: todo POST con éxito redirige (Location) antes de pintar.
 */
require_once __DIR__ . '/../includes/helpers.php';

$cspMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($cspMethod, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

$cspUrl   = app_public_url('correduria/portal');
$cspBrand = (string)cs_setting_get('brand_name', 'Correduría');
$cspLogo  = trim((string)cs_setting_get('brand_logo_url', ''));

/** URL del propio portal con parámetros extra (siempre vía app_public_url). */
function csp_url(array $params = [], string $frag = ''): string {
    return app_public_url('correduria/portal', $params) . $frag;
}

function csp_redirect(array $params = [], string $frag = ''): void {
    header('Location: ' . csp_url($params, $frag));
    exit;
}

function csp_reject_cross_site_post(): void {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        return;
    }
    if (function_exists('app_verify_same_origin_request') && !app_verify_same_origin_request()) {
        http_response_code(403);
        echo 'Peticion rechazada (Same-Origin).';
        exit;
    }
}

/** Usuario del portal logueado (y su cliente vivo). null si no hay sesión válida. */
function csp_user(PDO $pdo): ?array {
    $uid = (int)($_SESSION['cs_portal_user_id'] ?? 0);
    if ($uid <= 0) return null;
    $st = $pdo->prepare("SELECT pu.* FROM cs_portal_users pu
                         JOIN cs_clients c ON c.id = pu.client_id AND c.deleted_at IS NULL
                         WHERE pu.id = ? AND pu.status = 'activo'");
    $st->execute([$uid]);
    $pu = $st->fetch();
    if (!$pu) { unset($_SESSION['cs_portal_user_id']); return null; }
    return $pu;
}

/** Badge desde un catálogo cs_*_statuses() con tonos CSS propios del portal. */
function csp_badge(array $catalog, ?string $key): string {
    $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
    return '<span class="badge tone-' . s((string)($m['color'] ?? 'slate')) . '">' . s((string)$m['label']) . '</span>';
}

// ── 1 · Logout (solo la sesión del portal) ───────────────────────────────────
if ((string)($_GET['logout'] ?? '') === '1') {
    unset($_SESSION['cs_portal_user_id']);
    csp_redirect(['bye' => 1]);
}

$me     = csp_user($pdo);
$client = $me ? cs_fetch('cs_clients', (int)$me['client_id']) : null;
if ($me && !$client) { unset($_SESSION['cs_portal_user_id']); $me = null; }

$portalEnabled = (string)cs_setting_get('portal_enabled', '1') === '1';
csp_reject_cross_site_post();

// ── 2 · Descarga segura de documento visible (login + hash) ─────────────────
$dl = (int)($_GET['dl'] ?? 0);
if ($dl > 0 && $portalEnabled) {
    if (!$me) csp_redirect();
    $h = (string)($_GET['h'] ?? '');
    if (!hash_equals(md5($dl . '|' . $cspBrand), $h)) { http_response_code(403); echo 'Enlace de descarga no válido.'; exit; }
    $st = $pdo->prepare('SELECT f.id FROM cs_files f
                         JOIN cs_documents d ON d.file_id = f.id AND d.deleted_at IS NULL
                         WHERE f.id = ? AND f.is_client_visible = 1 AND d.client_id = ?');
    $st->execute([$dl, (int)$client['id']]);
    if (!$st->fetchColumn()) { http_response_code(404); echo 'Documento no disponible.'; exit; }
    cs_audit('portal', (int)$me['id'], 'descargar', 'file_id', null, (string)$dl);
    cs_file_serve($dl);
    exit;
}

$loginError    = '';
$loginOld      = '';
$tokenErrors   = [];
$ticketErrors  = [];
$ticketOld     = [];

// ── 3 · Activación / reset por token ─────────────────────────────────────────
$token   = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$tokenPu = null;
$tokenBad = false;
if ($token !== '' && $portalEnabled) {
    $st = $pdo->prepare("SELECT * FROM cs_portal_users WHERE activation_token = ? AND updated_at >= '" . date('Y-m-d H:i:s', strtotime('-7 days')) . "'");
    $st->execute([$token]);
    $tokenPu = $st->fetch() ?: null;
    if (!$tokenPu) {
        $tokenBad = true; // no existe o caducó (>7 días, el job lo limpia igualmente)
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['csp'] ?? '') === 'activate') {
        $pw1 = (string)($_POST['pw1'] ?? '');
        $pw2 = (string)($_POST['pw2'] ?? '');
        if (strlen($pw1) < 8)  $tokenErrors['pw1'] = 'La contraseña debe tener al menos 8 caracteres.';
        if ($pw2 !== $pw1)     $tokenErrors['pw2'] = 'Las contraseñas no coinciden.';
        if (!$tokenErrors) {
            $pdo->prepare("UPDATE cs_portal_users SET password = ?, status = 'activo', activation_token = NULL,
                           last_login = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([password_hash($pw1, PASSWORD_DEFAULT), (int)$tokenPu['id']]);
            $pdo->prepare("UPDATE cs_clients SET portal_access = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([(int)$tokenPu['client_id']]);
            cs_audit('portal', (int)$tokenPu['id'], 'activar', 'status', (string)$tokenPu['status'], 'activo');
            $_SESSION['cs_portal_user_id'] = (int)$tokenPu['id'];
            csp_redirect(['activated' => 1]);
        }
    }
}

// ── 4 · Login ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['csp'] ?? '') === 'login' && $portalEnabled) {
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');
    $loginOld = $email;
    $st = $pdo->prepare('SELECT pu.* FROM cs_portal_users pu
                         JOIN cs_clients c ON c.id = pu.client_id AND c.deleted_at IS NULL
                         WHERE pu.email = ?');
    $st->execute([$email]);
    $pu = $st->fetch() ?: null;
    if (!$pu || (string)$pu['password'] === '' || !password_verify($pass, (string)$pu['password'])) {
        $loginError = 'Email o contraseña incorrectos.';
    } elseif ($pu['status'] === 'pendiente_activacion') {
        $loginError = 'Tu acceso está pendiente de activación: usa el enlace que te enviamos por email.';
    } elseif ($pu['status'] !== 'activo') {
        $loginError = 'Tu acceso está desactivado. Contacta con tu correduría para reactivarlo.';
    } else {
        $pdo->prepare("UPDATE cs_portal_users SET last_login = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([(int)$pu['id']]);
        $_SESSION['cs_portal_user_id'] = (int)$pu['id'];
        csp_redirect();
    }
}

// ── 5 · Abrir consulta (ticket) ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['csp'] ?? '') === 'ticket' && $me && $portalEnabled) {
    $title    = trim((string)($_POST['title'] ?? ''));
    $category = (string)($_POST['category'] ?? 'otro');
    if (!isset(cs_ticket_categories()[$category])) $category = 'otro';
    $message  = trim((string)($_POST['message'] ?? ''));
    $policyId = (int)($_POST['policy_id'] ?? 0);
    if ($policyId > 0) {
        $st = $pdo->prepare('SELECT id FROM cs_polizas WHERE id = ? AND client_id = ? AND deleted_at IS NULL');
        $st->execute([$policyId, (int)$client['id']]);
        if (!$st->fetchColumn()) $policyId = 0; // nunca aceptar pólizas de otros
    }
    if ($title === '')   $ticketErrors['title'] = 'Indica el asunto de tu consulta.';
    if ($message === '') $ticketErrors['message'] = 'Escribe tu mensaje.';
    if (!$ticketErrors) {
        $clientName = cs_client_name($client);
        $num = cs_number('TKT', 'cs_tickets', 'ticket_number');
        $pdo->prepare("INSERT INTO cs_tickets (ticket_number, title, category, priority, status, client_id, client_name_cache,
                       policy_id, agent_id, origin, description, opened_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?, CURRENT_TIMESTAMP)")
            ->execute([$num, $title, $category, 'media', 'abierto', (int)$client['id'], $clientName,
                       $policyId ?: null, $client['agent_id'] ? (int)$client['agent_id'] : null,
                       'portal_cliente', $message]);
        $tid = (int)$pdo->lastInsertId();
        // respuesta inicial del cliente (visible)
        $pdo->prepare('INSERT INTO cs_ticket_responses (ticket_id, user_id, author_name, is_client_visible, message) VALUES (?,?,?,?,?)')
            ->execute([$tid, null, $clientName, 1, $message]);
        cs_audit('tickets', $tid, 'crear', null, null, $num . ' · abierto desde el portal');
        cs_notify(1, 'ticket', 'Nueva consulta desde el portal: ' . $num,
            $clientName . ' · ' . $title, 'router.php?view=correduria_tickets');
        csp_redirect(['sent' => $num], '#consultas');
    }
    $ticketOld = $_POST;
}

// ── 6 · Datos del dashboard ──────────────────────────────────────────────────
$polizas = $siniestros = $facturas = $documentos = $tickets = [];
if ($me && $portalEnabled) {
    $cid = (int)$client['id'];
    $st = $pdo->prepare("SELECT * FROM cs_polizas WHERE client_id = ? AND deleted_at IS NULL
                         ORDER BY status = 'activa' DESC, end_date ASC");
    $st->execute([$cid]); $polizas = $st->fetchAll();

    $st = $pdo->prepare('SELECT * FROM cs_siniestros WHERE client_id = ? AND deleted_at IS NULL ORDER BY report_date DESC');
    $st->execute([$cid]); $siniestros = $st->fetchAll();

    $st = $pdo->prepare('SELECT * FROM cs_facturas WHERE client_id = ? AND deleted_at IS NULL ORDER BY issue_date DESC');
    $st->execute([$cid]); $facturas = $st->fetchAll();

    $st = $pdo->prepare('SELECT d.id AS doc_id, d.document_type, d.created_at AS doc_created,
                                f.id AS file_id, f.original_name, f.size_kb
                         FROM cs_documents d JOIN cs_files f ON f.id = d.file_id
                         WHERE d.client_id = ? AND d.deleted_at IS NULL AND f.is_client_visible = 1
                         ORDER BY d.created_at DESC');
    $st->execute([$cid]); $documentos = $st->fetchAll();

    $st = $pdo->prepare('SELECT * FROM cs_tickets WHERE client_id = ? ORDER BY created_at DESC');
    $st->execute([$cid]); $tickets = $st->fetchAll();
}
$clientName = $client ? cs_client_name($client) : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo s($cspBrand); ?> · Portal del cliente</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
         background: #eef1f5; color: #1f2937; font-size: 14px; line-height: 1.5; }
  a { color: #1d4ed8; text-decoration: none; }
  a:hover { text-decoration: underline; }
  .topbar { background: #14273e; color: #fff; }
  .topbar-inner { max-width: 1040px; margin: 0 auto; padding: 14px 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
  .brand { display: flex; align-items: center; gap: 10px; font-weight: 700; font-size: 16px; letter-spacing: .2px; }
  .brand img { height: 30px; width: auto; border-radius: 6px; background: #fff; }
  .brand-mark { width: 30px; height: 30px; border-radius: 8px; background: #2f5d8f; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 800; }
  .brand small { display: block; font-weight: 400; font-size: 11px; color: #9fb4cc; letter-spacing: .4px; text-transform: uppercase; }
  .userbox { display: flex; align-items: center; gap: 12px; font-size: 13px; color: #cdd9e6; }
  .userbox .logout { color: #fff; background: #2f5d8f; padding: 6px 14px; border-radius: 8px; font-size: 12.5px; font-weight: 600; }
  .userbox .logout:hover { background: #3d6fa5; text-decoration: none; }
  .wrap { max-width: 1040px; margin: 0 auto; padding: 24px 20px 48px; }
  .card { background: #fff; border: 1px solid #dde3ec; border-radius: 12px; padding: 20px; margin-bottom: 18px; }
  .card h2 { font-size: 15px; font-weight: 700; color: #14273e; margin-bottom: 12px; padding-left: 10px; border-left: 3px solid #2f5d8f; }
  .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
  @media (max-width: 760px) { .grid2 { grid-template-columns: 1fr; } }
  .scroll-x { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th { text-align: left; font-size: 10.5px; text-transform: uppercase; letter-spacing: .6px; color: #6b7a8f; padding: 7px 10px; border-bottom: 2px solid #e4e9f0; white-space: nowrap; }
  td { padding: 9px 10px; border-bottom: 1px solid #eef1f5; vertical-align: top; }
  tr:last-child td { border-bottom: none; }
  .muted { color: #6b7a8f; font-size: 12px; }
  .mono { font-family: ui-monospace, "SF Mono", Menlo, Consolas, monospace; font-size: 12px; }
  .num { text-align: right; white-space: nowrap; }
  .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; border: 1px solid transparent; white-space: nowrap; }
  .tone-emerald { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
  .tone-blue    { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
  .tone-indigo  { background: #eef2ff; color: #4338ca; border-color: #c7d2fe; }
  .tone-sky     { background: #f0f9ff; color: #0369a1; border-color: #bae6fd; }
  .tone-purple  { background: #faf5ff; color: #7e22ce; border-color: #e9d5ff; }
  .tone-orange  { background: #fff7ed; color: #c2410c; border-color: #fed7aa; }
  .tone-yellow  { background: #fefce8; color: #a16207; border-color: #fde68a; }
  .tone-red     { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
  .tone-slate   { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }
  .alert { border-radius: 10px; padding: 11px 14px; font-size: 13px; margin-bottom: 16px; border: 1px solid; }
  .alert-ok  { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
  .alert-err { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
  .field { margin-bottom: 14px; }
  .field label { display: block; font-size: 12px; font-weight: 600; color: #3b4a5f; margin-bottom: 5px; }
  .field input, .field select, .field textarea { width: 100%; border: 1px solid #cdd6e1; border-radius: 8px; padding: 9px 11px; font-size: 13.5px; font-family: inherit; background: #fff; color: #1f2937; }
  .field input:focus, .field select:focus, .field textarea:focus { outline: none; border-color: #2f5d8f; box-shadow: 0 0 0 3px rgba(47,93,143,.12); }
  .field .err { color: #b91c1c; font-size: 12px; margin-top: 4px; }
  .btn { display: inline-block; background: #14273e; color: #fff; border: none; border-radius: 8px; padding: 10px 20px; font-size: 13.5px; font-weight: 600; cursor: pointer; font-family: inherit; }
  .btn:hover { background: #1f3a5c; }
  .btn-block { width: 100%; }
  .auth-wrap { max-width: 420px; margin: 48px auto 0; }
  .auth-head { text-align: center; margin-bottom: 18px; }
  .auth-head h1 { font-size: 19px; color: #14273e; }
  .auth-head p { color: #6b7a8f; font-size: 13px; margin-top: 4px; }
  .datos { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px 20px; }
  .datos p { font-size: 13.5px; }
  .datos .lbl { display: block; font-size: 10.5px; text-transform: uppercase; letter-spacing: .6px; color: #6b7a8f; }
  .doc-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 9px 2px; border-bottom: 1px solid #eef1f5; flex-wrap: wrap; }
  .doc-row:last-child { border-bottom: none; }
  .dl-btn { font-size: 12px; font-weight: 600; background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe; padding: 5px 12px; border-radius: 8px; white-space: nowrap; }
  .dl-btn:hover { background: #e0e7ff; text-decoration: none; }
  details.ticket { border: 1px solid #e4e9f0; border-radius: 10px; padding: 10px 14px; margin-bottom: 10px; background: #fbfcfe; }
  details.ticket summary { cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; list-style: none; }
  details.ticket summary::-webkit-details-marker { display: none; }
  .resp { border-left: 3px solid #cdd6e1; margin: 10px 0 4px; padding: 6px 12px; font-size: 13px; background: #fff; border-radius: 0 8px 8px 0; }
  .footer { text-align: center; color: #8a97a8; font-size: 11.5px; margin-top: 28px; }
  .empty { color: #8a97a8; font-size: 13px; padding: 8px 2px; }
</style>
</head>
<body>

<div class="topbar">
  <div class="topbar-inner">
    <div class="brand">
      <?php if ($cspLogo !== ''): ?><img src="<?php echo s($cspLogo); ?>" alt="logo">
      <?php else: ?><span class="brand-mark"><?php echo s(strtoupper(substr($cspBrand, 0, 1))); ?></span><?php endif; ?>
      <span><?php echo s($cspBrand); ?><small>Portal del cliente</small></span>
    </div>
    <?php if ($me): ?>
    <div class="userbox">
      <span><?php echo s($clientName); ?></span>
      <a class="logout" href="<?php echo s(csp_url(['logout' => 1])); ?>">Cerrar sesión</a>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="wrap">
<?php if (!$portalEnabled): ?>

  <div class="auth-wrap">
    <div class="card" style="text-align:center">
      <h1 style="font-size:17px;color:#14273e;margin-bottom:8px">Portal en mantenimiento</h1>
      <p class="muted">El portal del cliente está temporalmente desactivado. Inténtalo más tarde o contacta con <?php echo s($cspBrand); ?>.</p>
    </div>
  </div>

<?php elseif ($token !== '' && !$me && !$tokenBad && $tokenPu): ?>

  <!-- ═══ Activación / restablecimiento: fijar contraseña ═══ -->
  <div class="auth-wrap">
    <div class="auth-head">
      <h1>Establece tu contraseña</h1>
      <p>Acceso para <strong><?php echo s((string)$tokenPu['email']); ?></strong></p>
    </div>
    <div class="card">
      <form method="post" action="<?php echo s($cspUrl); ?>">
        <input type="hidden" name="csp" value="activate">
        <input type="hidden" name="token" value="<?php echo s($token); ?>">
        <div class="field">
          <label for="pw1">Nueva contraseña (mínimo 8 caracteres)</label>
          <input type="password" id="pw1" name="pw1" minlength="8" required autofocus>
          <?php if (isset($tokenErrors['pw1'])): ?><p class="err"><?php echo s($tokenErrors['pw1']); ?></p><?php endif; ?>
        </div>
        <div class="field">
          <label for="pw2">Repite la contraseña</label>
          <input type="password" id="pw2" name="pw2" minlength="8" required>
          <?php if (isset($tokenErrors['pw2'])): ?><p class="err"><?php echo s($tokenErrors['pw2']); ?></p><?php endif; ?>
        </div>
        <button type="submit" class="btn btn-block">Guardar y entrar</button>
      </form>
    </div>
    <p class="footer"><?php echo s($cspBrand); ?> · Área privada de clientes</p>
  </div>

<?php elseif (!$me): ?>

  <!-- ═══ Login ═══ -->
  <div class="auth-wrap">
    <div class="auth-head">
      <h1>Accede a tu área de cliente</h1>
      <p>Consulta tus pólizas, siniestros, recibos y documentos.</p>
    </div>
    <?php if ($tokenBad): ?><div class="alert alert-err">El enlace de activación no es válido o ha caducado (los enlaces caducan a los 7 días). Solicita uno nuevo a tu correduría.</div><?php endif; ?>
    <?php if ((string)($_GET['bye'] ?? '') === '1'): ?><div class="alert alert-ok">Has cerrado sesión correctamente. ¡Hasta pronto!</div><?php endif; ?>
    <?php if ($loginError !== ''): ?><div class="alert alert-err"><?php echo s($loginError); ?></div><?php endif; ?>
    <div class="card">
      <form method="post" action="<?php echo s($cspUrl); ?>">
        <input type="hidden" name="csp" value="login">
        <div class="field">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?php echo s($loginOld); ?>" required autofocus>
        </div>
        <div class="field">
          <label for="password">Contraseña</label>
          <input type="password" id="password" name="password" required>
        </div>
        <button type="submit" class="btn btn-block">Entrar</button>
      </form>
    </div>
    <p class="footer">¿Aún no tienes acceso o has olvidado la contraseña?<br>Contacta con <?php echo s($cspBrand); ?> y te enviaremos un enlace de activación.</p>
  </div>

<?php else: ?>

  <!-- ═══ Dashboard del cliente ═══ -->
  <?php if ((string)($_GET['activated'] ?? '') === '1'): ?>
  <div class="alert alert-ok">Tu acceso está activo y tu contraseña guardada. ¡Bienvenido/a, <?php echo s($clientName); ?>!</div>
  <?php endif; ?>
  <?php if ((string)($_GET['sent'] ?? '') !== ''): ?>
  <div class="alert alert-ok">Hemos recibido tu consulta <strong><?php echo s((string)$_GET['sent']); ?></strong>. Tu agente te responderá lo antes posible.</div>
  <?php endif; ?>

  <div class="card">
    <h2>Mis datos</h2>
    <div class="datos">
      <p><span class="lbl">Titular</span><?php echo s($clientName); ?></p>
      <p><span class="lbl">NIF</span><span class="mono"><?php echo s((string)($client['nif'] ?? '—')); ?></span></p>
      <p><span class="lbl">Email</span><?php echo s((string)($client['email'] ?? '—')); ?></p>
      <p><span class="lbl">Teléfono</span><?php echo s((string)($client['phone_mobile'] ?: ($client['phone_landline'] ?: '—'))); ?></p>
      <p><span class="lbl">Dirección</span><?php echo s(trim(((string)($client['address'] ?? '')) . ' ' . ((string)($client['postal_code'] ?? '')) . ' ' . ((string)($client['city'] ?? ''))) ?: '—'); ?></p>
      <p><span class="lbl">Último acceso</span><?php echo s(cs_datetime_es($me['last_login'] ?? null)); ?></p>
    </div>
    <p class="muted" style="margin-top:10px">¿Algún dato incorrecto? Abre una consulta más abajo y lo actualizamos.</p>
  </div>

  <div class="card">
    <h2>Mis pólizas</h2>
    <?php if (!$polizas): ?><p class="empty">No tienes pólizas registradas.</p>
    <?php else: ?>
    <div class="scroll-x">
      <table>
        <thead><tr><th>Nº póliza</th><th>Tipo</th><th>Compañía</th><th>Vigencia</th><th class="num">Prima anual</th><th>Estado</th></tr></thead>
        <tbody>
          <?php foreach ($polizas as $p): ?>
          <tr>
            <td class="mono"><?php echo s((string)$p['policy_number']); ?></td>
            <td><?php echo s(cs_type_label($p['insurance_type'])); ?></td>
            <td><?php echo s((string)($p['company_name_cache'] ?? '—')); ?></td>
            <td class="muted"><?php echo s(cs_date_es($p['start_date'])); ?> → <?php echo s(cs_date_es($p['end_date'])); ?></td>
            <td class="num"><?php echo s(cs_money($p['premium_annual'])); ?></td>
            <td><?php echo csp_badge(cs_policy_statuses(), $p['status']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="grid2">
    <div class="card">
      <h2>Mis siniestros</h2>
      <?php if (!$siniestros): ?><p class="empty">No tienes siniestros registrados. ¡Buena noticia!</p>
      <?php else: ?>
      <div class="scroll-x">
        <table>
          <thead><tr><th>Nº</th><th>Fecha</th><th>Póliza</th><th>Estado</th></tr></thead>
          <tbody>
            <?php foreach ($siniestros as $sin): ?>
            <tr>
              <td><span class="mono"><?php echo s((string)$sin['claim_number']); ?></span><br><span class="muted"><?php echo s(mb_strlen((string)$sin['description']) > 60 ? mb_substr((string)$sin['description'], 0, 60) . '…' : (string)$sin['description']); ?></span></td>
              <td class="muted"><?php echo s(cs_date_es($sin['incident_date'] ?: $sin['report_date'])); ?></td>
              <td class="mono"><?php echo s((string)($sin['policy_number_cache'] ?? '—')); ?></td>
              <td><?php echo csp_badge(cs_claim_statuses(), $sin['status']); ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <h2>Mis recibos y facturas</h2>
      <?php if (!$facturas): ?><p class="empty">No tienes recibos ni facturas.</p>
      <?php else: ?>
      <div class="scroll-x">
        <table>
          <thead><tr><th>Nº</th><th>Vencimiento</th><th class="num">Total</th><th>Estado</th></tr></thead>
          <tbody>
            <?php foreach ($facturas as $f): ?>
            <tr>
              <td><span class="mono"><?php echo s((string)$f['invoice_number']); ?></span><br><span class="muted"><?php echo s((string)(cs_invoice_types()[$f['invoice_type']]['label'] ?? $f['invoice_type'])); ?></span></td>
              <td class="muted"><?php echo s(cs_date_es($f['due_date'])); ?></td>
              <td class="num"><?php echo s(cs_money($f['total'])); ?></td>
              <td><?php echo csp_badge(cs_invoice_statuses(), $f['status']); ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <h2>Mis documentos</h2>
    <?php if (!$documentos): ?><p class="empty">Tu correduría aún no ha compartido documentos contigo.</p>
    <?php else: foreach ($documentos as $d):
        $dlUrl = csp_url(['dl' => (int)$d['file_id'], 'h' => md5((int)$d['file_id'] . '|' . $cspBrand)]); ?>
    <div class="doc-row">
      <div>
        <strong style="font-size:13px"><?php echo s((string)$d['original_name']); ?></strong><br>
        <span class="muted"><?php echo s((string)(cs_document_types()[$d['document_type']]['label'] ?? $d['document_type'])); ?> · <?php echo s(cs_date_es($d['doc_created'])); ?> · <?php echo (int)$d['size_kb']; ?> KB</span>
      </div>
      <a class="dl-btn" href="<?php echo s($dlUrl); ?>">Descargar</a>
    </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="card" id="consultas">
    <h2>Mis consultas</h2>
    <?php if (!$tickets): ?><p class="empty" style="margin-bottom:12px">No has abierto ninguna consulta todavía.</p>
    <?php else: foreach ($tickets as $t):
        $rs = $pdo->prepare('SELECT * FROM cs_ticket_responses WHERE ticket_id = ? AND is_client_visible = 1 ORDER BY created_at');
        $rs->execute([(int)$t['id']]);
        $resps = $rs->fetchAll(); ?>
    <details class="ticket">
      <summary>
        <span><span class="mono"><?php echo s((string)$t['ticket_number']); ?></span> · <strong><?php echo s((string)$t['title']); ?></strong></span>
        <span><span class="muted"><?php echo s(cs_date_es($t['opened_at'] ?: $t['created_at'])); ?></span> <?php echo csp_badge(cs_ticket_statuses(), $t['status']); ?></span>
      </summary>
      <?php if ((string)($t['description'] ?? '') !== ''): ?>
      <div class="resp"><strong class="muted">Tu consulta:</strong><br><?php echo nl2br(s((string)$t['description'])); ?></div>
      <?php endif; ?>
      <?php foreach ($resps as $r): ?>
      <div class="resp"><strong class="muted"><?php echo s((string)($r['author_name'] ?: 'Tu correduría')); ?> · <?php echo s(cs_date_es($r['created_at'])); ?></strong><br><?php echo nl2br(s((string)$r['message'])); ?></div>
      <?php endforeach; ?>
    </details>
    <?php endforeach; endif; ?>

    <h2 style="margin-top:18px">Abrir una consulta</h2>
    <form method="post" action="<?php echo s($cspUrl); ?>">
      <input type="hidden" name="csp" value="ticket">
      <div class="grid2">
        <div class="field">
          <label for="t-cat">Tema</label>
          <select id="t-cat" name="category">
            <?php foreach (cs_ticket_categories() as $k => $lbl): ?>
            <option value="<?php echo s($k); ?>" <?php echo (string)($ticketOld['category'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($lbl); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="t-pol">Póliza relacionada (opcional)</label>
          <select id="t-pol" name="policy_id">
            <option value="0">— Ninguna —</option>
            <?php foreach ($polizas as $p): ?>
            <option value="<?php echo (int)$p['id']; ?>" <?php echo (int)($ticketOld['policy_id'] ?? 0) === (int)$p['id'] ? 'selected' : ''; ?>>
              <?php echo s($p['policy_number'] . ' · ' . cs_type_label($p['insurance_type'])); ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="field">
        <label for="t-title">Asunto</label>
        <input type="text" id="t-title" name="title" maxlength="150" value="<?php echo s((string)($ticketOld['title'] ?? '')); ?>">
        <?php if (isset($ticketErrors['title'])): ?><p class="err"><?php echo s($ticketErrors['title']); ?></p><?php endif; ?>
      </div>
      <div class="field">
        <label for="t-msg">Mensaje</label>
        <textarea id="t-msg" name="message" rows="4" placeholder="Cuéntanos en qué podemos ayudarte…"><?php echo s((string)($ticketOld['message'] ?? '')); ?></textarea>
        <?php if (isset($ticketErrors['message'])): ?><p class="err"><?php echo s($ticketErrors['message']); ?></p><?php endif; ?>
      </div>
      <button type="submit" class="btn">Enviar consulta</button>
    </form>
  </div>

  <p class="footer"><?php echo s($cspBrand); ?> · Área privada de clientes · Si detectas algún error en tus datos, abre una consulta.</p>

<?php endif; ?>
</div>

</body>
</html>
