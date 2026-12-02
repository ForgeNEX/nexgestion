<?php
$selectedClientId = (int) ($_GET['cliente_id'] ?? 0);
$clients = [];
$pets = [];

try {
    $clientsStmt = $pdo->query('SELECT id, name, phone, email FROM clients ORDER BY name ASC LIMIT 1000');
    $clients = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    if ($selectedClientId > 0) {
        $petsStmt = $pdo->prepare("
            SELECT p.*, c.name AS client_name, c.phone AS client_phone, c.email AS client_email
            FROM peluqueria_canina_perros p
            LEFT JOIN clients c ON c.id = p.cliente_id
            WHERE p.cliente_id = :cliente_id
            ORDER BY p.updated_at DESC, p.id DESC
        ");
        $petsStmt->execute([':cliente_id' => $selectedClientId]);
    } else {
        $petsStmt = $pdo->query("
            SELECT p.*, c.name AS client_name, c.phone AS client_phone, c.email AS client_email
            FROM peluqueria_canina_perros p
            LEFT JOIN clients c ON c.id = p.cliente_id
            ORDER BY p.updated_at DESC, p.id DESC
            LIMIT 300
        ");
    }
    $pets = $petsStmt ? $petsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    error_log('peluqueria_canina gestion_perros error: ' . $e->getMessage());
}
?>

<div
    x-data="{
        petModalOpen: false,
        petModal: {},
        openPetModal(raw) {
            try { this.petModal = JSON.parse(raw || '{}'); } catch (e) { this.petModal = {}; }
            this.petModalOpen = true;
        }
    }"
    class="animate-in fade-in slide-in-from-bottom-2 duration-300 space-y-6"
>
    <div>
        <p class="label-mono text-secondary mb-1">Peluquería Canina</p>
        <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Perfiles de Mascotas</h2>
        <p class="text-sm text-secondary mt-2">Gestión técnica por animal y vinculación al dueño (cliente del core).</p>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
        <form
            action="router.php?view=peluqueria_perros&action=save_pet"
            method="POST"
            hx-post="router.php?view=peluqueria_perros&action=save_pet"
            hx-target="#main-content"
            hx-swap="innerHTML"
            class="grid grid-cols-1 md:grid-cols-2 gap-4"
        >
            <div class="md:col-span-2">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Cliente dueño</label>
                <select name="cliente_id" class="<?= htmlspecialchars(ui_field_classes('select'), ENT_QUOTES) ?>" required>
                    <option value="">Selecciona cliente...</option>
                    <?php foreach ($clients as $cl): ?>
                        <option value="<?php echo (int) ($cl['id'] ?? 0); ?>" <?php echo $selectedClientId === (int) ($cl['id'] ?? 0) ? 'selected' : ''; ?>>
                            <?php echo s((string) ($cl['name'] ?? ('Cliente #' . (int) ($cl['id'] ?? 0)))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre del animal</label>
                <input type="text" name="nombre" class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>" required>
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tamaño</label>
                <select name="tamano" class="<?= htmlspecialchars(ui_field_classes('select'), ENT_QUOTES) ?>">
                    <option value="pequeno">Pequeño</option>
                    <option value="mediano" selected>Mediano</option>
                    <option value="grande">Grande</option>
                    <option value="gigante">Gigante</option>
                </select>
            </div>

            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo de pelo</label>
                <input type="text" name="tipo_pelo" class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>" placeholder="Largo, corto, rizado...">
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Productos recomendados</label>
                <input type="text" name="productos_recomendados" class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>" placeholder="Hipoalergénico, hidratante, antipulgas...">
            </div>

            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Alergias / observaciones médicas</label>
                <textarea name="alergias" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea'), ENT_QUOTES) ?> resize-none"></textarea>
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Preferencias del dueño</label>
                <textarea name="preferencias" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea'), ENT_QUOTES) ?> resize-none"></textarea>
            </div>

            <div class="md:col-span-2 flex justify-end">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary'), ENT_QUOTES) ?>">Guardar perfil</button>
            </div>
        </form>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <p class="label-mono text-[10px] text-secondary">Listado de Mascotas</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[980px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 label-mono text-secondary">Mascota</th>
                        <th class="px-4 py-3 label-mono text-secondary">Cliente</th>
                        <th class="px-4 py-3 label-mono text-secondary">Tamaño</th>
                        <th class="px-4 py-3 label-mono text-secondary">Pelo</th>
                        <th class="px-4 py-3 label-mono text-secondary">Alergias</th>
                        <th class="px-4 py-3 label-mono text-secondary">Productos recomendados</th>
                        <th class="px-4 py-3 label-mono text-secondary">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                <?php if (empty($pets)): ?>
                    <tr><td colspan="7" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin mascotas registradas.</td></tr>
                <?php else: foreach ($pets as $pet): ?>
                    <?php
                    $petPayload = [
                        'nombre' => (string) ($pet['nombre'] ?? ''),
                        'tamano' => (string) ($pet['tamano'] ?? ''),
                        'tipo_pelo' => (string) ($pet['tipo_pelo'] ?? ''),
                        'alergias' => (string) ($pet['alergias'] ?? ''),
                        'preferencias' => (string) ($pet['preferencias'] ?? ''),
                        'productos_recomendados' => (string) ($pet['productos_recomendados'] ?? ''),
                        'estado' => ((int) ($pet['en_peluqueria'] ?? 0) === 1) ? 'En peluquería' : 'Fuera',
                        'client_name' => (string) ($pet['client_name'] ?? ('Cliente #' . (int) ($pet['cliente_id'] ?? 0))),
                        'client_phone' => (string) ($pet['client_phone'] ?? ''),
                        'client_email' => (string) ($pet['client_email'] ?? ''),
                    ];
                    ?>
                    <tr
                        class="cursor-pointer hover:bg-neutral/30 transition-colors"
                        data-pet="<?php echo s(json_encode($petPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                        @click="openPetModal($event.currentTarget.dataset.pet)"
                    >
                        <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($pet['nombre'] ?? '')); ?></td>
                        <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($pet['client_name'] ?? ('Cliente #' . (int) ($pet['cliente_id'] ?? 0)))); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($pet['tamano'] ?? '')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($pet['tipo_pelo'] ?? '')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($pet['alergias'] ?? '')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($pet['productos_recomendados'] ?? '')); ?></td>
                        <td class="px-4 py-3">
                            <span class="<?= htmlspecialchars(ui_badge_classes(((int) ($pet['en_peluqueria'] ?? 0) === 1) ? 'success' : 'neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                                <?php echo ((int) ($pet['en_peluqueria'] ?? 0) === 1) ? 'En peluquería' : 'Fuera'; ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div
        x-show="petModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="display: none;"
    >
        <div class="absolute inset-0 bg-black/50" @click="petModalOpen = false"></div>
        <div class="relative w-full max-w-2xl bg-surface rounded-lg border border-secondary/20 shadow-xl">
            <div class="px-5 py-4 border-b border-secondary/10 flex items-center justify-between">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Detalle de Mascota</h3>
                <button type="button" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>" @click="petModalOpen = false">Cerrar</button>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div><p class="label-mono text-[10px] text-secondary">Mascota</p><p class="text-primary font-semibold" x-text="petModal.nombre || '-'"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Estado</p><p class="text-primary" x-text="petModal.estado || '-'"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Tamaño</p><p class="text-primary" x-text="petModal.tamano || '-'"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Tipo de pelo</p><p class="text-primary" x-text="petModal.tipo_pelo || '-'"></p></div>
                <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Alergias</p><p class="text-primary" x-text="petModal.alergias || 'Sin alergias registradas'"></p></div>
                <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Preferencias del dueño</p><p class="text-primary" x-text="petModal.preferencias || 'Sin preferencias registradas'"></p></div>
                <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Productos recomendados</p><p class="text-primary" x-text="petModal.productos_recomendados || '-'"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Dueño</p><p class="text-primary font-semibold" x-text="petModal.client_name || '-'"></p></div>
                <div>
                    <p class="label-mono text-[10px] text-secondary">Teléfono</p>
                    <template x-if="petModal.client_phone">
                        <div class="flex items-center gap-2">
                            <a :href="'tel:' + petModal.client_phone" class="text-tertiary underline" x-text="petModal.client_phone"></a>
                            <a
                                :href="(() => { let n = String(petModal.client_phone || '').trim(); let d = n.replace(/[^\\d+]/g, ''); if (d.startsWith('+')) { d = d.slice(1); } else if (/^\\d{9}$/.test(d)) { d = '34' + d; } return 'https://wa.me/' + d; })()"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>"
                            >WhatsApp</a>
                        </div>
                    </template>
                    <template x-if="!petModal.client_phone"><p class="text-secondary">Sin teléfono</p></template>
                </div>
                <div class="md:col-span-2">
                    <p class="label-mono text-[10px] text-secondary">Email</p>
                    <p class="text-primary" x-text="petModal.client_email || 'Sin email'"></p>
                </div>
            </div>
        </div>
    </div>
</div>
