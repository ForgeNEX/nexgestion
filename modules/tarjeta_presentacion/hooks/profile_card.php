<?php
require_once __DIR__ . '/../actions/_common.php';

return static function (int $currentUserId, array $profileUser = []): void {
    global $pdo;
    if (!isset($pdo) || !$pdo instanceof PDO) {
        return;
    }
    if ($currentUserId <= 0) {
        return;
    }

    $stmt = $pdo->prepare("SELECT * FROM mod_tarjeta_presentacion_cards WHERE user_id = ? LIMIT 1");
    $stmt->execute([$currentUserId]);
    $card = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $nameFallback = trim((string) ($profileUser['name'] ?? ''));
    $emailFallback = trim((string) ($profileUser['email'] ?? ''));
    $slug = trim((string) ($card['slug'] ?? tp_slugify(($nameFallback !== '' ? $nameFallback : 'tarjeta') . '-' . $currentUserId)));
    $publicUrl = tp_resolve_public_card_url($pdo, $slug);
    $qrUrl = tp_qr_url($publicUrl);
    $customLinks = [];
    $decodedLinks = json_decode((string) ($card['custom_links_json'] ?? '[]'), true);
    if (is_array($decodedLinks)) {
        $customLinks = $decodedLinks;
    }
    $theme = trim((string) ($card['theme'] ?? 'ocean'));
    $themes = ['ocean' => 'Ocean', 'forest' => 'Forest', 'sunset' => 'Sunset', 'night' => 'Night'];
    ?>
    <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Modulo externo</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Tarjeta de presentacion</h3>
                <p class="text-sm text-secondary mt-1">Crea tu landing publica tipo Linktree, genera QR y compártela.</p>
            </div>
            <a href="<?php echo s($publicUrl); ?>" target="_blank" class="px-3 py-1.5 rounded-md border border-tertiary/30 text-tertiary text-xs font-bold">Ver publica</a>
        </div>

        <form id="tp-card-form" class="grid grid-cols-1 md:grid-cols-2 gap-3" enctype="multipart/form-data">
            <input type="hidden" name="is_public" value="1">
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Nombre visible</label>
                <input name="display_name" value="<?php echo s((string) ($card['display_name'] ?? $nameFallback)); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" required>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Alias publico (slug)</label>
                <input name="slug" value="<?php echo s($slug); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="nombre-equipo">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Titular</label>
                <input name="headline" value="<?php echo s((string) ($card['headline'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="Asesor comercial senior">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Empresa</label>
                <input name="company_name" value="<?php echo s((string) ($card['company_name'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="NEXGestion">
            </div>
            <div class="md:col-span-2">
                <label class="label-mono text-[10px] text-secondary block mb-1">Bio</label>
                <textarea name="bio" rows="3" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="Texto corto para presentar tus servicios."><?php echo s((string) ($card['bio'] ?? '')); ?></textarea>
            </div>

            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Telefono</label>
                <input name="contact_phone" value="<?php echo s((string) ($card['contact_phone'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">WhatsApp</label>
                <input name="contact_whatsapp" value="<?php echo s((string) ($card['contact_whatsapp'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="+346XXXXXXXX">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Email contacto</label>
                <input name="contact_email" value="<?php echo s((string) ($card['contact_email'] ?? $emailFallback)); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">URL citas</label>
                <input name="booking_url" value="<?php echo s((string) ($card['booking_url'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="https://...">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Web</label>
                <input name="website_url" value="<?php echo s((string) ($card['website_url'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="https://...">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">LinkedIn</label>
                <input name="linkedin_url" value="<?php echo s((string) ($card['linkedin_url'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="https://...">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Instagram</label>
                <input name="instagram_url" value="<?php echo s((string) ($card['instagram_url'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="https://...">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Tema landing</label>
                <select name="theme" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm">
                    <?php foreach ($themes as $k => $label): ?>
                        <option value="<?php echo s($k); ?>" <?php echo $theme === $k ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Foto perfil</label>
                <input type="file" name="avatar_file" accept=".jpg,.jpeg,.png,.webp" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm">
            </div>
            <div class="md:col-span-2">
                <label class="label-mono text-[10px] text-secondary block mb-1">Foto apaisada (banner)</label>
                <input type="file" name="banner_file" accept=".jpg,.jpeg,.png,.webp" class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm">
            </div>
            <div class="md:col-span-2">
                <p class="label-mono text-[10px] text-secondary mb-1">Enlaces extra (max 8)</p>
                <div id="tp-custom-links" class="space-y-2">
                    <?php
                    $rows = max(3, min(8, count($customLinks)));
                    if ($rows < 3) {
                        $rows = 3;
                    }
                    for ($i = 0; $i < $rows; $i++):
                        $row = $customLinks[$i] ?? ['title' => '', 'url' => ''];
                    ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <input name="custom_link_title[]" value="<?php echo s((string) ($row['title'] ?? '')); ?>" class="bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="Titulo enlace">
                            <input name="custom_link_url[]" value="<?php echo s((string) ($row['url'] ?? '')); ?>" class="bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-sm" placeholder="https://...">
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
            <div class="md:col-span-2 flex items-center justify-between gap-3">
                <div id="tp-form-msg" class="label-mono text-[10px] text-secondary"></div>
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white text-sm font-bold uppercase">Guardar tarjeta</button>
            </div>
        </form>

        <div class="grid grid-cols-1 md:grid-cols-[1fr_160px] gap-4 items-center border-t border-secondary/10 pt-4">
            <div>
                <p class="label-mono text-[10px] text-secondary">URL publica</p>
                <a id="tp-public-url" href="<?php echo s($publicUrl); ?>" target="_blank" class="text-sm text-tertiary break-all"><?php echo s($publicUrl); ?></a>
                <p class="label-mono text-[10px] text-secondary mt-2">Imprime este QR para tarjetas fisicas, escaparate o firma comercial.</p>
            </div>
            <img id="tp-qr-image" src="<?php echo s($qrUrl); ?>" alt="QR tarjeta" class="w-40 h-40 rounded-md border border-secondary/20 bg-white p-1">
        </div>

        <script data-fragment-script="tp-profile-card">
        (() => {
          const form = document.getElementById('tp-card-form');
          if (!form) return;
          const msg = document.getElementById('tp-form-msg');
          const urlNode = document.getElementById('tp-public-url');
          const qrNode = document.getElementById('tp-qr-image');
          form.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const fd = new FormData(form);
            msg.textContent = 'Guardando...';
            msg.className = 'label-mono text-[10px] text-secondary';
            try {
              const resp = await fetch('router.php?view=tarjeta_presentacion_profile&action=save_profile_card', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
              });
              const ctype = (resp.headers.get('content-type') || '').toLowerCase();
              if (!ctype.includes('application/json')) throw new Error('Respuesta invalida');
              const data = await resp.json();
              if (!data.ok) throw new Error(data.error || 'No se pudo guardar');
              if (urlNode && data.public_url) {
                urlNode.href = data.public_url;
                urlNode.textContent = data.public_url;
              }
              if (qrNode && data.qr_url) {
                qrNode.src = data.qr_url;
              }
              msg.textContent = 'Tarjeta guardada correctamente.';
              msg.className = 'label-mono text-[10px] text-emerald-700';
            } catch (err) {
              msg.textContent = err?.message || 'Error guardando la tarjeta';
              msg.className = 'label-mono text-[10px] text-red-700';
            }
          });
        })();
        </script>
    </section>
    <?php
};
