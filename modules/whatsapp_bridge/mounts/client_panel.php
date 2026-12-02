<?php
/** @var PDO $pdo */
$client = isset($module_mount_client) && is_array($module_mount_client) ? $module_mount_client : [];
$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : (int) ($client['id'] ?? 0);
if ($clientId <= 0) {
    return;
}
$enabled = false;
try {
    $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'whatsapp_enabled' LIMIT 1");
    $stmt->execute();
    $enabledRaw = (string) ($stmt->fetchColumn() ?: '0');
    $enabled = in_array(strtolower(trim($enabledRaw)), ['1', 'true', 'yes', 'si', 'sí', 'on'], true);
} catch (Throwable $e) {
    $enabled = false;
}
if (!$enabled) {
    echo "<section class='bg-surface rounded-lg border border-secondary/10 p-5'><p class='label-mono text-[10px] text-secondary'>WhatsApp no está activado en Configuración.</p></section>";
    return;
}

$clientPhone = trim((string) ($client['phone'] ?? ''));
$chatId = preg_replace('/\D+/', '', $clientPhone ?? '');
$chatId = is_string($chatId) ? $chatId : '';
$chatId = $chatId !== '' ? ($chatId . '@c.us') : '';
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
    <h3 class="font-display font-bold text-primary uppercase tracking-tight">WhatsApp IA</h3>
    <?php if ($chatId === ''): ?>
        <p class="label-mono text-[10px] text-secondary">El cliente no tiene teléfono válido para WhatsApp.</p>
    <?php else: ?>
        <div id="wa-client-box" data-client-id="<?php echo (int) $clientId; ?>" data-chat-id="<?php echo s($chatId); ?>" data-endpoint="router.php?view=whatsapp_bridge&action=reply_ai">
            <label class="label-mono text-[10px] text-secondary block mb-1">Mensaje inbound</label>
            <textarea id="wa-client-incoming" rows="2" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Mensaje recibido del cliente"></textarea>
            <label class="label-mono text-[10px] text-secondary block mt-2 mb-1">Borrador IA (editable)</label>
            <textarea id="wa-client-draft" rows="3" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20" placeholder="Genera borrador IA"></textarea>
            <div class="flex gap-2 mt-2">
                <button type="button" id="wa-client-generate" class="px-3 py-2 rounded-md border border-secondary/30 label-mono text-[10px]">Generar borrador IA</button>
                <button type="button" id="wa-client-send" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Enviar</button>
                <span id="wa-client-status" class="label-mono text-[10px] text-secondary"></span>
            </div>
        </div>
        <script>
        (() => {
            const box = document.getElementById('wa-client-box');
            if (!box) return;
            const endpoint = String(box.dataset.endpoint || '');
            const clientId = String(box.dataset.clientId || '');
            const chatId = String(box.dataset.chatId || '');
            const incomingEl = document.getElementById('wa-client-incoming');
            const draftEl = document.getElementById('wa-client-draft');
            const statusEl = document.getElementById('wa-client-status');
            const setStatus = (m, e = false) => {
                if (!statusEl) return;
                statusEl.textContent = m;
                statusEl.classList.toggle('text-red-700', !!e);
                statusEl.classList.toggle('text-secondary', !e);
            };
            const postData = async (obj) => {
                const body = new URLSearchParams(obj);
                const resp = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body: body.toString() });
                return resp.json();
            };
            document.getElementById('wa-client-generate')?.addEventListener('click', async () => {
                const inbound = incomingEl instanceof HTMLTextAreaElement ? incomingEl.value.trim() : '';
                if (!inbound) return setStatus('Escribe mensaje inbound.', true);
                setStatus('Generando...');
                const data = await postData({ mode: 'suggest', client_id: clientId, chat_id: chatId, incoming_message: inbound });
                if (!data || data.ok !== true) return setStatus(String(data?.error || 'Error IA'), true);
                if (draftEl instanceof HTMLTextAreaElement) draftEl.value = String(data.reply_text || '');
                setStatus('Borrador listo.');
            });
            document.getElementById('wa-client-send')?.addEventListener('click', async () => {
                const draft = draftEl instanceof HTMLTextAreaElement ? draftEl.value.trim() : '';
                if (!draft) return setStatus('No hay borrador.', true);
                setStatus('Enviando...');
                const inbound = incomingEl instanceof HTMLTextAreaElement ? incomingEl.value.trim() : '';
                const data = await postData({ mode: 'send', client_id: clientId, chat_id: chatId, incoming_message: inbound, reply_text: draft });
                if (!data || data.ok !== true) return setStatus(String(data?.error || 'Error envío'), true);
                setStatus('Enviado correctamente.');
            });
        })();
        </script>
    <?php endif; ?>
</section>
