<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/public/inscripcion.php — public natacion/inscripcion
// Ficha de inscripción para la FAMILIA, abierta desde el enlace personal del correo «Invitar por correo».
// Autocontenida (bootstrap propio). Seguridad: token de invitación (un solo uso y con caducidad; en BD solo su
// SHA-256), Same-Origin en el POST, campo trampa y tiempo mínimo de relleno firmado con el token.
// Colores: los del tema del CRM que guardó el navegador del personal al enviar la última invitación.
// GET ?token=… muestra la ficha; POST (fetch, JSON) registra la inscripción y gasta la invitación.

declare(strict_types=1);

if (!isset($pdo) || !($pdo instanceof PDO)) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3), dirname(__DIR__, 2)] as $swimBase) {
        if (is_file($swimBase . '/db.php')) {
            require_once $swimBase . '/db.php';
            if (is_file($swimBase . '/helpers.php')) {
                require_once $swimBase . '/helpers.php';
            }
            break;
        }
    }
}
if (!function_exists('s')) {
    function s($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
require_once dirname(__DIR__) . '/includes/matriculas_helpers.php';

$swimToken = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$swimIsPost = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
$swimWhy = null;
$swimInv = null;
$swimSchool = 'Escuela de natación';
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $swimSchool = swim_mt_school_name($pdo);
        $swimInv = swim_schema_ready($pdo) ? swim_mt_invite_by_token($pdo, $swimToken, $swimWhy) : null;
    } catch (Throwable $e) {
        error_log('escuela_natacion public inscripcion: ' . $e->getMessage());
        $swimWhy = 'Servicio no disponible en este momento.';
    }
} else {
    $swimWhy = 'Servicio no disponible en este momento.';
}

// ── Envío (POST, JSON) ──────────────────────────────────────────────────────────────────────
if ($swimIsPost) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $out = static function (array $r): void {
        echo json_encode($r, JSON_UNESCAPED_UNICODE);
        exit;
    };
    if (function_exists('app_verify_same_origin_request') && !app_verify_same_origin_request()) {
        $out(['ok' => false, 'error' => 'Petición rechazada por seguridad. Vuelve a cargar la página.']);
    }
    if (!$swimInv) {
        $out(['ok' => false, 'error' => (string) $swimWhy, 'dead' => true]);
    }
    // Campo trampa y tiempo mínimo de relleno (firmado con el token para que no se pueda falsear).
    $ts = (int) ($_POST['_ts'] ?? 0);
    $sig = (string) ($_POST['_sig'] ?? '');
    if (trim((string) ($_POST['website'] ?? '')) !== '' || !hash_equals(hash_hmac('sha256', (string) $ts, $swimToken), $sig) || time() - $ts < 4 || time() - $ts > 6 * 3600) {
        $out(['ok' => false, 'error' => 'No se pudo validar el envío. Recarga la página e inténtalo de nuevo.']);
    }
    $post = $_POST;
    $post['period_id'] = (int) $swimInv['period_id'];
    unset($post['token'], $post['_ts'], $post['_sig'], $post['website']);
    $res = swim_ins_submit($pdo, $post, 'web');
    if (empty($res['ok'])) {
        $out(['ok' => false, 'error' => (string) ($res['error'] ?? 'No se pudo registrar la inscripción.'), 'field' => $res['field'] ?? null]);
    }
    swim_mt_invite_use($pdo, (int) $swimInv['id'], (int) $res['student_id']);
    $out(['ok' => true, 'message' => '¡Inscripción recibida! ' . $res['student_name'] . ' queda inscrito/a en ' . $res['period_name'] . '. La escuela se pondrá en contacto contigo para confirmar la plaza y el horario.']);
}

// ── Página (GET) ────────────────────────────────────────────────────────────────────────────
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
$swimData = null;
if ($swimInv) {
    try {
        $swimData = swim_mt_form_data($pdo, (int) $swimInv['period_id'], true);
        if ($swimData['selPeriod'] === null) {
            $swimInv = null;
            $swimWhy = 'El periodo de esta invitación ya no admite inscripciones. Contacta con la escuela.';
        }
    } catch (Throwable $e) {
        error_log('escuela_natacion public inscripcion form: ' . $e->getMessage());
        $swimInv = null;
        $swimWhy = 'Servicio no disponible en este momento.';
    }
}
$swimTs = time();
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Inscripción · <?php echo s($swimSchool); ?></title>
<style>
<?php echo isset($pdo) && $pdo instanceof PDO ? swim_mt_theme_css($pdo) : ''; ?>
html,body{margin:0;padding:0}
body{background:var(--color-neutral,#f2f3f5);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--color-primary,#17191c)}
.swim-pub-wrap{max-width:780px;margin:0 auto;padding:24px 16px 48px}
.swim-root.swim-pub{background:transparent;padding:0;min-height:0}
.swim-pub .swim-pub-head{margin:8px 0 20px}
.swim-pub .swim-pub-school{margin:0;font-size:13px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--sw-a-600)}
.swim-pub .swim-pub-h1{margin:6px 0 0;font-size:26px;line-height:32px;font-weight:900;color:var(--sw-n-900)}
.swim-pub .swim-pub-lead{margin:8px 0 0;font-size:14px;line-height:21px;color:var(--sw-n-600)}
.swim-pub .swim-pub-done{text-align:center;padding:36px 20px}
.swim-pub .swim-pub-done__ico{width:56px;height:56px;margin:0 auto 14px;border-radius:999px;display:grid;place-items:center;background:var(--sw-g-600);color:var(--sw-on)}
.swim-pub .swim-pub-done__ico.is-bad{background:var(--sw-y-500)}
.swim-pub .swim-pub-done p{margin:0;font-size:15px;line-height:22px;color:var(--sw-n-700)}
.swim-pub .swim-pub-foot{margin-top:18px;font-size:11px;color:var(--sw-n-500);text-align:center}
<?php echo swim_mt_css('.swim-root.swim-pub'); ?>
</style>
</head>
<body>
<div class="swim-pub-wrap">
<div class="swim-root swim-pub" data-module-root="escuela_natacion" data-swim-view="inscripcion_publica">
<?php echo swim_ui_assets(); ?>
  <header class="swim-pub-head">
    <p class="swim-pub-school"><?php echo s($swimSchool); ?></p>
    <h1 class="swim-pub-h1">Ficha de inscripción<?php echo $swimData ? ' · ' . s($swimData['selPeriod']['name']) : ''; ?></h1>
    <?php if ($swimData): ?>
      <p class="swim-pub-lead">Rellena los datos del alumno o alumna. Los campos con <span class="swim-in-req">*</span> son obligatorios. Al enviarla, la escuela revisará la plaza y el horario y se pondrá en contacto contigo.</p>
    <?php endif; ?>
  </header>

  <?php if (!$swimData): ?>
    <section class="swim-in-card swim-pub-done">
      <div class="swim-pub-done__ico is-bad"><?php echo swim_icon('x', 'swim-ico swim-ico--lg'); ?></div>
      <p><?php echo s((string) ($swimWhy ?? 'Este enlace de inscripción no es válido.')); ?></p>
    </section>
  <?php else: ?>
    <section class="swim-in-card" data-swim-pub-card>
      <?php echo swim_mt_form_html($swimData, ['can_create' => true, 'public' => true, 'lock_period' => true, 'email' => (string) $swimInv['email'], 'submit_label' => 'Enviar inscripción']); ?>
    </section>
    <section class="swim-in-card swim-pub-done hidden" data-swim-pub-done role="status">
      <div class="swim-pub-done__ico"><?php echo swim_icon('check', 'swim-ico swim-ico--lg'); ?></div>
      <p data-swim-pub-msg></p>
    </section>
  <?php endif; ?>
  <p class="swim-pub-foot">Enlace personal de un solo uso. Tus datos solo los usa <?php echo s($swimSchool); ?> para gestionar la inscripción.</p>
</div>
</div>
<?php if ($swimData): ?>
<script>
<?php echo swim_mt_form_js(); ?>
(function () {
  var form = document.querySelector('[data-swim-in-form]'); if (!form) return;
  var DATA = <?php echo swim_js(swim_mt_form_js_data($swimData, true)); ?>;
  var TOKEN = <?php echo swim_js($swimToken); ?>, TS = <?php echo swim_js((string) $swimTs); ?>, SIG = <?php echo swim_js(hash_hmac('sha256', (string) $swimTs, $swimToken)); ?>;
  var toast = function (m, t) { if (window.SwimUI) window.SwimUI.toast(m, t); else window.alert(m); };
  window.SwimInsForm(form, DATA, {
    onSubmit: function (fd, done) {
      fd.append('token', TOKEN); fd.append('_ts', TS); fd.append('_sig', SIG);
      fetch(window.location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .catch(function () { return { ok: false, error: 'No se pudo contactar con la escuela. Inténtalo de nuevo.' }; })
        .then(function (r) {
          done(r);
          if (!r || !r.ok) { toast((r && r.error) || 'No se pudo enviar la inscripción.', 'error'); if (r && r.dead) window.location.reload(); return; }
          document.querySelector('[data-swim-pub-card]').classList.add('hidden');
          var ok = document.querySelector('[data-swim-pub-done]'); ok.classList.remove('hidden');
          document.querySelector('[data-swim-pub-msg]').textContent = r.message;
          window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }
  });
})();
</script>
<?php endif; ?>
</body>
</html>
