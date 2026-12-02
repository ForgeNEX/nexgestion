<?php
$petsInShop = [];
$allPets = [];
$products = [];
$kpiInShop = 0;
$kpiLavado = 0;
$kpiCorte = 0;
$kpiEspera = 0;
$kpiFinalizado = 0;
$publicBaseUrl = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http')
    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/')
    . '/public_peluqueria.php?t=';

try {
    $kpiStmt = $pdo->query('SELECT COUNT(*) FROM peluqueria_canina_perros WHERE en_peluqueria = 1');
    $kpiInShop = (int) ($kpiStmt ? $kpiStmt->fetchColumn() : 0);
    $kpiLavadoStmt = $pdo->query("SELECT COUNT(*) FROM peluqueria_canina_perros WHERE en_peluqueria = 1 AND estado = 'lavado'");
    $kpiLavado = (int) ($kpiLavadoStmt ? $kpiLavadoStmt->fetchColumn() : 0);
    $kpiCorteStmt = $pdo->query("SELECT COUNT(*) FROM peluqueria_canina_perros WHERE en_peluqueria = 1 AND estado = 'corte'");
    $kpiCorte = (int) ($kpiCorteStmt ? $kpiCorteStmt->fetchColumn() : 0);
    $kpiEsperaStmt = $pdo->query("SELECT COUNT(*) FROM peluqueria_canina_perros WHERE en_peluqueria = 1 AND estado = 'espera'");
    $kpiEspera = (int) ($kpiEsperaStmt ? $kpiEsperaStmt->fetchColumn() : 0);
    $kpiFinalizadoStmt = $pdo->query("SELECT COUNT(*) FROM peluqueria_canina_perros WHERE en_peluqueria = 1 AND estado = 'finalizado'");
    $kpiFinalizado = (int) ($kpiFinalizadoStmt ? $kpiFinalizadoStmt->fetchColumn() : 0);

    $inShopStmt = $pdo->query("
        SELECT p.id, p.nombre, p.estado, p.cliente_id, p.public_token, c.name AS client_name
        FROM peluqueria_canina_perros p
        LEFT JOIN clients c ON c.id = p.cliente_id
        WHERE p.en_peluqueria = 1
        ORDER BY p.updated_at DESC, p.id DESC
    ");
    $petsInShop = $inShopStmt ? $inShopStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $allPetsStmt = $pdo->query("
        SELECT p.id, p.nombre, c.name AS client_name
        FROM peluqueria_canina_perros p
        LEFT JOIN clients c ON c.id = p.cliente_id
        ORDER BY p.nombre ASC
    ");
    $allPets = $allPetsStmt ? $allPetsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $productsStmt = $pdo->query("
        SELECT id, nombre
        FROM peluqueria_canina_productos
        WHERE activo = 1
        ORDER BY nombre ASC
    ");
    $products = $productsStmt ? $productsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    error_log('peluqueria_canina recepcion error: ' . $e->getMessage());
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Recepción y Estado';
    $moduleHeroDescription = 'Gestión operativa de Recepción y Estado.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-300 space-y-6">

    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-5">
            <p class="label-mono text-[10px] text-secondary">KPI operativo</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo (int) $kpiInShop; ?></p>
            <p class="label-mono text-[10px] text-secondary">En peluquería ahora</p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-5">
            <p class="label-mono text-[10px] text-secondary">En espera</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo (int) $kpiEspera; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-5">
            <p class="label-mono text-[10px] text-secondary">En lavado</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo (int) $kpiLavado; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-5">
            <p class="label-mono text-[10px] text-secondary">En corte</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo (int) $kpiCorte; ?></p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-5">
            <p class="label-mono text-[10px] text-secondary">Finalizado</p>
            <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo (int) $kpiFinalizado; ?></p>
        </div>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
        <p class="label-mono text-secondary mb-3">Mover mascota (entrada/salida)</p>
        <form
            action="router.php?view=peluqueria_recepcion&action=toggle_status"
            method="POST"
            hx-post="router.php?view=peluqueria_recepcion&action=toggle_status"
            hx-target="#main-content"
            hx-swap="innerHTML"
            class="grid grid-cols-1 md:grid-cols-3 gap-3"
        >
            <select name="perro_id" class="<?= htmlspecialchars(ui_field_classes('select'), ENT_QUOTES) ?>" required>
                <option value="">Selecciona mascota...</option>
                <?php foreach ($allPets as $pet): ?>
                    <option value="<?php echo (int) ($pet['id'] ?? 0); ?>">
                        <?php echo s((string) ($pet['nombre'] ?? '')); ?> · <?php echo s((string) ($pet['client_name'] ?? '')); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select'), ENT_QUOTES) ?>">
                <option value="lavado">En lavado</option>
                <option value="corte">En corte</option>
                <option value="espera">En espera</option>
                <option value="finalizado">Finalizado</option>
            </select>
            <button class="<?= htmlspecialchars(ui_button_classes('primary'), ENT_QUOTES) ?>" type="submit">Alternar Entrada/Salida</button>
        </form>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
        <p class="label-mono text-secondary mb-3">Registrar producto aplicado</p>
        <form
            action="router.php?view=peluqueria_recepcion&action=apply_product"
            method="POST"
            hx-post="router.php?view=peluqueria_recepcion&action=apply_product"
            hx-target="#main-content"
            hx-swap="innerHTML"
            class="grid grid-cols-1 md:grid-cols-4 gap-3"
        >
            <select name="perro_id" class="<?= htmlspecialchars(ui_field_classes('select'), ENT_QUOTES) ?>" required>
                <option value="">Mascota...</option>
                <?php foreach ($allPets as $pet): ?>
                    <option value="<?php echo (int) ($pet['id'] ?? 0); ?>"><?php echo s((string) ($pet['nombre'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="producto_id" class="<?= htmlspecialchars(ui_field_classes('select'), ENT_QUOTES) ?>" required>
                <option value="">Producto...</option>
                <?php foreach ($products as $pr): ?>
                    <option value="<?php echo (int) ($pr['id'] ?? 0); ?>"><?php echo s((string) ($pr['nombre'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="notas" class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>" placeholder="Notas opcionales">
            <button class="<?= htmlspecialchars(ui_button_classes('secondary'), ENT_QUOTES) ?>" type="submit">Guardar aplicación</button>
        </form>
    </div>

    <div
        x-data="{ openPublic:false, publicUrl:'', publicQr:'', petName:'' }"
        class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden"
    >
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <p class="label-mono text-[10px] text-secondary">Mascotas actualmente en peluquería</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[860px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 label-mono text-secondary">Mascota</th>
                        <th class="px-4 py-3 label-mono text-secondary">Cliente</th>
                        <th class="px-4 py-3 label-mono text-secondary">Estado</th>
                        <th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                <?php if (empty($petsInShop)): ?>
                    <tr><td colspan="4" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">No hay mascotas en peluquería ahora mismo.</td></tr>
                <?php else: foreach ($petsInShop as $pet): ?>
                    <?php
                    $token = trim((string) ($pet['public_token'] ?? ''));
                    if ($token === '') {
                        $token = bin2hex(random_bytes(16));
                        try {
                            $u = $pdo->prepare('UPDATE peluqueria_canina_perros SET public_token = :t, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
                            $u->execute([':t' => $token, ':id' => (int) ($pet['id'] ?? 0)]);
                        } catch (Throwable $e) {
                            // noop
                        }
                    }
                    $publicUrl = $publicBaseUrl . rawurlencode($token);
                    $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . rawurlencode($publicUrl);
                    ?>
                    <tr>
                        <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($pet['nombre'] ?? '')); ?></td>
                        <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($pet['client_name'] ?? ('Cliente #' . (int) ($pet['cliente_id'] ?? 0)))); ?></td>
                        <td class="px-4 py-3">
                            <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>"><?php echo s((string) ($pet['estado'] ?? 'lavado')); ?></span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <button
                                type="button"
                                @click="openPublic=true; petName='<?php echo s((string) ($pet['nombre'] ?? 'Mascota')); ?>'; publicUrl='<?php echo s($publicUrl); ?>'; publicQr='<?php echo s($qrUrl); ?>'"
                                class="mr-1 <?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"
                            >QR/URL</button>
                            <form
                                action="router.php?view=peluqueria_recepcion&action=toggle_status"
                                method="POST"
                                hx-post="router.php?view=peluqueria_recepcion&action=toggle_status"
                                hx-target="#main-content"
                                hx-swap="innerHTML"
                                class="inline"
                            >
                                <input type="hidden" name="perro_id" value="<?php echo (int) ($pet['id'] ?? 0); ?>">
                                <input type="hidden" name="estado" value="finalizado">
                                <button class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">Marcar salida</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <div x-show="openPublic" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" style="display:none;">
            <div class="absolute inset-0 bg-black/50" @click="openPublic=false"></div>
            <div class="relative w-full max-w-xl bg-surface rounded-lg border border-secondary/20 shadow-xl p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Perfil Público</h3>
                    <button type="button" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>" @click="openPublic=false">Cerrar</button>
                </div>
                <p class="text-sm text-secondary mb-3">Mascota: <span class="text-primary font-semibold" x-text="petName"></span></p>
                <div class="grid grid-cols-1 md:grid-cols-[220px_1fr] gap-4 items-start">
                    <img :src="publicQr" alt="QR perfil público" class="w-[220px] h-[220px] rounded-md border border-secondary/20 bg-white p-2">
                    <div class="space-y-2">
                        <p class="label-mono text-[10px] text-secondary">URL pública</p>
                        <input type="text" :value="publicUrl" readonly class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?> text-xs">
                        <a :href="publicUrl" target="_blank" rel="noopener noreferrer" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Abrir perfil público</a>
                        <p class="label-mono text-[9px] text-secondary">Desde esta página externa se puede ejecutar la acción rápida de salida sin entrar al CRM.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
