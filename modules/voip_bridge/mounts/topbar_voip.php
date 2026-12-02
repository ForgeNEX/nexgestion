<?php
require_once __DIR__ . '/../actions/_common.php';

$userId = voip_resolve_user_id();
$acc = null;
if ($userId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT * FROM mod_voip_user_accounts WHERE user_id = :user_id LIMIT 1');
        $stmt->execute([':user_id' => $userId]);
        $acc = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        $acc = null;
    }
}

$domId = 'topbar-voip-' . md5((string) ($module_mount_view_id ?? 'voip_panel'));
$payload = [
    'enabled' => !empty($acc['enabled']),
    'sipUsername' => (string) ($acc['sip_username'] ?? ''),
    'sipPassword' => is_array($acc) ? voip_decrypt_password((string) ($acc['sip_password_enc'] ?? '')) : '',
    'sipDomain' => (string) ($acc['sip_domain'] ?? ''),
    'wsUrl' => (string) ($acc['ws_url'] ?? ''),
    'displayName' => (string) ($acc['display_name'] ?? ''),
    'outboundPrefix' => (string) ($acc['outbound_prefix'] ?? ''),
];
?>
<div id="<?php echo s($domId); ?>" class="relative">
  <button type="button" class="voip-open-btn flex items-center justify-center w-10 h-10 bg-neutral hover:bg-surface rounded-xs border border-secondary/10 text-secondary hover:text-tertiary transition-all" title="VoIP">
    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M6.6 10.8c1.7 3.4 4.2 5.9 7.6 7.6l2.5-2.5c.3-.3.8-.4 1.2-.3 1.3.4 2.6.6 4 .6.7 0 1.1.4 1.1 1.1V22c0 .7-.4 1.1-1.1 1.1C11.7 23.1.9 12.3.9 1.1.9.4 1.3 0 2 0h4.6c.7 0 1.1.4 1.1 1.1 0 1.4.2 2.7.6 4 .1.4 0 .9-.3 1.2l-2.4 2.5z"/></svg>
    <span class="voip-dot absolute -top-0.5 -right-0.5 w-2.5 h-2.5 rounded-full border border-white bg-gray-400"></span>
  </button>
  <div class="voip-panel hidden absolute right-0 mt-2 w-[360px] rounded-lg border border-secondary/20 bg-surface shadow-xl p-4 z-[80]">
    <div class="flex items-center justify-between mb-3">
      <p class="label-mono text-[10px] text-secondary uppercase">Softphone</p>
      <span class="voip-status text-[10px] px-2 py-1 rounded border border-secondary/20 text-secondary">offline</span>
    </div>
    <div class="space-y-2">
      <input type="text" class="voip-number w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden" placeholder="Numero a llamar">
      <div class="flex gap-2">
        <button type="button" class="voip-call flex-1 px-3 py-2 rounded-md bg-tertiary text-white text-sm font-semibold">Llamar</button>
        <button type="button" class="voip-hangup flex-1 px-3 py-2 rounded-md border border-secondary/20 text-secondary text-sm">Colgar</button>
      </div>
      <div class="flex gap-2">
        <button type="button" class="voip-mute flex-1 px-3 py-2 rounded-md border border-secondary/20 text-secondary text-sm">Mute</button>
        <button type="button" class="voip-hold flex-1 px-3 py-2 rounded-md border border-secondary/20 text-secondary text-sm">Hold</button>
      </div>
      <div class="voip-match text-xs text-secondary pt-1"></div>
    </div>
  </div>
</div>
<script data-fragment-script="voip-topbar">
(() => {
  const root = document.getElementById('<?php echo s($domId); ?>');
  if (!root) return;
  const config = <?php echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
  const openBtn = root.querySelector('.voip-open-btn');
  const panel = root.querySelector('.voip-panel');
  const statusEl = root.querySelector('.voip-status');
  const dotEl = root.querySelector('.voip-dot');
  const numberEl = root.querySelector('.voip-number');
  const matchEl = root.querySelector('.voip-match');
  const callBtn = root.querySelector('.voip-call');
  const hangBtn = root.querySelector('.voip-hangup');
  const muteBtn = root.querySelector('.voip-mute');
  const holdBtn = root.querySelector('.voip-hold');
  let ua = null;
  let session = null;

  const setStatus = (txt, ok, variant = '') => {
    statusEl.textContent = txt;
    statusEl.classList.toggle('text-emerald-700', !!ok);
    statusEl.classList.toggle('border-emerald-500/30', !!ok);
    if (dotEl) {
      dotEl.classList.remove('bg-gray-400', 'bg-emerald-500', 'bg-amber-500', 'bg-red-500');
      if (variant === 'error') dotEl.classList.add('bg-red-500');
      else if (variant === 'busy') dotEl.classList.add('bg-amber-500');
      else if (ok) dotEl.classList.add('bg-emerald-500');
      else dotEl.classList.add('bg-gray-400');
    }
    window.dispatchEvent(new CustomEvent('voip:status', { detail: { text: txt, ok: !!ok, variant } }));
  };

  const loadSipJs = async () => {
    if (window.SIP) return window.SIP;
    await new Promise((resolve, reject) => {
      const s = document.createElement('script');
      s.src = '<?php echo s(app_path('assets/vendor/sipjs/sip.min.js?v=1')); ?>';
      s.async = true;
      s.onload = resolve;
      s.onerror = reject;
      document.head.appendChild(s);
    });
    return window.SIP;
  };

  const lookup = async (num) => {
    if (!num) return;
    const res = await fetch('router.php?view=voip_panel&action=lookup_number&ajax=1&number=' + encodeURIComponent(num));
    const data = await res.json();
    if (!data?.ok || !data?.match) {
      matchEl.textContent = 'Sin coincidencia CRM';
      return;
    }
    const m = data.match;
    matchEl.textContent = (m.entity_type === 'client' ? 'Cliente: ' : 'Prospecto: ') + (m.title || ('#' + m.entity_id));
  };

  const logEvent = async (payload) => {
    try {
      const fd = new FormData();
      Object.entries(payload || {}).forEach(([k, v]) => fd.append(k, String(v ?? '')));
      await fetch('router.php?view=voip_panel&action=log_call_event&ajax=1', { method: 'POST', body: fd });
    } catch (e) {}
  };

  const connect = async () => {
    if (!config.enabled || !config.sipUsername || !config.sipPassword || !config.sipDomain || !config.wsUrl) {
      setStatus('sin configurar', false);
      return;
    }
    try {
      setStatus('cargando', false, 'busy');
      const SIP = await loadSipJs();
      const uri = SIP.UserAgent.makeURI('sip:' + config.sipUsername + '@' + config.sipDomain);
      ua = new SIP.UserAgent({
        uri,
        authorizationUsername: config.sipUsername,
        authorizationPassword: config.sipPassword,
        displayName: config.displayName || config.sipUsername,
        transportOptions: { server: config.wsUrl }
      });
      const registerer = new SIP.Registerer(ua);
      ua.delegate = {
        onInvite: (invitation) => {
          session = invitation;
          setStatus('entrante', true, 'busy');
          const fromNum = invitation.remoteIdentity?.uri?.user || '';
          lookup(fromNum);
          logEvent({ direction: 'inbound', status: 'ringing', from_number: fromNum, to_number: config.sipUsername, started_at: new Date().toISOString() });
          invitation.accept();
          session.stateChange.addListener((state) => {
            if (String(state) === 'Terminated') {
              setStatus('conectado', true);
              session = null;
            }
          });
        }
      };
      await ua.start();
      await registerer.register();
      setStatus('conectado', true, 'connected');
    } catch (err) {
      const msg = (err && (err.message || err.toString)) ? String(err.message || err.toString()) : 'error';
      setStatus('error: ' + msg, false, 'error');
    }
  };

  openBtn?.addEventListener('click', () => panel.classList.toggle('hidden'));
  document.addEventListener('click', (ev) => {
    if (!panel.contains(ev.target) && !openBtn.contains(ev.target)) panel.classList.add('hidden');
  });

  callBtn?.addEventListener('click', async () => {
    if (!ua) return;
    const rawNum = String(numberEl.value || '').trim();
    if (!rawNum) return;
    const dest = (config.outboundPrefix || '') + rawNum.replace(/\s+/g, '');
    const target = window.SIP.UserAgent.makeURI('sip:' + dest + '@' + config.sipDomain);
    if (!target) return;
    const inviter = new window.SIP.Inviter(ua, target);
    session = inviter;
    setStatus('llamando', true, 'busy');
    await lookup(rawNum);
    await logEvent({ direction: 'outbound', status: 'dialing', from_number: config.sipUsername, to_number: rawNum, started_at: new Date().toISOString() });
    inviter.stateChange.addListener(async (state) => {
      if (String(state) === 'Established') {
        setStatus('en llamada', true, 'busy');
        await logEvent({ direction: 'outbound', status: 'answered', from_number: config.sipUsername, to_number: rawNum });
      }
      if (String(state) === 'Terminated') {
        setStatus('conectado', true);
        await logEvent({ direction: 'outbound', status: 'ended', from_number: config.sipUsername, to_number: rawNum, ended_at: new Date().toISOString() });
        session = null;
      }
    });
    await inviter.invite();
  });

  hangBtn?.addEventListener('click', async () => {
    if (!session) return;
    try {
      if (session.bye) await session.bye();
      else if (session.terminate) await session.terminate();
    } catch (e) {}
    session = null;
    setStatus('conectado', true);
  });

  muteBtn?.addEventListener('click', () => {
    const sd = session?.sessionDescriptionHandler;
    const pc = sd?.peerConnection;
    if (!pc) return;
    pc.getSenders().forEach((sender) => {
      if (sender.track && sender.track.kind === 'audio') sender.track.enabled = !sender.track.enabled;
    });
  });

  holdBtn?.addEventListener('click', async () => {
    if (!session || !session.invite) return;
    try { await session.invite({ requestDelegate: {}, sessionDescriptionHandlerModifiers: [] }); } catch (e) {}
  });

  document.addEventListener('click', (ev) => {
    const target = ev.target instanceof Element ? ev.target.closest('[data-voip-call]') : null;
    if (!target) return;
    const number = String(target.getAttribute('data-voip-call') || '').trim();
    if (!number || !numberEl) return;
    ev.preventDefault();
    panel.classList.remove('hidden');
    numberEl.value = number;
    callBtn?.click();
  });

  connect();
})();
</script>
