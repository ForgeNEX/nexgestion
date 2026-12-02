<?php
/**
 * Grupo Huerta · PORTAL PÚBLICO DEL CLIENTE DE REFORMAS (alias huerta/portal) — página
 * standalone SIN el shell del CRM (HTML completo propio, Tailwind local).
 * AUTOCONTENIDO: si no entró por router.php hace su propio require de db.php.
 * Same-Origin en todos los POST. Patrón PRG: los POST con éxito redirigen.
 *
 * Acceso DEMO: selector de cliente por email (sin contraseña, badge "demo");
 * la sesión vive en $_SESSION['hue_portal_client_id'] (no pisa la del CRM).
 *
 * El cliente ve SOLO lo suyo:
 *   1) sus obras con estado y % de progreso (barra)
 *   2) sus presupuestos con desglose por capítulos y [Aceptar presupuesto]
 *      si estado='enviado' (POST → hue_presupuesto_aceptar → nº de obra creada)
 *   3) sus pagos pendientes y realizados (cobros de hue_tesoreria, solo lectura;
 *      las facturas se emiten y envían desde la facturación del core)
 *   4) documentos de sus obras con visible_cliente=1
 * (Postventa, garantías e incidencias del cliente quedaron fuera del alcance.)
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $hueBootstrap) {
        if (is_file($hueBootstrap)) { require_once $hueBootstrap; break; }
    }
}
require_once __DIR__ . '/../includes/engine.php'; // arrastra helpers (hue_money, hue_date_es, catálogos…)
if (session_status() !== PHP_SESSION_ACTIVE) @session_start();

/** @var PDO $pdo */
$pdo = $GLOBALS['pdo'];

$gopMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($gopMethod, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo 'Método HTTP no permitido.';
    return;
}

/** URL pública canónica vía helper del core (regla: no construir router.php?public...= a mano). */
if (!function_exists('gop_url')) {
    function gop_url(): string {
        return function_exists('app_public_url')
            ? app_public_url('huerta/portal')
            : 'router.php?public=huerta/portal'; // fallback solo para entornos sin el helper
    }
}
$gopUrl = gop_url();

if (!function_exists('gop_redirect')) {
    function gop_redirect(string $qs = ''): void {
        header('Location: ' . gop_url() . $qs);
        exit;
    }
}

/** Same-Origin en POST: si llega Origin o Referer, su host debe coincidir. */
if (!function_exists('gop_reject_cross_site_post')) {
    function gop_reject_cross_site_post(): void {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') return;
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '') return; // CLI / tests
        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $h) {
            $v = (string)($_SERVER[$h] ?? '');
            if ($v === '') continue;
            $vHost = (string)(parse_url($v, PHP_URL_HOST) ?? '');
            $vPort = parse_url($v, PHP_URL_PORT);
            if ($vPort !== null) $vHost .= ':' . $vPort;
            if (!hash_equals(strtolower($host), strtolower($vHost)) && !hash_equals(strtolower(explode(':', $host)[0]), strtolower($vHost))) {
                http_response_code(403);
                echo 'Petición rechazada (Same-Origin).';
                exit;
            }
            return; // basta con validar la primera cabecera presente
        }
    }
}
gop_reject_cross_site_post();

// ── 1 · Logout (solo la sesión del portal) ───────────────────────────────────
if ((string)($_GET['logout'] ?? '') === '1') {
    unset($_SESSION['hue_portal_client_id']);
    gop_redirect('&bye=1');
}

// ── 2 · Login: email + código de acceso del cliente ──────────────────────────
// El modo demo (selector con todos los clientes y sin clave) queda DESACTIVADO
// por defecto; se reactiva poniendo el ajuste hue_portal_demo a 1.
$gopDemo = (string)hue_setting_get('hue_portal_demo', '0') === '1';

if ($gopMethod === 'POST' && (string)($_POST['gop'] ?? '') === 'login') {
    // Freno de fuerza bruta: 8 intentos por minuto y por IP (helper del core si
    // lo hay) y 10 por sesión; el código tiene 32^8 combinaciones.
    $gopIp = function_exists('app_client_ip') ? (string)app_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (function_exists('app_rate_limit_allow')
        && !app_rate_limit_allow('huerta_erp_portal_login|' . ($gopIp !== '' ? $gopIp : 'unknown'), 8, 60)) {
        gop_redirect('&err=' . rawurlencode('Demasiados intentos. Espera un minuto e inténtalo de nuevo.'));
    }
    $_SESSION['hue_portal_try'] = (int)($_SESSION['hue_portal_try'] ?? 0) + 1;
    if ((int)$_SESSION['hue_portal_try'] > 10) {
        gop_redirect('&err=' . rawurlencode('Demasiados intentos fallidos. Cierra el navegador y vuelve a entrar.'));
    }

    if ($gopDemo && (int)($_POST['client_id'] ?? 0) > 0) {
        // Modo demo explícito: entrada directa por id del selector.
        $cid = (int)$_POST['client_id'];
        $st = $pdo->prepare('SELECT id FROM clients WHERE id = ?');
        $st->execute([$cid]);
        if ((int)$st->fetchColumn() > 0) {
            $_SESSION['hue_portal_client_id'] = $cid;
            unset($_SESSION['hue_portal_try']);
            gop_redirect('&hola=1');
        }
        gop_redirect('&err=login');
    }

    $gopEmail  = trim((string)($_POST['email'] ?? ''));
    $gopCodigo = (string)($_POST['codigo'] ?? '');
    $cid = 0;
    if ($gopEmail !== '') {
        $st = $pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = LOWER(?) ORDER BY id LIMIT 1');
        $st->execute([$gopEmail]);
        $cid = (int)$st->fetchColumn();
    }
    // Mismo mensaje tanto si el email no existe como si el código no coincide:
    // así el portal no sirve para averiguar qué emails son clientes.
    if ($cid > 0 && hue_portal_codigo_valido($cid, $gopCodigo)) {
        $_SESSION['hue_portal_client_id'] = $cid;
        unset($_SESSION['hue_portal_try']);
        gop_redirect('&hola=1');
    }
    gop_redirect('&err=' . rawurlencode('Email o código de acceso incorrectos.'));
}

$meId = (int)($_SESSION['hue_portal_client_id'] ?? 0);
$me   = $meId > 0 ? hue_fetch('clients', $meId) : null;
if ($meId > 0 && !$me) { unset($_SESSION['hue_portal_client_id']); $meId = 0; }


if ($me) {
    // ── 3 · Aceptación digital de presupuesto (mismo flujo pre_aceptar) ─────
    if ($gopMethod === 'POST' && (string)($_POST['gop'] ?? '') === 'aceptar') {
        $pid = (int)($_POST['presupuesto_id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM hue_presupuestos WHERE id = ? AND client_id = ?");
        $st->execute([$pid, $meId]);
        $pre = $st->fetch();
        if (!$pre || $pre['estado'] !== 'enviado') {
            gop_redirect('&err=' . rawurlencode('El presupuesto no está disponible para aceptar.'));
        }
        $res = hue_presupuesto_aceptar($pdo, $pid, 1);
        if (!empty($res['ok'])) {
            $numObra = '';
            if (!empty($res['obra_id'])) {
                $o = hue_fetch('hue_obras', (int)$res['obra_id']);
                $numObra = $o ? (string)$o['numero'] : '';
            }
            hue_audit('portal', 'hue_presupuestos', $pid, 'aceptar_portal', 'estado', 'enviado', 'aceptado');
            gop_redirect('&aceptado=' . rawurlencode((string)$pre['numero']) . '&obra=' . rawurlencode($numObra));
        }
        gop_redirect('&err=' . rawurlencode('No se pudo aceptar el presupuesto: ' . (string)($res['error'] ?? 'error desconocido')));
    }
}

// ── 5 · Datos del cliente logueado (SOLO lo suyo) ────────────────────────────
$obras = $presus = $cobros = $documentos = [];
$capsByPre = [];
if ($me) {
    $st = $pdo->prepare('SELECT * FROM hue_obras WHERE client_id = ? ORDER BY numero DESC');
    $st->execute([$meId]); $obras = $st->fetchAll();

    $st = $pdo->prepare('SELECT * FROM hue_presupuestos WHERE client_id = ? ORDER BY numero DESC');
    $st->execute([$meId]); $presus = $st->fetchAll();
    if ($presus) {
        $ids = implode(',', array_map(fn($p) => (int)$p['id'], $presus));
        $qc = $pdo->query("SELECT cap.presupuesto_id, cap.codigo, cap.nombre,
                                  COALESCE((SELECT SUM(p.importe) FROM hue_presupuesto_partidas p WHERE p.capitulo_id = cap.id),0) AS importe
                             FROM hue_presupuesto_capitulos cap
                            WHERE cap.presupuesto_id IN ($ids) ORDER BY cap.presupuesto_id, cap.orden, cap.id");
        foreach ($qc->fetchAll() as $c) $capsByPre[(int)$c['presupuesto_id']][] = $c;
    }

    // Cobros al cliente (por cliente o por sus obras): pendientes primero
    $st = $pdo->prepare("SELECT t.*, o.numero AS obra_numero
                           FROM hue_tesoreria t LEFT JOIN hue_obras o ON o.id = t.obra_id
                          WHERE t.tipo = 'cobro' AND (t.client_id = ? OR o.client_id = ?)
                          ORDER BY CASE t.estado WHEN 'vencido' THEN 0 WHEN 'previsto' THEN 1 ELSE 2 END, t.fecha_prevista");
    $st->execute([$meId, $meId]); $cobros = $st->fetchAll();

    $st = $pdo->prepare("SELECT d.*, o.numero AS obra_numero
                           FROM hue_documentos d JOIN hue_obras o ON o.id = d.obra_id
                          WHERE o.client_id = ? AND d.visible_cliente = 1
                          ORDER BY d.obra_id, d.nombre, d.version DESC");
    $st->execute([$meId]); $documentos = $st->fetchAll();
}

// Selector demo: SOLO si el ajuste hue_portal_demo está activado. Fuera de ese
// modo no se lista ningún cliente (la lista de emails era en sí una fuga).
$clientesDemo = $gopDemo ? $pdo->query('SELECT id, name, email FROM clients ORDER BY name')->fetchAll() : [];

$empresa = (string)hue_setting_get('hue_empresa_nombre', hue_setting_get('brand_name', 'Grupo Huerta'));

$estadosObraP = hue_estados_obra();
$estadosPreP  = hue_estados_presupuesto();
$estadosCobP  = ['previsto' => ['label' => 'Pendiente', 'color' => 'sky'], 'vencido' => ['label' => 'Vencido', 'color' => 'red'], 'realizado' => ['label' => 'Pagado', 'color' => 'emerald']];

/** Badge simple del portal (sin dependencias del shell del CRM). */
if (!function_exists('gop_badge')) {
    function gop_badge(array $catalog, ?string $key): string {
        $m = $catalog[$key] ?? ['label' => (string)$key, 'color' => 'slate'];
        $tonos = [
            'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'blue'    => 'bg-blue-50 text-blue-700 border-blue-200',
            'indigo'  => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            'violet'  => 'bg-violet-50 text-violet-700 border-violet-200',
            'sky'     => 'bg-sky-50 text-sky-700 border-sky-200',
            'amber'   => 'bg-amber-50 text-amber-700 border-amber-200',
            'orange'  => 'bg-orange-50 text-orange-700 border-orange-200',
            'red'     => 'bg-red-50 text-red-700 border-red-200',
            'rose'    => 'bg-rose-50 text-rose-700 border-rose-200',
            'slate'   => 'bg-slate-100 text-slate-600 border-slate-200',
        ];
        $cls = $tonos[(string)($m['color'] ?? 'slate')] ?? $tonos['slate'];
        return '<span class="inline-flex items-center px-2 py-0.5 rounded-full border text-[11px] font-semibold ' . $cls . '">' . s((string)$m['label']) . '</span>';
    }
}

$msgOk = '';
if (isset($_GET['aceptado'])) {
    $msgOk = 'Presupuesto ' . (string)$_GET['aceptado'] . ' aceptado correctamente.'
           . ((string)($_GET['obra'] ?? '') !== '' ? ' Hemos abierto tu obra ' . (string)$_GET['obra'] . ': te iremos informando del avance aquí mismo.' : '');
} elseif (isset($_GET['hola'])) {
    $msgOk = 'Bienvenido a tu área de cliente.';
} elseif (isset($_GET['bye'])) {
    $msgOk = 'Sesión cerrada. ¡Hasta pronto!';
}
$msgErr = (string)($_GET['err'] ?? '') === 'login' ? 'Selecciona un cliente válido.' : (string)($_GET['err'] ?? '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Portal del cliente · <?= s($empresa) ?></title>
  <script src="assets/vendor/tailwind/tailwindcss.js"></script>
  <style>[x-cloak]{display:none}</style>
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen">

  <!-- Cabecera del portal -->
  <header class="bg-slate-900 text-white">
    <div class="max-w-5xl mx-auto px-4 py-4 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <div class="w-9 h-9 rounded-xl bg-indigo-500 flex items-center justify-center font-bold text-lg">H</div>
        <div>
          <p class="font-bold text-[15px] leading-tight"><?= s($empresa) ?></p>
          <p class="text-[11px] text-slate-400">Portal del cliente · obras, presupuestos y pagos</p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <?php if ($gopDemo): ?><span class="px-2 py-0.5 rounded-full bg-amber-400/20 border border-amber-400/40 text-amber-300 text-[10.5px] font-bold uppercase tracking-wide">demo</span><?php endif; ?>
        <?php if ($me): ?>
          <span class="text-[12.5px] text-slate-300 hidden sm:inline"><?= s((string)$me['name']) ?> · <?= s((string)($me['email'] ?? '')) ?></span>
          <a href="<?= s($gopUrl) ?>&logout=1" class="px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-[12px] font-semibold">Salir</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="max-w-5xl mx-auto px-4 py-6 space-y-6">

    <?php if ($msgOk !== ''): ?>
      <div class="rounded-xl border border-emerald-300 bg-emerald-50 text-emerald-800 px-4 py-3 text-[13px] font-medium"><?= s($msgOk) ?></div>
    <?php endif; ?>
    <?php if ($msgErr !== ''): ?>
      <div class="rounded-xl border border-rose-300 bg-rose-50 text-rose-800 px-4 py-3 text-[13px] font-medium"><?= s($msgErr) ?></div>
    <?php endif; ?>

    <?php if (!$me): ?>
    <!-- ══════════ ACCESO: email + código del cliente ══════════ -->
    <div class="max-w-md mx-auto bg-white rounded-2xl border border-slate-200 shadow-sm p-6 mt-6">
      <h1 class="text-[17px] font-bold mb-1">Accede a tu área de cliente</h1>
      <p class="text-[12.5px] text-slate-500 mb-4">Introduce tu email y el código de acceso que te ha facilitado <?= s($empresa) ?>.</p>
      <form method="post" action="<?= s($gopUrl) ?>" class="space-y-3">
        <input type="hidden" name="gop" value="login">
        <label class="block text-[12px] font-semibold text-slate-600">Tu email
          <input type="email" name="email" required autocomplete="email" placeholder="tucorreo@ejemplo.es"
                 class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-[13px] bg-white">
        </label>
        <label class="block text-[12px] font-semibold text-slate-600">Código de acceso
          <input type="text" name="codigo" required inputmode="text" autocomplete="one-time-code" maxlength="12"
                 placeholder="XXXXXXXX" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-[13px] bg-white font-mono tracking-[0.2em] uppercase">
        </label>
        <button type="submit" class="w-full py-2.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-[13.5px] font-bold">Entrar</button>
        <p class="text-[10.5px] text-slate-400 text-center">¿No tienes código? Pídelo a <?= s($empresa) ?>.</p>
      </form>

      <?php if ($gopDemo && $clientesDemo): ?>
      <!-- Modo demo (ajuste hue_portal_demo = 1): entrada sin código para enseñar el producto. -->
      <div class="mt-5 pt-4 border-t border-slate-200">
        <p class="text-[11px] font-bold uppercase tracking-wide text-amber-600 mb-2">Modo demostración</p>
        <form method="post" action="<?= s($gopUrl) ?>" class="space-y-2">
          <input type="hidden" name="gop" value="login">
          <select name="client_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-[13px] bg-white">
            <?php foreach ($clientesDemo as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= s((string)($c['email'] ?: 'sin email') . ' — ' . (string)$c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="w-full py-2 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-700 text-[12.5px] font-semibold">Entrar sin código (demo)</button>
        </form>
      </div>
      <?php endif; ?>
    </div>

    <?php else: ?>
    <!-- ══════════ 1 · MIS OBRAS ══════════ -->
    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h2 class="text-[15px] font-bold mb-3">Mis obras</h2>
      <?php if (!$obras): ?><p class="text-[12.5px] text-slate-400">No tienes obras en curso.</p><?php endif; ?>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <?php foreach ($obras as $o): $pg = max(0, min(100, (float)$o['progreso_pct'])); ?>
        <div class="rounded-xl border border-slate-200 p-4">
          <div class="flex items-start justify-between gap-2 mb-1">
            <div>
              <p class="font-mono text-[11px] text-slate-400"><?= s($o['numero']) ?></p>
              <p class="text-[13px] font-semibold leading-snug"><?= s($o['nombre']) ?></p>
            </div>
            <?= gop_badge($estadosObraP, $o['estado']) ?>
          </div>
          <p class="text-[11px] text-slate-500 mb-2">
            <?= s(hue_date_es($o['fecha_inicio']) ?: '—') ?> → <?= s(hue_date_es($o['fecha_fin_real'] ?: $o['fecha_fin_prevista']) ?: '—') ?>
            <?= $o['direccion'] ? ' · ' . s($o['direccion']) : '' ?>
          </p>
          <div class="flex items-center gap-2">
            <div class="flex-1 h-2.5 rounded-full bg-slate-100 overflow-hidden">
              <div class="h-full rounded-full <?= $pg >= 100 ? 'bg-emerald-500' : 'bg-indigo-500' ?>" style="width:<?= $pg ?>%"></div>
            </div>
            <span class="text-[12px] font-bold text-slate-600 w-11 text-right"><?= number_format($pg, 0, ',', '.') ?>%</span>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- ══════════ 2 · MIS PRESUPUESTOS (con aceptación digital) ══════════ -->
    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h2 class="text-[15px] font-bold mb-3">Mis presupuestos</h2>
      <?php if (!$presus): ?><p class="text-[12.5px] text-slate-400">No tienes presupuestos.</p><?php endif; ?>
      <div class="space-y-3">
        <?php foreach ($presus as $p): $caps = $capsByPre[(int)$p['id']] ?? []; ?>
        <details class="rounded-xl border border-slate-200 overflow-hidden">
          <summary class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 cursor-pointer hover:bg-slate-50">
            <span class="flex items-center gap-2">
              <span class="font-mono text-[11.5px] text-slate-400"><?= s($p['numero']) ?></span>
              <span class="text-[13px] font-semibold"><?= s(hue_type_label($p['tipo_obra'])) ?></span>
              <?= gop_badge($estadosPreP, $p['estado']) ?>
            </span>
            <span class="text-[14px] font-bold text-slate-800"><?= s(hue_money($p['pec'])) ?></span>
          </summary>
          <div class="border-t border-slate-100 px-4 py-3 bg-slate-50/60">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mb-2">Desglose por capítulos</p>
            <?php if (!$caps): ?><p class="text-[12px] text-slate-400">Presupuesto sin capítulos desglosados.</p>
            <?php else: ?>
            <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
              <tbody>
                <?php foreach ($caps as $c): ?>
                <tr class="border-b border-slate-100 last:border-0">
                  <td class="py-1.5 pr-2 font-mono text-[11px] text-slate-400 w-14"><?= s($c['codigo']) ?></td>
                  <td class="py-1.5 pr-2"><?= s($c['nombre']) ?></td>
                  <td class="py-1.5 text-right font-semibold whitespace-nowrap"><?= s(hue_money($c['importe'])) ?></td>
                </tr>
                <?php endforeach; ?>
                <tr>
                  <td colspan="2" class="py-1.5 pr-2 text-right text-[11.5px] text-slate-500">Total ejecución por contrata (impuestos no incluidos)</td>
                  <td class="py-1.5 text-right font-bold whitespace-nowrap"><?= s(hue_money($p['pec'])) ?></td>
                </tr>
              </tbody>
            </table></div>
            <?php endif; ?>
            <?php if ($p['estado'] === 'enviado'): ?>
            <form method="post" action="<?= s($gopUrl) ?>" class="mt-3 flex items-center justify-end gap-2"
                  onsubmit="return confirm('¿Aceptar el presupuesto <?= s($p['numero']) ?> por <?= s(hue_money($p['pec'])) ?>? Se abrirá tu obra automáticamente.');">
              <input type="hidden" name="gop" value="aceptar">
              <input type="hidden" name="presupuesto_id" value="<?= (int)$p['id'] ?>">
              <span class="text-[11px] text-slate-500">Aceptación digital: quedará registrada con fecha y hora.</span>
              <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[12.5px] font-bold">Aceptar presupuesto</button>
            </form>
            <?php elseif ($p['estado'] === 'aceptado'): ?>
            <p class="mt-3 text-right text-[11.5px] text-emerald-700 font-semibold">Presupuesto aceptado<?= $p['obra_id'] ? ' · obra ' . s((string)(hue_fetch('hue_obras', (int)$p['obra_id'])['numero'] ?? '')) : '' ?>.</p>
            <?php endif; ?>
          </div>
        </details>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- ══════════ 3 · MIS PAGOS (cobros previstos y realizados) ══════════ -->
    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h2 class="text-[15px] font-bold mb-3">Mis pagos</h2>
      <?php if (!$cobros): ?><p class="text-[12.5px] text-slate-400">No tienes pagos pendientes ni registrados.</p>
      <?php else: ?>
      <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
        <thead><tr class="text-left text-[10.5px] uppercase tracking-wide text-slate-400 border-b border-slate-200">
          <th class="py-1.5 pr-2">Concepto</th><th class="py-1.5 pr-2">Factura</th><th class="py-1.5 pr-2">Importe</th><th class="py-1.5 pr-2">Estado</th><th class="py-1.5">Fecha</th>
        </tr></thead>
        <tbody>
          <?php foreach ($cobros as $c): ?>
          <tr class="border-b border-slate-100 last:border-0">
            <td class="py-2 pr-2"><?= s($c['concepto']) ?><?= $c['obra_numero'] ? '<span class="block font-mono text-[10.5px] text-slate-400">' . s($c['obra_numero']) . '</span>' : '' ?></td>
            <td class="py-2 pr-2 font-mono text-[11.5px] text-slate-500"><?= s((string)($c['factura_ref'] ?? '') ?: '—') ?></td>
            <td class="py-2 pr-2 font-semibold whitespace-nowrap"><?= s(hue_money($c['importe'])) ?></td>
            <td class="py-2 pr-2"><?= gop_badge($estadosCobP, $c['estado']) ?></td>
            <td class="py-2 whitespace-nowrap text-slate-500"><?= s(hue_date_es($c['estado'] === 'realizado' ? ($c['fecha_real'] ?: $c['fecha_prevista']) : $c['fecha_prevista']) ?: '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="text-[10.5px] text-slate-400 mt-2">Las facturas te llegan por correo desde nuestra facturación; aquí ves el estado de cada pago.</p>
      <?php endif; ?>
    </section>

    <!-- ══════════ 4 · DOCUMENTOS DE MIS OBRAS ══════════ -->
    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h2 class="text-[15px] font-bold mb-3">Documentos de mis obras</h2>
      <?php if (!$documentos): ?><p class="text-[12.5px] text-slate-400">No hay documentos compartidos contigo todavía.</p>
      <?php else: ?>
      <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
        <thead><tr class="text-left text-[10.5px] uppercase tracking-wide text-slate-400 border-b border-slate-200">
          <th class="py-1.5 pr-2">Documento</th><th class="py-1.5 pr-2">Tipo</th><th class="py-1.5 pr-2">Versión</th><th class="py-1.5">Obra</th>
        </tr></thead>
        <tbody>
          <?php foreach ($documentos as $d): ?>
          <tr class="border-b border-slate-100 last:border-0">
            <td class="py-2 pr-2 font-medium"><?= s($d['nombre']) ?></td>
            <td class="py-2 pr-2 text-slate-500"><?= s(hue_tipos_documento()[$d['tipo']]['label'] ?? $d['tipo']) ?></td>
            <td class="py-2 pr-2 text-slate-500">v<?= (int)$d['version'] ?></td>
            <td class="py-2 font-mono text-[11px] text-slate-400"><?= s($d['obra_numero']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="text-[10.5px] text-slate-400 mt-2">Solo ves los documentos que Grupo Huerta ha marcado como visibles para ti.</p>
      <?php endif; ?>
    </section>
    <?php endif; ?>

  </main>

  <footer class="max-w-5xl mx-auto px-4 pb-8 text-center text-[11px] text-slate-400">
    <?= s($empresa) ?> · Portal del cliente
  </footer>
</body>
</html>
