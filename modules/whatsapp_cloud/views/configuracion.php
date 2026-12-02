<?php
/**
 * whatsapp · Vista wa_configuracion (solo administradores del módulo).
 * Pestañas: Conexión · Agentes · Automatizaciones · Notificaciones · IA · Firma.
 * Cada sección tiene su propio formulario wa-ajax-form → config_save (seccion=…).
 */
require_once __DIR__ . '/../includes/ui_common.php';
require_once __DIR__ . '/../includes/whatsapp_api.php';
require_once __DIR__ . '/../includes/ai_helper.php';

if (!function_exists('s')) {
    function s($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}

/** @var PDO $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    echo '<div class="p-4 text-sm" style="color:#b91c1c">No hay conexión de base de datos disponible.</div>';
    return;
}

$userId = wa_current_user_id();
$agente = wa_current_agent($pdo, $userId);
try {
    $totalAgentes = (int) $pdo->query('SELECT COUNT(*) FROM wa_agentes')->fetchColumn();
} catch (Throwable $e) { $totalAgentes = 0; }
$primerArranque = $totalAgentes === 0;
$esAdmin = $agente['rol'] === 'admin';

wa_shell_open($pdo, [
    'active' => 'wa_configuracion',
    'title' => 'WhatsApp · Configuración',
    'description' => 'Conexión con WhatsApp Cloud API, agentes, automatizaciones, notificaciones, IA y firma.',
]);

if (!$esAdmin && !$primerArranque) {
    echo '<div class="rounded-2xl border bg-white p-6 flex items-start gap-3" style="border-color:#fecaca">'
       . '<i data-lucide="shield-alert" style="width:22px;height:22px;color:#dc2626;flex:none"></i>'
       . '<div><p class="font-semibold" style="color:#991b1b;margin:0">Solo los administradores del módulo pueden acceder a esta sección.</p>'
       . '<p class="text-sm" style="color:#64748b;margin:6px 0 0">Pide a un administrador de WhatsApp que te asigne el rol desde Configuración › Agentes. '
       . '<a ' . wa_nav_attrs('router.php?view=wa_inbox') . ' style="color:var(--wa-dark);text-decoration:underline">Volver a la bandeja</a></p></div></div>';
    wa_shell_close();
    return;
}

// ---------------------------------------------------------------- datos
$cfg = wa_settings($pdo);
$get = static function (string $k, string $d = '') use ($cfg): string {
    return array_key_exists($k, $cfg) ? (string) $cfg[$k] : $d;
};
$mask = static function (string $v): string {
    if ($v === '') return '';
    return '••••••' . substr($v, -4);
};

$apiConfigurada = wa_api_configurada($pdo);
$ultimoIn = $get('conexion_ultimo_mensaje_en');
if ($ultimoIn === '') {
    try {
        $ultimoIn = (string) ($pdo->query("SELECT MAX(creado_en) FROM wa_mensajes WHERE direccion = 'in'")->fetchColumn() ?: '');
    } catch (Throwable $e) { $ultimoIn = ''; }
}
$conectado = $apiConfigurada && ($ultimoIn !== '' || $get('conexion_numero') !== '');
$webhookUrl = function_exists('app_public_url') ? app_public_url('whatsapp/webhook') : 'router.php?public_alias=whatsapp/webhook';

// Agentes registrados + usuarios del core
$agentes = [];
$usuarios = [];
$usuariosDisponibles = [];
try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tieneIsActive = false;
    try {
        $cols = $driver === 'sqlite'
            ? $pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cols as $c) {
            $n = strtolower((string) ($c['name'] ?? $c['Field'] ?? ''));
            if ($n === 'is_active') { $tieneIsActive = true; }
        }
    } catch (Throwable $e) { $tieneIsActive = false; }
    $sqlUsers = 'SELECT id, name, email FROM users' . ($tieneIsActive ? ' WHERE is_active = 1' : '') . ' ORDER BY name';
    foreach ($pdo->query($sqlUsers)->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $usuarios[(int) $u['id']] = ['name' => (string) ($u['name'] ?? ''), 'email' => (string) ($u['email'] ?? '')];
    }
} catch (Throwable $e) { $usuarios = []; }
try {
    foreach ($pdo->query('SELECT usuario_id, rol, ve_todas, activo, creado_en FROM wa_agentes ORDER BY rol, id')->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $uid = (int) $a['usuario_id'];
        $a['name'] = $usuarios[$uid]['name'] ?? ('Usuario #' . $uid);
        $a['email'] = $usuarios[$uid]['email'] ?? '';
        $agentes[] = $a;
    }
} catch (Throwable $e) { $agentes = []; }
$registrados = array_map(static fn($a) => (int) $a['usuario_id'], $agentes);
foreach ($usuarios as $uid => $u) {
    if (!in_array($uid, $registrados, true)) { $usuariosDisponibles[$uid] = $u; }
}
$adminsActivos = 0;
foreach ($agentes as $a) { if ($a['rol'] === 'admin' && (int) $a['activo'] === 1) { $adminsActivos++; } }

$tabInicial = preg_replace('/[^a-z]/', '', (string) ($_GET['tab'] ?? 'conexion'));
if (!in_array($tabInicial, ['conexion', 'agentes', 'automatizaciones', 'notificaciones', 'ia', 'firma'], true)) { $tabInicial = 'conexion'; }
$diasHorario = array_filter(array_map('trim', explode(',', $get('horario_dias', '1,2,3,4,5'))));
$nombresDias = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];
$nombresDiasLargos = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
$iaDisponible = wa_ai_available($pdo);
$rolesTxt = ['admin' => 'Administrador', 'agente' => 'Agente', 'lectura' => 'Solo lectura'];
$urlSave = 'router.php?view=wa_configuracion&action=config_save';
$urlTest = 'router.php?view=wa_configuracion&action=config_test_connection';
$urlAgentSave = 'router.php?view=wa_configuracion&action=config_agent_save';
$urlAgentDelete = 'router.php?view=wa_configuracion&action=config_agent_delete';
$tabs = [
    'conexion' => ['plug-zap', 'Conexión'],
    'agentes' => ['users', 'Agentes'],
    'automatizaciones' => ['workflow', 'Automatizaciones'],
    'notificaciones' => ['bell', 'Notificaciones'],
    'ia' => ['sparkles', 'IA'],
    'firma' => ['pen-line', 'Firma'],
];

/** Interruptor (hidden 0 + checkbox 1) con etiqueta y ayuda. */
$toggle = static function (string $name, string $label, bool $on, string $help = ''): string {
    $id = 'wa-cfg-' . $name;
    return '<label for="' . s($id) . '" class="flex items-start gap-3 cursor-pointer">'
        . '<input type="hidden" name="' . s($name) . '" value="0">'
        . '<input type="checkbox" id="' . s($id) . '" name="' . s($name) . '" value="1"' . ($on ? ' checked' : '') . ' class="mt-1" style="width:16px;height:16px;accent-color:var(--wa-dark)">'
        . '<span><span class="text-sm font-medium" style="color:#0f172a">' . s($label) . '</span>'
        . ($help !== '' ? '<span class="block text-xs" style="color:#64748b">' . s($help) . '</span>' : '')
        . '</span></label>';
};
?>
<style>
  .wa-cfg-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;margin-bottom:16px}
  .wa-cfg-card h2{font-size:15px;font-weight:600;color:#0f172a;margin:0 0 4px;display:flex;align-items:center;gap:8px}
  .wa-cfg-card h2 i{width:18px;height:18px;color:var(--wa-dark)}
  .wa-cfg-sub{font-size:13px;color:#64748b;margin:0 0 16px}
  .wa-cfg-label{display:block;font-size:13px;font-weight:500;color:#334155;margin-bottom:4px}
  .wa-cfg-help{display:block;font-size:12px;color:#64748b;margin-top:4px}
  .wa-cfg-input,.wa-cfg-select,.wa-cfg-textarea{width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:8px 10px;font-size:14px;color:#0f172a;background:#fff;box-sizing:border-box}
  .wa-cfg-input:focus,.wa-cfg-select:focus,.wa-cfg-textarea:focus{outline:2px solid var(--wa-green);outline-offset:1px;border-color:var(--wa-green)}
  .wa-cfg-input[readonly]{background:#f8fafc;color:#475569}
  .wa-cfg-btn{display:inline-flex;align-items:center;gap:6px;border-radius:10px;padding:8px 14px;font-size:14px;font-weight:600;cursor:pointer;border:0;background:var(--wa-dark);color:#fff}
  .wa-cfg-btn:disabled{opacity:.6;cursor:wait}
  .wa-cfg-btn-sec{display:inline-flex;align-items:center;gap:6px;border-radius:10px;padding:8px 12px;font-size:13px;font-weight:500;cursor:pointer;border:1px solid #cbd5e1;background:#fff;color:#334155}
  .wa-cfg-btn-sec:hover{border-color:var(--wa-dark);color:var(--wa-dark)}
  .wa-cfg-btn i,.wa-cfg-btn-sec i{width:15px;height:15px}
  .wa-cfg-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}
  .wa-cfg-tab{display:inline-flex;align-items:center;gap:6px;border-radius:10px;padding:8px 12px;font-size:13px;border:1px solid #e2e8f0;background:#fff;color:#334155;cursor:pointer}
  .wa-cfg-tab i{width:15px;height:15px}
  .wa-cfg-tab[aria-selected="true"]{background:var(--wa-green);border-color:var(--wa-green);color:#053b2b;font-weight:600}
  .wa-cfg-result{font-size:13px;border-radius:10px;padding:8px 12px;margin-top:10px;display:flex;gap:8px;align-items:flex-start}
  .wa-cfg-result.ok{background:#dcfce7;color:#166534}
  .wa-cfg-result.ko{background:#fee2e2;color:#b91c1c}
  .wa-cfg-table{width:100%;border-collapse:collapse;font-size:13px}
  .wa-cfg-table th{text-align:left;font-weight:600;color:#475569;padding:8px 10px;border-bottom:1px solid #e2e8f0;font-size:12px;text-transform:uppercase;letter-spacing:.03em}
  .wa-cfg-table td{padding:10px;border-bottom:1px solid #f1f5f9;vertical-align:middle;color:#0f172a}
  .wa-cfg-pill{display:inline-flex;align-items:center;gap:4px;border-radius:9999px;padding:2px 9px;font-size:12px;font-weight:500}
  .wa-cfg-days{display:flex;flex-wrap:wrap;gap:6px}
  .wa-cfg-days label{display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:10px;border:1px solid #cbd5e1;cursor:pointer;font-size:13px;font-weight:600;color:#334155;position:relative}
  .wa-cfg-days input{position:absolute;opacity:0;width:0;height:0}
  .wa-cfg-days input:checked + span{color:#fff}
  .wa-cfg-days label:has(input:checked){background:var(--wa-dark);border-color:var(--wa-dark)}
  .wa-cfg-panel[hidden]{display:none!important}
  .wa-cfg-modal{position:fixed;inset:0;z-index:9000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.55)}
  .wa-cfg-modal[hidden],.wa-cfg-input[hidden]{display:none!important}
  @media (max-width:640px){.wa-cfg-card{padding:14px}}
</style>

<?php if ($primerArranque): ?>
<div class="rounded-2xl border p-4 mb-4 flex items-start gap-3" style="background:#fffbeb;border-color:#fcd34d">
  <i data-lucide="user-plus" style="width:20px;height:20px;color:#b45309;flex:none"></i>
  <div class="text-sm" style="color:#78350f">
    <p class="font-semibold" style="margin:0">Primer arranque: todavía no hay ningún agente registrado en el módulo.</p>
    <p style="margin:4px 0 0">Regístrate a ti mismo como <strong>Administrador</strong> en la pestaña <button type="button" class="underline font-medium" data-wa-tab-go="agentes" style="color:#92400e;background:none;border:0;padding:0;cursor:pointer">Agentes</button> para poder gestionar la configuración a partir de ahora.</p>
  </div>
</div>
<?php endif; ?>

<div id="wa-cfg" data-wa-cfg data-tab="<?= s($tabInicial) ?>">
  <div role="tablist" aria-label="Secciones de configuración" class="flex flex-wrap gap-2 mb-4">
    <?php foreach ($tabs as $key => [$icon, $label]): ?>
      <button type="button" role="tab" class="wa-cfg-tab" data-wa-tab="<?= s($key) ?>" aria-selected="<?= $key === $tabInicial ? 'true' : 'false' ?>" aria-controls="wa-cfg-panel-<?= s($key) ?>">
        <i data-lucide="<?= s($icon) ?>"></i><?= s($label) ?>
      </button>
    <?php endforeach; ?>
  </div>

  <!-- ============================================================ CONEXIÓN -->
  <section id="wa-cfg-panel-conexion" class="wa-cfg-panel" data-wa-panel="conexion" role="tabpanel" <?= $tabInicial !== 'conexion' ? 'hidden' : '' ?>>
    <div class="wa-cfg-card">
      <h2><i data-lucide="radio"></i>Estado de la línea</h2>
      <p class="wa-cfg-sub">La conexión la gestiona el sistema de webhooks/API del CRM; el módulo solo la muestra y la usa.</p>
      <div class="wa-cfg-grid">
        <div class="rounded-xl p-3" style="background:#f8fafc">
          <span class="wa-cfg-label">Estado</span>
          <?php if ($conectado): ?>
            <span class="wa-cfg-pill" style="background:#dcfce7;color:#166534"><span style="width:8px;height:8px;border-radius:9999px;background:#16a34a;display:inline-block"></span>Conectado</span>
          <?php elseif ($apiConfigurada): ?>
            <span class="wa-cfg-pill" style="background:#fef3c7;color:#92400e"><span style="width:8px;height:8px;border-radius:9999px;background:#f59e0b;display:inline-block"></span>Configurado, sin actividad todavía</span>
          <?php else: ?>
            <span class="wa-cfg-pill" style="background:#fee2e2;color:#991b1b"><span style="width:8px;height:8px;border-radius:9999px;background:#dc2626;display:inline-block"></span>Desconectado</span>
          <?php endif; ?>
        </div>
        <div class="rounded-xl p-3" style="background:#f8fafc">
          <span class="wa-cfg-label">Número</span>
          <span class="text-sm font-medium"><?= $get('conexion_numero') !== '' ? s($get('conexion_numero')) : '<span style="color:#94a3b8">— sin comprobar —</span>' ?></span>
        </div>
        <div class="rounded-xl p-3" style="background:#f8fafc">
          <span class="wa-cfg-label">Nombre visible</span>
          <span class="text-sm font-medium"><?= $get('conexion_nombre') !== '' ? s($get('conexion_nombre')) : '<span style="color:#94a3b8">— sin comprobar —</span>' ?></span>
        </div>
        <div class="rounded-xl p-3" style="background:#f8fafc">
          <span class="wa-cfg-label">Último mensaje recibido</span>
          <span class="text-sm font-medium"><?= $ultimoIn !== '' ? s(date('d/m/Y H:i', strtotime($ultimoIn) ?: time())) : '<span style="color:#94a3b8">Ninguno todavía</span>' ?></span>
        </div>
      </div>
    </div>

    <form class="wa-ajax-form wa-cfg-card" hx-boost="false" method="post" action="<?= s($urlSave) ?>" data-wa-noreload data-wa-cfg-section="conexion" autocomplete="off">
      <input type="hidden" name="seccion" value="conexion">
      <h2><i data-lucide="key-round"></i>Credenciales de WhatsApp Cloud API</h2>
      <p class="wa-cfg-sub">Se obtienen en Meta for Developers › tu app › WhatsApp › Configuración de la API.</p>
      <div class="wa-cfg-grid">
        <div>
          <label class="wa-cfg-label" for="wa-cfg-phone-id">Phone Number ID</label>
          <input class="wa-cfg-input" id="wa-cfg-phone-id" name="conexion_phone_number_id" value="<?= s($get('conexion_phone_number_id')) ?>" inputmode="numeric" placeholder="1234567890123456">
          <span class="wa-cfg-help">Identificador numérico del número de teléfono en Meta.</span>
        </div>
        <div>
          <label class="wa-cfg-label" for="wa-cfg-waba-id">WABA ID</label>
          <input class="wa-cfg-input" id="wa-cfg-waba-id" name="conexion_waba_id" value="<?= s($get('conexion_waba_id')) ?>" inputmode="numeric" placeholder="1234567890123456">
          <span class="wa-cfg-help">Identificador de la cuenta de WhatsApp Business (opcional).</span>
        </div>
        <div>
          <label class="wa-cfg-label" for="wa-cfg-api-version">Versión de la API</label>
          <input class="wa-cfg-input" id="wa-cfg-api-version" name="conexion_api_version" value="<?= s($get('conexion_api_version', 'v20.0')) ?>" placeholder="v20.0" pattern="v\d{1,3}\.\d{1,2}">
          <span class="wa-cfg-help">Formato vNN.N, por ejemplo v20.0.</span>
        </div>
        <div>
          <label class="wa-cfg-label" for="wa-cfg-token">Token de acceso</label>
          <?php if ($get('conexion_token') !== ''): ?>
            <div class="flex gap-2" data-wa-secret>
              <input class="wa-cfg-input" type="text" value="<?= s($mask($get('conexion_token'))) ?>" readonly data-wa-secret-mask>
              <input class="wa-cfg-input" type="password" id="wa-cfg-token" name="conexion_token" value="" placeholder="Pega el nuevo token" hidden data-wa-secret-input autocomplete="new-password">
              <button type="button" class="wa-cfg-btn-sec" data-wa-secret-change><i data-lucide="pencil"></i>Cambiar</button>
            </div>
            <span class="wa-cfg-help">Guardado. Déjalo como está para conservarlo; pulsa «Cambiar» para sustituirlo.</span>
          <?php else: ?>
            <input class="wa-cfg-input" type="password" id="wa-cfg-token" name="conexion_token" value="" placeholder="EAAG…" autocomplete="new-password">
            <span class="wa-cfg-help">Token permanente de usuario del sistema con permiso whatsapp_business_messaging.</span>
          <?php endif; ?>
        </div>
        <div>
          <label class="wa-cfg-label" for="wa-cfg-secret">App Secret</label>
          <?php if ($get('conexion_app_secret') !== ''): ?>
            <div class="flex gap-2" data-wa-secret>
              <input class="wa-cfg-input" type="text" value="<?= s($mask($get('conexion_app_secret'))) ?>" readonly data-wa-secret-mask>
              <input class="wa-cfg-input" type="password" id="wa-cfg-secret" name="conexion_app_secret" value="" placeholder="Pega el nuevo App Secret" hidden data-wa-secret-input autocomplete="new-password">
              <button type="button" class="wa-cfg-btn-sec" data-wa-secret-change><i data-lucide="pencil"></i>Cambiar</button>
            </div>
            <span class="wa-cfg-help">Guardado. Se usa para validar la firma de los webhooks (X-Hub-Signature-256).</span>
          <?php else: ?>
            <input class="wa-cfg-input" type="password" id="wa-cfg-secret" name="conexion_app_secret" value="" placeholder="Clave secreta de la app" autocomplete="new-password">
            <span class="wa-cfg-help">Obligatorio para recibir mensajes: sin él se descartan todos los webhooks entrantes (no se puede validar su firma).</span>
          <?php endif; ?>
        </div>
        <div>
          <label class="wa-cfg-label" for="wa-cfg-verify">Verify token</label>
          <div class="flex gap-2">
            <input class="wa-cfg-input" id="wa-cfg-verify" name="conexion_verify_token" value="<?= s($get('conexion_verify_token')) ?>" placeholder="Cadena secreta compartida con Meta">
            <button type="button" class="wa-cfg-btn-sec" data-wa-generate-verify title="Generar un token aleatorio"><i data-lucide="dices"></i>Generar</button>
          </div>
          <span class="wa-cfg-help">Meta lo envía al verificar el webhook; debe coincidir con el que pegues allí.</span>
        </div>
      </div>
      <div class="flex justify-end mt-4">
        <button type="submit" class="wa-cfg-btn"><i data-lucide="save"></i>Guardar</button>
      </div>
    </form>

    <div class="wa-cfg-card">
      <h2><i data-lucide="webhook"></i>Webhook</h2>
      <p class="wa-cfg-sub">Pega esta URL en Meta for Developers › WhatsApp › Configuración › Webhook, junto con el verify token, y suscríbete al campo <code>messages</code>.</p>
      <label class="wa-cfg-label" for="wa-cfg-webhook-url">URL pública del webhook</label>
      <div class="flex gap-2">
        <input class="wa-cfg-input" id="wa-cfg-webhook-url" value="<?= s($webhookUrl) ?>" readonly data-wa-webhook-url data-wa-webhook-raw="<?= s($webhookUrl) ?>">
        <button type="button" class="wa-cfg-btn-sec" data-wa-copy-target="#wa-cfg-webhook-url"><i data-lucide="copy"></i>Copiar</button>
      </div>
      <span class="wa-cfg-help">Si la URL es relativa, antepón el dominio del CRM (por ejemplo https://crm.tuempresa.com/).</span>
    </div>

    <div class="wa-cfg-card">
      <h2><i data-lucide="activity"></i>Probar la conexión</h2>
      <p class="wa-cfg-sub">Comprobar consulta a Meta los datos del número sin enviar nada. El mensaje de prueba sí envía un WhatsApp real al teléfono que indiques.</p>
      <div class="flex flex-wrap items-end gap-3">
        <div>
          <button type="button" class="wa-cfg-btn" data-wa-test-connection="check" data-wa-test-url="<?= s($urlTest) ?>" <?= $apiConfigurada ? '' : 'title="Guarda primero las credenciales"' ?>><i data-lucide="plug-zap"></i>Comprobar conexión</button>
        </div>
        <div class="flex-1" style="min-width:220px;max-width:360px">
          <label class="wa-cfg-label" for="wa-cfg-test-phone">Teléfono para el mensaje de prueba</label>
          <input class="wa-cfg-input" id="wa-cfg-test-phone" type="tel" placeholder="+34 600 000 000" data-wa-test-phone>
        </div>
        <div>
          <button type="button" class="wa-cfg-btn-sec" data-wa-test-connection="send" data-wa-test-url="<?= s($urlTest) ?>"><i data-lucide="send"></i>Enviar mensaje de prueba</button>
        </div>
      </div>
      <?php if (!$apiConfigurada): ?>
        <div class="wa-cfg-result ko" style="margin-top:12px"><i data-lucide="alert-circle" style="width:16px;height:16px;flex:none"></i><span>La conexión no está configurada: guarda el Phone Number ID y el token de acceso antes de probar.</span></div>
      <?php endif; ?>
      <div data-wa-test-result aria-live="polite"></div>
    </div>
  </section>

  <!-- ============================================================ AGENTES -->
  <section id="wa-cfg-panel-agentes" class="wa-cfg-panel" data-wa-panel="agentes" role="tabpanel" <?= $tabInicial !== 'agentes' ? 'hidden' : '' ?>>
    <div class="wa-cfg-card">
      <h2><i data-lucide="users"></i>Agentes del módulo</h2>
      <p class="wa-cfg-sub">
        <strong>Administrador</strong>: configura el módulo y ve todo. <strong>Agente</strong>: atiende conversaciones (todas o solo las asignadas). <strong>Solo lectura</strong>: consulta sin responder.
      </p>
      <div style="overflow-x:auto">
        <table class="wa-cfg-table">
          <thead><tr><th>Nombre</th><th>Email</th><th>Rol</th><th>Ve todas</th><th>Activo</th><th style="text-align:right">Acciones</th></tr></thead>
          <tbody>
          <?php if ($agentes === []): ?>
            <tr><td colspan="6" class="text-sm" style="color:#64748b;text-align:center;padding:18px">Todavía no hay agentes registrados.</td></tr>
          <?php endif; ?>
          <?php foreach ($agentes as $a):
              $uid = (int) $a['usuario_id'];
              $esUltimoAdmin = $a['rol'] === 'admin' && (int) $a['activo'] === 1 && $adminsActivos <= 1;
              $rolColor = ['admin' => ['#dcfce7', '#166534'], 'agente' => ['#dbeafe', '#1e40af'], 'lectura' => ['#f1f5f9', '#475569']][$a['rol']] ?? ['#f1f5f9', '#475569'];
          ?>
            <tr>
              <td><div class="flex items-center gap-2"><?= wa_avatar_html((string) $a['name'], 28) ?><span class="font-medium"><?= s($a['name']) ?><?= $uid === $userId ? ' <span class="text-xs" style="color:#64748b">(tú)</span>' : '' ?></span></div></td>
              <td style="color:#475569"><?= s($a['email']) ?></td>
              <td><span class="wa-cfg-pill" style="background:<?= $rolColor[0] ?>;color:<?= $rolColor[1] ?>"><?= s($rolesTxt[$a['rol']] ?? $a['rol']) ?></span></td>
              <td><?= (int) $a['ve_todas'] === 1 || $a['rol'] === 'admin' ? '<i data-lucide="check" style="width:16px;height:16px;color:#16a34a"></i>' : '<span style="color:#94a3b8">Solo asignadas</span>' ?></td>
              <td><?= (int) $a['activo'] === 1 ? '<span class="wa-cfg-pill" style="background:#dcfce7;color:#166534">Activo</span>' : '<span class="wa-cfg-pill" style="background:#fee2e2;color:#991b1b">Inactivo</span>' ?></td>
              <td style="text-align:right;white-space:nowrap">
                <button type="button" class="wa-cfg-btn-sec" data-wa-edit-agent data-uid="<?= $uid ?>" data-nombre="<?= s($a['name']) ?>" data-rol="<?= s($a['rol']) ?>" data-ve-todas="<?= (int) $a['ve_todas'] ?>" data-activo="<?= (int) $a['activo'] ?>"><i data-lucide="pencil"></i>Editar</button>
                <button type="button" class="wa-cfg-btn-sec" style="color:#b91c1c" data-wa-action="<?= s($urlAgentDelete) ?>" data-wa-params='{"usuario_id":<?= $uid ?>}' data-wa-confirm="¿Eliminar a <?= s($a['name']) ?> como agente de WhatsApp? Sus conversaciones abiertas quedarán sin asignar." data-wa-confirm-tone="danger" data-wa-redirect="router.php?view=wa_configuracion&tab=agentes" <?= $esUltimoAdmin ? 'disabled title="Es el único administrador activo"' : '' ?>><i data-lucide="trash-2"></i>Eliminar</button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <form class="wa-ajax-form wa-cfg-card" hx-boost="false" method="post" action="<?= s($urlAgentSave) ?>" data-wa-redirect="router.php?view=wa_configuracion&tab=agentes" autocomplete="off">
      <h2><i data-lucide="user-plus"></i>Añadir agente</h2>
      <p class="wa-cfg-sub">Solo aparecen los usuarios del CRM que aún no están registrados en el módulo.</p>
      <div class="wa-cfg-grid">
        <div>
          <label class="wa-cfg-label" for="wa-cfg-new-user">Usuario</label>
          <select class="wa-cfg-select" id="wa-cfg-new-user" name="usuario_id" required>
            <option value="">— Selecciona un usuario —</option>
            <?php foreach ($usuariosDisponibles as $uid => $u): ?>
              <option value="<?= (int) $uid ?>" <?= $primerArranque && (int) $uid === $userId ? 'selected' : '' ?>><?= s($u['name']) ?><?= $u['email'] !== '' ? ' · ' . s($u['email']) : '' ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($usuariosDisponibles === []): ?>
            <span class="wa-cfg-help" style="color:#b45309">No quedan usuarios disponibles (o no se pudo leer la tabla de usuarios del CRM).</span>
          <?php endif; ?>
        </div>
        <div>
          <label class="wa-cfg-label" for="wa-cfg-new-rol">Rol</label>
          <select class="wa-cfg-select" id="wa-cfg-new-rol" name="rol">
            <option value="agente" <?= $primerArranque ? '' : 'selected' ?>>Agente</option>
            <option value="admin" <?= $primerArranque ? 'selected' : '' ?>>Administrador</option>
            <option value="lectura">Solo lectura</option>
          </select>
        </div>
        <div class="flex flex-col gap-2 justify-end">
          <?= $toggle('ve_todas', 'Ve todas las conversaciones', false, 'Si no, solo las asignadas a él o sin asignar.') ?>
          <?= $toggle('activo', 'Activo', true) ?>
        </div>
      </div>
      <div class="flex justify-end mt-4">
        <button type="submit" class="wa-cfg-btn" <?= $usuariosDisponibles === [] ? 'disabled' : '' ?>><i data-lucide="plus"></i>Añadir</button>
      </div>
    </form>

    <form class="wa-ajax-form wa-cfg-card" hx-boost="false" method="post" action="<?= s($urlSave) ?>" data-wa-noreload autocomplete="off">
      <input type="hidden" name="seccion" value="agentes">
      <h2><i data-lucide="eye"></i>Visibilidad de las conversaciones</h2>
      <p class="wa-cfg-sub">Ajuste global para los agentes que no tienen marcado «Ve todas». Los administradores siempre ven todo.</p>
      <?= $toggle('ver_solo_asignadas', 'Los agentes solo ven las conversaciones asignadas', $get('ver_solo_asignadas', '0') === '1', 'Desactivado: los agentes ven todas las conversaciones del equipo.') ?>
      <div class="flex justify-end mt-4">
        <button type="submit" class="wa-cfg-btn"><i data-lucide="save"></i>Guardar</button>
      </div>
    </form>
  </section>

  <!-- ============================================================ AUTOMATIZACIONES -->
  <section id="wa-cfg-panel-automatizaciones" class="wa-cfg-panel" data-wa-panel="automatizaciones" role="tabpanel" <?= $tabInicial !== 'automatizaciones' ? 'hidden' : '' ?>>
    <form class="wa-ajax-form" hx-boost="false" method="post" action="<?= s($urlSave) ?>" data-wa-noreload autocomplete="off">
      <input type="hidden" name="seccion" value="automatizaciones">
      <div class="wa-cfg-card">
        <h2><i data-lucide="user-check"></i>Asignación y cierre</h2>
        <p class="wa-cfg-sub">Cómo se reparten las conversaciones nuevas y cuándo se cierran solas.</p>
        <div class="wa-cfg-grid">
          <div>
            <label class="wa-cfg-label" for="wa-cfg-auto-asig">Auto-asignación</label>
            <?php $auto = $get('auto_asignacion', 'ninguna'); ?>
            <select class="wa-cfg-select" id="wa-cfg-auto-asig" name="auto_asignacion">
              <option value="ninguna" <?= $auto === 'ninguna' ? 'selected' : '' ?>>Ninguna (se asigna a mano)</option>
              <option value="primero_responde" <?= $auto === 'primero_responde' ? 'selected' : '' ?>>Primer agente que responde</option>
              <option value="round_robin" <?= $auto === 'round_robin' ? 'selected' : '' ?>>Round-robin entre agentes en línea</option>
            </select>
            <span class="wa-cfg-help">Round-robin reparte por turnos entre los agentes activos.</span>
          </div>
          <div>
            <label class="wa-cfg-label" for="wa-cfg-auto-cierre">Auto-cierre tras N días sin actividad</label>
            <input class="wa-cfg-input" id="wa-cfg-auto-cierre" name="auto_cierre_dias" type="number" min="0" max="3650" step="1" value="<?= s($get('auto_cierre_dias', '0')) ?>">
            <span class="wa-cfg-help">0 = desactivado. Las conversaciones sin mensajes en ese plazo pasan a «resuelta».</span>
          </div>
          <div>
            <label class="wa-cfg-label" for="wa-cfg-alerta">Alerta de conversación sin responder (minutos)</label>
            <input class="wa-cfg-input" id="wa-cfg-alerta" name="alerta_sin_responder_min" type="number" min="0" max="100000" step="1" value="<?= s($get('alerta_sin_responder_min', '30')) ?>">
            <span class="wa-cfg-help">Se avisa al agente (o a los administradores) si un cliente lleva más de N minutos sin respuesta. 0 = sin alerta.</span>
          </div>
        </div>
      </div>

      <div class="wa-cfg-card">
        <h2><i data-lucide="clock"></i>Horario comercial</h2>
        <p class="wa-cfg-sub">Fuera del horario, los mensajes entrantes reciben la respuesta automática de abajo (una vez por conversación).</p>
        <?= $toggle('horario_activo', 'Horario comercial activo', $get('horario_activo', '0') === '1') ?>
        <div class="wa-cfg-grid mt-3">
          <div>
            <label class="wa-cfg-label" for="wa-cfg-h-ini">Hora de inicio</label>
            <input class="wa-cfg-input" id="wa-cfg-h-ini" name="horario_inicio" type="time" value="<?= s($get('horario_inicio', '09:00')) ?>" required>
          </div>
          <div>
            <label class="wa-cfg-label" for="wa-cfg-h-fin">Hora de fin</label>
            <input class="wa-cfg-input" id="wa-cfg-h-fin" name="horario_fin" type="time" value="<?= s($get('horario_fin', '19:00')) ?>" required>
          </div>
          <div>
            <span class="wa-cfg-label">Días de la semana</span>
            <div class="wa-cfg-days">
              <?php foreach ($nombresDias as $n => $letra): ?>
                <label title="<?= s($nombresDiasLargos[$n]) ?>"><input type="checkbox" name="horario_dias[]" value="<?= $n ?>" <?= in_array((string) $n, $diasHorario, true) ? 'checked' : '' ?>><span><?= $letra ?></span></label>
              <?php endforeach; ?>
            </div>
            <span class="wa-cfg-help">Se guarda como lista 1-7 (1 = lunes).</span>
          </div>
        </div>
        <div class="mt-3">
          <label class="wa-cfg-label" for="wa-cfg-msg-fuera">Mensaje automático fuera de horario</label>
          <textarea class="wa-cfg-textarea" id="wa-cfg-msg-fuera" name="mensaje_fuera_horario" rows="3" maxlength="1000" placeholder="Gracias por tu mensaje. Ahora mismo estamos fuera de horario…"><?= s($get('mensaje_fuera_horario')) ?></textarea>
          <span class="wa-cfg-help">Déjalo vacío para no responder automáticamente.</span>
        </div>
      </div>

      <div class="wa-cfg-card">
        <h2><i data-lucide="hourglass"></i>Ventana de 24 horas</h2>
        <p class="wa-cfg-sub" style="margin:0">WhatsApp solo permite responder libremente durante las 24 h siguientes al último mensaje del cliente. El módulo avisa automáticamente al agente asignado cuando la ventana lleva 23 h abierta, para que responda antes de que se cierre. Pasado ese plazo solo se pueden enviar plantillas aprobadas por Meta.</p>
      </div>

      <div class="flex justify-end mb-4">
        <button type="submit" class="wa-cfg-btn"><i data-lucide="save"></i>Guardar automatizaciones</button>
      </div>
    </form>
  </section>

  <!-- ============================================================ NOTIFICACIONES -->
  <section id="wa-cfg-panel-notificaciones" class="wa-cfg-panel" data-wa-panel="notificaciones" role="tabpanel" <?= $tabInicial !== 'notificaciones' ? 'hidden' : '' ?>>
    <form class="wa-ajax-form wa-cfg-card" hx-boost="false" method="post" action="<?= s($urlSave) ?>" data-wa-noreload autocomplete="off">
      <input type="hidden" name="seccion" value="notificaciones">
      <h2><i data-lucide="bell"></i>Notificaciones</h2>
      <p class="wa-cfg-sub">Cómo se avisa a los agentes cuando entra un mensaje nuevo.</p>
      <div class="flex flex-col gap-3">
        <?= $toggle('sonido_activo', 'Sonido por defecto al recibir mensajes', $get('sonido_activo', '1') === '1', 'Cada agente puede silenciarlo desde la bandeja.') ?>
        <?= $toggle('notificaciones_activas', 'Notificaciones internas del CRM activas', $get('notificaciones_activas', '1') === '1', 'Avisos en la campana del CRM: mensajes nuevos, asignaciones, alertas de sin responder y ventana de 24 h.') ?>
      </div>
      <div class="flex justify-end mt-4">
        <button type="submit" class="wa-cfg-btn"><i data-lucide="save"></i>Guardar</button>
      </div>
    </form>
  </section>

  <!-- ============================================================ IA -->
  <section id="wa-cfg-panel-ia" class="wa-cfg-panel" data-wa-panel="ia" role="tabpanel" <?= $tabInicial !== 'ia' ? 'hidden' : '' ?>>
    <form class="wa-ajax-form wa-cfg-card" hx-boost="false" method="post" action="<?= s($urlSave) ?>" data-wa-noreload autocomplete="off">
      <input type="hidden" name="seccion" value="ia">
      <h2><i data-lucide="sparkles"></i>Inteligencia artificial</h2>
      <p class="wa-cfg-sub">
        IA disponible en este entorno:
        <?php if ($iaDisponible): ?>
          <span class="wa-cfg-pill" style="background:#dcfce7;color:#166534">Sí</span>
        <?php else: ?>
          <span class="wa-cfg-pill" style="background:#fee2e2;color:#991b1b">No</span>
          <span class="text-xs" style="color:#64748b">(<?= $get('ai_enabled', '1') === '1' ? 'el motor de IA del CRM no está instalado; las funciones usarán una heurística local' : 'la IA está desactivada en este módulo' ?>)</span>
        <?php endif; ?>
      </p>
      <div class="flex flex-col gap-3">
        <?= $toggle('ai_enabled', 'Activar IA en el módulo', $get('ai_enabled', '1') === '1', 'Interruptor general: si está apagado, ninguna función de IA se ejecuta.') ?>
        <div class="rounded-xl p-3 flex flex-col gap-3" style="background:#f8fafc">
          <?= $toggle('ai_resumen_enabled', 'Resumen de conversación', $get('ai_resumen_enabled', '1') === '1', 'Resume el hilo en la ficha lateral de la bandeja.') ?>
          <?= $toggle('ai_sugerencia_enabled', 'Sugerencia de respuesta', $get('ai_sugerencia_enabled', '1') === '1', 'Propone un borrador de respuesta que el agente puede editar antes de enviar.') ?>
          <?= $toggle('ai_clasificacion_enabled', 'Clasificación (intención, urgencia, sentimiento)', $get('ai_clasificacion_enabled', '1') === '1', 'Marca la conversación con su intención detectada y si es urgente.') ?>
          <?= $toggle('ai_auto_etiquetar', 'Aplicar etiquetas automáticamente', $get('ai_auto_etiquetar', '0') === '1', 'Si la clasificación coincide con una etiqueta existente (Ventas, Soporte, Urgente…), se aplica sola.') ?>
        </div>
        <div>
          <label class="wa-cfg-label" for="wa-cfg-ai-tono">Instrucciones de tono</label>
          <textarea class="wa-cfg-textarea" id="wa-cfg-ai-tono" name="ai_tono" rows="3" maxlength="2000" placeholder="informal, cercano, firmar como Inteligencia Sevilla…"><?= s($get('ai_tono')) ?></textarea>
          <span class="wa-cfg-help">Se añaden a todas las peticiones de IA (resúmenes, sugerencias, informes).</span>
        </div>
      </div>
      <div class="flex justify-end mt-4">
        <button type="submit" class="wa-cfg-btn"><i data-lucide="save"></i>Guardar</button>
      </div>
    </form>
  </section>

  <!-- ============================================================ FIRMA -->
  <section id="wa-cfg-panel-firma" class="wa-cfg-panel" data-wa-panel="firma" role="tabpanel" <?= $tabInicial !== 'firma' ? 'hidden' : '' ?>>
    <form class="wa-ajax-form wa-cfg-card" hx-boost="false" method="post" action="<?= s($urlSave) ?>" data-wa-noreload autocomplete="off">
      <input type="hidden" name="seccion" value="firma">
      <h2><i data-lucide="pen-line"></i>Firma de agente</h2>
      <p class="wa-cfg-sub">Cuando está activada, se añade al final de cada mensaje saliente el nombre del agente que lo envía, por ejemplo: <code style="background:#f1f5f9;padding:1px 6px;border-radius:6px">— Pedro</code>.</p>
      <?= $toggle('firma_agente_activa', 'Firma de agente activada', $get('firma_agente_activa', '0') === '1', 'Se usa el nombre de pila del usuario del CRM. No se aplica a mensajes automáticos ni a notas internas.') ?>
      <div class="flex justify-end mt-4">
        <button type="submit" class="wa-cfg-btn"><i data-lucide="save"></i>Guardar</button>
      </div>
    </form>
  </section>
</div>

<!-- Modal de edición de agente -->
<div data-wa-agent-modal class="wa-cfg-modal" hidden>
  <form class="wa-ajax-form" hx-boost="false" method="post" action="<?= s($urlAgentSave) ?>" data-wa-redirect="router.php?view=wa_configuracion&tab=agentes" role="dialog" aria-modal="true" aria-labelledby="wa-cfg-agent-modal-title" style="background:#fff;border-radius:16px;max-width:440px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,.25);padding:22px" autocomplete="off">
    <input type="hidden" name="usuario_id" value="" data-wa-agent-uid>
    <h2 id="wa-cfg-agent-modal-title" class="text-base font-semibold" style="margin:0 0 4px;color:#0f172a">Editar agente</h2>
    <p class="text-sm" style="color:#64748b;margin:0 0 14px" data-wa-agent-nombre></p>
    <div class="flex flex-col gap-3">
      <div>
        <label class="wa-cfg-label" for="wa-cfg-edit-rol">Rol</label>
        <select class="wa-cfg-select" id="wa-cfg-edit-rol" name="rol" data-wa-agent-rol>
          <option value="admin">Administrador</option>
          <option value="agente">Agente</option>
          <option value="lectura">Solo lectura</option>
        </select>
      </div>
      <?= $toggle('ve_todas', 'Ve todas las conversaciones', false, 'Los administradores siempre ven todas.') ?>
      <?= $toggle('activo', 'Activo', true, 'Un agente inactivo no recibe asignaciones ni aparece en los selectores.') ?>
    </div>
    <div class="flex justify-end gap-2 mt-4">
      <button type="button" class="wa-cfg-btn-sec" data-wa-agent-cancel>Cancelar</button>
      <button type="submit" class="wa-cfg-btn"><i data-lucide="save"></i>Guardar</button>
    </div>
  </form>
</div>

<script data-fragment-script="wa-configuracion">
(function () {
    var WA_CFG_JS = '1.0.0';
    if (window.__waCfgVersion === WA_CFG_JS) { if (window.waIcons) waIcons(); return; }
    if (window.__waCfgTeardown) { window.__waCfgTeardown.forEach(function (off) { try { off(); } catch (e) {} }); }
    window.__waCfgTeardown = [];
    window.__waCfgVersion = WA_CFG_JS;
    function on(target, tipo, fn, captura) {
        target.addEventListener(tipo, fn, captura);
        window.__waCfgTeardown.push(function () { target.removeEventListener(tipo, fn, captura); });
    }
    function root() { return document.querySelector('[data-wa-cfg]'); }
    function toast(msg, ok) { if (window.waToast) waToast(msg, ok); }

    // ---- Pestañas locales
    function irATab(nombre) {
        var r = root(); if (!r) return;
        r.querySelectorAll('[data-wa-tab]').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-wa-tab') === nombre ? 'true' : 'false'); });
        r.querySelectorAll('[data-wa-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-wa-panel') !== nombre; });
        r.setAttribute('data-tab', nombre);
        try {
            var u = new URL(window.location.href); u.searchParams.set('tab', nombre); history.replaceState(null, '', u.toString());
            var shell = document.querySelector('[data-module-root="whatsapp"][data-wa-url]');
            if (shell) { var su = shell.getAttribute('data-wa-url'); su = su.replace(/([?&])tab=[^&]*/, '$1tab=' + nombre); if (su.indexOf('tab=') === -1) su += '&tab=' + nombre; shell.setAttribute('data-wa-url', su); }
        } catch (e) {}
        if (window.waIcons) waIcons();
    }
    on(document, 'click', function (ev) {
        var b = ev.target.closest && ev.target.closest('[data-wa-tab],[data-wa-tab-go]');
        if (!b || !b.closest('[data-module-root="whatsapp"]')) return;
        ev.preventDefault();
        irATab(b.getAttribute('data-wa-tab') || b.getAttribute('data-wa-tab-go'));
    });

    // ---- Secretos enmascarados: botón "Cambiar"
    on(document, 'click', function (ev) {
        var b = ev.target.closest && ev.target.closest('[data-wa-secret-change]');
        if (!b) return;
        ev.preventDefault();
        var wrap = b.closest('[data-wa-secret]'); if (!wrap) return;
        var mask = wrap.querySelector('[data-wa-secret-mask]'), inp = wrap.querySelector('[data-wa-secret-input]');
        var editando = !inp.hidden;
        if (editando) { inp.hidden = true; inp.value = ''; mask.hidden = false; b.lastChild.textContent = 'Cambiar'; }
        else { mask.hidden = true; inp.hidden = false; inp.focus(); b.lastChild.textContent = 'Conservar'; }
    });

    // ---- Verify token aleatorio (32 hex)
    on(document, 'click', function (ev) {
        var b = ev.target.closest && ev.target.closest('[data-wa-generate-verify]');
        if (!b) return;
        ev.preventDefault();
        var bytes = new Uint8Array(16);
        if (window.crypto && crypto.getRandomValues) crypto.getRandomValues(bytes);
        else for (var i = 0; i < 16; i++) bytes[i] = Math.floor(Math.random() * 256);
        var hex = Array.prototype.map.call(bytes, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
        var inp = document.getElementById('wa-cfg-verify');
        if (inp) { inp.value = hex; inp.focus(); }
        toast('Verify token generado. Recuerda guardar y pegarlo en Meta.');
    });

    // ---- Copiar URL del webhook (absoluta si es relativa)
    function absolutizar(url) {
        if (/^https?:\/\//i.test(url)) return url;
        try { return new URL(url, window.location.href).toString(); } catch (e) { return url; }
    }
    function prepararWebhook() {
        var inp = document.querySelector('[data-wa-webhook-url]');
        if (!inp) return;
        var raw = inp.getAttribute('data-wa-webhook-raw') || inp.value;
        inp.value = absolutizar(raw);
    }
    on(document, 'click', function (ev) {
        var b = ev.target.closest && ev.target.closest('[data-wa-copy-target]');
        if (!b) return;
        ev.preventDefault();
        var inp = document.querySelector(b.getAttribute('data-wa-copy-target'));
        if (!inp) return;
        if (window.waCopy) waCopy(inp.value); else { inp.select(); document.execCommand('copy'); toast('Copiado'); }
    });

    // ---- Probar conexión / mensaje de prueba (resultado inline, nunca silencioso)
    function pintarResultado(ok, texto) {
        var box = document.querySelector('[data-wa-test-result]');
        if (!box) { toast(texto, ok); return; }
        box.innerHTML = '';
        var d = document.createElement('div');
        d.className = 'wa-cfg-result ' + (ok ? 'ok' : 'ko');
        var i = document.createElement('i'); i.setAttribute('data-lucide', ok ? 'check-circle-2' : 'alert-circle'); i.style.cssText = 'width:16px;height:16px;flex:none';
        var sp = document.createElement('span'); sp.textContent = texto;
        d.appendChild(i); d.appendChild(sp); box.appendChild(d);
        if (window.waIcons) waIcons();
    }
    on(document, 'click', function (ev) {
        var b = ev.target.closest && ev.target.closest('[data-wa-test-connection]');
        if (!b) return;
        ev.preventDefault();
        var modo = b.getAttribute('data-wa-test-connection');
        var params = {};
        if (modo === 'check') { params.solo_comprobar = 1; }
        else {
            var tel = document.querySelector('[data-wa-test-phone]');
            var v = tel ? tel.value.trim() : '';
            if (!v) { pintarResultado(false, 'Indica el teléfono de destino para el mensaje de prueba.'); if (tel) tel.focus(); return; }
            params.telefono = v;
        }
        pintarResultado(true, modo === 'check' ? 'Comprobando la conexión con Meta…' : 'Enviando mensaje de prueba…');
        b.disabled = true;
        waPost(b.getAttribute('data-wa-test-url'), params).then(function (r) {
            b.disabled = false;
            if (r && r.ok) {
                pintarResultado(true, r.mensaje || 'Correcto.');
                if (modo === 'check' && (r.numero || r.nombre)) { setTimeout(function () { if (window.waGo) waGo('router.php?view=wa_configuracion&tab=conexion', { fresh: true }); }, 1200); }
            } else {
                pintarResultado(false, (r && r.error) || 'Error desconocido al probar la conexión.');
            }
        });
    });

    // ---- Modal de edición de agente (no se cierra al pulsar Guardar; se cierra al completar)
    function modal() { return document.querySelector('[data-wa-agent-modal]'); }
    function cerrarModal() { var m = modal(); if (m) m.hidden = true; }
    on(document, 'click', function (ev) {
        var b = ev.target.closest && ev.target.closest('[data-wa-edit-agent]');
        if (!b) return;
        ev.preventDefault();
        var m = modal(); if (!m) return;
        m.querySelector('[data-wa-agent-uid]').value = b.getAttribute('data-uid');
        m.querySelector('[data-wa-agent-nombre]').textContent = b.getAttribute('data-nombre') || '';
        m.querySelector('[data-wa-agent-rol]').value = b.getAttribute('data-rol') || 'agente';
        m.querySelector('input[type="checkbox"][name="ve_todas"]').checked = b.getAttribute('data-ve-todas') === '1';
        m.querySelector('input[type="checkbox"][name="activo"]').checked = b.getAttribute('data-activo') === '1';
        m.hidden = false;
        if (window.waIcons) waIcons();
        var sel = m.querySelector('[data-wa-agent-rol]'); if (sel) sel.focus();
    });
    on(document, 'click', function (ev) {
        var m = modal(); if (!m || m.hidden) return;
        if (ev.target.closest('[data-wa-agent-cancel]') || ev.target === m) { ev.preventDefault(); cerrarModal(); }
    });
    on(document, 'keydown', function (ev) {
        var m = modal(); if (!m || m.hidden) return;
        if (ev.key === 'Escape') { ev.preventDefault(); cerrarModal(); }
    });
    on(document, 'wa:done', function (ev) {
        var m = modal(); if (m && !m.hidden && ev.target && m.contains(ev.target)) cerrarModal();
    });

    prepararWebhook();
    if (window.waIcons) waIcons();
})();
</script>
<?php
wa_shell_close();
