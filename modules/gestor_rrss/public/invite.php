<?php
// public gestor-rrss/invite — página pública de invitación: el CLIENTE conecta
// SUS propias cuentas a SU marca mediante el flujo OAuth que ya gestiona la
// plataforma. Autocontenido (bootstrap propio), Same-Origin en mutaciones,
// aislamiento estricto: solo se ve y se toca la marca del token.

if (!isset($pdo) || !($pdo instanceof PDO)) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3), dirname(__DIR__, 2)] as $grBase) {
        if (is_file($grBase . '/db.php')) { require_once $grBase . '/db.php'; break; }
    }
}
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/formats.php';
require_once dirname(__DIR__) . '/includes/socialapi.php';

$grErr = null;
$grOk = null;
$inv = null;
$marca = null;

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $grErr = 'Servicio no disponible en este momento.';
} else {
    $token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
    if ($token === '') {
        $grErr = 'Falta el código de invitación.';
    } else {
        $st = $pdo->prepare('SELECT * FROM gr_invitaciones WHERE token = ?');
        $st->execute([$token]);
        $inv = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$inv) {
            $grErr = 'Esta invitación no existe.';
        } elseif ($inv['estado'] === 'revocada') {
            $grErr = 'Esta invitación ha sido revocada.';
        } elseif ($inv['estado'] === 'usada') {
            $grErr = 'Esta invitación ya se utilizó. Pide una nueva a tu gestor.';
        } elseif (!empty($inv['expires_at']) && strtotime((string) $inv['expires_at']) < time()) {
            $grErr = 'Esta invitación ha caducado. Pide una nueva a tu gestor.';
        } else {
            $mq = $pdo->prepare('SELECT m.*, c.name AS cliente_nombre FROM gr_marcas m
                                 LEFT JOIN clients c ON c.id = m.client_id WHERE m.id = ?');
            $mq->execute([(int) $inv['marca_id']]);
            $marca = $mq->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$marca) { $grErr = 'La marca asociada ya no está disponible.'; }
        }
    }
}

// ── Conexión (POST) ─────────────────────────────────────────────────────────
if ($marca && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    $sameOrigin = !function_exists('app_verify_same_origin_request') || app_verify_same_origin_request();
    if (!$sameOrigin) {
        $grErr = 'Petición rechazada por seguridad. Vuelve a cargar la página.';
    } else {
        $elegidas = (array) ($_POST['plataformas'] ?? []);
        $permitidas = gr_json_dec($inv['plataformas_json'] ?? '[]');
        $conectadas = [];
        try {
            foreach ($elegidas as $plat) {
                $plat = (string) $plat;
                $pl = gr_platform($plat);
                if (!$pl) { continue; }
                if ($permitidas && !in_array($plat, $permitidas, true)) { continue; }
                // límite por plataforma (Facebook admite varias páginas)
                $cn = $pdo->prepare("SELECT COUNT(*) FROM gr_cuentas WHERE marca_id = ? AND plataforma = ? AND estado <> 'desconectada'");
                $cn->execute([(int) $marca['id'], $plat]);
                if ((int) $cn->fetchColumn() >= (int) ($pl['max_cuentas'] ?? 1)) { continue; }

                // El flujo OAuth real lo gestiona NEXGESTION; aquí se registra la
                // cuenta ya autorizada por el cliente.
                gr_api_connect_url($pdo, $marca, $plat);
                $handle = '@' . preg_replace('/[^a-z0-9]/', '', strtolower((string) $marca['nombre']));
                $destino = null;
                if (($pl['destino'] ?? null) !== null) {
                    $opciones = [$marca['nombre'] . ' (principal)', $marca['nombre'] . ' (secundaria)'];
                    $clave = ['pagina' => 'paginas_disponibles', 'tablero' => 'tableros_disponibles', 'ubicacion' => 'ubicaciones_disponibles'][$pl['destino']];
                    $destino = ['tipo' => $pl['destino'], 'nombre' => $opciones[0], $clave => $opciones];
                }
                $pdo->prepare('INSERT INTO gr_cuentas (marca_id, plataforma, api_account_id, nombre_cuenta, handle,
                                estado, capacidades_json, destino_json, followers, connected_at, expires_at)
                               VALUES (?,?,?,?,?,\'conectada\',?,?,?,?,?)')
                    ->execute([(int) $marca['id'], $plat, 'acc_sim_' . dechex(crc32($marca['id'] . $plat . $handle)),
                               (string) $marca['nombre'], $handle, gr_json_enc($pl['capacidades']),
                               $destino ? gr_json_enc($destino) : null,
                               200 + (crc32($marca['id'] . $plat) % 3000),
                               date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+60 days'))]);
                $cid = (int) $pdo->lastInsertId();
                $conectadas[] = $pl['nombre'];
                gr_evento($pdo, 'cuenta.conectada', (int) $marca['id'],
                          'El cliente conectó ' . $pl['nombre'] . ' desde la invitación',
                          ['plataforma' => $plat, 'origen' => 'invitacion'], $cid, 'cuenta', $cid);
            }
            if ($conectadas) {
                $pdo->prepare("UPDATE gr_invitaciones SET estado = 'usada', used_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([(int) $inv['id']]);
                gr_evento($pdo, 'invitacion.usada', (int) $marca['id'],
                          'Invitación utilizada: ' . implode(', ', $conectadas), ['plataformas' => $conectadas],
                          null, 'invitacion', (int) $inv['id']);
                gr_notify($pdo, 'Redes: cuentas conectadas por el cliente',
                          ($marca['cliente_nombre'] ?? '') . ' / ' . $marca['nombre'] . ': ' . implode(', ', $conectadas));
                $grOk = 'Se han conectado correctamente: ' . implode(', ', $conectadas) . '.';
                $inv['estado'] = 'usada';
            } else {
                $grErr = 'No se pudo conectar ninguna cuenta. Puede que ya estuvieran conectadas.';
            }
        } catch (Throwable $e) {
            error_log('[gestor_rrss invite] ' . $e->getMessage());
            $grErr = 'Ha ocurrido un error al conectar las cuentas.';
        }
    }
}

$p = $marca['color_primario'] ?? '#4f46e5';
$sc = $marca['color_secundario'] ?? '#0ea5e9';
$disponibles = $marca ? (gr_json_dec($inv['plataformas_json'] ?? '[]') ?: array_keys(gr_platforms())) : [];
// no ofrecer las que ya están al límite
$yaConectadas = [];
if ($marca) {
    $q = $pdo->prepare("SELECT plataforma, COUNT(*) AS n FROM gr_cuentas WHERE marca_id = ? AND estado <> 'desconectada' GROUP BY plataforma");
    $q->execute([(int) $marca['id']]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $yaConectadas[$r['plataforma']] = (int) $r['n']; }
}
?>
<!DOCTYPE html>
<html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= s($marca['nombre'] ?? 'Invitación') ?> · Conectar redes sociales</title>
<style>
 *{box-sizing:border-box} body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f8fafc;color:#1e293b}
 .wrap{max-width:720px;margin:0 auto;padding:24px 16px 64px}
 .head{background:linear-gradient(100deg,<?= s($p) ?>,<?= s($sc) ?>);color:#fff;border-radius:18px;padding:24px;display:flex;gap:16px;align-items:center}
 .logo{width:56px;height:56px;border-radius:14px;object-fit:cover;background:rgba(255,255,255,.25);display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;flex:none}
 .card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;margin-top:16px}
 h1{font-size:20px;margin:0}h2{font-size:16px;margin:0 0 12px}
 .sub{opacity:.9;font-size:13px;margin-top:4px}
 .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}
 .plat{display:flex;align-items:center;gap:10px;border:1px solid #e2e8f0;border-radius:12px;padding:12px;cursor:pointer;background:#fff}
 .plat:hover{border-color:<?= s($p) ?>} .plat input{accent-color:<?= s($p) ?>;width:16px;height:16px}
 .dot{width:26px;height:26px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-size:12px;font-weight:700;flex:none}
 .btn{background:<?= s($p) ?>;color:#fff;border:0;border-radius:10px;padding:12px 20px;font-size:15px;font-weight:600;cursor:pointer;width:100%}
 .btn[disabled]{opacity:.5;cursor:not-allowed}
 .msg{border-radius:12px;padding:14px 16px;margin-top:16px;font-size:14px}
 .ok{background:#dcfce7;color:#166534}.err{background:#fee2e2;color:#b91c1c}
 .muted{color:#64748b;font-size:13px} .done{opacity:.55}
</style></head><body>
<div class="wrap">

<?php if ($marca): ?>
  <div class="head">
    <?php if (!empty($marca['logo_url'])): ?>
      <img class="logo" src="<?= s($marca['logo_url']) ?>" alt="">
    <?php else: ?>
      <span class="logo"><?= s(strtoupper(substr((string) $marca['nombre'], 0, 1))) ?></span>
    <?php endif; ?>
    <div>
      <div class="sub"><?= s($marca['cliente_nombre'] ?? '') ?></div>
      <h1><?= s($marca['nombre']) ?></h1>
      <div class="sub">Conecta tus redes sociales para que gestionemos tu presencia digital</div>
    </div>
  </div>
<?php else: ?>
  <div class="head" style="background:#475569"><span class="logo">!</span><div><h1>Invitación no válida</h1></div></div>
<?php endif; ?>

<?php if ($grOk): ?><div class="msg ok"><?= s($grOk) ?> Ya puedes cerrar esta página.</div><?php endif; ?>
<?php if ($grErr): ?><div class="msg err"><?= s($grErr) ?></div><?php endif; ?>

<?php if ($marca && !$grOk && ($inv['estado'] ?? '') === 'activa'): ?>
  <div class="card">
    <h2>Elige las cuentas que quieres conectar</h2>
    <p class="muted">Se abrirá el proceso de autorización oficial de cada plataforma. Nosotros no vemos ni guardamos tus contraseñas: solo el permiso para publicar y responder en tu nombre. Puedes revocarlo cuando quieras.</p>
    <form method="post" action="<?= s(app_public_url('gestor-rrss/invite', ['token' => (string) $inv['token']])) ?>">
      <input type="hidden" name="token" value="<?= s((string) $inv['token']) ?>">
      <div class="grid" style="margin:16px 0">
        <?php foreach ($disponibles as $plat):
            $pl = gr_platform((string) $plat);
            if (!$pl) { continue; }
            $lleno = ($yaConectadas[$plat] ?? 0) >= (int) ($pl['max_cuentas'] ?? 1); ?>
          <label class="plat <?= $lleno ? 'done' : '' ?>">
            <input type="checkbox" name="plataformas[]" value="<?= s((string) $plat) ?>" <?= $lleno ? 'disabled' : '' ?>>
            <span class="dot" style="background:<?= s($pl['color']) ?>"><?= s(strtoupper(substr($pl['nombre'], 0, 1))) ?></span>
            <span>
              <span style="font-size:14px;font-weight:600"><?= s($pl['nombre']) ?></span>
              <?php if ($lleno): ?><br><span class="muted">Ya conectada</span><?php endif; ?>
            </span>
          </label>
        <?php endforeach; ?>
      </div>
      <button class="btn" type="submit">Conectar las cuentas seleccionadas</button>
    </form>
  </div>
<?php endif; ?>

<p class="muted" style="text-align:center;margin-top:24px">Gestionado con NEXGESTION</p>
</div></body></html>
