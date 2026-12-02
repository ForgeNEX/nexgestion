<?php
/**
 * whatsapp · vista `wa_inbox` — Bandeja de WhatsApp Cloud API estilo WhatsApp Business Web.
 * 3 columnas: (1) lista de chats, (2) hilo activo, (3) panel de contacto/CRM (colapsable).
 *
 * Todo el refresco de datos (lista, hilo, contadores, estados, asignaciones, notas) se hace
 * por fetch()/polling a `router.php?view=wa_inbox&action=inbox_sync` — nunca recarga de página.
 * Ver al final de este fichero el bloque de comentarios "CONTRATO inbox_sync" con la forma
 * exacta del JSON que este JS espera recibir/enviar; es la referencia para quien implemente
 * las acciones en actions/*.php.
 *
 * No se crean acciones aquí (las hace otro agente en paralelo). Todas las URLs de acción usan
 * exactamente los ids declarados en manifest.json bajo view=wa_inbox.
 */

require_once __DIR__ . '/../includes/helpers.php';

if (!function_exists('wa_inbox_esc')) {
    function wa_inbox_esc($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}

$waUserId = wa_current_user_id();
/** @var PDO|null $pdo */
$pdo = (isset($pdo) && $pdo instanceof PDO) ? $pdo : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);

$waAgente = ['rol' => 'lectura', 've_todas' => false, 'activo' => true, 'registrado' => false];
$waEtiquetas = [];
$waAgentes = [];
$waNombreAgente = 'Agente';
$waEmailAgente = '';

if ($pdo instanceof PDO) {
    try { $waAgente = wa_current_agent($pdo, $waUserId); } catch (Throwable $e) {}
    try {
        $stmt = $pdo->query("SELECT id, nombre, color FROM wa_etiquetas WHERE activa = 1 ORDER BY nombre");
        $waEtiquetas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}
    try {
        // `users` (id, name, email) es una tabla del core presente en todo el ecosistema NEXGESTION
        // (usada así por flota, energia, recursos_humanos...) aunque no está documentada en el
        // contrato propio de whatsapp: se consulta de forma defensiva (try/catch) por si no existiera.
        $stmt = $pdo->query("SELECT a.usuario_id AS id, a.rol, u.name AS nombre
                              FROM wa_agentes a LEFT JOIN users u ON u.id = a.usuario_id
                              WHERE a.activo = 1 ORDER BY u.name");
        $waAgentes = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}
    try {
        $stmt = $pdo->prepare("SELECT name, email FROM users WHERE id = :id");
        $stmt->execute(['id' => $waUserId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($u) { $waNombreAgente = (string) ($u['name'] ?? $waNombreAgente); $waEmailAgente = (string) ($u['email'] ?? ''); }
    } catch (Throwable $e) {}
}

$waIniciales = wa_iniciales($waNombreAgente);
$waPuedeResponder = in_array($waAgente['rol'], ['admin', 'agente'], true);
$waEsAdmin = $waAgente['rol'] === 'admin';

// El servidor (actions/*.php) es la fuente de verdad de permisos vía wa_action_bootstrap();
// aquí solo ocultamos controles para roles de solo lectura, es UX, no seguridad.
$waPuedeGestionar = $waPuedeResponder;

$waActionUrl = static fn(string $id): string => 'router.php?view=wa_inbox&action=' . $id;
$waUrls = [
    'sync'               => $waActionUrl('inbox_sync'),
    'send'               => $waActionUrl('inbox_send'),
    'retry'              => $waActionUrl('inbox_retry'),
    'note'               => $waActionUrl('inbox_note'),
    'status'             => $waActionUrl('inbox_status'),
    'assign'             => $waActionUrl('inbox_assign'),
    'tag'                => $waActionUrl('inbox_tag'),
    'archive'            => $waActionUrl('inbox_archive'),
    'unarchive'          => $waActionUrl('inbox_unarchive'),
    'mute'               => $waActionUrl('inbox_mute'),
    'new_chat'           => $waActionUrl('inbox_new_chat'),
    'link_client'        => $waActionUrl('inbox_link_client'),
    'create_client'      => $waActionUrl('inbox_create_client'),
    'create_prospect'    => $waActionUrl('inbox_create_prospect'),
    'create_task'        => $waActionUrl('inbox_create_task'),
    'create_appointment' => $waActionUrl('inbox_create_appointment'),
    'create_note'        => $waActionUrl('inbox_create_note'),
    'task_toggle'        => $waActionUrl('inbox_task_toggle'),
    'send_form'          => $waActionUrl('inbox_send_form'),
    'export_chat'        => $waActionUrl('inbox_export_chat'),
    'ai_summary'         => $waActionUrl('ai_summary'),
    'ai_suggest_reply'   => $waActionUrl('ai_suggest_reply'),
    'ai_classify'        => $waActionUrl('ai_classify'),
];

$WA_JS_VERSION = '1.0.0';

$waEmojis = ['😀','😂','😍','👍','🙏','🎉','😢','😮','❤️','🔥','✅','📌','📅','⏰','📎','💬','😅','🤔','👌','🙌'];
?>
<div id="wa-inbox-root" data-module-root="whatsapp" hx-boost="false"
     data-wa-user-id="<?= (int) $waUserId ?>"
     data-wa-rol="<?= wa_inbox_esc($waAgente['rol']) ?>"
     data-wa-nombre="<?= wa_inbox_esc($waNombreAgente) ?>"
     data-wa-iniciales="<?= wa_inbox_esc($waIniciales) ?>"
     data-wa-urls='<?= wa_inbox_esc(json_encode($waUrls, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>'
     data-wa-etiquetas='<?= wa_inbox_esc(json_encode($waEtiquetas, JSON_UNESCAPED_UNICODE)) ?>'
     data-wa-agentes='<?= wa_inbox_esc(json_encode($waAgentes, JSON_UNESCAPED_UNICODE)) ?>'
     data-wa-puede-responder="<?= $waPuedeResponder ? '1' : '0' ?>"
     data-wa-puede-gestionar="<?= $waPuedeGestionar ? '1' : '0' ?>"
     data-wa-es-admin="<?= $waEsAdmin ? '1' : '0' ?>">

<style>
[data-module-root="whatsapp"] { --wa-verde:#25D366; --wa-verde-osc:#128C7E; --wa-fondo-hilo:#e5ded6; --wa-burbuja-in:#ffffff; --wa-burbuja-out:#d9fdd3; --wa-nota:#fef9c3; }
[data-module-root="whatsapp"] { display:flex; height:calc(100vh - 110px); min-height:520px; border:1px solid #e2e8f0; border-radius:14px; overflow:hidden; background:#fff; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif; position:relative; }
[data-module-root="whatsapp"] *::-webkit-scrollbar { width:7px; height:7px; }
[data-module-root="whatsapp"] *::-webkit-scrollbar-thumb { background:#cbd5e1; border-radius:10px; }
[data-module-root="whatsapp"] *::-webkit-scrollbar-track { background:transparent; }

[data-module-root="whatsapp"] .wa-col1 { width:32%; min-width:270px; max-width:400px; display:flex; flex-direction:column; border-right:1px solid #e5e7eb; background:#fafafa; }
[data-module-root="whatsapp"] .wa-col2 { flex:1 1 45%; min-width:320px; display:flex; flex-direction:column; background:var(--wa-fondo-hilo); position:relative; }
[data-module-root="whatsapp"] .wa-col3 { width:26%; min-width:280px; max-width:380px; border-left:1px solid #e5e7eb; display:flex; flex-direction:column; background:#fff; overflow-y:auto; transition:margin-right .18s ease; }
[data-module-root="whatsapp"] .wa-col3.wa-col3-colapsada { width:0; min-width:0; border-left:0; overflow:hidden; }

@media (max-width: 1280px) {
  [data-module-root="whatsapp"] .wa-col3 { position:absolute; top:0; right:0; bottom:0; width:340px; max-width:88vw; z-index:40; box-shadow:-6px 0 24px rgba(0,0,0,.12); transform:translateX(100%); transition:transform .2s ease; }
  [data-module-root="whatsapp"] .wa-col3.wa-col3-abierta { transform:translateX(0); }
  [data-module-root="whatsapp"] .wa-col3.wa-col3-colapsada { width:340px; }
}
[data-module-root="whatsapp"] .wa-overlay3 { display:none; position:absolute; inset:0; background:rgba(15,23,42,.35); z-index:35; }
[data-module-root="whatsapp"] .wa-overlay3.wa-visible { display:block; }

[data-module-root="whatsapp"] .wa-tab-btn { font-size:12.5px; font-weight:600; padding:7px 4px; border-radius:8px; color:#64748b; cursor:pointer; text-align:center; border:1px solid transparent; }
[data-module-root="whatsapp"] .wa-tab-btn.wa-activa { background:#e6f9ee; color:var(--wa-verde-osc); border-color:#bbf0d0; }
[data-module-root="whatsapp"] .wa-chip { font-size:11.5px; padding:4px 9px; border-radius:999px; border:1px solid #e2e8f0; color:#475569; cursor:pointer; white-space:nowrap; background:#fff; }
[data-module-root="whatsapp"] .wa-chip.wa-activa { background:#128C7E; color:#fff; border-color:#128C7E; }

[data-module-root="whatsapp"] .wa-fila { display:flex; gap:10px; padding:10px 12px; border-bottom:1px solid #f1f5f9; cursor:pointer; position:relative; }
[data-module-root="whatsapp"] .wa-fila:hover { background:#f3f4f6; }
[data-module-root="whatsapp"] .wa-fila.wa-activa { background:#e6f9ee; }
[data-module-root="whatsapp"] .wa-avatar { width:42px; height:42px; border-radius:50%; background:#128C7E; color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:15px; flex:none; overflow:hidden; }
[data-module-root="whatsapp"] .wa-avatar img { width:100%; height:100%; object-fit:cover; }
[data-module-root="whatsapp"] .wa-dot-estado { width:9px; height:9px; border-radius:50%; flex:none; }
[data-module-root="whatsapp"] .wa-dot-abierta { background:#22c55e; }
[data-module-root="whatsapp"] .wa-dot-pendiente { background:#f59e0b; }
[data-module-root="whatsapp"] .wa-dot-resuelta { background:#94a3b8; }

[data-module-root="whatsapp"] .wa-burbuja { max-width:72%; padding:7px 10px 6px; border-radius:9px; font-size:13.5px; line-height:1.4; position:relative; box-shadow:0 1px 0.5px rgba(0,0,0,.08); word-break:break-word; white-space:pre-wrap; }
[data-module-root="whatsapp"] .wa-burbuja-in { background:var(--wa-burbuja-in); margin-right:auto; border-top-left-radius:2px; }
[data-module-root="whatsapp"] .wa-burbuja-out { background:var(--wa-burbuja-out); margin-left:auto; border-top-right-radius:2px; }
[data-module-root="whatsapp"] .wa-burbuja-nota { background:var(--wa-nota); margin-left:auto; border-radius:9px; border:1px dashed #eab308; }
[data-module-root="whatsapp"] .wa-burbuja-sistema { margin:6px auto; background:rgba(0,0,0,.06); color:#475569; font-size:11.5px; padding:4px 10px; border-radius:8px; }

[data-module-root="whatsapp"] .wa-btn { display:inline-flex; align-items:center; gap:6px; border-radius:8px; padding:6px 12px; font-size:12.5px; font-weight:600; cursor:pointer; border:1px solid #e2e8f0; background:#fff; color:#334155; }
[data-module-root="whatsapp"] .wa-btn:hover { background:#f8fafc; }
[data-module-root="whatsapp"] .wa-btn-primario { background:var(--wa-verde); border-color:var(--wa-verde); color:#fff; }
[data-module-root="whatsapp"] .wa-btn-primario:hover { background:#1fb559; }
[data-module-root="whatsapp"] .wa-btn-accion { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:4px; border:1px solid #e2e8f0; border-radius:12px; padding:10px 6px; font-size:11.5px; font-weight:600; color:#334155; background:#fff; cursor:pointer; text-align:center; }
[data-module-root="whatsapp"] .wa-btn-accion:hover { background:#f8fafc; border-color:#cbd5e1; }

/* La clase hidden de Tailwind pierde contra la especificidad de las reglas de abajo: forzarla aquí. */
[data-module-root="whatsapp"] .hidden, [data-module-root="whatsapp"] .wa-modal-overlay.hidden { display:none !important; }
[data-module-root="whatsapp"] .wa-modal-overlay { position:fixed; inset:0; z-index:10000; display:flex; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.55); }
[data-module-root="whatsapp"] .wa-modal { background:#fff; border-radius:14px; width:100%; max-width:420px; max-height:88vh; overflow-y:auto; padding:18px; box-shadow:0 20px 50px rgba(0,0,0,.25); }
[data-module-root="whatsapp"] .wa-input, [data-module-root="whatsapp"] select.wa-input, [data-module-root="whatsapp"] textarea.wa-input { width:100%; border:1px solid #e2e8f0; border-radius:8px; padding:7px 10px; font-size:13px; background:#fff; }
[data-module-root="whatsapp"] .wa-toast-wrap { position:fixed; bottom:18px; right:18px; z-index:10001; display:flex; flex-direction:column; gap:8px; }
[data-module-root="whatsapp"] .wa-toast { padding:9px 14px; border-radius:9px; font-size:12.5px; font-weight:600; color:#fff; box-shadow:0 8px 20px rgba(0,0,0,.18); }

[data-module-root="whatsapp"] .wa-emoji-pop { position:absolute; bottom:44px; left:0; background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:8px; display:grid; grid-template-columns:repeat(6,1fr); gap:4px; box-shadow:0 10px 25px rgba(0,0,0,.15); z-index:20; }
[data-module-root="whatsapp"] .wa-emoji-pop button { font-size:19px; border-radius:6px; padding:3px; cursor:pointer; }
[data-module-root="whatsapp"] .wa-emoji-pop button:hover { background:#f1f5f9; }

[data-module-root="whatsapp"] .wa-flotante-nuevos { position:absolute; bottom:96px; left:50%; transform:translateX(-50%); background:#128C7E; color:#fff; border-radius:999px; padding:6px 14px; font-size:12px; font-weight:600; cursor:pointer; box-shadow:0 6px 16px rgba(0,0,0,.2); z-index:15; }
[data-module-root="whatsapp"] .wa-sep-fecha { text-align:center; margin:10px 0; }
[data-module-root="whatsapp"] .wa-sep-fecha span { background:rgba(255,255,255,.85); color:#64748b; font-size:11px; font-weight:600; padding:3px 10px; border-radius:8px; }
[data-module-root="whatsapp"] .wa-panel-tab { font-size:11.5px; font-weight:600; padding:6px 4px; color:#64748b; border-bottom:2px solid transparent; cursor:pointer; }
[data-module-root="whatsapp"] .wa-panel-tab.wa-activa { color:#128C7E; border-color:#128C7E; }
</style>

  <!-- ═══════════════════ COLUMNA 1 · LISTA DE CHATS ═══════════════════ -->
  <aside class="wa-col1">
    <div class="p-3 border-b border-slate-200 bg-white">
      <div class="flex items-center gap-2 mb-2.5">
        <div class="wa-avatar" style="width:36px;height:36px;font-size:13px"><?= wa_inbox_esc($waIniciales) ?></div>
        <div class="min-w-0 flex-1">
          <div class="text-sm font-semibold text-slate-800 truncate"><?= wa_inbox_esc($waNombreAgente) ?></div>
          <div class="text-[11px] text-slate-500 flex items-center gap-1">
            <span class="inline-block w-1.5 h-1.5 rounded-full bg-emerald-500"></span> En línea
          </div>
        </div>
        <button type="button" id="wa-btn-nuevo-chat" class="wa-btn wa-btn-primario" title="Nuevo chat (Ctrl+K)">
          <i data-lucide="plus" style="width:14px;height:14px"></i>Nuevo
        </button>
      </div>
      <div class="relative">
        <i data-lucide="search" style="width:14px;height:14px" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input type="search" id="wa-buscar" class="wa-input" style="padding-left:28px" placeholder="Buscar por nombre, teléfono o texto…">
      </div>
    </div>

    <div class="grid grid-cols-4 gap-1 px-2 pt-2">
      <div class="wa-tab-btn wa-activa" data-wa-tab="abiertas">Abiertas <span data-wa-count="abiertas">0</span></div>
      <div class="wa-tab-btn" data-wa-tab="pendientes">Pendientes <span data-wa-count="pendientes">0</span></div>
      <div class="wa-tab-btn" data-wa-tab="resueltas">Resueltas <span data-wa-count="resueltas">0</span></div>
      <div class="wa-tab-btn" data-wa-tab="todas">Todas <span data-wa-count="todas">0</span></div>
    </div>

    <div class="flex flex-wrap gap-1.5 px-2 py-2 border-b border-slate-200" id="wa-filtros-rapidos">
      <div class="wa-chip wa-activa" data-wa-filtro="todas">Todas</div>
      <div class="wa-chip" data-wa-filtro="mias">Mías</div>
      <div class="wa-chip" data-wa-filtro="sin_asignar">Sin asignar</div>
      <div class="wa-chip" data-wa-filtro="no_leidos">No leídos</div>
      <select id="wa-filtro-etiqueta" class="wa-chip" style="padding:3px 6px">
        <option value="">Etiqueta…</option>
        <?php foreach ($waEtiquetas as $et): ?>
          <option value="<?= (int) $et['id'] ?>"><?= wa_inbox_esc($et['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="wa-filtro-agente" class="wa-chip" style="padding:3px 6px">
        <option value="">Agente…</option>
        <?php foreach ($waAgentes as $ag): ?>
          <option value="<?= (int) $ag['id'] ?>"><?= wa_inbox_esc($ag['nombre'] ?: ('Agente #' . (int) $ag['id'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div id="wa-lista" class="flex-1 overflow-y-auto"></div>
  </aside>

  <!-- ═══════════════════ COLUMNA 2 · HILO ═══════════════════ -->
  <main class="wa-col2">
    <div id="wa-hilo-vacio" class="flex-1 flex items-center justify-center flex-col gap-2 text-slate-400">
      <i data-lucide="message-circle" style="width:46px;height:46px"></i>
      <div class="text-sm font-medium">Selecciona un chat para empezar</div>
    </div>

    <div id="wa-hilo-activo" class="flex-1 flex-col" style="display:none">
      <!-- Cabecera -->
      <div class="flex items-center gap-3 px-4 py-2.5 bg-white border-b border-slate-200">
        <div class="wa-avatar" id="wa-hilo-avatar">?</div>
        <div class="min-w-0 flex-1">
          <div class="text-sm font-semibold text-slate-800 truncate" id="wa-hilo-nombre">—</div>
          <div class="text-[11px] text-slate-500 truncate" id="wa-hilo-telefono">—</div>
        </div>
        <select id="wa-hilo-estado" class="wa-input" style="width:auto;font-size:12px;padding:5px 8px">
          <option value="abierta">Abierta</option>
          <option value="pendiente">Pendiente</option>
          <option value="resuelta">Resuelta</option>
        </select>
        <select id="wa-hilo-asignar" class="wa-input" style="width:auto;font-size:12px;padding:5px 8px;max-width:150px">
          <option value="">Sin asignar</option>
          <?php foreach ($waAgentes as $ag): ?>
            <option value="<?= (int) $ag['id'] ?>"><?= wa_inbox_esc($ag['nombre'] ?: ('Agente #' . (int) $ag['id'])) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="button" id="wa-btn-etiquetas-hilo" class="wa-btn" title="Etiquetas"><i data-lucide="tag" style="width:14px;height:14px"></i></button>
        <button type="button" id="wa-btn-resolver" class="wa-btn wa-btn-primario"><i data-lucide="check" style="width:14px;height:14px"></i>Resolver</button>
        <div class="relative">
          <button type="button" id="wa-btn-menu-hilo" class="wa-btn" title="Más"><i data-lucide="more-vertical" style="width:14px;height:14px"></i></button>
          <div id="wa-menu-hilo" class="hidden absolute right-0 top-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg py-1 z-30" style="min-width:200px">
            <button type="button" class="w-full text-left px-3 py-1.5 text-xs hover:bg-slate-50 flex items-center gap-2" id="wa-menu-buscar"><i data-lucide="search" style="width:13px;height:13px"></i>Buscar en conversación</button>
            <button type="button" class="w-full text-left px-3 py-1.5 text-xs hover:bg-slate-50 flex items-center gap-2" id="wa-menu-exportar"><i data-lucide="file-text" style="width:13px;height:13px"></i>Exportar chat (PDF)</button>
            <button type="button" class="w-full text-left px-3 py-1.5 text-xs hover:bg-slate-50 flex items-center gap-2" id="wa-menu-archivar"><i data-lucide="archive" style="width:13px;height:13px"></i>Archivar</button>
            <button type="button" class="w-full text-left px-3 py-1.5 text-xs hover:bg-slate-50 flex items-center gap-2" id="wa-menu-ficha"><i data-lucide="user" style="width:13px;height:13px"></i>Ver ficha completa</button>
          </div>
        </div>
        <button type="button" id="wa-btn-abrir-panel" class="wa-btn" title="Panel de contacto"><i data-lucide="panel-right" style="width:14px;height:14px"></i></button>
      </div>

      <div id="wa-buscar-hilo-wrap" class="hidden px-4 py-2 bg-white border-b border-slate-200">
        <input type="search" id="wa-buscar-hilo" class="wa-input" placeholder="Buscar texto en esta conversación…">
      </div>

      <!-- Mensajes -->
      <div class="flex-1 overflow-y-auto px-4 py-3 relative" id="wa-mensajes-scroll">
        <div id="wa-mensajes" class="flex flex-col gap-1.5"></div>
      </div>
      <div id="wa-flotante-nuevos" class="wa-flotante-nuevos hidden">↓ Nuevos mensajes</div>

      <!-- Composer -->
      <div class="bg-white border-t border-slate-200 p-2.5">
        <div class="flex items-center gap-1 mb-1.5">
          <div class="wa-panel-tab wa-activa" data-wa-composer-tab="responder">Responder</div>
          <div class="wa-panel-tab" data-wa-composer-tab="nota" style="color:#a16207">Nota interna</div>
        </div>

        <div id="wa-aviso-24h" class="hidden text-xs bg-amber-50 border border-amber-200 text-amber-800 rounded-lg px-3 py-2 mb-2">
          Han pasado más de 24 h desde el último mensaje del cliente. WhatsApp no permite texto libre; espera a que escriba o usa una plantilla aprobada (próxima fase).
        </div>

        <div class="relative flex items-end gap-2" id="wa-composer-caja" style="<?= $waPuedeResponder ? '' : 'display:none' ?>">
          <div class="relative">
            <button type="button" id="wa-btn-emoji" class="wa-btn" style="padding:8px" title="Emoji"><i data-lucide="smile" style="width:16px;height:16px"></i></button>
            <div id="wa-emoji-pop" class="wa-emoji-pop hidden">
              <?php foreach ($waEmojis as $em): ?><button type="button" class="wa-emoji-btn"><?= $em ?></button><?php endforeach; ?>
            </div>
          </div>
          <textarea id="wa-texto" class="wa-input" rows="1" placeholder="Escribe un mensaje…" style="resize:none;max-height:140px"></textarea>
          <button type="button" id="wa-btn-ia" class="wa-btn" title="Sugerencia IA"><i data-lucide="sparkles" style="width:14px;height:14px;color:#7c3aed"></i></button>
          <button type="button" id="wa-btn-enviar" class="wa-btn wa-btn-primario" style="padding:9px 14px"><i data-lucide="send" style="width:14px;height:14px"></i></button>
        </div>
        <?php if (!$waPuedeResponder): ?>
          <div class="text-xs text-slate-400 px-2 py-2">Tu rol es de solo lectura: no puedes responder ni tomar acciones en esta bandeja.</div>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <!-- ═══════════════════ OVERLAY (slide-over móvil) ═══════════════════ -->
  <div id="wa-overlay3" class="wa-overlay3"></div>

  <!-- ═══════════════════ COLUMNA 3 · PANEL DE CONTACTO ═══════════════════ -->
  <aside class="wa-col3 wa-col3-colapsada" id="wa-col3">
    <div id="wa-panel-vacio" class="flex-1 flex items-center justify-center text-slate-400 text-xs p-6 text-center">
      Selecciona un chat para ver la ficha del contacto.
    </div>
    <div id="wa-panel-contenido" style="display:none">
      <div class="flex items-center justify-between px-3 pt-3">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Ficha de contacto</div>
        <button type="button" id="wa-btn-cerrar-panel" class="text-slate-400 hover:text-slate-700"><i data-lucide="x" style="width:16px;height:16px"></i></button>
      </div>

      <!-- Contacto -->
      <div class="p-3 text-center border-b border-slate-100">
        <div class="wa-avatar mx-auto" id="wa-panel-avatar" style="width:64px;height:64px;font-size:22px">?</div>
        <input type="text" id="wa-panel-nombre" class="text-sm font-semibold text-center border-0 focus:ring-1 focus:ring-emerald-300 rounded mt-2 w-full" placeholder="Nombre del contacto">
        <div class="flex items-center justify-center gap-1.5 text-xs text-slate-500 mt-1">
          <span id="wa-panel-telefono">—</span>
          <button type="button" id="wa-btn-copiar-tel" title="Copiar teléfono"><i data-lucide="copy" style="width:12px;height:12px"></i></button>
        </div>
        <div class="text-xs text-slate-400 mt-0.5" id="wa-panel-email"></div>

        <div class="mt-2" id="wa-panel-crm-vinculo"></div>
      </div>

      <!-- Etiquetas -->
      <div class="p-3 border-b border-slate-100">
        <div class="flex items-center justify-between mb-1.5">
          <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Etiquetas</div>
          <button type="button" id="wa-btn-add-etiqueta" class="text-emerald-600 text-xs font-semibold">+ Añadir</button>
        </div>
        <div id="wa-panel-etiquetas" class="flex flex-wrap gap-1"></div>
      </div>

      <!-- Acciones rápidas -->
      <div class="p-3 border-b border-slate-100">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-1.5">Acciones rápidas</div>
        <div class="grid grid-cols-2 gap-2">
          <div class="wa-btn-accion" id="wa-accion-tarea"><i data-lucide="check-square" style="width:18px;height:18px;color:#0ea5e9"></i>Crear tarea</div>
          <div class="wa-btn-accion" id="wa-accion-cita"><i data-lucide="calendar" style="width:18px;height:18px;color:#a855f7"></i>Agendar cita</div>
          <div class="wa-btn-accion" id="wa-accion-nota"><i data-lucide="sticky-note" style="width:18px;height:18px;color:#eab308"></i>Nueva nota</div>
          <div class="wa-btn-accion" id="wa-accion-formulario"><i data-lucide="clipboard-list" style="width:18px;height:18px;color:#22c55e"></i>Enviar formulario</div>
        </div>
        <div class="text-[10.5px] text-slate-400 mt-1.5">Pega aquí el enlace del formulario a enviar.</div>
      </div>

      <!-- Resumen IA -->
      <div class="p-3 border-b border-slate-100">
        <div class="flex items-center justify-between mb-1.5">
          <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Resumen IA</div>
          <button type="button" id="wa-btn-resumen-ia" class="text-emerald-600 text-xs font-semibold flex items-center gap-1"><i data-lucide="refresh-cw" style="width:11px;height:11px"></i>Actualizar</button>
        </div>
        <div id="wa-resumen-urgente" class="hidden text-xs font-semibold text-red-600 flex items-center gap-1 mb-1"><i data-lucide="alert-triangle" style="width:12px;height:12px"></i>Atención</div>
        <p class="text-xs text-slate-600 leading-relaxed" id="wa-resumen-texto">Sin resumen todavía.</p>
        <div class="flex gap-1.5 mt-2">
          <span class="wa-chip" id="wa-chip-intencion" style="cursor:default">—</span>
          <span class="wa-chip" id="wa-chip-sentimiento" style="cursor:default">—</span>
        </div>
      </div>

      <!-- Actividad vinculada -->
      <div class="p-3 border-b border-slate-100">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-1.5">Actividad vinculada</div>
        <div class="flex gap-3 border-b border-slate-100 mb-2">
          <div class="wa-panel-tab wa-activa" data-wa-actividad-tab="tareas">Tareas</div>
          <div class="wa-panel-tab" data-wa-actividad-tab="citas">Citas</div>
          <div class="wa-panel-tab" data-wa-actividad-tab="notas">Notas</div>
          <div class="wa-panel-tab" data-wa-actividad-tab="formularios">Formularios</div>
        </div>
        <div id="wa-actividad-tareas"></div>
        <div id="wa-actividad-citas" class="hidden"></div>
        <div id="wa-actividad-notas" class="hidden"></div>
        <div id="wa-actividad-formularios" class="hidden"></div>
      </div>

      <!-- Historial -->
      <div class="p-3 border-b border-slate-100">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-1.5">Historial de conversaciones</div>
        <div id="wa-historial" class="flex flex-col gap-1"></div>
      </div>

      <!-- Datos de la conversación -->
      <div class="p-3 pb-5">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-1.5">Datos de la conversación</div>
        <div class="text-xs text-slate-600 flex flex-col gap-1" id="wa-datos-conversacion"></div>
      </div>
    </div>
  </aside>

  <!-- ═══════════════════ MODALES ═══════════════════ -->

  <!-- Nuevo chat -->
  <div class="wa-modal-overlay hidden" id="wa-modal-nuevo-chat" data-wa-modal>
    <div class="wa-modal" role="dialog" aria-modal="true">
      <div class="flex items-center justify-between mb-3"><h3 class="font-semibold text-sm">Nuevo chat</h3><button type="button" data-wa-cerrar-modal><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Buscar contacto existente</label>
      <input type="text" id="wa-nuevo-buscar-contacto" class="wa-input mt-1 mb-2" placeholder="Nombre o teléfono…">
      <div id="wa-nuevo-resultados" class="flex flex-col gap-1 max-h-40 overflow-y-auto mb-2"></div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">…o escribe un número manual</label>
      <input type="text" id="wa-nuevo-telefono" class="wa-input mt-1" placeholder="+34 600 00 00 00">
      <input type="text" id="wa-nuevo-nombre" class="wa-input mt-2" placeholder="Nombre (opcional)">
      <textarea id="wa-nuevo-mensaje" class="wa-input mt-2" rows="2" placeholder="Mensaje inicial (opcional)"></textarea>
      <button type="button" class="wa-btn wa-btn-primario w-full justify-center mt-3" id="wa-nuevo-confirmar">Iniciar chat</button>
    </div>
  </div>

  <!-- Crear tarea -->
  <div class="wa-modal-overlay hidden" id="wa-modal-tarea" data-wa-modal>
    <div class="wa-modal" role="dialog" aria-modal="true">
      <div class="flex items-center justify-between mb-3"><h3 class="font-semibold text-sm">Crear tarea</h3><button type="button" data-wa-cerrar-modal><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Título</label>
      <input type="text" id="wa-tarea-titulo" class="wa-input mt-1 mb-2">
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Fecha límite</label>
      <input type="date" id="wa-tarea-fecha" class="wa-input mt-1 mb-2">
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Responsable</label>
      <select id="wa-tarea-responsable" class="wa-input mt-1">
        <option value="">Sin asignar</option>
        <?php foreach ($waAgentes as $ag): ?><option value="<?= (int) $ag['id'] ?>"><?= wa_inbox_esc($ag['nombre'] ?: ('Agente #' . (int) $ag['id'])) ?></option><?php endforeach; ?>
      </select>
      <button type="button" class="wa-btn wa-btn-primario w-full justify-center mt-3" id="wa-tarea-confirmar">Crear tarea</button>
    </div>
  </div>

  <!-- Agendar cita -->
  <div class="wa-modal-overlay hidden" id="wa-modal-cita" data-wa-modal>
    <div class="wa-modal" role="dialog" aria-modal="true">
      <div class="flex items-center justify-between mb-3"><h3 class="font-semibold text-sm">Agendar cita</h3><button type="button" data-wa-cerrar-modal><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Título</label>
      <input type="text" id="wa-cita-titulo" class="wa-input mt-1 mb-2">
      <div class="grid grid-cols-2 gap-2 mb-2">
        <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Fecha</label><input type="date" id="wa-cita-fecha" class="wa-input mt-1"></div>
        <div><label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Hora</label><input type="time" id="wa-cita-hora" class="wa-input mt-1"></div>
      </div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Duración (minutos)</label>
      <input type="number" id="wa-cita-duracion" class="wa-input mt-1 mb-2" value="30" min="5" step="5">
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Agente</label>
      <select id="wa-cita-agente" class="wa-input mt-1">
        <option value="">Sin asignar</option>
        <?php foreach ($waAgentes as $ag): ?><option value="<?= (int) $ag['id'] ?>"><?= wa_inbox_esc($ag['nombre'] ?: ('Agente #' . (int) $ag['id'])) ?></option><?php endforeach; ?>
      </select>
      <button type="button" class="wa-btn wa-btn-primario w-full justify-center mt-3" id="wa-cita-confirmar">Agendar cita</button>
    </div>
  </div>

  <!-- Nueva nota -->
  <div class="wa-modal-overlay hidden" id="wa-modal-nota" data-wa-modal>
    <div class="wa-modal" role="dialog" aria-modal="true">
      <div class="flex items-center justify-between mb-3"><h3 class="font-semibold text-sm">Nueva nota</h3><button type="button" data-wa-cerrar-modal><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
      <textarea id="wa-nota-texto" class="wa-input" rows="4" placeholder="Escribe la nota…"></textarea>
      <div class="text-[10.5px] text-slate-400 mt-1">Se guarda en la ficha del contacto y además se añade como nota interna en el hilo.</div>
      <button type="button" class="wa-btn wa-btn-primario w-full justify-center mt-3" id="wa-nota-confirmar">Guardar nota</button>
    </div>
  </div>

  <!-- Enviar formulario -->
  <div class="wa-modal-overlay hidden" id="wa-modal-formulario" data-wa-modal>
    <div class="wa-modal" role="dialog" aria-modal="true">
      <div class="flex items-center justify-between mb-3"><h3 class="font-semibold text-sm">Enviar formulario</h3><button type="button" data-wa-cerrar-modal><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Nombre del formulario</label>
      <input type="text" id="wa-form-nombre" class="wa-input mt-1 mb-2" placeholder="Ej: Solicitud de presupuesto">
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Enlace</label>
      <input type="url" id="wa-form-url" class="wa-input mt-1" placeholder="https://…">
      <div class="text-[10.5px] text-slate-400 mt-1">No existe un módulo de Formularios con contrato público integrado: pega aquí el enlace y se enviará al contacto como mensaje.</div>
      <button type="button" class="wa-btn wa-btn-primario w-full justify-center mt-3" id="wa-form-confirmar">Enviar</button>
    </div>
  </div>

  <!-- Vincular / crear cliente-prospecto -->
  <div class="wa-modal-overlay hidden" id="wa-modal-vincular" data-wa-modal>
    <div class="wa-modal" role="dialog" aria-modal="true">
      <div class="flex items-center justify-between mb-3"><h3 class="font-semibold text-sm">Vincular a cliente existente</h3><button type="button" data-wa-cerrar-modal><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Buscar cliente</label>
      <input type="text" id="wa-vincular-buscar" class="wa-input mt-1 mb-2" placeholder="Nombre…">
      <div id="wa-vincular-resultados" class="flex flex-col gap-1 max-h-52 overflow-y-auto"></div>
    </div>
  </div>

  <!-- Etiquetas del contacto/conversación -->
  <div class="wa-modal-overlay hidden" id="wa-modal-etiquetas" data-wa-modal>
    <div class="wa-modal" role="dialog" aria-modal="true">
      <div class="flex items-center justify-between mb-3"><h3 class="font-semibold text-sm">Etiquetas</h3><button type="button" data-wa-cerrar-modal><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
      <div id="wa-etiquetas-lista" class="flex flex-col gap-1.5"></div>
    </div>
  </div>

  <!-- Confirmación genérica (nunca window.confirm) -->
  <div class="wa-modal-overlay hidden" id="wa-modal-confirmar" data-wa-modal>
    <div class="wa-modal" style="max-width:360px" role="alertdialog" aria-modal="true">
      <p class="text-sm text-slate-700" id="wa-confirmar-texto">¿Seguro?</p>
      <div class="flex justify-end gap-2 mt-4">
        <button type="button" class="wa-btn" id="wa-confirmar-cancelar">Cancelar</button>
        <button type="button" class="wa-btn wa-btn-primario" id="wa-confirmar-aceptar" style="background:#dc2626;border-color:#dc2626">Sí, continuar</button>
      </div>
    </div>
  </div>

  <div class="wa-toast-wrap" id="wa-toasts"></div>
</div>

<script data-fragment-script="whatsapp-inbox-1">
/* ════════════════════════════════════════════════════════════════════
 * whatsapp · wa_inbox — JS con guard de versión (tolera múltiples
 * cargas del shell del core sin duplicar listeners/timers).
 * ════════════════════════════════════════════════════════════════════ */
(function () {
    var WA_JS = '<?= $WA_JS_VERSION ?>';
    if (window.__waInboxVersion === WA_JS) { return; }
    if (window.__waInboxTeardown) {
        window.__waInboxTeardown.forEach(function (off) { try { off(); } catch (e) {} });
    }
    if (window.__waInboxTimer) { clearInterval(window.__waInboxTimer); }
    window.__waInboxTeardown = [];
    window.__waInboxVersion = WA_JS;

    var root = document.getElementById('wa-inbox-root');
    if (!root) { return; }

    function on(target, tipo, fn, cap) {
        target.addEventListener(tipo, fn, cap);
        window.__waInboxTeardown.push(function () { target.removeEventListener(tipo, fn, cap); });
    }
    function $(sel, ctx) { return (ctx || root).querySelector(sel); }
    function $all(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    var URLS = JSON.parse(root.dataset.waUrls || '{}');
    var USER_ID = parseInt(root.dataset.waUserId || '0', 10);
    var PUEDE_RESPONDER = root.dataset.waPuedeResponder === '1';
    var PUEDE_GESTIONAR = root.dataset.waPuedeGestionar === '1';
    var ETIQUETAS = JSON.parse(root.dataset.waEtiquetas || '[]');
    var AGENTES = JSON.parse(root.dataset.waAgentes || '[]');

    // ── Estado ──────────────────────────────────────────────────────────
    var state = {
        tab: 'abiertas',
        filtro: 'todas',
        etiquetaId: '',
        agenteId: '',
        q: '',
        cursor: null,
        cargandoLista: false,
        listaAgotada: false,
        conversaciones: [],
        activa: null,      // id de conversación abierta
        hilo: null,         // { conversacion, contacto, mensajes }
        composerTab: 'responder',
        panelAbierto: false,
        panelActividadTab: 'tareas',
        ultimaSincroTs: null,
        pendientesOptimistas: {}, // tempId -> mensaje
        scrollAlFondo: true,
    };

    // ── Fetch helpers ───────────────────────────────────────────────────
    function parseJsonSafe(resp) {
        return resp.text().then(function (raw) {
            try { return JSON.parse(raw); }
            catch (e) { return { ok: false, error: 'Respuesta no válida del servidor.', raw: raw.slice(0, 200) }; }
        });
    }
    // El core solo emite como JSON el array de la acción si la URL lleva ajax=1; sin él
    // re-renderiza la vista (HTML) y el JSON.parse falla con «Respuesta no válida».
    function conAjax(url) {
        return url.indexOf('ajax=1') === -1 ? url + (url.indexOf('?') === -1 ? '?' : '&') + 'ajax=1' : url;
    }
    function waGet(url, params) {
        var qs = new URLSearchParams(params || {}).toString();
        return fetch(conAjax(url) + (qs ? '&' + qs : ''), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(parseJsonSafe);
    }
    function waPost(url, payload) {
        url = conAjax(url);
        var body;
        if (payload instanceof FormData) { body = payload; }
        else {
            body = new URLSearchParams();
            Object.keys(payload || {}).forEach(function (k) {
                var v = payload[k];
                if (v !== undefined && v !== null) { body.append(k, v); }
            });
        }
        return fetch(url, {
            method: 'POST', body: body, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(parseJsonSafe);
    }

    // ── Toast ───────────────────────────────────────────────────────────
    function waToast(msg, ok) {
        var wrap = $('#wa-toasts'); if (!wrap) { return; }
        var el = document.createElement('div');
        el.className = 'wa-toast'; el.style.background = ok === false ? '#dc2626' : '#128C7E';
        el.textContent = msg;
        wrap.appendChild(el);
        setTimeout(function () { el.remove(); }, 3400);
    }

    // ── Confirmación (nunca window.confirm) ────────────────────────────
    function waConfirm(msg) {
        return new Promise(function (resolve) {
            var overlay = $('#wa-modal-confirmar');
            $('#wa-confirmar-texto').textContent = msg || '¿Seguro? Esta acción no se puede deshacer.';
            overlay.classList.remove('hidden');
            var accept = $('#wa-confirmar-aceptar'), cancel = $('#wa-confirmar-cancelar');
            function cleanup(val) {
                overlay.classList.add('hidden');
                accept.removeEventListener('click', onAccept);
                cancel.removeEventListener('click', onCancel);
                resolve(val);
            }
            function onAccept() { cleanup(true); }
            function onCancel() { cleanup(false); }
            accept.addEventListener('click', onAccept);
            cancel.addEventListener('click', onCancel);
            accept.focus();
        });
    }

    // ── Modales genéricos ───────────────────────────────────────────────
    function abrirModal(id) { var m = document.getElementById(id); if (m) { m.classList.remove('hidden'); } }
    function cerrarModales() { $all('[data-wa-modal]').forEach(function (m) { m.classList.add('hidden'); }); }
    on(root, 'click', function (ev) {
        if (ev.target.closest('[data-wa-cerrar-modal]')) { cerrarModales(); }
        if (ev.target.classList.contains('wa-modal-overlay')) { cerrarModales(); }
    });

    // ── Utilidades de formato ──────────────────────────────────────────
    function iniciales(nombre) {
        nombre = (nombre || '').trim();
        if (!nombre) { return '?'; }
        var p = nombre.split(/\s+/);
        return (p[0][0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase();
    }
    function iconoTipo(tipo) {
        return { text: '', image: '📷 ', document: '📄 ', audio: '🎤 ', system: '', note: '📝 ' }[tipo] || '';
    }
    function estadoIcono(m) {
        if (m.direccion !== 'out') { return ''; }
        switch (m.estado) {
            case 'sending': return '<i data-lucide="clock" style="width:12px;height:12px;color:#94a3b8"></i>';
            case 'sent': return '<i data-lucide="check" style="width:12px;height:12px;color:#94a3b8"></i>';
            case 'delivered': return '<i data-lucide="check-check" style="width:12px;height:12px;color:#94a3b8"></i>';
            case 'read': return '<i data-lucide="check-check" style="width:12px;height:12px;color:#53bdeb"></i>';
            case 'failed': return '<i data-lucide="alert-triangle" style="width:12px;height:12px;color:#dc2626"></i>';
            default: return '';
        }
    }
    function horaCorta(ts) { if (!ts) { return ''; } var d = new Date(String(ts).replace(' ', 'T')); if (isNaN(d)) { return ''; } return d.toTimeString().slice(0, 5); }
    function claseSepFecha(ts) {
        if (!ts) { return ''; }
        var d = new Date(String(ts).replace(' ', 'T'));
        var hoy = new Date();
        var ayer = new Date(); ayer.setDate(hoy.getDate() - 1);
        var f = d.toDateString();
        if (f === hoy.toDateString()) { return 'Hoy'; }
        if (f === ayer.toDateString()) { return 'Ayer'; }
        return d.toLocaleDateString('es-ES');
    }

    // ══════════════════ COLUMNA 1 · LISTA ══════════════════════════════
    function cargarLista(reset) {
        if (state.cargandoLista) { return Promise.resolve(); }
        if (reset) { state.cursor = null; state.listaAgotada = false; state.conversaciones = []; }
        if (state.listaAgotada) { return Promise.resolve(); }
        state.cargandoLista = true;
        return waGet(URLS.sync, {
            modo: 'lista', tab: state.tab, filtro: state.filtro, etiqueta_id: state.etiquetaId,
            agente_id: state.agenteId, q: state.q, cursor: state.cursor || '', limit: 30,
        }).then(function (r) {
            state.cargandoLista = false;
            if (!r || !r.ok) { waToast((r && r.error) || 'No se pudo cargar la bandeja.', false); return; }
            var nuevas = r.conversaciones || [];
            state.conversaciones = reset ? nuevas : state.conversaciones.concat(nuevas);
            state.cursor = r.cursor_siguiente || null;
            if (!r.cursor_siguiente || nuevas.length < 30) { state.listaAgotada = true; }
            if (r.contadores) { pintarContadores(r.contadores); }
            renderLista();
        }).catch(function () { state.cargandoLista = false; });
    }

    function pintarContadores(c) {
        ['abiertas', 'pendientes', 'resueltas', 'todas'].forEach(function (k) {
            var el = $('[data-wa-count="' + k + '"]'); if (el) { el.textContent = c[k] != null ? c[k] : 0; }
        });
    }

    function renderLista() {
        var cont = $('#wa-lista'); if (!cont) { return; }
        if (!state.conversaciones.length) {
            cont.innerHTML = '<div class="flex flex-col items-center justify-center text-slate-400 text-xs gap-2 py-10 px-4 text-center">'
                + '<span style="font-size:26px">🎉</span>No hay conversaciones ' + (state.tab === 'abiertas' ? 'abiertas' : 'con estos filtros') + '</div>';
            return;
        }
        cont.innerHTML = state.conversaciones.map(function (c) {
            var activa = state.activa === c.id;
            var etiquetas = (c.etiquetas || []).slice(0, 2).map(function (et) {
                return '<span class="text-[10px] px-1.5 py-0.5 rounded-full" style="background:' + esc(et.color || '#e2e8f0') + '22;color:' + esc(et.color || '#475569') + '">' + esc(et.nombre) + '</span>';
            }).join('');
            var extra = (c.etiquetas || []).length > 2 ? '<span class="text-[10px] text-slate-400">+' + ((c.etiquetas || []).length - 2) + '</span>' : '';
            var noLeidos = c.no_leidos > 0 ? '<span class="ml-auto text-[10px] font-bold bg-emerald-500 text-white rounded-full px-1.5 py-0.5" style="min-width:18px;text-align:center">' + c.no_leidos + '</span>' : '';
            var ventanaChip = c.ventana_24h_expirada ? '<span class="text-[10px] text-amber-600 font-semibold">⏱24h</span>' : '';
            var agenteMini = c.agente_nombre
                ? '<span class="text-[10px] text-slate-400 truncate" title="' + esc(c.agente_nombre) + '">' + esc(c.agente_nombre.split(' ')[0]) + '</span>'
                : '<i data-lucide="user-x" style="width:11px;height:11px;color:#cbd5e1"></i>';
            return '<div class="wa-fila' + (activa ? ' wa-activa' : '') + '" data-wa-conv="' + c.id + '">'
                + '<div class="wa-avatar" style="' + (c.avatar_url ? '' : 'background:' + colorAvatar(c.id)) + '">' + (c.avatar_url ? '<img src="' + esc(c.avatar_url) + '">' : esc(iniciales(c.nombre || c.telefono)))+ '</div>'
                + '<div class="min-w-0 flex-1">'
                + '<div class="flex items-center gap-1.5"><span class="wa-dot-estado wa-dot-' + esc(c.estado) + '"></span>'
                + '<span class="text-sm font-medium text-slate-800 truncate flex-1">' + esc(c.nombre || c.telefono_fmt || c.telefono) + '</span>'
                + '<span class="text-[10.5px] text-slate-400 flex-none">' + esc(c.ultimo_mensaje_relativo || '') + '</span></div>'
                + '<div class="text-xs text-slate-500 truncate mt-0.5">' + iconoTipo(c.ultimo_mensaje_tipo) + esc(c.ultimo_mensaje_preview || '') + '</div>'
                + '<div class="flex items-center gap-1 mt-1">' + etiquetas + extra + ventanaChip + agenteMini + noLeidos + '</div>'
                + '</div>'
                + '<button type="button" class="wa-fila-menu text-slate-400 hover:text-slate-700" data-wa-conv-menu="' + c.id + '" style="align-self:flex-start"><i data-lucide="more-vertical" style="width:14px;height:14px"></i></button>'
                + '</div>';
        }).join('');
        if (window.lucide) { window.lucide.createIcons(); }
    }

    function colorAvatar(id) {
        var pal = ['#128C7E', '#0891b2', '#7c3aed', '#d97706', '#db2777', '#059669', '#2563eb'];
        return pal[Math.abs(parseInt(id, 10) || 0) % pal.length];
    }

    on($('#wa-lista'), 'click', function (ev) {
        var menuBtn = ev.target.closest('[data-wa-conv-menu]');
        if (menuBtn) { ev.stopPropagation(); abrirMenuFila(menuBtn); return; }
        var fila = ev.target.closest('[data-wa-conv]');
        if (fila) { abrirConversacion(parseInt(fila.dataset.waConv, 10)); }
    });

    function abrirMenuFila(btn) {
        var id = btn.dataset.waConvMenu;
        var existente = document.getElementById('wa-menu-fila-flot');
        if (existente) { existente.remove(); if (existente.dataset.para === id) { return; } }
        var menu = document.createElement('div');
        menu.id = 'wa-menu-fila-flot'; menu.dataset.para = id;
        menu.className = 'bg-white border border-slate-200 rounded-lg shadow-lg py-1 text-xs';
        menu.style.cssText = 'position:fixed;z-index:50;min-width:190px';
        var r = btn.getBoundingClientRect();
        menu.style.top = (r.bottom + 4) + 'px'; menu.style.left = Math.max(8, r.right - 190) + 'px';
        var opciones = [
            ['Asignar a…', function () { abrirAsignarDesdeMenu(id); } ],
            ['Marcar pendiente', function () { accionEstado(id, 'pendiente'); } ],
            ['Marcar resuelta', function () { accionEstado(id, 'resuelta'); } ],
            ['Añadir etiqueta', function () { abrirConversacion(parseInt(id, 10)).then(function () { abrirModal('wa-modal-etiquetas'); pintarEtiquetasModal(); }); } ],
            ['Silenciar', function () { waPost(URLS.mute, { conversacion_id: id }).then(refrescarTrasAccion); } ],
            ['Archivar', function () { waPost(URLS.archive, { conversacion_id: id }).then(refrescarTrasAccion); } ],
        ];
        menu.innerHTML = opciones.map(function (o, i) { return '<div class="px-3 py-1.5 hover:bg-slate-50 cursor-pointer" data-i="' + i + '">' + o[0] + '</div>'; }).join('');
        document.body.appendChild(menu);
        menu.addEventListener('click', function (ev) {
            var it = ev.target.closest('[data-i]'); if (!it) { return; }
            opciones[parseInt(it.dataset.i, 10)][1]();
            menu.remove();
        });
        setTimeout(function () {
            document.addEventListener('click', function cerrar(e) { if (!menu.contains(e.target)) { menu.remove(); document.removeEventListener('click', cerrar); } });
        }, 0);
    }
    function abrirAsignarDesdeMenu(id) {
        var nombre = prompt('ID del agente a asignar (déjalo vacío para "sin asignar"):');
        if (nombre === null) { return; }
        waPost(URLS.assign, { conversacion_id: id, agente_id: nombre }).then(refrescarTrasAccion);
    }
    function accionEstado(id, estado) {
        waPost(URLS.status, { conversacion_id: id, estado: estado }).then(refrescarTrasAccion);
    }
    function refrescarTrasAccion(r) {
        if (r && r.ok === false) { waToast(r.error || 'No se pudo completar la acción.', false); return; }
        cargarLista(true);
        if (state.activa) { cargarHilo(state.activa); }
    }

    // Tabs de estado
    $all('[data-wa-tab]').forEach(function (el) {
        on(el, 'click', function () {
            $all('[data-wa-tab]').forEach(function (e) { e.classList.remove('wa-activa'); });
            el.classList.add('wa-activa');
            state.tab = el.dataset.waTab;
            cargarLista(true);
        });
    });
    // Chips de filtro rápido
    $all('#wa-filtros-rapidos [data-wa-filtro]').forEach(function (el) {
        on(el, 'click', function () {
            $all('#wa-filtros-rapidos [data-wa-filtro]').forEach(function (e) { e.classList.remove('wa-activa'); });
            el.classList.add('wa-activa');
            state.filtro = el.dataset.waFiltro;
            cargarLista(true);
        });
    });
    on($('#wa-filtro-etiqueta'), 'change', function () { state.etiquetaId = this.value; cargarLista(true); });
    on($('#wa-filtro-agente'), 'change', function () { state.agenteId = this.value; cargarLista(true); });

    // Búsqueda con debounce
    var buscarTimer = null;
    on($('#wa-buscar'), 'input', function () {
        var val = this.value;
        clearTimeout(buscarTimer);
        buscarTimer = setTimeout(function () { state.q = val.trim(); cargarLista(true); }, 350);
    });

    // Scroll infinito
    on($('#wa-lista'), 'scroll', function () {
        var el = this;
        if (el.scrollTop + el.clientHeight > el.scrollHeight - 120) { cargarLista(false); }
    });

    // ══════════════════ COLUMNA 2 · HILO ═══════════════════════════════
    function abrirConversacion(id) {
        state.activa = id;
        state.pendientesOptimistas = {};
        $('#wa-hilo-vacio').style.display = 'none';
        $('#wa-hilo-activo').style.display = 'flex';
        renderLista();
        return cargarHilo(id, true).then(function () {
            if (window.innerWidth < 1280) { cerrarPanel(); }
        });
    }

    function cargarHilo(id, primera) {
        return waGet(URLS.sync, { modo: 'hilo', conversacion_id: id }).then(function (r) {
            if (!r || !r.ok) { waToast((r && r.error) || 'No se pudo abrir la conversación.', false); return; }
            state.hilo = r;
            pintarCabeceraHilo(r);
            pintarMensajes(r.mensajes || [], primera);
            pintarPanelContacto(r);
            cargarLista(true);
        });
    }

    function pintarCabeceraHilo(r) {
        var c = r.contacto || {}, conv = r.conversacion || {};
        $('#wa-hilo-avatar').innerHTML = c.avatar_url ? '<img src="' + esc(c.avatar_url) + '">' : esc(iniciales(c.nombre || c.telefono));
        $('#wa-hilo-avatar').style.background = colorAvatar(conv.id);
        $('#wa-hilo-nombre').textContent = c.nombre || c.telefono_fmt || c.telefono || '—';
        $('#wa-hilo-telefono').textContent = c.telefono_fmt || c.telefono || '';
        $('#wa-hilo-estado').value = conv.estado || 'abierta';
        $('#wa-hilo-asignar').value = conv.agente_id || '';
        var expirada = !!conv.ventana_24h_expirada;
        $('#wa-aviso-24h').classList.toggle('hidden', !expirada);
        $('#wa-composer-caja').style.display = (PUEDE_RESPONDER && (state.composerTab === 'nota' || !expirada)) ? 'flex' : 'none';
        if (window.lucide) { window.lucide.createIcons(); }
    }

    function pintarMensajes(mensajes, forzarScroll) {
        var cont = $('#wa-mensajes'); if (!cont) { return; }
        var html = '';
        var fechaAnterior = null;
        mensajes.forEach(function (m) {
            var fLabel = claseSepFecha(m.creado_en);
            if (fLabel !== fechaAnterior) { html += '<div class="wa-sep-fecha"><span>' + esc(fLabel) + '</span></div>'; fechaAnterior = fLabel; }
            if (m.tipo === 'system') { html += '<div class="wa-burbuja-sistema">' + esc(m.contenido || '') + '</div>'; return; }
            if (m.tipo === 'note') {
                html += '<div class="wa-burbuja wa-burbuja-nota">'
                    + '<div class="text-[10.5px] font-bold text-amber-700 mb-0.5">Nota interna · no visible para el cliente</div>'
                    + (m.agente_nombre ? '<div class="text-[10px] text-amber-700/70">' + esc(m.agente_nombre) + '</div>' : '')
                    + '<div>' + esc(m.contenido || '') + '</div>'
                    + '<div class="text-[10px] text-amber-700/70 text-right mt-0.5">' + esc(horaCorta(m.creado_en)) + '</div></div>';
                return;
            }
            var out = m.direccion === 'out';
            var clases = 'wa-burbuja ' + (out ? 'wa-burbuja-out' : 'wa-burbuja-in');
            var cuerpo = '';
            if (m.tipo === 'image' && m.adjunto_url) {
                cuerpo = '<a href="' + esc(m.adjunto_url) + '" target="_blank"><img src="' + esc(m.adjunto_url) + '" style="max-width:220px;border-radius:8px;display:block"></a>';
            } else if (m.tipo === 'document' && m.adjunto_url) {
                cuerpo = '<a href="' + esc(m.adjunto_url) + '" target="_blank" class="flex items-center gap-2 text-xs underline"><i data-lucide="file" style="width:14px;height:14px"></i>' + esc(m.adjunto_nombre || 'Documento') + '</a>';
            } else if (m.tipo === 'audio' && m.adjunto_url) {
                cuerpo = '<audio controls src="' + esc(m.adjunto_url) + '" style="max-width:220px"></audio>';
            } else {
                cuerpo = esc(m.contenido || '');
            }
            var nombreAgente = out && m.agente_nombre ? '<div class="text-[10.5px] font-semibold text-emerald-700 mb-0.5">' + esc(m.agente_nombre) + '</div>' : '';
            var errorInfo = (out && m.estado === 'failed')
                ? '<div class="text-[10px] text-red-600 mt-0.5 flex items-center gap-1" title="' + esc(m.error_motivo || '') + '">Error al enviar'
                    + ' · <button type="button" class="underline font-semibold" data-wa-reintentar="' + m.id + '">Reintentar</button></div>'
                : '';
            html += '<div class="' + clases + '" data-wa-msg="' + m.id + '">' + nombreAgente + '<div>' + cuerpo + '</div>'
                + '<div class="flex items-center justify-end gap-1 mt-0.5 text-[10px] text-slate-400">' + esc(horaCorta(m.creado_en)) + ' ' + estadoIcono(m) + '</div>'
                + errorInfo + '</div>';
        });
        var estabaAlFondo = estaCercaDelFondo();
        cont.innerHTML = html;
        if (window.lucide) { window.lucide.createIcons(); }
        if (forzarScroll || estabaAlFondo) { irAlFondo(); }
        else { mostrarFlotanteNuevos(); }
    }

    function estaCercaDelFondo() {
        var el = $('#wa-mensajes-scroll'); if (!el) { return true; }
        return el.scrollHeight - el.scrollTop - el.clientHeight < 120;
    }
    function irAlFondo() {
        var el = $('#wa-mensajes-scroll'); if (!el) { return; }
        el.scrollTop = el.scrollHeight;
        $('#wa-flotante-nuevos').classList.add('hidden');
    }
    function mostrarFlotanteNuevos() { $('#wa-flotante-nuevos').classList.remove('hidden'); }
    on($('#wa-flotante-nuevos'), 'click', irAlFondo);

    on($('#wa-mensajes'), 'click', function (ev) {
        var btn = ev.target.closest('[data-wa-reintentar]'); if (!btn) { return; }
        waPost(URLS.retry, { mensaje_id: btn.dataset.waReintentar }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo reintentar el envío.', false); return; }
            cargarHilo(state.activa);
        });
    });

    // Cabecera hilo: estado / asignar / etiquetas / resolver / menú
    on($('#wa-hilo-estado'), 'change', function () {
        waPost(URLS.status, { conversacion_id: state.activa, estado: this.value }).then(refrescarTrasAccion);
    });
    on($('#wa-hilo-asignar'), 'change', function () {
        waPost(URLS.assign, { conversacion_id: state.activa, agente_id: this.value }).then(refrescarTrasAccion);
    });
    on($('#wa-btn-resolver'), 'click', function () {
        waPost(URLS.status, { conversacion_id: state.activa, estado: 'resuelta' }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo resolver.', false); return; }
            waToast('Conversación resuelta');
            cargarLista(true).then(function () {
                var siguiente = state.conversaciones.find(function (c) { return c.estado === 'abierta' && c.id !== state.activa; });
                if (siguiente) { abrirConversacion(siguiente.id); }
            });
        });
    });
    on($('#wa-btn-menu-hilo'), 'click', function (ev) { ev.stopPropagation(); $('#wa-menu-hilo').classList.toggle('hidden'); });
    on(document, 'click', function (ev) {
        if (!ev.target.closest('#wa-btn-menu-hilo') && !ev.target.closest('#wa-menu-hilo')) { $('#wa-menu-hilo').classList.add('hidden'); }
    });
    on($('#wa-menu-buscar'), 'click', function () { $('#wa-menu-hilo').classList.add('hidden'); $('#wa-buscar-hilo-wrap').classList.toggle('hidden'); $('#wa-buscar-hilo').focus(); });
    on($('#wa-buscar-hilo'), 'input', function () {
        var q = this.value.toLowerCase();
        $all('#wa-mensajes [data-wa-msg]').forEach(function (b) {
            var texto = b.textContent.toLowerCase();
            b.style.outline = (q && texto.indexOf(q) !== -1) ? '2px solid #facc15' : '';
        });
    });
    on($('#wa-menu-exportar'), 'click', function () {
        $('#wa-menu-hilo').classList.add('hidden');
        window.open(URLS.export_chat + '&conversacion_id=' + state.activa, '_blank');
    });
    on($('#wa-menu-archivar'), 'click', function () {
        $('#wa-menu-hilo').classList.add('hidden');
        waConfirm('¿Archivar esta conversación? Dejará de aparecer en las pestañas de estado.').then(function (ok) {
            if (!ok) { return; }
            waPost(URLS.archive, { conversacion_id: state.activa }).then(refrescarTrasAccion);
        });
    });
    on($('#wa-menu-ficha'), 'click', function () { $('#wa-menu-hilo').classList.add('hidden'); abrirPanel(); });

    // ── Composer: pestañas Responder / Nota interna ────────────────────
    $all('[data-wa-composer-tab]').forEach(function (el) {
        on(el, 'click', function () {
            $all('[data-wa-composer-tab]').forEach(function (e) { e.classList.remove('wa-activa'); });
            el.classList.add('wa-activa');
            state.composerTab = el.dataset.waComposerTab;
            var expirada = state.hilo && state.hilo.conversacion && state.hilo.conversacion.ventana_24h_expirada;
            $('#wa-composer-caja').style.display = (PUEDE_RESPONDER && (state.composerTab === 'nota' || !expirada)) ? 'flex' : 'none';
            var textarea = $('#wa-texto');
            textarea.style.background = state.composerTab === 'nota' ? '#fefce8' : '#fff';
            textarea.placeholder = state.composerTab === 'nota' ? 'Escribe una nota interna (no la verá el cliente)…' : 'Escribe un mensaje…';
        });
    });

    // Autoresize textarea + atajos Enter / Shift+Enter
    var textarea = $('#wa-texto');
    on(textarea, 'input', function () { this.style.height = 'auto'; this.style.height = Math.min(140, this.scrollHeight) + 'px'; });
    on(textarea, 'keydown', function (ev) {
        if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); enviarComposer(); }
    });
    on($('#wa-btn-enviar'), 'click', enviarComposer);

    function enviarComposer() {
        var texto = (textarea.value || '').trim();
        if (!texto || !state.activa) { return; }
        if (state.composerTab === 'nota') { enviarNota(texto); return; }
        enviarMensaje(texto);
    }

    function enviarMensaje(texto) {
        var tempId = 'tmp-' + Date.now();
        var optimista = { id: tempId, direccion: 'out', tipo: 'text', contenido: texto, estado: 'sending', creado_en: new Date().toISOString().slice(0, 19).replace('T', ' '), agente_nombre: root.dataset.waNombre };
        state.hilo.mensajes = (state.hilo.mensajes || []).concat([optimista]);
        pintarMensajes(state.hilo.mensajes, true);
        textarea.value = ''; textarea.style.height = 'auto';
        waPost(URLS.send, { conversacion_id: state.activa, texto: texto, temp_id: tempId }).then(function (r) {
            if (!r || r.ok === false) { waToast((r && r.error) || 'No se pudo enviar el mensaje.', false); }
            cargarHilo(state.activa);
        });
    }
    function enviarNota(texto) {
        waPost(URLS.note, { conversacion_id: state.activa, texto: texto }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo guardar la nota.', false); return; }
            textarea.value = ''; textarea.style.height = 'auto';
            cargarHilo(state.activa);
        });
    }

    // Emoji picker básico
    on($('#wa-btn-emoji'), 'click', function (ev) { ev.stopPropagation(); $('#wa-emoji-pop').classList.toggle('hidden'); });
    on($('#wa-emoji-pop'), 'click', function (ev) {
        var b = ev.target.closest('.wa-emoji-btn'); if (!b) { return; }
        textarea.value += b.textContent; textarea.focus();
    });
    on(document, 'click', function (ev) { if (!ev.target.closest('#wa-btn-emoji') && !ev.target.closest('#wa-emoji-pop')) { $('#wa-emoji-pop').classList.add('hidden'); } });

    // Sugerencia IA (nunca se envía sola, siempre editable)
    on($('#wa-btn-ia'), 'click', function () {
        if (!state.activa) { return; }
        var btn = this; btn.disabled = true;
        waPost(URLS.ai_suggest_reply, { conversacion_id: state.activa }).then(function (r) {
            btn.disabled = false;
            if (!r || r.ok === false) { waToast((r && r.error) || 'No se pudo generar la sugerencia.', false); return; }
            if (state.composerTab !== 'responder') { $('[data-wa-composer-tab="responder"]').click(); }
            textarea.value = r.texto || r.content || '';
            textarea.focus();
            waToast('Sugerencia generada: revísala antes de enviar');
        });
    });

    // ══════════════════ COLUMNA 3 · PANEL DE CONTACTO ══════════════════
    function abrirPanel() {
        state.panelAbierto = true;
        $('#wa-col3').classList.remove('wa-col3-colapsada');
        $('#wa-col3').classList.add('wa-col3-abierta');
        if (window.innerWidth < 1280) { $('#wa-overlay3').classList.add('wa-visible'); }
    }
    function cerrarPanel() {
        state.panelAbierto = false;
        $('#wa-col3').classList.add('wa-col3-colapsada');
        $('#wa-col3').classList.remove('wa-col3-abierta');
        $('#wa-overlay3').classList.remove('wa-visible');
    }
    on($('#wa-btn-abrir-panel'), 'click', function () { state.panelAbierto ? cerrarPanel() : abrirPanel(); });
    on($('#wa-btn-cerrar-panel'), 'click', cerrarPanel);
    on($('#wa-overlay3'), 'click', cerrarPanel);

    function pintarPanelContacto(r) {
        var c = r.contacto || {}, conv = r.conversacion || {}, resumen = r.resumen_ia || {};
        $('#wa-panel-vacio').style.display = 'none';
        $('#wa-panel-contenido').style.display = 'block';
        $('#wa-panel-avatar').textContent = iniciales(c.nombre || c.telefono);
        $('#wa-panel-avatar').style.background = colorAvatar(conv.id);
        $('#wa-panel-nombre').value = c.nombre || '';
        $('#wa-panel-telefono').textContent = c.telefono_fmt || c.telefono || '—';
        $('#wa-panel-email').textContent = c.email || '';

        var vinculo = '';
        if (c.cliente_id) { vinculo = '<span class="wa-chip" style="cursor:default;background:#dcfce7;color:#166534;border-color:#bbf7d0">Cliente: ' + esc(c.cliente_nombre || ('#' + c.cliente_id)) + '</span>'; }
        else if (c.prospecto_id) { vinculo = '<span class="wa-chip" style="cursor:default;background:#e0e7ff;color:#3730a3;border-color:#c7d2fe">Prospecto: ' + esc(c.prospecto_nombre || ('#' + c.prospecto_id)) + '</span>'; }
        else {
            vinculo = '<div class="flex flex-col gap-1.5 mt-1">'
                + '<button type="button" class="wa-btn" style="justify-content:center" id="wa-btn-vincular-cliente">Vincular a cliente existente</button>'
                + '<button type="button" class="wa-btn" style="justify-content:center" id="wa-btn-crear-cliente">Crear cliente</button>'
                + '<button type="button" class="wa-btn" style="justify-content:center" id="wa-btn-crear-prospecto">Crear prospecto</button>'
                + '</div>';
        }
        $('#wa-panel-crm-vinculo').innerHTML = vinculo;
        bindAccionesVinculo();

        pintarEtiquetasPanel((c.etiquetas || conv.etiquetas || []));

        $('#wa-resumen-texto').textContent = resumen.texto || 'Sin resumen todavía. Pulsa «Actualizar» para generarlo.';
        $('#wa-resumen-urgente').classList.toggle('hidden', !conv.urgente);
        $('#wa-chip-intencion').textContent = resumen.intencion ? ('Intención: ' + resumen.intencion) : 'Intención: —';
        $('#wa-chip-sentimiento').textContent = resumen.sentimiento ? ('Sentimiento: ' + resumen.sentimiento) : 'Sentimiento: —';

        pintarActividad(r.actividad || {});
        pintarHistorial(r.historial || []);

        var datos = [
            ['Creada el', r.datos && r.datos.creada_en],
            ['Primer mensaje', r.datos && r.datos.primer_mensaje_en],
            ['Último mensaje', conv.ultimo_mensaje_en],
            ['Agente asignado', conv.agente_nombre || 'Sin asignar'],
            ['1ª respuesta', r.datos && r.datos.primera_respuesta_fmt || '—'],
        ];
        $('#wa-datos-conversacion').innerHTML = datos.map(function (d) {
            return '<div class="flex justify-between"><span class="text-slate-400">' + esc(d[0]) + '</span><span class="font-medium">' + esc(d[1] || '—') + '</span></div>';
        }).join('');

        if (window.lucide) { window.lucide.createIcons(); }
    }

    function bindAccionesVinculo() {
        var b1 = $('#wa-btn-vincular-cliente'); if (b1) { on(b1, 'click', function () { abrirModal('wa-modal-vincular'); }); }
        var b2 = $('#wa-btn-crear-cliente'); if (b2) { on(b2, 'click', function () {
            waConfirm('¿Crear un cliente nuevo a partir de este contacto de WhatsApp?').then(function (ok) {
                if (!ok) { return; }
                waPost(URLS.create_client, { conversacion_id: state.activa }).then(function (r) {
                    if (r && r.ok === false) { waToast(r.error || 'No se pudo crear el cliente.', false); return; }
                    waToast('Cliente creado y vinculado'); cargarHilo(state.activa);
                });
            });
        }); }
        var b3 = $('#wa-btn-crear-prospecto'); if (b3) { on(b3, 'click', function () {
            waConfirm('¿Crear un prospecto nuevo a partir de este contacto de WhatsApp?').then(function (ok) {
                if (!ok) { return; }
                waPost(URLS.create_prospect, { conversacion_id: state.activa }).then(function (r) {
                    if (r && r.ok === false) { waToast(r.error || 'No se pudo crear el prospecto.', false); return; }
                    waToast('Prospecto creado y vinculado'); cargarHilo(state.activa);
                });
            });
        }); }
    }

    function pintarEtiquetasPanel(etiquetas) {
        $('#wa-panel-etiquetas').innerHTML = (etiquetas || []).map(function (et) {
            return '<span class="wa-chip" style="cursor:default;background:' + esc(et.color || '#e2e8f0') + '22;color:' + esc(et.color || '#475569') + '">' + esc(et.nombre) + '</span>';
        }).join('') || '<span class="text-xs text-slate-400">Sin etiquetas.</span>';
    }
    on($('#wa-btn-add-etiqueta'), 'click', function () { abrirModal('wa-modal-etiquetas'); pintarEtiquetasModal(); });
    on($('#wa-btn-etiquetas-hilo'), 'click', function () { abrirModal('wa-modal-etiquetas'); pintarEtiquetasModal(); });
    function pintarEtiquetasModal() {
        var actuales = (state.hilo && state.hilo.contacto && state.hilo.contacto.etiquetas) || [];
        var idsActuales = actuales.map(function (e) { return e.id; });
        $('#wa-etiquetas-lista').innerHTML = ETIQUETAS.map(function (et) {
            var activa = idsActuales.indexOf(et.id) !== -1;
            return '<label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2"><input type="checkbox" data-wa-etq="' + et.id + '"' + (activa ? ' checked' : '') + '>'
                + '<span class="w-2.5 h-2.5 rounded-full inline-block" style="background:' + esc(et.color || '#94a3b8') + '"></span>' + esc(et.nombre) + '</label>';
        }).join('') || '<div class="text-xs text-slate-400">No hay etiquetas creadas todavía (WhatsApp · Etiquetas).</div>';
    }
    on($('#wa-etiquetas-lista'), 'change', function (ev) {
        var cb = ev.target.closest('[data-wa-etq]'); if (!cb) { return; }
        waPost(URLS.tag, { conversacion_id: state.activa, etiqueta_id: cb.dataset.waEtq, accion: cb.checked ? 'add' : 'remove' }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo actualizar la etiqueta.', false); cb.checked = !cb.checked; return; }
            cargarHilo(state.activa);
        });
    });

    // Actividad vinculada (pestañas)
    $all('[data-wa-actividad-tab]').forEach(function (el) {
        on(el, 'click', function () {
            $all('[data-wa-actividad-tab]').forEach(function (e) { e.classList.remove('wa-activa'); });
            el.classList.add('wa-activa');
            state.panelActividadTab = el.dataset.waActividadTab;
            ['tareas', 'citas', 'notas', 'formularios'].forEach(function (k) {
                $('#wa-actividad-' + k).classList.toggle('hidden', k !== state.panelActividadTab);
            });
        });
    });
    function pintarActividad(act) {
        var tareas = act.tareas || [];
        $('#wa-actividad-tareas').innerHTML = tareas.length ? tareas.map(function (t) {
            return '<label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2"><input type="checkbox" data-wa-tarea="' + t.id + '"' + (t.completada ? ' checked' : '') + '>'
                + '<span class="' + (t.completada ? 'line-through text-slate-400' : '') + '">' + esc(t.titulo) + (t.fecha ? ' · ' + esc(t.fecha) : '') + '</span></label>';
        }).join('') : '<div class="text-xs text-slate-400">Sin tareas abiertas.</div>';
        var citas = act.citas || [];
        $('#wa-actividad-citas').innerHTML = citas.length ? citas.map(function (c) {
            return '<div class="text-xs py-1">' + esc(c.titulo) + '<div class="text-slate-400">' + esc(c.fecha) + ' ' + esc(c.hora || '') + '</div></div>';
        }).join('') : '<div class="text-xs text-slate-400">Sin próximas citas.</div>';
        var notas = act.notas || [];
        $('#wa-actividad-notas').innerHTML = notas.length ? notas.map(function (n) {
            return '<div class="text-xs py-1 border-b border-slate-50">' + esc(n.texto) + '<div class="text-slate-400">' + esc(n.creado_en) + '</div></div>';
        }).join('') : '<div class="text-xs text-slate-400">Sin notas.</div>';
        var forms = act.formularios || [];
        $('#wa-actividad-formularios').innerHTML = forms.length ? forms.map(function (f) {
            return '<div class="text-xs py-1">' + esc(f.nombre_formulario) + (f.completado ? ' <span class="text-emerald-600">· completado</span>' : ' <span class="text-slate-400">· enviado</span>') + '</div>';
        }).join('') : '<div class="text-xs text-slate-400">Sin formularios enviados.</div>';
    }
    on($('#wa-actividad-tareas'), 'change', function (ev) {
        var cb = ev.target.closest('[data-wa-tarea]'); if (!cb) { return; }
        waPost(URLS.task_toggle, { tarea_id: cb.dataset.waTarea, completada: cb.checked ? 1 : 0 }).then(function () { cargarHilo(state.activa); });
    });

    function pintarHistorial(historial) {
        $('#wa-historial').innerHTML = historial.length ? historial.map(function (h) {
            return '<div class="text-xs border border-slate-100 rounded-lg px-2 py-1.5 cursor-pointer hover:bg-slate-50" data-wa-hist="' + h.id + '">'
                + '<div class="flex justify-between"><span class="font-medium">' + esc(h.fecha) + '</span><span class="wa-dot-estado wa-dot-' + esc(h.estado) + '" style="display:inline-block"></span></div>'
                + '<div class="text-slate-400">' + esc(h.agente_nombre || 'Sin asignar') + ' · ' + esc(h.num_mensajes) + ' mensajes</div></div>';
        }).join('') : '<div class="text-xs text-slate-400">Sin conversaciones anteriores.</div>';
    }
    on($('#wa-historial'), 'click', function (ev) {
        var it = ev.target.closest('[data-wa-hist]'); if (!it) { return; }
        abrirConversacion(parseInt(it.dataset.waHist, 10));
    });

    on($('#wa-btn-resumen-ia'), 'click', function () {
        if (!state.activa) { return; }
        var btn = this; btn.disabled = true;
        waPost(URLS.ai_summary, { conversacion_id: state.activa }).then(function (r) {
            btn.disabled = false;
            if (!r || r.ok === false) { waToast((r && r.error) || 'No se pudo actualizar el resumen.', false); return; }
            cargarHilo(state.activa);
        });
    });

    // Nombre editable inline: el manifest no declara una acción específica de
    // renombrado de contacto para wa_inbox (solo contacto_save bajo wa_contactos,
    // otra vista). Se deja el campo editable en la UI para consistencia visual,
    // pero de momento no persiste el cambio — ver limitación documentada al
    // final de este fichero.

    on($('#wa-btn-copiar-tel'), 'click', function () {
        var tel = $('#wa-panel-telefono').textContent;
        if (navigator.clipboard) { navigator.clipboard.writeText(tel).then(function () { waToast('Teléfono copiado'); }); }
    });

    // Acciones rápidas → modales
    on($('#wa-accion-tarea'), 'click', function () { abrirModal('wa-modal-tarea'); });
    on($('#wa-accion-cita'), 'click', function () {
        var nombre = (state.hilo && state.hilo.contacto && state.hilo.contacto.nombre) || (state.hilo && state.hilo.contacto && state.hilo.contacto.telefono) || '';
        $('#wa-cita-titulo').value = 'Cita con ' + nombre;
        abrirModal('wa-modal-cita');
    });
    on($('#wa-accion-nota'), 'click', function () { abrirModal('wa-modal-nota'); });
    on($('#wa-accion-formulario'), 'click', function () { abrirModal('wa-modal-formulario'); });

    on($('#wa-tarea-confirmar'), 'click', function () {
        var titulo = $('#wa-tarea-titulo').value.trim();
        if (!titulo) { waToast('Escribe un título para la tarea', false); return; }
        waPost(URLS.create_task, { conversacion_id: state.activa, titulo: titulo, fecha: $('#wa-tarea-fecha').value, responsable_id: $('#wa-tarea-responsable').value }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo crear la tarea.', false); return; }
            waToast('Tarea creada'); cerrarModales(); $('#wa-tarea-titulo').value = ''; cargarHilo(state.activa);
        });
    });
    on($('#wa-cita-confirmar'), 'click', function () {
        var titulo = $('#wa-cita-titulo').value.trim();
        if (!titulo || !$('#wa-cita-fecha').value) { waToast('Completa título y fecha', false); return; }
        waPost(URLS.create_appointment, {
            conversacion_id: state.activa, titulo: titulo, fecha: $('#wa-cita-fecha').value, hora: $('#wa-cita-hora').value,
            duracion: $('#wa-cita-duracion').value, agente_id: $('#wa-cita-agente').value,
        }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo agendar la cita.', false); return; }
            waToast('Cita agendada'); cerrarModales(); cargarHilo(state.activa);
        });
    });
    on($('#wa-nota-confirmar'), 'click', function () {
        var texto = $('#wa-nota-texto').value.trim();
        if (!texto) { waToast('Escribe la nota', false); return; }
        waPost(URLS.create_note, { conversacion_id: state.activa, texto: texto }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo guardar la nota.', false); return; }
            waToast('Nota guardada'); cerrarModales(); $('#wa-nota-texto').value = ''; cargarHilo(state.activa);
        });
    });
    on($('#wa-form-confirmar'), 'click', function () {
        var nombre = $('#wa-form-nombre').value.trim(), url = $('#wa-form-url').value.trim();
        if (!nombre || !url) { waToast('Completa nombre y enlace del formulario', false); return; }
        waPost(URLS.send_form, { conversacion_id: state.activa, nombre_formulario: nombre, url: url }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo enviar el formulario.', false); return; }
            waToast('Formulario enviado'); cerrarModales(); $('#wa-form-nombre').value = ''; $('#wa-form-url').value = ''; cargarHilo(state.activa);
        });
    });

    // Vincular a cliente existente: búsqueda + confirmación
    var vincularTimer = null;
    on($('#wa-vincular-buscar'), 'input', function () {
        var val = this.value.trim();
        clearTimeout(vincularTimer);
        vincularTimer = setTimeout(function () {
            if (val.length < 2) { $('#wa-vincular-resultados').innerHTML = ''; return; }
            waGet(URLS.link_client, { modo: 'buscar', q: val }).then(function (r) {
                var lista = (r && r.resultados) || [];
                $('#wa-vincular-resultados').innerHTML = lista.length ? lista.map(function (c) {
                    return '<div class="wa-fila" style="padding:6px 8px" data-wa-cliente="' + c.id + '"><div class="wa-avatar" style="width:28px;height:28px;font-size:11px">' + esc(iniciales(c.nombre)) + '</div><div class="text-sm">' + esc(c.nombre) + '</div></div>';
                }).join('') : '<div class="text-xs text-slate-400 px-1">Sin resultados.</div>';
            });
        }, 350);
    });
    on($('#wa-vincular-resultados'), 'click', function (ev) {
        var fila = ev.target.closest('[data-wa-cliente]'); if (!fila) { return; }
        waPost(URLS.link_client, { conversacion_id: state.activa, cliente_id: fila.dataset.waCliente }).then(function (r) {
            if (r && r.ok === false) { waToast(r.error || 'No se pudo vincular.', false); return; }
            waToast('Contacto vinculado'); cerrarModales(); cargarHilo(state.activa);
        });
    });

    // ══════════════════ NUEVO CHAT ══════════════════════════════════════
    function abrirModalNuevoChat() {
        $('#wa-nuevo-buscar-contacto').value = ''; $('#wa-nuevo-resultados').innerHTML = '';
        $('#wa-nuevo-telefono').value = ''; $('#wa-nuevo-nombre').value = ''; $('#wa-nuevo-mensaje').value = '';
        abrirModal('wa-modal-nuevo-chat');
        setTimeout(function () { $('#wa-nuevo-buscar-contacto').focus(); }, 30);
    }
    on($('#wa-btn-nuevo-chat'), 'click', abrirModalNuevoChat);
    var nuevoTimer = null;
    on($('#wa-nuevo-buscar-contacto'), 'input', function () {
        var val = this.value.trim();
        clearTimeout(nuevoTimer);
        nuevoTimer = setTimeout(function () {
            if (val.length < 2) { $('#wa-nuevo-resultados').innerHTML = ''; return; }
            waGet(URLS.sync, { modo: 'buscar_contactos', q: val }).then(function (r) {
                var lista = (r && r.contactos) || [];
                $('#wa-nuevo-resultados').innerHTML = lista.length ? lista.map(function (c) {
                    return '<div class="wa-fila" style="padding:6px 8px" data-wa-nuevo-contacto="' + c.id + '" data-wa-telefono="' + esc(c.telefono) + '">'
                        + '<div class="wa-avatar" style="width:28px;height:28px;font-size:11px">' + esc(iniciales(c.nombre || c.telefono)) + '</div>'
                        + '<div class="text-sm">' + esc(c.nombre || c.telefono_fmt || c.telefono) + '</div></div>';
                }).join('') : '<div class="text-xs text-slate-400 px-1">Sin resultados.</div>';
            });
        }, 350);
    });
    on($('#wa-nuevo-resultados'), 'click', function (ev) {
        var fila = ev.target.closest('[data-wa-nuevo-contacto]'); if (!fila) { return; }
        $('#wa-nuevo-telefono').value = fila.dataset.waTelefono;
    });
    on($('#wa-nuevo-confirmar'), 'click', function () {
        var tel = $('#wa-nuevo-telefono').value.trim();
        if (!tel) { waToast('Indica un número de teléfono', false); return; }
        waPost(URLS.new_chat, { telefono: tel, nombre: $('#wa-nuevo-nombre').value.trim(), mensaje: $('#wa-nuevo-mensaje').value.trim() }).then(function (r) {
            if (!r || r.ok === false) { waToast((r && r.error) || 'No se pudo iniciar el chat.', false); return; }
            waToast('Chat iniciado'); cerrarModales();
            cargarLista(true).then(function () { if (r.conversacion_id) { abrirConversacion(r.conversacion_id); } });
        });
    });

    // ══════════════════ POLLING inbox_sync ══════════════════════════════
    function poll() {
        waGet(URLS.sync, { modo: 'poll', since_ts: state.ultimaSincroTs || '' }).then(function (r) {
            if (!r || !r.ok) { return; }
            state.ultimaSincroTs = r.servidor_ts || state.ultimaSincroTs;
            if (r.contadores) { pintarContadores(r.contadores); }
            var huboCambiosLista = (r.conversaciones_actualizadas || []).length > 0;
            if (huboCambiosLista) { cargarLista(true); }
            if (state.activa && r.mensajes_nuevos && r.mensajes_nuevos[state.activa]) {
                cargarHilo(state.activa);
            }
        }).catch(function () {});
    }

    // ══════════════════ Atajos de teclado ═══════════════════════════════
    on(document, 'keydown', function (ev) {
        if (!root.isConnected) { return; }
        if (ev.key === 'Escape') { cerrarModales(); $('#wa-emoji-pop').classList.add('hidden'); $('#wa-menu-hilo').classList.add('hidden'); return; }
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') { ev.preventDefault(); abrirModalNuevoChat(); return; }
        var enForm = ev.target.closest('input, textarea, select');
        if (ev.altKey && (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') && !enForm) {
            ev.preventDefault();
            var idx = state.conversaciones.findIndex(function (c) { return c.id === state.activa; });
            var next = ev.key === 'ArrowDown' ? idx + 1 : idx - 1;
            if (next >= 0 && next < state.conversaciones.length) { abrirConversacion(state.conversaciones[next].id); }
        }
    });

    // ══════════════════ Arranque ══════════════════════════════════════
    cargarLista(true);
    window.__waInboxTimer = setInterval(poll, 4500);
    window.__waInboxTeardown.push(function () { clearInterval(window.__waInboxTimer); });
    if (window.lucide) { window.lucide.createIcons(); }
})();
</script>
<?php
/*
 * ════════════════════════════════════════════════════════════════════════
 * CONTRATO inbox_sync (GET, view=wa_inbox) — para quien implemente
 * actions/inbox_sync.php. Usa el parámetro `modo` para distinguir 4 usos
 * distintos que esta vista necesita del mismo endpoint:
 *
 * 1) modo=lista  → lista de chats (primera carga, cambio de tab/filtro/
 *    búsqueda, scroll infinito). Params: tab (abiertas|pendientes|
 *    resueltas|todas), filtro (todas|mias|sin_asignar|no_leidos),
 *    etiqueta_id, agente_id, q (texto libre), cursor (opaco, vacío en la
 *    1ª página), limit (30).
 *    → { ok:true,
 *        conversaciones: [{ id, contacto_id, nombre, telefono, telefono_fmt,
 *          avatar_url, estado, agente_id, agente_nombre, no_leidos,
 *          ultimo_mensaje_preview, ultimo_mensaje_tipo, ultimo_mensaje_en,
 *          ultimo_mensaje_relativo (ya formateado, ver wa_fecha_relativa),
 *          etiquetas:[{id,nombre,color}], ventana_24h_expirada:bool,
 *          urgente:bool }, …],
 *        cursor_siguiente: string|null,
 *        contadores: { abiertas, pendientes, resueltas, todas } }
 *
 * 2) modo=hilo → abrir/refrescar una conversación. Params: conversacion_id.
 *    → { ok:true,
 *        conversacion: { id, estado, agente_id, agente_nombre,
 *          ventana_24h_expirada:bool, urgente:bool, etiquetas:[...],
 *          ultimo_mensaje_en },
 *        contacto: { id, nombre, telefono, telefono_fmt, email, avatar_url,
 *          cliente_id, cliente_nombre, prospecto_id, prospecto_nombre,
 *          etiquetas:[...] },
 *        mensajes: [{ id, direccion:in|out, tipo, contenido, adjunto_url,
 *          adjunto_nombre, estado, error_motivo, agente_nombre, creado_en }],
 *        resumen_ia: { texto, intencion, sentimiento },
 *        actividad: { tareas:[{id,titulo,fecha,completada}],
 *          citas:[{id,titulo,fecha,hora}], notas:[{id,texto,creado_en}],
 *          formularios:[{id,nombre_formulario,completado}] },
 *        historial: [{ id, fecha, estado, agente_nombre, num_mensajes }],
 *        datos: { creada_en, primer_mensaje_en, primera_respuesta_fmt } }
 *
 * 3) modo=poll → refresco periódico (cada ~4.5s) de TODAS las
 *    conversaciones visibles del agente. Params: since_ts (el
 *    `servidor_ts` devuelto la vez anterior; vacío la 1ª vez).
 *    → { ok:true, servidor_ts: string,
 *        contadores: {...},
 *        conversaciones_actualizadas: [ids con cambios de estado/asignación/
 *          mensaje/nota desde since_ts — basta con los ids, el JS relanza
 *          modo=lista],
 *        mensajes_nuevos: { "<conversacion_id>": true, … } — para saber si
 *          hay que refrescar el hilo abierto sin recargar TODAS las
 *          conversaciones. }
 *
 * 4) modo=buscar_contactos → para el modal "Nuevo chat". Params: q.
 *    → { ok:true, contactos:[{id,nombre,telefono,telefono_fmt}] }
 *
 * inbox_link_client (GET modo=buscar, POST normal): en modo=buscar recibe
 * `q` y devuelve { ok:true, resultados:[{id,nombre}] } (clientes del CRM);
 * en POST normal recibe conversacion_id+cliente_id y vincula.
 *
 * inbox_send / inbox_note / inbox_status / inbox_assign / inbox_tag /
 * inbox_archive / inbox_unarchive / inbox_mute / inbox_retry /
 * inbox_task_toggle / inbox_create_* / inbox_send_form / ai_summary /
 * ai_suggest_reply / ai_classify: contrato estándar de acción
 * (array con 'ok', 'error'/'mensaje' y, cuando aplica, el dato creado:
 * ai_suggest_reply → { ok, texto }, inbox_new_chat → { ok, conversacion_id }).
 * ════════════════════════════════════════════════════════════════════════
 */
?>
