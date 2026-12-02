<?php
// public gestor-rrss/aprobar — el CLIENTE aprueba o rechaza una publicación.
// Autocontenido, Same-Origin en mutaciones, aislamiento por token de post.

if (!isset($pdo) || !($pdo instanceof PDO)) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3), dirname(__DIR__, 2)] as $grBase) {
        if (is_file($grBase . '/db.php')) { require_once $grBase . '/db.php'; break; }
    }
}
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/formats.php';

$grErr = null;
$grOk = null;
$post = null;
$marca = null;
$destinos = [];

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $grErr = 'Servicio no disponible en este momento.';
} else {
    $token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
    if ($token === '') {
        $grErr = 'Falta el código de aprobación.';
    } else {
        $st = $pdo->prepare('SELECT * FROM gr_posts WHERE aprobacion_token = ?');
        $st->execute([$token]);
        $post = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$post) {
            $grErr = 'Este enlace de aprobación no es válido.';
        } else {
            $mq = $pdo->prepare('SELECT m.*, c.name AS cliente_nombre FROM gr_marcas m
                                 LEFT JOIN clients c ON c.id = m.client_id WHERE m.id = ?');
            $mq->execute([(int) $post['marca_id']]);
            $marca = $mq->fetch(PDO::FETCH_ASSOC) ?: null;
            $dq = $pdo->prepare('SELECT d.*, c.plataforma, c.nombre_cuenta, c.handle, c.avatar_url
                                 FROM gr_post_destinos d JOIN gr_cuentas c ON c.id = d.cuenta_id
                                 WHERE d.post_id = ?');
            $dq->execute([(int) $post['id']]);
            $destinos = $dq->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}

// ── Decisión (POST) ─────────────────────────────────────────────────────────
if ($post && $marca && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    $sameOrigin = !function_exists('app_verify_same_origin_request') || app_verify_same_origin_request();
    if (!$sameOrigin) {
        $grErr = 'Petición rechazada por seguridad. Vuelve a cargar la página.';
    } elseif ($post['estado'] !== 'pendiente_aprobacion') {
        $grErr = 'Esta publicación ya fue revisada.';
    } else {
        $decision = (string) ($_POST['decision'] ?? '');
        $comentario = trim((string) ($_POST['comentario'] ?? ''));
        try {
            if ($decision === 'aprobar') {
                $nuevoEstado = !empty($post['scheduled_at']) ? 'programado' : 'borrador';
                $pdo->prepare('UPDATE gr_posts SET estado = ?, aprobacion_comentario = ?, aprobacion_token = NULL,
                               updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                    ->execute([$nuevoEstado, $comentario !== '' ? $comentario : null, (int) $post['id']]);
                gr_evento($pdo, 'post.aprobado', (int) $marca['id'],
                          'El cliente aprobó la publicación' . ($comentario !== '' ? ': ' . $comentario : ''),
                          ['post_id' => (int) $post['id'], 'comentario' => $comentario], null, 'post', (int) $post['id']);
                gr_notify($pdo, 'Redes: publicación aprobada por el cliente',
                          ($marca['cliente_nombre'] ?? '') . ' / ' . $marca['nombre']
                          . ($nuevoEstado === 'programado' ? ' — quedará programada.' : ' — pendiente de programar.'));
                $grOk = $nuevoEstado === 'programado'
                    ? '¡Gracias! La publicación queda aprobada y se publicará en la fecha prevista.'
                    : '¡Gracias! La publicación queda aprobada.';
                $post['estado'] = $nuevoEstado;
            } elseif ($decision === 'rechazar') {
                if ($comentario === '') {
                    $grErr = 'Por favor, cuéntanos brevemente qué hay que cambiar.';
                } else {
                    $pdo->prepare("UPDATE gr_posts SET estado = 'rechazado', aprobacion_comentario = ?,
                                   aprobacion_token = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$comentario, (int) $post['id']]);
                    gr_evento($pdo, 'post.rechazado', (int) $marca['id'],
                              'El cliente rechazó la publicación: ' . $comentario,
                              ['post_id' => (int) $post['id'], 'comentario' => $comentario], null, 'post', (int) $post['id']);
                    gr_notify($pdo, 'Redes: publicación rechazada por el cliente',
                              ($marca['cliente_nombre'] ?? '') . ' / ' . $marca['nombre'] . ': ' . $comentario);
                    $grOk = 'Gracias por tu comentario. El equipo revisará los cambios.';
                    $post['estado'] = 'rechazado';
                }
            } else {
                $grErr = 'Indica si apruebas o rechazas la publicación.';
            }
        } catch (Throwable $e) {
            error_log('[gestor_rrss aprobar] ' . $e->getMessage());
            $grErr = 'Ha ocurrido un error al registrar tu decisión.';
        }
    }
}

$p = $marca['color_primario'] ?? '#4f46e5';
$sc = $marca['color_secundario'] ?? '#0ea5e9';
$media = $post ? gr_json_dec($post['media_json'] ?? '[]') : [];
$hashtags = $post ? gr_json_dec($post['hashtags_json'] ?? '[]') : [];
?>
<!DOCTYPE html>
<html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Revisar publicación<?= $marca ? ' · ' . s($marca['nombre']) : '' ?></title>
<style>
 *{box-sizing:border-box} body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f8fafc;color:#1e293b}
 .wrap{max-width:680px;margin:0 auto;padding:24px 16px 64px}
 .head{background:linear-gradient(100deg,<?= s($p) ?>,<?= s($sc) ?>);color:#fff;border-radius:18px;padding:22px;display:flex;gap:14px;align-items:center}
 .logo{width:50px;height:50px;border-radius:13px;object-fit:cover;background:rgba(255,255,255,.25);display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:700;flex:none}
 .card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;margin-top:16px}
 h1{font-size:19px;margin:0}h2{font-size:15px;margin:0 0 10px}
 .sub{opacity:.9;font-size:13px;margin-top:3px}
 .msg{border-radius:12px;padding:14px 16px;margin-top:16px;font-size:14px}
 .ok{background:#dcfce7;color:#166534}.err{background:#fee2e2;color:#b91c1c}
 .muted{color:#64748b;font-size:13px}
 .texto{white-space:pre-wrap;font-size:15px;line-height:1.5;margin:0 0 12px}
 .mediagrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px;margin-bottom:12px}
 .mediagrid img{width:100%;border-radius:10px;display:block}
 .chip{display:inline-flex;align-items:center;gap:5px;border-radius:9999px;padding:4px 10px;font-size:12px;background:#f1f5f9;color:#334155;margin:0 4px 4px 0}
 .btn{border:0;border-radius:10px;padding:12px 20px;font-size:15px;font-weight:600;cursor:pointer;flex:1}
 .btn-ok{background:#16a34a;color:#fff}.btn-no{background:#fff;color:#b91c1c;border:1px solid #fecaca}
 textarea{width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px;font-family:inherit;font-size:14px;resize:vertical}
</style></head><body>
<div class="wrap">

<?php if ($marca): ?>
  <div class="head">
    <?php if (!empty($marca['logo_url'])): ?><img class="logo" src="<?= s($marca['logo_url']) ?>" alt="">
    <?php else: ?><span class="logo"><?= s(strtoupper(substr((string) $marca['nombre'], 0, 1))) ?></span><?php endif; ?>
    <div>
      <div class="sub"><?= s($marca['cliente_nombre'] ?? '') ?></div>
      <h1><?= s($marca['nombre']) ?></h1>
      <div class="sub">Revisa esta publicación antes de que se publique</div>
    </div>
  </div>
<?php else: ?>
  <div class="head" style="background:#475569"><span class="logo">!</span><div><h1>Enlace no válido</h1></div></div>
<?php endif; ?>

<?php if ($grOk): ?><div class="msg ok"><?= s($grOk) ?></div><?php endif; ?>
<?php if ($grErr): ?><div class="msg err"><?= s($grErr) ?></div><?php endif; ?>

<?php if ($post && $marca): ?>
  <div class="card">
    <h2>Vista previa</h2>
    <?php if ($media): ?>
      <div class="mediagrid">
        <?php foreach ($media as $m): ?>
          <img src="<?= s((string) ($m['url'] ?? '')) ?>" alt="">
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="texto"><?= s((string) $post['texto']) ?></p>
    <?php if ($hashtags): ?>
      <p style="margin:0 0 12px;color:<?= s($p) ?>;font-size:14px">
        <?= s(implode(' ', array_map(static fn($h) => str_starts_with((string) $h, '#') ? $h : '#' . $h, $hashtags))) ?></p>
    <?php endif; ?>
    <div>
      <?php foreach ($destinos as $d):
          $pl = gr_platform((string) $d['plataforma']); ?>
        <span class="chip" style="background:<?= s(($pl['color'] ?? '#64748b')) ?>14;color:<?= s($pl['color'] ?? '#334155') ?>">
          <?= s($pl['nombre'] ?? $d['plataforma']) ?> · <?= s((string) $d['handle']) ?></span>
      <?php endforeach; ?>
    </div>
    <?php if (!empty($post['scheduled_at'])): ?>
      <p class="muted" style="margin-top:10px">Programada para el <?= s(gr_fmt_fecha($post['scheduled_at'])) ?></p>
    <?php endif; ?>
  </div>

  <?php if ($post['estado'] === 'pendiente_aprobacion' && !$grOk): ?>
    <form class="card" method="post" action="<?= s(app_public_url('gestor-rrss/aprobar', ['token' => (string) ($_GET['token'] ?? $_POST['token'] ?? '')])) ?>">
      <input type="hidden" name="token" value="<?= s((string) ($_GET['token'] ?? $_POST['token'] ?? '')) ?>">
      <h2>Tu decisión</h2>
      <p class="muted" style="margin-top:0">Si necesitas cambios, cuéntanos qué modificar (obligatorio al rechazar).</p>
      <textarea name="comentario" rows="3" placeholder="Comentarios para el equipo (opcional si apruebas)"><?= s((string) ($_POST['comentario'] ?? '')) ?></textarea>
      <div style="display:flex;gap:10px;margin-top:12px">
        <button class="btn btn-ok" type="submit" name="decision" value="aprobar">Aprobar publicación</button>
        <button class="btn btn-no" type="submit" name="decision" value="rechazar">Pedir cambios</button>
      </div>
    </form>
  <?php elseif (!$grOk): ?>
    <div class="card">
      <p class="muted" style="margin:0">Esta publicación ya fue revisada (estado actual: <strong><?= s((string) $post['estado']) ?></strong>).
        <?php if (!empty($post['aprobacion_comentario'])): ?><br>Comentario registrado: «<?= s((string) $post['aprobacion_comentario']) ?>»<?php endif; ?>
      </p>
    </div>
  <?php endif; ?>
<?php endif; ?>

<p class="muted" style="text-align:center;margin-top:24px">Gestionado con NEXGESTION</p>
</div></body></html>
